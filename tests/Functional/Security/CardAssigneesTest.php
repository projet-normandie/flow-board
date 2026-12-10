<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Domain\Entity\Card;
use App\Domain\Entity\Column;
use App\Domain\Entity\User;
use App\Tests\Factory\CardFactory;
use App\Tests\Factory\ColumnFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;

final class CardAssigneesTest extends WebTestCase
{
    use Factories;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Card $card;
    private User $member;
    private User $teammate;
    private User $outsider;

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
        $this->teammate = UserFactory::createOne();
        $this->outsider = UserFactory::createOne();
        $project = $this->card->getColumn()?->getBoard()->getProject();
        assert(null !== $project);
        $project->addUser($this->member);
        $project->addUser($this->teammate);
        $this->em->flush();

        $this->client->loginUser($this->member);
    }

    protected function tearDown(): void
    {
        $this->em->rollback();
        parent::tearDown();
    }

    public function testEditFormOnlyOffersProjectMembers(): void
    {
        $crawler = $this->client->request('GET', sprintf('/cards/%d/edit-modal', $this->card->getId()));

        $choices = $this->assigneeChoices($crawler);
        self::assertContains((string) $this->teammate->getId(), $choices);
        self::assertNotContains((string) $this->outsider->getId(), $choices);
    }

    public function testNewCardFormDoesNotOfferUsersOutsideMyProjects(): void
    {
        $crawler = $this->client->request('GET', '/cards/new');

        $choices = $this->assigneeChoices($crawler);
        self::assertContains((string) $this->teammate->getId(), $choices);
        self::assertNotContains((string) $this->outsider->getId(), $choices);
    }

    public function testNewCardRejectsAnAssigneeFromAnotherProjectOfMine(): void
    {
        // The member is in two projects; the teammate of the second one is not
        // a member of the project the card is created in.
        $otherColumn = ColumnFactory::createOne();
        $otherProject = $otherColumn->getBoard()->getProject();
        $otherTeammate = UserFactory::createOne();
        $otherProject->addUser($this->member);
        $otherProject->addUser($otherTeammate);
        $this->em->flush();

        $column = $this->card->getColumn();
        assert($column instanceof Column);
        $crawler = $this->client->request('GET', '/cards/new');
        $form = $crawler->filter('form[name="card_form"]')->form();
        $form['card_form[title]'] = 'Forged assignee';
        $form['card_form[column]'] = (string) $column->getId();
        $form['card_form[assignees]'] = [(string) $otherTeammate->getId()];

        $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->em->getRepository(Card::class)->count(['title' => 'Forged assignee']));
    }

    /** @return list<string> */
    private function assigneeChoices(Crawler $crawler): array
    {
        return $crawler->filter('select[name="card_form[assignees][]"] option')->each(
            static fn (Crawler $option): string => (string) $option->attr('value'),
        );
    }
}
