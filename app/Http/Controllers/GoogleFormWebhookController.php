<?php

namespace App\Http\Controllers;

use App\Models\GuestLog;
use App\Models\Room;
use App\Models\VisitPurpose;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class GoogleFormWebhookController extends Controller
{
    /**
     * Default Google Sheet response link for SIM-TAMU Perpusda Subang.
     */
    public const DEFAULT_SHEET_URL = 'https://docs.google.com/spreadsheets/d/11q39EQLGcN03IPaZOPENLHUUCSrYc76evvME-51LCyY/edit?resourcekey&gid=17116658';

    /**
     * Webhook endpoint to receive responses from Google Forms (via Google Apps Script / Webhook).
     */
    public function receive(Request $request): JsonResponse
    {
        $payload = $request->all();

        $data = $this->extractAndNormalizePayload($payload);

        if (empty($data['visitor_name'])) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal: Nama lengkap pengunjung wajib diisi.',
            ], 422);
        }

        $guestLog = $this->createGuestLog($data);

        return response()->json([
            'success' => true,
            'message' => "Data kunjungan Google Form untuk {$guestLog->visitor_name} berhasil dicatat di SIM-TAMU.",
            'data' => [
                'id' => $guestLog->id,
                'log_code' => $guestLog->log_code,
                'visitor_name' => $guestLog->visitor_name,
                'room_name' => $guestLog->room?->room_name,
                'category' => $guestLog->category,
                'check_in_at' => $guestLog->check_in_at?->format('d/m/Y H:i'),
                'entry_method' => $guestLog->entry_method,
            ],
        ], 201);
    }

    /**
     * Test / Simulation endpoint triggered from the web admin portal.
     */
    public function test(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'room_slug' => ['nullable', 'string'],
            'visitor_name' => ['nullable', 'string', 'max:120'],
            'member_number' => ['nullable', 'string', 'max:50'],
            'category' => ['nullable', 'string'],
            'institution_or_district' => ['nullable', 'string', 'max:150'],
            'purpose' => ['nullable', 'string', 'max:200'],
        ]);

        $roomSlug = $validated['room_slug'] ?? 'referensi';
        $visitorName = ! empty($validated['visitor_name'])
            ? $validated['visitor_name']
            : 'Pemustaka Google Form '.fake()->firstName().' '.fake()->lastName();

        $data = [
            'room_slug' => $roomSlug,
            'visitor_name' => $visitorName,
            'member_number' => GuestLog::normalizeMemberNumber($validated['member_number'] ?? null),
            'category' => $validated['category'] ?? 'Mahasiswa',
            'institution_or_district' => $validated['institution_or_district'] ?? 'Universitas Subang (UNSUB)',
            'purpose' => $validated['purpose'] ?? 'Riset Literatur & Referensi Skripsi',
            'check_in_at' => Carbon::now(),
            'entry_method' => 'google_form',
        ];

        $guestLog = $this->createGuestLog($data);

        return back()->with([
            'success' => "Simulasi Berhasil! Data respon Google Form atas nama {$guestLog->visitor_name} langsung masuk ke Data Log Buku Tamu Lengkap.",
        ]);
    }

    /**
     * Auto-sync endpoint called periodically by the real-time front-end or scheduler.
     * Returns JSON with new records and updated counts.
     */
    public function autoSync(Request $request): JsonResponse
    {
        $inputUrl = $request->input('sheet_csv_url');
        $csvText = $request->input('csv_text');

        $result = $this->performSheetSync($inputUrl, $csvText);

        return response()->json($result);
    }

    /**
     * Synchronize responses from a Google Sheet CSV URL or pasted CSV text.
     */
    public function syncSheet(Request $request): RedirectResponse
    {
        $inputUrl = $request->input('sheet_csv_url');
        $csvText = $request->input('csv_text');
        $resetCutoff = (bool) $request->boolean('reset_cutoff');

        if ($resetCutoff) {
            Cache::forget('google_sheet_sync_cutoff_all');
            Cache::forget('google_sheet_sync_cutoff_referensi');
            Cache::forget('google_sheet_sync_cutoff_tik');
        }

        $result = $this->performSheetSync($inputUrl, $csvText, $resetCutoff);

        if (! $result['success']) {
            return back()
                ->with('error', $result['message'])
                ->withErrors(['sheet_csv_url' => $result['message']]);
        }

        return back()->with(
            'success',
            "Sinkronisasi selesai! {$result['imported_count']} data tanggapan baru berhasil dimasukkan ke Data Log Buku Tamu. ({$result['skipped_count']} data sudah ada sebelumnya)."
        );
    }

    /**
     * Core synchronizer: processes raw sheet URL or CSV text and returns newly created GuestLog models.
     *
     * @return array{success: bool, imported_count: int, skipped_count: int, new_logs: array<int, array<string, mixed>>, updated_logs: array<int, array<string, mixed>>, total_all: int, message: string}
     */
    public function performSheetSync(?string $sheetUrl = null, ?string $csvText = null, bool $ignoreCutoff = false): array
    {
        $csvContent = '';

        if (! empty($csvText)) {
            $csvContent = $csvText;
        } else {
            $inputUrl = trim((string) ($sheetUrl ?: config('services.google.sheet_url') ?: self::DEFAULT_SHEET_URL));
            $candidateUrls = $this->resolveCandidateUrls($inputUrl);

            $lastError = null;
            foreach ($candidateUrls as $url) {
                try {
                    $response = Http::timeout(15)->withoutVerifying()->get($url);
                    if ($response->successful()) {
                        $body = $response->body();
                        $trimmed = trim($body);

                        // If response is HTML or JavaScript, do not treat as CSV
                        if (
                            str_starts_with($trimmed, '<') ||
                            stripos($trimmed, '<html') !== false ||
                            stripos($trimmed, '<script') !== false ||
                            stripos($trimmed, '<!doctype') !== false
                        ) {
                            $lastError = 'Link Google Sheet mengembalikan halaman web HTML (bukan CSV). Pastikan akses dokumen disetel ke "Siapa saja yang memiliki link" (Anyone with the link).';

                            continue;
                        }

                        $csvContent = $body;
                        break;
                    }
                } catch (Exception $e) {
                    $lastError = $e->getMessage();
                }
            }

            if (empty($csvContent)) {
                return [
                    'success' => false,
                    'imported_count' => 0,
                    'skipped_count' => 0,
                    'new_logs' => [],
                    'updated_logs' => [],
                    'total_all' => GuestLog::count(),
                    'message' => $lastError ?: 'Gagal mengunduh CSV dari link Google Sheet. Pastikan link dapat diakses publik.',
                ];
            }
        }

        // Validate content is not HTML
        $trimmedContent = trim($csvContent);
        if (
            str_starts_with($trimmedContent, '<') ||
            stripos($trimmedContent, '<html') !== false ||
            stripos($trimmedContent, '<script') !== false
        ) {
            return [
                'success' => false,
                'imported_count' => 0,
                'skipped_count' => 0,
                'new_logs' => [],
                'updated_logs' => [],
                'total_all' => GuestLog::count(),
                'message' => 'Format data tidak valid: Data yang dimasukkan berupa script/halaman HTML, bukan data CSV.',
            ];
        }

        // Parse CSV stream using fgetcsv for proper RFC 4180 compliance
        $stream = fopen('php://memory', 'r+');

        if ($stream === false) {
            return [
                'success' => false,
                'imported_count' => 0,
                'skipped_count' => 0,
                'new_logs' => [],
                'updated_logs' => [],
                'total_all' => GuestLog::count(),
                'message' => 'Gagal membuka stream memori untuk membaca data CSV.',
            ];
        }

        fwrite($stream, $csvContent);
        rewind($stream);

        $rows = [];
        while (($data = fgetcsv($stream)) !== false) {
            if (! array_filter($data, fn ($val) => ! is_null($val) && trim((string) $val) !== '')) {
                continue;
            }
            $rows[] = $data;
        }
        fclose($stream);

        if (count($rows) < 2) {
            return [
                'success' => false,
                'imported_count' => 0,
                'skipped_count' => 0,
                'new_logs' => [],
                'updated_logs' => [],
                'total_all' => GuestLog::count(),
                'message' => 'Format data CSV tidak valid atau baris data respon kosong.',
            ];
        }

        // Parse header
        $header = array_shift($rows);
        $headerMap = [];
        foreach ($header as $idx => $colName) {
            $cleanName = strtolower(trim((string) $colName));
            $headerMap[$idx] = $cleanName;
        }

        $importedLogs = [];
        $updatedLogs = [];
        $skippedCount = 0;

        $cutoffAll = $ignoreCutoff ? null : Cache::get('google_sheet_sync_cutoff_all');
        $cutoffRef = $ignoreCutoff ? null : Cache::get('google_sheet_sync_cutoff_referensi');
        $cutoffTik = $ignoreCutoff ? null : Cache::get('google_sheet_sync_cutoff_tik');

        foreach ($rows as $row) {
            $payload = [];
            foreach ($row as $idx => $val) {
                $key = $headerMap[$idx] ?? "col_{$idx}";
                $payload[$key] = trim((string) $val);
            }

            $normalized = $this->extractAndNormalizePayload($payload);

            if (empty($normalized['visitor_name'])) {
                continue;
            }

            // Abaikan respon yang disubmit sebelum atau saat aksi "Kosongkan Log" dilakukan
            $targetRoomSlug = $normalized['room_slug'] ?? 'referensi';
            $effectiveCutoff = match ($targetRoomSlug) {
                'referensi' => $cutoffRef ?: $cutoffAll,
                'tik' => $cutoffTik ?: $cutoffAll,
                default => $cutoffAll,
            };

            if ($effectiveCutoff && ! empty($normalized['check_in_at'])) {
                $cutoffDate = Carbon::parse($effectiveCutoff, 'Asia/Jakarta');
                if ($normalized['check_in_at']->lessThanOrEqualTo($cutoffDate)) {
                    $skippedCount++;

                    continue;
                }
            }

            // Deduplicate: check if same visitor name and check_in date already exists
            $checkInDate = $normalized['check_in_at']->toDateString();
            $existingLog = GuestLog::whereRaw('LOWER(TRIM(visitor_name)) = ?', [strtolower($normalized['visitor_name'])])
                ->whereDate('check_in_at', $checkInDate)
                ->first();

            if (! $existingLog) {
                $guestLog = $this->createGuestLog($normalized);
                $guestLog->load(['room', 'purpose']);
                $importedLogs[] = $this->formatLogForFrontend($guestLog);
            } else {
                if ($existingLog->entry_method === 'google_form') {
                    $updates = [];
                    if ($existingLog->member_number !== $normalized['member_number']) {
                        $updates['member_number'] = $normalized['member_number'];
                    }
                    if ($existingLog->phone_number !== $normalized['phone_number']) {
                        $updates['phone_number'] = $normalized['phone_number'];
                    }
                    if (! empty($updates)) {
                        $existingLog->update($updates);
                        $existingLog->load(['room', 'purpose']);
                        $updatedLogs[] = $this->formatLogForFrontend($existingLog);
                    }
                }
                $skippedCount++;
            }
        }

        return [
            'success' => true,
            'imported_count' => count($importedLogs),
            'skipped_count' => $skippedCount,
            'new_logs' => $importedLogs,
            'updated_logs' => $updatedLogs,
            'total_all' => GuestLog::count(),
            'message' => count($importedLogs) > 0
                ? 'Sinkronisasi berhasil! '.count($importedLogs).' data respon baru otomatis dimasukkan.'
                : 'Data sudah mutakhir. Tidak ada tanggapan Google Form baru.',
        ];
    }

    /**
     * Resolve candidate direct CSV URLs from any Google Sheet URL.
     *
     * @return string[]
     */
    protected function resolveCandidateUrls(string $url): array
    {
        $url = trim($url);
        $candidates = [];

        if (preg_match('#docs\.google\.com/spreadsheets/d/([a-zA-Z0-9-_]+)#', $url, $matches)) {
            $sheetId = $matches[1];
            $gid = null;

            if (preg_match('/[?&#]gid=([0-9]+)/', $url, $gidMatches)) {
                $gid = $gidMatches[1];
            }

            $gidParam = $gid !== null ? "&gid={$gid}" : '';

            // 1. Google Visualization CSV export (best for shared/published sheets)
            $candidates[] = "https://docs.google.com/spreadsheets/d/{$sheetId}/gviz/tq?tqx=out:csv".$gidParam;
            // 2. Direct export URL
            $candidates[] = "https://docs.google.com/spreadsheets/d/{$sheetId}/export?format=csv".($gid !== null ? "&gid={$gid}" : '');
            // 3. Published web CSV export
            $candidates[] = "https://docs.google.com/spreadsheets/d/{$sheetId}/pub?output=csv".$gidParam;
        }

        $candidates[] = $url;

        return array_unique($candidates);
    }

    /**
     * Helper to extract and normalize fields from diverse Google Forms / Apps Script formats.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    protected function extractAndNormalizePayload(array $payload): array
    {
        // 1. Room Name / Slug
        $rawRoom = $this->findValue($payload, [
            'pilih ruangan tujuan *',
            'pilih ruangan tujuan',
            'ruangan',
            'ruang',
            'room_slug',
            'room_name',
            'room',
        ]);

        $roomSlug = 'referensi';
        if ($rawRoom) {
            $lowerRoom = strtolower((string) $rawRoom);
            if (str_contains($lowerRoom, 'tik') || str_contains($lowerRoom, 'komputer')) {
                $roomSlug = 'tik';
            } elseif (str_contains($lowerRoom, 'referensi')) {
                $roomSlug = 'referensi';
            }
        }

        // 2. Visitor Name
        $visitorName = (string) $this->findValue($payload, [
            'nama lengkap pengunjung *',
            'nama lengkap pengunjung',
            'nama lengkap pemustaka',
            'nama pemustaka',
            'nama lengkap',
            'nama pengunjung',
            'visitor_name',
            'nama',
            'name',
        ]);

        $visitorName = strip_tags(trim($visitorName));
        if (
            strlen($visitorName) > 70 ||
            preg_match('/[<>{};=()]/', $visitorName) ||
            preg_match('/\b(function|var|script|doctype|eval|window|document|typeof|Object)\b/i', $visitorName)
        ) {
            $visitorName = '';
        }

        // 3. Category
        $rawCategory = $this->findValue($payload, [
            'kategori *',
            'kategori',
            'category',
            'status',
        ]);

        $category = 'Umum';
        if ($rawCategory) {
            $lowerCat = strtolower(trim((string) $rawCategory));
            if (str_contains($lowerCat, 'mahasiswa') || str_contains($lowerCat, 'kuliah')) {
                $category = 'Mahasiswa';
            } elseif (str_contains($lowerCat, 'pelajar') || str_contains($lowerCat, 'siswa') || str_contains($lowerCat, 'sekolah') || str_contains($lowerCat, 'santri')) {
                $category = 'Pelajar';
            } elseif (str_contains($lowerCat, 'asn') || str_contains($lowerCat, 'pegawai') || str_contains($lowerCat, 'pns') || str_contains($lowerCat, 'guru') || str_contains($lowerCat, 'dosen')) {
                $category = 'ASN/Pegawai';
            } else {
                $category = 'Umum';
            }
        }

        // 4. Institution / District
        $institution = (string) $this->findValue($payload, [
            'asal sekolah / kampus / kecamatan *',
            'asal sekolah / kampus / kecamatan',
            'asal sekolah',
            'asal instansi',
            'asal',
            'institution_or_district',
            'institution',
            'origin',
            'instansi',
            'kecamatan',
        ]) ?: 'Subang';

        // 5. Purpose
        $purpose = (string) $this->findValue($payload, [
            'keperluan kunjungan *',
            'keperluan kunjungan',
            'keperluan',
            'tujuan kunjungan',
            'tujuan',
            'purpose',
            'purpose_text',
        ]) ?: ($roomSlug === 'referensi' ? 'Membaca Koleksi Referensi & Riset' : 'Layanan Komputer & Akses Internet');

        // 6. Optional Member number & Phone number
        $rawMemberNumber = $this->findValue($payload, [
            'anggota/non.anggota (isi apabila anggota)*',
            'anggota/non.anggota (isi apabila anggota)',
            'anggota/non.anggota',
            'isi apabila anggota',
            'no. anggota',
            'nomor anggota',
            'member_number',
            'no_anggota',
            'anggota',
        ]);
        $memberNumber = GuestLog::normalizeMemberNumber($rawMemberNumber);
        $phoneNumber = $this->findValue($payload, ['no. hp', 'nomor whatsapp', 'phone_number', 'phone', 'whatsapp']);

        // 7. Check-in Timestamp
        $rawTimestamp = $this->findValue($payload, ['timestamp', 'waktu tanggapan', 'waktu', 'tanggal', 'date', 'created_at']);
        $checkInAt = Carbon::now('Asia/Jakarta');
        if ($rawTimestamp) {
            $cleanTimestamp = trim((string) $rawTimestamp);
            try {
                if (preg_match('/^\d{1,2}\/\d{1,2}\/\d{4}/', $cleanTimestamp)) {
                    $cleanTimestamp = str_replace('/', '-', $cleanTimestamp);
                }
                $parsed = Carbon::parse($cleanTimestamp, 'Asia/Jakarta');
                if ($parsed->year > 2020) {
                    $checkInAt = $parsed;
                }
            } catch (Exception) {
                $checkInAt = Carbon::now('Asia/Jakarta');
            }
        }

        return [
            'room_slug' => $roomSlug,
            'visitor_name' => trim($visitorName),
            'category' => $category,
            'institution_or_district' => trim($institution),
            'purpose' => trim($purpose),
            'member_number' => $memberNumber,
            'phone_number' => $phoneNumber ? trim((string) $phoneNumber) : null,
            'check_in_at' => $checkInAt,
            'entry_method' => 'google_form',
        ];
    }

    /**
     * Find a value in payload by candidate keys (exact match first, then substring match).
     *
     * @param  array<string, mixed>  $payload
     * @param  string[]  $candidateKeys
     */
    protected function findValue(array $payload, array $candidateKeys): mixed
    {
        // First pass: exact matches by candidates priority
        foreach ($candidateKeys as $cand) {
            foreach ($payload as $key => $value) {
                $normKey = strtolower(trim((string) $key));
                if ($normKey === $cand) {
                    $val = is_array($value) ? ($value[0] ?? null) : $value;
                    if (! is_null($val) && $val !== '') {
                        return $val;
                    }
                }
            }
        }

        // Second pass: substring match
        foreach ($candidateKeys as $cand) {
            foreach ($payload as $key => $value) {
                $normKey = strtolower(trim((string) $key));
                if (str_contains($normKey, $cand)) {
                    $val = is_array($value) ? ($value[0] ?? null) : $value;
                    if (! is_null($val) && $val !== '') {
                        return $val;
                    }
                }
            }
        }

        return null;
    }

    /**
     * Create a GuestLog record with proper code & room relations.
     *
     * @param  array<string, mixed>  $data
     */
    protected function createGuestLog(array $data): GuestLog
    {
        $room = Room::where('slug', $data['room_slug'])->first();
        if (! $room) {
            $room = Room::first();
        }

        if (! $room) {
            throw new RuntimeException('Ruangan tujuan belum tersedia di database. Jalankan seeder terlebih dahulu.');
        }

        $matchedPurpose = VisitPurpose::where('room_id', $room->id)
            ->where('purpose_name', $data['purpose'])
            ->first();

        $candidateNum = max(GuestLog::whereDate('created_at', Carbon::today())->count() + 1, (GuestLog::max('id') ?? 0) + 1);
        $logCode = sprintf('SUB-%s-%03d', date('Y'), $candidateNum);
        while (GuestLog::where('log_code', $logCode)->exists()) {
            $candidateNum++;
            $logCode = sprintf('SUB-%s-%03d', date('Y'), $candidateNum);
        }

        $checkInAt = $data['check_in_at'] ?? Carbon::now();

        return GuestLog::create([
            'log_code' => $logCode,
            'room_id' => $room->id,
            'purpose_id' => $matchedPurpose?->id,
            'purpose_text' => $data['purpose'],
            'visitor_name' => $data['visitor_name'],
            'member_number' => $data['member_number'] ?? null,
            'phone_number' => $data['phone_number'] ?? null,
            'category' => $data['category'],
            'institution_or_district' => $data['institution_or_district'],
            'check_in_at' => $checkInAt,
            'check_out_at' => null,
            'entry_method' => 'google_form',
            'created_at' => $checkInAt,
            'updated_at' => $checkInAt,
        ]);
    }

    /**
     * Format a GuestLog model into the frontend Inertia payload structure.
     *
     * @return array<string, mixed>
     */
    protected function formatLogForFrontend(GuestLog $guestLog): array
    {
        return [
            'id' => $guestLog->id,
            'log_code' => $guestLog->log_code,
            'room_slug' => $guestLog->room?->slug,
            'room_name' => $guestLog->room?->room_name,
            'visitor_name' => $guestLog->visitor_name,
            'member_number' => $guestLog->member_number,
            'phone_number' => $guestLog->phone_number,
            'category' => $guestLog->category,
            'institution_or_district' => $guestLog->institution_or_district,
            'purpose' => $guestLog->purpose !== null ? $guestLog->purpose->purpose_name : $guestLog->purpose_text,
            'check_in' => $guestLog->check_in_at ? Carbon::parse($guestLog->check_in_at)->timezone('Asia/Jakarta')->format('H:i') : null,
            'check_in_full' => $guestLog->check_in_at ? Carbon::parse($guestLog->check_in_at)->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i') : null,
            'check_out' => $guestLog->check_out_at ? Carbon::parse($guestLog->check_out_at)->timezone('Asia/Jakarta')->format('H:i') : null,
            'is_active' => is_null($guestLog->check_out_at),
            'entry_method' => $guestLog->entry_method ?? 'google_form',
        ];
    }
}
