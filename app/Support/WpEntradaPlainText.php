<?php

namespace App\Support;

final class WpEntradaPlainText
{
    public static function isCleanHeroSubtitle(?string $value): bool
    {
        if ($value === null || trim($value) === '') {
            return false;
        }
        $t = trim($value);
        if (preg_match('/\[acn_|\[artecoin|\.acn-|<style|display\s*:\s*inline-flex|WIDGET HTML/i', $t)) {
            return false;
        }
        if (preg_match('/\[[a-z0-9_]+\]/i', $t)) {
            return false;
        }

        return true;
    }

    public static function fromHtmlOrText(string $raw, int $max = 300): string
    {
        $plain = self::toPlain($raw);
        if ($plain === '') {
            return '';
        }

        return self::truncate(self::firstLeadChunk($plain), $max);
    }

    public static function leadFromPostContent(?string $postContent, string $postTitle, int $max = 300): string
    {
        if ($postContent === null || trim($postContent) === '') {
            return '';
        }

        $parsed = WpEntradaArticleParser::parse($postContent, $postTitle);

        if (preg_match('/<h2[^>]*>(.*?)<\/h2>/is', $postContent, $hm)) {
            $h2Plain = self::toPlain($hm[1]);
            if ($h2Plain !== '') {
                return self::truncate(self::firstLeadChunk($h2Plain), $max);
            }
        }

        $body = $parsed['cuerpo_html'] ?? '';
        if ($body !== '' && preg_match('/<p[^>]*>(.*?)<\/p>/is', $body, $m)) {
            $lead = self::toPlain($m[1]);
            if ($lead !== '') {
                return self::truncate(self::firstLeadChunk($lead), $max);
            }
        }

        $plain = self::toPlain($postContent);
        if ($plain === '') {
            return '';
        }

        return self::truncate(self::firstLeadChunk($plain), $max);
    }

    public static function toPlain(string $raw): string
    {
        $html = $raw;
        $html = preg_replace('/<!--\s*WIDGET HTML[\s\S]*?<\/style>\s*/i', '', $html) ?? $html;
        $html = preg_replace('/<style[^>]*>[\s\S]*?<\/style>/i', '', $html) ?? $html;
        $html = preg_replace('/\[[^\]]+\]/', '', $html) ?? $html;
        $html = strip_tags($html);
        $html = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $html = preg_replace('/\.[a-z0-9_-]+\s*\{[^}]*\}/i', '', $html) ?? $html;
        $html = preg_replace('/\s+/u', ' ', $html) ?? $html;

        return trim($html);
    }

    private static function firstLeadChunk(string $plain): string
    {
        if (preg_match('/^(.+?[.!?])(?:\s|$)/u', $plain, $m)) {
            return trim($m[1]);
        }

        return $plain;
    }

    private static function truncate(string $raw, int $max): string
    {
        if (mb_strlen($raw) <= $max) {
            return $raw;
        }

        return mb_substr($raw, 0, $max - 1).'…';
    }
}