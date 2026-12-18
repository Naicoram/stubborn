<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Stock d'un sweat-shirt pour une taille donnée.
 */
#[ORM\Entity]
class Stock
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Product::class, inversedBy: 'stocks')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Product $product = null;

    #[ORM\Column(type: 'string', length: 3)]
    private string $size = '';

    #[ORM\Column(type: 'integer')]
    private int $quantity = 0;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProduct(): ?Product
    {
        return $this->product;
    }

    public function setProduct(?Product $product): self
    {
        $this->product = $product;

        return $this;
    }

    public function getSize(): string
    {
        return $this->size;
    }

    public function setSize(string $size): self
    {
        $this->size = $size;

        return $this;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function setQuantity(int $quantity): self
    {
        $this->quantity = $quantity;

        return $this;
    }

    /** Retire des exemplaires du stock. Retourne false si le stock est insuffisant. */
    public function decrease(int $amount): bool
    {
        if ($amount > $this->quantity) {
            return false;
        }
        $this->quantity -= $amount;

        return true;
    }
}
