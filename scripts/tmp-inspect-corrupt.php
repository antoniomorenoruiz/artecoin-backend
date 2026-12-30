<?php
require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Services\WpEntradaReader;
use App\Support\WpEntradaProyectoBodyRecovery;
use App\Support\WpEntradaPresenter;

$id = (int) ($argv[1] ?? 7865);
$row = app(WpEntradaReader::class)->findPublicById((string) $id);
$raw = (string) $row->post_content;
echo 'raw soup: '.(WpEntradaProyectoBodyRecovery::isCorruptFilenameSoup($raw) ? 'yes' : 'no')."\n";
echo 'raw preview: '.mb_substr(WpEntradaPlainText::toPlain($raw), 0, 200)."\n";
$d = WpEntradaPresenter::toDetail($row);
echo 'cuerpo soup: '.(WpEntradaProyectoBodyRecovery::isCorruptFilenameSoup($d['cuerpo_html']) ? 'yes' : 'no')."\n";
echo 'cuerpo plain len: '.mb_strlen(WpEntradaPlainText::toPlain($d['cuerpo_html']))."\n";