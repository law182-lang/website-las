<?php
include 'config.php';
$error_msg = '';

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    try {
        verify_csrf();

        // Rate limiting sederhana berbasis sesi
        $now = time();
        $attempts = $_SESSION['login_attempts'] ?? 0;
        $lock_until = $_SESSION['login_lock_until'] ?? 0;
        if ($lock_until && $now < $lock_until) {
            $error_msg = 'Terlalu banyak percobaan. Coba lagi nanti.';
        } else {
            $username = sanitize($conn, $_POST['username'] ?? '');
            $password = trim($_POST['password'] ?? ''); // jangan sanitize password

            $sql = "SELECT id_user, username, password, role FROM users WHERE username = ?";
            $stmt = $conn->prepare($sql);
            if (!$stmt) { throw new RuntimeException('Prepare failed: ' . $conn->error); }
            $stmt->bind_param("s", $username);
            $stmt->execute();
            $result = $stmt->get_result();

            $valid = false;
            if ($result && $result->num_rows === 1) {
                $row = $result->fetch_assoc();
                $valid = password_verify($password, $row['password']);
            }

            if ($valid) {
                // Reset limiter dan buat sesi baru aman
                $_SESSION['login_attempts'] = 0;
                $_SESSION['login_lock_until'] = 0;
                session_regenerate_id(true);

                $_SESSION['user_id'] = $row['id_user'];
                $_SESSION['username'] = $row['username'];
                $_SESSION['role'] = $row['role'];

                if ($row['role'] === 'admin') {
                    header("Location: admin.php");
                } else {
                    header("Location: index.php");
                }
                exit;
            } else {
                // Gagal login: tambah attempt, kunci bila melampaui batas
                $attempts = ($attempts + 1);
                $_SESSION['login_attempts'] = $attempts;
                if ($attempts >= 5) {
                    // kunci 5 menit
                    $_SESSION['login_lock_until'] = $now + (5 * 60);
                }
                // Jedanya kecil untuk throttle
                usleep(300000); // 300ms
                $error_msg = 'Username atau password salah.';
            }
            $stmt && $stmt->close();
        }
    } catch (Throwable $e) {
        error_log($e);
        $error_msg = 'Terjadi kesalahan. Coba lagi.';
    }
}
$conn->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Jasa Las</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body>

    <div class="auth-page">
        <div class="auth-card">
            <h3>Login Akun</h3>
            <p class="muted">Selamat datang kembali! Silakan masukkan detail Anda.</p>
            
            <?php if(!empty($error_msg)): ?>
                <div class="toast error"><?php echo e($error_msg); ?></div>
            <?php endif; ?>

            <form action="login.php" method="POST">
                <?php echo csrf_input(); ?>
                <div class="form-row">
                    <label for="username">Username</label>
                    <input type="text" id="username" name="username" placeholder="Masukkan username Anda" required>
                </div>
                <div class="form-row">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" placeholder="Masukkan password" required>
                </div>
                <button type="submit" class="btn primary full-width">Login</button>
            </form>
            <p class="center muted">Belum punya akun? <a href="register.php" class="link-like">Daftar di sini</a></p>
        </div>
    </div>

</body>
</html>
