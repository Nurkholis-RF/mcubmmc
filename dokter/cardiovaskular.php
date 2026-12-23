<?php
// =============================================================================
// BAGIAN 1: LOGIKA PHP (PROSESING DATA) - DIPINDAHKAN KE PALING ATAS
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

// Handle delete action
if (isset($_GET['delete_id'])) {
    $delete_id = $_GET['delete_id'];
    
    try {
        $stmt = $koneksi->prepare("DELETE FROM cardiovascular_scores WHERE id = ?");
        $stmt->bind_param('i', $delete_id);
        
        if ($stmt->execute()) {
            $_SESSION['success_message'] = 'Data skoring kardiovaskular berhasil dihapus';
            header("Location: ".$_SERVER['PHP_SELF']);
            exit;
        } else {
            throw new Exception("Error deleting record: " . $stmt->error);
        }
    } catch (Exception $e) {
        $_SESSION['error_message'] = $e->getMessage();
        // Alihkan ke halaman yang sama dengan pesan error
        header("Location: ".$_SERVER['PHP_SELF']);
        exit;
    }
}

// Handle form submission for editing (LOGIKA SAMA PERSIS SEPERTI ADMIN)
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_edit'])) {
    $edit_id = $_POST['edit_id'];
    $no_rkm_medis = $koneksi->real_escape_string($_POST['no_rkm_medis'] ?? '');
    $tanggal_pemeriksaan = $koneksi->real_escape_string($_POST['tanggal_pemeriksaan'] ?? '');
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
    $keterangan = $koneksi->real_escape_string($_POST['keterangan'] ?? '');
    
    // JCS Parameters
    $jcs_gender = intval($_POST['jcs_gender'] ?? 0);
    $jcs_umur = intval($_POST['jcs_umur'] ?? 0);
    $jcs_tekanan_darah = intval($_POST['jcs_tekanan_darah'] ?? 0);
    $jcs_imt = intval($_POST['jcs_imt'] ?? 0);
    $jcs_merokok = intval($_POST['jcs_merokok'] ?? 0);
    $jcs_dm = intval($_POST['jcs_dm'] ?? 0);
    $jcs_aktivitas = intval($_POST['jcs_aktivitas'] ?? 0);
    
    // FRS Parameters
    $frs_umur = intval($_POST['frs_umur'] ?? 0);
    $frs_kolesterol = intval($_POST['frs_kolesterol'] ?? 0);
    $frs_hdl = intval($_POST['frs_hdl'] ?? 0);
    $frs_td = intval($_POST['frs_td'] ?? 0);
    $frs_dm = intval($_POST['frs_dm'] ?? 0);
    $frs_smoking = intval($_POST['frs_smoking'] ?? 0);
    
    // Calculate scores
    $total_jcs = $jcs_gender + $jcs_umur + $jcs_tekanan_darah + $jcs_imt + $jcs_merokok + $jcs_dm + $jcs_aktivitas;
    $total_frs = $frs_umur + $frs_kolesterol + $frs_hdl + $frs_td + $frs_dm + $frs_smoking;
    
    // Interpretasi JCS
    if ($total_jcs <= 1) {
        $kategori_jcs = "Risiko Rendah (-7 s/d 1)";
    } elseif ($total_jcs >= 2 && $total_jcs <= 4) {
        $kategori_jcs = "Risiko Sedang (2 s/d 4)";
    } elseif ($total_jcs >= 5) {
        $kategori_jcs = "Risiko Tinggi (≥5)";
    }
    
    // Interpretasi FRS
    if ($total_frs < 10) {
        $kategori_frs = "Risiko Rendah (<10%)";
    } elseif ($total_frs >= 10 && $total_frs <= 19) {
        $kategori_frs = "Risiko Sedang (10-19%)";
    } else {
        $kategori_frs = "Risiko Tinggi (≥20%)";
    }
    
    try {
        // LOGIKA SAMA PERSIS SEPERTI ADMIN: Gunakan query string
        $query = "UPDATE cardiovascular_scores SET 
            no_rkm_medis = '$no_rkm_medis', 
            tanggal_pemeriksaan = '$tanggal_pemeriksaan', 
            umur = $umur,
            jenis_kelamin = '$jenis_kelamin',
            dokter_pemeriksa = '$dokter_pemeriksa',
            jcs_gender = $jcs_gender,
            jcs_umur = $jcs_umur,
            jcs_tekanan_darah = $jcs_tekanan_darah,
            jcs_imt = $jcs_imt,
            jcs_merokok = $jcs_merokok,
            jcs_dm = $jcs_dm,
            jcs_aktivitas = $jcs_aktivitas,
            total_jcs = $total_jcs,
            kategori_jcs = '$kategori_jcs',
            frs_umur = $frs_umur,
            frs_kolesterol = $frs_kolesterol,
            frs_hdl = $frs_hdl,
            frs_td = $frs_td,
            frs_dm = $frs_dm,
            frs_smoking = $frs_smoking,
            total_frs = $total_frs,
            kategori_frs = '$kategori_frs',
            keterangan = '$keterangan',
            updated_at = NOW()
        WHERE id = $edit_id";
        
        if ($koneksi->query($query)) {
            $_SESSION['success_message'] = 'Hasil skoring kardiovaskular berhasil diperbarui';
            $_SESSION['show_results_tab'] = true;
            header("Location: ".$_SERVER['PHP_SELF']);
            exit;
        } else {
            throw new Exception("Error updating result: " . $koneksi->error);
        }
    } catch (Exception $e) {
        $_SESSION['error_message'] = $e->getMessage();
        // Alihkan ke halaman yang sama dengan pesan error
        header("Location: ".$_SERVER['PHP_SELF']);
        exit;
    }
}

// Handle form submission for new results (LOGIKA SAMA PERSIS SEPERTI ADMIN)
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_hasil'])) {
    $no_rkm_medis = $koneksi->real_escape_string($_POST['no_rkm_medis'] ?? '');
    $nama_pasien = $koneksi->real_escape_string($_POST['nama_pasien'] ?? '');
    $tanggal_pemeriksaan = $koneksi->real_escape_string($_POST['tanggal_pemeriksaan'] ?? date('Y-m-d'));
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
    $keterangan = $koneksi->real_escape_string($_POST['keterangan'] ?? '');
    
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
    
    // JCS Parameters
    $jcs_gender = intval($_POST['jcs_gender'] ?? 0);
    $jcs_umur = intval($_POST['jcs_umur'] ?? 0);
    $jcs_tekanan_darah = intval($_POST['jcs_tekanan_darah'] ?? 0);
    $jcs_imt = intval($_POST['jcs_imt'] ?? 0);
    $jcs_merokok = intval($_POST['jcs_merokok'] ?? 0);
    $jcs_dm = intval($_POST['jcs_dm'] ?? 0);
    $jcs_aktivitas = intval($_POST['jcs_aktivitas'] ?? 0);
    
    // FRS Parameters
    $frs_umur = intval($_POST['frs_umur'] ?? 0);
    $frs_kolesterol = intval($_POST['frs_kolesterol'] ?? 0);
    $frs_hdl = intval($_POST['frs_hdl'] ?? 0);
    $frs_td = intval($_POST['frs_td'] ?? 0);
    $frs_dm = intval($_POST['frs_dm'] ?? 0);
    $frs_smoking = intval($_POST['frs_smoking'] ?? 0);
    
    // Calculate scores
    $total_jcs = $jcs_gender + $jcs_umur + $jcs_tekanan_darah + $jcs_imt + $jcs_merokok + $jcs_dm + $jcs_aktivitas;
    $total_frs = $frs_umur + $frs_kolesterol + $frs_hdl + $frs_td + $frs_dm + $frs_smoking;
    
    // Interpretasi JCS
    if ($total_jcs <= 1) {
        $kategori_jcs = "Risiko Rendah (-7 s/d 1)";
    } elseif ($total_jcs >= 2 && $total_jcs <= 4) {
        $kategori_jcs = "Risiko Sedang (2 s/d 4)";
    } elseif ($total_jcs >= 5) {
        $kategori_jcs = "Risiko Tinggi (≥5)";
    }
    
    // Interpretasi FRS
    if ($total_frs < 10) {
        $kategori_frs = "Risiko Rendah (<10%)";
    } elseif ($total_frs >= 10 && $total_frs <= 19) {
        $kategori_frs = "Risiko Sedang (10-19%)";
    } else {
        $kategori_frs = "Risiko Tinggi (≥20%)";
    }
    
    try {
        // LOGIKA SAMA PERSIS SEPERTI ADMIN: Gunakan query string
        $query = "INSERT INTO cardiovascular_scores 
            (no_rkm_medis, registrasi_mcu_id, nama_pasien, tanggal_pemeriksaan, 
             umur, jenis_kelamin, dokter_pemeriksa,
             jcs_gender, jcs_umur, jcs_tekanan_darah, jcs_imt, jcs_merokok, jcs_dm, jcs_aktivitas,
             total_jcs, kategori_jcs,
             frs_umur, frs_kolesterol, frs_hdl, frs_td, frs_dm, frs_smoking,
             total_frs, kategori_frs,
             keterangan) 
            VALUES (
            '$no_rkm_medis', 
            $registrasi_mcu_id,
            '$nama_pasien',
            '$tanggal_pemeriksaan',
            $umur,
            '$jenis_kelamin',
            '$dokter_pemeriksa',
            $jcs_gender, $jcs_umur, $jcs_tekanan_darah, $jcs_imt, $jcs_merokok, $jcs_dm, $jcs_aktivitas,
            $total_jcs, '$kategori_jcs',
            $frs_umur, $frs_kolesterol, $frs_hdl, $frs_td, $frs_dm, $frs_smoking,
            $total_frs, '$kategori_frs',
            '$keterangan'
            )";
        
        if ($koneksi->query($query)) {
            $_SESSION['success_message'] = 'Hasil skoring kardiovaskular berhasil disimpan';
            $_SESSION['show_results_tab'] = true;
            header("Location: ".$_SERVER['PHP_SELF']);
            exit;
        } else {
            throw new Exception("Error saving result: " . $koneksi->error);
        }
    } catch (Exception $e) {
        $_SESSION['error_message'] = $e->getMessage();
        // Alihkan ke halaman yang sama dengan pesan error
        header("Location: ".$_SERVER['PHP_SELF']);
        exit;
    }
}

// =============================================================================
// BAGIAN 2: AMBIL DATA UNTUK DITAMPILKAN
// =============================================================================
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

// Get all cardiovascular scores for display
 $hasil_cardiovascular = [];
try {
    $result = $koneksi->query("SELECT c.*, p.nm_pasien, p.no_ktp, p.umur as umur_pasien, p.jk as jk_pasien,
                              IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan,
                              d.nama as nama_dokter
                              FROM cardiovascular_scores c
                              JOIN pasien p ON c.no_rkm_medis = p.no_rkm_medis
                              JOIN registrasi_mcu rm ON c.registrasi_mcu_id = rm.id
                              LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
                              LEFT JOIN dokter d ON c.dokter_pemeriksa = d.nik
                              ORDER BY c.tanggal_pemeriksaan DESC");
    if ($result) {
        $hasil_cardiovascular = $result->fetch_all(MYSQLI_ASSOC);
    }
} catch (Exception $e) {
    $notif .= '<div class="alert alert-danger">Error fetching results: ' . $e->getMessage() . '</div>';
}

// PERBAIKAN QUERY: Get patients who need cardiovascular screening (hanya dengan tindakan_id 43)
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
            -- Cek di paket detail untuk tindakan_id 43
            r.paket_id IN (
                SELECT DISTINCT pd.paket_id 
                FROM paket_detail pd 
                WHERE pd.tindakan_id = 43
            )
            OR 
            -- Cek di tindakan_ids (CSV) untuk tindakan_id 43
            (r.tindakan_ids IS NOT NULL AND FIND_IN_SET('43', r.tindakan_ids) > 0)
        )
        AND NOT EXISTS (
            SELECT 1 FROM cardiovascular_scores c 
            WHERE c.no_rkm_medis = r.no_rkm_medis 
            AND c.registrasi_mcu_id = r.id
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

// Tutup koneksi
 $koneksi->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>JAKARTA CARDIOVASCULAR SCORE (JCS) & FRAMINGHAM RISK SCORE</title>
    <link href="../assets/sb-admin-2/vendor/fontawesome-free/css/all.min.css" rel="stylesheet">
    <link href="../assets/sb-admin-2/css/sb-admin-2.min.css" rel="stylesheet">
    <link href="../assets/sb-admin-2/vendor/datatables/dataTables.bootstrap4.min.css" rel="stylesheet">
    <style>
        .table-responsive { overflow-x: auto; }
        .company-column { max-width: 150px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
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
        .card-header {
            background-color: #f8f9fa;
            border-bottom: 1px solid #e3e6f0;
        }
        .nav-tabs .nav-link.active {
            font-weight: 600;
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
        .scoring-section {
            background-color: #f8f9fa;
            border-radius: 5px;
            padding: 15px;
            margin-bottom: 20px;
            border-left: 4px solid #007bff;
        }
        .scoring-section h5 {
            color: #2c3e50;
            margin-bottom: 15px;
        }
        .form-group label {
            font-weight: 500;
        }
        .score-result {
            background-color: #e9f7ef;
            border: 1px solid #28a745;
            border-radius: 5px;
            padding: 15px;
            margin-top: 20px;
        }
        .score-result h6 {
            color: #155724;
            margin-bottom: 10px;
        }
    </style>
</head>
<body id="page-top">
    <div id="wrapper">
        <?php include 'sidebar_dokter.php'; ?>
        <div id="content-wrapper" class="d-flex flex-column">
            <div id="content">
                <?php include 'navbar_dokter.php'; ?>
                <div class="container-fluid">
                    <h1 class="h3 mb-4 text-gray-800">JAKARTA CARDIOVASCULAR SCORE (JCS) & FRAMINGHAM RISK SCORE</h1>
                    <?= $notif ?>

                    <ul class="nav nav-tabs mb-4" id="myTab" role="tablist">
                        <li class="nav-item">
                            <a class="nav-link <?= !isset($_SESSION['show_results_tab']) ? 'active' : '' ?>" id="input-tab" data-toggle="tab" href="#input" role="tab">
                                <i class="fas fa-edit mr-1"></i> Form Skoring
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= isset($_SESSION['show_results_tab']) ? 'active' : '' ?>" id="hasil-tab" data-toggle="tab" href="#hasil" role="tab">
                                <i class="fas fa-list mr-1"></i> Hasil Skoring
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

                            <form method="post" id="cardiovascularForm">
                                <div class="card shadow mb-4">
                                    <div class="card-header py-3">
                                        <h6 class="m-0 font-weight-bold text-primary">
                                            <i class="fas fa-user mr-1"></i> Pilih Pasien
                                        </h6>
                                    </div>
                                    <div class="card-body">
                                        <?php if (empty($pasien_list)): ?>
                                            <div class="alert alert-success">Tidak ada pasien yang membutuhkan skoring kardiovaskular</div>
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
                                            <i class="fas fa-clipboard-list mr-1"></i> Form Skoring Kardiovaskular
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
                                                <input type="text" class="form-control" id="umur" name="umur" readonly style="background-color: #e9ecef;">
                                            </div>
                                            <div class="col-md-2 mb-3">
                                                <label>Jenis Kelamin</label>
                                                <input type="text" class="form-control" id="jenis_kelamin" name="jenis_kelamin" readonly style="background-color: #e9ecef;">
                                            </div>
                                            <div class="col-md-2 mb-3">
                                                <label>Tanggal Pemeriksaan</label>
                                                <input type="date" name="tanggal_pemeriksaan" class="form-control" value="<?= date('Y-m-d') ?>" required>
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

                                        <!-- JAKARTA CARDIOVASCULAR SCORE (JCS) Section -->
                                        <div class="scoring-section">
                                            <h5 class="font-weight-bold text-primary">
                                                <i class="fas fa-heartbeat mr-2"></i>JAKARTA CARDIOVASCULAR SCORE (JCS)
                                            </h5>
                                            
                                            <div class="form-row">
                                                <div class="col-md-6 mb-3">
                                                    <label>Jenis Kelamin</label>
                                                    <div>
                                                        <div class="form-check form-check-inline">
                                                            <input class="form-check-input" type="radio" name="jcs_gender" id="jcs_gender_p" value="0" required>
                                                            <label class="form-check-label" for="jcs_gender_p">Perempuan (0)</label>
                                                        </div>
                                                        <div class="form-check form-check-inline">
                                                            <input class="form-check-input" type="radio" name="jcs_gender" id="jcs_gender_l" value="1" required>
                                                            <label class="form-check-label" for="jcs_gender_l">Laki-laki (1)</label>
                                                        </div>
                                                    </div>
                                                </div>
                                                
                                                <div class="col-md-6 mb-3">
                                                    <label>Umur</label>
                                                    <select name="jcs_umur" class="form-control" required>
                                                        <option value="">-- Pilih Rentang Umur --</option>
                                                        <option value="-4">25-34 (-4)</option>
                                                        <option value="-3">35-39 (-3)</option>
                                                        <option value="-2">40-44 (-2)</option>
                                                        <option value="0">45-49 (0)</option>
                                                        <option value="1">50-54 (1)</option>
                                                        <option value="2">55-60 (2)</option>
                                                        <option value="3">60-64 (3)</option>
                                                    </select>
                                                </div>
                                            </div>
                                            
                                            <div class="form-row">
                                                <div class="col-md-6 mb-3">
                                                    <label>Tekanan Darah</label>
                                                    <select name="jcs_tekanan_darah" class="form-control" required>
                                                        <option value="">-- Pilih Tekanan Darah --</option>
                                                        <option value="0">&lt;130/84 (0)</option>
                                                        <option value="1">130-139/85-89 (1)</option>
                                                        <option value="2">140-159/90-99 (2)</option>
                                                        <option value="3">170-179/100-109 (3)</option>
                                                        <option value="4">≥180/ ≥110 (4)</option>
                                                    </select>
                                                </div>
                                                
                                                <div class="col-md-6 mb-3">
                                                    <label>Indeks Massa Tubuh</label>
                                                    <select name="jcs_imt" class="form-control" required>
                                                        <option value="">-- Pilih IMT --</option>
                                                        <option value="0">13.79 - 25.99 (0)</option>
                                                        <option value="1">26 - 29.99 (1)</option>
                                                        <option value="2">30 - 35.58 (2)</option>
                                                    </select>
                                                </div>
                                            </div>
                                            
                                            <div class="form-row">
                                                <div class="col-md-6 mb-3">
                                                    <label>Kebiasaan Merokok</label>
                                                    <div>
                                                        <div class="form-check">
                                                            <input class="form-check-input" type="radio" name="jcs_merokok" id="jcs_merokok_tidak" value="0" required>
                                                            <label class="form-check-label" for="jcs_merokok_tidak">Tidak pernah (0)</label>
                                                        </div>
                                                        <div class="form-check">
                                                            <input class="form-check-input" type="radio" name="jcs_merokok" id="jcs_merokok_mantan" value="3" required>
                                                            <label class="form-check-label" for="jcs_merokok_mantan">Mantan perokok (3)</label>
                                                        </div>
                                                        <div class="form-check">
                                                            <input class="form-check-input" type="radio" name="jcs_merokok" id="jcs_merokok_perokok" value="4" required>
                                                            <label class="form-check-label" for="jcs_merokok_perokok">Perokok (4)</label>
                                                        </div>
                                                    </div>
                                                </div>
                                                
                                                <div class="col-md-6 mb-3">
                                                    <label>Diabetes Mellitus</label>
                                                    <div>
                                                        <div class="form-check">
                                                            <input class="form-check-input" type="radio" name="jcs_dm" id="jcs_dm_tidak" value="0" required>
                                                            <label class="form-check-label" for="jcs_dm_tidak">Tidak (0)</label>
                                                        </div>
                                                        <div class="form-check">
                                                            <input class="form-check-input" type="radio" name="jcs_dm" id="jcs_dm_ya" value="2" required>
                                                            <label class="form-check-label" for="jcs_dm_ya">Ya (2)</label>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            
                                            <div class="form-row">
                                                <div class="col-md-6 mb-3">
                                                    <label>Aktivitas Fisik Mingguan</label>
                                                    <select name="jcs_aktivitas" class="form-control" required>
                                                        <option value="">-- Pilih Aktivitas Fisik --</option>
                                                        <option value="2">Tidak ada (2)</option>
                                                        <option value="1">Rendah (1x/minggu) (1)</option>
                                                        <option value="0">Sedang (2x/minggu) (0)</option>
                                                        <option value="-3">Berat (3x/minggu) (-3)</option>
                                                    </select>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- FRAMINGHAM RISK SCORE (FRS) Section -->
                                        <div class="scoring-section">
                                            <h5 class="font-weight-bold text-primary">
                                                <i class="fas fa-chart-line mr-2"></i>FRAMINGHAM RISK SCORE (FRS)
                                            </h5>
                                            
                                            <div class="form-row">
                                                <div class="col-md-6 mb-3">
                                                    <label>Umur</label>
                                                    <select name="frs_umur" class="form-control" required>
                                                        <option value="">-- Pilih Rentang Umur --</option>
                                                        <option value="-1">Laki &lt;35 (-1)</option>
                                                        <option value="0">Laki 35-39 (0)</option>
                                                        <option value="1">Laki 40-44 (1)</option>
                                                        <option value="2">Laki 45-49 (2)</option>
                                                        <option value="3">Laki 50-54 (3)</option>
                                                        <option value="4">Laki 55-60 (4)</option>
                                                        <option value="5">Laki 60-64 (5)</option>
                                                        <option value="6">Laki 65-69 (6)</option>
                                                        <option value="7">Laki 70-74 (7)</option>
                                                        <option value="-9">Wanita &lt;35 (-9)</option>
                                                        <option value="-4">Wanita 35-39 (-4)</option>
                                                        <option value="0">Wanita 40-44 (0)</option>
                                                        <option value="3">Wanita 45-49 (3)</option>
                                                        <option value="6">Wanita 50-54 (6)</option>
                                                        <option value="7">Wanita 55-60 (7)</option>
                                                        <option value="8">Wanita 60-64 (8)</option>
                                                        <option value="8">Wanita 65-69 (8)</option>
                                                        <option value="8">Wanita 70-74 (8)</option>
                                                    </select>
                                                </div>
                                                
                                                <div class="col-md-6 mb-3">
                                                    <label>Kolesterol Total (mg/dl)</label>
                                                    <select name="frs_kolesterol" class="form-control" required>
                                                        <option value="">-- Pilih Kolesterol Total --</option>
                                                        <option value="-3">&lt;160 (-3)</option>
                                                        <option value="0">160-199 (0)</option>
                                                        <option value="1">200-239 (1)</option>
                                                        <option value="2">240-279 (2)</option>
                                                        <option value="3">≥280 (3)</option>
                                                    </select>
                                                </div>
                                            </div>
                                            
                                            <div class="form-row">
                                                <div class="col-md-6 mb-3">
                                                    <label>HDL-Chol (mg/dl)</label>
                                                    <select name="frs_hdl" class="form-control" required>
                                                        <option value="">-- Pilih HDL --</option>
                                                        <option value="-2">≥60 (-2)</option>
                                                        <option value="0">50-59 (0)</option>
                                                        <option value="1">45-49 (1)</option>
                                                        <option value="2">35-44 (2)</option>
                                                        <option value="5">&lt;35 (5)</option>
                                                    </select>
                                                </div>
                                                
                                                <div class="col-md-6 mb-3">
                                                    <label>Tekanan Darah Sistolik</label>
                                                    <select name="frs_td" class="form-control" required>
                                                        <option value="">-- Pilih TD Sistolik --</option>
                                                        <option value="0">&lt;120 (0)</option>
                                                        <option value="0">120-129 (0)</option>
                                                        <option value="1">130-139 (1)</option>
                                                        <option value="2">140-159 (2)</option>
                                                        <option value="3">≥160 (3)</option>
                                                    </select>
                                                </div>
                                            </div>
                                            
                                            <div class="form-row">
                                                <div class="col-md-6 mb-3">
                                                    <label>Diabetes Mellitus</label>
                                                    <div>
                                                        <div class="form-check">
                                                            <input class="form-check-input" type="radio" name="frs_dm" id="frs_dm_tidak" value="0" required>
                                                            <label class="form-check-label" for="frs_dm_tidak">Tidak (0)</label>
                                                        </div>
                                                        <div class="form-check">
                                                            <input class="form-check-input" type="radio" name="frs_dm" id="frs_dm_laki" value="2" required>
                                                            <label class="form-check-label" for="frs_dm_laki">Ya (2 laki-laki)</label>
                                                        </div>
                                                        <div class="form-check">
                                                            <input class="form-check-input" type="radio" name="frs_dm" id="frs_dm_wanita" value="4" required>
                                                            <label class="form-check-label" for="frs_dm_wanita">Ya (4 wanita)</label>
                                                        </div>
                                                    </div>
                                                </div>
                                                
                                                <div class="col-md-6 mb-3">
                                                    <label>Merokok</label>
                                                    <div>
                                                        <div class="form-check">
                                                            <input class="form-check-input" type="radio" name="frs_smoking" id="frs_smoking_tidak" value="0" required>
                                                            <label class="form-check-label" for="frs_smoking_tidak">Tidak (0)</label>
                                                        </div>
                                                        <div class="form-check">
                                                            <input class="form-check-input" type="radio" name="frs_smoking" id="frs_smoking_ya" value="2" required>
                                                            <label class="form-check-label" for="frs_smoking_ya">Ya (2)</label>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Score Results -->
                                        <div class="score-result">
                                            <h6 class="font-weight-bold">Hasil Skoring</h6>
                                            <div class="row">
                                                <div class="col-md-6">
                                                    <div class="form-group">
                                                        <label>Total Skor JCS:</label>
                                                        <input type="text" class="form-control" id="total_jcs" name="total_jcs" readonly>
                                                    </div>
                                                    <div class="form-group">
                                                        <label>Kategori Risiko JCS:</label>
                                                        <input type="text" class="form-control" id="kategori_jcs" name="kategori_jcs" readonly>
                                                    </div>
                                                </div>
                                                <div class="col-md-6">
                                                    <div class="form-group">
                                                        <label>Total Skor FRS:</label>
                                                        <input type="text" class="form-control" id="total_frs" name="total_frs" readonly>
                                                    </div>
                                                    <div class="form-group">
                                                        <label>Kategori Risiko FRS:</label>
                                                        <input type="text" class="form-control" id="kategori_frs" name="kategori_frs" readonly>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Keterangan/Kesimpulan Section -->
                                        <div class="keterangan-section">
                                            <h6 class="font-weight-bold text-info mb-3">
                                                <i class="fas fa-sticky-note mr-2"></i>Keterangan / Kesimpulan
                                            </h6>
                                            <div class="form-group">
                                                <textarea name="keterangan" class="form-control" rows="4" placeholder="Masukkan keterangan atau kesimpulan dari hasil skoring kardiovaskular..."></textarea>
                                                <small class="form-text text-muted">Keterangan ini akan disimpan ke database dan dapat dilihat kembali.</small>
                                            </div>
                                        </div>

                                        <div class="d-flex justify-content-between mt-4">
                                            <button type="submit" name="submit_hasil" class="btn btn-primary">
                                                <i class="fas fa-save mr-1"></i> Simpan Hasil Skoring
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
                                    <h6 class="m-0 font-weight-bold text-primary">Data Hasil Skoring Kardiovaskular</h6>
                                    <div>
                                        <a href="cardiovaskular.php" class="btn btn-sm btn-primary">
                                            <i class="fas fa-plus mr-1"></i> Skoring Baru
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
                                                    <th>Tgl. Pemeriksaan</th>
                                                    <th>No. RM</th>
                                                    <th>Nama Pasien</th>
                                                    <th>Umur</th>
                                                    <th>JK</th>
                                                    <th>Perusahaan</th>
                                                    <th>Dokter Pemeriksa</th>
                                                    <th>Skor JCS</th>
                                                    <th>Risiko JCS</th>
                                                    <th>Skor FRS</th>
                                                    <th>Risiko FRS</th>
                                                    <th>Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($hasil_cardiovascular as $i => $row): 
                                                    $score_jcs = $row['total_jcs'] ?? 0;
                                                    $score_frs = $row['total_frs'] ?? 0;
                                                    
                                                    $badge_class_jcs = $score_jcs >= 5 ? 'danger' : ($score_jcs >= 2 ? 'warning' : 'success');
                                                    $badge_class_frs = $score_frs >= 20 ? 'danger' : ($score_frs >= 10 ? 'warning' : 'success');
                                                ?>
                                                <tr>
                                                    <td><?= $i+1 ?></td>
                                                    <td><?= date('d-m-Y', strtotime($row['tanggal_pemeriksaan'])) ?></td>
                                                    <td><?= htmlspecialchars($row['no_rkm_medis']) ?></td>
                                                    <td><?= htmlspecialchars($row['nm_pasien']) ?></td>
                                                    <td><?= htmlspecialchars($row['umur'] ?? $row['umur_pasien']) ?> tahun</td>
                                                    <td><?= htmlspecialchars($row['jenis_kelamin'] ?? $row['jk_pasien']) ?></td>
                                                    <td class="company-column"><?= htmlspecialchars($row['perusahaan'] ?? '-') ?></td>
                                                    <td><?= htmlspecialchars($row['nama_dokter'] ?? '-') ?></td>
                                                    <td class="text-center">
                                                        <span class="badge badge-<?= $badge_class_jcs ?> score-badge"><?= $score_jcs ?></span>
                                                    </td>
                                                    <td>
                                                        <span class="badge badge-<?= $badge_class_jcs ?>"><?= htmlspecialchars($row['kategori_jcs'] ?? '-') ?></span>
                                                    </td>
                                                    <td class="text-center">
                                                        <span class="badge badge-<?= $badge_class_frs ?> score-badge"><?= $score_frs ?></span>
                                                    </td>
                                                    <td>
                                                        <span class="badge badge-<?= $badge_class_frs ?>"><?= htmlspecialchars($row['kategori_frs'] ?? '-') ?></span>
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
                                                        <a href="cetak_cardiovascular.php?registrasi_mcu_id=<?= $row['registrasi_mcu_id'] ?>" target="_blank" class="btn btn-sm btn-success">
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
            </div>
            <?php include 'footer_dokter.php'; ?>
        </div>
    </div>

    <!-- Detail Modal -->
    <div class="modal fade" id="detailModal" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Detail Skoring Kardiovaskular</h5>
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
                    <h5 class="modal-title">Edit Hasil Skoring Kardiovaskular</h5>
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
                    <p>Apakah Anda yakin ingin menghapus hasil skoring kardiovaskular untuk pasien <span id="deletePatientName" class="font-weight-bold"></span>?</p>
                    <p class="text-danger">Tindakan ini tidak dapat dibatalkan!</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button>
                    <a id="deleteConfirmBtn" href="#" class="btn btn-danger">Hapus</a>
                </div>
            </div>
        </div>
    </div>

    <script src="../assets/sb-admin-2/vendor/jquery/jquery.min.js"></script>
    <script src="../assets/sb-admin-2/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/sb-admin-2/js/sb-admin-2.min.js"></script>
    <script src="../assets/sb-admin-2/vendor/datatables/jquery.dataTables.min.js"></script>
    <script src="../assets/sb-admin-2/vendor/datatables/dataTables.bootstrap4.min.js"></script>
    
    <script>
    // Fungsi untuk menghitung skor otomatis
    function calculateScores() {
        // Hitung JCS
        let total_jcs = 0;
        const jcs_fields = ['jcs_gender', 'jcs_umur', 'jcs_tekanan_darah', 'jcs_imt', 'jcs_merokok', 'jcs_dm', 'jcs_aktivitas'];
        
        jcs_fields.forEach(field => {
            const element = document.querySelector(`[name="${field}"]:checked`) || document.querySelector(`select[name="${field}"]`);
            if (element && element.value) {
                total_jcs += parseInt(element.value);
            }
        });
        
        // Hitung FRS
        let total_frs = 0;
        const frs_fields = ['frs_umur', 'frs_kolesterol', 'frs_hdl', 'frs_td', 'frs_dm', 'frs_smoking'];
        
        frs_fields.forEach(field => {
            const element = document.querySelector(`[name="${field}"]:checked`) || document.querySelector(`select[name="${field}"]`);
            if (element && element.value) {
                total_frs += parseInt(element.value);
            }
        });
        
        // Update tampilan skor JCS
        document.getElementById('total_jcs').value = total_jcs;
        let kategori_jcs = "";
        if (total_jcs <= 1) {
            kategori_jcs = "Risiko Rendah (-7 s/d 1)";
        } else if (total_jcs >= 2 && total_jcs <= 4) {
            kategori_jcs = "Risiko Sedang (2 s/d 4)";
        } else if (total_jcs >= 5) {
            kategori_jcs = "Risiko Tinggi (≥5)";
        }
        document.getElementById('kategori_jcs').value = kategori_jcs;
        
        // Update tampilan skor FRS
        document.getElementById('total_frs').value = total_frs;
        let kategori_frs = "";
        if (total_frs < 10) {
            kategori_frs = "Risiko Rendah (<10%)";
        } else if (total_frs >= 10 && total_frs <= 19) {
            kategori_frs = "Risiko Sedang (10-19%)";
        } else {
            kategori_frs = "Risiko Tinggi (≥20%)";
        }
        document.getElementById('kategori_frs').value = kategori_frs;
    }

    // Fungsi reset form
    function resetForm() {
        document.getElementById('total_jcs').value = '';
        document.getElementById('kategori_jcs').value = '';
        document.getElementById('total_frs').value = '';
        document.getElementById('kategori_frs').value = '';
        document.querySelector('textarea[name="keterangan"]').value = '';
    }

    $(document).ready(function() {
        // Initialize DataTable
        $('#dataTable').DataTable({
            "language": {
                "url": "//cdn.datatables.net/plug-ins/1.10.20/i18n/Indonesian.json"
            }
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
            
            var selectedRadio = $(this);
            if (selectedRadio.length > 0) {
                var noRkmMedis = selectedRadio.val();
                var namaPasien = selectedRadio.data('nama');
                var umur = selectedRadio.data('umur');
                var jk = selectedRadio.data('jk');
                var perusahaan = selectedRadio.data('perusahaan');
                var registrasiId = selectedRadio.data('registrasi-id');
                
                console.log('Data pasien:', {noRkmMedis, namaPasien, umur, jk, perusahaan, registrasiId});
                
                $('#selected_no_rkm_medis').val(noRkmMedis);
                $('#no_rkm_medis').val(noRkmMedis);
                $('#nama_pasien').val(namaPasien);
                $('#umur').val(umur);
                $('#jenis_kelamin').val(jk);
                $('#perusahaan').val(perusahaan);
                $('#selected_registrasi_id').val(registrasiId);
            }
        });

        // Calculate scores when form inputs change
        $('input, select').on('change', function() {
            calculateScores();
        });

        // Detail button handler
        $(document).on('click', '.btn-detail', function() {
            var id = $(this).data('id');
            $('#detailModal').modal('show');
            
            $.ajax({
                url: 'detail_cardiovascular.php',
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
                url: 'edit_cardiovascular.php',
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
</body>
</html>
