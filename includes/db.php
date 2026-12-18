<?php
// rev 2026-12-18c: unggah ulang penuh
$configFile = __DIR__ . '/db.config.php';
if (!file_exists($configFile)) {
    die('Konfigurasi database tidak ditemukan. Salin includes/db.config.example.php menjadi includes/db.config.php lalu isi kredensialnya.');
}
require $configFile;

$dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
if (DB_PORT !== '') {
    $dsn .= ';port=' . DB_PORT;
}

try {
    $pdo = new PDO(
        $dsn,
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
} catch (PDOException $e) {
    $pdo = null;
}

// ---------------------------------------------------------------------------
// Validasi ulang sesi di setiap request: akun yang dinonaktifkan/dihapus langsung
// keluar, dan perubahan role oleh Superadmin langsung berlaku tanpa perlu login ulang.
// ---------------------------------------------------------------------------
if ($pdo && session_status() === PHP_SESSION_ACTIVE && !defined('FS_SESI_DICEK')) {
    define('FS_SESI_DICEK', true);
    $fsSesiValid = true;
    try {
        if (!empty($_SESSION['logged_in'])) {
            $fsCek = $pdo->prepare("SELECT role, is_active FROM users WHERE id = ?");
            $fsCek->execute([(int)($_SESSION['user_id'] ?? 0)]);
            $fsAkun = $fsCek->fetch();
            if (!$fsAkun || !(int)$fsAkun['is_active']) {
                $fsSesiValid = false;
            } else {
                $_SESSION['user_role'] = $fsAkun['role'];
            }
        } elseif (!empty($_SESSION['tenant_logged_in'])) {
            $fsCek = $pdo->prepare("SELECT status FROM tenant_accounts WHERE id = ?");
            $fsCek->execute([(int)($_SESSION['tenant_id'] ?? 0)]);
            $fsAkun = $fsCek->fetch();
            if (!$fsAkun || $fsAkun['status'] !== 'aktif') {
                $fsSesiValid = false;
            }
        }
    } catch (PDOException $e) {
        // Gangguan database sesaat tidak boleh membuat pengguna ter-logout
        error_log('[sesi] ' . $e->getMessage());
    }
    if (!$fsSesiValid) {
        $_SESSION = [];
        session_regenerate_id(true);
        if (!headers_sent()) {
            header('Location: index.php?nonaktif=1');
        } else {
            echo '<script>location.href = "index.php?nonaktif=1";</script>';
        }
        exit;
    }
    unset($fsSesiValid, $fsCek, $fsAkun);
}
