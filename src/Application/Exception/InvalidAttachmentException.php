<?php

declare(strict_types=1);

namespace App\Application\Exception;

/**
 * Thrown when an uploaded file cannot be attached to a card.
 * Carries a translation key (attachment.error.*) shown to the user.
 */
final class InvalidAttachmentException extends \RuntimeException
{
    public const string TOO_LARGE = 'attachment.error.too_large';
    public const string INVALID_TYPE = 'attachment.error.invalid_type';
    public const string UPLOAD_FAILED = 'attachment.error.upload_failed';
    public const string CARD_QUOTA_REACHED = 'attachment.error.card_quota_reached';
    public const string TOO_MANY_UPLOADS = 'attachment.error.too_many_uploads';

    public function __construct(private readonly string $translationKey, ?\Throwable $previous = null)
    {
        parent::__construct($translationKey, 0, $previous);
    }

    public function getTranslationKey(): string
    {
        return $this->translationKey;
    }
}
