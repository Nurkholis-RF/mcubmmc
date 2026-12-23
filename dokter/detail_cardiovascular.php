<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'dokter') {
    exit('Akses ditolak');
}

include '../conf/koneksi.php';

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    exit('<div class="alert alert-danger">ID tidak valid</div>');
}

$id = (int)$_GET['id'];

try {
    $query = $koneksi->prepare("
        SELECT c.*, p.nm_pasien, p.no_ktp, p.umur as umur_pasien, p.jk as jk_pasien,
               IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan,
               d.nama as nama_dokter, d.sip as sip_dokter
        FROM cardiovascular_scores c
        JOIN pasien p ON c.no_rkm_medis = p.no_rkm_medis
        JOIN registrasi_mcu rm ON c.registrasi_mcu_id = rm.id
        LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
        LEFT JOIN dokter d ON c.dokter_pemeriksa = d.nik
        WHERE c.id = ?
    ");
    $query->bind_param("i", $id);
    $query->execute();
    $result = $query->get_result();
    $data = $result->fetch_assoc();

    if (!$data) {
        throw new Exception("Data tidak ditemukan");
    }

    // Function to get JCS parameter descriptions
    function getJCSGenderDesc($value) {
        return $value == 0 ? "Perempuan (0)" : "Laki-laki (1)";
    }

    function getJCSUmurDesc($value) {
        $ranges = [
            '-4' => '25-34 (-4)',
            '-3' => '35-39 (-3)',
            '-2' => '40-44 (-2)',
            '0' => '45-49 (0)',
            '1' => '50-54 (1)',
            '2' => '55-60 (2)',
            '3' => '60-64 (3)'
        ];
        return $ranges[$value] ?? 'Tidak diketahui';
    }

    function getJCSTekananDarahDesc($value) {
        $ranges = [
            '0' => '&lt;130/84 (0)',
            '1' => '130-139/85-89 (1)',
            '2' => '140-159/90-99 (2)',
            '3' => '170-179/100-109 (3)',
            '4' => '≥180/ ≥110 (4)'
        ];
        return $ranges[$value] ?? 'Tidak diketahui';
    }

    function getJCSIMTDesc($value) {
        $ranges = [
            '0' => '13.79 - 25.99 (0)',
            '1' => '26 - 29.99 (1)',
            '2' => '30 - 35.58 (2)'
        ];
        return $ranges[$value] ?? 'Tidak diketahui';
    }

    function getJCSMerokokDesc($value) {
        $options = [
            '0' => 'Tidak pernah (0)',
            '3' => 'Mantan perokok (3)',
            '4' => 'Perokok (4)'
        ];
        return $options[$value] ?? 'Tidak diketahui';
    }

    function getJCSDMDesc($value) {
        return $value == 0 ? "Tidak (0)" : "Ya (2)";
    }

    function getJCSAktivitasDesc($value) {
        $options = [
            '2' => 'Tidak ada (2)',
            '1' => 'Rendah (1x/minggu) (1)',
            '0' => 'Sedang (2x/minggu) (0)',
            '-3' => 'Berat (3x/minggu) (-3)'
        ];
        return $options[$value] ?? 'Tidak diketahui';
    }

    // Function to get FRS parameter descriptions
    function getFRSUmurDesc($value) {
        $ranges = [
            '-1' => 'Laki &lt;35 (-1)',
            '0' => 'Laki 35-39 (0)',
            '1' => 'Laki 40-44 (1)',
            '2' => 'Laki 45-49 (2)',
            '3' => 'Laki 50-54 (3)',
            '4' => 'Laki 55-60 (4)',
            '5' => 'Laki 60-64 (5)',
            '6' => 'Laki 65-69 (6)',
            '7' => 'Laki 70-74 (7)',
            '-9' => 'Wanita &lt;35 (-9)',
            '-4' => 'Wanita 35-39 (-4)',
            '0' => 'Wanita 40-44 (0)',
            '3' => 'Wanita 45-49 (3)',
            '6' => 'Wanita 50-54 (6)',
            '7' => 'Wanita 55-60 (7)',
            '8' => 'Wanita 60-64 (8)',
            '8' => 'Wanita 65-69 (8)',
            '8' => 'Wanita 70-74 (8)'
        ];
        return $ranges[$value] ?? 'Tidak diketahui';
    }

    function getFRSKolesterolDesc($value) {
        $ranges = [
            '-3' => '&lt;160 (-3)',
            '0' => '160-199 (0)',
            '1' => '200-239 (1)',
            '2' => '240-279 (2)',
            '3' => '≥280 (3)'
        ];
        return $ranges[$value] ?? 'Tidak diketahui';
    }

    function getFRSHDLDesc($value) {
        $ranges = [
            '-2' => '≥60 (-2)',
            '0' => '50-59 (0)',
            '1' => '45-49 (1)',
            '2' => '35-44 (2)',
            '5' => '&lt;35 (5)'
        ];
        return $ranges[$value] ?? 'Tidak diketahui';
    }

    function getFRSTDDesc($value) {
        $ranges = [
            '0' => '&lt;120 (0)',
            '0' => '120-129 (0)',
            '1' => '130-139 (1)',
            '2' => '140-159 (2)',
            '3' => '≥160 (3)'
        ];
        return $ranges[$value] ?? 'Tidak diketahui';
    }

    function getFRSDMDesc($value) {
        $options = [
            '0' => 'Tidak (0)',
            '2' => 'Ya (2 laki-laki)',
            '4' => 'Ya (4 wanita)'
        ];
        return $options[$value] ?? 'Tidak diketahui';
    }

    function getFRSSmokingDesc($value) {
        return $value == 0 ? "Tidak (0)" : "Ya (2)";
    }

} catch (Exception $e) {
    echo '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
    exit;
}
?>

<div class="container-fluid">
    <!-- Informasi Pasien -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card border-left-primary shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                                Informasi Pasien
                            </div>
                            <div class="row mt-3">
                                <div class="col-md-3">
                                    <strong>No. RM:</strong><br>
                                    <?= htmlspecialchars($data['no_rkm_medis']) ?>
                                </div>
                                <div class="col-md-4">
                                    <strong>Nama Pasien:</strong><br>
                                    <?= htmlspecialchars($data['nm_pasien']) ?>
                                </div>
                                <div class="col-md-2">
                                    <strong>Umur:</strong><br>
                                    <?= htmlspecialchars($data['umur'] ?? $data['umur_pasien']) ?> tahun
                                </div>
                                <div class="col-md-3">
                                    <strong>Jenis Kelamin:</strong><br>
                                    <?= htmlspecialchars($data['jenis_kelamin'] ?? $data['jk_pasien']) ?>
                                </div>
                            </div>
                            <div class="row mt-2">
                                <div class="col-md-4">
                                    <strong>Perusahaan:</strong><br>
                                    <?= htmlspecialchars($data['perusahaan']) ?>
                                </div>
                                <div class="col-md-4">
                                    <strong>Tanggal Pemeriksaan:</strong><br>
                                    <?= date('d-m-Y', strtotime($data['tanggal_pemeriksaan'])) ?>
                                </div>
                                <div class="col-md-4">
                                    <strong>Dokter Pemeriksa:</strong><br>
                                    <?= htmlspecialchars($data['nama_dokter'] ?? '-') ?>
                                    <?php if (!empty($data['sip_dokter'])): ?>
                                        (<?= htmlspecialchars($data['sip_dokter']) ?>)
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Hasil Skoring -->
    <div class="row mb-4">
        <div class="col-md-6">
            <div class="card border-left-success shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-success text-uppercase mb-1">
                                JAKARTA CARDIOVASCULAR SCORE (JCS)
                            </div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800 mt-2">
                                Total Skor: <?= $data['total_jcs'] ?>
                            </div>
                            <div class="mt-2">
                                <span class="badge badge-<?= $data['total_jcs'] >= 5 ? 'danger' : ($data['total_jcs'] >= 2 ? 'warning' : 'success') ?>">
                                    <?= htmlspecialchars($data['kategori_jcs']) ?>
                                </span>
                            </div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-heartbeat fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card border-left-info shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-info text-uppercase mb-1">
                                FRAMINGHAM RISK SCORE (FRS)
                            </div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800 mt-2">
                                Total Skor: <?= $data['total_frs'] ?>
                            </div>
                            <div class="mt-2">
                                <span class="badge badge-<?= $data['total_frs'] >= 20 ? 'danger' : ($data['total_frs'] >= 10 ? 'warning' : 'success') ?>">
                                    <?= htmlspecialchars($data['kategori_frs']) ?>
                                </span>
                            </div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-chart-line fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Detail Parameter JCS -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">
                        <i class="fas fa-list mr-1"></i> Detail Parameter JCS
                    </h6>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered">
                            <thead>
                                <tr>
                                    <th>Parameter</th>
                                    <th>Nilai</th>
                                    <th>Skor</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td>Jenis Kelamin</td>
                                    <td><?= getJCSGenderDesc($data['jcs_gender']) ?></td>
                                    <td class="text-center"><?= $data['jcs_gender'] ?></td>
                                </tr>
                                <tr>
                                    <td>Umur</td>
                                    <td><?= getJCSUmurDesc($data['jcs_umur']) ?></td>
                                    <td class="text-center"><?= $data['jcs_umur'] ?></td>
                                </tr>
                                <tr>
                                    <td>Tekanan Darah</td>
                                    <td><?= getJCSTekananDarahDesc($data['jcs_tekanan_darah']) ?></td>
                                    <td class="text-center"><?= $data['jcs_tekanan_darah'] ?></td>
                                </tr>
                                <tr>
                                    <td>Indeks Massa Tubuh</td>
                                    <td><?= getJCSIMTDesc($data['jcs_imt']) ?></td>
                                    <td class="text-center"><?= $data['jcs_imt'] ?></td>
                                </tr>
                                <tr>
                                    <td>Kebiasaan Merokok</td>
                                    <td><?= getJCSMerokokDesc($data['jcs_merokok']) ?></td>
                                    <td class="text-center"><?= $data['jcs_merokok'] ?></td>
                                </tr>
                                <tr>
                                    <td>Diabetes Mellitus</td>
                                    <td><?= getJCSDMDesc($data['jcs_dm']) ?></td>
                                    <td class="text-center"><?= $data['jcs_dm'] ?></td>
                                </tr>
                                <tr>
                                    <td>Aktivitas Fisik Mingguan</td>
                                    <td><?= getJCSAktivitasDesc($data['jcs_aktivitas']) ?></td>
                                    <td class="text-center"><?= $data['jcs_aktivitas'] ?></td>
                                </tr>
                                <tr class="table-success">
                                    <td><strong>TOTAL SKOR JCS</strong></td>
                                    <td colspan="2" class="text-center"><strong><?= $data['total_jcs'] ?></strong></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Detail Parameter FRS -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">
                        <i class="fas fa-list mr-1"></i> Detail Parameter FRS
                    </h6>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered">
                            <thead>
                                <tr>
                                    <th>Parameter</th>
                                    <th>Nilai</th>
                                    <th>Skor</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td>Umur</td>
                                    <td><?= getFRSUmurDesc($data['frs_umur']) ?></td>
                                    <td class="text-center"><?= $data['frs_umur'] ?></td>
                                </tr>
                                <tr>
                                    <td>Kolesterol Total (mg/dl)</td>
                                    <td><?= getFRSKolesterolDesc($data['frs_kolesterol']) ?></td>
                                    <td class="text-center"><?= $data['frs_kolesterol'] ?></td>
                                </tr>
                                <tr>
                                    <td>HDL-Chol (mg/dl)</td>
                                    <td><?= getFRSHDLDesc($data['frs_hdl']) ?></td>
                                    <td class="text-center"><?= $data['frs_hdl'] ?></td>
                                </tr>
                                <tr>
                                    <td>Tekanan Darah Sistolik</td>
                                    <td><?= getFRSTDDesc($data['frs_td']) ?></td>
                                    <td class="text-center"><?= $data['frs_td'] ?></td>
                                </tr>
                                <tr>
                                    <td>Diabetes Mellitus</td>
                                    <td><?= getFRSDMDesc($data['frs_dm']) ?></td>
                                    <td class="text-center"><?= $data['frs_dm'] ?></td>
                                </tr>
                                <tr>
                                    <td>Merokok</td>
                                    <td><?= getFRSSmokingDesc($data['frs_smoking']) ?></td>
                                    <td class="text-center"><?= $data['frs_smoking'] ?></td>
                                </tr>
                                <tr class="table-success">
                                    <td><strong>TOTAL SKOR FRS</strong></td>
                                    <td colspan="2" class="text-center"><strong><?= $data['total_frs'] ?></strong></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Keterangan -->
    <?php if (!empty($data['keterangan'])): ?>
    <div class="row">
        <div class="col-12">
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">
                        <i class="fas fa-sticky-note mr-1"></i> Keterangan / Kesimpulan
                    </h6>
                </div>
                <div class="card-body">
                    <div class="form-group">
                        <textarea class="form-control" rows="4" readonly><?= htmlspecialchars($data['keterangan']) ?></textarea>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>
