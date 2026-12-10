<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Domain\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Refuses disabled accounts at login and, with user_checker_on_refresh,
 * on every request of an already open session or remember-me cookie.
 */
final class UserChecker implements UserCheckerInterface
{
    public const string DISABLED_MESSAGE = 'Account is disabled.';

    public function checkPreAuth(UserInterface $user): void
    {
        if ($user instanceof User && !$user->isEnabled()) {
            throw new CustomUserMessageAccountStatusException(self::DISABLED_MESSAGE);
        }
    }

    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
    }
}
