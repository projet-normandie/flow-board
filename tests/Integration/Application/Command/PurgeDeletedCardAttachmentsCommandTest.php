<?php

declare(strict_types=1);

namespace App\Tests\Integration\Application\Command;

use App\Domain\Entity\Card;
use App\Domain\Entity\CardAttachment;
use App\Tests\Factory\CardAttachmentFactory;
use App\Tests\Factory\CardFactory;
use Doctrine\ORM\EntityManagerInterface;
use League\Flysystem\FilesystemOperator;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Zenstruck\Foundry\Test\Factories;

final class PurgeDeletedCardAttachmentsCommandTest extends KernelTestCase
{
    use Factories;

    private EntityManagerInterface $em;
    private FilesystemOperator $storage;

    protected function setUp(): void
    {
        self::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        assert($em instanceof EntityManagerInterface);
        $this->em = $em;
        $storage = static::getContainer()->get('card_file.storage');
        assert($storage instanceof FilesystemOperator);
        $this->storage = $storage;

        $this->em->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->em->rollback();
        parent::tearDown();
    }

    public function testPurgesAttachmentsOfCardsDeletedLongAgoOnly(): void
    {
        $old = $this->cardWithAttachment(new \DateTimeImmutable('-100 days'), 'cards/old.pdf');
        $recent = $this->cardWithAttachment(new \DateTimeImmutable('-10 days'), 'cards/recent.pdf');
        $active = $this->cardWithAttachment(null, 'cards/active.pdf');

        $tester = $this->tester();
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertSame(0, $this->attachmentCount($old));
        self::assertFalse($this->storage->fileExists('cards/old.pdf'));
        self::assertSame(1, $this->attachmentCount($recent));
        self::assertTrue($this->storage->fileExists('cards/recent.pdf'));
        self::assertSame(1, $this->attachmentCount($active));
        self::assertTrue($this->storage->fileExists('cards/active.pdf'));
        self::assertNotNull($this->em->getRepository(Card::class)->find($old), 'The card itself stays restorable.');
    }

    public function testDaysOptionAndDryRun(): void
    {
        $card = $this->cardWithAttachment(new \DateTimeImmutable('-10 days'), 'cards/recent.pdf');

        $tester = $this->tester();
        $tester->execute(['--days' => '5', '--dry-run' => true]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('1 attachment', $tester->getDisplay());
        self::assertSame(1, $this->attachmentCount($card));
        self::assertTrue($this->storage->fileExists('cards/recent.pdf'));
    }

    public function testCommandIsScheduledDaily(): void
    {
        $kernel = self::$kernel;
        assert(null !== $kernel);
        $tester = new CommandTester((new Application($kernel))->find('debug:scheduler'));

        $tester->execute([]);

        $display = $tester->getDisplay();
        self::assertStringContainsString('app:attachment:purge-deleted-cards', $display);
        self::assertStringContainsString('0 3 * * *', $display);
    }

    private function cardWithAttachment(?\DateTimeImmutable $deletedAt, string $path): int
    {
        $card = CardFactory::createOne();
        CardAttachmentFactory::createOne(['card' => $card, 'path' => $path]);
        $this->storage->write($path, 'content');
        $card->setDeletedAt($deletedAt);
        $this->em->flush();
        $id = $card->getId();
        assert(null !== $id);
        $this->em->clear();

        return $id;
    }

    private function attachmentCount(int $cardId): int
    {
        return (int) $this->em->createQueryBuilder()
            ->select('COUNT(a.id)')
            ->from(CardAttachment::class, 'a')
            ->where('IDENTITY(a.card) = :card')
            ->setParameter('card', $cardId)
            ->getQuery()
            ->getSingleScalarResult();
    }

    private function tester(): CommandTester
    {
        $kernel = self::$kernel;
        assert(null !== $kernel);

        return new CommandTester((new Application($kernel))->find('app:attachment:purge-deleted-cards'));
    }
}
