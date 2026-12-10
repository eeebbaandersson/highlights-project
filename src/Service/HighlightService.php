<?php

namespace App\Service;

use App\Dto\HighlightDTO;
use App\Entity\Highlight;
use App\Mapper\HighlightMapper;
use App\Repository\HighlightRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class HighlightService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private HighlightRepository $highlightRepository,
        private HighlightMapper $highlightMapper,
        private ValidatorInterface $validator,
        private MediaStorageService $mediaStorageService,
    ) {}

    /**
     * @return list<HighlightDTO>
     */
    public function getAllHighlights(): array
    {
        $highlights = $this->highlightRepository->findBy([], ['date' => 'DESC']);

        return array_map(
            fn (Highlight $highlight): HighlightDTO => $this->toHighlightDto($highlight),
            $highlights
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    public function createHighlight(array $data): HighlightDTO
    {
        $input = $this->highlightMapper->fromArray($data);

        $highlight = new Highlight();
        $this->highlightMapper->applyToNewEntity($highlight, $input);

        $this->validateEntity($highlight);

        $this->entityManager->persist($highlight);
        $this->entityManager->flush();

        return $this->toHighlightDto($highlight);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function updateHighlight(int $id, array $data): HighlightDTO
    {
        $highlight = $this->findHighlightOrFail($id);
        $input = $this->highlightMapper->fromArray($data);

        $oldMediaKey = $highlight->getMediaKey();
        $this->highlightMapper->applyToExistingEntity($highlight, $input);

        $this->validateEntity($highlight);

        $this->entityManager->flush();

        $newMediaKey = $highlight->getMediaKey();
        if ($input->hasMediaKey && $oldMediaKey !== null && $newMediaKey !== $oldMediaKey) {
            $this->mediaStorageService->deleteObject($oldMediaKey);
        }

        return $this->toHighlightDto($highlight);
    }

    public function deleteHighlight(int $id): void
    {
        $highlight = $this->findHighlightOrFail($id);
        $mediaKey = $highlight->getMediaKey();

        $this->entityManager->remove($highlight);
        $this->entityManager->flush();

        if ($mediaKey !== null) {
            $this->mediaStorageService->deleteObject($mediaKey);
        }
    }

    public function toHighlightDto(Highlight $highlight): HighlightDTO
    {
        $mediaKey = $highlight->getMediaKey();
        $mediaUrl = $mediaKey !== null
            ? $this->mediaStorageService->createPresignedReadUrl($mediaKey)
            : null;

        return $this->highlightMapper->toDTO($highlight, $mediaUrl);
    }

    private function findHighlightOrFail(int $id): Highlight
    {
        $highlight = $this->highlightRepository->find($id);

        if (!$highlight) {
            throw new NotFoundHttpException('Highlight not found.');
        }

        return $highlight;
    }

    private function validateEntity(Highlight $highlight): void
    {
        $errors = $this->validator->validate($highlight);

        if (count($errors) > 0) {
            throw new BadRequestHttpException((string) $errors);
        }
    }
}
