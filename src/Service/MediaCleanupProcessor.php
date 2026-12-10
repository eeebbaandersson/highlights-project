<?php

namespace App\Service;

use App\Entity\Highlight;
use App\Entity\MediaCleanupJob;
use Doctrine\ORM\EntityManagerInterface;

class MediaCleanupProcessor
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MediaStorageService $mediaStorageService,
    ) {}

    public function processBatch(int $limit = 50): int
    {
        $jobs = $this->entityManager->getRepository(MediaCleanupJob::class)
            ->findBy([], ['id' => 'ASC'], $limit);

        $processed = 0;

        foreach ($jobs as $job) {
            $mediaKey = $job->getMediaKey();

            $isReferenced = $this->entityManager->getRepository(Highlight::class)
                    ->count(['mediaKey' => $mediaKey]) > 0;

            if ($isReferenced) {
                $this->entityManager->remove($job);
                $this->entityManager->flush();
                ++$processed;
                continue;
            }

            try {
                $this->mediaStorageService->deleteObject($mediaKey);
                $this->entityManager->remove($job);
                $this->entityManager->flush();
                ++$processed;
            } catch (\Throwable $e) {
                $job->recordFailure($e->getMessage());
                $this->entityManager->flush();
            }
        }

        return $processed;
    }
}
