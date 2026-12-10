<?php

require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

use App\Http\Controllers\GoogleFormWebhookController;
use Illuminate\Contracts\Console\Kernel;

$csvContent = '"Timestamp","Pilih Ruangan Tujuan *","Nama Lengkap Pengunjung *","Kategori *","Asal Sekolah / Kampus / Kecamatan *","Keperluan Kunjungan *"
"19/11/2026 9:30:17","Ruang Referensi","ridwan kurniawan","Mahasiswa","universitas subang","mengerjakan tugas "
"19/11/2026 9:30:21","Ruang Referensi","ALDI AJAH","ASN / Pegawai","","ingin tidur"
"19/11/2026 10:13:10","Ruang Referensi","panjul","Mahasiswa","UPI","membaca"
"21/11/2026 22:38:24","Ruang Referensi","koko ","Mahasiswa","jubed","kikuk"
"22/11/2026 0:25:16","Ruangan TIK","toni","Pelajar","smp 4 subang","belajar"';

$stream = fopen('php://memory', 'r+');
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

$header = array_shift($rows);
$headerMap = [];
foreach ($header as $idx => $colName) {
    $headerMap[$idx] = strtolower(trim((string) $colName));
}

$controller = new GoogleFormWebhookController;
$refMethod = new ReflectionMethod($controller, 'extractAndNormalizePayload');
$refMethod->setAccessible(true);

foreach ($rows as $row) {
    $payload = [];
    foreach ($row as $idx => $val) {
        $key = $headerMap[$idx] ?? "col_{$idx}";
        $payload[$key] = trim($val);
    }
    $norm = $refMethod->invoke($controller, $payload);
    print_r($norm);
}
