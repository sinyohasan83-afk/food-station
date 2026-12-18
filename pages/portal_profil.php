<?php
// rev 2026-12-18c: unggah ulang penuh
// Hanya boleh dimuat lewat dashboard.php / portal.php / search.php
if (!defined('FS_APP')) { http_response_code(403); exit('Akses langsung tidak diizinkan.'); }
require_once __DIR__ . '/../includes/db.php';

$myId = (int)($_SESSION['tenant_id'] ?? 0);
$me = null;
$dbError = false;

if ($pdo) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM tenant_accounts WHERE id = ?");
        $stmt->execute([$myId]);
        $me = $stmt->fetch();
    } catch (PDOException $e) {
        $dbError = true;
    }
} else {
    $dbError = true;
}
?>

<!-- Header -->
<div class="mb-8">
  <h1 class="text-2xl font-extrabold text-white">Profil Saya</h1>
  <p class="text-white/35 text-sm mt-0.5">Kelola data akun kamu sendiri — nama, kontak, username, dan password.</p>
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
      <div class="w-16 h-16 rounded-full bg-emerald-600 flex items-center justify-center text-2xl font-black text-white mx-auto mb-4">
        <?= htmlspecialchars(mb_strtoupper(mb_substr($me['nama'], 0, 1))) ?>
      </div>
      <p class="text-base font-extrabold text-white"><?= htmlspecialchars($me['nama']) ?></p>
      <p class="text-xs text-white/40 mt-0.5">@<?= htmlspecialchars($me['username']) ?></p>
      <span class="inline-flex items-center gap-1.5 mt-3 bg-emerald-500/10 border border-emerald-500/20 rounded-full px-2.5 py-1">
        <div class="w-1 h-1 rounded-full bg-emerald-400"></div>
        <span class="text-[9px] font-bold text-emerald-400 uppercase tracking-widest">Penyewa</span>
      </span>
      <div class="mt-5 pt-5 border-t border-white/8 text-left space-y-2">
        <div>
          <p class="text-[10px] font-bold uppercase tracking-widest text-white/30">Email</p>
          <p class="text-sm text-white/70 truncate"><?= htmlspecialchars($me['email']) ?></p>
        </div>
        <div>
          <p class="text-[10px] font-bold uppercase tracking-widest text-white/30">Telepon</p>
          <p class="text-sm text-white/70"><?= htmlspecialchars($me['telepon'] ?: '-') ?></p>
        </div>
      </div>
    </div>
  </div>

  <!-- Form -->
  <div class="lg:col-span-2 space-y-6">

    <!-- Data Diri -->
    <div class="glass rounded-3xl p-6">
      <p class="text-[10px] font-black uppercase tracking-widest text-white/30 mb-4">Data Diri</p>
      <form method="POST" action="tenant_profil_save.php" class="space-y-4">
        <input type="hidden" name="section" value="data"/>
        <div>
          <label class="block text-[10px] font-bold uppercase tracking-widest text-white/35 mb-1.5">Nama Lengkap <span class="text-red-400">*</span></label>
          <input type="text" name="nama" required value="<?= htmlspecialchars($me['nama']) ?>" class="login-input" style="font-size:13px"/>
        </div>
        <div class="grid grid-cols-2 gap-4">
          <div>
            <label class="block text-[10px] font-bold uppercase tracking-widest text-white/35 mb-1.5">Email <span class="text-red-400">*</span></label>
            <input type="email" name="email" required value="<?= htmlspecialchars($me['email']) ?>" class="login-input" style="font-size:13px"/>
          </div>
          <div>
            <label class="block text-[10px] font-bold uppercase tracking-widest text-white/35 mb-1.5">Telepon</label>
            <input type="tel" name="telepon" value="<?= htmlspecialchars($me['telepon'] ?? '') ?>" class="login-input" style="font-size:13px"/>
          </div>
        </div>
        <div>
          <label class="block text-[10px] font-bold uppercase tracking-widest text-white/35 mb-1.5">Username <span class="text-red-400">*</span></label>
          <input type="text" name="username" required value="<?= htmlspecialchars($me['username']) ?>" class="login-input" style="font-size:13px"/>
        </div>
        <div class="pt-2">
          <button type="submit" class="login-btn px-6" style="width:auto;font-size:12px;">Simpan Data Diri</button>
        </div>
      </form>
    </div>

    <!-- Ubah Password -->
    <div class="glass rounded-3xl p-6">
      <p class="text-[10px] font-black uppercase tracking-widest text-white/30 mb-4">Ubah Password</p>
      <form method="POST" action="tenant_profil_save.php" class="space-y-4">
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

<?php endif; ?>
