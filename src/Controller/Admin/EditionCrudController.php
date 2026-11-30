<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Edition;
use App\Enum\MediaType;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Field\UrlField;

/** @extends AbstractCrudController<Edition> */
final class EditionCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Edition::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Edition')
            ->setEntityLabelInPlural('Editions')
            ->setSearchFields(['title', 'isbn', 'publisher', 'work.title'])
            ->setDefaultSort(['title' => 'ASC']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add('mediaType')
            ->add('language');
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield AssociationField::new('work')->autocomplete();
        yield TextField::new('title');
        yield TextField::new('isbn');
        yield ChoiceField::new('mediaType')->setChoices([
            'Book' => MediaType::Book,
            'Comic' => MediaType::Comic,
            'DVD' => MediaType::Dvd,
        ]);
        yield TextField::new('publisher');
        yield IntegerField::new('publicationYear');
        yield TextField::new('language');
        yield MoneyField::new('replacementPriceCents', 'Replacement Price')
            ->setCurrency('MAD')
            ->setStoredAsCents(true)
            ->hideOnIndex();
        yield UrlField::new('coverUrl')->hideOnIndex();
        yield AssociationField::new('copies')->onlyOnIndex();
    }
}
