<?php
// =============================================================================
// PEMERIKSAAN FISIK (SOAP) - SISTEM MCU
// =============================================================================
$page_title = "Pemeriksaan Fisik (SOAP)";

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
// 4. PROSES UPLOAD PDF (MODIFIED - STORE TO uploads/pemfis_pdf)
// =============================================================================

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['upload_pdf'])) {
    // Bersihkan semua output buffer
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/json');
    
    $response = ['success' => false, 'error' => ''];
    
    try {
        $soap_id = isset($_POST['soap_id']) ? intval($_POST['soap_id']) : 0;
        
        if ($soap_id <= 0) {
            throw new Exception('ID SOAP tidak valid');
        }
        
        // Ambil data registrasi_mcu_id dan no_rkm_medis dari database
        $query_data = $koneksi->prepare("
            SELECT s.id, s.registrasi_mcu_id, s.no_rkm_medis, s.file_pdf,
                   p.nm_pasien, r.tanggal
            FROM soap s
            JOIN pasien p ON s.no_rkm_medis = p.no_rkm_medis
            JOIN registrasi_mcu r ON s.registrasi_mcu_id = r.id
            WHERE s.id = ?
        ");
        $query_data->bind_param('i', $soap_id);
        $query_data->execute();
        $result_data = $query_data->get_result();
        
        if ($result_data->num_rows == 0) {
            throw new Exception('Data SOAP tidak ditemukan');
        }
        
        $data_soap = $result_data->fetch_assoc();
        $registrasi_id = $data_soap['registrasi_mcu_id'];
        $no_rkm_medis = $data_soap['no_rkm_medis'];
        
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
        // Tentukan direktori upload: uploads/pemfis_pdf
        $upload_dir = dirname(dirname(__FILE__)) . '/uploads/pemfis_pdf/';
        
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
        if (!empty($data_soap['file_pdf'])) {
            $old_file = $upload_dir . $data_soap['file_pdf'];
            if (file_exists($old_file)) {
                unlink($old_file);
            }
        }
        
        // Buat nama file baru: pemfis_registrasiid_nomorrm.pdf
        // Contoh: pemfis_519_005460.pdf
        $new_filename = sprintf(
            'pemfis_%d_%s.pdf',
            $registrasi_id,
            $no_rkm_medis
        );
        
        // Bersihkan nama file dari karakter yang tidak diinginkan (opsional)
        $new_filename = preg_replace('/[^a-zA-Z0-9_.-]/', '_', $new_filename);
        
        $upload_path = $upload_dir . $new_filename;
        
        if (move_uploaded_file($file_tmp, $upload_path)) {
            $update = $koneksi->prepare("UPDATE soap SET file_pdf = ? WHERE id = ?");
            $update->bind_param('si', $new_filename, $soap_id);
            
            if ($update->execute()) {
                $response = [
                    'success' => true,
                    'message' => 'File PDF berhasil diupload',
                    'filename' => $new_filename,
                    'soap_id' => $soap_id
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
// 5. PROSES HAPUS PDF (MODIFIED - DELETE FROM uploads/pemfis_pdf)
// =============================================================================

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['delete_pdf'])) {
    // Bersihkan semua output buffer
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/json');
    
    $response = ['success' => false, 'error' => ''];
    
    try {
        $soap_id = isset($_POST['soap_id']) ? intval($_POST['soap_id']) : 0;
        
        if ($soap_id <= 0) {
            throw new Exception('ID tidak valid');
        }
        
        $query = $koneksi->prepare("SELECT file_pdf FROM soap WHERE id = ?");
        $query->bind_param('i', $soap_id);
        $query->execute();
        $result = $query->get_result();
        $data = $result->fetch_assoc();
        
        if ($data && !empty($data['file_pdf'])) {
            // Update directory to uploads/pemfis_pdf
            $upload_dir = dirname(dirname(__FILE__)) . '/uploads/pemfis_pdf/';
            $file_path = $upload_dir . $data['file_pdf'];
            
            if (file_exists($file_path)) {
                unlink($file_path);
            }
            
            $update = $koneksi->prepare("UPDATE soap SET file_pdf = NULL WHERE id = ?");
            $update->bind_param('i', $soap_id);
            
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
// 6. PROSES FORM SUBMISSION (POST) - UNCHANGED
// =============================================================================

$notif = '';

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit'])) {
    try {
        $registrasi_mcu_id = $_POST['registrasi_mcu_id'] ?? '';
        $no_rkm_medis = $_POST['no_rkm_medis'] ?? '';
        $tanggal_periksa = $_POST['tanggal_periksa'] ?? date('Y-m-d');
        
        $defaultValue = '';
        
        $keluhan_utama = $_POST['keluhan_utama'] ?? $defaultValue;
        $riwayat_penyakit_sekarang = $_POST['riwayat_penyakit_sekarang'] ?? $defaultValue;
        $riwayat_penyakit_terdahulu = $_POST['riwayat_penyakit_terdahulu'] ?? $defaultValue;
        $riwayat_keluarga = $_POST['riwayat_keluarga'] ?? $defaultValue;
        $riwayat_pengobatan = $_POST['riwayat_pengobatan'] ?? $defaultValue;
        $riwayat_kebiasaan = $_POST['riwayat_kebiasaan'] ?? $defaultValue;
        
        $gcs = $_POST['gcs'] ?? $defaultValue;
        $tekanan_darah = $_POST['tekanan_darah'] ?? $defaultValue;
        $nadi = $_POST['nadi'] ?? $defaultValue;
        $respirasi = $_POST['respirasi'] ?? $defaultValue;
        $suhu = $_POST['suhu'] ?? $defaultValue;
        $spo2 = $_POST['spo2'] ?? $defaultValue;
        $tinggi_badan = $_POST['tinggi_badan'] ?? $defaultValue;
        $berat_badan = $_POST['berat_badan'] ?? $defaultValue;
        $imt_nilai = $_POST['imt_nilai'] ?? $defaultValue;
        $imt_kategori = $_POST['imt_kategori'] ?? $defaultValue;
        
        $bentuk_kepala = $_POST['bentuk_kepala'] ?? $defaultValue;
        $nyeri_tekan_kepala = $_POST['nyeri_tekan_kepala'] ?? $defaultValue;
        $warna_kulit = $_POST['warna_kulit'] ?? $defaultValue;
        $lesi_kulit = $_POST['lesi_kulit'] ?? $defaultValue;
        $lesi_kulit_keterangan = ($lesi_kulit == 'Ada') ? ($_POST['lesi_kulit_keterangan'] ?? $defaultValue) : $defaultValue;
        $kgb_leher = $_POST['kgb_leher'] ?? $defaultValue;
        $tiroid = $_POST['tiroid'] ?? $defaultValue;
        $massa_leher = $_POST['massa_leher'] ?? $defaultValue;
        
        $romberg_test = $_POST['romberg_test'] ?? $defaultValue;
        $sistem_sensorik = $_POST['sistem_sensorik'] ?? $defaultValue;
        $sistem_motorik = $_POST['sistem_motorik'] ?? $defaultValue;
        $refleks_fisiologis = $_POST['refleks_fisiologis'] ?? $defaultValue;
        $refleks_patologis = $_POST['refleks_patologis'] ?? $defaultValue;
        
        $refleks_pupil = $_POST['refleks_pupil'] ?? $defaultValue;
        $kornea = $_POST['kornea'] ?? $defaultValue;
        $konjungtiva = $_POST['konjungtiva'] ?? $defaultValue;
        $konjungtiva_keterangan = ($konjungtiva == 'Lainnya') ? ($_POST['konjungtiva_keterangan'] ?? $defaultValue) : $defaultValue;
        $visus = $_POST['visus'] ?? $defaultValue;
        $visus_keterangan = $_POST['visus_keterangan'] ?? $defaultValue;
        $luas_lapang_pandang = $_POST['luas_lapang_pandang'] ?? $defaultValue;
        $buta_warna = $_POST['buta_warna'] ?? $defaultValue;
        
        $bentuk_hidung = $_POST['bentuk_hidung'] ?? $defaultValue;
        $fungsi_penciuman = $_POST['fungsi_penciuman'] ?? $defaultValue;
        $polip = $_POST['polip'] ?? $defaultValue;
        
        $bentuk_daun_telinga = $_POST['bentuk_daun_telinga'] ?? $defaultValue;
        $peradangan_telinga = $_POST['peradangan_telinga'] ?? $defaultValue;
        $serumen = $_POST['serumen'] ?? $defaultValue;
        $cairan_telinga = $_POST['cairan_telinga'] ?? $defaultValue;
        $cairan_telinga_keterangan = ($cairan_telinga == 'Lainnya') ? ($_POST['cairan_telinga_keterangan'] ?? $defaultValue) : $defaultValue;
        $membran_tympani = $_POST['membran_tympani'] ?? $defaultValue;
        
        $bibir = $_POST['bibir'] ?? $defaultValue;
        $gigi = $_POST['gigi'] ?? $defaultValue;
        $gigi_keterangan = ($gigi == 'Tidak bersih' || $gigi == 'Caries dentis') ? ($_POST['gigi_keterangan'] ?? $defaultValue) : $defaultValue;
        $gusi = $_POST['gusi'] ?? $defaultValue;
        $peradangan_tonsil = $_POST['peradangan_tonsil'] ?? $defaultValue;
        
        $benjolan_leher = $_POST['benjolan_leher'] ?? $defaultValue;
        $benjolan_leher_keterangan = ($benjolan_leher == 'Ada') ? ($_POST['benjolan_leher_keterangan'] ?? $defaultValue) : $defaultValue;
        $nyeri_tekan_leher = $_POST['nyeri_tekan_leher'] ?? $defaultValue;
        $nyeri_tekan_leher_keterangan = ($nyeri_tekan_leher == 'Ada') ? ($_POST['nyeri_tekan_leher_keterangan'] ?? $defaultValue) : $defaultValue;
        $kedudukan_trakea = $_POST['kedudukan_trakea'] ?? $defaultValue;
        $kedudukan_trakea_keterangan = ($kedudukan_trakea == 'Tidak normal') ? ($_POST['kedudukan_trakea_keterangan'] ?? $defaultValue) : $defaultValue;
        
        $bentuk_dada = $_POST['bentuk_dada'] ?? $defaultValue;
        $jantung = $_POST['jantung'] ?? $defaultValue;
        $pulmo = $_POST['pulmo'] ?? $defaultValue;
        $nyeri_tekan_dada = $_POST['nyeri_tekan_dada'] ?? $defaultValue;
        
        $bentuk_abdomen = $_POST['bentuk_abdomen'] ?? $defaultValue;
        $nyeri_tekan_abdomen = $_POST['nyeri_tekan_abdomen'] ?? $defaultValue;
        $peristaltik = $_POST['peristaltik'] ?? $defaultValue;
        $pembesaran_hepar = $_POST['pembesaran_hepar'] ?? $defaultValue;
        $pembesaran_lien = $_POST['pembesaran_lien'] ?? $defaultValue;
        
        $keterbatasan_gerak = $_POST['keterbatasan_gerak'] ?? $defaultValue;
        $kekuatan_motorik = $_POST['kekuatan_motorik'] ?? $defaultValue;
        
        $benjolan_alat_kelamin = $_POST['benjolan_alat_kelamin'] ?? $defaultValue;
        $benjolan_alat_kelamin_keterangan = ($benjolan_alat_kelamin == 'Ada') ? ($_POST['benjolan_alat_kelamin_keterangan'] ?? $defaultValue) : $defaultValue;
        $anus_hemoroid = $_POST['anus_hemoroid'] ?? $defaultValue;
        $anus_hemoroid_keterangan = ($anus_hemoroid == 'Ada') ? ($_POST['anus_hemoroid_keterangan'] ?? $defaultValue) : $defaultValue;
        
        $nyeri_tekan_kepala_keterangan = ($nyeri_tekan_kepala == 'Ada') ? ($_POST['nyeri_tekan_kepala_keterangan'] ?? $defaultValue) : $defaultValue;
        $kgb_leher_keterangan = ($kgb_leher == 'Tidak normal') ? ($_POST['kgb_leher_keterangan'] ?? $defaultValue) : $defaultValue;
        $massa_leher_keterangan = ($massa_leher == 'Ada') ? ($_POST['massa_leher_keterangan'] ?? $defaultValue) : $defaultValue;
        
        $check_reg = $koneksi->prepare("SELECT id FROM registrasi_mcu WHERE id = ?");
        $check_reg->bind_param('i', $registrasi_mcu_id);
        $check_reg->execute();
        if ($check_reg->get_result()->num_rows == 0) throw new Exception("Invalid MCU registration");
        
        $check_dup = $koneksi->prepare("SELECT id FROM soap WHERE registrasi_mcu_id = ? AND tanggal_periksa = ?");
        $check_dup->bind_param('is', $registrasi_mcu_id, $tanggal_periksa);
        $check_dup->execute();
        if ($check_dup->get_result()->num_rows > 0) {
            throw new Exception("SOAP data for this patient on the same examination date already exists");
        }
        
        // ========== PERBAIKAN: Jumlah kolom = 78 ==========
        $placeholders = implode(',', array_fill(0, 78, '?'));
        
        $sql = "INSERT INTO soap (
            no_rkm_medis, registrasi_mcu_id, tanggal_periksa, 
            keluhan_utama, riwayat_penyakit_sekarang, riwayat_penyakit_terdahulu, 
            riwayat_keluarga, riwayat_pengobatan, riwayat_kebiasaan,
            gcs, tekanan_darah, nadi, respirasi, suhu, spo2, tinggi_badan, berat_badan, imt_nilai, imt_kategori,
            bentuk_kepala, nyeri_tekan_kepala, nyeri_tekan_kepala_keterangan, warna_kulit, lesi_kulit, lesi_kulit_keterangan, 
            kgb_leher, kgb_leher_keterangan, tiroid, massa_leher, massa_leher_keterangan,
            romberg_test, sistem_sensorik, sistem_motorik, refleks_fisiologis, refleks_patologis,
            refleks_pupil, kornea, konjungtiva, konjungtiva_keterangan, visus, visus_keterangan, luas_lapang_pandang, buta_warna,
            bentuk_hidung, fungsi_penciuman, polip,
            bentuk_daun_telinga, peradangan_telinga, serumen, cairan_telinga, cairan_telinga_keterangan, membran_tympani,
            bibir, gigi, gigi_keterangan, gusi, peradangan_tonsil,
            benjolan_leher, benjolan_leher_keterangan, nyeri_tekan_leher, nyeri_tekan_leher_keterangan, kedudukan_trakea, kedudukan_trakea_keterangan,
            bentuk_dada, jantung, pulmo, nyeri_tekan_dada,
            bentuk_abdomen, nyeri_tekan_abdomen, peristaltik, pembesaran_hepar, pembesaran_lien,
            keterbatasan_gerak, kekuatan_motorik,
            benjolan_alat_kelamin, benjolan_alat_kelamin_keterangan, anus_hemoroid, anus_hemoroid_keterangan
        ) VALUES ($placeholders)";
        
        $stmt = $koneksi->prepare($sql);
        $types = 'sis' . str_repeat('s', 75);
        
        $stmt->bind_param(
            $types,
            $no_rkm_medis, $registrasi_mcu_id, $tanggal_periksa,
            $keluhan_utama, $riwayat_penyakit_sekarang, $riwayat_penyakit_terdahulu,
            $riwayat_keluarga, $riwayat_pengobatan, $riwayat_kebiasaan,
            $gcs, $tekanan_darah, $nadi, $respirasi, $suhu, $spo2, $tinggi_badan, $berat_badan, $imt_nilai, $imt_kategori,
            $bentuk_kepala, $nyeri_tekan_kepala, $nyeri_tekan_kepala_keterangan, $warna_kulit, $lesi_kulit, $lesi_kulit_keterangan,
            $kgb_leher, $kgb_leher_keterangan, $tiroid, $massa_leher, $massa_leher_keterangan,
            $romberg_test, $sistem_sensorik, $sistem_motorik, $refleks_fisiologis, $refleks_patologis,
            $refleks_pupil, $kornea, $konjungtiva, $konjungtiva_keterangan, $visus, $visus_keterangan, $luas_lapang_pandang, $buta_warna,
            $bentuk_hidung, $fungsi_penciuman, $polip,
            $bentuk_daun_telinga, $peradangan_telinga, $serumen, $cairan_telinga, $cairan_telinga_keterangan, $membran_tympani,
            $bibir, $gigi, $gigi_keterangan, $gusi, $peradangan_tonsil,
            $benjolan_leher, $benjolan_leher_keterangan, $nyeri_tekan_leher, $nyeri_tekan_leher_keterangan, $kedudukan_trakea, $kedudukan_trakea_keterangan,
            $bentuk_dada, $jantung, $pulmo, $nyeri_tekan_dada,
            $bentuk_abdomen, $nyeri_tekan_abdomen, $peristaltik, $pembesaran_hepar, $pembesaran_lien,
            $keterbatasan_gerak, $kekuatan_motorik,
            $benjolan_alat_kelamin, $benjolan_alat_kelamin_keterangan, $anus_hemoroid, $anus_hemoroid_keterangan
        );
        
        if (!$stmt->execute()) {
            throw new Exception("Error executing insert: " . $stmt->error);
        }
        
        $_SESSION['sukses'] = 'Data SOAP berhasil disimpan';
        header("Location: pemeriksaan_fisik.php?tab=hasil");
        exit;
        
    } catch (Exception $e) {
        $_SESSION['error'] = $e->getMessage();
        error_log("SOAP Error: " . $e->getMessage());
        header("Location: pemeriksaan_fisik.php?tab=input");
        exit;
    }
}

// =============================================================================
// 7. INISIALISASI VARIABEL - UNCHANGED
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

$tanggal_mulai = $_GET['tanggal_mulai'] ?? date('Y-m-d', strtotime('-1 week'));
$tanggal_selesai = $_GET['tanggal_selesai'] ?? date('Y-m-d');
$perusahaan_filter = $_GET['perusahaan'] ?? '';
$nama_filter = $_GET['nama'] ?? '';

// =============================================================================
// 8. QUERY UNTUK TAB INPUT - UNCHANGED
// =============================================================================

$pasienList = [];
$query_pasien = "SELECT r.id as registrasi_id, r.no_rkm_medis, p.nm_pasien, 
               IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan, r.tanggal,
               CASE WHEN s.id IS NOT NULL THEN 'Sudah' ELSE 'Belum' END as status_soap
               FROM registrasi_mcu r 
               JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis 
               LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
               LEFT JOIN soap s ON r.id = s.registrasi_mcu_id
               WHERE 1=1 AND s.id IS NULL";
               
$params = [];
$types = '';

if (!empty($tanggal_mulai) && !empty($tanggal_selesai)) {
    $query_pasien .= " AND r.tanggal BETWEEN ? AND ?";
    $params[] = $tanggal_mulai;
    $params[] = $tanggal_selesai;
    $types .= 'ss';
}

if (!empty($perusahaan_filter)) {
    $query_pasien .= " AND (pr.nama_perusahaan LIKE ? OR r.perusahaan LIKE ?)";
    $params[] = '%' . $perusahaan_filter . '%';
    $params[] = '%' . $perusahaan_filter . '%';
    $types .= 'ss';
}

if (!empty($nama_filter)) {
    $query_pasien .= " AND p.nm_pasien LIKE ?";
    $params[] = '%' . $nama_filter . '%';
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
// 9. QUERY UNTUK TAB HASIL - UNCHANGED
// =============================================================================

$search = $_GET['search'] ?? '';
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = isset($_GET['limit']) && is_numeric($_GET['limit']) ? (int)$_GET['limit'] : 10;
$offset = ($page - 1) * $limit;

$query_hasil = "SELECT SQL_CALC_FOUND_ROWS s.*, s.file_pdf, p.nm_pasien, r.tanggal as tanggal_registrasi, 
                IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
                FROM soap s 
                JOIN pasien p ON s.no_rkm_medis = p.no_rkm_medis
                JOIN registrasi_mcu r ON s.registrasi_mcu_id = r.id
                LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
                WHERE 1=1";

$query_count = "SELECT COUNT(*) as total FROM soap s 
                JOIN pasien p ON s.no_rkm_medis = p.no_rkm_medis
                JOIN registrasi_mcu r ON s.registrasi_mcu_id = r.id
                LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
                WHERE 1=1";

if (!empty($search)) {
    $search_term = "%" . $search . "%";
    $query_hasil .= " AND (p.nm_pasien LIKE ? OR s.no_rkm_medis LIKE ? OR pr.nama_perusahaan LIKE ?)";
    $query_count .= " AND (p.nm_pasien LIKE ? OR s.no_rkm_medis LIKE ? OR pr.nama_perusahaan LIKE ?)";
}

$query_hasil .= " ORDER BY s.tanggal_periksa DESC LIMIT ? OFFSET ?";

$hasilSOAP = [];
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
        $hasilSOAP[] = $h;
    }
} catch (Exception $e) {
    $notif .= '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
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
                <h1 class="h3 mb-0 text-gray-800">Pemeriksaan Fisik</h1>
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
                                <button type="submit" class="btn btn-primary mb-2">
                                    <i class="fas fa-search mr-2"></i>Cari
                                </button>
                            </form>
                        </div>
                    </div>

                    <form method="post" id="soapForm">
                        <input type="hidden" name="no_rkm_medis" id="no_rkm_medis">
                        <input type="hidden" name="imt_nilai" id="imt_nilai">
                        
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-light">
                                <h6 class="m-0 font-weight-bold"><i class="fas fa-user mr-2"></i>Pilih Pasien</h6>
                            </div>
                            <div class="card-body">
                                <?php if (empty($pasienList)): ?>
                                    <div class="alert alert-success">
                                        <i class="fas fa-check-circle mr-2"></i>Tidak ada pasien yang belum diperiksa. Semua pasien sudah melakukan pemeriksaan SOAP.
                                    </div>
                                <?php else: ?>
                                    <div class="table-responsive">
                                        <table class="table table-bordered table-hover">
                                            <thead class="thead-light">
                                                32<tr>
                                                    <th class="text-center">Pilih</th>
                                                    <th>No. RM</th>
                                                    <th>Nama Pasien</th>
                                                    <th>Perusahaan</th>
                                                    <th>Tanggal Daftar</th>
                                                    <th class="text-center">Status Pemeriksaan</th>
                                                32</tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($pasienList as $p): ?>
                                                <tr>
                                                    <td class="text-center">
                                                        <input type="radio" name="registrasi_mcu_id" value="<?= htmlspecialchars($p['registrasi_id']) ?>" 
                                                               data-no_rkm_medis="<?= htmlspecialchars($p['no_rkm_medis']) ?>" required>
                                                    </td>
                                                    <td class="text-center">
                                                        <span class="badge badge-primary">
                                                            <?= htmlspecialchars($p['no_rkm_medis']) ?>
                                                        </span>
                                                    </td>
                                                    <td><?= htmlspecialchars($p['nm_pasien']) ?></td>
                                                    <td><?= htmlspecialchars($p['perusahaan'] ?? '-') ?></td>
                                                    <td><?= date('d-m-Y', strtotime($p['tanggal'])) ?></td>
                                                    <td class="text-center">
                                                        <span class="badge badge-warning">Belum</span>
                                                    </td>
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
                                <h6 class="m-0 font-weight-bold"><i class="fas fa-file-medical mr-2"></i>Form Pemeriksaan Fisik (SOAP)</h6>
                            </div>
                            <div class="card-body">
                                <div class="form-group">
                                    <label class="font-weight-bold">Tanggal Pemeriksaan <span class="text-danger">*</span></label>
                                    <input type="date" name="tanggal_periksa" class="form-control" value="<?= date('Y-m-d') ?>" required>
                                </div>

                                <!-- Medical History Section -->
                                <div class="card shadow-sm mb-4">
                                    <div class="card-header bg-light">
                                        <h6 class="m-0 font-weight-bold"><i class="fas fa-history mr-2"></i>Riwayat Penyakit</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-md-12">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Keluhan Utama <span class="text-danger">*</span></label>
                                                    <textarea name="keluhan_utama" class="form-control" placeholder="Masukkan keluhan utama pasien" rows="3" required></textarea>
                                                </div>
                                            </div>
                                            <div class="col-md-12">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Riwayat Penyakit Sekarang</label>
                                                    <textarea name="riwayat_penyakit_sekarang" class="form-control" placeholder="Masukkan riwayat penyakit saat ini" rows="2"></textarea>
                                                </div>
                                            </div>
                                            <div class="col-md-12">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Riwayat Penyakit Terdahulu</label>
                                                    <textarea name="riwayat_penyakit_terdahulu" class="form-control" placeholder="Masukkan riwayat penyakit sebelumnya" rows="2"></textarea>
                                                </div>
                                            </div>
                                            <div class="col-md-12">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Riwayat Keluarga</label>
                                                    <textarea name="riwayat_keluarga" class="form-control" placeholder="Masukkan riwayat penyakit keluarga" rows="2"></textarea>
                                                </div>
                                            </div>
                                            <div class="col-md-12">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Riwayat Pengobatan</label>
                                                    <textarea name="riwayat_pengobatan" class="form-control" placeholder="Masukkan riwayat pengobatan" rows="2"></textarea>
                                                </div>
                                            </div>
                                            <div class="col-md-12">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Riwayat Kebiasaan</label>
                                                    <textarea name="riwayat_kebiasaan" class="form-control" placeholder="Contoh: Merokok (-), Alkohol (-), Olahraga (jarang)" rows="2"></textarea>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- General Examination Section -->
                                <div class="card shadow-sm mb-4">
                                    <div class="card-header bg-light">
                                        <h6 class="m-0 font-weight-bold"><i class="fas fa-heartbeat mr-2"></i>Pemeriksaan Umum</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">GCS <span class="text-danger">*</span></label>
                                                    <input type="text" name="gcs" id="gcs" class="form-control" placeholder="Contoh: E4V5M6" required>
                                                    <small class="form-text text-muted">Format: E(1-4)V(1-5)M(1-6)</small>
                                                    <div id="gcs-error" class="text-danger" style="display: none;">Format GCS tidak valid! Gunakan format: E(1-4)V(1-5)M(1-6)</div>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Tekanan Darah (mmHg) <span class="text-danger">*</span></label>
                                                    <input type="text" name="tekanan_darah" id="tekanan_darah" class="form-control" placeholder="Contoh: 120/80" required>
                                                    <small class="form-text text-muted">Format: Sistolik/Diastolik (contoh: 120/80)</small>
                                                    <div id="tekanan-error" class="text-danger" style="display: none;">Format tekanan darah tidak valid! Gunakan format: 120/80</div>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Nadi (x/menit) <span class="text-danger">*</span></label>
                                                    <input type="number" name="nadi" id="nadi" class="form-control" placeholder="Contoh: 80" required>
                                                    <small class="form-text text-muted">Rentang normal: 60-100 x/menit</small>
                                                    <div id="nadi-error" class="text-danger" style="display: none;">Nadi harus antara 40-200 x/menit</div>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Respirasi (x/menit) <span class="text-danger">*</span></label>
                                                    <input type="number" name="respirasi" id="respirasi" class="form-control" placeholder="Contoh: 20" required>
                                                    <small class="form-text text-muted">Rentang normal: 12-20 x/menit</small>
                                                    <div id="respirasi-error" class="text-danger" style="display: none;">Respirasi harus antara 10-40 x/menit</div>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Suhu (°C) <span class="text-danger">*</span></label>
                                                    <input type="number" name="suhu" id="suhu" class="form-control" placeholder="Contoh: 36.8" step="0.1" required>
                                                    <small class="form-text text-muted">Rentang normal: 36.0-37.5°C</small>
                                                    <div id="suhu-error" class="text-danger" style="display: none;">Suhu harus antara 35-42°C</div>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">SpO2 (%) <span class="text-danger">*</span></label>
                                                    <input type="number" name="spo2" id="spo2" class="form-control" placeholder="Contoh: 98" required>
                                                    <small class="form-text text-muted">Rentang normal: 95-100%</small>
                                                    <div id="spo2-error" class="text-danger" style="display: none;">SpO2 harus antara 70-100%</div>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Tinggi Badan (cm) <span class="text-danger">*</span></label>
                                                    <input type="number" name="tinggi_badan" id="tinggi_badan" class="form-control" placeholder="Contoh: 160" onchange="hitungIMT()" required>
                                                    <small class="form-text text-muted">Rentang: 50-250 cm</small>
                                                    <div id="tinggi-error" class="text-danger" style="display: none;">Tinggi badan harus antara 50-250 cm</div>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Berat Badan (kg) <span class="text-danger">*</span></label>
                                                    <input type="number" name="berat_badan" id="berat_badan" class="form-control" placeholder="Contoh: 65" step="0.1" onchange="hitungIMT()" required>
                                                    <small class="form-text text-muted">Rentang: 2-300 kg</small>
                                                    <div id="berat-error" class="text-danger" style="display: none;">Berat badan harus antara 2-300 kg</div>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Index Masa Tubuh</label>
                                                    <input type="text" name="imt" id="imt" class="form-control" readonly>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Kategori IMT (Standart Asia Pasifik)</label>
                                                    <?php 
                                                    $imtOptions = [
                                                        'Underweight' => 'Underweight (<18,5)',
                                                        'Normal' => 'Normal (18,5-22,9)',
                                                        'Overweight' => 'Overweight (23,0-24,9)',
                                                        'Obesitas I' => 'Obesitas I (25,0-29,9)',
                                                        'Obesitas II' => 'Obesitas II (≥30,0)'
                                                    ];
                                                    echo generateSelectOptions('imt_kategori', $imtOptions, '', 'Pilih kategori IMT');
                                                    ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Physical Examination Section -->
                                <div class="card shadow-sm mb-4">
                                    <div class="card-header bg-light">
                                        <h6 class="m-0 font-weight-bold"><i class="fas fa-stethoscope mr-2"></i>Pemeriksaan Fisik</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-md-4">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Bentuk Kepala</label>
                                                    <?php 
                                                    $bentukKepalaOptions = [
                                                        'Mesocephal' => 'Mesocephal',
                                                        'Brachycephal' => 'Brachycephal',
                                                        'Dolichocephal' => 'Dolichocephal'
                                                    ];
                                                    echo generateSelectOptions('bentuk_kepala', $bentukKepalaOptions, 'Mesocephal');
                                                    ?>
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Nyeri Tekan</label>
                                                    <?php 
                                                    echo generateSelectOptions('nyeri_tekan_kepala', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], 'Tidak ada');
                                                    ?>
                                                </div>
                                            </div>
                                            <div class="col-md-12" id="nyeri_tekan_kepala_keterangan_group" style="display: none;">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Keterangan Nyeri Tekan Kepala</label>
                                                    <input type="text" name="nyeri_tekan_kepala_keterangan" id="nyeri_tekan_kepala_keterangan" class="form-control" placeholder="Jelaskan lokasi dan karakteristik nyeri">
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Warna Kulit</label>
                                                    <?php 
                                                    $warnaKulitOptions = [
                                                        'Sawo matang' => 'Sawo matang',
                                                        'Pucat' => 'Pucat',
                                                        'Kemerahan' => 'Kemerahan',
                                                        'Kuning' => 'Kuning'
                                                    ];
                                                    echo generateSelectOptions('warna_kulit', $warnaKulitOptions, 'Sawo matang');
                                                    ?>
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Lesi Kulit</label>
                                                    <?php 
                                                    echo generateSelectOptions('lesi_kulit', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], 'Tidak ada');
                                                    ?>
                                                </div>
                                            </div>
                                            <div class="col-md-12" id="lesi_kulit_keterangan_group" style="display: none;">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Keterangan Lesi Kulit</label>
                                                    <input type="text" name="lesi_kulit_keterangan" id="lesi_kulit_keterangan" class="form-control" placeholder="Jelaskan lesi kulit yang ditemukan">
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">KGB Leher</label>
                                                    <?php 
                                                    echo generateSelectOptions('kgb_leher', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], 'Normal');
                                                    ?>
                                                </div>
                                            </div>
                                            <div class="col-md-12" id="kgb_leher_keterangan_group" style="display: none;">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Keterangan KGB Leher</label>
                                                    <input type="text" name="kgb_leher_keterangan" id="kgb_leher_keterangan" class="form-control" placeholder="Jelaskan abnormalitas KGB leher">
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Tiroid</label>
                                                    <?php 
                                                    echo generateSelectOptions('tiroid', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], 'Normal');
                                                    ?>
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Massa Leher</label>
                                                    <?php 
                                                    echo generateSelectOptions('massa_leher', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], 'Tidak ada');
                                                    ?>
                                                </div>
                                            </div>
                                            <div class="col-md-12" id="massa_leher_keterangan_group" style="display: none;">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Keterangan Massa Leher</label>
                                                    <input type="text" name="massa_leher_keterangan" id="massa_leher_keterangan" class="form-control" placeholder="Jelaskan karakteristik massa leher">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Neurological Examination Section -->
                                <div class="card shadow-sm mb-4">
                                    <div class="card-header bg-light">
                                        <h6 class="m-0 font-weight-bold"><i class="fas fa-brain mr-2"></i>Pemeriksaan Saraf</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Romberg Test</label>
                                                    <?php 
                                                    echo generateSelectOptions('romberg_test', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], 'Normal');
                                                    ?>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Sistem Sensorik</label>
                                                    <?php 
                                                    echo generateSelectOptions('sistem_sensorik', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], 'Normal');
                                                    ?>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Sistem Motorik</label>
                                                    <?php 
                                                    echo generateSelectOptions('sistem_motorik', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], 'Normal');
                                                    ?>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Refleks Fisiologis</label>
                                                    <?php 
                                                    echo generateSelectOptions('refleks_fisiologis', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], 'Normal');
                                                    ?>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Refleks Patologis</label>
                                                    <?php 
                                                    echo generateSelectOptions('refleks_patologis', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], 'Normal');
                                                    ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Eye Examination Section -->
                                <div class="card shadow-sm mb-4">
                                    <div class="card-header bg-light">
                                        <h6 class="m-0 font-weight-bold"><i class="fas fa-eye mr-2"></i>Pemeriksaan Mata</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Refleks Pupil</label>
                                                    <?php 
                                                    echo generateSelectOptions('refleks_pupil', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], 'Normal');
                                                    ?>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Kornea</label>
                                                    <?php 
                                                    echo generateSelectOptions('kornea', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], 'Normal');
                                                    ?>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Konjungtiva</label>
                                                    <?php 
                                                    $konjungtivaOptions = [
                                                        'Normal' => 'Normal',
                                                        'Anemis' => 'Anemis',
                                                        'Ikterik' => 'Ikterik',
                                                        'Lainnya' => 'Lainnya (tulis manual)'
                                                    ];
                                                    echo generateSelectOptions('konjungtiva', $konjungtivaOptions, 'Normal');
                                                    ?>
                                                </div>
                                            </div>
                                            <div class="col-md-12" id="konjungtiva_keterangan_group" style="display: none;">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Keterangan Konjungtiva</label>
                                                    <input type="text" name="konjungtiva_keterangan" id="konjungtiva_keterangan" class="form-control" placeholder="Jelaskan kondisi konjungtiva">
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Visus</label>
                                                    <?php 
                                                    $visusOptions = [
                                                        'Normal tanpa kacamata' => 'Normal tanpa kacamata',
                                                        'Normal dengan koreksi kaca' => 'Normal dengan koreksi kaca',
                                                        'Abnormal' => 'Abnormal',
                                                        'OD' => 'OD',
                                                        'OS' => 'OS'
                                                    ];
                                                    echo generateSelectOptions('visus', $visusOptions, 'Normal');
                                                    ?>
                                                </div>
                                            </div>
                                            <div class="col-md-12" id="visus_keterangan_group">
                                                <div class="form-group">
                                                    <label id="visus_keterangan_label" class="font-weight-bold">Keterangan Visus</label>
                                                    <input type="text" name="visus_keterangan" id="visus_keterangan" class="form-control" placeholder="Masukkan keterangan visus">
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Luas Lapang Pandang</label>
                                                    <?php 
                                                    echo generateSelectOptions('luas_lapang_pandang', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], 'Normal');
                                                    ?>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Buta Warna</label>
                                                    <?php 
                                                    $butaWarnaOptions = [
                                                        'Tidak' => 'Tidak',
                                                        'Total' => 'Total',
                                                        'Parsial' => 'Parsial'
                                                    ];
                                                    echo generateSelectOptions('buta_warna', $butaWarnaOptions, 'Tidak');
                                                    ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Smell Examination Section -->
                                <div class="card shadow-sm mb-4">
                                    <div class="card-header bg-light">
                                        <h6 class="m-0 font-weight-bold"><i class="fas fa-wind mr-2"></i>Pemeriksaan Penciuman</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-md-4">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Bentuk Hidung</label>
                                                    <?php 
                                                    echo generateSelectOptions('bentuk_hidung', ['Simetris' => 'Simetris', 'Tidak simetris' => 'Tidak simetris'], 'Simetris');
                                                    ?>
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Fungsi Penciuman</label>
                                                    <?php 
                                                    echo generateSelectOptions('fungsi_penciuman', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], 'Normal');
                                                    ?>
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Polip</label>
                                                    <?php 
                                                    echo generateSelectOptions('polip', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], 'Tidak ada');
                                                    ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Hearing Examination Section -->
                                <div class="card shadow-sm mb-4">
                                    <div class="card-header bg-light">
                                        <h6 class="m-0 font-weight-bold"><i class="fas fa-assistive-listening-systems mr-2"></i>Pemeriksaan Pendengaran</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Bentuk Daun Telinga</label>
                                                    <?php 
                                                    echo generateSelectOptions('bentuk_daun_telinga', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], 'Normal');
                                                    ?>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Peradangan</label>
                                                    <?php 
                                                    echo generateSelectOptions('peradangan_telinga', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], 'Tidak ada');
                                                    ?>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Serumen</label>
                                                    <?php 
                                                    echo generateSelectOptions('serumen', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], 'Tidak ada');
                                                    ?>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Cairan</label>
                                                    <?php 
                                                    $cairanOptions = [
                                                        'Tidak ada' => 'Tidak ada', 
                                                        'Ada' => 'Ada',
                                                        'Lainnya' => 'Lainnya (tulis manual)'
                                                    ];
                                                    echo generateSelectOptions('cairan_telinga', $cairanOptions, 'Tidak ada');
                                                    ?>
                                                </div>
                                            </div>
                                            <div class="col-md-12" id="cairan_telinga_keterangan_group" style="display: none;">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Keterangan Cairan Telinga</label>
                                                    <input type="text" name="cairan_telinga_keterangan" id="cairan_telinga_keterangan" class="form-control" placeholder="Jelaskan jenis cairan telinga">
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Membran Timpani</label>
                                                    <?php 
                                                    echo generateSelectOptions('membran_tympani', ['Intak' => 'Intak', 'Tidak intak' => 'Tidak intak'], 'Intak');
                                                    ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Mouth Examination Section -->
                                <div class="card shadow-sm mb-4">
                                    <div class="card-header bg-light">
                                        <h6 class="m-0 font-weight-bold"><i class="fas fa-tooth mr-2"></i>Pemeriksaan Mulut</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Bibir</label>
                                                    <?php 
                                                    $bibirOptions = [
                                                        'Merah' => 'Merah',
                                                        'Sianosis' => 'Sianosis',
                                                        'Pucat' => 'Pucat'
                                                    ];
                                                    echo generateSelectOptions('bibir', $bibirOptions, 'Merah');
                                                    ?>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Gigi</label>
                                                    <?php 
                                                    $gigiOptions = [
                                                        'Bersih' => 'Bersih', 
                                                        'Tidak bersih' => 'Tidak bersih',
                                                        'Caries dentis' => 'Caries dentis'
                                                    ];
                                                    echo generateSelectOptions('gigi', $gigiOptions, 'Bersih');
                                                    ?>
                                                </div>
                                            </div>
                                            <div class="col-md-12" id="gigi_keterangan_group" style="display: none;">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Keterangan Kondisi Gigi</label>
                                                    <input type="text" name="gigi_keterangan" id="gigi_keterangan" class="form-control" placeholder="Masukkan keterangan kondisi gigi">
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Gusi</label>
                                                    <?php 
                                                    echo generateSelectOptions('gusi', ['Normal' => 'Normal', 'Perdarahan' => 'Perdarahan'], 'Normal');
                                                    ?>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Peradangan Tonsil</label>
                                                    <?php 
                                                    echo generateSelectOptions('peradangan_tonsil', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], 'Tidak ada');
                                                    ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Neck Examination Section -->
                                <div class="card shadow-sm mb-4">
                                    <div class="card-header bg-light">
                                        <h6 class="m-0 font-weight-bold"><i class="fas fa-head-side-cough mr-2"></i>Pemeriksaan Leher</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-md-4">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Benjolan</label>
                                                    <?php 
                                                    echo generateSelectOptions('benjolan_leher', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], 'Tidak ada');
                                                    ?>
                                                </div>
                                            </div>
                                            <div class="col-md-12" id="benjolan_leher_keterangan_group" style="display: none;">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Keterangan Benjolan Leher</label>
                                                    <input type="text" name="benjolan_leher_keterangan" id="benjolan_leher_keterangan" class="form-control" placeholder="Jelaskan karakteristik benjolan">
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Nyeri Tekan</label>
                                                    <?php 
                                                    echo generateSelectOptions('nyeri_tekan_leher', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], 'Tidak ada');
                                                    ?>
                                                </div>
                                            </div>
                                            <div class="col-md-12" id="nyeri_tekan_leher_keterangan_group" style="display: none;">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Keterangan Nyeri Tekan Leher</label>
                                                    <input type="text" name="nyeri_tekan_leher_keterangan" id="nyeri_tekan_leher_keterangan" class="form-control" placeholder="Jelaskan lokasi dan karakteristik nyeri">
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Kedudukan Trakea</label>
                                                    <?php 
                                                    echo generateSelectOptions('kedudukan_trakea', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], 'Normal');
                                                    ?>
                                                </div>
                                            </div>
                                            <div class="col-md-12" id="kedudukan_trakea_keterangan_group" style="display: none;">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Keterangan Kedudukan Trakea</label>
                                                    <input type="text" name="kedudukan_trakea_keterangan" id="kedudukan_trakea_keterangan" class="form-control" placeholder="Jelaskan abnormalitas kedudukan trakea">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Chest Examination Section -->
                                <div class="card shadow-sm mb-4">
                                    <div class="card-header bg-light">
                                        <h6 class="m-0 font-weight-bold"><i class="fas fa-lungs mr-2"></i>Pemeriksaan Dada/Pernafasan</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Bentuk Dada</label>
                                                    <?php 
                                                    echo generateSelectOptions('bentuk_dada', ['Simetris' => 'Simetris', 'Tidak simetris' => 'Tidak simetris'], 'Simetris');
                                                    ?>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Jantung</label>
                                                    <?php 
                                                    echo generateSelectOptions('jantung', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], 'Normal');
                                                    ?>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Pulmo</label>
                                                    <?php 
                                                    echo generateSelectOptions('pulmo', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], 'Normal');
                                                    ?>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Nyeri Tekan</label>
                                                    <?php 
                                                    echo generateSelectOptions('nyeri_tekan_dada', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], 'Tidak ada');
                                                    ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Abdominal Examination Section -->
                                <div class="card shadow-sm mb-4">
                                    <div class="card-header bg-light">
                                        <h6 class="m-0 font-weight-bold"><i class="fas fa-stomach mr-2"></i>Pemeriksaan Abdomen</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Bentuk Abdomen</label>
                                                    <?php 
                                                    echo generateSelectOptions('bentuk_abdomen', ['Simetris' => 'Simetris', 'Tidak simetris' => 'Tidak simetris'], 'Simetris');
                                                    ?>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Nyeri Tekan</label>
                                                    <?php 
                                                    echo generateSelectOptions('nyeri_tekan_abdomen', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], 'Tidak ada');
                                                    ?>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Peristaltik</label>
                                                    <?php 
                                                    echo generateSelectOptions('peristaltik', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], 'Normal');
                                                    ?>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Pembesaran Hepar</label>
                                                    <?php 
                                                    echo generateSelectOptions('pembesaran_hepar', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], 'Tidak ada');
                                                    ?>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Pembesaran Lien</label>
                                                    <?php 
                                                    echo generateSelectOptions('pembesaran_lien', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], 'Tidak ada');
                                                    ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Extremities Examination Section -->
                                <div class="card shadow-sm mb-4">
                                    <div class="card-header bg-light">
                                        <h6 class="m-0 font-weight-bold"><i class="fas fa-walking mr-2"></i>Pemeriksaan Ekstremitas</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-md-4">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Keterbatasan Gerak</label>
                                                    <?php 
                                                    echo generateSelectOptions('keterbatasan_gerak', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], 'Tidak ada');
                                                    ?>
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Kekuatan Motorik <span class="text-danger">*</span></label>
                                                    <input type="text" name="kekuatan_motorik" id="kekuatan_motorik" class="form-control" value="5/5/5/5" required>
                                                    <small class="form-text text-muted">Format: 5/5/5/5</small>
                                                    <div id="motorik-error" class="text-danger" style="display: none;">Format tidak valid! Gunakan format: 5/5/5/5</div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Genital Examination Section -->
                                <div class="card shadow-sm mb-4">
                                    <div class="card-header bg-light">
                                        <h6 class="m-0 font-weight-bold"><i class="fas fa-user-md mr-2"></i>Pemeriksaan Alat Kelamin (Optional)</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-md-4">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Benjolan/Massa/Pembengkakan</label>
                                                    <?php 
                                                    echo generateSelectOptions('benjolan_alat_kelamin', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], 'Tidak ada');
                                                    ?>
                                                </div>
                                            </div>
                                            <div class="col-md-8" id="benjolan_alat_kelamin_keterangan_group" style="display: none;">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Keterangan Benjolan/Massa/Pembengkakan</label>
                                                    <input type="text" name="benjolan_alat_kelamin_keterangan" id="benjolan_alat_kelamin_keterangan" class="form-control" placeholder="Jelaskan benjolan/massa/pembengkakan yang ditemukan">
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Anus/Hemoroid</label>
                                                    <?php 
                                                    echo generateSelectOptions('anus_hemoroid', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], 'Tidak ada');
                                                    ?>
                                                </div>
                                            </div>
                                            <div class="col-md-8" id="anus_hemoroid_keterangan_group" style="display: none;">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Keterangan Anus/Hemoroid</label>
                                                    <input type="text" name="anus_hemoroid_keterangan" id="anus_hemoroid_keterangan" class="form-control" placeholder="Jelaskan kondisi anus/hemoroid">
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
                        <?php endif; ?>
                    </form>
                </div>

                <!-- Results Tab -->
                <div class="tab-pane fade <?= (isset($_GET['tab']) && $_GET['tab'] == 'hasil') ? 'show active' : '' ?>" id="hasil">
                    <div class="card shadow-sm mb-4">
                        <div class="card-header bg-light">
                            <h6 class="m-0 font-weight-bold"><i class="fas fa-search mr-2"></i>Cari Data SOAP</h6>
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
                                    <small class="form-text text-muted">Masukkan kata kunci untuk mencari data SOAP</small>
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
                            <h6 class="m-0 font-weight-bold"><i class="fas fa-list mr-2"></i>Data Hasil Pemeriksaan Fisik</h6>
                            <div>
                                <a href="pemeriksaan_fisik.php" class="btn btn-sm btn-primary">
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
                                        32<th class="text-center">No</th>
                                            <th>Tgl. Periksa</th>
                                            <th>No. RM</th>
                                            <th>Nama Pasien</th>
                                            <th>Perusahaan</th>
                                            <th class="text-center">ID Reg</th>
                                            <th class="text-center">Status PDF</th>
                                            <th class="text-center">Aksi</th>
                                        32</thead>
                                    <tbody>
                                        <?php if (empty($hasilSOAP)): ?>
                                            <tr>
                                                <td colspan="8" class="text-center py-4">
                                                    <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                                                    <p class="text-muted"><?= !empty($search) ? 'Tidak ada data yang sesuai dengan pencarian' : 'Tidak ada data hasil pemeriksaan fisik' ?></p>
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
                                            foreach ($hasilSOAP as $i => $row): 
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
                                                <td class="text-center">
                                                    <span class="badge badge-info"><?= htmlspecialchars($row['registrasi_mcu_id']) ?></span>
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
                                                    <a href="edit_hapus_pemfis.php?edit_id=<?= $row['id'] ?>" class="btn btn-sm btn-warning" title="Edit">
                                                        <i class="fas fa-edit"></i>
                                                    </a>
                                                    <a href="edit_hapus_pemfis.php?delete_id=<?= $row['id'] ?>" class="btn btn-sm btn-danger" title="Hapus" onclick="return confirm('Yakin ingin menghapus data ini?')">
                                                        <i class="fas fa-trash"></i>
                                                    </a>
                                                    <a href="cetak_soap.php?registrasi_mcu_id=<?= $row['registrasi_mcu_id'] ?>" target="_blank" class="btn btn-sm btn-success" title="Cetak">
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
                                                    <a href="../uploads/pemfis_pdf/<?= $row['file_pdf'] ?>" target="_blank" class="btn btn-sm btn-info" title="Lihat PDF">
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
                                    Menampilkan <?= count($hasilSOAP) ?> dari <?= $total_rows ?> data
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
                    <i class="fas fa-info-circle mr-2"></i>Detail Pemeriksaan SOAP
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
                    <input type="hidden" name="soap_id" id="upload_soap_id">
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

<script>
function hitungIMT() {
    const berat = parseFloat($('#berat_badan').val());
    const tinggi = parseFloat($('#tinggi_badan').val()) / 100;
    
    if (!isNaN(berat) && !isNaN(tinggi) && tinggi > 0) {
        const imt = berat / (tinggi * tinggi);
        const imtRounded = imt.toFixed(2);
        
        $('#imt').val(imtRounded);
        $('#imt_nilai').val(imtRounded);
        
        let kategori = '';
        if (imt < 18.5) {
            kategori = 'Underweight';
        } else if (imt < 23.0) {
            kategori = 'Normal';
        } else if (imt < 25.0) {
            kategori = 'Overweight';
        } else if (imt < 30.0) {
            kategori = 'Obesitas I';
        } else {
            kategori = 'Obesitas II';
        }
        
        $('#imt_kategori').val(kategori);
    }
}

$(document).ready(function() {
    $('#refreshBtn').click(function() {
        location.reload();
    });

    $(document).on('click', '.btn-detail', function() {
        var id = $(this).data('id');
        $('#detailModal').modal('show');
        
        $.ajax({
            url: 'detail_soap.php',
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

    // Visus field change handler
    $('#visus').change(function() {
        if ($(this).val() !== '') {
            $('#visus_keterangan_group').show();
            
            var placeholder = '';
            switch($(this).val()) {
                case 'Normal tanpa kacamata':
                    placeholder = 'Masukkan keterangan visus normal tanpa kacamata';
                    break;
                case 'Normal dengan koreksi kaca':
                    placeholder = 'Masukkan keterangan visus normal dengan koreksi kacamata';
                    break;
                case 'Abnormal':
                    placeholder = 'Jelaskan abnormalitas yang ditemukan';
                    break;
                case 'OD':
                    placeholder = 'Masukkan nilai visus OD (Mata Kanan)';
                    break;
                case 'OS':
                    placeholder = 'Masukkan nilai visus OS (Mata Kiri)';
                    break;
                default:
                    placeholder = 'Masukkan keterangan visus';
            }
            $('#visus_keterangan').attr('placeholder', placeholder);
        } else {
            $('#visus_keterangan_group').hide();
            $('#visus_keterangan').val('');
        }
    });

    function toggleFieldGroup(selectId, groupId, triggerValue, isRequired = true) {
        $(selectId).change(function() {
            if ($(this).val() === triggerValue) {
                $(groupId).show();
                if (isRequired) {
                    $(groupId + ' input, ' + groupId + ' textarea, ' + groupId + ' select').prop('required', true);
                }
            } else {
                $(groupId).hide();
                if (isRequired) {
                    $(groupId + ' input, ' + groupId + ' textarea, ' + groupId + ' select').prop('required', false).val('');
                }
            }
        });
        // Trigger on load
        if ($(selectId).val() === triggerValue) {
            $(groupId).show();
        } else {
            $(groupId).hide();
        }
    }

    toggleFieldGroup('#nyeri_tekan_kepala', '#nyeri_tekan_kepala_keterangan_group', 'Ada');
    toggleFieldGroup('#kgb_leher', '#kgb_leher_keterangan_group', 'Tidak normal');
    toggleFieldGroup('#lesi_kulit', '#lesi_kulit_keterangan_group', 'Ada');
    toggleFieldGroup('#massa_leher', '#massa_leher_keterangan_group', 'Ada');
    toggleFieldGroup('#konjungtiva', '#konjungtiva_keterangan_group', 'Lainnya');
    toggleFieldGroup('#cairan_telinga', '#cairan_telinga_keterangan_group', 'Lainnya');
    toggleFieldGroup('#gigi', '#gigi_keterangan_group', 'Tidak bersih', false);
    $('#gigi').change(function() {
        if ($(this).val() === 'Caries dentis') {
            $('#gigi_keterangan_group').show();
        } else if ($(this).val() !== 'Tidak bersih') {
            $('#gigi_keterangan_group').hide();
            $('#gigi_keterangan').val('');
        }
    });
    toggleFieldGroup('#benjolan_leher', '#benjolan_leher_keterangan_group', 'Ada');
    toggleFieldGroup('#nyeri_tekan_leher', '#nyeri_tekan_leher_keterangan_group', 'Ada');
    toggleFieldGroup('#kedudukan_trakea', '#kedudukan_trakea_keterangan_group', 'Tidak normal');
    toggleFieldGroup('#benjolan_alat_kelamin', '#benjolan_alat_kelamin_keterangan_group', 'Ada');
    toggleFieldGroup('#anus_hemoroid', '#anus_hemoroid_keterangan_group', 'Ada');

    $('input[name="registrasi_mcu_id"]').change(function() {
        $('#no_rkm_medis').val($(this).data('no_rkm_medis'));
    });

    $('#visus').trigger('change');
    
    function validateGCS(value) {
        const gcsPattern = /^E[1-4]V[1-5]M[1-6]$/i;
        return gcsPattern.test(value);
    }
    
    function validateTekananDarah(value) {
        const tdPattern = /^\d{2,3}\/\d{2,3}$/;
        return tdPattern.test(value);
    }
    
    function validateRange(value, min, max) {
        const num = parseFloat(value);
        return !isNaN(num) && num >= min && num <= max;
    }
    
    function validateMotorik(value) {
        return value === '5/5/5/5';
    }
    
    $('#gcs').on('input', function() {
        const value = $(this).val();
        if (value && !validateGCS(value)) {
            $(this).addClass('is-invalid');
            $('#gcs-error').show();
        } else {
            $(this).removeClass('is-invalid');
            $('#gcs-error').hide();
        }
    });
    
    $('#tekanan_darah').on('input', function() {
        const value = $(this).val();
        if (value && !validateTekananDarah(value)) {
            $(this).addClass('is-invalid');
            $('#tekanan-error').show();
        } else {
            $(this).removeClass('is-invalid');
            $('#tekanan-error').hide();
        }
    });
    
    $('#nadi').on('input', function() {
        const value = $(this).val();
        if (value && !validateRange(value, 40, 200)) {
            $(this).addClass('is-invalid');
            $('#nadi-error').show();
        } else {
            $(this).removeClass('is-invalid');
            $('#nadi-error').hide();
        }
    });
    
    $('#respirasi').on('input', function() {
        const value = $(this).val();
        if (value && !validateRange(value, 10, 40)) {
            $(this).addClass('is-invalid');
            $('#respirasi-error').show();
        } else {
            $(this).removeClass('is-invalid');
            $('#respirasi-error').hide();
        }
    });
    
    $('#suhu').on('input', function() {
        const value = $(this).val();
        if (value && !validateRange(value, 35, 42)) {
            $(this).addClass('is-invalid');
            $('#suhu-error').show();
        } else {
            $(this).removeClass('is-invalid');
            $('#suhu-error').hide();
        }
    });
    
    $('#spo2').on('input', function() {
        const value = $(this).val();
        if (value && !validateRange(value, 70, 100)) {
            $(this).addClass('is-invalid');
            $('#spo2-error').show();
        } else {
            $(this).removeClass('is-invalid');
            $('#spo2-error').hide();
        }
    });
    
    $('#tinggi_badan').on('input', function() {
        const value = $(this).val();
        if (value && !validateRange(value, 50, 250)) {
            $(this).addClass('is-invalid');
            $('#tinggi-error').show();
        } else {
            $(this).removeClass('is-invalid');
            $('#tinggi-error').hide();
        }
    });
    
    $('#berat_badan').on('input', function() {
        const value = $(this).val();
        if (value && !validateRange(value, 2, 300)) {
            $(this).addClass('is-invalid');
            $('#berat-error').show();
        } else {
            $(this).removeClass('is-invalid');
            $('#berat-error').hide();
        }
    });
    
    $('#kekuatan_motorik').on('input', function() {
        const value = $(this).val();
        if (value && !validateMotorik(value)) {
            $(this).addClass('is-invalid');
            $('#motorik-error').show();
        } else {
            $(this).removeClass('is-invalid');
            $('#motorik-error').hide();
        }
    });
    
    // Upload PDF Functionality
    $(document).on('click', '.btn-upload-pdf', function() {
        var soap_id = $(this).data('id');
        var nama_pasien = $(this).data('nama');
        
        $('#upload_soap_id').val(soap_id);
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
            url: 'pemeriksaan_fisik.php',
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    $('#uploadResult').html('<div class="alert alert-success">' + response.message + '</div>');
                    
                    var statusCell = $('#pdf-status-' + response.soap_id);
                    if (statusCell.length === 0) {
                        statusCell = $('#pdf-status-' + $('#upload_soap_id').val());
                    }
                    statusCell.html('<span class="badge badge-success"><i class="fas fa-check-circle mr-1"></i>Sudah Upload</span>');
                    
                    var uploadBtn = $('.btn-upload-pdf[data-id="' + $('#upload_soap_id').val() + '"]');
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
        var soap_id = $(this).data('id');
        
        if (confirm('Yakin ingin menghapus file PDF ini?')) {
            $.ajax({
                url: 'pemeriksaan_fisik.php',
                type: 'POST',
                data: { delete_pdf: 1, soap_id: soap_id },
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        var statusCell = $('#pdf-status-' + soap_id);
                        statusCell.html('<span class="badge badge-warning"><i class="fas fa-exclamation-triangle mr-1"></i>Belum Upload</span>');
                        
                        var uploadBtn = $('.btn-upload-pdf[data-id="' + soap_id + '"]');
                        uploadBtn.removeClass('btn-secondary').addClass('btn-primary');
                        uploadBtn.html('<i class="fas fa-file-pdf"></i> Upload');
                        
                        var actionCell = uploadBtn.closest('td');
                        actionCell.find('.btn-info[href*="pemfis_pdf/"], .btn-delete-pdf').remove();
                        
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
    
    $('#soapForm').on('submit', function(e) {
        if (!$('input[name="registrasi_mcu_id"]:checked').val()) {
            alert('Silakan pilih pasien terlebih dahulu!');
            e.preventDefault();
            return false;
        }
        
        let isValid = true;
        let errorMessage = '';
        
        const gcs = $('#gcs').val();
        if (!gcs || !validateGCS(gcs)) {
            errorMessage += '- GCS: Format tidak valid! Gunakan format E(1-4)V(1-5)M(1-6)\n';
            isValid = false;
        }
        
        const tekanan = $('#tekanan_darah').val();
        if (!tekanan || !validateTekananDarah(tekanan)) {
            errorMessage += '- Tekanan Darah: Format tidak valid! Gunakan format 120/80\n';
            isValid = false;
        }
        
        const nadi = $('#nadi').val();
        if (!nadi || !validateRange(nadi, 40, 200)) {
            errorMessage += '- Nadi: Harus antara 40-200 x/menit\n';
            isValid = false;
        }
        
        const respirasi = $('#respirasi').val();
        if (!respirasi || !validateRange(respirasi, 10, 40)) {
            errorMessage += '- Respirasi: Harus antara 10-40 x/menit\n';
            isValid = false;
        }
        
        const suhu = $('#suhu').val();
        if (!suhu || !validateRange(suhu, 35, 42)) {
            errorMessage += '- Suhu: Harus antara 35-42°C\n';
            isValid = false;
        }
        
        const spo2 = $('#spo2').val();
        if (!spo2 || !validateRange(spo2, 70, 100)) {
            errorMessage += '- SpO2: Harus antara 70-100%\n';
            isValid = false;
        }
        
        const tinggi = $('#tinggi_badan').val();
        if (!tinggi || !validateRange(tinggi, 50, 250)) {
            errorMessage += '- Tinggi Badan: Harus antara 50-250 cm\n';
            isValid = false;
        }
        
        const berat = $('#berat_badan').val();
        if (!berat || !validateRange(berat, 2, 300)) {
            errorMessage += '- Berat Badan: Harus antara 2-300 kg\n';
            isValid = false;
        }
        
        const motorik = $('#kekuatan_motorik').val();
        if (!motorik || !validateMotorik(motorik)) {
            errorMessage += '- Kekuatan Motorik: Format tidak valid! Gunakan format: 5/5/5/5\n';
            isValid = false;
        }
        
        if (!isValid) {
            e.preventDefault();
            alert('Mohon perbaiki kesalahan berikut:\n\n' + errorMessage);
        }
    });
});
</script>
