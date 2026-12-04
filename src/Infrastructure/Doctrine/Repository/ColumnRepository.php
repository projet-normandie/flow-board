<?php

declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Repository;

use App\Domain\Entity\Column;
use App\Domain\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Column>
 */
class ColumnRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Column::class);
    }

    public function createAccessibleQueryBuilder(User $user, bool $seeAll): QueryBuilder
    {
        $qb = $this->createQueryBuilder('c')->orderBy('c.position', 'ASC');

        if (!$seeAll) {
            $qb->join('c.board', 'b')
                ->join('b.project', 'p')
                ->join('p.users', 'u')
                ->andWhere('u = :user')
                ->setParameter('user', $user);
        }

        return $qb;
    }
}
