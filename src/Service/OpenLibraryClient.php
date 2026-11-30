<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\OpenLibraryBookData;
use App\Exception\OpenLibraryException;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class OpenLibraryClient
{
    private const ENDPOINT = 'https://openlibrary.org/api/books';

    public function __construct(private readonly HttpClientInterface $http)
    {
    }

    /**
     * Fetches metadata for up to 20 ISBNs per HTTP request.
     *
     * @param list<string> $isbns
     *
     * @return array<string, ?OpenLibraryBookData>
     */
    public function fetchByIsbns(array $isbns): array
    {
        $isbns = array_values(array_unique(array_map('strval', $isbns)));
        if ([] === $isbns) {
            return [];
        }

        $results = [];
        foreach ($isbns as $isbn) {
            $results[$isbn] = null;
        }

        foreach (array_chunk($isbns, 20) as $chunk) {
            $bibkeys = implode(',', array_map(static fn (string $isbn): string => 'ISBN:'.$isbn, $chunk));

            try {
                $response = $this->http->request('GET', self::ENDPOINT, [
                    'query' => [
                        'bibkeys' => $bibkeys,
                        'format' => 'json',
                        'jscmd' => 'data',
                    ],
                    'headers' => [
                        'User-Agent' => 'MediathequePFE/1.0',
                        'Accept' => 'application/json',
                    ],
                    'timeout' => 10,
                ]);

                $status = $response->getStatusCode();
                if ($status >= 400) {
                    throw new OpenLibraryException(sprintf('Open Library returned HTTP %d.', $status));
                }

                $payload = $response->toArray(false);
            } catch (ExceptionInterface|\JsonException $e) {
                throw new OpenLibraryException('Open Library request failed: '.$e->getMessage(), 0, $e);
            }

            foreach ($chunk as $isbn) {
                $isbn = (string) $isbn;
                $entry = $payload['ISBN:'.$isbn] ?? null;
                if (!\is_array($entry) || empty($entry['title'])) {
                    continue;
                }

                $results[$isbn] = $this->hydrate($isbn, $entry);
            }
        }

        return $results;
    }

    /** @param array<string, mixed> $entry */
    private function hydrate(string $isbn, array $entry): OpenLibraryBookData
    {
        $authors = [];
        foreach ((array) ($entry['authors'] ?? []) as $author) {
            if (\is_array($author) && !empty($author['name'])) {
                $authors[] = trim((string) $author['name']);
            }
        }

        $publisher = null;
        if (!empty($entry['publishers'][0]['name'])) {
            $publisher = mb_substr(trim((string) $entry['publishers'][0]['name']), 0, 160);
        }

        $year = null;
        if (!empty($entry['publish_date']) && preg_match('/(\d{4})/', (string) $entry['publish_date'], $m)) {
            $parsed = (int) $m[1];
            if ($parsed >= 1400 && $parsed <= 2100) {
                $year = $parsed;
            }
        }

        $cover = null;
        if (\is_array($entry['cover'] ?? null)) {
            $cover = $entry['cover']['large'] ?? $entry['cover']['medium'] ?? $entry['cover']['small'] ?? null;
            if (\is_string($cover) && str_contains($cover, '/-1-')) {
                $cover = null;
            }
        }

        $description = null;
        if (!empty($entry['notes']) && \is_string($entry['notes'])) {
            $description = $entry['notes'];
        } elseif (!empty($entry['subtitle']) && \is_string($entry['subtitle'])) {
            $description = $entry['subtitle'];
        }

        return new OpenLibraryBookData(
            isbn: $isbn,
            title: mb_substr(trim((string) $entry['title']), 0, 255),
            authors: array_values(array_unique(array_filter($authors))),
            publisher: $publisher,
            publicationYear: $year,
            coverUrl: \is_string($cover) ? mb_substr($cover, 0, 500) : null,
            description: $description,
        );
    }
}
