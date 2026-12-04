<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\Security;

use App\Application\Security\ProjectVoter;
use App\Domain\Entity\Project;
use App\Domain\Entity\User;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;

final class ProjectVoterTest extends TestCase
{
    public function testDeniesAccessForUnauthenticatedToken(): void
    {
        $roleHierarchy = $this->createStub(RoleHierarchyInterface::class);
        $voter = new ProjectVoter($roleHierarchy);

        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn(null);

        $project = new Project();

        $result = $voter->vote($token, $project, [ProjectVoter::VIEW]);

        self::assertSame(VoterInterface::ACCESS_DENIED, $result);
    }

    public function testDeniesNonMemberRegularUser(): void
    {
        $user = (new User())->setRoles(['ROLE_USER']);

        $roleHierarchy = $this->createStub(RoleHierarchyInterface::class);
        $roleHierarchy->method('getReachableRoleNames')->willReturn(['ROLE_USER']);
        $voter = new ProjectVoter($roleHierarchy);

        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($user);

        $project = new Project();

        $result = $voter->vote($token, $project, [ProjectVoter::VIEW]);

        self::assertSame(VoterInterface::ACCESS_DENIED, $result);
    }

    public function testGrantsMemberRegularUser(): void
    {
        $user = (new User())->setRoles(['ROLE_USER']);
        $project = (new Project())->setName('P')->setColor('#ffffff');
        $project->addUser($user);

        $roleHierarchy = $this->createStub(RoleHierarchyInterface::class);
        $roleHierarchy->method('getReachableRoleNames')->willReturn(['ROLE_USER']);
        $voter = new ProjectVoter($roleHierarchy);

        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($user);

        $result = $voter->vote($token, $project, [ProjectVoter::VIEW]);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $result);
    }

    public function testGrantsRoleAdminRegardlessOfMembership(): void
    {
        $user = (new User())->setRoles(['ROLE_ADMIN']);
        $project = new Project();

        $roleHierarchy = $this->createStub(RoleHierarchyInterface::class);
        $roleHierarchy->method('getReachableRoleNames')->willReturn(['ROLE_ADMIN', 'ROLE_USER']);
        $voter = new ProjectVoter($roleHierarchy);

        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($user);

        $result = $voter->vote($token, $project, [ProjectVoter::VIEW]);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $result);
    }

    public function testGrantsRoleSuperAdminRegardlessOfMembership(): void
    {
        $user = (new User())->setRoles(['ROLE_SUPER_ADMIN']);
        $project = new Project();

        $roleHierarchy = $this->createStub(RoleHierarchyInterface::class);
        $roleHierarchy->method('getReachableRoleNames')->willReturn(['ROLE_SUPER_ADMIN', 'ROLE_ADMIN', 'ROLE_USER']);
        $voter = new ProjectVoter($roleHierarchy);

        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($user);

        $result = $voter->vote($token, $project, [ProjectVoter::VIEW]);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $result);
    }
}
