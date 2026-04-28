<?php

namespace App\Command;

use App\Entity\Chain;
use App\Entity\GasTransaction;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\HttpClient\HttpClientInterface;

#[AsCommand(name: 'app:sync-gas', description: 'Sync gas fees for one or more wallet addresses')]
class SyncGasCommand extends Command
{
    // Chains supported by Etherscan V2 free tier
    private const ETHERSCAN_V2_CHAINS = [1, 42161, 137, 130, 146];

    public function __construct(
        private EntityManagerInterface $em,
        private HttpClientInterface $http,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('address', InputArgument::OPTIONAL, 'Wallet address (overrides WALLET_ADDRESSES env)')
            ->addOption('chain', 'c', InputOption::VALUE_REQUIRED, 'Only sync this chain slug');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $addressArg = $input->getArgument('address');
        if ($addressArg) {
            $addresses = [strtolower($addressArg)];
        } elseif ($env = $_ENV['WALLET_ADDRESSES'] ?? null) {
            $addresses = array_values(array_filter(array_map(
                fn($a) => strtolower(trim($a)),
                explode(',', $env)
            )));
        } elseif ($env = $_ENV['WALLET_ADDRESS'] ?? null) {
            $addresses = array_values(array_filter(array_map(
                fn($a) => strtolower(trim($a)),
                explode(',', $env)
            )));
        } else {
            $io->error('Provide a wallet address as argument or set WALLET_ADDRESSES in .env.local');
            return Command::FAILURE;
        }

        $onlyChain = $input->getOption('chain');
        $chains    = $this->em->getRepository(Chain::class)->findAll();

        if (!$chains) {
            $io->error('No chains found. Run app:seed-chains first.');
            return Command::FAILURE;
        }

        foreach ($addresses as $address) {
            $io->title("Address: $address");
            foreach ($chains as $chain) {
                if ($onlyChain && $chain->slug !== $onlyChain) {
                    continue;
                }
                $io->section("Syncing {$chain->name}");
                if (in_array($chain->chainId, self::ETHERSCAN_V2_CHAINS, true)) {
                    $this->syncViaEtherscan($chain, $address, $io);
                } else {
                    $this->syncViaAlchemy($chain, $address, $io);
                }
            }
        }

        $io->success('Sync complete.');
        return Command::SUCCESS;
    }

    private function syncViaEtherscan(Chain $chain, string $address, SymfonyStyle $io): void
    {
        $apiKey   = $_ENV['ETHERSCAN_API_KEY'] ?? '';
        $existing = $this->getExistingHashes($chain);
        $page     = 1;
        $imported = 0;

        while (true) {
            $url = 'https://api.etherscan.io/v2/api?' . http_build_query([
                'chainid'    => $chain->chainId,
                'module'     => 'account',
                'action'     => 'txlist',
                'address'    => $address,
                'startblock' => 0,
                'endblock'   => 99999999,
                'page'       => $page,
                'offset'     => 1000,
                'sort'       => 'asc',
                'apikey'     => $apiKey,
            ]);

            try {
                $data = $this->etherscanRequest($url, $io);
            } catch (\Throwable $e) {
                $io->warning("HTTP error on {$chain->name}: " . $e->getMessage());
                return;
            }

            if (($data['status'] ?? '') !== '1') {
                $msg = $data['message'] ?? 'unknown error';
                if ($msg !== 'No transactions found') {
                    $io->warning("API error on {$chain->name}: $msg");
                }
                break;
            }

            $txs = $data['result'] ?? [];
            if (!$txs) break;

            foreach ($txs as $tx) {
                $hash = strtolower($tx['hash']);
                if (isset($existing[$hash])) continue;
                if (strtolower($tx['from']) !== $address) continue; // skip received txs

                $gasUsed    = (int)$tx['gasUsed'];
                $gasPrice   = $tx['gasPrice'];
                $costWei    = bcmul((string)$gasUsed, $gasPrice);
                $costNative = (float)bcdiv($costWei, bcpow('10', '18', 0), 18);

                $entity = new GasTransaction();
                $entity->chain         = $chain;
                $entity->txHash        = $hash;
                $entity->walletAddress = $address;
                $entity->blockNumber   = (int)$tx['blockNumber'];
                $entity->gasUsed       = $gasUsed;
                $entity->gasPriceWei   = $gasPrice;
                $entity->gasCostNative = $costNative;

                if (!empty($tx['timeStamp'])) {
                    $entity->blockTimestamp = new \DateTimeImmutable('@' . $tx['timeStamp']);
                }

                $this->em->persist($entity);
                $existing[$hash] = true;
                $imported++;
            }

            $this->em->flush();

            if (count($txs) < 1000) break;
            $page++;
        }

        $io->writeln("  Imported $imported new transactions.");
    }

    private function syncViaAlchemy(Chain $chain, string $address, SymfonyStyle $io): void
    {
        if (!$chain->alchemyNetwork) {
            $io->warning("No Alchemy network configured for {$chain->name}, skipping.");
            return;
        }

        $apiKey  = $_ENV['ALCHEMY_API_KEY'] ?? '';
        $baseUrl = "https://{$chain->alchemyNetwork}.g.alchemy.com/v2/$apiKey";

        $this->fixMissingTimestamps($chain, $baseUrl, $io);

        $existing = $this->getExistingHashes($chain);

        // Step 1: collect unique tx hashes + timestamps via alchemy_getAssetTransfers
        $hashes  = []; // hash => ISO timestamp string|null
        $pageKey = null;

        do {
            $params = [
                'fromBlock'        => '0x0',
                'toBlock'          => 'latest',
                'fromAddress'      => $address,
                'category'         => ['external', 'erc20', 'erc721', 'erc1155'],
                'withMetadata'     => true,
                'excludeZeroValue' => false,
                'maxCount'         => '0x3e8',
            ];
            if ($pageKey) {
                $params['pageKey'] = $pageKey;
            }

            try {
                $response = $this->alchemyRequest($baseUrl, ['id' => 1, 'jsonrpc' => '2.0', 'method' => 'alchemy_getAssetTransfers', 'params' => [$params]], $io);
            } catch (\Throwable $e) {
                $io->warning("Alchemy error on {$chain->name}: " . $e->getMessage());
                return;
            }

            foreach ($response['result']['transfers'] ?? [] as $t) {
                $hash = strtolower($t['hash']);
                if (!isset($existing[$hash]) && !isset($hashes[$hash])) {
                    $hashes[$hash] = $t['metadata']['blockTimestamp'] ?? null;
                }
            }

            $pageKey = $response['result']['pageKey'] ?? null;
        } while ($pageKey);

        if (!$hashes) {
            $io->writeln('  No new transactions.');
            return;
        }

        // Step 2: batch fetch receipts (gasUsed, effectiveGasPrice, blockNumber)
        $receipts = [];
        foreach (array_chunk(array_keys($hashes), 100) as $chunk) {
            $batch = array_values(array_map(
                fn($h, $i) => ['id' => $i, 'jsonrpc' => '2.0', 'method' => 'eth_getTransactionReceipt', 'params' => [$h]],
                $chunk,
                array_keys($chunk)
            ));

            try {
                $results = $this->alchemyRequest($baseUrl, $batch, $io);
            } catch (\Throwable $e) {
                $io->warning("Alchemy receipt batch error: " . $e->getMessage());
                continue;
            }

            foreach ($results as $r) {
                $receipt = $r['result'] ?? null;
                if ($receipt) {
                    $receipts[strtolower($receipt['transactionHash'])] = $receipt;
                }
            }
        }

        // Step 3: batch fetch block timestamps for hashes without metadata timestamp
        $needsBlock = array_filter($receipts, fn($r) => ($hashes[strtolower($r['transactionHash'])] ?? null) === null);
        $blockNumbers = array_unique(array_column($needsBlock, 'blockNumber'));
        $blocks = [];

        foreach (array_chunk(array_values($blockNumbers), 100) as $i => $chunk) {
            $batch = array_map(
                fn($bn, $j) => ['id' => $j, 'jsonrpc' => '2.0', 'method' => 'eth_getBlockByNumber', 'params' => [$bn, false]],
                $chunk,
                array_keys($chunk)
            );

            try {
                $results = $this->alchemyRequest($baseUrl, array_values($batch), $io);
            } catch (\Throwable $e) {
                $io->warning("Alchemy block batch error: " . $e->getMessage());
                continue;
            }

            foreach ($results as $r) {
                $block = $r['result'] ?? null;
                if ($block) {
                    $blocks[$block['number']] = hexdec($block['timestamp']);
                }
            }
        }

        // Step 4: persist
        $imported = 0;
        foreach ($receipts as $hash => $receipt) {
            if (!isset($receipt['effectiveGasPrice'])) {
                continue; // deposit transactions (L1→L2) have no gas price
            }
            $gasUsed     = hexdec($receipt['gasUsed']);
            $gasPriceWei = (string)hexdec($receipt['effectiveGasPrice']);
            $costWei     = bcmul((string)$gasUsed, $gasPriceWei);
            $costNative  = (float)bcdiv($costWei, bcpow('10', '18', 0), 18);

            $entity = new GasTransaction();
            $entity->chain         = $chain;
            $entity->txHash        = $hash;
            $entity->walletAddress = $address;
            $entity->blockNumber   = hexdec($receipt['blockNumber']);
            $entity->gasUsed       = $gasUsed;
            $entity->gasPriceWei   = $gasPriceWei;
            $entity->gasCostNative = $costNative;

            $isoTs = $hashes[$hash] ?? null;
            if ($isoTs) {
                $entity->blockTimestamp = new \DateTimeImmutable($isoTs);
            } elseif (isset($blocks[$receipt['blockNumber']])) {
                $entity->blockTimestamp = new \DateTimeImmutable('@' . $blocks[$receipt['blockNumber']]);
            }

            $this->em->persist($entity);
            $imported++;
        }

        $this->em->flush();
        $io->writeln("  Imported $imported new transactions.");
    }

    private function etherscanRequest(string $url, SymfonyStyle $io, int $maxRetries = 5): array
    {
        $delay = 1;
        for ($attempt = 0; $attempt <= $maxRetries; $attempt++) {
            $data = $this->http->request('GET', $url)->toArray();
            $result = $data['result'] ?? '';
            if (($data['status'] ?? '') === '0' && str_contains(strtolower((string)$result), 'rate limit')) {
                $io->writeln("  [429] Etherscan rate limited, retrying in {$delay}s (attempt $attempt/$maxRetries)...");
                if ($attempt < $maxRetries) {
                    sleep($delay);
                    $delay = min($delay * 2, 30);
                }
                continue;
            }
            return $data;
        }
        return $data;
    }

    private function alchemyRequest(string $baseUrl, array $payload, SymfonyStyle $io, int $maxRetries = 5): array
    {
        $delay = 1;
        for ($attempt = 0; $attempt <= $maxRetries; $attempt++) {
            $response = $this->http->request('POST', $baseUrl, ['json' => $payload]);
            if ($response->getStatusCode() !== 429) {
                return $response->toArray();
            }
            $io->writeln("  [429] Rate limited, retrying in {$delay}s (attempt $attempt/$maxRetries)...");
            if ($attempt < $maxRetries) {
                sleep($delay);
                $delay = min($delay * 2, 30);
            }
        }
        $response->toArray(); // throws
    }

    private function fixMissingTimestamps(Chain $chain, string $baseUrl, SymfonyStyle $io): void
    {
        $rows = $this->em->getConnection()->fetchAllAssociative(
            'SELECT id, block_number FROM gas_transaction WHERE chain_id = ? AND block_timestamp IS NULL',
            [$chain->getId()]
        );

        if (!$rows) {
            return;
        }

        $io->writeln("  Fixing timestamps for " . count($rows) . " transactions...");

        $blockNumbers = array_unique(array_column($rows, 'block_number'));
        $blocks = [];

        foreach (array_chunk($blockNumbers, 100) as $chunk) {
            $batch = array_map(
                fn($bn, $j) => ['id' => $j, 'jsonrpc' => '2.0', 'method' => 'eth_getBlockByNumber', 'params' => ['0x' . dechex($bn), false]],
                $chunk,
                array_keys($chunk)
            );

            try {
                $results = $this->alchemyRequest($baseUrl, array_values($batch), $io);
            } catch (\Throwable $e) {
                $io->warning("Block fetch error: " . $e->getMessage());
                continue;
            }

            foreach ($results as $r) {
                $block = $r['result'] ?? null;
                if ($block) {
                    $blocks[hexdec($block['number'])] = hexdec($block['timestamp']);
                }
            }
        }

        $fixed = 0;
        foreach ($rows as $row) {
            $ts = $blocks[$row['block_number']] ?? null;
            if ($ts === null) continue;

            $this->em->getConnection()->executeStatement(
                'UPDATE gas_transaction SET block_timestamp = ? WHERE id = ?',
                [(new \DateTimeImmutable('@' . $ts))->format('Y-m-d H:i:s'), $row['id']]
            );
            $fixed++;
        }

        if ($fixed) {
            $io->writeln("  Fixed $fixed missing timestamps.");
        }
    }

    private function getExistingHashes(Chain $chain): array
    {
        return $this->em->getConnection()->fetchAllKeyValue(
            'SELECT tx_hash, 1 FROM gas_transaction WHERE chain_id = ?',
            [$chain->getId()]
        );
    }
}
