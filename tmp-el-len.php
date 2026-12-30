<?php
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Support\WpPostMeta;
$d = json_decode(WpPostMeta::elementorData(5970), true);
echo 'top keys: '.implode(', ', array_keys($d ?? []))."\n";
$root = $d['content'] ?? $d;
echo 'root is list: '.(array_is_list($root) ? 'yes' : 'no')."\n";