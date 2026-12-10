<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Domain\Entity\Card;
use App\Domain\Entity\Column;
use App\Domain\Entity\Comment;
use App\Domain\Entity\User;
use App\Tests\Factory\CardFactory;
use App\Tests\Factory\ColumnFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;

final class CsrfProtectionTest extends WebTestCase
{
    use Factories;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Card $card;
    private User $member;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();

        $em = static::getContainer()->get(EntityManagerInterface::class);
        assert($em instanceof EntityManagerInterface);
        $this->em = $em;

        $this->em->beginTransaction();

        $this->card = CardFactory::createOne();
        $this->member = UserFactory::createOne();
        $this->card->getColumn()?->getBoard()->getProject()->addUser($this->member);
        $this->em->flush();

        $this->client->loginUser($this->member);
    }

    protected function tearDown(): void
    {
        $this->em->rollback();
        parent::tearDown();
    }

    public function testCommentWithoutTokenIsRejected(): void
    {
        $this->client->request('POST', sprintf('/comments/%d/create', $this->card->getId()), [
            'content' => 'Forged comment',
        ]);

        self::assertSame(0, $this->commentCount());
    }

    public function testCommentWithTokenFromTheModalIsCreated(): void
    {
        $crawler = $this->client->request('GET', sprintf('/cards/%d/show', $this->card->getId()));
        $form = $crawler->filter(sprintf('form[action$="/comments/%d/create"]', $this->card->getId()))->form([
            'content' => 'Legit comment',
        ]);

        $this->client->submit($form);

        self::assertSame(1, $this->commentCount());
    }

    public function testCardMoveRequiresJsonContentType(): void
    {
        $target = $this->otherColumnOfSameBoard();

        $this->client->request(
            'POST',
            sprintf('/cards/%d/move', $this->card->getId()),
            server: ['CONTENT_TYPE' => 'text/plain'],
            content: json_encode(['columnId' => $target->getId(), 'position' => 1000], \JSON_THROW_ON_ERROR),
        );

        self::assertResponseStatusCodeSame(415);
        self::assertNotSame($target->getId(), $this->reloadedCard()->getColumn()?->getId());
    }

    public function testCardMoveWithJsonSucceeds(): void
    {
        $target = $this->otherColumnOfSameBoard();

        $this->client->request(
            'POST',
            sprintf('/cards/%d/move', $this->card->getId()),
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode(['columnId' => $target->getId(), 'position' => 1000], \JSON_THROW_ON_ERROR),
        );

        self::assertResponseIsSuccessful();
        self::assertSame($target->getId(), $this->reloadedCard()->getColumn()?->getId());
    }

    public function testColumnMoveRequiresJsonContentType(): void
    {
        $column = $this->card->getColumn();
        assert($column instanceof Column);

        $this->client->request(
            'POST',
            sprintf('/columns/%d/move', $column->getId()),
            server: ['CONTENT_TYPE' => 'application/x-www-form-urlencoded'],
            content: json_encode(['position' => 99000], \JSON_THROW_ON_ERROR),
        );

        self::assertResponseStatusCodeSame(415);
    }

    public function testLogoutWithoutTokenKeepsTheSession(): void
    {
        $this->client->request('GET', '/logout', server: ['HTTP_SEC_FETCH_SITE' => 'cross-site']);

        $this->client->request('GET', '/profile');
        self::assertResponseIsSuccessful();
    }

    public function testLogoutLinkFromTheMenuLogsOut(): void
    {
        $crawler = $this->client->request('GET', '/profile');
        $link = $crawler->filter('a.dropdown-item[href*="/logout"]')->link();

        $this->client->click($link);

        $this->client->request('GET', '/profile');
        self::assertResponseRedirects('/login');
    }

    private function commentCount(): int
    {
        return $this->em->getRepository(Comment::class)->count(['card' => $this->card]);
    }

    private function otherColumnOfSameBoard(): Column
    {
        $source = $this->card->getColumn();
        assert($source instanceof Column);

        return ColumnFactory::createOne(['board' => $source->getBoard(), 'position' => 99000]);
    }

    private function reloadedCard(): Card
    {
        $this->em->clear();
        $card = $this->em->find(Card::class, $this->card->getId());
        assert($card instanceof Card);

        return $card;
    }
}
