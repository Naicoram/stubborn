<?php

namespace App\Service;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\User;
use App\Repository\OrderRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Orchestre un achat : démarre le paiement Stripe, puis, au retour,
 * enregistre la commande, décrémente les stocks et vide le panier.
 */
class CheckoutService
{
    public function __construct(
        private CartService $cart,
        private StripeService $stripe,
        private EntityManagerInterface $em,
        private OrderRepository $orders
    ) {
    }

    /**
     * Crée la session Stripe et retourne l'URL de paiement.
     *
     * @throws \LogicException panier vide
     */
    public function startPayment(string $successUrl, string $cancelUrl, ?string $customerEmail = null): string
    {
        if ($this->cart->isEmpty()) {
            throw new \LogicException('Le panier est vide.');
        }

        $session = $this->stripe->createCheckoutSession(
            $this->cart->getItems(),
            $successUrl,
            $cancelUrl,
            $customerEmail
        );

        return (string) $session->url;
    }

    /**
     * Finalise la commande après le retour de Stripe.
     * Idempotent : recharger la page de succès ne crée pas une seconde commande.
     *
     * @throws \RuntimeException panier vide, paiement non confirmé ou stock insuffisant
     */
    public function completeOrder(User $user, string $stripeSessionId): Order
    {
        $existing = $this->orders->findOneBy(['stripeSessionId' => $stripeSessionId]);
        if (null !== $existing) {
            if ($existing->getUser() !== $user) {
                throw new \RuntimeException('Cette commande ne vous appartient pas.');
            }

            return $existing;
        }

        $items = $this->cart->getItems();
        if ([] === $items) {
            throw new \RuntimeException('Le panier est vide.');
        }

        if (!$this->stripe->isPaid($stripeSessionId, $this->cart->getTotalInCents())) {
            throw new \RuntimeException("Le paiement n'a pas été confirmé par Stripe.");
        }

        // 1) on vérifie tous les stocks avant de modifier quoi que ce soit
        foreach ($items as $item) {
            $stock = $item['product']->getStock($item['size']);
            if (null === $stock || $stock->getQuantity() < $item['quantity']) {
                throw new \RuntimeException(sprintf(
                    'Stock insuffisant pour %s (%s). Contactez-nous pour un remboursement.',
                    $item['product']->getName(),
                    $item['size']
                ));
            }
        }

        // 2) on construit la commande et on décrémente les stocks
        $order = (new Order())
            ->setUser($user)
            ->setStripeSessionId($stripeSessionId)
            ->setTotal($this->cart->getTotal());

        foreach ($items as $item) {
            $item['product']->getStock($item['size'])->decrease($item['quantity']);
            $order->addItem(
                (new OrderItem())
                    ->setProductName($item['product']->getName())
                    ->setSize($item['size'])
                    ->setUnitPrice($item['unitPrice'])
                    ->setQuantity($item['quantity'])
            );
        }

        $this->em->persist($order);
        $this->em->flush();
        $this->cart->clear();

        return $order;
    }
}
