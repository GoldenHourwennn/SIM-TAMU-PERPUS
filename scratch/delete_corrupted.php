<?php

require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

use App\Models\GuestLog;
use Illuminate\Contracts\Console\Kernel;

// Delete corrupted rows
$deleted = GuestLog::whereIn('id', [24, 25, 26, 27, 28, 29, 30, 31, 32, 33, 34, 35, 36, 37, 38, 39, 40, 41, 43, 44, 45])->delete();
echo "Deleted {$deleted} corrupted records.\n";

echo 'Remaining logs count: '.GuestLog::count()."\n";
