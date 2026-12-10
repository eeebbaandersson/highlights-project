<?php

namespace App\Controller;

use App\Dto\HighlightDTO;
use App\Service\HighlightService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api')]
class HighlightController extends AbstractController
{
    public function __construct(
        private readonly HighlightService $highlightService,
    ) {}

    #[Route('/highlights', name: 'api_highlight_index', methods: ['GET'])]
    public function index(): JsonResponse
    {
        $highlights = array_map(
            fn (HighlightDTO $dto): array => $dto->toArray(),
            $this->highlightService->getAllHighlights()
        );

        return $this->json($highlights);
    }

    #[Route('/highlights', name: 'api_highlight_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        try {
            $body = $request->getContent();

            if (!is_object(json_decode($body))) {
                return $this->json(
                    ['error' => 'Request body must be a valid JSON object'],
                    JsonResponse::HTTP_BAD_REQUEST
                );
            }

            /** @var array<string, mixed> $data */
            $data = json_decode($body, true);
            $highlightDto = $this->highlightService->createHighlight($data);

            return $this->json(
                $highlightDto->toArray(),
                JsonResponse::HTTP_CREATED
            );
        } catch (\Exception $exception) {
            return $this->json(['error' => $exception->getMessage()], JsonResponse::HTTP_BAD_REQUEST);
        }
    }

    #[Route('/highlights/{id}', name: 'api_highlight_update', methods: ['PUT', 'PATCH'])]
    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $body = $request->getContent();

            if (!is_object(json_decode($body))) {
                return $this->json(
                    ['error' => 'Request body must be a valid JSON object'],
                    JsonResponse::HTTP_BAD_REQUEST
                );
            }

            /** @var array<string, mixed> $data */
            $data = json_decode($body, true);
            $highlightDto = $this->highlightService->updateHighlight($id, $data);

            return $this->json(
                $highlightDto->toArray(),
                JsonResponse::HTTP_OK
            );
        } catch (NotFoundHttpException $exception) {
            return $this->json(['error' => $exception->getMessage()], JsonResponse::HTTP_NOT_FOUND);
        } catch (\Exception $exception) {
            return $this->json(['error' => $exception->getMessage()], JsonResponse::HTTP_BAD_REQUEST);
        }
    }

    #[Route('/highlights/{id}', name: 'api_highlight_delete', methods: ['DELETE'])]
    public function delete(int $id): JsonResponse
    {
        try {
            $this->highlightService->deleteHighlight($id);

            return $this->json(null, JsonResponse::HTTP_NO_CONTENT);
        } catch (NotFoundHttpException $exception) {
            return $this->json(['error' => $exception->getMessage()], JsonResponse::HTTP_NOT_FOUND);
        } catch (\Exception $exception) {
            return $this->json(['error' => $exception->getMessage()], JsonResponse::HTTP_BAD_REQUEST);
        }
    }
}
