<?php
// =============================================================================
// EDIT SCREENING SRQ-29 - SISTEM MCU
// =============================================================================

// WAJIB: Set judul halaman SEBELUM include header
$page_title = "Edit Screening SRQ-29";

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

// Verify database connection
if ($koneksi->connect_error) {
    die("Database Error: " . $koneksi->connect_error);
}

// Set charset to prevent encoding issues
$koneksi->set_charset("utf8mb4");

// =============================================================================
// 3. VALIDASI INPUT DAN AMBIL DATA
// =============================================================================

// Validasi input ID
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    $_SESSION['error'] = 'ID tidak valid';
    header("Location: srq_29.php");
    exit;
}

$id = (int)$_GET['id'];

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
// 4. PROSES FORM SUBMISSION (EDIT)
// =============================================================================

// Handle form submission for editing SRQ 29
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_edit'])) {
    $edit_id = (int)$_POST['edit_id'];
    $no_rkm_medis = $koneksi->real_escape_string($_POST['no_rkm_medis'] ?? '');
    $tanggal_screening = $koneksi->real_escape_string($_POST['tanggal_screening'] ?? '');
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
    
    // Collect answers for all 29 questions
    $answers = [];
    for ($i = 1; $i <= 29; $i++) {
        $answers["q$i"] = $koneksi->real_escape_string($_POST["q$i"] ?? 'T');
    }
    
    // Calculate score
    $score = 0;
    $yes_answers = [];
    foreach ($answers as $key => $value) {
        if ($value === 'Y') {
            $score++;
            $q_num = str_replace('q', '', $key);
            $yes_answers[] = $q_num;
        }
    }
    
    $yes_list = !empty($yes_answers) ? $koneksi->real_escape_string(implode(',', $yes_answers)) : '';
    
    // Tentukan interpretasi berdasarkan score
    if ($score >= 6) {
        $interpretasi = 'Risiko Tinggi';
    } elseif ($score >= 3) {
        $interpretasi = 'Risiko Sedang';
    } else {
        $interpretasi = 'Risiko Rendah';
    }
    
    try {
        // Build query dengan menambahkan kolom interpretasi
        $query = "UPDATE srq29 SET 
            no_rkm_medis = '$no_rkm_medis', 
            tanggal_screening = '$tanggal_screening', 
            umur = $umur,
            jenis_kelamin = '$jenis_kelamin',
            dokter_pemeriksa = '$dokter_pemeriksa',
            q1 = '{$answers['q1']}', q2 = '{$answers['q2']}', q3 = '{$answers['q3']}', q4 = '{$answers['q4']}', q5 = '{$answers['q5']}',
            q6 = '{$answers['q6']}', q7 = '{$answers['q7']}', q8 = '{$answers['q8']}', q9 = '{$answers['q9']}', q10 = '{$answers['q10']}',
            q11 = '{$answers['q11']}', q12 = '{$answers['q12']}', q13 = '{$answers['q13']}', q14 = '{$answers['q14']}', q15 = '{$answers['q15']}',
            q16 = '{$answers['q16']}', q17 = '{$answers['q17']}', q18 = '{$answers['q18']}', q19 = '{$answers['q19']}', q20 = '{$answers['q20']}',
            q21 = '{$answers['q21']}', q22 = '{$answers['q22']}', q23 = '{$answers['q23']}', q24 = '{$answers['q24']}', q25 = '{$answers['q25']}',
            q26 = '{$answers['q26']}', q27 = '{$answers['q27']}', q28 = '{$answers['q28']}', q29 = '{$answers['q29']}',
            total_score = $score,
            interpretasi = '$interpretasi',
            yes_list = '$yes_list',
            keterangan = '$keterangan',
            updated_at = NOW()
        WHERE id = $edit_id";
        
        if ($koneksi->query($query)) {
            $_SESSION['sukses'] = 'Hasil screening SRQ 29 berhasil diperbarui';
            header("Location: srq_29.php");
            exit;
        } else {
            throw new Exception("Error updating result: " . $koneksi->error);
        }
    } catch (Exception $e) {
        $_SESSION['error'] = 'Error: ' . $e->getMessage();
        header("Location: edit_srq29.php?id=" . $edit_id);
        exit;
    }
}

// =============================================================================
// 5. AMBIL DATA UNTUK DITAMPILKAN
// =============================================================================

try {
    $query = $koneksi->prepare("
        SELECT s.*, p.nm_pasien, p.no_ktp, p.umur as umur_pasien, p.jk as jk_pasien,
               IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan,
               d.nama as nama_dokter, d.sip as sip_dokter
        FROM srq29 s
        JOIN pasien p ON s.no_rkm_medis = p.no_rkm_medis
        JOIN registrasi_mcu rm ON s.registrasi_mcu_id = rm.id
        LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
        LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
        WHERE s.id = ?
    ");
    $query->bind_param("i", $id);
    $query->execute();
    $result = $query->get_result();
    $data = $result->fetch_assoc();

    if (!$data) {
        throw new Exception("Data tidak ditemukan");
    }

} catch (Exception $e) {
    $_SESSION['error'] = 'Error: ' . $e->getMessage();
    header("Location: srq_29.php");
    exit;
}

// =============================================================================
// 6. AMBIL DATA TAMBAHAN
// =============================================================================

// Daftar pertanyaan SRQ-29
$questions = [
    "Apakah Anda sering merasa sakit kepala?",
    "Apakah Anda kehilangan nafsu makan?",
    "Apakah tidur Anda tidak nyenyak?",
    "Apakah Anda mudah merasa takut?",
    "Apakah Anda merasa cemas, tegang atau khawatir?",
    "Apakah tangan Anda gemetar?",
    "Apakah Anda mengalami gangguan pencernaan?",
    "Apakah Anda merasa kesulitan berpikir jernih?",
    "Apakah Anda merasa tidak bahagia?",
    "Apakah Anda lebih sering menangis?",
    "Apakah Anda merasa sulit untuk menikmati aktivitas sehari-hari?",
    "Apakah Anda mengalami kesulitan untuk mengambil keputusan?",
    "Apakah aktivitas/tugas sehari-hari Anda terbengkalai?",
    "Apakah Anda merasa tidak mampu berperan dalam kehidupan ini?",
    "Apakah Anda kehilangan minat terhadap banyak hal?",
    "Apakah Anda merasa tidak berharga?",
    "Apakah Anda mempunyai pikiran untuk mengakhiri hidup anda?",
    "Apakah Anda merasa lelah sepanjang waktu?",
    "Apakah Anda merasa tidak enak perut?",
    "Apakah Anda mudah lelah?",
    "Apakah Anda minum alkohol lebih banyak dari biasanya atau apakah Anda menggunakan narkoba?",
    "Apakah Anda yakin bahwa seseorang mencoba mencelakai anda dengan cara tertentu?",
    "Apakah ada yang mengganggu atau hal yang tidak biasa dalam pikiran Anda?",
    "Apakah Anda pernah mendengar suara tanpa tahu sumbernya atau yang orang lain tidak dapat mendengar?",
    "Apakah Anda mengalami mimpi yang mengganggu tentang suatu bencana/musibah atau adakah saat-saat Anda seolah mengalami kembali bencana itu?",
    "Apakah Anda menghindari kegiatan, tempat, orang, atau pikiran yang mengingatkan Anda akan bencana tersebut?",
    "Apakah minat Anda terhadap teman dan kegiatan yang biasa Anda lakukan berkurang?",
    "Apakah Anda merasa sangat terganggu jika berada dalam situasi yang mengingatkan Anda akan bencana atau jika Anda berpikir tentang bencana itu?",
    "Apakah Anda kesulitan memahami atau mengekspresikan perasaan Anda?"
];

// Get list of doctors
$dokter_list = [];
try {
    $result_dokter = $koneksi->query("SELECT nik, nama, sip FROM dokter ORDER BY nama");
    if ($result_dokter) {
        while ($row = $result_dokter->fetch_assoc()) {
            $dokter_list[] = $row;
        }
    }
} catch (Exception $e) {
    $error_msg .= ' Error fetching doctor data: ' . $e->getMessage();
}

// =============================================================================
// 7. INCLUDE KOMPONEN LAYOUT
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
                    <a href="srq_29.php" class="btn btn-secondary btn-sm">
                        <i class="fas fa-arrow-left mr-1"></i> Kembali
                    </a>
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
                    <form method="post" action="">
                        <input type="hidden" name="edit_id" value="<?= $data['id'] ?>">
                        
                        <!-- Informasi Pasien -->
                        <div class="card shadow mb-4">
                            <div class="card-header py-3 bg-primary text-white">
                                <h6 class="m-0 font-weight-bold">
                                    <i class="fas fa-user mr-1"></i> Informasi Pasien
                                </h6>
                            </div>
                            <div class="card-body">
                                <div class="form-row mb-4">
                                    <div class="col-md-3 mb-3">
                                        <label class="font-weight-bold">No. Rekam Medis</label>
                                        <input type="text" class="form-control" value="<?= htmlspecialchars($data['no_rkm_medis']) ?>" readonly>
                                        <input type="hidden" name="no_rkm_medis" value="<?= htmlspecialchars($data['no_rkm_medis']) ?>">
                                    </div>
                                    <div class="col-md-3 mb-3">
                                        <label class="font-weight-bold">Nama Pasien</label>
                                        <input type="text" class="form-control" name="nama_pasien" value="<?= htmlspecialchars($data['nm_pasien']) ?>" readonly>
                                    </div>
                                    <div class="col-md-2 mb-3">
                                        <label class="font-weight-bold">Umur</label>
                                        <input type="number" class="form-control" name="umur" value="<?= htmlspecialchars($data['umur'] ?? $data['umur_pasien']) ?>" required>
                                    </div>
                                    <div class="col-md-2 mb-3">
                                        <label class="font-weight-bold">Jenis Kelamin</label>
                                        <select name="jenis_kelamin" class="form-control" required>
                                            <option value="Laki-laki" <?= ($data['jenis_kelamin'] == 'Laki-laki') ? 'selected' : '' ?>>Laki-laki</option>
                                            <option value="Perempuan" <?= ($data['jenis_kelamin'] == 'Perempuan') ? 'selected' : '' ?>>Perempuan</option>
                                            <option value="Lainnya" <?= ($data['jenis_kelamin'] == 'Lainnya') ? 'selected' : '' ?>>Lainnya</option>
                                        </select>
                                    </div>
                                    <div class="col-md-2 mb-3">
                                        <label class="font-weight-bold">Tanggal Screening</label>
                                        <input type="date" name="tanggal_screening" class="form-control" value="<?= date('Y-m-d', strtotime($data['tanggal_screening'])) ?>" required>
                                    </div>
                                </div>

                                <div class="form-row">
                                    <div class="col-md-6 mb-3">
                                        <label class="font-weight-bold">Dokter Pemeriksa</label>
                                        <select name="dokter_pemeriksa" class="form-control" required>
                                            <option value="">-- Pilih Dokter --</option>
                                            <?php foreach ($dokter_list as $dokter): ?>
                                            <option value="<?= htmlspecialchars($dokter['nik']) ?>" 
                                                <?= ($data['dokter_pemeriksa'] == $dokter['nik']) ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($dokter['nama']) ?> (<?= htmlspecialchars($dokter['sip']) ?>)
                                            </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="font-weight-bold">Perusahaan</label>
                                        <input type="text" class="form-control" value="<?= htmlspecialchars($data['perusahaan']) ?>" readonly>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Form Screening SRQ-29 -->
                        <div class="card shadow mb-4">
                            <div class="card-header py-3 bg-primary text-white">
                                <h6 class="m-0 font-weight-bold">
                                    <i class="fas fa-clipboard-list mr-1"></i> Form Screening SRQ-29
                                </h6>
                            </div>
                            <div class="card-body">
                                <div class="alert alert-info mb-4">
                                    <h6><i class="fas fa-info-circle mr-2"></i>Petunjuk Pengisian</h6>
                                    <p class="mb-0">Jawablah setiap pertanyaan dengan memilih <strong>Ya</strong> atau <strong>Tidak</strong> berdasarkan kondisi Pasien dalam 30 hari terakhir.</p>
                                </div>

                                <div class="questions-container mb-4">
                                    <?php foreach ($questions as $i => $question): 
                                        $q_num = $i + 1;
                                        $current_answer = $data["q$q_num"] ?? 'T';
                                    ?>
                                        <div class="question-container mb-3">
                                            <div class="question-group p-3 border rounded">
                                                <div class="question-text">
                                                    <strong>SRQ<?= $q_num ?>:</strong> <?= htmlspecialchars($question) ?>
                                                </div>
                                                <div class="d-flex align-items-center">
                                                    <div class="radio-group">
                                                        <div class="form-check form-check-inline">
                                                            <input class="form-check-input" type="radio" name="q<?= $q_num ?>" value="Y" required 
                                                                   onchange="updateQuestionScore(<?= $q_num ?>, this.value)"
                                                                   <?= $current_answer === 'Y' ? 'checked' : '' ?>>
                                                            <label class="form-check-label">Ya</label>
                                                        </div>
                                                        <div class="form-check form-check-inline">
                                                            <input class="form-check-input" type="radio" name="q<?= $q_num ?>" value="T" required 
                                                                   onchange="updateQuestionScore(<?= $q_num ?>, this.value)"
                                                                   <?= $current_answer === 'T' ? 'checked' : '' ?>>
                                                            <label class="form-check-label">Tidak</label>
                                                        </div>
                                                    </div>
                                                    <div class="question-score ml-3 <?= $current_answer === 'Y' ? 'text-success font-weight-bold' : '' ?>" 
                                                         id="edit_score-<?= $q_num ?>">
                                                        <?= $current_answer === 'Y' ? '1' : '0' ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>

                                <!-- Display Total Score -->
                                <div class="score-display text-center p-3 bg-light border rounded mb-4">
                                    <h5 class="font-weight-bold">Total Skor: <span id="edit_totalScore" class="text-primary"><?= $data['total_score'] ?? 0 ?></span> / 29</h5>
                                    <div id="scoreInterpretation" class="mt-2">
                                        <?php
                                        // Gunakan interpretasi dari database jika ada, jika tidak hitung dari total_score
                                        $interpretasi_display = $data['interpretasi'] ?? '';
                                        $score = $data['total_score'] ?? 0;
                                        
                                        if (!empty($interpretasi_display)) {
                                            if ($interpretasi_display == 'Risiko Tinggi') {
                                                echo '<span class="badge badge-danger">RISIKO TINGGI</span> - Skor ≥ 6 menunjukkan risiko tinggi';
                                            } elseif ($interpretasi_display == 'Risiko Sedang') {
                                                echo '<span class="badge badge-warning">RISIKO SEDANG</span> - Skor 3-5 menunjukkan risiko sedang';
                                            } else {
                                                echo '<span class="badge badge-success">RISIKO RENDAH</span> - Skor < 3 menunjukkan risiko rendah';
                                            }
                                        } else {
                                            // Fallback jika interpretasi kosong
                                            if ($score >= 6) {
                                                echo '<span class="badge badge-danger">RISIKO TINGGI</span> - Skor ≥ 6 menunjukkan risiko tinggi';
                                            } elseif ($score >= 3) {
                                                echo '<span class="badge badge-warning">RISIKO SEDANG</span> - Skor 3-5 menunjukkan risiko sedang';
                                            } else {
                                                echo '<span class="badge badge-success">RISIKO RENDAH</span> - Skor < 3 menunjukkan risiko rendah';
                                            }
                                        }
                                        ?>
                                    </div>
                                </div>

                                <!-- Keterangan/Kesimpulan Section -->
                                <div class="keterangan-section mb-4">
                                    <h6 class="font-weight-bold text-info mb-3">
                                        <i class="fas fa-sticky-note mr-2"></i>Keterangan / Kesimpulan
                                    </h6>
                                    <div class="form-group">
                                        <textarea name="keterangan" class="form-control" rows="4" placeholder="Masukkan keterangan atau kesimpulan dari hasil screening SRQ-29..."><?= htmlspecialchars($data['keterangan']) ?></textarea>
                                    </div>
                                </div>

                                <div class="d-flex justify-content-between mt-4">
                                    <button type="submit" name="submit_edit" class="btn btn-primary">
                                        <i class="fas fa-save mr-1"></i> Simpan Perubahan
                                    </button>
                                    <a href="srq_29.php" class="btn btn-secondary">
                                        <i class="fas fa-times mr-1"></i> Batal
                                    </a>
                                </div>
                            </div>
                        </div>
                    </form>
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
    flex: 1;
}
.radio-group {
    min-width: 120px;
}
.question-score {
    width: 40px;
    height: 40px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 50%;
    background-color: #e9ecef;
    font-weight: bold;
    color: #6c757d;
}
.question-score.text-success {
    background-color: #d4edda;
    color: #155724;
}
.action-buttons .btn {
    margin-right: 5px;
}
.action-buttons .btn:last-child {
    margin-right: 0;
}
.score-display {
    font-size: 1.2rem;
    font-weight: bold;
    color: #007bff;
    padding: 10px;
    background-color: #f8f9fa;
    border-radius: 5px;
    text-align: center;
    margin-top: 10px;
}
.selected-row {
    background-color: #e3f2fd !important;
}
.question-container {
    margin-bottom: 15px;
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
.keterangan-section {
    margin-top: 20px;
    padding: 15px;
    background-color: #f8f9fa;
    border-radius: 5px;
    border-left: 4px solid #17a2b8;
}
.table-hover tbody tr:hover {
    background-color: rgba(78, 115, 223, 0.05);
}
</style>

<!-- Custom JavaScript -->
<script>
// Fungsi untuk memperbarui skor per pertanyaan di modal edit
function updateQuestionScore(questionNumber, value) {
    const scoreElement = document.getElementById(`edit_score-${questionNumber}`);
    if (value === 'Y') {
        scoreElement.textContent = '1';
        scoreElement.classList.add('text-success', 'font-weight-bold');
    } else {
        scoreElement.textContent = '0';
        scoreElement.classList.remove('text-success', 'font-weight-bold');
    }
    calculateEditScore();
}

// Fungsi untuk menghitung skor otomatis di modal edit
function calculateEditScore() {
    let totalScore = 0;
    
    // Hitung semua jawaban "Ya"
    for (let i = 1; i <= 29; i++) {
        const selectedValue = document.querySelector(`input[name="q${i}"]:checked`);
        if (selectedValue && selectedValue.value === 'Y') {
            totalScore++;
        }
    }
    
    // Update tampilan skor
    const totalScoreElement = document.getElementById('edit_totalScore');
    const interpretationElement = document.getElementById('scoreInterpretation');
    
    totalScoreElement.textContent = totalScore;
    
    // Update interpretation
    let interpretation = '';
    let interpretationClass = '';
    
    if (totalScore >= 6) {
        interpretation = '<span class="badge badge-danger">RISIKO TINGGI</span> - Skor ≥ 6 menunjukkan risiko tinggi';
        interpretationClass = 'text-danger';
    } else if (totalScore >= 3) {
        interpretation = '<span class="badge badge-warning">RISIKO SEDANG</span> - Skor 3-5 menunjukkan risiko sedang';
        interpretationClass = 'text-warning';
    } else {
        interpretation = '<span class="badge badge-success">RISIKO RENDAH</span> - Skor < 3 menunjukkan risiko rendah';
        interpretationClass = 'text-success';
    }
    
    interpretationElement.innerHTML = interpretation;
    interpretationElement.className = interpretationClass;
}

// Initialize saat halaman dimuat
$(document).ready(function() {
    // Hitung skor awal
    calculateEditScore();
});
</script>
</body>
</html>
