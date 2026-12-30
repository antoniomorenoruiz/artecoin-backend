<?php

require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Services\WpEntradaReader;
use App\Support\WpEntradaPresenter;

$ids = ['5970', '15442', '15476', '15315', '7452'];
$reader = app(WpEntradaReader::class);

foreach ($ids as $id) {
    $row = $reader->findPublicById($id);
    if ($row === null) {
        echo "=== $id MISSING ===\n\n";
        continue;
    }
    $d = WpEntradaPresenter::toDetail($row);
    $cuerpo = $d['cuerpo_html'] ?? '';
    preg_match_all('/<img[^>]+src=["\']([^"\']+)/i', $cuerpo, $imgs);
    $figures = $d['proyecto_extra']['figures'] ?? [];
    echo "=== $id tipo={$d['tipo']} ===\n";
    echo 'cuerpo_len='.strlen($cuerpo)."\n";
    echo 'stat_embed='.(str_contains($cuerpo, 'elementor-stat') ? 'y' : 'n')."\n";
    echo 'quote_embed='.(str_contains($cuerpo, 'elementor-quote') ? 'y' : 'n')."\n";
    echo 'figure_tags='.substr_count($cuerpo, '<figure').' img_tags='.count($imgs[1] ?? [])."\n";
    echo 'galeria='.count($d['galeria'] ?? []).' figures='.count($figures).' video='.(isset($d['video_url']) && $d['video_url'] ? 'y' : 'n')."\n";
    echo 'subtitulo_len='.strlen($d['subtitulo_html'] ?? '')."\n";
    if ($figures) {
        echo 'figure_vals: ';
        foreach ($figures as $f) {
            echo ($f['value'] ?? '?').' ';
        }
        echo "\n";
    }
    foreach (($imgs[1] ?? []) as $src) {
        echo '  img: '.$src."\n";
    }
    echo "\n";
}