<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Doctrine\EventListener;

use App\Domain\Entity\Card;
use App\Domain\Entity\CardAttachment;
use App\Infrastructure\Doctrine\EventListener\CardAttachmentFileRemovalListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PostRemoveEventArgs;
use Doctrine\ORM\Event\PreFlushEventArgs;
use Doctrine\ORM\Event\PreRemoveEventArgs;
use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class CardAttachmentFileRemovalListenerTest extends TestCase
{
    private Filesystem $storage;
    private CardAttachmentFileRemovalListener $listener;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->storage = new Filesystem(new InMemoryFilesystemAdapter());
        $this->listener = new CardAttachmentFileRemovalListener($this->storage, new NullLogger());
        $this->em = $this->createStub(EntityManagerInterface::class);
    }

    public function testFileIsDeletedOnlyAfterTheFlushSucceeds(): void
    {
        $attachment = $this->storedAttachment('cards/1/a.pdf');

        $this->listener->postRemove(new PostRemoveEventArgs($attachment, $this->em));
        self::assertTrue($this->storage->fileExists('cards/1/a.pdf'), 'File removed before commit.');

        $this->listener->postFlush();
        self::assertFalse($this->storage->fileExists('cards/1/a.pdf'));
    }

    public function testFilesOfAFailedFlushAreNotDeletedByTheNextOne(): void
    {
        $attachment = $this->storedAttachment('cards/1/a.pdf');

        // First flush: the row is removed in memory, then the commit fails (no postFlush).
        $this->listener->preFlush(new PreFlushEventArgs($this->em));
        $this->listener->postRemove(new PostRemoveEventArgs($attachment, $this->em));

        // Next, unrelated flush succeeds.
        $this->listener->preFlush(new PreFlushEventArgs($this->em));
        $this->listener->postFlush();

        self::assertTrue($this->storage->fileExists('cards/1/a.pdf'));
    }

    public function testFilesOfAHardDeletedCardAreDeletedAfterTheFlush(): void
    {
        $card = new Card();
        $card->addAttachment($this->storedAttachment('cards/1/a.pdf'));
        $card->addAttachment($this->storedAttachment('cards/1/b.pdf'));

        // remove() triggers preRemove before the flush starts.
        $this->listener->preRemove(new PreRemoveEventArgs($card, $this->em));
        $this->listener->preFlush(new PreFlushEventArgs($this->em));
        $this->listener->postRemove(new PostRemoveEventArgs($card, $this->em));
        self::assertTrue($this->storage->fileExists('cards/1/a.pdf'));

        $this->listener->postFlush();

        self::assertFalse($this->storage->fileExists('cards/1/a.pdf'));
        self::assertFalse($this->storage->fileExists('cards/1/b.pdf'));
    }

    private function storedAttachment(string $path): CardAttachment
    {
        $this->storage->write($path, 'content');

        return (new CardAttachment())->setPath($path);
    }
}
