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

// Hapus semua data lajur
$sql = "TRUNCATE TABLE lajur_pengecekan";
if ($conn->query($sql)) {
    echo json_encode(['success' => true, 'message' => 'Semua data lajur berhasil dihapus']);
} else {
    echo json_encode(['success' => false, 'message' => 'Gagal menghapus semua data lajur: ' . $conn->error]);
}

$conn->close();
?>