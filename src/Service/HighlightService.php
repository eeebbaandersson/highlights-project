<?php

namespace App\Service;

use App\Entity\Highlight;
use App\Repository\CategoryRepository;
use App\Repository\HighlightRepository;
use App\Service\MediaStorageService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class HighlightService {

    public function __construct(
        private EntityManagerInterface $entityManager,
        private HighlightRepository $highlightRepository,
        private CategoryRepository $categoryRepository,
        private ValidatorInterface $validator,
        private MediaStorageService $mediaStorageService,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function getAllHighlights(): array
    {
        $highlights = $this->highlightRepository->findBy([], ['date' => 'DESC']);

        return array_map(
            fn (Highlight $highlight): array => $this->serializeHighlight($highlight),
            $highlights
        );
    }

    public function createHighlight(array $data): Highlight
    {
        $this->validateInputTypes($data);

        $highlight = new Highlight();
        $highlight->setTitle($data['title'] ?? '');
        $highlight->setDescription($data['description'] ?? '');
        $highlight->setDate(new \DateTimeImmutable($data['date'] ?? 'now'));

        // Hämta kategori baserat på inskickat namn (eller ID)
        if (!empty($data['category'])) {
            $categoryIdentifier = $data['category'];

            // Kolla om det är ett ID (siffra) eller ett namn (sträng)
            if (is_numeric($categoryIdentifier)) {
                $category = $this->categoryRepository->find($categoryIdentifier);
            } else {
                $category = $this->categoryRepository->findOneBy(['name' => $categoryIdentifier]);
            }

            if (!$category) {
                throw new BadRequestHttpException("Category '{$categoryIdentifier}' not found.");
            }

            $highlight->setCategory($category);
        }

        $highlight->setMediaKey($this->normalizeMediaKey($data['mediaKey'] ?? null));

        // Execute built in Symfony validation based on assert-rules
        $errors = $this->validator->validate($highlight);

        if (count($errors) > 0) {
            throw new BadRequestHttpException((string) $errors);
        }

        $this->entityManager->persist($highlight);
        $this->entityManager->flush();

        return $highlight;
    }

    public function updateHighlight(int $id, array $data): Highlight
    {
        $highlight = $this->highlightRepository->find($id);

        if (!$highlight) {
            throw new NotFoundHttpException("Highlight not found.");
        }

        $this->validateInputTypes($data);

        if (isset($data['title'])) {
            $highlight->setTitle($data['title']);
        }

        if (array_key_exists('description', $data)) {
            $highlight->setDescription($data['description']);
        }

        if (isset($data['date'])) {
            $highlight->setDate(new \DateTimeImmutable($data['date']));
        }

        if (array_key_exists('category', $data)) {
            $categoryIdentifier = $data['category'];

            if ($categoryIdentifier === null) {
                $highlight->setCategory(null);
            } else {
                if (is_numeric($categoryIdentifier)) {
                    $category = $this->categoryRepository->find($categoryIdentifier);
                } else {
                    $category = $this->categoryRepository->findOneBy([
                        'name' => $categoryIdentifier,
                    ]);
                }

                if (!$category) {
                    throw new BadRequestHttpException(
                        "Category '{$categoryIdentifier}' not found."
                    );
                }

                $highlight->setCategory($category);
            }
        }

        $oldMediaKey = $highlight->getMediaKey();
        $mediaKeyChanged = false;

        if (array_key_exists('mediaKey', $data)) {
            $newMediaKey = $this->normalizeMediaKey($data['mediaKey']);
            $highlight->setMediaKey($newMediaKey);
            $mediaKeyChanged = $newMediaKey !== $oldMediaKey;
        }

        $errors = $this->validator->validate($highlight);

        if (count($errors) > 0) {
            throw new BadRequestHttpException((string) $errors);
        }

        $this->entityManager->flush();

        if ($mediaKeyChanged && $oldMediaKey !== null) {
            $this->mediaStorageService->deleteObject($oldMediaKey);
        }

        return $highlight;
    }

    public function deleteHighlight(int $id): void {

        $highlight = $this->highlightRepository->find($id);

        if (!$highlight) {
            throw new NotFoundHttpException("Highlight not found.");
        }

        $mediaKey = $highlight->getMediaKey();

        $this->entityManager->remove($highlight);
        $this->entityManager->flush();

        if ($mediaKey !== null) {
            $this->mediaStorageService->deleteObject($mediaKey);
        }
    }

    private function normalizeMediaKey(?string $mediaKey): ?string
    {
        if ($mediaKey === null || trim($mediaKey) === '') {
            return null;
        }

        return $mediaKey;
    }

    private function validateInputTypes(array $data): void
    {
        foreach (['title', 'description', 'date', 'mediaKey'] as $field) {
            if (isset($data[$field]) && !is_string($data[$field])) {
                throw new BadRequestHttpException("$field must be a string.");
            }
        }

        if (isset($data['category'])
            && !is_int($data['category'])
            && !is_string($data['category'])) {
            throw new BadRequestHttpException(
                'category must be an integer ID or a string.'
            );
        }
    }

    public function serializeHighlight(Highlight $highlight): array
    {
        $mediaKey = $highlight->getMediaKey();

        return [
            'id' => $highlight->getId(),
            'title' => $highlight->getTitle(),
            'description' => $highlight->getDescription(),
            'date' => $highlight->getDate()?->format('Y-m-d'),
            'category' => $highlight->getCategory()?->getName(),
            'mediaKey' => $mediaKey,
            'mediaUrl' => $mediaKey !== null
                ? $this->mediaStorageService->createPresignedReadUrl($mediaKey)
                : null,
        ];
    }
}
