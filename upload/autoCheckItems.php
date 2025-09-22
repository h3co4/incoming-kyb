<?php
session_start();
include '../config.php';

$servername = "localhost";
$username = "root";
$password = "";
$dbname_warehouse = "warehouse";

$conn = new mysqli($servername, $username, $password, $dbname_warehouse);

if ($conn->connect_error) {
    die(json_encode(['success' => false, 'message' => 'Koneksi database gagal: ' . $conn->connect_error]));
}

// Get current month and year
$currentMonth = date('m');
$currentYear = date('Y');

// Get all items that haven't been checked yet and have jalur hijau
$sql = "SELECT ic.*, COALESCE(lp.jalur, 2) as lajur_status 
        FROM incoming_check ic
        LEFT JOIN lajur_pengecekan lp ON ic.nama = lp.nama_supplier
        WHERE MONTH(ic.trdt) = ? AND YEAR(ic.trdt) = ?
        AND (ic.ok IS NULL OR ic.ok = '' OR ic.ng IS NULL OR ic.ng = '' OR ic.status IS NULL OR ic.status = 0)
        AND (lp.jalur = 1)"; // Only process jalur hijau

$stmt = $conn->prepare($sql);
$stmt->bind_param("ii", $currentMonth, $currentYear);
$stmt->execute();
$result = $stmt->get_result();

$processedCount = 0;

if ($result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $rcno = $row['rcno'];
        $no_part = $row['no_part'];
        $qstok = $row['qstok'];
        $currentUser = $_SESSION['full_name'] ?? 'System';
        
        // Auto set OK with full quantity for jalur hijau
        $ok = $qstok;
        $ng = 0;
        $smpling = $qstok;
        $ng_kategori = null;
        $ng_detail = null;
        $status = 1; // 1 for checked
        
        $updateSql = "UPDATE incoming_check SET 
                      ok = ?, ng = ?, smpling = ?, ng_kategori = ?, ng_detail = ?, 
                      check_dt = NOW(), check_usr = ?, status = ?
                      WHERE rcno = ? AND no_part = ?";
        $updateStmt = $conn->prepare($updateSql);
        
        $updateStmt->bind_param("iiisssiss", 
            $ok, $ng, $smpling, $ng_kategori, $ng_detail, 
            $currentUser, $status, $rcno, $no_part
        );
        
        if ($updateStmt->execute()) {
            $processedCount++;
        }
    }
}

echo json_encode([
    'success' => true,
    'updated' => $processedCount > 0,
    'processedCount' => $processedCount
]);

$stmt->close();
$conn->close();
?>