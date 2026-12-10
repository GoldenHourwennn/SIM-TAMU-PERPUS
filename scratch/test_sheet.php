<?php

require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Http;

$url = 'https://docs.google.com/spreadsheets/d/11q39EQLGcN03IPaZOPENLHUUCSrYc76evvME-51LCyY/gviz/tq?tqx=out:csv&gid=17116658';
$res = Http::withoutVerifying()->get($url);
echo "FULL CONTENT:\n".$res->body()."\n";
