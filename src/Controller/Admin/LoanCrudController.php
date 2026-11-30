<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Loan;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;

/** @extends AbstractCrudController<Loan> */
final class LoanCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Loan::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Loan')
            ->setEntityLabelInPlural('Loans')
            ->setSearchFields(['copy.barcode', 'copy.edition.title', 'member.email', 'member.cardNumber'])
            ->setDefaultSort(['loanedAt' => 'DESC']);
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
            ->add('loanSite')
            ->add('returnSite')
            ->add('returnedAt')
            ->add('dueAt');
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id');
        yield AssociationField::new('copy');
        yield AssociationField::new('member');
        yield AssociationField::new('loanSite');
        yield AssociationField::new('returnSite');
        yield DateTimeField::new('loanedAt');
        yield DateTimeField::new('dueAt');
        yield DateTimeField::new('returnedAt');
        yield IntegerField::new('renewalCount');
    }
}
