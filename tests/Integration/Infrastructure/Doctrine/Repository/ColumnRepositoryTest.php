<?php

declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Doctrine\Repository;

use App\Domain\Entity\Board;
use App\Domain\Entity\Column;
use App\Domain\Entity\Project;
use App\Domain\Entity\User;
use App\Infrastructure\Doctrine\Repository\ColumnRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ColumnRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private ColumnRepository $repository;

    protected function setUp(): void
    {
        self::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        assert($em instanceof EntityManagerInterface);
        $this->em = $em;
        $repository = static::getContainer()->get(ColumnRepository::class);
        assert($repository instanceof ColumnRepository);
        $this->repository = $repository;
        $this->em->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->em->rollback();
        parent::tearDown();
    }

    public function testRepositoryIsInstantiated(): void
    {
        self::assertInstanceOf(ColumnRepository::class, $this->repository);
    }

    public function testFindAllReturnsColumns(): void
    {
        $project = (new Project())->setName('P')->setColor('#ffffff');
        $board = (new Board())->setName('B')->setProject($project);
        $column = (new Column())->setName('To Do')->setPosition(1000)->setBoard($board);

        $this->em->persist($project);
        $this->em->persist($board);
        $this->em->persist($column);
        $this->em->flush();

        $results = $this->repository->findAll();

        self::assertContains($column, $results);
    }

    public function testCreateAccessibleQueryBuilderReturnsOnlyMemberProjectColumns(): void
    {
        $user = (new User())->setEmail('u@test.dev')->setPassword('x')->setFullName('U');

        $projectA = (new Project())->setName('A')->setColor('#111111');
        $projectA->addUser($user);
        $boardA = (new Board())->setName('BA')->setProject($projectA);
        $columnA = (new Column())->setName('CA')->setPosition(1000)->setBoard($boardA);

        $projectB = (new Project())->setName('B')->setColor('#222222');
        $boardB = (new Board())->setName('BB')->setProject($projectB);
        $columnB = (new Column())->setName('CB')->setPosition(1000)->setBoard($boardB);

        $this->em->persist($user);
        $this->em->persist($projectA);
        $this->em->persist($boardA);
        $this->em->persist($columnA);
        $this->em->persist($projectB);
        $this->em->persist($boardB);
        $this->em->persist($columnB);
        $this->em->flush();

        /** @var list<Column> $results */
        $results = $this->repository->createAccessibleQueryBuilder($user, false)->getQuery()->getResult();

        self::assertContains($columnA, $results);
        self::assertNotContains($columnB, $results);
    }

    public function testCreateAccessibleQueryBuilderReturnsAllColumnsWhenSeeAll(): void
    {
        $user = (new User())->setEmail('admin@test.dev')->setPassword('x')->setFullName('Admin');

        $projectA = (new Project())->setName('A')->setColor('#111111');
        $boardA = (new Board())->setName('BA')->setProject($projectA);
        $columnA = (new Column())->setName('CA')->setPosition(1000)->setBoard($boardA);

        $projectB = (new Project())->setName('B')->setColor('#222222');
        $boardB = (new Board())->setName('BB')->setProject($projectB);
        $columnB = (new Column())->setName('CB')->setPosition(1000)->setBoard($boardB);

        $this->em->persist($user);
        $this->em->persist($projectA);
        $this->em->persist($boardA);
        $this->em->persist($columnA);
        $this->em->persist($projectB);
        $this->em->persist($boardB);
        $this->em->persist($columnB);
        $this->em->flush();

        /** @var list<Column> $results */
        $results = $this->repository->createAccessibleQueryBuilder($user, true)->getQuery()->getResult();

        self::assertContains($columnA, $results);
        self::assertContains($columnB, $results);
    }
}
