<?php

declare(strict_types=1);

namespace App\Infrastructure\Doctrine\EventListener;

use App\Domain\Entity\Card;
use App\Domain\Entity\CardAttachment;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PostRemoveEventArgs;
use Doctrine\ORM\Event\PreFlushEventArgs;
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
 *
 * postRemove runs inside the flush transaction, before the commit: files are
 * only queued there and deleted in postFlush, once the rows are committed. A
 * failed flush never reaches postFlush; its queue is dropped by the next preFlush.
 */
#[AsDoctrineListener(event: Events::preFlush)]
#[AsDoctrineListener(event: Events::preRemove)]
#[AsDoctrineListener(event: Events::postRemove)]
#[AsDoctrineListener(event: Events::postFlush)]
final class CardAttachmentFileRemovalListener
{
    /** @var array<int, list<string>> card object id => attachment paths */
    private array $pendingCardFiles = [];

    /** @var list<string> paths whose rows were removed in the current flush */
    private array $filesToDelete = [];

    public function __construct(
        #[Target('card_file.storage')]
        private readonly FilesystemOperator $storage,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function preFlush(PreFlushEventArgs $args): void
    {
        // Not pendingCardFiles: preRemove runs at remove() time, before this flush starts.
        $this->filesToDelete = [];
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
            $this->filesToDelete[] = $object->getPath();

            return;
        }

        if ($object instanceof Card) {
            array_push($this->filesToDelete, ...$this->pendingCardFiles[spl_object_id($object)] ?? []);
            unset($this->pendingCardFiles[spl_object_id($object)]);
        }
    }

    public function postFlush(): void
    {
        $paths = array_unique($this->filesToDelete);
        // Soft-deleted cards went through preRemove but not postRemove.
        $this->pendingCardFiles = [];
        $this->filesToDelete = [];

        foreach ($paths as $path) {
            $this->deleteFile($path);
        }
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
