<?php
define('FS_APP', true);
if (session_status() === PHP_SESSION_NONE) session_start();
require_once 'includes/db.php'; // juga memvalidasi ulang sesi (akun nonaktif langsung keluar)
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: index.php');
    exit;
}

$page = $_GET['page'] ?? 'home';
$validPages = ['home','gudang','toko','kantin_gudang','kantin_toko','penyewa','tagihan','pengajuan','pesan','rekening','pengaturan','profil','scan_meter'];
if (!in_array($page, $validPages)) $page = 'home';

// Menu Pengaturan khusus Superadmin — cek sebelum ada output apa pun supaya redirect berfungsi
if ($page === 'pengaturan' && ($_SESSION['user_role'] ?? '') !== 'superadmin') {
    require_once 'includes/flash.php';
    flash_redirect('dashboard.php?page=home', 'error', 'Akses ditolak. Menu Pengaturan hanya untuk Superadmin.');
}

// Bersihkan data contoh bawaan (penyewa/tagihan fiktif) secara otomatis — hanya saat superadmin membuka dashboard.
// Setelah bersih, ini hanya menjalankan query cek ringan.
if (($_SESSION['user_role'] ?? '') === 'superadmin' && empty($_SESSION['demo_cleanup_done'])) {
    require_once 'includes/db.php';
    require_once 'includes/demo_cleanup.php';
    if ($pdo) {
        try {
            $jumlahDemo = demo_cleanup($pdo);
            $_SESSION['demo_cleanup_done'] = true;
            if ($jumlahDemo > 0) {
                $_SESSION['flash'] = ['type' => 'info', 'message' => "{$jumlahDemo} penyewa contoh beserta tagihan fiktifnya telah dihapus. Data kini sesuai kondisi asli."];
            }
        } catch (Throwable $e) {
            error_log('[demo_cleanup] ' . $e->getMessage());
        }
    }
}

$pageTitle = 'PT. Food Station — Dashboard';
$assetBase = '';
?>
<?php include 'includes/header.php'; ?>
<body class="app-shell app-frame min-h-screen">
<script>
  // Terapkan class 'light' ke body sebelum konten render (anti-flash lapis 2)
  (function(){
    if (localStorage.getItem('fs_theme') === 'light') {
      document.body.classList.add('light');
    }
  })();
</script>

<?php include 'includes/navbar.php'; ?>

<div class="app-body flex h-[calc(100vh-65px)]">
  <?php include 'includes/sidebar.php'; ?>

  <!-- Main Content -->
  <main class="flex-1 overflow-y-auto p-4 sm:p-6 md:p-8">
    <div class="max-w-7xl mx-auto">
      <?php
      switch ($page) {
        case 'home':          include 'pages/home.php';   break;
        case 'gudang':        include 'pages/gudang.php'; break;
        case 'toko':          include 'pages/toko.php';   break;
        case 'kantin_gudang': $_GET['sub'] = 'gudang'; include 'pages/kantin.php'; break;
        case 'kantin_toko':   $_GET['sub'] = 'toko';   include 'pages/kantin.php'; break;
        case 'penyewa':       include 'pages/penyewa.php'; break;
        case 'tagihan':       include 'pages/tagihan.php'; break;
        case 'pengajuan':     include 'pages/pengajuan.php'; break;
        case 'pesan':         include 'pages/pesan.php'; break;
        case 'rekening':      include 'pages/rekening.php'; break;
        case 'pengaturan':    include 'pages/pengaturan.php'; break;
        case 'profil':        include 'pages/profil.php';    break;
        case 'scan_meter':    include 'pages/scan_meter.php'; break;
      }
      ?>
    </div>
  </main>
</div>

<!-- Toast Container (rendered by JS) -->
<div id="toastContainer" class="toast-container"></div>

<script src="assets/js/app.js?v=<?= substr((string) @md5_file(__DIR__ . '/assets/js/app.js'), 0, 10) ?>"></script>
<?php require_once 'includes/flash.php'; flash_render(); ?>
</body>
</html>
