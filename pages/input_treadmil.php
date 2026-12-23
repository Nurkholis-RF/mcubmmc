<?php
// =============================================================================
// INPUT TREADMIL STRESS TEST - SISTEM MCU (WITH DUAL PDF UPLOAD)
// =============================================================================
// Set judul halaman untuk header.php
$page_title = "Input Treadmil Stress Test";

// Set apakah upload PDF wajib (true = wajib, false = opsional)
$wajib_upload_pdf = true;

// Error reporting untuk debugging (nonaktifkan di production)
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

// =============================================================================
// 1. INISIALISASI & KEAMANAN
// =============================================================================

// Konfigurasi keamanan session
ini_set('session.use_only_cookies', 1);
ini_set('session.cookie_httponly', 1);
if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
    ini_set('session.cookie_secure', 1);
}

// Start session
if (session_status() == PHP_SESSION_NONE) {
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

// Generate CSRF token jika belum ada
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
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
// 3. FUNGSI BANTUAN
// =============================================================================

/**
 * Validasi MIME type file menggunakan finfo
 */
function validateFileMimeType($file_tmp, $allowed_types) {
    if (!function_exists('finfo_open')) {
        return true;
    }
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime_type = finfo_file($finfo, $file_tmp);
    finfo_close($finfo);
    return in_array($mime_type, $allowed_types);
}

/**
 * Validasi dan bersihkan nama file
 */
function sanitizeFilename($filename) {
    $filename = preg_replace('/[^a-zA-Z0-9_.-]/', '_', $filename);
    $filename = basename($filename);
    return $filename;
}

/**
 * Validasi format METS (harus angka.titik.angka)
 */
function validateMETSFormat($mets_value) {
    $mets_str = trim((string)$mets_value);
    if (!preg_match('/^\d+(\.\d+)?$/', $mets_str)) {
        return false;
    }
    $num_value = floatval($mets_str);
    if ($num_value < 1 || $num_value > 20) {
        return false;
    }
    return true;
}

/**
 * Upload file PDF
 */
function uploadPDFFile($file, $prefix, $registrasi_id, $no_rkm_medis, $upload_dir) {
    if (!isset($file) || $file['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'error' => 'Tidak ada file yang diupload'];
    }
    
    $file_tmp = $file['tmp_name'];
    $file_name = $file['name'];
    $file_size = $file['size'];
    $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
    
    if ($file_ext !== 'pdf') {
        return ['success' => false, 'error' => 'Hanya file PDF yang diperbolehkan'];
    }
    
    if (!validateFileMimeType($file_tmp, ['application/pdf'])) {
        return ['success' => false, 'error' => 'File yang diupload bukan PDF yang valid'];
    }
    
    $max_size = 5 * 1024 * 1024;
    if ($file_size > $max_size) {
        return ['success' => false, 'error' => 'Ukuran file maksimal 5MB'];
    }
    
    if (!file_exists($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }
    
    if (!is_writable($upload_dir)) {
        chmod($upload_dir, 0755);
        if (!is_writable($upload_dir)) {
            return ['success' => false, 'error' => 'Direktori upload tidak dapat ditulis'];
        }
    }
    
    $new_filename = sprintf(
        '%s_%d_%s_%s.pdf',
        $prefix,
        $registrasi_id,
        $no_rkm_medis,
        date('Ymd_His')
    );
    
    $new_filename = sanitizeFilename($new_filename);
    $upload_path = $upload_dir . $new_filename;
    
    if (move_uploaded_file($file_tmp, $upload_path)) {
        return ['success' => true, 'filename' => $new_filename];
    } else {
        return ['success' => false, 'error' => 'Gagal mengupload file'];
    }
}

// =============================================================================
// 4. PROSES UPLOAD PDF (via Tab Hasil) - MENGGUNAKAN file_pdf
// =============================================================================

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['upload_pdf'])) {
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/json');
    
    $response = ['success' => false, 'error' => ''];
    
    try {
        if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
            throw new Exception('Token keamanan tidak valid');
        }
        
        $treadmil_id = isset($_POST['treadmil_id']) ? intval($_POST['treadmil_id']) : 0;
        
        if ($treadmil_id <= 0) {
            throw new Exception('ID Treadmil tidak valid');
        }
        
        // Ambil data registrasi_mcu_id dari database
        $query_data = $koneksi->prepare("
            SELECT t.id, t.registrasi_mcu_id, t.no_rkm_medis, t.file_pdf, t.tanggal_periksa,
                   p.nm_pasien
            FROM treadmill t
            JOIN pasien p ON t.no_rkm_medis = p.no_rkm_medis
            WHERE t.id = ?
        ");
        $query_data->bind_param('i', $treadmil_id);
        $query_data->execute();
        $result_data = $query_data->get_result();
        
        if ($result_data->num_rows == 0) {
            throw new Exception('Data treadmill tidak ditemukan');
        }
        
        $data = $result_data->fetch_assoc();
        $registrasi_id = $data['registrasi_mcu_id'];
        $no_rkm_medis = $data['no_rkm_medis'];
        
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
        
        if (!validateFileMimeType($file_tmp, ['application/pdf'])) {
            throw new Exception('File yang diupload bukan PDF yang valid');
        }
        
        $max_size = 5 * 1024 * 1024;
        if ($file_size > $max_size) {
            throw new Exception('Ukuran file maksimal 5MB');
        }
        
        $upload_dir = dirname(dirname(__FILE__)) . '/uploads/treadmill_pdf/';
        
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }
        
        if (!is_writable($upload_dir)) {
            chmod($upload_dir, 0755);
            if (!is_writable($upload_dir)) {
                throw new Exception('Direktori upload tidak dapat ditulis. Silakan set permission 755 pada folder ' . $upload_dir);
            }
        }
        
        // Hapus file lama jika ada
        if (!empty($data['file_pdf'])) {
            $old_file = $upload_dir . $data['file_pdf'];
            if (file_exists($old_file)) {
                @unlink($old_file);
            }
        }
        
        // Buat nama file: treadmill_tab_ + timestamp
        $new_filename = sprintf(
            'treadmill_tab_%d_%s_%s.pdf',
            $treadmil_id,
            $no_rkm_medis,
            date('Ymd_His')
        );
        
        $new_filename = sanitizeFilename($new_filename);
        $upload_path = $upload_dir . $new_filename;
        
        if (move_uploaded_file($file_tmp, $upload_path)) {
            $update = $koneksi->prepare("UPDATE treadmill SET file_pdf = ? WHERE id = ?");
            $update->bind_param('si', $new_filename, $treadmil_id);
            
            if ($update->execute()) {
                $response = [
                    'success' => true,
                    'message' => 'File PDF berhasil diupload',
                    'filename' => $new_filename,
                    'treadmil_id' => $treadmil_id
                ];
            } else {
                if (file_exists($upload_path)) {
                    @unlink($upload_path);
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
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/json');
    
    $response = ['success' => false, 'error' => ''];
    
    try {
        if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
            throw new Exception('Token keamanan tidak valid');
        }
        
        $treadmil_id = isset($_POST['treadmil_id']) ? intval($_POST['treadmil_id']) : 0;
        
        if ($treadmil_id <= 0) {
            throw new Exception('ID tidak valid');
        }
        
        $query = $koneksi->prepare("SELECT file_pdf FROM treadmill WHERE id = ?");
        $query->bind_param('i', $treadmil_id);
        $query->execute();
        $result = $query->get_result();
        $data = $result->fetch_assoc();
        
        if ($data && !empty($data['file_pdf'])) {
            $filename = basename($data['file_pdf']);
            $upload_dir = dirname(dirname(__FILE__)) . '/uploads/treadmill_pdf/';
            $file_path = $upload_dir . $filename;
            
            if (realpath(dirname($file_path)) !== realpath($upload_dir)) {
                throw new Exception('Path file tidak valid');
            }
            
            if (file_exists($file_path)) {
                @unlink($file_path);
            }
            
            $update = $koneksi->prepare("UPDATE treadmill SET file_pdf = NULL WHERE id = ?");
            $update->bind_param('i', $treadmil_id);
            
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
// 6. PROSES DELETE DATA
// =============================================================================

if (isset($_GET['delete_id']) && isset($_GET['csrf_token'])) {
    if ($_GET['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['error'] = 'Token keamanan tidak valid';
        header("Location: input_treadmil.php?tab=hasil");
        exit;
    }
    
    $delete_id = (int)$_GET['delete_id'];
    
    try {
        $stmt = $koneksi->prepare("SELECT file_pdf, file_pdf_form FROM treadmill WHERE id = ?");
        $stmt->bind_param('i', $delete_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $data = $result->fetch_assoc();
        $stmt->close();
        
        $stmt = $koneksi->prepare("DELETE FROM treadmill WHERE id = ?");
        $stmt->bind_param('i', $delete_id);
        
        if ($stmt->execute()) {
            $upload_dir = dirname(dirname(__FILE__)) . '/uploads/treadmill_pdf/';
            if (!empty($data['file_pdf'])) {
                $pdf_path = $upload_dir . basename($data['file_pdf']);
                if (file_exists($pdf_path)) @unlink($pdf_path);
            }
            if (!empty($data['file_pdf_form'])) {
                $pdf_path = $upload_dir . basename($data['file_pdf_form']);
                if (file_exists($pdf_path)) @unlink($pdf_path);
            }
            
            $_SESSION['sukses'] = 'Data hasil treadmill berhasil dihapus';
        } else {
            throw new Exception("Error deleting record: " . $stmt->error);
        }
    } catch (Exception $e) {
        $_SESSION['error'] = 'Error: ' . $e->getMessage();
    }
    
    header("Location: input_treadmil.php?tab=hasil");
    exit;
}

// =============================================================================
// 7. PROSES EDIT DATA
// =============================================================================

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_edit'])) {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['error'] = 'Token keamanan tidak valid';
        header("Location: input_treadmil.php?tab=hasil");
        exit;
    }
    
    $edit_id = (int)$_POST['edit_id'];
    $no_rkm_medis = $_POST['no_rkm_medis'] ?? '';
    $tanggal_periksa = $_POST['tanggal_periksa'] ?? '';
    $total_duration = $_POST['total_duration'] ?? '';
    
    $mets_raw = $_POST['mets'] ?? 0;
    if (!validateMETSFormat($mets_raw)) {
        $_SESSION['error'] = 'Format METS tidak valid! Gunakan format angka titik angka (contoh: 1.0, 7.0, 10.5). Nilai harus antara 1-20.';
        header("Location: input_treadmil.php?tab=hasil");
        exit;
    }
    $mets = floatval($mets_raw);
    
    $hr_peak = $_POST['hr_peak'] ?? '';
    $reference_ecg = $_POST['reference_ecg'] ?? '';
    $fitness_classification = $_POST['fitness_classification'] ?? '';
    $functional_capacity = $_POST['functional_capacity'] ?? '';
    $hr_response = $_POST['hr_response'] ?? '';
    $bp_response = $_POST['bp_response'] ?? '';
    $hr_recovery = $_POST['hr_recovery'] ?? '';
    $chest_pain = $_POST['chest_pain'] ?? '';
    $arrhythmia = $_POST['arrhythmia'] ?? '';
    $st_changes = $_POST['st_changes'] ?? '';
    $st_changes_description = $_POST['st_changes_description'] ?? '';
    $impression = $_POST['impression'] ?? '';
    $duke_score = $_POST['duke_score'] ?? '';
    $recommendation = $_POST['recommendation'] ?? '';
    
    try {
        $stmt = $koneksi->prepare("UPDATE treadmill 
            SET tanggal_periksa = ?, 
                total_duration = ?, 
                mets = ?, 
                hr_peak = ?, 
                reference_ecg = ?, 
                fitness_classification = ?, 
                functional_capacity = ?, 
                hr_response = ?, 
                bp_response = ?, 
                hr_recovery = ?, 
                chest_pain = ?, 
                arrhythmia = ?, 
                st_changes = ?, 
                st_changes_description = ?,
                impression = ?, 
                duke_score = ?,
                recommendation = ?
            WHERE id = ?");
        
        $stmt->bind_param('ssdssssssssssssssi', 
            $tanggal_periksa,
            $total_duration,
            $mets,
            $hr_peak,
            $reference_ecg,
            $fitness_classification,
            $functional_capacity,
            $hr_response,
            $bp_response,
            $hr_recovery,
            $chest_pain,
            $arrhythmia,
            $st_changes,
            $st_changes_description,
            $impression,
            $duke_score,
            $recommendation,
            $edit_id
        );
        
        if ($stmt->execute()) {
            $_SESSION['sukses'] = 'Hasil treadmill berhasil diperbarui';
            header("Location: input_treadmil.php?tab=hasil");
            exit;
        } else {
            throw new Exception("Error updating result: " . $stmt->error);
        }
    } catch (Exception $e) {
        $_SESSION['error'] = 'Error: ' . $e->getMessage();
        header("Location: input_treadmil.php?tab=hasil");
        exit;
    }
}

// =============================================================================
// 8. PROSES INPUT DATA BARU
// =============================================================================

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_hasil'])) {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['error'] = 'Token keamanan tidak valid';
        header("Location: input_treadmil.php?tab=input");
        exit;
    }
    
    $no_rkm_medis = $_POST['no_rkm_medis'] ?? '';
    $tanggal_periksa = $_POST['tanggal_periksa'] ?? date('Y-m-d');
    $total_duration = $_POST['total_duration'] ?? '';
    
    $mets_raw = $_POST['mets'] ?? 0;
    if (!validateMETSFormat($mets_raw)) {
        $_SESSION['error'] = 'Format METS tidak valid! Gunakan format angka titik angka (contoh: 1.0, 7.0, 10.5). Nilai harus antara 1-20.';
        header("Location: input_treadmil.php?tab=input");
        exit;
    }
    $mets = floatval($mets_raw);
    
    $hr_peak = $_POST['hr_peak'] ?? '';
    $reference_ecg = $_POST['reference_ecg'] ?? '';
    $fitness_classification = $_POST['fitness_classification'] ?? '';
    $functional_capacity = $_POST['functional_capacity'] ?? '';
    $hr_response = $_POST['hr_response'] ?? '';
    $bp_response = $_POST['bp_response'] ?? '';
    $hr_recovery = $_POST['hr_recovery'] ?? '';
    $chest_pain = $_POST['chest_pain'] ?? '';
    $arrhythmia = $_POST['arrhythmia'] ?? '';
    $st_changes = $_POST['st_changes'] ?? '';
    $st_changes_description = $_POST['st_changes_description'] ?? '';
    $impression = $_POST['impression'] ?? '';
    $duke_score = $_POST['duke_score'] ?? '';
    $recommendation = $_POST['recommendation'] ?? '';
    
    // Upload PDF HASIL dari FORM INPUT (WAJIB) - menggunakan file_pdf_form
    $file_pdf_form = '';
    $has_pdf_form = false;
    
    if (isset($_FILES['file_pdf_form']) && $_FILES['file_pdf_form']['error'] == UPLOAD_ERR_OK) {
        $uploadDir = '../uploads/treadmill_pdf/';
        
        $stmt_reg = $koneksi->prepare("SELECT id FROM registrasi_mcu WHERE no_rkm_medis = ? ORDER BY tanggal DESC LIMIT 1");
        $stmt_reg->bind_param('s', $no_rkm_medis);
        $stmt_reg->execute();
        $res = $stmt_reg->get_result();
        $registrasi_mcu_id = 0;
        if ($res && $res->num_rows > 0) {
            $row = $res->fetch_assoc();
            $registrasi_mcu_id = $row['id'];
        }
        $stmt_reg->close();
        
        $upload_result = uploadPDFFile($_FILES['file_pdf_form'], 'treadmill_form', $registrasi_mcu_id, $no_rkm_medis, $uploadDir);
        
        if ($upload_result['success']) {
            $file_pdf_form = $upload_result['filename'];
            $has_pdf_form = true;
        } else {
            $_SESSION['error'] = 'Gagal upload PDF: ' . $upload_result['error'];
            header("Location: input_treadmil.php?tab=input");
            exit;
        }
    }
    
    // Validasi wajib upload PDF FORM INPUT
    if ($wajib_upload_pdf && !$has_pdf_form) {
        $_SESSION['error'] = 'File PDF HASIL Treadmill wajib diupload! Silakan pilih file PDF terlebih dahulu.';
        header("Location: input_treadmil.php?tab=input");
        exit;
    }
    
    try {
        $stmt_reg = $koneksi->prepare("SELECT id FROM registrasi_mcu WHERE no_rkm_medis = ? ORDER BY tanggal DESC LIMIT 1");
        $stmt_reg->bind_param('s', $no_rkm_medis);
        $stmt_reg->execute();
        $res = $stmt_reg->get_result();
        $registrasi_mcu_id = 0;
        if ($res && $res->num_rows > 0) {
            $row = $res->fetch_assoc();
            $registrasi_mcu_id = $row['id'];
        }
        $stmt_reg->close();
        
        $stmt = $koneksi->prepare("INSERT INTO treadmill 
            (no_rkm_medis, registrasi_mcu_id, tanggal_periksa, 
             total_duration, mets, hr_peak, reference_ecg, 
             fitness_classification, functional_capacity, 
             hr_response, bp_response, hr_recovery, 
             chest_pain, arrhythmia, st_changes, st_changes_description,
             impression, duke_score, recommendation, 
             file_pdf_form) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        
        $stmt->bind_param('sissssssssssssssssss', 
            $no_rkm_medis, 
            $registrasi_mcu_id,
            $tanggal_periksa,
            $total_duration,
            $mets,
            $hr_peak,
            $reference_ecg,
            $fitness_classification,
            $functional_capacity,
            $hr_response,
            $bp_response,
            $hr_recovery,
            $chest_pain,
            $arrhythmia,
            $st_changes,
            $st_changes_description,
            $impression,
            $duke_score,
            $recommendation,
            $file_pdf_form
        );
        
        if ($stmt->execute()) {
            $_SESSION['sukses'] = 'Hasil treadmill berhasil disimpan';
            header("Location: input_treadmil.php?tab=hasil");
            exit;
        } else {
            throw new Exception("Error saving result: " . $stmt->error);
        }
    } catch (Exception $e) {
        $_SESSION['error'] = 'Error: ' . $e->getMessage();
        header("Location: input_treadmil.php?tab=input");
        exit;
    }
}

// =============================================================================
// 9. INISIALISASI VARIABEL & QUERY
// =============================================================================

$notif = '';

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

$current_tab = $_GET['tab'] ?? 'input';

$tanggal_mulai = $_GET['tanggal_mulai'] ?? date('Y-m-d', strtotime('-1 month'));
$tanggal_selesai = $_GET['tanggal_selesai'] ?? date('Y-m-d');
$perusahaan_filter = $_GET['perusahaan'] ?? '';
$nama_filter = $_GET['nama'] ?? '';
$no_rkm_filter = $_GET['no_rkm'] ?? '';
$search = $_GET['search'] ?? '';
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = isset($_GET['limit']) && is_numeric($_GET['limit']) ? (int)$_GET['limit'] : 10;
$offset = ($page - 1) * $limit;

// Get patients who need treadmill examination
$pasien_list = [];
try {
    $query = "
        SELECT DISTINCT r.id as registrasi_id, r.no_rkm_medis, p.nm_pasien, p.no_ktp,
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan,
        r.paket_id, r.tindakan_ids, r.tanggal
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE 1=1
    ";
    
    $params = [];
    $types = '';
    
    if (!empty($tanggal_mulai)) {
        $query .= " AND r.tanggal >= ?";
        $params[] = $tanggal_mulai;
        $types .= 's';
    }
    
    if (!empty($tanggal_selesai)) {
        $query .= " AND r.tanggal <= ?";
        $params[] = $tanggal_selesai;
        $types .= 's';
    }
    
    if (!empty($perusahaan_filter)) {
        $query .= " AND pr.nama_perusahaan LIKE ?";
        $params[] = "%{$perusahaan_filter}%";
        $types .= 's';
    }
    
    if (!empty($nama_filter)) {
        $query .= " AND p.nm_pasien LIKE ?";
        $params[] = "%{$nama_filter}%";
        $types .= 's';
    }
    
    if (!empty($no_rkm_filter)) {
        $query .= " AND p.no_rkm_medis LIKE ?";
        $params[] = "%{$no_rkm_filter}%";
        $types .= 's';
    }
    
    $query .= " AND (
        r.paket_id IN (
            SELECT DISTINCT pd.paket_id 
            FROM paket_detail pd
            JOIN tindakan t ON pd.tindakan_id = t.id
            WHERE t.nama_tindakan LIKE '%Treadmil%' OR t.nama_tindakan LIKE '%Treadmill%'
        )
        OR
        EXISTS (
            SELECT 1 
            FROM tindakan t
            WHERE CONCAT(',', r.tindakan_ids, ',') LIKE CONCAT('%,', t.id, ',%')
            AND (t.nama_tindakan LIKE '%Treadmil%' OR t.nama_tindakan LIKE '%Treadmill%')
        )
    )
    AND NOT EXISTS (
        SELECT 1 FROM treadmill t
        WHERE t.no_rkm_medis = r.no_rkm_medis
        AND t.registrasi_mcu_id = r.id
    )
    ORDER BY r.tanggal DESC";
    
    $stmt = $koneksi->prepare($query);
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $pasien_list[] = $row;
        }
    }
} catch (Exception $e) {
    $notif .= '<div class="alert alert-danger">Error fetching patient data: ' . $e->getMessage() . '</div>';
}

// Get all treadmill results with pagination
$hasil_treadmill = [];
$total_rows = 0;
$total_pages = 0;

$query_count = "SELECT COUNT(*) as total FROM treadmill t 
                JOIN pasien p ON t.no_rkm_medis = p.no_rkm_medis
                JOIN registrasi_mcu rm ON t.registrasi_mcu_id = rm.id
                LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
                WHERE 1=1";

$query_hasil = "SELECT t.*, t.file_pdf, t.file_pdf_form, p.nm_pasien, p.no_ktp,
                IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
                FROM treadmill t
                JOIN pasien p ON t.no_rkm_medis = p.no_rkm_medis
                JOIN registrasi_mcu rm ON t.registrasi_mcu_id = rm.id
                LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
                WHERE 1=1";

$count_params = [];
$data_params = [];
$count_types = '';
$data_types = '';

if (!empty($search)) {
    $search_term = "%" . $search . "%";
    $query_count .= " AND (p.nm_pasien LIKE ? OR t.no_rkm_medis LIKE ? OR pr.nama_perusahaan LIKE ?)";
    $query_hasil .= " AND (p.nm_pasien LIKE ? OR t.no_rkm_medis LIKE ? OR pr.nama_perusahaan LIKE ?)";
    $count_params = [$search_term, $search_term, $search_term];
    $data_params = [$search_term, $search_term, $search_term];
    $count_types .= 'sss';
    $data_types .= 'sss';
}

if (!empty($tanggal_mulai) && !empty($tanggal_selesai)) {
    $query_count .= " AND t.tanggal_periksa BETWEEN ? AND ?";
    $query_hasil .= " AND t.tanggal_periksa BETWEEN ? AND ?";
    $count_params[] = $tanggal_mulai;
    $count_params[] = $tanggal_selesai;
    $data_params[] = $tanggal_mulai;
    $data_params[] = $tanggal_selesai;
    $count_types .= 'ss';
    $data_types .= 'ss';
}

if (!empty($perusahaan_filter)) {
    $perusahaan_term = "%{$perusahaan_filter}%";
    $query_count .= " AND pr.nama_perusahaan LIKE ?";
    $query_hasil .= " AND pr.nama_perusahaan LIKE ?";
    $count_params[] = $perusahaan_term;
    $data_params[] = $perusahaan_term;
    $count_types .= 's';
    $data_types .= 's';
}

if (!empty($nama_filter)) {
    $nama_term = "%{$nama_filter}%";
    $query_count .= " AND p.nm_pasien LIKE ?";
    $query_hasil .= " AND p.nm_pasien LIKE ?";
    $count_params[] = $nama_term;
    $data_params[] = $nama_term;
    $count_types .= 's';
    $data_types .= 's';
}

if (!empty($no_rkm_filter)) {
    $no_rkm_term = "%{$no_rkm_filter}%";
    $query_count .= " AND p.no_rkm_medis LIKE ?";
    $query_hasil .= " AND p.no_rkm_medis LIKE ?";
    $count_params[] = $no_rkm_term;
    $data_params[] = $no_rkm_term;
    $count_types .= 's';
    $data_types .= 's';
}

$query_hasil .= " ORDER BY t.tanggal_periksa DESC LIMIT ? OFFSET ?";
$data_params[] = $limit;
$data_params[] = $offset;
$data_types .= 'ii';

try {
    $count_stmt = $koneksi->prepare($query_count);
    if (!empty($count_params)) {
        $count_stmt->bind_param($count_types, ...$count_params);
    }
    $count_stmt->execute();
    $count_result = $count_stmt->get_result();
    if ($count_row = $count_result->fetch_assoc()) {
        $total_rows = $count_row['total'];
        $total_pages = ceil($total_rows / $limit);
    }
    $count_stmt->close();
    
    $stmt = $koneksi->prepare($query_hasil);
    if (!empty($data_params)) {
        $stmt->bind_param($data_types, ...$data_params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result) {
        $hasil_treadmill = $result->fetch_all(MYSQLI_ASSOC);
    }
} catch (Exception $e) {
    $notif .= '<div class="alert alert-danger">Error fetching results: ' . $e->getMessage() . '</div>';
}

$total_pasien = count($pasien_list);
$total_hasil = $total_rows;

$avg_mets = 0;
if ($total_hasil > 0) {
    $sum_mets = 0;
    foreach ($hasil_treadmill as $row) {
        $sum_mets += floatval($row['mets']);
    }
    $avg_mets = $sum_mets / $total_hasil;
}

$today = date('Y-m-d');
$today_count = 0;
foreach ($hasil_treadmill as $row) {
    if (isset($row['tanggal_periksa']) && date('Y-m-d', strtotime($row['tanggal_periksa'])) == $today) {
        $today_count++;
    }
}

// =============================================================================
// 10. INCLUDE KOMPONEN LAYOUT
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
                <h1 class="h3 mb-0 text-gray-800">Input Hasil Treadmill Stress Test</h1>
                <div class="text-muted small"><?php echo date('l, d F Y'); ?></div>
            </div>

            <?= $notif ?>

            <!-- Statistics Cards -->
            <div class="row mb-4">
                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card border-left-primary shadow h-100 py-2">
                        <div class="card-body">
                            <div class="row no-gutters align-items-center">
                                <div class="col mr-2">
                                    <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Pasien Perlu Treadmill</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800"><?= $total_pasien ?></div>
                                </div>
                                <div class="col-auto">
                                    <i class="fas fa-running fa-2x text-gray-300"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card border-left-success shadow h-100 py-2">
                        <div class="card-body">
                            <div class="row no-gutters align-items-center">
                                <div class="col mr-2">
                                    <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Hasil Treadmill</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800"><?= $total_hasil ?></div>
                                </div>
                                <div class="col-auto">
                                    <i class="fas fa-heartbeat fa-2x text-gray-300"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card border-left-info shadow h-100 py-2">
                        <div class="card-body">
                            <div class="row no-gutters align-items-center">
                                <div class="col mr-2">
                                    <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Rata-rata METS</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800"><?= number_format($avg_mets, 2) ?></div>
                                </div>
                                <div class="col-auto">
                                    <i class="fas fa-chart-line fa-2x text-gray-300"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card border-left-warning shadow h-100 py-2">
                        <div class="card-body">
                            <div class="row no-gutters align-items-center">
                                <div class="col mr-2">
                                    <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Hari Ini</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800"><?= $today_count ?></div>
                                </div>
                                <div class="col-auto">
                                    <i class="fas fa-calendar-day fa-2x text-gray-300"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <ul class="nav nav-tabs mb-4">
                <li class="nav-item">
                    <a class="nav-link <?= $current_tab === 'input' ? 'active' : '' ?>" href="#input" data-toggle="tab">
                        <i class="fas fa-edit mr-2"></i>Form Input
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $current_tab === 'hasil' ? 'active' : '' ?>" href="#hasil" data-toggle="tab">
                        <i class="fas fa-list mr-2"></i>Hasil
                    </a>
                </li>
            </ul>

            <div class="tab-content">
                <!-- Input Tab -->
                <div class="tab-pane fade <?= $current_tab === 'input' ? 'show active' : '' ?>" id="input">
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
                                <div class="form-group mr-3 mb-2">
                                    <label for="no_rkm" class="mr-2">No. RM:</label>
                                    <input type="text" name="no_rkm" class="form-control" placeholder="No. Rekam Medis" value="<?= htmlspecialchars($no_rkm_filter) ?>">
                                </div>
                                <button type="submit" class="btn btn-primary mb-2">
                                    <i class="fas fa-search mr-2"></i>Cari
                                </button>
                            </form>
                        </div>
                    </div>

                    <form method="post" id="treadmilForm" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                        
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-light">
                                <h6 class="m-0 font-weight-bold"><i class="fas fa-users mr-2"></i>Daftar Pasien yang Memerlukan Pemeriksaan Treadmill</h6>
                            </div>
                            <div class="card-body">
                                <?php if (empty($pasien_list)): ?>
                                    <div class="alert alert-success">
                                        <i class="fas fa-check-circle mr-2"></i>Tidak ada pasien yang membutuhkan input hasil treadmill dengan filter yang dipilih.
                                    </div>
                                <?php else: ?>
                                    <div class="table-responsive">
                                        <table class="table table-bordered table-hover">
                                            <thead class="thead-light">
                                                <tr>
                                                    <th class="text-center">Pilih</th>
                                                    <th>No. RM</th>
                                                    <th>Nama Pasien</th>
                                                    <th>No. KTP</th>
                                                    <th>Perusahaan</th>
                                                    <th>Tanggal Daftar</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($pasien_list as $p): ?>
                                                <tr class="patient-row">
                                                    <td class="text-center">
                                                        <input type="radio" name="no_rkm_medis" value="<?= htmlspecialchars($p['no_rkm_medis']) ?>" required
                                                            data-nama="<?= htmlspecialchars($p['nm_pasien']) ?>"
                                                            data-perusahaan="<?= htmlspecialchars($p['perusahaan']) ?>">
                                                    </td>
                                                    <td class="text-center">
                                                        <span class="badge badge-primary">
                                                            <?= htmlspecialchars($p['no_rkm_medis']) ?>
                                                        </span>
                                                    </td>
                                                    <td><?= htmlspecialchars($p['nm_pasien']) ?></td>
                                                    <td><?= htmlspecialchars($p['no_ktp']) ?></td>
                                                    <td><?= htmlspecialchars($p['perusahaan'] ?? '-') ?></td>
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
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-light">
                                <h6 class="m-0 font-weight-bold"><i class="fas fa-heartbeat mr-2"></i>Form Treadmill Stress Test</h6>
                            </div>
                            <div class="card-body">
                                <div class="row mb-4">
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label class="font-weight-bold">No. Rekam Medis <span class="text-danger">*</span></label>
                                            <input type="text" class="form-control" id="selected_no_rkm_medis" readonly>
                                            <input type="hidden" name="no_rkm_medis" id="no_rkm_medis">
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label class="font-weight-bold">Nama Pasien</label>
                                            <input type="text" class="form-control" id="nama_pasien" readonly>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label class="font-weight-bold">Perusahaan</label>
                                            <input type="text" class="form-control" id="perusahaan" readonly>
                                        </div>
                                    </div>
                                </div>

                                <div class="form-group mb-4">
                                    <label class="font-weight-bold">Tanggal Pemeriksaan <span class="text-danger">*</span></label>
                                    <input type="date" name="tanggal_periksa" class="form-control" value="<?= date('Y-m-d') ?>" required>
                                </div>

                                <div class="row mb-4">
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label class="font-weight-bold">Total Duration (MM:SS) <span class="text-danger">*</span></label>
                                            <input type="text" name="total_duration" class="form-control" placeholder="Contoh: 6:38" required>
                                            <small class="form-text text-muted">Format: Menit:Detik</small>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label class="font-weight-bold">METS <span class="text-danger">*</span></label>
                                            <input type="text" 
                                                   name="mets" 
                                                   id="mets_input" 
                                                   class="form-control" 
                                                   pattern="^\d+(\.\d+)?$"
                                                   required
                                                   placeholder="Contoh: 1.0 atau 7.0"
                                                   title="Format: angka titik angka (contoh: 1.0, 7.0, 10.5)">
                                            <small class="form-text text-muted">Metabolic Equivalents (1-20). Format: angka titik angka (contoh: 1.0, 7.0, 10.5)</small>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label class="font-weight-bold">HR Peak (bpm) <span class="text-danger">*</span></label>
                                            <input type="text" name="hr_peak" class="form-control" placeholder="Contoh: 165" required>
                                            <small class="form-text text-muted">Denyut jantung puncak</small>
                                        </div>
                                    </div>
                                </div>

                                <div class="row mb-4">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="font-weight-bold">Reference ECG <span class="text-danger">*</span></label>
                                            <input type="text" name="reference_ecg" class="form-control" required>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="font-weight-bold">Fitness Classification <span class="text-danger">*</span></label>
                                            <input type="text" name="fitness_classification" class="form-control" required>
                                        </div>
                                    </div>
                                </div>

                                <div class="row mb-4">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="font-weight-bold">Functional Capacity <span class="text-danger">*</span></label>
                                            <input type="text" name="functional_capacity" class="form-control" required>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="font-weight-bold">HR Response to Exercise <span class="text-danger">*</span></label>
                                            <input type="text" name="hr_response" class="form-control" required>
                                        </div>
                                    </div>
                                </div>

                                <div class="row mb-4">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="font-weight-bold">BP Response to Exercise <span class="text-danger">*</span></label>
                                            <input type="text" name="bp_response" class="form-control" required>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="font-weight-bold">HR Recovery Response <span class="text-danger">*</span></label>
                                            <input type="text" name="hr_recovery" class="form-control" required>
                                        </div>
                                    </div>
                                </div>

                                <div class="row mb-4">
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label class="font-weight-bold">Chest Pain <span class="text-danger">*</span></label>
                                            <select name="chest_pain" class="form-control" required>
                                                <option value="none">None</option>
                                                <option value="non-anginal">Non-anginal</option>
                                                <option value="typical angina">Typical angina</option>
                                                <option value="atypical angina">Atypical angina</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label class="font-weight-bold">Arrhythmia <span class="text-danger">*</span></label>
                                            <select name="arrhythmia" class="form-control" required>
                                                <option value="none">None</option>
                                                <option value="PVC">PVC</option>
                                                <option value="PAC">PAC</option>
                                                <option value="AF">Atrial Fibrillation</option>
                                                <option value="other">Other</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label class="font-weight-bold">ST Changes <span class="text-danger">*</span></label>
                                            <select name="st_changes" class="form-control" id="st_changes" required>
                                                <option value="none">None</option>
                                                <option value="depression">ST Depression</option>
                                                <option value="elevation">ST Elevation</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>

                                <div class="form-group mb-4" id="st_changes_desc_group" style="display: none;">
                                    <label class="font-weight-bold">Keterangan ST Changes</label>
                                    <textarea name="st_changes_description" class="form-control" rows="2" id="st_changes_description" placeholder="Jelaskan perubahan ST yang ditemukan"></textarea>
                                </div>

                                <div class="form-group mb-4">
                                    <label class="font-weight-bold">Overall Impression <span class="text-danger">*</span></label>
                                    <textarea name="impression" class="form-control" rows="3" required placeholder="Masukkan kesan keseluruhan dari tes treadmill"></textarea>
                                </div>

                                <div class="form-group mb-4">
                                    <label class="font-weight-bold">Duke Treadmill Score <span class="text-danger">*</span></label>
                                    <input type="text" name="duke_score" class="form-control" required placeholder="Skor Duke Treadmill">
                                    <small class="form-text text-muted">Contoh: +5 (Low Risk), 0 (Moderate Risk), -10 (High Risk)</small>
                                </div>

                                <div class="form-group mb-4">
                                    <label class="font-weight-bold">Recommendation <span class="text-danger">*</span></label>
                                    <textarea name="recommendation" class="form-control" rows="3" required placeholder="Masukkan rekomendasi berdasarkan hasil tes"></textarea>
                                </div>

                                <!-- ========================================= -->
                                <!-- UPLOAD PDF HASIL TREADMILL - WAJIB -->
                                <!-- ========================================= -->
                                <div class="form-group mt-4">
                                    <label class="font-weight-bold"><i class="fas fa-file-pdf mr-2 text-danger"></i>Upload PDF Record Alat Treadmill <span class="text-danger">*</span></label>
                                    <div class="custom-file">
                                        <input type="file" class="custom-file-input" id="file_pdf_form" name="file_pdf_form" accept=".pdf" required>
                                        <label class="custom-file-label" for="file_pdf_form">Pilih file PDF...</label>
                                    </div>
                                    <small class="form-text text-muted">Format: PDF, maksimal 5MB. WAJIB diupload!</small>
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

                <!-- Results Tab -->
                <div class="tab-pane fade <?= $current_tab === 'hasil' ? 'show active' : '' ?>" id="hasil">
                    <div class="card shadow-sm mb-4">
                        <div class="card-header bg-light">
                            <h6 class="m-0 font-weight-bold"><i class="fas fa-search mr-2"></i>Cari Data Treadmill</h6>
                        </div>
                        <div class="card-body">
                            <form method="get" class="row">
                                <input type="hidden" name="tab" value="hasil">
                                <div class="col-md-8 mb-3">
                                    <label class="font-weight-bold">Nama Pasien / No. RM / Perusahaan</label>
                                    <div class="input-group">
                                        <div class="input-group-prepend">
                                            <span class="input-group-text"><i class="fas fa-search"></i></span>
                                        </div>
                                        <input type="text" name="search" class="form-control" placeholder="Cari nama pasien, nomor RM, atau perusahaan" value="<?= htmlspecialchars($search) ?>">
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
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label class="font-weight-bold">Jumlah Data per Halaman</label>
                                    <select class="form-control" onchange="window.location.href='?tab=hasil&limit='+this.value+'&search=<?= urlencode($search) ?>'">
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
                            <h6 class="m-0 font-weight-bold"><i class="fas fa-list mr-2"></i>Data Hasil Treadmill Stress Test</h6>
                            <div>
                                <a href="input_treadmil.php" class="btn btn-sm btn-primary">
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
                                            <th>Tgl. Periksa</th>
                                            <th>No. RM</th>
                                            <th>Nama Pasien</th>
                                            <th>Perusahaan</th>
                                            <th class="text-center">HR Peak</th>
                                            <th class="text-center">METS</th>
                                            <th>Impression</th>
                                            <th class="text-center">PDF Record alat</th>
                                            <th class="text-center">PDF Hasil</th>
                                            <th class="text-center">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($hasil_treadmill)): ?>
                                        <tr>
                                            <td colspan="11" class="text-center py-4">
                                                <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                                                <p class="text-muted">Tidak ada data hasil treadmill</p>
                                            </td>
                                        </tr>
                                        <?php else: ?>
                                            <?php 
                                            $start_number = ($page - 1) * $limit + 1;
                                            foreach ($hasil_treadmill as $i => $row): 
                                            ?>
                                            <tr>
                                                <td class="text-center"><?= $start_number + $i ?></td>
                                                <td><?= date('d-m-Y', strtotime($row['tanggal_periksa'])) ?></td>
                                                <td class="text-center">
                                                    <span class="badge badge-primary">
                                                        <?= htmlspecialchars($row['no_rkm_medis']) ?>
                                                    </span>
                                                </td>
                                                <td><?= htmlspecialchars($row['nm_pasien']) ?></td>
                                                <td><?= htmlspecialchars($row['perusahaan'] ?? '-') ?></td>
                                                <td class="text-center"><?= htmlspecialchars($row['hr_peak']) ?> bpm</td>
                                                <td class="text-center"><?= number_format($row['mets'], 2) ?></td>
                                                <td><?= htmlspecialchars(substr($row['impression'], 0, 50)) . (strlen($row['impression']) > 50 ? '...' : '') ?></td>
                                                
                                                <!-- PDF Form Input -->
                                                <td class="text-center" id="pdf-status-form-<?= $row['id'] ?>">
                                                    <?php if (!empty($row['file_pdf_form'])): ?>
                                                        <span class="badge badge-success">
                                                            <i class="fas fa-check-circle mr-1"></i>Ada
                                                        </span>
                                                        <div class="mt-1">
                                                            <a href="../uploads/treadmill_pdf/<?= urlencode($row['file_pdf_form']) ?>" target="_blank" class="btn btn-sm btn-info" title="Lihat PDF">
                                                                <i class="fas fa-eye"></i>
                                                            </a>
                                                        </div>
                                                    <?php else: ?>
                                                        <span class="badge badge-danger">
                                                            <i class="fas fa-times-circle mr-1"></i>Tidak Ada
                                                        </span>
                                                    <?php endif; ?>
                                                </td>
                                                
                                                <!-- PDF Upload Tab Hasil - DENGAN TOMBOL UPDATE/GANTI -->
                                                <td class="text-center" id="pdf-status-tab-<?= $row['id'] ?>">
                                                    <?php if (!empty($row['file_pdf'])): ?>
                                                        <span class="badge badge-success">
                                                            <i class="fas fa-check-circle mr-1"></i>Ada
                                                        </span>
                                                        <div class="mt-1">
                                                            <a href="../uploads/treadmill_pdf/<?= urlencode($row['file_pdf']) ?>" target="_blank" class="btn btn-sm btn-info" title="Lihat PDF">
                                                                <i class="fas fa-eye"></i>
                                                            </a>
                                                            <button class="btn btn-sm btn-warning btn-update-pdf" data-id="<?= $row['id'] ?>" data-nama="<?= htmlspecialchars($row['nm_pasien']) ?>" title="Ganti PDF">
                                                                <i class="fas fa-sync-alt"></i>
                                                            </button>
                                                            <button class="btn btn-sm btn-danger btn-delete-pdf" data-id="<?= $row['id'] ?>" title="Hapus PDF">
                                                                <i class="fas fa-trash-alt"></i>
                                                            </button>
                                                        </div>
                                                    <?php else: ?>
                                                        <span class="badge badge-warning">
                                                            <i class="fas fa-exclamation-triangle mr-1"></i>Belum
                                                        </span>
                                                        <div class="mt-1">
                                                            <button class="btn btn-sm btn-primary btn-upload-pdf" data-id="<?= $row['id'] ?>" data-nama="<?= htmlspecialchars($row['nm_pasien']) ?>" title="Upload PDF">
                                                                <i class="fas fa-upload"></i> Upload
                                                            </button>
                                                        </div>
                                                    <?php endif; ?>
                                                </td>
                                                
                                                <td class="text-center">
                                                    <button class="btn btn-sm btn-info btn-detail" data-id="<?= $row['id'] ?>" title="Detail">
                                                        <i class="fas fa-eye"></i>
                                                    </button>
                                                    <button class="btn btn-sm btn-warning btn-edit" data-id="<?= $row['id'] ?>" title="Edit">
                                                        <i class="fas fa-edit"></i>
                                                    </button>
                                                    <a href="cetak_treadmill.php?registrasi_mcu_id=<?= $row['registrasi_mcu_id'] ?>" target="_blank" class="btn btn-sm btn-success" title="Cetak">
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

                            <?php if ($total_pages > 1): ?>
                            <nav aria-label="Page navigation" class="mt-4">
                                <ul class="pagination justify-content-center">
                                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                                        <a class="page-link" href="?tab=hasil&page=<?= $page-1 ?>&search=<?= urlencode($search) ?>&limit=<?= $limit ?>">
                                            <i class="fas fa-chevron-left"></i>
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
                                        <a class="page-link" href="?tab=hasil&page=<?= $page+1 ?>&search=<?= urlencode($search) ?>&limit=<?= $limit ?>">
                                            <i class="fas fa-chevron-right"></i>
                                        </a>
                                    </li>
                                </ul>
                                <div class="text-center text-muted mt-2">
                                    Menampilkan <?= count($hasil_treadmill) ?> dari <?= $total_rows ?> data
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
                    <i class="fas fa-file-pdf mr-2"></i>Upload / Ganti File PDF
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal">&times;</button>
            </div>
            <form id="uploadPdfForm" enctype="multipart/form-data">
                <div class="modal-body">
                    <input type="hidden" name="treadmil_id" id="upload_treadmil_id">
                    <input type="hidden" name="upload_pdf" value="1">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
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

<!-- Modal Detail -->
<div class="modal fade" id="detailModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title">Detail Treadmill Stress Test</h5>
                <button type="button" class="close text-white" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body" id="modalContent">
                <div class="text-center py-4">
                    <i class="fas fa-spinner fa-spin fa-2x"></i>
                    <p>Memuat data...</p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Edit -->
<div class="modal fade" id="editModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title">Edit Hasil Treadmill</h5>
                <button type="button" class="close" data-dismiss="modal">&times;</button>
            </div>
            <form method="post" id="editForm">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                <div class="modal-body" id="editModalContent">
                    <div class="text-center py-4">
                        <i class="fas fa-spinner fa-spin fa-2x"></i>
                        <p>Memuat data...</p>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button>
                    <button type="submit" name="submit_edit" class="btn btn-primary">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Delete Confirmation -->
<div class="modal fade" id="deleteModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title">Konfirmasi Hapus</h5>
                <button type="button" class="close text-white" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body">
                <p>Apakah Anda yakin ingin menghapus hasil treadmill untuk pasien <span id="deletePatientName" class="font-weight-bold"></span>?</p>
                <p class="text-danger">Tindakan ini tidak dapat dibatalkan!</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button>
                <a id="deleteConfirmBtn" href="#" class="btn btn-danger">Hapus</a>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function() {
    var csrfToken = '<?= $_SESSION['csrf_token'] ?>';
    
    // Fungsi validasi format METS
    function validateMETSFormat(value) {
        value = value.trim();
        var metsPattern = /^\d+(\.\d+)?$/;
        
        if (!metsPattern.test(value)) {
            return {
                valid: false,
                message: 'Format METS tidak valid! Gunakan format angka titik angka (contoh: 1.0, 7.0, 10.5)'
            };
        }
        
        var numValue = parseFloat(value);
        if (isNaN(numValue) || numValue < 1 || numValue > 20) {
            return {
                valid: false,
                message: 'Nilai METS harus antara 1 dan 20'
            };
        }
        
        return { valid: true, message: '' };
    }
    
    // Validasi real-time METS
    $('#mets_input').on('input', function() {
        var value = $(this).val();
        var validation = validateMETSFormat(value);
        
        $(this).removeClass('is-invalid is-valid');
        $('#mets_error').remove();
        
        if (value !== '' && !validation.valid) {
            $(this).addClass('is-invalid');
            $(this).after('<div id="mets_error" class="invalid-feedback">' + validation.message + '</div>');
        } else if (value !== '' && validation.valid) {
            $(this).addClass('is-valid');
        }
    });
    
    // Custom file input label
    $('.custom-file-input').on('change', function() {
        let fileName = $(this).val().split('\\').pop();
        $(this).next('.custom-file-label').addClass("selected").html(fileName);
    });
    
    // Select patient
    $('input[name="no_rkm_medis"]').change(function() {
        var selected = $('input[name="no_rkm_medis"]:checked');
        if (selected.length) {
            $('#selected_no_rkm_medis').val(selected.val());
            $('#no_rkm_medis').val(selected.val());
            $('#nama_pasien').val(selected.data('nama'));
            $('#perusahaan').val(selected.data('perusahaan'));
            
            $('input[name="no_rkm_medis"]').closest('tr').removeClass('selected-row');
            selected.closest('tr').addClass('selected-row');
        }
    });
    
    // ST Changes
    $('#st_changes').change(function() {
        if ($(this).val() !== 'none') {
            $('#st_changes_desc_group').show();
            $('#st_changes_description').prop('required', true);
        } else {
            $('#st_changes_desc_group').hide();
            $('#st_changes_description').prop('required', false);
        }
    });
    $('#st_changes').trigger('change');
    
    // Detail
    $(document).on('click', '.btn-detail', function() {
        var id = $(this).data('id');
        $('#detailModal').modal('show');
        $.ajax({
            url: 'detail_treadmill.php',
            type: 'GET',
            data: {id: id},
            success: function(response) {
                $('#modalContent').html(response);
            },
            error: function() {
                $('#modalContent').html('<div class="alert alert-danger">Gagal memuat data</div>');
            }
        });
    });
    
    // Edit
    $(document).on('click', '.btn-edit', function() {
        var id = $(this).data('id');
        $('#editModal').modal('show');
        $.ajax({
            url: 'edit_treadmill.php',
            type: 'GET',
            data: {id: id},
            success: function(response) {
                $('#editModalContent').html(response);
            },
            error: function() {
                $('#editModalContent').html('<div class="alert alert-danger">Gagal memuat data</div>');
            }
        });
    });
    
    // Delete data
    $(document).on('click', '.btn-delete', function() {
        var id = $(this).data('id');
        var nama = $(this).data('nama');
        $('#deletePatientName').text(nama);
        $('#deleteConfirmBtn').attr('href', '?delete_id=' + id + '&tab=hasil&csrf_token=' + csrfToken);
        $('#deleteModal').modal('show');
    });
    
    // Upload PDF modal (untuk upload baru)
    $(document).on('click', '.btn-upload-pdf', function() {
        var treadmil_id = $(this).data('id');
        var nama_pasien = $(this).data('nama');
        
        $('#upload_treadmil_id').val(treadmil_id);
        $('#upload_pasien_nama').text(nama_pasien);
        $('#pdf_file').val('');
        $('#uploadResult').html('');
        $('#uploadProgress').hide();
        $('#uploadPdfModal').modal('show');
    });
    
    // Update/Ganti PDF modal (tombol baru untuk mengganti PDF)
    $(document).on('click', '.btn-update-pdf', function() {
        var treadmil_id = $(this).data('id');
        var nama_pasien = $(this).data('nama');
        
        $('#upload_treadmil_id').val(treadmil_id);
        $('#upload_pasien_nama').text(nama_pasien);
        $('#pdf_file').val('');
        $('#uploadResult').html('');
        $('#uploadProgress').hide();
        $('#uploadPdfModal').modal('show');
    });
    
    // Submit upload PDF
    $('#uploadPdfForm').on('submit', function(e) {
        e.preventDefault();
        
        var formData = new FormData(this);
        formData.append('csrf_token', csrfToken);
        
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
            url: 'input_treadmil.php',
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    $('#uploadResult').html('<div class="alert alert-success">' + response.message + '</div>');
                    
                    // Tampilkan tombol lihat, ganti, dan hapus setelah upload sukses
                    $('#pdf-status-tab-' + response.treadmil_id).html(
                        '<span class="badge badge-success"><i class="fas fa-check-circle mr-1"></i>Ada</span>' +
                        '<div class="mt-1">' +
                            '<a href="../uploads/treadmill_pdf/' + encodeURIComponent(response.filename) + '" target="_blank" class="btn btn-sm btn-info" title="Lihat PDF">' +
                                '<i class="fas fa-eye"></i>' +
                            '</a>' +
                            '<button class="btn btn-sm btn-warning btn-update-pdf" data-id="' + response.treadmil_id + '" data-nama="' + $('#upload_pasien_nama').text() + '" title="Ganti PDF">' +
                                '<i class="fas fa-sync-alt"></i>' +
                            '</button>' +
                            '<button class="btn btn-sm btn-danger btn-delete-pdf" data-id="' + response.treadmil_id + '" title="Hapus PDF">' +
                                '<i class="fas fa-trash-alt"></i>' +
                            '</button>' +
                        '</div>'
                    );
                    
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
                $('#uploadResult').html('<div class="alert alert-danger">Terjadi kesalahan: ' + error + '</div>');
                $('#uploadProgress').hide();
                $('#btnUpload').prop('disabled', false).html('<i class="fas fa-upload mr-1"></i>Upload');
            }
        });
    });
    
    // Delete PDF
    $(document).on('click', '.btn-delete-pdf', function(e) {
        e.preventDefault();
        var treadmil_id = $(this).data('id');
        var $btn = $(this);
        
        if (confirm('Yakin ingin menghapus file PDF ini?')) {
            $.ajax({
                url: 'input_treadmil.php',
                type: 'POST',
                data: { 
                    delete_pdf: 1, 
                    treadmil_id: treadmil_id,
                    csrf_token: csrfToken
                },
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        // Cari nama pasien dari tombol upload yang ada
                        var namaPasien = $('.btn-upload-pdf[data-id="' + treadmil_id + '"]').data('nama');
                        if (!namaPasien) {
                            namaPasien = $('.btn-update-pdf[data-id="' + treadmil_id + '"]').data('nama');
                        }
                        
                        $('#pdf-status-tab-' + treadmil_id).html(
                            '<span class="badge badge-warning"><i class="fas fa-exclamation-triangle mr-1"></i>Belum</span>' +
                            '<div class="mt-1">' +
                                '<button class="btn btn-sm btn-primary btn-upload-pdf" data-id="' + treadmil_id + '" data-nama="' + (namaPasien || '') + '" title="Upload PDF">' +
                                    '<i class="fas fa-upload"></i> Upload' +
                                '</button>' +
                            '</div>'
                        );
                        alert(response.message);
                    } else {
                        alert('Gagal menghapus: ' + response.error);
                    }
                },
                error: function() {
                    alert('Terjadi kesalahan saat menghapus file');
                }
            });
        }
    });
    
    // Refresh
    $('#refreshBtn').click(function() {
        location.reload();
    });
    
    // Form submit validation
    $('#treadmilForm').on('submit', function(e) {
        if (!$('input[name="no_rkm_medis"]:checked').val()) {
            alert('Silakan pilih pasien terlebih dahulu!');
            e.preventDefault();
            return false;
        }
        
        var duration = $('input[name="total_duration"]').val();
        if (!/^\d{1,2}:\d{2}$/.test(duration)) {
            alert('Format waktu tidak valid. Gunakan format MM:SS (contoh: 6:38)');
            e.preventDefault();
            return false;
        }
        
        var parts = duration.split(':');
        var minutes = parseInt(parts[0]);
        var seconds = parseInt(parts[1]);
        if (minutes < 0 || minutes > 30 || seconds < 0 || seconds > 59) {
            alert('Durasi tidak valid. Maksimal 30 menit');
            e.preventDefault();
            return false;
        }
        
        var metsValue = $('input[name="mets"]').val();
        var metsValidation = validateMETSFormat(metsValue);
        if (!metsValidation.valid) {
            alert(metsValidation.message);
            e.preventDefault();
            return false;
        }
        
        var pdfForm = $('#file_pdf_form')[0].files[0];
        if (!pdfForm) {
            alert('File PDF HASIL Treadmill wajib diupload! Silakan pilih file PDF terlebih dahulu.');
            e.preventDefault();
            return false;
        }
        
        return true;
    });
});
</script>

<style>
.selected-row {
    background-color: #e3f2fd !important;
}
.nav-tabs .nav-link.active {
    color: #4e73df;
    background-color: #fff;
    border-color: #dee2e6 #dee2e6 #fff;
}
.pagination {
    margin-bottom: 0;
}
.page-link {
    color: #4e73df;
}
.page-item.active .page-link {
    background-color: #4e73df;
    border-color: #4e73df;
}
#st_changes_desc_group {
    display: none;
}
.custom-file-label.selected:after {
    content: "Selected";
}
input[name="mets"]:focus {
    border-color: #4e73df;
    box-shadow: 0 0 0 0.2rem rgba(78, 115, 223, 0.25);
}
input[name="mets"].is-valid {
    border-color: #1cc88a;
}
input[name="mets"].is-invalid {
    border-color: #e74a3b;
}
</style>

<?php
$koneksi->close();
?>
