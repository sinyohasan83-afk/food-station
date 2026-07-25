<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once 'includes/flash.php';

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: index.php');
    exit;
}

$redirectTo = 'dashboard.php?page=profil';
$myId = (int)($_SESSION['user_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $myId <= 0) {
    header('Location: ' . $redirectTo);
    exit;
}

require_once 'includes/db.php';
if (!$pdo) {
    flash_redirect($redirectTo, 'error', 'Koneksi database gagal.');
}

$section = $_POST['section'] ?? '';

if ($section === 'data') {
    $nama     = trim($_POST['nama'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $username = trim($_POST['username'] ?? '');

    if ($nama === '' || $email === '' || $username === '') {
        flash_redirect($redirectTo, 'error', 'Nama, email, dan username wajib diisi.');
    }
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
        flash_redirect($redirectTo, 'error', 'Username hanya boleh berisi huruf, angka, dan garis bawah.');
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        flash_redirect($redirectTo, 'error', 'Format email tidak valid.');
    }

    try {
        $chk = $pdo->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
        $chk->execute([$username, $myId]);
        if ($chk->fetch()) {
            flash_redirect($redirectTo, 'error', 'Username sudah dipakai akun admin/staff lain.');
        }
        $chk2 = $pdo->prepare("SELECT id FROM tenant_accounts WHERE username = ?");
        $chk2->execute([$username]);
        if ($chk2->fetch()) {
            flash_redirect($redirectTo, 'error', 'Username sudah dipakai akun penyewa.');
        }

        $stmt = $pdo->prepare("UPDATE users SET nama=?, email=?, username=? WHERE id=?");
        $stmt->execute([$nama, $email, $username, $myId]);

        $_SESSION['username']   = $nama;
        $_SESSION['user_email'] = $email;

        flash_redirect($redirectTo, 'success', 'Data diri berhasil diperbarui.');
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            flash_redirect($redirectTo, 'error', 'Username atau email sudah dipakai.');
        }
        flash_redirect($redirectTo, 'error', 'Terjadi kesalahan sistem saat menyimpan data.');
    }
} elseif ($section === 'password') {
    $passwordLama        = $_POST['password_lama'] ?? '';
    $passwordBaru        = $_POST['password_baru'] ?? '';
    $passwordKonfirmasi  = $_POST['password_konfirmasi'] ?? '';

    if ($passwordLama === '' || $passwordBaru === '' || $passwordKonfirmasi === '') {
        flash_redirect($redirectTo, 'error', 'Semua kolom password wajib diisi.');
    }
    if (strlen($passwordBaru) < 6) {
        flash_redirect($redirectTo, 'error', 'Password baru minimal 6 karakter.');
    }
    if ($passwordBaru !== $passwordKonfirmasi) {
        flash_redirect($redirectTo, 'error', 'Konfirmasi password baru tidak cocok.');
    }

    try {
        $stmt = $pdo->prepare("SELECT password FROM users WHERE id = ?");
        $stmt->execute([$myId]);
        $row = $stmt->fetch();

        if (!$row || !password_verify($passwordLama, $row['password'])) {
            flash_redirect($redirectTo, 'error', 'Password saat ini salah.');
        }

        $upd = $pdo->prepare("UPDATE users SET password=? WHERE id=?");
        $upd->execute([password_hash($passwordBaru, PASSWORD_DEFAULT), $myId]);

        flash_redirect($redirectTo, 'success', 'Password berhasil diubah.');
    } catch (PDOException $e) {
        flash_redirect($redirectTo, 'error', 'Terjadi kesalahan sistem saat mengubah password.');
    }
} else {
    header('Location: ' . $redirectTo);
    exit;
}
