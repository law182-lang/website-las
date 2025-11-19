<?php
/*
File: config.php
Fungsi: Menghubungkan website dengan database MySQL.
*/

// Pengaturan Database
define('DB_HOST', 'localhost');
define('DB_USERNAME', 'root'); // Ganti dengan username database Anda
define('DB_PASSWORD', ''); // Ganti dengan password database Anda
define('DB_NAME', 'db_jasa_las'); // Ganti dengan nama database Anda

// Buat koneksi
$conn = @new mysqli(DB_HOST, DB_USERNAME, DB_PASSWORD, DB_NAME);

// Cek koneksi (hindari error leakage ke user)
if ($conn->connect_error) {
    error_log('DB connection failed: ' . $conn->connect_error);
    http_response_code(500);
    die('Terjadi kesalahan pada server. Coba lagi.');
}

// Hardening session cookie params sebelum session_start
if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (
        (isset($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) === 'on') ||
        (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') ||
        (isset($_SERVER['REQUEST_SCHEME']) && strtolower((string)$_SERVER['REQUEST_SCHEME']) === 'https')
    );

    if (PHP_VERSION_ID >= 70300) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax'
        ]);
    } else {
        // Fallback untuk PHP < 7.3
        ini_set('session.cookie_httponly', '1');
        ini_set('session.cookie_secure', $isHttps ? '1' : '0');
        // SameSite di versi lama tidak native; gunakan header manual saat perlu.
    }
    session_start();
}

// Helper: escape untuk output HTML
function e($s) {
    return htmlspecialchars((string)($s ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Fungsi helper untuk keamanan input (untuk teks umum, bukan password)
function sanitize($conn, $data) {
    return htmlspecialchars(mysqli_real_escape_string($conn, trim((string)$data)));
}

// CSRF helpers
function get_csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_input() {
    $token = get_csrf_token();
    return '<input type="hidden" name="csrf_token" value="' . e($token) . '">';
}

function verify_csrf() {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf_token'] ?? '';
        $valid = is_string($token) && isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
        if (!$valid) {
            http_response_code(403);
            die('Permintaan tidak valid.');
        }
        // Rotasi token setelah penggunaan
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
}

function require_post() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        header('Allow: POST');
        die('Metode tidak diizinkan.');
    }
}

?>
