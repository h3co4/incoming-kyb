<?php
include 'config.php';
$current_page = basename($_SERVER['PHP_SELF']);
session_start(); // Start the session

// Debug mode for troubleshooting
if (isset($_GET['debug']) && $_GET['debug'] == 'true') {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
    
    // Sample debug query to check data
    $debug_query = "SELECT COUNT(*) as total_records, 
                   SUM(CASE WHEN ng > 0 THEN 1 ELSE 0 END) as records_with_ng,
                   SUM(CASE WHEN ok > 0 THEN 1 ELSE 0 END) as records_with_ok
                   FROM incoming_check";
    $debug_result = $connwarehouse->query($debug_query);
    $debug_counts = $debug_result->fetch_assoc();
    
    echo "<pre>Database records summary:";
    print_r($debug_counts);
    echo "</pre>";
}

if (!isset($_SESSION['npk'])) {
    header('Location: index.php');
    exit();
}

// Only define getNameFromUsers() if it's not already defined
if (!function_exists('getNameFromUsers')) {
    // Helper function to get user name
    function getNameFromUsers($connlembur, $userId) {
        // Implement your logic to get user name from the users table
        // This is a stub function - replace with your actual implementation
        return "User " . $userId;
    }
}

// API endpoint untuk mendapatkan data berdasarkan rcno
if (isset($_GET['rcno']) && !isset($_GET['action'])) {
    $rcno = $_GET['rcno'];
    // Modified query - removed strict constraints
    $sql = "SELECT ic.*, ng.ng_desc, ng.deskripsi 
    FROM incoming_check ic
    LEFT JOIN incoming_ng ng ON ic.ng_kategori = ng.id
    WHERE rcno = ?
    ORDER BY ic.trdt DESC";
    
    $stmt = $connwarehouse->prepare($sql);
    $stmt->bind_param('s', $rcno);
    $stmt->execute();
    $result = $stmt->get_result();

    $data = [];
    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $row['check_user_name'] = getNameFromUsers($connlembur, $row['check_usr']);
            $data[] = $row; // Tambahkan setiap baris data ke array
        }
    }
    
    header('Content-Type: application/json');
    echo json_encode($data); // Return semua data dalam format JSON
    exit(); // Stop script execution
}

// API endpoint untuk filter berdasarkan status dan supplier
if (isset($_GET['action']) && $_GET['action'] == 'filter') {
    $status = isset($_GET['status']) ? $_GET['status'] : null;
    $supplier = isset($_GET['supplier']) ? $_GET['supplier'] : null;
    
    $startOfWeek = date('Y-m-d', strtotime('monday this week'));
    $endOfWeek = date('Y-m-d', strtotime('sunday this week'));
    
    $sql = "SELECT ic.rcno, ic.orno, ic.nama, ic.bpid, MIN(ic.trdt) as trdt 
            FROM incoming_check ic
            LEFT JOIN incoming_ng ng ON ic.ng_kategori = ng.id
            WHERE ic.trdt BETWEEN ? AND ?";
    
    $params = [$startOfWeek, $endOfWeek];
    $types = 'ss';
    
    if ($supplier) {
        $sql .= " AND ic.nama = ?";
        $params[] = $supplier;
        $types .= 's';
    }
    
    $sql .= " GROUP BY ic.rcno, ic.orno, ic.nama, ic.bpid";
    
    $stmt = $connwarehouse->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    
    $result = $stmt->get_result();
    $data = [];
    
    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $rcno = $row['rcno'];
            $subquery = "SELECT ic.ok, ic.ng FROM incoming_check ic WHERE ic.rcno = ? ORDER BY ic.trdt DESC";
            $substmt = $connwarehouse->prepare($subquery);
            $substmt->bind_param('s', $rcno);
            $substmt->execute();
            $subresult = $substmt->get_result();
            
            $all_ok = true;
            $has_data = false;
            
            while ($subrow = $subresult->fetch_assoc()) {
                if (!empty($subrow['ok']) || !empty($subrow['ng'])) {
                    $has_data = true;
                    if (empty($subrow['ok']) || $subrow['ng'] > 0) {
                        $all_ok = false;
                    }
                }
            }
            
            // Don't mark as all_ok if there's no data
            if (!$has_data) {
                $all_ok = false;
            }
            
            // Filter berdasarkan status
            if ($status == 'belum-dicek' && $all_ok) {
                continue; // Skip jika filter belum dicek tapi sudah OK
            } else if ($status == 'sudah-dicek' && !$all_ok) {
                continue; // Skip jika filter sudah dicek tapi belum OK
            }
            
            $row['status'] = $all_ok ? 'sudah-dicek' : 'belum-dicek';
            $data[] = $row;
        }
    }
    
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'data' => $data]);
    exit();
}

// Handle update dari form lajur
if (isset($_POST['action']) && $_POST['action'] == 'updateLajur') {
    $suppliers = $_POST['suppliers'];
    $status = $_POST['status'];
    
    $success = true;
    $message = "";
    
    // Mulai transaksi
    $connwarehouse->begin_transaction();
    
    try {
        foreach ($suppliers as $supplier) {
            $sql = "UPDATE supplier_lajur SET status = ? WHERE nama = ?";
            $stmt = $connwarehouse->prepare($sql);
            
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $connwarehouse->error);
            }
            
            $stmt->bind_param('is', $status, $supplier);
            $result = $stmt->execute();
            
            if (!$result) {
                throw new Exception("Execute failed: " . $stmt->error);
            }
            
            // Jika supplier belum ada dalam database, tambahkan
            if ($stmt->affected_rows == 0) {
                $sql = "INSERT INTO supplier_lajur (nama, status) VALUES (?, ?)";
                $stmt = $connwarehouse->prepare($sql);
                
                if (!$stmt) {
                    throw new Exception("Prepare failed: " . $connwarehouse->error);
                }
                
                $stmt->bind_param('si', $supplier, $status);
                $result = $stmt->execute();
                
                if (!$result) {
                    throw new Exception("Execute failed: " . $stmt->error);
                }
            }
        }
        
        // Commit transaksi jika semua berhasil
        $connwarehouse->commit();
        $message = "Data lajur berhasil diperbarui";
    } catch (Exception $e) {
        // Rollback transaksi jika ada error
        $connwarehouse->rollback();
        $success = false;
        $message = "Error: " . $e->getMessage();
    }
    
    header('Content-Type: application/json');
    echo json_encode(['success' => $success, 'message' => $message]);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'add') {
    // Get data from form
    $rcno = $_POST['rcno'];
    $orno = $_POST['orno'];
    $item = $_POST['item'];
    $qstok = $_POST['qstok'];
    $dsca = $_POST['dsca'];
    $nama = $_POST['nama'];
    $smpling = $_POST['smpling'];
    $ok = $_POST['ok'];
    $ng = $_POST['ng'];
    $ng_kategori = $_POST['ng_kategori'];
    $ng_detail = $_POST['ng_detail'];
    $check_dt = $_POST['check_dt'];
    $status = $_POST['status'];
    $check_usr = $_POST['check_usr'];
    $id = $_POST['id']; // Make sure to get the ID for update

    $sql = "UPDATE incoming_check SET rcno=?, orno=?, item=?, 
            qstok=?, dsca=?, nama=?, smpling=?, ok=?, ng=?, ng_kategori=?, ng_detail=?, check_dt=?, check_usr=? WHERE id=?";
    
    $stmt = $connwarehouse->prepare($sql);
    $stmt->bind_param('sssdsssssisssi', $rcno, $orno, $item, $qstok, $dsca, $nama, $smpling, $ok, $ng, $ng_kategori, $ng_detail, $check_dt, $check_usr, $id);
    
    if ($stmt->execute()) {
        $_SESSION['message'] = "Data berhasil diperbarui!";
        $_SESSION['message_type'] = 'success';
    } else {
        $_SESSION['message'] = "Error: " . $connwarehouse->error;
        $_SESSION['message_type'] = 'error';
    }
    
    header("Location: Viewjudge.php");
    exit();
}

// Queery card
$today = date('Y-m-d');
$startOfWeek = date('Y-m-d', strtotime('monday this week'));
$endOfWeek = date('Y-m-d', strtotime('sunday this week'));

// Fixed query to comply with only_full_group_by SQL mode
$sql = "SELECT ic.rcno, ic.orno, ic.nama, ic.bpid, MIN(ic.trdt) as trdt 
        FROM incoming_check ic
        LEFT JOIN incoming_ng ng ON ic.ng_kategori = ng.id
        WHERE ic.trdt BETWEEN ? AND ?
        GROUP BY ic.rcno, ic.orno, ic.nama, ic.bpid";

$stmt = $connwarehouse->prepare($sql);
$stmt->bind_param('ss', $startOfWeek, $endOfWeek);
$stmt->execute();

$result = $stmt->get_result();
$currUrl = $_SERVER['REQUEST_URI'];
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta content="width=device-width, initial-scale=1.0" name="viewport">

    <title>Incoming</title>
    <meta content="" name="description">
    <meta content="" name="keywords">

    <link href="public/img/kyb-icon.ico" rel="icon">
    <link href="assets/img/apple-touch-icon.png" rel="apple-touch-icon">
    <link href="assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/vendor/bootstrap-icons/bootstrap-icons.css" rel="stylesheet">
    <link href="assets/vendor/boxicons/css/boxicons.min.css" rel="stylesheet">
    <link href="assets/vendor/quill/quill.snow.css" rel="stylesheet">
    <link href="assets/vendor/quill/quill.bubble.css" rel="stylesheet">
    <link href="assets/vendor/remixicon/remixicon.css" rel="stylesheet">
    <link href="assets/vendor/simple-datatables/style.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <link href="assets/css/card.css" rel="stylesheet">
    <link href="public/library/DataTables/datatables.min.css" rel="stylesheet">
    <link href="public/library/bootstrap-select/dist/css/bootstrap-select.min.css" rel="stylesheet">
    <script src="public/library/sweetalert2/dist/sweetalert2.all.min.js"></script>
</head>

<body>
    <header id="header" class="header fixed-top d-flex align-items-center">
        <div class="container-fluid d-flex justify-content-between align-items-center">
            <!-- Logo Section (on the left) -->
            <div class="d-flex align-items-center">
                <img src="public/img/kayaba-logo.png" alt="Logo" class="me-3" style="width: 125px; height: auto;">
            </div>
            <!-- Navigation Section (centered) -->
            <div class="d-flex justify-content-center flex-grow-1">
                <nav class="d-flex align-items-center">
                    <a href="dashboard.php"
                        class="nav-link mx-2 <?php echo strpos($currUrl, 'dashboard') !== false ? 'text-danger' : ''; ?>"
                        id="dashboard-link">
                        <span>Beranda</span>
                    </a>
                    <div class="nav-link dropdown mx-2">
                        <a href="#"
                            class="nav-link <?php echo strpos($currUrl, 'Viewjudge') !== false ? 'text-danger' : ''; ?>"
                            data-bs-toggle="dropdown" role="button">
                            <span>Tables Receipt</span>
                        </a>
                        <ul class="dropdown-menu">
                            <li><a href="Viewjudge.php" class="dropdown-item" id="tables-receipt-link">Data Receipt</a>
                            <li><a href="HistoryInspeksi.php" class="dropdown-item">History Inspeksi</a></li>
                            </li>
                        </ul>
                    </div>
                </nav>
            </div>
            <div class="row">
                <div class="d-flex justify-content-end w-100">
                    <div class="dropdown">
                        <span class="dropdown-toggle me-2" id="userDropdown" data-bs-toggle="dropdown"
                            aria-expanded="false" style="cursor: pointer;">
                            Hallo, <strong> <?php
                            // Ambil nama depan saja
                            $firstName = explode(' ', $_SESSION['full_name'])[0];
                            echo htmlspecialchars($firstName);
                            ?>!</strong>
                        </span>
                        <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="userDropdown">
                            <li>
                                <a class="dropdown-item d-flex align-items-center" href="#" onclick="confirmLogout()">
                                    <i class="bi bi-box-arrow-right me-2"></i> <!-- Ikon Logout -->
                                    Keluar
                                </a>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <main id="main" class="main">
        <div class="pagetitle"> </div>
        <div class="col-lg-12">
            <div class="card mt-3">
                <div class="card-body">
                    <h1>Data Receipt</h1>
                    <nav>
                        <ol class="breadcrumb">
                            <li class="breadcrumb-item"><a href="dashboard.php">Beranda</a></li>
                        </ol>
                    </nav>
                    <?php if (isset($_SESSION['golongan']) && $_SESSION['golongan'] == '3') { ?>
                        <div class="position-absolute top-0 end-0 m-4 d-flex align-items-center">
                            <!-- Tampilkan menu Lajur untuk golongan 3 -->
                            <button class="btn btn-light mx-2" data-bs-toggle="modal" data-bs-target="#lajurModal"
                                id="lajur-link">
                                Lajur
                            </button>
                            <div class="dropdown mx-2">
                                <button class="btn btn-light dropdown-toggle" type="button" id="statusDropdown"
                                    data-bs-toggle="dropdown" aria-expanded="false">
                                    Status
                                </button>
                                <ul class="dropdown-menu" aria-labelledby="statusDropdown">
                                    <li><a class="dropdown-item" href="#" data-status="belum-dicek">Belum dicek</a></li>
                                    <li><a class="dropdown-item" href="#" data-status="sudah-dicek">Sudah dicek</a></li>
                                    <li><a class="dropdown-item" href="#" data-status="">Semua</a></li>
                                </ul>
                            </div>
                            <input type="text" id="searchInput" class="form-control" placeholder="Cari"
                                onkeyup="searchData()">
                        </div>
                    <?php } ?>

                    <div class="row" id="receiptContainer">
                        <?php
                        if ($result->num_rows > 0) {
                            $displayed_rcnos = [];
                            while ($row = $result->fetch_assoc()) {
                                if (!in_array($row['rcno'], $displayed_rcnos)) {
                                    $displayed_rcnos[] = $row['rcno'];

                                    // Subquery untuk mendapatkan status judge berdasarkan rcno
                                    $rcno = $row['rcno'];
                                    $subquery = "SELECT ic.ok, ic.ng, ng.ng_desc
                                    FROM incoming_check ic
                                    LEFT JOIN incoming_ng ng ON ic.ng_kategori = ng.id
                                    WHERE ic.rcno = ?
                                    ORDER BY ic.trdt DESC"; // Mengurutkan berdasarkan timestamp terbaru
                        
                                    $stmt = $connwarehouse->prepare($subquery);
                                    $stmt->bind_param('s', $rcno);
                                    $stmt->execute();
                                    $subresult = $stmt->get_result();

                                    // Tentukan ikon berdasarkan subquery
                                    $status_icon = 'bi-exclamation-circle'; // Default: ada yang belum dicek
                                    $status_class = 'text-danger';
                                    $all_ok = true; // Flag untuk mengecek apakah semua 'judge' = OK
                                    $has_data = false; // Flag untuk mengecek apakah ada data
                        
                                    while ($subrow = $subresult->fetch_assoc()) {
                                        if (!empty($subrow['ok']) || !empty($subrow['ng'])) {
                                            $has_data = true;
                                            // If NG is greater than 0 or OK is empty, mark as not all OK
                                            if (!empty($subrow['ng']) && $subrow['ng'] > 0 || empty($subrow['ok'])) {
                                                $all_ok = false;
                                                break;
                                            }
                                        }
                                    }

                                    // Don't mark as all_ok if there's no data
                                    if (!$has_data) {
                                        $all_ok = false;
                                    }

                                    // Set ikon jika semua OK
                                    if ($all_ok) {
                                        $status_icon = 'bi-check-circle';
                                        $status_class = 'text-success';
                                    }

                                    // Check the supplier status from supplier_lajur table - with safe handling
                                    $supplierName = $row['nama'];
                                    $supplierStatus = null;
                                    
                                    // Check if table exists
                                    $check_table_sql = "SELECT 1 FROM information_schema.tables 
                                                      WHERE table_schema = ? AND table_name = 'supplier_lajur' LIMIT 1";
                                    $check_table_stmt = $connwarehouse->prepare($check_table_sql);
                                    $check_table_stmt->bind_param('s', $dbname_warehouse);
                                    $check_table_stmt->execute();
                                    $table_result = $check_table_stmt->get_result();
                                    
                                    if ($table_result->num_rows > 0) {
                                        // Table exists, proceed with query
                                        $supplierQuery = "SELECT status FROM supplier_lajur WHERE nama = ?";
                                        $supplierStmt = $connwarehouse->prepare($supplierQuery);
                                        $supplierStmt->bind_param('s', $supplierName);
                                        $supplierStmt->execute();
                                        $supplierResult = $supplierStmt->get_result();
                                        
                                        if ($supplierResult->num_rows > 0) {
                                            $supplierRow = $supplierResult->fetch_assoc();
                                            $supplierStatus = $supplierRow['status'];
                                        }
                                    }

                                    $formatted_trdt = date('Y-m-d', strtotime($row['trdt'])); 
                                    // Status untuk filter
                                    $status = $all_ok ? 'sudah-dicek' : 'belum-dicek';
                                    
                                    // Tambahkan data supplier ke atribut data
                                    echo "<div class='col-md-4 mb-5 card-container {$status}' 
                                        data-supplier='{$row['nama']}' 
                                        data-supplier-status='{$supplierStatus}'>
                                        <div class='card'>
                                            <div class='card-body'>
                                                <h5 class='card-title'><strong>#</strong> {$row['rcno']} ({$row['orno']})</h5>
                                                <p class='card-text'>{$row['nama']}<strong> | </strong>{$row['bpid']}</p>
                                                <p class='card-text'>{$formatted_trdt}</p>
                                                <button class='btn btn-info' onclick='viewDetailData(\"{$row['rcno']}\")'>Detail</button>";
                                    
                                    // Only show "Mulai Inspeksi" button for items that aren't fully checked
                                    if (!$all_ok) {
                                        echo "<a class='btn btn-secondary' href='ViewInpeksi.php?rcno={$row['rcno']}'>Mulai Inspeksi</a>";
                                    }
                                    
                                    echo "</div>
                                            <div class='position-absolute top-0 end-0 m-3'>
                                                <i class='bi {$status_icon} {$status_class}' style='font-size: 24px;'></i>
                                            </div>";
                                    
                                    // Tambahkan indikator lajur jika ada status supplier
                                    if ($supplierStatus) {
                                        $lajurColor = $supplierStatus == 1 ? 'bg-danger' : 'bg-success';
                                        echo "<div class='position-absolute top-0 start-0 p-2'>
                                                <span class='badge {$lajurColor}'>Lajur " . ($supplierStatus == 1 ? 'Merah' : 'Hijau') . "</span>
                                              </div>";
                                    }
                                    
                                    echo "</div>
                                    </div>";
                                }
                            }
                        } else {
                            echo "<p>No data found.</p>";
                        }
                        ?>
                    </div>

                    <!--MODAL DETAILS-->
                    <div class="modal fade" id="dataDetailModal" tabindex="-1" aria-labelledby="dataDetailModalLabel"
                        aria-hidden="true">
                        <div class="modal-dialog modal-xl">
                            <div class="modal-content">
                                <div class="modal-header d-flex justify-content-center w-100">
                                    <h5 class="modal-title text-center w-100" id="dataDetailModalLabel">Data Hasil
                                        Inspeksi</h5>
                                    <button type="button" class="btn-close btn-lg fs-2" data-bs-dismiss="modal"
                                        aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="table-responsive">
                                        <table class="table table-striped w-100" id="dataDetailTable">
                                            <thead class="table-dark">
                                                <tr>
                                                    <th data-orderable="false">No Part</th>
                                                    <th data-orderable="false">Produk</th>
                                                    <th data-orderable="false">Quantity</th>
                                                    <th data-orderable="false">Sampling</th>
                                                    <th data-orderable="false">NG</th>
                                                    <th data-orderable="false">OK</th>
                                                    <th data-orderable="false">Bukti NG</th>
                                                    <th data-orderable="false">Kategori</th>
                                                    <th data-orderable="false">Detail NG</th>
                                                    <th data-orderable="false">Tanggal Inspeksi</th>
                                                    <th data-orderable="false">Nama Pengecek</th>
                                                    <th data-orderable="false">Judge</th>
                                                </tr>
                                            </thead>
                                            <tbody id="dataDetailContent"></tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Modal Bootstrap untuk Bukti NG -->
                    <div class="modal fade" id="imageModal" tabindex="-1" aria-labelledby="imageModalLabel"
                        aria-hidden="true">
                        <div class="modal-dialog modal-dialog-centered">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title text-center w-100" id="imageModalLabel">Bukti NG </h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal"
                                        aria-label="Close"></button>
                                </div>
                                <div class="modal-body text-center">
                                    <img id="modalImage" src="" alt="Preview" style="max-width: 100%; height: auto;">
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Modal Lajur -->
                    <div class="modal fade" id="lajurModal" tabindex="-1" aria-labelledby="lajurModalLabel" aria-hidden="true">
                        <div class="modal-dialog">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title" id="lajurModalLabel">Form Lajur</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <form id="lajurForm">
                                        <div class="mb-3">
                                            <label for="supplierName" class="form-label">Nama Supplier</label>
                                            <div>
                                                <select class="form-select selectpicker" id="supplierName" name="supplierName[]" multiple
                                                    data-live-search="true" required title="Pilih Supplier">
                                                    <option value="" disabled>Pilih Nama Supplier</option>
                                                    <?php
                                                    // Get unique supplier names
                                                    $uniqueSuppliers = [];
                                                    $supplierQuery = "SELECT DISTINCT nama FROM incoming_check WHERE nama IS NOT NULL AND nama != ''";
                                                    $supplierResult = $connwarehouse->query($supplierQuery);
                                                    
                                                    if ($supplierResult && $supplierResult->num_rows > 0) {
                                                        while ($supplierRow = $supplierResult->fetch_assoc()) {
                                                            $supplierName = htmlspecialchars($supplierRow['nama']);
                                                            echo "<option value='{$supplierName}'>{$supplierName}</option>";
                                                        }
                                                    }
                                                    ?>
                                                </select>
                                            </div>
                                        </div>

                                        <div class="mb-3">
                                            <label for="supplierStatus" class="form-label">Status</label>
                                            <select class="form-select" id="supplierStatus" name="supplierStatus" required>
                                                <option value="" disabled selected>Pilih Lajur</option>
                                                <option value="1">Merah</option>
                                                <option value="2">Hijau</option>
                                            </select>
                                        </div>
                                    </form>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                                    <button type="button" class="btn btn-primary" id="saveLajurBtn">Simpan</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <script src="public/library/jquery/dist/jquery.min.js"></script>
    <script src="assets/vendor/apexcharts/apexcharts.min.js"></script>
    <script src="assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="assets/vendor/chart.js/chart.umd.js"></script>
    <script src="assets/vendor/echarts/echarts.min.js"></script>
    <script src="assets/vendor/quill/quill.js"></script>
    <script src="assets/vendor/simple-datatables/simple-datatables.js"></script>
    <script src="assets/vendor/tinymce/tinymce.min.js"></script>
    <script src="assets/vendor/php-email-form/validate.js"></script>
    <script src="assets/js/main.js"></script>
    <script src="public/library/DataTables/datatables.min.js"></script>
    <script src="public/library/bootstrap-select/dist/js/bootstrap-select.min.js"></script>

    <script>
        function viewDetailData(rcno) {
            // Clear existing data
            $('#dataDetailContent').empty();
            
            // Fetch data from API
            $.ajax({
                url: 'Viewjudge.php?rcno=' + rcno,
                method: 'GET',
                dataType: 'json',
                success: function(data) {
                    // Check if data is available
                    if (data && data.length > 0) {
                        // Loop through data and build rows
                        data.forEach(function(item) {
                            let ngFile = item.ng_file ? `<img src="ng_evidence/${item.ng_file}" alt="NG Evidence" style="width:50px;height:50px;cursor:pointer;" onclick="showImage('ng_evidence/${item.ng_file}')">` : 'No image';
                            
                            let judgeClass = '';
                            let judgeIcon = '';
                            
                            // Determine judge status
                            if ((item.ok && parseInt(item.ok) > 0) && (!item.ng || parseInt(item.ng) === 0)) {
                                judgeIcon = '<i class="bi bi-check-circle text-success" style="font-size: 24px;"></i>';
                            } else if (item.ng && parseInt(item.ng) > 0) {
                                judgeIcon = '<i class="bi bi-x-circle text-danger" style="font-size: 24px;"></i>';
                            } else {
                                judgeIcon = '<i class="bi bi-exclamation-circle text-warning" style="font-size: 24px;"></i>';
                            }
                            
                            // Format date if available
                            let checkDate = item.check_dt ? new Date(item.check_dt).toLocaleDateString('id-ID') : '-';
                            
                            // Create row and add to table
                            let row = `
                            <tr>
                                <td>${item.item || '-'}</td>
                                <td>${item.dsca || '-'}</td>
                                <td>${item.qstok || '-'}</td>
                                <td>${item.smpling || '-'}</td>
                                <td>${item.ng || '0'}</td>
                                <td>${item.ok || '0'}</td>
                                <td>${ngFile}</td>
                                <td>${item.ng_desc || '-'}</td>
                                <td>${item.ng_detail || '-'}</td>
                                <td>${checkDate}</td>
                                <td>${item.check_user_name || '-'}</td>
                                <td class="text-center">${judgeIcon}</td>
                            </tr>
                            `;
                            $('#dataDetailContent').append(row);
                        });
                        
                        // Show modal
                        $('#dataDetailModal').modal('show');
                    } else {
                        Swal.fire({
                            icon: 'info',
                            title: 'Tidak Ada Data',
                            text: 'Belum ada data inspeksi untuk nomor receipt ini.'
                        });
                    }
                },
                error: function(xhr, status, error) {
                    console.error("Error fetching data:", error);
                    Swal.fire({
                        icon: 'error',
                        title: 'Error',
                        text: 'Terjadi kesalahan saat mengambil data.'
                    });
                }
            });
        }
        
        function showImage(src) {
            $('#modalImage').attr('src', src);
            $('#imageModal').modal('show');
        }
        
        function searchData() {
            let input = document.getElementById('searchInput').value.toLowerCase();
            let cards = document.querySelectorAll('.card-container');
            
            cards.forEach(function(card) {
                let text = card.textContent.toLowerCase();
                if (text.includes(input)) {
                    card.style.display = "";
                } else {
                    card.style.display = "none";
                }
            });
        }
        
        function confirmLogout() {
            Swal.fire({
                title: 'Keluar?',
                text: "Anda yakin ingin keluar dari sistem?",
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#3085d6',
                cancelButtonColor: '#d33',
                confirmButtonText: 'Ya, Keluar!',
                cancelButtonText: 'Batal'
            }).then((result) => {
                if (result.isConfirmed) {
                    window.location.href = 'logout.php';
                }
            });
        }
        
        // Handle status filter dropdown
        $(document).ready(function() {
            // Initialize Bootstrap Select
            $('.selectpicker').selectpicker();
            
            // Initialize DataTable for the detailed view
            $('#dataDetailTable').DataTable({
                responsive: true,
                ordering: false,
                paging: true,
                searching: true,
                info: true,
                language: {
                    url: "//cdn.datatables.net/plug-ins/1.10.25/i18n/Indonesian.json"
                }
            });
            
            // Status filter handler
            $('.dropdown-item[data-status]').click(function() {
                let status = $(this).data('status');
                let statusText = $(this).text();
                $('#statusDropdown').text(statusText);
                
                // Show all cards if empty status
                if (status === '') {
                    $('.card-container').show();
                    return;
                }
                
                // Hide all cards first
                $('.card-container').hide();
                
                // Show only cards with matching status
                $('.card-container.' + status).show();
            });
            
            // Save Lajur data
            $('#saveLajurBtn').click(function() {
                let suppliers = $('#supplierName').val();
                let status = $('#supplierStatus').val();
                
                if (!suppliers || suppliers.length === 0 || !status) {
                    Swal.fire({
                        icon: 'error',
                        title: 'Oops...',
                        text: 'Silakan pilih supplier dan status lajur!'
                    });
                    return;
                }
                
                // Send data to server
                $.ajax({
                    url: 'Viewjudge.php',
                    method: 'POST',
                    data: {
                        action: 'updateLajur',
                        suppliers: suppliers,
                        status: status
                    },
                    dataType: 'json',
                    success: function(response) {
                        if (response.success) {
                            Swal.fire({
                                icon: 'success',
                                title: 'Berhasil!',
                                text: response.message
                            }).then(() => {
                                // Reload page after successful update
                                location.reload();
                            });
                        } else {
                            Swal.fire({
                                icon: 'error',
                                title: 'Error',
                                text: response.message
                            });
                        }
                    },
                    error: function(xhr, status, error) {
                        Swal.fire({
                            icon: 'error',
                            title: 'Error',
                            text: 'Terjadi kesalahan saat memperbarui data.'
                        });
                    }
                });
            });
            
            // Filter functionality with supplier status (lajur)
            function filterBySupplierStatus(status) {
                $('.card-container').each(function() {
                    let supplierStatus = $(this).data('supplier-status');
                    
                    if (status === '' || status === undefined || supplierStatus == status) {
                        $(this).show();
                    } else {
                        $(this).hide();
                    }
                });
            }
            
            // You could add lajur filter buttons if needed
            // Example:
            // $('#filterLajurMerah').click(function() {
            //     filterBySupplierStatus(1);
            // });
            
            // $('#filterLajurHijau').click(function() {
            //     filterBySupplierStatus(2);
            // });
        });
    </script>
</body>
</html>