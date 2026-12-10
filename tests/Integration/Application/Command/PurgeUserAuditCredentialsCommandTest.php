<?php

declare(strict_types=1);

namespace App\Tests\Integration\Application\Command;

use App\Application\Command\PurgeUserAuditCredentialsCommand;
use App\Domain\Entity\User;
use DH\Auditor\Provider\Doctrine\Configuration;
use DH\Auditor\Provider\Doctrine\DoctrineProvider;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class PurgeUserAuditCredentialsCommandTest extends KernelTestCase
{
    private Connection $audit;

    protected function setUp(): void
    {
        self::bootKernel();
        $audit = static::getContainer()->get('doctrine.dbal.audit_connection');
        assert($audit instanceof Connection);
        $this->audit = $audit;
        $this->audit->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->audit->rollBack();
        parent::tearDown();
    }

    public function testRemovesCredentialsAndDropsPasswordOnlyUpdates(): void
    {
        $insertId = $this->insert('insert', [
            '@source' => ['id' => 1],
            'email' => ['new' => 'jane@example.test'],
            'password' => ['new' => '$2y$hash'],
        ]);
        $mixedUpdateId = $this->insert('update', [
            '@source' => ['id' => 1],
            'fullName' => ['old' => 'Jane', 'new' => 'Jane Doe'],
            'resetPasswordHashedToken' => ['new' => 'hashed-token'],
        ]);
        $passwordOnlyId = $this->insert('update', [
            '@source' => ['id' => 1],
            'password' => ['old' => '$2y$old', 'new' => '$2y$new'],
            'resetPasswordSelector' => ['old' => 'selector'],
        ]);
        $untouchedId = $this->insert('update', [
            '@source' => ['id' => 1],
            'enabled' => ['old' => true, 'new' => false],
        ]);

        $tester = $this->tester();
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertSame(['@source', 'email'], array_keys($this->diffs($insertId)));
        self::assertSame(['@source', 'fullName'], array_keys($this->diffs($mixedUpdateId)));
        self::assertFalse($this->exists($passwordOnlyId));
        self::assertSame(['@source', 'enabled'], array_keys($this->diffs($untouchedId)));
    }

    public function testUserCredentialsAreIgnoredByTheAuditor(): void
    {
        $provider = static::getContainer()->get(DoctrineProvider::class);
        assert($provider instanceof DoctrineProvider);
        $configuration = $provider->getConfiguration();
        assert($configuration instanceof Configuration);

        $userConfig = $configuration->getEntities()[User::class] ?? [];
        $ignored = $userConfig['ignored_columns'] ?? [];

        foreach (PurgeUserAuditCredentialsCommand::SENSITIVE_FIELDS as $field) {
            self::assertContains($field, $ignored);
        }
    }

    public function testDryRunChangesNothing(): void
    {
        $id = $this->insert('update', [
            '@source' => ['id' => 1],
            'password' => ['old' => '$2y$old', 'new' => '$2y$new'],
        ]);

        $tester = $this->tester();
        $tester->execute(['--dry-run' => true]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('1 password-only update entries deleted', $tester->getDisplay());
        self::assertTrue($this->exists($id));
    }

    private function tester(): CommandTester
    {
        $kernel = self::$kernel;
        assert(null !== $kernel);

        return new CommandTester((new Application($kernel))->find('app:audit:purge-user-credentials'));
    }

    /** @param array<string, mixed> $diffs */
    private function insert(string $type, array $diffs): int
    {
        $this->audit->insert(PurgeUserAuditCredentialsCommand::AUDIT_TABLE, [
            'type' => $type,
            'object_id' => '1',
            'diffs' => json_encode($diffs, \JSON_THROW_ON_ERROR),
            'created_at' => '2026-12-10 10:00:00',
        ]);

        return (int) $this->audit->lastInsertId();
    }

    /** @return array<string, mixed> */
    private function diffs(int $id): array
    {
        $raw = $this->audit->fetchOne(
            sprintf('SELECT diffs FROM %s WHERE id = ?', PurgeUserAuditCredentialsCommand::AUDIT_TABLE),
            [$id],
        );
        self::assertIsString($raw);
        $diffs = json_decode($raw, true);
        assert(is_array($diffs));
        /** @var array<string, mixed> $diffs */
        ksort($diffs);

        return $diffs;
    }

    private function exists(int $id): bool
    {
        return false !== $this->audit->fetchOne(
            sprintf('SELECT id FROM %s WHERE id = ?', PurgeUserAuditCredentialsCommand::AUDIT_TABLE),
            [$id],
        );
    }
}
