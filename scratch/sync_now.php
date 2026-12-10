<?php

require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

use App\Http\Controllers\GoogleFormWebhookController;
use Illuminate\Http\Request;

$url = 'https://docs.google.com/spreadsheets/d/11q39EQLGcN03IPaZOPENLHUUCSrYc76evvME-51LCyY/edit?resourcekey&gid=17116658';

$request = Request::create('/admin/google-form/sync', 'POST', [
    'sheet_csv_url' => $url,
]);

$controller = new GoogleFormWebhookController;
$response = $controller->syncSheet($request);

echo "Session flash:\n";
print_r(session('success') ?: session('error'));
echo "\n";

use App\Models\GuestLog;
use Illuminate\Contracts\Console\Kernel;

echo 'Google Form logs count in DB: '.GuestLog::where('entry_method', 'google_form')->count()."\n";
echo "Recent Google Form logs:\n";
foreach (GuestLog::where('entry_method', 'google_form')->latest('id')->take(6)->get() as $g) {
    echo "ID {$g->id} | {$g->log_code} | {$g->visitor_name} | {$g->room?->room_name} | {$g->category} | {$g->institution_or_district} | {$g->check_in_at}\n";
}
