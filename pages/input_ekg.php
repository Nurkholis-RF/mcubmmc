<?php
// =============================================================================
// INPUT HASIL EKG - SISTEM MCU
// =============================================================================
$page_title = "Input Hasil EKG";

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
// 3. PROSES UPLOAD PDF (MODIFIED - DIRECTORY & FILENAME CHANGED)
// =============================================================================

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['upload_pdf'])) {
    // Bersihkan semua output buffer
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/json');
    
    $response = ['success' => false, 'error' => ''];
    
    try {
        $ekg_id = isset($_POST['ekg_id']) ? intval($_POST['ekg_id']) : 0;
        
        if ($ekg_id <= 0) {
            throw new Exception('ID EKG tidak valid');
        }
        
        // Ambil data registrasi_mcu_id dan no_rkm_medis dari database
        $query_data = $koneksi->prepare("
            SELECT e.id, e.registrasi_mcu_id, e.no_rkm_medis, e.file_pdf,
                   p.nm_pasien, e.tanggal_periksa
            FROM ekg e
            JOIN pasien p ON e.no_rkm_medis = p.no_rkm_medis
            WHERE e.id = ?
        ");
        $query_data->bind_param('i', $ekg_id);
        $query_data->execute();
        $result_data = $query_data->get_result();
        
        if ($result_data->num_rows == 0) {
            throw new Exception('Data EKG tidak ditemukan');
        }
        
        $data_ekg = $result_data->fetch_assoc();
        $registrasi_id = $data_ekg['registrasi_mcu_id'];
        $no_rkm_medis = $data_ekg['no_rkm_medis'];
        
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
        
        // --- MODIFICATION START ---
        // Tentukan direktori upload yang baru: var/www/html/emcu/uploads/ekg_pdf/
        $upload_dir = dirname(dirname(__FILE__)) . '/uploads/ekg_pdf/';
        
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
        if (!empty($data_ekg['file_pdf'])) {
            $old_file = $upload_dir . $data_ekg['file_pdf'];
            if (file_exists($old_file)) {
                unlink($old_file);
            }
        }
        
        // Buat nama file baru: ekg_registrasiid_nomorrekammedis.pdf
        // Contoh: ekg_519_005460.pdf
        $new_filename = sprintf(
            'ekg_%d_%s.pdf',
            $registrasi_id,
            $no_rkm_medis
        );
        
        // Bersihkan nama file dari karakter yang tidak diinginkan (opsional)
        $new_filename = preg_replace('/[^a-zA-Z0-9_.-]/', '_', $new_filename);
        
        $upload_path = $upload_dir . $new_filename;
        
        if (move_uploaded_file($file_tmp, $upload_path)) {
            $update = $koneksi->prepare("UPDATE ekg SET file_pdf = ? WHERE id = ?");
            $update->bind_param('si', $new_filename, $ekg_id);
            
            if ($update->execute()) {
                $response = [
                    'success' => true,
                    'message' => 'File PDF berhasil diupload',
                    'filename' => $new_filename,
                    'ekg_id' => $ekg_id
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
        // --- MODIFICATION END ---
        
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
// 4. PROSES HAPUS PDF (MODIFIED - DIRECTORY CHANGED)
// =============================================================================

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['delete_pdf'])) {
    // Bersihkan semua output buffer
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/json');
    
    $response = ['success' => false, 'error' => ''];
    
    try {
        $ekg_id = isset($_POST['ekg_id']) ? intval($_POST['ekg_id']) : 0;
        
        if ($ekg_id <= 0) {
            throw new Exception('ID tidak valid');
        }
        
        $query = $koneksi->prepare("SELECT file_pdf FROM ekg WHERE id = ?");
        $query->bind_param('i', $ekg_id);
        $query->execute();
        $result = $query->get_result();
        $data = $result->fetch_assoc();
        
        if ($data && !empty($data['file_pdf'])) {
            // Update directory to var/www/html/emcu/uploads/ekg_pdf/
            $upload_dir = dirname(dirname(__FILE__)) . '/uploads/ekg_pdf/';
            $file_path = $upload_dir . $data['file_pdf'];
            
            if (file_exists($file_path)) {
                unlink($file_path);
            }
            
            $update = $koneksi->prepare("UPDATE ekg SET file_pdf = NULL WHERE id = ?");
            $update->bind_param('i', $ekg_id);
            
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
// 5. HANDLE FORM SUBMISSIONS
// =============================================================================

// Handle delete action
if (isset($_GET['delete_id'])) {
    $delete_id = $_GET['delete_id'];
    
    try {
        // Get the image and pdf filenames first
        $stmt = $koneksi->prepare("SELECT foto_ekg, file_pdf FROM ekg WHERE id = ?");
        $stmt->bind_param('i', $delete_id);
        $stmt->execute();
        $stmt->bind_result($foto_ekg, $file_pdf);
        $stmt->fetch();
        $stmt->close();
        
        // Delete the record
        $stmt = $koneksi->prepare("DELETE FROM ekg WHERE id = ?");
        $stmt->bind_param('i', $delete_id);
        
        if ($stmt->execute()) {
            // Delete the associated image file if exists
            if (!empty($foto_ekg)) {
                $file_path = '../uploads/ekg/' . $foto_ekg;
                if (file_exists($file_path)) {
                    unlink($file_path);
                }
            }
            // Delete the associated PDF file if exists - using new directory
            if (!empty($file_pdf)) {
                $pdf_path = '../uploads/ekg_pdf/' . $file_pdf;
                if (file_exists($pdf_path)) {
                    unlink($pdf_path);
                }
            }
            
            $_SESSION['success_message'] = 'Data hasil EKG berhasil dihapus';
            header("Location: input_ekg.php?tab=hasil");
            exit;
        } else {
            throw new Exception("Error deleting record: " . $stmt->error);
        }
    } catch (Exception $e) {
        $notif = '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
    }
}

// Handle form submission for editing EKG result
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_edit'])) {
    $edit_id = $_POST['edit_id'];
    $no_rkm_medis = $_POST['no_rkm_medis'] ?? '';
    $tanggal_periksa = $_POST['tanggal_periksa'] ?? '';
    $heart_rhythm = $_POST['heart_rhythm'] ?? '';
    $hr = $_POST['hr'] ?? 0;
    $p_wave = $_POST['p_wave'] ?? '';
    $pr_interval = $_POST['pr_interval'] ?? '';
    $qrs_wave = $_POST['qrs_wave'] ?? '';
    $conclusion = $_POST['conclusion'] ?? '';
    $dokter_pemeriksa = $_POST['dokter_pemeriksa'] ?? '';
    
    // Handle file upload if a new file is provided
    $foto_ekg = $_POST['existing_foto'] ?? '';
    $processed_image = $_POST['processed_image'] ?? '';
    
    // Jika ada gambar yang diproses (rotasi/dll)
    if (!empty($processed_image)) {
        $uploadDir = '../uploads/ekg/';
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        
        // Delete old file if exists
        if (!empty($foto_ekg)) {
            $old_file_path = $uploadDir . $foto_ekg;
            if (file_exists($old_file_path)) {
                unlink($old_file_path);
            }
        }
        
        // Process the base64 image data
        $image_data = str_replace('data:image/png;base64,', '', $processed_image);
        $image_data = str_replace(' ', '+', $image_data);
        $image_data = base64_decode($image_data);
        
        $fileName = 'ekg_' . $no_rkm_medis . '_' . time() . '_edit.png';
        $targetPath = $uploadDir . $fileName;
        
        if (file_put_contents($targetPath, $image_data)) {
            $foto_ekg = $fileName;
        }
    } elseif (isset($_FILES['foto_ekg']) && $_FILES['foto_ekg']['error'] == UPLOAD_ERR_OK) {
        $uploadDir = '../uploads/ekg/';
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        
        // Delete old file if exists
        if (!empty($foto_ekg)) {
            $old_file_path = $uploadDir . $foto_ekg;
            if (file_exists($old_file_path)) {
                unlink($old_file_path);
            }
        }
        
        $fileExt = pathinfo($_FILES['foto_ekg']['name'], PATHINFO_EXTENSION);
        $fileName = 'ekg_' . $no_rkm_medis . '_' . time() . '.' . strtolower($fileExt);
        $targetPath = $uploadDir . $fileName;
        
        if (move_uploaded_file($_FILES['foto_ekg']['tmp_name'], $targetPath)) {
            $foto_ekg = $fileName;
        }
    }
    
    try {
        // Update ekg record
        $stmt = $koneksi->prepare("UPDATE ekg 
            SET no_rkm_medis = ?, 
                tanggal_periksa = ?, 
                heart_rhythm = ?, 
                hr = ?, 
                p_wave = ?, 
                pr_interval = ?, 
                qrs_wave = ?, 
                conclusion = ?, 
                foto_ekg = ?,
                dokter_pemeriksa = ?
            WHERE id = ?");
        
        $stmt->bind_param('sssissssssi', 
            $no_rkm_medis, 
            $tanggal_periksa,
            $heart_rhythm,
            $hr,
            $p_wave,
            $pr_interval,
            $qrs_wave,
            $conclusion,
            $foto_ekg,
            $dokter_pemeriksa,
            $edit_id
        );
        
        if ($stmt->execute()) {
            $_SESSION['success_message'] = 'Hasil EKG berhasil diperbarui';
            header("Location: input_ekg.php?tab=hasil");
            exit;
        } else {
            throw new Exception("Error updating result: " . $stmt->error);
        }
    } catch (Exception $e) {
        $notif = '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
    }
}

// Handle form submission for EKG results
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_hasil'])) {
    $no_rkm_medis = $_POST['no_rkm_medis'] ?? '';
    $tanggal_periksa = $_POST['tanggal_periksa'] ?? date('Y-m-d');
    $heart_rhythm = $_POST['heart_rhythm'] ?? '';
    $hr = $_POST['hr'] ?? 0;
    $p_wave = $_POST['p_wave'] ?? '';
    $pr_interval = $_POST['pr_interval'] ?? '';
    $qrs_wave = $_POST['qrs_wave'] ?? '';
    $conclusion = $_POST['conclusion'] ?? '';
    $dokter_pemeriksa = $_POST['dokter_pemeriksa'] ?? '';
    $processed_image = $_POST['processed_image'] ?? '';
    
    // Handle file upload
    $foto_ekg = '';
    if (!empty($processed_image)) {
        // Process the base64 image data
        $uploadDir = '../uploads/ekg/';
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        
        // Remove the data:image/png;base64, part
        $image_data = str_replace('data:image/png;base64,', '', $processed_image);
        $image_data = str_replace(' ', '+', $image_data);
        $image_data = base64_decode($image_data);
        
        $fileName = 'ekg_' . $no_rkm_medis . '_' . time() . '.png';
        $targetPath = $uploadDir . $fileName;
        
        if (file_put_contents($targetPath, $image_data)) {
            $foto_ekg = $fileName;
        }
    } elseif (isset($_FILES['foto_ekg']) && $_FILES['foto_ekg']['error'] == UPLOAD_ERR_OK) {
        $uploadDir = '../uploads/ekg/';
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        
        $fileExt = pathinfo($_FILES['foto_ekg']['name'], PATHINFO_EXTENSION);
        $fileName = 'ekg_' . $no_rkm_medis . '_' . time() . '.' . strtolower($fileExt);
        $targetPath = $uploadDir . $fileName;
        
        if (move_uploaded_file($_FILES['foto_ekg']['tmp_name'], $targetPath)) {
            $foto_ekg = $fileName;
        }
    }
    
    try {
        // Get registrasi_mcu_id
        $registrasi_mcu_id = 0;
        $res = $koneksi->query("SELECT id FROM registrasi_mcu WHERE no_rkm_medis = '$no_rkm_medis' ORDER BY tanggal DESC LIMIT 1");
        if ($res && $res->num_rows > 0) {
            $row = $res->fetch_assoc();
            $registrasi_mcu_id = $row['id'];
        }
        
        // Insert into ekg table
        $stmt = $koneksi->prepare("INSERT INTO ekg 
            (no_rkm_medis, registrasi_mcu_id, tanggal_periksa, 
             heart_rhythm, hr, p_wave, pr_interval, qrs_wave, conclusion, foto_ekg, dokter_pemeriksa) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        
        $stmt->bind_param('sisssssssss', 
            $no_rkm_medis, 
            $registrasi_mcu_id,
            $tanggal_periksa,
            $heart_rhythm,
            $hr,
            $p_wave,
            $pr_interval,
            $qrs_wave,
            $conclusion,
            $foto_ekg,
            $dokter_pemeriksa
        );
        
        if ($stmt->execute()) {
            $_SESSION['success_message'] = 'Hasil EKG berhasil disimpan';
            header("Location: input_ekg.php?tab=hasil");
            exit;
        } else {
            throw new Exception("Error saving result: " . $stmt->error);
        }
    } catch (Exception $e) {
        $notif = '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
    }
}

// Display success message if exists
if (isset($_SESSION['success_message'])) {
    $notif = '<div class="alert alert-success alert-dismissible fade show animate__animated animate__fadeInDown">
                <strong><i class="fas fa-check-circle mr-2"></i>Berhasil!</strong> ' . $_SESSION['success_message'] . '
                <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>';
    unset($_SESSION['success_message']);
}

// Get current tab from URL
$current_tab = $_GET['tab'] ?? 'input';

// =============================================================================
// 6. PARAMETER FILTER UNTUK TAB INPUT
// =============================================================================

$tanggal_mulai = $_GET['tanggal_mulai'] ?? date('Y-m-d', strtotime('-1 month'));
$tanggal_selesai = $_GET['tanggal_selesai'] ?? date('Y-m-d');
$perusahaan_filter = $_GET['perusahaan'] ?? '';
$nama_filter = $_GET['nama'] ?? '';
$no_rkm_filter = $_GET['no_rkm'] ?? '';

// =============================================================================
// 7. QUERY UNTUK TAB INPUT (PASIEN BELUM INPUT EKG)
// =============================================================================

$pasienList = [];
$query_pasien = "SELECT DISTINCT r.id as registrasi_id, r.no_rkm_medis, p.nm_pasien, p.no_ktp,
               IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan, r.tanggal
               FROM registrasi_mcu r 
               JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis 
               LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
               WHERE 1=1
               AND (
                   r.paket_id IN (
                       SELECT DISTINCT pd.paket_id 
                       FROM paket_detail pd
                       JOIN tindakan t ON pd.tindakan_id = t.id
                       WHERE t.nama_tindakan LIKE '%EKG%' OR t.nama_tindakan LIKE '%Elektrokardiogram%'
                   )
                   OR
                   EXISTS (
                       SELECT 1 FROM tindakan t
                       WHERE FIND_IN_SET(t.id, r.tindakan_ids)
                       AND (t.nama_tindakan LIKE '%EKG%' OR t.nama_tindakan LIKE '%Elektrokardiogram%')
                   )
               )
               AND NOT EXISTS (
                   SELECT 1 FROM ekg e
                   WHERE e.no_rkm_medis = r.no_rkm_medis
                   AND e.registrasi_mcu_id = r.id
               )";
               
$params = [];
$types = '';

if (!empty($tanggal_mulai) && !empty($tanggal_selesai)) {
    $query_pasien .= " AND r.tanggal BETWEEN ? AND ?";
    $params[] = $tanggal_mulai;
    $params[] = $tanggal_selesai;
    $types .= 'ss';
}

if (!empty($perusahaan_filter)) {
    $query_pasien .= " AND pr.nama_perusahaan LIKE ?";
    $params[] = '%' . $perusahaan_filter . '%';
    $types .= 's';
}

if (!empty($nama_filter)) {
    $query_pasien .= " AND p.nm_pasien LIKE ?";
    $params[] = '%' . $nama_filter . '%';
    $types .= 's';
}

if (!empty($no_rkm_filter)) {
    $query_pasien .= " AND p.no_rkm_medis LIKE ?";
    $params[] = '%' . $no_rkm_filter . '%';
    $types .= 's';
}

$query_pasien .= " ORDER BY r.tanggal DESC, p.nm_pasien ASC";

try {
    $stmt = $koneksi->prepare($query_pasien);
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    while ($p = $result->fetch_assoc()) {
        $pasienList[] = $p;
    }
} catch (Exception $e) {
    $notif .= '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
}

// =============================================================================
// 8. QUERY UNTUK TAB HASIL
// =============================================================================

$search = $_GET['search'] ?? '';
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = isset($_GET['limit']) && is_numeric($_GET['limit']) ? (int)$_GET['limit'] : 10;
$offset = ($page - 1) * $limit;

$query_hasil = "SELECT SQL_CALC_FOUND_ROWS e.*, e.file_pdf, p.nm_pasien, r.tanggal as tanggal_registrasi, 
                IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan, d.nama as nama_dokter
                FROM ekg e 
                JOIN pasien p ON e.no_rkm_medis = p.no_rkm_medis
                JOIN registrasi_mcu r ON e.registrasi_mcu_id = r.id
                LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
                LEFT JOIN dokter d ON e.dokter_pemeriksa = d.nik
                WHERE 1=1";

$query_count = "SELECT COUNT(*) as total FROM ekg e 
                JOIN pasien p ON e.no_rkm_medis = p.no_rkm_medis
                JOIN registrasi_mcu r ON e.registrasi_mcu_id = r.id
                LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
                WHERE 1=1";

if (!empty($search)) {
    $search_term = "%" . $search . "%";
    $query_hasil .= " AND (p.nm_pasien LIKE ? OR e.no_rkm_medis LIKE ? OR pr.nama_perusahaan LIKE ?)";
    $query_count .= " AND (p.nm_pasien LIKE ? OR e.no_rkm_medis LIKE ? OR pr.nama_perusahaan LIKE ?)";
}

$query_hasil .= " ORDER BY e.tanggal_periksa DESC LIMIT ? OFFSET ?";

$hasilEKG = [];
$total_rows = 0;
$total_pages = 0;

try {
    $count_stmt = $koneksi->prepare($query_count);
    if (!empty($search)) {
        $count_stmt->bind_param('sss', $search_term, $search_term, $search_term);
    }
    $count_stmt->execute();
    $count_result = $count_stmt->get_result();
    if ($count_row = $count_result->fetch_assoc()) {
        $total_rows = $count_row['total'];
        $total_pages = ceil($total_rows / $limit);
    }
    
    $stmt = $koneksi->prepare($query_hasil);
    if (!empty($search)) {
        $stmt->bind_param('sssii', $search_term, $search_term, $search_term, $limit, $offset);
    } else {
        $stmt->bind_param('ii', $limit, $offset);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    while ($h = $result->fetch_assoc()) {
        $hasilEKG[] = $h;
    }
} catch (Exception $e) {
    $notif .= '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
}

// Get list of doctors
$dokter_list = [];
try {
    $result = $koneksi->query("SELECT nik, nama FROM dokter ORDER BY nama");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $dokter_list[] = $row;
        }
    }
} catch (Exception $e) {
    $notif .= '<div class="alert alert-danger">Error fetching doctor data: ' . $e->getMessage() . '</div>';
}

include 'header.php';
include 'sidebar.php';
?>

<!-- Content Wrapper -->
<div id="content-wrapper" class="d-flex flex-column">
    <div id="content">
        <?php include 'navbar.php'; ?>
        
        <div class="container-fluid">
            <div class="d-sm-flex align-items-center justify-content-between mb-4">
                <h1 class="h3 mb-0 text-gray-800"><i class="fas fa-heartbeat mr-2"></i>Input Hasil Elektrokardiogram (EKG)</h1>
                <div class="text-muted small"><?php echo date('l, d F Y'); ?></div>
            </div>

            <?= $notif ?>

            <ul class="nav nav-tabs mb-4">
                <li class="nav-item">
                    <a class="nav-link <?= (!isset($_GET['tab']) || $_GET['tab'] == 'input') ? 'active' : '' ?>" href="#input" data-toggle="tab">
                        <i class="fas fa-edit mr-2"></i>Form Input
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= (isset($_GET['tab']) && $_GET['tab'] == 'hasil') ? 'active' : '' ?>" href="#hasil" data-toggle="tab">
                        <i class="fas fa-list mr-2"></i>Hasil
                    </a>
                </li>
            </ul>

            <div class="tab-content">
                <!-- Input Tab -->
                <div class="tab-pane fade <?= (!isset($_GET['tab']) || $_GET['tab'] == 'input') ? 'show active' : '' ?>" id="input">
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

                    <form method="post" id="ekgForm" enctype="multipart/form-data">
                        <input type="hidden" name="no_rkm_medis" id="no_rkm_medis">
                        <input type="hidden" name="registrasi_mcu_id" id="registrasi_mcu_id">
                        <input type="hidden" name="processed_image" id="processed_image">
                        
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-light">
                                <h6 class="m-0 font-weight-bold"><i class="fas fa-user mr-2"></i>Pilih Pasien</h6>
                            </div>
                            <div class="card-body">
                                <?php if (empty($pasienList)): ?>
                                    <div class="alert alert-success">
                                        <i class="fas fa-check-circle mr-2"></i>Tidak ada pasien yang memerlukan pemeriksaan EKG. Semua pasien sudah melakukan pemeriksaan.
                                    </div>
                                <?php else: ?>
                                    <div class="table-responsive">
                                        <table class="table table-bordered table-hover">
                                            <thead class="thead-light">
                                                32
                                                    <th class="text-center">Pilih</th>
                                                    <th>No. RM</th>
                                                    <th>Nama Pasien</th>
                                                    <th>No. KTP</th>
                                                    <th>Perusahaan</th>
                                                    <th>Tanggal Daftar</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($pasienList as $p): ?>
                                                <tr>
                                                    <td class="text-center">
                                                        <input type="radio" name="selected_patient" value="<?= htmlspecialchars($p['no_rkm_medis']) ?>" 
                                                               data-nama="<?= htmlspecialchars($p['nm_pasien']) ?>"
                                                               data-perusahaan="<?= htmlspecialchars($p['perusahaan']) ?>"
                                                               data-registrasi-id="<?= $p['registrasi_id'] ?>"
                                                               data-no_rkm_medis="<?= htmlspecialchars($p['no_rkm_medis']) ?>" required>
                                                    </td>
                                                    <td class="text-center">
                                                        <span class="badge badge-primary">
                                                            <?= htmlspecialchars($p['no_rkm_medis']) ?>
                                                        </span>
                                                    </td>
                                                    <td><?= htmlspecialchars($p['nm_pasien']) ?></td>
                                                    <td><?= htmlspecialchars($p['no_ktp']) ?></td>
                                                    <td><?= htmlspecialchars($p['perusahaan'] ?? '-') ?></td>
                                                    <td><?= date('d-m-Y', strtotime($p['tanggal'])) ?></td>
                                                </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <?php if (!empty($pasienList)): ?>
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-light">
                                <h6 class="m-0 font-weight-bold"><i class="fas fa-file-medical mr-2"></i>Form Input Hasil EKG</h6>
                            </div>
                            <div class="card-body">
                                <div class="form-group">
                                    <label class="font-weight-bold">Tanggal Pemeriksaan <span class="text-danger">*</span></label>
                                    <input type="date" name="tanggal_periksa" class="form-control" value="<?= date('Y-m-d') ?>" required>
                                </div>

                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="font-weight-bold">Dokter Pemeriksa <span class="text-danger">*</span></label>
                                            <select name="dokter_pemeriksa" class="form-control" required>
                                                <option value="">-- Pilih Dokter --</option>
                                                <?php foreach ($dokter_list as $dokter): ?>
                                                    <option value="<?= htmlspecialchars($dokter['nik']) ?>">
                                                        <?= htmlspecialchars($dokter['nama']) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="font-weight-bold">Heart Rate (HR) <span class="text-danger">*</span></label>
                                            <div class="input-group">
                                                <input type="number" name="hr" class="form-control" placeholder="Masukkan heart rate" required>
                                                <div class="input-group-append">
                                                    <span class="input-group-text">bpm</span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="font-weight-bold">Heart Rhythm <span class="text-danger">*</span></label>
                                            <input type="text" name="heart_rhythm" class="form-control" placeholder="Masukkan heart rhythm" required>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="font-weight-bold">P Wave <span class="text-danger">*</span></label>
                                            <input type="text" name="p_wave" class="form-control" placeholder="Masukkan P wave" required>
                                        </div>
                                    </div>
                                </div>

                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="font-weight-bold">PR Interval <span class="text-danger">*</span></label>
                                            <input type="text" name="pr_interval" class="form-control" placeholder="Masukkan PR interval" required>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="font-weight-bold">QRS Wave <span class="text-danger">*</span></label>
                                            <input type="text" name="qrs_wave" class="form-control" placeholder="Masukkan QRS wave" required>
                                        </div>
                                    </div>
                                </div>

                                <div class="form-group">
                                    <label class="font-weight-bold">Conclusion <span class="text-danger">*</span></label>
                                    <input type="text" name="conclusion" class="form-control" placeholder="Masukkan conclusion" required>
                                </div>

                                <!-- Foto Hasil EKG -->
                                <div class="form-group mt-3">
                                    <label class="font-weight-bold"><i class="fas fa-image mr-2"></i>Foto Hasil EKG</label>
                                    <div class="custom-file">
                                        <input type="file" class="custom-file-input" id="foto_ekg" name="foto_ekg" accept="image/*">
                                        <label class="custom-file-label" for="foto_ekg">Pilih file...</label>
                                    </div>
                                    <small class="form-text text-muted">Format: JPG/PNG, maksimal 2MB</small>
                                    
                                    <!-- Preview Gambar -->
                                    <div class="mt-2">
                                        <img id="imagePreview" src="#" alt="Preview Gambar" class="img-fluid d-none" style="max-height: 200px;">
                                    </div>
                                    
                                    <!-- Tombol untuk rotasi -->
                                    <div id="simpleEditControls" class="mt-2 d-none">
                                        <button type="button" class="btn btn-sm btn-outline-primary" id="simpleRotateLeft">
                                            <i class="fas fa-undo"></i> Putar Kiri
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-primary" id="simpleRotateRight">
                                            <i class="fas fa-redo"></i> Putar Kanan
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-danger" id="removeImage">
                                            <i class="fas fa-times"></i> Hapus Gambar
                                        </button>
                                    </div>
                                </div>

                                <div class="d-flex justify-content-between">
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
                <div class="tab-pane fade <?= (isset($_GET['tab']) && $_GET['tab'] == 'hasil') ? 'show active' : '' ?>" id="hasil">
                    <div class="card shadow-sm mb-4">
                        <div class="card-header bg-light">
                            <h6 class="m-0 font-weight-bold"><i class="fas fa-search mr-2"></i>Cari Data EKG</h6>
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
                                    <small class="form-text text-muted">Masukkan kata kunci untuk mencari data EKG</small>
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
                            <h6 class="m-0 font-weight-bold"><i class="fas fa-list mr-2"></i>Data Hasil EKG</h6>
                            <div>
                                <a href="input_ekg.php" class="btn btn-sm btn-primary">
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
                                        32
                                            <th class="text-center">No</th>
                                            <th>Tgl. Periksa</th>
                                            <th>No. RM</th>
                                            <th>Nama Pasien</th>
                                            <th>Perusahaan</th>
                                            <th class="text-center">HR (bpm)</th>
                                            <th class="text-center">Heart Rhythm</th>
                                            <th class="text-center">Foto</th>
                                            <th class="text-center">Status PDF</th>
                                            <th class="text-center">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($hasilEKG)): ?>
                                            <tr>
                                                <td colspan="10" class="text-center py-4">
                                                    <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                                                    <p class="text-muted"><?= !empty($search) ? 'Tidak ada data yang sesuai dengan pencarian' : 'Tidak ada data hasil EKG' ?></p>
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
                                            foreach ($hasilEKG as $i => $row): 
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
                                                <td class="text-center"><?= htmlspecialchars($row['hr']) ?></td>
                                                <td><?= htmlspecialchars($row['heart_rhythm']) ?></td>
                                                <td class="text-center">
                                                    <?php if (!empty($row['foto_ekg'])): ?>
                                                        <button class="btn btn-sm btn-info btn-view-image" data-image="<?= htmlspecialchars($row['foto_ekg']) ?>">
                                                            <i class="fas fa-image"></i>
                                                        </button>
                                                    <?php else: ?>
                                                        <span class="text-muted">-</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="text-center" id="pdf-status-<?= $row['id'] ?>">
                                                    <?php if (!empty($row['file_pdf'])): ?>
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
                                                    <button class="btn btn-sm btn-info btn-detail" data-id="<?= $row['id'] ?>" title="Detail">
                                                        <i class="fas fa-eye"></i>
                                                    </button>
                                                    <a href="cetak_ekg.php?registrasi_mcu_id=<?= $row['registrasi_mcu_id'] ?>" target="_blank" class="btn btn-sm btn-success" title="Cetak">
                                                        <i class="fas fa-print"></i>
                                                    </a>
                                                    <button class="btn btn-sm btn-warning btn-edit" data-id="<?= $row['id'] ?>" title="Edit">
                                                        <i class="fas fa-edit"></i>
                                                    </button>
                                                    <a href="input_ekg.php?delete_id=<?= $row['id'] ?>&tab=hasil" class="btn btn-sm btn-danger" title="Hapus" onclick="return confirm('Yakin ingin menghapus data ini?')">
                                                        <i class="fas fa-trash"></i>
                                                    </a>
                                                    <button class="btn btn-sm <?= !empty($row['file_pdf']) ? 'btn-secondary' : 'btn-primary' ?> btn-upload-pdf" 
                                                            data-id="<?= $row['id'] ?>" 
                                                            data-nama="<?= htmlspecialchars($row['nm_pasien']) ?>"
                                                            title="<?= !empty($row['file_pdf']) ? 'Upload Ulang PDF' : 'Upload PDF' ?>">
                                                        <i class="fas fa-file-pdf"></i>
                                                        <?php if (empty($row['file_pdf'])): ?>
                                                            Upload
                                                        <?php else: ?>
                                                            Update
                                                        <?php endif; ?>
                                                    </button>
                                                    <?php if (!empty($row['file_pdf'])): ?>
                                                    <a href="../uploads/ekg_pdf/<?= $row['file_pdf'] ?>" target="_blank" class="btn btn-sm btn-info" title="Lihat PDF">
                                                        <i class="fas fa-eye"></i>
                                                    </a>
                                                    <button class="btn btn-sm btn-danger btn-delete-pdf" data-id="<?= $row['id'] ?>" title="Hapus PDF">
                                                        <i class="fas fa-trash-alt"></i>
                                                    </button>
                                                    <?php endif; ?>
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
                                    Menampilkan <?= count($hasilEKG) ?> dari <?= $total_rows ?> data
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

<!-- Detail Modal -->
<div class="modal fade" id="detailModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title">
                    <i class="fas fa-info-circle mr-2"></i>Detail Hasil EKG
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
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

<!-- Edit Modal -->
<div class="modal fade" id="editModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header bg-warning text-white">
                <h5 class="modal-title">
                    <i class="fas fa-edit mr-2"></i>Edit Hasil EKG
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body" id="editModalContent">
                <div class="text-center py-4">
                    <i class="fas fa-spinner fa-spin fa-2x"></i>
                    <p>Memuat data...</p>
                </div>
            </div>
        </div>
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
                    <input type="hidden" name="ekg_id" id="upload_ekg_id">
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

<!-- Modal Image -->
<div class="modal fade" id="imageModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title">Foto Hasil EKG</h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body text-center">
                <img id="modalImage" src="" class="img-fluid" alt="Foto EKG" style="max-height: 70vh;">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function() {
    $('#refreshBtn').click(function() {
        location.reload();
    });

    // Custom file input label
    $('.custom-file-input').on('change', function() {
        let fileName = $(this).val().split('\\').pop();
        $(this).next('.custom-file-label').addClass("selected").html(fileName);
    });

    // Auto-fill patient data when selected
    $('input[name="selected_patient"]').change(function() {
        var selectedRadio = $('input[name="selected_patient"]:checked');
        if (selectedRadio.length > 0) {
            var noRkmMedis = selectedRadio.val();
            var namaPasien = selectedRadio.data('nama');
            var perusahaan = selectedRadio.data('perusahaan');
            var registrasiMcuId = selectedRadio.data('registrasi-id');
            
            $('#no_rkm_medis').val(noRkmMedis);
            $('#nama_pasien_display').val(namaPasien);
            $('#perusahaan_display').val(perusahaan);
            $('#registrasi_mcu_id').val(registrasiMcuId);
            
            // Highlight selected row
            $('input[name="selected_patient"]').closest('tr').removeClass('selected-row');
            selectedRadio.closest('tr').addClass('selected-row');
        }
    });

    // Variabel untuk rotasi gambar
    let currentRotation = 0;
    let currentImageSrc = '';

    // Image preview handler
    $('#foto_ekg').change(function() {
        if (this.files && this.files[0]) {
            var reader = new FileReader();
            
            reader.onload = function(e) {
                currentRotation = 0;
                currentImageSrc = e.target.result;
                $('#imagePreview').attr('src', currentImageSrc).removeClass('d-none');
                $('#simpleEditControls').removeClass('d-none');
            }
            
            reader.readAsDataURL(this.files[0]);
        }
    });

    // Rotasi gambar ke kiri
    $('#simpleRotateLeft').click(function() {
        currentRotation -= 90;
        rotateImage();
    });

    // Rotasi gambar ke kanan
    $('#simpleRotateRight').click(function() {
        currentRotation += 90;
        rotateImage();
    });

    // Fungsi untuk merotasi gambar
    function rotateImage() {
        if (currentImageSrc) {
            var canvas = document.createElement('canvas');
            var ctx = canvas.getContext('2d');
            var img = new Image();
            
            img.onload = function() {
                if (currentRotation % 180 === 0) {
                    canvas.width = img.width;
                    canvas.height = img.height;
                } else {
                    canvas.width = img.height;
                    canvas.height = img.width;
                }
                
                ctx.clearRect(0, 0, canvas.width, canvas.height);
                ctx.translate(canvas.width / 2, canvas.height / 2);
                ctx.rotate(currentRotation * Math.PI / 180);
                ctx.drawImage(img, -img.width / 2, -img.height / 2);
                
                var rotatedImage = canvas.toDataURL();
                $('#imagePreview').attr('src', rotatedImage);
                $('#processed_image').val(rotatedImage);
            };
            
            img.src = currentImageSrc;
        }
    }

    // Hapus gambar
    $('#removeImage').click(function() {
        $('#imagePreview').attr('src', '#').addClass('d-none');
        $('#simpleEditControls').addClass('d-none');
        $('#foto_ekg').val('');
        $('.custom-file-label').text('Pilih file...');
        $('#processed_image').val('');
        currentImageSrc = '';
        currentRotation = 0;
    });

    // Detail button handler
    $(document).on('click', '.btn-detail', function() {
        var id = $(this).data('id');
        $('#detailModal').modal('show');
        
        $.ajax({
            url: 'detail_ekg.php',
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

    // Edit button handler
    $(document).on('click', '.btn-edit', function() {
        var id = $(this).data('id');
        $('#editModal').modal('show');
        
        $.ajax({
            url: 'edit_ekg.php',
            type: 'GET',
            data: {id: id},
            success: function(response) {
                $('#editModalContent').html(response);
            },
            error: function() {
                $('#editModalContent').html('<div class="alert alert-danger">Gagal memuat data untuk diedit</div>');
            }
        });
    });

    // View image handler
    $(document).on('click', '.btn-view-image', function() {
        var imageName = $(this).data('image');
        $('#modalImage').attr('src', '../uploads/ekg/' + imageName);
        $('#imageModal').modal('show');
    });

    // =========================================================================
    // UPLOAD PDF FUNCTIONALITY (MODIFIED - DIRECTORY & FILENAME UPDATED)
    // =========================================================================
    
    $(document).on('click', '.btn-upload-pdf', function() {
        var ekg_id = $(this).data('id');
        var nama_pasien = $(this).data('nama');
        
        $('#upload_ekg_id').val(ekg_id);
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
            url: 'input_ekg.php',
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    $('#uploadResult').html('<div class="alert alert-success">' + response.message + '</div>');
                    
                    var statusCell = $('#pdf-status-' + response.ekg_id);
                    if (statusCell.length === 0) {
                        statusCell = $('#pdf-status-' + $('#upload_ekg_id').val());
                    }
                    statusCell.html('<span class="badge badge-success"><i class="fas fa-check-circle mr-1"></i>Sudah Upload</span>');
                    
                    var uploadBtn = $('.btn-upload-pdf[data-id="' + $('#upload_ekg_id').val() + '"]');
                    uploadBtn.removeClass('btn-primary').addClass('btn-secondary');
                    uploadBtn.html('<i class="fas fa-file-pdf"></i> Update');
                    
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
        var ekg_id = $(this).data('id');
        
        if (confirm('Yakin ingin menghapus file PDF ini?')) {
            $.ajax({
                url: 'input_ekg.php',
                type: 'POST',
                data: { delete_pdf: 1, ekg_id: ekg_id },
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        var statusCell = $('#pdf-status-' + ekg_id);
                        statusCell.html('<span class="badge badge-warning"><i class="fas fa-exclamation-triangle mr-1"></i>Belum Upload</span>');
                        
                        var uploadBtn = $('.btn-upload-pdf[data-id="' + ekg_id + '"]');
                        uploadBtn.removeClass('btn-secondary').addClass('btn-primary');
                        uploadBtn.html('<i class="fas fa-file-pdf"></i> Upload');
                        
                        var actionCell = uploadBtn.closest('td');
                        actionCell.find('.btn-info[href*="uploads/ekg_pdf/"], .btn-delete-pdf').remove();
                        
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

<style>
.card-header {
    font-weight: 600;
}

.selected-row {
    background-color: #e3f2fd !important;
}

#imagePreview {
    max-width: 100%;
    max-height: 200px;
    border: 1px solid #ddd;
    border-radius: 5px;
    padding: 5px;
    background-color: #f8f9fa;
}

.nav-tabs .nav-link {
    border: 1px solid transparent;
    border-top-left-radius: 0.35rem;
    border-top-right-radius: 0.35rem;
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
</style>

<?php
$koneksi->close();
?>
