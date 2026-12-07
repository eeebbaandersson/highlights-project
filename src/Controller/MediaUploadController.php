<?php

namespace App\Controller;

use App\Service\MediaStorageService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/media', name: 'api_media_')]
class MediaUploadController extends AbstractController
{
    public function __construct(
        private readonly MediaStorageService $mediaStorageService,
    ) {}

    #[Route('/presign', name: 'presign', methods: ['POST'])]
    public function presign(Request $request): JsonResponse
    {
        $payload = json_decode($request->getContent(), true);
        $mimeType = is_array($payload) && isset($payload['mimeType']) && is_string($payload['mimeType'])
            ? $payload['mimeType']
            : null;

        if ($mimeType === null || $mimeType === '') {
            return $this->json(
                ['error' => 'Missing or invalid "mimeType".'],
                Response::HTTP_BAD_REQUEST
            );
        }

        try {
            $data = $this->mediaStorageService->createPresignedUploadUrl($mimeType);
        } catch (\InvalidArgumentException $exception) {
            return $this->json(
                ['error' => $exception->getMessage()],
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }

        return $this->json($data, Response::HTTP_CREATED);
    }



}
