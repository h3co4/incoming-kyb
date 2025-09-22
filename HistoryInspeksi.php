<?php
// HistoryInspeksi.php
ob_start(); // Start output buffering to prevent accidental output
include_once 'config.php';
session_start();

// Set timezone to ensure consistent date handling
date_default_timezone_set('Asia/Jakarta');

// Check if user is logged in
if (!isset($_SESSION['npk'])) {
    ob_end_clean();
    header('Content-Type: application/json');
    die(json_encode(['error' => 'User not logged in. Please login again.']));
}

// Check if user has golongan information in session
if (!isset($_SESSION['golongan'])) {
    ob_end_clean();
    header('Content-Type: application/json');
    die(json_encode(['error' => 'User golongan information missing. Please login again.']));
}

// Load Composer's autoloader
require 'vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

// Function to get valid image path for file-based images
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

// Function to check if a string is a Base64 image
function isBase64Image($string) {
    return preg_match('/^data:image\/(jpeg|png|gif);base64,/', $string) === 1;
}

// Function to convert Base64 to temporary file
function base64ToTempFile($base64_string) {
    if (!isBase64Image($base64_string)) return false;
    
    $data = explode(',', $base64_string);
    if (count($data) < 2) return false;
    
    $image_data = base64_decode($data[1]);
    if ($image_data === false) return false;
    
    $temp_file = tempnam(sys_get_temp_dir(), 'img');
    file_put_contents($temp_file, $image_data);
    
    return $temp_file;
}

// Function to handle image upload
function handleImageUpload($file, $rcno) {
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return false;
    }
    
    $allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
    $max_size = 5 * 1024 * 1024; // 5MB
    
    if (!in_array($file['type'], $allowed_types) || $file['size'] > $max_size) {
        return false;
    }
    
    $upload_dir = 'public/img/evidence/';
    if (!file_exists($upload_dir)) {
        mkdir($upload_dir, 0777, true);
    }
    
    $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
    $filename = 'evidence_' . $rcno . '_' . time() . '.' . $extension;
    $destination = $upload_dir . $filename;
    
    if (move_uploaded_file($file['tmp_name'], $destination)) {
        return $destination;
    }
    return false;
}

// Function to calculate NG Ratio
function calculateNGRatio($ng, $ok) {
    $total = $ng + $ok;
    if ($total <= 0) return 0;
    
    $ratio = ($ng / $total) * 100;
    return round($ratio, 2);
}

// Function to get NG Ratio text
function getNGRatioText($ng, $ok) {
    $ratio = calculateNGRatio($ng, $ok);
    return number_format($ratio, 2) . '%';
}

// Function to fetch inspection data with date range
function fetchInspectionData($connwarehouse, $startDate = null, $endDate = null) {
    $sql = "SELECT ic.id, ic.rcno, ic.nama, ic.item, ic.no_part, ic.qstok, ic.smpling, ic.ng, ic.ok, ic.ng_ratio,
                   ic.ng_kategori, ic.ng_detail, ic.check_dt, ic.check_usr, ic.status, ic.evidence, 
                   ng.ng_desc, ng.deskripsi,
                   CASE 
                       WHEN (ic.ng + ic.ok) = 0 THEN 0
                       ELSE ROUND((ic.ng / (ic.ng + ic.ok)) * 100, 2)
                   END AS ng_ratio_db
            FROM incoming_check ic
            LEFT JOIN incoming_ng ng ON ic.ng_kategori = ng.id
            WHERE ic.check_dt IS NOT NULL";
    
    $params = [];
    $types = '';
    
    if ($startDate && $endDate) {
        $sql .= " AND DATE(ic.check_dt) BETWEEN ? AND ?";
        $params[] = $startDate;
        $params[] = $endDate;
        $types .= "ss";
    } elseif ($startDate) {
        $sql .= " AND DATE(ic.check_dt) >= ?";
        $params[] = $startDate;
        $types .= "s";
    } elseif ($endDate) {
        $sql .= " AND DATE(ic.check_dt) <= ?";
        $params[] = $endDate;
        $types .= "s";
    }
    
    $sql .= " ORDER BY ic.check_dt DESC";
    
    $stmt = $connwarehouse->prepare($sql);
    
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    
    $stmt->execute();
    return $stmt;
}

// Handle Excel export with date range
if (isset($_POST['export_excel'])) {
    ob_end_clean();

    // Get date range from POST
    $startDate = $_POST['start_date'] ?? null;
    $endDate = $_POST['end_date'] ?? null;
    
    // Validate dates
    if ($startDate && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
        die(json_encode(['error' => 'Format tanggal mulai tidak valid']));
    }
    if ($endDate && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
        die(json_encode(['error' => 'Format tanggal akhir tidak valid']));
    }
    
    // If both dates are provided, ensure start is before end
    if ($startDate && $endDate && $startDate > $endDate) {
        die(json_encode(['error' => 'Tanggal mulai harus sebelum tanggal akhir']));
    }

    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    
    // Set document properties
    $spreadsheet->getProperties()
        ->setCreator($_SESSION['full_name'] ?? 'System')
        ->setTitle('History Inspeksi')
        ->setSubject('Data Hasil Inspeksi');
    
    // Add title with date range
    $title = 'History Data Hasil Inspeksi';
    if ($startDate && $endDate) {
        $title .= ' (' . date('d/m/Y', strtotime($startDate)) . ' - ' . date('d/m/Y', strtotime($endDate)) . ')';
    } elseif ($startDate) {
        $title .= ' (Mulai ' . date('d/m/Y', strtotime($startDate)) . ')';
    } elseif ($endDate) {
        $title .= ' (Sampai ' . date('d/m/Y', strtotime($endDate)) . ')';
    }
    
    $sheet->setCellValue('A1', $title);
    $sheet->mergeCells('A1:P1');
    $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
    $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    
    // Add export date
    $sheet->setCellValue('A2', 'Diekspor pada: ' . date('d/m/Y H:i:s'));
    $sheet->mergeCells('A2:P2');
    $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    
    // Add headers starting from row 4
    $headers = [
        'No Receipt', 'Supplier', 'Produk', 'No Part', 'Qty', 'Sampling', 'NG', 'OK', 
        'NG Ratio', 'Kategori NG', 'Detail NG', 'Bukti', 'Tanggal', 'Pengecek', 'Judge', 'Status'
    ];
    $sheet->fromArray($headers, NULL, 'A4');
    
    // Fetch data with date range
    $stmt = fetchInspectionData($connwarehouse, $startDate, $endDate);
    $result = $stmt->get_result();
    
    $rowNum = 5; // Start from row 5
    while ($row = $result->fetch_assoc()) {
        $judge = ($row['ng'] == 0 ? 'OK' : 'NG');
        $ngRatio = getNGRatioText($row['ng'], $row['ok']);
        $kategoriNG = ($row['ng_desc']) ? $row['ng_desc'] . ' - ' . $row['deskripsi'] : '';
        $checkDt = date("d/m/Y", strtotime($row['check_dt']));
        
        $data = [
            $row['rcno'],
            $row['nama'],
            $row['item'],
            $row['no_part'],
            $row['qstok'],
            $row['smpling'],
            $row['ng'],
            $row['ok'],
            $ngRatio,
            $kategoriNG,
            $row['ng_detail'] ?? '',
            '', // Placeholder for image
            $checkDt,
            $row['check_usr'],
            $judge,
            $row['status']
        ];
        
        $sheet->fromArray($data, NULL, 'A' . $rowNum);
        
        if (!empty($row['evidence'])) {
            $imagePath = isBase64Image($row['evidence']) ? base64ToTempFile($row['evidence']) : getValidImagePath($row['evidence']);
            if ($imagePath && file_exists($imagePath)) {
                $drawing = new \PhpOffice\PhpSpreadsheet\Worksheet\Drawing();
                $drawing->setPath($imagePath);
                $drawing->setCoordinates('L' . $rowNum);
                $drawing->setWidth(80);
                $drawing->setHeight(80);
                $drawing->setOffsetX(5);
                $drawing->setOffsetY(5);
                $drawing->setWorksheet($sheet);
                
                $sheet->getRowDimension($rowNum)->setRowHeight(85);
            }
        }
        
        $rowNum++;
    }
    
    // Style the headers
    $lastColumn = $sheet->getHighestColumn();
    $headerRow = 4; // Header row
    
    $sheet->getStyle('A' . $headerRow . ':' . $lastColumn . $headerRow)->applyFromArray([
        'font' => ['bold' => true, 'size' => 12],
        'alignment' => [
            'horizontal' => Alignment::HORIZONTAL_CENTER,
            'vertical' => Alignment::VERTICAL_CENTER,
            'wrapText' => true
        ],
        'borders' => [
            'allBorders' => [
                'borderStyle' => Border::BORDER_THIN
            ]
        ],
        'fill' => [
            'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
            'startColor' => ['argb' => 'FF2C3E50']
        ],
        'font' => ['color' => ['argb' => 'FFFFFFFF']]
    ]);
    
    // Set column widths
    $columnWidths = [
        'A' => 20, 'B' => 30, 'C' => 30, 'D' => 20, 'E' => 12, 'F' => 12, 
        'G' => 12, 'H' => 12, 'I' => 15, 'J' => 40, 'K' => 50, 'L' => 25, 
        'M' => 20, 'N' => 20, 'O' => 15, 'P' => 15
    ];
    
    foreach ($columnWidths as $col => $width) {
        $sheet->getColumnDimension($col)->setWidth($width);
    }
    
    // Apply styles to all data
    $lastRow = $sheet->getHighestRow();
    $sheet->getStyle('A5:' . $lastColumn . $lastRow)->applyFromArray([
        'borders' => [
            'allBorders' => [
                'borderStyle' => Border::BORDER_THIN
            ]
        ],
        'alignment' => [
            'horizontal' => Alignment::HORIZONTAL_LEFT,
            'vertical' => Alignment::VERTICAL_CENTER,
            'wrapText' => true
        ]
    ]);
    
    $sheet->getRowDimension($headerRow)->setRowHeight(40);
    $sheet->setAutoFilter('A' . $headerRow . ':' . $lastColumn . $lastRow);
    
    // Generate filename with date range
    $filename = 'History_Inspeksi';
    if ($startDate && $endDate) {
        $filename .= '_' . date('Ymd', strtotime($startDate)) . '_' . date('Ymd', strtotime($endDate));
    } elseif ($startDate) {
        $filename .= '_from_' . date('Ymd', strtotime($startDate));
    } elseif ($endDate) {
        $filename .= '_to_' . date('Ymd', strtotime($endDate));
    }
    $filename .= '_' . date('Ymd_His') . '.xlsx';
    
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment;filename="' . $filename . '"');
    header('Cache-Control: max-age=0');
    
    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    
    // Clean up temporary files
    foreach ($result->fetch_all(MYSQLI_ASSOC) as $row) {
        if (isBase64Image($row['evidence'])) {
            $tempFile = base64ToTempFile($row['evidence']);
            if ($tempFile && file_exists($tempFile)) {
                unlink($tempFile);
            }
        }
    }
    
    exit;
}

// Handle Excel export for single record
if (isset($_POST['export_excel_single']) && !empty($_POST['id'])) {
    ob_end_clean();

    $id = $_POST['id'];
    $sql = "SELECT ic.id, ic.rcno, ic.nama, ic.item, ic.no_part, ic.qstok, ic.smpling, ic.ng, ic.ok, ic.ng_ratio,
                   ic.ng_kategori, ic.ng_detail, ic.check_dt, ic.check_usr, ic.status, ic.evidence, 
                   ng.ng_desc, ng.deskripsi  
            FROM incoming_check ic
            LEFT JOIN incoming_ng ng ON ic.ng_kategori = ng.id
            WHERE ic.id = ?";
    
    $stmt = $connwarehouse->prepare($sql);
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows == 0) {
        die(json_encode(['error' => 'Data inspeksi tidak ditemukan']));
    }
    
    $row = $result->fetch_assoc();
    
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    
    $headers = [
        'No Receipt', 'Supplier', 'Produk', 'No Part', 'Qty', 'Sampling', 'NG', 'OK', 
        'NG Ratio', 'Kategori NG', 'Detail NG', 'Bukti', 'Tanggal', 'Pengecek', 'Judge', 'Status'
    ];
    $sheet->fromArray($headers, NULL, 'A1');
    
    $judge = ($row['ng'] == 0 ? 'OK' : 'NG');
    $ngRatio = getNGRatioText($row['ng'], $row['ok']);
    $kategoriNG = ($row['ng_desc']) ? $row['ng_desc'] . ' - ' . $row['deskripsi'] : '';
    $checkDt = date("d/m/Y", strtotime($row['check_dt']));
    
    $data = [
        $row['rcno'],
        $row['nama'],
        $row['item'],
        $row['no_part'],
        $row['qstok'],
        $row['smpling'],
        $row['ng'],
        $row['ok'],
        $ngRatio,
        $kategoriNG,
        $row['ng_detail'] ?? '',
        '',
        $checkDt,
        $row['check_usr'],
        $judge,
        $row['status']
    ];
    
    $sheet->fromArray($data, NULL, 'A2');
    
    if (!empty($row['evidence'])) {
        $imagePath = isBase64Image($row['evidence']) ? base64ToTempFile($row['evidence']) : getValidImagePath($row['evidence']);
        if ($imagePath && file_exists($imagePath)) {
            $drawing = new \PhpOffice\PhpSpreadsheet\Worksheet\Drawing();
            $drawing->setPath($imagePath);
            $drawing->setCoordinates('L2');
            $drawing->setWidth(80);
            $drawing->setHeight(80);
            $drawing->setOffsetX(5);
            $drawing->setOffsetY(5);
            $drawing->setWorksheet($sheet);
            
            $sheet->getRowDimension(2)->setRowHeight(85);
        }
    }
    
    $lastColumn = $sheet->getHighestColumn();
    $lastRow = $sheet->getHighestRow();
    
    $sheet->getStyle('A1:' . $lastColumn . '1')->applyFromArray([
        'font' => ['bold' => true, 'size' => 12],
        'alignment' => [
            'horizontal' => Alignment::HORIZONTAL_CENTER,
            'vertical' => Alignment::VERTICAL_CENTER,
            'wrapText' => true
        ],
        'borders' => [
            'allBorders' => [
                'borderStyle' => Border::BORDER_THIN
            ]
        ],
        'fill' => [
            'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
            'startColor' => ['argb' => 'FF2C3E50']
        ],
        'font' => ['color' => ['argb' => 'FFFFFFFF']]
    ]);
    
    $columnWidths = [
        'A' => 20, 'B' => 30, 'C' => 30, 'D' => 20, 'E' => 12, 'F' => 12, 
        'G' => 12, 'H' => 12, 'I' => 15, 'J' => 40, 'K' => 50, 'L' => 25, 
        'M' => 20, 'N' => 20, 'O' => 15, 'P' => 15
    ];
    
    foreach ($columnWidths as $col => $width) {
        $sheet->getColumnDimension($col)->setWidth($width);
    }
    
    $sheet->getStyle('A1:' . $lastColumn . $lastRow)->applyFromArray([
        'borders' => [
            'allBorders' => [
                'borderStyle' => Border::BORDER_THIN
            ]
        ],
        'alignment' => [
            'horizontal' => Alignment::HORIZONTAL_LEFT,
            'vertical' => Alignment::VERTICAL_CENTER,
            'wrapText' => true
        ]
    ]);
    
    $sheet->getRowDimension(1)->setRowHeight(40);
    
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment;filename="History_Inspeksi_' . $row['rcno'] . '_' . date('Ymd_His') . '.xlsx"');
    header('Cache-Control: max-age=0');
    
    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    
    if (isBase64Image($row['evidence'])) {
        $tempFile = base64ToTempFile($row['evidence']);
        if ($tempFile && file_exists($tempFile)) {
            unlink($tempFile);
        }
    }
    
    exit;
}

// Handle update inspection via AJAX
if (isset($_POST['update_inspection']) && isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
    ob_end_clean();
    header('Content-Type: application/json');

    if (!in_array($_SESSION['golongan'], ['1', '2', '3', '4'])) {
        die(json_encode(['error' => 'Unauthorized']));
    }

    $id = $_POST['id'] ?? '';
    $sampling = intval($_POST['sampling'] ?? 0);
    $ng = intval($_POST['ng'] ?? 0);
    $ok = intval($_POST['ok'] ?? 0);
    $judge = $_POST['judge'] ?? 'OK';
    $ng_kategori = !empty($_POST['ng_kategori']) ? $_POST['ng_kategori'] : null;
    $ng_detail = $_POST['ng_detail'] ?? '';
    $check_dt = $_POST['check_dt'] ?? null;

    // Perbaikan bug: Konversi format datetime-local ke format MySQL DATETIME
    if (!empty($check_dt)) {
        // Ganti 'T' dengan spasi dan tambahkan detik ':00'
        $check_dt = str_replace('T', ' ', $check_dt) . ':00';
    }
    
    if (empty($id)) {
        die(json_encode(['error' => 'ID inspeksi tidak valid']));
    }
    
    if ($sampling < 1) {
        die(json_encode(['error' => 'Sampling harus minimal 1']));
    }
    
    if ($ng < 0) {
        die(json_encode(['error' => 'Nilai NG tidak boleh negatif']));
    }

    // Hitung OK berdasarkan sampling - NG
    $calculated_ok = $sampling - $ng;
    if ($calculated_ok < 0) {
        $calculated_ok = 0;
    }

    try {
        $connwarehouse->begin_transaction();

        $sql = "SELECT smpling, ng, ok, ng_ratio, evidence, rcno, status, check_dt FROM incoming_check WHERE id = ?";
        $stmt = $connwarehouse->prepare($sql);
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            $connwarehouse->rollback();
            die(json_encode(['error' => 'Data inspeksi tidak ditemukan']));
        }
        
        $row = $result->fetch_assoc();
        $originalSampling = $row['smpling'];
        $originalNg = $row['ng'];
        $originalOk = $row['ok'];
        $originalCheckDt = $row['check_dt'];
        $currentStatus = $row['status'];
        $currentEvidence = $row['evidence'] ?? '';
        $rcno = $row['rcno'] ?? '';

        // Validasi bahwa NG tidak boleh melebihi sampling
        if ($ng > $sampling) {
            $connwarehouse->rollback();
            die(json_encode(['error' => 'Jumlah NG tidak boleh melebihi sampling']));
        }

        // Hanya update status jika NG berubah atau judge berubah
        $status = $currentStatus; // Pertahankan status asli sebagai default
        if ($ng != $originalNg || $judge != ($originalNg == 0 ? 'OK' : 'NG')) {
            $status = ($judge == 'NG') ? 2 : 1;
        }

        $evidence = $currentEvidence;
        if (isset($_FILES['evidence']) && $_FILES['evidence']['error'] == UPLOAD_ERR_OK) {
            $newEvidence = handleImageUpload($_FILES['evidence'], $rcno);
            if ($newEvidence) {
                $evidence = $newEvidence;
                if (!empty($currentEvidence) && !isBase64Image($currentEvidence) && file_exists($currentEvidence)) {
                    unlink($currentEvidence);
                }
            } else {
                $connwarehouse->rollback();
                die(json_encode(['error' => 'Gagal mengupload gambar']));
            }
        }

        $sql = "UPDATE incoming_check SET 
                smpling = ?,
                ng = ?,
                ok = ?,
                ng_ratio = ?,
                ng_kategori = ?, 
                ng_detail = ?";
        
        $ngRatio = calculateNGRatio($ng, $calculated_ok);
        $params = [$sampling, $ng, $calculated_ok, $ngRatio, $ng_kategori, $ng_detail];
        $types = "iiidss";
        
        // Hanya update status jika diperlukan
        if ($status != $currentStatus) {
            $sql .= ", status = ?";
            $params[] = $status;
            $types .= "s";
        }
        
        if ($evidence != $currentEvidence) {
            $sql .= ", evidence = ?";
            $params[] = $evidence;
            $types .= "s";
        }
        
        // Hanya update check_dt jika NG berubah dan check_dt tidak kosong
        if ($ng != $originalNg && !empty($check_dt)) {
            $sql .= ", check_dt = ?";
            $params[] = $check_dt;
            $types .= "s";
        }
        
        $sql .= " WHERE id = ?";
        $params[] = $id;
        $types .= "i";
        
        $stmt = $connwarehouse->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        
        if ($stmt->affected_rows > 0 || $stmt->errno == 0) {
            $connwarehouse->commit();
            
            $response = [
                'success' => true,
                'message' => 'Data inspeksi berhasil diperbarui',
                'data' => [
                    'id' => $id,
                    'rcno' => $rcno,
                    'sampling' => $sampling,
                    'ng' => $ng,
                    'ok' => $calculated_ok,
                    'ng_ratio' => $ngRatio . '%',
                    'judge' => $judge,
                    'status' => $status,
                    'status_class' => ($status == 1) ? 'status-1' : ($status == 2 ? 'status-2' : 'status-0'),
                    'judge_class' => ($judge == 'OK') ? 'judge-ok' : 'judge-ng',
                    'evidence' => $evidence
                ]
            ];
            
            if (!empty($ng_kategori)) {
                $ngQuery = "SELECT ng_desc, deskripsi FROM incoming_ng WHERE id = ?";
                $ngStmt = $connwarehouse->prepare($ngQuery);
                $ngStmt->bind_param("i", $ng_kategori);
                $ngStmt->execute();
                $ngResult = $ngStmt->get_result();
                if ($ngResult->num_rows > 0) {
                    $ngRow = $ngResult->fetch_assoc();
                    $response['data']['ng_kategori_text'] = $ngRow['ng_desc'] . ' - ' . $ngRow['deskripsi'];
                }
            }
            
            echo json_encode($response);
        } else {
            $connwarehouse->rollback();
            echo json_encode(['error' => 'Tidak ada perubahan data']);
        }
    } catch (Exception $e) {
        $connwarehouse->rollback();
        echo json_encode(['error' => 'Terjadi kesalahan: ' . $e->getMessage()]);
    }
    exit;
}

// Handle delete inspection
if (isset($_POST['delete_inspection']) && isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
    ob_end_clean();
    header('Content-Type: application/json');

    if (!in_array($_SESSION['golongan'], ['1', '2', '3', '4'])) {
        echo json_encode(['error' => 'Unauthorized: Anda tidak memiliki izin untuk menghapus data']);
        exit;
    }

    $id = $_POST['id'] ?? '';
    
    if (empty($id)) {
        echo json_encode(['error' => 'ID inspeksi tidak valid']);
        exit;
    }

    try {
        $connwarehouse->begin_transaction();
        
        $sql = "SELECT evidence, rcno FROM incoming_check WHERE id = ?";
        $stmt = $connwarehouse->prepare($sql);
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            $connwarehouse->rollback();
            echo json_encode(['error' => 'Data inspeksi tidak ditemukan']);
            exit;
        }
        
        $row = $result->fetch_assoc();
        $evidencePath = $row['evidence'] ?? '';
        $rcno = $row['rcno'] ?? '';
        
        $sql = "DELETE FROM incoming_check WHERE id = ?";
        $stmt = $connwarehouse->prepare($sql);
        $stmt->bind_param("i", $id);
        $stmt->execute();
        
        if ($stmt->affected_rows > 0) {
            if (!empty($evidencePath) && !isBase64Image($evidencePath)) {
                $fullPath = getValidImagePath($evidencePath);
                if ($fullPath && file_exists($fullPath)) {
                    unlink($fullPath);
                }
            }
            
            $connwarehouse->commit();
            echo json_encode([
                'success' => true, 
                'message' => 'Data inspeksi berhasil dihapus',
                'id' => $id,
                'rcno' => $rcno
            ]);
        } else {
            $connwarehouse->rollback();
            echo json_encode(['error' => 'Gagal menghapus data inspeksi']);
        }
    } catch (Exception $e) {
        $connwarehouse->rollback();
        echo json_encode(['error' => 'Terjadi kesalahan: ' . $e->getMessage()]);
    }
    exit;
}

// Normal page display
if (!isset($_SERVER['HTTP_X_REQUESTED_WITH']) || strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) !== 'xmlhttprequest') {
    $current_page = basename($_SERVER['PHP_SELF']);
    $currUrl = $_SERVER['REQUEST_URI'];

    $stmt = fetchInspectionData($connwarehouse, null, null);
    $result = $stmt->get_result();
    ob_end_flush();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta content="width=device-width, initial-scale=1.0" name="viewport">
    <title>History Inspeksi</title>
    <link href="public/img/kyb-icon.ico" rel="icon">
    <link href="assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/vendor/bootstrap-icons/bootstrap-icons.css" rel="stylesheet">
    <link href="assets/vendor/simple-datatables/style.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <link rel="stylesheet" href="public/library/DataTables/datatables.min.css">
    <link rel="stylesheet" href="public/library/sweetalert2/dist/sweetalert2.min.css">
    <style>
        body {
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            font-family: 'Arial', sans-serif;
            background-color: #f8f9fa;
        }
        .container-fluid {
            width: 100%;
            max-width: 100%;
            padding: 0 15px;
        }
        .header {
            background-color: #fff;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            padding: 10px 15px;
            position: sticky;
            top: 0;
            z-index: 1030;
        }
        .card {
            border: none;
            border-radius: 10px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            margin-bottom: 20px;
        }
        .card-header {
            background-color: #2c3e50;
            color: white;
            border-radius: 10px 10px 0 0;
            padding: 12px 15px;
            font-weight: 600;
        }
        .card-body {
            padding: 20px;
        }
        .filter-section {
            background-color: #f8f9fa;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        .table-responsive {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            border-radius: 8px;
            box-shadow: 0 0 10px rgba(0, 0, 0, 0.05);
        }
        #receiptTable {
            width: 100% !important;
            border-collapse: separate;
            border-spacing: 0;
            font-size: 0.9rem;
        }
        #receiptTable thead th {
            background-color: #2c3e50;
            color: white;
            position: sticky;
            top: 0;
            z-index: 10;
            padding: 12px 8px;
            text-align: center;
            vertical-align: middle;
            white-space: nowrap;
            border: none;
        }
        #receiptTable tbody td {
            padding: 10px 8px;
            vertical-align: middle;
            border-bottom: 1px solid #e0e0e0;
            word-break: break-word;
            background-color: #fff;
        }
        #receiptTable tbody tr:nth-child(even) td {
            background-color: #f8f9fa;
        }
        #receiptTable tbody tr:hover td {
            background-color: #e9ecef;
        }
        .action-buttons {
            display: flex;
            gap: 8px;
            justify-content: center;
            flex-wrap: nowrap;
        }
        .action-buttons .btn {
            width: 32px;
            height: 32px;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 0;
            font-size: 0.9rem;
            border-radius: 4px;
        }
        .status-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 500;
            display: inline-block;
            text-align: center;
            min-width: 50px;
        }
        .status-0 { background-color: #6c757d; color: white; }
        .status-1 { background-color: #28a745; color: white; }
        .status-2 { background-color: #ffc107; color: #212529; }
        .judge-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 500;
            display: inline-block;
            text-align: center;
            min-width: 60px;
        }
        .judge-ok { background-color: #28a745; color: white; }
        .judge-ng { background-color: #dc3545; color: white; }
        .img-thumbnail {
            width: 60px;
            height: 60px;
            object-fit: cover;
            cursor: pointer;
            transition: transform 0.2s;
            border-radius: 4px;
            border: 1px solid #dee2e6;
        }
        .img-thumbnail:hover {
            transform: scale(1.05);
            box-shadow: 0 0 8px rgba(0, 0, 0, 0.2);
        }
        .truncate {
            max-width: 200px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .export-date-range {
            display: flex;
            gap: 10px;
            align-items: center;
            flex-wrap: wrap;
        }
        .export-date-range input {
            width: 140px;
            font-size: 0.9rem;
            padding: 6px;
            border: 1px solid #ced4da;
            border-radius: 4px;
        }
        .dataTables_wrapper .dataTables_paginate .paginate_button {
            padding: 0.3em 0.8em;
            margin-left: 3px;
            border-radius: 4px;
            font-size: 0.9rem;
            border: 1px solid #dee2e6;
        }
        .dataTables_wrapper .dataTables_paginate .paginate_button.current {
            background: #2c3e50 !important;
            color: white !important;
            border: 1px solid #2c3e50;
        }
        .dataTables_wrapper .dataTables_paginate .paginate_button:hover {
            background: #e9ecef !important;
            border: 1px solid #dee2e6;
        }
        .dataTables_wrapper .dataTables_info {
            padding-top: 0.8em;
            font-size: 0.9rem;
        }
        .dataTables_wrapper .dataTables_filter input {
            border: 1px solid #ced4da;
            border-radius: 4px;
            padding: 5px 10px;
            font-size: 0.9rem;
        }
        .table-responsive::-webkit-scrollbar {
            height: 8px;
        }
        .table-responsive::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 5px;
        }
        .table-responsive::-webkit-scrollbar-thumb {
            background: #2c3e50;
            border-radius: 5px;
        }
        .table-responsive::-webkit-scrollbar-thumb:hover {
            background: #1a252f;
        }
        #receiptTable th:first-child,
        #receiptTable td:first-child {
            position: sticky;
            left: 0;
            z-index: 5;
        }
        #receiptTable th:last-child,
        #receiptTable td:last-child {
            position: sticky;
            right: 0;
            z-index: 5;
        }
        #receiptTable thead th:first-child,
        #receiptTable thead th:last-child {
            z-index: 11;
        }

        /* Modal styles */
        .modal-content {
            border-radius: 10px;
        }
        .modal-header {
            background-color: #2c3e50;
            color: white;
            border-radius: 10px 10px 0 0;
        }
        .modal-dialog {
            max-width: 90%;
            margin: 1.75rem auto;
        }

        /* Responsive Adjustments */
        @media (max-width: 1200px) {
            #receiptTable {
                font-size: 0.85rem;
            }
            #receiptTable th, #receiptTable td {
                padding: 8px 6px;
            }
            .action-buttons {
                gap: 6px;
            }
            .action-buttons .btn {
                width: 30px;
                height: 30px;
            }
        }

        @media (max-width: 991px) {
            .header .container-fluid {
                flex-direction: column;
                gap: 12px;
            }
            .header nav {
                justify-content: center;
                width: 100%;
            }
            .export-date-range {
                justify-content: center;
            }
            .filter-section .row {
                flex-direction: column;
                gap: 12px;
            }
            .filter-section .col-md-4 {
                width: 100%;
            }
            .action-buttons {
                flex-direction: row;
                gap: 5px;
            }
            .action-buttons .btn {
                width: 28px;
                height: 28px;
                font-size: 0.85rem;
            }
        }

        @media (max-width: 767px) {
            #receiptTable {
                font-size: 0.8rem;
            }
            #receiptTable th, #receiptTable td {
                padding: 6px 4px;
            }
            .img-thumbnail {
                width: 50px;
                height: 50px;
            }
            .modal-dialog {
                margin: 0.5rem;
                max-width: 95%;
            }
            .card-body {
                padding: 15px;
            }
            .export-date-range input {
                width: 100%;
                max-width: 180px;
            }
            .status-badge, .judge-badge {
                font-size: 0.75rem;
                padding: 5px 10px;
                min-width: 45px;
            }
        }

        @media (max-width: 575px) {
            .header img {
                width: 100px;
            }
            .card-header {
                font-size: 0.95rem;
            }
            .modal-header h5 {
                font-size: 1rem;
            }
            .filter-section {
                padding: 12px;
            }
            #receiptTable {
                font-size: 0.75rem;
            }
            #receiptTable th, #receiptTable td {
                padding: 5px 3px;
            }
            .action-buttons {
                flex-direction: column;
                gap: 4px;
            }
            .action-buttons .btn {
                width: 100%;
                max-width: 80px;
                height: 30px;
            }
            .status-badge, .judge-badge {
                font-size: 0.7rem;
                padding: 4px 8px;
                min-width: 40px;
            }
        }
    </style>
</head>
<body>
    <header id="header" class="header fixed-top d-flex align-items-center">
        <div class="container-fluid d-flex justify-content-between align-items-center">
            <div class="d-flex align-items-center">
                <img src="public/img/kayaba-logo.png" alt="Logo" class="me-3" style="width: 125px; height: auto;">
            </div>
            <div class="d-flex justify-content-center flex-grow-1">
                <nav class="d-flex align-items-center">
                    <a href="dashboard.php"
                       class="nav-link mx-2 <?php echo strpos($currUrl, 'dashboard') !== false ? 'text-danger' : ''; ?>"
                       id="dashboard-link">
                        <span>Beranda</span>
                    </a>
                    <a href="HistoryInspeksi.php"
                       class="nav-link mx-2 <?php echo strpos($currUrl, 'HistoryInspeksi') !== false ? 'text-danger' : ''; ?>"
                       id="history-inspeksi-link">
                        <span>History Inspeksi</span>
                    </a>
                    <?php if (in_array($_SESSION['golongan'], ['1', '2', '3'])): ?>
                    <a href="MasterLajur.php"
                       class="nav-link mx-2 <?php echo strpos($currUrl, 'MasterLajur') !== false ? 'text-danger' : ''; ?>"
                       id="master-lajur-link">
                        <span>Master Lajur</span>
                    </a>
                    <?php endif; ?>
                </nav>
            </div>
            <div class="row">
                <div class="d-flex justify-content-end w-100">
                    <div class="dropdown">
                        <span class="dropdown-toggle me-2" id="userDropdown" data-bs-toggle="dropdown"
                              aria-expanded="false" style="cursor: pointer;">
                            Hallo, <strong>
                                <?php
                                $firstName = explode(' ', $_SESSION['full_name'])[0];
                                echo htmlspecialchars($firstName);
                                ?>!
                            </strong>
                            <small class="text-muted">(Golongan: <?php echo htmlspecialchars($_SESSION['golongan']); ?>)</small>
                        </span>
                        <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="userDropdown">
                            <li>
                                <a class="dropdown-item d-flex align-items-center" href="index.php?logout=true">
                                    <i class="bi bi-box-arrow-right me-2"></i> Keluar
                                </a>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <main id="main" class="main flex-grow-1">
        <div class="container-fluid">
            <div class="card mt-3">
                <div class="card-header">
                    <h5 class="text-center mb-0" style="font-weight: 600;">History Data Hasil Inspeksi</h5>
                </div>
                <div class="card-body">
                    <div class="filter-section">
                        <div class="row align-items-center">
                            <div class="col-md-4 mb-3 mb-md-0">
                                <label for="filterDate" class="form-label">Filter Tanggal:</label>
                                <input type="date" id="filterDate" class="form-control form-control-sm" />
                            </div>
                            <div class="col-md-4 mb-3 mb-md-0">
                                <div class="d-flex align-items-center">
                                    <!-- Optional filter controls can be added here -->
                                </div>
                            </div>
                            <div class="col-md-4 text-md-end">
                                <form method="post" id="exportForm" class="d-inline">
                                    <div class="export-date-range">
                                        <input type="date" class="form-control form-control-sm" name="start_date" id="exportStartDate" placeholder="Mulai">
                                        <span class="input-group-text">s/d</span>
                                        <input type="date" class="form-control form-control-sm" name="end_date" id="exportEndDate" placeholder="Akhir">
                                        <button type="submit" name="export_excel" class="btn btn-success btn-sm">
                                            <i class="bi bi-file-excel me-1"></i> Export
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                    
                    <div class="table-responsive">
                        <table class="table table-hover" id="receiptTable">
                            <thead>
                                <tr>
                                    <th>No Receipt</th>
                                    <th>Supplier</th>
                                    <th>Produk</th>
                                    <th>No Part</th>
                                    <th>Qty</th>
                                    <th>Sampling</th>
                                    <th>NG</th>
                                    <th>OK</th>
                                    <th>NG Ratio</th>
                                    <th>Kategori NG</th>
                                    <th>Detail NG</th>
                                    <th>Bukti</th>
                                    <th>Tanggal</th>
                                    <th>Pengecek</th>
                                    <th>Judge</th>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                if ($result->num_rows > 0) {
                                    while ($row = $result->fetch_assoc()) {
                                        $ngRatio = getNGRatioText($row['ng'], $row['ok']);
                                        $evidence = $row['evidence'] ?? '';
                                        $isBase64 = isBase64Image($evidence);
                                        $imagePath = $isBase64 ? $evidence : getValidImagePath($evidence);
                                        
                                        $status = $row['status'] ?? '0';
                                        $statusClass = '';
                                        $statusText = $status;
                                        switch($status) {
                                            case '1':
                                                $statusClass = 'status-1';
                                                break;
                                            case '2':
                                                $statusClass = 'status-2';
                                                break;
                                            default:
                                                $statusClass = 'status-0';
                                        }
                                        
                                        $judge = ($row['ng'] == 0 ? 'OK' : 'NG');
                                        $judgeClass = ($judge == 'OK') ? 'judge-ok' : 'judge-ng';
                                        
                                        echo "<tr data-id='" . htmlspecialchars($row['id'] ?? '') . "' data-rcno='" . htmlspecialchars($row['rcno'] ?? '') . "'>";
                                        echo "<td class='fw-semibold'>" . htmlspecialchars($row['rcno'] ?? '') . "</td>";
                                        echo "<td>" . htmlspecialchars($row['nama'] ?? '') . "</td>";
                                        echo "<td>" . htmlspecialchars($row['item'] ?? '') . "</td>";
                                        echo "<td>" . htmlspecialchars($row['no_part'] ?? '') . "</td>";
                                        echo "<td class='text-center'>" . htmlspecialchars($row['qstok'] ?? '') . "</td>";
                                        echo "<td class='text-center'>" . htmlspecialchars($row['smpling'] ?? '') . "</td>";
                                        echo "<td class='text-center'>" . htmlspecialchars($row['ng'] ?? '') . "</td>";
                                        echo "<td class='text-center'>" . htmlspecialchars($row['ok'] ?? '') . "</td>";
                                        echo "<td class='text-center fw-bold'>" . htmlspecialchars($row['ng_ratio'] ?? '') . "</td>";
                                        echo "<td>" . (($row['ng_desc']) ? htmlspecialchars($row['ng_desc'] . ' - ' . $row['deskripsi']) : '') . "</td>";
                                        echo "<td class='truncate' title='" . htmlspecialchars($row['ng_detail'] ?? '') . "'>" . htmlspecialchars($row['ng_detail'] ?? '') . "</td>";
                                        
                                        echo "<td class='text-center'>";
                                        if ($isBase64) {
                                            echo "<img src='" . htmlspecialchars($evidence) . "' alt='Evidence' class='img-thumbnail' data-bs-toggle='modal' data-bs-target='#imageModal' onclick=\"showImage('" . htmlspecialchars($evidence) . "')\">";
                                        } else if ($imagePath) {
                                            echo "<img src='" . htmlspecialchars($imagePath) . "' alt='Evidence' class='img-thumbnail' data-bs-toggle='modal' data-bs-target='#imageModal' onclick=\"showImage('" . htmlspecialchars($imagePath) . "')\">";
                                        } else {
                                            echo "<img src='public/img/placeholder.png' alt='No Image' class='img-thumbnail' style='opacity: 0.5;'>";
                                        }
                                        echo "</td>";
                                        
                                        echo "<td>" . htmlspecialchars(date("d/m/Y", strtotime($row['check_dt']))) . "</td>";
                                        echo "<td>" . htmlspecialchars($row['check_usr'] ?? '') . "</td>";
                                        echo "<td class='text-center'><span class='judge-badge $judgeClass'>$judge</span></td>";
                                        echo "<td class='text-center'><span class='status-badge $statusClass'>$statusText</span></td>";
                                        
                                        echo "<td class='text-center'>";
                                        echo "<div class='action-buttons'>";
                                        echo "<form method='post' class='d-inline'>";
                                        echo "<input type='hidden' name='id' value='" . htmlspecialchars($row['id']) . "'>";
                                        echo "<button type='submit' name='export_excel_single' class='btn btn-sm btn-success' title='Export to Excel'>";
                                        echo "<i class='bi bi-file-excel'></i>";
                                        echo "</button>";
                                        echo "</form>";
                                        
                                        if (in_array($_SESSION['golongan'], ['1', '2', '3', '4'])) {
                                            echo "<button class='btn btn-sm btn-primary edit-btn' title='Edit' data-id='" . htmlspecialchars($row['id']) . "' data-rcno='" . htmlspecialchars($row['rcno']) . "'>";
                                            echo "<i class='bi bi-pencil'></i>";
                                            echo "</button>";
                                        }
                                        
                                        if (in_array($_SESSION['golongan'], ['1', '2', '3', '4'])) {
                                            echo "<button class='btn btn-sm btn-danger delete-btn' title='Hapus' data-id='" . htmlspecialchars($row['id']) . "'>";
                                            echo "<i class='bi bi-trash'></i>";
                                            echo "</button>";
                                        }
                                        echo "</div>";
                                        echo "</td>";
                                        
                                        echo "</tr>";
                                    }
                                } else {
                                    echo "<tr><td colspan='17' class='text-center py-4'>Tidak ada data ditemukan</td></tr>";
                                }
                                ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <div class="modal fade" id="imageModal" tabindex="-1" aria-labelledby="imageModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title text-center w-100" id="imageModalLabel">Bukti NG</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body text-center">
                    <img id="modalImage" src="" alt="Preview" style="max-width: 100%; max-height: 80vh;">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="editModal" tabindex="-1" aria-labelledby="editModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="editModalLabel">Edit Data Inspeksi</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="editForm" method="post" enctype="multipart/form-data">
                    <div class="modal-body">
                        <input type="hidden" name="id" id="editId">
                        <input type="hidden" name="rcno" id="editRcno">
                        <input type="hidden" name="update_inspection" value="1">
                        <div class="row mb-3">
                            <div class="col-md-6 mb-3 mb-md-0">
                                <label class="form-label">No Receipt</label>
                                <input type="text" class="form-control form-control-sm" id="editNoReceipt" readonly>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Supplier</label>
                                <input type="text" class="form-control form-control-sm" id="editSupplier" readonly>
                            </div>
                        </div>
                        <div class="row mb-3">
                            <div class="col-md-6 mb-3 mb-md-0">
                                <label class="form-label">Produk</label>
                                <input type="text" class="form-control form-control-sm" id="editProduk" readonly>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">No Part</label>
                                <input type="text" class="form-control form-control-sm" id="editNoPart" readonly>
                            </div>
                        </div>
                        <div class="row mb-3">
                            <div class="col-md-4 mb-3 mb-md-0">
                                <label class="form-label">Quantity</label>
                                <input type="number" class="form-control form-control-sm" name="qty" id="editQty" readonly>
                            </div>
                            <div class="col-md-4 mb-3 mb-md-0">
                                <label class="form-label">Sampling</label>
                                <input type="number" class="form-control form-control-sm" name="sampling" id="editSampling" required min="1">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Tanggal Inspeksi</label>
                                <input type="datetime-local" class="form-control form-control-sm" name="check_dt" id="editCheckDt" required>
                            </div>
                        </div>
                        <div class="row mb-3">
                            <div class="col-md-4 mb-3 mb-md-0">
                                <label class="form-label">NG</label>
                                <input type="number" class="form-control form-control-sm" name="ng" id="editNg" required min="0">
                            </div>
                            <div class="col-md-4 mb-3 mb-md-0">
                                <label class="form-label">OK</label>
                                <input type="number" class="form-control form-control-sm" name="ok" id="editOk" required min="0" readonly>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Judge</label>
                                <select class="form-select form-control-sm" name="judge" id="editJudge" required>
                                    <option value="OK">OK</option>
                                    <option value="NG">NG</option>
                                </select>
                            </div>
                        </div>
                        <div class="row mb-3">
                            <div class="col-md-6 mb-3 mb-md-0">
                                <label class="form-label">NG Kategori</label>
                                <select class="form-select form-control-sm" name="ng_kategori" id="editNgKategori">
                                    <option value="">Pilih Kategori NG</option>
                                    <?php
                                    $ngQuery = "SELECT id, ng_desc, deskripsi FROM incoming_ng";
                                    $ngResult = $connwarehouse->query($ngQuery);
                                    while ($ngRow = $ngResult->fetch_assoc()) {
                                        echo "<option value='" . $ngRow['id'] . "'>" . htmlspecialchars($ngRow['ng_desc'] . ' - ' . $ngRow['deskripsi']) . "</option>";
                                    }
                                    ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">NG Ratio</label>
                                <input type="text" class="form-control form-control-sm" id="editNgRatio" readonly>
                            </div>
                        </div>
                        <div class="row mb-3">
                            <div class="col-12">
                                <label class="form-label">Detail NG</label>
                                <textarea class="form-control form-control-sm" name="ng_detail" id="editNgDetail" rows="3"></textarea>
                            </div>
                        </div>
                        <div class="row mb-3">
                            <div class="col-12">
                                <label class="form-label">Bukti NG</label>
                                <input type="file" class="form-control form-control-sm" name="evidence" id="editEvidence" accept="image/*">
                                <small class="text-muted">Biarkan kosong jika tidak ingin mengubah gambar</small>
                                <div class="mt-2" id="currentEvidencePreview"></div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary btn-sm">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="deleteModal" tabindex="-1" aria-labelledby="deleteModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="deleteModalLabel">Konfirmasi Hapus Data</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="deleteForm" method="post">
                    <input type="hidden" name="id" id="deleteId">
                    <input type="hidden" name="delete_inspection" value="1">
                    <div class="modal-body">
                        <p>Apakah Anda yakin ingin menghapus data inspeksi ini? Data yang dihapus tidak dapat dikembalikan.</p>
                        <p class="fw-bold" id="deleteRcnoText"></p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="public/library/jquery/dist/jquery.min.js"></script>
    <script src="assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="assets/vendor/simple-datatables/simple-datatables.js"></script>
    <script src="public/library/DataTables/datatables.min.js"></script>
    <script src="public/library/sweetalert2/dist/sweetalert2.all.min.js"></script>
    <script src="assets/js/main.js"></script>

    <script>
        $(document).ready(function () {
            var table = $('#receiptTable').DataTable({
                dom: '<"top"lf>rt<"bottom"ip>',
                language: {
                    lengthMenu: "Tampilkan _MENU_ data per halaman",
                    zeroRecords: "Tidak ada data yang ditemukan",
                    info: "Menampilkan _START_ sampai _END_ dari _TOTAL_ data",
                    infoEmpty: "Menampilkan 0 sampai 0 dari 0 data",
                    infoFiltered: "(disaring dari _MAX_ total data)",
                    search: "Cari:",
                    paginate: {
                        first: "Pertama",
                        last: "Terakhir",
                        next: "Berikutnya",
                        previous: "Sebelumnya"
                    }
                },
                pageLength: 10,
                lengthMenu: [[10, 25, 50, 100, -1], [10, 25, 50, 100, "Semua"]],
                scrollX: true,
                scrollCollapse: true,
                fixedHeader: true,
                responsive: true,
                columnDefs: [
                    { targets: [4, 5, 6, 7, 8, 14, 15, 16], className: 'dt-center' },
                    { targets: [0, 4, 5, 6, 7, 8, 11, 12, 13, 14, 15, 16], width: 'auto' },
                    { targets: [1, 2, 3, 9, 10], width: 'auto' }
                ],
                initComplete: function() {
                    $('.dataTables_length select').addClass('form-select form-control-sm');
                    $('.dataTables_filter input').addClass('form-control form-control-sm');
                }
            });
            
            $('#filterDate').change(function () {
                var selectedDate = $(this).val();
                if (selectedDate) {
                    var dateParts = selectedDate.split('-');
                    var searchDate = dateParts[2] + '/' + dateParts[1] + '/' + dateParts[0];
                    table.column(12).search(searchDate).draw();
                } else {
                    table.column(12).search('').draw();
                }
            });
            
            $('#exportForm').on('submit', function(e) {
                var startDate = $('#exportStartDate').val();
                var endDate = $('#exportEndDate').val();
                
                if (startDate && endDate && startDate > endDate) {
                    Swal.fire({
                        icon: 'error',
                        title: 'Error',
                        text: 'Tanggal mulai harus sebelum tanggal akhir'
                    });
                    return false;
                }
                return true;
            });
            
            $('#editNg').on('input', function() {
                var ng = parseInt($('#editNg').val()) || 0;
                var sampling = parseInt($('#editSampling').val()) || 0;
                
                var ok = sampling - ng;
                if (ok < 0) ok = 0;
                
                $('#editOk').val(ok);
                
                var ngRatio = calculateNGRatio(ng, ok);
                $('#editNgRatio').val(ngRatio + '%');
                
                if (ng > 0) {
                    $('#editJudge').val('NG');
                } else {
                    $('#editJudge').val('OK');
                }
            });
            
            $('#editSampling').on('input', function() {
                var sampling = parseInt($('#editSampling').val()) || 0;
                var ng = parseInt($('#editNg').val()) || 0;
                
                var ok = sampling - ng;
                if (ok < 0) ok = 0;
                
                $('#editOk').val(ok);
                
                var ngRatio = calculateNGRatio(ng, ok);
                $('#editNgRatio').val(ngRatio + '%');
            });
            
            function calculateNGRatio(ng, ok) {
                var total = ng + ok;
                if (total <= 0) return 0;
                return Math.round((ng / total) * 100 * 100) / 100;
            }
            
            $(document).on('click', '.edit-btn', function() {
                var id = $(this).data('id');
                var rcno = $(this).data('rcno');
                
                Swal.fire({
                    title: 'Memuat Data...',
                    allowOutsideClick: false,
                    didOpen: () => {
                        Swal.showLoading();
                    }
                });
                
                $.ajax({
                    url: 'upload/getInspectionData.php',
                    method: 'POST',
                    data: { id: id },
                    dataType: 'json',
                    success: function(response) {
                        Swal.close();
                        
                        if (response.error) {
                            Swal.fire({
                                icon: 'error',
                                title: 'Error',
                                text: response.error
                            });
                            return;
                        }
                        
                        $('#editId').val(response.id);
                        $('#editRcno').val(response.rcno);
                        $('#editNoReceipt').val(response.rcno);
                        $('#editSupplier').val(response.nama);
                        $('#editProduk').val(response.item);
                        $('#editNoPart').val(response.no_part);
                        $('#editQty').val(response.qstok);
                        $('#editSampling').val(response.smpling);
                        $('#editNg').val(response.ng).data('original', response.ng);
                        $('#editOk').val(response.ok).data('original', response.ok);
                        $('#editJudge').val(response.ng == 0 ? 'OK' : 'NG');
                        $('#editNgKategori').val(response.ng_kategori || '');
                        $('#editNgDetail').val(response.ng_detail || '');
                        
                        var ngRatio = calculateNGRatio(response.ng, response.ok);
                        $('#editNgRatio').val(ngRatio + '%');
                        
                        if (response.check_dt) {
                            var checkDt = new Date(response.check_dt);
                            if (!isNaN(checkDt.getTime())) {
                                var year = checkDt.getFullYear();
                                var month = String(checkDt.getMonth() + 1).padStart(2, '0');
                                var day = String(checkDt.getDate()).padStart(2, '0');
                                var hours = String(checkDt.getHours()).padStart(2, '0');
                                var minutes = String(checkDt.getMinutes()).padStart(2, '0');
                                var formattedDateTime = `${year}-${month}-${day}T${hours}:${minutes}`;
                                $('#editCheckDt').val(formattedDateTime);
                            }
                        }
                        
                        $('#currentEvidencePreview').html('');
                        if (response.evidence) {
                            var evidencePath = response.evidence;
                            if (isBase64Image(response.evidence) || evidencePath.startsWith('http')) {
                                $('#currentEvidencePreview').html(
                                    '<p class="mb-1">Bukti saat ini:</p>' +
                                    '<img src="' + evidencePath + '" class="img-thumbnail" style="max-width: 200px;">'
                                );
                            } else {
                                var basePaths = [
                                    'public/img/evidence/',
                                    'public/img/',
                                    'uploads/',
                                    ''
                                ];
                                
                                var found = false;
                                for (var i = 0; i < basePaths.length; i++) {
                                    var fullPath = basePaths[i] + evidencePath;
                                    $.ajax({
                                        url: fullPath,
                                        type: 'HEAD',
                                        async: false,
                                        success: function() {
                                            $('#currentEvidencePreview').html(
                                                '<p class="mb-1">Bukti saat ini:</p>' +
                                                '<img src="' + fullPath + '" class="img-thumbnail" style="max-width: 200px;">'
                                            );
                                            found = true;
                                        }
                                    });
                                    if (found) break;
                                }
                                
                                if (!found) {
                                    $('#currentEvidencePreview').html(
                                        '<p class="text-danger">Gambar tidak ditemukan: ' + evidencePath + '</p>'
                                    );
                                }
                            }
                        }
                        
                        $('#editModal').modal('show');
                    },
                    error: function(xhr, status, error) {
                        Swal.close();
                        Swal.fire({
                            icon: 'error',
                            title: 'Error',
                            text: 'Gagal memuat data inspeksi: ' + error
                        });
                    }
                });
            });
            
            $(document).on('click', '.delete-btn', function(e) {
                e.preventDefault();
                var id = $(this).data('id');
                var rcno = $(this).closest('tr').data('rcno');
                
                $('#deleteId').val(id);
                $('#deleteRcnoText').text('No Receipt: ' + rcno);
                $('#deleteModal').modal('show');
            });
            
            $('#editForm').on('submit', function(e) {
                e.preventDefault();
                
                var sampling = parseInt($('#editSampling').val()) || 0;
                var ng = parseInt($('#editNg').val()) || 0;
                var ok = parseInt($('#editOk').val()) || 0;
                
                if (sampling < 1) {
                    Swal.fire({
                        icon: 'error',
                        title: 'Validasi Gagal',
                        text: 'Sampling harus minimal 1'
                    });
                    return false;
                }
                
                if (ng < 0) {
                    Swal.fire({
                        icon: 'error',
                        title: 'Validasi Gagal',
                        text: 'Nilai NG tidak boleh negatif'
                    });
                    return false;
                }
                
                if (ng > sampling) {
                    Swal.fire({
                        icon: 'error',
                        title: 'Validasi Gagal',
                        text: 'Jumlah NG tidak boleh melebihi sampling'
                    });
                    return false;
                }

                var formData = new FormData(this);
                
                Swal.fire({
                    title: 'Menyimpan Perubahan...',
                    allowOutsideClick: false,
                    didOpen: () => {
                        Swal.showLoading();
                    }
                });
                
                $.ajax({
                    url: window.location.href,
                    method: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    dataType: 'json',
                    success: function(response) {
                        Swal.close();
                        
                        if (response.error) {
                            Swal.fire({
                                icon: 'error',
                                title: 'Gagal',
                                text: response.error
                            });
                            return;
                        }
                        
                        Swal.fire({
                            icon: 'success',
                            title: 'Berhasil',
                            text: response.message,
                            timer: 1500,
                            showConfirmButton: false
                        }).then(() => {
                            $('#editModal').modal('hide');
                            setTimeout(() => {
                                window.location.reload();
                            }, 1500);
                        });
                    },
                    error: function(xhr, status, error) {
                        Swal.close();
                        Swal.fire({
                            icon: 'error',
                            title: 'Gagal',
                            text: 'Terjadi kesalahan: ' + error
                        });
                    }
                });
            });
            
            $('#deleteForm').on('submit', function(e) {
                e.preventDefault();
                
                var formData = $(this).serialize();
                
                Swal.fire({
                    title: 'Menghapus Data...',
                    allowOutsideClick: false,
                    didOpen: () => {
                        Swal.showLoading();
                    }
                });
                
                $.ajax({
                    url: window.location.href,
                    method: 'POST',
                    data: formData,
                    dataType: 'json',
                    success: function(response) {
                        Swal.close();
                        
                        if (response.error) {
                            Swal.fire({
                                icon: 'error',
                                title: 'Gagal',
                                text: response.error
                            });
                            return;
                        }
                        
                        Swal.fire({
                            icon: 'success',
                            title: 'Berhasil',
                            text: response.message,
                            timer: 1500,
                            showConfirmButton: false
                        }).then(() => {
                            $('#deleteModal').modal('hide');
                            setTimeout(() => {
                                window.location.reload();
                            }, 1500);
                        });
                    },
                    error: function(xhr, status, error) {
                        Swal.close();
                        Swal.fire({
                            icon: 'error',
                            title: 'Gagal',
                            text: 'Terjadi kesalahan: ' + error
                        });
                    }
                });
            });
            
            function isBase64Image(str) {
                return typeof str === 'string' && str.startsWith('data:image/');
            }
            
            function showImage(imageSrc) {
                if (isBase64Image(imageSrc)) {
                    $('#modalImage').attr('src', imageSrc);
                    return;
                }
                
                var baseUrl = window.location.origin + window.location.pathname;
                baseUrl = baseUrl.substring(0, baseUrl.lastIndexOf('/') + 1);
                
                if (!imageSrc.startsWith('http') && !imageSrc.startsWith('/')) {
                    imageSrc = baseUrl + imageSrc;
                }
                
                $('#modalImage').attr('src', imageSrc);
            }
            
            $('#imageModal').on('show.bs.modal', function (event) {
                var button = $(event.relatedTarget);
                var imageSrc = button.attr('onclick').match(/showImage\('([^']+)'/)[1];
                showImage(imageSrc);
            });
        });
    </script>
</body>
</html>

<?php
}
$connwarehouse->close();
?>