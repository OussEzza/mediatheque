<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Edition;
use App\Entity\User;
use App\Enum\MediaType;
use App\Repository\EditionRepository;
use App\Repository\ReservationRepository;
use App\Repository\SiteRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class CatalogController extends AbstractController
{
    #[Route('/catalogue', name: 'app_catalog', methods: ['GET'])]
    public function index(
        Request $request,
        EditionRepository $editions,
        SiteRepository $sites,
    ): Response {
        $query = $request->query->getString('q');
        $typeRaw = $request->query->getString('type');
        $type = '' !== $typeRaw ? MediaType::tryFrom($typeRaw) : null;
        $siteId = $request->query->getInt('site');
        $site = $siteId > 0 ? $sites->find($siteId) : null;
        $onlyAvailable = $request->query->getBoolean('available');
        $page = max(1, $request->query->getInt('page', 1));

        $result = $editions->searchCatalog($query, $type, $site, $onlyAvailable, $page, 12);

        return $this->render('catalog/index.html.twig', [
            'editions' => $result['items'],
            'total' => $result['total'],
            'pages' => $result['pages'],
            'page' => $page,
            'authorsMap' => $editions->getAuthorsMap($result['items']),
            'availabilityMap' => $editions->getAvailabilityBySite($result['items']),
            'sites' => $sites->findAll(),
            'mediaTypes' => MediaType::cases(),
            'filters' => [
                'q' => $query,
                'type' => $type?->value ?? '',
                'site' => $site?->getId() ?? 0,
                'available' => $onlyAvailable,
            ],
        ]);
    }

    #[Route('/catalogue/{id}', name: 'app_catalog_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(
        Edition $edition,
        EditionRepository $editions,
        ReservationRepository $reservations,
        SiteRepository $sites,
    ): Response {
        $user = $this->getUser();
        $alreadyReserved = $user instanceof User && $reservations->hasActiveForMemberAndEdition($user, $edition);
        $otherEditions = array_values(array_filter(
            $edition->getWork()->getEditions()->toArray(),
            static fn (Edition $e): bool => $e->getId() !== $edition->getId()
        ));

        return $this->render('catalog/show.html.twig', [
            'edition' => $edition,
            'otherEditions' => $otherEditions,
            'availability' => $editions->getAvailabilityBySite([$edition])[$edition->getId()] ?? [],
            'waitingCount' => $reservations->countWaitingForEdition($edition),
            'sites' => $sites->findAll(),
            'alreadyReserved' => $alreadyReserved,
        ]);
    }
}
