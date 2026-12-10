<?php

declare(strict_types=1);

namespace App\Presentation\Form;

use App\Domain\Entity\Card;
use App\Domain\Entity\Column;
use App\Domain\Entity\Enum\CardPriority;
use App\Domain\Entity\Label;
use App\Domain\Entity\User;
use App\Infrastructure\Doctrine\Repository\ColumnRepository;
use App\Infrastructure\Doctrine\Repository\UserRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @extends AbstractType<Card>
 */
class CardFormType extends AbstractType
{
    public function __construct(
        private readonly Security $security,
        private readonly ColumnRepository $columnRepository,
        private readonly UserRepository $userRepository,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, [
                'label' => 'card.title_field',
                'required' => true,
            ]);

        if ($options['quick_mode']) {
            return;
        }

        $builder
            ->add('description', TextareaType::class, [
                'label' => 'card.description',
                'required' => false,
                'sanitize_html' => true,
                'sanitizer' => 'app.card_description',
                'attr' => [
                    'placeholder' => 'card.description_placeholder',
                    'data-controller' => 'quill',
                    'data-quill-toolbar-value' => 'full',
                ],
            ]);

        if (!$options['edit_mode']) {
            /** @var User $user */
            $user = $this->security->getUser();
            $seeAll = $this->security->isGranted('ROLE_ADMIN');

            $builder->add('column', EntityType::class, [
                'class' => Column::class,
                'label' => 'card.column',
                'query_builder' => fn () => $this->columnRepository->createAccessibleQueryBuilder($user, $seeAll),
            ]);
        }

        $builder
            ->add('priority', EnumType::class, [
                'class' => CardPriority::class,
                'label' => 'card.priority',
                'required' => false,
                'placeholder' => 'card.placeholder.select',
                'attr' => ['data-controller' => 'priority-selector'],
            ])
            ->add('dueDate', DateType::class, [
                'label' => 'card.due_date',
                'widget' => 'single_text',
                'required' => false,
            ])
            ->add('labels', EntityType::class, [
                'class' => Label::class,
                'label' => 'card.labels',
                'multiple' => true,
                'expanded' => false,
                'required' => false,
                'choice_attr' => fn (Label $label): array => ['data-color' => $label->getColor()],
                'attr' => ['data-controller' => 'tom-select'],
            ])
            ->add('assignees', EntityType::class, [
                'class' => User::class,
                'label' => 'card.assignees',
                'multiple' => true,
                'expanded' => false,
                'required' => false,
                'query_builder' => $this->assigneesQueryBuilder($builder->getData()),
                'attr' => ['data-controller' => 'tom-select'],
            ])
            ->add('reportedBy', TextType::class, [
                'label' => 'card.reported_by',
                'required' => false,
            ]);

        // In creation the column (so the project) is only known once submitted.
        $builder->addEventListener(FormEvents::POST_SUBMIT, $this->checkAssigneesAreMembers(...));
    }

    /**
     * Edit: members of the card's project. Creation: members of the projects
     * the user belongs to (any user for admins), checked again on submit.
     */
    private function assigneesQueryBuilder(mixed $card): \Closure
    {
        $project = $card instanceof Card ? $card->getColumn()?->getBoard()->getProject() : null;
        if ($project !== null) {
            return fn () => $this->userRepository->createProjectMembersQueryBuilder($project);
        }

        /** @var User $user */
        $user = $this->security->getUser();
        $seeAll = $this->security->isGranted('ROLE_ADMIN');

        return fn () => $this->userRepository->createColleaguesQueryBuilder($user, $seeAll);
    }

    private function checkAssigneesAreMembers(FormEvent $event): void
    {
        $card = $event->getData();
        $form = $event->getForm();
        if (!$card instanceof Card || !$form->has('assignees')) {
            return;
        }

        $project = $card->getColumn()?->getBoard()->getProject();
        if ($project === null) {
            return;
        }

        foreach ($card->getAssignees() as $assignee) {
            if (!$project->getUsers()->contains($assignee)) {
                $form->get('assignees')->addError(new FormError(
                    $this->translator->trans('card.error.assignee_not_member', ['%name%' => $assignee->getFullName()]),
                ));
            }
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Card::class,
            'quick_mode' => false,
            'edit_mode' => false,
        ]);
    }
}
