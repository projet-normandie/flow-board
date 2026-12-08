<?php

declare(strict_types=1);

namespace App\Tests\Integration\Application\Service;

use App\Application\Exception\InvalidAttachmentException;
use App\Application\Service\CardAttachmentManager;
use App\Domain\Entity\Card;
use App\Domain\Entity\CardAttachment;
use App\Domain\Entity\User;
use App\Tests\Factory\CardAttachmentFactory;
use App\Tests\Factory\CardFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use League\Flysystem\FilesystemOperator;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Zenstruck\Foundry\Test\Factories;

final class CardAttachmentManagerTest extends KernelTestCase
{
    use Factories;

    private EntityManagerInterface $em;
    private CardAttachmentManager $manager;
    private FilesystemOperator $storage;
    private Card $card;
    private User $author;

    protected function setUp(): void
    {
        self::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        assert($em instanceof EntityManagerInterface);
        $this->em = $em;
        $storage = static::getContainer()->get('card_file.storage');
        assert($storage instanceof FilesystemOperator);
        $this->storage = $storage;
        $validator = static::getContainer()->get(ValidatorInterface::class);
        assert($validator instanceof ValidatorInterface);
        $this->manager = new CardAttachmentManager($storage, $em, $validator);

        $this->em->beginTransaction();
        $this->card = CardFactory::createOne();
        $this->author = UserFactory::createOne();
    }

    protected function tearDown(): void
    {
        $this->em->rollback();
        parent::tearDown();
    }

    public function testUploadStoresFileAndPersistsMetadata(): void
    {
        $file = $this->uploadedFile($this->pngBytes(), 'Photo.PNG');

        $attachment = $this->manager->upload($this->card, $file, $this->author);

        self::assertNotNull($attachment->getId());
        self::assertMatchesRegularExpression(
            '#^cards/' . $this->card->getId() . '/[0-9a-f-]{36}\.png$#',
            $attachment->getPath(),
        );
        self::assertTrue($this->storage->fileExists($attachment->getPath()));
        self::assertSame('image/png', $attachment->getMimeType());
        self::assertSame(\strlen($this->pngBytes()), $attachment->getSize());
        self::assertSame('Photo.PNG', $attachment->getOriginalName());
        self::assertSame($this->author, $attachment->getAuthor());
        self::assertTrue($this->card->getAttachments()->contains($attachment));
    }

    public function testUploadKeepsCsvExtensionForTextPlain(): void
    {
        $file = $this->uploadedFile("a,b\n1,2\n", 'export.csv');

        $attachment = $this->manager->upload($this->card, $file, $this->author);

        self::assertStringEndsWith('.csv', $attachment->getPath());
    }

    public function testUploadUsesDefaultExtensionWhenClientExtensionDoesNotMatch(): void
    {
        $file = $this->uploadedFile($this->pngBytes(), 'image.txt');

        $attachment = $this->manager->upload($this->card, $file, $this->author);

        self::assertStringEndsWith('.png', $attachment->getPath());
    }

    public function testUploadRejectsTooLargeFile(): void
    {
        $file = $this->uploadedFile(str_repeat('a', 2_100_000), 'big.txt');

        $this->assertRejected($file, 'attachment.error.too_large');
    }

    public function testUploadRejectsDisallowedType(): void
    {
        $file = $this->uploadedFile($this->elfBytes(), 'x.bin');

        $this->assertRejected($file, 'attachment.error.invalid_type');
    }

    public function testUploadRejectsIniSizeError(): void
    {
        $file = new UploadedFile($this->tempFile(''), 'big.pdf', null, \UPLOAD_ERR_INI_SIZE, true);

        $this->assertRejected($file, 'attachment.error.too_large');
    }

    public function testUploadRejectsPartialUpload(): void
    {
        $file = new UploadedFile($this->tempFile(''), 'doc.pdf', null, \UPLOAD_ERR_PARTIAL, true);

        $this->assertRejected($file, 'attachment.error.upload_failed');
    }

    public function testDeleteRemovesRowAndFile(): void
    {
        $attachment = $this->manager->upload($this->card, $this->uploadedFile("hello\n", 'a.txt'), $this->author);
        $id = $attachment->getId();
        $path = $attachment->getPath();

        $this->manager->delete($attachment);

        self::assertNull($this->em->find(CardAttachment::class, $id));
        self::assertFalse($this->storage->fileExists($path));
    }

    public function testDeleteWhenFileAlreadyMissingStillRemovesRow(): void
    {
        $attachment = CardAttachmentFactory::createOne(['card' => $this->card]);
        $id = $attachment->getId();
        self::assertFalse($this->storage->fileExists($attachment->getPath()));

        $this->manager->delete($attachment);

        self::assertNull($this->em->find(CardAttachment::class, $id));
    }

    public function testHardDeletingBoardRemovesAttachmentFiles(): void
    {
        $attachment = $this->manager->upload($this->card, $this->uploadedFile("hello\n", 'a.txt'), $this->author);
        $path = $attachment->getPath();
        $board = $this->card->getColumn()?->getBoard();
        self::assertNotNull($board);

        $this->em->remove($board);
        $this->em->flush();

        self::assertFalse($this->storage->fileExists($path));
    }

    public function testSoftDeletingCardKeepsAttachmentsAndFiles(): void
    {
        $attachment = $this->manager->upload($this->card, $this->uploadedFile("hello\n", 'a.txt'), $this->author);
        $id = $attachment->getId();
        $path = $attachment->getPath();

        $this->em->remove($this->card);
        $this->em->flush();

        self::assertNotNull($this->card->getDeletedAt());
        self::assertTrue($this->storage->fileExists($path));
        $count = $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM card_attachment WHERE id = ?', [$id]);
        self::assertEquals(1, $count);
    }

    public function testUploadRemovesStoredFileWhenFlushFails(): void
    {
        $unsavedCard = (new Card())->setTitle('Unsaved')->setPosition(1000);

        try {
            $this->manager->upload($unsavedCard, $this->uploadedFile("hello\n", 'a.txt'), $this->author);
            self::fail('Exception expected');
        } catch (\Throwable) {
        }

        self::assertSame([], $this->storage->listContents('cards', true)->toArray());
    }

    public function testUploadStripsControlCharactersFromName(): void
    {
        $attachment = $this->manager->upload($this->card, $this->uploadedFile("hello\n", "a\tb\x00c.txt"), $this->author);

        self::assertSame('abc.txt', $attachment->getOriginalName());
    }

    public function testReadStreamReturnsStoredContent(): void
    {
        $attachment = $this->manager->upload($this->card, $this->uploadedFile("hello\n", 'a.txt'), $this->author);

        $stream = $this->manager->readStream($attachment);

        self::assertSame("hello\n", stream_get_contents($stream));
    }

    private function assertRejected(UploadedFile $file, string $expectedKey): void
    {
        try {
            $this->manager->upload($this->card, $file, $this->author);
            self::fail('InvalidAttachmentException expected');
        } catch (InvalidAttachmentException $e) {
            self::assertSame($expectedKey, $e->getTranslationKey());
        }

        self::assertSame([], $this->storage->listContents('cards', true)->toArray());
        self::assertCount(0, $this->card->getAttachments());
    }

    private function uploadedFile(string $content, string $name): UploadedFile
    {
        return new UploadedFile($this->tempFile($content), $name, null, null, true);
    }

    private function tempFile(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'att');
        self::assertIsString($path);
        file_put_contents($path, $content);

        return $path;
    }

    private function pngBytes(): string
    {
        $image = imagecreatetruecolor(1, 1);
        self::assertNotFalse($image);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    private function elfBytes(): string
    {
        return "\x7FELF\x02\x01\x01" . str_repeat("\0", 64);
    }
}
