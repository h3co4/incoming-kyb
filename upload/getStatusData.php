<?php
include '../config.php';

$servername = "localhost";
$username = "root";
$password = "";
$dbname_warehouse = "warehouse";

$conn = new mysqli($servername, $username, $password, $dbname_warehouse);

if ($conn->connect_error) {
    die(json_encode(['success' => false, 'message' => 'Koneksi gagal: ' . $conn->connect_error]));
}

$date = $_POST['date'] ?? date('Y-m-d');
$countBy = $_POST['count_by'] ?? 'part'; // part atau item

// Hitung total kedatangan
$sqlTotal = "SELECT COUNT(DISTINCT CONCAT(rcno, no_part)) as total 
             FROM incoming_check 
             WHERE DATE(trdt) = ?";
$stmtTotal = $conn->prepare($sqlTotal);
$stmtTotal->bind_param("s", $date);
$stmtTotal->execute();
$resultTotal = $stmtTotal->get_result();
$totalArrivals = $resultTotal->fetch_assoc()['total'] ?? 0;

// Hitung yang sudah dicek
$sqlChecked = "SELECT COUNT(DISTINCT CONCAT(rcno, no_part)) as total 
               FROM incoming_check 
               WHERE DATE(trdt) = ? 
               AND (status = 1 OR (ok IS NOT NULL OR ng IS NOT NULL))";
$stmtChecked = $conn->prepare($sqlChecked);
$stmtChecked->bind_param("s", $date);
$stmtChecked->execute();
$resultChecked = $stmtChecked->get_result();
$totalChecked = $resultChecked->fetch_assoc()['total'] ?? 0;

// Hitung total OK (item dengan ng=0 dan telah dicek)
$sqlOK = "SELECT COUNT(DISTINCT CONCAT(rcno, no_part)) as total 
          FROM incoming_check 
          WHERE DATE(trdt) = ? 
          AND (status = 1 OR ok IS NOT NULL OR ng IS NOT NULL)
          AND ng = 0";
$stmtOK = $conn->prepare($sqlOK);
$stmtOK->bind_param("s", $date);
$stmtOK->execute();
$resultOK = $stmtOK->get_result();
$totalOK = $resultOK->fetch_assoc()['total'] ?? 0;

// Hitung total NG (item dengan ng>0 dan telah dicek)
$sqlNG = "SELECT COUNT(DISTINCT CONCAT(rcno, no_part)) as total 
          FROM incoming_check 
          WHERE DATE(trdt) = ? 
          AND (status = 1 OR ok IS NOT NULL OR ng IS NOT NULL)
          AND ng > 0";
$stmtNG = $conn->prepare($sqlNG);
$stmtNG->bind_param("s", $date);
$stmtNG->execute();
$resultNG = $stmtNG->get_result();
$totalNG = $resultNG->fetch_assoc()['total'] ?? 0;

// Hitung yang belum dicek
$totalUnchecked = $totalArrivals - $totalChecked;

echo json_encode([
    'success' => true,
    'data' => [
        'totalArrivals' => $totalArrivals,
        'totalChecked' => $totalChecked,
        'totalUnchecked' => $totalUnchecked,
        'totalOK' => $totalOK,
        'totalNG' => $totalNG
    ]
]);

$stmtTotal->close();
$stmtChecked->close();
$stmtOK->close();
$stmtNG->close();
$conn->close();
?>