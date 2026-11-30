<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Fine;
use App\Enum\FineReason;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;

/** @extends AbstractCrudController<Fine> */
final class FineCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Fine::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Fine')
            ->setEntityLabelInPlural('Fines')
            ->setSearchFields(['member.email', 'member.cardNumber'])
            ->setDefaultSort(['createdAt' => 'DESC']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add('reason')
            ->add('paidAt');
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id');
        yield AssociationField::new('member');
        yield AssociationField::new('loan');
        yield ChoiceField::new('reason')->setChoices([
            'Late' => FineReason::Late,
            'Lost' => FineReason::Lost,
            'Damaged' => FineReason::Damaged,
        ]);
        yield MoneyField::new('amountCents', 'Amount')
            ->setCurrency('MAD')
            ->setStoredAsCents(true);
        yield DateTimeField::new('createdAt');
        yield DateTimeField::new('paidAt');
    }
}
