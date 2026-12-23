<?php
// =============================================================================
// INPUT HASIL AUDIOMETRI - SISTEM MCU
// =============================================================================

// 1. INISIALISASI & KEAMANAN
// =============================================================================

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

$username = $_SESSION['user'] ?? 'Administrator';
$title = "Input Audiometri";
$notif = '';

// =============================================================================
// 2. KONEKSI DATABASE
// =============================================================================

include '../conf/koneksi.php';

// Verify database connection
if ($koneksi->connect_error) {
    die("Database Error: " . $koneksi->connect_error);
}

// =============================================================================
// 3. PROSES UPLOAD PDF
// =============================================================================

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['upload_pdf'])) {
    // Bersihkan semua output buffer
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/json');
    
    $response = ['success' => false, 'error' => ''];
    
    try {
        $audiometri_id = isset($_POST['audiometri_id']) ? intval($_POST['audiometri_id']) : 0;
        
        if ($audiometri_id <= 0) {
            throw new Exception('ID Audiometri tidak valid');
        }
        
        // Ambil data dari database (termasuk registrasi_mcu_id)
        $query_data = $koneksi->prepare("
            SELECT a.id, a.registrasi_mcu_id, a.no_rkm_medis, a.file_pdf, a.tanggal_periksa,
                   p.nm_pasien
            FROM audiometri a
            JOIN pasien p ON a.no_rkm_medis = p.no_rkm_medis
            WHERE a.id = ?
        ");
        $query_data->bind_param('i', $audiometri_id);
        $query_data->execute();
        $result_data = $query_data->get_result();
        
        if ($result_data->num_rows == 0) {
            throw new Exception('Data audiometri tidak ditemukan');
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
        
        $max_size = 5 * 1024 * 1024;
        if ($file_size > $max_size) {
            throw new Exception('Ukuran file maksimal 5MB');
        }
        
        // Tentukan direktori upload: var/www/html/emcu/uploads/audiometri_pdf/
        $upload_dir = dirname(dirname(__FILE__)) . '/uploads/audiometri_pdf/';
        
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
        if (!empty($data['file_pdf'])) {
            $old_file = $upload_dir . $data['file_pdf'];
            if (file_exists($old_file)) {
                unlink($old_file);
            }
        }
        
        // Buat nama file baru: audiometri_registrasiid_nomorrekammedis.pdf
        // Contoh: audiometri_519_005460.pdf
        $new_filename = sprintf(
            'audiometri_%d_%s.pdf',
            $registrasi_id,
            $no_rkm_medis
        );
        
        // Bersihkan nama file dari karakter yang tidak diinginkan
        $new_filename = preg_replace('/[^a-zA-Z0-9_.-]/', '_', $new_filename);
        
        $upload_path = $upload_dir . $new_filename;
        
        if (move_uploaded_file($file_tmp, $upload_path)) {
            $update = $koneksi->prepare("UPDATE audiometri SET file_pdf = ? WHERE id = ?");
            $update->bind_param('si', $new_filename, $audiometri_id);
            
            if ($update->execute()) {
                $response = [
                    'success' => true,
                    'message' => 'File PDF berhasil diupload',
                    'filename' => $new_filename,
                    'audiometri_id' => $audiometri_id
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
// 4. PROSES HAPUS PDF
// =============================================================================

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['delete_pdf'])) {
    // Bersihkan semua output buffer
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/json');
    
    $response = ['success' => false, 'error' => ''];
    
    try {
        $audiometri_id = isset($_POST['audiometri_id']) ? intval($_POST['audiometri_id']) : 0;
        
        if ($audiometri_id <= 0) {
            throw new Exception('ID tidak valid');
        }
        
        $query = $koneksi->prepare("SELECT file_pdf FROM audiometri WHERE id = ?");
        $query->bind_param('i', $audiometri_id);
        $query->execute();
        $result = $query->get_result();
        $data = $result->fetch_assoc();
        
        if ($data && !empty($data['file_pdf'])) {
            $upload_dir = dirname(dirname(__FILE__)) . '/uploads/audiometri_pdf/';
            $file_path = $upload_dir . $data['file_pdf'];
            
            if (file_exists($file_path)) {
                unlink($file_path);
            }
            
            $update = $koneksi->prepare("UPDATE audiometri SET file_pdf = NULL WHERE id = ?");
            $update->bind_param('i', $audiometri_id);
            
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
    $delete_id = (int)$_GET['delete_id'];
    
    try {
        // Get the pdf filename first
        $stmt = $koneksi->prepare("SELECT file_pdf FROM audiometri WHERE id = ?");
        $stmt->bind_param('i', $delete_id);
        $stmt->execute();
        $stmt->bind_result($file_pdf);
        $stmt->fetch();
        $stmt->close();
        
        // Delete the record
        $stmt = $koneksi->prepare("DELETE FROM audiometri WHERE id = ?");
        $stmt->bind_param('i', $delete_id);
        
        if ($stmt->execute()) {
            // Delete the associated PDF file if exists - using new directory
            if (!empty($file_pdf)) {
                $pdf_path = dirname(dirname(__FILE__)) . '/uploads/audiometri_pdf/' . $file_pdf;
                if (file_exists($pdf_path)) {
                    unlink($pdf_path);
                }
            }
            
            $_SESSION['success_message'] = 'Data hasil audiometri berhasil dihapus';
            // Preserve current tab and filters
            $current_tab = $_GET['tab'] ?? 'input';
            $query_params = $_GET;
            unset($query_params['delete_id']);
            $query_params['tab'] = $current_tab;
            $redirect_url = $_SERVER['PHP_SELF'] . '?' . http_build_query($query_params);
            header("Location: " . $redirect_url);
            exit;
        } else {
            throw new Exception("Error deleting record: " . $stmt->error);
        }
    } catch (Exception $e) {
        $notif = '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
    }
}

// Handle form submission for editing audiometri result
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_edit'])) {
    $edit_id = (int)$_POST['edit_id'];
    $no_rkm_medis = $_POST['no_rkm_medis'] ?? '';
    $tanggal_periksa = $_POST['tanggal_periksa'] ?? '';
    $hasil_diagnosa = $_POST['hasil_diagnosa'] ?? '';
    
    try {
        // Prepare update statement
        $stmt = $koneksi->prepare("UPDATE audiometri 
            SET no_rkm_medis = ?, 
                tanggal_periksa = ?, 
                hasil_diagnosa = ?,
                kanan_250 = ?, kanan_500 = ?, kanan_1000 = ?, kanan_2000 = ?, kanan_4000 = ?, kanan_6000 = ?, kanan_8000 = ?,
                kiri_250 = ?, kiri_500 = ?, kiri_1000 = ?, kiri_2000 = ?, kiri_4000 = ?, kiri_6000 = ?, kiri_8000 = ?,
                bc_kanan_250 = ?, bc_kanan_500 = ?, bc_kanan_1000 = ?, bc_kanan_2000 = ?, bc_kanan_4000 = ?,
                bc_kiri_250 = ?, bc_kiri_500 = ?, bc_kiri_1000 = ?, bc_kiri_2000 = ?, bc_kiri_4000 = ?
            WHERE id = ?");
        
        // Process AC values
        $kanan = []; $kiri = [];
        $frekuensi = [250, 500, 1000, 2000, 4000, 6000, 8000];
        foreach ($frekuensi as $hz) {
            $kanan[] = (int)($_POST["kanan_$hz"] ?? 0);
            $kiri[] = (int)($_POST["kiri_$hz"] ?? 0);
        }
        
        // Process BC values
        $bc_kanan = []; $bc_kiri = [];
        $frekuensi_bc = [250, 500, 1000, 2000, 4000];
        foreach ($frekuensi_bc as $hz) {
            $bc_kanan[] = (int)($_POST["bc_kanan_$hz"] ?? 0);
            $bc_kiri[] = (int)($_POST["bc_kiri_$hz"] ?? 0);
        }
        
        $params = [
            $no_rkm_medis, 
            $tanggal_periksa,
            $hasil_diagnosa,
            $kanan[0], $kanan[1], $kanan[2], $kanan[3], $kanan[4], $kanan[5], $kanan[6],
            $kiri[0], $kiri[1], $kiri[2], $kiri[3], $kiri[4], $kiri[5], $kiri[6],
            $bc_kanan[0], $bc_kanan[1], $bc_kanan[2], $bc_kanan[3], $bc_kanan[4],
            $bc_kiri[0], $bc_kiri[1], $bc_kiri[2], $bc_kiri[3], $bc_kiri[4],
            $edit_id
        ];
        
        $types = 'sss' . str_repeat('i', 24) . 'i';
        $stmt->bind_param($types, ...$params);
        
        if ($stmt->execute()) {
            $_SESSION['success_message'] = 'Hasil audiometri berhasil diperbarui';
            // Preserve filter parameters and switch to results tab
            $query_params = $_GET;
            unset($query_params['submit_edit']);
            $query_params['tab'] = 'hasil';
            $redirect_url = $_SERVER['PHP_SELF'] . '?' . http_build_query($query_params);
            header("Location: " . $redirect_url);
            exit;
        } else {
            throw new Exception("Error updating result: " . $stmt->error);
        }
    } catch (Exception $e) {
        $notif = '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
    }
}

// Handle form submission for audiometri results
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_hasil'])) {
    $no_rkm_medis = $_POST['no_rkm_medis'] ?? '';
    $nama_pasien = $_POST['nama_pasien'] ?? '';
    $tanggal_periksa = $_POST['tanggal_periksa'] ?? date('Y-m-d');
    $hasil_diagnosa = $_POST['hasil_diagnosa'] ?? '';
    
    try {
        // Get registrasi_mcu_id
        $registrasi_mcu_id = 0;
        $res = $koneksi->query("SELECT id FROM registrasi_mcu WHERE no_rkm_medis = '$no_rkm_medis' ORDER BY tanggal DESC LIMIT 1");
        if ($res && $res->num_rows > 0) {
            $row = $res->fetch_assoc();
            $registrasi_mcu_id = $row['id'];
        }
        
        // Insert into audiometri table
        $stmt = $koneksi->prepare("INSERT INTO audiometri (
            no_rkm_medis, registrasi_mcu_id, tanggal_periksa, hasil_diagnosa,
            kanan_250, kanan_500, kanan_1000, kanan_2000, kanan_4000, kanan_6000, kanan_8000,
            kiri_250, kiri_500, kiri_1000, kiri_2000, kiri_4000, kiri_6000, kiri_8000,
            bc_kanan_250, bc_kanan_500, bc_kanan_1000, bc_kanan_2000, bc_kanan_4000,
            bc_kiri_250, bc_kiri_500, bc_kiri_1000, bc_kiri_2000, bc_kiri_4000
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        
        // Process AC values
        $kanan = []; $kiri = [];
        $frekuensi = [250, 500, 1000, 2000, 4000, 6000, 8000];
        foreach ($frekuensi as $hz) {
            $kanan[] = (int)($_POST["kanan_$hz"] ?? 0);
            $kiri[] = (int)($_POST["kiri_$hz"] ?? 0);
        }
        
        // Process BC values
        $bc_kanan = []; $bc_kiri = [];
        $frekuensi_bc = [250, 500, 1000, 2000, 4000];
        foreach ($frekuensi_bc as $hz) {
            $bc_kanan[] = (int)($_POST["bc_kanan_$hz"] ?? 0);
            $bc_kiri[] = (int)($_POST["bc_kiri_$hz"] ?? 0);
        }
        
        $params = [
            $no_rkm_medis, 
            $registrasi_mcu_id,
            $tanggal_periksa,
            $hasil_diagnosa,
            $kanan[0], $kanan[1], $kanan[2], $kanan[3], $kanan[4], $kanan[5], $kanan[6],
            $kiri[0], $kiri[1], $kiri[2], $kiri[3], $kiri[4], $kiri[5], $kiri[6],
            $bc_kanan[0], $bc_kanan[1], $bc_kanan[2], $bc_kanan[3], $bc_kanan[4],
            $bc_kiri[0], $bc_kiri[1], $bc_kiri[2], $bc_kiri[3], $bc_kiri[4]
        ];
        
        $types = 'siss' . str_repeat('i', 24);
        $stmt->bind_param($types, ...$params);
        
        if ($stmt->execute()) {
            $_SESSION['success_message'] = 'Hasil audiometri berhasil disimpan';
            // Preserve filter parameters and switch to results tab
            $query_params = $_GET;
            unset($query_params['submit_hasil']);
            $query_params['tab'] = 'hasil';
            $redirect_url = $_SERVER['PHP_SELF'] . '?' . http_build_query($query_params);
            header("Location: " . $redirect_url);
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
    $notif = '<div class="alert alert-success">'.$_SESSION['success_message'].'</div>';
    unset($_SESSION['success_message']);
}

// Get current tab from URL
$current_tab = $_GET['tab'] ?? 'input';

// =============================================================================
// 4. PARAMETER FILTER & PAGINATION UNTUK TAB INPUT
// =============================================================================

// Parameter filter dengan default 10 data per halaman (untuk tab input)
$tanggal_mulai_input = $_GET['tanggal_mulai_input'] ?? date('Y-m-d', strtotime('-1 month'));
$tanggal_selesai_input = $_GET['tanggal_selesai_input'] ?? date('Y-m-d');
$perusahaan_filter_input = $_GET['perusahaan_input'] ?? '';
$nama_filter_input = $_GET['nama_input'] ?? '';
$no_rkm_filter_input = $_GET['no_rkm_input'] ?? '';
$page_input = isset($_GET['page_input']) ? (int)$_GET['page_input'] : 1;
$per_page_input = isset($_GET['per_page_input']) ? (int)$_GET['per_page_input'] : 10;
$offset_input = ($page_input - 1) * $per_page_input;

// Build WHERE conditions for patient list (tab input)
$where_conditions_input = [];
$params_input = [];
$types_input = '';

if (!empty($tanggal_mulai_input)) {
    $where_conditions_input[] = "r.tanggal >= ?";
    $params_input[] = $tanggal_mulai_input;
    $types_input .= 's';
}

if (!empty($tanggal_selesai_input)) {
    $where_conditions_input[] = "r.tanggal <= ?";
    $params_input[] = $tanggal_selesai_input;
    $types_input .= 's';
}

if (!empty($perusahaan_filter_input)) {
    $where_conditions_input[] = "pr.nama_perusahaan LIKE ?";
    $params_input[] = "%{$perusahaan_filter_input}%";
    $types_input .= 's';
}

if (!empty($nama_filter_input)) {
    $where_conditions_input[] = "p.nm_pasien LIKE ?";
    $params_input[] = "%{$nama_filter_input}%";
    $types_input .= 's';
}

if (!empty($no_rkm_filter_input)) {
    $where_conditions_input[] = "p.no_rkm_medis LIKE ?";
    $params_input[] = "%{$no_rkm_filter_input}%";
    $types_input .= 's';
}

$where_clause_input = !empty($where_conditions_input) ? "WHERE " . implode(" AND ", $where_conditions_input) : "";

// Get total count for pagination (tab input)
$count_query_input = "
    SELECT COUNT(DISTINCT r.id) as total
    FROM registrasi_mcu r
    JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
    LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
    $where_clause_input
    AND (
        r.paket_id IN (
            SELECT DISTINCT pd.paket_id 
            FROM paket_detail pd
            JOIN tindakan t ON pd.tindakan_id = t.id
            WHERE t.nama_tindakan LIKE '%Audiometri%' OR t.nama_tindakan LIKE '%Pendengaran%'
        )
        OR
        EXISTS (
            SELECT 1 FROM tindakan t
            WHERE FIND_IN_SET(t.id, r.tindakan_ids)
            AND (t.nama_tindakan LIKE '%Audiometri%' OR t.nama_tindakan LIKE '%Pendengaran%')
        )
    )
    AND NOT EXISTS (
        SELECT 1 FROM audiometri a
        WHERE a.no_rkm_medis = r.no_rkm_medis
        AND a.registrasi_mcu_id = r.id
    )
";

$stmt = $koneksi->prepare($count_query_input);
if (!empty($params_input)) {
    $stmt->bind_param($types_input, ...$params_input);
}
$stmt->execute();
$total_result_input = $stmt->get_result();
$total_row_input = $total_result_input->fetch_assoc();
$total_records_input = $total_row_input['total'];
$total_pages_input = ceil($total_records_input / $per_page_input);

// =============================================================================
// 5. PARAMETER FILTER & PAGINATION UNTUK TAB HASIL
// =============================================================================

// Parameter filter untuk tab hasil
$tanggal_mulai_hasil = $_GET['tanggal_mulai_hasil'] ?? date('Y-m-d', strtotime('-1 month'));
$tanggal_selesai_hasil = $_GET['tanggal_selesai_hasil'] ?? date('Y-m-d');
$perusahaan_filter_hasil = $_GET['perusahaan_hasil'] ?? '';
$nama_filter_hasil = $_GET['nama_hasil'] ?? '';
$no_rkm_filter_hasil = $_GET['no_rkm_hasil'] ?? '';
$sort_by = $_GET['sort_by'] ?? 'tanggal_periksa';
$sort_order = $_GET['sort_order'] ?? 'DESC';
$page_hasil = isset($_GET['page_hasil']) ? (int)$_GET['page_hasil'] : 1;
$per_page_hasil = isset($_GET['per_page_hasil']) ? (int)$_GET['per_page_hasil'] : 10;
$offset_hasil = ($page_hasil - 1) * $per_page_hasil;

// Validasi sort order
$sort_order = ($sort_order === 'ASC') ? 'ASC' : 'DESC';

// Validasi sort field
$allowed_sort_fields = ['tanggal_periksa', 'nm_pasien', 'no_rkm_medis', 'perusahaan', 'hasil_diagnosa'];
if (!in_array($sort_by, $allowed_sort_fields)) {
    $sort_by = 'tanggal_periksa';
}

// Build WHERE conditions for audiometri results
$where_conditions_hasil = [];
$params_hasil = [];
$types_hasil = '';

if (!empty($tanggal_mulai_hasil)) {
    $where_conditions_hasil[] = "a.tanggal_periksa >= ?";
    $params_hasil[] = $tanggal_mulai_hasil;
    $types_hasil .= 's';
}

if (!empty($tanggal_selesai_hasil)) {
    $where_conditions_hasil[] = "a.tanggal_periksa <= ?";
    $params_hasil[] = $tanggal_selesai_hasil;
    $types_hasil .= 's';
}

if (!empty($perusahaan_filter_hasil)) {
    $where_conditions_hasil[] = "pr.nama_perusahaan LIKE ?";
    $params_hasil[] = "%{$perusahaan_filter_hasil}%";
    $types_hasil .= 's';
}

if (!empty($nama_filter_hasil)) {
    $where_conditions_hasil[] = "p.nm_pasien LIKE ?";
    $params_hasil[] = "%{$nama_filter_hasil}%";
    $types_hasil .= 's';
}

if (!empty($no_rkm_filter_hasil)) {
    $where_conditions_hasil[] = "p.no_rkm_medis LIKE ?";
    $params_hasil[] = "%{$no_rkm_filter_hasil}%";
    $types_hasil .= 's';
}

$where_clause_hasil = !empty($where_conditions_hasil) ? "WHERE " . implode(" AND ", $where_conditions_hasil) : "";

// Get total count for audiometri results pagination
$count_query_hasil = "
    SELECT COUNT(*) as total
    FROM audiometri a
    JOIN pasien p ON a.no_rkm_medis = p.no_rkm_medis
    JOIN registrasi_mcu rm ON a.registrasi_mcu_id = rm.id
    LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
    $where_clause_hasil
";

$stmt = $koneksi->prepare($count_query_hasil);
if (!empty($params_hasil)) {
    $stmt->bind_param($types_hasil, ...$params_hasil);
}
$stmt->execute();
$total_result_hasil = $stmt->get_result();
$total_row_hasil = $total_result_hasil->fetch_assoc();
$total_records_hasil = $total_row_hasil['total'];
$total_pages_hasil = ceil($total_records_hasil / $per_page_hasil);

// =============================================================================
// 6. AMBIL DATA DARI DATABASE
// =============================================================================

// Get patient data from registrasi_mcu with company and audiometri items (tab input)
$pasien_list = [];
if ($current_tab === 'input') {
    try {
        $query_input = "
            SELECT DISTINCT r.id as registrasi_id, r.no_rkm_medis, p.nm_pasien, p.no_ktp,
            IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan,
            r.paket_id, r.tindakan_ids, r.tanggal
            FROM registrasi_mcu r
            JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
            LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
            $where_clause_input
            AND (
                r.paket_id IN (
                    SELECT DISTINCT pd.paket_id 
                    FROM paket_detail pd
                    JOIN tindakan t ON pd.tindakan_id = t.id
                    WHERE t.nama_tindakan LIKE '%Audiometri%' OR t.nama_tindakan LIKE '%Pendengaran%'
                )
                OR
                EXISTS (
                    SELECT 1 FROM tindakan t
                    WHERE FIND_IN_SET(t.id, r.tindakan_ids)
                    AND (t.nama_tindakan LIKE '%Audiometri%' OR t.nama_tindakan LIKE '%Pendengaran%')
                )
            )
            AND NOT EXISTS (
                SELECT 1 FROM audiometri a
                WHERE a.no_rkm_medis = r.no_rkm_medis
                AND a.registrasi_mcu_id = r.id
            )
            ORDER BY r.tanggal DESC
            LIMIT ? OFFSET ?
        ";
        
        $stmt = $koneksi->prepare($query_input);
        $param_types_input = $types_input . 'ii';
        $param_values_input = array_merge($params_input, [$per_page_input, $offset_input]);
        $stmt->bind_param($param_types_input, ...$param_values_input);
        $stmt->execute();
        $result_input = $stmt->get_result();
        
        if ($result_input) {
            while ($row = $result_input->fetch_assoc()) {
                $pasien_list[] = $row;
            }
        }
    } catch (Exception $e) {
        $notif .= '<div class="alert alert-danger">Error fetching patient data: ' . $e->getMessage() . '</div>';
    }
}

// Get all audiometri results for display - with pagination (tab hasil)
$hasil_audiometri = [];
if ($current_tab === 'hasil') {
    try {
        $query_hasil = "
            SELECT a.*, a.file_pdf, p.nm_pasien, p.no_ktp,
            IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
            FROM audiometri a
            JOIN pasien p ON a.no_rkm_medis = p.no_rkm_medis
            JOIN registrasi_mcu rm ON a.registrasi_mcu_id = rm.id
            LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
            $where_clause_hasil
            ORDER BY a.$sort_by $sort_order
            LIMIT ? OFFSET ?
        ";
        
        if (!empty($where_conditions_hasil)) {
            $stmt = $koneksi->prepare($query_hasil);
            $param_types_hasil = $types_hasil . 'ii';
            $param_values_hasil = array_merge($params_hasil, [$per_page_hasil, $offset_hasil]);
            $stmt->bind_param($param_types_hasil, ...$param_values_hasil);
            $stmt->execute();
            $result_hasil = $stmt->get_result();
        } else {
            $stmt = $koneksi->prepare($query_hasil);
            $stmt->bind_param('ii', $per_page_hasil, $offset_hasil);
            $stmt->execute();
            $result_hasil = $stmt->get_result();
        }
        
        if ($result_hasil) {
            $hasil_audiometri = $result_hasil->fetch_all(MYSQLI_ASSOC);
        }
    } catch (Exception $e) {
        $notif .= '<div class="alert alert-danger">Error fetching results: ' . $e->getMessage() . '</div>';
    }
}

// Frekuensi untuk audiometri
$frekuensi = [250, 500, 1000, 2000, 4000, 6000, 8000];
$frekuensi_bc = [250, 500, 1000, 2000, 4000];

// Function to build URL with current filter parameters
function build_filter_url($tab, $extra_params = []) {
    if ($tab === 'input') {
        $current_params = [
            'tab' => 'input',
            'tanggal_mulai_input' => $_GET['tanggal_mulai_input'] ?? date('Y-m-d', strtotime('-1 month')),
            'tanggal_selesai_input' => $_GET['tanggal_selesai_input'] ?? date('Y-m-d'),
            'perusahaan_input' => $_GET['perusahaan_input'] ?? '',
            'nama_input' => $_GET['nama_input'] ?? '',
            'no_rkm_input' => $_GET['no_rkm_input'] ?? '',
            'per_page_input' => $_GET['per_page_input'] ?? 10
        ];
    } else {
        $current_params = [
            'tab' => 'hasil',
            'tanggal_mulai_hasil' => $_GET['tanggal_mulai_hasil'] ?? date('Y-m-d', strtotime('-1 month')),
            'tanggal_selesai_hasil' => $_GET['tanggal_selesai_hasil'] ?? date('Y-m-d'),
            'perusahaan_hasil' => $_GET['perusahaan_hasil'] ?? '',
            'nama_hasil' => $_GET['nama_hasil'] ?? '',
            'no_rkm_hasil' => $_GET['no_rkm_hasil'] ?? '',
            'sort_by' => $_GET['sort_by'] ?? 'tanggal_periksa',
            'sort_order' => $_GET['sort_order'] ?? 'DESC',
            'per_page_hasil' => $_GET['per_page_hasil'] ?? 10
        ];
    }
    
    $merged_params = array_merge($current_params, $extra_params);
    return '?' . http_build_query($merged_params);
}

// Function to generate audiometry input fields
function generateAudiometryInput($name, $currentValue = '') {
    $value = $currentValue !== '' ? htmlspecialchars($currentValue) : '';
    return '<input type="number" name="'.$name.'" class="form-control audiometry-input" value="'.$value.'" min="-5" max="120" step="5">';
}

// =============================================================================
// 7. INCLUDE KOMPONEN LAYOUT
// =============================================================================

// Include header dulu
include 'header.php';
?>

<?php
// Include sidebar
include 'sidebar.php';
?>

<!-- Content Wrapper -->
<div id="content-wrapper" class="d-flex flex-column">
    <!-- Main Content -->
    <div id="content">
        <?php
        // Include navbar
        include 'navbar.php';
        ?>
        
        <!-- Begin Page Content -->
        <div class="container-fluid">

            <!-- Page Heading -->
            <div class="d-sm-flex align-items-center justify-content-between mb-4">
                <h1 class="h3 mb-0 text-gray-800"><i class="fas fa-hearing mr-2"></i>Input Hasil Audiometri</h1>
                <div class="text-muted small"><?php echo date('l, d F Y'); ?></div>
            </div>

            <!-- Notifications -->
            <?php if ($notif): ?>
                <div class="notification-container">
                    <?= $notif ?>
                </div>
            <?php endif; ?>

            <!-- Tabs Navigation -->
            <ul class="nav nav-tabs mb-4">
                <li class="nav-item">
                    <a class="nav-link <?= $current_tab === 'input' ? 'active' : '' ?>" href="<?= build_filter_url('input') ?>">
                        <i class="fas fa-edit mr-2"></i>Form Input
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $current_tab === 'hasil' ? 'active' : '' ?>" href="<?= build_filter_url('hasil') ?>">
                        <i class="fas fa-list mr-2"></i>Hasil
                    </a>
                </li>
            </ul>

            <!-- Tab Content -->
            <div class="tab-content">
                <!-- Tab 1: Form Input -->
                <div class="tab-pane fade <?= $current_tab === 'input' ? 'show active' : '' ?>">
                    <!-- Filter Section -->
                    <div class="card shadow mb-4">
                        <div class="card-header py-3 bg-primary text-white">
                            <h6 class="m-0 font-weight-bold"><i class="fas fa-filter mr-2"></i>Filter Pencarian Pasien</h6>
                        </div>
                        <div class="card-body">
                            <form method="get" id="filterFormInput">
                                <input type="hidden" name="tab" value="input">
                                <div class="row">
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label><i class="fas fa-calendar-start info-icon"></i>Dari Tanggal</label>
                                            <input type="date" name="tanggal_mulai_input" class="form-control" value="<?= htmlspecialchars($tanggal_mulai_input) ?>">
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label><i class="fas fa-calendar-end info-icon"></i>Sampai Tanggal</label>
                                            <input type="date" name="tanggal_selesai_input" class="form-control" value="<?= htmlspecialchars($tanggal_selesai_input) ?>">
                                        </div>
                                    </div>
                                    <div class="col-md-2">
                                        <div class="form-group">
                                            <label><i class="fas fa-building info-icon"></i>Perusahaan</label>
                                            <input type="text" name="perusahaan_input" class="form-control" value="<?= htmlspecialchars($perusahaan_filter_input) ?>" placeholder="Nama perusahaan">
                                        </div>
                                    </div>
                                    <div class="col-md-2">
                                        <div class="form-group">
                                            <label><i class="fas fa-user info-icon"></i>Nama Pasien</label>
                                            <input type="text" name="nama_input" class="form-control" value="<?= htmlspecialchars($nama_filter_input) ?>" placeholder="Nama pasien">
                                        </div>
                                    </div>
                                    <div class="col-md-2">
                                        <div class="form-group">
                                            <label><i class="fas fa-id-badge info-icon"></i>No. RM</label>
                                            <input type="text" name="no_rkm_input" class="form-control" value="<?= htmlspecialchars($no_rkm_filter_input) ?>" placeholder="No. Rekam Medis">
                                        </div>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label><i class="fas fa-list-ol info-icon"></i>Data per Halaman</label>
                                            <select name="per_page_input" class="form-control">
                                                <option value="5" <?= $per_page_input == 5 ? 'selected' : '' ?>>5</option>
                                                <option value="10" <?= $per_page_input == 10 ? 'selected' : '' ?>>10</option>
                                                <option value="25" <?= $per_page_input == 25 ? 'selected' : '' ?>>25</option>
                                                <option value="50" <?= $per_page_input == 50 ? 'selected' : '' ?>>50</option>
                                                <option value="100" <?= $per_page_input == 100 ? 'selected' : '' ?>>100</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-9">
                                        <div class="form-group d-flex align-items-end" style="height: 75px;">
                                            <button type="submit" class="btn btn-primary mr-2">
                                                <i class="fas fa-search mr-2"></i>Cari
                                            </button>
                                            <a href="?tab=input" class="btn btn-secondary mr-2">
                                                <i class="fas fa-redo mr-2"></i>Reset
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Daftar Pasien -->
                    <div class="card shadow mb-4">
                        <div class="card-header py-3 bg-primary text-white d-flex justify-content-between align-items-center">
                            <h6 class="m-0 font-weight-bold">
                                <i class="fas fa-users mr-2"></i>Daftar Pasien yang Memerlukan Pemeriksaan Audiometri
                                <span class="badge badge-light ml-2"><?= $total_records_input ?> Pasien</span>
                            </h6>
                            <button type="button" class="btn btn-light btn-sm" id="refreshPatientList">
                                <i class="fas fa-sync-alt mr-2"></i>Refresh
                            </button>
                        </div>
                        <div class="card-body">
                            <?php if (empty($pasien_list)): ?>
                                <div class="alert alert-info">
                                    <i class="fas fa-info-circle mr-2"></i>
                                    Tidak ada pasien yang membutuhkan input hasil audiometri dengan filter yang dipilih.
                                    <a href="?tab=input" class="alert-link">Hapus filter</a> untuk melihat semua pasien.
                                </div>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-bordered table-hover">
                                        <thead class="bg-light">
                                            32
                                                <th class="text-center" width="50px">Pilih</th>
                                                <th>No. RM</th>
                                                <th>Nama Pasien</th>
                                                <th>No. KTP</th>
                                                <th>Perusahaan</th>
                                                <th>Tanggal Daftar</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($pasien_list as $p): ?>
                                            <tr>
                                                <td class="text-center">
                                                    <input type="radio" name="selected_patient" value="<?= $p['no_rkm_medis'] ?>" required
                                                        data-nama="<?= htmlspecialchars($p['nm_pasien']) ?>"
                                                        data-perusahaan="<?= htmlspecialchars($p['perusahaan']) ?>"
                                                        data-registrasi-id="<?= $p['registrasi_id'] ?>">
                                                </td>
                                                <td>
                                                    <span class="badge badge-primary">
                                                        <?= htmlspecialchars($p['no_rkm_medis']) ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <strong><?= htmlspecialchars($p['nm_pasien']) ?></strong>
                                                </td>
                                                <td><?= htmlspecialchars($p['no_ktp']) ?></td>
                                                <td><?= htmlspecialchars($p['perusahaan'] ?? '-') ?></td>
                                                <td><?= !empty($p['tanggal']) ? date('d-m-Y', strtotime($p['tanggal'])) : 'N/A' ?></td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                
                                <!-- Pagination for patient list -->
                                <?php if ($total_pages_input > 1): ?>
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="dataTables_info">
                                            Menampilkan <?= count($pasien_list) ?> dari <?= $total_records_input ?> data
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <nav aria-label="Page navigation" class="float-right">
                                            <ul class="pagination pagination-sm">
                                                <?php if ($page_input > 1): ?>
                                                <li class="page-item">
                                                    <a class="page-link" href="<?= build_filter_url('input', ['page_input' => $page_input - 1]) ?>" aria-label="Previous">
                                                        <i class="fas fa-chevron-left"></i>
                                                    </a>
                                                </li>
                                                <?php else: ?>
                                                <li class="page-item disabled">
                                                    <a class="page-link" href="#" aria-label="Previous">
                                                        <i class="fas fa-chevron-left"></i>
                                                    </a>
                                                </li>
                                                <?php endif; ?>

                                                <?php
                                                $max_links = 5;
                                                $start = max(1, $page_input - floor($max_links / 2));
                                                $end = min($total_pages_input, $start + $max_links - 1);
                                                
                                                if ($start > 1): ?>
                                                    <li class="page-item">
                                                        <a class="page-link" href="<?= build_filter_url('input', ['page_input' => 1]) ?>">1</a>
                                                    </li>
                                                    <?php if ($start > 2): ?>
                                                    <li class="page-item disabled">
                                                        <a class="page-link" href="#">...</a>
                                                    </li>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                                
                                                <?php for ($i = $start; $i <= $end; $i++): ?>
                                                <li class="page-item <?= ($i == $page_input) ? 'active' : '' ?>">
                                                    <a class="page-link" href="<?= build_filter_url('input', ['page_input' => $i]) ?>"><?= $i ?></a>
                                                </li>
                                                <?php endfor; ?>
                                                
                                                <?php if ($end < $total_pages_input): ?>
                                                    <?php if ($end < $total_pages_input - 1): ?>
                                                    <li class="page-item disabled">
                                                        <a class="page-link" href="#">...</a>
                                                    </li>
                                                    <?php endif; ?>
                                                    <li class="page-item">
                                                        <a class="page-link" href="<?= build_filter_url('input', ['page_input' => $total_pages_input]) ?>"><?= $total_pages_input ?></a>
                                                    </li>
                                                <?php endif; ?>

                                                <?php if ($page_input < $total_pages_input): ?>
                                                <li class="page-item">
                                                    <a class="page-link" href="<?= build_filter_url('input', ['page_input' => $page_input + 1]) ?>" aria-label="Next">
                                                        <i class="fas fa-chevron-right"></i>
                                                    </a>
                                                </li>
                                                <?php else: ?>
                                                <li class="page-item disabled">
                                                    <a class="page-link" href="#" aria-label="Next">
                                                        <i class="fas fa-chevron-right"></i>
                                                    </a>
                                                </li>
                                                <?php endif; ?>
                                            </ul>
                                        </nav>
                                    </div>
                                </div>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Form Input Hasil Audiometri -->
                    <?php if (!empty($pasien_list)): ?>
                    <div class="card shadow mb-4">
                        <div class="card-header py-3 bg-primary text-white">
                            <h6 class="m-0 font-weight-bold"><i class="fas fa-edit mr-2"></i>Form Input Hasil Audiometri</h6>
                        </div>
                        <div class="card-body">
                            <form method="post" id="audiometriForm" novalidate>
                                <input type="hidden" name="registrasi_mcu_id" id="registrasi_mcu_id">
                                <div class="row">
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label><i class="fas fa-id-badge info-icon"></i>No. Rekam Medis</label>
                                            <input type="text" class="form-control" 
                                                   id="no_rkm_medis" 
                                                   name="no_rkm_medis" 
                                                   required readonly>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label><i class="fas fa-user info-icon"></i>Nama Pasien</label>
                                            <input type="text" class="form-control" 
                                                   id="nama_pasien" 
                                                   name="nama_pasien" 
                                                   required readonly>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label><i class="fas fa-building info-icon"></i>Perusahaan</label>
                                            <input type="text" class="form-control" 
                                                   id="perusahaan" 
                                                   readonly>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label><i class="fas fa-calendar-alt info-icon"></i>Tanggal Pemeriksaan</label>
                                            <input type="date" class="form-control" 
                                                   id="tanggal_periksa" 
                                                   name="tanggal_periksa" 
                                                   value="<?= date('Y-m-d') ?>" required>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Air Conduction Table -->
                                <div class="table-responsive mb-4">
                                    <table class="table table-bordered text-center">
                                        <thead class="bg-primary text-white">
                                            <tr>
                                                <th colspan="<?= count($frekuensi)+1 ?>" class="text-center">AIR CONDUCTION (dB HL)</th>
                                            </tr>
                                            <tr>
                                                <th>Frekuensi (Hz)</th>
                                                <?php foreach ($frekuensi as $hz): ?>
                                                <th><?= $hz ?></th>
                                                <?php endforeach; ?>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr>
                                                <td class="bg-light">Telinga Kanan (O)</td>
                                                <?php foreach ($frekuensi as $hz): ?>
                                                <td>
                                                    <input type="number" name="kanan_<?= $hz ?>" class="form-control audiometry-input" value="" min="-5" max="120" step="5">
                                                </td>
                                                <?php endforeach; ?>
                                            </tr>
                                            <tr>
                                                <td class="bg-light">Telinga Kiri (X)</td>
                                                <?php foreach ($frekuensi as $hz): ?>
                                                <td>
                                                    <input type="number" name="kiri_<?= $hz ?>" class="form-control audiometry-input" value="" min="-5" max="120" step="5">
                                                </td>
                                                <?php endforeach; ?>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>

                                <!-- Bone Conduction Table -->
                                <div class="table-responsive mb-4">
                                    <table class="table table-bordered text-center">
                                        <thead class="bg-info text-white">
                                            <tr>
                                                <th colspan="<?= count($frekuensi_bc)+1 ?>" class="text-center">BONE CONDUCTION (dB HL)</th>
                                            </tr>
                                            <tr>
                                                <th>Frekuensi (Hz)</th>
                                                <?php foreach ($frekuensi_bc as $hz): ?>
                                                <th><?= $hz ?></th>
                                                <?php endforeach; ?>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr>
                                                <td class="bg-light">Telinga Kanan (<)</td>
                                                <?php foreach ($frekuensi_bc as $hz): ?>
                                                <td>
                                                    <input type="number" name="bc_kanan_<?= $hz ?>" class="form-control audiometry-input" value="" min="-5" max="120" step="5">
                                                </td>
                                                <?php endforeach; ?>
                                            </tr>
                                            <tr>
                                                <td class="bg-light">Telinga Kiri (>)</td>
                                                <?php foreach ($frekuensi_bc as $hz): ?>
                                                <td>
                                                    <input type="number" name="bc_kiri_<?= $hz ?>" class="form-control audiometry-input" value="" min="-5" max="120" step="5">
                                                </td>
                                                <?php endforeach; ?>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                                
                                <!-- Kesan/Diagnosa -->
                                <div class="form-group mt-3">
                                    <label><i class="fas fa-sticky-note info-icon"></i>Kesan/Diagnosa</label>
                                    <textarea class="form-control" 
                                              id="hasil_diagnosa" 
                                              name="hasil_diagnosa" 
                                              rows="3"
                                              placeholder="Masukkan kesan atau diagnosa berdasarkan hasil pemeriksaan"></textarea>
                                </div>
                                
                                <div class="text-right mt-4">
                                    <button type="submit" name="submit_hasil" class="btn btn-primary">
                                        <i class="fas fa-save mr-2"></i>Simpan Hasil
                                    </button>
                                    <button type="reset" class="btn btn-secondary">
                                        <i class="fas fa-redo mr-2"></i>Reset
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
                
                <!-- Tab 2: Hasil -->
                <div class="tab-pane fade <?= $current_tab === 'hasil' ? 'show active' : '' ?>">
                    <!-- Filter Section untuk Hasil -->
                    <div class="card shadow mb-4">
                        <div class="card-header py-3 bg-primary text-white">
                            <h6 class="m-0 font-weight-bold"><i class="fas fa-filter mr-2"></i>Filter Data Hasil Audiometri</h6>
                        </div>
                        <div class="card-body">
                            <form method="get" id="filterFormHasil">
                                <input type="hidden" name="tab" value="hasil">
                                <div class="row">
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label><i class="fas fa-calendar-start info-icon"></i>Dari Tanggal</label>
                                            <input type="date" name="tanggal_mulai_hasil" class="form-control" value="<?= htmlspecialchars($tanggal_mulai_hasil) ?>">
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label><i class="fas fa-calendar-end info-icon"></i>Sampai Tanggal</label>
                                            <input type="date" name="tanggal_selesai_hasil" class="form-control" value="<?= htmlspecialchars($tanggal_selesai_hasil) ?>">
                                        </div>
                                    </div>
                                    <div class="col-md-2">
                                        <div class="form-group">
                                            <label><i class="fas fa-building info-icon"></i>Perusahaan</label>
                                            <input type="text" name="perusahaan_hasil" class="form-control" value="<?= htmlspecialchars($perusahaan_filter_hasil) ?>" placeholder="Nama perusahaan">
                                        </div>
                                    </div>
                                    <div class="col-md-2">
                                        <div class="form-group">
                                            <label><i class="fas fa-user info-icon"></i>Nama Pasien</label>
                                            <input type="text" name="nama_hasil" class="form-control" value="<?= htmlspecialchars($nama_filter_hasil) ?>" placeholder="Nama pasien">
                                        </div>
                                    </div>
                                    <div class="col-md-2">
                                        <div class="form-group">
                                            <label><i class="fas fa-id-badge info-icon"></i>No. RM</label>
                                            <input type="text" name="no_rkm_hasil" class="form-control" value="<?= htmlspecialchars($no_rkm_filter_hasil) ?>" placeholder="No. Rekam Medis">
                                        </div>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label><i class="fas fa-sort info-icon"></i>Urutkan Berdasarkan</label>
                                            <select name="sort_by" class="form-control">
                                                <option value="tanggal_periksa" <?= $sort_by == 'tanggal_periksa' ? 'selected' : '' ?>>Tanggal Periksa</option>
                                                <option value="nm_pasien" <?= $sort_by == 'nm_pasien' ? 'selected' : '' ?>>Nama Pasien</option>
                                                <option value="no_rkm_medis" <?= $sort_by == 'no_rkm_medis' ? 'selected' : '' ?>>No. RM</option>
                                                <option value="perusahaan" <?= $sort_by == 'perusahaan' ? 'selected' : '' ?>>Perusahaan</option>
                                                <option value="hasil_diagnosa" <?= $sort_by == 'hasil_diagnosa' ? 'selected' : '' ?>>Hasil Diagnosa</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label><i class="fas fa-sort-amount-down info-icon"></i>Urutan</label>
                                            <select name="sort_order" class="form-control">
                                                <option value="DESC" <?= $sort_order == 'DESC' ? 'selected' : '' ?>>Terbaru - Terlama</option>
                                                <option value="ASC" <?= $sort_order == 'ASC' ? 'selected' : '' ?>>Terlama - Terbaru</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-2">
                                        <div class="form-group">
                                            <label><i class="fas fa-list-ol info-icon"></i>Data per Halaman</label>
                                            <select name="per_page_hasil" class="form-control">
                                                <option value="5" <?= $per_page_hasil == 5 ? 'selected' : '' ?>>5</option>
                                                <option value="10" <?= $per_page_hasil == 10 ? 'selected' : '' ?>>10</option>
                                                <option value="25" <?= $per_page_hasil == 25 ? 'selected' : '' ?>>25</option>
                                                <option value="50" <?= $per_page_hasil == 50 ? 'selected' : '' ?>>50</option>
                                                <option value="100" <?= $per_page_hasil == 100 ? 'selected' : '' ?>>100</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-group d-flex align-items-end" style="height: 75px;">
                                            <button type="submit" class="btn btn-primary mr-2">
                                                <i class="fas fa-search mr-2"></i>Cari
                                            </button>
                                            <a href="?tab=hasil" class="btn btn-secondary mr-2">
                                                <i class="fas fa-redo mr-2"></i>Reset
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Daftar Hasil Audiometri -->
                    <div class="card shadow">
                        <div class="card-header py-3 bg-primary text-white d-flex justify-content-between align-items-center">
                            <h6 class="m-0 font-weight-bold">
                                <i class="fas fa-list mr-2"></i>Data Hasil Audiometri
                                <span class="badge badge-light ml-2"><?= $total_records_hasil ?> Data</span>
                            </h6>
                            <button id="refreshBtnHasil" class="btn btn-light btn-sm">
                                <i class="fas fa-sync-alt mr-2"></i>Refresh
                            </button>
                        </div>
                        <div class="card-body">
                            <?php if (empty($hasil_audiometri)): ?>
                                <div class="text-center py-4">
                                    <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                                    <p class="text-muted">Belum ada data hasil audiometri</p>
                                </div>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-bordered table-hover" id="dataTable">
                                        <thead class="bg-light">
                                            <tr>
                                                <th width="5%">No</th>
                                                <th width="10%">Tgl. Periksa</th>
                                                <th width="12%">No. RM</th>
                                                <th width="18%">Nama Pasien</th>
                                                <th width="15%">Perusahaan</th>
                                                <th width="20%">Hasil Diagnosa</th>
                                                <th width="10%">Status PDF</th>
                                                <th width="20%">Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($hasil_audiometri as $index => $row): ?>
                                            <tr>
                                                <td class="text-center"><?= ($page_hasil - 1) * $per_page_hasil + $index + 1 ?></td>
                                                <td><?= date('d-m-Y', strtotime($row['tanggal_periksa'])) ?></td>
                                                <td>
                                                    <span class="badge badge-primary">
                                                        <?= htmlspecialchars($row['no_rkm_medis']) ?>
                                                    </span>
                                                </td>
                                                <td><?= htmlspecialchars($row['nm_pasien']) ?></td>
                                                <td class="company-column"><?= htmlspecialchars($row['perusahaan'] ?? '-') ?></td>
                                                <td>
                                                    <?php if (!empty($row['hasil_diagnosa'])): ?>
                                                        <?php if (strlen($row['hasil_diagnosa']) > 50): ?>
                                                            <span title="<?= htmlspecialchars($row['hasil_diagnosa']) ?>">
                                                                <?= htmlspecialchars(substr($row['hasil_diagnosa'], 0, 50)) ?>...
                                                            </span>
                                                        <?php else: ?>
                                                            <?= htmlspecialchars($row['hasil_diagnosa']) ?>
                                                        <?php endif; ?>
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
                                                    <button class="btn btn-sm btn-info btn-detail" 
                                                            data-toggle="modal" data-target="#detailModal"
                                                            data-id="<?= $row['id'] ?>">
                                                        <i class="fas fa-eye"></i>
                                                    </button>
                                                    <a href="cetak_audiometri.php?registrasi_mcu_id=<?= $row['registrasi_mcu_id'] ?>" 
                                                       class="btn btn-sm btn-success" 
                                                       target="_blank">
                                                        <i class="fas fa-print"></i>
                                                    </a>
                                                    <button class="btn btn-sm btn-warning btn-edit" 
                                                            data-toggle="modal" data-target="#editModal"
                                                            data-id="<?= $row['id'] ?>">
                                                        <i class="fas fa-edit"></i>
                                                    </button>
                                                    <button class="btn btn-sm btn-danger btn-delete" 
                                                            data-id="<?= $row['id'] ?>" 
                                                            data-nama="<?= htmlspecialchars($row['nm_pasien']) ?>">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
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
                                                    <a href="../uploads/audiometri_pdf/<?= $row['file_pdf'] ?>" target="_blank" class="btn btn-sm btn-info" title="Lihat PDF">
                                                        <i class="fas fa-eye"></i>
                                                    </a>
                                                    <button class="btn btn-sm btn-danger btn-delete-pdf" data-id="<?= $row['id'] ?>" title="Hapus PDF">
                                                        <i class="fas fa-trash-alt"></i>
                                                    </button>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                
                                <!-- Pagination for hasil list -->
                                <?php if ($total_pages_hasil > 1): ?>
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="dataTables_info">
                                            Menampilkan <?= count($hasil_audiometri) ?> dari <?= $total_records_hasil ?> data
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <nav aria-label="Page navigation" class="float-right">
                                            <ul class="pagination pagination-sm">
                                                <?php if ($page_hasil > 1): ?>
                                                <li class="page-item">
                                                    <a class="page-link" href="<?= build_filter_url('hasil', ['page_hasil' => $page_hasil - 1]) ?>" aria-label="Previous">
                                                        <i class="fas fa-chevron-left"></i>
                                                    </a>
                                                </li>
                                                <?php else: ?>
                                                <li class="page-item disabled">
                                                    <a class="page-link" href="#" aria-label="Previous">
                                                        <i class="fas fa-chevron-left"></i>
                                                    </a>
                                                </li>
                                                <?php endif; ?>

                                                <?php
                                                $max_links = 5;
                                                $start = max(1, $page_hasil - floor($max_links / 2));
                                                $end = min($total_pages_hasil, $start + $max_links - 1);
                                                
                                                if ($start > 1): ?>
                                                    <li class="page-item">
                                                        <a class="page-link" href="<?= build_filter_url('hasil', ['page_hasil' => 1]) ?>">1</a>
                                                    </li>
                                                    <?php if ($start > 2): ?>
                                                    <li class="page-item disabled">
                                                        <a class="page-link" href="#">...</a>
                                                    </li>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                                
                                                <?php for ($i = $start; $i <= $end; $i++): ?>
                                                <li class="page-item <?= ($i == $page_hasil) ? 'active' : '' ?>">
                                                    <a class="page-link" href="<?= build_filter_url('hasil', ['page_hasil' => $i]) ?>"><?= $i ?></a>
                                                </li>
                                                <?php endfor; ?>
                                                
                                                <?php if ($end < $total_pages_hasil): ?>
                                                    <?php if ($end < $total_pages_hasil - 1): ?>
                                                    <li class="page-item disabled">
                                                        <a class="page-link" href="#">...</a>
                                                    </li>
                                                    <?php endif; ?>
                                                    <li class="page-item">
                                                        <a class="page-link" href="<?= build_filter_url('hasil', ['page_hasil' => $total_pages_hasil]) ?>"><?= $total_pages_hasil ?></a>
                                                    </li>
                                                <?php endif; ?>

                                                <?php if ($page_hasil < $total_pages_hasil): ?>
                                                <li class="page-item">
                                                    <a class="page-link" href="<?= build_filter_url('hasil', ['page_hasil' => $page_hasil + 1]) ?>" aria-label="Next">
                                                        <i class="fas fa-chevron-right"></i>
                                                    </a>
                                                </li>
                                                <?php else: ?>
                                                <li class="page-item disabled">
                                                    <a class="page-link" href="#" aria-label="Next">
                                                        <i class="fas fa-chevron-right"></i>
                                                    </a>
                                                </li>
                                                <?php endif; ?>
                                            </ul>
                                        </nav>
                                    </div>
                                </div>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <!-- /.container-fluid -->

        <?php
        // Include footer
        include 'footer.php';
        ?>
    </div>
    <!-- End of Main Content -->
</div>
<!-- End of Content Wrapper -->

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
                    <input type="hidden" name="audiometri_id" id="upload_audiometri_id">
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

<!-- Detail Modal -->
<div class="modal fade" id="detailModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title">Detail Audiometri</h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body p-0" style="height: 70vh; overflow-y: auto;">
                <div id="detailContent" class="text-center p-4">
                    <div class="spinner-border text-primary" role="status">
                        <span class="sr-only">Loading...</span>
                    </div>
                    <p class="mt-2">Memuat data...</p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">
                    <i class="fas fa-times mr-2"></i>Tutup
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Edit Modal -->
<div class="modal fade" id="editModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header bg-warning text-white">
                <h5 class="modal-title">Edit Hasil Audiometri</h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form method="post" id="editForm">
                <div class="modal-body" id="editModalContent">
                    <div class="text-center p-4">
                        <div class="spinner-border text-primary" role="status">
                            <span class="sr-only">Loading...</span>
                        </div>
                        <p class="mt-2">Memuat data...</p>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">
                        <i class="fas fa-times mr-2"></i>Batal
                    </button>
                    <button type="submit" name="submit_edit" class="btn btn-primary">
                        <i class="fas fa-save mr-2"></i>Simpan Perubahan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Delete Confirmation Modal -->
<div class="modal fade" id="deleteModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title">
                    <i class="fas fa-exclamation-triangle mr-2"></i>Konfirmasi Hapus
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <p>Apakah Anda yakin ingin menghapus hasil audiometri untuk pasien: 
                   <span id="delete_patient_name" class="font-weight-bold"></span>?</p>
                <p class="text-danger"><small>Tindakan ini tidak dapat dibatalkan.</small></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">
                    <i class="fas fa-times mr-2"></i>Batal
                </button>
                <a href="#" id="confirmDelete" class="btn btn-danger">
                    <i class="fas fa-trash mr-2"></i>Hapus
                </a>
            </div>
        </div>
    </div>
</div>

<!-- Loading Overlay -->
<div class="loading-overlay" id="loadingOverlay" style="display: none;">
    <div class="loading-spinner">
        <i class="fas fa-spinner fa-spin fa-3x"></i>
    </div>
</div>

<style>
.card-header {
    font-weight: 600;
}

.info-icon {
    color: #4e73df;
    margin-right: 8px;
}

/* Tab Styling */
.nav-tabs .nav-link {
    border: 1px solid transparent;
    border-top-left-radius: 0.35rem;
    border-top-right-radius: 0.35rem;
    transition: all 0.3s;
}

.nav-tabs .nav-link:hover {
    border-color: #e3e6f0 #e3e6f0 #dee2e6;
}

.nav-tabs .nav-link.active {
    color: #4e73df;
    background-color: #fff;
    border-color: #dee2e6 #dee2e6 #fff;
}

/* Pagination */
.pagination {
    margin-bottom: 0;
}

.page-link {
    color: #4e73df;
    border: 1px solid #ddd;
    padding: 0.375rem 0.75rem;
}

.page-item.active .page-link {
    background-color: #4e73df;
    border-color: #4e73df;
}

.page-item.disabled .page-link {
    color: #6c757d;
}

.dataTables_info {
    padding-top: 0.5rem;
    color: #6c757d;
}

/* Audiometry Input */
.audiometry-input {
    width: 70px;
    margin: 0 auto;
    text-align: center;
}

/* Responsif */
@media (max-width: 768px) {
    .table-responsive {
        font-size: 14px;
    }
    
    .table td, .table th {
        padding: 8px 5px;
    }
    
    .audiometry-input {
        width: 50px;
    }
}

.selected-row {
    background-color: #e3f2fd !important;
}

.company-column {
    max-width: 150px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.loading-overlay {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background-color: rgba(0, 0, 0, 0.7);
    display: flex;
    justify-content: center;
    align-items: center;
    z-index: 9999;
}

.loading-spinner {
    color: white;
}

.sortable {
    cursor: pointer;
}

.sortable:hover {
    background-color: #f1f1f1;
}

/* FIX Z-INDEX UNTUK SIDEBAR DAN NAVBAR */
.sidebar {
    z-index: 1030 !important;
}

.topbar {
    z-index: 1031 !important;
}

.modal {
    z-index: 1060 !important;
}

.modal-backdrop {
    z-index: 1050 !important;
}
</style>

<script>
$(document).ready(function() {
    // Pastikan sidebar dan navbar dapat diklik
    console.log("Document ready - Audiometri");
    
    // Auto close alert setelah 5 detik
    setTimeout(function() {
        $(".alert").alert('close');
    }, 5000);
    
    // Initialize DataTable dengan pengaturan yang benar
    if ($.fn.DataTable) {
        $('#dataTable').DataTable({
            "language": {
                "url": "//cdn.datatables.net/plug-ins/1.10.20/i18n/Indonesian.json"
            },
            "paging": false,
            "ordering": false,
            "searching": false,
            "info": false,
            "responsive": true
        });
    }

    // Refresh buttons
    $('#refreshPatientList').click(function() {
        const url = new URL(window.location);
        url.searchParams.set('tab', 'input');
        url.searchParams.delete('page_input');
        window.location.href = url.toString();
    });

    $('#refreshBtnHasil').click(function() {
        const url = new URL(window.location);
        url.searchParams.set('tab', 'hasil');
        url.searchParams.delete('page_hasil');
        window.location.href = url.toString();
    });

    // Prevent form submission on Enter key
    $('#audiometriForm').on('keyup keypress', function(e) {
        var keyCode = e.keyCode || e.which;
        if (keyCode === 13) {
            e.preventDefault();
            return false;
        }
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
            $('#nama_pasien').val(namaPasien);
            $('#perusahaan').val(perusahaan);
            $('#registrasi_mcu_id').val(registrasiMcuId);
            
            // Highlight selected row
            $('input[name="selected_patient"]').closest('tr').removeClass('selected-row');
            selectedRadio.closest('tr').addClass('selected-row');
        }
    });

    // Validate audiometry inputs
    $(document).on('change', '.audiometry-input', function() {
        var value = parseInt($(this).val());
        if (isNaN(value)) {
            $(this).val('');
            return;
        }
        
        // Ensure value is between -5 and 120
        if (value < -5) $(this).val(-5);
        if (value > 120) $(this).val(120);
        
        // Round to nearest multiple of 5
        var rounded = Math.round(value / 5) * 5;
        $(this).val(rounded);
    });

    // Detail button handler
    $(document).on('click', '.btn-detail', function() {
        var id = $(this).data('id');
        
        // Tampilkan loading
        $('#detailContent').html(`
            <div class="text-center p-4">
                <div class="spinner-border text-primary" role="status">
                    <span class="sr-only">Loading...</span>
                </div>
                <p class="mt-2">Memuat data...</p>
            </div>
        `);
        
        // Muat konten detail melalui AJAX
        $.ajax({
            url: 'detail_audiometri.php',
            type: 'GET',
            data: {id: id},
            success: function(response) {
                $('#detailContent').html(response);
            },
            error: function() {
                $('#detailContent').html(`
                    <div class="alert alert-danger m-4">
                        <i class="fas fa-exclamation-triangle mr-2"></i>
                        Gagal memuat data hasil audiometri. Silakan coba lagi.
                    </div>
                `);
            }
        });
    });

    // Edit button handler
    $(document).on('click', '.btn-edit', function() {
        var id = $(this).data('id');
        
        // Tampilkan loading
        $('#editModalContent').html(`
            <div class="text-center p-4">
                <div class="spinner-border text-primary" role="status">
                    <span class="sr-only">Loading...</span>
                </div>
                <p class="mt-2">Memuat data...</p>
            </div>
        `);
        
        $.ajax({
            url: 'edit_audiometri.php',
            type: 'GET',
            data: {id: id},
            success: function(response) {
                $('#editModalContent').html(response);
            },
            error: function() {
                $('#editModalContent').html(`
                    <div class="alert alert-danger m-4">
                        <i class="fas fa-exclamation-triangle mr-2"></i>
                        Gagal memuat data untuk diedit. Silakan coba lagi.
                    </div>
                `);
            }
        });
    });

    // Delete button handler
    $(document).on('click', '.btn-delete', function() {
        var id = $(this).data('id');
        var nama = $(this).data('nama');
        
        $('#delete_patient_name').text(nama);
        
        // Build delete URL with current parameters
        const url = new URL(window.location);
        url.searchParams.set('delete_id', id);
        $('#confirmDelete').attr('href', url.toString());
        
        $('#deleteModal').modal('show');
    });

    // =========================================================================
    // UPLOAD PDF FUNCTIONALITY
    // =========================================================================
    
    $(document).on('click', '.btn-upload-pdf', function() {
        var audiometri_id = $(this).data('id');
        var nama_pasien = $(this).data('nama');
        
        $('#upload_audiometri_id').val(audiometri_id);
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
            url: 'input_audiometri.php',
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    $('#uploadResult').html('<div class="alert alert-success">' + response.message + '</div>');
                    
                    var statusCell = $('#pdf-status-' + response.audiometri_id);
                    statusCell.html('<span class="badge badge-success"><i class="fas fa-check-circle mr-1"></i>Sudah Upload</span>');
                    
                    var uploadBtn = $('.btn-upload-pdf[data-id="' + response.audiometri_id + '"]');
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
    
    // Delete PDF
    $(document).on('click', '.btn-delete-pdf', function(e) {
        e.preventDefault();
        var audiometri_id = $(this).data('id');
        
        if (confirm('Yakin ingin menghapus file PDF ini?')) {
            $.ajax({
                url: 'input_audiometri.php',
                type: 'POST',
                data: { delete_pdf: 1, audiometri_id: audiometri_id },
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        $('#pdf-status-' + audiometri_id).html('<span class="badge badge-warning"><i class="fas fa-exclamation-triangle mr-1"></i>Belum Upload</span>');
                        var uploadBtn = $('.btn-upload-pdf[data-id="' + audiometri_id + '"]');
                        uploadBtn.removeClass('btn-secondary').addClass('btn-primary');
                        uploadBtn.html('<i class="fas fa-file-pdf"></i> Upload');
                        alert(response.message);
                        location.reload();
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
    
    $('#uploadPdfModal').on('hidden.bs.modal', function() {
        $('#uploadPdfForm')[0].reset();
        $('#uploadResult').html('');
        $('#uploadProgress').hide();
        $('#btnUpload').prop('disabled', false).html('<i class="fas fa-upload mr-1"></i>Upload');
    });

    // Handle per_page change
    $('select[name="per_page_input"]').change(function() {
        const form = $(this).closest('form');
        form.submit();
    });

    $('select[name="per_page_hasil"]').change(function() {
        const form = $(this).closest('form');
        form.submit();
    });

    // Show loading overlay when submitting forms
    $('form').submit(function() {
        $('#loadingOverlay').show();
        return true; // Allow form submission
    });
    
    // Hide loading overlay on page load
    $('#loadingOverlay').hide();
    
    // Debug: Check if sidebar toggler works
    $('#sidebarToggle, #sidebarToggleTop').on('click', function() {
        console.log('Sidebar toggle clicked');
        $('body').toggleClass('sidebar-toggled');
        $('.sidebar').toggleClass('toggled');
        if ($('.sidebar').hasClass('toggled')) {
            $('.sidebar .collapse').collapse('hide');
        }
    });
});
</script>

<?php
// Tutup koneksi database
$koneksi->close();
?>
