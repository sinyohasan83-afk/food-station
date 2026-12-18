<?php
// Hanya boleh dimuat lewat dashboard.php / portal.php / search.php
if (!defined('FS_APP')) { http_response_code(403); exit('Akses langsung tidak diizinkan.'); }
require_once __DIR__ . '/db.php';
$currentPage = $_GET['page'] ?? 'home';

$countGudang = $countToko = $countKantin = 0;
$countPengajuan = 0;
$countUnreadPesan = 0;

if ($pdo) {
    try {
        // Badge menampilkan unit TERSEDIA (status Kosong) — sama dengan kartu di halaman login
        $countGudang = (int)$pdo->query("SELECT COUNT(*) c FROM units WHERE kategori_id = 1 AND status = 'Kosong'")->fetch()['c'];
        $countToko   = (int)$pdo->query("SELECT COUNT(*) c FROM units WHERE kategori_id = 2 AND status = 'Kosong'")->fetch()['c'];
        $countKantin = (int)$pdo->query("SELECT COUNT(*) c FROM units WHERE kategori_id = 3 AND status = 'Kosong'")->fetch()['c'];
        $countPengajuan = (int)$pdo->query("SELECT COUNT(*) c FROM booking_requests WHERE status = 'Menunggu'")->fetch()['c'];
        $countUnreadPesan = (int)$pdo->query("SELECT COUNT(*) c FROM pesan WHERE pengirim = 'tenant' AND is_read = 0")->fetch()['c'];
    } catch (PDOException $e) {
        // biarkan default 0 jika query gagal
    }
}
?>
<div id="sidebarOverlay" class="sidebar-overlay" onclick="toggleSidebar()"></div>
<aside class="sidebar w-64 flex-shrink-0 flex flex-col gap-1 overflow-y-auto p-4" id="sidebar">
  <!-- Logo (desktop; di HP logo ada di bar atas) -->
  <a href="dashboard.php" class="sidebar-brand hidden md:flex">
    <img src="<?= $assetBase ?? '' ?>LOGO_FS.png" alt="Logo Food Station" class="h-9 w-auto object-contain flex-shrink-0">
    <span class="min-w-0">
      <span class="sidebar-brand-title">PT. Food Station</span>
      <span class="sidebar-brand-sub">Sistem Manajemen Aset</span>
    </span>
  </a>

  <!-- Pencarian -->
  <form action="search.php" method="GET" class="sidebar-search" role="search">
    <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
    <input type="text" name="q" placeholder="Cari unit atau penyewa…" value="<?= htmlspecialchars($_GET['q'] ?? '') ?>" aria-label="Cari unit atau penyewa">
  </form>

  <!-- Notifikasi: tagihan lewat jatuh tempo -->
  <?php $sbOverdue = $overdue ?? []; ?>
  <details class="sidebar-notif">
    <summary class="sidebar-link">
      <span class="sidebar-icon">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6 6 0 10-12 0v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
      </span>
      <span>Notifikasi</span>
      <?php if (count($sbOverdue) > 0): ?>
        <span class="ml-auto sidebar-count is-danger" title="Tagihan lewat jatuh tempo"><?= count($sbOverdue) ?></span>
      <?php endif; ?>
      <svg class="sidebar-notif-arrow w-4 h-4 <?= count($sbOverdue) > 0 ? 'ml-1' : 'ml-auto' ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
    </summary>
    <div class="sidebar-notif-body">
      <p class="sidebar-notif-title">Tagihan lewat jatuh tempo</p>
      <?php if (empty($sbOverdue)): ?>
        <p class="sidebar-notif-empty">Tidak ada. Semua tagihan masih aman.</p>
      <?php else: foreach ($sbOverdue as $o): ?>
        <div class="sidebar-notif-item">
          <p class="font-semibold truncate"><?= htmlspecialchars($o['nama']) ?></p>
          <p class="truncate"><?= htmlspecialchars($o['unit']) ?> · jatuh tempo <?= htmlspecialchars(date('d/m/Y', strtotime($o['jatuhTempo']))) ?></p>
        </div>
      <?php endforeach; endif; ?>
      <a href="dashboard.php?page=tagihan" class="sidebar-notif-more">Buka Penagihan</a>
    </div>
  </details>

  <div class="mx-3 my-3 border-t border-white/5"></div>
  <a href="dashboard.php?page=home" class="sidebar-link <?= $currentPage === 'home' ? 'active' : '' ?>">
    <span class="sidebar-icon">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
    </span>
    <span>Beranda</span>
  </a>

  <div class="mx-3 my-3 border-t border-white/5"></div>

  <div class="px-3 pb-1">
    <p class="sidebar-label">Katalog Unit</p>
  </div>

  <a href="dashboard.php?page=gudang" class="sidebar-link <?= $currentPage === 'gudang' ? 'active' : '' ?>">
    <span class="sidebar-icon">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
    </span>
    <span>Gudang</span>
    <span class="ml-auto sidebar-count" title="Unit tersedia"><?= $countGudang ?></span>
  </a>

  <a href="dashboard.php?page=toko" class="sidebar-link <?= $currentPage === 'toko' ? 'active' : '' ?>">
    <span class="sidebar-icon">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
    </span>
    <span>Toko</span>
    <span class="ml-auto sidebar-count" title="Unit tersedia"><?= $countToko ?></span>
  </a>

  <!-- Kantin with submenu -->
  <div class="kantin-group">
    <button onclick="toggleKantin()" class="sidebar-link w-full <?= in_array($currentPage, ['kantin_gudang','kantin_toko']) ? 'active' : '' ?>">
      <span class="sidebar-icon">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4"/></svg>
      </span>
      <span>Kantin</span>
      <span class="ml-auto sidebar-count" title="Unit tersedia"><?= $countKantin ?></span>
      <svg id="kantinArrow" class="w-4 h-4 ml-1 text-white/30 transition-transform <?= in_array($currentPage, ['kantin_gudang','kantin_toko']) ? 'rotate-180' : '' ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
    </button>
    <div id="kantinSub" class="submenu <?= in_array($currentPage, ['kantin_gudang','kantin_toko']) ? 'open' : '' ?>">
      <a href="dashboard.php?page=kantin_gudang" class="submenu-link <?= $currentPage === 'kantin_gudang' ? 'active' : '' ?>">
        <span class="w-1 h-1 rounded-full bg-current opacity-50 flex-shrink-0"></span>
        Area Pergudangan
      </a>
      <a href="dashboard.php?page=kantin_toko" class="submenu-link <?= $currentPage === 'kantin_toko' ? 'active' : '' ?>">
        <span class="w-1 h-1 rounded-full bg-current opacity-50 flex-shrink-0"></span>
        Area Pertokoan
      </a>
    </div>
  </div>

  <div class="mx-3 my-3 border-t border-white/5"></div>

  <div class="px-3 pb-1">
    <p class="sidebar-label">Manajemen</p>
  </div>

  <a href="dashboard.php?page=pengajuan" class="sidebar-link <?= $currentPage === 'pengajuan' ? 'active' : '' ?>">
    <span class="sidebar-icon">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
    </span>
    <span>Pengajuan Sewa</span>
    <?php if ($countPengajuan > 0): ?>
      <span class="ml-auto sidebar-count is-alert"><?= $countPengajuan ?></span>
    <?php endif; ?>
  </a>

  <a href="dashboard.php?page=pesan" class="sidebar-link <?= $currentPage === 'pesan' ? 'active' : '' ?>">
    <span class="sidebar-icon">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
    </span>
    <span>Pesan</span>
    <?php if ($countUnreadPesan > 0): ?>
      <span class="ml-auto sidebar-count is-alert"><?= $countUnreadPesan ?></span>
    <?php endif; ?>
  </a>

  <a href="dashboard.php?page=tagihan" class="sidebar-link <?= $currentPage === 'tagihan' ? 'active' : '' ?>">
    <span class="sidebar-icon">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/></svg>
    </span>
    <span>Penagihan</span>
  </a>

  <a href="dashboard.php?page=penyewa" class="sidebar-link <?= $currentPage === 'penyewa' ? 'active' : '' ?>">
    <span class="sidebar-icon">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
    </span>
    <span>Data Penyewa</span>
  </a>

  <a href="dashboard.php?page=scan_meter" class="sidebar-link <?= $currentPage === 'scan_meter' ? 'active' : '' ?>">
    <span class="sidebar-icon">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 7V5a1 1 0 011-1h2M17 4h2a1 1 0 011 1v2M20 17v2a1 1 0 01-1 1h-2M7 20H5a1 1 0 01-1-1v-2M8 8h3v3H8zM13 8h3v3h-3zM8 13h3v3H8zM14 14h2v2h-2z"/></svg>
    </span>
    <span>Scan Meteran</span>
  </a>

  <a href="dashboard.php?page=rekening" class="sidebar-link <?= $currentPage === 'rekening' ? 'active' : '' ?>">
    <span class="sidebar-icon">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
    </span>
    <span>Rekening Perusahaan</span>
  </a>

  <?php if (($_SESSION['user_role'] ?? '') === 'superadmin'): ?>
    <div class="mx-3 my-3 border-t border-white/5"></div>

    <a href="dashboard.php?page=pengaturan" class="sidebar-link <?= $currentPage === 'pengaturan' ? 'active' : '' ?>">
      <span class="sidebar-icon">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
      </span>
      <span>Pengaturan</span>
    </a>
  <?php endif; ?>

  <!-- Akun: profil & keluar (selalu terlihat di sidebar) -->
  <div class="mx-3 my-3 border-t border-white/5"></div>
  <div class="px-3 pb-1">
    <p class="sidebar-label">Akun</p>
  </div>
  <?php
    $sbNama  = $_SESSION['username'] ?? 'Admin';
    $sbEmail = $_SESSION['user_email'] ?? '';
    $sbRole  = ($_SESSION['user_role'] ?? '') === 'superadmin' ? 'Superadmin' : 'Admin';
  ?>
  <div class="sidebar-user">
    <span class="sidebar-avatar"><?= htmlspecialchars(mb_strtoupper(mb_substr($sbNama, 0, 1))) ?></span>
    <span class="min-w-0">
      <span class="sidebar-user-name"><?= htmlspecialchars($sbNama) ?></span>
      <span class="sidebar-user-sub"><?= htmlspecialchars($sbEmail ?: $sbRole) ?></span>
    </span>
  </div>
  <a href="dashboard.php?page=profil" class="sidebar-link <?= $currentPage === 'profil' ? 'active' : '' ?>">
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
  <a href="logout.php" class="sidebar-link sidebar-logout" onclick="return confirm('Keluar dari akun ini?')">
    <span class="sidebar-icon">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
    </span>
    <span>Keluar</span>
  </a>

  <!-- Footer info -->
  <div class="mt-auto pt-4 border-t border-white/5 px-2">
    <p class="text-[11.5px]" style="color:var(--text-muted)">PT. Food Station · Sistem Manajemen Aset v2.3</p>
  </div>
</aside>
