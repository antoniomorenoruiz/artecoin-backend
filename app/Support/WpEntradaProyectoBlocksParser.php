<?php

namespace App\Support;

/**
 * Extrae franja KPI, cifras, galería y vídeo de entradas proyecto Elementor.
 * Los contadores en post_content llegan renderizados como «0»; se resuelven desde
 * widgets HTML (data-end) y hfe-counter en _elementor_data cuando hace falta.
 */
final class WpEntradaProyectoBlocksParser
{
    /**
     * @param  list<string>  $etiquetas
     * @return array{
     *     galeria: list<string>,
     *     video_url: ?string,
     *     proyecto_extra: array<string, mixed>
     * }
     */
    public static function extract(?string $rawPostContent, ?string $elementorJson, array $etiquetas): array
    {
        $html = $rawPostContent ?? '';
        $elementorHtml = self::collectElementorHtml($elementorJson);
        $hfeCounters = self::collectHfeCounters($elementorJson);

        $kpiCo2 = self::decimalCounterByContext($html, $elementorHtml, ['T/año', 'CO2 evitadas', 'emisiones']);
        if ($kpiCo2 === null) {
            $kpiCo2 = self::co2FromNarrative($html);
        }

        $kpiExito = self::hfeCounterValue($hfeCounters, 'Éxito metodológico');
        if ($kpiExito === null) {
            $kpiExito = '100';
        }
        $kpiExitoPct = self::formatPercentSuffix($kpiExito);

        $programPill = self::programPillFromHtml($html) ?? WpEntradaClassification::programPill($etiquetas);

        $figures = self::buildFigures($html, $elementorHtml, $hfeCounters);

        return [
            'galeria' => self::galleryPaths($html),
            'video_url' => self::videoUrl($html),
            'proyecto_extra' => array_filter([
                'programPill' => $programPill,
                'kpiCo2' => $kpiCo2,
                'kpiEmisiones' => $kpiCo2,
                'kpiExitoPct' => $kpiExitoPct,
                'figures' => $figures !== [] ? $figures : null,
            ], static fn ($v) => $v !== null && $v !== ''),
        ];
    }

    public static function trimTemplateSections(string $articleHtml, string $postTitle): string
    {
        $html = $articleHtml;
        $html = self::stripLeadingProyectoWidgets($html, $postTitle);
        $html = self::stripFromMarker($html, 'Hitos del proyecto');
        $html = self::stripFromMarker($html, 'Cifras destacadas');
        $html = self::stripFromMarker($html, 'Las imágenes del proyecto');
        $html = self::stripFromMarker($html, 'El vídeo con el resultado');
        $html = self::stripFromMarker($html, 'El proyecto, desde el aire');
        $html = self::stripFromMarker($html, 'Más proyectos');
        $html = self::stripFromMarker($html, 'Sigue explorando');
        $html = self::stripTrailingProyectoWidgets($html);
        $html = self::stripLeadingProyectoWidgets($html, $postTitle);

        return trim($html);
    }

    /**
     * @return list<string>
     */
    private static function collectElementorHtml(?string $elementorJson): array
    {
        if ($elementorJson === null || trim($elementorJson) === '') {
            return [];
        }
        $decoded = json_decode($elementorJson, true);
        if (! is_array($decoded)) {
            return [];
        }
        $chunks = [];
        self::walkElementor($decoded, $chunks);

        return $chunks;
    }

    /**
     * @param  array<int, mixed>  $nodes
     * @param  list<string>  $htmlChunks
     */
    private static function walkElementor(array $nodes, array &$htmlChunks): void
    {
        foreach ($nodes as $node) {
            if (! is_array($node)) {
                continue;
            }
            $settings = $node['settings'] ?? [];
            if (isset($settings['html']) && is_string($settings['html'])) {
                $htmlChunks[] = $settings['html'];
            }
            if (isset($node['elements']) && is_array($node['elements'])) {
                self::walkElementor($node['elements'], $htmlChunks);
            }
        }
    }

    /**
     * @return list<array{title: string, end: ?float, suffix: string}>
     */
    private static function collectHfeCounters(?string $elementorJson): array
    {
        if ($elementorJson === null || trim($elementorJson) === '') {
            return [];
        }
        $decoded = json_decode($elementorJson, true);
        if (! is_array($decoded)) {
            return [];
        }
        $out = [];
        self::walkHfeCounters($decoded, $out);

        return $out;
    }

    /**
     * @param  array<int, mixed>  $nodes
     * @param  list<array{title: string, end: ?float, suffix: string}>  $out
     */
    private static function walkHfeCounters(array $nodes, array &$out): void
    {
        foreach ($nodes as $node) {
            if (! is_array($node)) {
                continue;
            }
            if (($node['widgetType'] ?? '') === 'hfe-counter') {
                $settings = $node['settings'] ?? [];
                $title = is_string($settings['title'] ?? null) ? trim($settings['title']) : '';
                $end = isset($settings['end_number']) ? (float) $settings['end_number'] : null;
                $suffix = is_string($settings['suffix'] ?? null) ? trim($settings['suffix']) : '';
                if ($title !== '') {
                    $out[] = ['title' => $title, 'end' => $end, 'suffix' => $suffix];
                }
            }
            if (isset($node['elements']) && is_array($node['elements'])) {
                self::walkHfeCounters($node['elements'], $out);
            }
        }
    }

    /**
     * @param  list<string>  $elementorHtml
     * @param  list<string>  $needles
     */
    private static function decimalCounterByContext(string $postHtml, array $elementorHtml, array $needles): ?string
    {
        foreach (array_merge([$postHtml], $elementorHtml) as $chunk) {
            if (! preg_match_all(
                '/class="decimal-counter"[^>]*data-end="([^"]+)"[^>]*>([\s\S]{0,1200})/i',
                $chunk,
                $matches,
                PREG_SET_ORDER
            )) {
                continue;
            }
            foreach ($matches as $m) {
                $context = $m[2];
                foreach ($needles as $needle) {
                    if (mb_stripos($context, $needle) !== false) {
                        $decimals = 2;
                        if (preg_match('/data-decimals="(\d+)"/i', $m[0], $dm)) {
                            $decimals = (int) $dm[1];
                        }

                        return self::formatDecimalEs((float) $m[1], $decimals);
                    }
                }
            }
        }

        return null;
    }

    private static function co2FromNarrative(string $html): ?string
    {
        $plain = WpEntradaPlainText::fromHtmlOrText($html, 50000);
        if (preg_match('/(\d+[.,]\d+)\s*toneladas?\s+de\s+CO(?:₂|2)?/ui', $plain, $m)) {
            return str_replace('.', ',', $m[1]);
        }

        return null;
    }

    /**
     * @param  list<array{title: string, end: ?float, suffix: string}>  $counters
     */
    private static function hfeCounterValue(array $counters, string $title): ?string
    {
        foreach ($counters as $c) {
            if (mb_strtolower($c['title']) === mb_strtolower($title) && $c['end'] !== null) {
                return self::formatIntegerEs($c['end']);
            }
        }

        return null;
    }

    private static function formatPercentSuffix(string $value): string
    {
        $t = trim($value);
        if ($t === '') {
            return '';
        }

        return str_contains($t, '%') ? $t : $t.' %';
    }

    private static function programPillFromHtml(string $html): ?string
    {
        if (preg_match('/<p>\s*(DUS\s*[\d.]+\s*)\s*<\/p>/i', $html, $m)) {
            return trim(strip_tags($m[1]));
        }
        if (preg_match('/<p>\s*(DUS\s*5000)\s*<\/p>/i', $html, $m)) {
            return trim($m[1]);
        }

        return null;
    }

    /**
     * @param  list<array{title: string, end: ?float, suffix: string}>  $hfeCounters
     * @return list<array{label: string, value: string, suffix?: string, headline?: string, subline?: string}>
     */
    private static function buildFigures(string $html, array $elementorHtml, array $hfeCounters): array
    {
        $section = self::cifrasSectionHtml($html);
        $metaSlots = self::cifrasCardMetaFromSection($section);

        $luminarias = self::hfeCounterValue($hfeCounters, 'Luminarias');
        $ahorro = self::decimalCounterAhorro($html, $elementorHtml, $section);
        if ($ahorro === null) {
            $plain = WpEntradaPlainText::fromHtmlOrText($html, 50000);
            $ahorroPatterns = [
                '/ahorro del\s+(\d+[.,]\d+)\s*%/iu',
                '/reducción del\s+(\d+[.,]\d+)\s*%/iu',
                '/consumo eléctrico en[^.]{0,80}?(\d+[.,]\d+)\s*%/iu',
                '/(\d+[.,]\d+)\s*%\s*de ahorro/iu',
            ];
            foreach ($ahorroPatterns as $pattern) {
                if (preg_match($pattern, $plain, $m)) {
                    $ahorro = str_replace('.', ',', $m[1]);
                    break;
                }
            }
        }

        $eurosEnd = null;
        foreach ($hfeCounters as $c) {
            if (mb_strtolower($c['title']) === 'euros' && $c['end'] !== null) {
                $eurosEnd = $c['end'];
                break;
            }
        }

        $eurosValue = null;
        if ($eurosEnd !== null) {
            $eurosValue = self::formatMoneyEs($eurosEnd);
        } else {
            $plain = WpEntradaPlainText::fromHtmlOrText($html, 50000);
            if (preg_match('/ayuda de\s+([\d.,]+)\s*€/iu', $plain, $m)) {
                $eurosValue = trim($m[1]);
            }
        }

        $parts = [];
        if ($luminarias !== null) {
            $parts[] = ['label' => 'luminarias renovadas', 'value' => $luminarias];
        }
        if ($ahorro !== null) {
            $parts[] = ['label' => 'ahorro de consumo', 'value' => $ahorro, 'suffix' => '%'];
        }
        if ($eurosValue !== null) {
            $parts[] = ['label' => 'ayuda propuesta', 'value' => $eurosValue, 'suffix' => '€'];
        }

        $figures = [];
        foreach ($parts as $part) {
            $fig = $part;
            $meta = self::figureMetaForPart($metaSlots, $part);
            if ($meta !== null) {
                $fig['headline'] = $meta['headline'];
                $fig['subline'] = $meta['subline'];
            }
            $figures[] = $fig;
        }

        return $figures;
    }

    /**
     * @param  list<array{headline: string, subline: string}>  $slots
     * @param  array{label: string, value: string, suffix?: string}  $part
     * @return array{headline: string, subline: string}|null
     */
    private static function figureMetaForPart(array $slots, array $part): ?array
    {
        $label = mb_strtolower($part['label']);
        foreach ($slots as $slot) {
            $blob = mb_strtolower($slot['headline'].' '.$slot['subline']);
            if (str_contains($label, 'luminaria') && str_contains($blob, 'luminaria')) {
                return $slot;
            }
            if (str_contains($label, 'ahorro') && (str_contains($blob, 'ahorro') || str_contains($blob, '%'))) {
                return $slot;
            }
            if ((str_contains($label, 'ayuda') || str_contains($label, 'euro'))
                && (str_contains($blob, 'ayuda') || str_contains($blob, 'euro'))) {
                return $slot;
            }
        }

        return null;
    }

    private static function cifrasSectionHtml(string $html): string
    {
        if (preg_match(
            '/<h2[^>]*>\s*Cifras destacadas\s*<\/h2>([\s\S]*?)(?:<h2[^>]*>\s*Las imágenes del proyecto|<p[^>]*>\s*Galería\s*<\/p>)/iu',
            $html,
            $m
        )) {
            return $m[1];
        }

        return '';
    }

    /**
     * @return list<array{headline: string, subline: string}>
     */
    private static function cifrasCardMetaFromSection(string $section): array
    {
        if ($section === '') {
            return [];
        }

        $out = [];

        if (preg_match_all(
            '/<p[^>]*>\s*([^<]+?)\s*<\/p>\s*<h5>\s*([^<]+?)\s*<\/h5>/iu',
            $section,
            $pairs,
            PREG_SET_ORDER
        )) {
            foreach ($pairs as $p) {
                $headline = trim(WpEntradaPlainText::toPlain($p[1]));
                $subline = trim(WpEntradaPlainText::toPlain($p[2]));
                if ($headline === '' || $subline === '') {
                    continue;
                }
                if (preg_match('/^galería$/iu', $headline)) {
                    continue;
                }
                $out[] = ['headline' => $headline, 'subline' => $subline];
            }
        }

        $hasAhorroHead = preg_match('/<p[^>]*>\s*Ahorro de consumo\s*<\/p>/iu', $section) === 1;
        if ($hasAhorroHead) {
            $subline = '% de ahorro';
            if (preg_match('/<p[^>]*>\s*([^<]*%?\s*ahorro[^<]*)\s*<\/p>/iu', $section, $sm)) {
                $subline = trim(WpEntradaPlainText::toPlain($sm[1]));
            }
            $out[] = ['headline' => 'Ahorro de consumo', 'subline' => $subline];
        }

        $reordered = [];
        foreach ($out as $slot) {
            if (preg_match('/ayuda\s+propuesta/i', $slot['headline']) && preg_match('/^euros$/i', $slot['subline'])) {
                continue;
            }
            $reordered[] = $slot;
        }
        foreach ($out as $slot) {
            if (preg_match('/ayuda\s+propuesta/i', $slot['headline']) && preg_match('/^euros$/i', $slot['subline'])) {
                $reordered[] = $slot;
            }
        }

        return $reordered !== [] ? $reordered : $out;
    }

    /**
     * @param  list<string>  $elementorHtml
     */
    private static function decimalCounterAhorro(string $postHtml, array $elementorHtml, string $cifrasSection): ?string
    {
        $chunks = $elementorHtml;
        if ($cifrasSection !== '') {
            $chunks[] = $cifrasSection;
        }
        $chunks[] = $postHtml;

        $figureNeedles = ['% ahorro', '% de ahorro', 'de ahorro', 'ahorro de consumo'];
        $kpiNeedles = ['t/año', 'co2 evitadas', 'emisiones'];

        foreach ($chunks as $chunk) {
            if (! preg_match_all(
                '/class="decimal-counter"[^>]*data-end="([^"]+)"[^>]*>([\s\S]{0,1600})/i',
                $chunk,
                $matches,
                PREG_SET_ORDER
            )) {
                continue;
            }
            foreach ($matches as $m) {
                $contextLower = mb_strtolower($m[2].$m[0]);
                foreach ($kpiNeedles as $kpi) {
                    if (str_contains($contextLower, $kpi)) {
                        continue 2;
                    }
                }
                $matchedFigure = false;
                foreach ($figureNeedles as $needle) {
                    if (mb_stripos($m[2], $needle) !== false) {
                        $matchedFigure = true;
                        break;
                    }
                }
                if (! $matchedFigure) {
                    continue;
                }
                $decimals = 2;
                if (preg_match('/data-decimals="(\d+)"/i', $m[0], $dm)) {
                    $decimals = (int) $dm[1];
                }

                return self::formatDecimalEs((float) $m[1], $decimals);
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private static function galleryPaths(string $html): array
    {
        if (! preg_match('/<h2[^>]*>\s*Las imágenes del proyecto\s*<\/h2>([\s\S]*?)(?:<p[^>]*>\s*El vídeo|<h2[^>]*>\s*El proyecto|$)/iu', $html, $m)) {
            return [];
        }
        $section = $m[1];
        $urls = [];
        if (preg_match_all('/<a\b[^>]*href="(https?:\/\/[^"]+wp-content\/uploads\/[^"]+)"[^>]*>/i', $section, $links)) {
            foreach ($links[1] as $url) {
                if (! preg_match('/-\d+x\d+\.(jpe?g|png|webp)$/i', $url)) {
                    $urls[] = $url;
                }
            }
        }
        if ($urls === [] && preg_match_all('/<img[^>]+src="(https?:\/\/[^"]+wp-content\/uploads\/[^"]+)"/i', $section, $imgs)) {
            foreach ($imgs[1] as $url) {
                $urls[] = preg_replace('/-\d+x\d+(\.(jpe?g|png|webp))$/i', '$1', $url) ?? $url;
            }
        }

        $paths = [];
        foreach (array_values(array_unique($urls)) as $url) {
            $rel = EntradaImage::toFilename($url);
            if ($rel !== '') {
                $paths[] = $rel;
            }
        }

        return $paths;
    }

    private static function videoUrl(string $html): ?string
    {
        if (preg_match(
            '#(?:https?://)?(?:www\.)?(?:youtube\.com/watch\?v=|youtu\.be/|youtube\.com/embed/)([a-zA-Z0-9_-]{11})#i',
            $html,
            $m
        )) {
            return 'https://www.youtube.com/watch?v='.$m[1];
        }
        if (preg_match('#(?:https?://)?(?:www\.)?vimeo\.com/(\d+)#i', $html, $m)) {
            return 'https://vimeo.com/'.$m[1];
        }

        return null;
    }

    /**
     * Quita del inicio del relato widgets Elementor ya representados en la franja KPI / plantilla.
     */
    private static function stripLeadingProyectoWidgets(string $html, string $postTitle): string
    {
        $out = trim($html);
        for ($pass = 0; $pass < 24; $pass++) {
            $before = $out;
            $out = (string) preg_replace('/^\s*<!--[\s\S]*?-->\s*/', '', $out);
            $out = (string) preg_replace('/^\s*<script\b[\s\S]*?<\/script>\s*/iu', '', $out);
            $out = (string) preg_replace('/^\s*<style\b[\s\S]*?<\/style>\s*/iu', '', $out);
            $out = (string) preg_replace('/^\s*(?:<br\s*\/?>\s*)+/iu', '', $out);
            $out = (string) preg_replace('/^\s*0\s*(?:%?\s*)?/u', '', $out);
            $out = (string) preg_replace(
                '/^<div[^>]*>[\s\S]*?class="[^"]*decimal-counter[\s\S]*?<\/div>\s*/iu',
                '',
                $out,
            );
            if (preg_match('/^<p[^>]*>.*?<\/p>\s*/is', $out, $pMatch)
                && self::isKpiWidgetParagraph($pMatch[0])) {
                $out = (string) preg_replace('/^<p[^>]*>.*?<\/p>\s*/is', '', $out, 1);
            }
            $out = (string) preg_replace(
                '/^<h5[^>]*>[\s\S]*?Éxito metodológico[\s\S]*?<\/h5>\s*/iu',
                '',
                $out,
            );
            $out = (string) preg_replace('/^\s*%\s*/u', '', $out);
            $out = (string) preg_replace('/^<p>\s*DUS\s*[\d.\s]+\s*<\/p>\s*/iu', '', $out);
            $out = (string) preg_replace('/^<p>\s*Programa\s*<\/p>\s*/iu', '', $out);
            $out = (string) preg_replace('/^<p>\s*PEMIS\s+LUMEN\s*<\/p>\s*/iu', '', $out);
            $out = self::stripLeadingDuplicateProjectHeading($out, $postTitle);
            $out = trim($out);
            if ($out === $before) {
                break;
            }
        }

        return $out;
    }

    private static function stripLeadingDuplicateProjectHeading(string $html, string $postTitle): string
    {
        if (! preg_match('/^\s*(<h[23][^>]*>.*?<\/h[23]>)\s*/is', $html, $m)) {
            return $html;
        }
        $headingPlain = WpEntradaPlainText::toPlain($m[1]);
        if (! self::isDuplicateProjectTitle($headingPlain, $postTitle)) {
            return $html;
        }

        return (string) preg_replace('/^\s*<h[23][^>]*>.*?<\/h[23]>\s*/is', '', $html, 1);
    }

    private static function isKpiWidgetParagraph(string $paragraphHtml): bool
    {
        $plain = trim(WpEntradaPlainText::toPlain($paragraphHtml));
        if ($plain === '' || mb_strlen($plain) > 120) {
            return false;
        }
        if (preg_match('/T\/año/i', $plain)) {
            return true;
        }
        if (preg_match('/emisiones de CO2 evitadas/i', $plain)) {
            return true;
        }

        return preg_match('/^CO2 evitadas$/iu', $plain) === 1;
    }

    private static function isDuplicateProjectTitle(string $headingPlain, string $postTitle): bool
    {
        $h = mb_strtolower(trim($headingPlain));
        $t = mb_strtolower(trim(WpEntradaPlainText::toPlain($postTitle)));
        if ($h === '' || $t === '') {
            return false;
        }
        if ($h === $t) {
            return true;
        }
        if (str_contains($t, $h) || str_contains($h, $t)) {
            return true;
        }
        $hParts = preg_split('/\s*—\s*/u', $h, 2) ?: [$h];
        $tParts = preg_split('/\s*—\s*/u', $t, 2) ?: [$t];
        if (trim($hParts[0]) !== '' && trim($hParts[0]) === trim($tParts[0]) && mb_strlen(trim($hParts[0])) >= 10) {
            return true;
        }
        similar_text($h, $t, $pct);

        return $pct >= 70.0;
    }

    /** Fragmentos KPI sueltos que a veces quedan tras el relato (plantilla pegada al artículo). */
    private static function stripTrailingProyectoWidgets(string $html): string
    {
        $patterns = [
            '/<p[^>]*>\s*Hitos del proyecto\s*<\/p>\s*$/iu',
            '/<p[^>]*>\s*Galería\s*<\/p>\s*$/iu',
        ];
        $out = $html;
        foreach ($patterns as $pattern) {
            $out = (string) preg_replace($pattern, '', $out);
        }

        return trim($out);
    }

    private static function stripFromMarker(string $html, string $marker): string
    {
        $quoted = preg_quote($marker, '/');
        if (preg_match(
            '/<(?:p|h2)\b[^>]*>\s*'.$quoted.'[\s\S]*$/iu',
            $html,
            $m,
            PREG_OFFSET_CAPTURE
        )) {
            return trim(mb_substr($html, 0, $m[0][1]));
        }

        $pos = mb_stripos($html, $marker);
        if ($pos === false) {
            return $html;
        }
        $windowStart = max(0, $pos - 250);
        $before = mb_substr($html, $windowStart, $pos - $windowStart);
        $relP = mb_strripos($before, '<p');
        $relH2 = mb_strripos($before, '<h2');
        $cutAt = $pos;
        foreach ([$relP, $relH2] as $rel) {
            if ($rel !== false) {
                $abs = $windowStart + $rel;
                if ($abs < $cutAt) {
                    $cutAt = $abs;
                }
            }
        }

        return trim(mb_substr($html, 0, $cutAt));
    }

    /** @var list<string> */
    private const TEMPLATE_MARKERS = [
        'Hitos del proyecto',
        'Cifras destacadas',
        'Las imágenes del proyecto',
        'El vídeo con el resultado',
        'El proyecto, desde el aire',
        'Más proyectos',
        'Sigue explorando',
    ];

    public static function templateTailStartOffset(string $html): ?int
    {
        $earliest = null;
        foreach (self::TEMPLATE_MARKERS as $marker) {
            $quoted = preg_quote($marker, '/');
            if (preg_match(
                '/<(?:p|h2)\b[^>]*>\s*'.$quoted.'/iu',
                $html,
                $m,
                PREG_OFFSET_CAPTURE
            )) {
                $pos = $m[0][1];
                if ($earliest === null || $pos < $earliest) {
                    $earliest = $pos;
                }
                continue;
            }
            $pos = mb_stripos($html, $marker);
            if ($pos !== false && ($earliest === null || $pos < $earliest)) {
                $earliest = $pos;
            }
        }

        return $earliest;
    }

    public static function extractTemplateTail(string $html): string
    {
        $offset = self::templateTailStartOffset($html);
        if ($offset === null) {
            return '';
        }

        return trim(mb_substr($html, $offset));
    }

    public static function mergeAdminNarrative(string $existing, string $newNarrative, string $postTitle): string
    {
        $tail = self::extractTemplateTail($existing);
        if ($tail === '') {
            return trim($newNarrative);
        }

        $offset = self::templateTailStartOffset($existing);
        if ($offset === null) {
            return trim($newNarrative);
        }

        $beforeTail = mb_substr($existing, 0, $offset);
        $oldNarrative = self::trimTemplateSections($existing, $postTitle);
        $leading = trim($beforeTail);
        $trimmedOld = trim($oldNarrative);
        if ($trimmedOld !== '' && str_ends_with($leading, $trimmedOld)) {
            $leading = rtrim(mb_substr($leading, 0, -mb_strlen($trimmedOld)));
        }

        $parts = array_filter([$leading, trim($newNarrative), $tail], static fn (string $p) => $p !== '');

        return implode("\n\n", $parts);
    }

    public static function applyVideoUrl(string $html, string $videoUrl): string
    {
        $videoUrl = trim($videoUrl);
        if ($videoUrl === '') {
            return $html;
        }

        $watch = self::videoUrl($videoUrl) ?? $videoUrl;
        $id = null;
        if (preg_match('#(?:youtube\.com/watch\?v=|youtu\.be/|youtube\.com/embed/)([a-zA-Z0-9_-]{11})#i', $watch, $m)) {
            $id = $m[1];
        }

        if ($id !== null && preg_match(
            '#https?://(?:www\.)?(?:youtube\.com/(?:watch\?v=|embed/)|youtu\.be/)[a-zA-Z0-9_-]{11}#i',
            $html
        )) {
            return (string) preg_replace(
                '#https?://(?:www\.)?(?:youtube\.com/(?:watch\?v=|embed/)|youtu\.be/)[a-zA-Z0-9_-]{11}#i',
                'https://www.youtube.com/watch?v='.$id,
                $html
            );
        }

        $embed = $id !== null
            ? 'https://www.youtube.com/embed/'.$id
            : $watch;

        $snippet = '<p>El vídeo con el resultado</p>'."\n"
            .'<p><a href="'.htmlspecialchars($watch, ENT_QUOTES, 'UTF-8').'">'.$watch.'</a></p>'."\n"
            .'<iframe src="'.htmlspecialchars($embed, ENT_QUOTES, 'UTF-8').'"></iframe>';

        if (stripos($html, 'El vídeo con el resultado') !== false) {
            return $html;
        }

        return rtrim($html)."\n\n".$snippet;
    }

    /**
     * @param  list<string>  $relativePaths
     */
    public static function applyGalleryPaths(string $html, array $relativePaths): string
    {
        $relativePaths = array_values(array_filter(array_map(
            static fn (string $p) => ltrim(str_replace('\\', '/', trim($p)), '/'),
            $relativePaths,
        )));

        if ($relativePaths === []) {
            return $html;
        }

        $imgs = '';
        foreach ($relativePaths as $rel) {
            $url = preg_match('#^https?://#i', $rel)
                ? $rel
                : 'https://artecoin.es/wp-content/uploads/'.$rel;
            $imgs .= '<a href="'.htmlspecialchars($url, ENT_QUOTES, 'UTF-8').'">'
                .'<img src="'.htmlspecialchars($url, ENT_QUOTES, 'UTF-8').'" alt="" /></a>'."\n";
        }

        $section = '<h2>Las imágenes del proyecto</h2>'."\n".$imgs;

        if (preg_match('/<h2[^>]*>\s*Las imágenes del proyecto\s*<\/h2>/iu', $html)) {
            return (string) preg_replace(
                '/<h2[^>]*>\s*Las imágenes del proyecto\s*<\/h2>[\s\S]*?(?=<p[^>]*>\s*El vídeo|<h2[^>]*>\s*El proyecto|$)/iu',
                $section."\n",
                $html,
                1,
            );
        }

        $offset = self::templateTailStartOffset($html);

        return $offset !== null
            ? rtrim(mb_substr($html, 0, $offset))."\n\n".$section."\n\n".mb_substr($html, $offset)
            : rtrim($html)."\n\n".$section;
    }

    private static function formatDecimalEs(float $value, int $decimals): string
    {
        return number_format($value, $decimals, ',', '.');
    }

    private static function formatIntegerEs(float $value): string
    {
        if (abs($value - (int) $value) < 0.00001) {
            return number_format((int) $value, 0, ',', '.');
        }

        return self::formatDecimalEs($value, 1);
    }

    private static function formatMoneyEs(float $value): string
    {
        return number_format($value, 2, ',', '.');
    }
}