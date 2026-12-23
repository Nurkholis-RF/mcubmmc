<?php
// =============================================================================
// EDIT SPIROMETRI - MODAL CONTENT
// =============================================================================

// PERBAIKAN: Start session jika belum dimulai
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// PERBAIKAN: Cek login dengan lebih fleksibel
$akses_ditolak = true;
$pesan_error = '';

// Cek apakah user sudah login
if (isset($_SESSION['user']) && isset($_SESSION['role'])) {
    // Cek role
    if ($_SESSION['role'] === 'admin') {
        $akses_ditolak = false;
    } else {
        $pesan_error = 'Role tidak sesuai. Diharapkan: admin, Didapatkan: ' . $_SESSION['role'];
    }
} else {
    $pesan_error = 'Session user atau role tidak ditemukan.';
    // Debug struktur session
    $pesan_error .= '<br>Struktur $_SESSION: <pre>' . print_r($_SESSION, true) . '</pre>';
}

if ($akses_ditolak) {
    echo '<div class="alert alert-danger">';
    echo '<h5><i class="fas fa-exclamation-triangle mr-2"></i>Akses Ditolak!</h5>';
    echo '<p>' . $pesan_error . '</p>';
    echo '<hr>';
    echo '<p><strong>Debug Info:</strong></p>';
    echo '<ul class="small">';
    echo '<li>Session status: ' . (session_status() === PHP_SESSION_ACTIVE ? 'Active' : 'Inactive') . '</li>';
    echo '<li>Session ID: ' . session_id() . '</li>';
    echo '<li>$_SESSION[\'user\']: ' . (isset($_SESSION['user']) ? 'Ada' : 'Tidak ada') . '</li>';
    echo '<li>$_SESSION[\'role\']: ' . (isset($_SESSION['role']) ? $_SESSION['role'] : 'Tidak ada') . '</li>';
    echo '</ul>';
    echo '<p class="mt-2">Silakan <a href="../login.php" class="alert-link">login kembali</a>.</p>';
    echo '</div>';
    exit;
}

// PERBAIKAN: Ambil data user dari session
$admin_data = $_SESSION['user'] ?? [];
$admin_nama = is_array($admin_data) ? ($admin_data['nama'] ?? 'Administrator') : $admin_data;

// Include koneksi dengan path yang benar
$koneksi_path = __DIR__ . '/../conf/koneksi.php';
if (!file_exists($koneksi_path)) {
    echo '<div class="alert alert-danger">File koneksi tidak ditemukan di: ' . htmlspecialchars($koneksi_path) . '</div>';
    exit;
}

include $koneksi_path;

// Verifikasi koneksi
if (!isset($koneksi) || $koneksi->connect_error) {
    echo '<div class="alert alert-danger">Koneksi database gagal: ' . ($koneksi->connect_error ?? 'Tidak terdefinisi') . '</div>';
    exit;
}

// Verifikasi parameter
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id <= 0) {
    echo '<div class="alert alert-danger">
            <i class="fas fa-exclamation-triangle mr-2"></i>
            ID tidak valid! ID: ' . htmlspecialchars($_GET['id'] ?? 'tidak ada') . '
          </div>';
    exit;
}

// Ambil data spirometri dari database
try {
    $query = "
        SELECT s.*, 
               p.nm_pasien, 
               p.no_ktp, 
               p.jk,
               COALESCE(pr.nama_perusahaan, 'Mandiri') as perusahaan,
               rm.tanggal as tanggal_registrasi
        FROM spirometri s
        INNER JOIN pasien p ON s.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN registrasi_mcu rm ON s.registrasi_mcu_id = rm.id
        LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
        WHERE s.id = ?
    ";
    
    $stmt = $koneksi->prepare($query);
    if (!$stmt) {
        throw new Exception("Prepare failed: " . $koneksi->error);
    }
    
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        echo '<div class="alert alert-danger">
                <i class="fas fa-exclamation-triangle mr-2"></i>
                Data dengan ID ' . $id . ' tidak ditemukan!
              </div>';
        exit;
    }
    
    $data = $result->fetch_assoc();
    
} catch (Exception $e) {
    echo '<div class="alert alert-danger">
            <i class="fas fa-exclamation-circle mr-2"></i>
            Error: ' . htmlspecialchars($e->getMessage()) . '
          </div>';
    exit;
}
?>

<!-- PERBAIKAN: Tambahkan CSRF token untuk keamanan -->
<?php
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];
?>

<div class="container-fluid">
    <!-- PERBAIKAN: Gunakan relative path untuk action -->
    <form method="post" action="input_spirometri.php" id="editFormSpirometri" enctype="multipart/form-data">
        <!-- CSRF Token -->
        <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
        
        <!-- Hidden fields -->
        <input type="hidden" name="tab" value="hasil">
        <input type="hidden" name="submit_edit" value="1">
        <input type="hidden" name="edit_id" value="<?= $id ?>">
        <input type="hidden" name="existing_foto" value="<?= htmlspecialchars($data['foto_alat'] ?? '') ?>">
        <input type="hidden" name="registrasi_mcu_id" value="<?= htmlspecialchars($data['registrasi_mcu_id'] ?? 0) ?>">
        <input type="hidden" name="no_rkm_medis" value="<?= htmlspecialchars($data['no_rkm_medis'] ?? '') ?>">
        <input type="hidden" name="processed_image" id="processed_image" value="">
        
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
                            <label><i class="fas fa-calendar text-primary mr-1"></i>Tgl. Periksa <span class="text-danger">*</span></label>
                            <input type="date" class="form-control form-control-sm" 
                                   name="tanggal_periksa" 
                                   value="<?= htmlspecialchars($data['tanggal_periksa'] ?? date('Y-m-d')) ?>" 
                                   required>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Data Pemeriksaan -->
        <div class="card border-primary mb-3">
            <div class="card-header bg-primary text-white py-2">
                <h6 class="m-0 font-weight-bold"><i class="fas fa-stethoscope mr-2"></i>Hasil Pemeriksaan Spirometri</h6>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-4">
                        <div class="form-group">
                            <label><i class="fas fa-lungs text-primary mr-1"></i>FVC (%) <span class="text-danger">*</span></label>
                            <div class="input-group input-group-sm">
                                <input type="number" step="0.01" min="0" max="200"
                                       class="form-control" 
                                       name="fvc" 
                                       id="fvc_input"
                                       value="<?= number_format((float)($data['fvc'] ?? 0), 2, '.', '') ?>" 
                                       required>
                                <div class="input-group-append">
                                    <span class="input-group-text">%</span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label><i class="fas fa-wind text-primary mr-1"></i>FEV1 (%) <span class="text-danger">*</span></label>
                            <div class="input-group input-group-sm">
                                <input type="number" step="0.01" min="0" max="200"
                                       class="form-control" 
                                       name="fev1" 
                                       id="fev1_input"
                                       value="<?= number_format((float)($data['fev1'] ?? 0), 2, '.', '') ?>" 
                                       required>
                                <div class="input-group-append">
                                    <span class="input-group-text">%</span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label><i class="fas fa-percentage text-primary mr-1"></i>Ratio FEV1/FVC (%) <span class="text-danger">*</span></label>
                            <div class="input-group input-group-sm">
                                <input type="number" step="0.01" min="0" max="200"
                                       class="form-control" 
                                       name="ratio_fev1_fvc" 
                                       id="ratio_input"
                                       value="<?= number_format((float)($data['ratio_fev1_fvc'] ?? 0), 2, '.', '') ?>" 
                                       required>
                                <div class="input-group-append">
                                    <span class="input-group-text">%</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="row mt-2">
                    <div class="col-md-12">
                        <div class="form-group">
                            <label><i class="fas fa-sticky-note text-primary mr-1"></i>Kesan/Diagnosa</label>
                            <textarea class="form-control form-control-sm" 
                                      name="hasil_diagnosa" 
                                      id="hasil_diagnosa"
                                      rows="3"
                                      placeholder="Masukkan kesan atau diagnosa..."><?= htmlspecialchars($data['hasil_diagnosa'] ?? '') ?></textarea>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Foto Hasil Spirometri -->
        <div class="card border-warning mb-3">
            <div class="card-header bg-warning text-white py-2">
                <h6 class="m-0 font-weight-bold"><i class="fas fa-image mr-2"></i>Foto Hasil Spirometri</h6>
            </div>
            <div class="card-body">
                <!-- Gambar saat ini -->
                <?php if (!empty($data['foto_alat'])): ?>
                <div class="row mb-3">
                    <div class="col-md-12">
                        <div class="alert alert-info py-2 mb-2">
                            <i class="fas fa-info-circle mr-2"></i>
                            <strong>Gambar saat ini:</strong> <?= htmlspecialchars($data['foto_alat']) ?>
                        </div>
                    </div>
                    <div class="col-md-12 text-center">
                        <img src="../uploads/spirometri/<?= htmlspecialchars($data['foto_alat']) ?>" 
                             class="img-fluid rounded border" 
                             style="max-height: 150px; cursor: pointer;"
                             onclick="window.open(this.src, '_blank')"
                             onerror="this.onerror=null; this.src='../assets/img/no-image.png';">
                    </div>
                </div>
                <?php else: ?>
                <div class="alert alert-warning py-2">
                    <i class="fas fa-exclamation-triangle mr-2"></i>
                    Tidak ada gambar
                </div>
                <?php endif; ?>
                
                <!-- Upload gambar baru -->
                <div class="row">
                    <div class="col-md-12">
                        <div class="form-group">
                            <label><i class="fas fa-upload text-warning mr-1"></i>Ganti Gambar (Opsional)</label>
                            <div class="custom-file">
                                <input type="file" class="custom-file-input" 
                                       id="edit_foto_alat" 
                                       name="foto_alat" 
                                       accept="image/*">
                                <label class="custom-file-label" for="edit_foto_alat">
                                    Pilih file gambar baru...
                                </label>
                            </div>
                            <small class="form-text text-muted">
                                Biarkan kosong jika tidak ingin mengubah gambar
                            </small>
                        </div>
                    </div>
                </div>
                
                <!-- Preview gambar baru -->
                <div class="row mt-2" id="newImageSection" style="display: none;">
                    <div class="col-md-12">
                        <div class="border rounded p-2 bg-light text-center">
                            <img id="editImagePreview" src="#" alt="Preview" 
                                 class="img-fluid" style="max-height: 100px;">
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Tombol Submit -->
        <div class="row mt-3">
            <div class="col-md-12 text-right">
                <button type="button" class="btn btn-sm btn-secondary" data-dismiss="modal">
                    <i class="fas fa-times mr-1"></i>Batal
                </button>
                <button type="submit" class="btn btn-sm btn-primary">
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
.input-group-sm .form-control {
    font-size: 13px;
}
.input-group-sm .input-group-text {
    padding: 4px 8px;
    font-size: 13px;
}
</style>

<script>
$(document).ready(function() {
    console.log('Edit form loaded for ID: <?= $id ?>');
    
    // Custom file input
    $('#edit_foto_alat').on('change', function() {
        let fileName = $(this).val().split('\\').pop();
        $(this).next('.custom-file-label').addClass("selected").html(fileName);
        
        // Preview gambar
        if (this.files && this.files[0]) {
            var reader = new FileReader();
            reader.onload = function(e) {
                $('#editImagePreview').attr('src', e.target.result);
                $('#newImageSection').show();
            }
            reader.readAsDataURL(this.files[0]);
        }
    });
    
    // Validasi sederhana
    $('input[type="number"]').on('input', function() {
        var val = parseFloat($(this).val());
        if (val < 0) $(this).val(0);
        if (val > 200) $(this).val(200);
    });
    
    // Submit handler
    $('#editFormSpirometri').submit(function() {
        // Validasi sederhana
        var fvc = parseFloat($('#fvc_input').val()) || 0;
        var fev1 = parseFloat($('#fev1_input').val()) || 0;
        var ratio = parseFloat($('#ratio_input').val()) || 0;
        var tanggal = $('input[name="tanggal_periksa"]').val();
        
        if (!tanggal) {
            alert('Tanggal pemeriksaan harus diisi!');
            return false;
        }
        
        if (fvc <= 0 || fev1 <= 0 || ratio <= 0) {
            if (!confirm('Nilai FVC, FEV1, atau Ratio 0. Apakah Anda yakin?')) {
                return false;
            }
        }
        
        // Tampilkan loading
        if (typeof window.parent.$ !== 'undefined' && window.parent.$('#loadingOverlay').length) {
            window.parent.$('#loadingOverlay').show();
        }
        
        // Disable button
        $(this).find('button[type="submit"]').prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-1"></i>Menyimpan...');
        
        return true;
    });
});
</script>
