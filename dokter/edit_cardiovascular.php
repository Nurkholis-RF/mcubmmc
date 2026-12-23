<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'dokter') {
    exit('Akses ditolak');
}

include '../conf/koneksi.php';

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    exit('<div class="alert alert-danger">ID tidak valid</div>');
}

$id = (int)$_GET['id'];

try {
    $query = $koneksi->prepare("
        SELECT c.*, p.nm_pasien, p.no_ktp, p.umur as umur_pasien, p.jk as jk_pasien,
               IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan,
               d.nama as nama_dokter, d.sip as sip_dokter
        FROM cardiovascular_scores c
        JOIN pasien p ON c.no_rkm_medis = p.no_rkm_medis
        JOIN registrasi_mcu rm ON c.registrasi_mcu_id = rm.id
        LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
        LEFT JOIN dokter d ON c.dokter_pemeriksa = d.nik
        WHERE c.id = ?
    ");
    $query->bind_param("i", $id);
    $query->execute();
    $result = $query->get_result();
    $data = $result->fetch_assoc();

    if (!$data) {
        throw new Exception("Data tidak ditemukan");
    }

    // Get list of doctors
    $dokter_list = [];
    $result_dokter = $koneksi->query("SELECT nik, nama, sip FROM dokter ORDER BY nama");
    if ($result_dokter) {
        while ($row = $result_dokter->fetch_assoc()) {
            $dokter_list[] = $row;
        }
    }

} catch (Exception $e) {
    echo '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
    exit;
}
?>

<div class="container-fluid">
    <input type="hidden" name="edit_id" value="<?= $data['id'] ?>">
    
    <!-- Informasi Pasien -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card border-left-primary shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                                Informasi Pasien
                            </div>
                            <div class="row mt-3">
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label><strong>No. RM:</strong></label>
                                        <input type="text" class="form-control" value="<?= htmlspecialchars($data['no_rkm_medis']) ?>" readonly>
                                        <input type="hidden" name="no_rkm_medis" value="<?= htmlspecialchars($data['no_rkm_medis']) ?>">
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label><strong>Nama Pasien:</strong></label>
                                        <input type="text" class="form-control" name="nama_pasien" value="<?= htmlspecialchars($data['nama_pasien'] ?? $data['nm_pasien']) ?>" required>
                                    </div>
                                </div>
                                <div class="col-md-2">
                                    <div class="form-group">
                                        <label><strong>Umur:</strong></label>
                                        <input type="number" class="form-control" name="umur" value="<?= htmlspecialchars($data['umur'] ?? $data['umur_pasien']) ?>" required>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label><strong>Jenis Kelamin:</strong></label>
                                        <select name="jenis_kelamin" class="form-control" required>
                                            <option value="Laki-laki" <?= ($data['jenis_kelamin'] == 'Laki-laki') ? 'selected' : '' ?>>Laki-laki</option>
                                            <option value="Perempuan" <?= ($data['jenis_kelamin'] == 'Perempuan') ? 'selected' : '' ?>>Perempuan</option>
                                            <option value="Lainnya" <?= ($data['jenis_kelamin'] == 'Lainnya') ? 'selected' : '' ?>>Lainnya</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label><strong>Perusahaan:</strong></label>
                                        <input type="text" class="form-control" value="<?= htmlspecialchars($data['perusahaan']) ?>" readonly>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label><strong>Tanggal Pemeriksaan:</strong></label>
                                        <input type="date" name="tanggal_pemeriksaan" class="form-control" value="<?= date('Y-m-d', strtotime($data['tanggal_pemeriksaan'])) ?>" required>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label><strong>Dokter Pemeriksa:</strong></label>
                                        <select name="dokter_pemeriksa" class="form-control" required>
                                            <option value="">-- Pilih Dokter --</option>
                                            <?php foreach ($dokter_list as $dokter): ?>
                                            <option value="<?= htmlspecialchars($dokter['nik']) ?>" 
                                                <?= ($data['dokter_pemeriksa'] == $dokter['nik']) ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($dokter['nama']) ?> (<?= htmlspecialchars($dokter['sip']) ?>)
                                            </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- JAKARTA CARDIOVASCULAR SCORE (JCS) Section -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">
                        <i class="fas fa-heartbeat mr-1"></i> JAKARTA CARDIOVASCULAR SCORE (JCS)
                    </h6>
                </div>
                <div class="card-body">
                    <div class="form-row">
                        <div class="col-md-6 mb-3">
                            <label>Jenis Kelamin</label>
                            <div>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="jcs_gender" id="edit_jcs_gender_p" value="0" 
                                        <?= $data['jcs_gender'] == 0 ? 'checked' : '' ?> required>
                                    <label class="form-check-label" for="edit_jcs_gender_p">Perempuan (0)</label>
                                </div>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="jcs_gender" id="edit_jcs_gender_l" value="1" 
                                        <?= $data['jcs_gender'] == 1 ? 'checked' : '' ?> required>
                                    <label class="form-check-label" for="edit_jcs_gender_l">Laki-laki (1)</label>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label>Umur</label>
                            <select name="jcs_umur" class="form-control" required>
                                <option value="">-- Pilih Rentang Umur --</option>
                                <option value="-4" <?= $data['jcs_umur'] == -4 ? 'selected' : '' ?>>25-34 (-4)</option>
                                <option value="-3" <?= $data['jcs_umur'] == -3 ? 'selected' : '' ?>>35-39 (-3)</option>
                                <option value="-2" <?= $data['jcs_umur'] == -2 ? 'selected' : '' ?>>40-44 (-2)</option>
                                <option value="0" <?= $data['jcs_umur'] == 0 ? 'selected' : '' ?>>45-49 (0)</option>
                                <option value="1" <?= $data['jcs_umur'] == 1 ? 'selected' : '' ?>>50-54 (1)</option>
                                <option value="2" <?= $data['jcs_umur'] == 2 ? 'selected' : '' ?>>55-60 (2)</option>
                                <option value="3" <?= $data['jcs_umur'] == 3 ? 'selected' : '' ?>>60-64 (3)</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="col-md-6 mb-3">
                            <label>Tekanan Darah</label>
                            <select name="jcs_tekanan_darah" class="form-control" required>
                                <option value="">-- Pilih Tekanan Darah --</option>
                                <option value="0" <?= $data['jcs_tekanan_darah'] == 0 ? 'selected' : '' ?>>&lt;130/84 (0)</option>
                                <option value="1" <?= $data['jcs_tekanan_darah'] == 1 ? 'selected' : '' ?>>130-139/85-89 (1)</option>
                                <option value="2" <?= $data['jcs_tekanan_darah'] == 2 ? 'selected' : '' ?>>140-159/90-99 (2)</option>
                                <option value="3" <?= $data['jcs_tekanan_darah'] == 3 ? 'selected' : '' ?>>170-179/100-109 (3)</option>
                                <option value="4" <?= $data['jcs_tekanan_darah'] == 4 ? 'selected' : '' ?>>≥180/ ≥110 (4)</option>
                            </select>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label>Indeks Massa Tubuh</label>
                            <select name="jcs_imt" class="form-control" required>
                                <option value="">-- Pilih IMT --</option>
                                <option value="0" <?= $data['jcs_imt'] == 0 ? 'selected' : '' ?>>13.79 - 25.99 (0)</option>
                                <option value="1" <?= $data['jcs_imt'] == 1 ? 'selected' : '' ?>>26 - 29.99 (1)</option>
                                <option value="2" <?= $data['jcs_imt'] == 2 ? 'selected' : '' ?>>30 - 35.58 (2)</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="col-md-6 mb-3">
                            <label>Kebiasaan Merokok</label>
                            <div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="jcs_merokok" id="edit_jcs_merokok_tidak" value="0" 
                                        <?= $data['jcs_merokok'] == 0 ? 'checked' : '' ?> required>
                                    <label class="form-check-label" for="edit_jcs_merokok_tidak">Tidak pernah (0)</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="jcs_merokok" id="edit_jcs_merokok_mantan" value="3" 
                                        <?= $data['jcs_merokok'] == 3 ? 'checked' : '' ?> required>
                                    <label class="form-check-label" for="edit_jcs_merokok_mantan">Mantan perokok (3)</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="jcs_merokok" id="edit_jcs_merokok_perokok" value="4" 
                                        <?= $data['jcs_merokok'] == 4 ? 'checked' : '' ?> required>
                                    <label class="form-check-label" for="edit_jcs_merokok_perokok">Perokok (4)</label>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label>Diabetes Mellitus</label>
                            <div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="jcs_dm" id="edit_jcs_dm_tidak" value="0" 
                                        <?= $data['jcs_dm'] == 0 ? 'checked' : '' ?> required>
                                    <label class="form-check-label" for="edit_jcs_dm_tidak">Tidak (0)</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="jcs_dm" id="edit_jcs_dm_ya" value="2" 
                                        <?= $data['jcs_dm'] == 2 ? 'checked' : '' ?> required>
                                    <label class="form-check-label" for="edit_jcs_dm_ya">Ya (2)</label>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="col-md-6 mb-3">
                            <label>Aktivitas Fisik Mingguan</label>
                            <select name="jcs_aktivitas" class="form-control" required>
                                <option value="">-- Pilih Aktivitas Fisik --</option>
                                <option value="2" <?= $data['jcs_aktivitas'] == 2 ? 'selected' : '' ?>>Tidak ada (2)</option>
                                <option value="1" <?= $data['jcs_aktivitas'] == 1 ? 'selected' : '' ?>>Rendah (1x/minggu) (1)</option>
                                <option value="0" <?= $data['jcs_aktivitas'] == 0 ? 'selected' : '' ?>>Sedang (2x/minggu) (0)</option>
                                <option value="-3" <?= $data['jcs_aktivitas'] == -3 ? 'selected' : '' ?>>Berat (3x/minggu) (-3)</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- FRAMINGHAM RISK SCORE (FRS) Section -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">
                        <i class="fas fa-chart-line mr-1"></i> FRAMINGHAM RISK SCORE (FRS)
                    </h6>
                </div>
                <div class="card-body">
                    <div class="form-row">
                        <div class="col-md-6 mb-3">
                            <label>Umur</label>
                            <select name="frs_umur" class="form-control" required>
                                <option value="">-- Pilih Rentang Umur --</option>
                                <option value="-1" <?= $data['frs_umur'] == -1 ? 'selected' : '' ?>>Laki &lt;35 (-1)</option>
                                <option value="0" <?= $data['frs_umur'] == 0 ? 'selected' : '' ?>>Laki 35-39 (0)</option>
                                <option value="1" <?= $data['frs_umur'] == 1 ? 'selected' : '' ?>>Laki 40-44 (1)</option>
                                <option value="2" <?= $data['frs_umur'] == 2 ? 'selected' : '' ?>>Laki 45-49 (2)</option>
                                <option value="3" <?= $data['frs_umur'] == 3 ? 'selected' : '' ?>>Laki 50-54 (3)</option>
                                <option value="4" <?= $data['frs_umur'] == 4 ? 'selected' : '' ?>>Laki 55-60 (4)</option>
                                <option value="5" <?= $data['frs_umur'] == 5 ? 'selected' : '' ?>>Laki 60-64 (5)</option>
                                <option value="6" <?= $data['frs_umur'] == 6 ? 'selected' : '' ?>>Laki 65-69 (6)</option>
                                <option value="7" <?= $data['frs_umur'] == 7 ? 'selected' : '' ?>>Laki 70-74 (7)</option>
                                <option value="-9" <?= $data['frs_umur'] == -9 ? 'selected' : '' ?>>Wanita &lt;35 (-9)</option>
                                <option value="-4" <?= $data['frs_umur'] == -4 ? 'selected' : '' ?>>Wanita 35-39 (-4)</option>
                                <option value="0" <?= $data['frs_umur'] == 0 ? 'selected' : '' ?>>Wanita 40-44 (0)</option>
                                <option value="3" <?= $data['frs_umur'] == 3 ? 'selected' : '' ?>>Wanita 45-49 (3)</option>
                                <option value="6" <?= $data['frs_umur'] == 6 ? 'selected' : '' ?>>Wanita 50-54 (6)</option>
                                <option value="7" <?= $data['frs_umur'] == 7 ? 'selected' : '' ?>>Wanita 55-60 (7)</option>
                                <option value="8" <?= $data['frs_umur'] == 8 ? 'selected' : '' ?>>Wanita 60-64 (8)</option>
                                <option value="8" <?= $data['frs_umur'] == 8 ? 'selected' : '' ?>>Wanita 65-69 (8)</option>
                                <option value="8" <?= $data['frs_umur'] == 8 ? 'selected' : '' ?>>Wanita 70-74 (8)</option>
                            </select>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label>Kolesterol Total (mg/dl)</label>
                            <select name="frs_kolesterol" class="form-control" required>
                                <option value="">-- Pilih Kolesterol Total --</option>
                                <option value="-3" <?= $data['frs_kolesterol'] == -3 ? 'selected' : '' ?>>&lt;160 (-3)</option>
                                <option value="0" <?= $data['frs_kolesterol'] == 0 ? 'selected' : '' ?>>160-199 (0)</option>
                                <option value="1" <?= $data['frs_kolesterol'] == 1 ? 'selected' : '' ?>>200-239 (1)</option>
                                <option value="2" <?= $data['frs_kolesterol'] == 2 ? 'selected' : '' ?>>240-279 (2)</option>
                                <option value="3" <?= $data['frs_kolesterol'] == 3 ? 'selected' : '' ?>>≥280 (3)</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="col-md-6 mb-3">
                            <label>HDL-Chol (mg/dl)</label>
                            <select name="frs_hdl" class="form-control" required>
                                <option value="">-- Pilih HDL --</option>
                                <option value="-2" <?= $data['frs_hdl'] == -2 ? 'selected' : '' ?>>≥60 (-2)</option>
                                <option value="0" <?= $data['frs_hdl'] == 0 ? 'selected' : '' ?>>50-59 (0)</option>
                                <option value="1" <?= $data['frs_hdl'] == 1 ? 'selected' : '' ?>>45-49 (1)</option>
                                <option value="2" <?= $data['frs_hdl'] == 2 ? 'selected' : '' ?>>35-44 (2)</option>
                                <option value="5" <?= $data['frs_hdl'] == 5 ? 'selected' : '' ?>>&lt;35 (5)</option>
                            </select>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label>Tekanan Darah Sistolik</label>
                            <select name="frs_td" class="form-control" required>
                                <option value="">-- Pilih TD Sistolik --</option>
                                <option value="0" <?= $data['frs_td'] == 0 ? 'selected' : '' ?>>&lt;120 (0)</option>
                                <option value="0" <?= $data['frs_td'] == 0 ? 'selected' : '' ?>>120-129 (0)</option>
                                <option value="1" <?= $data['frs_td'] == 1 ? 'selected' : '' ?>>130-139 (1)</option>
                                <option value="2" <?= $data['frs_td'] == 2 ? 'selected' : '' ?>>140-159 (2)</option>
                                <option value="3" <?= $data['frs_td'] == 3 ? 'selected' : '' ?>>≥160 (3)</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="col-md-6 mb-3">
                            <label>Diabetes Mellitus</label>
                            <div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="frs_dm" id="edit_frs_dm_tidak" value="0" 
                                        <?= $data['frs_dm'] == 0 ? 'checked' : '' ?> required>
                                    <label class="form-check-label" for="edit_frs_dm_tidak">Tidak (0)</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="frs_dm" id="edit_frs_dm_laki" value="2" 
                                        <?= $data['frs_dm'] == 2 ? 'checked' : '' ?> required>
                                    <label class="form-check-label" for="edit_frs_dm_laki">Ya (2 laki-laki)</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="frs_dm" id="edit_frs_dm_wanita" value="4" 
                                        <?= $data['frs_dm'] == 4 ? 'checked' : '' ?> required>
                                    <label class="form-check-label" for="edit_frs_dm_wanita">Ya (4 wanita)</label>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label>Merokok</label>
                            <div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="frs_smoking" id="edit_frs_smoking_tidak" value="0" 
                                        <?= $data['frs_smoking'] == 0 ? 'checked' : '' ?> required>
                                    <label class="form-check-label" for="edit_frs_smoking_tidak">Tidak (0)</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="frs_smoking" id="edit_frs_smoking_ya" value="2" 
                                        <?= $data['frs_smoking'] == 2 ? 'checked' : '' ?> required>
                                    <label class="form-check-label" for="edit_frs_smoking_ya">Ya (2)</label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Score Results -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">
                        <i class="fas fa-calculator mr-1"></i> Hasil Skoring
                    </h6>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Total Skor JCS:</label>
                                <input type="text" class="form-control" id="edit_total_jcs" name="total_jcs" value="<?= $data['total_jcs'] ?>" readonly>
                            </div>
                            <div class="form-group">
                                <label>Kategori Risiko JCS:</label>
                                <input type="text" class="form-control" id="edit_kategori_jcs" name="kategori_jcs" value="<?= htmlspecialchars($data['kategori_jcs']) ?>" readonly>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Total Skor FRS:</label>
                                <input type="text" class="form-control" id="edit_total_frs" name="total_frs" value="<?= $data['total_frs'] ?>" readonly>
                            </div>
                            <div class="form-group">
                                <label>Kategori Risiko FRS:</label>
                                <input type="text" class="form-control" id="edit_kategori_frs" name="kategori_frs" value="<?= htmlspecialchars($data['kategori_frs']) ?>" readonly>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Keterangan -->
    <div class="row">
        <div class="col-12">
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">
                        <i class="fas fa-sticky-note mr-1"></i> Keterangan / Kesimpulan
                    </h6>
                </div>
                <div class="card-body">
                    <div class="form-group">
                        <textarea name="keterangan" class="form-control" rows="4" placeholder="Masukkan keterangan atau kesimpulan dari hasil skoring kardiovaskular..."><?= htmlspecialchars($data['keterangan']) ?></textarea>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Fungsi untuk menghitung skor otomatis di modal edit
function calculateEditScores() {
    // Hitung JCS
    let total_jcs = 0;
    const jcs_fields = ['jcs_gender', 'jcs_umur', 'jcs_tekanan_darah', 'jcs_imt', 'jcs_merokok', 'jcs_dm', 'jcs_aktivitas'];
    
    jcs_fields.forEach(field => {
        const element = document.querySelector(`[name="${field}"]:checked`) || document.querySelector(`select[name="${field}"]`);
        if (element && element.value) {
            total_jcs += parseInt(element.value);
        }
    });
    
    // Hitung FRS
    let total_frs = 0;
    const frs_fields = ['frs_umur', 'frs_kolesterol', 'frs_hdl', 'frs_td', 'frs_dm', 'frs_smoking'];
    
    frs_fields.forEach(field => {
        const element = document.querySelector(`[name="${field}"]:checked`) || document.querySelector(`select[name="${field}"]`);
        if (element && element.value) {
            total_frs += parseInt(element.value);
        }
    });
    
    // Update tampilan skor JCS
    document.getElementById('edit_total_jcs').value = total_jcs;
    let kategori_jcs = "";
    if (total_jcs <= 1) {
        kategori_jcs = "Risiko Rendah (-7 s/d 1)";
    } else if (total_jcs >= 2 && total_jcs <= 4) {
        kategori_jcs = "Risiko Sedang (2 s/d 4)";
    } else if (total_jcs >= 5) {
        kategori_jcs = "Risiko Tinggi (≥5)";
    }
    document.getElementById('edit_kategori_jcs').value = kategori_jcs;
    
    // Update tampilan skor FRS
    document.getElementById('edit_total_frs').value = total_frs;
    let kategori_frs = "";
    if (total_frs < 10) {
        kategori_frs = "Risiko Rendah (<10%)";
    } else if (total_frs >= 10 && total_frs <= 19) {
        kategori_frs = "Risiko Sedang (10-19%)";
    } else {
        kategori_frs = "Risiko Tinggi (≥20%)";
    }
    document.getElementById('edit_kategori_frs').value = kategori_frs;
}

// Attach event listeners untuk perhitungan otomatis
$(document).ready(function() {
    $('input, select').on('change', function() {
        calculateEditScores();
    });
    
    // Hitung skor awal
    calculateEditScores();
});
</script>
