<?php
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Support\WpPostMeta;
$d = json_decode(WpPostMeta::elementorData(5970), true);
function find(array $n, string $wt, array &$out): void {
  foreach ($n as $x) {
    if (!is_array($x)) continue;
    if (($x['widgetType']??'')===$wt) $out[]=$x['settings']??[];
    if (isset($x['elements'])) find($x['elements'],$wt,$out);
  }
}
$car=[]; find($d,'image-carousel',$car);
echo json_encode($car[0]??[], JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE);