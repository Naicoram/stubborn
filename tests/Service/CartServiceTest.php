<?php

namespace App\Tests\Service;

use App\Tests\Util\ProductFactoryTrait;
use PHPUnit\Framework\TestCase;

/**
 * Tests unitaires du panier : ajout, suppression, total, stock.
 */
class CartServiceTest extends TestCase
{
    use ProductFactoryTrait;

    public function testNewCartIsEmpty(): void
    {
        $cart = $this->makeCart([]);

        $this->assertTrue($cart->isEmpty());
        $this->assertSame(0, $cart->count());
        $this->assertSame(0.0, $cart->getTotal());
    }

    public function testAddProductToCart(): void
    {
        $blackbelt = $this->makeProduct(1, 'Blackbelt', 29.90);
        $cart = $this->makeCart([$blackbelt]);

        $cart->add($blackbelt, 'M');

        $items = $cart->getItems();
        $this->assertCount(1, $items);
        $this->assertSame('Blackbelt', $items[0]['product']->getName());
        $this->assertSame('M', $items[0]['size']);
        $this->assertSame(1, $items[0]['quantity']);
        $this->assertEqualsWithDelta(29.90, $cart->getTotal(), 0.001);
    }

    public function testAddingSameProductAndSizeIncreasesQuantity(): void
    {
        $blackbelt = $this->makeProduct(1, 'Blackbelt', 29.90);
        $cart = $this->makeCart([$blackbelt]);

        $cart->add($blackbelt, 'M');
        $cart->add($blackbelt, 'M');

        $this->assertCount(1, $cart->getItems());
        $this->assertSame(2, $cart->count());
        $this->assertEqualsWithDelta(59.80, $cart->getTotal(), 0.001);
    }

    public function testSameProductInTwoSizesMakesTwoLines(): void
    {
        $blackbelt = $this->makeProduct(1, 'Blackbelt', 29.90);
        $cart = $this->makeCart([$blackbelt]);

        $cart->add($blackbelt, 'S');
        $cart->add($blackbelt, 'L');

        $this->assertCount(2, $cart->getItems());
    }

    public function testTotalWithSeveralProducts(): void
    {
        $blackbelt = $this->makeProduct(1, 'Blackbelt', 29.90);
        $pokeball = $this->makeProduct(4, 'Pokeball', 45.00);
        $greyback = $this->makeProduct(7, 'Greyback', 28.50);
        $cart = $this->makeCart([$blackbelt, $pokeball, $greyback]);

        $cart->add($blackbelt, 'M');
        $cart->add($pokeball, 'L');
        $cart->add($greyback, 'XS');

        $this->assertEqualsWithDelta(103.40, $cart->getTotal(), 0.001);
        $this->assertSame(10340, $cart->getTotalInCents());
    }

    public function testRemoveItemUpdatesTotal(): void
    {
        $blackbelt = $this->makeProduct(1, 'Blackbelt', 29.90);
        $pokeball = $this->makeProduct(4, 'Pokeball', 45.00);
        $cart = $this->makeCart([$blackbelt, $pokeball]);
        $cart->add($blackbelt, 'M');
        $cart->add($pokeball, 'L');

        $keyToRemove = $cart->getItems()[0]['key'];
        $cart->remove($keyToRemove);

        $items = $cart->getItems();
        $this->assertCount(1, $items);
        $this->assertSame('Pokeball', $items[0]['product']->getName());
        $this->assertEqualsWithDelta(45.00, $cart->getTotal(), 0.001);
    }

    public function testClearEmptiesCart(): void
    {
        $blackbelt = $this->makeProduct(1, 'Blackbelt', 29.90);
        $cart = $this->makeCart([$blackbelt]);
        $cart->add($blackbelt, 'M');

        $cart->clear();

        $this->assertTrue($cart->isEmpty());
    }

    public function testInvalidSizeIsRejected(): void
    {
        $blackbelt = $this->makeProduct(1, 'Blackbelt', 29.90);
        $cart = $this->makeCart([$blackbelt]);

        $this->expectException(\InvalidArgumentException::class);
        $cart->add($blackbelt, 'XXL');
    }

    public function testCannotAddMoreThanStock(): void
    {
        $blackbelt = $this->makeProduct(1, 'Blackbelt', 29.90, 2);
        $cart = $this->makeCart([$blackbelt]);
        $cart->add($blackbelt, 'M');
        $cart->add($blackbelt, 'M');

        $this->expectException(\RuntimeException::class);
        $cart->add($blackbelt, 'M'); // 3e exemplaire alors que le stock est de 2
    }

    public function testCannotAddOutOfStockSize(): void
    {
        $blackbelt = $this->makeProduct(1, 'Blackbelt', 29.90);
        $blackbelt->setStockFor('XL', 0);
        $cart = $this->makeCart([$blackbelt]);

        $this->expectException(\RuntimeException::class);
        $cart->add($blackbelt, 'XL');
    }
}
