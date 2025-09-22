<?php
include 'config.php';

header('Content-Type: application/json');

// Ambil parameter
$rcno = $_POST['rcno'] ?? '';
$status = $_POST['status'] ?? 'all';

if (empty($rcno)) {
    echo json_encode(['success' => false, 'message' => 'No Receipt tidak boleh kosong']);
    exit;
}

// Validasi status
if (!in_array($status, ['all', 'checked', 'unchecked'])) {
    echo json_encode(['success' => false, 'message' => 'Status tidak valid']);
    exit;
}

try {
    $conn = new mysqli($servername, $username, $password, $dbname_warehouse);
    
    if ($conn->connect_error) {
        throw new Exception("Koneksi gagal: " . $conn->connect_error);
    }

    // Query untuk mendapatkan item per receipt
    $sql = "SELECT 
                no_part, 
                dsca, 
                qstok,
                smpling";

    // Tambahkan kolom khusus untuk status checked
    if ($status === 'checked') {
        $sql .= ", 
                ok,
                ng,
                ROUND(ng / (ok + ng) * 100, 2) as ng_ratio,
                check_dt,
                check_usr";
    }

    $sql .= " FROM incoming_check 
              WHERE rcno = ?";

    // Tambahkan kondisi berdasarkan status
    if ($status === 'checked') {
        $sql .= " AND (ok > 0 OR ng > 0)";
    } elseif ($status === 'unchecked') {
        $sql .= " AND (ok IS NULL OR ok = 0) AND (ng IS NULL OR ng = 0)";
    }

    $sql .= " ORDER BY no_part";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $rcno);
    $stmt->execute();
    $result = $stmt->get_result();

    $data = [];
    while ($row = $result->fetch_assoc()) {
        $data[] = $row;
    }

    echo json_encode([
        'success' => true,
        'data' => $data
    ]);

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?>