<?php

namespace App\Repository;

use App\Entity\Product;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @method Product|null find($id, $lockMode = null, $lockVersion = null)
 * @method Product[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class ProductRepository extends ServiceEntityRepository
{
    /** Fourchettes de prix proposées dans le filtre de la boutique : clé => [min, max]. */
    public const PRICE_RANGES = [
        '10-29' => [10, 29],
        '29-35' => [29, 35],
        '35-50' => [35, 50],
    ];

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Product::class);
    }

    /**
     * Produits dont le prix est compris dans la fourchette (min inclus, max exclu,
     * sauf pour la dernière fourchette où max est inclus).
     *
     * @return Product[]
     */
    public function findByPriceRange(?string $rangeKey): array
    {
        $qb = $this->createQueryBuilder('p')->orderBy('p.id', 'ASC');

        if (null !== $rangeKey && isset(self::PRICE_RANGES[$rangeKey])) {
            [$min, $max] = self::PRICE_RANGES[$rangeKey];
            $operator = '35-50' === $rangeKey ? '<=' : '<';
            $qb->andWhere('p.price >= :min')
                ->andWhere('p.price '.$operator.' :max')
                ->setParameter('min', $min)
                ->setParameter('max', $max);
        }

        return $qb->getQuery()->getResult();
    }
}
