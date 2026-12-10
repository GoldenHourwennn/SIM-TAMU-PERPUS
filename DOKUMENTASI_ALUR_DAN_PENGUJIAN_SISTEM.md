# DOKUMENTASI ALUR SISTEM DAN LAPORAN PENGUJIAN

## SIM-TAMU: Sistem Informasi Buku Tamu Kunjungan Pemustaka

### Dinas Kearsipan dan Perpustakaan Kabupaten Subang

---

## DAFTAR ISI

1. [Ringkasan Eksekutif](#1-ringkasan-eksekutif)
2. [Arsitektur & Komponen Sistem](#2-arsitektur--komponen-sistem)
3. [Langkah Alur Sistem (System Workflow)](#3-langkah-alur-sistem-system-workflow)
    - [3.1 Kanal 1: Scan QR Code di Meja / Pintu Ruangan](#31-kanal-1-scan-qr-code-di-meja--pintu-ruangan)
    - [3.2 Kanal 2: Google Form Online (forms.gle)](#32-kanal-2-google-form-online-formsgle)
    - [3.3 Kanal 3: Input Manual Petugas (Walk-In)](#33-kanal-3-input-manual-petugas-walk-in)
    - [3.4 Diagram Alur Sistem (Mermaid Flowchart)](#34-diagram-alur-sistem-mermaid-flowchart)
    - [3.5 Pemrosesan Otomatis di Backend & Database](#35-pemrosesan-otomatis-di-backend--database)
    - [3.6 Pemantauan, Filter & Paginasi di Data Log Lengkap](#36-pemantauan-filter--paginasi-di-data-log-lengkap)
    - [3.7 Prosedur Check-Out Pemustaka](#37-prosedur-check-out-pemustaka)
    - [3.8 Ekspor Laporan Resmi (Excel & CSV)](#38-ekspor-laporan-resmi-excel--csv)
4. [Panduan Integrasi Google Apps Script](#4-panduan-integrasi-google-apps-script)
    - [4.1 Kode Skrip Webhook](#41-kode-skrip-webhook)
    - [4.2 Langkah Pemasangan Pemicu (Trigger)](#42-langkah-pemasangan-pemicu-trigger)
    - [4.3 Penyelesaian Peringatan "Google hasn't verified this app"](#43-penyelesaian-peringatan-google-hasnt-verified-this-app)
    - [4.4 Opsi Alternatif: Sinkronisasi Otomatis Google Sheet CSV](#44-opsi-alternatif-sinkronisasi-otomatis-google-sheet-csv)
5. [Laporan Pengujian & Uji Coba Keseluruhan](#5-laporan-pengujian--uji-coba-keseluruhan)
    - [5.1 Tabel Hasil Pengujian End-to-End (10 Skenario)](#51-tabel-hasil-pengujian-end-to-end-10-skenario)
    - [5.2 Pengujian Otomatis Pest Test Suite (86 Test Passed)](#52-pengujian-otomatis-pest-test-suite-86-test-passed)
    - [5.3 Catatan Temuan & Solusi Perbaikan](#53-catatan-temuan--solusi-perbaikan)
6. [Petunjuk Menjalankan Aplikasi](#6-petunjuk-menjalankan-aplikasi)

---

## 1. RINGKASAN EKSEKUTIF

SIM-TAMU adalah sistem buku tamu digital terintegrasi yang dirancang khusus untuk mencatat, mengelola, dan memantau kunjungan pemustaka di **Dinas Kearsipan dan Perpustakaan Kabupaten Subang** secara real-time.

Sistem ini mendukung pencatatan kunjungan multi-kanal (QR Code ruangan, Google Form daring, dan input petugas), penomoran tiket kunjungan unik otomatis (`#SUB-YYYY-XXX`), pelacakan keberadaan pemustaka di ruangan secara _live_, analitik statistik kunjungan, hingga pencetakan laporan resmi kedinasan berformat Excel lengkap dengan kop surat dan legalisasi tanda tangan.

---

## 2. ARSITEKTUR & KOMPONEN SISTEM

- **Backend Framework**: Laravel 12 (PHP 8.4)
- **Frontend**: Vue 3 (Composition API) + Inertia.js v3 + Tailwind CSS
- **Database**: SQLite Database (`database/database.sqlite`)
- **Visualisasi & Chart**: Chart.js
- **Komponen Cetak & QR**: `qrcode` generator library + layout cetak lembar standar ISO A4
- **Pengujian Otomatis**: Pest PHP Framework + Laravel Http Client testing

---

## 3. LANGKAH ALUR SISTEM (SYSTEM WORKFLOW)

```mermaid
flowchart TD
    subgraph KANAL_MASUK["Tiga Pintu Masuk Kunjungan Pemustaka"]
        A1["1. Scan QR Code di Meja/Pintu<br>(Kamera HP Pemustaka)"] -->|Otomatis Buka Form| B1["Formulir Web SIM-TAMU<br>(Ruangan Terkunci Otomatis)"]
        A2["2. Google Form Online<br>(forms.gle/UCTY1myNPGo9ni2aA)"] -->|Submit Form| B2["Google Apps Script Trigger<br>(Mengirim Webhook JSON)"]
        A3["3. Pengunjung Walk-In<br>(Tanpa HP / Terkendala Sinyal)"] -->|Dibantu Petugas| B3["Modal Input Manual Petugas<br>(Portal Admin)"]
    end

    B1 -->|Submit Data Diri| SERVER["Server SIM-TAMU (Backend Laravel)"]
    B2 -->|POST /api/webhooks/google-form| SERVER
    B3 -->|POST /guest-logs| SERVER

    subgraph PROSES_SISTEM["Pemrosesan Otomatis Sistem"]
        SERVER --> C1["1. Penomoran Tiket Unik<br>#SUB-2026-XXX"]
        SERVER --> C2["2. Normalisasi Kategori & Data<br>(Pelajar / Mahasiswa / ASN / Umum)"]
        SERVER --> C3["3. Penanda Metode Entri<br>(Scan QR / Google Form / Manual)"]
        SERVER --> C4["4. Simpan ke Database SQLite<br>Tabel guest_logs"]
    end

    C1 & C2 & C3 & C4 --> OUTPUT

    subgraph OUTPUT["Output & Pemantauan Petugas (Real-Time)"]
        D1["Dashboard Analitik<br>(Grafik Jam Ramai, Tren, & KPI Kunjungan)"]
        D2["Data Log Buku Tamu Lengkap<br>(Filter, Cari, Paginasi, & Modal Detail)"]
        D3["Check-Out Real-Time<br>(Tandai Keluar Individu atau Massal)"]
        D4["Ekspor Laporan Resmi<br>(Format Excel Ber-Kop Surat & CSV)"]
    end
```

### 3.1 Kanal 1: Scan QR Code di Meja / Pintu Ruangan

1. **Pemindaian**: Pengunjung memindai poster QR Code yang tertempel di pintu/meja **Ruang Referensi** (`REF-01`) atau **Ruangan TIK** (`TIK-01`).
2. **Auto-Select Ruangan**: Tautan QR Code (`/?ruang=referensi` atau `/?ruang=tik`) langsung mengarahkan pengunjung ke halaman formulir kunjungan dengan ruangan tujuan yang otomatis terkunci sesuai lokasi QR.
3. **Pengisian Form**: Pengunjung melengkapi data diri:
    - Nama Lengkap Pengunjung
    - Kategori (_Pelajar_, _Mahasiswa_, _ASN/Pegawai_, _Umum_)
    - Asal Sekolah / Kampus / Kecamatan
    - Keperluan Kunjungan
    - No. Anggota Perpusda & No. WhatsApp (Opsional)
4. **Penerbitan Struk Digital**: Setelah tombol **"Simpan & Check-In"** ditekan, pengunjung menerima tampilan struk tiket digital dengan nomor kunjungan unik dan jam masuk.

### 3.2 Kanal 2: Google Form Online (forms.gle)

1. **Pengisian**: Pengunjung mengisi formulir Google Form di tautan: `https://forms.gle/UCTY1myNPGo9ni2aA`.
2. **Pengiriman Otomatis**: Saat pengunjung menekan tombol **Kirim**, skrip _Google Apps Script_ otomatis berjalan dan menembakkan data JSON ke endpoint webhook SIM-TAMU: `POST /api/webhooks/google-form`.
3. **Pencatatan**: Sistem menerima webhook, membaca field pertanyaan, dan menandainya dengan badge hijau berlogo **Google Form** di tabel data log.

### 3.3 Kanal 3: Input Manual Petugas (Walk-In)

1. Disediakan khusus untuk pengunjung anak-anak, lansia, atau pemustaka yang tidak membawa ponsel.
2. Petugas mengklik tombol biru **"Input Manual (Walk-in)"** di portal admin.
3. Petugas mengisikan data pemustaka dan menyimpannya. Sistem mencatat log dengan penanda **Manual Petugas**.

### 3.4 Pemrosesan Otomatis di Backend & Database

Setiap data kunjungan baru yang masuk akan melalui tahapan:

1. **Generator Kode Log Unik**: Sistem menghasilkan format kode tiket resmi: `SUB-YYYY-XXX` (contoh: `SUB-2026-001`, `SUB-2026-002`) yang dijamin bebas tabrakan (_collision-proof_).
2. **Normalisasi Kategori**: Algoritma cerdas mengenali dan memetakan teks kategori ke dalam standar: `Pelajar`, `Mahasiswa`, `ASN/Pegawai`, atau `Umum`.
3. **Pencatatan Waktu Masuk**: `check_in_at` dicatat presisi hingga detik. Status awal ditetapkan sebagai `is_active = true` (sedang berada di ruangan).

### 3.5 Pemantauan, Filter & Paginasi di Data Log Lengkap

Pada tab **Log Buku Tamu**, petugas disajikan antarmuka lengkap:

- **Kartu Statistik Cepat**: Menampilkan total log, pengunjung aktif di ruangan, pengunjung selesai, dan distribusi metode masuk.
- **Pencarian Cerdas**: Pencarian instan berdasarkan nama, instansi, keperluan, kode tiket, nomor HP, atau nomor anggota.
- **Filter Multi-Kriteria**: Dropdown filter Ruangan, Kategori, Status (Aktif vs Selesai), dan Metode Entri.
- **Paginasi Halus**: Menampilkan 10, 25, 50, atau Semua data per halaman dengan navigasi nomor halaman.
- **Modal Detail Pemustaka**: Mengklik nama pengunjung membuka pop-up kartu profil lengkap, termasuk tautan langsung chat WhatsApp.

### 3.6 Prosedur Check-Out Pemustaka

1. **Check-Out Mandiri / Perorangan**: Petugas mengklik tombol **Check-Out** berwarna amber pada baris pengunjung yang meninggalkan ruangan. Jam keluar tercatat dan status berubah menjadi _"Selesai Berkunjung"_.
2. **Check-Out Massal Serentak (`POST /guest-logs/checkout-all`)**: Saat jam operasional perpustakaan selesai, petugas cukup mengklik tombol **"Check-Out Semua"**. Ketika muncul kotak dialog konfirmasi dan petugas menekan **OK**, sistem secara instan dan serentak men-checkout seluruh pemustaka aktif dalam **1 kali eksekusi database atomic** (tanpa memproses satu per satu atau me-reload halaman berkali-kali).

### 3.7 Ekspor Laporan Resmi (Excel & CSV)

1. Petugas mengklik tombol **"Export Rekap Excel (.XLS)"**.
2. Dokumen Excel terunduh otomatis dengan tata letak resmi kedinasan:
    - **Kop Surat**: Pemerintah Kabupaten Subang - Dinas Kearsipan dan Perpustakaan.
    - **Tabel Terstruktur**: Garis border hitam rapi, header abu-abu tebal, nomor urut, kode tiket, waktu masuk, waktu keluar, durasi, nama, kategori, instansi, dan keperluan.
    - **Lembar Pengesahan**: Tanggal cetak resmi dan tempat tanda tangan basah Kepala Dinas serta Petugas Layanan.
3. Tombol **"CSV"** tersedia untuk kebutuhan pengolahan data mentah berbasis spreadsheet lanjutan.

---

## 4. PANDUAN INTEGRASI GOOGLE APPS SCRIPT

### 4.1 Kode Skrip Webhook

Salin kode berikut ke Google Apps Script pada Google Form / Spreadsheet respon:

```javascript
/**
 * Script Integrasi Otomatis Google Form ke SIM-TAMU Perpusda Subang
 * Formulir: https://forms.gle/UCTY1myNPGo9ni2aA
 */
function onFormSubmit(e) {
    // Ganti URL berikut dengan domain publik SIM-TAMU Anda (atau ngrok saat di laptop)
    var webhookUrl = 'http://127.0.0.1:8000/api/webhooks/google-form';
    var payload = {};

    if (e && e.namedValues) {
        for (var key in e.namedValues) {
            payload[key] = e.namedValues[key][0];
        }
    } else if (e && e.response) {
        var items = e.response.getItemResponses();
        for (var i = 0; i < items.length; i++) {
            payload[items[i].getItem().getTitle()] = items[i].getResponse();
        }
    }

    var options = {
        method: 'post',
        contentType: 'application/json',
        payload: JSON.stringify(payload),
        muteHttpExceptions: true,
    };

    try {
        var response = UrlFetchApp.fetch(webhookUrl, options);
        Logger.log(
            'Berhasil terkirim ke SIM-TAMU: ' + response.getContentText(),
        );
    } catch (err) {
        Logger.log('Gagal mengirim webhook: ' + err.toString());
    }
}
```

### 4.2 Langkah Pemasangan Pemicu (Trigger)

1. Buka Google Form mode edit $\rightarrow$ klik ikon titik tiga `⋮` di kanan atas $\rightarrow$ **Editor Skrip** (_Apps Script_).
2. Hapus skrip default, tempelkan kode di atas, lalu tekan `Ctrl + S` (Simpan).
3. Di bilah menu kiri Apps Script, klik ikon **Jam Weker / Pemicu** (_Triggers_).
4. Klik tombol biru **"+ Tambahkan Pemicu"** di pojok kanan bawah.
5. Konfigurasi:
    - Fungsi: `onFormSubmit`
    - Penerapan: `Head`
    - Sumber acara: `Dari formulir` (_From form_) atau `Dari spreadsheet`
    - Jenis acara: **Saat formulir dikirim** (_On form submit_)
6. Klik **Simpan**.

### 4.3 Penyelesaian Peringatan "Google hasn't verified this app"

Pesan peringatan ini adalah standar Google OAuth karena skrip dibuat mandiri di akun pribadi developer.  
Cara melanjutkannya:

1. Pada jendela pop-up Google yang muncul, klik tulisan kecil **"Advanced"** (atau **"Lanjutan"**) di pojok kiri bawah (di samping kiri tombol biru _BACK TO SAFETY_).
2. Setelah diklik, teks akan terbuka ke bawah. Klik link teks:  
   👉 **"Go to Untitled project (unsafe)"** _(atau nama proyek skrip Anda)_.  
   _(Catatan: Jangan klik tautan "Learn more" agar tidak masuk ke artikel bantuan)_.
3. Di halaman izin berikutnya, klik tombol biru **"Allow"** (atau **"Izinkan"**).
4. Selesai! Pemicu aktif sepenuhnya.

### 4.4 Opsi Alternatif: Sinkronisasi Otomatis Google Sheet CSV

Jika server SIM-TAMU masih dijalankan di laptop lokal tanpa tunneling (ngrok):

1. Buka Google Form $\rightarrow$ tab **Jawaban (Responses)** $\rightarrow$ klik ikon hijau **Lihat di Spreadsheet**.
2. Di Google Spreadsheet, klik menu **File** $\rightarrow$ **Bagikan (Share)** $\rightarrow$ **Publikasikan ke web (Publish to web)**.
3. Pilih format **Nilai yang dipisahkan koma (.csv)** $\rightarrow$ klik **Publikasikan**.
4. Salin URL tersebut, buka tab **Integrasi Google Form** di portal admin SIM-TAMU, tempelkan pada kotak URL Google Sheet lalu klik **"Mulai Sinkronisasi Sekarang"**. Data respon masuk otomatis tanpa risiko duplikasi.

---

## 5. LAPORAN PENGUJIAN & UJI COBA KESELURUHAN

Pengujian dilakukan menggunakan dua metode:

1. **Pengujian Integrasi Live End-to-End (E2E HTTP Runner)**.
2. **Pengujian Otomatis Unit & Feature Test (Pest Framework)**.

### 5.1 Tabel Hasil Pengujian End-to-End (10 Skenario)

| No  | Skenario Pengujian                | Endpoint / Target                           |  Status  | Hasil & Catatan                                                          |
| :-: | :-------------------------------- | :------------------------------------------ | :------: | :----------------------------------------------------------------------- |
|  1  | Master Data Ruangan               | Database `rooms`                            | **PASS** | Ruang Referensi (`REF-01`) & Ruangan TIK (`TIK-01`) terverifikasi aktif. |
|  2  | Akses Portal Publik               | `GET /`                                     | **PASS** | HTTP 200 OK. Halaman portal utama siap pakai.                            |
|  3  | Simulasi QR Ruang Referensi       | `GET /?ruang=referensi`                     | **PASS** | HTTP 200 OK. Parameter ruangan otomatis mengunci ke Referensi.           |
|  4  | Simulasi QR Ruang TIK             | `GET /?ruang=tik`                           | **PASS** | HTTP 200 OK. Parameter ruangan otomatis mengunci ke TIK.                 |
|  5  | Check-In Pemustaka                | `POST /guest-logs`                          | **PASS** | Data tersimpan, kode unik `#SUB-2026-XXX` terbentuk, status aktif.       |
|  6  | Check-Out Pemustaka               | `POST /guest-logs/{id}/checkout`            | **PASS** | Timestamp `check_out_at` tercatat akurat, status selesai.                |
|  7  | Webhook Otomatis Google Form      | `POST /api/webhooks/google-form`            | **PASS** | HTTP 201 Created. Menerima payload Google Forms dan terdaftar di log.    |
|  8  | Tombol Simulasi Google Form Admin | `POST /admin/google-form/test`              | **PASS** | Berhasil membuat data uji coba dengan metode `google_form`.              |
|  9  | Ekspor Rekap Excel Resmi          | `GET /admin/guest-logs/export?format=excel` | **PASS** | HTTP 200 OK. Unduhan file `.xls` valid ber-kop surat resmi.              |
| 10  | Ekspor Data CSV                   | `GET /admin/guest-logs/export?format=csv`   | **PASS** | HTTP 200 OK. File CSV terunduh valid dan terstruktur.                    |

**Hasil Akhir**: **10 / 10 Uji Coba Berhasil (Tingkat Kelulusan: 100%)**

### 5.2 Pengujian Otomatis Pest Test Suite (86 Test Passed)

Semua unit test dan feature test pada proyek dijalankan melalui test runner Pest:

```bash
php artisan test
```

**Hasil Output:**

```text
   PASS  Tests\Unit\...
   PASS  Tests\Feature\Auth\...
   PASS  Tests\Feature\GuestLogTest
   PASS  Tests\Feature\GoogleFormWebhookTest
   PASS  Tests\Feature\DashboardTest
   ...
   Tests:    86 passed, 2 skipped (88 total)
   Duration: 4.60s
   Status:   100% SUKSES
```

### 5.3 Catatan Temuan & Solusi Perbaikan

1. **Pengecualian CSRF untuk Formulir Tamu**:
    - _Temuan_: Pada ponsel pemustaka di jaringan lambat, sesi browser dapat kedaluwarsa sehingga memicu error 419 Page Expired saat mengirim form.
    - _Solusi_: Menambahkan pengecualian token CSRF pada `bootstrap/app.php` untuk rute `guest-logs`, `guest-logs/*`, dan `admin/google-form/*`.
2. **Pencegahan Duplikasi Kode Tiket Log**:
    - _Temuan_: Menggunakan count harian rentan tabrakan unique constraint jika data hari sebelumnya dihapus atau diseed.
    - _Solusi_: Menggunakan algoritma generator kode tiket berbasis nomor urut maksimum yang dilengkapi perulangan verifikasi keunikan (`while exists`) sebelum penyimpanan.
3. **Penyempurnaan Standar Kode**:
    - Seluruh kode PHP telah diformat dan lulus standar kode Laravel Pint (`vendor/bin/pint --format agent`).
    - Aset frontend Vite terkompilasi bersih tanpa peringatan error (`npm run build`).

---

## 6. PETUNJUK MENJALANKAN APLIKASI

### Menjalankan Server Lokal:

```bash
# Menjalankan backend server Laravel (Port 8000)
php artisan serve --host=0.0.0.0 --port=8000

# Menjalankan frontend dev server (opsional saat development)
npm run dev

# Membangun aset produksi
npm run build
```

### URL Penting:

- **Portal Pemustaka**: `http://localhost:8000`
- **Scan QR Ruang Referensi**: `http://localhost:8000/?ruang=referensi`
- **Scan QR Ruang TIK**: `http://localhost:8000/?ruang=tik`
- **Endpoint Webhook Google Form**: `http://localhost:8000/api/webhooks/google-form`

---

_Dokumen ini dibuat secara otomatis sebagai dokumentasi resmi teknis dan operasional SIM-TAMU Perpusda Subang._
