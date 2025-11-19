# Ikhtisar Sistem
- Website jasa las ini menyediakan katalog jasa (mis. kanopi, pagar) yang dapat dipilih pelanggan, menampilkan estimasi harga per meter/per unit, menerima detail order dan bukti pembayaran DP, serta memperlihatkan progres pengerjaan melalui dashboard user (`index.php`, `detail_produk.php`, `checkout.php`, `script.js`).
- Admin mengelola pesanan, memverifikasi DP, memperbarui progress, mengatur daftar jasa & harga material, meninjau histori serta ekspor laporan (`admin.php`, `admin_history.php`, `export_history_pdf.php`, `export_history_excel.php`).
- Komunikasi real-time user-admin tersedia lewat widget chat yang menuliskan pesan ke tabel `chat_sessions` dan `chat_messages` (`partials/chat_widget.php`, `chat/*.php`, `admin_chat.php`).
- Daftar aktor:
  - **User** – Pendaftar akun baru, login, memilih jasa, menghitung estimasi, membuat pesanan, mengunggah bukti DP, memantau status & chat.
  - **Admin** – Login ke panel admin untuk memverifikasi DP, menolak/menyetujui pesanan, memperbarui progress %, mengelola jasa & harga material, melihat histori & laporan, dan merespons chat pelanggan.
  - **Sistem (Aplikasi Web)** – Kode PHP/JS yang menangani validasi (CSRF, sanitasi, upload), menghitung biaya sesuai dimensi/material (`config.php`, `script.js`), dan memicu aksi database/file-system.
  - **Database MySQL** – Menyimpan entitas `users`, `jasa`, `material_prices`, `pesanan`, `chat_sessions`, `chat_messages` (skema lengkap di `database.sql`), termasuk status `pesanan` (`Menunggu DP` → `Menunggu Verifikasi` → `Dalam Proses` → `Selesai/Ditolak`).
- Fitur utama yang teridentifikasi:
  - Registrasi & login aman dengan hash password, rate limit sederhana, dan CSRF token (`register.php`, `login.php`, helper di `config.php`).
  - Dashboard user untuk pengelolaan profil, pencarian jasa, serta daftar pesanan & status progres (`index.php`).
  - Estimasi biaya interaktif per meter / per unit beserta pilihan material (`detail_produk.php`, `script.js`, `material_prices`).
  - Pembuatan pesanan + upload bukti DP; file tervalidasi jenis/ukuran lalu dipindahkan ke `uploads/bukti_dp/` dan status di-update (`checkout.php`).
  - Panel admin dengan aksi verifikasi/tolak, update progress percent, CRUD jasa & material, filter tab pesanan/produk/histori/chat (`admin.php`).
  - Modul histori & ekspor laporan selesai ke PDF/Excel (`admin_history.php`, `export_history_pdf.php`, `export_history_excel.php`).
  - Chat widget user dan panel chat admin, keduanya memanfaatkan endpoint `chat/fetch_messages.php`, `chat/send_message.php`, `chat/update_read_status.php`.

# 1. Flow: User membuat pesanan baru sampai diverifikasi admin

## 1.1 Narasi Singkat
User yang telah login membuka daftar jasa (`index.php?view=produk`) lalu memilih salah satu item untuk melihat detail (`detail_produk.php?id=...`). Di sana user menghitung estimasi biaya berdasarkan dimensi/jumlah dan memilih material. Setelah yakin, user mengirim form ke `checkout.php`, backend menyimpan baris baru pada `pesanan` dengan status awal **Menunggu DP** dan mengalihkan ke halaman upload DP. User mengunggah bukti transfer; sistem memvalidasi file lalu mengubah status menjadi **Menunggu Verifikasi**. Admin masuk ke `admin.php`, meninjau pesanan yang menunggu, dan menekan tombol verifikasi untuk mengubah status menjadi **Dalam Proses** (atau menolak jika bukti tidak sah). Status & progress kemudian terlihat oleh user di tab Pesanan (`index.php?view=pesanan`).

## 1.2 Tabel Langkah Sequence
| No | Aktor Pengirim | Aktor Penerima | Pesan / Aksi | Keterangan Teknis (file & fungsi terkait) |
| --- | --- | --- | --- | --- |
| 1 | User | WebApp | Submit form login | `login.php` memanggil `verify_csrf()`, `password_verify()` dan `session_regenerate_id()` sebelum mengarahkan user ke `index.php`. |
| 2 | WebApp | Database | Query kredensial | `SELECT id_user, role FROM users WHERE username=?` pada tabel `users`. |
| 3 | User | WebApp | Navigasi katalog | `index.php?view=produk` memuat daftar `jasa` + range `material_prices` sesuai filter pencarian. |
| 4 | WebApp | Database | Ambil data jasa/material | `SELECT * FROM jasa` dan `SELECT MIN/MAX price_per_m2 FROM material_prices` untuk estimasi tampilan. |
| 5 | User | WebApp | Buka detail jasa | GET `detail_produk.php?id=...` mengambil 1 record `jasa` + list `material_prices`, lalu `script.js` menghitung estimasi lokal. |
| 6 | User | WebApp | Kirim form pemesanan | POST ke `checkout.php` berisi `id_jasa`, dimensi/jumlah, `id_material`, `csrf_token`. |
| 7 | WebApp | Database | Insert pesanan baru | `INSERT INTO pesanan (...) VALUES ...` mengisi snapshot harga (`harga_per_meter_saat_ini`, `total_harga`) dan status default **Menunggu DP** (`checkout.php`). |
| 8 | WebApp | User | Redirect ke upload DP | `checkout.php` mengarahkan ke `checkout.php?order_id=...` untuk menampilkan ringkasan pesanan. |
| 9 | User | WebApp | Upload bukti DP | Form POST dengan `order_id` & file `bukti_dp`; validasi ukuran/tipe & `verify_csrf()` dijalankan. |
|10 | WebApp | File System | Simpan file DP | `move_uploaded_file()` memindahkan bukti ke `uploads/bukti_dp/<random>.{jpg|png|pdf}`. |
|11 | WebApp | Database | Update status -> Menunggu Verifikasi | `UPDATE pesanan SET bukti_dp=?, status_pesanan='Menunggu Verifikasi' WHERE id_pesanan=? AND id_user=?`. |
|12 | Admin | WebApp | Tinjau pesanan pending | `admin.php` tab Pesanan menampilkan pesanan status Menunggu DP/Verifikasi dengan aksi `verify`/`reject`. |
|13 | WebApp | Database | Ambil status saat ini | `SELECT status_pesanan FROM pesanan WHERE id_pesanan=?` sebelum aksi admin dijalankan. |
|14 | Admin | WebApp | Klik Verifikasi | POST `admin.php` dengan `action=verify`, `order_id`, `csrf_token`. |
|15 | WebApp | Database | Update status -> Dalam Proses | `UPDATE pesanan SET status_pesanan='Dalam Proses', progress_percent=0 WHERE id_pesanan=?` (atau `Ditolak` untuk aksi reject). |
|16 | User | WebApp | Lihat tab Pesanan | `index.php?view=pesanan` mengambil data `pesanan` user + `nama_jasa` untuk menampilkan status terbaru dan progress bar. |

## 1.3 Skeleton Sequence Diagram (Mermaid)
```mermaid
sequenceDiagram
    actor User
    actor Admin
    participant WebApp as PHP WebApp
    participant DB as MySQL

    User->>WebApp: Login (login.php + CSRF)
    WebApp->>DB: SELECT users
    User->>WebApp: Pilih jasa (index.php → detail_produk.php)
    WebApp->>DB: SELECT jasa/material_prices
    User->>WebApp: Submit form order (checkout.php)
    WebApp->>DB: INSERT pesanan (status Menunggu DP)
    WebApp-->>User: Redirect ke checkout.php?order_id=...
    User->>WebApp: Upload bukti DP
    WebApp->>DB: UPDATE pesanan set bukti_dp, status=Menunggu Verifikasi
    Admin->>WebApp: Review pesanan (admin.php)
    WebApp->>DB: SELECT status_pesanan
    Admin->>WebApp: Aksi verifikasi
    WebApp->>DB: UPDATE pesanan set status=Dalam Proses/progress=0
    WebApp-->>User: Status terbaru muncul di index.php?view=pesanan
```
