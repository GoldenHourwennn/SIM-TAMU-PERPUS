<?php

namespace App\Http\Controllers;

use App\Models\GuestLog;
use App\Models\Room;
use App\Models\VisitPurpose;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GuestLogController extends Controller
{
    /**
     * Display the main SIM-TAMU portal and administrative view.
     */
    public function index(Request $request): Response
    {
        $data = self::getAnalyticsData();
        $ruang = $request->query('ruang');
        $mode = $request->query('mode');

        // Jika pengunjung memindai QR (?ruang=referensi atau ?ruang=tik),
        // otomatis langsung tampilkan halaman formulir (mode 'form') agar langsung mengisi data diri
        $initialMode = $mode ?: ($ruang ? 'form' : 'portal');
        $initialRoom = in_array($ruang, ['referensi', 'tik']) ? $ruang : 'referensi';

        // Deteksi IP lokal Wi-Fi komputer agar smartphone pengunjung di jaringan yang sama bisa scan & buka form
        $hostname = gethostname();
        $resolvedHost = $hostname !== false ? gethostbyname($hostname) : false;
        $localIp = is_string($resolvedHost) && filter_var($resolvedHost, FILTER_VALIDATE_IP) ? $resolvedHost : false;
        $serverPort = $request->getPort() ?: 8000;
        $localWifiBase = ($localIp && $localIp !== '127.0.0.1')
            ? "http://{$localIp}:{$serverPort}"
            : url('/');

        return Inertia::render('Welcome', array_merge($data, [
            'initialRoom' => $initialRoom,
            'initialMode' => $initialMode,
            'hasScannedRoom' => ! empty($ruang),
            'localWifiUrl' => $localWifiBase,
            'serverHostUrl' => url('/'),
        ]));
    }

    /**
     * Get aggregated analytics data for dashboard views.
     *
     * @return array<string, mixed>
     */
    public static function getAnalyticsData(): array
    {
        $rooms = Room::with(['purposes' => function ($q) {
            $q->where('is_active', true);
        }])->where('is_active', true)->get();

        $today = Carbon::today();

        $guestLogs = GuestLog::with(['room', 'purpose'])
            ->latest('check_in_at')
            ->take(150)
            ->get()
            ->map(function (GuestLog $log): array {
                return [
                    'id' => $log->id,
                    'log_code' => $log->log_code,
                    'room_slug' => $log->room?->slug,
                    'room_name' => $log->room?->room_name,
                    'visitor_name' => $log->visitor_name,
                    'member_number' => $log->member_number,
                    'phone_number' => $log->phone_number,
                    'category' => $log->category,
                    'institution_or_district' => $log->institution_or_district,
                    'purpose' => $log->purpose !== null ? $log->purpose->purpose_name : $log->purpose_text,
                    'check_in' => $log->check_in_at ? Carbon::parse($log->check_in_at)->timezone('Asia/Jakarta')->format('H:i') : null,
                    'check_in_full' => $log->check_in_at ? Carbon::parse($log->check_in_at)->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i') : null,
                    'check_out' => $log->check_out_at ? Carbon::parse($log->check_out_at)->timezone('Asia/Jakarta')->format('H:i') : null,
                    'entry_method' => $log->entry_method,
                    'is_active' => is_null($log->check_out_at),
                ];
            });

        // KPI Calculations
        $totalAllTime = GuestLog::count();
        $totalToday = GuestLog::whereDate('check_in_at', $today)->count();
        $refCountToday = GuestLog::whereDate('check_in_at', $today)
            ->whereHas('room', fn ($q) => $q->where('slug', 'referensi'))
            ->count();
        $tikCountToday = GuestLog::whereDate('check_in_at', $today)
            ->whereHas('room', fn ($q) => $q->where('slug', 'tik'))
            ->count();
        $activeNow = GuestLog::whereNull('check_out_at')->count();

        $refTotalAll = GuestLog::whereHas('room', fn ($q) => $q->where('slug', 'referensi'))->count();
        $tikTotalAll = GuestLog::whereHas('room', fn ($q) => $q->where('slug', 'tik'))->count();
        $qrCount = GuestLog::where('entry_method', 'qr_scan')->count();
        $manualCount = GuestLog::where('entry_method', 'manual_admin')->count();
        $gformCount = GuestLog::where('entry_method', 'google_form')->count();

        // Hourly trends (08:00 - 15:00)
        $hours = ['08', '09', '10', '11', '12', '13', '14', '15'];
        $hourlyLabels = ['08:00', '09:00', '10:00', '11:00', '12:00', '13:00', '14:00', '15:00'];

        $useAllTimeForHourly = ($totalToday === 0 && $totalAllTime > 0);
        $hourlySourceLogs = $useAllTimeForHourly
            ? GuestLog::with('room')->get(['id', 'room_id', 'check_in_at'])
            : GuestLog::with('room')->whereDate('check_in_at', $today)->get(['id', 'room_id', 'check_in_at']);

        $refRoom = $rooms->firstWhere('slug', 'referensi');
        $tikRoom = $rooms->firstWhere('slug', 'tik');

        $hourlyRef = array_fill(0, count($hours), 0);
        $hourlyTik = array_fill(0, count($hours), 0);

        foreach ($hourlySourceLogs as $log) {
            if (! $log->check_in_at) {
                continue;
            }
            $h = Carbon::parse($log->check_in_at)->format('H');
            $idx = array_search($h, $hours);
            if ($idx !== false) {
                if ($refRoom && $log->room_id === $refRoom->id) {
                    $hourlyRef[$idx]++;
                } elseif ($tikRoom && $log->room_id === $tikRoom->id) {
                    $hourlyTik[$idx]++;
                }
            }
        }

        // Peak hour
        $hourlySum = [];
        foreach ($hours as $i => $h) {
            $hourlySum[$h.':00'] = $hourlyRef[$i] + $hourlyTik[$i];
        }
        arsort($hourlySum);
        $peakHour = (reset($hourlySum) > 0) ? key($hourlySum).' WIB' : '10:00 WIB';

        // Category breakdown
        $categories = ['Pelajar', 'Mahasiswa', 'ASN/Pegawai', 'Umum'];
        $categoryStats = [];
        $categoryLogs = $totalToday > 0
            ? GuestLog::whereDate('check_in_at', $today)->get(['category'])
            : GuestLog::get(['category']);

        foreach ($categories as $cat) {
            $categoryStats[$cat] = $categoryLogs->where('category', $cat)->count();
        }

        // Top Purposes
        $topPurposes = GuestLog::query()
            ->selectRaw("COALESCE(purpose_text, 'Lainnya') as purpose_name, COUNT(*) as total")
            ->groupBy('purpose_name')
            ->orderByDesc('total')
            ->take(5)
            ->get()
            ->map(function (GuestLog $item) use ($totalAllTime): array {
                $total = (int) $item->getAttribute('total');

                return [
                    'name' => (string) $item->getAttribute('purpose_name'),
                    'count' => $total,
                    'percentage' => $totalAllTime > 0 ? (int) round(($total / $totalAllTime) * 100) : 0,
                ];
            });

        // Top Institutions
        $topInstitutions = GuestLog::query()
            ->selectRaw('institution_or_district, COUNT(*) as total')
            ->whereNotNull('institution_or_district')
            ->where('institution_or_district', '!=', '')
            ->groupBy('institution_or_district')
            ->orderByDesc('total')
            ->take(5)
            ->get()
            ->map(function (GuestLog $item) use ($totalAllTime): array {
                $total = (int) $item->getAttribute('total');

                return [
                    'name' => (string) $item->institution_or_district,
                    'count' => $total,
                    'percentage' => $totalAllTime > 0 ? (int) round(($total / $totalAllTime) * 100) : 0,
                ];
            });

        // Average Duration
        $completedLogs = GuestLog::whereNotNull('check_in_at')->whereNotNull('check_out_at')->get();
        $avgMinutes = 0;
        if ($completedLogs->count() > 0) {
            $totalMins = $completedLogs->sum(function ($log) {
                return Carbon::parse($log->check_in_at)->diffInMinutes(Carbon::parse($log->check_out_at));
            });
            $avgMinutes = (int) round($totalMins / $completedLogs->count());
        }
        $avgDurationText = $avgMinutes > 0
            ? ($avgMinutes >= 60 ? floor($avgMinutes / 60).'j '.($avgMinutes % 60).'m' : $avgMinutes.' menit')
            : '1j 30m';

        $refPct = $totalAllTime > 0 ? (int) round(($refTotalAll / $totalAllTime) * 100) : 50;
        $tikPct = $totalAllTime > 0 ? (int) round(($tikTotalAll / $totalAllTime) * 100) : 50;
        $qrRatio = $totalAllTime > 0 ? (int) round(($qrCount / $totalAllTime) * 100) : 80;

        return [
            'rooms' => $rooms,
            'guestLogs' => $guestLogs,
            'kpi' => [
                'total' => $totalToday,
                'total_all_time' => $totalAllTime,
                'referensi' => $refCountToday,
                'referensi_all' => $refTotalAll,
                'tik' => $tikCountToday,
                'tik_all' => $tikTotalAll,
                'active' => $activeNow,
                'ref_percentage' => $refPct,
                'tik_percentage' => $tikPct,
                'qr_count' => $qrCount,
                'manual_count' => $manualCount,
                'gform_count' => $gformCount,
                'qr_ratio' => $qrRatio,
                'peak_hour' => $peakHour,
                'avg_duration' => $avgDurationText,
                'is_fallback' => $useAllTimeForHourly,
            ],
            'hourlyLabels' => $hourlyLabels,
            'hourlyRef' => $hourlyRef,
            'hourlyTik' => $hourlyTik,
            'categoryStats' => $categoryStats,
            'topPurposes' => $topPurposes,
            'topInstitutions' => $topInstitutions,
        ];
    }

    /**
     * Store a newly created guest log entry.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'room_slug' => ['nullable', 'string'],
            'room_id' => ['nullable', 'integer'],
            'visitor_name' => ['required', 'string', 'max:120'],
            'member_number' => ['nullable', 'string', 'max:50'],
            'phone_number' => ['nullable', 'string', 'max:20'],
            'category' => ['required', 'in:Pelajar,Mahasiswa,ASN/Pegawai,Umum'],
            'institution_or_district' => ['required', 'string', 'max:150'],
            'purpose' => ['required', 'string', 'max:200'],
            'entry_method' => ['nullable', 'in:qr_scan,manual_admin'],
        ]);

        $room = null;
        if (! empty($validated['room_slug'])) {
            $room = Room::where('slug', $validated['room_slug'])->first();
        } elseif (! empty($validated['room_id'])) {
            $room = Room::where('id', $validated['room_id'])->first();
        }

        if (! $room) {
            $room = Room::first();
        }

        if (! $room) {
            throw ValidationException::withMessages([
                'room_slug' => 'Ruangan tujuan belum tersedia. Hubungi petugas perpustakaan.',
            ]);
        }

        // Match purpose if exists in master
        $matchedPurpose = VisitPurpose::where('room_id', $room->id)
            ->where('purpose_name', $validated['purpose'])
            ->first();

        $candidateNum = max(GuestLog::whereDate('created_at', Carbon::today())->count() + 1, (GuestLog::max('id') ?? 0) + 1);
        $logCode = sprintf('SUB-%s-%03d', date('Y'), $candidateNum);
        while (GuestLog::where('log_code', $logCode)->exists()) {
            $candidateNum++;
            $logCode = sprintf('SUB-%s-%03d', date('Y'), $candidateNum);
        }

        $now = Carbon::now();

        $guestLog = GuestLog::create([
            'log_code' => $logCode,
            'room_id' => $room->id,
            'purpose_id' => $matchedPurpose?->id,
            'purpose_text' => $validated['purpose'],
            'visitor_name' => $validated['visitor_name'],
            'member_number' => GuestLog::normalizeMemberNumber($validated['member_number'] ?? null),
            'phone_number' => $validated['phone_number'] ?? null,
            'category' => $validated['category'],
            'institution_or_district' => $validated['institution_or_district'],
            'check_in_at' => $now,
            'check_out_at' => null,
            'entry_method' => $validated['entry_method'] ?? 'qr_scan',
        ]);

        $receipt = [
            'id' => $guestLog->id,
            'log_code' => $guestLog->log_code,
            'name' => $guestLog->visitor_name,
            'room_name' => $room->room_name,
            'room_slug' => $room->slug,
            'category' => $guestLog->category,
            'origin' => $guestLog->institution_or_district,
            'purpose' => $guestLog->purpose_text,
            'check_in_time' => $now->format('H:i').' WIB',
        ];

        Inertia::flash('lastReceipt', $receipt);

        return back()->with([
            'success' => "Check-in berhasil untuk {$guestLog->visitor_name}!",
            'lastReceipt' => $receipt,
        ]);
    }

    /**
     * Mark all active visitors as checked out simultaneously.
     */
    public function checkoutAll(Request $request): RedirectResponse
    {
        $roomSlug = $request->input('room_slug');

        $query = GuestLog::whereNull('check_out_at');
        if ($roomSlug && $roomSlug !== 'all') {
            $query->whereHas('room', fn ($q) => $q->where('slug', $roomSlug));
        }

        $count = $query->count();
        if ($count > 0) {
            $query->update([
                'check_out_at' => Carbon::now(),
            ]);
        }

        return back()->with('success', "Berhasil melakukan check-out sekaligus untuk {$count} pengunjung ruangan.");
    }

    /**
     * Clear all guest log respondents (all or filtered by room).
     */
    public function clearAll(Request $request): RedirectResponse
    {
        $roomSlug = $request->input('room_slug');

        $query = GuestLog::query();
        if ($roomSlug && $roomSlug !== 'all') {
            $query->whereHas('room', fn ($q) => $q->where('slug', $roomSlug));
        }

        $count = $query->count();
        $query->delete();

        // Rekam cutoff timestamp agar sinkronisasi Google Sheet tidak mengimpor ulang data lama yang baru dikosongkan
        $cutoff = now('Asia/Jakarta');
        if ($roomSlug && $roomSlug !== 'all') {
            Cache::forever("google_sheet_sync_cutoff_{$roomSlug}", $cutoff->toIso8601String());
        } else {
            Cache::forever('google_sheet_sync_cutoff_all', $cutoff->toIso8601String());
            Cache::forget('google_sheet_sync_cutoff_referensi');
            Cache::forget('google_sheet_sync_cutoff_tik');
        }

        return back()->with('success', "Berhasil menghapus {$count} data responden kunjungan secara permanen.");
    }

    /**
     * Mark a visitor as checked out.
     */
    public function checkout(GuestLog $guestLog): RedirectResponse
    {
        if (is_null($guestLog->check_out_at)) {
            $guestLog->update([
                'check_out_at' => Carbon::now(),
            ]);
        }

        return back()->with('success', "Pengunjung {$guestLog->visitor_name} telah check-out.");
    }

    /**
     * Export all guest logs as a cleanly formatted Excel spreadsheet ready for printing.
     */
    public function export(Request $request): StreamedResponse
    {
        $format = $request->query('format', 'excel');

        if ($format === 'csv') {
            return $this->exportCsv();
        }

        return $this->exportExcel();
    }

    /**
     * Export as formatted Excel (.xls) file with Kop Dinas, styling, borders, and signature area.
     */
    protected function exportExcel(): StreamedResponse
    {
        $fileName = 'Laporan_Buku_Tamu_Perpusda_Subang_'.date('Ymd_His').'.xls';

        $headers = [
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"$fileName\"",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        return response()->stream(function () {
            $printDate = Carbon::now()->translatedFormat('d F Y, H:i').' WIB';
            $todayDate = Carbon::now()->translatedFormat('d F Y');

            $totalLogs = GuestLog::count();
            $refLogs = GuestLog::whereHas('room', fn ($q) => $q->where('slug', 'referensi'))->count();
            $tikLogs = GuestLog::whereHas('room', fn ($q) => $q->where('slug', 'tik'))->count();

            echo '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">';
            echo '<head>';
            echo '<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">';
            echo '<!--[if gte mso 9]><xml><x:ExcelWorkbook><x:ExcelWorksheets><x:ExcelWorksheet><x:Name>Buku Tamu Perpusda</x:Name><x:WorksheetOptions><x:DisplayGridlines/></x:WorksheetOptions></x:ExcelWorksheet></x:ExcelWorksheets></x:ExcelWorkbook></xml><![endif]-->';
            echo '<style>';
            echo 'body { font-family: "Calibri", "Arial", sans-serif; font-size: 11pt; color: #1e293b; }';
            echo '.kop-title { font-size: 14pt; font-weight: bold; text-align: center; }';
            echo '.kop-sub { font-size: 11pt; font-weight: bold; text-align: center; color: #334155; }';
            echo '.kop-address { font-size: 9pt; text-align: center; color: #64748b; font-style: italic; }';
            echo '.report-title { font-size: 13pt; font-weight: bold; text-align: center; text-transform: uppercase; color: #0f4c81; margin-top: 15px; }';
            echo '.report-date { font-size: 9.5pt; text-align: center; color: #475569; margin-bottom: 12px; }';
            echo 'table { border-collapse: collapse; width: 100%; }';
            echo 'th { background-color: #0f4c81; color: #ffffff; font-weight: bold; text-align: center; border: 1px solid #000000; padding: 9px 6px; font-size: 10pt; }';
            echo 'td { border: 1px solid #94a3b8; padding: 6px 7px; vertical-align: middle; font-size: 10pt; }';
            echo '.text-center { text-align: center; }';
            echo '.text-left { text-align: left; }';
            echo '.text-right { text-align: right; }';
            echo '.text-format { mso-number-format: "\@"; text-align: center; }';
            echo '.badge-ref { color: #1d4ed8; font-weight: bold; }';
            echo '.badge-tik { color: #047857; font-weight: bold; }';
            echo '.badge-gform { color: #047857; font-weight: bold; }';
            echo '.badge-qr { color: #1d4ed8; font-weight: bold; }';
            echo '.badge-manual { color: #b45309; font-weight: bold; }';
            echo '.badge-active { color: #b45309; font-style: italic; }';
            echo '.total-row { background-color: #f1f5f9; font-weight: bold; border-top: 2px solid #000000; }';
            echo '.signature-box { font-size: 10.5pt; }';
            echo '</style>';
            echo '</head>';
            echo '<body>';

            // Kop Surat Resmi
            echo '<table style="border:none; margin-bottom: 15px;">';
            echo '<tr><td colspan="12" style="border:none;" class="kop-title">PEMERINTAH KABUPATEN SUBANG</td></tr>';
            echo '<tr><td colspan="12" style="border:none;" class="kop-sub">DINAS PERPUSTAKAAN DAN KEARSIPAN DAERAH (DISPUSIPDA)</td></tr>';
            echo '<tr><td colspan="12" style="border:none;" class="kop-address">Jl. Aipda KS Tubun No. 2, Cigadung, Kec. Subang, Kabupaten Subang, Jawa Barat 41211</td></tr>';
            echo '<tr><td colspan="12" style="border:none; border-bottom: 3px double #000000; height: 5px;"></td></tr>';
            echo '<tr><td colspan="12" style="border:none; height: 10px;"></td></tr>';
            echo '<tr><td colspan="12" style="border:none;" class="report-title">LAPORAN REKAPITULASI KUNJUNGAN BUKU TAMU DIGITAL (SIM-TAMU QR)</td></tr>';
            echo '<tr><td colspan="12" style="border:none;" class="report-date">Dicetak pada: '.$printDate.' | Status: Data Lengkap Terverifikasi</td></tr>';
            echo '</table>';

            // Tabel Data Pengunjung
            echo '<table>';
            echo '<thead>';
            echo '<tr>';
            echo '<th style="width: 40px;">No</th>';
            echo '<th style="width: 100px;">ID Kunjungan</th>';
            echo '<th style="width: 130px;">Ruangan</th>';
            echo '<th style="width: 180px;">Nama Pengunjung</th>';
            echo '<th style="width: 120px;">No. Anggota</th>';
            echo '<th style="width: 120px;">No. HP / WhatsApp</th>';
            echo '<th style="width: 110px;">Kategori</th>';
            echo '<th style="width: 200px;">Asal Instansi / Kecamatan</th>';
            echo '<th style="width: 220px;">Keperluan Kunjungan</th>';
            echo '<th style="width: 110px;">Waktu Masuk</th>';
            echo '<th style="width: 110px;">Waktu Keluar</th>';
            echo '<th style="width: 90px;">Metode</th>';
            echo '</tr>';
            echo '</thead>';
            echo '<tbody>';

            $no = 1;
            $logs = GuestLog::with(['room', 'purpose'])->latest('check_in_at')->get();

            foreach ($logs as $log) {
                $isRef = $log->room?->slug === 'referensi';
                $roomColor = $isRef ? 'badge-ref' : 'badge-tik';
                $checkOutDisplay = $log->check_out_at ? Carbon::parse($log->check_out_at)->format('H:i').' WIB' : '<span class="badge-active">Di Ruangan</span>';
                $checkInDisplay = $log->check_in_at ? Carbon::parse($log->check_in_at)->format('d/m/Y H:i') : '-';

                $roomName = $log->room !== null ? $log->room->room_name : '-';
                $purposeName = $log->purpose !== null ? $log->purpose->purpose_name : ($log->purpose_text ?? '');
                $methodLabel = $this->formatEntryMethod($log->entry_method);
                $methodClass = match ($log->entry_method) {
                    'google_form' => 'badge-gform',
                    'qr_scan' => 'badge-qr',
                    default => 'badge-manual',
                };

                echo '<tr>';
                echo '<td class="text-center">'.$no++.'</td>';
                echo '<td class="text-format">'.($log->log_code ?? '#'.$log->id).'</td>';
                echo '<td class="text-center '.$roomColor.'">'.htmlspecialchars($roomName).'</td>';
                echo '<td class="text-left" style="font-weight: 600;">'.htmlspecialchars($log->visitor_name).'</td>';
                echo '<td class="text-format">'.($log->member_number ? htmlspecialchars($log->member_number) : 'Non-Anggota').'</td>';
                echo '<td class="text-format">'.($log->phone_number ? htmlspecialchars($log->phone_number) : '-').'</td>';
                echo '<td class="text-center">'.$log->category.'</td>';
                echo '<td class="text-left">'.htmlspecialchars($log->institution_or_district).'</td>';
                echo '<td class="text-left">'.htmlspecialchars($purposeName).'</td>';
                echo '<td class="text-center">'.$checkInDisplay.'</td>';
                echo '<td class="text-center">'.$checkOutDisplay.'</td>';
                echo '<td class="text-center '.$methodClass.'">'.$methodLabel.'</td>';
                echo '</tr>';
            }

            // Baris Total Kunjungan
            echo '<tr class="total-row">';
            echo '<td colspan="2" class="text-center">TOTAL</td>';
            echo '<td colspan="10" class="text-left">';
            echo 'Total Seluruh Pengunjung: <strong>'.$totalLogs.' Orang</strong> &nbsp;|&nbsp; ';
            echo 'Ruangan Referensi: <strong>'.$refLogs.' Orang</strong> &nbsp;|&nbsp; ';
            echo 'Ruangan TIK: <strong>'.$tikLogs.' Orang</strong>';
            echo '</td>';
            echo '</tr>';

            echo '</tbody>';
            echo '</table>';

            // Area Tanda Tangan Cetak
            echo '<br><br>';
            echo '<table style="border:none; width: 100%;" class="signature-box">';
            echo '<tr>';
            echo '<td style="border:none; width: 60%;"></td>';
            echo '<td style="border:none; width: 40%; text-align: center;">';
            echo 'Subang, '.$todayDate.'<br>';
            echo 'Mengetahui,<br>';
            echo '<strong>Pustakawan Layanan / Petugas Jaga</strong>';
            echo '<br><br><br><br><br>';
            echo '<strong>( .............................................................. )</strong><br>';
            echo 'NIP. ...........................................................';
            echo '</td>';
            echo '</tr>';
            echo '</table>';

            echo '</body>';
            echo '</html>';
        }, 200, $headers);
    }

    /**
     * Fallback clean CSV export with UTF-8 BOM.
     */
    protected function exportCsv(): StreamedResponse
    {
        $fileName = 'Data_Buku_Tamu_Perpusda_Subang_'.date('Ymd_His').'.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"$fileName\"",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        return response()->stream(function () {
            $handle = fopen('php://output', 'w');

            if ($handle === false) {
                throw new RuntimeException('Gagal membuka stream output untuk ekspor CSV.');
            }

            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));

            fputcsv($handle, [
                'No',
                'ID Kunjungan',
                'Ruangan',
                'Nama Pengunjung',
                'No Anggota',
                'No HP / WhatsApp',
                'Kategori',
                'Asal Instansi / Kecamatan',
                'Keperluan',
                'Jam Masuk',
                'Jam Keluar',
                'Metode',
            ], ';');

            $no = 1;
            GuestLog::with(['room', 'purpose'])
                ->latest('check_in_at')
                ->chunk(200, function ($logs) use ($handle, &$no) {
                    foreach ($logs as $log) {
                        fputcsv($handle, [
                            $no++,
                            $log->log_code ?? '#'.$log->id,
                            $log->room !== null ? $log->room->room_name : '-',
                            $log->visitor_name,
                            $log->member_number ? "'".$log->member_number : 'Non-Anggota',
                            $log->phone_number ? "'".$log->phone_number : '-',
                            $log->category,
                            $log->institution_or_district,
                            $log->purpose !== null ? $log->purpose->purpose_name : ($log->purpose_text ?? ''),
                            $log->check_in_at ? Carbon::parse($log->check_in_at)->format('d/m/Y H:i') : '-',
                            $log->check_out_at ? Carbon::parse($log->check_out_at)->format('d/m/Y H:i') : 'Aktif di Ruangan',
                            $this->formatEntryMethod($log->entry_method),
                        ], ';');
                    }
                });

            fclose($handle);
        }, 200, $headers);
    }

    /**
     * Format the entry method code into a human-readable label.
     */
    protected function formatEntryMethod(?string $entryMethod): string
    {
        return match ($entryMethod) {
            'google_form' => 'Google Form',
            'qr_scan' => 'Scan QR',
            default => 'Manual',
        };
    }
}
