<?php
include 'config.php';

// Cek jika user adalah Admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: login.php");
    exit;
}
$username = $_SESSION['username'];

// Logika untuk filter tanggal, jenis jasa, dll.
// (Untuk saat ini, kita tampilkan semua riwayat)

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
while ($row = $result_history->fetch_assoc()) {
    $histori_list[] = $row;
}
$stmt_history->close();
$conn->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - Histori & Laporan</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <!-- SheetJS CDN -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
</head>
<body>

    <header class="site-header">
        <div class="container header-inner">
            <a href="admin.php" class="brand">Admin <span>Jasa Las</span></a>
            <div class="top-actions">
                <span class="welcome-user">Admin: <?php echo htmlspecialchars($username); ?></span>
                <form action="logout.php" method="POST" style="display:inline-block; margin:0;">
                    <?php echo csrf_input(); ?>
                    <button type="submit" class="btn ghost small">Logout</button>
                </form>
            </div>
        </div>
    </header>

    <main>
        <div class="container">
            <div class="admin-wrap">
                <!-- Admin Sidebar -->
                <aside class="admin-side">
                    <button onclick="location.href='admin.php'">Manajemen Pesanan</button>
                    <button class="active" onclick="location.href='admin_history.php'">Histori & Laporan</button>
                    <button onclick="location.href='admin_chat.php'">Chat Pelanggan</button>
                </aside>
                
                <!-- Admin Main Content -->
                <section class="admin-main">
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

                </section>
            </div>
        </div>
    </main>

    <script>
        async function exportToExcel() {
            try {
                // Ambil data dari database via AJAX
                const response = await fetch('export_history_excel.php?format=json');
                const histori_list = await response.json();

                // Siapkan data untuk Excel
                const data = [
                    ['LAPORAN HISTORI PESANAN'],
                    ['Jasa Las Modern - Bengkel Las & Pengelasan'],
                    ['Laporan Pesanan Selesai - ' + new Date().toLocaleDateString('id-ID')],
                    [], // Baris kosong
                    ['No', 'ID Pesanan', 'Tanggal', 'Pemesan', 'Jenis Jasa', 'Total Harga', 'Status']
                ];

                // Tambahkan data histori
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

                // Tambahkan ringkasan
                const total_pendapatan = histori_list.reduce((sum, h) => sum + parseInt(h.total_harga), 0);
                const rata_rata = histori_list.length > 0 ? total_pendapatan / histori_list.length : 0;

                data.push([], ['RINGKASAN LAPORAN']);
                data.push(['Total Pesanan Selesai:', histori_list.length + ' pesanan']);
                data.push(['Total Pendapatan:', total_pendapatan]);
                data.push(['Rata-rata per Pesanan:', rata_rata]);
                data.push(['Tanggal Laporan:', new Date().toLocaleString('id-ID')]);

                // Buat workbook dan worksheet
                const wb = XLSX.utils.book_new();
                const ws = XLSX.utils.aoa_to_sheet(data);

                // Style untuk header
                if (!ws['!cols']) ws['!cols'] = [];
                ws['!cols'][0] = { width: 5 }; // No
                ws['!cols'][1] = { width: 12 }; // ID Pesanan
                ws['!cols'][2] = { width: 12 }; // Tanggal
                ws['!cols'][3] = { width: 20 }; // Pemesan
                ws['!cols'][4] = { width: 15 }; // Jenis Jasa
                ws['!cols'][5] = { width: 15 }; // Total Harga
                ws['!cols'][6] = { width: 10 }; // Status

                // Tambahkan worksheet ke workbook
                XLSX.utils.book_append_sheet(wb, ws, 'Histori Pesanan');

                // Download file
                XLSX.writeFile(wb, 'laporan_histori_pesanan_' + new Date().toISOString().split('T')[0] + '.xlsx');

            } catch (error) {
                console.error('Error exporting to Excel:', error);
                alert('Terjadi kesalahan saat mengexport Excel. Silakan coba lagi.');
            }
        }
    </script>
</body>
</html>
