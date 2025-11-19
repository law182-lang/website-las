<?php
include 'config.php';

// Cek jika user sudah login
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'user') {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$username = $_SESSION['username'];

// Tentukan tampilan (produk | profil | pesanan) tetap di index.php
$view = isset($_GET['view']) ? strtolower(trim($_GET['view'])) : 'produk';
if (!in_array($view, ['produk','profil','pesanan'], true)) { $view = 'produk'; }

// Rentang harga material (dipakai untuk tampilan per meter)
$material_min_price = null;
$material_max_price = null;

// Tentukan admin default (dinamis, tidak hardcode 1)
$adminDefaultId = 1;
$stmtAdmin = $conn->prepare("SELECT id_user FROM users WHERE role='admin' ORDER BY id_user ASC LIMIT 1");
if ($stmtAdmin) {
    $stmtAdmin->execute();
    $stmtAdmin->bind_result($aid);
    if ($stmtAdmin->fetch()) { $adminDefaultId = (int)$aid; }
    $stmtAdmin->close();
}

// Data untuk masing-masing tampilan
// Produk: ambil daftar jasa
if ($view === 'produk') {
    $search_query = "";
    $jasa_list = [];
    if (isset($_GET['search'])) {
        $search = sanitize($conn, $_GET['search']);
        $search_query = " WHERE nama_jasa LIKE ? OR deskripsi LIKE ?";
        $like_search = "%" . $search . "%";
        $stmt = $conn->prepare("SELECT * FROM jasa" . $search_query);
        $stmt->bind_param("ss", $like_search, $like_search);
    } else {
        $stmt = $conn->prepare("SELECT * FROM jasa");
    }
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) { $jasa_list[] = $row; }
    $stmt->close();

    // Ambil rentang harga material (fallback ke default jika tabel kosong)
    $stmtRange = $conn->prepare("SELECT MIN(price_per_m2) AS min_price, MAX(price_per_m2) AS max_price FROM material_prices");
    if ($stmtRange) {
        $stmtRange->execute();
        $stmtRange->bind_result($minPrice, $maxPrice);
        if ($stmtRange->fetch()) {
            $material_min_price = $minPrice !== null ? (float)$minPrice : null;
            $material_max_price = $maxPrice !== null ? (float)$maxPrice : null;
        }
        $stmtRange->close();
    }
    if ($material_min_price === null || $material_max_price === null) {
        $defaults = [165000, 150000, 140000, 155000];
        $material_min_price = min($defaults);
        $material_max_price = max($defaults);
    }
}

// Profil/Pesanan: ambil data user dan pesanan (+handle update profil)
if ($view !== 'produk') {
    $error_msg = '';
    $success_msg = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
        try {
            verify_csrf();
            $nama_lengkap = sanitize($conn, $_POST['nama_lengkap'] ?? '');
            $email = sanitize($conn, $_POST['email'] ?? '');
            $alamat = sanitize($conn, $_POST['alamat'] ?? '');
            $no_hp = sanitize($conn, $_POST['no_hp'] ?? '');

            $stmt_update = $conn->prepare("UPDATE users SET nama_lengkap = ?, email = ?, alamat = ?, no_hp = ? WHERE id_user = ?");
            $stmt_update->bind_param("ssssi", $nama_lengkap, $email, $alamat, $no_hp, $user_id);
            if ($stmt_update->execute()) { $success_msg = "Profil berhasil diperbarui."; }
            else { error_log('Update profile (index) failed: ' . $stmt_update->error); $error_msg = "Terjadi kesalahan. Coba lagi."; }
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
    $stmt_pesanan = $conn->prepare(
        "SELECT p.*, j.nama_jasa FROM pesanan p JOIN jasa j ON p.id_jasa = j.id_jasa WHERE p.id_user = ? ORDER BY p.tanggal_pesan DESC"
    );
    $stmt_pesanan->bind_param("i", $user_id);
    $stmt_pesanan->execute();
    $result_pesanan = $stmt_pesanan->get_result();
    while ($row = $result_pesanan->fetch_assoc()) { $pesanan_list[] = $row; }
    $stmt_pesanan->close();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Jasa Las</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body>

    <header class="site-header">
        <div class="container header-inner">
            <a href="index.php" class="brand">Jasa Las <span>Hoyong Jaya</span></a>
            
            <nav class="main-nav">
                <a href="index.php?view=profil" class="nav-link <?php echo $view==='profil'?'active':''; ?>">Profil</a>
                <a href="index.php?view=produk" class="nav-link <?php echo $view==='produk'?'active':''; ?>">Produk</a>
                <a href="index.php?view=pesanan" class="nav-link <?php echo $view==='pesanan'?'active':''; ?>">Pesanan</a>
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
            <?php if ($view === 'produk'): ?>
                <!-- Search Bar -->
                <div class="search-bar-wrap">
                    <form action="index.php" method="GET" class="search-wrap">
                        <input type="hidden" name="view" value="produk">
                        <input type="search" name="search" placeholder="Cari jasa las (e.g., Kanopi)" value="<?php echo isset($_GET['search']) ? htmlspecialchars($_GET['search']) : ''; ?>">
                        <button type="submit" class="btn primary">Cari</button>
                    </form>
                </div>

                <!-- Grid listings -->
                <h2 class="section-title">Daftar Jasa Kami</h2>
                <div class="grid content-stack">
                    <?php if (empty($jasa_list)): ?>
                        <p>Tidak ada jasa yang ditemukan.</p>
                    <?php else: ?>
                        <?php foreach ($jasa_list as $jasa): ?>
                        <div class="card">
                            <img src="https://placehold.co/300x200/eee/333?text=<?php echo htmlspecialchars($jasa['nama_jasa']); ?>" alt="<?php echo htmlspecialchars($jasa['nama_jasa']); ?>">
                            <div class="info">
                                <div class="title"><?php echo htmlspecialchars($jasa['nama_jasa']); ?></div>
                                <div class="meta"><?php echo htmlspecialchars($jasa['deskripsi']); ?></div>
                                <?php
                                    $harga_meter = (float)($jasa['harga_per_meter'] ?? 0);
                                    $harga_unit = (float)($jasa['unit_price'] ?? 0);
                                    $is_per_unit = ($harga_meter <= 0 && $harga_unit > 0);
                                    $label = $is_per_unit ? '/unit' : '/meter';

                                    if ($is_per_unit) {
                                        $harga_display = 'Rp ' . number_format($harga_unit, 0, ',', '.') . ' <span>' . $label . '</span>';
                                    } else {
                                        $minPrice = $material_min_price;
                                        $maxPrice = $material_max_price;
                                        if ($minPrice !== null && $maxPrice !== null) {
                                            $harga_display = 'Rp ' . number_format($minPrice, 0, ',', '.');
                                            if ($maxPrice > $minPrice) {
                                                $harga_display .= ' - ' . number_format($maxPrice, 0, ',', '.');
                                            }
                                            $harga_display .= ' <span>' . $label . '</span>';
                                        } else {
                                            $harga_display = 'Rp ' . number_format($harga_meter, 0, ',', '.') . ' <span>' . $label . '</span>';
                                        }
                                    }
                                ?>
                                <div class="price"><?php echo $harga_display; ?></div>
                                <div class="card-actions">
                                    <a href="detail_produk.php?id=<?php echo $jasa['id_jasa']; ?>" class="btn primary small">Pesan Sekarang</a>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            <?php elseif ($view === 'profil'): ?>
                <div class="content-narrow content-stack">
                    <h1 class="section-title">Profil Saya</h1>
                    <?php if(!empty($error_msg)): ?><div class="toast error"><?php echo e($error_msg); ?></div><?php endif; ?>
                    <?php if(!empty($success_msg)): ?><div class="toast success"><?php echo $success_msg; ?></div><?php endif; ?>

                    <div class="profile-form card-like">
                        <h3>Data Diri</h3>
                        <form action="index.php?view=profil" method="POST">
                            <?php echo csrf_input(); ?>
                            <input type="hidden" name="update_profile" value="1">
                            <div class="form-row">
                                <label for="username">Username</label>
                                <input type="text" id="username" value="<?php echo htmlspecialchars($username); ?>" disabled>
                                <small class="muted">Username tidak dapat diubah.</small>
                            </div>
                            <div class="form-row">
                                <label for="nama_lengkap">Nama Lengkap</label>
                                <input type="text" id="nama_lengkap" name="nama_lengkap" value="<?php echo htmlspecialchars($user['nama_lengkap'] ?? ''); ?>" required>
                            </div>
                            <div class="form-row">
                                <label for="email">Email</label>
                                <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($user['email'] ?? ''); ?>" required>
                            </div>
                            <div class="form-row">
                                <label for="no_hp">No. Telepon</label>
                                <input type="tel" id="no_hp" name="no_hp" value="<?php echo htmlspecialchars($user['no_hp'] ?? ''); ?>">
                            </div>
                            <div class="form-row">
                                <label for="alamat">Alamat</label>
                                <textarea id="alamat" name="alamat" rows="3"><?php echo htmlspecialchars($user['alamat'] ?? ''); ?></textarea>
                            </div>
                            <button type="submit" class="btn primary">Update Profil</button>
                        </form>
                    </div>
                </div>
            <?php elseif ($view === 'pesanan'): ?>
                <div class="content-narrow content-stack">
                    <h1 class="section-title">Status Penanganan Jasa</h1>
                    <?php if (empty($pesanan_list)): ?>
                        <p>Anda belum memiliki pesanan aktif.</p>
                        <a href="index.php?view=produk" class="btn primary">Lihat Jasa</a>
                    <?php else: ?>
                        <?php foreach ($pesanan_list as $pesanan): ?>
                        <div class="order-status-item card-like">
                            <div class="order-header" style="display:flex; align-items:center; justify-content:space-between; gap:1rem;">
                                <div>
                                    <span class="order-jasa" style="font-weight:700; display:block;">
                                        <?php echo htmlspecialchars($pesanan['nama_jasa']); ?>
                                    </span>
                                    <span class="order-date" style="color:#64748b; font-size:14px;">ID: #<?php echo $pesanan['id_pesanan']; ?> | Tgl: <?php echo date('d M Y', strtotime($pesanan['tanggal_pesan'])); ?></span>
                                </div>
                                <span class="order-status <?php echo strtolower(str_replace(' ', '-', $pesanan['status_pesanan'])); ?>" style="font-weight:700; color:#0b5ed7; background:rgba(11,94,215,0.06); padding:4px 10px; border-radius:999px;">
                                    <?php echo htmlspecialchars($pesanan['status_pesanan']); ?>
                                </span>
                            </div>
                            <p class="order-total" style="margin:0.5rem 0 1rem;">Total: Rp <?php echo number_format($pesanan['total_harga'], 0, ',', '.'); ?></p>

                            <?php if($pesanan['status_pesanan'] == 'Menunggu DP'): ?>
                                <p class="muted">Silakan lakukan pembayaran DP dan upload bukti di halaman checkout.</p>
                                <a href="checkout.php?order_id=<?php echo $pesanan['id_pesanan']; ?>" class="btn primary small">Upload Bukti DP</a>
                            <?php elseif($pesanan['status_pesanan'] == 'Dalam Proses' || $pesanan['status_pesanan'] == 'Selesai'): ?>
                                <?php $prog = isset($pesanan['progress_percent']) ? (int)$pesanan['progress_percent'] : 0; ?>
                                <label>Progress Pengerjaan (<?php echo $prog; ?>%)</label>
                                <div class="progress-bar-container" style="height:10px; background:#e5e7eb; border-radius:999px; overflow:hidden;">
                                    <div class="progress-bar-fill" style="height:10px; width: <?php echo $prog; ?>%; background:#0b5ed7;"></div>
                                </div>
                                <p class="muted small">Estimasi selesai: 3-5 hari kerja.</p>

                                <?php if($pesanan['status_pesanan'] == 'Selesai' && $prog == 100): ?>
                                     <p class="success-text">Pesanan Selesai! Silakan lakukan pelunasan.</p>
                                     <a href="generate_invoice.php?order_id=<?php echo $pesanan['id_pesanan']; ?>" class="btn ghost small" target="_blank">Download Invoice Pelunasan (PDF)</a>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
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
