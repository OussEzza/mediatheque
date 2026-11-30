<?php

declare(strict_types=1);

namespace App\Controller;

use App\Enum\MediaType;
use App\Repository\CopyRepository;
use App\Repository\EditionRepository;
use App\Repository\SiteRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function index(
        EditionRepository $editions,
        CopyRepository $copies,
        SiteRepository $sites,
    ): Response {
        $featured = $editions->findFeatured(6);

        return $this->render('home/index.html.twig', [
            'featured' => $featured,
            'authorsMap' => $editions->getAuthorsMap($featured),
            'availabilityMap' => $editions->getAvailabilityBySite($featured),
            'editionCount' => $editions->count([]),
            'copyCount' => $copies->count([]),
            'siteCount' => $sites->count([]),
            'mediaTypes' => MediaType::cases(),
        ]);
    }
}
