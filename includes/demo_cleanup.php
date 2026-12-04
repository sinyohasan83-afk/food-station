<?php
/**
 * Hapus DATA CONTOH bawaan food_station.sql (penyewa fiktif + kontrak/tagihan/pembayaran/log-nya).
 *
 * Penyewa dianggap data contoh HANYA jika nama + email persis sama dengan data bawaan
 * dan tidak terhubung ke akun portal (tenant_account_id kosong). Data yang sudah diedit
 * atau berasal dari pengajuan penyewa asli tidak tersentuh.
 * Unit yang ditempati data contoh dikembalikan ke status Kosong (jika tidak ada kontrak aktif lain).
 *
 * Aman dipanggil berkali-kali; setelah bersih, fungsi hanya menjalankan satu query cek.
 */

const DEMO_PENYEWA = [
    ['Budi Santoso',      'budi@email.com'],
    ['Siti Aminah',       'siti@email.com'],
    ['Warung Berkah',     'berkah@email.com'],
    ['CV. Maju Bersama',  'maju@email.com'],
    ['PT. Logistik Jaya', 'logistik@email.com'],
    ['Toko Makmur',       'makmur@email.com'],
    ['UD. Sejahtera',     'sejahtera@email.com'],
    ['Kantin Pak Joko',   'joko@email.com'],
    ['Dapur Bu Dewi',     'dewi@email.com'],
    ['UD. Surya',         'surya@email.com'],
];

const DEMO_LOG_KETERANGAN = [
    'CV. Maju Bersama — Unit G-103 periode Juni 2026',
    'PT. Logistik Jaya — Gudang B2, masa sewa 1 tahun',
    'Siti Aminah — Toko A1 belum bayar Juni 2026',
    'Warung Berkah — Kantin G-01 diperpanjang 3 tahun',
    'Budi Santoso — Gudang A1 periode Juni 2026',
];

/** Kembalikan jumlah penyewa contoh yang dihapus (0 jika sudah bersih). */
function demo_cleanup(PDO $pdo): int {
    $kondisi = implode(' OR ', array_fill(0, count(DEMO_PENYEWA), '(nama = ? AND email = ?)'));
    $param = array_merge(...DEMO_PENYEWA);
    $s = $pdo->prepare("SELECT id FROM penyewa WHERE tenant_account_id IS NULL AND ($kondisi)");
    $s->execute($param);
    $penyewaIds = array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN));

    // Log aktivitas contoh tetap dibersihkan walau penyewanya sudah tidak ada
    $phLog = implode(',', array_fill(0, count(DEMO_LOG_KETERANGAN), '?'));
    $adaLog = $pdo->prepare("SELECT COUNT(*) FROM aktivitas_log WHERE keterangan IN ($phLog)");
    $adaLog->execute(DEMO_LOG_KETERANGAN);
    if (!$penyewaIds && (int)$adaLog->fetchColumn() === 0) return 0;

    $pdo->beginTransaction();
    try {
        if ($penyewaIds) {
            $inP = implode(',', $penyewaIds); // sudah di-cast ke int

            $kontrakIds = array_map('intval', $pdo->query("SELECT id FROM kontrak WHERE penyewa_id IN ($inP)")->fetchAll(PDO::FETCH_COLUMN));
            $unitIds    = array_map('intval', $pdo->query("SELECT DISTINCT unit_id FROM kontrak WHERE penyewa_id IN ($inP)")->fetchAll(PDO::FETCH_COLUMN));
            $inK = $kontrakIds ? implode(',', $kontrakIds) : '0';

            $tagihanIds = array_map('intval', $pdo->query("SELECT id FROM tagihan WHERE penyewa_id IN ($inP) OR kontrak_id IN ($inK)")->fetchAll(PDO::FETCH_COLUMN));
            if ($tagihanIds) {
                $inT = implode(',', $tagihanIds);
                $pdo->exec("DELETE FROM pembayaran WHERE tagihan_id IN ($inT)");
                $pdo->exec("DELETE FROM tagihan WHERE id IN ($inT)");
            }
            $pdo->exec("UPDATE booking_requests SET penyewa_id = NULL WHERE penyewa_id IN ($inP)");
            $pdo->exec("UPDATE booking_requests SET kontrak_id = NULL WHERE kontrak_id IN ($inK)");
            $pdo->exec("DELETE FROM kontrak WHERE id IN ($inK)");
            $pdo->exec("DELETE FROM penyewa WHERE id IN ($inP)");

            // Unit contoh yang di data bawaan diset "Terisi" tanpa kontrak sama sekali
            $unitIds = array_merge($unitIds, array_map('intval', $pdo->query(
                "SELECT id FROM units WHERE kode IN ('G-109','T-207','K-402','K-403')")->fetchAll(PDO::FETCH_COLUMN)));

            // Unit kembali Kosong bila tidak lagi punya kontrak aktif
            if ($unitIds) {
                $inU = implode(',', $unitIds);
                $pdo->exec("UPDATE units u SET u.status = 'Kosong'
                            WHERE u.id IN ($inU)
                              AND NOT EXISTS (SELECT 1 FROM kontrak k WHERE k.unit_id = u.id AND k.status = 'Aktif')");
            }
        }

        $delLog = $pdo->prepare("DELETE FROM aktivitas_log WHERE keterangan IN ($phLog)");
        $delLog->execute(DEMO_LOG_KETERANGAN);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    return count($penyewaIds);
}
