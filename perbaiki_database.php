<?php
/**
 * HALAMAN PERBAIKAN DATABASE SEKALI PAKAI — memasang kembali AUTO_INCREMENT.
 * Hanya bisa dijalankan oleh superadmin yang sedang login.
 * HAPUS file ini dari repo setelah perbaikan berhasil dijalankan di server.
 */
if (session_status() === PHP_SESSION_NONE) session_start();

if (empty($_SESSION['logged_in']) || ($_SESSION['user_role'] ?? '') !== 'superadmin') {
    http_response_code(403);
    exit('Akses ditolak. Login sebagai superadmin terlebih dahulu.');
}

require_once __DIR__ . '/includes/db.php';

if (empty($_SESSION['fixdb_token'])) {
    $_SESSION['fixdb_token'] = bin2hex(random_bytes(16));
}
$token = $_SESSION['fixdb_token'];

// tabel => [kolom relasi di tabel lain yang menunjuk ke id tabel ini]
$tabel = [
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

function kolomInfo(PDO $pdo, string $t, string $c): ?array {
    $s = $pdo->prepare("SELECT COLUMN_TYPE, EXTRA FROM information_schema.COLUMNS
                        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
    $s->execute([$t, $c]);
    return $s->fetch() ?: null;
}

$hasil = [];
$error = '';
$jalankan = $_SERVER['REQUEST_METHOD'] === 'POST' && hash_equals($token, $_POST['token'] ?? '');

if ($pdo) {
    try {
        if ($jalankan) $pdo->exec("SET FOREIGN_KEY_CHECKS = 0");

        foreach ($tabel as $t => $anak) {
            $info = kolomInfo($pdo, $t, 'id');
            if (!$info) { $hasil[] = [$t, 'Tabel tidak ditemukan — dilewati', 'muted']; continue; }

            $sudahAI = stripos($info['EXTRA'], 'auto_increment') !== false;
            $adaNol  = (int)$pdo->query("SELECT COUNT(*) FROM `$t` WHERE id = 0")->fetchColumn() > 0;

            if ($sudahAI && !$adaNol) { $hasil[] = [$t, 'Sudah benar (auto_increment)', 'ok']; continue; }
            if (!$jalankan) {
                $hasil[] = [$t, 'PERLU DIPERBAIKI' . ($adaNol ? ' — ada baris id 0' : ''), 'bad'];
                continue;
            }

            $catatan = [];
            if ($adaNol) {
                $baru = (int)$pdo->query("SELECT COALESCE(MAX(id), 0) + 1 FROM `$t`")->fetchColumn();
                $pdo->prepare("UPDATE `$t` SET id = ? WHERE id = 0")->execute([$baru]);
                foreach ($anak as [$tAnak, $kAnak]) {
                    if (!kolomInfo($pdo, $tAnak, $kAnak)) continue;
                    $n = $pdo->prepare("UPDATE `$tAnak` SET `$kAnak` = ? WHERE `$kAnak` = 0");
                    $n->execute([$baru]);
                    if ($n->rowCount() > 0) $catatan[] = "$tAnak.$kAnak ({$n->rowCount()})";
                }
                $catatan[] = "baris id 0 dipindah ke id $baru";
            }
            $pdo->exec("ALTER TABLE `$t` MODIFY `id` {$info['COLUMN_TYPE']} NOT NULL AUTO_INCREMENT");
            $hasil[] = [$t, 'DIPERBAIKI' . ($catatan ? ' — ' . implode(', ', $catatan) : ''), 'ok'];
        }

        if ($jalankan) $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
    } catch (PDOException $e) {
        try { $pdo->exec("SET FOREIGN_KEY_CHECKS = 1"); } catch (PDOException $e2) {}
        $error = $e->getMessage();
    }
} else {
    $error = 'Koneksi database gagal.';
}

$perluPerbaikan = count(array_filter($hasil, fn($h) => $h[2] === 'bad')) > 0;
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Perbaiki Database — Food Station</title>
<style>
  body{font-family:system-ui,sans-serif;background:#0f172a;color:#e2e8f0;margin:0;padding:32px 16px}
  .box{max-width:760px;margin:0 auto;background:#1e293b;border-radius:16px;padding:28px}
  h1{margin:0 0 6px;font-size:22px} p{color:#94a3b8;line-height:1.5}
  table{width:100%;border-collapse:collapse;margin:18px 0}
  td{padding:9px 10px;border-bottom:1px solid #334155;font-size:14px;vertical-align:top}
  td:first-child{font-family:monospace;color:#cbd5e1;white-space:nowrap}
  .ok{color:#34d399}.bad{color:#f87171;font-weight:700}.muted{color:#64748b}
  .err{background:#7f1d1d;color:#fecaca;padding:12px;border-radius:10px;word-break:break-word}
  button{background:#6366f1;color:#fff;border:0;border-radius:10px;padding:12px 22px;font-weight:700;font-size:15px;cursor:pointer}
  a{color:#818cf8}
</style>
</head>
<body>
<div class="box">
  <h1>Perbaiki AUTO_INCREMENT Database</h1>
  <p>Memperbaiki error <b>"Duplicate entry '0' for key 'PRIMARY'"</b>. Tidak ada data yang dihapus;
     baris ber-id 0 dipindah ke id baru beserta relasinya.</p>

  <?php if ($error): ?><div class="err">Gagal: <?= htmlspecialchars($error) ?></div><?php endif; ?>

  <table>
    <?php foreach ($hasil as [$t, $ket, $cls]): ?>
      <tr><td><?= htmlspecialchars($t) ?></td><td class="<?= $cls ?>"><?= htmlspecialchars($ket) ?></td></tr>
    <?php endforeach; ?>
  </table>

  <?php if ($perluPerbaikan && !$error): ?>
    <form method="POST">
      <input type="hidden" name="token" value="<?= $token ?>">
      <button type="submit">Jalankan Perbaikan</button>
    </form>
  <?php elseif (!$error): ?>
    <p class="ok"><b>✓ Semua tabel sudah benar.</b> Silakan kembali ke <a href="dashboard.php?page=pengajuan">Pengajuan Sewa</a> dan setujui lagi.</p>
  <?php endif; ?>
</div>
</body>
</html>
