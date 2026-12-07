<?php
/**
 * Helper meteran listrik & air per UNIT (ID + QR code + pencatatan angka meteran).
 *
 * - Setiap unit punya 2 ID meteran otomatis: FS-LST-<kode>-XXXX (listrik) dan FS-AIR-<kode>-XXXX (air).
 *   ID menempel ke unit (meteran fisik), jadi tetap sama walau penyewanya berganti.
 * - Isi QR code = ID tersebut. Halaman Scan Meteran membaca QR lalu staff mencatat angka meteran.
 * - Pemakaian bulan ini = angka bulan ini − angka bacaan terakhir sebelum bulan ini.
 */

const METER_JENIS = ['listrik' => 'LST', 'air' => 'AIR'];

/**
 * Pastikan kolom ID meteran di `units` dan tabel `meter_bacaan` ada (untuk server yang belum
 * menjalankan migration_v8_meter_qr.sql). Aman dipanggil berulang; panggil di LUAR transaksi.
 */
function meter_ensure_schema(PDO $pdo): void {
    $ada = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS
                             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'units'
                               AND COLUMN_NAME = 'meter_air_id'")->fetchColumn();
    if ($ada === 0) {
        $pdo->exec("ALTER TABLE `units`
            ADD COLUMN IF NOT EXISTS `meter_listrik_id` VARCHAR(40) NULL DEFAULT NULL,
            ADD COLUMN IF NOT EXISTS `meter_air_id`     VARCHAR(40) NULL DEFAULT NULL");
        $pdo->exec("ALTER TABLE `units`
            ADD UNIQUE KEY IF NOT EXISTS `uq_meter_listrik` (`meter_listrik_id`),
            ADD UNIQUE KEY IF NOT EXISTS `uq_meter_air` (`meter_air_id`)");
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS `meter_bacaan` (
        `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `unit_id`       INT UNSIGNED NOT NULL,
        `jenis`         ENUM('listrik','air') NOT NULL,
        `periode_bulan` TINYINT NOT NULL,
        `periode_tahun` SMALLINT NOT NULL,
        `angka`         DECIMAL(12,2) NOT NULL COMMENT 'Angka yang tertera di meteran',
        `pemakaian`     DECIMAL(10,2) NULL DEFAULT NULL COMMENT 'NULL = bacaan awal (belum ada pembanding)',
        `dicatat_oleh`  INT UNSIGNED NULL DEFAULT NULL,
        `created_at`    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at`    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_bacaan_periode` (`unit_id`, `jenis`, `periode_tahun`, `periode_bulan`),
        CONSTRAINT `fk_bacaan_unit` FOREIGN KEY (`unit_id`) REFERENCES `units`(`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

/** Buat ID meteran acak untuk satu unit, misal FS-LST-G101-7K3Q. */
function meter_buat_id(string $jenis, string $kodeUnit): string {
    $kode = preg_replace('/[^A-Z0-9]/', '', strtoupper($kodeUnit)) ?: 'UNIT';
    $huruf = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ'; // tanpa 0/O/1/I agar tidak tertukar saat dibaca
    $acak = '';
    for ($i = 0; $i < 4; $i++) $acak .= $huruf[random_int(0, strlen($huruf) - 1)];
    return 'FS-' . METER_JENIS[$jenis] . '-' . $kode . '-' . $acak;
}

/** Isi ID meteran untuk unit yang belum punya. $unitId null = semua unit. */
function meter_pastikan_id(PDO $pdo, ?int $unitId = null): void {
    $sql = "SELECT id, kode, meter_listrik_id, meter_air_id FROM units
            WHERE (meter_listrik_id IS NULL OR meter_air_id IS NULL)" . ($unitId ? " AND id = ?" : "");
    $stmt = $pdo->prepare($sql);
    $stmt->execute($unitId ? [$unitId] : []);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $u) {
        foreach (['listrik' => 'meter_listrik_id', 'air' => 'meter_air_id'] as $jenis => $kolom) {
            if (!empty($u[$kolom])) continue;
            for ($coba = 0; $coba < 5; $coba++) {
                try {
                    $pdo->prepare("UPDATE units SET `$kolom` = ? WHERE id = ? AND `$kolom` IS NULL")
                        ->execute([meter_buat_id($jenis, $u['kode']), $u['id']]);
                    break;
                } catch (PDOException $e) {
                    if ($e->getCode() !== '23000' || $coba === 4) throw $e; // 23000 = ID kembar, coba lagi
                }
            }
        }
    }
}

/** Cari unit dari isi QR / ID meteran. Mengembalikan [unit, jenis] atau null. */
function meter_cari(PDO $pdo, string $kodeMeter): ?array {
    $kodeMeter = strtoupper(trim($kodeMeter));
    if (!preg_match('/^FS-(LST|AIR)-[A-Z0-9]+-[A-Z0-9]{4}$/', $kodeMeter, $m)) return null;
    $jenis = $m[1] === 'LST' ? 'listrik' : 'air';
    $kolom = $jenis === 'listrik' ? 'meter_listrik_id' : 'meter_air_id';
    $stmt = $pdo->prepare("SELECT u.*, ku.nama AS kategori FROM units u
                           JOIN kategori_unit ku ON ku.id = u.kategori_id WHERE u.`$kolom` = ?");
    $stmt->execute([$kodeMeter]);
    $unit = $stmt->fetch(PDO::FETCH_ASSOC);
    return $unit ? [$unit, $jenis] : null;
}

/** Kontrak aktif + penyewa yang sedang menempati unit (null jika unit kosong). */
function meter_penyewa_unit(PDO $pdo, int $unitId): ?array {
    $stmt = $pdo->prepare("SELECT k.id AS kontrak_id, k.nomor AS kontrak_nomor, k.harga_sewa,
                                  p.id AS penyewa_id, p.nama AS penyewa_nama, p.tenant_account_id
                           FROM kontrak k JOIN penyewa p ON p.id = k.penyewa_id
                           WHERE k.unit_id = ? AND k.status = 'Aktif' ORDER BY k.id DESC LIMIT 1");
    $stmt->execute([$unitId]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** Bacaan terakhir SEBELUM periode tertentu (pembanding untuk menghitung pemakaian). */
function meter_bacaan_sebelum(PDO $pdo, int $unitId, string $jenis, int $bulan, int $tahun): ?array {
    $stmt = $pdo->prepare("SELECT * FROM meter_bacaan
                           WHERE unit_id = ? AND jenis = ? AND (periode_tahun * 12 + periode_bulan) < ?
                           ORDER BY periode_tahun DESC, periode_bulan DESC LIMIT 1");
    $stmt->execute([$unitId, $jenis, $tahun * 12 + $bulan]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** Bacaan listrik & air sebuah unit pada satu periode: ['listrik' => row|null, 'air' => row|null]. */
function meter_bacaan_periode(PDO $pdo, int $unitId, int $bulan, int $tahun): array {
    $hasil = ['listrik' => null, 'air' => null];
    $stmt = $pdo->prepare("SELECT * FROM meter_bacaan WHERE unit_id = ? AND periode_bulan = ? AND periode_tahun = ?");
    $stmt->execute([$unitId, $bulan, $tahun]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) $hasil[$r['jenis']] = $r;
    return $hasil;
}

/** Ubah angka meteran (string) menjadi seperseratus; null jika tidak valid. */
function meter_parse_angka(?string $input): ?int {
    $v = str_replace(',', '.', trim((string)$input));
    if (!preg_match('/^\d{1,10}(\.\d{1,2})?$/', $v)) return null; // muat di DECIMAL(12,2)
    [$bulat, $desimal] = array_pad(explode('.', $v, 2), 2, '');
    return (int)$bulat * 100 + (int)str_pad($desimal, 2, '0');
}

/** Format angka/pemakaian untuk tampilan: 1.234,5 */
function meter_format(float $angka): string {
    $s = number_format($angka, 2, ',', '.');
    return rtrim(rtrim($s, '0'), ',');
}

/** Teks pesan inbox berisi ID meteran sebuah unit (QR dirender dari lampiran "meter:unit:<id>"). */
function meter_pesan_isi(array $unit): string {
    return "ID METERAN UNIT {$unit['kode']} – {$unit['nama']}\n\n"
        . "- Meteran Listrik: {$unit['meter_listrik_id']}\n"
        . "- Meteran Air: {$unit['meter_air_id']}\n\n"
        . "QR code meteran ada di bawah pesan ini dan bisa diunduh. Petugas kami akan memindai QR ini "
        . "setiap bulan untuk mencatat angka meteran sebagai dasar tagihan listrik dan air Anda.";
}

/** Kirim pesan berisi ID + QR meteran unit ke inbox akun penyewa. */
function meter_kirim_ke_inbox(PDO $pdo, int $unitId, int $tenantAccountId, int $adminId): void {
    meter_pastikan_id($pdo, $unitId);
    $stmt = $pdo->prepare("SELECT id, kode, nama, meter_listrik_id, meter_air_id FROM units WHERE id = ?");
    $stmt->execute([$unitId]);
    $unit = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$unit) return;
    $pdo->prepare("INSERT INTO pesan (tenant_account_id, pengirim, admin_user_id, isi, lampiran) VALUES (?, 'admin', ?, ?, ?)")
        ->execute([$tenantAccountId, $adminId, meter_pesan_isi($unit), 'meter:unit:' . $unitId]);
}

/**
 * Data unit untuk pesan yang lampirannya "meter:unit:<id>" — dipakai halaman inbox untuk
 * merender QR. Mengembalikan [unit_id => unit]. ID diambil dari database, bukan dari teks pesan.
 */
function meter_unit_untuk_pesan(PDO $pdo, array $messages): array {
    $ids = [];
    foreach ($messages as $m) {
        if (!empty($m['lampiran']) && preg_match('/^meter:unit:(\d+)$/', $m['lampiran'], $x)) $ids[] = (int)$x[1];
    }
    if (!$ids) return [];
    $ids = array_values(array_unique($ids));
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT id, kode, nama, meter_listrik_id, meter_air_id FROM units WHERE id IN ($ph)");
    $stmt->execute($ids);
    $hasil = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $u) $hasil[(int)$u['id']] = $u;
    return $hasil;
}

/** HTML kotak QR listrik & air untuk pesan berlampiran "meter:unit:<id>" (digambar oleh assets/js/meter-qr.js). */
function meter_render_lampiran(array $meterUnits, string $lampiran): string {
    if (!preg_match('/^meter:unit:(\d+)$/', $lampiran, $x) || empty($meterUnits[(int)$x[1]])) {
        return '<p class="text-[10px] text-white/30 mt-2">QR meteran tidak tersedia.</p>';
    }
    $u = $meterUnits[(int)$x[1]];
    $labelUnit = $u['kode'] . ' – ' . $u['nama'];
    $kotak = '';
    foreach ([['Meteran Listrik', '⚡', $u['meter_listrik_id']], ['Meteran Air', '💧', $u['meter_air_id']]] as [$judul, $ikon, $kode]) {
        if (empty($kode)) continue;
        $kotak .= '<div class="bg-white/5 border border-white/10 rounded-xl p-2.5">'
            . '<p class="text-[10px] font-bold text-white/60 mb-1.5 text-center">' . $ikon . ' ' . htmlspecialchars($judul) . '</p>'
            . '<div class="meter-qr" data-lebar="140" data-kode="' . htmlspecialchars($kode) . '" data-judul="' . htmlspecialchars($judul)
            . '" data-unit="' . htmlspecialchars($labelUnit) . '"></div></div>';
    }
    return '<div class="grid grid-cols-2 gap-2 mt-2" style="min-width:260px">' . $kotak . '</div>';
}
