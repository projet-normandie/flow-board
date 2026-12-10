<?php

declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Repository;

use App\Domain\Entity\Project;
use App\Domain\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/**
 * @extends ServiceEntityRepository<User>
 */
class UserRepository extends ServiceEntityRepository implements PasswordUpgraderInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        assert($user instanceof User);
        $user->setPassword($newHashedPassword);
        $this->getEntityManager()->persist($user);
        $this->getEntityManager()->flush();
    }

    public function createProjectMembersQueryBuilder(Project $project): QueryBuilder
    {
        return $this->createQueryBuilder('u')
            ->join('u.projects', 'p')
            ->andWhere('p = :project')
            ->setParameter('project', $project)
            ->orderBy('u.fullName', 'ASC');
    }

    /**
     * Users who share at least one project with $user (everyone when $seeAll).
     */
    public function createColleaguesQueryBuilder(User $user, bool $seeAll): QueryBuilder
    {
        $qb = $this->createQueryBuilder('u')->orderBy('u.fullName', 'ASC');

        if (!$seeAll) {
            $qb->andWhere(
                $qb->expr()->in(
                    'u.id',
                    $this->getEntityManager()->createQueryBuilder()
                        ->select('colleague.id')
                        ->from(User::class, 'colleague')
                        ->join('colleague.projects', 'sharedProject')
                        ->join('sharedProject.users', 'me')
                        ->where('me = :me')
                        ->getDQL(),
                ),
            )->setParameter('me', $user);
        }

        return $qb;
    }
}
