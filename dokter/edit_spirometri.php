<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'dokter') {
    header("Location: ../login.php");
    exit;
}

include '../conf/koneksi.php';

if (isset($_GET['id'])) {
    $id = $_GET['id'];
    
    // Get the spirometri record
    $query = "SELECT s.*, p.nm_pasien 
              FROM spirometri s 
              JOIN pasien p ON s.no_rkm_medis = p.no_rkm_medis 
              WHERE s.id = ?";
    $stmt = $koneksi->prepare($query);
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    
    if ($row) {
        echo '
        <input type="hidden" name="edit_id" value="' . $row['id'] . '">
        <input type="hidden" name="existing_foto" value="' . htmlspecialchars($row['foto_alat']) . '">
        
        <div class="form-row">
            <div class="col-md-6 mb-3">
                <label>No. Rekam Medis</label>
                <input type="text" class="form-control" name="no_rkm_medis" value="' . htmlspecialchars($row['no_rkm_medis']) . '" readonly>
            </div>
            <div class="col-md-6 mb-3">
                <label>Nama Pasien</label>
                <input type="text" class="form-control" value="' . htmlspecialchars($row['nm_pasien']) . '" readonly>
            </div>
        </div>

        <div class="form-group">
            <label>Tanggal Pemeriksaan</label>
            <input type="date" name="tanggal_periksa" class="form-control" value="' . htmlspecialchars($row['tanggal_periksa']) . '" required>
        </div>

        <div class="row">
            <div class="col-md-4">
                <div class="form-group">
                    <label>FVC (Forced Vital Capacity)</label>
                    <div class="input-group">
                        <input type="number" step="0.01" name="fvc" class="form-control" 
                            value="' . htmlspecialchars($row['fvc']) . '" 
                            min="0" required>
                        <div class="input-group-append">
                            <span class="input-group-text">%</span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-group">
                    <label>FEV1 (Forced Expiratory Volume in 1 second)</label>
                    <div class="input-group">
                        <input type="number" step="0.01" name="fev1" class="form-control" 
                            value="' . htmlspecialchars($row['fev1']) . '" 
                            min="0" required>
                        <div class="input-group-append">
                            <span class="input-group-text">%</span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-group">
                    <label>Ratio FEV1/FVC</label>
                    <div class="input-group">
                        <input type="number" step="0.01" name="ratio_fev1_fvc" class="form-control" 
                            value="' . htmlspecialchars($row['ratio_fev1_fvc']) . '" 
                            min="0" required>
                        <div class="input-group-append">
                            <span class="input-group-text">%</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="form-group">
            <label>Foto Hasil Spirometri <small class="text-muted">(Opsional)</small></label>';
            
            if (!empty($row['foto_alat'])) {
                echo '<div class="mb-2">
                    <img src="../uploads/spirometri/' . htmlspecialchars($row['foto_alat']) . '" height="100" class="mr-2">
                    <span class="text-muted">' . htmlspecialchars($row['foto_alat']) . '</span>
                </div>';
            }
            
            echo '<div class="custom-file">
                <input type="file" class="custom-file-input" id="edit_foto_alat" name="foto_alat" accept="image/*">
                <label class="custom-file-label" for="edit_foto_alat">Pilih file baru (opsional)...</label>
            </div>
            <img id="edit_preview" class="preview-image" src="#" alt="Preview Gambar">
            <small class="form-text text-muted">Biarkan kosong jika tidak ingin mengubah foto</small>
        </div>

        <div class="form-group">
            <label>Kesan</label>
            <textarea name="hasil_diagnosa" class="form-control" rows="3">' . htmlspecialchars($row['hasil_diagnosa']) . '</textarea>
        </div>';
    } else {
        echo '<div class="alert alert-danger">Data tidak ditemukan</div>';
    }
} else {
    echo '<div class="alert alert-danger">ID tidak valid</div>';
}
?>
