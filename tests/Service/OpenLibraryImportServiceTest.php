<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Contribution;
use App\Entity\Contributor;
use App\Entity\Edition;
use App\Entity\Site;
use App\Entity\Work;
use App\Enum\ContributorRole;
use App\Repository\ContributorRepository;
use App\Repository\CopyRepository;
use App\Repository\EditionRepository;
use App\Repository\WorkRepository;
use App\Service\OpenLibraryClient;
use App\Service\OpenLibraryImportService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class OpenLibraryImportServiceTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
    }

    private function makeImporter(callable $handler): OpenLibraryImportService
    {
        $c = static::getContainer();

        return new OpenLibraryImportService(
            $this->em,
            new OpenLibraryClient(new MockHttpClient($handler)),
            $c->get(EditionRepository::class),
            $c->get(WorkRepository::class),
            $c->get(ContributorRepository::class),
            $c->get(CopyRepository::class),
        );
    }

    public function testSingleIsbn10NormalizesTo13CreatesEditionAuthorsAndCopy(): void
    {
        $site = (new Site())->setCode('S1')->setName('Main')->setAddress('Agadir');
        $this->em->persist($site);
        $this->em->flush();

        // ISBN-10: 0-14-032872-6 -> ISBN-13: 9780140328721
        $importer = $this->makeImporter(static function (string $method, string $url): MockResponse {
            self::assertSame('GET', $method);
            self::assertStringContainsString('9780140328721', $url);

            return new MockResponse(json_encode([
                'ISBN:9780140328721' => [
                    'title' => 'Fantastic Mr. Fox',
                    'authors' => [['name' => 'Roald Dahl']],
                    'publishers' => [['name' => 'Puffin']],
                    'publish_date' => 'October 1, 1988',
                    'cover' => ['large' => 'https://covers.openlibrary.org/b/id/1-L.jpg'],
                ],
            ], JSON_THROW_ON_ERROR));
        });

        $report = $importer->importSingle('0-14-032872-6', $site);

        self::assertSame('created', $report->status);
        self::assertSame('9780140328721', $report->isbn);
        self::assertSame('Fantastic Mr. Fox', $report->title);
        self::assertNotNull($report->editionId);
        self::assertNotNull($report->createdCopyBarcode);

        $edition = static::getContainer()->get(EditionRepository::class)->find($report->editionId);
        self::assertNotNull($edition);
        $this->em->refresh($edition);
        self::assertSame('Puffin', $edition->getPublisher());
        self::assertSame(1988, $edition->getPublicationYear());
        self::assertCount(1, $edition->getContributions());
        self::assertCount(1, $edition->getCopies());
    }

    public function testBatchImportHandlesMixedValidInvalidNotFoundAndDuplicates(): void
    {
        $importer = $this->makeImporter(static fn (): MockResponse => new MockResponse(json_encode([
            'ISBN:9780140328721' => [
                'title' => 'Fantastic Mr. Fox',
                'authors' => [['name' => 'Roald Dahl']],
                'publishers' => [['name' => 'Puffin']],
                'publish_date' => '1988',
            ],
        ], JSON_THROW_ON_ERROR)));

        $reports = $importer->importBatch([
            '9780140328721',
            'bad-isbn',
            '0-14-032872-6', // duplicate of 9780140328721 after ISBN-10->13 normalization
            '9782070612758', // valid checksum, absent in mock payload -> not_found
        ]);

        self::assertCount(4, $reports);
        self::assertSame('created', $reports[0]->status);
        self::assertSame('invalid', $reports[1]->status);
        self::assertSame('unchanged', $reports[2]->status);
        self::assertSame('not_found', $reports[3]->status);
    }

    public function testExistingEditionPreservesLocalValuesFillsMissingAndReportsDifferences(): void
    {
        $work = (new Work())->setTitle('Local Title');
        $author = (new Contributor())->setName('Local Author');
        $edition = (new Edition())
            ->setWork($work)
            ->setTitle('Local Title')
            ->setIsbn('9780140328721')
            ->setPublisher('Local Publisher'); // publicationYear and coverUrl intentionally empty
        $edition->addContribution((new Contribution())->setContributor($author)->setRole(ContributorRole::Author)->setPosition(0));

        foreach ([$work, $author, $edition] as $e) {
            $this->em->persist($e);
        }
        $this->em->flush();

        $importer = $this->makeImporter(static fn (): MockResponse => new MockResponse(json_encode([
            'ISBN:9780140328721' => [
                'title' => 'Remote Title',
                'authors' => [['name' => 'Roald Dahl']],
                'publishers' => [['name' => 'Puffin']],
                'publish_date' => '1988',
                'cover' => ['medium' => 'https://covers.openlibrary.org/b/id/2-M.jpg'],
            ],
        ], JSON_THROW_ON_ERROR)));

        $report = $importer->importSingle('9780140328721');

        self::assertSame('updated', $report->status);
        self::assertSame(['publicationYear', 'coverUrl'], $report->filledFields);
        self::assertCount(3, $report->differences); // title, publisher, authors differed
        self::assertSame('Local Title', $edition->getTitle());
        self::assertSame('Local Publisher', $edition->getPublisher());
        self::assertSame(1988, $edition->getPublicationYear());
        self::assertSame('https://covers.openlibrary.org/b/id/2-M.jpg', $edition->getCoverUrl());
    }

    public function testRemoteHttpErrorReturnsErrorReportWithoutCrashing(): void
    {
        $importer = $this->makeImporter(static fn (): MockResponse => new MockResponse('Server Error', ['http_code' => 500]));

        $report = $importer->importSingle('9780140328721');

        self::assertSame('error', $report->status);
        self::assertStringContainsString('500', $report->message);
    }
}
