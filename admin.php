<?php
include 'config.php';

// Cek jika user adalah Admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: login.php");
    exit;
}

$admin_id = $_SESSION['user_id'];
$username = $_SESSION['username'];
$error_msg = '';
$success_msg = '';

// Tab selection: pesanan | produk (jasa & bahan baku)
$tab = isset($_GET['tab']) ? strtolower(trim($_GET['tab'])) : 'pesanan';
$tab_alias = [
    'manajement-pesanan' => 'pesanan',
    'histori-laporan' => 'histori',
    'chat-pelanggan' => 'chat',
];
if (isset($tab_alias[$tab])) {
    $tab = $tab_alias[$tab];
}
if (!in_array($tab, ['pesanan','produk','histori','chat'], true)) { $tab = 'pesanan'; }

// Sub menu untuk tab produk
$produk_sub = isset($_GET['produk_sub']) ? strtolower(trim($_GET['produk_sub'])) : 'per_m2';
if (!in_array($produk_sub, ['per_m2','per_unit','bahan'], true)) { $produk_sub = 'per_m2'; }

// Aksi: Verifikasi, Tolak, Update Progress (sesuai alur_logika_pesanan_dan_progress.md)
if ($_SERVER["REQUEST_METHOD"] == "POST" && !isset($_POST['jasa_action']) && !isset($_POST['material_action'])) {
    try {
        verify_csrf();
        $order_id = isset($_POST['order_id']) ? intval($_POST['order_id']) : 0;
        $action = isset($_POST['action']) ? sanitize($conn, $_POST['action']) : '';

    if ($order_id > 0 && $action) {
        // Ambil status saat ini
        $stmt_cur = $conn->prepare("SELECT status_pesanan FROM pesanan WHERE id_pesanan = ?");
        $stmt_cur->bind_param("i", $order_id);
        $stmt_cur->execute();
        $res_cur = $stmt_cur->get_result();
        $current = $res_cur->fetch_assoc();
        $stmt_cur->close();

        if (!$current) {
            $error_msg = "Pesanan tidak ditemukan.";
        } else {
            $cur_status = $current['status_pesanan'];

            if ($action === 'verify') {
                // Hanya boleh verifikasi dari Menunggu Verifikasi
                if ($cur_status === 'Menunggu Verifikasi') {
                    $stmt = $conn->prepare("UPDATE pesanan SET status_pesanan = 'Dalam Proses', progress_percent = 0 WHERE id_pesanan = ?");
                    $stmt->bind_param("i", $order_id);
                    if ($stmt->execute()) {
                        $success_msg = "Pesanan #" . $order_id . " diverifikasi dan mulai diproses.";
                    } else {
                        error_log('Verify order failed: ' . $stmt->error);
                        $error_msg = "Terjadi kesalahan. Coba lagi.";
                    }
                    $stmt->close();
                } else {
                    $error_msg = "Aksi verifikasi tidak valid untuk status saat ini.";
                }
            } elseif ($action === 'reject') {
                // Tolak hanya dari Menunggu DP atau Menunggu Verifikasi
                if ($cur_status === 'Menunggu DP' || $cur_status === 'Menunggu Verifikasi') {
                    $stmt = $conn->prepare("UPDATE pesanan SET status_pesanan = 'Ditolak' WHERE id_pesanan = ?");
                    $stmt->bind_param("i", $order_id);
                    if ($stmt->execute()) {
                        $success_msg = "Pesanan #" . $order_id . " ditolak.";
                    } else {
                        error_log('Reject order failed: ' . $stmt->error);
                        $error_msg = "Terjadi kesalahan. Coba lagi.";
                    }
                    $stmt->close();
                } else {
                    $error_msg = "Aksi tolak tidak valid untuk status saat ini.";
                }
            } elseif ($action === 'update_progress') {
                // Hanya update progress saat Dalam Proses
                $progress = isset($_POST['progress_percent']) ? intval($_POST['progress_percent']) : 0;
                if ($progress < 0) { $progress = 0; }
                if ($progress > 100) { $progress = 100; }

                $new_status = ($progress >= 100) ? 'Selesai' : 'Dalam Proses';

                if ($cur_status === 'Dalam Proses' || $cur_status === 'Selesai') {
                    $stmt = $conn->prepare("UPDATE pesanan SET progress_percent = ?, status_pesanan = ? WHERE id_pesanan = ?");
                    $stmt->bind_param("isi", $progress, $new_status, $order_id);
                    if ($stmt->execute()) {
                        $success_msg = ($new_status === 'Selesai')
                            ? "Pesanan #" . $order_id . " selesai (100%)."
                            : "Progress pesanan #" . $order_id . " diperbarui menjadi " . $progress . "%.";
                    } else {
                        error_log('Update progress failed: ' . $stmt->error);
                        $error_msg = "Terjadi kesalahan. Coba lagi.";
                    }
                    $stmt->close();
                } else {
                    $error_msg = "Aksi update progress hanya untuk pesanan yang sedang diproses.";
                }
            }
        }
    }
    } catch (Throwable $e) {
        error_log($e);
        $error_msg = 'Terjadi kesalahan. Coba lagi.';
    }
}

// Actions for Produk (jasa)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['jasa_action'])) {
    try {
        verify_csrf();
        $ja = $_POST['jasa_action'];
        if ($ja === 'create') {
            $nama = sanitize($conn, $_POST['nama_jasa'] ?? '');
            $deskripsi = sanitize($conn, $_POST['deskripsi'] ?? '');
            $pricing_type = ($_POST['pricing_type'] ?? 'per_m2') === 'per_unit' ? 'per_unit' : 'per_m2';
            $harga_per_meter = isset($_POST['harga_per_meter']) ? floatval($_POST['harga_per_meter']) : 0;
            $unit_price = isset($_POST['unit_price']) ? floatval($_POST['unit_price']) : null;
            $harga_input = (isset($_POST['harga_input']) && $_POST['harga_input'] !== '') ? floatval($_POST['harga_input']) : null;
            if ($pricing_type === 'per_unit') {
                if ($harga_input !== null) { $unit_price = $harga_input; }
                if ($unit_price === null) { $unit_price = 0; }
                $harga_per_meter = 0;
            } else {
                if ($harga_input !== null) { $harga_per_meter = $harga_input; }
                $unit_price = 0;
            }
            $stmt = $conn->prepare("INSERT INTO jasa (nama_jasa, deskripsi, harga_per_meter, gambar_jasa, pricing_type, unit_price) VALUES (?, ?, ?, 'placeholder.jpg', ?, ?)");
            $stmt->bind_param("ssdss", $nama, $deskripsi, $harga_per_meter, $pricing_type, $unit_price);
            if ($stmt->execute()) { $success_msg = 'Jasa berhasil ditambahkan.'; } else { $error_msg = 'Gagal menambah jasa.'; }
            $stmt->close();
        } elseif ($ja === 'update') {
            $id = intval($_POST['id_jasa'] ?? 0);
            $nama = sanitize($conn, $_POST['nama_jasa'] ?? '');
            $deskripsi = sanitize($conn, $_POST['deskripsi'] ?? '');
            $pricing_type = ($_POST['pricing_type'] ?? 'per_m2') === 'per_unit' ? 'per_unit' : 'per_m2';
            $harga_per_meter = isset($_POST['harga_per_meter']) ? floatval($_POST['harga_per_meter']) : 0;
            $unit_price = isset($_POST['unit_price']) ? floatval($_POST['unit_price']) : null;
            $harga_input = (isset($_POST['harga_input']) && $_POST['harga_input'] !== '') ? floatval($_POST['harga_input']) : null;
            if ($pricing_type === 'per_unit') {
                if ($harga_input !== null) { $unit_price = $harga_input; }
                $harga_per_meter = 0;
            } else {
                if ($harga_input !== null) { $harga_per_meter = $harga_input; }
                $unit_price = 0;
            }
            $stmt = $conn->prepare("UPDATE jasa SET nama_jasa=?, deskripsi=?, harga_per_meter=?, pricing_type=?, unit_price=? WHERE id_jasa=?");
            $stmt->bind_param("ssdssi", $nama, $deskripsi, $harga_per_meter, $pricing_type, $unit_price, $id);
            if ($stmt->execute()) { $success_msg = 'Jasa berhasil diperbarui.'; } else { $error_msg = 'Gagal memperbarui jasa.'; }
            $stmt->close();
        } elseif ($ja === 'delete') {
            $id = intval($_POST['id_jasa'] ?? 0);
            $stmt = $conn->prepare("DELETE FROM jasa WHERE id_jasa=?");
            $stmt->bind_param("i", $id);
            if ($stmt->execute()) { $success_msg = 'Jasa berhasil dihapus.'; } else { $error_msg = 'Gagal menghapus jasa (mungkin terkait pesanan).'; }
            $stmt->close();
        }
    } catch (Throwable $e) {
        error_log($e);
        $error_msg = 'Terjadi kesalahan. Coba lagi.';
    }
}

// Actions for material prices
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['material_action'])) {
    try {
        verify_csrf();
        $ma = $_POST['material_action'];
        $material_id = isset($_POST['id_material']) ? intval($_POST['id_material']) : 0;
        if ($ma === 'create') {
            $material_name = sanitize($conn, $_POST['material'] ?? '');
            $price_per_m2 = isset($_POST['price_per_m2']) ? floatval($_POST['price_per_m2']) : 0;
            $stmt = $conn->prepare("INSERT INTO material_prices (material, price_per_m2) VALUES (?, ?)");
            $stmt->bind_param("sd", $material_name, $price_per_m2);
            if ($stmt->execute()) { $success_msg = 'Bahan baku berhasil ditambahkan.'; } else { $error_msg = 'Gagal menambahkan bahan baku.'; }
            $stmt->close();
        } elseif ($ma === 'update' && $material_id > 0) {
            $material_name = sanitize($conn, $_POST['material'] ?? '');
            $price_per_m2 = isset($_POST['price_per_m2']) ? floatval($_POST['price_per_m2']) : 0;
            $stmt = $conn->prepare("UPDATE material_prices SET material = ?, price_per_m2 = ? WHERE id_material = ?");
            $stmt->bind_param("sdi", $material_name, $price_per_m2, $material_id);
            if ($stmt->execute()) { $success_msg = 'Bahan baku diperbarui.'; } else { $error_msg = 'Gagal memperbarui bahan baku.'; }
            $stmt->close();
        } elseif ($ma === 'delete' && $material_id > 0) {
            $stmt = $conn->prepare("DELETE FROM material_prices WHERE id_material = ?");
            $stmt->bind_param("i", $material_id);
            if ($stmt->execute()) { $success_msg = 'Bahan baku dihapus.'; } else { $error_msg = 'Gagal menghapus bahan baku.'; }
            $stmt->close();
        }
    } catch (Throwable $e) {
        error_log($e);
        $error_msg = 'Terjadi kesalahan. Coba lagi.';
    }
}

// Data untuk tampilan berdasarkan tab
if ($tab === 'produk') {
    // Ambil daftar jasa (dengan pencarian)
    $q = isset($_GET['q']) ? trim($_GET['q']) : '';
    $jasa_list = [];
    if ($q !== '') {
        $qq = '%' . sanitize($conn, $q) . '%';
        $stmt = $conn->prepare("SELECT id_jasa, nama_jasa, deskripsi, harga_per_meter, pricing_type, unit_price FROM jasa WHERE nama_jasa LIKE ? OR deskripsi LIKE ? ORDER BY id_jasa DESC");
        $stmt->bind_param("ss", $qq, $qq);
    } else {
        $stmt = $conn->prepare("SELECT id_jasa, nama_jasa, deskripsi, harga_per_meter, pricing_type, unit_price FROM jasa ORDER BY id_jasa DESC");
    }
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) { $jasa_list[] = $row; }
    $stmt->close();

    $jasa_per_m2 = [];
    $jasa_per_unit = [];
    foreach ($jasa_list as $row) {
        $type = $row['pricing_type'] ?? 'per_m2';
        if ($type === 'per_unit') {
            $jasa_per_unit[] = $row;
        } else {
            $jasa_per_m2[] = $row;
        }
    }

    $material_search = isset($_GET['material_search']) ? trim($_GET['material_search']) : '';
    $material_list = [];
    if ($material_search !== '') {
        $ms = '%' . sanitize($conn, $material_search) . '%';
        $stmtMaterial = $conn->prepare("SELECT id_material, material, price_per_m2 FROM material_prices WHERE material LIKE ? ORDER BY id_material DESC");
        if ($stmtMaterial) {
            $stmtMaterial->bind_param("s", $ms);
            $stmtMaterial->execute();
            $resMaterial = $stmtMaterial->get_result();
            while ($row = $resMaterial->fetch_assoc()) { $material_list[] = $row; }
            $stmtMaterial->close();
        }
    } else {
        $stmtMaterial = $conn->prepare("SELECT id_material, material, price_per_m2 FROM material_prices ORDER BY id_material DESC");
        if ($stmtMaterial) {
            $stmtMaterial->execute();
            $resMaterial = $stmtMaterial->get_result();
            while ($row = $resMaterial->fetch_assoc()) { $material_list[] = $row; }
            $stmtMaterial->close();
        }
    }
} elseif ($tab === 'histori') {
    // Ambil histori pesanan selesai
    $stmt_history = $conn->prepare("
        SELECT p.*, j.nama_jasa, u.username, u.nama_lengkap
        FROM pesanan p
        JOIN jasa j ON p.id_jasa = j.id_jasa
        JOIN users u ON p.id_user = u.id_user
        WHERE p.status_pesanan = 'Selesai'
        ORDER BY p.tanggal_pesan DESC
    ");
    $stmt_history->execute();
    $result_history = $stmt_history->get_result();
    $histori_list = [];
    while ($row = $result_history->fetch_assoc()) { $histori_list[] = $row; }
    $stmt_history->close();
} elseif ($tab === 'chat') {
    // Ambil daftar user yang pernah chat dengan admin ini
    $chat_users = [];
    $sqlAgg = "
        SELECT s.user_id AS uid,
               MAX(m.created_at) AS last_message_time,
               SUM(CASE WHEN m.is_read = 0 AND m.receiver_id = ? THEN 1 ELSE 0 END) AS unread_count
        FROM chat_sessions s
        JOIN chat_messages m ON s.id = m.session_id
        WHERE s.admin_id = ?
        GROUP BY s.user_id
        ORDER BY last_message_time DESC
    ";
    $stmtAgg = $conn->prepare($sqlAgg);
    if ($stmtAgg) {
        $stmtAgg->bind_param("ii", $admin_id, $admin_id);
        $stmtAgg->execute();
        $resAgg = $stmtAgg->get_result();
        $userRows = [];
        while ($r = $resAgg->fetch_assoc()) { $userRows[] = $r; }
        $stmtAgg->close();

        foreach ($userRows as $ur) {
            $uid = (int)$ur['uid'];
            $stmtU = $conn->prepare('SELECT id_user, username, nama_lengkap FROM users WHERE id_user = ? LIMIT 1');
            if ($stmtU) {
                $stmtU->bind_param('i', $uid);
                $stmtU->execute();
                $userRes = $stmtU->get_result();
                if ($u = $userRes->fetch_assoc()) {
                    $chat_users[] = [
                        'id_user' => $u['id_user'],
                        'username' => $u['username'],
                        'nama_lengkap' => $u['nama_lengkap'],
                        'last_message_time' => $ur['last_message_time'],
                        'unread_count' => (int)$ur['unread_count'],
                    ];
                }
                $stmtU->close();
            }
        }
    }
} else {
    // Ambil daftar pesanan (filter)
    // Default: "Semua". Pertahankan filter saat POST dengan membaca dari $_POST jika tidak ada di $_GET.
    $filter = isset($_GET['filter']) ? sanitize($conn, $_GET['filter']) : (isset($_POST['filter']) ? sanitize($conn, $_POST['filter']) : 'Semua');
    $where_clause = "WHERE p.status_pesanan = ?";
    if ($filter == 'Semua') {
        $where_clause = ""; // Tampilkan semua
        $stmt_pesanan = $conn->prepare(
            "SELECT p.*, j.nama_jasa, u.username FROM pesanan p JOIN jasa j ON p.id_jasa = j.id_jasa JOIN users u ON p.id_user = u.id_user ORDER BY p.tanggal_pesan DESC"
        );
    } else {
        $stmt_pesanan = $conn->prepare(
            "SELECT p.*, j.nama_jasa, u.username FROM pesanan p JOIN jasa j ON p.id_jasa = j.id_jasa JOIN users u ON p.id_user = u.id_user " . $where_clause . " ORDER BY p.tanggal_pesan DESC"
        );
        $stmt_pesanan->bind_param("s", $filter);
    }
    $stmt_pesanan->execute();
    $result_pesanan = $stmt_pesanan->get_result();
    $pesanan_list = [];
    while ($row = $result_pesanan->fetch_assoc()) { $pesanan_list[] = $row; }
    $stmt_pesanan->close();
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Jasa Las</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <?php if ($tab === 'chat'): ?>
    <link rel="stylesheet" href="chat/admin_chat.css">
    <?php endif; ?>
    <?php if ($tab === 'histori'): ?>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
    <?php endif; ?>
</head>
<body>

    <header class="site-header">
        <div class="container header-inner">
            <a href="admin.php" class="brand">Admin <span>Jasa Las Hoyong Jaya</span></a>
            <div class="top-actions">
                <span class="welcome-user">Admin: <?php echo htmlspecialchars($username); ?></span>
                <form action="logout.php" method="POST" style="display:inline-block; margin:0;">
                    <?php echo csrf_input(); ?>
                    <button type="submit" class="btn ghost small">Logout</button>
                </form>
            </div>
        </div>
    </header>


    <div class="container" style="padding: 0.75rem 0;">
        <button id="adminMenuOpen" type="button" class="btn ghost admin-menu-toggle">&#9776; Menu</button>    
    </div>

    <main>
        <div class="container">
            <div class="admin-wrap">
                <div id="adminBackdrop" class="admin-backdrop"></div>
                <!-- Admin Sidebar (Offcanvas) -->
                <aside id="adminSide" class="admin-side">
                    <button id="adminMenuClose" class="btn ghost small admin-menu-close" type="button">Tutup</button>
                    <?php
                        $pesananActive = ($tab==='pesanan') ? 'active' : '';
                        $produkActive = ($tab==='produk') ? 'active' : '';
                        $historiActive = ($tab==='histori') ? 'active' : '';
                        $chatActive = ($tab==='chat') ? 'active' : '';
                    ?>
                    <button class="<?php echo $pesananActive; ?>" onclick="location.href='admin.php?tab=manajement-pesanan'">Manajemen Pesanan</button>
                    <button class="<?php echo $produkActive; ?>" onclick="location.href='admin.php?tab=produk'">Jasa dan Bahan Baku</button>
                    <button class="<?php echo $historiActive; ?>" onclick="location.href='admin.php?tab=histori-laporan'">Histori & Laporan</button>
                    <button class="<?php echo $chatActive; ?>" onclick="location.href='admin.php?tab=chat-pelanggan'">Chat Pelanggan</button>
                </aside>
                
                <!-- Admin Main Content -->
                <section class="admin-main">
                    <?php if ($tab === 'produk'): ?>
                    <?php $produk_tab_base = 'admin.php?tab=produk&produk_sub=' . urlencode($produk_sub); ?>
                    <div class="topbar" style="display:flex; justify-content:space-between; gap:.75rem; align-items:center; flex-wrap:wrap;">
                        <h3 style="margin:0;">Manajemen Jasa dan Bahan Baku</h3>
                        <div style="display:flex; gap:.5rem; align-items:center; flex-wrap:wrap;">
                            <?php if ($produk_sub === 'bahan'): ?>
                                <form method="GET" action="admin.php" style="display:flex; gap:.5rem; align-items:center;">
                                    <input type="hidden" name="tab" value="produk">
                                    <input type="hidden" name="produk_sub" value="bahan">
                                    <input type="search" name="material_search" placeholder="Cari bahan baku..." value="<?php echo htmlspecialchars($material_search ?? ''); ?>">
                                    <button type="submit" class="btn primary small">Cari</button>
                                </form>
                                <button type="button" id="btnOpenAddMaterial" class="btn primary small">Tambahkan Bahan Baku</button>
                            <?php else: ?>
                                <form method="GET" action="admin.php" style="display:flex; gap:.5rem; align-items:center;">
                                    <input type="hidden" name="tab" value="produk">
                                    <input type="hidden" name="produk_sub" value="<?php echo htmlspecialchars($produk_sub); ?>">
                                    <input type="search" name="q" placeholder="Cari jasa..." value="<?php echo htmlspecialchars($q ?? ''); ?>">
                                    <button type="submit" class="btn primary small">Cari</button>
                                </form>
                                <button type="button" id="btnOpenAddJasa" class="btn primary small">Tambahkan Jasa</button>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if(!empty($error_msg)): ?><div class="toast error"><?php echo $error_msg; ?></div><?php endif; ?>
                    <?php if(!empty($success_msg)): ?><div class="toast success"><?php echo $success_msg; ?></div><?php endif; ?>

                    <?php
                        $produk_sub_map = [
                            'per_m2' => 'Jasa per m&sup2;',
                            'per_unit' => 'Jasa per Unit',
                            'bahan' => 'Bahan Baku',
                        ];
                        $sub_query_append = [
                            'per_m2' => ($q !== '') ? '&q=' . urlencode($q) : '',
                            'per_unit' => ($q !== '') ? '&q=' . urlencode($q) : '',
                            'bahan' => ($material_search !== '') ? '&material_search=' . urlencode($material_search) : '',
                        ];
                        $current_search_append = $sub_query_append[$produk_sub] ?? '';
                    ?>
                    <div class="subtab-group" style="display:flex; gap:.5rem; flex-wrap:wrap; margin-bottom:1rem;">
                        <?php foreach ($produk_sub_map as $psKey => $psLabel): ?>
                            <?php $active = $produk_sub === $psKey ? 'active' : ''; ?>
                            <?php $param = $sub_query_append[$psKey] ?? ''; ?>
                            <a class="btn ghost small <?php echo $active; ?>" href="admin.php?tab=produk&produk_sub=<?php echo $psKey; ?><?php echo $param; ?>"><?php echo $psLabel; ?></a>
                        <?php endforeach; ?>
                    </div>

                    <?php if ($produk_sub !== 'bahan'): ?>
                    <div class="card-like" style="margin-bottom:1rem; display:none;">
                        <h4 style="margin-top:0;">Tambahkan Jasa</h4>
                        <form method="POST" action="<?php echo $produk_tab_base; ?>" class="pricing-form">
                            <?php echo csrf_input(); ?>
                            <input type="hidden" name="jasa_action" value="create">
                            <div class="form-row"><label>Nama Jasa</label><input type="text" name="nama_jasa" required></div>
                            <div class="form-row"><label>Deskripsi</label><textarea name="deskripsi" rows="2"></textarea></div>
                            <div class="form-row"><label>Jenis Harga</label>
                                <select name="pricing_type" class="pricing-select" required>
                                    <option value="" selected disabled>Pilih jenis harga</option>
                                    <option value="per_m2">Per m&sup2;</option>
                                    <option value="per_unit">Per Unit</option>
                                </select>
                            </div>
                            <div class="form-row price-row"><label>Harga</label><input type="number" name="harga_input" min="0" step="1000" placeholder="Masukkan harga sesuai jenis" class="price-value" disabled></div>
                            <input type="hidden" name="harga_per_meter" class="price-per-m2" value="">
                            <input type="hidden" name="unit_price" class="price-per-unit" value="">
                            <button type="submit" class="btn primary">Simpan</button>
                        </form>
                    </div>

                    <div id="modalTambahJasa" class="admin-modal" aria-hidden="true" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,.35); z-index:1200; align-items:center; justify-content:center;">
                        <div class="card-like" style="width:520px; max-width:95%; padding:1rem;">
                            <div style="display:flex; justify-content:space-between; align-items:center; gap:.5rem;">
                                <h4 style="margin:0;">Tambahkan Jasa</h4>
                                <button type="button" id="btnCloseAddJasa" class="btn ghost small" aria-label="Tutup">&times;</button>
                            </div>
                            <form method="POST" action="<?php echo $produk_tab_base; ?>" style="margin-top:.5rem;" class="pricing-form">
                                <?php echo csrf_input(); ?>
                                <input type="hidden" name="jasa_action" value="create">
                                <div class="form-row"><label>Nama Jasa</label><input type="text" name="nama_jasa" required></div>
                                <div class="form-row"><label>Deskripsi</label><textarea name="deskripsi" rows="2"></textarea></div>
                                <div class="form-row"><label>Jenis Harga</label>
                                    <select name="pricing_type" class="pricing-select" required>
                                        <option value="" selected disabled>Pilih jenis harga</option>
                                        <option value="per_m2">Per m&sup2;</option>
                                        <option value="per_unit">Per Unit</option>
                                    </select>
                                </div>
                                <div class="form-row price-row"><label>Harga</label><input type="number" name="harga_input" min="0" step="1000" placeholder="Masukkan harga sesuai jenis" class="price-value" disabled></div>
                                <input type="hidden" name="harga_per_meter" class="price-per-m2" value="">
                                <input type="hidden" name="unit_price" class="price-per-unit" value="">
                                <div style="display:flex; justify-content:flex-end; gap:.5rem; margin-top:.75rem;">
                                    <button type="button" class="btn ghost" id="btnCancelAddJasa">Batal</button>
                                    <button type="submit" class="btn primary">Selesai</button>
                                </div>
                            </form>
                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if ($produk_sub === 'bahan'): ?>
                    <div id="modalTambahMaterial" class="admin-modal" aria-hidden="true" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,.35); z-index:1200; align-items:center; justify-content:center;">
                        <div class="card-like" style="width:420px; max-width:95%; padding:1rem;">
                            <div style="display:flex; justify-content:space-between; align-items:center; gap:.5rem;">
                                <h4 style="margin:0;">Tambahkan Bahan Baku</h4>
                                <button type="button" id="btnCloseAddMaterial" class="btn ghost small" aria-label="Tutup">&times;</button>
                            </div>
                            <form method="POST" action="<?php echo $produk_tab_base; ?>" style="margin-top:.5rem;">
                                <?php echo csrf_input(); ?>
                                <input type="hidden" name="material_action" value="create">
                                <div class="form-row"><label>Nama Bahan</label><input type="text" name="material" required placeholder="Contoh: Besi Hollow"></div>
                                <div class="form-row"><label>Harga per m&sup2;</label><input type="number" name="price_per_m2" min="0" step="1000" placeholder="Masukkan harga per m&sup2;" required></div>
                                <div style="display:flex; justify-content:flex-end; gap:.5rem; margin-top:.75rem;">
                                    <button type="button" class="btn ghost" id="btnCancelAddMaterial">Batal</button>
                                    <button type="submit" class="btn primary">Simpan</button>
                                </div>
                            </form>
                        </div>
                    </div>
                    <?php endif; ?>

                    <?php
                        $edit_id = isset($_GET['edit_id']) ? intval($_GET['edit_id']) : 0;
                        $material_edit_id = isset($_GET['material_edit_id']) ? intval($_GET['material_edit_id']) : 0;
                    ?>

                    <?php if ($produk_sub === 'per_m2'): ?>
                    <div class="card-like">
                        <h4 style="margin-top:0;">Daftar Jasa Per m&sup2;</h4>
                        <table>
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Nama</th>
                                    <th>Deskripsi</th>
                                    <th>Jenis</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($jasa_per_m2)): ?>
                                    <tr><td colspan="5">Belum ada jasa per m&sup2;.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($jasa_per_m2 as $j): ?>
                                    <tr>
                                    <?php if ($edit_id === (int)$j['id_jasa']): ?>
                                        <form method="POST" action="<?php echo $produk_tab_base; ?>" class="pricing-form">
                                            <?php echo csrf_input(); ?>
                       		            	<input type="hidden" name="jasa_action" value="update">
                                            <input type="hidden" name="id_jasa" value="<?php echo (int)$j['id_jasa']; ?>">
                                            <td>#<?php echo (int)$j['id_jasa']; ?></td>
                       		            	<td><input type="text" name="nama_jasa" value="<?php echo htmlspecialchars($j['nama_jasa']); ?>" required></td>
                       		            	<td><textarea name="deskripsi" rows="2"><?php echo htmlspecialchars($j['deskripsi']); ?></textarea></td>
                       		            	<td>
                                                <select name="pricing_type" class="pricing-select">
                                                    <option value="per_m2" <?php echo $j['pricing_type']==='per_m2'?'selected':''; ?>>Per m&sup2;</option>
                                                    <option value="per_unit" <?php echo $j['pricing_type']==='per_unit'?'selected':''; ?>>Per Unit</option>
                                                </select>
                                            </td>
                                            <td>
                                                <div class="price-row" style="margin-bottom:.5rem;">
                                                    <input type="number" name="harga_input" class="price-value" value="<?php echo $j['pricing_type']==='per_m2' ? (float)$j['harga_per_meter'] : (float)$j['unit_price']; ?>" step="1000" min="0" placeholder="Masukkan harga">
                                                </div>
                                                <input type="hidden" name="harga_per_meter" class="price-per-m2" value="<?php echo (float)$j['harga_per_meter']; ?>">
                                                <input type="hidden" name="unit_price" class="price-per-unit" value="<?php echo (float)$j['unit_price']; ?>">
                                                <div style="display:flex; gap:.5rem; flex-wrap:wrap;">
                                                    <button type="submit" class="btn primary small">Simpan</button>
                                                    <a href="<?php echo $produk_tab_base . $current_search_append; ?>" class="btn ghost small">Batal</a>
                                                </div>
                                            </td>
                                        </form>
                                    <?php else: ?>
                                        <td>#<?php echo (int)$j['id_jasa']; ?></td>
                                        <td><?php echo htmlspecialchars($j['nama_jasa']); ?></td>
                                        <td><?php echo htmlspecialchars($j['deskripsi']); ?></td>
                                        <td><?php echo $j['pricing_type']==='per_unit' ? 'Per Unit' : 'Per m&sup2;'; ?></td>
                                        <td>
                                            <a class="btn small" href="<?php echo $produk_tab_base . $current_search_append; ?>&edit_id=<?php echo (int)$j['id_jasa']; ?>">Edit</a>
                                            <form method="POST" action="<?php echo $produk_tab_base; ?>" style="display:inline-block" onsubmit="return confirm('Hapus jasa ini?')">
                                                <?php echo csrf_input(); ?>
                                                <input type="hidden" name="jasa_action" value="delete">
                                                <input type="hidden" name="id_jasa" value="<?php echo (int)$j['id_jasa']; ?>">
                                                <button type="submit" class="btn ghost small">Hapus</button>
                                            </form>
                                        </td>
                                    <?php endif; ?>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php elseif ($produk_sub === 'per_unit'): ?>
                    <div class="card-like">
                        <h4 style="margin-top:0;">Daftar Jasa Per Unit</h4>
                        <table>
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Nama</th>
                                    <th>Deskripsi</th>
                                    <th>Jenis</th>
                                    <th>Harga</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($jasa_per_unit)): ?>
                                    <tr><td colspan="6">Belum ada jasa per unit.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($jasa_per_unit as $j): ?>
                                    <tr>
                                    <?php if ($edit_id === (int)$j['id_jasa']): ?>
                                        <form method="POST" action="<?php echo $produk_tab_base; ?>" class="pricing-form">
                                            <?php echo csrf_input(); ?>
                                            <input type="hidden" name="jasa_action" value="update">
                                            <input type="hidden" name="id_jasa" value="<?php echo (int)$j['id_jasa']; ?>">
                                            <td>#<?php echo (int)$j['id_jasa']; ?></td>
                                            <td><input type="text" name="nama_jasa" value="<?php echo htmlspecialchars($j['nama_jasa']); ?>" required></td>
                                            <td><textarea name="deskripsi" rows="2"><?php echo htmlspecialchars($j['deskripsi']); ?></textarea></td>
                                            <td>
                                                <select name="pricing_type" class="pricing-select">
                                                    <option value="per_m2" <?php echo $j['pricing_type']==='per_m2'?'selected':''; ?>>Per m&sup2;</option>
                                                    <option value="per_unit" <?php echo $j['pricing_type']==='per_unit'?'selected':''; ?>>Per Unit</option>
                                                </select>
                                            </td>
                                            <td>
                                                <div class="price-row" style="margin-bottom:.5rem;">
                                                    <input type="number" name="harga_input" class="price-value" value="<?php echo $j['pricing_type']==='per_unit' ? (float)$j['unit_price'] : (float)$j['harga_per_meter']; ?>" step="1000" min="0" placeholder="Masukkan harga">
                                                </div>
                                                <input type="hidden" name="harga_per_meter" class="price-per-m2" value="<?php echo (float)$j['harga_per_meter']; ?>">
                                                <input type="hidden" name="unit_price" class="price-per-unit" value="<?php echo (float)$j['unit_price']; ?>">
                                            </td>
                                            <td>
                                                <div style="display:flex; gap:.5rem; flex-wrap:wrap;">
                                                    <button type="submit" class="btn primary small">Simpan</button>
                                                    <a href="<?php echo $produk_tab_base . $current_search_append; ?>" class="btn ghost small">Batal</a>
                                                </div>
                                            </td>
                                        </form>
                                    <?php else: ?>
                                        <td>#<?php echo (int)$j['id_jasa']; ?></td>
                                        <td><?php echo htmlspecialchars($j['nama_jasa']); ?></td>
                                        <td><?php echo htmlspecialchars($j['deskripsi']); ?></td>
                                        <td><?php echo $j['pricing_type']==='per_unit' ? 'Per Unit' : 'Per m&sup2;'; ?></td>
                                        <td>Rp <?php echo number_format((float)$j['unit_price'],0,',','.'); ?></td>
                                        <td>
                                            <a class="btn small" href="<?php echo $produk_tab_base . $current_search_append; ?>&edit_id=<?php echo (int)$j['id_jasa']; ?>">Edit</a>
                                            <form method="POST" action="<?php echo $produk_tab_base; ?>" style="display:inline-block" onsubmit="return confirm('Hapus jasa ini?')">
                                                <?php echo csrf_input(); ?>
                                                <input type="hidden" name="jasa_action" value="delete">
                                                <input type="hidden" name="id_jasa" value="<?php echo (int)$j['id_jasa']; ?>">
                                                <button type="submit" class="btn ghost small">Hapus</button>
                                            </form>
                                        </td>
                                    <?php endif; ?>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php else: ?>
                    <div class="card-like">
                        <h4 style="margin-top:0;">Daftar Bahan Baku</h4>
                        <table>
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Nama</th>
                                    <th>Harga</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($material_list)): ?>
                                    <tr><td colspan="4">Belum ada data bahan baku.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($material_list as $mat): ?>
                                    <tr>
                                    <?php if ($material_edit_id === (int)$mat['id_material']): ?>
                                        <form method="POST" action="<?php echo $produk_tab_base; ?>">
                                            <?php echo csrf_input(); ?>
                                            <input type="hidden" name="material_action" value="update">
                                            <input type="hidden" name="id_material" value="<?php echo (int)$mat['id_material']; ?>">
                                            <td>#<?php echo (int)$mat['id_material']; ?></td>
                                            <td><input type="text" name="material" value="<?php echo htmlspecialchars($mat['material']); ?>" required></td>
                                            <td><input type="number" name="price_per_m2" value="<?php echo (float)$mat['price_per_m2']; ?>" min="0" step="1000"></td>
                                            <td>
                                                <div style="display:flex; gap:.5rem; flex-wrap:wrap;">
                                                    <button type="submit" class="btn primary small">Simpan</button>
                                                    <a href="<?php echo $produk_tab_base . $current_search_append; ?>" class="btn ghost small">Batal</a>
                                                </div>
                                            </td>
                                        </form>
                                    <?php else: ?>
                                        <td>#<?php echo (int)$mat['id_material']; ?></td>
                                        <td><?php echo htmlspecialchars($mat['material']); ?></td>
                                        <td>Rp <?php echo number_format((float)$mat['price_per_m2'],0,',','.'); ?></td>
                                        <td>
                                            <a class="btn small" href="<?php echo $produk_tab_base . $current_search_append; ?>&material_edit_id=<?php echo (int)$mat['id_material']; ?>">Edit</a>
                                            <form method="POST" action="<?php echo $produk_tab_base; ?>" style="display:inline-block" onsubmit="return confirm('Hapus bahan baku ini?')">
                                                <?php echo csrf_input(); ?>
                                                <input type="hidden" name="material_action" value="delete">
                                                <input type="hidden" name="id_material" value="<?php echo (int)$mat['id_material']; ?>">
                                                <button type="submit" class="btn ghost small">Hapus</button>
                                            </form>
                                        </td>
                                    <?php endif; ?>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php endif; ?>

                    <?php elseif ($tab === 'histori'): ?>
                    <div class="topbar">
                        <h3>Histori Penerimaan Jasa (Selesai)</h3>
                        <div>
                            <a href="export_history_pdf.php" class="btn ghost small" target="_blank">Export PDF</a>
                            <button onclick="exportToExcel()" class="btn ghost small">Export Excel</button>
                        </div>
                    </div>

                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Tanggal</th>
                                <th>Pemesan</th>
                                <th>Jenis Jasa</th>
                                <th>Total Harga</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($histori_list)): ?>
                                <tr><td colspan="6">Belum ada riwayat pesanan yang selesai.</td></tr>
                            <?php else: ?>
                                <?php foreach ($histori_list as $histori): ?>
                                <tr>
                                    <td>#<?php echo $histori['id_pesanan']; ?></td>
                                    <td><?php echo date('d M Y', strtotime($histori['tanggal_pesan'])); ?></td>
                                    <td><?php echo htmlspecialchars($histori['nama_lengkap'] ?: $histori['username']); ?></td>
                                    <td><?php echo htmlspecialchars($histori['nama_jasa']); ?></td>
                                    <td>Rp <?php echo number_format($histori['total_harga'], 0, ',', '.'); ?></td>
                                    <td><span class="order-status selesai">Selesai</span></td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>

                    <?php elseif ($tab === 'chat'): ?>
                    <div class="topbar">
                        <h3>Chat Pelanggan</h3>
                    </div>

                    <div class="admin-chat-layout">
                        <div class="user-list">
                            <?php if (empty($chat_users)): ?>
                                <p class="muted">Belum ada chat.</p>
                            <?php else: ?>
                                <?php foreach ($chat_users as $user): ?>
                                <div class="user-item" data-user-id="<?php echo $user['id_user']; ?>">
                                    <strong><?php echo htmlspecialchars($user['nama_lengkap'] ?: $user['username']); ?></strong>
                                    <?php if ($user['unread_count'] > 0): ?>
                                        <span class="unread-badge"><?php echo $user['unread_count']; ?></span>
                                    <?php endif; ?>
                                </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                        <div class="chat-area">
                            <div class="chat-box" id="chat-box">
                                <div class="chat-placeholder">
                                    <p>Pilih user untuk memulai chat.</p>
                                </div>
                            </div>
                            <div class="chat-input" style="display: none;">
                                <input type="text" id="message" placeholder="Ketik balasan...">
                                <button id="send-btn">Kirim</button>
                            </div>
                        </div>
                    </div>

                    <?php else: ?>
                    <div class="topbar">
                        <h3>Manajemen Pesanan</h3>
                        <form method="GET" action="admin.php">
                            <label for="filter">Filter Status:</label>
                            <select name="filter" id="filter" onchange="this.form.submit()">
                                <option value="Semua" <?php echo ($filter == 'Semua') ? 'selected' : ''; ?>>Semua</option>
                                <option value="Menunggu DP" <?php echo ($filter == 'Menunggu DP') ? 'selected' : ''; ?>>Menunggu DP</option>
                                <option value="Menunggu Verifikasi" <?php echo ($filter == 'Menunggu Verifikasi') ? 'selected' : ''; ?>>Menunggu Verifikasi</option>
                                <option value="Dalam Proses" <?php echo ($filter == 'Dalam Proses') ? 'selected' : ''; ?>>Dalam Proses</option>
                                <option value="Selesai" <?php echo ($filter == 'Selesai') ? 'selected' : ''; ?>>Selesai</option>
                                <option value="Ditolak" <?php echo ($filter == 'Ditolak') ? 'selected' : ''; ?>>Ditolak</option>
                            </select>
                        </form>
                    </div>

                    <?php if(!empty($error_msg)): ?>
                        <div class="toast error"><?php echo $error_msg; ?></div>
                    <?php endif; ?>
                    <?php if(!empty($success_msg)): ?>
                        <div class="toast success"><?php echo $success_msg; ?></div>
                    <?php endif; ?>

                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>User</th>
                                <th>Jasa</th>
                                <th>Bukti DP</th>
                                <th>Status</th>
                                <th>Progress (%)</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($pesanan_list)): ?>
                                <tr><td colspan="7">Tidak ada pesanan dengan status '<?php echo htmlspecialchars($filter); ?>'.</td></tr>
                            <?php else: ?>
                                <?php foreach ($pesanan_list as $pesanan): ?>
                                <?php $st = $pesanan['status_pesanan']; ?>
                                <tr>
                                    <?php if ($st === 'Dalam Proses'): ?>
                                    <form action="" method="POST">
                                        <?php echo csrf_input(); ?>
                                        <input type="hidden" name="order_id" value="<?php echo (int)$pesanan['id_pesanan']; ?>">
                                        <input type="hidden" name="action" value="update_progress">
                                        <input type="hidden" name="filter" value="<?php echo htmlspecialchars($filter); ?>">
                                        <td>#<?php echo $pesanan['id_pesanan']; ?><br><small><?php echo date('d/m/y', strtotime($pesanan['tanggal_pesan'])); ?></small></td>
                                        <td><?php echo htmlspecialchars($pesanan['username']); ?></td>
                                        <td><?php echo htmlspecialchars($pesanan['nama_jasa']); ?></td>
                                        <td>
                                            <?php if ($pesanan['bukti_dp']): ?>
                                                <a href="uploads/bukti_dp/<?php echo htmlspecialchars($pesanan['bukti_dp']); ?>" target="_blank" class="link-like small">Lihat Bukti</a>
                                            <?php else: ?>
                                                <span class="muted small">Belum ada</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($st); ?></td>
                                        <td>
                                            <input type="number" name="progress_percent" value="<?php echo (int)$pesanan['progress_percent']; ?>" min="0" max="100" style="width: 60px;">
                                        </td>
                                        <td>
                                            <button type="submit" class="btn primary order-btn">Update</button>
                                        </td>
                                    </form>
                                    <?php else: ?>
                                        <td>#<?php echo $pesanan['id_pesanan']; ?><br><small><?php echo date('d/m/y', strtotime($pesanan['tanggal_pesan'])); ?></small></td>
                                        <td><?php echo htmlspecialchars($pesanan['username']); ?></td>
                                        <td><?php echo htmlspecialchars($pesanan['nama_jasa']); ?></td>
                                        <td>
                                            <?php if ($pesanan['bukti_dp']): ?>
                                                <a href="uploads/bukti_dp/<?php echo htmlspecialchars($pesanan['bukti_dp']); ?>" target="_blank" class="link-like small">Lihat Bukti</a>
                                            <?php else: ?>
                                                <span class="muted small">Belum ada</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($st); ?></td>
                                        <td>
                                            <?php if ($st === 'Menunggu DP' || $st === 'Menunggu Verifikasi' || $st === 'Ditolak'): ?>
                                                <span class="muted small">&mdash;</span>
                                            <?php elseif ($st === 'Selesai'): ?>
                                                <?php echo (int)$pesanan['progress_percent']; ?>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($st === 'Menunggu DP'): ?>
                                                <form action="" method="POST" style="display:inline-block;">
                                                    <?php echo csrf_input(); ?>
                                                    <input type="hidden" name="order_id" value="<?php echo (int)$pesanan['id_pesanan']; ?>">
                                                    <input type="hidden" name="action" value="reject">
                                                    <input type="hidden" name="filter" value="<?php echo htmlspecialchars($filter); ?>">
                                                    <button type="submit" class="btn reject order-btn">Tolak</button>
                                                </form>
                                            <?php elseif ($st === 'Menunggu Verifikasi'): ?>
                                                <form action="" method="POST" style="display:inline-block; margin-right:6px;">
                                                    <?php echo csrf_input(); ?>
                                                    <input type="hidden" name="order_id" value="<?php echo (int)$pesanan['id_pesanan']; ?>">
                                                    <input type="hidden" name="action" value="verify">
                                                    <input type="hidden" name="filter" value="<?php echo htmlspecialchars($filter); ?>">
                                                    <button type="submit" class="btn primary order-btn">Verifikasi (ACC)</button>
                                                </form>
                                                <form action="" method="POST" style="display:inline-block;">
                                                    <?php echo csrf_input(); ?>
                                                    <input type="hidden" name="order_id" value="<?php echo (int)$pesanan['id_pesanan']; ?>">
                                                    <input type="hidden" name="action" value="reject">
                                                    <input type="hidden" name="filter" value="<?php echo htmlspecialchars($filter); ?>">
                                                    <button type="submit" class="btn reject order-btn">Tolak</button>
                                                </form>
                                            <?php elseif ($st === 'Selesai' || $st === 'Ditolak'): ?>
                                                <span class="muted small">&mdash;</span>
                                            <?php endif; ?>
                                        </td>
                                    <?php endif; ?>
                                
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
<?php endif; ?>
                    <script>
                        (function(){
                          const side = document.getElementById('adminSide');
                          const openBtn = document.getElementById('adminMenuOpen');
                          const closeBtn = document.getElementById('adminMenuClose');
                          const backdrop = document.getElementById('adminBackdrop');
                          function openMenu(){ if(side){ side.classList.add('open'); } if(backdrop){ backdrop.classList.add('show'); } }
                          function closeMenu(){ if(side){ side.classList.remove('open'); } if(backdrop){ backdrop.classList.remove('show'); } }
                          if (openBtn) openBtn.addEventListener('click', openMenu);
                          if (closeBtn) closeBtn.addEventListener('click', closeMenu);
                          if (backdrop) backdrop.addEventListener('click', closeMenu);
                          // Modal Tambah Jasa
                          const modalTJ = document.getElementById('modalTambahJasa');
                           const openTJ = document.getElementById('btnOpenAddJasa');
                           const closeTJ = document.getElementById('btnCloseAddJasa');
                           const cancelTJ = document.getElementById('btnCancelAddJasa');
                           function showTJ(s){ if(modalTJ){ modalTJ.style.display = s ? 'flex' : 'none'; } }
                           if (openTJ) openTJ.addEventListener('click', ()=>showTJ(true));
                           if (closeTJ) closeTJ.addEventListener('click', ()=>showTJ(false));
                           if (cancelTJ) cancelTJ.addEventListener('click', ()=>showTJ(false));
                           if (modalTJ) modalTJ.addEventListener('click', (e)=>{ if(e.target === modalTJ) showTJ(false); });

                          const modalMat = document.getElementById('modalTambahMaterial');
                          const openMat = document.getElementById('btnOpenAddMaterial');
                          const closeMat = document.getElementById('btnCloseAddMaterial');
                          const cancelMat = document.getElementById('btnCancelAddMaterial');
                          function showMat(s){ if(modalMat){ modalMat.style.display = s ? 'flex' : 'none'; } }
                          if (openMat) openMat.addEventListener('click', ()=>showMat(true));
                          if (closeMat) closeMat.addEventListener('click', ()=>showMat(false));
                          if (cancelMat) cancelMat.addEventListener('click', ()=>showMat(false));
                          if (modalMat) modalMat.addEventListener('click', (e)=>{ if(e.target === modalMat) showMat(false); });

                          // Aktifkan input harga setelah opsi dipilih
                          const pricingForms = document.querySelectorAll('.pricing-form');
                          pricingForms.forEach((form)=>{
                            const select = form.querySelector('.pricing-select');
                            const perM2 = form.querySelector('.price-per-m2');
                            const perUnit = form.querySelector('.price-per-unit');
                            const priceInput = form.querySelector('.price-value');
                            const priceRow = priceInput ? priceInput.closest('.price-row') : null;
                            if (!select) return;
                          const syncState = ()=>{
                            const val = select.value;
                            if (!val) {
                              if (priceRow) { priceRow.style.display = 'none'; }
                              if (priceInput) {
                                priceInput.disabled = true;
                                priceInput.required = false;
                                priceInput.value = '';
                                priceInput.placeholder = 'Pilih jenis harga dulu';
                              }
                              if (perM2) { perM2.value = ''; }
                              if (perUnit) { perUnit.value = ''; }
                              return;
                            }
                            if (priceRow) { priceRow.style.display = ''; }
                            if (priceInput) {
                              priceInput.disabled = false;
                              priceInput.required = true;
                              if (val === 'per_unit') {
                                priceInput.placeholder = 'Masukkan harga per unit';
                                if (perUnit && perUnit.value !== '') {
                                  priceInput.value = perUnit.value;
                                }
                                if (perM2) { perM2.value = ''; }
                              } else if (val === 'per_m2') {
                                priceInput.placeholder = 'Masukkan harga per m²';
                                if (perM2 && perM2.value !== '') {
                                  priceInput.value = perM2.value;
                                }
                                if (perUnit) { perUnit.value = ''; }
                              }
                            }
                          };
                          syncState();
                          select.addEventListener('change', syncState);
                          form.addEventListener('submit', (e)=>{
                              if (!select.value || !priceInput || (priceInput.value.trim() === '' && !priceInput.disabled && (select.value === 'per_unit' || select.value === 'per_m2'))) {
                                e.preventDefault();
                                alert('Silakan pilih jenis harga dan isi harga terlebih dahulu.');
                                if (!select.value) { select.focus(); } else { priceInput.focus(); }
                                return;
                              }
                              const val = select.value;
                              const priceVal = priceInput.value.trim();
                              if (val === 'per_m2') {
                                if (perM2) perM2.value = priceVal;
                                if (perUnit) perUnit.value = '';
                              } else if (val === 'per_unit') {
                                if (perUnit) perUnit.value = (priceVal || perUnit.value || '0');
                                if (perM2) perM2.value = '';
                              }
                            });
                          });
                        })();
                    </script>
                    <?php if ($tab === 'chat'): ?>
                    <script>
                        // Beri konteks untuk skrip chat admin.
                        const adminId = <?php echo (int)$admin_id; ?>;
                        let currentUserId = null;
                    </script>
                    <script src="chat/admin_chat.js"></script>
                    <?php endif; ?>
                    <?php if ($tab === 'histori'): ?>
                    <script>
                        async function exportToExcel() {
                            try {
                                const response = await fetch('export_history_excel.php?format=json');
                                const histori_list = await response.json();

                                const data = [
                                    ['LAPORAN HISTORI PESANAN'],
                                    ['Jasa Las Modern - Bengkel Las & Pengelasan'],
                                    ['Laporan Pesanan Selesai - ' + new Date().toLocaleDateString('id-ID')],
                                    [],
                                    ['No', 'ID Pesanan', 'Tanggal', 'Pemesan', 'Jenis Jasa', 'Total Harga', 'Status']
                                ];

                                histori_list.forEach((histori, index) => {
                                    data.push([
                                        index + 1,
                                        '#' + histori.id_pesanan,
                                        new Date(histori.tanggal_pesan).toLocaleDateString('id-ID'),
                                        histori.nama_lengkap || histori.username,
                                        histori.nama_jasa,
                                        parseInt(histori.total_harga),
                                        'Selesai'
                                    ]);
                                });

                                const total_pendapatan = histori_list.reduce((sum, h) => sum + parseInt(h.total_harga), 0);
                                const rata_rata = histori_list.length > 0 ? total_pendapatan / histori_list.length : 0;

                                data.push([], ['RINGKASAN LAPORAN']);
                                data.push(['Total Pesanan Selesai:', histori_list.length + ' pesanan']);
                                data.push(['Total Pendapatan:', total_pendapatan]);
                                data.push(['Rata-rata per Pesanan:', rata_rata]);
                                data.push(['Tanggal Laporan:', new Date().toLocaleString('id-ID')]);

                                const wb = XLSX.utils.book_new();
                                const ws = XLSX.utils.aoa_to_sheet(data);

                                if (!ws['!cols']) ws['!cols'] = [];
                                ws['!cols'][0] = { width: 5 };
                                ws['!cols'][1] = { width: 12 };
                                ws['!cols'][2] = { width: 12 };
                                ws['!cols'][3] = { width: 20 };
                                ws['!cols'][4] = { width: 15 };
                                ws['!cols'][5] = { width: 15 };
                                ws['!cols'][6] = { width: 10 };

                                XLSX.utils.book_append_sheet(wb, ws, 'Histori Pesanan');
                                XLSX.writeFile(wb, 'laporan_histori_pesanan_' + new Date().toISOString().split('T')[0] + '.xlsx');

                            } catch (error) {
                                console.error('Error exporting to Excel:', error);
                                alert('Terjadi kesalahan saat mengexport Excel. Silakan coba lagi.');
                            }
                        }
                    </script>
                    <?php endif; ?>

                </section>
            </div>
        </div>
    </main>

</body>
</html>

