<?php

require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Support\WpPostMeta;

$dec = json_decode(WpPostMeta::elementorData(5970), true);

function dumpWidgets(array $nodes, int $depth = 0): void
{
    foreach ($nodes as $n) {
        if (!is_array($n)) {
            continue;
        }
        $wt = $n['widgetType'] ?? null;
        $s = $n['settings'] ?? [];
        if ($wt === 'text-editor' && is_string($s['editor'] ?? null)) {
            $ed = $s['editor'];
            if (
                str_contains($ed, '88')
                || str_contains($ed, 'Nuestro objetivo')
                || str_contains($ed, 'i-artecoin')
                || str_contains($ed, 'acn-')
            ) {
                echo str_repeat('=', 60)."\nWIDGET text-editor id=".($n['id'] ?? '?')."\n";
                echo substr($ed, 0, 4000)."\n\n";
            }
        }
        if ($wt === 'heading' && is_string($s['title'] ?? null)) {
            if (str_contains($s['title'], 'Nuestro objetivo') || str_contains($s['title'], '88')) {
                echo str_repeat('=', 60)."\nWIDGET heading\n";
                echo json_encode($s, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)."\n\n";
            }
        }
        if (isset($n['elements'])) {
            dumpWidgets($n['elements'], $depth + 1);
        }
    }
}

dumpWidgets($dec ?? []);