<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\WpEntradaReader;
use App\Support\ServicioFacetSlug;
use App\Support\WpEntradaPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ServicioProyectosController extends Controller
{
    public function __construct(
        private readonly WpEntradaReader $reader,
    ) {}

    public function index(Request $request, string $slug): JsonResponse
    {
        $validated = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'wpId' => ['sometimes', 'integer', 'min:1'],
        ]);

        if (isset($validated['wpId'])) {
            $facetSlug = ServicioFacetSlug::slugForWpId((int) $validated['wpId']);
        } else {
            $facetSlug = ServicioFacetSlug::resolveSlug($slug);
        }

        if ($facetSlug === null) {
            return response()->json(['message' => 'Servicio no reconocido.'], 404);
        }

        $perPage = (int) ($validated['per_page'] ?? 15);
        $page = max(1, (int) $request->integer('page', 1));

        $paginator = $this->reader->paginatePublicProyectosByServicioSlug(
            $facetSlug,
            $perPage,
            $page,
        );

        return response()->json([
            'data' => $paginator->getCollection()->map(
                fn (object $row) => WpEntradaPresenter::toListCard($row),
            )->values(),
            'links' => [
                'first' => $paginator->url(1),
                'last' => $paginator->url($paginator->lastPage()),
                'prev' => $paginator->previousPageUrl(),
                'next' => $paginator->nextPageUrl(),
            ],
            'meta' => array_merge(
                [
                    'servicio_slug' => $facetSlug,
                    'servicioSlug' => $facetSlug,
                    'wpId' => ServicioFacetSlug::wpIdForSlug($facetSlug),
                    'current_page' => $paginator->currentPage(),
                    'from' => $paginator->firstItem(),
                    'last_page' => $paginator->lastPage(),
                    'path' => $paginator->path(),
                    'per_page' => $paginator->perPage(),
                    'to' => $paginator->lastItem(),
                    'total' => $paginator->total(),
                ],
                isset($validated['wpId']) ? ['requestedWpId' => (int) $validated['wpId']] : [],
            ),
        ]);
    }
}