<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'dokter') {
    header("Location: ../login.php");
    exit;
}

// Pastikan path ke koneksi benar
include '../conf/koneksi.php';
require_once __DIR__ . '/../includes/napfa_scoring.php';

// Get the ID from the request
 $id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($id <= 0) {
    echo '<div class="alert alert-danger">ID tidak valid</div>';
    exit;
}

// Fetch the data from database
try {
    $stmt = $koneksi->prepare("
        SELECT n.*, p.nm_pasien, p.tgl_lahir, p.umur, p.jk,
               IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan,
               d.nama as nama_dokter
        FROM napfa_results n
        JOIN pasien p ON n.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN registrasi_mcu rm ON n.registrasi_mcu_id = rm.id
        LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
        LEFT JOIN dokter d ON n.dokter_pemeriksa = d.nik
        WHERE n.id = ?
    ");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        echo '<div class="alert alert-danger">Data tidak ditemukan</div>';
        exit;
    }
    
    $data = $result->fetch_assoc();
    $napfa_report = napfaBuildReportResults($data);
    $napfa_scores = $napfa_report['scores'];
    $napfa_labels = $napfa_report['labels'];
    $age_at_test = napfaAgeAtDate($data['tgl_lahir'], $data['tanggal_test'], $data['umur']);
} catch (Exception $e) {
    echo '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
    exit;
}
?>

<div class="modal-header">
    <h5 class="modal-title">Detail Hasil Test NAPFA</h5>
    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
        <span aria-hidden="true">&times;</span>
    </button>
</div>
<div class="modal-body">
    <div class="card shadow mb-4">
        <div class="card-header py-3 bg-primary text-white">
            <h6 class="m-0 font-weight-bold">DATA UMUM</h6>
        </div>
        <div class="card-body">
            <div class="row mb-3">
                <div class="col-md-4 font-weight-bold">No. Rekam Medis:</div>
                <div class="col-md-8"><?= htmlspecialchars($data['no_rkm_medis']) ?></div>
            </div>
            <div class="row mb-3">
                <div class="col-md-4 font-weight-bold">Nama Lengkap:</div>
                <div class="col-md-8"><?= htmlspecialchars($data['nm_pasien']) ?></div>
            </div>
            <div class="row mb-3">
                <div class="col-md-4 font-weight-bold">Tanggal Lahir:</div>
                <div class="col-md-8"><?= !empty($data['tgl_lahir']) ? date('d-m-Y', strtotime($data['tgl_lahir'])) : 'N/A' ?></div>
            </div>
            <div class="row mb-3">
                <div class="col-md-4 font-weight-bold">Jenis Kelamin:</div>
                <div class="col-md-8"><?= htmlspecialchars($data['jk']) ?></div>
            </div>
            <div class="row mb-3">
                <div class="col-md-4 font-weight-bold">Usia Saat Tes:</div>
                <div class="col-md-8"><?= (int)$age_at_test ?> tahun</div>
            </div>
            <div class="row mb-3">
                <div class="col-md-4 font-weight-bold">Perusahaan:</div>
                <div class="col-md-8"><?= htmlspecialchars($data['perusahaan']) ?></div>
            </div>
            <div class="row mb-3">
                <div class="col-md-4 font-weight-bold">Tanggal Pemeriksaan:</div>
                <div class="col-md-8"><?= date('d-m-Y', strtotime($data['tanggal_test'])) ?></div>
            </div>
            <div class="row mb-3">
                <div class="col-md-4 font-weight-bold">Dokter Pemeriksa:</div>
                <div class="col-md-8"><?= htmlspecialchars($data['nama_dokter'] ?? '-') ?></div>
            </div>
            <div class="row mb-3">
                <div class="col-md-4 font-weight-bold">Tinggi Badan:</div>
                <div class="col-md-8"><?= htmlspecialchars($data['tinggi_badan']) ?> cm</div>
            </div>
            <div class="row mb-3">
                <div class="col-md-4 font-weight-bold">Berat Badan:</div>
                <div class="col-md-8"><?= htmlspecialchars($data['berat_badan']) ?> kg</div>
            </div>
            <div class="row mb-3">
                <div class="col-md-4 font-weight-bold">IMT:</div>
                <div class="col-md-8"><?= htmlspecialchars($data['imt']) ?></div>
            </div>
            <div class="row mb-3">
                <div class="col-md-4 font-weight-bold">Lingkar Perut:</div>
                <div class="col-md-8"><?= htmlspecialchars($data['lingkar_perut']) ?> cm</div>
            </div>
        </div>
    </div>

    <!-- NAPFA Test Section -->
    <div class="card shadow mb-4">
        <div class="card-header py-3 bg-primary text-white">
            <h6 class="m-0 font-weight-bold">HASIL NAPFA TEST</h6>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered">
                    <thead class="thead-light">
                        <tr>
                            <th>No</th>
                            <th>Jenis Test</th>
                            <th>Hasil Test</th>
                            <th>Score</th>
                            <th>Keterangan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>1</td>
                            <td>Sit-up</td>
                            <td><?= $napfa_scores['sit_up'] > 0 ? htmlspecialchars($data['sit_up']) . ' kali' : 'Tidak dinilai' ?></td>
                            <td><?= $napfa_scores['sit_up'] ?: '—' ?></td>
                            <td><?= htmlspecialchars($napfa_labels['sit_up']) ?></td>
                        </tr>
                        <tr>
                            <td>2</td>
                            <td>Sit & Reach</td>
                            <td><?= $napfa_scores['sit_reach'] > 0 ? number_format((float)$data['sit_reach'] / 2.54, 1) . ' inchi' : 'Tidak dinilai' ?></td>
                            <td><?= $napfa_scores['sit_reach'] ?: '—' ?></td>
                            <td><?= htmlspecialchars($napfa_labels['sit_reach']) ?></td>
                        </tr>
                        <tr>
                            <td>3</td>
                            <td>Push-up</td>
                            <td><?= $napfa_scores['push_up'] > 0 ? htmlspecialchars($data['push_up']) . ' kali' : 'Tidak dinilai' ?></td>
                            <td><?= $napfa_scores['push_up'] ?: '—' ?></td>
                            <td><?= htmlspecialchars($napfa_labels['push_up']) ?></td>
                        </tr>
                        <tr>
                            <td>4</td>
                            <td>Standing Broad Jump</td>
                            <td><?= $napfa_scores['broad_jump'] > 0 ? htmlspecialchars($data['broad_jump']) . ' cm' : 'Tidak dinilai' ?></td>
                            <td><?= $napfa_scores['broad_jump'] ?: '—' ?></td>
                            <td><?= htmlspecialchars($napfa_labels['broad_jump']) ?></td>
                        </tr>
                        <tr>
                            <td>5</td>
                            <td>4x10m Shuttle Run</td>
                            <td><?= $napfa_scores['shuttle_run'] > 0 ? htmlspecialchars($data['shuttle_run']) . ' detik' : 'Tidak dinilai' ?></td>
                            <td><?= $napfa_scores['shuttle_run'] ?: '—' ?></td>
                            <td><?= htmlspecialchars($napfa_labels['shuttle_run']) ?></td>
                        </tr>
                        <tr>
                            <td>6</td>
                            <td>Rockport 1.609 meter</td>
                            <td><?= $napfa_scores['rockport'] > 0 ? napfaFormatTime($data['run_walk_time']) . ' (menit:detik)' : 'Tidak dinilai' ?></td>
                            <td><?= $napfa_scores['rockport'] ?: '—' ?></td>
                            <td><?= htmlspecialchars($napfa_labels['rockport']) ?></td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr class="table-info">
                            <td colspan="2" class="text-right font-weight-bold">Total Score</td>
                            <td class="font-weight-bold"><?= $napfa_report['complete'] ? $napfa_report['total'] : '—' ?></td>
                            <td class="font-weight-bold"><?= htmlspecialchars($napfa_report['category']) ?></td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
</div>
<div class="modal-footer">
    <button type="button" class="btn btn-secondary" data-dismiss="modal">Tutup</button>
</div>
