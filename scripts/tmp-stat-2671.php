<?php
require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Support\WpPostMeta;

$el = WpPostMeta::elementorData(2671);
$decoded = json_decode($el, true);
function findReduc(array $nodes, string $path = ''): void {
    foreach ($nodes as $i => $node) {
        if (!is_array($node)) continue;
        $sub = json_encode($node);
        if (str_contains($sub, 'REDUCCION_CONSUMO')) {
            echo "REDUCCION at $path[$i] elType=".($node['elType']??'')."\n";
            if (($node['elType']??'')==='container') {
                $plain = strip_tags(json_encode($node));
                echo ' has %: '.(preg_match('/\d+\s*%/', $plain)?'y':'n').' len='.strlen($plain)."\n";
            }
        }
        if (isset($node['elements'])) findReduc($node['elements'], $path."[$i].");
    }
}
findReduc($decoded);