<?php
require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Support\WpPostMeta;
use App\Support\WpEntradaElementorBodyComposer;
use App\Services\WpEntradaReader;

$id = (int) ($argv[1] ?? 6050);
$row = app(WpEntradaReader::class)->findPublicById((string) $id);
$el = WpPostMeta::elementorData($id);
echo 'Has REDUCCION: '.(str_contains($el ?? '', 'REDUCCION_CONSUMO') ? 'yes' : 'no')."\n";
$detail = \App\Support\WpEntradaPresenter::toDetail($row);
echo 'Has stat embed: '.(str_contains($detail['cuerpo_html'], 'elementor-stat') ? 'yes' : 'no')."\n";
echo 'cuerpo len: '.strlen($detail['cuerpo_html'])."\n";
// find snippet around REDUCCION in elementor
if ($el && preg_match('/.{0,80}REDUCCION_CONSUMO.{0,200}/s', $el, $m)) {
    echo "snippet: ".substr($m[0], 0, 280)."\n";
}