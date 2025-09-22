<?php
include '../config.php';
session_start();

if (!isset($_SESSION['npk'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit();
}

$servername = "localhost";
$username = "root";
$password = "";
$dbname_warehouse = "warehouse";

$connwarehouse = new mysqli($servername, $username, $password, $dbname_warehouse);

if ($connwarehouse->connect_error) {
    die(json_encode(['success' => false, 'message' => "Koneksi gagal: " . $connwarehouse->connect_error]));
}

$supplierName = $connwarehouse->real_escape_string($_POST['supplierName']);

$sql = "SELECT nama_supplier, bpid, jalur FROM lajur_pengecekan WHERE nama_supplier = ?";
$stmt = $connwarehouse->prepare($sql);
$stmt->bind_param("s", $supplierName);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $row = $result->fetch_assoc();
    echo json_encode([
        'success' => true,
        'data' => [
            'nama_supplier' => $row['nama_supplier'],
            'bpid' => $row['bpid'],
            'jalur' => $row['jalur']
        ]
    ]);
} else {
    echo json_encode(['success' => false, 'message' => 'Data tidak ditemukan']);
}

$connwarehouse->close();
?>