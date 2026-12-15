<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once 'includes/flash.php';

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: index.php');
    exit;
}

$redirectTo = 'dashboard.php?page=pengajuan';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $redirectTo);
    exit;
}

require_once 'includes/db.php';

$bookingId = (int)($_POST['booking_id'] ?? 0);
$adminId   = (int)$_SESSION['user_id'];

// --- Data kontrak (admin yang menentukan syarat sewa) ---
$tanggalMulai   = trim($_POST['tanggal_mulai'] ?? '');
$tanggalSelesai = trim($_POST['tanggal_selesai'] ?? '');
$hargaSewa      = (int)preg_replace('/\D/', '', $_POST['harga_sewa'] ?? '0');
$deposit        = (int)preg_replace('/\D/', '', $_POST['deposit'] ?? '0');
$catatan        = trim($_POST['catatan'] ?? '');

if ($bookingId <= 0 || $tanggalMulai === '' || $tanggalSelesai === '' || $hargaSewa <= 0) {
    flash_redirect($redirectTo, 'error', 'Harap lengkapi tanggal sewa dan harga sewa.');
}
if ($tanggalSelesai <= $tanggalMulai) {
    flash_redirect($redirectTo, 'error', 'Tanggal selesai kontrak harus setelah tanggal mulai.');
}
if (!$pdo) {
    flash_redirect($redirectTo, 'error', 'Koneksi database gagal.');
}

// Pastikan semua kolom id punya AUTO_INCREMENT sebelum menyimpan data baru.
// Harus di luar transaksi karena ALTER TABLE memicu implicit commit.
require_once 'includes/db_repair.php';
try {
    if (db_repair_needed($pdo)) {
        db_repair_auto_increment($pdo, true);
    }
} catch (PDOException $e) {
    error_log('[booking_approve] perbaikan AUTO_INCREMENT gagal: ' . $e->getMessage());
}

// Struktur meteran (ID per unit + tabel bacaan) — juga di luar transaksi
require_once 'includes/meter.php';
$meterSiap = true;
try {
    meter_ensure_schema($pdo);
} catch (PDOException $e) {
    $meterSiap = false;
    error_log('[booking_approve] skema meteran: ' . $e->getMessage());
}

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("SELECT br.*, u.status AS unit_status FROM booking_requests br JOIN units u ON u.id = br.unit_id WHERE br.id = ? FOR UPDATE");
    $stmt->execute([$bookingId]);
    $booking = $stmt->fetch();

    if (!$booking) {
        $pdo->rollBack();
        flash_redirect($redirectTo, 'error', 'Pengajuan booking tidak ditemukan.');
    }
    if ($booking['status'] !== 'Menunggu') {
        $pdo->rollBack();
        flash_redirect($redirectTo, 'error', 'Pengajuan ini sudah diproses sebelumnya.');
    }
    if ($booking['unit_status'] !== 'Kosong') {
        $pdo->rollBack();
        flash_redirect($redirectTo, 'error', 'Unit ini sudah tidak tersedia.');
    }

    // 1) Masukkan ke Data Penyewa. Jika akun ini sudah pernah jadi penyewa (sewa unit kedua dst.),
    //    pakai data penyewa yang sudah ada agar tidak muncul nama ganda di daftar penyewa.
    $cekPenyewa = $pdo->prepare("SELECT id FROM penyewa WHERE tenant_account_id = ? ORDER BY id ASC LIMIT 1");
    $cekPenyewa->execute([$booking['tenant_account_id']]);
    $penyewaId = (int)($cekPenyewa->fetchColumn() ?: 0);

    if ($penyewaId === 0) {
        // Data minimal — detail lengkap (NIK/NPWP/alamat/dll) diisi sendiri oleh penyewa nanti
        $insPenyewa = $pdo->prepare("INSERT INTO penyewa (tenant_account_id, nama, telepon) VALUES (?,?,?)");
        $insPenyewa->execute([$booking['tenant_account_id'], $booking['nama_pemohon'], $booking['telepon']]);
        $penyewaId = (int)$pdo->lastInsertId();
        if ($penyewaId <= 0) {
            throw new RuntimeException('Tabel penyewa belum memiliki AUTO_INCREMENT. Buka halaman perbaiki_database.php (login superadmin) lalu klik Jalankan Perbaikan.');
        }
    }
    $kodePenyewa = 'PYW-' . str_pad($penyewaId, 4, '0', STR_PAD_LEFT);

    // 2) Buat kontrak (nomor sementara, diupdate setelah dapat id)
    $insKontrak = $pdo->prepare("INSERT INTO kontrak
        (nomor, penyewa_id, unit_id, tanggal_mulai, tanggal_selesai, harga_sewa, deposit, status, catatan, dibuat_oleh)
        VALUES (?,?,?,?,?,?,?, 'Aktif', ?, ?)");
    // Nomor sementara harus unik (kolom nomor UNIQUE) supaya tidak bentrok dengan sisa baris 'TMP'
    $insKontrak->execute(['TMP-' . bin2hex(random_bytes(6)), $penyewaId, $booking['unit_id'], $tanggalMulai, $tanggalSelesai, $hargaSewa, $deposit, $catatan ?: null, $adminId]);
    $kontrakId = (int)$pdo->lastInsertId();
    if ($kontrakId <= 0) {
        throw new RuntimeException('Tabel kontrak belum memiliki AUTO_INCREMENT. Buka halaman perbaiki_database.php (login superadmin) lalu klik Jalankan Perbaikan.');
    }

    // Nomor final; jika sudah dipakai (mis. setelah reset AUTO_INCREMENT), tambahkan akhiran -2, -3, dst.
    $baseNomor = sprintf('KTR/%s/%03d', date('Y'), $kontrakId);
    $nomorKontrak = $baseNomor;
    $cekNomor = $pdo->prepare("SELECT COUNT(*) FROM kontrak WHERE nomor = ? AND id <> ?");
    for ($i = 2; ; $i++) {
        $cekNomor->execute([$nomorKontrak, $kontrakId]);
        if ((int)$cekNomor->fetchColumn() === 0) break;
        $nomorKontrak = $baseNomor . '-' . $i;
    }
    $pdo->prepare("UPDATE kontrak SET nomor = ? WHERE id = ?")->execute([$nomorKontrak, $kontrakId]);

    // 3) Unit jadi Terisi
    $pdo->prepare("UPDATE units SET status = 'Terisi' WHERE id = ?")->execute([$booking['unit_id']]);

    // 4) Tandai booking request disetujui
    $pdo->prepare("UPDATE booking_requests SET status='Disetujui', penyewa_id=?, kontrak_id=?, processed_by=?, processed_at=NOW() WHERE id=?")
        ->execute([$penyewaId, $kontrakId, $adminId, $bookingId]);

    // 4b) Tolak otomatis pengajuan lain yang masih "Menunggu" untuk unit yang sama,
    //     karena unitnya sudah terisi. Tiap pemohon diberi tahu lewat pesan.
    $unitInfo = $pdo->prepare("SELECT kode, nama FROM units WHERE id = ?");
    $unitInfo->execute([$booking['unit_id']]);
    $unit = $unitInfo->fetch() ?: ['kode' => '-', 'nama' => '-'];
    $labelUnit = trim($unit['kode'] . ' (' . $unit['nama'] . ')');

    $lainStmt = $pdo->prepare("SELECT id, tenant_account_id FROM booking_requests
                               WHERE unit_id = ? AND status = 'Menunggu' AND id <> ? FOR UPDATE");
    $lainStmt->execute([$booking['unit_id'], $bookingId]);
    $pengajuanLain = $lainStmt->fetchAll();

    $alasanOtomatis = "Unit {$labelUnit} sudah disewakan kepada pemohon lain.";
    $tolakStmt = $pdo->prepare("UPDATE booking_requests SET status='Ditolak', alasan_tolak=?, processed_by=?, processed_at=NOW() WHERE id=?");
    $pesanTolak = $pdo->prepare("INSERT INTO pesan (tenant_account_id, pengirim, admin_user_id, isi) VALUES (?, 'admin', ?, ?)");
    foreach ($pengajuanLain as $lain) {
        $tolakStmt->execute([$alasanOtomatis, $adminId, $lain['id']]);
        $pesanTolak->execute([
            $lain['tenant_account_id'], $adminId,
            "Mohon maaf, pengajuan sewa Anda untuk unit {$labelUnit} belum dapat kami setujui karena unit tersebut sudah disewakan kepada pemohon lain. "
            . "Silakan ajukan unit lain yang masih tersedia di katalog, atau hubungi kami jika ada pertanyaan."
        ]);
    }
    $jumlahDitolak = count($pengajuanLain);

    // 5) Ambil rekening perusahaan aktif untuk dicantumkan di pesan
    $rekStmt = $pdo->query("SELECT nama_bank, nomor_rekening, atas_nama FROM rekening_perusahaan WHERE is_active = 1 ORDER BY urutan ASC");
    $rekening = $rekStmt->fetchAll();
    $rekeningText = '';
    foreach ($rekening as $r) {
        $rekeningText .= "\n- {$r['nama_bank']}: {$r['nomor_rekening']} a.n. {$r['atas_nama']}";
    }

    // 6) Kirim pesan notifikasi lengkap ke penyewa
    $pesanIsi = "Selamat! Pengajuan sewa Anda telah DISETUJUI.\n\n"
        . "ID Penyewa Anda: {$kodePenyewa}\n"
        . "Nomor Kontrak: {$nomorKontrak}\n\n"
        . "Langkah selanjutnya: silakan lengkapi data penyewa Anda (NIK/NIB, NPWP, alamat, dll) di menu \"Lengkapi Data Penyewa\" pada portal ini.\n\n"
        . "Lembar Kontrak Kerjasama bisa dilihat/dicetak di: kontrak_cetak.php?id={$kontrakId}\n\n"
        . "Rekening pembayaran sewa PT. Food Station:" . $rekeningText;

    $pdo->prepare("INSERT INTO pesan (tenant_account_id, pengirim, admin_user_id, isi) VALUES (?, 'admin', ?, ?)")
        ->execute([$booking['tenant_account_id'], $adminId, $pesanIsi]);

    // 6b) Kirim ID + QR meteran listrik & air unit ini ke inbox penyewa
    if ($meterSiap) {
        meter_kirim_ke_inbox($pdo, (int)$booking['unit_id'], (int)$booking['tenant_account_id'], $adminId);
    }

    // 7) Log aktivitas
    $pdo->prepare("INSERT INTO aktivitas_log (user_id, tipe, judul, keterangan, referensi) VALUES (?, 'kontrak_baru', 'Kontrak Sewa Baru', ?, ?)")
        ->execute([$adminId, "{$booking['nama_pemohon']} — kontrak baru dari persetujuan pengajuan sewa", $nomorKontrak]);

    $pdo->commit();
    $infoTolak = $jumlahDitolak > 0
        ? " {$jumlahDitolak} pengajuan lain untuk unit ini otomatis ditolak dan pemohonnya sudah diberi tahu."
        : '';
    flash_redirect($redirectTo, 'success', "Pengajuan disetujui. Kontrak {$nomorKontrak} dibuat, penyewa masuk ke Data Penyewa dan unit kini berstatus Terisi." . $infoTolak);
} catch (PDOException | RuntimeException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[booking_approve] booking #' . $bookingId . ': ' . $e->getMessage());
    // Detail teknis cukup di log server; pesan RuntimeException memang ditulis untuk admin
    $pesan = $e instanceof RuntimeException
        ? $e->getMessage()
        : 'Terjadi kesalahan sistem saat memproses persetujuan. Coba lagi, atau jalankan perbaiki_database.php (Superadmin) bila terus berulang.';
    flash_redirect($redirectTo, 'error', $pesan);
}
