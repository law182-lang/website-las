<?php
include 'config.php';

// Cek jika user sudah login
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'user') {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];

// Ambil ID pesanan dari GET
if (!isset($_GET['order_id'])) {
    header("Location: profil.php");
    exit;
}

$order_id = intval($_GET['order_id']);

// Ambil data pesanan
$stmt_order = $conn->prepare("
    SELECT p.*, j.nama_jasa, u.nama_lengkap, u.email, u.alamat, u.no_hp
    FROM pesanan p
    JOIN jasa j ON p.id_jasa = j.id_jasa
    JOIN users u ON p.id_user = u.id_user
    WHERE p.id_pesanan = ? AND p.id_user = ? AND p.status_pesanan = 'Selesai'
");
$stmt_order->bind_param("ii", $order_id, $user_id);
$stmt_order->execute();
$pesanan = $stmt_order->get_result()->fetch_assoc();
$stmt_order->close();
$conn->close();

if (!$pesanan) {
    header("Location: profil.php");
    exit;
}

// Include TCPDF
require_once('vendor/tcpdf/tcpdf.php');

// Extend TCPDF untuk custom header/footer
class InvoicePDF extends TCPDF {
    public function Header() {
        // Logo atau header
        $this->SetFont('helvetica', 'B', 20);
        $this->Cell(0, 15, 'INVOICE PELUNASAN', 0, false, 'C', 0, '', 0, false, 'M', 'M');
        $this->Ln(10);
        $this->SetFont('helvetica', '', 12);
        $this->Cell(0, 10, 'Jasa Las Modern - Bengkel Las & Pengelasan', 0, false, 'C', 0, '', 0, false, 'M', 'M');
        $this->Ln(5);
        $this->Cell(0, 10, 'Jl. Contoh No. 123, Kota, Indonesia | Telp: 08123456789', 0, false, 'C', 0, '', 0, false, 'M', 'M');
        $this->Ln(15);
    }

    public function Footer() {
        $this->SetY(-25);
        $this->SetFont('helvetica', 'I', 10);
        $this->Cell(0, 8, 'Terima kasih telah menggunakan jasa kami. Pesanan akan selesai setelah konfirmasi pembayaran', 0, 1, 'C');
        $this->SetFont('helvetica', 'I', 8);
        $this->Cell(0, 10, 'Halaman '.$this->getAliasNumPage().'/'.$this->getAliasNbPages(), 0, false, 'C', 0, '', 0, false, 'T', 'M');
    }
}

// Buat PDF baru
$pdf = new InvoicePDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);

// Set informasi dokumen
$pdf->SetCreator(PDF_CREATOR);
$pdf->SetAuthor('Jasa Las Modern');
$pdf->SetTitle('Invoice Pelunasan #' . $pesanan['id_pesanan']);
$pdf->SetSubject('Invoice Pelunasan Jasa Las');

// Set margins
$pdf->SetMargins(15, 40, 15);
$pdf->SetHeaderMargin(10);
$pdf->SetFooterMargin(10);

// Set auto page breaks
$pdf->SetAutoPageBreak(TRUE, 25);

// Tambah halaman
$pdf->AddPage();

// Set font
$pdf->SetFont('helvetica', '', 11);

// Informasi Invoice
$pdf->SetFont('helvetica', 'B', 14);
$pdf->Cell(0, 10, 'INVOICE PELUNASAN', 0, 1, 'L');
$pdf->Ln(5);

$pdf->SetFont('helvetica', '', 11);
$pdf->Cell(50, 8, 'No. Invoice:', 0, 0);
$pdf->Cell(0, 8, '#' . $pesanan['id_pesanan'], 0, 1);

$pdf->Cell(50, 8, 'Tanggal:', 0, 0);
$pdf->Cell(0, 8, date('d F Y', strtotime($pesanan['tanggal_pesan'])), 0, 1);

$pdf->Cell(50, 8, 'Status:', 0, 0);
$pdf->Cell(0, 8, 'Selesai - Siap Pelunasan', 0, 1);
$pdf->Ln(10);

// Informasi Customer
$pdf->SetFont('helvetica', 'B', 12);
$pdf->Cell(0, 8, 'Informasi Customer:', 0, 1);
$pdf->SetFont('helvetica', '', 11);

$pdf->Cell(50, 8, 'Nama:', 0, 0);
$pdf->Cell(0, 8, htmlspecialchars($pesanan['nama_lengkap']), 0, 1);

$pdf->Cell(50, 8, 'Email:', 0, 0);
$pdf->Cell(0, 8, htmlspecialchars($pesanan['email']), 0, 1);

$pdf->Cell(50, 8, 'No. HP:', 0, 0);
$pdf->Cell(0, 8, htmlspecialchars($pesanan['no_hp']), 0, 1);

$pdf->Cell(50, 8, 'Alamat:', 0, 0);
$pdf->MultiCell(0, 8, htmlspecialchars($pesanan['alamat']), 0, 1);
$pdf->Ln(10);

// Detail Pesanan
$pdf->SetFont('helvetica', 'B', 12);
$pdf->Cell(0, 8, 'Detail Pesanan:', 0, 1);
$pdf->SetFont('helvetica', '', 11);

$pdf->Cell(50, 8, 'Jenis Jasa:', 0, 0);
$pdf->Cell(0, 8, htmlspecialchars($pesanan['nama_jasa']), 0, 1);

$pdf->Cell(50, 8, 'Dimensi:', 0, 0);
$dimensi = 'Panjang: ' . $pesanan['panjang'] . 'm';
if ($pesanan['lebar'] > 0) $dimensi .= ' | Lebar: ' . $pesanan['lebar'] . 'm';
if ($pesanan['tinggi'] > 0) $dimensi .= ' | Tinggi: ' . $pesanan['tinggi'] . 'm';
$pdf->Cell(0, 8, $dimensi, 0, 1);
$pdf->Ln(10);

// Tabel Harga
$pdf->SetFont('helvetica', 'B', 11);
$pdf->SetFillColor(240, 240, 240);

// Header tabel
$pdf->Cell(100, 10, 'Deskripsi', 1, 0, 'L', 1);
$pdf->Cell(40, 10, 'Qty', 1, 0, 'C', 1);
$pdf->Cell(50, 10, 'Harga', 1, 1, 'R', 1);

$pdf->SetFont('helvetica', '', 11);

// Baris DP
$pdf->Cell(100, 10, 'Down Payment (50%)', 1, 0, 'L');
$pdf->Cell(40, 10, '1', 1, 0, 'C');
$pdf->Cell(50, 10, 'Rp ' . number_format($pesanan['total_harga'] * 0.5, 0, ',', '.'), 1, 1, 'R');

// Baris Pelunasan
$pdf->Cell(100, 10, 'Pelunasan (50%)', 1, 0, 'L');
$pdf->Cell(40, 10, '1', 1, 0, 'C');
$pdf->Cell(50, 10, 'Rp ' . number_format($pesanan['total_harga'] * 0.5, 0, ',', '.'), 1, 1, 'R');

// Total
$pdf->SetFont('helvetica', 'B', 11);
$pdf->Cell(140, 10, 'TOTAL PELUNASAN', 1, 0, 'R', 1);
$pdf->Cell(50, 10, 'Rp ' . number_format($pesanan['total_harga'], 0, ',', '.'), 1, 1, 'R', 1);
$pdf->Ln(15);

// Instruksi Pembayaran
$pdf->SetFont('helvetica', 'B', 12);
$pdf->Cell(0, 8, 'Instruksi Pembayaran:', 0, 1);
$pdf->SetFont('helvetica', '', 11);

$pdf->MultiCell(0, 8, "Silakan lakukan pembayaran pelunasan sebesar Rp " . number_format($pesanan['total_harga'] * 0.5, 0, ',', '.') . " ke rekening berikut:\n\n- Bank BCA: 1234567890 (A/N Bengkel Las Modern)\n- Dana: 08996238404 (A/N Admin Jasa Las)\n\nSetelah pembayaran, harap konfirmasi ke admin untuk menyelesaikan pesanan.", 0, 'L');
$pdf->Ln(10);


// Output PDF
$pdf->Output('invoice_pelunasan_' . $pesanan['id_pesanan'] . '.pdf', 'D');
exit;
?>
