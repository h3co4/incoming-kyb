<?php
// upload/getHistory.php
include '../config.php';
session_start();

if (!isset($_SESSION['npk'])) {
    die(json_encode(['error' => 'Akses ditolak']));
}

if ($_SERVER['REQUEST_METHOD'] != 'POST' || !isset($_POST['filterDate'])) {
    echo "<tr><td colspan='15' class='text-center'>Permintaan tidak valid</td></tr>";
    exit;
}

// Database connection
$servername = "localhost";
$username = "root";
$password = "";
$dbname_warehouse = "warehouse";

$conn = new mysqli($servername, $username, $password, $dbname_warehouse);
if ($conn->connect_error) {
    echo "<tr><td colspan='15' class='text-center'>Koneksi database gagal</td></tr>";
    exit;
}

// Function to get valid image path
function getValidImagePath($filename) {
    if (empty($filename)) return false;
    
    $possible_locations = [
        'public/img/evidence/' . $filename,
        'public/img/' . $filename,
        'uploads/' . $filename,
        $filename
    ];
    
    foreach ($possible_locations as $path) {
        if (file_exists($path)) {
            return $path;
        }
    }
    
    return false;
}

// Function to calculate NG Ratio
function calculateNGRatio($ng, $ok) {
    $total = $ng + $ok;
    return ($total > 0) ? round(($ng / $total) * 100, 2) . '%' : '0%';
}

// Function to get user name (placeholder)
function getNameFromUsers($conn, $npk) {
    return $npk; // Implement actual logic
}

// Get filter date
$filterDate = $_POST['filterDate'];
$formattedDate = date('Y-m-d', strtotime($filterDate));

// Query data
$sql = "SELECT ic.*, ng.ng_desc, ng.deskripsi  
        FROM incoming_check ic
        LEFT JOIN incoming_ng ng ON ic.ng_kategori = ng.id
        WHERE DATE(ic.check_dt) = ?
        AND ic.check_dt IS NOT NULL
        AND ic.smpling IS NOT NULL
        ORDER BY ic.check_dt DESC";

$stmt = $conn->prepare($sql);
$stmt->bind_param("s", $formattedDate);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $ngRatio = calculateNGRatio($row['ng'], $row['ok']);
        $imagePath = getValidImagePath($row['evidence']);
        
        echo "<tr>";
        echo "<td>" . htmlspecialchars($row['rcno'] ?? '') . "</td>";
        echo "<td>" . htmlspecialchars($row['nama'] ?? '') . "</td>";
        echo "<td>" . htmlspecialchars($row['item'] ?? '') . "</td>";
        echo "<td>" . htmlspecialchars($row['no_part'] ?? '') . "</td>";
        echo "<td>" . htmlspecialchars($row['qstok'] ?? '') . "</td>";
        echo "<td>" . htmlspecialchars($row['smpling'] ?? '') . "</td>";
        echo "<td>" . htmlspecialchars($row['ng'] ?? '') . "</td>";
        echo "<td>" . htmlspecialchars($row['ok'] ?? '') . "</td>";
        echo "<td>" . $ngRatio . "</td>";
        echo "<td>" . (($row['ng_desc']) ? htmlspecialchars($row['ng_desc'] . ' - ' . $row['deskripsi']) : '') . "</td>";
        echo "<td>" . htmlspecialchars($row['ng_detail'] ?? '') . "</td>";
        
        // Evidence column
        echo "<td class='text-center'>";
        if ($imagePath) {
            echo "<img src='" . $imagePath . "' alt='Evidence' class='img-thumbnail' style='width: 80px; height: 80px; object-fit: cover; cursor: pointer;' data-bs-toggle='modal' data-bs-target='#imageModal' onclick=\"showImage('" . $imagePath . "')\">";
        } else if (!empty($row['evidence'])) {
            echo "<span class='text-danger'>Gambar tidak ditemukan</span><br><small>" . htmlspecialchars($row['evidence']) . "</small>";
        } else {
            echo "<span class='text-muted'>Tidak ada bukti</span>";
        }
        echo "</td>";
        
        echo "<td>" . htmlspecialchars(date("d-m-Y", strtotime($row['check_dt']))) . "</td>";
        echo "<td>" . htmlspecialchars($row['check_usr'] ?? '') . ' | ' . getNameFromUsers($conn, $row['check_usr'] ?? '') . "</td>";
        echo "<td><span class='btn " . ($row['ng'] == 0 ? "btn-success" : "btn-danger") . " disabled'>" . ($row['ng'] == 0 ? 'OK' : 'NG') . "</span></td>";
        echo "</tr>";
    }
} else {
    echo "<tr><td colspan='15' class='text-center'>Tidak ada data ditemukan untuk tanggal ini</td></tr>";
}

$conn->close();
?>