<?php

namespace App\Services;

use App\Support\WpEntradaCategories;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class WpEntradaReader
{
    public function __construct(
        private readonly WpDueScheduledPostPublisher $duePublisher,
        private readonly WpEtiquetaCatalogReader $etiquetaCatalog,
    ) {}
    /** WP `category` term_taxonomy_id — actualidad + legado «Noticias». */
    private const array NOTICIA_CATEGORY_IDS = [1, 11, 55, 137];

    /** WP `category` term_taxonomy_id — proyectos actuales y legado «PROYECTO». */
    private const array PROYECTO_CATEGORY_IDS = [4, 12];

    private static function sqlIntList(array $ids): string
    {
        return implode(', ', array_map('intval', $ids));
    }

    /** @return list<int> */
    private static function allEntradaCategoryIds(): array
    {
        return array_values(array_unique(array_merge(
            self::NOTICIA_CATEGORY_IDS,
            self::PROYECTO_CATEGORY_IDS,
        )));
    }

    /**
     * @return LengthAwarePaginator<int, object>
     */
    /**
     * Proyectos publicados cuya clasificación incluye el slug de servicio (hemerotecaFacet.servicios).
     *
     * @return LengthAwarePaginator<int, object>
     */
    public function paginatePublicProyectosByServicioSlug(
        string $servicioSlug,
        int $perPage,
        int $page,
    ): LengthAwarePaginator {
        $termNames = $this->etiquetaCatalog->termNamesForServicioSlug($servicioSlug);

        // Paridad shortcode `artecoin_servicio_proyectos`: etiqueta servicio, noticia o proyecto.
        return $this->paginatePublic(null, $perPage, $page, $termNames);
    }

    /**
     * @param  list<string>  $facetTermNames  Si no vacío, filtra entradas con alguna de esas etiquetas WP.
     * @return LengthAwarePaginator<int, object>
     */
    public function paginatePublic(
        ?string $tipo,
        int $perPage,
        int $page,
        ?array $facetTermNames = null,
    ): LengthAwarePaginator {
        $this->duePublisher->publishDuePosts();

        $perPage = max(1, min(100, $perPage));
        $page = max(1, $page);

        [$having, $havingBindings] = $this->havingForTipo($tipo);
        [$facetSql, $facetBindings] = $this->sqlFacetTermNamesFilter($facetTermNames);

        $proyectoIds = self::sqlIntList(self::PROYECTO_CATEGORY_IDS);
        $allCategoryIds = self::sqlIntList(self::allEntradaCategoryIds());
        $excludeFacetCategoryIds = WpEntradaCategories::sqlExcludedFacetCategoryIds();

        $visibility = <<<'SQL'
            p.post_type = 'post'
            AND p.post_status IN ('publish', 'future')
            AND p.post_date_gmt <= NOW()
        SQL;

        $countSql = <<<SQL
            SELECT COUNT(*) AS aggregate FROM (
                SELECT p."ID"
                FROM "SIKype_posts" p
                INNER JOIN "SIKype_term_relationships" tr ON tr.object_id = p."ID"
                INNER JOIN "SIKype_term_taxonomy" tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
                    AND tt.taxonomy = 'category'
                WHERE {$visibility}
                  AND tt.term_taxonomy_id IN ({$allCategoryIds})
                  {$facetSql}
                GROUP BY p."ID"
                {$having}
            ) counted
        SQL;

        $countBindings = array_merge($havingBindings, $facetBindings);
        $total = (int) (DB::selectOne($countSql, $countBindings)->aggregate ?? 0);

        $offset = ($page - 1) * $perPage;
        $dataBindings = array_merge(
            $havingBindings,
            $facetBindings,
            [$perPage, $offset]
        );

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
                p.post_date_gmt,
                p.post_status,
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
                SELECT COALESCE(array_agg(DISTINCT src.label ORDER BY src.label), ARRAY[]::text[]) AS etiquetas
                FROM (
                    SELECT t.name AS label
                    FROM "SIKype_term_relationships" tr2
                    INNER JOIN "SIKype_term_taxonomy" tt2 ON tt2.term_taxonomy_id = tr2.term_taxonomy_id
                    INNER JOIN "SIKype_terms" t ON t.term_id = tt2.term_id
                    WHERE tr2.object_id = p."ID"
                      AND (
                        tt2.taxonomy = 'post_tag'
                        OR (
                            tt2.taxonomy = 'category'
                            AND tt2.term_taxonomy_id NOT IN ({$excludeFacetCategoryIds})
                        )
                      )
                ) src
            ) tags ON true
            WHERE {$visibility}
              AND tt.term_taxonomy_id IN ({$allCategoryIds})
              {$facetSql}
            GROUP BY
                p."ID", p.post_title, p.post_excerpt, p.post_content,
                p.post_date_gmt, p.post_status, thumb.thumb_guid, thumb.attached_file, tags.etiquetas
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

    public function findPublicById(string $id): ?object
    {
        if (! ctype_digit($id)) {
            return null;
        }

        $wpPostId = (int) $id;
        $this->duePublisher->publishDuePosts($wpPostId);

        $proyectoIds = self::sqlIntList(self::PROYECTO_CATEGORY_IDS);
        $allCategoryIds = self::sqlIntList(self::allEntradaCategoryIds());
        $excludeFacetCategoryIds = WpEntradaCategories::sqlExcludedFacetCategoryIds();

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
                p.post_date_gmt,
                p.post_status,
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
                SELECT COALESCE(array_agg(DISTINCT src.label ORDER BY src.label), ARRAY[]::text[]) AS etiquetas
                FROM (
                    SELECT t.name AS label
                    FROM "SIKype_term_relationships" tr2
                    INNER JOIN "SIKype_term_taxonomy" tt2 ON tt2.term_taxonomy_id = tr2.term_taxonomy_id
                    INNER JOIN "SIKype_terms" t ON t.term_id = tt2.term_id
                    WHERE tr2.object_id = p."ID"
                      AND (
                        tt2.taxonomy = 'post_tag'
                        OR (
                            tt2.taxonomy = 'category'
                            AND tt2.term_taxonomy_id NOT IN ({$excludeFacetCategoryIds})
                        )
                      )
                ) src
            ) tags ON true
            WHERE p."ID" = ?
              AND p.post_type = 'post'
              AND p.post_status IN ('publish', 'future')
              AND p.post_date_gmt <= NOW()
              AND tt.term_taxonomy_id IN ({$allCategoryIds})
            GROUP BY
                p."ID", p.post_title, p.post_excerpt, p.post_content,
                p.post_date_gmt, p.post_status, thumb.thumb_guid, thumb.attached_file, tags.etiquetas
            LIMIT 1
        SQL;

        $row = DB::selectOne($sql, [$wpPostId]);

        return $row;
    }

    /**
     * @param  list<string>|null  $termNames  null = sin filtro; [] = sin coincidencias.
     * @return array{0: string, 1: list<string>}
     */
    private function sqlFacetTermNamesFilter(?array $termNames): array
    {
        if ($termNames === null) {
            return ['', []];
        }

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

    /**
     * @return array{0: string, 1: list<int>}
     */
    private function havingForTipo(?string $tipo): array
    {
        $noticiaIds = self::sqlIntList(self::NOTICIA_CATEGORY_IDS);
        $proyectoIds = self::sqlIntList(self::PROYECTO_CATEGORY_IDS);

        if ($tipo === 'proyecto') {
            return ["HAVING bool_or(tt.term_taxonomy_id IN ({$proyectoIds}))", []];
        }
        if ($tipo === 'noticia') {
            return [
                "HAVING bool_or(tt.term_taxonomy_id IN ({$noticiaIds})) AND NOT bool_or(tt.term_taxonomy_id IN ({$proyectoIds}))",
                [],
            ];
        }

        return ['', []];
    }
}