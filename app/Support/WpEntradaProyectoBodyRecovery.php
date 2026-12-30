<?php

namespace App\Support;

use App\Support\EntradaImage;

/**
 * Recupera el relato cuando post_content quedó reducido a nombres de archivo de galería (p. ej. TEMBLEQUE_9…).
 */
final class WpEntradaProyectoBodyRecovery
{
    public static function isCorruptFilenameSoup(?string $html): bool
    {
        if ($html === null || trim($html) === '') {
            return false;
        }
        if (preg_match('/<p\b|<ul\b|<blockquote\b/i', $html)) {
            $plain = trim(WpEntradaPlainText::toPlain($html));
            if (preg_match('/\.\s+[A-ZÁÉÍÓÚÑ]/u', $plain) || mb_strlen($plain) > 400) {
                return false;
            }
        }
        $plain = trim(WpEntradaPlainText::toPlain($html));
        if (mb_strlen($plain) < 24) {
            return false;
        }
        $compact = (string) preg_replace('/\s+/u', '', $plain);
        if (preg_match('/^[A-Z0-9ÁÉÍÓÚÑ_\-]+$/iu', $compact)
            && preg_match_all('/_\d+/u', $compact, $m) >= 2) {
            return true;
        }
        if (preg_match_all('/\b[A-Z][A-Z0-9]*_\d+\b/u', $plain, $tokens) >= 2) {
            $rest = (string) preg_replace('/\b[A-Z][A-Z0-9]*_\d+\b/u', '', $plain);
            $rest = (string) preg_replace('/\s+/u', '', $rest);

            return $rest === '';
        }

        return false;
    }

    public static function narrativeHtmlFromElementor(?string $elementorJson): string
    {
        if ($elementorJson === null || trim($elementorJson) === '') {
            return '';
        }
        $decoded = json_decode($elementorJson, true);
        if (! is_array($decoded)) {
            return '';
        }
        $parts = [];
        self::collectNarrativeParts($decoded, $parts);

        return trim(implode("\n", $parts));
    }

    /**
     * @param  array<int, mixed>  $nodes
     * @param  list<string>  $parts
     */
    private static function collectNarrativeParts(array $nodes, array &$parts): void
    {
        foreach ($nodes as $node) {
            if (! is_array($node)) {
                continue;
            }
            $widget = $node['widgetType'] ?? '';
            $settings = $node['settings'] ?? [];
            if ($widget === 'text-editor' && is_string($settings['editor'] ?? null)) {
                $editor = trim($settings['editor']);
                if (self::isSubstantiveNarrativeHtml($editor)) {
                    $parts[] = $editor;
                }
            }
            if ($widget === 'image') {
                $figure = self::figureFromImageWidget($settings);
                if ($figure !== '') {
                    $parts[] = $figure;
                }
            }
            if (isset($node['elements']) && is_array($node['elements'])) {
                self::collectNarrativeParts($node['elements'], $parts);
            }
        }
    }

    private static function isSubstantiveNarrativeHtml(string $html): bool
    {
        $plain = trim(WpEntradaPlainText::toPlain($html));
        if (mb_strlen($plain) < 55) {
            return false;
        }
        if (preg_match('/^(Hitos del proyecto|Cifras destacadas|Galería|Las imágenes|T\/año|DUS\s*\d)/iu', $plain)) {
            return false;
        }
        if (self::isCorruptFilenameSoup($html)) {
            return false;
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private static function figureFromImageWidget(array $settings): string
    {
        $image = $settings['image'] ?? null;
        $url = is_array($image) && is_string($image['url'] ?? null) ? $image['url'] : '';
        if ($url === '' || str_contains($url, 'logoArtecoin-blanco')
            || str_contains($url, 'REDUCCION_CONSUMO') || str_contains($url, 'FLECHA_P')) {
            return '';
        }
        $rel = EntradaImage::toFilename($url);
        if ($rel === '') {
            return '';
        }
        $src = htmlspecialchars('https://artecoin.es/wp-content/uploads/'.$rel, ENT_QUOTES, 'UTF-8');

        return '<figure class="entrada-wp-figure"><img src="'.$src.'" alt="" loading="lazy" /></figure>';
    }

    /**
     * Añade figuras de widgets image de Elementor que no están ya en el HTML (cuando compose no recorre el árbol).
     */
    public static function appendMissingNarrativeFigures(string $html, ?string $elementorJson): string
    {
        $urls = WpEntradaElementorBodyComposer::narrativeContentImageUrls($elementorJson);
        if ($urls === []) {
            return $html;
        }
        $extra = [];
        foreach ($urls as $url) {
            $rel = EntradaImage::toFilename($url);
            if ($rel === '') {
                continue;
            }
            $base = basename(str_replace('\\', '/', $rel));
            if ($base !== '' && preg_match('/\bsrc=["\'][^"\']*' . preg_quote($base, '/') . '[^"\']*["\']/i', $html)) {
                continue;
            }
            if ($rel !== '' && preg_match('/\bsrc=["\'][^"\']*' . preg_quote($rel, '/') . '[^"\']*["\']/i', $html)) {
                continue;
            }
            $figure = self::figureFromImageWidget(['image' => ['url' => $url]]);
            if ($figure !== '') {
                $extra[] = $figure;
            }
        }

        return $extra === [] ? $html : trim($html."\n".implode("\n", $extra));
    }
}