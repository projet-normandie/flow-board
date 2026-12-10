<?php

declare(strict_types=1);

namespace App\Application\Command;

use App\Domain\Entity\CardAttachment;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Scheduler\Attribute\AsCronTask;

/**
 * Deletes the attachments (rows and files) of cards soft-deleted more than N days
 * ago. The cards themselves are kept, so they stay restorable from the archive,
 * without their files. Runs daily through Symfony Scheduler (transport
 * scheduler_default, consumed by the prod worker).
 */
#[AsCronTask('0 3 * * *', schedule: 'default')]
#[AsCommand(
    name: 'app:attachment:purge-deleted-cards',
    description: 'Delete the attachments of cards deleted more than N days ago',
)]
final class PurgeDeletedCardAttachmentsCommand extends Command
{
    private const int DEFAULT_DAYS = 90;
    private const string SOFT_DELETE_FILTER = 'softdeleteable';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('days', null, InputOption::VALUE_REQUIRED, 'Minimum age of the card deletion, in days', (string) self::DEFAULT_DAYS)
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only count the attachments that would be deleted');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $days = filter_var($input->getOption('days'), \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($days === false) {
            $io->error('--days must be a positive integer.');

            return Command::INVALID;
        }

        $attachments = $this->findAttachmentsOfCardsDeletedBefore(new \DateTimeImmutable(sprintf('-%d days', $days)));

        if (!(bool) $input->getOption('dry-run')) {
            foreach ($attachments as $attachment) {
                $this->entityManager->remove($attachment);
            }
            // Files are deleted by CardAttachmentFileRemovalListener once the rows are committed.
            $this->entityManager->flush();
        }

        $io->success(sprintf(
            '%s%d attachment(s) of cards deleted more than %d days ago %s.',
            $input->getOption('dry-run') ? '[dry-run] ' : '',
            \count($attachments),
            $days,
            $input->getOption('dry-run') ? 'would be deleted' : 'deleted',
        ));

        return Command::SUCCESS;
    }

    /**
     * @return list<CardAttachment>
     */
    private function findAttachmentsOfCardsDeletedBefore(\DateTimeImmutable $limit): array
    {
        $filters = $this->entityManager->getFilters();
        $filterWasEnabled = $filters->isEnabled(self::SOFT_DELETE_FILTER);
        if ($filterWasEnabled) {
            $filters->disable(self::SOFT_DELETE_FILTER);
        }

        try {
            /** @var list<CardAttachment> $attachments */
            $attachments = $this->entityManager->createQueryBuilder()
                ->select('a')
                ->from(CardAttachment::class, 'a')
                ->join('a.card', 'c')
                ->where('c.deletedAt IS NOT NULL')
                ->andWhere('c.deletedAt < :limit')
                ->setParameter('limit', $limit)
                ->getQuery()
                ->getResult();

            return $attachments;
        } finally {
            if ($filterWasEnabled) {
                $filters->enable(self::SOFT_DELETE_FILTER);
            }
        }
    }
}
