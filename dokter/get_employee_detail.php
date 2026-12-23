<?php
session_start();
require_once '../conf/koneksi.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'perusahaan') {
    die('Unauthorized access');
}

if (isset($_POST['no_rkm_medis']) && isset($_POST['company_id'])) {
    $no_rkm_medis = $_POST['no_rkm_medis'];
    $company_id = $_POST['company_id'];
    
    $query = "SELECT p.*, pr.nama_perusahaan,
                     TIMESTAMPDIFF(YEAR, p.tgl_lahir, CURDATE()) as usia
              FROM pasien p 
              LEFT JOIN perusahaan pr ON p.perusahaan_pasien = pr.kode_perusahaan 
              WHERE p.no_rkm_medis = ? AND p.perusahaan_pasien = ?";
    
    $stmt = $koneksi->prepare($query);
    $stmt->bind_param("ss", $no_rkm_medis, $company_id);
    
    if ($stmt->execute()) {
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $employee = $result->fetch_assoc();
            ?>
            
            <div class="p-4">
                <div class="row">
                    <div class="col-md-4 text-center">
                        <?php if (!empty($employee['foto_pasien']) && file_exists('../uploads/pasien/' . $employee['foto_pasien'])): ?>
                            <img src="../uploads/pasien/<?= htmlspecialchars($employee['foto_pasien']) ?>" 
                                 alt="Foto <?= htmlspecialchars($employee['nm_pasien']) ?>" 
                                 class="img-fluid rounded-circle mb-3" style="max-height: 200px;">
                        <?php else: ?>
                            <div class="bg-light rounded-circle d-flex align-items-center justify-content-center mx-auto mb-3" 
                                 style="width: 200px; height: 200px;">
                                <i class="fas fa-user fa-5x text-muted"></i>
                            </div>
                        <?php endif; ?>
                        <h4><?= htmlspecialchars($employee['nm_pasien']) ?></h4>
                        <p class="text-muted"><?= htmlspecialchars($employee['pekerjaan'] ?? '-') ?></p>
                    </div>
                    
                    <div class="col-md-8">
                        <div class="row">
                            <div class="col-md-6">
                                <h6 class="text-primary mb-3">Informasi Pribadi</h6>
                                <table class="table table-sm table-borderless">
                                    <tr>
                                        <td width="40%"><strong>No. RM</strong></td>
                                        <td><?= htmlspecialchars($employee['no_rkm_medis']) ?></td>
                                    </tr>
                                    <tr>
                                        <td><strong>No. KTP</strong></td>
                                        <td><?= htmlspecialchars($employee['no_ktp'] ?: '-') ?></td>
                                    </tr>
                                    <tr>
                                        <td><strong>Jenis Kelamin</strong></td>
                                        <td><?= $employee['jk'] === 'L' ? 'Laki-laki' : 'Perempuan' ?></td>
                                    </tr>
                                    <tr>
                                        <td><strong>Tanggal Lahir</strong></td>
                                        <td><?= $employee['tgl_lahir'] ? date('d F Y', strtotime($employee['tgl_lahir'])) : '-' ?></td>
                                    </tr>
                                    <tr>
                                        <td><strong>Usia</strong></td>
                                        <td><?= $employee['usia'] ?> tahun</td>
                                    </tr>
                                </table>
                            </div>
                            <div class="col-md-6">
                                <h6 class="text-primary mb-3">Informasi Medis</h6>
                                <table class="table table-sm table-borderless">
                                    <tr>
                                        <td width="40%"><strong>Gol. Darah</strong></td>
                                        <td><?= htmlspecialchars($employee['gol_darah'] ?? '-') ?></td>
                                    </tr>
                                    <tr>
                                        <td><strong>Status</strong></td>
                                        <td><?= htmlspecialchars($employee['stts_nikah'] ?? '-') ?></td>
                                    </tr>
                                    <tr>
                                        <td><strong>Agama</strong></td>
                                        <td><?= htmlspecialchars($employee['agama'] ?? '-') ?></td>
                                    </tr>
                                    <tr>
                                        <td><strong>Telepon</strong></td>
                                        <td><?= htmlspecialchars($employee['no_tlp'] ?? '-') ?></td>
                                    </tr>
                                    <tr>
                                        <td><strong>Email</strong></td>
                                        <td><?= htmlspecialchars($employee['email'] ?? '-') ?></td>
                                    </tr>
                                </table>
                            </div>
                        </div>
                        
                        <div class="row mt-3">
                            <div class="col-12">
                                <h6 class="text-primary mb-2">Alamat</h6>
                                <p class="mb-0"><?= htmlspecialchars($employee['alamat'] ?? '-') ?></p>
                            </div>
                        </div>
                        
                        <div class="row mt-3">
                            <div class="col-12">
                                <h6 class="text-primary mb-2">Informasi Perusahaan</h6>
                                <table class="table table-sm table-borderless">
                                    <tr>
                                        <td width="30%"><strong>Perusahaan</strong></td>
                                        <td><?= htmlspecialchars($employee['nama_perusahaan']) ?></td>
                                    </tr>
                                    <tr>
                                        <td><strong>Kode Perusahaan</strong></td>
                                        <td><?= htmlspecialchars($company_id) ?></td>
                                    </tr>
                                    <tr>
                                        <td><strong>Tanggal Daftar</strong></td>
                                        <td><?= $employee['tgl_daftar'] ? date('d F Y', strtotime($employee['tgl_daftar'])) : '-' ?></td>
                                    </tr>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <?php
        } else {
            echo '
            <div class="alert alert-danger text-center m-3">
                <i class="fas fa-exclamation-triangle fa-2x mb-3"></i>
                <h5>Data karyawan tidak ditemukan</h5>
                <p class="mb-0">Karyawan dengan nomor RM tersebut tidak ditemukan.</p>
            </div>';
        }
    } else {
        echo '
        <div class="alert alert-danger text-center m-3">
            <i class="fas fa-exclamation-triangle fa-2x mb-3"></i>
            <h5>Error Database</h5>
            <p class="mb-0">Gagal mengambil data dari database.</p>
        </div>';
    }
    
    $stmt->close();
} else {
    echo '
    <div class="alert alert-warning text-center m-3">
        <i class="fas fa-exclamation-circle fa-2x mb-3"></i>
        <h5>Parameter tidak valid</h5>
        <p class="mb-0">Data yang dikirim tidak lengkap.</p>
    </div>';
}
?>
