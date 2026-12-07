<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once 'includes/flash.php';

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: index.php');
    exit;
}
if (($_SESSION['user_role'] ?? '') !== 'superadmin') {
    flash_redirect('dashboard.php?page=home', 'error', 'Akses ditolak. Menu Pengaturan hanya untuk Superadmin.');
}

$redirectTo = 'dashboard.php?page=pengaturan';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $redirectTo);
    exit;
}

require_once 'includes/db.php';
require_once 'includes/tarif.php';

$labelTampil = [
    'tarif_listrik_kwh' => 'Tarif listrik/kWh',
    'beban_listrik'     => 'Beban listrik',
    'tarif_air_m3'      => 'Tarif air/m³',
    'beban_air'         => 'Beban air',
];

// Validasi: angka bulat >= 0
$baru = [];
foreach (TARIF_UTILITAS_KUNCI as $kunci) {
    $v = trim((string)($_POST[$kunci] ?? ''));
    if ($v === '' || !ctype_digit($v) || strlen($v) > 9) {
        flash_redirect($redirectTo, 'error', "{$labelTampil[$kunci]} harus berupa angka bulat 0 atau lebih.");
    }
    $baru[$kunci] = (int)$v;
}

if (!$pdo) {
    flash_redirect($redirectTo, 'error', 'Koneksi database gagal.');
}

try {
    tarif_ensure_schema($pdo);
    $lama = get_tarif_utilitas($pdo);

    $pdo->beginTransaction();
    $simpan = $pdo->prepare("INSERT INTO pengaturan (kunci, nilai, label) VALUES (?, ?, ?)
                             ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)");
    foreach ($baru as $kunci => $nilai) {
        $simpan->execute([$kunci, (string)$nilai, TARIF_UTILITAS_DEFAULT[$kunci][1]]);
    }

    $fmt = fn($n) => 'Rp ' . number_format($n, 0, ',', '.');
    $perubahan = [];
    foreach ($baru as $kunci => $nilai) {
        if ($lama[$kunci] !== $nilai) {
            $perubahan[] = "{$labelTampil[$kunci]}: {$fmt($lama[$kunci])} → {$fmt($nilai)}";
        }
    }
    if ($perubahan) {
        $pdo->prepare("INSERT INTO aktivitas_log (user_id, tipe, judul, keterangan) VALUES (?, 'lainnya', 'Tarif Utilitas Diubah', ?)")
            ->execute([(int)$_SESSION['user_id'], implode('; ', $perubahan)]);
    }
    $pdo->commit();

    flash_redirect($redirectTo, 'success', $perubahan ? 'Tarif utilitas berhasil disimpan.' : 'Tidak ada perubahan tarif.');
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[pengaturan_tarif_save] ' . $e->getMessage());
    flash_redirect($redirectTo, 'error', 'Terjadi kesalahan sistem saat menyimpan tarif.');
}
