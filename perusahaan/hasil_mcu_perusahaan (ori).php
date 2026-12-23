<?php
// 1. INITIALIZATION AND SECURITY
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();

// Validate session
if (!isset($_SESSION['user'])) {
    header("Location: ../login.php");
    exit;
}

// Validate role
if ($_SESSION['role'] !== 'perusahaan') {
    header("Location: /unauthorized.php");
    exit;
}

// 2. DATABASE CONNECTION
require_once '../conf/koneksi.php';

// 3. HELPER FUNCTION FOR SAFE QUERIES
function executeSafeQuery($koneksi, $query, $params = [], $default = 0) {
    $stmt = $koneksi->prepare($query);
    if (!$stmt) {
        error_log("Prepare failed: (" . $koneksi->errno . ") " . $koneksi->error);
        return $default;
    }
    
    if (!empty($params)) {
        $types = str_repeat('s', count($params));
        $stmt->bind_param($types, ...$params);
    }
    
    if (!$stmt->execute()) {
        error_log("Execute failed: (" . $stmt->errno . ") " . $stmt->error);
        return $default;
    }
    
    $result = $stmt->get_result();
    $value = $result->fetch_row()[0] ?? $default;
    $stmt->close();
    
    return $value;
}

// 4. GET COMPANY DATA SAFELY
$company_id = $_SESSION['company_id'] ?? 'P001';
$company_name = $_SESSION['company_name'] ?? 'Perusahaan';

// 5. GET ALL MCU REGISTRATIONS WITH DETAILS
$registrations = [];
$query = "SELECT 
            rm.id,
            rm.no_rkm_medis,
            p.nm_pasien,
            p.no_ktp,
            p.no_tlp,
            rm.tanggal,
            rm.paket_id,
            pk.nama_paket,
            rm.tindakan_ids,
            rm.total_harga,
            rm.created_at
          FROM registrasi_mcu rm
          JOIN pasien p ON rm.no_rkm_medis = p.no_rkm_medis
          LEFT JOIN paket pk ON rm.paket_id = pk.id
          WHERE rm.kode_perusahaan = ?
          ORDER BY rm.tanggal DESC, rm.created_at DESC";

$stmt = $koneksi->prepare($query);
if ($stmt) {
    $stmt->bind_param("s", $company_id);
    if ($stmt->execute()) {
        $registrations = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    } else {
        error_log("Error executing registration query: " . $stmt->error);
    }
    $stmt->close();
} else {
    error_log("Error preparing registration query: " . $koneksi->error);
}

// Function to get procedure names
function getProcedureNames($koneksi, $procedure_ids) {
    if (empty($procedure_ids)) return [];
    
    $query = "SELECT id, nama_tindakan FROM tindakan WHERE id IN (" . 
              implode(',', array_fill(0, count($procedure_ids), '?')) . ")";
    $stmt = $koneksi->prepare($query);
    
    if ($stmt) {
        $types = str_repeat('i', count($procedure_ids));
        $stmt->bind_param($types, ...$procedure_ids);
        
        if ($stmt->execute()) {
            $result = $stmt->get_result();
            $procedures = [];
            while ($row = $result->fetch_assoc()) {
                $procedures[$row['id']] = $row['nama_tindakan'];
            }
            return $procedures;
        }
        $stmt->close();
    }
    return [];
}

// Function to get package procedures
function getPackageProcedures($koneksi, $package_id) {
    $query = "SELECT t.id, t.nama_tindakan 
              FROM paket_detail pd
              JOIN tindakan t ON pd.tindakan_id = t.id
              WHERE pd.paket_id = ?";
    $stmt = $koneksi->prepare($query);
    
    if ($stmt) {
        $stmt->bind_param("i", $package_id);
        
        if ($stmt->execute()) {
            $result = $stmt->get_result();
            $procedures = [];
            while ($row = $result->fetch_assoc()) {
                $procedures[$row['id']] = $row['nama_tindakan'];
            }
            return $procedures;
        }
        $stmt->close();
    }
    return [];
}

// Function to get examination results
function getExaminationResults($koneksi, $registration_id, $no_rkm_medis) {
    $results = [
        'pemeriksaan_fisik' => [],
        'radiologi' => [],
        'laboratorium' => [],
        'ekg' => [],
        'spirometri' => [],
        'treadmill' => []
    ];
    
    // 1. Get Pemeriksaan Fisik from SOAP
    $query_soap = "SELECT * FROM soap WHERE registrasi_mcu_id = ? OR no_rkm_medis = ? ORDER BY tanggal_periksa DESC LIMIT 1";
    $stmt_soap = $koneksi->prepare($query_soap);
    if ($stmt_soap) {
        $stmt_soap->bind_param("is", $registration_id, $no_rkm_medis);
        $stmt_soap->execute();
        $result_soap = $stmt_soap->get_result();
        $results['pemeriksaan_fisik'] = $result_soap->fetch_assoc() ?? [];
        $stmt_soap->close();
    }
    
    // 2. Get Radiologi
    $query_rad = "SELECT jenis_pemeriksaan, hasil_diagnosa, foto_hasil 
                 FROM radiologi 
                 WHERE registrasi_mcu_id = ? OR no_rkm_medis = ?
                 ORDER BY tanggal_periksa DESC";
    $stmt_rad = $koneksi->prepare($query_rad);
    if ($stmt_rad) {
        $stmt_rad->bind_param("is", $registration_id, $no_rkm_medis);
        $stmt_rad->execute();
        $result_rad = $stmt_rad->get_result();
        $results['radiologi'] = $result_rad->fetch_all(MYSQLI_ASSOC);
        $stmt_rad->close();
    }
    
    // 3. Get Laboratorium
    $query_lab = "SELECT catatan FROM hasil_laboratorium 
                 WHERE registrasi_mcu_id = ? OR no_rekam_medis = ?
                 ORDER BY tanggal_periksa DESC LIMIT 1";
    $stmt_lab = $koneksi->prepare($query_lab);
    if ($stmt_lab) {
        $stmt_lab->bind_param("is", $registration_id, $no_rkm_medis);
        $stmt_lab->execute();
        $result_lab = $stmt_lab->get_result();
        $results['laboratorium'] = $result_lab->fetch_assoc() ?? [];
        $stmt_lab->close();
    }
    
    // 4. Get EKG
    $query_ekg = "SELECT heart_rhythm, hr, p_wave, pr_interval, qrs_wave, conclusion, foto_ekg
                 FROM ekg 
                 WHERE registrasi_mcu_id = ? OR no_rkm_medis = ?
                 ORDER BY tanggal_periksa DESC LIMIT 1";
    $stmt_ekg = $koneksi->prepare($query_ekg);
    if ($stmt_ekg) {
        $stmt_ekg->bind_param("is", $registration_id, $no_rkm_medis);
        $stmt_ekg->execute();
        $result_ekg = $stmt_ekg->get_result();
        $results['ekg'] = $result_ekg->fetch_assoc() ?? [];
        $stmt_ekg->close();
    }
    
    // 5. Get Spirometri
    $query_spiro = "SELECT * FROM spirometri 
                   WHERE registrasi_mcu_id = ? OR no_rkm_medis = ?
                   ORDER BY tanggal_periksa DESC LIMIT 1";
    $stmt_spiro = $koneksi->prepare($query_spiro);
    if ($stmt_spiro) {
        $stmt_spiro->bind_param("is", $registration_id, $no_rkm_medis);
        $stmt_spiro->execute();
        $result_spiro = $stmt_spiro->get_result();
        $results['spirometri'] = $result_spiro->fetch_assoc() ?? [];
        $stmt_spiro->close();
    }
    
    // 6. Get Treadmill
    $query_treadmill = "SELECT * FROM treadmill 
                       WHERE registrasi_mcu_id = ? OR no_rkm_medis = ?
                       ORDER BY tanggal_periksa DESC LIMIT 1";
    $stmt_treadmill = $koneksi->prepare($query_treadmill);
    if ($stmt_treadmill) {
        $stmt_treadmill->bind_param("is", $registration_id, $no_rkm_medis);
        $stmt_treadmill->execute();
        $result_treadmill = $stmt_treadmill->get_result();
        $results['treadmill'] = $result_treadmill->fetch_assoc() ?? [];
        $stmt_treadmill->close();
    }
    
    return $results;
}

// 6. HTML TEMPLATE INCLUDES
require_once 'header_perusahaan.php';
require_once 'navbar_perusahaan.php';
require_once 'sidebar_perusahaan.php';
?>

<!-- Begin Page Content -->
<div id="content-wrapper">
    <div class="main-content">
        <div class="container-fluid">

            <!-- Page Heading -->
            <div class="d-sm-flex align-items-center justify-content-between mb-4">
                <h1 class="h3 mb-0 text-gray-800">Daftar Registrasi MCU <?= htmlspecialchars($company_name) ?></h1>
                <div>
                    <span class="mr-3 text-gray-800 font-weight-bold">
                        Kode Perusahaan: <?= htmlspecialchars($company_id) ?>
                    </span>
                </div>
            </div>

            <!-- Registration Table -->
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Data Registrasi MCU</h6>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered" id="dataTable" width="100%" cellspacing="0">
                            <thead>
                                <tr>
                                    <th>No</th>
                                    <th>Tanggal</th>
                                    <th>No. RM</th>
                                    <th>Nama Pasien</th>
                                    <th>No. KTP</th>
                                    <th>No. HP</th>
                                    <th>Paket/Tindakan</th>
                                    <th>Total Harga</th>
                                    <th>Hasil Pemeriksaan</th>
                                    <th>Resume</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($registrations)): ?>
                                    <tr>
                                        <td colspan="10" class="text-center py-4 text-muted">
                                            <i class="fas fa-clipboard-list fa-2x mb-2"></i>
                                            <p>Belum ada data registrasi MCU</p>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($registrations as $index => $reg): 
                                        $procedure_details = [];
                                        if ($reg['paket_id']) {
                                            // Get package procedures
                                            $procedure_details = getPackageProcedures($koneksi, $reg['paket_id']);
                                        } elseif ($reg['tindakan_ids']) {
                                            // Get individual procedures
                                            $procedure_ids = explode(',', $reg['tindakan_ids']);
                                            $procedure_details = getProcedureNames($koneksi, $procedure_ids);
                                        }
                                        
                                        // Get examination results
                                        $exam_results = getExaminationResults($koneksi, $reg['id'], $reg['no_rkm_medis']);
                                        
                                        // Get resume data
                                        $query_resume = "SELECT * FROM resume_medis 
                                                       WHERE no_rkm_medis = ? OR registrasi_mcu_id = ?
                                                       ORDER BY created_at DESC LIMIT 1";
                                        $stmt_resume = $koneksi->prepare($query_resume);
                                        $has_resume = false;
                                        $resume_data = [];
                                        
                                        if ($stmt_resume) {
                                            $stmt_resume->bind_param("si", $reg['no_rkm_medis'], $reg['id']);
                                            $stmt_resume->execute();
                                            $result_resume = $stmt_resume->get_result();
                                            $resume_data = $result_resume->fetch_assoc();
                                            $stmt_resume->close();
                                            
                                            if ($resume_data) {
                                                $has_resume = true;
                                            }
                                        }
                                    ?>
                                    <tr>
                                        <td><?= $index + 1 ?></td>
                                        <td><?= date('d/m/Y', strtotime($reg['tanggal'])) ?></td>
                                        <td><?= htmlspecialchars($reg['no_rkm_medis']) ?></td>
                                        <td><?= htmlspecialchars($reg['nm_pasien']) ?></td>
                                        <td><?= htmlspecialchars($reg['no_ktp']) ?></td>
                                        <td><?= htmlspecialchars($reg['no_tlp']) ?></td>
                                        <td>
                                            <div class="scrollable-procedures">
                                                <?php if ($reg['paket_id']): ?>
                                                    <strong>Paket:</strong> <?= htmlspecialchars($reg['nama_paket']) ?><br>
                                                    <ul>
                                                        <?php foreach ($procedure_details as $procedure): ?>
                                                            <li><?= htmlspecialchars($procedure) ?></li>
                                                        <?php endforeach; ?>
                                                    </ul>
                                                <?php else: ?>
                                                    <ul>
                                                        <?php foreach ($procedure_details as $procedure): ?>
                                                            <li><?= htmlspecialchars($procedure) ?></li>
                                                        <?php endforeach; ?>
                                                    </ul>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td class="text-right"><?= number_format($reg['total_harga'], 0, ',', '.') ?></td>
                                        <td>
    <div class="dropdown">
        <button class="btn btn-primary btn-sm dropdown-toggle" type="button" id="dropdownMenuButton<?= $index ?>" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
            Lihat Hasil
        </button>
        <div class="dropdown-menu" aria-labelledby="dropdownMenuButton<?= $index ?>">
            <h6 class="dropdown-header">Hasil Pemeriksaan</h6>
            <a class="dropdown-item" href="#" data-toggle="modal" data-target="#fisikModal<?= $index ?>">
                <?php if (!empty($exam_results['pemeriksaan_fisik'])): ?>
                    <i class="fas fa-check-circle text-success mr-2"></i>
                <?php else: ?>
                    <i class="fas fa-times-circle text-danger mr-2"></i>
                <?php endif; ?>
                Pemeriksaan Fisik
            </a>
            <a class="dropdown-item" href="#" data-toggle="modal" data-target="#radModal<?= $index ?>">
                <?php if (!empty($exam_results['radiologi'])): ?>
                    <i class="fas fa-check-circle text-success mr-2"></i>
                <?php else: ?>
                    <i class="fas fa-times-circle text-danger mr-2"></i>
                <?php endif; ?>
                Radiologi
            </a>
            <a class="dropdown-item" href="#" data-toggle="modal" data-target="#labModal<?= $index ?>">
                <?php if (!empty($exam_results['laboratorium'])): ?>
                    <i class="fas fa-check-circle text-success mr-2"></i>
                <?php else: ?>
                    <i class="fas fa-times-circle text-danger mr-2"></i>
                <?php endif; ?>
                Laboratorium
            </a>
            <a class="dropdown-item" href="#" data-toggle="modal" data-target="#ekgModal<?= $index ?>">
                <?php if (!empty($exam_results['ekg'])): ?>
                    <i class="fas fa-check-circle text-success mr-2"></i>
                <?php else: ?>
                    <i class="fas fa-times-circle text-danger mr-2"></i>
                <?php endif; ?>
                EKG
            </a>
            <a class="dropdown-item" href="#" data-toggle="modal" data-target="#spiroModal<?= $index ?>">
                <?php if (!empty($exam_results['spirometri'])): ?>
                    <i class="fas fa-check-circle text-success mr-2"></i>
                <?php else: ?>
                    <i class="fas fa-times-circle text-danger mr-2"></i>
                <?php endif; ?>
                Spirometri
            </a>
            <a class="dropdown-item" href="#" data-toggle="modal" data-target="#treadmillModal<?= $index ?>">
                <?php if (!empty($exam_results['treadmill'])): ?>
                    <i class="fas fa-check-circle text-success mr-2"></i>
                <?php else: ?>
                    <i class="fas fa-times-circle text-danger mr-2"></i>
                <?php endif; ?>
                Treadmill
            </a>
        </div>
    </div>
    
    <!-- Also add a visual indicator in the table cell itself -->
    <div class="d-flex flex-wrap" style="gap: 5px;">
        <span class="badge badge-<?= !empty($exam_results['pemeriksaan_fisik']) ? 'success' : 'secondary' ?>">
            <i class="fas fa-<?= !empty($exam_results['pemeriksaan_fisik']) ? 'check' : 'times' ?>"></i> Fisik
        </span>
        <span class="badge badge-<?= !empty($exam_results['radiologi']) ? 'success' : 'secondary' ?>">
            <i class="fas fa-<?= !empty($exam_results['radiologi']) ? 'check' : 'times' ?>"></i> Radiologi
        </span>
        <span class="badge badge-<?= !empty($exam_results['laboratorium']) ? 'success' : 'secondary' ?>">
            <i class="fas fa-<?= !empty($exam_results['laboratorium']) ? 'check' : 'times' ?>"></i> Lab
        </span>
        <span class="badge badge-<?= !empty($exam_results['ekg']) ? 'success' : 'secondary' ?>">
            <i class="fas fa-<?= !empty($exam_results['ekg']) ? 'check' : 'times' ?>"></i> EKG
        </span>
        <span class="badge badge-<?= !empty($exam_results['spirometri']) ? 'success' : 'secondary' ?>">
            <i class="fas fa-<?= !empty($exam_results['spirometri']) ? 'check' : 'times' ?>"></i> Spiro
        </span>
        <span class="badge badge-<?= !empty($exam_results['treadmill']) ? 'success' : 'secondary' ?>">
            <i class="fas fa-<?= !empty($exam_results['treadmill']) ? 'check' : 'times' ?>"></i> Treadmill
        </span>
    </div>
</td>
                                            
                                            <!-- Modal for Pemeriksaan Fisik -->
                                            <div class="modal fade" id="fisikModal<?= $index ?>" tabindex="-1" role="dialog" aria-labelledby="fisikModalLabel<?= $index ?>" aria-hidden="true">
                                                <div class="modal-dialog modal-lg" role="document">
                                                    <div class="modal-content">
                                                        <div class="modal-header">
                                                            <h5 class="modal-title" id="fisikModalLabel<?= $index ?>">Hasil Pemeriksaan Fisik - <?= htmlspecialchars($reg['nm_pasien']) ?></h5>
                                                            <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                                                <span aria-hidden="true">&times;</span>
                                                            </button>
                                                        </div>
                                                        <div class="modal-body">
                                                            <?php if (!empty($exam_results['pemeriksaan_fisik'])): ?>
                                                                <div class="row">
                                                                    <div class="col-md-6">
                                                                        <h6>Vital Signs</h6>
                                                                        <ul class="list-group">
                                                                            <li class="list-group-item">Tekanan Darah: <?= $exam_results['pemeriksaan_fisik']['tekanan_darah'] ?? '-' ?></li>
                                                                            <li class="list-group-item">Nadi: <?= $exam_results['pemeriksaan_fisik']['nadi'] ?? '-' ?> bpm</li>
                                                                            <li class="list-group-item">Respirasi: <?= $exam_results['pemeriksaan_fisik']['respirasi'] ?? '-' ?> /min</li>
                                                                            <li class="list-group-item">Suhu: <?= $exam_results['pemeriksaan_fisik']['suhu'] ?? '-' ?> °C</li>
                                                                            <li class="list-group-item">SpO2: <?= $exam_results['pemeriksaan_fisik']['spo2'] ?? '-' ?>%</li>
                                                                        </ul>
                                                                        
                                                                        <h6 class="mt-3">Antropometri</h6>
                                                                        <ul class="list-group">
                                                                            <li class="list-group-item">Tinggi Badan: <?= $exam_results['pemeriksaan_fisik']['tinggi_badan'] ?? '-' ?> cm</li>
                                                                            <li class="list-group-item">Berat Badan: <?= $exam_results['pemeriksaan_fisik']['berat_badan'] ?? '-' ?> kg</li>
                                                                            <li class="list-group-item">IMT: <?= $exam_results['pemeriksaan_fisik']['imt_nilai'] ?? '-' ?> (<?= $exam_results['pemeriksaan_fisik']['imt_kategori'] ?? '-' ?>)</li>
                                                                        </ul>
                                                                    </div>
                                                                    <div class="col-md-6">
                                                                        <h6>Pemeriksaan Sistem</h6>
                                                                        <ul class="list-group">
                                                                            <li class="list-group-item">Kepala: <?= $exam_results['pemeriksaan_fisik']['bentuk_kepala'] ?? '-' ?></li>
                                                                            <li class="list-group-item">Leher: <?= $exam_results['pemeriksaan_fisik']['tiroid'] ?? '-' ?></li>
                                                                            <li class="list-group-item">Jantung: <?= $exam_results['pemeriksaan_fisik']['jantung'] ?? '-' ?></li>
                                                                            <li class="list-group-item">Paru: <?= $exam_results['pemeriksaan_fisik']['pulmo'] ?? '-' ?></li>
                                                                            <li class="list-group-item">Abdomen: <?= $exam_results['pemeriksaan_fisik']['bentuk_abdomen'] ?? '-' ?></li>
                                                                        </ul>
                                                                    </div>
                                                                </div>
                                                                <div class="mt-3">
                                                                    <h6>Catatan Tambahan</h6>
                                                                    <p><?= nl2br(htmlspecialchars($exam_results['pemeriksaan_fisik']['keluhan_utama'] ?? 'Tidak ada catatan')) ?></p>
                                                                </div>
                                                            <?php else: ?>
                                                                <p class="text-muted">Belum ada data pemeriksaan fisik</p>
                                                            <?php endif; ?>
                                                        </div>
                                                        <div class="modal-footer">
                                                            <button type="button" class="btn btn-secondary" data-dismiss="modal">Tutup</button>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            
                                            <!-- Modal for Radiologi -->
                                            <div class="modal fade" id="radModal<?= $index ?>" tabindex="-1" role="dialog" aria-labelledby="radModalLabel<?= $index ?>" aria-hidden="true">
                                                <div class="modal-dialog modal-lg" role="document">
                                                    <div class="modal-content">
                                                        <div class="modal-header">
                                                            <h5 class="modal-title" id="radModalLabel<?= $index ?>">Hasil Radiologi - <?= htmlspecialchars($reg['nm_pasien']) ?></h5>
                                                            <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                                                <span aria-hidden="true">&times;</span>
                                                            </button>
                                                        </div>
                                                        <div class="modal-body">
                                                            <?php if (!empty($exam_results['radiologi'])): ?>
                                                                <?php foreach ($exam_results['radiologi'] as $rad): ?>
                                                                    <div class="card mb-3">
                                                                        <div class="card-header">
                                                                            <h6><?= htmlspecialchars($rad['jenis_pemeriksaan']) ?></h6>
                                                                        </div>
                                                                        <div class="card-body">
                                                                            <p><strong>Hasil:</strong> <?= nl2br(htmlspecialchars($rad['hasil_diagnosa'])) ?></p>
                                                                            <?php if ($rad['foto_hasil']): ?>
                                                                                <img src="../uploads/radiologi/<?= htmlspecialchars($rad['foto_hasil']) ?>" class="img-fluid" alt="Hasil Radiologi">
                                                                            <?php endif; ?>
                                                                        </div>
                                                                    </div>
                                                                <?php endforeach; ?>
                                                            <?php else: ?>
                                                                <p class="text-muted">Belum ada data radiologi</p>
                                                            <?php endif; ?>
                                                        </div>
                                                        <div class="modal-footer">
                                                            <button type="button" class="btn btn-secondary" data-dismiss="modal">Tutup</button>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            
                                            <!-- Modal for Laboratorium -->
                                            <div class="modal fade" id="labModal<?= $index ?>" tabindex="-1" role="dialog" aria-labelledby="labModalLabel<?= $index ?>" aria-hidden="true">
                                                <div class="modal-dialog modal-lg" role="document">
                                                    <div class="modal-content">
                                                        <div class="modal-header">
                                                            <h5 class="modal-title" id="labModalLabel<?= $index ?>">Hasil Laboratorium - <?= htmlspecialchars($reg['nm_pasien']) ?></h5>
                                                            <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                                                <span aria-hidden="true">&times;</span>
                                                            </button>
                                                        </div>
                                                        <div class="modal-body">
                                                            <?php if (!empty($exam_results['laboratorium'])): ?>
                                                                <pre><?= htmlspecialchars($exam_results['laboratorium']['catatan']) ?></pre>
                                                            <?php else: ?>
                                                                <p class="text-muted">Belum ada data laboratorium</p>
                                                            <?php endif; ?>
                                                        </div>
                                                        <div class="modal-footer">
                                                            <button type="button" class="btn btn-secondary" data-dismiss="modal">Tutup</button>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            
                                            <!-- Modal for EKG -->
                                            <div class="modal fade" id="ekgModal<?= $index ?>" tabindex="-1" role="dialog" aria-labelledby="ekgModalLabel<?= $index ?>" aria-hidden="true">
                                                <div class="modal-dialog" role="document">
                                                    <div class="modal-content">
                                                        <div class="modal-header">
                                                            <h5 class="modal-title" id="ekgModalLabel<?= $index ?>">Hasil EKG - <?= htmlspecialchars($reg['nm_pasien']) ?></h5>
                                                            <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                                                <span aria-hidden="true">&times;</span>
                                                            </button>
                                                        </div>
                                                        <div class="modal-body">
                                                            <?php if (!empty($exam_results['ekg'])): ?>
                                                                <ul class="list-group">
                                                                    <li class="list-group-item">Irama Jantung: <?= htmlspecialchars($exam_results['ekg']['heart_rhythm']) ?></li>
                                                                    <li class="list-group-item">Heart Rate: <?= htmlspecialchars($exam_results['ekg']['hr']) ?> bpm</li>
                                                                    <li class="list-group-item">P Wave: <?= htmlspecialchars($exam_results['ekg']['p_wave']) ?></li>
                                                                    <li class="list-group-item">PR Interval: <?= htmlspecialchars($exam_results['ekg']['pr_interval']) ?></li>
                                                                    <li class="list-group-item">QRS Wave: <?= htmlspecialchars($exam_results['ekg']['qrs_wave']) ?></li>
                                                                    <li class="list-group-item">Kesimpulan: <?= nl2br(htmlspecialchars($exam_results['ekg']['conclusion'])) ?></li>
                                                                </ul>
                                                                <?php if ($exam_results['ekg']['foto_ekg']): ?>
                                                                    <div class="mt-3">
                                                                        <img src="../uploads/ekg/<?= htmlspecialchars($exam_results['ekg']['foto_ekg']) ?>" class="img-fluid" alt="Hasil EKG">
                                                                    </div>
                                                                <?php endif; ?>
                                                            <?php else: ?>
                                                                <p class="text-muted">Belum ada data EKG</p>
                                                            <?php endif; ?>
                                                        </div>
                                                        <div class="modal-footer">
                                                            <button type="button" class="btn btn-secondary" data-dismiss="modal">Tutup</button>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            
                                            <!-- Modal for Spirometri -->
                                            <div class="modal fade" id="spiroModal<?= $index ?>" tabindex="-1" role="dialog" aria-labelledby="spiroModalLabel<?= $index ?>" aria-hidden="true">
                                                <div class="modal-dialog" role="document">
                                                    <div class="modal-content">
                                                        <div class="modal-header">
                                                            <h5 class="modal-title" id="spiroModalLabel<?= $index ?>">Hasil Spirometri - <?= htmlspecialchars($reg['nm_pasien']) ?></h5>
                                                            <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                                                <span aria-hidden="true">&times;</span>
                                                            </button>
                                                        </div>
                                                        <div class="modal-body">
                                                            <?php if (!empty($exam_results['spirometri'])): ?>
                                                                <pre><?= print_r($exam_results['spirometri'], true) ?></pre>
                                                            <?php else: ?>
                                                                <p class="text-muted">Belum ada data spirometri</p>
                                                            <?php endif; ?>
                                                        </div>
                                                        <div class="modal-footer">
                                                            <button type="button" class="btn btn-secondary" data-dismiss="modal">Tutup</button>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            
                                            <!-- Modal for Treadmill -->
                                            <div class="modal fade" id="treadmillModal<?= $index ?>" tabindex="-1" role="dialog" aria-labelledby="treadmillModalLabel<?= $index ?>" aria-hidden="true">
                                                <div class="modal-dialog" role="document">
                                                    <div class="modal-content">
                                                        <div class="modal-header">
                                                            <h5 class="modal-title" id="treadmillModalLabel<?= $index ?>">Hasil Treadmill - <?= htmlspecialchars($reg['nm_pasien']) ?></h5>
                                                            <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                                                <span aria-hidden="true">&times;</span>
                                                            </button>
                                                        </div>
                                                        <div class="modal-body">
                                                            <?php if (!empty($exam_results['treadmill'])): ?>
                                                                <pre><?= print_r($exam_results['treadmill'], true) ?></pre>
                                                            <?php else: ?>
                                                                <p class="text-muted">Belum ada data treadmill</p>
                                                            <?php endif; ?>
                                                        </div>
                                                        <div class="modal-footer">
                                                            <button type="button" class="btn btn-secondary" data-dismiss="modal">Tutup</button>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <?php if ($has_resume): ?>
                                                <a href="cetak_resume.php?id=<?= $reg['id'] ?>" 
                                                   class="btn btn-success btn-sm" 
                                                   target="_blank">
                                                    <i class="fas fa-file-pdf"></i> Cetak Resume
                                                </a>
                                                <small class="d-block mt-1">Status: <?= $resume_data['kategori'] ?></small>
                                            <?php else: ?>
                                                <span class="text-muted">Belum tersedia</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>

<?php
require_once 'footer_perusahaan.php';
?>

<!-- Additional JS -->
<script src="../assets/sb-admin-2/vendor/datatables/jquery.dataTables.min.js"></script>
<script src="../assets/sb-admin-2/vendor/datatables/dataTables.bootstrap4.min.js"></script>

<style>
.scrollable-procedures {
    max-height: 150px;
    overflow-y: auto;
    padding-right: 5px;
}

.scrollable-procedures ul {
    margin-bottom: 0;
    padding-left: 20px;
}

.scrollable-procedures::-webkit-scrollbar {
    width: 5px;
}

.scrollable-procedures::-webkit-scrollbar-track {
    background: #f1f1f1;
}

.scrollable-procedures::-webkit-scrollbar-thumb {
    background: #888;
    border-radius: 5px;
}

.scrollable-procedures::-webkit-scrollbar-thumb:hover {
    background: #555;
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Initialize DataTable
    $('#dataTable').DataTable({
        language: {
            url: "../assets/sb-admin-2/vendor/datatables/Indonesian.json"
        },
        dom: '<"top"f>rt<"bottom"lip><"clear">',
        pageLength: 25,
        responsive: true,
        columnDefs: [
            { responsivePriority: 1, targets: 0 }, // No
            { responsivePriority: 2, targets: 3 }, // Nama Pasien
            { responsivePriority: 3, targets: 2 }, // No. RM
            { responsivePriority: 4, targets: 1 }, // Tanggal
            { responsivePriority: 5, targets: 6 }, // Paket/Tindakan
            { responsivePriority: 6, targets: -1 }, // Resume
            { responsivePriority: 7, targets: -2 }, // Hasil Pemeriksaan
            { responsivePriority: 8, targets: -3 } // Total Harga
        ]
    });

    // Sidebar toggle functionality
    $('#sidebarToggle, #sidebarToggleTop').on('click', function(e) {
        $('body').toggleClass('sidebar-toggled');
        $('.sidebar').toggleClass('toggled');
        if ($('.sidebar').hasClass('toggled')) {
            $('.sidebar .collapse').collapse('hide');
        }
    });
});
</script>
