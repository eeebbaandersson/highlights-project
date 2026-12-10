<?php

namespace App\Service;

use App\Dto\HighlightDTO;
use App\Entity\Highlight;
use App\Entity\MediaCleanupJob;
use App\Mapper\HighlightMapper;
use App\Repository\HighlightRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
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

        $highlight = $this->runInTransaction(function () use ($input): Highlight {
            $highlight = new Highlight();
            $this->highlightMapper->applyToNewEntity($highlight, $input);

            $this->validateEntity($highlight);

            $this->entityManager->persist($highlight);
            $this->entityManager->flush();

            return $highlight;
        });

        return $this->toHighlightDto($highlight);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function updateHighlight(int $id, array $data): HighlightDTO
    {
        $input = $this->highlightMapper->fromArray($data);

        $highlight = $this->runInTransaction(function () use ($id, $input): Highlight {
            $highlight = $this->findHighlightOrFail($id);
            $oldMediaKey = $highlight->getMediaKey();

            $this->highlightMapper->applyToExistingEntity($highlight, $input);
            $this->validateEntity($highlight);

            $this->entityManager->flush();

            $newMediaKey = $highlight->getMediaKey();
            if ($input->hasMediaKey && $oldMediaKey !== null && $newMediaKey !== $oldMediaKey) {
                $this->entityManager->persist(new MediaCleanupJob($oldMediaKey));
                $this->entityManager->flush();
            }

            return $highlight;
        });

        return $this->toHighlightDto($highlight);
    }

    public function deleteHighlight(int $id): void
    {
        $this->runInTransaction(function () use ($id): void {
            $highlight = $this->findHighlightOrFail($id);
            $mediaKey = $highlight->getMediaKey();

            $this->entityManager->remove($highlight);

            if ($mediaKey !== null) {
                $this->entityManager->persist(new MediaCleanupJob($mediaKey));
            }

            $this->entityManager->flush();
        });
    }

    public function toHighlightDto(Highlight $highlight): HighlightDTO
    {
        $mediaKey = $highlight->getMediaKey();
        $mediaUrl = $mediaKey !== null
            ? $this->mediaStorageService->createPresignedReadUrl($mediaKey)
            : null;

        return $this->highlightMapper->toDTO($highlight, $mediaUrl);
    }

    /**
     * @template T
     * @param callable(): T $operation
     * @return T
     */
    private function runInTransaction(callable $operation): mixed
    {
        try {
            return $this->entityManager->wrapInTransaction($operation);
        } catch (UniqueConstraintViolationException) {
            throw new BadRequestHttpException('This mediaKey is already in use by another highlight.');
        }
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
