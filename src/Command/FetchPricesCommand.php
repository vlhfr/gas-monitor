<?php

namespace App\Command;

use App\Entity\GasTransaction;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\HttpClient\HttpClientInterface;

#[AsCommand(name: 'app:fetch-prices', description: 'Fetch historical USD prices for gas transactions')]
class FetchPricesCommand extends Command
{
    private const DEFILLAMA_IDS = [
        'ETH'   => 'coingecko:ethereum',
        'MATIC' => 'coingecko:wmatic',
        'BNB'   => 'coingecko:binancecoin',
        'S'     => 'coingecko:sonic-3',
    ];

    public function __construct(
        private EntityManagerInterface $em,
        private HttpClientInterface $http,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $txs = $this->em->createQuery(
            'SELECT t FROM App\Entity\GasTransaction t
             WHERE t.nativePriceUsd IS NULL AND t.blockTimestamp IS NOT NULL'
        )->getResult();

        if (!$txs) {
            $io->success('All transactions already have USD prices.');
            return Command::SUCCESS;
        }

        // Group by token + UTC day to minimize API calls (one call per token per day)
        $groups  = [];
        $updated = 0;

        foreach ($txs as $tx) {
            /** @var GasTransaction $tx */
            $token = $tx->chain->nativeToken;
            $day   = $tx->blockTimestamp->format('Y-m-d');
            $groups["$token:$day"][] = $tx;
        }

        $priceCache = [];

        foreach ($groups as $key => [$first]) {
            [$token] = explode(':', $key, 2);
            $timestamp = $first->blockTimestamp->getTimestamp();

            if (!isset($priceCache[$key])) {
                $priceCache[$key] = $this->fetchPrice($token, $timestamp, $io);
            }
        }

        foreach ($txs as $tx) {
            /** @var GasTransaction $tx */
            $token = $tx->chain->nativeToken;
            $day   = $tx->blockTimestamp->format('Y-m-d');
            $price = $priceCache["$token:$day"] ?? null;

            if ($price === null) {
                continue;
            }

            $tx->nativePriceUsd = $price;
            $tx->gasCostUsd     = $tx->gasCostNative * $price;
            $updated++;
        }

        $this->em->flush();
        $io->success("Updated $updated transactions with USD prices.");
        return Command::SUCCESS;
    }

    private function fetchPrice(string $token, int $timestamp, SymfonyStyle $io): ?float
    {
        $coinId = self::DEFILLAMA_IDS[$token] ?? null;
        if (!$coinId) {
            return null;
        }

        $io->writeln("  Fetching $token price at timestamp $timestamp...");

        try {
            $data = $this->http->request('GET',
                "https://coins.llama.fi/prices/historical/$timestamp/$coinId"
            )->toArray();

            return $data['coins'][$coinId]['price'] ?? null;
        } catch (\Throwable $e) {
            $io->warning("Could not fetch price for $token at $timestamp: " . $e->getMessage());
            return null;
        }
    }
}
