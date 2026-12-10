<?php

use App\Http\Controllers\GoogleFormWebhookController;
use App\Models\Room;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    Room::firstOrCreate(
        ['slug' => 'referensi'],
        ['room_code' => 'REF-01', 'room_name' => 'Ruangan Referensi', 'is_active' => true]
    );
    Room::firstOrCreate(
        ['slug' => 'tik'],
        ['room_code' => 'TIK-01', 'room_name' => 'Ruangan TIK', 'is_active' => true]
    );
});

test('google form webhook accepts submission with google forms question headers', function () {
    $response = $this->postJson('/api/webhooks/google-form', [
        'Pilih Ruangan Tujuan *' => 'Ruang Referensi',
        'Nama Lengkap Pengunjung *' => 'Rina Kartika',
        'Kategori *' => 'Mahasiswa',
        'Asal Sekolah / Kampus / Kecamatan *' => 'Universitas Subang (UNSUB)',
        'Keperluan Kunjungan *' => 'Mencari referensi skripsi jurnal sejarah',
        'Timestamp' => '19/11/2026 09:30:00',
    ]);

    $response->assertStatus(201);
    $response->assertJson([
        'success' => true,
        'data' => [
            'visitor_name' => 'Rina Kartika',
            'room_name' => 'Ruangan Referensi',
            'entry_method' => 'google_form',
        ],
    ]);

    $this->assertDatabaseHas('guest_logs', [
        'visitor_name' => 'Rina Kartika',
        'category' => 'Mahasiswa',
        'institution_or_district' => 'Universitas Subang (UNSUB)',
        'entry_method' => 'google_form',
    ]);
});

test('google form webhook accepts google apps script array-valued namedValues', function () {
    $response = $this->postJson('/api/webhooks/google-form', [
        'Pilih Ruangan Tujuan *' => ['Ruangan TIK'],
        'Nama Lengkap Pengunjung *' => ['Deni Pratama'],
        'Kategori *' => ['Pelajar'],
        'Asal Sekolah / Kampus / Kecamatan *' => ['SMKN 1 Subang'],
        'Keperluan Kunjungan *' => ['Akses internet dan penelusuran materi ujian'],
    ]);

    $response->assertStatus(201);
    $this->assertDatabaseHas('guest_logs', [
        'visitor_name' => 'Deni Pratama',
        'category' => 'Pelajar',
        'institution_or_district' => 'SMKN 1 Subang',
        'entry_method' => 'google_form',
    ]);
});

test('google form webhook returns 422 if visitor name is missing', function () {
    $response = $this->postJson('/api/webhooks/google-form', [
        'Pilih Ruangan Tujuan *' => 'Ruang Referensi',
    ]);

    $response->assertStatus(422);
    $response->assertJson([
        'success' => false,
    ]);
});

test('admin can trigger google form test simulation', function () {
    $response = $this->post('/admin/google-form/test', [
        'room_slug' => 'referensi',
        'visitor_name' => 'Pemustaka Uji Coba',
        'category' => 'Mahasiswa',
        'institution_or_district' => 'UNSUB',
        'purpose' => 'Riset Ilmiah',
    ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('guest_logs', [
        'visitor_name' => 'Pemustaka Uji Coba',
        'entry_method' => 'google_form',
    ]);
});

test('google form webhook and sheet sync parse Anggota/Non.Anggota field accurately', function () {
    $csvContent = implode("\n", [
        'Timestamp,Pilih Ruangan Tujuan *,Nama Lengkap Pengunjung *,Kategori *,Asal Sekolah / Kampus / Kecamatan *,Keperluan Kunjungan *,Kontak / WhatsApp *,Anggota/Non.Anggota (isi apabila anggota)*',
        now()->format('d/m/Y H:i:s').',Ruangan TIK,Siti Rahmawati,Mahasiswa,UNSUB,Riset,081234567890,SUB-2026-007',
        now()->format('d/m/Y H:i:s').',Ruang Referensi,Budi Kosong,Umum,Subang,Membaca,081298765432,',
        now()->format('d/m/Y H:i:s').',Ruang Referensi,Ani NonAnggota,Pelajar,SMAN 1 Subang,Belajar,081111222333,Non-Anggota',
    ]);

    $controller = app(GoogleFormWebhookController::class);
    $result = $controller->performSheetSync(null, $csvContent, true);

    expect($result['success'])->toBeTrue();
    expect($result['imported_count'])->toBe(3);

    $this->assertDatabaseHas('guest_logs', [
        'visitor_name' => 'Siti Rahmawati',
        'member_number' => 'SUB-2026-007',
        'phone_number' => '081234567890',
    ]);

    $this->assertDatabaseHas('guest_logs', [
        'visitor_name' => 'Budi Kosong',
        'member_number' => null,
    ]);

    $this->assertDatabaseHas('guest_logs', [
        'visitor_name' => 'Ani NonAnggota',
        'member_number' => null,
    ]);
});
