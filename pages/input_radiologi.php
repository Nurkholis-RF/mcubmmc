<?php
// =============================================================================
// INPUT HASIL RADIOLOGI - SISTEM MCU
// =============================================================================
// Set judul halaman untuk header.php
$page_title = "Input Hasil Radiologi";
// 1. INISIALISASI & KEAMANAN
// =============================================================================

// Setting keamanan dasar session
ini_set('session.cookie_httponly', 1); // Mencegah XSS
ini_set('session.use_only_cookies', 1); // Hanya gunakan cookies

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
// 3. FUNGSI PEMBANTU
// =============================================================================

// Fungsi untuk generate select options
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
// 4. PROSES FORM SUBMISSIONS
// =============================================================================

$notif = '';

// Handle delete action
if (isset($_GET['delete_id'])) {
    $delete_id = $_GET['delete_id'];
    
    try {
        $stmt = $koneksi->prepare("SELECT foto_hasil, foto_hasil_2, foto_hasil_3, file_pdf FROM radiologi WHERE id = ?");
        $stmt->bind_param('i', $delete_id);
        $stmt->execute();
        $stmt->bind_result($foto_hasil, $foto_hasil_2, $foto_hasil_3, $file_pdf);
        $stmt->fetch();
        $stmt->close();
        
        // Hapus semua file fisik
        $files_to_delete = array_filter([$foto_hasil, $foto_hasil_2, $foto_hasil_3]);
        foreach ($files_to_delete as $file) {
            if (!empty($file)) {
                // Cari file di semua folder yang mungkin
                $possible_folders = ['thorax', 'usg', 'radiologi'];
                foreach ($possible_folders as $folder) {
                    $file_path = "../uploads/$folder/" . $file;
                    if (file_exists($file_path)) {
                        unlink($file_path);
                    }
                }
            }
        }
        
        // Hapus file PDF jika ada
        if (!empty($file_pdf)) {
            $pdf_path = "../uploads/radiologi_pdf/" . $file_pdf;
            if (file_exists($pdf_path)) {
                unlink($pdf_path);
            }
        }
        
        $stmt = $koneksi->prepare("DELETE FROM radiologi WHERE id = ?");
        $stmt->bind_param('i', $delete_id);
        
        if ($stmt->execute()) {
            $_SESSION['sukses'] = 'Data hasil radiologi berhasil dihapus';
            header("Location: ".$_SERVER['PHP_SELF']);
            exit;
        } else {
            throw new Exception("Error deleting record: " . $stmt->error);
        }
    } catch (Exception $e) {
        $_SESSION['error'] = 'Error: ' . $e->getMessage();
    }
}

// Handle batch delete action
if (isset($_GET['delete_batch_id'])) {
    $delete_batch_id = $_GET['delete_batch_id'];
    
    try {
        // Get all photos to delete
        $stmt = $koneksi->prepare("SELECT foto_hasil, foto_hasil_2, foto_hasil_3, file_pdf FROM radiologi WHERE registrasi_mcu_id = ?");
        $stmt->bind_param('i', $delete_batch_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        // Delete physical files from all possible folders
        while ($row = $result->fetch_assoc()) {
            $files_to_delete = array_filter([$row['foto_hasil'], $row['foto_hasil_2'], $row['foto_hasil_3']]);
            foreach ($files_to_delete as $file) {
                if (!empty($file)) {
                    $possible_folders = ['thorax', 'usg', 'radiologi'];
                    foreach ($possible_folders as $folder) {
                        $file_path = "../uploads/$folder/" . $file;
                        if (file_exists($file_path)) {
                            unlink($file_path);
                        }
                    }
                }
            }
            
            // Hapus file PDF jika ada
            if (!empty($row['file_pdf'])) {
                $pdf_path = "../uploads/radiologi_pdf/" . $row['file_pdf'];
                if (file_exists($pdf_path)) {
                    unlink($pdf_path);
                }
            }
        }
        $stmt->close();
        
        // Delete database records
        $stmt = $koneksi->prepare("DELETE FROM radiologi WHERE registrasi_mcu_id = ?");
        $stmt->bind_param('i', $delete_batch_id);
        
        if ($stmt->execute()) {
            $_SESSION['sukses'] = 'Semua data hasil radiologi untuk pasien ini berhasil dihapus';
            header("Location: ".$_SERVER['PHP_SELF']."?tab=hasil");
            exit;
        } else {
            throw new Exception("Error deleting records: " . $stmt->error);
        }
    } catch (Exception $e) {
        $_SESSION['error'] = 'Error: ' . $e->getMessage();
    }
}

// Handle form submission for editing examination result
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_edit'])) {
    $edit_id = $_POST['edit_id'];
    $no_rkm_medis = $_POST['no_rkm_medis'] ?? '';
    $tanggal_periksa = $_POST['tanggal_periksa'] ?? '';
    $jenis_pemeriksaan = $_POST['jenis_pemeriksaan'] ?? '';
    $hasil_diagnosa = $_POST['hasil_diagnosa'] ?? '';
    $keterangan = $_POST['keterangan'] ?? '';
    
    $tindakan_id = 0;
    $res = $koneksi->query("SELECT id FROM tindakan WHERE nama_tindakan = '$jenis_pemeriksaan' AND kategori = 'Radiologi'");
    if ($res && $res->num_rows > 0) {
        $row = $res->fetch_assoc();
        $tindakan_id = $row['id'];
    }
    
    $foto_hasil = $_POST['existing_foto'] ?? '';
    if (isset($_FILES['foto_hasil']) && $_FILES['foto_hasil']['error'] == UPLOAD_ERR_OK) {
        // Tentukan folder berdasarkan jenis pemeriksaan
        $folder = 'radiologi'; // default
        if (stripos($jenis_pemeriksaan, 'thorax') !== false || stripos($jenis_pemeriksaan, 'thoraks') !== false) {
            $folder = 'thorax';
        } elseif (stripos($jenis_pemeriksaan, 'usg') !== false) {
            $folder = 'usg';
        }
        
        $uploadDir = "../uploads/$folder/";
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        
        if (!empty($foto_hasil)) {
            // Hapus file lama di semua folder yang mungkin
            $possible_folders = ['thorax', 'usg', 'radiologi'];
            foreach ($possible_folders as $old_folder) {
                $old_file_path = "../uploads/$old_folder/" . $foto_hasil;
                if (file_exists($old_file_path)) {
                    unlink($old_file_path);
                }
            }
        }
        
        $fileExt = pathinfo($_FILES['foto_hasil']['name'], PATHINFO_EXTENSION);
        
        // Format penamaan file sesuai dengan data lama
        $no_rkm_medis_padded = str_pad($no_rkm_medis, 6, '0', STR_PAD_LEFT);
        $timestamp = time();
        $fileName = 'rad_' . $no_rkm_medis_padded . '_' . $timestamp . '.' . strtolower($fileExt);
        
        $targetPath = $uploadDir . $fileName;
        
        if (move_uploaded_file($_FILES['foto_hasil']['tmp_name'], $targetPath)) {
            $foto_hasil = $fileName;
        }
    }
    
    try {
        $stmt = $koneksi->prepare("UPDATE radiologi 
            SET no_rkm_medis = ?, 
                tindakan_id = ?, 
                jenis_pemeriksaan = ?, 
                tanggal_periksa = ?, 
                hasil_diagnosa = ?, 
                keterangan = ?, 
                foto_hasil = ? 
            WHERE id = ?");
        
        $stmt->bind_param('sisssssi', 
            $no_rkm_medis, 
            $tindakan_id,
            $jenis_pemeriksaan,
            $tanggal_periksa,
            $hasil_diagnosa,
            $keterangan,
            $foto_hasil,
            $edit_id
        );
        
        if ($stmt->execute()) {
            $_SESSION['sukses'] = 'Hasil radiologi berhasil diperbarui';
            header("Location: ".$_SERVER['PHP_SELF']."?tab=hasil");
            exit;
        } else {
            throw new Exception("Error updating result: " . $stmt->error);
        }
    } catch (Exception $e) {
        $_SESSION['error'] = 'Error: ' . $e->getMessage();
    }
}

// Handle batch edit form submission
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_edit_batch'])) {
    $edit_ids = $_POST['edit_id'] ?? [];
    $no_rkm_medis_array = $_POST['no_rkm_medis'] ?? [];
    $jenis_pemeriksaan_array = $_POST['jenis_pemeriksaan'] ?? [];
    $tanggal_periksa_array = $_POST['tanggal_periksa'] ?? [];
    $hasil_diagnosa_array = $_POST['hasil_diagnosa'] ?? [];
    $keterangan_array = $_POST['keterangan'] ?? [];
    $existing_foto_array = $_POST['existing_foto'] ?? [];
    
    $success_count = 0;
    $error_messages = [];
    
    foreach ($edit_ids as $index => $edit_id) {
        if (empty($edit_id)) continue;
        
        $no_rkm_medis = $no_rkm_medis_array[$index] ?? '';
        $jenis_pemeriksaan = $jenis_pemeriksaan_array[$index] ?? '';
        $tanggal_periksa = $tanggal_periksa_array[$index] ?? '';
        $hasil_diagnosa = $hasil_diagnosa_array[$index] ?? '';
        $keterangan = $keterangan_array[$index] ?? '';
        $existing_foto = $existing_foto_array[$index] ?? '';
        
        // Get tindakan_id
        $tindakan_id = 0;
        $res = $koneksi->query("SELECT id FROM tindakan WHERE nama_tindakan = '" . $koneksi->real_escape_string($jenis_pemeriksaan) . "' AND kategori = 'Radiologi'");
        if ($res && $res->num_rows > 0) {
            $row = $res->fetch_assoc();
            $tindakan_id = $row['id'];
        }
        
        $foto_hasil = $existing_foto;
        
        // Handle file upload if new file is provided
        if (isset($_FILES['foto_hasil']['name'][$index]) && $_FILES['foto_hasil']['error'][$index] == UPLOAD_ERR_OK) {
            // Determine folder based on examination type
            $folder = 'radiologi'; // default
            if (stripos($jenis_pemeriksaan, 'thorax') !== false || stripos($jenis_pemeriksaan, 'thoraks') !== false) {
                $folder = 'thorax';
            } elseif (stripos($jenis_pemeriksaan, 'usg') !== false) {
                $folder = 'usg';
            }
            
            $uploadDir = "../uploads/$folder/";
            if (!file_exists($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }
            
            // Delete old file if exists
            if (!empty($existing_foto)) {
                $possible_folders = ['thorax', 'usg', 'radiologi'];
                foreach ($possible_folders as $old_folder) {
                    $old_file_path = "../uploads/$old_folder/" . $existing_foto;
                    if (file_exists($old_file_path)) {
                        unlink($old_file_path);
                    }
                }
            }
            
            $fileExt = pathinfo($_FILES['foto_hasil']['name'][$index], PATHINFO_EXTENSION);
            
            // Format penamaan file sesuai dengan data lama
            $no_rkm_medis_padded = str_pad($no_rkm_medis, 6, '0', STR_PAD_LEFT);
            $timestamp = time();
            $fileName = 'rad_' . $no_rkm_medis_padded . '_' . $timestamp . '.' . strtolower($fileExt);
            
            $targetPath = $uploadDir . $fileName;
            
            if (move_uploaded_file($_FILES['foto_hasil']['tmp_name'][$index], $targetPath)) {
                $foto_hasil = $fileName;
            }
        }
        
        try {
            $stmt = $koneksi->prepare("UPDATE radiologi 
                SET no_rkm_medis = ?, 
                    tindakan_id = ?, 
                    jenis_pemeriksaan = ?, 
                    tanggal_periksa = ?, 
                    hasil_diagnosa = ?, 
                    keterangan = ?, 
                    foto_hasil = ? 
                WHERE id = ?");
            
            $stmt->bind_param('sisssssi', 
                $no_rkm_medis, 
                $tindakan_id,
                $jenis_pemeriksaan,
                $tanggal_periksa,
                $hasil_diagnosa,
                $keterangan,
                $foto_hasil,
                $edit_id
            );
            
            if ($stmt->execute()) {
                $success_count++;
            } else {
                throw new Exception("Error updating record ID $edit_id: " . $stmt->error);
            }
        } catch (Exception $e) {
            $error_messages[] = $e->getMessage();
        }
    }
    
    if ($success_count > 0) {
        $_SESSION['sukses'] = "Berhasil memperbarui $success_count data radiologi";
        if (!empty($error_messages)) {
            $_SESSION['sukses'] .= ". Beberapa error: " . implode(', ', $error_messages);
        }
        header("Location: ".$_SERVER['PHP_SELF']."?tab=hasil");
        exit;
    } else {
        $_SESSION['error'] = 'Gagal memperbarui data radiologi: ' . implode(', ', $error_messages);
    }
}

// Handle form submission for new examination type
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_new_type'])) {
    $new_type = trim($_POST['new_type_name'] ?? '');
    
    if (!empty($new_type)) {
        try {
            $stmt = $koneksi->prepare("SELECT COUNT(*) FROM tindakan WHERE nama_tindakan = ? AND kategori = 'Radiologi'");
            $stmt->bind_param('s', $new_type);
            $stmt->execute();
            $stmt->bind_result($count);
            $stmt->fetch();
            $stmt->close();
            
            if ($count == 0) {
                $stmt = $koneksi->prepare("INSERT INTO tindakan 
                    (nama_tindakan, kategori) 
                    VALUES (?, 'Radiologi')");
                $stmt->bind_param('s', $new_type);
                
                if ($stmt->execute()) {
                    $_SESSION['sukses'] = 'Jenis pemeriksaan radiologi baru berhasil ditambahkan';
                    header("Location: ".$_SERVER['PHP_SELF']."?tab=input");
                    exit;
                } else {
                    throw new Exception("Error adding new type: " . $stmt->error);
                }
                $stmt->close();
            } else {
                $_SESSION['error'] = 'Jenis pemeriksaan sudah ada';
            }
        } catch (Exception $e) {
            error_log("Error adding new type: " . $e->getMessage());
            $_SESSION['error'] = 'Error: ' . $e->getMessage();
        }
    } else {
        $_SESSION['error'] = 'Nama jenis pemeriksaan tidak boleh kosong';
    }
}

// =============================================================================
// PROSES UPLOAD PDF (AJAX) - RADIOLOGI (MODIFIED: UPDATE ALL RECORDS WITH SAME REGISTRASI)
// =============================================================================

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['upload_pdf_radiologi'])) {
    // Bersihkan semua output buffer
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/json');
    
    $response = ['success' => false, 'error' => ''];
    
    try {
        $radiologi_id = isset($_POST['radiologi_id']) ? intval($_POST['radiologi_id']) : 0;
        
        if ($radiologi_id <= 0) {
            throw new Exception('ID Radiologi tidak valid');
        }
        
        // Ambil data registrasi_mcu_id dan no_rkm_medis dari database
        $query_data = $koneksi->prepare("
            SELECT r.id, r.registrasi_mcu_id, r.no_rkm_medis, r.file_pdf,
                   p.nm_pasien, r.tanggal_periksa
            FROM radiologi r
            JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
            WHERE r.id = ?
        ");
        $query_data->bind_param('i', $radiologi_id);
        $query_data->execute();
        $result_data = $query_data->get_result();
        
        if ($result_data->num_rows == 0) {
            throw new Exception('Data Radiologi tidak ditemukan');
        }
        
        $data_radiologi = $result_data->fetch_assoc();
        $registrasi_id = $data_radiologi['registrasi_mcu_id'];
        $no_rkm_medis = $data_radiologi['no_rkm_medis'];
        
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
        
        // Tentukan direktori upload PDF: var/www/html/emcu/uploads/radiologi_pdf/
        $upload_dir = dirname(dirname(__FILE__)) . '/uploads/radiologi_pdf/';
        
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
        
        // Cek file PDF lama pada registrasi yang sama
        $check_old_pdf = $koneksi->prepare("SELECT file_pdf FROM radiologi WHERE registrasi_mcu_id = ? AND file_pdf IS NOT NULL LIMIT 1");
        $check_old_pdf->bind_param('i', $registrasi_id);
        $check_old_pdf->execute();
        $old_pdf_result = $check_old_pdf->get_result();
        $old_pdf_data = $old_pdf_result->fetch_assoc();
        
        if ($old_pdf_data && !empty($old_pdf_data['file_pdf'])) {
            $old_file = $upload_dir . $old_pdf_data['file_pdf'];
            if (file_exists($old_file)) {
                unlink($old_file);
            }
        }
        
        // Buat nama file baru: radiologi_registrasiid_nomorrekammedis.pdf
        // Contoh: radiologi_519_005460.pdf
        $new_filename = sprintf(
            'radiologi_%d_%s.pdf',
            $registrasi_id,
            $no_rkm_medis
        );
        
        // Bersihkan nama file dari karakter yang tidak diinginkan
        $new_filename = preg_replace('/[^a-zA-Z0-9_.-]/', '_', $new_filename);
        
        $upload_path = $upload_dir . $new_filename;
        
        if (move_uploaded_file($file_tmp, $upload_path)) {
            // UPDATE ke SEMUA record radiologi dengan registrasi_mcu_id yang sama
            $update = $koneksi->prepare("UPDATE radiologi SET file_pdf = ? WHERE registrasi_mcu_id = ?");
            $update->bind_param('si', $new_filename, $registrasi_id);
            
            if ($update->execute()) {
                $response = [
                    'success' => true,
                    'message' => 'File PDF berhasil diupload untuk semua pemeriksaan radiologi',
                    'filename' => $new_filename,
                    'registrasi_id' => $registrasi_id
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
// PROSES HAPUS PDF (AJAX) - RADIOLOGI (MODIFIED: DELETE FROM ALL RECORDS WITH SAME REGISTRASI)
// =============================================================================

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['delete_pdf_radiologi'])) {
    // Bersihkan semua output buffer
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/json');
    
    $response = ['success' => false, 'error' => ''];
    
    try {
        $radiologi_id = isset($_POST['radiologi_id']) ? intval($_POST['radiologi_id']) : 0;
        
        if ($radiologi_id <= 0) {
            throw new Exception('ID tidak valid');
        }
        
        // Ambil registrasi_mcu_id terlebih dahulu
        $query_reg = $koneksi->prepare("SELECT registrasi_mcu_id, file_pdf FROM radiologi WHERE id = ?");
        $query_reg->bind_param('i', $radiologi_id);
        $query_reg->execute();
        $result_reg = $query_reg->get_result();
        $data_reg = $result_reg->fetch_assoc();
        
        if (!$data_reg) {
            throw new Exception('Data tidak ditemukan');
        }
        
        $registrasi_id = $data_reg['registrasi_mcu_id'];
        $file_pdf_name = $data_reg['file_pdf'];
        
        if (!empty($file_pdf_name)) {
            // Update directory to var/www/html/emcu/uploads/radiologi_pdf/
            $upload_dir = dirname(dirname(__FILE__)) . '/uploads/radiologi_pdf/';
            $file_path = $upload_dir . $file_pdf_name;
            
            if (file_exists($file_path)) {
                unlink($file_path);
            }
            
            // Update ke SEMUA record radiologi dengan registrasi_mcu_id yang sama
            $update = $koneksi->prepare("UPDATE radiologi SET file_pdf = NULL WHERE registrasi_mcu_id = ?");
            $update->bind_param('i', $registrasi_id);
            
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

// Handle form submission for radiologi results - MODIFIED FOR USG MULTIPLE IMAGES WITH PDF (SAME PDF FOR ALL RECORDS)
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_hasil'])) {
    $no_rkm_medis = $_POST['no_rkm_medis'] ?? '';
    $nama_pasien = $_POST['nama_pasien'] ?? '';
    $tanggal_periksa = $_POST['tanggal_periksa'] ?? date('Y-m-d');
    $registrasi_mcu_id = $_POST['registrasi_mcu_id'] ?? 0;
    
    // Handle multiple form inputs
    $jenis_pemeriksaan_array = $_POST['jenis_pemeriksaan'] ?? [];
    $hasil_diagnosa_array = $_POST['hasil_diagnosa'] ?? [];
    $keterangan_array = $_POST['keterangan'] ?? [];
    $foto_hasil_array = $_FILES['foto_hasil'] ?? [];
    
    // Variabel untuk PDF
    $pdf_filename = '';
    
    // Proses upload file PDF jika ada (hanya sekali untuk semua pemeriksaan)
    if (isset($_FILES['pdf_file']) && $_FILES['pdf_file']['error'] == UPLOAD_ERR_OK) {
        $pdf_tmp = $_FILES['pdf_file']['tmp_name'];
        $pdf_name = $_FILES['pdf_file']['name'];
        $pdf_size = $_FILES['pdf_file']['size'];
        $pdf_ext = strtolower(pathinfo($pdf_name, PATHINFO_EXTENSION));
        
        if ($pdf_ext === 'pdf') {
            $max_size = 5 * 1024 * 1024;
            if ($pdf_size <= $max_size) {
                // Tentukan direktori upload PDF
                $pdf_upload_dir = dirname(dirname(__FILE__)) . '/uploads/radiologi_pdf/';
                
                if (!file_exists($pdf_upload_dir)) {
                    mkdir($pdf_upload_dir, 0777, true);
                }
                
                // Buat nama file: radiologi_registrasiid_nomorrekammedis.pdf
                $pdf_filename = sprintf(
                    'radiologi_%d_%s.pdf',
                    $registrasi_mcu_id,
                    $no_rkm_medis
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
    
    $success_count = 0;
    $error_messages = [];
    
    foreach ($jenis_pemeriksaan_array as $index => $jenis_pemeriksaan) {
        if (empty($jenis_pemeriksaan)) continue;
        
        $hasil_diagnosa = $hasil_diagnosa_array[$index] ?? '';
        $keterangan = $keterangan_array[$index] ?? '';
        
        // Get tindakan_id from database
        $tindakan_id = 0;
        $res = $koneksi->query("SELECT id FROM tindakan WHERE nama_tindakan = '" . $koneksi->real_escape_string($jenis_pemeriksaan) . "' AND kategori = 'Radiologi'");
        if ($res && $res->num_rows > 0) {
            $row = $res->fetch_assoc();
            $tindakan_id = $row['id'];
        } else {
            $error_messages[] = "Jenis pemeriksaan '$jenis_pemeriksaan' tidak ditemukan dalam database";
            continue;
        }
        
        // Handle file upload - khusus USG bisa upload maksimal 3 gambar
        $foto_hasil_1 = '';
        $foto_hasil_2 = '';
        $foto_hasil_3 = '';
        
        // Tentukan folder dan format penamaan berdasarkan jenis pemeriksaan
        $is_usg = stripos($jenis_pemeriksaan, 'usg') !== false;
        $folder = $is_usg ? 'usg' : 'radiologi';
        $max_files = $is_usg ? 3 : 1;
        
        $uploadDir = "../uploads/$folder/";
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        
        // Process uploaded files - maksimal 3 untuk USG, 1 untuk lainnya
        for ($i = 0; $i < $max_files; $i++) {
            if (isset($foto_hasil_array['name'][$index][$i]) && 
                $foto_hasil_array['error'][$index][$i] == UPLOAD_ERR_OK) {
                
                $fileExt = pathinfo($foto_hasil_array['name'][$index][$i], PATHINFO_EXTENSION);
                
                // Format penamaan file sesuai dengan data lama
                $no_rkm_medis_padded = str_pad($no_rkm_medis, 6, '0', STR_PAD_LEFT);
                $timestamp = time();
                
                if ($is_usg) {
                    // Untuk USG: usg_000003_timestamp_X.jpg (X=1,2,3)
                    $fileName = 'usg_' . $no_rkm_medis_padded . '_' . $timestamp . '_' . ($i + 1) . '.' . strtolower($fileExt);
                } else {
                    // Untuk radiologi lainnya: rad_000003_timestamp.jpg
                    $fileName = 'rad_' . $no_rkm_medis_padded . '_' . $timestamp . '.' . strtolower($fileExt);
                }
                
                $targetPath = $uploadDir . $fileName;
                
                if (move_uploaded_file($foto_hasil_array['tmp_name'][$index][$i], $targetPath)) {
                    // Assign to appropriate column
                    if ($i == 0) $foto_hasil_1 = $fileName;
                    elseif ($i == 1) $foto_hasil_2 = $fileName;
                    elseif ($i == 2) $foto_hasil_3 = $fileName;
                }
            }
        }
        
        try {
            $stmt = $koneksi->prepare("INSERT INTO radiologi 
                (no_rkm_medis, registrasi_mcu_id, tindakan_id, jenis_pemeriksaan, 
                 tanggal_periksa, hasil_diagnosa, keterangan, foto_hasil, foto_hasil_2, foto_hasil_3, file_pdf) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            
            $stmt->bind_param('siissssssss', 
                $no_rkm_medis, 
                $registrasi_mcu_id,
                $tindakan_id,
                $jenis_pemeriksaan,
                $tanggal_periksa,
                $hasil_diagnosa,
                $keterangan,
                $foto_hasil_1,
                $foto_hasil_2,
                $foto_hasil_3,
                $pdf_filename  // PDF yang sama untuk semua record
            );
            
            if ($stmt->execute()) {
                $success_count++;
            } else {
                throw new Exception("Error saving result for $jenis_pemeriksaan: " . $stmt->error);
            }
        } catch (Exception $e) {
            $error_messages[] = $e->getMessage();
        }
    }
    
    if ($success_count > 0) {
        $_SESSION['sukses'] = "Berhasil menyimpan $success_count hasil radiologi";
        if (!empty($error_messages)) {
            $_SESSION['sukses'] .= ". Beberapa error: " . implode(', ', $error_messages);
        }
        header("Location: ".$_SERVER['PHP_SELF']."?tab=hasil");
        exit;
    } else {
        $_SESSION['error'] = 'Gagal menyimpan hasil radiologi: ' . implode(', ', $error_messages);
    }
}

// =============================================================================
// 5. INISIALISASI VARIABEL
// =============================================================================

// Display success/error messages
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

// Filter parameters untuk tab input
$tanggal_mulai = $_GET['tanggal_mulai'] ?? date('Y-m-d', strtotime('-1 week'));
$tanggal_selesai = $_GET['tanggal_selesai'] ?? date('Y-m-d');
$perusahaan_filter = $_GET['perusahaan'] ?? '';
$nama_filter = $_GET['nama'] ?? '';

// =============================================================================
// 6. QUERY UNTUK TAB INPUT (PASIEN YANG BELUM RADIOLOGI LENGKAP)
// =============================================================================

// Get all radiologi examination types
$jenis_pemeriksaan_list = [];
try {
    $result = $koneksi->query("SELECT id, nama_tindakan FROM tindakan WHERE kategori = 'Radiologi' ORDER BY nama_tindakan");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $jenis_pemeriksaan_list[$row['id']] = $row['nama_tindakan'];
        }
    }
} catch (Exception $e) {
    $notif .= '<div class="alert alert-danger">Error fetching examination types: ' . $e->getMessage() . '</div>';
}

// QUERY: Ambil semua pasien yang memiliki permintaan radiologi
$pasien_list = [];
try {
    $result = $koneksi->query("
        SELECT 
            r.id as registrasi_id, 
            r.no_rkm_medis, 
            p.nm_pasien, 
            IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan,
            r.paket_id, 
            r.tindakan_ids, 
            r.tanggal
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE (
            -- Cek apakah ada tindakan radiologi dari paket
            r.paket_id IN (
                SELECT DISTINCT pd.paket_id 
                FROM paket_detail pd
                JOIN tindakan t ON pd.tindakan_id = t.id
                WHERE t.kategori = 'Radiologi'
            )
            OR 
            -- Cek apakah ada tindakan radiologi individual
            EXISTS (
                SELECT 1 
                FROM tindakan t 
                WHERE FIND_IN_SET(t.id, r.tindakan_ids) 
                AND t.kategori = 'Radiologi'
            )
        )
        ORDER BY r.tanggal DESC
    ");
    
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $all_radiologi_items = [];
            $pending_radiologi_items = [];
            $completed_radiologi_items = [];
            
            // Get all radiologi items from package
            if ($row['paket_id']) {
                $package_query = $koneksi->query("
                    SELECT t.id, t.nama_tindakan 
                    FROM paket_detail pd
                    JOIN tindakan t ON pd.tindakan_id = t.id
                    WHERE pd.paket_id = {$row['paket_id']}
                    AND t.kategori = 'Radiologi'
                ");
                if ($package_query) {
                    while ($item = $package_query->fetch_assoc()) {
                        $all_radiologi_items[] = $item['nama_tindakan'];
                    }
                }
            }
            
            // Get radiologi items from individual actions
            if ($row['tindakan_ids']) {
                $tindakan_ids_array = explode(',', $row['tindakan_ids']);
                $tindakan_ids_clean = array_filter(array_map('intval', $tindakan_ids_array));
                
                if (!empty($tindakan_ids_clean)) {
                    $tindakan_ids_string = implode(',', $tindakan_ids_clean);
                    $items_query = $koneksi->query("
                        SELECT id, nama_tindakan 
                        FROM tindakan 
                        WHERE id IN ($tindakan_ids_string)
                        AND kategori = 'Radiologi'
                    ");
                    if ($items_query) {
                        while ($item = $items_query->fetch_assoc()) {
                            $all_radiologi_items[] = $item['nama_tindakan'];
                        }
                    }
                }
            }
            
            // Remove duplicates
            $all_radiologi_items = array_unique($all_radiologi_items);
            
            // Check which items don't have results yet
            foreach ($all_radiologi_items as $item) {
                $check_query = $koneksi->query("
                    SELECT COUNT(*) 
                    FROM radiologi 
                    WHERE no_rkm_medis = '{$row['no_rkm_medis']}' 
                    AND registrasi_mcu_id = {$row['registrasi_id']}
                    AND jenis_pemeriksaan = '" . $koneksi->real_escape_string($item) . "'
                ");
                if ($check_query) {
                    $count = $check_query->fetch_row()[0];
                    if ($count == 0) {
                        $pending_radiologi_items[] = $item;
                    } else {
                        $completed_radiologi_items[] = $item;
                    }
                }
            }
            
            // Hanya tambahkan ke list jika ada item radiologi dan masih ada yang pending
            if (!empty($all_radiologi_items) && !empty($pending_radiologi_items)) {
                $row['all_radiologi_items'] = $all_radiologi_items;
                $row['pending_radiologi_items'] = $pending_radiologi_items;
                $row['completed_radiologi_items'] = $completed_radiologi_items;
                $row['progress_status'] = count($completed_radiologi_items) . '/' . count($all_radiologi_items);
                $pasien_list[] = $row;
            }
        }
    }
} catch (Exception $e) {
    $notif .= '<div class="alert alert-danger">Error fetching patient data: ' . $e->getMessage() . '</div>';
}

// =============================================================================
// 7. QUERY UNTUK TAB HASIL (DENGAN PAGINATION DAN SEARCH) - MODIFIED: AMBIL FILE_PDF DARI SALAH SATU RECORD
// =============================================================================

// Parameter untuk tab hasil
$search = $_GET['search'] ?? '';
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = isset($_GET['limit']) && is_numeric($_GET['limit']) ? (int)$_GET['limit'] : 10;
$offset = ($page - 1) * $limit;

// Query dasar dengan search - MODIFIED: Ambil file_pdf dari salah satu record (MAX)
$query_hasil = "SELECT SQL_CALC_FOUND_ROWS
                r.registrasi_mcu_id,
                r.no_rkm_medis, 
                p.nm_pasien, 
                IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan,
                GROUP_CONCAT(DISTINCT r.jenis_pemeriksaan ORDER BY r.jenis_pemeriksaan SEPARATOR ', ') as semua_pemeriksaan,
                COUNT(r.id) as jumlah_pemeriksaan,
                MAX(r.tanggal_periksa) as tanggal_periksa_terbaru,
                MIN(r.tanggal_periksa) as tanggal_periksa_terlama,
                MAX(r.file_pdf) as file_pdf
                FROM radiologi r
                JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
                JOIN registrasi_mcu rm ON r.registrasi_mcu_id = rm.id
                LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
                WHERE 1=1";

$query_count = "SELECT COUNT(DISTINCT r.registrasi_mcu_id) as total
                FROM radiologi r
                JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
                JOIN registrasi_mcu rm ON r.registrasi_mcu_id = rm.id
                LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
                WHERE 1=1";

// Tambahkan kondisi search jika ada
if (!empty($search)) {
    $search_term = "%" . $search . "%";
    $query_hasil .= " AND (p.nm_pasien LIKE ? OR r.no_rkm_medis LIKE ? OR pr.nama_perusahaan LIKE ?)";
    $query_count .= " AND (p.nm_pasien LIKE ? OR r.no_rkm_medis LIKE ? OR pr.nama_perusahaan LIKE ?)";
}

$query_hasil .= " GROUP BY r.registrasi_mcu_id, r.no_rkm_medis, p.nm_pasien, pr.nama_perusahaan
                  ORDER BY MAX(r.tanggal_periksa) DESC LIMIT ? OFFSET ?";

$hasil_radiologi = [];
$total_rows = 0;
$total_pages = 0;

try {
    // Hitung total rows untuk pagination
    $count_stmt = $koneksi->prepare($query_count);
    if (!$count_stmt) throw new Exception("Error preparing count query: " . $koneksi->error);
    
    if (!empty($search)) {
        $count_stmt->bind_param('sss', $search_term, $search_term, $search_term);
    }
    
    if (!$count_stmt->execute()) throw new Exception("Error executing count query: " . $count_stmt->error);
    
    $count_result = $count_stmt->get_result();
    if ($count_result && $count_row = $count_result->fetch_assoc()) {
        $total_rows = $count_row['total'];
        $total_pages = ceil($total_rows / $limit);
    }
    
    // Query data dengan pagination
    $stmt = $koneksi->prepare($query_hasil);
    if (!$stmt) throw new Exception("Error preparing result query: " . $koneksi->error);
    
    if (!empty($search)) {
        $stmt->bind_param('sssii', $search_term, $search_term, $search_term, $limit, $offset);
    } else {
        $stmt->bind_param('ii', $limit, $offset);
    }
    
    if (!$stmt->execute()) throw new Exception("Error executing result query: " . $stmt->error);
    
    $result = $stmt->get_result();
    if (!$result) throw new Exception("Error getting result: " . $stmt->error);
    
    while ($h = $result->fetch_assoc()) {
        // Ambil salah satu ID radiologi untuk keperluan upload PDF (ambil ID pertama dari registrasi ini)
        $id_query = $koneksi->prepare("SELECT id FROM radiologi WHERE registrasi_mcu_id = ? LIMIT 1");
        $id_query->bind_param('i', $h['registrasi_mcu_id']);
        $id_query->execute();
        $id_result = $id_query->get_result();
        if ($id_row = $id_result->fetch_assoc()) {
            $h['id'] = $id_row['id'];
        } else {
            $h['id'] = 0;
        }
        $hasil_radiologi[] = $h;
    }
    
} catch (Exception $e) {
    $notif .= '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
}

// =============================================================================
// 8. INCLUDE KOMPONEN LAYOUT
// =============================================================================

// Include header dulu
include 'header.php';
?>

<?php
// Include sidebar secara manual
include 'sidebar.php';
?>

<!-- Content Wrapper -->
<div id="content-wrapper" class="d-flex flex-column">
    <!-- Main Content -->
    <div id="content">
        <?php
        // Include navbar secara manual
        include 'navbar.php';
        ?>
        
        <!-- Begin Page Content -->
        <div class="container-fluid">

            <!-- Page Heading -->
            <div class="d-sm-flex align-items-center justify-content-between mb-4">
                <h1 class="h3 mb-0 text-gray-800">Input Hasil Radiologi</h1>
                <div class="text-muted small"><?php echo date('l, d F Y'); ?></div>
            </div>

            <!-- Notifications -->
            <?= $notif ?>

            <!-- Navigation Tabs -->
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

            <!-- Tab Content -->
            <div class="tab-content">
                <!-- Input Tab -->
                <div class="tab-pane fade <?= (!isset($_GET['tab']) || $_GET['tab'] == 'input') ? 'show active' : '' ?>" id="input">
                    <!-- Search Filter -->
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

                    <form method="post" enctype="multipart/form-data" id="radiologiForm">
                        <!-- Patient Selection Card -->
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-light">
                                <h6 class="m-0 font-weight-bold"><i class="fas fa-user mr-2"></i>Pilih Pasien dengan Permintaan Radiologi</h6>
                            </div>
                            <div class="card-body">
                                <?php if (empty($pasien_list)): ?>
                                    <div class="alert alert-success">
                                        <i class="fas fa-check-circle mr-2"></i>Tidak ada pasien yang membutuhkan input hasil radiologi
                                    </div>
                                <?php else: ?>
                                    <div class="alert alert-info">
                                        <i class="fas fa-info-circle mr-2"></i>
                                        Ditemukan <strong><?= count($pasien_list) ?> pasien</strong> dengan permintaan radiologi yang belum diproses
                                    </div>
                                    <div class="table-responsive">
                                        <table class="table table-bordered table-hover">
                                            <thead class="thead-light">
                                                32
                                                    <th class="text-center">Pilih</th>
                                                    <th>No. RM</th>
                                                    <th>Nama Pasien</th>
                                                    <th>Perusahaan</th>
                                                    <th>Tanggal Daftar</th>
                                                    <th>Status</th>
                                                    <th>Detail Item Radiologi</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($pasien_list as $p): ?>
                                                <tr class="patient-selection">
                                                    <td class="text-center">
                                                        <input type="radio" name="registrasi_mcu_id" value="<?= $p['registrasi_id'] ?>" required
                                                            data-no_rkm_medis="<?= $p['no_rkm_medis'] ?>"
                                                            data-nama="<?= htmlspecialchars($p['nm_pasien']) ?>"
                                                            data-perusahaan="<?= htmlspecialchars($p['perusahaan']) ?>"
                                                            data-pending-items="<?= !empty($p['pending_radiologi_items']) ? htmlspecialchars(implode(', ', $p['pending_radiologi_items'])) : '' ?>"
                                                            data-completed-items="<?= !empty($p['completed_radiologi_items']) ? htmlspecialchars(implode(', ', $p['completed_radiologi_items'])) : '' ?>"
                                                            data-all-items="<?= !empty($p['all_radiologi_items']) ? htmlspecialchars(implode(', ', $p['all_radiologi_items'])) : '' ?>">
                                                    </td>
                                                    <td>
                                                        <span class="badge badge-primary">
                                                            <?= htmlspecialchars($p['no_rkm_medis']) ?>
                                                        </span>
                                                    </td>
                                                    <td><?= htmlspecialchars($p['nm_pasien']) ?></td>
                                                    <td><?= htmlspecialchars($p['perusahaan'] ?? '-') ?></td>
                                                    <td><?= !empty($p['tanggal']) ? date('d-m-Y', strtotime($p['tanggal'])) : 'N/A' ?></td>
                                                    <td>
                                                        <?php if (isset($p['progress_status'])): ?>
                                                            <span class="badge badge-<?= $p['progress_status'] == '0/' . count($p['all_radiologi_items']) ? 'warning' : 'info' ?>">
                                                                <?= $p['progress_status'] ?>
                                                            </span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <?php if (!empty($p['all_radiologi_items'])): ?>
                                                            <div class="d-flex flex-wrap">
                                                                <?php foreach ($p['all_radiologi_items'] as $item): ?>
                                                                    <?php if (in_array($item, $p['pending_radiologi_items'])): ?>
                                                                        <span class="radiologi-item pending">
                                                                            <?= htmlspecialchars($item) ?>
                                                                            <span class="status-badge badge badge-warning">Belum</span>
                                                                        </span>
                                                                    <?php else: ?>
                                                                        <span class="radiologi-item completed">
                                                                            <?= htmlspecialchars($item) ?>
                                                                            <span class="status-badge badge badge-success">Selesai</span>
                                                                        </span>
                                                                    <?php endif; ?>
                                                                <?php endforeach; ?>
                                                            </div>
                                                            <div class="progress-info">
                                                                Progress: <?= count($p['completed_radiologi_items']) ?> dari <?= count($p['all_radiologi_items']) ?> item selesai
                                                            </div>
                                                        <?php else: ?>
                                                            <span class="text-muted">Tidak ada item radiologi</span>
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
                        <!-- Radiologi Input Form -->
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-light">
                                <h6 class="m-0 font-weight-bold"><i class="fas fa-x-ray mr-2"></i>Form Input Hasil Radiologi</h6>
                            </div>
                            <div class="card-body">
                                <div class="form-row">
                                    <div class="col-md-4 mb-3">
                                        <label>No. Rekam Medis</label>
                                        <input type="text" class="form-control" id="selected_no_rkm_medis" readonly>
                                        <input type="hidden" name="no_rkm_medis" id="no_rkm_medis">
                                        <input type="hidden" name="registrasi_mcu_id" id="registrasi_mcu_id">
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label>Nama Pasien</label>
                                        <input type="text" class="form-control" id="nama_pasien" name="nama_pasien" readonly>
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label>Perusahaan</label>
                                        <input type="text" class="form-control" id="perusahaan" readonly>
                                    </div>
                                </div>

                                <div class="form-group">
                                    <label>Tanggal Pemeriksaan</label>
                                    <input type="date" name="tanggal_periksa" class="form-control" value="<?= date('Y-m-d') ?>" required>
                                </div>

                                <div class="form-group">
                                    <label><i class="fas fa-file-pdf mr-2"></i>Upload File PDF (Hasil Lengkap)</label>
                                    <div class="custom-file">
                                        <input type="file" class="custom-file-input" id="pdf_file" name="pdf_file" accept=".pdf">
                                        <label class="custom-file-label" for="pdf_file">Pilih file PDF...</label>
                                    </div>
                                    <small class="form-text text-muted">Format: PDF, maksimal 5MB. File PDF ini akan digunakan untuk SEMUA pemeriksaan radiologi pasien ini.</small>
                                </div>

                                <div class="radiologi-items-container mb-3">
                                    <label class="font-weight-bold">Status Item Radiologi:</label>
                                    <div id="radiologi_items_display" class="mt-2">
                                        <span class="text-muted">Pilih pasien terlebih dahulu</span>
                                    </div>
                                    <div id="progress_info" class="progress-info"></div>
                                </div>

                                <!-- Form Section 1 -->
                                <div class="form-section" id="form-section-1">
                                    <h6 class="text-primary">
                                        <i class="fas fa-x-ray mr-1"></i> Pemeriksaan 1
                                        <span id="upload-info-1" class="badge badge-info ml-2"></span>
                                    </h6>
                                    
                                    <div class="form-group">
                                        <label for="jenis_pemeriksaan_1">Jenis Pemeriksaan</label>
                                        <div class="input-group">
                                            <select class="form-control jenis-pemeriksaan-select" id="jenis_pemeriksaan_1" name="jenis_pemeriksaan[]" required onchange="updateUploadFields(1)">
                                                <option value="">-- Pilih Jenis Pemeriksaan --</option>
                                                <?php foreach ($jenis_pemeriksaan_list as $id => $nama): ?>
                                                    <option value="<?= htmlspecialchars($nama) ?>"><?= htmlspecialchars($nama) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <div class="input-group-append">
                                                <button class="btn btn-outline-secondary" type="button" data-toggle="modal" data-target="#newTypeModal">
                                                    <i class="fas fa-plus"></i> Baru
                                                </button>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="form-group">
                                        <label>Foto Hasil Radiologi</label>
                                        <div id="upload-fields-1">
                                            <!-- Upload fields akan di-generate oleh JavaScript -->
                                        </div>
                                        <small class="form-text text-muted">Format: JPG/PNG, maksimal 2MB per gambar</small>
                                    </div>

                                    <div class="form-group">
                                        <label>Hasil Pemeriksaan</label>
                                        <textarea name="hasil_diagnosa[]" class="form-control" rows="3" required></textarea>
                                    </div>

                                    <div class="form-group">
                                        <label>Kesan Dokter</label>
                                        <textarea name="keterangan[]" class="form-control" rows="3" required></textarea>
                                    </div>
                                </div>

                                <!-- Additional form sections will be added here by JavaScript -->
                                <div id="additional-forms"></div>

                                <!-- Button to add another form -->
                                <div class="text-center mb-3">
                                    <button type="button" id="addAnotherBtn" class="btn btn-outline-primary add-another-btn" style="display: none;">
                                        <i class="fas fa-plus-circle mr-1"></i> Tambah Pemeriksaan Lainnya
                                    </button>
                                </div>

                                <div class="d-flex justify-content-between">
                                    <button type="submit" name="submit_hasil" class="btn btn-success">
                                        <i class="fas fa-save mr-2"></i> Simpan Semua Hasil
                                    </button>
                                    <button type="reset" class="btn btn-secondary">
                                        <i class="fas fa-undo mr-2"></i> Reset
                                    </button>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                    </form>
                </div>

                <!-- Results Tab -->
                <div class="tab-pane fade <?= (isset($_GET['tab']) && $_GET['tab'] == 'hasil') ? 'show active' : '' ?>" id="hasil">
                    <!-- SEARCH FORM -->
                    <div class="card shadow-sm mb-4">
                        <div class="card-header bg-light">
                            <h6 class="m-0 font-weight-bold"><i class="fas fa-search mr-2"></i>Cari Data Radiologi</h6>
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
                                    <small class="form-text text-muted">Masukkan kata kunci untuk mencari data radiologi</small>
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
                            <h6 class="m-0 font-weight-bold"><i class="fas fa-list mr-2"></i>Data Hasil Radiologi</h6>
                            <div>
                                <a href="input_radiologi.php" class="btn btn-sm btn-primary">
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
                                            <th>Tgl. Periksa</th>
                                            <th>No. RM</th>
                                            <th>Nama Pasien</th>
                                            <th>Perusahaan</th>
                                            <th>Jenis Pemeriksaan</th>
                                            <th class="text-center">Jumlah</th>
                                            <th class="text-center">Status PDF</th>
                                            <th class="text-center">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($hasil_radiologi)): ?>
                                            <tr>
                                                <td colspan="9" class="text-center py-4">
                                                    <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                                                    <p class="text-muted"><?= !empty($search) ? 'Tidak ada data yang sesuai dengan pencarian' : 'Tidak ada data hasil radiologi' ?></p>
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
                                            foreach ($hasil_radiologi as $i => $row): 
                                                // Format tanggal
                                                $tanggal_display = '';
                                                if ($row['tanggal_periksa_terlama'] == $row['tanggal_periksa_terbaru']) {
                                                    $tanggal_display = date('d-m-Y', strtotime($row['tanggal_periksa_terbaru']));
                                                } else {
                                                    $tanggal_display = date('d-m-Y', strtotime($row['tanggal_periksa_terlama'])) . ' s/d ' . 
                                                                     date('d-m-Y', strtotime($row['tanggal_periksa_terbaru']));
                                                }
                                            ?>
                                            <tr>
                                                <td class="text-center"><?= $start_number + $i ?></td>
                                                <td><?= $tanggal_display ?></td>
                                                <td>
                                                    <span class="badge badge-primary">
                                                        <?= htmlspecialchars($row['no_rkm_medis']) ?>
                                                    </span>
                                                </td>
                                                <td><?= htmlspecialchars($row['nm_pasien']) ?></td>
                                                <td><?= htmlspecialchars($row['perusahaan'] ?? '-') ?></td>
                                                <td>
                                                    <span class="jenis-pemeriksaan" 
                                                          title="<?= htmlspecialchars($row['semua_pemeriksaan']) ?>"
                                                          style="cursor: help;">
                                                        <?= htmlspecialchars($row['semua_pemeriksaan']) ?>
                                                    </span>
                                                </td>
                                                <td class="text-center">
                                                    <span class="badge badge-primary"><?= $row['jumlah_pemeriksaan'] ?> pemeriksaan</span>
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
                                                            data-registrasi-id="<?= $row['registrasi_mcu_id'] ?>"
                                                            data-no-rkm-medis="<?= htmlspecialchars($row['no_rkm_medis']) ?>"
                                                            title="Detail">
                                                        <i class="fas fa-eye"></i>
                                                    </button>
                                                    <button class="btn btn-sm btn-warning btn-edit" 
                                                            data-registrasi-id="<?= $row['registrasi_mcu_id'] ?>"
                                                            title="Edit">
                                                        <i class="fas fa-edit"></i>
                                                    </button>
                                                    <a href="cetak_radiologi.php?registrasi_mcu_id=<?= $row['registrasi_mcu_id'] ?>" 
                                                       target="_blank" 
                                                       class="btn btn-sm btn-success"
                                                       title="Cetak">
                                                        <i class="fas fa-print"></i>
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
                                                    <a href="../uploads/radiologi_pdf/<?= $row['file_pdf'] ?>" target="_blank" class="btn btn-sm btn-info" title="Lihat PDF">
                                                        <i class="fas fa-eye"></i>
                                                    </a>
                                                    <button class="btn btn-sm btn-danger btn-delete-pdf" data-id="<?= $row['id'] ?>" title="Hapus PDF">
                                                        <i class="fas fa-trash-alt"></i>
                                                    </button>
                                                    <?php endif; ?>
                                                    <button class="btn btn-sm btn-danger btn-delete-batch" 
                                                            data-registrasi-id="<?= $row['registrasi_mcu_id'] ?>"
                                                            data-nama="<?= htmlspecialchars($row['nm_pasien']) ?>"
                                                            title="Hapus Semua">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>

                            <!-- PAGINATION -->
                            <?php if ($total_pages > 1): ?>
                            <nav aria-label="Page navigation" class="mt-4">
                                <ul class="pagination justify-content-center">
                                    <!-- Previous button -->
                                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                                        <a class="page-link" href="?tab=hasil&page=<?= $page-1 ?>&search=<?= urlencode($search) ?>&limit=<?= $limit ?>" aria-label="Previous">
                                            <span aria-hidden="true">&laquo;</span>
                                            <span class="sr-only">Previous</span>
                                        </a>
                                    </li>
                                    
                                    <!-- Page numbers -->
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
                                    
                                    <!-- Next button -->
                                    <li class="page-item <?= $page >= $total_pages ? 'disabled' : '' ?>">
                                        <a class="page-link" href="?tab=hasil&page=<?= $page+1 ?>&search=<?= urlencode($search) ?>&limit=<?= $limit ?>" aria-label="Next">
                                            <span aria-hidden="true">&raquo;</span>
                                            <span class="sr-only">Next</span>
                                        </a>
                                    </li>
                                </ul>
                                <div class="text-center text-muted mt-2">
                                    Menampilkan <?= count($hasil_radiologi) ?> dari <?= $total_rows ?> data
                                    (Halaman <?= $page ?> dari <?= $total_pages ?>)
                                </div>
                            </nav>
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
                <h5 class="modal-title">
                    <i class="fas fa-info-circle mr-2"></i>Detail Hasil Radiologi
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
                    <i class="fas fa-edit mr-2"></i>Edit Hasil Radiologi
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
                <p>Apakah Anda yakin ingin menghapus semua hasil radiologi untuk pasien <span id="deletePatientName" class="font-weight-bold"></span>?</p>
                <p class="text-danger">
                    <i class="fas fa-exclamation-circle mr-1"></i>
                    Tindakan ini akan menghapus semua data radiologi untuk pasien ini dan tidak dapat dibatalkan!
                </p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button>
                <a id="deleteConfirmBtn" href="#" class="btn btn-danger">
                    <i class="fas fa-trash mr-1"></i> Hapus
                </a>
            </div>
        </div>
    </div>
</div>

<!-- Modal Image -->
<div class="modal fade" id="imageModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title">
                    <i class="fas fa-image mr-2"></i>Foto Hasil Radiologi
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body text-center">
                <img id="modalImage" src="" class="img-fluid" alt="Foto Radiologi">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Tutup</button>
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
                    <input type="hidden" name="radiologi_id" id="upload_radiologi_id">
                    <input type="hidden" name="upload_pdf_radiologi" value="1">
                    <div class="form-group">
                        <label class="font-weight-bold">Pasien:</label>
                        <p class="form-control-static" id="upload_pasien_nama">-</p>
                    </div>
                    <div class="form-group">
                        <label class="font-weight-bold">Pilih File PDF <span class="text-danger">*</span></label>
                        <input type="file" name="pdf_file" id="pdf_file_upload" class="form-control-file" accept=".pdf" required>
                        <small class="form-text text-muted">Maksimal ukuran file 5MB, format PDF. File ini akan digunakan untuk SEMUA pemeriksaan radiologi pasien ini.</small>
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

<!-- New Type Modal -->
<div class="modal fade" id="newTypeModal" tabindex="-1" role="dialog" aria-labelledby="newTypeModalLabel" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="newTypeModalLabel">
                    <i class="fas fa-plus mr-2"></i>Tambah Jenis Pemeriksaan Baru
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form method="post">
                <div class="modal-body">
                    <div class="form-group">
                        <label for="new_type_name">Nama Jenis Pemeriksaan</label>
                        <input type="text" class="form-control" id="new_type_name" name="new_type_name" required>
                        <div class="invalid-feedback">Harap isi nama jenis pemeriksaan</div>
                        <small class="form-text text-muted">Masukkan nama jenis pemeriksaan radiologi baru</small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button>
                    <button type="submit" name="submit_new_type" class="btn btn-primary">
                        <i class="fas fa-save mr-1"></i> Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
.table-responsive { overflow-x: auto; }
.radiologi-items-container {
    background: #f8f9fa;
    padding: 10px;
    border-radius: 5px;
    margin-bottom: 15px;
}
.radiologi-item {
    display: inline-block;
    background: #e9ecef;
    padding: 3px 8px;
    margin: 3px;
    border-radius: 3px;
    font-size: 0.9em;
}
.radiologi-item.pending {
    background: #fff3cd;
    border: 1px solid #ffeaa7;
    font-weight: bold;
}
.radiologi-item.completed {
    background: #d1ecf1;
    border: 1px solid #bee5eb;
    text-decoration: line-through;
    color: #0c5460;
}
.preview-image {
    max-width: 150px;
    max-height: 150px;
    margin-top: 5px;
    display: none;
    border: 1px solid #ddd;
    border-radius: 4px;
    padding: 2px;
}
.patient-selection {
    cursor: pointer;
}
.patient-selection:hover {
    background-color: #f8f9fa;
}
.status-badge {
    font-size: 0.7em;
    margin-left: 5px;
}
.add-another-btn {
    margin-top: 10px;
}
.form-section {
    border: 1px solid #e3e6f0;
    border-radius: 5px;
    padding: 15px;
    margin-bottom: 15px;
    background: #f8f9fa;
}
.form-section h6 {
    border-bottom: 1px solid #e3e6f0;
    padding-bottom: 10px;
    margin-bottom: 15px;
}
.progress-info {
    font-size: 0.9em;
    color: #6c757d;
    margin-top: 5px;
}
.jenis-pemeriksaan {
    max-width: 200px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    display: inline-block;
}
.current-image {
    cursor: pointer;
    transition: transform 0.2s;
    max-width: 150px;
    max-height: 150px;
}
.current-image:hover {
    transform: scale(1.05);
}
.file-upload-group {
    border: 1px dashed #dee2e6;
    padding: 10px;
    border-radius: 5px;
    margin-bottom: 10px;
    background: #f8f9fa;
}
.file-upload-group:hover {
    border-color: #007bff;
    background: #e9f7fe;
}
.usg-upload-area {
    background: #e8f5e8 !important;
    border-color: #28a745 !important;
}
.usg-upload-area:hover {
    background: #d4edda !important;
}
.upload-info {
    font-size: 0.8em;
    color: #6c757d;
    margin-top: 5px;
}
.add-image-btn {
    margin-top: 5px;
}
</style>

<script>
// =============================================================================
// JAVASCRIPT FUNCTIONS
// =============================================================================

$(document).ready(function() {
    let formCounter = 1;
    let availableItems = [];

    // Refresh button
    $('#refreshBtn').click(function() {
        location.reload();
    });

    // Custom file input label
    $('.custom-file-input').on('change', function() {
        let fileName = $(this).val().split('\\').pop();
        $(this).next('.custom-file-label').addClass("selected").html(fileName);
    });

    // Fungsi untuk generate upload fields berdasarkan jenis pemeriksaan
    function generateUploadFields(formNumber, isUSG = false) {
        let uploadFields = '';
        const maxFiles = isUSG ? 3 : 1;
        const uploadClass = isUSG ? 'usg-upload-area' : '';
        
        for (let i = 1; i <= maxFiles; i++) {
            uploadFields += `
                <div class="file-upload-group ${uploadClass}">
                    <div class="custom-file">
                        <input type="file" class="custom-file-input foto-upload" 
                               id="foto_hasil_${formNumber}_${i}" 
                               name="foto_hasil[${formNumber - 1}][]" 
                               accept="image/*" 
                               data-form="${formNumber}" 
                               data-index="${i}">
                        <label class="custom-file-label" for="foto_hasil_${formNumber}_${i}">Pilih gambar ${i}...</label>
                    </div>
                    <img id="preview_${formNumber}_${i}" class="preview-image" src="#" alt="Preview ${i}" style="display: none;">
                </div>
            `;
        }
        
        // Tambahkan tombol untuk menambah gambar (hanya untuk USG)
        if (isUSG) {
            uploadFields += `
                <div class="text-center mt-2">
                    <button type="button" class="btn btn-sm btn-outline-success add-image-btn" onclick="addMoreImages(${formNumber})" style="display: none;">
                        <i class="fas fa-plus-circle mr-1"></i> Tambah Gambar Lainnya
                    </button>
                </div>
            `;
        }
        
        return uploadFields;
    }

    // Fungsi untuk update upload fields berdasarkan pilihan jenis pemeriksaan
    function updateUploadFields(formNumber) {
        const selectedValue = $(`#jenis_pemeriksaan_${formNumber}`).val();
        const isUSG = selectedValue ? selectedValue.toLowerCase().includes('usg') : false;
        const uploadFields = generateUploadFields(formNumber, isUSG);
        
        $(`#upload-fields-${formNumber}`).html(uploadFields);
        
        // Update info badge
        const maxFiles = isUSG ? 3 : 1;
        $(`#upload-info-${formNumber}`).text(`Maksimal ${maxFiles} gambar`);
        
        // Initialize file upload for new fields
        initializeFileUpload(formNumber);
    }

    // Fungsi untuk menambah gambar tambahan (khusus USG)
    window.addMoreImages = function(formNumber) {
        const currentFields = $(`#upload-fields-${formNumber} .file-upload-group`).length;
        if (currentFields < 3) {
            const newIndex = currentFields + 1;
            const newField = `
                <div class="file-upload-group usg-upload-area">
                    <div class="custom-file">
                        <input type="file" class="custom-file-input foto-upload" 
                               id="foto_hasil_${formNumber}_${newIndex}" 
                               name="foto_hasil[${formNumber - 1}][]" 
                               accept="image/*" 
                               data-form="${formNumber}" 
                               data-index="${newIndex}">
                        <label class="custom-file-label" for="foto_hasil_${formNumber}_${newIndex}">Pilih gambar ${newIndex}...</label>
                    </div>
                    <img id="preview_${formNumber}_${newIndex}" class="preview-image" src="#" alt="Preview ${newIndex}" style="display: none;">
                    <button type="button" class="btn btn-sm btn-outline-danger mt-1 remove-image-btn" onclick="removeImage(${formNumber}, ${newIndex})">
                        <i class="fas fa-times"></i> Hapus
                    </button>
                </div>
            `;
            $(`#upload-fields-${formNumber}`).append(newField);
            
            // Initialize file upload for new field
            $(`#foto_hasil_${formNumber}_${newIndex}`).change(function() {
                handleFileUpload(this, formNumber, newIndex);
            });
            
            // Sembunyikan tombol tambah jika sudah mencapai maksimal
            if (newIndex >= 3) {
                $(`#upload-fields-${formNumber} .add-image-btn`).hide();
            }
        }
    }

    // Fungsi untuk menghapus gambar
    window.removeImage = function(formNumber, index) {
        $(`#foto_hasil_${formNumber}_${index}`).closest('.file-upload-group').remove();
        
        // Tampilkan kembali tombol tambah
        $(`#upload-fields-${formNumber} .add-image-btn`).show();
        
        // Renumber remaining fields
        let currentIndex = 1;
        $(`#upload-fields-${formNumber} .file-upload-group`).each(function() {
            const $input = $(this).find('input[type="file"]');
            const $label = $(this).find('.custom-file-label');
            const $preview = $(this).find('.preview-image');
            const $removeBtn = $(this).find('.remove-image-btn');
            
            $input.attr('id', `foto_hasil_${formNumber}_${currentIndex}`);
            $input.attr('name', `foto_hasil[${formNumber - 1}][]`);
            $input.attr('data-index', currentIndex);
            $label.attr('for', `foto_hasil_${formNumber}_${currentIndex}`);
            $label.text(`Pilih gambar ${currentIndex}...`);
            $preview.attr('id', `preview_${formNumber}_${currentIndex}`);
            $preview.attr('alt', `Preview ${currentIndex}`);
            
            if ($removeBtn.length) {
                $removeBtn.attr('onclick', `removeImage(${formNumber}, ${currentIndex})`);
            }
            
            currentIndex++;
        });
    }

    // Fungsi untuk handle file upload
    function handleFileUpload(input, formNumber, fileIndex) {
        const $preview = $(`#preview_${formNumber}_${fileIndex}`);
        const $label = $(input).next('.custom-file-label');
        
        if (input.files && input.files[0]) {
            // Validasi ukuran file (2MB)
            if (input.files[0].size > 2 * 1024 * 1024) {
                alert('Ukuran file maksimal 2MB');
                $(input).val('');
                $label.text('Pilih gambar ' + fileIndex + '...');
                $preview.hide();
                return;
            }
            
            const reader = new FileReader();
            reader.onload = function(e) {
                $preview.attr('src', e.target.result).show();
                $label.text($(input)[0].files[0].name);
            };
            
            reader.readAsDataURL(input.files[0]);
        } else {
            $preview.hide();
            $label.text('Pilih gambar ' + fileIndex + '...');
        }
    }

    // Initialize file upload
    function initializeFileUpload(formNumber) {
        $(`#form-section-${formNumber} .foto-upload`).each(function() {
            const fileIndex = $(this).data('index');
            $(this).off('change').on('change', function() {
                handleFileUpload(this, formNumber, fileIndex);
            });
        });
        
        // Tampilkan tombol tambah gambar untuk USG jika belum mencapai maksimal
        const selectedValue = $(`#jenis_pemeriksaan_${formNumber}`).val();
        const isUSG = selectedValue ? selectedValue.toLowerCase().includes('usg') : false;
        if (isUSG) {
            const currentFields = $(`#upload-fields-${formNumber} .file-upload-group`).length;
            if (currentFields < 3) {
                $(`#upload-fields-${formNumber} .add-image-btn`).show();
            }
        }
    }

    // Initialize upload fields for first form
    updateUploadFields(1);

    $('input[name="registrasi_mcu_id"]').change(function() {
        var selectedRadio = $('input[name="registrasi_mcu_id"]:checked');
        if (selectedRadio.length > 0) {
            var noRkmMedis = selectedRadio.data('no_rkm_medis');
            var registrasiId = selectedRadio.val();
            var namaPasien = selectedRadio.data('nama');
            var perusahaan = selectedRadio.data('perusahaan');
            var pendingItems = selectedRadio.data('pending-items');
            var completedItems = selectedRadio.data('completed-items');
            var allItems = selectedRadio.data('all-items');
            
            $('#selected_no_rkm_medis').val(noRkmMedis);
            $('#no_rkm_medis').val(noRkmMedis);
            $('#registrasi_mcu_id').val(registrasiId);
            $('#nama_pasien').val(namaPasien);
            $('#perusahaan').val(perusahaan);
            
            if (pendingItems) {
                availableItems = pendingItems.split(', ');
                var itemsHtml = '<div class="d-flex flex-wrap">';
                
                // Show completed items
                if (completedItems) {
                    var completedArray = completedItems.split(', ');
                    completedArray.forEach(function(item) {
                        if (item.trim() !== '') {
                            itemsHtml += '<span class="radiologi-item completed">' + item + ' <span class="status-badge badge badge-success">Selesai</span></span>';
                        }
                    });
                }
                
                // Show pending items
                availableItems.forEach(function(item) {
                    if (item.trim() !== '') {
                        itemsHtml += '<span class="radiologi-item pending">' + item + ' <span class="status-badge badge badge-warning">Belum</span></span>';
                    }
                });
                
                itemsHtml += '</div>';
                $('#radiologi_items_display').html(itemsHtml);
                
                // Update progress info
                var totalItems = allItems ? allItems.split(', ').length : 0;
                var completedCount = completedItems ? completedItems.split(', ').length : 0;
                var pendingCount = availableItems.length;
                $('#progress_info').html('Progress: ' + completedCount + ' dari ' + totalItems + ' item selesai (' + pendingCount + ' item belum diproses)');
                
                // Show/hide add another button based on number of pending items
                if (availableItems.length > 1) {
                    $('#addAnotherBtn').show();
                } else {
                    $('#addAnotherBtn').hide();
                }
                
                // Populate first dropdown with pending items only
                populateDropdown(1);
            } else {
                $('#radiologi_items_display').html('<span class="text-muted">Tidak ada item radiologi yang belum diproses</span>');
                $('#progress_info').html('');
                $('#addAnotherBtn').hide();
            }
        }
    });

    function populateDropdown(formNumber) {
        var $dropdown = $(`#jenis_pemeriksaan_${formNumber}`);
        $dropdown.empty();
        $dropdown.append('<option value="">-- Pilih Jenis Pemeriksaan --</option>');
        
        availableItems.forEach(function(item) {
            if (item.trim() !== '') {
                $dropdown.append('<option value="' + item + '">' + item + '</option>');
            }
        });
        
        // Trigger change to update upload fields
        $dropdown.trigger('change');
    }

    $('#addAnotherBtn').click(function() {
        formCounter++;
        
        var newFormHtml = `
            <div class="form-section" id="form-section-${formCounter}">
                <h6 class="text-primary">
                    <i class="fas fa-x-ray mr-1"></i> Pemeriksaan ${formCounter}
                    <span id="upload-info-${formCounter}" class="badge badge-info ml-2"></span>
                    <button type="button" class="btn btn-sm btn-danger float-right remove-form-btn" data-form="${formCounter}">
                        <i class="fas fa-times"></i> Hapus
                    </button>
                </h6>
                
                <div class="form-group">
                    <label for="jenis_pemeriksaan_${formCounter}">Jenis Pemeriksaan</label>
                    <div class="input-group">
                        <select class="form-control jenis-pemeriksaan-select" id="jenis_pemeriksaan_${formCounter}" name="jenis_pemeriksaan[]" required onchange="updateUploadFields(${formCounter})">
                            <option value="">-- Pilih Jenis Pemeriksaan --</option>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label>Foto Hasil Radiologi</label>
                    <div id="upload-fields-${formCounter}">
                        <!-- Upload fields akan di-generate oleh JavaScript -->
                    </div>
                    <small class="form-text text-muted">Format: JPG/PNG, maksimal 2MB per gambar</small>
                </div>

                <div class="form-group">
                    <label>Hasil Pemeriksaan</label>
                    <textarea name="hasil_diagnosa[]" class="form-control" rows="3" required></textarea>
                </div>

                <div class="form-group">
                    <label>Kesan Dokter</label>
                    <textarea name="keterangan[]" class="form-control" rows="3" required></textarea>
                </div>
            </div>
        `;
        
        $('#additional-forms').append(newFormHtml);
        populateDropdown(formCounter);
        
        // Hide button if all pending items are used
        if (formCounter >= availableItems.length) {
            $('#addAnotherBtn').hide();
        }
    });

    $(document).on('click', '.remove-form-btn', function() {
        var formNumber = $(this).data('form');
        $('#form-section-' + formNumber).remove();
        formCounter--;
        
        // Renumber remaining forms
        $('.form-section').each(function(index) {
            var newNumber = index + 1;
            var $section = $(this);
            $section.attr('id', 'form-section-' + newNumber);
            $section.find('h6').html('<i class="fas fa-x-ray mr-1"></i> Pemeriksaan ' + newNumber + 
                '<span id="upload-info-' + newNumber + '" class="badge badge-info ml-2"></span>' +
                (newNumber > 1 ? '<button type="button" class="btn btn-sm btn-danger float-right remove-form-btn" data-form="' + newNumber + '"><i class="fas fa-times"></i> Hapus</button>' : ''));
            
            // Update event handler
            $section.find('.jenis-pemeriksaan-select').attr('onchange', 'updateUploadFields(' + newNumber + ')');
        });
        
        // Show add button if there are still available pending items
        if (formCounter < availableItems.length) {
            $('#addAnotherBtn').show();
        }
    });

    $('.patient-selection').click(function(e) {
        if (!$(e.target).is('input[type="radio"]')) {
            var radio = $(this).find('input[type="radio"]');
            radio.prop('checked', true);
            radio.trigger('change');
        }
    });

    // Detail button handler
    $(document).on('click', '.btn-detail', function() {
        var registrasiId = $(this).data('registrasi-id');
        var noRkmMedis = $(this).data('no-rkm-medis');
        $('#detailModal').modal('show');
        
        $.ajax({
            url: 'detail_radiologi.php',
            type: 'GET',
            data: {
                registrasi_mcu_id: registrasiId,
                no_rkm_medis: noRkmMedis
            },
            success: function(response) {
                $('#modalContent').html(response);
                
                // Pindahkan modal gambar ke body untuk menghindari masalah z-index
                const imageModal = $('#imageModal');
                if (imageModal.length && !$('body').has(imageModal).length) {
                    $('body').append(imageModal);
                }

                // Inisialisasi ulang fungsionalitas tab untuk konten yang baru dimuat
                $('#modalContent').off('click', '.exam-tab').on('click', '.exam-tab', function(e) {
                    e.preventDefault();
                    
                    var tabId = $(this).data('tab');
                    
                    // Hapus kelas 'active' dari semua tab dan konten di dalam modal ini
                    $('#modalContent .exam-tab').removeClass('active');
                    $('#modalContent .exam-content').removeClass('active');
                    
                    // Tambahkan kelas 'active' ke tab yang diklik dan konten yang sesuai
                    $(this).addClass('active');
                    $('#modalContent').find(`.exam-content[data-content="${tabId}"]`).addClass('active');
                });
            },
            error: function() {
                $('#modalContent').html('<div class="alert alert-danger">Gagal memuat data</div>');
            }
        });
    });

    $(document).on('click', '.btn-edit', function() {
        var registrasiId = $(this).data('registrasi-id');
        $('#editModal').modal('show');
        
        $.ajax({
            url: 'edit_radiologi.php',
            type: 'GET',
            data: {registrasi_mcu_id: registrasiId},
            success: function(response) {
                $('#editModalContent').html(response);
            },
            error: function() {
                $('#editModalContent').html('<div class="alert alert-danger">Gagal memuat data untuk diedit</div>');
            }
        });
    });

    $(document).on('click', '.btn-delete-batch', function() {
        var registrasiId = $(this).data('registrasi-id');
        var nama = $(this).data('nama');
        
        $('#deletePatientName').text(nama);
        $('#deleteConfirmBtn').attr('href', '?delete_batch_id=' + registrasiId + '&tab=hasil');
        $('#deleteModal').modal('show');
    });

    $(document).on('click', '.btn-view-image', function() {
        var imageName = $(this).data('image');
        // Cari file di semua folder yang mungkin
        var folders = ['thorax', 'usg', 'radiologi'];
        var imageFound = false;
        
        folders.forEach(function(folder) {
            var imagePath = '../uploads/' + folder + '/' + imageName;
            // Check if image exists (this would require an AJAX call to check file existence)
            // For now, we'll try to load the image and see if it exists
            var img = new Image();
            img.onload = function() {
                if (!imageFound) {
                    imageFound = true;
                    $('#modalImage').attr('src', imagePath);
                    $('#imageModal').modal('show');
                }
            };
            img.src = imagePath;
        });
        
        // If no image found after checking all folders, show error
        setTimeout(function() {
            if (!imageFound) {
                alert('Gambar tidak ditemukan di server');
            }
        }, 1000);
    });

    // =========================================================================
    // UPLOAD PDF FUNCTIONALITY (MODIFIED - UPDATES ALL RECORDS)
    // =========================================================================
    
    $(document).on('click', '.btn-upload-pdf', function() {
        var radiologi_id = $(this).data('id');
        var nama_pasien = $(this).data('nama');
        
        $('#upload_radiologi_id').val(radiologi_id);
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
            url: 'input_radiologi.php',
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    $('#uploadResult').html('<div class="alert alert-success">' + response.message + '</div>');
                    
                    // Update all status cells with the same registrasi_id
                    var registrasiId = response.registrasi_id;
                    $('[id^="pdf-status-"]').each(function() {
                        var cellId = $(this).attr('id');
                        // Check if this cell belongs to the same registrasi
                        // We need to find the row with this registrasi_id
                        var row = $(this).closest('tr');
                        var detailBtn = row.find('.btn-detail');
                        if (detailBtn.data('registrasi-id') == registrasiId) {
                            $(this).html('<span class="badge badge-success"><i class="fas fa-check-circle mr-1"></i>Sudah Upload</span>');
                        }
                    });
                    
                    var uploadBtn = $('.btn-upload-pdf[data-id="' + $('#upload_radiologi_id').val() + '"]');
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
    
    // Delete PDF Functionality (MODIFIED - DELETES FROM ALL RECORDS)
    $(document).on('click', '.btn-delete-pdf', function(e) {
        e.preventDefault();
        var radiologi_id = $(this).data('id');
        
        if (confirm('Yakin ingin menghapus file PDF ini? File PDF akan dihapus untuk SEMUA pemeriksaan radiologi pasien ini.')) {
            $.ajax({
                url: 'input_radiologi.php',
                type: 'POST',
                data: { delete_pdf_radiologi: 1, radiologi_id: radiologi_id },
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        // Update all status cells for this patient
                        var row = $('.btn-delete-pdf[data-id="' + radiologi_id + '"]').closest('tr');
                        var registrasiId = row.find('.btn-detail').data('registrasi-id');
                        
                        $('[id^="pdf-status-"]').each(function() {
                            var currentRow = $(this).closest('tr');
                            var currentRegId = currentRow.find('.btn-detail').data('registrasi-id');
                            if (currentRegId == registrasiId) {
                                $(this).html('<span class="badge badge-warning"><i class="fas fa-exclamation-triangle mr-1"></i>Belum Upload</span>');
                            }
                        });
                        
                        var uploadBtn = $('.btn-upload-pdf[data-id="' + radiologi_id + '"]');
                        uploadBtn.removeClass('btn-secondary').addClass('btn-primary');
                        uploadBtn.html('<i class="fas fa-file-pdf"></i> Upload');
                        
                        var actionCell = uploadBtn.closest('td');
                        actionCell.find('.btn-info[href*="uploads/radiologi_pdf/"], .btn-delete-pdf').remove();
                        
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

    // Reset form
    $('button[type="reset"]').click(function() {
        formCounter = 1;
        $('#additional-forms').empty();
        $('#addAnotherBtn').hide();
        populateDropdown(1);
    });
});

// Fungsi global untuk update upload fields
window.updateUploadFields = function(formNumber) {
    const selectedValue = $(`#jenis_pemeriksaan_${formNumber}`).val();
    const isUSG = selectedValue ? selectedValue.toLowerCase().includes('usg') : false;
    const maxFiles = isUSG ? 3 : 1;
    
    let uploadFields = '';
    const uploadClass = isUSG ? 'usg-upload-area' : '';
    
    for (let i = 1; i <= maxFiles; i++) {
        uploadFields += `
            <div class="file-upload-group ${uploadClass}">
                <div class="custom-file">
                    <input type="file" class="custom-file-input foto-upload" 
                           id="foto_hasil_${formNumber}_${i}" 
                           name="foto_hasil[${formNumber - 1}][]" 
                           accept="image/*" 
                           data-form="${formNumber}" 
                           data-index="${i}">
                    <label class="custom-file-label" for="foto_hasil_${formNumber}_${i}">Pilih gambar ${i}...</label>
                </div>
                <img id="preview_${formNumber}_${i}" class="preview-image" src="#" alt="Preview ${i}" style="display: none;">
            </div>
        `;
    }
    
    // Tambahkan tombol untuk menambah gambar (hanya untuk USG)
    if (isUSG) {
        uploadFields += `
            <div class="text-center mt-2">
                <button type="button" class="btn btn-sm btn-outline-success add-image-btn" onclick="addMoreImages(${formNumber})">
                    <i class="fas fa-plus-circle mr-1"></i> Tambah Gambar Lainnya
                </button>
            </div>
        `;
    }
    
    $(`#upload-fields-${formNumber}`).html(uploadFields);
    $(`#upload-info-${formNumber}`).text(`Maksimal ${maxFiles} gambar`);
    
    // Initialize file upload for new fields
    $(`#form-section-${formNumber} .foto-upload`).each(function() {
        const fileIndex = $(this).data('index');
        $(this).off('change').on('change', function() {
            const input = this;
            const $preview = $(`#preview_${formNumber}_${fileIndex}`);
            const $label = $(this).next('.custom-file-label');
            
            if (input.files && input.files[0]) {
                // Validasi ukuran file (2MB)
                if (input.files[0].size > 2 * 1024 * 1024) {
                    alert('Ukuran file maksimal 2MB');
                    $(this).val('');
                    $label.text('Pilih gambar ' + fileIndex + '...');
                    $preview.hide();
                    return;
                }
                
                const reader = new FileReader();
                reader.onload = function(e) {
                    $preview.attr('src', e.target.result).show();
                    $label.text($(input)[0].files[0].name);
                };
                
                reader.readAsDataURL(input.files[0]);
            } else {
                $preview.hide();
                $label.text('Pilih gambar ' + fileIndex + '...');
            }
        });
    });
}
</script>
</body>
</html>
<?php
// Tutup koneksi database
$koneksi->close();
?>
