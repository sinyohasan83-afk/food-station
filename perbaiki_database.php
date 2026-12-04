<?php
/**
 * HALAMAN PERBAIKAN DATABASE — memasang kembali AUTO_INCREMENT.
 * Perbaikan juga berjalan otomatis saat menyetujui pengajuan (lihat includes/db_repair.php);
 * halaman ini untuk mengecek/menjalankannya secara manual. Hanya untuk superadmin.
 */
if (session_status() === PHP_SESSION_NONE) session_start();

if (empty($_SESSION['logged_in']) || ($_SESSION['user_role'] ?? '') !== 'superadmin') {
    http_response_code(403);
    exit('Akses ditolak. Login sebagai superadmin terlebih dahulu.');
}

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/db_repair.php';

if (empty($_SESSION['fixdb_token'])) {
    $_SESSION['fixdb_token'] = bin2hex(random_bytes(16));
}
$token = $_SESSION['fixdb_token'];

$hasil = [];
$error = '';
$jalankan = $_SERVER['REQUEST_METHOD'] === 'POST' && hash_equals($token, $_POST['token'] ?? '');

if ($pdo) {
    try {
        $hasil = db_repair_auto_increment($pdo, $jalankan);
    } catch (PDOException $e) {
        $error = $e->getMessage();
    }
} else {
    $error = 'Koneksi database gagal.';
}

$kelas = ['ok' => 'ok', 'fixed' => 'ok', 'bad' => 'bad', 'missing' => 'muted'];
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
    <?php foreach ($hasil as [$t, $ket, $st]): ?>
      <tr><td><?= htmlspecialchars($t) ?></td><td class="<?= $kelas[$st] ?>"><?= htmlspecialchars($ket) ?></td></tr>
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
