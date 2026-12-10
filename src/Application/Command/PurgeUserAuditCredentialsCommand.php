<?php

declare(strict_types=1);

namespace App\Application\Command;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * One-shot cleanup: removes password hashes and reset-token fields that were
 * recorded in the User audit trail before those columns were ignored
 * (see config/packages/dh_auditor.yaml). Update entries left with no field
 * change are deleted. Safe to run several times.
 */
#[AsCommand(
    name: 'app:audit:purge-user-credentials',
    description: 'Remove password hashes and reset tokens from the User audit trail',
)]
final class PurgeUserAuditCredentialsCommand extends Command
{
    public const string AUDIT_TABLE = 'user_audit';

    public const array SENSITIVE_FIELDS = [
        'password',
        'resetPasswordSelector',
        'resetPasswordHashedToken',
        'resetPasswordRequestedAt',
        'resetPasswordExpiresAt',
    ];

    public function __construct(
        #[Autowire(service: 'doctrine.dbal.audit_connection')]
        private readonly Connection $auditConnection,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only count the entries that would change');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');

        if (!$this->auditConnection->createSchemaManager()->tablesExist([self::AUDIT_TABLE])) {
            $io->success(sprintf('Table "%s" does not exist: nothing to purge.', self::AUDIT_TABLE));

            return Command::SUCCESS;
        }

        $cleaned = 0;
        $deleted = 0;

        $this->auditConnection->transactional(function (Connection $connection) use ($dryRun, &$cleaned, &$deleted): void {
            $rows = $connection->fetchAllAssociative(
                sprintf('SELECT id, type, diffs FROM %s', self::AUDIT_TABLE),
            );

            foreach ($rows as $row) {
                if (!is_string($row['diffs'])) {
                    continue;
                }

                $diffs = json_decode($row['diffs'], true);
                if (!is_array($diffs)) {
                    continue;
                }

                $sensitive = array_intersect(array_keys($diffs), self::SENSITIVE_FIELDS);
                if ([] === $sensitive) {
                    continue;
                }

                foreach ($sensitive as $field) {
                    unset($diffs[$field]);
                }

                $onlySourceLeft = [] === array_diff(array_keys($diffs), ['@source']);
                if ('update' === $row['type'] && $onlySourceLeft) {
                    ++$deleted;
                    if (!$dryRun) {
                        $connection->delete(self::AUDIT_TABLE, ['id' => $row['id']]);
                    }

                    continue;
                }

                ++$cleaned;
                if (!$dryRun) {
                    $connection->update(
                        self::AUDIT_TABLE,
                        ['diffs' => json_encode($diffs, \JSON_THROW_ON_ERROR)],
                        ['id' => $row['id']],
                    );
                }
            }
        });

        $io->success(sprintf(
            '%s%d entries cleaned, %d password-only update entries deleted.',
            $dryRun ? '[dry-run] ' : '',
            $cleaned,
            $deleted,
        ));

        return Command::SUCCESS;
    }
}
