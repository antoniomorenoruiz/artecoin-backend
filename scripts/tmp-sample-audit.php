<?php
$j = json_decode(file_get_contents(dirname(__DIR__).'/storage/app/audit-proyecto-parity.json'), true);
foreach (['raw_corrupt_unrecovered', 'stat_embed_missing', 'kpi_widget_in_body'] as $needle) {
    echo "=== $needle ===\n";
    $n = 0;
    foreach ($j['results'] as $r) {
        foreach ($r['problems'] as $p) {
            if (str_starts_with($p, $needle)) {
                echo $r['wpId'].' '.$r['titulo']."\n";
                $n++;
                break;
            }
        }
        if ($n >= 8) {
            break;
        }
    }
}