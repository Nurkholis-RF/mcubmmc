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
 $filter_screening = isset($_GET['filter_screening']) ? $_GET['filter_screening'] : '';

// Pagination settings
 $per_page = 12;
 $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($page < 1) $page = 1;
 $offset = ($page - 1) * $per_page;

// 5. GET STATISTICS FOR CARDS (DULUAN - INDEPENDENT FROM PAGINATION)
// Base query untuk statistik
 $stats_query = "SELECT COUNT(DISTINCT rm.id) as total,
                SUM(CASE WHEN EXISTS (SELECT 1 FROM paket_detail pd WHERE pd.paket_id = rm.paket_id AND pd.tindakan_id = 41) OR FIND_IN_SET(41, rm.tindakan_ids) > 0 THEN 1 ELSE 0 END) as srq20_count,
                SUM(CASE WHEN EXISTS (SELECT 1 FROM paket_detail pd WHERE pd.paket_id = rm.paket_id AND pd.tindakan_id = 42) OR FIND_IN_SET(42, rm.tindakan_ids) > 0 THEN 1 ELSE 0 END) as srq29_count,
                SUM(CASE WHEN EXISTS (SELECT 1 FROM paket_detail pd WHERE pd.paket_id = rm.paket_id AND pd.tindakan_id = 51) OR FIND_IN_SET(51, rm.tindakan_ids) > 0 THEN 1 ELSE 0 END) as sdsk_count,
                SUM(CASE WHEN EXISTS (SELECT 1 FROM paket_detail pd WHERE pd.paket_id = rm.paket_id AND pd.tindakan_id = 43) OR FIND_IN_SET(43, rm.tindakan_ids) > 0 THEN 1 ELSE 0 END) as cardio_count
                FROM registrasi_mcu rm
                JOIN pasien p ON CONVERT(rm.no_rkm_medis USING utf8) = CONVERT(p.no_rkm_medis USING utf8)
                WHERE rm.kode_perusahaan = ? AND (
                    EXISTS (SELECT 1 FROM paket_detail pd WHERE pd.paket_id = rm.paket_id AND pd.tindakan_id IN (41, 42, 51, 43))
                    OR 
                    FIND_IN_SET(41, rm.tindakan_ids) > 0 OR FIND_IN_SET(42, rm.tindakan_ids) > 0 OR FIND_IN_SET(51, rm.tindakan_ids) > 0 OR FIND_IN_SET(43, rm.tindakan_ids) > 0
                )";

// Add search conditions to stats query
if (!empty($search)) {
    $stats_query .= " AND (rm.no_rkm_medis LIKE ? OR p.nm_pasien LIKE ? OR p.no_ktp LIKE ? OR p.no_tlp LIKE ? OR p.nip LIKE ?)";
}
if (!empty($filter_tanggal)) {
    $stats_query .= " AND DATE(rm.tanggal) = ?";
}
if (!empty($filter_bulan)) {
    $stats_query .= " AND MONTH(rm.tanggal) = ?";
}
if (!empty($filter_tahun)) {
    $stats_query .= " AND YEAR(rm.tanggal) = ?";
}

 $stmt_stats = $koneksi->prepare($stats_query);
if ($stmt_stats) {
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

    $stmt_stats->bind_param($types, ...$params);
    $stmt_stats->execute();
    $stats_result = $stmt_stats->get_result()->fetch_assoc();
    $stmt_stats->close();
} else {
    $stats_result = [
        'total' => 0,
        'srq20_count' => 0,
        'srq29_count' => 0,
        'sdsk_count' => 0,
        'cardio_count' => 0
    ];
}

// 6. GET TOTAL ROWS FOR PAGINATION (DULUAN)
// Base query untuk menghitung total
 $total_query = "SELECT COUNT(DISTINCT rm.id) as total
                FROM registrasi_mcu rm
                JOIN pasien p ON CONVERT(rm.no_rkm_medis USING utf8) = CONVERT(p.no_rkm_medis USING utf8)
                WHERE rm.kode_perusahaan = ? AND (
                    EXISTS (SELECT 1 FROM paket_detail pd WHERE pd.paket_id = rm.paket_id AND pd.tindakan_id IN (41, 42, 51, 43))
                    OR 
                    FIND_IN_SET(41, rm.tindakan_ids) > 0 OR FIND_IN_SET(42, rm.tindakan_ids) > 0 OR FIND_IN_SET(51, rm.tindakan_ids) > 0 OR FIND_IN_SET(43, rm.tindakan_ids) > 0
                )";

// Add search conditions to total query
if (!empty($search)) {
    $total_query .= " AND (rm.no_rkm_medis LIKE ? OR p.nm_pasien LIKE ? OR p.no_ktp LIKE ? OR p.no_tlp LIKE ? OR p.nip LIKE ?)";
}
if (!empty($filter_tanggal)) {
    $total_query .= " AND DATE(rm.tanggal) = ?";
}
if (!empty($filter_bulan)) {
    $total_query .= " AND MONTH(rm.tanggal) = ?";
}
if (!empty($filter_tahun)) {
    $total_query .= " AND YEAR(rm.tanggal) = ?";
}

 $stmt_total = $koneksi->prepare($total_query);
if ($stmt_total) {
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

    $stmt_total->bind_param($types, ...$params);
    $stmt_total->execute();
    $total_result = $stmt_total->get_result()->fetch_assoc();
    $total_rows = $total_result['total'];
    $stmt_total->close();
} else {
    $total_rows = 0;
}
 $total_pages = ceil($total_rows / $per_page);

// 7. GET ALL MCU REGISTRATIONS WITH SCREENING REQUESTS (DENGAN PAGINASI)
 $registrations = [];
// Base query - Ambil semua registrasi yang memiliki tindakan screening
 $query = "SELECT 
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
        WHERE rm.kode_perusahaan = ? AND (
            EXISTS (SELECT 1 FROM paket_detail pd WHERE pd.paket_id = rm.paket_id AND pd.tindakan_id IN (41, 42, 51, 43))
            OR 
            FIND_IN_SET(41, rm.tindakan_ids) > 0 OR FIND_IN_SET(42, rm.tindakan_ids) > 0 OR FIND_IN_SET(51, rm.tindakan_ids) > 0 OR FIND_IN_SET(43, rm.tindakan_ids) > 0
        )";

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

 $query .= " ORDER BY rm.tanggal DESC, rm.created_at DESC LIMIT ?, ?";

 $stmt = $koneksi->prepare($query);
if ($stmt) {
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
        $result = $stmt->get_result();
        $registrations = $result->fetch_all(MYSQLI_ASSOC);
        
        // Process each registration to get screening details
        foreach ($registrations as $key => $reg) {
            $procedure_ids = [];
            
            // Get procedures from package
            if (!empty($reg['paket_id'])) {
                $package_query = "SELECT tindakan_id FROM paket_detail WHERE paket_id = ?";
                $package_stmt = $koneksi->prepare($package_query);
                $package_stmt->bind_param("i", $reg['paket_id']);
                $package_stmt->execute();
                $package_result = $package_stmt->get_result();
                while ($row = $package_result->fetch_assoc()) {
                    $procedure_ids[] = $row['tindakan_id'];
                }
                $package_stmt->close();
            }
            
            // Get individual procedures
            if (!empty($reg['tindakan_ids'])) {
                $individual_ids = explode(',', $reg['tindakan_ids']);
                $procedure_ids = array_merge($procedure_ids, $individual_ids);
            }
            
            $procedure_ids = array_unique(array_map('intval', $procedure_ids));
            
            // Define screening procedures with detailed descriptions
            $screening_procedures = [
                41 => [
                    'name' => 'SRQ-20', 
                    'table' => 'srq20', 
                    'file' => 'cetak_srq20_perusahaan.php', 
                    'icon' => 'fas fa-clipboard-check',
                    'description' => 'Self Reporting Questionnaire - 20 item untuk deteksi dini gangguan kesehatan mental'
                ],
                42 => [
                    'name' => 'SRQ-29', 
                    'table' => 'srq29', 
                    'file' => 'cetak_srq29_perusahaan.php', 
                    'icon' => 'fas fa-clipboard-check',
                    'description' => 'Self Reporting Questionnaire - 29 item untuk deteksi dini gangguan kesehatan mental yang lebih komprehensif'
                ],
                51 => [
                    'name' => 'SDSK', 
                    'table' => 'sdsk', 
                    'file' => 'cetak_sdsk_perusahaan.php', 
                    'icon' => 'fas fa-clipboard-check',
                    'description' => 'Survei Diagnosis Stres Kerja untuk mengidentifikasi tingkat stres kerja karyawan'
                ],
                43 => [
                    'name' => 'JCS', 
                    'table' => 'cardiovascular_scores', 
                    'file' => 'cetak_cardiovascular_perusahaan.php', 
                    'icon' => 'fas fa-heart',
                    'description' => 'Jakarta Cardiovascular Score untuk penilaian risiko penyakit kardiovaskular'
                ]
            ];
            
            $requested_screenings = [];
            foreach ($procedure_ids as $proc_id) {
                if (isset($screening_procedures[$proc_id])) {
                    $requested_screenings[$proc_id] = $screening_procedures[$proc_id];
                }
            }
            
            // Check status for each requested screening
            $screening_status = [];
            foreach ($requested_screenings as $proc_id => $screening) {
                $check_query = "SELECT id FROM " . $screening['table'] . " WHERE registrasi_mcu_id = ? LIMIT 1";
                $check_stmt = $koneksi->prepare($check_query);
                $check_stmt->bind_param("i", $reg['id']);
                $check_stmt->execute();
                $check_result = $check_stmt->get_result();
                
                $screening_status[$proc_id] = [
                    'name' => $screening['name'],
                    'description' => $screening['description'],
                    'available' => $check_result->num_rows > 0,
                    'file' => $screening['file'],
                    'icon' => $screening['icon']
                ];
                
                $check_stmt->close();
            }
            
            $registrations[$key]['screening_status'] = $screening_status;
        }
        
        // Apply screening filter if specified (ini dilakukan setelah data diambil)
        if (!empty($filter_screening)) {
            $registrations = array_filter($registrations, function($reg) use ($filter_screening) {
                foreach ($reg['screening_status'] as $status) {
                    if ($status['name'] === $filter_screening) {
                        return true;
                    }
                }
                return false;
            });
        }
    } else {
        error_log("Error executing registration query: " . $stmt->error);
    }
    $stmt->close();
} else {
    error_log("Error preparing registration query: " . $koneksi->error);
}

// 8. HTML TEMPLATE INCLUDES
require_once 'header_perusahaan.php';
require_once 'sidebar_perusahaan.php';
require_once 'navbar_perusahaan.php';
?>

<!-- Begin Page Content -->
<div class="container-fluid">
    <!-- Page Heading -->
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">
            <i class="fas fa-clipboard-list mr-2"></i>Hasil Screening
        </h1>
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
        </div>
    </div>

    <!-- Statistics Cards -->
    <div class="row mb-4">
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-primary shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Total Permintaan</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?= $stats_result['total'] ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-clipboard-list fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-info shadow h-100 py-2 screening-card" data-toggle="modal" data-target="#infoModal" data-screening="srq20">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-info text-uppercase mb-1">
                                SRQ-20 
                                <i class="fas fa-info-circle text-info ml-1" style="font-size: 0.7rem;"></i>
                            </div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?= $stats_result['srq20_count'] ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-clipboard-check fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-warning shadow h-100 py-2 screening-card" data-toggle="modal" data-target="#infoModal" data-screening="srq29">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">
                                SRQ-29 
                                <i class="fas fa-info-circle text-warning ml-1" style="font-size: 0.7rem;"></i>
                            </div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?= $stats_result['srq29_count'] ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-clipboard-check fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-success shadow h-100 py-2 screening-card" data-toggle="modal" data-target="#infoModal" data-screening="sdsk">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-success text-uppercase mb-1">
                                SDSK 
                                <i class="fas fa-info-circle text-success ml-1" style="font-size: 0.7rem;"></i>
                            </div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?= $stats_result['sdsk_count'] ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-clipboard-check fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row mb-4">
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-danger shadow h-100 py-2 screening-card" data-toggle="modal" data-target="#infoModal" data-screening="jcs">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-danger text-uppercase mb-1">
                                JCS 
                                <i class="fas fa-info-circle text-danger ml-1" style="font-size: 0.7rem;"></i>
                            </div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?= $stats_result['cardio_count'] ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-heart fa-2x text-gray-300"></i>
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
                            <label for="search" class="small font-weight-bold text-gray-700">
                                <i class="fas fa-search mr-1"></i>Cari Pasien
                            </label>
                            <input type="text" name="search" class="form-control form-control-sm" placeholder="No RM, Nama, NIP..." value="<?= htmlspecialchars($search) ?>">
                        </div>
                        <div class="form-group mb-3">
                            <label class="small font-weight-bold text-gray-700">
                                <i class="fas fa-calendar-alt mr-1"></i>Filter Tanggal
                            </label>
                            <input type="date" name="filter_tanggal" class="form-control form-control-sm mb-2" value="<?= htmlspecialchars($filter_tanggal) ?>">
                            <select name="filter_bulan" class="form-control form-control-sm mb-2">
                                <option value="">Semua Bulan</option>
                                <?php for ($i = 1; $i <= 12; $i++): ?>
                                    <option value="<?= $i ?>" <?= ($filter_bulan == $i) ? 'selected' : '' ?>><?= date('F', mktime(0, 0, 0, $i, 1)) ?></option>
                                <?php endfor; ?>
                            </select>
                            <select name="filter_tahun" class="form-control form-control-sm">
                                <option value="">Semua Tahun</option>
                                <?php for ($i = date('Y'); $i >= date('Y') - 5; $i--): ?>
                                    <option value="<?= $i ?>" <?= ($filter_tahun == $i) ? 'selected' : '' ?>><?= $i ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="form-group mb-3">
                            <label for="filter_screening" class="small font-weight-bold text-gray-700">
                                <i class="fas fa-filter mr-1"></i>Jenis Screening
                            </label>
                            <select name="filter_screening" class="form-control form-control-sm">
                                <option value="">Semua Jenis</option>
                                <option value="SRQ-20" <?= $filter_screening == 'SRQ-20' ? 'selected' : '' ?>>SRQ-20</option>
                                <option value="SRQ-29" <?= $filter_screening == 'SRQ-29' ? 'selected' : '' ?>>SRQ-29</option>
                                <option value="SDSK" <?= $filter_screening == 'SDSK' ? 'selected' : '' ?>>SDSK</option>
                                <option value="JCS" <?= $filter_screening == 'Cardiovascular' ? 'selected' : '' ?>>JCS</option>
                            </select>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm btn-block">
                            <i class="fas fa-check mr-1"></i>Terapkan
                        </button>
                        <a href="cek_screening.php" class="btn btn-outline-secondary btn-sm btn-block mt-2">
                            <i class="fas fa-times mr-1"></i>Reset
                        </a>
                    </form>
                </div>
            </div>
        </div>

        <!-- Main Content -->
        <div class="col-lg-<?= !empty($search) || !empty($filter_tanggal) || !empty($filter_bulan) || !empty($filter_tahun) || !empty($filter_screening) ? '9' : '12' ?>" id="mainContent">
            <!-- Active Filters Display -->
            <?php if (!empty($search) || !empty($filter_tanggal) || !empty($filter_bulan) || !empty($filter_tahun) || !empty($filter_screening)): ?>
            <div class="alert alert-info alert-dismissible fade show" role="alert">
                <i class="fas fa-filter mr-2"></i>Filter Aktif:
                <?php if (!empty($search)): ?><span class="badge badge-primary ml-1">Pencarian: <?= htmlspecialchars($search) ?></span><?php endif; ?>
                <?php if (!empty($filter_tanggal)): ?><span class="badge badge-primary ml-1">Tanggal: <?= date('d/m/Y', strtotime($filter_tanggal)) ?></span><?php endif; ?>
                <?php if (!empty($filter_bulan)): ?><span class="badge badge-info ml-1">Bulan: <?= date('F', mktime(0, 0, 0, $filter_bulan, 1)) ?></span><?php endif; ?>
                <?php if (!empty($filter_tahun)): ?><span class="badge badge-success ml-1">Tahun: <?= $filter_tahun ?></span><?php endif; ?>
                <?php if (!empty($filter_screening)): ?><span class="badge badge-secondary ml-1">Jenis: <?= $filter_screening ?></span><?php endif; ?>
                <a href="cek_screening.php" class="ml-2 text-danger"><i class="fas fa-times-circle"></i> Hapus</a>
            </div>
            <?php endif; ?>

            <!-- Patient Cards Grid -->
            <div class="row" id="patientGrid">
                <?php if (empty($registrations)): ?>
                    <div class="col-12 text-center py-5">
                        <i class="fas fa-clipboard-list fa-4x text-gray-300 mb-3"></i>
                        <h4 class="text-gray-500">Tidak ada permintaan screening</h4>
                        <p class="text-gray-400">Belum ada karyawan yang terdaftar untuk screening.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($registrations as $index => $reg): 
                        $foto_path = !empty($reg['foto_pasien']) ? '../uploads/pasien/' . htmlspecialchars($reg['foto_pasien']) : '../assets/img/default-avatar.png';
                        
                        // Check if all screenings are completed
                        $all_completed = true;
                        $has_any = false;
                        foreach ($reg['screening_status'] as $status) {
                            $has_any = true;
                            if (!$status['available']) {
                                $all_completed = false;
                                break;
                            }
                        }
                    ?>
                    <div class="col-xl-4 col-lg-6 col-md-6 mb-4 patient-card" data-view="grid">
                        <div class="card modern-card shadow-sm h-100 border-0 <?= $all_completed && $has_any ? 'border-success' : '' ?>">
                            <!-- Status Badge -->
                            <?php if ($all_completed && $has_any): ?>
                            <div class="status-badge-top-right">
                                <span class="badge badge-success pulse-animation">
                                    <i class="fas fa-check-circle mr-1"></i>Lengkap
                                </span>
                            </div>
                            <?php endif; ?>
                            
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
                            </div>
                            
                            <div class="card-body-modern">
                                <div class="mb-3 text-gray-600"><i class="fas fa-id-card mr-1"></i> <?= htmlspecialchars($reg['no_rkm_medis']) ?></div>
                                
                                <div class="action-section">
                                    <div class="d-flex justify-content-between mb-2">
                                        <small class="text-uppercase font-weight-bold">Hasil Screening</small>
                                        <?php if ($has_any): ?>
                                        <small class="text-muted">
                                            <?= count(array_filter($reg['screening_status'], function($s) { return $s['available']; })) ?>/<?= count($reg['screening_status']) ?> Selesai
                                        </small>
                                        <?php endif; ?>
                                    </div>
                                    <div class="d-flex flex-wrap gap-1 mb-3">
                                        <?php foreach ($reg['screening_status'] as $proc_id => $status): ?>
                                            <?php if ($status['available']): ?>
                                                <a href="<?= $status['file'] ?>?registrasi_mcu_id=<?= $reg['id'] ?>" 
                                                   class="btn-modern btn-modern-available position-relative" 
                                                   target="_blank" 
                                                   title="Unduh <?= $status['name'] ?>">
                                                    <i class="<?= $status['icon'] ?>"></i>
                                                    <span class="check-mark">
                                                        <i class="fas fa-check"></i>
                                                    </span>
                                                </a>
                                            <?php else: ?>
                                                <div class="btn-modern btn-modern-unavailable position-relative" 
                                                     title="Hasil <?= $status['name'] ?> belum tersedia">
                                                    <i class="<?= $status['icon'] ?>"></i>
                                                    <span class="pending-mark">
                                                        <i class="fas fa-clock"></i>
                                                    </span>
                                                </div>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- List View (Hidden by default) -->
                    <div class="col-12 mb-3 patient-list" data-view="list" style="display: none;">
                        <div class="card shadow-sm border-0 <?= $all_completed && $has_any ? 'border-success' : '' ?>">
                            <div class="card-body p-3">
                                <div class="row align-items-center">
                                    <div class="col-auto">
                                        <img src="<?= $foto_path ?>" 
                                             alt="Foto <?= htmlspecialchars($reg['nm_pasien']) ?>" 
                                             class="img-fluid rounded-circle" 
                                             style="width: 60px; height: 60px; object-fit: cover;"
                                             onerror="this.src='../assets/img/default-avatar.png';">
                                    </div>
                                    <div class="col-md-4">
                                        <h6 class="mb-0 font-weight-bold"><?= htmlspecialchars($reg['nm_pasien']) ?></h6>
                                        <p class="mb-0 text-muted small"><?= htmlspecialchars($reg['nip'] ?: 'N/A') ?></p>
                                        <p class="mb-0 text-muted small"><?= date('d F Y', strtotime($reg['tanggal'])) ?></p>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="mb-0 text-muted small"><?= htmlspecialchars($reg['no_rkm_medis']) ?></div>
                                        <div class="d-flex flex-wrap gap-1 mt-1">
                                            <?php foreach ($reg['screening_status'] as $proc_id => $status): ?>
                                                <?php if ($status['available']): ?>
                                                    <a href="<?= $status['file'] ?>?registrasi_mcu_id=<?= $reg['id'] ?>" 
                                                       class="btn btn-sm btn-success position-relative" 
                                                       target="_blank" 
                                                       title="Unduh <?= $status['name'] ?>">
                                                        <i class="<?= $status['icon'] ?>"></i>
                                                        <span class="badge-check">
                                                            <i class="fas fa-check"></i>
                                                        </span>
                                                    </a>
                                                <?php else: ?>
                                                    <div class="btn btn-sm btn-outline-secondary position-relative" 
                                                         title="Hasil <?= $status['name'] ?> belum tersedia">
                                                        <i class="<?= $status['icon'] ?>"></i>
                                                        <span class="badge-pending">
                                                            <i class="fas fa-clock"></i>
                                                        </span>
                                                    </div>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                        </div>
                                        <?php if ($has_any): ?>
                                        <div class="mt-2">
                                            <small class="text-muted">
                                                Progress: <?= count(array_filter($reg['screening_status'], function($s) { return $s['available']; })) ?>/<?= count($reg['screening_status']) ?> Selesai
                                            </small>
                                            <div class="progress mt-1" style="height: 5px;">
                                                <div class="progress-bar bg-success" role="progressbar" 
                                                     style="width: <?= (count(array_filter($reg['screening_status'], function($s) { return $s['available']; })) / count($reg['screening_status'])) * 100 ?>%"></div>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="col-md-4 text-right">
                                        <?php if ($all_completed && $has_any): ?>
                                        <span class="badge badge-success mb-2">
                                            <i class="fas fa-check-circle mr-1"></i>Lengkap
                                        </span>
                                        <?php endif; ?>
                                        <div>
                                            <a href="pasien_detail.php?rm=<?= $reg['no_rkm_medis'] ?>" class="btn btn-outline-info btn-sm">
                                                <i class="fas fa-user mr-1"></i> Detail
                                            </a>
                                        </div>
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
            <nav aria-label="Page navigation" class="mt-4">
                <ul class="pagination justify-content-center">
                    <?php 
                    $params = $_GET;
                    unset($params['page']);
                    $query_string = !empty($params) ? '&' . http_build_query($params) : '';
                    ?>
                    
                    <?php if ($page > 1): ?>
                        <li class="page-item">
                            <a class="page-link" href="?page=<?= $page - 1 ?><?= $query_string ?>" aria-label="Previous">
                                <span aria-hidden="true">&laquo;</span>
                            </a>
                        </li>
                    <?php endif; ?>
                    
                    <?php 
                    $max_links = 5;
                    $start = max(1, $page - floor($max_links / 2));
                    $end = min($total_pages, $start + $max_links - 1);
                    
                    if ($start > 1) {
                        echo '<li class="page-item"><a class="page-link" href="?page=1' . $query_string . '">1</a></li>';
                        if ($start > 2) {
                            echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                        }
                    }
                    
                    for ($i = $start; $i <= $end; $i++): ?>
                        <li class="page-item <?= ($i == $page) ? 'active' : '' ?>">
                            <a class="page-link" href="?page=<?= $i ?><?= $query_string ?>"><?= $i ?></a>
                        </li>
                    <?php endfor; ?>
                    
                    <?php if ($end < $total_pages): ?>
                        <?php if ($end < $total_pages - 1): ?>
                            <li class="page-item disabled">
                                <span class="page-link">...</span>
                            </li>
                        <?php endif; ?>
                        <li class="page-item">
                            <a class="page-link" href="?page=<?= $total_pages ?><?= $query_string ?>"><?= $total_pages ?></a>
                        </li>
                    <?php endif; ?>
                    
                    <?php if ($page < $total_pages): ?>
                        <li class="page-item">
                            <a class="page-link" href="?page=<?= $page + 1 ?><?= $query_string ?>" aria-label="Next">
                                <span aria-hidden="true">&raquo;</span>
                            </a>
                        </li>
                    <?php endif; ?>
                </ul>
            </nav>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Information Modal -->
<div class="modal fade" id="infoModal" tabindex="-1" role="dialog" aria-labelledby="infoModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="infoModalLabel">
                    <i class="fas fa-info-circle mr-2"></i>Informasi Screening
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div id="modalContent">
                    <!-- Content will be loaded dynamically -->
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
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

/* Status Badge for Completed Screenings */
.status-badge-top-right {
    position: absolute;
    top: 15px;
    right: 15px;
    z-index: 10;
}
.status-badge-top-right .badge {
    font-size: 0.75rem;
    padding: 0.4rem 0.8rem;
    border-radius: 50px;
    font-weight: 600;
    box-shadow: 0 4px 8px rgba(40, 167, 69, 0.3);
}

/* Pulse Animation for Badge */
@keyframes pulse {
    0% {
        box-shadow: 0 0 0 0 rgba(40, 167, 69, 0.7);
    }
    70% {
        box-shadow: 0 0 0 10px rgba(40, 167, 69, 0);
    }
    100% {
        box-shadow: 0 0 0 0 rgba(40, 167, 69, 0);
    }
}
.pulse-animation {
    animation: pulse 2s infinite;
}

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

/* Card Body */
.card-body-modern {
    padding: 0 1.5rem 1.5rem 1.5rem;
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
    background-color: #28a745;
    color: #fff;
    box-shadow: 0 4px 8px rgba(40, 167, 69, 0.2);
}
.btn-modern-available:hover {
    background-color: #218838;
    transform: scale(1.1);
    box-shadow: 0 6px 12px rgba(40, 167, 69, 0.3);
}
.btn-modern-unavailable {
    background-color: #f8f9fa;
    color: #6c757d;
    border: 1px dashed #dee2e6;
    cursor: not-allowed;
}

/* Check Mark and Pending Mark */
.check-mark, .pending-mark {
    position: absolute;
    bottom: 2px;
    right: 2px;
    width: 16px;
    height: 16px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 0.7rem;
}
.check-mark {
    background-color: #fff;
    color: #28a745;
}
.pending-mark {
    background-color: #ffc107;
    color: #fff;
}

/* List View Styles */
.badge-check, .badge-pending {
    position: absolute;
    top: -5px;
    right: -5px;
    width: 18px;
    height: 18px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 0.6rem;
}
.badge-check {
    background-color: #fff;
    color: #28a745;
    border: 1px solid #28a745;
}
.badge-pending {
    background-color: #ffc107;
    color: #fff;
}

.action-divider {
    height: 1px;
    background: linear-gradient(to right, transparent, #dee2e6, transparent);
    margin: 1rem 0;
}

/* Filter Sidebar */
#filterSidebar .card { border-radius: 12px; }
#filterSidebar .form-control { border-radius: 8px; border: 1px solid #ced4da; }
#filterSidebar .form-control:focus { border-color: #4e73df; box-shadow: 0 0 0 0.2rem rgba(78, 115, 223, 0.25); }

/* Statistics Cards */
.border-left-primary { border-left: 0.25rem solid #4e73df !important; }
.border-left-success { border-left: 0.25rem solid #1cc88a !important; }
.border-left-info { border-left: 0.25rem solid #36b9cc !important; }
.border-left-warning { border-left: 0.25rem solid #f6c23e !important; }
.border-left-danger { border-left: 0.25rem solid #e74a3b !important; }

/* Border Success for Completed Cards */
.border-success {
    border-left: 4px solid #28a745 !important;
    border-top: 1px solid #28a745;
    border-right: 1px solid #28a745;
    border-bottom: 1px solid #28a745;
}

/* Screening Cards */
.screening-card {
    cursor: pointer;
    transition: all 0.3s ease;
}
.screening-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 10px 20px rgba(0,0,0,0.1);
}

/* Modal Styles */
.modal-content {
    border-radius: 15px;
    border: none;
    box-shadow: 0 10px 30px rgba(0,0,0,0.2);
}
.modal-header {
    border-top-left-radius: 15px;
    border-top-right-radius: 15px;
    border-bottom: none;
}
.modal-footer {
    border-top: 1px solid #e9ecef;
    border-bottom-left-radius: 15px;
    border-bottom-right-radius: 15px;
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
    .status-badge-top-right {
        top: 10px;
        right: 10px;
    }
}
</style>

<script>
 $(document).ready(function() {
    // Handle screening card clicks
    $('.screening-card').on('click', function() {
        const screening = $(this).data('screening');
        const modalContent = $('#modalContent');
        
        // Define screening information
        const screeningInfo = {
            srq20: {
                title: 'SRQ-20 (Self Reporting Questionnaire)',
                fullName: 'Self Reporting Questionnaire - 20 Item',
                description: 'SRQ-20 adalah instrumen screening yang digunakan untuk deteksi dini gangguan kesehatan mental. Kuesioner ini terdiri dari 20 pertanyaan yang mengidentifikasi gejala-gejala gangguan mental seperti ansietas, depresi, dan somatisasi.',
                purpose: 'Tujuan: Mengidentifikasi karyawan yang berisiko mengalami gangguan kesehatan mental untuk dapat diberikan intervensi dini.',
                icon: 'fas fa-clipboard-check',
                color: 'info'
            },
            srq29: {
                title: 'SRQ-29 (Self Reporting Questionnaire)',
                fullName: 'Self Reporting Questionnaire - 29 Item',
                description: 'SRQ-29 adalah versi yang lebih komprehensif dari SRQ-20 dengan tambahan 9 pertanyaan untuk evaluasi yang lebih mendalam terhadap gangguan kesehatan mental, termasuk fungsi kognitif dan perilaku.',
                purpose: 'Tujuan: Memberikan gambaran yang lebih lengkap tentang kondisi kesehatan mental karyawan untuk perencanaan intervensi yang lebih tepat.',
                icon: 'fas fa-clipboard-check',
                color: 'warning'
            },
            sdsk: {
                title: 'SDSK (Survei Diagnosis Stres Kerja)',
                fullName: 'Survei Diagnosis Stres Kerja',
                description: 'SDSK adalah instrumen khusus yang dirancang untuk mengidentifikasi tingkat stres kerja karyawan. Kuesioner ini mengevaluasi berbagai aspek stres seperti beban kerja, konflik peran, dan dukungan sosial.',
                purpose: 'Tujuan: Mendeteksi tingkat stres kerja karyawan untuk mencegah burnout dan meningkatkan kesejahteraan kerja.',
                icon: 'fas fa-clipboard-check',
                color: 'success'
            },
            jcs: {
                title: 'JCS (Jakarta Cardiovascular Score)',
                fullName: 'Jakarta Cardiovascular Score',
                description: 'JCS adalah sistem penilaian risiko penyakit kardiovaskular yang dikembangkan khusus untuk populasi Indonesia. Instrumen ini mengevaluasi faktor-faktor risiko seperti tekanan darah, kolesterol, dan gaya hidup.',
                purpose: 'Tujuan: Mengidentifikasi karyawan yang berisiko tinggi mengalami penyakit kardiovaskular untuk pencegahan dan pengelolaan dini.',
                icon: 'fas fa-heart',
                color: 'danger'
            }
        };
        
        const info = screeningInfo[screening];
        
        if (info) {
            modalContent.html(`
                <div class="text-center mb-4">
                    <div class="badge badge-${info.color} p-3 mb-3">
                        <i class="${info.icon} fa-2x"></i>
                    </div>
                    <h4 class="font-weight-bold">${info.title}</h4>
                </div>
                <div class="mb-3">
                    <h6 class="font-weight-bold text-muted">Nama Lengkap</h6>
                    <p>${info.fullName}</p>
                </div>
                <div class="mb-3">
                    <h6 class="font-weight-bold text-muted">Deskripsi</h6>
                    <p>${info.description}</p>
                </div>
                <div class="mb-3">
                    <h6 class="font-weight-bold text-muted">Tujuan</h6>
                    <p>${info.purpose}</p>
                </div>
            `);
        }
    });
    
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
    <?php if (!empty($search) || !empty($filter_tanggal) || !empty($filter_bulan) || !empty($filter_tahun) || !empty($filter_screening)): ?>
        $('#filterSidebar').show();
        $('#mainContent').removeClass('col-lg-12').addClass('col-lg-9');
    <?php endif; ?>
    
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
});
</script>
