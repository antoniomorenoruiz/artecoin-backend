<?php

namespace App\Models;

use App\Casts\PostgresTextArray;
use App\Support\EntradaImage;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Entrada extends Model
{
    protected $table = 'entradas';

    protected $fillable = [
        'wp_post_id',
        'tipo',
        'titulo',
        'subtitulo_html',
        'cuerpo_html',
        'imagen_destacada_url',
        'etiquetas',
        'publish_at',
        'status',
        'galeria',
        'video_url',
        'proyecto_extra',
    ];

    protected function casts(): array
    {
        return [
            'wp_post_id' => 'integer',
            'etiquetas' => PostgresTextArray::class,
            'galeria' => 'array',
            'proyecto_extra' => 'array',
            'publish_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<Entrada>  $query
     * @return Builder<Entrada>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query
            ->where('status', 'published')
            ->where('publish_at', '<=', now());
    }

    public function wpPostIdString(): string
    {
        if ($this->wp_post_id !== null) {
            return (string) $this->wp_post_id;
        }

        return (string) $this->id;
    }

    public function dateLabelEs(): string
    {
        /** @var CarbonInterface|null $at */
        $at = $this->publish_at;
        if ($at === null) {
            return '';
        }

        return $at->locale('es')->isoFormat('D MMM YYYY');
    }

    public function primaryEtiqueta(): string
    {
        $tags = $this->etiquetas;
        if (! is_array($tags) || $tags === []) {
            return '';
        }

        return (string) ($tags[0] ?? '');
    }

    public function excerpt(int $max = 220): string
    {
        $raw = trim(strip_tags((string) ($this->cuerpo_html ?? '')));
        if ($raw === '') {
            $raw = trim(strip_tags((string) ($this->subtitulo_html ?? '')));
        }
        if ($raw === '') {
            return '';
        }
        if (mb_strlen($raw) <= $max) {
            return $raw;
        }

        return mb_substr($raw, 0, $max - 1).'…';
    }

    /**
     * JSON compatible con tarjetas Angular (noticia / proyecto listados).
     *
     * @return array<string, mixed>
     */
    public function toListCardArray(): array
    {
        $wpPostId = $this->wpPostIdString();
        $imageFile = EntradaImage::toFilename($this->imagen_destacada_url);
        $category = $this->primaryEtiqueta();

        $base = [
            'id' => $this->id,
            'wp_post_id' => $this->wp_post_id,
            'wpPostId' => $wpPostId,
            'tipo' => $this->tipo,
            'titulo' => $this->titulo,
            'title' => $this->titulo,
            'fecha' => $this->publish_at?->toIso8601String(),
            'dateLabel' => $this->dateLabelEs(),
            'imagen' => $imageFile,
            'imageFile' => $imageFile,
            'etiquetas' => $this->etiquetas ?? [],
            'routerLink' => ['/', $wpPostId],
        ];

        if ($this->tipo === 'noticia') {
            return array_merge($base, [
                'category' => $category,
                'excerpt' => $this->excerpt(),
            ]);
        }

        return array_merge($base, [
            'badge' => $category,
            'badgeBg' => '#E1D613',
            'badgeColor' => '#111111',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function toDetailArray(): array
    {
        $card = $this->toListCardArray();

        return array_merge($card, [
            'subtitulo_html' => $this->subtitulo_html,
            'cuerpo_html' => $this->cuerpo_html,
            'imagen_destacada_url' => $this->imagen_destacada_url,
            'featured_image' => EntradaImage::toFilename($this->imagen_destacada_url),
            'publish_at' => $this->publish_at?->toIso8601String(),
            'status' => $this->status,
            'galeria' => $this->galeria ?? [],
            'video_url' => $this->video_url,
            'proyecto_extra' => $this->proyecto_extra,
        ]);
    }
}