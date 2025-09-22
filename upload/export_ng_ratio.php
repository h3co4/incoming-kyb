<?php
header('Content-Type: application/json');

// Database connection
$servername = "localhost";
$username = "root";
$password = "";
$dbname_warehouse = "warehouse";

$conn = new mysqli($servername, $username, $password, $dbname_warehouse);

if ($conn->connect_error) {
    die(json_encode(['success' => false, 'message' => 'Connection failed: ' . $conn->connect_error]));
}

// Get parameters
$startDate = $_POST['startDate'] ?? date('Y-m-d', strtotime('-7 days'));
$endDate = $_POST['endDate'] ?? date('Y-m-d');
$groupBy = $_POST['groupBy'] ?? 'daily'; // daily, weekly, monthly, quarterly

// Validate dates
if (strtotime($startDate) > strtotime($endDate)) {
    echo json_encode(['success' => false, 'message' => 'Start date cannot be after end date']);
    exit;
}

// Query to get NG ratio data for export
$sql = "SELECT 
            DATE_FORMAT(ic.check_dt, '%Y-%m-%d') as check_date,
            ic.rcno,
            ic.no_part,
            ic.item,
            ic.qstok,
            ic.smpling,
            ic.ng,
            ic.ok,
            CASE WHEN ic.smpling > 0 THEN ROUND((ic.ng/ic.smpling)*100, 2) ELSE 0 END as ng_ratio,
            ic.ng_kategori,
            ing.ng_desc as ng_category,
            ic.ng_detail,
            ic.nama as supplier,
            COALESCE(lp.jalur, 2) as jalur_status,
            CASE WHEN COALESCE(lp.jalur, 2) = 1 THEN 'Hijau' ELSE 'Merah' END as jalur_desc,
            ic.check_usr,
            ic.check_dt
        FROM incoming_check ic
        LEFT JOIN incoming_ng ing ON ic.ng_kategori = ing.id
        LEFT JOIN lajur_pengecekan lp ON ic.nama = lp.nama_supplier
        WHERE ic.check_dt BETWEEN ? AND ?
        AND ic.ng IS NOT NULL
        AND ic.smpling > 0
        ORDER BY ic.check_dt, ic.rcno, ic.no_part";

$stmt = $conn->prepare($sql);
$stmt->bind_param("ss", $startDate, $endDate);
$stmt->execute();
$result = $stmt->get_result();

$data = [];
while ($row = $result->fetch_assoc()) {
    $data[] = $row;
}

// Prepare Excel data
$excelData = [];
$excelData[] = [
    'Tanggal Inspeksi', 'No Receipt', 'No Part', 'Nama Part', 'Quantity', 
    'Sampling', 'NG', 'OK', 'NG Ratio (%)', 'Kode NG', 'Kategori NG', 
    'Detail NG', 'Supplier', 'Status Lajur', 'Inspektor'
];

foreach ($data as $row) {
    $excelData[] = [
        $row['check_date'],
        $row['rcno'],
        $row['no_part'],
        $row['item'],
        $row['qstok'],
        $row['smpling'],
        $row['ng'],
        $row['ok'],
        $row['ng_ratio'],
        $row['ng_kategori'],
        $row['ng_category'],
        $row['ng_detail'],
        $row['supplier'],
        $row['jalur_desc'],
        $row['check_usr']
    ];
}

echo json_encode([
    'success' => true,
    'data' => $excelData,
    'filename' => 'NG_Ratio_Report_' . $startDate . '_to_' . $endDate . '.xlsx'
]);

$stmt->close();
$conn->close();
?>