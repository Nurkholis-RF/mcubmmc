<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'dokter') {
    header("Location: ../login.php");
    exit;
}

include '../conf/koneksi.php';

// Initialize variables
$row = [];
$dokter_list = [];

// Get list of doctors
try {
    $result = $koneksi->query("SELECT nik, nama FROM dokter ORDER BY nama");
    if ($result) {
        while ($dokter = $result->fetch_assoc()) {
            $dokter_list[] = $dokter;
        }
    }
} catch (Exception $e) {
    echo '<div class="alert alert-danger">Error fetching doctor data: ' . $e->getMessage() . '</div>';
}

if (isset($_GET['id'])) {
    $id = intval($_GET['id']);
    
    // Get the EKG record with doctor information
    $query = "SELECT e.*, p.nm_pasien, d.nik as dokter_nik, d.nama as dokter_nama
              FROM ekg e 
              JOIN pasien p ON e.no_rkm_medis = p.no_rkm_medis 
              LEFT JOIN dokter d ON e.dokter_pemeriksa = d.nik
              WHERE e.id = ?";
    $stmt = $koneksi->prepare($query);
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    
    if ($row) {
        echo '
        <input type="hidden" name="edit_id" value="' . $row['id'] . '">
        <input type="hidden" name="existing_foto" value="' . htmlspecialchars($row['foto_ekg']) . '">
        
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

        <div class="form-row">
            <div class="col-md-6 mb-3">
                <label>Tanggal Pemeriksaan</label>
                <input type="date" name="tanggal_periksa" class="form-control" value="' . htmlspecialchars($row['tanggal_periksa']) . '" required>
            </div>
            <div class="col-md-6 mb-3">
                <label>Dokter Pemeriksa</label>
                <select name="dokter_pemeriksa" class="form-control" required>
                    <option value="">-- Pilih Dokter --</option>';
                    
                    foreach ($dokter_list as $dokter) {
                        $selected = ($row['dokter_nik'] == $dokter['nik']) ? 'selected' : '';
                        echo '<option value="' . htmlspecialchars($dokter['nik']) . '" ' . $selected . '>' 
                             . htmlspecialchars($dokter['nama']) . '</option>';
                    }
                    
        echo '    </select>
            </div>
        </div>

        <div class="row">
            <div class="col-md-6">
                <div class="form-group">
                    <label>Heart Rhythm</label>
                    <input type="text" name="heart_rhythm" class="form-control" 
                        value="' . htmlspecialchars($row['heart_rhythm']) . '" 
                        placeholder="Masukkan heart rhythm" required>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-group">
                    <label>Heart Rate (HR)</label>
                    <div class="input-group">
                        <input type="number" name="hr" class="form-control" 
                            value="' . htmlspecialchars($row['hr']) . '" 
                            placeholder="Masukkan heart rate" required min="0" max="300">
                        <div class="input-group-append">
                            <span class="input-group-text">bpm</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-md-6">
                <div class="form-group">
                    <label>P Wave</label>
                    <input type="text" name="p_wave" class="form-control" 
                        value="' . htmlspecialchars($row['p_wave']) . '" 
                        placeholder="Masukkan P wave" required>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-group">
                    <label>PR Interval</label>
                    <input type="text" name="pr_interval" class="form-control" 
                        value="' . htmlspecialchars($row['pr_interval']) . '" 
                        placeholder="Masukkan PR interval (ms)" required>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-md-6">
                <div class="form-group">
                    <label>QRS Wave</label>
                    <input type="text" name="qrs_wave" class="form-control" 
                        value="' . htmlspecialchars($row['qrs_wave']) . '" 
                        placeholder="Masukkan QRS wave" required>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-group">
                    <label>Conclusion</label>
                    <textarea name="conclusion" class="form-control" 
                        placeholder="Masukkan conclusion" rows="3" required>' 
                        . htmlspecialchars($row['conclusion']) . '</textarea>
                </div>
            </div>
        </div>

        <div class="form-group">
            <label>Foto Hasil EKG</label>';
            
            if (!empty($row['foto_ekg'])) {
                echo '<div class="mb-2">
                    <img src="../uploads/ekg/' . htmlspecialchars($row['foto_ekg']) . '" height="100" class="mr-2 img-thumbnail">
                    <span class="text-muted d-block mt-1">' . htmlspecialchars($row['foto_ekg']) . '</span>
                    <div class="form-check mt-2">
                        <input class="form-check-input" type="checkbox" name="hapus_foto" id="hapus_foto" value="1">
                        <label class="form-check-label text-danger" for="hapus_foto">
                            Hapus foto saat ini
                        </label>
                    </div>
                </div>';
            }
            
            echo '<div class="custom-file">
                <input type="file" class="custom-file-input" id="edit_foto_ekg" name="foto_ekg" accept="image/*">
                <label class="custom-file-label" for="edit_foto_ekg">Pilih file baru (opsional)...</label>
            </div>
            <img id="edit_preview" class="preview-image mt-2 img-thumbnail" src="#" alt="Preview Gambar">
            <small class="form-text text-muted">Biarkan kosong jika tidak ingin mengubah foto. Format: JPG/PNG, maksimal 2MB</small>
        </div>';
    } else {
        echo '<div class="alert alert-danger">Data tidak ditemukan</div>';
    }
} else {
    echo '<div class="alert alert-danger">ID tidak valid</div>';
}
?>
