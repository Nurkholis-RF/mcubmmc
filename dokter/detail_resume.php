<?php
// detail_resume.php
// File ini menampilkan detail resume medis dalam modal tanpa tombol cetak.

include '../conf/koneksi.php';

// Ambil ID dari request AJAX
if (!isset($_GET['id']) || empty($_GET['id'])) {
    echo '<div class="alert alert-danger">Error: ID resume tidak ditemukan.</div>';
    exit;
}

 $resume_id = $_GET['id'];

// Ambil data resume medis beserta data pasien dan dokter
 $sql = "SELECT 
            rm.*, 
            p.nm_pasien, p.jk, p.umur, p.alamat,
            IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan,
            d.nama as nama_dokter, d.sip as sip_dokter
        FROM resume_medis rm
        JOIN pasien p ON rm.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN registrasi_mcu reg ON rm.registrasi_mcu_id = reg.id
        LEFT JOIN perusahaan pr ON reg.kode_perusahaan = pr.kode_perusahaan
        LEFT JOIN dokter d ON rm.dokter_nik = d.nik
        WHERE rm.id = ?";

 $stmt = $koneksi->prepare($sql);
 $stmt->bind_param("i", $resume_id);
 $stmt->execute();
 $result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo '<div class="alert alert-warning">Data resume medis tidak ditemukan.</div>';
    exit;
}

 $data = $result->fetch_assoc();
 $jenis_kelamin = ($data['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
 $gender_icon = ($data['jk'] == 'L') ? 'fa-mars' : 'fa-venus';
 $gender_color = ($data['jk'] == 'L') ? 'text-info' : 'text-danger';

// Tentukan warna badge kategori
 $kategori_color = 'badge-primary';
if (strtolower($data['kategori']) == 'normal') $kategori_color = 'badge-success';
elseif (strtolower($data['kategori']) == 'perlu perhatian') $kategori_color = 'badge-warning';
elseif (strtolower($data['kategori']) == 'perlu tindakan lanjut') $kategori_color = 'badge-danger';
?>

<style>
.modal-header {
    background: linear-gradient(135deg, #6a11cb 0%, #2575fc 100%);
    color: white;
    border-radius: 0.3rem 0.3rem 0 0;
    padding: 1rem 1.5rem;
}

.modal-body {
    padding: 1.5rem;
    background-color: #f8f9fa;
}

.info-card {
    background: white;
    border-radius: 10px;
    box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
    padding: 1.5rem;
    margin-bottom: 1.5rem;
    transition: transform 0.3s ease, box-shadow 0.3s ease;
}

.info-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 10px 20px rgba(0, 0, 0, 0.1);
}

.info-card h5 {
    color: #495057;
    font-weight: 600;
    margin-bottom: 1rem;
    padding-bottom: 0.5rem;
    border-bottom: 2px solid #e9ecef;
}

.info-item {
    margin-bottom: 0.75rem;
    display: flex;
    align-items: flex-start;
}

.info-label {
    font-weight: 500;
    color: #6c757d;
    width: 35%;
    display: flex;
    align-items: center;
}

.info-value {
    color: #212529;
    width: 65%;
}

.result-card {
    background: white;
    border-radius: 10px;
    box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
    padding: 1.5rem;
    margin-bottom: 1rem;
}

.result-label {
    font-weight: 600;
    color: #495057;
    margin-bottom: 0.75rem;
    display: flex;
    align-items: center;
}

.result-content {
    background-color: #f8f9fa;
    border-left: 4px solid #6a11cb;
    padding: 1rem;
    border-radius: 0 5px 5px 0;
    white-space: pre-wrap;
    line-height: 1.6;
}

.badge {
    font-size: 0.9rem;
    padding: 0.4rem 0.8rem;
}

.fa-icon {
    width: 20px;
    margin-right: 8px;
    color: #6a11cb;
}
</style>

<div class="modal-header">
    <h4 class="modal-title">
        <i class="fas fa-file-medical-alt me-2"></i> Detail Resume Medis
    </h4>
    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
</div>

<div class="modal-body">
    <div class="row">
        <div class="col-md-6">
            <div class="info-card">
                <h5><i class="fas fa-user-injured me-2"></i> Informasi Pasien</h5>
                
                <div class="info-item">
                    <div class="info-label">
                        <i class="fas fa-user fa-icon"></i> Nama
                    </div>
                    <div class="info-value"><?= htmlspecialchars($data['nm_pasien']) ?></div>
                </div>
                
                <div class="info-item">
                    <div class="info-label">
                        <i class="fas fa-id-card fa-icon"></i> No. RM
                    </div>
                    <div class="info-value"><?= htmlspecialchars($data['no_rkm_medis']) ?></div>
                </div>
                
                <div class="info-item">
                    <div class="info-label">
                        <i class="fas fa-venus-mars fa-icon"></i> Jenis Kelamin
                    </div>
                    <div class="info-value">
                        <i class="fas <?= $gender_icon ?> <?= $gender_color ?> me-1"></i> <?= $jenis_kelamin ?>
                    </div>
                </div>
                
                <div class="info-item">
                    <div class="info-label">
                        <i class="fas fa-birthday-cake fa-icon"></i> Umur
                    </div>
                    <div class="info-value"><?= htmlspecialchars($data['umur']) ?> Tahun</div>
                </div>
                
                <div class="info-item">
                    <div class="info-label">
                        <i class="fas fa-map-marker-alt fa-icon"></i> Alamat
                    </div>
                    <div class="info-value"><?= htmlspecialchars($data['alamat']) ?></div>
                </div>
                
                <div class="info-item">
                    <div class="info-label">
                        <i class="fas fa-building fa-icon"></i> Perusahaan
                    </div>
                    <div class="info-value"><?= htmlspecialchars($data['perusahaan']) ?></div>
                </div>
            </div>
        </div>
        
        <div class="col-md-6">
            <div class="info-card">
                <h5><i class="fas fa-clipboard-list me-2"></i> Informasi Resume</h5>
                
                <div class="info-item">
                    <div class="info-label">
                        <i class="fas fa-calendar-alt fa-icon"></i> Tanggal Dibuat
                    </div>
                    <div class="info-value"><?= date('d F Y, H:i', strtotime($data['created_at'])) ?></div>
                </div>
                
                <div class="info-item">
                    <div class="info-label">
                        <i class="fas fa-tag fa-icon"></i> Kategori
                    </div>
                    <div class="info-value">
                        <span class="badge <?= $kategori_color ?>"><?= htmlspecialchars($data['kategori']) ?></span>
                    </div>
                </div>
                
                <div class="info-item">
                    <div class="info-label">
                        <i class="fas fa-user-md fa-icon"></i> Dokter Pemeriksa
                    </div>
                    <div class="info-value"><?= htmlspecialchars($data['nama_dokter']) ?></div>
                </div>
                
                <div class="info-item">
                    <div class="info-label">
                        <i class="fas fa-certificate fa-icon"></i> No. SIP
                    </div>
                    <div class="info-value"><?= htmlspecialchars($data['sip_dokter']) ?></div>
                </div>
            </div>
        </div>
    </div>
    
    <div class="row mt-3">
        <div class="col-12">
            <div class="result-card">
                <div class="result-label">
                    <i class="fas fa-file-medical me-2"></i> Kesimpulan
                </div>
                <div class="result-content"><?= nl2br(htmlspecialchars($data['kesimpulan'])) ?></div>
            </div>
            
            <div class="result-card">
                <div class="result-label">
                    <i class="fas fa-notes-medical me-2"></i> Anjuran
                </div>
                <div class="result-content"><?= nl2br(htmlspecialchars($data['anjuran'])) ?></div>
            </div>
        </div>
    </div>
</div>
