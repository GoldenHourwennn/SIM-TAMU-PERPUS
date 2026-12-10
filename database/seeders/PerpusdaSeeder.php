<?php

namespace Database\Seeders;

use App\Models\GuestLog;
use App\Models\Room;
use App\Models\User;
use App\Models\VisitPurpose;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class PerpusdaSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // 1. Ruangan
        $refRoom = Room::firstOrCreate(
            ['slug' => 'referensi'],
            [
                'room_code' => 'REF-01',
                'room_name' => 'Ruangan Referensi',
                'is_active' => true,
            ]
        );

        $tikRoom = Room::firstOrCreate(
            ['slug' => 'tik'],
            [
                'room_code' => 'TIK-01',
                'room_name' => 'Ruangan TIK',
                'is_active' => true,
            ]
        );

        // 2. Tujuan Kunjungan Referensi
        $refPurposes = [
            'Riset / Penyusunan Skripsi & Tesis',
            'Membaca Koleksi Referensi & Literatur Khusus',
            'Pencarian Arsip & Dokumen Daerah Subang',
            'Mengerjakan Tugas Akademik (Baca di Tempat)',
            'Konsultasi Literatur dengan Pustakawan',
        ];

        foreach ($refPurposes as $p) {
            VisitPurpose::firstOrCreate([
                'room_id' => $refRoom->id,
                'purpose_name' => $p,
            ], [
                'is_active' => true,
            ]);
        }

        // 2. Tujuan Kunjungan TIK
        $tikPurposes = [
            'Akses Komputer & Layanan Internet Gratis',
            'Pengerjaan Tugas Sekolah / Kuliah Digital',
            'Akses E-Book / Perpustakaan Digital (iSubang)',
            'Pelatihan / Literasi Digital & TIK',
            'Pencetakan / Pengolahan Dokumen',
        ];

        foreach ($tikPurposes as $p) {
            VisitPurpose::firstOrCreate([
                'room_id' => $tikRoom->id,
                'purpose_name' => $p,
            ], [
                'is_active' => true,
            ]);
        }

        // 3. User Petugas / Admin
        User::firstOrCreate(
            ['email' => 'pustakawan@perpusda.subang.go.id'],
            [
                'name' => 'Pustakawan Layanan',
                'password' => Hash::make('subangjawara'),
                'role' => 'super_admin',
                'email_verified_at' => now(),
            ]
        );

        // 4. Sample Guest Logs
        $sampleLogs = [
            [
                'log_code' => 'SUB-2026-001',
                'room_id' => $refRoom->id,
                'purpose_text' => 'Riset / Penyusunan Skripsi & Tesis',
                'visitor_name' => 'Siti Nurhaliza',
                'member_number' => 'SUB-20250891',
                'phone_number' => '081234567890',
                'category' => 'Mahasiswa',
                'institution_or_district' => 'Universitas Subang (UNSUB)',
                'check_in_at' => Carbon::today()->setHour(8)->setMinute(30),
                'check_out_at' => Carbon::today()->setHour(10)->setMinute(15),
                'entry_method' => 'qr_scan',
            ],
            [
                'log_code' => 'SUB-2026-002',
                'room_id' => $tikRoom->id,
                'purpose_text' => 'Pengerjaan Tugas Sekolah / Kuliah Digital',
                'visitor_name' => 'Ahmad Fauzi Pratama',
                'member_number' => null,
                'phone_number' => '085712349876',
                'category' => 'Pelajar',
                'institution_or_district' => 'SMAN 1 Subang',
                'check_in_at' => Carbon::today()->setHour(9)->setMinute(5),
                'check_out_at' => Carbon::today()->setHour(11)->setMinute(0),
                'entry_method' => 'qr_scan',
            ],
            [
                'log_code' => 'SUB-2026-003',
                'room_id' => $tikRoom->id,
                'purpose_text' => 'Akses Komputer & Layanan Internet Gratis',
                'visitor_name' => 'Dedi Kurniawan, S.Sos',
                'member_number' => 'SUB-20240112',
                'phone_number' => '081398765432',
                'category' => 'ASN/Pegawai',
                'institution_or_district' => 'Dinas Pendidikan Kab. Subang',
                'check_in_at' => Carbon::today()->setHour(9)->setMinute(45),
                'check_out_at' => null,
                'entry_method' => 'qr_scan',
            ],
            [
                'log_code' => 'SUB-2026-004',
                'room_id' => $refRoom->id,
                'purpose_text' => 'Membaca Koleksi Referensi & Literatur Khusus',
                'visitor_name' => 'Rina Marlina',
                'member_number' => 'SUB-20260045',
                'phone_number' => '089611223344',
                'category' => 'Mahasiswa',
                'institution_or_district' => 'Politeknik Negeri Subang',
                'check_in_at' => Carbon::today()->setHour(10)->setMinute(20),
                'check_out_at' => null,
                'entry_method' => 'qr_scan',
            ],
            [
                'log_code' => 'SUB-2026-005',
                'room_id' => $tikRoom->id,
                'purpose_text' => 'Akses E-Book / Perpustakaan Digital (iSubang)',
                'visitor_name' => 'Hendra Wijaya',
                'member_number' => null,
                'phone_number' => null,
                'category' => 'Umum',
                'institution_or_district' => 'Kec. Pagaden',
                'check_in_at' => Carbon::today()->setHour(11)->setMinute(10),
                'check_out_at' => null,
                'entry_method' => 'manual_admin',
            ],
            [
                'log_code' => 'SUB-2026-006',
                'room_id' => $refRoom->id,
                'purpose_text' => 'Mengerjakan Tugas Akademik (Baca di Tempat)',
                'visitor_name' => 'Neng Yulia',
                'member_number' => null,
                'phone_number' => '082144556677',
                'category' => 'Pelajar',
                'institution_or_district' => 'MAN 1 Subang',
                'check_in_at' => Carbon::today()->setHour(13)->setMinute(15),
                'check_out_at' => null,
                'entry_method' => 'qr_scan',
            ],
        ];

        foreach ($sampleLogs as $log) {
            GuestLog::updateOrCreate(
                ['log_code' => $log['log_code']],
                $log
            );
        }
    }
}
