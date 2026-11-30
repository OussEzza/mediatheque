<?php

declare(strict_types=1);

namespace App\Dto;

final readonly class OpenLibraryBookData
{
    /** @param list<string> $authors */
    public function __construct(
        public string $isbn,
        public string $title,
        public array $authors,
        public ?string $publisher,
        public ?int $publicationYear,
        public ?string $coverUrl,
        public ?string $description,
    ) {
    }
}
