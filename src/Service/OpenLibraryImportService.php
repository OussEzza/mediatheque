<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\IsbnImportReport;
use App\Dto\OpenLibraryBookData;
use App\Entity\Contribution;
use App\Entity\Contributor;
use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Site;
use App\Entity\Work;
use App\Enum\ContributorRole;
use App\Enum\MediaType;
use App\Exception\OpenLibraryException;
use App\Repository\ContributorRepository;
use App\Repository\CopyRepository;
use App\Repository\EditionRepository;
use App\Repository\WorkRepository;
use Doctrine\ORM\EntityManagerInterface;

final class OpenLibraryImportService
{
    public const MAX_BATCH_SIZE = 50;
    private const DEFAULT_REPLACEMENT_CENTS = 10000;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly OpenLibraryClient $client,
        private readonly EditionRepository $editions,
        private readonly WorkRepository $works,
        private readonly ContributorRepository $contributors,
        private readonly CopyRepository $copies,
    ) {
    }

    /**
     * Strips dashes/spaces, validates checksum, and converts ISBN-10 to canonical ISBN-13.
     */
    public function normalizeIsbn(string $raw): ?string
    {
        $clean = strtoupper(preg_replace('/[\s-]+/', '', trim($raw)) ?? '');

        if (13 === strlen($clean) && ctype_digit($clean)) {
            return (str_starts_with($clean, '978') || str_starts_with($clean, '979')) && $this->isValidIsbn13($clean)
                ? $clean
                : null;
        }

        if (10 === strlen($clean) && 1 === preg_match('/^\d{9}[\dX]$/', $clean) && $this->isValidIsbn10($clean)) {
            return $this->isbn10To13($clean);
        }

        return null;
    }

    public function importSingle(string $rawIsbn, ?Site $createCopyAtSite = null): IsbnImportReport
    {
        return $this->importBatch([$rawIsbn], $createCopyAtSite)[0];
    }

    /**
     * @param list<string> $rawIsbns
     *
     * @return list<IsbnImportReport>
     */
    public function importBatch(array $rawIsbns, ?Site $createCopyAtSite = null): array
    {
        $entries = array_slice(array_values(array_filter(array_map('trim', $rawIsbns), static fn (string $v): bool => '' !== $v)), 0, self::MAX_BATCH_SIZE);
        $reports = [];
        $validToFetch = [];

        foreach ($entries as $idx => $raw) {
            $isbn = $this->normalizeIsbn($raw);
            if (null === $isbn) {
                $reports[$idx] = new IsbnImportReport($raw, null, 'invalid', null, null, message: 'Invalid ISBN-10 or ISBN-13.');
                continue;
            }
            if (isset($validToFetch[$isbn])) {
                $reports[$idx] = new IsbnImportReport($raw, $isbn, 'unchanged', null, null, message: 'Duplicate ISBN in batch (skipped).');
                continue;
            }
            $validToFetch[$isbn] = ['idx' => $idx, 'raw' => $raw, 'isbn' => $isbn];
        }

        if ([] === $validToFetch) {
            ksort($reports);

            return array_values($reports);
        }

        $uniqueIsbns = array_values(array_map(static fn (array $m): string => $m['isbn'], $validToFetch));

        foreach (array_chunk($uniqueIsbns, 20) as $chunk) {
            try {
                $fetched = $this->client->fetchByIsbns($chunk);
            } catch (OpenLibraryException $e) {
                foreach ($chunk as $isbn) {
                    $meta = $validToFetch[$isbn];
                    $reports[$meta['idx']] = new IsbnImportReport($meta['raw'], $meta['isbn'], 'error', null, null, message: $e->getMessage());
                }
                continue;
            }

            foreach ($chunk as $isbn) {
                $meta = $validToFetch[$isbn];
                $book = $fetched[$isbn] ?? null;
                if (null === $book) {
                    $reports[$meta['idx']] = new IsbnImportReport($meta['raw'], $meta['isbn'], 'not_found', null, null, message: 'Not found on Open Library.');
                    continue;
                }

                $reports[$meta['idx']] = $this->upsertEdition($meta['raw'], $book, $createCopyAtSite);
            }
        }

        ksort($reports);

        return array_values($reports);
    }

    private function upsertEdition(string $rawInput, OpenLibraryBookData $book, ?Site $createCopyAtSite): IsbnImportReport
    {
        $existing = $this->editions->findOneBy(['isbn' => $book->isbn]);
        if (null !== $existing) {
            return $this->mergeIntoExisting($rawInput, $existing, $book);
        }

        $work = $this->works->findOneBy(['title' => $book->title]);
        if (null === $work) {
            $work = (new Work())->setTitle($book->title)->setDescription($book->description);
            $this->em->persist($work);
        } elseif (null === $work->getDescription() && null !== $book->description) {
            $work->setDescription($book->description);
        }

        $edition = (new Edition())
            ->setWork($work)
            ->setTitle($book->title)
            ->setIsbn($book->isbn)
            ->setPublisher($book->publisher)
            ->setPublicationYear($book->publicationYear)
            ->setCoverUrl($book->coverUrl)
            ->setMediaType(MediaType::Book)
            ->setReplacementPriceCents(self::DEFAULT_REPLACEMENT_CENTS);

        $this->attachAuthors($edition, $book->authors);
        $this->em->persist($edition);

        $barcode = null;
        if (null !== $createCopyAtSite) {
            $barcode = $this->generateUniqueBarcode();
            $copy = (new Copy())
                ->setEdition($edition)
                ->setHomeSite($createCopyAtSite)
                ->setCurrentSite($createCopyAtSite)
                ->setBarcode($barcode);
            $this->em->persist($copy);
        }

        $this->em->flush();

        return new IsbnImportReport(
            rawInput: $rawInput,
            isbn: $book->isbn,
            status: 'created',
            editionId: $edition->getId(),
            title: $edition->getTitle(),
            filledFields: array_values(array_filter([
                'title',
                null !== $book->publisher ? 'publisher' : null,
                null !== $book->publicationYear ? 'publicationYear' : null,
                null !== $book->coverUrl ? 'coverUrl' : null,
                [] !== $book->authors ? 'authors' : null,
            ])),
            createdCopyBarcode: $barcode,
            message: null !== $barcode ? sprintf('Edition created with copy %s.', $barcode) : 'Edition created.',
        );
    }

    /**
     * Q5 rule: local catalogue always wins. Non-empty local values are never overwritten;
     * empty fields are filled and discrepancies are reported for librarian review.
     */
    private function mergeIntoExisting(string $rawInput, Edition $edition, OpenLibraryBookData $book): IsbnImportReport
    {
        $filled = [];
        $differences = [];

        if (mb_strtolower($edition->getTitle()) !== mb_strtolower($book->title)) {
            $differences[] = sprintf('title: local "%s" vs Open Library "%s"', $edition->getTitle(), $book->title);
        }

        if (null === $edition->getPublisher() && null !== $book->publisher) {
            $edition->setPublisher($book->publisher);
            $filled[] = 'publisher';
        } elseif (null !== $edition->getPublisher() && null !== $book->publisher && mb_strtolower($edition->getPublisher()) !== mb_strtolower($book->publisher)) {
            $differences[] = sprintf('publisher: local "%s" vs Open Library "%s"', $edition->getPublisher(), $book->publisher);
        }

        if (null === $edition->getPublicationYear() && null !== $book->publicationYear) {
            $edition->setPublicationYear($book->publicationYear);
            $filled[] = 'publicationYear';
        } elseif (null !== $edition->getPublicationYear() && null !== $book->publicationYear && $edition->getPublicationYear() !== $book->publicationYear) {
            $differences[] = sprintf('year: local %d vs Open Library %d', $edition->getPublicationYear(), $book->publicationYear);
        }

        if (null === $edition->getCoverUrl() && null !== $book->coverUrl) {
            $edition->setCoverUrl($book->coverUrl);
            $filled[] = 'coverUrl';
        }

        if (0 === $edition->getContributions()->count() && [] !== $book->authors) {
            $this->attachAuthors($edition, $book->authors);
            $filled[] = 'authors';
        } elseif ([] !== $book->authors) {
            $localNames = array_map(static fn (Contribution $c): string => mb_strtolower($c->getContributor()?->getName() ?? ''), $edition->getContributions()->toArray());
            $remoteNames = array_map('mb_strtolower', $book->authors);
            sort($localNames);
            sort($remoteNames);
            if ($localNames !== $remoteNames) {
                $differences[] = sprintf('authors: local [%s] vs Open Library [%s]', implode(', ', $localNames), implode(', ', $remoteNames));
            }
        }

        if ([] !== $filled) {
            $this->em->flush();
        }

        $status = [] !== $filled ? 'updated' : 'unchanged';
        $message = [] !== $filled
            ? sprintf('Filled missing field(s): %s.', implode(', ', $filled))
            : 'Already up to date (local values preserved).';

        return new IsbnImportReport(
            rawInput: $rawInput,
            isbn: $book->isbn,
            status: $status,
            editionId: $edition->getId(),
            title: $edition->getTitle(),
            filledFields: $filled,
            differences: $differences,
            message: $message,
        );
    }

    /** @param list<string> $names */
    private function attachAuthors(Edition $edition, array $names): void
    {
        foreach ($names as $pos => $name) {
            $contributor = $this->contributors->findOneBy(['name' => $name]);
            if (null === $contributor) {
                $contributor = (new Contributor())->setName(mb_substr($name, 0, 160));
                $this->em->persist($contributor);
            }
            $edition->addContribution(
                (new Contribution())
                    ->setContributor($contributor)
                    ->setRole(ContributorRole::Author)
                    ->setPosition($pos)
            );
        }
    }

    private function generateUniqueBarcode(): string
    {
        do {
            $candidate = 'OL'.strtoupper(bin2hex(random_bytes(4)));
        } while (null !== $this->copies->findOneBy(['barcode' => $candidate]));

        return $candidate;
    }

    private function isValidIsbn13(string $isbn): bool
    {
        $sum = 0;
        for ($i = 0; $i < 12; ++$i) {
            $sum += (int) $isbn[$i] * (0 === $i % 2 ? 1 : 3);
        }
        $check = (10 - ($sum % 10)) % 10;

        return $check === (int) $isbn[12];
    }

    private function isValidIsbn10(string $isbn): bool
    {
        $sum = 0;
        for ($i = 0; $i < 9; ++$i) {
            $sum += (10 - $i) * (int) $isbn[$i];
        }
        $last = 'X' === $isbn[9] ? 10 : (int) $isbn[9];

        return 0 === ($sum + $last) % 11;
    }

    private function isbn10To13(string $isbn10): string
    {
        $prefix = '978'.substr($isbn10, 0, 9);
        $sum = 0;
        for ($i = 0; $i < 12; ++$i) {
            $sum += (int) $prefix[$i] * (0 === $i % 2 ? 1 : 3);
        }

        return $prefix.((10 - ($sum % 10)) % 10);
    }
}
