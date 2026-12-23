<?php
// detail_resume.php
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

?>

<div class="container-fluid">
    <div class="row">
        <div class="col-md-6">
            <h5 class="font-weight-bold">Informasi Pasien</h5>
            <table class="table table-sm table-borderless">
                <tr>
                    <td width="30%">Nama Lengkap</td>
                    <td width="5%">:</td>
                    <td><?= htmlspecialchars($data['nm_pasien']) ?></td>
                </tr>
                <tr>
                    <td>No. Rekam Medis</td>
                    <td>:</td>
                    <td><?= htmlspecialchars($data['no_rkm_medis']) ?></td>
                </tr>
                <tr>
                    <td>Jenis Kelamin</td>
                    <td>:</td>
                    <td><?= $jenis_kelamin ?></td>
                </tr>
                <tr>
                    <td>Umur</td>
                    <td>:</td>
                    <td><?= htmlspecialchars($data['umur']) ?> Tahun</td>
                </tr>
                <tr>
                    <td>Alamat</td>
                    <td>:</td>
                    <td><?= htmlspecialchars($data['alamat']) ?></td>
                </tr>
                <tr>
                    <td>Perusahaan</td>
                    <td>:</td>
                    <td><?= htmlspecialchars($data['perusahaan']) ?></td>
                </tr>
            </table>
        </div>
        <div class="col-md-6">
            <h5 class="font-weight-bold">Informasi Resume</h5>
            <table class="table table-sm table-borderless">
                <tr>
                    <td width="30%">Tanggal Dibuat</td>
                    <td width="5%">:</td>
                    <td><?= date('d F Y, H:i', strtotime($data['created_at'])) ?></td>
                </tr>
                <tr>
                    <td>Kategori</td>
                    <td>:</td>
                    <td><span class="badge badge-primary"><?= htmlspecialchars($data['kategori']) ?></span></td>
                </tr>
                <tr>
                    <td>Dokter Pemeriksa</td>
                    <td>:</td>
                    <td><?= htmlspecialchars($data['nama_dokter']) ?></td>
                </tr>
                <tr>
                    <td>No. SIP</td>
                    <td>:</td>
                    <td><?= htmlspecialchars($data['sip_dokter']) ?></td>
                </tr>
            </table>
        </div>
    </div>
    <hr>
    <div class="row">
        <div class="col-12">
            <h5 class="font-weight-bold">Hasil Pemeriksaan</h5>
            <div class="form-group">
                <label class="font-weight-bold">Kesimpulan</label>
                <p class="form-control-plaintext" style="white-space: pre-wrap;"><?= nl2br(htmlspecialchars($data['kesimpulan'])) ?></p>
            </div>
            <div class="form-group">
                <label class="font-weight-bold">Anjuran</label>
                <p class="form-control-plaintext" style="white-space: pre-wrap;"><?= nl2br(htmlspecialchars($data['anjuran'])) ?></p>
            </div>
        </div>
    </div>
</div>
