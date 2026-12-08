<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Domain\Entity\CardAttachment;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<CardAttachment>
 */
final class CardAttachmentFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return CardAttachment::class;
    }

    protected function defaults(): array|callable
    {
        return [
            'originalName' => self::faker()->word() . '.pdf',
            'path' => 'cards/1/' . Uuid::v4()->toRfc4122() . '.pdf',
            'mimeType' => 'application/pdf',
            'size' => 1024,
            'author' => UserFactory::new(),
            'card' => CardFactory::new(),
        ];
    }
}
