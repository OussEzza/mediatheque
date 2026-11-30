<?php

declare(strict_types=1);

namespace App\Dto;

final readonly class IsbnImportReport
{
    /**
     * @param list<string> $filledFields
     * @param list<string> $differences
     */
    public function __construct(
        public string $rawInput,
        public ?string $isbn,
        public string $status,
        public ?int $editionId,
        public ?string $title,
        public array $filledFields = [],
        public array $differences = [],
        public ?string $createdCopyBarcode = null,
        public string $message = '',
    ) {
    }
}
