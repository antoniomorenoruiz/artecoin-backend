<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\WpEntradaReader;
use App\Support\WpEntradaPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EntradaController extends Controller
{
    public function __construct(
        private readonly WpEntradaReader $wpEntradas,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'tipo' => ['sometimes', 'string', 'in:noticia,proyecto'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 15);
        $page = max(1, (int) $request->integer('page', 1));

        $paginator = $this->wpEntradas->paginatePublic(
            $validated['tipo'] ?? null,
            $perPage,
            $page,
        );

        return response()->json([
            'data' => $paginator->getCollection()->map(
                fn (object $row) => WpEntradaPresenter::toListCard($row)
            )->values(),
            'links' => [
                'first' => $paginator->url(1),
                'last' => $paginator->url($paginator->lastPage()),
                'prev' => $paginator->previousPageUrl(),
                'next' => $paginator->nextPageUrl(),
            ],
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'from' => $paginator->firstItem(),
                'last_page' => $paginator->lastPage(),
                'path' => $paginator->path(),
                'per_page' => $paginator->perPage(),
                'to' => $paginator->lastItem(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $row = $this->wpEntradas->findPublicById($id);

        if ($row === null) {
            return response()->json(['message' => 'Entrada no encontrada.'], 404);
        }

        return response()->json([
            'data' => WpEntradaPresenter::toDetail($row),
        ]);
    }
}