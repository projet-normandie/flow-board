<?php

declare(strict_types=1);

namespace App\Application\Command;

use App\Domain\Entity\User;
use App\Infrastructure\Doctrine\Repository\LoginHistoryRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Scheduler\Attribute\AsCronTask;

/**
 * Applies the retention period of personal data (12 months):
 * - login_history (IP address, user agent);
 * - the User audit trail (email, name, author IP), through audit:clean.
 * The audit of cards, columns, labels and projects is kept: card timelines
 * are built from it.
 */
#[AsCronTask('30 3 * * *', schedule: 'default')]
#[AsCommand(
    name: 'app:data:purge-expired',
    description: 'Delete login history and user audit entries older than the retention period',
)]
final class PurgeExpiredPersonalDataCommand extends Command
{
    private const string RETENTION = 'P12M';

    public function __construct(
        private readonly LoginHistoryRepository $loginHistoryRepository,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $limit = (new \DateTimeImmutable())->sub(new \DateInterval(self::RETENTION));

        $deleted = $this->loginHistoryRepository->deleteOlderThan($limit);
        $io->writeln(sprintf('%d login history entries older than %s deleted.', $deleted, $limit->format('Y-m-d')));

        $application = $this->getApplication();
        if ($application === null) {
            throw new \LogicException('This command must run inside the console application.');
        }

        $auditInput = new ArrayInput([
            'command' => 'audit:clean',
            'keep' => self::RETENTION,
            '--include' => [User::class],
            '--no-confirm' => true,
        ]);
        $auditInput->setInteractive(false);
        $status = $application->find('audit:clean')->run($auditInput, $output);

        if ($status !== Command::SUCCESS) {
            $io->error('audit:clean failed.');

            return Command::FAILURE;
        }

        $io->success('Expired personal data purged.');

        return Command::SUCCESS;
    }
}
