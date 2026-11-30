<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Loan;
use App\Entity\Reservation;
use App\Entity\User;
use App\Exception\BusinessRuleException;
use App\Repository\EditionRepository;
use App\Repository\FineRepository;
use App\Repository\LoanRepository;
use App\Repository\ReservationRepository;
use App\Repository\SiteRepository;
use App\Service\LoanService;
use App\Service\ReservationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_MEMBER')]
final class AccountController extends AbstractController
{
    public function __construct(
        private readonly LoanRepository $loans,
        private readonly ReservationRepository $reservations,
        private readonly FineRepository $fines,
        private readonly EditionRepository $editions,
        private readonly SiteRepository $sites,
        private readonly LoanService $loanService,
        private readonly ReservationService $reservationService,
    ) {
    }

    #[Route('/account', name: 'app_account', methods: ['GET'])]
    public function index(): Response
    {
        $user = $this->requireMember();
        $now = new \DateTimeImmutable();

        $activeReservations = $this->reservations->findActiveByMember($user);
        $queuePositions = [];
        foreach ($activeReservations as $res) {
            $queuePositions[$res->getId()] = $this->reservations->getQueuePosition($res);
        }

        $openLoans = $this->loans->findOpenByMember($user);
        $hasQueue = [];
        foreach ($openLoans as $loan) {
            $ed = $loan->getCopy()->getEdition();
            $hasQueue[$loan->getId()] = $this->reservations->hasWaitingQueue($ed);
        }

        return $this->render('account/index.html.twig', [
            'member' => $user,
            'openLoans' => $openLoans,
            'hasQueue' => $hasQueue,
            'pastLoans' => $this->loans->findPastByMember($user, 30),
            'activeReservations' => $activeReservations,
            'queuePositions' => $queuePositions,
            'fines' => $this->fines->findByMember($user),
            'unpaidCents' => $this->fines->sumUnpaidCentsByMember($user),
            'now' => $now,
        ]);
    }

    #[Route('/account/reservations', name: 'app_account_reserve', methods: ['POST'])]
    public function reserve(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('reserve_edition', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $user = $this->requireMember();
        $edition = $this->editions->find($request->request->getInt('edition_id'));
        $site = $this->sites->find($request->request->getInt('site_id'));

        if (null === $edition || null === $site) {
            throw $this->createNotFoundException('Edition or site not found.');
        }

        try {
            $reservation = $this->reservationService->reserve($user, $edition, $site);
            $this->addFlash('success', sprintf(
                'Reservation #%d registered for "%s" (pick-up at %s).',
                $reservation->getId(),
                $edition->getTitle(),
                $site->getName(),
            ));

            return $this->redirectToRoute('app_account');
        } catch (BusinessRuleException $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('app_catalog_show', ['id' => $edition->getId()]);
        }
    }

    #[Route('/account/loans/{id}/renew', name: 'app_account_renew', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function renewLoan(Loan $loan, Request $request): Response
    {
        $user = $this->requireMember();
        if ($loan->getMember()->getId() !== $user->getId()) {
            throw $this->createAccessDeniedException('You do not own this loan.');
        }

        if (!$this->isCsrfTokenValid('account_renew_'.$loan->getId(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        try {
            $this->loanService->renew($loan);
            $this->addFlash('success', sprintf('Loan renewed until %s.', $loan->getDueAt()->format('Y-m-d')));
        } catch (BusinessRuleException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('app_account');
    }

    #[Route('/account/reservations/{id}/cancel', name: 'app_account_cancel_reservation', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function cancelReservation(Reservation $reservation, Request $request): Response
    {
        $user = $this->requireMember();
        if ($reservation->getMember()->getId() !== $user->getId()) {
            throw $this->createAccessDeniedException('You do not own this reservation.');
        }

        if (!$this->isCsrfTokenValid('account_cancel_res_'.$reservation->getId(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        try {
            $this->reservationService->cancel($reservation);
            $this->addFlash('success', 'Reservation cancelled.');
        } catch (BusinessRuleException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('app_account');
    }

    private function requireMember(): User
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }
}
