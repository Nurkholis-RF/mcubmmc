<?php
// =============================================================================
// INPUT TREADMILL STRESS TEST - SISTEM MCU
// =============================================================================
// Set judul halaman untuk header.php
$page_title = "Input Treadmill Stress Test";

// 1. INISIALISASI & KEAMANAN
// =============================================================================

// Konfigurasi keamanan session
ini_set('session.use_only_cookies', 1);
ini_set('session.cookie_httponly', 1);
if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
    ini_set('session.cookie_secure', 1);
}

// Start session
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Cek login dan role
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'dokter') {
    header("Location: ../login.php");
    exit;
}

// Regenerasi ID session untuk mencegah session fixation
if (!isset($_SESSION['id_regenerated'])) {
    session_regenerate_id(true);
    $_SESSION['id_regenerated'] = true;
}

$admin_data = $_SESSION['user'];
$admin_nama = $admin_data['nama'] ?? 'Administrator';

// =============================================================================
// 2. KONEKSI DATABASE
// =============================================================================

include '../conf/koneksi.php';

// Verify database connection
if ($koneksi->connect_error) {
    die("Database Error: " . $koneksi->connect_error);
}

// Set charset to prevent encoding issues
$koneksi->set_charset("utf8mb4");

// =============================================================================
// 3. PROSES DATA
// =============================================================================

// Handle delete action
if (isset($_GET['delete_id'])) {
    $delete_id = $_GET['delete_id'];
    
    try {
        $stmt = $koneksi->prepare("DELETE FROM treadmill WHERE id = ?");
        $stmt->bind_param('i', $delete_id);
        
        if ($stmt->execute()) {
            $_SESSION['sukses'] = 'Data hasil treadmill berhasil dihapus';
        } else {
            throw new Exception("Error deleting record: " . $stmt->error);
        }
    } catch (Exception $e) {
        $_SESSION['error'] = 'Error: ' . $e->getMessage();
    }
    
    // Redirect dengan parameter yang sama
    header("Location: input_treadmill.php" . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : ''));
    exit;
}

// Handle form submission for editing treadmill result
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_edit'])) {
    $edit_id = $_POST['edit_id'];
    $no_rkm_medis = $_POST['no_rkm_medis'] ?? '';
    $tanggal_periksa = $_POST['tanggal_periksa'] ?? '';
    $total_duration = $_POST['total_duration'] ?? '';
    $mets = $_POST['mets'] ?? 0;
    $hr_peak = $_POST['hr_peak'] ?? 0;
    $reference_ecg = $_POST['reference_ecg'] ?? '';
    $fitness_classification = $_POST['fitness_classification'] ?? '';
    $functional_capacity = $_POST['functional_capacity'] ?? '';
    $hr_response = $_POST['hr_response'] ?? '';
    $bp_response = $_POST['bp_response'] ?? '';
    $hr_recovery = $_POST['hr_recovery'] ?? '';
    $chest_pain = $_POST['chest_pain'] ?? '';
    $arrhythmia = $_POST['arrhythmia'] ?? '';
    $st_changes = $_POST['st_changes'] ?? '';
    $st_changes_description = $_POST['st_changes_description'] ?? '';
    $impression = $_POST['impression'] ?? '';
    $duke_score = $_POST['duke_score'] ?? '';
    $recommendation = $_POST['recommendation'] ?? '';
    
    try {
        $stmt = $koneksi->prepare("UPDATE treadmill 
            SET no_rkm_medis = ?, 
                tanggal_periksa = ?, 
                total_duration = ?, 
                mets = ?, 
                hr_peak = ?, 
                reference_ecg = ?, 
                fitness_classification = ?, 
                functional_capacity = ?, 
                hr_response = ?, 
                bp_response = ?, 
                hr_recovery = ?, 
                chest_pain = ?, 
                arrhythmia = ?, 
                st_changes = ?, 
                st_changes_description = ?,
                impression = ?, 
                duke_score = ?,
                recommendation = ? 
            WHERE id = ?");
        
        $stmt->bind_param('sssdssssssssssssssi', 
            $no_rkm_medis, 
            $tanggal_periksa,
            $total_duration,
            $mets,
            $hr_peak,
            $reference_ecg,
            $fitness_classification,
            $functional_capacity,
            $hr_response,
            $bp_response,
            $hr_recovery,
            $chest_pain,
            $arrhythmia,
            $st_changes,
            $st_changes_description,
            $impression,
            $duke_score,
            $recommendation,
            $edit_id
        );
        
        if ($stmt->execute()) {
            $_SESSION['sukses'] = 'Hasil treadmill berhasil diperbarui';
            header("Location: input_treadmill.php?tab=hasil");
            exit;
        } else {
            throw new Exception("Error updating result: " . $stmt->error);
        }
    } catch (Exception $e) {
        $_SESSION['error'] = 'Error: ' . $e->getMessage();
    }
}

// Handle form submission for treadmill results
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_hasil'])) {
    $no_rkm_medis = $_POST['no_rkm_medis'] ?? '';
    $nama_pasien = $_POST['nama_pasien'] ?? '';
    $tanggal_periksa = $_POST['tanggal_periksa'] ?? date('Y-m-d');
    $total_duration = $_POST['total_duration'] ?? '';
    $mets = $_POST['mets'] ?? 0;
    $hr_peak = $_POST['hr_peak'] ?? 0;
    $reference_ecg = $_POST['reference_ecg'] ?? '';
    $fitness_classification = $_POST['fitness_classification'] ?? '';
    $functional_capacity = $_POST['functional_capacity'] ?? '';
    $hr_response = $_POST['hr_response'] ?? '';
    $bp_response = $_POST['bp_response'] ?? '';
    $hr_recovery = $_POST['hr_recovery'] ?? '';
    $chest_pain = $_POST['chest_pain'] ?? '';
    $arrhythmia = $_POST['arrhythmia'] ?? '';
    $st_changes = $_POST['st_changes'] ?? '';
    $st_changes_description = $_POST['st_changes_description'] ?? '';
    $impression = $_POST['impression'] ?? '';
    $duke_score = $_POST['duke_score'] ?? '';
    $recommendation = $_POST['recommendation'] ?? '';
    
    try {
        // Get registrasi_mcu_id
        $registrasi_mcu_id = 0;
        $res = $koneksi->query("SELECT id FROM registrasi_mcu WHERE no_rkm_medis = '$no_rkm_medis' ORDER BY tanggal DESC LIMIT 1");
        if ($res && $res->num_rows > 0) {
            $row = $res->fetch_assoc();
            $registrasi_mcu_id = $row['id'];
        }
        
        $stmt = $koneksi->prepare("INSERT INTO treadmill 
            (no_rkm_medis, registrasi_mcu_id, tanggal_periksa, 
             total_duration, mets, hr_peak, reference_ecg, 
             fitness_classification, functional_capacity, 
             hr_response, bp_response, hr_recovery, 
             chest_pain, arrhythmia, st_changes, st_changes_description,
             impression, duke_score, recommendation) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        
        $stmt->bind_param('sisssssssssssssssss', 
            $no_rkm_medis, 
            $registrasi_mcu_id,
            $tanggal_periksa,
            $total_duration,
            $mets,
            $hr_peak,
            $reference_ecg,
            $fitness_classification,
            $functional_capacity,
            $hr_response,
            $bp_response,
            $hr_recovery,
            $chest_pain,
            $arrhythmia,
            $st_changes,
            $st_changes_description,
            $impression,
            $duke_score,
            $recommendation
        );
        
        if ($stmt->execute()) {
            $_SESSION['sukses'] = 'Hasil treadmill berhasil disimpan';
            header("Location: input_treadmill.php?tab=hasil");
            exit;
        } else {
            throw new Exception("Error saving result: " . $stmt->error);
        }
    } catch (Exception $e) {
        $_SESSION['error'] = 'Error: ' . $e->getMessage();
    }
}

// =============================================================================
// 4. INISIALISASI VARIABEL
// =============================================================================

// Initialize notification variables
$notif = '';

// Display success/error messages
if (isset($_SESSION['sukses'])) {
    $notif = '<div class="alert alert-success alert-dismissible fade show animate__animated animate__fadeInDown">
                <strong><i class="fas fa-check-circle mr-2"></i>Berhasil!</strong> ' . htmlspecialchars($_SESSION['sukses']) . '
                <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>';
    unset($_SESSION['sukses']);
}

if (isset($_SESSION['error'])) {
    $notif = '<div class="alert alert-danger alert-dismissible fade show animate__animated animate__fadeInDown">
                <strong><i class="fas fa-exclamation-triangle mr-2"></i>Gagal!</strong> ' . htmlspecialchars($_SESSION['error']) . '
                <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>';
    unset($_SESSION['error']);
}

// Get current tab
$current_tab = $_GET['tab'] ?? 'input';

// Filter parameters
$tanggal_mulai = $_GET['tanggal_mulai'] ?? date('Y-m-d', strtotime('-1 month'));
$tanggal_selesai = $_GET['tanggal_selesai'] ?? date('Y-m-d');
$perusahaan_filter = $_GET['perusahaan'] ?? '';
$nama_filter = $_GET['nama'] ?? '';
$no_rkm_filter = $_GET['no_rkm'] ?? '';

// Get patients who need treadmill examination
$pasien_list = [];
try {
    $query = "
        SELECT DISTINCT r.id as registrasi_id, r.no_rkm_medis, p.nm_pasien, p.no_ktp,
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan,
        r.paket_id, r.tindakan_ids, r.tanggal
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE 1=1
    ";
    
    $params = [];
    $types = '';
    
    if (!empty($tanggal_mulai)) {
        $query .= " AND r.tanggal >= ?";
        $params[] = $tanggal_mulai;
        $types .= 's';
    }
    
    if (!empty($tanggal_selesai)) {
        $query .= " AND r.tanggal <= ?";
        $params[] = $tanggal_selesai;
        $types .= 's';
    }
    
    if (!empty($perusahaan_filter)) {
        $query .= " AND pr.nama_perusahaan LIKE ?";
        $params[] = "%{$perusahaan_filter}%";
        $types .= 's';
    }
    
    if (!empty($nama_filter)) {
        $query .= " AND p.nm_pasien LIKE ?";
        $params[] = "%{$nama_filter}%";
        $types .= 's';
    }
    
    if (!empty($no_rkm_filter)) {
        $query .= " AND p.no_rkm_medis LIKE ?";
        $params[] = "%{$no_rkm_filter}%";
        $types .= 's';
    }
    
    $query .= " AND (
        r.paket_id IN (
            SELECT DISTINCT pd.paket_id 
            FROM paket_detail pd
            JOIN tindakan t ON pd.tindakan_id = t.id
            WHERE t.nama_tindakan LIKE '%Treadmil%' OR t.nama_tindakan LIKE '%Treadmill%'
        )
        OR
        EXISTS (
            SELECT 1 FROM tindakan t
            WHERE FIND_IN_SET(t.id, r.tindakan_ids)
            AND (t.nama_tindakan LIKE '%Treadmil%' OR t.nama_tindakan LIKE '%Treadmill%')
        )
    )
    AND NOT EXISTS (
        SELECT 1 FROM treadmill t
        WHERE t.no_rkm_medis = r.no_rkm_medis
        AND t.registrasi_mcu_id = r.id
    )
    ORDER BY r.tanggal DESC";
    
    $stmt = $koneksi->prepare($query);
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $pasien_list[] = $row;
        }
    }
} catch (Exception $e) {
    $notif .= '<div class="alert alert-danger">Error fetching patient data: ' . $e->getMessage() . '</div>';
}

// Get all treadmill results for display
$hasil_treadmill = [];
try {
    $query = "
        SELECT t.*, p.nm_pasien, p.no_ktp,
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
        FROM treadmill t
        JOIN pasien p ON t.no_rkm_medis = p.no_rkm_medis
        JOIN registrasi_mcu rm ON t.registrasi_mcu_id = rm.id
        LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
        WHERE 1=1
    ";
    
    $params = [];
    $types = '';
    
    if (!empty($tanggal_mulai)) {
        $query .= " AND t.tanggal_periksa >= ?";
        $params[] = $tanggal_mulai;
        $types .= 's';
    }
    
    if (!empty($tanggal_selesai)) {
        $query .= " AND t.tanggal_periksa <= ?";
        $params[] = $tanggal_selesai;
        $types .= 's';
    }
    
    if (!empty($perusahaan_filter)) {
        $query .= " AND pr.nama_perusahaan LIKE ?";
        $params[] = "%{$perusahaan_filter}%";
        $types .= 's';
    }
    
    if (!empty($nama_filter)) {
        $query .= " AND p.nm_pasien LIKE ?";
        $params[] = "%{$nama_filter}%";
        $types .= 's';
    }
    
    if (!empty($no_rkm_filter)) {
        $query .= " AND p.no_rkm_medis LIKE ?";
        $params[] = "%{$no_rkm_filter}%";
        $types .= 's';
    }
    
    $query .= " ORDER BY t.tanggal_periksa DESC";
    
    $stmt = $koneksi->prepare($query);
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result) {
        $hasil_treadmill = $result->fetch_all(MYSQLI_ASSOC);
    }
} catch (Exception $e) {
    $notif .= '<div class="alert alert-danger">Error fetching results: ' . $e->getMessage() . '</div>';
}

// Get statistics
$total_pasien = count($pasien_list);
$total_hasil = count($hasil_treadmill);

// Average METS calculation
$avg_mets = 0;
if ($total_hasil > 0) {
    $sum_mets = 0;
    foreach ($hasil_treadmill as $row) {
        $sum_mets += $row['mets'];
    }
    $avg_mets = $sum_mets / $total_hasil;
}

// Today's results count
$today = date('Y-m-d');
$today_count = 0;
foreach ($hasil_treadmill as $row) {
    if (date('Y-m-d', strtotime($row['tanggal_periksa'])) == $today) {
        $today_count++;
    }
}

// =============================================================================
// 5. INCLUDE KOMPONEN LAYOUT
// =============================================================================

// Include header dulu
include 'header_dokter.php';
?>

<?php
// Include sidebar secara manual
include 'sidebar_dokter.php';
?>

<!-- Content Wrapper -->
<div id="content-wrapper" class="d-flex flex-column">
    <!-- Main Content -->
    <div id="content">
        <?php
        // Include navbar secara manual
        include 'navbar_dokter.php';
        ?>
        
        <!-- Begin Page Content -->
        <div class="container-fluid">

            <!-- Page Heading -->
            <div class="d-sm-flex align-items-center justify-content-between mb-4">
                <h1 class="h3 mb-0 text-gray-800">Input Hasil Treadmill Stress Test</h1>
                <div class="text-muted small"><?php echo date('l, d F Y'); ?></div>
            </div>

            <!-- Notifications -->
            <?= $notif ?>

            <!-- Statistics Cards -->
            <div class="row mb-4">
                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card border-left-primary shadow h-100 py-2 card-stat">
                        <div class="card-body">
                            <div class="row no-gutters align-items-center">
                                <div class="col mr-2">
                                    <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Pasien Perlu Treadmill</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800"><?= $total_pasien ?></div>
                                </div>
                                <div class="col-auto">
                                    <i class="fas fa-running fa-2x text-gray-300 stat-icon"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card border-left-success shadow h-100 py-2 card-stat">
                        <div class="card-body">
                            <div class="row no-gutters align-items-center">
                                <div class="col mr-2">
                                    <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Hasil Treadmill</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800"><?= $total_hasil ?></div>
                                </div>
                                <div class="col-auto">
                                    <i class="fas fa-heartbeat fa-2x text-gray-300 stat-icon"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card border-left-info shadow h-100 py-2 card-stat">
                        <div class="card-body">
                            <div class="row no-gutters align-items-center">
                                <div class="col mr-2">
                                    <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Rata-rata METS</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800"><?= number_format($avg_mets, 2) ?></div>
                                </div>
                                <div class="col-auto">
                                    <i class="fas fa-chart-line fa-2x text-gray-300 stat-icon"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card border-left-warning shadow h-100 py-2 card-stat">
                        <div class="card-body">
                            <div class="row no-gutters align-items-center">
                                <div class="col mr-2">
                                    <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Hari Ini</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800"><?= $today_count ?></div>
                                </div>
                                <div class="col-auto">
                                    <i class="fas fa-calendar-day fa-2x text-gray-300 stat-icon"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Navigation Tabs -->
            <ul class="nav nav-tabs mb-4">
                <li class="nav-item">
                    <a class="nav-link <?= $current_tab === 'input' ? 'active' : '' ?>" href="#input" data-toggle="tab">
                        <i class="fas fa-edit mr-2"></i>Form Input
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $current_tab === 'hasil' ? 'active' : '' ?>" href="#hasil" data-toggle="tab">
                        <i class="fas fa-list mr-2"></i>Hasil
                    </a>
                </li>
            </ul>

            <!-- Tab Content -->
            <div class="tab-content">
                <!-- Input Tab -->
                <div class="tab-pane fade <?= $current_tab === 'input' ? 'show active' : '' ?>" id="input">
                    <!-- Filter Section -->
                    <div class="card shadow-sm mb-4">
                        <div class="card-header bg-light">
                            <h6 class="m-0 font-weight-bold"><i class="fas fa-filter mr-2"></i>Filter Pencarian Pasien</h6>
                        </div>
                        <div class="card-body">
                            <form method="get" class="form-inline">
                                <input type="hidden" name="tab" value="input">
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
                                    <input type="text" name="perusahaan" class="form-control" placeholder="Nama perusahaan" value="<?= htmlspecialchars($perusahaan_filter) ?>">
                                </div>
                                <div class="form-group mr-3 mb-2">
                                    <label for="nama" class="mr-2">Nama:</label>
                                    <input type="text" name="nama" class="form-control" placeholder="Nama pasien" value="<?= htmlspecialchars($nama_filter) ?>">
                                </div>
                                <div class="form-group mr-3 mb-2">
                                    <label for="no_rkm" class="mr-2">No. RM:</label>
                                    <input type="text" name="no_rkm" class="form-control" placeholder="No. Rekam Medis" value="<?= htmlspecialchars($no_rkm_filter) ?>">
                                </div>
                                <button type="submit" class="btn btn-primary mb-2">
                                    <i class="fas fa-search mr-2"></i>Cari
                                </button>
                            </form>
                        </div>
                    </div>

                    <!-- Patient Selection Form -->
                    <form method="post" id="treadmillForm" onkeydown="return event.key != 'Enter';">
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-light">
                                <h6 class="m-0 font-weight-bold"><i class="fas fa-users mr-2"></i>Daftar Pasien yang Memerlukan Pemeriksaan Treadmill</h6>
                            </div>
                            <div class="card-body">
                                <?php if (empty($pasien_list)): ?>
                                    <div class="alert alert-success">
                                        <i class="fas fa-check-circle mr-2"></i>Tidak ada pasien yang membutuhkan input hasil treadmill dengan filter yang dipilih.
                                    </div>
                                <?php else: ?>
                                    <div class="table-responsive">
                                        <table class="table table-bordered table-hover">
                                            <thead class="thead-light">
                                                <tr>
                                                    <th class="text-center">Pilih</th>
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
                                                        <input type="radio" name="no_rkm_medis" value="<?= htmlspecialchars($p['no_rkm_medis']) ?>" required
                                                            data-nama="<?= htmlspecialchars($p['nm_pasien']) ?>"
                                                            data-perusahaan="<?= htmlspecialchars($p['perusahaan']) ?>">
                                                    </td>
                                                    <td>
                                                        <span class="badge badge-primary">
                                                            <?= htmlspecialchars($p['no_rkm_medis']) ?>
                                                        </span>
                                                    </td>
                                                    <td><?= htmlspecialchars($p['nm_pasien']) ?></td>
                                                    <td><?= htmlspecialchars($p['no_ktp']) ?></td>
                                                    <td><?= htmlspecialchars($p['perusahaan'] ?? '-') ?></td>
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
                        <!-- Treadmill Test Form -->
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-light">
                                <h6 class="m-0 font-weight-bold"><i class="fas fa-heartbeat mr-2"></i>Form Treadmill Stress Test</h6>
                            </div>
                            <div class="card-body">
                                <div class="row mb-4">
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label class="font-weight-bold">No. Rekam Medis <span class="text-danger">*</span></label>
                                            <input type="text" class="form-control" id="selected_no_rkm_medis" readonly>
                                            <input type="hidden" name="no_rkm_medis" id="no_rkm_medis">
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label class="font-weight-bold">Nama Pasien <span class="text-danger">*</span></label>
                                            <input type="text" class="form-control" id="nama_pasien" name="nama_pasien" readonly>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label class="font-weight-bold">Perusahaan</label>
                                            <input type="text" class="form-control" id="perusahaan" readonly>
                                        </div>
                                    </div>
                                </div>

                                <div class="form-group mb-4">
                                    <label class="font-weight-bold">Tanggal Pemeriksaan <span class="text-danger">*</span></label>
                                    <input type="date" name="tanggal_periksa" class="form-control" value="<?= date('Y-m-d') ?>" required>
                                </div>

                                <!-- Test Results Section -->
                                <div class="row mb-4">
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label class="font-weight-bold">Total Duration (MM:SS) <span class="text-danger">*</span></label>
                                            <input type="text" name="total_duration" class="form-control" placeholder="Contoh: 6:38" required>
                                            <small class="form-text text-muted">Format: Menit:Detik</small>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label class="font-weight-bold">METS <span class="text-danger">*</span></label>
                                            <input type="number" step="0.01" name="mets" class="form-control" min="0" required>
                                            <small class="form-text text-muted">Metabolic Equivalents</small>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label class="font-weight-bold">HR Peak (bpm) <span class="text-danger">*</span></label>
                                            <input type="number" name="hr_peak" class="form-control" min="0" max="300" required>
                                            <small class="form-text text-muted">Denyut jantung puncak</small>
                                        </div>
                                    </div>
                                </div>

                                <div class="row mb-4">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="font-weight-bold">Reference ECG <span class="text-danger">*</span></label>
                                            <input type="text" name="reference_ecg" class="form-control" required>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="font-weight-bold">Fitness Classification <span class="text-danger">*</span></label>
                                            <input type="text" name="fitness_classification" class="form-control" required>
                                        </div>
                                    </div>
                                </div>

                                <div class="row mb-4">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="font-weight-bold">Functional Capacity <span class="text-danger">*</span></label>
                                            <input type="text" name="functional_capacity" class="form-control" required>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="font-weight-bold">HR Response to Exercise <span class="text-danger">*</span></label>
                                            <input type="text" name="hr_response" class="form-control" required>
                                        </div>
                                    </div>
                                </div>

                                <div class="row mb-4">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="font-weight-bold">BP Response to Exercise <span class="text-danger">*</span></label>
                                            <input type="text" name="bp_response" class="form-control" required>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="font-weight-bold">HR Recovery Response <span class="text-danger">*</span></label>
                                            <input type="text" name="hr_recovery" class="form-control" required>
                                        </div>
                                    </div>
                                </div>

                                <div class="row mb-4">
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label class="font-weight-bold">Chest Pain <span class="text-danger">*</span></label>
                                            <select name="chest_pain" class="form-control" required>
                                                <option value="none">None</option>
                                                <option value="non-anginal">Non-anginal</option>
                                                <option value="typical angina">Typical angina</option>
                                                <option value="atypical angina">Atypical angina</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label class="font-weight-bold">Arrhythmia <span class="text-danger">*</span></label>
                                            <select name="arrhythmia" class="form-control" required>
                                                <option value="none">None</option>
                                                <option value="PVC">PVC</option>
                                                <option value="PAC">PAC</option>
                                                <option value="AF">Atrial Fibrillation</option>
                                                <option value="other">Other</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label class="font-weight-bold">ST Changes <span class="text-danger">*</span></label>
                                            <select name="st_changes" class="form-control" id="st_changes" required>
                                                <option value="none">None</option>
                                                <option value="depression">ST Depression</option>
                                                <option value="elevation">ST Elevation</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>

                                <div class="form-group mb-4" id="st_changes_desc_group">
                                    <label class="font-weight-bold">Keterangan ST Changes</label>
                                    <textarea name="st_changes_description" class="form-control" rows="2" id="st_changes_description" placeholder="Jelaskan perubahan ST yang ditemukan"></textarea>
                                </div>

                                <div class="form-group mb-4">
                                    <label class="font-weight-bold">Overall Impression <span class="text-danger">*</span></label>
                                    <textarea name="impression" class="form-control" rows="3" required placeholder="Masukkan kesan keseluruhan dari tes treadmill"></textarea>
                                </div>

                                <div class="form-group mb-4">
                                    <label class="font-weight-bold">Duke Treadmill Score <span class="text-danger">*</span></label>
                                    <input type="text" name="duke_score" class="form-control" required placeholder="Skor Duke Treadmill">
                                </div>

                                <div class="form-group mb-4">
                                    <label class="font-weight-bold">Recommendation <span class="text-danger">*</span></label>
                                    <textarea name="recommendation" class="form-control" rows="3" required placeholder="Masukkan rekomendasi berdasarkan hasil tes"></textarea>
                                </div>

                                <div class="d-flex justify-content-between">
                                    <button type="submit" name="submit_hasil" class="btn btn-success">
                                        <i class="fas fa-save mr-2"></i>Simpan
                                    </button>
                                    <button type="reset" class="btn btn-secondary">
                                        <i class="fas fa-undo mr-2"></i>Reset
                                    </button>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                    </form>
                </div>

                <!-- Results Tab -->
                <div class="tab-pane fade <?= $current_tab === 'hasil' ? 'show active' : '' ?>" id="hasil">
                    <div class="card shadow-sm">
                        <div class="card-header bg-light d-flex justify-content-between align-items-center">
                            <h6 class="m-0 font-weight-bold"><i class="fas fa-list mr-2"></i>Data Hasil Treadmill Stress Test</h6>
                            <div>
                                <a href="input_treadmill.php?tab=input" class="btn btn-sm btn-primary">
                                    <i class="fas fa-plus mr-2"></i>Baru
                                </a>
                                <button id="refreshBtn" class="btn btn-sm btn-success">
                                    <i class="fas fa-sync-alt mr-2"></i>Refresh
                                </button>
                            </div>
                        </div>
                        <div class="card-body">
                            <!-- Filter Section for Results -->
                            <div class="card shadow-sm mb-4">
                                <div class="card-header bg-light">
                                    <h6 class="m-0 font-weight-bold"><i class="fas fa-filter mr-2"></i>Filter Hasil</h6>
                                </div>
                                <div class="card-body">
                                    <form method="get" class="form-inline">
                                        <input type="hidden" name="tab" value="hasil">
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
                                            <input type="text" name="perusahaan" class="form-control" placeholder="Nama perusahaan" value="<?= htmlspecialchars($perusahaan_filter) ?>">
                                        </div>
                                        <div class="form-group mr-3 mb-2">
                                            <label for="nama" class="mr-2">Nama:</label>
                                            <input type="text" name="nama" class="form-control" placeholder="Nama pasien" value="<?= htmlspecialchars($nama_filter) ?>">
                                        </div>
                                        <div class="form-group mr-3 mb-2">
                                            <label for="no_rkm" class="mr-2">No. RM:</label>
                                            <input type="text" name="no_rkm" class="form-control" placeholder="No. Rekam Medis" value="<?= htmlspecialchars($no_rkm_filter) ?>">
                                        </div>
                                        <button type="submit" class="btn btn-primary mb-2">
                                            <i class="fas fa-search mr-2"></i>Cari
                                        </button>
                                    </form>
                                </div>
                            </div>

                            <div class="table-responsive">
                                <table class="table table-bordered table-hover">
                                    <thead class="thead-light">
                                        <tr>
                                            <th class="text-center">No</th>
                                            <th>Tgl. Periksa</th>
                                            <th>No. RM</th>
                                            <th>Nama Pasien</th>
                                            <th>Perusahaan</th>
                                            <th class="text-center">HR Peak</th>
                                            <th class="text-center">METS</th>
                                            <th>Impression</th>
                                            <th>Recommendation</th>
                                            <th class="text-center">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($hasil_treadmill)): ?>
                                            <tr>
                                                <td colspan="10" class="text-center py-4">
                                                    <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                                                    <p class="text-muted">Tidak ada data hasil treadmill</p>
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($hasil_treadmill as $i => $row): ?>
                                            <tr>
                                                <td class="text-center"><?= $i + 1 ?></td>
                                                <td><?= date('d-m-Y', strtotime($row['tanggal_periksa'])) ?></td>
                                                <td>
                                                    <span class="badge badge-primary">
                                                        <?= htmlspecialchars($row['no_rkm_medis']) ?>
                                                    </span>
                                                </td>
                                                <td><?= htmlspecialchars($row['nm_pasien']) ?></td>
                                                <td><?= htmlspecialchars($row['perusahaan'] ?? '-') ?></td>
                                                <td class="text-center"><?= htmlspecialchars($row['hr_peak']) ?> bpm</td>
                                                <td class="text-center"><?= number_format($row['mets'], 2) ?></td>
                                                <td><?= htmlspecialchars($row['impression']) ?></td>
                                                <td><?= htmlspecialchars($row['recommendation'] ?? '') ?></td>
                                                <td class="text-center">
                                                    <button class="btn btn-sm btn-info btn-detail" data-id="<?= $row['id'] ?>" title="Detail">
                                                        <i class="fas fa-eye"></i>
                                                    </button>
                                                    <button class="btn btn-sm btn-warning btn-edit" data-id="<?= $row['id'] ?>" title="Edit">
                                                        <i class="fas fa-edit"></i>
                                                    </button>
                                                    <a href="cetak_treadmill.php?registrasi_mcu_id=<?= $row['registrasi_mcu_id'] ?>" target="_blank" class="btn btn-sm btn-success" title="Cetak">
                                                        <i class="fas fa-print"></i>
                                                    </a>
                                                    <button class="btn btn-sm btn-danger btn-delete" 
                                                            data-id="<?= $row['id'] ?>" 
                                                            data-nama="<?= htmlspecialchars($row['nm_pasien']) ?>"
                                                            title="Hapus">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <!-- /.container-fluid -->

        <?php
        // Include footer
        include 'footer_dokter.php';
        ?>
    </div>
    <!-- End of Main Content -->
</div>
<!-- End of Content Wrapper -->

<!-- Detail Modal -->
<div class="modal fade" id="detailModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title">
                    <i class="fas fa-info-circle mr-2"></i>Detail Treadmill Stress Test
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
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
            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title">
                    <i class="fas fa-edit mr-2"></i>Edit Hasil Treadmill
                </h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form method="post" id="editForm">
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
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title">
                    <i class="fas fa-exclamation-triangle mr-2"></i>Konfirmasi Hapus
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <p>Apakah Anda yakin ingin menghapus hasil treadmill untuk pasien <span id="deletePatientName" class="font-weight-bold"></span>?</p>
                <p class="text-danger">
                    <i class="fas fa-exclamation-circle mr-2"></i>
                    Tindakan ini tidak dapat dibatalkan!
                </p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button>
                <a id="deleteConfirmBtn" href="#" class="btn btn-danger">
                    <i class="fas fa-trash mr-2"></i>Hapus
                </a>
            </div>
        </div>
    </div>
</div>

<script>
// =============================================================================
// JAVASCRIPT FUNCTIONS
// =============================================================================

$(document).ready(function() {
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

    // ST Changes dropdown handler
    $('#st_changes').change(function() {
        var stChangesValue = $(this).val();
        if (stChangesValue === 'depression' || stChangesValue === 'elevation') {
            $('#st_changes_desc_group').show();
            $('#st_changes_description').prop('required', true);
        } else {
            $('#st_changes_desc_group').hide();
            $('#st_changes_description').prop('required', false);
            $('#st_changes_description').val('');
        }
    });

    // Trigger initial state
    $('#st_changes').trigger('change');

    // Detail button handler
    $(document).on('click', '.btn-detail', function() {
        var id = $(this).data('id');
        $('#detailModal').modal('show');
        
        $.ajax({
            url: 'detail_treadmill.php',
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
            url: 'edit_treadmill.php',
            type: 'GET',
            data: {id: id},
            success: function(response) {
                $('#editModalContent').html(response);
                
                // Set up ST Changes handler for edit form
                $('#editModalContent select[name="st_changes"]').change(function() {
                    var value = $(this).val();
                    if (value === 'depression' || value === 'elevation') {
                        $('#editModalContent #st_changes_desc_group').show();
                        $('#editModalContent textarea[name="st_changes_description"]').prop('required', true);
                    } else {
                        $('#editModalContent #st_changes_desc_group').hide();
                        $('#editModalContent textarea[name="st_changes_description"]').prop('required', false);
                    }
                });
                
                // Trigger initial state
                $('#editModalContent select[name="st_changes"]').trigger('change');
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
        $('#deleteConfirmBtn').attr('href', '?delete_id=' + id + '&tab=' + getCurrentTab());
        $('#deleteModal').modal('show');
    });

    // Get current tab from URL
    function getCurrentTab() {
        const urlParams = new URLSearchParams(window.location.search);
        return urlParams.get('tab') || 'input';
    }

    // Form validation
    $('#treadmillForm').submit(function(e) {
        // Check if patient is selected
        if (!$('input[name="no_rkm_medis"]:checked').val()) {
            alert('Silakan pilih pasien terlebih dahulu!');
            e.preventDefault();
            return false;
        }

        // Validate time format (MM:SS)
        const durationInput = $('input[name="total_duration"]');
        const durationValue = durationInput.val();
        const timeRegex = /^\d{1,2}:\d{2}$/;
        
        if (!timeRegex.test(durationValue)) {
            alert('Format waktu tidak valid. Gunakan format MM:SS (contoh: 6:38)');
            durationInput.focus();
            e.preventDefault();
            return false;
        }

        // Validate HR Peak range
        const hrPeak = parseInt($('input[name="hr_peak"]').val());
        if (isNaN(hrPeak) || hrPeak < 40 || hrPeak > 250) {
            alert('HR Peak harus antara 40-250 bpm');
            $('input[name="hr_peak"]').focus();
            e.preventDefault();
            return false;
        }

        // Validate METS
        const mets = parseFloat($('input[name="mets"]').val());
        if (isNaN(mets) || mets < 1 || mets > 20) {
            alert('METS harus antara 1-20');
            $('input[name="mets"]').focus();
            e.preventDefault();
            return false;
        }

        return true;
    });
});
</script>

<style>
/* Custom CSS untuk konsistensi dengan layout lain */
.card-stat {
    transition: transform 0.3s;
}

.card-stat:hover {
    transform: translateY(-5px);
}

.stat-icon {
    transition: all 0.3s;
}

.card-stat:hover .stat-icon {
    color: #5a5c69 !important;
}

.table-hover tbody tr:hover {
    background-color: rgba(78, 115, 223, 0.05);
}

.nav-tabs .nav-link {
    border: 1px solid transparent;
    border-top-left-radius: 0.35rem;
    border-top-right-radius: 0.35rem;
    transition: all 0.3s;
}

.nav-tabs .nav-link:hover {
    border-color: #e3e6f0 #e3e6f0 #dee2e6;
}

.nav-tabs .nav-link.active {
    color: #4e73df;
    background-color: #fff;
    border-color: #dee2e6 #dee2e6 #fff;
}

.required-field:after {
    content: " *";
    color: red;
}

.form-text.text-muted {
    font-size: 0.85rem;
}

#st_changes_desc_group {
    display: none;
}

.text-danger {
    color: #dc3545;
}
</style>
