<?php
/**
 * Perbaikan otomatis AUTO_INCREMENT pada kolom `id`.
 *
 * Database live (InfinityFree) pernah ter-import tanpa AUTO_INCREMENT sehingga
 * setiap INSERT mendapat id 0 dan gagal dengan "Duplicate entry '0' for key PRIMARY".
 * Fungsi ini aman dipanggil berkali-kali: tabel yang sudah benar dilewati.
 *
 * PENTING: ALTER TABLE memicu implicit commit, jadi panggil di LUAR transaksi.
 */

// tabel => kolom relasi di tabel lain yang menunjuk ke id tabel ini
const DB_REPAIR_TABLES = [
    'users'               => [['aktivitas_log','user_id'], ['kontrak','dibuat_oleh'], ['pembayaran','dicatat_oleh'],
                              ['tagihan','dikirim_oleh'], ['booking_requests','processed_by'], ['pesan','admin_user_id']],
    'tenant_accounts'     => [['penyewa','tenant_account_id'], ['booking_requests','tenant_account_id'], ['pesan','tenant_account_id']],
    'units'               => [['kontrak','unit_id'], ['tagihan','unit_id'], ['booking_requests','unit_id']],
    'penyewa'             => [['kontrak','penyewa_id'], ['tagihan','penyewa_id'], ['booking_requests','penyewa_id']],
    'kontrak'             => [['tagihan','kontrak_id'], ['booking_requests','kontrak_id']],
    'tagihan'             => [['pembayaran','tagihan_id']],
    'pembayaran'          => [],
    'aktivitas_log'       => [],
    'pesan'               => [],
    'booking_requests'    => [],
    'rekening_perusahaan' => [],
];

/** Info kolom (COLUMN_TYPE, EXTRA) atau null jika tabel/kolom tidak ada. */
function db_repair_column(PDO $pdo, string $table, string $column): ?array {
    $s = $pdo->prepare("SELECT COLUMN_TYPE, EXTRA FROM information_schema.COLUMNS
                        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
    $s->execute([$table, $column]);
    return $s->fetch(PDO::FETCH_ASSOC) ?: null;
}

/**
 * Cek (dan bila $apply = true, perbaiki) semua tabel.
 * Mengembalikan daftar [tabel, keterangan, status] dengan status: ok | fixed | bad | missing.
 */
function db_repair_auto_increment(PDO $pdo, bool $apply = true): array {
    $hasil = [];
    $fkOff = false;
    try {
        foreach (DB_REPAIR_TABLES as $t => $anak) {
            $info = db_repair_column($pdo, $t, 'id');
            if (!$info) { $hasil[] = [$t, 'Tabel tidak ditemukan — dilewati', 'missing']; continue; }

            $sudahAI = stripos($info['EXTRA'], 'auto_increment') !== false;
            $adaNol  = (int)$pdo->query("SELECT COUNT(*) FROM `$t` WHERE id = 0")->fetchColumn() > 0;

            if ($sudahAI && !$adaNol) { $hasil[] = [$t, 'Sudah benar (auto_increment)', 'ok']; continue; }
            if (!$apply) {
                $hasil[] = [$t, 'PERLU DIPERBAIKI' . ($adaNol ? ' — ada baris id 0' : ''), 'bad'];
                continue;
            }

            if (!$fkOff) { $pdo->exec("SET FOREIGN_KEY_CHECKS = 0"); $fkOff = true; }

            $catatan = [];
            if ($adaNol) {
                $baru = (int)$pdo->query("SELECT COALESCE(MAX(id), 0) + 1 FROM `$t`")->fetchColumn();
                $pdo->prepare("UPDATE `$t` SET id = ? WHERE id = 0")->execute([$baru]);
                foreach ($anak as [$tAnak, $kAnak]) {
                    if (!db_repair_column($pdo, $tAnak, $kAnak)) continue;
                    $n = $pdo->prepare("UPDATE `$tAnak` SET `$kAnak` = ? WHERE `$kAnak` = 0");
                    $n->execute([$baru]);
                    if ($n->rowCount() > 0) $catatan[] = "$tAnak.$kAnak ({$n->rowCount()})";
                }
                $catatan[] = "baris id 0 dipindah ke id $baru";
            }
            $pdo->exec("ALTER TABLE `$t` MODIFY `id` {$info['COLUMN_TYPE']} NOT NULL AUTO_INCREMENT");
            $hasil[] = [$t, 'DIPERBAIKI' . ($catatan ? ' — ' . implode(', ', $catatan) : ''), 'fixed'];
        }
    } finally {
        if ($fkOff) $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
    }
    return $hasil;
}

/** True jika ada tabel yang belum ber-AUTO_INCREMENT (cek cepat, satu query). */
function db_repair_needed(PDO $pdo): bool {
    $daftar = "'" . implode("','", array_keys(DB_REPAIR_TABLES)) . "'";
    $n = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS
                      WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'id'
                        AND TABLE_NAME IN ($daftar) AND EXTRA NOT LIKE '%auto_increment%'")->fetchColumn();
    return (int)$n > 0;
}
