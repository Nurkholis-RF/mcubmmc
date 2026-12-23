<?php
// =============================================================================
// PEMERIKSAAN MATA - SISTEM MCU
// =============================================================================
$page_title = "Pemeriksaan Mata";

// Error reporting untuk debugging (nonaktifkan di production)
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

// 1. INISIALISASI & KEAMANAN
// =============================================================================
ini_set('session.cookie_httponly', 1);
ini_set('session.use_only_cookies', 1);

session_start();

if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

$admin_data = $_SESSION['user'];
$admin_nama = $admin_data['nama'] ?? 'Administrator';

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

// =============================================================================
// FUNGSI AMBIL DOKTER SPESIALIS MATA
// =============================================================================
function getDokterSpesialisMata($koneksi) {
    $dokter_list = [];
    $query = "SELECT nik, nama, sip, jabatan FROM dokter 
              WHERE LOWER(jabatan) LIKE '%sp.m%' 
              OR LOWER(jabatan) LIKE '%spesialis mata%'
              OR LOWER(jabatan) LIKE '%mata%'
              ORDER BY nama";
    
    $result = $koneksi->query($query);
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $dokter_list[] = $row;
        }
    }
    return $dokter_list;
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
// 4. PROSES UPLOAD PDF - Format: mata_registrasiid_nomorrekammedis.pdf
// =============================================================================

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['upload_pdf'])) {
    // Bersihkan semua output buffer
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/json');
    
    $response = ['success' => false, 'error' => ''];
    
    try {
        $mata_id = isset($_POST['mata_id']) ? intval($_POST['mata_id']) : 0;
        
        if ($mata_id <= 0) {
            throw new Exception('ID pemeriksaan mata tidak valid');
        }
        
        // Ambil data registrasi_mcu_id dan no_rkm_medis dari database
        $query_data = $koneksi->prepare("
            SELECT m.id, m.registrasi_mcu_id, m.no_rkm_medis, m.file_pdf,
                   p.nm_pasien, m.tanggal_periksa
            FROM pemeriksaan_mata m
            JOIN pasien p ON m.no_rkm_medis = p.no_rkm_medis
            WHERE m.id = ?
        ");
        $query_data->bind_param('i', $mata_id);
        $query_data->execute();
        $result_data = $query_data->get_result();
        
        if ($result_data->num_rows == 0) {
            throw new Exception('Data pemeriksaan mata tidak ditemukan');
        }
        
        $data_mata = $result_data->fetch_assoc();
        $registrasi_id = $data_mata['registrasi_mcu_id'];
        $no_rkm_medis = $data_mata['no_rkm_medis'];
        
        if (!isset($_FILES['pdf_file']) || $_FILES['pdf_file']['error'] !== UPLOAD_ERR_OK) {
            $error_messages = [
                UPLOAD_ERR_INI_SIZE => 'Ukuran file melebihi batas server',
                UPLOAD_ERR_FORM_SIZE => 'Ukuran file terlalu besar',
                UPLOAD_ERR_PARTIAL => 'File hanya terupload sebagian',
                UPLOAD_ERR_NO_FILE => 'Tidak ada file yang diupload',
                UPLOAD_ERR_NO_TMP_DIR => 'Folder temporary tidak ditemukan',
                UPLOAD_ERR_CANT_WRITE => 'Gagal menulis file',
                UPLOAD_ERR_EXTENSION => 'Upload file ditolak'
            ];
            $error_code = isset($_FILES['pdf_file']['error']) ? $_FILES['pdf_file']['error'] : UPLOAD_ERR_NO_FILE;
            throw new Exception($error_messages[$error_code] ?? 'Upload gagal');
        }
        
        $file_tmp = $_FILES['pdf_file']['tmp_name'];
        $file_name = $_FILES['pdf_file']['name'];
        $file_size = $_FILES['pdf_file']['size'];
        $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
        
        if ($file_ext !== 'pdf') {
            throw new Exception('Hanya file PDF yang diperbolehkan');
        }
        
        $max_size = 5 * 1024 * 1024;
        if ($file_size > $max_size) {
            throw new Exception('Ukuran file maksimal 5MB');
        }
        
        // Tentukan direktori upload: uploads/mata_pdf/
        $upload_dir = dirname(dirname(__FILE__)) . '/uploads/mata_pdf/';
        
        // Cek apakah direktori ada, jika tidak buat
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        
        // Cek apakah direktori dapat ditulis
        if (!is_writable($upload_dir)) {
            chmod($upload_dir, 0777);
            if (!is_writable($upload_dir)) {
                throw new Exception('Direktori upload tidak dapat ditulis. Silakan set permission 755 atau 777 pada folder ' . $upload_dir);
            }
        }
        
        // Hapus file lama jika ada
        if (!empty($data_mata['file_pdf'])) {
            $old_file = $upload_dir . $data_mata['file_pdf'];
            if (file_exists($old_file)) {
                unlink($old_file);
            }
        }
        
        // Buat nama file baru: mata_registrasiid_nomorrekammedis.pdf
        // Contoh: mata_519_005460.pdf
        $new_filename = sprintf(
            'mata_%d_%s.pdf',
            $registrasi_id,
            $no_rkm_medis
        );
        
        // Bersihkan nama file dari karakter yang tidak diinginkan
        $new_filename = preg_replace('/[^a-zA-Z0-9_.-]/', '_', $new_filename);
        
        $upload_path = $upload_dir . $new_filename;
        
        if (move_uploaded_file($file_tmp, $upload_path)) {
            $update = $koneksi->prepare("UPDATE pemeriksaan_mata SET file_pdf = ? WHERE id = ?");
            $update->bind_param('si', $new_filename, $mata_id);
            
            if ($update->execute()) {
                $response = [
                    'success' => true,
                    'message' => 'File PDF berhasil diupload',
                    'filename' => $new_filename,
                    'mata_id' => $mata_id
                ];
            } else {
                if (file_exists($upload_path)) {
                    unlink($upload_path);
                }
                throw new Exception('Gagal menyimpan ke database: ' . $update->error);
            }
        } else {
            throw new Exception('Gagal mengupload file');
        }
        
    } catch (Exception $e) {
        $response = [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
    
    echo json_encode($response);
    exit;
}

// =============================================================================
// 5. PROSES HAPUS PDF
// =============================================================================

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['delete_pdf'])) {
    // Bersihkan semua output buffer
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/json');
    
    $response = ['success' => false, 'error' => ''];
    
    try {
        $mata_id = isset($_POST['mata_id']) ? intval($_POST['mata_id']) : 0;
        
        if ($mata_id <= 0) {
            throw new Exception('ID tidak valid');
        }
        
        $query = $koneksi->prepare("SELECT file_pdf FROM pemeriksaan_mata WHERE id = ?");
        $query->bind_param('i', $mata_id);
        $query->execute();
        $result = $query->get_result();
        $data = $result->fetch_assoc();
        
        if ($data && !empty($data['file_pdf'])) {
            $upload_dir = dirname(dirname(__FILE__)) . '/uploads/mata_pdf/';
            $file_path = $upload_dir . $data['file_pdf'];
            
            if (file_exists($file_path)) {
                unlink($file_path);
            }
            
            $update = $koneksi->prepare("UPDATE pemeriksaan_mata SET file_pdf = NULL WHERE id = ?");
            $update->bind_param('i', $mata_id);
            
            if ($update->execute()) {
                $response = [
                    'success' => true, 
                    'message' => 'File PDF berhasil dihapus'
                ];
            } else {
                throw new Exception('Gagal menghapus dari database: ' . $update->error);
            }
        } else {
            throw new Exception('File tidak ditemukan');
        }
        
    } catch (Exception $e) {
        $response = [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
    
    echo json_encode($response);
    exit;
}

// =============================================================================
// 6. PROSES FORM SUBMISSION
// =============================================================================

$notif = '';

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit'])) {
    try {
        // Validasi input wajib
        if (empty($_POST['registrasi_mcu_id'])) {
            throw new Exception("Silakan pilih pasien terlebih dahulu");
        }
        
        if (empty($_POST['no_rkm_medis'])) {
            throw new Exception("No Rekam Medis tidak ditemukan");
        }
        
        if (empty($_POST['dokter_id'])) {
            throw new Exception("Pilih dokter pemeriksa");
        }
        
        if (empty($_POST['nomor_surat'])) {
            throw new Exception("Nomor surat harus diisi");
        }
        
        // Ambil data dari POST
        $registrasi_mcu_id = (int)$_POST['registrasi_mcu_id'];
        $no_rkm_medis = trim($_POST['no_rkm_medis']);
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

        // Cek duplicate nomor surat
        $check_surat = $koneksi->prepare("SELECT id FROM pemeriksaan_mata WHERE nomor_surat = ?");
        $check_surat->bind_param("s", $nomor_surat);
        $check_surat->execute();
        $result_surat = $check_surat->get_result();
        if ($result_surat->num_rows > 0) {
            throw new Exception("Nomor surat '$nomor_surat' sudah digunakan");
        }
        $check_surat->close();

        // Cek duplicate registrasi
        $check_reg = $koneksi->prepare("SELECT id FROM pemeriksaan_mata WHERE registrasi_mcu_id = ?");
        $check_reg->bind_param("i", $registrasi_mcu_id);
        $check_reg->execute();
        $result_reg = $check_reg->get_result();
        if ($result_reg->num_rows > 0) {
            throw new Exception("Pemeriksaan mata untuk pasien ini sudah ada");
        }
        $check_reg->close();

        // INSERT data
        $sql = "INSERT INTO pemeriksaan_mata (
            no_rkm_medis, 
            registrasi_mcu_id, 
            dokter_id, 
            tanggal_periksa, 
            tajam_penglihatan_kanan, 
            tajam_penglihatan_kiri, 
            koreksi_kanan, 
            koreksi_kiri, 
            persepsi_warna, 
            lapang_pandang_kanan, 
            lapang_pandang_kiri, 
            penglihatan_stereoskopik, 
            kelainan_mata_kanan, 
            kelainan_mata_kiri, 
            kesimpulan, 
            keperluan, 
            nomor_surat, 
            tanggal_surat
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

        $stmt = $koneksi->prepare($sql);
        
        if (!$stmt) {
            throw new Exception("Prepare statement failed: " . $koneksi->error);
        }

        $stmt->bind_param(
            "sissssssssssssssss",
            $no_rkm_medis,
            $registrasi_mcu_id,
            $dokter_id,
            $tanggal_periksa,
            $tajam_penglihatan_kanan,
            $tajam_penglihatan_kiri,
            $koreksi_kanan,
            $koreksi_kiri,
            $persepsi_warna,
            $lapang_pandang_kanan,
            $lapang_pandang_kiri,
            $penglihatan_stereoskopik,
            $kelainan_mata_kanan,
            $kelainan_mata_kiri,
            $kesimpulan,
            $keperluan,
            $nomor_surat,
            $tanggal_surat
        );
        
        if ($stmt->execute()) {
            $_SESSION['sukses'] = 'Data pemeriksaan mata berhasil disimpan. Nomor Surat: ' . $nomor_surat;
        } else {
            throw new Exception("Error: " . $stmt->error);
        }
        
        $stmt->close();
        
        header("Location: pemeriksaan_mata.php?tab=hasil");
        exit;

    } catch (Exception $e) {
        $_SESSION['error'] = $e->getMessage();
        header("Location: pemeriksaan_mata.php?tab=input");
        exit;
    }
}

// Handle delete
if (isset($_GET['delete_id'])) {
    $delete_id = intval($_GET['delete_id']);
    
    // Get PDF file first
    $query = $koneksi->prepare("SELECT file_pdf FROM pemeriksaan_mata WHERE id = ?");
    $query->bind_param('i', $delete_id);
    $query->execute();
    $result = $query->get_result();
    $data = $result->fetch_assoc();
    
    // Delete PDF file if exists
    if ($data && !empty($data['file_pdf'])) {
        $upload_dir = dirname(dirname(__FILE__)) . '/uploads/mata_pdf/';
        $file_path = $upload_dir . $data['file_pdf'];
        if (file_exists($file_path)) {
            unlink($file_path);
        }
    }
    
    $stmt = $koneksi->prepare("DELETE FROM pemeriksaan_mata WHERE id = ?");
    $stmt->bind_param('i', $delete_id);
    
    if ($stmt->execute()) {
        $_SESSION['sukses'] = 'Data pemeriksaan mata berhasil dihapus';
    } else {
        $_SESSION['error'] = 'Error: ' . $stmt->error;
    }
    $stmt->close();
    
    header("Location: pemeriksaan_mata.php?tab=hasil");
    exit;
}

// =============================================================================
// 7. TAMPILKAN NOTIFIKASI
// =============================================================================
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

$current_tab = $_GET['tab'] ?? 'input';

// Filter untuk tab input
$tanggal_mulai = $_GET['tanggal_mulai'] ?? date('Y-m-d', strtotime('-1 week'));
$tanggal_selesai = $_GET['tanggal_selesai'] ?? date('Y-m-d');
$perusahaan_filter = $_GET['perusahaan'] ?? '';
$nama_filter = $_GET['nama'] ?? '';

// =============================================================================
// 8. AMBIL DATA PASIEN YANG MEMILIKI PERMINTAAN MATA
// =============================================================================
$pasien_list = [];

$query = "
    SELECT 
        r.id as registrasi_id,
        r.no_rkm_medis,
        r.paket_id,
        r.tindakan_ids,
        r.tanggal,
        p.nm_pasien,
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
    FROM registrasi_mcu r
    JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
    LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
    WHERE 1=1
";

$params = [];
$types = '';

if (!empty($tanggal_mulai) && !empty($tanggal_selesai)) {
    $query .= " AND r.tanggal BETWEEN ? AND ?";
    $params[] = $tanggal_mulai;
    $params[] = $tanggal_selesai;
    $types .= 'ss';
}

if (!empty($perusahaan_filter)) {
    $query .= " AND (pr.nama_perusahaan LIKE ? OR r.perusahaan LIKE ?)";
    $params[] = '%' . $perusahaan_filter . '%';
    $params[] = '%' . $perusahaan_filter . '%';
    $types .= 'ss';
}

if (!empty($nama_filter)) {
    $query .= " AND p.nm_pasien LIKE ?";
    $params[] = '%' . $nama_filter . '%';
    $types .= 's';
}

$query .= " ORDER BY r.tanggal DESC, p.nm_pasien ASC";

try {
    $stmt = $koneksi->prepare($query);
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $has_mata = false;
        
        // Cek dari paket
        if (!empty($row['paket_id'])) {
            $cek_paket = $koneksi->query("
                SELECT COUNT(*) as total 
                FROM paket_detail pd
                WHERE pd.paket_id = {$row['paket_id']} 
                AND pd.tindakan_id = 56
            ");
            if ($cek_paket) {
                $paket_row = $cek_paket->fetch_assoc();
                if ($paket_row['total'] > 0) {
                    $has_mata = true;
                }
            }
        }
        
        // Cek dari tindakan_ids
        if (!$has_mata && !empty($row['tindakan_ids'])) {
            $ids = explode(',', $row['tindakan_ids']);
            if (in_array('56', $ids)) {
                $has_mata = true;
            }
        }
        
        // Cek apakah sudah pernah diperiksa
        if ($has_mata) {
            $cek_periksa = $koneksi->prepare("SELECT COUNT(*) as total FROM pemeriksaan_mata WHERE registrasi_mcu_id = ?");
            $cek_periksa->bind_param('i', $row['registrasi_id']);
            $cek_periksa->execute();
            $periksa_result = $cek_periksa->get_result();
            $periksa_row = $periksa_result->fetch_assoc();
            
            if ($periksa_row['total'] == 0) {
                $pasien_list[] = $row;
            }
            $cek_periksa->close();
        }
    }
    $stmt->close();
} catch (Exception $e) {
    $notif .= '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
}

// =============================================================================
// 9. AMBIL DATA HASIL PEMERIKSAAN UNTUK TAB HASIL
// =============================================================================
$search = $_GET['search'] ?? '';
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = isset($_GET['limit']) && is_numeric($_GET['limit']) ? (int)$_GET['limit'] : 10;
$offset = ($page - 1) * $limit;

$query_hasil = "SELECT SQL_CALC_FOUND_ROWS 
    pm.*, pm.file_pdf,
    p.nm_pasien,
    p.tgl_lahir,
    p.jk,
    IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan,
    d.nama as nama_dokter,
    d.sip as sip_dokter
    FROM pemeriksaan_mata pm
    JOIN pasien p ON pm.no_rkm_medis = p.no_rkm_medis
    JOIN registrasi_mcu r ON pm.registrasi_mcu_id = r.id
    LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
    LEFT JOIN dokter d ON pm.dokter_id = d.nik
    WHERE 1=1";

$query_count = "SELECT COUNT(*) as total FROM pemeriksaan_mata pm 
                JOIN pasien p ON pm.no_rkm_medis = p.no_rkm_medis
                JOIN registrasi_mcu r ON pm.registrasi_mcu_id = r.id
                LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
                WHERE 1=1";

if (!empty($search)) {
    $search_term = "%" . $search . "%";
    $query_hasil .= " AND (p.nm_pasien LIKE ? OR pm.no_rkm_medis LIKE ? OR pr.nama_perusahaan LIKE ? OR pm.nomor_surat LIKE ?)";
    $query_count .= " AND (p.nm_pasien LIKE ? OR pm.no_rkm_medis LIKE ? OR pr.nama_perusahaan LIKE ? OR pm.nomor_surat LIKE ?)";
}

$query_hasil .= " ORDER BY pm.tanggal_periksa DESC LIMIT ? OFFSET ?";

$hasil_pemeriksaan = [];
$total_rows = 0;
$total_pages = 0;

try {
    $count_stmt = $koneksi->prepare($query_count);
    if (!empty($search)) {
        $count_stmt->bind_param('ssss', $search_term, $search_term, $search_term, $search_term);
    }
    $count_stmt->execute();
    $count_result = $count_stmt->get_result();
    if ($count_row = $count_result->fetch_assoc()) {
        $total_rows = $count_row['total'];
        $total_pages = ceil($total_rows / $limit);
    }
    
    $stmt = $koneksi->prepare($query_hasil);
    if (!empty($search)) {
        $stmt->bind_param('ssssii', $search_term, $search_term, $search_term, $search_term, $limit, $offset);
    } else {
        $stmt->bind_param('ii', $limit, $offset);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    while ($h = $result->fetch_assoc()) {
        $hasil_pemeriksaan[] = $h;
    }
} catch (Exception $e) {
    $notif .= '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
}

// =============================================================================
// 10. AMBIL DATA DOKTER SPESIALIS MATA
// =============================================================================
$dokter_mata = getDokterSpesialisMata($koneksi);

// Jika tidak ada dokter spesialis mata, ambil semua dokter sebagai fallback
if (empty($dokter_mata)) {
    $dokter_mata = getDokterList($koneksi);
}

// =============================================================================
// 11. INCLUDE HEADER
// =============================================================================
include 'header.php';
include 'sidebar.php';
?>

<!-- Content Wrapper -->
<div id="content-wrapper" class="d-flex flex-column">
    <div id="content">
        <?php include 'navbar.php'; ?>
        
        <div class="container-fluid">
            <div class="d-sm-flex align-items-center justify-content-between mb-4">
                <h1 class="h3 mb-0 text-gray-800">Pemeriksaan Mata</h1>
                <div class="text-muted small"><?php echo date('l, d F Y'); ?></div>
            </div>

            <?= $notif ?>

            <ul class="nav nav-tabs mb-4">
                <li class="nav-item">
                    <a class="nav-link <?= $current_tab == 'input' ? 'active' : '' ?>" href="#input" data-toggle="tab">
                        <i class="fas fa-edit mr-2"></i>Form Input
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $current_tab == 'hasil' ? 'active' : '' ?>" href="#hasil" data-toggle="tab">
                        <i class="fas fa-list mr-2"></i>Hasil Pemeriksaan
                    </a>
                </li>
            </ul>

            <div class="tab-content">
                <!-- Input Tab -->
                <div class="tab-pane fade <?= $current_tab == 'input' ? 'show active' : '' ?>" id="input">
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
                                <button type="submit" class="btn btn-primary mb-2">
                                    <i class="fas fa-search mr-2"></i>Cari
                                </button>
                            </form>
                        </div>
                    </div>

                    <div class="card shadow-sm mb-4">
                        <div class="card-header bg-light">
                            <h6 class="m-0 font-weight-bold"><i class="fas fa-users mr-2"></i>Daftar Pasien dengan Permintaan Pemeriksaan Mata</h6>
                        </div>
                        <div class="card-body">
                            <?php if (empty($pasien_list)): ?>
                                <div class="alert alert-info">
                                    <i class="fas fa-info-circle mr-2"></i>
                                    <strong>Tidak ada pasien dengan permintaan pemeriksaan mata.</strong>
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
                                                <th class="text-center">Sumber Permintaan</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($pasien_list as $p): ?>
                                            <tr class="patient-row" style="cursor: pointer;">
                                                <td class="text-center">
                                                    <input type="radio" name="pilih_pasien" class="pilih-pasien"
                                                           value="<?= $p['registrasi_id'] ?>"
                                                           data-no_rkm_medis="<?= $p['no_rkm_medis'] ?>"
                                                           data-nama="<?= htmlspecialchars($p['nm_pasien']) ?>"
                                                           data-perusahaan="<?= htmlspecialchars($p['perusahaan']) ?>">
                                                </td>
                                                <td class="text-center">
                                                    <span class="badge badge-primary">
                                                        <?= htmlspecialchars($p['no_rkm_medis']) ?>
                                                    </span>
                                                </td>
                                                <td><?= htmlspecialchars($p['nm_pasien']) ?></td>
                                                <td><?= htmlspecialchars($p['perusahaan']) ?></td>
                                                <td><?= date('d-m-Y', strtotime($p['tanggal'])) ?></td>
                                                <td class="text-center">
                                                    <?php if (!empty($p['paket_id'])): ?>
                                                        <span class="badge badge-info">Paket</span>
                                                    <?php endif; ?>
                                                    <?php if (!empty($p['tindakan_ids'])): ?>
                                                        <span class="badge badge-success">Individual</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if (!empty($pasien_list)): ?>
                    <form method="post" id="soapForm">
                        <input type="hidden" name="registrasi_mcu_id" id="registrasi_mcu_id">
                        <input type="hidden" name="no_rkm_medis" id="no_rkm_medis">
                        
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-light">
                                <h6 class="m-0 font-weight-bold"><i class="fas fa-file-medical mr-2"></i>Form Pemeriksaan Mata</h6>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label class="font-weight-bold">No. Rekam Medis</label>
                                            <input type="text" class="form-control" id="display_no_rkm" readonly>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label class="font-weight-bold">Nama Pasien</label>
                                            <input type="text" class="form-control" id="display_nama" readonly>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label class="font-weight-bold">Perusahaan</label>
                                            <input type="text" class="form-control" id="display_perusahaan" readonly>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label class="font-weight-bold">Tanggal Pemeriksaan <span class="text-danger">*</span></label>
                                            <input type="date" name="tanggal_periksa" class="form-control" value="<?= date('Y-m-d') ?>" required>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="font-weight-bold">Dokter Pemeriksa <span class="text-danger">*</span></label>
                                            <?php if (count($dokter_mata) == 1): ?>
                                                <?php $dokter = $dokter_mata[0]; ?>
                                                <input type="hidden" name="dokter_id" value="<?= htmlspecialchars($dokter['nik']) ?>">
                                                <div class="form-control-plaintext bg-light p-2 rounded">
                                                    <strong><?= htmlspecialchars($dokter['nama']) ?></strong>
                                                    <?php if (!empty($dokter['jabatan'])): ?>
                                                        <span class="badge badge-info ml-2"><?= htmlspecialchars($dokter['jabatan']) ?></span>
                                                    <?php endif; ?>
                                                </div>
                                            <?php elseif (count($dokter_mata) > 1): ?>
                                                <select class="form-control" name="dokter_id" required>
                                                    <option value="">-- Pilih Dokter Spesialis Mata --</option>
                                                    <?php foreach ($dokter_mata as $d): ?>
                                                        <option value="<?= htmlspecialchars($d['nik']) ?>">
                                                            <?= htmlspecialchars($d['nama']) ?>
                                                            <?php if (!empty($d['jabatan'])): ?>
                                                                (<?= htmlspecialchars($d['jabatan']) ?>)
                                                            <?php endif; ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            <?php else: ?>
                                                <select class="form-control" name="dokter_id" required>
                                                    <option value="">-- Pilih Dokter --</option>
                                                    <?php 
                                                    $semua_dokter = getDokterList($koneksi);
                                                    foreach ($semua_dokter as $d): 
                                                    ?>
                                                        <option value="<?= htmlspecialchars($d['nik']) ?>">
                                                            <?= htmlspecialchars($d['nama']) ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <small class="text-warning">
                                                    <i class="fas fa-exclamation-triangle mr-1"></i>
                                                    Tidak ada dokter spesialis mata terdaftar.
                                                </small>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Informasi Surat -->
                                <div class="card shadow-sm mb-4">
                                    <div class="card-header bg-light">
                                        <h6 class="m-0 font-weight-bold"><i class="fas fa-envelope mr-2"></i>Informasi Surat</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Nomor Surat <span class="text-danger">*</span></label>
                                                    <input type="text" name="nomor_surat" class="form-control" placeholder="Contoh: 001/S.KET/MCU/2024" required>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Tanggal Surat</label>
                                                    <input type="date" name="tanggal_surat" class="form-control" value="<?= date('Y-m-d') ?>">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Tajam Penglihatan -->
                                <div class="card shadow-sm mb-4">
                                    <div class="card-header bg-light">
                                        <h6 class="m-0 font-weight-bold"><i class="fas fa-eye mr-2"></i>Tajam Penglihatan (Visus)</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Mata Kanan</label>
                                                    <input type="number" 
                                                           name="tajam_penglihatan_kanan" 
                                                           class="form-control" 
                                                           step="0.1" 
                                                           min="0.0" 
                                                           max="2.0"
                                                           placeholder="Contoh: 1.0">
                                                    <small class="form-text text-muted">Gunakan format desimal (0.0 - 2.0)</small>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Mata Kiri</label>
                                                    <input type="number" 
                                                           name="tajam_penglihatan_kiri" 
                                                           class="form-control" 
                                                           step="0.1" 
                                                           min="0.0" 
                                                           max="2.0"
                                                           placeholder="Contoh: 1.0">
                                                    <small class="form-text text-muted">Gunakan format desimal (0.0 - 2.0)</small>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Koreksi -->
                                <div class="card shadow-sm mb-4">
                                    <div class="card-header bg-light">
                                        <h6 class="m-0 font-weight-bold"><i class="fas fa-glasses mr-2"></i>Dengan Koreksi</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Koreksi Mata Kanan</label>
                                                    <input type="text" name="koreksi_kanan" class="form-control" placeholder="tanpa kacamata">
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Koreksi Mata Kiri</label>
                                                    <input type="text" name="koreksi_kiri" class="form-control" placeholder="tanpa kacamata">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Persepsi Warna -->
                                <div class="card shadow-sm mb-4">
                                    <div class="card-header bg-light">
                                        <h6 class="m-0 font-weight-bold"><i class="fas fa-palette mr-2"></i>Persepsi Warna</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-md-6">
                                                <?php 
                                                $warna_options = [
                                                    'BAIK' => 'Baik (Normal)',
                                                    'GANGGUAN PERSEPSI PARSIAL' => 'Gangguan Parsial',
                                                    'GANGGUAN PERSEPSI TOTAL' => 'Gangguan Total'
                                                ];
                                                echo generateSelectOptions('persepsi_warna', $warna_options, 'BAIK');
                                                ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Lapang Pandang -->
                                <div class="card shadow-sm mb-4">
                                    <div class="card-header bg-light">
                                        <h6 class="m-0 font-weight-bold"><i class="fas fa-chart-area mr-2"></i>Lapang Pandang</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Mata Kanan</label>
                                                    <input type="text" name="lapang_pandang_kanan" class="form-control" placeholder="baik">
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Mata Kiri</label>
                                                    <input type="text" name="lapang_pandang_kiri" class="form-control" placeholder="baik">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Penglihatan Stereoskopik -->
                                <div class="card shadow-sm mb-4">
                                    <div class="card-header bg-light">
                                        <h6 class="m-0 font-weight-bold"><i class="fas fa-cube mr-2"></i>Penglihatan Stereoskopik</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-md-6">
                                                <input type="text" name="penglihatan_stereoskopik" class="form-control" placeholder="baik">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Kelainan Mata -->
                                <div class="card shadow-sm mb-4">
                                    <div class="card-header bg-light">
                                        <h6 class="m-0 font-weight-bold"><i class="fas fa-exclamation-triangle mr-2"></i>Kelainan / Penyakit Mata</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Mata Kanan</label>
                                                    <textarea name="kelainan_mata_kanan" class="form-control" rows="3" placeholder="Katarak, Glaukoma, dll"></textarea>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Mata Kiri</label>
                                                    <textarea name="kelainan_mata_kiri" class="form-control" rows="3" placeholder="Katarak, Glaukoma, dll"></textarea>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Keperluan dan Kesimpulan -->
                                <div class="card shadow-sm mb-4">
                                    <div class="card-header bg-light">
                                        <h6 class="m-0 font-weight-bold"><i class="fas fa-clipboard-list mr-2"></i>Keperluan dan Kesimpulan</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Surat ini dipergunakan untuk keperluan:</label>
                                                    <textarea name="keperluan" class="form-control" rows="3" placeholder="Contoh: Melamar pekerjaan, Medical Check Up, Persyaratan masuk sekolah, dll"></textarea>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Kesimpulan Akhir <span class="text-danger">*</span></label>
                                                    <?php 
                                                    $kesimpulan_options = [
                                                        'FIT TO WORK' => 'Fit to Work (Layak)',
                                                        'FIT WITH NOTE' => 'Fit with Note (Layak dengan Catatan)',
                                                        'UNFIT' => 'Unfit (Tidak Layak)'
                                                    ];
                                                    echo generateSelectOptions('kesimpulan', $kesimpulan_options, '', 'Pilih kesimpulan');
                                                    ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="d-flex justify-content-between">
                                    <button type="submit" name="submit" class="btn btn-success">
                                        <i class="fas fa-save mr-2"></i>Simpan
                                    </button>
                                    <button type="reset" class="btn btn-secondary">
                                        <i class="fas fa-undo mr-2"></i>Reset
                                    </button>
                                </div>
                            </div>
                        </div>
                    </form>
                    <?php endif; ?>
                </div>

                <!-- Results Tab - DIPERBAIKI DAN DIRAPIKAN -->
                <div class="tab-pane fade <?= $current_tab == 'hasil' ? 'show active' : '' ?>" id="hasil">
                    <div class="card shadow-sm mb-4">
                        <div class="card-header bg-light">
                            <h6 class="m-0 font-weight-bold"><i class="fas fa-search mr-2"></i>Cari Data Pemeriksaan Mata</h6>
                        </div>
                        <div class="card-body">
                            <form method="get" class="row">
                                <input type="hidden" name="tab" value="hasil">
                                <div class="col-md-8 mb-3">
                                    <label class="font-weight-bold">Nama Pasien / No. RM / Perusahaan / No. Surat</label>
                                    <div class="input-group">
                                        <div class="input-group-prepend">
                                            <span class="input-group-text"><i class="fas fa-search"></i></span>
                                        </div>
                                        <input type="text" name="search" class="form-control" placeholder="Cari nama pasien, nomor RM, perusahaan, atau nomor surat" value="<?= htmlspecialchars($search) ?>">
                                        <div class="input-group-append">
                                            <button class="btn btn-primary" type="submit">
                                                <i class="fas fa-search mr-1"></i> Cari
                                            </button>
                                            <?php if (!empty($search)): ?>
                                            <a href="?tab=hasil" class="btn btn-outline-secondary">
                                                <i class="fas fa-times mr-1"></i> Reset
                                            </a>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <small class="form-text text-muted">Masukkan kata kunci untuk mencari data pemeriksaan mata</small>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label class="font-weight-bold">Jumlah Data per Halaman</label>
                                    <select class="form-control" name="limit" onchange="this.form.submit()">
                                        <option value="10" <?= $limit == 10 ? 'selected' : '' ?>>10 data</option>
                                        <option value="25" <?= $limit == 25 ? 'selected' : '' ?>>25 data</option>
                                        <option value="50" <?= $limit == 50 ? 'selected' : '' ?>>50 data</option>
                                        <option value="100" <?= $limit == 100 ? 'selected' : '' ?>>100 data</option>
                                    </select>
                                </div>
                            </form>
                        </div>
                    </div>

                    <div class="card shadow-sm">
                        <div class="card-header bg-light d-flex justify-content-between align-items-center">
                            <h6 class="m-0 font-weight-bold"><i class="fas fa-list mr-2"></i>Data Hasil Pemeriksaan Mata</h6>
                            <div>
                                <a href="pemeriksaan_mata.php" class="btn btn-sm btn-primary">
                                    <i class="fas fa-plus mr-2"></i>Baru
                                </a>
                                <button id="refreshBtn" class="btn btn-sm btn-success">
                                    <i class="fas fa-sync-alt mr-2"></i>Refresh
                                </button>
                            </div>
                        </div>
                        <div class="card-body">
                            <?php if (!empty($search)): ?>
                            <div class="alert alert-info mb-3">
                                <i class="fas fa-info-circle mr-2"></i>
                                Menampilkan hasil pencarian untuk: <strong>"<?= htmlspecialchars($search) ?>"</strong>
                                <span class="badge badge-primary ml-2"><?= $total_rows ?> data ditemukan</span>
                            </div>
                            <?php endif; ?>
                            
                            <div class="table-responsive">
                                <table class="table table-bordered table-hover">
                                    <thead class="thead-light">
                                        <tr>
                                            <th class="text-center">No</th>
                                            <th>No. Surat</th>
                                            <th>Tgl Surat</th>
                                            <th>Tgl Periksa</th>
                                            <th>No. RM</th>
                                            <th>Nama Pasien</th>
                                            <th>Perusahaan</th>
                                            <th class="text-center">Visus</th>
                                            <th>Warna</th>
                                            <th class="text-center">Kesimpulan</th>
                                            <th class="text-center">Dokter</th>
                                            <th class="text-center">Status PDF</th>
                                            <th class="text-center">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($hasil_pemeriksaan)): ?>
                                            <tr>
                                                <td colspan="13" class="text-center py-4">
                                                    <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                                                    <p class="text-muted"><?= !empty($search) ? 'Tidak ada data yang sesuai dengan pencarian' : 'Tidak ada data hasil pemeriksaan mata' ?></p>
                                                    <?php if (!empty($search)): ?>
                                                    <a href="?tab=hasil" class="btn btn-sm btn-outline-primary">
                                                        <i class="fas fa-times mr-1"></i> Tampilkan Semua Data
                                                    </a>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php 
                                            $start_number = ($page - 1) * $limit + 1;
                                            foreach ($hasil_pemeriksaan as $i => $h): 
                                            ?>
                                            <tr>
                                                <td class="text-center"><?= $start_number + $i ?></td>
                                                <td>
                                                    <span class="badge badge-info"><?= htmlspecialchars($h['nomor_surat']) ?></span>
                                                </td>
                                                <td class="text-center"><?= date('d-m-Y', strtotime($h['tanggal_surat'])) ?></td>
                                                <td class="text-center"><?= date('d-m-Y', strtotime($h['tanggal_periksa'])) ?></td>
                                                <td class="text-center">
                                                    <span class="badge badge-primary">
                                                        <?= htmlspecialchars($h['no_rkm_medis']) ?>
                                                    </span>
                                                </td>
                                                <td><?= htmlspecialchars($h['nm_pasien']) ?></td>
                                                <td><?= htmlspecialchars($h['perusahaan']) ?></td>
                                                <td class="text-center">
                                                    <?php 
                                                    $visus_kanan = $h['tajam_penglihatan_kanan'] ?: '-';
                                                    $visus_kiri = $h['tajam_penglihatan_kiri'] ?: '-';
                                                    ?>
                                                    <span class="badge badge-secondary">R: <?= $visus_kanan ?></span>
                                                    <span class="badge badge-secondary">L: <?= $visus_kiri ?></span>
                                                </td>
                                                <td><?= htmlspecialchars($h['persepsi_warna']) ?></td>
                                                <td class="text-center">
                                                    <?php 
                                                    $badge = 'secondary';
                                                    if ($h['kesimpulan'] == 'FIT TO WORK') $badge = 'success';
                                                    elseif ($h['kesimpulan'] == 'FIT WITH NOTE') $badge = 'warning';
                                                    elseif ($h['kesimpulan'] == 'UNFIT') $badge = 'danger';
                                                    ?>
                                                    <span class="badge badge-<?= $badge ?>"><?= $h['kesimpulan'] ?></span>
                                                </td>
                                                <td class="text-center">
                                                    <?php if (!empty($h['nama_dokter'])): ?>
                                                        <span class="badge badge-info"><?= htmlspecialchars($h['nama_dokter']) ?></span>
                                                    <?php else: ?>
                                                        <span class="badge badge-secondary">-</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="text-center" id="pdf-status-<?= $h['id'] ?>">
                                                    <?php if (!empty($h['file_pdf'])): ?>
                                                        <span class="badge badge-success">
                                                            <i class="fas fa-check-circle mr-1"></i>Sudah Upload
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="badge badge-warning">
                                                            <i class="fas fa-exclamation-triangle mr-1"></i>Belum Upload
                                                        </span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="text-center">
                                                    <div class="btn-group" role="group">
                                                        <a href="cetak_surat_mata.php?id=<?= $h['id'] ?>" class="btn btn-sm btn-success" target="_blank" title="Cetak">
                                                            <i class="fas fa-print"></i>
                                                        </a>
                                                        <a href="edit_pemeriksaan_mata.php?id=<?= $h['id'] ?>" class="btn btn-sm btn-warning" title="Edit">
                                                            <i class="fas fa-edit"></i>
                                                        </a>
                                                        <a href="pemeriksaan_mata.php?delete_id=<?= $h['id'] ?>&tab=hasil" class="btn btn-sm btn-danger" title="Hapus" onclick="return confirm('Yakin ingin menghapus data ini?')">
                                                            <i class="fas fa-trash"></i>
                                                        </a>
                                                        <button class="btn btn-sm <?= !empty($h['file_pdf']) ? 'btn-secondary' : 'btn-primary' ?> btn-upload-pdf" 
                                                                data-id="<?= $h['id'] ?>" 
                                                                data-nama="<?= htmlspecialchars($h['nm_pasien']) ?>"
                                                                title="<?= !empty($h['file_pdf']) ? 'Upload Ulang PDF' : 'Upload PDF' ?>">
                                                            <i class="fas fa-file-pdf"></i>
                                                        </button>
                                                        <?php if (!empty($h['file_pdf'])): ?>
                                                        <a href="../uploads/mata_pdf/<?= $h['file_pdf'] ?>" target="_blank" class="btn btn-sm btn-info" title="Lihat PDF">
                                                            <i class="fas fa-eye"></i>
                                                        </a>
                                                        <button class="btn btn-sm btn-danger btn-delete-pdf" data-id="<?= $h['id'] ?>" title="Hapus PDF">
                                                            <i class="fas fa-trash-alt"></i>
                                                        </button>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>

                            <?php if ($total_pages > 1): ?>
                            <nav aria-label="Page navigation" class="mt-4">
                                <ul class="pagination justify-content-center">
                                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                                        <a class="page-link" href="?tab=hasil&page=<?= $page-1 ?>&search=<?= urlencode($search) ?>&limit=<?= $limit ?>" aria-label="Previous">
                                            <span aria-hidden="true">&laquo;</span>
                                        </a>
                                    </li>
                                    <?php
                                    $start_page = max(1, $page - 2);
                                    $end_page = min($total_pages, $page + 2);
                                    
                                    if ($start_page > 1) {
                                        echo '<li class="page-item"><a class="page-link" href="?tab=hasil&page=1&search=' . urlencode($search) . '&limit=' . $limit . '">1</a></li>';
                                        if ($start_page > 2) {
                                            echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                                        }
                                    }
                                    
                                    for ($i = $start_page; $i <= $end_page; $i++) {
                                        $active = $i == $page ? 'active' : '';
                                        echo '<li class="page-item ' . $active . '"><a class="page-link" href="?tab=hasil&page=' . $i . '&search=' . urlencode($search) . '&limit=' . $limit . '">' . $i . '</a></li>';
                                    }
                                    
                                    if ($end_page < $total_pages) {
                                        if ($end_page < $total_pages - 1) {
                                            echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                                        }
                                        echo '<li class="page-item"><a class="page-link" href="?tab=hasil&page=' . $total_pages . '&search=' . urlencode($search) . '&limit=' . $limit . '">' . $total_pages . '</a></li>';
                                    }
                                    ?>
                                    <li class="page-item <?= $page >= $total_pages ? 'disabled' : '' ?>">
                                        <a class="page-link" href="?tab=hasil&page=<?= $page+1 ?>&search=<?= urlencode($search) ?>&limit=<?= $limit ?>" aria-label="Next">
                                            <span aria-hidden="true">&raquo;</span>
                                        </a>
                                    </li>
                                </ul>
                                <div class="text-center text-muted mt-2">
                                    Menampilkan <?= count($hasil_pemeriksaan) ?> dari <?= $total_rows ?> data
                                    (Halaman <?= $page ?> dari <?= $total_pages ?>)
                                </div>
                            </nav>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <?php include 'footer.php'; ?>
    </div>
</div>

<!-- Modal Upload PDF -->
<div class="modal fade" id="uploadPdfModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title">
                    <i class="fas fa-file-pdf mr-2"></i>Upload File PDF
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form id="uploadPdfForm" enctype="multipart/form-data">
                <div class="modal-body">
                    <input type="hidden" name="mata_id" id="upload_mata_id">
                    <input type="hidden" name="upload_pdf" value="1">
                    <div class="form-group">
                        <label class="font-weight-bold">Pasien:</label>
                        <p class="form-control-static" id="upload_pasien_nama">-</p>
                    </div>
                    <div class="form-group">
                        <label class="font-weight-bold">Pilih File PDF <span class="text-danger">*</span></label>
                        <input type="file" name="pdf_file" id="pdf_file" class="form-control-file" accept=".pdf" required>
                        <small class="form-text text-muted">Maksimal ukuran file 5MB, format PDF</small>
                    </div>
                    <div id="uploadProgress" class="progress mt-2" style="display:none;">
                        <div class="progress-bar progress-bar-striped progress-bar-animated" role="progressbar" style="width: 100%">Mengupload...</div>
                    </div>
                    <div id="uploadResult" class="mt-2"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary" id="btnUpload">
                        <i class="fas fa-upload mr-1"></i>Upload
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
.patient-row:hover {
    background-color: #f8f9fc;
    cursor: pointer;
}
.selected-row {
    background-color: #e3f2fd !important;
}
.btn-group {
    display: inline-flex;
    gap: 4px;
    flex-wrap: wrap;
}
</style>

<script>
$(document).ready(function() {
    // Refresh button
    $('#refreshBtn').click(function() {
        location.reload();
    });
    
    // Pilih pasien saat mengklik baris
    $('.patient-row').click(function(e) {
        if (!$(e.target).is('input[type="radio"]')) {
            $(this).find('.pilih-pasien').prop('checked', true).trigger('change');
        }
    });
    
    $('.pilih-pasien').change(function() {
        $('.patient-row').removeClass('selected-row');
        $(this).closest('tr').addClass('selected-row');
        
        $('#registrasi_mcu_id').val($(this).val());
        $('#no_rkm_medis').val($(this).data('no_rkm_medis'));
        $('#display_no_rkm').val($(this).data('no_rkm_medis'));
        $('#display_nama').val($(this).data('nama'));
        $('#display_perusahaan').val($(this).data('perusahaan'));
    });
    
    // Auto close alert
    setTimeout(function() {
        $('.alert').fadeOut('slow', function() {
            $(this).alert('close');
        });
    }, 5000);
    
    // Validasi form sebelum submit
    $('#soapForm').on('submit', function(e) {
        var registrasiId = $('#registrasi_mcu_id').val();
        var dokterId = $('input[name="dokter_id"]').val() || $('select[name="dokter_id"]').val();
        var nomorSurat = $('input[name="nomor_surat"]').val();
        
        if (!registrasiId) {
            e.preventDefault();
            alert('Silakan pilih pasien terlebih dahulu!');
            return false;
        }
        
        if (!dokterId) {
            e.preventDefault();
            alert('Silakan pilih dokter pemeriksa!');
            return false;
        }
        
        if (!nomorSurat) {
            e.preventDefault();
            alert('Silakan isi nomor surat!');
            return false;
        }
        
        return true;
    });
    
    // =========================================================================
    // UPLOAD PDF FUNCTIONALITY
    // =========================================================================
    
    $(document).on('click', '.btn-upload-pdf', function() {
        var mata_id = $(this).data('id');
        var nama_pasien = $(this).data('nama');
        
        $('#upload_mata_id').val(mata_id);
        $('#upload_pasien_nama').text(nama_pasien);
        $('#pdf_file').val('');
        $('#uploadResult').html('');
        $('#uploadProgress').hide();
        $('#uploadPdfModal').modal('show');
    });
    
    $('#uploadPdfForm').on('submit', function(e) {
        e.preventDefault();
        
        var formData = new FormData(this);
        
        var fileInput = $('#pdf_file')[0];
        if (!fileInput.files || fileInput.files.length === 0) {
            $('#uploadResult').html('<div class="alert alert-danger">Silakan pilih file PDF terlebih dahulu</div>');
            return;
        }
        
        var file = fileInput.files[0];
        if (file.type !== 'application/pdf') {
            $('#uploadResult').html('<div class="alert alert-danger">Hanya file PDF yang diperbolehkan</div>');
            return;
        }
        
        if (file.size > 5 * 1024 * 1024) {
            $('#uploadResult').html('<div class="alert alert-danger">Ukuran file maksimal 5MB</div>');
            return;
        }
        
        $('#uploadProgress').show();
        $('#btnUpload').prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-1"></i>Uploading...');
        $('#uploadResult').html('');
        
        $.ajax({
            url: 'pemeriksaan_mata.php',
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    $('#uploadResult').html('<div class="alert alert-success">' + response.message + '</div>');
                    
                    var statusCell = $('#pdf-status-' + response.mata_id);
                    if (statusCell.length === 0) {
                        statusCell = $('#pdf-status-' + $('#upload_mata_id').val());
                    }
                    statusCell.html('<span class="badge badge-success"><i class="fas fa-check-circle mr-1"></i>Sudah Upload</span>');
                    
                    var uploadBtn = $('.btn-upload-pdf[data-id="' + $('#upload_mata_id').val() + '"]');
                    uploadBtn.removeClass('btn-primary').addClass('btn-secondary');
                    uploadBtn.html('<i class="fas fa-file-pdf"></i>');
                    
                    var actionCell = uploadBtn.closest('td');
                    if (actionCell.find('.btn-info[href*="uploads/mata_pdf/"]').length === 0) {
                        actionCell.find('.btn-group').append('<a href="../uploads/mata_pdf/' + response.filename + '" target="_blank" class="btn btn-sm btn-info" title="Lihat PDF"><i class="fas fa-eye"></i></a>');
                        actionCell.find('.btn-group').append('<button class="btn btn-sm btn-danger btn-delete-pdf" data-id="' + response.mata_id + '" title="Hapus PDF"><i class="fas fa-trash-alt"></i></button>');
                    }
                    
                    setTimeout(function() {
                        $('#uploadPdfModal').modal('hide');
                        location.reload();
                    }, 1500);
                } else {
                    $('#uploadResult').html('<div class="alert alert-danger">' + (response.error || 'Gagal upload') + '</div>');
                    $('#uploadProgress').hide();
                    $('#btnUpload').prop('disabled', false).html('<i class="fas fa-upload mr-1"></i>Upload');
                }
            },
            error: function(xhr, status, error) {
                console.error('AJAX Error:', xhr.responseText);
                $('#uploadResult').html('<div class="alert alert-danger">Terjadi kesalahan: ' + error + '<br>Silakan cek koneksi atau coba lagi</div>');
                $('#uploadProgress').hide();
                $('#btnUpload').prop('disabled', false).html('<i class="fas fa-upload mr-1"></i>Upload');
            }
        });
    });
    
    // Delete PDF Functionality
    $(document).on('click', '.btn-delete-pdf', function(e) {
        e.preventDefault();
        var mata_id = $(this).data('id');
        
        if (confirm('Yakin ingin menghapus file PDF ini?')) {
            $.ajax({
                url: 'pemeriksaan_mata.php',
                type: 'POST',
                data: { delete_pdf: 1, mata_id: mata_id },
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        var statusCell = $('#pdf-status-' + mata_id);
                        statusCell.html('<span class="badge badge-warning"><i class="fas fa-exclamation-triangle mr-1"></i>Belum Upload</span>');
                        
                        var uploadBtn = $('.btn-upload-pdf[data-id="' + mata_id + '"]');
                        uploadBtn.removeClass('btn-secondary').addClass('btn-primary');
                        uploadBtn.html('<i class="fas fa-file-pdf"></i>');
                        
                        var actionCell = uploadBtn.closest('td');
                        actionCell.find('.btn-info[href*="uploads/mata_pdf/"], .btn-delete-pdf').remove();
                        
                        alert(response.message);
                    } else {
                        alert('Gagal menghapus: ' + response.error);
                    }
                },
                error: function(xhr, status, error) {
                    console.error('Delete Error:', xhr.responseText);
                    alert('Terjadi kesalahan saat menghapus file');
                }
            });
        }
    });
    
    $('#uploadPdfModal').on('hidden.bs.modal', function() {
        $('#uploadPdfForm')[0].reset();
        $('#uploadResult').html('');
        $('#uploadProgress').hide();
        $('#btnUpload').prop('disabled', false).html('<i class="fas fa-upload mr-1"></i>Upload');
    });
});
</script>

<?php 
$koneksi->close(); 
?>
