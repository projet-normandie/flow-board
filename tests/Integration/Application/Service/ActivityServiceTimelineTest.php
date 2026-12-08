<?php

declare(strict_types=1);

namespace App\Tests\Integration\Application\Service;

use App\Application\DTO\ActivityItem;
use App\Application\DTO\ActivityType;
use App\Application\Service\ActivityService;
use App\Tests\Factory\CardAttachmentFactory;
use App\Tests\Factory\CardFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

final class ActivityServiceTimelineTest extends KernelTestCase
{
    use Factories;

    private EntityManagerInterface $em;
    private ActivityService $service;

    protected function setUp(): void
    {
        self::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        assert($em instanceof EntityManagerInterface);
        $this->em = $em;
        $service = static::getContainer()->get(ActivityService::class);
        assert($service instanceof ActivityService);
        $this->service = $service;
        $this->em->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->em->rollback();
        parent::tearDown();
    }

    public function testCardTimelineIncludesAttachments(): void
    {
        $card = CardFactory::createOne();
        $author = UserFactory::createOne(['fullName' => 'Alice Martin']);
        CardAttachmentFactory::createOne(['card' => $card, 'author' => $author, 'originalName' => 'spec.pdf']);

        $items = array_values(array_filter(
            $this->service->getCardTimeline($card),
            static fn (ActivityItem $item): bool => $item->activityType === ActivityType::Attachment,
        ));

        self::assertCount(1, $items);
        self::assertSame('Alice Martin', $items[0]->username);
        self::assertSame('attachment.timeline_added', $items[0]->translationKey);
        self::assertSame(['%name%' => 'spec.pdf'], $items[0]->translationParams);
        self::assertSame('bi-paperclip', $items[0]->iconClass);
    }
}
