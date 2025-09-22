<?php
// Include database configuration
include 'config.php';

// Connect to database
$servername = "localhost";
$username = "root";
$password = "";
$dbname_warehouse = "warehouse";

$connwarehouse = new mysqli($servername, $username, $password, $dbname_warehouse);

// Check connection
if ($connwarehouse->connect_error) {
    die(json_encode([
        'error' => true,
        'message' => "Connection failed: " . $connwarehouse->connect_error
    ]));
}

// Check if rcno is set in the POST request
if (!isset($_POST['rcno'])) {
    die(json_encode([
        'error' => true,
        'message' => 'No receipt number provided'
    ]));
}

$rcno = $_POST['rcno'];

// Query to get inspection details for the receipt
$sql = "SELECT 
            ic.*,
            ng.ng_desc,
            ng.deskripsi as ng_detail
        FROM incoming_check ic
        LEFT JOIN incoming_ng ng ON ic.ng_kategori = ng.id
        WHERE ic.rcno = ?
        ORDER BY ic.id";

$stmt = $connwarehouse->prepare($sql);
$stmt->bind_param("s", $rcno);
$stmt->execute();
$result = $stmt->get_result();

$data = [];

while ($row = $result->fetch_assoc()) {
    $data[] = $row;
}

// Set headers for JSON response
header('Content-Type: application/json');

// Return the data
echo json_encode($data);

// Close connection
$connwarehouse->close();
?>