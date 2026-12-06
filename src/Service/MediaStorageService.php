<?php

namespace App\Service;

use Aws\S3\S3Client;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Uid\Uuid;

class MediaStorageService
{

    private const array ALLOWED_MIME_TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'video/mp4' => 'mp4',
        'video/quicktime' => 'mov',
        'video/webm' => 'webm',
    ];

    public function __construct(
        private readonly S3Client $s3Client,
        #[Autowire('%env(S3_BUCKET)%')]
        private readonly string   $bucket,
    )
    {}

    /**
     * @return array{uploadUrl: string, objectKey: string, expiresInSeconds: int}
     */
    public function createPresignedUploadUrl(string $mimeType, int $expiresInSeconds = 300): array
    {
        $extension = self::ALLOWED_MIME_TYPES[$mimeType]
            ?? throw new \InvalidArgumentException(sprintf('Unsupported media type "%s"', $mimeType));

        $folder = str_starts_with($mimeType, '/video') ? 'video' : 'images';
        $objectKey = sprintf(
            'highlights/%s/%s/%s.%s',
            $folder,
            date('Y/m'),
            Uuid::v7()->toRfc4122(),
            $extension
        );

        $command = $this->s3Client->getCommand('PutObject', [
            'Bucket' => $this->bucket,
            'Key' => $objectKey,
            'Content-Type' => $mimeType,
        ]);

        $request = $this->s3Client->createPresignedRequest(
            $command,
            sprintf('+%d seconds', $expiresInSeconds)
        );

        return [
            'uploadUrl' => (string) $request->getUri(),
            'objectKey' => $objectKey,
            'expiresInSeconds' => $expiresInSeconds,
        ];
    }

    public function createPresignedReadUrl(string $objectKey, int $expiresInSeconds = 900): string
    {
        $command = $this->s3Client->getCommand('GetObject', [
            'Bucket' => $this->bucket,
            'Key' => $objectKey,
        ]);

        $request = $this->s3Client->createPresignedRequest(
            $command,
            sprintf('+%d seconds', $expiresInSeconds)
        );

        return (string) $request->getUri();
    }

    public function deleteObject(string $objectKey): void
    {
        $this->s3Client->deleteObject([
            'Bucket' => $this->bucket,
            'Key' => $objectKey,
        ]);

    }

}
