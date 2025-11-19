<?php
include 'config.php';

// Cek jika user adalah Admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: login.php");
    exit;
}

// Ambil data histori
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

// Include TCPDF
require_once('vendor/tcpdf/tcpdf.php');

// Extend TCPDF untuk custom header/footer
class HistoryPDF extends TCPDF {
    public function Header() {
        // Logo atau header
        $this->SetFont('helvetica', 'B', 20);
        $this->Cell(0, 15, 'LAPORAN HISTORI PESANAN', 0, false, 'C', 0, '', 0, false, 'M', 'M');
        $this->Ln(10);
        $this->SetFont('helvetica', '', 12);
        $this->Cell(0, 10, 'Jasa Las Modern - Bengkel Las & Pengelasan', 0, false, 'C', 0, '', 0, false, 'M', 'M');
        $this->Ln(5);
        $this->Cell(0, 10, 'Laporan Pesanan Selesai - ' . date('d F Y'), 0, false, 'C', 0, '', 0, false, 'M', 'M');
        $this->Ln(15);
    }

    public function Footer() {
        $this->SetY(-25);
        $this->SetFont('helvetica', 'I', 10);
        $this->Cell(0, 8, 'Laporan ini dihasilkan secara otomatis oleh sistem Jasa Las Modern.', 0, 1, 'C');
        $this->Cell(0, 8, 'Dokumen ini bersifat resmi dan dapat digunakan untuk keperluan administrasi.', 0, 1, 'C');
        $this->SetFont('helvetica', 'I', 8);
        $this->Cell(0, 10, 'Halaman '.$this->getAliasNumPage().'/'.$this->getAliasNbPages(), 0, false, 'C', 0, '', 0, false, 'T', 'M');
    }
}

// Buat PDF baru
$pdf = new HistoryPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, 'A4', true, 'UTF-8', false);

// Set informasi dokumen
$pdf->SetCreator(PDF_CREATOR);
$pdf->SetAuthor('Jasa Las Modern');
$pdf->SetTitle('Laporan Histori Pesanan Selesai');
$pdf->SetSubject('Laporan Histori Pesanan');

// Set margins
$pdf->SetMargins(15, 40, 15);
$pdf->SetHeaderMargin(10);
$pdf->SetFooterMargin(10);

// Set auto page breaks
$pdf->SetAutoPageBreak(TRUE, 25);

// Tambah halaman
$pdf->AddPage();

// Set font
$pdf->SetFont('helvetica', '', 10);

// Header tabel
$pdf->SetFont('helvetica', 'B', 11);
$pdf->SetFillColor(240, 240, 240);

// Header tabel
$header = array('No', 'ID Pesanan', 'Tanggal', 'Pemesan', 'Jenis Jasa', 'Total Harga', 'Status');

// Lebar kolom (adjusted to fit within margins, total 170mm)
$w = array(10, 20, 25, 35, 30, 30, 20);

// Header
for($i = 0; $i < count($header); $i++) {
    $pdf->Cell($w[$i], 10, $header[$i], 1, 0, 'C', 1);
}
$pdf->Ln();

// Data tabel
$pdf->SetFont('helvetica', '', 9);
$no = 1;
$total_pendapatan = 0;

if (!empty($histori_list)) {
    foreach ($histori_list as $histori) {
        $pdf->Cell($w[0], 8, $no++, 1, 0, 'C');
        $pdf->Cell($w[1], 8, '#' . $histori['id_pesanan'], 1, 0, 'L');
        $pdf->Cell($w[2], 8, date('d/m/Y', strtotime($histori['tanggal_pesan'])), 1, 0, 'C');
        $pdf->Cell($w[3], 8, htmlspecialchars($histori['nama_lengkap'] ?: $histori['username']), 1, 0, 'L');
        $pdf->Cell($w[4], 8, htmlspecialchars($histori['nama_jasa']), 1, 0, 'L');
        $pdf->Cell($w[5], 8, 'Rp ' . number_format($histori['total_harga'], 0, ',', '.'), 1, 0, 'R');
        $pdf->Cell($w[6], 8, 'Selesai', 1, 0, 'C');
        $pdf->Ln();

        $total_pendapatan += $histori['total_harga'];
    }
} else {
    $pdf->Cell(array_sum($w), 8, 'Belum ada riwayat pesanan yang selesai.', 1, 0, 'C');
    $pdf->Ln();
}

// Total Pendapatan
$pdf->Ln(5);
$pdf->SetFont('helvetica', 'B', 11);
$pdf->Cell(135, 10, 'TOTAL PENDAPATAN:', 1, 0, 'C', 1);
$pdf->Cell(35, 10, 'Rp ' . number_format($total_pendapatan, 0, ',', '.'), 1, 0, 'R', 1);
$pdf->Ln();

// Ringkasan
$pdf->Ln(10);
$pdf->SetFont('helvetica', 'B', 12);
$pdf->Cell(0, 8, 'Ringkasan Laporan:', 0, 1);
$pdf->SetFont('helvetica', '', 11);

$pdf->Cell(50, 8, 'Total Pesanan Selesai:', 0, 0);
$pdf->Cell(0, 8, count($histori_list) . ' pesanan', 0, 1);

$pdf->Cell(50, 8, 'Total Pendapatan:', 0, 0);
$pdf->Cell(0, 8, 'Rp ' . number_format($total_pendapatan, 0, ',', '.'), 0, 1);

$pdf->Cell(50, 8, 'Rata-rata per Pesanan:', 0, 0);
$rata_rata = count($histori_list) > 0 ? $total_pendapatan / count($histori_list) : 0;
$pdf->Cell(0, 8, 'Rp ' . number_format($rata_rata, 0, ',', '.'), 0, 1);

$pdf->Cell(50, 8, 'Tanggal Laporan:', 0, 0);
$pdf->Cell(0, 8, date('d F Y H:i:s'), 0, 1);



// Output PDF
$pdf->Output('laporan_histori_pesanan_' . date('Y-m-d') . '.pdf', 'D');
exit;
?>
