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
 * `user.projects` field (`multiple => true`, `by_reference => false` — see
 * UserCrudController::configureFields()) to verify that submitting the
 * inverse side of User<->Project (User::$projects, mappedBy
 * Project::$users) actually persists the relation. Without
 * `by_reference => false`, Symfony's form mapper mutates the inverse-side
 * collection object in place, bypassing User::addProject()/Project::addUser(),
 * so Doctrine — which only tracks the owning side for ManyToMany — never
 * persists the change.
 */
final class UserProjectsAssociationFieldTest extends KernelTestCase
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

        $form = $this->formFactory->createBuilder(FormType::class, $user, [
            'data_class' => User::class,
            'csrf_protection' => false,
        ])
            ->add('projects', EntityType::class, [
                'class' => Project::class,
                'multiple' => true,
                'by_reference' => false,
            ])
            ->getForm();

        $form->submit(['projects' => [(string) $project->getId()]]);

        self::assertTrue($form->isValid());

        $this->em->flush();
        $this->em->clear();

        $reloadedProject = $this->em->find(Project::class, $project->getId());
        self::assertNotNull($reloadedProject);
        self::assertTrue($reloadedProject->getUsers()->exists(
            static fn (int $key, User $u): bool => $u->getId() === $user->getId(),
        ));
    }
}
