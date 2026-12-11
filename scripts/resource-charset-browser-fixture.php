<?php
declare(strict_types=1);

// Render only the real Blade partial and synthetic PNGs in a disposable checkout.
require dirname(__DIR__).'/tests/bootstrap.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!$app->environment('testing') || config('app.url') !== 'http://fixture.invalid') {
    throw new RuntimeException('Only the isolated charset fixture origin is allowed.');
}
function raster(int $w, int $h): string {
    $image = imagecreatetruecolor($w,$h);
    for ($y=0;$y<8;$y++) for ($x=0;$x<12;$x++) {
        $color=imagecolorallocate($image,$x*17,$y*27,100);
        imagefilledrectangle($image,$x*24,$y*32,$x*24+23,$y*32+31,$color);
    }
    ob_start();
    imagepng($image);
    return base64_encode(ob_get_clean());
}
$markup=[];
foreach (['de','en','es'] as $locale) {
    $app->setLocale($locale);
    $markup[$locale]=view('resources._partials.charset-preview',['resource'=>(object)['id'=>1,'title'=>'Synthetic charset']])->render();
}
echo json_encode(['markup'=>$markup,'png'=>raster(288,256),'invalid'=>raster(289,257)],JSON_THROW_ON_ERROR);
