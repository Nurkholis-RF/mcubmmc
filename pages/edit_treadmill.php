<?php
// =============================================================================
// EDIT TREADMILL - MODAL CONTENT
// =============================================================================

// Start session jika belum dimulai
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Cek login
$akses_ditolak = true;
$pesan_error = '';

if (isset($_SESSION['user']) && isset($_SESSION['role'])) {
    if ($_SESSION['role'] === 'admin') {
        $akses_ditolak = false;
    } else {
        $pesan_error = 'Role tidak sesuai. Diharapkan: admin, Didapatkan: ' . $_SESSION['role'];
    }
} else {
    $pesan_error = 'Session user atau role tidak ditemukan.';
}

if ($akses_ditolak) {
    echo '<div class="alert alert-danger">';
    echo '<h5><i class="fas fa-exclamation-triangle mr-2"></i>Akses Ditolak!</h5>';
    echo '<p>' . $pesan_error . '</p>';
    echo '</div>';
    exit;
}

// Include koneksi
$koneksi_path = __DIR__ . '/../conf/koneksi.php';
if (!file_exists($koneksi_path)) {
    echo '<div class="alert alert-danger">File koneksi tidak ditemukan</div>';
    exit;
}

include $koneksi_path;

if (!isset($koneksi) || $koneksi->connect_error) {
    echo '<div class="alert alert-danger">Koneksi database gagal</div>';
    exit;
}

// Verifikasi parameter
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id <= 0) {
    echo '<div class="alert alert-danger">ID tidak valid!</div>';
    exit;
}

// Ambil data treadmill dari database
try {
    $query = "
        SELECT t.*, 
               t.file_pdf_form,
               p.nm_pasien, 
               p.no_ktp, 
               p.jk,
               COALESCE(pr.nama_perusahaan, 'Mandiri') as perusahaan,
               rm.tanggal as tanggal_registrasi
        FROM treadmill t
        INNER JOIN pasien p ON t.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN registrasi_mcu rm ON t.registrasi_mcu_id = rm.id
        LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
        WHERE t.id = ?
    ";
    
    $stmt = $koneksi->prepare($query);
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        echo '<div class="alert alert-danger">Data tidak ditemukan!</div>';
        exit;
    }
    
    $data = $result->fetch_assoc();
    
} catch (Exception $e) {
    echo '<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>';
    exit;
}
?>

<?php
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];
?>

<div class="container-fluid">
    <form method="post" action="input_treadmil.php" id="editFormTreadmil" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
        <input type="hidden" name="tab" value="hasil">
        <input type="hidden" name="submit_edit" value="1">
        <input type="hidden" name="edit_id" value="<?= $id ?>">
        <input type="hidden" name="registrasi_mcu_id" value="<?= htmlspecialchars($data['registrasi_mcu_id'] ?? 0) ?>">
        <input type="hidden" name="no_rkm_medis" value="<?= htmlspecialchars($data['no_rkm_medis'] ?? '') ?>">
        
        <!-- Info Pasien -->
        <div class="card border-info mb-3">
            <div class="card-header bg-info text-white py-2">
                <h6 class="m-0 font-weight-bold">
                    <i class="fas fa-user-md mr-2"></i>Informasi Pasien
                    <small class="float-right">ID: #<?= $id ?></small>
                </h6>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-3">
                        <div class="form-group">
                            <label><i class="fas fa-id-badge text-primary mr-1"></i>No. RM</label>
                            <input type="text" class="form-control form-control-sm bg-light" 
                                   value="<?= htmlspecialchars($data['no_rkm_medis'] ?? '') ?>" 
                                   readonly>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="form-group">
                            <label><i class="fas fa-user text-primary mr-1"></i>Nama Pasien</label>
                            <input type="text" class="form-control form-control-sm bg-light" 
                                   value="<?= htmlspecialchars($data['nm_pasien'] ?? '') ?>" 
                                   readonly>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="form-group">
                            <label><i class="fas fa-venus-mars text-primary mr-1"></i>Jenis Kelamin</label>
                            <input type="text" class="form-control form-control-sm bg-light" 
                                   value="<?= isset($data['jk']) ? ($data['jk'] == 'L' ? 'Laki-laki' : 'Perempuan') : '-' ?>" 
                                   readonly>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="form-group">
                            <label><i class="fas fa-building text-primary mr-1"></i>Perusahaan</label>
                            <input type="text" class="form-control form-control-sm bg-light" 
                                   value="<?= htmlspecialchars($data['perusahaan'] ?? '-') ?>" 
                                   readonly>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="form-group">
                            <label><i class="fas fa-calendar text-primary mr-1"></i>Tgl. Periksa</label>
                            <input type="date" class="form-control form-control-sm" 
                                   name="tanggal_periksa" 
                                   value="<?= htmlspecialchars($data['tanggal_periksa'] ?? date('Y-m-d')) ?>">
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Data Pemeriksaan Treadmill -->
        <div class="card border-primary mb-3">
            <div class="card-header bg-primary text-white py-2">
                <h6 class="m-0 font-weight-bold"><i class="fas fa-heartbeat mr-2"></i>Hasil Pemeriksaan Treadmill</h6>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-3">
                        <div class="form-group">
                            <label><i class="fas fa-hourglass-half text-primary mr-1"></i>Total Duration</label>
                            <input type="text" class="form-control form-control-sm" 
                                   name="total_duration" 
                                   value="<?= htmlspecialchars($data['total_duration'] ?? '') ?>" 
                                   placeholder="MM:SS">
                            <small class="text-muted">Format: Menit:Detik (contoh: 6:38)</small>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="form-group">
                            <label><i class="fas fa-chart-line text-primary mr-1"></i>METS</label>
                            <input type="text" class="form-control form-control-sm" 
                                   name="mets" 
                                   value="<?= htmlspecialchars($data['mets'] ?? '') ?>" 
                                   placeholder="Contoh: 7.0">
                            <small class="text-muted">Metabolic Equivalents (1-20)</small>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="form-group">
                            <label><i class="fas fa-heart text-primary mr-1"></i>HR Peak</label>
                            <input type="text" class="form-control form-control-sm" 
                                   name="hr_peak" 
                                   value="<?= htmlspecialchars($data['hr_peak'] ?? '') ?>" 
                                   placeholder="Contoh: 150">
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="form-group">
                            <label><i class="fas fa-ecg text-primary mr-1"></i>Duke Score</label>
                            <input type="text" class="form-control form-control-sm" 
                                   name="duke_score" 
                                   value="<?= htmlspecialchars($data['duke_score'] ?? '') ?>" 
                                   placeholder="Contoh: +5, 0, -10">
                        </div>
                    </div>
                </div>
                
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label><i class="fas fa-ecg text-primary mr-1"></i>Reference ECG</label>
                            <input type="text" class="form-control form-control-sm" 
                                   name="reference_ecg" 
                                   value="<?= htmlspecialchars($data['reference_ecg'] ?? '') ?>">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label><i class="fas fa-tachometer-alt text-primary mr-1"></i>Fitness Classification</label>
                            <input type="text" class="form-control form-control-sm" 
                                   name="fitness_classification" 
                                   value="<?= htmlspecialchars($data['fitness_classification'] ?? '') ?>">
                        </div>
                    </div>
                </div>
                
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label><i class="fas fa-chart-bar text-primary mr-1"></i>Functional Capacity</label>
                            <input type="text" class="form-control form-control-sm" 
                                   name="functional_capacity" 
                                   value="<?= htmlspecialchars($data['functional_capacity'] ?? '') ?>">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label><i class="fas fa-heartbeat text-primary mr-1"></i>HR Response</label>
                            <input type="text" class="form-control form-control-sm" 
                                   name="hr_response" 
                                   value="<?= htmlspecialchars($data['hr_response'] ?? '') ?>">
                        </div>
                    </div>
                </div>
                
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label><i class="fas fa-tachometer-alt text-primary mr-1"></i>BP Response</label>
                            <input type="text" class="form-control form-control-sm" 
                                   name="bp_response" 
                                   value="<?= htmlspecialchars($data['bp_response'] ?? '') ?>">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label><i class="fas fa-hourglass-end text-primary mr-1"></i>HR Recovery</label>
                            <input type="text" class="form-control form-control-sm" 
                                   name="hr_recovery" 
                                   value="<?= htmlspecialchars($data['hr_recovery'] ?? '') ?>">
                        </div>
                    </div>
                </div>
                
                <div class="row">
                    <div class="col-md-4">
                        <div class="form-group">
                            <label><i class="fas fa-bolt text-primary mr-1"></i>Chest Pain</label>
                            <select name="chest_pain" class="form-control form-control-sm">
                                <option value="none" <?= ($data['chest_pain'] ?? '') == 'none' ? 'selected' : '' ?>>None</option>
                                <option value="non-anginal" <?= ($data['chest_pain'] ?? '') == 'non-anginal' ? 'selected' : '' ?>>Non-anginal</option>
                                <option value="typical angina" <?= ($data['chest_pain'] ?? '') == 'typical angina' ? 'selected' : '' ?>>Typical angina</option>
                                <option value="atypical angina" <?= ($data['chest_pain'] ?? '') == 'atypical angina' ? 'selected' : '' ?>>Atypical angina</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label><i class="fas fa-waveform text-primary mr-1"></i>Arrhythmia</label>
                            <select name="arrhythmia" class="form-control form-control-sm">
                                <option value="none" <?= ($data['arrhythmia'] ?? '') == 'none' ? 'selected' : '' ?>>None</option>
                                <option value="PVC" <?= ($data['arrhythmia'] ?? '') == 'PVC' ? 'selected' : '' ?>>PVC</option>
                                <option value="PAC" <?= ($data['arrhythmia'] ?? '') == 'PAC' ? 'selected' : '' ?>>PAC</option>
                                <option value="AF" <?= ($data['arrhythmia'] ?? '') == 'AF' ? 'selected' : '' ?>>Atrial Fibrillation</option>
                                <option value="other" <?= ($data['arrhythmia'] ?? '') == 'other' ? 'selected' : '' ?>>Other</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label><i class="fas fa-chart-line text-primary mr-1"></i>ST Changes</label>
                            <select name="st_changes" class="form-control form-control-sm" id="st_changes_select">
                                <option value="none" <?= ($data['st_changes'] ?? '') == 'none' ? 'selected' : '' ?>>None</option>
                                <option value="depression" <?= ($data['st_changes'] ?? '') == 'depression' ? 'selected' : '' ?>>ST Depression</option>
                                <option value="elevation" <?= ($data['st_changes'] ?? '') == 'elevation' ? 'selected' : '' ?>>ST Elevation</option>
                            </select>
                        </div>
                    </div>
                </div>
                
                <div class="row" id="st_changes_desc_row" style="display: <?= (($data['st_changes'] ?? '') != 'none' && !empty($data['st_changes'])) ? 'flex' : 'none' ?>;">
                    <div class="col-md-12">
                        <div class="form-group">
                            <label><i class="fas fa-file-alt text-primary mr-1"></i>ST Changes Description</label>
                            <textarea class="form-control form-control-sm" 
                                      name="st_changes_description" 
                                      rows="2"
                                      placeholder="Jelaskan perubahan ST yang ditemukan..."><?= htmlspecialchars($data['st_changes_description'] ?? '') ?></textarea>
                        </div>
                    </div>
                </div>
                
                <div class="row mt-2">
                    <div class="col-md-12">
                        <div class="form-group">
                            <label><i class="fas fa-stethoscope text-primary mr-1"></i>Overall Impression</label>
                            <textarea class="form-control form-control-sm" 
                                      name="impression" 
                                      rows="3"
                                      placeholder="Masukkan kesan keseluruhan dari tes treadmill..."><?= htmlspecialchars($data['impression'] ?? '') ?></textarea>
                        </div>
                    </div>
                </div>
                
                <div class="row">
                    <div class="col-md-12">
                        <div class="form-group">
                            <label><i class="fas fa-clipboard-list text-primary mr-1"></i>Recommendation</label>
                            <textarea class="form-control form-control-sm" 
                                      name="recommendation" 
                                      rows="3"
                                      placeholder="Masukkan rekomendasi berdasarkan hasil tes..."><?= htmlspecialchars($data['recommendation'] ?? '') ?></textarea>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- PDF Hasil Treadmill -->
        <div class="card border-success mb-3">
            <div class="card-header bg-success text-white py-2">
                <h6 class="m-0 font-weight-bold"><i class="fas fa-file-pdf mr-2"></i>PDF output alat Treadmill</h6>
            </div>
            <div class="card-body">
                <?php if (!empty($data['file_pdf_form'])): ?>
                    <div class="alert alert-success py-2 mb-3">
                        <i class="fas fa-check-circle mr-2"></i>
                        <strong>PDF saat ini:</strong> <?= htmlspecialchars($data['file_pdf_form']) ?>
                        <div class="mt-2">
                            <a href="../uploads/treadmill_pdf/<?= urlencode($data['file_pdf_form']) ?>" 
                               target="_blank" 
                               class="btn btn-sm btn-outline-success">
                                <i class="fas fa-eye mr-1"></i>Lihat PDF
                            </a>
                        </div>
                    </div>
                    <div class="form-group mb-0">
                        <label><i class="fas fa-sync-alt text-success mr-1"></i>Ganti PDF (Opsional)</label>
                        <div class="custom-file">
                            <input type="file" class="custom-file-input" 
                                   id="edit_file_pdf_form" 
                                   name="file_pdf_form" 
                                   accept=".pdf">
                            <label class="custom-file-label" for="edit_file_pdf_form">
                                Pilih file PDF baru...
                            </label>
                        </div>
                        <small class="form-text text-muted">
                            Biarkan kosong jika tidak ingin mengubah PDF
                        </small>
                    </div>
                <?php else: ?>
                    <div class="alert alert-warning py-2 mb-3">
                        <i class="fas fa-exclamation-triangle mr-2"></i>
                        <strong>Belum ada file PDF!</strong> Silakan upload PDF output hasil alat treadmill.
                    </div>
                    <div class="form-group mb-0">
                        <label><i class="fas fa-upload text-success mr-1"></i>Upload PDF</label>
                        <div class="custom-file">
                            <input type="file" class="custom-file-input" 
                                   id="edit_file_pdf_form" 
                                   name="file_pdf_form" 
                                   accept=".pdf">
                            <label class="custom-file-label" for="edit_file_pdf_form">
                                Pilih file PDF...
                            </label>
                        </div>
                        <small class="form-text text-muted">
                            Format: PDF, maksimal 5MB.
                        </small>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        
        <div class="row mt-3">
            <div class="col-md-12 text-right">
                <button type="button" class="btn btn-sm btn-secondary" data-dismiss="modal">
                    <i class="fas fa-times mr-1"></i>Batal
                </button>
                <button type="submit" class="btn btn-sm btn-primary" id="btnSimpanEdit">
                    <i class="fas fa-save mr-1"></i>Simpan Perubahan
                </button>
            </div>
        </div>
    </form>
</div>

<style>
.card {
    border-radius: 8px;
    margin-bottom: 10px;
}
.card-header {
    border-radius: 8px 8px 0 0 !important;
    padding: 8px 15px;
}
.card-body {
    padding: 15px;
}
.form-group {
    margin-bottom: 8px;
}
.form-group label {
    margin-bottom: 3px;
    font-size: 12px;
    font-weight: 500;
}
.form-control-sm {
    font-size: 13px;
    padding: 4px 8px;
}
.custom-file-label.selected:after {
    content: "Selected";
}
</style>

<script>
$(document).ready(function() {
    console.log('Edit form loaded for ID: <?= $id ?>');
    
    // ST Changes handler
    $('#st_changes_select').change(function() {
        if ($(this).val() !== 'none') {
            $('#st_changes_desc_row').show();
        } else {
            $('#st_changes_desc_row').hide();
        }
    });
    
    // Custom file input untuk PDF
    $('#edit_file_pdf_form').on('change', function() {
        let fileName = $(this).val().split('\\').pop();
        if (fileName) {
            $(this).next('.custom-file-label').addClass("selected").html(fileName);
        }
        
        // Validasi file PDF
        if (this.files && this.files[0]) {
            var file = this.files[0];
            if (file.type !== 'application/pdf') {
                alert('Hanya file PDF yang diperbolehkan!');
                $(this).val('');
                $(this).next('.custom-file-label').addClass("selected").html('Pilih file PDF...');
                return;
            }
            if (file.size > 5 * 1024 * 1024) {
                alert('Ukuran file maksimal 5MB!');
                $(this).val('');
                $(this).next('.custom-file-label').addClass("selected").html('Pilih file PDF...');
                return;
            }
        }
    });
    
    // Submit handler - TANPA VALIDASI APAPUN
    $('#editFormTreadmil').submit(function(e) {
        $('#btnSimpanEdit').prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-1"></i>Menyimpan...');
        return true;
    });
});
</script>
