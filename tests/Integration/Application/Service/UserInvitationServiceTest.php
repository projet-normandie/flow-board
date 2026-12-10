<?php

declare(strict_types=1);

namespace App\Tests\Integration\Application\Service;

use App\Application\Service\UserInvitationService;
use App\Domain\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;
use Symfony\Component\Mime\Email;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * An admin creates users from EasyAdmin without choosing a password
 * (UserCrudController::persistEntity() delegates to this service): the user
 * must be persisted with an unusable password — the column is NOT NULL — and
 * receive an invitation email to choose their own via the reset password flow.
 */
final class UserInvitationServiceTest extends KernelTestCase
{
    use MailerAssertionsTrait;

    private EntityManagerInterface $em;
    private UserInvitationService $service;

    protected function setUp(): void
    {
        self::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        assert($em instanceof EntityManagerInterface);
        $this->em = $em;
        $service = static::getContainer()->get(UserInvitationService::class);
        assert($service instanceof UserInvitationService);
        $this->service = $service;
        $this->em->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->em->rollback();
        parent::tearDown();
    }

    public function testInviteNewUserPersistsUserWithoutKnownPassword(): void
    {
        $user = (new User())->setEmail(uniqid('u') . '@test.com')->setFullName('New User');

        $this->service->inviteNewUser($user);

        self::assertNotNull($user->getId());
        self::assertNotSame('', $user->getPassword());

        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        assert($hasher instanceof UserPasswordHasherInterface);
        self::assertFalse($hasher->isPasswordValid($user, ''));
    }

    public function testInviteNewUserStoresALongLivedResetToken(): void
    {
        $user = (new User())->setEmail(uniqid('u') . '@test.com')->setFullName('New User');

        $this->service->inviteNewUser($user);

        self::assertNotNull($user->getResetPasswordSelector());
        $expiresAt = $user->getResetPasswordExpiresAt();
        self::assertNotNull($expiresAt);
        self::assertGreaterThan(
            (new \DateTimeImmutable('+6 days'))->getTimestamp(),
            $expiresAt->getTimestamp(),
        );
    }

    public function testInviteNewUserSendsInvitationEmailWithResetLink(): void
    {
        $email = uniqid('u') . '@test.com';
        $user = (new User())->setEmail($email)->setFullName('New User');

        $this->service->inviteNewUser($user);

        // Sent right away, never queued: the queue would store the token in clear.
        self::assertQueuedEmailCount(0);
        self::assertEmailCount(1);
        $message = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $message);
        self::assertEmailAddressContains($message, 'To', $email);
        self::assertEmailHtmlBodyContains($message, '/reset-password/reset/');
        self::assertEmailHtmlBodyContains($message, 'New User');
    }
}
