<?php

declare(strict_types=1);

namespace App\Application\Service;

use App\Application\Exception\InvalidAttachmentException;
use App\Domain\Entity\Card;
use App\Domain\Entity\CardAttachment;
use App\Domain\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Stores files attached to cards in the card_file storage (outside the web root)
 * and keeps their metadata in CardAttachment entities. The physical file is
 * removed by CardAttachmentFileRemovalListener when the entity is removed.
 */
class CardAttachmentManager
{
    public function __construct(
        #[Target('card_file.storage')]
        private readonly FilesystemOperator $storage,
        private readonly EntityManagerInterface $entityManager,
        private readonly ValidatorInterface $validator,
    ) {
    }

    /**
     * @throws InvalidAttachmentException
     */
    public function upload(Card $card, UploadedFile $file, User $author): CardAttachment
    {
        $this->validate($file);
        $this->checkCardQuota($card, (int) $file->getSize());

        $mimeType = (string) $file->getMimeType();
        $path = \sprintf(
            'cards/%d/%s.%s',
            (int) $card->getId(),
            Uuid::v4()->toRfc4122(),
            $this->resolveExtension($file, $mimeType),
        );

        $stream = fopen($file->getPathname(), 'rb');
        if ($stream === false) {
            throw new InvalidAttachmentException(InvalidAttachmentException::UPLOAD_FAILED);
        }

        try {
            $this->storage->writeStream($path, $stream);
        } catch (FilesystemException $e) {
            throw new InvalidAttachmentException(InvalidAttachmentException::UPLOAD_FAILED, $e);
        } finally {
            if (\is_resource($stream)) {
                fclose($stream);
            }
        }

        $attachment = (new CardAttachment())
            ->setOriginalName($this->sanitizeName($file->getClientOriginalName()))
            ->setPath($path)
            ->setMimeType($mimeType)
            ->setSize((int) $file->getSize())
            ->setAuthor($author);
        $card->addAttachment($attachment);

        try {
            $this->entityManager->persist($attachment);
            $this->entityManager->flush();
        } catch (\Throwable $e) {
            // Don't leave an orphan file behind when the row cannot be saved.
            $card->removeAttachment($attachment);
            try {
                $this->storage->delete($path);
            } catch (FilesystemException) {
            }

            throw $e;
        }

        return $attachment;
    }

    public function delete(CardAttachment $attachment): void
    {
        $attachment->getCard()->removeAttachment($attachment);
        $this->entityManager->remove($attachment);
        $this->entityManager->flush();
    }

    /**
     * @return resource
     *
     * @throws FilesystemException when the file cannot be read (e.g. missing on disk)
     */
    public function readStream(CardAttachment $attachment)
    {
        return $this->storage->readStream($attachment->getPath());
    }

    /**
     * @throws InvalidAttachmentException
     */
    private function checkCardQuota(Card $card, int $incomingBytes): void
    {
        /** @var array{files: int|string, bytes: int|string|null} $usage */
        $usage = $this->entityManager->createQueryBuilder()
            ->select('COUNT(a.id) AS files', 'SUM(a.size) AS bytes')
            ->from(CardAttachment::class, 'a')
            ->where('a.card = :card')
            ->setParameter('card', $card)
            ->getQuery()
            ->getSingleResult();

        if (
            (int) $usage['files'] >= CardAttachment::MAX_FILES_PER_CARD
            || (int) $usage['bytes'] + $incomingBytes > CardAttachment::MAX_TOTAL_BYTES_PER_CARD
        ) {
            throw new InvalidAttachmentException(InvalidAttachmentException::CARD_QUOTA_REACHED);
        }
    }

    private function validate(UploadedFile $file): void
    {
        if (!$file->isValid()) {
            throw new InvalidAttachmentException(
                \in_array($file->getError(), [\UPLOAD_ERR_INI_SIZE, \UPLOAD_ERR_FORM_SIZE], true)
                    ? InvalidAttachmentException::TOO_LARGE
                    : InvalidAttachmentException::UPLOAD_FAILED,
            );
        }

        $violations = $this->validator->validate($file, new File(
            maxSize: CardAttachment::MAX_SIZE,
            mimeTypes: array_keys(CardAttachment::ALLOWED_TYPES),
        ));

        foreach ($violations as $violation) {
            throw new InvalidAttachmentException(match ($violation->getCode()) {
                File::TOO_LARGE_ERROR => InvalidAttachmentException::TOO_LARGE,
                File::INVALID_MIME_TYPE_ERROR => InvalidAttachmentException::INVALID_TYPE,
                default => InvalidAttachmentException::UPLOAD_FAILED,
            });
        }
    }

    /**
     * Control characters are stripped: they would break the Content-Disposition header.
     */
    private function sanitizeName(string $name): string
    {
        $name = (string) preg_replace('/[\x00-\x1F\x7F]/u', '', $name);

        return mb_substr(trim($name) !== '' ? $name : 'file', 0, 255);
    }

    /**
     * Client extension if it matches the detected MIME type, otherwise the default one.
     */
    private function resolveExtension(UploadedFile $file, string $mimeType): string
    {
        $allowed = CardAttachment::ALLOWED_TYPES[$mimeType] ?? [];
        $clientExtension = strtolower($file->getClientOriginalExtension());

        return \in_array($clientExtension, $allowed, true) ? $clientExtension : ($allowed[0] ?? 'bin');
    }
}
