<?php
// rev 2026-12-18c: unggah ulang penuh
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['tenant_logged_in']) || $_SESSION['tenant_logged_in'] !== true) {
    header('Location: index.php');
    exit;
}
