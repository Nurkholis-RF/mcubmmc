<?php
// =============================================================================
// INPUT HASIL NAPFA - SISTEM MCU
// =============================================================================
// Set judul halaman untuk header.php
$page_title = "Input Hasil NAPFA";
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

// =============================================================================
// 2. KONEKSI DATABASE
// =============================================================================

include '../conf/koneksi.php';
require_once __DIR__ . '/../includes/napfa_scoring.php';

// Verify database connection
if ($koneksi->connect_error) {
    die("Database Error: " . $koneksi->connect_error);
}

// Set charset to prevent encoding issues
$koneksi->set_charset("utf8mb4");

// =============================================================================
// 3. FUNGSI PEMBANTU
// =============================================================================

// =============================================================================
// 4. INISIALISASI VARIABEL
// =============================================================================

// Initialize notification variables
$notif = '';

// Handle delete action
if (isset($_GET['delete_id'])) {
    $delete_id = $_GET['delete_id'];
    
    try {
        $sql = "DELETE FROM napfa_results WHERE id = " . intval($delete_id);
        if ($koneksi->query($sql)) {
            $_SESSION['sukses'] = 'Data hasil NAPFA berhasil dihapus';
            header("Location: input_napfa.php");
            exit;
        } else {
            throw new Exception("Error deleting record: " . $koneksi->error);
        }
    } catch (Exception $e) {
        $_SESSION['error'] = 'Error: ' . $e->getMessage();
    }
}

// Handle form submission for editing NAPFA result
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_edit'])) {
    $edit_id = intval($_POST['edit_id']);
    if ($edit_id <= 0) {
        $_SESSION['error'] = 'Data hasil NAPFA tidak valid.';
        header("Location: input_napfa.php");
        exit;
    }

    $edit_lock_stmt = $koneksi->prepare("SELECT rekomendasi FROM napfa_results WHERE id = ? LIMIT 1");
    if (!$edit_lock_stmt) {
        $_SESSION['error'] = 'Status rekomendasi tidak dapat diverifikasi. Hasil NAPFA tidak diubah.';
        header("Location: input_napfa.php");
        exit;
    }
    $edit_lock_stmt->bind_param('i', $edit_id);
    if (!$edit_lock_stmt->execute()) {
        $edit_lock_stmt->close();
        $_SESSION['error'] = 'Status rekomendasi tidak dapat diverifikasi. Hasil NAPFA tidak diubah.';
        header("Location: input_napfa.php");
        exit;
    }
    $edit_lock = $edit_lock_stmt->get_result()->fetch_assoc();
    $edit_lock_stmt->close();
    if (!$edit_lock) {
        $_SESSION['error'] = 'Data hasil NAPFA tidak ditemukan.';
        header("Location: input_napfa.php");
        exit;
    }
    if (trim((string)($edit_lock['rekomendasi'] ?? '')) !== '') {
        $_SESSION['error'] = 'Hasil NAPFA tidak dapat diubah karena dokter sudah memberikan rekomendasi.';
        header("Location: input_napfa.php");
        exit;
    }

    $no_rkm_medis = $koneksi->real_escape_string($_POST['no_rkm_medis'] ?? '');
    $tanggal_test = $koneksi->real_escape_string($_POST['tanggal_test'] ?? '');
    $tinggi_badan = floatval($_POST['tinggi_badan'] ?? 0);
    $berat_badan = floatval($_POST['berat_badan'] ?? 0);
    $imt = floatval($_POST['imt'] ?? 0);
    $lingkar_perut = floatval($_POST['lingkar_perut'] ?? 0);
    $dokter_pemeriksa = $koneksi->real_escape_string($_POST['dokter_pemeriksa'] ?? '');
    
    // Test results
    $sit_up = intval($_POST['sit_up'] ?? 0);
    $sit_up_score = intval($_POST['sit_up_score'] ?? 0);
    $sit_up_keterangan = $koneksi->real_escape_string($_POST['sit_up_keterangan'] ?? '');
    
    $sit_reach = floatval($_POST['sit_reach'] ?? 0);
    $sit_reach_score = intval($_POST['sit_reach_score'] ?? 0);
    $sit_reach_keterangan = $koneksi->real_escape_string($_POST['sit_reach_keterangan'] ?? '');
    
    $push_up = intval($_POST['push_up'] ?? 0);
    $push_up_score = intval($_POST['push_up_score'] ?? 0);
    $push_up_keterangan = $koneksi->real_escape_string($_POST['push_up_keterangan'] ?? '');
    
    $broad_jump = floatval($_POST['broad_jump'] ?? 0);
    $broad_jump_score = intval($_POST['broad_jump_score'] ?? 0);
    $broad_jump_keterangan = $koneksi->real_escape_string($_POST['broad_jump_keterangan'] ?? '');
    
    $shuttle_run = floatval($_POST['shuttle_run'] ?? 0);
    $shuttle_run_score = intval($_POST['shuttle_run_score'] ?? 0);
    $shuttle_run_keterangan = $koneksi->real_escape_string($_POST['shuttle_run_keterangan'] ?? '');
    
    $run_walk_time = $koneksi->real_escape_string($_POST['run_walk_time'] ?? '');
    $run_walk_score = intval($_POST['run_walk_score'] ?? 0);
    $run_walk_keterangan = $koneksi->real_escape_string($_POST['run_walk_keterangan'] ?? '');
    
    try {
        $submission = napfaBuildSubmission($koneksi, $_POST);
        $sit_up = $submission['sit_up'];
        $sit_up_score = $submission['sit_up_score'];
        $sit_up_keterangan = $submission['sit_up_keterangan'];
        $sit_reach = $submission['sit_reach'];
        $sit_reach_score = $submission['sit_reach_score'];
        $sit_reach_keterangan = $submission['sit_reach_keterangan'];
        $push_up = $submission['push_up'];
        $push_up_score = $submission['push_up_score'];
        $push_up_keterangan = $submission['push_up_keterangan'];
        $broad_jump = $submission['broad_jump'];
        $broad_jump_score = $submission['broad_jump_score'];
        $broad_jump_keterangan = $submission['broad_jump_keterangan'];
        $shuttle_run = $submission['shuttle_run'];
        $shuttle_run_score = $submission['shuttle_run_score'];
        $shuttle_run_keterangan = $submission['shuttle_run_keterangan'];
        $run_walk_time = $submission['run_walk_time'];
        $run_walk_score = $submission['run_walk_score'];
        $run_walk_keterangan = $submission['run_walk_keterangan'];
        $total_score = $submission['total_score'];
        $kategori = $submission['kategori'];

        $sql = "UPDATE napfa_results SET
                no_rkm_medis = '$no_rkm_medis',
                tanggal_test = '$tanggal_test',
                tinggi_badan = $tinggi_badan,
                berat_badan = $berat_badan,
                imt = $imt,
                lingkar_perut = $lingkar_perut,
                dokter_pemeriksa = '$dokter_pemeriksa',
                sit_up = $sit_up,
                sit_up_score = $sit_up_score,
                sit_up_keterangan = '$sit_up_keterangan',
                sit_reach = $sit_reach,
                sit_reach_score = $sit_reach_score,
                sit_reach_keterangan = '$sit_reach_keterangan',
                push_up = $push_up,
                push_up_score = $push_up_score,
                push_up_keterangan = '$push_up_keterangan',
                broad_jump = $broad_jump,
                broad_jump_score = $broad_jump_score,
                broad_jump_keterangan = '$broad_jump_keterangan',
                shuttle_run = $shuttle_run,
                shuttle_run_score = $shuttle_run_score,
                shuttle_run_keterangan = '$shuttle_run_keterangan',
                run_walk_time = '$run_walk_time',
                run_walk_score = $run_walk_score,
                run_walk_keterangan = '$run_walk_keterangan',
                total_score = $total_score,
                kategori = '$kategori',
                updated_at = CURRENT_TIMESTAMP
                WHERE id = $edit_id
                  AND (rekomendasi IS NULL OR TRIM(rekomendasi) = '')";
        
        if ($koneksi->query($sql)) {
            if ($koneksi->affected_rows === 0) {
                $status_stmt = $koneksi->prepare("SELECT rekomendasi FROM napfa_results WHERE id = ? LIMIT 1");
                if (!$status_stmt) {
                    throw new Exception('Status hasil NAPFA tidak dapat diverifikasi. Perubahan tidak disimpan.');
                }
                $status_stmt->bind_param('i', $edit_id);
                if (!$status_stmt->execute()) {
                    $status_stmt->close();
                    throw new Exception('Status hasil NAPFA tidak dapat diverifikasi. Perubahan tidak disimpan.');
                }
                $status = $status_stmt->get_result()->fetch_assoc();
                $status_stmt->close();
                if (!$status || trim((string)($status['rekomendasi'] ?? '')) !== '') {
                    $_SESSION['error'] = 'Hasil NAPFA tidak dapat diubah karena dokter sudah memberikan rekomendasi.';
                    header("Location: input_napfa.php");
                    exit;
                }
            }
            $_SESSION['sukses'] = 'Hasil NAPFA berhasil diperbarui';
            header("Location: input_napfa.php");
            exit;
        } else {
            throw new Exception("Error updating result: " . $koneksi->error);
        }
    } catch (Exception $e) {
        $_SESSION['error'] = 'Error: ' . $e->getMessage();
    }
}

// Handle form submission for new NAPFA results
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_hasil'])) {
    $no_rkm_medis = $koneksi->real_escape_string($_POST['no_rkm_medis'] ?? '');
    $tanggal_test = $koneksi->real_escape_string($_POST['tanggal_test'] ?? date('Y-m-d'));
    $tinggi_badan = floatval($_POST['tinggi_badan'] ?? 0);
    $berat_badan = floatval($_POST['berat_badan'] ?? 0);
    $imt = floatval($_POST['imt'] ?? 0);
    $lingkar_perut = floatval($_POST['lingkar_perut'] ?? 0);
    $dokter_pemeriksa = $koneksi->real_escape_string($_POST['dokter_pemeriksa'] ?? '');
    
    // Test results
    $sit_up = intval($_POST['sit_up'] ?? 0);
    $sit_up_score = intval($_POST['sit_up_score'] ?? 0);
    $sit_up_keterangan = $koneksi->real_escape_string($_POST['sit_up_keterangan'] ?? '');
    
    $sit_reach = floatval($_POST['sit_reach'] ?? 0);
    $sit_reach_score = intval($_POST['sit_reach_score'] ?? 0);
    $sit_reach_keterangan = $koneksi->real_escape_string($_POST['sit_reach_keterangan'] ?? '');
    
    $push_up = intval($_POST['push_up'] ?? 0);
    $push_up_score = intval($_POST['push_up_score'] ?? 0);
    $push_up_keterangan = $koneksi->real_escape_string($_POST['push_up_keterangan'] ?? '');
    
    $broad_jump = floatval($_POST['broad_jump'] ?? 0);
    $broad_jump_score = intval($_POST['broad_jump_score'] ?? 0);
    $broad_jump_keterangan = $koneksi->real_escape_string($_POST['broad_jump_keterangan'] ?? '');
    
    $shuttle_run = floatval($_POST['shuttle_run'] ?? 0);
    $shuttle_run_score = intval($_POST['shuttle_run_score'] ?? 0);
    $shuttle_run_keterangan = $koneksi->real_escape_string($_POST['shuttle_run_keterangan'] ?? '');
    
    $run_walk_time = $koneksi->real_escape_string($_POST['run_walk_time'] ?? '');
    $run_walk_score = intval($_POST['run_walk_score'] ?? 0);
    $run_walk_keterangan = $koneksi->real_escape_string($_POST['run_walk_keterangan'] ?? '');
    
    try {
        $submission = napfaBuildSubmission($koneksi, $_POST);
        $sit_up = $submission['sit_up'];
        $sit_up_score = $submission['sit_up_score'];
        $sit_up_keterangan = $submission['sit_up_keterangan'];
        $sit_reach = $submission['sit_reach'];
        $sit_reach_score = $submission['sit_reach_score'];
        $sit_reach_keterangan = $submission['sit_reach_keterangan'];
        $push_up = $submission['push_up'];
        $push_up_score = $submission['push_up_score'];
        $push_up_keterangan = $submission['push_up_keterangan'];
        $broad_jump = $submission['broad_jump'];
        $broad_jump_score = $submission['broad_jump_score'];
        $broad_jump_keterangan = $submission['broad_jump_keterangan'];
        $shuttle_run = $submission['shuttle_run'];
        $shuttle_run_score = $submission['shuttle_run_score'];
        $shuttle_run_keterangan = $submission['shuttle_run_keterangan'];
        $run_walk_time = $submission['run_walk_time'];
        $run_walk_score = $submission['run_walk_score'];
        $run_walk_keterangan = $submission['run_walk_keterangan'];
        $total_score = $submission['total_score'];
        $kategori = $submission['kategori'];

        $registrasi_mcu_id = $submission['registrasi_mcu_id'];
        
        $sql = "INSERT INTO napfa_results 
            (no_rkm_medis, registrasi_mcu_id, tanggal_test, tinggi_badan, berat_badan, 
             imt, lingkar_perut, dokter_pemeriksa,
             sit_up, sit_up_score, sit_up_keterangan,
             sit_reach, sit_reach_score, sit_reach_keterangan,
             push_up, push_up_score, push_up_keterangan,
             broad_jump, broad_jump_score, broad_jump_keterangan,
             shuttle_run, shuttle_run_score, shuttle_run_keterangan,
             run_walk_time, run_walk_score, run_walk_keterangan,
             total_score, kategori)
            VALUES (
                '$no_rkm_medis',
                $registrasi_mcu_id,
                '$tanggal_test',
                $tinggi_badan,
                $berat_badan,
                $imt,
                $lingkar_perut,
                '$dokter_pemeriksa',
                $sit_up,
                $sit_up_score,
                '$sit_up_keterangan',
                $sit_reach,
                $sit_reach_score,
                '$sit_reach_keterangan',
                $push_up,
                $push_up_score,
                '$push_up_keterangan',
                $broad_jump,
                $broad_jump_score,
                '$broad_jump_keterangan',
                $shuttle_run,
                $shuttle_run_score,
                '$shuttle_run_keterangan',
                '$run_walk_time',
                $run_walk_score,
                '$run_walk_keterangan',
                $total_score,
                '$kategori'
            )";
        
        if ($koneksi->query($sql)) {
            $_SESSION['sukses'] = 'Hasil NAPFA berhasil disimpan';
            header("Location: input_napfa.php");
            exit;
        } else {
            throw new Exception("Error saving result: " . $koneksi->error);
        }
    } catch (Exception $e) {
        $_SESSION['error'] = 'Error: ' . $e->getMessage();
    }
}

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

// Get all NAPFA results for display
$hasil_napfa = [];
$hasil_napfa_menunggu = [];
$hasil_napfa_selesai = [];
try {
    $result = $koneksi->query("SELECT n.*, p.nm_pasien, p.umur, p.tgl_lahir, p.jk,
                              IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
                              FROM napfa_results n
                              JOIN pasien p ON n.no_rkm_medis = p.no_rkm_medis
                              LEFT JOIN registrasi_mcu rm ON n.registrasi_mcu_id = rm.id
                              LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
                              ORDER BY n.tanggal_test DESC");
    if ($result) {
        $hasil_napfa = $result->fetch_all(MYSQLI_ASSOC);
        foreach ($hasil_napfa as &$napfaRow) {
            $napfaSummary = napfaBuildReportResults($napfaRow);
            $napfaRow['display_total_score'] = $napfaSummary['complete'] ? $napfaSummary['total'] : '—';
            $napfaRow['display_category'] = $napfaSummary['category'];
        }
        unset($napfaRow);
        $hasil_napfa_menunggu = array_values(array_filter($hasil_napfa, function ($row) {
            return trim((string)($row['rekomendasi'] ?? '')) === '';
        }));
        $hasil_napfa_selesai = array_values(array_filter($hasil_napfa, function ($row) {
            return trim((string)($row['rekomendasi'] ?? '')) !== '';
        }));
    }
} catch (Exception $e) {
    $notif .= '<div class="alert alert-danger">Error fetching results: ' . $e->getMessage() . '</div>';
}

// Parameter filter
$tanggal_mulai = $_GET['tanggal_mulai'] ?? date('Y-m-d', strtotime('-1 week'));
$tanggal_selesai = $_GET['tanggal_selesai'] ?? date('Y-m-d');
$perusahaan_filter = $_GET['perusahaan'] ?? '';
$nama_filter = $_GET['nama'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = 10;

// Get patient list for NAPFA with filters and pagination
$pasien_list = [];
$total_records = 0;
$total_pages = 0;
$filter_conditions = ['r.tanggal >= ?', 'r.tanggal <= ?'];
$filter_values = [$tanggal_mulai, $tanggal_selesai];
$filter_types = 'ss';

if ($perusahaan_filter !== '') {
    $filter_conditions[] = "pr.nama_perusahaan LIKE ?";
    $filter_values[] = '%' . $perusahaan_filter . '%';
    $filter_types .= 's';
}

if ($nama_filter !== '') {
    $filter_conditions[] = "p.nm_pasien LIKE ?";
    $filter_values[] = '%' . $nama_filter . '%';
    $filter_types .= 's';
}

$napfa_eligibility = "
    (
        r.paket_id IN (
            SELECT DISTINCT pd.paket_id
            FROM paket_detail pd
            JOIN tindakan t ON pd.tindakan_id = t.id
            WHERE t.kategori = 'NAPFA'
        )
        OR EXISTS (
            SELECT 1 FROM tindakan t
            WHERE FIND_IN_SET(t.id, r.tindakan_ids)
            AND t.kategori = 'NAPFA'
        )
    )
    AND NOT EXISTS (
        SELECT 1 FROM napfa_results nr
        WHERE nr.no_rkm_medis = r.no_rkm_medis
        AND nr.tanggal_test >= r.tanggal
    )
";
$where_clause = implode(' AND ', $filter_conditions) . ' AND ' . $napfa_eligibility;

try {
    $count_query = "
        SELECT COUNT(DISTINCT r.id) AS total
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE $where_clause
    ";
    $count_stmt = $koneksi->prepare($count_query);
    $count_stmt->bind_param($filter_types, ...$filter_values);
    $count_stmt->execute();
    $count_result = $count_stmt->get_result();
    $total_records = (int)$count_result->fetch_assoc()['total'];
    $total_pages = (int)ceil($total_records / $per_page);
    $page = $total_pages > 0 ? min($page, $total_pages) : 1;
    $offset = ($page - 1) * $per_page;

    $patient_query = "
        SELECT DISTINCT r.id AS registrasi_id, r.no_rkm_medis, p.nm_pasien, p.umur, p.jk, p.tgl_lahir,
        IFNULL(pr.nama_perusahaan, 'Mandiri') AS perusahaan,
        r.paket_id, r.tindakan_ids, r.tanggal
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE $where_clause
        ORDER BY r.tanggal DESC, r.id DESC
        LIMIT ? OFFSET ?
    ";
    $patient_stmt = $koneksi->prepare($patient_query);
    $patient_values = array_merge($filter_values, [$per_page, $offset]);
    $patient_stmt->bind_param($filter_types . 'ii', ...$patient_values);
    $patient_stmt->execute();
    $pasien_list = $patient_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
} catch (Exception $e) {
    $notif .= '<div class="alert alert-danger">Error fetching patient data: ' . htmlspecialchars($e->getMessage()) . '</div>';
}

// Get doctor list
$dokter_list = [];
try {
    $result_dokter = $koneksi->query("SELECT nik, nama, sip FROM dokter ORDER BY nama");
    if ($result_dokter) {
        $dokter_list = $result_dokter->fetch_all(MYSQLI_ASSOC);
    }
} catch (Exception $e) {
    // Handle error silently
}

// =============================================================================
// 5. INCLUDE KOMPONEN LAYOUT - MIRIP DENGAN CONTOH SEBELUMNYA
// =============================================================================

// Include header dulu
include 'header.php';
?>

<?php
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
                <h1 class="h3 mb-0 text-gray-800">Input Hasil Tes NAPFA</h1>
                <div class="text-muted small"><?php echo date('l, d F Y'); ?></div>
            </div>

            <!-- Notifications -->
            <?= $notif ?>

            <!-- Navigation Tabs -->
            <ul class="nav nav-tabs mb-4" id="myTab" role="tablist">
                <li class="nav-item">
                    <a class="nav-link active" id="input-tab" data-toggle="tab" href="#input" role="tab">
                        <i class="fas fa-edit mr-2"></i>Input Hasil
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" id="menunggu-tab" data-toggle="tab" href="#menunggu" role="tab">
                        <i class="fas fa-clipboard-check mr-2"></i>Menunggu Rekomendasi
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" id="hasil-tab" data-toggle="tab" href="#hasil" role="tab">
                        <i class="fas fa-list mr-2"></i>Hasil
                    </a>
                </li>
            </ul>

            <!-- Tab Content -->
            <div class="tab-content" id="myTabContent">
                <!-- Input Tab -->
                <div class="tab-pane fade show active" id="input" role="tabpanel">
                    <!-- Search Filter -->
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
                                    <input type="text" name="perusahaan" class="form-control" placeholder="Nama perusahaan" value="<?= htmlspecialchars($perusahaan_filter) ?>">
                                </div>
                                <div class="form-group mr-3 mb-2">
                                    <label for="nama" class="mr-2">Nama:</label>
                                    <input type="text" name="nama" class="form-control" placeholder="Nama pasien" value="<?= htmlspecialchars($nama_filter) ?>">
                                </div>
                                <button type="submit" class="btn btn-primary mb-2">
                                    <i class="fas fa-search mr-2"></i>Cari
                                </button>
                            </form>
                        </div>
                    </div>

                    <!-- Patient Selection Form -->
                    <form method="post" id="napfaForm" class="napfa-form-context">
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-light">
                                <h6 class="m-0 font-weight-bold"><i class="fas fa-user mr-2"></i>Pilih Pasien</h6>
                            </div>
                            <div class="card-body">
                                <?php if (empty($pasien_list)): ?>
                                    <div class="alert alert-success">
                                        <i class="fas fa-check-circle mr-2"></i>Tidak ada pasien yang membutuhkan input hasil NAPFA
                                    </div>
                                <?php else: ?>
                                    <div class="table-responsive">
                                        <table class="table table-bordered table-hover">
                                            <thead class="thead-light">
                                                <tr>
                                                    <th class="text-center">Pilih</th>
                                                    <th>No. RM</th>
                                                    <th>Nama Pasien</th>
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
                                                            data-perusahaan="<?= htmlspecialchars($p['perusahaan']) ?>"
                                                            data-registrasi-id="<?= (int)$p['registrasi_id'] ?>"
                                                            data-age="<?= (int)$p['umur'] ?>"
                                                            data-birth="<?= htmlspecialchars($p['tgl_lahir']) ?>"
                                                            data-sex="<?= htmlspecialchars($p['jk']) ?>">
                                                    </td>
                                                    <td>
                                                        <span class="badge badge-primary">
                                                            <?= htmlspecialchars($p['no_rkm_medis']) ?>
                                                        </span>
                                                    </td>
                                                    <td><?= htmlspecialchars($p['nm_pasien']) ?></td>
                                                    <td><?= htmlspecialchars($p['perusahaan'] ?? '-') ?></td>
                                                    <td><?= !empty($p['tanggal']) ? date('d-m-Y', strtotime($p['tanggal'])) : 'N/A' ?></td>
                                                </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                    <div class="d-flex justify-content-between align-items-center mt-3">
                                        <small class="text-muted">
                                            Menampilkan <?= $total_records > 0 ? $offset + 1 : 0 ?>–<?= min($offset + count($pasien_list), $total_records) ?>
                                            dari <?= $total_records ?> pasien
                                        </small>
                                        <?php if ($total_pages > 1): ?>
                                            <?php
                                            $pagination_params = [
                                                'tanggal_mulai' => $tanggal_mulai,
                                                'tanggal_selesai' => $tanggal_selesai,
                                                'perusahaan' => $perusahaan_filter,
                                                'nama' => $nama_filter
                                            ];
                                            $start_page = max(1, $page - 2);
                                            $end_page = min($total_pages, $page + 2);
                                            ?>
                                            <nav aria-label="Navigasi halaman pasien">
                                                <ul class="pagination pagination-sm mb-0">
                                                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                                                        <a class="page-link" href="<?= htmlspecialchars('input_napfa.php?' . http_build_query($pagination_params + ['page' => max(1, $page - 1)]), ENT_QUOTES, 'UTF-8') ?>" aria-label="Sebelumnya">&laquo;</a>
                                                    </li>
                                                    <?php if ($start_page > 1): ?>
                                                        <li class="page-item">
                                                            <a class="page-link" href="<?= htmlspecialchars('input_napfa.php?' . http_build_query($pagination_params + ['page' => 1]), ENT_QUOTES, 'UTF-8') ?>">1</a>
                                                        </li>
                                                        <?php if ($start_page > 2): ?>
                                                            <li class="page-item disabled"><span class="page-link">...</span></li>
                                                        <?php endif; ?>
                                                    <?php endif; ?>
                                                    <?php for ($page_number = $start_page; $page_number <= $end_page; $page_number++): ?>
                                                        <li class="page-item <?= $page_number === $page ? 'active' : '' ?>">
                                                            <a class="page-link" href="<?= htmlspecialchars('input_napfa.php?' . http_build_query($pagination_params + ['page' => $page_number]), ENT_QUOTES, 'UTF-8') ?>"><?= $page_number ?></a>
                                                        </li>
                                                    <?php endfor; ?>
                                                    <?php if ($end_page < $total_pages): ?>
                                                        <?php if ($end_page < $total_pages - 1): ?>
                                                            <li class="page-item disabled"><span class="page-link">...</span></li>
                                                        <?php endif; ?>
                                                        <li class="page-item">
                                                            <a class="page-link" href="<?= htmlspecialchars('input_napfa.php?' . http_build_query($pagination_params + ['page' => $total_pages]), ENT_QUOTES, 'UTF-8') ?>"><?= $total_pages ?></a>
                                                        </li>
                                                    <?php endif; ?>
                                                    <li class="page-item <?= $page >= $total_pages ? 'disabled' : '' ?>">
                                                        <a class="page-link" href="<?= htmlspecialchars('input_napfa.php?' . http_build_query($pagination_params + ['page' => min($total_pages, $page + 1)]), ENT_QUOTES, 'UTF-8') ?>" aria-label="Berikutnya">&raquo;</a>
                                                    </li>
                                                </ul>
                                            </nav>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <?php if (!empty($pasien_list)): ?>
                        <!-- NAPFA Test Form -->
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-light">
                                <h6 class="m-0 font-weight-bold"><i class="fas fa-running mr-2"></i>Form Tes NAPFA</h6>
                            </div>
                            <div class="card-body">
                                <div class="row mb-4">
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label class="font-weight-bold">No. Rekam Medis</label>
                                            <input type="text" class="form-control" id="selected_no_rkm_medis" readonly>
                                            <input type="hidden" name="no_rkm_medis" id="no_rkm_medis">
                                            <input type="hidden" name="registrasi_mcu_id" id="registrasi_mcu_id">
                                            <input type="hidden" name="napfa_age" value="">
                                            <input type="hidden" name="napfa_birth" value="">
                                            <input type="hidden" name="napfa_sex" value="">
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label class="font-weight-bold">Nama Pasien</label>
                                            <input type="text" class="form-control" id="nama_pasien" readonly>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label class="font-weight-bold">Perusahaan</label>
                                            <input type="text" class="form-control" id="perusahaan" readonly>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label class="font-weight-bold">Tanggal Tes <span class="text-danger">*</span></label>
                                            <input type="date" name="tanggal_test" class="form-control" value="<?= date('Y-m-d') ?>" required>
                                        </div>
                                    </div>
                                </div>

                                <div class="row mb-4">
                                    <div class="col-md-2">
                                        <div class="form-group">
                                            <label class="font-weight-bold">Tinggi Badan (cm) <span class="text-danger">*</span></label>
                                            <input type="number" step="0.1" name="tinggi_badan" id="tinggi_badan" class="form-control" required>
                                        </div>
                                    </div>
                                    <div class="col-md-2">
                                        <div class="form-group">
                                            <label class="font-weight-bold">Berat Badan (kg) <span class="text-danger">*</span></label>
                                            <input type="number" step="0.1" name="berat_badan" id="berat_badan" class="form-control" required>
                                        </div>
                                    </div>
                                    <div class="col-md-2">
                                        <div class="form-group">
                                            <label class="font-weight-bold">IMT</label>
                                            <input type="text" id="imt_display" class="form-control" readonly style="background-color: #e9ecef;">
                                            <input type="hidden" name="imt" id="imt_value">
                                        </div>
                                    </div>
                                    <div class="col-md-2">
                                        <div class="form-group">
                                            <label class="font-weight-bold">Lingkar Perut (cm)</label>
                                            <input type="number" step="0.1" name="lingkar_perut" class="form-control">
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label class="font-weight-bold">Dokter Pemeriksa <span class="text-danger">*</span></label>
                                            <select name="dokter_pemeriksa" class="form-control" required>
                                                <option value="">-- Pilih Dokter --</option>
                                                <?php foreach ($dokter_list as $dokter): ?>
                                                <option value="<?= htmlspecialchars($dokter['nik']) ?>">
                                                    <?= htmlspecialchars($dokter['nama']) ?> (<?= htmlspecialchars($dokter['sip']) ?>)
                                                </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>
                                </div>

                                <!-- Test Results Table -->
                                <div class="table-responsive">
                                    <table class="table table-bordered">
                                        <thead class="thead-light">
                                            <tr>
                                                <th class="text-center">No</th>
                                                <th>Jenis Test</th>
                                                <th>Hasil Test</th>
                                                <th>Score</th>
                                                <th>Keterangan</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <!-- Sit Up -->
                                            <tr>
                                                <td class="text-center">1</td>
                                                <td>Sit-up</td>
                                                <td>
                                                    <input type="number" name="sit_up" class="form-control form-control-sm napfa-test" min="0" required oninput="calculateSitUpScore(this)">
                                                    <label class="small"><input type="checkbox" name="not_assessed[sit_up]" class="napfa-not-assessed"> Tidak dinilai</label>
                                                    <input type="text" name="not_assessed_reason[sit_up]" class="form-control form-control-sm napfa-not-assessed-reason" placeholder="Alasan" disabled>
                                                </td>
                                                <td>
                                                    <input type="number" name="sit_up_score" class="form-control form-control-sm" value="0" min="0" max="5" readonly>
                                                </td>
                                                <td>
                                                    <input type="text" name="sit_up_keterangan" class="form-control form-control-sm" placeholder="Keterangan" readonly>
                                                </td>
                                            </tr>
                                            
                                            <!-- Sit & Reach -->
                                            <tr>
                                                <td class="text-center">2</td>
                                                <td>Sit & Reach</td>
                                                <td>
                                                    <input type="number" step="0.1" name="sit_reach" class="form-control form-control-sm napfa-test" min="0" required oninput="calculateSitReachScore(this)">
                                                    <label class="small"><input type="checkbox" name="not_assessed[sit_reach]" class="napfa-not-assessed"> Tidak dinilai</label>
                                                    <input type="text" name="not_assessed_reason[sit_reach]" class="form-control form-control-sm napfa-not-assessed-reason" placeholder="Alasan" disabled>
                                                </td>
                                                <td>
                                                    <input type="number" name="sit_reach_score" class="form-control form-control-sm" value="0" min="0" max="5" readonly>
                                                </td>
                                                <td>
                                                    <input type="text" name="sit_reach_keterangan" class="form-control form-control-sm" placeholder="Keterangan" readonly>
                                                </td>
                                            </tr>
                                            
                                            <!-- Push Up -->
                                            <tr>
                                                <td class="text-center">3</td>
                                                <td>Push Up</td>
                                                <td>
                                                    <input type="number" name="push_up" class="form-control form-control-sm napfa-test" min="0" required oninput="calculatePushUpScore(this)">
                                                    <label class="small"><input type="checkbox" name="not_assessed[push_up]" class="napfa-not-assessed"> Tidak dinilai</label>
                                                    <input type="text" name="not_assessed_reason[push_up]" class="form-control form-control-sm napfa-not-assessed-reason" placeholder="Alasan" disabled>
                                                </td>
                                                <td>
                                                    <input type="number" name="push_up_score" class="form-control form-control-sm" value="0" min="0" max="5" readonly>
                                                </td>
                                                <td>
                                                    <input type="text" name="push_up_keterangan" class="form-control form-control-sm" placeholder="Keterangan" readonly>
                                                </td>
                                            </tr>
                                            
                                            <!-- Standing Broad Jump -->
                                            <tr>
                                                <td class="text-center">4</td>
                                                <td>Standing Broad Jump</td>
                                                <td>
                                                    <input type="number" step="0.1" name="broad_jump" class="form-control form-control-sm napfa-test" min="0" required oninput="calculateBroadJumpScore(this)">
                                                    <label class="small"><input type="checkbox" name="not_assessed[broad_jump]" class="napfa-not-assessed"> Tidak dinilai</label>
                                                    <input type="text" name="not_assessed_reason[broad_jump]" class="form-control form-control-sm napfa-not-assessed-reason" placeholder="Alasan" disabled>
                                                </td>
                                                <td>
                                                    <input type="number" name="broad_jump_score" class="form-control form-control-sm" value="0" min="0" max="5" readonly>
                                                </td>
                                                <td>
                                                    <input type="text" name="broad_jump_keterangan" class="form-control form-control-sm" placeholder="Keterangan" readonly>
                                                </td>
                                            </tr>
                                            
                                            <!-- 4x10m Shuttle Run -->
                                            <tr>
                                                <td class="text-center">5</td>
                                                <td>4x10m Shuttle Run</td>
                                                <td>
                                                    <input type="number" step="0.1" name="shuttle_run" class="form-control form-control-sm napfa-test" min="0" placeholder="Detik, contoh 12.2" required oninput="calculateShuttleRunScore(this)">
                                                    <label class="small"><input type="checkbox" name="not_assessed[shuttle_run]" class="napfa-not-assessed"> Tidak dinilai</label>
                                                    <input type="text" name="not_assessed_reason[shuttle_run]" class="form-control form-control-sm napfa-not-assessed-reason" placeholder="Alasan" disabled>
                                                </td>
                                                <td>
                                                    <input type="number" name="shuttle_run_score" class="form-control form-control-sm" value="0" min="0" max="5" readonly>
                                                </td>
                                                <td>
                                                    <input type="text" name="shuttle_run_keterangan" class="form-control form-control-sm" placeholder="Keterangan" readonly>
                                                </td>
                                            </tr>
                                            
                                            <!-- Rockport 1.609 km -->
                                            <tr>
                                                <td class="text-center">6</td>
                                                <td>Rockport 1.609 km</td>
                                                <td>
                                                    <input type="text" name="run_walk_time" class="form-control form-control-sm napfa-test" placeholder="MM:SS, contoh 10:49" pattern="[0-9]{1,2}:[0-5][0-9]" maxlength="5" title="Gunakan format MM:SS, contoh 10:49" required oninput="calculateRunWalkScore(this)">
                                                    <label class="small"><input type="checkbox" name="not_assessed[rockport]" class="napfa-not-assessed"> Tidak dinilai (mis. berhenti berjalan)</label>
                                                    <input type="text" name="not_assessed_reason[rockport]" class="form-control form-control-sm napfa-not-assessed-reason" placeholder="Alasan" disabled>
                                                </td>
                                                <td>
                                                    <input type="number" name="run_walk_score" class="form-control form-control-sm" value="0" min="0" max="5" readonly>
                                                </td>
                                                <td>
                                                    <input type="text" name="run_walk_keterangan" class="form-control form-control-sm" placeholder="Keterangan" readonly>
                                                </td>
                                            </tr>
                                            
                                            <!-- Total Score -->
                                            <tr class="table-secondary">
                                                <td colspan="2" class="text-right"><strong>Total Score & Kategori</strong></td>
                                                <td colspan="3">
                                                    <div class="row">
                                                        <div class="col-md-3">
                                                            <input type="number" id="total_score" class="form-control form-control-sm" readonly>
                                                        </div>
                                                        <div class="col-md-9">
                                                            <input type="text" id="kategori" class="form-control form-control-sm" readonly placeholder="Kategori">
                                                        </div>
                                                    </div>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                                <div class="d-flex justify-content-between mt-4">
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

                <div class="tab-pane fade" id="menunggu" role="tabpanel">
                    <div class="card shadow-sm mb-4">
                        <div class="card-header bg-light">
                            <h6 class="m-0 font-weight-bold">
                                <i class="fas fa-clipboard-check mr-2"></i>Hasil NAPFA Menunggu Rekomendasi Dokter Spesialis Okupasi
                            </h6>
                        </div>
                        <div class="card-body">
                            <?php if (empty($hasil_napfa_menunggu)): ?>
                                <div class="alert alert-success mb-0">Tidak ada hasil NAPFA yang menunggu rekomendasi.</div>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-bordered table-hover" id="pendingRecommendationTable">
                                        <thead class="thead-light">
                                            <tr>
                                                <th>No</th>
                                                <th>Tanggal Tes</th>
                                                <th>No. RM</th>
                                                <th>Nama Pasien</th>
                                                <th>Perusahaan</th>
                                                <th>Total Score</th>
                                                <th>Kategori</th>
                                                <th>Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($hasil_napfa_menunggu as $i => $row): ?>
                                                <tr>
                                                    <td><?= $i + 1 ?></td>
                                                    <td><?= !empty($row['tanggal_test']) ? date('d-m-Y', strtotime($row['tanggal_test'])) : 'N/A' ?></td>
                                                    <td><?= htmlspecialchars($row['no_rkm_medis']) ?></td>
                                                    <td><?= htmlspecialchars($row['nm_pasien']) ?></td>
                                                    <td><?= htmlspecialchars($row['perusahaan'] ?? '-') ?></td>
                                                    <td class="text-center"><?= htmlspecialchars((string)$row['display_total_score']) ?></td>
                                                    <td><?= htmlspecialchars($row['display_category']) ?></td>
                                                    <td class="text-center">
                                                        <button type="button" class="btn btn-sm btn-info btn-detail" data-id="<?= (int)$row['id'] ?>" title="Detail">
                                                            <i class="fas fa-eye"></i>
                                                        </button>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Results Tab -->
                <div class="tab-pane fade" id="hasil" role="tabpanel">
                    <div class="card shadow-sm">
                        <div class="card-header bg-light d-flex justify-content-between align-items-center">
                            <h6 class="m-0 font-weight-bold"><i class="fas fa-list mr-2"></i>Data Hasil NAPFA</h6>
                            <div>
                                <a href="input_napfa.php" class="btn btn-sm btn-primary">
                                    <i class="fas fa-plus mr-2"></i>Baru
                                </a>
                                <button id="refreshBtn" class="btn btn-sm btn-success">
                                    <i class="fas fa-sync-alt mr-2"></i>Refresh
                                </button>
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-bordered table-hover">
                                    <thead class="thead-light">
                                        <tr>
                                            <th class="text-center">No</th>
                                            <th>Tgl. Tes</th>
                                            <th>No. RM</th>
                                            <th>Nama Pasien</th>
                                            <th>Perusahaan</th>
                                            <th class="text-center">Total Score</th>
                                            <th class="text-center">Kategori</th>
                                            <th class="text-center">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($hasil_napfa_selesai)): ?>
                                            <tr>
                                                <td colspan="8" class="text-center py-4">
                                                    <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                                                    <p class="text-muted">Belum ada hasil NAPFA yang sudah direkomendasikan.</p>
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($hasil_napfa_selesai as $i => $row): ?>
                                            <tr>
                                                <td class="text-center"><?= $i+1 ?></td>
                                                <td><?= date('d-m-Y', strtotime($row['tanggal_test'])) ?></td>
                                                <td>
                                                    <span class="badge badge-primary">
                                                        <?= htmlspecialchars($row['no_rkm_medis']) ?>
                                                    </span>
                                                </td>
                                                <td><?= htmlspecialchars($row['nm_pasien']) ?></td>
                                                <td><?= htmlspecialchars($row['perusahaan'] ?? '-') ?></td>
                                                <td class="text-center">
                                                    <span class="badge badge-info"><?= htmlspecialchars((string)$row['display_total_score']) ?></span>
                                                </td>
                                                <td class="text-center">
                                                    <span class="badge badge-<?= 
                                                        $row['display_category'] == 'Sangat Baik' ? 'success' :
                                                        ($row['display_category'] == 'Baik' ? 'primary' :
                                                        ($row['display_category'] == 'Rata-rata' ? 'info' :
                                                        ($row['display_category'] == 'Kurang' || $row['display_category'] == 'Buruk' ? 'warning' : 'secondary')))
                                                    ?>">
                                                        <?= htmlspecialchars($row['display_category']) ?>
                                                    </span>
                                                </td>
                                                <td class="text-center">
                                                    <button class="btn btn-sm btn-info btn-detail" data-id="<?= $row['id'] ?>" title="Detail">
                                                        <i class="fas fa-eye"></i>
                                                    </button>
                                                    <a href="cetak_napfa.php?registrasi_mcu_id=<?= $row['registrasi_mcu_id'] ?>" 
                                                       class="btn btn-sm btn-success" target="_blank" title="Cetak">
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
        include 'footer.php';
        ?>
    </div>
    <!-- End of Main Content -->
</div>
<!-- End of Content Wrapper -->

<!-- Detail Modal -->
<div class="modal fade" id="detailModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title">
                    <i class="fas fa-info-circle mr-2"></i>Detail Hasil NAPFA
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body" id="modalContent">
                <!-- Content will be loaded via AJAX -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<!-- Edit Modal -->
<div class="modal fade" id="editModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title">
                    <i class="fas fa-edit mr-2"></i>Edit Hasil NAPFA
                </h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form method="post" id="editForm">
                <div class="modal-body napfa-form-context" id="editModalContent">
                    <!-- Content will be loaded via AJAX -->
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
                <p>Apakah Anda yakin ingin menghapus hasil NAPFA untuk pasien <span id="deletePatientName" class="font-weight-bold"></span>?</p>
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

// Fungsi untuk menghitung score dan keterangan otomatis
function calculateSitUpScore(value) {
    var score = 0;
    var keterangan = '';
    
    if (value >= 45) {
        score = 5;
        keterangan = 'Performance Grade A: Sangat Baik';
    } else if (value >= 35) {
        score = 4;
        keterangan = 'Performance Grade B: Baik';
    } else if (value >= 25) {
        score = 3;
        keterangan = 'Performance Grade C: Cukup';
    } else if (value >= 15) {
        score = 2;
        keterangan = 'Performance Grade D: Kurang';
    } else {
        score = 1;
        keterangan = 'Performance Grade E: Sangat Kurang';
    }
    
    $('input[name="sit_up_score"]').val(score);
    $('input[name="sit_up_keterangan"]').val(keterangan);
    calculateTotalScore();
}

function calculatePushUpScore(value) {
    var score = 0;
    var keterangan = '';
    
    if (value >= 50) {
        score = 5;
        keterangan = 'Performance Grade A: Sangat Baik';
    } else if (value >= 40) {
        score = 4;
        keterangan = 'Performance Grade B: Baik';
    } else if (value >= 30) {
        score = 3;
        keterangan = 'Performance Grade C: Cukup';
    } else if (value >= 20) {
        score = 2;
        keterangan = 'Performance Grade D: Kurang';
    } else {
        score = 1;
        keterangan = 'Performance Grade E: Sangat Kurang';
    }
    
    $('input[name="push_up_score"]').val(score);
    $('input[name="push_up_keterangan"]').val(keterangan);
    calculateTotalScore();
}

function calculateSitReachScore(value) {
    var score = 0;
    var keterangan = '';
    
    if (value >= 45) {
        score = 5;
        keterangan = 'Performance Grade A: Sangat Baik';
    } else if (value >= 35) {
        score = 4;
        keterangan = 'Performance Grade B: Baik';
    } else if (value >= 25) {
        score = 3;
        keterangan = 'Performance Grade C: Cukup';
    } else if (value >= 15) {
        score = 2;
        keterangan = 'Performance Grade D: Kurang';
    } else {
        score = 1;
        keterangan = 'Performance Grade E: Sangat Kurang';
    }
    
    $('input[name="sit_reach_score"]').val(score);
    $('input[name="sit_reach_keterangan"]').val(keterangan);
    calculateTotalScore();
}

function calculateBroadJumpScore(value) {
    var score = 0;
    var keterangan = '';
    
    if (value >= 250) {
        score = 5;
        keterangan = 'Performance Grade A: Sangat Baik';
    } else if (value >= 220) {
        score = 4;
        keterangan = 'Performance Grade B: Baik';
    } else if (value >= 190) {
        score = 3;
        keterangan = 'Performance Grade C: Cukup';
    } else if (value >= 160) {
        score = 2;
        keterangan = 'Performance Grade D: Kurang';
    } else {
        score = 1;
        keterangan = 'Performance Grade E: Sangat Kurang';
    }
    
    $('input[name="broad_jump_score"]').val(score);
    $('input[name="broad_jump_keterangan"]').val(keterangan);
    calculateTotalScore();
}

function calculateShuttleRunScore(value) {
    var score = 0;
    var keterangan = '';
    
    if (value <= 9.5) {
        score = 5;
        keterangan = 'Performance Grade A: Sangat Baik';
    } else if (value <= 10.5) {
        score = 4;
        keterangan = 'Performance Grade B: Baik';
    } else if (value <= 11.5) {
        score = 3;
        keterangan = 'Performance Grade C: Cukup';
    } else if (value <= 12.5) {
        score = 2;
        keterangan = 'Performance Grade D: Kurang';
    } else {
        score = 1;
        keterangan = 'Performance Grade E: Sangat Kurang';
    }
    
    $('input[name="shuttle_run_score"]').val(score);
    $('input[name="shuttle_run_keterangan"]').val(keterangan);
    calculateTotalScore();
}

function calculateRunWalkScore(value) {
    if (!value) return;
    
    var score = 0;
    var keterangan = '';
    
    var match = /^(\d{1,2}):([0-5]\d)$/.exec(String(value).trim());
    if (!match || Number(match[1]) * 60 + Number(match[2]) <= 0) {
        $('input[name="run_walk_score"]').val('');
        $('input[name="run_walk_keterangan"]').val('Waktu tidak valid (MM:SS, contoh 10:49)');
        calculateTotalScore();
        return;
    }

    var totalMinutes = Number(match[1]) + Number(match[2]) / 60;
    
    if (totalMinutes <= 10) {
        score = 5;
        keterangan = 'Performance Grade A: Sangat Baik';
    } else if (totalMinutes <= 12) {
        score = 4;
        keterangan = 'Performance Grade B: Baik';
    } else if (totalMinutes <= 14) {
        score = 3;
        keterangan = 'Performance Grade C: Cukup';
    } else if (totalMinutes <= 16) {
        score = 2;
        keterangan = 'Performance Grade D: Kurang';
    } else {
        score = 1;
        keterangan = 'Performance Grade E: Sangat Kurang';
    }
    
    $('input[name="run_walk_score"]').val(score);
    $('input[name="run_walk_keterangan"]').val(keterangan);
    calculateTotalScore();
}

function calculateTotalScore() {
    var total = 0;
    $('input[name$="_score"]').each(function() {
        var score = parseInt($(this).val()) || 0;
        total += score;
    });
    
    $('#total_score').val(total);
    
    // Tentukan kategori berdasarkan aturan baru
    var grades = [];
    $('input[name$="_keterangan"]').each(function() {
        var gradeText = $(this).val();
        if (gradeText) {
            // Extract grade letter from "Performance Grade X: ..."
            var gradeMatch = gradeText.match(/Performance Grade ([A-E]):/);
            if (gradeMatch && gradeMatch[1]) {
                grades.push(gradeMatch[1]);
            }
        }
    });
    
    // Hitung kategori berdasarkan aturan
    var minGrade = 'A';
    var totalPoints = 0;
    
    grades.forEach(function(grade) {
        switch(grade) {
            case 'A': totalPoints += 5; break;
            case 'B': totalPoints += 4; break;
            case 'C': totalPoints += 3; break;
            case 'D': totalPoints += 2; break;
            case 'E': totalPoints += 1; break;
        }
        if (grade > minGrade) minGrade = grade;
    });
    
    var kategori = '';
    if (minGrade >= 'C' && totalPoints >= 21) {
        kategori = 'Gold';
    } else if (minGrade >= 'D' && totalPoints >= 15) {
        kategori = 'Silver';
    } else if (minGrade >= 'E' && totalPoints >= 6) {
        kategori = 'Bronze';
    } else {
        kategori = 'Tidak Masuk Kategori';
    }
    
    $('#kategori').val(kategori);
}

// Fungsi untuk menghitung IMT
function calculateIMT() {
    var tinggi_badan = parseFloat($('#tinggi_badan').val()) || 0;
    var berat_badan = parseFloat($('#berat_badan').val()) || 0;
    
    if (tinggi_badan > 0 && berat_badan > 0) {
        var tinggi_meter = tinggi_badan / 100;
        var imt = berat_badan / (tinggi_meter * tinggi_meter);
        
        // Simpan nilai IMT ke input hidden
        $('#imt_value').val(imt.toFixed(2));
        
        // Tampilkan nilai IMT dengan kategori di input display
        var kategori = '';
        if (imt < 18.5) kategori = ' (Kurus)';
        else if (imt >= 18.5 && imt < 25) kategori = ' (Normal)';
        else if (imt >= 25 && imt < 30) kategori = ' (Gemuk)';
        else kategori = ' (Obesitas)';
        
        $('#imt_display').val(imt.toFixed(2) + kategori);
    } else {
        $('#imt_value').val('');
        $('#imt_display').val('');
    }
}

// Fungsi untuk menghitung IMT di form edit
function calculateIMTForEdit() {
    var tinggi_badan = parseFloat($('#editModalContent #tinggi_badan').val()) || 0;
    var berat_badan = parseFloat($('#editModalContent #berat_badan').val()) || 0;
    
    if (tinggi_badan > 0 && berat_badan > 0) {
        var tinggi_meter = tinggi_badan / 100;
        var imt = berat_badan / (tinggi_meter * tinggi_meter);
        
        // Simpan nilai IMT ke input hidden
        $('#editModalContent #imt_value').val(imt.toFixed(2));
        
        // Tampilkan nilai IMT dengan kategori di input display
        var kategori = '';
        if (imt < 18.5) kategori = ' (Kurus)';
        else if (imt >= 18.5 && imt < 25) kategori = ' (Normal)';
        else if (imt >= 25 && imt < 30) kategori = ' (Gemuk)';
        else kategori = ' (Obesitas)';
        
        $('#editModalContent #imt_display').val(imt.toFixed(2) + kategori);
    } else {
        $('#editModalContent #imt_value').val('');
        $('#editModalContent #imt_display').val('');
    }
}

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
            var registrasiId = selectedRadio.data('registrasi-id');
            
            $('#selected_no_rkm_medis').val(noRkmMedis);
            $('#no_rkm_medis').val(noRkmMedis);
            $('#registrasi_mcu_id').val(registrasiId);
            $('#nama_pasien').val(namaPasien);
            $('#perusahaan').val(perusahaan);
            $('input[name="napfa_age"]').val(selectedRadio.data('age'));
            $('input[name="napfa_sex"]').val(selectedRadio.data('sex'));
        }
    });

    // Event listeners untuk IMT calculation
    $('#tinggi_badan, #berat_badan').on('input', function() {
        calculateIMT();
    });
    
    // Initialize IMT calculation on page load
    calculateIMT();

    // Detail button handler
    $(document).on('click', '.btn-detail', function() {
        var id = $(this).data('id');
        $('#detailModal').modal('show');
        
        $('#modalContent').html('<div class="text-center py-4"><i class="fas fa-spinner fa-spin fa-2x"></i><p class="mt-2">Memuat data...</p></div>');
        
        // Load detail data
        $.ajax({
            url: 'get_napfa_detail.php',
            type: 'GET',
            data: { id: id },
            success: function(response) {
                $('#modalContent').html(response);
            },
            error: function() {
                $('#modalContent').html('<div class="alert alert-danger">Gagal memuat data detail</div>');
            }
        });
    });

    // Edit button handler
    $(document).on('click', '.btn-edit', function() {
        var id = $(this).data('id');
        $('#editModal').modal('show');
        
        $('#editModalContent').html('<div class="text-center py-4"><i class="fas fa-spinner fa-spin fa-2x"></i><p class="mt-2">Memuat data...</p></div>');
        
        // Load edit form data
        $.ajax({
            url: 'get_napfa_edit.php',
            type: 'GET',
            data: { id: id },
            success: function(response) {
                $('#editModalContent').html(response);
                $('#editModalContent .napfa-test').first().trigger('input');
                
                // Reinitialize IMT calculation for edit form
                $('#editModalContent #tinggi_badan, #editModalContent #berat_badan').on('input', function() {
                    calculateIMTForEdit();
                });
                calculateIMTForEdit();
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
});
</script>
<script>
window.NAPFA_SCORE_RULES = <?= json_encode($NAPFA_SCORE_RULES, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
</script>
<script src="../assets/js/napfa-scoring.js"></script>
