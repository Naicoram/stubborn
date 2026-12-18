<?php

namespace App\DataFixtures;

use App\Entity\Product;
use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Données initiales : les 10 sweat-shirts du brief (stock de 5 par taille),
 * un administrateur et un client de test déjà activés.
 */
class AppFixtures extends Fixture
{
    public function __construct(private UserPasswordHasherInterface $hasher)
    {
    }

    public function load(ObjectManager $manager): void
    {
        // [nom, prix, image, mis en avant]
        $catalog = [
            ['Blackbelt', '29.90', '1.jpeg', true],
            ['BlueBelt', '29.90', '2.jpeg', false],
            ['Street', '34.50', '3.jpeg', false],
            ['Pokeball', '45.00', '4.jpeg', true],
            ['PinkLady', '29.90', '5.jpeg', false],
            ['Snow', '32.00', '6.jpeg', false],
            ['Greyback', '28.50', '7.jpeg', false],
            ['BlueCloud', '45.00', '8.jpeg', false],
            ['BornInUsa', '59.90', '9.jpeg', true],
            ['GreenSchool', '42.20', '10.jpeg', false],
        ];

        foreach ($catalog as [$name, $price, $image, $featured]) {
            $product = (new Product())->setName($name)->setPrice($price)->setImage($image)->setFeatured($featured);
            foreach (Product::SIZES as $size) {
                $product->setStockFor($size, 5);
            }
            $manager->persist($product);
        }

        $admin = (new User())
            ->setName('admin')
            ->setEmail('admin@stubborn.test')
            ->setDeliveryAddress('Piccadilly Circus, London W1J 0DA')
            ->setRoles(['ROLE_ADMIN'])
            ->setIsVerified(true);
        $admin->setPassword($this->hasher->hashPassword($admin, 'admin1234'));
        $manager->persist($admin);

        $client = (new User())
            ->setName('client')
            ->setEmail('client@stubborn.test')
            ->setDeliveryAddress('8 rue du bac 54100 Nancy')
            ->setRoles(['ROLE_USER'])
            ->setIsVerified(true);
        $client->setPassword($this->hasher->hashPassword($client, 'client1234'));
        $manager->persist($client);

        $manager->flush();
    }
}
