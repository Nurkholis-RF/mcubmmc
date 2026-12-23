<?php
// =============================================================================
// SCREENING SRQ-29 - SISTEM MCU
// =============================================================================

// Set judul halaman
$page_title = "Screening SRQ-29";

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

// =============================================================================
// 2. KONEKSI DATABASE
// =============================================================================

include '../conf/koneksi.php';

// Verify database connection
if ($koneksi->connect_error) {
    die("Database Error: " . $koneksi->connect_error);
}

// Set charset
$koneksi->set_charset("utf8mb4");

// =============================================================================
// 3. INISIALISASI VARIABEL
// =============================================================================

// Initialize notification variables
$sukses_simpan = false;
$error_msg = '';

// =============================================================================
// 3.5 PROSES UPLOAD PDF (BARU)
// =============================================================================

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['upload_pdf'])) {
    // Bersihkan semua output buffer
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/json');
    
    $response = ['success' => false, 'error' => ''];
    
    try {
        $srq29_id = isset($_POST['srq29_id']) ? intval($_POST['srq29_id']) : 0;
        
        if ($srq29_id <= 0) {
            throw new Exception('ID SRQ-29 tidak valid');
        }
        
        // Ambil data dari database
        $query_data = $koneksi->prepare("
            SELECT s.id, s.registrasi_mcu_id, s.no_rkm_medis, s.file_pdf,
                   p.nm_pasien, s.tanggal_screening
            FROM srq29 s
            JOIN pasien p ON s.no_rkm_medis = p.no_rkm_medis
            WHERE s.id = ?
        ");
        $query_data->bind_param('i', $srq29_id);
        $query_data->execute();
        $result_data = $query_data->get_result();
        
        if ($result_data->num_rows == 0) {
            throw new Exception('Data SRQ-29 tidak ditemukan');
        }
        
        $data_srq = $result_data->fetch_assoc();
        $registrasi_id = $data_srq['registrasi_mcu_id'];
        $no_rkm_medis = $data_srq['no_rkm_medis'];
        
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
        
        $max_size = 5 * 1024 * 1024; // 5MB
        if ($file_size > $max_size) {
            throw new Exception('Ukuran file maksimal 5MB');
        }
        
        // Tentukan direktori upload: srq29_pdf
        $upload_dir = dirname(dirname(__FILE__)) . '/uploads/srq29_pdf/';
        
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
        if (!empty($data_srq['file_pdf'])) {
            $old_file = $upload_dir . $data_srq['file_pdf'];
            if (file_exists($old_file)) {
                unlink($old_file);
            }
        }
        
        // Buat nama file baru: srq29_registrasiid_nomorrekammedis.pdf
        // Contoh: srq29_519_005460.pdf
        $new_filename = sprintf(
            'srq29_%d_%s.pdf',
            $registrasi_id,
            $no_rkm_medis
        );
        
        // Bersihkan nama file dari karakter yang tidak diinginkan
        $new_filename = preg_replace('/[^a-zA-Z0-9_.-]/', '_', $new_filename);
        
        $upload_path = $upload_dir . $new_filename;
        
        if (move_uploaded_file($file_tmp, $upload_path)) {
            $update = $koneksi->prepare("UPDATE srq29 SET file_pdf = ? WHERE id = ?");
            $update->bind_param('si', $new_filename, $srq29_id);
            
            if ($update->execute()) {
                $response = [
                    'success' => true,
                    'message' => 'File PDF berhasil diupload',
                    'filename' => $new_filename,
                    'srq29_id' => $srq29_id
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
// 3.6 PROSES HAPUS PDF (BARU)
// =============================================================================

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['delete_pdf'])) {
    // Bersihkan semua output buffer
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/json');
    
    $response = ['success' => false, 'error' => ''];
    
    try {
        $srq29_id = isset($_POST['srq29_id']) ? intval($_POST['srq29_id']) : 0;
        
        if ($srq29_id <= 0) {
            throw new Exception('ID tidak valid');
        }
        
        $query = $koneksi->prepare("SELECT file_pdf FROM srq29 WHERE id = ?");
        $query->bind_param('i', $srq29_id);
        $query->execute();
        $result = $query->get_result();
        $data = $result->fetch_assoc();
        
        if ($data && !empty($data['file_pdf'])) {
            // Direktori srq29_pdf
            $upload_dir = dirname(dirname(__FILE__)) . '/uploads/srq29_pdf/';
            $file_path = $upload_dir . $data['file_pdf'];
            
            if (file_exists($file_path)) {
                unlink($file_path);
            }
            
            $update = $koneksi->prepare("UPDATE srq29 SET file_pdf = NULL WHERE id = ?");
            $update->bind_param('i', $srq29_id);
            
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
// 4. PROSES DELETE ACTION - DIPERBAIKI
// =============================================================================

// Process delete action - HARUS di atas sebelum ada output
if (isset($_GET['delete_id'])) {
    $delete_id = (int)$_GET['delete_id'];
    
    if ($delete_id > 0) {
        // Ambil nama file PDF dulu untuk dihapus
        $query = $koneksi->prepare("SELECT file_pdf FROM srq29 WHERE id = ?");
        $query->bind_param('i', $delete_id);
        $query->execute();
        $result = $query->get_result();
        $data = $result->fetch_assoc();
        
        // Hapus file PDF jika ada
        if ($data && !empty($data['file_pdf'])) {
            $upload_dir = dirname(dirname(__FILE__)) . '/uploads/srq29_pdf/';
            $file_path = $upload_dir . $data['file_pdf'];
            if (file_exists($file_path)) {
                unlink($file_path);
            }
        }
        
        // Hapus record dari database
        $sql = "DELETE FROM srq29 WHERE id = $delete_id";
        
        if ($koneksi->query($sql)) {
            $_SESSION['sukses'] = 'Data screening SRQ 29 berhasil dihapus';
        } else {
            $_SESSION['error'] = "Gagal menghapus data: " . $koneksi->error;
        }
    } else {
        $_SESSION['error'] = "ID tidak valid";
    }
    
    header("Location: srq_29.php");
    exit;
}

// =============================================================================
// 5. PROSES FORM SUBMISSION (EDIT)
// =============================================================================

// Handle form submission for editing SRQ 29
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_edit'])) {
    $edit_id = (int)$_POST['edit_id'];
    
    if ($edit_id <= 0) {
        $_SESSION['error'] = "ID tidak valid";
        header("Location: srq_29.php");
        exit;
    }
    
    $no_rkm_medis = $koneksi->real_escape_string($_POST['no_rkm_medis'] ?? '');
    $tanggal_screening = $koneksi->real_escape_string($_POST['tanggal_screening'] ?? '');
    $umur = intval($_POST['umur'] ?? 0);
    
    // Fix jenis_kelamin values sesuai ENUM
    $jenis_kelamin_input = $_POST['jenis_kelamin'] ?? '';
    $jenis_kelamin = 'Lainnya'; // default
    
    if ($jenis_kelamin_input === 'L' || $jenis_kelamin_input === 'Laki-laki') {
        $jenis_kelamin = 'Laki-laki';
    } elseif ($jenis_kelamin_input === 'P' || $jenis_kelamin_input === 'Perempuan') {
        $jenis_kelamin = 'Perempuan';
    }
    
    $dokter_pemeriksa = $koneksi->real_escape_string($_POST['dokter_pemeriksa'] ?? '');
    $keterangan = $koneksi->real_escape_string($_POST['keterangan'] ?? '');
    
    // Collect answers for all 29 questions
    $answers = [];
    for ($i = 1; $i <= 29; $i++) {
        $answer = $_POST["q$i"] ?? 'T';
        $answers["q$i"] = ($answer === 'Y') ? 'Y' : 'T';
    }
    
    // Calculate score
    $score = 0;
    $yes_answers = [];
    foreach ($answers as $key => $value) {
        if ($value === 'Y') {
            $score++;
            $q_num = str_replace('q', '', $key);
            $yes_answers[] = $q_num;
        }
    }
    
    $yes_list = !empty($yes_answers) ? $koneksi->real_escape_string(implode(',', $yes_answers)) : '';
    
    // Determine interpretation sesuai ENUM
    $interpretasi = 'Risiko Rendah'; // default
    
    if ($score >= 6) {
        $interpretasi = 'Risiko Tinggi';
    } elseif ($score >= 3) {
        $interpretasi = 'Risiko Sedang';
    }
    
    // Build UPDATE query sesuai struktur tabel
    $query = "UPDATE srq29 SET 
        no_rkm_medis = '$no_rkm_medis', 
        tanggal_screening = '$tanggal_screening', 
        umur = $umur,
        jenis_kelamin = '$jenis_kelamin',
        dokter_pemeriksa = '$dokter_pemeriksa',
        q1 = '{$answers['q1']}', q2 = '{$answers['q2']}', q3 = '{$answers['q3']}', q4 = '{$answers['q4']}', q5 = '{$answers['q5']}',
        q6 = '{$answers['q6']}', q7 = '{$answers['q7']}', q8 = '{$answers['q8']}', q9 = '{$answers['q9']}', q10 = '{$answers['q10']}',
        q11 = '{$answers['q11']}', q12 = '{$answers['q12']}', q13 = '{$answers['q13']}', q14 = '{$answers['q14']}', q15 = '{$answers['q15']}',
        q16 = '{$answers['q16']}', q17 = '{$answers['q17']}', q18 = '{$answers['q18']}', q19 = '{$answers['q19']}', q20 = '{$answers['q20']}',
        q21 = '{$answers['q21']}', q22 = '{$answers['q22']}', q23 = '{$answers['q23']}', q24 = '{$answers['q24']}', q25 = '{$answers['q25']}',
        q26 = '{$answers['q26']}', q27 = '{$answers['q27']}', q28 = '{$answers['q28']}', q29 = '{$answers['q29']}',
        total_score = $score,
        interpretasi = '$interpretasi',
        yes_list = '$yes_list',
        keterangan = '$keterangan',
        updated_at = NOW()
    WHERE id = $edit_id";
    
    if ($koneksi->query($query)) {
        $_SESSION['sukses'] = 'Hasil screening SRQ 29 berhasil diperbarui';
    } else {
        $_SESSION['error'] = "Error updating record: " . $koneksi->error;
    }
    
    header("Location: srq_29.php");
    exit;
}

// =============================================================================
// 6. PROSES FORM SUBMISSION (HASIL)
// =============================================================================

// Handle form submission for SRQ 29 results
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_hasil'])) {
    $no_rkm_medis = $koneksi->real_escape_string($_POST['no_rkm_medis'] ?? '');
    $nama_pasien = $koneksi->real_escape_string($_POST['nama_pasien'] ?? '');
    $tanggal_screening = $koneksi->real_escape_string($_POST['tanggal_screening'] ?? date('Y-m-d'));
    $umur = intval($_POST['umur'] ?? 0);
    
    // Fix jenis_kelamin values sesuai ENUM
    $jenis_kelamin_input = $_POST['jenis_kelamin'] ?? '';
    $jenis_kelamin = 'Lainnya';
    
    if ($jenis_kelamin_input === 'L' || $jenis_kelamin_input === 'Laki-laki') {
        $jenis_kelamin = 'Laki-laki';
    } elseif ($jenis_kelamin_input === 'P' || $jenis_kelamin_input === 'Perempuan') {
        $jenis_kelamin = 'Perempuan';
    }
    
    $dokter_pemeriksa = $koneksi->real_escape_string($_POST['dokter_pemeriksa'] ?? '');
    $keterangan = $koneksi->real_escape_string($_POST['keterangan'] ?? '');
    
    // Collect answers for all 29 questions
    $answers = [];
    for ($i = 1; $i <= 29; $i++) {
        $answer = $_POST["q$i"] ?? 'T';
        $answers["q$i"] = ($answer === 'Y') ? 'Y' : 'T';
    }
    
    // Calculate score
    $score = 0;
    $yes_answers = [];
    foreach ($answers as $key => $value) {
        if ($value === 'Y') {
            $score++;
            $q_num = str_replace('q', '', $key);
            $yes_answers[] = $q_num;
        }
    }
    
    $yes_list = !empty($yes_answers) ? $koneksi->real_escape_string(implode(',', $yes_answers)) : '';
    
    // Determine interpretation sesuai ENUM
    $interpretasi = 'Risiko Rendah';
    
    if ($score >= 6) {
        $interpretasi = 'Risiko Tinggi';
    } elseif ($score >= 3) {
        $interpretasi = 'Risiko Sedang';
    }
    
    // Dapatkan registrasi_mcu_id dari form
    $registrasi_mcu_id = 0;
    
    if (isset($_POST['selected_registrasi_id']) && !empty($_POST['selected_registrasi_id'])) {
        $registrasi_mcu_id = intval($_POST['selected_registrasi_id']);
    } else {
        // Fallback
        $res = $koneksi->query("SELECT id FROM registrasi_mcu WHERE no_rkm_medis = '$no_rkm_medis' ORDER BY tanggal DESC LIMIT 1");
        if ($res && $res->num_rows > 0) {
            $row = $res->fetch_assoc();
            $registrasi_mcu_id = $row['id'];
        }
    }
    
    // Build INSERT query sesuai struktur tabel (dengan file_pdf)
    $query = "INSERT INTO srq29 (
        no_rkm_medis, 
        registrasi_mcu_id, 
        tanggal_screening, 
        umur, 
        jenis_kelamin, 
        dokter_pemeriksa,
        q1, q2, q3, q4, q5, q6, q7, q8, q9, q10,
        q11, q12, q13, q14, q15, q16, q17, q18, q19, q20,
        q21, q22, q23, q24, q25, q26, q27, q28, q29,
        total_score, 
        interpretasi, 
        yes_list, 
        keterangan
    ) VALUES (
        '$no_rkm_medis',
        $registrasi_mcu_id,
        '$tanggal_screening',
        $umur,
        '$jenis_kelamin',
        '$dokter_pemeriksa',
        '{$answers['q1']}', '{$answers['q2']}', '{$answers['q3']}', '{$answers['q4']}', '{$answers['q5']}',
        '{$answers['q6']}', '{$answers['q7']}', '{$answers['q8']}', '{$answers['q9']}', '{$answers['q10']}',
        '{$answers['q11']}', '{$answers['q12']}', '{$answers['q13']}', '{$answers['q14']}', '{$answers['q15']}',
        '{$answers['q16']}', '{$answers['q17']}', '{$answers['q18']}', '{$answers['q19']}', '{$answers['q20']}',
        '{$answers['q21']}', '{$answers['q22']}', '{$answers['q23']}', '{$answers['q24']}', '{$answers['q25']}',
        '{$answers['q26']}', '{$answers['q27']}', '{$answers['q28']}', '{$answers['q29']}',
        $score,
        '$interpretasi',
        '$yes_list',
        '$keterangan'
    )";
    
    if ($koneksi->query($query)) {
        $_SESSION['sukses'] = 'Hasil screening SRQ 29 berhasil disimpan';
    } else {
        $_SESSION['error'] = "Error saving data: " . $koneksi->error;
    }
    
    header("Location: srq_29.php");
    exit;
}

// =============================================================================
// 7. CEK NOTIFIKASI
// =============================================================================

if (isset($_SESSION['sukses'])) {
    $sukses_simpan = true;
    $sukses_msg = $_SESSION['sukses'];
    unset($_SESSION['sukses']);
}

if (isset($_SESSION['error'])) {
    $error_msg = $_SESSION['error'];
    unset($_SESSION['error']);
}

// =============================================================================
// 8. DATA FETCHING
// =============================================================================

// Get all SRQ 29 results for display (dengan file_pdf)
$hasil_srq29 = [];
try {
    $result = $koneksi->query("
        SELECT s.*, p.nm_pasien, p.no_ktp, p.umur as umur_pasien, p.jk as jk_pasien,
               IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan,
               d.nama as nama_dokter
        FROM srq29 s
        JOIN pasien p ON s.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN registrasi_mcu rm ON s.registrasi_mcu_id = rm.id
        LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
        LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
        ORDER BY s.tanggal_screening DESC
    ");
    
    if ($result) {
        $hasil_srq29 = $result->fetch_all(MYSQLI_ASSOC);
    }
} catch (Exception $e) {
    $error_msg = 'Error fetching results: ' . $e->getMessage();
}

// Get patients who need SRQ 29 screening
$pasien_list = [];
try {
    $result = $koneksi->query("
        SELECT DISTINCT r.id as registrasi_id, r.no_rkm_medis, p.nm_pasien, p.no_ktp, p.umur, p.jk,
               IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan,
               r.paket_id, r.tindakan_ids, r.tanggal
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE (
            r.paket_id IN (
                SELECT DISTINCT pd.paket_id 
                FROM paket_detail pd 
                WHERE pd.tindakan_id = 42
            )
            OR 
            (r.tindakan_ids IS NOT NULL AND FIND_IN_SET('42', r.tindakan_ids) > 0)
        )
        AND NOT EXISTS (
            SELECT 1 FROM srq29 s 
            WHERE s.no_rkm_medis = r.no_rkm_medis 
            AND s.registrasi_mcu_id = r.id
        )
        ORDER BY r.tanggal DESC
    ");
    
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $pasien_list[] = $row;
        }
    }
} catch (Exception $e) {
    $error_msg .= ' Error fetching patient data: ' . $e->getMessage();
}

// Get list of doctors
$dokter_list = [];
try {
    $result = $koneksi->query("SELECT nik, nama, sip FROM dokter ORDER BY nama");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $dokter_list[] = $row;
        }
    }
} catch (Exception $e) {
    $error_msg .= ' Error fetching doctor data: ' . $e->getMessage();
}

// Parameter filter
$tanggal_mulai = $_GET['tanggal_mulai'] ?? date('Y-m-d', strtotime('-1 week'));
$tanggal_selesai = $_GET['tanggal_selesai'] ?? date('Y-m-d');
$perusahaan_filter = $_GET['perusahaan'] ?? '';
$nama_filter = $_GET['nama'] ?? '';

// Daftar pertanyaan SRQ-29
$questions = [
    "Apakah Anda sering merasa sakit kepala?",
    "Apakah Anda kehilangan nafsu makan?",
    "Apakah tidur Anda tidak nyenyak?",
    "Apakah Anda mudah merasa takut?",
    "Apakah Anda merasa cemas, tegang atau khawatir?",
    "Apakah tangan Anda gemetar?",
    "Apakah Anda mengalami gangguan pencernaan?",
    "Apakah Anda merasa kesulitan berpikir jernih?",
    "Apakah Anda merasa tidak bahagia?",
    "Apakah Anda lebih sering menangis?",
    "Apakah Anda merasa sulit untuk menikmati aktivitas sehari-hari?",
    "Apakah Anda mengalami kesulitan untuk mengambil keputusan?",
    "Apakah aktivitas/tugas sehari-hari Anda terbengkalai?",
    "Apakah Anda merasa tidak mampu berperan dalam kehidupan ini?",
    "Apakah Anda kehilangan minat terhadap banyak hal?",
    "Apakah Anda merasa tidak berharga?",
    "Apakah Anda mempunyai pikiran untuk mengakhiri hidup anda?",
    "Apakah Anda merasa lelah sepanjang waktu?",
    "Apakah Anda merasa tidak enak perut?",
    "Apakah Anda mudah lelah?",
    "Apakah Anda minum alkohol lebih banyak dari biasanya atau apakah Anda menggunakan narkoba?",
    "Apakah Anda yakin bahwa seseorang mencoba mencelakai anda dengan cara tertentu?",
    "Apakah ada yang mengganggu atau hal yang tidak biasa dalam pikiran Anda?",
    "Apakah Anda pernah mendengar suara tanpa tahu sumbernya atau yang orang lain tidak dapat mendengar?",
    "Apakah Anda mengalami mimpi yang mengganggu tentang suatu bencana/musibah atau adakah saat-saat Anda seolah mengalami kembali bencana itu?",
    "Apakah Anda menghindari kegiatan, tempat, orang, atau pikiran yang mengingatkan Anda akan bencana tersebut?",
    "Apakah minat Anda terhadap teman dan kegiatan yang biasa Anda lakukan berkurang?",
    "Apakah Anda merasa sangat terganggu jika berada dalam situasi yang mengingatkan Anda akan bencana atau jika Anda berpikir tentang bencana itu?",
    "Apakah Anda kesulitan memahami atau mengekspresikan perasaan Anda?"
];

// =============================================================================
// 9. INCLUDE KOMPONEN LAYOUT
// =============================================================================

include 'header.php';
include 'sidebar.php';
?>

<!-- Content Wrapper -->
<div id="content-wrapper" class="d-flex flex-column">
    <!-- Main Content -->
    <div id="content">
        <?php include 'navbar.php'; ?>
        
        <!-- Begin Page Content -->
        <div class="container-fluid">

            <!-- Page Heading -->
            <div class="d-sm-flex align-items-center justify-content-between mb-4">
                <h1 class="h3 mb-0 text-gray-800"><?php echo $page_title; ?></h1>
                <div>
                    <div class="text-muted small"><?php echo date('l, d F Y'); ?></div>
                </div>
            </div>

            <!-- Notification Container -->
            <div class="notification-container">
                <?php if ($error_msg): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <i class="fas fa-exclamation-circle mr-2"></i> <?= htmlspecialchars($error_msg) ?>
                        <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                <?php elseif ($sukses_simpan && isset($sukses_msg)): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <i class="fas fa-check-circle mr-2"></i> <?= htmlspecialchars($sukses_msg) ?>
                        <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Main Content -->
            <div class="row">
                <div class="col-lg-12">
                    <div class="card shadow mb-4">
                        <div class="card-header py-3 bg-primary text-white">
                            <h6 class="m-0 font-weight-bold"><i class="fas fa-clipboard-check mr-2"></i>Screening SRQ-29</h6>
                        </div>
                        <div class="card-body">
                            <!-- Tab Navigation -->
                            <ul class="nav nav-tabs mb-4" id="myTab" role="tablist">
                                <li class="nav-item">
                                    <a class="nav-link active" id="input-tab" data-toggle="tab" href="#input" role="tab">
                                        <i class="fas fa-edit mr-1"></i> Form Screening
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link" id="hasil-tab" data-toggle="tab" href="#hasil" role="tab">
                                        <i class="fas fa-list mr-1"></i> Hasil Screening
                                    </a>
                                </li>
                            </ul>

                            <!-- Tab Content -->
                            <div class="tab-content" id="myTabContent">
                                <!-- Form Screening Tab -->
                                <div class="tab-pane fade show active" id="input" role="tabpanel">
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

                                    <form method="post" id="srqForm">
                                        <div class="card shadow mb-4">
                                            <div class="card-header py-3">
                                                <h6 class="m-0 font-weight-bold text-primary">
                                                    <i class="fas fa-user mr-1"></i> Pilih Pasien
                                                </h6>
                                            </div>
                                            <div class="card-body">
                                                <?php if (empty($pasien_list)): ?>
                                                    <div class="alert alert-success">Tidak ada pasien yang membutuhkan screening SRQ-29</div>
                                                <?php else: ?>
                                                    <div class="table-responsive">
                                                        <table class="table table-bordered">
                                                            <thead>
                                                                <tr>
                                                                    <th>Pilih</th>
                                                                    <th>No. RM</th>
                                                                    <th>Nama Pasien</th>
                                                                    <th>No. KTP</th>
                                                                    <th>Umur</th>
                                                                    <th>Jenis Kelamin</th>
                                                                    <th>Perusahaan</th>
                                                                    <th>Tanggal Daftar</th>
                                                                </tr>
                                                            </thead>
                                                            <tbody>
                                                                <?php foreach ($pasien_list as $p): ?>
                                                                <tr>
                                                                    <td class="text-center">
                                                                        <input type="radio" name="no_rkm_medis" value="<?= htmlspecialchars($p['no_rkm_medis']) ?>" required
                                                                            data-nama="<?= htmlspecialchars($p['nm_pasien']) ?>"
                                                                            data-umur="<?= htmlspecialchars($p['umur']) ?>"
                                                                            data-jk="<?= htmlspecialchars($p['jk']) ?>"
                                                                            data-perusahaan="<?= htmlspecialchars($p['perusahaan']) ?>"
                                                                            data-registrasi-id="<?= htmlspecialchars($p['registrasi_id']) ?>">
                                                                    </td>
                                                                    <td><?= htmlspecialchars($p['no_rkm_medis']) ?></td>
                                                                    <td><?= htmlspecialchars($p['nm_pasien']) ?></td>
                                                                    <td><?= htmlspecialchars($p['no_ktp']) ?></td>
                                                                    <td><?= htmlspecialchars($p['umur']) ?> tahun</td>
                                                                    <td><?= htmlspecialchars($p['jk']) ?></td>
                                                                    <td class="company-column"><?= htmlspecialchars($p['perusahaan'] ?? '-') ?></td>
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
                                        <div class="card shadow mb-4">
                                            <div class="card-header py-3">
                                                <h6 class="m-0 font-weight-bold text-primary">
                                                    <i class="fas fa-clipboard-list mr-1"></i> Form Screening SRQ-29
                                                </h6>
                                            </div>
                                            <div class="card-body">
                                                <div class="form-row mb-4">
                                                    <div class="col-md-3 mb-3">
                                                        <label>No. Rekam Medis</label>
                                                        <input type="text" class="form-control" id="selected_no_rkm_medis" readonly>
                                                        <input type="hidden" name="no_rkm_medis" id="no_rkm_medis">
                                                        <input type="hidden" name="selected_registrasi_id" id="selected_registrasi_id">
                                                    </div>
                                                    <div class="col-md-3 mb-3">
                                                        <label>Nama Pasien</label>
                                                        <input type="text" class="form-control" id="nama_pasien" name="nama_pasien" readonly>
                                                    </div>
                                                    <div class="col-md-2 mb-3">
                                                        <label>Umur</label>
                                                        <input type="text" class="form-control" id="umur" name="umur" readonly>
                                                    </div>
                                                    <div class="col-md-2 mb-3">
                                                        <label>Jenis Kelamin</label>
                                                        <input type="text" class="form-control" id="jenis_kelamin" name="jenis_kelamin" readonly>
                                                    </div>
                                                    <div class="col-md-2 mb-3">
                                                        <label>Tanggal Screening</label>
                                                        <input type="date" name="tanggal_screening" class="form-control" value="<?= date('Y-m-d') ?>" required>
                                                    </div>
                                                </div>

                                                <div class="form-row mb-4">
                                                    <div class="col-md-6 mb-3">
                                                        <label>Dokter Pemeriksa</label>
                                                        <select name="dokter_pemeriksa" class="form-control" required>
                                                            <option value="">-- Pilih Dokter --</option>
                                                            <?php foreach ($dokter_list as $dokter): ?>
                                                            <option value="<?= htmlspecialchars($dokter['nik']) ?>">
                                                                <?= htmlspecialchars($dokter['nama']) ?> (<?= htmlspecialchars($dokter['sip']) ?>)
                                                            </option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </div>
                                                    <div class="col-md-6 mb-3">
                                                        <label>Perusahaan</label>
                                                        <input type="text" class="form-control" id="perusahaan" readonly>
                                                    </div>
                                                </div>

                                                <div class="alert alert-info">
                                                    <h6><i class="fas fa-info-circle mr-2"></i>Petunjuk Pengisian</h6>
                                                    <p class="mb-0">Jawablah setiap pertanyaan dengan memilih <strong>Ya</strong> atau <strong>Tidak</strong> berdasarkan kondisi Pasien dalam 30 hari terakhir.</p>
                                                </div>

                                                <div class="questions-container">
                                                    <?php foreach ($questions as $i => $question): ?>
                                                        <div class="question-container">
                                                            <div class="question-group">
                                                                <div class="question-text">
                                                                    <strong>SRQ<?= $i+1 ?></strong> — <?= htmlspecialchars($question) ?>
                                                                </div>
                                                                <div class="d-flex align-items-center">
                                                                    <div class="radio-group">
                                                                        <label>
                                                                            <input type="radio" name="q<?= $i+1 ?>" value="Y" required 
                                                                                   onchange="updateQuestionScore(<?= $i+1 ?>, this.value)"> Ya
                                                                        </label>
                                                                        <label>
                                                                            <input type="radio" name="q<?= $i+1 ?>" value="T" required 
                                                                                   onchange="updateQuestionScore(<?= $i+1 ?>, this.value)" checked> Tidak
                                                                        </label>
                                                                    </div>
                                                                    <div class="question-score" id="score-<?= $i+1 ?>">0</div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    <?php endforeach; ?>
                                                </div>

                                                <!-- Display Total Score -->
                                                <div class="score-display">
                                                    Total Skor: <span id="totalScore">0</span> / 29
                                                    <div id="scoreInterpretation" class="mt-2"></div>
                                                </div>

                                                <!-- Keterangan/Kesimpulan Section -->
                                                <div class="keterangan-section">
                                                    <h6 class="font-weight-bold text-info mb-3">
                                                        <i class="fas fa-sticky-note mr-2"></i>Keterangan / Kesimpulan
                                                    </h6>
                                                    <div class="form-group">
                                                        <textarea name="keterangan" class="form-control" rows="4" placeholder="Masukkan keterangan atau kesimpulan dari hasil screening SRQ-29..."></textarea>
                                                    </div>
                                                </div>

                                                <div class="d-flex justify-content-between mt-4">
                                                    <button type="submit" name="submit_hasil" class="btn btn-primary">
                                                        <i class="fas fa-save mr-1"></i> Simpan Hasil Screening
                                                    </button>
                                                    <button type="reset" class="btn btn-outline-secondary" onclick="resetForm()">
                                                        <i class="fas fa-undo mr-1"></i> Reset Form
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                    </form>
                                </div>

                                <!-- Hasil Screening Tab -->
                                <div class="tab-pane fade" id="hasil" role="tabpanel">
                                    <div class="card shadow mb-4">
                                        <div class="card-header py-3 d-flex justify-content-between align-items-center">
                                            <h6 class="m-0 font-weight-bold text-primary">Data Hasil Screening SRQ-29</h6>
                                            <div>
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
                                                            <th>Tgl. Screening</th>
                                                            <th>No. RM</th>
                                                            <th>Nama Pasien</th>
                                                            <th>Umur</th>
                                                            <th>JK</th>
                                                            <th>Perusahaan</th>
                                                            <th>Dokter Pemeriksa</th>
                                                            <th>Skor</th>
                                                            <th>Interpretasi</th>
                                                            <th>Status PDF</th>
                                                            <th>Aksi</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <?php foreach ($hasil_srq29 as $i => $row): 
                                                            $score = $row['total_score'] ?? 0;
                                                            $interpretasi = $row['interpretasi'] ?? 'Risiko Rendah';
                                                            $badge_class = $interpretasi === 'Risiko Tinggi' ? 'danger' : ($interpretasi === 'Risiko Sedang' ? 'warning' : 'success');
                                                        ?>
                                                        <tr>
                                                            <td class="text-center"><?= $i+1 ?></td>
                                                            <td><?= date('d-m-Y', strtotime($row['tanggal_screening'])) ?></td>
                                                            <td><?= htmlspecialchars($row['no_rkm_medis']) ?></td>
                                                            <td><?= htmlspecialchars($row['nm_pasien']) ?></td>
                                                            <td><?= htmlspecialchars($row['umur'] ?? $row['umur_pasien']) ?> tahun</td>
                                                            <td><?= htmlspecialchars($row['jenis_kelamin'] ?? $row['jk_pasien']) ?></td>
                                                            <td class="company-column"><?= htmlspecialchars($row['perusahaan'] ?? '-') ?></td>
                                                            <td><?= htmlspecialchars($row['nama_dokter'] ?? '-') ?></td>
                                                            <td class="text-center">
                                                                <span class="badge badge-primary score-badge"><?= $score ?></span>
                                                            </td>
                                                            <td>
                                                                <span class="badge badge-<?= $badge_class ?>"><?= $interpretasi ?></span>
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
                                                            <td class="text-center action-buttons">
                                                                <button class="btn btn-sm btn-info btn-detail" data-id="<?= $row['id'] ?>">
                                                                    <i class="fas fa-eye"></i>
                                                                </button>
                                                                <button class="btn btn-sm btn-warning btn-edit" data-id="<?= $row['id'] ?>">
                                                                    <i class="fas fa-edit"></i>
                                                                </button>
                                                                <a href="?delete_id=<?= $row['id'] ?>" 
                                                                   class="btn btn-sm btn-danger" 
                                                                   onclick="return confirm('Yakin hapus data <?= htmlspecialchars($row['nm_pasien']) ?>?')">
                                                                    <i class="fas fa-trash"></i>
                                                                </a>
                                                                <a href="cetak_srq29.php?registrasi_mcu_id=<?= $row['registrasi_mcu_id'] ?>" target="_blank" class="btn btn-sm btn-success">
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
                                                                <a href="../uploads/srq29_pdf/<?= $row['file_pdf'] ?>" target="_blank" class="btn btn-sm btn-info" title="Lihat PDF">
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
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

        </div>
        <!-- /.container-fluid -->

        <?php include 'footer.php'; ?>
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
                    <input type="hidden" name="srq29_id" id="upload_srq29_id">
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

<?php
// Tutup koneksi database
$koneksi->close();
?>

<!-- Custom CSS -->
<style>
.company-column { 
    max-width: 150px; 
    white-space: nowrap; 
    overflow: hidden; 
    text-overflow: ellipsis; 
}
.question-group {
    background-color: #f8f9fa;
    border-radius: 5px;
    padding: 15px;
    margin-bottom: 15px;
    border-left: 4px solid #007bff;
    display: flex;
    justify-content: space-between;
    align-items: center;
}
.question-text {
    font-weight: 500;
    color: #2c3e50;
    flex: 1;
}
.radio-group {
    display: flex;
    gap: 20px;
    margin-right: 15px;
}
.radio-group label {
    font-weight: normal;
    cursor: pointer;
}
.score-badge {
    font-size: 1.1rem;
    padding: 0.5em 0.8em;
}
.action-buttons .btn {
    margin-right: 5px;
}
.action-buttons .btn:last-child {
    margin-right: 0;
}
.score-display {
    font-size: 1.2rem;
    font-weight: bold;
    color: #007bff;
    padding: 10px;
    background-color: #f8f9fa;
    border-radius: 5px;
    text-align: center;
    margin-top: 10px;
}
.selected-row {
    background-color: #e3f2fd !important;
}
.question-score {
    background-color: #007bff;
    color: white;
    border-radius: 50%;
    width: 30px;
    height: 30px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: bold;
    margin-left: 10px;
}
.question-score.active {
    background-color: #28a745;
}
.question-container {
    margin-bottom: 15px;
}
.btn-primary {
    background-color: #007bff;
    border-color: #007bff;
}
.btn-warning {
    background-color: #ffc107;
    border-color: #ffc107;
    color: #212529;
}
.btn-success {
    background-color: #28a745;
    border-color: #28a745;
}
.btn-danger {
    background-color: #dc3545;
    border-color: #dc3545;
}
.badge-success {
    background-color: #28a745;
}
.badge-warning {
    background-color: #ffc107;
    color: #212529;
}
.badge-danger {
    background-color: #dc3545;
}
.keterangan-section {
    margin-top: 20px;
    padding: 15px;
    background-color: #f8f9fa;
    border-radius: 5px;
    border-left: 4px solid #17a2b8;
}
.table-hover tbody tr:hover {
    background-color: rgba(78, 115, 223, 0.05);
}
</style>

<!-- Custom JavaScript -->
<script>
function updateQuestionScore(questionNumber, value) {
    const scoreElement = document.getElementById(`score-${questionNumber}`);
    if (value === 'Y') {
        scoreElement.textContent = '1';
        scoreElement.classList.add('active');
    } else {
        scoreElement.textContent = '0';
        scoreElement.classList.remove('active');
    }
    calculateScore();
}

function calculateScore() {
    let totalScore = 0;
    
    for (let i = 1; i <= 29; i++) {
        const selectedValue = document.querySelector(`input[name="q${i}"]:checked`);
        if (selectedValue && selectedValue.value === 'Y') {
            totalScore++;
        }
    }
    
    const totalScoreElement = document.getElementById('totalScore');
    const interpretationElement = document.getElementById('scoreInterpretation');
    
    totalScoreElement.textContent = totalScore;
    
    // Update interpretation
    let interpretation = '';
    let interpretationClass = '';
    
    if (totalScore >= 6) {
        interpretation = '<span class="badge badge-danger">RISIKO TINGGI</span> - Perlu evaluasi lebih lanjut';
        interpretationClass = 'text-danger';
    } else if (totalScore >= 3) {
        interpretation = '<span class="badge badge-warning">RISIKO SEDANG</span> - Perlu perhatian';
        interpretationClass = 'text-warning';
    } else {
        interpretation = '<span class="badge badge-success">RISIKO RENDAH</span> - Kondisi baik';
        interpretationClass = 'text-success';
    }
    
    interpretationElement.innerHTML = interpretation;
    interpretationElement.className = interpretationClass;
}

function resetForm() {
    document.getElementById('totalScore').textContent = '0';
    for (let i = 1; i <= 29; i++) {
        const radioButtons = document.querySelectorAll(`input[name="q${i}"]`);
        radioButtons.forEach(radio => {
            if (radio.value === 'T') {
                radio.checked = true;
                updateQuestionScore(i, 'T');
            }
        });
    }
    document.querySelector('textarea[name="keterangan"]').value = '';
    document.getElementById('scoreInterpretation').innerHTML = '';
}

$(document).ready(function() {
    // Initialize DataTable
    $('#dataTable').DataTable({
        "language": {
            "url": "//cdn.datatables.net/plug-ins/1.10.20/i18n/Indonesian.json"
        },
        "order": [[1, "desc"]]
    });

    // Refresh button
    $('#refreshBtn').click(function() {
        location.reload();
    });

    // Auto-fill patient data when selected
    $('input[name="no_rkm_medis"]').change(function() {
        $('tr').removeClass('selected-row');
        $(this).closest('tr').addClass('selected-row');
        
        var selectedRadio = $(this);
        if (selectedRadio.length > 0) {
            var noRkmMedis = selectedRadio.val();
            var namaPasien = selectedRadio.data('nama');
            var umur = selectedRadio.data('umur');
            var jk = selectedRadio.data('jk');
            var perusahaan = selectedRadio.data('perusahaan');
            var registrasiId = selectedRadio.data('registrasi-id');
            
            $('#selected_no_rkm_medis').val(noRkmMedis);
            $('#no_rkm_medis').val(noRkmMedis);
            $('#nama_pasien').val(namaPasien);
            $('#umur').val(umur);
            $('#jenis_kelamin').val(jk);
            $('#perusahaan').val(perusahaan);
            $('#selected_registrasi_id').val(registrasiId);
        }
    });

    // Detail button handler
    $(document).on('click', '.btn-detail', function() {
        var id = $(this).data('id');
        window.open('detail_srq29.php?id=' + id, '_blank');
    });

    // Edit button handler
    $(document).on('click', '.btn-edit', function() {
        var id = $(this).data('id');
        window.open('edit_srq29.php?id=' + id, '_self');
    });

    // =========================================================================
    // UPLOAD PDF FUNCTIONALITY
    // =========================================================================
    
    $(document).on('click', '.btn-upload-pdf', function() {
        var srq29_id = $(this).data('id');
        var nama_pasien = $(this).data('nama');
        
        $('#upload_srq29_id').val(srq29_id);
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
            url: 'srq_29.php',
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    $('#uploadResult').html('<div class="alert alert-success">' + response.message + '</div>');
                    
                    var statusCell = $('#pdf-status-' + response.srq29_id);
                    statusCell.html('<span class="badge badge-success"><i class="fas fa-check-circle mr-1"></i>Sudah Upload</span>');
                    
                    var uploadBtn = $('.btn-upload-pdf[data-id="' + $('#upload_srq29_id').val() + '"]');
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
        var srq29_id = $(this).data('id');
        
        if (confirm('Yakin ingin menghapus file PDF ini?')) {
            $.ajax({
                url: 'srq_29.php',
                type: 'POST',
                data: { delete_pdf: 1, srq29_id: srq29_id },
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        var statusCell = $('#pdf-status-' + srq29_id);
                        statusCell.html('<span class="badge badge-warning"><i class="fas fa-exclamation-triangle mr-1"></i>Belum Upload</span>');
                        
                        var uploadBtn = $('.btn-upload-pdf[data-id="' + srq29_id + '"]');
                        uploadBtn.removeClass('btn-secondary').addClass('btn-primary');
                        uploadBtn.html('<i class="fas fa-file-pdf"></i> Upload');
                        
                        var actionCell = uploadBtn.closest('td');
                        actionCell.find('.btn-info[href*="uploads/srq29_pdf/"], .btn-delete-pdf').remove();
                        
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

    // Initialize score calculation
    calculateScore();
});
</script>
</body>
</html>
