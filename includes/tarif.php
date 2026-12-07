<?php
/**
 * Helper tarif utilitas (listrik per kWh & air per m³).
 * Dipakai oleh form Kirim Tagihan, tagihan_kirim.php, dan halaman Pengaturan.
 *
 * Rumus (harus sama dengan recalcGrandTotal() di pages/penyewa.php):
 *   biaya = pemakaian × tarif + beban   (beban hanya jika pemakaian > 0)
 *   dibulatkan ke rupiah terdekat; pemakaian 0/kosong → biaya 0.
 */

const TARIF_UTILITAS_KUNCI = ['tarif_listrik_kwh', 'tarif_air_m3', 'beban_listrik', 'beban_air'];

const TARIF_UTILITAS_DEFAULT = [
    'tarif_listrik_kwh' => ['1444', 'Tarif Listrik per kWh (Rp)'],
    'tarif_air_m3'      => ['7450', 'Tarif Air per m³ (Rp)'],
    'beban_listrik'     => ['0',    'Biaya Beban Listrik per Bulan (Rp)'],
    'beban_air'         => ['0',    'Biaya Beban Air per Bulan (Rp)'],
];

/** Baca 4 tarif dari tabel pengaturan sebagai integer (0 jika belum ada). */
function get_tarif_utilitas(PDO $pdo): array {
    $tarif = array_fill_keys(TARIF_UTILITAS_KUNCI, 0);
    $ph = implode(',', array_fill(0, count(TARIF_UTILITAS_KUNCI), '?'));
    $stmt = $pdo->prepare("SELECT kunci, nilai FROM pengaturan WHERE kunci IN ($ph)");
    $stmt->execute(TARIF_UTILITAS_KUNCI);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $tarif[$r['kunci']] = max(0, (int)$r['nilai']);
    }
    return $tarif;
}

/**
 * Ubah input pemakaian (string) menjadi seperseratus satuan (kWh×100 / m³×100).
 * Kosong → 0. Mengembalikan null jika tidak valid (negatif, huruf, >2 desimal, terlalu besar).
 */
function parse_pemakaian(?string $input): ?int {
    $v = trim((string)$input);
    if ($v === '') return 0;
    $v = str_replace(',', '.', $v);
    if (!preg_match('/^\d{1,8}(\.\d{1,2})?$/', $v)) return null; // muat di DECIMAL(10,2)
    [$bulat, $desimal] = array_pad(explode('.', $v, 2), 2, '');
    return (int)$bulat * 100 + (int)str_pad($desimal, 2, '0');
}

/** Biaya (Rp, bulat) dari pemakaian dalam seperseratus satuan. */
function hitung_biaya_utilitas(int $pemakaianSeratus, int $tarif, int $beban): int {
    if ($pemakaianSeratus <= 0) return 0;
    return (int)round($pemakaianSeratus * $tarif / 100) + $beban;
}

/** Format pemakaian untuk tampilan: 120 / 120,5 / 120,25 */
function format_pemakaian(int $pemakaianSeratus): string {
    $s = number_format($pemakaianSeratus / 100, 2, ',', '.');
    return rtrim(rtrim($s, '0'), ',');
}

/**
 * Pastikan kolom & data tarif ada (untuk server yang belum menjalankan
 * migration_v7_tarif_utilitas.sql, mis. InfinityFree). Aman dipanggil berulang;
 * hanya satu query cek bila semuanya sudah ada. Panggil di LUAR transaksi.
 */
function tarif_ensure_schema(PDO $pdo): void {
    $ada = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS
                             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tagihan'
                               AND COLUMN_NAME = 'beban_air'")->fetchColumn();
    if ($ada === 0) {
        $pdo->exec("ALTER TABLE `tagihan`
            ADD COLUMN IF NOT EXISTS `pemakaian_listrik_kwh` DECIMAL(10,2) NULL DEFAULT NULL AFTER `biaya_air`,
            ADD COLUMN IF NOT EXISTS `tarif_listrik_kwh`     INT UNSIGNED  NULL DEFAULT NULL AFTER `pemakaian_listrik_kwh`,
            ADD COLUMN IF NOT EXISTS `beban_listrik`         INT UNSIGNED  NULL DEFAULT NULL AFTER `tarif_listrik_kwh`,
            ADD COLUMN IF NOT EXISTS `pemakaian_air_m3`      DECIMAL(10,2) NULL DEFAULT NULL AFTER `beban_listrik`,
            ADD COLUMN IF NOT EXISTS `tarif_air_m3`          INT UNSIGNED  NULL DEFAULT NULL AFTER `pemakaian_air_m3`,
            ADD COLUMN IF NOT EXISTS `beban_air`             INT UNSIGNED  NULL DEFAULT NULL AFTER `tarif_air_m3`");
    }
    $ph = implode(',', array_fill(0, count(TARIF_UTILITAS_KUNCI), '?'));
    $cek = $pdo->prepare("SELECT COUNT(*) FROM pengaturan WHERE kunci IN ($ph)");
    $cek->execute(TARIF_UTILITAS_KUNCI);
    if ((int)$cek->fetchColumn() < count(TARIF_UTILITAS_KUNCI)) {
        $ins = $pdo->prepare("INSERT INTO pengaturan (kunci, nilai, label) VALUES (?, ?, ?)
                              ON DUPLICATE KEY UPDATE label = VALUES(label)");
        foreach (TARIF_UTILITAS_DEFAULT as $kunci => [$nilai, $label]) {
            $ins->execute([$kunci, $nilai, $label]);
        }
    }
}
