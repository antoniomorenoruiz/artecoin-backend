<?php
$j = json_decode(file_get_contents(dirname(__DIR__).'/storage/app/audit-proyecto-parity.json'), true);
$lines = [];
foreach ($j['results'] as $r) {
    if ($r['estado'] !== 'OK') {
        $lines[] = sprintf('| %d | %s | %s | %s |', $r['wpId'], $r['estado'], implode(', ', $r['problems']), 'sistémico backend/presenter + SCSS proporciones');
    }
}
echo implode("\n", array_slice($lines, 0, 20));
echo "\n... total non-OK: ".count($lines)."\n";