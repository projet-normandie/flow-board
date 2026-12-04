<?php

declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Repository;

use App\Domain\Entity\Board;
use App\Domain\Entity\Card;
use App\Domain\Entity\Column;
use App\Domain\Entity\Enum\CardPriority;
use App\Domain\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Card>
 */
class CardRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Card::class);
    }

    public function getNextPositionInColumn(Column $column): int
    {
        $result = $this->createQueryBuilder('c')
            ->select('MAX(c.position)')
            ->where('c.column = :column')
            ->setParameter('column', $column)
            ->getQuery()
            ->getSingleScalarResult();

        return ((int) $result) + 1000;
    }

    /**
     * @param int[] $labelIds
     * @return Card[]
     */
    public function findByBoard(
        Board $board,
        ?CardPriority $priority = null,
        array $labelIds = [],
        ?int $assigneeId = null,
    ): array {
        $qb = $this->createQueryBuilder('c')
            ->join('c.column', 'col')
            ->where('col.board = :board')
            ->andWhere('c.closedAt IS NULL')
            ->setParameter('board', $board)
            ->leftJoin('c.labels', 'l')->addSelect('l')
            ->leftJoin('c.assignees', 'u')->addSelect('u')
            ->orderBy('col.position', 'ASC')
            ->addOrderBy('c.position', 'ASC');

        if ($priority !== null) {
            $qb->andWhere('c.priority = :priority')
                ->setParameter('priority', $priority);
        }

        if ($labelIds !== []) {
            $qb->andWhere('l.id IN (:labelIds)')
                ->setParameter('labelIds', $labelIds);
        }

        if ($assigneeId !== null) {
            $qb->andWhere('u.id = :assigneeId')
                ->setParameter('assigneeId', $assigneeId);
        }

        /** @var Card[] $results */
        $results = $qb->getQuery()->getResult();

        return $results;
    }

    /**
     * @return Card[]
     */
    public function findArchivedCards(EntityManagerInterface $entityManager): array
    {
        $filters = $entityManager->getFilters();
        $filtersEnabled = $filters->isEnabled('softdeleteable');

        if ($filtersEnabled) {
            $filters->disable('softdeleteable');
        }

        /** @var Card[] $cards */
        $cards = $this->createQueryBuilder('c')
            ->where('c.deletedAt IS NOT NULL')
            ->orderBy('c.deletedAt', 'DESC')
            ->getQuery()
            ->getResult();

        if ($filtersEnabled) {
            $filters->enable('softdeleteable');
        }

        return $cards;
    }

    /**
     * @return Card[]
     */
    public function findClosedCards(User $user, bool $seeAll): array
    {
        $qb = $this->createQueryBuilder('c')
            ->where('c.closedAt IS NOT NULL')
            ->orderBy('c.closedAt', 'DESC');

        if (!$seeAll) {
            $qb->join('c.column', 'col')
                ->join('col.board', 'b')
                ->join('b.project', 'p')
                ->join('p.users', 'u')
                ->andWhere('u = :user')
                ->setParameter('user', $user);
        }

        /** @var Card[] $cards */
        $cards = $qb->getQuery()->getResult();

        return $cards;
    }
}
