<?php

use App\Http\Controllers\GoogleFormWebhookController;
use App\Models\GuestLog;
use App\Models\Room;
use App\Models\VisitPurpose;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;

test('portal main page renders with rooms, guest logs, and kpi data', function () {
    $response = $this->get('/');

    $response->assertStatus(200);
    $response->assertInertia(fn (Assert $page) => $page
        ->component('Welcome')
        ->has('rooms')
        ->has('guestLogs')
        ->has('kpi')
        ->has('categoryStats')
    );
});

test('scanning qr code directs visitor directly to form mode with preselected room', function () {
    $response = $this->get('/?ruang=referensi');

    $response->assertStatus(200);
    $response->assertInertia(fn (Assert $page) => $page
        ->component('Welcome')
        ->where('initialMode', 'form')
        ->where('initialRoom', 'referensi')
        ->where('hasScannedRoom', true)
    );
});

test('visitor can check in to a room via guest-logs post', function () {
    $room = Room::firstOrCreate(
        ['slug' => 'referensi'],
        ['room_code' => 'REF-01', 'room_name' => 'Ruangan Referensi', 'is_active' => true]
    );

    $response = $this->post('/guest-logs', [
        'room_slug' => 'referensi',
        'visitor_name' => 'Budi Santoso',
        'member_number' => 'SUB-20269999',
        'phone_number' => '081234567899',
        'category' => 'Mahasiswa',
        'institution_or_district' => 'Universitas Mandiri Subang',
        'purpose' => 'Riset / Penyusunan Skripsi & Tesis',
        'entry_method' => 'qr_scan',
    ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('guest_logs', [
        'visitor_name' => 'Budi Santoso',
        'room_id' => $room->id,
        'category' => 'Mahasiswa',
    ]);
});

test('visitor can check out from a room', function () {
    $room = Room::firstOrCreate(
        ['slug' => 'referensi'],
        ['room_code' => 'REF-01', 'room_name' => 'Ruangan Referensi', 'is_active' => true]
    );

    $guestLog = GuestLog::create([
        'log_code' => 'SUB-2026-999',
        'room_id' => $room->id,
        'visitor_name' => 'Dewi Lestari',
        'category' => 'Umum',
        'institution_or_district' => 'Kec. Jalancagak',
        'purpose_text' => 'Membaca Buku',
        'check_in_at' => now(),
        'check_out_at' => null,
        'entry_method' => 'qr_scan',
    ]);

    $response = $this->post("/guest-logs/{$guestLog->id}/checkout");

    $response->assertRedirect();
    expect($guestLog->fresh()->check_out_at)->not->toBeNull();
});

test('admin can checkout all active visitors at once', function () {
    $room = Room::firstOrCreate(
        ['slug' => 'referensi'],
        ['room_code' => 'REF-01', 'room_name' => 'Ruangan Referensi', 'is_active' => true]
    );

    $log1 = GuestLog::create([
        'log_code' => 'SUB-2026-901',
        'room_id' => $room->id,
        'visitor_name' => 'Pengunjung Satu',
        'category' => 'Umum',
        'institution_or_district' => 'Subang',
        'purpose_text' => 'Membaca',
        'check_in_at' => now(),
        'check_out_at' => null,
        'entry_method' => 'qr_scan',
    ]);

    $log2 = GuestLog::create([
        'log_code' => 'SUB-2026-902',
        'room_id' => $room->id,
        'visitor_name' => 'Pengunjung Dua',
        'category' => 'Mahasiswa',
        'institution_or_district' => 'Subang',
        'purpose_text' => 'Riset',
        'check_in_at' => now(),
        'check_out_at' => null,
        'entry_method' => 'qr_scan',
    ]);

    $response = $this->post('/guest-logs/checkout-all');

    $response->assertRedirect();
    expect($log1->fresh()->check_out_at)->not->toBeNull();
    expect($log2->fresh()->check_out_at)->not->toBeNull();
});

test('admin can export guest logs as excel with accurate entry methods', function () {
    $room = Room::firstOrCreate(
        ['slug' => 'referensi'],
        ['room_code' => 'REF-01', 'room_name' => 'Ruangan Referensi', 'is_active' => true]
    );

    GuestLog::create([
        'log_code' => 'EXP-GF-1',
        'room_id' => $room->id,
        'visitor_name' => 'Tamu Google Form',
        'category' => 'Mahasiswa',
        'institution_or_district' => 'UNSUB',
        'purpose_text' => 'Riset',
        'check_in_at' => now(),
        'entry_method' => 'google_form',
    ]);

    GuestLog::create([
        'log_code' => 'EXP-QR-1',
        'room_id' => $room->id,
        'visitor_name' => 'Tamu Scan QR',
        'category' => 'Umum',
        'institution_or_district' => 'Subang',
        'purpose_text' => 'Membaca',
        'check_in_at' => now(),
        'entry_method' => 'qr_scan',
    ]);

    GuestLog::create([
        'log_code' => 'EXP-MN-1',
        'room_id' => $room->id,
        'visitor_name' => 'Tamu Manual',
        'category' => 'Pelajar',
        'institution_or_district' => 'SMAN 1',
        'purpose_text' => 'Belajar',
        'check_in_at' => now(),
        'entry_method' => 'manual_admin',
    ]);

    $response = $this->get('/admin/guest-logs/export');

    $response->assertStatus(200);
    $response->assertHeader('Content-Type', 'application/vnd.ms-excel; charset=UTF-8');

    $content = $response->streamedContent();
    expect($content)->toContain('Google Form');
    expect($content)->toContain('Scan QR');
    expect($content)->toContain('Manual');
});

test('admin can export guest logs as csv with accurate entry methods', function () {
    $room = Room::firstOrCreate(
        ['slug' => 'tik'],
        ['room_code' => 'TIK-01', 'room_name' => 'Ruangan TIK', 'is_active' => true]
    );

    GuestLog::create([
        'log_code' => 'CSV-GF-1',
        'room_id' => $room->id,
        'visitor_name' => 'Tamu CSV GForm',
        'category' => 'Mahasiswa',
        'institution_or_district' => 'UNSUB',
        'purpose_text' => 'Internet',
        'check_in_at' => now(),
        'entry_method' => 'google_form',
    ]);

    $response = $this->get('/admin/guest-logs/export?format=csv');

    $response->assertStatus(200);
    $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

    $content = $response->streamedContent();
    expect($content)->toContain('Google Form');
});

test('admin can clear all guest logs across all rooms', function () {
    $roomRef = Room::firstOrCreate(
        ['slug' => 'referensi'],
        ['room_code' => 'REF-01', 'room_name' => 'Ruangan Referensi', 'is_active' => true]
    );
    $roomTik = Room::firstOrCreate(
        ['slug' => 'tik'],
        ['room_code' => 'TIK-01', 'room_name' => 'Ruangan TIK', 'is_active' => true]
    );

    GuestLog::create([
        'log_code' => 'LOG-CLR-1',
        'room_id' => $roomRef->id,
        'visitor_name' => 'User Ref',
        'category' => 'Umum',
        'institution_or_district' => 'Subang',
        'purpose_text' => 'Buku',
        'check_in_at' => now(),
        'entry_method' => 'qr_scan',
    ]);

    GuestLog::create([
        'log_code' => 'LOG-CLR-2',
        'room_id' => $roomTik->id,
        'visitor_name' => 'User Tik',
        'category' => 'Mahasiswa',
        'institution_or_district' => 'Bandung',
        'purpose_text' => 'Komputer',
        'check_in_at' => now(),
        'entry_method' => 'manual_admin',
    ]);

    expect(GuestLog::count())->toBeGreaterThanOrEqual(2);

    $response = $this->post('/guest-logs/clear-all');

    $response->assertRedirect();
    $response->assertSessionHas('success');
    expect(GuestLog::count())->toBe(0);
});

test('admin can clear guest logs for a specific room only', function () {
    $roomRef = Room::firstOrCreate(
        ['slug' => 'referensi'],
        ['room_code' => 'REF-01', 'room_name' => 'Ruangan Referensi', 'is_active' => true]
    );
    $roomTik = Room::firstOrCreate(
        ['slug' => 'tik'],
        ['room_code' => 'TIK-01', 'room_name' => 'Ruangan TIK', 'is_active' => true]
    );

    $refLog = GuestLog::create([
        'log_code' => 'LOG-REF-1',
        'room_id' => $roomRef->id,
        'visitor_name' => 'Tamu Referensi',
        'category' => 'Pelajar',
        'institution_or_district' => 'Subang',
        'purpose_text' => 'Membaca',
        'check_in_at' => now(),
        'entry_method' => 'qr_scan',
    ]);

    $tikLog = GuestLog::create([
        'log_code' => 'LOG-TIK-1',
        'room_id' => $roomTik->id,
        'visitor_name' => 'Tamu TIK',
        'category' => 'Umum',
        'institution_or_district' => 'Subang',
        'purpose_text' => 'Internet',
        'check_in_at' => now(),
        'entry_method' => 'qr_scan',
    ]);

    $response = $this->post('/guest-logs/clear-all', [
        'room_slug' => 'referensi',
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('success');
    expect(GuestLog::where('id', $refLog->id)->exists())->toBeFalse();
    expect(GuestLog::where('id', $tikLog->id)->exists())->toBeTrue();
});

test('google sheet sync ignores rows submitted prior to clear-all cutoff', function () {
    $roomRef = Room::firstOrCreate(
        ['slug' => 'referensi'],
        ['room_code' => 'REF-01', 'room_name' => 'Ruangan Referensi', 'is_active' => true]
    );

    // Set cutoff to 10 minutes ago
    Cache::forever('google_sheet_sync_cutoff_all', now()->subMinutes(10)->toIso8601String());

    $pastCsv = "Timestamp,Pilih Ruangan Tujuan *,Nama Lengkap Pengunjung *,Kategori *,Asal Sekolah / Kampus / Kecamatan *,Keperluan Kunjungan *\n".
        now()->subMinutes(15)->format('d/m/Y H:i:s').",Ruang Referensi,Tamu Lama,Umum,Subang,Membaca Buku\n".
        now()->subMinutes(2)->format('d/m/Y H:i:s').',Ruang Referensi,Tamu Baru,Umum,Subang,Membaca Buku';

    $controller = app(GoogleFormWebhookController::class);
    $result = $controller->performSheetSync(null, $pastCsv);

    expect($result['success'])->toBeTrue();
    expect($result['imported_count'])->toBe(1);
    expect($result['skipped_count'])->toBe(1);
    expect(GuestLog::where('visitor_name', 'Tamu Lama')->exists())->toBeFalse();
    expect(GuestLog::where('visitor_name', 'Tamu Baru')->exists())->toBeTrue();
});

test('visitor check-in is rejected with validation error when no room exists', function () {
    $response = $this->post('/guest-logs', [
        'room_slug' => 'referensi',
        'visitor_name' => 'Budi Santoso',
        'category' => 'Mahasiswa',
        'institution_or_district' => 'Universitas Mandiri Subang',
        'purpose' => 'Riset / Penyusunan Skripsi & Tesis',
        'entry_method' => 'qr_scan',
    ]);

    $response->assertRedirect();
    $response->assertSessionHasErrors([
        'room_slug' => 'Ruangan tujuan belum tersedia. Hubungi petugas perpustakaan.',
    ]);
    $this->assertDatabaseCount('guest_logs', 0);
});

test('visitor check-in flashes last receipt through inertia', function () {
    Room::firstOrCreate(
        ['slug' => 'referensi'],
        ['room_code' => 'REF-01', 'room_name' => 'Ruangan Referensi', 'is_active' => true]
    );

    $response = $this->followingRedirects()->post('/guest-logs', [
        'room_slug' => 'referensi',
        'visitor_name' => 'Budi Santoso',
        'category' => 'Mahasiswa',
        'institution_or_district' => 'Universitas Mandiri Subang',
        'purpose' => 'Riset / Penyusunan Skripsi & Tesis',
        'entry_method' => 'qr_scan',
    ]);

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('Welcome')
        ->hasFlash('lastReceipt.name', 'Budi Santoso')
        ->hasFlash('lastReceipt.room_name', 'Ruangan Referensi')
        ->hasFlash('lastReceipt.log_code')
    );
});

test('room, visit purpose, and guest log factories create records', function () {
    $room = Room::factory()->create();
    $purpose = VisitPurpose::factory()->for($room)->create();
    $guestLog = GuestLog::factory()->for($room)->create();

    expect($purpose->room_id)->toBe($room->id);
    expect($guestLog->room_id)->toBe($room->id);
    expect($guestLog->check_in_at)->not->toBeNull();

    $this->assertDatabaseHas('rooms', [
        'id' => $room->id,
        'slug' => $room->slug,
    ]);
    $this->assertDatabaseHas('visit_purposes', [
        'id' => $purpose->id,
        'room_id' => $room->id,
    ]);
    $this->assertDatabaseHas('guest_logs', [
        'id' => $guestLog->id,
        'room_id' => $room->id,
    ]);
});
