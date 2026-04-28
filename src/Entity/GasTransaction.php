<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'gas_transaction')]
#[ORM\UniqueConstraint(columns: ['chain_id', 'tx_hash'])]
#[ORM\Index(columns: ['chain_id', 'block_timestamp'])]
class GasTransaction
{
    #[ORM\Id, ORM\Column, ORM\GeneratedValue]
    private int $id;

    #[ORM\ManyToOne(targetEntity: Chain::class)]
    #[ORM\JoinColumn(nullable: false)]
    public Chain $chain;

    #[ORM\Column(length: 66)]
    public string $txHash;

    #[ORM\Column(length: 42, nullable: true)]
    public ?string $walletAddress = null;

    #[ORM\Column]
    public int $blockNumber;

    #[ORM\Column(nullable: true)]
    public ?\DateTimeImmutable $blockTimestamp = null;

    #[ORM\Column]
    public int $gasUsed;

    /** Gas price in wei (string to avoid overflow) */
    #[ORM\Column(length: 40)]
    public string $gasPriceWei;

    /** Total gas cost in native token (ETH or MATIC) */
    #[ORM\Column(type: 'float')]
    public float $gasCostNative;

    /** USD price of native token at transaction time */
    #[ORM\Column(type: 'float', nullable: true)]
    public ?float $nativePriceUsd = null;

    /** Total gas cost in USD */
    #[ORM\Column(type: 'float', nullable: true)]
    public ?float $gasCostUsd = null;

    public function getId(): int { return $this->id; }
}
