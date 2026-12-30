<?php
require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Services\WpEntradaReader;
use App\Support\WpEntradaArticleParser;
use App\Support\WpEntradaElementorBodyComposer;
use App\Support\WpEntradaProyectoBodyRecovery;
use App\Support\WpEntradaProyectoBlocksParser;
use App\Support\WpEntradaUploadUrlRewriter;
use App\Support\WpPostMeta;

$row = app(WpEntradaReader::class)->findPublicById('8082');
$el = WpPostMeta::elementorData(8082);
$parsed = WpEntradaArticleParser::parse($row->post_content ?? '', (string) $row->titulo);
$c = WpEntradaElementorBodyComposer::compose($el, $parsed['cuerpo_html']);
$c = WpEntradaProyectoBodyRecovery::appendMissingNarrativeFigures($c, $el);
echo 'after append: '.substr_count($c, 'entrada-wp-figure')."\n";
$c = WpEntradaProyectoBlocksParser::trimTemplateSections($c, (string) $row->titulo);
echo 'after trim: '.substr_count($c, 'entrada-wp-figure')."\n";
$c = WpEntradaUploadUrlRewriter::rewriteHtml($c);
echo 'after rewrite: '.substr_count($c, 'entrada-wp-figure')."\n";