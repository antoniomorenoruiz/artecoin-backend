<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Publica entradas WP programadas cuya fecha GMT ya pasó (future → publish).
 * Mismo criterio que el listado público: post_date_gmt <= now(UTC).
 */
class WpDueScheduledPostPublisher
{
    public function publishDuePosts(?int $onlyWpPostId = null): int
    {
        $nowGmt = Carbon::now('UTC')->format('Y-m-d H:i:s');
        $nowLocal = Carbon::now('Europe/Madrid')->format('Y-m-d H:i:s');

        $sql = 'UPDATE "SIKype_posts"
             SET post_status = ?, post_modified = ?, post_modified_gmt = ?
             WHERE post_type = ?
               AND post_status = ?
               AND post_date_gmt <= ?';
        $bindings = ['publish', $nowLocal, $nowGmt, 'post', 'future', $nowGmt];

        if ($onlyWpPostId !== null) {
            $sql .= ' AND "ID" = ?';
            $bindings[] = $onlyWpPostId;
        }

        return DB::update($sql, $bindings);
    }
}