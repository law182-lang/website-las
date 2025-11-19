--
-- Struktur Database untuk: `db_jasa_las`
--

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";

--
-- Database: `db_jasa_las`
--

-- --------------------------------------------------------

--
-- Struktur tabel `users`
--

CREATE TABLE `users` (
  `id_user` int(11) NOT NULL AUTO_INCREMENT,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `email` varchar(100) NOT NULL,
  `nama_lengkap` varchar(100) DEFAULT NULL,
  `alamat` text DEFAULT NULL,
  `no_hp` varchar(15) DEFAULT NULL,
  `role` enum('user','admin') NOT NULL DEFAULT 'user',
  PRIMARY KEY (`id_user`),
  UNIQUE KEY `username` (`username`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Data untuk tabel `users` (Admin default)
--

INSERT INTO `users` (`id_user`, `username`, `password`, `email`, `nama_lengkap`, `alamat`, `no_hp`, `role`) VALUES
(1, 'admin', '$2y$10$fW.fC.sD0C0K5..1J.5.e.KBgqvygHhGfE6Yv71K.j5jZp6.xPq.K', 'admin@jasa_las.com', 'Administrator', 'Kantor Pusat', '08123456789', 'admin');
-- Password admin default adalah: admin123

-- --------------------------------------------------------

--
-- Struktur tabel `jasa`
--

CREATE TABLE `jasa` (
  `id_jasa` int(11) NOT NULL AUTO_INCREMENT,
  `nama_jasa` varchar(100) NOT NULL,
  `deskripsi` text NOT NULL,
  `gambar_jasa` varchar(255) NOT NULL DEFAULT 'placeholder.jpg',
  `pricing_type` enum('per_m2','per_unit') NOT NULL DEFAULT 'per_m2',
  `harga_per_meter` decimal(10,2) NOT NULL DEFAULT 0.00,
  `unit_price` decimal(10,2) DEFAULT NULL,
  PRIMARY KEY (`id_jasa`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Data untuk tabel `jasa`
--

INSERT INTO `jasa` (`id_jasa`, `nama_jasa`, `deskripsi`, `gambar_jasa`, `pricing_type`, `harga_per_meter`, `unit_price`) VALUES
(1, 'Kanopi', 'Pembuatan kanopi dari besi/aluminium/baja ringan. Harga per m2 mengikuti bahan.', 'kanopi.jpg', 'per_m2', 0.00, 0.00),
(2, 'Pagar', 'Pembuatan pagar rumah minimalis/modern/klasik. Harga per m2 mengikuti bahan.', 'pagar.jpg', 'per_m2', 0.00, 0.00),
(3, 'Pintu Lipat Ruko', 'Pembuatan pintu lipat ruko sesuai kebutuhan. Harga per m2 mengikuti bahan.', 'pintu_lipat.jpg', 'per_m2', 0.00, 0.00),
(4, 'Pintu Harmonika', 'Pembuatan pintu harmonika. Harga per m2 mengikuti bahan.', 'pintu_harmonika.jpg', 'per_m2', 0.00, 0.00),
(5, 'Pintu Sliding', 'Pembuatan pintu sliding. Harga per m2 mengikuti bahan.', 'pintu_sliding.jpg', 'per_m2', 0.00, 0.00),
(6, 'Tralis', 'Pembuatan tralis jendela & pintu. Harga per m2 mengikuti bahan.', 'tralis.jpg', 'per_m2', 0.00, 0.00),
(7, 'Kenalpot motor', 'Pembuatan/perbaikan kenalpot motor. Harga per unit.', 'kenalpot.jpg', 'per_unit', 0.00, 35000.00);

-- --------------------------------------------------------

--
-- Daftar harga bahan per m2 (referensi)
--

CREATE TABLE `material_prices` (
  `id_material` int(11) NOT NULL AUTO_INCREMENT,
  `material` varchar(50) NOT NULL, -- Contoh: Besi Hollow 4x4
  `price_per_m2` decimal(10,2) NOT NULL,
  PRIMARY KEY (`id_material`),
  UNIQUE KEY `uq_material` (`material`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `material_prices` (`id_material`, `material`, `price_per_m2`) VALUES
(1, 'Besi', 165000.00),
(2, 'Aluminium', 150000.00),
(3, 'Stainless', 140000.00),
(4, 'Baja Ringan', 155000.00);

-- --------------------------------------------------------

--
-- Struktur tabel `pesanan`
--

CREATE TABLE `pesanan` (
  `id_pesanan` int(11) NOT NULL AUTO_INCREMENT,
  `id_user` int(11) NOT NULL,
  `id_jasa` int(11) NOT NULL,
  `id_material` int(11) DEFAULT NULL,
  -- Dimensi
  `panjang` decimal(10,2) DEFAULT NULL,
  `lebar` decimal(10,2) DEFAULT NULL,
  `tinggi` decimal(10,2) DEFAULT NULL,
  `jumlah` int(11) NOT NULL DEFAULT 0,
  -- Snapshot Harga
  `harga_per_meter_saat_ini` decimal(10,2) NOT NULL DEFAULT 0.00, 
  `total_harga` decimal(10,2) NOT NULL,
  -- Status Pesanan
  `status_pesanan` enum('Menunggu DP','Menunggu Verifikasi','Dalam Proses','Selesai','Ditolak') NOT NULL DEFAULT 'Menunggu DP',
  `bukti_dp` varchar(255) DEFAULT NULL,
  `progress_percent` int(3) NOT NULL DEFAULT 0,
  `tanggal_pesan` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),

  PRIMARY KEY (`id_pesanan`),
  INDEX `idx_user` (`id_user`),
  INDEX `idx_jasa` (`id_jasa`),
  INDEX `idx_material` (`id_material`),
  CONSTRAINT `fk_pesanan_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE CASCADE,
  CONSTRAINT `fk_pesanan_jasa` FOREIGN KEY (`id_jasa`) REFERENCES `jasa` (`id_jasa`) ON DELETE RESTRICT,
  CONSTRAINT `fk_pesanan_material` FOREIGN KEY (`id_material`) REFERENCES `material_prices` (`id_material`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Struktur tabel `chat_messages`
--

CREATE TABLE `chat_messages` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `session_id` int(11) NOT NULL,
  `sender_id` int(11) NOT NULL,
  `receiver_id` int(11) NOT NULL,
  `message` text NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `status` enum('sent','delivered','read') DEFAULT 'sent',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Struktur tabel `chat_sessions`
--

CREATE TABLE `chat_sessions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `admin_id` int(11) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Indeks/relasi chat
--
ALTER TABLE `chat_messages`
  ADD KEY `session_id` (`session_id`);

ALTER TABLE `chat_sessions`
  ADD KEY `user_id` (`user_id`);

COMMIT;
