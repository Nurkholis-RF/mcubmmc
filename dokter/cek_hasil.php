<?php
// =============================================================================
// BAGIAN 1: LOGIKA PHP (PROSESING DATA)
// =============================================================================
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

// Validasi session
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'dokter') {
    header("Location: ../login.php");
    exit;
}

// Include koneksi
include '../conf/koneksi.php';

// --- Inisialisasi Variabel ---
$notif = '';
$username = $_SESSION['user'];
$dokter_nik = $_SESSION['nik'] ?? '';

// Verifikasi NIK dokter dari session
$valid_dokter_nik = null;
if (!empty($dokter_nik)) {
    try {
        $stmt = $koneksi->prepare("SELECT nik FROM dokter WHERE nik = ?");
        $stmt->bind_param("s", $dokter_nik);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result && $result->num_rows > 0) {
            $valid_dokter_nik = $dokter_nik;
        }
        $stmt->close();
    } catch (Exception $e) {
        error_log("Error mengambil data dokter: " . $e->getMessage());
    }
}

// Jika NIK tidak valid, gunakan username untuk mencari data dokter
if (empty($valid_dokter_nik)) {
    try {
        $stmt = $koneksi->prepare("SELECT d.nik FROM dokter d JOIN users u ON d.nik = u.nik WHERE u.username = ?");
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result && $result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $valid_dokter_nik = $row['nik'];
            $_SESSION['nik'] = $valid_dokter_nik;
        }
        $stmt->close();
    } catch (Exception $e) {
        error_log("Error mencari dokter berdasarkan username: " . $e->getMessage());
    }
}

// Jika masih tidak valid, redirect ke halaman login dengan pesan error
if (empty($valid_dokter_nik)) {
    $_SESSION['error_message'] = 'Data dokter tidak ditemukan. Silakan login kembali.';
    header("Location: ../login.php");
    exit;
}

// Ambil data dokter lengkap untuk ditampilkan
$dokter_data = null;
try {
    $stmt = $koneksi->prepare("SELECT * FROM dokter WHERE nik = ?");
    $stmt->bind_param("s", $valid_dokter_nik);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result && $result->num_rows > 0) {
        $dokter_data = $result->fetch_assoc();
    }
    $stmt->close();
} catch (Exception $e) {
    error_log("Error mengambil data dokter lengkap: " . $e->getMessage());
}

// Fitur pencarian
$search_company = isset($_GET['search_company']) ? $_GET['search_company'] : '';
$search_name = isset($_GET['search_name']) ? $_GET['search_name'] : '';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';

// Pagination settings
$per_page = 20;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($page < 1) $page = 1;
$offset = ($page - 1) * $per_page;

// --- Build WHERE clause dynamically ---
$where_clauses = ["1=1"]; // Mulai dengan kondisi dasar
$params = [];
$types = "";

if (!empty($search_company)) {
    $where_clauses[] = "pr.nama_perusahaan LIKE ?";
    $params[] = "%" . $search_company . "%";
    $types .= "s";
}

if (!empty($search_name)) {
    $where_clauses[] = "p.nm_pasien LIKE ?";
    $params[] = "%" . $search_name . "%";
    $types .= "s";
}

if (!empty($date_from) && !empty($date_to)) {
    $where_clauses[] = "r.tanggal BETWEEN ? AND ?";
    $params[] = $date_from;
    $params[] = $date_to;
    $types .= "ss";
}
$where_sql = implode(" AND ", $where_clauses);

// --- Get total count with a separate, more reliable COUNT query ---
$count_query = "SELECT COUNT(*) as total_rows 
                FROM registrasi_mcu r
                JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
                LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
                WHERE {$where_sql}";

$stmt_count = $koneksi->prepare($count_query);
if ($stmt_count) {
    if (!empty($params)) {
        $stmt_count->bind_param($types, ...$params);
    }
    $stmt_count->execute();
    $result_count = $stmt_count->get_result();
    $total_rows = 0; // Inisialisasi default
    if ($result_count && $row_count = $result_count->fetch_assoc()) {
        $total_rows = $row_count['total_rows'];
    }
    $stmt_count->close();
} else {
    error_log("Error preparing total count query: " . $koneksi->error);
    $total_rows = 0;
}

$total_pages = ceil($total_rows / $per_page);

// --- Main data query ---
$query = "SELECT 
            r.id as registrasi_id,
            r.no_rkm_medis,
            r.tanggal as tanggal_registrasi,
            r.paket_id,
            r.tindakan_ids,
            p.nm_pasien,
            p.no_ktp,
            p.jk,
            p.foto_pasien,
            pr.nama_perusahaan,
            d.nama as nama_dokter,
            pk.nama_paket,
            (SELECT COUNT(*) FROM resume_medis WHERE registrasi_mcu_id = r.id AND anjuran IS NOT NULL AND anjuran != '') as has_resume
          FROM registrasi_mcu r
          JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
          LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
          LEFT JOIN dokter d ON r.dokter_nik = d.nik
          LEFT JOIN paket pk ON r.paket_id = pk.id
          WHERE {$where_sql}
          ORDER BY r.tanggal DESC
          LIMIT ? OFFSET ?";

// Gabungkan parameter untuk query utama
$main_params = array_merge($params, [$per_page, $offset]);
$main_types = $types . "ii";

$stmt = $koneksi->prepare($query);
if ($stmt) {
    if (!empty($main_params)) {
        $stmt->bind_param($main_types, ...$main_params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
} else {
    die("Query error: " . $koneksi->error);
}

if (!$result) {
    die("Query error: " . $koneksi->error);
}

// Function to get all categories for a patient
function getPatientCategories($koneksi, $registrasiId, $paketId, $tindakanIds) {
    $categories = [];
    
    // If it's a package
    if (!empty($paketId)) {
        $query = "SELECT DISTINCT t.kategori
                  FROM paket_detail pd
                  JOIN tindakan t ON pd.tindakan_id = t.id
                  WHERE pd.paket_id = ? AND t.status = 'Aktif' AND t.kategori != 'Registrasi'
                  ORDER BY t.kategori";
        
        $stmt = $koneksi->prepare($query);
        if ($stmt) {
            $stmt->bind_param("i", $paketId);
            $stmt->execute();
            $result = $stmt->get_result();
            
            while ($row = $result->fetch_assoc()) {
                $categories[] = $row['kategori'];
            }
            $stmt->close();
        }
    } 
    // If it's individual procedures (non-package)
    else if (!empty($tindakanIds)) {
        $idsArray = explode(',', $tindakanIds);
        $placeholders = implode(',', array_fill(0, count($idsArray), '?'));
        
        $query = "SELECT DISTINCT kategori
                  FROM tindakan 
                  WHERE id IN ($placeholders) AND status = 'Aktif' AND kategori != 'Registrasi'
                  ORDER BY kategori";
        
        $stmt = $koneksi->prepare($query);
        if ($stmt) {
            // Bind parameters dynamically
            $types = str_repeat('i', count($idsArray));
            $stmt->bind_param($types, ...$idsArray);
            
            $stmt->execute();
            $result = $stmt->get_result();
            
            while ($row = $result->fetch_assoc()) {
                $categories[] = $row['kategori'];
            }
            $stmt->close();
        }
    }
    
    return $categories;
}

// Function to get pemeriksaan details by category
function getPemeriksaanByCategory($koneksi, $registrasiId, $paketId, $tindakanIds, $kategori) {
    $pemeriksaan = [];
    
    // If it's a package
    if (!empty($paketId)) {
        $query = "SELECT 
                    t.nama_tindakan AS nama_pemeriksaan,
                    t.id
                  FROM paket_detail pd
                  JOIN tindakan t ON pd.tindakan_id = t.id
                  WHERE pd.paket_id = ? AND t.kategori = ? AND t.status = 'Aktif'
                  ORDER BY t.nama_tindakan";
        
        $stmt = $koneksi->prepare($query);
        if($stmt){
            $stmt->bind_param("is", $paketId, $kategori);
            $stmt->execute();
            $result = $stmt->get_result();
            
            while ($row = $result->fetch_assoc()) {
                $pemeriksaan[] = $row;
            }
            $stmt->close();
        }
    } 
    // If it's individual procedures (non-package)
    else if (!empty($tindakanIds)) {
        $idsArray = explode(',', $tindakanIds);
        $placeholders = implode(',', array_fill(0, count($idsArray), '?'));
        
        $query = "SELECT 
                    nama_tindakan AS nama_pemeriksaan,
                    id
                  FROM tindakan 
                  WHERE id IN ($placeholders) AND kategori = ? AND status = 'Aktif'
                  ORDER BY nama_tindakan";
        
        $stmt = $koneksi->prepare($query);
        if($stmt){
            // Combine parameters
            $params = array_merge($idsArray, [$kategori]);
            $types = str_repeat('i', count($idsArray)) . 's';
            $stmt->bind_param($types, ...$params);
            
            $stmt->execute();
            $result = $stmt->get_result();
            
            while ($row = $result->fetch_assoc()) {
                $pemeriksaan[] = $row;
            }
            $stmt->close();
        }
    }
    
    return $pemeriksaan;
}

// Function to check if pemeriksaan result exists
function checkPemeriksaanResult($koneksi, $registrasiId, $kategori, $no_rkm_medis) {
    $kategori_lower = strtolower($kategori);
    
    // Check different tables based on category
    if ($kategori_lower == 'pemeriksaan fisik') {
        $query = "SELECT COUNT(*) as count FROM soap WHERE registrasi_mcu_id = ?";
    } elseif ($kategori_lower == 'laboratorium') {
        $query = "SELECT COUNT(*) as count FROM hasil_laboratorium WHERE no_rekam_medis = ?";
    } elseif ($kategori_lower == 'radiologi') {
        $query = "SELECT COUNT(*) as count FROM radiologi WHERE registrasi_mcu_id = ?";
    } elseif ($kategori_lower == 'ekg') {
        $query = "SELECT COUNT(*) as count FROM ekg WHERE registrasi_mcu_id = ?";
    } elseif ($kategori_lower == 'spirometri') {
        $query = "SELECT COUNT(*) as count FROM spirometri WHERE registrasi_mcu_id = ?";
    } elseif ($kategori_lower == 'audiometri') {
        $query = "SELECT COUNT(*) as count FROM audiometri WHERE registrasi_mcu_id = ?";
    } elseif ($kategori_lower == 'treadmil') {
        $query = "SELECT COUNT(*) as count FROM treadmill WHERE registrasi_mcu_id = ?";
    } elseif ($kategori_lower == 'napfa') {
        $query = "SELECT COUNT(*) as count FROM napfa_results WHERE registrasi_mcu_id = ?";
    } elseif ($kategori_lower == 'screening srq 20') {
        $query = "SELECT COUNT(*) as count FROM srq20 WHERE registrasi_mcu_id = ?";
    } elseif ($kategori_lower == 'screening srq 29') {
        $query = "SELECT COUNT(*) as count FROM srq29 WHERE registrasi_mcu_id = ?";
    } elseif ($kategori_lower == 'kardiovaskular') {
        $query = "SELECT COUNT(*) as count FROM cardiovascular_scores WHERE registrasi_mcu_id = ?";
    } elseif ($kategori_lower == 'screening stress kerja') {
        $query = "SELECT COUNT(*) as count FROM sdsk WHERE registrasi_mcu_id = ?";
    } elseif ($kategori_lower == 'pemeriksaan gigi') {
        $query = "SELECT COUNT(*) as count FROM pemeriksaan_gigi WHERE registrasi_mcu_id = ?";
    } else {
        return false;
    }
    
    $stmt = $koneksi->prepare($query);
    if ($stmt) {
        if ($kategori_lower == 'laboratorium') {
            $stmt->bind_param("s", $no_rkm_medis);
        } else {
            $stmt->bind_param("i", $registrasiId);
        }
        $stmt->execute();
        $result = $stmt->get_result();
        $count = 0;
        if($row = $result->fetch_assoc()){
            $count = $row['count'];
        }
        $stmt->close();
        
        return $count > 0;
    }
    return false;
}

// Function to get examination completion percentage
function getCompletionPercentage($koneksi, $registrasiId, $no_rkm_medis, $categories) {
    if (empty($categories)) return 0;
    
    $completed = 0;
    foreach ($categories as $kategori) {
        if (checkPemeriksaanResult($koneksi, $registrasiId, $kategori, $no_rkm_medis)) {
            $completed++;
        }
    }
    
    return round(($completed / count($categories)) * 100);
}

// =============================================================================
// BAGIAN 2: TAMPILAN HTML (MENGGUNAKAN TEMPLATE)
// =============================================================================
require_once 'header_dokter.php';
require_once 'sidebar_dokter.php';
require_once 'navbar_dokter.php';
?>

<!-- Main Content -->
<div id="content">

    <!-- Topbar -->
    <nav class="navbar navbar-expand navbar-light bg-white topbar mb-4 static-top shadow">
        <!-- Sidebar Toggle (Topbar) -->
        <button id="sidebarToggleTop" class="btn btn-link d-md-none rounded-circle mr-3">
            <i class="fa fa-bars"></i>
        </button>
        <!-- Topbar Navbar -->
        <ul class="navbar-nav ml-auto">
            <!-- Nav Item - User Information -->
            <li class="nav-item dropdown no-arrow">
                <a class="nav-link dropdown-toggle" href="#" id="userDropdown" role="button" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                    <span class="mr-2 d-none d-lg-inline text-gray-600 small"><?= htmlspecialchars($dokter_data['nama']) ?></span>
                    <img class="img-profile rounded-circle" src="<?= !empty($dokter_data['foto']) ? '../uploads/dokter/' . htmlspecialchars($dokter_data['foto']) : 'https://source.unsplash.com/QAB-WJcbgJk/60x60' ?>">
                </a>
            </li>
        </ul>
    </nav>

    <!-- Begin Page Content -->
    <div class="container-fluid">

        <!-- Page Heading -->
        <div class="d-sm-flex align-items-center justify-content-between mb-4">
            <h1 class="h3 mb-0 text-gray-800">Unduh Hasil MCU</h1>
            <div class="d-flex gap-2">
                <button class="btn btn-outline-secondary btn-sm" id="toggleView">
                    <i class="fas fa-th-large mr-1"></i>Grid
                </button>
                <button class="btn btn-outline-secondary btn-sm" id="toggleList">
                    <i class="fas fa-list mr-1"></i>List
                </button>
                <button class="btn btn-primary btn-sm" id="toggleFilter">
                    <i class="fas fa-filter mr-1"></i>Filter
                </button>
                <a href="#" class="d-none d-sm-inline-block btn btn-sm btn-primary shadow-sm" onclick="window.location.reload()">
                    <i class="fas fa-sync fa-sm text-white-50"></i> Refresh
                </a>
            </div>
        </div>

        <!-- Statistics Cards -->
        <div class="row mb-4">
            <!-- Total Pasien -->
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

            <!-- Menunggu Resume Medis -->
            <div class="col-xl-3 col-md-6 mb-4">
                <div class="card border-left-warning shadow h-100 py-2">
                    <div class="card-body">
                        <div class="row no-gutters align-items-center">
                            <div class="col mr-2">
                                <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Menunggu Resume</div>
                                <div class="h5 mb-0 font-weight-bold text-gray-800">
                                    <?php 
                                    $stmt_waiting = $koneksi->prepare("SELECT COUNT(*) as count FROM resume_medis WHERE is_complete = 0");
                                    if ($stmt_waiting) {
                                        $stmt_waiting->execute();
                                        $result_waiting = $stmt_waiting->get_result();
                                        echo $result_waiting->fetch_assoc()['count'];
                                        $stmt_waiting->close();
                                    } else {
                                        echo "0";
                                    }
                                    ?>
                                </div>
                            </div>
                            <div class="col-auto">
                                <i class="fas fa-clock fa-2x text-gray-300"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Belum Selesai -->
            <div class="col-xl-3 col-md-6 mb-4">
                <div class="card border-left-info shadow h-100 py-2">
                    <div class="card-body">
                        <div class="row no-gutters align-items-center">
                            <div class="col mr-2">
                                <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Belum Selesai</div>
                                <div class="h5 mb-0 font-weight-bold text-gray-800">
                                    <?php 
                                    $stmt_not_completed = $koneksi->prepare("
                                        SELECT COUNT(DISTINCT r.no_rkm_medis) as count
                                        FROM registrasi_mcu r
                                        LEFT JOIN resume_medis rm ON r.id = rm.registrasi_mcu_id
                                        WHERE rm.registrasi_mcu_id IS NULL OR rm.is_complete = 0
                                    ");
                                    if ($stmt_not_completed) {
                                        $stmt_not_completed->execute();
                                        $result_not_completed = $stmt_not_completed->get_result();
                                        echo $result_not_completed->fetch_assoc()['count'];
                                        $stmt_not_completed->close();
                                    } else {
                                        echo "0";
                                    }
                                    ?>
                                </div>
                            </div>
                            <div class="col-auto">
                                <i class="fas fa-hourglass-half fa-2x text-gray-300"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Selesai -->
            <div class="col-xl-3 col-md-6 mb-4">
                <div class="card border-left-success shadow h-100 py-2">
                    <div class="card-body">
                        <div class="row no-gutters align-items-center">
                            <div class="col mr-2">
                                <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Selesai</div>
                                <div class="h5 mb-0 font-weight-bold text-gray-800">
                                    <?php 
                                    $stmt_completed = $koneksi->prepare("SELECT COUNT(*) as count FROM resume_medis WHERE is_complete = 1");
                                    if ($stmt_completed) {
                                        $stmt_completed->execute();
                                        $result_completed = $stmt_completed->get_result();
                                        echo $result_completed->fetch_assoc()['count'];
                                        $stmt_completed->close();
                                    } else {
                                        echo "0";
                                    }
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

        <div class="row">
            <!-- Filter Sidebar -->
            <div class="col-lg-3 mb-4" id="filterSidebar" style="display:none;">
                <div class="card shadow border-0">
                    <div class="card-header bg-primary text-white py-3">
                        <h6 class="m-0 font-weight-bold">
                            <i class="fas fa-filter mr-2"></i>Filter Data
                        </h6>
                    </div>
                    <div class="card-body">
                        <form method="get" action="" id="filterForm">
                            <div class="form-group mb-3">
                                <label for="search_name" class="small font-weight-bold text-gray-700">
                                    <i class="fas fa-search mr-1"></i>Nama Pasien
                                </label>
                                <input type="text" name="search_name" class="form-control form-control-sm" placeholder="Cari nama pasien" value="<?= htmlspecialchars($search_name) ?>">
                            </div>
                            <div class="form-group mb-3">
                                <label for="search_company" class="small font-weight-bold text-gray-700">
                                    <i class="fas fa-building mr-1"></i>Perusahaan
                                </label>
                                <input type="text" name="search_company" class="form-control form-control-sm" placeholder="Cari perusahaan" value="<?= htmlspecialchars($search_company) ?>">
                            </div>
                            <div class="form-group mb-3">
                                <label class="small font-weight-bold text-gray-700">
                                    <i class="fas fa-calendar-alt mr-1"></i>Filter Tanggal
                                </label>
                                <input type="date" name="date_from" class="form-control form-control-sm mb-2" value="<?= htmlspecialchars($date_from) ?>">
                                <input type="date" name="date_to" class="form-control form-control-sm" value="<?= htmlspecialchars($date_to) ?>">
                            </div>
                            <button type="submit" class="btn btn-primary btn-sm btn-block">
                                <i class="fas fa-check mr-1"></i>Terapkan
                            </button>
                            <a href="cek_hasil.php" class="btn btn-outline-secondary btn-sm btn-block mt-2">
                                <i class="fas fa-times mr-1"></i>Reset
                            </a>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Main Content -->
            <div class="col-lg-<?= !empty($search_name) || !empty($search_company) || !empty($date_from) || !empty($date_to) ? '9' : '12' ?>" id="mainContent">
                <!-- Active Filters Display -->
                <?php if (!empty($search_name) || !empty($search_company) || !empty($date_from) || !empty($date_to)): ?>
                <div class="alert alert-info alert-dismissible fade show" role="alert">
                    <i class="fas fa-filter mr-2"></i>Filter Aktif:
                    <?php if (!empty($search_name)): ?><span class="badge badge-primary ml-1">Nama: <?= htmlspecialchars($search_name) ?></span><?php endif; ?>
                    <?php if (!empty($search_company)): ?><span class="badge badge-primary ml-1">Perusahaan: <?= htmlspecialchars($search_company) ?></span><?php endif; ?>
                    <?php if (!empty($date_from)): ?><span class="badge badge-info ml-1">Dari: <?= date('d/m/Y', strtotime($date_from)) ?></span><?php endif; ?>
                    <?php if (!empty($date_to)): ?><span class="badge badge-success ml-1">Sampai: <?= date('d/m/Y', strtotime($date_to)) ?></span><?php endif; ?>
                    <a href="cek_hasil.php" class="ml-2 text-danger"><i class="fas fa-times-circle"></i> Hapus</a>
                </div>
                <?php endif; ?>

                <!-- Patient Cards Grid -->
                <div class="row" id="patientGrid">
                    <?php if ($result->num_rows == 0): ?>
                        <div class="col-12 text-center py-5">
                            <i class="fas fa-clipboard-list fa-4x text-gray-300 mb-3"></i>
                            <h4 class="text-gray-500">Tidak ada data pasien yang ditemukan</h4>
                            <p class="text-gray-400">Coba sesuaikan filter atau periksa kembali data Anda.</p>
                        </div>
                    <?php else: ?>
                        <?php while ($row = $result->fetch_assoc()): 
                            $patient_categories = getPatientCategories($koneksi, $row['registrasi_id'], $row['paket_id'], $row['tindakan_ids']);
                            $completion_percentage = getCompletionPercentage($koneksi, $row['registrasi_id'], $row['no_rkm_medis'], $patient_categories);
                            $foto_path = !empty($row['foto_pasien']) ? '../uploads/pasien/' . htmlspecialchars($row['foto_pasien']) : '../assets/img/default-avatar.png';
                            $has_lab = in_array('Laboratorium', $patient_categories);
                            $lab_has_result = $has_lab ? checkPemeriksaanResult($koneksi, $row['registrasi_id'], 'Laboratorium', $row['no_rkm_medis']) : false;
                            $lab_details = $has_lab ? getPemeriksaanByCategory($koneksi, $row['registrasi_id'], $row['paket_id'], $row['tindakan_ids'], 'Laboratorium') : [];
                            $has_resume = !empty($row['has_resume']);
                        ?>
                        <div class="col-xl-4 col-lg-6 col-md-6 mb-4 patient-card" data-view="grid">
                            <div class="card modern-card shadow-sm h-100 border-0">
                                <!-- Card Header with Photo -->
                                <div class="card-header-modern-with-photo">
                                    <div class="patient-photo-container">
                                        <img src="<?= $foto_path ?>" 
                                             alt="Foto <?= htmlspecialchars($row['nm_pasien']) ?>" 
                                             class="img-fluid rounded-circle patient-avatar"
                                             onerror="this.src='../assets/img/default-avatar.png'; this.nextElementSibling.style.display='flex';">
                                        <div class="avatar-placeholder-overlay" style="display: none;">
                                            <i class="fas fa-user"></i>
                                        </div>
                                    </div>
                                    <div class="patient-info">
                                        <h6 class="mb-0 font-weight-bold text-truncate"><?= htmlspecialchars($row['nm_pasien']) ?></h6>
                                        <p class="mb-0 text-white-50 small text-truncate"><?= htmlspecialchars($row['nama_perusahaan'] ?: 'Mandiri') ?></p>
                                        <p class="mb-0 text-white-50 small"><?= date('d F Y', strtotime($row['tanggal_registrasi'])) ?></p>
                                    </div>
                                    <div class="progress-badge">
                                        <span class="badge badge-<?= $completion_percentage == 100 ? 'success' : 'info' ?> badge-pill"><?= $completion_percentage ?>%</span>
                                    </div>
                                </div>
                                
                                <div class="card-body-modern">
                                    <div class="d-flex align-items-center mb-3">
                                        <div class="progress-ring mr-3">
                                            <svg class="progress-ring-svg" width="60" height="60">
                                               <circle class="progress-ring-circle-bg" stroke="#e9ecef" stroke-width="4" fill="transparent" r="26" cx="30" cy="30"/>
                                               <circle class="progress-ring-circle progress-ring-circle-<?= $completion_percentage == 100 ? 'success' : 'info' ?>" stroke-width="4" stroke-dasharray="<?= 163.36 * $completion_percentage / 100 ?> 163.36" stroke-linecap="round" fill="transparent" r="26" cx="30" cy="30"/>
                                            </svg>
                                            <div class="progress-ring-text"><?= $completion_percentage ?>%</div>
                                        </div>
                                        <div>
                                            <div class="text-uppercase small font-weight-bold text-gray-600">Progress</div>
                                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?= $completion_percentage ?>% Selesai</div>
                                        </div>
                                    </div>
                                    <div class="mb-3 text-gray-600"><i class="fas fa-id-card mr-1"></i> <?= htmlspecialchars($row['no_rkm_medis']) ?></div>
                                    
                                    <div class="action-section">
                                        <div class="d-flex justify-content-between mb-2">
                                            <small class="text-uppercase font-weight-bold">Hasil Pemeriksaan</small>
                                        </div>
                                        <div class="d-flex flex-wrap gap-1 mb-3">
                                            <?php foreach ($patient_categories as $kategori): 
                                                $has_result = checkPemeriksaanResult($koneksi, $row['registrasi_id'], $kategori, $row['no_rkm_medis']);
                                                $canDownload = $has_result && $has_resume;
                                                $isLocked = $has_result && !$has_resume;
                                            ?>
                                                <?php if ($canDownload): ?>
                                                    <a href="cetak_<?= strtolower(str_replace(' ', '_', $kategori)) ?>.php?registrasi_mcu_id=<?= $row['registrasi_id'] ?>" class="btn-modern btn-modern-available" target="_blank" title="Unduh <?= $kategori ?>">
                                                        <i class="<?= getExamIcon($kategori) ?>"></i>
                                                    </a>
                                                <?php elseif ($isLocked): ?>
                                                    <div class="btn-modern btn-modern-locked" title="Hasil <?= $kategori ?> tersedia - Menunggu Resume Medis lengkap untuk dapat diunduh">
                                                        <i class="<?= getExamIcon($kategori) ?>"></i>
                                                        <div class="lock-overlay">
                                                            <i class="fas fa-lock"></i>
                                                        </div>
                                                    </div>
                                                <?php elseif ($has_result): ?>
                                                    <div class="btn-modern btn-modern-available" title="Hasil <?= $kategori ?> tersedia">
                                                        <i class="<?= getExamIcon($kategori) ?>"></i>
                                                    </div>
                                                <?php else: ?>
                                                    <div class="btn-modern btn-modern-unavailable" title="Hasil <?= $kategori ?> belum tersedia">
                                                        <i class="<?= getExamIcon($kategori) ?>"></i>
                                                    </div>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                            
                                            <?php if ($has_lab): ?>
                                                <div class="lab-details-tooltip">
                                                    <div class="lab-details-header">
                                                        <i class="fas fa-flask mr-1"></i> Laboratorium
                                                        <?php if ($lab_has_result): ?>
                                                            <i class="fas fa-check-circle text-success ml-1"></i>
                                                        <?php else: ?>
                                                            <i class="fas fa-times-circle text-danger ml-1"></i>
                                                        <?php endif; ?>
                                                    </div>
                                                    <div class="lab-details-list">
                                                        <?php if (!empty($lab_details)): ?>
                                                            <?php foreach ($lab_details as $item): ?>
                                                                <div class="lab-detail-item"><?= htmlspecialchars($item['nama_pemeriksaan']) ?></div>
                                                            <?php endforeach; ?>
                                                        <?php else: ?>
                                                            <div class="lab-detail-item">Tidak ada pemeriksaan laboratorium</div>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                        
                                        <div class="action-divider"></div>
                                        <div class="d-flex justify-content-between align-items-center">
                                            <small class="text-uppercase font-weight-bold">Resume Medis</small>
                                            <?php if ($has_resume): ?>
                                                <a href="cetak_resume.php?registrasi_mcu_id=<?= $row['registrasi_id'] ?>" class="btn btn-success btn-sm" target="_blank">
                                                    <i class="fas fa-file-medical-alt mr-1"></i> Unduh
                                                </a>
                                            <?php else: ?>
                                                <span class="text-muted small"><i class="fas fa-clock mr-1"></i>Belum Tersedia</span>
                                            <?php endif; ?>
                                        </div>
                                        
                                        <div class="action-divider"></div>
                                        <div class="d-flex justify-content-between align-items-center">
                                            <small class="text-uppercase font-weight-bold">Detail</small>
                                            <button class="btn btn-info btn-sm view-results" data-id="<?= $row['registrasi_id'] ?>" data-norm="<?= $row['no_rkm_medis'] ?>" data-name="<?= htmlspecialchars($row['nm_pasien']) ?>">
                                                <i class="fas fa-eye mr-1"></i> Lihat
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- List View (Hidden by default) -->
                        <div class="col-12 mb-3 patient-list" data-view="list" style="display: none;">
                            <div class="card shadow-sm border-0">
                                <div class="card-body p-3">
                                    <div class="row align-items-center">
                                        <div class="col-auto">
                                            <img src="<?= $foto_path ?>" 
                                                 alt="Foto <?= htmlspecialchars($row['nm_pasien']) ?>" 
                                                 class="img-fluid rounded-circle" 
                                                 style="width: 60px; height: 60px; object-fit: cover;"
                                                 onerror="this.src='../assets/img/default-avatar.png';">
                                        </div>
                                        <div class="col-md-3">
                                            <h6 class="mb-0 font-weight-bold"><?= htmlspecialchars($row['nm_pasien']) ?></h6>
                                            <p class="mb-0 text-muted small"><?= htmlspecialchars($row['nama_perusahaan'] ?: 'Mandiri') ?></p>
                                            <p class="mb-0 text-muted small"><?= date('d F Y', strtotime($row['tanggal_registrasi'])) ?></p>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="d-flex align-items-center">
                                                <div class="progress mr-2" style="height: 10px; width: 100px;">
                                                    <div class="progress-bar bg-<?= $completion_percentage == 100 ? 'success' : 'info' ?>" role="progressbar" style="width: <?= $completion_percentage ?>%;" aria-valuenow="<?= $completion_percentage ?>" aria-valuemin="0" aria-valuemax="100"></div>
                                                </div>
                                                <span class="small font-weight-bold"><?= $completion_percentage ?>%</span>
                                            </div>
                                            <p class="mb-0 text-muted small"><?= count($patient_categories) ?> Pemeriksaan</p>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="d-flex flex-wrap gap-1">
                                                <?php foreach ($patient_categories as $kategori): 
                                                    $has_result = checkPemeriksaanResult($koneksi, $row['registrasi_id'], $kategori, $row['no_rkm_medis']);
                                                    $canDownload = $has_result && $has_resume;
                                                    $isLocked = $has_result && !$has_resume;
                                                ?>
                                                    <?php if ($canDownload): ?>
                                                        <a href="cetak_<?= strtolower(str_replace(' ', '_', $kategori)) ?>.php?registrasi_mcu_id=<?= $row['registrasi_id'] ?>" class="btn btn-sm btn-outline-primary" target="_blank" title="Unduh <?= $kategori ?>">
                                                            <i class="<?= getExamIcon($kategori) ?>"></i>
                                                        </a>
                                                    <?php elseif ($isLocked): ?>
                                                        <div class="btn btn-sm btn-outline-warning position-relative" title="Hasil <?= $kategori ?> tersedia - Menunggu Resume Medis lengkap untuk diunduh">
                                                            <i class="<?= getExamIcon($kategori) ?>"></i>
                                                            <i class="fas fa-lock position-absolute" style="top: -5px; right: -5px; font-size: 0.6rem; color: #f6c23e;"></i>
                                                        </div>
                                                    <?php elseif ($has_result): ?>
                                                        <div class="btn btn-sm btn-outline-success" title="Hasil <?= $kategori ?> tersedia">
                                                            <i class="<?= getExamIcon($kategori) ?>"></i>
                                                        </div>
                                                    <?php else: ?>
                                                        <div class="btn btn-sm btn-outline-secondary" title="Hasil <?= $kategori ?> belum tersedia">
                                                            <i class="<?= getExamIcon($kategori) ?>"></i>
                                                        </div>
                                                    <?php endif; ?>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                        <div class="col-md-2 text-right">
                                            <button class="btn btn-info btn-sm view-results" data-id="<?= $row['registrasi_id'] ?>" data-norm="<?= $row['no_rkm_medis'] ?>" data-name="<?= htmlspecialchars($row['nm_pasien']) ?>">
                                                <i class="fas fa-eye mr-1"></i> Detail
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Detail View (Hidden by default) -->
                        <div class="col-12 mb-3 patient-detail" id="details-<?= $row['registrasi_id'] ?>" style="display: none;">
                            <div class="card shadow-sm border-0">
                                <div class="card-header bg-primary text-white">
                                    <h5 class="mb-0">Detail Hasil Pemeriksaan: <?= htmlspecialchars($row['nm_pasien']) ?></h5>
                                </div>
                                <div class="card-body">
                                    <div class="row mb-4">
                                        <div class="col-md-6">
                                            <p><strong>No. RM:</strong> <?= htmlspecialchars($row['no_rkm_medis']) ?></p>
                                            <p><strong>Nama:</strong> <?= htmlspecialchars($row['nm_pasien']) ?></p>
                                            <p><strong>Jenis Kelamin:</strong> <?= htmlspecialchars($row['jk'] == 'L' ? 'Laki-laki' : 'Perempuan') ?></p>
                                        </div>
                                        <div class="col-md-6">
                                            <p><strong>Perusahaan:</strong> <?= htmlspecialchars($row['nama_perusahaan'] ?: 'Mandiri') ?></p>
                                            <p><strong>Tanggal MCU:</strong> <?= date('d F Y', strtotime($row['tanggal_registrasi'])) ?></p>
                                            <p><strong>Dokter:</strong> <?= htmlspecialchars($row['nama_dokter']) ?></p>
                                        </div>
                                    </div>
                                    
                                    <div class="row">
                                        <?php foreach ($patient_categories as $kategori): 
                                            $pemeriksaan_details = getPemeriksaanByCategory($koneksi, $row['registrasi_id'], $row['paket_id'], $row['tindakan_ids'], $kategori);
                                            $has_result = checkPemeriksaanResult($koneksi, $row['registrasi_id'], $kategori, $row['no_rkm_medis']);
                                            $canDownload = $has_result && $has_resume;
                                            $isLocked = $has_result && !$has_resume;
                                        ?>
                                            <div class="col-md-4 mb-4">
                                                <div class="card h-100 pemeriksaan-category">
                                                    <div class="card-body">
                                                        <h6 class="card-title font-weight-bold text-primary">
                                                            <?= htmlspecialchars($kategori) ?>
                                                            <?php if ($has_result): ?>
                                                                <i class="fas fa-check-circle text-success float-right"></i>
                                                            <?php else: ?>
                                                                <i class="fas fa-times-circle text-danger float-right"></i>
                                                            <?php endif; ?>
                                                        </h6>
                                                        
                                                        <?php if ($kategori == 'Laboratorium'): ?>
                                                            <div class="lab-params-container">
                                                                <div class="lab-params-header d-flex justify-content-between align-items-center mb-2">
                                                                    <span class="font-weight-bold text-gray-700 small">Parameter</span>
                                                                    <?php if ($canDownload): ?>
                                                                        <a href="cetak_laboratorium.php?registrasi_mcu_id=<?= $row['registrasi_id'] ?>&no_rkm_medis=<?= $row['no_rkm_medis'] ?>" class="btn btn-sm btn-success cetak-item" data-id="<?= $row['registrasi_id'] ?>" data-norm="<?= $row['no_rkm_medis'] ?>" data-pemeriksaan="lab" data-nama="Laboratorium" data-kategori="Laboratorium"><i class="fas fa-download"></i></a>
                                                                    <?php elseif ($isLocked): ?>
                                                                        <div class="btn btn-sm btn-warning position-relative" title="Hasil tersedia - Menunggu Resume Medis lengkap"><i class="fas fa-download"></i><i class="fas fa-lock position-absolute" style="top: -5px; right: -5px; font-size: 0.6rem; color: white;"></i></div>
                                                                    <?php elseif ($has_result): ?>
                                                                        <div class="btn btn-sm btn-success" title="Hasil tersedia"><i class="fas fa-download"></i></div>
                                                                    <?php else: ?>
                                                                        <button class="btn btn-sm btn-outline-secondary" disabled><i class="fas fa-download"></i></button>
                                                                    <?php endif; ?>
                                                                </div>
                                                                <div class="lab-params-list">
                                                                    <?php if (!empty($pemeriksaan_details)): ?>
                                                                        <?php foreach ($pemeriksaan_details as $item): ?>
                                                                            <span class="lab-param-item"><i class="fas fa-vial text-warning mr-1"></i><?= htmlspecialchars($item['nama_pemeriksaan']) ?></span>
                                                                        <?php endforeach; ?>
                                                                    <?php else: ?>
                                                                        <span class="text-muted small">Tidak ada pemeriksaan laboratorium</span>
                                                                    <?php endif; ?>
                                                                </div>
                                                            </div>
                                                        <?php else: ?>
                                                            <div class="list-group list-group-flush">
                                                                <?php if (!empty($pemeriksaan_details)): ?>
                                                                    <?php foreach ($pemeriksaan_details as $item): ?>
                                                                        <div class="d-flex justify-content-between align-items-center pemeriksaan-item">
                                                                            <span class="flex-grow-1"><i class="fas fa-file-medical text-primary mr-2"></i><?= htmlspecialchars($item['nama_pemeriksaan']) ?></span>
                                                                            <?php if ($canDownload): ?>
                                                                                <a href="cetak_<?= strtolower(str_replace(' ', '_', $kategori)) ?>.php?registrasi_mcu_id=<?= $row['registrasi_id'] ?>" class="btn btn-sm btn-success cetak-item" data-id="<?= $row['registrasi_id'] ?>" data-norm="<?= $row['no_rkm_medis'] ?>" data-pemeriksaan="<?= $item['id'] ?>" data-nama="<?= htmlspecialchars($item['nama_pemeriksaan']) ?>" data-kategori="<?= htmlspecialchars($kategori) ?>"><i class="fas fa-download"></i></a>
                                                                            <?php elseif ($isLocked): ?>
                                                                                <div class="btn btn-sm btn-warning position-relative" title="Hasil tersedia - Menunggu Resume Medis lengkap"><i class="fas fa-download"></i><i class="fas fa-lock position-absolute" style="top: -5px; right: -5px; font-size: 0.6rem; color: white;"></i></div>
                                                                            <?php elseif ($has_result): ?>
                                                                                <div class="btn btn-sm btn-success" title="Hasil tersedia"><i class="fas fa-download"></i></div>
                                                                            <?php else: ?>
                                                                                <button class="btn btn-sm btn-outline-secondary" disabled><i class="fas fa-download"></i></button>
                                                                            <?php endif; ?>
                                                                        </div>
                                                                    <?php endforeach; ?>
                                                                <?php else: ?>
                                                                    <div class="text-muted text-center py-3"><i class="fas fa-info-circle mr-2"></i>Tidak ada pemeriksaan dalam kategori ini</div>
                                                                <?php endif; ?>
                                                            </div>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                    
                                    <div class="row mt-4">
                                        <div class="col-md-12">
                                            <div class="card">
                                                <div class="card-header bg-light d-flex justify-content-between align-items-center">
                                                    <h6 class="mb-0 font-weight-bold text-primary">
                                                        <i class="fas fa-file-medical-alt mr-2"></i>Resume Medis
                                                        <?php if ($has_resume): ?>
                                                            <i class="fas fa-check-circle text-success ml-2"></i>
                                                        <?php else: ?>
                                                            <i class="fas fa-times-circle text-danger ml-2"></i>
                                                        <?php endif; ?>
                                                    </h6>
                                                    <?php if ($has_resume): ?>
                                                        <a href="cetak_resume.php?registrasi_mcu_id=<?= $row['registrasi_id'] ?>" class="btn btn-success btn-sm" target="_blank"><i class="fas fa-download mr-1"></i> Unduh Resume</a>
                                                    <?php else: ?>
                                                        <button class="btn btn-outline-secondary btn-sm" disabled><i class="fas fa-clock mr-1"></i>Belum Tersedia</button>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="card-body">
                                                    <?php if ($has_resume): ?>
                                                        <p class="mb-0">Resume medis telah lengkap dan tersedia untuk diunduh.</p>
                                                    <?php else: ?>
                                                        <p class="mb-0">Resume medis belum lengkap. Mohon lengkapi resume medis untuk memungkinkan pengunduhan hasil pemeriksaan.</p>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endwhile; ?>
                    <?php endif; ?>
                </div>

                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                <nav aria-label="Page navigation" class="mt-4">
                    <ul class="pagination justify-content-center">
                        <?php 
                        $params = $_GET;
                        unset($params['page']);
                        $query_string = !empty($params) ? '&' . http_build_query($params) : '';
                        ?>
                        <?php if ($page > 1): ?>
                            <li class="page-item"><a class="page-link" href="?page=<?= $page - 1 ?><?= $query_string ?>" aria-label="Previous"><span aria-hidden="true">&laquo;</span></a></li>
                        <?php endif; ?>
                        <?php 
                        $max_links = 5;
                        $start = max(1, $page - floor($max_links / 2));
                        $end = min($total_pages, $start + $max_links - 1);
                        if ($start > 1) { echo '<li class="page-item"><a class="page-link" href="?page=1' . $query_string . '">1</a></li>'; if ($start > 2) echo '<li class="page-item disabled"><span class="page-link">...</span></li>'; }
                        for ($i = $start; $i <= $end; $i++): ?>
                            <li class="page-item <?= ($i == $page) ? 'active' : '' ?>"><a class="page-link" href="?page=<?= $i ?><?= $query_string ?>"><?= $i ?></a></li>
                        <?php endfor; ?>
                        <?php if ($end < $total_pages): ?>
                            <?php if ($end < $total_pages - 1): ?><li class="page-item disabled"><span class="page-link">...</span></li><?php endif; ?>
                            <li class="page-item"><a class="page-link" href="?page=<?= $total_pages ?><?= $query_string ?>"><?= $total_pages ?></a></li>
                        <?php endif; ?>
                        <?php if ($page < $total_pages): ?>
                            <li class="page-item"><a class="page-link" href="?page=<?= $page + 1 ?><?= $query_string ?>" aria-label="Next"><span aria-hidden="true">&raquo;</span></a></li>
                        <?php endif; ?>
                    </ul>
                </nav>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <!-- /.container-fluid -->
</div>
<!-- End of Main Content -->

<?php 
function getExamIcon($kategori) {
    $kategori_lower = strtolower($kategori);
    if ($kategori_lower == 'pemeriksaan fisik') return 'fas fa-stethoscope';
    if ($kategori_lower == 'laboratorium') return 'fas fa-flask';
    if ($kategori_lower == 'radiologi') return 'fas fa-x-ray';
    if ($kategori_lower == 'ekg') return 'fas fa-heartbeat';
    if ($kategori_lower == 'spirometri') return 'fas fa-lungs';
    if ($kategori_lower == 'audiometri') return 'fas fa-assistive-listening-systems';
    if ($kategori_lower == 'treadmil') return 'fas fa-running';
    if ($kategori_lower == 'napfa') return 'fas fa-dumbbell';
    if ($kategori_lower == 'screening srq 20' || $kategori_lower == 'screening srq 29') return 'fas fa-clipboard-check';
    if ($kategori_lower == 'kardiovaskular') return 'fas fa-heart';
    if ($kategori_lower == 'screening stress kerja') return 'fas fa-brain';
    if ($kategori_lower == 'pemeriksaan gigi') return 'fas fa-tooth';
    return 'fas fa-file-medical';
}
require_once 'footer_dokter.php'; 
$koneksi->close(); 
?>

<style>
/* =============================================================================
   UI STYLES - VERSI SEDERHANA & STABIL
   Fokus: Menghilangkan efek zoom/goyang dan transisi yang berlebihan.
   ============================================================================= */

body { 
    background-color: #f8f9fc; 
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; 
    color: #333;
}

/* --- Modern Card --- */
.modern-card {
    background: #fff;
    border-radius: 12px;
    border: 1px solid #e9ecef;
    /* HAPUS transisi untuk mencegah efek goyang saat load */
    transition: box-shadow 0.2s ease, transform 0.2s ease; 
    overflow: hidden;
    box-shadow: 0 2px 4px rgba(0,0,0,0.06);
}
.modern-card:hover {
    /* Gunakan transform yang lebih sederhana */
    transform: translateY(-2px); 
    box-shadow: 0 8px 16px rgba(0, 0, 0, 0.08);
    border-color: #4e73df;
}
.modern-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 4px;
    background: linear-gradient(90deg, #667eea, #764ba2);
    opacity: 0;
    transition: opacity 0.3s ease;
}
.modern-card:hover::before { opacity: 1; }

/* --- Card Header --- */
.card-header-modern-with-photo {
    padding: 1.5rem 1.5rem 1rem 1.5rem;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    display: flex;
    align-items: center;
    gap: 1rem;
}
.patient-photo-container { position: relative; flex-shrink: 0; }
.patient-avatar {
    width: 70px;
    height: 70px;
    object-fit: cover;
    border: 4px solid rgba(255, 255, 255, 0.4);
    box-shadow: 0 4px 8px rgba(0,0,0,0.1);
    /* HAPUS properti yang menyebabkan masalah */
    /* will-change: transform; transform: translateZ(0); backface-visibility: hidden; */
}
.avatar-placeholder-overlay {
    position: absolute;
    top: 0;
    left: 0;
    width: 70px;
    height: 70px;
    background-color: rgba(0,0,0,0.5);
    border-radius: 50%;
    display: none;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 1.5rem;
    z-index: 2;
    opacity: 0;
    transition: opacity 0.3s ease-in-out;
}
.avatar-placeholder-overlay[style*="display: flex"] { opacity: 1; }
.patient-info { flex-grow: 1; min-width: 0; }
.patient-info h6 { font-size: 1.1rem; font-weight: 700; color: #fff; line-height: 1.2; }
.patient-info p { font-size: 0.85rem; color: rgba(255, 255, 255, 0.9); line-height: 1.3; }
.text-truncate { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.progress-badge { flex-shrink: 0; }

/* --- Card Body --- */
.card-body-modern { padding: 0 1.5rem 1.5rem 1.5rem; }

/* --- Progress Ring --- */
.progress-ring { position: relative; }
.progress-ring-svg { transform: rotate(-90deg); }
.progress-ring-circle { transition: stroke-dasharray 0.5s ease; }
.progress-ring-circle-info { stroke: #4e73df; }
.progress-ring-circle-success { stroke: #1cc88a; }
.progress-ring-text {
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    font-size: 0.9rem;
    font-weight: 700;
    color: #5a5c69;
}

/* --- Action Section --- */
.action-section { border-top: 1px solid #e9ecef; padding-top: 1rem; margin-top: 1rem; }

/* --- Modern Button --- */
.btn-modern {
    width: 42px;
    height: 42px;
    border-radius: 10px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 1rem;
    /* Sederhanakan transisi */
    transition: background-color 0.2s ease, color 0.2s ease, transform 0.2s ease, box-shadow 0.2s ease;
    border: none;
    position: relative;
    overflow: hidden;
}
.btn-modern-available { background-color: #e7f3ff; color: #0056b3; }
.btn-modern-available:hover {
    background-color: #0056b3;
    color: #fff;
    transform: scale(1.05); /* Efek scale yang halus */
    box-shadow: 0 4px 8px rgba(0,86,179,0.25);
}
.btn-modern-unavailable { background-color: #f8f9fa; color: #adb5bd; cursor: not-allowed; }
.btn-modern-locked { background-color: #fff3cd; color: #856404; cursor: pointer; border: 1px solid #ffeaa7; }
.btn-modern-locked:hover {
    background-color: #ffeaa7;
    transform: scale(1.05);
    box-shadow: 0 4px 8px rgba(133,100,4,0.2);
}
.btn-modern-info { background-color: #d1ecf1; color: #0c5460; cursor: pointer; }
.btn-modern-info:hover {
    background-color: #0c5460;
    color: #fff;
    transform: scale(1.05);
    box-shadow: 0 4px 8px rgba(12,84,96,0.3);
}
.lock-overlay {
    position: absolute;
    top: 0;
    right: 0;
    background-color: rgba(245, 158, 11, 0.9);
    color: white;
    width: 18px;
    height: 18px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 0.7rem;
    box-shadow: 0 2px 4px rgba(0,0,0,0.2);
}
.action-divider { height: 1px; background: linear-gradient(to right, transparent, #dee2e6, transparent); margin: 1rem 0; }

/* --- Lab Details Tooltip --- */
.lab-button { position: relative; }
.lab-details-tooltip {
    position: absolute;
    top: 50px;
    left: 0;
    background-color: rgba(0, 0, 0, 0.9);
    color: white;
    border-radius: 8px;
    padding: 10px;
    z-index: 1000;
    width: 220px;
    opacity: 0;
    visibility: hidden;
    transition: opacity 0.3s, visibility 0.3s;
    box-shadow: 0 5px 15px rgba(0, 0, 0, 0.3);
}
.lab-button:hover .lab-details-tooltip { opacity: 1; visibility: visible; }
.lab-details-header { font-weight: bold; margin-bottom: 8px; padding-bottom: 5px; border-bottom: 1px solid rgba(255, 255, 255, 0.2); display: flex; align-items: center; justify-content: space-between; }
.lab-details-list { max-height: 150px; overflow-y: auto; }
.lab-detail-item { font-size: 0.75rem; padding: 2px 0; opacity: 0.8; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

/* --- Detail View Styles --- */
.pemeriksaan-category {
    background-color: #fff;
    border-radius: 8px;
    box-shadow: 0 0.15rem 1.75rem 0 rgba(58,59,69,.1);
    /* Sederhanakan transisi */
    transition: box-shadow 0.2s ease, transform 0.2s ease;
    height: 100%;
    min-height: 200px;
}
.pemeriksaan-category:hover {
    transform: translateY(-2px);
    box-shadow: 0 0.2rem 1.5rem 0 rgba(58,59,69,.12);
}
.pemeriksaan-category .card-title {
    color: #4e73df;
    font-weight: 600;
    margin-bottom: 0.75rem;
    padding-bottom: 0.5rem;
    border-bottom: 1px solid #e3e6f0;
    font-size: 0.9rem;
}
.pemeriksaan-item {
    border-radius: 0.35rem;
    transition: background-color 0.2s ease, border-left-color 0.2s ease;
    border-left: 3px solid transparent;
    display: block;
    padding: 0.4rem 0.6rem;
    margin-bottom: 0.2rem;
    background-color: #fff;
    font-size: 0.8rem;
}
.pemeriksaan-item:hover {
    background-color: #f8f9fc;
    border-left-color: #4e73df;
}
.pemeriksaan-item i { transition: transform 0.2s ease; font-size: 0.8rem; }
.pemeriksaan-item:hover i { transform: scale(1.1); }

/* --- Lab Params Container --- */
.lab-params-container {
    background-color: #f8f9fc;
    border-radius: 8px;
    padding: 0.5rem;
    border: 1px solid #e3e6f0;
    height: 100%;
    min-height: 120px;
    display: flex;
    flex-direction: column;
}
.lab-params-header { margin-bottom: 0.4rem; padding-bottom: 0.4rem; border-bottom: 1px solid #e3e6f0; }
.lab-params-list { display: flex; flex-wrap: wrap; gap: 0.2rem; flex-grow: 1; overflow-y: auto; max-height: 80px; }
.lab-param-item {
    background-color: #fff;
    border: 1px solid #e3e6f0;
    border-radius: 8px;
    padding: 0.1rem 0.4rem;
    font-size: 0.6rem;
    color: #5a5c69;
    display: inline-flex;
    align-items: center;
    transition: background-color 0.2s ease, color 0.2s ease, border-color 0.2s ease;
    line-height: 1.1;
}
.lab-param-item:hover {
    background-color: #4e73df;
    color: white;
    border-color: #4e73df;
}
.lab-param-item i { margin-right: 0.15rem; color: #858796; font-size: 0.55rem; transition: color 0.2s ease; }
.lab-param-item:hover i { color: white; }

/* --- Responsive --- */
@media (max-width:768px) {
    .card-header-modern-with-photo { flex-direction: column; text-align: center; gap: 0.75rem; }
    .patient-info { min-width: auto; }
    .progress-badge { align-self: center; }
    .lab-details-tooltip { width: 180px; font-size: 0.7rem; }
    .lab-params-list { gap: 0.15rem; max-height: 60px; }
    .lab-param-item { font-size: 0.55rem; padding: 0.08rem 0.3rem; }
    .pemeriksaan-category { min-height: 180px; }
    .pemeriksaan-category .card-title { font-size: 0.85rem; }
    .pemeriksaan-item { font-size: 0.75rem; padding: 0.3rem 0.5rem; }
}
</style>

<script>
 $(document).ready(function() {
    // Toggle filter sidebar
    $('#toggleFilter').on('click', function() {
        const sidebar = $('#filterSidebar');
        const mainContent = $('#mainContent');
        
        if (sidebar.is(':visible')) {
            sidebar.slideUp(300, function() {
                mainContent.removeClass('col-lg-9').addClass('col-lg-12');
            });
        } else {
            sidebar.slideDown(300, function() {
                mainContent.removeClass('col-lg-12').addClass('col-lg-9');
            });
        }
    });

    // Show filter sidebar if filters are active
    <?php if (!empty($search_name) || !empty($search_company) || !empty($date_from) || !empty($date_to)): ?>
        $('#filterSidebar').show();
        $('#mainContent').removeClass('col-lg-12').addClass('col-lg-9');
    <?php endif; ?>
    
    // Toggle between grid and list view
    $('#toggleView').on('click', function() {
        $('.patient-card').show();
        $('.patient-list').hide();
        $('.patient-detail').hide();
        $(this).addClass('active').removeClass('btn-outline-secondary').addClass('btn-primary');
        $('#toggleList').removeClass('active').removeClass('btn-primary').addClass('btn-outline-secondary');
    });
    
    $('#toggleList').on('click', function() {
        $('.patient-card').hide();
        $('.patient-list').show();
        $('.patient-detail').hide();
        $(this).addClass('active').removeClass('btn-outline-secondary').addClass('btn-primary');
        $('#toggleView').removeClass('active').removeClass('btn-primary').addClass('btn-outline-secondary');
    });
    
    // Set default view
    $('#toggleView').addClass('active').removeClass('btn-outline-secondary').addClass('btn-primary');
    
    // View results toggle
    $('.view-results').on('click', function(){
        const patientId = $(this).data('id');
        const detailRow = $('#details-' + patientId);
        
        $('.patient-detail').not(detailRow).slideUp();
        detailRow.slideToggle();
        
        if (detailRow.is(':visible')) {
            $('html, body').animate({ scrollTop: detailRow.offset().top - 100 }, 500);
        }
    });

    // Handle click on locked buttons
    $('.btn-modern-locked').on('click', function() {
        Swal.fire({
            title: 'Menunggu Resume Medis Lengkap',
            html: `Hasil pemeriksaan telah tersedia.<br><br>Pengunduhan dapat dilakukan setelah <strong>Resume Medis</strong> lengkap (termasuk anjuran) selesai disusun oleh tim medis.`,
            icon: 'info',
            confirmButtonColor: '#4e73df',
            confirmButtonText: 'Mengerti'
        });
    });

    // Handle cetak item click
    $('.cetak-item').on('click', function(e){
        e.preventDefault();
        const originalHtml = $(this).html();
        $(this).html('<i class="fas fa-spinner fa-spin"></i>');
        $(this).prop('disabled', true);
        
        let fileUrl = $(this).attr('href');
        window.open(fileUrl, '_blank');
        
        setTimeout(() => {
            $(this).html(originalHtml);
            $(this).prop('disabled', false);
        }, 1000);
    });
});
</script>

<?php if (!strpos(file_get_contents('header_dokter.php'), 'sweetalert')): ?>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@10"></script>
<?php endif; ?>
