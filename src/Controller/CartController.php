<?php

namespace App\Controller;

use App\Repository\ProductRepository;
use App\Service\CartService;
use App\Service\CheckoutService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class CartController extends AbstractController
{
    #[Route('/cart', name: 'cart')]
    public function index(CartService $cart): Response
    {
        return $this->render('cart/index.html.twig', [
            'items' => $cart->getItems(),
            'total' => $cart->getTotal(),
        ]);
    }

    #[Route('/cart/add/{id}', name: 'cart_add', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function add(int $id, Request $request, CartService $cart, ProductRepository $products): Response
    {
        $product = $products->find($id);
        if (null === $product) {
            throw $this->createNotFoundException();
        }
        if (!$this->isCsrfTokenValid('cart_add', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Session expirée, réessayez.');

            return $this->redirectToRoute('product_show', ['id' => $id]);
        }

        try {
            $cart->add($product, (string) $request->request->get('size'));
            $this->addFlash('success', sprintf('%s a été ajouté au panier.', $product->getName()));

            return $this->redirectToRoute('cart');
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('product_show', ['id' => $id]);
        }
    }

    #[Route('/cart/remove', name: 'cart_remove', methods: ['POST'])]
    public function remove(Request $request, CartService $cart): Response
    {
        if ($this->isCsrfTokenValid('cart_remove', (string) $request->request->get('_token'))) {
            $cart->remove((string) $request->request->get('key'));
        }

        return $this->redirectToRoute('cart');
    }

    /** « Finaliser ma commande » : redirige vers la page de paiement Stripe. */
    #[Route('/cart/checkout', name: 'cart_checkout', methods: ['POST'])]
    public function checkout(Request $request, CheckoutService $checkout): Response
    {
        if (!$this->isCsrfTokenValid('cart_checkout', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Session expirée, réessayez.');

            return $this->redirectToRoute('cart');
        }

        $success = $this->generateUrl('payment_success', [], UrlGeneratorInterface::ABSOLUTE_URL)
            .'?session_id={CHECKOUT_SESSION_ID}';
        $cancel = $this->generateUrl('payment_cancel', [], UrlGeneratorInterface::ABSOLUTE_URL);

        try {
            return $this->redirect($checkout->startPayment($success, $cancel, $this->getUser()->getEmail()));
        } catch (\LogicException $e) {
            $this->addFlash('error', $e->getMessage());
        } catch (\Throwable $e) {
            $this->addFlash('error', 'Le paiement est momentanément indisponible. Vérifiez votre clé Stripe de test.');
            if ($this->getParameter('kernel.debug')) {
                $this->addFlash('info', $e->getMessage());
            }
        }

        return $this->redirectToRoute('cart');
    }

    /** Retour de Stripe après paiement : enregistre la commande. */
    #[Route('/payment/success', name: 'payment_success')]
    public function success(Request $request, CheckoutService $checkout): Response
    {
        $sessionId = (string) $request->query->get('session_id', '');
        if ('' === $sessionId) {
            return $this->redirectToRoute('cart');
        }

        try {
            $order = $checkout->completeOrder($this->getUser(), $sessionId);
        } catch (\RuntimeException $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('cart');
        }

        return $this->render('cart/success.html.twig', ['order' => $order]);
    }

    #[Route('/payment/cancel', name: 'payment_cancel')]
    public function cancel(): Response
    {
        $this->addFlash('warning', 'Paiement annulé. Votre panier a été conservé.');

        return $this->redirectToRoute('cart');
    }
}
