<?php

namespace App\Support;

/**
 * Normaliza referencias de imagen admin (path WP, URL absoluta, dedupe).
 */
final class AdminImageRef
{
    public static function dedupeKey(string $ref): string
    {
        $ref = trim(str_replace('\\', '/', $ref));
        if ($ref === '') {
            return '';
        }

        $path = self::toStoragePath($ref);
        $path = preg_replace('/-\d+x\d+(\.(jpe?g|png|webp|gif))$/i', '$1', $path) ?? $path;

        return strtolower($path);
    }

    /**
     * Ruta relativa para _wp_attached_file (sin dominio).
     */
    public static function toStoragePath(string $ref): string
    {
        $ref = trim(str_replace('\\', '/', $ref));
        if ($ref === '') {
            return '';
        }
        if (preg_match('#^https?://#i', $ref)) {
            $fromWp = EntradaImage::toFilename($ref);
            if ($fromWp !== '') {
                return ltrim($fromWp, '/');
            }

            return $ref;
        }

        return ltrim($ref, '/');
    }

    public static function isExternalUrl(string $ref): bool
    {
        return (bool) preg_match('#^https?://#i', trim($ref))
            && EntradaImage::toFilename($ref) === '';
    }

    public static function isPersistedPath(string $ref): bool
    {
        $ref = trim($ref);
        if ($ref === '' || str_starts_with($ref, 'blob:')) {
            return false;
        }
        if (self::isExternalUrl($ref)) {
            return true;
        }

        return ! str_starts_with($ref, '/images/');
    }

    /**
     * @param  list<string>  $refs
     * @return list<string>
     */
    public static function dedupeList(array $refs): array
    {
        $seen = [];
        $out = [];
        foreach ($refs as $ref) {
            $key = self::dedupeKey($ref);
            if ($key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $ref;
        }

        return $out;
    }
}