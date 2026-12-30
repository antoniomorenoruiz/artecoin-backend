<?php

namespace App\Services;

use App\Support\WpEntradaCategories;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class WpPostAdminReader
{
    public function __construct(
        private readonly WpDueScheduledPostPublisher $duePublisher,
        private readonly WpEtiquetaCatalogReader $etiquetaCatalog,
    ) {}
    private const array ADMIN_STATUSES = [
        'publish', 'draft', 'future', 'private', 'pending',
    ];

    /**
     * @return LengthAwarePaginator<int, object>
     */
    public function paginate(
        ?string $tipo,
        int $perPage,
        int $page,
        ?string $search = null,
        ?string $postStatus = null,
        ?array $facetSlugs = null,
    ): LengthAwarePaginator {
        $this->duePublisher->publishDuePosts();

        $perPage = max(1, min(100, $perPage));
        $page = max(1, $page);

        [$having, $havingBindings] = WpEntradaCategories::havingClauseForTipo($tipo);
        [$extraWhere, $extraBindings] = $this->filterBindings($search, $postStatus, $facetSlugs);

        $proyectoIds = WpEntradaCategories::sqlIntList(WpEntradaCategories::PROYECTO_TERM_TAXONOMY_IDS);
        $allCategoryIds = WpEntradaCategories::sqlIntList(WpEntradaCategories::allTermTaxonomyIds());

        $baseFrom = $this->baseFromSql($proyectoIds, $allCategoryIds, $extraWhere);

        $countSql = <<<SQL
            SELECT COUNT(*) AS aggregate FROM (
                SELECT p."ID"
                {$baseFrom}
                GROUP BY p."ID"
                {$having}
            ) counted
        SQL;

        $countBindings = array_merge($extraBindings, $havingBindings);
        $total = (int) (DB::selectOne($countSql, $countBindings)->aggregate ?? 0);

        $offset = ($page - 1) * $perPage;
        $dataBindings = array_merge($extraBindings, $havingBindings, [$perPage, $offset]);

        $dataSql = <<<SQL
            SELECT
                p."ID" AS wp_post_id,
                CASE
                    WHEN bool_or(tt.term_taxonomy_id IN ({$proyectoIds})) THEN 'proyecto'
                    ELSE 'noticia'
                END AS tipo,
                p.post_title AS titulo,
                p.post_excerpt,
                p.post_content,
                p.post_date,
                p.post_date_gmt,
                p.post_status,
                p.post_modified,
                p.post_modified_gmt,
                thumb.thumb_guid,
                thumb.attached_file,
                tags.etiquetas
            {$baseFrom}
            GROUP BY
                p."ID", p.post_title, p.post_excerpt, p.post_content,
                p.post_date, p.post_date_gmt, p.post_status,
                p.post_modified, p.post_modified_gmt,
                thumb.thumb_guid, thumb.attached_file, tags.etiquetas
            {$having}
            ORDER BY p.post_date_gmt DESC
            LIMIT ? OFFSET ?
        SQL;

        /** @var list<object> $rows */
        $rows = DB::select($dataSql, $dataBindings);

        return new LengthAwarePaginator(
            collect($rows),
            $total,
            $perPage,
            $page,
            ['path' => request()->url(), 'query' => request()->query()]
        );
    }

    /**
     * Contadores por tipo (noticia/proyecto) y estado WP para el dashboard admin.
     *
     * @return array{
     *   noticia: array{published: int, scheduled: int, total: int},
     *   proyecto: array{published: int, scheduled: int, total: int}
     * }
     */
    public function summary(): array
    {
        $this->duePublisher->publishDuePosts();

        $proyectoIds = WpEntradaCategories::sqlIntList(WpEntradaCategories::PROYECTO_TERM_TAXONOMY_IDS);
        $allCategoryIds = WpEntradaCategories::sqlIntList(WpEntradaCategories::allTermTaxonomyIds());

        $sql = <<<SQL
            SELECT sub.tipo, sub.post_status, COUNT(*)::int AS cnt
            FROM (
                SELECT
                    p."ID",
                    CASE
                        WHEN bool_or(tt.term_taxonomy_id IN ({$proyectoIds})) THEN 'proyecto'
                        ELSE 'noticia'
                    END AS tipo,
                    p.post_status
                FROM "SIKype_posts" p
                INNER JOIN "SIKype_term_relationships" tr ON tr.object_id = p."ID"
                INNER JOIN "SIKype_term_taxonomy" tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
                    AND tt.taxonomy = 'category'
                WHERE p.post_type = 'post'
                  AND p.post_status NOT IN ('trash', 'auto-draft', 'inherit')
                  AND tt.term_taxonomy_id IN ({$allCategoryIds})
                GROUP BY p."ID", p.post_status
            ) sub
            GROUP BY sub.tipo, sub.post_status
        SQL;

        $empty = ['published' => 0, 'scheduled' => 0, 'total' => 0];
        $out = ['noticia' => $empty, 'proyecto' => $empty];

        foreach (DB::select($sql) as $row) {
            $tipo = (string) $row->tipo;
            if (! isset($out[$tipo])) {
                continue;
            }
            $cnt = (int) $row->cnt;
            $out[$tipo]['total'] += $cnt;
            if ($row->post_status === 'publish') {
                $out[$tipo]['published'] += $cnt;
            } elseif ($row->post_status === 'future') {
                $out[$tipo]['scheduled'] += $cnt;
            }
        }

        return $out;
    }

    public function findById(int $wpPostId): ?object
    {
        $this->duePublisher->publishDuePosts($wpPostId);

        $proyectoIds = WpEntradaCategories::sqlIntList(WpEntradaCategories::PROYECTO_TERM_TAXONOMY_IDS);
        $allCategoryIds = WpEntradaCategories::sqlIntList(WpEntradaCategories::allTermTaxonomyIds());

        $sql = <<<SQL
            SELECT
                p."ID" AS wp_post_id,
                CASE
                    WHEN bool_or(tt.term_taxonomy_id IN ({$proyectoIds})) THEN 'proyecto'
                    ELSE 'noticia'
                END AS tipo,
                p.post_title AS titulo,
                p.post_excerpt,
                p.post_content,
                p.post_date,
                p.post_date_gmt,
                p.post_status,
                p.post_modified,
                p.post_modified_gmt,
                thumb.thumb_guid,
                thumb.attached_file,
                tags.etiquetas
            FROM "SIKype_posts" p
            INNER JOIN "SIKype_term_relationships" tr ON tr.object_id = p."ID"
            INNER JOIN "SIKype_term_taxonomy" tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
                AND tt.taxonomy = 'category'
            LEFT JOIN LATERAL (
                SELECT att.guid AS thumb_guid, pmf.meta_value AS attached_file
                FROM "SIKype_postmeta" pm
                INNER JOIN "SIKype_posts" att
                    ON att."ID" = NULLIF(regexp_replace(pm.meta_value, '[^0-9]', '', 'g'), '')::bigint
                    AND att.post_type = 'attachment'
                LEFT JOIN "SIKype_postmeta" pmf
                    ON pmf.post_id = att."ID" AND pmf.meta_key = '_wp_attached_file'
                WHERE pm.post_id = p."ID" AND pm.meta_key = '_thumbnail_id'
                LIMIT 1
            ) thumb ON true
            LEFT JOIN LATERAL (
                SELECT COALESCE(array_agg(DISTINCT t.name ORDER BY t.name), ARRAY[]::text[]) AS etiquetas
                FROM "SIKype_term_relationships" tr2
                INNER JOIN "SIKype_term_taxonomy" tt2
                    ON tt2.term_taxonomy_id = tr2.term_taxonomy_id AND tt2.taxonomy = 'post_tag'
                INNER JOIN "SIKype_terms" t ON t.term_id = tt2.term_id
                WHERE tr2.object_id = p."ID"
            ) tags ON true
            WHERE p."ID" = ?
              AND p.post_type = 'post'
              AND p.post_status NOT IN ('trash', 'auto-draft', 'inherit')
              AND tt.term_taxonomy_id IN ({$allCategoryIds})
            GROUP BY
                p."ID", p.post_title, p.post_excerpt, p.post_content,
                p.post_date, p.post_date_gmt, p.post_status,
                p.post_modified, p.post_modified_gmt,
                thumb.thumb_guid, thumb.attached_file, tags.etiquetas
            LIMIT 1
        SQL;

        return DB::selectOne($sql, [$wpPostId]);
    }

    private function baseFromSql(string $proyectoIds, string $allCategoryIds, string $extraWhere): string
    {
        return <<<SQL
            FROM "SIKype_posts" p
            INNER JOIN "SIKype_term_relationships" tr ON tr.object_id = p."ID"
            INNER JOIN "SIKype_term_taxonomy" tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
                AND tt.taxonomy = 'category'
            LEFT JOIN LATERAL (
                SELECT att.guid AS thumb_guid, pmf.meta_value AS attached_file
                FROM "SIKype_postmeta" pm
                INNER JOIN "SIKype_posts" att
                    ON att."ID" = NULLIF(regexp_replace(pm.meta_value, '[^0-9]', '', 'g'), '')::bigint
                    AND att.post_type = 'attachment'
                LEFT JOIN "SIKype_postmeta" pmf
                    ON pmf.post_id = att."ID" AND pmf.meta_key = '_wp_attached_file'
                WHERE pm.post_id = p."ID" AND pm.meta_key = '_thumbnail_id'
                LIMIT 1
            ) thumb ON true
            LEFT JOIN LATERAL (
                SELECT COALESCE(array_agg(DISTINCT t.name ORDER BY t.name), ARRAY[]::text[]) AS etiquetas
                FROM "SIKype_term_relationships" tr2
                INNER JOIN "SIKype_term_taxonomy" tt2
                    ON tt2.term_taxonomy_id = tr2.term_taxonomy_id AND tt2.taxonomy = 'post_tag'
                INNER JOIN "SIKype_terms" t ON t.term_id = tt2.term_id
                WHERE tr2.object_id = p."ID"
            ) tags ON true
            WHERE p.post_type = 'post'
              AND p.post_status NOT IN ('trash', 'auto-draft', 'inherit')
              AND tt.term_taxonomy_id IN ({$allCategoryIds})
              {$extraWhere}
        SQL;
    }

    /**
     * @return array{0: string, 1: list<mixed>}
     */
    /**
     * @param  array{ca?: ?string, pemis?: ?string, prog?: ?string, servicio?: ?string}|null  $facetSlugs
     * @return array{0: string, 1: list<mixed>}
     */
    private function filterBindings(?string $search, ?string $postStatus, ?array $facetSlugs = null): array
    {
        $clauses = [];
        $bindings = [];

        if ($search !== null && trim($search) !== '') {
            $clauses[] = 'AND p.post_title ILIKE ?';
            $bindings[] = '%'.trim($search).'%';
        }

        if ($postStatus !== null && in_array($postStatus, self::ADMIN_STATUSES, true)) {
            $clauses[] = 'AND p.post_status = ?';
            $bindings[] = $postStatus;
        }

        if ($facetSlugs !== null) {
            foreach (
                [
                    'ca' => 'ca',
                    'pemis' => 'pemis',
                    'prog' => 'programas',
                    'servicio' => 'servicios',
                ] as $param => $group
            ) {
                $slug = isset($facetSlugs[$param]) ? trim((string) $facetSlugs[$param]) : '';
                if ($slug === '') {
                    continue;
                }
                [$facetSql, $facetBindings] = $this->sqlExistsForFacetTermNames(
                    $this->etiquetaCatalog->termNamesForFacetSlug($group, $slug),
                );
                $clauses[] = $facetSql;
                $bindings = array_merge($bindings, $facetBindings);
            }
        }

        return [implode(' ', $clauses), $bindings];
    }

    /**
     * @param  list<string>  $termNames
     * @return array{0: string, 1: list<string>}
     */
    private function sqlExistsForFacetTermNames(array $termNames): array
    {
        $termNames = array_values(array_unique(array_filter(array_map(
            static fn (string $n) => trim($n),
            $termNames,
        ))));

        if ($termNames === []) {
            return ['AND FALSE', []];
        }

        $excludeFacetCategoryIds = WpEntradaCategories::sqlExcludedFacetCategoryIds();
        $placeholders = implode(', ', array_fill(0, count($termNames), '?'));

        $sql = <<<SQL
            AND EXISTS (
                SELECT 1
                FROM "SIKype_term_relationships" trf
                INNER JOIN "SIKype_term_taxonomy" ttf ON ttf.term_taxonomy_id = trf.term_taxonomy_id
                INNER JOIN "SIKype_terms" tf ON tf.term_id = ttf.term_id
                WHERE trf.object_id = p."ID"
                  AND tf.name IN ({$placeholders})
                  AND (
                        ttf.taxonomy = 'post_tag'
                        OR (
                            ttf.taxonomy = 'category'
                            AND ttf.term_taxonomy_id NOT IN ({$excludeFacetCategoryIds})
                        )
                  )
            )
        SQL;

        return [$sql, $termNames];
    }
}