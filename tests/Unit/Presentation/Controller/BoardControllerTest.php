<?php

declare(strict_types=1);

namespace App\Tests\Unit\Presentation\Controller;

use App\Domain\Entity\Board;
use App\Domain\Entity\Project;
use App\Presentation\Controller\BoardController;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class BoardControllerTest extends TestCase
{
    private BoardController $controller;
    private Stub&UrlGeneratorInterface $urlGenerator;
    private Container $container;

    protected function setUp(): void
    {
        $this->urlGenerator = $this->createStub(UrlGeneratorInterface::class);

        $this->controller = new BoardController();

        $container = new Container();
        $container->set('router', $this->urlGenerator);
        $container->set('security.token_storage', $this->createStub(TokenStorageInterface::class));
        $authorizationChecker = $this->createStub(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturn(true);
        $container->set('security.authorization_checker', $authorizationChecker);
        $this->container = $container;

        $this->controller->setContainer($container);
    }

    public function testIndexRedirectsToProjectBoard(): void
    {
        $project = new Project();
        $this->setEntityId($project, 1);

        $board = new Board();
        $this->setEntityId($board, 5);
        $board->setProject($project);

        $this->urlGenerator->method('generate')->willReturn('/project/1/board/5');

        $response = $this->controller->index($board);

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame('/project/1/board/5', $response->getTargetUrl());
    }

    public function testIndexDeniesNonMembers(): void
    {
        $project = new Project();
        $board = new Board();
        $board->setProject($project);

        $authorizationChecker = $this->createStub(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturn(false);
        $this->container->set('security.authorization_checker', $authorizationChecker);

        $this->expectException(AccessDeniedException::class);

        $this->controller->index($board);
    }

    public function testIndexReturnsMovedPermanently(): void
    {
        $project = new Project();
        $this->setEntityId($project, 1);

        $board = new Board();
        $this->setEntityId($board, 5);
        $board->setProject($project);

        $this->urlGenerator->method('generate')->willReturn('/project/1/board/5');

        $response = $this->controller->index($board);

        self::assertSame(Response::HTTP_MOVED_PERMANENTLY, $response->getStatusCode());
    }

    public function testIndexGeneratesCorrectRoute(): void
    {
        $project = new Project();
        $this->setEntityId($project, 1);

        $board = new Board();
        $this->setEntityId($board, 5);
        $board->setProject($project);

        $urlGenerator = $this->createMock(UrlGeneratorInterface::class);
        $urlGenerator->expects(self::once())
            ->method('generate')
            ->with('app_project_board', ['id' => 1, 'boardId' => 5])
            ->willReturn('/project/1/board/5');

        $container = new Container();
        $container->set('router', $urlGenerator);
        $container->set('security.token_storage', $this->createStub(TokenStorageInterface::class));
        $authorizationChecker = $this->createStub(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturn(true);
        $container->set('security.authorization_checker', $authorizationChecker);
        $this->container = $container;
        $this->controller->setContainer($container);

        $this->controller->index($board);
    }

    private function setEntityId(object $entity, int $id): void
    {
        $reflection = new \ReflectionProperty($entity, 'id');
        $reflection->setValue($entity, $id);
    }
}
