<?php
session_start();

// Perbaikan path config.php
$configPath = __DIR__ . '/../config.php';
if (file_exists($configPath)) {
    include $configPath;
} else {
    die(json_encode(['success' => false, 'message' => 'File konfigurasi tidak ditemukan']));
}

// Set header JSON
header('Content-Type: application/json');

// Buat koneksi ke database warehouse
$servername = "localhost";
$username = "root";
$password = "";
$dbname_warehouse = "warehouse";

$conn = new mysqli($servername, $username, $password, $dbname_warehouse);

// Periksa koneksi
if ($conn->connect_error) {
    echo json_encode([
        'success' => false,
        'message' => 'Koneksi database gagal: ' . $conn->connect_error
    ]);
    exit();
}

// Ambil data dari POST request
$supplierName = isset($_POST['supplierName']) ? trim($_POST['supplierName']) : '';
$bpid = isset($_POST['bpid']) ? trim($_POST['bpid']) : '';
$supplierStatus = isset($_POST['supplierStatus']) ? intval($_POST['supplierStatus']) : 0;
$currentUser = isset($_SESSION['full_name']) ? $_SESSION['full_name'] : 'System';

// Validasi input
if (empty($supplierName)) {
    echo json_encode([
        'success' => false,
        'message' => 'Nama Supplier tidak boleh kosong'
    ]);
    exit();
}

if ($supplierStatus !== 1 && $supplierStatus !== 2) {
    echo json_encode([
        'success' => false,
        'message' => 'Status Lajur harus dipilih (Hijau atau Merah)'
    ]);
    exit();
}

try {
    // Periksa apakah supplier sudah ada
    $checkSql = "SELECT id FROM lajur_pengecekan WHERE nama_supplier = ?";
    $checkStmt = $conn->prepare($checkSql);
    $checkStmt->bind_param("s", $supplierName);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();
    
    if ($checkResult->num_rows > 0) {
        // Update data yang sudah ada
        $updateSql = "UPDATE lajur_pengecekan SET 
                     bpid = ?, 
                     jalur = ?, 
                     update_user = ?,
                     update_date = NOW()
                     WHERE nama_supplier = ?";
        
        $updateStmt = $conn->prepare($updateSql);
        $updateStmt->bind_param("siss", $bpid, $supplierStatus, $currentUser, $supplierName);
        
        if ($updateStmt->execute()) {
            echo json_encode([
                'success' => true,
                'message' => 'Data lajur berhasil diperbarui'
            ]);
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'Gagal memperbarui data lajur: ' . $conn->error
            ]);
        }
    } else {
        // Insert data baru - Pastikan ins_date diisi
        $insertSql = "INSERT INTO lajur_pengecekan 
                     (nama_supplier, bpid, jalur, ins_user, ins_date) 
                     VALUES 
                     (?, ?, ?, ?, NOW())"; // Tambahkan NOW() untuk ins_date
        
        $insertStmt = $conn->prepare($insertSql);
        $insertStmt->bind_param("ssis", $supplierName, $bpid, $supplierStatus, $currentUser);
        
        if ($insertStmt->execute()) {
            echo json_encode([
                'success' => true,
                'message' => 'Data lajur berhasil ditambahkan'
            ]);
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'Gagal menambahkan data lajur: ' . $conn->error
            ]);
        }
    }
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Terjadi kesalahan: ' . $e->getMessage()
    ]);
} finally {
    if (isset($checkStmt)) $checkStmt->close();
    if (isset($updateStmt)) $updateStmt->close();
    if (isset($insertStmt)) $insertStmt->close();
    $conn->close();
}
?>