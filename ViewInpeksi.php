<?php
$servername = "localhost";
$username = "root";
$password = "";
$dbname_warehouse = "warehouse";
session_start();
if (!isset($_SESSION['npk'])) {
    header('Location: index.php');
    exit();
}

$connwarehouse = new mysqli($servername, $username, $password, $dbname_warehouse);

if ($connwarehouse->connect_error) {
    die("Koneksi gagal: " . $connwarehouse->connect_error);
}

$rcno = $_GET['rcno'] ?? '';

if (isset($_POST['save'])) {
    $id = $_POST['id'];
    $smpling = $_POST['smpling'];
    $ng = $_POST['ng'] ?? 0;
    $qstok = $_POST['qstok'];
    
    // Validasi sampling minimal 2
    if ($smpling < 2) {
        $_SESSION['error_message'] = "Sampling harus minimal 2";
        header("Location: " . $_SERVER['PHP_SELF'] . "?rcno=$rcno");
        exit();
    }
    
    $ok = $qstok - $ng;
    
    $ng_kategori = ($ng > 0) ? $_POST['ng_kategori'] : null;
    $ng_detail = ($ng > 0) ? $_POST['ng_detail'] : null;
    $evidence = ($ng > 0) ? $_POST['evidence'] : null;
    
    $check_dt = $_POST['check_dt'];
    $check_usr = $_SESSION['npk'];

    $ng_ratio = ($ng > 0 && $smpling > 0) ? number_format(($ng / $smpling) * 100, 2) : 0.00;

    // Convert date format
    $dateParts = explode('-', $check_dt);
    $formattedDate = $dateParts[2] . '-' . $dateParts[1] . '-' . $dateParts[0];

    // Update status menjadi 2 (sudah diinspeksi)
    $stmt2 = $connwarehouse->prepare("UPDATE incoming_check SET 
        smpling = ?, 
        ng = ?, 
        ok = ?, 
        ng_kategori = ?, 
        ng_detail = ?, 
        check_dt = ?, 
        check_usr = ?, 
        evidence = ?, 
        ng_ratio = ?, 
        status = 2 
        WHERE id = ?");
    
    if (!$stmt2) {
        die("Gagal mempersiapkan statement: " . $connwarehouse->error);
    }

    $stmt2->bind_param("iiisssssdi", $smpling, $ng, $ok, $ng_kategori, $ng_detail, $formattedDate, $check_usr, $evidence, $ng_ratio, $id);

    if ($stmt2->execute()) {
        $_SESSION['success_message'] = "Data berhasil disimpan!";
        
        // Cek apakah semua item dengan rcno yang sama sudah diinspeksi
        $check_complete = $connwarehouse->prepare("SELECT COUNT(*) as total FROM incoming_check WHERE rcno = ? AND (status IS NULL OR status != 2)");
        $check_complete->bind_param("s", $rcno);
        $check_complete->execute();
        $result_complete = $check_complete->get_result();
        $row_complete = $result_complete->fetch_assoc();
        
        if ($row_complete['total'] == 0) {
            // Update status receipt menjadi selesai jika semua item sudah diinspeksi
            $update_receipt = $connwarehouse->prepare("UPDATE incoming_receipt SET status = 2 WHERE rcno = ?");
            $update_receipt->bind_param("s", $rcno);
            $update_receipt->execute();
            $update_receipt->close();
            
            $_SESSION['success_message'] = "Semua item untuk RC No. $rcno telah selesai diinspeksi!";
        }
        
        $check_complete->close();
        
        // Redirect ke dashboard setelah simpan
        header("Location: dashboard.php");
        exit();
    } else {
        $_SESSION['error_message'] = "Gagal menyimpan data: " . $stmt2->error;
    }

    $stmt2->close();
    header("Location: " . $_SERVER['PHP_SELF'] . "?rcno=$rcno");
    exit();
}

// Query untuk menampilkan data yang BELUM diinspeksi (status != 2 atau NULL) untuk rcno tertentu
$sql = "SELECT * FROM incoming_check WHERE rcno = ? AND (status IS NULL OR status != 2)";
$stmt = $connwarehouse->prepare($sql);
$stmt->bind_param("s", $rcno);
$stmt->execute();
$result = $stmt->get_result();

$ngDescData = [];
$queryNgDesc = "SELECT id, ng_desc, deskripsi FROM incoming_ng";
$resultNgDesc = $connwarehouse->query($queryNgDesc);

if ($resultNgDesc->num_rows > 0) {
    while ($rowNgDesc = $resultNgDesc->fetch_assoc()) {
        $ngDescData[] = $rowNgDesc;
    }
}

$currUrl = $_SERVER['REQUEST_URI'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta content="width=device-width, initial-scale=1.0" name="viewport">
    <title>Mulai Inspeksi</title>
    <link href="public/img/kyb-icon.ico" rel="icon">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-color: #1e3a8a;
            --secondary-color: #3b82f6;
            --success-color: #10b981;
            --danger-color: #ef4444;
            --background-color: #f8fafc;
            --card-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
        }

        body {
            font-family: 'Inter', sans-serif;
            background-color: var(--background-color);
            color: #1f2937;
            margin: 0;
            padding: 0;
        }

        .header {
            background-color: #ffffff;
            box-shadow: var(--card-shadow);
            padding: 1rem 2rem;
            position: sticky;
            top: 0;
            z-index: 1000;
        }

        .header img {
            max-height: 50px;
            transition: transform 0.3s ease;
        }

        .header img:hover {
            transform: scale(1.05);
        }

        .nav-link {
            font-size: 0.9rem;
            font-weight: 500;
            color: #4b5563;
            padding: 0.5rem 1rem;
            border-radius: 6px;
            transition: all 0.3s ease;
        }

        .nav-link:hover,
        .nav-link.active {
            color: var(--secondary-color);
            background-color: #eff6ff;
        }

        .dropdown-menu {
            border: none;
            border-radius: 8px;
            box-shadow: var(--card-shadow);
            padding: 0.5rem;
        }

        .dropdown-item {
            font-size: 0.9rem;
            padding: 0.5rem 1rem;
            border-radius: 4px;
        }

        .dropdown-item:hover {
            background-color: #f1f5f9;
        }

        .card {
            border: none;
            border-radius: 12px;
            box-shadow: var(--card-shadow);
            background-color: #ffffff;
            margin: 2rem auto;
            max-width: 1400px;
        }

        .card-body {
            padding: 2rem;
        }

        .card-title {
            font-size: 1.5rem;
            font-weight: 600;
            color: #1f2937;
            margin-bottom: 1.5rem;
            text-align: center;
        }

        .breadcrumb {
            background-color: transparent;
            padding: 0.5rem 0;
            margin-bottom: 1rem;
        }

        .breadcrumb-item a {
            color: #6b7280;
            text-decoration: none;
        }

        .breadcrumb-item a:hover {
            color: var(--secondary-color);
        }

        .table {
            border-radius: 8px;
            overflow: hidden;
        }

        .table thead th {
            background-color: var(--primary-color);
            color: #ffffff;
            font-weight: 500;
            padding: 1rem;
            text-align: center;
        }

        .table tbody tr {
            transition: background-color 0.2s ease;
        }

        .table tbody tr:hover {
            background-color: #f8fafc;
        }

        .table input.form-control,
        .table select.form-control {
            border-radius: 6px;
            border: 1px solid #d1d5db;
            font-size: 0.9rem;
            padding: 0.5rem;
            transition: all 0.3s ease;
        }

        .table input.form-control:focus,
        .table select.form-control:focus {
            border-color: var(--secondary-color);
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
        }

        .table input.form-control:disabled {
            background-color: #f3f4f6;
            cursor: not-allowed;
        }

        .btn {
            border-radius: 6px;
            font-size: 0.9rem;
            padding: 0.5rem 1rem;
            transition: all 0.3s ease;
        }

        .btn-primary {
            background-color: var(--secondary-color);
            border-color: var(--secondary-color);
        }

        .btn-primary:hover {
            background-color: #2563eb;
            border-color: #2563eb;
            transform: translateY(-1px);
        }

        .btn-success {
            background-color: var(--success-color);
            border-color: var(--success-color);
        }

        .btn-success:hover {
            background-color: #059669;
            transform: translateY(-1px);
        }

        .btn-danger {
            background-color: var(--danger-color);
            border-color: var(--danger-color);
        }

        .btn-danger:hover {
            background-color: #dc2626;
            transform: translateY(-1px);
        }

        .modal-content {
            border-radius: 12px;
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.15);
        }

        .modal-header {
            background-color: #f8fafc;
            border-bottom: none;
            padding: 1.5rem;
        }

        .modal-title {
            font-size: 1.25rem;
            font-weight: 600;
        }

        .modal-body {
            padding: 1.5rem;
        }

        .modal-footer {
            border-top: none;
            padding: 1rem 1.5rem;
        }

        .custom-file-upload {
            background-color: var(--secondary-color);
            color: #ffffff;
            padding: 0.5rem 1rem;
            border-radius: 6px;
            cursor: pointer;
            font-size: 0.9rem;
            display: inline-block;
            transition: all 0.3s ease;
        }

        .custom-file-upload:hover {
            background-color: #2563eb;
        }

        .file-name {
            font-size: 0.85rem;
            color: #6b7280;
            margin-top: 0.5rem;
        }

        .image-preview {
            max-width: 100%;
            max-height: 200px;
            object-fit: contain;
            border-radius: 8px;
        }

        @media (max-width: 768px) {
            .card {
                margin: 1rem;
            }

            .card-body {
                padding: 1rem;
            }

            .table-responsive {
                overflow-x: auto;
            }

            .btn {
                font-size: 0.85rem;
                padding: 0.4rem 0.8rem;
            }

            .header img {
                max-height: 40px;
            }

            .nav-link {
                font-size: 0.85rem;
                padding: 0.4rem 0.8rem;
            }
        }
    </style>
</head>
<body>
    <header class="header d-flex align-items-center">
        <div class="container-fluid d-flex justify-content-between align-items-center">
            <div class="d-flex align-items-center">
                <img src="public/img/kayaba-logo.png" alt="Logo" class="me-3">
            </div>
            <nav class="d-flex align-items-center">
                <a href="dashboard.php" class="nav-link mx-2 <?php echo strpos($currUrl, 'dashboard') !== false ? 'active' : ''; ?>">Beranda</a>
                <div class="nav-link dropdown mx-2">
                    <a href="#" class="nav-link <?php echo strpos($currUrl, 'ViewInpeksi') !== false ? 'active' : ''; ?>" data-bs-toggle="dropdown">Tables Receipt</a>
                    <ul class="dropdown-menu">
                        <li><a href="Viewjudge.php" class="dropdown-item">Data Receipt</a></li>
                        <li><a href="HistoryInspeksi.php" class="dropdown-item">History Inspeksi</a></li>
                    </ul>
                </div>
            </nav>
            <div class="dropdown">
                <span class="dropdown-toggle" data-bs-toggle="dropdown" style="cursor: pointer;">
                    Halo, <strong><?php echo htmlspecialchars(explode(' ', $_SESSION['full_name'])[0]); ?>!</strong>
                </span>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><a class="dropdown-item d-flex align-items-center" href="#" onclick="confirmLogout()"><i class="bi bi-box-arrow-right me-2"></i> Keluar</a></li>
                </ul>
            </div>
        </div>
    </header>

    <main class="main">
        <div class="card">
            <div class="card-body">
                <h2 class="card-title">Data Inspeksi</h2>
                <nav>
                    <ol class="breadcrumb justify-content-center">
                        <!-- <li class="breadcrumb-item"><a href="dashboard.php">Beranda</a></li>
                        <li class="breadcrumb-item"><a href="Viewjudge.php">Receipt</a></li> -->
                        <li class="breadcrumb-item active">Inspeksi</li>
                    </ol>
                </nav>
                <form method="POST" action="" enctype="multipart/form-data" id="receiptForm">
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover" id="receiptTable">
                            <thead>
                                <tr>
                                    <th>Produk</th>
                                    <th>No Part</th>
                                    <th>Quantity</th>
                                    <th>Sampling</th>
                                    <th>NG</th>
                                    <th>OK</th>
                                    <th>NG Ratio (%)</th>
                                    <th>NG Kategori</th>
                                    <th>Detail NG</th>
                                    <th>Tanggal Inspeksi</th>
                                    <th>Upload</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                if ($result->num_rows > 0) {
                                    while ($row = $result->fetch_assoc()) {
                                        $evidence = $row['evidence'] ?? '';
                                        $buttonClass = empty($evidence) ? 'btn-secondary' : 'btn-success';
                                        $cameraTitle = empty($evidence) ? 'Empty' : 'Gambar Ada';
                                        $ng = $row['ng'] ?? 0;
                                        $smpling = $row['smpling'] ?? 0;
                                        $ng_ratio = ($smpling > 0 && $ng > 0) ? number_format(($ng / $smpling) * 100, 2) : '0.00';
                                        echo "<tr>
                                            <td>" . htmlspecialchars($row['item'] ?? '') . "</td>
                                            <td>" . htmlspecialchars($row['no_part'] ?? '') . "</td>
                                            <td>" . htmlspecialchars($row['qstok'] ?? '') . "
                                                <input type='hidden' class='form-control qstok' id='qstok_{$row['id']}' name='qstok[]' value='" . htmlspecialchars($row['qstok'] ?? '') . "'>
                                                <input type='hidden' class='form-control' name='id[]' value='" . htmlspecialchars($row['id'] ?? '') . "'>
                                            </td>
                                            <td><input type='text' class='form-control smpling' name='smpling[]' id='smpling_{$row['id']}' value='" . htmlspecialchars($row['smpling'] ?? '') . "'></td>
                                            <td><input type='text' class='form-control ng' name='ng[]' id='ng_{$row['id']}' value='" . htmlspecialchars($row['ng'] ?? '') . "'></td>
                                            <td><input disabled type='text' class='form-control ok' name='ok[]' id='ok_{$row['id']}' value='" . htmlspecialchars($row['ok'] ?? '') . "' readonly></td>
                                            <td><span class='ng_ratio' id='ng_ratio_{$row['id']}'>{$ng_ratio}</span></td>
                                            <td>
                                                <select name='ng_kategori[]' class='form-control ng_kategori' id='ng_kategori_{$row['id']}'>
                                                    <option value='' selected disabled>-Pilih-</option>";
                                        foreach ($ngDescData as $ngDesc) {
                                            $selected = ($row['ng_kategori'] == $ngDesc['id']) ? 'selected' : '';
                                            echo "<option value='{$ngDesc['id']}' $selected>{$ngDesc['ng_desc']}</option>";
                                        }
                                        echo "</select>
                                            </td>
                                            <td><input type='text' class='form-control ng_detail' name='ng_detail[]' id='ng_detail_{$row['id']}' value='" . htmlspecialchars($row['ng_detail'] ?? '') . "'></td>
                                            <td>
                                                <input type='hidden' name='check_dt[]' value='" . (empty($row['check_dt']) ? date("d-m-Y") : htmlspecialchars(date("d-m-Y", strtotime($row['check_dt'])))) . "'>
                                                <span>" . (empty($row['check_dt']) ? date("d-m-Y") : htmlspecialchars(date("d-m-Y", strtotime($row['check_dt'])))) . "</span>
                                            </td>
                                            <td>
                                                <input type='hidden' name='evidence[]' value='" . htmlspecialchars($evidence) . "' id='evidence_{$row['id']}'>
                                                <button type='button' class='btn {$buttonClass} openCameraButton' data-bs-toggle='modal' data-bs-target='#cameraModal' data-id='{$row['id']}' id='cameraButton_{$row['id']}'>
                                                    <i class='bi bi-camera' title='{$cameraTitle}'></i>
                                                </button>
                                            </td>
                                            <td>
                                                <button type='submit' class='btn btn-primary btn-sm' name='save' data-id='{$row['id']}'>Simpan</button>
                                            </td>
                                        </tr>";
                                    }
                                }
                                $stmt->close();
                                $connwarehouse->close();
                                ?>
                            </tbody>
                        </table>
                    </div>
                </form>
            </div>
            <div class="modal fade" id="cameraModal" tabindex="-1" aria-labelledby="cameraModalLabel" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title" id="cameraModalLabel">Sertakan Gambar NG Produk</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <div class="mb-3">
                                <button class="btn btn-primary" id="openCameraBtn">Ambil Gambar</button>
                                <label for="fileUpload" class="custom-file-upload mt-2">Pilih Gambar</label>
                                <input type="file" id="fileUpload" accept="image/*" capture="camera" style="display: none;">
                                <span class="file-name" id="fileName">Tidak ada file yang dipilih</span>
                            </div>
                            <video id="cameraPreview" width="100%" autoplay style="display:none; border-radius: 8px;"></video>
                            <img id="imagePreview" src="" style="display:none; max-width: 100%; border-radius: 8px;" alt="Preview Gambar">
                        </div>
                        <div class="modal-footer">
                            <button id="deleteImageBtn" class="btn btn-danger"><i class="bi bi-trash"></i></button>
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                            <button type="button" class="btn btn-primary" id="saveImageBtn" data-id="">Upload</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/jquery@3.6.0/dist/jquery.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        const video = document.getElementById('cameraPreview');
        const imagePreview = document.getElementById('imagePreview');
        const deleteImageBtn = document.getElementById('deleteImageBtn');
        const fileUpload = document.getElementById('fileUpload');
        const saveImageBtn = document.getElementById('saveImageBtn');
        const fileNameLabel = document.getElementById('fileName');
        let stream = null;

        document.getElementById('openCameraBtn').addEventListener('click', function() {
            if (stream) {
                stopCamera();
            }
            navigator.mediaDevices.getUserMedia({ video: true })
                .then(function(s) {
                    stream = s;
                    video.srcObject = stream;
                    video.style.display = 'block';
                    imagePreview.style.display = 'none';
                    deleteImageBtn.style.display = 'none';
                    fileNameLabel.textContent = 'Tidak ada file yang dipilih';
                    fileUpload.value = '';
                })
                .catch(function(err) {
                    console.error('Error accessing the camera: ', err);
                    Swal.fire('Gagal', 'Kamera tidak dapat diakses: ' + err.message, 'error');
                });
        });

        function stopCamera() {
            if (stream) {
                const tracks = stream.getTracks();
                tracks.forEach(track => track.stop());
                video.srcObject = null;
                stream = null;
            }
        }

        $('#cameraModal').on('hidden.bs.modal', function() {
            stopCamera();
            fileNameLabel.textContent = 'Tidak ada file yang dipilih';
            imagePreview.src = '';
            imagePreview.style.display = 'none';
            deleteImageBtn.style.display = 'none';
            fileUpload.value = '';
        });

        $(document).on('click', '.openCameraButton', function() {
            const id = $(this).attr("data-id");
            $("#saveImageBtn").attr("data-id", id);
            const evidenceInput = document.getElementById(`evidence_${id}`);
            const evidenceValue = evidenceInput.value;
            
            if (evidenceValue) {
                $.ajax({
                    url: './public/img/' + evidenceValue,
                    type: 'HEAD',
                    success: function() {
                        imagePreview.src = "./public/img/" + evidenceValue;
                        imagePreview.style.display = 'block';
                        video.style.display = 'none';
                        deleteImageBtn.style.display = 'block';
                        fileNameLabel.textContent = evidenceValue;
                    },
                    error: function() {
                        evidenceInput.value = '';
                        imagePreview.style.display = 'none';
                        deleteImageBtn.style.display = 'none';
                        fileNameLabel.textContent = 'Tidak ada file yang dipilih';
                        updateButtonColor();
                    }
                });
            } else {
                imagePreview.style.display = 'none';
                deleteImageBtn.style.display = 'none';
                fileNameLabel.textContent = 'Tidak ada file yang dipilih';
            }
        });

        fileUpload.addEventListener('change', function(event) {
            if (event.target.files.length > 0) {
                const file = event.target.files[0];
                fileNameLabel.textContent = file.name;
                
                const reader = new FileReader();
                reader.onload = function(e) {
                    imagePreview.src = e.target.result;
                    imagePreview.style.display = 'block';
                    video.style.display = 'none';
                    stopCamera();
                    deleteImageBtn.style.display = 'block';
                };
                reader.readAsDataURL(file);
            } else {
                fileNameLabel.textContent = 'Tidak ada file yang dipilih';
            }
        });

        saveImageBtn.addEventListener('click', function() {
            const id = $(this).attr("data-id");
            const formData = new FormData();
            
            if (fileUpload.files.length > 0) {
                formData.append('file', fileUpload.files[0]);
            } else if (video.srcObject && video.videoWidth > 0 && video.videoHeight > 0) {
                const canvas = document.createElement('canvas');
                canvas.width = video.videoWidth;
                canvas.height = video.videoHeight;
                const ctx = canvas.getContext('2d');
                ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
                
                canvas.toBlob(function(blob) {
                    const file = new File([blob], 'capture_' + Date.now() + '.png', { type: 'image/png' });
                    formData.append('file', file);
                    uploadImage(id, formData);
                }, 'image/png');
                
                return;
            } else {
                Swal.fire('Peringatan', 'Tidak ada gambar yang dipilih atau diambil', 'warning');
                return;
            }
            
            uploadImage(id, formData);
        });

        function uploadImage(id, formData) {
            formData.append('id', id);
            saveImageBtn.disabled = true;
            saveImageBtn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Uploading...';
            
            $.ajax({
                url: './upload/upload_image.php',
                type: 'POST',
                data: formData,
                contentType: false,
                processData: false,
                success: function(response) {
                    saveImageBtn.disabled = false;
                    saveImageBtn.innerHTML = 'Upload';
                    
                    try {
                        const jsonResponse = JSON.parse(response);
                        if (jsonResponse.status === 'success') {
                            const evidenceInput = document.getElementById(`evidence_${id}`);
                            evidenceInput.value = jsonResponse.fileName;
                            $('#cameraModal').modal('hide');
                            updateButtonColor();
                            Swal.fire('Berhasil', 'Gambar berhasil diupload', 'success');
                        } else {
                            Swal.fire('Gagal', jsonResponse.message, 'error');
                        }
                    } catch (e) {
                        Swal.fire('Gagal', 'Respons server tidak valid', 'error');
                    }
                },
                error: function(xhr, status, error) {
                    saveImageBtn.disabled = false;
                    saveImageBtn.innerHTML = 'Upload';
                    Swal.fire('Gagal', 'Gambar gagal diupload: ' + error, 'error');
                }
            });
        }

        deleteImageBtn.addEventListener('click', function() {
            Swal.fire({
                title: 'Apakah Anda yakin?',
                text: "Gambar ini akan dihapus!",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                cancelButtonColor: '#3085d6',
                confirmButtonText: 'Ya, hapus!',
                cancelButtonText: 'Tidak, batalkan!'
            }).then((result) => {
                if (result.isConfirmed) {
                    const id = $("#saveImageBtn").attr("data-id");
                    const evidenceInput = document.getElementById(`evidence_${id}`);
                    
                    $.ajax({
                        url: './upload/delete_image.php',
                        type: 'POST',
                        data: { id: id, fileName: evidenceInput.value },
                        success: function(response) {
                            try {
                                const jsonResponse = JSON.parse(response);
                                if (jsonResponse.status === 'success') {
                                    imagePreview.src = '';
                                    imagePreview.style.display = 'none';
                                    video.style.display = 'none';
                                    evidenceInput.value = '';
                                    deleteImageBtn.style.display = 'none';
                                    fileUpload.value = '';
                                    fileNameLabel.textContent = 'Tidak ada file yang dipilih';
                                    updateButtonColor();
                                    Swal.fire('Berhasil', 'Gambar berhasil dihapus', 'success');
                                } else {
                                    Swal.fire('Gagal', jsonResponse.message, 'error');
                                }
                            } catch (e) {
                                Swal.fire('Gagal', 'Respons server tidak valid', 'error');
                            }
                        },
                        error: function() {
                            Swal.fire('Gagal', 'Terjadi kesalahan dalam penghapusan gambar', 'error');
                        }
                    });
                }
            });
        });

        $("button[name='save']").click(function(event) {
            event.preventDefault();
            var row = $(this).closest("tr");
            var form = $(this).closest("form");
            var smpling = parseFloat(row.find("input[name='smpling[]']").val()) || 0;
            var ng = parseFloat(row.find("input[name='ng[]']").val()) || 0;
            
            // Validasi sampling minimal 2
            if (smpling < 2) {
                Swal.fire({
                    title: 'Peringatan',
                    text: 'Sampling harus minimal 2',
                    icon: 'warning',
                    showConfirmButton: true
                });
                return;
            }
            
            // Validasi NG tidak boleh lebih besar dari sampling
            if (ng > smpling) {
                Swal.fire({
                    title: 'Peringatan',
                    text: 'Jumlah NG tidak boleh lebih besar dari Sampling',
                    icon: 'warning',
                    showConfirmButton: true
                });
                return;
            }
            
            var id = row.find("input[name='id[]']").val();
            var smpling = row.find("input[name='smpling[]']").val();
            var ng = row.find("input[name='ng[]']").val() || 0;
            var qstok = row.find("input[name='qstok[]']").val();
            var ng_kategori = row.find("select[name='ng_kategori[]']").val();
            var ng_detail = row.find("input[name='ng_detail[]']").val();
            var check_dt = row.find("input[name='check_dt[]']").val();
            var evidence = row.find("input[name='evidence[]']").val();
            
            // Calculate OK automatically
            var ok = qstok - ng;
            
            // Only require evidence if NG > 0
            var isValid = true;
            if (parseFloat(ng) > 0 && !evidence) {
                isValid = false;
                Swal.fire({
                    title: 'Peringatan',
                    text: 'Upload gambar apabila terjadi NG.',
                    icon: 'warning',
                    showConfirmButton: true
                });
            }
            
            if (isValid) {
                var formData = new FormData();
                formData.append('save', true);
                formData.append('id', id);
                formData.append('smpling', smpling);
                formData.append('ng', ng);
                formData.append('ok', ok);
                formData.append('qstok', qstok);
                formData.append('ng_kategori', (parseFloat(ng) > 0) ? ng_kategori : '');
                formData.append('ng_detail', (parseFloat(ng) > 0) ? ng_detail : '');
                formData.append('check_dt', check_dt);
                formData.append('evidence', (parseFloat(ng) > 0) ? evidence : '');
                
                $(this).prop('disabled', true).html('<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Menyimpan...');
                
                $.ajax({
                    url: form.attr('action'),
                    type: 'POST',
                    data: formData,
                    contentType: false,
                    processData: false,
                    success: function(response) {
                        // Redirect to dashboard after successful save
                        window.location.href = 'dashboard.php';
                    },
                    error: function(xhr, status, error) {
                        Swal.fire({
                            title: 'Error',
                            text: 'Gagal menyimpan data: ' + error,
                            icon: 'error'
                        });
                        $(this).prop('disabled', false).html('Simpan');
                    }
                });
            }
        });

        // Auto-calculate OK and NG ratio when values change
        $(document).on('input', '.smpling, .ng', function() {
            var row = $(this).closest('tr');
            var qstok = parseFloat(row.find('.qstok').val()) || 0;
            var smpling = parseFloat(row.find('.smpling').val()) || 0;
            var ng = parseFloat(row.find('.ng').val()) || 0;
            
            // Calculate OK
            var ok = qstok - ng;
            row.find('.ok').val(ok);
            
            // Calculate NG ratio
            var ng_ratio = (ng > 0 && smpling > 0) ? ((ng / smpling) * 100).toFixed(2) : '0.00';
            row.find('.ng_ratio').text(ng_ratio);
            
            // Toggle NG fields
            if (ng > 0) {
                row.find('.ng_kategori, .ng_detail').prop('disabled', false);
                row.find('.openCameraButton').prop('disabled', false);
            } else {
                row.find('.ng_kategori, .ng_detail').val('').prop('disabled', true);
                row.find('.openCameraButton').prop('disabled', true);
            }
        });

        function confirmLogout() {
            Swal.fire({
                title: 'Apakah Anda yakin ingin logout?',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                cancelButtonColor: '#3085d6',
                confirmButtonText: 'Ya, logout!'
            }).then((result) => {
                if (result.isConfirmed) {
                    window.location.href = 'logout.php';
                }
            });
        }

        $(document).ready(function() {
            $('#receiptTable').DataTable({
                paging: true,
                searching: true,
                ordering: false,
                info: true,
                responsive: true,
                language: {
                    emptyTable: "Tidak ada data Receipt"
                }
            });
        });

        document.addEventListener('DOMContentLoaded', function() {
            const rows = document.querySelectorAll('tr');
            rows.forEach(row => {
                const ngInput = row.querySelector('.ng');
                const qstokInput = row.querySelector('.qstok');
                const okInput = row.querySelector('.ok');
                const smplingInput = row.querySelector('.smpling');
                const ngKategoriSelect = row.querySelector('.ng_kategori');
                const uploadButton = row.querySelector('.openCameraButton');
                const ngDetailInput = row.querySelector('.ng_detail');
                const ngRatioSpan = row.querySelector('.ng_ratio');

                if (ngInput && qstokInput && okInput && smplingInput && ngKategoriSelect && uploadButton && ngDetailInput && ngRatioSpan) {
                    function updateOkAndRatio() {
                        const ngValue = parseFloat(ngInput.value) || 0;
                        const qstokValue = parseFloat(qstokInput.value) || 0;
                        const smplingValue = parseFloat(smplingInput.value) || 0;
                        
                        if (ngValue === 0) {
                            okInput.value = qstokValue;
                            ngKategoriSelect.disabled = true;
                            uploadButton.disabled = true;
                            ngDetailInput.disabled = true;
                            ngKategoriSelect.value = '';
                            ngDetailInput.value = '';
                        } else {
                            okInput.value = qstokValue - ngValue;
                            ngKategoriSelect.disabled = false;
                            uploadButton.disabled = false;
                            ngDetailInput.disabled = false;
                        }
                        
                        const ngRatio = (ngValue > 0 && smplingValue > 0) ? ((ngValue / smplingValue) * 100).toFixed(2) : '0.00';
                        ngRatioSpan.textContent = ngRatio;
                    }
                    
                    ngInput.addEventListener('input', updateOkAndRatio);
                    smplingInput.addEventListener('input', updateOkAndRatio);
                    updateOkAndRatio();
                }
            });
        });

        document.addEventListener('DOMContentLoaded', function() {
            function validateNumericInput(event) {
                let value = event.target.value;
                let isValid = /^[0-9]*\.?[0-9]*$/.test(value);
                if (!isValid) {
                    event.target.value = value.replace(/[^0-9\.]/g, '');
                }
            }
            const smplingInputs = document.querySelectorAll('.smpling');
            const ngInputs = document.querySelectorAll('.ng');
            smplingInputs.forEach(input => {
                input.addEventListener('input', validateNumericInput);
            });
            ngInputs.forEach(input => {
                input.addEventListener('input', validateNumericInput);
            });
        });

        function updateButtonColor() {
            $('input[name="evidence[]"]').each(function() {
                var evidence = $(this).val();
                var id = $(this).attr('id').split('_')[1];
                var button = $('#cameraButton_' + id);
                if (evidence !== '') {
                    button.removeClass('btn-secondary').addClass('btn-success');
                    button.find('i').attr('title', 'Gambar Ada');
                } else {
                    button.removeClass('btn-success').addClass('btn-secondary');
                    button.find('i').attr('title', 'Empty');
                }
            });
        }
        $(document).ready(function() {
            updateButtonColor();
            setInterval(updateButtonColor, 1000);
        });
    </script>
</body>
</html>