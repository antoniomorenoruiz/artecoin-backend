<?php

namespace App\Support;

use Carbon\Carbon;
use Carbon\CarbonInterface;

final class WpEntradaPresenter
{
    /**
     * @param  object{
     *     wp_post_id: int|string,
     *     tipo: string,
     *     titulo: string,
     *     post_excerpt?: string|null,
     *     post_content?: string|null,
     *     post_date_gmt: string,
     *     post_status?: string,
     *     thumb_guid?: string|null,
     *     attached_file?: string|null,
     *     etiquetas?: array<int, string>|string|null
     * }  $row
     * @return array<string, mixed>
     */
    public static function toListCard(object $row): array
    {
        $wpPostId = (string) $row->wp_post_id;
        $imageFile = self::resolveImageFile($row);
        $etiquetas = self::normalizeEtiquetas($row->etiquetas ?? null);
        $category = WpEntradaClassification::primaryLabel($etiquetas);
        $categoryTags = WpEntradaClassification::categoryTags($etiquetas);
        $tagStyle = $category !== '' ? WpEntradaPillStyles::forLabel($category) : null;
        $hemerotecaFacet = WpEntradaClassification::hemerotecaFacet($etiquetas);

        $base = [
            'id' => (int) $row->wp_post_id,
            'wp_post_id' => (int) $row->wp_post_id,
            'wpPostId' => $wpPostId,
            'tipo' => $row->tipo,
            'titulo' => $row->titulo,
            'title' => $row->titulo,
            'fecha' => self::parseDate($row->post_date_gmt)?->toIso8601String(),
            'dateLabel' => self::dateLabelEs($row->post_date_gmt),
            'imagen' => $imageFile,
            'imageFile' => $imageFile,
            'etiquetas' => $etiquetas,
            'routerLink' => ['/', $wpPostId],
            'categoryTags' => $categoryTags,
            'hemerotecaFacet' => $hemerotecaFacet,
        ];

        if ($row->tipo === 'noticia') {
            return array_merge($base, [
                'category' => $category,
                'tagStyle' => $tagStyle,
                'excerpt' => self::excerpt($row),
            ]);
        }

        $badgeStyle = $tagStyle ?? WpEntradaPillStyles::forLabel($category);

        return array_merge($base, [
            'badge' => $category,
            'badgeBg' => $badgeStyle['background'],
            'badgeColor' => $badgeStyle['color'],
        ]);
    }

    /**
     * @param  object{
     *     wp_post_id: int|string,
     *     tipo: string,
     *     titulo: string,
     *     post_excerpt?: string|null,
     *     post_content?: string|null,
     *     post_date_gmt: string,
     *     post_status?: string,
     *     thumb_guid?: string|null,
     *     attached_file?: string|null,
     *     etiquetas?: array<int, string>|string|null
     * }  $row
     * @return array<string, mixed>
     */
    /** Detalle: noticia añade hero_titulo/hero_lead_html y publishDateLabel según contrato en WpEntradaArticleParser. */
    public static function toDetail(object $row): array
    {
        $card = self::toListCard($row);
        $imageUrl = self::resolveImageUrl($row);
        $parsed = WpEntradaArticleParser::parse(
            $row->post_content ?? '',
            (string) $row->titulo,
        );
        $etiquetas = self::normalizeEtiquetas($row->etiquetas ?? null);
        [$heroTitulo, $heroLeadHtml] = self::resolveNoticiaHeroFields($row, $parsed);

        $cuerpoHtml = $parsed['cuerpo_html'] !== '' ? $parsed['cuerpo_html'] : ($row->post_content ?? '');
        $galeria = [];
        $videoUrl = null;
        $proyectoExtra = null;

        $elementor = WpPostMeta::elementorData((int) $row->wp_post_id);
        $postContent = (string) ($row->post_content ?? '');
        if (WpEntradaProyectoBodyRecovery::isCorruptFilenameSoup($cuerpoHtml)
            || ($row->tipo === 'proyecto' && WpEntradaProyectoBodyRecovery::isCorruptFilenameSoup($postContent))) {
            $recovered = WpEntradaProyectoBodyRecovery::narrativeHtmlFromElementor($elementor);
            if ($recovered !== '') {
                $cuerpoHtml = $recovered;
            }
        }

        $cuerpoHtml = WpEntradaElementorBodyComposer::compose($elementor, $cuerpoHtml);
        $cuerpoHtml = WpEntradaElementorBodyComposer::ensureStatEmbed($cuerpoHtml, $elementor);

        $subtitulo = self::resolveSubtituloHtml($row, $parsed, $cuerpoHtml);

        if ($row->tipo === 'proyecto') {
            $blocks = WpEntradaProyectoBlocksParser::extract(
                $row->post_content ?? '',
                $elementor,
                $etiquetas,
            );
            $galeria = $blocks['galeria'];
            $videoUrl = $blocks['video_url'];
            $proyectoExtra = $blocks['proyecto_extra'];
            $cuerpoHtml = WpEntradaProyectoBlocksParser::trimTemplateSections(
                $cuerpoHtml,
                (string) $row->titulo,
            );
            $cuerpoHtml = WpEntradaProyectoBodyRecovery::appendMissingNarrativeFigures($cuerpoHtml, $elementor);
        }

        $carouselGallery = WpEntradaElementorBodyComposer::carouselGalleryPaths($elementor);
        if ($carouselGallery !== []) {
            $galeria = array_values(array_unique(array_merge($galeria, $carouselGallery)));
        }

        $cuerpoHtml = WpEntradaUploadUrlRewriter::rewriteHtml($cuerpoHtml);

        $detail = [
            'subtitulo_html' => $subtitulo,
            'hero_titulo' => $heroTitulo,
            'hero_lead_html' => $heroLeadHtml,
            'cuerpo_html' => $cuerpoHtml,
            'imagen_destacada_url' => $imageUrl,
            'featured_image' => EntradaImage::toFilename($imageUrl),
            'publish_at' => self::parseDate($row->post_date_gmt)?->toIso8601String(),
            'publishDateLabel' => self::publishDateLabelLongEs($row->post_date_gmt),
            'status' => self::mapStatus($row->post_status ?? 'publish', $row->post_date_gmt),
            'galeria' => $galeria,
            'video_url' => $videoUrl,
            'proyecto_extra' => $proyectoExtra,
        ];

        return array_merge($card, $detail);
    }

    private static function mapStatus(string $wpStatus, string $postDateGmt): string
    {
        if ($wpStatus === 'future') {
            $at = self::parseDate($postDateGmt);

            return $at !== null && $at->isFuture() ? 'scheduled' : 'published';
        }

        $at = self::parseDate($postDateGmt);
        if ($at !== null && $at->isFuture()) {
            return 'scheduled';
        }

        return 'published';
    }

    /**
     * @param  array<int, string>|string|null  $value
     * @return list<string>
     */
    private static function normalizeEtiquetas(array|string|null $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }
        if (is_string($value)) {
            $trimmed = trim($value, '{}');
            if ($trimmed === '') {
                return [];
            }

            return array_values(array_filter(array_map(
                static fn (string $p) => trim(str_replace('\\"', '"', $p), '"'),
                explode(',', $trimmed)
            )));
        }

        return array_values(array_map('strval', $value));
    }

    private static function resolveImageUrl(object $row): ?string
    {
        $file = isset($row->attached_file) ? trim((string) $row->attached_file) : '';
        if ($file !== '') {
            return 'https://artecoin.es/wp-content/uploads/'.$file;
        }

        $guid = isset($row->thumb_guid) ? trim((string) $row->thumb_guid) : '';
        if ($guid === '') {
            return null;
        }

        $relative = EntradaImage::toFilename($guid);

        return $relative !== ''
            ? 'https://artecoin.es/wp-content/uploads/'.$relative
            : $guid;
    }

    private static function resolveImageFile(object $row): string
    {
        $file = isset($row->attached_file) ? trim((string) $row->attached_file) : '';
        if ($file !== '') {
            return $file;
        }

        return EntradaImage::toFilename(self::resolveImageUrl($row));
    }

    private static function excerpt(object $row, int $max = 220): string
    {
        $fromExcerpt = self::nullableTrim($row->post_excerpt ?? null);
        if ($fromExcerpt !== null) {
            $plain = WpEntradaPlainText::fromHtmlOrText($fromExcerpt, $max);
            if ($plain !== '') {
                return $plain;
            }
        }

        return WpEntradaPlainText::leadFromPostContent(
            $row->post_content ?? null,
            (string) ($row->titulo ?? ''),
            $max,
        );
    }

    /**
     * @param  array{subtitulo_html: ?string, cuerpo_html: string}  $parsed
     */
    private static function resolveSubtituloHtml(object $row, array $parsed, string $cuerpoHtml = ''): ?string
    {
        $fromParser = $parsed['subtitulo_html'] ?? null;
        if ($fromParser !== null
            && WpEntradaPlainText::isCleanHeroSubtitle($fromParser)
            && ! WpEntradaProyectoBodyRecovery::isCorruptFilenameSoup($fromParser)) {
            return $fromParser;
        }

        $fromExcerpt = self::nullableTrim($row->post_excerpt ?? null);
        if ($fromExcerpt !== null
            && ! WpEntradaProyectoBodyRecovery::isCorruptFilenameSoup($fromExcerpt)) {
            $plain = WpEntradaPlainText::fromHtmlOrText($fromExcerpt, 300);
            if ($plain !== '') {
                return $plain;
            }
        }

        $lead = WpEntradaPlainText::leadFromPostContent(
            WpEntradaProyectoBodyRecovery::isCorruptFilenameSoup($cuerpoHtml) ? null : $cuerpoHtml,
            (string) ($row->titulo ?? ''),
            300,
        );
        if ($lead === '' && $cuerpoHtml !== '') {
            $lead = WpEntradaPlainText::leadFromPostContent($cuerpoHtml, (string) ($row->titulo ?? ''), 300);
        }

        return $lead !== '' ? $lead : null;
    }

    private static function truncate(string $raw, int $max): string
    {
        if (mb_strlen($raw) <= $max) {
            return $raw;
        }

        return mb_substr($raw, 0, $max - 1).'…';
    }

    private static function nullableTrim(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $t = trim($value);

        return $t === '' ? null : $t;
    }

    private static function dateLabelEs(?string $postDateGmt): string
    {
        $at = self::parseDate($postDateGmt);
        if ($at === null) {
            return '';
        }

        return $at->locale('es')->isoFormat('D MMM YYYY');
    }

    /** Fecha cuerpo noticia: «5 noviembre 2021» (sin «de»). */
    private static function publishDateLabelLongEs(string $postDateGmt): string
    {
        $at = self::parseDate($postDateGmt);
        if ($at === null) {
            return '';
        }
        $at = $at->locale('es');

        return trim($at->day.' '.$at->isoFormat('MMMM').' '.$at->year);
    }

    /**
     * @param  array{hero_titulo?: ?string, hero_lead_html?: ?string}  $parsed
     * @return array{0: ?string, 1: ?string}
     */
    private static function resolveNoticiaHeroFields(object $row, array $parsed): array
    {
        if (($row->tipo ?? '') !== 'noticia') {
            return [null, null];
        }

        $preambleH2 = self::nullableTrim($parsed['hero_titulo'] ?? null);
        if ($preambleH2 !== null) {
            return [
                $preambleH2,
                self::nullableTrim($parsed['hero_lead_html'] ?? null),
            ];
        }

        return [self::nullableTrim((string) ($row->titulo ?? '')), null];
    }

    private static function parseDate(?string $postDateGmt): ?CarbonInterface
    {
        if ($postDateGmt === null || trim($postDateGmt) === '') {
            return null;
        }

        try {
            return Carbon::parse($postDateGmt);
        } catch (\Throwable) {
            return null;
        }
    }
}