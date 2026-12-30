<?php

require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Services\WpEntradaReader;
use App\Support\WpEntradaPresenter;

$c = WpEntradaPresenter::toDetail(app(WpEntradaReader::class)->findPublicById('5970'))['cuerpo_html'];
file_put_contents(__DIR__.'/tmp-5970-body.html', $c);
echo strlen($c);