<?php

namespace App\Tests\Mapper;

use App\Dto\HighlightInputDTO;
use App\Entity\Category;
use App\Entity\Highlight;
use App\Mapper\HighlightMapper;
use App\Repository\CategoryRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

class HighlightMapperTest extends TestCase
{
    private HighlightMapper $mapper;
    private CategoryRepository $categoryRepository;

    protected function setUp(): void
    {
        $this->categoryRepository = $this->createMock(CategoryRepository::class);
        $this->mapper = new HighlightMapper(
            $this->categoryRepository
        );
    }

    public function testMapValidDataToHighlightDTO(): void
    {
        $dto = $this->mapper->fromArray(
            data: [
                'title' => 'Italy',
                'description' => 'test description',
                'date' => '2026-12-17',
                'mediaKey' => null,
                'category' => 'Travel',

            ]
        );

        $this->assertSame('Italy', $dto->title);
        $this->assertSame('test description', $dto->description);
        $this->assertSame('2026-12-17', $dto->date);
        $this->assertSame(null, $dto->mediaKey);
        $this->assertSame('Travel', $dto->category);
    }

    public function testFromArrayNormalizesEmptyMediaKeyAndTracksPresenceFlags(): void
    {
        $dto = $this->mapper->fromArray([
            'title' => 'Only title',
            'mediaKey' => '   ',
        ]);

        $this->assertNull($dto->mediaKey);
        $this->assertTrue($dto->hasMediaKey);
        $this->assertFalse($dto->hasDescription);
        $this->assertFalse($dto->hasCategory);
    }

    public function testApplyToNewEntitySetsFieldsAndResolvesCategoryByName(): void
    {
        $category = new Category();
        $category->setName('Travel');

        $this->categoryRepository
            ->expects($this->once())
            ->method('findOneBy')
            ->with(['name' => 'Travel'])
            ->willReturn($category);

        $highlight = new Highlight();
        $input = new HighlightInputDTO(
            title: 'Rome',
            description: 'Great trip',
            date: '2026-12-17',
            category: 'Travel',
            mediaKey: 'img/rome.jpg',
            hasDescription: true,
            hasCategory: true,
            hasMediaKey: true,
        );

        $this->mapper->applyToNewEntity($highlight, $input);

        $this->assertSame('Rome', $highlight->getTitle());
        $this->assertSame('Great trip', $highlight->getDescription());
        $this->assertSame('2026-12-17', $highlight->getDate()?->format('Y-m-d'));
        $this->assertSame('img/rome.jpg', $highlight->getMediaKey());
        $this->assertSame($category, $highlight->getCategory());
    }

    public function testApplyToNewEntityThrowsExceptionWhenCategoryNotFound(): void
    {
        $this->categoryRepository
            ->method('find')
            ->with(999)
            ->willReturn(null);

        $highlight = new Highlight();
        $input = new HighlightInputDTO(
            title: 'Rome',
            description: null,
            date: '2026-12-17',
            category: 999,
            mediaKey: null,
            hasDescription: false,
            hasCategory: true,
            hasMediaKey: false,
        );

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage("Category '999' not found.");

        $this->mapper->applyToNewEntity($highlight, $input);
    }

    public function testApplyToNewEntityThrowsExceptionOnInvalidDate(): void
    {
        $highlight = new Highlight();
        $input = new HighlightInputDTO(
            title: 'Rome',
            description: null,
            date: 'not-a-valid-date',
            category: null,
            mediaKey: null,
            hasDescription: false,
            hasCategory: false,
            hasMediaKey: false,
        );

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage("Invalid date 'not-a-valid-date'.");

        $this->mapper->applyToNewEntity($highlight, $input);
    }

    public function testApplyToExistingEntityOnlyUpdatesProvidedFieldsAndClearsCategory(): void
    {
        $existingCategory = new Category();
        $highlight = new Highlight();
        $highlight->setTitle('Old title');
        $highlight->setDescription('Old description');
        $highlight->setDate(new \DateTimeImmutable('2026-01-01'));
        $highlight->setCategory($existingCategory);
        $highlight->setMediaKey('old-key.jpg');

        $input = new HighlightInputDTO(
            title: null,
            description: null,
            date: null,
            category: '',
            mediaKey: null,
            hasDescription: false,
            hasCategory: true,
            hasMediaKey: false,
        );

        $this->mapper->applyToExistingEntity($highlight, $input);

        $this->assertSame('Old title', $highlight->getTitle());
        $this->assertSame('Old description', $highlight->getDescription());
        $this->assertSame('2026-01-01', $highlight->getDate()?->format('Y-m-d'));
        $this->assertNull($highlight->getCategory());
        $this->assertSame('old-key.jpg', $highlight->getMediaKey());
    }

    public function testToDtoMapsEntityCorrectly(): void
    {
        $category = new Category();
        $category->setName('Travel');

        $highlight = new Highlight();
        $highlight->setTitle('Rome');
        $highlight->setDescription('Great trip');
        $highlight->setDate(new \DateTimeImmutable('2026-12-17'));
        $highlight->setCategory($category);
        $highlight->setMediaKey('img/rome.jpg');

        $dto = $this->mapper->toDto($highlight, 'https://example.com/signed/rome.jpg');

        $this->assertSame('Rome', $dto->title);
        $this->assertSame('Great trip', $dto->description);
        $this->assertSame('2026-12-17', $dto->date);
        $this->assertSame('Travel', $dto->category);
        $this->assertSame('img/rome.jpg', $dto->mediaKey);
        $this->assertSame('https://example.com/signed/rome.jpg', $dto->mediaUrl);
    }


    #[DataProvider('invalidInputTypesProvider')]
    public function testValidateInputTypesThrowsBadRequestExceptionOnInvalidFields(
        array $data,
        string $expectedMessage,
    ): void {
        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage($expectedMessage);

        $this->mapper->fromArray($data);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidInputTypesProvider(): iterable
    {
        yield 'title is not a string' => [
            ['title' => 123],
            'title must be a string.',
        ];

        yield 'description is not a string' => [
            ['description' => ['invalid']],
            'description must be a string.',
        ];

        yield 'date is not a string' => [
            ['date' => 20261217],
            'date must be a string.',
        ];

        yield 'mediaKey is not a string' => [
            ['mediaKey' => true],
            'mediaKey must be a string.',
        ];

        yield 'category is neither int or string' => [
            ['category' => ['Travel']],
            'category must be an integer ID or a string.',
        ];
    }
}
