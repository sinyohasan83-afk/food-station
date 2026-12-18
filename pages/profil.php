<?php
// Hanya boleh dimuat lewat dashboard.php / portal.php / search.php
if (!defined('FS_APP')) { http_response_code(403); exit('Akses langsung tidak diizinkan.'); }
require_once __DIR__ . '/../includes/db.php';

$myId = (int)($_SESSION['user_id'] ?? 0);
$me = null;
$riwayat = [];
$dbError = false;

if ($pdo) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([$myId]);
        $me = $stmt->fetch();

        // Riwayat aktivitas sistem (dipindah dari Beranda) — 100 terakhir, beserta nama pelakunya
        $riwayat = $pdo->query("SELECT a.judul, a.keterangan, a.referensi, a.created_at, u.nama AS oleh
                                FROM aktivitas_log a LEFT JOIN users u ON u.id = a.user_id
                                ORDER BY a.created_at DESC, a.id DESC LIMIT 100")->fetchAll();
    } catch (PDOException $e) {
        $dbError = true;
    }
} else {
    $dbError = true;
}

$roleLabel = [
  'superadmin' => 'Superadmin',
  'admin'      => 'Admin',
  'staff'      => 'Staff',
][$me['role'] ?? ''] ?? '-';
?>

<!-- Header -->
<div class="mb-8">
  <div class="flex items-center gap-2 mb-1">
    <a href="dashboard.php" class="text-white/30 hover:text-white/60 text-xs font-semibold">Dashboard</a>
    <span class="text-white/20 text-xs">›</span>
    <span class="text-white/60 text-xs font-semibold">Profil Saya</span>
  </div>
  <h1 class="text-2xl font-extrabold text-white">Profil Saya</h1>
  <p class="text-white/35 text-sm mt-0.5">Kelola data akun kamu sendiri — nama, email, username, dan password.</p>
</div>

<?php if ($dbError || !$me): ?>
  <div class="mb-6 bg-red-500/10 border border-red-500/30 rounded-2xl px-5 py-4 text-sm text-red-400 font-semibold">
    Koneksi database gagal atau akun tidak ditemukan.
  </div>
<?php else: ?>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

  <!-- Kartu Ringkasan -->
  <div class="lg:col-span-1">
    <div class="glass rounded-3xl p-6 text-center">
      <div class="w-16 h-16 rounded-full bg-indigo-600 flex items-center justify-center text-2xl font-black text-white mx-auto mb-4">
        <?= htmlspecialchars(mb_strtoupper(mb_substr($me['nama'], 0, 1))) ?>
      </div>
      <p class="text-base font-extrabold text-white"><?= htmlspecialchars($me['nama']) ?></p>
      <p class="text-xs text-white/40 mt-0.5">@<?= htmlspecialchars($me['username']) ?></p>
      <span class="inline-block mt-3 badge badge-indigo"><?= htmlspecialchars($roleLabel) ?></span>
      <div class="mt-5 pt-5 border-t border-white/8 text-left space-y-2">
        <div>
          <p class="text-[10px] font-bold uppercase tracking-widest text-white/30">Email</p>
          <p class="text-sm text-white/70 truncate"><?= htmlspecialchars($me['email']) ?></p>
        </div>
        <div>
          <p class="text-[10px] font-bold uppercase tracking-widest text-white/30">Status</p>
          <span class="badge <?= $me['is_active'] ? 'badge-green' : 'badge-red' ?>"><?= $me['is_active'] ? 'Aktif' : 'Nonaktif' ?></span>
        </div>
      </div>
    </div>
  </div>

  <!-- Form -->
  <div class="lg:col-span-2 space-y-6">

    <!-- Data Diri -->
    <div class="glass rounded-3xl p-6">
      <p class="text-[10px] font-black uppercase tracking-widest text-white/30 mb-4">Data Diri</p>
      <form method="POST" action="profil_save.php" class="space-y-4">
        <input type="hidden" name="section" value="data"/>
        <div>
          <label class="block text-[10px] font-bold uppercase tracking-widest text-white/35 mb-1.5">Nama Lengkap <span class="text-red-400">*</span></label>
          <input type="text" name="nama" required value="<?= htmlspecialchars($me['nama']) ?>" class="login-input" style="font-size:13px"/>
        </div>
        <div class="grid grid-cols-2 gap-4">
          <div>
            <label class="block text-[10px] font-bold uppercase tracking-widest text-white/35 mb-1.5">Username <span class="text-red-400">*</span></label>
            <input type="text" name="username" required value="<?= htmlspecialchars($me['username']) ?>" class="login-input" style="font-size:13px"/>
          </div>
          <div>
            <label class="block text-[10px] font-bold uppercase tracking-widest text-white/35 mb-1.5">Email <span class="text-red-400">*</span></label>
            <input type="email" name="email" required value="<?= htmlspecialchars($me['email']) ?>" class="login-input" style="font-size:13px"/>
          </div>
        </div>
        <div class="pt-2">
          <button type="submit" class="login-btn px-6" style="width:auto;font-size:12px;">Simpan Data Diri</button>
        </div>
      </form>
    </div>

    <!-- Ubah Password -->
    <div class="glass rounded-3xl p-6">
      <p class="text-[10px] font-black uppercase tracking-widest text-white/30 mb-4">Ubah Password</p>
      <form method="POST" action="profil_save.php" class="space-y-4">
        <input type="hidden" name="section" value="password"/>
        <div>
          <label class="block text-[10px] font-bold uppercase tracking-widest text-white/35 mb-1.5">Password Saat Ini <span class="text-red-400">*</span></label>
          <input type="password" name="password_lama" required class="login-input" style="font-size:13px"/>
        </div>
        <div class="grid grid-cols-2 gap-4">
          <div>
            <label class="block text-[10px] font-bold uppercase tracking-widest text-white/35 mb-1.5">Password Baru <span class="text-red-400">*</span></label>
            <input type="password" name="password_baru" required class="login-input" style="font-size:13px" placeholder="Min. 6 karakter"/>
          </div>
          <div>
            <label class="block text-[10px] font-bold uppercase tracking-widest text-white/35 mb-1.5">Konfirmasi Password <span class="text-red-400">*</span></label>
            <input type="password" name="password_konfirmasi" required class="login-input" style="font-size:13px"/>
          </div>
        </div>
        <div class="pt-2">
          <button type="submit" class="login-btn px-6" style="width:auto;font-size:12px;">Ubah Password</button>
        </div>
      </form>
    </div>

  </div>
</div>

<?php
$bulanPendek = ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
$fmtWaktu = fn(string $t) => date('j', strtotime($t)) . ' ' . $bulanPendek[(int)date('n', strtotime($t)) - 1] . ' ' . date('Y, H.i', strtotime($t));
?>
<details class="panel mt-6 riwayat-aktivitas">
  <summary class="panel-head cursor-pointer select-none" style="border-bottom:0">
    <div>
      <h2 class="panel-title">Riwayat aktivitas sistem</h2>
      <p class="panel-sub"><?= count($riwayat) ?> catatan terakhir: kontrak, tagihan, pembayaran, pencatatan meteran, dan lainnya</p>
    </div>
    <span class="link riwayat-toggle">Tampilkan</span>
  </summary>
  <div style="border-top:1px solid var(--border)">
    <?php if (empty($riwayat)): ?>
      <p class="empty-note">Belum ada aktivitas tercatat.</p>
    <?php endif; ?>
    <?php foreach ($riwayat as $a): ?>
      <div class="row-item">
        <div class="flex-1 min-w-0">
          <p class="row-title"><?= htmlspecialchars($a['judul']) ?></p>
          <?php if (!empty($a['keterangan'])): ?>
            <p class="row-sub"><?= htmlspecialchars($a['keterangan']) ?></p>
          <?php endif; ?>
          <p class="row-sub">oleh <?= htmlspecialchars($a['oleh'] ?? 'Sistem') ?><?= !empty($a['referensi']) ? ' · ' . htmlspecialchars($a['referensi']) : '' ?></p>
        </div>
        <span class="row-time"><?= $fmtWaktu($a['created_at']) ?></span>
      </div>
    <?php endforeach; ?>
  </div>
</details>

<?php endif; ?>
