<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

 $username = $_SESSION['user'];
 $title = "Input EKG";
 $notif = '';

include 'header.php';
include '../conf/koneksi.php';

// Handle delete action
if (isset($_GET['delete_id'])) {
    $delete_id = $_GET['delete_id'];
    
    try {
        // Get the image filename first
        $stmt = $koneksi->prepare("SELECT foto_ekg FROM ekg WHERE id = ?");
        $stmt->bind_param('i', $delete_id);
        $stmt->execute();
        $stmt->bind_result($foto_ekg);
        $stmt->fetch();
        $stmt->close();
        
        // Delete the record
        $stmt = $koneksi->prepare("DELETE FROM ekg WHERE id = ?");
        $stmt->bind_param('i', $delete_id);
        
        if ($stmt->execute()) {
            // Delete the associated image file if exists
            if (!empty($foto_ekg)) {
                $file_path = '../uploads/ekg/' . $foto_ekg;
                if (file_exists($file_path)) {
                    unlink($file_path);
                }
            }
            
            $_SESSION['success_message'] = 'Data hasil EKG berhasil dihapus';
            header("Location: ".$_SERVER['PHP_SELF']);
            exit;
        } else {
            throw new Exception("Error deleting record: " . $stmt->error);
        }
    } catch (Exception $e) {
        $notif = '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
    }
}

// Handle image processing (rotation and crop)
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['process_image'])) {
    $image_data = $_POST['image_data'];
    $no_rkm_medis = $_POST['no_rkm_medis'];
    
    // Remove the data:image/png;base64, part
    $image_data = str_replace('data:image/png;base64,', '', $image_data);
    $image_data = str_replace(' ', '+', $image_data);
    $image_data = base64_decode($image_data);
    
    $uploadDir = '../uploads/ekg/';
    if (!file_exists($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }
    
    $fileName = 'ekg_' . $no_rkm_medis . '_' . time() . '.png';
    $targetPath = $uploadDir . $fileName;
    
    if (file_put_contents($targetPath, $image_data)) {
        echo json_encode(['success' => true, 'filename' => $fileName]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Gagal menyimpan gambar']);
    }
    exit;
}

// Handle form submission for editing EKG result
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_edit'])) {
    $edit_id = $_POST['edit_id'];
    $no_rkm_medis = $_POST['no_rkm_medis'] ?? '';
    $tanggal_periksa = $_POST['tanggal_periksa'] ?? '';
    $heart_rhythm = $_POST['heart_rhythm'] ?? '';
    $hr = $_POST['hr'] ?? 0;
    $p_wave = $_POST['p_wave'] ?? '';
    $pr_interval = $_POST['pr_interval'] ?? '';
    $qrs_wave = $_POST['qrs_wave'] ?? '';
    $conclusion = $_POST['conclusion'] ?? '';
    $dokter_pemeriksa = $_POST['dokter_pemeriksa'] ?? '';
    
    // Handle file upload if a new file is provided
    $foto_ekg = $_POST['existing_foto'] ?? '';
    if (isset($_FILES['foto_ekg']) && $_FILES['foto_ekg']['error'] == UPLOAD_ERR_OK) {
        $uploadDir = '../uploads/ekg/';
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        
        // Delete old file if exists
        if (!empty($foto_ekg)) {
            $old_file_path = $uploadDir . $foto_ekg;
            if (file_exists($old_file_path)) {
                unlink($old_file_path);
            }
        }
        
        $fileExt = pathinfo($_FILES['foto_ekg']['name'], PATHINFO_EXTENSION);
        $fileName = 'ekg_' . $no_rkm_medis . '_' . time() . '.' . strtolower($fileExt);
        $targetPath = $uploadDir . $fileName;
        
        if (move_uploaded_file($_FILES['foto_ekg']['tmp_name'], $targetPath)) {
            $foto_ekg = $fileName;
        }
    }
    
    try {
        // Update ekg record
        $stmt = $koneksi->prepare("UPDATE ekg 
            SET no_rkm_medis = ?, 
                tanggal_periksa = ?, 
                heart_rhythm = ?, 
                hr = ?, 
                p_wave = ?, 
                pr_interval = ?, 
                qrs_wave = ?, 
                conclusion = ?, 
                foto_ekg = ?,
                dokter_pemeriksa = ?
            WHERE id = ?");
        
        $stmt->bind_param('sssissssssi', 
            $no_rkm_medis, 
            $tanggal_periksa,
            $heart_rhythm,
            $hr,
            $p_wave,
            $pr_interval,
            $qrs_wave,
            $conclusion,
            $foto_ekg,
            $dokter_pemeriksa,
            $edit_id
        );
        
        if ($stmt->execute()) {
            $_SESSION['success_message'] = 'Hasil EKG berhasil diperbarui';
            $_SESSION['show_results_tab'] = true;
            header("Location: ".$_SERVER['PHP_SELF']);
            exit;
        } else {
            throw new Exception("Error updating result: " . $stmt->error);
        }
    } catch (Exception $e) {
        $notif = '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
    }
}

// Handle form submission for EKG results
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_hasil'])) {
    $no_rkm_medis = $_POST['no_rkm_medis'] ?? '';
    $nama_pasien = $_POST['nama_pasien'] ?? '';
    $tanggal_periksa = $_POST['tanggal_periksa'] ?? date('Y-m-d');
    $heart_rhythm = $_POST['heart_rhythm'] ?? '';
    $hr = $_POST['hr'] ?? 0;
    $p_wave = $_POST['p_wave'] ?? '';
    $pr_interval = $_POST['pr_interval'] ?? '';
    $qrs_wave = $_POST['qrs_wave'] ?? '';
    $conclusion = $_POST['conclusion'] ?? '';
    $dokter_pemeriksa = $_POST['dokter_pemeriksa'] ?? '';
    $processed_image = $_POST['processed_image'] ?? '';
    
    // Handle file upload
    $foto_ekg = '';
    if (!empty($processed_image)) {
        // Process the base64 image data
        $uploadDir = '../uploads/ekg/';
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        
        // Remove the data:image/png;base64, part
        $image_data = str_replace('data:image/png;base64,', '', $processed_image);
        $image_data = str_replace(' ', '+', $image_data);
        $image_data = base64_decode($image_data);
        
        $fileName = 'ekg_' . $no_rkm_medis . '_' . time() . '.png';
        $targetPath = $uploadDir . $fileName;
        
        if (file_put_contents($targetPath, $image_data)) {
            $foto_ekg = $fileName;
        }
    } elseif (isset($_FILES['foto_ekg']) && $_FILES['foto_ekg']['error'] == UPLOAD_ERR_OK) {
        $uploadDir = '../uploads/ekg/';
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        
        $fileExt = pathinfo($_FILES['foto_ekg']['name'], PATHINFO_EXTENSION);
        $fileName = 'ekg_' . $no_rkm_medis . '_' . time() . '.' . strtolower($fileExt);
        $targetPath = $uploadDir . $fileName;
        
        if (move_uploaded_file($_FILES['foto_ekg']['tmp_name'], $targetPath)) {
            $foto_ekg = $fileName;
        }
    }
    
    try {
        // Insert into ekg table
        $stmt = $koneksi->prepare("INSERT INTO ekg 
            (no_rkm_medis, registrasi_mcu_id, tanggal_periksa, 
             heart_rhythm, hr, p_wave, pr_interval, qrs_wave, conclusion, foto_ekg, dokter_pemeriksa) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        
        // Get registrasi_mcu_id
        $registrasi_mcu_id = 0;
        $res = $koneksi->query("SELECT id FROM registrasi_mcu WHERE no_rkm_medis = '$no_rkm_medis' ORDER BY tanggal DESC LIMIT 1");
        if ($res && $res->num_rows > 0) {
            $row = $res->fetch_assoc();
            $registrasi_mcu_id = $row['id'];
        }
        
        $stmt->bind_param('sisssssssss', 
            $no_rkm_medis, 
            $registrasi_mcu_id,
            $tanggal_periksa,
            $heart_rhythm,
            $hr,
            $p_wave,
            $pr_interval,
            $qrs_wave,
            $conclusion,
            $foto_ekg,
            $dokter_pemeriksa
        );
        
        if ($stmt->execute()) {
            $_SESSION['success_message'] = 'Hasil EKG berhasil disimpan';
            $_SESSION['show_results_tab'] = true;
            header("Location: ".$_SERVER['PHP_SELF']);
            exit;
        } else {
            throw new Exception("Error saving result: " . $stmt->error);
        }
    } catch (Exception $e) {
        $notif = '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
    }
}

// Display success message if exists
if (isset($_SESSION['success_message'])) {
    $notif = '<div class="alert alert-success">'.$_SESSION['success_message'].'</div>';
    unset($_SESSION['success_message']);
}

// Get all EKG results for display
 $hasil_ekg = [];
try {
    $result = $koneksi->query("SELECT e.*, p.nm_pasien, p.no_ktp, d.nama as nama_dokter,
                              IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
                              FROM ekg e
                              JOIN pasien p ON e.no_rkm_medis = p.no_rkm_medis
                              JOIN registrasi_mcu rm ON e.registrasi_mcu_id = rm.id
                              LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
                              LEFT JOIN dokter d ON e.dokter_pemeriksa = d.nik
                              ORDER BY e.tanggal_periksa DESC");
    if ($result) {
        $hasil_ekg = $result->fetch_all(MYSQLI_ASSOC);
    }
} catch (Exception $e) {
    $notif .= '<div class="alert alert-danger">Error fetching results: ' . $e->getMessage() . '</div>';
}

// Get patients who need EKG examination
 $pasien_list = [];
try {
    $result = $koneksi->query("
        SELECT DISTINCT r.id as registrasi_id, r.no_rkm_medis, p.nm_pasien, p.no_ktp,
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan,
        r.paket_id, r.tindakan_ids, r.tanggal
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE (
            r.paket_id IN (
                SELECT DISTINCT pd.paket_id 
                FROM paket_detail pd
                JOIN tindakan t ON pd.tindakan_id = t.id
                WHERE t.nama_tindakan LIKE '%EKG%' OR t.nama_tindakan LIKE '%Elektrokardiogram%'
            )
            OR
            EXISTS (
                SELECT 1 FROM tindakan t
                WHERE FIND_IN_SET(t.id, r.tindakan_ids)
                AND (t.nama_tindakan LIKE '%EKG%' OR t.nama_tindakan LIKE '%Elektrokardiogram%')
            )
        )
        AND NOT EXISTS (
            SELECT 1 FROM ekg e
            WHERE e.no_rkm_medis = r.no_rkm_medis
            AND e.registrasi_mcu_id = r.id
        )
        ORDER BY r.tanggal DESC
    ");
    
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $pasien_list[] = $row;
        }
    }
} catch (Exception $e) {
    $notif .= '<div class="alert alert-danger">Error fetching patient data: ' . $e->getMessage() . '</div>';
}

// Get list of doctors
 $dokter_list = [];
try {
    $result = $koneksi->query("SELECT nik, nama FROM dokter ORDER BY nama");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $dokter_list[] = $row;
        }
    }
} catch (Exception $e) {
    $notif .= '<div class="alert alert-danger">Error fetching doctor data: ' . $e->getMessage() . '</div>';
}

// Parameter filter
 $tanggal_mulai = $_GET['tanggal_mulai'] ?? date('Y-m-d', strtotime('-1 week'));
 $tanggal_selesai = $_GET['tanggal_selesai'] ?? date('Y-m-d');
 $perusahaan_filter = $_GET['perusahaan'] ?? '';
 $nama_filter = $_GET['nama'] ?? '';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($title) ?></title>
    <link href="../assets/sb-admin-2/vendor/fontawesome-free/css/all.min.css" rel="stylesheet">
    <link href="../assets/sb-admin-2/css/sb-admin-2.min.css" rel="stylesheet">
    <link href="../assets/sb-admin-2/vendor/datatables/dataTables.bootstrap4.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.5.12/cropper.min.css" rel="stylesheet">
    <style>
        .table-responsive { overflow-x: auto; }
        .company-column { max-width: 150px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .preview-image {
            max-width: 200px;
            max-height: 200px;
            margin-top: 10px;
            display: none;
        }
        .action-buttons .btn {
            margin-right: 5px;
        }
        .action-buttons .btn:last-child {
            margin-right: 0;
        }
        .status-badge {
            font-size: 0.8rem;
            padding: 0.35em 0.65em;
        }
        tr.has-ekg {
            background-color: #f8f9fa;
            opacity: 0.7;
        }
        tr.has-ekg td {
            color: #6c757d;
        }
        .disabled-radio {
            cursor: not-allowed;
        }
        
        /* Image Editor Styles */
        .image-editor-container {
            display: none;
            margin-top: 15px;
            border: 1px solid #ddd;
            border-radius: 5px;
            padding: 15px;
            background: #f8f9fa;
        }
        .editor-toolbar {
            margin-bottom: 15px;
            text-align: center;
        }
        .editor-toolbar .btn {
            margin: 0 5px;
        }
        .canvas-container {
            max-width: 100%;
            text-align: center;
            margin-bottom: 15px;
        }
        #imageCanvas {
            max-width: 100%;
            max-height: 400px;
            border: 1px solid #ddd;
        }
        .editor-actions {
            text-align: center;
            margin-top: 15px;
        }
        /* Remove circular crop styles */
        .cropper-view-box,
        .cropper-face {
            border-radius: 0;
        }
        .cropper-modal {
            background: #000;
        }
    </style>
</head>
<body id="page-top">
    <div id="wrapper">
        <?php include 'sidebar.php'; ?>
        <div id="content-wrapper" class="d-flex flex-column">
            <div id="content">
                <?php include 'navbar.php'; ?>
                <div class="container-fluid">
                    <h1 class="h3 mb-4 text-gray-800">Input Hasil Elektrokardiogram (EKG)</h1>
                    <?= $notif ?>

                    <ul class="nav nav-tabs mb-4" id="myTab" role="tablist">
                        <li class="nav-item">
                            <a class="nav-link <?= !isset($_SESSION['show_results_tab']) ? 'active' : '' ?>" id="input-tab" data-toggle="tab" href="#input" role="tab">
                                <i class="fas fa-edit mr-1"></i> Form Input
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= isset($_SESSION['show_results_tab']) ? 'active' : '' ?>" id="hasil-tab" data-toggle="tab" href="#hasil" role="tab">
                                <i class="fas fa-list mr-1"></i> Hasil
                            </a>
                        </li>
                    </ul>

                    <div class="tab-content" id="myTabContent">
                        <div class="tab-pane fade <?= !isset($_SESSION['show_results_tab']) ? 'show active' : '' ?>" id="input" role="tabpanel">
                            <div class="card shadow mb-4">
                                <div class="card-header py-3">
                                    <h6 class="m-0 font-weight-bold text-primary">
                                        <i class="fas fa-filter mr-1"></i> Filter Pencarian Pasien
                                    </h6>
                                </div>
                                <div class="card-body">
                                    <form method="get" class="form-inline">
                                        <div class="form-group mr-3 mb-2">
                                            <label for="tanggal_mulai" class="mr-2">Dari:</label>
                                            <input type="date" name="tanggal_mulai" class="form-control" value="<?= htmlspecialchars($tanggal_mulai) ?>">
                                        </div>
                                        <div class="form-group mr-3 mb-2">
                                            <label for="tanggal_selesai" class="mr-2">Sampai:</label>
                                            <input type="date" name="tanggal_selesai" class="form-control" value="<?= htmlspecialchars($tanggal_selesai) ?>">
                                        </div>
                                        <div class="form-group mr-3 mb-2">
                                            <label for="perusahaan" class="mr-2">Perusahaan:</label>
                                            <input type="text" name="perusahaan" class="form-control" value="<?= htmlspecialchars($perusahaan_filter) ?>">
                                        </div>
                                        <div class="form-group mr-3 mb-2">
                                            <label for="nama" class="mr-2">Nama:</label>
                                            <input type="text" name="nama" class="form-control" value="<?= htmlspecialchars($nama_filter) ?>">
                                        </div>
                                        <button type="submit" class="btn btn-primary mb-2">
                                            <i class="fas fa-search mr-1"></i> Cari
                                        </button>
                                    </form>
                                </div>
                            </div>

                            <form method="post" enctype="multipart/form-data" id="ekgForm">
                                <div class="card shadow mb-4">
                                    <div class="card-header py-3">
                                        <h6 class="m-0 font-weight-bold text-primary">
                                            <i class="fas fa-user mr-1"></i> Pilih Pasien
                                        </h6>
                                    </div>
                                    <div class="card-body">
                                        <?php if (empty($pasien_list)): ?>
                                            <div class="alert alert-success">Tidak ada pasien yang membutuhkan input hasil EKG</div>
                                        <?php else: ?>
                                            <div class="table-responsive">
                                                <table class="table table-bordered">
                                                    <thead>
                                                        <tr>
                                                            <th>Pilih</th>
                                                            <th>No. RM</th>
                                                            <th>Nama Pasien</th>
                                                            <th>No. KTP</th>
                                                            <th>Perusahaan</th>
                                                            <th>Tanggal Daftar</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <?php foreach ($pasien_list as $p): ?>
                                                        <tr>
                                                            <td class="text-center">
                                                                <input type="radio" name="no_rkm_medis" value="<?= $p['no_rkm_medis'] ?>" required
                                                                    data-nama="<?= htmlspecialchars($p['nm_pasien']) ?>"
                                                                    data-perusahaan="<?= htmlspecialchars($p['perusahaan']) ?>">
                                                            </td>
                                                            <td><?= htmlspecialchars($p['no_rkm_medis']) ?></td>
                                                            <td><?= htmlspecialchars($p['nm_pasien']) ?></td>
                                                            <td><?= htmlspecialchars($p['no_ktp']) ?></td>
                                                            <td class="company-column"><?= htmlspecialchars($p['perusahaan'] ?? '-') ?></td>
                                                            <td><?= !empty($p['tanggal']) ? date('d-m-Y', strtotime($p['tanggal'])) : 'N/A' ?></td>
                                                        </tr>
                                                        <?php endforeach; ?>
                                                    </tbody>
                                                </table>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <?php if (!empty($pasien_list)): ?>
                                <div class="card shadow mb-4">
                                    <div class="card-header py-3">
                                        <h6 class="m-0 font-weight-bold text-primary">
                                            <i class="fas fa-heartbeat mr-1"></i> Form EKG
                                        </h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="form-row">
                                            <div class="col-md-4 mb-3">
                                                <label>No. Rekam Medis</label>
                                                <input type="text" class="form-control" id="selected_no_rkm_medis" readonly>
                                                <input type="hidden" name="no_rkm_medis" id="no_rkm_medis">
                                            </div>
                                            <div class="col-md-4 mb-3">
                                                <label>Nama Pasien</label>
                                                <input type="text" class="form-control" id="nama_pasien" name="nama_pasien" readonly>
                                            </div>
                                            <div class="col-md-4 mb-3">
                                                <label>Perusahaan</label>
                                                <input type="text" class="form-control" id="perusahaan" readonly>
                                            </div>
                                        </div>

                                        <div class="form-row">
                                            <div class="col-md-6 mb-3">
                                                <label>Tanggal Pemeriksaan</label>
                                                <input type="date" name="tanggal_periksa" class="form-control" value="<?= date('Y-m-d') ?>" required>
                                            </div>
                                            <div class="col-md-6 mb-3">
                                                <label>Dokter Pemeriksa</label>
                                                <select name="dokter_pemeriksa" class="form-control" required>
                                                    <option value="">-- Pilih Dokter --</option>
                                                    <?php foreach ($dokter_list as $dokter): ?>
                                                        <option value="<?= htmlspecialchars($dokter['nik']) ?>"><?= htmlspecialchars($dokter['nama']) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                        </div>

                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>Heart Rhythm</label>
                                                    <input type="text" name="heart_rhythm" class="form-control" placeholder="Masukkan heart rhythm" required>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>Heart Rate (HR)</label>
                                                    <div class="input-group">
                                                        <input type="number" name="hr" class="form-control" placeholder="Masukkan heart rate" required>
                                                        <div class="input-group-append">
                                                            <span class="input-group-text">bpm</span>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>P Wave</label>
                                                    <input type="text" name="p_wave" class="form-control" placeholder="Masukkan P wave" required>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>PR Interval</label>
                                                    <input type="text" name="pr_interval" class="form-control" placeholder="Masukkan PR interval" required>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>QRS Wave</label>
                                                    <input type="text" name="qrs_wave" class="form-control" placeholder="Masukkan QRS wave" required>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>Conclusion</label>
                                                    <input type="text" name="conclusion" class="form-control" placeholder="Masukkan conclusion" required>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="form-group">
                                            <label>Foto Hasil EKG</label>
                                            <div class="custom-file">
                                                <input type="file" class="custom-file-input" id="foto_ekg" name="foto_ekg" accept="image/*">
                                                <label class="custom-file-label" for="foto_ekg">Pilih file...</label>
                                            </div>
                                            <img id="preview" class="preview-image" src="#" alt="Preview Gambar">
                                            <small class="form-text text-muted">Format: JPG/PNG, maksimal 2MB</small>
                                            
                                            <!-- Image Editor -->
                                            <div class="image-editor-container" id="imageEditor">
                                                <div class="editor-toolbar">
                                                    <button type="button" class="btn btn-sm btn-outline-primary" id="rotateLeft">
                                                        <i class="fas fa-undo"></i> Rotasi Kiri
                                                    </button>
                                                    <button type="button" class="btn btn-sm btn-outline-primary" id="rotateRight">
                                                        <i class="fas fa-redo"></i> Rotasi Kanan
                                                    </button>
                                                    <button type="button" class="btn btn-sm btn-outline-success" id="cropBtn">
                                                        <i class="fas fa-crop"></i> Crop
                                                    </button>
                                                    <button type="button" class="btn btn-sm btn-outline-warning" id="resetBtn">
                                                        <i class="fas fa-sync"></i> Reset
                                                    </button>
                                                    <button type="button" class="btn btn-sm btn-outline-danger" id="cancelEdit">
                                                        <i class="fas fa-times"></i> Batal
                                                    </button>
                                                </div>
                                                <div class="canvas-container">
                                                    <img id="editImage" style="max-width: 100%; max-height: 400px;">
                                                </div>
                                                <div class="editor-actions">
                                                    <button type="button" class="btn btn-success" id="saveEdit">
                                                        <i class="fas fa-check"></i> Simpan Perubahan
                                                    </button>
                                                </div>
                                            </div>
                                        </div>

                                        <input type="hidden" name="processed_image" id="processed_image">

                                        <div class="d-flex justify-content-between">
                                            <button type="submit" name="submit_hasil" class="btn btn-primary">
                                                <i class="fas fa-save mr-1"></i> Simpan
                                            </button>
                                            <button type="reset" class="btn btn-outline-secondary">
                                                <i class="fas fa-undo mr-1"></i> Reset
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </form>
                        </div>

                        <div class="tab-pane fade <?= isset($_SESSION['show_results_tab']) ? 'show active' : '' ?>" id="hasil" role="tabpanel">
                            <div class="card shadow mb-4">
                                <div class="card-header py-3 d-flex justify-content-between align-items-center">
                                    <h6 class="m-0 font-weight-bold text-primary">Data Hasil EKG</h6>
                                    <div>
                                        <a href="input_ekg.php" class="btn btn-sm btn-primary">
                                            <i class="fas fa-plus mr-1"></i> Baru
                                        </a>
                                        <button id="refreshBtn" class="btn btn-sm btn-success">
                                            <i class="fas fa-sync-alt mr-1"></i> Refresh
                                        </button>
                                    </div>
                                </div>
                                <div class="card-body">
                                    <div class="table-responsive">
                                        <table class="table table-bordered" id="dataTable">
                                            <thead>
                                                <tr>
                                                    <th>No</th>
                                                    <th>Tgl. Periksa</th>
                                                    <th>No. RM</th>
                                                    <th>Nama Pasien</th>
                                                    <th>No. KTP</th>
                                                    <th>Perusahaan</th>
                                                    <th>Dokter Pemeriksa</th>
                                                    <th>Foto</th>
                                                    <th>Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($hasil_ekg as $i => $row): ?>
                                                <tr>
                                                    <td><?= $i+1 ?></td>
                                                    <td><?= date('d-m-Y', strtotime($row['tanggal_periksa'])) ?></td>
                                                    <td><?= htmlspecialchars($row['no_rkm_medis']) ?></td>
                                                    <td><?= htmlspecialchars($row['nm_pasien']) ?></td>
                                                    <td><?= htmlspecialchars($row['no_ktp']) ?></td>
                                                    <td class="company-column"><?= htmlspecialchars($row['perusahaan'] ?? '-') ?></td>
                                                    <td><?= htmlspecialchars($row['nama_dokter'] ?? '-') ?></td>
                                                    <td class="text-center">
                                                        <?php if (!empty($row['foto_ekg'])): ?>
                                                            <button class="btn btn-sm btn-info btn-view-image" data-image="<?= htmlspecialchars($row['foto_ekg']) ?>">
                                                                <i class="fas fa-image"></i> Lihat
                                                            </button>
                                                        <?php else: ?>
                                                            <span class="text-muted">Tidak ada</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="text-center action-buttons">
                                                        <button class="btn btn-sm btn-info btn-detail" data-id="<?= $row['id'] ?>">
                                                            <i class="fas fa-eye"></i>
                                                        </button>
                                                        <button class="btn btn-sm btn-warning btn-edit" data-id="<?= $row['id'] ?>">
                                                            <i class="fas fa-edit"></i>
                                                        </button>
                                                        <button class="btn btn-sm btn-danger btn-delete" data-id="<?= $row['id'] ?>" data-nama="<?= htmlspecialchars($row['nm_pasien']) ?>">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                        <a href="cetak_ekg.php?registrasi_mcu_id=<?= $row['registrasi_mcu_id'] ?>" target="_blank" class="btn btn-sm btn-success">
                                                            <i class="fas fa-print"></i>
                                                        </a>
                                                    </td>
                                                </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php include 'footer.php'; ?>
        </div>
    </div>

    <!-- Detail Modal -->
    <div class="modal fade" id="detailModal" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Detail EKG</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body" id="modalContent">
                    <div class="text-center py-4">
                        <i class="fas fa-spinner fa-spin fa-2x"></i>
                        <p>Memuat data...</p>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Modal -->
    <div class="modal fade" id="editModal" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Hasil EKG</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <form method="post" enctype="multipart/form-data" id="editForm">
                    <div class="modal-body" id="editModalContent">
                        <div class="text-center py-4">
                            <i class="fas fa-spinner fa-spin fa-2x"></i>
                            <p>Memuat data...</p>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button>
                        <button type="submit" name="submit_edit" class="btn btn-primary">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div class="modal fade" id="deleteModal" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Konfirmasi Hapus</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <p>Apakah Anda yakin ingin menghapus hasil EKG untuk pasien <span id="deletePatientName" class="font-weight-bold"></span>?</p>
                    <p class="text-danger">Tindakan ini tidak dapat dibatalkan!</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button>
                    <a id="deleteConfirmBtn" href="#" class="btn btn-danger">Hapus</a>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Image -->
    <div class="modal fade" id="imageModal" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Foto Hasil EKG</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body text-center">
                    <img id="modalImage" src="" class="img-fluid" alt="Foto EKG">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    <script src="../assets/sb-admin-2/vendor/jquery/jquery.min.js"></script>
    <script src="../assets/sb-admin-2/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/sb-admin-2/js/sb-admin-2.min.js"></script>
    <script src="../assets/sb-admin-2/vendor/datatables/jquery.dataTables.min.js"></script>
    <script src="../assets/sb-admin-2/vendor/datatables/dataTables.bootstrap4.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.5.12/cropper.min.js"></script>
    <script>
    $(document).ready(function() {
        // Initialize DataTable
        $('#dataTable').DataTable({
            "language": {
                "url": "//cdn.datatables.net/plug-ins/1.10.20/i18n/Indonesian.json"
            }
        });

        // Refresh button
        $('#refreshBtn').click(function() {
            location.reload();
        });

        // Auto-fill patient data when selected
        $('input[name="no_rkm_medis"]').change(function() {
            var selectedRadio = $('input[name="no_rkm_medis"]:checked');
            if (selectedRadio.length > 0) {
                var noRkmMedis = selectedRadio.val();
                var namaPasien = selectedRadio.data('nama');
                var perusahaan = selectedRadio.data('perusahaan');
                
                $('#selected_no_rkm_medis').val(noRkmMedis);
                $('#no_rkm_medis').val(noRkmMedis);
                $('#nama_pasien').val(namaPasien);
                $('#perusahaan').val(perusahaan);
            }
        });

        // Image editor variables
        let currentImage = null;
        let cropper = null;
        let rotation = 0;

        // Image preview and editor handler
        $(document).on('change', '#foto_ekg', function() {
            if (this.files && this.files[0]) {
                var reader = new FileReader();
                
                reader.onload = function(e) {
                    $('#preview').attr('src', e.target.result).show();
                    $('.custom-file-label').text($('#foto_ekg')[0].files[0].name);
                    
                    // Show image editor
                    $('#imageEditor').show();
                    loadImageToEditor(e.target.result);
                }
                
                reader.readAsDataURL(this.files[0]);
            }
        });

        // Load image to editor
        function loadImageToEditor(imageSrc) {
            // Destroy existing cropper
            if (cropper) {
                cropper.destroy();
            }
            
            // Reset rotation
            rotation = 0;
            
            // Set image source
            $('#editImage').attr('src', imageSrc);
            
            // Initialize cropper with rectangular crop
            cropper = new Cropper(document.getElementById('editImage'), {
                aspectRatio: NaN, // Free aspect ratio
                viewMode: 1,
                guides: true,
                background: true,
                autoCropArea: 0.8,
                responsive: true,
                checkCrossOrigin: false,
                rotatable: true
            });
        }

        // Rotate left
        $('#rotateLeft').click(function() {
            if (cropper) {
                cropper.rotate(-90);
            }
        });

        // Rotate right
        $('#rotateRight').click(function() {
            if (cropper) {
                cropper.rotate(90);
            }
        });

        // Crop functionality
        $('#cropBtn').click(function() {
            if (cropper) {
                // Get cropped canvas
                const croppedCanvas = cropper.getCroppedCanvas();
                
                // Replace the image with cropped version
                cropper.replace(croppedCanvas.toDataURL());
            }
        });

        // Reset image
        $('#resetBtn').click(function() {
            if (cropper) {
                cropper.reset();
                rotation = 0;
            }
        });

        // Cancel editing
        $('#cancelEdit').click(function() {
            $('#imageEditor').hide();
            $('#preview').hide();
            $('#foto_ekg').val('');
            $('.custom-file-label').text('Pilih file...');
            $('#processed_image').val('');
            
            if (cropper) {
                cropper.destroy();
                cropper = null;
            }
        });

        // Save edited image
        $('#saveEdit').click(function() {
            if (cropper) {
                // Get the cropped canvas data as base64
                const croppedCanvas = cropper.getCroppedCanvas();
                const imageData = croppedCanvas.toDataURL('image/png');
                
                // Set the processed image data to hidden input
                $('#processed_image').val(imageData);
                
                // Update preview
                $('#preview').attr('src', imageData).show();
                
                // Hide editor
                $('#imageEditor').hide();
                
                // Show success message
                alert('Gambar berhasil diproses! Gambar yang diedit akan disimpan.');
            }
        });

        // Detail button handler
        $(document).on('click', '.btn-detail', function() {
            var id = $(this).data('id');
            $('#detailModal').modal('show');
            
            $.ajax({
                url: 'detail_ekg.php',
                type: 'GET',
                data: {id: id},
                success: function(response) {
                    $('#modalContent').html(response);
                },
                error: function() {
                    $('#modalContent').html('<div class="alert alert-danger">Gagal memuat data</div>');
                }
            });
        });

        // Edit button handler
        $(document).on('click', '.btn-edit', function() {
            var id = $(this).data('id');
            $('#editModal').modal('show');
            
            $.ajax({
                url: 'edit_ekg.php',
                type: 'GET',
                data: {id: id},
                success: function(response) {
                    $('#editModalContent').html(response);
                    
                    // Initialize file input preview for edit form
                    $('#edit_foto_ekg').change(function() {
                        if (this.files && this.files[0]) {
                            var reader = new FileReader();
                            
                            reader.onload = function(e) {
                                $('#edit_preview').attr('src', e.target.result).show();
                                $('.custom-file-label', '#editForm').text($('#edit_foto_ekg')[0].files[0].name);
                            }
                            
                            reader.readAsDataURL(this.files[0]);
                        }
                    });
                },
                error: function() {
                    $('#editModalContent').html('<div class="alert alert-danger">Gagal memuat data untuk diedit</div>');
                }
            });
        });

        // Delete button handler
        $(document).on('click', '.btn-delete', function() {
            var id = $(this).data('id');
            var nama = $(this).data('nama');
            
            $('#deletePatientName').text(nama);
            $('#deleteConfirmBtn').attr('href', '?delete_id=' + id);
            $('#deleteModal').modal('show');
        });

        // View image handler
        $(document).on('click', '.btn-view-image', function() {
            var imageName = $(this).data('image');
            $('#modalImage').attr('src', '../uploads/ekg/' + imageName);
            $('#imageModal').modal('show');
        });

        // Custom file input label
        $('.custom-file-input').on('change', function() {
            let fileName = $(this).val().split('\\').pop();
            $(this).next('.custom-file-label').addClass("selected").html(fileName);
        });

        // Check if we should show results tab after redirect
        <?php if (isset($_SESSION['show_results_tab'])): ?>
            // Remove the flag
            <?php unset($_SESSION['show_results_tab']); ?>
        <?php endif; ?>
    });
    </script>
</body>
</html>
