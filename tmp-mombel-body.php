<?php

require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Services\WpEntradaReader;
use App\Support\WpEntradaPresenter;
use Illuminate\Support\Facades\DB;

$wpId = 5970;
$row = app(WpEntradaReader::class)->findPublicById((string) $wpId);
$d = WpEntradaPresenter::toDetail($row);
$c = $d['cuerpo_html'];
echo "tipo={$row->tipo} len=".strlen($c)."\n\n";

if (preg_match_all('/.{0,200}(88\s*%|Nuestro objetivo).{0,200}/ius', $c, $m)) {
    foreach ($m[0] as $hit) {
        echo "HIT: $hit\n---\n";
    }
}

echo "\n=== fragment with h3/img ===\n";
if (preg_match('/<img[^>]+i-artecoin[\s\S]{0,1200}/i', $c, $im)) {
    echo $im[0]."\n";
}

$raw = DB::table('SIKype_posts')->where('ID', $wpId)->value('post_content');
if (preg_match('/.{0,150}(88\s*%|objetivo).{0,400}/ius', $raw, $rm)) {
    echo "\nRAW:\n".$rm[0]."\n";
}