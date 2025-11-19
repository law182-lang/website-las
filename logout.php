<?php
include 'config.php';

require_post();
verify_csrf();

// Hapus semua variabel session
$_SESSION = [];

// Hancurkan session
if (session_status() === PHP_SESSION_ACTIVE) {
    session_destroy();
}

// Redirect ke halaman login atau landing
header("Location: landing.php");
exit;
?>
