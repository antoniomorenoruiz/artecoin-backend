<?php

namespace App\Support;

/**
 * Contrato noticia (preámbulo = HTML antes de `[acn_articulo]`):
 * - hero_titulo: primer h2 del preámbulo; Presenter usa post_title si falta.
 * - hero_lead_html: solo el p inmediatamente tras ese h2; nunca párrafos del cuerpo.
 * - cuerpo_html: artículo tras el preámbulo, sin widgets WP ni shortcodes.
 */
final class WpEntradaArticleParser
{
    /**
     * @return array{
     *     subtitulo_html: ?string,
     *     cuerpo_html: string,
     *     hero_titulo: ?string,
     *     hero_lead_html: ?string
     * }
     */
    public static function parse(?string $raw, string $postTitle): array
    {
        if ($raw === null || trim($raw) === '') {
            return [
                'subtitulo_html' => null,
                'cuerpo_html' => '',
                'hero_titulo' => null,
                'hero_lead_html' => null,
            ];
        }

        $html = self::trimFooter($raw);
        [$preamble, $article] = self::splitPreamble($html);

        $hero = self::heroBlocksFromPreamble($preamble);
        $subtitulo = self::heroSubtitleFromPreamble($preamble);
        $body = self::cleanArticleHtml($article, $postTitle);

        if ($subtitulo === null) {
            $subtitulo = self::heroSubtitleFromPreamble($html);
        }
        if ($hero['hero_titulo'] === null) {
            $hero['hero_lead_html'] = null;
        }
        if ($body === '' && $preamble === '') {
            $body = self::cleanArticleHtml($html, $postTitle);
        }

        return [
            'subtitulo_html' => $subtitulo,
            'cuerpo_html' => $body,
            'hero_titulo' => $hero['hero_titulo'],
            'hero_lead_html' => $hero['hero_lead_html'],
        ];
    }

    private static function trimFooter(string $html): string
    {
        $markers = [
            '<p style="text-align: center;">Más noticias</p>',
            '<p style="text-align: center;">Habla con nosotros</p>',
            '[artecoin_actualidad',
            'Nuestro compromiso con la calidad',
        ];
        $cutAt = null;
        foreach ($markers as $marker) {
            $pos = mb_stripos($html, $marker);
            if ($pos !== false && ($cutAt === null || $pos < $cutAt)) {
                $cutAt = $pos;
            }
        }

        return $cutAt === null ? $html : mb_substr($html, 0, $cutAt);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private static function splitPreamble(string $html): array
    {
        if (preg_match('/\[acn_articulo\]/i', $html, $m, PREG_OFFSET_CAPTURE)) {
            $pos = $m[0][1];

            return [
                mb_substr($html, 0, $pos),
                mb_substr($html, $pos + mb_strlen($m[0][0])),
            ];
        }

        return ['', $html];
    }

    /**
     * @return array{hero_titulo: ?string, hero_lead_html: ?string}
     */
    private static function heroBlocksFromPreamble(string $preamble): array
    {
        $heroTitulo = null;
        $heroLeadHtml = null;

        if (preg_match('/<h2[^>]*>(.*?)<\/h2>/is', $preamble, $hm)) {
            $plain = WpEntradaPlainText::toPlain(trim($hm[1]));
            $heroTitulo = $plain !== '' ? $plain : null;
        }

        if ($heroTitulo !== null && preg_match('/<h2[^>]*>.*?<\/h2>\s*<p[^>]*>(.*?)<\/p>/is', $preamble, $pm)) {
            $heroLeadHtml = self::sanitizeHeroLeadInner(trim($pm[1]));
        }

        return [
            'hero_titulo' => $heroTitulo,
            'hero_lead_html' => $heroLeadHtml,
        ];
    }

    private static function sanitizeHeroLeadInner(string $inner): ?string
    {
        $safe = strip_tags($inner, '<strong><em><br>');
        $safe = trim($safe);

        return $safe === '' ? null : $safe;
    }

    private static function heroSubtitleFromPreamble(string $preamble): ?string
    {
        if (! preg_match('/<h2[^>]*>(.*?)<\/h2>/is', $preamble, $m)) {
            return null;
        }
        $inner = trim($m[1]);
        if ($inner === '') {
            return null;
        }

        $plain = html_entity_decode(strip_tags($inner), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $parts = preg_split('/\s*·\s*/u', $plain, 2);
        if ($parts !== false && count($parts) === 2) {
            $left = trim($parts[0]);
            $right = trim($parts[1]);
            if ($left !== '' && $right !== '') {
                return sprintf(
                    '%s · <span style="color:#00E0D6">%s</span>',
                    htmlspecialchars($left, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                    htmlspecialchars($right, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                );
            }
        }

        $plainOnly = WpEntradaPlainText::toPlain($inner);

        return $plainOnly !== '' ? $plainOnly : null;
    }

    private static function cleanArticleHtml(string $article, string $postTitle): string
    {
        $html = $article;
        $html = preg_replace('/<!--\s*WIDGET HTML.*?<\/style>\s*/is', '', $html) ?? $html;
        $html = preg_replace('/\s*Compartir\s*<!--\s*WhatsApp\s*-->.*?¡Copiado!\s*/is', '', $html) ?? $html;
        $html = preg_replace('/\[acn_articulo\]/i', '', $html) ?? $html;
        $html = preg_replace('/\[[^\]]+\]/', '', $html) ?? $html;

        $titlePlain = html_entity_decode(trim(strip_tags($postTitle)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ($titlePlain !== '' && preg_match('/^\s*<h2[^>]*>.*?<\/h2>\s*/is', $html, $hm)) {
            $h2Plain = html_entity_decode(trim(strip_tags($hm[0])), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (mb_strtolower($h2Plain) === mb_strtolower($titlePlain)) {
                $html = (string) preg_replace('/^\s*<h2[^>]*>.*?<\/h2>\s*/is', '', $html, 1);
            }
        }

        $html = self::stripEmbeddedContactCtas($html);

        return trim($html);
    }

    private static function stripEmbeddedContactCtas(string $html): string
    {
        $patterns = [
            '/<p[^>]*>\s*<a\b[^>]*\bescontacto\b[^>]*>[\s\S]*?<\/a>\s*<\/p>/iu',
            '/<div[^>]*>\s*<a\b[^>]*\bescontacto\b[^>]*>[\s\S]*?<\/a>\s*<\/div>/iu',
            '/<a\b[^>]*class="[^"]*elementor-button[^"]*"[^>]*\bescontacto\b[^>]*>[\s\S]*?<\/a>/iu',
            '/<a\b[^>]*\bescontacto\b[^>]*>\s*Cont[aá]ctanos\s*<\/a>/iu',
        ];
        foreach ($patterns as $pattern) {
            $html = (string) preg_replace($pattern, '', $html);
        }

        return $html;
    }
}