<?php
require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Services\WpEntradaReader;

$reader = app(WpEntradaReader::class);
$page = 1;
$rows = [];
$total = 0;
do {
    $p = $reader->paginatePublic('proyecto', 100, $page);
    $total = $p->total();
    foreach ($p->items() as $row) {
        $rows[] = ['wpId' => (int) $row->wp_post_id, 'titulo' => (string) $row->titulo];
    }
    $page++;
} while (count($rows) < $total && $p->hasMorePages());

usort($rows, fn ($a, $b) => $b['wpId'] <=> $a['wpId']);
echo '| wpId | título |' . "\n|------|--------|\n";
foreach ($rows as $r) {
    $t = str_replace('|', '/', $r['titulo']);
  if (mb_strlen($t) > 72) {
      $t = mb_substr($t, 0, 69) . '…';
  }
    echo '| '.$r['wpId'].' | '.$t." |\n";
}