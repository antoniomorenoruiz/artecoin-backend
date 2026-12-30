<?php
require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Services\WpEntradaReader;
use App\Support\WpEntradaPresenter;
use App\Support\WpEntradaElementorBodyComposer;
use App\Support\WpPostMeta;

$row = app(WpEntradaReader::class)->findPublicById('8263');
$d = WpEntradaPresenter::toDetail($row);
$urls = WpEntradaElementorBodyComposer::narrativeContentImageUrls(WpPostMeta::elementorData(8263));
echo 'narrative urls: '.count($urls)."\n";
foreach ($urls as $u) {
    echo $u."\n";
}
echo 'in cuerpo: '.(str_contains($d['cuerpo_html'], 'VALDILECHA-02') ? 'yes' : 'no')."\n";
echo 'galeria: '.count($d['galeria'])."\n";