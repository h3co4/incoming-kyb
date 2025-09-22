<?php
session_start();
require_once '../vendor/autoload.php'; // Adjust path to your PhpSpreadsheet installation
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

// Database connection
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "warehouse";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Check if user is logged in and has appropriate permissions
if (!isset($_SESSION['npk']) || !in_array($_SESSION['golongan'], ['0', '1', '2', '3'])) {
    header('HTTP/1.1 403 Forbidden');
    exit('Unauthorized access');
}

// Create new Spreadsheet object
$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();

// Set headers
$sheet->setCellValue('A1', 'Nama Supplier');
$sheet->setCellValue('B1', 'BPID');
$sheet->setCellValue('C1', 'Status Lajur');

// Fetch data from lajur_pengecekan table
$query = "SELECT nama_supplier, bpid, jalur FROM lajur_pengecekan ORDER BY nama_supplier";
$result = $conn->query($query);

$row = 2; // Start from row 2 to skip headers
if ($result && $result->num_rows > 0) {
    while ($data = $result->fetch_assoc()) {
        $statusLajur = $data['jalur'] == 1 ? 'Hijau' : 'Merah';
        $sheet->setCellValue('A' . $row, $data['nama_supplier']);
        $sheet->setCellValue('B' . $row, $data['bpid'] ?? '');
        $sheet->setCellValue('C' . $row, $statusLajur);
        $row++;
    }
} else {
    // If no data, add a single empty row as a placeholder
    $sheet->setCellValue('A' . $row, '');
    $sheet->setCellValue('B' . $row, '');
    $sheet->setCellValue('C' . $row, '');
}

// Set column widths
$sheet->getColumnDimension('A')->setWidth(30);
$sheet->getColumnDimension('B')->setWidth(15);
$sheet->getColumnDimension('C')->setWidth(15);

// Apply basic styling to headers
$headerStyle = [
    'font' => ['bold' => true],
    'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => '4e73df']],
    'font' => ['color' => ['rgb' => 'FFFFFF']],
];
$sheet->getStyle('A1:C1')->applyFromArray($headerStyle);

// Close database connection
$conn->close();

// Set headers for download
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="lajur_pengecekan_data.xlsx"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;
?>