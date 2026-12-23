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
    $edit_age = napfaAgeAtDate($data['tgl_lahir'], $data['tanggal_test'], $data['umur']);
    $edit_tests = [
        'sit_up' => ['value' => 'sit_up', 'score' => 'sit_up_score', 'label' => 'sit_up_keterangan'],
        'sit_reach' => ['value' => 'sit_reach', 'score' => 'sit_reach_score', 'label' => 'sit_reach_keterangan'],
        'push_up' => ['value' => 'push_up', 'score' => 'push_up_score', 'label' => 'push_up_keterangan'],
        'broad_jump' => ['value' => 'broad_jump', 'score' => 'broad_jump_score', 'label' => 'broad_jump_keterangan'],
        'shuttle_run' => ['value' => 'shuttle_run', 'score' => 'shuttle_run_score', 'label' => 'shuttle_run_keterangan'],
        'rockport' => ['value' => 'run_walk_time', 'score' => 'run_walk_score', 'label' => 'run_walk_keterangan']
    ];
    $edit_not_assessed = [];
    foreach ($edit_tests as $test => $fields) {
        $label = trim((string)$data[$fields['label']]);
        if (preg_match('/^Tidak dinilai(?::\s*(.*))?$/i', $label, $match)) {
            $edit_not_assessed[$test] = trim($match[1] ?? '') ?: 'Alasan tidak tercatat';
        } elseif ($label === '' &&
                  ((string)$data[$fields['value']] === '' ||
                   ((int)$data[$fields['score']] === 0 && is_numeric($data[$fields['value']]) && (float)$data[$fields['value']] == 0))) {
            $edit_not_assessed[$test] = 'Data hasil tidak tersedia';
        }
    }
    if (!napfaHasRecordedMeasurements($data)) {
        foreach ($edit_tests as $test => $fields) {
            $edit_not_assessed[$test] = 'Data hasil tidak tersedia';
        }
    } else {
        foreach (['broad_jump', 'shuttle_run'] as $test) {
            $field = $edit_tests[$test]['value'];
            if ((float)$data[$field] <= 0) {
                $edit_not_assessed[$test] = 'Data hasil tidak tersedia';
            }
        }
    }
} catch (Exception $e) {
    echo '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
    exit;
}

// Get doctor list
 $dokter_list = [];
try {
    $result_dokter = $koneksi->query("SELECT nik, nama, sip FROM dokter ORDER BY nama");
    if ($result_dokter) {
        $dokter_list = $result_dokter->fetch_all(MYSQLI_ASSOC);
    }
} catch (Exception $e) {
    // Handle error silently
}
?>

<div class="modal-header">
    <h5 class="modal-title">Edit Hasil Test NAPFA</h5>
    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
        <span aria-hidden="true">&times;</span>
    </button>
</div>
<form method="post" id="editForm">
    <div class="modal-body">
        <input type="hidden" name="edit_id" value="<?= $id ?>">
        <input type="hidden" name="napfa_age" value="<?= (int)$edit_age ?>">
        <input type="hidden" name="napfa_birth" value="<?= htmlspecialchars($data['tgl_lahir']) ?>">
        <input type="hidden" name="napfa_sex" value="<?= htmlspecialchars($data['jk']) ?>">
        <input type="hidden" name="registrasi_mcu_id" value="<?= (int)$data['registrasi_mcu_id'] ?>">
        
        <div class="card shadow mb-4">
            <div class="card-header py-3 bg-primary text-white">
                <h6 class="m-0 font-weight-bold">DATA UMUM</h6>
            </div>
            <div class="card-body">
                <div class="form-row">
                    <div class="col-md-4 mb-3">
                        <label>No. Rekam Medis</label>
                        <input type="text" class="form-control" name="no_rkm_medis" value="<?= htmlspecialchars($data['no_rkm_medis']) ?>" readonly>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label>Nama Pasien</label>
                        <input type="text" class="form-control" value="<?= htmlspecialchars($data['nm_pasien']) ?>" readonly>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label>Perusahaan</label>
                        <input type="text" class="form-control" value="<?= htmlspecialchars($data['perusahaan']) ?>" readonly>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="col-md-3 mb-3">
                        <label>Tanggal Tes</label>
                        <input type="date" name="tanggal_test" class="form-control" value="<?= date('Y-m-d', strtotime($data['tanggal_test'])) ?>" required>
                    </div>
                    <div class="col-md-3 mb-3">
                        <label>Tinggi Badan (cm)</label>
                        <input type="number" step="0.1" name="tinggi_badan" id="tinggi_badan" class="form-control" value="<?= htmlspecialchars($data['tinggi_badan']) ?>" required>
                    </div>
                    <div class="col-md-3 mb-3">
                        <label>Berat Badan (kg)</label>
                        <input type="number" step="0.1" name="berat_badan" id="berat_badan" class="form-control" value="<?= htmlspecialchars($data['berat_badan']) ?>" required>
                    </div>
                    <div class="col-md-3 mb-3">
                        <label>IMT</label>
                        <input type="text" id="imt_display" class="form-control" value="<?= htmlspecialchars($data['imt']) ?>" readonly style="background-color: #e9ecef;">
                        <input type="hidden" name="imt" id="imt_value" value="<?= htmlspecialchars($data['imt']) ?>">
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="col-md-3 mb-3">
                        <label>Lingkar Perut (cm)</label>
                        <input type="number" step="0.1" name="lingkar_perut" class="form-control" value="<?= htmlspecialchars($data['lingkar_perut']) ?>">
                    </div>
                    <div class="col-md-9 mb-3">
                        <label>Dokter Pemeriksa</label>
                        <select name="dokter_pemeriksa" class="form-control" required>
                            <option value="">-- Pilih Dokter --</option>
                            <?php foreach ($dokter_list as $dokter): ?>
                            <option value="<?= htmlspecialchars($dokter['nik']) ?>" <?= $data['dokter_pemeriksa'] == $dokter['nik'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($dokter['nama']) ?> (<?= htmlspecialchars($dokter['sip']) ?>)
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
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
                                <td>
                                    <input type="number" name="sit_up" class="form-control result-input napfa-test" value="<?= htmlspecialchars($data['sit_up']) ?>" min="0">
                                    <label class="small"><input type="checkbox" name="not_assessed[sit_up]" value="1" class="napfa-not-assessed" <?= isset($edit_not_assessed['sit_up']) ? 'checked' : '' ?>> Tidak dinilai</label>
                                    <input type="text" name="not_assessed_reason[sit_up]" class="form-control form-control-sm napfa-not-assessed-reason" value="<?= htmlspecialchars($edit_not_assessed['sit_up'] ?? '') ?>" placeholder="Alasan" <?= isset($edit_not_assessed['sit_up']) ? '' : 'disabled' ?>>
                                </td>
                                <td>
                                    <input type="number" name="sit_up_score" class="form-control score-input" value="<?= htmlspecialchars($data['sit_up_score']) ?>" min="0" max="5" readonly>
                                </td>
                                <td>
                                    <input type="text" name="sit_up_keterangan" class="form-control" value="<?= htmlspecialchars($data['sit_up_keterangan']) ?>" readonly>
                                </td>
                            </tr>
                            <tr>
                                <td>2</td>
                                <td>Sit & Reach</td>
                                <td>
                                    <input type="number" step="0.1" name="sit_reach" class="form-control result-input napfa-test" value="<?= number_format((float)$data['sit_reach'] / 2.54, 2, '.', '') ?>">
                                    <label class="small"><input type="checkbox" name="not_assessed[sit_reach]" value="1" class="napfa-not-assessed" <?= isset($edit_not_assessed['sit_reach']) ? 'checked' : '' ?>> Tidak dinilai</label>
                                    <input type="text" name="not_assessed_reason[sit_reach]" class="form-control form-control-sm napfa-not-assessed-reason" value="<?= htmlspecialchars($edit_not_assessed['sit_reach'] ?? '') ?>" placeholder="Alasan" <?= isset($edit_not_assessed['sit_reach']) ? '' : 'disabled' ?>>
                                </td>
                                <td>
                                    <input type="number" name="sit_reach_score" class="form-control score-input" value="<?= htmlspecialchars($data['sit_reach_score']) ?>" min="0" max="5" readonly>
                                </td>
                                <td>
                                    <input type="text" name="sit_reach_keterangan" class="form-control" value="<?= htmlspecialchars($data['sit_reach_keterangan']) ?>" readonly>
                                </td>
                            </tr>
                            <tr>
                                <td>3</td>
                                <td>Push Up</td>
                                <td>
                                    <input type="number" name="push_up" class="form-control result-input napfa-test" value="<?= htmlspecialchars($data['push_up']) ?>" min="0">
                                    <label class="small"><input type="checkbox" name="not_assessed[push_up]" value="1" class="napfa-not-assessed" <?= isset($edit_not_assessed['push_up']) ? 'checked' : '' ?>> Tidak dinilai</label>
                                    <input type="text" name="not_assessed_reason[push_up]" class="form-control form-control-sm napfa-not-assessed-reason" value="<?= htmlspecialchars($edit_not_assessed['push_up'] ?? '') ?>" placeholder="Alasan" <?= isset($edit_not_assessed['push_up']) ? '' : 'disabled' ?>>
                                </td>
                                <td>
                                    <input type="number" name="push_up_score" class="form-control score-input" value="<?= htmlspecialchars($data['push_up_score']) ?>" min="0" max="5" readonly>
                                </td>
                                <td>
                                    <input type="text" name="push_up_keterangan" class="form-control" value="<?= htmlspecialchars($data['push_up_keterangan']) ?>" readonly>
                                </td>
                            </tr>
                            <tr>
                                <td>4</td>
                                <td>Standing Broad Jump</td>
                                <td>
                                    <input type="number" step="0.1" name="broad_jump" class="form-control result-input napfa-test" value="<?= htmlspecialchars($data['broad_jump']) ?>">
                                    <label class="small"><input type="checkbox" name="not_assessed[broad_jump]" value="1" class="napfa-not-assessed" <?= isset($edit_not_assessed['broad_jump']) ? 'checked' : '' ?>> Tidak dinilai</label>
                                    <input type="text" name="not_assessed_reason[broad_jump]" class="form-control form-control-sm napfa-not-assessed-reason" value="<?= htmlspecialchars($edit_not_assessed['broad_jump'] ?? '') ?>" placeholder="Alasan" <?= isset($edit_not_assessed['broad_jump']) ? '' : 'disabled' ?>>
                                </td>
                                <td>
                                    <input type="number" name="broad_jump_score" class="form-control score-input" value="<?= htmlspecialchars($data['broad_jump_score']) ?>" min="0" max="5" readonly>
                                </td>
                                <td>
                                    <input type="text" name="broad_jump_keterangan" class="form-control" value="<?= htmlspecialchars($data['broad_jump_keterangan']) ?>" readonly>
                                </td>
                            </tr>
                            <tr>
                                <td>5</td>
                                <td>4x10m Shuttle Run</td>
                                <td>
                                    <input type="number" step="0.1" min="0" name="shuttle_run" class="form-control result-input napfa-test" value="<?= htmlspecialchars($data['shuttle_run']) ?>" placeholder="Detik, contoh 12.2">
                                    <label class="small"><input type="checkbox" name="not_assessed[shuttle_run]" value="1" class="napfa-not-assessed" <?= isset($edit_not_assessed['shuttle_run']) ? 'checked' : '' ?>> Tidak dinilai</label>
                                    <input type="text" name="not_assessed_reason[shuttle_run]" class="form-control form-control-sm napfa-not-assessed-reason" value="<?= htmlspecialchars($edit_not_assessed['shuttle_run'] ?? '') ?>" placeholder="Alasan" <?= isset($edit_not_assessed['shuttle_run']) ? '' : 'disabled' ?>>
                                </td>
                                <td>
                                    <input type="number" name="shuttle_run_score" class="form-control score-input" value="<?= htmlspecialchars($data['shuttle_run_score']) ?>" min="0" max="5" readonly>
                                </td>
                                <td>
                                    <input type="text" name="shuttle_run_keterangan" class="form-control" value="<?= htmlspecialchars($data['shuttle_run_keterangan']) ?>" readonly>
                                </td>
                            </tr>
                            <tr>
                                <td>6</td>
                                <td>Rockport 1.609 km</td>
                                <td>
                                    <input type="text" name="run_walk_time" class="form-control result-input napfa-test" value="<?= htmlspecialchars($data['run_walk_time']) ?>" placeholder="MM:SS, contoh 10:49" pattern="[0-9]{1,2}:[0-5][0-9]" maxlength="5" title="Gunakan format MM:SS, contoh 10:49">
                                    <label class="small"><input type="checkbox" name="not_assessed[rockport]" value="1" class="napfa-not-assessed" <?= isset($edit_not_assessed['rockport']) ? 'checked' : '' ?>> Tidak dinilai</label>
                                    <input type="text" name="not_assessed_reason[rockport]" class="form-control form-control-sm napfa-not-assessed-reason" value="<?= htmlspecialchars($edit_not_assessed['rockport'] ?? '') ?>" placeholder="Alasan" <?= isset($edit_not_assessed['rockport']) ? '' : 'disabled' ?>>
                                </td>
                                <td>
                                    <input type="number" name="run_walk_score" class="form-control score-input" value="<?= htmlspecialchars($data['run_walk_score']) ?>" min="0" max="5" readonly>
                                </td>
                                <td>
                                    <input type="text" name="run_walk_keterangan" class="form-control" value="<?= htmlspecialchars($data['run_walk_keterangan']) ?>" readonly>
                                </td>
                            </tr>
                        </tbody>
                        <tfoot>
                            <tr class="table-info">
                                <td colspan="2" class="text-right font-weight-bold">Total Score</td>
                                <td class="font-weight-bold">
                                    <input type="number" id="total_score" class="form-control" value="<?= htmlspecialchars($data['total_score']) ?>" readonly>
                                </td>
                                <td class="font-weight-bold">
                                    <input type="text" id="kategori" class="form-control" value="<?= htmlspecialchars($data['kategori']) ?>" readonly>
                                </td>
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                    <div class="form-group mt-3">
                        <label for="rekomendasi_edit">Rekomendasi Dokter</label>
                        <textarea name="rekomendasi" id="rekomendasi_edit" class="form-control" rows="4" placeholder="Tuliskan rekomendasi pemeriksaan atau tindak lanjut"><?= htmlspecialchars($data['rekomendasi'] ?? '') ?></textarea>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button>
        <button type="submit" name="submit_edit" class="btn btn-primary">Simpan Perubahan</button>
    </div>
</form>

<style>
    .score-input { max-width: 80px; }
    .result-input { max-width: 100px; }
</style>
