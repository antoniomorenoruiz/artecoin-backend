<?php

require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Support\WpEntradaElementorBodyComposer;
use App\Support\WpPostMeta;
use App\Services\WpEntradaReader;
use App\Support\WpEntradaPresenter;

$row = app(WpEntradaReader::class)->findPublicById('5970');
$detail = WpEntradaPresenter::toDetail($row);
$html = $detail['cuerpo_html'];
file_put_contents(__DIR__.'/tmp-composed-5970.html', $html);
echo strlen($html)."\n";
echo 'strong objetivo: '.(preg_match('/<strong>[^<]*objetivo/iu', $html) ? 'yes' : 'no')."\n";
$i = strpos($html, 'entrada-highlight--stat');
echo $i !== false ? substr($html, $i, 650) : 'no stat';