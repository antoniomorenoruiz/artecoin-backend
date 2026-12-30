<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

final class WpPostMeta
{
    public static function get(int $wpPostId, string $metaKey): ?string
    {
        $value = DB::table('SIKype_postmeta')
            ->where('post_id', $wpPostId)
            ->where('meta_key', $metaKey)
            ->value('meta_value');

        return $value === null ? null : (string) $value;
    }

    public static function set(int $wpPostId, string $metaKey, string $metaValue): void
    {
        DB::table('SIKype_postmeta')->updateOrInsert(
            ['post_id' => $wpPostId, 'meta_key' => $metaKey],
            ['meta_value' => $metaValue],
        );
    }

    public static function elementorData(int $wpPostId): ?string
    {
        $value = DB::table('SIKype_postmeta')
            ->where('post_id', $wpPostId)
            ->where('meta_key', '_elementor_data')
            ->value('meta_value');

        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}