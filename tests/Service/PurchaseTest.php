<?php

namespace App\Tests\Service;

use App\Entity\Order;
use App\Entity\User;
use App\Repository\OrderRepository;
use App\Service\CheckoutService;
use App\Service\StripeService;
use App\Tests\Util\ProductFactoryTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

/**
 * Tests unitaires d'un achat. Stripe est simulé : aucun appel réseau n'est fait.
 */
class PurchaseTest extends TestCase
{
    use ProductFactoryTrait;

    private function makeUser(): User
    {
        return (new User())->setName('client')->setEmail('client@stubborn.test')->setDeliveryAddress('8 rue du bac 54100 Nancy');
    }

    public function testStripeLineItemsUseCentsAndProductNames(): void
    {
        $blackbelt = $this->makeProduct(1, 'Blackbelt', 29.90);
        $cart = $this->makeCart([$blackbelt]);
        $cart->add($blackbelt, 'M');
        $cart->add($blackbelt, 'M');

        $lineItems = (new StripeService('sk_test_fake'))->buildLineItems($cart->getItems());

        $this->assertCount(1, $lineItems);
        $this->assertSame('eur', $lineItems[0]['price_data']['currency']);
        $this->assertSame(2990, $lineItems[0]['price_data']['unit_amount']);
        $this->assertSame('Blackbelt (taille M)', $lineItems[0]['price_data']['product_data']['name']);
        $this->assertSame(2, $lineItems[0]['quantity']);
    }

    public function testSuccessfulPurchaseCreatesOrderUpdatesStockAndClearsCart(): void
    {
        $blackbelt = $this->makeProduct(1, 'Blackbelt', 29.90, 5);
        $pokeball = $this->makeProduct(4, 'Pokeball', 45.00, 5);
        $cart = $this->makeCart([$blackbelt, $pokeball]);
        $cart->add($blackbelt, 'M');
        $cart->add($blackbelt, 'M');
        $cart->add($pokeball, 'L');
        $user = $this->makeUser();

        $stripe = $this->createMock(StripeService::class);
        $stripe->expects($this->once())
            ->method('isPaid')
            ->with('cs_test_123', 10480) // 2 x 29,90 + 45,00
            ->willReturn(true);

        $orders = $this->createMock(OrderRepository::class);
        $orders->method('findOneBy')->willReturn(null);

        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->once())->method('persist')->with($this->isInstanceOf(Order::class));
        $em->expects($this->once())->method('flush');

        $order = (new CheckoutService($cart, $stripe, $em, $orders))->completeOrder($user, 'cs_test_123');

        $this->assertEqualsWithDelta(104.80, $order->getTotal(), 0.001);
        $this->assertSame('cs_test_123', $order->getStripeSessionId());
        $this->assertSame($user, $order->getUser());
        $this->assertCount(2, $order->getItems());
        $this->assertSame(3, $blackbelt->getStockFor('M'), 'Le stock de Blackbelt M doit passer de 5 à 3');
        $this->assertSame(4, $pokeball->getStockFor('L'), 'Le stock de Pokeball L doit passer de 5 à 4');
        $this->assertSame(5, $blackbelt->getStockFor('S'), 'Les autres tailles ne changent pas');
        $this->assertTrue($cart->isEmpty(), 'Le panier doit être vidé après achat');
    }

    public function testUnpaidSessionDoesNotCreateOrder(): void
    {
        $blackbelt = $this->makeProduct(1, 'Blackbelt', 29.90, 5);
        $cart = $this->makeCart([$blackbelt]);
        $cart->add($blackbelt, 'M');

        $stripe = $this->createMock(StripeService::class);
        $stripe->method('isPaid')->willReturn(false);
        $orders = $this->createMock(OrderRepository::class);
        $orders->method('findOneBy')->willReturn(null);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->never())->method('persist');
        $em->expects($this->never())->method('flush');

        try {
            (new CheckoutService($cart, $stripe, $em, $orders))->completeOrder($this->makeUser(), 'cs_test_unpaid');
            $this->fail('Une exception était attendue : paiement non confirmé.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('paiement', $e->getMessage());
        }

        $this->assertSame(5, $blackbelt->getStockFor('M'), 'Le stock ne doit pas changer');
        $this->assertFalse($cart->isEmpty(), 'Le panier doit être conservé');
    }

    public function testEmptyCartCannotBeCheckedOut(): void
    {
        $cart = $this->makeCart([]);
        $stripe = $this->createMock(StripeService::class);
        $orders = $this->createMock(OrderRepository::class);
        $orders->method('findOneBy')->willReturn(null);
        $em = $this->createMock(EntityManagerInterface::class);
        $checkout = new CheckoutService($cart, $stripe, $em, $orders);

        $this->expectException(\LogicException::class);
        $checkout->startPayment('http://localhost/success', 'http://localhost/cancel');
    }

    public function testReloadingSuccessPageDoesNotCreateSecondOrder(): void
    {
        $user = $this->makeUser();
        $existing = (new Order())->setUser($user)->setStripeSessionId('cs_test_123')->setTotal(29.90);

        $orders = $this->createMock(OrderRepository::class);
        $orders->method('findOneBy')->with(['stripeSessionId' => 'cs_test_123'])->willReturn($existing);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->never())->method('persist');
        $stripe = $this->createMock(StripeService::class);
        $stripe->expects($this->never())->method('isPaid');

        $order = (new CheckoutService($this->makeCart([]), $stripe, $em, $orders))->completeOrder($user, 'cs_test_123');

        $this->assertSame($existing, $order);
    }
}
