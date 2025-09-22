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
$status = $_POST['status'] ?? 'all';
$detailBy = $_POST['detail_by'] ?? 'part'; // Default ke 'part' untuk konsistensi

$data = [];

// Query dasar yang sama untuk semua status
$sql = "SELECT ic.*, ng.ng_desc as ng_kategori_desc, COALESCE(lp.jalur, 2) as lajur_status
        FROM incoming_check ic
        LEFT JOIN incoming_ng ng ON ic.ng_kategori = ng.id
        LEFT JOIN lajur_pengecekan lp ON ic.nama = lp.nama_supplier
        WHERE DATE(ic.trdt) = ?";

// Tambahkan filter berdasarkan status
if ($status === 'checked') {
    $sql .= " AND (ic.status = 1 OR (ic.ok IS NOT NULL OR ic.ng IS NOT NULL))";
} elseif ($status === 'unchecked') {
    $sql .= " AND (ic.status IS NULL OR ic.status = 0) AND (ic.ok IS NULL AND ic.ng IS NULL)";
}

$sql .= " ORDER BY ic.trdt DESC, ic.rcno, ic.no_part";

$stmt = $conn->prepare($sql);
$stmt->bind_param("s", $date);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $data[] = $row;
    }
}

echo json_encode([
    'success' => true,
    'data' => $data
]);

$stmt->close();
$conn->close();
?>