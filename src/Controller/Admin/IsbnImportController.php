<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Dto\IsbnImportReport;
use App\Repository\SiteRepository;
use App\Service\OpenLibraryImportService;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_LIBRARIAN')]
final class IsbnImportController extends AbstractController
{
    #[AdminRoute(path: '/import-isbn', name: 'import_isbn', options: ['methods' => ['GET', 'POST']])]
    public function index(
        Request $request,
        OpenLibraryImportService $importer,
        SiteRepository $sites,
    ): Response {
        /** @var list<IsbnImportReport> $reports */
        $reports = [];
        $singleIsbn = '';
        $batchIsbns = '';
        $selectedSiteId = 0;

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('admin_import_isbn', $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException('Invalid CSRF token.');
            }

            $selectedSiteId = $request->request->getInt('site_id');
            $site = $selectedSiteId > 0 ? $sites->find($selectedSiteId) : null;
            $mode = $request->request->getString('mode', 'single');

            if ('batch' === $mode) {
                $batchIsbns = $request->request->getString('batch_isbns');
                $lines = preg_split('/[\r\n,;]+/', $batchIsbns) ?: [];
                $reports = $importer->importBatch($lines, $site);
            } else {
                $singleIsbn = trim($request->request->getString('single_isbn'));
                if ('' !== $singleIsbn) {
                    $reports = [$importer->importSingle($singleIsbn, $site)];
                }
            }

            if ([] === $reports) {
                $this->addFlash('warning', 'Please provide at least one ISBN.');
            }
        }

        return $this->render('admin/import_isbn/index.html.twig', [
            'sites' => $sites->findAll(),
            'reports' => $reports,
            'singleIsbn' => $singleIsbn,
            'batchIsbns' => $batchIsbns,
            'selectedSiteId' => $selectedSiteId,
            'maxBatch' => OpenLibraryImportService::MAX_BATCH_SIZE,
        ]);
    }
}
