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
        $stmt = $koneksi->prepare("DELETE FROM sdsk WHERE id = ?");
        $stmt->bind_param('i', $delete_id);
        
        if ($stmt->execute()) {
            $_SESSION['success_message'] = 'Data survei diagnosis stres kerja berhasil dihapus';
            header("Location: ".$_SERVER['PHP_SELF']);
            exit;
        } else {
            throw new Exception("Error deleting record: " . $stmt->error);
        }
    } catch (Exception $e) {
        $_SESSION['error_message'] = $e->getMessage();
    }
}

// Handle form submission for editing SDSK
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_edit'])) {
    $edit_id = $_POST['edit_id'];
    $no_rkm_medis = $koneksi->real_escape_string($_POST['no_rkm_medis'] ?? '');
    $tanggal_survei = $koneksi->real_escape_string($_POST['tanggal_survei'] ?? '');
    $umur = intval($_POST['umur'] ?? 0);
    
    // Fix jenis_kelamin values
    $jenis_kelamin_input = $_POST['jenis_kelamin'] ?? '';
    $jenis_kelamin = 'Lainnya'; // default
    if ($jenis_kelamin_input === 'L' || $jenis_kelamin_input === 'Laki-laki') {
        $jenis_kelamin = 'Laki-laki';
    } elseif ($jenis_kelamin_input === 'P' || $jenis_kelamin_input === 'Perempuan') {
        $jenis_kelamin = 'Perempuan';
    }
    
    $dokter_pemeriksa = $koneksi->real_escape_string($_POST['dokter_pemeriksa'] ?? '');
    
    // Collect answers for all 30 questions
    $answers = [];
    for ($i = 1; $i <= 30; $i++) {
        $answers["q$i"] = intval($_POST["q$i"] ?? 1);
    }
    
    // Calculate scores for each category
    $TP = $answers['q1'] + $answers['q7'] + $answers['q13'] + $answers['q19'] + $answers['q25'];
    $KP = $answers['q2'] + $answers['q8'] + $answers['q14'] + $answers['q20'] + $answers['q26'];
    $BBKuan = $answers['q3'] + $answers['q9'] + $answers['q15'] + $answers['q21'] + $answers['q27'];
    $BBKual = $answers['q4'] + $answers['q10'] + $answers['q16'] + $answers['q22'] + $answers['q28'];
    $PK = $answers['q5'] + $answers['q11'] + $answers['q17'] + $answers['q23'] + $answers['q29'];
    $TJO = $answers['q6'] + $answers['q12'] + $answers['q18'] + $answers['q24'] + $answers['q30'];
    
    $total_score = $TP + $KP + $BBKuan + $BBKual + $PK + $TJO;
    
    // Function to determine category
    function kategori($skor) {
        if ($skor <= 9) return "Ringan";
        elseif ($skor <= 24) return "Sedang";
        else return "Berat";
    }
    
    $kategori_TP = kategori($TP);
    $kategori_KP = kategori($KP);
    $kategori_BBKuan = kategori($BBKuan);
    $kategori_BBKual = kategori($BBKual);
    $kategori_PK = kategori($PK);
    $kategori_TJO = kategori($TJO);
    
    try {
        // Update query sesuai struktur tabel
        $query = "UPDATE sdsk SET 
            no_rkm_medis = '$no_rkm_medis', 
            tanggal_survei = '$tanggal_survei', 
            umur = $umur,
            jenis_kelamin = '$jenis_kelamin',
            dokter_pemeriksa = '$dokter_pemeriksa',
            q1 = {$answers['q1']}, q2 = {$answers['q2']}, q3 = {$answers['q3']}, q4 = {$answers['q4']}, q5 = {$answers['q5']},
            q6 = {$answers['q6']}, q7 = {$answers['q7']}, q8 = {$answers['q8']}, q9 = {$answers['q9']}, q10 = {$answers['q10']},
            q11 = {$answers['q11']}, q12 = {$answers['q12']}, q13 = {$answers['q13']}, q14 = {$answers['q14']}, q15 = {$answers['q15']},
            q16 = {$answers['q16']}, q17 = {$answers['q17']}, q18 = {$answers['q18']}, q19 = {$answers['q19']}, q20 = {$answers['q20']},
            q21 = {$answers['q21']}, q22 = {$answers['q22']}, q23 = {$answers['q23']}, q24 = {$answers['q24']}, q25 = {$answers['q25']},
            q26 = {$answers['q26']}, q27 = {$answers['q27']}, q28 = {$answers['q28']}, q29 = {$answers['q29']}, q30 = {$answers['q30']},
            skor_TP = $TP,
            skor_KP = $KP,
            skor_BBKuan = $BBKuan,
            skor_BBKual = $BBKual,
            skor_PK = $PK,
            skor_TJO = $TJO,
            total_score = $total_score,
            kategori_TP = '$kategori_TP',
            kategori_KP = '$kategori_KP',
            kategori_BBKuan = '$kategori_BBKuan',
            kategori_BBKual = '$kategori_BBKual',
            kategori_PK = '$kategori_PK',
            kategori_TJO = '$kategori_TJO',
            updated_at = NOW()
        WHERE id = $edit_id";
        
        if ($koneksi->query($query)) {
            $_SESSION['success_message'] = 'Hasil survei diagnosis stres kerja berhasil diperbarui';
            $_SESSION['show_results_tab'] = true;
            header("Location: ".$_SERVER['PHP_SELF']);
            exit;
        } else {
            throw new Exception("Error updating result: " . $koneksi->error);
        }
    } catch (Exception $e) {
        $_SESSION['error_message'] = $e->getMessage();
    }
}

// Handle form submission for SDSK results
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_hasil'])) {
    $no_rkm_medis = $koneksi->real_escape_string($_POST['no_rkm_medis'] ?? '');
    $nama_pasien = $koneksi->real_escape_string($_POST['nama_pasien'] ?? '');
    $tanggal_survei = $koneksi->real_escape_string($_POST['tanggal_survei'] ?? date('Y-m-d'));
    $umur = intval($_POST['umur'] ?? 0);
    
    // Fix jenis_kelamin values
    $jenis_kelamin_input = $_POST['jenis_kelamin'] ?? '';
    $jenis_kelamin = 'Lainnya'; // default
    if ($jenis_kelamin_input === 'L' || $jenis_kelamin_input === 'Laki-laki') {
        $jenis_kelamin = 'Laki-laki';
    } elseif ($jenis_kelamin_input === 'P' || $jenis_kelamin_input === 'Perempuan') {
        $jenis_kelamin = 'Perempuan';
    }
    
    $dokter_pemeriksa = $koneksi->real_escape_string($_POST['dokter_pemeriksa'] ?? '');
    
    // Collect answers for all 30 questions
    $answers = [];
    for ($i = 1; $i <= 30; $i++) {
        $answers["q$i"] = intval($_POST["q$i"] ?? 1);
    }
    
    // Calculate scores for each category
    $TP = $answers['q1'] + $answers['q7'] + $answers['q13'] + $answers['q19'] + $answers['q25'];
    $KP = $answers['q2'] + $answers['q8'] + $answers['q14'] + $answers['q20'] + $answers['q26'];
    $BBKuan = $answers['q3'] + $answers['q9'] + $answers['q15'] + $answers['q21'] + $answers['q27'];
    $BBKual = $answers['q4'] + $answers['q10'] + $answers['q16'] + $answers['q22'] + $answers['q28'];
    $PK = $answers['q5'] + $answers['q11'] + $answers['q17'] + $answers['q23'] + $answers['q29'];
    $TJO = $answers['q6'] + $answers['q12'] + $answers['q18'] + $answers['q24'] + $answers['q30'];
    
    $total_score = $TP + $KP + $BBKuan + $BBKual + $PK + $TJO;
    
    // Function to determine category
    function kategori($skor) {
        if ($skor <= 9) return "Ringan";
        elseif ($skor <= 24) return "Sedang";
        else return "Berat";
    }
    
    $kategori_TP = kategori($TP);
    $kategori_KP = kategori($KP);
    $kategori_BBKuan = kategori($BBKuan);
    $kategori_BBKual = kategori($BBKual);
    $kategori_PK = kategori($PK);
    $kategori_TJO = kategori($TJO);
    
    try {
        // PERBAIKAN: Dapatkan registrasi_mcu_id dari form
        $registrasi_mcu_id = 0;
        if (isset($_POST['selected_registrasi_id']) && !empty($_POST['selected_registrasi_id'])) {
            $registrasi_mcu_id = intval($_POST['selected_registrasi_id']);
        } else {
            // Fallback: cari berdasarkan no_rkm_medis
            $res = $koneksi->query("SELECT id FROM registrasi_mcu WHERE no_rkm_medis = '$no_rkm_medis' ORDER BY tanggal DESC LIMIT 1");
            if ($res && $res->num_rows > 0) {
                $row = $res->fetch_assoc();
                $registrasi_mcu_id = $row['id'];
            }
        }
        
        // Insert query sesuai struktur tabel
        $query = "INSERT INTO sdsk 
            (no_rkm_medis, registrasi_mcu_id, nama_pasien, tanggal_survei, 
             umur, jenis_kelamin, dokter_pemeriksa,
             q1, q2, q3, q4, q5, q6, q7, q8, q9, q10,
             q11, q12, q13, q14, q15, q16, q17, q18, q19, q20,
             q21, q22, q23, q24, q25, q26, q27, q28, q29, q30,
             skor_TP, skor_KP, skor_BBKuan, skor_BBKual, skor_PK, skor_TJO,
             total_score, kategori_TP, kategori_KP, kategori_BBKuan, kategori_BBKual, kategori_PK, kategori_TJO) 
            VALUES (
            '$no_rkm_medis', 
            $registrasi_mcu_id,
            '$nama_pasien',
            '$tanggal_survei',
            $umur,
            '$jenis_kelamin',
            '$dokter_pemeriksa',
            {$answers['q1']}, {$answers['q2']}, {$answers['q3']}, {$answers['q4']}, {$answers['q5']},
            {$answers['q6']}, {$answers['q7']}, {$answers['q8']}, {$answers['q9']}, {$answers['q10']},
            {$answers['q11']}, {$answers['q12']}, {$answers['q13']}, {$answers['q14']}, {$answers['q15']},
            {$answers['q16']}, {$answers['q17']}, {$answers['q18']}, {$answers['q19']}, {$answers['q20']},
            {$answers['q21']}, {$answers['q22']}, {$answers['q23']}, {$answers['q24']}, {$answers['q25']},
            {$answers['q26']}, {$answers['q27']}, {$answers['q28']}, {$answers['q29']}, {$answers['q30']},
            $TP, $KP, $BBKuan, $BBKual, $PK, $TJO,
            $total_score,
            '$kategori_TP', '$kategori_KP', '$kategori_BBKuan', '$kategori_BBKual', '$kategori_PK', '$kategori_TJO'
            )";
        
        if ($koneksi->query($query)) {
            $_SESSION['success_message'] = 'Hasil survei diagnosis stres kerja berhasil disimpan';
            $_SESSION['show_results_tab'] = true;
            header("Location: ".$_SERVER['PHP_SELF']);
            exit;
        } else {
            throw new Exception("Error saving result: " . $koneksi->error);
        }
    } catch (Exception $e) {
        $_SESSION['error_message'] = $e->getMessage();
    }
}

// Display success message if exists
if (isset($_SESSION['success_message'])) {
    $notif = '<div class="alert alert-success alert-dismissible fade show" role="alert">'.$_SESSION['success_message'].'<button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button></div>';
    unset($_SESSION['success_message']);
}

// Display error message if exists
if (isset($_SESSION['error_message'])) {
    $notif .= '<div class="alert alert-danger alert-dismissible fade show" role="alert">'.$_SESSION['error_message'].'<button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button></div>';
    unset($_SESSION['error_message']);
}

// Get all SDSK results for display
 $hasil_sdsk = [];
try {
    $result = $koneksi->query("SELECT s.*, p.nm_pasien, p.no_ktp, p.umur as umur_pasien, p.jk as jk_pasien,
                              IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan,
                              d.nama as nama_dokter
                              FROM sdsk s
                              JOIN pasien p ON s.no_rkm_medis = p.no_rkm_medis
                              JOIN registrasi_mcu rm ON s.registrasi_mcu_id = rm.id
                              LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
                              LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
                              ORDER BY s.tanggal_survei DESC");
    if ($result) {
        $hasil_sdsk = $result->fetch_all(MYSQLI_ASSOC);
    }
} catch (Exception $e) {
    $notif .= '<div class="alert alert-danger">Error fetching results: ' . $e->getMessage() . '</div>';
}

// PERBAIKAN QUERY: Get patients who need SDSK screening (hanya dengan tindakan_id 51)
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
            -- Cek di paket detail untuk tindakan_id 51
            r.paket_id IN (
                SELECT DISTINCT pd.paket_id 
                FROM paket_detail pd 
                WHERE pd.tindakan_id = 51
            )
            OR 
            -- Cek di tindakan_ids (CSV) untuk tindakan_id 51
            (r.tindakan_ids IS NOT NULL AND FIND_IN_SET('51', r.tindakan_ids) > 0)
        )
        AND NOT EXISTS (
            SELECT 1 FROM sdsk s 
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
    $notif .= '<div class="alert alert-danger">Error fetching patient data: ' . $e->getMessage() . '</div>';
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
    $notif .= '<div class="alert alert-danger">Error fetching doctor data: ' . $e->getMessage() . '</div>';
}

// Parameter filter
 $tanggal_mulai = $_GET['tanggal_mulai'] ?? date('Y-m-d', strtotime('-1 week'));
 $tanggal_selesai = $_GET['tanggal_selesai'] ?? date('Y-m-d');
 $perusahaan_filter = $_GET['perusahaan'] ?? '';
 $nama_filter = $_GET['nama'] ?? '';

// Daftar pertanyaan SDSK
 $questions = [
    1 => "Tujuan tugas-tugas dan pekerjaan saya tidak jelas",
    2 => "Saya mengerjakan tugas/proyek yang tidak perlu",
    3 => "Saya harus membawa pulang pekerjaan agar bisa selesai tepat waktu",
    4 => "Tuntukan mengenai mutu pekerjaan terhadap saya keterlaluan",
    5 => "Saya bertanggung jawab membimbing/membantu bawahan menyelesaikan masalahnya",
    6 => "Saya bertanggung jawab atas banyak proyek bersamaan",
    7 => "Saya terjepit di tengah-tengah antara atasan dan bawahan saya",
    8 => "Saya tidak jelas kepada siapa harus melapor dan/atau siapa yang melapor ke saya",
    9 => "Saya menghabiskan waktu terlalu banyak untuk pertemuan tidak penting",
    10 => "Tugas yang diberikan terlalu sulit/kompleks",
    11 => "Kalau saya ingin naik pangkat, saya harus pindah ke satuan kerja lain",
    12 => "Saya bertanggung jawab membimbing/membantu bawahan menyelesaikan masalahnya",
    13 => "Saya terjepit di tengah-tengah antara atasan dan bawahan saya",
    14 => "Jalur perintah formal tidak dipatuhi",
    15 => "Saya bertanggung jawab atas banyak proyek bersamaan",
    16 => "Tugas-tugas makin hari makin kompleks",
    17 => "Saya merugikan kemajuan karir saya dengan menetapkan di organisasi ini",
    18 => "Saya membuat keputusan yang mempengaruhi keselamatan orang lain",
    19 => "Saya tidak sepenuhnya mengerti apa yang diharapkan dari saya",
    20 => "Saya melakukan pekerjaan yang diterima oleh satu orang tapi tidak oleh orang lain",
    21 => "Saya mempunyai pekerjaan lebih banyak daripada yang biasanya bisa dikerjakan sehari",
    22 => "Organisasi mengharapkan saya melebihi kemampuan karir saya dengan menetapkan di organisasi ini",
    23 => "Saya hanya punya sedikit kesempatan untuk berkembang dan belajar hal baru",
    24 => "Tanggung jawab perintah formal tidak dipatuhi",
    25 => "Saya bertanggung jawab atas banyak proyek bersamaan",
    26 => "Saya menerima permintaan yang saling bertentangan dari satu orang/lebih",
    27 => "Saya merasa permintaan yang saling bertentangan dari satu orang/lebih",
    28 => "Saya kurang terlatih/berpengalaman untuk melaksanakan tugas dengan baik",
    29 => "Saya bertanggung jawab atas masa depan (karir) orang lain",
    30 => "Saya bertanggung jawab atas masa depan (karir) orang lain",
];

// Tutup koneksi
 $koneksi->close();
?>

<!-- Begin Page Content -->
<div class="container-fluid">
    <!-- Page Heading -->
    <h1 class="h3 mb-4 text-gray-800"><i class="fas fa-clipboard-list mr-2"></i>Survei Diagnosis Stres Kerja</h1>
    
    <?= $notif ?>

    <div class="card shadow mb-4 main-filter-card">
        <div class="card-body">
            <form id="mainFilterForm" method="GET" class="form-inline">
                <div class="form-group mr-3">
                    <label for="tanggal_mulai" class="mr-2 font-weight-bold">Dari:</label>
                    <input type="date" name="tanggal_mulai" class="form-control" value="<?= htmlspecialchars($tanggal_mulai) ?>">
                </div>
                <div class="form-group mr-3">
                    <label for="tanggal_selesai" class="mr-2 font-weight-bold">Sampai:</label>
                    <input type="date" name="tanggal_selesai" class="form-control" value="<?= htmlspecialchars($tanggal_selesai) ?>">
                </div>
                <div class="form-group mr-3">
                    <label for="perusahaan" class="mr-2 font-weight-bold">Perusahaan:</label>
                    <input type="text" name="perusahaan" class="form-control" value="<?= htmlspecialchars($perusahaan_filter) ?>">
                </div>
                <div class="form-group mr-3">
                    <label for="nama" class="mr-2 font-weight-bold">Nama:</label>
                    <input type="text" name="nama" class="form-control" value="<?= htmlspecialchars($nama_filter) ?>">
                </div>
                <button type="submit" class="btn btn-primary"><i class="fas fa-filter mr-1"></i> Tampilkan Data</button>
                <a href="survei_stres_kerja.php" class="btn btn-secondary ml-2"><i class="fas fa-times mr-1"></i> Reset</a>
            </form>
        </div>
    </div>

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
            <form method="post" id="sdskForm">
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

                <div class="card shadow mb-4">
                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold text-primary">
                            <i class="fas fa-user mr-1"></i> Pilih Pasien
                        </h6>
                    </div>
                    <div class="card-body">
                        <?php if (empty($pasien_list)): ?>
                            <div class="alert alert-success">
                                <i class="fas fa-check-circle mr-2"></i>
                                Tidak ada pasien yang membutuhkan input survei diagnosis stres kerja
                            </div>
                        <?php else: ?>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle mr-2"></i>
                                Ditemukan <strong><?= count($pasien_list) ?> pasien</strong> dengan permintaan survei diagnosis stres kerja
                            </div>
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
                                        <tr class="patient-selection">
                                            <td class="text-center">
                                                <input type="radio" name="no_rkm_medis" value="<?= $p['no_rkm_medis'] ?>" required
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
                            <i class="fas fa-clipboard-list mr-1"></i> Form Survei Diagnosis Stres Kerja
                        </h6>
                    </div>
                    <div class="card-body">
                        <div class="form-row">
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
                                <input type="text" class="form-control" id="umur" name="umur" readonly style="background-color: #e9ecef;">
                            </div>
                            <div class="col-md-2 mb-3">
                                <label>Jenis Kelamin</label>
                                <input type="text" class="form-control" id="jenis_kelamin" name="jenis_kelamin" readonly style="background-color: #e9ecef;">
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="col-md-6 mb-3">
                                <label>Tanggal Survei</label>
                                <input type="date" name="tanggal_survei" class="form-control" value="<?= date('Y-m-d') ?>" required>
                            </div>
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
                        </div>

<div class="alert alert-info">
    <h6><i class="fas fa-info-circle mr-2"></i>Petunjuk Pengisian</h6>
    <p class="mb-0">Jawablah setiap pertanyaan dengan memilih skor yang sesuai:</p>
    <ul class="mb-0">
        <li><strong>1 (Tidak Pernah)</strong> – Tidak pernah mengalami hal tersebut</li>
        <li><strong>2 (Jarang)</strong> – Jarang mengalami hal tersebut</li>
        <li><strong>3 (Kadang-kadang)</strong> – Kadang mengalami hal tersebut</li>
        <li><strong>4 (Sering)</strong> – Sering mengalami hal tersebut</li>
        <li><strong>5 (Sangat Sering)</strong> – Hampir selalu mengalami hal tersebut</li>
        <li><strong>6 (Hampir Selalu)</strong> – Hampir selalu mengalami hal tersebut</li>
        <li><strong>7 (Selalu)</strong> – Selalu mengalami hal tersebut</li>
    </ul>
</div>


                        <div class="questions-container">
                            <div class="questions-header">
                                <span><i class="fas fa-question-circle mr-2"></i>Form Survei Diagnosis Stres Kerja</span>
                                <span class="scale-info">Skala: 1 (Tidak Pernah) - 7 (Selalu)</span>
                            </div>
                            <div class="questions-list">
                                <?php foreach ($questions as $i => $question): ?>
                                    <div class="question-row">
                                        <div class="question-text">
                                            <span class="question-number"><?= $i ?></span>
                                            <?= htmlspecialchars($question) ?>
                                        </div>
                                        <div class="radio-options">
                                            <?php for ($score = 1; $score <= 7; $score++): ?>
                                                <div class="radio-option">
                                                    <input type="radio" name="q<?= $i ?>" value="<?= $score ?>" required 
                                                           id="q<?= $i ?>_<?= $score ?>" <?= $score == 1 ? 'checked' : '' ?>>
                                                    <label for="q<?= $i ?>_<?= $score ?>"><?= $score ?></label>
                                                </div>
                                            <?php endfor; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Preview Section -->
                        <div class="preview-section">
                            <h5><i class="fas fa-chart-bar mr-2"></i>Preview Nilai</h5>
                            <table class="table table-bordered preview-table">
                                <thead>
                                    <tr>
                                        <th>Kategori Stress</th>
                                        <th>Jumlah</th>
                                        <th>Kesimpulan</th>
                                    </tr>
                                </thead>
                                <tbody id="previewTableBody">
                                    <!-- Data akan diisi oleh JavaScript -->
                                </tbody>
                                <tfoot>
                                    <tr>
                                        <th>Total Skor</th>
                                        <th colspan="2" id="previewTotalScore" class="text-center font-weight-bold">0</th>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>

                        <div class="d-flex justify-content-between mt-4">
                            <button type="submit" name="submit_hasil" class="btn btn-primary">
                                <i class="fas fa-save mr-1"></i> Simpan Hasil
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

        <div class="tab-pane fade <?= isset($_SESSION['show_results_tab']) ? 'show active' : '' ?>" id="hasil" role="tabpanel">
            <div class="card shadow mb-4">
                <div class="card-header py-3 d-flex justify-content-between align-items-center">
                    <h6 class="m-0 font-weight-bold text-primary">Data Hasil Survei Diagnosis Stres Kerja</h6>
                    <div>
                        <a href="survei_stres_kerja.php" class="btn btn-sm btn-primary">
                            <i class="fas fa-plus mr-1"></i> Survei Baru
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
                                    <th>Tgl. Survei</th>
                                    <th>No. RM</th>
                                    <th>Nama Pasien</th>
                                    <th>Umur</th>
                                    <th>JK</th>
                                    <th>Perusahaan</th>
                                    <th>Dokter Pemeriksa</th>
                                    <th>Total Skor</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($hasil_sdsk as $i => $row): 
                                    $total_score = $row['total_score'] ?? 0;
                                ?>
                                <tr>
                                    <td><?= $i+1 ?></td>
                                    <td><?= date('d-m-Y', strtotime($row['tanggal_survei'])) ?></td>
                                    <td><?= htmlspecialchars($row['no_rkm_medis']) ?></td>
                                    <td><?= htmlspecialchars($row['nm_pasien']) ?></td>
                                    <td><?= htmlspecialchars($row['umur_pasien'] ?? $row['umur']) ?> tahun</td>
                                    <td><?= htmlspecialchars($row['jk_pasien'] ?? $row['jk']) ?></td>
                                    <td class="company-column"><?= htmlspecialchars($row['perusahaan'] ?? '-') ?></td>
                                    <td><?= htmlspecialchars($row['nama_dokter'] ?? '-') ?></td>
                                    <td class="text-center">
                                        <span class="badge badge-primary score-badge"><?= $total_score ?></span>
                                    </td>
                                    <td class="text-center action-buttons">
                                        <button class="btn btn-sm btn-info btn-detail" data-id="<?= $row['id'] ?>">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                        <button class="btn btn-sm btn-warning btn-edit" data-id="<?= $row['id'] ?>">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <button class="btn btn-sm btn-danger btn-delete" data-id="<?= $row['id'] ?>" data-nama="<?= htmlspecialchars($row['nm_pasien']) ?>">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                        <a href="cetak_sdsk.php?registrasi_mcu_id=<?= $row['registrasi_mcu_id'] ?>" target="_blank" class="btn btn-sm btn-success">
                                            <i class="fas fa-print"></i>
                                        </a>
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
<!-- /.container-fluid -->

<?php require_once 'footer_dokter.php'; ?>

<!-- Detail Modal -->
<div class="modal fade" id="detailModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Detail Survei Diagnosis Stres Kerja</h5>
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
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Edit Hasil Survei Diagnosis Stres Kerja</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form method="post" id="editForm">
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
                <p>Apakah Anda yakin ingin menghapus hasil survei diagnosis stres kerja untuk pasien <span id="deletePatientName" class="font-weight-bold"></span>?</p>
                <p class="text-danger">Tindakan ini tidak dapat dibatalkan!</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button>
                <a id="deleteConfirmBtn" href="#" class="btn btn-danger">Hapus</a>
            </div>
        </div>
    </div>
</div>

<style>
    .table-responsive { overflow-x: auto; }
    .company-column { max-width: 150px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .question-row {
        display: flex;
        align-items: center;
        padding: 12px 15px;
        border-bottom: 1px solid #e3e6f0;
        transition: background-color 0.2s;
    }
    .question-row:hover {
        background-color: #f8f9fa;
    }
    .question-row:nth-child(odd) {
        background-color: #fdfdfe;
    }
    .question-row:nth-child(even) {
        background-color: #f9fafb;
    }
    .question-text {
        flex: 1;
        font-weight: 500;
        color: #2c3e50;
        margin-right: 20px;
        line-height: 1.5;
    }
    .radio-options {
        display: flex;
        gap: 8px;
        align-items: center;
    }
    .radio-option {
        display: flex;
        flex-direction: column;
        align-items: center;
        min-width: 40px;
    }
    .radio-option input[type="radio"] {
        margin: 0;
    }
    .radio-option label {
        margin: 0;
        font-size: 0.85rem;
        color: #6c757d;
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
    .selected-row {
        background-color: #e3f2fd !important;
    }
    .card-header {
        background-color: #f8f9fa;
        border-bottom: 1px solid #e3e6f0;
    }
    .nav-tabs .nav-link.active {
        font-weight: 600;
    }
    .btn-primary {
        background-color: #4e73df;
        border-color: #4e73df;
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
    .preview-section {
        margin-top: 30px;
        padding: 20px;
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        border-radius: 10px;
        color: white;
        box-shadow: 0 4px 15px rgba(0,0,0,0.1);
    }
    .preview-section h5 {
        color: white;
        margin-bottom: 20px;
        font-weight: 600;
    }
    .preview-table {
        width: 100%;
        margin-top: 10px;
        background: rgba(255,255,255,0.95);
        border-radius: 8px;
        overflow: hidden;
        box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    }
    .preview-table th {
        background-color: #4a5568;
        color: white;
        font-weight: 600;
        padding: 12px 15px;
    }
    .preview-table td {
        padding: 10px 15px;
        border-bottom: 1px solid #e3e6f0;
    }
    .preview-table tbody tr:hover {
        background-color: #f8f9fa;
    }
    .questions-container {
        border: 1px solid #e3e6f0;
        border-radius: 8px;
        overflow: hidden;
        margin-bottom: 20px;
    }
    .questions-header {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
        padding: 15px 20px;
        font-weight: 600;
        display: flex;
        justify-content: space-between;
        align-items: center;
    }
    .scale-info {
        font-size: 0.9rem;
        opacity: 0.9;
    }
    .question-number {
        display: inline-block;
        width: 30px;
        height: 30px;
        background: #4e73df;
        color: white;
        border-radius: 50%;
        text-align: center;
        line-height: 30px;
        margin-right: 10px;
        font-size: 0.9rem;
        font-weight: 600;
    }
    .form-section {
        background: white;
        border-radius: 10px;
        padding: 25px;
        margin-bottom: 25px;
        box-shadow: 0 2px 10px rgba(0,0,0,0.08);
        border: 1px solid #e3e6f0;
    }
    .form-section h6 {
        color: #2c3e50;
        font-weight: 600;
        margin-bottom: 20px;
        padding-bottom: 10px;
        border-bottom: 2px solid #4e73df;
    }
    .main-filter-card {
        background-color: #f8f9fa;
        border-left: 4px solid #4e73df;
        margin-bottom: 25px;
    }
    .main-filter-card .card-body {
        padding: 1.25rem;
    }
</style>

<script src="../assets/sb-admin-2/vendor/datatables/jquery.dataTables.min.js"></script>
<script src="../assets/sb-admin-2/vendor/datatables/dataTables.bootstrap4.min.js"></script>
<script>
 $(document).ready(function() {
    // Initialize DataTable
    $('#dataTable').DataTable({
        "language": {
            "url": "//cdn.datatables.net/plug-ins/1.10.20/i18n/Indonesian.json"
        },
        "pageLength": 25,
        "order": [[ 1, "desc" ]]
    });

    // Refresh button
    $('#refreshBtn').click(function() {
        location.reload();
    });

    // Auto-fill patient data when selected
    $('input[name="no_rkm_medis"]').change(function() {
        // Hapus selected class dari semua baris
        $('tr').removeClass('selected-row');
        
        // Tambahkan selected class ke baris yang dipilih
        $(this).closest('tr').addClass('selected-row');
        
        var selectedRadio = $('input[name="no_rkm_medis"]:checked');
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
            
            // Update preview setelah memilih pasien
            hitungDanTampilkanPreview();
        }
    });

    // Fungsi untuk menghitung dan menampilkan preview
    function hitungDanTampilkanPreview() {
        // Hitung skor untuk setiap kategori
        const TP = parseInt($('input[name="q1"]:checked').val()) + parseInt($('input[name="q7"]:checked').val()) + 
                  parseInt($('input[name="q13"]:checked').val()) + parseInt($('input[name="q19"]:checked').val()) + parseInt($('input[name="q25"]:checked').val());
        
        const KP = parseInt($('input[name="q2"]:checked').val()) + parseInt($('input[name="q8"]:checked').val()) + 
                  parseInt($('input[name="q14"]:checked').val()) + parseInt($('input[name="q20"]:checked').val()) + parseInt($('input[name="q26"]:checked').val());
        
        const BBKuan = parseInt($('input[name="q3"]:checked').val()) + parseInt($('input[name="q9"]:checked').val()) + 
                      parseInt($('input[name="q15"]:checked').val()) + parseInt($('input[name="q21"]:checked').val()) + parseInt($('input[name="q27"]:checked').val());
        
        const BBKual = parseInt($('input[name="q4"]:checked').val()) + parseInt($('input[name="q10"]:checked').val()) + 
                      parseInt($('input[name="q16"]:checked').val()) + parseInt($('input[name="q22"]:checked').val()) + parseInt($('input[name="q28"]:checked').val());
        
        const PK = parseInt($('input[name="q5"]:checked').val()) + parseInt($('input[name="q11"]:checked').val()) + 
                  parseInt($('input[name="q17"]:checked').val()) + parseInt($('input[name="q23"]:checked').val()) + parseInt($('input[name="q29"]:checked').val());
        
        const TJO = parseInt($('input[name="q6"]:checked').val()) + parseInt($('input[name="q12"]:checked').val()) + 
                   parseInt($('input[name="q18"]:checked').val()) + parseInt($('input[name="q24"]:checked').val()) + parseInt($('input[name="q30"]:checked').val());
        
        const totalScore = TP + KP + BBKuan + BBKual + PK + TJO;
        
        // Update tabel preview
        const previewData = [
            { kategori: 'Tekanan Peran (TP)', skor: TP },
            { kategori: 'Konflik Peran (KP)', skor: KP },
            { kategori: 'Beban Berlebihan Kuantitatif (BBKuan)', skor: BBKuan },
            { kategori: 'Beban Berlebihan Kualitatif (BBKual)', skor: BBKual },
            { kategori: 'Pengembangan Karir (PK)', skor: PK },
            { kategori: 'Tanggung Jawab Terhadap Orang Lain (TJO)', skor: TJO }
        ];
        
        let tableBody = '';
        previewData.forEach(item => {
            const kategori = item.kategori.toLowerCase();
            const kesimpulan = `Derajat stress ${kategori}`;
            
            tableBody += `
                <tr>
                    <td>${item.kategori}</td>
                    <td class="text-center font-weight-bold">${item.skor}</td>
                    <td class="text-center">
                        <span class="badge ${kategori === 'ringan' ? 'badge-success' : kategori === 'sedang' ? 'badge-warning' : 'badge-danger'}">
                            ${kesimpulan}
                        </span>
                    </td>
                </tr>
            `;
        });
        
        $('#previewTableBody').html(tableBody);
        $('#previewTotalScore').text(totalScore);
    }

    // Fungsi reset form
    function resetForm() {
        // Reset semua radio button ke nilai 1
        for (let i = 1; i <= 30; i++) {
            const radioButtons = document.querySelectorAll(`input[name="q${i}"]`);
            radioButtons.forEach(radio => {
                if (radio.value === '1') {
                    radio.checked = true;
                }
            });
        }
        
        // Update preview setelah reset
        hitungDanTampilkanPreview();
    }

    // Update preview ketika nilai radio button berubah
    $('input[type="radio"]').change(function() {
        hitungDanTampilkanPreview();
    });

    // Detail button handler
    $(document).on('click', '.btn-detail', function() {
        var id = $(this).data('id');
        $('#detailModal').modal('show');
        
        $.ajax({
            url: 'detail_sdsk.php',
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
            url: 'edit_sdsk.php',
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

    // Delete button handler
    $(document).on('click', '.btn-delete', function() {
        var id = $(this).data('id');
        var nama = $(this).data('nama');
        
        $('#deletePatientName').text(nama);
        $('#deleteConfirmBtn').attr('href', '?delete_id=' + id);
        $('#deleteModal').modal('show');
    });

    // Check if we should show results tab after redirect
    <?php if (isset($_SESSION['show_results_tab'])): ?>
        // Remove the flag
        <?php unset($_SESSION['show_results_tab']); ?>
    <?php endif; ?>
});
</script>
