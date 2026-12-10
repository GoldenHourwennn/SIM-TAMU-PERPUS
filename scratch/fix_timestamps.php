<?php

require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

use App\Models\GuestLog;
use Carbon\Carbon;
use Illuminate\Contracts\Console\Kernel;

$logs = GuestLog::whereNotNull('check_out_at')->get();
echo 'Total checked out logs: '.$logs->count()."\n";

foreach ($logs as $log) {
    echo "ID {$log->id} [{$log->visitor_name}]: IN {$log->check_in_at} | OUT {$log->check_out_at}\n";
    if ($log->check_out_at < $log->check_in_at) {
        echo "   -> MISMATCH: check_out earlier than check_in! Adjusting +7 hours...\n";
        $log->check_out_at = Carbon::parse($log->check_out_at)->addHours(7);
        $log->save();
        echo "   -> Fixed OUT: {$log->check_out_at}\n";
    }
}

// Also check ID 54:
// ID 54 was checked in at 04:55:22 and checked out at 05:26:31.
// Both IN and OUT were recorded in UTC today (should be 11:55:22 and 12:26:31 WIB)
$log54 = GuestLog::find(54);
if ($log54 && Carbon::parse($log54->check_in_at)->hour < 7) {
    echo "ID 54 was in UTC. Adjusting both IN and OUT +7 hours...\n";
    $log54->check_in_at = Carbon::parse($log54->check_in_at)->addHours(7);
    $log54->check_out_at = Carbon::parse($log54->check_out_at)->addHours(7);
    $log54->save();
    echo "ID 54 Fixed: IN {$log54->check_in_at} | OUT {$log54->check_out_at}\n";
}
