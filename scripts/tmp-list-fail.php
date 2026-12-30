<?php
$j = json_decode(file_get_contents(dirname(__DIR__).'/storage/app/audit-proyecto-parity.json'), true);
foreach ($j['results'] as $r) {
    if ($r['estado'] !== 'FAIL') {
        continue;
    }
    echo $r['wpId'].' | '.implode('; ', $r['problems'])."\n";
}