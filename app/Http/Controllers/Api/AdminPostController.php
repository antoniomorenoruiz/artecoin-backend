<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\WpDueScheduledPostPublisher;
use App\Services\WpPostAdminReader;
use App\Services\WpPostAdminWriter;
use App\Support\WpEntradaAdminPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminPostController extends Controller
{
    public function __construct(
        private readonly WpPostAdminReader $reader,
        private readonly WpPostAdminWriter $writer,
        private readonly WpDueScheduledPostPublisher $duePublisher,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'tipo' => ['sometimes', 'string', Rule::in(['noticia', 'proyecto'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'q' => ['sometimes', 'nullable', 'string', 'max:200'],
            'post_status' => ['sometimes', 'nullable', 'string', Rule::in([
                'publish', 'draft', 'future', 'private', 'pending',
            ])],
            'ca' => ['sometimes', 'nullable', 'string', 'max:120'],
            'pemis' => ['sometimes', 'nullable', 'string', 'max:120'],
            'prog' => ['sometimes', 'nullable', 'string', 'max:120'],
            'servicio' => ['sometimes', 'nullable', 'string', 'max:200'],
        ]);

        $facetSlugs = array_filter([
            'ca' => $validated['ca'] ?? null,
            'pemis' => $validated['pemis'] ?? null,
            'prog' => $validated['prog'] ?? null,
            'servicio' => $validated['servicio'] ?? null,
        ], static fn ($v) => $v !== null && trim((string) $v) !== '');

        $paginator = $this->reader->paginate(
            $validated['tipo'] ?? null,
            (int) ($validated['per_page'] ?? 50),
            max(1, (int) $request->integer('page', 1)),
            $validated['q'] ?? null,
            $validated['post_status'] ?? null,
            $facetSlugs === [] ? null : $facetSlugs,
        );

        return response()->json([
            'data' => $paginator->getCollection()->map(
                fn (object $row) => WpEntradaAdminPresenter::toListItem($row),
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
        if (! ctype_digit($id)) {
            return response()->json(['message' => 'Identificador no válido.'], 404);
        }

        $this->duePublisher->publishDuePosts((int) $id);
        $row = $this->reader->findById((int) $id);
        if ($row === null) {
            return response()->json(['message' => 'Entrada no encontrada.'], 404);
        }

        return response()->json([
            'data' => WpEntradaAdminPresenter::toFormDetail($row),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'tipo' => ['required', 'string', Rule::in(['noticia', 'proyecto'])],
            'titulo' => ['required', 'string', 'max:500'],
            'subtitulo_html' => ['sometimes', 'nullable', 'string'],
            'cuerpo_html' => ['sometimes', 'nullable', 'string'],
            'publish_at' => ['sometimes', 'nullable', 'date'],
            'post_status' => ['sometimes', 'nullable', 'string'],
            'status' => ['sometimes', 'nullable', 'string'],
            'etiquetas' => ['sometimes', 'array'],
            'etiquetas.*' => ['string', 'max:120'],
        ]);

        $this->normalizeAdminPostStatus($request, $validated);
        if (! isset($validated['publish_at']) && ($validated['post_status'] ?? '') !== 'draft') {
            return response()->json([
                'message' => 'La fecha de publicación es obligatoria salvo al guardar borrador.',
            ], 422);
        }
        if (isset($validated['publish_at'])) {
            $validated['publish_at'] = (string) $validated['publish_at'];
        }
        if (! isset($validated['etiquetas']) && $request->filled('etiqueta')) {
            $validated['etiquetas'] = [(string) $request->input('etiqueta')];
        }

        $id = $this->writer->create($validated);
        $row = $this->reader->findById($id);

        return response()->json([
            'data' => $row ? WpEntradaAdminPresenter::toFormDetail($row) : ['id' => $id],
        ], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        if (! ctype_digit($id)) {
            return response()->json(['message' => 'Identificador no válido.'], 404);
        }

        $validated = $request->validate([
            'titulo' => ['sometimes', 'string', 'max:500'],
            'subtitulo_html' => ['sometimes', 'nullable', 'string'],
            'cuerpo_html' => ['sometimes', 'nullable', 'string'],
            'publish_at' => ['sometimes', 'nullable', 'date'],
            'post_status' => ['sometimes', 'nullable', 'string'],
            'status' => ['sometimes', 'nullable', 'string'],
            'etiquetas' => ['sometimes', 'array'],
            'etiquetas.*' => ['string', 'max:120'],
            'featured_image' => ['sometimes', 'nullable', 'string', 'max:500'],
            'video_url' => ['sometimes', 'nullable', 'string', 'max:500'],
            'galeria' => ['sometimes', 'array'],
            'galeria.*' => ['string', 'max:500'],
        ]);

        $this->normalizeAdminPostStatus($request, $validated);

        if (isset($validated['publish_at'])) {
            $validated['publish_at'] = (string) $validated['publish_at'];
        }

        if (! isset($validated['etiquetas']) && $request->has('etiqueta')) {
            $tag = trim((string) $request->input('etiqueta'));
            $validated['etiquetas'] = $tag === '' ? [] : [$tag];
        }

        $payload = $this->patchPayloadOnly($request, $validated);

        $this->writer->update((int) $id, $payload);
        $row = $this->reader->findById((int) $id);

        if ($row === null) {
            return response()->json(['message' => 'Entrada no encontrada tras guardar.'], 404);
        }

        return response()->json([
            'data' => WpEntradaAdminPresenter::toFormDetail($row),
        ]);
    }

    public function destroy(string $id): JsonResponse
    {
        if (! ctype_digit($id)) {
            return response()->json(['message' => 'Identificador no válido.'], 404);
        }

        if ($this->reader->findById((int) $id) === null) {
            return response()->json(['message' => 'Entrada no encontrada.'], 404);
        }

        $this->writer->moveToTrash((int) $id);

        return response()->json(null, 204);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function patchPayloadOnly(Request $request, array $validated): array
    {
        $allowed = [
            'titulo', 'subtitulo_html', 'cuerpo_html', 'publish_at', 'post_status',
            'etiquetas', 'featured_image', 'video_url', 'galeria',
        ];
        $present = array_flip(array_keys($request->only($allowed)));
        if ($request->has('etiqueta')) {
            $present['etiquetas'] = true;
        }

        return array_intersect_key($validated, $present);
    }

    private function normalizeAdminPostStatus(Request $request, array &$validated): void
    {
        if ($request->filled('status') && ! isset($validated['post_status'])) {
            $validated['post_status'] = match ((string) $request->input('status')) {
                'draft' => 'draft',
                'scheduled' => 'future',
                'published' => 'publish',
                default => (string) $request->input('status'),
            };
        }

        if (
            isset($validated['post_status'])
            && in_array($validated['post_status'], ['scheduled', 'published'], true)
        ) {
            $validated['post_status'] = $validated['post_status'] === 'scheduled' ? 'future' : 'publish';
        }
    }
}