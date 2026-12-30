<?php

namespace App\Support;

final class WpEntradaAdminPresenter
{
    /**
     * @param  object{
     *     wp_post_id: int|string,
     *     tipo: string,
     *     titulo: string,
     *     post_excerpt?: string|null,
     *     post_content?: string|null,
     *     post_date_gmt: string,
     *     post_status?: string,
     *     thumb_guid?: string|null,
     *     attached_file?: string|null,
     *     etiquetas?: array<int, string>|string|null
     * }  $row
     * @return array<string, mixed>
     */
    public static function toListItem(object $row): array
    {
        $card = WpEntradaPresenter::toListCard($row);
        $wpStatus = (string) ($row->post_status ?? 'publish');
        $postDateGmt = self::resolvePostDateGmt($row);

        return array_merge($card, [
            'post_status' => $wpStatus,
            'status' => self::adminStatusLabel($wpStatus, $postDateGmt),
            'publishAt' => $card['fecha'] ?? null,
            'publish_at' => $card['fecha'] ?? null,
            'etiqueta' => WpEntradaClassification::primaryLabel($card['etiquetas'] ?? []),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function toFormDetail(object $row): array
    {
        $detail = WpEntradaPresenter::toDetail($row);
        $wpPostId = (string) $row->wp_post_id;
        $wpStatus = (string) ($row->post_status ?? 'publish');
        $imageFile = $detail['imageFile'] ?? $detail['featured_image'] ?? '';
        $featuredOverride = WpPostMeta::get((int) $row->wp_post_id, '_artecoin_featured_url');
        if ($featuredOverride !== null && trim($featuredOverride) !== '') {
            $imageFile = trim($featuredOverride);
        }
        $etiquetas = $detail['etiquetas'] ?? [];

        $adminStatus = self::adminStatusLabel($wpStatus, $row->post_date_gmt);
        if ($adminStatus === 'published' && $wpStatus === 'future') {
            $wpStatus = 'publish';
        }

        return array_merge($detail, [
            'id' => (int) $row->wp_post_id,
            'wpPostId' => $wpPostId,
            'subtitulo' => strip_tags((string) ($detail['subtitulo_html'] ?? '')),
            'heroSubtitleHtml' => $detail['subtitulo_html'] ?? null,
            'bodyHtml' => $detail['cuerpo_html'] ?? null,
            'publishAt' => $detail['publish_at'] ?? null,
            'post_status' => $wpStatus,
            'status' => $adminStatus,
            'etiqueta' => WpEntradaClassification::primaryLabel($etiquetas),
            'etiquetas' => $etiquetas,
            'imageFile' => $imageFile,
            'featuredImage' => $imageFile,
            'galeria' => $detail['galeria'] ?? [],
            'video_url' => $detail['video_url'] ?? null,
            'proyecto' => $detail['proyecto_extra'] ?? null,
        ]);
    }

    private static function resolvePostDateGmt(object $row): string
    {
        $gmt = $row->post_date_gmt ?? null;
        if (is_string($gmt) && trim($gmt) !== '') {
            return $gmt;
        }
        $local = $row->post_date ?? null;
        if (is_string($local) && trim($local) !== '') {
            return $local;
        }

        return now()->toIso8601String();
    }

    private static function adminStatusLabel(string $wpStatus, string $postDateGmt): string
    {
        if ($wpStatus === 'draft') {
            return 'draft';
        }
        if ($wpStatus === 'future') {
            if (self::postDateGmtIsPast($postDateGmt)) {
                return 'published';
            }

            return 'scheduled';
        }
        if ($wpStatus === 'publish') {
            try {
                if (\Carbon\Carbon::parse($postDateGmt, 'UTC')->isFuture()) {
                    return 'scheduled';
                }
            } catch (\Throwable) {
                //
            }

            return 'published';
        }

        return $wpStatus;
    }

    private static function postDateGmtIsPast(string $postDateGmt): bool
    {
        try {
            return \Carbon\Carbon::parse($postDateGmt, 'UTC')->lte(\Carbon\Carbon::now('UTC'));
        } catch (\Throwable) {
            return false;
        }
    }
}