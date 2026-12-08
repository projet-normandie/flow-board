<?php

declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Repository;

use App\Domain\Entity\Card;
use App\Domain\Entity\CardAttachment;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CardAttachment>
 */
class CardAttachmentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CardAttachment::class);
    }

    /**
     * @return CardAttachment[]
     */
    public function findByCard(Card $card): array
    {
        /** @var CardAttachment[] $results */
        $results = $this->createQueryBuilder('a')
            ->where('a.card = :card')
            ->setParameter('card', $card)
            ->orderBy('a.createdAt', 'DESC')
            ->getQuery()
            ->getResult();

        return $results;
    }
}
