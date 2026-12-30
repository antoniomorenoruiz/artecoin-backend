<?php
require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Support\WpPostMeta;
use App\Support\WpEntradaElementorBodyComposer;
use App\Support\WpEntradaArticleParser;
use App\Services\WpEntradaReader;

$row = app(WpEntradaReader::class)->findPublicById('2671');
$el = WpPostMeta::elementorData(2671);
$parsed = WpEntradaArticleParser::parse($row->post_content ?? '', (string) $row->titulo);
$c = WpEntradaElementorBodyComposer::compose($el, $parsed['cuerpo_html']);
$c = WpEntradaElementorBodyComposer::ensureStatEmbed($c, $el);
echo 'after ensure: '.(str_contains($c, 'elementor-stat')?'y':'n')."\n";
echo 'json has REDUCCION: '.(str_contains($el, 'REDUCCION')?'y':'n')."\n";
echo 'json has %: '.(preg_match('/\d+.*%/', $el)?'y':'n')."\n";
if (preg_match('/REDUCCION[^"]+/', $el, $m)) {
    echo $m[0]."\n";
}