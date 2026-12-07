<?php
// Simpan angka meteran hasil scan. Respons JSON. Untuk superadmin/admin/staff.
if (session_status() === PHP_SESSION_NONE) session_start();
header('Content-Type: application/json; charset=utf-8');

function selesai(bool $ok, string $pesan, array $data = []): void {
    exit(json_encode(['ok' => $ok, 'pesan' => $pesan] + $data, JSON_UNESCAPED_UNICODE));
}

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    http_response_code(401);
    selesai(false, 'Sesi berakhir, silakan login ulang.');
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    selesai(false, 'Metode tidak diizinkan.');
}

require_once 'includes/db.php';
require_once 'includes/meter.php';

$kode   = (string)($_POST['kode'] ?? '');
$bulan  = (int)($_POST['periode_bulan'] ?? 0);
$tahun  = (int)($_POST['periode_tahun'] ?? 0);
$angka  = meter_parse_angka($_POST['angka'] ?? '');
$awalIn = trim((string)($_POST['angka_awal'] ?? ''));
$awal   = $awalIn === '' ? null : meter_parse_angka($awalIn);
$adminId = (int)($_SESSION['user_id'] ?? 0);

if ($bulan < 1 || $bulan > 12 || $tahun < 2000 || $tahun > 2100) selesai(false, 'Periode tidak valid.');
if ($angka === null) selesai(false, 'Angka meteran harus berupa angka 0 atau lebih (maksimal 2 angka desimal).');
if ($awalIn !== '' && $awal === null) selesai(false, 'Angka meteran bulan lalu harus berupa angka 0 atau lebih.');
if (!$pdo) selesai(false, 'Koneksi database gagal.');

try {
    meter_ensure_schema($pdo);
    $hasil = meter_cari($pdo, $kode);
    if (!$hasil) selesai(false, 'QR meteran tidak dikenali.');
    [$unit, $jenis] = $hasil;
    $unitId = (int)$unit['id'];
    $satuan = $jenis === 'listrik' ? 'kWh' : 'm³';

    $pdo->beginTransaction();

    $sebelum = meter_bacaan_sebelum($pdo, $unitId, $jenis, $bulan, $tahun);
    $pembanding = $sebelum ? (int)round($sebelum['angka'] * 100) : null;

    // Bacaan pertama: angka bulan lalu boleh diisi manual sebagai pembanding awal
    if ($pembanding === null && $awal !== null) {
        $prevBulan = $bulan === 1 ? 12 : $bulan - 1;
        $prevTahun = $bulan === 1 ? $tahun - 1 : $tahun;
        $pdo->prepare("INSERT INTO meter_bacaan (unit_id, jenis, periode_bulan, periode_tahun, angka, pemakaian, dicatat_oleh)
                       VALUES (?, ?, ?, ?, ?, NULL, ?)")
            ->execute([$unitId, $jenis, $prevBulan, $prevTahun, number_format($awal / 100, 2, '.', ''), $adminId]);
        $pembanding = $awal;
    }

    if ($pembanding !== null && $angka < $pembanding) {
        $pdo->rollBack();
        selesai(false, 'Angka meteran (' . meter_format($angka / 100) . ") lebih kecil dari bacaan sebelumnya ("
            . meter_format($pembanding / 100) . '). Periksa kembali angka yang tertera di meteran.');
    }

    $pemakaian = $pembanding === null ? null : number_format(($angka - $pembanding) / 100, 2, '.', '');

    // Satu bacaan per unit/jenis/periode — mencatat ulang akan memperbarui bacaan periode itu
    $pdo->prepare("INSERT INTO meter_bacaan (unit_id, jenis, periode_bulan, periode_tahun, angka, pemakaian, dicatat_oleh)
                   VALUES (?, ?, ?, ?, ?, ?, ?)
                   ON DUPLICATE KEY UPDATE angka = VALUES(angka), pemakaian = VALUES(pemakaian), dicatat_oleh = VALUES(dicatat_oleh)")
        ->execute([$unitId, $jenis, $bulan, $tahun, number_format($angka / 100, 2, '.', ''), $pemakaian, $adminId]);

    $pdo->prepare("INSERT INTO aktivitas_log (user_id, tipe, judul, keterangan, referensi) VALUES (?, 'lainnya', 'Meteran Dicatat', ?, ?)")
        ->execute([$adminId,
            "Unit {$unit['kode']} — " . ucfirst($jenis) . ': ' . meter_format($angka / 100) . " {$satuan}"
            . ($pemakaian !== null ? ' (pemakaian ' . meter_format((float)$pemakaian) . " {$satuan})" : ' (bacaan awal)'),
            $jenis === 'listrik' ? $unit['meter_listrik_id'] : $unit['meter_air_id']]);

    $pdo->commit();

    $periode = meter_bacaan_periode($pdo, $unitId, $bulan, $tahun);
    selesai(true,
        $pemakaian !== null
            ? 'Tersimpan. Pemakaian ' . $jenis . ' bulan ini: ' . meter_format((float)$pemakaian) . " {$satuan}."
            : 'Tersimpan sebagai bacaan awal. Pemakaian mulai dihitung pada pencatatan bulan berikutnya.',
        ['periode' => [
            'listrik' => $periode['listrik'] ? ['angka' => (float)$periode['listrik']['angka'], 'pemakaian' => $periode['listrik']['pemakaian'] !== null ? (float)$periode['listrik']['pemakaian'] : null] : null,
            'air'     => $periode['air'] ? ['angka' => (float)$periode['air']['angka'], 'pemakaian' => $periode['air']['pemakaian'] !== null ? (float)$periode['air']['pemakaian'] : null] : null,
        ]]);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[meter_catat] ' . $e->getMessage());
    selesai(false, 'Terjadi kesalahan sistem saat menyimpan angka meteran.');
}
