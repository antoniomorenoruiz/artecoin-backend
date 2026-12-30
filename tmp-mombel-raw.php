<?php

require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Support\WpPostMeta;
use Illuminate\Support\Facades\DB;

$raw = DB::table('SIKype_posts')->where('ID', 5970)->value('post_content');
$pos = stripos($raw, '88');
echo substr($raw, max(0, $pos - 800), 2000);

$el = WpPostMeta::elementorData(5970);
$dec = json_decode($el, true);
function find88($nodes, &$out) {
    foreach ($nodes as $n) {
        if (!is_array($n)) continue;
        foreach (['editor','html','title_text','description_text'] as $k) {
            $v = $n['settings'][$k] ?? '';
            if (is_string($v) && str_contains($v, '88')) {
                $out[] = ($n['widgetType']??'?').': '.substr(strip_tags($v),0,120);
            }
        }
        if (isset($n['elements'])) find88($n['elements'], $out);
    }
}
$h = [];
find88($dec ?? [], $h);
echo "\n\nelementor 88 hits:\n".implode("\n", $h);