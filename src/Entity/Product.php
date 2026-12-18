<?php

namespace App\Entity;

use App\Repository\ProductRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * Un sweat-shirt. Le prix est identique pour toutes les tailles ;
 * le stock est porté par l'entité Stock (une ligne par taille).
 */
#[ORM\Entity(repositoryClass: ProductRepository::class)]
class Product
{
    public const SIZES = ['XS', 'S', 'M', 'L', 'XL'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(type: 'string', length: 120)]
    private string $name = '';

    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
    private string $price = '0.00';

    /** Nom du fichier image dans public/images */
    #[ORM\Column(type: 'string', length: 255)]
    private string $image = '';

    /** Mis en avant sur la page d'accueil */
    #[ORM\Column(type: 'boolean')]
    private bool $featured = false;

    #[ORM\OneToMany(mappedBy: 'product', targetEntity: Stock::class, cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $stocks;

    public function __construct()
    {
        $this->stocks = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    public function getPrice(): float
    {
        return (float) $this->price;
    }

    public function setPrice(float|string $price): self
    {
        $this->price = number_format((float) $price, 2, '.', '');

        return $this;
    }

    public function getImage(): string
    {
        return $this->image;
    }

    public function setImage(string $image): self
    {
        $this->image = $image;

        return $this;
    }

    public function isFeatured(): bool
    {
        return $this->featured;
    }

    public function setFeatured(bool $featured): self
    {
        $this->featured = $featured;

        return $this;
    }

    /** @return Collection<int, Stock> */
    public function getStocks(): Collection
    {
        return $this->stocks;
    }

    public function getStock(string $size): ?Stock
    {
        foreach ($this->stocks as $stock) {
            if ($stock->getSize() === $size) {
                return $stock;
            }
        }

        return null;
    }

    /** Nombre d'exemplaires disponibles pour une taille (0 si inconnue). */
    public function getStockFor(string $size): int
    {
        return $this->getStock($size)?->getQuantity() ?? 0;
    }

    /** Définit le stock d'une taille (crée la ligne si besoin). */
    public function setStockFor(string $size, int $quantity): self
    {
        $stock = $this->getStock($size);
        if (null === $stock) {
            $stock = (new Stock())->setProduct($this)->setSize($size);
            $this->stocks->add($stock);
        }
        $stock->setQuantity(max(0, $quantity));

        return $this;
    }
}
