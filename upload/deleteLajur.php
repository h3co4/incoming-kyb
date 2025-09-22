<?php
include '../config.php';
session_start();

// Cek apakah user sudah login dan memiliki akses
if (!isset($_SESSION['npk']) || ($_SESSION['golongan'] != '0' && $_SESSION['golongan'] != '1' && $_SESSION['golongan'] != '2' && $_SESSION['golongan'] != '3')) {
    echo json_encode(['success' => false, 'message' => 'Anda tidak memiliki akses untuk melakukan operasi ini']);
    exit();
}

$servername = "localhost";
$username = "root";
$password = "";
$dbname_warehouse = "warehouse";

$conn = new mysqli($servername, $username, $password, $dbname_warehouse);

if ($conn->connect_error) {
    echo json_encode(['success' => false, 'message' => 'Koneksi gagal: ' . $conn->connect_error]);
    exit();
}

$supplierName = $conn->real_escape_string($_POST['supplierName']);

// Hapus data lajur
$sql = "DELETE FROM lajur_pengecekan WHERE nama_supplier = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("s", $supplierName);

if ($stmt->execute()) {
    echo json_encode(['success' => true, 'message' => 'Data lajur berhasil dihapus']);
} else {
    echo json_encode(['success' => false, 'message' => 'Gagal menghapus data lajur: ' . $stmt->error]);
}

$stmt->close();
$conn->close();
?>