<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

$username = $_SESSION['user'];
$title = "Input SOAP";
$notif = '';
$pasienList = [];
$hasilSOAP = [];

include 'header.php';
include '../conf/koneksi.php';

// Filter parameters
$tanggal_mulai = $_GET['tanggal_mulai'] ?? date('Y-m-d', strtotime('-1 week'));
$tanggal_selesai = $_GET['tanggal_selesai'] ?? date('Y-m-d');
$perusahaan_filter = $_GET['perusahaan'] ?? '';
$nama_filter = $_GET['nama'] ?? '';

// Query patients with filter
$query_pasien = "SELECT r.id as registrasi_id, r.no_rkm_medis, p.nm_pasien, 
                IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan, r.tanggal,
                CASE WHEN s.id IS NOT NULL THEN 'Sudah' ELSE 'Belum' END as status_soap
                FROM registrasi_mcu r 
                JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis 
                LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
                LEFT JOIN soap s ON r.id = s.registrasi_mcu_id
                WHERE 1=1";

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
    $notif = '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
}

// Get existing SOAP results
try {
    $qHasil = $koneksi->query("SELECT s.*, p.nm_pasien, r.tanggal as tanggal_registrasi, 
                              IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
                              FROM soap s 
                              JOIN pasien p ON s.no_rkm_medis = p.no_rkm_medis
                              JOIN registrasi_mcu r ON s.registrasi_mcu_id = r.id
                              LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
                              ORDER BY s.tanggal_periksa DESC");
                              
    if ($qHasil) {
        while ($h = $qHasil->fetch_assoc()) {
            $hasilSOAP[] = $h;
        }
    } else {
        throw new Exception("Error querying hasil SOAP: " . $koneksi->error);
    }
} catch (Exception $e) {
    $notif = '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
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

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit'])) {
    try {
        // Process all fields from the form
        $registrasi_mcu_id = $_POST['registrasi_mcu_id'] ?? '';
        $no_rkm_medis = $_POST['no_rkm_medis'] ?? '';
        $tanggal_periksa = $_POST['tanggal_periksa'] ?? date('Y-m-d');
        
        // Initialize all fields
        $defaultValue = '';
        
        // Medical History
        $keluhan_utama = $_POST['keluhan_utama'] ?? $defaultValue;
        $riwayat_penyakit_sekarang = $_POST['riwayat_penyakit_sekarang'] ?? $defaultValue;
        $riwayat_penyakit_terdahulu = $_POST['riwayat_penyakit_terdahulu'] ?? $defaultValue;
        $riwayat_keluarga = $_POST['riwayat_keluarga'] ?? $defaultValue;
        $riwayat_pengobatan = $_POST['riwayat_pengobatan'] ?? $defaultValue;
        $riwayat_kebiasaan = $_POST['riwayat_kebiasaan'] ?? $defaultValue;
        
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
        
        // Physical Examination
        $bentuk_kepala = $_POST['bentuk_kepala'] ?? $defaultValue;
        $nyeri_tekan_kepala = $_POST['nyeri_tekan_kepala'] ?? $defaultValue;
        $warna_kulit = $_POST['warna_kulit'] ?? $defaultValue;
        $lesi_kulit = $_POST['lesi_kulit'] ?? $defaultValue;
        $lesi_kulit_keterangan = ($lesi_kulit == 'Ada') ? ($_POST['lesi_kulit_keterangan'] ?? $defaultValue) : $defaultValue;
        $kgb_leher = $_POST['kgb_leher'] ?? $defaultValue;
        $tiroid = $_POST['tiroid'] ?? $defaultValue;
        $massa_leher = $_POST['massa_leher'] ?? $defaultValue;
        
        // Neurological Examination
        $romberg_test = $_POST['romberg_test'] ?? $defaultValue;
        $sistem_sensorik = $_POST['sistem_sensorik'] ?? $defaultValue;
        $sistem_motorik = $_POST['sistem_motorik'] ?? $defaultValue;
        $refleks_fisiologis = $_POST['refleks_fisiologis'] ?? $defaultValue;
        $refleks_patologis = $_POST['refleks_patologis'] ?? $defaultValue;
        
        // Eye Examination - MODIFIED: Changed visus options
        $refleks_pupil = $_POST['refleks_pupil'] ?? $defaultValue;
        $kornea = $_POST['kornea'] ?? $defaultValue;
        $konjungtiva = $_POST['konjungtiva'] ?? $defaultValue;
        $konjungtiva_keterangan = ($konjungtiva == 'Lainnya') ? ($_POST['konjungtiva_keterangan'] ?? $defaultValue) : $defaultValue;
        $visus = $_POST['visus'] ?? $defaultValue;
        // MODIFIED: Always capture visus_keterangan regardless of selection
        $visus_keterangan = $_POST['visus_keterangan'] ?? $defaultValue;
        $luas_lapang_pandang = $_POST['luas_lapang_pandang'] ?? $defaultValue;
        $buta_warna = $_POST['buta_warna'] ?? $defaultValue;
        
        // Smell Examination
        $bentuk_hidung = $_POST['bentuk_hidung'] ?? $defaultValue;
        $fungsi_penciuman = $_POST['fungsi_penciuman'] ?? $defaultValue;
        $polip = $_POST['polip'] ?? $defaultValue;
        
        // Hearing Examination - MODIFIED: Added cairan_telinga_keterangan field
        $bentuk_daun_telinga = $_POST['bentuk_daun_telinga'] ?? $defaultValue;
        $peradangan_telinga = $_POST['peradangan_telinga'] ?? $defaultValue;
        $serumen = $_POST['serumen'] ?? $defaultValue;
        $cairan_telinga = $_POST['cairan_telinga'] ?? $defaultValue;
        $cairan_telinga_keterangan = ($cairan_telinga == 'Lainnya') ? ($_POST['cairan_telinga_keterangan'] ?? $defaultValue) : $defaultValue;
        $membran_tympani = $_POST['membran_tympani'] ?? $defaultValue;
        
        // Mouth Examination - MODIFIED: Added gigi_keterangan field
        $bibir = $_POST['bibir'] ?? $defaultValue;
        $gigi = $_POST['gigi'] ?? $defaultValue;
        $gigi_keterangan = ($gigi == 'Tidak bersih' || $gigi == 'Caries dentis') ? ($_POST['gigi_keterangan'] ?? $defaultValue) : $defaultValue;
        $gusi = $_POST['gusi'] ?? $defaultValue;
        $peradangan_tonsil = $_POST['peradangan_tonsil'] ?? $defaultValue;
        
        // Neck Examination
        $benjolan_leher = $_POST['benjolan_leher'] ?? $defaultValue;
        $nyeri_tekan_leher = $_POST['nyeri_tekan_leher'] ?? $defaultValue;
        $kedudukan_trakea = $_POST['kedudukan_trakea'] ?? $defaultValue;
        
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
        
  
       $placeholders = implode(',', array_fill(0, 71, '?'));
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
    benjolan_leher, nyeri_tekan_leher, kedudukan_trakea,
    bentuk_dada, jantung, pulmo, nyeri_tekan_dada,
    bentuk_abdomen, nyeri_tekan_abdomen, peristaltik, pembesaran_hepar, pembesaran_lien,
    keterbatasan_gerak, kekuatan_motorik
) VALUES ($placeholders)";

        $stmt = $koneksi->prepare($sql);
        if (!$stmt) {
            throw new Exception("Error preparing insert: " . $koneksi->error);
        }

       $types = 'sis'.str_repeat('s', 68);
        
       $lesi_kulit = $_POST['lesi_kulit'] ?? $defaultValue;
$lesi_kulit_keterangan = ($lesi_kulit == 'Ada') ? ($_POST['lesi_kulit_keterangan'] ?? $defaultValue) : $defaultValue;

$nyeri_tekan_kepala = $_POST['nyeri_tekan_kepala'] ?? $defaultValue;
$nyeri_tekan_kepala_keterangan = ($nyeri_tekan_kepala == 'Ada') ? ($_POST['nyeri_tekan_kepala_keterangan'] ?? $defaultValue) : $defaultValue;

$kgb_leher = $_POST['kgb_leher'] ?? $defaultValue;
$kgb_leher_keterangan = ($kgb_leher == 'Tidak normal') ? ($_POST['kgb_leher_keterangan'] ?? $defaultValue) : $defaultValue;

$massa_leher = $_POST['massa_leher'] ?? $defaultValue;
$massa_leher_keterangan = ($massa_leher == 'Ada') ? ($_POST['massa_leher_keterangan'] ?? $defaultValue) : $defaultValue;

$bound = $stmt->bind_param(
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
    $benjolan_leher, $nyeri_tekan_leher, $kedudukan_trakea,
    $bentuk_dada, $jantung, $pulmo, $nyeri_tekan_dada,
    $bentuk_abdomen, $nyeri_tekan_abdomen, $peristaltik, $pembesaran_hepar, $pembesaran_lien,
    $keterbatasan_gerak, $kekuatan_motorik
);

        if (!$bound) {
            throw new Exception("Error binding parameters: " . $stmt->error);
        }

        if (!$stmt->execute()) {
            throw new Exception("Error executing insert: " . $stmt->error);
        }

        $notif = '<div class="alert alert-success">Data saved successfully</div>';
        header("Location: input_soap.php");
        exit;

    } catch (Exception $e) {
        $notif = '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
        error_log("SOAP Error: " . $e->getMessage());
    }
}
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
    <style>
        .table-responsive { overflow-x: auto; }
        .company-column { max-width: 150px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        textarea.form-control { min-height: 100px; }
        .form-section { margin-bottom: 30px; border-bottom: 1px solid #eee; padding-bottom: 20px; }
        .form-section h5 { color: #4e73df; margin-bottom: 20px; }
        .form-group label { font-weight: 600; }
        #imt { background-color: #f8f9fa; }
        #visus_keterangan_group, #gigi_keterangan_group, #konjungtiva_keterangan_group, #cairan_telinga_keterangan_group { display: none; margin-top: 10px; }
    </style>
</head>
<body id="page-top">
    <div id="wrapper">
        <?php include 'sidebar.php'; ?>
        <div id="content-wrapper" class="d-flex flex-column">
            <div id="content">
                <?php include 'navbar.php'; ?>
                <div class="container-fluid">
                    <h1 class="h3 mb-4 text-gray-800">Input Pemeriksaan Fisik</h1>
                    <?= $notif ?>

                    <ul class="nav nav-tabs mb-4" id="myTab" role="tablist">
                        <li class="nav-item">
                            <a class="nav-link active" id="input-tab" data-toggle="tab" href="#input" role="tab">
                                <i class="fas fa-edit mr-1"></i> Form Input
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" id="hasil-tab" data-toggle="tab" href="#hasil" role="tab">
                                <i class="fas fa-list mr-1"></i> Hasil
                            </a>
                        </li>
                    </ul>

                    <div class="tab-content" id="myTabContent">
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

                            <form method="post" id="soapForm">
                                <input type="hidden" name="no_rkm_medis" id="no_rkm_medis">
                                <input type="hidden" name="imt_nilai" id="imt_nilai">
                                
                                <div class="card shadow mb-4">
                                    <div class="card-header py-3">
                                        <h6 class="m-0 font-weight-bold text-primary">
                                            <i class="fas fa-user mr-1"></i> Pilih Pasien
                                        </h6>
                                    </div>
                                    <div class="card-body">
                                        <?php if (empty($pasienList)): ?>
                                            <div class="alert alert-warning">Tidak ada pasien ditemukan</div>
                                        <?php else: ?>
                                            <div class="table-responsive">
                                                <table class="table table-bordered">
                                                    <thead>
                                                        <tr>
                                                            <th>Pilih</th>
                                                            <th>No. RM</th>
                                                            <th>Nama Pasien</th>
                                                            <th>Perusahaan</th>
                                                            <th>Tanggal Daftar</th>
                                                            <th>Status Pemeriksaan Fisik</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <?php foreach ($pasienList as $p): ?>
                                                        <tr>
                                                            <td class="text-center">
                                                                <input type="radio" name="registrasi_mcu_id" value="<?= $p['registrasi_id'] ?>" 
                                                                       data-no_rkm_medis="<?= $p['no_rkm_medis'] ?>" required>
                                                            </td>
                                                            <td><?= htmlspecialchars($p['no_rkm_medis']) ?></td>
                                                            <td><?= htmlspecialchars($p['nm_pasien']) ?></td>
                                                            <td class="company-column"><?= htmlspecialchars($p['perusahaan'] ?? '-') ?></td>
                                                            <td><?= date('d-m-Y', strtotime($p['tanggal'])) ?></td>
                                                            <td class="text-center">
                                                                <?php if ($p['status_soap'] == 'Sudah'): ?>
                                                                    <span class="badge badge-success">Sudah</span>
                                                                <?php else: ?>
                                                                    <span class="badge badge-warning">Belum</span>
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

                                        <div class="form-section">
                                            <h5>RIWAYAT PENYAKIT</h5>
                                            <div class="row">
                                                <div class="col-md-12">
                                                    <div class="form-group">
                                                        <label>Keluhan Utama</label>
                                                        <textarea name="keluhan_utama" class="form-control" placeholder="Masukkan keluhan utama pasien"></textarea>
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
                                                        <input type="text" name="gcs" class="form-control" placeholder="Contoh: E4V5M6">
                                                    </div>
                                                </div>
                                                <div class="col-md-3">
                                                    <div class="form-group">
                                                        <label>Tekanan Darah (mmHg)</label>
                                                        <input type="text" name="tekanan_darah" class="form-control" placeholder="Contoh: 120/80">
                                                    </div>
                                                </div>
                                                <div class="col-md-3">
                                                    <div class="form-group">
                                                        <label>Nadi (x/menit)</label>
                                                        <input type="number" name="nadi" class="form-control" placeholder="Contoh: 80">
                                                    </div>
                                                </div>
                                                <div class="col-md-3">
                                                    <div class="form-group">
                                                        <label>Respirasi (x/menit)</label>
                                                        <input type="number" name="respirasi" class="form-control" placeholder="Contoh: 20">
                                                    </div>
                                                </div>
                                                <div class="col-md-3">
                                                    <div class="form-group">
                                                        <label>Suhu (°C)</label>
                                                        <input type="number" step="0.1" name="suhu" class="form-control" placeholder="Contoh: 36.8">
                                                    </div>
                                                </div>
                                                <div class="col-md-3">
                                                    <div class="form-group">
                                                        <label>SpO2 (%)</label>
                                                        <input type="number" name="spo2" class="form-control" placeholder="Contoh: 98">
                                                    </div>
                                                </div>
                                                <div class="col-md-3">
                                                    <div class="form-group">
                                                        <label>Tinggi Badan (cm)</label>
                                                        <input type="number" name="tinggi_badan" id="tinggi_badan" class="form-control" placeholder="Contoh: 160" onchange="hitungIMT()">
                                                    </div>
                                                </div>
                                                <div class="col-md-3">
                                                    <div class="form-group">
                                                        <label>Berat Badan (kg)</label>
                                                        <input type="number" name="berat_badan" id="berat_badan" class="form-control" placeholder="Contoh: 65" onchange="hitungIMT()">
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
                                                        <label>Kategori IMT</label>
                                                        <?php 
                                                        $imtOptions = [
                                                            'Underweight' => 'Underweight (<18,5)',
                                                            'Normal' => 'Normal (18,5–25,0)',
                                                            'Overweight' => 'Overweight (25,1–27,0)',
                                                            'Obesitas' => 'Obesitas (>27,0)'
                                                        ];
                                                        echo generateSelectOptions('imt_kategori', $imtOptions, '', 'Pilih kategori IMT');
                                                        ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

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

<!-- Tambahkan kolom keterangan nyeri tekan kepala -->
<div class="col-md-12" id="nyeri_tekan_kepala_keterangan_group" style="display: none;">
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

<!-- Tambahkan kolom keterangan lesi kulit (awalnya hidden) -->
<div class="col-md-12" id="lesi_kulit_keterangan_group" style="display: none;">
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

<!-- Tambahkan kolom keterangan KGB leher -->
<div class="col-md-12" id="kgb_leher_keterangan_group" style="display: none;">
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

<!-- Tambahkan kolom keterangan massa leher -->
<div class="col-md-12" id="massa_leher_keterangan_group" style="display: none;">
    <div class="form-group">
        <label>Keterangan Massa Leher</label>
        <input type="text" name="massa_leher_keterangan" id="massa_leher_keterangan" class="form-control" placeholder="Jelaskan karakteristik massa leher (ukuran, lokasi, konsistensi)">
    </div>
</div>
                                            </div>
                                        </div>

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
                                                        // MODIFIED: Added anemis and ikterik options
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
                                                        <input type="text" name="visus_keterangan" id="visus_keterangan" class="form-control" placeholder="Masukkan keterangan visus");
                                                        ?>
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
                                                        echo generateSelectOptions('buta_warna', ['Tidak' => 'Tidak', 'Ada' => 'Ada'], 'Tidak');
                                                        ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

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
                                                        // MODIFIED: Added option for manual input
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
                                                        <input type="text" name="cairan_telinga_keterangan" id="cairan_telinga_keterangan" class="form-control" placeholder="Jelaskan jenis cairan telinga");
                                                        ?>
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
                                                        // MODIFIED: Added caries dentis option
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
                                                <div class="col-md-4">
                                                    <div class="form-group">
                                                        <label>Nyeri Tekan</label>
                                                        <?php 
                                                        echo generateSelectOptions('nyeri_tekan_leher', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], 'Tidak ada');
                                                        ?>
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
                                            </div>
                                        </div>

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
                                                        <input type="text" name="kekuatan_motorik" class="form-control" value="5/5/5/5">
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

                        <div class="tab-pane fade" id="hasil" role="tabpanel">
                            <div class="card shadow mb-4">
                                <div class="card-header py-3 d-flex justify-content-between align-items-center">
                                    <h6 class="m-0 font-weight-bold text-primary">Data Hasil Pemeriksaan Fisik</h6>
                                    <div>
                                        <a href="input_soap.php" class="btn btn-sm btn-primary">
                                            <i class="fas fa-plus mr-1"></i> Baru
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
                                                    <th>ID Reg</th>
                                                    <th>Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($hasilSOAP as $i => $row): ?>
                                                <tr>
                                                    <td><?= $i+1 ?></td>
                                                    <td><?= date('d-m-Y', strtotime($row['tanggal_periksa'])) ?></td>
                                                    <td><?= htmlspecialchars($row['no_rkm_medis']) ?></td>
                                                    <td><?= htmlspecialchars($row['nm_pasien']) ?></td>
                                                    <td class="company-column"><?= htmlspecialchars($row['perusahaan'] ?? '-') ?></td>
                                                    <td><?= htmlspecialchars($row['registrasi_mcu_id']) ?></td>
                                                    <td class="text-center">
                                                        <button class="btn btn-sm btn-info btn-detail" data-id="<?= $row['id'] ?>">
                                                            <i class="fas fa-eye"></i>
                                                        </button>
                                                        <a href="edit_hapus_soap.php?edit_id=<?= $row['id'] ?>" class="btn btn-sm btn-warning">
                                                            <i class="fas fa-edit"></i>
                                                        </a>
                                                        <a href="edit_hapus_soap.php?delete_id=<?= $row['id'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('Yakin ingin menghapus data ini?')">
                                                            <i class="fas fa-trash"></i>
                                                        </a>
                                                        <a href="cetak_soap.php?registrasi_mcu_id=<?= $row['registrasi_mcu_id'] ?>" target="_blank" class="btn btn-sm btn-success">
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
            <?php include 'footer.php'; ?>
        </div>
    </div>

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

    <script src="../assets/sb-admin-2/vendor/jquery/jquery.min.js"></script>
    <script src="../assets/sb-admin-2/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/sb-admin-2/js/sb-admin-2.min.js"></script>
    <script src="../assets/sb-admin-2/vendor/datatables/jquery.dataTables.min.js"></script>
    <script src="../assets/sb-admin-2/vendor/datatables/dataTables.bootstrap4.min.js"></script>
    <script>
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
    // Selalu tampilkan kolom keterangan untuk semua pilihan kecuali kosong
    if ($(this).val() !== '') {
        $('#visus_keterangan_group').show();
        $('#visus_keterangan').prop('required', true);
        
        // Set placeholder berdasarkan pilihan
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

// Trigger perubahan saat halaman dimuat
$('#nyeri_tekan_kepala').trigger('change');
$('#kgb_leher').trigger('change');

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

// Trigger perubahan saat halaman dimuat
$('#massa_leher').trigger('change');

// Jangan lupa trigger perubahan saat halaman dimuat
$('#lesi_kulit').trigger('change');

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

        // Gigi field change handler - MODIFIED: Show keterangan for both "Tidak bersih" and "Caries dentis"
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

        // Set no_rkm_medis when patient is selected
        $('input[name="registrasi_mcu_id"]').change(function() {
            $('#no_rkm_medis').val($(this).data('no_rkm_medis'));
        });

        // Trigger change events on page load
        $('#visus').trigger('change');
        $('#konjungtiva').trigger('change');
        $('#cairan_telinga').trigger('change');
        $('#gigi').trigger('change');
    });

    // Fungsi hitung IMT
    function hitungIMT() {
        const berat = parseFloat($('#berat_badan').val());
        const tinggi = parseFloat($('#tinggi_badan').val()) / 100; // Konversi cm ke m
        
        if (!isNaN(berat) && !isNaN(tinggi) && tinggi > 0) {
            const imt = berat / (tinggi * tinggi);
            const imtRounded = imt.toFixed(2);
            
            $('#imt').val(imtRounded);
            $('#imt_nilai').val(imtRounded);
            
            // Set kategori otomatis
            let kategori = '';
            if (imt < 18.5) {
                kategori = 'Underweight';
            } else if (imt >= 18.5 && imt <= 25.0) {
                kategori = 'Normal';
            } else if (imt > 25.0 && imt <= 27.0) {
                kategori = 'Overweight';
            } else {
                kategori = 'Obesitas';
            }
            
            $('#imt_kategori').val(kategori);
        }
    }

    // Panggil saat halaman dimuat untuk menghitung awal
    $(document).ready(function() {
        hitungIMT();
    });
    </script>
</body>
</html>
