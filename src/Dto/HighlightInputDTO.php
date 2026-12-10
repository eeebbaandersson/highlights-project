<?php

namespace App\Dto;

readonly class HighlightInputDTO
{
    public function __construct(
        public ?string $title = null,
        public ?string $description = null,
        public ?string $date = null,
        public int|string|null $category = null,
        public ?string $mediaKey = null,
        public bool $hasDescription = false,
        public bool $hasCategory = false,
        public bool $hasMediaKey = false,
    ) {}
}
