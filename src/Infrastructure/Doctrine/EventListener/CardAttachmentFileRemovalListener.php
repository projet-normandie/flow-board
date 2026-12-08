<?php

declare(strict_types=1);

namespace App\Infrastructure\Doctrine\EventListener;

use App\Domain\Entity\Card;
use App\Domain\Entity\CardAttachment;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PostRemoveEventArgs;
use Doctrine\ORM\Event\PreRemoveEventArgs;
use Doctrine\ORM\Events;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;

/**
 * Deletes stored files once their rows are really gone:
 * - a CardAttachment removed on its own (manual delete);
 * - a Card hard-deleted (e.g. cascading from a Board): its attachment rows go
 *   with the FK ON DELETE CASCADE, so their paths are collected in preRemove.
 *
 * Soft-deleting a Card never reaches postRemove (Gedmo turns the removal into
 * an update), so its attachments and files stay available for restore.
 */
#[AsDoctrineListener(event: Events::preRemove)]
#[AsDoctrineListener(event: Events::postRemove)]
#[AsDoctrineListener(event: Events::postFlush)]
final class CardAttachmentFileRemovalListener
{
    /** @var array<int, list<string>> card object id => attachment paths */
    private array $pendingCardFiles = [];

    public function __construct(
        #[Target('card_file.storage')]
        private readonly FilesystemOperator $storage,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function preRemove(PreRemoveEventArgs $args): void
    {
        $object = $args->getObject();
        if (!$object instanceof Card) {
            return;
        }

        $this->pendingCardFiles[spl_object_id($object)] = array_values($object->getAttachments()->map(
            static fn (CardAttachment $attachment): string => $attachment->getPath(),
        )->toArray());
    }

    public function postRemove(PostRemoveEventArgs $args): void
    {
        $object = $args->getObject();

        if ($object instanceof CardAttachment) {
            $this->deleteFile($object->getPath());

            return;
        }

        if ($object instanceof Card) {
            foreach ($this->pendingCardFiles[spl_object_id($object)] ?? [] as $path) {
                $this->deleteFile($path);
            }
            unset($this->pendingCardFiles[spl_object_id($object)]);
        }
    }

    public function postFlush(): void
    {
        // Soft-deleted cards went through preRemove but not postRemove.
        $this->pendingCardFiles = [];
    }

    private function deleteFile(string $path): void
    {
        try {
            $this->storage->delete($path);
        } catch (FilesystemException $e) {
            $this->logger->warning('Unable to delete card attachment file {path}: {message}', [
                'path' => $path,
                'message' => $e->getMessage(),
            ]);
        }
    }
}
