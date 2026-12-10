<?php

declare(strict_types=1);

namespace App\Tests\Unit\Presentation\Controller;

use App\Application\Service\ActivityService;
use App\Domain\Entity\Board;
use App\Domain\Entity\Card;
use App\Domain\Entity\Column;
use App\Domain\Entity\Comment;
use App\Domain\Entity\Project;
use App\Domain\Entity\User;
use App\Presentation\Controller\CommentController;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

final class CommentControllerTest extends TestCase
{
    private CommentController $controller;
    private Stub&Environment $twig;
    private Stub&AuthorizationCheckerInterface $authorizationChecker;
    private Stub&CsrfTokenManagerInterface $csrfTokenManager;
    private User $user;
    private Container $container;

    protected function setUp(): void
    {
        $this->twig = $this->createStub(Environment::class);
        $this->twig->method('render')->willReturn('<html>show modal</html>');

        $this->authorizationChecker = $this->createStub(AuthorizationCheckerInterface::class);
        $this->authorizationChecker->method('isGranted')->willReturn(true);

        $this->csrfTokenManager = $this->createStub(CsrfTokenManagerInterface::class);

        $this->user = new User();
        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($this->user);

        $tokenStorage = $this->createStub(TokenStorageInterface::class);
        $tokenStorage->method('getToken')->willReturn($token);

        $activityService = $this->createStub(ActivityService::class);
        $activityService->method('getCardTimeline')->willReturn([]);

        $this->controller = new CommentController($activityService);

        $this->container = new Container();
        $this->container->set('twig', $this->twig);
        $this->container->set('security.token_storage', $tokenStorage);
        $this->container->set('security.authorization_checker', $this->authorizationChecker);
        $this->container->set('security.csrf.token_manager', $this->csrfTokenManager);

        $this->controller->setContainer($this->container);
    }

    // -- create() ---------------------------------------------------------------

    public function testCreateAddsCommentWhenGranted(): void
    {
        $card = $this->createCardWithColumnBoardProject();

        $this->csrfTokenManager->method('isTokenValid')->willReturn(true);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::once())->method('persist');
        $entityManager->expects(self::once())->method('flush');

        $request = new Request(request: ['content' => 'Hello', '_token' => 'valid-token']);
        $request->setMethod('POST');

        $this->controller->create($request, $card, $entityManager);
    }

    public function testCreateIgnoresRequestWithInvalidCsrfToken(): void
    {
        $card = $this->createCardWithColumnBoardProject();

        $this->csrfTokenManager->method('isTokenValid')->willReturn(false);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('persist');

        $request = new Request(request: ['content' => 'Hello', '_token' => 'forged-token']);
        $request->setMethod('POST');

        $this->controller->create($request, $card, $entityManager);
    }

    public function testCreateDeniesAccessWhenNotGranted(): void
    {
        $card = $this->createCardWithColumnBoardProject();

        $authorizationChecker = $this->createStub(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturn(false);
        $this->container->set('security.authorization_checker', $authorizationChecker);
        $this->controller->setContainer($this->container);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('persist');

        $request = new Request(request: ['content' => 'Hello']);
        $request->setMethod('POST');

        $this->expectException(AccessDeniedException::class);

        $this->controller->create($request, $card, $entityManager);
    }

    // -- delete() ---------------------------------------------------------------

    public function testDeleteRemovesCommentWhenGrantedAndAuthor(): void
    {
        $card = $this->createCardWithColumnBoardProject();
        $comment = (new Comment())->setContent('Hi')->setAuthor($this->user)->setCard($card);

        $this->csrfTokenManager->method('isTokenValid')->willReturn(true);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::once())->method('remove')->with($comment);
        $entityManager->expects(self::once())->method('flush');

        $request = new Request(request: ['_token' => 'valid-token']);
        $request->setMethod('POST');

        $this->controller->delete($request, $comment, $entityManager);
    }

    public function testDeleteDeniesAccessWhenNotGranted(): void
    {
        $card = $this->createCardWithColumnBoardProject();
        $comment = (new Comment())->setContent('Hi')->setAuthor($this->user)->setCard($card);

        $authorizationChecker = $this->createStub(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturn(false);
        $this->container->set('security.authorization_checker', $authorizationChecker);
        $this->controller->setContainer($this->container);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('remove');

        $request = new Request(request: ['_token' => 'valid-token']);
        $request->setMethod('POST');

        $this->expectException(AccessDeniedException::class);

        $this->controller->delete($request, $comment, $entityManager);
    }

    private function createCardWithColumnBoardProject(): Card
    {
        $project = (new Project())->setName('P')->setColor('#ffffff');
        $board = (new Board())->setName('B')->setProject($project);
        $column = (new Column())->setName('C')->setPosition(1000)->setBoard($board);
        $card = new Card();
        $card->setColumn($column);

        return $card;
    }
}
