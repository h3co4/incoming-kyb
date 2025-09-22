<?php
// getInspectionData.php
ob_start();
include_once '../config.php';
header('Content-Type: application/json');

if (!isset($_POST['id']) || empty($_POST['id'])) {
    ob_end_clean();
    die(json_encode(['error' => 'Inspection ID is required']));
}

$id = $_POST['id'];

try {
    $sql = "SELECT ic.id, ic.rcno, ic.nama, ic.item, ic.no_part, ic.qstok, ic.smpling, ic.ng, ic.ok, 
                   ic.ng_kategori, ic.ng_detail, ic.check_dt, ic.check_usr, ic.status, ic.evidence,
                   ing.ng_desc, ing.deskripsi
            FROM incoming_check ic
            LEFT JOIN incoming_ng ing ON ic.ng_kategori = ing.id
            WHERE ic.id = ?";
    
    $stmt = $connwarehouse->prepare($sql);
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        
        // Format the data for response
        $response = [
            'id' => $row['id'],
            'rcno' => $row['rcno'],
            'nama' => $row['nama'],
            'item' => $row['item'],
            'no_part' => $row['no_part'],
            'qstok' => $row['qstok'],
            'smpling' => $row['smpling'],
            'ng' => $row['ng'] ?? 0,
            'ok' => $row['ok'] ?? $row['qstok'], // Default OK to qstok if not set
            'ng_kategori' => $row['ng_kategori'],
            'ng_detail' => $row['ng_detail'],
            'check_dt' => !empty($row['check_dt']) ? date("d-m-Y", strtotime($row['check_dt'])) : date("d-m-Y"),
            'check_usr' => $row['check_usr'],
            'status' => $row['status'],
            'evidence' => $row['evidence'],
            'ng_ratio' => ($row['smpling'] > 0 && $row['ng'] > 0) ? number_format(($row['ng'] / $row['smpling']) * 100, 2) : 0.00
        ];
        
        ob_end_clean();
        echo json_encode($response);
    } else {
        ob_end_clean();
        echo json_encode(['error' => 'Data inspeksi tidak ditemukan']);
    }
    
    $stmt->close();
} catch (Exception $e) {
    ob_end_clean();
    echo json_encode(['error' => 'Terjadi kesalahan: ' . $e->getMessage()]);
}

$connwarehouse->close();
?>