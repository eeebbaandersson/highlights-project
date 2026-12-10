<?php

namespace App\Dto;

readonly class HighlightDTO
{
    public function __construct(
        public ?int $id,
        public ?string $title,
        public ?string $description,
        public ?string $date,
        public ?string $category,
        public ?string $mediaKey,
        public ?string $mediaUrl,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'date' => $this->date,
            'category' => $this->category,
            'mediaKey' => $this->mediaKey,
            'mediaUrl' => $this->mediaUrl,
        ];
    }
}
