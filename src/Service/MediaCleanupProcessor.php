<?php

namespace App\Service;

use App\Entity\Highlight;
use App\Entity\MediaCleanupJob;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Lock\LockFactory;

class MediaCleanupProcessor
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MediaStorageService $mediaStorageService,
        private readonly LockFactory $lockFactory,
    ) {}

    /**
     * @return array{processed: int, failed: int}
     */
    public function processBatch(int $limit = 50): array
    {
        $jobs = $this->entityManager->getRepository(MediaCleanupJob::class)
            ->findBy([], ['id' => 'ASC'], $limit);

        $processed = 0;
        $failed = 0;

        foreach ($jobs as $job) {
            $mediaKey = $job->getMediaKey();
            $lock = $this->lockFactory->createLock(sprintf('media_key_%s', sha1($mediaKey)));
            $lock->acquire(true);

            try {
                $isReferenced = $this->entityManager->getRepository(Highlight::class)
                        ->count(['mediaKey' => $mediaKey]) > 0;

                if (!$isReferenced) {
                    try {
                        $this->mediaStorageService->deleteObject($mediaKey);
                    } catch (\Throwable $e) {
                        $job->recordFailure($e->getMessage());
                        $this->entityManager->flush();
                        ++$failed;
                        continue;
                    }
                }

                $this->entityManager->remove($job);
                $this->entityManager->flush();
                ++$processed;
            } finally {
                $lock->release();
            }
        }

        return ['processed' => $processed, 'failed' => $failed];
    }
}
