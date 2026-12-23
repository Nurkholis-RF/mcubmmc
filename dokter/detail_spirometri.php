<?php
include '../conf/koneksi.php';

if (isset($_GET['id'])) {
    $id = $_GET['id'];
    
    // Get spirometri data with patient information
    $stmt = $koneksi->prepare("SELECT s.*, p.nm_pasien, p.no_ktp, 
                              IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
                              FROM spirometri s 
                              JOIN pasien p ON s.no_rkm_medis = p.no_rkm_medis 
                              JOIN registrasi_mcu rm ON s.registrasi_mcu_id = rm.id
                              LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
                              WHERE s.id = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $spirometri = $result->fetch_assoc();
    
    if ($spirometri) {
        echo '
        <div class="row">
            <div class="col-md-6">
                <div class="form-group">
                    <label class="font-weight-bold">No. Rekam Medis</label>
                    <p>' . htmlspecialchars($spirometri['no_rkm_medis']) . '</p>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-group">
                    <label class="font-weight-bold">Nama Pasien</label>
                    <p>' . htmlspecialchars($spirometri['nm_pasien']) . '</p>
                </div>
            </div>
        </div>
        
        <div class="row">
            <div class="col-md-6">
                <div class="form-group">
                    <label class="font-weight-bold">No. KTP</label>
                    <p>' . htmlspecialchars($spirometri['no_ktp']) . '</p>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-group">
                    <label class="font-weight-bold">Perusahaan</label>
                    <p>' . htmlspecialchars($spirometri['perusahaan']) . '</p>
                </div>
            </div>
        </div>
        
        <div class="row">
            <div class="col-md-6">
                <div class="form-group">
                    <label class="font-weight-bold">Tanggal Pemeriksaan</label>
                    <p>' . date('d-m-Y', strtotime($spirometri['tanggal_periksa'])) . '</p>
                </div>
            </div>
        </div>
        
        <div class="row">
            <div class="col-md-4">
                <div class="form-group">
                    <label class="font-weight-bold">FVC (Forced Vital Capacity)</label>
                    <p>' . htmlspecialchars($spirometri['fvc']) . ' %</p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-group">
                    <label class="font-weight-bold">FEV1 (Forced Expiratory Volume in 1 second)</label>
                    <p>' . htmlspecialchars($spirometri['fev1']) . ' %</p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-group">
                    <label class="font-weight-bold">Ratio FEV1/FVC</label>
                    <p>' . htmlspecialchars($spirometri['ratio_fev1_fvc']) . ' %</p>
                </div>
            </div>
        </div>
        
        <div class="row">
            <div class="col-md-12">
                <div class="form-group">
                    <label class="font-weight-bold">Kesan</label>
                    <p>' . (!empty($spirometri['hasil_diagnosa']) ? htmlspecialchars($spirometri['hasil_diagnosa']) : '-') . '</p>
                </div>
            </div>
        </div>';
        
        if (!empty($spirometri['foto_alat'])) {
            echo '
            <div class="form-group">
                <label class="font-weight-bold">Foto Hasil Spirometri</label>
                <div class="text-center">
                    <img src="../uploads/spirometri/' . htmlspecialchars($spirometri['foto_alat']) . '" class="img-fluid" style="max-height: 400px;">
                </div>
            </div>';
        }
    } else {
        echo '<div class="alert alert-danger">Data spirometri tidak ditemukan</div>';
    }
} else {
    echo '<div class="alert alert-danger">ID tidak valid</div>';
}
?>
