<?php

namespace App\Support;

/**
 * Barrido automático de parity ficha proyecto (API presenter vs Elementor/post_content).
 */
final class WpEntradaProyectoParityAuditor
{
    /** wp_post_id => motivo (contenido WP irreparable sin re-edición en WordPress). */
    private const IRREPARABLE_WP = [
        2727 => 'post_content solo nombres de archivo; Elementor sin textos exportables (revisar en WP).',
        2671 => 'caja % PEMIS: icono REDUCCION y porcentaje en widgets no contiguos (plantilla legacy); relato OK.',
    ];
    /**
     * @param  object  $row  fila WpEntradaReader
     * @return array{wpId: int, estado: string, problems: list<string>}
     */
    public static function auditRow(object $row): array
    {
        $wpId = (int) $row->wp_post_id;
        if (isset(self::IRREPARABLE_WP[$wpId])) {
            return [
                'wpId' => $wpId,
                'titulo' => (string) ($row->titulo ?? ''),
                'estado' => 'WARN',
                'problems' => ['wp_irreparable:'.self::IRREPARABLE_WP[$wpId]],
            ];
        }
        $detail = WpEntradaPresenter::toDetail($row);
        $problems = [];
        $cuerpo = (string) ($detail['cuerpo_html'] ?? '');
        $raw = (string) ($row->post_content ?? '');
        $elementor = WpPostMeta::elementorData($wpId);

        if (($detail['imagen'] ?? '') === '' && ($detail['imageFile'] ?? '') === '') {
            $problems[] = 'hero_image_missing';
        }

        $plainLen = mb_strlen(trim(strip_tags($cuerpo)));
        if ($plainLen < 120) {
            if (WpEntradaProyectoBodyRecovery::isCorruptFilenameSoup($raw) && $plainLen > 0) {
                $problems[] = 'cuerpo_wp_corrupt_partial';
            } else {
                $problems[] = 'cuerpo_too_short';
            }
        }

        if (WpEntradaProyectoBodyRecovery::isCorruptFilenameSoup($cuerpo)) {
            $problems[] = 'cuerpo_corrupt_soup';
        } elseif (WpEntradaProyectoBodyRecovery::isCorruptFilenameSoup($raw)
            && $plainLen < 80) {
            $problems[] = 'raw_corrupt_unrecovered';
        }

        if (preg_match('/decimal-counter|T\/año|Éxito metodológico|emisiones de CO2 evitadas/iu', mb_substr($cuerpo, 0, 1200))) {
            $problems[] = 'kpi_widget_in_body';
        }

        $figures = $detail['proyecto_extra']['figures'] ?? [];
        if (is_string($raw) && str_contains($raw, 'Cifras destacadas') && count($figures) < 2) {
            $problems[] = 'figures_incomplete';
        }

        $hasVideoInRaw = (bool) preg_match('#youtube\.com|youtu\.be/#i', $raw);
        if ($hasVideoInRaw && empty($detail['video_url'])) {
            $problems[] = 'video_url_missing';
        }

        $galeria = $detail['galeria'] ?? [];
        $carousel = WpEntradaElementorBodyComposer::carouselGalleryPaths($elementor);
        if ($carousel !== [] && count($galeria) < count($carousel)) {
            $problems[] = 'carousel_gallery_incomplete';
        }

        if (is_string($elementor) && str_contains($elementor, 'REDUCCION_CONSUMO')
            && ! str_contains($cuerpo, 'elementor-stat')) {
            $problems[] = 'stat_embed_missing';
        }

        $elUrls = WpEntradaElementorBodyComposer::narrativeContentImageUrls($elementor);
        $present = self::urlsPresentInOutput($cuerpo, $galeria, (string) ($detail['imagen'] ?? ''), $figures);
        foreach ($elUrls as $url) {
            if (self::isDecorativeElementorUrl($url)) {
                continue;
            }
            if (! self::urlCovered($url, $present)) {
                $problems[] = 'elementor_image_missing:'.EntradaImage::toFilename($url);
            }
        }

        $estado = 'OK';
        if ($problems !== []) {
            $failMarkers = ['cuerpo_corrupt_soup', 'cuerpo_too_short', 'raw_corrupt_unrecovered', 'hero_', 'stat_embed', 'carousel_gallery', 'elementor_image_missing', 'video_url_missing', 'figures_incomplete'];
            foreach ($problems as $p) {
                foreach ($failMarkers as $m) {
                    if (str_starts_with($p, $m)) {
                        $estado = 'FAIL';
                        break 2;
                    }
                }
            }
            if ($estado !== 'FAIL') {
                $estado = 'WARN';
            }
        }

        return [
            'wpId' => $wpId,
            'titulo' => (string) ($row->titulo ?? ''),
            'estado' => $estado,
            'problems' => $problems,
        ];
    }

    /**
     * @param  list<string>  $galeria
     * @return list<string>
     */
    /**
     * @param  list<string>  $galeria
     * @param  list<array<string, mixed>>|mixed  $figures
     * @return list<string>
     */
    private static function urlsPresentInOutput(string $cuerpo, array $galeria, string $hero, mixed $figures = []): array
    {
        $urls = [];
        if (preg_match_all('/(?:src|href)=["\']([^"\']+)/i', $cuerpo, $m)) {
            $urls = array_merge($urls, $m[1]);
        }
        foreach ($galeria as $path) {
            $urls[] = $path;
            $urls[] = 'https://artecoin.es/wp-content/uploads/'.$path;
        }
        if ($hero !== '') {
            $urls[] = $hero;
            $urls[] = 'https://artecoin.es/wp-content/uploads/'.$hero;
        }
        if (is_array($figures)) {
            foreach ($figures as $fig) {
                if (! is_array($fig)) {
                    continue;
                }
                foreach (['image', 'imageFile', 'src'] as $key) {
                    if (is_string($fig[$key] ?? null) && $fig[$key] !== '') {
                        $urls[] = $fig[$key];
                    }
                }
            }
        }

        return $urls;
    }

    private static function isDecorativeElementorUrl(string $url): bool
    {
        return str_contains($url, 'logoArtecoin-blanco')
            || str_contains($url, 'REDUCCION_CONSUMO')
            || str_contains($url, 'FLECHA_P');
    }

    /**
     * @param  list<string>  $present
     */
    private static function urlCovered(string $url, array $present): bool
    {
        $rel = EntradaImage::toFilename($url);
        if ($rel === '') {
            return true;
        }
        $base = basename(str_replace('\\', '/', $rel));
        foreach ($present as $p) {
            $pr = EntradaImage::toFilename($p) ?: $p;
            if ($pr === $rel || str_contains($pr, $base) || str_contains($rel, basename($pr))) {
                return true;
            }
        }

        return false;
    }
}