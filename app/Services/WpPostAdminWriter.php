<?php

namespace App\Services;

use App\Support\AdminImageRef;
use App\Support\EntradaImage;
use App\Support\WpEntradaCategories;
use App\Support\WpEtiquetasCatalog;
use App\Support\WpEntradaProyectoBlocksParser;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Escritura acotada en SIKype_posts.
 *
 * Campos que modifica: post_title, post_excerpt, post_content, post_status,
 * post_date, post_date_gmt, post_modified*, relación de categoría (alta) y
 * opcionalmente post_tag vía etiquetas. No toca meta Elementor ni _elementor_*.
 */
class WpPostAdminWriter
{
    private const SITE_TZ = 'Europe/Madrid';

    public function __construct(
        private readonly WpMediaUploadService $media,
    ) {}

    /**
     * @param  array{
     *   tipo: string,
     *   titulo: string,
     *   subtitulo_html?: ?string,
     *   cuerpo_html?: ?string,
     *   publish_at?: ?string,
     *   post_status?: ?string,
     *   etiquetas?: list<string>
     * }  $payload
     */
    public function create(array $payload): int
    {
        $publishAtIso = $payload['publish_at'] ?? Carbon::now(self::SITE_TZ)->toIso8601String();
        $dates = $this->resolveDates($publishAtIso);
        $status = $this->resolvePostStatus(
            $payload['post_status'] ?? null,
            $dates['gmt'],
        );

        $nowGmt = Carbon::now('UTC')->format('Y-m-d H:i:s');
        $nowLocal = Carbon::now(self::SITE_TZ)->format('Y-m-d H:i:s');

        $excerpt = $this->plainExcerpt($payload['subtitulo_html'] ?? null);
        $content = (string) ($payload['cuerpo_html'] ?? '');

        $slug = Str::slug($payload['titulo']).'-'.Str::lower(Str::random(4));

        $inserted = DB::selectOne(
            <<<'SQL'
            INSERT INTO "SIKype_posts" (
                post_author, post_date, post_date_gmt, post_content, post_title, post_excerpt,
                post_status, comment_status, ping_status, post_password, post_name,
                to_ping, pinged, post_modified, post_modified_gmt, post_content_filtered,
                post_parent, guid, menu_order, post_type, post_mime_type, comment_count
            ) VALUES (
                1, ?, ?, ?, ?, ?,
                ?, 'closed', 'closed', '', ?,
                '', '', ?, ?, '',
                0, '', 0, 'post', '', 0
            )
            RETURNING "ID" AS id
            SQL,
            [
                $dates['local'], $dates['gmt'], $content, $payload['titulo'], $excerpt,
                $status, $slug,
                $nowLocal, $nowGmt,
            ],
        );

        $id = (int) ($inserted->id ?? 0);

        DB::update(
            'UPDATE "SIKype_posts" SET guid = ? WHERE "ID" = ?',
            ['https://artecoin.es/?p='.$id, $id]
        );

        $termTaxonomyId = WpEntradaCategories::defaultTermTaxonomyIdForTipo($payload['tipo']);
        $this->ensureCategory($id, $termTaxonomyId);
        $this->syncTags($id, $payload['etiquetas'] ?? []);

        return $id;
    }

    /**
     * @param  array{
     *   titulo?: string,
     *   subtitulo_html?: ?string,
     *   cuerpo_html?: ?string,
     *   publish_at?: string,
     *   post_status?: ?string,
     *   etiquetas?: list<string>,
     *   featured_image?: ?string,
     *   video_url?: ?string,
     *   galeria?: list<string>
     * }  $payload
     */
    public function update(int $wpPostId, array $payload): void
    {
        $existingRow = DB::selectOne(
            'SELECT post_title, post_content FROM "SIKype_posts" WHERE "ID" = ? LIMIT 1',
            [$wpPostId],
        );
        $existingContent = (string) ($existingRow->post_content ?? '');
        $postTitle = (string) ($existingRow->post_title ?? '');

        $fields = [];
        $bindings = [];

        if (isset($payload['titulo'])) {
            $fields[] = 'post_title = ?';
            $bindings[] = $payload['titulo'];
            $postTitle = $payload['titulo'];
        }

        if (array_key_exists('subtitulo_html', $payload)) {
            $fields[] = 'post_excerpt = ?';
            $bindings[] = $this->plainExcerpt($payload['subtitulo_html']);
        }

        $contentDirty = false;
        $mergedContent = $existingContent;

        if (array_key_exists('cuerpo_html', $payload)) {
            $narrative = (string) ($payload['cuerpo_html'] ?? '');
            $isProyecto = $this->postIsProyecto($wpPostId);
            $mergedContent = $isProyecto
                ? WpEntradaProyectoBlocksParser::mergeAdminNarrative($existingContent, $narrative, $postTitle)
                : $narrative;
            $contentDirty = true;
        }

        if (array_key_exists('video_url', $payload) && $payload['video_url'] !== null && $payload['video_url'] !== '') {
            $mergedContent = WpEntradaProyectoBlocksParser::applyVideoUrl($mergedContent, (string) $payload['video_url']);
            $contentDirty = true;
        }

        if (array_key_exists('galeria', $payload) && is_array($payload['galeria']) && $payload['galeria'] !== []) {
            $normalized = array_values(array_filter(array_map(
                static function (string $p): string {
                    if (AdminImageRef::isExternalUrl($p)) {
                        return trim($p);
                    }

                    return EntradaImage::toFilename($p) ?: AdminImageRef::toStoragePath($p);
                },
                $payload['galeria'],
            )));
            $paths = AdminImageRef::dedupeList($normalized);
            if ($paths !== []) {
                $mergedContent = WpEntradaProyectoBlocksParser::applyGalleryPaths($mergedContent, $paths);
                $contentDirty = true;
            }
        }

        if ($contentDirty) {
            $fields[] = 'post_content = ?';
            $bindings[] = $mergedContent;
        }

        if (isset($payload['publish_at'])) {
            $dates = $this->resolveDates($payload['publish_at']);
            $fields[] = 'post_date = ?';
            $bindings[] = $dates['local'];
            $fields[] = 'post_date_gmt = ?';
            $bindings[] = $dates['gmt'];

            $status = $this->resolvePostStatus(
                $payload['post_status'] ?? null,
                $dates['gmt'],
            );
            $fields[] = 'post_status = ?';
            $bindings[] = $status;
        } elseif (isset($payload['post_status'])) {
            $fields[] = 'post_status = ?';
            $bindings[] = $this->normalizeRequestedStatus($payload['post_status']);
        }

        $nowGmt = Carbon::now('UTC')->format('Y-m-d H:i:s');
        $nowLocal = Carbon::now(self::SITE_TZ)->format('Y-m-d H:i:s');
        $fields[] = 'post_modified = ?';
        $bindings[] = $nowLocal;
        $fields[] = 'post_modified_gmt = ?';
        $bindings[] = $nowGmt;

        if ($fields === []) {
            return;
        }

        $bindings[] = $wpPostId;
        DB::update(
            'UPDATE "SIKype_posts" SET '.implode(', ', $fields).' WHERE "ID" = ?',
            $bindings,
        );

        if (isset($payload['etiquetas'])) {
            $this->syncTagsMerged($wpPostId, $payload['etiquetas']);
        }

        if (array_key_exists('featured_image', $payload) && $payload['featured_image'] !== null && $payload['featured_image'] !== '') {
            $ref = trim((string) $payload['featured_image']);
            if ($ref !== '' && AdminImageRef::isPersistedPath($ref)) {
                $this->media->setFeaturedByRelativePath($wpPostId, $ref);
            }
        }
    }

    private function postIsProyecto(int $wpPostId): bool
    {
        $proyectoIds = WpEntradaCategories::sqlIntList(WpEntradaCategories::PROYECTO_TERM_TAXONOMY_IDS);
        $row = DB::selectOne(
            "SELECT 1 FROM \"SIKype_term_relationships\" tr
             INNER JOIN \"SIKype_term_taxonomy\" tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
             WHERE tr.object_id = ? AND tt.taxonomy = 'category'
               AND tt.term_taxonomy_id IN ({$proyectoIds})
             LIMIT 1",
            [$wpPostId],
        );

        return $row !== null;
    }

    public function moveToTrash(int $wpPostId): void
    {
        $nowGmt = Carbon::now('UTC')->format('Y-m-d H:i:s');
        $nowLocal = Carbon::now(self::SITE_TZ)->format('Y-m-d H:i:s');

        DB::update(
            'UPDATE "SIKype_posts" SET post_status = ?, post_modified = ?, post_modified_gmt = ? WHERE "ID" = ?',
            ['trash', $nowLocal, $nowGmt, $wpPostId],
        );
    }

    /**
     * @return array{local: string, gmt: string}
     */
    private function resolveDates(string $publishAtIso): array
    {
        $at = Carbon::parse($publishAtIso)->timezone(self::SITE_TZ);

        return [
            'local' => $at->format('Y-m-d H:i:s'),
            'gmt' => $at->utc()->format('Y-m-d H:i:s'),
        ];
    }

    private function resolvePostStatus(?string $requested, string $postDateGmt): string
    {
        if ($requested !== null && $requested !== '') {
            $normalized = $this->normalizeRequestedStatus($requested);
            if (in_array($normalized, ['draft', 'private', 'pending'], true)) {
                return $normalized;
            }
            if ($normalized === 'future') {
                return 'future';
            }
            if ($normalized === 'publish') {
                return 'publish';
            }
        }

        $publishUtc = Carbon::parse($postDateGmt, 'UTC');
        if ($publishUtc->isFuture()) {
            return 'future';
        }

        return 'publish';
    }

    private function normalizeRequestedStatus(string $status): string
    {
        return match ($status) {
            'draft', 'private', 'pending', 'future', 'publish' => $status,
            'scheduled' => 'future',
            'published' => 'publish',
            default => 'publish',
        };
    }

    private function plainExcerpt(?string $htmlOrText): string
    {
        if ($htmlOrText === null || trim($htmlOrText) === '') {
            return '';
        }

        return trim(strip_tags($htmlOrText));
    }

    private function ensureCategory(int $postId, int $termTaxonomyId): void
    {
        $exists = DB::selectOne(
            'SELECT 1 FROM "SIKype_term_relationships" WHERE object_id = ? AND term_taxonomy_id = ? LIMIT 1',
            [$postId, $termTaxonomyId],
        );
        if ($exists !== null) {
            return;
        }

        DB::table('SIKype_term_relationships')->insert([
            'object_id' => $postId,
            'term_taxonomy_id' => $termTaxonomyId,
            'term_order' => 0,
        ]);

        DB::update(
            'UPDATE "SIKype_term_taxonomy" SET count = count + 1 WHERE term_taxonomy_id = ?',
            [$termTaxonomyId],
        );
    }

    /**
     * Conserva etiquetas WP ajenas al catálogo hemeroteca (no borrarlas en PATCH parcial).
     *
     * @param  list<string>  $managedTags
     */
    private function syncTagsMerged(int $postId, array $managedTags): void
    {
        $managedTags = array_values(array_unique(array_filter(array_map(
            static fn (string $t) => trim($t),
            $managedTags,
        ))));

        $current = $this->currentPostTagNames($postId);
        $preserved = [];
        foreach ($current as $name) {
            if (! WpEtiquetasCatalog::isManagedLabel($name)) {
                $preserved[] = $name;
            }
        }

        $merged = array_values(array_unique(array_merge($preserved, $managedTags)));
        $this->syncTags($postId, $merged);
    }

    /**
     * @return list<string>
     */
    private function currentPostTagNames(int $postId): array
    {
        $rows = DB::select(
            'SELECT t.name FROM "SIKype_terms" t
             INNER JOIN "SIKype_term_taxonomy" tt ON tt.term_id = t.term_id AND tt.taxonomy = ?
             INNER JOIN "SIKype_term_relationships" tr ON tr.term_taxonomy_id = tt.term_taxonomy_id
             WHERE tr.object_id = ?
             ORDER BY t.name',
            ['post_tag', $postId],
        );

        return array_map(static fn ($r) => (string) $r->name, $rows);
    }

    /**
     * @param  list<string>  $tags
     */
    private function syncTags(int $postId, array $tags): void
    {
        $tags = array_values(array_unique(array_filter(array_map(
            static fn (string $t) => trim($t),
            $tags,
        ))));

        DB::statement(
            <<<'SQL'
            DELETE FROM "SIKype_term_relationships" tr
            USING "SIKype_term_taxonomy" tt
            WHERE tr.object_id = ?
              AND tr.term_taxonomy_id = tt.term_taxonomy_id
              AND tt.taxonomy = 'post_tag'
            SQL,
            [$postId],
        );

        foreach ($tags as $name) {
            if ($name === '') {
                continue;
            }
            $term = DB::selectOne(
                'SELECT t.term_id, tt.term_taxonomy_id FROM "SIKype_terms" t
                 INNER JOIN "SIKype_term_taxonomy" tt ON tt.term_id = t.term_id AND tt.taxonomy = ?
                 WHERE t.name = ? LIMIT 1',
                ['post_tag', $name],
            );

            if ($term === null) {
                $termId = (int) DB::table('SIKype_terms')->insertGetId([
                    'name' => $name,
                    'slug' => Str::slug($name),
                    'term_group' => 0,
                ], 'term_id');

                $ttId = (int) DB::table('SIKype_term_taxonomy')->insertGetId([
                    'term_id' => $termId,
                    'taxonomy' => 'post_tag',
                    'description' => '',
                    'parent' => 0,
                    'count' => 0,
                ], 'term_taxonomy_id');
            } else {
                $ttId = (int) $term->term_taxonomy_id;
            }

            DB::table('SIKype_term_relationships')->insert([
                'object_id' => $postId,
                'term_taxonomy_id' => $ttId,
                'term_order' => 0,
            ]);
        }
    }
}