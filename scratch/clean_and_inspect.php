<?php

require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

use App\Models\GuestLog;
use Illuminate\Contracts\Console\Kernel;

$names = ['ridwan kurniawan', 'ALDI AJAH', 'panjul', 'koko', 'koko ', 'toni'];
$found = GuestLog::whereIn('visitor_name', $names)->get();

echo 'Found count: '.$found->count()."\n";
foreach ($found as $g) {
    echo "ID: {$g->id} | {$g->visitor_name} | {$g->category} | {$g->check_in_at}\n";
}
