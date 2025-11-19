<?php
include 'config.php';
// Cek jika user sudah login
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'user') {
    header("Location: login.php");
    exit;
}

// Ambil ID Jasa dari URL
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: index.php");
    exit;
}

$id_jasa = intval($_GET['id']);
$user_id = $_SESSION['user_id'];
$username = $_SESSION['username'] ?? '';

// Ambil detail jasa dari DB
$stmt = $conn->prepare("SELECT * FROM jasa WHERE id_jasa = ?");
$stmt->bind_param("i", $id_jasa);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows != 1) {
    // Jasa tidak ditemukan
    header("Location: index.php");
    exit;
}
$jasa = $result->fetch_assoc();

$harga_meter = 0; // Harga per m2 diambil dari tabel material_prices, bukan dari jasa
$harga_unit = isset($jasa['unit_price']) ? (float)$jasa['unit_price'] : 0;
$pricing_type = isset($jasa['pricing_type']) ? $jasa['pricing_type'] : '';
$pakai_unit = ($pricing_type === 'per_unit');
$harga_dasar = $pakai_unit ? $harga_unit : $harga_meter;
$harga_label = $pakai_unit ? '/unit' : '/m&sup2;';

// Ambil daftar harga material dari database (fallback ke default jika kosong)
$material_prices = [];
$stmt_mat = $conn->prepare("SELECT id_material, material, price_per_m2 FROM material_prices ORDER BY material ASC");
if ($stmt_mat) {
    $stmt_mat->execute();
    $res_mat = $stmt_mat->get_result();
    while ($row = $res_mat->fetch_assoc()) {
        $material_prices[] = [
            'id_material' => (int)$row['id_material'],
            'material' => $row['material'],
            'price_per_m2' => (float)$row['price_per_m2'],
        ];
    }
    $stmt_mat->close();
}
if (empty($material_prices)) {
    $defaults = [
        'Besi' => 165000,
        'Aluminium' => 150000,
        'Stainless' => 140000,
        'Baja Ringan' => 155000,
    ];
    foreach ($defaults as $name => $price) {
        $material_prices[] = [
            'id_material' => 0,
            'material' => $name,
            'price_per_m2' => $price,
        ];
    }
}
$harga_meter = !$pakai_unit && !empty($material_prices) ? (float)$material_prices[0]['price_per_m2'] : 0;
$harga_dasar = $pakai_unit ? $harga_unit : $harga_meter;
$stmt->close();
$conn->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Jasa - <?php echo htmlspecialchars($jasa['nama_jasa']); ?></title>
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
            <a href="index.php?view=produk" class="back-link">&larr; Kembali ke Produk</a>
            <h1 class="section-title">Pesan Jasa: <?php echo htmlspecialchars($jasa['nama_jasa']); ?></h1>

            <?php $is_per_unit = $pakai_unit; ?>
            <div class="detail-layout">
                <!-- Kolom Kiri: Form Input -->
                <div class="detail-form card-like">
                    <h3>Hitung Estimasi Biaya</h3>
                    <p>
                        <?php if ($is_per_unit): ?>
                            Masukkan jumlah yang ingin Anda pesan. Biaya dihitung per unit sesuai harga dasar.
                        <?php else: ?>
                            Masukkan dimensi yang Anda butuhkan (dalam meter). Biaya dihitung berdasarkan luas (Panjang x Lebar) per m&sup2;.
                        <?php endif; ?>
                    </p>
                    
                    <form action="checkout.php" method="POST" id="orderForm" data-per-unit="<?php echo $pakai_unit ? '1' : '0'; ?>" data-harga-meter="<?php echo $harga_meter; ?>" data-harga-unit="<?php echo $harga_unit; ?>" data-pricing-type="<?php echo htmlspecialchars($pricing_type); ?>">
                        <?php echo csrf_input(); ?>
                        <input type="hidden" name="id_jasa" value="<?php echo $jasa['id_jasa']; ?>">
                        <input type="hidden" id="nama_jasa" value="<?php echo htmlspecialchars($jasa['nama_jasa']); ?>">
                        <?php if (!$is_per_unit): ?>
                            <div class="form-row">
                                <label for="material">Bahan</label>
                                <select id="material" name="id_material" required>
                                    <?php foreach ($material_prices as $mat): ?>
                                        <option value="<?php echo (int)$mat['id_material']; ?>" data-price="<?php echo (float)$mat['price_per_m2']; ?>">
                                            <?php echo htmlspecialchars($mat['material']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <small class="muted">Harga berlaku per m&sup2; (P x L) sesuai bahan.</small>
                            </div>
                            <div class="form-row">
                                <label for="panjang">Panjang (meter)</label>
                                <input type="number" step="0.01" id="panjang" name="panjang" placeholder="Contoh: 3.5" required>
                            </div>
                            <div class="form-row">
                                <label for="lebar">Lebar (meter)</label>
                                <input type="number" step="0.01" id="lebar" name="lebar" placeholder="Contoh: 2" required>
                            </div>
                            <div class="form-row" id="row_jumlah" style="display:none;">
                                <label for="jumlah">Jumlah (unit)</label>
                                <input type="number" step="1" min="1" id="jumlah" name="jumlah" placeholder="Contoh: 1">
                                <small class="muted">Khusus produk per unit (contoh: Kenalpot motor).</small>
                            </div>
                        <?php else: ?>
                            <div class="form-row" id="row_jumlah" style="">
                                <label for="jumlah">Jumlah (unit)</label>
                                <input type="number" step="1" min="1" id="jumlah" name="jumlah" placeholder="Contoh: 1" required>
                                <small class="muted">Produk ini dihitung per unit.</small>
                            </div>
                        <?php endif; ?>


                        <hr>
                        
                        <div class="price-calculation">
                            <h4>Estimasi Biaya:</h4>
                            <h2 id="estimasi_harga">Rp 0</h2>
                            <p class="muted small" id="kalkulasi_info"><?php echo $is_per_unit ? 'Masukkan jumlah untuk menghitung.' : 'Masukkan dimensi untuk menghitung.'; ?></p>
                        </div>

                        <button type="submit" class="btn primary full-width">Mulai Pesan (Checkout)</button>
                    </form>
                </div>

                <!-- Kolom Kanan: Preview & Deskripsi -->
                <div class="detail-preview">
                    <div class="card-like">
                        <img id="previewImage" src="https://placehold.co/600x400/0b5ed7/white?text=Preview+<?php echo htmlspecialchars($jasa['nama_jasa']); ?>" alt="Preview Jasa">
                        <div class="preview-info" id="previewInfo">
                            Ukuran: -
                        </div>
                    </div>
                        <div class="card-like description">
                            <h3>Deskripsi Jasa</h3>
                            <p><?php echo htmlspecialchars($jasa['deskripsi']); ?></p>
                            <h3>Harga Dasar</h3>
                            <?php
                                $default_material = $material_prices[0] ?? null;
                                $harga_default_m2 = $default_material ? $default_material['price_per_m2'] : $harga_meter;
                                $harga_display = $pakai_unit ? $harga_unit : $harga_default_m2;
                                $label_display = $pakai_unit ? '/unit' : '/m&sup2;';
                            ?>
                            <p class="price" id="harga_dasar_text">Rp <?php echo number_format($harga_display, 0, ',', '.'); ?> <span><?php echo $label_display; ?></span></p>
                            <div class="muted small">
                                <?php if ($pakai_unit): ?>
                                    <div>&bull; Harga per unit: Rp <?php echo number_format($harga_unit, 0, ',', '.'); ?> /unit</div>
                                <?php else: ?>
                                    <?php foreach ($material_prices as $mat): ?>
                                        <div>&bull; <?php echo htmlspecialchars($mat['material']); ?>: Rp <?php echo number_format($mat['price_per_m2'], 0, ',', '.'); ?> /m&sup2;</div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                </div>
            </div>
            
        </div>
    </main>
    <?php include 'partials/chat_widget.php'; ?>
    <script src="script.js?v=2"></script>

</body>
</html>






