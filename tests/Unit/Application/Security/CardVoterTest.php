<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\Security;

use App\Application\Security\CardVoter;
use App\Domain\Entity\Board;
use App\Domain\Entity\Card;
use App\Domain\Entity\Column;
use App\Domain\Entity\Project;
use App\Domain\Entity\User;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;

final class CardVoterTest extends TestCase
{
    public function testDeniesAllAttributesForUnauthenticatedToken(): void
    {
        $roleHierarchy = $this->createStub(RoleHierarchyInterface::class);
        $voter = new CardVoter($roleHierarchy);

        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn(null);

        $card = $this->createCardWithColumnBoardProject();

        foreach ([CardVoter::VIEW, CardVoter::EDIT, CardVoter::DELETE] as $attribute) {
            self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($token, $card, [$attribute]));
        }
    }

    public function testDeniesNonMemberForEachAttribute(): void
    {
        $user = (new User())->setRoles(['ROLE_USER']);

        $roleHierarchy = $this->createStub(RoleHierarchyInterface::class);
        $roleHierarchy->method('getReachableRoleNames')->willReturn(['ROLE_USER']);
        $voter = new CardVoter($roleHierarchy);

        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($user);

        $card = $this->createCardWithColumnBoardProject();

        foreach ([CardVoter::VIEW, CardVoter::EDIT, CardVoter::DELETE] as $attribute) {
            self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($token, $card, [$attribute]));
        }
    }

    public function testGrantsMemberForEachAttribute(): void
    {
        $user = (new User())->setRoles(['ROLE_USER']);
        $card = $this->createCardWithColumnBoardProject();
        $card->getColumn()?->getBoard()->getProject()->addUser($user);

        $roleHierarchy = $this->createStub(RoleHierarchyInterface::class);
        $roleHierarchy->method('getReachableRoleNames')->willReturn(['ROLE_USER']);
        $voter = new CardVoter($roleHierarchy);

        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($user);

        foreach ([CardVoter::VIEW, CardVoter::EDIT, CardVoter::DELETE] as $attribute) {
            self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($token, $card, [$attribute]));
        }
    }

    public function testGrantsRoleAdminRegardlessOfMembership(): void
    {
        $user = (new User())->setRoles(['ROLE_ADMIN']);
        $card = $this->createCardWithColumnBoardProject();

        $roleHierarchy = $this->createStub(RoleHierarchyInterface::class);
        $roleHierarchy->method('getReachableRoleNames')->willReturn(['ROLE_ADMIN', 'ROLE_USER']);
        $voter = new CardVoter($roleHierarchy);

        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($user);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($token, $card, [CardVoter::VIEW]));
    }

    public function testGrantsRoleSuperAdminRegardlessOfMembership(): void
    {
        $user = (new User())->setRoles(['ROLE_SUPER_ADMIN']);
        $card = $this->createCardWithColumnBoardProject();

        $roleHierarchy = $this->createStub(RoleHierarchyInterface::class);
        $roleHierarchy->method('getReachableRoleNames')->willReturn(['ROLE_SUPER_ADMIN', 'ROLE_ADMIN', 'ROLE_USER']);
        $voter = new CardVoter($roleHierarchy);

        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($user);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($token, $card, [CardVoter::VIEW]));
    }

    public function testDeniesWhenCardHasNoColumn(): void
    {
        $user = (new User())->setRoles(['ROLE_USER']);
        $card = new Card();

        $roleHierarchy = $this->createStub(RoleHierarchyInterface::class);
        $roleHierarchy->method('getReachableRoleNames')->willReturn(['ROLE_USER']);
        $voter = new CardVoter($roleHierarchy);

        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($user);

        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($token, $card, [CardVoter::VIEW]));
    }

    private function createCardWithColumnBoardProject(): Card
    {
        $project = new Project();
        $this->setEntityId($project, 1);

        $board = new Board();
        $this->setEntityId($board, 2);
        $board->setProject($project);

        $column = new Column();
        $this->setEntityId($column, 3);
        $column->setBoard($board);

        $card = new Card();
        $this->setEntityId($card, 10);
        $card->setColumn($column);

        return $card;
    }

    private function setEntityId(object $entity, int $id): void
    {
        $reflection = new \ReflectionProperty($entity, 'id');
        $reflection->setValue($entity, $id);
    }
}
