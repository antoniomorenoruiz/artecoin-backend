<?php

namespace App\Support;

/**
 * Normaliza URLs de medios WP incrustados en HTML (cuerpo, srcset, data-src, background).
 */
final class WpEntradaUploadUrlRewriter
{
    private const PUBLIC_UPLOAD_BASE = 'https://artecoin.es/wp-content/uploads/';

    public static function rewriteHtml(?string $html): string
    {
        if ($html === null || $html === '') {
            return '';
        }

        $out = $html;

        $out = preg_replace_callback(
            '/(\s(?:src|href|data-src|data-lazy-src|data-original)=["\'])([^"\']+)(["\'])/i',
            static fn (array $m): string => $m[1].self::rewriteOne($m[2]).$m[3],
            $out,
        ) ?? $out;

        $out = preg_replace_callback(
            '/(\ssrcset=["\'])([^"\']+)(["\'])/i',
            static function (array $m): string {
                $parts = array_map(
                    static function (string $chunk): string {
                        $chunk = trim($chunk);
                        if ($chunk === '') {
                            return '';
                        }
                        if (preg_match('/^(\S+)\s+(.+)$/', $chunk, $bits)) {
                            return self::rewriteOne($bits[1]).' '.$bits[2];
                        }

                        return self::rewriteOne($chunk);
                    },
                    explode(',', $m[2]),
                );

                return $m[1].implode(', ', array_filter($parts)).$m[3];
            },
            $out,
        ) ?? $out;

        $out = preg_replace_callback(
            '/url\(\s*["\']?([^"\')\s]+)["\']?\s*\)/i',
            static fn (array $m): string => "url('".self::rewriteOne($m[1])."')",
            $out,
        ) ?? $out;

        return $out;
    }

    private static function rewriteOne(string $url): string
    {
        $u = trim($url);
        if ($u === '' || str_starts_with($u, 'data:') || str_starts_with($u, 'blob:')) {
            return $url;
        }

        $relative = EntradaImage::toFilename($u);
        if ($relative === '') {
            if (str_contains($u, '/wp-content/uploads/') || preg_match('#^\d{4}/\d{2}/#', ltrim($u, '/'))) {
                $relative = ltrim(str_replace('\\', '/', preg_replace('#^.*/wp-content/uploads/#i', '', $u) ?? $u), '/');
            }
        }

        if ($relative === '') {
            return $url;
        }

        return self::PUBLIC_UPLOAD_BASE.str_replace('\\', '/', $relative);
    }
}