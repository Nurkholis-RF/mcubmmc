<?php
// =============================================================================
// BAGIAN 1: LOGIKA PHP (PROSESING DATA)
// =============================================================================
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

// Validasi session
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'dokter') {
    header("Location: ../login.php");
    exit;
}

// Include koneksi
include '../conf/koneksi.php';

// --- Inisialisasi Variabel ---
$notif = '';
$username = $_SESSION['user'];
$dokter_nik = $_SESSION['nik'] ?? '';

// Verifikasi NIK dokter dari session
$valid_dokter_nik = null;
if (!empty($dokter_nik)) {
    try {
        $stmt = $koneksi->prepare("SELECT nik FROM dokter WHERE nik = ?");
        $stmt->bind_param("s", $dokter_nik);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result && $result->num_rows > 0) {
            $valid_dokter_nik = $dokter_nik;
        }
        $stmt->close();
    } catch (Exception $e) {
        error_log("Error mengambil data dokter: " . $e->getMessage());
    }
}

// Jika NIK tidak valid, gunakan username untuk mencari data dokter
if (empty($valid_dokter_nik)) {
    try {
        $stmt = $koneksi->prepare("SELECT d.nik FROM dokter d JOIN users u ON d.nik = u.nik WHERE u.username = ?");
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result && $result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $valid_dokter_nik = $row['nik'];
            $_SESSION['nik'] = $valid_dokter_nik;
        }
        $stmt->close();
    } catch (Exception $e) {
        error_log("Error mencari dokter berdasarkan username: " . $e->getMessage());
    }
}

// Jika masih tidak valid, redirect ke halaman login dengan pesan error
if (empty($valid_dokter_nik)) {
    $_SESSION['error_message'] = 'Data dokter tidak ditemukan. Silakan login kembali.';
    header("Location: ../login.php");
    exit;
}

// Ambil data dokter lengkap untuk ditampilkan
$dokter_data = null;
try {
    $stmt = $koneksi->prepare("SELECT * FROM dokter WHERE nik = ?");
    $stmt->bind_param("s", $valid_dokter_nik);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result && $result->num_rows > 0) {
        $dokter_data = $result->fetch_assoc();
    }
    $stmt->close();
} catch (Exception $e) {
    error_log("Error mengambil data dokter lengkap: " . $e->getMessage());
}

include 'header_dokter.php';
include 'sidebar_dokter.php';
include 'navbar_dokter.php';
include '../conf/koneksi.php';

// Handle delete action
if (isset($_GET['delete_id'])) {
    $delete_id = $_GET['delete_id'];
    
    try {
        $stmt = $koneksi->prepare("SELECT foto_hasil, foto_hasil_2, foto_hasil_3 FROM radiologi WHERE id = ?");
        $stmt->bind_param('i', $delete_id);
        $stmt->execute();
        $stmt->bind_result($foto_hasil, $foto_hasil_2, $foto_hasil_3);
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
        
        $stmt = $koneksi->prepare("DELETE FROM radiologi WHERE id = ?");
        $stmt->bind_param('i', $delete_id);
        
        if ($stmt->execute()) {
            $_SESSION['success_message'] = 'Data hasil radiologi berhasil dihapus';
            header("Location: ".$_SERVER['PHP_SELF']);
            exit;
        } else {
            throw new Exception("Error deleting record: " . $stmt->error);
        }
    } catch (Exception $e) {
        $notif = '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
    }
}

// Handle batch delete action
if (isset($_GET['delete_batch_id'])) {
    $delete_batch_id = $_GET['delete_batch_id'];
    
    try {
        // Get all photos to delete
        $stmt = $koneksi->prepare("SELECT foto_hasil, foto_hasil_2, foto_hasil_3 FROM radiologi WHERE registrasi_mcu_id = ?");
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
        }
        $stmt->close();
        
        // Delete database records
        $stmt = $koneksi->prepare("DELETE FROM radiologi WHERE registrasi_mcu_id = ?");
        $stmt->bind_param('i', $delete_batch_id);
        
        if ($stmt->execute()) {
            $_SESSION['success_message'] = 'Semua data hasil radiologi untuk pasien ini berhasil dihapus';
            header("Location: ".$_SERVER['PHP_SELF']);
            exit;
        } else {
            throw new Exception("Error deleting records: " . $stmt->error);
        }
    } catch (Exception $e) {
        $notif = '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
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
            $_SESSION['success_message'] = 'Hasil radiologi berhasil diperbarui';
            $_SESSION['show_results_tab'] = true;
            header("Location: ".$_SERVER['PHP_SELF']);
            exit;
        } else {
            throw new Exception("Error updating result: " . $stmt->error);
        }
    } catch (Exception $e) {
        $notif = '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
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
        $_SESSION['success_message'] = "Berhasil memperbarui $success_count data radiologi";
        if (!empty($error_messages)) {
            $_SESSION['success_message'] .= ". Beberapa error: " . implode(', ', $error_messages);
        }
        $_SESSION['show_results_tab'] = true;
        header("Location: ".$_SERVER['PHP_SELF']);
        exit;
    } else {
        $notif = '<div class="alert alert-danger">Gagal memperbarui data radiologi: ' . implode(', ', $error_messages) . '</div>';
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
                    $_SESSION['success_message'] = 'Jenis pemeriksaan radiologi baru berhasil ditambahkan';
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
            error_log("Error adding new type: " . $e->getMessage());
            $notif = '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
        }
    } else {
        $notif = '<div class="alert alert-warning">Nama jenis pemeriksaan tidak boleh kosong</div>';
    }
}

// Handle form submission for radiologi results - MODIFIED FOR USG MULTIPLE IMAGES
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
                 tanggal_periksa, hasil_diagnosa, keterangan, foto_hasil, foto_hasil_2, foto_hasil_3) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            
            $stmt->bind_param('siisssssss', 
                $no_rkm_medis, 
                $registrasi_mcu_id,
                $tindakan_id,
                $jenis_pemeriksaan,
                $tanggal_periksa,
                $hasil_diagnosa,
                $keterangan,
                $foto_hasil_1,
                $foto_hasil_2,
                $foto_hasil_3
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
        $_SESSION['success_message'] = "Berhasil menyimpan $success_count hasil radiologi";
        if (!empty($error_messages)) {
            $_SESSION['success_message'] .= ". Beberapa error: " . implode(', ', $error_messages);
        }
        $_SESSION['show_results_tab'] = true;
        header("Location: ".$_SERVER['PHP_SELF']);
        exit;
    } else {
        $notif = '<div class="alert alert-danger">Gagal menyimpan hasil radiologi: ' . implode(', ', $error_messages) . '</div>';
    }
}

// Display success message if exists
if (isset($_SESSION['success_message'])) {
    $notif = '<div class="alert alert-success">'.$_SESSION['success_message'].'</div>';
    unset($_SESSION['success_message']);
}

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

// Get all radiologi results for display
 $hasil_radiologi = [];
try {
    // Query yang dikelompokkan per pasien dan registrasi
    $result = $koneksi->query("
        SELECT 
            r.registrasi_mcu_id,
            r.no_rkm_medis, 
            p.nm_pasien, 
            IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan,
            GROUP_CONCAT(DISTINCT r.jenis_pemeriksaan ORDER BY r.jenis_pemeriksaan SEPARATOR ', ') as semua_pemeriksaan,
            COUNT(r.id) as jumlah_pemeriksaan,
            MAX(r.tanggal_periksa) as tanggal_periksa_terbaru,
            MIN(r.tanggal_periksa) as tanggal_periksa_terlama
        FROM radiologi r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        JOIN registrasi_mcu rm ON r.registrasi_mcu_id = rm.id
        LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
        GROUP BY r.registrasi_mcu_id, r.no_rkm_medis, p.nm_pasien, pr.nama_perusahaan
        ORDER BY MAX(r.tanggal_periksa) DESC
    ");
    
    if ($result) {
        $hasil_radiologi = $result->fetch_all(MYSQLI_ASSOC);
    }
} catch (Exception $e) {
    $notif .= '<div class="alert alert-danger">Error fetching results: ' . $e->getMessage() . '</div>';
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

// Parameter filter
 $tanggal_mulai = $_GET['tanggal_mulai'] ?? date('Y-m-d', strtotime('-1 week'));
 $tanggal_selesai = $_GET['tanggal_selesai'] ?? date('Y-m-d');
 $perusahaan_filter = $_GET['perusahaan'] ?? '';
 $nama_filter = $_GET['nama'] ?? '';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($title) ?></title>
    <link href="../assets/sb-admin-2/vendor/fontawesome-free/css/all.min.css" rel="stylesheet">
    <link href="../assets/sb-admin-2/css/sb-admin-2.min.css" rel="stylesheet">
    <link href="../assets/sb-admin-2/vendor/datatables/dataTables.bootstrap4.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/lightgallery/2.7.1/css/lightgallery.min.css">
    <style>
        .table-responsive { overflow-x: auto; }
        .company-column { max-width: 150px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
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
        .action-buttons .btn {
            margin-right: 5px;
        }
        .action-buttons .btn:last-child {
            margin-right: 0;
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
        .progress-badge {
            font-size: 0.8em;
            margin-left: 10px;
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
</head>
<body id="page-top">
    <div id="wrapper">
        <div id="content-wrapper" class="d-flex flex-column">
            <div id="content">
                <div class="container-fluid">
                    <h1 class="h3 mb-4 text-gray-800">Input Hasil Radiologi</h1>
                    <?= $notif ?>

                    <ul class="nav nav-tabs mb-4" id="myTab" role="tablist">
                        <li class="nav-item">
                            <a class="nav-link <?= !isset($_SESSION['show_results_tab']) ? 'active' : '' ?>" id="input-tab" data-toggle="tab" href="#input" role="tab">
                                <i class="fas fa-edit mr-1"></i> Form Input
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= isset($_SESSION['show_results_tab']) ? 'active' : '' ?>" id="hasil-tab" data-toggle="tab" href="#hasil" role="tab">
                                <i class="fas fa-list mr-1"></i> Hasil
                            </a>
                        </li>
                    </ul>

                    <div class="tab-content" id="myTabContent">
                        <div class="tab-pane fade <?= !isset($_SESSION['show_results_tab']) ? 'show active' : '' ?>" id="input" role="tabpanel">
                            <div class="card shadow mb-4">
                                <div class="card-header py-3">
                                    <h6 class="m-0 font-weight-bold text-primary">
                                        <i class="fas fa-filter mr-1"></i> Filter Pencarian Pasien
                                    </h6>
                                </div>
                                <div class="card-body">
                                    <form method="get" class="form-inline">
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
                                            <input type="text" name="perusahaan" class="form-control" value="<?= htmlspecialchars($perusahaan_filter) ?>">
                                        </div>
                                        <div class="form-group mr-3 mb-2">
                                            <label for="nama" class="mr-2">Nama:</label>
                                            <input type="text" name="nama" class="form-control" value="<?= htmlspecialchars($nama_filter) ?>">
                                        </div>
                                        <button type="submit" class="btn btn-primary mb-2">
                                            <i class="fas fa-search mr-1"></i> Cari
                                        </button>
                                    </form>
                                </div>
                            </div>

                            <form method="post" enctype="multipart/form-data" id="radiologiForm">
                                <div class="card shadow mb-4">
                                    <div class="card-header py-3">
                                        <h6 class="m-0 font-weight-bold text-primary">
                                            <i class="fas fa-user mr-1"></i> Pilih Pasien dengan Permintaan Radiologi
                                        </h6>
                                    </div>
                                    <div class="card-body">
                                        <?php if (empty($pasien_list)): ?>
                                            <div class="alert alert-success">
                                                <i class="fas fa-check-circle mr-2"></i>
                                                Tidak ada pasien yang membutuhkan input hasil radiologi
                                            </div>
                                        <?php else: ?>
                                            <div class="alert alert-info">
                                                <i class="fas fa-info-circle mr-2"></i>
                                                Ditemukan <strong><?= count($pasien_list) ?> pasien</strong> dengan permintaan radiologi yang belum diproses
                                            </div>
                                            <div class="table-responsive">
                                                <table class="table table-bordered">
                                                    <thead>
                                                        <tr>
                                                            <th>Pilih</th>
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
                                                                <input type="radio" name="no_rkm_medis" value="<?= $p['no_rkm_medis'] ?>" required
                                                                    data-registrasi-id="<?= $p['registrasi_id'] ?>"
                                                                    data-nama="<?= htmlspecialchars($p['nm_pasien']) ?>"
                                                                    data-perusahaan="<?= htmlspecialchars($p['perusahaan']) ?>"
                                                                    data-pending-items="<?= !empty($p['pending_radiologi_items']) ? htmlspecialchars(implode(', ', $p['pending_radiologi_items'])) : '' ?>"
                                                                    data-completed-items="<?= !empty($p['completed_radiologi_items']) ? htmlspecialchars(implode(', ', $p['completed_radiologi_items'])) : '' ?>"
                                                                    data-all-items="<?= !empty($p['all_radiologi_items']) ? htmlspecialchars(implode(', ', $p['all_radiologi_items'])) : '' ?>">
                                                            </td>
                                                            <td><?= htmlspecialchars($p['no_rkm_medis']) ?></td>
                                                            <td><?= htmlspecialchars($p['nm_pasien']) ?></td>
                                                            <td class="company-column"><?= htmlspecialchars($p['perusahaan'] ?? '-') ?></td>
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
                                <div class="card shadow mb-4">
                                    <div class="card-header py-3">
                                        <h6 class="m-0 font-weight-bold text-primary">
                                            <i class="fas fa-x-ray mr-1"></i> Form Input Hasil Radiologi
                                        </h6>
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
                                            <button type="submit" name="submit_hasil" class="btn btn-primary">
                                                <i class="fas fa-save mr-1"></i> Simpan Semua Hasil
                                            </button>
                                            <button type="reset" class="btn btn-outline-secondary" id="resetFormBtn">
                                                <i class="fas fa-undo mr-1"></i> Reset Form
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </form>
                        </div>

                        <div class="tab-pane fade <?= isset($_SESSION['show_results_tab']) ? 'show active' : '' ?>" id="hasil" role="tabpanel">
                            <div class="card shadow mb-4">
                                <div class="card-header py-3 d-flex justify-content-between align-items-center">
                                    <h6 class="m-0 font-weight-bold text-primary">Data Hasil Radiologi</h6>
                                    <div>
                                        <a href="radiologi.php" class="btn btn-sm btn-primary">
                                            <i class="fas fa-plus mr-1"></i> Input Baru
                                        </a>
                                        <button id="refreshBtn" class="btn btn-sm btn-success">
                                            <i class="fas fa-sync-alt mr-1"></i> Refresh
                                        </button>
                                    </div>
                                </div>
                                <div class="card-body">
                                    <div class="table-responsive">
                                        <table class="table table-bordered" id="dataTable">
                                            <thead>
                                                <tr>
                                                    <th>No</th>
                                                    <th>Tgl. Periksa</th>
                                                    <th>No. RM</th>
                                                    <th>Nama Pasien</th>
                                                    <th>Perusahaan</th>
                                                    <th>Jenis Pemeriksaan</th>
                                                    <th>Jumlah</th>
                                                    <th>Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($hasil_radiologi as $i => $row): 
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
                                                    <td><?= $i+1 ?></td>
                                                    <td><?= $tanggal_display ?></td>
                                                    <td><?= htmlspecialchars($row['no_rkm_medis']) ?></td>
                                                    <td><?= htmlspecialchars($row['nm_pasien']) ?></td>
                                                    <td class="company-column"><?= htmlspecialchars($row['perusahaan'] ?? '-') ?></td>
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
                                                    <td class="text-center action-buttons">
                                                        <button class="btn btn-sm btn-info btn-detail" 
                                                                data-registrasi-id="<?= $row['registrasi_mcu_id'] ?>"
                                                                data-no-rkm-medis="<?= htmlspecialchars($row['no_rkm_medis']) ?>">
                                                            <i class="fas fa-eye"></i>
                                                        </button>
                                                        <button class="btn btn-sm btn-warning btn-edit" 
                                                                data-registrasi-id="<?= $row['registrasi_mcu_id'] ?>">
                                                            <i class="fas fa-edit"></i>
                                                        </button>
                                                        <a href="cetak_radiologi.php?registrasi_mcu_id=<?= $row['registrasi_mcu_id'] ?>" 
                                                           target="_blank" 
                                                           class="btn btn-sm btn-success">
                                                            <i class="fas fa-print"></i>
                                                        </a>
                                                        <button class="btn btn-sm btn-danger btn-delete-batch" 
                                                                data-registrasi-id="<?= $row['registrasi_mcu_id'] ?>"
                                                                data-nama="<?= htmlspecialchars($row['nm_pasien']) ?>">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                    </td>
                                                </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php include 'footer_dokter.php'; ?>
        </div>
    </div>

    <!-- New Type Modal -->
    <div class="modal fade" id="newTypeModal" tabindex="-1" role="dialog" aria-labelledby="newTypeModalLabel" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="newTypeModalLabel">Tambah Jenis Pemeriksaan Baru</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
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
                        <button type="submit" name="submit_new_type" class="btn btn-primary">Simpan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Detail Modal -->
    <div class="modal fade" id="detailModal" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-xl" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Detail Radiologi</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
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
                <div class="modal-header">
                    <h5 class="modal-title">Edit Hasil Radiologi</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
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
                <div class="modal-header">
                    <h5 class="modal-title">Konfirmasi Hapus</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <p>Apakah Anda yakin ingin menghapus hasil radiologi untuk pasien <span id="deletePatientName" class="font-weight-bold"></span>?</p>
                    <p class="text-danger">Tindakan ini tidak dapat dibatalkan!</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button>
                    <a id="deleteConfirmBtn" href="#" class="btn btn-danger">Hapus</a>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Image -->
    <div class="modal fade" id="imageModal" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Foto Hasil Radiologi</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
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

    <script src="../assets/sb-admin-2/vendor/jquery/jquery.min.js"></script>
    <script src="../assets/sb-admin-2/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/sb-admin-2/js/sb-admin-2.min.js"></script>
    <script src="../assets/sb-admin-2/vendor/datatables/jquery.dataTables.min.js"></script>
    <script src="../assets/sb-admin-2/vendor/datatables/dataTables.bootstrap4.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/lightgallery/2.7.1/lightgallery.min.js"></script>
    
    <script>
    $(document).ready(function() {
        let formCounter = 1;
        let availableItems = [];

        $('#dataTable').DataTable({
            "language": {
                "url": "//cdn.datatables.net/plug-ins/1.10.21/i18n/Indonesian.json",
                "error": true,
                "emptyTable": "Tidak ada data tersedia",
                "info": "Menampilkan _START_ hingga _END_ dari _TOTAL_ entri",
                "infoEmpty": "Menampilkan 0 hingga 0 dari 0 entri",
                "infoFiltered": "(disaring dari _MAX_ total entri)",
                "lengthMenu": "Tampilkan _MENU_ entri",
                "loadingRecords": "Memuat...",
                "processing": "Memproses...",
                "search": "Cari:",
                "zeroRecords": "Tidak ditemukan data yang cocok",
                "paginate": {
                    "first": "Pertama",
                    "last": "Terakhir",
                    "next": "Selanjutnya",
                    "previous": "Sebelumnya"
                },
                "aria": {
                    "sortAscending": ": aktifkan untuk mengurutkan kolom secara ascending",
                    "sortDescending": ": aktifkan untuk mengurutkan kolom secara descending"
                }
            }
        });

        $('#refreshBtn').click(function() {
            location.reload();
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
            const isUSG = selectedValue.toLowerCase().includes('usg');
            const uploadFields = generateUploadFields(formNumber, isUSG);
            
            $(`#upload-fields-${formNumber}`).html(uploadFields);
            
            // Update info badge
            const maxFiles = isUSG ? 3 : 1;
            $(`#upload-info-${formNumber}`).text(`Maksimal ${maxFiles} gambar`);
            
            // Initialize file upload for new fields
            initializeFileUpload(formNumber);
        }

        // Fungsi untuk menambah gambar tambahan (khusus USG)
        function addMoreImages(formNumber) {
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
        function removeImage(formNumber, index) {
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
            const isUSG = selectedValue.toLowerCase().includes('usg');
            if (isUSG) {
                const currentFields = $(`#upload-fields-${formNumber} .file-upload-group`).length;
                if (currentFields < 3) {
                    $(`#upload-fields-${formNumber} .add-image-btn`).show();
                }
            }
        }

        // Initialize upload fields for first form
        updateUploadFields(1);

        $('input[name="no_rkm_medis"]').change(function() {
            var selectedRadio = $('input[name="no_rkm_medis"]:checked');
            if (selectedRadio.length > 0) {
                var noRkmMedis = selectedRadio.val();
                var registrasiId = selectedRadio.data('registrasi-id');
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

        $('#resetFormBtn').click(function() {
            formCounter = 1;
            $('#additional-forms').empty();
            $('#addAnotherBtn').hide();
            populateDropdown(1);
        });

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
            // Masukkan konten ke modal
            $('#modalContent').html(response);
            
            // Pindahkan modal gambar ke body untuk menghindari masalah z-index
            const imageModal = $('#imageModal');
            if (imageModal.length && !$('body').has(imageModal).length) {
                $('body').append(imageModal);
            }

            // --- TAMBAHKAN BAGIAN INI ---
            // Inisialisasi ulang fungsionalitas tab untuk konten yang baru dimuat
            // Gunakan .off() dulu untuk mencegah duplikasi event handler
            $('#modalContent').off('click', '.exam-tab').on('click', '.exam-tab', function(e) {
                e.preventDefault(); // Mencegah perilaku default jika ada
                
                var tabId = $(this).data('tab');
                
                // Hapus kelas 'active' dari semua tab dan konten di dalam modal ini
                $('#modalContent .exam-tab').removeClass('active');
                $('#modalContent .exam-content').removeClass('active');
                
                // Tambahkan kelas 'active' ke tab yang diklik dan konten yang sesuai
                $(this).addClass('active');
                $('#modalContent').find(`.exam-content[data-content="${tabId}"]`).addClass('active');
            });
            // --- AKHIR BAGIAN YANG DITAMBAHKAN ---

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
            $('#deleteConfirmBtn').attr('href', '?delete_batch_id=' + registrasiId);
            $('#deleteModal').modal('show');
        });

        $('.custom-file-input').on('change', function() {
            let fileName = $(this).val().split('\\').pop();
            $(this).next('.custom-file-label').addClass("selected").html(fileName);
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

        <?php if (isset($_SESSION['show_results_tab'])): ?>
            <?php unset($_SESSION['show_results_tab']); ?>
        <?php endif; ?>
    });

    // Fungsi global untuk update upload fields
    function updateUploadFields(formNumber) {
        const selectedValue = $(`#jenis_pemeriksaan_${formNumber}`).val();
        const isUSG = selectedValue.toLowerCase().includes('usg');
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

    // Fungsi global untuk menambah gambar
    function addMoreImages(formNumber) {
        const currentFields = $(`#upload-fields-${formNumber} .file-upload-group`).length - 1; // Kurangi 1 karena ada tombol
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
            $(`#upload-fields-${formNumber}`).prepend(newField);
            
            // Initialize file upload for new field
            $(`#foto_hasil_${formNumber}_${newIndex}`).change(function() {
                const input = this;
                const $preview = $(`#preview_${formNumber}_${newIndex}`);
                const $label = $(this).next('.custom-file-label');
                
                if (input.files && input.files[0]) {
                    if (input.files[0].size > 2 * 1024 * 1024) {
                        alert('Ukuran file maksimal 2MB');
                        $(input).val('');
                        $label.text('Pilih gambar ' + newIndex + '...');
                        $preview.hide();
                        return;
                    }
                    
                    const reader = new FileReader();
                    reader.onload = function(e) {
                        $preview.attr('src', e.target.result).show();
                        $label.text($(input)[0].files[0].name);
                    };
                    
                    reader.readAsDataURL(input.files[0]);
                }
            });
            
            // Sembunyikan tombol tambah jika sudah mencapai maksimal
            if (newIndex >= 3) {
                $(`#upload-fields-${formNumber} .add-image-btn`).hide();
            }
        }
    }

    // Fungsi global untuk menghapus gambar
    function removeImage(formNumber, index) {
        $(`#foto_hasil_${formNumber}_${index}`).closest('.file-upload-group').remove();
        
        // Tampilkan kembali tombol tambah
        $(`#upload-fields-${formNumber} .add-image-btn`).show();
        
        // Renumber remaining fields
        let currentIndex = 1;
        $(`#upload-fields-${formNumber} .file-upload-group`).each(function() {
            if (!$(this).find('.add-image-btn').length) { // Skip the button container
                const $input = $(this).find('input[type="file"]');
                const $label = $(this).find('.custom-file-label');
                const $preview = $(this).find('.preview-image');
                const $removeBtn = $(this).find('.remove-image-btn');
                
                if ($input.length) {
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
                }
            }
        });
    }
    </script>
</body>
</html>
