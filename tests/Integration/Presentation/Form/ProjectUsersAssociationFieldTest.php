<?php

declare(strict_types=1);

namespace App\Tests\Integration\Presentation\Form;

use App\Domain\Entity\Project;
use App\Domain\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormFactoryInterface;

/**
 * Reproduces what EasyAdmin's AssociationField generates for the
 * `project.users` field (`multiple => true`, no `by_reference` option — see
 * ProjectCrudController::configureFields()). Unlike the inverse-side
 * `user.projects` field, this one submits the owning side of User<->Project
 * (Project::$users), so Symfony's default `by_reference => true` mutates the
 * exact collection Doctrine tracks for this ManyToMany — no explicit
 * `by_reference => false` is needed here.
 */
final class ProjectUsersAssociationFieldTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private FormFactoryInterface $formFactory;

    protected function setUp(): void
    {
        self::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        assert($em instanceof EntityManagerInterface);
        $this->em = $em;
        $formFactory = static::getContainer()->get(FormFactoryInterface::class);
        assert($formFactory instanceof FormFactoryInterface);
        $this->formFactory = $formFactory;
        $this->em->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->em->rollback();
        parent::tearDown();
    }

    public function testSubmittingTheAssociationFieldPersistsTheMembership(): void
    {
        $user = (new User())->setEmail(uniqid('u') . '@test.com')->setPassword('pass')->setFullName('U');
        $project = (new Project())->setName('P')->setColor('#ffffff');

        $this->em->persist($user);
        $this->em->persist($project);
        $this->em->flush();

        $form = $this->formFactory->createBuilder(FormType::class, $project, [
            'data_class' => Project::class,
            'csrf_protection' => false,
        ])
            ->add('users', EntityType::class, [
                'class' => User::class,
                'multiple' => true,
            ])
            ->getForm();

        $form->submit(['users' => [(string) $user->getId()]]);

        self::assertTrue($form->isValid());

        $this->em->flush();
        $this->em->clear();

        $reloadedUser = $this->em->find(User::class, $user->getId());
        self::assertNotNull($reloadedUser);
        self::assertTrue($reloadedUser->getProjects()->exists(
            static fn (int $key, Project $p): bool => $p->getId() === $project->getId(),
        ));
    }
}
