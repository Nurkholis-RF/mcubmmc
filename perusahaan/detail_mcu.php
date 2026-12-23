<?php
// 1. INITIALIZATION AND SECURITY
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();

// Validate session
if (!isset($_SESSION['user'])) {
    header("Location: ../login.php");
    exit;
}

// Validate role
if ($_SESSION['role'] !== 'perusahaan') {
    header("Location: /unauthorized.php");
    exit;
}

// 2. DATABASE CONNECTION
require_once '../conf/koneksi.php';

// 3. GET AND VALIDATE ID FROM URL
if (!isset($_GET['id']) || empty($_GET['id'])) {
    $_SESSION['error'] = "ID Pemeriksaan tidak ditemukan.";
    header("Location: dashboard_perusahaan.php");
    exit;
}

 $registrasi_id = $_GET['id'];

if (!is_numeric($registrasi_id)) {
    $_SESSION['error'] = "ID Pemeriksaan tidak valid.";
    header("Location: dashboard_perusahaan.php");
    exit;
}

// 4. GET COMPANY DATA FROM SESSION
 $company_id = $_SESSION['company_id'] ?? 'P001';
 $company_name = $_SESSION['company_name'] ?? 'Perusahaan';

// 5. FETCH DATA Pemeriksaan
// PERBAIKAN: Sesuaikan nama kolom dengan struktur database yang diberikan
 $query = "SELECT 
            rm.id, rm.no_rkm_medis, rm.tanggal, rm.kode_perusahaan,
            p.nm_pasien, p.jk, p.alamat, p.no_tlp,
            pk.nama_paket,
            CASE WHEN res.id IS NOT NULL THEN 'Selesai' ELSE 'Dalam Proses' END as status
          FROM registrasi_mcu rm
          JOIN pasien p ON rm.no_rkm_medis = p.no_rkm_medis
          LEFT JOIN paket pk ON rm.paket_id = pk.id
          LEFT JOIN resume_medis res ON rm.id = res.registrasi_mcu_id
          WHERE rm.id = ? AND rm.kode_perusahaan = ?";

 $stmt = $koneksi->prepare($query);
if ($stmt === false) {
    die("Error preparing main query: " . htmlspecialchars($koneksi->error));
}

 $stmt->bind_param("is", $registrasi_id, $company_id);
 $stmt->execute();
 $result = $stmt->get_result();

if ($result->num_rows === 0) {
    $_SESSION['error'] = "Data pemeriksaan tidak ditemukan atau Anda tidak memiliki akses.";
    header("Location: dashboard_perusahaan.php");
    exit;
}

 $mcu_data = $result->fetch_assoc();
 $stmt->close();

// 6. FETCH DATA Hasil Pemeriksaan (Resume Medis)
 $resume_data = null;
// PERBAIKAN: Sesuaikan nama kolom dengan struktur database
 $resume_query = "SELECT 
                   res.kesimpulan, res.anjuran, d.nama as dokter_pemeriksa, 
                   res.created_at as tanggal_pemeriksaan
                 FROM resume_medis res
                 LEFT JOIN dokter d ON res.dokter_nik = d.nik
                 WHERE res.registrasi_mcu_id = ?";

 $stmt_resume = $koneksi->prepare($resume_query);
if ($stmt_resume === false) {
    die("Error preparing resume query: " . htmlspecialchars($koneksi->error));
}

 $stmt_resume->bind_param("i", $registrasi_id);
 $stmt_resume->execute();
 $resume_result = $stmt_resume->get_result();

if ($resume_result->num_rows > 0) {
    $resume_data = $resume_result->fetch_assoc();
}
 $stmt_resume->close();

// 7. HTML TEMPLATE INCLUDES
require_once 'header_perusahaan.php';
require_once 'sidebar_perusahaan.php';
require_once 'navbar_perusahaan.php';
?>

<!-- Begin Page Content -->
<div class="container-fluid">

    <!-- Page Heading -->
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">Detail Pemeriksaan MCU</h1>
        <a href="dashboard_perusahaan.php" class="btn btn-secondary btn-sm">
            <i class="fas fa-arrow-left fa-sm"></i> Kembali ke Dashboard
        </a>
    </div>

    <!-- Data Pasien Section -->
    <div class="row">
        <div class="col-lg-6 mb-4">
            <div class="card shadow">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Data Pasien</h6>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-borderless">
                            <tr>
                                <td width="30%"><strong>Nama Lengkap</strong></td>
                                <td width="5%">:</td>
                                <td><?= htmlspecialchars($mcu_data['nm_pasien']) ?></td>
                            </tr>
                            <tr>
                                <td><strong>No. Rekam Medis</strong></td>
                                <td>:</td>
                                <td><?= htmlspecialchars($mcu_data['no_rkm_medis']) ?></td>
                            </tr>
                            <tr>
                                <td><strong>Jenis Kelamin</strong></td>
                                <td>:</td>
                                <td><?= ($mcu_data['jk'] == 'L') ? 'Laki-laki' : 'Perempuan' ?></td>
                            </tr>
                            <tr>
                                <td><strong>Alamat</strong></td>
                                <td>:</td>
                                <td><?= htmlspecialchars($mcu_data['alamat']) ?></td>
                            </tr>
                            <tr>
                                <td><strong>No. Telepon</strong></td>
                                <td>:</td>
                                <td><?= htmlspecialchars($mcu_data['no_tlp']) ?></td>
                            </tr>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Data Pemeriksaan Section -->
        <div class="col-lg-6 mb-4">
            <div class="card shadow">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Data Pemeriksaan</h6>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-borderless">
                            <tr>
                                <td width="30%"><strong>Tanggal Registrasi</strong></td>
                                <td width="5%">:</td>
                                <td><?= date('d F Y', strtotime($mcu_data['tanggal'])) ?></td>
                            </tr>
                            <tr>
                                <td><strong>Paket MCU</strong></td>
                                <td>:</td>
                                <td><?= htmlspecialchars($mcu_data['nama_paket'] ?: 'Pemeriksaan MCU') ?></td>
                            </tr>
                            <tr>
                                <td><strong>Status Pemeriksaan</strong></td>
                                <td>:</td>
                                <td>
                                    <?php
                                    $badge_class = ($mcu_data['status'] == 'Selesai') ? 'badge-success' : 'badge-warning';
                                    ?>
                                    <span class="badge <?= $badge_class ?>">
                                        <?= htmlspecialchars($mcu_data['status']) ?>
                                    </span>
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Hasil Pemeriksaan Section -->
    <div class="row">
        <div class="col-lg-12 mb-4">
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Hasil Pemeriksaan (Resume Medis)</h6>
                </div>
                <div class="card-body">
                    <?php if ($resume_data): ?>
                        <div class="table-responsive">
                            <table class="table table-borderless">
                                <tr>
                                    <td width="20%"><strong>Tanggal Pemeriksaan</strong></td>
                                    <td width="2%">:</td>
                                    <td><?= date('d F Y', strtotime($resume_data['tanggal_pemeriksaan'])) ?></td>
                                </tr>
                                <tr>
                                    <td><strong>Dokter Pemeriksa</strong></td>
                                    <td>:</td>
                                    <td><?= htmlspecialchars($resume_data['dokter_pemeriksa']) ?></td>
                                </tr>
                                <tr>
                                    <td valign="top"><strong>Kesimpulan</strong></td>
                                    <td valign="top">:</td>
                                    <td><?= nl2br(htmlspecialchars($resume_data['kesimpulan'])) ?></td>
                                </tr>
                                <tr>
                                    <td valign="top"><strong>Anjuran</strong></td>
                                    <td valign="top">:</td>
                                    <td><?= nl2br(htmlspecialchars($resume_data['anjuran'])) ?></td>
                                </tr>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="alert alert-warning" role="alert">
                            <i class="fas fa-exclamation-triangle"></i> 
                            Hasil pemeriksaan belum tersedia. Pemeriksaan masih dalam proses.
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

</div>
<!-- /.container-fluid -->

<?php require_once 'footer_perusahaan.php'; ?>
