<?php

declare(strict_types=1);

namespace App\Tests\Integration\Application\Command;

use App\Domain\Entity\LoginHistory;
use App\Tests\Factory\LoginHistoryFactory;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Zenstruck\Foundry\Test\Factories;

final class PurgeExpiredPersonalDataCommandTest extends KernelTestCase
{
    use Factories;

    private EntityManagerInterface $em;
    private Connection $audit;

    protected function setUp(): void
    {
        self::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        assert($em instanceof EntityManagerInterface);
        $this->em = $em;
        $audit = static::getContainer()->get('doctrine.dbal.audit_connection');
        assert($audit instanceof Connection);
        $this->audit = $audit;

        $this->em->beginTransaction();
        $this->audit->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->audit->rollBack();
        $this->em->rollback();
        parent::tearDown();
    }

    public function testPurgesLoginHistoryOlderThanTwelveMonths(): void
    {
        $old = $this->loginAt('-13 months');
        $recent = $this->loginAt('-11 months');

        $this->purge();

        self::assertNull($this->em->find(LoginHistory::class, $old));
        self::assertNotNull($this->em->find(LoginHistory::class, $recent));
    }

    public function testPurgesOldUserAuditButKeepsCardHistory(): void
    {
        $oldUserAudit = $this->auditRow('user_audit', '-13 months');
        $recentUserAudit = $this->auditRow('user_audit', '-11 months');
        $oldCardAudit = $this->auditRow('card_audit', '-13 months');

        $this->purge();

        self::assertFalse($this->auditExists('user_audit', $oldUserAudit));
        self::assertTrue($this->auditExists('user_audit', $recentUserAudit));
        self::assertTrue($this->auditExists('card_audit', $oldCardAudit), 'Card timelines rely on the card audit.');
    }

    public function testIsScheduledDaily(): void
    {
        $tester = new CommandTester($this->application()->find('debug:scheduler'));
        $tester->execute([]);

        self::assertStringContainsString('app:data:purge-expired', $tester->getDisplay());
    }

    private function purge(): void
    {
        $tester = new CommandTester($this->application()->find('app:data:purge-expired'));
        $tester->execute([]);
        $tester->assertCommandIsSuccessful();
        $this->em->clear();
    }

    private function loginAt(string $when): int
    {
        $history = LoginHistoryFactory::createOne();
        $this->em->createQuery('UPDATE ' . LoginHistory::class . ' h SET h.createdAt = :at WHERE h.id = :id')
            ->setParameter('at', new \DateTimeImmutable($when))
            ->setParameter('id', $history->getId())
            ->execute();
        $id = $history->getId();
        assert(null !== $id);

        return $id;
    }

    private function auditRow(string $table, string $when): int
    {
        $this->audit->insert($table, [
            'type' => 'update',
            'object_id' => '1',
            'diffs' => '{}',
            'created_at' => (new \DateTimeImmutable($when))->format('Y-m-d H:i:s'),
        ]);

        return (int) $this->audit->lastInsertId();
    }

    private function auditExists(string $table, int $id): bool
    {
        return false !== $this->audit->fetchOne(sprintf('SELECT id FROM %s WHERE id = ?', $table), [$id]);
    }

    private function application(): Application
    {
        $kernel = self::$kernel;
        assert(null !== $kernel);

        return new Application($kernel);
    }
}
