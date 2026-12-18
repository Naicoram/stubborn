<?php

namespace App\Service;

use Stripe\Checkout\Session;
use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;

/**
 * Service Stripe : crée une session de paiement (Checkout) et vérifie qu'elle a bien été payée.
 * Utilisé avec une clé secrète de TEST (sk_test_...) : aucun vrai paiement n'est effectué.
 */
class StripeService
{
    public function __construct(private string $secretKey)
    {
    }

    /**
     * Transforme les lignes du panier au format attendu par Stripe (montants en centimes).
     *
     * @param array<int, array{product: \App\Entity\Product, size: string, quantity: int, unitPrice: float}> $cartItems
     */
    public function buildLineItems(array $cartItems): array
    {
        $lineItems = [];
        foreach ($cartItems as $item) {
            $lineItems[] = [
                'price_data' => [
                    'currency' => 'eur',
                    'unit_amount' => (int) round($item['unitPrice'] * 100),
                    'product_data' => [
                        'name' => sprintf('%s (taille %s)', $item['product']->getName(), $item['size']),
                    ],
                ],
                'quantity' => $item['quantity'],
            ];
        }

        return $lineItems;
    }

    /**
     * Crée la session de paiement ; l'utilisateur est ensuite redirigé vers $session->url.
     *
     * @throws ApiErrorException
     */
    public function createCheckoutSession(array $cartItems, string $successUrl, string $cancelUrl, ?string $customerEmail = null): Session
    {
        $params = [
            'mode' => 'payment',
            'line_items' => $this->buildLineItems($cartItems),
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
        ];
        if (null !== $customerEmail) {
            $params['customer_email'] = $customerEmail;
        }

        return $this->client()->checkout->sessions->create($params);
    }

    /**
     * Vérifie auprès de Stripe que la session est payée ET que le montant correspond au panier.
     */
    public function isPaid(string $sessionId, int $expectedAmountInCents): bool
    {
        try {
            $session = $this->client()->checkout->sessions->retrieve($sessionId);
        } catch (ApiErrorException) {
            return false;
        }

        return 'paid' === $session->payment_status
            && (int) $session->amount_total === $expectedAmountInCents;
    }

    private function client(): StripeClient
    {
        return new StripeClient($this->secretKey);
    }
}
