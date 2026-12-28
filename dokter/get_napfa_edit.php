<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

if (!isset($_SESSION['user']) || ($_SESSION['role'] ?? '') !== 'dokter') {
    http_response_code(403);
    exit('Akses ditolak.');
}

include '../conf/koneksi.php';
require_once __DIR__ . '/../includes/napfa_scoring.php';

$is_occupational_specialist = false;
$doctor_nik = trim((string)($_SESSION['nik'] ?? ''));
if ($doctor_nik !== '') {
    $specialty_stmt = $koneksi->prepare("SELECT jabatan FROM dokter WHERE nik = ? LIMIT 1");
    if (!$specialty_stmt) {
        http_response_code(500);
        exit('Gagal memverifikasi hak akses rekomendasi NAPFA.');
    }
    $specialty_stmt->bind_param('s', $doctor_nik);
    if (!$specialty_stmt->execute()) {
        $specialty_stmt->close();
        http_response_code(500);
        exit('Gagal memverifikasi hak akses rekomendasi NAPFA.');
    }
    $specialty = $specialty_stmt->get_result()->fetch_assoc();
    $specialty_stmt->close();
    $job_title = strtolower(trim((string)($specialty['jabatan'] ?? '')));
    $is_occupational_specialist = strpos($job_title, 'spesialis') !== false
        && strpos($job_title, 'okupasi') !== false;
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id <= 0) {
    http_response_code(400);
    exit('<div class="alert alert-danger mb-0">ID hasil NAPFA tidak valid.</div>');
}

$stmt = $koneksi->prepare("
    SELECT n.*, p.nm_pasien, p.tgl_lahir, p.umur, p.jk,
           IFNULL(pr.nama_perusahaan, 'Mandiri') AS perusahaan,
           d.nama AS nama_dokter
    FROM napfa_results n
    JOIN pasien p ON n.no_rkm_medis = p.no_rkm_medis
    LEFT JOIN registrasi_mcu rm ON n.registrasi_mcu_id = rm.id
    LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
    LEFT JOIN dokter d ON n.dokter_pemeriksa = d.nik
    WHERE n.id = ?
    LIMIT 1
");
if (!$stmt) {
    http_response_code(500);
    exit('<div class="alert alert-danger mb-0">Gagal menyiapkan data hasil NAPFA.</div>');
}
$stmt->bind_param('i', $id);
if (!$stmt->execute()) {
    $stmt->close();
    http_response_code(500);
    exit('<div class="alert alert-danger mb-0">Gagal mengambil data hasil NAPFA.</div>');
}
$data = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$data) {
    http_response_code(404);
    exit('<div class="alert alert-danger mb-0">Data hasil NAPFA tidak ditemukan.</div>');
}
if (!napfaHasTestEntries($data)) {
    http_response_code(409);
    exit('<div class="alert alert-warning mb-0">Hasil pemeriksaan NAPFA belum diinput oleh petugas.</div>');
}

$age = napfaAgeAtDate($data['tgl_lahir'], $data['tanggal_test'], $data['umur']);
$previous_recommendation = trim((string)($data['rekomendasi'] ?? ''));
$tests = [
    ['Sit up', 'sit_up', 'sit_up', 'kali'],
    ['Sit and reach', 'sit_reach', 'sit_reach', 'inchi'],
    ['Push up', 'push_up', 'push_up', 'kali'],
    ['Standing broad jump', 'broad_jump', 'broad_jump', 'cm'],
    ['4x10m shuttle run', 'shuttle_run', 'shuttle_run', 'detik'],
    ['Rockport 1.609 meter', 'run_walk_time', 'rockport', 'menit:detik'],
];
$summary = napfaBuildReportResults($data);
$escape = function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};
$format_test_value = function ($test, $key, $unit) use ($data, $summary, $escape) {
    if (($summary['scores'][$key] ?? 0) <= 0) {
        return 'Tidak dinilai';
    }

    if ($key === 'sit_reach') {
        $value = number_format((float)$data['sit_reach'] / 2.54, 1) . ' inchi';
    } elseif ($key === 'rockport') {
        $value = napfaFormatTime($data['run_walk_time']) . ' (menit:detik)';
    } else {
        $value = $data[$test] . ' ' . $unit;
    }

    return $escape($value);
};
?>
<div class="modal-header bg-primary text-white">
    <h5 class="modal-title">
        <i class="fas <?= $previous_recommendation !== '' ? 'fa-edit' : 'fa-clipboard-check' ?> mr-2"></i>
        <?= $previous_recommendation !== '' ? 'Edit Rekomendasi NAPFA' : 'Pratinjau Hasil NAPFA dan Rekomendasi' ?>
    </h5>
    <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
        <span aria-hidden="true">&times;</span>
    </button>
</div>
<div class="modal-body">
    <input type="hidden" name="recommendation_id" value="<?= (int)$data['id'] ?>">
    <input type="hidden" name="preview_reviewed" id="napfa_preview_reviewed" value="0">
    <div class="row recommendation-layout">
        <div class="col-lg-7">
            <div class="recommendation-preview" id="recommendationPreview">
                <div class="card border-primary mb-3">
                    <div class="card-header bg-light font-weight-bold">Profil Pasien</div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6 mb-3"><strong>Nama lengkap</strong><br><?= $escape($data['nm_pasien']) ?></div>
                            <div class="col-md-6 mb-3"><strong>No. rekam medis</strong><br><?= $escape($data['no_rkm_medis']) ?></div>
                            <div class="col-md-6 mb-3"><strong>Tanggal lahir</strong><br><?= !empty($data['tgl_lahir']) ? $escape(date('d-m-Y', strtotime($data['tgl_lahir']))) : 'N/A' ?></div>
                            <div class="col-md-6 mb-3"><strong>Jenis kelamin</strong><br><?= $escape($data['jk'] ?? '-') ?></div>
                            <div class="col-md-6 mb-3"><strong>Usia saat tes</strong><br><?= (int)$age ?> tahun</div>
                            <div class="col-md-6 mb-3"><strong>Perusahaan</strong><br><?= $escape($data['perusahaan']) ?></div>
                            <div class="col-md-6 mb-3"><strong>Tanggal tes</strong><br><?= !empty($data['tanggal_test']) ? $escape(date('d-m-Y', strtotime($data['tanggal_test']))) : 'N/A' ?></div>
                            <div class="col-md-6 mb-3"><strong>Dokter pemeriksa</strong><br><?= $escape($data['nama_dokter'] ?? '-') ?></div>
                        </div>
                        <hr>
                        <div class="row">
                            <div class="col-md-6 mb-3"><strong>Tinggi badan</strong><br><?= $escape($data['tinggi_badan'] ?? '-') ?> cm</div>
                            <div class="col-md-6 mb-3"><strong>Berat badan</strong><br><?= $escape($data['berat_badan'] ?? '-') ?> kg</div>
                            <div class="col-md-6 mb-0"><strong>IMT</strong><br><?= $escape($data['imt'] ?? '-') ?></div>
                            <div class="col-md-6 mb-0"><strong>Lingkar perut</strong><br><?= $escape($data['lingkar_perut'] ?? '-') ?> cm</div>
                        </div>
                    </div>
                </div>

                <div class="card border-primary">
                    <div class="card-header bg-light font-weight-bold">Hasil Seluruh Pemeriksaan NAPFA</div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-bordered table-sm mb-3">
                                <thead class="thead-light">
                                    <tr>
                                        <th>No.</th>
                                        <th>Pemeriksaan</th>
                                        <th>Hasil</th>
                                        <th>Skor</th>
                                        <th>Keterangan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($tests as $index => $test): ?>
                                        <tr>
                                            <td><?= $index + 1 ?></td>
                                            <td><?= $escape($test[0]) ?></td>
                                            <td><?= $format_test_value($test[1], $test[2], $test[3]) ?></td>
                                            <td><?= (int)($summary['scores'][$test[2]] ?? 0) ?: '—' ?></td>
                                            <td><?= $escape($summary['labels'][$test[2]] ?? '-') ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                                <tfoot>
                                    <tr class="table-info font-weight-bold">
                                        <td colspan="3">Total skor / kategori</td>
                                        <td><?= $escape($summary['complete'] ? $summary['total'] : '—') ?></td>
                                        <td><?= $escape($summary['category']) ?></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                        <p class="small text-muted mb-0"><?= $escape(napfaCategoryExplanation($summary)) ?></p>
                    </div>
                </div>
            </div>
        </div>

        <?php if ($is_occupational_specialist): ?>
            <div class="col-lg-5">
                <div class="card border-warning recommendation-editor">
                    <div class="card-header bg-light font-weight-bold">
                        <?= $previous_recommendation !== '' ? 'Edit Rekomendasi Dokter Spesialis Okupasi' : 'Rekomendasi Dokter Spesialis Okupasi' ?>
                    </div>
                    <div class="card-body">
                        <p class="small text-muted" id="recommendationReviewHint">Untuk mengaktifkan kolom komponen, rekomendasi, dan tombol simpan, gulir panel hasil pemeriksaan di sebelah kiri hingga paling bawah.</p>
                        <?php if ($previous_recommendation !== ''): ?>
                            <div class="alert alert-secondary">
                                <strong>Rekomendasi sebelumnya</strong>
                                <div class="mt-2"><?= nl2br($escape($previous_recommendation)) ?></div>
                            </div>
                        <?php endif; ?>
                        <label for="napfa_komponen_perlu_ditingkatkan">Komponen yang perlu ditingkatkan</label>
                        <textarea name="komponen_perlu_ditingkatkan" id="napfa_komponen_perlu_ditingkatkan" class="form-control mb-3" rows="4" required disabled><?= $escape($data['komponen_perlu_ditingkatkan'] ?? '') ?></textarea>
                        <label for="napfa_rekomendasi"><?= $previous_recommendation !== '' ? 'Perbarui rekomendasi' : 'Rekomendasi' ?></label>
                        <textarea name="rekomendasi" id="napfa_rekomendasi" class="form-control" rows="8" required disabled><?= $escape($data['rekomendasi'] ?? '') ?></textarea>
                    </div>
                </div>
            </div>
        <?php elseif (trim((string)($data['rekomendasi'] ?? '')) !== ''): ?>
            <div class="col-lg-5">
                <div class="alert alert-info mb-0">
                    <strong>Rekomendasi:</strong><br>
                    <?= nl2br($escape($data['rekomendasi'])) ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
