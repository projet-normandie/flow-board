<?php

declare(strict_types=1);

namespace App\Presentation\EventSubscriber;

use App\Domain\Entity\Enum\AuthType;
use App\Domain\Entity\LoginHistory;
use App\Domain\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\RememberMeAuthenticator;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * Successful logins go to the login_history table (shown in the profile and the
 * back-office); failed ones go to the "login" log channel, written straight to
 * stderr in prod, so brute-force attempts leave a trace.
 */
class LoginHistorySubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        #[Autowire(service: 'monolog.logger.login')]
        private readonly LoggerInterface $loginLogger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            LoginSuccessEvent::class => 'onLoginSuccess',
            LoginFailureEvent::class => 'onLoginFailure',
        ];
    }

    public function onLoginFailure(LoginFailureEvent $event): void
    {
        $request = $event->getRequest();
        $badge = $event->getPassport()?->getBadge(UserBadge::class);

        // Never log the submitted password: only the identifier and the reason.
        $this->loginLogger->warning('Login failed for "{identifier}" from {ip}: {reason}', [
            'identifier' => $badge instanceof UserBadge ? mb_substr($badge->getUserIdentifier(), 0, 180) : null,
            'ip' => $request->getClientIp(),
            'reason' => $event->getException()->getMessageKey(),
            'firewall' => $event->getFirewallName(),
        ]);
    }

    public function onLoginSuccess(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();

        if (!$user instanceof User) {
            return;
        }

        $request = $event->getRequest();
        $ipAddress = $request->getClientIp() ?? '0.0.0.0';
        $userAgent = $request->headers->get('User-Agent', '');

        $authType = $event->getAuthenticator() instanceof RememberMeAuthenticator
            ? AuthType::REMEMBER_ME
            : AuthType::FORM_LOGIN;

        $loginHistory = new LoginHistory($user, $ipAddress, $userAgent, $authType);

        $this->entityManager->persist($loginHistory);
        $this->entityManager->flush();
    }
}
