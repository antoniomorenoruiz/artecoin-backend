<?php

require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Support\WpPostMeta;

$dec = json_decode(WpPostMeta::elementorData(5970), true);
$types = [];
function walk($nodes, $depth = 0) {
    global $types;
    foreach ($nodes as $n) {
        if (!is_array($n)) continue;
        $wt = $n['widgetType'] ?? null;
        if ($wt) $types[$wt] = ($types[$wt] ?? 0) + 1;
        $s = $n['settings'] ?? [];
        if ($wt === 'icon-box' || $wt === 'image-box') {
            echo "=== $wt ===\n";
            echo json_encode(array_intersect_key($s, array_flip(['title_text','description_text','selected_icon','primary_color','title_size','position'])), JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";
        }
        if ($wt === 'html' && is_string($s['html'] ?? null) && (str_contains($s['html'], '88') || str_contains($s['html'], 'i-artecoin'))) {
            echo "=== html widget ===\n".substr($s['html'], 0, 1500)."\n\n";
        }
        if (isset($n['elements'])) walk($n['elements'], $depth+1);
    }
}
walk($dec ?? []);
print_r($types);