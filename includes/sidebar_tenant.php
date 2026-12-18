<?php
// rev 2026-12-18c: unggah ulang penuh
// Hanya boleh dimuat lewat dashboard.php / portal.php / search.php
if (!defined('FS_APP')) { http_response_code(403); exit('Akses langsung tidak diizinkan.'); }
require_once __DIR__ . '/db.php';
$currentPage = $_GET['page'] ?? 'home';

$countGudang = $countToko = $countKantin = 0;
$countUnreadPesan = 0;
$countBelumLengkap = 0;
$tenantId = (int)($_SESSION['tenant_id'] ?? 0);

if ($pdo) {
    try {
        // Badge menampilkan unit TERSEDIA (status Kosong) — sama dengan halaman login & sidebar admin
        $countGudang = (int)$pdo->query("SELECT COUNT(*) c FROM units WHERE kategori_id = 1 AND status = 'Kosong'")->fetch()['c'];
        $countToko   = (int)$pdo->query("SELECT COUNT(*) c FROM units WHERE kategori_id = 2 AND status = 'Kosong'")->fetch()['c'];
        $countKantin = (int)$pdo->query("SELECT COUNT(*) c FROM units WHERE kategori_id = 3 AND status = 'Kosong'")->fetch()['c'];
        if ($tenantId > 0) {
            $stmt = $pdo->prepare("SELECT COUNT(*) c FROM pesan WHERE tenant_account_id = ? AND pengirim = 'admin' AND is_read = 0");
            $stmt->execute([$tenantId]);
            $countUnreadPesan = (int)$stmt->fetch()['c'];

            $stmt2 = $pdo->prepare("SELECT COUNT(*) c FROM penyewa WHERE tenant_account_id = ? AND (nik_nib IS NULL OR alamat IS NULL)");
            $stmt2->execute([$tenantId]);
            $countBelumLengkap = (int)$stmt2->fetch()['c'];
        }
    } catch (PDOException $e) {
        // biarkan default 0 jika query gagal
    }
}
?>
<div id="sidebarOverlay" class="sidebar-overlay" onclick="toggleSidebar()"></div>
<aside class="sidebar w-64 flex-shrink-0 flex flex-col gap-1 overflow-y-auto p-4" id="sidebar">
  <!-- Logo (desktop; di HP logo ada di bar atas) -->
  <a href="portal.php" class="sidebar-brand hidden md:flex">
    <img src="<?= $assetBase ?? '' ?>LOGO_FS.png" alt="Logo Food Station" class="h-9 w-auto object-contain flex-shrink-0">
    <span class="min-w-0">
      <span class="sidebar-brand-title">PT. Food Station</span>
      <span class="sidebar-brand-sub">Portal Penyewa</span>
    </span>
  </a>
  <div class="mx-3 mb-2 border-t border-white/5 hidden md:block"></div>

  <a href="portal.php?page=home" class="sidebar-link <?= $currentPage === 'home' ? 'active' : '' ?>">
    <span class="sidebar-icon">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
    </span>
    <span>Beranda</span>
  </a>

  <div class="mx-3 my-3 border-t border-white/5"></div>

  <div class="px-3 pb-1">
    <p class="sidebar-label">Katalog Unit</p>
  </div>

  <a href="portal.php?page=gudang"
     class="sidebar-link <?= $currentPage === 'gudang' ? 'active' : '' ?>">
    <span class="sidebar-icon">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
    </span>
    <span>Gudang</span>
    <span class="ml-auto sidebar-count" title="Unit tersedia"><?= $countGudang ?></span>
  </a>

  <a href="portal.php?page=toko"
     class="sidebar-link <?= $currentPage === 'toko' ? 'active' : '' ?>">
    <span class="sidebar-icon">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
    </span>
    <span>Toko</span>
    <span class="ml-auto sidebar-count" title="Unit tersedia"><?= $countToko ?></span>
  </a>

  <!-- Kantin dengan submenu -->
  <div class="kantin-group">
    <button onclick="toggleKantin()"
            class="sidebar-link w-full <?= in_array($currentPage, ['kantin_gudang','kantin_toko']) ? 'active' : '' ?>">
      <span class="sidebar-icon">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4"/></svg>
      </span>
      <span>Kantin</span>
      <span class="ml-auto sidebar-count" title="Unit tersedia"><?= $countKantin ?></span>
      <svg id="kantinArrow"
           class="w-4 h-4 ml-1 text-white/30 transition-transform <?= in_array($currentPage, ['kantin_gudang','kantin_toko']) ? 'rotate-180' : '' ?>"
           fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
      </svg>
    </button>
    <div id="kantinSub" class="submenu <?= in_array($currentPage, ['kantin_gudang','kantin_toko']) ? 'open' : '' ?>">
      <a href="portal.php?page=kantin_gudang"
         class="submenu-link <?= $currentPage === 'kantin_gudang' ? 'active' : '' ?>">
        <span class="w-1 h-1 rounded-full bg-current opacity-50 flex-shrink-0"></span>
        Area Pergudangan
      </a>
      <a href="portal.php?page=kantin_toko"
         class="submenu-link <?= $currentPage === 'kantin_toko' ? 'active' : '' ?>">
        <span class="w-1 h-1 rounded-full bg-current opacity-50 flex-shrink-0"></span>
        Area Pertokoan
      </a>
    </div>
  </div>

  <div class="mx-3 my-3 border-t border-white/5"></div>

  <div class="px-3 pb-1">
    <p class="sidebar-label">Komunikasi</p>
  </div>

  <a href="portal.php?page=pesan" class="sidebar-link <?= $currentPage === 'pesan' ? 'active' : '' ?>">
    <span class="sidebar-icon">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
    </span>
    <span>Pesan Admin</span>
    <?php if ($countUnreadPesan > 0): ?>
      <span class="ml-auto sidebar-count is-alert"><?= $countUnreadPesan ?></span>
    <?php endif; ?>
  </a>

  <a href="portal.php?page=lengkapi" class="sidebar-link <?= $currentPage === 'lengkapi' ? 'active' : '' ?>">
    <span class="sidebar-icon">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
    </span>
    <span>Lengkapi Data</span>
    <?php if ($countBelumLengkap > 0): ?>
      <span class="ml-auto sidebar-count is-alert"><?= $countBelumLengkap ?></span>
    <?php endif; ?>
  </a>

  <!-- Akun: profil & keluar (selalu terlihat di sidebar) -->
  <div class="mx-3 my-3 border-t border-white/5"></div>
  <div class="px-3 pb-1">
    <p class="sidebar-label">Akun</p>
  </div>
  <?php
    $sbNama = $_SESSION['tenant_nama'] ?? 'Penyewa';
    $sbUser = $_SESSION['tenant_username'] ?? '';
  ?>
  <div class="sidebar-user">
    <span class="sidebar-avatar"><?= htmlspecialchars(mb_strtoupper(mb_substr($sbNama, 0, 1))) ?></span>
    <span class="min-w-0">
      <span class="sidebar-user-name"><?= htmlspecialchars($sbNama) ?></span>
      <span class="sidebar-user-sub"><?= $sbUser !== '' ? '@' . htmlspecialchars($sbUser) : 'Penyewa' ?></span>
    </span>
  </div>
  <a href="portal.php?page=profil" class="sidebar-link <?= $currentPage === 'profil' ? 'active' : '' ?>">
    <span class="sidebar-icon">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5.121 17.804A9 9 0 0112 15a9 9 0 016.879 2.804M15 10a3 3 0 11-6 0 3 3 0 016 0zm6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
    </span>
    <span>Profil Saya</span>
  </a>
  <button type="button" onclick="toggleTheme()" data-theme-toggle class="sidebar-link w-full" title="Ganti tema tampilan">
    <span class="sidebar-icon">
      <svg class="w-4 h-4 tt-dark" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364-6.364l-.707.707M6.343 17.657l-.707.707M17.657 17.657l-.707-.707M6.343 6.343l-.707-.707M12 8a4 4 0 100 8 4 4 0 000-8z"/></svg>
      <svg class="w-4 h-4 tt-light" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"/></svg>
    </span>
    <span class="tt-dark">Mode terang</span>
    <span class="tt-light">Mode gelap</span>
  </button>
  <a href="logout_tenant.php" class="sidebar-link sidebar-logout" onclick="return confirm('Keluar dari akun ini?')">
    <span class="sidebar-icon">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
    </span>
    <span>Keluar</span>
  </a>

  <!-- Spacer -->
  <div class="mx-3 my-3 border-t border-white/5"></div>

  <!-- Hubungi Admin -->
  <div class="px-3">
    <a href="https://wa.me/081290564483" target="_blank"
       class="flex items-center gap-2.5 bg-emerald-500/10 hover:bg-emerald-500/20 border border-emerald-500/20 rounded-xl p-3 transition-all group">
      <svg class="w-4 h-4 text-emerald-400 flex-shrink-0" fill="currentColor" viewBox="0 0 24 24">
        <path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.588-5.946 0-6.556 5.332-11.891 11.891-11.891 3.181 0 6.167 1.24 8.413 3.488 2.246 2.248 3.484 5.232 3.484 8.403 0 6.556-5.332 11.891-11.891 11.891-2.093 0-4.141-.544-5.945-1.587L0 24zm6.549-4.322l.379.225c1.43.85 3.097 1.298 4.795 1.298 4.991 0 9.051-4.06 9.051-9.052 0-2.42-.942-4.695-2.653-6.406-1.71-1.713-3.986-2.653-6.398-2.653-4.991 0-9.051 4.06-9.051 9.052 0 1.698.448 3.364 1.298 4.793l.247.417-1.001 3.657 3.733-.982z"/>
      </svg>
      <div>
        <p class="text-[9px] font-black uppercase tracking-widest text-emerald-400">Hubungi Kami</p>
        <p class="text-[10px] text-white/40">WhatsApp 081290564483</p>
      </div>
    </a>
  </div>

  <!-- Footer -->
  <div class="mt-auto pt-4 border-t border-white/5 px-2">
    <p class="text-[11.5px]" style="color:var(--text-muted)">PT. Food Station · Portal Penyewa v2.3</p>
  </div>

</aside>
