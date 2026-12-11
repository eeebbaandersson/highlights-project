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
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class HighlightService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private HighlightRepository $highlightRepository,
        private HighlightMapper $highlightMapper,
        private ValidatorInterface $validator,
        private MediaStorageService $mediaStorageService,
        private LockFactory $lockFactory,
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

        $highlight = $this->runWithMediaKeyLock($input->mediaKey, function () use ($input): Highlight {
            return $this->runInTransaction(function () use ($input): Highlight {
                $highlight = new Highlight();
                $this->highlightMapper->applyToNewEntity($highlight, $input);

                $this->validateEntity($highlight);

                $this->entityManager->persist($highlight);
                $this->entityManager->flush();

                return $highlight;
            });
        });

        return $this->toHighlightDto($highlight);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function updateHighlight(int $id, array $data): HighlightDTO
    {
        $input = $this->highlightMapper->fromArray($data);

        $lockKeys = [];
        if ($input->hasMediaKey && $input->mediaKey !== null) {
            $lockKeys[] = $input->mediaKey;
        }

        $highlight = $this->runWithMediaKeysLock($lockKeys, function () use ($id, $input): Highlight {
            return $this->runInTransaction(function () use ($id, $input): Highlight {
                $highlight = $this->findHighlightOrFail($id);
                $oldMediaKey = $highlight->getMediaKey();

                $this->highlightMapper->applyToExistingEntity($highlight, $input);
                $this->validateEntity($highlight);

                $newMediaKey = $highlight->getMediaKey();
                if ($input->hasMediaKey && $oldMediaKey !== null && $newMediaKey !== $oldMediaKey) {
                    $this->entityManager->persist(new MediaCleanupJob($oldMediaKey));
                }

                $this->entityManager->flush();

                return $highlight;
            });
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
    private function runWithMediaKeyLock(?string $mediaKey, callable $operation): mixed
    {
        if ($mediaKey === null || $mediaKey === '') {
            return $operation();
        }

        return $this->runWithMediaKeysLock([$mediaKey], $operation);
    }

    /**
     * @template T
     * @param list<string> $mediaKeys
     * @param callable(): T $operation
     * @return T
     */
    private function runWithMediaKeysLock(array $mediaKeys, callable $operation): mixed
    {
        $uniqueKeys = array_values(array_unique(array_filter(
            $mediaKeys,
            static fn (string $key): bool => $key !== ''
        )));

        sort($uniqueKeys);

        $locks = [];
        foreach ($uniqueKeys as $key) {
            $lock = $this->lockFactory->createLock(sprintf('media_key_%s', sha1($key)));
            $lock->acquire(true);
            $locks[] = $lock;
        }

        try {
            return $operation();
        } finally {
            foreach (array_reverse($locks) as $lock) {
                $lock->release();
            }
        }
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
