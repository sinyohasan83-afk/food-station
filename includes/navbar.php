<?php
// Hanya boleh dimuat lewat dashboard.php / portal.php / search.php
if (!defined('FS_APP')) { http_response_code(403); exit('Akses langsung tidak diizinkan.'); }
require_once __DIR__ . '/db.php';

$overdue = [];
if ($pdo) {
    try {
        $stmt = $pdo->query("
            SELECT p.nama, u.kode AS kode_unit, u.nama AS nama_unit, t.tanggal_jatuh_tempo
            FROM tagihan t
            JOIN penyewa p ON p.id = t.penyewa_id
            JOIN units u   ON u.id = t.unit_id
            WHERE t.status != 'Lunas' AND t.tanggal_jatuh_tempo < CURDATE()
            ORDER BY t.tanggal_jatuh_tempo ASC
            LIMIT 10
        ");
        $overdue = array_map(fn($r) => [
            'nama' => $r['nama'],
            'unit' => $r['kode_unit'] . ' – ' . $r['nama_unit'],
            'jatuhTempo' => $r['tanggal_jatuh_tempo'],
        ], $stmt->fetchAll());
    } catch (PDOException $e) {
        $overdue = [];
    }
}
?>
<?php
// Desktop: tidak ada bar atas — logo, pencarian, notifikasi, tema, dan akun ada di sidebar.
// HP: bar tipis berisi tombol menu (membuka sidebar) + logo.
?>
<nav class="navbar mobile-bar md:hidden px-3 py-3 flex items-center gap-3">
  <button onclick="toggleSidebar()" class="mobile-bar-btn relative" title="Menu" aria-label="Buka menu">
    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
    <?php if (count($overdue) > 0): ?><span class="mobile-bar-dot" title="Ada tagihan lewat jatuh tempo"></span><?php endif; ?>
  </button>
  <a href="dashboard.php" class="flex items-center gap-2.5 min-w-0">
    <img src="<?= $assetBase ?? '' ?>LOGO_FS.png" alt="Logo Food Station" class="h-8 w-auto object-contain flex-shrink-0">
    <span class="leading-tight min-w-0">
      <span class="block font-bold text-[15px] truncate">PT. Food Station</span>
      <span class="block text-[12px] truncate" style="color:var(--text-muted)">Sistem Manajemen Aset</span>
    </span>
  </a>
</nav>
