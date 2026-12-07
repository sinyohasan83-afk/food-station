<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once 'includes/flash.php';

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: index.php');
    exit;
}

$redirectTo = 'dashboard.php?page=penyewa';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $redirectTo);
    exit;
}

require_once 'includes/db.php';
require_once 'includes/tarif.php';

$kontrakId    = (int)($_POST['kontrak_id'] ?? 0);
$periodeBulan = (int)($_POST['periode_bulan'] ?? 0);
$periodeTahun = (int)($_POST['periode_tahun'] ?? 0);
$biayaSewa    = (int)preg_replace('/\D/', '', $_POST['biaya_sewa'] ?? '0');
$jatuhTempo   = trim($_POST['tanggal_jatuh_tempo'] ?? '');
$catatan      = trim($_POST['catatan'] ?? '');
$adminId      = (int)$_SESSION['user_id'];

// Pemakaian dalam seperseratus satuan (kWh×100 / m³×100); null = input tidak valid
$pakaiListrik = parse_pemakaian($_POST['pemakaian_listrik_kwh'] ?? '');
$pakaiAir     = parse_pemakaian($_POST['pemakaian_air_m3'] ?? '');

if ($kontrakId <= 0 || $periodeBulan < 1 || $periodeBulan > 12 || $periodeTahun < 2000 || $jatuhTempo === '') {
    flash_redirect($redirectTo, 'error', 'Data tagihan tidak lengkap atau tidak valid.');
}
if ($pakaiListrik === null) {
    flash_redirect($redirectTo, 'error', 'Pemakaian listrik harus berupa angka 0 atau lebih (maksimal 2 angka desimal).');
}
if ($pakaiAir === null) {
    flash_redirect($redirectTo, 'error', 'Pemakaian air harus berupa angka 0 atau lebih (maksimal 2 angka desimal).');
}
if (!$pdo) {
    flash_redirect($redirectTo, 'error', 'Koneksi database gagal.');
}

// Biaya utilitas dihitung ulang di server — angka biaya dari browser tidak dipakai.
try {
    tarif_ensure_schema($pdo); // di luar transaksi (ALTER TABLE memicu implicit commit)
    $tarif = get_tarif_utilitas($pdo);
} catch (PDOException $e) {
    error_log('[tagihan_kirim] tarif: ' . $e->getMessage());
    flash_redirect($redirectTo, 'error', 'Gagal membaca tarif utilitas.');
}
if ($pakaiListrik > 0 && $tarif['tarif_listrik_kwh'] <= 0) {
    flash_redirect($redirectTo, 'error', 'Tarif listrik belum diatur oleh Superadmin.');
}
if ($pakaiAir > 0 && $tarif['tarif_air_m3'] <= 0) {
    flash_redirect($redirectTo, 'error', 'Tarif air belum diatur oleh Superadmin.');
}
$biayaListrik = hitung_biaya_utilitas($pakaiListrik, $tarif['tarif_listrik_kwh'], $tarif['beban_listrik']);
$biayaAir     = hitung_biaya_utilitas($pakaiAir, $tarif['tarif_air_m3'], $tarif['beban_air']);

$nominal = $biayaSewa + $biayaListrik + $biayaAir;
if ($nominal <= 0) {
    flash_redirect($redirectTo, 'error', 'Total tagihan harus lebih dari nol.');
}

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        SELECT k.*, p.nama AS penyewa_nama, p.tenant_account_id, u.kode AS kode_unit, u.nama AS nama_unit, ku.nama AS kategori
        FROM kontrak k
        JOIN penyewa p ON p.id = k.penyewa_id
        JOIN units u ON u.id = k.unit_id
        JOIN kategori_unit ku ON ku.id = u.kategori_id
        WHERE k.id = ? FOR UPDATE
    ");
    $stmt->execute([$kontrakId]);
    $kontrak = $stmt->fetch();

    if (!$kontrak) {
        $pdo->rollBack();
        flash_redirect($redirectTo, 'error', 'Kontrak tidak ditemukan.');
    }
    if ($kontrak['status'] !== 'Aktif') {
        $pdo->rollBack();
        flash_redirect($redirectTo, 'error', 'Kontrak ini sudah tidak aktif.');
    }

    $dup = $pdo->prepare("SELECT id FROM tagihan WHERE kontrak_id = ? AND periode_bulan = ? AND periode_tahun = ?");
    $dup->execute([$kontrakId, $periodeBulan, $periodeTahun]);
    if ($dup->fetch()) {
        $pdo->rollBack();
        flash_redirect($redirectTo, 'error', 'Tagihan untuk periode ini sudah pernah dikirim ke penyewa tersebut.');
    }

    // Tarif & beban yang berlaku saat ini ikut disimpan, supaya tagihan lama tidak berubah saat tarif dinaikkan
    $ins = $pdo->prepare("INSERT INTO tagihan
        (nomor, kontrak_id, penyewa_id, unit_id, periode_bulan, periode_tahun, nominal, biaya_sewa, biaya_listrik, biaya_air,
         pemakaian_listrik_kwh, tarif_listrik_kwh, beban_listrik, pemakaian_air_m3, tarif_air_m3, beban_air,
         tanggal_jatuh_tempo, status, catatan, dikirim_oleh)
        VALUES ('TMP-" . bin2hex(random_bytes(6)) . "',?,?,?,?,?,?,?,?,?, ?,?,?,?,?,?, ?, 'Menunggu', ?, ?)");
    $ins->execute([
        $kontrakId, $kontrak['penyewa_id'], $kontrak['unit_id'], $periodeBulan, $periodeTahun,
        $nominal, $biayaSewa, $biayaListrik, $biayaAir,
        number_format($pakaiListrik / 100, 2, '.', ''), $tarif['tarif_listrik_kwh'], $tarif['beban_listrik'],
        number_format($pakaiAir / 100, 2, '.', ''), $tarif['tarif_air_m3'], $tarif['beban_air'],
        $jatuhTempo, $catatan ?: null, $adminId,
    ]);
    $tagihanId = (int)$pdo->lastInsertId();

    $nomorInvoice = sprintf('INV/%d/%02d/%03d', $periodeTahun, $periodeBulan, $tagihanId);
    $pdo->prepare("UPDATE tagihan SET nomor = ? WHERE id = ?")->execute([$nomorInvoice, $tagihanId]);

    $namaBulan = [1=>'Januari',2=>'Februari',3=>'Maret',4=>'April',5=>'Mei',6=>'Juni',7=>'Juli',8=>'Agustus',9=>'September',10=>'Oktober',11=>'November',12=>'Desember'][$periodeBulan];
    $fmt = fn($n) => 'Rp ' . number_format($n, 0, ',', '.');

    // Baris rincian utilitas: "120 kWh × Rp 1.444 = Rp 173.280" (+ beban jika ada); pemakaian 0 → "Rp 0"
    $rincian = function (int $pakai, string $satuan, int $tarifSatuan, int $beban, int $biaya) use ($fmt): string {
        if ($pakai <= 0) return $fmt(0);
        $teks = format_pemakaian($pakai) . " {$satuan} × {$fmt($tarifSatuan)}";
        if ($beban > 0) $teks .= " + beban {$fmt($beban)}";
        return $teks . " = {$fmt($biaya)}";
    };

    if (!empty($kontrak['tenant_account_id'])) {
        $pesanIsi = "TAGIHAN SEWA — {$nomorInvoice}\n"
            . "Periode: {$namaBulan} {$periodeTahun}\n"
            . "Unit: {$kontrak['kode_unit']} – {$kontrak['nama_unit']} ({$kontrak['kategori']})\n\n"
            . "Rincian:\n"
            . "- Sewa Properti: {$fmt($biayaSewa)}\n"
            . "- Listrik: " . $rincian($pakaiListrik, 'kWh', $tarif['tarif_listrik_kwh'], $tarif['beban_listrik'], $biayaListrik) . "\n"
            . "- Air: " . $rincian($pakaiAir, 'm³', $tarif['tarif_air_m3'], $tarif['beban_air'], $biayaAir) . "\n"
            . "GRAND TOTAL: {$fmt($nominal)}\n\n"
            . "Jatuh tempo: {$jatuhTempo}\n"
            . ($catatan !== '' ? "Catatan: {$catatan}\n\n" : "\n")
            . "Mohon segera lakukan pembayaran sebelum jatuh tempo. Keterlambatan pembayaran dapat mengakibatkan penangguhan fasilitas sewa Anda.";

        $pdo->prepare("INSERT INTO pesan (tenant_account_id, pengirim, admin_user_id, isi) VALUES (?, 'admin', ?, ?)")
            ->execute([$kontrak['tenant_account_id'], $adminId, $pesanIsi]);
    }

    $pdo->prepare("INSERT INTO aktivitas_log (user_id, tipe, judul, keterangan, referensi) VALUES (?, 'lainnya', 'Tagihan Dikirim', ?, ?)")
        ->execute([$adminId, "{$kontrak['penyewa_nama']} — {$kontrak['kode_unit']} periode {$namaBulan} {$periodeTahun}", $nomorInvoice]);

    $pdo->commit();

    if (empty($kontrak['tenant_account_id'])) {
        flash_redirect($redirectTo, 'info', "Tagihan {$nomorInvoice} dibuat, namun penyewa ini belum punya akun portal sehingga notifikasi tidak terkirim ke inbox.");
    }
    flash_redirect($redirectTo, 'success', "Tagihan {$nomorInvoice} berhasil dikirim ke inbox penyewa.");
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[tagihan_kirim] ' . $e->getMessage());
    flash_redirect($redirectTo, 'error', 'Terjadi kesalahan sistem saat mengirim tagihan.');
}
