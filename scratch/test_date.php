<?php

require __DIR__.'/../vendor/autoload.php';

use Carbon\Carbon;

$raw = '19/11/2026 9:30:17';
try {
    $d = Carbon::parse($raw);
    echo 'Direct parse: '.$d->toDateTimeString()."\n";
} catch (Exception $e) {
    echo 'Direct parse error: '.$e->getMessage()."\n";
}
