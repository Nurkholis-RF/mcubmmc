<?php
// 1. INITIALIZATION AND SECURITY
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'perusahaan') {
    header("Location: ../login.php");
    exit;
}

// 2. DATABASE CONNECTION
require_once '../conf/koneksi.php';

// 3. GET COMPANY DATA SAFELY
 $company_id = $_SESSION['company_id'] ?? 'P001';
 $company_name = $_SESSION['company_name'] ?? 'Perusahaan';

// 4. PROCESS FILTERS
 $search = isset($_GET['search']) ? $koneksi->real_escape_string(trim($_GET['search'])) : '';
 $filter_tanggal = isset($_GET['filter_tanggal']) ? $_GET['filter_tanggal'] : '';
 $filter_bulan = isset($_GET['filter_bulan']) ? $_GET['filter_bulan'] : '';
 $filter_tahun = isset($_GET['filter_tahun']) ? $_GET['filter_tahun'] : '';
 $filter_status = isset($_GET['filter_status']) ? $_GET['filter_status'] : '';

// Pagination settings
 $per_page = 25; // Sesuai permintaan awal
 $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($page < 1) $page = 1;
 $offset = ($page - 1) * $per_page;

// 5. GET ALL MCU REGISTRATIONS WITH DETAILS
 $registrations = [];
// Base query
 $query = "SELECT SQL_CALC_FOUND_ROWS 
         rm.id,
         rm.no_rkm_medis,
         p.nm_pasien,
         p.no_ktp,
         p.no_tlp,
         p.nip,
         p.foto_pasien,
         rm.tanggal,
         rm.paket_id,
         pk.nama_paket,
         rm.tindakan_ids
       FROM registrasi_mcu rm
       JOIN pasien p ON CONVERT(rm.no_rkm_medis USING utf8) = CONVERT(p.no_rkm_medis USING utf8) 
       LEFT JOIN paket pk ON rm.paket_id = pk.id
       WHERE rm.kode_perusahaan = ?";

// Add search conditions
if (!empty($search)) {
    $query .= " AND (rm.no_rkm_medis LIKE ? OR p.nm_pasien LIKE ? OR p.no_ktp LIKE ? OR p.no_tlp LIKE ? OR p.nip LIKE ?)";
}

// Add date filter conditions
if (!empty($filter_tanggal)) {
    $query .= " AND DATE(rm.tanggal) = ?";
}
if (!empty($filter_bulan)) {
    $query .= " AND MONTH(rm.tanggal) = ?";
}
if (!empty($filter_tahun)) {
    $query .= " AND YEAR(rm.tanggal) = ?";
}

// Add status filter conditions
if (!empty($filter_status)) {
    if ($filter_status == 'completed') {
        $query .= " AND EXISTS (SELECT 1 FROM resume_medis res WHERE res.registrasi_mcu_id = rm.id AND res.anjuran IS NOT NULL AND res.anjuran != '')";
    } elseif ($filter_status == 'in_progress') {
        $query .= " AND (NOT EXISTS (SELECT 1 FROM resume_medis res WHERE res.registrasi_mcu_id = rm.id) OR EXISTS (SELECT 1 FROM resume_medis res WHERE res.registrasi_mcu_id = rm.id AND (res.anjuran IS NULL OR res.anjuran = '')))";
    }
}

 $query .= " ORDER BY rm.tanggal DESC, rm.created_at DESC LIMIT ?, ?";

 $stmt = $koneksi->prepare($query);
if ($stmt) {
    // Bind parameters dynamically
    $types = 's';
    $params = [$company_id];

    if (!empty($search)) {
        $search_term = "%$search%";
        $types .= 'sssss';
        array_push($params, $search_term, $search_term, $search_term, $search_term, $search_term);
    }
    if (!empty($filter_tanggal)) {
        $types .= 's';
        $params[] = $filter_tanggal;
    }
    if (!empty($filter_bulan)) {
        $types .= 's';
        $params[] = $filter_bulan;
    }
    if (!empty($filter_tahun)) {
        $types .= 's';
        $params[] = $filter_tahun;
    }
    
    $types .= 'ii';
    $params[] = $offset;
    $params[] = $per_page;

    $stmt->bind_param($types, ...$params);
    
    if ($stmt->execute()) {
        $registrations = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    } else {
        error_log("Error executing registration query: " . $stmt->error);
    }
    $stmt->close();
} else {
    error_log("Error preparing registration query: " . $koneksi->error);
}

// Get total rows for pagination
 $total_rows_result = $koneksi->query("SELECT FOUND_ROWS() AS total");
 $total_rows = $total_rows_result->fetch_assoc()['total'];
 $total_pages = ceil($total_rows / $per_page);

// Get all registrations for statistics
 $all_registrations_stats = [];
 $query_all_stats = "SELECT 
             rm.id,
             rm.no_rkm_medis,
             p.nm_pasien,
             p.no_ktp,
             p.no_tlp,
             p.nip,
             p.foto_pasien,
             rm.tanggal,
             rm.paket_id,
             pk.nama_paket,
             rm.tindakan_ids
           FROM registrasi_mcu rm
           JOIN pasien p ON CONVERT(rm.no_rkm_medis USING utf8) = CONVERT(p.no_rkm_medis USING utf8) 
           LEFT JOIN paket pk ON rm.paket_id = pk.id
           WHERE rm.kode_perusahaan = ?
           ORDER BY rm.tanggal DESC, rm.created_at DESC";

 $stmt_all_stats = $koneksi->prepare($query_all_stats);
if ($stmt_all_stats) {
    $stmt_all_stats->bind_param("s", $company_id);
    
    if ($stmt_all_stats->execute()) {
        $all_registrations_stats = $stmt_all_stats->get_result()->fetch_all(MYSQLI_ASSOC);
    } else {
        error_log("Error executing all registration stats query: " . $stmt_all_stats->error);
    }
    $stmt_all_stats->close();
} else {
    error_log("Error preparing all registration stats query: " . $koneksi->error);
}

// --- HELPER FUNCTIONS ---

// Function to get procedure names and categories
function getProcedureDetails($koneksi, $procedure_ids) {
    if (empty($procedure_ids)) return [];
    $ids = array_map('intval', $procedure_ids);
    $query = "SELECT id, nama_tindakan, kategori FROM tindakan WHERE id IN (" . implode(',', $ids) . ")";
    $stmt = $koneksi->prepare($query);
    if ($stmt) {
        if ($stmt->execute()) {
            $result = $stmt->get_result();
            $procedures = [];
            while ($row = $result->fetch_assoc()) {
                $procedures[] = $row;
            }
            return $procedures;
        }
        $stmt->close();
    }
    return [];
}

// Function to get package procedures
function getPackageProcedures($koneksi, $package_id) {
    $query = "SELECT t.id, t.nama_tindakan, t.kategori 
              FROM paket_detail pd
              JOIN tindakan t ON pd.tindakan_id = t.id
              WHERE pd.paket_id = ?";
    $stmt = $koneksi->prepare($query);
    if ($stmt) {
        $stmt->bind_param("i", $package_id);
        if ($stmt->execute()) {
            $result = $stmt->get_result();
            $procedures = [];
            while ($row = $result->fetch_assoc()) {
                $procedures[] = $row;
            }
            return $procedures;
        }
        $stmt->close();
    }
    return [];
}

// FUNGSI UNTUK MENDAPATKAN STATUS SETIAP PEMERIKSAAN
function getDetailedExaminationStatus($koneksi, $registrasi_id, $no_rkm_medis) {
    $exam_status = [];
    $exams = [
        'soap' => ['table' => 'soap', 'id_col' => 'registrasi_mcu_id', 'name' => 'Pemeriksaan Fisik', 'icon' => 'fas fa-stethoscope', 'file' => 'cetak_soap_perusahaan.php'],
        'lab' => ['table' => 'hasil_laboratorium', 'id_col' => 'no_rekam_medis', 'name' => 'Lab', 'icon' => 'fas fa-flask', 'file' => 'cetak_hasil_lab_perusahaan.php'],
        'rad' => ['table' => 'radiologi', 'id_col' => 'registrasi_mcu_id', 'name' => 'Radiologi', 'icon' => 'fas fa-x-ray', 'file' => 'cetak_radiologi_perusahaan.php'],
        'ekg' => ['table' => 'ekg', 'id_col' => 'registrasi_mcu_id', 'name' => 'EKG', 'icon' => 'fas fa-heartbeat', 'file' => 'cetak_ekg_perusahaan.php'],
        'spiro' => ['table' => 'spirometri', 'id_col' => 'registrasi_mcu_id', 'name' => 'Spirometri', 'icon' => 'fas fa-lungs', 'file' => 'cetak_spirometri_perusahaan.php'],
        'treadmill' => ['table' => 'treadmill', 'id_col' => 'registrasi_mcu_id', 'name' => 'Treadmill', 'icon' => 'fas fa-running', 'file' => 'cetak_treadmill_perusahaan.php'],
        'audiometri' => ['table' => 'audiometri', 'id_col' => 'registrasi_mcu_id', 'name' => 'Audiometri', 'icon' => 'fas fa-assistive-listening-systems', 'file' => 'cetak_audiometri_perusahaan.php'],
        'srq20' => ['table' => 'srq20', 'id_col' => 'registrasi_mcu_id', 'name' => 'SRQ-20', 'icon' => 'fas fa-clipboard-check', 'file' => 'cetak_srq20_perusahaan.php'],
        'srq29' => ['table' => 'srq29', 'id_col' => 'registrasi_mcu_id', 'name' => 'SRQ-29', 'icon' => 'fas fa-clipboard-check', 'file' => 'cetak_srq29_perusahaan.php'],
        'cardio' => ['table' => 'cardiovascular_scores', 'id_col' => 'registrasi_mcu_id', 'name' => 'Cardio', 'icon' => 'fas fa-heart', 'file' => 'cetak_cardiovascular_perusahaan.php'],
        'napfa' => ['table' => 'napfa_results', 'id_col' => 'registrasi_mcu_id', 'name' => 'Napfa', 'icon' => 'fas fa-dumbbell', 'file' => 'cetak_napfa_perusahaan.php'],
    ];

    foreach ($exams as $key => $exam) {
        $id_value = ($exam['id_col'] === 'no_rekam_medis') ? $no_rkm_medis : $registrasi_id;
        $query_check = "SELECT COUNT(*) as count FROM " . $exam['table'] . " WHERE " . $exam['id_col'] . " = ?";
        $stmt_check = $koneksi->prepare($query_check);
        if ($stmt_check) {
            $stmt_check->bind_param("s", $id_value);
            $stmt_check->execute();
            $result_check = $stmt_check->get_result()->fetch_assoc();
            $stmt_check->close();
            
            $exam_status[$key] = [
                'available' => $result_check['count'] > 0,
                'name' => $exam['name'],
                'icon' => $exam['icon'],
                'file' => $exam['file']
            ];
        }
    }
    
    // Check resume separately with validation for anjuran field
    $stmt_resume = $koneksi->prepare("SELECT anjuran FROM resume_medis WHERE registrasi_mcu_id = ?");
    if ($stmt_resume) {
        $stmt_resume->bind_param("i", $registrasi_id);
        $stmt_resume->execute();
        $result_resume = $stmt_resume->get_result()->fetch_assoc();
        $stmt_resume->close();
        
        // Resume dianggap lengkap hanya jika ada dan kolom anjuran tidak kosong
        $exam_status['resume'] = $result_resume && !empty($result_resume['anjuran']);
    }

    return $exam_status;
}

// Function to get requested exam types based on procedures
function getRequestedExamTypes($procedures) {
    $category_to_exam = [
        'Pemeriksaan Fisik' => 'soap', 'Laboratorium' => 'lab', 'Radiologi' => 'rad',
        'EKG' => 'ekg', 'Spirometri' => 'spiro', 'Treadmil' => 'treadmill',
        'Audiometri' => 'audiometri', 'SRQ20' => 'srq20', 'SRQ29' => 'srq29',
        'Cardiovascular' => 'cardio', 'Napfa' => 'napfa', 'SDSK' => 'sdsk'
    ];
    $requested_exams = [];
    foreach ($procedures as $procedure) {
        $kategori = $procedure['kategori'];
        if ($kategori && isset($category_to_exam[$kategori])) {
            $requested_exams[] = $category_to_exam[$kategori];
        }
    }
    return array_unique($requested_exams);
}

// 6. HTML TEMPLATE INCLUDES
require_once 'header_perusahaan.php';
require_once 'sidebar_perusahaan.php';
require_once 'navbar_perusahaan.php';
?>

<!-- Begin Page Content -->
<div class="container-fluid">
    <!-- Page Heading -->
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">
            <i class="fas fa-download mr-2"></i>Unduh Hasil MCU
        </h1>
        <div class="d-flex gap-2">
            <button class="btn btn-outline-secondary btn-sm" id="toggleView">
                <i class="fas fa-th-large mr-1"></i>Grid
            </button>
            <button class="btn btn-outline-secondary btn-sm" id="toggleList">
                <i class="fas fa-list mr-1"></i>List
            </button>
            <button class="btn btn-primary btn-sm" id="toggleAdvancedFilters">
                <i class="fas fa-filter mr-1"></i>Filter Lanjutan
            </button>
        </div>
    </div>

    <!-- Statistics Cards -->
    <div class="row mb-4">
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-primary shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Total Registrasi</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?= count($all_registrations_stats) ?></div>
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
                            <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Selesai</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?php 
                                $completed_count = 0;
                                foreach ($all_registrations_stats as $reg) {
                                    $procedures = $reg['paket_id'] ? getPackageProcedures($koneksi, $reg['paket_id']) : getProcedureDetails($koneksi, explode(',', $reg['tindakan_ids']));
                                    $requested_exam_keys = getRequestedExamTypes($procedures);
                                    $exam_status = getDetailedExaminationStatus($koneksi, $reg['id'], $reg['no_rkm_medis']);
                                    
                                    $available_exams = 0;
                                    foreach ($requested_exam_keys as $key) { 
                                        if (isset($exam_status[$key]) && $exam_status[$key]['available']) $available_exams++; 
                                    }
                                    $total_requested_exams = count($requested_exam_keys);
                                    $progress_percentage = $total_requested_exams > 0 ? round(($available_exams / $total_requested_exams) * 100) : 0;
                                    
                                    if ($progress_percentage == 100 && $exam_status['resume']) $completed_count++;
                                }
                                echo $completed_count;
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

        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-info shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Dalam Proses</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?= count($all_registrations_stats) - $completed_count ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-clock fa-2x text-gray-300"></i>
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
                            <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Tingkat Penyelesaian</div>
                            <div class="row no-gutters align-items-center">
                                <div class="col-auto">
                                    <div class="h5 mb-0 mr-2 font-weight-bold text-gray-800">
                                        <?php 
                                        if (count($all_registrations_stats) > 0) {
                                            $completion_rate = round(($completed_count / count($all_registrations_stats)) * 100);
                                            echo $completion_rate . '%';
                                        } else {
                                            echo '0%';
                                        }
                                        ?>
                                    </div>
                                </div>
                                <div class="col">
                                    <div class="progress progress-sm mr-2">
                                        <div class="progress-bar bg-warning" role="progressbar" style="width: <?= $completion_rate ?? 0 ?>%" aria-valuenow="<?= $completion_rate ?? 0 ?>" aria-valuemin="0" aria-valuemax="100"></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-chart-pie fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Search and Filter Form -->
    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">Pencarian dan Filter Data</h6>
        </div>
        <div class="card-body">
            <form method="GET" action="">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="search" class="form-label font-weight-bold">Pencarian</label>
                        <div class="input-group">
                            <input type="text" class="form-control" placeholder="Cari berdasarkan No RM, Nama, NIP, No KTP, atau No Telepon..." 
                                   name="search" value="<?= htmlspecialchars($search) ?>">
                            <div class="input-group-append">
                                <button class="btn btn-primary" type="submit">
                                    <i class="fas fa-search"></i> Cari
                                </button>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 mb-3">
                        <label for="filter_status" class="form-label font-weight-bold">Status</label>
                        <select name="filter_status" class="form-control">
                            <option value="">Semua Status</option>
                            <option value="completed" <?= $filter_status == 'completed' ? 'selected' : '' ?>>Selesai</option>
                            <option value="in_progress" <?= $filter_status == 'in_progress' ? 'selected' : '' ?>>Dalam Proses</option>
                        </select>
                    </div>
                    <div class="col-md-3 mb-3">
                        <label for="filter_tanggal" class="form-label font-weight-bold">Tanggal</label>
                        <input type="date" name="filter_tanggal" class="form-control" value="<?= htmlspecialchars($filter_tanggal) ?>">
                    </div>
                </div>
                
                <!-- Additional Filters (Hidden by default) -->
                <div class="row" id="additionalFilters" style="display: none;">
                    <div class="col-md-4 mb-3">
                        <label for="filter_bulan" class="form-label font-weight-bold">Bulan</label>
                        <select name="filter_bulan" class="form-control">
                            <option value="">Semua Bulan</option>
                            <?php for ($i = 1; $i <= 12; $i++): ?>
                                <option value="<?= $i ?>" <?= ($filter_bulan == $i) ? 'selected' : '' ?>><?= date('F', mktime(0, 0, 0, $i, 1)) ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label for="filter_tahun" class="form-label font-weight-bold">Tahun</label>
                        <select name="filter_tahun" class="form-control">
                            <option value="">Semua Tahun</option>
                            <?php for ($i = date('Y'); $i >= date('Y') - 5; $i--): ?>
                                <option value="<?= $i ?>" <?= ($filter_tahun == $i) ? 'selected' : '' ?>><?= $i ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="col-md-4 mb-3 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-filter"></i> Terapkan Filter
                        </button>
                        <a href="download_hasil_mcu.php" class="btn btn-outline-secondary ml-2">
                            <i class="fas fa-times"></i> Reset
                        </a>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Active Filters Display -->
    <?php if (!empty($search) || !empty($filter_tanggal) || !empty($filter_bulan) || !empty($filter_tahun) || !empty($filter_status)): ?>
    <div class="alert alert-info alert-dismissible fade show" role="alert">
        <i class="fas fa-filter mr-2"></i><strong>Filter Aktif:</strong>
        <?php if (!empty($search)): ?><span class="badge badge-primary ml-1">Pencarian: <?= htmlspecialchars($search) ?></span><?php endif; ?>
        <?php if (!empty($filter_tanggal)): ?><span class="badge badge-primary ml-1">Tanggal: <?= date('d/m/Y', strtotime($filter_tanggal)) ?></span><?php endif; ?>
        <?php if (!empty($filter_bulan)): ?><span class="badge badge-info ml-1">Bulan: <?= date('F', mktime(0, 0, 0, $filter_bulan, 1)) ?></span><?php endif; ?>
        <?php if (!empty($filter_tahun)): ?><span class="badge badge-success ml-1">Tahun: <?= $filter_tahun ?></span><?php endif; ?>
        <?php if (!empty($filter_status)): ?><span class="badge badge-secondary ml-1">Status: <?= $filter_status == 'completed' ? 'Selesai' : 'Dalam Proses' ?></span><?php endif; ?>
        <a href="download_hasil_mcu.php" class="btn btn-sm btn-outline-danger ml-2">
            <i class="fas fa-times mr-1"></i> Hapus Filter
        </a>
    </div>
    <?php endif; ?>

    <!-- Patient Cards Grid -->
    <div class="row" id="patientGrid">
        <?php if (empty($registrations)): ?>
            <div class="col-12 text-center py-5">
                <i class="fas fa-clipboard-list fa-4x text-gray-300 mb-3"></i>
                <h4 class="text-gray-500">Belum ada data registrasi MCU</h4>
                <p class="text-gray-400">Coba sesuaikan filter atau periksa kembali data Anda.</p>
            </div>
        <?php else: ?>
            <?php foreach ($registrations as $index => $reg): 
                $procedures = $reg['paket_id'] ? getPackageProcedures($koneksi, $reg['paket_id']) : getProcedureDetails($koneksi, explode(',', $reg['tindakan_ids']));
                $requested_exam_keys = getRequestedExamTypes($procedures);
                $exam_status = getDetailedExaminationStatus($koneksi, $reg['id'], $reg['no_rkm_medis']);
                
                $available_exams = 0;
                foreach ($requested_exam_keys as $key) { if (isset($exam_status[$key]) && $exam_status[$key]['available']) $available_exams++; }
                $total_requested_exams = count($requested_exam_keys);
                $progress_percentage = $total_requested_exams > 0 ? round(($available_exams / $total_requested_exams) * 100) : 0;

                // Path untuk foto pasien
                $foto_path = !empty($reg['foto_pasien']) ? '../uploads/pasien/' . htmlspecialchars($reg['foto_pasien']) : '../assets/img/default-avatar.png';
            ?>
            <div class="col-xl-4 col-lg-6 col-md-6 mb-4 patient-card" data-view="grid">
                <div class="card modern-card shadow-sm h-100 border-0">
                    <!-- Card Header with Photo -->
                    <div class="card-header-modern-with-photo">
                        <div class="patient-photo-container">
                            <img src="<?= $foto_path ?>" 
                                 alt="Foto <?= htmlspecialchars($reg['nm_pasien']) ?>" 
                                 class="img-fluid rounded-circle patient-avatar"
                                 onerror="this.src='../assets/img/default-avatar.png'; this.nextElementSibling.style.display='flex';">
                            <div class="avatar-placeholder-overlay" style="display: none;">
                                <i class="fas fa-user"></i>
                            </div>
                        </div>
                        <div class="patient-info">
                            <h6 class="mb-0 font-weight-bold text-truncate"><?= htmlspecialchars($reg['nm_pasien']) ?></h6>
                            <p class="mb-0 text-white-50 small text-truncate"><?= htmlspecialchars($reg['nip'] ?: 'N/A') ?></p>
                            <p class="mb-0 text-white-50 small"><?= date('d F Y', strtotime($reg['tanggal'])) ?></p>
                        </div>
                        <div class="progress-badge">
                            <span class="badge badge-<?= $progress_percentage == 100 ? 'success' : 'info' ?> badge-pill"><?= $progress_percentage ?>%</span>
                        </div>
                    </div>
                    
                    <div class="card-body-modern">
                        <div class="d-flex align-items-center mb-3">
                            <div class="progress-ring mr-3">
                                <svg class="progress-ring-svg" width="60" height="60">
                                   <circle class="progress-ring-circle-bg" stroke="#e9ecef" stroke-width="4" fill="transparent" r="26" cx="30" cy="30"/>
                                   <circle class="progress-ring-circle progress-ring-circle-<?= $progress_percentage == 100 ? 'success' : 'info' ?>" stroke-width="4" stroke-dasharray="<?= 163.36 * $progress_percentage / 100 ?> 163.36" stroke-linecap="round" fill="transparent" r="26" cx="30" cy="30"/>
                                </svg>
                                <div class="progress-ring-text"><?= $available_exams ?>/<?= $total_requested_exams ?></div>
                            </div>
                            <div>
                                <div class="text-uppercase small font-weight-bold text-gray-600">Progress</div>
                                <div class="h5 mb-0 font-weight-bold text-gray-800"><?= $available_exams ?>/<?= $total_requested_exams ?> Selesai</div>
                            </div>
                        </div>
                        <div class="mb-3 text-gray-600"><i class="fas fa-id-card mr-1"></i> <?= htmlspecialchars($reg['no_rkm_medis']) ?></div>
                        
                        <div class="action-section">
                            <div class="d-flex justify-content-between mb-2">
                                <small class="text-uppercase font-weight-bold">Hasil Pemeriksaan</small>
                            </div>
                            <div class="d-flex flex-wrap gap-1 mb-3">
                                <?php foreach ($requested_exam_keys as $key): 
                                    $exam = $exam_status[$key];
                                    $canDownload = $exam['available'] && $exam_status['resume'];
                                    $isLocked = $exam['available'] && !$exam_status['resume'];
                                ?>
                                    <?php if ($canDownload): ?>
                                        <a href="<?= $exam['file'] ?>?registrasi_mcu_id=<?= $reg['id'] ?>" class="btn-modern btn-modern-available" target="_blank" title="Unduh <?= $exam['name'] ?>">
                                            <i class="<?= $exam['icon'] ?>"></i>
                                        </a>
                                    <?php elseif ($isLocked): ?>
                                        <div class="btn-modern btn-modern-locked" title="Hasil <?= $exam['name'] ?> tersedia - Menunggu Resume Medis lengkap untuk dapat diunduh">
                                            <i class="<?= $exam['icon'] ?>"></i>
                                            <div class="lock-overlay">
                                                <i class="fas fa-lock"></i>
                                            </div>
                                        </div>
                                    <?php elseif ($exam['available']): ?>
                                        <div class="btn-modern btn-modern-available" title="Hasil <?= $exam['name'] ?> tersedia">
                                            <i class="<?= $exam['icon'] ?>"></i>
                                        </div>
                                    <?php else: ?>
                                        <div class="btn-modern btn-modern-unavailable" title="Hasil <?= $exam['name'] ?> belum tersedia">
                                            <i class="<?= $exam['icon'] ?>"></i>
                                        </div>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </div>
                            
                            <div class="action-divider"></div>
                            <div class="d-flex justify-content-between align-items-center">
                                <small class="text-uppercase font-weight-bold">Resume Medis</small>
                                <?php if ($exam_status['resume']): ?>
                                    <a href="cetak_resume_perusahaan.php?registrasi_mcu_id=<?= $reg['id'] ?>" class="btn btn-success btn-sm" target="_blank">
                                        <i class="fas fa-file-medical-alt mr-1"></i> Unduh
                                    </a>
                                <?php else: ?>
                                    <span class="text-muted small"><i class="fas fa-clock mr-1"></i>Belum Tersedia</span>
                                <?php endif; ?>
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
                                     alt="Foto <?= htmlspecialchars($reg['nm_pasien']) ?>" 
                                     class="img-fluid rounded-circle" 
                                     style="width: 60px; height: 60px; object-fit: cover;"
                                     onerror="this.src='../assets/img/default-avatar.png';">
                            </div>
                            <div class="col-md-3">
                                <h6 class="mb-0 font-weight-bold"><?= htmlspecialchars($reg['nm_pasien']) ?></h6>
                                <p class="mb-0 text-muted small"><?= htmlspecialchars($reg['nip'] ?: 'N/A') ?></p>
                                <p class="mb-0 text-muted small"><?= date('d F Y', strtotime($reg['tanggal'])) ?></p>
                            </div>
                            <div class="col-md-3">
                                <div class="d-flex align-items-center">
                                    <div class="progress mr-2" style="height: 10px; width: 100px;">
                                        <div class="progress-bar bg-<?= $progress_percentage == 100 ? 'success' : 'info' ?>" role="progressbar" style="width: <?= $progress_percentage ?>%;" aria-valuenow="<?= $progress_percentage ?>" aria-valuemin="0" aria-valuemax="100"></div>
                                    </div>
                                    <span class="small font-weight-bold"><?= $progress_percentage ?>%</span>
                                </div>
                                <p class="mb-0 text-muted small"><?= $available_exams ?>/<?= $total_requested_exams ?> Pemeriksaan Selesai</p>
                            </div>
                            <div class="col-md-4">
                                <div class="d-flex flex-wrap gap-1">
                                    <?php foreach ($requested_exam_keys as $key): 
                                        $exam = $exam_status[$key];
                                        $canDownload = $exam['available'] && $exam_status['resume'];
                                        $isLocked = $exam['available'] && !$exam_status['resume'];
                                    ?>
                                        <?php if ($canDownload): ?>
                                            <a href="<?= $exam['file'] ?>?registrasi_mcu_id=<?= $reg['id'] ?>" class="btn btn-sm btn-outline-primary" target="_blank" title="Unduh <?= $exam['name'] ?>">
                                                <i class="<?= $exam['icon'] ?>"></i>
                                            </a>
                                        <?php elseif ($isLocked): ?>
                                            <div class="btn btn-sm btn-outline-warning position-relative" title="Hasil <?= $exam['name'] ?> tersedia - Menunggu Resume Medis lengkap untuk diunduh">
                                                <i class="<?= $exam['icon'] ?>"></i>
                                                <i class="fas fa-lock position-absolute" style="top: -5px; right: -5px; font-size: 0.6rem; color: #f6c23e;"></i>
                                            </div>
                                        <?php elseif ($exam['available']): ?>
                                            <div class="btn btn-sm btn-outline-success" title="Hasil <?= $exam['name'] ?> tersedia">
                                                <i class="<?= $exam['icon'] ?>"></i>
                                            </div>
                                        <?php else: ?>
                                            <div class="btn btn-sm btn-outline-secondary" title="Hasil <?= $exam['name'] ?> belum tersedia">
                                                <i class="<?= $exam['icon'] ?>"></i>
                                            </div>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <div class="col-md-2 text-right">
                                <?php if ($exam_status['resume']): ?>
                                    <a href="cetak_resume_perusahaan.php?registrasi_mcu_id=<?= $reg['id'] ?>" class="btn btn-success btn-sm" target="_blank">
                                        <i class="fas fa-file-medical-alt mr-1"></i> Resume
                                    </a>
                                <?php else: ?>
                                    <span class="text-muted small"><i class="fas fa-clock mr-1"></i>Belum Lengkap</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <!-- Pagination -->
    <?php if ($total_pages > 1): ?>
    <div class="row mt-4">
        <div class="col-md-6">
            <div class="d-flex align-items-center">
                <label class="mr-2">Tampilkan:</label>
                <select class="form-control form-control-sm" style="width: auto;" onchange="changePerPage(this.value)">
                    <option value="10" <?= $per_page == 10 ? 'selected' : '' ?>>10</option>
                    <option value="25" <?= $per_page == 25 ? 'selected' : '' ?>>25</option>
                    <option value="50" <?= $per_page == 50 ? 'selected' : '' ?>>50</option>
                    <option value="100" <?= $per_page == 100 ? 'selected' : '' ?>>100</option>
                </select>
                <span class="ml-2">data per halaman</span>
            </div>
        </div>
        <div class="col-md-6">
            <nav aria-label="Page navigation">
                <ul class="pagination justify-content-end mb-0">
                    <!-- First page -->
                    <?php if ($page > 1): ?>
                        <li class="page-item">
                            <a class="page-link" href="?page=1<?= !empty($search) ? '&search=' . urlencode($search) : '' ?><?= !empty($filter_status) ? '&filter_status=' . urlencode($filter_status) : '' ?><?= !empty($filter_tanggal) ? '&filter_tanggal=' . urlencode($filter_tanggal) : '' ?><?= !empty($filter_bulan) ? '&filter_bulan=' . urlencode($filter_bulan) : '' ?><?= !empty($filter_tahun) ? '&filter_tahun=' . urlencode($filter_tahun) : '' ?>" aria-label="First">
                                <span aria-hidden="true">&laquo;&laquo;</span>
                            </a>
                        </li>
                    <?php endif; ?>
                    
                    <!-- Previous page -->
                    <?php if ($page > 1): ?>
                        <li class="page-item">
                            <a class="page-link" href="?page=<?= $page - 1 ?><?= !empty($search) ? '&search=' . urlencode($search) : '' ?><?= !empty($filter_status) ? '&filter_status=' . urlencode($filter_status) : '' ?><?= !empty($filter_tanggal) ? '&filter_tanggal=' . urlencode($filter_tanggal) : '' ?><?= !empty($filter_bulan) ? '&filter_bulan=' . urlencode($filter_bulan) : '' ?><?= !empty($filter_tahun) ? '&filter_tahun=' . urlencode($filter_tahun) : '' ?>" aria-label="Previous">
                                <span aria-hidden="true">&laquo;</span>
                            </a>
                        </li>
                    <?php endif; ?>
                    
                    <!-- Page numbers -->
                    <?php
                    $maxVisiblePages = 5;
                    $startPage = max(1, $page - floor($maxVisiblePages / 2));
                    $endPage = min($total_pages, $startPage + $maxVisiblePages - 1);
                    
                    // Adjust start page if we're near the end
                    if ($endPage - $startPage < $maxVisiblePages - 1) {
                        $startPage = max(1, $endPage - $maxVisiblePages + 1);
                    }
                    
                    for ($i = $startPage; $i <= $endPage; $i++):
                    ?>
                        <li class="page-item <?= $i == $page ? 'active' : '' ?>">
                            <a class="page-link" href="?page=<?= $i ?><?= !empty($search) ? '&search=' . urlencode($search) : '' ?><?= !empty($filter_status) ? '&filter_status=' . urlencode($filter_status) : '' ?><?= !empty($filter_tanggal) ? '&filter_tanggal=' . urlencode($filter_tanggal) : '' ?><?= !empty($filter_bulan) ? '&filter_bulan=' . urlencode($filter_bulan) : '' ?><?= !empty($filter_tahun) ? '&filter_tahun=' . urlencode($filter_tahun) : '' ?>"><?= $i ?></a>
                        </li>
                    <?php endfor; ?>
                    
                    <!-- Next page -->
                    <?php if ($page < $total_pages): ?>
                        <li class="page-item">
                            <a class="page-link" href="?page=<?= $page + 1 ?><?= !empty($search) ? '&search=' . urlencode($search) : '' ?><?= !empty($filter_status) ? '&filter_status=' . urlencode($filter_status) : '' ?><?= !empty($filter_tanggal) ? '&filter_tanggal=' . urlencode($filter_tanggal) : '' ?><?= !empty($filter_bulan) ? '&filter_bulan=' . urlencode($filter_bulan) : '' ?><?= !empty($filter_tahun) ? '&filter_tahun=' . urlencode($filter_tahun) : '' ?>" aria-label="Next">
                                <span aria-hidden="true">&raquo;</span>
                            </a>
                        </li>
                    <?php endif; ?>
                    
                    <!-- Last page -->
                    <?php if ($page < $total_pages): ?>
                        <li class="page-item">
                            <a class="page-link" href="?page=<?= $total_pages ?><?= !empty($search) ? '&search=' . urlencode($search) : '' ?><?= !empty($filter_status) ? '&filter_status=' . urlencode($filter_status) : '' ?><?= !empty($filter_tanggal) ? '&filter_tanggal=' . urlencode($filter_tanggal) : '' ?><?= !empty($filter_bulan) ? '&filter_bulan=' . urlencode($filter_bulan) : '' ?><?= !empty($filter_tahun) ? '&filter_tahun=' . urlencode($filter_tahun) : '' ?>" aria-label="Last">
                                <span aria-hidden="true">&raquo;&raquo;</span>
                            </a>
                        </li>
                    <?php endif; ?>
                </ul>
            </nav>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php 
require_once 'footer_perusahaan.php';
 $koneksi->close(); 
?>

<style>
/* --- MODERN UI STYLES --- */
@import url('https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700&display=swap');

body { 
    background-color: #f8f9fc; 
    font-family: 'Roboto', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; 
    color: #333;
}

/* Modern Card */
.modern-card {
    background: #fff;
    border-radius: 16px;
    border: 1px solid #e9ecef;
    transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    overflow: hidden;
    position: relative;
    box-shadow: 0 4px 6px rgba(0,0,0,0.07);
}
.modern-card:hover {
    transform: translateY(-8px);
    box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
    border-color: #4e73df;
}
.modern-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 4px;
    background: linear-gradient(90deg, #4e73df, #1cc88a);
    opacity: 0;
    transition: opacity 0.3s ease;
}
.modern-card:hover::before { opacity: 1; }

/* Modern Card Header */
.card-header-modern-with-photo {
    padding: 1.5rem 1.5rem 1rem 1.5rem;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    display: flex;
    align-items: center;
    gap: 1rem;
}

.patient-photo-container {
    position: relative;
    flex-shrink: 0;
}

.patient-avatar {
    width: 70px;
    height: 70px;
    object-fit: cover;
    border: 4px solid rgba(255, 255, 255, 0.4);
    box-shadow: 0 4px 8px rgba(0,0,0,0.1);
    position: relative;
    z-index: 1;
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
.avatar-placeholder-overlay[style*="display: flex"] {
    opacity: 1;
}

.patient-info {
    flex-grow: 1;
    min-width: 0;
}
.patient-info h6 {
    font-size: 1.1rem;
    font-weight: 700;
    font-family: 'Roboto', sans-serif;
    color: #fff;
    line-height: 1.2;
}
.patient-info p {
    font-size: 0.85rem;
    color: rgba(255, 255, 255, 0.9);
    line-height: 1.3;
}
.text-truncate {
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.progress-badge {
    flex-shrink: 0;
}

/* Card Body */
.card-body-modern {
    padding: 0 1.5rem 1.5rem 1.5rem;
}

/* Progress Ring */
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

/* Action Section */
.action-section {
    border-top: 1px solid #e9ecef;
    padding-top: 1rem;
    margin-top: 1rem;
}
.btn-modern {
    width: 42px;
    height: 42px;
    border-radius: 12px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 1.1rem;
    transition: all 0.2s ease;
    border: none;
    position: relative;
    overflow: hidden;
}
.btn-modern-available {
    background-color: #e7f3ff;
    color: #0056b3;
}
.btn-modern-available:hover {
    background-color: #0056b3;
    color: #fff;
    transform: scale(1.1);
    box-shadow: 0 4px 8px rgba(0,0,0,0.15);
}
.btn-modern-unavailable {
    background-color: #f8f9fa;
    color: #adb5bd;
    cursor: not-allowed;
}
.btn-modern-locked {
    background-color: #fff3cd;
    color: #856404;
    cursor: pointer;
    border: 1px solid #ffeaa7;
}
.btn-modern-locked:hover {
    background-color: #ffeaa7;
    transform: scale(1.05);
    box-shadow: 0 4px 8px rgba(0,0,0,0.1);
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
.action-divider {
    height: 1px;
    background: linear-gradient(to right, transparent, #dee2e6, transparent);
    margin: 1rem 0;
}

/* Statistics Cards */
.border-left-primary { border-left: 0.25rem solid #4e73df !important; }
.border-left-success { border-left: 0.25rem solid #1cc88a !important; }
.border-left-info { border-left: 0.25rem solid #36b9cc !important; }
.border-left-warning { border-left: 0.25rem solid #f6c23e !important; }

/* Pagination */
.pagination .page-link {
    color: #4e73df;
}

.pagination .page-item.active .page-link {
    background-color: #4e73df;
    border-color: #4e73df;
}

/* Form styling */
.form-label {
    font-weight: 600;
    color: #5a5c69;
}

.form-control:focus {
    border-color: #4e73df;
    box-shadow: 0 0 0 0.2rem rgba(78, 115, 223, 0.25);
}

/* Responsive adjustments */
@media (max-width:768px) {
    .card-header-modern-with-photo {
        flex-direction: column;
        text-align: center;
        gap: 0.75rem;
    }
    .patient-info {
        min-width: auto;
    }
    .progress-badge {
        align-self: center;
    }
}
</style>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@10"></script>

<script>
 $(document).ready(function() {
    // Toggle advanced filters
    $('#toggleAdvancedFilters').on('click', function() {
        const filters = $('#additionalFilters');
        const icon = $(this).find('i');
        
        if (filters.is(':visible')) {
            filters.slideUp();
            icon.removeClass('fa-times').addClass('fa-filter');
            $(this).html('<i class="fas fa-filter mr-1"></i>Filter Lanjutan');
        } else {
            filters.slideDown();
            icon.removeClass('fa-filter').addClass('fa-times');
            $(this).html('<i class="fas fa-times mr-1"></i>Sembunyikan Filter');
        }
    });

    // Toggle between grid and list view
    $('#toggleView').on('click', function() {
        $('.patient-card').show();
        $('.patient-list').hide();
        $(this).addClass('active').removeClass('btn-outline-secondary').addClass('btn-primary');
        $('#toggleList').removeClass('active').removeClass('btn-primary').addClass('btn-outline-secondary');
    });
    
    $('#toggleList').on('click', function() {
        $('.patient-card').hide();
        $('.patient-list').show();
        $(this).addClass('active').removeClass('btn-outline-secondary').addClass('btn-primary');
        $('#toggleView').removeClass('active').removeClass('btn-primary').addClass('btn-outline-secondary');
    });
    
    // Set default view
    $('#toggleView').addClass('active').removeClass('btn-outline-secondary').addClass('btn-primary');
    
    // Handle click on locked buttons
    $(document).on('click', '.btn-modern-locked', function() {
        const examName = $(this).attr('title').split(' ')[1];
        Swal.fire({
            title: 'Menunggu Resume Medis Lengkap',
            html: `Hasil pemeriksaan <strong>${examName}</strong> telah tersedia.<br><br>Pengunduhan dapat dilakukan setelah <strong>Resume Medis</strong> lengkap (termasuk anjuran) selesai disusun oleh tim medis.`,
            icon: 'info',
            confirmButtonColor: '#4e73df',
            confirmButtonText: 'Mengerti'
        });
    });
});

function changePerPage(perPage) {
    const url = new URL(window.location);
    url.searchParams.set('perPage', perPage);
    url.searchParams.set('page', 1); // Reset to first page
    window.location.href = url.toString();
}
</script>
