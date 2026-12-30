<?php

namespace App\Services;

use App\Support\WpEntradaCategories;
use App\Support\WpEntradaClassification;
use Illuminate\Support\Facades\DB;

class WpEtiquetaCatalogReader
{
    /**
     * @return array{
     *   servicios: list<array{label: string, slug: string, taxonomy: string, term_id: int, term_taxonomy_id: int}>,
     *   pemis: list<array{label: string, slug: string, taxonomy: string, term_id: int, term_taxonomy_id: int}>,
     *   ca: list<array{label: string, slug: string, taxonomy: string, term_id: int, term_taxonomy_id: int}>,
     *   programas: list<array{label: string, slug: string, taxonomy: string, term_id: int, term_taxonomy_id: int}>
     * }
     */
    public function groupedCatalog(): array
    {
        $groups = [
            'servicios' => [],
            'pemis' => [],
            'ca' => [],
            'programas' => [],
        ];

        $seen = [];

        foreach ($this->facetTermsFromDatabase() as $term) {
            $label = (string) $term->name;
            foreach (WpEntradaClassification::catalogBucketsForLabel($label) as $bucket) {
                $group = $bucket['group'];
                if (! isset($groups[$group])) {
                    continue;
                }
                $dedupeKey = $group.'|'.$bucket['slug'];
                if (isset($seen[$dedupeKey])) {
                    continue;
                }
                $seen[$dedupeKey] = true;
                $groups[$group][] = [
                    'label' => $label,
                    'slug' => $bucket['slug'],
                    'taxonomy' => (string) $term->taxonomy,
                    'term_id' => (int) $term->term_id,
                    'term_taxonomy_id' => (int) $term->term_taxonomy_id,
                ];
            }
        }

        foreach ($groups as $group => $items) {
            usort($items, static fn (array $a, array $b) => strcasecmp($a['label'], $b['label']));
            $groups[$group] = $items;
        }

        return $groups;
    }

    /**
     * Nombres WP que clasifican al slug servicio (post_tag + category faceta).
     *
     * @return list<string>
     */
    public function termNamesForServicioSlug(string $servicioSlug): array
    {
        return $this->termNamesForFacetSlug('servicios', $servicioSlug);
    }

    /**
     * Nombres WP (post_tag o category faceta) que corresponden a un slug de hemeroteca.
     *
     * @return list<string>
     */
    public function termNamesForFacetSlug(string $group, string $slug): array
    {
        $slug = trim($slug);
        if ($slug === '') {
            return [];
        }

        $group = match ($group) {
            'prog', 'programa', 'programas' => 'programas',
            'servicio', 'servicios' => 'servicios',
            default => $group,
        };

        $names = [];
        foreach ($this->facetTermsFromDatabase() as $term) {
            $label = (string) $term->name;
            if ($group === 'servicios') {
                if (WpEntradaClassification::servicioFacetSlugMatchesLabel($slug, $label)) {
                    $names[] = $label;
                }
                continue;
            }
            foreach (WpEntradaClassification::catalogBucketsForLabel($label) as $bucket) {
                if ($bucket['group'] === $group && $bucket['slug'] === $slug) {
                    $names[] = $label;
                }
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * @return list<object{term_id: int|string, term_taxonomy_id: int|string, name: string, taxonomy: string}>
     */
    private function facetTermsFromDatabase(): array
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }

        $excludeFacetCategoryIds = WpEntradaCategories::sqlExcludedFacetCategoryIds();

        $sql = <<<SQL
            SELECT
                t.term_id,
                tt.term_taxonomy_id,
                t.name,
                tt.taxonomy
            FROM "SIKype_terms" t
            INNER JOIN "SIKype_term_taxonomy" tt ON tt.term_id = t.term_id
            WHERE tt.taxonomy = 'post_tag'
               OR (
                    tt.taxonomy = 'category'
                    AND tt.term_taxonomy_id NOT IN ({$excludeFacetCategoryIds})
               )
            ORDER BY t.name ASC
        SQL;

        /** @var list<object> $cache */
        $cache = DB::select($sql);

        return $cache;
    }
}