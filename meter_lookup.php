<?php
// Cari unit + penyewa dari hasil scan QR meteran. Respons JSON. Untuk superadmin/admin/staff.
if (session_status() === PHP_SESSION_NONE) session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    http_response_code(401);
    exit(json_encode(['ok' => false, 'pesan' => 'Sesi berakhir, silakan login ulang.']));
}

require_once 'includes/db.php';
require_once 'includes/meter.php';
require_once 'includes/tarif.php';

$kode  = (string)($_GET['kode'] ?? '');
$bulan = (int)($_GET['bulan'] ?? date('n'));
$tahun = (int)($_GET['tahun'] ?? date('Y'));
if ($bulan < 1 || $bulan > 12 || $tahun < 2000 || $tahun > 2100) { $bulan = (int)date('n'); $tahun = (int)date('Y'); }

if (!$pdo) exit(json_encode(['ok' => false, 'pesan' => 'Koneksi database gagal.']));

try {
    meter_ensure_schema($pdo);
    $hasil = meter_cari($pdo, $kode);
    if (!$hasil) {
        exit(json_encode(['ok' => false, 'pesan' => 'QR tidak dikenali. Pastikan yang dipindai adalah QR meteran Food Station.']));
    }
    [$unit, $jenis] = $hasil;
    $unitId = (int)$unit['id'];

    $sebelum = meter_bacaan_sebelum($pdo, $unitId, $jenis, $bulan, $tahun);
    $periode = meter_bacaan_periode($pdo, $unitId, $bulan, $tahun);
    $tarif   = get_tarif_utilitas($pdo);

    echo json_encode([
        'ok'      => true,
        'jenis'   => $jenis,
        'kode'    => $jenis === 'listrik' ? $unit['meter_listrik_id'] : $unit['meter_air_id'],
        'unit'    => ['id' => $unitId, 'kode' => $unit['kode'], 'nama' => $unit['nama'], 'kategori' => $unit['kategori']],
        'penyewa' => meter_penyewa_unit($pdo, $unitId),
        'bulan'   => $bulan,
        'tahun'   => $tahun,
        'sebelum' => $sebelum ? ['angka' => (float)$sebelum['angka'], 'bulan' => (int)$sebelum['periode_bulan'], 'tahun' => (int)$sebelum['periode_tahun'],
                                  'pemakaian' => $sebelum['pemakaian'] !== null ? (float)$sebelum['pemakaian'] : null] : null,
        'periode' => [
            'listrik' => $periode['listrik'] ? ['angka' => (float)$periode['listrik']['angka'], 'pemakaian' => $periode['listrik']['pemakaian'] !== null ? (float)$periode['listrik']['pemakaian'] : null] : null,
            'air'     => $periode['air'] ? ['angka' => (float)$periode['air']['angka'], 'pemakaian' => $periode['air']['pemakaian'] !== null ? (float)$periode['air']['pemakaian'] : null] : null,
        ],
        'tarif'   => $tarif,
    ], JSON_UNESCAPED_UNICODE);
} catch (PDOException $e) {
    error_log('[meter_lookup] ' . $e->getMessage());
    echo json_encode(['ok' => false, 'pesan' => 'Terjadi kesalahan sistem saat mencari meteran.']);
}
