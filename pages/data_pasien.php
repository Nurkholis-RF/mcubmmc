<?php
// =============================================================================
// DATA PASIEN - SISTEM MCU
// =============================================================================
// 1. INISIALISASI & KEAMANAN
// =============================================================================

// Setting keamanan dasar session
ini_set('session.cookie_httponly', 1); // Mencegah XSS
ini_set('session.use_only_cookies', 1); // Hanya gunakan cookies

// Start session
session_start();

// Cek login dan role
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// Ambil data admin
$admin_data = $_SESSION['user'];
$admin_nama = $admin_data['nama'] ?? 'Administrator';
// 2. KONEKSI DATABASE
// =============================================================================

include '../conf/koneksi.php';

// Verify database connection
if ($koneksi->connect_error) {
    die("Database Error: " . $koneksi->connect_error);
}

// Upload configuration
$upload_dir = __DIR__ . '/../uploads/pasien/';

// Create directory if it doesn't exist
if (!file_exists($upload_dir)) {
    mkdir($upload_dir, 0755, true);
}

// =============================================================================
// 3. FUNGSI PEMBANTU
// =============================================================================

function getNextRM($koneksi) {
    $result = $koneksi->query("SELECT MAX(CAST(no_rkm_medis AS UNSIGNED)) AS last_rm FROM pasien");
    if ($row = $result->fetch_assoc()) {
        return str_pad($row['last_rm'] + 1, 6, "0", STR_PAD_LEFT);
    }
    return '000001';
}

// =============================================================================
// 4. INISIALISASI VARIABEL
// =============================================================================

$new_rm = getNextRM($koneksi);

// Get company data
$perusahaan_list = [];
$query_perusahaan = $koneksi->query("SELECT kode_perusahaan, nama_perusahaan FROM perusahaan ORDER BY nama_perusahaan");
while ($row = $query_perusahaan->fetch_assoc()) {
    $perusahaan_list[] = $row;
}

// Initialize notification variables
$sukses_simpan = false;
$error_msg = '';

if (isset($_SESSION['sukses'])) {
    $sukses_simpan = true;
    unset($_SESSION['sukses']);
}

if (isset($_SESSION['error'])) {
    $error_msg = $_SESSION['error'];
    unset($_SESSION['error']);
}

// Check if editing
$is_edit = isset($_GET['edit']);
$edit_data = null;
$edit_id = '';

if ($is_edit) {
    $edit_id = $_GET['edit'];
    $stmt = $koneksi->prepare("SELECT p.*, pr.nama_perusahaan FROM pasien p LEFT JOIN perusahaan pr ON p.perusahaan_pasien = pr.kode_perusahaan WHERE p.no_rkm_medis = ?");
    $stmt->bind_param("s", $edit_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $edit_data = $result->fetch_assoc();
}

// Delete process
if (isset($_GET['hapus'])) {
    $hapus_id = $_GET['hapus'];
    
    // Get photo filename before deleting
    $stmt = $koneksi->prepare("SELECT foto_pasien FROM pasien WHERE no_rkm_medis = ?");
    $stmt->bind_param("s", $hapus_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    
    // Delete from database
    $stmt = $koneksi->prepare("DELETE FROM pasien WHERE no_rkm_medis = ?");
    $stmt->bind_param("s", $hapus_id);
    
    if ($stmt->execute()) {
        // Delete photo file if exists
        if (!empty($row['foto_pasien']) && file_exists($upload_dir . $row['foto_pasien'])) {
            unlink($upload_dir . $row['foto_pasien']);
        }
        $_SESSION['sukses'] = true;
    } else {
        $_SESSION['error'] = "Gagal menghapus data pasien";
    }
    header("Location: data_pasien.php");
    exit;
}

// =============================================================================
// 5. PAGINATION
// =============================================================================

$results_per_page = 25;
$search = isset($_GET['search']) ? trim($_GET['search']) : '';

// Query untuk menghitung total data
$count_query = "SELECT COUNT(*) AS total FROM pasien p
                LEFT JOIN perusahaan pr ON p.perusahaan_pasien = pr.kode_perusahaan
                WHERE p.no_rkm_medis LIKE ? OR p.nm_pasien LIKE ? OR p.no_ktp LIKE ? OR pr.nama_perusahaan LIKE ?";
$stmt_count = $koneksi->prepare($count_query);
$search_param = "%$search%";
$stmt_count->bind_param("ssss", $search_param, $search_param, $search_param, $search_param);
$stmt_count->execute();
$total_result = $stmt_count->get_result();
$total_rows = $total_result->fetch_assoc()['total'];
$total_pages = ceil($total_rows / $results_per_page);

// Dapatkan halaman saat ini
if (isset($_GET['page']) && is_numeric($_GET['page'])) {
    $current_page = (int)$_GET['page'];
} else {
    $current_page = 1;
}

// Hitung offset
$offset = ($current_page - 1) * $results_per_page;

// Query utama dengan LIMIT dan OFFSET
$query_pasien = "SELECT p.*, pr.nama_perusahaan 
                FROM pasien p
                LEFT JOIN perusahaan pr ON p.perusahaan_pasien = pr.kode_perusahaan
                WHERE p.no_rkm_medis LIKE ? OR p.nm_pasien LIKE ? OR p.no_ktp LIKE ? OR pr.nama_perusahaan LIKE ?
                ORDER BY p.no_rkm_medis DESC
                LIMIT ? OFFSET ?";

$stmt_pasien = $koneksi->prepare($query_pasien);
$stmt_pasien->bind_param("ssssii", $search_param, $search_param, $search_param, $search_param, $results_per_page, $offset);
$stmt_pasien->execute();
$result = $stmt_pasien->get_result();

// =============================================================================
// 6. PROSES POST (SAVE/UPDATE)
// =============================================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate required fields
    $required = ['no_rkm_medis', 'nm_pasien', 'no_ktp', 'jk', 'tmp_lahir', 'tgl_lahir', 'stts_nikah', 'agama', 'no_tlp', 'alamat', 'kelurahanpj', 'kecamatanpj', 'kabupatenpj'];
    
    foreach ($required as $field) {
        if (empty($_POST[$field])) {
            $error_msg = "Field " . ucfirst(str_replace('_', ' ', $field)) . " harus diisi";
            $_SESSION['error'] = $error_msg;
            header("Location: data_pasien.php" . ($is_edit ? "?edit=" . $_POST['no_rkm_medis'] : ""));
            exit;
        }
    }
    
    try {
        // Assign POST data
        $no_rkm_medis = trim($_POST['no_rkm_medis']);
        $nm_pasien = trim($_POST['nm_pasien']);
        $no_ktp = trim($_POST['no_ktp']);
        $jk = $_POST['jk'];
        $tmp_lahir = trim($_POST['tmp_lahir'] ?? '');
        $tgl_lahir = $_POST['tgl_lahir'] ?? '';
        $nm_ibu = trim($_POST['nm_ibu'] ?? '-');
        $alamat = trim($_POST['alamat'] ?? '');
        $kelurahanpj = trim($_POST['kelurahanpj'] ?? '-');
        $kecamatanpj = trim($_POST['kecamatanpj'] ?? '-');
        $kabupatenpj = trim($_POST['kabupatenpj'] ?? '-');
        $gol_darah = $_POST['gol_darah'] ?? '-';
        $pekerjaan = trim($_POST['pekerjaan'] ?? '-');
        $stts_nikah = $_POST['stts_nikah'] ?? 'BELUM MENIKAH';
        $agama = trim($_POST['agama'] ?? '');
        $no_tlp = trim($_POST['no_tlp'] ?? '');
        $pnd = $_POST['pnd'] ?? '-';
        $perusahaan_pasien = $_POST['perusahaan_pasien'] ?? '-';
        $email = trim($_POST['email'] ?? '-');
        $nip = trim($_POST['nip'] ?? '-');
        
        // Calculate age
        $umur = 0;
        if (!empty($tgl_lahir)) {
            try {
                $today = new DateTime();
                $birthdate = new DateTime($tgl_lahir);
                $umur = $birthdate->diff($today)->y;
            } catch (Exception $e) {
                $umur = 0;
            }
        }
        
        // Process photo
        $foto_name = $edit_data['foto_pasien'] ?? '';
        $foto_changed = false;
        
        // Check for webcam photo
        if (!empty($_POST['foto_data']) && strpos($_POST['foto_data'], 'data:image/jpeg;base64') === 0) {
            $foto_name = 'pasien_' . $no_rkm_medis . '_' . time() . '.jpg';
            $base64_str = str_replace('data:image/jpeg;base64,', '', $_POST['foto_data']);
            $foto_data = base64_decode($base64_str);
            
            if ($foto_data !== false) {
                file_put_contents($upload_dir . $foto_name, $foto_data);
                $foto_changed = true;
            }
        } 
        // Check for uploaded file
        elseif (!empty($_FILES['fileInput']['tmp_name']) && $_FILES['fileInput']['error'] === UPLOAD_ERR_OK) {
            $file_tmp = $_FILES['fileInput']['tmp_name'];
            $file_name = $_FILES['fileInput']['name'];
            $extension = pathinfo($file_name, PATHINFO_EXTENSION);
            $foto_name = 'pasien_' . $no_rkm_medis . '_' . time() . '.' . $extension;
            
            if (move_uploaded_file($file_tmp, $upload_dir . $foto_name)) {
                $foto_changed = true;
            }
        }
        
        // Start transaction
        $koneksi->begin_transaction();
        
        if ($is_edit) {
            // UPDATE QUERY
            $query = "UPDATE pasien SET 
                nm_pasien=?, no_ktp=?, jk=?, tmp_lahir=?, tgl_lahir=?, nm_ibu=?, 
                alamat=?, kelurahanpj=?, kecamatanpj=?, kabupatenpj=?, gol_darah=?, 
                pekerjaan=?, stts_nikah=?, agama=?, no_tlp=?, umur=?, pnd=?, 
                perusahaan_pasien=?, email=?, nip=?, foto_pasien=? 
                WHERE no_rkm_medis=?";
            
            $stmt = $koneksi->prepare($query);
            
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $koneksi->error);
            }
            
            $bind_result = $stmt->bind_param("ssssssssssssssssssssss", 
                $nm_pasien, $no_ktp, $jk, $tmp_lahir, $tgl_lahir, $nm_ibu, 
                $alamat, $kelurahanpj, $kecamatanpj, $kabupatenpj, $gol_darah, 
                $pekerjaan, $stts_nikah, $agama, $no_tlp, $umur, $pnd, 
                $perusahaan_pasien, $email, $nip, $foto_name,
                $no_rkm_medis);
                
            if (!$bind_result) {
                throw new Exception("Bind failed: " . $stmt->error);
            }
            
        } else {
            // INSERT QUERY
            $query = "INSERT INTO pasien (
                no_rkm_medis, nm_pasien, no_ktp, jk, tmp_lahir, tgl_lahir, nm_ibu, 
                alamat, kelurahanpj, kecamatanpj, kabupatenpj, gol_darah, pekerjaan, 
                stts_nikah, agama, no_tlp, umur, pnd, perusahaan_pasien, email, nip, foto_pasien,
                keluarga, namakeluarga, kd_pj, tgl_daftar) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

            $stmt = $koneksi->prepare($query);
            
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $koneksi->error);
            }

            $default_values = [
                'keluarga' => 'DIRI SENDIRI',
                'namakeluarga' => '-',
                'kd_pj' => 'BPJ',
                'tgl_daftar' => date('Y-m-d')
            ];

            $bind_result = $stmt->bind_param("sssssssssssssssssssssssss", 
                $no_rkm_medis, $nm_pasien, $no_ktp, $jk, $tmp_lahir, $tgl_lahir, $nm_ibu, 
                $alamat, $kelurahanpj, $kecamatanpj, $kabupatenpj, $gol_darah, 
                $pekerjaan, $stts_nikah, $agama, $no_tlp, $umur, $pnd, 
                $perusahaan_pasien, $email, $nip, $foto_name,
                $default_values['keluarga'], $default_values['namakeluarga'],
                $default_values['kd_pj'], $default_values['tgl_daftar']);
                
            if (!$bind_result) {
                throw new Exception("Bind failed: " . $stmt->error);
            }
        }
        
        // Execute query
        $success = $stmt->execute();
        
        if (!$success) {
            throw new Exception("Execute failed: " . $stmt->error);
        }

        $koneksi->commit();
        
        // Delete old photo if it was changed and exists
        if ($foto_changed && $is_edit && !empty($edit_data['foto_pasien'])) {
            $old_file = $upload_dir . $edit_data['foto_pasien'];
            if (file_exists($old_file) && $old_file != $upload_dir . $foto_name) {
                unlink($old_file);
            }
        }
        
        $_SESSION['sukses'] = true;
        
        // Clear edit mode if successful
        if ($is_edit) {
            header("Location: data_pasien.php?edit=" . $no_rkm_medis);
        } else {
            header("Location: data_pasien.php");
        }
        exit;
        
    } catch (Exception $e) {
        $koneksi->rollback();
        
        // Delete newly uploaded photo if error occurred
        if ($foto_changed && !empty($foto_name) && file_exists($upload_dir . $foto_name)) {
            unlink($upload_dir . $foto_name);
        }
        
        $_SESSION['error'] = "Terjadi kesalahan sistem: " . $e->getMessage();
        
        if ($is_edit) {
            header("Location: data_pasien.php?edit=" . ($_POST['no_rkm_medis'] ?? ''));
        } else {
            header("Location: data_pasien.php");
        }
        exit;
    }
}

// =============================================================================
// 7. INCLUDE KOMPONEN LAYOUT
// =============================================================================

// Include header dulu
include 'header.php';
?>

<?php
// Include sidebar
include 'sidebar.php';
?>

<!-- Content Wrapper -->
<div id="content-wrapper" class="d-flex flex-column">
    <!-- Main Content -->
    <div id="content">
        <?php
        // Include navbar
        include 'navbar.php';
        ?>
        
        <!-- Begin Page Content -->
        <div class="container-fluid">

            <!-- Page Heading -->
            <div class="d-sm-flex align-items-center justify-content-between mb-4">
                <h1 class="h3 mb-0 text-gray-800"><i class="fas fa-users mr-2"></i>Data Pasien</h1>
                <div>
                    <div class="text-muted small"><?php echo date('l, d F Y'); ?></div>
                    <a href="#" class="btn btn-info btn-sm mt-1" data-toggle="modal" data-target="#updateDatabaseModal">
                        <i class="fas fa-sync-alt mr-2"></i>Sinkronisasi Database
                    </a>
                </div>
            </div>

            <!-- Notifications -->
            <?php if ($error_msg): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-triangle mr-2"></i>
                    <?= htmlspecialchars($error_msg) ?>
                    <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
            <?php elseif ($sukses_simpan): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle mr-2"></i>
                    Data pasien berhasil disimpan.
                    <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
            <?php endif; ?>

            <!-- Statistics Cards -->
            <div class="row mb-4">
                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card border-left-primary shadow h-100 py-2">
                        <div class="card-body">
                            <div class="row no-gutters align-items-center">
                                <div class="col mr-2">
                                    <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Total Pasien</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800"><?= $total_rows ?></div>
                                </div>
                                <div class="col-auto">
                                    <i class="fas fa-users fa-2x text-gray-300"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card border-left-success shadow h-100 py-2">
                        <div class="card-body">
                            <div class="row no-gutters align-items-center">
                                <div class="col mr-2">
                                    <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Pasien Baru</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">
                                        <?php 
                                        $today = date('Y-m-d');
                                        $new_query = $koneksi->prepare("SELECT COUNT(*) as count FROM pasien WHERE DATE(tgl_daftar) = ?");
                                        $new_query->bind_param("s", $today);
                                        $new_query->execute();
                                        $new_result = $new_query->get_result();
                                        $new_count = $new_result->fetch_assoc()['count'];
                                        echo $new_count;
                                        ?>
                                    </div>
                                </div>
                                <div class="col-auto">
                                    <i class="fas fa-user-plus fa-2x text-gray-300"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card border-left-info shadow h-100 py-2">
                        <div class="card-body">
                            <div class="row no-gutters align-items-center">
                                <div class="col mr-2">
                                    <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Total Perusahaan</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800"><?= count($perusahaan_list) ?></div>
                                </div>
                                <div class="col-auto">
                                    <i class="fas fa-building fa-2x text-gray-300"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card border-left-warning shadow h-100 py-2">
                        <div class="card-body">
                            <div class="row no-gutters align-items-center">
                                <div class="col mr-2">
                                    <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Data Tersinkron</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">
                                        <?php 
                                        $sync_query = $koneksi->prepare("SELECT COUNT(*) as count FROM pasien WHERE foto_pasien IS NOT NULL AND foto_pasien != ''");
                                        $sync_query->execute();
                                        $sync_result = $sync_query->get_result();
                                        $sync_count = $sync_result->fetch_assoc()['count'];
                                        echo $sync_count;
                                        ?>
                                    </div>
                                </div>
                                <div class="col-auto">
                                    <i class="fas fa-check-circle fa-2x text-gray-300"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Navigation Tabs -->
            <ul class="nav nav-tabs mb-4" id="myTab" role="tablist">
                <li class="nav-item">
                    <a class="nav-link <?= $is_edit ? 'active' : '' ?>" id="input-tab" data-toggle="tab" href="#input" role="tab" aria-controls="input" aria-selected="<?= $is_edit ? 'true' : 'false' ?>">
                        <i class="fas fa-user-plus mr-2"></i>Edit Data Pasien
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= !$is_edit ? 'active' : '' ?>" id="list-tab" data-toggle="tab" href="#list" role="tab" aria-controls="list" aria-selected="<?= !$is_edit ? 'true' : 'false' ?>">
                        <i class="fas fa-list mr-2"></i>Pasien
                    </a>
                </li>
                <li class="nav-item ml-auto">
                    <!-- Menu Baru - Membuka Modal -->
                    <a href="#" class="nav-link btn-add-other-db" data-toggle="modal" data-target="#modalPasienBaru">
                        <i class="fas fa-plus-circle mr-2 text-white"></i>
                        <span class="text-white font-weight-bold">Baru</span>
                    </a>
                </li>
            </ul>

            <!-- Tab Content -->
            <div class="tab-content" id="myTabContent">
                <!-- Input Patient Tab -->
                <div class="tab-pane fade <?= $is_edit ? 'show active' : '' ?>" id="input" role="tabpanel" aria-labelledby="input-tab">
                    <!-- Search by NIK -->
                    <div class="card shadow mb-4">
                        <div class="card-header py-3 bg-primary text-white">
                            <h6 class="m-0 font-weight-bold"><i class="fas fa-search mr-2"></i>Pencarian Data Pasien</h6>
                        </div>
                        <div class="card-body">
                            <div class="form-group">
                                <label><i class="fas fa-id-card info-icon"></i>Cari Pasien Berdasarkan NIK</label>
                                <div class="input-group">
                                    <input type="text" id="search_nik" class="form-control" placeholder="Masukkan 16 digit NIK" maxlength="16">
                                    <div class="input-group-append">
                                        <button class="btn btn-primary" type="button" id="btn_search_nik">
                                            <i class="fas fa-search mr-2"></i>Cari
                                        </button>
                                    </div>
                                </div>
                                <small class="form-text text-muted">Masukkan NIK kemudian klik Enter atau Cari</small>
                            </div>
                            <div id="search_result" class="mt-3"></div>
                        </div>
                    </div>
                    
                    <!-- Patient Form -->
                    <form method="post" id="form_pasien" enctype="multipart/form-data">
                        <!-- Photo Section -->
                        <div class="card shadow mb-4">
                            <div class="card-header py-3 bg-primary text-white">
                                <h6 class="m-0 font-weight-bold"><i class="fas fa-camera mr-2"></i>Foto Pasien</h6>
                            </div>
                            <div class="card-body">
                                <!-- Tab untuk memilih sumber foto -->
                                <ul class="nav nav-tabs mb-3" id="photoTabs" role="tablist">
                                    <li class="nav-item">
                                        <a class="nav-link active" id="webcam-tab" data-toggle="tab" href="#webcam-panel" role="tab" aria-controls="webcam" aria-selected="true">
                                            <i class="fas fa-camera mr-1"></i> Kamera
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link" id="upload-tab" data-toggle="tab" href="#upload-panel" role="tab" aria-controls="upload" aria-selected="false">
                                            <i class="fas fa-upload mr-1"></i> Upload
                                        </a>
                                    </li>
                                </ul>
                                
                                <div class="tab-content" id="photoTabContent">
                                    <!-- Webcam Panel -->
                                    <div class="tab-pane fade show active" id="webcam-panel" role="tabpanel" aria-labelledby="webcam-tab">
                                        <div class="row">
                                            <div class="col-md-5">
                                                <div id="webcam-container" class="text-center">
                                                    <div class="webcam-wrapper" style="border: 2px dashed #ddd; border-radius: 5px; padding: 10px;">
                                                        <!-- Webcam video -->
                                                        <video id="webcam" autoplay playsinline style="display:none; width:100%; border-radius: 4px;"></video>
                                                        
                                                        <!-- Canvas for capturing -->
                                                        <canvas id="canvas" style="display:none;"></canvas>
                                                        
                                                        <!-- Photo preview -->
                                                        <div id="photoPreview" style="width: 100%; height: 200px; overflow: hidden; margin-bottom: 10px;">
                                                            <?php if ($is_edit && !empty($edit_data['foto_pasien'])): ?>
                                                                <img src="../uploads/pasien/<?= htmlspecialchars($edit_data['foto_pasien']) ?>" 
                                                                     class="img-fluid" style="width: 100%; height: 100%; object-fit: cover;">
                                                            <?php else: ?>
                                                                <div class="d-flex align-items-center justify-content-center h-100 bg-light">
                                                                    <div class="text-center">
                                                                        <i class="fas fa-user-circle fa-4x text-muted mb-2"></i>
                                                                        <p class="small text-muted mb-0">Belum ada foto</p>
                                                                    </div>
                                                                </div>
                                                            <?php endif; ?>
                                                        </div>
                                                        
                                                        <!-- Webcam controls -->
                                                        <div class="btn-group btn-group-sm" role="group" style="width: 100%;">
                                                            <button type="button" id="startCamera" class="btn btn-primary">
                                                                <i class="fas fa-camera mr-1"></i> Buka Kamera
                                                            </button>
                                                            <button type="button" id="switchCamera" class="btn btn-info" disabled>
                                                                <i class="fas fa-sync-alt mr-1"></i> Ganti Kamera
                                                            </button>
                                                            <button type="button" id="takeSnapshot" class="btn btn-success" disabled>
                                                                <i class="fas fa-camera-retro mr-1"></i> Ambil Foto
                                                            </button>
                                                            <button type="button" id="retakePhoto" class="btn btn-warning" style="display: none;">
                                                                <i class="fas fa-redo mr-1"></i> Ulangi
                                                            </button>
                                                        </div>
                                                    </div>
                                                </div>
                                                <input type="hidden" name="foto_data" id="foto_data">
                                                <small class="form-text text-muted">
                                                    <i class="fas fa-info-circle mr-1"></i>
                                                    Pastikan wajah pasien terlihat jelas dan pencahayaan cukup
                                                </small>
                                                <div id="cameraError" class="alert alert-danger mt-2" style="display: none;"></div>
                                            </div>
                                            <div class="col-md-7">
                                                <div class="alert alert-info">
                                                    <h6 class="alert-heading"><i class="fas fa-info-circle mr-2"></i>Panduan Pengambilan Foto Pasien</h6>
                                                    <ul class="mb-0 pl-3">
                                                        <li>Pastikan wajah pasien tampak dengan jelas.</li>
                                                        <li>Gunakan pencahayaan yang memadai dan merata.</li>
                                                        <li>Posisikan wajah pasien di bagian tengah frame.</li>
                                                        <li>Hindari penggunaan aksesori seperti topi atau kacamata hitam.</li>
                                                        <li>Pastikan tidak ada bagian wajah pasien yang tertutup atau terhalang.</li>
                                                    </ul>
                                                </div>
                                                <div class="alert alert-warning">
                                                    <h6 class="alert-heading"><i class="fas fa-exclamation-triangle mr-2"></i>Catatan Teknis</h6>
                                                    <ul class="mb-0 pl-3">
                                                        <li>Webcam hanya bekerja di HTTPS atau localhost</li>
                                                        <li>Izinkan akses kamera ketika browser meminta</li>
                                                        <li>Jika webcam gagal, gunakan tab Upload</li>
                                                    </ul>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <!-- Upload Panel -->
                                    <div class="tab-pane fade" id="upload-panel" role="tabpanel" aria-labelledby="upload-tab">
                                        <div class="row">
                                            <div class="col-md-5">
                                                <div class="upload-container text-center">
                                                    <div class="upload-wrapper" style="border: 2px dashed #ddd; border-radius: 5px; padding: 10px;">
                                                        <!-- Upload preview -->
                                                        <div id="uploadPreview" style="width: 100%; height: 200px; overflow: hidden; margin-bottom: 10px;">
                                                            <?php if ($is_edit && !empty($edit_data['foto_pasien'])): ?>
                                                                <img src="../uploads/pasien/<?= htmlspecialchars($edit_data['foto_pasien']) ?>" 
                                                                     class="img-fluid" style="width: 100%; height: 100%; object-fit: cover;">
                                                            <?php else: ?>
                                                                <div class="d-flex align-items-center justify-content-center h-100 bg-light">
                                                                    <div class="text-center">
                                                                        <i class="fas fa-cloud-upload-alt fa-4x text-muted mb-2"></i>
                                                                        <p class="small text-muted mb-0">Klik untuk memilih foto</p>
                                                                    </div>
                                                                </div>
                                                            <?php endif; ?>
                                                        </div>
                                                        
                                                        <!-- File input and controls -->
                                                        <input type="file" id="fileInput" name="fileInput" accept="image/*" style="display: none;">
                                                        <div class="btn-group btn-group-sm" role="group" style="width: 100%;">
                                                            <button type="button" id="selectFile" class="btn btn-primary">
                                                                <i class="fas fa-folder-open mr-1"></i> Pilih File
                                                            </button>
                                                            <button type="button" id="clearUpload" class="btn btn-warning" style="display: none;">
                                                                <i class="fas fa-trash mr-1"></i> Hapus
                                                            </button>
                                                        </div>
                                                    </div>
                                                </div>
                                                <small class="form-text text-muted">
                                                    <i class="fas fa-info-circle mr-1"></i>
                                                    Format yang didukung: JPG, JPEG, PNG. Maksimal 2MB.
                                                </small>
                                            </div>
                                            <div class="col-md-7">
                                                <div class="alert alert-info">
                                                    <h6 class="alert-heading"><i class="fas fa-info-circle mr-2"></i>Panduan Upload Foto Pasien</h6>
                                                    <ul class="mb-0 pl-3">
                                                        <li>Pilih foto yang sudah ada di perangkat Anda.</li>
                                                        <li>Pastikan foto menampilkan wajah pasien dengan jelas.</li>
                                                        <li>Format yang disarankan adalah JPG atau PNG.</li>
                                                        <li>Ukuran file maksimal adalah 2MB.</li>
                                                        <li>Foto akan di-resize secara otomatis jika terlalu besar.</li>
                                                    </ul>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Patient Information -->
                        <div class="card shadow mb-4">
                            <div class="card-header py-3 bg-primary text-white">
                                <h6 class="m-0 font-weight-bold"><i class="fas fa-user mr-2"></i>Informasi Pasien</h6>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label><i class="fas fa-id-badge info-icon"></i>No. RM <span class="text-danger">*</span></label>
                                            <div class="input-group">
                                                <div class="input-group-prepend">
                                                    <select id="rm_mode" class="form-control" style="width: 80px;">
                                                        <option value="auto">Auto</option>
                                                        <option value="manual" <?= $is_edit ? 'selected' : '' ?>>Manual</option>
                                                    </select>
                                                </div>
                                                <input type="text" name="no_rkm_medis" id="no_rkm_medis" 
                                                       class="form-control" 
                                                       value="<?= htmlspecialchars($edit_data['no_rkm_medis'] ?? $new_rm) ?>" 
                                                       <?= !$is_edit ? 'readonly' : '' ?> 
                                                       pattern="\d{6}" 
                                                       title="No RM harus 6 digit angka" required>
                                            </div>
                                            <small class="form-text text-muted">Format: 6 digit angka</small>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label><i class="fas fa-user info-icon"></i>Nama Lengkap <span class="text-danger">*</span></label>
                                            <input type="text" name="nm_pasien" id="nm_pasien" class="form-control" placeholder="Nama lengkap pasien" value="<?= htmlspecialchars($edit_data['nm_pasien'] ?? '') ?>" required>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label><i class="fas fa-id-card info-icon"></i>Nomor KTP <span class="text-danger">*</span></label>
                                            <input type="text" name="no_ktp" id="no_ktp" class="form-control" placeholder="16 digit angka" maxlength="16" pattern="\d{16}" value="<?= htmlspecialchars($edit_data['no_ktp'] ?? '') ?>" required>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label><i class="fas fa-venus-mars info-icon"></i>Jenis Kelamin <span class="text-danger">*</span></label>
                                            <select name="jk" id="jk" class="form-control" required>
                                                <option value="">Pilih</option>
                                                <option value="L" <?= isset($edit_data['jk']) && $edit_data['jk'] == 'L' ? 'selected' : '' ?>>Laki-laki</option>
                                                <option value="P" <?= isset($edit_data['jk']) && $edit_data['jk'] == 'P' ? 'selected' : '' ?>>Perempuan</option>
                                            </select>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label><i class="fas fa-map-marker-alt info-icon"></i>Tempat Lahir <span class="text-danger">*</span></label>
                                            <input type="text" name="tmp_lahir" id="tmp_lahir" class="form-control" placeholder="Kota kelahiran" value="<?= htmlspecialchars($edit_data['tmp_lahir'] ?? '') ?>" required>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label><i class="fas fa-calendar-alt info-icon"></i>Tanggal Lahir <span class="text-danger">*</span></label>
                                            <input type="date" name="tgl_lahir" id="tgl_lahir" class="form-control" value="<?= htmlspecialchars($edit_data['tgl_lahir'] ?? '') ?>" required>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label><i class="fas fa-birthday-cake info-icon"></i>Umur <span class="text-danger">*</span></label>
                                            <input type="number" name="umur" id="umur" class="form-control" placeholder="Otomatis" value="<?= htmlspecialchars($edit_data['umur'] ?? '') ?>" readonly required>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label><i class="fas fa-tint info-icon"></i>Golongan Darah</label>
                                            <select name="gol_darah" id="gol_darah" class="form-control">
                                                <option value="-" <?= (!isset($edit_data['gol_darah']) || $edit_data['gol_darah'] == '-') ? 'selected' : '' ?>>-</option>
                                                <?php foreach (['A', 'B', 'O', 'AB'] as $g) {
                                                    $selected = (isset($edit_data['gol_darah']) && $edit_data['gol_darah'] === $g) ? 'selected' : '';
                                                    echo "<option value='$g' $selected>$g</option>";
                                                } ?>
                                            </select>
                                        </div>
                                    </div>
                                    
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label><i class="fas fa-heart info-icon"></i>Status Pernikahan <span class="text-danger">*</span></label>
                                            <select name="stts_nikah" id="stts_nikah" class="form-control" required>
                                                <option value="">Pilih</option>
                                                <?php
                                                $status_list = ['BELUM MENIKAH', 'MENIKAH', 'JANDA', 'DUDHA'];
                                                foreach ($status_list as $s) {
                                                    $selected = (isset($edit_data['stts_nikah']) && $edit_data['stts_nikah'] === $s) ? 'selected' : '';
                                                    echo "<option value='$s' $selected>$s</option>";
                                                }
                                                ?>
                                            </select>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label><i class="fas fa-pray info-icon"></i>Agama <span class="text-danger">*</span></label>
                                            <input type="text" name="agama" id="agama" class="form-control" placeholder="Agama" value="<?= htmlspecialchars($edit_data['agama'] ?? '') ?>" required>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label><i class="fas fa-graduation-cap info-icon"></i>Pendidikan</label>
                                            <select name="pnd" id="pnd" class="form-control">
                                                <option value="-" <?= (!isset($edit_data['pnd']) || $edit_data['pnd'] == '-') ? 'selected' : '' ?>>-</option>
                                                <?php
                                                $pnds = ['SD','SMP','SMA','D1','D2','D3','S1','S2','S3'];
                                                foreach ($pnds as $p) {
                                                    $selected = (isset($edit_data['pnd']) && $edit_data['pnd'] === $p) ? 'selected' : '';
                                                    echo "<option value='$p' $selected>$p</option>";
                                                }
                                                ?>
                                            </select>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label><i class="fas fa-female info-icon"></i>Nama Ibu Kandung</label>
                                            <input type="text" name="nm_ibu" id="nm_ibu" class="form-control" placeholder="Nama ibu kandung" value="<?= htmlspecialchars($edit_data['nm_ibu'] ?? '-') ?>">
                                        </div>
                                        
                                        <div class="form-group">
                                            <label><i class="fas fa-briefcase info-icon"></i>Pekerjaan</label>
                                            <input type="text" name="pekerjaan" id="pekerjaan" class="form-control" placeholder="Pekerjaan saat ini" value="<?= htmlspecialchars($edit_data['pekerjaan'] ?? '-') ?>">
                                        </div>
                                        
                                        <div class="form-group">
                                            <label><i class="fas fa-phone info-icon"></i>Nomor Telepon <span class="text-danger">*</span></label>
                                            <input type="text" name="no_tlp" id="no_tlp" class="form-control" placeholder="08xxxxxxxxxx" value="<?= htmlspecialchars($edit_data['no_tlp'] ?? '') ?>" required>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label><i class="fas fa-envelope info-icon"></i>Email</label>
                                            <input type="email" name="email" id="email" class="form-control" placeholder="email@example.com" value="<?= htmlspecialchars($edit_data['email'] ?? '-') ?>">
                                        </div>
                                        
                                        <div class="form-group">
                                            <label><i class="fas fa-id-badge info-icon"></i>NIP</label>
                                            <input type="text" name="nip" id="nip" class="form-control" placeholder="NIP (jika pegawai)" value="<?= htmlspecialchars($edit_data['nip'] ?? '-') ?>">
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Contact Information -->
                        <div class="card shadow mb-4">
                            <div class="card-header py-3 bg-primary text-white">
                                <h6 class="m-0 font-weight-bold"><i class="fas fa-address-card mr-2"></i>Informasi Kontak</h6>
                            </div>
                            <div class="card-body">
                                <div class="form-group">
                                    <label><i class="fas fa-map-marked-alt info-icon"></i>Alamat <span class="text-danger">*</span></label>
                                    <textarea name="alamat" id="alamat" class="form-control" placeholder="Alamat lengkap" rows="2" required><?= htmlspecialchars($edit_data['alamat'] ?? '') ?></textarea>
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label><i class="fas fa-landmark info-icon"></i>Kelurahan <span class="text-danger">*</span></label>
                                            <input type="text" name="kelurahanpj" id="kelurahanpj" class="form-control" placeholder="Kelurahan" value="<?= htmlspecialchars($edit_data['kelurahanpj'] ?? '') ?>" required>
                                        </div>
                                    </div>
                                    
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label><i class="fas fa-landmark info-icon"></i>Kecamatan <span class="text-danger">*</span></label>
                                            <input type="text" name="kecamatanpj" id="kecamatanpj" class="form-control" placeholder="Kecamatan" value="<?= htmlspecialchars($edit_data['kecamatanpj'] ?? '') ?>" required>
                                        </div>
                                    </div>
                                    
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label><i class="fas fa-city info-icon"></i>Kabupaten <span class="text-danger">*</span></label>
                                            <input type="text" name="kabupatenpj" id="kabupatenpj" class="form-control" placeholder="Kabupaten" value="<?= htmlspecialchars($edit_data['kabupatenpj'] ?? '') ?>" required>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Employment Information -->
                        <div class="card shadow mb-4">
                            <div class="card-header py-3 bg-primary text-white">
                                <h6 class="m-0 font-weight-bold"><i class="fas fa-briefcase mr-2"></i>Informasi Pekerjaan</h6>
                            </div>
                            <div class="card-body">
                                <div class="form-group">
                                    <label><i class="fas fa-building info-icon"></i>Perusahaan</label>
                                    <select name="perusahaan_pasien" id="perusahaan_pasien" class="form-control">
                                        <option value="-">-</option>
                                        <?php foreach ($perusahaan_list as $perusahaan): ?>
                                            <option value="<?= htmlspecialchars($perusahaan['kode_perusahaan']) ?>"
                                                <?= (isset($edit_data['perusahaan_pasien']) && $edit_data['perusahaan_pasien'] == $perusahaan['kode_perusahaan']) ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($perusahaan['nama_perusahaan']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <small class="form-text text-muted">Jika perusahaan belum tersedia, tambahkan terlebih dahulu sebelum melanjutkan</small>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Form Actions -->
                        <div class="card shadow">
                            <div class="card-body text-right">
                                <button type="submit" class="btn btn-success">
                                    <i class="fas fa-save mr-2"></i><?= $is_edit ? 'Update Data' : 'Simpan Data' ?>
                                </button>
                                <?php if ($is_edit): ?>
                                    <a href="data_pasien.php" class="btn btn-secondary ml-2">
                                        <i class="fas fa-times mr-2"></i>Batal
                                    </a>
                                <?php endif; ?>
                                <button type="reset" class="btn btn-warning ml-2">
                                    <i class="fas fa-undo mr-2"></i>Reset Form
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
                
                <!-- Patient List Tab -->
                <div class="tab-pane fade <?= !$is_edit ? 'show active' : '' ?>" id="list" role="tabpanel" aria-labelledby="list-tab">
                    <!-- Search Box -->
                    <div class="card shadow mb-4">
                        <div class="card-header py-3 bg-primary text-white">
                            <h6 class="m-0 font-weight-bold"><i class="fas fa-list mr-2"></i>Data Pasien</h6>
                        </div>
                        <div class="card-body">
                            <form method="get" action="" class="form-inline mb-3">
                                <div class="input-group w-100">
                                    <input type="text" name="search" class="form-control" 
                                           placeholder="Cari berdasarkan NIK/No RM/Nama/Perusahaan..." 
                                           value="<?= htmlspecialchars($_GET['search'] ?? '') ?>">
                                    <div class="input-group-append">
                                        <button class="btn btn-primary" type="submit">
                                            <i class="fas fa-search mr-2"></i>Cari
                                        </button>
                                        <?php if (!empty($search)): ?>
                                            <a href="data_pasien.php" class="btn btn-secondary">
                                                <i class="fas fa-times mr-2"></i>Clear
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </form>
                            
                            <!-- Patient Table -->
                            <div class="table-responsive">
                                <table class="table table-bordered table-hover">
                                    <thead class="bg-light">
                                        <tr>
                                            <th>No. RM</th>
                                            <th>Nama Pasien</th>
                                            <th>Foto</th>
                                            <th>NIK</th>
                                            <th>Perusahaan</th>
                                            <th>JK</th>
                                            <th>Telepon</th>
                                            <th>Alamat</th>
                                            <th>Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if ($result->num_rows > 0): ?>
                                            <?php while ($row = $result->fetch_assoc()): ?>
                                                <tr>
                                                    <td>
                                                        <span class="badge badge-primary">
                                                            <?= htmlspecialchars($row['no_rkm_medis']) ?>
                                                        </span>
                                                    </td>
                                                    <td>
                                                        <strong><?= htmlspecialchars($row['nm_pasien']) ?></strong>
                                                    </td>
                                                    <td class="text-center">
                                                        <?php if (!empty($row['foto_pasien'])): ?>
                                                            <img src="../uploads/pasien/<?= htmlspecialchars($row['foto_pasien']) ?>" 
                                                                 class="photo-thumbnail rounded"
                                                                 onclick="showFullPhoto('../uploads/pasien/<?= htmlspecialchars($row['foto_pasien']) ?>')"
                                                                 style="width: 50px; height: 50px; object-fit: cover; cursor: pointer;">
                                                        <?php else: ?>
                                                            <i class="fas fa-user-circle fa-2x text-muted"></i>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td><?= htmlspecialchars($row['no_ktp']) ?></td>
                                                    <td><?= htmlspecialchars($row['nama_perusahaan'] ?? '-') ?></td>
                                                    <td>
                                                        <?php if ($row['jk'] == 'L'): ?>
                                                            <span class="badge badge-info">L</span>
                                                        <?php else: ?>
                                                            <span class="badge badge-warning">P</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td><?= htmlspecialchars($row['no_tlp']) ?></td>
                                                    <td><?= htmlspecialchars(substr($row['alamat'], 0, 30)) ?>...</td>
                                                    <td>
                                                        <a href="data_pasien.php?edit=<?= $row['no_rkm_medis'] ?>" class="btn btn-sm btn-primary" title="Edit">
                                                            <i class="fas fa-edit"></i>
                                                        </a>
                                                        <a href="data_pasien.php?hapus=<?= $row['no_rkm_medis'] ?>" 
                                                           onclick="return confirm('Apakah Anda yakin ingin menghapus data pasien ini?')" 
                                                           class="btn btn-sm btn-danger" title="Hapus">
                                                            <i class="fas fa-trash"></i>
                                                        </a>
                                                    </td>
                                                </tr>
                                            <?php endwhile; ?>
                                        <?php else: ?>
                                            <tr>
                                                <td colspan="9" class="text-center py-4">
                                                    <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                                                    <p class="text-muted">Tidak ada data pasien ditemukan</p>
                                                    <?php if (!empty($search)): ?>
                                                        <a href="data_pasien.php" class="btn btn-primary mt-2">
                                                            <i class="fas fa-times mr-2"></i>Hapus Pencarian
                                                        </a>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                            
                            <!-- Pagination -->
                            <?php if ($total_pages > 1): ?>
                                <div class="row">
                                    <div class="col-sm-12 col-md-7">
                                        <nav aria-label="Page navigation">
                                            <ul class="pagination pagination-sm">
                                                <!-- Previous Button -->
                                                <?php if ($current_page > 1): ?>
                                                    <li class="page-item">
                                                        <a class="page-link" href="?search=<?= htmlspecialchars($search) ?>&page=<?= $current_page - 1 ?>" aria-label="Previous">
                                                            <i class="fas fa-chevron-left"></i>
                                                        </a>
                                                    </li>
                                                <?php else: ?>
                                                    <li class="page-item disabled">
                                                        <a class="page-link" href="#" aria-label="Previous">
                                                            <i class="fas fa-chevron-left"></i>
                                                        </a>
                                                    </li>
                                                <?php endif; ?>

                                                <!-- Page Numbers -->
                                                <?php
                                                $max_links = 5;
                                                $start_link = max(1, $current_page - floor($max_links / 2));
                                                $end_link = min($total_pages, $start_link + $max_links - 1);
                                                if ($end_link - $start_link < $max_links - 1) {
                                                    $start_link = max(1, $end_link - $max_links + 1);
                                                }
                                                
                                                // Tampilkan halaman pertama jika tidak ditampilkan
                                                if ($start_link > 1): ?>
                                                    <li class="page-item">
                                                        <a class="page-link" href="?search=<?= htmlspecialchars($search) ?>&page=1">1</a>
                                                    </li>
                                                    <?php if ($start_link > 2): ?>
                                                        <li class="page-item disabled">
                                                            <a class="page-link" href="#">...</a>
                                                        </li>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                                
                                                <?php for ($i = $start_link; $i <= $end_link; $i++): ?>
                                                    <li class="page-item <?= ($i == $current_page) ? 'active' : '' ?>">
                                                        <a class="page-link" href="?search=<?= htmlspecialchars($search) ?>&page=<?= $i ?>"><?= $i ?></a>
                                                    </li>
                                                <?php endfor; ?>
                                                
                                                <!-- Tampilkan halaman terakhir jika tidak ditampilkan -->
                                                <?php if ($end_link < $total_pages): ?>
                                                    <?php if ($end_link < $total_pages - 1): ?>
                                                        <li class="page-item disabled">
                                                            <a class="page-link" href="#">...</a>
                                                        </li>
                                                    <?php endif; ?>
                                                    <li class="page-item">
                                                        <a class="page-link" href="?search=<?= htmlspecialchars($search) ?>&page=<?= $total_pages ?>"><?= $total_pages ?></a>
                                                    </li>
                                                <?php endif; ?>

                                                <!-- Next Button -->
                                                <?php if ($current_page < $total_pages): ?>
                                                    <li class="page-item">
                                                        <a class="page-link" href="?search=<?= htmlspecialchars($search) ?>&page=<?= $current_page + 1 ?>" aria-label="Next">
                                                            <i class="fas fa-chevron-right"></i>
                                                        </a>
                                                    </li>
                                                <?php else: ?>
                                                    <li class="page-item disabled">
                                                        <a class="page-link" href="#" aria-label="Next">
                                                            <i class="fas fa-chevron-right"></i>
                                                        </a>
                                                    </li>
                                                <?php endif; ?>
                                            </ul>
                                        </nav>
                                    </div>
                                    <div class="col-sm-12 col-md-5">
                                        <div class="dataTables_info" role="status" aria-live="polite">
                                            Menampilkan <?= ($offset + 1) ?> hingga <?= min($offset + $results_per_page, $total_rows) ?> dari <?= $total_rows ?> data
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <!-- /.container-fluid -->

        <?php
        // Include footer
        include 'footer.php';
        ?>
    </div>
    <!-- End of Main Content -->
</div>
<!-- End of Content Wrapper -->

<!-- Modal Sinkronisasi Database -->
<div class="modal fade" id="updateDatabaseModal" tabindex="-1" role="dialog" aria-labelledby="updateDatabaseModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="updateDatabaseModalLabel">
                    <i class="fas fa-sync-alt mr-2"></i>Sinkronisasi Database Pasien
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div id="updateProgress" class="mb-3">
                    <p>Klik tombol di bawah untuk memulai sinkronisasi data pasien dari SIMRS ke MCU BMMC.</p>
                    <div class="progress mb-3" style="display: none;">
                        <div id="progressBar" class="progress-bar progress-bar-striped progress-bar-animated" role="progressbar" style="width: 0%">0%</div>
                    </div>
                    <div id="updateStatus" class="alert alert-info"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">
                    <i class="fas fa-times mr-2"></i>Tutup
                </button>
                <button type="button" class="btn btn-primary" id="startUpdate">
                    <i class="fas fa-sync-alt mr-2"></i>Mulai Sinkronisasi
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Tambah Pasien Baru - LANGSUNG INCLUDE (bukan AJAX) -->
<div class="modal fade" id="modalPasienBaru" tabindex="-1" role="dialog" aria-labelledby="modalPasienBaruLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header" style="background: linear-gradient(135deg, #28a745 0%, #20c997 100%); color: white;">
                <h5 class="modal-title" id="modalPasienBaruLabel">
                    <i class="fas fa-plus-circle mr-2"></i>
                    Form Pendaftaran Pasien Baru
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body" style="max-height: 70vh; overflow-y: auto; padding: 20px;">
                <?php 
                // Include file modal pasien baru (pastikan file ini hanya berisi form, tanpa html/head/body)
                if (file_exists('modal_pasien_baru.php')) {
                    include 'modal_pasien_baru.php';
                } else {
                    echo '<div class="alert alert-danger">
                            <i class="fas fa-exclamation-triangle mr-2"></i>
                            File form tidak ditemukan. Silakan hubungi administrator.
                          </div>';
                }
                ?>
            </div>
        </div>
    </div>
</div>

<!-- Modal Fullscreen Foto -->
<div class="modal fade" id="fotoModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title"><i class="fas fa-camera mr-2"></i>Foto Pasien</h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body text-center">
                <img id="modalFoto" src="" class="img-fluid rounded">
            </div>
        </div>
    </div>
</div>

<style>
/* Global Styles */
.card-header {
    font-weight: 600;
}

/* Tab Styling */
.nav-tabs .nav-link {
    border: 1px solid transparent;
    border-top-left-radius: 0.35rem;
    border-top-right-radius: 0.35rem;
    transition: all 0.3s;
    padding: 10px 20px;
}

.nav-tabs .nav-link:hover {
    border-color: #e3e6f0 #e3e6f0 #dee2e6;
}

.nav-tabs .nav-link.active {
    color: #4e73df;
    background-color: #fff;
    border-color: #dee2e6 #dee2e6 #fff;
    font-weight: 600;
}

/* Styling untuk tombol Baru */
.nav-tabs .nav-link.btn-add-other-db {
    border: 1px solid #4e73df;
    background-color: #4e73df;
    transition: all 0.3s;
    border-radius: 0.35rem;
    padding: 10px 20px;
    margin-left: 8px;
}

.nav-tabs .nav-link.btn-add-other-db:hover {
    background-color: #2e59d9;
    border-color: #2e59d9;
    transform: translateY(-1px);
    box-shadow: 0 2px 5px rgba(0,0,0,0.1);
}

/* Info Icon */
.info-icon {
    color: #4e73df;
    margin-right: 8px;
}

/* Table Styling */
.table-hover tbody tr:hover {
    background-color: rgba(78, 115, 223, 0.05);
}

.badge-rm {
    background-color: #4e73df;
    color: white;
    padding: 4px 8px;
    border-radius: 4px;
    font-weight: 600;
}

.photo-thumbnail {
    width: 50px;
    height: 50px;
    object-fit: cover;
    border-radius: 4px;
    cursor: pointer;
    transition: transform 0.3s;
}

.photo-thumbnail:hover {
    transform: scale(1.1);
}

/* Pagination */
.pagination {
    margin-bottom: 0;
}

.page-link {
    color: #4e73df;
    border: 1px solid #ddd;
    padding: 0.375rem 0.75rem;
}

.page-item.active .page-link {
    background-color: #4e73df;
    border-color: #4e73df;
}

.page-item.disabled .page-link {
    color: #6c757d;
}

.dataTables_info {
    padding-top: 0.5rem;
    color: #6c757d;
}

/* Webcam and Upload Styles */
.webcam-wrapper, .upload-wrapper {
    min-height: 250px;
    display: flex;
    flex-direction: column;
    justify-content: center;
}

#webcam {
    width: 100%;
    border-radius: 5px;
}

/* Form Section */
.form-section {
    margin-bottom: 20px;
    padding: 20px;
    background-color: #fff;
    border-radius: 0.35rem;
    border: 1px solid #e3e6f0;
}

.section-title {
    color: #4e73df;
    border-bottom: 2px solid #4e73df;
    padding-bottom: 10px;
    margin-bottom: 20px;
    font-weight: 600;
}

/* Modal form styling - mencegah konflik CSS */
.modal-body .form-group {
    margin-bottom: 1rem;
}

.modal-body .form-control,
.modal-body .form-select {
    border-radius: 0.35rem;
}
</style>

<script>
// Fungsi untuk menampilkan foto fullscreen
function showFullPhoto(photoUrl) {
    $('#modalFoto').attr('src', photoUrl);
    $('#fotoModal').modal('show');
}

$(document).ready(function() {
    // Auto close alert setelah 5 detik
    setTimeout(function() {
        $(".alert").alert('close');
    }, 5000);
    
    // Toggle input mode No RM
    $('#rm_mode').change(function() {
        const mode = $(this).val();
        const rmInput = $('#no_rkm_medis');
        
        if (mode === 'auto') {
            rmInput.prop('readonly', true);
            // Ambil nilai RM terakhir dan tambah 1
            $.get('get_last_rm.php', function(data) {
                rmInput.val(data.next_rm);
            });
        } else {
            rmInput.prop('readonly', false).focus();
        }
    });
    
    // Validasi format No RM
    $('#no_rkm_medis').on('blur', function() {
        const rmValue = $(this).val();
        if (!/^\d{6}$/.test(rmValue)) {
            alert('No RM harus 6 digit angka');
            $(this).focus();
        }
    });
    
    // Fungsi untuk menghitung umur dari tanggal lahir
    function hitungUmur(tanggalLahir) {
        if (!tanggalLahir) return '';
        
        const today = new Date();
        const birthDate = new Date(tanggalLahir);
        let age = today.getFullYear() - birthDate.getFullYear();
        const monthDiff = today.getMonth() - birthDate.getMonth();
        
        if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < birthDate.getDate())) {
            age--;
        }
        
        return age;
    }
    
    // Hitung umur saat tanggal lahir diubah
    $('#tgl_lahir').change(function() {
        const umur = hitungUmur($(this).val());
        if (umur !== '') {
            $('#umur').val(umur);
        }
    });
    
    // Event listener untuk tombol Enter pada input pencarian NIK
    $('#search_nik').on('keydown', function(event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            $('#btn_search_nik').click();
        }
    });
    
    // Search patient by NIK
    $('#btn_search_nik').click(function() {
        const nik = $('#search_nik').val().trim();
        const resultDiv = $('#search_result');
        
        if (!nik) {
            resultDiv.html('<div class="alert alert-warning">Silakan masukkan NIK yang akan dicari</div>');
            return;
        }
        
        if (!/^\d{16}$/.test(nik)) {
            resultDiv.html('<div class="alert alert-warning">NIK harus terdiri dari 16 digit angka</div>');
            return;
        }
        
        resultDiv.html('<div class="text-center"><i class="fas fa-spinner fa-spin"></i> Mencari data...</div>');
        
        // Send AJAX request to search patient
        $.ajax({
            url: 'search_pasien_by_nik.php',
            method: 'POST',
            data: { nik: nik },
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    // Fill form with found patient data
                    if (response.data.no_rkm_medis) {
                        $('#no_rkm_medis').val(response.data.no_rkm_medis);
                        $('#rm_mode').val('manual').trigger('change');
                    }
                    $('#nm_pasien').val(response.data.nm_pasien || '');
                    $('#no_ktp').val(response.data.no_ktp || '');
                    $('#jk').val(response.data.jk || 'L');
                    $('#tmp_lahir').val(response.data.tmp_lahir || '');
                    $('#tgl_lahir').val(response.data.tgl_lahir || '');
                    $('#nm_ibu').val(response.data.nm_ibu || '-');
                    $('#alamat').val(response.data.alamat || '');
                    $('#kelurahanpj').val(response.data.kelurahanpj || '');
                    $('#kecamatanpj').val(response.data.kecamatanpj || '');
                    $('#kabupatenpj').val(response.data.kabupatenpj || '');
                    $('#gol_darah').val(response.data.gol_darah || '-');
                    $('#pekerjaan').val(response.data.pekerjaan || '-');
                    $('#stts_nikah').val(response.data.stts_nikah || 'BELUM MENIKAH');
                    $('#agama').val(response.data.agama || '');
                    $('#no_tlp').val(response.data.no_tlp || '');
                    $('#pnd').val(response.data.pnd || '-');
                    $('#perusahaan_pasien').val(response.data.perusahaan_pasien || '-');
                    $('#email').val(response.data.email || '-');
                    $('#nip').val(response.data.nip || '-');
                    
                    // Calculate age from birth date if available
                    if (response.data.tgl_lahir) {
                        const umur = hitungUmur(response.data.tgl_lahir);
                        $('#umur').val(umur);
                    } else {
                        $('#umur').val(response.data.umur || '0');
                    }
                    
                    // Show photo if available
                    if (response.data.foto_pasien) {
                        $('#photoPreview').html('<img src="../uploads/pasien/' + response.data.foto_pasien + '" class="img-fluid" style="width: 100%; height: 100%; object-fit: cover;">');
                        $('#uploadPreview').html('<img src="../uploads/pasien/' + response.data.foto_pasien + '" class="img-fluid" style="width: 100%; height: 100%; object-fit: cover;">');
                    }
                    
                    // Change to edit mode
                    $('button[type="submit"]').text('Update');
                    
                    let source = response.source === 'sik' ? 'SIK Migas' : 'MCU BMMC';
                    resultDiv.html('<div class="alert alert-success">Data pasien ditemukan di database ' + source + '. Silakan perbarui data jika diperlukan.</div>');
                } else {
                    resultDiv.html('<div class="alert alert-info">' + (response.message || 'Pasien dengan NIK tersebut tidak ditemukan') + '</div>');
                }
            },
            error: function(xhr, status, error) {
                resultDiv.html('<div class="alert alert-danger">Terjadi kesalahan saat mencari pasien: ' + error + '</div>');
            }
        });
    });
    
    // Handle database update
    $('#startUpdate').click(function() {
        $('#updateStatus').html('<i class="fas fa-spinner fa-spin"></i> Memulai proses update...');
        $('.progress').show();
        $('#startUpdate').prop('disabled', true);

        $.ajax({
            url: 'update_database_pasien.php',
            method: 'POST',
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    $('#updateStatus').html('<div class="alert alert-success">' + response.message + '</div>');
                    $('#progressBar').css('width', '100%').text('100%');
                    setTimeout(function() {
                        $('#updateDatabaseModal').modal('hide');
                        location.reload();
                    }, 2000);
                } else {
                    $('#updateStatus').html('<div class="alert alert-danger">' + response.message + '</div>');
                    $('#startUpdate').prop('disabled', false);
                }
            },
            error: function(xhr, status, error) {
                $('#updateStatus').html('<div class="alert alert-danger">Terjadi kesalahan koneksi: ' + error + '</div>');
                $('#startUpdate').prop('disabled', false);
            }
        });
    });
    
    // Validate form before submit
    $('#form_pasien').submit(function() {
        if (!$('#umur').val()) {
            alert('Umur harus diisi. Pastikan tanggal lahir sudah diisi dengan benar.');
            return false;
        }
        
        const nik = $('#no_ktp').val();
        if (nik && !/^\d{16}$/.test(nik)) {
            alert('NIK harus terdiri dari 16 digit angka');
            $('#no_ktp').focus();
            return false;
        }
        
        return true;
    });

    // =============================================================================
    // WEBCAM FUNCTIONS
    // =============================================================================

    let stream = null;
    let currentPhoto = null;
    let currentFacingMode = 'user';

    // Fungsi untuk memulai kamera
    function startCamera(facingMode) {
        const $btn = $('#startCamera');
        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Membuka Kamera...');
        $('#takeSnapshot').prop('disabled', true);
        $('#switchCamera').prop('disabled', true);
        $('#retakePhoto').hide();
        
        // Stop any existing stream
        if (stream) {
            stream.getTracks().forEach(track => track.stop());
        }
        
        const constraints = {
            video: { 
                width: { ideal: 320 },
                height: { ideal: 240 },
                facingMode: facingMode 
            }, 
            audio: false 
        };
        
        navigator.mediaDevices.getUserMedia(constraints)
        .then(function(s) {
            stream = s;
            currentFacingMode = facingMode;
            const video = document.getElementById('webcam');
            video.srcObject = stream;
            video.style.display = 'block';
            $('#photoPreview').hide();
            $btn.prop('disabled', false).html('<i class="fas fa-stop"></i> Tutup Kamera');
            $('#takeSnapshot').prop('disabled', false);
            $('#switchCamera').prop('disabled', false);
            
            // Change button to stop camera
            $btn.off('click').click(function() {
                stopCamera();
            });
        })
        .catch(function(err) {
            console.error("Error accessing camera: ", err);
            
            // Jika kamera belakang tidak tersedia, coba kamera depan
            if (facingMode === 'environment') {
                startCamera('user');
            } else {
                alert('Tidak dapat mengakses kamera: ' + err.message);
                $btn.prop('disabled', false).html('<i class="fas fa-camera"></i> Buka Kamera');
                $('#startCamera').off('click').click(function() {
                    startCamera(currentFacingMode);
                });
            }
        });
    }

    // Fungsi untuk mengganti kamera
    $('#switchCamera').click(function() {
        const newFacingMode = currentFacingMode === 'user' ? 'environment' : 'user';
        startCamera(newFacingMode);
    });

    // Fungsi untuk menghentikan kamera
    function stopCamera() {
        if (stream) {
            stream.getTracks().forEach(track => track.stop());
            stream = null;
        }
        $('#webcam').hide();
        $('#startCamera').prop('disabled', false).html('<i class="fas fa-camera"></i> Buka Kamera');
        $('#takeSnapshot').prop('disabled', true);
        $('#switchCamera').prop('disabled', true);
        
        // Reset button to start camera
        $('#startCamera').off('click').click(function() {
            startCamera(currentFacingMode);
        });
    }

    // Event click untuk memulai kamera
    $('#startCamera').click(function() {
        startCamera(currentFacingMode);
    });

    // Take snapshot
    $('#takeSnapshot').click(function() {
        const video = document.getElementById('webcam');
        const canvas = document.getElementById('canvas');
        const context = canvas.getContext('2d');
        
        // Set canvas dimensions to match video but keep aspect ratio
        const aspectRatio = video.videoWidth / video.videoHeight;
        canvas.width = 320;
        canvas.height = 320 / aspectRatio;
        
        // Draw image from video to canvas
        context.drawImage(video, 0, 0, canvas.width, canvas.height);
        
        // Convert to base64 JPEG with 80% quality
        currentPhoto = canvas.toDataURL('image/jpeg', 0.8);
        $('#foto_data').val(currentPhoto);
        
        // Show preview
        $('#photoPreview').html('<img src="' + currentPhoto + '" class="img-fluid" style="width: 100%; height: 100%; object-fit: cover;">').show();
        
        // Stop camera
        stopCamera();
        
        // Show retake button
        $('#retakePhoto').show();
    });

    // Retake photo
    $('#retakePhoto').click(function() {
        $('#photoPreview').html('<div class="d-flex align-items-center justify-content-center h-100 bg-light">' +
                               '<div class="text-center">' +
                               '<i class="fas fa-user-circle fa-4x text-muted mb-2"></i>' +
                               '<p class="small text-muted mb-0">Belum ada foto</p>' +
                               '</div></div>');
        $('#foto_data').val('');
        currentPhoto = null;
        $(this).hide();
    });

    // =============================================================================
    // UPLOAD FILE FUNCTIONS
    // =============================================================================

    // Fungsi untuk upload file
    $('#selectFile').click(() => $('#fileInput').click());
    
    $('#fileInput').change(function(event) {
        const file = event.target.files[0];
        if (!file) return;
        
        // Validasi file
        if (!file.type.match('image.*')) {
            alert('Silakan pilih file gambar (JPG, JPEG, PNG)');
            return;
        }
        
        if (file.size > 2 * 1024 * 1024) {
            alert('Ukuran file maksimal 2MB');
            return;
        }
        
        const reader = new FileReader();
        reader.onload = function(e) {
            $('#uploadPreview').html(`<img src="${e.target.result}" class="img-fluid" style="width: 100%; height: 100%; object-fit: cover;">`);
            $('#clearUpload').show();
            
            // Konversi ke base64 untuk form submission
            const img = new Image();
            img.onload = function() {
                const canvas = document.createElement('canvas');
                const ctx = canvas.getContext('2d');
                
                // Resize jika terlalu besar
                let width = img.width;
                let height = img.height;
                const maxSize = 800;
                
                if (width > maxSize || height > maxSize) {
                    if (width > height) {
                        height = (height * maxSize) / width;
                        width = maxSize;
                    } else {
                        width = (width * maxSize) / height;
                        height = maxSize;
                    }
                }
                
                canvas.width = width;
                canvas.height = height;
                ctx.drawImage(img, 0, 0, width, height);
                
                const base64 = canvas.toDataURL('image/jpeg', 0.8);
                $('#foto_data').val(base64);
            };
            img.src = e.target.result;
        };
        reader.readAsDataURL(file);
    });

    // Fungsi untuk menghapus file upload
    $('#clearUpload').click(function() {
        $('#fileInput').val('');
        $('#uploadPreview').html(`
            <div class="d-flex align-items-center justify-content-center h-100 bg-light">
                <div class="text-center">
                    <i class="fas fa-cloud-upload-alt fa-4x text-muted mb-2"></i>
                    <p class="small text-muted mb-0">Klik untuk memilih foto</p>
                </div>
            </div>
        `);
        $(this).hide();
        $('#foto_data').val('');
    });

    // Tab switching - cleanup camera
    $('a[data-toggle="tab"]').on('shown.bs.tab', function(e) {
        if (e.target.id === 'upload-tab' && stream) {
            stream.getTracks().forEach(track => track.stop());
            stream = null;
            $('#webcam').hide();
            $('#startCamera').prop('disabled', false).html('<i class="fas fa-camera"></i> Buka Kamera');
            $('#takeSnapshot').prop('disabled', true);
            $('#switchCamera').prop('disabled', true);
        }
    });
});
</script>
