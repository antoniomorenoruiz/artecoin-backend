<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Entrada;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EntradaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'tipo' => ['sometimes', 'string', 'in:noticia,proyecto'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 15);

        $query = Entrada::query()
            ->published()
            ->orderByDesc('publish_at');

        if (isset($validated['tipo'])) {
            $query->where('tipo', $validated['tipo']);
        }

        $paginator = $query->paginate($perPage);

        return response()->json([
            'data' => $paginator->getCollection()->map(
                fn (Entrada $e) => $e->toListCardArray()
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
        $entrada = Entrada::query()
            ->published()
            ->where('wp_post_id', $id)
            ->first();

        if ($entrada === null && ctype_digit($id)) {
            $entrada = Entrada::query()
                ->published()
                ->where('id', (int) $id)
                ->first();
        }

        if ($entrada === null) {
            return response()->json(['message' => 'Entrada no encontrada.'], 404);
        }

        return response()->json([
            'data' => $entrada->toDetailArray(),
        ]);
    }
}