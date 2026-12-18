<?php

namespace App\Controller;

use App\Entity\Product;
use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

/**
 * Back-office réservé au rôle ROLE_ADMIN (access_control dans security.yaml + contrôle ici).
 */
class AdminController extends AbstractController
{
    private const IMAGE_TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];

    #[Route('/admin', name: 'admin')]
    public function index(ProductRepository $products): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        return $this->render('admin/index.html.twig', [
            'products' => $products->findBy([], ['id' => 'ASC']),
            'sizes' => Product::SIZES,
        ]);
    }

    #[Route('/admin/product/add', name: 'admin_add', methods: ['POST'])]
    public function add(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        if (!$this->checkToken($request)) {
            return $this->redirectToRoute('admin');
        }

        $product = new Product();
        $error = $this->hydrate($product, $request, true);
        if (null !== $error) {
            $this->addFlash('error', $error);

            return $this->redirectToRoute('admin');
        }

        $em->persist($product);
        $em->flush();
        $this->addFlash('success', sprintf('« %s » a été ajouté.', $product->getName()));

        return $this->redirectToRoute('admin');
    }

    #[Route('/admin/product/{id}/update', name: 'admin_update', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function update(int $id, Request $request, ProductRepository $products, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $product = $products->find($id) ?? throw $this->createNotFoundException();
        if (!$this->checkToken($request)) {
            return $this->redirectToRoute('admin');
        }

        $error = $this->hydrate($product, $request, false);
        if (null !== $error) {
            $this->addFlash('error', $error);
            $em->clear(); // on abandonne les modifications partielles

            return $this->redirectToRoute('admin');
        }

        $em->flush();
        $this->addFlash('success', sprintf('« %s » a été modifié.', $product->getName()));

        return $this->redirectToRoute('admin');
    }

    #[Route('/admin/product/{id}/delete', name: 'admin_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(int $id, Request $request, ProductRepository $products, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $product = $products->find($id) ?? throw $this->createNotFoundException();
        if (!$this->checkToken($request)) {
            return $this->redirectToRoute('admin');
        }

        $name = $product->getName();
        $em->remove($product);
        $em->flush();
        $this->addFlash('success', sprintf('« %s » a été supprimé.', $name));

        return $this->redirectToRoute('admin');
    }

    private function checkToken(Request $request): bool
    {
        if ($this->isCsrfTokenValid('admin', (string) $request->request->get('_token'))) {
            return true;
        }
        $this->addFlash('error', 'Session expirée, réessayez.');

        return false;
    }

    /**
     * Applique les champs du formulaire au produit. Retourne un message d'erreur, ou null si tout est valide.
     */
    private function hydrate(Product $product, Request $request, bool $imageRequired): ?string
    {
        $name = trim((string) $request->request->get('name', ''));
        $price = str_replace(',', '.', trim((string) $request->request->get('price', '')));

        if ('' === $name) {
            return 'Le nom est obligatoire.';
        }
        if (!is_numeric($price) || (float) $price <= 0) {
            return 'Le prix doit être un nombre supérieur à 0.';
        }

        $stocks = $request->request->all('stock');
        foreach (Product::SIZES as $size) {
            $quantity = trim((string) ($stocks[$size] ?? '0'));
            if ('' === $quantity) {
                $quantity = '0';
            }
            if (!ctype_digit($quantity)) {
                return sprintf('Le stock %s doit être un nombre entier positif.', $size);
            }
            $product->setStockFor($size, (int) $quantity);
        }

        $file = $request->files->get('image');
        if ($file instanceof UploadedFile && $file->isValid()) {
            $extension = self::IMAGE_TYPES[$file->getMimeType()] ?? null;
            if (null === $extension) {
                return "L'image doit être au format JPG, PNG, WEBP ou GIF.";
            }
            $fileName = bin2hex(random_bytes(6)).'.'.$extension;
            $file->move($this->getParameter('kernel.project_dir').'/public/images', $fileName);
            $product->setImage($fileName);
        } elseif ($imageRequired) {
            return "L'image est obligatoire.";
        }

        $product->setName($name)->setPrice($price)->setFeatured($request->request->getBoolean('featured'));

        return null;
    }
}
