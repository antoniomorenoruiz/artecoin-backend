<?php

namespace Database\Seeders;

use App\Models\Entrada;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (Entrada::query()->where('wp_post_id', 15996)->exists()) {
            return;
        }

        Entrada::query()->create([
            'wp_post_id' => 15996,
            'tipo' => 'noticia',
            'titulo' => 'ARTECOIN presenta medidas de ahorro energético en comercio minorista',
            'subtitulo_html' => '<p>Ejemplo de subtítulo para la API local.</p>',
            'cuerpo_html' => '<p>Texto de ejemplo para probar <strong>GET /api/entradas</strong> y la ficha pública.</p>',
            'imagen_destacada_url' => '2025/04/AYTO_BAENA.jpg',
            'etiquetas' => ['Andalucía', 'Comercio'],
            'publish_at' => now()->subDay(),
            'status' => 'published',
            'galeria' => [],
            'video_url' => null,
            'proyecto_extra' => null,
        ]);
    }
}