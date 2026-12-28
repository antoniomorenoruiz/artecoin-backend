<?php

namespace App\Support;

final class EntradaImage
{
    /**
     * Normaliza imagen_destacada_url a filename/ruta relativa para el front (sin dominio).
     */
    public static function toFilename(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $value = trim($value);

        if (str_starts_with($value, 'http://') || str_starts_with($value, 'https://')) {
            $path = parse_url($value, PHP_URL_PATH);
            if (! is_string($path) || $path === '') {
                return '';
            }
            if (preg_match('#/wp-content/uploads/(.+)$#i', $path, $m)) {
                return $m[1];
            }

            return ltrim($path, '/');
        }

        return $value;
    }
}