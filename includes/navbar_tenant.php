<?php
// Hanya boleh dimuat lewat dashboard.php / portal.php / search.php
if (!defined('FS_APP')) { http_response_code(403); exit('Akses langsung tidak diizinkan.'); }
// Desktop: tidak ada bar atas — logo, tema, dan akun ada di sidebar.
// HP: bar tipis berisi tombol menu (membuka sidebar) + logo.
?>
<nav class="navbar mobile-bar md:hidden px-3 py-3 flex items-center gap-3">
  <button onclick="toggleSidebar()" class="mobile-bar-btn" title="Menu" aria-label="Buka menu">
    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
  </button>
  <a href="portal.php" class="flex items-center gap-2.5 min-w-0">
    <img src="<?= $assetBase ?? '' ?>LOGO_FS.png" alt="Logo Food Station" class="h-8 w-auto object-contain flex-shrink-0">
    <span class="leading-tight min-w-0">
      <span class="block font-bold text-[15px] truncate">PT. Food Station</span>
      <span class="block text-[12px] truncate" style="color:var(--text-muted)">Portal Penyewa</span>
    </span>
  </a>
</nav>
