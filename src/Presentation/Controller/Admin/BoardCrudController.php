<?php

declare(strict_types=1);

namespace App\Presentation\Controller\Admin;

use App\Domain\Entity\Board;
use App\Domain\Entity\Enum\BoardTemplate;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\KeyValueStore;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\Form\Event\PostSubmitEvent;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Validator\Constraints\NotNull;

/** @extends AbstractCrudController<Board> */
class BoardCrudController extends AbstractCrudController
{
    private const string TEMPLATE_FIELD = 'template';

    public static function getEntityFqcn(): string
    {
        return Board::class;
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield TextField::new('name', 'common.name');
        yield AssociationField::new('project', 'board.project');

        if ($pageName === Crud::PAGE_NEW) {
            $choices = [];
            foreach (BoardTemplate::cases() as $template) {
                $choices['board.template.' . $template->value] = $template;
            }

            yield ChoiceField::new(self::TEMPLATE_FIELD, 'board.template.label')
                ->setChoices($choices)
                ->setRequired(true)
                ->setHelp('board.template.help')
                ->setFormTypeOptions([
                    'mapped' => false,
                    'data' => BoardTemplate::DEVELOPMENT,
                    'choice_value' => static fn (?BoardTemplate $template): ?string => $template?->value,
                    'placeholder' => false,
                    'constraints' => [new NotNull()],
                ]);
        }
    }

    /**
     * The template is not a property of the board: its columns are added once
     * the form is submitted, and saved along with the new board.
     *
     * @return FormBuilderInterface<mixed>
     */
    public function createNewFormBuilder(
        EntityDto $entityDto,
        KeyValueStore $formOptions,
        AdminContext $context,
    ): FormBuilderInterface {
        $builder = parent::createNewFormBuilder($entityDto, $formOptions, $context);

        $builder->addEventListener(FormEvents::POST_SUBMIT, static function (PostSubmitEvent $event): void {
            $board = $event->getData();
            $template = $event->getForm()->get(self::TEMPLATE_FIELD)->getData();

            if ($board instanceof Board && $template instanceof BoardTemplate) {
                $board->applyTemplate($template);
            }
        });

        return $builder;
    }
}
