<?php
include 'config.php';
$current_page = basename($_SERVER['PHP_SELF']);
session_start();

// Check if user is logged in and has access (golongan 1,2,3)
if (!isset($_SESSION['npk']) || !in_array($_SESSION['golongan'], ['1', '2', '3'])) {
    header('Location: index.php');
    exit();
}

$servername = "localhost";
$username = "root";
$password = "";
$dbname_warehouse = "warehouse";

$connwarehouse = new mysqli($servername, $username, $password, $dbname_warehouse);

if ($connwarehouse->connect_error) {
    die("Koneksi gagal: " . $connwarehouse->connect_error);
}

// Create lajur_pengecekan table if it doesn't exist
$createTableQuery = "
    CREATE TABLE IF NOT EXISTS lajur_pengecekan (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nama_supplier VARCHAR(255) NOT NULL,
        bpid VARCHAR(50),
        jalur TINYINT NOT NULL COMMENT '1 = Hijau, 2 = Merah',
        ins_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        ins_user VARCHAR(100),
        update_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        update_user VARCHAR(100),
        UNIQUE KEY unique_supplier (nama_supplier)
    )";
$connwarehouse->query($createTableQuery);

$currUrl = $_SERVER['REQUEST_URI'];
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta content="width=device-width, initial-scale=1.0" name="viewport">
    <title>Kayaba - Master Lajur</title>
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

        .btn-modern-success {
            background-color: #28a745;
            border-color: #28a745;
        }

        .btn-modern-success:hover {
            background-color: #218838;
            border-color: #1e7e34;
        }

        .modal-header.bg-danger {
            background-color: #e74a3b !important;
        }

        .modal-header.bg-primary {
            background-color: #4e73df !important;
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
                    <a href="MasterLajur.php"
                       class="nav-link mx-2 <?php echo strpos($currUrl, 'MasterLajur') !== false ? 'text-danger' : ''; ?>"
                       id="master-lajur-link">
                        <span>Master Lajur</span>
                    </a>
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

    <main id="main" class="main">
        <div class="modern-card card">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-signpost-split"></i> Master Lajur Pengecekan</h5>
            </div>
            <div class="card-body">
                <div class="mb-3">
                    <button class="btn btn-modern btn-modern-primary" data-bs-toggle="modal" data-bs-target="#lajurModal">
                        <i class="bi bi-plus-circle"></i> Tambah Lajur
                    </button>
                    <button class="btn btn-modern btn-modern-info ms-2" data-bs-toggle="modal" data-bs-target="#importExcelModal">
                        <i class="bi bi-upload"></i> Import Excel
                    </button>
                    <a href="upload/download_template.php" class="btn btn-modern btn-modern-success ms-2">
                        <i class="bi bi-download"></i> Download Template
                    </a>
                    <button class="btn btn-modern btn-modern-danger ms-2" id="deleteAllLajurBtn">
                        <i class="bi bi-trash"></i> Hapus Semua
                    </button>
                </div>
                <div class="table-responsive">
                    <table class="table table-striped table-bordered" id="masterLajurTable">
                        <thead class="table-dark">
                            <tr>
                                <th>Nama Supplier</th>
                                <th>BPID</th>
                                <th>Status Lajur</th>
                                <th>Tanggal Insert</th>
                                <th>User Insert</th>
                                <th>Tanggal Update</th>
                                <th>User Update</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $lajurQuery = "SELECT nama_supplier, bpid, jalur, ins_date, ins_user, update_date, update_user 
                                          FROM lajur_pengecekan ORDER BY nama_supplier";
                            $lajurResult = $connwarehouse->query($lajurQuery);
                            if ($lajurResult && $lajurResult->num_rows > 0) {
                                while ($lajurRow = $lajurResult->fetch_assoc()) {
                                    $statusText = $lajurRow['jalur'] == 1 ? 'Hijau' : 'Merah';
                                    $statusClass = $lajurRow['jalur'] == 1 ? 'hijau' : 'merah';
                                    $insDate = $lajurRow['ins_date'] ? date('Y-m-d H:i:s', strtotime($lajurRow['ins_date'])) : '-';
                                    $updateDate = $lajurRow['update_date'] ? date('Y-m-d H:i:s', strtotime($lajurRow['update_date'])) : '-';
                                    $insUser = $lajurRow['ins_user'] ? htmlspecialchars($lajurRow['ins_user']) : '-';
                                    $updateUser = $lajurRow['update_user'] ? htmlspecialchars($lajurRow['update_user']) : '-';
                                    echo "<tr>
                                        <td>" . htmlspecialchars($lajurRow['nama_supplier']) . "</td>
                                        <td>" . htmlspecialchars($lajurRow['bpid'] ?? '') . "</td>
                                        <td><span class='lajur-badge $statusClass'>$statusText</span></td>
                                        <td>$insDate</td>
                                        <td>$insUser</td>
                                        <td>$updateDate</td>
                                        <td>$updateUser</td>
                                        <td>
                                            <button class='btn btn-sm btn-modern btn-modern-primary edit-lajur-btn' 
                                                    data-supplier='" . htmlspecialchars($lajurRow['nama_supplier']) . "' 
                                                    data-bpid='" . htmlspecialchars($lajurRow['bpid'] ?? '') . "' 
                                                    data-status='" . $lajurRow['jalur'] . "'
                                                    data-bs-toggle='modal' 
                                                    data-bs-target='#lajurModal'>
                                                <i class='bi bi-pencil'></i> Edit
                                            </button>
                                            <button class='btn btn-sm btn-modern btn-modern-danger delete-lajur-btn ms-1' 
                                                    data-supplier='" . htmlspecialchars($lajurRow['nama_supplier']) . "'>
                                                <i class='bi bi-trash'></i> Hapus
                                            </button>
                                        </td>
                                    </tr>";
                                }
                            } else {
                                echo "<tr><td colspan='8' class='text-center'>Tidak ada data lajur</td></tr>";
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>

    <!-- Modals untuk Master Lajur -->
    <div class="modal fade" id="lajurModal" tabindex="-1" aria-labelledby="lajurModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-primary">
                    <h5 class="modal-title" id="lajurModalLabel">Form Lajur</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="lajurForm">
                        <div class="mb-3">
                            <label for="supplierName" class="form-label">Nama Supplier</label>
                            <input type="text" class="form-control" id="supplierName" name="supplierName" required>
                        </div>
                        <div class="mb-3">
                            <label for="bpid" class="form-label">BPID</label>
                            <input type="text" class="form-control" id="bpid" name="bpid">
                        </div>
                        <div class="mb-3">
                            <label for="supplierStatus" class="form-label">Status Lajur</label>
                            <select class="form-select" id="supplierStatus" name="supplierStatus" required>
                                <option value="" disabled selected>Pilih Lajur</option>
                                <option value="1">Hijau</option>
                                <option value="2">Merah</option>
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

    <div class="modal fade" id="importExcelModal" tabindex="-1" aria-labelledby="importExcelModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-primary">
                    <h5 class="modal-title" id="importExcelModalLabel">Import Data Lajur dari Excel</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="importExcelForm" enctype="multipart/form-data">
                        <div class="mb-3">
                            <label for="excelFile" class="form-label">Pilih File Excel</label>
                            <input type="file" class="form-control" id="excelFile" name="excelFile" accept=".xlsx,.xls" required>
                            <small class="form-text text-muted">File harus sesuai dengan template yang disediakan. Maksimum ukuran file: 5MB</small>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                    <button type="button" class="btn btn-primary" id="importExcelBtn">Import</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="confirmDeleteAllModal" tabindex="-1" aria-labelledby="confirmDeleteAllModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title" id="confirmDeleteAllModalLabel">Konfirmasi Hapus Semua</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>Apakah Anda yakin ingin menghapus SEMUA data lajur pengecekan?</p>
                    <p class="text-danger"><strong>Perhatian:</strong> Aksi ini tidak dapat dibatalkan!</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-danger" id="confirmDeleteAllBtn">Ya, Hapus Semua</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="confirmDeleteModal" tabindex="-1" aria-labelledby="confirmDeleteModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title" id="confirmDeleteModalLabel">Konfirmasi Hapus Data</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>Apakah Anda yakin ingin menghapus data lajur untuk supplier <strong id="supplierToDelete"></strong>?</p>
                    <p class="text-danger"><strong>Perhatian:</strong> Aksi ini tidak dapat dibatalkan!</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-danger" id="confirmDeleteBtn">Ya, Hapus</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Vendor JS Files -->
    <script src="assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="public/library/jquery/dist/jquery.min.js"></script>
    <script src="public/library/sweetalert2/dist/sweetalert2.all.min.js"></script>
    <script src="public/library/DataTables/datatables.min.js"></script>
    <script src="assets/js/main.js"></script>

    <script>
    $(document).ready(function() {
        // Initialize Master Lajur DataTable
        $('#masterLajurTable').DataTable({
            responsive: true,
            ordering: true,
            paging: true,
            searching: true,
            info: true,
            lengthChange: true,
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

        // Handle edit lajur button click
        $(document).on('click', '.edit-lajur-btn', function() {
            const supplierName = $(this).data('supplier');
            const bpid = $(this).data('bpid');
            const status = $(this).data('status');
            $('#supplierName').val(supplierName);
            $('#bpid').val(bpid || '');
            $('#supplierStatus').val(status);
            $('#lajurModalLabel').text('Edit Lajur');
        });

        // Reset lajur form when adding new
        $('#lajurModal').on('show.bs.modal', function(e) {
            if (!$(e.relatedTarget).hasClass('edit-lajur-btn')) {
                $('#lajurForm')[0].reset();
                $('#lajurModalLabel').text('Tambah Lajur');
            }
        });

        // Save lajur
        $('#saveLajurBtn').click(function() {
            const supplierName = $('#supplierName').val().trim();
            const bpid = $('#bpid').val().trim();
            const supplierStatus = $('#supplierStatus').val();

            // Validasi client-side
            if (!supplierName) {
                Swal.fire('Error', 'Nama Supplier wajib diisi', 'error');
                return;
            }
            if (!supplierStatus) {
                Swal.fire('Error', 'Status Lajur wajib dipilih', 'error');
                return;
            }

            // Tampilkan loading
            const saveBtn = $(this);
            saveBtn.prop('disabled', true);
            saveBtn.html('<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Menyimpan...');

            $.ajax({
                url: 'upload/saveLajur.php',
                method: 'POST',
                data: {
                    supplierName: supplierName,
                    bpid: bpid,
                    supplierStatus: supplierStatus,
                    ins_user: '<?php echo $_SESSION['full_name']; ?>'
                },
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        Swal.fire({
                            icon: 'success',
                            title: 'Berhasil',
                            text: response.message,
                            showConfirmButton: false,
                            timer: 1500
                        }).then(() => {
                            $('#lajurModal').modal('hide');
                            location.reload();
                        });
                    } else {
                        Swal.fire('Error', response.message, 'error');
                    }
                },
                error: function(xhr, status, error) {
                    let errorMessage = 'Terjadi kesalahan saat menyimpan data lajur';
                    if (xhr.responseJSON && xhr.responseJSON.message) {
                        errorMessage = xhr.responseJSON.message;
                    }
                    Swal.fire('Error', errorMessage, 'error');
                },
                complete: function() {
                    saveBtn.prop('disabled', false);
                    saveBtn.html('Simpan');
                }
            });
        });

        // Import Excel
        $('#importExcelBtn').click(function() {
            const formData = new FormData(document.getElementById('importExcelForm'));
            formData.append('ins_user', '<?php echo $_SESSION['full_name']; ?>');
            const importBtn = $(this);
            importBtn.prop('disabled', true);
            importBtn.html('<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Mengimport...');

            $.ajax({
                url: 'upload/importLajurExcel.php',
                method: 'POST',
                data: formData,
                contentType: false,
                processData: false,
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        Swal.fire({
                            icon: 'success',
                            title: 'Berhasil',
                            text: response.message,
                            showConfirmButton: false,
                            timer: 1500
                        }).then(() => {
                            $('#importExcelModal').modal('hide');
                            location.reload();
                        });
                    } else {
                        Swal.fire('Error', response.message, 'error');
                    }
                },
                error: function(xhr, status, error) {
                    let errorMessage = 'Terjadi kesalahan saat mengimport file';
                    if (xhr.responseJSON && xhr.responseJSON.message) {
                        errorMessage = xhr.responseJSON.message;
                    }
                    Swal.fire('Error', errorMessage, 'error');
                },
                complete: function() {
                    importBtn.prop('disabled', false);
                    importBtn.html('Import');
                }
            });
        });

        // Variabel untuk menyimpan data yang akan dihapus
        let currentDeleteSupplier = null;

        // Handle tombol hapus semua
        $('#deleteAllLajurBtn').click(function() {
            $('#confirmDeleteAllModal').modal('show');
        });

        // Handle tombol konfirmasi hapus semua
        $('#confirmDeleteAllBtn').click(function() {
            const deleteBtn = $(this);
            deleteBtn.prop('disabled', true);
            deleteBtn.html('<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Menghapus...');

            $.ajax({
                url: 'upload/deleteAllLajur.php',
                method: 'POST',
                data: { update_user: '<?php echo $_SESSION['full_name']; ?>' },
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        Swal.fire({
                            icon: 'success',
                            title: 'Berhasil',
                            text: response.message,
                            showConfirmButton: false,
                            timer: 1500
                        }).then(() => {
                            location.reload();
                        });
                    } else {
                        Swal.fire('Error', response.message, 'error');
                    }
                    $('#confirmDeleteAllModal').modal('hide');
                },
                error: function(xhr, status, error) {
                    Swal.fire('Error', 'Terjadi kesalahan saat menghapus data: ' + error, 'error');
                    $('#confirmDeleteAllModal').modal('hide');
                },
                complete: function() {
                    deleteBtn.prop('disabled', false);
                    deleteBtn.html('Ya, Hapus Semua');
                }
            });
        });

        // Handle tombol hapus per data
        $(document).on('click', '.delete-lajur-btn', function() {
            currentDeleteSupplier = $(this).data('supplier');
            $('#supplierToDelete').text(currentDeleteSupplier);
            $('#confirmDeleteModal').modal('show');
        });

        // Handle tombol konfirmasi hapus per data
        $('#confirmDeleteBtn').click(function() {
            const deleteBtn = $(this);
            deleteBtn.prop('disabled', true);
            deleteBtn.html('<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Menghapus...');

            $.ajax({
                url: 'upload/deleteLajur.php',
                method: 'POST',
                data: { 
                    supplierName: currentDeleteSupplier,
                    update_user: '<?php echo $_SESSION['full_name']; ?>'
                },
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        Swal.fire({
                            icon: 'success',
                            title: 'Berhasil',
                            text: response.message,
                            showConfirmButton: false,
                            timer: 1500
                        }).then(() => {
                            location.reload();
                        });
                    } else {
                        Swal.fire('Error', response.message, 'error');
                    }
                    $('#confirmDeleteModal').modal('hide');
                },
                error: function(xhr, status, error) {
                    Swal.fire('Error', 'Terjadi kesalahan saat menghapus data: ' + error, 'error');
                    $('#confirmDeleteModal').modal('hide');
                },
                complete: function() {
                    deleteBtn.prop('disabled', false);
                    deleteBtn.html('Ya, Hapus');
                }
            });
        });
    });
    </script>
</body>
</html>
<?php
$connwarehouse->close();
?>