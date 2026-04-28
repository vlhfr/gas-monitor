<?php

namespace App\Command;

use App\Entity\Chain;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:seed-chains', description: 'Insert supported chains into the database')]
class SeedChainsCommand extends Command
{
    private const CHAINS = [
        [
            'slug'           => 'mainnet',
            'name'           => 'Ethereum',
            'nativeToken'    => 'ETH',
            'chainId'        => 1,
            'alchemyNetwork' => 'eth-mainnet',
        ],
        [
            'slug'           => 'arbitrum',
            'name'           => 'Arbitrum',
            'nativeToken'    => 'ETH',
            'chainId'        => 42161,
            'alchemyNetwork' => 'arb-mainnet',
        ],
        [
            'slug'           => 'base',
            'name'           => 'Base',
            'nativeToken'    => 'ETH',
            'chainId'        => 8453,
            'alchemyNetwork' => 'base-mainnet',
        ],
        [
            'slug'           => 'optimism',
            'name'           => 'Optimism',
            'nativeToken'    => 'ETH',
            'chainId'        => 10,
            'alchemyNetwork' => 'opt-mainnet',
        ],
        [
            'slug'           => 'polygon',
            'name'           => 'Polygon',
            'nativeToken'    => 'MATIC',
            'chainId'        => 137,
            'alchemyNetwork' => 'polygon-mainnet',
        ],
        [
            'slug'           => 'bnb',
            'name'           => 'BNB Chain',
            'nativeToken'    => 'BNB',
            'chainId'        => 56,
            'alchemyNetwork' => 'bnb-mainnet',
        ],
        [
            'slug'           => 'unichain',
            'name'           => 'Unichain',
            'nativeToken'    => 'ETH',
            'chainId'        => 130,
            'alchemyNetwork' => 'unichain-mainnet',
        ],
        [
            'slug'           => 'sonic',
            'name'           => 'Sonic',
            'nativeToken'    => 'S',
            'chainId'        => 146,
            'alchemyNetwork' => 'sonic-mainnet',
        ],
    ];

    public function __construct(private EntityManagerInterface $em)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io   = new SymfonyStyle($input, $output);
        $repo = $this->em->getRepository(Chain::class);

        foreach (self::CHAINS as $data) {
            if ($repo->findOneBy(['slug' => $data['slug']])) {
                $io->writeln("  Skipping {$data['name']} (already exists)");
                continue;
            }

            $chain                = new Chain();
            $chain->slug          = $data['slug'];
            $chain->name          = $data['name'];
            $chain->nativeToken   = $data['nativeToken'];
            $chain->chainId       = $data['chainId'];
            $chain->alchemyNetwork = $data['alchemyNetwork'];

            $this->em->persist($chain);
            $io->writeln("  Added {$data['name']}");
        }

        $this->em->flush();
        $io->success('Chains seeded.');
        return Command::SUCCESS;
    }
}
