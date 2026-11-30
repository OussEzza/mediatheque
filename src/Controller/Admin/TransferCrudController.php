<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Transfer;
use App\Enum\TransferStatus;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;

/** @extends AbstractCrudController<Transfer> */
final class TransferCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Transfer::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Transfer')
            ->setEntityLabelInPlural('Transfers')
            ->setSearchFields(['copy.barcode', 'copy.edition.title'])
            ->setDefaultSort(['requestedAt' => 'DESC']);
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
            ->add('status')
            ->add('fromSite')
            ->add('toSite');
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id');
        yield AssociationField::new('copy');
        yield AssociationField::new('fromSite');
        yield AssociationField::new('toSite');
        yield ChoiceField::new('status')->setChoices([
            'Requested' => TransferStatus::Requested,
            'In transit' => TransferStatus::InTransit,
            'Received' => TransferStatus::Received,
            'Cancelled' => TransferStatus::Cancelled,
        ])->renderAsBadges([
            TransferStatus::Requested->value => 'warning',
            TransferStatus::InTransit->value => 'primary',
            TransferStatus::Received->value => 'success',
            TransferStatus::Cancelled->value => 'secondary',
        ]);
        yield DateTimeField::new('requestedAt');
        yield DateTimeField::new('shippedAt');
        yield DateTimeField::new('receivedAt');
    }
}
