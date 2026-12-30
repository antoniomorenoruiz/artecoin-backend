<?php

require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Services\WpEntradaReader;
use App\Support\WpEntradaPresenter;

$c = WpEntradaPresenter::toDetail(app(WpEntradaReader::class)->findPublicById('5970'))['cuerpo_html'];
if (preg_match_all('/background[^;]{0,80}/i', $c, $m)) print_r($m[0]);
if (preg_match('/i-artecoin[\s\S]{0,500}/i', $c, $q)) echo "\nQUOTE:\n$q[0]\n";
// full 88 block
if (preg_match('/<p[^>]*text-align:\s*center[^>]*>[\s\S]{0,600}/i', $c, $hit)) echo "\nCENTER:\n{$hit[0]}\n";