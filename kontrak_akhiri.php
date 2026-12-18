<?php
/**
 * Mengakhiri / membatalkan kontrak sewa (dipanggil dari halaman Detail Penyewa).
 * - Status kontrak: Aktif -> Berakhir (masa sewa selesai) atau Dibatalkan (kontrak salah/batal)
 * - Unit kembali "Kosong" jika tidak ada kontrak aktif lain di unit itu
 * - Tagihan TIDAK dihapus (tagihan yang belum lunas tetap tercatat di Penagihan)
 * - Dicatat di riwayat aktivitas + pesan pemberitahuan ke inbox penyewa
 */
if (session_status() === PHP_SESSION_NONE) session_start();
require_once 'includes/flash.php';

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: index.php');
    exit;
}

$penyewaId  = (int)($_POST['penyewa_id'] ?? 0);
$redirectTo = $penyewaId > 0 ? 'penyewa_detail.php?id=' . $penyewaId : 'dashboard.php?page=penyewa';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $redirectTo);
    exit;
}

// Token sekali pakai dari halaman detail (mencegah aksi dipicu dari situs lain)
$token = (string)($_POST['token'] ?? '');
if ($token === '' || empty($_SESSION['kontrak_token']) || !hash_equals($_SESSION['kontrak_token'], $token)) {
    flash_redirect($redirectTo, 'error', 'Sesi formulir sudah kedaluwarsa. Muat ulang halaman lalu coba lagi.');
}
unset($_SESSION['kontrak_token']);

require_once 'includes/db.php';
if (!$pdo) {
    flash_redirect($redirectTo, 'error', 'Koneksi database gagal.');
}

$kontrakId = (int)($_POST['kontrak_id'] ?? 0);
$statusBaru = (string)($_POST['status_baru'] ?? '');
$alasan    = trim((string)($_POST['alasan'] ?? ''));
$adminId   = (int)($_SESSION['user_id'] ?? 0);
$adminNama = (string)($_SESSION['username'] ?? 'Admin');

if ($kontrakId <= 0 || !in_array($statusBaru, ['Berakhir', 'Dibatalkan'], true)) {
    flash_redirect($redirectTo, 'error', 'Permintaan tidak valid.');
}
if (mb_strlen($alasan) > 500) {
    $alasan = mb_substr($alasan, 0, 500);
}

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        SELECT k.*, u.kode AS kode_unit, u.nama AS nama_unit, p.nama AS nama_penyewa, p.tenant_account_id
        FROM kontrak k
        JOIN units u   ON u.id = k.unit_id
        JOIN penyewa p ON p.id = k.penyewa_id
        WHERE k.id = ? FOR UPDATE
    ");
    $stmt->execute([$kontrakId]);
    $k = $stmt->fetch();

    if (!$k || ($penyewaId > 0 && (int)$k['penyewa_id'] !== $penyewaId)) {
        $pdo->rollBack();
        flash_redirect($redirectTo, 'error', 'Kontrak tidak ditemukan.');
    }
    if ($k['status'] !== 'Aktif') {
        $pdo->rollBack();
        flash_redirect($redirectTo, 'info', "Kontrak {$k['nomor']} sudah berstatus {$k['status']}.");
    }

    // 1) Ubah status kontrak + catat siapa, kapan, dan alasannya
    $catatanBaru = trim(($k['catatan'] ?? '') . "\n"
        . ($statusBaru === 'Berakhir' ? 'Diakhiri' : 'Dibatalkan') . ' pada ' . (new DateTime('now', new DateTimeZone('Asia/Jakarta')))->format('d/m/Y H:i') . ' WIB'
        . ' oleh ' . $adminNama
        . ($alasan !== '' ? '. Alasan: ' . $alasan : '.'));
    $pdo->prepare("UPDATE kontrak SET status = ?, catatan = ? WHERE id = ?")
        ->execute([$statusBaru, $catatanBaru, $kontrakId]);

    // 2) Unit kembali Kosong bila tidak ada kontrak aktif lain di unit ini
    $cekLain = $pdo->prepare("SELECT COUNT(*) FROM kontrak WHERE unit_id = ? AND status = 'Aktif' AND id <> ?");
    $cekLain->execute([$k['unit_id'], $kontrakId]);
    $unitKosong = (int)$cekLain->fetchColumn() === 0;
    if ($unitKosong) {
        $pdo->prepare("UPDATE units SET status = 'Kosong' WHERE id = ? AND status = 'Terisi'")
            ->execute([$k['unit_id']]);
    }

    // 3) Tagihan yang belum lunas (tidak dihapus, hanya diinformasikan)
    $cekTagihan = $pdo->prepare("SELECT COUNT(*) FROM tagihan WHERE kontrak_id = ? AND status <> 'Lunas'");
    $cekTagihan->execute([$kontrakId]);
    $belumLunas = (int)$cekTagihan->fetchColumn();

    // 4) Riwayat aktivitas
    $judul = $statusBaru === 'Berakhir' ? 'Kontrak Diakhiri' : 'Kontrak Dibatalkan';
    $pdo->prepare("INSERT INTO aktivitas_log (user_id, tipe, judul, keterangan, referensi) VALUES (?, 'lainnya', ?, ?, ?)")
        ->execute([
            $adminId ?: null,
            $judul,
            "{$k['nama_penyewa']} — unit {$k['kode_unit']} ({$k['nama_unit']})" . ($alasan !== '' ? ". Alasan: {$alasan}" : ''),
            $k['nomor'],
        ]);

    // 5) Pemberitahuan ke inbox penyewa (jika punya akun portal)
    if (!empty($k['tenant_account_id'])) {
        $isiPesan = ($statusBaru === 'Berakhir'
                ? "Kontrak sewa {$k['nomor']} untuk unit {$k['kode_unit']} – {$k['nama_unit']} telah diakhiri."
                : "Kontrak sewa {$k['nomor']} untuk unit {$k['kode_unit']} – {$k['nama_unit']} telah dibatalkan.")
            . ($alasan !== '' ? "\n\nKeterangan: {$alasan}" : '')
            . ($belumLunas > 0 ? "\n\nMasih ada {$belumLunas} tagihan yang belum lunas untuk kontrak ini. Mohon segera diselesaikan." : '')
            . "\n\nTerima kasih telah menyewa di PT. Food Station.";
        $pdo->prepare("INSERT INTO pesan (tenant_account_id, pengirim, admin_user_id, isi) VALUES (?, 'admin', ?, ?)")
            ->execute([$k['tenant_account_id'], $adminId ?: null, $isiPesan]);
    }

    $pdo->commit();

    $pesan = "Kontrak {$k['nomor']} (unit {$k['kode_unit']}) " . ($statusBaru === 'Berakhir' ? 'diakhiri' : 'dibatalkan') . '.'
        . ($unitKosong ? " Unit {$k['kode_unit']} kembali berstatus Kosong." : '')
        . ($belumLunas > 0 ? " Catatan: masih ada {$belumLunas} tagihan belum lunas — tetap tercatat di Penagihan." : '');
    flash_redirect($redirectTo, 'success', $pesan);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[kontrak_akhiri] ' . $e->getMessage());
    flash_redirect($redirectTo, 'error', 'Terjadi kesalahan sistem saat mengakhiri kontrak. Coba lagi.');
}
