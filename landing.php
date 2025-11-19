<?php
// Halaman publik yang dilihat pengunjung sebelum login
include 'config.php';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Selamat Datang di Bengkel Las Kami</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body>

    <header class="site-header">
        <div class="container header-inner">
            <a href="landing.php" class="brand">Jasa Las <span>Modern</span></a>
            <div class="top-actions">
                <a href="login.php" class="btn primary">Login</a>
                <a href="register.php" class="btn ghost">Daftar</a>
            </div>
        </div>
    </header>

    <main>
        <div class="container">
            <!-- Hero Section -->
            <div class="hero">
                <div class="hero-left">
                    <h1>Layanan Las Profesional</h1>
                    <p>Mewujudkan desain impian Anda dengan kualitas pengerjaan besi terbaik. Cepat, presisi, dan terpercaya.</p>
                </div>
                <div class="hero-right">
                    <a href="register.php" class="btn primary">Mulai Proyek Anda</a>
                </div>
            </div>

            <!-- Profile/About Us Section -->
            <div class="profile-section card-like">
                <img src="https://placehold.co/800x400/0b5ed7/white?text=Bengkel+Kami" alt="Foto Bengkel Las" class="profile-img">
                <div class="profile-info">
                    <h2>Tentang Kami</h2>
                    <p>Bengkel Las kami didirikan pada tahun 2010 oleh sekelompok ahli las yang berpengalaman. Awalnya dimulai sebagai usaha kecil, kami berkembang menjadi penyedia jasa las terpercaya. Dengan fokus pada kualitas dan inovasi, kami telah melayani ribuan pelanggan untuk berbagai kebutuhan las, dari konstruksi hingga reparasi.</p>
                </div>
            </div>

            <!-- Featured Services -->
            <h2 class="section-title">Layanan Unggulan Kami</h2>
            <div class="grid small-grid">
                <?php
                // Ambil 4 jasa unggulan dari DB
                $result = $conn->query("SELECT * FROM jasa LIMIT 4");
                while($row = $result->fetch_assoc()):
                ?>
                <div class="card">
                    <img src="https://placehold.co/300x200/eee/333?text=<?php echo htmlspecialchars($row['nama_jasa']); ?>" alt="<?php echo htmlspecialchars($row['nama_jasa']); ?>">
                    <div class="info">
                        <div class="title"><?php echo htmlspecialchars($row['nama_jasa']); ?></div>
                        <div class="meta"><?php echo htmlspecialchars(substr($row['deskripsi'], 0, 50)) . '...'; ?></div>
                        <div class="price">Mulai dari Rp <?php echo number_format($row['harga_per_meter'], 0, ',', '.'); ?>/m</div>
                    </div>
                </div>
                <?php endwhile; ?>
            </div>

        </div>
    </main>

    <footer>
        <div class="container">
            Bengkel Las &copy; <?php echo date('Y'); ?>. All rights reserved.
        </div>
    </footer>

</body>
</html>