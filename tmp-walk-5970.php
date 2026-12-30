<?php

require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Support\WpPostMeta;

$d = json_decode(WpPostMeta::elementorData(5970), true);

function findNode(array $nodes, string $id): ?array
{
    foreach ($nodes as $n) {
        if (! is_array($n)) {
            continue;
        }
        if (($n['id'] ?? '') === $id) {
            return $n;
        }
        if (isset($n['elements'])) {
            $found = findNode($n['elements'], $id);
            if ($found !== null) {
                return $found;
            }
        }
    }

    return null;
}

foreach (['be6d3b2', '4e7b4d86', '8f6367a', '3b7588e'] as $id) {
    $n = findNode($d, $id);
    echo "=== $id ===\n";
    echo json_encode($n['settings'] ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)."\n\n";
}