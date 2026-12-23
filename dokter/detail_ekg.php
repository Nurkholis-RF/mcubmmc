<?php
include '../conf/koneksi.php';

if (isset($_GET['id'])) {
    $id = $_GET['id'];
    
    // Get EKG data with doctor information
    $stmt = $koneksi->prepare("SELECT e.*, p.nm_pasien, p.no_ktp, d.nama as nama_dokter,
                              IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
                              FROM ekg e 
                              JOIN pasien p ON e.no_rkm_medis = p.no_rkm_medis 
                              JOIN registrasi_mcu rm ON e.registrasi_mcu_id = rm.id
                              LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
                              LEFT JOIN dokter d ON e.dokter_pemeriksa = d.nik 
                              WHERE e.id = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $ekg = $result->fetch_assoc();
    
    if ($ekg) {
        echo '
        <div class="row">
            <div class="col-md-6">
                <div class="form-group">
                    <label class="font-weight-bold">No. Rekam Medis</label>
                    <p>' . htmlspecialchars($ekg['no_rkm_medis']) . '</p>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-group">
                    <label class="font-weight-bold">Nama Pasien</label>
                    <p>' . htmlspecialchars($ekg['nm_pasien']) . '</p>
                </div>
            </div>
        </div>
        
        <div class="row">
            <div class="col-md-6">
                <div class="form-group">
                    <label class="font-weight-bold">No. KTP</label>
                    <p>' . htmlspecialchars($ekg['no_ktp']) . '</p>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-group">
                    <label class="font-weight-bold">Perusahaan</label>
                    <p>' . htmlspecialchars($ekg['perusahaan']) . '</p>
                </div>
            </div>
        </div>
        
        <div class="row">
            <div class="col-md-6">
                <div class="form-group">
                    <label class="font-weight-bold">Tanggal Pemeriksaan</label>
                    <p>' . date('d-m-Y', strtotime($ekg['tanggal_periksa'])) . '</p>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-group">
                    <label class="font-weight-bold">Dokter Pemeriksa</label>
                    <p>' . htmlspecialchars($ekg['nama_dokter'] ?? '-') . '</p>
                </div>
            </div>
        </div>
        
        <div class="row">
            <div class="col-md-6">
                <div class="form-group">
                    <label class="font-weight-bold">Heart Rhythm</label>
                    <p>' . htmlspecialchars($ekg['heart_rhythm']) . '</p>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-group">
                    <label class="font-weight-bold">Heart Rate (HR)</label>
                    <p>' . htmlspecialchars($ekg['hr']) . ' bpm</p>
                </div>
            </div>
        </div>
        
        <div class="row">
            <div class="col-md-6">
                <div class="form-group">
                    <label class="font-weight-bold">P Wave</label>
                    <p>' . htmlspecialchars($ekg['p_wave']) . '</p>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-group">
                    <label class="font-weight-bold">PR Interval</label>
                    <p>' . htmlspecialchars($ekg['pr_interval']) . '</p>
                </div>
            </div>
        </div>
        
        <div class="row">
            <div class="col-md-6">
                <div class="form-group">
                    <label class="font-weight-bold">QRS Wave</label>
                    <p>' . htmlspecialchars($ekg['qrs_wave']) . '</p>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-group">
                    <label class="font-weight-bold">Conclusion</label>
                    <p>' . htmlspecialchars($ekg['conclusion']) . '</p>
                </div>
            </div>
        </div>';
        
        if (!empty($ekg['foto_ekg'])) {
            echo '
            <div class="form-group">
                <label class="font-weight-bold">Foto Hasil EKG</label>
                <div class="text-center">
                    <img src="../uploads/ekg/' . htmlspecialchars($ekg['foto_ekg']) . '" class="img-fluid" style="max-height: 400px;">
                </div>
            </div>';
        }
    } else {
        echo '<div class="alert alert-danger">Data tidak ditemukan</div>';
    }
} else {
    echo '<div class="alert alert-danger">ID tidak valid</div>';
}
?>
