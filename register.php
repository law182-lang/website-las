<?php
include 'config.php';
$error_msg = '';
$success_msg = '';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    try {
        verify_csrf();

        $username = sanitize($conn, $_POST['username'] ?? '');
        $email = sanitize($conn, $_POST['email'] ?? '');
        $password = trim($_POST['password'] ?? ''); // jangan sanitize password
        $password_confirm = trim($_POST['password_confirm'] ?? '');
        $nama_lengkap = sanitize($conn, $_POST['nama_lengkap'] ?? '');
        $alamat = sanitize($conn, $_POST['alamat'] ?? '');
        $no_hp = sanitize($conn, $_POST['no_hp'] ?? '');

        // Validasi
        if ($password !== $password_confirm) {
            $error_msg = "Konfirmasi password tidak cocok.";
        } elseif (empty($username) || empty($email) || empty($password) || empty($nama_lengkap)) {
            $error_msg = "Username, Email, Password, dan Nama Lengkap wajib diisi.";
        } else {
            // Cek apakah username atau email sudah ada
            $sql_check = "SELECT id_user FROM users WHERE username = ? OR email = ?";
            $stmt_check = $conn->prepare($sql_check);
            if (!$stmt_check) { throw new RuntimeException('Prepare failed: ' . $conn->error); }
            $stmt_check->bind_param("ss", $username, $email);
            $stmt_check->execute();
            $result_check = $stmt_check->get_result();

            if ($result_check && $result_check->num_rows > 0) {
                $error_msg = "Username atau Email sudah terdaftar.";
            } else {
                // Hash password
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                
                // Insert ke database
                $sql_insert = "INSERT INTO users (username, email, password, nama_lengkap, alamat, no_hp, role) VALUES (?, ?, ?, ?, ?, ?, 'user')";
                $stmt_insert = $conn->prepare($sql_insert);
                if (!$stmt_insert) { throw new RuntimeException('Prepare failed: ' . $conn->error); }
                $stmt_insert->bind_param("ssssss", $username, $email, $hashed_password, $nama_lengkap, $alamat, $no_hp);

                if ($stmt_insert->execute()) {
                    $success_msg = "Registrasi berhasil! Silakan <a href='login.php'>login</a>.";
                } else {
                    error_log('Register failed: ' . $stmt_insert->error);
                    $error_msg = "Registrasi gagal. Silakan coba lagi.";
                }
                $stmt_insert->close();
            }
            $stmt_check->close();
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
    <title>Daftar Akun - Jasa Las</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body>

    <div class="auth-page">
        <div class="auth-card">
            <h3>Buat Akun Baru</h3>
            <p class="muted">Isi data di bawah untuk mendaftar.</p>
            
            <?php if(!empty($error_msg)): ?>
                <div class="toast error"><?php echo e($error_msg); ?></div>
            <?php endif; ?>
            <?php if(!empty($success_msg)): ?>
                <div class="toast success"><?php echo $success_msg; ?></div>
            <?php endif; ?>

            <form action="register.php" method="POST">
                <?php echo csrf_input(); ?>
                <div class="form-row">
                    <label for="username">Username</label>
                    <input type="text" id="username" name="username" required>
                </div>
                <div class="form-row">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" required>
                </div>
                <div class="form-row">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" required>
                </div>
                <div class="form-row">
                    <label for="password_confirm">Konfirmasi Password</label>
                    <input type="password" id="password_confirm" name="password_confirm" required>
                </div>
                <hr>
                <div class="form-row">
                    <label for="nama_lengkap">Nama Lengkap</label>
                    <input type="text" id="nama_lengkap" name="nama_lengkap" required>
                </div>
                 <div class="form-row">
                    <label for="alamat">Alamat</label>
                    <input type="text" id="alamat" name="alamat">
                </div>
                 <div class="form-row">
                    <label for="no_hp">No. Telepon</label>
                    <input type="tel" id="no_hp" name="no_hp">
                </div>
                <button type="submit" class="btn primary full-width">Daftar</button>
            </form>
            <p class="center muted">Sudah punya akun? <a href="login.php" class="link-like">Login di sini</a></p>
        </div>
    </div>

</body>
</html>
