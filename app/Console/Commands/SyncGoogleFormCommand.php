<?php

namespace App\Console\Commands;

use App\Http\Controllers\GoogleFormWebhookController;
use Illuminate\Console\Command;

class SyncGoogleFormCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'google-form:sync {--url= : URL Spreadsheet Google Sheets}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sinkronisasi otomatis tanggapan Google Form dari Google Spreadsheet ke Data Log SIM-TAMU';

    /**
     * Execute the console command.
     */
    public function handle(GoogleFormWebhookController $controller): int
    {
        $this->info('Memulai sinkronisasi tanggapan Google Form...');

        $url = $this->option('url');
        $result = $controller->performSheetSync($url);

        if (! $result['success']) {
            $this->error($result['message']);

            return self::FAILURE;
        }

        $this->info($result['message']);
        $this->line("Data baru diimpor: {$result['imported_count']} | Dilewati: {$result['skipped_count']} | Total log: {$result['total_all']}");

        return self::SUCCESS;
    }
}
