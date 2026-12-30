<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\WpMediaUploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminMediaController extends Controller
{
    public function __construct(
        private readonly WpMediaUploadService $uploads,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'image', 'max:10240'],
            'wp_post_id' => ['sometimes', 'integer', 'min:1'],
            'tipo' => ['sometimes', 'string', 'in:noticia,proyecto'],
            'set_featured' => ['sometimes', 'boolean'],
            'context' => ['sometimes', 'string', 'in:body,hero,gallery'],
        ], [
            'wp_post_id.integer' => 'El ID de entrada debe ser numérico (guarda un borrador primero).',
            'wp_post_id.min' => 'El ID de entrada debe ser numérico (guarda un borrador primero).',
        ]);

        $context = $validated['context'] ?? null;
        if ($context === 'body' && empty($validated['wp_post_id'])) {
            return response()->json([
                'message' => 'Para imágenes del cuerpo hace falta un ID de entrada. Guarda un borrador primero.',
            ], 422);
        }

        /** @var \Illuminate\Http\UploadedFile $file */
        $file = $validated['file'];
        $folder = ($validated['tipo'] ?? 'proyecto') === 'noticia' ? 'noticias' : 'proyectos';
        $wpPostId = isset($validated['wp_post_id']) ? (int) $validated['wp_post_id'] : null;
        $stored = $this->uploads->storeImage($file, $wpPostId, $folder);

        if (! empty($validated['set_featured']) && $wpPostId !== null) {
            $this->uploads->setFeaturedAttachment($wpPostId, $stored['attachment_id']);
        }

        return response()->json(['data' => $stored], 201);
    }
}