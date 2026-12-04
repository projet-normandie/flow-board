<?php

declare(strict_types=1);

namespace App\Tests\Unit\Presentation\Controller;

use App\Application\Service\ActivityService;
use App\Domain\Entity\Project;
use App\Domain\Entity\User;
use App\Infrastructure\Doctrine\Repository\ProjectRepository;
use App\Presentation\Controller\HomeController;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Twig\Environment;

final class HomeControllerTest extends TestCase
{
    private HomeController $controller;
    private Stub&Environment $twig;
    private Stub&AuthorizationCheckerInterface $authorizationChecker;
    private User $user;
    private Container $container;

    protected function setUp(): void
    {
        $this->twig = $this->createStub(Environment::class);
        $this->authorizationChecker = $this->createStub(AuthorizationCheckerInterface::class);
        $this->authorizationChecker->method('isGranted')->willReturn(false);

        $this->user = new User();
        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($this->user);

        $tokenStorage = $this->createStub(TokenStorageInterface::class);
        $tokenStorage->method('getToken')->willReturn($token);

        $this->controller = new HomeController();

        $this->container = new Container();
        $this->container->set('twig', $this->twig);
        $this->container->set('security.token_storage', $tokenStorage);
        $this->container->set('security.authorization_checker', $this->authorizationChecker);

        $this->controller->setContainer($this->container);
    }

    public function testIndexRendersHomePage(): void
    {
        $repository = $this->createStub(ProjectRepository::class);
        $repository->method('findByUser')->willReturn([]);

        $this->twig->method('render')->willReturn('<html>home</html>');

        $activityService = $this->createStub(ActivityService::class);
        $activityService->method('getRecentActivity')->willReturn([]);

        $response = $this->controller->index($repository, $activityService);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame('<html>home</html>', $response->getContent());
    }

    public function testIndexPassesProjectsToTemplate(): void
    {
        $projects = [new Project(), new Project()];

        $repository = $this->createStub(ProjectRepository::class);
        $repository->method('findByUser')->willReturn($projects);

        $activityService = $this->createStub(ActivityService::class);
        $activityService->method('getRecentActivity')->willReturn([]);

        $twig = $this->createMock(Environment::class);
        $twig->expects(self::once())
            ->method('render')
            ->with(
                '@App/home/index.html.twig',
                self::callback(static function (array $params) use ($projects): bool {
                    return $params['projects'] === $projects
                        && \array_key_exists('recentActivity', $params);
                }),
            )
            ->willReturn('<html>home</html>');

        $this->container->set('twig', $twig);
        $this->controller->setContainer($this->container);

        $this->controller->index($repository, $activityService);
    }

    public function testIndexCallsFindAllForAdmin(): void
    {
        $authorizationChecker = $this->createStub(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturn(true);
        $this->container->set('security.authorization_checker', $authorizationChecker);
        $this->controller->setContainer($this->container);

        $repository = $this->createMock(ProjectRepository::class);
        $repository->expects(self::once())->method('findAll')->willReturn([]);
        $repository->expects(self::never())->method('findByUser');

        $this->twig->method('render')->willReturn('<html>home</html>');

        $activityService = $this->createStub(ActivityService::class);
        $activityService->method('getRecentActivity')->willReturn([]);

        $this->controller->index($repository, $activityService);
    }

    public function testIndexCallsFindByUserForRegularUser(): void
    {
        $repository = $this->createMock(ProjectRepository::class);
        $repository->expects(self::once())->method('findByUser')->with($this->user)->willReturn([]);
        $repository->expects(self::never())->method('findAll');

        $this->twig->method('render')->willReturn('<html>home</html>');

        $activityService = $this->createStub(ActivityService::class);
        $activityService->method('getRecentActivity')->willReturn([]);

        $this->controller->index($repository, $activityService);
    }
}
