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

// Cek jika request untuk JSON
if (isset($_GET['format']) && $_GET['format'] == 'json') {
    // Kembalikan data sebagai JSON untuk SheetJS
    header('Content-Type: application/json');
    echo json_encode($histori_list);
    exit;
}

// Jika bukan JSON, lanjutkan dengan export Excel menggunakan PhpSpreadsheet (fallback)
require_once 'vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;


$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Histori Pesanan Selesai');

$sheet->setCellValue('A1', 'LAPORAN HISTORI PESANAN');
$sheet->mergeCells('A1:G1');
$sheet->getStyle('A1')->getFont()->setBold(true)->setSize(16);
$sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

$sheet->setCellValue('A2', 'Jasa Las Modern - Bengkel Las & Pengelasan');
$sheet->mergeCells('A2:G2');
$sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

$sheet->setCellValue('A3', 'Laporan Pesanan Selesai - ' . date('d F Y'));
$sheet->mergeCells('A3:G3');
$sheet->getStyle('A3')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

$sheet->setCellValue('A5', 'No');
$sheet->setCellValue('B5', 'ID Pesanan');
$sheet->setCellValue('C5', 'Tanggal');
$sheet->setCellValue('D5', 'Pemesan');
$sheet->setCellValue('E5', 'Jenis Jasa');
$sheet->setCellValue('F5', 'Total Harga');
$sheet->setCellValue('G5', 'Status');

$headerStyle = [
    'font' => ['bold' => true],
    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E6E6FA']],
    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER]
];
$sheet->getStyle('A5:G5')->applyFromArray($headerStyle);

$row = 6;
$no = 1;
$total_pendapatan = 0;

if (!empty($histori_list)) {
    foreach ($histori_list as $histori) {
        $sheet->setCellValue('A' . $row, $no++);
        $sheet->setCellValue('B' . $row, '#' . $histori['id_pesanan']);
        $sheet->setCellValue('C' . $row, date('d/m/Y', strtotime($histori['tanggal_pesan'])));
        $sheet->setCellValue('D' . $row, htmlspecialchars($histori['nama_lengkap'] ?: $histori['username']));
        $sheet->setCellValue('E' . $row, htmlspecialchars($histori['nama_jasa']));
        $sheet->setCellValue('F' . $row, $histori['total_harga']);
        $sheet->setCellValue('G' . $row, 'Selesai');

        $sheet->getStyle('A' . $row . ':G' . $row)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $sheet->getStyle('F' . $row)->getNumberFormat()->setFormatCode('#,##0');

        $total_pendapatan += $histori['total_harga'];
        $row++;
    }
} else {
    $sheet->setCellValue('A' . $row, 'Belum ada riwayat pesanan yang selesai.');
    $sheet->mergeCells('A' . $row . ':G' . $row);
    $sheet->getStyle('A' . $row . ':G' . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    $sheet->getStyle('A' . $row . ':G' . $row)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
    $row++;
}

$row += 2;
$sheet->setCellValue('A' . $row, 'RINGKASAN LAPORAN');
$sheet->mergeCells('A' . $row . ':G' . $row);
$sheet->getStyle('A' . $row)->getFont()->setBold(true);
$sheet->getStyle('A' . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

$row++;
$sheet->setCellValue('A' . $row, 'Total Pesanan Selesai:');
$sheet->setCellValue('B' . $row, count($histori_list) . ' pesanan');

$row++;
$sheet->setCellValue('A' . $row, 'Total Pendapatan:');
$sheet->setCellValue('B' . $row, $total_pendapatan);
$sheet->getStyle('B' . $row)->getNumberFormat()->setFormatCode('#,##0');

$row++;
$rata_rata = count($histori_list) > 0 ? $total_pendapatan / count($histori_list) : 0;
$sheet->setCellValue('A' . $row, 'Rata-rata per Pesanan:');
$sheet->setCellValue('B' . $row, $rata_rata);
$sheet->getStyle('B' . $row)->getNumberFormat()->setFormatCode('#,##0');

$row++;
$sheet->setCellValue('A' . $row, 'Tanggal Laporan:');
$sheet->setCellValue('B' . $row, date('d F Y H:i:s'));

foreach (range('A', 'G') as $columnID) {
    $sheet->getColumnDimension($columnID)->setAutoSize(true);
}

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="laporan_histori_pesanan_' . date('Y-m-d') . '.xlsx"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;
?>
