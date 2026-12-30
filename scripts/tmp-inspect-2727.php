<?php
require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Services\WpEntradaReader;
use App\Support\WpEntradaProyectoBodyRecovery;
use App\Support\WpPostMeta;
use App\Support\WpEntradaPresenter;

$row = app(WpEntradaReader::class)->findPublicById('2727');
$el = WpPostMeta::elementorData(2727);
$rec = WpEntradaProyectoBodyRecovery::narrativeHtmlFromElementor($el);
echo 'recovered len: '.strlen($rec)."\n";
echo 'raw: '.$row->post_content."\n";
$d = WpEntradaPresenter::toDetail($row);
echo 'cuerpo len: '.strlen($d['cuerpo_html'])."\n";