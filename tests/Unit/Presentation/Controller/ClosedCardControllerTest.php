<?php

declare(strict_types=1);

namespace App\Tests\Unit\Presentation\Controller;

use App\Domain\Entity\User;
use App\Infrastructure\Doctrine\Repository\CardRepository;
use App\Presentation\Controller\ClosedCardController;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Twig\Environment;

final class ClosedCardControllerTest extends TestCase
{
    private ClosedCardController $controller;
    private Stub&Environment $twig;
    private Stub&AuthorizationCheckerInterface $authorizationChecker;
    private User $user;
    private Container $container;

    protected function setUp(): void
    {
        $this->twig = $this->createStub(Environment::class);
        $this->twig->method('render')->willReturn('<html>closed cards</html>');

        $this->authorizationChecker = $this->createStub(AuthorizationCheckerInterface::class);
        $this->authorizationChecker->method('isGranted')->willReturn(false);

        $this->user = new User();
        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($this->user);

        $tokenStorage = $this->createStub(TokenStorageInterface::class);
        $tokenStorage->method('getToken')->willReturn($token);

        $this->controller = new ClosedCardController();

        $this->container = new Container();
        $this->container->set('twig', $this->twig);
        $this->container->set('security.token_storage', $tokenStorage);
        $this->container->set('security.authorization_checker', $this->authorizationChecker);

        $this->controller->setContainer($this->container);
    }

    public function testIndexCallsFindClosedCardsWithSeeAllFalseForRegularUser(): void
    {
        $repository = $this->createMock(CardRepository::class);
        $repository->expects(self::once())
            ->method('findClosedCards')
            ->with($this->user, false)
            ->willReturn([]);

        $this->controller->index($repository);
    }

    public function testIndexCallsFindClosedCardsWithSeeAllTrueForAdmin(): void
    {
        $authorizationChecker = $this->createStub(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturn(true);
        $this->container->set('security.authorization_checker', $authorizationChecker);
        $this->controller->setContainer($this->container);

        $repository = $this->createMock(CardRepository::class);
        $repository->expects(self::once())
            ->method('findClosedCards')
            ->with($this->user, true)
            ->willReturn([]);

        $this->controller->index($repository);
    }
}
