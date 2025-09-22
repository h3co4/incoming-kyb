<?php
session_start();
require_once '../vendor/autoload.php'; // Adjust path to your PhpSpreadsheet installation
use PhpOffice\PhpSpreadsheet\IOFactory;

header('Content-Type: application/json');

$response = [
    'success' => false,
    'message' => 'Unknown error occurred'
];

try {
    // Check if user is logged in and has appropriate permissions
    if (!isset($_SESSION['npk']) || !in_array($_SESSION['golongan'], ['0', '1', '2', '3'])) {
        $response['message'] = 'Unauthorized access';
        echo json_encode($response);
        exit;
    }

    // Check if file was uploaded
    if (!isset($_FILES['excelFile']) || $_FILES['excelFile']['error'] == UPLOAD_ERR_NO_FILE) {
        $response['message'] = 'No file uploaded';
        echo json_encode($response);
        exit;
    }

    // Validate file size (max 5MB)
    $maxFileSize = 5 * 1024 * 1024; // 5MB in bytes
    if ($_FILES['excelFile']['size'] > $maxFileSize) {
        $response['message'] = 'File size exceeds 5MB limit';
        echo json_encode($response);
        exit;
    }

    // Validate file extension
    $allowedExtensions = ['xlsx', 'xls'];
    $fileExtension = strtolower(pathinfo($_FILES['excelFile']['name'], PATHINFO_EXTENSION));
    if (!in_array($fileExtension, $allowedExtensions)) {
        $response['message'] = 'Invalid file format. Please upload an Excel file (.xlsx or .xls)';
        echo json_encode($response);
        exit;
    }

    // Database connection
    $servername = "localhost";
    $username = "root";
    $password = "";
    $dbname = "warehouse";

    $conn = new mysqli($servername, $username, $password, $dbname);
    if ($conn->connect_error) {
        throw new Exception("Database connection failed: " . $conn->connect_error);
    }

    // Load the Excel file
    $file = $_FILES['excelFile']['tmp_name'];
    $spreadsheet = IOFactory::load($file);
    $worksheet = $spreadsheet->getActiveSheet();
    $rows = $worksheet->toArray();

    // Validate header
    $expectedHeaders = ['Nama Supplier', 'BPID', 'Status Lajur'];
    $actualHeaders = array_slice($rows[0], 0, 3);
    if ($actualHeaders !== $expectedHeaders) {
        $response['message'] = 'Invalid Excel template. Please use the provided template';
        echo json_encode($response);
        exit;
    }

    // Remove header row
    array_shift($rows);

    $inserted = 0;
    $updated = 0;
    $errors = [];
    $currentUser = $_SESSION['full_name'] ?? 'System';

    foreach ($rows as $index => $row) {
        // Skip empty rows
        if (empty(array_filter($row, 'trim'))) {
            continue;
        }

        $nama_supplier = trim($row[0] ?? '');
        $bpid = trim($row[1] ?? '');
        $status_lajur = trim($row[2] ?? '');

        // Validate required fields
        if (empty($nama_supplier)) {
            $errors[] = "Row " . ($index + 2) . ": Nama Supplier is required";
            continue;
        }

        // Validate status lajur
        $status_lajur = strtoupper($status_lajur);
        if ($status_lajur === 'HIJAU') {
            $jalur = 1;
        } elseif ($status_lajur === 'MERAH') {
            $jalur = 2;
        } else {
            $errors[] = "Row " . ($index + 2) . ": Invalid Status Lajur. Must be 'Hijau' or 'Merah'";
            continue;
        }

        // Check if supplier already exists
        $stmt = $conn->prepare("SELECT nama_supplier FROM lajur_pengecekan WHERE nama_supplier = ?");
        $stmt->bind_param("s", $nama_supplier);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            // Update existing record
            $stmt = $conn->prepare("
                UPDATE lajur_pengecekan 
                SET bpid = ?, jalur = ?, update_user = ?, update_date = NOW()
                WHERE nama_supplier = ?
            ");
            $stmt->bind_param("siss", $bpid, $jalur, $currentUser, $nama_supplier);
            if ($stmt->execute()) {
                $updated++;
            } else {
                $errors[] = "Row " . ($index + 2) . ": Failed to update supplier " . $nama_supplier;
            }
        } else {
            // Insert new record
            $stmt = $conn->prepare("
                INSERT INTO lajur_pengecekan (nama_supplier, bpid, jalur, ins_user, ins_date, update_user, update_date)
                VALUES (?, ?, ?, ?, NOW(), ?, NOW())
            ");
            $stmt->bind_param("ssiss", $nama_supplier, $bpid, $jalur, $currentUser, $currentUser);
            if ($stmt->execute()) {
                $inserted++;
            } else {
                $errors[] = "Row " . ($index + 2) . ": Failed to insert supplier " . $nama_supplier;
            }
        }
    }

    // Close database connection
    $conn->close();

    // Prepare response
    if (empty($errors)) {
        $response['success'] = true;
        $response['message'] = "Successfully imported data: $inserted records inserted, $updated records updated";
    } else {
        $response['success'] = false;
        $response['message'] = "Import completed with errors: $inserted records inserted, $updated records updated. Errors: " . implode("; ", $errors);
    }

} catch (Exception $e) {
    $response['message'] = "Error processing file: " . $e->getMessage();
}

echo json_encode($response);
?>