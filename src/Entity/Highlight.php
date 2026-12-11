<?php

namespace App\Entity;

use App\Repository\HighlightRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: HighlightRepository::class)]
#[ORM\Table(name: 'highlights')]
#[ORM\UniqueConstraint(
    name: 'uniq_highlights_media_key_not_null',
    columns: ['media_key'],
    options: ['where' => '(media_key IS NOT NULL)']
)]
class Highlight
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private ?string $title = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private ?\DateTimeImmutable $date = null;

    #[ORM\ManyToOne(inversedBy: 'highlights')]
    private ?Category $category = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $mediaKey = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getDate(): ?\DateTimeImmutable
    {
        return $this->date;
    }

    public function setDate(\DateTimeImmutable $date): static
    {
        $this->date = $date;

        return $this;
    }

    public function getCategory(): ?Category
    {
        return $this->category;
    }

    public function setCategory(?Category $category): static
    {
        $this->category = $category;

        return $this;
    }

    public function getMediaKey(): ?string
    {
        return $this->mediaKey;
    }

    public function setMediaKey(?string $mediaKey): static
    {
        $this->mediaKey = $mediaKey;

        return $this;
    }
}
