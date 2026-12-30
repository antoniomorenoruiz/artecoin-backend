<?php

require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Services\WpEntradaReader;
use App\Support\WpEntradaPresenter;

$c = WpEntradaPresenter::toDetail(app(WpEntradaReader::class)->findPublicById('5970'))['cuerpo_html'];
echo 'h3 count: '.substr_count($c, '<h3')."\n";
while (preg_match('/<h3[\s\S]*?<\/h3>/i', $c, $m, PREG_OFFSET_CAPTURE)) {
    echo $m[0][0]."\n---\n";
    $c = substr($c, $m[0][1] + strlen($m[0][0]));
}
if (preg_match('/Nuestro objetivo[\s\S]{0,400}/iu', $c, $n)) {
    echo "OBJ PARA:\n".substr($n[0], 0, 400)."\n";
}