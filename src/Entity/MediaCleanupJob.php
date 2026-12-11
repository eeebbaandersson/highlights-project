<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'media_cleanup_jobs')]
#[ORM\Index(name: 'idx_media_cleanup_media_key', columns: ['media_key'])]
#[ORM\Index(name: 'idx_media_cleanup_attempts', columns: ['attempts', 'created_at'])]
class MediaCleanupJob
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private string $mediaKey;

    #[ORM\Column]
    private int $attempts = 0;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $lastError = null;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $lastAttemptAt = null;

    public function __construct(string $mediaKey)
    {
        $this->mediaKey = $mediaKey;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getMediaKey(): string
    {
        return $this->mediaKey;
    }

    public function getAttempts(): int
    {
        return $this->attempts;
    }

    public function recordFailure(string $error): void
    {
        ++$this->attempts;
        $this->lastError = mb_substr($error, 0, 1000);
        $this->lastAttemptAt = new \DateTimeImmutable();
    }

    public function getLastError(): ?string
    {
        return $this->lastError;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getLastAttemptAt(): ?\DateTimeImmutable
    {
        return $this->lastAttemptAt;
    }
}
