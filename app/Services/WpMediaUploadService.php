<?php

namespace App\Services;

use App\Support\AdminImageRef;
use App\Support\WpPostMeta;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\App;

/**
 * Sube binarios solo cuando no existen (hash); carpeta por post WP.
 */
class WpMediaUploadService
{
    private const PUBLIC_WP_BASE = 'https://artecoin.es/wp-content/uploads/';

    private const HASH_META_KEY = '_artecoin_content_hash';

    /**
     * @return array{path: string, url: string, attachment_id: int, reused: bool}
     */
    public function storeImage(UploadedFile $file, ?int $wpPostId = null, string $folder = 'proyectos'): array
    {
        $hash = hash_file('sha256', $file->getRealPath() ?: '') ?: Str::random(32);
        $reused = $this->findByContentHash($hash);
        if ($reused !== null) {
            return array_merge($reused, ['reused' => true]);
        }

        $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
            $ext = 'jpg';
        }

        $basename = Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME));
        if ($basename === '') {
            $basename = 'imagen';
        }
        $filename = $basename.'-'.substr($hash, 0, 8).'.'.$ext;

        if ($wpPostId !== null) {
            $relative = $folder.'/'.$wpPostId.'/'.$filename;
            $diskDir = 'wp-uploads/'.$folder.'/'.$wpPostId;
        } else {
            $subdir = now('Europe/Madrid')->format('Y/m');
            $relative = $subdir.'/'.$filename;
            $diskDir = 'wp-uploads/'.$subdir;
        }

        Storage::disk('public')->putFileAs($diskDir, $file, $filename);

        $attachmentId = $this->insertAttachment($relative, $file->getMimeType() ?: 'image/jpeg', $hash);

        return [
            'path' => $relative,
            'url' => $this->publicUrlForRelative($relative),
            'attachment_id' => $attachmentId,
            'reused' => false,
        ];
    }

    public function setFeaturedAttachment(int $wpPostId, int $attachmentId): void
    {
        DB::table('SIKype_postmeta')->updateOrInsert(
            ['post_id' => $wpPostId, 'meta_key' => '_thumbnail_id'],
            ['meta_value' => (string) $attachmentId],
        );
    }

    /**
     * Enlaza destacada por ruta relativa WP sin subir de nuevo.
     */
    public function setFeaturedByRelativePath(int $wpPostId, string $ref): void
    {
        if (AdminImageRef::isExternalUrl($ref)) {
            WpPostMeta::set($wpPostId, '_artecoin_featured_url', $ref);

            return;
        }

        $relativePath = AdminImageRef::toStoragePath($ref);
        if ($relativePath === '' || AdminImageRef::isExternalUrl($relativePath)) {
            return;
        }

        $existing = DB::selectOne(
            'SELECT p."ID" AS id FROM "SIKype_posts" p
             INNER JOIN "SIKype_postmeta" pm ON pm.post_id = p."ID" AND pm.meta_key = ?
             WHERE pm.meta_value = ? AND p.post_type = ?
             LIMIT 1',
            ['_wp_attached_file', $relativePath, 'attachment'],
        );

        if ($existing !== null) {
            $this->setFeaturedAttachment($wpPostId, (int) $existing->id);

            return;
        }

        $attachmentId = $this->insertAttachment($relativePath, $this->guessMime($relativePath), null);
        $this->setFeaturedAttachment($wpPostId, $attachmentId);
    }

    /**
     * @return ?array{path: string, url: string, attachment_id: int}
     */
    private function findByContentHash(string $hash): ?array
    {
        $row = DB::selectOne(
            'SELECT p."ID" AS id, pmf.meta_value AS attached_file
             FROM "SIKype_postmeta" pmh
             INNER JOIN "SIKype_posts" p ON p."ID" = pmh.post_id AND p.post_type = ?
             INNER JOIN "SIKype_postmeta" pmf ON pmf.post_id = p."ID" AND pmf.meta_key = ?
             WHERE pmh.meta_key = ? AND pmh.meta_value = ?
             LIMIT 1',
            ['attachment', '_wp_attached_file', self::HASH_META_KEY, $hash],
        );

        if ($row === null) {
            return null;
        }

        $path = ltrim((string) ($row->attached_file ?? ''), '/');
        if ($path === '') {
            return null;
        }

        return [
            'path' => $path,
            'url' => $this->publicUrlForRelative($path),
            'attachment_id' => (int) $row->id,
        ];
    }

    /** URL servible en navegador: disco `public` en local, WP en producción remota. */
    private function publicUrlForRelative(string $relative): string
    {
        $relative = ltrim($relative, '/');
        if ($relative === '') {
            return '';
        }

        $diskRelative = 'wp-uploads/'.$relative;
        $onDisk = Storage::disk('public')->exists($diskRelative);
        if ($onDisk && $this->preferLocalStorageUrl()) {
            return Storage::disk('public')->url($diskRelative);
        }

        return self::PUBLIC_WP_BASE.$relative;
    }

    private function preferLocalStorageUrl(): bool
    {
        if (filter_var(env('ARTECOIN_MEDIA_LOCAL_URL', false), FILTER_VALIDATE_BOOL)) {
            return true;
        }

        return App::environment('local', 'testing');
    }

    private function insertAttachment(string $relativePath, string $mime, ?string $contentHash): int
    {
        $nowGmt = now('UTC')->format('Y-m-d H:i:s');
        $nowLocal = now('Europe/Madrid')->format('Y-m-d H:i:s');
        $guid = self::PUBLIC_WP_BASE.$relativePath;
        $title = basename($relativePath);

        $row = DB::selectOne(
            <<<'SQL'
            INSERT INTO "SIKype_posts" (
                post_author, post_date, post_date_gmt, post_content, post_title, post_excerpt,
                post_status, comment_status, ping_status, post_password, post_name,
                to_ping, pinged, post_modified, post_modified_gmt, post_content_filtered,
                post_parent, guid, menu_order, post_type, post_mime_type, comment_count
            ) VALUES (
                1, ?, ?, '', ?, '',
                'inherit', 'open', 'closed', '', ?,
                '', '', ?, ?, '',
                0, ?, 0, 'attachment', ?, 0
            )
            RETURNING "ID" AS id
            SQL,
            [
                $nowLocal, $nowGmt, $title,
                pathinfo($relativePath, PATHINFO_FILENAME),
                $nowLocal, $nowGmt,
                $guid, $mime,
            ],
        );

        $id = (int) ($row->id ?? 0);

        $meta = [
            ['post_id' => $id, 'meta_key' => '_wp_attached_file', 'meta_value' => $relativePath],
        ];
        if ($contentHash !== null) {
            $meta[] = ['post_id' => $id, 'meta_key' => self::HASH_META_KEY, 'meta_value' => $contentHash];
        }
        DB::table('SIKype_postmeta')->insert($meta);

        return $id;
    }

    private function guessMime(string $relativePath): string
    {
        $ext = strtolower(pathinfo($relativePath, PATHINFO_EXTENSION));

        return match ($ext) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            default => 'image/jpeg',
        };
    }
}