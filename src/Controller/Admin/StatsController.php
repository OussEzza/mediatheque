<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Service\StatsService;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_LIBRARIAN')]
final class StatsController extends AbstractController
{
    #[AdminRoute(path: '/stats', name: 'stats', options: ['methods' => ['GET']])]
    public function index(StatsService $stats): Response
    {
        return $this->render('admin/stats/index.html.twig', [
            'stats' => $stats->getSummary(),
        ]);
    }
}
