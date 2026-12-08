<?php

declare(strict_types=1);

namespace App\Infrastructure\Doctrine\EventListener;

use App\Domain\Entity\CardAttachment;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Events;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;

/**
 * Deletes the stored file once its CardAttachment row is really removed
 * (manual delete, or hard delete cascading from a Board). Soft-deleting a
 * Card keeps its attachments, so their files stay available for restore.
 */
#[AsEntityListener(event: Events::postRemove, entity: CardAttachment::class)]
final class CardAttachmentFileRemovalListener
{
    public function __construct(
        #[Target('card_file.storage')]
        private readonly FilesystemOperator $storage,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function postRemove(CardAttachment $attachment): void
    {
        try {
            $this->storage->delete($attachment->getPath());
        } catch (FilesystemException $e) {
            $this->logger->warning('Unable to delete card attachment file {path}: {message}', [
                'path' => $attachment->getPath(),
                'message' => $e->getMessage(),
            ]);
        }
    }
}
