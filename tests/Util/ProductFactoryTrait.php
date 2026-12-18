<?php

namespace App\Tests\Util;

use App\Entity\Product;
use App\Repository\ProductRepository;
use App\Service\CartService;
use PHPUnit\Framework\MockObject\MockObject;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * Outils communs aux tests : faux produits (sans base de données) et panier en session simulée.
 */
trait ProductFactoryTrait
{
    /** Crée un sweat-shirt avec un id et le même stock dans toutes les tailles. */
    private function makeProduct(int $id, string $name, float $price, int $stockPerSize = 5): Product
    {
        $product = (new Product())->setName($name)->setPrice($price)->setImage($id.'.jpeg');
        foreach (Product::SIZES as $size) {
            $product->setStockFor($size, $stockPerSize);
        }
        $property = new \ReflectionProperty(Product::class, 'id');
        $property->setAccessible(true);
        $property->setValue($product, $id);

        return $product;
    }

    /** @param Product[] $products */
    private function makeRepository(array $products): ProductRepository|MockObject
    {
        $byId = [];
        foreach ($products as $product) {
            $byId[$product->getId()] = $product;
        }
        $repository = $this->createMock(ProductRepository::class);
        $repository->method('find')->willReturnCallback(fn ($id) => $byId[$id] ?? null);

        return $repository;
    }

    /** @param Product[] $products */
    private function makeCart(array $products): CartService
    {
        $request = new Request();
        $request->setSession(new Session(new MockArraySessionStorage()));
        $stack = new RequestStack();
        $stack->push($request);

        return new CartService($stack, $this->makeRepository($products));
    }
}
