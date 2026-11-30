<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\MembershipPlan;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** @extends AbstractCrudController<MembershipPlan> */
#[IsGranted('ROLE_ADMIN')]
final class MembershipPlanCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return MembershipPlan::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Membership Plan')
            ->setEntityLabelInPlural('Membership Plans')
            ->setDefaultSort(['id' => 'ASC']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield TextField::new('name');
        yield IntegerField::new('maxLoans');
        yield IntegerField::new('loanDays');
        yield IntegerField::new('maxRenewals');
        yield IntegerField::new('maxReservations');
        yield MoneyField::new('lateFeePerDayCents', 'Late Fee / Day')
            ->setCurrency('MAD')
            ->setStoredAsCents(true);
        yield MoneyField::new('yearlyPriceCents', 'Yearly Price')
            ->setCurrency('MAD')
            ->setStoredAsCents(true);
    }
}
