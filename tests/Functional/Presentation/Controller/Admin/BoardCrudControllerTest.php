<?php

declare(strict_types=1);

namespace App\Tests\Functional\Presentation\Controller\Admin;

use App\Domain\Entity\Board;
use App\Domain\Entity\Column;
use App\Domain\Entity\Project;
use App\Tests\Factory\BoardFactory;
use App\Tests\Factory\ColumnFactory;
use App\Tests\Factory\ProjectFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;

final class BoardCrudControllerTest extends WebTestCase
{
    use Factories;

    private const string BOARD_NAME = 'Board created from the admin';

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Project $project;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();

        $em = static::getContainer()->get(EntityManagerInterface::class);
        assert($em instanceof EntityManagerInterface);
        $this->em = $em;

        $this->em->beginTransaction();

        $this->project = ProjectFactory::createOne();
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ADMIN']]));
    }

    protected function tearDown(): void
    {
        $this->em->rollback();
        parent::tearDown();
    }

    public function testTypeIsPreselectedAndTranslated(): void
    {
        $this->client->request('GET', '/locale/fr');

        $select = $this->openNewForm()->filter('select[name="Board[template]"]');

        self::assertSame('development', $select->filter('option[selected]')->attr('value'));
        self::assertSame(
            ['Développement', 'Commercial', 'Support', 'Technique', 'Vide'],
            $select->filter('option')->each(static fn (Crawler $option): string => trim($option->text())),
        );
    }

    /**
     * @param array<string, int> $expected
     */
    #[DataProvider('provideTemplates')]
    public function testNewBoardGetsTheColumnsOfItsType(string $template, array $expected): void
    {
        $this->submitNewForm(['template' => $template]);

        self::assertResponseRedirects();
        self::assertSame($expected, $this->columnsOf($this->createdBoard()));
    }

    /**
     * @return iterable<string, array{string, array<string, int>}>
     */
    public static function provideTemplates(): iterable
    {
        yield 'development' => ['development', [
            'Backlog' => 1000,
            'To Do' => 2000,
            'In Progress' => 3000,
            'Review' => 4000,
            'Done' => 5000,
        ]];
        yield 'support' => ['support', [
            'Nouvelle demande' => 1000,
            'En cours' => 2000,
            'En attente' => 3000,
            'Résolu' => 4000,
        ]];
        yield 'empty' => ['empty', []];
    }

    /**
     * @param array<string, string> $values
     */
    #[DataProvider('provideInvalidTypes')]
    public function testInvalidTypeIsRejected(array $values): void
    {
        $this->submitNewForm($values);

        self::assertResponseStatusCodeSame(422);
        self::assertNull($this->findCreatedBoard());
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function provideInvalidTypes(): iterable
    {
        yield 'unknown' => [['template' => 'unknown']];
        yield 'missing' => [[]];
    }

    public function testEditingABoardLeavesItsColumnsUnchanged(): void
    {
        $board = BoardFactory::createOne(['project' => $this->project]);
        ColumnFactory::createOne(['board' => $board, 'name' => 'Custom', 'position' => 1000]);

        $crawler = $this->client->request('GET', sprintf('/admin/board/%d/edit', $board->getId()));
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('[name="Board[template]"]'));

        $this->client->submit($crawler->filter('form[name="Board"]')->form(['Board[name]' => self::BOARD_NAME]));

        self::assertResponseRedirects();
        self::assertSame(['Custom' => 1000], $this->columnsOf($this->createdBoard()));
    }

    private function openNewForm(): Crawler
    {
        $crawler = $this->client->request('GET', '/admin/board/new');
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    /**
     * Sent as a raw request so that values the select does not offer can be tested.
     *
     * @param array<string, string> $values
     */
    private function submitNewForm(array $values): void
    {
        $form = $this->openNewForm()->filter('form[name="Board"]')->form();
        /** @var array{Board: array<string, string>} $data */
        $data = $form->getPhpValues();
        unset($data['Board']['template']);
        $data['Board'] = [
            ...$data['Board'],
            'name' => self::BOARD_NAME,
            'project' => (string) $this->project->getId(),
            ...$values,
        ];

        $this->client->request('POST', $form->getUri(), $data);
    }

    private function findCreatedBoard(): ?Board
    {
        $this->em->clear();

        return $this->em->getRepository(Board::class)->findOneBy(['name' => self::BOARD_NAME]);
    }

    private function createdBoard(): Board
    {
        $board = $this->findCreatedBoard();
        self::assertNotNull($board);

        return $board;
    }

    /**
     * @return array<string, int>
     */
    private function columnsOf(Board $board): array
    {
        $columns = [];
        /** @var Column $column */
        foreach ($board->getColumns() as $column) {
            $columns[$column->getName()] = $column->getPosition();
        }

        return $columns;
    }
}
