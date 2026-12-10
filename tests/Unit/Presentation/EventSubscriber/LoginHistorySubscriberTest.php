<?php

declare(strict_types=1);

namespace App\Tests\Unit\Presentation\EventSubscriber;

use App\Presentation\EventSubscriber\LoginHistorySubscriber;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\PasswordCredentials;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;

final class LoginHistorySubscriberTest extends TestCase
{
    public function testFailedLoginIsLoggedWithoutThePassword(): void
    {
        $logger = new class extends AbstractLogger {
            /** @var list<array{level: mixed, message: string, context: array<mixed>}> */
            public array $records = [];

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                $this->records[] = ['level' => $level, 'message' => (string) $message, 'context' => $context];
            }
        };
        $subscriber = new LoginHistorySubscriber($this->createStub(EntityManagerInterface::class), $logger);

        $request = Request::create('/login', 'POST', server: ['REMOTE_ADDR' => '203.0.113.7']);
        $passport = new Passport(new UserBadge('jane@example.test'), new PasswordCredentials('secret-password'));
        $subscriber->onLoginFailure(new LoginFailureEvent(
            new BadCredentialsException(),
            $this->createStub(AuthenticatorInterface::class),
            $request,
            null,
            'main',
            $passport,
        ));

        self::assertCount(1, $logger->records);
        $record = $logger->records[0];
        self::assertSame('warning', $record['level']);
        self::assertSame('jane@example.test', $record['context']['identifier']);
        self::assertSame('203.0.113.7', $record['context']['ip']);
        self::assertStringNotContainsString('secret-password', json_encode($record, \JSON_THROW_ON_ERROR));
    }
}
