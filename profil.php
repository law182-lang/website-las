<?php
include 'config.php';

// Cek jika user sudah login
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'user') {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$username = $_SESSION['username'];
$error_msg = '';
$success_msg = '';

// Proses Update Data Diri
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_profile'])) {
    try {
        verify_csrf();
        $nama_lengkap = sanitize($conn, $_POST['nama_lengkap'] ?? '');
        $email = sanitize($conn, $_POST['email'] ?? '');
        $alamat = sanitize($conn, $_POST['alamat'] ?? '');
        $no_hp = sanitize($conn, $_POST['no_hp'] ?? '');

        $stmt_update = $conn->prepare("UPDATE users SET nama_lengkap = ?, email = ?, alamat = ?, no_hp = ? WHERE id_user = ?");
        $stmt_update->bind_param("ssssi", $nama_lengkap, $email, $alamat, $no_hp, $user_id);
        
        if ($stmt_update->execute()) {
            $success_msg = "Profil berhasil diperbarui.";
        } else {
            error_log('Update profile failed: ' . $stmt_update->error);
            $error_msg = "Terjadi kesalahan. Coba lagi.";
        }
        $stmt_update->close();
    } catch (Throwable $e) {
        error_log($e);
        $error_msg = 'Terjadi kesalahan. Coba lagi.';
    }
}

// Ambil data user
$stmt_user = $conn->prepare("SELECT nama_lengkap, email, alamat, no_hp FROM users WHERE id_user = ?");
$stmt_user->bind_param("i", $user_id);
$stmt_user->execute();
$user = $stmt_user->get_result()->fetch_assoc();
$stmt_user->close();

// Ambil data pesanan user
$pesanan_list = [];
$stmt_pesanan = $conn->prepare("
    SELECT p.*, j.nama_jasa 
    FROM pesanan p
    JOIN jasa j ON p.id_jasa = j.id_jasa
    WHERE p.id_user = ?
    ORDER BY p.tanggal_pesan DESC
");
$stmt_pesanan->bind_param("i", $user_id);
$stmt_pesanan->execute();
$result_pesanan = $stmt_pesanan->get_result();
while ($row = $result_pesanan->fetch_assoc()) {
    $pesanan_list[] = $row;
}
$stmt_pesanan->close();
$conn->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil & Pesanan Saya - Jasa Las</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">\r\n</head>
<body>

    <header class="site-header">
        <div class="container header-inner">
            <a href="index.php" class="brand">Jasa Las <span>Hoyong Jaya</span></a>
            <nav class="main-nav">
                <a href="index.php?view=profil" class="nav-link">Profil</a>
                <a href="index.php?view=produk" class="nav-link">Produk</a>
                <a href="index.php?view=pesanan" class="nav-link">Pesanan</a>
            </nav>
            <div class="top-actions">
                <span class="welcome-user">Hi, <?php echo htmlspecialchars($username); ?>!</span>
                <form action="logout.php" method="POST" style="display:inline-block; margin:0;">
                    <?php echo csrf_input(); ?>
                    <button type="submit" class="btn ghost small">Logout</button>
                </form>
            </div>
        </div>
    </header>

    <main>
        <div class="container">
            <h1 class="section-title">Profil</h1>

            <?php if(!empty($error_msg)): ?>
                <div class="toast error"><?php echo e($error_msg); ?></div>
            <?php endif; ?>
            <?php if(!empty($success_msg)): ?>
                <div class="toast success"><?php echo $success_msg; ?></div>
            <?php endif; ?>

            <div class="profile-layout">
                <!-- Kolom Kiri: Data Diri -->
                <div class="profile-form card-like">
                    <h3>Data Diri</h3>
                    <form action="profil.php" method="POST">
                        <?php echo csrf_input(); ?>
                        <input type="hidden" name="update_profile" value="1">
                        <div class="form-row">
                            <label for="username">Username</label>
                            <input type="text" id="username" value="<?php echo htmlspecialchars($username); ?>" disabled>
                            <small class="muted">Username tidak dapat diubah.</small>
                        </div>
                        <div class="form-row">
                            <label for="nama_lengkap">Nama Lengkap</label>
                            <input type="text" id="nama_lengkap" name="nama_lengkap" value="<?php echo htmlspecialchars($user['nama_lengkap']); ?>" required>
                        </div>
                        <div class="form-row">
                            <label for="email">Email</label>
                            <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($user['email']); ?>" required>
                        </div>
                        <div class="form-row">
                            <label for="no_hp">No. Telepon</label>
                            <input type="tel" id="no_hp" name="no_hp" value="<?php echo htmlspecialchars($user['no_hp']); ?>">
                        </div>
                        <div class="form-row">
                            <label for="alamat">Alamat</label>
                            <textarea id="alamat" name="alamat" rows="3"><?php echo htmlspecialchars($user['alamat']); ?></textarea>
                        </div>
                        <button type="submit" class="btn primary">Update Profil</button>
                    </form>
                </div>

                <!-- Kolom Kanan: Status Penanganan Jasa -->
                <div id="pesanan" class="profile-orders card-like" style="scroll-margin-top: 90px;">
                    <h3>Status Penanganan Jasa</h3>
                    <?php if (empty($pesanan_list)): ?>
                        <p>Anda belum memiliki pesanan aktif.</p>
                        <a href="index.php" class="btn primary">Lihat Jasa</a>
                    <?php else: ?>
                        <?php foreach ($pesanan_list as $pesanan): ?>
                        <div class="order-status-item">
                            <div class="order-header">
                                <div>
                                    <span class="order-jasa"><?php echo htmlspecialchars($pesanan['nama_jasa']); ?></span>
                                    <span class="order-date">ID: #<?php echo $pesanan['id_pesanan']; ?> | Tgl: <?php echo date('d M Y', strtotime($pesanan['tanggal_pesan'])); ?></span>
                                </div>
                                <span class="order-status <?php echo strtolower(str_replace(' ', '-', $pesanan['status_pesanan'])); ?>">
                                    <?php echo htmlspecialchars($pesanan['status_pesanan']); ?>
                                </span>
                            </div>
                            <p class="order-total">Total: Rp <?php echo number_format($pesanan['total_harga'], 0, ',', '.'); ?></p>
                            
                            <?php if($pesanan['status_pesanan'] == 'Menunggu DP'): ?>
                                <p class="muted">Silakan lakukan pembayaran DP dan upload bukti di halaman checkout.</p>
                                <a href="checkout.php?order_id=<?php echo $pesanan['id_pesanan']; ?>" class="btn primary small">Upload Bukti DP</a>
                            <?php elseif($pesanan['status_pesanan'] == 'Dalam Proses' || $pesanan['status_pesanan'] == 'Selesai'): ?>
                                <label>Progress Pengerjaan (<?php echo $pesanan['progress']; ?>%)</label>
                                <div class="progress-bar-container">
                                    <div class="progress-bar-fill" style="width: <?php echo $pesanan['progress']; ?>%;"></div>
                                </div>
                                <!-- Estimasi Kalender (Placeholder) -->
                                <p class="muted small">Estimasi selesai: 3-5 hari kerja.</p>
                                
                                <?php if($pesanan['status_pesanan'] == 'Selesai' && $pesanan['progress'] == 100): ?>
                                     <p class="success-text">Pesanan Selesai! Silakan lakukan pelunasan.</p>
                                     <a href="generate_invoice.php?order_id=<?php echo $pesanan['id_pesanan']; ?>" class="btn ghost small" target="_blank">Download Invoice Pelunasan (PDF)</a>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>

    <footer>
        <div class="container">
            Bengkel Las &copy; <?php echo date('Y'); ?>. All rights reserved.
        </div>
    </footer>

    <?php include 'partials/chat_widget.php'; ?>

</body>
</html>

