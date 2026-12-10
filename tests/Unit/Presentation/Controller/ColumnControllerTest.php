<?php

declare(strict_types=1);

namespace App\Tests\Unit\Presentation\Controller;

use App\Domain\Entity\Board;
use App\Domain\Entity\Column;
use App\Domain\Entity\Project;
use App\Presentation\Controller\ColumnController;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class ColumnControllerTest extends TestCase
{
    private ColumnController $controller;
    private Stub&AuthorizationCheckerInterface $authorizationChecker;
    private Container $container;

    protected function setUp(): void
    {
        $this->authorizationChecker = $this->createStub(AuthorizationCheckerInterface::class);
        $this->authorizationChecker->method('isGranted')->willReturn(true);

        $this->controller = new ColumnController();

        $this->container = new Container();
        $this->container->set('security.token_storage', $this->createStub(TokenStorageInterface::class));
        $this->container->set('security.authorization_checker', $this->authorizationChecker);

        $this->controller->setContainer($this->container);
    }

    public function testMoveUpdatesPositionWhenGranted(): void
    {
        $column = $this->createColumnWithBoardProject();

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::once())->method('flush');

        $request = new Request(server: ['CONTENT_TYPE' => 'application/json'], content: '{"position":2000}');
        $request->setMethod('POST');

        $response = $this->controller->move($request, $column, $entityManager);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame('{"success":true}', $response->getContent());
        self::assertSame(2000, $column->getPosition());
    }

    public function testMoveReturnsBadRequestWhenMissingPosition(): void
    {
        $column = $this->createColumnWithBoardProject();
        $entityManager = $this->createStub(EntityManagerInterface::class);

        $request = new Request(server: ['CONTENT_TYPE' => 'application/json'], content: '{}');
        $request->setMethod('POST');

        $response = $this->controller->move($request, $column, $entityManager);

        self::assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
    }

    public function testMoveDeniesAccessWhenNotGranted(): void
    {
        $column = $this->createColumnWithBoardProject();

        $authorizationChecker = $this->createStub(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturn(false);
        $this->container->set('security.authorization_checker', $authorizationChecker);
        $this->controller->setContainer($this->container);

        $entityManager = $this->createStub(EntityManagerInterface::class);

        $request = new Request(server: ['CONTENT_TYPE' => 'application/json'], content: '{"position":2000}');
        $request->setMethod('POST');

        $this->expectException(AccessDeniedException::class);

        $this->controller->move($request, $column, $entityManager);
    }

    private function createColumnWithBoardProject(): Column
    {
        $project = (new Project())->setName('P')->setColor('#ffffff');
        $board = (new Board())->setName('B')->setProject($project);
        $column = new Column();
        $column->setName('C');
        $column->setPosition(1000);
        $column->setBoard($board);

        return $column;
    }
}
