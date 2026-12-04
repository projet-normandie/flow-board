<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\Service;

use App\Application\Service\ActivityService;
use App\Domain\Entity\Board;
use App\Domain\Entity\Card;
use App\Domain\Entity\Column;
use App\Domain\Entity\Project;
use App\Domain\Entity\User;
use PHPUnit\Framework\TestCase;

final class ActivityServiceTest extends TestCase
{
    private ActivityService $service;

    protected function setUp(): void
    {
        // DH\Auditor's Reader is a `final readonly class` requiring a fully-wired
        // DoctrineProvider to construct for real, so it cannot be stubbed here.
        // isEntryAccessible() never touches the $reader property, so building the
        // instance via reflection (skipping the constructor) is safe.
        $this->service = (new \ReflectionClass(ActivityService::class))->newInstanceWithoutConstructor();
    }

    public function testIncludesEntryForCardInUsersProject(): void
    {
        $user = new User();
        $card = $this->createCardInProject();
        $card->getColumn()?->getBoard()->getProject()->addUser($user);

        self::assertTrue($this->service->isEntryAccessible($card, $user, false));
    }

    public function testExcludesEntryForCardInOtherProject(): void
    {
        $user = new User();
        $card = $this->createCardInProject();

        self::assertFalse($this->service->isEntryAccessible($card, $user, false));
    }

    public function testIncludesEntryForCardInOtherProjectWhenSeeAll(): void
    {
        $user = new User();
        $card = $this->createCardInProject();

        self::assertTrue($this->service->isEntryAccessible($card, $user, true));
    }

    public function testHidesOrphanedEntryWhenNotSeeAll(): void
    {
        $user = new User();

        self::assertFalse($this->service->isEntryAccessible(null, $user, false));
    }

    public function testShowsOrphanedEntryWhenSeeAll(): void
    {
        $user = new User();

        self::assertTrue($this->service->isEntryAccessible(null, $user, true));
    }

    private function createCardInProject(): Card
    {
        $project = (new Project())->setName('P')->setColor('#ffffff');
        $board = (new Board())->setName('B')->setProject($project);
        $column = (new Column())->setName('C')->setPosition(1000)->setBoard($board);
        $card = new Card();
        $card->setColumn($column);

        return $card;
    }
}
