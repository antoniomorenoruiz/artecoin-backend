<?php
$j = json_decode(file_get_contents(dirname(__DIR__).'/storage/app/audit-proyecto-parity.json'), true);
$c = [];
foreach ($j['results'] as $r) {
    foreach ($r['problems'] as $p) {
        $k = preg_replace('/:.*$/', '', $p);
        $c[$k] = ($c[$k] ?? 0) + 1;
    }
}
arsort($c);
print_r($c);
echo PHP_EOL.'Sample FAIL:'.PHP_EOL;
foreach ($j['results'] as $r) {
    if ($r['estado'] === 'FAIL') {
        echo $r['wpId'].' '.json_encode($r['problems'], JSON_UNESCAPED_UNICODE).PHP_EOL;
        break;
    }
}