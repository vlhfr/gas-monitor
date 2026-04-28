<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'chain')]
class Chain
{
    #[ORM\Id, ORM\Column, ORM\GeneratedValue]
    private int $id;

    #[ORM\Column(length: 64, unique: true)]
    public string $slug;

    #[ORM\Column(length: 64)]
    public string $name;

    #[ORM\Column(length: 8)]
    public string $nativeToken;

    #[ORM\Column]
    public int $chainId;

    #[ORM\Column(length: 64, nullable: true)]
    public ?string $alchemyNetwork = null;

    public function getId(): int { return $this->id; }
}
