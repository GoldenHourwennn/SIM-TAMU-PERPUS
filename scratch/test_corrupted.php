<?php

require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

use App\Models\GuestLog;
use Illuminate\Contracts\Console\Kernel;

foreach (GuestLog::all() as $g) {
    echo "ID {$g->id} | {$g->log_code} | ".substr($g->visitor_name, 0, 30)." | {$g->entry_method} | {$g->created_at}\n";
}
