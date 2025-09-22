<?php
include 'config.php';
$current_page = basename($_SERVER['PHP_SELF']);
session_start();

// Check if user is logged in
if (!isset($_SESSION['npk'])) {
    header('Location: index.php');
    exit();
}

// Get user golongan
$userGolongan = $_SESSION['golongan'] ?? '';

$servername = "localhost";
$username = "root";
$password = "";
$dbname_warehouse = "warehouse";

$connwarehouse = new mysqli($servername, $username, $password, $dbname_warehouse);

if ($connwarehouse->connect_error) {
    die("Koneksi gagal: " . $connwarehouse->connect_error);
}

// Function to auto-process items based on lajur status
function autoProcessItems($conn) {
    $currentMonth = date('m');
    $currentYear = date('Y');
    
    $sql = "SELECT ic.*, 
                   COALESCE(lp.jalur, 2) as lajur_status 
            FROM incoming_check ic
            LEFT JOIN lajur_pengecekan lp ON ic.nama = lp.nama_supplier
            WHERE MONTH(ic.trdt) = ? AND YEAR(ic.trdt) = ?
            AND (ic.status IS NULL OR ic.status = 0)
            AND (ic.ok IS NULL AND ic.ng IS NULL)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $currentMonth, $currentYear);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $processedCount = 0;
    
    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $lajurStatus = $row['lajur_status'];
            $rcno = $row['rcno'];
            $no_part = $row['no_part'];
            $qstok = $row['qstok'];
            $currentUser = $_SESSION['full_name'] ?? 'System';
            
            if ($lajurStatus == 1) {
                $ok = $qstok;
                $ng = 0;
                $smpling = $qstok;
                $ng_kategori = null;
                $ng_detail = null;
                $status = 1;
                
                $updateSql = "UPDATE incoming_check SET 
                              ok = ?, ng = ?, smpling = ?, ng_kategori = ?, ng_detail = ?, 
                              check_dt = NOW(), check_usr = ?, status = ?
                              WHERE rcno = ? AND no_part = ?";
                $updateStmt = $conn->prepare($updateSql);
                $updateStmt->bind_param("iiisssiss", $ok, $ng, $smpling, $ng_kategori, $ng_detail, $currentUser, $status, $rcno, $no_part);
                
                if ($updateStmt->execute()) {
                    $processedCount++;
                }
                $updateStmt->close();
            }
        }
    }
    
    $stmt->close();
    return $processedCount;
}

$autoProcessed = autoProcessItems($connwarehouse);

$currentMonth = date('m');
$currentYear = date('Y');

$stmt = null;
$result = null;

if ($userGolongan == '1' || $userGolongan == '2' || $userGolongan == '3') {
    $sql = "SELECT ic.*, ng.ng_desc, ng.deskripsi as ng_detail, COALESCE(lp.jalur, 2) as lajur_status
            FROM incoming_check ic
            LEFT JOIN incoming_ng ng ON ic.ng_kategori = ng.id
            LEFT JOIN lajur_pengecekan lp ON ic.nama = lp.nama_supplier
            WHERE MONTH(ic.trdt) = ? AND YEAR(ic.trdt) = ?
            AND (lp.jalur = 2 OR lp.jalur IS NULL)
            AND (ic.status IS NULL OR ic.status = 0)
            AND (ic.ok IS NULL AND ic.ng IS NULL)
            ORDER BY ic.trdt DESC, ic.rcno, ic.no_part";
    $stmt = $connwarehouse->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("ii", $currentMonth, $currentYear);
        $stmt->execute();
        $result = $stmt->get_result();
    }
}

$currUrl = $_SERVER['REQUEST_URI'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta content="width=device-width, initial-scale=1.0" name="viewport">
    <title>Kayaba - Incoming</title>
    <meta content="" name="description">
    <meta content="" name="keywords">
    <link href="public/img/kyb-icon.ico" rel="icon">
    <link href="assets/img/apple-touch-icon.png" rel="apple-touch-icon">

    <!-- Vendor CSS Files -->
    <link href="assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/vendor/bootstrap-icons/bootstrap-icons.css" rel="stylesheet">
    <link href="assets/vendor/boxicons/css/boxicons.min.css" rel="stylesheet">
    <link href="public/library/DataTables/datatables.min.css" rel="stylesheet">
    <link rel="stylesheet" href="public/library/sweetalert2/dist/sweetalert2.min.css">
    <link href="assets/css/style.css" rel="stylesheet">

    <style>
        .modern-card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 6px 15px rgba(0, 0, 0, 0.05);
            transition: all 0.3s ease;
            overflow: hidden;
            margin-bottom: 25px;
            background: #ffffff;
            position: relative;
        }
        .modern-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 12px 20px rgba(0, 0, 0, 0.1);
        }
        .modern-card .card-header {
            background: linear-gradient(135deg, #4e73df 0%, #224abe 100%);
            color: white;
            border-bottom: none;
            padding: 15px 20px;
            border-radius: 12px 12px 0 0 !important;
            position: relative;
            z-index: 1;
        }
        .modern-card .card-header h5 {
            font-weight: 600;
            margin-bottom: 0;
            display: flex;
            align-items: center;
        }
        .modern-card .card-header h5 i {
            margin-right: 10px;
            font-size: 1.2rem;
        }
        .modern-card .card-body {
            padding: 25px;
            position: relative;
        }
        .status-badge {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .status-badge.pending {
            background-color: #f6e05e;
            color: #744210;
        }
        .status-badge.completed {
            background-color: #68d391;
            color: #22543d;
        }
        .status-badge.rejected {
            background-color: #fc8181;
            color: #9b2c2c;
        }
        .receipt-item {
            border-left: 4px solid #4e73df;
            border-radius: 8px;
            background-color: #f8fafc;
            padding: 20px;
            margin-bottom: 15px;
            transition: all 0.3s ease;
        }
        .receipt-item:hover {
            background-color: #edf2f7;
            transform: translateX(5px);
        }
        .receipt-item-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
            flex-wrap: wrap;
        }
        .receipt-item-title {
            font-weight: 600;
            color: #2d3748;
            font-size: 1.1rem;
            margin-bottom: 5px;
            display: flex;
            align-items: center;
        }
        .receipt-item-title i {
            margin-right: 8px;
            color: #4e73df;
        }
        .receipt-item-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 10px;
        }
        .receipt-meta-item {
            display: flex;
            align-items: center;
            font-size: 0.9rem;
            color: #4a5568;
        }
        .receipt-meta-item i {
            margin-right: 6px;
            color: #718096;
        }
        .receipt-item-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 15px;
            flex-wrap: wrap;
            gap: 10px;
        }
        .receipt-item-actions {
            display: flex;
            gap: 10px;
        }
        .btn-modern {
            border-radius: 8px;
            font-weight: 500;
            padding: 8px 16px;
            transition: all 0.2s ease;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .btn-modern i {
            margin-right: 6px;
        }
        .btn-modern:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }
        .btn-modern-primary {
            background-color: #4e73df;
            border-color: #4e73df;
        }
        .btn-modern-primary:hover {
            background-color: #3b5ab7;
            border-color: #3b5ab7;
        }
        .btn-modern-info {
            background-color: #36b9cc;
            border-color: #36b9cc;
        }
        .btn-modern-info:hover {
            background-color: #2c9eb0;
            border-color: #2c9eb0;
        }
        .btn-modern-danger {
            background-color: #e74a3b;
            border-color: #e74a3b;
        }
        .btn-modern-danger:hover {
            background-color: #c5301c;
            border-color: #c5301c;
        }
        .progress-modern {
            height: 10px;
            border-radius: 5px;
            background-color: #e2e8f0;
            overflow: hidden;
        }
        .progress-bar-modern {
            background-color: #4e73df;
            transition: width 0.6s ease;
        }
        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: #718096;
        }
        .empty-state i {
            font-size: 3rem;
            color: #cbd5e0;
            margin-bottom: 15px;
        }
        .empty-state h5 {
            color: #4a5568;
            margin-bottom: 10px;
        }
        .status-box {
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 15px;
            color: #fff;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s ease;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            height: 100%;
        }
        .status-box:hover {
            transform: translateY(-5px);
            box-shadow: 0 6px 12px rgba(0,0,0,0.15);
        }
        .status-box h3 {
            font-size: 19px;
            font-weight: bold;
            margin-bottom: 10px;
        }
        .status-box p {
            font-size: 32px;
            font-weight: bold;
            margin-bottom: 0;
        }
        .status-box .icon {
            font-size: 36px;
            margin-bottom: 10px;
        }
        .box-checked {
            background-color: #4e73df;
        }
        .box-not-checked {
            background-color: #f6c23e;
        }
        .detail-modal .modal-header {
            border-radius: 5px 5px 0 0;
            color: #fff;
        }
        .checked-header {
            background-color: #4e73df;
        }
        .not-checked-header {
            background-color: #f6c23e;
        }
        .chart-container {
            position: relative;
            height: 300px;
            width: 100%;
        }
        .dashboard-row {
            display: flex;
            flex-wrap: wrap;
            margin-bottom: 20px;
        }
        .dashboard-card {
            flex: 1;
            min-width: 300px;
            margin: 0 10px 20px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
        .dashboard-card .card-body {
            padding: 20px;
        }
        .card-title {
            font-weight: bold;
            margin-bottom: 15px;
            text-align: center;
        }
        .access-restricted {
            background-color: #f8f9fa;
            border: 2px dashed #dee2e6;
            color: #6c757d;
            text-align: center;
            padding: 40px 20px;
            border-radius: 10px;
        }
        .access-restricted h5 {
            color: #dc3545;
            margin-bottom: 15px;
        }
        .access-restricted i {
            font-size: 48px;
            color: #dc3545;
            margin-bottom: 20px;
        }
        .lajur-badge {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .lajur-badge.hijau {
            background-color: #68d391;
            color: #22543d;
        }
        .lajur-badge.merah {
            background-color: #fc8181;
            color: #9b2c2c;
        }
        .lajur-badge.pending {
            background-color: #f6e05e;
            color: #744210;
        }
        #downloadChartBtn {
            background-color: #28a745;
            border-color: #28a745;
            padding: 8px 16px;
            border-radius: 8px;
            font-weight: 500;
            transition: all 0.2s ease;
        }
        #downloadChartBtn:hover {
            background-color: #218838;
            border-color: #1e7e34;
            transform: translateY(-2px);
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }
        #downloadChartBtn i {
            margin-right: 6px;
        }
        .pie-chart-container {
            display: flex;
            justify-content: center;
            margin-top: 30px;
            margin-bottom: 20px;
        }
        .pie-chart-wrapper {
            width: 48%;
            height: 300px;
            position: relative;
            margin: 0 10px;
        }
        .pie-chart-center-text {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            text-align: center;
            font-weight: bold;
            font-size: 18px;
        }
        .pie-chart-title {
            text-align: center;
            font-weight: bold;
            margin-bottom: 10px;
        }
        .modal-with-pie .modal-body {
            padding-top: 10px;
        }
        .pie-center-text {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            text-align: center;
            font-weight: bold;
        }
        .pie-center-text .total {
            font-size: 24px;
            color: #333;
        }
        .pie-center-text .label {
            font-size: 14px;
            color: #666;
        }
        .modal-table-container {
            margin-bottom: 30px;
        }
        .modal-content-container {
            display: flex;
            flex-direction: column;
        }
        .table-responsive {
            margin-bottom: 20px;
        }
        .status-pie-container {
            display: flex;
            flex-wrap: wrap;
            gap: 20px;
            margin-top: 20px;
        }
        .status-pie-card {
            flex: 1;
            min-width: 300px;
            background: white;
            border-radius: 10px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            padding: 15px;
            display: flex;
            flex-direction: column;
        }
        .status-pie-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 1px solid #eee;
        }
        .status-pie-title {
            font-weight: bold;
            font-size: 18px;
            color: #333;
        }
        .status-pie-body {
            display: flex;
            flex-direction: column;
            flex-grow: 1;
        }
        .status-pie-chart-container {
            position: relative;
            height: 200px;
            width: 100%;
            margin-bottom: 15px;
        }
        .status-pie-stats {
            display: flex;
            justify-content: space-around;
            flex-wrap: wrap;
            gap: 10px;
        }
        .status-pie-stat {
            text-align: center;
            padding: 10px;
            border-radius: 8px;
            flex: 1;
            min-width: 100px;
        }
        .status-pie-stat-value {
            font-size: 24px;
            font-weight: bold;
            margin-bottom: 5px;
        }
        .status-pie-stat-label {
            font-size: 14px;
            color: #666;
        }
        .status-pie-stat-ok {
            background-color: rgba(28, 200, 138, 0.1);
            color: #1cc88a;
        }
        .status-pie-stat-ng {
            background-color: rgba(231, 74, 59, 0.1);
            color: #e74a3b;
        }
        .status-pie-stat-total {
            background-color: rgba(78, 115, 223, 0.1);
            color: #4e73df;
        }
        .status-pie-stat-pending {
            background-color: rgba(246, 194, 62, 0.1);
            color: #f6c23e;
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
                    <?php if ($userGolongan == '1' || $userGolongan == '2' || $userGolongan == '3' || $userGolongan == '4' || $userGolongan == '5') { ?>
                        <a href="HistoryInspeksi.php"
                           class="nav-link mx-2 <?php echo strpos($currUrl, 'HistoryInspeksi') !== false ? 'text-danger' : ''; ?>"
                           id="history-inspeksi-link">
                            <span>History Inspeksi</span>
                        </a>
                        <?php if ($userGolongan == '1' || $userGolongan == '2' || $userGolongan == '3') { ?>
                            <a href="MasterLajur.php"
                               class="nav-link mx-2 <?php echo strpos($currUrl, 'MasterLajur') !== false ? 'text-danger' : ''; ?>"
                               id="master-lajur-link">
                                <span>Master Lajur</span>
                            </a>
                        <?php } ?>
                    <?php } ?>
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
                            <small class="text-muted">(Golongan: <?php echo $userGolongan; ?>)</small>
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

    <main id="main" class="main">
        <div class="dashboard-row">
            <div class="dashboard-card card">
                <div class="card-body">
                    <h6 class="card-title">Status Pengecekan</h6>
                    <div class="mb-3">
                        <input type="date" id="statusFilterDate" class="form-control" value="<?php echo date('Y-m-d'); ?>" />
                    </div>
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <div class="status-box" style="background-color: #36b9cc;" id="totalKedatanganBox">
                                <div class="icon">
                                    <i class="bi bi-box-seam"></i>
                                </div>
                                <h3>Total Kedatangan</h3>
                                <p id="totalKedatangan">0</p>
                            </div>
                        </div>
                        <div class="col-md-4 mb-3">
                            <div class="status-box box-checked" id="sudahDicekBox">
                                <div class="icon">
                                    <i class="bi bi-check-circle"></i>
                                </div>
                                <h3>Sudah di Cek</h3>
                                <p id="totalSudahDicek">0</p>
                            </div>
                        </div>
                        <div class="col-md-4 mb-3">
                            <div class="status-box box-not-checked" id="belumDicekBox">
                                <div class="icon">
                                    <i class="bi bi-exclamation-circle"></i>
                                </div>
                                <h3>Belum di Cek</h3>
                                <p id="totalBelumDicek">0</p>
                            </div>
                        </div>
                    </div>
                    <div class="status-pie-container">
                        <div class="status-pie-card">
                            <div class="status-pie-header">
                                <div class="status-pie-title">Distribusi Pengecekan</div>
                            </div>
                            <div class="status-pie-body">
                                <div class="status-pie-chart-container">
                                    <canvas id="mainTotalKedatanganPieChart"></canvas>
                                </div>
                                <div class="status-pie-stats">
                                    <div class="status-pie-stat status-pie-stat-total">
                                        <div class="status-pie-stat-value" id="mainTotalKedatanganValue">0</div>
                                        <div class="status-pie-stat-label">Total Kedatangan</div>
                                    </div>
                                    <div class="status-pie-stat status-pie-stat-ok">
                                        <div class="status-pie-stat-value" id="mainTotalSudahDicekValue">0 (0%)</div>
                                        <div class="status-pie-stat-label">Sudah Dicek</div>
                                    </div>
                                    <div class="status-pie-stat status-pie-stat-pending">
                                        <div class="status-pie-stat-value" id="mainTotalBelumDicekValue">0 (0%)</div>
                                        <div class="status-pie-stat-label">Belum Dicek</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="status-pie-card">
                            <div class="status-pie-header">
                                <div class="status-pie-title">Hasil Pengecekan</div>
                            </div>
                            <div class="status-pie-body">
                                <div class="status-pie-chart-container">
                                    <canvas id="mainSudahDicekPieChart"></canvas>
                                </div>
                                <div class="status-pie-stats">
                                    <div class="status-pie-stat status-pie-stat-ok">
                                        <div class="status-pie-stat-value" id="mainTotalOKValue">0 (0%)</div>
                                        <div class="status-pie-stat-label">Item OK</div>
                                    </div>
                                    <div class="status-pie-stat status-pie-stat-ng">
                                        <div class="status-pie-stat-value" id="mainTotalNGValue">0 (0%)</div>
                                        <div class="status-pie-stat-label">Item NG</div>
                                    </div>
                                    <div class="status-pie-stat status-pie-stat-total">
                                        <div class="status-pie-stat-value" id="mainTotalCheckedValue">0</div>
                                        <div class="status-pie-stat-label">Total Dicek</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="dashboard-card card">
                <div class="card-body">
                    <h6 class="card-title">NG Ratio</h6>
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="startDate">Tanggal Mulai:</label>
                                <input type="date" class="form-control" id="startDate" value="<?php echo date('Y-m-d', strtotime('-7 days')); ?>">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="endDate">Tanggal Selesai:</label>
                                <input type="date" class="form-control" id="endDate" value="<?php echo date('Y-m-d'); ?>">
                            </div>
                        </div>
                    </div>
                    <?php if ($userGolongan == '1' || $userGolongan == '2' || $userGolongan == '3') { ?>
                        <div class="d-flex justify-content-end mb-3">
                            <button id="downloadChartBtn" class="btn btn-success">
                                <i class="bi bi-download"></i> Download By PNG
                            </button>
                        </div>
                    <?php } ?>
                    <div class="chart-container">
                        <canvas id="ngRatioChart"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <?php if ($userGolongan == '1' || $userGolongan == '2' || $userGolongan == '3') { ?>
            <div class="modern-card card">
                <div class="card-header">
                    <h5 class="mb-0"><i class="bi bi-clipboard-data"></i> Data Receipt Belum Diinspeksi</h5>
                </div>
                <div class="card-body">
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <div class="input-group">
                                <span class="input-group-text"><i class="bi bi-search"></i></span>
                                <input type="text" class="form-control" id="searchInput" placeholder="Cari receipt atau supplier...">
                            </div>
                        </div>
                    </div>
                    <div class="row" id="receiptContainer">
                        <?php
                        $sql = "SELECT ic.*, COALESCE(lp.jalur, 2) as lajur_status
                                FROM incoming_check ic
                                LEFT JOIN lajur_pengecekan lp ON ic.nama = lp.nama_supplier
                                WHERE MONTH(ic.trdt) = ? AND YEAR(ic.trdt) = ?
                                AND (lp.jalur = 2 OR lp.jalur IS NULL)
                                AND (ic.status IS NULL OR ic.status = 0)
                                AND (ic.ok IS NULL AND ic.ng IS NULL)
                                ORDER BY ic.trdt DESC, ic.rcno, ic.no_part";
                        $stmt = $connwarehouse->prepare($sql);
                        $stmt->bind_param("ii", $currentMonth, $currentYear);
                        $stmt->execute();
                        $result = $stmt->get_result();

                        if ($result->num_rows > 0) {
                            while ($row = $result->fetch_assoc()) {
                                $rcno = $row['rcno'];
                                $supplierName = $row['nama'];
                                $lajurStatus = $row['lajur_status'];
                                $lajurText = $lajurStatus == 1 ? 'Hijau' : ($lajurStatus == 2 ? 'Merah' : 'Belum Ditentukan');
                                $lajurClass = $lajurStatus == 1 ? 'hijau' : ($lajurStatus == 2 ? 'merah' : 'pending');
                                $formatted_trdt = date('Y-m-d', strtotime($row['trdt']));
                                
                                echo "<div class='col-md-6 col-lg-4 mb-4 receipt-item-container' 
                                        data-supplier='{$supplierName}' 
                                        data-supplier-status='{$lajurStatus}'>
                                        <div class='receipt-item'>
                                            <div class='receipt-item-header'>
                                                <div class='receipt-item-title'>
                                                    <i class='bi bi-receipt'></i>
                                                    {$rcno} - {$row['no_part']}
                                                </div>
                                                <span class='status-badge pending'>Belum Dicek</span>
                                            </div>
                                            <div class='receipt-item-meta'>
                                                <div class='receipt-meta-item'>
                                                    <i class='bi bi-building'></i>
                                                    <span>{$supplierName}</span>
                                                </div>
                                                <div class='receipt-meta-item'>
                                                    <i class='bi bi-signpost-split'></i>
                                                    <span class='lajur-badge {$lajurClass}'>{$lajurText}</span>
                                                </div>
                                                <div class='receipt-meta-item'>
                                                    <i class='bi bi-calendar'></i>
                                                    <span>{$formatted_trdt}</span>
                                                </div>
                                            </div>
                                            <div class='receipt-item-meta'>
                                                <div class='receipt-meta-item'>
                                                    <i class='bi bi-box-seam'></i>
                                                    <span>Part: {$row['item']}</span>
                                                </div>
                                                <div class='receipt-meta-item'>
                                                    <i class='bi bi-hash'></i>
                                                    <span>Qty: {$row['qstok']}</span>
                                                </div>
                                            </div>
                                            <div class='receipt-item-footer'>
                                                <div class='receipt-item-actions'>
                                                    <a class='btn btn-modern btn-modern-primary' 
                                                       data-bs-toggle='tooltip' 
                                                       data-bs-placement='top' 
                                                       title='Mulai proses inspeksi' 
                                                       href='ViewInpeksi.php?rcno=".urlencode($row['rcno'])."&no_part=".urlencode($row['no_part'])."'>
                                                        <i class='bi bi-clipboard-check'></i> Inspeksi
                                                    </a>
                                                </div>
                                            </div>
                                        </div>
                                    </div>";
                            }
                        } else {
                            echo "<div class='empty-state'>
                                    <i class='bi bi-inbox'></i>
                                    <h5>Tidak ada data receipt</h5>
                                    <p>Tidak ada data receipt yang memerlukan inspeksi saat ini</p>
                                  </div>";
                        }
                        ?>
                    </div>
                </div>
            </div>
        <?php } else { ?>
            <div class="modern-card card">
                <div class="card-body">
                    <div class="access-restricted">
                        <i class="bi bi-shield-lock"></i>
                        <h5>Akses Terbatas</h5>
                        <p>Maaf, Anda tidak memiliki hak akses untuk melihat data receipt dan melakukan inspeksi.</p>
                        <p>Golongan akun Anda: <strong><?php echo $userGolongan; ?></strong></p>
                        <small class="text-muted">Hubungi administrator jika Anda memerlukan akses tambahan.</small>
                    </div>
                </div>
            </div>
        <?php } ?>
    </main>

    <!-- Modals untuk Status Detail -->
    <div class="modal fade detail-modal" id="totalKedatanganModal" tabindex="-1" aria-labelledby="totalKedatanganModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header" style="background-color: #36b9cc; color: #fff;">
                    <h5 class="modal-title" id="totalKedatanganModalLabel">Detail Total Kedatangan</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="modal-content-container">
                        <div class="modal-table-container">
                            <div class="table-responsive">
                                <table class="table table-bordered table-hover" id="totalKedatanganTable">
                                    <thead class="text-center">
                                        <tr>
                                            <th>No Receipt</th>
                                            <th>No Part</th>
                                            <th>Item</th>
                                            <th>Description</th>
                                            <th>Tanggal Receipt</th>
                                            <th>Supplier</th>
                                            <th>Status Lajur</th>
                                            <th>Quantity</th>
                                        </tr>
                                    </thead>
                                    <tbody id="totalKedatanganBody"></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade detail-modal" id="sudahDicekModal" tabindex="-1" aria-labelledby="sudahDicekModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header checked-header">
                    <h5 class="modal-title" id="sudahDicekModalLabel">Detail Sudah di Cek</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="modal-content-container">
                        <div class="modal-table-container">
                            <div class="table-responsive">
                                <table class="table table-bordered table-hover" id="sudahDicekTable">
                                    <thead class="text-center">
                                        <tr>
                                            <th>No Receipt</th>
                                            <th>No Part</th>
                                            <th>Tanggal Receipt</th>
                                            <th>Supplier</th>
                                            <th>Status Lajur</th>
                                            <th>Quantity</th>
                                            <th>Sampling</th>
                                            <th>NG</th>
                                            <th>OK</th>
                                            <th>NG Ratio</th>
                                            <th>Kategori NG</th>
                                            <th>Detail NG</th>
                                            <th>Tanggal Inspeksi</th>
                                            <th>Inspektor</th>
                                        </tr>
                                    </thead>
                                    <tbody id="sudahDicekBody"></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade detail-modal" id="belumDicekModal" tabindex="-1" aria-labelledby="belumDicekModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header not-checked-header">
                    <h5 class="modal-title" id="belumDicekModalLabel">Detail Belum di Cek</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="modal-content-container">
                        <div class="modal-table-container">
                            <div class="table-responsive">
                                <table class="table table-bordered table-hover" id="belumDicekTable">
                                    <thead class="text-center">
                                        <tr>
                                            <th>No Receipt</th>
                                            <th>No Part</th>
                                            <th>Tanggal Receipt</th>
                                            <th>Supplier</th>
                                            <th>Status Lajur</th>
                                            <th>Quantity</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody id="belumDicekBody"></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php if ($userGolongan == '1' || $userGolongan == '2' || $userGolongan == '3') { ?>
        <div class="modal fade" id="receiptDetailsModal" tabindex="-1" aria-labelledby="receiptDetailsModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-xl">
                <div class="modal-content">
                    <div class="modal-header bg-primary text-white">
                        <h5 class="modal-title" id="receiptDetailsModalLabel">Detail Receipt: <span id="detailRcno"></span></h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="table-responsive">
                            <table class="table table-striped table-bordered" id="receiptItemsTable">
                                <thead class="text-center">
                                    <tr>
                                        <th>No Part</th>
                                        <th>Nama Part</th>
                                        <th>Quantity</th>
                                        <th>Sampling</th>
                                        <th>NG</th>
                                        <th>OK</th>
                                        <th>NG Ratio</th>
                                        <th>Kategori NG</th>
                                        <th>Detail NG</th>
                                        <th>Tanggal Inspeksi</th>
                                        <th>Inspektor</th>
                                        <th>Status Lajur</th>
                                    </tr>
                                </thead>
                                <tbody id="receiptItemsBody"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    <?php } ?>

    <!-- Vendor JS Files -->
    <script src="assets/vendor/apexcharts/apexcharts.min.js"></script>
    <script src="assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="assets/vendor/chart.js/chart.umd.js"></script>
    <script src="assets/vendor/echarts/echarts.min.js"></script>
    <script src="assets/vendor/quill/quill.js"></script>
    <script src="assets/vendor/tinymce/tinymce.min.js"></script>
    <script src="public/library/jquery/dist/jquery.min.js"></script>
    <script src="public/library/sweetalert2/dist/sweetalert2.all.min.js"></script>
    <script src="public/library/DataTables/datatables.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chartjs-plugin-datalabels"></script>
    <script src="assets/js/main.js"></script>

    <script>
    $(document).ready(function() {
        const today = new Date().toISOString().split('T')[0];
        const sevenDaysAgo = new Date(new Date().setDate(new Date().getDate() - 7)).toISOString().split('T')[0];
        $('#statusFilterDate').val(today);
        $('#startDate').val(sevenDaysAgo);
        $('#endDate').val(today);

        const tooltipTriggerList = document.querySelectorAll('[data-bs-toggle="tooltip"]');
        tooltipTriggerList.forEach(tooltipTriggerEl => {
            new bootstrap.Tooltip(tooltipTriggerEl);
        });

        let ngRatioChart = null;
        let mainTotalKedatanganPieChart = null;
        let mainSudahDicekPieChart = null;

        function initializeMainPieCharts() {
            const totalKedatanganCtx = document.getElementById('mainTotalKedatanganPieChart').getContext('2d');
            mainTotalKedatanganPieChart = new Chart(totalKedatanganCtx, {
                type: 'pie',
                data: {
                    labels: ['Sudah Dicek', 'Belum Dicek'],
                    datasets: [{
                        data: [0, 0],
                        backgroundColor: ['#4e73df', '#f6c23e'],
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    const label = context.label || '';
                                    const value = context.raw || 0;
                                    const total = context.dataset.data.reduce((a, b) => a + b, 0);
                                    const percentage = total > 0 ? Math.round((value / total) * 100) : 0;
                                    return `${label}: ${value} (${percentage}%)`;
                                }
                            }
                        },
                        datalabels: {
                            color: '#fff',
                            font: { weight: 'bold' },
                            formatter: (value, ctx) => {
                                const total = ctx.dataset.data.reduce((a, b) => a + b, 0);
                                const percentage = total > 0 ? Math.round((value / total) * 100) : 0;
                                return `${percentage}%`;
                            }
                        }
                    },
                    cutout: 0
                },
                plugins: [ChartDataLabels]
            });

            const sudahDicekCtx = document.getElementById('mainSudahDicekPieChart').getContext('2d');
            mainSudahDicekPieChart = new Chart(sudahDicekCtx, {
                type: 'pie',
                data: {
                    labels: ['OK', 'NG'],
                    datasets: [{
                        data: [0, 0],
                        backgroundColor: ['#1cc88a', '#e74a3b'],
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    const label = context.label || '';
                                    const value = context.raw || 0;
                                    const total = context.dataset.data.reduce((a, b) => a + b, 0);
                                    const percentage = total > 0 ? Math.round((value / total) * 100) : 0;
                                    return `${label}: ${value} (${percentage}%)`;
                                }
                            }
                        },
                        datalabels: {
                            color: '#fff',
                            font: { weight: 'bold' },
                            formatter: (value, ctx) => {
                                const total = ctx.dataset.data.reduce((a, b) => a + b, 0);
                                const percentage = total > 0 ? Math.round((value / total) * 100) : 0;
                                return `${percentage}%`;
                            }
                        }
                    },
                    cutout: 0
                },
                plugins: [ChartDataLabels]
            });
        }

        function initializeChart() {
            const ctx = document.getElementById('ngRatioChart').getContext('2d');
            ngRatioChart = new Chart(ctx, {
                type: 'line',
                data: {
                    labels: [],
                    datasets: [{
                        label: 'NG Ratio (%)',
                        data: [],
                        backgroundColor: 'rgba(78, 115, 223, 0.05)',
                        borderColor: 'rgba(78, 115, 223, 1)',
                        pointBackgroundColor: 'rgba(78, 115, 223, 1)',
                        pointBorderColor: '#fff',
                        pointHoverRadius: 5,
                        pointHoverBackgroundColor: 'rgba(78, 115, 223, 1)',
                        pointHoverBorderColor: '#fff',
                        pointHitRadius: 10,
                        pointBorderWidth: 2,
                        borderWidth: 2,
                        tension: 0.3,
                        fill: true
                    }]
                },
                options: {
                    maintainAspectRatio: false,
                    responsive: true,
                    plugins: {
                        title: {
                            display: true,
                            text: 'Grafik NG Ratio',
                            font: { size: 16, weight: 'bold' }
                        },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    return `NG Ratio: ${context.parsed.y}% (Total: ${context.dataset.dataTotals[context.dataIndex]} item)`;
                                }
                            }
                        },
                        legend: { display: false }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            max: 100,
                            ticks: {
                                callback: function(value) { return value + '%'; }
                            },
                            title: { display: true, text: 'NG Ratio (%)' }
                        },
                        x: {
                            title: { display: true, text: 'Tanggal' }
                        }
                    }
                }
            });
            loadChartData({ startDate: $('#startDate').val(), endDate: $('#endDate').val() });
        }

        function loadChartData(params) {
            $.ajax({
                url: 'upload/get_ng_ratio_data.php',
                method: 'POST',
                data: params,
                dataType: 'json',
                success: function(response) {
                    if (response && response.success) {
                        updateChartData(response.data);
                    } else {
                        console.error('Gagal memuat data:', response ? response.message : 'Unknown error');
                        updateChartData({
                            labels: generateDateLabels(params.startDate, params.endDate),
                            ratios: [],
                            totals: []
                        });
                    }
                },
                error: function(xhr, status, error) {
                    console.error('Error loading chart data:', error);
                    updateChartData({
                        labels: generateDateLabels(params.startDate, params.endDate),
                        ratios: [],
                        totals: []
                    });
                }
            });
        }

        function updateChartData(data) {
            if (!ngRatioChart) return;
            ngRatioChart.data.datasets[0].data = data.ratios || [];
            ngRatioChart.data.datasets[0].dataTotals = data.totals || [];
            ngRatioChart.data.labels = data.labels || [];
            const startDate = $('#startDate').val();
            const endDate = $('#endDate').val();
            const startDateFormatted = new Date(startDate).toLocaleDateString('id-ID');
            const endDateFormatted = new Date(endDate).toLocaleDateString('id-ID');
            ngRatioChart.options.plugins.title.text = `Grafik NG Ratio (${startDateFormatted} - ${endDateFormatted})`;
            ngRatioChart.update();
        }

        function generateDateLabels(startDateStr, endDateStr) {
            const startDate = new Date(startDateStr);
            const endDate = new Date(endDateStr);
            const labels = [];
            for (let d = new Date(startDate); d <= endDate; d.setDate(d.getDate() + 1)) {
                labels.push(d.toLocaleDateString('id-ID', { day: 'numeric', month: 'short' }));
            }
            return labels;
        }

        initializeChart();
        initializeMainPieCharts();

        $('#startDate, #endDate').change(function() {
            const startDate = $('#startDate').val();
            const endDate = $('#endDate').val();
            if (startDate && endDate) {
                if (startDate > endDate) {
                    Swal.fire('Error', 'Tanggal mulai harus sebelum atau sama dengan tanggal selesai', 'error');
                    return;
                }
                loadChartData({ startDate, endDate });
            }
        });

        <?php if ($userGolongan == '1' || $userGolongan == '2' || $userGolongan == '3') { ?>
            $('#downloadChartBtn').click(function() {
                const startDate = $('#startDate').val();
                const endDate = $('#endDate').val();
                if (!startDate || !endDate) {
                    Swal.fire('Error', 'Silakan pilih tanggal mulai dan selesai', 'error');
                    return;
                }
                if (startDate > endDate) {
                    Swal.fire('Error', 'Tanggal mulai harus sebelum atau sama dengan tanggal selesai', 'error');
                    return;
                }
                const canvas = document.getElementById('ngRatioChart');
                const fileName = `NG_Ratio_${startDate}_to_${endDate}.png`;
                const link = document.createElement('a');
                link.download = fileName;
                link.href = canvas.toDataURL('image/png');
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
                Swal.fire({
                    icon: 'success',
                    title: 'Berhasil',
                    text: 'Grafik berhasil diunduh',
                    showConfirmButton: false,
                    timer: 1500
                });
            });

            $('#searchInput').on('keyup', function() {
                const value = $(this).val().toLowerCase();
                $('.receipt-item-container').each(function() {
                    const supplier = $(this).data('supplier').toLowerCase();
                    const rcno = $(this).find('.receipt-item-title').text().toLowerCase();
                    if (rcno.includes(value) || supplier.includes(value)) {
                        $(this).show();
                    } else {
                        $(this).hide();
                    }
                });
            });

            setInterval(function() {
                $.ajax({
                    url: 'upload/autoCheckItems.php',
                    method: 'GET',
                    dataType: 'json',
                    success: function(response) {
                        if (response.success && response.updated) {
                            getStatusData($('#statusFilterDate').val());
                            $('#receiptContainer').load(location.href + ' #receiptContainer');
                        }
                    },
                    error: function(xhr, status, error) {
                        console.error('Error during auto-check:', error);
                    }
                });
            }, 60000);
        <?php } ?>

        getStatusData(today);
        $('#statusFilterDate').change(function() {
            const selectedDate = $(this).val();
            if (selectedDate) getStatusData(selectedDate);
        });

        $('#sudahDicekBox').click(function() {
            const selectedDate = $('#statusFilterDate').val();
            getStatusDetail(selectedDate, 'checked', '#sudahDicekBody', 'sudahDicekTable');
            $('#sudahDicekModal').modal('show');
        });

        $('#belumDicekBox').click(function() {
            const selectedDate = $('#statusFilterDate').val();
            getStatusDetail(selectedDate, 'unchecked', '#belumDicekBody', 'belumDicekTable');
            $('#belumDicekModal').modal('show');
        });

        $('#totalKedatanganBox').click(function() {
            const selectedDate = $('#statusFilterDate').val();
            getStatusDetail(selectedDate, 'all', '#totalKedatanganBody', 'totalKedatanganTable');
            $('#totalKedatanganModal').modal('show');
        });

        function getStatusData(date) {
            $.ajax({
                url: 'upload/getStatusData.php',
                method: 'POST',
                data: { date: date, count_by: 'part' },
                dataType: 'json',
                success: function(response) {
                    if (response.success && response.data) {
                        $('#totalKedatangan').text(response.data.totalArrivals || '0');
                        $('#totalSudahDicek').text(response.data.totalChecked || '0');
                        $('#totalBelumDicek').text(response.data.totalUnchecked || '0');
                        $('#mainTotalKedatanganValue').text(response.data.totalArrivals || '0');
                        const totalKedatangan = response.data.totalArrivals || 0;
                        const totalSudahDicek = response.data.totalChecked || 0;
                        const totalBelumDicek = response.data.totalUnchecked || 0;
                        const totalChecked = totalSudahDicek;
                        const totalOK = response.data.totalOK || 0;
                        const totalNG = response.data.totalNG || 0;
                        const sudahDicekPerc = totalKedatangan > 0 ? Math.round((totalSudahDicek / totalKedatangan) * 100) : 0;
                        const belumDicekPerc = totalKedatangan > 0 ? Math.round((totalBelumDicek / totalKedatangan) * 100) : 0;
                        const okPerc = totalChecked > 0 ? Math.round((totalOK / totalChecked) * 100) : 0;
                        const ngPerc = totalChecked > 0 ? Math.round((totalNG / totalChecked) * 100) : 0;

                        $('#mainTotalSudahDicekValue').text(`${totalSudahDicek} (${sudahDicekPerc}%)`);
                        $('#mainTotalBelumDicekValue').text(`${totalBelumDicek} (${belumDicekPerc}%)`);
                        $('#mainTotalCheckedValue').text(totalChecked);
                        $('#mainTotalOKValue').text(`${totalOK} (${okPerc}%)`);
                        $('#mainTotalNGValue').text(`${totalNG} (${ngPerc}%)`);

                        if (mainTotalKedatanganPieChart) {
                            mainTotalKedatanganPieChart.data.datasets[0].data = [totalSudahDicek, totalBelumDicek];
                            mainTotalKedatanganPieChart.update();
                        }

                        if (mainSudahDicekPieChart) {
                            mainSudahDicekPieChart.data.datasets[0].data = [totalOK, totalNG];
                            mainSudahDicekPieChart.update();
                        }
                    } else {
                        resetStatusCounters();
                        console.error('Gagal memuat data status:', response.message || 'Unknown error');
                    }
                },
                error: function(xhr, status, error) {
                    resetStatusCounters();
                    console.error('Error loading status data:', error);
                }
            });
        }

        function resetStatusCounters() {
            $('#totalKedatangan').text('0');
            $('#totalSudahDicek').text('0');
            $('#totalBelumDicek').text('0');
            $('#mainTotalKedatanganValue').text('0');
            $('#mainTotalSudahDicekValue').text('0 (0%)');
            $('#mainTotalBelumDicekValue').text('0 (0%)');
            $('#mainTotalCheckedValue').text('0');
            $('#mainTotalOKValue').text('0 (0%)');
            $('#mainTotalNGValue').text('0 (0%)');
            if (mainTotalKedatanganPieChart) {
                mainTotalKedatanganPieChart.data.datasets[0].data = [0, 0];
                mainTotalKedatanganPieChart.update();
            }
            if (mainSudahDicekPieChart) {
                mainSudahDicekPieChart.data.datasets[0].data = [0, 0];
                mainSudahDicekPieChart.update();
            }
        }

        function getStatusDetail(date, status, targetTable, tableId) {
            $(targetTable).html('<tr><td colspan="' + (status === 'checked' ? 14 : status === 'unchecked' ? 7 : 8) + '" class="text-center"><div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading...</span></div></td></tr>');
            
            $.ajax({
                url: 'upload/getStatusDetail.php',
                method: 'POST',
                data: { date: date, status: status, detail_by: 'part' },
                dataType: 'json',
                success: function(response) {
                    console.log(`Response for ${status} modal:`, response); // Debugging

                    if (response.success && response.data && Array.isArray(response.data)) {
                        let tableData = [];
                        response.data.forEach(item => {
                            const receiveDate = item.trdt ? new Date(item.trdt).toLocaleDateString('id-ID') : '-';
                            const checkDate = item.check_dt ? new Date(item.check_dt).toLocaleDateString('id-ID') : '-';
                            const lajurText = item.lajur_status == 1 ? 'Hijau' : (item.lajur_status == 2 ? 'Merah' : 'Belum Ditentukan');
                            const lajurClass = item.lajur_status == 1 ? 'hijau' : (item.lajur_status == 2 ? 'merah' : 'pending');
                            let ngRatio = '-';
                            if (item.smpling > 0 && item.ng !== null) {
                                ngRatio = ((item.ng / item.smpling) * 100).toFixed(2) + '%';
                            }

                            if (status === 'checked') {
                                tableData.push([
                                    item.rcno || '-',
                                    item.no_part || '-',
                                    receiveDate,
                                    item.nama || '-',
                                    `<span class="lajur-badge ${lajurClass}">${lajurText}</span>`,
                                    item.qstok || '0',
                                    item.smpling || '0',
                                    item.ng || '0',
                                    item.ok || '0',
                                    ngRatio,
                                    item.ng_kategori_desc || '-',
                                    item.ng_detail || '-',
                                    checkDate,
                                    item.check_usr || 'System'
                                ]);
                            } else if (status === 'unchecked') {
                                tableData.push([
                                    item.rcno || '-',
                                    item.no_part || '-',
                                    receiveDate,
                                    item.nama || '-',
                                    `<span class="lajur-badge ${lajurClass}">${lajurText}</span>`,
                                    item.qstok || '0',
                                    '<span class="badge bg-warning">Belum Dicek</span>'
                                ]);
                            } else if (status === 'all') {
                                tableData.push([
                                    item.rcno || '-',
                                    item.no_part || '-',
                                    item.item || '-',
                                    item.dsca || '-',
                                    receiveDate,
                                    item.nama || '-',
                                    `<span class="lajur-badge ${lajurClass}">${lajurText}</span>`,
                                    item.qstok || '0'
                                ]);
                            }
                        });

                        if ($.fn.DataTable.isDataTable('#' + tableId)) {
                            $('#' + tableId).DataTable().destroy();
                        }
                        $(targetTable).empty();

                        let columns;
                        if (status === 'checked') {
                            columns = [
                                { title: "No Receipt" },
                                { title: "No Part" },
                                { title: "Tanggal Receipt" },
                                { title: "Supplier" },
                                { title: "Status Lajur" },
                                { title: "Quantity" },
                                { title: "Sampling" },
                                { title: "NG" },
                                { title: "OK" },
                                { title: "NG Ratio" },
                                { title: "Kategori NG" },
                                { title: "Detail NG" },
                                { title: "Tanggal Inspeksi" },
                                { title: "Inspektor" }
                            ];
                        } else if (status === 'unchecked') {
                            columns = [
                                { title: "No Receipt" },
                                { title: "No Part" },
                                { title: "Tanggal Receipt" },
                                { title: "Supplier" },
                                { title: "Status Lajur" },
                                { title: "Quantity" },
                                { title: "Status" }
                            ];
                        } else if (status === 'all') {
                            columns = [
                                { title: "No Receipt" },
                                { title: "No Part" },
                                { title: "Item" },
                                { title: "Description" },
                                { title: "Tanggal Receipt" },
                                { title: "Supplier" },
                                { title: "Status Lajur" },
                                { title: "Quantity" }
                            ];
                        }

                        $('#' + tableId).DataTable({
                            data: tableData,
                            columns: columns,
                            responsive: true,
                            ordering: true,
                            paging: true,
                            searching: true,
                            info: true,
                            lengthChange: true,
                            pageLength: 5,
                            language: {
                                search: "Cari:",
                                lengthMenu: "Tampilkan _MENU_ data",
                                info: "Menampilkan _START_ sampai _END_ dari _TOTAL_ data",
                                infoEmpty: "Menampilkan 0 sampai 0 dari 0 data",
                                infoFiltered: "(disaring dari _MAX_ total data)",
                                zeroRecords: "Tidak ada data yang cocok",
                                paginate: {
                                    first: "Pertama",
                                    last: "Terakhir",
                                    next: "Selanjutnya",
                                    previous: "Sebelumnya"
                                }
                            }
                        });
                    } else {
                        let colSpan = status === 'checked' ? 14 : (status === 'unchecked' ? 7 : 8);
                        $(targetTable).html(`<tr><td colspan="${colSpan}" class="text-center">${response.message || 'Tidak ada data ditemukan'}</td></tr>`);
                        console.warn(`No data found for ${status} modal:`, response.message || 'Empty response');
                    }
                },
                error: function(xhr, status, error) {
                    let colSpan = status === 'checked' ? 14 : (status === 'unchecked' ? 7 : 8);
                    let errorMessage = 'Gagal memuat data';
                    if (xhr.responseText) {
                        try {
                            const response = JSON.parse(xhr.responseText);
                            errorMessage = response.message || errorMessage;
                        } catch (e) {
                            errorMessage = xhr.responseText.length > 100 ? xhr.responseText.substring(0, 100) + '...' : xhr.responseText;
                        }
                    }
                    $(targetTable).html(`<tr><td colspan="${colSpan}" class="text-center text-danger">${errorMessage}</td></tr>`);
                    console.error(`Error loading ${status} detail:`, error, xhr.responseText);
                }
            });
        }

        window.showReceiptItems = function(rcno, supplierName) {
            $('#detailRcno').text(rcno + (supplierName ? ' - ' + supplierName : ''));
            $('#receiptItemsBody').html('<tr><td colspan="12" class="text-center"><div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading...</span></div></td></tr>');
            $('#receiptDetailsModal').modal('show');
            $.ajax({
                url: 'upload/getReceiptItemDetails.php',
                method: 'POST',
                data: { rcno: rcno },
                dataType: 'json',
                success: function(response) {
                    try {
                        if (typeof response !== 'object' || response === null) {
                            throw new Error('Format respons tidak valid');
                        }
                        if (response.success && response.data && Array.isArray(response.data)) {
                            let tableData = [];
                            response.data.forEach(function(item) {
                                const inspectionDate = item.check_dt ? new Date(item.check_dt).toLocaleDateString('id-ID') : '-';
                                let ngRatio = '-';
                                if (item.smpling > 0 && item.ng !== null) {
                                    ngRatio = ((item.ng / item.smpling) * 100).toFixed(2) + '%';
                                }
                                const lajurText = item.lajur_status == 1 ? 'Hijau' : (item.lajur_status == 2 ? 'Merah' : 'Belum Ditentukan');
                                const lajurClass = item.lajur_status == 1 ? 'hijau' : (item.lajur_status == 2 ? 'merah' : 'pending');
                                tableData.push([
                                    item.no_part || '-',
                                    item.item || '-',
                                    item.qstok || '0',
                                    item.smpling || '0',
                                    item.ng || '0',
                                    item.ok || '0',
                                    ngRatio,
                                    item.ng_kategori_desc || '-',
                                    item.ng_detail || '-',
                                    inspectionDate,
                                    item.check_usr || '-',
                                    `<span class="lajur-badge ${lajurClass}">${lajurText}</span>`
                                ]);
                            });

                            if ($.fn.DataTable.isDataTable('#receiptItemsTable')) {
                                $('#receiptItemsTable').DataTable().destroy();
                            }
                            $('#receiptItemsBody').empty();
                            $('#receiptItemsTable').DataTable({
                                data: tableData,
                                columns: [
                                    { title: "No Part" },
                                    { title: "Nama Part" },
                                    { title: "Quantity" },
                                    { title: "Sampling" },
                                    { title: "NG" },
                                    { title: "OK" },
                                    { title: "NG Ratio" },
                                    { title: "Kategori NG" },
                                    { title: "Detail NG" },
                                    { title: "Tanggal Inspeksi" },
                                    { title: "Inspektor" },
                                    { title: "Status Lajur" }
                                ],
                                responsive: true,
                                ordering: true,
                                paging: true,
                                searching: true,
                                info: true,
                                lengthChange: true,
                                lengthMenu: [5, 10, 25, 50],
                                pageLength: 10,
                                language: {
                                    search: "Cari:",
                                    lengthMenu: "Tampilkan _MENU_ data",
                                    info: "Menampilkan _START_ sampai _END_ dari _TOTAL_ data",
                                    infoEmpty: "Menampilkan 0 sampai 0 dari 0 data",
                                    infoFiltered: "(disaring dari _MAX_ total data)",
                                    zeroRecords: "Tidak ada data yang cocok",
                                    paginate: {
                                        first: "Pertama",
                                        last: "Terakhir",
                                        next: "Selanjutnya",
                                        previous: "Sebelumnya"
                                    }
                                }
                            });
                        } else {
                            $('#receiptItemsBody').html(`<tr><td colspan="12" class="text-center text-danger">${response.message || 'Tidak ada data ditemukan'}</td></tr>`);
                        }
                    } catch (e) {
                        console.error('Error processing response:', e, response);
                        $('#receiptItemsBody').html(`<tr><td colspan="12" class="text-center text-danger">Gagal memproses data. Silakan coba lagi.</td></tr>`);
                    }
                },
                error: function(xhr, status, error) {
                    let errorMessage = 'Gagal memuat data';
                    if (xhr.responseText) {
                        try {
                            const response = JSON.parse(xhr.responseText);
                            errorMessage = response.message || errorMessage;
                        } catch (e) {
                            errorMessage = xhr.responseText.length > 100 ? xhr.responseText.substring(0, 100) + '...' : xhr.responseText;
                        }
                    }
                    $('#receiptItemsBody').html(`<tr><td colspan="12" class="text-center text-danger">${errorMessage}</td></tr>`);
                }
            });
        };

        window.viewDetailData = function(rcno, noPart = null) {
            $('#detailRcno').text(rcno + (noPart ? ' - ' + noPart : ''));
            $('#receiptItemsBody').html('<tr><td colspan="12" class="text-center"><div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading...</span></div></td></tr>');
            $('#receiptDetailsModal').modal('show');
            $.ajax({
                url: 'upload/getReceiptItemDetails.php',
                method: 'POST',
                data: { rcno: rcno, no_part: noPart },
                dataType: 'json',
                success: function(response) {
                    if (response.success && response.data && Array.isArray(response.data)) {
                        let tableData = [];
                        response.data.forEach(function(item) {
                            const inspectionDate = item.check_dt ? new Date(item.check_dt).toLocaleDateString('id-ID') : '-';
                            let ngRatio = '-';
                            if (item.smpling > 0 && item.ng !== null) {
                                ngRatio = ((item.ng / item.smpling) * 100).toFixed(2) + '%';
                            }
                            const ngValue = Number(item.ng) || 0;
                            const okValue = Number(item.ok) || 0;
                            const ngDisplay = ngValue > 0 ? 
                                `<span class="text-danger">${ngValue}</span>` : 
                                (ngValue === 0 ? `<span class="text-success">${ngValue}</span>` : '-');
                            const okDisplay = okValue > 0 ? 
                                `<span class="text-success">${okValue}</span>` : 
                                (okValue === 0 ? `<span class="text-danger">${okValue}</span>` : '-');
                            const lajurText = item.lajur_status == 1 ? 'Hijau' : (item.lajur_status == 2 ? 'Merah' : 'Belum Ditentukan');
                            const lajurClass = item.lajur_status == 1 ? 'hijau' : (item.lajur_status == 2 ? 'merah' : 'pending');
                            tableData.push([
                                item.no_part || '-',
                                item.item || '-',
                                item.qstok || '0',
                                item.smpling || '0',
                                ngDisplay,
                                okDisplay,
                                ngRatio,
                                item.ng_kategori_desc || '-',
                                item.ng_detail || '-',
                                inspectionDate,
                                item.check_usr || '-',
                                `<span class="lajur-badge ${lajurClass}">${lajurText}</span>`
                            ]);
                        });

                        if ($.fn.DataTable.isDataTable('#receiptItemsTable')) {
                            $('#receiptItemsTable').DataTable().destroy();
                        }
                        $('#receiptItemsBody').empty();
                        $('#receiptItemsTable').DataTable({
                            data: tableData,
                            columns: [
                                { title: "No Part" },
                                { title: "Nama Part" },
                                { title: "Quantity" },
                                { title: "Sampling" },
                                { title: "NG" },
                                { title: "OK" },
                                { title: "NG Ratio" },
                                { title: "Kategori NG" },
                                { title: "Detail NG" },
                                { title: "Tanggal Inspeksi" },
                                { title: "Inspektor" },
                                { title: "Status Lajur" }
                            ],
                            responsive: true,
                            ordering: true,
                            paging: true,
                            searching: true,
                            info: true,
                            lengthChange: true,
                            lengthMenu: [5, 10, 25, 50],
                            pageLength: 10,
                            language: {
                                search: "Cari:",
                                lengthMenu: "Tampilkan _MENU_ data",
                                info: "Menampilkan _START_ sampai _END_ dari _TOTAL_ data",
                                infoEmpty: "Menampilkan 0 sampai 0 dari 0 data",
                                infoFiltered: "(disaring dari _MAX_ total data)",
                                zeroRecords: "Tidak ada data yang cocok",
                                paginate: {
                                    first: "Pertama",
                                    last: "Terakhir",
                                    next: "Selanjutnya",
                                    previous: "Sebelumnya"
                                }
                            }
                        });
                    } else {
                        $('#receiptItemsBody').html(`<tr><td colspan="12" class="text-center">${response.message || 'Tidak ada data ditemukan'}</td></tr>`);
                        Swal.fire('Error', response.message || 'Tidak ada data ditemukan', 'error');
                    }
                },
            error: function(xhr, status, error) {
                $('#receiptItemsBody').html(`<tr><td colspan="12" class="text-center">Error: Gagal memuat data. ${error}</td></tr>`);
                Swal.fire('Error', 'Gagal memuat data: ' + error, 'error');
            }
        });
    };
});
</script>

</body>
</html>

<?php
// Tutup koneksi dan statement hanya jika mereka ada
if (isset($stmt)) {
    $stmt->close();
}

if (isset($connwarehouse)) {
    $connwarehouse->close();
}
?>