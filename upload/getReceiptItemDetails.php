<?php
include 'config.php';
$servername = "localhost";
$username = "root";
$password = "";
$dbname_warehouse = "warehouse";

$conn = new mysqli($servername, $username, $password, $dbname_warehouse);

if ($conn->connect_error) {
    die(json_encode(['success' => false, 'message' => 'Koneksi gagal: ' . $conn->connect_error]));
}

$rcno = $_POST['rcno'] ?? '';
$no_part = $_POST['no_part'] ?? null;

$sql = "SELECT ic.*, 
               ng.ng_desc as ng_kategori_desc,
               COALESCE(lp.jalur, 2) as lajur_status
        FROM incoming_check ic
        LEFT JOIN incoming_ng ng ON ic.ng_kategori = ng.id
        LEFT JOIN lajur_pengecekan lp ON ic.nama = lp.nama_supplier
        WHERE ic.rcno = ?";
        
$params = [$rcno];
$types = "s";

if ($no_part) {
    $sql .= " AND ic.no_part = ?";
    $params[] = $no_part;
    $types .= "s";
}

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();

$data = [];
if ($result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $data[] = $row;
    }
    echo json_encode(['success' => true, 'data' => $data]);
} else {
    echo json_encode(['success' => false, 'message' => 'Tidak ada data ditemukan']);
}

$stmt->close();
$conn->close();
?>