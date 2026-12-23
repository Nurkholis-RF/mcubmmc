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

// INCLUDE FILE HEADER, SIDEBAR DAN NAVBAR
include 'header_dokter.php';
include 'sidebar_dokter.php';
include 'navbar_dokter.php';
include '../conf/koneksi.php';

// Handle delete action
if (isset($_GET['delete_id'])) {
    $delete_id = $_GET['delete_id'];
    
    try {
        $stmt = $koneksi->prepare("DELETE FROM srq29 WHERE id = ?");
        $stmt->bind_param('i', $delete_id);
        
        if ($stmt->execute()) {
            $_SESSION['success_message'] = 'Data screening SRQ 29 berhasil dihapus';
            header("Location: ".$_SERVER['PHP_SELF']);
            exit;
        } else {
            throw new Exception("Error deleting record: " . $stmt->error);
        }
    } catch (Exception $e) {
        $_SESSION['error_message'] = $e->getMessage();
    }
}

// Handle form submission for editing SRQ 29
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_edit'])) {
    $edit_id = $_POST['edit_id'];
    $no_rkm_medis = $koneksi->real_escape_string($_POST['no_rkm_medis'] ?? '');
    $tanggal_screening = $koneksi->real_escape_string($_POST['tanggal_screening'] ?? '');
    $umur = intval($_POST['umur'] ?? 0);
    
    $jenis_kelamin_input = $_POST['jenis_kelamin'] ?? '';
    $jenis_kelamin = 'Lainnya';
    if ($jenis_kelamin_input === 'L' || $jenis_kelamin_input === 'Laki-laki') {
        $jenis_kelamin = 'Laki-laki';
    } elseif ($jenis_kelamin_input === 'P' || $jenis_kelamin_input === 'Perempuan') {
        $jenis_kelamin = 'Perempuan';
    }
    
    $dokter_pemeriksa = $koneksi->real_escape_string($_POST['dokter_pemeriksa'] ?? '');
    $keterangan = $koneksi->real_escape_string($_POST['keterangan'] ?? '');
    
    $answers = [];
    for ($i = 1; $i <= 29; $i++) {
        $answers["q$i"] = $koneksi->real_escape_string($_POST["q$i"] ?? 'T');
    }
    
    $score = 0;
    $yes_answers = [];
    foreach ($answers as $key => $value) {
        if ($value === 'Y') {
            $score++;
            $q_num = str_replace('q', '', $key);
            $yes_answers[] = $q_num;
        }
    }
    
    // HITUNG INTERPRETASI
    if ($score >= 6) {
        $interpretasi = 'Risiko Tinggi';
    } elseif ($score >= 3) {
        $interpretasi = 'Risiko Sedang';
    } else {
        $interpretasi = 'Risiko Rendah';
    }
    
    $yes_list = !empty($yes_answers) ? $koneksi->real_escape_string(implode(',', $yes_answers)) : '';
    
    try {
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
            $_SESSION['success_message'] = 'Hasil screening SRQ 29 berhasil diperbarui';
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

// Handle form submission for SRQ 29 results
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_hasil'])) {
    $no_rkm_medis = $koneksi->real_escape_string($_POST['no_rkm_medis'] ?? '');
    $nama_pasien = $koneksi->real_escape_string($_POST['nama_pasien'] ?? '');
    $tanggal_screening = $koneksi->real_escape_string($_POST['tanggal_screening'] ?? date('Y-m-d'));
    $umur = intval($_POST['umur'] ?? 0);
    
    $jenis_kelamin_input = $_POST['jenis_kelamin'] ?? '';
    $jenis_kelamin = 'Lainnya';
    if ($jenis_kelamin_input === 'L' || $jenis_kelamin_input === 'Laki-laki') {
        $jenis_kelamin = 'Laki-laki';
    } elseif ($jenis_kelamin_input === 'P' || $jenis_kelamin_input === 'Perempuan') {
        $jenis_kelamin = 'Perempuan';
    }
    
    $dokter_pemeriksa = $koneksi->real_escape_string($_POST['dokter_pemeriksa'] ?? '');
    $keterangan = $koneksi->real_escape_string($_POST['keterangan'] ?? '');
    
    $answers = [];
    for ($i = 1; $i <= 29; $i++) {
        $answers["q$i"] = $koneksi->real_escape_string($_POST["q$i"] ?? 'T');
    }
    
    $score = 0;
    $yes_answers = [];
    foreach ($answers as $key => $value) {
        if ($value === 'Y') {
            $score++;
            $q_num = str_replace('q', '', $key);
            $yes_answers[] = $q_num;
        }
    }
    
    // HITUNG INTERPRETASI
    if ($score >= 6) {
        $interpretasi = 'Risiko Tinggi';
    } elseif ($score >= 3) {
        $interpretasi = 'Risiko Sedang';
    } else {
        $interpretasi = 'Risiko Rendah';
    }
    
    $yes_list = !empty($yes_answers) ? $koneksi->real_escape_string(implode(',', $yes_answers)) : '';
    
    try {
        $registrasi_mcu_id = 0;
        
        if (isset($_POST['selected_registrasi_id']) && !empty($_POST['selected_registrasi_id'])) {
            $registrasi_mcu_id = intval($_POST['selected_registrasi_id']);
        } else {
            $res = $koneksi->query("SELECT id FROM registrasi_mcu WHERE no_rkm_medis = '$no_rkm_medis' ORDER BY tanggal DESC LIMIT 1");
            if ($res && $res->num_rows > 0) {
                $row = $res->fetch_assoc();
                $registrasi_mcu_id = $row['id'];
            }
        }
        
        $query = "INSERT INTO srq29 
            (no_rkm_medis, registrasi_mcu_id, tanggal_screening, 
             umur, jenis_kelamin, dokter_pemeriksa,
             q1, q2, q3, q4, q5, q6, q7, q8, q9, q10,
             q11, q12, q13, q14, q15, q16, q17, q18, q19, q20,
             q21, q22, q23, q24, q25, q26, q27, q28, q29,
             total_score, interpretasi, yes_list, keterangan) 
            VALUES (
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
            $_SESSION['success_message'] = 'Hasil screening SRQ 29 berhasil disimpan';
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

// Get all SRQ 29 results for display
$hasil_srq29 = [];
try {
    $result = $koneksi->query("SELECT s.*, p.nm_pasien, p.no_ktp, p.umur as umur_pasien, p.jk as jk_pasien,
                              IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan,
                              d.nama as nama_dokter
                              FROM srq29 s
                              JOIN pasien p ON s.no_rkm_medis = p.no_rkm_medis
                              JOIN registrasi_mcu rm ON s.registrasi_mcu_id = rm.id
                              LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
                              LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
                              ORDER BY s.id DESC");
    if ($result) {
        $hasil_srq29 = $result->fetch_all(MYSQLI_ASSOC);
    }
} catch (Exception $e) {
    $notif .= '<div class="alert alert-danger">Error fetching results: ' . $e->getMessage() . '</div>';
}

// PERBAIKAN QUERY: Get patients who need SRQ 29 screening (hanya dengan tindakan_id 42)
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
            -- Cek di paket detail untuk tindakan_id 42
            r.paket_id IN (
                SELECT DISTINCT pd.paket_id 
                FROM paket_detail pd 
                WHERE pd.tindakan_id = 42
            )
            OR 
            -- Cek di tindakan_ids (CSV) untuk tindakan_id 42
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

// Parameter filter untuk tabel hasil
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

// Tutup koneksi
$koneksi->close();
?>

<!-- Begin Page Content -->
<div class="container-fluid">
    <!-- Page Heading -->
    <h1 class="h3 mb-4 text-gray-800"><i class="fas fa-clipboard-list mr-2"></i>Screening SRQ-29</h1>
    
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
                <a href="srq_29.php" class="btn btn-secondary ml-2"><i class="fas fa-times mr-1"></i> Reset</a>
            </form>
        </div>
    </div>

    <ul class="nav nav-tabs mb-4" id="myTab" role="tablist">
        <li class="nav-item">
            <a class="nav-link <?= !isset($_SESSION['show_results_tab']) ? 'active' : '' ?>" id="input-tab" data-toggle="tab" href="#input" role="tab">
                <i class="fas fa-edit mr-1"></i> Form Screening
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= isset($_SESSION['show_results_tab']) ? 'active' : '' ?>" id="hasil-tab" data-toggle="tab" href="#hasil" role="tab">
                <i class="fas fa-list mr-1"></i> Hasil Screening
            </a>
        </li>
    </ul>

    <div class="tab-content" id="myTabContent">
        <div class="tab-pane fade <?= !isset($_SESSION['show_results_tab']) ? 'show active' : '' ?>" id="input" role="tabpanel">
            <form method="post" id="srqForm">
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
                                Tidak ada pasien yang membutuhkan screening SRQ-29
                            </div>
                        <?php else: ?>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle mr-2"></i>
                                Ditemukan <strong><?= count($pasien_list) ?> pasien</strong> dengan permintaan screening SRQ-29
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
                            <i class="fas fa-clipboard-list mr-1"></i> Form Screening SRQ-29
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
                            <div class="col-md-2 mb-3">
                                <label>Tanggal Screening</label>
                                <input type="date" name="tanggal_screening" class="form-control" value="<?= date('Y-m-d') ?>" required>
                            </div>
                        </div>

                        <div class="form-row">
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
                            <div class="questions-header">
                                <span><i class="fas fa-question-circle mr-2"></i>Form Screening SRQ-29</span>
                                <span class="scale-info">Skala: Ya/Tidak</span>
                            </div>
                            <div class="questions-list">
                                <?php foreach ($questions as $i => $question): ?>
                                    <div class="question-row">
                                        <div class="question-text">
                                            <span class="question-number"><?= $i+1 ?></span>
                                            <?= htmlspecialchars($question) ?>
                                        </div>
                                        <div class="radio-options">
                                            <div class="radio-option">
                                                <input type="radio" name="q<?= $i+1 ?>" value="Y" required 
                                                       id="q<?= $i+1 ?>_Y" onchange="updateQuestionScore(<?= $i+1 ?>, this.value)">
                                                <label for="q<?= $i+1 ?>_Y">Ya</label>
                                            </div>
                                            <div class="radio-option">
                                                <input type="radio" name="q<?= $i+1 ?>" value="T" required 
                                                       id="q<?= $i+1 ?>_T" onchange="updateQuestionScore(<?= $i+1 ?>, this.value)" checked>
                                                <label for="q<?= $i+1 ?>_T">Tidak</label>
                                            </div>
                                        </div>
                                        <div class="question-score" id="score-<?= $i+1 ?>">0</div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Preview Section -->
                        <div class="preview-section">
                            <h5><i class="fas fa-chart-bar mr-2"></i>Preview Nilai</h5>
                            <div class="score-display">
                                Total Skor: <span id="totalScore">0</span> / 29
                                <div id="interpretasi" class="mt-2">
                                    <span class="badge badge-success">Risiko Rendah</span>
                                </div>
                            </div>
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

        <div class="tab-pane fade <?= isset($_SESSION['show_results_tab']) ? 'show active' : '' ?>" id="hasil" role="tabpanel">
            <div class="card shadow mb-4">
                <div class="card-header py-3 d-flex justify-content-between align-items-center">
                    <h6 class="m-0 font-weight-bold text-primary">Data Hasil Screening SRQ-29</h6>
                    <div>
                        <a href="srq_29.php" class="btn btn-sm btn-primary">
                            <i class="fas fa-plus mr-1"></i> Screening Baru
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
                                    <th>Tgl. Screening</th>
                                    <th>No. RM</th>
                                    <th>Nama Pasien</th>
                                    <th>Umur</th>
                                    <th>JK</th>
                                    <th>Perusahaan</th>
                                    <th>Dokter Pemeriksa</th>
                                    <th>Skor</th>
                                    <th>Interpretasi</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($hasil_srq29 as $i => $row): 
                                    $score = $row['total_score'] ?? 0;
                                    $interpretasi = $row['interpretasi'] ?? '';
                                    // Tetap hitung badge class berdasarkan skor untuk konsistensi
                                    $badge_class = $score >= 6 ? 'danger' : ($score >= 3 ? 'warning' : 'success');
                                ?>
                                <tr>
                                    <td><?= $i+1 ?></td>
                                    <td><?= date('d-m-Y', strtotime($row['tanggal_screening'])) ?></td>
                                    <td><?= htmlspecialchars($row['no_rkm_medis']) ?></td>
                                    <td><?= htmlspecialchars($row['nm_pasien']) ?></td>
                                    <td><?= htmlspecialchars($row['umur_pasien'] ?? $row['umur']) ?> tahun</td>
                                    <td><?= htmlspecialchars($row['jk_pasien'] ?? $row['jenis_kelamin']) ?></td>
                                    <td class="company-column"><?= htmlspecialchars($row['perusahaan'] ?? '-') ?></td>
                                    <td><?= htmlspecialchars($row['nama_dokter'] ?? '-') ?></td>
                                    <td class="text-center">
                                        <span class="badge badge-<?= $badge_class ?> score-badge"><?= $score ?></span>
                                    </td>
                                    <td>
                                        <?php if (!empty($interpretasi)): ?>
                                            <?php 
                                            // Tentukan badge berdasarkan interpretasi dari database
                                            $interpretasi_badge_class = 'success';
                                            if ($interpretasi === 'Risiko Tinggi') $interpretasi_badge_class = 'danger';
                                            elseif ($interpretasi === 'Risiko Sedang') $interpretasi_badge_class = 'warning';
                                            ?>
                                            <span class="badge badge-<?= $interpretasi_badge_class ?>"><?= htmlspecialchars($interpretasi) ?></span>
                                        <?php else: ?>
                                            <span class="badge badge-<?= $badge_class ?>">
                                                <?= $score >= 6 ? 'Risiko Tinggi' : ($score >= 3 ? 'Risiko Sedang' : 'Risiko Rendah') ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center action-buttons">
                                        <button class="btn btn-sm btn-info btn-detail" data-id="<?= $row['id'] ?>" title="Lihat Detail">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                        <button class="btn btn-sm btn-warning btn-edit" data-id="<?= $row['id'] ?>" title="Edit Data">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <button class="btn btn-sm btn-danger btn-delete" data-id="<?= $row['id'] ?>" data-nama="<?= htmlspecialchars($row['nm_pasien']) ?>" title="Hapus Data">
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
<!-- /.container-fluid -->

<?php require_once 'footer_dokter.php'; ?>

<!-- Detail Modal -->
<div class="modal fade" id="detailModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Detail Screening SRQ-29</h5>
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
                <h5 class="modal-title">Edit Hasil Screening SRQ-29</h5>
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
                <p>Apakah Anda yakin ingin menghapus hasil screening SRQ-29 untuk pasien <span id="deletePatientName" class="font-weight-bold"></span>?</p>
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
        gap: 15px;
        align-items: center;
        margin-right: 15px;
    }
    .radio-option {
        display: flex;
        flex-direction: column;
        align-items: center;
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
    .question-score {
        background-color: #4e73df;
        color: white;
        border-radius: 50%;
        width: 30px;
        height: 30px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: bold;
    }
    .question-score.active {
        background-color: #28a745;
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
    .score-display {
        font-size: 1.2rem;
        font-weight: bold;
        color: white;
        padding: 15px;
        background: rgba(255,255,255,0.1);
        border-radius: 8px;
        text-align: center;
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
    .keterangan-section {
        margin-top: 20px;
        padding: 15px;
        background-color: #f8f9fa;
        border-radius: 5px;
        border-left: 4px solid #17a2b8;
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
            calculateScore();
        }
    });

    // Fungsi untuk memperbarui skor per pertanyaan
    window.updateQuestionScore = function(questionNumber, value) {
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

    // Fungsi untuk menghitung skor otomatis
    function calculateScore() {
        let totalScore = 0;
        
        // Hitung semua jawaban "Ya"
        for (let i = 1; i <= 29; i++) {
            const selectedValue = document.querySelector(`input[name="q${i}"]:checked`);
            if (selectedValue && selectedValue.value === 'Y') {
                totalScore++;
            }
        }
        
        // Update tampilan skor
        document.getElementById('totalScore').textContent = totalScore;
        
        // Update interpretasi
        const interpretasiElement = document.getElementById('interpretasi');
        let interpretasi = '';
        let badgeClass = '';
        
        if (totalScore >= 6) {
            interpretasi = 'Risiko Tinggi';
            badgeClass = 'badge-danger';
        } else if (totalScore >= 3) {
            interpretasi = 'Risiko Sedang';
            badgeClass = 'badge-warning';
        } else {
            interpretasi = 'Risiko Rendah';
            badgeClass = 'badge-success';
        }
        
        interpretasiElement.innerHTML = `<span class="badge ${badgeClass}">${interpretasi}</span>`;
    }

    // Fungsi reset form
    function resetForm() {
        // Reset semua radio button ke "Tidak"
        for (let i = 1; i <= 29; i++) {
            const radioButtons = document.querySelectorAll(`input[name="q${i}"]`);
            radioButtons.forEach(radio => {
                if (radio.value === 'T') {
                    radio.checked = true;
                    updateQuestionScore(i, 'T');
                }
            });
        }
        
        // Reset textarea keterangan
        document.querySelector('textarea[name="keterangan"]').value = '';
        
        // Update preview setelah reset
        calculateScore();
    }

    // Detail button handler
    $(document).on('click', '.btn-detail', function() {
        var id = $(this).data('id');
        $('#detailModal').modal('show');
        
        $.ajax({
            url: 'detail_srq29.php',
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
            url: 'edit_srq29.php',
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

    // Initialize score calculation
    calculateScore();
});
</script>
