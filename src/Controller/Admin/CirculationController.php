<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Fine;
use App\Entity\Loan;
use App\Entity\Transfer;
use App\Exception\BusinessRuleException;
use App\Repository\CopyRepository;
use App\Repository\FineRepository;
use App\Repository\LoanRepository;
use App\Repository\SiteRepository;
use App\Repository\TransferRepository;
use App\Repository\UserRepository;
use App\Service\FineService;
use App\Service\LoanService;
use App\Service\ReservationService;
use App\Service\TransferService;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_LIBRARIAN')]
final class CirculationController extends AbstractController
{
    public function __construct(
        private readonly LoanService $loanService,
        private readonly ReservationService $reservationService,
        private readonly TransferService $transferService,
        private readonly FineService $fineService,
        private readonly UserRepository $users,
        private readonly CopyRepository $copies,
        private readonly SiteRepository $sites,
        private readonly LoanRepository $loans,
        private readonly FineRepository $fines,
        private readonly TransferRepository $transfers,
    ) {
    }

    #[AdminRoute(path: '/circulation', name: 'circulation', options: ['methods' => ['GET']])]
    public function index(): Response
    {
        $now = new \DateTimeImmutable();

        return $this->render('admin/circulation/index.html.twig', [
            'sites' => $this->sites->findAll(),
            'openLoans' => $this->loans->findRecentOpen(50),
            'unpaidFines' => $this->fines->findRecentUnpaid(50),
            'openTransfers' => $this->transfers->findOpen(),
            'now' => $now,
        ]);
    }

    #[AdminRoute(path: '/circulation/checkout', name: 'circulation_checkout', options: ['methods' => ['POST']])]
    public function checkout(Request $request): Response
    {
        $this->assertCsrf($request, 'circulation_checkout');

        $member = $this->users->findOneByCardOrEmail($request->request->getString('member_identifier'));
        $copy = $this->copies->findOneBy(['barcode' => trim($request->request->getString('copy_barcode'))]);
        $site = $this->sites->find($request->request->getInt('site_id'));

        if (null === $member || null === $copy || null === $site) {
            $this->addFlash('danger', 'Member, copy barcode, or site not found.');

            return $this->redirectToRoute('admin_circulation');
        }

        try {
            $loan = $this->loanService->borrow($member, $copy, $site);
            $this->addFlash('success', sprintf(
                'Loan #%d recorded for %s (%s). Due %s.',
                $loan->getId(),
                $member->getFullName(),
                $copy->getBarcode(),
                $loan->getDueAt()->format('Y-m-d'),
            ));
        } catch (BusinessRuleException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirectToRoute('admin_circulation');
    }

    #[AdminRoute(path: '/circulation/return', name: 'circulation_return', options: ['methods' => ['POST']])]
    public function returnCopy(Request $request): Response
    {
        $this->assertCsrf($request, 'circulation_return');

        $copy = $this->copies->findOneBy(['barcode' => trim($request->request->getString('copy_barcode'))]);
        $site = $this->sites->find($request->request->getInt('site_id'));

        if (null === $copy || null === $site) {
            $this->addFlash('danger', 'Copy barcode or return site not found.');

            return $this->redirectToRoute('admin_circulation');
        }

        $loan = $this->loans->findOpenByCopy($copy);
        if (null === $loan) {
            $this->addFlash('danger', sprintf('Copy %s has no open loan.', $copy->getBarcode()));

            return $this->redirectToRoute('admin_circulation');
        }

        $damaged = $request->request->getBoolean('damaged');
        $damageFineCents = max(0, (int) round((float) $request->request->getString('damage_fine_mad', '0') * 100));
        $damageNote = trim($request->request->getString('damage_note'));

        try {
            $result = $this->loanService->returnCopy(
                $loan,
                $site,
                $damaged,
                $damageFineCents,
                '' !== $damageNote ? $damageNote : null,
            );
            $parts = [sprintf('Copy %s returned at %s.', $copy->getBarcode(), $site->getName())];
            if (null !== $result['lateFine']) {
                $parts[] = sprintf('Late fine: %.2f MAD.', $result['lateFine']->getAmountCents() / 100);
            }
            if (null !== $result['damageFine']) {
                $parts[] = sprintf('Damage fine: %.2f MAD.', $result['damageFine']->getAmountCents() / 100);
            }
            if (null !== $result['reservation'] && null === $result['transfer']) {
                $parts[] = sprintf('Set aside on hold for %s.', $result['reservation']->getMember()->getFullName());
            } elseif (null !== $result['transfer']) {
                $parts[] = sprintf('Transfer #%d created to %s.', $result['transfer']->getId(), $result['transfer']->getToSite()->getName());
            }
            $this->addFlash('success', implode(' ', $parts));
        } catch (BusinessRuleException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirectToRoute('admin_circulation');
    }

    #[AdminRoute(path: '/circulation/loans/{id}/renew', name: 'circulation_renew', options: ['methods' => ['POST']])]
    public function renew(Loan $loan, Request $request): Response
    {
        $this->assertCsrf($request, 'circulation_loan_'.$loan->getId());

        try {
            $this->loanService->renew($loan);
            $this->addFlash('success', sprintf('Loan #%d renewed until %s.', $loan->getId(), $loan->getDueAt()->format('Y-m-d')));
        } catch (BusinessRuleException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirectToRoute('admin_circulation');
    }

    #[AdminRoute(path: '/circulation/loans/{id}/lost', name: 'circulation_lost', options: ['methods' => ['POST']])]
    public function declareLost(Loan $loan, Request $request): Response
    {
        $this->assertCsrf($request, 'circulation_loan_'.$loan->getId());

        try {
            $fine = $this->loanService->declareLost($loan);
            $this->addFlash('warning', sprintf('Loan #%d marked lost; fine of %.2f MAD issued.', $loan->getId(), $fine->getAmountCents() / 100));
        } catch (BusinessRuleException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirectToRoute('admin_circulation');
    }

    #[AdminRoute(path: '/circulation/fines/{id}/pay', name: 'circulation_pay_fine', options: ['methods' => ['POST']])]
    public function payFine(Fine $fine, Request $request): Response
    {
        $this->assertCsrf($request, 'circulation_fine_'.$fine->getId());

        try {
            $this->fineService->pay($fine);
            $this->addFlash('success', sprintf('Fine #%d (%.2f MAD) marked paid.', $fine->getId(), $fine->getAmountCents() / 100));
        } catch (BusinessRuleException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirectToRoute('admin_circulation');
    }

    #[AdminRoute(path: '/circulation/transfers/create', name: 'circulation_transfer_create', options: ['methods' => ['POST']])]
    public function createTransfer(Request $request): Response
    {
        $this->assertCsrf($request, 'circulation_transfer_create');

        $copy = $this->copies->findOneBy(['barcode' => trim($request->request->getString('copy_barcode'))]);
        $toSite = $this->sites->find($request->request->getInt('to_site_id'));

        if (null === $copy || null === $toSite) {
            $this->addFlash('danger', 'Copy barcode or destination site not found.');

            return $this->redirectToRoute('admin_circulation');
        }

        try {
            $transfer = $this->transferService->create($copy, $toSite);
            $this->addFlash('success', sprintf('Transfer #%d created for %s to %s.', $transfer->getId(), $copy->getBarcode(), $toSite->getName()));
        } catch (BusinessRuleException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirectToRoute('admin_circulation');
    }

    #[AdminRoute(path: '/circulation/transfers/{id}/ship', name: 'circulation_transfer_ship', options: ['methods' => ['POST']])]
    public function shipTransfer(Transfer $transfer, Request $request): Response
    {
        $this->assertCsrf($request, 'circulation_transfer_'.$transfer->getId());

        try {
            $this->transferService->ship($transfer);
            $this->addFlash('success', sprintf('Transfer #%d marked in transit.', $transfer->getId()));
        } catch (BusinessRuleException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirectToRoute('admin_circulation');
    }

    #[AdminRoute(path: '/circulation/transfers/{id}/receive', name: 'circulation_transfer_receive', options: ['methods' => ['POST']])]
    public function receiveTransfer(Transfer $transfer, Request $request): Response
    {
        $this->assertCsrf($request, 'circulation_transfer_'.$transfer->getId());

        try {
            $this->transferService->receive($transfer);
            $this->addFlash('success', sprintf('Transfer #%d received at %s.', $transfer->getId(), $transfer->getToSite()->getName()));
        } catch (BusinessRuleException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirectToRoute('admin_circulation');
    }

    #[AdminRoute(path: '/circulation/expire-holds', name: 'circulation_expire_holds', options: ['methods' => ['POST']])]
    public function expireHolds(Request $request): Response
    {
        $this->assertCsrf($request, 'circulation_expire_holds');
        $count = $this->reservationService->expireOverdueHolds();
        $this->addFlash('info', sprintf('%d expired hold(s) processed.', $count));

        return $this->redirectToRoute('admin_circulation');
    }

    private function assertCsrf(Request $request, string $tokenId): void
    {
        if (!$this->isCsrfTokenValid($tokenId, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
    }
}
