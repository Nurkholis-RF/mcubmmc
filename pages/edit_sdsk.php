<?php
// =============================================================================
// WAJIB: SET JUDUL HALAMAN SEBELUM INCLUDE HEADER
// =============================================================================
$page_title = "Edit Survei Diagnosis Stres Kerja";

error_reporting(E_ALL);
ini_set('display_errors', 1);

// =============================================================================
// 1. INISIALISASI & KEAMANAN
// =============================================================================

// Konfigurasi keamanan session
ini_set('session.use_only_cookies', 1);
ini_set('session.cookie_httponly', 1);
if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
    ini_set('session.cookie_secure', 1);
}

ini_set('session.gc_maxlifetime', 3600);
ini_set('session.cookie_lifetime', 3600);
ini_set('session.cookie_path', '/');
ini_set('session.use_only_cookies', 1);

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Cek session timeout (1 jam)
$inactive = 3600; 
if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > $inactive)) {
    session_unset();
    session_destroy();
    header("Location: ../login.php?timeout=1");
    exit();
}
$_SESSION['last_activity'] = time();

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

if (!$koneksi) {
    die("Koneksi database gagal: " . mysqli_connect_error());
}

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

// Get id from URL
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if (!$id) {
    $_SESSION['error'] = 'ID data tidak valid';
    header("Location: sdsk.php");
    exit;
}

// =============================================================================
// 4. DATA FETCHING
// =============================================================================

// Get existing SDSK data
$existing_data = null;

try {
    // Get main result data
    $stmt = $koneksi->prepare("
        SELECT s.*, p.nm_pasien, p.no_ktp, p.umur as umur_pasien, p.jk as jk_pasien,
               IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan,
               d.nama as nama_dokter, d.sip
        FROM sdsk s
        JOIN pasien p ON s.no_rkm_medis = p.no_rkm_medis
        JOIN registrasi_mcu rm ON s.registrasi_mcu_id = rm.id
        LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
        LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
        WHERE s.id = ?
    ");
    
    if (!$stmt) {
        throw new Exception("Error preparing query: " . $koneksi->error);
    }
    
    $stmt->bind_param('i', $id);
    if (!$stmt->execute()) {
        throw new Exception("Error executing query: " . $stmt->error);
    }
    
    $result = $stmt->get_result();
    $existing_data = $result->fetch_assoc();
    $stmt->close();

    if (!$existing_data) {
        $_SESSION['error'] = 'Data survei diagnosis stres kerja tidak ditemukan';
        header("Location: sdsk.php");
        exit;
    }

} catch (Exception $e) {
    $error_msg = 'Error loading data: ' . $e->getMessage();
    error_log("Error in edit_sdsk.php: " . $e->getMessage());
}

// =============================================================================
// 5. PROSES FORM SUBMISSION
// =============================================================================

// Handle form submission for update
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_hasil'])) {
    $edit_id = (int)$_POST['edit_id'];
    $no_rkm_medis = $koneksi->real_escape_string($_POST['no_rkm_medis'] ?? '');
    $nama_pasien = $koneksi->real_escape_string($_POST['nama_pasien'] ?? '');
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
        // Update query
        $query = "UPDATE sdsk SET 
            no_rkm_medis = '$no_rkm_medis', 
            nama_pasien = '$nama_pasien',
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
        header("Location: edit_sdsk.php?id=" . $id);
        exit;
    }
}

// =============================================================================
// 6. AMBIL DATA LAINNYA
// =============================================================================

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
// 7. INCLUDE KOMPONEN LAYOUT DENGAN STRUKTUR YANG BENAR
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
                <div class="text-muted small"><?php echo date('l, d F Y'); ?></div>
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
                            <h6 class="m-0 font-weight-bold">
                                <i class="fas fa-edit mr-2"></i>Edit Survei Diagnosis Stres Kerja
                            </h6>
                        </div>
                        <div class="card-body">
                            <div class="input-form">
                                <form method="post" class="needs-validation" novalidate id="editSdskForm">
                                    <input type="hidden" name="edit_id" value="<?= htmlspecialchars($id) ?>">
                                    
                                    <div class="form-row">
                                        <div class="col-md-3 mb-3">
                                            <label for="no_rkm_medis">No. Rekam Medis</label>
                                            <input type="text" class="form-control" id="no_rkm_medis" 
                                                name="no_rkm_medis" value="<?= htmlspecialchars($existing_data['no_rkm_medis'] ?? '') ?>" readonly>
                                        </div>
                                        <div class="col-md-3 mb-3">
                                            <label for="nama_pasien">Nama Pasien</label>
                                            <input type="text" class="form-control" id="nama_pasien" 
                                                name="nama_pasien" value="<?= htmlspecialchars($existing_data['nama_pasien'] ?? $existing_data['nm_pasien'] ?? '') ?>" required>
                                            <div class="invalid-feedback">
                                                Harap isi nama pasien
                                            </div>
                                        </div>
                                        <div class="col-md-3 mb-3">
                                            <label for="perusahaan">Perusahaan</label>
                                            <input type="text" class="form-control" id="perusahaan" 
                                                value="<?= htmlspecialchars($existing_data['perusahaan'] ?? '') ?>" readonly>
                                        </div>
                                        <div class="col-md-3 mb-3">
                                            <label for="tanggal_survei">Tanggal Survei</label>
                                            <input type="date" class="form-control" id="tanggal_survei" 
                                                name="tanggal_survei" value="<?= htmlspecialchars($existing_data['tanggal_survei'] ?? date('Y-m-d')) ?>" required>
                                            <div class="invalid-feedback">
                                                Harap isi tanggal survei
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="form-row">
                                        <div class="col-md-3 mb-3">
                                            <label for="umur">Umur</label>
                                            <input type="number" class="form-control" id="umur" 
                                                name="umur" value="<?= htmlspecialchars($existing_data['umur'] ?? $existing_data['umur_pasien'] ?? '') ?>" required>
                                            <div class="invalid-feedback">
                                                Harap isi umur
                                            </div>
                                        </div>
                                        <div class="col-md-3 mb-3">
                                            <label for="jenis_kelamin">Jenis Kelamin</label>
                                            <select class="form-control" id="jenis_kelamin" name="jenis_kelamin" required>
                                                <option value="">-- Pilih Jenis Kelamin --</option>
                                                <option value="Laki-laki" <?= ($existing_data['jenis_kelamin'] ?? $existing_data['jk_pasien']) == 'Laki-laki' ? 'selected' : '' ?>>Laki-laki</option>
                                                <option value="Perempuan" <?= ($existing_data['jenis_kelamin'] ?? $existing_data['jk_pasien']) == 'Perempuan' ? 'selected' : '' ?>>Perempuan</option>
                                                <option value="Lainnya" <?= ($existing_data['jenis_kelamin'] ?? $existing_data['jk_pasien']) == 'Lainnya' ? 'selected' : '' ?>>Lainnya</option>
                                            </select>
                                            <div class="invalid-feedback">
                                                Harap pilih jenis kelamin
                                            </div>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label for="dokter_pemeriksa">Dokter Pemeriksa</label>
                                            <select class="form-control" id="dokter_pemeriksa" name="dokter_pemeriksa" required>
                                                <option value="">-- Pilih Dokter --</option>
                                                <?php foreach ($dokter_list as $dokter): ?>
                                                    <option value="<?= htmlspecialchars($dokter['nik']) ?>" 
                                                        <?= ($existing_data['dokter_pemeriksa'] ?? '') == $dokter['nik'] ? 'selected' : '' ?>>
                                                        <?= htmlspecialchars($dokter['nama']) ?> (<?= htmlspecialchars($dokter['sip']) ?>)
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <div class="invalid-feedback">
                                                Harap pilih dokter pemeriksa
                                            </div>
                                        </div>
                                    </div>

                                    <div class="alert alert-info mb-4">
                                        <h6><i class="fas fa-info-circle mr-2"></i>Petunjuk Pengisian</h6>
                                        <p class="mb-0">Jawablah setiap pertanyaan dengan memilih skor <strong>1 (Tidak Pernah)</strong> sampai <strong>7 (Selalu)</strong> berdasarkan frekuensi pasien mengalami situasi tersebut dalam pekerjaan.</p>
                                    </div>

                                    <div class="questions-container mb-4">
                                        <?php foreach ($questions as $i => $question): 
                                            $current_value = $existing_data["q$i"] ?? 1;
                                        ?>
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
                                                                           <?= $current_value == $score ? 'checked' : '' ?>
                                                                           onchange="updatePreview()">
                                                                    <label class="form-check-label"><?= $score ?></label>
                                                                </div>
                                                            <?php endfor; ?>
                                                        </div>
                                                        <div class="current-score ml-3">
                                                            <small class="text-muted">Skor: <span class="font-weight-bold" id="score-<?= $i ?>"><?= $current_value ?></span></small>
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
                                                    <th colspan="2" id="previewTotalScore" class="text-center font-weight-bold"><?= $existing_data['total_score'] ?? 0 ?></th>
                                                </tr>
                                            </tfoot>
                                        </table>
                                    </div>

                                    <div class="d-flex justify-content-between mt-4">
                                        <a href="sdsk.php" class="btn btn-secondary">
                                            <i class="fas fa-arrow-left mr-1"></i> Kembali
                                        </a>
                                        <button type="submit" name="update_hasil" class="btn btn-primary">
                                            <i class="fas fa-save mr-1"></i> Update Hasil Survei
                                        </button>
                                    </div>
                                </form>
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
.input-form { 
    background-color: #f8f9fa; 
    padding: 20px; 
    border-radius: 5px; 
    margin-bottom: 20px; 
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
</style>

<!-- JavaScript Libraries -->
<script src="../assets/sb-admin-2/vendor/jquery/jquery.min.js"></script>
<script src="../assets/sb-admin-2/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="../assets/sb-admin-2/js/sb-admin-2.min.js"></script>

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

$(document).ready(function() {
    // Event listener untuk semua radio buttons
    for (let i = 1; i <= 30; i++) {
        const radioButtons = document.querySelectorAll(`input[name="q${i}"]`);
        radioButtons.forEach(radio => {
            radio.addEventListener('change', () => {
                updateIndividualScore(i);
            });
        });
    }

    // Form validation
    $('#editSdskForm').submit(function(e) {
        if (this.checkValidity() === false) {
            e.preventDefault();
            e.stopPropagation();
            $(this).addClass('was-validated');
            return false;
        }
        
        // Validasi: pastikan semua pertanyaan sudah dijawab
        let isValid = true;
        for (let i = 1; i <= 30; i++) {
            if (!$(`input[name="q${i}"]:checked`).length) {
                isValid = false;
                break;
            }
        }
        
        if (!isValid) {
            e.preventDefault();
            alert('Harap jawab semua pertanyaan sebelum menyimpan');
            return false;
        }
        
        return true;
    });

    // Initialize preview saat halaman dimuat
    updatePreview();
});
</script>
</body>
</html>
