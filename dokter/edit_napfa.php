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
               IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
        FROM napfa_results n
        JOIN pasien p ON n.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN registrasi_mcu rm ON n.registrasi_mcu_id = rm.id
        LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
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

// Query untuk mendapatkan daftar dokter
$dokter_list = [];
try {
    $result = $koneksi->query("SELECT nik, nama, sip FROM dokter ORDER BY nama");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $dokter_list[] = $row;
        }
    }
} catch (Exception $e) {
    echo '<div class="alert alert-danger">Error fetching doctor data: ' . $e->getMessage() . '</div>';
}
?>

<div class="modal-header">
    <h5 class="modal-title">Edit Hasil Test NAPFA</h5>
    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
        <span aria-hidden="true">&times;</span>
    </button>
</div>
<form method="post" action="input_napfa.php">
    <div class="modal-body">
        <input type="hidden" name="edit_id" value="<?= $data['id'] ?>">
        
        <div class="form-row">
            <div class="col-md-4 mb-3">
                <label>No. Rekam Medis</label>
                <input type="text" class="form-control" value="<?= htmlspecialchars($data['no_rkm_medis']) ?>" readonly>
                <input type="hidden" name="no_rkm_medis" value="<?= htmlspecialchars($data['no_rkm_medis']) ?>">
            </div>
            <div class="col-md-4 mb-3">
                <label>Nama Pasien</label>
                <input type="text" class="form-control" value="<?= htmlspecialchars($data['nm_pasien']) ?>" readonly>
            </div>
            <div class="col-md-4 mb-3">
                <label>Tanggal Lahir</label>
                <input type="text" class="form-control" value="<?= !empty($data['tgl_lahir']) ? date('d-m-Y', strtotime($data['tgl_lahir'])) : 'N/A' ?>" readonly>
            </div>
        </div>

        <div class="form-row">
            <div class="col-md-4 mb-3">
                <label>Jenis Kelamin</label>
                <input type="text" class="form-control" value="<?= htmlspecialchars($data['jk']) ?>" readonly>
            </div>
            <div class="col-md-4 mb-3">
                <label>Perusahaan</label>
                <input type="text" class="form-control" value="<?= htmlspecialchars($data['perusahaan']) ?>" readonly>
            </div>
            <div class="col-md-4 mb-3">
                <label>Tanggal Pemeriksaan</label>
                <input type="date" name="tanggal_test" class="form-control" value="<?= htmlspecialchars($data['tanggal_test']) ?>" required>
            </div>
        </div>

        <div class="form-row">
            <div class="col-md-4 mb-3">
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
            <div class="col-md-3 mb-3">
                <label>Tinggi Badan (cm)</label>
                <input type="number" step="0.1" name="tinggi_badan" id="tinggi_badan" class="form-control" value="<?= htmlspecialchars($data['tinggi_badan']) ?>" required>
            </div>
            <div class="col-md-3 mb-3">
                <label>Berat Badan (kg)</label>
                <input type="number" step="0.1" name="berat_badan" id="berat_badan" class="form-control" value="<?= htmlspecialchars($data['berat_badan']) ?>" required>
            </div>
            <div class="col-md-2 mb-3">
                <label>IMT</label>
                <input type="text" name="imt" id="imt_result" class="form-control imt-result" value="<?= htmlspecialchars($data['imt']) ?>" readonly>
            </div>
        </div>

        <div class="form-row">
            <div class="col-md-4 mb-3">
                <label>Lingkar Perut (cm)</label>
                <input type="number" step="0.1" name="lingkar_perut" class="form-control" value="<?= htmlspecialchars($data['lingkar_perut']) ?>">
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
                                <td>
                                    <input type="number" name="sit_up" class="form-control sit-up-input" value="<?= htmlspecialchars($data['sit_up']) ?>" placeholder="Jumlah">
                                </td>
                                <td>
                                    <input type="number" name="sit_up_score" class="form-control score-input" value="<?= htmlspecialchars($data['sit_up_score']) ?>" placeholder="Score">
                                </td>
                                <td>
                                    <input type="text" name="sit_up_keterangan" class="form-control" value="<?= htmlspecialchars($data['sit_up_keterangan']) ?>" placeholder="Keterangan">
                                </td>
                            </tr>
                            <tr>
                                <td>2</td>
                                <td>Sit & Reach</td>
                                <td>
                                    <input type="number" step="0.1" name="sit_reach" class="form-control sit-reach-input" value="<?= htmlspecialchars($data['sit_reach']) ?>" placeholder="cm">
                                </td>
                                <td>
                                    <input type="number" name="sit_reach_score" class="form-control score-input" value="<?= htmlspecialchars($data['sit_reach_score']) ?>" placeholder="Score">
                                </td>
                                <td>
                                    <input type="text" name="sit_reach_keterangan" class="form-control" value="<?= htmlspecialchars($data['sit_reach_keterangan']) ?>" placeholder="Keterangan">
                                </td>
                            </tr>
                            <tr>
                                <td>3</td>
                                <td>Push Up</td>
                                <td>
                                    <input type="number" name="push_up" class="form-control push-up-input" value="<?= htmlspecialchars($data['push_up']) ?>" placeholder="Jumlah">
                                </td>
                                <td>
                                    <input type="number" name="push_up_score" class="form-control score-input" value="<?= htmlspecialchars($data['push_up_score']) ?>" placeholder="Score">
                                </td>
                                <td>
                                    <input type="text" name="push_up_keterangan" class="form-control" value="<?= htmlspecialchars($data['push_up_keterangan']) ?>" placeholder="Keterangan">
                                </td>
                            </tr>
                            <tr>
                                <td>4</td>
                                <td>Standing Broad Jump</td>
                                <td>
                                    <input type="number" step="0.1" name="broad_jump" class="form-control broad-jump-input" value="<?= htmlspecialchars($data['broad_jump']) ?>" placeholder="cm">
                                </td>
                                <td>
                                    <input type="number" name="broad_jump_score" class="form-control score-input" value="<?= htmlspecialchars($data['broad_jump_score']) ?>" placeholder="Score">
                                </td>
                                <td>
                                    <input type="text" name="broad_jump_keterangan" class="form-control" value="<?= htmlspecialchars($data['broad_jump_keterangan']) ?>" placeholder="Keterangan">
                                </td>
                            </tr>
                            <tr>
                                <td>5</td>
                                <td>4x10m Shuttle Run</td>
                                <td>
                                    <input type="number" step="0.1" min="0" name="shuttle_run" class="form-control shuttle-run-input" value="<?= htmlspecialchars($data['shuttle_run']) ?>" placeholder="Detik, contoh 12.2">
                                </td>
                                <td>
                                    <input type="number" name="shuttle_run_score" class="form-control score-input" value="<?= htmlspecialchars($data['shuttle_run_score']) ?>" placeholder="Score">
                                </td>
                                <td>
                                    <input type="text" name="shuttle_run_keterangan" class="form-control" value="<?= htmlspecialchars($data['shuttle_run_keterangan']) ?>" placeholder="Keterangan">
                                </td>
                            </tr>
                            <tr>
                                <td>6</td>
                                <td>Rockport 1.609 km</td>
                                <td>
                                    <input type="text" name="run_walk_time" class="form-control run-walk-input" value="<?= htmlspecialchars($data['run_walk_time']) ?>" placeholder="MM:SS, contoh 10:49" pattern="[0-9]{1,2}:[0-5][0-9]" maxlength="5" title="Gunakan format MM:SS, contoh 10:49">
                                </td>
                                <td>
                                    <input type="number" name="run_walk_score" class="form-control score-input" value="<?= htmlspecialchars($data['run_walk_score']) ?>" placeholder="Score">
                                </td>
                                <td>
                                    <input type="text" name="run_walk_keterangan" class="form-control" value="<?= htmlspecialchars($data['run_walk_keterangan']) ?>" placeholder="Keterangan">
                                </td>
                            </tr>
                        </tbody>
                        <tfoot>
                            <tr class="table-info">
                                <td colspan="2" class="text-right font-weight-bold">Total Score</td>
                                <td>
                                    <input type="number" class="form-control font-weight-bold" id="total_score" name="total_score" value="<?= htmlspecialchars($data['total_score']) ?>" placeholder="Total">
                                </td>
                                <td>
                                    <input type="text" class="form-control" id="kategori" name="kategori" value="<?= htmlspecialchars($data['kategori']) ?>" placeholder="Kategori">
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

<script>
$(document).ready(function() {
    // Fungsi untuk menghitung IMT
    function calculateIMT() {
        var tinggiBadan = parseFloat($('#tinggi_badan').val());
        var beratBadan = parseFloat($('#berat_badan').val());
        
        if (tinggiBadan && beratBadan) {
            // Konversi tinggi badan dari cm ke meter
            var tinggiMeter = tinggiBadan / 100;
            
            // Hitung IMT: berat badan (kg) / (tinggi badan (m) * tinggi badan (m))
            var imt = beratBadan / (tinggiMeter * tinggiMeter);
            
            // Tampilkan hasil dengan 2 angka di belakang koma
            $('#imt_result').val(imt.toFixed(2));
        } else {
            $('#imt_result').val('');
        }
    }

    // Event listeners untuk input tinggi dan berat badan
    $('#tinggi_badan, #berat_badan').on('input', function() {
        calculateIMT();
    });

    // Hitung IMT saat pertama kali dimuat
    calculateIMT();
});
</script>
