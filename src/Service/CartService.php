<?php

namespace App\Service;

use App\Entity\Product;
use App\Repository\ProductRepository;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * Panier stocké en session : une ligne par couple (produit, taille) avec une quantité.
 * Seuls l'identifiant du produit, la taille et la quantité sont gardés en session ;
 * les noms et prix sont relus en base à chaque affichage.
 */
class CartService
{
    private const SESSION_KEY = 'cart';

    public function __construct(
        private RequestStack $requestStack,
        private ProductRepository $products
    ) {
    }

    /**
     * Ajoute un sweat-shirt (ou augmente sa quantité s'il est déjà dans le panier).
     *
     * @throws \InvalidArgumentException taille ou quantité invalide
     * @throws \RuntimeException         stock insuffisant
     */
    public function add(Product $product, string $size, int $quantity = 1): void
    {
        if (!in_array($size, Product::SIZES, true)) {
            throw new \InvalidArgumentException('Taille invalide.');
        }
        if ($quantity < 1) {
            throw new \InvalidArgumentException('Quantité invalide.');
        }

        $cart = $this->read();
        $key = self::makeKey($product, $size);
        $newQuantity = ($cart[$key]['quantity'] ?? 0) + $quantity;

        if ($newQuantity > $product->getStockFor($size)) {
            throw new \RuntimeException('Stock insuffisant pour cette taille.');
        }

        $cart[$key] = [
            'productId' => $product->getId(),
            'size' => $size,
            'quantity' => $newQuantity,
        ];
        $this->write($cart);
    }

    /** Retire une ligne entière du panier (clé renvoyée par getItems()). */
    public function remove(string $key): void
    {
        $cart = $this->read();
        unset($cart[$key]);
        $this->write($cart);
    }

    public function clear(): void
    {
        $this->write([]);
    }

    /**
     * @return array<int, array{key: string, product: Product, size: string, quantity: int, unitPrice: float, subtotal: float}>
     */
    public function getItems(): array
    {
        $items = [];
        foreach ($this->read() as $key => $line) {
            $product = $this->products->find($line['productId']);
            if (null === $product) {
                continue; // produit supprimé depuis : on l'ignore
            }
            $items[] = [
                'key' => (string) $key,
                'product' => $product,
                'size' => $line['size'],
                'quantity' => $line['quantity'],
                'unitPrice' => $product->getPrice(),
                'subtotal' => round($product->getPrice() * $line['quantity'], 2),
            ];
        }

        return $items;
    }

    /** Total en euros. */
    public function getTotal(): float
    {
        return $this->getTotalInCents() / 100;
    }

    /** Total en centimes (évite les erreurs d'arrondi des flottants, utilisé pour Stripe). */
    public function getTotalInCents(): int
    {
        $total = 0;
        foreach ($this->getItems() as $item) {
            $total += (int) round($item['unitPrice'] * 100) * $item['quantity'];
        }

        return $total;
    }

    /** Nombre total d'articles (quantités cumulées). */
    public function count(): int
    {
        return array_sum(array_column($this->read(), 'quantity'));
    }

    public function isEmpty(): bool
    {
        return [] === $this->getItems();
    }

    private static function makeKey(Product $product, string $size): string
    {
        return $product->getId().'-'.$size;
    }

    private function session(): SessionInterface
    {
        return $this->requestStack->getSession();
    }

    private function read(): array
    {
        return $this->session()->get(self::SESSION_KEY, []);
    }

    private function write(array $cart): void
    {
        $this->session()->set(self::SESSION_KEY, $cart);
    }
}
