<?php
$servername = "localhost";
$username = "root";
$password = "";
$dbname_warehouse = "warehouse";

$conn = new mysqli($servername, $username, $password, $dbname_warehouse);

if ($conn->connect_error) {
    die(json_encode(['status' => 'error', 'message' => 'Koneksi gagal: ' . $conn->connect_error]));
}

if (isset($_FILES['file']) && isset($_POST['id'])) {
    $id = $_POST['id'];
    $targetDir = "../public/img/";
    $fileName = 'ng_' . time() . '_' . basename($_FILES["file"]["name"]);
    $targetFilePath = $targetDir . $fileName;
    $fileType = strtolower(pathinfo($targetFilePath, PATHINFO_EXTENSION));
    
    // Validate file type
    $allowedTypes = array('jpg', 'jpeg', 'png', 'gif');
    if (!in_array($fileType, $allowedTypes)) {
        echo json_encode(['status' => 'error', 'message' => 'Hanya file JPG, JPEG, PNG, dan GIF yang diizinkan']);
        exit;
    }
    
    // Validate file size (e.g., max 5MB)
    if ($_FILES['file']['size'] > 5 * 1024 * 1024) {
        echo json_encode(['status' => 'error', 'message' => 'Ukuran file terlalu besar, maksimum 5MB']);
        exit;
    }
    
    // Move uploaded file
    if (move_uploaded_file($_FILES["file"]["tmp_name"], $targetFilePath)) {
        // Update database with new file path
        $stmt = $conn->prepare("UPDATE incoming_check SET evidence = ? WHERE id = ?");
        $stmt->bind_param("si", $fileName, $id);
        
        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'fileName' => $fileName]);
        } else {
            // Delete the uploaded file if database update fails
            unlink($targetFilePath);
            echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan data ke database']);
        }
        $stmt->close();
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Gagal mengupload file']);
    }
} else {
    echo json_encode(['status' => 'error', 'message' => 'Tidak ada file atau ID yang diberikan']);
}

$conn->close();
?>