<?php
// Kirim (ulang) ID + QR meteran unit ke inbox penyewa. Untuk superadmin/admin/staff.
if (session_status() === PHP_SESSION_NONE) session_start();
require_once 'includes/flash.php';

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: index.php');
    exit;
}

$penyewaId = (int)($_POST['penyewa_id'] ?? 0);
$unitId    = (int)($_POST['unit_id'] ?? 0);
$redirectTo = $penyewaId > 0 ? 'penyewa_detail.php?id=' . $penyewaId : 'dashboard.php?page=penyewa';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $penyewaId <= 0 || $unitId <= 0) {
    flash_redirect($redirectTo, 'error', 'Permintaan tidak valid.');
}

require_once 'includes/db.php';
require_once 'includes/meter.php';

if (!$pdo) {
    flash_redirect($redirectTo, 'error', 'Koneksi database gagal.');
}

try {
    meter_ensure_schema($pdo);

    // Unit harus sedang disewa penyewa ini (kontrak aktif) dan penyewa harus punya akun portal
    $stmt = $pdo->prepare("SELECT p.tenant_account_id, u.kode
                           FROM kontrak k JOIN penyewa p ON p.id = k.penyewa_id JOIN units u ON u.id = k.unit_id
                           WHERE k.penyewa_id = ? AND k.unit_id = ? AND k.status = 'Aktif' LIMIT 1");
    $stmt->execute([$penyewaId, $unitId]);
    $row = $stmt->fetch();
    if (!$row) {
        flash_redirect($redirectTo, 'error', 'Unit ini tidak sedang disewa oleh penyewa tersebut.');
    }
    if (empty($row['tenant_account_id'])) {
        flash_redirect($redirectTo, 'error', 'Penyewa ini belum punya akun portal, jadi QR tidak bisa dikirim ke inbox.');
    }

    $pdo->beginTransaction();
    meter_kirim_ke_inbox($pdo, $unitId, (int)$row['tenant_account_id'], (int)$_SESSION['user_id']);
    $pdo->commit();

    flash_redirect($redirectTo, 'success', "QR meteran unit {$row['kode']} berhasil dikirim ke inbox penyewa.");
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[meter_kirim_qr] ' . $e->getMessage());
    flash_redirect($redirectTo, 'error', 'Terjadi kesalahan sistem saat mengirim QR meteran.');
}
