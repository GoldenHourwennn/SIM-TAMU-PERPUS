<?php

require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

use App\Models\GuestLog;
use Carbon\Carbon;
use Illuminate\Contracts\Console\Kernel;

echo 'Config timezone: '.config('app.timezone')."\n";
echo 'Carbon now: '.Carbon::now()->toDateTimeString()." WIB\n\n";

$logs = GuestLog::latest('id')->take(6)->get(['id', 'visitor_name', 'entry_method', 'check_in_at', 'check_out_at']);
foreach ($logs as $l) {
    $in = $l->check_in_at ? Carbon::parse($l->check_in_at)->timezone('Asia/Jakarta')->format('d M Y, H:i').' WIB' : '-';
    $out = $l->check_out_at ? Carbon::parse($l->check_out_at)->timezone('Asia/Jakarta')->format('H:i').' WIB' : 'Di Ruangan';
    echo "ID {$l->id} | {$l->visitor_name} | MASUK: {$in} | KELUAR: {$out}\n";
}
