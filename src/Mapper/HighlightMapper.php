<?php

namespace App\Mapper;

use App\Dto\HighlightDTO;
use App\Dto\HighlightInputDTO;
use App\Entity\Highlight;
use App\Repository\CategoryRepository;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

class HighlightMapper
{
    public function __construct(
        private CategoryRepository $categoryRepository,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public function fromArray(array $data): HighlightInputDTO
    {
        $this->validateInputTypes($data);

        return new HighlightInputDTO(
            title: $data['title'] ?? null,
            description: $data['description'] ?? null,
            date: $data['date'] ?? null,
            category: $data['category'] ?? null,
            mediaKey: $this->normalizeMediaKey($data['mediaKey'] ?? null),
            hasDescription: array_key_exists('description', $data),
            hasCategory: array_key_exists('category', $data),
            hasMediaKey: array_key_exists('mediaKey', $data),
        );
    }

    public function applyToNewEntity(Highlight $highlight, HighlightInputDTO $input): void
    {
        $highlight->setTitle($input->title ?? '');
        $highlight->setDescription($input->description ?? '');
        $highlight->setDate($this->parseDate($input->date ?? 'now'));
        $highlight->setMediaKey($input->mediaKey);

        if ($input->category !== null && $input->category !== '') {
            $highlight->setCategory($this->resolveCategory($input->category));
        }
    }

    public function applyToExistingEntity(Highlight $highlight, HighlightInputDTO $input): void
    {
        if ($input->title !== null) {
            $highlight->setTitle($input->title);
        }

        if ($input->hasDescription) {
            $highlight->setDescription($input->description);
        }

        if ($input->date !== null) {
            $highlight->setDate($this->parseDate($input->date));
        }

        if ($input->hasCategory) {
            if ($input->category === null || $input->category === '') {
                $highlight->setCategory(null);
            } else {
                $highlight->setCategory($this->resolveCategory($input->category));
            }
        }

        if ($input->hasMediaKey) {
            $highlight->setMediaKey($input->mediaKey);
        }
    }

    public function toDto(Highlight $highlight, ?string $mediaUrl): HighlightDTO
    {
        return new HighlightDTO(
            id: $highlight->getId(),
            title: $highlight->getTitle(),
            description: $highlight->getDescription(),
            date: $highlight->getDate()?->format('Y-m-d'),
            category: $highlight->getCategory()?->getName(),
            mediaKey: $highlight->getMediaKey(),
            mediaUrl: $mediaUrl,
        );
    }

    private function resolveCategory(int|string $categoryIdentifier): object
    {
        $category = is_numeric($categoryIdentifier)
            ? $this->categoryRepository->find((int) $categoryIdentifier)
            : $this->categoryRepository->findOneBy(['name' => $categoryIdentifier]);

        if (!$category) {
            throw new BadRequestHttpException("Category '{$categoryIdentifier}' not found.");
        }

        return $category;
    }

    private function parseDate(string $date): \DateTimeImmutable
    {
        try {
            return new \DateTimeImmutable($date);
        } catch (\Exception) {
            throw new BadRequestHttpException("Invalid date '{$date}'.");
        }
    }

    private function normalizeMediaKey(?string $mediaKey): ?string
    {
        if ($mediaKey === null || trim($mediaKey) === '') {
            return null;
        }

        return $mediaKey;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function validateInputTypes(array $data): void
    {
        foreach (['title', 'description', 'date', 'mediaKey'] as $field) {
            if (isset($data[$field]) && !is_string($data[$field])) {
                throw new BadRequestHttpException("$field must be a string.");
            }
        }

        if (
            isset($data['category'])
            && !is_int($data['category'])
            && !is_string($data['category'])
        ) {
            throw new BadRequestHttpException('category must be an integer ID or a string.');
        }
    }
}
