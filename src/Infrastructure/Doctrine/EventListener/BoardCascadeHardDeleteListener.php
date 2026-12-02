<?php

declare(strict_types=1);

namespace App\Infrastructure\Doctrine\EventListener;

use App\Domain\Entity\Board;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Event\PreRemoveEventArgs;
use Doctrine\ORM\Events;
use Gedmo\SoftDeleteable\SoftDeleteableListener;

/**
 * Removing a Board must hard-delete its Columns and Cards, even though Card
 * is Gedmo SoftDeleteable: the softdeleteable listener intercepts the cascade
 * and turns it into an UPDATE, which leaves rows referencing the
 * about-to-be-deleted Column and breaks the FK constraint. Disable it for the
 * duration of the flush that removes the Board.
 */
#[AsDoctrineListener(event: Events::preRemove)]
#[AsDoctrineListener(event: Events::postFlush)]
final class BoardCascadeHardDeleteListener
{
    private bool $suppressed = false;

    public function __construct(private readonly SoftDeleteableListener $softDeleteableListener)
    {
    }

    public function preRemove(PreRemoveEventArgs $args): void
    {
        if ($this->suppressed || !$args->getObject() instanceof Board) {
            return;
        }

        $args->getObjectManager()->getEventManager()->removeEventListener(Events::onFlush, $this->softDeleteableListener);
        $this->suppressed = true;
    }

    public function postFlush(PostFlushEventArgs $args): void
    {
        if (!$this->suppressed) {
            return;
        }

        $args->getObjectManager()->getEventManager()->addEventListener(Events::onFlush, $this->softDeleteableListener);
        $this->suppressed = false;
    }
}
