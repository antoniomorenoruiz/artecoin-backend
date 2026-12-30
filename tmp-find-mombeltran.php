<?php

require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$rows = DB::select(
    'SELECT "ID", post_title, post_date FROM "SIKype_posts" WHERE post_title ILIKE ? AND post_status = \'publish\' ORDER BY post_date DESC LIMIT 5',
    ['%Mombeltr%']
);
foreach ($rows as $r) {
    echo "{$r->ID} | {$r->post_date} | {$r->post_title}\n";
}