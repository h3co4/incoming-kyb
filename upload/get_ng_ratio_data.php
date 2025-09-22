<?php
header('Content-Type: application/json');

// Koneksi database
$servername = "localhost";
$username = "root";
$password = "";
$dbname_warehouse = "warehouse";

$conn = new mysqli($servername, $username, $password, $dbname_warehouse);

if ($conn->connect_error) {
    die(json_encode(['success' => false, 'message' => 'Koneksi database gagal']));
}

// Ambil parameter tanggal
$startDate = $_POST['startDate'] ?? date('Y-m-d', strtotime('-7 days'));
$endDate = $_POST['endDate'] ?? date('Y-m-d');

// Validasi tanggal
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
    die(json_encode(['success' => false, 'message' => 'Format tanggal tidak valid']));
}

// Query untuk mendapatkan data NG Ratio per tanggal
$sql = "SELECT 
            DATE(check_dt) as inspection_date,
            COUNT(*) as total_items,
            SUM(ng) as total_ng,
            SUM(smpling) as total_sampling
        FROM incoming_check
        WHERE check_dt BETWEEN ? AND ?
          AND ng > 0
        GROUP BY DATE(check_dt)
        ORDER BY DATE(check_dt)";


$stmt = $conn->prepare($sql);
$stmt->bind_param("ss", $startDate, $endDate);
$stmt->execute();
$result = $stmt->get_result();

$data = [
    'labels' => [],
    'ratios' => [],
    'totals' => [],
    'dates' => []
];

// Generate all dates in range for consistent x-axis
$currentDate = new DateTime($startDate);
$endDateObj = new DateTime($endDate);

while ($currentDate <= $endDateObj) {
    $dateStr = $currentDate->format('Y-m-d');
    $formattedDate = $currentDate->format('d M');
    
    // Initialize default values
    $data['labels'][] = $formattedDate;
    $data['ratios'][] = 0;
    $data['totals'][] = 0;
    $data['dates'][] = $dateStr;
    
    $currentDate->modify('+1 day');
}

// Fill in actual data
if ($result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $dateStr = $row['inspection_date'];
        $formattedDate = date('d M', strtotime($dateStr));
        
        // Hitung NG Ratio
        $totalSampling = $row['total_sampling'] ?? 0;
        $totalNG = $row['total_ng'] ?? 0;
        $ngRatio = $totalSampling > 0 ? round(($totalNG / $totalSampling) * 100, 2) : 0;
        
        // Temukan index tanggal ini dalam array
        $index = array_search($dateStr, $data['dates']);
        
        if ($index !== false) {
            $data['ratios'][$index] = $ngRatio;
            $data['totals'][$index] = $row['total_items'];
        }
    }
}

$conn->close();

echo json_encode([
    'success' => true,
    'data' => $data
]);
?>