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

// 2. Proses Form Submission (POST) SEBELUM ada output apapun
 $notif = ''; // Inisialisasi notifikasi
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit'])) {
    include '../conf/koneksi.php'; // Include koneksi hanya saat dibutuhkan

    try {
        // Process all fields from form
        $registrasi_mcu_id = $_POST['registrasi_mcu_id'] ?? '';
        $no_rkm_medis = $_POST['no_rkm_medis'] ?? '';
        $tanggal_periksa = $_POST['tanggal_periksa'] ?? date('Y-m-d');
        
        // Initialize all fields
        $defaultValue = '';
        
        // Medical History - DIPERBAIKI: Tambah riwayat_kebiasaan
        $keluhan_utama = $_POST['keluhan_utama'] ?? $defaultValue;
        $riwayat_penyakit_sekarang = $_POST['riwayat_penyakit_sekarang'] ?? $defaultValue;
        $riwayat_penyakit_terdahulu = $_POST['riwayat_penyakit_terdahulu'] ?? $defaultValue;
        $riwayat_keluarga = $_POST['riwayat_keluarga'] ?? $defaultValue;
        $riwayat_pengobatan = $_POST['riwayat_pengobatan'] ?? $defaultValue;
        $riwayat_kebiasaan = $_POST['riwayat_kebiasaan'] ?? $defaultValue; // FIELD YANG DITAMBAHKAN
        
        // General Examination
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
        
        // Physical Examination - DIPERBAIKI: Lengkapi semua field
        $bentuk_kepala = $_POST['bentuk_kepala'] ?? $defaultValue;
        $nyeri_tekan_kepala = $_POST['nyeri_tekan_kepala'] ?? $defaultValue;
        $nyeri_tekan_kepala_keterangan = ($nyeri_tekan_kepala == 'Ada') ? ($_POST['nyeri_tekan_kepala_keterangan'] ?? $defaultValue) : $defaultValue;
        $warna_kulit = $_POST['warna_kulit'] ?? $defaultValue;
        $lesi_kulit = $_POST['lesi_kulit'] ?? $defaultValue;
        $lesi_kulit_keterangan = ($lesi_kulit == 'Ada') ? ($_POST['lesi_kulit_keterangan'] ?? $defaultValue) : $defaultValue;
        $kgb_leher = $_POST['kgb_leher'] ?? $defaultValue;
        $kgb_leher_keterangan = ($kgb_leher == 'Tidak normal') ? ($_POST['kgb_leher_keterangan'] ?? $defaultValue) : $defaultValue;
        $tiroid = $_POST['tiroid'] ?? $defaultValue;
        $massa_leher = $_POST['massa_leher'] ?? $defaultValue;
        $massa_leher_keterangan = ($massa_leher == 'Ada') ? ($_POST['massa_leher_keterangan'] ?? $defaultValue) : $defaultValue;
        
        // Neurological Examination
        $romberg_test = $_POST['romberg_test'] ?? $defaultValue;
        $sistem_sensorik = $_POST['sistem_sensorik'] ?? $defaultValue;
        $sistem_motorik = $_POST['sistem_motorik'] ?? $defaultValue;
        $refleks_fisiologis = $_POST['refleks_fisiologis'] ?? $defaultValue;
        $refleks_patologis = $_POST['refleks_patologis'] ?? $defaultValue;
        
        // Eye Examination
        $refleks_pupil = $_POST['refleks_pupil'] ?? $defaultValue;
        $kornea = $_POST['kornea'] ?? $defaultValue;
        $konjungtiva = $_POST['konjungtiva'] ?? $defaultValue;
        $konjungtiva_keterangan = ($konjungtiva == 'Lainnya') ? ($_POST['konjungtiva_keterangan'] ?? $defaultValue) : $defaultValue;
        $visus = $_POST['visus'] ?? $defaultValue;
        $visus_keterangan = $_POST['visus_keterangan'] ?? $defaultValue;
        $luas_lapang_pandang = $_POST['luas_lapang_pandang'] ?? $defaultValue;
        $buta_warna = $_POST['buta_warna'] ?? $defaultValue;
        
        // Smell Examination
        $bentuk_hidung = $_POST['bentuk_hidung'] ?? $defaultValue;
        $fungsi_penciuman = $_POST['fungsi_penciuman'] ?? $defaultValue;
        $polip = $_POST['polip'] ?? $defaultValue;
        
        // Hearing Examination
        $bentuk_daun_telinga = $_POST['bentuk_daun_telinga'] ?? $defaultValue;
        $peradangan_telinga = $_POST['peradangan_telinga'] ?? $defaultValue;
        $serumen = $_POST['serumen'] ?? $defaultValue;
        $cairan_telinga = $_POST['cairan_telinga'] ?? $defaultValue;
        $cairan_telinga_keterangan = ($cairan_telinga == 'Lainnya') ? ($_POST['cairan_telinga_keterangan'] ?? $defaultValue) : $defaultValue;
        $membran_tympani = $_POST['membran_tympani'] ?? $defaultValue;
        
        // Mouth Examination
        $bibir = $_POST['bibir'] ?? $defaultValue;
        $gigi = $_POST['gigi'] ?? $defaultValue;
        $gigi_keterangan = ($gigi == 'Tidak bersih' || $gigi == 'Caries dentis') ? ($_POST['gigi_keterangan'] ?? $defaultValue) : $defaultValue;
        $gusi = $_POST['gusi'] ?? $defaultValue;
        $peradangan_tonsil = $_POST['peradangan_tonsil'] ?? $defaultValue;
        
        // Neck Examination
        $benjolan_leher = $_POST['benjolan_leher'] ?? $defaultValue;
        $benjolan_leher_keterangan = ($benjolan_leher == 'Ada') ? ($_POST['benjolan_leher_keterangan'] ?? $defaultValue) : $defaultValue;
        $nyeri_tekan_leher = $_POST['nyeri_tekan_leher'] ?? $defaultValue;
        $nyeri_tekan_leher_keterangan = ($nyeri_tekan_leher == 'Ada') ? ($_POST['nyeri_tekan_leher_keterangan'] ?? $defaultValue) : $defaultValue;
        $kedudukan_trakea = $_POST['kedudukan_trakea'] ?? $defaultValue;
        $kedudukan_trakea_keterangan = ($kedudukan_trakea == 'Tidak normal') ? ($_POST['kedudukan_trakea_keterangan'] ?? $defaultValue) : $defaultValue;
        
        // Chest/Respiratory Examination
        $bentuk_dada = $_POST['bentuk_dada'] ?? $defaultValue;
        $jantung = $_POST['jantung'] ?? $defaultValue;
        $pulmo = $_POST['pulmo'] ?? $defaultValue;
        $nyeri_tekan_dada = $_POST['nyeri_tekan_dada'] ?? $defaultValue;
        
        // Abdominal Examination
        $bentuk_abdomen = $_POST['bentuk_abdomen'] ?? $defaultValue;
        $nyeri_tekan_abdomen = $_POST['nyeri_tekan_abdomen'] ?? $defaultValue;
        $peristaltik = $_POST['peristaltik'] ?? $defaultValue;
        $pembesaran_hepar = $_POST['pembesaran_hepar'] ?? $defaultValue;
        $pembesaran_lien = $_POST['pembesaran_lien'] ?? $defaultValue;
        
        // Extremities Examination
        $keterbatasan_gerak = $_POST['keterbatasan_gerak'] ?? $defaultValue;
        $kekuatan_motorik = $_POST['kekuatan_motorik'] ?? $defaultValue;

        // Genital Examination
        $benjolan_alat_kelamin = $_POST['benjolan_alat_kelamin'] ?? $defaultValue;
        $benjolan_alat_kelamin_keterangan = ($benjolan_alat_kelamin == 'Ada') ? ($_POST['benjolan_alat_kelamin_keterangan'] ?? $defaultValue) : $defaultValue;
        $anus_hemoroid = $_POST['anus_hemoroid'] ?? $defaultValue;
        $anus_hemoroid_keterangan = ($anus_hemoroid == 'Ada') ? ($_POST['anus_hemoroid_keterangan'] ?? $defaultValue) : $defaultValue;

        // Validate registration
        $check_reg = $koneksi->prepare("SELECT id FROM registrasi_mcu WHERE id = ?");
        if (!$check_reg) throw new Exception("Error preparing registration check");
        $check_reg->bind_param('i', $registrasi_mcu_id);
        if (!$check_reg->execute()) throw new Exception("Error executing registration check");
        if ($check_reg->get_result()->num_rows == 0) throw new Exception("Invalid MCU registration");
        
        // Check for duplicate
        $check_dup = $koneksi->prepare("SELECT id FROM soap WHERE registrasi_mcu_id = ? AND tanggal_periksa = ?");
        if (!$check_dup) throw new Exception("Error preparing duplicate check");
        $check_dup->bind_param('is', $registrasi_mcu_id, $tanggal_periksa);
        if (!$check_dup->execute()) throw new Exception("Error executing duplicate check");
        if ($check_dup->get_result()->num_rows > 0) {
            throw new Exception("SOAP data for this patient on the same examination date already exists");
        }
        
        // DIPERBAIKI: Jumlah placeholder disesuaikan (79 field)
        $placeholders = implode(',', array_fill(0, 79, '?'));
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
        if (!$stmt) {
            throw new Exception("Error preparing insert: " . $koneksi->error);
        }

        // DIPERBAIKI: Jumlah parameter disesuaikan (76 parameter)
        $types = 'sis'.str_repeat('s', 76);
        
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

        $_SESSION['success_message'] = 'Data SOAP berhasil disimpan';
        header("Location: pemfis.php?tab=hasil");
        exit; // Hentikan eksekusi setelah redirect

    } catch (Exception $e) {
        $_SESSION['error_message'] = $e->getMessage();
        error_log("SOAP Error: " . $e->getMessage());
        // Tidak redirect, biarkan form ditampilkan lagi dengan pesan error
    }
}

// --- INISIALISASI VARIABEL DAN PEMANGGILAN FILE VIEW ---

 $username = $_SESSION['user'];
 $dokter_nik = $_SESSION['nik'] ?? '';
 $pasienList = [];
 $hasilSOAP = [];

// Tampilkan notifikasi dari session jika ada
if (isset($_SESSION['success_message'])) {
    $notif = '<div class="alert alert-success">' . $_SESSION['success_message'] . '</div>';
    unset($_SESSION['success_message']);
}
if (isset($_SESSION['error_message'])) {
    $notif = '<div class="alert alert-danger">' . $_SESSION['error_message'] . '</div>';
    unset($_SESSION['error_message']);
}

include 'header_dokter.php';
include 'sidebar_dokter.php';
include 'navbar_dokter.php';
include '../conf/koneksi.php';

// Filter parameters
 $tanggal_mulai = $_GET['tanggal_mulai'] ?? date('Y-m-d', strtotime('-1 week'));
 $tanggal_selesai = $_GET['tanggal_selesai'] ?? date('Y-m-d');
 $perusahaan_filter = $_GET['perusahaan'] ?? '';
 $nama_filter = $_GET['nama'] ?? '';

// Query patients with filter - MODIFIED: Only show patients who haven't had SOAP examination
 $query_pasien = "SELECT r.id as registrasi_id, r.no_rkm_medis, p.nm_pasien, 
               IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan, r.tanggal,
               CASE WHEN s.id IS NOT NULL THEN 'Sudah' ELSE 'Belum' END as status_soap
               FROM registrasi_mcu r 
               JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis 
               LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
               LEFT JOIN soap s ON r.id = s.registrasi_mcu_id
               WHERE 1=1 AND s.id IS NULL";  // MODIFIED: Only show patients without SOAP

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
    if (!$stmt) throw new Exception("Error preparing query: " . $koneksi->error);
    
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    
    if (!$stmt->execute()) throw new Exception("Error executing query: " . $stmt->error);
    
    $result = $stmt->get_result();
    if (!$result) throw new Exception("Error getting result: " . $stmt->error);
    
    while ($p = $result->fetch_assoc()) {
        $pasienList[] = $p;
    }
} catch (Exception $e) {
    $notif .= '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
}

// Get existing SOAP results with filter
 $query_hasil = "SELECT s.*, p.nm_pasien, r.tanggal as tanggal_registrasi, 
               IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
               FROM soap s 
               JOIN pasien p ON s.no_rkm_medis = p.no_rkm_medis
               JOIN registrasi_mcu r ON s.registrasi_mcu_id = r.id
               LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
               WHERE 1=1";

 $params_hasil = [];
 $types_hasil = '';

if (!empty($tanggal_mulai) && !empty($tanggal_selesai)) {
    $query_hasil .= " AND s.tanggal_periksa BETWEEN ? AND ?";
    $params_hasil[] = $tanggal_mulai;
    $params_hasil[] = $tanggal_selesai;
    $types_hasil .= 'ss';
}

if (!empty($perusahaan_filter)) {
    $query_hasil .= " AND (pr.nama_perusahaan LIKE ? OR r.perusahaan LIKE ?)";
    $params_hasil[] = '%' . $perusahaan_filter . '%';
    $params_hasil[] = '%' . $perusahaan_filter . '%';
    $types_hasil .= 'ss';
}

if (!empty($nama_filter)) {
    $query_hasil .= " AND p.nm_pasien LIKE ?";
    $params_hasil[] = '%' . $nama_filter . '%';
    $types_hasil .= 's';
}

 $query_hasil .= " ORDER BY s.tanggal_periksa DESC";

try {
    $stmt_hasil = $koneksi->prepare($query_hasil);
    if (!$stmt_hasil) throw new Exception("Error preparing hasil query: " . $koneksi->error);
    
    if (!empty($params_hasil)) {
        $stmt_hasil->bind_param($types_hasil, ...$params_hasil);
    }
    
    if (!$stmt_hasil->execute()) throw new Exception("Error executing hasil query: " . $stmt_hasil->error);
    
    $result_hasil = $stmt_hasil->get_result();
    if (!$result_hasil) throw new Exception("Error getting hasil result: " . $stmt_hasil->error);
    
    while ($h = $result_hasil->fetch_assoc()) {
        $hasilSOAP[] = $h;
    }
} catch (Exception $e) {
    $notif .= '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
}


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

// Tutup koneksi
 $koneksi->close();
?>

<!-- Begin Page Content -->
<div class="container-fluid">
    <!-- Page Heading -->
    <h1 class="h3 mb-4 text-gray-800"><i class="fas fa-file-medical-alt mr-2"></i>Pemeriksaan Fisik</h1>
    
    <?= $notif ?>

    <ul class="nav nav-tabs mb-4" id="myTab" role="tablist">
        <li class="nav-item">
            <a class="nav-link <?php echo (isset($_GET['tab']) && $_GET['tab'] == 'hasil') ? '' : 'active'; ?>" id="input-tab" data-toggle="tab" href="#input" role="tab">
                <i class="fas fa-edit mr-1"></i> Form Input
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?php echo (isset($_GET['tab']) && $_GET['tab'] == 'hasil') ? 'active' : ''; ?>" id="hasil-tab" data-toggle="tab" href="#hasil" role="tab">
                <i class="fas fa-list mr-1"></i> Hasil
            </a>
        </li>
    </ul>

    <div class="tab-content" id="myTabContent">
        <div class="tab-pane fade <?php echo (isset($_GET['tab']) && $_GET['tab'] == 'hasil') ? '' : 'show active'; ?>" id="input" role="tabpanel">
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">
                        <i class="fas fa-filter mr-1"></i> Filter Data Pasien
                    </h6>
                </div>
                <div class="card-body">
                    <form id="mainFilterForm" method="GET" class="row">
                        <div class="col-md-3 mb-3">
                            <label for="tanggal_mulai" class="form-label font-weight-bold">Dari:</label>
                            <input type="date" name="tanggal_mulai" class="form-control" value="<?= htmlspecialchars($tanggal_mulai) ?>">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label for="tanggal_selesai" class="form-label font-weight-bold">Sampai:</label>
                            <input type="date" name="tanggal_selesai" class="form-control" value="<?= htmlspecialchars($tanggal_selesai) ?>">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label for="perusahaan" class="form-label font-weight-bold">Perusahaan:</label>
                            <input type="text" name="perusahaan" class="form-control" value="<?= htmlspecialchars($perusahaan_filter) ?>">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label for="nama" class="form-label font-weight-bold">Nama:</label>
                            <input type="text" name="nama" class="form-control" value="<?= htmlspecialchars($nama_filter) ?>">
                        </div>
                        <div class="col-12">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-search mr-1"></i> Cari
                            </button>
                            <a href="pemfis.php" class="btn btn-secondary ml-2">
                                <i class="fas fa-redo mr-1"></i> Reset
                            </a>
                        </div>
                    </form>
                </div>
            </div>

            <form method="post" id="soapForm">
                <input type="hidden" name="no_rkm_medis" id="no_rkm_medis">
                <input type="hidden" name="imt_nilai" id="imt_nilai">
                
                <div class="card shadow mb-4">
                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold text-primary">
                            <i class="fas fa-user mr-1"></i> Pilih Pasien
                        </h6>
                    </div>
                    <div class="card-body p-0">
                        <?php if (empty($pasienList)): ?>
                            <div class="alert alert-warning m-3">Tidak ada pasien yang belum diperiksa. Semua pasien sudah melakukan pemeriksaan SOAP.</div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover table-striped mb-0">
                                    <thead class="thead-light">
                                        <tr>
                                            <th style="width: 5%;" class="text-center">Pilih</th>
                                            <th style="width: 12%;">No. RM</th>
                                            <th style="width: 30%;">Nama Pasien</th>
                                            <th style="width: 25%;">Perusahaan</th>
                                            <th style="width: 13%;">Tanggal Daftar</th>
                                            <th style="width: 15%;" class="text-center">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($pasienList as $p): ?>
                                        <tr>
                                            <td class="text-center align-middle">
                                                <input type="radio" name="registrasi_mcu_id" value="<?= $p['registrasi_id'] ?>" 
                                                       data-no_rkm_medis="<?= $p['no_rkm_medis'] ?>" required>
                                            </td>
                                            <td class="align-middle"><span class="font-weight-bold"><?= htmlspecialchars($p['no_rkm_medis']) ?></span></td>
                                            <td class="align-middle"><?= htmlspecialchars($p['nm_pasien']) ?></td>
                                            <td class="align-middle"><span class="badge badge-info text-wrap"><?= htmlspecialchars($p['perusahaan'] ?? '-') ?></span></td>
                                            <td class="align-middle"><?= date('d-m-Y', strtotime($p['tanggal'])) ?></td>
                                            <td class="text-center align-middle"><span class="badge badge-warning">Belum</span></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if (!empty($pasienList)): ?>
                <div class="card shadow mb-4">
                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold text-primary">
                            <i class="fas fa-file-medical mr-1"></i> Form Pemeriksaan Fisik
                        </h6>
                    </div>
                    <div class="card-body">
                        <div class="form-group">
                            <label>Tanggal Pemeriksaan</label>
                            <input type="date" name="tanggal_periksa" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>

                        <!-- DIPERBAIKI: Tambah field riwayat_kebiasaan -->
                        <div class="form-section">
                            <h5>RIWAYAT PENYAKIT</h5>
                            <div class="row">
                                <div class="col-md-12">
                                    <div class="form-group">
                                        <label>Keluhan Utama</label>
                                        <textarea name="keluhan_utama" class="form-control" placeholder="Masukkan keluhan utama pasien" required></textarea>
                                    </div>
                                </div>
                                <div class="col-md-12">
                                    <div class="form-group">
                                        <label>Riwayat Penyakit Sekarang</label>
                                        <textarea name="riwayat_penyakit_sekarang" class="form-control" placeholder="Masukkan riwayat penyakit saat ini"></textarea>
                                    </div>
                                </div>
                                <div class="col-md-12">
                                    <div class="form-group">
                                        <label>Riwayat Penyakit Terdahulu</label>
                                        <textarea name="riwayat_penyakit_terdahulu" class="form-control" placeholder="Masukkan riwayat penyakit sebelumnya"></textarea>
                                    </div>
                                </div>
                                <div class="col-md-12">
                                    <div class="form-group">
                                        <label>Riwayat Keluarga</label>
                                        <textarea name="riwayat_keluarga" class="form-control" placeholder="Masukkan riwayat penyakit keluarga"></textarea>
                                    </div>
                                </div>
                                <div class="col-md-12">
                                    <div class="form-group">
                                        <label>Riwayat Pengobatan</label>
                                        <textarea name="riwayat_pengobatan" class="form-control" placeholder="Masukkan riwayat pengobatan"></textarea>
                                    </div>
                                </div>
                                <div class="col-md-12">
                                    <div class="form-group">
                                        <label>Riwayat Kebiasaan</label>
                                        <textarea name="riwayat_kebiasaan" class="form-control" placeholder="Contoh: Merokok (-), Alkohol (-), Olahraga (jarang)"></textarea>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="form-section">
                            <h5>PEMERIKSAAN UMUM</h5>
                            <div class="row">
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>GCS</label>
                                        <input type="text" name="gcs" id="gcs" class="form-control" placeholder="Contoh: E4V5M6" required>
                                        <small class="form-text text-muted">Format: E(1-4)V(1-5)M(1-6)</small>
                                        <div id="gcs-error" class="text-danger" style="display: none;">Format GCS tidak valid! Gunakan format: E(1-4)V(1-5)M(1-6)</div>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Tekanan Darah (mmHg)</label>
                                        <input type="text" name="tekanan_darah" id="tekanan_darah" class="form-control" placeholder="Contoh: 120/80" required>
                                        <small class="form-text text-muted">Format: Sistolik/Diastolik (contoh: 120/80)</small>
                                        <div id="tekanan-error" class="text-danger" style="display: none;">Format tekanan darah tidak valid! Gunakan format: 120/80</div>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Nadi (x/menit)</label>
                                        <input type="number" name="nadi" id="nadi" class="form-control" placeholder="Contoh: 80" required>
                                        <small class="form-text text-muted">Rentang normal: 60-100 x/menit</small>
                                        <div id="nadi-error" class="text-danger" style="display: none;">Nadi harus antara 40-200 x/menit</div>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Respirasi (x/menit)</label>
                                        <input type="number" name="respirasi" id="respirasi" class="form-control" placeholder="Contoh: 20" required>
                                        <small class="form-text text-muted">Rentang normal: 12-20 x/menit</small>
                                        <div id="respirasi-error" class="text-danger" style="display: none;">Respirasi harus antara 10-40 x/menit</div>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Suhu (°C)</label>
                                        <input type="number" name="suhu" id="suhu" class="form-control" placeholder="Contoh: 36.8" step="0.1" required>
                                        <small class="form-text text-muted">Rentang normal: 36.0-37.5°C</small>
                                        <div id="suhu-error" class="text-danger" style="display: none;">Suhu harus antara 35-42°C</div>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>SpO2 (%)</label>
                                        <input type="number" name="spo2" id="spo2" class="form-control" placeholder="Contoh: 98" required>
                                        <small class="form-text text-muted">Rentang normal: 95-100%</small>
                                        <div id="spo2-error" class="text-danger" style="display: none;">SpO2 harus antara 70-100%</div>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Tinggi Badan (cm)</label>
                                        <input type="number" name="tinggi_badan" id="tinggi_badan" class="form-control" placeholder="Contoh: 160" onchange="hitungIMT()" required>
                                        <small class="form-text text-muted">Rentang: 50-250 cm</small>
                                        <div id="tinggi-error" class="text-danger" style="display: none;">Tinggi badan harus antara 50-250 cm</div>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Berat Badan (kg)</label>
                                        <input type="number" name="berat_badan" id="berat_badan" class="form-control" placeholder="Contoh: 65" step="0.1" onchange="hitungIMT()" required>
                                        <small class="form-text text-muted">Rentang: 2-300 kg</small>
                                        <div id="berat-error" class="text-danger" style="display: none;">Berat badan harus antara 2-300 kg</div>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Index Masa Tubuh</label>
                                        <input type="text" name="imt" id="imt" class="form-control" readonly>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Kategori IMT (Standart Asia Pasifik)</label>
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

                        <!-- DIPERBAIKI: Pastikan semua field kulit dan leher lengkap -->
                        <div class="form-section">
                            <h5>PEMERIKSAAN FISIK</h5>
                            <div class="row">
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Bentuk Kepala</label>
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
                                        <label>Nyeri Tekan</label>
                                        <?php 
                                        echo generateSelectOptions('nyeri_tekan_kepala', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], 'Tidak ada');
                                        ?>
                                    </div>
                                </div>
                                <div class="col-md-12" id="nyeri_tekan_kepala_keterangan_group">
                                    <div class="form-group">
                                        <label>Keterangan Nyeri Tekan Kepala</label>
                                        <input type="text" name="nyeri_tekan_kepala_keterangan" id="nyeri_tekan_kepala_keterangan" class="form-control" placeholder="Jelaskan lokasi dan karakteristik nyeri">
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Warna Kulit</label>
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
                                        <label>Lesi Kulit</label>
                                        <?php 
                                        echo generateSelectOptions('lesi_kulit', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], 'Tidak ada');
                                        ?>
                                    </div>
                                </div>
                                <div class="col-md-12" id="lesi_kulit_keterangan_group">
                                    <div class="form-group">
                                        <label>Keterangan Lesi Kulit</label>
                                        <input type="text" name="lesi_kulit_keterangan" id="lesi_kulit_keterangan" class="form-control" placeholder="Jelaskan lesi kulit yang ditemukan">
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>KGB Leher</label>
                                        <?php 
                                        echo generateSelectOptions('kgb_leher', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], 'Normal');
                                        ?>
                                    </div>
                                </div>
                                <div class="col-md-12" id="kgb_leher_keterangan_group">
                                    <div class="form-group">
                                        <label>Keterangan KGB Leher</label>
                                        <input type="text" name="kgb_leher_keterangan" id="kgb_leher_keterangan" class="form-control" placeholder="Jelaskan abnormalitas KGB leher">
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Tiroid</label>
                                        <?php 
                                        echo generateSelectOptions('tiroid', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], 'Normal');
                                        ?>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Massa Leher</label>
                                        <?php 
                                        echo generateSelectOptions('massa_leher', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], 'Tidak ada');
                                        ?>
                                    </div>
                                </div>
                                <div class="col-md-12" id="massa_leher_keterangan_group">
                                    <div class="form-group">
                                        <label>Keterangan Massa Leher</label>
                                        <input type="text" name="massa_leher_keterangan" id="massa_leher_keterangan" class="form-control" placeholder="Jelaskan karakteristik massa leher (ukuran, lokasi, konsistensi)">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Bagian pemeriksaan lainnya tetap sama -->
                        <div class="form-section">
                            <h5>PEMERIKSAAN SARAF</h5>
                            <div class="row">
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Romberg Test</label>
                                        <?php 
                                        echo generateSelectOptions('romberg_test', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], 'Normal');
                                        ?>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Sistem Sensorik</label>
                                        <?php 
                                        echo generateSelectOptions('sistem_sensorik', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], 'Normal');
                                        ?>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Sistem Motorik</label>
                                        <?php 
                                        echo generateSelectOptions('sistem_motorik', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], 'Normal');
                                        ?>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Refleks Fisiologis</label>
                                        <?php 
                                        echo generateSelectOptions('refleks_fisiologis', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], 'Normal');
                                        ?>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Refleks Patologis</label>
                                        <?php 
                                        echo generateSelectOptions('refleks_patologis', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], 'Normal');
                                        ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Pemeriksaan Mata (TETAP seperti semula) -->
                        <div class="form-section">
                            <h5>PEMERIKSAAN MATA</h5>
                            <div class="row">
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Refleks Pupil</label>
                                        <?php 
                                        echo generateSelectOptions('refleks_pupil', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], 'Normal');
                                        ?>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Kornea</label>
                                        <?php 
                                        echo generateSelectOptions('kornea', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], 'Normal');
                                        ?>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Konjungtiva</label>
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
                                <div class="col-md-12" id="konjungtiva_keterangan_group">
                                    <div class="form-group">
                                        <label>Keterangan Konjungtiva</label>
                                        <input type="text" name="konjungtiva_keterangan" id="konjungtiva_keterangan" class="form-control" placeholder="Jelaskan kondisi konjungtiva">
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Visus</label>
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
                                        <label id="visus_keterangan_label">Keterangan Visus</label>
                                        <input type="text" name="visus_keterangan" id="visus_keterangan" class="form-control" placeholder="Masukkan keterangan visus">
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Luas Lapang Pandang</label>
                                        <?php 
                                        echo generateSelectOptions('luas_lapang_pandang', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], 'Normal');
                                        ?>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Buta Warna</label>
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

                        <!-- Pemeriksaan Penciuman -->
                        <div class="form-section">
                            <h5>PEMERIKSAAN PENCIUMAN</h5>
                            <div class="row">
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Bentuk Hidung</label>
                                        <?php 
                                        echo generateSelectOptions('bentuk_hidung', ['Simetris' => 'Simetris', 'Tidak simetris' => 'Tidak simetris'], 'Simetris');
                                        ?>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Fungsi Penciuman</label>
                                        <?php 
                                        echo generateSelectOptions('fungsi_penciuman', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], 'Normal');
                                        ?>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Polip</label>
                                        <?php 
                                        echo generateSelectOptions('polip', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], 'Tidak ada');
                                        ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Pemeriksaan Pendengaran -->
                        <div class="form-section">
                            <h5>PEMERIKSAAN PENDENGARAN</h5>
                            <div class="row">
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Bentuk Daun Telinga</label>
                                        <?php 
                                        echo generateSelectOptions('bentuk_daun_telinga', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], 'Normal');
                                        ?>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Peradangan</label>
                                        <?php 
                                        echo generateSelectOptions('peradangan_telinga', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], 'Tidak ada');
                                        ?>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Serumen</label>
                                        <?php 
                                        echo generateSelectOptions('serumen', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], 'Tidak ada');
                                        ?>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Cairan</label>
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
                                <div class="col-md-12" id="cairan_telinga_keterangan_group">
                                    <div class="form-group">
                                        <label>Keterangan Cairan Telinga</label>
                                        <input type="text" name="cairan_telinga_keterangan" id="cairan_telinga_keterangan" class="form-control" placeholder="Jelaskan jenis cairan telinga">
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Membran Timpani</label>
                                        <?php 
                                        echo generateSelectOptions('membran_tympani', ['Intak' => 'Intak', 'Tidak intak' => 'Tidak intak'], 'Intak');
                                        ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Pemeriksaan Mulut -->
                        <div class="form-section">
                            <h5>PEMERIKSAAN MULUT</h5>
                            <div class="row">
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Bibir</label>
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
                                        <label>Gigi</label>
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
                                <div class="col-md-12" id="gigi_keterangan_group">
                                    <div class="form-group">
                                        <label>Keterangan Kondisi Gigi</label>
                                        <input type="text" name="gigi_keterangan" id="gigi_keterangan" class="form-control" placeholder="Masukkan keterangan kondisi gigi">
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Gusi</label>
                                        <?php 
                                        echo generateSelectOptions('gusi', ['Normal' => 'Normal', 'Perdarahan' => 'Perdarahan'], 'Normal');
                                        ?>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Peradangan Tonsil</label>
                                        <?php 
                                        echo generateSelectOptions('peradangan_tonsil', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], 'Tidak ada');
                                        ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Pemeriksaan Leher -->
                        <div class="form-section">
                            <h5>PEMERIKSAAN LEHER</h5>
                            <div class="row">
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Benjolan</label>
                                        <?php 
                                        echo generateSelectOptions('benjolan_leher', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], 'Tidak ada');
                                        ?>
                                    </div>
                                </div>
                                <div class="col-md-12" id="benjolan_leher_keterangan_group">
                                    <div class="form-group">
                                        <label>Keterangan Benjolan Leher</label>
                                        <input type="text" name="benjolan_leher_keterangan" id="benjolan_leher_keterangan" class="form-control" placeholder="Jelaskan benjolan pada leher">
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Nyeri Tekan</label>
                                        <?php 
                                        echo generateSelectOptions('nyeri_tekan_leher', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], 'Tidak ada');
                                        ?>
                                    </div>
                                </div>
                                <div class="col-md-12" id="nyeri_tekan_leher_keterangan_group">
                                    <div class="form-group">
                                        <label>Keterangan Nyeri Tekan Leher</label>
                                        <input type="text" name="nyeri_tekan_leher_keterangan" id="nyeri_tekan_leher_keterangan" class="form-control" placeholder="Jelaskan lokasi nyeri tekan pada leher">
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Kedudukan Trakea</label>
                                        <?php 
                                        echo generateSelectOptions('kedudukan_trakea', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], 'Normal');
                                        ?>
                                    </div>
                                </div>
                                <div class="col-md-12" id="kedudukan_trakea_keterangan_group">
                                    <div class="form-group">
                                        <label>Keterangan Kedudukan Trakea</label>
                                        <input type="text" name="kedudukan_trakea_keterangan" id="kedudukan_trakea_keterangan" class="form-control" placeholder="Jelaskan abnormalitas kedudukan trakea">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Pemeriksaan Dada/Pernafasan -->
                        <div class="form-section">
                            <h5>PEMERIKSAAN DADA/PERNAFASAN</h5>
                            <div class="row">
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Bentuk Dada</label>
                                        <?php 
                                        echo generateSelectOptions('bentuk_dada', ['Simetris' => 'Simetris', 'Tidak simetris' => 'Tidak simetris'], 'Simetris');
                                        ?>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Jantung</label>
                                        <?php 
                                        echo generateSelectOptions('jantung', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], 'Normal');
                                        ?>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Pulmo</label>
                                        <?php 
                                        echo generateSelectOptions('pulmo', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], 'Normal');
                                        ?>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Nyeri Tekan</label>
                                        <?php 
                                        echo generateSelectOptions('nyeri_tekan_dada', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], 'Tidak ada');
                                        ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Pemeriksaan Abdomen -->
                        <div class="form-section">
                            <h5>PEMERIKSAAN ABDOMEN</h5>
                            <div class="row">
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Bentuk Abdomen</label>
                                        <?php 
                                        echo generateSelectOptions('bentuk_abdomen', ['Simetris' => 'Simetris', 'Tidak simetris' => 'Tidak simetris'], 'Simetris');
                                        ?>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Nyeri Tekan</label>
                                        <?php 
                                        echo generateSelectOptions('nyeri_tekan_abdomen', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], 'Tidak ada');
                                        ?>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Peristaltik</label>
                                        <?php 
                                        echo generateSelectOptions('peristaltik', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], 'Normal');
                                        ?>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Pembesaran Hepar</label>
                                        <?php 
                                        echo generateSelectOptions('pembesaran_hepar', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], 'Tidak ada');
                                        ?>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Pembesaran Lien</label>
                                        <?php 
                                        echo generateSelectOptions('pembesaran_lien', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], 'Tidak ada');
                                        ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Pemeriksaan Ekstremitas -->
                        <div class="form-section">
                            <h5>PEMERIKSAAN EKSTREMITAS</h5>
                            <div class="row">
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Keterbatasan Gerak</label>
                                        <?php 
                                        echo generateSelectOptions('keterbatasan_gerak', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], 'Tidak ada');
                                        ?>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Kekuatan Motorik</label>
                                        <input type="text" name="kekuatan_motorik" id="kekuatan_motorik" class="form-control" value="5/5/5/5" required>
                                        <small class="form-text text-muted">Format: 5/5/5/5</small>
                                        <div id="motorik-error" class="text-danger" style="display: none;">Format tidak valid! Gunakan format: 5/5/5/5</div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Pemeriksaan Alat Kelamin -->
                        <div class="form-section">
                            <h5>PEMERIKSAAN ALAT KELAMIN (OPTIONAL)</h5>
                            <div class="row">
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Benjolan/Massa/Pembengkakan</label>
                                        <?php 
                                        echo generateSelectOptions('benjolan_alat_kelamin', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], 'Tidak ada');
                                        ?>
                                    </div>
                                </div>
                                <div class="col-md-8" id="benjolan_alat_kelamin_keterangan_group">
                                    <div class="form-group">
                                        <label>Keterangan Benjolan/Massa/Pembengkakan</label>
                                        <input type="text" name="benjolan_alat_kelamin_keterangan" id="benjolan_alat_kelamin_keterangan" class="form-control" placeholder="Jelaskan benjolan/massa/pembengkakan yang ditemukan">
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Anus/Hemoroid</label>
                                        <?php 
                                        echo generateSelectOptions('anus_hemoroid', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], 'Tidak ada');
                                        ?>
                                    </div>
                                </div>
                                <div class="col-md-8" id="anus_hemoroid_keterangan_group">
                                    <div class="form-group">
                                        <label>Keterangan Anus/Hemoroid</label>
                                        <input type="text" name="anus_hemoroid_keterangan" id="anus_hemoroid_keterangan" class="form-control" placeholder="Jelaskan kondisi anus/hemoroid">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex justify-content-between">
                            <button type="submit" name="submit" class="btn btn-primary">
                                <i class="fas fa-save mr-1"></i> Simpan
                            </button>
                            <button type="reset" class="btn btn-outline-secondary">
                                <i class="fas fa-undo mr-1"></i> Reset
                            </button>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </form>
        </div>

        <div class="tab-pane fade <?php echo (isset($_GET['tab']) && $_GET['tab'] == 'hasil') ? 'show active' : ''; ?>" id="hasil" role="tabpanel">
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">
                        <i class="fas fa-filter mr-1"></i> Filter Hasil Pemeriksaan
                    </h6>
                </div>
                <div class="card-body">
                    <form id="hasilFilterForm" method="GET" class="row">
                        <input type="hidden" name="tab" value="hasil">
                        <div class="col-md-3 mb-3">
                            <label for="tanggal_mulai_h" class="form-label font-weight-bold">Dari:</label>
                            <input type="date" name="tanggal_mulai" id="tanggal_mulai_h" class="form-control" value="<?= htmlspecialchars($tanggal_mulai) ?>">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label for="tanggal_selesai_h" class="form-label font-weight-bold">Sampai:</label>
                            <input type="date" name="tanggal_selesai" id="tanggal_selesai_h" class="form-control" value="<?= htmlspecialchars($tanggal_selesai) ?>">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label for="perusahaan_h" class="form-label font-weight-bold">Perusahaan:</label>
                            <input type="text" name="perusahaan" id="perusahaan_h" class="form-control" value="<?= htmlspecialchars($perusahaan_filter) ?>">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label for="nama_h" class="form-label font-weight-bold">Nama:</label>
                            <input type="text" name="nama" id="nama_h" class="form-control" value="<?= htmlspecialchars($nama_filter) ?>">
                        </div>
                        <div class="col-12">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-search mr-1"></i> Cari
                            </button>
                            <a href="pemfis.php?tab=hasil" class="btn btn-secondary ml-2">
                                <i class="fas fa-redo mr-1"></i> Reset
                            </a>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card shadow mb-4">
                <div class="card-header py-3 d-flex justify-content-between align-items-center">
                    <h6 class="m-0 font-weight-bold text-primary">Data Hasil Pemeriksaan Fisik</h6>
                    <div>
                        <a href="pemfis.php" class="btn btn-sm btn-primary">
                            <i class="fas fa-plus mr-1"></i> Baru
                        </a>
                        <button id="refreshBtn" class="btn btn-sm btn-success">
                            <i class="fas fa-sync-alt mr-1"></i> Refresh
                        </button>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover table-striped mb-0" id="dataTable">
                            <thead class="thead-light">
                                <tr>
                                    <th style="width: 5%;">No</th>
                                    <th style="width: 12%;">Tgl. Periksa</th>
                                    <th style="width: 12%;">No. RM</th>
                                    <th style="width: 25%;">Nama Pasien</th>
                                    <th style="width: 20%;">Perusahaan</th>
                                    <th style="width: 10%;">ID Reg</th>
                                    <th style="width: 16%;" class="text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($hasilSOAP as $i => $row): ?>
                                <tr>
                                    <td class="align-middle"><?= $i+1 ?></td>
                                    <td class="align-middle"><?= date('d-m-Y', strtotime($row['tanggal_periksa'])) ?></td>
                                    <td class="align-middle"><span class="font-weight-bold"><?= htmlspecialchars($row['no_rkm_medis']) ?></span></td>
                                    <td class="align-middle"><?= htmlspecialchars($row['nm_pasien']) ?></td>
                                    <td class="align-middle"><span class="badge badge-info text-wrap"><?= htmlspecialchars($row['perusahaan'] ?? '-') ?></span></td>
                                    <td class="align-middle text-center"><?= htmlspecialchars($row['registrasi_mcu_id']) ?></td>
                                    <td class="align-middle text-center">
                                        <div class="btn-action-group">
                                            <button class="btn btn-sm btn-info btn-detail" data-id="<?= $row['id'] ?>" title="Lihat Detail">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            <a href="edit_hapus_soap.php?edit_id=<?= $row['id'] ?>" class="btn btn-sm btn-warning" title="Edit Data">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <a href="edit_hapus_soap.php?delete_id=<?= $row['id'] ?>" class="btn btn-sm btn-danger" title="Hapus Data" onclick="return confirm('Yakin ingin menghapus data ini?')">
                                                <i class="fas fa-trash"></i>
                                            </a>
                                            <a href="cetak_soap.php?registrasi_mcu_id=<?= $row['registrasi_mcu_id'] ?>" target="_blank" class="btn btn-sm btn-success" title="Cetak Laporan">
                                                <i class="fas fa-print"></i>
                                            </a>
                                        </div>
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

<!-- Modal Detail -->
<div class="modal fade" id="detailModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Detail Pemeriksaan SOAP</h5>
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

<style>
    /* --- Professional Table & Form Styling --- */
    .table-responsive {
        border-radius: 0.5rem;
        box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
        border: 1px solid #dee2e6;
    }
    .table {
        margin-bottom: 0;
        color: #5a5c69;
    }
    .table thead th {
        background-color: #f8f9fc;
        vertical-align: middle;
        border-bottom: 2px solid #e3e6f0;
        font-weight: 700;
        font-size: 0.85rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        color: #5a5c69;
        padding: 1rem 0.75rem;
    }
    .table tbody td {
        vertical-align: middle;
        padding: 0.9rem 0.75rem;
        font-size: 0.9rem;
        border-top: 1px solid #e3e6f0;
        transition: background-color 0.2s ease-in-out;
    }
    .table tbody tr:hover {
        background-color: rgba(78, 115, 223, 0.05);
    }
    .table-striped tbody tr:nth-of-type(odd) {
        background-color: rgba(0, 0, 0, 0.02);
    }
    
    .btn-action-group .btn {
        margin: 0 2px;
        padding: 0.25rem 0.5rem;
        font-size: 0.8rem;
        border-radius: 0.25rem;
        transition: transform 0.2s ease-in-out, box-shadow 0.2s ease-in-out;
    }
    .btn-action-group .btn:hover {
        transform: translateY(-2px);
        box-shadow: 0 0.25rem 0.5rem rgba(0, 0, 0, 0.15);
    }

    .form-section {
        margin-bottom: 2.5rem;
        padding-bottom: 1.5rem;
        border-bottom: 1px dashed #dee2e6;
    }
    .form-section:last-child {
        border-bottom: none;
    }
    .form-section h5 {
        color: #4e73df;
        font-weight: 600;
        font-size: 1.1rem;
        margin-bottom: 1.5rem;
        padding-bottom: 0.5rem;
        border-bottom: 2px solid #4e73df;
        display: inline-block;
    }
    .form-group label {
        font-weight: 600;
        color: #5a5c69;
        margin-bottom: 0.5rem;
    }
    .form-control, .custom-select {
        border-radius: 0.35rem;
        border: 1px solid #d1d3e2;
        transition: border-color 0.15s ease-in-out, box-shadow 0.15s ease-in-out;
    }
    .form-control:focus, .custom-select:focus {
        border-color: #bac8f3;
        box-shadow: 0 0 0 0.2rem rgba(78, 115, 223, 0.25);
    }
    #imt { 
        background-color: #f8f9fa; 
        font-weight: 600;
        color: #5a5c69;
    }
    
    #visus_keterangan_group, #gigi_keterangan_group, #konjungtiva_keterangan_group, #cairan_telinga_keterangan_group,
    #benjolan_alat_kelamin_keterangan_group, #anus_hemoroid_keterangan_group, 
    #nyeri_tekan_kepala_keterangan_group, #lesi_kulit_keterangan_group, 
    #kgb_leher_keterangan_group, #massa_leher_keterangan_group,
    #benjolan_leher_keterangan_group, #nyeri_tekan_leher_keterangan_group, #kedudukan_trakea_keterangan_group { 
        display: none; 
        margin-top: 1rem; 
        padding: 1rem;
        background-color: #f8f9fc;
        border-left: 4px solid #4e73df;
        border-radius: 0.35rem;
    }
    
    .is-invalid {
        border-color: #e74a3b !important;
        background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' fill='none' stroke='%23e74a3b' viewBox='0 0 12 12'%3e%3ccircle cx='6' cy='6' r='4.5'/%3e%3cpath stroke-linejoin='round' d='M5.8 3.6h.4L6 6.5z'/%3e%3ccircle cx='6' cy='8.2' r='.6' fill='%23e74a3b' stroke='none'/%3e%3c/svg%3e");
        background-repeat: no-repeat;
        background-position: right calc(0.375em + 0.1875rem) center;
        background-size: calc(0.75em + 0.375rem) calc(0.75em + 0.375rem);
    }
    .is-valid {
        border-color: #1cc88a !important;
    }
    .form-text {
        font-size: 0.8rem;
        color: #858796;
        margin-top: 0.25rem;
    }
    .text-danger {
        color: #e74a3b;
        font-size: 0.8rem;
        margin-top: 0.25rem;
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

    // Detail button handler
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
            $('#visus_keterangan').prop('required', true);
            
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
            $('#visus_keterangan').prop('required', false);
            $('#visus_keterangan').val('');
        }
    });

    // Nyeri tekan kepala
    $('#nyeri_tekan_kepala').change(function() {
        if ($(this).val() === 'Ada') {
            $('#nyeri_tekan_kepala_keterangan_group').show();
            $('#nyeri_tekan_kepala_keterangan').prop('required', true);
        } else {
            $('#nyeri_tekan_kepala_keterangan_group').hide();
            $('#nyeri_tekan_kepala_keterangan').prop('required', false);
            $('#nyeri_tekan_kepala_keterangan').val('');
        }
    });

    // KGB leher
    $('#kgb_leher').change(function() {
        if ($(this).val() === 'Tidak normal') {
            $('#kgb_leher_keterangan_group').show();
            $('#kgb_leher_keterangan').prop('required', true);
        } else {
            $('#kgb_leher_keterangan_group').hide();
            $('#kgb_leher_keterangan').prop('required', false);
            $('#kgb_leher_keterangan').val('');
        }
    });

    // Lesi kulit
    $('#lesi_kulit').change(function() {
        if ($(this).val() === 'Ada') {
            $('#lesi_kulit_keterangan_group').show();
            $('#lesi_kulit_keterangan').prop('required', true);
        } else {
            $('#lesi_kulit_keterangan_group').hide();
            $('#lesi_kulit_keterangan').prop('required', false);
            $('#lesi_kulit_keterangan').val('');
        }
    });

    // Massa leher
    $('#massa_leher').change(function() {
        if ($(this).val() === 'Ada') {
            $('#massa_leher_keterangan_group').show();
            $('#massa_leher_keterangan').prop('required', true);
        } else {
            $('#massa_leher_keterangan_group').hide();
            $('#massa_leher_keterangan').prop('required', false);
            $('#massa_leher_keterangan').val('');
        }
    });

    // Konjungtiva field change handler
    $('#konjungtiva').change(function() {
        if ($(this).val() === 'Lainnya') {
            $('#konjungtiva_keterangan_group').show();
            $('#konjungtiva_keterangan').prop('required', true);
        } else {
            $('#konjungtiva_keterangan_group').hide();
            $('#konjungtiva_keterangan').prop('required', false);
            $('#konjungtiva_keterangan').val('');
        }
    });

    // Cairan telinga field change handler
    $('#cairan_telinga').change(function() {
        if ($(this).val() === 'Lainnya') {
            $('#cairan_telinga_keterangan_group').show();
            $('#cairan_telinga_keterangan').prop('required', true);
        } else {
            $('#cairan_telinga_keterangan_group').hide();
            $('#cairan_telinga_keterangan').prop('required', false);
            $('#cairan_telinga_keterangan').val('');
        }
    });

    // Gigi field change handler
    $('#gigi').change(function() {
        if ($(this).val() === 'Tidak bersih' || $(this).val() === 'Caries dentis') {
            $('#gigi_keterangan_group').show();
            $('#gigi_keterangan').prop('required', true);
        } else {
            $('#gigi_keterangan_group').hide();
            $('#gigi_keterangan').prop('required', false);
            $('#gigi_keterangan').val('');
        }
    });

    // Benjolan alat kelamin
    $('#benjolan_alat_kelamin').change(function() {
        if ($(this).val() === 'Ada') {
            $('#benjolan_alat_kelamin_keterangan_group').show();
            $('#benjolan_alat_kelamin_keterangan').prop('required', true);
        } else {
            $('#benjolan_alat_kelamin_keterangan_group').hide();
            $('#benjolan_alat_kelamin_keterangan').prop('required', false);
            $('#benjolan_alat_kelamin_keterangan').val('');
        }
    });

    // Anus/hemoroid
    $('#anus_hemoroid').change(function() {
        if ($(this).val() === 'Ada') {
            $('#anus_hemoroid_keterangan_group').show();
            $('#anus_hemoroid_keterangan').prop('required', true);
        } else {
            $('#anus_hemoroid_keterangan_group').hide();
            $('#anus_hemoroid_keterangan').prop('required', false);
            $('#anus_hemoroid_keterangan').val('');
        }
    });

    // --- PERUBAHAN BARU UNTUK PEMERIKSAAN LEHER ---
    // Benjolan Leher
    $('#benjolan_leher').change(function() {
        if ($(this).val() === 'Ada') {
            $('#benjolan_leher_keterangan_group').show();
            $('#benjolan_leher_keterangan').prop('required', true);
        } else {
            $('#benjolan_leher_keterangan_group').hide();
            $('#benjolan_leher_keterangan').prop('required', false);
            $('#benjolan_leher_keterangan').val('');
        }
    });

    // Nyeri Tekan Leher
    $('#nyeri_tekan_leher').change(function() {
        if ($(this).val() === 'Ada') {
            $('#nyeri_tekan_leher_keterangan_group').show();
            $('#nyeri_tekan_leher_keterangan').prop('required', true);
        } else {
            $('#nyeri_tekan_leher_keterangan_group').hide();
            $('#nyeri_tekan_leher_keterangan').prop('required', false);
            $('#nyeri_tekan_leher_keterangan').val('');
        }
    });

    // Kedudukan Trakea
    $('#kedudukan_trakea').change(function() {
        if ($(this).val() === 'Tidak normal') {
            $('#kedudukan_trakea_keterangan_group').show();
            $('#kedudukan_trakea_keterangan').prop('required', true);
        } else {
            $('#kedudukan_trakea_keterangan_group').hide();
            $('#kedudukan_trakea_keterangan').prop('required', false);
            $('#kedudukan_trakea_keterangan').val('');
        }
    });
    // --- AKHIR PERUBAHAN BARU ---


    // Set no_rkm_medis when patient is selected
    $('input[name="registrasi_mcu_id"]').change(function() {
        $('#no_rkm_medis').val($(this).data('no_rkm_medis'));
    });

    // Trigger change events on page load
    $('#visus').trigger('change');
    $('#konjungtiva').trigger('change');
    $('#cairan_telinga').trigger('change');
    $('#gigi').trigger('change');
    $('#nyeri_tekan_kepala').trigger('change');
    $('#kgb_leher').trigger('change');
    $('#lesi_kulit').trigger('change');
    $('#massa_leher').trigger('change');
    $('#benjolan_alat_kelamin').trigger('change');
    $('#anus_hemoroid').trigger('change');
    // Trigger perubahan baru
    $('#benjolan_leher').trigger('change');
    $('#nyeri_tekan_leher').trigger('change');
    $('#kedudukan_trakea').trigger('change');
    
    // Check URL parameter for tab selection
    var urlParams = new URLSearchParams(window.location.search);
    var tab = urlParams.get('tab');
    if (tab === 'hasil') {
        $('#hasil-tab').tab('show');
    }
    
    // Real-time validation functions
    function validateGCS(value) {
        const gcsPattern = /^E[1-4]V[1-5]M[1-6]$/;
        return gcsPattern.test(value.toUpperCase());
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
    
    // Real-time validation on input change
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
    
    // Form validation before submit
    $('#soapForm').on('submit', function(e) {
        // Check if patient is selected
        if (!$('input[name="registrasi_mcu_id"]:checked').val()) {
            alert('Silakan pilih pasien terlebih dahulu!');
            e.preventDefault();
            return false;
        }
        
        // Validate all fields
        let isValid = true;
        let errorMessage = '';
        
        // Validate GCS
        const gcs = $('#gcs').val();
        if (!gcs || !validateGCS(gcs)) {
            errorMessage += '- GCS: Format tidak valid! Gunakan format E(1-4)V(1-5)M(1-6)\n';
            isValid = false;
        }
        
        // Validate Tekanan Darah
        const tekanan = $('#tekanan_darah').val();
        if (!tekanan || !validateTekananDarah(tekanan)) {
            errorMessage += '- Tekanan Darah: Format tidak valid! Gunakan format 120/80\n';
            isValid = false;
        }
        
        // Validate Nadi
        const nadi = $('#nadi').val();
        if (!nadi || !validateRange(nadi, 40, 200)) {
            errorMessage += '- Nadi: Harus antara 40-200 x/menit\n';
            isValid = false;
        }
        
        // Validate Respirasi
        const respirasi = $('#respirasi').val();
        if (!respirasi || !validateRange(respirasi, 10, 40)) {
            errorMessage += '- Respirasi: Harus antara 10-40 x/menit\n';
            isValid = false;
        }
        
        // Validate Suhu
        const suhu = $('#suhu').val();
        if (!suhu || !validateRange(suhu, 35, 42)) {
            errorMessage += '- Suhu: Harus antara 35-42°C\n';
            isValid = false;
        }
        
        // Validate SpO2
        const spo2 = $('#spo2').val();
        if (!spo2 || !validateRange(spo2, 70, 100)) {
            errorMessage += '- SpO2: Harus antara 70-100%\n';
            isValid = false;
        }
        
        // Validate Tinggi Badan
        const tinggi = $('#tinggi_badan').val();
        if (!tinggi || !validateRange(tinggi, 50, 250)) {
            errorMessage += '- Tinggi Badan: Harus antara 50-250 cm\n';
            isValid = false;
        }
        
        // Validate Berat Badan
        const berat = $('#berat_badan').val();
        if (!berat || !validateRange(berat, 2, 300)) {
            errorMessage += '- Berat Badan: Harus antara 2-300 kg\n';
            isValid = false;
        }
        
        // Validate Kekuatan Motorik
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

// Fungsi hitung IMT dengan standar Asia Pasifik
function hitungIMT() {
    const berat = parseFloat($('#berat_badan').val());
    const tinggi = parseFloat($('#tinggi_badan').val()) / 100;
    
    if (!isNaN(berat) && !isNaN(tinggi) && tinggi > 0) {
        const imt = berat / (tinggi * tinggi);
        const imtRounded = imt.toFixed(2);
        
        $('#imt').val(imtRounded);
        $('#imt_nilai').val(imtRounded);
        
        // Kategori IMT standar Asia Pasifik (tanpa celah nilai)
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

</script>
