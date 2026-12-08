<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Entity;

use App\Domain\Entity\Card;
use App\Domain\Entity\CardAttachment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CardAttachmentTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function imageMimeTypes(): iterable
    {
        yield 'png' => ['image/png'];
        yield 'jpeg' => ['image/jpeg'];
        yield 'gif' => ['image/gif'];
        yield 'webp' => ['image/webp'];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function otherMimeTypes(): iterable
    {
        yield 'pdf' => ['application/pdf'];
        yield 'text' => ['text/plain'];
        yield 'zip' => ['application/zip'];
    }

    #[DataProvider('imageMimeTypes')]
    public function testIsImageTrueForImageMimeTypes(string $mimeType): void
    {
        $attachment = (new CardAttachment())->setMimeType($mimeType);

        self::assertTrue($attachment->isImage());
    }

    #[DataProvider('otherMimeTypes')]
    public function testIsImageFalseForOtherTypes(string $mimeType): void
    {
        $attachment = (new CardAttachment())->setMimeType($mimeType);

        self::assertFalse($attachment->isImage());
    }

    public function testCardAddAttachmentSetsOwningSide(): void
    {
        $card = new Card();
        $attachment = new CardAttachment();

        $card->addAttachment($attachment);

        self::assertSame($card, $attachment->getCard());
        self::assertTrue($card->getAttachments()->contains($attachment));

        $card->removeAttachment($attachment);
        self::assertFalse($card->getAttachments()->contains($attachment));
    }

    public function testAllowedTypesMapEveryMimeToAtLeastOneExtension(): void
    {
        foreach (CardAttachment::ALLOWED_TYPES as $mimeType => $extensions) {
            self::assertNotEmpty($extensions, $mimeType);
        }
        self::assertSame(['txt', 'csv', 'md'], CardAttachment::ALLOWED_TYPES['text/plain']);
    }
}
