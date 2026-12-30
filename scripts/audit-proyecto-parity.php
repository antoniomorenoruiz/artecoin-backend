<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Services\WpEntradaReader;
use App\Support\WpEntradaProyectoParityAuditor;

$reader = app(WpEntradaReader::class);
$page = 1;
$perPage = 100;
$rows = [];
$total = 0;

do {
    $paginator = $reader->paginatePublic('proyecto', $perPage, $page);
    $total = $paginator->total();
    foreach ($paginator->items() as $row) {
        $rows[] = $row;
    }
    $page++;
} while (count($rows) < $total && $paginator->hasMorePages());

$outPath = dirname(__DIR__).'/storage/app/audit-proyecto-parity.json';
$results = [];
$counts = ['OK' => 0, 'WARN' => 0, 'FAIL' => 0];

foreach ($rows as $row) {
    $r = WpEntradaProyectoParityAuditor::auditRow($row);
    $counts[$r['estado']]++;
    $results[] = $r;
}

$summary = [
    'generated_at' => gmdate('c'),
    'total_proyectos' => count($rows),
    'counts' => $counts,
    'fail_pct' => count($rows) ? round(100 * $counts['FAIL'] / count($rows), 2) : 0,
    'results' => $results,
];

file_put_contents($outPath, json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

echo 'Total proyectos: '.count($rows).PHP_EOL;
echo 'OK='.$counts['OK'].' WARN='.$counts['WARN'].' FAIL='.$counts['FAIL'].PHP_EOL;
echo 'Written: '.$outPath.PHP_EOL;