<?php
// =============================================================================
// REKAP DATA PASIEN - DETAIL LENGKAP MCU
// =============================================================================

// 1. INISIALISASI & KEAMANAN
// =============================================================================
session_start();

// Cek login dan role admin
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// =============================================================================
// 2. KONEKSI DATABASE
// =============================================================================
require_once '../conf/koneksi.php';

// =============================================================================
// 3. HANDLE PARAMETER
// =============================================================================
$no_rkm_medis = isset($_GET['no_rkm_medis']) ? $_GET['no_rkm_medis'] : '';
$nama_pasien = isset($_GET['nama']) ? $_GET['nama'] : '';

if (empty($no_rkm_medis)) {
    header("Location: monitoring_admin.php");
    exit;
}

// =============================================================================
// 4. GET DATA PASIEN
// =============================================================================

/**
 * Fungsi untuk mendapatkan data lengkap pasien berdasarkan no_rkm_medis
 */
function getPasienData($koneksi, $no_rkm_medis) {
    $query = "
        SELECT 
            p.*,
            r.id AS registrasi_id,
            r.tanggal AS mcu_date,
            r.kode_perusahaan,
            r.paket_id,
            r.tindakan_ids,
            pr.nama_perusahaan
        FROM pasien p
        JOIN registrasi_mcu r ON p.no_rkm_medis = r.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE p.no_rkm_medis = ?
        ORDER BY r.tanggal DESC
        LIMIT 1
    ";
    
    $stmt = $koneksi->prepare($query);
    if (!$stmt) {
        return null;
    }
    
    $stmt->bind_param("s", $no_rkm_medis);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    
    return $data;
}

/**
 * Fungsi untuk mendapatkan data resume medis
 */
function getResumeMedis($koneksi, $registrasi_id) {
    $query = "SELECT * FROM resume_medis WHERE registrasi_mcu_id = ?";
    $stmt = $koneksi->prepare($query);
    if (!$stmt) {
        return null;
    }
    
    $stmt->bind_param("i", $registrasi_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    
    return $data;
}

/**
 * Fungsi untuk mendapatkan data pemeriksaan fisik (SOAP)
 */
function getSoapData($koneksi, $registrasi_id) {
    $query = "SELECT * FROM soap WHERE registrasi_mcu_id = ?";
    $stmt = $koneksi->prepare($query);
    if (!$stmt) {
        return null;
    }
    
    $stmt->bind_param("i", $registrasi_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    
    return $data;
}

/**
 * Fungsi untuk mendapatkan data EKG
 */
function getEKGData($koneksi, $registrasi_id) {
    $query = "SELECT * FROM ekg WHERE registrasi_mcu_id = ?";
    $stmt = $koneksi->prepare($query);
    if (!$stmt) {
        return null;
    }
    
    $stmt->bind_param("i", $registrasi_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    
    return $data;
}

/**
 * Fungsi untuk mendapatkan data Treadmill
 */
function getTreadmillData($koneksi, $registrasi_id) {
    $query = "SELECT * FROM treadmill WHERE registrasi_mcu_id = ?";
    $stmt = $koneksi->prepare($query);
    if (!$stmt) {
        return null;
    }
    
    $stmt->bind_param("i", $registrasi_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    
    return $data;
}

/**
 * Fungsi untuk mendapatkan data Napfa
 */
function getNapfaData($koneksi, $registrasi_id) {
    $query = "SELECT * FROM napfa_results WHERE registrasi_mcu_id = ?";
    $stmt = $koneksi->prepare($query);
    if (!$stmt) {
        return null;
    }
    
    $stmt->bind_param("i", $registrasi_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    
    return $data;
}

/**
 * Fungsi untuk mendapatkan data Spirometri
 */
function getSpirometriData($koneksi, $registrasi_id) {
    $query = "SELECT * FROM spirometri WHERE registrasi_mcu_id = ?";
    $stmt = $koneksi->prepare($query);
    if (!$stmt) {
        return null;
    }
    
    $stmt->bind_param("i", $registrasi_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    
    return $data;
}

/**
 * Fungsi untuk mendapatkan data Audiometri
 */
function getAudiometriData($koneksi, $registrasi_id) {
    $query = "SELECT * FROM audiometri WHERE registrasi_mcu_id = ?";
    $stmt = $koneksi->prepare($query);
    if (!$stmt) {
        return null;
    }
    
    $stmt->bind_param("i", $registrasi_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    
    return $data;
}

/**
 * Fungsi untuk mendapatkan data Radiologi
 */
function getRadiologiData($koneksi, $registrasi_id) {
    $query = "SELECT * FROM radiologi WHERE registrasi_mcu_id = ?";
    $stmt = $koneksi->prepare($query);
    if (!$stmt) {
        return null;
    }
    
    $stmt->bind_param("i", $registrasi_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = [];
    while ($row = $result->fetch_assoc()) {
        $data[] = $row;
    }
    $stmt->close();
    
    return $data;
}

/**
 * Fungsi untuk mendapatkan data Pemeriksaan Mata
 */
function getMataData($koneksi, $registrasi_id) {
    $query = "SELECT * FROM pemeriksaan_mata WHERE registrasi_mcu_id = ?";
    $stmt = $koneksi->prepare($query);
    if (!$stmt) {
        return null;
    }
    
    $stmt->bind_param("i", $registrasi_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    
    return $data;
}

/**
 * Fungsi untuk mendapatkan data Cardiovascular Scores
 */
function getCardiovascularData($koneksi, $registrasi_id) {
    $query = "SELECT * FROM cardiovascular_scores WHERE registrasi_mcu_id = ?";
    $stmt = $koneksi->prepare($query);
    if (!$stmt) {
        return null;
    }
    
    $stmt->bind_param("i", $registrasi_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    
    return $data;
}

/**
 * Fungsi untuk mendapatkan data SRQ20
 */
function getSRQ20Data($koneksi, $registrasi_id) {
    $query = "SELECT * FROM srq20 WHERE registrasi_mcu_id = ?";
    $stmt = $koneksi->prepare($query);
    if (!$stmt) {
        return null;
    }
    
    $stmt->bind_param("i", $registrasi_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    
    return $data;
}

/**
 * Fungsi untuk mendapatkan data SRQ29
 */
function getSRQ29Data($koneksi, $registrasi_id) {
    $query = "SELECT * FROM srq29 WHERE registrasi_mcu_id = ?";
    $stmt = $koneksi->prepare($query);
    if (!$stmt) {
        return null;
    }
    
    $stmt->bind_param("i", $registrasi_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    
    return $data;
}

/**
 * Fungsi untuk mendapatkan data SDSK
 */
function getSDSKData($koneksi, $registrasi_id) {
    $query = "SELECT * FROM sdsk WHERE registrasi_mcu_id = ?";
    $stmt = $koneksi->prepare($query);
    if (!$stmt) {
        return null;
    }
    
    $stmt->bind_param("i", $registrasi_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    
    return $data;
}

/**
 * Fungsi untuk mendapatkan data Harvard Step Test
 */
function getHarvardData($koneksi, $registrasi_id) {
    $query = "SELECT * FROM harvard_step_test WHERE registrasi_mcu_id = ?";
    $stmt = $koneksi->prepare($query);
    if (!$stmt) {
        return null;
    }
    
    $stmt->bind_param("i", $registrasi_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    
    return $data;
}

/**
 * Fungsi untuk mendapatkan data laboratorium detail
 * Query diperbaiki dengan JOIN yang benar
 */
function getLaboratoriumDetail($koneksi, $registrasi_id) {
    $query = "
        SELECT 
            hj.jenis_pemeriksaan,
            hd.parameter,
            hd.sub_jenis,
            hd.nilai,
            hd.nilai_rujukan,
            hd.satuan
        FROM hasil_laboratorium h
        JOIN hasil_laboratorium_jenis hj ON h.id = hj.hasil_id
        JOIN hasil_laboratorium_detail hd ON hj.id = hd.hasil_jenis_id
        WHERE h.registrasi_mcu_id = ?
        ORDER BY hj.jenis_pemeriksaan, hd.parameter
    ";
    
    $stmt = $koneksi->prepare($query);
    if (!$stmt) {
        return [];
    }
    
    $stmt->bind_param("i", $registrasi_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $data = [];
    while ($row = $result->fetch_assoc()) {
        $data[] = $row;
    }
    $stmt->close();
    
    return $data;
}

/**
 * Fungsi untuk mapping data laboratorium ke array nilai
 */
function mapLaboratoriumValues($lab_details) {
    $values = [];
    foreach ($lab_details as $detail) {
        // Buat key dengan kombinasi jenis_pemeriksaan dan parameter
        $key = strtolower(trim($detail['jenis_pemeriksaan'] . '_' . $detail['parameter']));
        $values[$key] = $detail['nilai'];
        
        // Simpan juga parameter saja untuk kemudahan
        $param_key = strtolower(trim($detail['parameter']));
        if (!isset($values[$param_key])) {
            $values[$param_key] = $detail['nilai'];
        }
    }
    return $values;
}

// Ambil semua data
$pasien = getPasienData($koneksi, $no_rkm_medis);

if (!$pasien) {
    header("Location: monitoring_admin.php");
    exit;
}

$registrasi_id = $pasien['registrasi_id'];
$resume = getResumeMedis($koneksi, $registrasi_id);
$soap = getSoapData($koneksi, $registrasi_id);
$ekg = getEKGData($koneksi, $registrasi_id);
$treadmill = getTreadmillData($koneksi, $registrasi_id);
$napfa = getNapfaData($koneksi, $registrasi_id);
$spirometri = getSpirometriData($koneksi, $registrasi_id);
$audiometri = getAudiometriData($koneksi, $registrasi_id);
$radiologi = getRadiologiData($koneksi, $registrasi_id);
$mata = getMataData($koneksi, $registrasi_id);
$cardiovascular = getCardiovascularData($koneksi, $registrasi_id);
$srq20 = getSRQ20Data($koneksi, $registrasi_id);
$srq29 = getSRQ29Data($koneksi, $registrasi_id);
$sdsk = getSDSKData($koneksi, $registrasi_id);
$harvard = getHarvardData($koneksi, $registrasi_id);
$lab_details = getLaboratoriumDetail($koneksi, $registrasi_id);
$lab = mapLaboratoriumValues($lab_details);

// =============================================================================
// 5. TAMPILAN HTML
// =============================================================================
include 'header.php';
include 'sidebar.php';
?>

<!-- Content Wrapper -->
<div id="content-wrapper" class="d-flex flex-column">
    <div id="content">
        <?php include 'navbar.php'; ?>
        
        <!-- Begin Page Content -->
        <div class="container-fluid">
            <!-- Page Heading -->
            <div class="d-sm-flex align-items-center justify-content-between mb-4">
                <h1 class="h3 mb-0 text-gray-800">
                    <i class="fas fa-file-alt mr-2"></i>Rekap Data Pasien
                </h1>
                <div>
                    <a href="monitoring_admin.php" class="btn btn-secondary btn-sm mr-2">
                        <i class="fas fa-arrow-left mr-1"></i> Kembali
                    </a>
                    <a href="export_mcu_data.php?no_rkm_medis=<?= urlencode($no_rkm_medis) ?>" class="btn btn-success btn-sm">
                        <i class="fas fa-file-excel mr-1"></i> Export Excel
                    </a>
                </div>
            </div>

            <!-- Informasi Pasien -->
            <div class="card shadow mb-4">
                <div class="card-header py-3 bg-primary text-white">
                    <h6 class="m-0 font-weight-bold">
                        <i class="fas fa-user mr-2"></i>Informasi Pasien
                    </h6>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-3">
                            <label class="font-weight-bold">Nama Pasien</label>
                            <p><?= htmlspecialchars($pasien['nm_pasien'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold">No. RM</label>
                            <p><?= htmlspecialchars($pasien['no_rkm_medis'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold">NIK</label>
                            <p><?= htmlspecialchars($pasien['no_ktp'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold">Perusahaan</label>
                            <p><?= htmlspecialchars($pasien['nama_perusahaan'] ?? '-') ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-3">
                            <label class="font-weight-bold">Jenis Kelamin</label>
                            <p><?= $pasien['jk'] == 'L' ? 'Laki-laki' : ($pasien['jk'] == 'P' ? 'Perempuan' : '-') ?></p>
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold">Tempat Lahir</label>
                            <p><?= htmlspecialchars($pasien['tmp_lahir'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold">Tanggal Lahir</label>
                            <p><?= isset($pasien['tgl_lahir']) ? date('d-m-Y', strtotime($pasien['tgl_lahir'])) : '-' ?></p>
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold">Tanggal MCU</label>
                            <p><?= isset($pasien['mcu_date']) ? date('d-m-Y', strtotime($pasien['mcu_date'])) : '-' ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-3">
                            <label class="font-weight-bold">Alamat</label>
                            <p><?= htmlspecialchars($pasien['alamat'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold">No. Telepon</label>
                            <p><?= htmlspecialchars($pasien['no_tlp'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold">Status Pernikahan</label>
                            <p><?= htmlspecialchars($pasien['stts_nikah'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold">Pekerjaan</label>
                            <p><?= htmlspecialchars($pasien['pekerjaan'] ?? '-') ?></p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Resume Medis -->
            <div class="card shadow mb-4">
                <div class="card-header py-3 bg-info text-white">
                    <h6 class="m-0 font-weight-bold">
                        <i class="fas fa-notes-medical mr-2"></i>Resume Medis
                    </h6>
                </div>
                <div class="card-body">
                    <?php if ($resume): ?>
                    <div class="row">
                        <div class="col-md-12">
                            <label class="font-weight-bold">Kesimpulan</label>
                            <p><?= nl2br(htmlspecialchars($resume['kesimpulan'] ?? '-')) ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-12">
                            <label class="font-weight-bold">Anjuran</label>
                            <p><?= nl2br(htmlspecialchars($resume['anjuran'] ?? '-')) ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-3">
                            <label class="font-weight-bold">Kategori</label>
                            <p><?= htmlspecialchars($resume['kategori'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold">Derajat Kesehatan</label>
                            <p><?= htmlspecialchars($resume['derajad_kesehatan'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold">Dokter NIK</label>
                            <p><?= htmlspecialchars($resume['dokter_nik'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold">Is Complete</label>
                            <p><?= $resume['is_complete'] ? 'Ya' : 'Tidak' ?></p>
                        </div>
                    </div>
                    <?php else: ?>
                    <div class="text-center text-muted py-3">
                        <i class="fas fa-info-circle mr-2"></i> Belum ada data resume medis
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Pemeriksaan Fisik (SOAP) -->
            <div class="card shadow mb-4">
                <div class="card-header py-3 bg-success text-white">
                    <h6 class="m-0 font-weight-bold">
                        <i class="fas fa-stethoscope mr-2"></i>Pemeriksaan Fisik
                    </h6>
                </div>
                <div class="card-body">
                    <?php if ($soap): ?>
                    <!-- Data Antropometri -->
                    <h6 class="font-weight-bold text-primary">Data Antropometri</h6>
                    <div class="row">
                        <div class="col-md-3">
                            <label class="font-weight-bold">Tekanan Darah</label>
                            <p><?= htmlspecialchars($soap['tekanan_darah'] ?? '-') ?> mmHg</p>
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold">Nadi</label>
                            <p><?= htmlspecialchars($soap['nadi'] ?? '-') ?> x/menit</p>
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold">Respirasi</label>
                            <p><?= htmlspecialchars($soap['respirasi'] ?? '-') ?> x/menit</p>
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold">Suhu</label>
                            <p><?= htmlspecialchars($soap['suhu'] ?? '-') ?> °C</p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-3">
                            <label class="font-weight-bold">Tinggi Badan</label>
                            <p><?= htmlspecialchars($soap['tinggi_badan'] ?? '-') ?> cm</p>
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold">Berat Badan</label>
                            <p><?= htmlspecialchars($soap['berat_badan'] ?? '-') ?> kg</p>
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold">IMT</label>
                            <p><?= htmlspecialchars($soap['imt_nilai'] ?? '-') ?> (<?= htmlspecialchars($soap['imt_kategori'] ?? '-') ?>)</p>
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold">GCS</label>
                            <p><?= htmlspecialchars($soap['gcs'] ?? '-') ?></p>
                        </div>
                    </div>

                    <hr>
                    <!-- Pemeriksaan Kepala & Leher -->
                    <h6 class="font-weight-bold text-primary">Pemeriksaan Kepala & Leher</h6>
                    <div class="row">
                        <div class="col-md-6">
                            <label class="font-weight-bold">Bentuk Kepala</label>
                            <p><?= nl2br(htmlspecialchars($soap['bentuk_kepala'] ?? '-')) ?></p>
                        </div>
                        <div class="col-md-6">
                            <label class="font-weight-bold">Nyeri Tekan Kepala</label>
                            <p><?= nl2br(htmlspecialchars($soap['nyeri_tekan_kepala'] ?? '-')) ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <label class="font-weight-bold">Warna Kulit</label>
                            <p><?= nl2br(htmlspecialchars($soap['warna_kulit'] ?? '-')) ?></p>
                        </div>
                        <div class="col-md-6">
                            <label class="font-weight-bold">Lesi Kulit</label>
                            <p><?= nl2br(htmlspecialchars($soap['lesi_kulit'] ?? '-')) ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <label class="font-weight-bold">KGB Leher</label>
                            <p><?= nl2br(htmlspecialchars($soap['kgb_leher'] ?? '-')) ?></p>
                        </div>
                        <div class="col-md-6">
                            <label class="font-weight-bold">Tiroid</label>
                            <p><?= nl2br(htmlspecialchars($soap['tiroid'] ?? '-')) ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <label class="font-weight-bold">Massa Leher</label>
                            <p><?= nl2br(htmlspecialchars($soap['massa_leher'] ?? '-')) ?></p>
                        </div>
                        <div class="col-md-6">
                            <label class="font-weight-bold">Benjolan Leher</label>
                            <p><?= nl2br(htmlspecialchars($soap['benjolan_leher'] ?? '-')) ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <label class="font-weight-bold">Nyeri Tekan Leher</label>
                            <p><?= nl2br(htmlspecialchars($soap['nyeri_tekan_leher'] ?? '-')) ?></p>
                        </div>
                        <div class="col-md-6">
                            <label class="font-weight-bold">Kedudukan Trakea</label>
                            <p><?= nl2br(htmlspecialchars($soap['kedudukan_trakea'] ?? '-')) ?></p>
                        </div>
                    </div>

                    <hr>
                    <!-- Pemeriksaan THT & Mulut -->
                    <h6 class="font-weight-bold text-primary">Pemeriksaan THT & Mulut</h6>
                    <div class="row">
                        <div class="col-md-4">
                            <label class="font-weight-bold">Bentuk Hidung</label>
                            <p><?= nl2br(htmlspecialchars($soap['bentuk_hidung'] ?? '-')) ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">Fungsi Penciuman</label>
                            <p><?= nl2br(htmlspecialchars($soap['fungsi_penciuman'] ?? '-')) ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">Polip</label>
                            <p><?= nl2br(htmlspecialchars($soap['polip'] ?? '-')) ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-4">
                            <label class="font-weight-bold">Bentuk Telinga</label>
                            <p><?= nl2br(htmlspecialchars($soap['bentuk_daun_telinga'] ?? '-')) ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">Peradangan Telinga</label>
                            <p><?= nl2br(htmlspecialchars($soap['peradangan_telinga'] ?? '-')) ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">Serumen</label>
                            <p><?= nl2br(htmlspecialchars($soap['serumen'] ?? '-')) ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-4">
                            <label class="font-weight-bold">Cairan Telinga</label>
                            <p><?= nl2br(htmlspecialchars($soap['cairan_telinga'] ?? '-')) ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">Membran Tympani</label>
                            <p><?= nl2br(htmlspecialchars($soap['membran_tympani'] ?? '-')) ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">Peradangan Tonsil</label>
                            <p><?= nl2br(htmlspecialchars($soap['peradangan_tonsil'] ?? '-')) ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-4">
                            <label class="font-weight-bold">Bibir</label>
                            <p><?= nl2br(htmlspecialchars($soap['bibir'] ?? '-')) ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">Gigi</label>
                            <p><?= nl2br(htmlspecialchars($soap['gigi'] ?? '-')) ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">Gusi</label>
                            <p><?= nl2br(htmlspecialchars($soap['gusi'] ?? '-')) ?></p>
                        </div>
                    </div>

                    <hr>
                    <!-- Pemeriksaan Mata -->
                    <h6 class="font-weight-bold text-primary">Pemeriksaan Mata</h6>
                    <div class="row">
                        <div class="col-md-4">
                            <label class="font-weight-bold">Refleks Pupil</label>
                            <p><?= nl2br(htmlspecialchars($soap['refleks_pupil'] ?? '-')) ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">Kornea</label>
                            <p><?= nl2br(htmlspecialchars($soap['kornea'] ?? '-')) ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">Konjungtiva</label>
                            <p><?= nl2br(htmlspecialchars($soap['konjungtiva'] ?? '-')) ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-4">
                            <label class="font-weight-bold">Visus</label>
                            <p><?= nl2br(htmlspecialchars($soap['visus'] ?? '-')) ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">Luas Lapang Pandang</label>
                            <p><?= nl2br(htmlspecialchars($soap['luas_lapang_pandang'] ?? '-')) ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">Buta Warna</label>
                            <p><?= nl2br(htmlspecialchars($soap['buta_warna'] ?? '-')) ?></p>
                        </div>
                    </div>

                    <hr>
                    <!-- Pemeriksaan Dada & Abdomen -->
                    <h6 class="font-weight-bold text-primary">Pemeriksaan Dada & Abdomen</h6>
                    <div class="row">
                        <div class="col-md-6">
                            <label class="font-weight-bold">Bentuk Dada</label>
                            <p><?= nl2br(htmlspecialchars($soap['bentuk_dada'] ?? '-')) ?></p>
                        </div>
                        <div class="col-md-6">
                            <label class="font-weight-bold">Nyeri Tekan Dada</label>
                            <p><?= nl2br(htmlspecialchars($soap['nyeri_tekan_dada'] ?? '-')) ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-4">
                            <label class="font-weight-bold">Jantung</label>
                            <p><?= nl2br(htmlspecialchars($soap['jantung'] ?? '-')) ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">Pulmo</label>
                            <p><?= nl2br(htmlspecialchars($soap['pulmo'] ?? '-')) ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">Kedudukan Trakea</label>
                            <p><?= nl2br(htmlspecialchars($soap['kedudukan_trakea'] ?? '-')) ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <label class="font-weight-bold">Bentuk Abdomen</label>
                            <p><?= nl2br(htmlspecialchars($soap['bentuk_abdomen'] ?? '-')) ?></p>
                        </div>
                        <div class="col-md-6">
                            <label class="font-weight-bold">Peristaltik</label>
                            <p><?= nl2br(htmlspecialchars($soap['peristaltik'] ?? '-')) ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-4">
                            <label class="font-weight-bold">Pembesaran Hepar</label>
                            <p><?= nl2br(htmlspecialchars($soap['pembesaran_hepar'] ?? '-')) ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">Pembesaran Lien</label>
                            <p><?= nl2br(htmlspecialchars($soap['pembesaran_lien'] ?? '-')) ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">Nyeri Tekan Abdomen</label>
                            <p><?= nl2br(htmlspecialchars($soap['nyeri_tekan_abdomen'] ?? '-')) ?></p>
                        </div>
                    </div>

                    <hr>
                    <!-- Sistem Saraf & Motorik -->
                    <h6 class="font-weight-bold text-primary">Sistem Saraf & Motorik</h6>
                    <div class="row">
                        <div class="col-md-6">
                            <label class="font-weight-bold">Refleks Fisiologis</label>
                            <p><?= nl2br(htmlspecialchars($soap['refleks_fisiologis'] ?? '-')) ?></p>
                        </div>
                        <div class="col-md-6">
                            <label class="font-weight-bold">Refleks Patologis</label>
                            <p><?= nl2br(htmlspecialchars($soap['refleks_patologis'] ?? '-')) ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <label class="font-weight-bold">Sistem Sensorik</label>
                            <p><?= nl2br(htmlspecialchars($soap['sistem_sensorik'] ?? '-')) ?></p>
                        </div>
                        <div class="col-md-6">
                            <label class="font-weight-bold">Sistem Motorik</label>
                            <p><?= nl2br(htmlspecialchars($soap['sistem_motorik'] ?? '-')) ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <label class="font-weight-bold">Romberg Test</label>
                            <p><?= nl2br(htmlspecialchars($soap['romberg_test'] ?? '-')) ?></p>
                        </div>
                        <div class="col-md-6">
                            <label class="font-weight-bold">Kekuatan Motorik</label>
                            <p><?= nl2br(htmlspecialchars($soap['kekuatan_motorik'] ?? '-')) ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <label class="font-weight-bold">Keterbatasan Gerak</label>
                            <p><?= nl2br(htmlspecialchars($soap['keterbatasan_gerak'] ?? '-')) ?></p>
                        </div>
                        <div class="col-md-6">
                            <label class="font-weight-bold">Benjolan Alat Kelamin</label>
                            <p><?= nl2br(htmlspecialchars($soap['benjolan_alat_kelamin'] ?? '-')) ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <label class="font-weight-bold">Anus Hemoroid</label>
                            <p><?= nl2br(htmlspecialchars($soap['anus_hemoroid'] ?? '-')) ?></p>
                        </div>
                        <div class="col-md-6">
                            <label class="font-weight-bold">File PDF</label>
                            <p><?= htmlspecialchars($soap['file_pdf'] ?? '-') ?></p>
                        </div>
                    </div>
                    <?php else: ?>
                    <div class="text-center text-muted py-3">
                        <i class="fas fa-info-circle mr-2"></i> Belum ada data pemeriksaan fisik
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Pemeriksaan Mata -->
            <div class="card shadow mb-4">
                <div class="card-header py-3 bg-primary text-white">
                    <h6 class="m-0 font-weight-bold">
                        <i class="fas fa-eye mr-2"></i>Pemeriksaan Mata
                    </h6>
                </div>
                <div class="card-body">
                    <?php if ($mata): ?>
                    <div class="row">
                        <div class="col-md-4">
                            <label class="font-weight-bold">Tajam Penglihatan Kanan</label>
                            <p><?= htmlspecialchars($mata['tajam_penglihatan_kanan'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">Tajam Penglihatan Kiri</label>
                            <p><?= htmlspecialchars($mata['tajam_penglihatan_kiri'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">Persepsi Warna</label>
                            <p><?= htmlspecialchars($mata['persepsi_warna'] ?? '-') ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <label class="font-weight-bold">Koreksi Kanan</label>
                            <p><?= htmlspecialchars($mata['koreksi_kanan'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-6">
                            <label class="font-weight-bold">Koreksi Kiri</label>
                            <p><?= htmlspecialchars($mata['koreksi_kiri'] ?? '-') ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <label class="font-weight-bold">Lapang Pandang Kanan</label>
                            <p><?= htmlspecialchars($mata['lapang_pandang_kanan'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-6">
                            <label class="font-weight-bold">Lapang Pandang Kiri</label>
                            <p><?= htmlspecialchars($mata['lapang_pandang_kiri'] ?? '-') ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <label class="font-weight-bold">Penglihatan Stereoskopik</label>
                            <p><?= htmlspecialchars($mata['penglihatan_stereoskopik'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-6">
                            <label class="font-weight-bold">Dokter Pemeriksa</label>
                            <p><?= htmlspecialchars($mata['dokter_id'] ?? '-') ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <label class="font-weight-bold">Kelainan Mata Kanan</label>
                            <p><?= nl2br(htmlspecialchars($mata['kelainan_mata_kanan'] ?? '-')) ?></p>
                        </div>
                        <div class="col-md-6">
                            <label class="font-weight-bold">Kelainan Mata Kiri</label>
                            <p><?= nl2br(htmlspecialchars($mata['kelainan_mata_kiri'] ?? '-')) ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-4">
                            <label class="font-weight-bold">Kesimpulan</label>
                            <p><?= htmlspecialchars($mata['kesimpulan'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">Nomor Surat</label>
                            <p><?= htmlspecialchars($mata['nomor_surat'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">Tanggal Surat</label>
                            <p><?= isset($mata['tanggal_surat']) ? date('d-m-Y', strtotime($mata['tanggal_surat'])) : '-' ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-12">
                            <label class="font-weight-bold">Keperluan/Saran</label>
                            <p><?= nl2br(htmlspecialchars($mata['keperluan'] ?? '-')) ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-12">
                            <label class="font-weight-bold">File PDF</label>
                            <p><?= htmlspecialchars($mata['file_pdf'] ?? '-') ?></p>
                        </div>
                    </div>
                    <?php else: ?>
                    <div class="text-center text-muted py-3">
                        <i class="fas fa-info-circle mr-2"></i> Belum ada data pemeriksaan mata
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- EKG -->
            <div class="card shadow mb-4">
                <div class="card-header py-3 bg-danger text-white">
                    <h6 class="m-0 font-weight-bold">
                        <i class="fas fa-heartbeat mr-2"></i>EKG
                    </h6>
                </div>
                <div class="card-body">
                    <?php if ($ekg): ?>
                    <div class="row">
                        <div class="col-md-3">
                            <label class="font-weight-bold">Heart Rhythm</label>
                            <p><?= htmlspecialchars($ekg['heart_rhythm'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold">HR</label>
                            <p><?= htmlspecialchars($ekg['hr'] ?? '-') ?> bpm</p>
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold">P Wave</label>
                            <p><?= htmlspecialchars($ekg['p_wave'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold">PR Interval</label>
                            <p><?= htmlspecialchars($ekg['pr_interval'] ?? '-') ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <label class="font-weight-bold">QRS Wave</label>
                            <p><?= htmlspecialchars($ekg['qrs_wave'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-6">
                            <label class="font-weight-bold">Conclusion</label>
                            <p><?= nl2br(htmlspecialchars($ekg['conclusion'] ?? '-')) ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-4">
                            <label class="font-weight-bold">Tanggal Periksa</label>
                            <p><?= isset($ekg['tanggal_periksa']) ? date('d-m-Y', strtotime($ekg['tanggal_periksa'])) : '-' ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">Dokter Pemeriksa</label>
                            <p><?= htmlspecialchars($ekg['dokter_pemeriksa'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">File PDF</label>
                            <p><?= htmlspecialchars($ekg['file_pdf'] ?? '-') ?></p>
                        </div>
                    </div>
                    <?php else: ?>
                    <div class="text-center text-muted py-3">
                        <i class="fas fa-info-circle mr-2"></i> Belum ada data EKG
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Treadmill -->
            <div class="card shadow mb-4">
                <div class="card-header py-3 bg-primary text-white">
                    <h6 class="m-0 font-weight-bold">
                        <i class="fas fa-running mr-2"></i>Treadmill Test
                    </h6>
                </div>
                <div class="card-body">
                    <?php if ($treadmill): ?>
                    <div class="row">
                        <div class="col-md-4">
                            <label class="font-weight-bold">Total Duration</label>
                            <p><?= htmlspecialchars($treadmill['total_duration'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">METS</label>
                            <p><?= htmlspecialchars($treadmill['mets'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">HR Peak</label>
                            <p><?= htmlspecialchars($treadmill['hr_peak'] ?? '-') ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <label class="font-weight-bold">Fitness Classification</label>
                            <p><?= htmlspecialchars($treadmill['fitness_classification'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-6">
                            <label class="font-weight-bold">Functional Capacity</label>
                            <p><?= htmlspecialchars($treadmill['functional_capacity'] ?? '-') ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-4">
                            <label class="font-weight-bold">Duke Score</label>
                            <p><?= htmlspecialchars($treadmill['duke_score'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">HR Response</label>
                            <p><?= htmlspecialchars($treadmill['hr_response'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">BP Response</label>
                            <p><?= htmlspecialchars($treadmill['bp_response'] ?? '-') ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-12">
                            <label class="font-weight-bold">Impression</label>
                            <p><?= nl2br(htmlspecialchars($treadmill['impression'] ?? '-')) ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-12">
                            <label class="font-weight-bold">Recommendation</label>
                            <p><?= nl2br(htmlspecialchars($treadmill['recommendation'] ?? '-')) ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-4">
                            <label class="font-weight-bold">Tanggal Periksa</label>
                            <p><?= isset($treadmill['tanggal_periksa']) ? date('d-m-Y', strtotime($treadmill['tanggal_periksa'])) : '-' ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">File PDF</label>
                            <p><?= htmlspecialchars($treadmill['file_pdf'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">File PDF Form</label>
                            <p><?= htmlspecialchars($treadmill['file_pdf_form'] ?? '-') ?></p>
                        </div>
                    </div>
                    <?php else: ?>
                    <div class="text-center text-muted py-3">
                        <i class="fas fa-info-circle mr-2"></i> Belum ada data Treadmill Test
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Spirometri -->
            <div class="card shadow mb-4">
                <div class="card-header py-3 bg-info text-white">
                    <h6 class="m-0 font-weight-bold">
                        <i class="fas fa-lungs mr-2"></i>Spirometri
                    </h6>
                </div>
                <div class="card-body">
                    <?php if ($spirometri): ?>
                    <div class="row">
                        <div class="col-md-3">
                            <label class="font-weight-bold">FVC</label>
                            <p><?= htmlspecialchars($spirometri['fvc'] ?? '-') ?> %</p>
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold">FEV1</label>
                            <p><?= htmlspecialchars($spirometri['fev1'] ?? '-') ?> %</p>
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold">Ratio FEV1/FVC</label>
                            <p><?= htmlspecialchars($spirometri['ratio_fev1_fvc'] ?? '-') ?> %</p>
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold">Tanggal Periksa</label>
                            <p><?= isset($spirometri['tanggal_periksa']) ? date('d-m-Y', strtotime($spirometri['tanggal_periksa'])) : '-' ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-12">
                            <label class="font-weight-bold">Hasil Diagnosa</label>
                            <p><?= nl2br(htmlspecialchars($spirometri['hasil_diagnosa'] ?? '-')) ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-12">
                            <label class="font-weight-bold">File PDF</label>
                            <p><?= htmlspecialchars($spirometri['file_pdf'] ?? '-') ?></p>
                        </div>
                    </div>
                    <?php else: ?>
                    <div class="text-center text-muted py-3">
                        <i class="fas fa-info-circle mr-2"></i> Belum ada data Spirometri
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Audiometri -->
            <div class="card shadow mb-4">
                <div class="card-header py-3 bg-dark text-white">
                    <h6 class="m-0 font-weight-bold">
                        <i class="fas fa-ear mr-2"></i>Audiometri
                    </h6>
                </div>
                <div class="card-body">
                    <?php if ($audiometri): ?>
                    <div class="row">
                        <div class="col-md-6">
                            <label class="font-weight-bold">Kanan (Konduksi Udara)</label>
                            <p>
                                250: <?= htmlspecialchars($audiometri['kanan_250'] ?? '-') ?> | 
                                500: <?= htmlspecialchars($audiometri['kanan_500'] ?? '-') ?> | 
                                1000: <?= htmlspecialchars($audiometri['kanan_1000'] ?? '-') ?> | 
                                2000: <?= htmlspecialchars($audiometri['kanan_2000'] ?? '-') ?> | 
                                4000: <?= htmlspecialchars($audiometri['kanan_4000'] ?? '-') ?> | 
                                6000: <?= htmlspecialchars($audiometri['kanan_6000'] ?? '-') ?> | 
                                8000: <?= htmlspecialchars($audiometri['kanan_8000'] ?? '-') ?>
                            </p>
                            <label class="font-weight-bold">Kanan (Konduksi Tulang)</label>
                            <p>
                                250: <?= htmlspecialchars($audiometri['bc_kanan_250'] ?? '-') ?> | 
                                500: <?= htmlspecialchars($audiometri['bc_kanan_500'] ?? '-') ?> | 
                                1000: <?= htmlspecialchars($audiometri['bc_kanan_1000'] ?? '-') ?> | 
                                2000: <?= htmlspecialchars($audiometri['bc_kanan_2000'] ?? '-') ?> | 
                                4000: <?= htmlspecialchars($audiometri['bc_kanan_4000'] ?? '-') ?>
                            </p>
                        </div>
                        <div class="col-md-6">
                            <label class="font-weight-bold">Kiri (Konduksi Udara)</label>
                            <p>
                                250: <?= htmlspecialchars($audiometri['kiri_250'] ?? '-') ?> | 
                                500: <?= htmlspecialchars($audiometri['kiri_500'] ?? '-') ?> | 
                                1000: <?= htmlspecialchars($audiometri['kiri_1000'] ?? '-') ?> | 
                                2000: <?= htmlspecialchars($audiometri['kiri_2000'] ?? '-') ?> | 
                                4000: <?= htmlspecialchars($audiometri['kiri_4000'] ?? '-') ?> | 
                                6000: <?= htmlspecialchars($audiometri['kiri_6000'] ?? '-') ?> | 
                                8000: <?= htmlspecialchars($audiometri['kiri_8000'] ?? '-') ?>
                            </p>
                            <label class="font-weight-bold">Kiri (Konduksi Tulang)</label>
                            <p>
                                250: <?= htmlspecialchars($audiometri['bc_kiri_250'] ?? '-') ?> | 
                                500: <?= htmlspecialchars($audiometri['bc_kiri_500'] ?? '-') ?> | 
                                1000: <?= htmlspecialchars($audiometri['bc_kiri_1000'] ?? '-') ?> | 
                                2000: <?= htmlspecialchars($audiometri['bc_kiri_2000'] ?? '-') ?> | 
                                4000: <?= htmlspecialchars($audiometri['bc_kiri_4000'] ?? '-') ?>
                            </p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-12">
                            <label class="font-weight-bold">Hasil Diagnosa</label>
                            <p><?= nl2br(htmlspecialchars($audiometri['hasil_diagnosa'] ?? '-')) ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <label class="font-weight-bold">Tanggal Periksa</label>
                            <p><?= isset($audiometri['tanggal_periksa']) ? date('d-m-Y', strtotime($audiometri['tanggal_periksa'])) : '-' ?></p>
                        </div>
                        <div class="col-md-6">
                            <label class="font-weight-bold">File PDF</label>
                            <p><?= htmlspecialchars($audiometri['file_pdf'] ?? '-') ?></p>
                        </div>
                    </div>
                    <?php else: ?>
                    <div class="text-center text-muted py-3">
                        <i class="fas fa-info-circle mr-2"></i> Belum ada data Audiometri
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Radiologi -->
            <div class="card shadow mb-4">
                <div class="card-header py-3 bg-warning text-dark">
                    <h6 class="m-0 font-weight-bold">
                        <i class="fas fa-x-ray mr-2"></i>Radiologi
                    </h6>
                </div>
                <div class="card-body">
                    <?php if (!empty($radiologi)): ?>
                        <?php foreach ($radiologi as $rad): ?>
                            <div class="row">
                                <div class="col-md-3">
                                    <label class="font-weight-bold">Jenis Pemeriksaan</label>
                                    <p><?= htmlspecialchars($rad['jenis_pemeriksaan'] ?? '-') ?></p>
                                </div>
                                <div class="col-md-3">
                                    <label class="font-weight-bold">Tanggal Periksa</label>
                                    <p><?= isset($rad['tanggal_periksa']) ? date('d-m-Y', strtotime($rad['tanggal_periksa'])) : '-' ?></p>
                                </div>
                                <div class="col-md-3">
                                    <label class="font-weight-bold">Tindakan ID</label>
                                    <p><?= htmlspecialchars($rad['tindakan_id'] ?? '-') ?></p>
                                </div>
                                <div class="col-md-3">
                                    <label class="font-weight-bold">File PDF</label>
                                    <p><?= htmlspecialchars($rad['file_pdf'] ?? '-') ?></p>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-12">
                                    <label class="font-weight-bold">Hasil Diagnosa</label>
                                    <p><?= nl2br(htmlspecialchars($rad['hasil_diagnosa'] ?? '-')) ?></p>
                                </div>
                            </div>
                            <?php if (!empty($rad['keterangan'])): ?>
                            <div class="row">
                                <div class="col-md-12">
                                    <label class="font-weight-bold">Keterangan</label>
                                    <p><?= nl2br(htmlspecialchars($rad['keterangan'] ?? '-')) ?></p>
                                </div>
                            </div>
                            <?php endif; ?>
                            <hr>
                        <?php endforeach; ?>
                    <?php else: ?>
                    <div class="text-center text-muted py-3">
                        <i class="fas fa-info-circle mr-2"></i> Belum ada data Radiologi
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Napfa Test -->
            <div class="card shadow mb-4">
                <div class="card-header py-3 bg-success text-white">
                    <h6 class="m-0 font-weight-bold">
                        <i class="fas fa-dumbbell mr-2"></i>Napfa Test
                    </h6>
                </div>
                <div class="card-body">
                    <?php if ($napfa): ?>
                    <div class="row">
                        <div class="col-md-3">
                            <label class="font-weight-bold">Total Score</label>
                            <p><?= htmlspecialchars($napfa['total_score'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold">Kategori</label>
                            <p><?= htmlspecialchars($napfa['kategori'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold">IMT</label>
                            <p><?= htmlspecialchars($napfa['imt'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold">Lingkar Perut</label>
                            <p><?= htmlspecialchars($napfa['lingkar_perut'] ?? '-') ?> cm</p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-4">
                            <label class="font-weight-bold">Sit Up</label>
                            <p><?= htmlspecialchars($napfa['sit_up'] ?? '-') ?> (Score: <?= htmlspecialchars($napfa['sit_up_score'] ?? '-') ?>)</p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">Sit Reach</label>
                            <p><?= htmlspecialchars($napfa['sit_reach'] ?? '-') ?> (Score: <?= htmlspecialchars($napfa['sit_reach_score'] ?? '-') ?>)</p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">Push Up</label>
                            <p><?= htmlspecialchars($napfa['push_up'] ?? '-') ?> (Score: <?= htmlspecialchars($napfa['push_up_score'] ?? '-') ?>)</p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-4">
                            <label class="font-weight-bold">Broad Jump</label>
                            <p><?= htmlspecialchars($napfa['broad_jump'] ?? '-') ?> (Score: <?= htmlspecialchars($napfa['broad_jump_score'] ?? '-') ?>)</p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">Shuttle Run</label>
                            <p><?= htmlspecialchars($napfa['shuttle_run'] ?? '-') ?> (Score: <?= htmlspecialchars($napfa['shuttle_run_score'] ?? '-') ?>)</p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">Run/Walk</label>
                            <p><?= htmlspecialchars($napfa['run_walk_time'] ?? '-') ?> (Score: <?= htmlspecialchars($napfa['run_walk_score'] ?? '-') ?>)</p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <label class="font-weight-bold">Tanggal Test</label>
                            <p><?= isset($napfa['tanggal_test']) ? date('d-m-Y', strtotime($napfa['tanggal_test'])) : '-' ?></p>
                        </div>
                        <div class="col-md-6">
                            <label class="font-weight-bold">Dokter Pemeriksa</label>
                            <p><?= htmlspecialchars($napfa['dokter_pemeriksa'] ?? '-') ?></p>
                        </div>
                    </div>
                    <?php else: ?>
                    <div class="text-center text-muted py-3">
                        <i class="fas fa-info-circle mr-2"></i> Belum ada data Napfa Test
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Cardiovascular Scores -->
            <div class="card shadow mb-4">
                <div class="card-header py-3 bg-danger text-white">
                    <h6 class="m-0 font-weight-bold">
                        <i class="fas fa-heart mr-2"></i>Cardiovascular Scores
                    </h6>
                </div>
                <div class="card-body">
                    <?php if ($cardiovascular): ?>
                    <h6 class="font-weight-bold text-primary">Jakarta Cardiovascular Score (JCS)</h6>
                    <div class="row">
                        <div class="col-md-4">
                            <label class="font-weight-bold">Total JCS</label>
                            <p><?= htmlspecialchars($cardiovascular['total_jcs'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">Kategori JCS</label>
                            <p><?= htmlspecialchars($cardiovascular['kategori_jcs'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">Tanggal Pemeriksaan</label>
                            <p><?= isset($cardiovascular['tanggal_pemeriksaan']) ? date('d-m-Y', strtotime($cardiovascular['tanggal_pemeriksaan'])) : '-' ?></p>
                        </div>
                    </div>
                    
                    <hr>
                    <h6 class="font-weight-bold text-primary">Framingham Risk Score (FRS)</h6>
                    <div class="row">
                        <div class="col-md-4">
                            <label class="font-weight-bold">Total FRS</label>
                            <p><?= htmlspecialchars($cardiovascular['total_frs'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">Kategori FRS</label>
                            <p><?= htmlspecialchars($cardiovascular['kategori_frs'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">Dokter Pemeriksa</label>
                            <p><?= htmlspecialchars($cardiovascular['dokter_pemeriksa'] ?? '-') ?></p>
                        </div>
                    </div>
                    
                    <?php if (!empty($cardiovascular['keterangan'])): ?>
                    <div class="row">
                        <div class="col-md-12">
                            <label class="font-weight-bold">Keterangan</label>
                            <p><?= nl2br(htmlspecialchars($cardiovascular['keterangan'] ?? '-')) ?></p>
                        </div>
                    </div>
                    <?php endif; ?>
                    <?php else: ?>
                    <div class="text-center text-muted py-3">
                        <i class="fas fa-info-circle mr-2"></i> Belum ada data Cardiovascular Scores
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- SDSK -->
            <div class="card shadow mb-4">
                <div class="card-header py-3 bg-dark text-white">
                    <h6 class="m-0 font-weight-bold">
                        <i class="fas fa-brain mr-2"></i>Survei Depresi Stres Kecemasan (SDSK)
                    </h6>
                </div>
                <div class="card-body">
                    <?php if ($sdsk): ?>
                    <div class="row">
                        <div class="col-md-3">
                            <label class="font-weight-bold">Total Score</label>
                            <p><?= htmlspecialchars($sdsk['total_score'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold">Kategori TP</label>
                            <p><?= htmlspecialchars($sdsk['kategori_TP'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold">Kategori KP</label>
                            <p><?= htmlspecialchars($sdsk['kategori_KP'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold">Kategori TJO</label>
                            <p><?= htmlspecialchars($sdsk['kategori_TJO'] ?? '-') ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-4">
                            <label class="font-weight-bold">Skor TP</label>
                            <p><?= htmlspecialchars($sdsk['skor_TP'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">Skor KP</label>
                            <p><?= htmlspecialchars($sdsk['skor_KP'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">Skor TJO</label>
                            <p><?= htmlspecialchars($sdsk['skor_TJO'] ?? '-') ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <label class="font-weight-bold">Tanggal Survei</label>
                            <p><?= isset($sdsk['tanggal_survei']) ? date('d-m-Y', strtotime($sdsk['tanggal_survei'])) : '-' ?></p>
                        </div>
                        <div class="col-md-6">
                            <label class="font-weight-bold">Dokter Pemeriksa</label>
                            <p><?= htmlspecialchars($sdsk['dokter_pemeriksa'] ?? '-') ?></p>
                        </div>
                    </div>
                    <?php else: ?>
                    <div class="text-center text-muted py-3">
                        <i class="fas fa-info-circle mr-2"></i> Belum ada data SDSK
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- SRQ20 -->
            <div class="card shadow mb-4">
                <div class="card-header py-3 bg-info text-white">
                    <h6 class="m-0 font-weight-bold">
                        <i class="fas fa-clipboard-list mr-2"></i>SRQ20
                    </h6>
                </div>
                <div class="card-body">
                    <?php if ($srq20): ?>
                    <div class="row">
                        <div class="col-md-3">
                            <label class="font-weight-bold">Total Score</label>
                            <p><?= htmlspecialchars($srq20['total_score'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold">Interpretasi</label>
                            <p><?= htmlspecialchars($srq20['interpretasi'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold">Kategori Risiko</label>
                            <p><?= htmlspecialchars($srq20['kategori_risiko'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold">Tanggal Screening</label>
                            <p><?= isset($srq20['tanggal_screening']) ? date('d-m-Y', strtotime($srq20['tanggal_screening'])) : '-' ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <label class="font-weight-bold">Yes List</label>
                            <p><?= nl2br(htmlspecialchars($srq20['yes_list'] ?? '-')) ?></p>
                        </div>
                        <div class="col-md-6">
                            <label class="font-weight-bold">Dokter Pemeriksa</label>
                            <p><?= htmlspecialchars($srq20['dokter_pemeriksa'] ?? '-') ?></p>
                        </div>
                    </div>
                    <?php if (!empty($srq20['keterangan'])): ?>
                    <div class="row">
                        <div class="col-md-12">
                            <label class="font-weight-bold">Keterangan</label>
                            <p><?= nl2br(htmlspecialchars($srq20['keterangan'] ?? '-')) ?></p>
                        </div>
                    </div>
                    <?php endif; ?>
                    <?php else: ?>
                    <div class="text-center text-muted py-3">
                        <i class="fas fa-info-circle mr-2"></i> Belum ada data SRQ20
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- SRQ29 -->
            <div class="card shadow mb-4">
                <div class="card-header py-3 bg-warning text-dark">
                    <h6 class="m-0 font-weight-bold">
                        <i class="fas fa-clipboard-check mr-2"></i>SRQ29
                    </h6>
                </div>
                <div class="card-body">
                    <?php if ($srq29): ?>
                    <div class="row">
                        <div class="col-md-4">
                            <label class="font-weight-bold">Total Score</label>
                            <p><?= htmlspecialchars($srq29['total_score'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">Interpretasi</label>
                            <p><?= htmlspecialchars($srq29['interpretasi'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">Tanggal Screening</label>
                            <p><?= isset($srq29['tanggal_screening']) ? date('d-m-Y', strtotime($srq29['tanggal_screening'])) : '-' ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <label class="font-weight-bold">Yes List</label>
                            <p><?= nl2br(htmlspecialchars($srq29['yes_list'] ?? '-')) ?></p>
                        </div>
                        <div class="col-md-6">
                            <label class="font-weight-bold">Dokter Pemeriksa</label>
                            <p><?= htmlspecialchars($srq29['dokter_pemeriksa'] ?? '-') ?></p>
                        </div>
                    </div>
                    <?php if (!empty($srq29['keterangan'])): ?>
                    <div class="row">
                        <div class="col-md-12">
                            <label class="font-weight-bold">Keterangan</label>
                            <p><?= nl2br(htmlspecialchars($srq29['keterangan'] ?? '-')) ?></p>
                        </div>
                    </div>
                    <?php endif; ?>
                    <?php else: ?>
                    <div class="text-center text-muted py-3">
                        <i class="fas fa-info-circle mr-2"></i> Belum ada data SRQ29
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Harvard Step Test -->
            <div class="card shadow mb-4">
                <div class="card-header py-3 bg-success text-white">
                    <h6 class="m-0 font-weight-bold">
                        <i class="fas fa-shoe-prints mr-2"></i>Harvard Step Test
                    </h6>
                </div>
                <div class="card-body">
                    <?php if ($harvard): ?>
                    <div class="row">
                        <div class="col-md-3">
                            <label class="font-weight-bold">Harvard Index</label>
                            <p><?= htmlspecialchars($harvard['harvard_index'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold">Kategori Hasil</label>
                            <p><?= htmlspecialchars($harvard['kategori_hasil'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold">Ukuran Bangku</label>
                            <p><?= htmlspecialchars($harvard['ukuran_bangku'] ?? '-') ?> cm</p>
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold">Waktu Tempuh</label>
                            <p><?= htmlspecialchars($harvard['waktu_tempuh_detik'] ?? '-') ?> detik</p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-4">
                            <label class="font-weight-bold">TD Sebelum</label>
                            <p><?= htmlspecialchars($harvard['td_sebelum'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">Nadi Sebelum</label>
                            <p><?= htmlspecialchars($harvard['nadi_sebelum'] ?? '-') ?> bpm</p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">TD Sesudah</label>
                            <p><?= htmlspecialchars($harvard['td_sesudah'] ?? '-') ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-4">
                            <label class="font-weight-bold">Nadi Sesudah</label>
                            <p><?= htmlspecialchars($harvard['nadi_sesudah'] ?? '-') ?> bpm</p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">D1 (1-1.5 menit)</label>
                            <p><?= htmlspecialchars($harvard['d1'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">D2 (2-2.5 menit)</label>
                            <p><?= htmlspecialchars($harvard['d2'] ?? '-') ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-4">
                            <label class="font-weight-bold">D3 (3-3.5 menit)</label>
                            <p><?= htmlspecialchars($harvard['d3'] ?? '-') ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">Tanggal Pemeriksaan</label>
                            <p><?= isset($harvard['tanggal_pemeriksaan']) ? date('d-m-Y', strtotime($harvard['tanggal_pemeriksaan'])) : '-' ?></p>
                        </div>
                        <div class="col-md-4">
                            <label class="font-weight-bold">Petugas</label>
                            <p><?= htmlspecialchars($harvard['petugas'] ?? '-') ?></p>
                        </div>
                    </div>
                    <?php else: ?>
                    <div class="text-center text-muted py-3">
                        <i class="fas fa-info-circle mr-2"></i> Belum ada data Harvard Step Test
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Hasil Laboratorium -->
            <div class="card shadow mb-4">
                <div class="card-header py-3 bg-warning text-dark">
                    <h6 class="m-0 font-weight-bold">
                        <i class="fas fa-flask mr-2"></i>Hasil Laboratorium
                    </h6>
                </div>
                <div class="card-body">
                    <?php if (!empty($lab_details)): ?>
                        <?php 
                        $current_jenis = '';
                        foreach ($lab_details as $detail): 
                            if ($current_jenis != $detail['jenis_pemeriksaan']):
                                $current_jenis = $detail['jenis_pemeriksaan'];
                        ?>
                            <h6 class="font-weight-bold text-primary mt-3"><?= htmlspecialchars($current_jenis) ?></h6>
                            <div class="table-responsive">
                                <table class="table table-bordered table-sm">
                                    <thead>
                                        <tr>
                                            <th>Parameter</th>
                                            <th>Sub Jenis</th>
                                            <th>Nilai</th>
                                            <th>Nilai Rujukan</th>
                                            <th>Satuan</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                            <?php endif; ?>
                                        <tr>
                                            <td><?= htmlspecialchars($detail['parameter'] ?? '-') ?></td>
                                            <td><?= htmlspecialchars($detail['sub_jenis'] ?? '-') ?></td>
                                            <td><?= htmlspecialchars($detail['nilai'] ?? '-') ?></td>
                                            <td><?= htmlspecialchars($detail['nilai_rujukan'] ?? '-') ?></td>
                                            <td><?= htmlspecialchars($detail['satuan'] ?? '-') ?></td>
                                        </tr>
                            <?php 
                            // Cek jika ini adalah data terakhir atau jenis berikutnya berbeda
                            endforeach; 
                            ?>
                                    </tbody>
                                </table>
                            </div>
                    <?php else: ?>
                    <div class="text-center text-muted py-3">
                        <i class="fas fa-info-circle mr-2"></i> Belum ada data laboratorium
                    </div>
                    <?php endif; ?>
                </div>
            </div>

        </div>
        <!-- /.container-fluid -->

        <?php include 'footer.php'; ?>
    </div>
</div>

<style>
.card {
    border-left: 4px solid #007bff !important;
}
.card:hover {
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
}
label.font-weight-bold {
    color: #4e73df;
    font-size: 0.9rem;
    margin-bottom: 2px;
}
.card-body p {
    margin-bottom: 10px;
    padding: 5px 10px;
    background-color: #f8f9fc;
    border-radius: 4px;
}
hr {
    margin: 15px 0;
}
.table-sm th, .table-sm td {
    padding: 0.3rem 0.5rem;
    font-size: 0.85rem;
}
</style>

<script>
$(document).ready(function() {
    // Tooltip
    $('[data-toggle="tooltip"]').tooltip();
});
</script>
</body>
</html>
<?php
$koneksi->close();
?>
