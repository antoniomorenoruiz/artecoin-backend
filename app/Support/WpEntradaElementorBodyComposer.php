<?php

namespace App\Support;

/**
 * Recompone cuerpo_html con bloques enriquecidos de Elementor (cita azul, KPI % con icono/flecha).
 */
final class WpEntradaElementorBodyComposer
{
    /**
     * @param  array{brand_quote_plain: ?string}  $ctx
     */
    /**
     * Rutas relativas uploads para widgets image-carousel (galería ficha).
     *
     * @return list<string>
     */
    public static function carouselGalleryPaths(?string $elementorJson): array
    {
        if ($elementorJson === null || trim($elementorJson) === '') {
            return [];
        }
        $decoded = json_decode($elementorJson, true);
        if (! is_array($decoded)) {
            return [];
        }
        $paths = [];
        self::collectCarouselPaths($decoded, $paths);

        return array_values(array_unique(array_filter($paths)));
    }

    /**
     * URLs de imagen en Elementor (auditoría parity).
     *
     * @return list<string>
     */
    public static function mediaUrlsInElementor(?string $elementorJson): array
    {
        if ($elementorJson === null || trim($elementorJson) === '') {
            return [];
        }
        $decoded = json_decode($elementorJson, true);
        if (! is_array($decoded)) {
            return [];
        }
        $urls = [];
        self::collectMediaUrls($decoded, $urls);

        return array_values(array_unique(array_filter($urls)));
    }

    /**
     * Imágenes de relato (widgets image, sin carrusel ni decoración) para auditoría parity.
     *
     * @return list<string>
     */
    public static function narrativeContentImageUrls(?string $elementorJson): array
    {
        if ($elementorJson === null || trim($elementorJson) === '') {
            return [];
        }
        $decoded = json_decode($elementorJson, true);
        if (! is_array($decoded)) {
            return [];
        }
        $urls = [];
        self::collectNarrativeImageUrls($decoded, $urls);

        return array_values(array_unique(array_filter($urls)));
    }

    public static function compose(?string $elementorJson, string $fallbackHtml): string
    {
        if ($elementorJson === null || trim($elementorJson) === '') {
            return $fallbackHtml;
        }
        $decoded = json_decode($elementorJson, true);
        if (! is_array($decoded)) {
            return $fallbackHtml;
        }
        $hasRichEmbeds = self::treeHasRichEmbeds($decoded);
        if (! $hasRichEmbeds && ! self::treeHasStatOrQuoteByIcon($decoded)) {
            return $fallbackHtml;
        }

        $parts = [];
        $ctx = ['brand_quote_plain' => null];
        self::walkNodes($decoded, $parts, $ctx);
        $composed = trim(implode("\n", array_filter($parts, static fn (string $p): bool => trim($p) !== '')));

        return $composed !== '' ? $composed : $fallbackHtml;
    }

    /**
     * @param  array<int, mixed>  $nodes
     */
    private static function treeHasRichEmbeds(array $nodes): bool
    {
        foreach ($nodes as $node) {
            if (! is_array($node)) {
                continue;
            }
            if (($node['elType'] ?? '') === 'container') {
                if (self::isStatHighlightContainer($node) || self::isBrandQuoteContainer($node)) {
                    return true;
                }
                if (isset($node['elements']) && self::treeHasRichEmbeds($node['elements'])) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  array<int, mixed>  $nodes
     */
    private static function treeHasStatOrQuoteByIcon(array $nodes): bool
    {
        $json = json_encode($nodes);
        if (! is_string($json)) {
            return false;
        }

        return str_contains($json, 'REDUCCION_CONSUMO') || str_contains($json, 'logoArtecoin-blanco');
    }

    /**
     * @param  array<int, mixed>  $nodes
     * @param  list<string>  $parts
     * @param  array{brand_quote_plain: ?string}  $ctx
     */
    private static function walkNodes(array $nodes, array &$parts, array &$ctx): void
    {
        foreach ($nodes as $index => $node) {
            if (! is_array($node)) {
                continue;
            }
            $elType = $node['elType'] ?? '';

            if ($elType === 'container') {
                if (self::isBrandQuoteContainer($node)) {
                    $parts[] = self::renderBrandQuote($node);
                    $ctx['brand_quote_plain'] = self::brandQuotePlainFromContainer($node);

                    continue;
                }
                if (self::isStatHighlightContainer($node)) {
                    $arrowUrl = '';
                    $next = $nodes[$index + 1] ?? null;
                    if (is_array($next) && self::isArrowImageWidget($next)) {
                        $arrowUrl = self::imageUrlFromWidget($next);
                    }
                    $parts[] = self::renderStatHighlight($node, $arrowUrl);

                    continue;
                }
                if (isset($node['elements']) && is_array($node['elements'])) {
                    self::walkNodes($node['elements'], $parts, $ctx);
                }

                continue;
            }

            if ($elType !== 'widget') {
                continue;
            }

            $widgetType = $node['widgetType'] ?? '';

            if ($widgetType === 'image') {
                if (self::isArrowImageWidget($node)) {
                    continue;
                }
                $figure = self::renderContentImage($node);
                if ($figure !== '') {
                    $parts[] = $figure;
                }

                continue;
            }

            if ($widgetType === 'image-carousel') {
                continue;
            }

            if ($widgetType === 'text-editor') {
                $editor = trim((string) ($node['settings']['editor'] ?? ''));
                if ($editor === '' || self::isStatOnlyEditor($editor)) {
                    continue;
                }
                if (self::isTemplateNoise($editor)) {
                    continue;
                }
                $editor = self::stripBrandQuoteFromEditor($editor, $ctx['brand_quote_plain']);
                $editor = self::stripStatParagraphsFromEditor($editor);
                if (trim(strip_tags($editor)) === '') {
                    continue;
                }
                $parts[] = $editor;
            }
        }
    }

    private static function isStatHighlightContainer(array $container): bool
    {
        $html = self::collectSubtreeHtml($container);
        if (! str_contains($html, 'REDUCCION_CONSUMO')) {
            return false;
        }
        if (! preg_match('/\d+[.,]?\d*\s*%/u', $html)) {
            return false;
        }
        $plain = WpEntradaPlainText::toPlain($html);

        return mb_strlen($plain) < 400;
    }

    /**
     * Si compose no insertó el bloque % (PEMIS antiguos), lo añade al final del relato.
     */
    public static function ensureStatEmbed(string $html, ?string $elementorJson): string
    {
        if ($elementorJson === null || str_contains($html, 'elementor-stat')) {
            return $html;
        }
        if (! str_contains($elementorJson, 'REDUCCION_CONSUMO')) {
            return $html;
        }
        $decoded = json_decode($elementorJson, true);
        if (! is_array($decoded)) {
            return $html;
        }
        $statHtml = self::findFirstStatHighlightHtml($decoded);
        if ($statHtml === '') {
            $statHtml = self::synthesizeStatHighlightFromTree($decoded);
        }
        if ($statHtml === '') {
            return $html;
        }

        return trim($html."\n".$statHtml);
    }

    /**
     * @param  array<int, mixed>  $nodes
     */
    private static function synthesizeStatHighlightFromTree(array $nodes): string
    {
        $iconUrl = '';
        $editorHtml = '';
        self::collectStatSynthesisParts($nodes, $iconUrl, $editorHtml);
        if ($iconUrl === '' || trim(strip_tags($editorHtml)) === '') {
            return '';
        }
        $body = self::formatStatBodyHtml($editorHtml);
        $iconAttr = htmlspecialchars(self::publicUploadUrl($iconUrl), ENT_QUOTES, 'UTF-8');

        return '<aside class="entrada-highlight entrada-highlight--stat" data-wp-embed="elementor-stat" role="note">'
            .'<div class="entrada-highlight--stat__icon-cell"><img class="entrada-highlight--stat__icon" src="'.$iconAttr.'" alt="" width="82" height="117" loading="lazy" /></div>'
            .'<div class="entrada-highlight--stat__body">'.$body.'</div>'
            .'</aside>';
    }

    /**
     * @param  array<int, mixed>  $nodes
     */
    private static function collectStatSynthesisParts(array $nodes, string &$iconUrl, string &$editorHtml): void
    {
        foreach ($nodes as $node) {
            if (! is_array($node)) {
                continue;
            }
            if (($node['elType'] ?? '') === 'widget') {
                $type = $node['widgetType'] ?? '';
                if ($type === 'image') {
                    $url = self::imageUrlFromWidget($node);
                    if (str_contains($url, 'REDUCCION_CONSUMO')) {
                        $iconUrl = $url;
                    }
                }
                if ($type === 'text-editor') {
                    $editor = trim((string) ($node['settings']['editor'] ?? ''));
                    if ($editor !== '' && preg_match('/\d+[.,]?\d*\s*%/u', $editor)) {
                        $plainLen = mb_strlen(WpEntradaPlainText::toPlain($editor));
                        if ($plainLen < 240 && ($editorHtml === '' || $plainLen < mb_strlen(WpEntradaPlainText::toPlain($editorHtml)))) {
                            $editorHtml = $editor;
                        }
                    }
                }
                if ($type === 'heading') {
                    $title = trim((string) ($node['settings']['title'] ?? ''));
                    if ($title !== '' && preg_match('/\d+[.,]?\d*\s*%/u', $title)) {
                        $wrapped = '<p>'.htmlspecialchars($title, ENT_QUOTES, 'UTF-8').'</p>';
                        if ($editorHtml === '' || mb_strlen($title) < mb_strlen(WpEntradaPlainText::toPlain($editorHtml))) {
                            $editorHtml = $wrapped;
                        }
                    }
                }
            }
            if (isset($node['elements']) && is_array($node['elements'])) {
                self::collectStatSynthesisParts($node['elements'], $iconUrl, $editorHtml);
            }
        }
    }

    /**
     * @param  array<int, mixed>  $nodes
     */
    private static function findFirstStatHighlightHtml(array $nodes): string
    {
        foreach ($nodes as $index => $node) {
            if (! is_array($node)) {
                continue;
            }
            if (($node['elType'] ?? '') === 'container' && self::isStatHighlightContainer($node)) {
                $arrowUrl = '';
                $next = $nodes[$index + 1] ?? null;
                if (is_array($next) && self::isArrowImageWidget($next)) {
                    $arrowUrl = self::imageUrlFromWidget($next);
                }

                return self::renderStatHighlight($node, $arrowUrl);
            }
            if (isset($node['elements']) && is_array($node['elements'])) {
                $found = self::findFirstStatHighlightHtml($node['elements']);
                if ($found !== '') {
                    return $found;
                }
            }
        }

        return '';
    }

    private static function isBrandQuoteContainer(array $container): bool
    {
        $html = self::collectSubtreeHtml($container);
        $plain = WpEntradaPlainText::toPlain($html);
        if (mb_strlen($plain) > 420 || mb_strlen($plain) < 12) {
            return false;
        }
        $hasLogo = str_contains($html, 'logoArtecoin-blanco');
        $hasQuoteHeading = str_contains($plain, 'objetivo principal')
            || (preg_match('/[«“"]/u', $plain) && str_contains($plain, 'comunidades locales'));

        return $hasLogo && $hasQuoteHeading;
    }

    private static function renderStatHighlight(array $container, string $arrowUrl): string
    {
        $iconUrl = '';
        $editorHtml = '';
        self::collectStatParts($container, $iconUrl, $editorHtml);
        $body = self::formatStatBodyHtml($editorHtml);
        $iconAttr = htmlspecialchars(self::publicUploadUrl($iconUrl), ENT_QUOTES, 'UTF-8');
        $aside = '<aside class="entrada-highlight entrada-highlight--stat" data-wp-embed="elementor-stat" role="note">'
            .'<div class="entrada-highlight--stat__icon-cell"><img class="entrada-highlight--stat__icon" src="'.$iconAttr.'" alt="" width="82" height="117" loading="lazy" /></div>'
            .'<div class="entrada-highlight--stat__body">'.$body.'</div>'
            .'</aside>';
        if ($arrowUrl === '') {
            return $aside;
        }
        $arrowAttr = htmlspecialchars(self::publicUploadUrl($arrowUrl), ENT_QUOTES, 'UTF-8');

        return $aside.'<img class="entrada-highlight--stat__arrow" src="'.$arrowAttr.'" alt="" width="24" height="17" loading="lazy" />';
    }

    private static function collectStatParts(array $node, string &$iconUrl, string &$editorHtml): void
    {
        if (($node['elType'] ?? '') === 'widget') {
            $widgetType = $node['widgetType'] ?? '';
            if ($widgetType === 'image' && $iconUrl === '') {
                $url = self::imageUrlFromWidget($node);
                if (str_contains($url, 'REDUCCION_CONSUMO') || $iconUrl === '') {
                    $iconUrl = $url;
                }
            }
            if ($widgetType === 'text-editor' && $editorHtml === '') {
                $editorHtml = (string) ($node['settings']['editor'] ?? '');
            }
        }
        if (! isset($node['elements']) || ! is_array($node['elements'])) {
            return;
        }
        foreach ($node['elements'] as $child) {
            if (is_array($child)) {
                self::collectStatParts($child, $iconUrl, $editorHtml);
            }
        }
    }

    private static function renderBrandQuote(array $container): string
    {
        $logoUrl = '';
        $title = '';
        self::collectBrandParts($container, $logoUrl, $title);
        $title = trim($title);
        if ($title === '') {
            return '';
        }
        $logoAttr = htmlspecialchars(self::publicUploadUrl($logoUrl), ENT_QUOTES, 'UTF-8');
        $titleEsc = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');

        return '<aside class="entrada-wp-quote entrada-wp-quote--brand" data-wp-embed="elementor-quote">'
            .'<img class="entrada-wp-quote--brand__logo" src="'.$logoAttr.'" alt="" width="150" height="150" loading="lazy" />'
            .'<h3 class="entrada-wp-quote--brand__title">'.$titleEsc.'</h3>'
            .'</aside>';
    }

    private static function collectBrandParts(array $node, string &$logoUrl, string &$title): void
    {
        if (($node['elType'] ?? '') === 'widget') {
            $widgetType = $node['widgetType'] ?? '';
            if ($widgetType === 'image' && $logoUrl === '') {
                $logoUrl = self::imageUrlFromWidget($node);
            }
            if ($widgetType === 'heading' && $title === '') {
                $title = trim((string) ($node['settings']['title'] ?? ''));
            }
        }
        if (! isset($node['elements']) || ! is_array($node['elements'])) {
            return;
        }
        foreach ($node['elements'] as $child) {
            if (is_array($child)) {
                self::collectBrandParts($child, $logoUrl, $title);
            }
        }
    }

    private static function brandQuotePlainFromContainer(array $container): ?string
    {
        $logoUrl = '';
        $title = '';
        self::collectBrandParts($container, $logoUrl, $title);
        $plain = trim(WpEntradaPlainText::toPlain($title));

        return $plain !== '' ? $plain : null;
    }

    private static function formatStatBodyHtml(string $editorHtml): string
    {
        $plain = (string) preg_replace('/\s+/u', ' ', trim(WpEntradaPlainText::toPlain($editorHtml)));
        if (! preg_match('/^(.+?)(\d+[.,]?\d*\s*%)(.*)$/u', $plain, $m)) {
            return trim($editorHtml);
        }
        $lead = trim($m[1]);
        $pct = trim($m[2]);
        $trail = trim($m[3]);
        $leadEsc = htmlspecialchars($lead, ENT_QUOTES, 'UTF-8');
        $pctEsc = htmlspecialchars($pct, ENT_QUOTES, 'UTF-8');
        $trailEsc = $trail !== '' ? ' '.htmlspecialchars($trail, ENT_QUOTES, 'UTF-8') : '';

        return '<p class="entrada-highlight--stat__text">'.$leadEsc.' <span class="entrada-highlight--stat__pct">'.$pctEsc.'</span>'.$trailEsc.'</p>';
    }

    private static function stripBrandQuoteFromEditor(string $html, ?string $brandPlain): string
    {
        $out = preg_replace(
            '/<strong>\s*[«“"]?[^<]*objetivo principal[^<]*<\/strong>/iu',
            '',
            $html,
        ) ?? $html;
        if ($brandPlain !== null && $brandPlain !== '') {
            $needle = mb_substr($brandPlain, 0, 40);
            if ($needle !== '' && str_contains(WpEntradaPlainText::toPlain($out), $needle)) {
                $out = preg_replace('/<strong>[^<]*objetivo principal[^<]*<\/strong>/iu', '', $out) ?? $out;
            }
        }
        $out = (string) preg_replace('/\s{2,}/u', ' ', $out);
        $out = (string) preg_replace('/\.\.+/u', '.', $out);
        $out = (string) preg_replace('/\s+\./u', '.', $out);

        return trim($out);
    }

    private static function stripStatParagraphsFromEditor(string $html): string
    {
        if (! preg_match('/text-align:\s*center/iu', $html) || ! preg_match('/\d+[.,]?\d*\s*%/u', $html)) {
            return $html;
        }
        if (! preg_match('/ahorro|consumo energ/u', $html)) {
            return $html;
        }

        return (string) preg_replace(
            '/(?:<p\b[^>]*text-align:\s*center[^>]*>[\s\S]*?<\/p>\s*){2,5}/iu',
            '',
            $html,
        );
    }

    private static function isStatOnlyEditor(string $html): bool
    {
        if (! preg_match('/text-align:\s*center/iu', $html) || ! preg_match('/\d+[.,]?\d*\s*%/u', $html)) {
            return false;
        }

        return preg_match('/ahorro|consumo energ/u', $html) === 1
            && mb_strlen(trim(WpEntradaPlainText::toPlain($html))) < 220;
    }

    private static function isTemplateNoise(string $html): bool
    {
        $plain = trim(WpEntradaPlainText::toPlain($html));

        return preg_match('/^(Más noticias|Sigue explorando|Habla con nosotros)/iu', $plain) === 1;
    }

    private static function isArrowImageWidget(array $node): bool
    {
        if (($node['elType'] ?? '') !== 'widget' || ($node['widgetType'] ?? '') !== 'image') {
            return false;
        }

        return str_contains(self::imageUrlFromWidget($node), 'FLECHA_P');
    }

    private static function renderContentImage(array $node): string
    {
        $url = self::imageUrlFromWidget($node);
        if ($url === '' || str_contains($url, 'logoArtecoin') || str_contains($url, 'REDUCCION_CONSUMO') || str_contains($url, 'FLECHA_P')) {
            return '';
        }
        $src = htmlspecialchars(self::publicUploadUrl($url), ENT_QUOTES, 'UTF-8');

        return '<figure class="entrada-wp-figure"><img src="'.$src.'" alt="" loading="lazy" /></figure>';
    }

    private static function imageUrlFromWidget(array $node): string
    {
        $settings = $node['settings'] ?? [];
        if (! is_array($settings)) {
            return '';
        }
        $image = $settings['image'] ?? null;
        if (is_array($image) && is_string($image['url'] ?? null)) {
            return $image['url'];
        }

        return is_string($settings['url'] ?? null) ? $settings['url'] : '';
    }

    private static function publicUploadUrl(string $url): string
    {
        if ($url === '') {
            return '';
        }
        $relative = EntradaImage::toFilename($url);
        if ($relative === '') {
            return $url;
        }

        return 'https://artecoin.es/wp-content/uploads/'.str_replace('\\', '/', $relative);
    }

    /**
     * @param  array<int, mixed>  $node
     */
    private static function collectSubtreeHtml(array $node): string
    {
        $chunks = [];
        if (($node['elType'] ?? '') === 'widget') {
            $settings = $node['settings'] ?? [];
            if (is_array($settings)) {
                if (is_string($settings['editor'] ?? null)) {
                    $chunks[] = $settings['editor'];
                }
                if (is_string($settings['title'] ?? null)) {
                    $chunks[] = $settings['title'];
                }
                $url = self::imageUrlFromWidget($node);
                if ($url !== '') {
                    $chunks[] = $url;
                }
            }
        }
        if (isset($node['elements']) && is_array($node['elements'])) {
            foreach ($node['elements'] as $child) {
                if (is_array($child)) {
                    $chunks[] = self::collectSubtreeHtml($child);
                }
            }
        }

        return implode(' ', $chunks);
    }

    /**
     * @param  array<int, mixed>  $nodes
     * @param  list<string>  $paths
     */
    private static function collectCarouselPaths(array $nodes, array &$paths): void
    {
        foreach ($nodes as $node) {
            if (! is_array($node)) {
                continue;
            }
            if (($node['widgetType'] ?? '') === 'image-carousel') {
                $carousel = $node['settings']['carousel'] ?? [];
                if (is_array($carousel)) {
                    foreach ($carousel as $slide) {
                        if (! is_array($slide)) {
                            continue;
                        }
                        $url = $slide['url'] ?? '';
                        if (is_string($url) && $url !== '') {
                            $rel = EntradaImage::toFilename($url);
                            if ($rel !== '') {
                                $paths[] = $rel;
                            }
                        }
                    }
                }
            }
            if (isset($node['elements']) && is_array($node['elements'])) {
                self::collectCarouselPaths($node['elements'], $paths);
            }
        }
    }

    /**
     * @param  array<int, mixed>  $nodes
     * @param  list<string>  $urls
     */
    private static function collectMediaUrls(array $nodes, array &$urls): void
    {
        foreach ($nodes as $node) {
            if (! is_array($node)) {
                continue;
            }
            if (($node['elType'] ?? '') === 'widget') {
                $wt = $node['widgetType'] ?? '';
                if ($wt === 'image') {
                    $u = self::imageUrlFromWidget($node);
                    if ($u !== '') {
                        $urls[] = $u;
                    }
                }
                if ($wt === 'image-carousel') {
                    $carousel = $node['settings']['carousel'] ?? [];
                    if (is_array($carousel)) {
                        foreach ($carousel as $slide) {
                            if (is_array($slide) && is_string($slide['url'] ?? null)) {
                                $urls[] = $slide['url'];
                            }
                        }
                    }
                }
            }
            if (isset($node['elements']) && is_array($node['elements'])) {
                self::collectMediaUrls($node['elements'], $urls);
            }
        }
    }

    /**
     * @param  array<int, mixed>  $nodes
     * @param  list<string>  $urls
     */
    private static function collectNarrativeImageUrls(array $nodes, array &$urls): void
    {
        foreach ($nodes as $node) {
            if (! is_array($node)) {
                continue;
            }
            if (($node['elType'] ?? '') === 'container') {
                if (self::isStatHighlightContainer($node) || self::isBrandQuoteContainer($node)) {
                    continue;
                }
            }
            if (($node['elType'] ?? '') === 'widget' && ($node['widgetType'] ?? '') === 'image-carousel') {
                continue;
            }
            if (($node['elType'] ?? '') === 'widget' && ($node['widgetType'] ?? '') === 'image') {
                $u = self::imageUrlFromWidget($node);
                if ($u !== '' && self::isAuditableNarrativeImageUrl($u)) {
                    $urls[] = $u;
                }
            }
            if (isset($node['elements']) && is_array($node['elements'])) {
                self::collectNarrativeImageUrls($node['elements'], $urls);
            }
        }
    }

    private static function isAuditableNarrativeImageUrl(string $url): bool
    {
        if (str_contains($url, 'logoArtecoin')
            || str_contains($url, 'REDUCCION_CONSUMO')
            || str_contains($url, 'FLECHA_P')) {
            return false;
        }
        if (preg_match('/\.svg$/i', $url) === 1) {
            return false;
        }
        if (preg_match('/PEMIS[-_]LUMEN|PEMIS-PASSIVHAUS|i-artecoin\.png$/i', $url) === 1) {
            return false;
        }

        return true;
    }
}