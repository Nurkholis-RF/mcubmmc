<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

include '../conf/koneksi.php';

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    die('<div class="alert alert-danger">ID tidak valid</div>');
}

 $id = (int)$_GET['id'];

try {
    // Query utama untuk mendapatkan data SOAP
    $stmt = $koneksi->prepare("SELECT s.*, p.nm_pasien 
                              FROM soap s 
                              JOIN pasien p ON s.no_rkm_medis = p.no_rkm_medis
                              WHERE s.id = ?");
    
    if (!$stmt) {
        throw new Exception("Error preparing query: " . $koneksi->error);
    }
    
    $stmt->bind_param('i', $id);
    
    if (!$stmt->execute()) {
        throw new Exception("Error executing query: " . $stmt->error);
    }
    
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        die('<div class="alert alert-danger">Data tidak ditemukan</div>');
    }
    
    $soap = $result->fetch_assoc();
    
    // Dapatkan data registrasi dan perusahaan (jika ada)
    $registrasi = null;
    $perusahaan = 'Mandiri';
    $tanggal_registrasi = '-';
    
    if (!empty($soap['registrasi_mcu_id'])) {
        $stmt_reg = $koneksi->prepare("SELECT r.*, pr.nama_perusahaan 
                                      FROM registrasi_mcu r
                                      LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
                                      WHERE r.id = ?");
        if ($stmt_reg) {
            $stmt_reg->bind_param('i', $soap['registrasi_mcu_id']);
            if ($stmt_reg->execute()) {
                $registrasi = $stmt_reg->get_result()->fetch_assoc();
                if ($registrasi) {
                    if (isset($registrasi['nama_perusahaan'])) {
                        $perusahaan = $registrasi['nama_perusahaan'];
                    }
                    if (isset($registrasi['tanggal'])) {
                        $tanggal_registrasi = date('d-m-Y', strtotime($registrasi['tanggal']));
                    }
                }
            }
            $stmt_reg->close();
        }
    }
    
    $stmt->close();
    
} catch (Exception $e) {
    die('<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>');
}

function displayField($label, $value, $default = '-', $icon = null) {
    $displayValue = (!empty($value) || $value === '0') ? htmlspecialchars($value) : $default;
    $iconHtml = $icon ? '<i class="fas fa-'.$icon.' mr-2"></i>' : '';
    return '
    <div class="info-item mb-3">
        <div class="info-label font-weight-bold text-gray-800">'.$iconHtml.$label.'</div>
        <div class="info-value text-dark">'.$displayValue.'</div>
    </div>';
}

function displayYesNoField($label, $value, $default = '-', $icon = null) {
    $iconHtml = $icon ? '<i class="fas fa-'.$icon.' mr-2"></i>' : '';
    if ($value === null || $value === '') {
        $displayValue = $default;
    } else {
        $isNormal = (stripos($value, 'tidak') !== false || stripos($value, 'normal') !== false || $value === 'Tidak ada');
        $badgeClass = $isNormal ? 'badge-success' : 'badge-danger';
        $displayValue = '<span class="badge '.$badgeClass.'">'.$value.'</span>';
    }
    return '
    <div class="info-item mb-3">
        <div class="info-label font-weight-bold text-gray-800">'.$iconHtml.$label.'</div>
        <div class="info-value">'.$displayValue.'</div>
    </div>';
}

function displayIMT($nilai, $kategori, $icon = 'calculator') {
    $iconHtml = $icon ? '<i class="fas fa-'.$icon.' mr-2"></i>' : '';
    $displayNilai = (!empty($nilai) || $nilai === '0') ? number_format((float)$nilai, 2) : '-';
    
    if (!empty($kategori)) {
        $badgeClass = '';
        if ($kategori === 'Underweight') $badgeClass = 'badge-warning';
        elseif ($kategori === 'Normal') $badgeClass = 'badge-success';
        elseif ($kategori === 'Overweight') $badgeClass = 'badge-primary';
        elseif ($kategori === 'Obesitas') $badgeClass = 'badge-danger';
        
        $displayKategori = '<span class="badge '.$badgeClass.' ml-2">'.$kategori.'</span>';
    } else {
        $displayKategori = '';
    }
    
    return '
    <div class="info-item mb-3">
        <div class="info-label font-weight-bold text-gray-800">'.$iconHtml.'Index Masa Tubuh</div>
        <div class="info-value text-dark">
            '.$displayNilai.$displayKategori.'
        </div>
    </div>';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Pemeriksaan Fisik</title>
    <link href="../assets/sb-admin-2/vendor/fontawesome-free/css/all.min.css" rel="stylesheet">
    <link href="../assets/sb-admin-2/css/sb-admin-2.min.css" rel="stylesheet">
    <style>
        .info-card {
            border-left: 4px solid #4e73df;
            border-radius: 0.35rem;
            box-shadow: 0 0.15rem 1.75rem 0 rgba(58, 59, 69, 0.15);
            margin-bottom: 20px;
        }
        .info-card .card-header {
            background-color: #f8f9fc;
            border-bottom: 1px solid #e3e6f0;
        }
        .info-item {
            padding: 0.5rem 1rem;
            border-bottom: 1px solid #f0f0f0;
        }
        .info-item:last-child {
            border-bottom: none;
        }
        .info-label {
            font-size: 0.85rem;
            color: #5a5c69;
        }
        .info-value {
            font-size: 1rem;
        }
        .section-title {
            color: #4e73df;
            font-weight: 600;
            font-size: 1.1rem;
        }
        .patient-header {
            background: linear-gradient(135deg, #4e73df 0%, #224abe 100%);
            color: white;
            border-radius: 0.35rem 0.35rem 0 0;
        }
        .badge {
            font-size: 0.85em;
            font-weight: 600;
            padding: 0.35em 0.65em;
        }
        .keterangan-box {
            background-color: #f8f9fc;
            border-radius: 0.35rem;
            padding: 0.75rem;
            margin-top: 0.5rem;
            border-left: 3px solid #4e73df;
        }
    </style>
</head>
<body>
<div class="container-fluid py-4">
    <div class="card shadow mb-4">
        <div class="card-header patient-header py-3 d-flex justify-content-between align-items-center">
            <h4 class="m-0 font-weight-bold">
                <i class="fas fa-file-medical-alt mr-2"></i>Detail Pemeriksaan Fisik
            </h4>
            <div>
                <a href="cetak_soap.php?id=<?= $id ?>" target="_blank" class="btn btn-sm btn-light">
                    <i class="fas fa-print mr-1"></i> Cetak
                </a>
                <button type="button" class="btn btn-sm btn-light" data-dismiss="modal">
                    <i class="fas fa-times mr-1"></i> Tutup
                </button>
            </div>
        </div>
        <div class="card-body">
            <!-- Info Pasien -->
            <div class="row mb-4">
                <div class="col-md-6">
                    <div class="info-card card mb-4">
                        <div class="card-header py-3">
                            <h6 class="m-0 font-weight-bold section-title">
                                <i class="fas fa-user mr-2"></i>Informasi Pasien
                            </h6>
                        </div>
                        <div class="card-body">
                            <?= displayField('No. RM', $soap['no_rkm_medis'], '-', 'id-card') ?>
                            <?= displayField('Nama Pasien', $soap['nm_pasien'], '-', 'user') ?>
                            <?= displayField('Perusahaan', $perusahaan, '-', 'building') ?>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="info-card card mb-4">
                        <div class="card-header py-3">
                            <h6 class="m-0 font-weight-bold section-title">
                                <i class="fas fa-calendar-alt mr-2"></i>Informasi Registrasi
                            </h6>
                        </div>
                        <div class="card-body">
                            <?= displayField('ID Registrasi', $soap['registrasi_mcu_id'], '-', 'barcode') ?>
                            <?= displayField('Tanggal Registrasi', $tanggal_registrasi, '-', 'calendar-check') ?>
                            <?= displayField('Tanggal Pemeriksaan', date('d-m-Y', strtotime($soap['tanggal_periksa'])), '-', 'calendar-day') ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Pemeriksaan Umum -->
            <div class="info-card card mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold section-title">
                        <i class="fas fa-stethoscope mr-2"></i>Pemeriksaan Umum
                    </h6>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-4">
                            <?= displayField('GCS', $soap['gcs'], '-', 'brain') ?>
                            <?= displayField('Tekanan Darah', $soap['tekanan_darah'], '-', 'tint') ?>
                            <?= displayField('Nadi', $soap['nadi'], '-', 'heartbeat') ?>
                        </div>
                        <div class="col-md-4">
                            <?= displayField('Respirasi', $soap['respirasi'], '-', 'lungs') ?>
                            <?= displayField('Suhu', $soap['suhu'], '-', 'thermometer-half') ?>
                            <?= displayField('SpO2', $soap['spo2'], '-', 'procedures') ?>
                        </div>
                        <div class="col-md-4">
                            <?= displayField('Tinggi Badan', $soap['tinggi_badan'], '-', 'ruler-vertical') ?>
                            <?= displayField('Berat Badan', $soap['berat_badan'], '-', 'weight') ?>
                            <?= displayIMT($soap['imt_nilai'], $soap['imt_kategori']) ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Pemeriksaan Fisik -->
            <div class="info-card card mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold section-title">
                        <i class="fas fa-user-md mr-2"></i>Pemeriksaan Fisik
                    </h6>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-4">
                            <?= displayField('Bentuk Kepala', $soap['bentuk_kepala'], '-', 'head-side') ?>
                            <?= displayYesNoField('Nyeri Tekan Kepala', $soap['nyeri_tekan_kepala'], '-', 'head-side-virus') ?>
                            <?php if ($soap['nyeri_tekan_kepala'] === 'Ada' && !empty($soap['nyeri_tekan_kepala_keterangan'])): ?>
                                <div class="keterangan-box">
                                    <div class="info-label font-weight-bold text-gray-800">
                                        <i class="fas fa-info-circle mr-2"></i>Keterangan Nyeri Tekan Kepala
                                    </div>
                                    <div class="info-value text-dark"><?= htmlspecialchars($soap['nyeri_tekan_kepala_keterangan']) ?></div>
                                </div>
                            <?php endif; ?>
                            <?= displayField('Warna Kulit', $soap['warna_kulit'], '-', 'palette') ?>
                        </div>
                        <div class="col-md-4">
                            <?= displayYesNoField('Lesi Kulit', $soap['lesi_kulit'], '-', 'allergies') ?>
                            <?php if ($soap['lesi_kulit'] === 'Ada' && !empty($soap['lesi_kulit_keterangan'])): ?>
                                <div class="keterangan-box">
                                    <div class="info-label font-weight-bold text-gray-800">
                                        <i class="fas fa-info-circle mr-2"></i>Keterangan Lesi Kulit
                                    </div>
                                    <div class="info-value text-dark"><?= htmlspecialchars($soap['lesi_kulit_keterangan']) ?></div>
                                </div>
                            <?php endif; ?>
                            <?= displayField('KGB Leher', $soap['kgb_leher'], '-', 'swatchbook') ?>
                            <?php if ($soap['kgb_leher'] === 'Tidak normal' && !empty($soap['kgb_leher_keterangan'])): ?>
                                <div class="keterangan-box">
                                    <div class="info-label font-weight-bold text-gray-800">
                                        <i class="fas fa-info-circle mr-2"></i>Keterangan KGB Leher
                                    </div>
                                    <div class="info-value text-dark"><?= htmlspecialchars($soap['kgb_leher_keterangan']) ?></div>
                                </div>
                            <?php endif; ?>
                            <?= displayField('Tiroid', $soap['tiroid'], '-', 'apple-alt') ?>
                        </div>
                        <div class="col-md-4">
                            <?= displayYesNoField('Massa Leher', $soap['massa_leher'], '-', 'search-location') ?>
                            <?php if ($soap['massa_leher'] === 'Ada' && !empty($soap['massa_leher_keterangan'])): ?>
                                <div class="keterangan-box">
                                    <div class="info-label font-weight-bold text-gray-800">
                                        <i class="fas fa-info-circle mr-2"></i>Keterangan Massa Leher
                                    </div>
                                    <div class="info-value text-dark"><?= htmlspecialchars($soap['massa_leher_keterangan']) ?></div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Pemeriksaan Saraf -->
            <div class="info-card card mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold section-title">
                        <i class="fas fa-brain mr-2"></i>Pemeriksaan Saraf
                    </h6>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-3">
                            <?= displayField('Romberg Test', $soap['romberg_test'], '-', 'balance-scale') ?>
                        </div>
                        <div class="col-md-3">
                            <?= displayField('Sistem Sensorik', $soap['sistem_sensorik'], '-', 'hand-paper') ?>
                        </div>
                        <div class="col-md-3">
                            <?= displayField('Sistem Motorik', $soap['sistem_motorik'], '-', 'running') ?>
                        </div>
                        <div class="col-md-3">
                            <?= displayField('Refleks Fisiologis', $soap['refleks_fisiologis'], '-', 'hand-rock') ?>
                        </div>
                        <div class="col-md-3">
                            <?= displayField('Refleks Patologis', $soap['refleks_patologis'], '-', 'hand-paper') ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Pemeriksaan Mata -->
            <div class="info-card card mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold section-title">
                        <i class="fas fa-eye mr-2"></i>Pemeriksaan Mata
                    </h6>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-3">
                            <?= displayField('Refleks Pupil', $soap['refleks_pupil'], '-', 'eye') ?>
                        </div>
                        <div class="col-md-3">
                            <?= displayField('Kornea', $soap['kornea'], '-', 'eye') ?>
                        </div>
                        <div class="col-md-3">
                            <?= displayField('Konjungtiva', $soap['konjungtiva'], '-', 'eye') ?>
                        </div>
                        <div class="col-md-3">
                            <?= displayField('Visus', $soap['visus'], '-', 'eye') ?>
                            <?php if (!empty($soap['visus_keterangan'])): ?>
                                <div class="keterangan-box">
                                    <div class="info-label font-weight-bold text-gray-800">
                                        <i class="fas fa-info-circle mr-2"></i>Keterangan Visus
                                    </div>
                                    <div class="info-value text-dark"><?= htmlspecialchars($soap['visus_keterangan']) ?></div>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="col-md-3">
                            <?= displayField('Luas Lapang Pandang', $soap['luas_lapang_pandang'], '-', 'expand') ?>
                        </div>
                        <div class="col-md-3">
                            <?= displayYesNoField('Buta Warna', $soap['buta_warna'], '-', 'palette') ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Pemeriksaan Penciuman -->
            <div class="info-card card mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold section-title">
                        <i class="fas fa-wind mr-2"></i>Pemeriksaan Penciuman
                    </h6>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-4">
                            <?= displayField('Bentuk Hidung', $soap['bentuk_hidung'], '-', 'nose') ?>
                        </div>
                        <div class="col-md-4">
                            <?= displayField('Fungsi Penciuman', $soap['fungsi_penciuman'], '-', 'wind') ?>
                        </div>
                        <div class="col-md-4">
                            <?= displayYesNoField('Polip', $soap['polip'], '-', 'search-plus') ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Pemeriksaan Pendengaran -->
            <div class="info-card card mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold section-title">
                        <i class="fas fa-ear-listen mr-2"></i>Pemeriksaan Pendengaran
                    </h6>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-3">
                            <?= displayField('Bentuk Daun Telinga', $soap['bentuk_daun_telinga'], '-', 'ear') ?>
                        </div>
                        <div class="col-md-3">
                            <?= displayYesNoField('Peradangan Telinga', $soap['peradangan_telinga'], '-', 'virus') ?>
                        </div>
                        <div class="col-md-3">
                            <?= displayYesNoField('Serumen', $soap['serumen'], '-', 'broom') ?>
                        </div>
                        <div class="col-md-3">
                            <?= displayYesNoField('Cairan Telinga', $soap['cairan_telinga'], '-', 'tint') ?>
                            <?php if ($soap['cairan_telinga'] === 'Lainnya' && !empty($soap['cairan_telinga_keterangan'])): ?>
                                <div class="keterangan-box">
                                    <div class="info-label font-weight-bold text-gray-800">
                                        <i class="fas fa-info-circle mr-2"></i>Keterangan Cairan Telinga
                                    </div>
                                    <div class="info-value text-dark"><?= htmlspecialchars($soap['cairan_telinga_keterangan']) ?></div>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="col-md-3">
                            <?= displayField('Membran Timpani', $soap['membran_tympani'], '-', 'drum') ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Pemeriksaan Mulut -->
            <div class="info-card card mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold section-title">
                        <i class="fas fa-teeth-open mr-2"></i>Pemeriksaan Mulut
                    </h6>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-3">
                            <?= displayField('Bibir', $soap['bibir'], '-', 'lips') ?>
                        </div>
                        <div class="col-md-3">
                            <?= displayField('Gigi', $soap['gigi'], '-', 'tooth') ?>
                            <?php if (($soap['gigi'] === 'Tidak bersih' || $soap['gigi'] === 'Caries dentis') && !empty($soap['gigi_keterangan'])): ?>
                                <div class="keterangan-box">
                                    <div class="info-label font-weight-bold text-gray-800">
                                        <i class="fas fa-info-circle mr-2"></i>Keterangan Kondisi Gigi
                                    </div>
                                    <div class="info-value text-dark"><?= htmlspecialchars($soap['gigi_keterangan']) ?></div>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="col-md-3">
                            <?= displayField('Gusi', $soap['gusi'], '-', 'teeth') ?>
                        </div>
                        <div class="col-md-3">
                            <?= displayYesNoField('Peradangan Tonsil', $soap['peradangan_tonsil'], '-', 'virus') ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Pemeriksaan Leher -->
            <div class="info-card card mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold section-title">
                        <i class="fas fa-user-tie mr-2"></i>Pemeriksaan Leher
                    </h6>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-4">
                            <?= displayYesNoField('Benjolan Leher', $soap['benjolan_leher'], '-', 'search-location') ?>
                            <?php if ($soap['benjolan_leher'] === 'Ada' && !empty($soap['benjolan_leher_keterangan'])): ?>
                                <div class="keterangan-box">
                                    <div class="info-label font-weight-bold text-gray-800">
                                        <i class="fas fa-info-circle mr-2"></i>Keterangan Benjolan Leher
                                    </div>
                                    <div class="info-value text-dark"><?= htmlspecialchars($soap['benjolan_leher_keterangan']) ?></div>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="col-md-4">
                            <?= displayYesNoField('Nyeri Tekan Leher', $soap['nyeri_tekan_leher'], '-', 'hand-paper') ?>
                            <?php if ($soap['nyeri_tekan_leher'] === 'Ada' && !empty($soap['nyeri_tekan_leher_keterangan'])): ?>
                                <div class="keterangan-box">
                                    <div class="info-label font-weight-bold text-gray-800">
                                        <i class="fas fa-info-circle mr-2"></i>Keterangan Nyeri Tekan Leher
                                    </div>
                                    <div class="info-value text-dark"><?= htmlspecialchars($soap['nyeri_tekan_leher_keterangan']) ?></div>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="col-md-4">
                            <?= displayField('Kedudukan Trakea', $soap['kedudukan_trakea'], '-', 'arrows-alt-h') ?>
                            <?php if ($soap['kedudukan_trakea'] === 'Tidak normal' && !empty($soap['kedudukan_trakea_keterangan'])): ?>
                                <div class="keterangan-box">
                                    <div class="info-label font-weight-bold text-gray-800">
                                        <i class="fas fa-info-circle mr-2"></i>Keterangan Kedudukan Trakea
                                    </div>
                                    <div class="info-value text-dark"><?= htmlspecialchars($soap['kedudukan_trakea_keterangan']) ?></div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Pemeriksaan Dada/Pernafasan -->
            <div class="info-card card mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold section-title">
                        <i class="fas fa-lungs mr-2"></i>Pemeriksaan Dada/Pernafasan
                    </h6>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-3">
                            <?= displayField('Bentuk Dada', $soap['bentuk_dada'], '-', 'user-shield') ?>
                        </div>
                        <div class="col-md-3">
                            <?= displayField('Jantung', $soap['jantung'], '-', 'heartbeat') ?>
                        </div>
                        <div class="col-md-3">
                            <?= displayField('Pulmo', $soap['pulmo'], '-', 'wind') ?>
                        </div>
                        <div class="col-md-3">
                            <?= displayYesNoField('Nyeri Tekan Dada', $soap['nyeri_tekan_dada'], '-', 'hand-paper') ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Pemeriksaan Abdomen -->
            <div class="info-card card mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold section-title">
                        <i class="fas fa-stomach mr-2"></i>Pemeriksaan Abdomen
                    </h6>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-3">
                            <?= displayField('Bentuk Abdomen', $soap['bentuk_abdomen'], '-', 'user') ?>
                        </div>
                        <div class="col-md-3">
                            <?= displayYesNoField('Nyeri Tekan Abdomen', $soap['nyeri_tekan_abdomen'], '-', 'hand-paper') ?>
                        </div>
                        <div class="col-md-3">
                            <?= displayField('Peristaltik', $soap['peristaltik'], '-', 'wave-square') ?>
                        </div>
                        <div class="col-md-3">
                            <?= displayYesNoField('Pembesaran Hepar', $soap['pembesaran_hepar'], '-', 'search-plus') ?>
                        </div>
                        <div class="col-md-3">
                            <?= displayYesNoField('Pembesaran Lien', $soap['pembesaran_lien'], '-', 'search-plus') ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Pemeriksaan Ekstremitas -->
            <div class="info-card card mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold section-title">
                        <i class="fas fa-walking mr-2"></i>Pemeriksaan Ekstremitas
                    </h6>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-4">
                            <?= displayYesNoField('Keterbatasan Gerak', $soap['keterbatasan_gerak'], '-', 'wheelchair') ?>
                        </div>
                        <div class="col-md-4">
                            <?= displayField('Kekuatan Motorik', $soap['kekuatan_motorik'], '-', 'dumbbell') ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Pemeriksaan Alat Kelamin -->
            <div class="info-card card mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold section-title">
                        <i class="fas fa-venus-mars mr-2"></i>Pemeriksaan Alat Kelamin
                    </h6>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <?= displayYesNoField('Benjolan/Massa/Pembengkakan', $soap['benjolan_alat_kelamin'], '-', 'search-location') ?>
                            <?php if ($soap['benjolan_alat_kelamin'] === 'Ada' && !empty($soap['benjolan_alat_kelamin_keterangan'])): ?>
                                <div class="keterangan-box">
                                    <div class="info-label font-weight-bold text-gray-800">
                                        <i class="fas fa-info-circle mr-2"></i>Keterangan Benjolan/Massa/Pembengkakan
                                    </div>
                                    <div class="info-value text-dark"><?= htmlspecialchars($soap['benjolan_alat_kelamin_keterangan']) ?></div>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="col-md-6">
                            <?= displayYesNoField('Anus/Hemoroid', $soap['anus_hemoroid'], '-', 'search-plus') ?>
                            <?php if ($soap['anus_hemoroid'] === 'Ada' && !empty($soap['anus_hemoroid_keterangan'])): ?>
                                <div class="keterangan-box">
                                    <div class="info-label font-weight-bold text-gray-800">
                                        <i class="fas fa-info-circle mr-2"></i>Keterangan Anus/Hemoroid
                                    </div>
                                    <div class="info-value text-dark"><?= htmlspecialchars($soap['anus_hemoroid_keterangan']) ?></div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="text-right mt-4">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">
                    <i class="fas fa-times mr-1"></i> Tutup
                </button>
            </div>
        </div>
    </div>
</div>

<script src="../assets/sb-admin-2/vendor/jquery/jquery.min.js"></script>
<script src="../assets/sb-admin-2/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="../assets/sb-admin-2/js/sb-admin-2.min.js"></script>
</body>
</html>
