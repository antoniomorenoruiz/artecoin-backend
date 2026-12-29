<?php

namespace App\Services;

use App\Support\WpEntradaCategories;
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
     *   etiquetas?: list<string>
     * }  $payload
     */
    public function update(int $wpPostId, array $payload): void
    {
        $fields = [];
        $bindings = [];

        if (isset($payload['titulo'])) {
            $fields[] = 'post_title = ?';
            $bindings[] = $payload['titulo'];
        }

        if (array_key_exists('subtitulo_html', $payload)) {
            $fields[] = 'post_excerpt = ?';
            $bindings[] = $this->plainExcerpt($payload['subtitulo_html']);
        }

        if (array_key_exists('cuerpo_html', $payload)) {
            $fields[] = 'post_content = ?';
            $bindings[] = (string) ($payload['cuerpo_html'] ?? '');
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
            $this->syncTags($wpPostId, $payload['etiquetas']);
        }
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