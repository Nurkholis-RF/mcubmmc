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

// Handle delete action
if (isset($_GET['delete_id'])) {
    include '../conf/koneksi.php'; // Include hanya saat dibutuhkan
    
    try {
        $delete_id = intval($_GET['delete_id']);
        
        // Check if record exists
        $check_stmt = $koneksi->prepare("SELECT id FROM soap WHERE id = ?");
        $check_stmt->bind_param('i', $delete_id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        if ($check_result->num_rows === 0) {
            throw new Exception("Data SOAP tidak ditemukan");
        }
        
        // Delete record
        $delete_stmt = $koneksi->prepare("DELETE FROM soap WHERE id = ?");
        $delete_stmt->bind_param('i', $delete_id);
        
        if (!$delete_stmt->execute()) {
            throw new Exception("Gagal menghapus data: " . $delete_stmt->error);
        }
        
        $_SESSION['success_message'] = 'Data berhasil dihapus';
        header("Location: pemfis.php");
        exit;
        
    } catch (Exception $e) {
        $_SESSION['error_message'] = $e->getMessage();
    }
}

// Handle edit form display and update
$soapData = null;
if (isset($_GET['edit_id'])) {
    include '../conf/koneksi.php'; // Include hanya saat dibutuhkan
    
    $edit_id = intval($_GET['edit_id']);
    
    try {
        // Get SOAP data with all fields
        $stmt = $koneksi->prepare("SELECT s.*, p.nm_pasien, r.tanggal as tanggal_registrasi, 
                                  IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
                                  FROM soap s 
                                  JOIN pasien p ON s.no_rkm_medis = p.no_rkm_medis
                                  JOIN registrasi_mcu r ON s.registrasi_mcu_id = r.id
                                  LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
                                  WHERE s.id = ?");
        $stmt->bind_param('i', $edit_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            throw new Exception("Data SOAP tidak ditemukan");
        }
        
        $soapData = $result->fetch_assoc();
        
    } catch (Exception $e) {
        $_SESSION['error_message'] = $e->getMessage();
    }
}

// Handle form submission for update
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update'])) {
    include '../conf/koneksi.php'; // Include hanya saat dibutuhkan
    
    try {
        $id = intval($_POST['id']);
        
        // Validate record exists
        $check_stmt = $koneksi->prepare("SELECT id FROM soap WHERE id = ?");
        $check_stmt->bind_param('i', $id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        if ($check_result->num_rows === 0) {
            throw new Exception("Data SOAP tidak ditemukan");
        }
        
        // Process all fields from form - SESUAI DENGAN pemfis.php
        $tanggal_periksa = $_POST['tanggal_periksa'] ?? date('Y-m-d');
        
        // Initialize all fields
        $defaultValue = '';
        
        // Medical History - SAMA DENGAN pemfis.php
        $keluhan_utama = $_POST['keluhan_utama'] ?? $defaultValue;
        $riwayat_penyakit_sekarang = $_POST['riwayat_penyakit_sekarang'] ?? $defaultValue;
        $riwayat_penyakit_terdahulu = $_POST['riwayat_penyakit_terdahulu'] ?? $defaultValue;
        $riwayat_keluarga = $_POST['riwayat_keluarga'] ?? $defaultValue;
        $riwayat_pengobatan = $_POST['riwayat_pengobatan'] ?? $defaultValue;
        $riwayat_kebiasaan = $_POST['riwayat_kebiasaan'] ?? $defaultValue;
        
        // General Examination - SAMA DENGAN pemfis.php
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
        
        // Physical Examination - SAMA DENGAN pemfis.php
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
        
        // Neurological Examination - SAMA DENGAN pemfis.php
        $romberg_test = $_POST['romberg_test'] ?? $defaultValue;
        $sistem_sensorik = $_POST['sistem_sensorik'] ?? $defaultValue;
        $sistem_motorik = $_POST['sistem_motorik'] ?? $defaultValue;
        $refleks_fisiologis = $_POST['refleks_fisiologis'] ?? $defaultValue;
        $refleks_patologis = $_POST['refleks_patologis'] ?? $defaultValue;
        
        // Eye Examination - SAMA DENGAN pemfis.php
        $refleks_pupil = $_POST['refleks_pupil'] ?? $defaultValue;
        $kornea = $_POST['kornea'] ?? $defaultValue;
        $konjungtiva = $_POST['konjungtiva'] ?? $defaultValue;
        $konjungtiva_keterangan = ($konjungtiva == 'Lainnya') ? ($_POST['konjungtiva_keterangan'] ?? $defaultValue) : $defaultValue;
        $visus = $_POST['visus'] ?? $defaultValue;
        $visus_keterangan = $_POST['visus_keterangan'] ?? $defaultValue;
        $luas_lapang_pandang = $_POST['luas_lapang_pandang'] ?? $defaultValue;
        $buta_warna = $_POST['buta_warna'] ?? $defaultValue;
        
        // Smell Examination - SAMA DENGAN pemfis.php
        $bentuk_hidung = $_POST['bentuk_hidung'] ?? $defaultValue;
        $fungsi_penciuman = $_POST['fungsi_penciuman'] ?? $defaultValue;
        $polip = $_POST['polip'] ?? $defaultValue;
        
        // Hearing Examination - SAMA DENGAN pemfis.php
        $bentuk_daun_telinga = $_POST['bentuk_daun_telinga'] ?? $defaultValue;
        $peradangan_telinga = $_POST['peradangan_telinga'] ?? $defaultValue;
        $serumen = $_POST['serumen'] ?? $defaultValue;
        $cairan_telinga = $_POST['cairan_telinga'] ?? $defaultValue;
        $cairan_telinga_keterangan = ($cairan_telinga == 'Lainnya') ? ($_POST['cairan_telinga_keterangan'] ?? $defaultValue) : $defaultValue;
        $membran_tympani = $_POST['membran_tympani'] ?? $defaultValue;
        
        // Mouth Examination - SAMA DENGAN pemfis.php
        $bibir = $_POST['bibir'] ?? $defaultValue;
        $gigi = $_POST['gigi'] ?? $defaultValue;
        $gigi_keterangan = ($gigi == 'Tidak bersih' || $gigi == 'Caries dentis') ? ($_POST['gigi_keterangan'] ?? $defaultValue) : $defaultValue;
        $gusi = $_POST['gusi'] ?? $defaultValue;
        $peradangan_tonsil = $_POST['peradangan_tonsil'] ?? $defaultValue;
        
        // Neck Examination - SAMA DENGAN pemfis.php
        $benjolan_leher = $_POST['benjolan_leher'] ?? $defaultValue;
        $benjolan_leher_keterangan = ($benjolan_leher == 'Ada') ? ($_POST['benjolan_leher_keterangan'] ?? $defaultValue) : $defaultValue;
        $nyeri_tekan_leher = $_POST['nyeri_tekan_leher'] ?? $defaultValue;
        $nyeri_tekan_leher_keterangan = ($nyeri_tekan_leher == 'Ada') ? ($_POST['nyeri_tekan_leher_keterangan'] ?? $defaultValue) : $defaultValue;
        $kedudukan_trakea = $_POST['kedudukan_trakea'] ?? $defaultValue;
        $kedudukan_trakea_keterangan = ($kedudukan_trakea == 'Tidak normal') ? ($_POST['kedudukan_trakea_keterangan'] ?? $defaultValue) : $defaultValue;
        
        // Chest/Respiratory Examination - SAMA DENGAN pemfis.php
        $bentuk_dada = $_POST['bentuk_dada'] ?? $defaultValue;
        $jantung = $_POST['jantung'] ?? $defaultValue;
        $pulmo = $_POST['pulmo'] ?? $defaultValue;
        $nyeri_tekan_dada = $_POST['nyeri_tekan_dada'] ?? $defaultValue;
        
        // Abdominal Examination - SAMA DENGAN pemfis.php
        $bentuk_abdomen = $_POST['bentuk_abdomen'] ?? $defaultValue;
        $nyeri_tekan_abdomen = $_POST['nyeri_tekan_abdomen'] ?? $defaultValue;
        $peristaltik = $_POST['peristaltik'] ?? $defaultValue;
        $pembesaran_hepar = $_POST['pembesaran_hepar'] ?? $defaultValue;
        $pembesaran_lien = $_POST['pembesaran_lien'] ?? $defaultValue;
        
        // Extremities Examination - SAMA DENGAN pemfis.php
        $keterbatasan_gerak = $_POST['keterbatasan_gerak'] ?? $defaultValue;
        $kekuatan_motorik = $_POST['kekuatan_motorik'] ?? $defaultValue;

        // Genital Examination - SAMA DENGAN pemfis.php
        $benjolan_alat_kelamin = $_POST['benjolan_alat_kelamin'] ?? $defaultValue;
        $benjolan_alat_kelamin_keterangan = ($benjolan_alat_kelamin == 'Ada') ? ($_POST['benjolan_alat_kelamin_keterangan'] ?? $defaultValue) : $defaultValue;
        $anus_hemoroid = $_POST['anus_hemoroid'] ?? $defaultValue;
        $anus_hemoroid_keterangan = ($anus_hemoroid == 'Ada') ? ($_POST['anus_hemoroid_keterangan'] ?? $defaultValue) : $defaultValue;

        // Prepare update query - SESUAI DENGAN jumlah field di pemfis.php
        // Di pemfis.php: 76 field data + 3 field (no_rkm_medis, registrasi_mcu_id, tanggal_periksa) = 79 field total
        // Di UPDATE: tidak perlu update no_rkm_medis dan registrasi_mcu_id karena tidak berubah
        
        $sql = "UPDATE soap SET 
            tanggal_periksa = ?,
            keluhan_utama = ?,
            riwayat_penyakit_sekarang = ?,
            riwayat_penyakit_terdahulu = ?,
            riwayat_keluarga = ?,
            riwayat_pengobatan = ?,
            riwayat_kebiasaan = ?,
            gcs = ?,
            tekanan_darah = ?,
            nadi = ?,
            respirasi = ?,
            suhu = ?,
            spo2 = ?,
            tinggi_badan = ?,
            berat_badan = ?,
            imt_nilai = ?,
            imt_kategori = ?,
            bentuk_kepala = ?,
            nyeri_tekan_kepala = ?,
            nyeri_tekan_kepala_keterangan = ?,
            warna_kulit = ?,
            lesi_kulit = ?,
            lesi_kulit_keterangan = ?,
            kgb_leher = ?,
            kgb_leher_keterangan = ?,
            tiroid = ?,
            massa_leher = ?,
            massa_leher_keterangan = ?,
            romberg_test = ?,
            sistem_sensorik = ?,
            sistem_motorik = ?,
            refleks_fisiologis = ?,
            refleks_patologis = ?,
            refleks_pupil = ?,
            kornea = ?,
            konjungtiva = ?,
            konjungtiva_keterangan = ?,
            visus = ?,
            visus_keterangan = ?,
            luas_lapang_pandang = ?,
            buta_warna = ?,
            bentuk_hidung = ?,
            fungsi_penciuman = ?,
            polip = ?,
            bentuk_daun_telinga = ?,
            peradangan_telinga = ?,
            serumen = ?,
            cairan_telinga = ?,
            cairan_telinga_keterangan = ?,
            membran_tympani = ?,
            bibir = ?,
            gigi = ?,
            gigi_keterangan = ?,
            gusi = ?,
            peradangan_tonsil = ?,
            benjolan_leher = ?,
            benjolan_leher_keterangan = ?,
            nyeri_tekan_leher = ?,
            nyeri_tekan_leher_keterangan = ?,
            kedudukan_trakea = ?,
            kedudukan_trakea_keterangan = ?,
            bentuk_dada = ?,
            jantung = ?,
            pulmo = ?,
            nyeri_tekan_dada = ?,
            bentuk_abdomen = ?,
            nyeri_tekan_abdomen = ?,
            peristaltik = ?,
            pembesaran_hepar = ?,
            pembesaran_lien = ?,
            keterbatasan_gerak = ?,
            kekuatan_motorik = ?,
            benjolan_alat_kelamin = ?,
            benjolan_alat_kelamin_keterangan = ?,
            anus_hemoroid = ?,
            anus_hemoroid_keterangan = ?
            WHERE id = ?";

        $stmt = $koneksi->prepare($sql);
        if (!$stmt) {
            throw new Exception("Error preparing update: " . $koneksi->error);
        }

        // 76 string (field data) + 1 integer (id) = 77 karakter
        $types = str_repeat('s', 76) . 'i';

        // Bind parameters - URUTAN HARUS SAMA DENGAN QUERY DI ATAS
        $stmt->bind_param(
            $types,
            $tanggal_periksa,           // 1
            $keluhan_utama,             // 2
            $riwayat_penyakit_sekarang, // 3
            $riwayat_penyakit_terdahulu,// 4
            $riwayat_keluarga,          // 5
            $riwayat_pengobatan,        // 6
            $riwayat_kebiasaan,         // 7
            $gcs,                       // 8
            $tekanan_darah,             // 9
            $nadi,                      // 10
            $respirasi,                 // 11
            $suhu,                      // 12
            $spo2,                      // 13
            $tinggi_badan,              // 14
            $berat_badan,               // 15
            $imt_nilai,                 // 16
            $imt_kategori,              // 17
            $bentuk_kepala,             // 18
            $nyeri_tekan_kepala,        // 19
            $nyeri_tekan_kepala_keterangan, // 20
            $warna_kulit,               // 21
            $lesi_kulit,                // 22
            $lesi_kulit_keterangan,     // 23
            $kgb_leher,                 // 24
            $kgb_leher_keterangan,      // 25
            $tiroid,                    // 26
            $massa_leher,               // 27
            $massa_leher_keterangan,    // 28
            $romberg_test,              // 29
            $sistem_sensorik,           // 30
            $sistem_motorik,            // 31
            $refleks_fisiologis,        // 32
            $refleks_patologis,         // 33
            $refleks_pupil,             // 34
            $kornea,                    // 35
            $konjungtiva,               // 36
            $konjungtiva_keterangan,    // 37
            $visus,                     // 38
            $visus_keterangan,          // 39
            $luas_lapang_pandang,       // 40
            $buta_warna,                // 41
            $bentuk_hidung,             // 42
            $fungsi_penciuman,          // 43
            $polip,                     // 44
            $bentuk_daun_telinga,       // 45
            $peradangan_telinga,        // 46
            $serumen,                   // 47
            $cairan_telinga,            // 48
            $cairan_telinga_keterangan, // 49
            $membran_tympani,           // 50
            $bibir,                     // 51
            $gigi,                      // 52
            $gigi_keterangan,           // 53
            $gusi,                      // 54
            $peradangan_tonsil,         // 55
            $benjolan_leher,            // 56
            $benjolan_leher_keterangan, // 57
            $nyeri_tekan_leher,         // 58
            $nyeri_tekan_leher_keterangan, // 59
            $kedudukan_trakea,          // 60
            $kedudukan_trakea_keterangan, // 61
            $bentuk_dada,               // 62
            $jantung,                   // 63
            $pulmo,                     // 64
            $nyeri_tekan_dada,          // 65
            $bentuk_abdomen,            // 66
            $nyeri_tekan_abdomen,       // 67
            $peristaltik,               // 68
            $pembesaran_hepar,          // 69
            $pembesaran_lien,           // 70
            $keterbatasan_gerak,        // 71
            $kekuatan_motorik,          // 72
            $benjolan_alat_kelamin,     // 73
            $benjolan_alat_kelamin_keterangan, // 74
            $anus_hemoroid,             // 75
            $anus_hemoroid_keterangan,  // 76
            $id                         // 77 (integer)
        );

        if (!$stmt->execute()) {
            throw new Exception("Error executing update: " . $stmt->error);
        }

        $_SESSION['success_message'] = 'Data berhasil diperbarui';
        header("Location: edit_hapus_soap.php?edit_id=" . $id);
        exit;

    } catch (Exception $e) {
        $_SESSION['error_message'] = "Error: " . $e->getMessage();
        error_log("SOAP Update Error: " . $e->getMessage());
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

// Sekarang baru kita include file-file yang menghasilkan output
include 'header_dokter.php';
include 'sidebar_dokter.php';
include 'navbar_dokter.php';
?>

<!-- Begin Page Content -->
<div class="container-fluid">
    <!-- Page Heading -->
    <h1 class="h3 mb-4 text-gray-800"><i class="fas fa-file-medical mr-2"></i>Edit/Hapus SOAP</h1>
    
    <?= $notif ?>

    <?php if (isset($_GET['edit_id']) && !empty($soapData)): ?>
    <form method="post" id="soapForm">
        <input type="hidden" name="id" value="<?= $soapData['id'] ?>">
        <input type="hidden" name="imt_nilai" id="imt_nilai" value="<?= htmlspecialchars($soapData['imt_nilai']) ?>">
        
        <div class="card shadow mb-4">
            <div class="card-header py-3">
                <h6 class="m-0 font-weight-bold text-primary">
                    <i class="fas fa-user mr-1"></i> Data Pasien
                </h6>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>No. RM</label>
                            <input type="text" class="form-control" value="<?= htmlspecialchars($soapData['no_rkm_medis']) ?>" readonly>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>Nama Pasien</label>
                            <input type="text" class="form-control" value="<?= htmlspecialchars($soapData['nm_pasien']) ?>" readonly>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>Perusahaan</label>
                            <input type="text" class="form-control" value="<?= htmlspecialchars($soapData['perusahaan']) ?>" readonly>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>Tanggal Registrasi</label>
                            <input type="text" class="form-control" value="<?= date('d-m-Y', strtotime($soapData['tanggal_registrasi'])) ?>" readonly>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow mb-4">
            <div class="card-header py-3">
                <h6 class="m-0 font-weight-bold text-primary">
                    <i class="fas fa-file-medical mr-1"></i> Form Pemeriksaan Fisik
                </h6>
            </div>
            <div class="card-body">
                <div class="form-group">
                    <label>Tanggal Pemeriksaan</label>
                    <input type="date" name="tanggal_periksa" class="form-control" value="<?= htmlspecialchars($soapData['tanggal_periksa']) ?>" required>
                </div>

                <div class="form-section">
                    <h5>RIWAYAT PENYAKIT</h5>
                    <div class="row">
                        <div class="col-md-12">
                            <div class="form-group">
                                <label>Keluhan Utama</label>
                                <textarea name="keluhan_utama" class="form-control" placeholder="Masukkan keluhan utama pasien"><?= htmlspecialchars($soapData['keluhan_utama']) ?></textarea>
                            </div>
                        </div>
                        <div class="col-md-12">
                            <div class="form-group">
                                <label>Riwayat Penyakit Sekarang</label>
                                <textarea name="riwayat_penyakit_sekarang" class="form-control" placeholder="Masukkan riwayat penyakit saat ini"><?= htmlspecialchars($soapData['riwayat_penyakit_sekarang']) ?></textarea>
                            </div>
                        </div>
                        <div class="col-md-12">
                            <div class="form-group">
                                <label>Riwayat Penyakit Terdahulu</label>
                                <textarea name="riwayat_penyakit_terdahulu" class="form-control" placeholder="Masukkan riwayat penyakit sebelumnya"><?= htmlspecialchars($soapData['riwayat_penyakit_terdahulu']) ?></textarea>
                            </div>
                        </div>
                        <div class="col-md-12">
                            <div class="form-group">
                                <label>Riwayat Keluarga</label>
                                <textarea name="riwayat_keluarga" class="form-control" placeholder="Masukkan riwayat penyakit keluarga"><?= htmlspecialchars($soapData['riwayat_keluarga']) ?></textarea>
                            </div>
                        </div>
                        <div class="col-md-12">
                            <div class="form-group">
                                <label>Riwayat Pengobatan</label>
                                <textarea name="riwayat_pengobatan" class="form-control" placeholder="Masukkan riwayat pengobatan"><?= htmlspecialchars($soapData['riwayat_pengobatan']) ?></textarea>
                            </div>
                        </div>
                        <div class="col-md-12">
                            <div class="form-group">
                                <label>Riwayat Kebiasaan</label>
                                <textarea name="riwayat_kebiasaan" class="form-control" placeholder="Contoh: Merokok (-), Alkohol (-), Olahraga (jarang)"><?= htmlspecialchars($soapData['riwayat_kebiasaan']) ?></textarea>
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
                                <input type="text" name="gcs" class="form-control" placeholder="Contoh: E4V5M6" value="<?= htmlspecialchars($soapData['gcs']) ?>">
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Tekanan Darah (mmHg)</label>
                                <input type="text" name="tekanan_darah" class="form-control" placeholder="Contoh: 120/80" value="<?= htmlspecialchars($soapData['tekanan_darah']) ?>">
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Nadi (x/menit)</label>
                                <input type="number" name="nadi" class="form-control" placeholder="Contoh: 80" value="<?= htmlspecialchars($soapData['nadi']) ?>">
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Respirasi (x/menit)</label>
                                <input type="number" name="respirasi" class="form-control" placeholder="Contoh: 20" value="<?= htmlspecialchars($soapData['respirasi']) ?>">
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Suhu (°C)</label>
                                <input type="number" step="0.1" name="suhu" class="form-control" placeholder="Contoh: 36.8" value="<?= htmlspecialchars($soapData['suhu']) ?>">
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>SpO2 (%)</label>
                                <input type="number" name="spo2" class="form-control" placeholder="Contoh: 98" value="<?= htmlspecialchars($soapData['spo2']) ?>">
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Tinggi Badan (cm)</label>
                                <input type="number" name="tinggi_badan" id="tinggi_badan" class="form-control" placeholder="Contoh: 160" value="<?= htmlspecialchars($soapData['tinggi_badan']) ?>" onchange="hitungIMT()">
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Berat Badan (kg)</label>
                                <input type="number" name="berat_badan" id="berat_badan" class="form-control" placeholder="Contoh: 65" value="<?= htmlspecialchars($soapData['berat_badan']) ?>" onchange="hitungIMT()">
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Index Masa Tubuh</label>
                                <input type="text" name="imt" id="imt" class="form-control" readonly value="<?= htmlspecialchars($soapData['imt_nilai']) ?>">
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
                                echo generateSelectOptions('imt_kategori', $imtOptions, $soapData['imt_kategori'], 'Pilih kategori IMT');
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
                                echo generateSelectOptions('bentuk_kepala', $bentukKepalaOptions, $soapData['bentuk_kepala']);
                                ?>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>Nyeri Tekan</label>
                                <?php 
                                echo generateSelectOptions('nyeri_tekan_kepala', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], $soapData['nyeri_tekan_kepala']);
                                ?>
                            </div>
                        </div>
                        <div class="col-md-12" id="nyeri_tekan_kepala_keterangan_group">
                            <div class="form-group">
                                <label>Keterangan Nyeri Tekan Kepala</label>
                                <input type="text" name="nyeri_tekan_kepala_keterangan" id="nyeri_tekan_kepala_keterangan" class="form-control" placeholder="Jelaskan lokasi dan karakteristik nyeri" value="<?= htmlspecialchars($soapData['nyeri_tekan_kepala_keterangan']) ?>">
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
                                echo generateSelectOptions('warna_kulit', $warnaKulitOptions, $soapData['warna_kulit']);
                                ?>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>Lesi Kulit</label>
                                <?php 
                                echo generateSelectOptions('lesi_kulit', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], $soapData['lesi_kulit']);
                                ?>
                            </div>
                        </div>
                        <div class="col-md-12" id="lesi_kulit_keterangan_group">
                            <div class="form-group">
                                <label>Keterangan Lesi Kulit</label>
                                <input type="text" name="lesi_kulit_keterangan" id="lesi_kulit_keterangan" class="form-control" placeholder="Jelaskan lesi kulit yang ditemukan" value="<?= htmlspecialchars($soapData['lesi_kulit_keterangan']) ?>">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>KGB Leher</label>
                                <?php 
                                echo generateSelectOptions('kgb_leher', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], $soapData['kgb_leher']);
                                ?>
                            </div>
                        </div>
                        <div class="col-md-12" id="kgb_leher_keterangan_group">
                            <div class="form-group">
                                <label>Keterangan KGB Leher</label>
                                <input type="text" name="kgb_leher_keterangan" id="kgb_leher_keterangan" class="form-control" placeholder="Jelaskan abnormalitas KGB leher" value="<?= htmlspecialchars($soapData['kgb_leher_keterangan']) ?>">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>Tiroid</label>
                                <?php 
                                echo generateSelectOptions('tiroid', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], $soapData['tiroid']);
                                ?>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>Massa Leher</label>
                                <?php 
                                echo generateSelectOptions('massa_leher', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], $soapData['massa_leher']);
                                ?>
                            </div>
                        </div>
                        <div class="col-md-12" id="massa_leher_keterangan_group">
                            <div class="form-group">
                                <label>Keterangan Massa Leher</label>
                                <input type="text" name="massa_leher_keterangan" id="massa_leher_keterangan" class="form-control" placeholder="Jelaskan karakteristik massa leher (ukuran, lokasi, konsistensi)" value="<?= htmlspecialchars($soapData['massa_leher_keterangan']) ?>">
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
                                echo generateSelectOptions('romberg_test', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], $soapData['romberg_test']);
                                ?>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Sistem Sensorik</label>
                                <?php 
                                echo generateSelectOptions('sistem_sensorik', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], $soapData['sistem_sensorik']);
                                ?>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Sistem Motorik</label>
                                <?php 
                                echo generateSelectOptions('sistem_motorik', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], $soapData['sistem_motorik']);
                                ?>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Refleks Fisiologis</label>
                                <?php 
                                echo generateSelectOptions('refleks_fisiologis', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], $soapData['refleks_fisiologis']);
                                ?>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Refleks Patologis</label>
                                <?php 
                                echo generateSelectOptions('refleks_patologis', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], $soapData['refleks_patologis']);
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
                                echo generateSelectOptions('refleks_pupil', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], $soapData['refleks_pupil']);
                                ?>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Kornea</label>
                                <?php 
                                echo generateSelectOptions('kornea', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], $soapData['kornea']);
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
                                echo generateSelectOptions('konjungtiva', $konjungtivaOptions, $soapData['konjungtiva']);
                                ?>
                            </div>
                        </div>
                        <div class="col-md-12" id="konjungtiva_keterangan_group">
                            <div class="form-group">
                                <label>Keterangan Konjungtiva</label>
                                <input type="text" name="konjungtiva_keterangan" id="konjungtiva_keterangan" class="form-control" placeholder="Jelaskan kondisi konjungtiva" value="<?= htmlspecialchars($soapData['konjungtiva_keterangan']) ?>">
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
                                echo generateSelectOptions('visus', $visusOptions, $soapData['visus']);
                                ?>
                            </div>
                        </div>
                        <div class="col-md-12" id="visus_keterangan_group">
                            <div class="form-group">
                                <label id="visus_keterangan_label">Keterangan Visus</label>
                                <input type="text" name="visus_keterangan" id="visus_keterangan" class="form-control" placeholder="Masukkan keterangan visus" value="<?= htmlspecialchars($soapData['visus_keterangan']) ?>">
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Luas Lapang Pandang</label>
                                <?php 
                                echo generateSelectOptions('luas_lapang_pandang', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], $soapData['luas_lapang_pandang']);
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
                                echo generateSelectOptions('buta_warna', $butaWarnaOptions, $soapData['buta_warna']);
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
                                echo generateSelectOptions('bentuk_hidung', ['Simetris' => 'Simetris', 'Tidak simetris' => 'Tidak simetris'], $soapData['bentuk_hidung']);
                                ?>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>Fungsi Penciuman</label>
                                <?php 
                                echo generateSelectOptions('fungsi_penciuman', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], $soapData['fungsi_penciuman']);
                                ?>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>Polip</label>
                                <?php 
                                echo generateSelectOptions('polip', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], $soapData['polip']);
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
                                echo generateSelectOptions('bentuk_daun_telinga', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], $soapData['bentuk_daun_telinga']);
                                ?>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Peradangan</label>
                                <?php 
                                echo generateSelectOptions('peradangan_telinga', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], $soapData['peradangan_telinga']);
                                ?>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Serumen</label>
                                <?php 
                                echo generateSelectOptions('serumen', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], $soapData['serumen']);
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
                                echo generateSelectOptions('cairan_telinga', $cairanOptions, $soapData['cairan_telinga']);
                                ?>
                            </div>
                        </div>
                        <div class="col-md-12" id="cairan_telinga_keterangan_group">
                            <div class="form-group">
                                <label>Keterangan Cairan Telinga</label>
                                <input type="text" name="cairan_telinga_keterangan" id="cairan_telinga_keterangan" class="form-control" placeholder="Jelaskan jenis cairan telinga" value="<?= htmlspecialchars($soapData['cairan_telinga_keterangan']) ?>">
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Membran Timpani</label>
                                <?php 
                                echo generateSelectOptions('membran_tympani', ['Intak' => 'Intak', 'Tidak intak' => 'Tidak intak'], $soapData['membran_tympani']);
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
                                echo generateSelectOptions('bibir', $bibirOptions, $soapData['bibir']);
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
                                echo generateSelectOptions('gigi', $gigiOptions, $soapData['gigi']);
                                ?>
                            </div>
                        </div>
                        <div class="col-md-12" id="gigi_keterangan_group">
                            <div class="form-group">
                                <label>Keterangan Kondisi Gigi</label>
                                <input type="text" name="gigi_keterangan" id="gigi_keterangan" class="form-control" placeholder="Masukkan keterangan kondisi gigi" value="<?= htmlspecialchars($soapData['gigi_keterangan']) ?>">
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Gusi</label>
                                <?php 
                                echo generateSelectOptions('gusi', ['Normal' => 'Normal', 'Perdarahan' => 'Perdarahan'], $soapData['gusi']);
                                ?>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Peradangan Tonsil</label>
                                <?php 
                                echo generateSelectOptions('peradangan_tonsil', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], $soapData['peradangan_tonsil']);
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
                                echo generateSelectOptions('benjolan_leher', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], $soapData['benjolan_leher']);
                                ?>
                            </div>
                        </div>
                        <div class="col-md-12" id="benjolan_leher_keterangan_group">
                            <div class="form-group">
                                <label>Keterangan Benjolan Leher</label>
                                <input type="text" name="benjolan_leher_keterangan" id="benjolan_leher_keterangan" class="form-control" placeholder="Jelaskan benjolan pada leher" value="<?= htmlspecialchars($soapData['benjolan_leher_keterangan'] ?? '') ?>">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>Nyeri Tekan</label>
                                <?php 
                                echo generateSelectOptions('nyeri_tekan_leher', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], $soapData['nyeri_tekan_leher']);
                                ?>
                            </div>
                        </div>
                        <div class="col-md-12" id="nyeri_tekan_leher_keterangan_group">
                            <div class="form-group">
                                <label>Keterangan Nyeri Tekan Leher</label>
                                <input type="text" name="nyeri_tekan_leher_keterangan" id="nyeri_tekan_leher_keterangan" class="form-control" placeholder="Jelaskan lokasi nyeri tekan pada leher" value="<?= htmlspecialchars($soapData['nyeri_tekan_leher_keterangan'] ?? '') ?>">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>Kedudukan Trakea</label>
                                <?php 
                                echo generateSelectOptions('kedudukan_trakea', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], $soapData['kedudukan_trakea']);
                                ?>
                            </div>
                        </div>
                        <div class="col-md-12" id="kedudukan_trakea_keterangan_group">
                            <div class="form-group">
                                <label>Keterangan Kedudukan Trakea</label>
                                <input type="text" name="kedudukan_trakea_keterangan" id="kedudukan_trakea_keterangan" class="form-control" placeholder="Jelaskan abnormalitas kedudukan trakea" value="<?= htmlspecialchars($soapData['kedudukan_trakea_keterangan'] ?? '') ?>">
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
                                echo generateSelectOptions('bentuk_dada', ['Simetris' => 'Simetris', 'Tidak simetris' => 'Tidak simetris'], $soapData['bentuk_dada']);
                                ?>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Jantung</label>
                                <?php 
                                echo generateSelectOptions('jantung', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], $soapData['jantung']);
                                ?>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Pulmo</label>
                                <?php 
                                echo generateSelectOptions('pulmo', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], $soapData['pulmo']);
                                ?>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Nyeri Tekan</label>
                                <?php 
                                echo generateSelectOptions('nyeri_tekan_dada', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], $soapData['nyeri_tekan_dada']);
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
                                echo generateSelectOptions('bentuk_abdomen', ['Simetris' => 'Simetris', 'Tidak simetris' => 'Tidak simetris'], $soapData['bentuk_abdomen']);
                                ?>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Nyeri Tekan</label>
                                <?php 
                                echo generateSelectOptions('nyeri_tekan_abdomen', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], $soapData['nyeri_tekan_abdomen']);
                                ?>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Peristaltik</label>
                                <?php 
                                echo generateSelectOptions('peristaltik', ['Normal' => 'Normal', 'Tidak normal' => 'Tidak normal'], $soapData['peristaltik']);
                                ?>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Pembesaran Hepar</label>
                                <?php 
                                echo generateSelectOptions('pembesaran_hepar', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], $soapData['pembesaran_hepar']);
                                ?>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Pembesaran Lien</label>
                                <?php 
                                echo generateSelectOptions('pembesaran_lien', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], $soapData['pembesaran_lien']);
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
                                echo generateSelectOptions('keterbatasan_gerak', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], $soapData['keterbatasan_gerak']);
                                ?>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>Kekuatan Motorik</label>
                                <input type="text" name="kekuatan_motorik" class="form-control" value="<?= htmlspecialchars($soapData['kekuatan_motorik']) ?>">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="form-section">
                    <h5>PEMERIKSAAN ALAT KELAMIN (OPTIONAL)</h5>
                    <div class="row">
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>Benjolan/Massa/Pembengkakan</label>
                                <?php 
                                echo generateSelectOptions('benjolan_alat_kelamin', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], $soapData['benjolan_alat_kelamin'] ?? 'Tidak ada');
                                ?>
                            </div>
                        </div>
                        <div class="col-md-8" id="benjolan_alat_kelamin_keterangan_group">
                            <div class="form-group">
                                <label>Keterangan Benjolan/Massa/Pembengkakan</label>
                                <input type="text" name="benjolan_alat_kelamin_keterangan" id="benjolan_alat_kelamin_keterangan" class="form-control" placeholder="Jelaskan benjolan/massa/pembengkakan yang ditemukan" value="<?= htmlspecialchars($soapData['benjolan_alat_kelamin_keterangan'] ?? '') ?>">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>Anus/Hemoroid</label>
                                <?php 
                                echo generateSelectOptions('anus_hemoroid', ['Tidak ada' => 'Tidak ada', 'Ada' => 'Ada'], $soapData['anus_hemoroid'] ?? 'Tidak ada');
                                ?>
                            </div>
                        </div>
                        <div class="col-md-8" id="anus_hemoroid_keterangan_group">
                            <div class="form-group">
                                <label>Keterangan Anus/Hemoroid</label>
                                <input type="text" name="anus_hemoroid_keterangan" id="anus_hemoroid_keterangan" class="form-control" placeholder="Jelaskan kondisi anus/hemoroid" value="<?= htmlspecialchars($soapData['anus_hemoroid_keterangan'] ?? '') ?>">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="d-flex justify-content-between mt-4">
                    <button type="submit" name="update" class="btn btn-primary">
                        <i class="fas fa-save mr-1"></i> Perbarui
                    </button>
                    <a href="pemfis.php" class="btn btn-outline-secondary">
                        <i class="fas fa-arrow-left mr-1"></i> Kembali
                    </a>
                </div>
            </div>
        </div>
    </form>
    <?php elseif (!isset($_GET['edit_id'])): ?>
        <div class="alert alert-info">
            <i class="fas fa-info-circle mr-2"></i> 
            Tidak ada data yang dipilih untuk diedit. 
            <a href="pemfis.php" class="alert-link">Kembali ke halaman input</a>
        </div>
    <?php else: ?>
        <div class="alert alert-danger">
            <i class="fas fa-exclamation-triangle mr-2"></i> 
            Data tidak ditemukan atau tidak dapat diakses.
        </div>
    <?php endif; ?>
</div>
<!-- /.container-fluid -->

<?php require_once 'footer_dokter.php'; ?>

<style>
    .table-responsive { overflow-x: auto; }
    .company-column { max-width: 150px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    textarea.form-control { min-height: 100px; }
    .form-section { margin-bottom: 30px; border-bottom:1px solid #eee; padding-bottom: 20px; }
    .form-section h5 { color: #4e73df; margin-bottom: 15px; }
    .form-group label { font-weight: 500; }
    #imt { background-color: #f8f9fa; }
    #visus_keterangan_group, #gigi_keterangan_group, #konjungtiva_keterangan_group, #cairan_telinga_keterangan_group,
    #nyeri_tekan_kepala_keterangan_group, #lesi_kulit_keterangan_group, #kgb_leher_keterangan_group, #massa_leher_keterangan_group,
    #benjolan_leher_keterangan_group, #nyeri_tekan_leher_keterangan_group, #kedudukan_trakea_keterangan_group,
    #benjolan_alat_kelamin_keterangan_group, #anus_hemoroid_keterangan_group { 
        display: none; 
        margin-top: 10px; 
    }
    .card-header {
        background-color: #f8f9fa;
        border-bottom: 1px solid #e3e6f0;
    }
    .btn-primary {
        background-color: #4e73df;
        border-color: #4e73df;
    }
    .btn-outline-secondary {
        color: #6c757d;
        border-color: #6c757d;
    }
</style>

<script src="../assets/sb-admin-2/vendor/jquery/jquery.min.js"></script>
<script>
$(document).ready(function() {
    // Visus field change handler
    $('#visus').change(function() {
        // Selalu tampilkan kolom keterangan untuk semua pilihan kecuali kosong
        if ($(this).val() !== '') {
            $('#visus_keterangan_group').show();
            $('#visus_keterangan').prop('required', true);
            
            // Set placeholder dan label berdasarkan pilihan
            var placeholder = '';
            var label = '';
            
            switch($(this).val()) {
                case 'Normal tanpa kacamata':
                    placeholder = 'Contoh: Visus 20/20, tanpa keluhan';
                    label = 'Keterangan Visus Normal Tanpa Kacamata';
                    break;
                case 'Normal dengan koreksi kaca':
                    placeholder = 'Contoh: Visus 20/20 dengan kacamata -2.0';
                    label = 'Keterangan Visus Normal Dengan Koreksi Kaca';
                    break;
                case 'Abnormal':
                    placeholder = 'Jelaskan abnormalitas yang ditemukan';
                    label = 'Keterangan Abnormalitas';
                    break;
                case 'OD':
                    placeholder = 'Contoh: Visus 20/40, minus -1.5';
                    label = 'Nilai Visus OD (Mata Kanan)';
                    break;
                case 'OS':
                    placeholder = 'Contoh: Visus 20/30, minus -1.0';
                    label = 'Nilai Visus OS (Mata Kiri)';
                    break;
                default:
                    placeholder = 'Masukkan keterangan visus';
                    label = 'Keterangan Visus';
            }
            
            $('#visus_keterangan').attr('placeholder', placeholder);
            $('#visus_keterangan_label').text(label);
        } else {
            $('#visus_keterangan_group').hide();
            $('#visus_keterangan').prop('required', false);
            $('#visus_keterangan').val('');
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

    // Trigger change events on page load berdasarkan data yang ada
    if ($('#visus').val() !== '') {
        $('#visus').trigger('change');
    }
    if ($('#konjungtiva').val() === 'Lainnya') {
        $('#konjungtiva_keterangan_group').show();
    }
    if ($('#cairan_telinga').val() === 'Lainnya') {
        $('#cairan_telinga_keterangan_group').show();
    }
    if ($('#gigi').val() === 'Tidak bersih' || $('#gigi').val() === 'Caries dentis') {
        $('#gigi_keterangan_group').show();
    }
    if ($('#nyeri_tekan_kepala').val() === 'Ada') {
        $('#nyeri_tekan_kepala_keterangan_group').show();
    }
    if ($('#lesi_kulit').val() === 'Ada') {
        $('#lesi_kulit_keterangan_group').show();
    }
    if ($('#kgb_leher').val() === 'Tidak normal') {
        $('#kgb_leher_keterangan_group').show();
    }
    if ($('#massa_leher').val() === 'Ada') {
        $('#massa_leher_keterangan_group').show();
    }
    if ($('#benjolan_leher').val() === 'Ada') {
        $('#benjolan_leher_keterangan_group').show();
    }
    if ($('#nyeri_tekan_leher').val() === 'Ada') {
        $('#nyeri_tekan_leher_keterangan_group').show();
    }
    if ($('#kedudukan_trakea').val() === 'Tidak normal') {
        $('#kedudukan_trakea_keterangan_group').show();
    }
    if ($('#benjolan_alat_kelamin').val() === 'Ada') {
        $('#benjolan_alat_kelamin_keterangan_group').show();
    }
    if ($('#anus_hemoroid').val() === 'Ada') {
        $('#anus_hemoroid_keterangan_group').show();
    }

    // Validasi form sebelum submit
    $('#soapForm').on('submit', function(e) {
        let isValid = true;
        let errorMessage = '';
        
        // Validasi GCS
        const gcs = $('#gcs').val();
        if (gcs && !/^E[1-4]V[1-5]M[1-6]$/.test(gcs.toUpperCase())) {
            errorMessage += '- GCS: Format tidak valid! Gunakan format E(1-4)V(1-5)M(1-6)\n';
            isValid = false;
        }
        
        // Validasi Tekanan Darah
        const tekanan = $('#tekanan_darah').val();
        if (tekanan && !/^\d{2,3}\/\d{2,3}$/.test(tekanan)) {
            errorMessage += '- Tekanan Darah: Format tidak valid! Gunakan format 120/80\n';
            isValid = false;
        }
        
        // Validasi Kekuatan Motorik
        const motorik = $('#kekuatan_motorik').val();
        if (motorik && !/^[0-5]\/[0-5]\/[0-5]\/[0-5]$/.test(motorik)) {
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

// Panggil saat halaman dimuat untuk menghitung awal
$(document).ready(function() {
    hitungIMT();
});
</script>
