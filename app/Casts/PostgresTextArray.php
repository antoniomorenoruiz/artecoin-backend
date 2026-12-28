<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Serialize PHP string lists for PostgreSQL {@code text[]} columns.
 *
 * Eloquent's built-in {@code array} cast JSON-encodes values, which Postgres
 * rejects for native array columns.
 */
class PostgresTextArray implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?array
    {
        if ($value === null) {
            return null;
        }

        if (is_array($value)) {
            return $value;
        }

        $value = trim((string) $value);
        if ($value === '' || $value === '{}') {
            return [];
        }

        // Legacy rows or mistaken JSON array cast (invalid for Postgres text[]).
        if (str_starts_with($value, '[')) {
            $decoded = json_decode($value, true);

            return is_array($decoded) ? array_values(array_map('strval', $decoded)) : [];
        }

        if (! str_starts_with($value, '{') || ! str_ends_with($value, '}')) {
            return [];
        }

        return $this->parseArrayLiteral(substr($value, 1, -1));
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        if (! is_array($value)) {
            return null;
        }

        return $this->toArrayLiteral($value);
    }

    /**
     * @param  list<string>  $items
     */
    private function toArrayLiteral(array $items): string
    {
        if ($items === []) {
            return '{}';
        }

        $parts = [];
        foreach ($items as $item) {
            $item = (string) $item;
            if ($item === '' || preg_match('/[{},"\\\\\\s]/u', $item) === 1) {
                $parts[] = '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $item).'"';
            } else {
                $parts[] = $item;
            }
        }

        return '{'.implode(',', $parts).'}';
    }

    /**
     * @return list<string>
     */
    private function parseArrayLiteral(string $inner): array
    {
        if ($inner === '') {
            return [];
        }

        $result = [];
        $length = strlen($inner);
        $i = 0;

        while ($i < $length) {
            if ($inner[$i] === '"') {
                $i++;
                $buffer = '';
                while ($i < $length) {
                    if ($inner[$i] === '\\' && $i + 1 < $length) {
                        $buffer .= $inner[$i + 1];
                        $i += 2;

                        continue;
                    }
                    if ($inner[$i] === '"') {
                        $i++;
                        break;
                    }
                    $buffer .= $inner[$i];
                    $i++;
                }
                $result[] = $buffer;
            } else {
                $start = $i;
                while ($i < $length && $inner[$i] !== ',') {
                    $i++;
                }
                $result[] = substr($inner, $start, $i - $start);
                if ($i < $length && $inner[$i] === ',') {
                    $i++;
                }
            }
        }

        return $result;
    }
}