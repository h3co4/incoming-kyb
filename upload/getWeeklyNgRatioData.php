<?php
// Include database configuration
include_once '../config.php';

// Check if the request method is POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

// Get filter parameters from POST data with defaults
$filterDate = isset($_POST['date']) ? trim($_POST['date']) : null;
$week = isset($_POST['week']) ? (int)$_POST['week'] : null;
$year = isset($_POST['year']) ? (int)$_POST['year'] : date('Y');
$month = isset($_POST['month']) ? (int)$_POST['month'] : date('m');

// Database connection
$servername = "localhost";
$username = "root";
$password = "";
$dbname_warehouse = "warehouse";

$conn = new mysqli($servername, $username, $password, $dbname_warehouse);

if ($conn->connect_error) {
    echo json_encode(['success' => false, 'message' => "Connection failed: " . $conn->connect_error]);
    exit;
}

// Prepare response structure
$chartData = [
    'dates' => [],
    'ratios' => [],
    'weekInfo' => [
        'start' => '',
        'end' => ''
    ]
];

try {
    if ($filterDate) {
        // Handle single date filter
        $sql = "SELECT 
                DATE(ic.check_dt) AS inspect_date,
                IFNULL(SUM(CASE 
                    WHEN (ic.ok + ic.ng) > 0 THEN (ic.ng / (ic.ok + ic.ng)) * 100 
                    ELSE 0 
                END), 0) AS total_ng_ratio
            FROM incoming_check ic
            WHERE DATE(ic.check_dt) = ?
            AND (ic.ok IS NOT NULL OR ic.ng IS NOT NULL)
            GROUP BY DATE(ic.check_dt)";
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("s", $filterDate);
        $stmt->execute();
        $result = $stmt->get_result();

        $ratios = [];
        if ($result && $result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $ratios[] = (float)$row['total_ng_ratio'];
        } else {
            $ratios[] = 0;
        }

        $chartData['dates'] = [date('d M', strtotime($filterDate))];
        $chartData['ratios'] = $ratios;
        $chartData['weekInfo'] = [
            'start' => $filterDate,
            'end' => $filterDate
        ];
    } elseif ($week) {
        // Handle weekly filter
        $firstDayOfMonth = new DateTime("$year-$month-01");
        $weekStart = clone $firstDayOfMonth;
        $weekStart->modify("+" . (($week - 1) * 7) . " days");

        $weekEnd = clone $weekStart;
        $weekEnd->modify("+6 days");

        $lastDayOfMonth = new DateTime("$year-$month-" . date('t', strtotime("$year-$month-01")));
        if ($weekEnd > $lastDayOfMonth) {
            $weekEnd = $lastDayOfMonth;
        }

        $startDate = $weekStart->format('Y-m-d');
        $endDate = $weekEnd->format('Y-m-d');

        $sql = "SELECT 
                DATE(ic.check_dt) AS inspect_date,
                IFNULL(SUM(CASE 
                    WHEN (ic.ok + ic.ng) > 0 THEN (ic.ng / (ic.ok + ic.ng)) * 100 
                    ELSE 0 
                END), 0) AS total_ng_ratio
            FROM incoming_check ic
            WHERE ic.check_dt BETWEEN ? AND ?
            AND (ic.ok IS NOT NULL OR ic.ng IS NOT NULL)
            GROUP BY DATE(ic.check_dt)
            ORDER BY inspect_date ASC";

        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ss", $startDate, $endDate);
        $stmt->execute();
        $result = $stmt->get_result();

        // Initialize all days in the week
        $currentDate = clone $weekStart;
        while ($currentDate <= $weekEnd) {
            $dateString = $currentDate->format('Y-m-d');
            $chartData['dates'][] = $currentDate->format('d M');
            $chartData['ratios'][$dateString] = 0;
            $currentDate->modify('+1 day');
        }

        // Fill in actual data
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $inspectDate = $row['inspect_date'];
                $chartData['ratios'][$inspectDate] = (float)$row['total_ng_ratio'];
            }
        }

        // Convert ratios to match dates order
        $chartData['ratios'] = array_values($chartData['ratios']);
        $chartData['weekInfo'] = [
            'start' => $startDate,
            'end' => $endDate
        ];
    } else {
        throw new Exception("No filter specified");
    }

    echo json_encode(['success' => true, 'data' => $chartData]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
} finally {
    $conn->close();
}