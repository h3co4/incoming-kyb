<?php
// getReceiptDetails.php - Dedicated endpoint for getting receipt item details

// Database connection details
require_once '../koneksi.php'; // Adjust path as needed

// Set headers for JSON response
header('Content-Type: application/json');

// Check if receipt number is provided
if (!isset($_POST['rcno']) || empty($_POST['rcno'])) {
    echo json_encode([
        'success' => false,
        'message' => 'No receipt number provided'
    ]);
    exit;
}

$rcno = mysqli_real_escape_string($koneksi, $_POST['rcno']);

try {
    // Query to get all items in the receipt with their inspection details
    $query = "SELECT 
                ri.rcno,
                ri.no_part,
                p.dsca,
                ri.qstok,
                id.smpling,
                id.ng,
                id.ok,
                IFNULL(FORMAT((id.ng / NULLIF(id.smpling, 0)) * 100, 2), '0') as ng_ratio,
                nc.ng_desc,
                id.ng_detail,
                id.check_dt,
                id.check_usr,
                id.ng_file
            FROM rc_items ri
            LEFT JOIN parts p ON ri.no_part = p.no_part
            LEFT JOIN inspection_details id ON ri.rcno = id.rcno AND ri.no_part = id.no_part
            LEFT JOIN ng_categories nc ON id.ng_cat_id = nc.id
            WHERE ri.rcno = '$rcno'
            ORDER BY ri.no_part";
    
    $result = mysqli_query($koneksi, $query);
    
    if (!$result) {
        throw new Exception(mysqli_error($koneksi));
    }
    
    $items = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $items[] = $row;
    }
    
    // Check if any data was found
    if (count($items) > 0) {
        echo json_encode([
            'success' => true,
            'data' => $items
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'No items found for this receipt'
        ]);
    }
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error: ' . $e->getMessage()
    ]);
}
?>