<?php

namespace App\Support;

final class WpEntradaCategories
{
    /** WP `category` term_taxonomy_id — actualidad + legado «Noticias». */
    public const array NOTICIA_TERM_TAXONOMY_IDS = [1, 11, 55, 137];

    /** WP `category` term_taxonomy_id — proyectos actuales y legado «PROYECTO». */
    public const array PROYECTO_TERM_TAXONOMY_IDS = [4, 12];

    /** Categoría por defecto al crear desde el panel. */
    public const int DEFAULT_NOTICIA_TERM_TAXONOMY_ID = 55;

    public const int DEFAULT_PROYECTO_TERM_TAXONOMY_ID = 4;

    public static function sqlIntList(array $ids): string
    {
        return implode(', ', array_map('intval', $ids));
    }

    /** @return list<int> */
    public static function allTermTaxonomyIds(): array
    {
        return array_values(array_unique(array_merge(
            self::NOTICIA_TERM_TAXONOMY_IDS,
            self::PROYECTO_TERM_TAXONOMY_IDS,
        )));
    }

    /** Raíces tipo entrada — no son facetas CA/PEMIS/servicio. */
    public static function sqlExcludedFacetCategoryIds(): string
    {
        return self::sqlIntList(self::allTermTaxonomyIds());
    }

    public static function defaultTermTaxonomyIdForTipo(string $tipo): int
    {
        return $tipo === 'proyecto'
            ? self::DEFAULT_PROYECTO_TERM_TAXONOMY_ID
            : self::DEFAULT_NOTICIA_TERM_TAXONOMY_ID;
    }

    /**
     * @return array{0: string, 1: list<mixed>}
     */
    public static function havingClauseForTipo(?string $tipo): array
    {
        $noticia = self::sqlIntList(self::NOTICIA_TERM_TAXONOMY_IDS);
        $proyecto = self::sqlIntList(self::PROYECTO_TERM_TAXONOMY_IDS);

        if ($tipo === 'proyecto') {
            return ["HAVING bool_or(tt.term_taxonomy_id IN ({$proyecto}))", []];
        }
        if ($tipo === 'noticia') {
            return [
                "HAVING bool_or(tt.term_taxonomy_id IN ({$noticia})) AND NOT bool_or(tt.term_taxonomy_id IN ({$proyecto}))",
                [],
            ];
        }

        return ['', []];
    }
}