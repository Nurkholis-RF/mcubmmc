<?php
// =============================================================================
// INPUT HASIL LABORATORIUM - SISTEM MCU
// =============================================================================

// 1. INISIALISASI & KEAMANAN
// =============================================================================

// Enable error reporting untuk debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Setting keamanan dasar session
ini_set('session.cookie_httponly', 1);
ini_set('session.use_only_cookies', 1);

// Start session
session_start();

// Cek login dan role
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// Ambil data admin
$admin_data = $_SESSION['user'];
$admin_nama = $admin_data['nama'] ?? 'Administrator';

// Inisialisasi notifikasi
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
// 3. PROSES UPLOAD PDF (AJAX) - LABORATORIUM
// =============================================================================

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['upload_pdf_laboratorium'])) {
    // Bersihkan semua output buffer
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/json');
    
    $response = ['success' => false, 'error' => ''];
    
    try {
        $laboratorium_id = isset($_POST['laboratorium_id']) ? intval($_POST['laboratorium_id']) : 0;
        
        if ($laboratorium_id <= 0) {
            throw new Exception('ID Laboratorium tidak valid');
        }
        
        // Ambil data registrasi_mcu_id dan no_rekam_medis dari database
        $query_data = $koneksi->prepare("
            SELECT h.id, h.registrasi_mcu_id, h.no_rekam_medis, h.file_pdf,
                   h.nama_pasien, h.tanggal_periksa
            FROM hasil_laboratorium h
            WHERE h.id = ?
        ");
        $query_data->bind_param('i', $laboratorium_id);
        $query_data->execute();
        $result_data = $query_data->get_result();
        
        if ($result_data->num_rows == 0) {
            throw new Exception('Data Laboratorium tidak ditemukan');
        }
        
        $data_lab = $result_data->fetch_assoc();
        $registrasi_id = $data_lab['registrasi_mcu_id'];
        $no_rekam_medis = $data_lab['no_rekam_medis'];
        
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
        
        // Tentukan direktori upload PDF: var/www/html/emcu/uploads/laboratorium_pdf/
        $upload_dir = dirname(dirname(__FILE__)) . '/uploads/laboratorium_pdf/';
        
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
        if (!empty($data_lab['file_pdf'])) {
            $old_file = $upload_dir . $data_lab['file_pdf'];
            if (file_exists($old_file)) {
                unlink($old_file);
            }
        }
        
        // Buat nama file baru: laboratorium_registrasiid_nomorrekammedis.pdf
        // Contoh: laboratorium_519_005460.pdf
        $new_filename = sprintf(
            'laboratorium_%d_%s.pdf',
            $registrasi_id,
            $no_rekam_medis
        );
        
        // Bersihkan nama file dari karakter yang tidak diinginkan
        $new_filename = preg_replace('/[^a-zA-Z0-9_.-]/', '_', $new_filename);
        
        $upload_path = $upload_dir . $new_filename;
        
        if (move_uploaded_file($file_tmp, $upload_path)) {
            $update = $koneksi->prepare("UPDATE hasil_laboratorium SET file_pdf = ? WHERE id = ?");
            $update->bind_param('si', $new_filename, $laboratorium_id);
            
            if ($update->execute()) {
                $response = [
                    'success' => true,
                    'message' => 'File PDF berhasil diupload',
                    'filename' => $new_filename,
                    'laboratorium_id' => $laboratorium_id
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
// 4. PROSES HAPUS PDF (AJAX) - LABORATORIUM
// =============================================================================

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['delete_pdf_laboratorium'])) {
    // Bersihkan semua output buffer
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/json');
    
    $response = ['success' => false, 'error' => ''];
    
    try {
        $laboratorium_id = isset($_POST['laboratorium_id']) ? intval($_POST['laboratorium_id']) : 0;
        
        if ($laboratorium_id <= 0) {
            throw new Exception('ID tidak valid');
        }
        
        $query = $koneksi->prepare("SELECT file_pdf FROM hasil_laboratorium WHERE id = ?");
        $query->bind_param('i', $laboratorium_id);
        $query->execute();
        $result = $query->get_result();
        $data = $result->fetch_assoc();
        
        if ($data && !empty($data['file_pdf'])) {
            // Update directory to var/www/html/emcu/uploads/laboratorium_pdf/
            $upload_dir = dirname(dirname(__FILE__)) . '/uploads/laboratorium_pdf/';
            $file_path = $upload_dir . $data['file_pdf'];
            
            if (file_exists($file_path)) {
                unlink($file_path);
            }
            
            $update = $koneksi->prepare("UPDATE hasil_laboratorium SET file_pdf = NULL WHERE id = ?");
            $update->bind_param('i', $laboratorium_id);
            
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
// 5. HANDLE FORM SUBMISSIONS - PERBAIKAN UTAMA
// =============================================================================

// Handle form submission for new examination type
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_new_type'])) {
    $new_type = trim($_POST['new_type_name'] ?? '');
    
    if (!empty($new_type)) {
        try {
            // Check if type already exists
            $stmt = $koneksi->prepare("SELECT COUNT(*) FROM template_laboratorium WHERE jenis_pemeriksaan = ?");
            $stmt->bind_param('s', $new_type);
            $stmt->execute();
            $stmt->bind_result($count);
            $stmt->fetch();
            $stmt->close();
            
            if ($count == 0) {
                // Insert new type with a default parameter
                $default_param = "Parameter " . $new_type;
                $default_nilai_rujukan = "Silakan sesuaikan";
                $default_satuan = "-";
                
                $stmt = $koneksi->prepare("INSERT INTO template_laboratorium 
                    (jenis_pemeriksaan, parameter, nilai_rujukan, satuan) 
                    VALUES (?, ?, ?, ?)");
                $stmt->bind_param('ssss', $new_type, $default_param, $default_nilai_rujukan, $default_satuan);
                
                if ($stmt->execute()) {
                    $_SESSION['success_message'] = 'Jenis pemeriksaan baru berhasil ditambahkan';
                    header("Location: ".$_SERVER['PHP_SELF']);
                    exit;
                } else {
                    throw new Exception("Error adding new type: " . $stmt->error);
                }
                $stmt->close();
            } else {
                $notif = '<div class="alert alert-warning">Jenis pemeriksaan sudah ada</div>';
            }
        } catch (Exception $e) {
            $notif = '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
        }
    } else {
        $notif = '<div class="alert alert-warning">Nama jenis pemeriksaan tidak boleh kosong</div>';
    }
}

// Handle form submission for lab results - DENGAN PDF
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_hasil'])) {
    error_log("DEBUG: Form submit_hasil dipanggil");
    
    // Basic data
    $registrasi_mcu_id = $_POST['registrasi_mcu_id'] ?? null;
    $no_rekam_medis = $_POST['no_rekam_medis'] ?? '';
    $nama_pasien = $_POST['nama_pasien'] ?? '';
    $tanggal_periksa = $_POST['tanggal_periksa'] ?? date('Y-m-d');
    $catatan = $_POST['catatan'] ?? '';
    $petugas_input = $_POST['petugas_input'] ?? '';
    
    // Variabel untuk PDF
    $pdf_filename = '';
    
    // Proses upload file PDF jika ada
    if (isset($_FILES['pdf_file']) && $_FILES['pdf_file']['error'] == UPLOAD_ERR_OK) {
        $pdf_tmp = $_FILES['pdf_file']['tmp_name'];
        $pdf_name = $_FILES['pdf_file']['name'];
        $pdf_size = $_FILES['pdf_file']['size'];
        $pdf_ext = strtolower(pathinfo($pdf_name, PATHINFO_EXTENSION));
        
        if ($pdf_ext === 'pdf') {
            $max_size = 5 * 1024 * 1024;
            if ($pdf_size <= $max_size) {
                // Tentukan direktori upload PDF
                $pdf_upload_dir = dirname(dirname(__FILE__)) . '/uploads/laboratorium_pdf/';
                
                if (!file_exists($pdf_upload_dir)) {
                    mkdir($pdf_upload_dir, 0777, true);
                }
                
                // Buat nama file: laboratorium_registrasiid_nomorrekammedis.pdf
                $pdf_filename = sprintf(
                    'laboratorium_%d_%s.pdf',
                    $registrasi_mcu_id,
                    $no_rekam_medis
                );
                
                // Bersihkan nama file
                $pdf_filename = preg_replace('/[^a-zA-Z0-9_.-]/', '_', $pdf_filename);
                
                $pdf_path = $pdf_upload_dir . $pdf_filename;
                
                if (!move_uploaded_file($pdf_tmp, $pdf_path)) {
                    $pdf_filename = '';
                }
            }
        }
    }
    
    // Debug log
    error_log("DEBUG: Data dasar - No RM: $no_rekam_medis, Nama: $nama_pasien");
    
    // Validate required fields
    if (empty($no_rekam_medis) || empty($nama_pasien) || empty($petugas_input)) {
        $notif = '<div class="alert alert-danger">Data pasien atau petugas tidak lengkap</div>';
    } else {
        try {
            // Begin transaction
            $koneksi->begin_transaction();
            
            // Check if there's an existing record for this patient
            $stmt_check = $koneksi->prepare("SELECT id FROM hasil_laboratorium WHERE no_rekam_medis = ?");
            $stmt_check->bind_param('s', $no_rekam_medis);
            $stmt_check->execute();
            $result_check = $stmt_check->get_result();
            $existing_record = $result_check->fetch_assoc();
            $stmt_check->close();
            
            if ($existing_record) {
                // Update existing record with PDF
                $stmt_update = $koneksi->prepare("UPDATE hasil_laboratorium 
                                                SET registrasi_mcu_id = ?, nama_pasien = ?, tanggal_periksa = ?, catatan = ?, petugas_input = ?, file_pdf = ?
                                                WHERE id = ?");
                $stmt_update->bind_param('isssssi', $registrasi_mcu_id, $nama_pasien, $tanggal_periksa, $catatan, $petugas_input, $pdf_filename, $existing_record['id']);
                
                if (!$stmt_update->execute()) {
                    throw new Exception("Error updating record: " . $stmt_update->error);
                }
                
                $hasil_id = $existing_record['id'];
                
                // Delete existing examination types to replace with new ones
                $koneksi->query("DELETE FROM hasil_laboratorium_jenis WHERE hasil_id = $hasil_id");
            } else {
                // Create new record with PDF
                $stmt_header = $koneksi->prepare("INSERT INTO hasil_laboratorium 
                    (registrasi_mcu_id, no_rekam_medis, nama_pasien, tanggal_periksa, catatan, petugas_input, file_pdf) 
                    VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt_header->bind_param('issssss', $registrasi_mcu_id, $no_rekam_medis, $nama_pasien, $tanggal_periksa, $catatan, $petugas_input, $pdf_filename);
                
                if (!$stmt_header->execute()) {
                    throw new Exception("Error inserting header: " . $stmt_header->error);
                }
                
                $hasil_id = $koneksi->insert_id;
                error_log("DEBUG: Hasil ID baru: $hasil_id");
            }
            
            // Debug jenis pemeriksaan
            error_log("DEBUG: Jenis pemeriksaan list: " . print_r($_POST['jenis_pemeriksaan'] ?? [], true));
            
            // Process examination types - FIXED STRUCTURE
            if (isset($_POST['jenis_pemeriksaan']) && is_array($_POST['jenis_pemeriksaan'])) {
                foreach ($_POST['jenis_pemeriksaan'] as $index => $jenis_pemeriksaan) {
                    if (!empty($jenis_pemeriksaan)) {
                        error_log("DEBUG: Processing jenis pemeriksaan: $jenis_pemeriksaan (index: $index)");
                        
                        // Check if parameters are selected for this examination
                        $selected_params_key = "selected_params_{$index}";
                        $selected_params = $_POST[$selected_params_key] ?? [];
                        
                        error_log("DEBUG: Selected params for index $index: " . print_r($selected_params, true));
                        
                        if (!empty($selected_params)) {
                            // Insert examination type
                            $stmt_jenis = $koneksi->prepare("INSERT INTO hasil_laboratorium_jenis 
                                (hasil_id, jenis_pemeriksaan) 
                                VALUES (?, ?)");
                            $stmt_jenis->bind_param('is', $hasil_id, $jenis_pemeriksaan);
                            
                            if (!$stmt_jenis->execute()) {
                                throw new Exception("Error inserting examination type: " . $stmt_jenis->error);
                            }
                            
                            $jenis_id = $koneksi->insert_id;
                            error_log("DEBUG: Jenis ID: $jenis_id");
                            
                            // Insert parameters for this examination type
                            foreach ($selected_params as $param_name) {
                                // Get values for this parameter
                                $nilai_key = "nilai_{$index}_{$param_name}";
                                $parameter_key = "parameter_{$index}_{$param_name}";
                                $sub_jenis_key = "sub_jenis_{$index}_{$param_name}";
                                $nilai_rujukan_key = "nilai_rujukan_{$index}_{$param_name}";
                                $satuan_key = "satuan_{$index}_{$param_name}";
                                
                                $nilai = $_POST[$nilai_key] ?? '';
                                $parameter = $_POST[$parameter_key] ?? $param_name;
                                $sub_jenis = $_POST[$sub_jenis_key] ?? '';
                                $nilai_rujukan = $_POST[$nilai_rujukan_key] ?? '';
                                $satuan = $_POST[$satuan_key] ?? '';
                                
                                error_log("DEBUG: Inserting parameter: $parameter, nilai: $nilai");
                                
                                $stmt_detail = $koneksi->prepare("INSERT INTO hasil_laboratorium_detail 
                                    (hasil_jenis_id, parameter, sub_jenis, nilai, nilai_rujukan, satuan) 
                                    VALUES (?, ?, ?, ?, ?, ?)");
                                $stmt_detail->bind_param('isssss', $jenis_id, $parameter, $sub_jenis, $nilai, $nilai_rujukan, $satuan);
                                
                                if (!$stmt_detail->execute()) {
                                    throw new Exception("Error saving detail: " . $stmt_detail->error);
                                }
                            }
                        }
                    }
                }
            }
            
            $koneksi->commit();
            $_SESSION['success_message'] = 'Hasil laboratorium berhasil disimpan';
            header("Location: ".$_SERVER['PHP_SELF'] . "?tab=hasil");
            exit;
            
        } catch (Exception $e) {
            $koneksi->rollback();
            error_log("ERROR: " . $e->getMessage());
            $notif = '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
        }
    }
}

// Handle delete request - DENGAN HAPUS PDF
if (isset($_GET['delete_id'])) {
    $delete_id = intval($_GET['delete_id']);
    
    try {
        $koneksi->begin_transaction();
        
        // Get file_pdf first
        $stmt_pdf = $koneksi->prepare("SELECT file_pdf FROM hasil_laboratorium WHERE id = ?");
        $stmt_pdf->bind_param('i', $delete_id);
        $stmt_pdf->execute();
        $result_pdf = $stmt_pdf->get_result();
        $pdf_data = $result_pdf->fetch_assoc();
        
        // Delete file PDF jika ada
        if ($pdf_data && !empty($pdf_data['file_pdf'])) {
            $pdf_path = dirname(dirname(__FILE__)) . '/uploads/laboratorium_pdf/' . $pdf_data['file_pdf'];
            if (file_exists($pdf_path)) {
                unlink($pdf_path);
            }
        }
        $stmt_pdf->close();
        
        // Get jenis IDs first
        $stmt_jenis = $koneksi->prepare("SELECT id FROM hasil_laboratorium_jenis WHERE hasil_id = ?");
        $stmt_jenis->bind_param('i', $delete_id);
        $stmt_jenis->execute();
        $result_jenis = $stmt_jenis->get_result();
        $jenis_ids = [];
        while ($row = $result_jenis->fetch_assoc()) {
            $jenis_ids[] = $row['id'];
        }
        $stmt_jenis->close();
        
        // Delete details
        if (!empty($jenis_ids)) {
            $placeholders = implode(',', array_fill(0, count($jenis_ids), '?'));
            $stmt_detail = $koneksi->prepare("DELETE FROM hasil_laboratorium_detail WHERE hasil_jenis_id IN ($placeholders)");
            $types = str_repeat('i', count($jenis_ids));
            $stmt_detail->bind_param($types, ...$jenis_ids);
            $stmt_detail->execute();
            $stmt_detail->close();
        }
        
        // Delete jenis
        $stmt_jenis_delete = $koneksi->prepare("DELETE FROM hasil_laboratorium_jenis WHERE hasil_id = ?");
        $stmt_jenis_delete->bind_param('i', $delete_id);
        $stmt_jenis_delete->execute();
        $stmt_jenis_delete->close();
        
        // Delete main record
        $stmt_main = $koneksi->prepare("DELETE FROM hasil_laboratorium WHERE id = ?");
        $stmt_main->bind_param('i', $delete_id);
        $stmt_main->execute();
        $stmt_main->close();
        
        $koneksi->commit();
        $_SESSION['success_message'] = 'Data hasil laboratorium berhasil dihapus';
        header("Location: ".$_SERVER['PHP_SELF'] . "?tab=hasil");
        exit;
    } catch (Exception $e) {
        $koneksi->rollback();
        $notif = '<div class="alert alert-danger">Error menghapus data: ' . $e->getMessage() . '</div>';
    }
}

// Display success message if exists
if (isset($_SESSION['success_message'])) {
    $notif = '<div class="alert alert-success">'.$_SESSION['success_message'].'</div>';
    unset($_SESSION['success_message']);
}

// =============================================================================
// 6. PARAMETER FILTER & PAGINATION UNTUK TAB INPUT
// =============================================================================

// Get current tab from URL
$current_tab = $_GET['tab'] ?? 'input';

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
            WHERE t.kategori = 'Laboratorium'
        )
        OR
        EXISTS (
            SELECT 1 FROM tindakan t
            WHERE FIND_IN_SET(t.id, r.tindakan_ids)
            AND t.kategori = 'Laboratorium'
        )
    )
    AND NOT EXISTS (
        SELECT 1 FROM hasil_laboratorium hl
        WHERE hl.no_rekam_medis = r.no_rkm_medis
        AND hl.tanggal_periksa >= r.tanggal
    )
";

$stmt_input = $koneksi->prepare($count_query_input);
if (!empty($params_input)) {
    $stmt_input->bind_param($types_input, ...$params_input);
}
$stmt_input->execute();
$total_result_input = $stmt_input->get_result();
$total_row_input = $total_result_input->fetch_assoc();
$total_records_input = $total_row_input['total'];
$total_pages_input = ceil($total_records_input / $per_page_input);

// =============================================================================
// 7. PARAMETER FILTER & PAGINATION UNTUK TAB HASIL
// =============================================================================

// Parameter filter untuk tab hasil
$tanggal_mulai_hasil = $_GET['tanggal_mulai_hasil'] ?? date('Y-m-d', strtotime('-1 month'));
$tanggal_selesai_hasil = $_GET['tanggal_selesai_hasil'] ?? date('Y-m-d');
$perusahaan_filter_hasil = $_GET['perusahaan_hasil'] ?? '';
$nama_filter_hasil = $_GET['nama_hasil'] ?? '';
$no_rkm_filter_hasil = $_GET['no_rkm_hasil'] ?? '';
$jenis_filter_hasil = $_GET['jenis_hasil'] ?? '';
$petugas_filter_hasil = $_GET['petugas_hasil'] ?? '';
$page_hasil = isset($_GET['page_hasil']) ? (int)$_GET['page_hasil'] : 1;
$per_page_hasil = isset($_GET['per_page_hasil']) ? (int)$_GET['per_page_hasil'] : 10;
$offset_hasil = ($page_hasil - 1) * $per_page_hasil;

// Build WHERE conditions for hasil list
$where_conditions_hasil = [];
$params_hasil = [];
$types_hasil = '';

if (!empty($tanggal_mulai_hasil)) {
    $where_conditions_hasil[] = "h.tanggal_periksa >= ?";
    $params_hasil[] = $tanggal_mulai_hasil;
    $types_hasil .= 's';
}

if (!empty($tanggal_selesai_hasil)) {
    $where_conditions_hasil[] = "h.tanggal_periksa <= ?";
    $params_hasil[] = $tanggal_selesai_hasil;
    $types_hasil .= 's';
}

if (!empty($perusahaan_filter_hasil)) {
    $where_conditions_hasil[] = "c.perusahaan LIKE ?";
    $params_hasil[] = "%{$perusahaan_filter_hasil}%";
    $types_hasil .= 's';
}

if (!empty($nama_filter_hasil)) {
    $where_conditions_hasil[] = "h.nama_pasien LIKE ?";
    $params_hasil[] = "%{$nama_filter_hasil}%";
    $types_hasil .= 's';
}

if (!empty($no_rkm_filter_hasil)) {
    $where_conditions_hasil[] = "h.no_rekam_medis LIKE ?";
    $params_hasil[] = "%{$no_rkm_filter_hasil}%";
    $types_hasil .= 's';
}

if (!empty($jenis_filter_hasil)) {
    $where_conditions_hasil[] = "hj.jenis_pemeriksaan LIKE ?";
    $params_hasil[] = "%{$jenis_filter_hasil}%";
    $types_hasil .= 's';
}

if (!empty($petugas_filter_hasil)) {
    $where_conditions_hasil[] = "p.nama LIKE ?";
    $params_hasil[] = "%{$petugas_filter_hasil}%";
    $types_hasil .= 's';
}

// Build query for pagination count (hasil)
$where_clause_hasil = "";
if (!empty($where_conditions_hasil)) {
    $where_clause_hasil = "WHERE " . implode(" AND ", $where_conditions_hasil);
}

// Get total count for pagination (hasil)
$count_query_hasil = "
    SELECT COUNT(DISTINCT h.id) as total
    FROM hasil_laboratorium h
    LEFT JOIN petugas p ON h.petugas_input = p.nik
    LEFT JOIN hasil_laboratorium_jenis hj ON h.id = hj.hasil_id
    LEFT JOIN (
        SELECT DISTINCT r.no_rkm_medis, 
               IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
        FROM registrasi_mcu r
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
    ) c ON h.no_rekam_medis = c.no_rkm_medis
    $where_clause_hasil
";

if (!empty($where_conditions_hasil)) {
    $stmt_hasil = $koneksi->prepare($count_query_hasil);
    $stmt_hasil->bind_param($types_hasil, ...$params_hasil);
    $stmt_hasil->execute();
    $total_result_hasil = $stmt_hasil->get_result();
    $total_row_hasil = $total_result_hasil->fetch_assoc();
    $total_records_hasil = $total_row_hasil['total'];
} else {
    $result_hasil = $koneksi->query($count_query_hasil);
    $total_row_hasil = $result_hasil->fetch_assoc();
    $total_records_hasil = $total_row_hasil['total'];
}

$total_pages_hasil = ceil($total_records_hasil / $per_page_hasil);

// =============================================================================
// 8. AMBIL DATA DARI DATABASE
// =============================================================================

// Get all examination types for dropdown
$jenis_pemeriksaan_list = [];
try {
    $result = $koneksi->query("SELECT DISTINCT jenis_pemeriksaan FROM template_laboratorium ORDER BY jenis_pemeriksaan");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $jenis_pemeriksaan_list[] = $row['jenis_pemeriksaan'];
        }
    }
} catch (Exception $e) {
    $notif .= '<div class="alert alert-danger">Error fetching examination types: ' . $e->getMessage() . '</div>';
}

// Get petugas list (hanya 2 petugas yang ditentukan)
$petugas_list = [];
try {
    $result = $koneksi->query("SELECT nik, nama, jabatan FROM petugas WHERE nik IN ('240251', '240253') ORDER BY nama");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $petugas_list[] = $row;
        }
    }
} catch (Exception $e) {
    $notif .= '<div class="alert alert-danger">Error fetching petugas: ' . $e->getMessage() . '</div>';
}

// Get patient data from registrasi_mcu with company and lab items (tab input)
$pasien_list = [];
if ($current_tab === 'input') {
    try {
        $query_input = "
            SELECT r.id as registrasi_mcu_id, r.no_rkm_medis, p.nm_pasien, 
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
                    WHERE t.kategori = 'Laboratorium'
                )
                OR
                EXISTS (
                    SELECT 1 FROM tindakan t
                    WHERE FIND_IN_SET(t.id, r.tindakan_ids)
                    AND t.kategori = 'Laboratorium'
                )
            )
            AND NOT EXISTS (
                SELECT 1 FROM hasil_laboratorium hl
                WHERE hl.no_rekam_medis = r.no_rkm_medis
                AND hl.tanggal_periksa >= r.tanggal
            )
            ORDER BY r.tanggal DESC
            LIMIT ? OFFSET ?
        ";
        
        $stmt_input = $koneksi->prepare($query_input);
        $param_types_input = $types_input . 'ii';
        $param_values_input = array_merge($params_input, [$per_page_input, $offset_input]);
        $stmt_input->bind_param($param_types_input, ...$param_values_input);
        $stmt_input->execute();
        $result_input = $stmt_input->get_result();
        
        if ($result_input) {
            while ($row = $result_input->fetch_assoc()) {
                // Get lab items requested (from package or individual)
                $lab_items = [];
                
                // If package, get lab items from package
                if ($row['paket_id']) {
                    $stmt_package = $koneksi->prepare("
                        SELECT t.id, t.nama_tindakan 
                        FROM paket_detail pd
                        JOIN tindakan t ON pd.tindakan_id = t.id
                        WHERE pd.paket_id = ?
                        AND t.kategori = 'Laboratorium'
                    ");
                    
                    if ($stmt_package) {
                        $stmt_package->bind_param('i', $row['paket_id']);
                        $stmt_package->execute();
                        $package_result = $stmt_package->get_result();
                        while ($item = $package_result->fetch_assoc()) {
                            $lab_items[] = $item['nama_tindakan'];
                        }
                        $stmt_package->close();
                    }
                }
                
                // If individual items, get lab items from tindakan_ids
                if ($row['tindakan_ids']) {
                    $tindakan_ids = explode(',', $row['tindakan_ids']);
                    if (!empty($tindakan_ids)) {
                        $placeholders = implode(',', array_fill(0, count($tindakan_ids), '?'));
                        $types = str_repeat('i', count($tindakan_ids));
                        
                        $stmt_items = $koneksi->prepare("
                            SELECT id, nama_tindakan 
                            FROM tindakan 
                            WHERE id IN ($placeholders)
                            AND kategori = 'Laboratorium'
                        ");
                        
                        if ($stmt_items) {
                            $stmt_items->bind_param($types, ...$tindakan_ids);
                            $stmt_items->execute();
                            $items_result = $stmt_items->get_result();
                            while ($item = $items_result->fetch_assoc()) {
                                $lab_items[] = $item['nama_tindakan'];
                            }
                            $stmt_items->close();
                        }
                    }
                }
                
                $row['lab_items'] = $lab_items;
                $pasien_list[] = $row;
            }
        }
    } catch (Exception $e) {
        $notif .= '<div class="alert alert-danger">Error fetching patient data: ' . $e->getMessage() . '</div>';
    }
}

// Get all results for display - with pagination (tab hasil) - DENGAN FILE PDF
$hasil_laboratorium = [];
if ($current_tab === 'hasil') {
    try {
        $query_hasil = "
            SELECT h.*, p.nama as nama_petugas, p.jabatan as jabatan_petugas,
            c.perusahaan,
            GROUP_CONCAT(DISTINCT hj.jenis_pemeriksaan ORDER BY hj.jenis_pemeriksaan SEPARATOR ', ') as semua_jenis
            FROM hasil_laboratorium h
            LEFT JOIN petugas p ON h.petugas_input = p.nik
            LEFT JOIN hasil_laboratorium_jenis hj ON h.id = hj.hasil_id
            LEFT JOIN (
                SELECT DISTINCT r.no_rkm_medis, 
                       IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
                FROM registrasi_mcu r
                LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
            ) c ON h.no_rekam_medis = c.no_rkm_medis
            $where_clause_hasil
            GROUP BY h.id
            ORDER BY h.tanggal_periksa DESC
            LIMIT ? OFFSET ?
        ";
        
        if (!empty($where_conditions_hasil)) {
            $stmt_hasil = $koneksi->prepare($query_hasil);
            $param_types_hasil = $types_hasil . 'ii';
            $param_values_hasil = array_merge($params_hasil, [$per_page_hasil, $offset_hasil]);
            $stmt_hasil->bind_param($param_types_hasil, ...$param_values_hasil);
            $stmt_hasil->execute();
            $result_hasil = $stmt_hasil->get_result();
        } else {
            $stmt_hasil = $koneksi->prepare($query_hasil);
            $stmt_hasil->bind_param('ii', $per_page_hasil, $offset_hasil);
            $stmt_hasil->execute();
            $result_hasil = $stmt_hasil->get_result();
        }
        
        if ($result_hasil) {
            while ($row = $result_hasil->fetch_assoc()) {
                $hasil_laboratorium[] = $row;
            }
        }
    } catch (Exception $e) {
        $notif .= '<div class="alert alert-danger">Error fetching results: ' . $e->getMessage() . '</div>';
    }
}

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
            'jenis_hasil' => $_GET['jenis_hasil'] ?? '',
            'petugas_hasil' => $_GET['petugas_hasil'] ?? '',
            'per_page_hasil' => $_GET['per_page_hasil'] ?? 10
        ];
    }
    
    $merged_params = array_merge($current_params, $extra_params);
    return '?' . http_build_query($merged_params);
}

// =============================================================================
// 9. INCLUDE KOMPONEN LAYOUT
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
                <h1 class="h3 mb-0 text-gray-800"><i class="fas fa-flask mr-2"></i>Input Hasil Laboratorium</h1>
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
                <li class="nav-item">
                    <a class="nav-link" href="template_laboratorium.php">
                        <i class="fas fa-file-alt mr-2"></i>Template Laboratorium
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
                                <i class="fas fa-users mr-2"></i>Daftar Pasien yang Memerlukan Pemeriksaan Laboratorium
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
                                    Tidak ada pasien yang membutuhkan input hasil laboratorium dengan filter yang dipilih.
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
                                                <th>Perusahaan</th>
                                                <th>Tanggal Daftar</th>
                                                <th>Item Laboratorium</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($pasien_list as $p): ?>
                                            <tr>
                                                <td class="text-center">
                                                    <input type="radio" name="selected_patient" value="<?= $p['no_rkm_medis'] ?>" required
                                                        data-nama="<?= htmlspecialchars($p['nm_pasien']) ?>"
                                                        data-perusahaan="<?= htmlspecialchars($p['perusahaan']) ?>"
                                                        data-registrasi-id="<?= $p['registrasi_mcu_id'] ?>"
                                                        data-lab-items="<?= htmlspecialchars(implode(', ', $p['lab_items'])) ?>">
                                                </td>
                                                <td>
                                                    <span class="badge badge-primary">
                                                        <?= htmlspecialchars($p['no_rkm_medis']) ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <strong><?= htmlspecialchars($p['nm_pasien']) ?></strong>
                                                </td>
                                                <td><?= htmlspecialchars($p['perusahaan'] ?? '-') ?></td>
                                                <td><?= !empty($p['tanggal']) ? date('d-m-Y', strtotime($p['tanggal'])) : 'N/A' ?></td>
                                                <td>
                                                    <?php foreach ($p['lab_items'] as $item): ?>
                                                        <span class="badge badge-info mr-1 mb-1"><?= htmlspecialchars($item) ?></span>
                                                    <?php endforeach; ?>
                                                </td>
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

                    <!-- Form Input Hasil Laboratorium -->
                    <?php if (!empty($pasien_list)): ?>
                    <div class="card shadow mb-4">
                        <div class="card-header py-3 bg-primary text-white">
                            <h6 class="m-0 font-weight-bold"><i class="fas fa-edit mr-2"></i>Form Input Hasil Laboratorium</h6>
                        </div>
                        <div class="card-body">
                            <form method="post" id="labForm" enctype="multipart/form-data" novalidate>
                                <input type="hidden" name="registrasi_mcu_id" id="registrasi_mcu_id">
                                <div class="row">
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label><i class="fas fa-id-badge info-icon"></i>No. Rekam Medis</label>
                                            <input type="text" class="form-control" 
                                                   id="no_rekam_medis" 
                                                   name="no_rekam_medis" 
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
                                            <label><i class="fas fa-calendar-alt info-icon"></i>Tanggal Periksa</label>
                                            <input type="date" class="form-control" 
                                                   id="tanggal_periksa" 
                                                   name="tanggal_periksa" 
                                                   value="<?= date('Y-m-d') ?>" required>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label><i class="fas fa-user-md info-icon"></i>Petugas Penginput</label>
                                            <select class="form-control" 
                                                    id="petugas_input" 
                                                    name="petugas_input" 
                                                    required>
                                                <option value="">-- Pilih Petugas --</option>
                                                <?php foreach ($petugas_list as $petugas): ?>
                                                    <option value="<?= htmlspecialchars($petugas['nik']) ?>">
                                                        <?= htmlspecialchars($petugas['nama']) ?> - <?= htmlspecialchars($petugas['jabatan']) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label><i class="fas fa-file-pdf info-icon"></i>Upload File PDF (Hasil Lengkap)</label>
                                            <div class="custom-file">
                                                <input type="file" class="custom-file-input" id="pdf_file" name="pdf_file" accept=".pdf">
                                                <label class="custom-file-label" for="pdf_file">Pilih file PDF...</label>
                                            </div>
                                            <small class="form-text text-muted">Format: PDF, maksimal 5MB</small>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="form-group">
                                    <label><i class="fas fa-list-check info-icon"></i>Item Laboratorium yang Diminta:</label>
                                    <div id="lab_items_display" class="mt-2"></div>
                                </div>
                                
                                <!-- Examination Sections Container -->
                                <div id="examinations-container" class="mb-4">
                                    <!-- Examination sections will be added here -->
                                </div>
                                
                                <div class="form-group">
                                    <button type="button" id="add-examination" class="btn btn-secondary">
                                        <i class="fas fa-plus mr-2"></i>Tambah Jenis Pemeriksaan
                                    </button>
                                </div>
                                
                                <!-- Catatan Section -->
                                <div class="form-group">
                                    <label><i class="fas fa-sticky-note info-icon"></i>Catatan</label>
                                    <textarea class="form-control" 
                                              id="catatan" 
                                              name="catatan" 
                                              rows="3"
                                              placeholder="Masukkan Catatan atau rekomendasi berdasarkan hasil pemeriksaan"></textarea>
                                </div>
                                
                                <div class="text-right mt-4">
                                    <button type="submit" name="submit_hasil" class="btn btn-primary">
                                        <i class="fas fa-save mr-2"></i>Simpan Hasil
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
                            <h6 class="m-0 font-weight-bold"><i class="fas fa-filter mr-2"></i>Filter Data Hasil Laboratorium</h6>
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
                                            <label><i class="fas fa-flask info-icon"></i>Jenis Pemeriksaan</label>
                                            <input type="text" name="jenis_hasil" class="form-control" value="<?= htmlspecialchars($jenis_filter_hasil) ?>" placeholder="Jenis pemeriksaan">
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label><i class="fas fa-user-md info-icon"></i>Petugas</label>
                                            <input type="text" name="petugas_hasil" class="form-control" value="<?= htmlspecialchars($petugas_filter_hasil) ?>" placeholder="Nama petugas">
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

                    <!-- Daftar Hasil Laboratorium -->
                    <div class="card shadow">
                        <div class="card-header py-3 bg-primary text-white d-flex justify-content-between align-items-center">
                            <h6 class="m-0 font-weight-bold">
                                <i class="fas fa-list mr-2"></i>Data Hasil Laboratorium
                                <span class="badge badge-light ml-2"><?= $total_records_hasil ?> Data</span>
                            </h6>
                            <button id="refreshBtnHasil" class="btn btn-light btn-sm">
                                <i class="fas fa-sync-alt mr-2"></i>Refresh
                            </button>
                        </div>
                        <div class="card-body">
                            <?php if (empty($hasil_laboratorium)): ?>
                                <div class="text-center py-4">
                                    <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                                    <p class="text-muted">Belum ada data hasil laboratorium</p>
                                </div>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-bordered table-hover">
                                        <thead class="bg-light">
                                            32
                                                <th width="5%">No</th>
                                                <th width="12%">No. RM</th>
                                                <th width="18%">Nama Pasien</th>
                                                <th width="15%">Perusahaan</th>
                                                <th width="20%">Jenis Pemeriksaan</th>
                                                <th width="10%">Tanggal Periksa</th>
                                                <th width="10%">Status PDF</th>
                                                <th width="15%">Petugas</th>
                                                <th width="15%">Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($hasil_laboratorium as $index => $hasil): ?>
                                            <tr>
                                                <td class="text-center"><?= ($page_hasil - 1) * $per_page_hasil + $index + 1 ?></td>
                                                <td>
                                                    <span class="badge badge-primary">
                                                        <?= htmlspecialchars($hasil['no_rekam_medis']) ?>
                                                    </span>
                                                </td>
                                                <td><?= htmlspecialchars($hasil['nama_pasien']) ?></td>
                                                <td><?= htmlspecialchars($hasil['perusahaan']) ?></td>
                                                <td>
                                                    <?php if (strlen($hasil['semua_jenis']) > 30): ?>
                                                        <span title="<?= htmlspecialchars($hasil['semua_jenis']) ?>">
                                                            <?= htmlspecialchars(substr($hasil['semua_jenis'], 0, 30)) ?>...
                                                        </span>
                                                    <?php else: ?>
                                                        <?= htmlspecialchars($hasil['semua_jenis']) ?>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?= date('d/m/Y', strtotime($hasil['tanggal_periksa'])) ?></td>
                                                <td class="text-center" id="pdf-status-<?= $hasil['id'] ?>">
                                                    <?php if (!empty($hasil['file_pdf'])): ?>
                                                        <span class="badge badge-success">
                                                            <i class="fas fa-check-circle mr-1"></i>Sudah Upload
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="badge badge-warning">
                                                            <i class="fas fa-exclamation-triangle mr-1"></i>Belum Upload
                                                        </span>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?= htmlspecialchars($hasil['nama_petugas'] ?? '-') ?></td>
                                                <td class="text-center">
                                                    <button class="btn btn-sm btn-info btn-detail" 
                                                            data-toggle="modal" data-target="#detailModal"
                                                            data-registrasi-mcu-id="<?= $hasil['registrasi_mcu_id'] ?>"
                                                            data-no-rkm-medis="<?= htmlspecialchars($hasil['no_rekam_medis']) ?>"
                                                            data-nama="<?= htmlspecialchars($hasil['nama_pasien']) ?>">
                                                        <i class="fas fa-eye"></i>
                                                    </button>
                                                    <a href="cetak_hasil_lab.php?registrasi_mcu_id=<?= $hasil['registrasi_mcu_id'] ?>" 
                                                       class="btn btn-sm btn-success" 
                                                       target="_blank">
                                                        <i class="fas fa-print"></i>
                                                    </a>
                                                    <a href="edit_hasil_lab.php?registrasi_mcu_id=<?= $hasil['registrasi_mcu_id'] ?>" 
                                                       class="btn btn-sm btn-warning">
                                                        <i class="fas fa-edit"></i>
                                                    </a>
                                                    <button class="btn btn-sm <?= !empty($hasil['file_pdf']) ? 'btn-secondary' : 'btn-primary' ?> btn-upload-pdf" 
                                                            data-id="<?= $hasil['id'] ?>" 
                                                            data-nama="<?= htmlspecialchars($hasil['nama_pasien']) ?>"
                                                            title="<?= !empty($hasil['file_pdf']) ? 'Upload Ulang PDF' : 'Upload PDF' ?>">
                                                        <i class="fas fa-file-pdf"></i>
                                                        <?php if (empty($hasil['file_pdf'])): ?>
                                                            Upload
                                                        <?php else: ?>
                                                            Update
                                                        <?php endif; ?>
                                                    </button>
                                                    <?php if (!empty($hasil['file_pdf'])): ?>
                                                    <a href="../uploads/laboratorium_pdf/<?= $hasil['file_pdf'] ?>" target="_blank" class="btn btn-sm btn-info" title="Lihat PDF">
                                                        <i class="fas fa-eye"></i>
                                                    </a>
                                                    <button class="btn btn-sm btn-danger btn-delete-pdf" data-id="<?= $hasil['id'] ?>" title="Hapus PDF">
                                                        <i class="fas fa-trash-alt"></i>
                                                    </button>
                                                    <?php endif; ?>
                                                    <button class="btn btn-sm btn-danger delete-btn" 
                                                            data-id="<?= $hasil['id'] ?>" 
                                                            data-nama="<?= htmlspecialchars($hasil['nama_pasien']) ?>">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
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
                                            Menampilkan <?= count($hasil_laboratorium) ?> dari <?= $total_records_hasil ?> data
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

<!-- Detail Modal -->
<div class="modal fade" id="detailModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title">Detail Hasil Laboratorium</h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body p-0" style="height: 80vh; overflow-y: auto;">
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
                <a href="#" class="btn btn-primary" id="printDetailBtn" target="_blank">
                    <i class="fas fa-print mr-2"></i>Cetak
                </a>
            </div>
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
                <p>Apakah Anda yakin ingin menghapus hasil laboratorium untuk pasien: 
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
                    <input type="hidden" name="laboratorium_id" id="upload_laboratorium_id">
                    <input type="hidden" name="upload_pdf_laboratorium" value="1">
                    <div class="form-group">
                        <label class="font-weight-bold">Pasien:</label>
                        <p class="form-control-static" id="upload_pasien_nama">-</p>
                    </div>
                    <div class="form-group">
                        <label class="font-weight-bold">Pilih File PDF <span class="text-danger">*</span></label>
                        <input type="file" name="pdf_file" id="pdf_file_upload" class="form-control-file" accept=".pdf" required>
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

/* Examination Container */
.examination-container {
    border: 1px solid #e3e6f0;
    border-radius: 0.35rem;
    margin-bottom: 20px;
    background-color: #fff;
    box-shadow: 0 0.15rem 1.75rem 0 rgba(58, 59, 69, 0.15);
}

.examination-header {
    background-color: #4e73df;
    color: white;
    padding: 10px 15px;
    border-radius: 0.35rem 0.35rem 0 0;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.examination-header h5 {
    margin: 0;
    font-size: 1.1rem;
}

.remove-examination {
    background-color: #e74a3b;
    border: none;
    color: white;
    padding: 5px 10px;
    border-radius: 0.2rem;
    cursor: pointer;
}

.remove-examination:hover {
    background-color: #d52a1e;
}

/* Responsif */
@media (max-width: 768px) {
    .table-responsive {
        font-size: 14px;
    }
    
    .table td, .table th {
        padding: 8px 5px;
    }
    
    .examination-header {
        flex-direction: column;
        align-items: flex-start;
    }
    
    .remove-examination {
        margin-top: 5px;
    }
}

.selected-row {
    background-color: #e3f2fd !important;
}
</style>

<script>
$(document).ready(function() {
    // Auto close alert setelah 5 detik
    setTimeout(function() {
        $(".alert").alert('close');
    }, 5000);
    
    // Custom file input label
    $('.custom-file-input').on('change', function() {
        let fileName = $(this).val().split('\\').pop();
        $(this).next('.custom-file-label').addClass("selected").html(fileName);
    });
    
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
    $('#labForm').on('keyup keypress', function(e) {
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
            var labItems = selectedRadio.data('lab-items');
            
            $('#no_rekam_medis').val(noRkmMedis);
            $('#nama_pasien').val(namaPasien);
            $('#perusahaan').val(perusahaan);
            $('#registrasi_mcu_id').val(registrasiMcuId);
            
            // Display lab items
            if (labItems) {
                var itemsArray = labItems.split(', ');
                var itemsHtml = '';
                itemsArray.forEach(function(item) {
                    itemsHtml += '<span class="badge badge-info mr-1 mb-1">' + item + '</span>';
                });
                $('#lab_items_display').html(itemsHtml);
            } else {
                $('#lab_items_display').html('<span class="text-muted">Tidak ada item laboratorium</span>');
            }
            
            // Clear existing examination sections
            $('#examinations-container').html('');
            // Add one examination section by default
            addExaminationSection();
            
            // Highlight selected row
            $('input[name="selected_patient"]').closest('tr').removeClass('selected-row');
            selectedRadio.closest('tr').addClass('selected-row');
        }
    });

    // Examination counter
    var examinationCounter = 0;
    
    // Add new examination section
    $('#add-examination').click(function() {
        addExaminationSection();
    });
    
    // Function to add examination section
    function addExaminationSection() {
        var examinationId = examinationCounter++;
        var examinationHtml = `
            <div class="examination-container" id="examination-${examinationId}">
                <div class="examination-header">
                    <h5>Jenis Pemeriksaan #${examinationId + 1}</h5>
                    <button type="button" class="btn btn-sm btn-danger remove-examination" data-id="${examinationId}">
                        <i class="fas fa-times mr-2"></i>Hapus
                    </button>
                </div>
                <div class="card-body">
                    <div class="form-group">
                        <label><i class="fas fa-flask info-icon"></i>Jenis Pemeriksaan</label>
                        <select class="form-control examination-type" name="jenis_pemeriksaan[${examinationId}]" required>
                            <option value="">-- Pilih Jenis Pemeriksaan --</option>
                            <?php foreach ($jenis_pemeriksaan_list as $jenis): ?>
                                <option value="<?= htmlspecialchars($jenis) ?>"><?= htmlspecialchars($jenis) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div id="parameter-container-${examinationId}">
                        <div class="text-center py-4">
                            <p class="text-muted">Pilih jenis pemeriksaan terlebih dahulu untuk menampilkan parameter</p>
                        </div>
                    </div>
                </div>
            </div>
        `;
        
        $('#examinations-container').append(examinationHtml);
        
        // Initialize select change event for new examination
        $(`#examination-${examinationId} .examination-type`).change(function() {
            var jenis = $(this).val();
            var containerId = $(this).closest('.examination-container').attr('id');
            var examinationIndex = containerId.split('-')[1];
            
            if (jenis) {
                // Show loading
                $(`#parameter-container-${examinationIndex}`).html(`
                    <div class="text-center py-4">
                        <div class="spinner-border text-primary" role="status">
                            <span class="sr-only">Loading...</span>
                        </div>
                        <p class="mt-2">Memuat parameter...</p>
                    </div>
                `);
                
                $.ajax({
                    url: 'get_parameters.php',
                    type: 'GET',
                    data: { 
                        jenis_pemeriksaan: jenis,
                        examination_index: examinationIndex 
                    },
                    success: function(response) {
                        $(`#parameter-container-${examinationIndex}`).html(response);
                    },
                    error: function() {
                        $(`#parameter-container-${examinationIndex}`).html('<div class="alert alert-danger">Gagal memuat parameter</div>');
                    }
                });
            } else {
                $(`#parameter-container-${examinationIndex}`).html('<div class="text-center py-4"><p class="text-muted">Pilih jenis pemeriksaan terlebih dahulu untuk menampilkan parameter</p></div>');
            }
        });
    }
    
    // Remove examination section
    $(document).on('click', '.remove-examination', function() {
        var examinationId = $(this).data('id');
        $(`#examination-${examinationId}`).remove();
        
        // Renumber remaining examinations
        $('.examination-container').each(function(index) {
            $(this).find('h5').text('Jenis Pemeriksaan #' + (index + 1));
        });
    });
    
    // Enable/disable input based on checkbox
    $(document).on('change', '.param-checkbox', function() {
        var isChecked = $(this).is(':checked');
        var container = $(this).closest('.parameter-row');
        container.find('.param-value').prop('disabled', !isChecked);
        
        if (isChecked) {
            container.find('.param-value').prop('required', true);
        } else {
            container.find('.param-value').prop('required', false);
        }
    });

    // Select all parameters in a section
    $(document).on('change', '.select-all-params', function() {
        var isChecked = $(this).is(':checked');
        var container = $(this).closest('.examination-container');
        
        container.find('.param-checkbox').prop('checked', isChecked).trigger('change');
    });
    
    // Detail button handler
    $(document).on('click', '.btn-detail', function() {
        var registrasiMcuId = $(this).data('registrasi-mcu-id');
        var noRkmMedis = $(this).data('no-rkm-medis');
        var namaPasien = $(this).data('nama');
        
        // Set judul modal
        $('#detailModal .modal-title').text('Detail Hasil Laboratorium - ' + namaPasien);
        
        // Set link cetak
        $('#printDetailBtn').attr('href', 'cetak_hasil_lab.php?registrasi_mcu_id=' + registrasiMcuId + '&no_rkm_medis=' + noRkmMedis);
        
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
            url: 'detail_laboratorium.php',
            type: 'GET',
            data: { 
                registrasi_mcu_id: registrasiMcuId,
                no_rkm_medis: noRkmMedis
            },
            success: function(response) {
                $('#detailContent').html(response);
            },
            error: function() {
                $('#detailContent').html(`
                    <div class="alert alert-danger m-4">
                        <i class="fas fa-exclamation-triangle mr-2"></i>
                        Gagal memuat data hasil laboratorium. Silakan coba lagi.
                    </div>
                `);
            }
        });
    });

    // Delete button handler
    $(document).on('click', '.delete-btn', function() {
        var id = $(this).data('id');
        var nama = $(this).data('nama');
        
        $('#delete_patient_name').text(nama);
        $('#confirmDelete').attr('href', '?delete_id=' + id + '&tab=hasil');
        $('#deleteModal').modal('show');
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
    
    // =========================================================================
    // UPLOAD PDF FUNCTIONALITY
    // =========================================================================
    
    $(document).on('click', '.btn-upload-pdf', function() {
        var laboratorium_id = $(this).data('id');
        var nama_pasien = $(this).data('nama');
        
        $('#upload_laboratorium_id').val(laboratorium_id);
        $('#upload_pasien_nama').text(nama_pasien);
        $('#pdf_file_upload').val('');
        $('#uploadResult').html('');
        $('#uploadProgress').hide();
        $('#uploadPdfModal').modal('show');
    });
    
    $('#uploadPdfForm').on('submit', function(e) {
        e.preventDefault();
        
        var formData = new FormData(this);
        
        var fileInput = $('#pdf_file_upload')[0];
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
            url: 'input_laboratorium.php',
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    $('#uploadResult').html('<div class="alert alert-success">' + response.message + '</div>');
                    
                    var statusCell = $('#pdf-status-' + response.laboratorium_id);
                    if (statusCell.length === 0) {
                        statusCell = $('#pdf-status-' + $('#upload_laboratorium_id').val());
                    }
                    statusCell.html('<span class="badge badge-success"><i class="fas fa-check-circle mr-1"></i>Sudah Upload</span>');
                    
                    var uploadBtn = $('.btn-upload-pdf[data-id="' + $('#upload_laboratorium_id').val() + '"]');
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
        var laboratorium_id = $(this).data('id');
        
        if (confirm('Yakin ingin menghapus file PDF ini?')) {
            $.ajax({
                url: 'input_laboratorium.php',
                type: 'POST',
                data: { delete_pdf_laboratorium: 1, laboratorium_id: laboratorium_id },
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        var statusCell = $('#pdf-status-' + laboratorium_id);
                        statusCell.html('<span class="badge badge-warning"><i class="fas fa-exclamation-triangle mr-1"></i>Belum Upload</span>');
                        
                        var uploadBtn = $('.btn-upload-pdf[data-id="' + laboratorium_id + '"]');
                        uploadBtn.removeClass('btn-secondary').addClass('btn-primary');
                        uploadBtn.html('<i class="fas fa-file-pdf"></i> Upload');
                        
                        var actionCell = uploadBtn.closest('td');
                        actionCell.find('.btn-info[href*="uploads/laboratorium_pdf/"], .btn-delete-pdf').remove();
                        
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
// Tutup koneksi database
$koneksi->close();
?>
