<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Copy;
use App\Enum\CopyStatus;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

/** @extends AbstractCrudController<Copy> */
final class CopyCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Copy::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Copy')
            ->setEntityLabelInPlural('Copies')
            ->setSearchFields(['barcode', 'edition.title', 'edition.isbn'])
            ->setDefaultSort(['barcode' => 'ASC']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add('status')
            ->add('homeSite')
            ->add('currentSite');
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield TextField::new('barcode');
        yield AssociationField::new('edition')->autocomplete();
        yield AssociationField::new('homeSite');
        yield AssociationField::new('currentSite');
        yield ChoiceField::new('status')->setChoices([
            'Available' => CopyStatus::Available,
            'On loan' => CopyStatus::OnLoan,
            'On hold' => CopyStatus::OnHold,
            'In transit' => CopyStatus::InTransit,
            'Lost' => CopyStatus::Lost,
            'Damaged' => CopyStatus::Damaged,
            'Withdrawn' => CopyStatus::Withdrawn,
        ])->renderAsBadges([
            CopyStatus::Available->value => 'success',
            CopyStatus::OnLoan->value => 'warning',
            CopyStatus::OnHold->value => 'info',
            CopyStatus::InTransit->value => 'primary',
            CopyStatus::Lost->value => 'danger',
            CopyStatus::Damaged->value => 'danger',
            CopyStatus::Withdrawn->value => 'secondary',
        ]);
        yield TextField::new('conditionNote')->hideOnIndex();
    }
}
