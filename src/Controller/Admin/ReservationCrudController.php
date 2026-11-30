<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Reservation;
use App\Enum\ReservationStatus;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;

/** @extends AbstractCrudController<Reservation> */
final class ReservationCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Reservation::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Reservation')
            ->setEntityLabelInPlural('Reservations')
            ->setSearchFields(['edition.title', 'member.email', 'member.cardNumber'])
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
            ->add('status')
            ->add('pickupSite');
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id');
        yield AssociationField::new('edition');
        yield AssociationField::new('member');
        yield AssociationField::new('pickupSite');
        yield ChoiceField::new('status')->setChoices([
            'Waiting' => ReservationStatus::Waiting,
            'Ready' => ReservationStatus::Ready,
            'Fulfilled' => ReservationStatus::Fulfilled,
            'Cancelled' => ReservationStatus::Cancelled,
            'Expired' => ReservationStatus::Expired,
        ])->renderAsBadges([
            ReservationStatus::Waiting->value => 'warning',
            ReservationStatus::Ready->value => 'success',
            ReservationStatus::Fulfilled->value => 'info',
            ReservationStatus::Cancelled->value => 'secondary',
            ReservationStatus::Expired->value => 'danger',
        ]);
        yield AssociationField::new('heldCopy');
        yield DateTimeField::new('createdAt');
        yield DateTimeField::new('readyAt');
        yield DateTimeField::new('holdExpiresAt');
    }
}
