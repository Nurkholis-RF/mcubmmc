<?php
// =============================================================================
// EDIT PEMERIKSAAN MATA - SISTEM MCU
// =============================================================================
$page_title = "Edit Pemeriksaan Mata";

// 1. INISIALISASI & KEAMANAN
// =============================================================================
error_reporting(E_ALL);
ini_set('display_errors', 1);

ini_set('session.cookie_httponly', 1);
ini_set('session.use_only_cookies', 1);

session_start();

if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

$admin_data = $_SESSION['user'];
$admin_nama = $admin_data['nama'] ?? 'Administrator';
$notif = '';

// =============================================================================
// 2. KONEKSI DATABASE
// =============================================================================
include '../conf/koneksi.php';

if ($koneksi->connect_error) {
    die("Database Error: " . $koneksi->connect_error);
}

$koneksi->set_charset("utf8mb4");

// =============================================================================
// 3. FUNGSI PEMBANTU
// =============================================================================
function generateSelectOptions($name, $options, $selected = '', $defaultText = '- Pilih -') {
    $html = '<select name="'.$name.'" id="'.$name.'" class="form-control">';
    $html .= '<option value="">'.$defaultText.'</option>';
    
    foreach ($options as $value => $text) {
        $isSelected = ($value == $selected) ? 'selected' : '';
        $html .= '<option value="'.$value.'" '.$isSelected.'>'.$text.'</option>';
    }
    
    $html .= '</select>';
    return $html;
}

function getDokterList($koneksi) {
    $dokter_list = [];
    $query = "SELECT nik, nama, sip FROM dokter ORDER BY nama";
    $result = $koneksi->query($query);
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $dokter_list[] = $row;
        }
    }
    return $dokter_list;
}

// =============================================================================
// 4. CEK ID EDIT
// =============================================================================
$edit_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($edit_id === 0) {
    $_SESSION['error'] = 'ID pemeriksaan tidak ditemukan';
    header("Location: pemeriksaan_mata.php?tab=hasil");
    exit;
}

// =============================================================================
// 5. AMBIL DATA PEMERIKSAAN YANG AKAN DIEDIT
// =============================================================================
$query_edit = "
    SELECT 
        pm.*,
        p.nm_pasien,
        p.tgl_lahir,
        p.jk,
        r.id as registrasi_id,
        r.tanggal as tanggal_daftar,
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
    FROM pemeriksaan_mata pm
    JOIN pasien p ON pm.no_rkm_medis = p.no_rkm_medis
    JOIN registrasi_mcu r ON pm.registrasi_mcu_id = r.id
    LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
    WHERE pm.id = ?
";

$stmt = $koneksi->prepare($query_edit);
$stmt->bind_param("i", $edit_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $_SESSION['error'] = 'Data pemeriksaan tidak ditemukan';
    header("Location: pemeriksaan_mata.php?tab=hasil");
    exit;
}

$data_edit = $result->fetch_assoc();
$stmt->close();

// =============================================================================
// 6. PROSES UPDATE DATA
// =============================================================================
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update'])) {
    try {
        error_log("=== START UPDATE PEMERIKSAAN MATA ID: $edit_id ===");
        error_log("POST Data: " . print_r($_POST, true));
        
        // Validasi input wajib
        if (empty($_POST['dokter_id'])) {
            throw new Exception("Pilih dokter pemeriksa");
        }
        
        if (empty($_POST['nomor_surat'])) {
            throw new Exception("Nomor surat harus diisi");
        }
        
        // Ambil data dari POST
        $dokter_id = trim($_POST['dokter_id']);
        $tanggal_periksa = $_POST['tanggal_periksa'] ?? date('Y-m-d');
        $tajam_penglihatan_kanan = $_POST['tajam_penglihatan_kanan'] ?? '';
        $tajam_penglihatan_kiri = $_POST['tajam_penglihatan_kiri'] ?? '';
        $koreksi_kanan = $_POST['koreksi_kanan'] ?? '';
        $koreksi_kiri = $_POST['koreksi_kiri'] ?? '';
        $persepsi_warna = $_POST['persepsi_warna'] ?? '';
        $lapang_pandang_kanan = $_POST['lapang_pandang_kanan'] ?? '';
        $lapang_pandang_kiri = $_POST['lapang_pandang_kiri'] ?? '';
        $penglihatan_stereoskopik = $_POST['penglihatan_stereoskopik'] ?? '';
        $kelainan_mata_kanan = $_POST['kelainan_mata_kanan'] ?? '';
        $kelainan_mata_kiri = $_POST['kelainan_mata_kiri'] ?? '';
        $kesimpulan = $_POST['kesimpulan'] ?? '';
        $keperluan = $_POST['keperluan'] ?? '';
        $nomor_surat = trim($_POST['nomor_surat']);
        $tanggal_surat = $_POST['tanggal_surat'] ?? date('Y-m-d');

        error_log("Data setelah dibersihkan:");
        error_log("dokter_id: $dokter_id");
        error_log("nomor_surat: $nomor_surat");

        // Cek duplicate nomor surat (kecuali data sendiri)
        $check_surat = $koneksi->prepare("SELECT id FROM pemeriksaan_mata WHERE nomor_surat = ? AND id != ?");
        $check_surat->bind_param("si", $nomor_surat, $edit_id);
        $check_surat->execute();
        $result_surat = $check_surat->get_result();
        if ($result_surat->num_rows > 0) {
            throw new Exception("Nomor surat '$nomor_surat' sudah digunakan oleh data lain");
        }
        $check_surat->close();

        // UPDATE data
        $sql = "UPDATE pemeriksaan_mata SET
            dokter_id = ?,
            tanggal_periksa = ?,
            tajam_penglihatan_kanan = ?,
            tajam_penglihatan_kiri = ?,
            koreksi_kanan = ?,
            koreksi_kiri = ?,
            persepsi_warna = ?,
            lapang_pandang_kanan = ?,
            lapang_pandang_kiri = ?,
            penglihatan_stereoskopik = ?,
            kelainan_mata_kanan = ?,
            kelainan_mata_kiri = ?,
            kesimpulan = ?,
            keperluan = ?,
            nomor_surat = ?,
            tanggal_surat = ?
        WHERE id = ?";

        $stmt = $koneksi->prepare($sql);
        
        if (!$stmt) {
            error_log("Prepare error: " . $koneksi->error);
            throw new Exception("Prepare statement failed: " . $koneksi->error);
        }

        // Binding dengan tipe data yang benar
        $stmt->bind_param(
            "ssssssssssssssssi", // 17 parameter: s=string, i=integer
            $dokter_id,               // s
            $tanggal_periksa,         // s
            $tajam_penglihatan_kanan, // s
            $tajam_penglihatan_kiri,  // s
            $koreksi_kanan,           // s
            $koreksi_kiri,            // s
            $persepsi_warna,          // s
            $lapang_pandang_kanan,    // s
            $lapang_pandang_kiri,     // s
            $penglihatan_stereoskopik, // s
            $kelainan_mata_kanan,      // s
            $kelainan_mata_kiri,       // s
            $kesimpulan,               // s
            $keperluan,                // s
            $nomor_surat,              // s
            $tanggal_surat,            // s
            $edit_id                   // i
        );

        error_log("Execute update query...");
        
        if ($stmt->execute()) {
            error_log("SUCCESS! Updated ID: $edit_id");
            $_SESSION['sukses'] = 'Data pemeriksaan mata berhasil diperbarui. Nomor Surat: ' . $nomor_surat;
        } else {
            error_log("Execute error: " . $stmt->error);
            throw new Exception("Error: " . $stmt->error);
        }
        
        $stmt->close();
        
        header("Location: pemeriksaan_mata.php?tab=hasil");
        exit;

    } catch (Exception $e) {
        error_log("EXCEPTION: " . $e->getMessage());
        $_SESSION['error'] = $e->getMessage();
        header("Location: edit_pemeriksaan_mata.php?id=" . $edit_id);
        exit;
    }
}

// =============================================================================
// 7. TAMPILKAN NOTIFIKASI
// =============================================================================
if (isset($_SESSION['sukses'])) {
    $notif = '<div class="alert alert-success alert-dismissible fade show">
                <strong><i class="fas fa-check-circle mr-2"></i>Berhasil!</strong> ' . htmlspecialchars($_SESSION['sukses']) . '
                <button type="button" class="close" data-dismiss="alert">&times;</button>
            </div>';
    unset($_SESSION['sukses']);
}

if (isset($_SESSION['error'])) {
    $notif = '<div class="alert alert-danger alert-dismissible fade show">
                <strong><i class="fas fa-exclamation-triangle mr-2"></i>Gagal!</strong> ' . htmlspecialchars($_SESSION['error']) . '
                <button type="button" class="close" data-dismiss="alert">&times;</button>
            </div>';
    unset($_SESSION['error']);
}

// =============================================================================
// 8. AMBIL DATA DOKTER
// =============================================================================
$dokter_list = getDokterList($koneksi);

// =============================================================================
// 9. INCLUDE HEADER
// =============================================================================
include 'header.php';
include 'sidebar.php';
?>

<div id="content-wrapper" class="d-flex flex-column">
    <div id="content">
        <?php include 'navbar.php'; ?>
        
        <div class="container-fluid">
            <div class="d-sm-flex align-items-center justify-content-between mb-4">
                <h1 class="h3 mb-0 text-gray-800"><i class="fas fa-edit mr-2"></i>Edit Pemeriksaan Mata</h1>
                <div>
                    <a href="pemeriksaan_mata.php?tab=hasil" class="btn btn-secondary">
                        <i class="fas fa-arrow-left mr-2"></i>Kembali
                    </a>
                </div>
            </div>

            <?= $notif ?>

            <!-- FORM EDIT PEMERIKSAAN MATA -->
            <div class="card shadow mb-4">
                <div class="card-header bg-warning text-dark">
                    <h6 class="m-0 font-weight-bold">
                        <i class="fas fa-edit mr-2"></i>
                        Form Edit Pemeriksaan Mata - <?= htmlspecialchars($data_edit['nm_pasien']) ?> (<?= $data_edit['no_rkm_medis'] ?>)
                    </h6>
                </div>
                <div class="card-body">
                    <form method="post" id="formEditPemeriksaan">
                        <!-- Informasi Pasien (Readonly) -->
                        <div class="card shadow-sm mb-3 bg-light">
                            <div class="card-header">
                                <h6 class="m-0 font-weight-bold">Informasi Pasien</h6>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label>No. Rekam Medis</label>
                                            <input type="text" class="form-control" value="<?= $data_edit['no_rkm_medis'] ?>" readonly>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label>Nama Pasien</label>
                                            <input type="text" class="form-control" value="<?= htmlspecialchars($data_edit['nm_pasien']) ?>" readonly>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label>Tanggal Lahir</label>
                                            <input type="text" class="form-control" value="<?= date('d-m-Y', strtotime($data_edit['tgl_lahir'])) ?>" readonly>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label>JK</label>
                                            <input type="text" class="form-control" value="<?= $data_edit['jk'] == 'L' ? 'Laki-laki' : 'Perempuan' ?>" readonly>
                                        </div>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label>Perusahaan</label>
                                            <input type="text" class="form-control" value="<?= htmlspecialchars($data_edit['perusahaan']) ?>" readonly>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label>Tanggal Daftar MCU</label>
                                            <input type="text" class="form-control" value="<?= date('d-m-Y', strtotime($data_edit['tanggal_daftar'])) ?>" readonly>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Tanggal Periksa dan Dokter -->
                        <div class="row">
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label>Tanggal Periksa</label>
                                    <input type="date" name="tanggal_periksa" class="form-control" value="<?= $data_edit['tanggal_periksa'] ?>" required>
                                </div>
                            </div>
                            <div class="col-md-8">
                                <div class="form-group">
                                    <label>Dokter Pemeriksa <span class="text-danger">*</span></label>
                                    <select class="form-control" name="dokter_id" required>
                                        <option value="">-- Pilih Dokter --</option>
                                        <?php foreach ($dokter_list as $d): ?>
                                            <option value="<?= $d['nik'] ?>" <?= $d['nik'] == $data_edit['dokter_id'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($d['nama']) ?> (SIP: <?= htmlspecialchars($d['sip'] ?: '-') ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- Nomor Surat dan Tanggal Surat -->
                        <div class="card shadow-sm mb-3">
                            <div class="card-header bg-light">
                                <h6 class="m-0 font-weight-bold">Informasi Surat</h6>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label>Nomor Surat <span class="text-danger">*</span></label>
                                            <input type="text" name="nomor_surat" class="form-control" value="<?= htmlspecialchars($data_edit['nomor_surat']) ?>" required>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label>Tanggal Surat</label>
                                            <input type="date" name="tanggal_surat" class="form-control" value="<?= $data_edit['tanggal_surat'] ?>">
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Tajam Penglihatan -->
                        <div class="card shadow-sm mb-3">
                            <div class="card-header bg-light">
                                <h6 class="m-0 font-weight-bold">Tajam Penglihatan (Visus)</h6>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label>Mata Kanan</label>
                                            <input type="number" 
                                                   name="tajam_penglihatan_kanan" 
                                                   class="form-control" 
                                                   step="0.1" 
                                                   min="0.0" 
                                                   max="2.0"
                                                   value="<?= $data_edit['tajam_penglihatan_kanan'] ?>"
                                                   placeholder="Contoh: 1.0">
                                            <small class="form-text text-muted">Gunakan format desimal (0.0 - 2.0)</small>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label>Mata Kiri</label>
                                            <input type="number" 
                                                   name="tajam_penglihatan_kiri" 
                                                   class="form-control" 
                                                   step="0.1" 
                                                   min="0.0" 
                                                   max="2.0"
                                                   value="<?= $data_edit['tajam_penglihatan_kiri'] ?>"
                                                   placeholder="Contoh: 1.0">
                                            <small class="form-text text-muted">Gunakan format desimal (0.0 - 2.0)</small>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Koreksi -->
                        <div class="card shadow-sm mb-3">
                            <div class="card-header bg-light">
                                <h6 class="m-0 font-weight-bold">Dengan Koreksi</h6>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label>Koreksi Mata Kanan</label>
                                            <input type="text" name="koreksi_kanan" class="form-control" value="<?= htmlspecialchars($data_edit['koreksi_kanan']) ?>" placeholder="tanpa kacamata">
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label>Koreksi Mata Kiri</label>
                                            <input type="text" name="koreksi_kiri" class="form-control" value="<?= htmlspecialchars($data_edit['koreksi_kiri']) ?>" placeholder="tanpa kacamata">
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Persepsi Warna -->
                        <div class="card shadow-sm mb-3">
                            <div class="card-header bg-light">
                                <h6 class="m-0 font-weight-bold">Persepsi Warna</h6>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6">
                                        <?php 
                                        $warna = [
                                            'BAIK' => 'Baik (Normal)',
                                            'GANGGUAN PERSEPSI PARSIAL' => 'Gangguan Parsial',
                                            'GANGGUAN PERSEPSI TOTAL' => 'Gangguan Total'
                                        ];
                                        echo generateSelectOptions('persepsi_warna', $warna, $data_edit['persepsi_warna'], 'Pilih persepsi warna');
                                        ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Lapang Pandang -->
                        <div class="card shadow-sm mb-3">
                            <div class="card-header bg-light">
                                <h6 class="m-0 font-weight-bold">Lapang Pandang</h6>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label>Mata Kanan</label>
                                            <input type="text" name="lapang_pandang_kanan" class="form-control" value="<?= htmlspecialchars($data_edit['lapang_pandang_kanan']) ?>" placeholder="baik">
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label>Mata Kiri</label>
                                            <input type="text" name="lapang_pandang_kiri" class="form-control" value="<?= htmlspecialchars($data_edit['lapang_pandang_kiri']) ?>" placeholder="baik">
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Stereoskopik -->
                        <div class="card shadow-sm mb-3">
                            <div class="card-header bg-light">
                                <h6 class="m-0 font-weight-bold">Penglihatan Stereoskopik</h6>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6">
                                        <input type="text" name="penglihatan_stereoskopik" class="form-control" value="<?= htmlspecialchars($data_edit['penglihatan_stereoskopik']) ?>" placeholder="baik">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Kelainan -->
                        <div class="card shadow-sm mb-3">
                            <div class="card-header bg-light">
                                <h6 class="m-0 font-weight-bold">Kelainan / Penyakit Mata</h6>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label>Mata Kanan</label>
                                            <textarea name="kelainan_mata_kanan" class="form-control" rows="2" placeholder="Katarak, Glaukoma, dll"><?= htmlspecialchars($data_edit['kelainan_mata_kanan']) ?></textarea>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label>Mata Kiri</label>
                                            <textarea name="kelainan_mata_kiri" class="form-control" rows="2" placeholder="Katarak, Glaukoma, dll"><?= htmlspecialchars($data_edit['kelainan_mata_kiri']) ?></textarea>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Keperluan dan Kesimpulan -->
                        <div class="card shadow-sm mb-3">
                            <div class="card-header bg-light">
                                <h6 class="m-0 font-weight-bold">Keperluan dan Kesimpulan</h6>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label>Surat ini dipergunakan untuk keperluan:</label>
                                            <textarea name="keperluan" class="form-control" rows="3" placeholder="Contoh: Melamar pekerjaan, Medical Check Up, Persyaratan masuk sekolah, dll"><?= htmlspecialchars($data_edit['keperluan']) ?></textarea>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label>Kesimpulan Akhir <span class="text-danger">*</span></label>
                                            <?php 
                                            $kesimpulan_options = [
                                                'FIT TO WORK' => 'Fit to Work (Layak)',
                                                'FIT WITH NOTE' => 'Fit with Note (Layak dengan Catatan)',
                                                'UNFIT' => 'Unfit (Tidak Layak)'
                                            ];
                                            echo generateSelectOptions('kesimpulan', $kesimpulan_options, $data_edit['kesimpulan'], 'Pilih kesimpulan');
                                            ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="text-right">
                            <a href="pemeriksaan_mata.php?tab=hasil" class="btn btn-secondary">
                                <i class="fas fa-times mr-2"></i>Batal
                            </a>
                            <button type="submit" name="update" class="btn btn-warning">
                                <i class="fas fa-save mr-2"></i>Update Pemeriksaan
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <?php include 'footer.php'; ?>
    </div>
</div>

<!-- LOAD JQUERY, BOOTSTRAP, FONTAWESOME DENGAN CDN -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.6.0/dist/css/bootstrap.min.css">
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
$(document).ready(function() {
    console.log('jQuery berhasil diload!');
    
    // Auto close alert
    setTimeout(function() {
        $('.alert').alert('close');
    }, 5000);
});
</script>

<?php 
$koneksi->close(); 
?>
