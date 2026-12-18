<?php

namespace App\Controller;

use App\Repository\ProductRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class HomeController extends AbstractController
{
    /** Page d'accueil : présentation de la société et 3 sweat-shirts mis en avant. */
    #[Route('/', name: 'home')]
    public function index(ProductRepository $products): Response
    {
        return $this->render('home/index.html.twig', [
            'featured' => $products->findBy(['featured' => true], ['id' => 'ASC'], 3),
        ]);
    }

    /** Liste de tous les sweat-shirts, filtrable par fourchette de prix. */
    #[Route('/products', name: 'products')]
    public function products(Request $request, ProductRepository $products): Response
    {
        $range = (string) $request->query->get('range', '');
        if (!isset(ProductRepository::PRICE_RANGES[$range])) {
            $range = '';
        }

        return $this->render('shop/products.html.twig', [
            'products' => $products->findByPriceRange('' === $range ? null : $range),
            'range' => $range,
        ]);
    }

    /** Fiche d'un sweat-shirt avec choix de la taille. */
    #[Route('/product/{id}', name: 'product_show', requirements: ['id' => '\d+'])]
    public function show(int $id, ProductRepository $products): Response
    {
        $product = $products->find($id);
        if (null === $product) {
            throw $this->createNotFoundException('Ce sweat-shirt est introuvable.');
        }

        return $this->render('shop/product.html.twig', ['product' => $product]);
    }
}
