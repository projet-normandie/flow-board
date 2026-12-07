<?php

declare(strict_types=1);

namespace App\Application\Service;

use App\Domain\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use SymfonyCasts\Bundle\ResetPassword\ResetPasswordHelperInterface;

/**
 * Creates a user on behalf of an admin, who never knows the password: the
 * user is stored with a random (unusable) password and receives an invitation
 * email pointing to the reset password flow to choose their own.
 */
final readonly class UserInvitationService
{
    /** Invitation links stay valid longer than a regular reset request (1h). */
    private const int INVITATION_LIFETIME = 7 * 24 * 3600;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserPasswordHasherInterface $passwordHasher,
        private ResetPasswordHelperInterface $resetPasswordHelper,
        private MailerInterface $mailer,
        private TranslatorInterface $translator,
    ) {
    }

    public function inviteNewUser(User $user): void
    {
        $user->setPassword($this->passwordHasher->hashPassword($user, bin2hex(random_bytes(32))));

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        // The lifetime argument is only declared as a comment on the interface
        // (planned for the next major), but ResetPasswordHelper accepts it.
        // @phpstan-ignore arguments.count
        $resetToken = $this->resetPasswordHelper->generateResetToken($user, self::INVITATION_LIFETIME);

        $email = (new TemplatedEmail())
            ->to($user->getEmail())
            ->subject($this->translator->trans('user_invitation.email.subject'))
            ->htmlTemplate('@App/user_invitation/email.html.twig')
            ->context([
                'user' => $user,
                'resetToken' => $resetToken,
            ]);

        $this->mailer->send($email);
    }
}
