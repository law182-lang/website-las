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
$pesanan = null;


// File upload directory
$upload_dir = "uploads/bukti_dp/";
if (!is_dir($upload_dir)) {
    // 0755 lebih aman daripada 0777
    mkdir($upload_dir, 0755, true);
}

// Proses 1: Buat pesanan baru dari detail_produk.php
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['id_jasa'])) {
    try {
        verify_csrf();
    $id_jasa = intval($_POST['id_jasa']);
    $panjang = isset($_POST['panjang']) ? floatval($_POST['panjang']) : 0;
    $lebar = isset($_POST['lebar']) && $_POST['lebar'] !== '' ? floatval($_POST['lebar']) : 0;
    $tinggi = isset($_POST['tinggi']) && $_POST['tinggi'] !== '' ? floatval($_POST['tinggi']) : 0;
    $id_material = isset($_POST['id_material']) ? intval($_POST['id_material']) : 0;
    $jumlah = isset($_POST['jumlah']) && $_POST['jumlah'] !== '' ? intval($_POST['jumlah']) : 0;

    // Ambil data jasa
    $stmt_jasa = $conn->prepare("SELECT nama_jasa, harga_per_meter, unit_price, pricing_type FROM jasa WHERE id_jasa = ?");
    $stmt_jasa->bind_param("i", $id_jasa);
    $stmt_jasa->execute();
    $jasa = $stmt_jasa->get_result()->fetch_assoc();
    $stmt_jasa->close();

    if ($jasa) {
        $base_unit = isset($jasa['unit_price']) ? (float)$jasa['unit_price'] : 0;
        $harga_unit_valid = $base_unit > 0 ? $base_unit : 0;
        $isPerUnit = (isset($jasa['pricing_type']) && $jasa['pricing_type'] === 'per_unit');

        $material_price = 0;
        $material_name = '';
        if (!$isPerUnit && $id_material > 0) {
            $stmtMat = $conn->prepare("SELECT material, price_per_m2 FROM material_prices WHERE id_material = ?");
            if ($stmtMat) {
                $stmtMat->bind_param("i", $id_material);
                $stmtMat->execute();
                $resMat = $stmtMat->get_result()->fetch_assoc();
                if ($resMat) {
                    $material_name = $resMat['material'];
                    $material_price = (float)$resMat['price_per_m2'];
                }
                $stmtMat->close();
            }
        }

        if ($isPerUnit) {
            $qty = max(0, (int)$jumlah);
            $harga_snapshot = $harga_unit_valid;
            $total_harga = $qty * $harga_snapshot;
            // Untuk pesanan per unit, nolkan dimensi agar tidak membingungkan
            $panjang = 0; $lebar = 0; $tinggi = 0;
            $jumlah = $qty;
        } else {
            // Gunakan harga per m2 sesuai material, default ke Besi bila tidak valid
            $base = $material_price > 0 ? $material_price : 0;
            $harga_snapshot = $base;
            // Wajib P dan L > 0
            $luas = ($panjang > 0 && $lebar > 0) ? ($panjang * $lebar) : 0;
            $total_harga = $luas * $base;
            $jumlah = 0;
        }

        // Masukkan pesanan baru ke DB
        $sql_insert = "INSERT INTO pesanan (id_user, id_jasa, id_material, panjang, lebar, tinggi, jumlah, harga_per_meter_saat_ini, total_harga, status_pesanan) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Menunggu DP')";
        $stmt_insert = $conn->prepare($sql_insert);
        $id_material_param = $isPerUnit ? null : ($id_material > 0 ? $id_material : null);
        $stmt_insert->bind_param("iiidddidd", $user_id, $id_jasa, $id_material_param, $panjang, $lebar, $tinggi, $jumlah, $harga_snapshot, $total_harga);
        
        if ($stmt_insert->execute()) {
            $order_id = $stmt_insert->insert_id; // Dapatkan ID pesanan baru
            $stmt_insert->close();
            header("Location: checkout.php?order_id=" . $order_id); // Redirect ke halaman upload
            exit;
        } else {
            error_log('Create order failed: ' . $stmt_insert->error);
            $error_msg = "Terjadi kesalahan. Coba lagi.";
        }
    }
    } catch (Throwable $e) {
        error_log($e);
        $error_msg = 'Terjadi kesalahan. Coba lagi.';
    }
} 
// Proses 2: Upload bukti DP untuk pesanan yang ada
elseif ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['order_id']) && isset($_FILES['bukti_dp'])) {
    try {
        verify_csrf();
    $order_id = intval($_POST['order_id']);

    // Validasi file
    if ($_FILES['bukti_dp']['error'] == UPLOAD_ERR_OK) {
        // Batas ukuran 5MB
        if ($_FILES['bukti_dp']['size'] > (5 * 1024 * 1024)) {
            $error_msg = "Maaf, file terlalu besar (Maks 5MB).";
        } else {
            $tmp = $_FILES['bukti_dp']['tmp_name'];
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($tmp);
            $allow = [
                'image/jpeg' => 'jpg',
                'image/png'  => 'png',
                'application/pdf' => 'pdf',
            ];
            if (!isset($allow[$mime])) {
                $error_msg = 'Tipe file tidak diizinkan.';
            } else {
                $ext = $allow[$mime];
                $file_name = bin2hex(random_bytes(16)) . '.' . $ext;
                $target_file = rtrim($upload_dir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $file_name;
                if (move_uploaded_file($tmp, $target_file)) {
                    // Update database
                    $stmt_upload = $conn->prepare("UPDATE pesanan SET bukti_dp = ?, status_pesanan = 'Menunggu Verifikasi' WHERE id_pesanan = ? AND id_user = ?");
                    $stmt_upload->bind_param("sii", $file_name, $order_id, $user_id);
                    if ($stmt_upload->execute()) {
                        $stmt_upload->close();
                        header("Location: index.php?view=pesanan"); // Redirect ke daftar pesanan
                        exit;
                    } else {
                        error_log('Upload proof update failed: ' . $stmt_upload->error);
                        $error_msg = "Terjadi kesalahan. Coba lagi.";
                    }
                } else {
                    $error_msg = "Gagal meng-upload file.";
                }
            }
        }
    } else {
        $error_msg = "Terjadi kesalahan saat upload file.";
    }
    } catch (Throwable $e) {
        error_log($e);
        $error_msg = 'Terjadi kesalahan. Coba lagi.';
    }
} 
// Proses 3: Tampilkan halaman checkout/upload
elseif (isset($_GET['order_id'])) {
    $order_id = intval($_GET['order_id']);
    // Ambil data pesanan + pricing_type untuk mengetahui mode per-unit/m2
    $stmt_order = $conn->prepare("
        SELECT p.*, j.nama_jasa, j.pricing_type, j.harga_per_meter, j.unit_price, mp.material AS material_name, mp.price_per_m2 AS material_price
        FROM pesanan p
        JOIN jasa j ON p.id_jasa = j.id_jasa
        LEFT JOIN material_prices mp ON p.id_material = mp.id_material
        WHERE p.id_pesanan = ? AND p.id_user = ?
    ");
    $stmt_order->bind_param("ii", $order_id, $user_id);
    $stmt_order->execute();
    $pesanan = $stmt_order->get_result()->fetch_assoc();
    $stmt_order->close();

    if (!$pesanan || $pesanan['status_pesanan'] != 'Menunggu DP') {
        // Jika pesanan tidak ditemukan atau status bukan 'Menunggu DP'
        header("Location: profil.php");
        exit;
    }
} 
// Jika tidak ada aksi yang valid
else {
    header("Location: index.php");
    exit;
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout & Pembayaran DP</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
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
            <?php if ($pesanan): ?>
            <?php
                $is_per_unit_invoice = (isset($pesanan['pricing_type']) && $pesanan['pricing_type'] === 'per_unit');
                $base_unit_invoice = isset($pesanan['unit_price']) ? (float)$pesanan['unit_price'] : 0;
                $base_meter_invoice = isset($pesanan['material_price']) ? (float)$pesanan['material_price'] : 0;
                $snapshot_price = isset($pesanan['harga_per_meter_saat_ini']) ? (float)$pesanan['harga_per_meter_saat_ini'] : 0;
                $harga_dasar_invoice = $is_per_unit_invoice
                    ? ($snapshot_price > 0 ? $snapshot_price : $base_unit_invoice)
                    : ($snapshot_price > 0 ? $snapshot_price : $base_meter_invoice);
                $label_dasar_invoice = $is_per_unit_invoice ? '/unit' : '/m&sup2;';
                $selected_material_name = $pesanan['material_name'] ?? '';
            ?>
            <h1 class="section-title">Pembayaran DP (50%)</h1>
            <p>Silakan lakukan pembayaran DP untuk pesanan Anda agar dapat segera kami proses.</p>

            <div class="checkout-layout">
                <!-- Kolom Kiri: Detail Invoice DP -->
                <div class="checkout-invoice card-like">
                    <h3>Invoice Pesanan #<?php echo $pesanan['id_pesanan']; ?></h3>
                    <div class="line">
                        <span>Jasa:</span>
                        <strong><?php echo htmlspecialchars($pesanan['nama_jasa']); ?></strong>
                    </div>
                    <div class="line">
                        <span>Jenis Harga:</span>
                        <strong><?php echo $is_per_unit_invoice ? 'Per Unit' : 'Per m&sup2;'; ?></strong>
                    </div>
                    <div class="line">
                        <span>Harga Dasar:</span>
                        <strong>Rp <?php echo number_format($harga_dasar_invoice, 0, ',', '.'); ?> <span><?php echo $label_dasar_invoice; ?></span></strong>
                    </div>
                    <?php if ($is_per_unit_invoice): ?>
                    <div class="line">
                        <span>Jumlah:</span>
                        <strong><?php echo ($pesanan['jumlah'] ? (int)$pesanan['jumlah'] : 0); ?> unit</strong>
                    </div>
                    <?php else: ?>
                    <div class="line">
                        <span>Dimensi:</span>
                        <strong>
                            P: <?php echo $pesanan['panjang']; ?>m
                            <?php if($pesanan['lebar'] > 0) echo "| L: " . $pesanan['lebar'] . "m"; ?>
                            <?php if($pesanan['tinggi'] > 0) echo "| T: " . $pesanan['tinggi'] . "m"; ?>
                        </strong>
                    </div>
                    <div class="line">
                        <span>Material:</span>
                        <strong><?php echo $selected_material_name ? htmlspecialchars($selected_material_name) : '-'; ?></strong>
                    </div>
                    <?php endif; ?>
                    <hr>
                    <div class="line total-line">
                        <span>Total Harga:</span>
                        <strong>Rp <?php echo number_format($pesanan['total_harga'], 0, ',', '.'); ?></strong>
                    </div>
                    <div class="line total-line dp-line">
                        <span>DP (50%) Dibayar:</span>
                        <strong>Rp <?php echo number_format($pesanan['total_harga'] * 0.5, 0, ',', '.'); ?></strong>
                    </div>
                </div>

                <!-- Kolom Kanan: Instruksi & Upload -->
                <div class="checkout-payment card-like">
                    <h3>Instruksi Pembayaran</h3>
                    <p>Silakan transfer sejumlah <strong>Rp <?php echo number_format($pesanan['total_harga'] * 0.5, 0, ',', '.'); ?></strong> ke salah satu rekening berikut:</p>
                    <ul>
                        <li><strong>Bank BCA:</strong> 1234567890 (A/N Bengkel Las Modern)</li>
                        <li><strong>Dana:</strong> 08996238404 (A/N Admin Jasa Las)</li>
                    </ul>
                    <hr>
                    <h3>Upload Bukti Pembayaran</h3>
                    <p>Setelah melakukan transfer, silakan unggah bukti pembayaran Anda di sini.</p>

                    <?php if(!empty($error_msg)): ?>
                        <div class="toast error"><?php echo $error_msg; ?></div>
                    <?php endif; ?>

                    <form action="checkout.php" method="POST" enctype="multipart/form-data">
                        <?php echo csrf_input(); ?>
                        <input type="hidden" name="order_id" value="<?php echo $pesanan['id_pesanan']; ?>">
                        <div class="form-row">
                            <label for="bukti_dp">File Bukti (JPG, PNG, PDF - Maks 5MB)</label>
                            <input type="file" id="bukti_dp" name="bukti_dp" accept=".jpg,.jpeg,.png,.pdf" required>
                        </div>
                        <button type="submit" class="btn primary full-width">Konfirmasi Pembayaran</button>
                    </form>
                </div>
            </div>
            <?php elseif (!empty($error_msg)): ?>
                 <div class="toast error"><?php echo $error_msg; ?></div>
                 <a href="index.php" class="btn ghost">Kembali ke Produk</a>
            <?php endif; ?>
        </div>
    </main>

    <?php include 'partials/chat_widget.php'; ?>
</body>
</html>


