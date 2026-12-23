<?php
// =============================================================================
// JAKARTA CARDIOVASCULAR SCORE (JCS) & FRAMINGHAM RISK SCORE - SISTEM MCU
// =============================================================================

// Set judul halaman untuk header.php
$page_title = "JAKARTA CARDIOVASCULAR SCORE (JCS) & FRAMINGHAM RISK SCORE";

// 1. INISIALISASI & KEAMANAN
// =============================================================================

session_start();

// Cek login dan role - SIMPAN INI
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

$admin_data = $_SESSION['user'];
$admin_nama = $admin_data['nama'] ?? 'Administrator';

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
// 3. INISIALISASI VARIABEL
// =============================================================================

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
    
    $stmt = $koneksi->prepare("SELECT c.*, p.nm_pasien, p.no_ktp, p.umur as umur_pasien, p.jk as jk_pasien 
                              FROM cardiovascular_scores c
                              JOIN pasien p ON c.no_rkm_medis = p.no_rkm_medis
                              WHERE c.id = ?");
    
    if ($stmt) {
        $stmt->bind_param("i", $edit_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $edit_data = $result->fetch_assoc();
    }
}

// Parameter filter
$tanggal_mulai = $_GET['tanggal_mulai'] ?? date('Y-m-d', strtotime('-1 week'));
$tanggal_selesai = $_GET['tanggal_selesai'] ?? date('Y-m-d');
$perusahaan_filter = $_GET['perusahaan'] ?? '';
$nama_filter = $_GET['nama'] ?? '';

// =============================================================================
// 4. PROSES DELETE
// =============================================================================

if (isset($_GET['hapus'])) {
    $hapus_id = (int)$_GET['hapus'];
    
    try {
        $stmt = $koneksi->prepare("DELETE FROM cardiovascular_scores WHERE id = ?");
        $stmt->bind_param('i', $hapus_id);
        
        if ($stmt->execute()) {
            $_SESSION['sukses'] = true;
        } else {
            $_SESSION['error'] = "Gagal menghapus data skoring kardiovaskular";
        }
    } catch (Exception $e) {
        $_SESSION['error'] = 'Error: ' . $e->getMessage();
    }
    
    header("Location: cardiovascular_scores.php");
    exit;
}

// =============================================================================
// 5. PROSES POST (SAVE/UPDATE)
// =============================================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate CSRF token
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['error'] = "Token keamanan tidak valid";
        header("Location: cardiovascular.php" . ($is_edit ? "?edit=" . $_POST['id'] : ""));
        exit;
    }
    
    // Validate required fields
    $required = ['no_rkm_medis', 'tanggal_pemeriksaan', 'umur', 'jenis_kelamin', 'dokter_pemeriksa'];
    foreach ($required as $field) {
        if (empty($_POST[$field])) {
            $_SESSION['error'] = "Field " . ucfirst(str_replace('_', ' ', $field)) . " harus diisi";
            header("Location: cardiovascular_scores.php" . ($is_edit ? "?edit=" . $_POST['id'] : ""));
            exit;
        }
    }
    
    // JCS Parameters validation
    $jcs_params = ['jcs_gender', 'jcs_umur', 'jcs_tekanan_darah', 'jcs_imt', 'jcs_merokok', 'jcs_dm', 'jcs_aktivitas'];
    foreach ($jcs_params as $param) {
        if (!isset($_POST[$param]) || $_POST[$param] === '') {
            $_SESSION['error'] = "Field " . strtoupper($param) . " harus diisi";
            header("Location: cardiovascular_scores.php" . ($is_edit ? "?edit=" . $_POST['id'] : ""));
            exit;
        }
    }
    
    // FRS Parameters validation
    $frs_params = ['frs_umur', 'frs_kolesterol', 'frs_hdl', 'frs_td', 'frs_dm', 'frs_smoking'];
    foreach ($frs_params as $param) {
        if (!isset($_POST[$param]) || $_POST[$param] === '') {
            $_SESSION['error'] = "Field " . strtoupper($param) . " harus diisi";
            header("Location: cardiovascular.php" . ($is_edit ? "?edit=" . $_POST['id'] : ""));
            exit;
        }
    }
    
    // Sanitize input
    $no_rkm_medis = $koneksi->real_escape_string($_POST['no_rkm_medis'] ?? '');
    $tanggal_pemeriksaan = $koneksi->real_escape_string($_POST['tanggal_pemeriksaan'] ?? date('Y-m-d'));
    $umur = intval($_POST['umur'] ?? 0);
    
    // Fix jenis_kelamin values
    $jenis_kelamin_input = $_POST['jenis_kelamin'] ?? '';
    $jenis_kelamin = 'Lainnya';
    if ($jenis_kelamin_input === 'L' || $jenis_kelamin_input === 'Laki-laki') {
        $jenis_kelamin = 'Laki-laki';
    } elseif ($jenis_kelamin_input === 'P' || $jenis_kelamin_input === 'Perempuan') {
        $jenis_kelamin = 'Perempuan';
    }
    
    $dokter_pemeriksa = $koneksi->real_escape_string($_POST['dokter_pemeriksa'] ?? '');
    $keterangan = $koneksi->real_escape_string($_POST['keterangan'] ?? '');
    
    // JCS Parameters
    $jcs_gender = intval($_POST['jcs_gender'] ?? 0);
    $jcs_umur = intval($_POST['jcs_umur'] ?? 0);
    $jcs_tekanan_darah = intval($_POST['jcs_tekanan_darah'] ?? 0);
    $jcs_imt = intval($_POST['jcs_imt'] ?? 0);
    $jcs_merokok = intval($_POST['jcs_merokok'] ?? 0);
    $jcs_dm = intval($_POST['jcs_dm'] ?? 0);
    $jcs_aktivitas = intval($_POST['jcs_aktivitas'] ?? 0);
    
    // FRS Parameters
    $frs_umur = intval($_POST['frs_umur'] ?? 0);
    $frs_kolesterol = intval($_POST['frs_kolesterol'] ?? 0);
    $frs_hdl = intval($_POST['frs_hdl'] ?? 0);
    $frs_td = intval($_POST['frs_td'] ?? 0);
    $frs_dm = intval($_POST['frs_dm'] ?? 0);
    $frs_smoking = intval($_POST['frs_smoking'] ?? 0);
    
    // Calculate scores
    $total_jcs = $jcs_gender + $jcs_umur + $jcs_tekanan_darah + $jcs_imt + $jcs_merokok + $jcs_dm + $jcs_aktivitas;
    $total_frs = $frs_umur + $frs_kolesterol + $frs_hdl + $frs_td + $frs_dm + $frs_smoking;
    
    // Interpretasi JCS
    $kategori_jcs = "Risiko Rendah (-7 s/d 1)";
    if ($total_jcs >= 2 && $total_jcs <= 4) {
        $kategori_jcs = "Risiko Sedang (2 s/d 4)";
    } elseif ($total_jcs >= 5) {
        $kategori_jcs = "Risiko Tinggi (≥5)";
    }
    
    // Interpretasi FRS
    $kategori_frs = "Risiko Rendah (<10%)";
    if ($total_frs >= 10 && $total_frs <= 19) {
        $kategori_frs = "Risiko Sedang (10-19%)";
    } elseif ($total_frs >= 20) {
        $kategori_frs = "Risiko Tinggi (≥20%)";
    }
    
    // Start transaction
    $koneksi->begin_transaction();
    
    try {
        // Get registrasi_mcu_id
        $registrasi_mcu_id = 0;
        
        if (isset($_POST['selected_registrasi_id']) && !empty($_POST['selected_registrasi_id'])) {
            $registrasi_mcu_id = intval($_POST['selected_registrasi_id']);
        } else {
            // Fallback: cari berdasarkan no_rkm_medis
            $stmt = $koneksi->prepare("SELECT id FROM registrasi_mcu WHERE no_rkm_medis = ? ORDER BY tanggal DESC LIMIT 1");
            $stmt->bind_param("s", $no_rkm_medis);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res && $res->num_rows > 0) {
                $row = $res->fetch_assoc();
                $registrasi_mcu_id = $row['id'];
            }
        }
        
        if ($is_edit) {
            // Get patient name for update
            $nama_pasien = '';
            $stmt_pasien = $koneksi->prepare("SELECT nm_pasien FROM pasien WHERE no_rkm_medis = ?");
            $stmt_pasien->bind_param("s", $no_rkm_medis);
            $stmt_pasien->execute();
            $result_pasien = $stmt_pasien->get_result();
            if ($row_pasien = $result_pasien->fetch_assoc()) {
                $nama_pasien = $row_pasien['nm_pasien'];
            }
            
            // Prepare update query
            $query = "UPDATE cardiovascular_scores SET 
                no_rkm_medis = ?, 
                registrasi_mcu_id = ?,
                nama_pasien = ?,
                tanggal_pemeriksaan = ?, 
                umur = ?,
                jenis_kelamin = ?,
                dokter_pemeriksa = ?,
                jcs_gender = ?,
                jcs_umur = ?,
                jcs_tekanan_darah = ?,
                jcs_imt = ?,
                jcs_merokok = ?,
                jcs_dm = ?,
                jcs_aktivitas = ?,
                total_jcs = ?,
                kategori_jcs = ?,
                frs_umur = ?,
                frs_kolesterol = ?,
                frs_hdl = ?,
                frs_td = ?,
                frs_dm = ?,
                frs_smoking = ?,
                total_frs = ?,
                kategori_frs = ?,
                keterangan = ?,
                updated_at = NOW()
                WHERE id = ?";
            
            $stmt = $koneksi->prepare($query);
            $stmt->bind_param("sissssiiiiiiisiiiiiisssi",
                $no_rkm_medis,
                $registrasi_mcu_id,
                $nama_pasien,
                $tanggal_pemeriksaan,
                $umur,
                $jenis_kelamin,
                $dokter_pemeriksa,
                $jcs_gender,
                $jcs_umur,
                $jcs_tekanan_darah,
                $jcs_imt,
                $jcs_merokok,
                $jcs_dm,
                $jcs_aktivitas,
                $total_jcs,
                $kategori_jcs,
                $frs_umur,
                $frs_kolesterol,
                $frs_hdl,
                $frs_td,
                $frs_dm,
                $frs_smoking,
                $total_frs,
                $kategori_frs,
                $keterangan,
                $_POST['id']
            );
        } else {
            // Get patient name for insert
            $nama_pasien = '';
            $stmt_pasien = $koneksi->prepare("SELECT nm_pasien FROM pasien WHERE no_rkm_medis = ?");
            $stmt_pasien->bind_param("s", $no_rkm_medis);
            $stmt_pasien->execute();
            $result_pasien = $stmt_pasien->get_result();
            if ($row_pasien = $result_pasien->fetch_assoc()) {
                $nama_pasien = $row_pasien['nm_pasien'];
            }
            
            // Prepare insert query
            $query = "INSERT INTO cardiovascular_scores 
                (no_rkm_medis, registrasi_mcu_id, nama_pasien, tanggal_pemeriksaan, 
                 umur, jenis_kelamin, dokter_pemeriksa,
                 jcs_gender, jcs_umur, jcs_tekanan_darah, jcs_imt, jcs_merokok, jcs_dm, jcs_aktivitas,
                 total_jcs, kategori_jcs,
                 frs_umur, frs_kolesterol, frs_hdl, frs_td, frs_dm, frs_smoking,
                 total_frs, kategori_frs,
                 keterangan) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            
            $stmt = $koneksi->prepare($query);
            $stmt->bind_param("sissssiiiiiiisiiiiiisss",
                $no_rkm_medis,
                $registrasi_mcu_id,
                $nama_pasien,
                $tanggal_pemeriksaan,
                $umur,
                $jenis_kelamin,
                $dokter_pemeriksa,
                $jcs_gender,
                $jcs_umur,
                $jcs_tekanan_darah,
                $jcs_imt,
                $jcs_merokok,
                $jcs_dm,
                $jcs_aktivitas,
                $total_jcs,
                $kategori_jcs,
                $frs_umur,
                $frs_kolesterol,
                $frs_hdl,
                $frs_td,
                $frs_dm,
                $frs_smoking,
                $total_frs,
                $kategori_frs,
                $keterangan
            );
        }
        
        if ($stmt->execute()) {
            $koneksi->commit();
            $_SESSION['sukses'] = true;
            header("Location: cardiovascular_scores.php" . ($is_edit ? "?edit=" . $_POST['id'] : ""));
            exit;
        } else {
            throw new Exception("Database error: " . $stmt->error);
        }
        
    } catch (Exception $e) {
        $koneksi->rollback();
        $_SESSION['error'] = "Terjadi kesalahan sistem: " . $e->getMessage();
        header("Location: cardiovascular.php" . ($is_edit ? "?edit=" . $_POST['id'] : ""));
        exit;
    }
}

// =============================================================================
// 6. QUERY DATA
// =============================================================================

// Get all cardiovascular scores for display
$hasil_cardiovascular = [];
try {
    $stmt = $koneksi->prepare("SELECT c.*, p.nm_pasien, p.no_ktp, p.umur as umur_pasien, p.jk as jk_pasien,
                              IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan,
                              d.nama as nama_dokter
                              FROM cardiovascular_scores c
                              JOIN pasien p ON c.no_rkm_medis = p.no_rkm_medis
                              JOIN registrasi_mcu rm ON c.registrasi_mcu_id = rm.id
                              LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
                              LEFT JOIN dokter d ON c.dokter_pemeriksa = d.nik
                              ORDER BY c.tanggal_pemeriksaan DESC");
    if ($stmt) {
        $stmt->execute();
        $result = $stmt->get_result();
        $hasil_cardiovascular = $result->fetch_all(MYSQLI_ASSOC);
    }
} catch (Exception $e) {
    $error_msg = 'Error fetching results: ' . $e->getMessage();
}

// Get patients who need cardiovascular screening
$pasien_list = [];
try {
    $stmt = $koneksi->prepare("
        SELECT DISTINCT r.id as registrasi_id, r.no_rkm_medis, p.nm_pasien, p.no_ktp, p.umur, p.jk,
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan,
        r.paket_id, r.tindakan_ids, r.tanggal
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE (
            r.paket_id IN (
                SELECT DISTINCT pd.paket_id 
                FROM paket_detail pd 
                WHERE pd.tindakan_id = 43
            )
            OR 
            (r.tindakan_ids IS NOT NULL AND FIND_IN_SET('43', r.tindakan_ids) > 0)
        )
        AND NOT EXISTS (
            SELECT 1 FROM cardiovascular_scores c 
            WHERE c.no_rkm_medis = r.no_rkm_medis 
            AND c.registrasi_mcu_id = r.id
        )
        ORDER BY r.tanggal DESC
    ");
    
    if ($stmt) {
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $pasien_list[] = $row;
        }
    }
} catch (Exception $e) {
    $error_msg .= ' Error fetching patient data: ' . $e->getMessage();
}

// Get list of doctors
$dokter_list = [];
try {
    $stmt = $koneksi->prepare("SELECT nik, nama, sip FROM dokter ORDER BY nama");
    if ($stmt) {
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $dokter_list[] = $row;
        }
    }
} catch (Exception $e) {
    $error_msg .= ' Error fetching doctor data: ' . $e->getMessage();
}

// =============================================================================
// 7. INCLUDE KOMPONEN LAYOUT
// =============================================================================

// Include header
include 'header.php';

// Include sidebar secara manual
include 'sidebar.php';
?>

<!-- Content Wrapper -->
<div id="content-wrapper" class="d-flex flex-column">
    <!-- Main Content -->
    <div id="content">
        <?php
        // Include navbar secara manual
        include 'navbar.php';
        ?>
        
        <!-- Begin Page Content -->
        <div class="container-fluid">
            <!-- Page Heading -->
            <div class="d-sm-flex align-items-center justify-content-between mb-4">
                <h1 class="h3 mb-0 text-gray-800">JAKARTA CARDIOVASCULAR SCORE (JCS) & FRAMINGHAM RISK SCORE</h1>
                <div>
                    <div class="text-muted small"><?php echo date('l, d F Y'); ?></div>
                </div>
            </div>

            <!-- Notifications -->
            <?php if ($error_msg): ?>
                <div class="alert alert-danger alert-dismissible fade show animate__animated animate__fadeInDown">
                    <strong><i class="fas fa-exclamation-triangle mr-2"></i>Gagal!</strong> <?= htmlspecialchars($error_msg) ?>
                    <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
            <?php elseif ($sukses_simpan): ?>
                <div class="alert alert-success alert-dismissible fade show animate__animated animate__fadeInDown">
                    <strong><i class="fas fa-check-circle mr-2"></i>Berhasil!</strong> Data skoring kardiovaskular berhasil disimpan.
                    <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
            <?php endif; ?>

            <!-- Statistics Cards -->
            <div class="row mb-4">
                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card border-left-primary shadow h-100 py-2 card-stat">
                        <div class="card-body">
                            <div class="row no-gutters align-items-center">
                                <div class="col mr-2">
                                    <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Total Skoring</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800"><?= count($hasil_cardiovascular) ?></div>
                                </div>
                                <div class="col-auto">
                                    <i class="fas fa-heartbeat fa-2x text-gray-300 stat-icon"></i>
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
                                    <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Skoring Baru</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">
                                        <?php 
                                        $today = date('Y-m-d');
                                        $new_query = $koneksi->prepare("SELECT COUNT(*) as count FROM cardiovascular_scores WHERE DATE(tanggal_pemeriksaan) = ?");
                                        $new_query->bind_param("s", $today);
                                        $new_query->execute();
                                        $new_result = $new_query->get_result();
                                        $new_count = $new_result->fetch_assoc()['count'];
                                        echo $new_count;
                                        ?>
                                    </div>
                                </div>
                                <div class="col-auto">
                                    <i class="fas fa-user-plus fa-2x text-gray-300 stat-icon"></i>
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
                                    <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Risiko Tinggi</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">
                                        <?php 
                                        $high_query = $koneksi->prepare("SELECT COUNT(*) as count FROM cardiovascular_scores WHERE total_jcs >= 5 OR total_frs >= 20");
                                        $high_query->execute();
                                        $high_result = $high_query->get_result();
                                        $high_count = $high_result->fetch_assoc()['count'];
                                        echo $high_count;
                                        ?>
                                    </div>
                                </div>
                                <div class="col-auto">
                                    <i class="fas fa-exclamation-triangle fa-2x text-gray-300 stat-icon"></i>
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
                                    <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Menunggu Skoring</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">
                                        <?= count($pasien_list) ?>
                                    </div>
                                </div>
                                <div class="col-auto">
                                    <i class="fas fa-clock fa-2x text-gray-300 stat-icon"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Navigation Tabs -->
            <ul class="nav nav-tabs mb-4">
                <li class="nav-item">
                    <a class="nav-link <?= $is_edit ? 'active' : '' ?>" href="#input" data-toggle="tab">
                        <i class="fas fa-edit mr-2"></i>Form Skoring
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= !$is_edit ? 'active' : '' ?>" href="#list" data-toggle="tab">
                        <i class="fas fa-list mr-2"></i>Hasil Skoring
                    </a>
                </li>
            </ul>

            <!-- Tab Content -->
            <div class="tab-content">
                <!-- Input Skoring Tab -->
                <div class="tab-pane fade <?= $is_edit ? 'show active' : '' ?>" id="input">
                    <!-- Filter Pencarian -->
                    <div class="card shadow-sm mb-4">
                        <div class="card-header bg-light">
                            <h6 class="m-0 font-weight-bold"><i class="fas fa-filter mr-2"></i>Filter Pencarian Pasien</h6>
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

                    <form method="post" id="cardiovascularForm">
                        <!-- CSRF Token -->
                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                        <?php if ($is_edit): ?>
                            <input type="hidden" name="id" value="<?= $edit_id ?>">
                        <?php endif; ?>
                        
                        <!-- Pilih Pasien -->
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-light">
                                <h6 class="m-0 font-weight-bold"><i class="fas fa-user mr-2"></i>Data Pasien</h6>
                            </div>
                            <div class="card-body">
                                <?php if (!$is_edit && empty($pasien_list)): ?>
                                    <div class="alert alert-success">
                                        <i class="fas fa-check-circle mr-2"></i>Tidak ada pasien yang membutuhkan skoring kardiovaskular
                                    </div>
                                <?php else: ?>
                                    <?php if (!$is_edit): ?>
                                        <div class="table-responsive">
                                            <table class="table table-bordered">
                                                <thead class="thead-light">
                                                    <tr>
                                                        <th>Pilih</th>
                                                        <th>No. RM</th>
                                                        <th>Nama Pasien</th>
                                                        <th>No. KTP</th>
                                                        <th>Umur</th>
                                                        <th>Jenis Kelamin</th>
                                                        <th>Perusahaan</th>
                                                        <th>Tanggal Daftar</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach ($pasien_list as $p): ?>
                                                    <tr>
                                                        <td class="text-center">
                                                            <input type="radio" name="no_rkm_medis_selector" value="<?= htmlspecialchars($p['no_rkm_medis']) ?>" required
                                                                data-nama="<?= htmlspecialchars($p['nm_pasien']) ?>"
                                                                data-umur="<?= htmlspecialchars($p['umur']) ?>"
                                                                data-jk="<?= htmlspecialchars($p['jk']) ?>"
                                                                data-perusahaan="<?= htmlspecialchars($p['perusahaan']) ?>"
                                                                data-registrasi-id="<?= htmlspecialchars($p['registrasi_id']) ?>">
                                                        </td>
                                                        <td><?= htmlspecialchars($p['no_rkm_medis']) ?></td>
                                                        <td><?= htmlspecialchars($p['nm_pasien']) ?></td>
                                                        <td><?= htmlspecialchars($p['no_ktp']) ?></td>
                                                        <td><?= htmlspecialchars($p['umur']) ?> tahun</td>
                                                        <td><?= htmlspecialchars($p['jk']) ?></td>
                                                        <td class="company-column"><?= htmlspecialchars($p['perusahaan'] ?? '-') ?></td>
                                                        <td><?= !empty($p['tanggal']) ? date('d-m-Y', strtotime($p['tanggal'])) : 'N/A' ?></td>
                                                    </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <!-- Data Pasien yang Dipilih -->
                                    <div class="form-row mb-4">
                                        <div class="col-md-3 mb-3">
                                            <label class="font-weight-bold">No. Rekam Medis <span class="text-danger">*</span></label>
                                            <input type="text" class="form-control" id="selected_no_rkm_medis" readonly
                                                   value="<?= htmlspecialchars($edit_data['no_rkm_medis'] ?? '') ?>">
                                            <input type="hidden" name="no_rkm_medis" id="no_rkm_medis" 
                                                   value="<?= htmlspecialchars($edit_data['no_rkm_medis'] ?? '') ?>">
                                            <input type="hidden" name="selected_registrasi_id" id="selected_registrasi_id" 
                                                   value="<?= htmlspecialchars($edit_data['registrasi_mcu_id'] ?? '') ?>">
                                        </div>
                                        <div class="col-md-3 mb-3">
                                            <label class="font-weight-bold">Nama Pasien</label>
                                            <input type="text" class="form-control" id="nama_pasien" readonly
                                                   value="<?= htmlspecialchars($edit_data['nm_pasien'] ?? '') ?>">
                                        </div>
                                        <div class="col-md-2 mb-3">
                                            <label class="font-weight-bold">Umur <span class="text-danger">*</span></label>
                                            <input type="number" class="form-control" name="umur" id="umur" 
                                                   value="<?= htmlspecialchars($edit_data['umur'] ?? '') ?>" required>
                                        </div>
                                        <div class="col-md-2 mb-3">
                                            <label class="font-weight-bold">Jenis Kelamin <span class="text-danger">*</span></label>
                                            <select name="jenis_kelamin" class="form-control" required>
                                                <option value="">Pilih</option>
                                                <option value="Laki-laki" <?= (isset($edit_data['jenis_kelamin']) && $edit_data['jenis_kelamin'] == 'Laki-laki') ? 'selected' : '' ?>>Laki-laki</option>
                                                <option value="Perempuan" <?= (isset($edit_data['jenis_kelamin']) && $edit_data['jenis_kelamin'] == 'Perempuan') ? 'selected' : '' ?>>Perempuan</option>
                                            </select>
                                        </div>
                                        <div class="col-md-2 mb-3">
                                            <label class="font-weight-bold">Tanggal Pemeriksaan <span class="text-danger">*</span></label>
                                            <input type="date" name="tanggal_pemeriksaan" class="form-control" 
                                                   value="<?= htmlspecialchars($edit_data['tanggal_pemeriksaan'] ?? date('Y-m-d')) ?>" required>
                                        </div>
                                    </div>

                                    <!-- Dokter dan Perusahaan -->
                                    <div class="form-row mb-4">
                                        <div class="col-md-6 mb-3">
                                            <label class="font-weight-bold">Dokter Pemeriksa <span class="text-danger">*</span></label>
                                            <select name="dokter_pemeriksa" class="form-control" required>
                                                <option value="">-- Pilih Dokter --</option>
                                                <?php foreach ($dokter_list as $dokter): ?>
                                                <option value="<?= htmlspecialchars($dokter['nik']) ?>"
                                                    <?= (isset($edit_data['dokter_pemeriksa']) && $edit_data['dokter_pemeriksa'] == $dokter['nik']) ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars($dokter['nama']) ?> (<?= htmlspecialchars($dokter['sip']) ?>)
                                                </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="font-weight-bold">Perusahaan</label>
                                            <input type="text" class="form-control" id="perusahaan" readonly
                                                   value="<?= htmlspecialchars($edit_data['perusahaan'] ?? '') ?>">
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <?php if ((!$is_edit && !empty($pasien_list)) || $is_edit): ?>
                        <!-- Form Skoring -->
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-light">
                                <h6 class="m-0 font-weight-bold"><i class="fas fa-clipboard-list mr-2"></i>Form Skoring Kardiovaskular</h6>
                            </div>
                            <div class="card-body">
                                <!-- JAKARTA CARDIOVASCULAR SCORE (JCS) Section -->
                                <div class="scoring-section">
                                    <h5 class="font-weight-bold text-primary">
                                        <i class="fas fa-heartbeat mr-2"></i>JAKARTA CARDIOVASCULAR SCORE (JCS)
                                    </h5>
                                    
                                    <div class="form-row">
                                        <div class="col-md-6 mb-3">
                                            <label class="font-weight-bold">Jenis Kelamin <span class="text-danger">*</span></label>
                                            <div>
                                                <div class="form-check form-check-inline">
                                                    <input class="form-check-input" type="radio" name="jcs_gender" id="jcs_gender_p" value="0" required
                                                           <?= (isset($edit_data['jcs_gender']) && $edit_data['jcs_gender'] == 0) ? 'checked' : '' ?>>
                                                    <label class="form-check-label" for="jcs_gender_p">Perempuan (0)</label>
                                                </div>
                                                <div class="form-check form-check-inline">
                                                    <input class="form-check-input" type="radio" name="jcs_gender" id="jcs_gender_l" value="1" required
                                                           <?= (isset($edit_data['jcs_gender']) && $edit_data['jcs_gender'] == 1) ? 'checked' : '' ?>>
                                                    <label class="form-check-label" for="jcs_gender_l">Laki-laki (1)</label>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <div class="col-md-6 mb-3">
                                            <label class="font-weight-bold">Umur <span class="text-danger">*</span></label>
                                            <select name="jcs_umur" class="form-control" required>
                                                <option value="">-- Pilih Rentang Umur --</option>
                                                <option value="-4" <?= (isset($edit_data['jcs_umur']) && $edit_data['jcs_umur'] == -4) ? 'selected' : '' ?>>25-34 (-4)</option>
                                                <option value="-3" <?= (isset($edit_data['jcs_umur']) && $edit_data['jcs_umur'] == -3) ? 'selected' : '' ?>>35-39 (-3)</option>
                                                <option value="-2" <?= (isset($edit_data['jcs_umur']) && $edit_data['jcs_umur'] == -2) ? 'selected' : '' ?>>40-44 (-2)</option>
                                                <option value="0" <?= (isset($edit_data['jcs_umur']) && $edit_data['jcs_umur'] == 0) ? 'selected' : '' ?>>45-49 (0)</option>
                                                <option value="1" <?= (isset($edit_data['jcs_umur']) && $edit_data['jcs_umur'] == 1) ? 'selected' : '' ?>>50-54 (1)</option>
                                                <option value="2" <?= (isset($edit_data['jcs_umur']) && $edit_data['jcs_umur'] == 2) ? 'selected' : '' ?>>55-60 (2)</option>
                                                <option value="3" <?= (isset($edit_data['jcs_umur']) && $edit_data['jcs_umur'] == 3) ? 'selected' : '' ?>>60-64 (3)</option>
                                            </select>
                                        </div>
                                    </div>
                                    
                                    <div class="form-row">
                                        <div class="col-md-6 mb-3">
                                            <label class="font-weight-bold">Tekanan Darah <span class="text-danger">*</span></label>
                                            <select name="jcs_tekanan_darah" class="form-control" required>
                                                <option value="">-- Pilih Tekanan Darah --</option>
                                                <option value="0" <?= (isset($edit_data['jcs_tekanan_darah']) && $edit_data['jcs_tekanan_darah'] == 0) ? 'selected' : '' ?>>&lt;130/84 (0)</option>
                                                <option value="1" <?= (isset($edit_data['jcs_tekanan_darah']) && $edit_data['jcs_tekanan_darah'] == 1) ? 'selected' : '' ?>>130-139/85-89 (1)</option>
                                                <option value="2" <?= (isset($edit_data['jcs_tekanan_darah']) && $edit_data['jcs_tekanan_darah'] == 2) ? 'selected' : '' ?>>140-159/90-99 (2)</option>
                                                <option value="3" <?= (isset($edit_data['jcs_tekanan_darah']) && $edit_data['jcs_tekanan_darah'] == 3) ? 'selected' : '' ?>>170-179/100-109 (3)</option>
                                                <option value="4" <?= (isset($edit_data['jcs_tekanan_darah']) && $edit_data['jcs_tekanan_darah'] == 4) ? 'selected' : '' ?>>≥180/ ≥110 (4)</option>
                                            </select>
                                        </div>
                                        
                                        <div class="col-md-6 mb-3">
                                            <label class="font-weight-bold">Indeks Massa Tubuh <span class="text-danger">*</span></label>
                                            <select name="jcs_imt" class="form-control" required>
                                                <option value="">-- Pilih IMT --</option>
                                                <option value="0" <?= (isset($edit_data['jcs_imt']) && $edit_data['jcs_imt'] == 0) ? 'selected' : '' ?>>13.79 - 25.99 (0)</option>
                                                <option value="1" <?= (isset($edit_data['jcs_imt']) && $edit_data['jcs_imt'] == 1) ? 'selected' : '' ?>>26 - 29.99 (1)</option>
                                                <option value="2" <?= (isset($edit_data['jcs_imt']) && $edit_data['jcs_imt'] == 2) ? 'selected' : '' ?>>30 - 35.58 (2)</option>
                                            </select>
                                        </div>
                                    </div>
                                    
                                    <div class="form-row">
                                        <div class="col-md-6 mb-3">
                                            <label class="font-weight-bold">Kebiasaan Merokok <span class="text-danger">*</span></label>
                                            <div>
                                                <div class="form-check">
                                                    <input class="form-check-input" type="radio" name="jcs_merokok" id="jcs_merokok_tidak" value="0" required
                                                           <?= (isset($edit_data['jcs_merokok']) && $edit_data['jcs_merokok'] == 0) ? 'checked' : '' ?>>
                                                    <label class="form-check-label" for="jcs_merokok_tidak">Tidak pernah (0)</label>
                                                </div>
                                                <div class="form-check">
                                                    <input class="form-check-input" type="radio" name="jcs_merokok" id="jcs_merokok_mantan" value="3" required
                                                           <?= (isset($edit_data['jcs_merokok']) && $edit_data['jcs_merokok'] == 3) ? 'checked' : '' ?>>
                                                    <label class="form-check-label" for="jcs_merokok_mantan">Mantan perokok (3)</label>
                                                </div>
                                                <div class="form-check">
                                                    <input class="form-check-input" type="radio" name="jcs_merokok" id="jcs_merokok_perokok" value="4" required
                                                           <?= (isset($edit_data['jcs_merokok']) && $edit_data['jcs_merokok'] == 4) ? 'checked' : '' ?>>
                                                    <label class="form-check-label" for="jcs_merokok_perokok">Perokok (4)</label>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <div class="col-md-6 mb-3">
                                            <label class="font-weight-bold">Diabetes Mellitus <span class="text-danger">*</span></label>
                                            <div>
                                                <div class="form-check">
                                                    <input class="form-check-input" type="radio" name="jcs_dm" id="jcs_dm_tidak" value="0" required
                                                           <?= (isset($edit_data['jcs_dm']) && $edit_data['jcs_dm'] == 0) ? 'checked' : '' ?>>
                                                    <label class="form-check-label" for="jcs_dm_tidak">Tidak (0)</label>
                                                </div>
                                                <div class="form-check">
                                                    <input class="form-check-input" type="radio" name="jcs_dm" id="jcs_dm_ya" value="2" required
                                                           <?= (isset($edit_data['jcs_dm']) && $edit_data['jcs_dm'] == 2) ? 'checked' : '' ?>>
                                                    <label class="form-check-label" for="jcs_dm_ya">Ya (2)</label>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="form-row">
                                        <div class="col-md-6 mb-3">
                                            <label class="font-weight-bold">Aktivitas Fisik Mingguan <span class="text-danger">*</span></label>
                                            <select name="jcs_aktivitas" class="form-control" required>
                                                <option value="">-- Pilih Aktivitas Fisik --</option>
                                                <option value="2" <?= (isset($edit_data['jcs_aktivitas']) && $edit_data['jcs_aktivitas'] == 2) ? 'selected' : '' ?>>Tidak ada (2)</option>
                                                <option value="1" <?= (isset($edit_data['jcs_aktivitas']) && $edit_data['jcs_aktivitas'] == 1) ? 'selected' : '' ?>>Rendah (1x/minggu) (1)</option>
                                                <option value="0" <?= (isset($edit_data['jcs_aktivitas']) && $edit_data['jcs_aktivitas'] == 0) ? 'selected' : '' ?>>Sedang (2x/minggu) (0)</option>
                                                <option value="-3" <?= (isset($edit_data['jcs_aktivitas']) && $edit_data['jcs_aktivitas'] == -3) ? 'selected' : '' ?>>Berat (3x/minggu) (-3)</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>

                                <!-- FRAMINGHAM RISK SCORE (FRS) Section -->
                                <div class="scoring-section">
                                    <h5 class="font-weight-bold text-primary">
                                        <i class="fas fa-chart-line mr-2"></i>FRAMINGHAM RISK SCORE (FRS)
                                    </h5>
                                    
                                    <div class="form-row">
                                        <div class="col-md-6 mb-3">
                                            <label class="font-weight-bold">Umur <span class="text-danger">*</span></label>
                                            <select name="frs_umur" class="form-control" required>
                                                <option value="">-- Pilih Rentang Umur --</option>
                                                <option value="-1" <?= (isset($edit_data['frs_umur']) && $edit_data['frs_umur'] == -1) ? 'selected' : '' ?>>Laki &lt;35 (-1)</option>
                                                <option value="0" <?= (isset($edit_data['frs_umur']) && $edit_data['frs_umur'] == 0) ? 'selected' : '' ?>>Laki 35-39 (0)</option>
                                                <option value="1" <?= (isset($edit_data['frs_umur']) && $edit_data['frs_umur'] == 1) ? 'selected' : '' ?>>Laki 40-44 (1)</option>
                                                <option value="2" <?= (isset($edit_data['frs_umur']) && $edit_data['frs_umur'] == 2) ? 'selected' : '' ?>>Laki 45-49 (2)</option>
                                                <option value="3" <?= (isset($edit_data['frs_umur']) && $edit_data['frs_umur'] == 3) ? 'selected' : '' ?>>Laki 50-54 (3)</option>
                                                <option value="4" <?= (isset($edit_data['frs_umur']) && $edit_data['frs_umur'] == 4) ? 'selected' : '' ?>>Laki 55-60 (4)</option>
                                                <option value="5" <?= (isset($edit_data['frs_umur']) && $edit_data['frs_umur'] == 5) ? 'selected' : '' ?>>Laki 60-64 (5)</option>
                                                <option value="6" <?= (isset($edit_data['frs_umur']) && $edit_data['frs_umur'] == 6) ? 'selected' : '' ?>>Laki 65-69 (6)</option>
                                                <option value="7" <?= (isset($edit_data['frs_umur']) && $edit_data['frs_umur'] == 7) ? 'selected' : '' ?>>Laki 70-74 (7)</option>
                                                <option value="-9" <?= (isset($edit_data['frs_umur']) && $edit_data['frs_umur'] == -9) ? 'selected' : '' ?>>Wanita &lt;35 (-9)</option>
                                                <option value="-4" <?= (isset($edit_data['frs_umur']) && $edit_data['frs_umur'] == -4) ? 'selected' : '' ?>>Wanita 35-39 (-4)</option>
                                                <option value="0" <?= (isset($edit_data['frs_umur']) && $edit_data['frs_umur'] == 0) ? 'selected' : '' ?>>Wanita 40-44 (0)</option>
                                                <option value="3" <?= (isset($edit_data['frs_umur']) && $edit_data['frs_umur'] == 3) ? 'selected' : '' ?>>Wanita 45-49 (3)</option>
                                                <option value="6" <?= (isset($edit_data['frs_umur']) && $edit_data['frs_umur'] == 6) ? 'selected' : '' ?>>Wanita 50-54 (6)</option>
                                                <option value="7" <?= (isset($edit_data['frs_umur']) && $edit_data['frs_umur'] == 7) ? 'selected' : '' ?>>Wanita 55-60 (7)</option>
                                                <option value="8" <?= (isset($edit_data['frs_umur']) && $edit_data['frs_umur'] == 8) ? 'selected' : '' ?>>Wanita 60-64 (8)</option>
                                                <option value="8" <?= (isset($edit_data['frs_umur']) && $edit_data['frs_umur'] == 8) ? 'selected' : '' ?>>Wanita 65-69 (8)</option>
                                                <option value="8" <?= (isset($edit_data['frs_umur']) && $edit_data['frs_umur'] == 8) ? 'selected' : '' ?>>Wanita 70-74 (8)</option>
                                            </select>
                                        </div>
                                        
                                        <div class="col-md-6 mb-3">
                                            <label class="font-weight-bold">Kolesterol Total (mg/dl) <span class="text-danger">*</span></label>
                                            <select name="frs_kolesterol" class="form-control" required>
                                                <option value="">-- Pilih Kolesterol Total --</option>
                                                <option value="-3" <?= (isset($edit_data['frs_kolesterol']) && $edit_data['frs_kolesterol'] == -3) ? 'selected' : '' ?>>&lt;160 (-3)</option>
                                                <option value="0" <?= (isset($edit_data['frs_kolesterol']) && $edit_data['frs_kolesterol'] == 0) ? 'selected' : '' ?>>160-199 (0)</option>
                                                <option value="1" <?= (isset($edit_data['frs_kolesterol']) && $edit_data['frs_kolesterol'] == 1) ? 'selected' : '' ?>>200-239 (1)</option>
                                                <option value="2" <?= (isset($edit_data['frs_kolesterol']) && $edit_data['frs_kolesterol'] == 2) ? 'selected' : '' ?>>240-279 (2)</option>
                                                <option value="3" <?= (isset($edit_data['frs_kolesterol']) && $edit_data['frs_kolesterol'] == 3) ? 'selected' : '' ?>>≥280 (3)</option>
                                            </select>
                                        </div>
                                    </div>
                                    
                                    <div class="form-row">
                                        <div class="col-md-6 mb-3">
                                            <label class="font-weight-bold">HDL-Chol (mg/dl) <span class="text-danger">*</span></label>
                                            <select name="frs_hdl" class="form-control" required>
                                                <option value="">-- Pilih HDL --</option>
                                                <option value="-2" <?= (isset($edit_data['frs_hdl']) && $edit_data['frs_hdl'] == -2) ? 'selected' : '' ?>>≥60 (-2)</option>
                                                <option value="0" <?= (isset($edit_data['frs_hdl']) && $edit_data['frs_hdl'] == 0) ? 'selected' : '' ?>>50-59 (0)</option>
                                                <option value="1" <?= (isset($edit_data['frs_hdl']) && $edit_data['frs_hdl'] == 1) ? 'selected' : '' ?>>45-49 (1)</option>
                                                <option value="2" <?= (isset($edit_data['frs_hdl']) && $edit_data['frs_hdl'] == 2) ? 'selected' : '' ?>>35-44 (2)</option>
                                                <option value="5" <?= (isset($edit_data['frs_hdl']) && $edit_data['frs_hdl'] == 5) ? 'selected' : '' ?>>&lt;35 (5)</option>
                                            </select>
                                        </div>
                                        
                                        <div class="col-md-6 mb-3">
                                            <label class="font-weight-bold">Tekanan Darah Sistolik <span class="text-danger">*</span></label>
                                            <select name="frs_td" class="form-control" required>
                                                <option value="">-- Pilih TD Sistolik --</option>
                                                <option value="0" <?= (isset($edit_data['frs_td']) && $edit_data['frs_td'] == 0) ? 'selected' : '' ?>>&lt;120 (0)</option>
                                                <option value="0" <?= (isset($edit_data['frs_td']) && $edit_data['frs_td'] == 0) ? 'selected' : '' ?>>120-129 (0)</option>
                                                <option value="1" <?= (isset($edit_data['frs_td']) && $edit_data['frs_td'] == 1) ? 'selected' : '' ?>>130-139 (1)</option>
                                                <option value="2" <?= (isset($edit_data['frs_td']) && $edit_data['frs_td'] == 2) ? 'selected' : '' ?>>140-159 (2)</option>
                                                <option value="3" <?= (isset($edit_data['frs_td']) && $edit_data['frs_td'] == 3) ? 'selected' : '' ?>>≥160 (3)</option>
                                            </select>
                                        </div>
                                    </div>
                                    
                                    <div class="form-row">
                                        <div class="col-md-6 mb-3">
                                            <label class="font-weight-bold">Diabetes Mellitus <span class="text-danger">*</span></label>
                                            <div>
                                                <div class="form-check">
                                                    <input class="form-check-input" type="radio" name="frs_dm" id="frs_dm_tidak" value="0" required
                                                           <?= (isset($edit_data['frs_dm']) && $edit_data['frs_dm'] == 0) ? 'checked' : '' ?>>
                                                    <label class="form-check-label" for="frs_dm_tidak">Tidak (0)</label>
                                                </div>
                                                <div class="form-check">
                                                    <input class="form-check-input" type="radio" name="frs_dm" id="frs_dm_laki" value="2" required
                                                           <?= (isset($edit_data['frs_dm']) && $edit_data['frs_dm'] == 2) ? 'checked' : '' ?>>
                                                    <label class="form-check-label" for="frs_dm_laki">Ya (2 laki-laki)</label>
                                                </div>
                                                <div class="form-check">
                                                    <input class="form-check-input" type="radio" name="frs_dm" id="frs_dm_wanita" value="4" required
                                                           <?= (isset($edit_data['frs_dm']) && $edit_data['frs_dm'] == 4) ? 'checked' : '' ?>>
                                                    <label class="form-check-label" for="frs_dm_wanita">Ya (4 wanita)</label>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <div class="col-md-6 mb-3">
                                            <label class="font-weight-bold">Merokok <span class="text-danger">*</span></label>
                                            <div>
                                                <div class="form-check">
                                                    <input class="form-check-input" type="radio" name="frs_smoking" id="frs_smoking_tidak" value="0" required
                                                           <?= (isset($edit_data['frs_smoking']) && $edit_data['frs_smoking'] == 0) ? 'checked' : '' ?>>
                                                    <label class="form-check-label" for="frs_smoking_tidak">Tidak (0)</label>
                                                </div>
                                                <div class="form-check">
                                                    <input class="form-check-input" type="radio" name="frs_smoking" id="frs_smoking_ya" value="2" required
                                                           <?= (isset($edit_data['frs_smoking']) && $edit_data['frs_smoking'] == 2) ? 'checked' : '' ?>>
                                                    <label class="form-check-label" for="frs_smoking_ya">Ya (2)</label>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Score Results -->
                                <div class="score-result">
                                    <h6 class="font-weight-bold">Hasil Skoring</h6>
                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="form-group">
                                                <label>Total Skor JCS:</label>
                                                <input type="text" class="form-control" id="total_jcs" name="total_jcs" readonly
                                                       value="<?= htmlspecialchars($edit_data['total_jcs'] ?? '') ?>">
                                            </div>
                                            <div class="form-group">
                                                <label>Kategori Risiko JCS:</label>
                                                <input type="text" class="form-control" id="kategori_jcs" name="kategori_jcs" readonly
                                                       value="<?= htmlspecialchars($edit_data['kategori_jcs'] ?? '') ?>">
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="form-group">
                                                <label>Total Skor FRS:</label>
                                                <input type="text" class="form-control" id="total_frs" name="total_frs" readonly
                                                       value="<?= htmlspecialchars($edit_data['total_frs'] ?? '') ?>">
                                            </div>
                                            <div class="form-group">
                                                <label>Kategori Risiko FRS:</label>
                                                <input type="text" class="form-control" id="kategori_frs" name="kategori_frs" readonly
                                                       value="<?= htmlspecialchars($edit_data['kategori_frs'] ?? '') ?>">
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Keterangan/Kesimpulan Section -->
                                <div class="keterangan-section">
                                    <h6 class="font-weight-bold text-info mb-3">
                                        <i class="fas fa-sticky-note mr-2"></i>Keterangan / Kesimpulan
                                    </h6>
                                    <div class="form-group">
                                        <textarea name="keterangan" class="form-control" rows="4" placeholder="Masukkan keterangan atau kesimpulan dari hasil skoring kardiovaskular..."><?= htmlspecialchars($edit_data['keterangan'] ?? '') ?></textarea>
                                    </div>
                                </div>

                                <!-- Form Actions -->
                                <div class="d-flex justify-content-between mt-4">
                                    <button type="submit" class="btn btn-success">
                                        <i class="fas fa-save mr-2"></i><?= $is_edit ? 'Update Data' : 'Simpan Hasil Skoring' ?>
                                    </button>
                                    <?php if ($is_edit): ?>
                                        <a href="cardiovascular.php" class="btn btn-secondary">
                                            <i class="fas fa-times mr-2"></i>Batal
                                        </a>
                                    <?php else: ?>
                                        <button type="reset" class="btn btn-outline-secondary" onclick="resetForm()">
                                            <i class="fas fa-undo mr-1"></i> Reset Form
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                    </form>
                </div>
                
                <!-- Hasil Skoring Tab -->
                <div class="tab-pane fade <?= !$is_edit ? 'show active' : '' ?>" id="list">
                    <!-- Search Box -->
                    <div class="card shadow-sm mb-4">
                        <div class="card-body">
                            <div class="row align-items-center">
                                <div class="col-md-6">
                                    <h5 class="mb-0"><i class="fas fa-list mr-2"></i>Data Hasil Skoring Kardiovaskular</h5>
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
                    
                    <!-- Screening Table -->
                    <div class="card shadow-sm">
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-bordered table-hover">
                                    <thead class="thead-light">
                                        <tr>
                                            <th>No</th>
                                            <th>Tgl. Pemeriksaan</th>
                                            <th>No. RM</th>
                                            <th>Nama Pasien</th>
                                            <th>Umur</th>
                                            <th>JK</th>
                                            <th>Perusahaan</th>
                                            <th>Dokter Pemeriksa</th>
                                            <th>Skor JCS</th>
                                            <th>Risiko JCS</th>
                                            <th>Skor FRS</th>
                                            <th>Risiko FRS</th>
                                            <th>Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (!empty($hasil_cardiovascular)): ?>
                                            <?php foreach ($hasil_cardiovascular as $i => $row): 
                                                $score_jcs = $row['total_jcs'] ?? 0;
                                                $score_frs = $row['total_frs'] ?? 0;
                                                
                                                $badge_class_jcs = $score_jcs >= 5 ? 'danger' : ($score_jcs >= 2 ? 'warning' : 'success');
                                                $badge_class_frs = $score_frs >= 20 ? 'danger' : ($score_frs >= 10 ? 'warning' : 'success');
                                            ?>
                                            <tr>
                                                <td><?= $i+1 ?></td>
                                                <td><?= date('d-m-Y', strtotime($row['tanggal_pemeriksaan'])) ?></td>
                                                <td>
                                                    <span class="badge badge-primary">
                                                        <?= htmlspecialchars($row['no_rkm_medis']) ?>
                                                    </span>
                                                </td>
                                                <td><strong><?= htmlspecialchars($row['nm_pasien']) ?></strong></td>
                                                <td><?= htmlspecialchars($row['umur'] ?? $row['umur_pasien']) ?> tahun</td>
                                                <td>
                                                    <?php if (($row['jenis_kelamin'] ?? $row['jk_pasien']) === 'L'): ?>
                                                        <span class="badge badge-info">L</span>
                                                    <?php else: ?>
                                                        <span class="badge badge-warning">P</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="company-column"><?= htmlspecialchars($row['perusahaan'] ?? '-') ?></td>
                                                <td><?= htmlspecialchars($row['nama_dokter'] ?? '-') ?></td>
                                                <td class="text-center">
                                                    <span class="badge badge-<?= $badge_class_jcs ?> score-badge"><?= $score_jcs ?></span>
                                                </td>
                                                <td>
                                                    <span class="badge badge-<?= $badge_class_jcs ?>"><?= htmlspecialchars($row['kategori_jcs'] ?? '-') ?></span>
                                                </td>
                                                <td class="text-center">
                                                    <span class="badge badge-<?= $badge_class_frs ?> score-badge"><?= $score_frs ?></span>
                                                </td>
                                                <td>
                                                    <span class="badge badge-<?= $badge_class_frs ?>"><?= htmlspecialchars($row['kategori_frs'] ?? '-') ?></span>
                                                </td>
                                                <td class="text-center action-buttons">
                                                    <a href="cardiovascular.php?edit=<?= $row['id'] ?>" class="btn btn-sm btn-primary" title="Edit">
                                                        <i class="fas fa-edit"></i>
                                                    </a>
                                                    <a href="cardiovascular.php?hapus=<?= $row['id'] ?>" 
                                                       onclick="return confirm('Apakah Anda yakin ingin menghapus data skoring ini?')" 
                                                       class="btn btn-sm btn-danger" title="Hapus">
                                                        <i class="fas fa-trash"></i>
                                                    </a>
                                                    <a href="cetak_cardiovascular.php?registrasi_mcu_id=<?= $row['registrasi_mcu_id'] ?>" 
                                                       target="_blank" class="btn btn-sm btn-success" title="Cetak">
                                                        <i class="fas fa-print"></i>
                                                    </a>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <tr>
                                                <td colspan="13" class="text-center py-4">
                                                    <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                                                    <p class="text-muted">Tidak ada data skoring ditemukan</p>
                                                </td>
                                            </tr>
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
        include 'footer.php';
        ?>
    </div>
    <!-- End of Main Content -->
</div>
<!-- End of Content Wrapper -->

<!-- Custom CSS -->
<style>
/* Perbaikan tampilan dashboard tanpa mengubah sidebar */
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

/* Responsif untuk layar kecil */
@media (max-width: 768px) {
    .welcome-stats {
        flex-direction: column;
        align-items: center;
    }
}

/* Styling untuk table yang lebih baik */
.table-hover tbody tr:hover {
    background-color: rgba(78, 115, 223, 0.05);
}

/* Styling untuk tab navigation */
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

.company-column { 
    max-width: 150px; 
    white-space: nowrap; 
    overflow: hidden; 
    text-overflow: ellipsis; 
}

.score-badge {
    font-size: 1.1rem;
    padding: 0.5em 0.8em;
}

.action-buttons .btn {
    margin-right: 5px;
}

.action-buttons .btn:last-child {
    margin-right: 0;
}

.selected-row {
    background-color: #e3f2fd !important;
}

.scoring-section {
    background-color: #f8f9fa;
    border-radius: 5px;
    padding: 15px;
    margin-bottom: 20px;
    border-left: 4px solid #007bff;
}

.scoring-section h5 {
    color: #2c3e50;
    margin-bottom: 15px;
}

.form-group label {
    font-weight: 500;
}

.score-result {
    background-color: #e9f7ef;
    border: 1px solid #28a745;
    border-radius: 5px;
    padding: 15px;
    margin-top: 20px;
}

.score-result h6 {
    color: #155724;
    margin-bottom: 10px;
}

.keterangan-section {
    margin-top: 20px;
    padding: 15px;
    background-color: #f8f9fa;
    border-radius: 5px;
    border-left: 4px solid #17a2b8;
}
</style>

<script>
// =============================================================================
// JAVASCRIPT FUNCTIONS
// =============================================================================

// Fungsi untuk menghitung skor otomatis
function calculateScores() {
    // Hitung JCS
    let total_jcs = 0;
    const jcs_fields = ['jcs_gender', 'jcs_umur', 'jcs_tekanan_darah', 'jcs_imt', 'jcs_merokok', 'jcs_dm', 'jcs_aktivitas'];
    
    jcs_fields.forEach(field => {
        const element = document.querySelector(`[name="${field}"]:checked`) || document.querySelector(`select[name="${field}"]`);
        if (element && element.value) {
            total_jcs += parseInt(element.value);
        }
    });
    
    // Hitung FRS
    let total_frs = 0;
    const frs_fields = ['frs_umur', 'frs_kolesterol', 'frs_hdl', 'frs_td', 'frs_dm', 'frs_smoking'];
    
    frs_fields.forEach(field => {
        const element = document.querySelector(`[name="${field}"]:checked`) || document.querySelector(`select[name="${field}"]`);
        if (element && element.value) {
            total_frs += parseInt(element.value);
        }
    });
    
    // Update tampilan skor JCS
    document.getElementById('total_jcs').value = total_jcs;
    let kategori_jcs = "";
    if (total_jcs <= 1) {
        kategori_jcs = "Risiko Rendah (-7 s/d 1)";
    } else if (total_jcs >= 2 && total_jcs <= 4) {
        kategori_jcs = "Risiko Sedang (2 s/d 4)";
    } else if (total_jcs >= 5) {
        kategori_jcs = "Risiko Tinggi (≥5)";
    }
    document.getElementById('kategori_jcs').value = kategori_jcs;
    
    // Update tampilan skor FRS
    document.getElementById('total_frs').value = total_frs;
    let kategori_frs = "";
    if (total_frs < 10) {
        kategori_frs = "Risiko Rendah (<10%)";
    } else if (total_frs >= 10 && total_frs <= 19) {
        kategori_frs = "Risiko Sedang (10-19%)";
    } else {
        kategori_frs = "Risiko Tinggi (≥20%)";
    }
    document.getElementById('kategori_frs').value = kategori_frs;
}

// Fungsi reset form
function resetForm() {
    document.getElementById('total_jcs').value = '';
    document.getElementById('kategori_jcs').value = '';
    document.getElementById('total_frs').value = '';
    document.getElementById('kategori_frs').value = '';
    document.querySelector('textarea[name="keterangan"]').value = '';
}

$(document).ready(function() {
    // Auto-fill patient data when selected
    $('input[name="no_rkm_medis_selector"]').change(function() {
        // Hapus selected class dari semua baris
        $('tr').removeClass('selected-row');
        
        // Tambahkan selected class ke baris yang dipilih
        $(this).closest('tr').addClass('selected-row');
        
        var selectedRadio = $(this);
        if (selectedRadio.length > 0) {
            var noRkmMedis = selectedRadio.val();
            var namaPasien = selectedRadio.data('nama');
            var umur = selectedRadio.data('umur');
            var jk = selectedRadio.data('jk');
            var perusahaan = selectedRadio.data('perusahaan');
            var registrasiId = selectedRadio.data('registrasi-id');
            
            // Set jenis kelamin
            var jenisKelamin = jk === 'L' ? 'Laki-laki' : (jk === 'P' ? 'Perempuan' : '');
            
            $('#selected_no_rkm_medis').val(noRkmMedis);
            $('#no_rkm_medis').val(noRkmMedis);
            $('#nama_pasien').val(namaPasien);
            $('#umur').val(umur);
            $('select[name="jenis_kelamin"]').val(jenisKelamin);
            $('#perusahaan').val(perusahaan);
            $('#selected_registrasi_id').val(registrasiId);
        }
    });

    // Calculate scores when form inputs change
    $('input[type="radio"], select').on('change', function() {
        calculateScores();
    });

    // Initialize score calculation
    calculateScores();
});
</script>
</body>
</html>
