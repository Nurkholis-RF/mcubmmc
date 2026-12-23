<?php
session_start();
require_once '../conf/koneksi.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'perusahaan') {
    die('Unauthorized access');
}

if (isset($_POST['no_rkm_medis']) && isset($_POST['company_id'])) {
    $no_rkm_medis = $_POST['no_rkm_medis'];
    $company_id = $_POST['company_id'];
    
    $query = "SELECT * FROM pasien WHERE no_rkm_medis = ? AND perusahaan_pasien = ?";
    $stmt = $koneksi->prepare($query);
    $stmt->bind_param("ss", $no_rkm_medis, $company_id);
    
    if ($stmt->execute()) {
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $employee = $result->fetch_assoc();
            
            // Format tanggal untuk input date
            $tgl_lahir = $employee['tgl_lahir'] ? date('Y-m-d', strtotime($employee['tgl_lahir'])) : '';
            ?>
            
            <form id="editEmployeeForm" onsubmit="return submitEditForm(this)" enctype="multipart/form-data">
                <input type="hidden" name="no_rkm_medis" value="<?= htmlspecialchars($employee['no_rkm_medis']) ?>">
                <input type="hidden" name="company_id" value="<?= htmlspecialchars($company_id) ?>">
                
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="nm_pasien">Nama Lengkap *</label>
                            <input type="text" class="form-control" id="nm_pasien" name="nm_pasien" 
                                   value="<?= htmlspecialchars($employee['nm_pasien']) ?>" required>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="no_ktp">No. KTP</label>
                            <input type="text" class="form-control" id="no_ktp" name="no_ktp" 
                                   value="<?= htmlspecialchars($employee['no_ktp'] ?? '') ?>">
                        </div>
                    </div>
                </div>
                
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="jk">Jenis Kelamin *</label>
                            <select class="form-control" id="jk" name="jk" required>
                                <option value="L" <?= $employee['jk'] === 'L' ? 'selected' : '' ?>>Laki-laki</option>
                                <option value="P" <?= $employee['jk'] === 'P' ? 'selected' : '' ?>>Perempuan</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="tgl_lahir">Tanggal Lahir</label>
                            <input type="date" class="form-control" id="tgl_lahir" name="tgl_lahir" 
                                   value="<?= $tgl_lahir ?>">
                        </div>
                    </div>
                </div>
                
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="pekerjaan">Pekerjaan</label>
                            <input type="text" class="form-control" id="pekerjaan" name="pekerjaan" 
                                   value="<?= htmlspecialchars($employee['pekerjaan'] ?? '') ?>">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="gol_darah">Golongan Darah</label>
                            <select class="form-control" id="gol_darah" name="gol_darah">
                                <option value="">- Pilih -</option>
                                <option value="A" <?= $employee['gol_darah'] === 'A' ? 'selected' : '' ?>>A</option>
                                <option value="B" <?= $employee['gol_darah'] === 'B' ? 'selected' : '' ?>>B</option>
                                <option value="AB" <?= $employee['gol_darah'] === 'AB' ? 'selected' : '' ?>>AB</option>
                                <option value="O" <?= $employee['gol_darah'] === 'O' ? 'selected' : '' ?>>O</option>
                            </select>
                        </div>
                    </div>
                </div>
                
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="stts_nikah">Status Pernikahan</label>
                            <select class="form-control" id="stts_nikah" name="stts_nikah">
                                <option value="">- Pilih -</option>
                                <option value="BELUM MENIKAH" <?= $employee['stts_nikah'] === 'BELUM MENIKAH' ? 'selected' : '' ?>>Belum Menikah</option>
                                <option value="MENIKAH" <?= $employee['stts_nikah'] === 'MENIKAH' ? 'selected' : '' ?>>Menikah</option>
                                <option value="CERAI" <?= $employee['stts_nikah'] === 'CERAI' ? 'selected' : '' ?>>Cerai</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="agama">Agama</label>
                            <select class="form-control" id="agama" name="agama">
                                <option value="">- Pilih -</option>
                                <option value="ISLAM" <?= $employee['agama'] === 'ISLAM' ? 'selected' : '' ?>>Islam</option>
                                <option value="KRISTEN" <?= $employee['agama'] === 'KRISTEN' ? 'selected' : '' ?>>Kristen</option>
                                <option value="KATOLIK" <?= $employee['agama'] === 'KATOLIK' ? 'selected' : '' ?>>Katolik</option>
                                <option value="HINDU" <?= $employee['agama'] === 'HINDU' ? 'selected' : '' ?>>Hindu</option>
                                <option value="BUDDHA" <?= $employee['agama'] === 'BUDDHA' ? 'selected' : '' ?>>Buddha</option>
                                <option value="KONGHUCU" <?= $employee['agama'] === 'KONGHUCU' ? 'selected' : '' ?>>Konghucu</option>
                            </select>
                        </div>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="alamat">Alamat</label>
                    <textarea class="form-control" id="alamat" name="alamat" rows="3"><?= htmlspecialchars($employee['alamat'] ?? '') ?></textarea>
                </div>
                
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="no_tlp">No. Telepon</label>
                            <input type="tel" class="form-control" id="no_tlp" name="no_tlp" 
                                   value="<?= htmlspecialchars($employee['no_tlp'] ?? '') ?>">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="email">Email</label>
                            <input type="email" class="form-control" id="email" name="email" 
                                   value="<?= htmlspecialchars($employee['email'] ?? '') ?>">
                        </div>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="foto_pasien">Foto Profil</label>
                    <input type="file" class="form-control-file" id="foto_pasien" name="foto_pasien" accept="image/*">
                    <small class="form-text text-muted">Format: JPG, PNG, GIF. Maksimal 2MB.</small>
                    
                    <?php if (!empty($employee['foto_pasien']) && file_exists('../uploads/pasien/' . $employee['foto_pasien'])): ?>
                        <div class="mt-2">
                            <img src="../uploads/pasien/<?= htmlspecialchars($employee['foto_pasien']) ?>" 
                                 alt="Foto saat ini" class="img-thumbnail" style="max-height: 100px;">
                            <small class="form-text text-muted">Foto saat ini</small>
                        </div>
                    <?php endif; ?>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-warning">
                        <i class="fas fa-save"></i> Simpan Perubahan
                    </button>
                </div>
            </form>

            <?php
        } else {
            echo '
            <div class="alert alert-danger text-center">
                <i class="fas fa-exclamation-triangle fa-2x mb-3"></i>
                <h5>Data tidak ditemukan</h5>
                <p class="mb-0">Karyawan tidak ditemukan atau tidak memiliki akses.</p>
            </div>';
        }
    } else {
        echo '
        <div class="alert alert-danger text-center">
            <i class="fas fa-exclamation-triangle fa-2x mb-3"></i>
            <h5>Error Database</h5>
            <p class="mb-0">Gagal mengambil data dari database.</p>
        </div>';
    }
    
    $stmt->close();
} else {
    echo '
    <div class="alert alert-warning text-center">
        <i class="fas fa-exclamation-circle fa-2x mb-3"></i>
        <h5>Parameter tidak valid</h5>
        <p class="mb-0">Data yang dikirim tidak lengkap.</p>
    </div>';
}
?>
