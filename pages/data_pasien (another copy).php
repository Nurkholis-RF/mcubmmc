<?php
// Enable all error reporting and ensure errors are displayed
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('log_errors', 1);

// Start session after ensuring no output has been sent
if (headers_sent()) {
    die("Headers already sent - check for whitespace or echo statements before this line");
}
session_start();

// Verify session
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// Debugging - log session info
error_log("User session: " . print_r($_SESSION, true));

 $title = "Manajemen Pasien";
 $username = $_SESSION['user'];

// Database connection - using external config file
require_once '../conf/koneksi.php';

// Verify database connection
if ($koneksi->connect_error) {
    die("Database Error: " . $koneksi->connect_error);
}

// Set charset to prevent encoding issues
 $koneksi->set_charset("utf8mb4");

// Upload configuration with absolute path and validation
 $upload_dir = __DIR__ . '/../uploads/pasien/';

// Debugging - log upload directory info
error_log("Upload directory path: " . $upload_dir);

// Create directory if it doesn't exist
if (!file_exists($upload_dir)) {
    if (!mkdir($upload_dir, 0755, true)) {
        die("Failed to create upload directory: " . $upload_dir . ". Check permissions.");
    }
}

// Verify directory is writable
if (!is_writable($upload_dir)) {
    die("Upload directory is not writable: " . $upload_dir . ". Please check permissions.");
}

// Debugging - confirm directory is ready
error_log("Upload directory is ready: " . realpath($upload_dir));

// Function to get next medical record number with error handling
function getNextRM($koneksi) {
    $result = $koneksi->query("SELECT MAX(CAST(no_rkm_medis AS UNSIGNED)) AS last_rm FROM pasien");
    
    if (!$result) {
        error_log("Error getting next RM: " . $koneksi->error);
        return '000001'; // Default value on error
    }
    
    if ($row = $result->fetch_assoc()) {
        return str_pad($row['last_rm'] + 1, 6, "0", STR_PAD_LEFT);
    }
    
    return '000001';
}

// Generate new RM with debugging
 $new_rm = getNextRM($koneksi);
error_log("Generated new RM: " . $new_rm);

// Get company data with error handling
 $perusahaan_list = [];
 $query_perusahaan = $koneksi->query("SELECT kode_perusahaan, nama_perusahaan FROM perusahaan ORDER BY nama_perusahaan");

if (!$query_perusahaan) {
    error_log("Error fetching company data: " . $koneksi->error);
} else {
    while ($row = $query_perusahaan->fetch_assoc()) {
        $perusahaan_list[] = $row;
    }
}

// Initialize notification variables
 $sukses_simpan = false;
 $error_msg = '';

if (isset($_SESSION['sukses'])) {
    $sukses_simpan = true;
    unset($_SESSION['sukses']);
    error_log("Success flag detected from session");
}

if (isset($_SESSION['error'])) {
    $error_msg = $_SESSION['error'];
    unset($_SESSION['error']);
    error_log("Error message from session: " . $error_msg);
}

// Check if editing
 $is_edit = isset($_GET['edit']);
 $edit_data = null;
 $edit_id = '';

if ($is_edit) {
    $edit_id = $_GET['edit'];
    error_log("Edit mode for RM: " . $edit_id);
    
    $stmt = $koneksi->prepare("SELECT p.*, pr.nama_perusahaan 
                             FROM pasien p
                             LEFT JOIN perusahaan pr ON p.perusahaan_pasien = pr.kode_perusahaan
                             WHERE p.no_rkm_medis = ?");
    
    if (!$stmt) {
        error_log("Prepare failed: " . $koneksi->error);
        $_SESSION['error'] = "Database error preparing edit query";
        header("Location: data_pasien.php");
        exit;
    }
    
    $stmt->bind_param("s", $edit_id);
    
    if (!$stmt->execute()) {
        error_log("Execute failed: " . $stmt->error);
        $_SESSION['error'] = "Database error executing edit query";
        header("Location: data_pasien.php");
        exit;
    }
    
    $result = $stmt->get_result();
    $edit_data = $result->fetch_assoc();
}

// Delete process with enhanced error handling
if (isset($_GET['hapus'])) {
    $hapus_id = $_GET['hapus'];
    error_log("Delete request for RM: " . $hapus_id);
    
    // Get photo filename before deleting
    $stmt = $koneksi->prepare("SELECT foto_pasien FROM pasien WHERE no_rkm_medis = ?");
    
    if (!$stmt) {
        error_log("Prepare failed for delete: " . $koneksi->error);
        $_SESSION['error'] = "Database error preparing delete query";
        header("Location: data_pasien.php");
        exit;
    }
    
    $stmt->bind_param("s", $hapus_id);
    
    if (!$stmt->execute()) {
        error_log("Execute failed for delete select: " . $stmt->error);
        $_SESSION['error'] = "Database error executing delete query";
        header("Location: data_pasien.php");
        exit;
    }
    
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    
    // Delete from database
    $stmt = $koneksi->prepare("DELETE FROM pasien WHERE no_rkm_medis = ?");
    
    if (!$stmt) {
        error_log("Prepare failed for delete: " . $koneksi->error);
        $_SESSION['error'] = "Database error preparing delete query";
        header("Location: data_pasien.php");
        exit;
    }
    
    $stmt->bind_param("s", $hapus_id);
    
    if ($stmt->execute()) {
        // Delete photo file if exists
        if (!empty($row['foto_pasien']) && file_exists($upload_dir . $row['foto_pasien'])) {
            if (!unlink($upload_dir . $row['foto_pasien'])) {
                error_log("Failed to delete photo file: " . $upload_dir . $row['foto_pasien']);
                $_SESSION['error'] = "Data pasien dihapus tetapi gagal menghapus foto";
            }
        }
        $_SESSION['sukses'] = true;
        error_log("Successfully deleted patient RM: " . $hapus_id);
    } else {
        error_log("Delete failed: " . $stmt->error);
        $_SESSION['error'] = "Gagal menghapus data pasien: " . $koneksi->error;
    }
    header("Location: data_pasien.php");
    exit;
}

// TAMBAHAN PAGINATION: Konfigurasi Pagination
 $results_per_page = 25; // Jumlah data per halaman

// Query to display patient data with search
 $search = isset($_GET['search']) ? trim($_GET['search']) : '';
error_log("Search term: " . $search);

// TAMBAHAN PAGINATION: Dapatkan halaman saat ini
if (isset($_GET['page']) && is_numeric($_GET['page'])) {
    $current_page = (int)$_GET['page'];
} else {
    $current_page = 1; // Halaman default
}

// TAMBAHAN PAGINATION: Hitung offset
 $offset = ($current_page - 1) * $results_per_page;

// TAMBAHAN PAGINATION: Query untuk menghitung total data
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

// TAMBAHAN PAGINATION: Modifikasi query utama untuk menggunakan LIMIT dan OFFSET
 $query_pasien = "SELECT p.*, pr.nama_perusahaan 
                FROM pasien p
                LEFT JOIN perusahaan pr ON p.perusahaan_pasien = pr.kode_perusahaan
                WHERE p.no_rkm_medis LIKE ? OR p.nm_pasien LIKE ? OR p.no_ktp LIKE ? OR pr.nama_perusahaan LIKE ?
                ORDER BY p.no_rkm_medis DESC
                LIMIT ? OFFSET ?";

 $stmt_pasien = $koneksi->prepare($query_pasien);

if (!$stmt_pasien) {
    error_log("Prepare failed for patient search: " . $koneksi->error);
    die("Database error preparing search query");
}

 $search_param = "%$search%";
// TAMBAHAN PAGINATION: Bind parameter untuk LIMIT dan OFFSET
 $stmt_pasien->bind_param("ssssii", $search_param, $search_param, $search_param, $search_param, $results_per_page, $offset);

if (!$stmt_pasien->execute()) {
    error_log("Execute failed for patient search: " . $stmt_pasien->error);
    die("Database error executing search query");
}

 $result = $stmt_pasien->get_result();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    error_log("POST data received: " . print_r($_POST, true));
    
    // Validate required fields
    $required = ['no_rkm_medis', 'nm_pasien', 'no_ktp', 'jk', 'tmp_lahir', 'tgl_lahir', 'stts_nikah', 'agama', 'no_tlp', 'alamat', 'kelurahanpj', 'kecamatanpj', 'kabupatenpj'];
    foreach ($required as $field) {
        if (empty($_POST[$field])) {
            $_SESSION['error'] = "Field " . ucfirst(str_replace('_', ' ', $field)) . " harus diisi";
            header("Location: data_pasien.php" . ($is_edit ? "?edit=" . $_POST['no_rkm_medis'] : ""));
            exit;
        }
    }
    
    // Assign POST data with fallback values - SET DEFAULT "-" FOR NON-REQUIRED FIELDS
    $no_rkm_medis = $_POST['no_rkm_medis'];
    $nm_pasien = $_POST['nm_pasien'];
    $no_ktp = $_POST['no_ktp'];
    $jk = $_POST['jk'];
    $tmp_lahir = $_POST['tmp_lahir'];
    $tgl_lahir = $_POST['tgl_lahir'];
    $nm_ibu = $_POST['nm_ibu'] ?? '-';
    $alamat = $_POST['alamat'];
    $kelurahanpj = $_POST['kelurahanpj'];
    $kecamatanpj = $_POST['kecamatanpj'];
    $kabupatenpj = $_POST['kabupatenpj'];
    $gol_darah = $_POST['gol_darah'] ?? '-';
    $pekerjaan = $_POST['pekerjaan'] ?? '-';
    $stts_nikah = $_POST['stts_nikah'];
    $agama = $_POST['agama'];
    $no_tlp = $_POST['no_tlp'];
    $umur = $_POST['umur'] ?? '0';
    $pnd = $_POST['pnd'] ?? '-';
    $perusahaan_pasien = $_POST['perusahaan_pasien'] ?? '-';
    $email = $_POST['email'] ?? '-';
    $nip = $_POST['nip'] ?? '-';
    
    // Process photo
    $foto_name = $edit_data['foto_pasien'] ?? '';
    $foto_changed = false;
    
    if (!empty($_POST['foto_data']) && strpos($_POST['foto_data'], 'data:image/jpeg;base64') === 0) {
        try {
            error_log("Processing photo upload");
            
            // Generate unique filename
            $foto_name = 'pasien_' . $no_rkm_medis . '_' . time() . '.jpg';
            $base64_str = str_replace('data:image/jpeg;base64,', '', $_POST['foto_data']);
            $foto_data = base64_decode($base64_str, true);
            
            // Validate base64 data
            if ($foto_data === false) {
                throw new Exception("Invalid base64 image data");
            }
            
            // Verify image content
            if (!@imagecreatefromstring($foto_data)) {
                throw new Exception("Invalid image data - not a valid JPEG");
            }
            
            // Save file
            $file_path = $upload_dir . $foto_name;
            $bytes_written = file_put_contents($file_path, $foto_data);
            
            if ($bytes_written === false || $bytes_written === 0) {
                throw new Exception("Failed to write file to disk");
            }
            
            // Verify file was saved
            if (!file_exists($file_path)) {
                throw new Exception("File not created after write attempt");
            }
            
            $foto_changed = true;
            error_log("Successfully saved photo: " . $file_path);
            
        } catch (Exception $e) {
            error_log("Photo upload failed: " . $e->getMessage());
            $_SESSION['error'] = "Gagal menyimpan foto: " . $e->getMessage();
            header("Location: data_pasien.php" . ($is_edit ? "?edit=$no_rkm_medis" : ""));
            exit;
        }
    } elseif ($is_edit && empty($_POST['foto_data'])) {
        // Keep existing photo if editing and no new photo provided
        $foto_name = $edit_data['foto_pasien'];
        error_log("Keeping existing photo: " . $foto_name);
    }

    // Calculate age from birth date if available
    if (!empty($tgl_lahir)) {
        try {
            $today = new DateTime();
            $birthdate = new DateTime($tgl_lahir);
            $umur = $birthdate->diff($today)->y;
            error_log("Calculated age from birth date: " . $umur);
        } catch (Exception $e) {
            error_log("Date calculation error: " . $e->getMessage());
            $umur = $_POST['umur'] ?? 0; // Fallback to posted value
        }
    }

    // Default values for columns not in form
    $default_values = [
        'keluarga' => 'DIRI SENDIRI',
        'namakeluarga' => '-',
        'kd_pj' => 'BPJ',
        'no_peserta' => null,
        'kd_kel' => 0,
        'kd_kec' => 0,
        'kd_kab' => 0,
        'pekerjaanpj' => '-',
        'alamatpj' => '-',
        'suku_bangsa' => 0,
        'bahasa_pasien' => 0,
        'cacat_fisik' => 0,
        'kd_prop' => 0,
        'propinsipj' => '-',
        'tgl_daftar' => date('Y-m-d')
    ];

    // Start transaction
    $koneksi->begin_transaction();
    error_log("Database transaction started");

    try {
        // Save/update to database
        if ($is_edit) {
            error_log("Preparing UPDATE statement");
            $stmt = $koneksi->prepare("UPDATE pasien SET 
                nm_pasien=?, no_ktp=?, jk=?, tmp_lahir=?, tgl_lahir=?, nm_ibu=?, 
                alamat=?, kelurahanpj=?, kecamatanpj=?, kabupatenpj=?, gol_darah=?, 
                pekerjaan=?, stts_nikah=?, agama=?, no_tlp=?, umur=?, pnd=?, 
                perusahaan_pasien=?, email=?, nip=?, foto_pasien=?, keluarga=?, namakeluarga=?, 
                kd_pj=?, no_peserta=?, kd_kel=?, kd_kec=?, kd_kab=?, 
                pekerjaanpj=?, alamatpj=?, suku_bangsa=?, bahasa_pasien=?, 
                cacat_fisik=?, kd_prop=?, propinsipj=?, tgl_daftar=?
                WHERE no_rkm_medis=?");

            if (!$stmt) {
                throw new Exception("Prepare failed for update: " . $koneksi->error);
            }

            $bind_result = $stmt->bind_param("sssssssssssssssssssssssssiisssiiiisss", 
                $nm_pasien, $no_ktp, $jk, $tmp_lahir, $tgl_lahir, $nm_ibu, 
                $alamat, $kelurahanpj, $kecamatanpj, $kabupatenpj, $gol_darah, 
                $pekerjaan, $stts_nikah, $agama, $no_tlp, $umur, $pnd, 
                $perusahaan_pasien, $email, $nip, $foto_name,
                $default_values['keluarga'], $default_values['namakeluarga'],
                $default_values['kd_pj'], $default_values['no_peserta'],
                $default_values['kd_kel'], $default_values['kd_kec'], $default_values['kd_kab'],
                $default_values['pekerjaanpj'], $default_values['alamatpj'],
                $default_values['suku_bangsa'], $default_values['bahasa_pasien'],
                $default_values['cacat_fisik'], $default_values['kd_prop'],
                $default_values['propinsipj'], $default_values['tgl_daftar'],
                $no_rkm_medis);
        } else {
            error_log("Preparing INSERT statement");
            $stmt = $koneksi->prepare("INSERT INTO pasien (
                no_rkm_medis, nm_pasien, no_ktp, jk, tmp_lahir, tgl_lahir, nm_ibu, 
                alamat, kelurahanpj, kecamatanpj, kabupatenpj, gol_darah, pekerjaan, 
                stts_nikah, agama, no_tlp, umur, pnd, perusahaan_pasien, email, nip, foto_pasien,
                keluarga, namakeluarga, kd_pj, no_peserta, kd_kel, kd_kec, kd_kab,
                pekerjaanpj, alamatpj, suku_bangsa, bahasa_pasien, cacat_fisik,
                kd_prop, propinsipj, tgl_daftar) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

            if (!$stmt) {
                throw new Exception("Prepare failed for insert: " . $koneksi->error);
            }

            $bind_result = $stmt->bind_param("sssssssssssssssssssssssssiisssiiiisss", 
                $no_rkm_medis, $nm_pasien, $no_ktp, $jk, $tmp_lahir, $tgl_lahir, $nm_ibu, 
                $alamat, $kelurahanpj, $kecamatanpj, $kabupatenpj, $gol_darah, 
                $pekerjaan, $stts_nikah, $agama, $no_tlp, $umur, $pnd, 
                $perusahaan_pasien, $email, $nip, $foto_name,
                $default_values['keluarga'], $default_values['namakeluarga'],
                $default_values['kd_pj'], $default_values['no_peserta'],
                $default_values['kd_kel'], $default_values['kd_kec'], $default_values['kd_kab'],
                $default_values['pekerjaanpj'], $default_values['alamatpj'],
                $default_values['suku_bangsa'], $default_values['bahasa_pasien'],
                $default_values['cacat_fisik'], $default_values['kd_prop'],
                $default_values['propinsipj'], $default_values['tgl_daftar']);
        }
        
        if (!$bind_result) {
            throw new Exception("Bind failed: " . $stmt->error);
        }
        
        $success = $stmt->execute();
        
        if (!$success) {
            throw new Exception("Execute failed: " . $stmt->error);
        }

        $koneksi->commit();
        error_log("Database transaction committed successfully");
        
        // Delete old photo if it was changed
        if ($foto_changed && $is_edit && !empty($edit_data['foto_pasien'])) {
            $old_file = $upload_dir . $edit_data['foto_pasien'];
            if (file_exists($old_file)) {
                if (!unlink($old_file)) {
                    error_log("Warning: Failed to delete old photo file: " . $old_file);
                } else {
                    error_log("Successfully deleted old photo file: " . $old_file);
                }
            }
        }
        
        $_SESSION['sukses'] = true;
        error_log("Patient data saved successfully - redirecting");
        header("Location: data_pasien.php" . ($is_edit ? "?edit=$no_rkm_medis" : ""));
        exit;
        
    } catch (Exception $e) {
        $koneksi->rollback();
        error_log("Transaction rolled back: " . $e->getMessage());
        
        // Delete newly uploaded photo if error occurred
        if ($foto_changed && !empty($foto_name) && file_exists($upload_dir . $foto_name)) {
            if (!unlink($upload_dir . $foto_name)) {
                error_log("Warning: Failed to delete newly uploaded photo after error");
            }
        }
        
        $_SESSION['error'] = "Terjadi kesalahan sistem: " . $e->getMessage();
        error_log("Error occurred: " . $e->getMessage() . " - redirecting with error");
        header("Location: data_pasien.php" . ($is_edit ? "?edit=$no_rkm_medis" : ""));
        exit;
    }
}
?>

<?php include 'header.php'; ?>
<div id="wrapper">
<?php include 'sidebar.php'; ?>
<div id="content-wrapper" class="d-flex flex-column">
<div id="content">
<?php include 'navbar.php'; ?>

<div class="container-fluid">
<!-- Professional Header -->
<div class="row mb-4">
    <div class="col-12">
        <div class="card shadow-sm border-0">
            <div class="card-body bg-gradient-primary text-white py-3">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h1 class="h3 mb-0"><i class="fas fa-users-medical mr-2"></i>Manajemen Data Pasien</h1>
                        <p class="mb-0 opacity-75">Sistem Informasi Manajemen Pasien MCU BMMC</p>
                    </div>
                    <div class="col-md-4 text-md-right">
                        <button class="btn btn-light" data-toggle="modal" data-target="#updateDatabaseModal">
                            <i class="fas fa-sync-alt mr-2"></i>Sinkronisasi Database
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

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

<!-- Notifications -->
<?php if ($error_msg): ?>
    <div class="alert alert-danger alert-dismissible fade show">
        <strong><i class="fas fa-exclamation-triangle mr-2"></i>Gagal!</strong> <?= htmlspecialchars($error_msg) ?>
        <button type="button" class="close" data-dismiss="alert" aria-label="Close">
            <span aria-hidden="true">&times;</span>
        </button>
    </div>
<?php elseif ($sukses_simpan): ?>
    <div class="alert alert-success alert-dismissible fade show">
        <strong><i class="fas fa-check-circle mr-2"></i>Berhasil!</strong> Data pasien berhasil disimpan.
        <button type="button" class="close" data-dismiss="alert" aria-label="Close">
            <span aria-hidden="true">&times;</span>
        </button>
    </div>
<?php endif; ?>

<!-- Navigation Tabs -->
<ul class="nav nav-tabs mb-4">
    <li class="nav-item">
        <a class="nav-link <?= $is_edit ? 'active' : '' ?>" href="#input" data-toggle="tab">
            <i class="fas fa-user-plus mr-2"></i>Input Pasien
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= !$is_edit ? 'active' : '' ?>" href="#list" data-toggle="tab">
            <i class="fas fa-list mr-2"></i>Data Pasien
        </a>
    </li>
</ul>

<!-- Tab Content -->
<div class="tab-content">
    <!-- Input Patient Tab -->
    <div class="tab-pane fade <?= $is_edit ? 'show active' : '' ?>" id="input">
        <!-- Search by NIK -->
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-light">
                <h6 class="m-0 font-weight-bold"><i class="fas fa-search mr-2"></i>Pencarian Data Pasien</h6>
            </div>
            <div class="card-body">
                <div class="form-group">
                    <label>Cari Pasien Berdasarkan NIK</label>
                    <div class="input-group">
                        <input type="text" id="search_nik" class="form-control" placeholder="Masukkan 16 digit NIK" maxlength="16">
                        <div class="input-group-append">
                            <button class="btn btn-primary" type="button" id="btn_search_nik">
                                <i class="fas fa-search mr-2"></i>Cari
                            </button>
                        </div>
                    </div>
                    <!-- DIUBAH: Teks bantuan diubah -->
                    <small class="form-text text-muted">Masukkan NIK kemudian klik Enter atau Cari</small>
                </div>
                <div id="search_result" class="mt-3"></div>
            </div>
        </div>
        
        <!-- Patient Form -->
        <form method="post" id="form_pasien">
            <!-- Photo Section -->
            <div class="card shadow-sm mb-4">
                <div class="card-header bg-light">
                    <h6 class="m-0 font-weight-bold"><i class="fas fa-camera mr-2"></i>Foto Pasien</h6>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-5">
                            <div id="webcam-container" class="text-center">
                                <div class="webcam-wrapper position-relative" style="border: 2px dashed #ddd; border-radius: 5px; padding: 10px;">
                                    <!-- Webcam video will appear here -->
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
                                            <i class="fas fa-sync-alt mr-1"></i> Ganti
                                        </button>
                                        <button type="button" id="takeSnapshot" class="btn btn-success" disabled>
                                            <i class="fas fa-camera-retro mr-1"></i> Ambil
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
                        </div>
                        <div class="col-md-7">
                            <div class="alert alert-info">
                                <h6 class="alert-heading"><i class="fas fa-info-circle mr-2"></i>Panduan Foto Pasien</h6>
                                <ul class="mb-0 pl-3">
                                    <li>Pastikan wajah pasien terlihat jelas</li>
                                    <li>Gunakan pencahayaan yang cukup dan merata</li>
                                    <li>Posisikan wajah di tengah frame</li>
                                    <li>Hindari penggunaan topi atau kacamata hitam</li>
                                    <li>Ekspresi wajah yang netral dan natural</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Patient Information -->
            <div class="card shadow-sm mb-4">
                <div class="card-header bg-light">
                    <h6 class="m-0 font-weight-bold"><i class="fas fa-user mr-2"></i>Informasi Pasien</h6>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group row">
                                <label class="col-sm-4 col-form-label font-weight-bold">No. RM <span class="text-danger">*</span></label>
                                <div class="col-sm-8">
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
                                               title="No RM harus 6 digit angka">
                                    </div>
                                    <small class="form-text text-muted">Format: 6 digit angka</small>
                                </div>
                            </div>
                            
                            <div class="form-group row">
                                <label class="col-sm-4 col-form-label font-weight-bold">Nama Lengkap <span class="text-danger">*</span></label>
                                <div class="col-sm-8">
                                    <input type="text" name="nm_pasien" id="nm_pasien" class="form-control" placeholder="Nama lengkap pasien" value="<?= htmlspecialchars($edit_data['nm_pasien'] ?? '') ?>" required>
                                </div>
                            </div>
                            
                            <div class="form-group row">
                                <label class="col-sm-4 col-form-label font-weight-bold">Nomor KTP <span class="text-danger">*</span></label>
                                <div class="col-sm-8">
                                    <input type="text" name="no_ktp" id="no_ktp" class="form-control" placeholder="16 digit angka" maxlength="16" pattern="\d{16}" value="<?= htmlspecialchars($edit_data['no_ktp'] ?? '') ?>" required>
                                </div>
                            </div>
                            
                            <div class="form-group row">
                                <label class="col-sm-4 col-form-label font-weight-bold">Jenis Kelamin <span class="text-danger">*</span></label>
                                <div class="col-sm-8">
                                    <select name="jk" id="jk" class="form-control" required>
                                        <option value="">Pilih</option>
                                        <option value="L" <?= isset($edit_data['jk']) && $edit_data['jk'] == 'L' ? 'selected' : '' ?>>Laki-laki</option>
                                        <option value="P" <?= isset($edit_data['jk']) && $edit_data['jk'] == 'P' ? 'selected' : '' ?>>Perempuan</option>
                                    </select>
                                </div>
                            </div>
                            
                            <div class="form-group row">
                                <label class="col-sm-4 col-form-label font-weight-bold">Tempat Lahir <span class="text-danger">*</span></label>
                                <div class="col-sm-8">
                                    <input type="text" name="tmp_lahir" id="tmp_lahir" class="form-control" placeholder="Kota kelahiran" value="<?= htmlspecialchars($edit_data['tmp_lahir'] ?? '') ?>" required>
                                </div>
                            </div>
                            
                            <div class="form-group row">
                                <label class="col-sm-4 col-form-label font-weight-bold">Tanggal Lahir <span class="text-danger">*</span></label>
                                <div class="col-sm-8">
                                    <input type="date" name="tgl_lahir" id="tgl_lahir" class="form-control" value="<?= htmlspecialchars($edit_data['tgl_lahir'] ?? '') ?>" required>
                                </div>
                            </div>
                            
                            <div class="form-group row">
                                <label class="col-sm-4 col-form-label font-weight-bold">Umur <span class="text-danger">*</span></label>
                                <div class="col-sm-8">
                                    <input type="number" name="umur" id="umur" class="form-control" placeholder="Otomatis" value="<?= htmlspecialchars($edit_data['umur'] ?? '') ?>" readonly required>
                                </div>
                            </div>
                            
                            <div class="form-group row">
                                <label class="col-sm-4 col-form-label font-weight-bold">Golongan Darah</label>
                                <div class="col-sm-8">
                                    <select name="gol_darah" id="gol_darah" class="form-control">
                                        <option value="-" <?= (!isset($edit_data['gol_darah']) || $edit_data['gol_darah'] == '-') ? 'selected' : '' ?>>-</option>
                                        <?php foreach (['A', 'B', 'O', 'AB'] as $g) {
                                            $selected = (isset($edit_data['gol_darah']) && $edit_data['gol_darah'] === $g) ? 'selected' : '';
                                            echo "<option value='$g' $selected>$g</option>";
                                        } ?>
                                    </select>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-md-6">
                            <div class="form-group row">
                                <label class="col-sm-4 col-form-label font-weight-bold">Status Pernikahan <span class="text-danger">*</span></label>
                                <div class="col-sm-8">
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
                            </div>
                            
                            <div class="form-group row">
                                <label class="col-sm-4 col-form-label font-weight-bold">Agama <span class="text-danger">*</span></label>
                                <div class="col-sm-8">
                                    <input type="text" name="agama" id="agama" class="form-control" placeholder="Agama" value="<?= htmlspecialchars($edit_data['agama'] ?? '') ?>" required>
                                </div>
                            </div>
                            
                            <div class="form-group row">
                                <label class="col-sm-4 col-form-label font-weight-bold">Pendidikan</label>
                                <div class="col-sm-8">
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
                            </div>
                            
                            <div class="form-group row">
                                <label class="col-sm-4 col-form-label font-weight-bold">Nama Ibu Kandung</label>
                                <div class="col-sm-8">
                                    <input type="text" name="nm_ibu" id="nm_ibu" class="form-control" placeholder="Nama ibu kandung" value="<?= htmlspecialchars($edit_data['nm_ibu'] ?? '-') ?>">
                                </div>
                            </div>
                            
                            <div class="form-group row">
                                <label class="col-sm-4 col-form-label font-weight-bold">Pekerjaan</label>
                                <div class="col-sm-8">
                                    <input type="text" name="pekerjaan" id="pekerjaan" class="form-control" placeholder="Pekerjaan saat ini" value="<?= htmlspecialchars($edit_data['pekerjaan'] ?? '-') ?>">
                                </div>
                            </div>
                            
                            <div class="form-group row">
                                <label class="col-sm-4 col-form-label font-weight-bold">Nomor Telepon <span class="text-danger">*</span></label>
                                <div class="col-sm-8">
                                    <input type="text" name="no_tlp" id="no_tlp" class="form-control" placeholder="08xxxxxxxxxx" value="<?= htmlspecialchars($edit_data['no_tlp'] ?? '') ?>" required>
                                </div>
                            </div>
                            
                            <div class="form-group row">
                                <label class="col-sm-4 col-form-label font-weight-bold">Email</label>
                                <div class="col-sm-8">
                                    <input type="email" name="email" id="email" class="form-control" placeholder="email@example.com" value="<?= htmlspecialchars($edit_data['email'] ?? '-') ?>">
                                </div>
                            </div>
                            
                            <div class="form-group row">
                                <label class="col-sm-4 col-form-label font-weight-bold">NIP</label>
                                <div class="col-sm-8">
                                    <input type="text" name="nip" id="nip" class="form-control" placeholder="NIP (jika pegawai)" value="<?= htmlspecialchars($edit_data['nip'] ?? '-') ?>">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Contact Information -->
            <div class="card shadow-sm mb-4">
                <div class="card-header bg-light">
                    <h6 class="m-0 font-weight-bold"><i class="fas fa-address-card mr-2"></i>Informasi Kontak</h6>
                </div>
                <div class="card-body">
                    <div class="form-group row">
                        <label class="col-sm-2 col-form-label font-weight-bold">Alamat <span class="text-danger">*</span></label>
                        <div class="col-sm-10">
                            <textarea name="alamat" id="alamat" class="form-control" placeholder="Alamat lengkap" rows="2" required><?= htmlspecialchars($edit_data['alamat'] ?? '') ?></textarea>
                        </div>
                    </div>
                    
                    <div class="form-group row">
                        <label class="col-sm-2 col-form-label font-weight-bold">Kelurahan <span class="text-danger">*</span></label>
                        <div class="col-sm-2">
                            <input type="text" name="kelurahanpj" id="kelurahanpj" class="form-control" placeholder="Kelurahan" value="<?= htmlspecialchars($edit_data['kelurahanpj'] ?? '') ?>" required>
                        </div>
                        
                        <label class="col-sm-2 col-form-label font-weight-bold">Kecamatan <span class="text-danger">*</span></label>
                        <div class="col-sm-2">
                            <input type="text" name="kecamatanpj" id="kecamatanpj" class="form-control" placeholder="Kecamatan" value="<?= htmlspecialchars($edit_data['kecamatanpj'] ?? '') ?>" required>
                        </div>
                        
                        <label class="col-sm-2 col-form-label font-weight-bold">Kabupaten <span class="text-danger">*</span></label>
                        <div class="col-sm-2">
                            <input type="text" name="kabupatenpj" id="kabupatenpj" class="form-control" placeholder="Kabupaten" value="<?= htmlspecialchars($edit_data['kabupatenpj'] ?? '') ?>" required>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Employment Information -->
            <div class="card shadow-sm mb-4">
                <div class="card-header bg-light">
                    <h6 class="m-0 font-weight-bold"><i class="fas fa-briefcase mr-2"></i>Informasi Pekerjaan</h6>
                </div>
                <div class="card-body">
                    <div class="form-group row">
                        <label class="col-sm-2 col-form-label font-weight-bold">Perusahaan</label>
                        <div class="col-sm-10">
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
            </div>
            
            <!-- Form Actions -->
            <div class="card shadow-sm">
                <div class="card-body text-right">
                    <button type="submit" class="btn btn-success">
                        <i class="fas fa-save mr-2"></i><?= $is_edit ? 'Update Data' : 'Simpan Data' ?>
                    </button>
                    <?php if ($is_edit): ?>
                        <a href="data_pasien.php" class="btn btn-secondary">
                            <i class="fas fa-times mr-2"></i>Batal
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </div>
    
    <!-- Patient List Tab -->
    <div class="tab-pane fade <?= !$is_edit ? 'show active' : '' ?>" id="list">
        <!-- Search Box -->
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col-md-6">
                        <h5 class="mb-0"><i class="fas fa-list mr-2"></i>Data Pasien</h5>
                    </div>
                    <div class="col-md-6">
                        <form method="get" action="" class="form-inline float-right">
                            <div class="input-group">
                                <input type="text" name="search" class="form-control" 
                                       placeholder="Cari berdasarkan NIK/No RM/Nama/Perusahaan..." 
                                       value="<?= htmlspecialchars($_GET['search'] ?? '') ?>">
                                <div class="input-group-append">
                                    <button class="btn btn-primary" type="submit">
                                        <i class="fas fa-search"></i>
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Patient Table -->
        <div class="card shadow-sm">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered table-hover">
                        <thead class="thead-light">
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
                                                     class="rounded" style="width: 50px; height: 50px; object-fit: cover; cursor: pointer;"
                                                     onclick="showFullPhoto('../uploads/pasien/<?= htmlspecialchars($row['foto_pasien']) ?>')">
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
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- TAMBAHAN PAGINATION: Tampilkan komponen pagination -->
                <?php if ($total_pages > 1): ?>
                    <div class="row">
                        <div class="col-sm-12 col-md-7">
                            <div class="dataTables_paginate paging_simple_numbers" id="dataTable_paginate">
                                <ul class="pagination">
                                    <!-- Previous Button -->
                                    <?php if ($current_page > 1): ?>
                                        <li class="paginate_button page-item previous" id="dataTable_previous">
                                            <a href="?search=<?= htmlspecialchars($search) ?>&page=<?= $current_page - 1 ?>" aria-controls="dataTable" data-dt-idx="0" tabindex="0" class="page-link">Previous</a>
                                        </li>
                                    <?php else: ?>
                                        <li class="paginate_button page-item previous disabled" id="dataTable_previous">
                                            <a href="#" aria-controls="dataTable" data-dt-idx="0" tabindex="0" class="page-link">Previous</a>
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
                                    for ($i = $start_link; $i <= $end_link; $i++): ?>
                                        <li class="paginate_button page-item <?= ($i == $current_page) ? 'active' : '' ?>">
                                            <a href="?search=<?= htmlspecialchars($search) ?>&page=<?= $i ?>" aria-controls="dataTable" data-dt-idx="<?= $i ?>" tabindex="0" class="page-link"><?= $i ?></a>
                                        </li>
                                    <?php endfor; ?>

                                    <!-- Next Button -->
                                    <?php if ($current_page < $total_pages): ?>
                                        <li class="paginate_button page-item next" id="dataTable_next">
                                            <a href="?search=<?= htmlspecialchars($search) ?>&page=<?= $current_page + 1 ?>" aria-controls="dataTable" data-dt-idx="<?= $total_pages + 1 ?>" tabindex="0" class="page-link">Next</a>
                                        </li>
                                    <?php else: ?>
                                        <li class="paginate_button page-item next disabled" id="dataTable_next">
                                            <a href="#" aria-controls="dataTable" data-dt-idx="<?= $total_pages + 1 ?>" tabindex="0" class="page-link">Next</a>
                                        </li>
                                    <?php endif; ?>
                                </ul>
                            </div>
                        </div>
                        <div class="col-sm-12 col-md-5">
                            <div class="dataTables_info" id="dataTable_info" role="status" aria-live="polite">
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
</div>
<?php include 'footer.php'; ?>
</div>
</div>

<!-- Modal Update Database -->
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

<!-- Modal Fullscreen Foto -->
<div class="modal fade" id="fotoModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Foto Pasien</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body text-center">
                <img id="modalFoto" src="" class="img-fluid">
            </div>
        </div>
    </div>
</div>

<script src="../assets/sb-admin-2/vendor/jquery/jquery.min.js"></script>
<script src="../assets/sb-admin-2/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="../assets/sb-admin-2/js/sb-admin-2.min.js"></script>
<script>
// Global variables for camera control
let stream = null;
let currentPhoto = null;
let currentFacingMode = 'user'; // 'user' for front, 'environment' for back

function showFullPhoto(photoUrl) {
    $('#modalFoto').attr('src', photoUrl);
    $('#fotoModal').modal('show');
}

 $(document).ready(function() {
    // Function to calculate age from birth date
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
    
    // Auto close alerts after 5 seconds
    setTimeout(function() {
        $(".alert").alert('close');
    }, 5000);
    
    // Toggle input mode No RM
    $('#rm_mode').change(function() {
        const mode = $(this).val();
        const rmInput = $('#no_rkm_medis');
        
        if (mode === 'auto') {
            rmInput.prop('readonly', true);
            // Get last RM value and add 1
            $.get('get_last_rm.php', function(data) {
                rmInput.val(data.next_rm);
            });
        } else {
            rmInput.prop('readonly', false).focus();
        }
    });
    
    // Validate No RM format
    $('#no_rkm_medis').on('blur', function() {
        const rmValue = $(this).val();
        if (!/^\d{6}$/.test(rmValue)) {
            alert('No RM harus 6 digit angka');
            $(this).focus();
        }
    });
    
    // Calculate age when birth date changes
    $('#tgl_lahir').change(function() {
        const umur = hitungUmur($(this).val());
        if (umur !== '') {
            $('#umur').val(umur);
        }
    });
    
    // Calculate age when page loads (if birth date exists)
    const tglLahir = $('#tgl_lahir').val();
    if (tglLahir) {
        const umur = hitungUmur(tglLahir);
        $('#umur').val(umur);
    }
    
    // DIUBAH: Event listener untuk tombol Enter pada input pencarian NIK
    $('#search_nik').on('keydown', function(event) {
        // Cek apakah tombol yang ditekan adalah Enter
        if (event.key === 'Enter') {
            // Mencegah aksi default dari tombol Enter (biasanya submit form)
            event.preventDefault();
            // Memicu klik pada tombol pencarian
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
                    }
                    
                    // Change to edit mode
                    $('#form_pasien').attr('action', 'data_pasien.php?edit=' + response.data.no_rkm_medis);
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
        
        $.ajax({
            url: 'update_database_pasien.php',
            method: 'POST',
            dataType: 'json',
            xhr: function() {
                var xhr = new window.XMLHttpRequest();
                xhr.addEventListener('progress', function(e) {
                    if (e.lengthComputable) {
                        var percent = Math.round((e.loaded / e.total) * 100);
                        $('#progressBar').css('width', percent + '%').text(percent + '%');
                    }
                });
                return xhr;
            },
            success: function(response) {
                if (response.success) {
                    $('#updateStatus').html('<div class="alert alert-success">' + response.message + '</div>');
                    setTimeout(function() {
                        $('#updateDatabaseModal').modal('hide');
                        location.reload();
                    }, 2000);
                } else {
                    $('#updateStatus').html('<div class="alert alert-danger">' + response.message + '</div>');
                }
            },
            error: function(xhr, status, error) {
                $('#updateStatus').html('<div class="alert alert-danger">Error: ' + error + '</div>');
            }
        });
    });
    
    // Validate form before submit
    $('#form_pasien').submit(function() {
        // Make sure age is filled
        if (!$('#umur').val()) {
            alert('Umur harus diisi. Pastikan tanggal lahir sudah diisi dengan benar.');
            return false;
        }
        
        // Validate NIK
        const nik = $('#no_ktp').val();
        if (nik && !/^\d{16}$/.test(nik)) {
            alert('NIK harus terdiri dari 16 digit angka');
            $('#no_ktp').focus();
            return false;
        }
        
        return true;
    });

    // Function to start camera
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
            
            // If back camera not available, try front camera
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

    // Function to switch camera
    $('#switchCamera').click(function() {
        const newFacingMode = currentFacingMode === 'user' ? 'environment' : 'user';
        startCamera(newFacingMode);
    });

    // Function to stop camera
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

    // Click event to start camera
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
});
</script>
</body>
</html>
