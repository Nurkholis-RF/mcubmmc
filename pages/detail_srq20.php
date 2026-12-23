<?php
// =============================================================================
// DETAIL HASIL SCREENING SRQ-20
// =============================================================================

error_reporting(E_ALL);
ini_set('display_errors', 1);

// Set judul halaman
$page_title = "Detail Screening SRQ-20";

// 1. INISIALISASI & KEAMANAN
// =============================================================================

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Cek login dan role
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

$admin_data = $_SESSION['user'];
$admin_nama = $admin_data['nama'] ?? 'Administrator';

// 2. KONEKSI DATABASE
// =============================================================================

include '../conf/koneksi.php';

// Verify database connection
if ($koneksi->connect_error) {
    die("Database Error: " . $koneksi->connect_error);
}

// Set charset
$koneksi->set_charset("utf8mb4");

// 3. CEK PARAMETER ID
// =============================================================================

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    echo '<div class="alert alert-danger">ID tidak valid</div>';
    exit;
}

$srq_id = (int)$_GET['id'];

// 4. AMBIL DATA DETAIL
// =============================================================================

$data = [];
$error_msg = '';
$sukses_msg = '';

try {
    $query = $koneksi->prepare("
        SELECT 
            s.*,
            p.nm_pasien,
            p.no_ktp,
            p.jk,
            p.tmp_lahir,
            p.tgl_lahir,
            p.umur as umur_pasien,
            p.pekerjaan,
            p.nip,
            p.perusahaan_pasien,
            rm.tanggal as tanggal_registrasi,
            rm.jenis_pembiayaan,
            pr.nama_perusahaan as perusahaan,
            rm.kode_perusahaan,
            d.nama as nama_dokter, 
            d.sip as sip_dokter
        FROM srq20 s 
        JOIN pasien p ON s.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN registrasi_mcu rm ON s.registrasi_mcu_id = rm.id
        LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
        LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
        WHERE s.id = ?
    ");
    
    $query->bind_param("i", $srq_id);
    $query->execute();
    $result = $query->get_result();
    $data = $result->fetch_assoc();

    if (!$data) {
        $error_msg = "Data screening SRQ-20 tidak ditemukan";
    }
    
} catch (Exception $e) {
    $error_msg = "Error: " . $e->getMessage();
}

// Daftar pertanyaan SRQ-20
$questions = [
    "Apakah Anda sering merasa sakit kepala?",
    "Apakah Anda nafsu makannya jelek?",
    "Apakah tidur Anda tidak nyenyak?",
    "Apakah Anda mudah merasa takut?",
    "Apakah Anda merasa cemas, tegang, atau khawatir?",
    "Apakah tangan Anda gemetar?",
    "Apakah Anda mengalami gangguan pencernaan?",
    "Apakah Anda merasa sulit untuk berpikir jernih?",
    "Apakah Anda merasa tidak bahagia?",
    "Apakah Anda lebih sering menangis daripada biasanya?",
    "Apakah Anda merasa sulit menikmati kegiatan sehari-hari Anda?",
    "Apakah Anda mengalami kesulitan dalam mengambil keputusan?",
    "Apakah pekerjaan sehari-hari Anda sering terbengkalai?",
    "Apakah Anda merasa tidak mampu memainkan peran yang berguna dalam hidup Anda?",
    "Apakah Anda kehilangan minat terhadap berbagai hal?",
    "Apakah Anda merasa tidak berharga?",
    "Apakah Anda pernah berpikir untuk mengakhiri hidup Anda?",
    "Apakah Anda merasa lelah sepanjang waktu?",
    "Apakah Anda merasa tidak nyaman pada perut Anda?",
    "Apakah Anda mudah lelah?"
];

// 5. INCLUDE HEADER
// =============================================================================

include 'header.php';
include 'sidebar.php';
?>

<!-- Content Wrapper -->
<div id="content-wrapper" class="d-flex flex-column">
    <!-- Main Content -->
    <div id="content">
        <?php include 'navbar.php'; ?>
        
        <!-- Begin Page Content -->
        <div class="container-fluid">

            <!-- Page Heading -->
            <div class="d-sm-flex align-items-center justify-content-between mb-4">
                <h1 class="h3 mb-0 text-gray-800"><?php echo $page_title; ?></h1>
                <div>
                    <a href="javascript:window.history.back()" class="btn btn-secondary">
                        <i class="fas fa-arrow-left mr-1"></i> Kembali
                    </a>
                </div>
            </div>

            <!-- Notification Container -->
            <?php if ($error_msg): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-circle mr-2"></i> <?= htmlspecialchars($error_msg) ?>
                    <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
            <?php endif; ?>

            <?php if (!$data): ?>
                <div class="alert alert-warning">
                    <i class="fas fa-exclamation-triangle mr-2"></i> Data tidak ditemukan
                </div>
            <?php else: ?>
                <!-- Main Content -->
                <div class="row">
                    <div class="col-lg-12">
                        <div class="card shadow mb-4">
                            <div class="card-header py-3 bg-primary text-white">
                                <h6 class="m-0 font-weight-bold">
                                    <i class="fas fa-clipboard-check mr-2"></i>Detail Hasil Screening SRQ-20
                                </h6>
                            </div>
                            <div class="card-body">
                                <!-- Informasi Pasien -->
                                <div class="card shadow mb-4">
                                    <div class="card-header py-3">
                                        <h6 class="m-0 font-weight-bold text-primary">
                                            <i class="fas fa-user mr-1"></i> Informasi Pasien
                                        </h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-md-6">
                                                <table class="table table-bordered table-sm">
                                                    <tbody>
                                                        <tr>
                                                            <th style="width: 30%; background-color: #f8f9fa;">Nama Pasien</th>
                                                            <td><?= ($data['jenis_kelamin'] == 'Laki-laki' ? 'Tn. ' : ($data['jenis_kelamin'] == 'Perempuan' ? 'Ny. ' : '')) . htmlspecialchars($data['nm_pasien']) ?></td>
                                                        </tr>
                                                        <tr>
                                                            <th style="width: 30%; background-color: #f8f9fa;">No. RM</th>
                                                            <td><?= htmlspecialchars($data['no_rkm_medis']) ?></td>
                                                        </tr>
                                                        <tr>
                                                            <th style="width: 30%; background-color: #f8f9fa;">No. KTP</th>
                                                            <td><?= htmlspecialchars($data['no_ktp'] ?? '-') ?></td>
                                                        </tr>
                                                        <tr>
                                                            <th style="width: 30%; background-color: #f8f9fa;">Umur / JK</th>
                                                            <td><?= htmlspecialchars($data['umur'] ?? $data['umur_pasien']) ?> tahun / <?= htmlspecialchars($data['jenis_kelamin']) ?></td>
                                                        </tr>
                                                        <tr>
                                                            <th style="width: 30%; background-color: #f8f9fa;">Tanggal Lahir</th>
                                                            <td><?= !empty($data['tgl_lahir']) ? date('d-m-Y', strtotime($data['tgl_lahir'])) : '-' ?></td>
                                                        </tr>
                                                    </tbody>
                                                </table>
                                            </div>
                                            <div class="col-md-6">
                                                <table class="table table-bordered table-sm">
                                                    <tbody>
                                                        <tr>
                                                            <th style="width: 30%; background-color: #f8f9fa;">Perusahaan</th>
                                                            <td><?= htmlspecialchars($data['perusahaan'] ?? '-') ?></td>
                                                        </tr>
                                                        <tr>
                                                            <th style="width: 30%; background-color: #f8f9fa;">NIP / Dept</th>
                                                            <td><?= htmlspecialchars($data['nip'] ?? '-') ?></td>
                                                        </tr>
                                                        <tr>
                                                            <th style="width: 30%; background-color: #f8f9fa;">Pekerjaan</th>
                                                            <td><?= htmlspecialchars($data['pekerjaan'] ?? '-') ?></td>
                                                        </tr>
                                                        <tr>
                                                            <th style="width: 30%; background-color: #f8f9fa;">Tanggal Registrasi</th>
                                                            <td><?= !empty($data['tanggal_registrasi']) ? date('d-m-Y', strtotime($data['tanggal_registrasi'])) : '-' ?></td>
                                                        </tr>
                                                        <tr>
                                                            <th style="width: 30%; background-color: #f8f9fa;">Tanggal Screening</th>
                                                            <td><?= date('d-m-Y', strtotime($data['tanggal_screening'])) ?></td>
                                                        </tr>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Hasil Screening -->
                                <div class="card shadow mb-4">
                                    <div class="card-header py-3">
                                        <h6 class="m-0 font-weight-bold text-primary">
                                            <i class="fas fa-clipboard-list mr-1"></i> Hasil Screening SRQ-20
                                        </h6>
                                    </div>
                                    <div class="card-body">
                                        <!-- Total Score -->
                                        <div class="row mb-4">
                                            <div class="col-md-6">
                                                <div class="card border-left-primary shadow h-100 py-2">
                                                    <div class="card-body">
                                                        <div class="row no-gutters align-items-center">
                                                            <div class="col mr-2">
                                                                <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                                                                    Total Skor
                                                                </div>
                                                                <div class="h5 mb-0 font-weight-bold text-gray-800">
                                                                    <?= $data['total_score'] ?> / 20
                                                                </div>
                                                            </div>
                                                            <div class="col-auto">
                                                                <i class="fas fa-chart-bar fa-2x text-gray-300"></i>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="card border-left-<?= $data['kategori_risiko'] == 'Tinggi' ? 'danger' : ($data['kategori_risiko'] == 'Sedang' ? 'warning' : 'success') ?> shadow h-100 py-2">
                                                    <div class="card-body">
                                                        <div class="row no-gutters align-items-center">
                                                            <div class="col mr-2">
                                                                <div class="text-xs font-weight-bold text-<?= $data['kategori_risiko'] == 'Tinggi' ? 'danger' : ($data['kategori_risiko'] == 'Sedang' ? 'warning' : 'success') ?> text-uppercase mb-1">
                                                                    Kategori Risiko
                                                                </div>
                                                                <div class="h5 mb-0 font-weight-bold text-gray-800">
                                                                    <span class="badge badge-<?= $data['kategori_risiko'] == 'Tinggi' ? 'danger' : ($data['kategori_risiko'] == 'Sedang' ? 'warning' : 'success') ?>">
                                                                        <?= htmlspecialchars($data['kategori_risiko']) ?>
                                                                    </span>
                                                                </div>
                                                            </div>
                                                            <div class="col-auto">
                                                                <i class="fas fa-stethoscope fa-2x text-gray-300"></i>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Interpretasi -->
                                        <?php if (!empty($data['interpretasi'])): ?>
                                            <div class="alert alert-<?= $data['kategori_risiko'] == 'Tinggi' ? 'danger' : ($data['kategori_risiko'] == 'Sedang' ? 'warning' : 'info') ?> mb-4">
                                                <h6 class="font-weight-bold mb-2">
                                                    <i class="fas fa-comment-medical mr-2"></i>Interpretasi Hasil
                                                </h6>
                                                <p class="mb-0"><?= htmlspecialchars($data['interpretasi']) ?></p>
                                            </div>
                                        <?php endif; ?>

                                        <!-- Jawaban Pertanyaan -->
                                        <h6 class="font-weight-bold text-info mb-3">
                                            <i class="fas fa-question-circle mr-2"></i>Jawaban Pertanyaan
                                        </h6>
                                        
                                        <!-- Tabel Pertanyaan -->
                                        <div class="table-responsive">
                                            <table class="table table-bordered table-sm">
                                                <thead class="thead-light">
                                                    <tr>
                                                        <th style="width: 5%;" class="text-center">No</th>
                                                        <th style="width: 65%;">Pertanyaan</th>
                                                        <th style="width: 15%;" class="text-center">Jawaban</th>
                                                        <th style="width: 15%;" class="text-center">Nilai</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php for ($i = 1; $i <= 20; $i++): ?>
                                                        <?php 
                                                        $answer = $data["q$i"] ?? 'T';
                                                        $answer_text = $answer === 'Y' ? 'Ya' : 'Tidak';
                                                        $answer_class = $answer === 'Y' ? 'text-danger font-weight-bold' : 'text-success';
                                                        $nilai = $answer === 'Y' ? 1 : 0;
                                                        $nilai_class = $nilai === 1 ? 'text-danger font-weight-bold' : 'text-success';
                                                        ?>
                                                        <tr>
                                                            <td class="text-center"><?= $i ?></td>
                                                            <td><?= htmlspecialchars($questions[$i-1]) ?></td>
                                                            <td class="text-center <?= $answer_class ?>"><?= $answer_text ?></td>
                                                            <td class="text-center <?= $nilai_class ?>"><?= $nilai ?></td>
                                                        </tr>
                                                    <?php endfor; ?>
                                                </tbody>
                                                <tfoot>
                                                    <tr>
                                                        <th colspan="3" class="text-right">Total Skor:</th>
                                                        <th class="text-center"><?= $data['total_score'] ?></th>
                                                    </tr>
                                                </tfoot>
                                            </table>
                                        </div>

                                        <!-- List Jawaban Ya -->
                                        <?php 
                                        $yes_answers = [];
                                        for ($i = 1; $i <= 20; $i++) {
                                            if ($data["q$i"] === 'Y') {
                                                $yes_answers[] = $i;
                                            }
                                        }
                                        ?>
                                        <?php if (!empty($yes_answers)): ?>
                                            <div class="alert alert-info mt-3">
                                                <h6 class="font-weight-bold"><i class="fas fa-list mr-2"></i>Daftar Pertanyaan yang Dijawab "Ya"</h6>
                                                <p class="mb-0">
                                                    SRQ <?= implode(', ', $yes_answers) ?>
                                                    <?php if (!empty($data['yes_list'])): ?>
                                                        <br><small>(Database: <?= htmlspecialchars($data['yes_list']) ?>)</small>
                                                    <?php endif; ?>
                                                </p>
                                            </div>
                                        <?php endif; ?>

                                        <!-- Informasi Dokter -->
                                        <div class="row mt-4">
                                            <div class="col-md-6">
                                                <div class="card border-left-info shadow h-100 py-2">
                                                    <div class="card-body">
                                                        <div class="row no-gutters align-items-center">
                                                            <div class="col mr-2">
                                                                <div class="text-xs font-weight-bold text-info text-uppercase mb-1">
                                                                    Dokter Pemeriksa
                                                                </div>
                                                                <div class="h6 mb-0 font-weight-bold text-gray-800">
                                                                    <?= htmlspecialchars($data['nama_dokter'] ?? '-') ?>
                                                                </div>
                                                                <div class="text-muted small">
                                                                    SIP: <?= htmlspecialchars($data['sip_dokter'] ?? '-') ?>
                                                                </div>
                                                            </div>
                                                            <div class="col-auto">
                                                                <i class="fas fa-user-md fa-2x text-gray-300"></i>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="card border-left-secondary shadow h-100 py-2">
                                                    <div class="card-body">
                                                        <div class="row no-gutters align-items-center">
                                                            <div class="col mr-2">
                                                                <div class="text-xs font-weight-bold text-secondary text-uppercase mb-1">
                                                                    Timestamp
                                                                </div>
                                                                <div class="h6 mb-0 font-weight-bold text-gray-800">
                                                                    Dibuat: <?= date('d-m-Y H:i', strtotime($data['created_at'])) ?>
                                                                </div>
                                                                <div class="text-muted small">
                                                                    Diupdate: <?= !empty($data['updated_at']) && $data['updated_at'] != '0000-00-00 00:00:00' ? date('d-m-Y H:i', strtotime($data['updated_at'])) : '-' ?>
                                                                </div>
                                                            </div>
                                                            <div class="col-auto">
                                                                <i class="fas fa-clock fa-2x text-gray-300"></i>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Keterangan -->
                                        <?php if (!empty($data['keterangan'])): ?>
                                            <div class="mt-4">
                                                <h6 class="font-weight-bold text-info mb-3">
                                                    <i class="fas fa-sticky-note mr-2"></i>Keterangan / Kesimpulan
                                                </h6>
                                                <div class="card">
                                                    <div class="card-body">
                                                        <?= nl2br(htmlspecialchars($data['keterangan'])) ?>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <!-- Action Buttons -->
                                <div class="d-flex justify-content-between mt-4">
                                    <div>
                                        <a href="srq_20.php" class="btn btn-secondary">
                                            <i class="fas fa-arrow-left mr-1"></i> Kembali ke Daftar
                                        </a>
                                        <a href="edit_srq20.php?id=<?= $data['id'] ?>" class="btn btn-warning">
                                            <i class="fas fa-edit mr-1"></i> Edit Data
                                        </a>
                                    </div>
                                    <div>
                                        <?php if (!empty($data['registrasi_mcu_id'])): ?>
                                            <a href="cetak_srq20.php?registrasi_mcu_id=<?= $data['registrasi_mcu_id'] ?>" target="_blank" class="btn btn-success">
                                                <i class="fas fa-print mr-1"></i> Cetak Laporan
                                            </a>
                                        <?php endif; ?>
                                        <?php if ($_SESSION['role'] === 'admin'): ?>
                                            <a href="#" class="btn btn-danger confirm-delete" 
                                               data-id="<?= $data['id'] ?>" 
                                               data-name="<?= htmlspecialchars($data['nm_pasien']) ?>">
                                                <i class="fas fa-trash mr-1"></i> Hapus
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

        </div>
        <!-- /.container-fluid -->

        <?php include 'footer.php'; ?>
    </div>
    <!-- End of Main Content -->
</div>
<!-- End of Content Wrapper -->

<?php
// Tutup koneksi database
$koneksi->close();
?>

<!-- Delete Confirmation Modal -->
<div class="modal fade" id="deleteModal" tabindex="-1" role="dialog" aria-labelledby="deleteModalLabel" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="deleteModalLabel">Konfirmasi Hapus</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <p>Apakah Anda yakin ingin menghapus data screening SRQ-20 untuk pasien <strong id="deletePatientName"></strong>?</p>
                <p class="text-danger"><small>Tindakan ini tidak dapat dibatalkan!</small></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button>
                <a href="#" id="deleteConfirmBtn" class="btn btn-danger">Hapus</a>
            </div>
        </div>
    </div>
</div>

<style>
    .table th {
        background-color: #f8f9fa;
    }
    .table-bordered {
        border: 1px solid #dee2e6;
    }
    .table-bordered th,
    .table-bordered td {
        border: 1px solid #dee2e6;
    }
    .card {
        border: 1px solid #e3e6f0;
    }
    .card-header {
        border-bottom: 1px solid #e3e6f0;
    }
    .alert-info {
        background-color: #d1ecf1;
        border-color: #bee5eb;
        color: #0c5460;
    }
    .alert-danger {
        background-color: #f8d7da;
        border-color: #f5c6cb;
        color: #721c24;
    }
    .alert-warning {
        background-color: #fff3cd;
        border-color: #ffeaa7;
        color: #856404;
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

<script>
$(document).ready(function() {
    // Delete button handler with modal confirmation
    $(document).on('click', '.confirm-delete', function(e) {
        e.preventDefault();
        
        var patientName = $(this).data('name');
        var recordId = $(this).data('id');
        
        // Set data untuk modal
        $('#deletePatientName').text(patientName);
        $('#deleteConfirmBtn').attr('href', 'srq_20.php?delete_id=' + recordId);
        
        // Tampilkan modal
        $('#deleteModal').modal('show');
    });

    // Auto close alerts after 5 seconds
    setTimeout(function() {
        $('.alert').alert('close');
    }, 5000);
});
</script>
</body>
</html>
