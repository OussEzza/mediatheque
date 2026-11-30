<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Enum\CopyStatus;
use App\Enum\ReservationStatus;
use App\Repository\CopyRepository;
use App\Repository\EditionRepository;
use App\Repository\FineRepository;
use App\Repository\LoanRepository;
use App\Repository\ReservationRepository;
use App\Repository\SiteRepository;
use App\Repository\UserRepository;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
#[IsGranted('ROLE_LIBRARIAN')]
final class DashboardController extends AbstractDashboardController
{
    public function __construct(
        private readonly SiteRepository $sites,
        private readonly EditionRepository $editions,
        private readonly CopyRepository $copies,
        private readonly UserRepository $users,
        private readonly LoanRepository $loans,
        private readonly ReservationRepository $reservations,
        private readonly FineRepository $fines,
    ) {
    }

    public function index(): Response
    {
        $now = new \DateTimeImmutable();

        $openLoans = (int) $this->loans->createQueryBuilder('l')
            ->select('COUNT(l.id)')
            ->where('l.returnedAt IS NULL')
            ->getQuery()->getSingleScalarResult();

        $overdueLoans = (int) $this->loans->createQueryBuilder('l')
            ->select('COUNT(l.id)')
            ->where('l.returnedAt IS NULL AND l.dueAt < :now')
            ->setParameter('now', $now)
            ->getQuery()->getSingleScalarResult();

        $activeReservations = (int) $this->reservations->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->where('r.status IN (:statuses)')
            ->setParameter('statuses', [ReservationStatus::Waiting, ReservationStatus::Ready])
            ->getQuery()->getSingleScalarResult();

        $unpaidFinesCents = (int) ($this->fines->createQueryBuilder('f')
            ->select('COALESCE(SUM(f.amountCents), 0)')
            ->where('f.paidAt IS NULL')
            ->getQuery()->getSingleScalarResult() ?? 0);

        $availableCopies = (int) $this->copies->createQueryBuilder('c')
            ->select('COUNT(c.id)')
            ->where('c.status = :status')
            ->setParameter('status', CopyStatus::Available)
            ->getQuery()->getSingleScalarResult();

        return $this->render('admin/dashboard.html.twig', [
            'siteCount' => $this->sites->count([]),
            'editionCount' => $this->editions->count([]),
            'copyCount' => $this->copies->count([]),
            'availableCopyCount' => $availableCopies,
            'memberCount' => $this->users->count(['active' => true]),
            'openLoans' => $openLoans,
            'overdueLoans' => $overdueLoans,
            'activeReservations' => $activeReservations,
            'unpaidFinesMad' => $unpaidFinesCents / 100,
        ]);
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()
            ->setTitle('Médiathèque — Back-office')
            ->renderContentMaximized();
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToDashboard('Dashboard', 'fa fa-home');
        yield MenuItem::linkToRoute('Statistics', 'fa fa-chart-bar', 'admin_stats');

        yield MenuItem::section('Catalogue');
        yield MenuItem::linkToRoute('Import ISBN (Open Library)', 'fa fa-cloud-download-alt', 'admin_import_isbn');
        yield MenuItem::linkTo(WorkCrudController::class, 'Works', 'fa fa-book-open');
        yield MenuItem::linkTo(EditionCrudController::class, 'Editions', 'fa fa-book');
        yield MenuItem::linkTo(CopyCrudController::class, 'Copies', 'fa fa-barcode');
        yield MenuItem::linkTo(ContributorCrudController::class, 'Contributors', 'fa fa-feather');

        yield MenuItem::section('Circulation');
        yield MenuItem::linkToRoute('Circulation Desk', 'fa fa-cash-register', 'admin_circulation');
        yield MenuItem::linkTo(LoanCrudController::class, 'Loans', 'fa fa-exchange-alt');
        yield MenuItem::linkTo(ReservationCrudController::class, 'Reservations', 'fa fa-clock');
        yield MenuItem::linkTo(TransferCrudController::class, 'Transfers', 'fa fa-truck');
        yield MenuItem::linkTo(FineCrudController::class, 'Fines', 'fa fa-coins');

        yield MenuItem::section('Members & Settings');
        yield MenuItem::linkTo(UserCrudController::class, 'Users & Members', 'fa fa-users');
        yield MenuItem::linkTo(MembershipPlanCrudController::class, 'Membership Plans', 'fa fa-id-card')
            ->setPermission('ROLE_ADMIN');
        yield MenuItem::linkTo(SiteCrudController::class, 'Sites', 'fa fa-building')
            ->setPermission('ROLE_ADMIN');

        yield MenuItem::section('Public');
        yield MenuItem::linkToRoute('Public Site', 'fa fa-globe', 'app_home');
    }
}
