<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'dokter') {
    header("Location: ../login.php");
    exit;
}

include '../conf/koneksi.php';

// Get the ID from the request
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($id <= 0) {
    echo '<div class="alert alert-danger">ID tidak valid</div>';
    exit;
}

// Fetch the data from database
try {
    $stmt = $koneksi->prepare("
        SELECT n.*, p.nm_pasien, p.tgl_lahir, p.jk,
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
} catch (Exception $e) {
    echo '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
    exit;
}
?>

<div class="modal-header">
    <h5 class="modal-title">Detail Hasil Test NAPFA & Rockport</h5>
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
                <div class="col-md-4 font-weight-bold">Nama Pasien:</div>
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
                            <td>Sit Up</td>
                            <td><?= htmlspecialchars($data['sit_up']) ?></td>
                            <td><?= htmlspecialchars($data['sit_up_score']) ?></td>
                            <td><?= htmlspecialchars($data['sit_up_keterangan']) ?></td>
                        </tr>
                        <tr>
                            <td>2</td>
                            <td>Sit & Reach</td>
                            <td><?= htmlspecialchars($data['sit_reach']) ?> cm</td>
                            <td><?= htmlspecialchars($data['sit_reach_score']) ?></td>
                            <td><?= htmlspecialchars($data['sit_reach_keterangan']) ?></td>
                        </tr>
                        <tr>
                            <td>3</td>
                            <td>Push Up</td>
                            <td><?= htmlspecialchars($data['push_up']) ?></td>
                            <td><?= htmlspecialchars($data['push_up_score']) ?></td>
                            <td><?= htmlspecialchars($data['push_up_keterangan']) ?></td>
                        </tr>
                        <tr>
                            <td>4</td>
                            <td>Standing Broad Jump</td>
                            <td><?= htmlspecialchars($data['broad_jump']) ?> cm</td>
                            <td><?= htmlspecialchars($data['broad_jump_score']) ?></td>
                            <td><?= htmlspecialchars($data['broad_jump_keterangan']) ?></td>
                        </tr>
                        <tr>
                            <td>5</td>
                            <td>4x10m Shuttle Run</td>
                            <td><?= htmlspecialchars($data['shuttle_run']) ?> detik</td>
                            <td><?= htmlspecialchars($data['shuttle_run_score']) ?></td>
                            <td><?= htmlspecialchars($data['shuttle_run_keterangan']) ?></td>
                        </tr>
                        <tr>
                            <td>6</td>
                            <td>2.4 km Run Walk Time</td>
                            <td><?= htmlspecialchars($data['run_walk_time']) ?></td>
                            <td><?= htmlspecialchars($data['run_walk_score']) ?></td>
                            <td><?= htmlspecialchars($data['run_walk_keterangan']) ?></td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr class="table-info">
                            <td colspan="2" class="text-right font-weight-bold">Total Score</td>
                            <td class="font-weight-bold"><?= htmlspecialchars($data['total_score']) ?></td>
                            <td class="font-weight-bold"><?= htmlspecialchars($data['kategori']) ?></td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3 bg-light">
            <h6 class="m-0 font-weight-bold">REKOMENDASI DOKTER</h6>
        </div>
        <div class="card-body">
            <?= trim((string)($data['rekomendasi'] ?? '')) !== ''
                ? nl2br(htmlspecialchars($data['rekomendasi']))
                : 'Belum ada rekomendasi yang diisi.' ?>
        </div>
    </div>

    <!-- Rockport Test Section -->
    <div class="card shadow mb-4">
        <div class="card-header py-3 bg-success text-white">
            <h6 class="m-0 font-weight-bold">HASIL ROCKPORT TEST</h6>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered">
                    <thead class="thead-light">
                        <tr>
                            <th>No</th>
                            <th>Jenis Test</th>
                            <th>Waktu Tempuh</th>
                            <th>Denyut Nadi</th>
                            <th>VO2Max</th>
                            <th>Keterangan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>1</td>
                            <td>Rockport 1.6 Km</td>
                            <td><?= htmlspecialchars($data['rockport_time']) ?></td>
                            <td><?= htmlspecialchars($data['heart_rate']) ?> denyut/menit</td>
                            <td><?= htmlspecialchars($data['vo2_max']) ?></td>
                            <td><?= htmlspecialchars($data['rockport_keterangan']) ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<div class="modal-footer">
    <button type="button" class="btn btn-secondary" data-dismiss="modal">Tutup</button>
</div>
