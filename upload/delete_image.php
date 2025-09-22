<?php
$servername = "localhost";
$username = "root";
$password = "";
$dbname_warehouse = "warehouse";

$conn = new mysqli($servername, $username, $password, $dbname_warehouse);

if ($conn->connect_error) {
    die(json_encode(['status' => 'error', 'message' => 'Koneksi gagal: ' . $conn->connect_error]));
}

if (isset($_POST['id']) && isset($_POST['fileName'])) {
    $id = $_POST['id'];
    $fileName = $_POST['fileName'];
    $filePath = "../public/img/" . $fileName;
    
    // Update database to remove file reference
    $stmt = $conn->prepare("UPDATE incoming_check SET evidence = NULL WHERE id = ? AND evidence = ?");
    $stmt->bind_param("is", $id, $fileName);
    
    if ($stmt->execute()) {
        if ($stmt->affected_rows > 0) {
            // Delete file from server
            if (file_exists($filePath)) {
                unlink($filePath);
            }
            echo json_encode(['status' => 'success']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'File tidak ditemukan di database']);
        }
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Gagal menghapus data dari database']);
    }
    $stmt->close();
} else {
    echo json_encode(['status' => 'error', 'message' => 'ID atau nama file tidak diberikan']);
}

$conn->close();
?>