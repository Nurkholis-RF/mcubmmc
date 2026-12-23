<?php
// =============================================================================
// SURVEI DIAGNOSIS STRES KERJA (SDSK) - SISTEM MCU
// =============================================================================
// WAJIB: Set judul halaman SEBELUM include header
$page_title = "Survei Diagnosis Stres Kerja";

// 1. INISIALISASI & KEAMANAN
// =============================================================================

// Konfigurasi keamanan session
ini_set('session.use_only_cookies', 1);
ini_set('session.cookie_httponly', 1);
if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
    ini_set('session.cookie_secure', 1);
}

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


// Cek login dan role
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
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

// =============================================================================
// 4. PROSES ACTIONS (DELETE)
// =============================================================================

// Process delete action
if (isset($_GET['delete_id'])) {
    $delete_id = (int)$_GET['delete_id'];
    
    try {
        $stmt = $koneksi->prepare("DELETE FROM sdsk WHERE id = ?");
        $stmt->bind_param('i', $delete_id);
        
        if ($stmt->execute()) {
            $_SESSION['sukses'] = 'Data survei diagnosis stres kerja berhasil dihapus';
        } else {
            $_SESSION['error'] = "Error deleting record: " . $stmt->error;
        }
    } catch (Exception $e) {
        $_SESSION['error'] = 'Error: ' . $e->getMessage();
    }
    
    header("Location: sdsk.php");
    exit;
}

// =============================================================================
// 5. PROSES FORM SUBMISSION (EDIT)
// =============================================================================

// Handle form submission for editing SDSK
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_edit'])) {
    $edit_id = (int)$_POST['edit_id'];
    $no_rkm_medis = $koneksi->real_escape_string($_POST['no_rkm_medis'] ?? '');
    $tanggal_survei = $koneksi->real_escape_string($_POST['tanggal_survei'] ?? '');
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
    
    // Collect answers for all 30 questions
    $answers = [];
    for ($i = 1; $i <= 30; $i++) {
        $answers["q$i"] = intval($_POST["q$i"] ?? 1);
    }
    
    // Calculate scores for each category
    $TP = $answers['q1'] + $answers['q7'] + $answers['q13'] + $answers['q19'] + $answers['q25'];
    $KP = $answers['q2'] + $answers['q8'] + $answers['q14'] + $answers['q20'] + $answers['q26'];
    $BBKuan = $answers['q3'] + $answers['q9'] + $answers['q15'] + $answers['q21'] + $answers['q27'];
    $BBKual = $answers['q4'] + $answers['q10'] + $answers['q16'] + $answers['q22'] + $answers['q28'];
    $PK = $answers['q5'] + $answers['q11'] + $answers['q17'] + $answers['q23'] + $answers['q29'];
    $TJO = $answers['q6'] + $answers['q12'] + $answers['q18'] + $answers['q24'] + $answers['q30'];
    
    $total_score = $TP + $KP + $BBKuan + $BBKual + $PK + $TJO;
    
    // Function to determine category
    function kategori($skor) {
        if ($skor <= 9) return "Ringan";
        elseif ($skor <= 24) return "Sedang";
        else return "Berat";
    }
    
    $kategori_TP = kategori($TP);
    $kategori_KP = kategori($KP);
    $kategori_BBKuan = kategori($BBKuan);
    $kategori_BBKual = kategori($BBKual);
    $kategori_PK = kategori($PK);
    $kategori_TJO = kategori($TJO);
    
    try {
        // Update query sesuai struktur tabel
        $query = "UPDATE sdsk SET 
            no_rkm_medis = '$no_rkm_medis', 
            tanggal_survei = '$tanggal_survei', 
            umur = $umur,
            jenis_kelamin = '$jenis_kelamin',
            dokter_pemeriksa = '$dokter_pemeriksa',
            q1 = {$answers['q1']}, q2 = {$answers['q2']}, q3 = {$answers['q3']}, q4 = {$answers['q4']}, q5 = {$answers['q5']},
            q6 = {$answers['q6']}, q7 = {$answers['q7']}, q8 = {$answers['q8']}, q9 = {$answers['q9']}, q10 = {$answers['q10']},
            q11 = {$answers['q11']}, q12 = {$answers['q12']}, q13 = {$answers['q13']}, q14 = {$answers['q14']}, q15 = {$answers['q15']},
            q16 = {$answers['q16']}, q17 = {$answers['q17']}, q18 = {$answers['q18']}, q19 = {$answers['q19']}, q20 = {$answers['q20']},
            q21 = {$answers['q21']}, q22 = {$answers['q22']}, q23 = {$answers['q23']}, q24 = {$answers['q24']}, q25 = {$answers['q25']},
            q26 = {$answers['q26']}, q27 = {$answers['q27']}, q28 = {$answers['q28']}, q29 = {$answers['q29']}, q30 = {$answers['q30']},
            skor_TP = $TP,
            skor_KP = $KP,
            skor_BBKuan = $BBKuan,
            skor_BBKual = $BBKual,
            skor_PK = $PK,
            skor_TJO = $TJO,
            total_score = $total_score,
            kategori_TP = '$kategori_TP',
            kategori_KP = '$kategori_KP',
            kategori_BBKuan = '$kategori_BBKuan',
            kategori_BBKual = '$kategori_BBKual',
            kategori_PK = '$kategori_PK',
            kategori_TJO = '$kategori_TJO',
            updated_at = NOW()
        WHERE id = $edit_id";
        
        if ($koneksi->query($query)) {
            $_SESSION['sukses'] = 'Hasil survei diagnosis stres kerja berhasil diperbarui';
            header("Location: sdsk.php");
            exit;
        } else {
            throw new Exception("Error updating result: " . $koneksi->error);
        }
    } catch (Exception $e) {
        $_SESSION['error'] = 'Error: ' . $e->getMessage();
        header("Location: sdsk.php");
        exit;
    }
}

// =============================================================================
// 6. PROSES FORM SUBMISSION (HASIL)
// =============================================================================

// Handle form submission for SDSK results
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_hasil'])) {
    $no_rkm_medis = $koneksi->real_escape_string($_POST['no_rkm_medis'] ?? '');
    $nama_pasien = $koneksi->real_escape_string($_POST['nama_pasien'] ?? '');
    $tanggal_survei = $koneksi->real_escape_string($_POST['tanggal_survei'] ?? date('Y-m-d'));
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
    
    // Collect answers for all 30 questions
    $answers = [];
    for ($i = 1; $i <= 30; $i++) {
        $answers["q$i"] = intval($_POST["q$i"] ?? 1);
    }
    
    // Calculate scores for each category
    $TP = $answers['q1'] + $answers['q7'] + $answers['q13'] + $answers['q19'] + $answers['q25'];
    $KP = $answers['q2'] + $answers['q8'] + $answers['q14'] + $answers['q20'] + $answers['q26'];
    $BBKuan = $answers['q3'] + $answers['q9'] + $answers['q15'] + $answers['q21'] + $answers['q27'];
    $BBKual = $answers['q4'] + $answers['q10'] + $answers['q16'] + $answers['q22'] + $answers['q28'];
    $PK = $answers['q5'] + $answers['q11'] + $answers['q17'] + $answers['q23'] + $answers['q29'];
    $TJO = $answers['q6'] + $answers['q12'] + $answers['q18'] + $answers['q24'] + $answers['q30'];
    
    $total_score = $TP + $KP + $BBKuan + $BBKual + $PK + $TJO;
    
    // Function to determine category
    function kategori($skor) {
        if ($skor <= 9) return "Ringan";
        elseif ($skor <= 24) return "Sedang";
        else return "Berat";
    }
    
    $kategori_TP = kategori($TP);
    $kategori_KP = kategori($KP);
    $kategori_BBKuan = kategori($BBKuan);
    $kategori_BBKual = kategori($BBKual);
    $kategori_PK = kategori($PK);
    $kategori_TJO = kategori($TJO);
    
    try {
        // Dapatkan registrasi_mcu_id dari form
        $registrasi_mcu_id = 0;
        
        if (isset($_POST['selected_registrasi_id']) && !empty($_POST['selected_registrasi_id'])) {
            $registrasi_mcu_id = intval($_POST['selected_registrasi_id']);
        } else {
            // Fallback: cari berdasarkan no_rkm_medis
            $res = $koneksi->query("SELECT id FROM registrasi_mcu WHERE no_rkm_medis = '$no_rkm_medis' ORDER BY tanggal DESC LIMIT 1");
            if ($res && $res->num_rows > 0) {
                $row = $res->fetch_assoc();
                $registrasi_mcu_id = $row['id'];
            }
        }
        
        // Insert query sesuai struktur tabel
        $query = "INSERT INTO sdsk 
            (no_rkm_medis, registrasi_mcu_id, nama_pasien, tanggal_survei, 
             umur, jenis_kelamin, dokter_pemeriksa,
             q1, q2, q3, q4, q5, q6, q7, q8, q9, q10,
             q11, q12, q13, q14, q15, q16, q17, q18, q19, q20,
             q21, q22, q23, q24, q25, q26, q27, q28, q29, q30,
             skor_TP, skor_KP, skor_BBKuan, skor_BBKual, skor_PK, skor_TJO,
             total_score, kategori_TP, kategori_KP, kategori_BBKuan, kategori_BBKual, kategori_PK, kategori_TJO) 
            VALUES (
            '$no_rkm_medis', 
            $registrasi_mcu_id,
            '$nama_pasien',
            '$tanggal_survei',
            $umur,
            '$jenis_kelamin',
            '$dokter_pemeriksa',
            {$answers['q1']}, {$answers['q2']}, {$answers['q3']}, {$answers['q4']}, {$answers['q5']},
            {$answers['q6']}, {$answers['q7']}, {$answers['q8']}, {$answers['q9']}, {$answers['q10']},
            {$answers['q11']}, {$answers['q12']}, {$answers['q13']}, {$answers['q14']}, {$answers['q15']},
            {$answers['q16']}, {$answers['q17']}, {$answers['q18']}, {$answers['q19']}, {$answers['q20']},
            {$answers['q21']}, {$answers['q22']}, {$answers['q23']}, {$answers['q24']}, {$answers['q25']},
            {$answers['q26']}, {$answers['q27']}, {$answers['q28']}, {$answers['q29']}, {$answers['q30']},
            $TP, $KP, $BBKuan, $BBKual, $PK, $TJO,
            $total_score,
            '$kategori_TP', '$kategori_KP', '$kategori_BBKuan', '$kategori_BBKual', '$kategori_PK', '$kategori_TJO'
            )";
        
        if ($koneksi->query($query)) {
            $_SESSION['sukses'] = 'Hasil survei diagnosis stres kerja berhasil disimpan';
            header("Location: sdsk.php");
            exit;
        } else {
            throw new Exception("Error saving result: " . $koneksi->error);
        }
    } catch (Exception $e) {
        $_SESSION['error'] = 'Error: ' . $e->getMessage();
        header("Location: sdsk.php");
        exit;
    }
}

// =============================================================================
// 7. DATA FETCHING
// =============================================================================

// Get all SDSK results for display
$hasil_sdsk = [];
try {
    $result = $koneksi->query("SELECT s.*, p.nm_pasien, p.no_ktp, p.umur as umur_pasien, p.jk as jk_pasien,
                              IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan,
                              d.nama as nama_dokter
                              FROM sdsk s
                              JOIN pasien p ON s.no_rkm_medis = p.no_rkm_medis
                              JOIN registrasi_mcu rm ON s.registrasi_mcu_id = rm.id
                              LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
                              LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
                              ORDER BY s.tanggal_survei DESC");
    if ($result) {
        $hasil_sdsk = $result->fetch_all(MYSQLI_ASSOC);
    }
} catch (Exception $e) {
    $error_msg = 'Error fetching results: ' . $e->getMessage();
}

// Get patients who need SDSK screening
$pasien_list = [];
try {
    $result = $koneksi->query("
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
                WHERE pd.tindakan_id = 51
            )
            OR 
            (r.tindakan_ids IS NOT NULL AND FIND_IN_SET('51', r.tindakan_ids) > 0)
        )
        AND NOT EXISTS (
            SELECT 1 FROM sdsk s 
            WHERE s.no_rkm_medis = r.no_rkm_medis 
            AND s.registrasi_mcu_id = r.id
        )
        ORDER BY r.tanggal DESC
    ");
    
    if ($result) {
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
    $result = $koneksi->query("SELECT nik, nama, sip FROM dokter ORDER BY nama");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $dokter_list[] = $row;
        }
    }
} catch (Exception $e) {
    $error_msg .= ' Error fetching doctor data: ' . $e->getMessage();
}

// Parameter filter
$tanggal_mulai = $_GET['tanggal_mulai'] ?? date('Y-m-d', strtotime('-1 week'));
$tanggal_selesai = $_GET['tanggal_selesai'] ?? date('Y-m-d');
$perusahaan_filter = $_GET['perusahaan'] ?? '';
$nama_filter = $_GET['nama'] ?? '';

// Daftar pertanyaan SDSK
$questions = [
    1 => "Tujuan tugas-tugas dan pekerjaan saya tidak jelas",
    2 => "Saya mengerjakan tugas/proyek yang tidak perlu",
    3 => "Saya harus membawa pulang pekerjaan agar bisa selesai tepat waktu",
    4 => "Tuntutan mengenai mutu pekerjaan terhadap saya keterlaluan",
    5 => "Saya tidak mempunyai kesempatan memadai untuk maju dalam organisasi",
    6 => "Saya bertanggung jawab untuk pengembangan karyawan lain",
    7 => "Saya tidak jelas kepada siapa harus melapor dan/atau siapa yang melapor ke saya",
    8 => "Saya terjepit di tengah-tengah antara atasan dan bawahan saya",
    9 => "Saya menghabiskan waktu terlalu banyak untuk pertemuan tidak penting",
    10 => "Tugas yang diberikan terlalu sulit/kompleks",
    11 => "Kalau saya ingin naik pangkat, saya harus pindah ke satuan kerja lain",
    12 => "Saya bertanggung jawab membimbing/membantu bawahan menyelesaikan masalahnya",
    13 => "Saya tidak mempunyai wewenang untuk melaksanakan tanggung jawab pekerjaan saya",
    14 => "Jalur perintah formal tidak dipatuhi",
    15 => "Saya bertanggung jawab atas banyak proyek bersamaan yang sulit dikendalikan",
    16 => "Tugas-tugas makin hari makin kompleks",
    17 => "Saya merugikan kemajuan karir saya dengan menetap di organisasi ini",
    18 => "Saya membuat keputusan yang mempengaruhi keselamatan orang lain",
    19 => "Saya tidak sepenuhnya mengerti apa yang diharapkan dari saya",
    20 => "Saya melakukan pekerjaan yang diterima oleh satu orang tapi tidak oleh orang lain",
    21 => "Saya mempunyai pekerjaan lebih banyak daripada yang biasanya bisa dikerjakan sehari",
    22 => "Organisasi mengharapkan saya melebihi kemampuan yang saya miliki",
    23 => "Saya hanya punya sedikit kesempatan untuk berkembang dan belajar hal baru",
    24 => "Tanggung jawab saya lebih mengenai orang daripada barang",
    25 => "Saya tidak mengerti peran pekerjaan saya dalam tujuan organisasi keseluruhan",
    26 => "Saya menerima permintaan yang saling bertentangan dari satu orang/lebih",
    27 => "Saya merasa permintaan yang saling bertentangan dari satu orang/lebih",
    28 => "Saya kurang terlatih/berpengalaman untuk melaksanakan tugas dengan baik",
    29 => "Saya merasa karir saya tidak berkembang",
    30 => "Saya bertanggung jawab atas masa depan (karir) orang lain",
];

// =============================================================================
// 8. INCLUDE KOMPONEN LAYOUT
// =============================================================================

// WAJIB: Include header SETELAH $page_title
include 'header.php';
?>

<?php
// WAJIB: Sidebar langsung setelah header
include 'sidebar.php';
?>

<!-- Content Wrapper -->
<div id="content-wrapper" class="d-flex flex-column">
    <!-- Main Content -->
    <div id="content">
        <?php
        // WAJIB: Navbar dalam <div id="content">
        include 'navbar.php';
        ?>
        
        <!-- Begin Page Content -->
        <div class="container-fluid">

            <!-- Page Heading -->
            <div class="d-sm-flex align-items-center justify-content-between mb-4">
                <h1 class="h3 mb-0 text-gray-800"><?php echo $page_title; ?></h1>
                <div>
                    <div class="text-muted small"><?php echo date('l, d F Y'); ?></div>
                </div>
            </div>

            <!-- Notification Container -->
            <div class="notification-container">
                <?php if ($error_msg): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <i class="fas fa-exclamation-circle mr-2"></i> <?= htmlspecialchars($error_msg) ?>
                        <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                <?php elseif ($sukses_simpan): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <i class="fas fa-check-circle mr-2"></i> <?= htmlspecialchars($_SESSION['sukses'] ?? 'Operasi berhasil dilakukan') ?>
                        <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Main Content -->
            <div class="row">
                <div class="col-lg-12">
                    <div class="card shadow mb-4">
                        <div class="card-header py-3 bg-primary text-white">
                            <h6 class="m-0 font-weight-bold"><i class="fas fa-briefcase mr-2"></i>Survei Diagnosis Stres Kerja</h6>
                        </div>
                        <div class="card-body">
                            <!-- Tab Navigation -->
                            <ul class="nav nav-tabs mb-4" id="myTab" role="tablist">
                                <li class="nav-item">
                                    <a class="nav-link active" id="input-tab" data-toggle="tab" href="#input" role="tab">
                                        <i class="fas fa-edit mr-1"></i> Form Survei
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link" id="hasil-tab" data-toggle="tab" href="#hasil" role="tab">
                                        <i class="fas fa-list mr-1"></i> Hasil Survei
                                    </a>
                                </li>
                            </ul>

                            <!-- Tab Content -->
                            <div class="tab-content" id="myTabContent">
                                <!-- Form Survei Tab -->
                                <div class="tab-pane fade show active" id="input" role="tabpanel">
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

                                    <form method="post" id="sdskForm">
                                        <div class="card shadow mb-4">
                                            <div class="card-header py-3">
                                                <h6 class="m-0 font-weight-bold text-primary">
                                                    <i class="fas fa-user mr-1"></i> Pilih Pasien
                                                </h6>
                                            </div>
                                            <div class="card-body">
                                                <?php if (empty($pasien_list)): ?>
                                                    <div class="alert alert-success">Tidak ada pasien yang membutuhkan survei diagnosis stres kerja</div>
                                                <?php else: ?>
                                                    <div class="table-responsive">
                                                        <table class="table table-bordered">
                                                            <thead>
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
                                                                        <input type="radio" name="no_rkm_medis" value="<?= htmlspecialchars($p['no_rkm_medis']) ?>" required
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
                                            </div>
                                        </div>

                                        <?php if (!empty($pasien_list)): ?>
                                        <div class="card shadow mb-4">
                                            <div class="card-header py-3">
                                                <h6 class="m-0 font-weight-bold text-primary">
                                                    <i class="fas fa-clipboard-list mr-1"></i> Form Survei Diagnosis Stres Kerja
                                                </h6>
                                            </div>
                                            <div class="card-body">
                                                <div class="form-row mb-4">
                                                    <div class="col-md-3 mb-3">
                                                        <label>No. Rekam Medis</label>
                                                        <input type="text" class="form-control" id="selected_no_rkm_medis" readonly>
                                                        <input type="hidden" name="no_rkm_medis" id="no_rkm_medis">
                                                        <input type="hidden" name="selected_registrasi_id" id="selected_registrasi_id">
                                                    </div>
                                                    <div class="col-md-3 mb-3">
                                                        <label>Nama Pasien</label>
                                                        <input type="text" class="form-control" id="nama_pasien" name="nama_pasien" readonly>
                                                    </div>
                                                    <div class="col-md-2 mb-3">
                                                        <label>Umur</label>
                                                        <input type="text" class="form-control" id="umur" name="umur" readonly>
                                                    </div>
                                                    <div class="col-md-2 mb-3">
                                                        <label>Jenis Kelamin</label>
                                                        <input type="text" class="form-control" id="jenis_kelamin" name="jenis_kelamin" readonly>
                                                    </div>
                                                    <div class="col-md-2 mb-3">
                                                        <label>Tanggal Survei</label>
                                                        <input type="date" name="tanggal_survei" class="form-control" value="<?= date('Y-m-d') ?>" required>
                                                    </div>
                                                </div>

                                                <div class="form-row mb-4">
                                                    <div class="col-md-6 mb-3">
                                                        <label>Dokter Pemeriksa</label>
                                                        <select name="dokter_pemeriksa" class="form-control" required>
                                                            <option value="">-- Pilih Dokter --</option>
                                                            <?php foreach ($dokter_list as $dokter): ?>
                                                            <option value="<?= htmlspecialchars($dokter['nik']) ?>">
                                                                <?= htmlspecialchars($dokter['nama']) ?> (<?= htmlspecialchars($dokter['sip']) ?>)
                                                            </option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </div>
                                                    <div class="col-md-6 mb-3">
                                                        <label>Perusahaan</label>
                                                        <input type="text" class="form-control" id="perusahaan" readonly>
                                                    </div>
                                                </div>

                                                <div class="alert alert-info mb-4">
                                                    <h6><i class="fas fa-info-circle mr-2"></i>Petunjuk Pengisian</h6>
                                                    <p class="mb-0">Jawablah setiap pertanyaan dengan memilih skor <strong>1 (Tidak Pernah)</strong> sampai <strong>7 (Selalu)</strong> berdasarkan frekuensi Anda mengalami situasi tersebut dalam pekerjaan.</p>
                                                </div>

                                                <div class="questions-container mb-4">
                                                    <?php foreach ($questions as $i => $question): ?>
                                                        <div class="question-container mb-3">
                                                            <div class="question-group p-3 border rounded">
                                                                <div class="question-text mb-2">
                                                                    <strong>No. <?= $i ?>:</strong> <?= htmlspecialchars($question) ?>
                                                                </div>
                                                                <div class="d-flex justify-content-between align-items-center">
                                                                    <div class="score-options">
                                                                        <?php for ($score = 1; $score <= 7; $score++): ?>
                                                                            <div class="form-check form-check-inline">
                                                                                <input class="form-check-input" type="radio" name="q<?= $i ?>" 
                                                                                       value="<?= $score ?>" required 
                                                                                       <?= $score == 1 ? 'checked' : '' ?>
                                                                                       onchange="updatePreview()">
                                                                                <label class="form-check-label"><?= $score ?></label>
                                                                            </div>
                                                                        <?php endfor; ?>
                                                                    </div>
                                                                    <div class="current-score ml-3">
                                                                        <small class="text-muted">Skor: <span class="font-weight-bold" id="score-<?= $i ?>">1</span></small>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    <?php endforeach; ?>
                                                </div>

                                                <!-- Preview Section -->
                                                <div class="preview-section mb-4 p-4 bg-light border rounded">
                                                    <h5 class="font-weight-bold text-primary mb-3">
                                                        <i class="fas fa-chart-bar mr-2"></i>Preview Nilai
                                                    </h5>
                                                    <table class="table table-bordered preview-table">
                                                        <thead>
                                                            <tr>
                                                                <th>Kategori Stress</th>
                                                                <th>Jumlah</th>
                                                                <th>Kesimpulan</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody id="previewTableBody">
                                                            <!-- Data akan diisi oleh JavaScript -->
                                                        </tbody>
                                                        <tfoot>
                                                            <tr>
                                                                <th>Total Skor</th>
                                                                <th colspan="2" id="previewTotalScore" class="text-center font-weight-bold">0</th>
                                                            </tr>
                                                        </tfoot>
                                                    </table>
                                                </div>

                                                <div class="d-flex justify-content-between mt-4">
                                                    <button type="submit" name="submit_hasil" class="btn btn-primary">
                                                        <i class="fas fa-save mr-1"></i> Simpan Hasil Survei
                                                    </button>
                                                    <button type="reset" class="btn btn-outline-secondary" onclick="resetForm()">
                                                        <i class="fas fa-undo mr-1"></i> Reset Form
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                    </form>
                                </div>

                                <!-- Hasil Survei Tab -->
                                <div class="tab-pane fade" id="hasil" role="tabpanel">
                                    <div class="card shadow mb-4">
                                        <div class="card-header py-3 d-flex justify-content-between align-items-center">
                                            <h6 class="m-0 font-weight-bold text-primary">Data Hasil Survei Diagnosis Stres Kerja</h6>
                                            <div>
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
                                                            <th>Tgl. Survei</th>
                                                            <th>No. RM</th>
                                                            <th>Nama Pasien</th>
                                                            <th>Umur</th>
                                                            <th>JK</th>
                                                            <th>Perusahaan</th>
                                                            <th>Dokter Pemeriksa</th>
                                                            <th>Total Skor</th>
                                                            <th>Aksi</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <?php foreach ($hasil_sdsk as $i => $row): 
                                                            $total_score = $row['total_score'] ?? 0;
                                                        ?>
                                                        <tr>
                                                            <td><?= $i+1 ?></td>
                                                            <td><?= date('d-m-Y', strtotime($row['tanggal_survei'])) ?></td>
                                                            <td><?= htmlspecialchars($row['no_rkm_medis']) ?></td>
                                                            <td><?= htmlspecialchars($row['nm_pasien']) ?></td>
                                                            <td><?= htmlspecialchars($row['umur'] ?? $row['umur_pasien']) ?> tahun</td>
                                                            <td><?= htmlspecialchars($row['jenis_kelamin'] ?? $row['jk_pasien']) ?></td>
                                                            <td class="company-column"><?= htmlspecialchars($row['perusahaan'] ?? '-') ?></td>
                                                            <td><?= htmlspecialchars($row['nama_dokter'] ?? '-') ?></td>
                                                            <td class="text-center">
                                                                <span class="badge badge-primary score-badge"><?= $total_score ?></span>
                                                            </td>
                                                            <td class="text-center action-buttons">
                                                                <button class="btn btn-sm btn-info btn-detail" data-id="<?= $row['id'] ?>">
                                                                    <i class="fas fa-eye"></i>
                                                                </button>
                                                                <button class="btn btn-sm btn-warning btn-edit" data-id="<?= $row['id'] ?>">
                                                                    <i class="fas fa-edit"></i>
                                                                </button>
                                                                <a href="#" class="btn btn-sm btn-danger confirm-delete" 
                                                                   data-name="<?= htmlspecialchars($row['nm_pasien']) ?>"
                                                                   data-href="?delete_id=<?= $row['id'] ?>">
                                                                    <i class="fas fa-trash"></i>
                                                                </a>
                                                                <a href="cetak_sdsk.php?registrasi_mcu_id=<?= $row['registrasi_mcu_id'] ?>" target="_blank" class="btn btn-sm btn-success">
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
                </div>
            </div>

        </div>
        <!-- /.container-fluid -->

        <?php
        // WAJIB: Footer dalam <div id="content">
        include 'footer.php';
        ?>
    </div>
    <!-- End of Main Content -->
</div>
<!-- End of Content Wrapper -->

<?php
// Tutup koneksi database
$koneksi->close();
?>

<!-- Custom CSS -->
<style>
.company-column { 
    max-width: 150px; 
    white-space: nowrap; 
    overflow: hidden; 
    text-overflow: ellipsis; 
}
.question-group {
    background-color: #f8f9fa;
    border: 1px solid #e3e6f0;
    transition: all 0.3s;
}
.question-group:hover {
    background-color: #f1f8ff;
    border-color: #007bff;
}
.question-text {
    font-weight: 500;
    color: #2c3e50;
}
.score-options {
    display: flex;
    gap: 15px;
}
.form-check-inline {
    margin-right: 0;
}
.form-check-input {
    margin-right: 5px;
}
.current-score {
    min-width: 80px;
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
.preview-section {
    background-color: #f8f9fa;
    border-radius: 5px;
    border-left: 4px solid #007bff;
}
.preview-table {
    background-color: white;
}
.preview-table th {
    background-color: #e9ecef;
}
.selected-row {
    background-color: #e3f2fd !important;
}
.btn-primary {
    background-color: #007bff;
    border-color: #007bff;
}
.btn-warning {
    background-color: #ffc107;
    border-color: #ffc107;
    color: #212529;
}
.btn-success {
    background-color: #28a745;
    border-color: #28a745;
}
.btn-danger {
    background-color: #dc3545;
    border-color: #dc3545;
}
.badge-success {
    background-color: #28a745;
}
.badge-warning {
    background-color: #ffc107;
    color: #212529;
}
.badge-danger {
    background-color: #dc3545;
}
.badge-primary {
    background-color: #007bff;
}
.table-hover tbody tr:hover {
    background-color: rgba(78, 115, 223, 0.05);
}
</style>

<!-- Custom JavaScript -->
<script>
// Fungsi untuk menghitung kategori
function hitungKategori(skor) {
    if (skor <= 9) return "Ringan";
    else if (skor <= 24) return "Sedang";
    else return "Berat";
}

// Fungsi untuk mengupdate skor individual
function updateIndividualScore(questionNumber) {
    const selectedValue = document.querySelector(`input[name="q${questionNumber}"]:checked`);
    if (selectedValue) {
        document.getElementById(`score-${questionNumber}`).textContent = selectedValue.value;
    }
    updatePreview();
}

// Fungsi untuk mengupdate preview
function updatePreview() {
    // Update semua skor individual
    for (let i = 1; i <= 30; i++) {
        updateIndividualScore(i);
    }
    
    // Hitung skor untuk setiap kategori
    const TP = parseInt($('input[name="q1"]:checked').val()) + parseInt($('input[name="q7"]:checked').val()) + 
              parseInt($('input[name="q13"]:checked').val()) + parseInt($('input[name="q19"]:checked').val()) + 
              parseInt($('input[name="q25"]:checked').val());
    
    const KP = parseInt($('input[name="q2"]:checked').val()) + parseInt($('input[name="q8"]:checked').val()) + 
              parseInt($('input[name="q14"]:checked').val()) + parseInt($('input[name="q20"]:checked').val()) + 
              parseInt($('input[name="q26"]:checked').val());
    
    const BBKuan = parseInt($('input[name="q3"]:checked').val()) + parseInt($('input[name="q9"]:checked').val()) + 
                  parseInt($('input[name="q15"]:checked').val()) + parseInt($('input[name="q21"]:checked').val()) + 
                  parseInt($('input[name="q27"]:checked').val());
    
    const BBKual = parseInt($('input[name="q4"]:checked').val()) + parseInt($('input[name="q10"]:checked').val()) + 
                  parseInt($('input[name="q16"]:checked').val()) + parseInt($('input[name="q22"]:checked').val()) + 
                  parseInt($('input[name="q28"]:checked').val());
    
    const PK = parseInt($('input[name="q5"]:checked').val()) + parseInt($('input[name="q11"]:checked').val()) + 
              parseInt($('input[name="q17"]:checked').val()) + parseInt($('input[name="q23"]:checked').val()) + 
              parseInt($('input[name="q29"]:checked').val());
    
    const TJO = parseInt($('input[name="q6"]:checked').val()) + parseInt($('input[name="q12"]:checked').val()) + 
               parseInt($('input[name="q18"]:checked').val()) + parseInt($('input[name="q24"]:checked').val()) + 
               parseInt($('input[name="q30"]:checked').val());
    
    const totalScore = TP + KP + BBKuan + BBKual + PK + TJO;
    
    // Update tabel preview
    const previewData = [
        { kategori: 'Ketaksaan Peran (TP)', skor: TP },
        { kategori: 'Konflik Peran (KP)', skor: KP },
        { kategori: 'Beban Berlebihan Kuantitatif (BBKuan)', skor: BBKuan },
        { kategori: 'Beban Berlebihan Kualitatif (BBKual)', skor: BBKual },
        { kategori: 'Pengembangan Karir (PK)', skor: PK },
        { kategori: 'Tanggung jawab terhadap orang lain (TJO)', skor: TJO }
    ];
    
    let tableBody = '';
    previewData.forEach(item => {
        const kategori = hitungKategori(item.skor);
        const kesimpulan = `Derajat stress ${kategori.toLowerCase()}`;
        tableBody += `
            <tr>
                <td>${item.kategori}</td>
                <td class="text-center font-weight-bold">${item.skor}</td>
                <td class="text-center">
                    <span class="badge ${kategori === 'Ringan' ? 'badge-success' : kategori === 'Sedang' ? 'badge-warning' : 'badge-danger'}">
                        ${kesimpulan}
                    </span>
                </td>
            </tr>
        `;
    });
    
    $('#previewTableBody').html(tableBody);
    $('#previewTotalScore').text(totalScore);
}

// Fungsi reset form
function resetForm() {
    // Reset semua radio button ke nilai 1
    for (let i = 1; i <= 30; i++) {
        const radioButtons = document.querySelectorAll(`input[name="q${i}"]`);
        radioButtons.forEach(radio => {
            if (radio.value === '1') {
                radio.checked = true;
            }
        });
        document.getElementById(`score-${i}`).textContent = '1';
    }
    
    // Update preview setelah reset
    updatePreview();
}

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
            
            $('#selected_no_rkm_medis').val(noRkmMedis);
            $('#no_rkm_medis').val(noRkmMedis);
            $('#nama_pasien').val(namaPasien);
            $('#umur').val(umur);
            $('#jenis_kelamin').val(jk);
            $('#perusahaan').val(perusahaan);
            $('#selected_registrasi_id').val(registrasiId);
        }
    });

    // Event listener untuk semua radio buttons
    for (let i = 1; i <= 30; i++) {
        const radioButtons = document.querySelectorAll(`input[name="q${i}"]`);
        radioButtons.forEach(radio => {
            radio.addEventListener('change', () => {
                updateIndividualScore(i);
            });
        });
    }

    // Detail button handler
    $(document).on('click', '.btn-detail', function() {
        var id = $(this).data('id');
        window.open('detail_sdsk.php?id=' + id, '_self');
    });

    // Edit button handler
    $(document).on('click', '.btn-edit', function() {
        var id = $(this).data('id');
        window.open('edit_sdsk.php?id=' + id, '_self');
    });

    // Initialize preview
    updatePreview();
});
</script>
</body>
</html>
