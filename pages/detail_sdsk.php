<?php
// =============================================================================
// WAJIB: SET JUDUL HALAMAN SEBELUM INCLUDE HEADER
// =============================================================================
$page_title = "Detail Survei Diagnosis Stres Kerja";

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
$error_msg = '';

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

// Get SDSK data
$data = null;

try {
    // Get main result data
    $stmt = $koneksi->prepare("
        SELECT s.*, p.nm_pasien, p.no_ktp, p.umur as umur_pasien, p.jk as jk_pasien,
               p.tgl_lahir, p.alamat, p.no_tlp,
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
    $data = $result->fetch_assoc();
    $stmt->close();

    if (!$data) {
        $_SESSION['error'] = 'Data survei diagnosis stres kerja tidak ditemukan';
        header("Location: sdsk.php");
        exit;
    }

} catch (Exception $e) {
    $error_msg = 'Error loading data: ' . $e->getMessage();
    error_log("Error in detail_sdsk.php: " . $e->getMessage());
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

// Function to determine category
function kategori($skor) {
    if ($skor <= 9) return "Ringan";
    elseif ($skor <= 24) return "Sedang";
    else return "Berat";
}

// =============================================================================
// 5. INCLUDE KOMPONEN LAYOUT DENGAN STRUKTUR YANG BENAR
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
            <?php if ($error_msg): ?>
                <div class="notification-container">
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <i class="fas fa-exclamation-circle mr-2"></i> <?= htmlspecialchars($error_msg) ?>
                        <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Main Content -->
            <div class="row">
                <div class="col-lg-12">
                    <div class="card shadow mb-4">
                        <div class="card-header py-3 bg-primary text-white d-flex justify-content-between align-items-center">
                            <h6 class="m-0 font-weight-bold">
                                <i class="fas fa-file-medical-alt mr-2"></i>Detail Hasil Survei Diagnosis Stres Kerja
                            </h6>
                            <div>
                                <a href="cetak_sdsk.php?registrasi_mcu_id=<?= $data['registrasi_mcu_id'] ?>" 
                                   target="_blank" class="btn btn-sm btn-success">
                                    <i class="fas fa-print mr-1"></i> Cetak
                                </a>
                            </div>
                        </div>
                        <div class="card-body">
                            <!-- Info Pasien -->
                            <div class="row mb-4">
                                <div class="col-md-12">
                                    <h5 class="font-weight-bold text-primary mb-3">
                                        <i class="fas fa-user mr-2"></i>Informasi Pasien
                                    </h5>
                                    <div class="row">
                                        <div class="col-md-3 mb-2">
                                            <strong>No. Rekam Medis:</strong><br>
                                            <?= htmlspecialchars($data['no_rkm_medis']) ?>
                                        </div>
                                        <div class="col-md-3 mb-2">
                                            <strong>Nama Pasien:</strong><br>
                                            <?= htmlspecialchars($data['nm_pasien']) ?>
                                        </div>
                                        <div class="col-md-3 mb-2">
                                            <strong>Umur:</strong><br>
                                            <?= htmlspecialchars($data['umur'] ?? $data['umur_pasien']) ?> tahun
                                        </div>
                                        <div class="col-md-3 mb-2">
                                            <strong>Jenis Kelamin:</strong><br>
                                            <?= htmlspecialchars($data['jenis_kelamin'] ?? $data['jk_pasien']) ?>
                                        </div>
                                    </div>
                                    <div class="row mt-2">
                                        <div class="col-md-3 mb-2">
                                            <strong>Perusahaan:</strong><br>
                                            <?= htmlspecialchars($data['perusahaan'] ?? '-') ?>
                                        </div>
                                        <div class="col-md-3 mb-2">
                                            <strong>Tanggal Lahir:</strong><br>
                                            <?= !empty($data['tgl_lahir']) ? date('d-m-Y', strtotime($data['tgl_lahir'])) : '-' ?>
                                        </div>
                                        <div class="col-md-3 mb-2">
                                            <strong>Tanggal Survei:</strong><br>
                                            <?= date('d-m-Y', strtotime($data['tanggal_survei'])) ?>
                                        </div>
                                        <div class="col-md-3 mb-2">
                                            <strong>Dokter Pemeriksa:</strong><br>
                                            <?= htmlspecialchars($data['nama_dokter'] ?? '-') ?> 
                                            <?= isset($data['sip']) ? '(' . htmlspecialchars($data['sip']) . ')' : '' ?>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Ringkasan Hasil -->
                            <div class="row mb-4">
                                <div class="col-md-12">
                                    <h5 class="font-weight-bold text-primary mb-3">
                                        <i class="fas fa-chart-bar mr-2"></i>Ringkasan Hasil
                                    </h5>
                                    <div class="table-responsive">
                                        <table class="table table-bordered">
                                            <thead class="thead-light">
                                                <tr>
                                                    <th>Kategori Stres Kerja</th>
                                                    <th class="text-center">Pertanyaan</th>
                                                    <th class="text-center">Total Skor</th>
                                                    <th class="text-center">Kategori</th>
                                                    <th class="text-center">Interpretasi</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr>
                                                    <td>Ketaksaan Peran (TP)</td>
                                                    <td class="text-center">1, 7, 13, 19, 25</td>
                                                    <td class="text-center font-weight-bold"><?= $data['skor_TP'] ?></td>
                                                    <td class="text-center">
                                                        <?php $kategori_TP = kategori($data['skor_TP']); ?>
                                                        <span class="badge <?= $kategori_TP == 'Ringan' ? 'badge-success' : ($kategori_TP == 'Sedang' ? 'badge-warning' : 'badge-danger') ?>">
                                                            <?= $kategori_TP ?>
                                                        </span>
                                                    </td>
                                                    <td class="text-center">Derajat stress <?= strtolower($kategori_TP) ?></td>
                                                </tr>
                                                <tr>
                                                    <td>Konflik Peran (KP)</td>
                                                    <td class="text-center">2, 8, 14, 20, 26</td>
                                                    <td class="text-center font-weight-bold"><?= $data['skor_KP'] ?></td>
                                                    <td class="text-center">
                                                        <?php $kategori_KP = kategori($data['skor_KP']); ?>
                                                        <span class="badge <?= $kategori_KP == 'Ringan' ? 'badge-success' : ($kategori_KP == 'Sedang' ? 'badge-warning' : 'badge-danger') ?>">
                                                            <?= $kategori_KP ?>
                                                        </span>
                                                    </td>
                                                    <td class="text-center">Derajat stress <?= strtolower($kategori_KP) ?></td>
                                                </tr>
                                                <tr>
                                                    <td>Beban Berlebihan Kuantitatif (BBKuan)</td>
                                                    <td class="text-center">3, 9, 15, 21, 27</td>
                                                    <td class="text-center font-weight-bold"><?= $data['skor_BBKuan'] ?></td>
                                                    <td class="text-center">
                                                        <?php $kategori_BBKuan = kategori($data['skor_BBKuan']); ?>
                                                        <span class="badge <?= $kategori_BBKuan == 'Ringan' ? 'badge-success' : ($kategori_BBKuan == 'Sedang' ? 'badge-warning' : 'badge-danger') ?>">
                                                            <?= $kategori_BBKuan ?>
                                                        </span>
                                                    </td>
                                                    <td class="text-center">Derajat stress <?= strtolower($kategori_BBKuan) ?></td>
                                                </tr>
                                                <tr>
                                                    <td>Beban Berlebihan Kualitatif (BBKual)</td>
                                                    <td class="text-center">4, 10, 16, 22, 28</td>
                                                    <td class="text-center font-weight-bold"><?= $data['skor_BBKual'] ?></td>
                                                    <td class="text-center">
                                                        <?php $kategori_BBKual = kategori($data['skor_BBKual']); ?>
                                                        <span class="badge <?= $kategori_BBKual == 'Ringan' ? 'badge-success' : ($kategori_BBKual == 'Sedang' ? 'badge-warning' : 'badge-danger') ?>">
                                                            <?= $kategori_BBKual ?>
                                                        </span>
                                                    </td>
                                                    <td class="text-center">Derajat stress <?= strtolower($kategori_BBKual) ?></td>
                                                </tr>
                                                <tr>
                                                    <td>Pengembangan Karir (PK)</td>
                                                    <td class="text-center">5, 11, 17, 23, 29</td>
                                                    <td class="text-center font-weight-bold"><?= $data['skor_PK'] ?></td>
                                                    <td class="text-center">
                                                        <?php $kategori_PK = kategori($data['skor_PK']); ?>
                                                        <span class="badge <?= $kategori_PK == 'Ringan' ? 'badge-success' : ($kategori_PK == 'Sedang' ? 'badge-warning' : 'badge-danger') ?>">
                                                            <?= $kategori_PK ?>
                                                        </span>
                                                    </td>
                                                    <td class="text-center">Derajat stress <?= strtolower($kategori_PK) ?></td>
                                                </tr>
                                                <tr>
                                                    <td>Tanggung jawab terhadap orang lain (TJO)</td>
                                                    <td class="text-center">6, 12, 18, 24, 30</td>
                                                    <td class="text-center font-weight-bold"><?= $data['skor_TJO'] ?></td>
                                                    <td class="text-center">
                                                        <?php $kategori_TJO = kategori($data['skor_TJO']); ?>
                                                        <span class="badge <?= $kategori_TJO == 'Ringan' ? 'badge-success' : ($kategori_TJO == 'Sedang' ? 'badge-warning' : 'badge-danger') ?>">
                                                            <?= $kategori_TJO ?>
                                                        </span>
                                                    </td>
                                                    <td class="text-center">Derajat stress <?= strtolower($kategori_TJO) ?></td>
                                                </tr>
                                                <tr class="table-active">
                                                    <td colspan="2" class="text-right font-weight-bold">TOTAL SKOR:</td>
                                                    <td class="text-center font-weight-bold text-primary" style="font-size: 1.2em;">
                                                        <?= $data['total_score'] ?>
                                                    </td>
                                                    <td colspan="2" class="text-center">
                                                        <span class="font-weight-bold text-primary">
                                                            Skala 30-210 (30 pertanyaan x skor 1-7)
                                                        </span>
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>

                            <!-- Detail Jawaban -->
                            <div class="row mb-4">
                                <div class="col-md-12">
                                    <h5 class="font-weight-bold text-primary mb-3">
                                        <i class="fas fa-list-alt mr-2"></i>Detail Jawaban Pertanyaan
                                    </h5>
                                    <div class="table-responsive">
                                        <table class="table table-bordered table-hover">
                                            <thead class="thead-light">
                                                <tr>
                                                    <th width="5%" class="text-center">No</th>
                                                    <th width="65%">Pertanyaan</th>
                                                    <th width="10%" class="text-center">Skor</th>
                                                    <th width="20%" class="text-center">Kategori</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php 
                                                $categories = [
                                                    1 => 'TP', 2 => 'KP', 3 => 'BBKuan', 4 => 'BBKual', 
                                                    5 => 'PK', 6 => 'TJO', 7 => 'TP', 8 => 'KP', 9 => 'BBKuan', 
                                                    10 => 'BBKual', 11 => 'PK', 12 => 'TJO', 13 => 'TP', 
                                                    14 => 'KP', 15 => 'BBKuan', 16 => 'BBKual', 17 => 'PK', 
                                                    18 => 'TJO', 19 => 'TP', 20 => 'KP', 21 => 'BBKuan', 
                                                    22 => 'BBKual', 23 => 'PK', 24 => 'TJO', 25 => 'TP', 
                                                    26 => 'KP', 27 => 'BBKuan', 28 => 'BBKual', 29 => 'PK', 
                                                    30 => 'TJO'
                                                ];
                                                
                                                $category_names = [
                                                    'TP' => 'Ketaksaan Peran',
                                                    'KP' => 'Konflik Peran',
                                                    'BBKuan' => 'Beban Berlebihan Kuantitatif',
                                                    'BBKual' => 'Beban Berlebihan Kualitatif',
                                                    'PK' => 'Pengembangan Karir',
                                                    'TJO' => 'Tanggung jawab terhadap orang lain'
                                                ];
                                                
                                                for ($i = 1; $i <= 30; $i++): 
                                                    $score = $data["q$i"] ?? 1;
                                                    $category = $categories[$i];
                                                    $category_name = $category_names[$category];
                                                    
                                                    // Determine score color
                                                    $score_class = '';
                                                    if ($score <= 2) $score_class = 'success';
                                                    elseif ($score <= 4) $score_class = 'warning';
                                                    else $score_class = 'danger';
                                                ?>
                                                <tr>
                                                    <td class="text-center"><?= $i ?></td>
                                                    <td><?= htmlspecialchars($questions[$i]) ?></td>
                                                    <td class="text-center">
                                                        <span class="badge badge-<?= $score_class ?>">
                                                            <?= $score ?>
                                                        </span>
                                                    </td>
                                                    <td class="text-center">
                                                        <span class="badge badge-info">
                                                            <?= $category ?> (<?= $category_name ?>)
                                                        </span>
                                                    </td>
                                                </tr>
                                                <?php endfor; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>

                            <!-- Interpretasi & Rekomendasi -->
                            <div class="row">
                                <div class="col-md-12">
                                    <h5 class="font-weight-bold text-primary mb-3">
                                        <i class="fas fa-comment-medical mr-2"></i>Interpretasi & Rekomendasi
                                    </h5>
                                    <div class="alert alert-info">
                                        <h6><i class="fas fa-info-circle mr-2"></i>Pedoman Interpretasi Skor:</h6>
                                        <ul class="mb-0">
                                            <li><strong>Skor 1-2:</strong> Jarang mengalami situasi tersebut</li>
                                            <li><strong>Skor 3-4:</strong> Kadang-kadang mengalami situasi tersebut</li>
                                            <li><strong>Skor 5-7:</strong> Sering hingga selalu mengalami situasi tersebut</li>
                                        </ul>
                                    </div>
                                    <div class="alert <?= $data['total_score'] <= 105 ? 'alert-success' : ($data['total_score'] <= 150 ? 'alert-warning' : 'alert-danger') ?>">
                                        <h6><i class="fas fa-exclamation-triangle mr-2"></i>Hasil Keseluruhan:</h6>
                                        <p class="mb-0">
                                            <strong>Total Skor: <?= $data['total_score'] ?></strong> dari 210<br>
                                            <?php if ($data['total_score'] <= 105): ?>
                                                Hasil menunjukkan tingkat stress kerja yang <strong>rendah</strong>. Pasien dapat melanjutkan aktivitas kerja dengan monitoring rutin.
                                            <?php elseif ($data['total_score'] <= 150): ?>
                                                Hasil menunjukkan tingkat stress kerja yang <strong>sedang</strong>. Disarankan konsultasi dengan psikolog/psikiater dan evaluasi lingkungan kerja.
                                            <?php else: ?>
                                                Hasil menunjukkan tingkat stress kerja yang <strong>tinggi</strong>. Diperlukan intervensi segera, konsultasi dengan spesialis, dan penyesuaian lingkungan kerja.
                                            <?php endif; ?>
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <!-- Tombol Aksi -->
                            <div class="row mt-4">
                                <div class="col-md-12 text-right">
                                    <a href="sdsk.php" class="btn btn-secondary">
                                        <i class="fas fa-arrow-left mr-1"></i> Kembali ke Daftar
                                    </a>
                                    <a href="edit_sdsk.php?id=<?= $id ?>" class="btn btn-warning">
                                        <i class="fas fa-edit mr-1"></i> Edit Data
                                    </a>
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
.card-header {
    background-color: #4e73df !important;
}
.table th {
    background-color: #f8f9fa;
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
.badge-info {
    background-color: #17a2b8;
}
.table-hover tbody tr:hover {
    background-color: rgba(78, 115, 223, 0.05);
}
.alert-success {
    background-color: #d4edda;
    border-color: #c3e6cb;
    color: #155724;
}
.alert-warning {
    background-color: #fff3cd;
    border-color: #ffeaa7;
    color: #856404;
}
.alert-danger {
    background-color: #f8d7da;
    border-color: #f5c6cb;
    color: #721c24;
}
.alert-info {
    background-color: #d1ecf1;
    border-color: #bee5eb;
    color: #0c5460;
}
.text-primary {
    color: #4e73df !important;
}
.font-weight-bold {
    font-weight: 600 !important;
}
.table-active {
    background-color: rgba(78, 115, 223, 0.1) !important;
}
</style>

<!-- JavaScript Libraries -->
<script src="../assets/sb-admin-2/vendor/jquery/jquery.min.js"></script>
<script src="../assets/sb-admin-2/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="../assets/sb-admin-2/js/sb-admin-2.min.js"></script>

<!-- Custom JavaScript -->
<script>
$(document).ready(function() {
    // Print functionality
    $('.btn-print').click(function() {
        window.print();
    });
    
    // Copy to clipboard functionality for sharing
    $('.btn-share').click(function() {
        const url = window.location.href;
        navigator.clipboard.writeText(url).then(() => {
            alert('URL berhasil disalin ke clipboard!');
        });
    });
});
</script>
</body>
</html>
