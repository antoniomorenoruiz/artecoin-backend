<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('entradas')) {
            return;
        }

        DB::statement("
            CREATE TABLE entradas (
              id bigserial PRIMARY KEY,
              wp_post_id bigint,
              tipo text NOT NULL CHECK (tipo IN ('noticia', 'proyecto')),
              titulo text NOT NULL,
              subtitulo_html text,
              cuerpo_html text,
              imagen_destacada_url text,
              etiquetas text[],
              publish_at timestamptz NOT NULL,
              status text,
              galeria jsonb NOT NULL DEFAULT '[]'::jsonb,
              video_url text,
              proyecto_extra jsonb,
              created_at timestamptz NOT NULL DEFAULT now(),
              updated_at timestamptz NOT NULL DEFAULT now()
            )
        ");

        DB::statement('CREATE INDEX entradas_tipo_idx ON entradas (tipo)');
        DB::statement('CREATE INDEX entradas_publish_at_idx ON entradas (publish_at)');
        DB::statement('CREATE UNIQUE INDEX entradas_wp_post_id_idx ON entradas (wp_post_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('entradas');
    }
};