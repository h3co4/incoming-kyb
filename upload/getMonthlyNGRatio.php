<?php
include_once '../config.php';
session_start();

// Check if user is logged in
if (!isset($_SESSION['npk'])) {
    header('HTTP/1.1 403 Forbidden');
    exit();
}

// Function to get monthly NG ratio data
function getMonthlyNGRatioData($connwarehouse) {
    $sql = "SELECT 
                DATE_FORMAT(check_dt, '%Y-%m') as month,
                SUM(ng) as total_ng,
                SUM(ok) as total_ok,
                CASE 
                    WHEN SUM(ng) + SUM(ok) = 0 THEN 0
                    ELSE ROUND((SUM(ng) / (SUM(ng) + SUM(ok)) * 100, 2)
                END as ng_ratio
            FROM incoming_check
            WHERE check_dt >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
            GROUP BY DATE_FORMAT(check_dt, '%Y-%m')
            ORDER BY month ASC";

    $result = $connwarehouse->query($sql);
    $data = [];
    
    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $data[] = [
                'month' => $row['month'],
                'ng_ratio' => $row['ng_ratio'],
                'total_ng' => $row['total_ng'],
                'total_ok' => $row['total_ok']
            ];
        }
    }
    
    return $data;
}

header('Content-Type: application/json');
echo json_encode(getMonthlyNGRatioData($connwarehouse));

$connwarehouse->close();
?>