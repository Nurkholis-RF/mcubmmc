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
        SELECT s.*, p.nm_pasien, p.no_ktp, p.umur as umur_pasien, p.jk as jk_pasien,
               IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan,
               d.nama as nama_dokter, d.sip as sip_dokter
        FROM srq20 s
        JOIN pasien p ON s.no_rkm_medis = p.no_rkm_medis
        JOIN registrasi_mcu rm ON s.registrasi_mcu_id = rm.id
        LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
        LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
        WHERE s.id = ?
    ");
    $query->bind_param("i", $id);
    $query->execute();
    $result = $query->get_result();
    $data = $result->fetch_assoc();

    if (!$data) {
        throw new Exception("Data tidak ditemukan");
    }

    // Daftar pertanyaan SRQ-20
    $questions = [
        "Apakah Anda sering merasa sakit kepala?",
        "Apakah Anda nafsu makannya jelek?",
        "Apakah tidur Anda tidak nyenyak?",
        "Apakah Anda mudah merasa takut?",
        "Apakah Anda merasa cemas, tegang, atau khawatir?",
        "Apakah tangan Anda gemetar?",
        "Apakah Anda mengalami gangguan pencernaan?",
        "Apakah Anda merasa sulit untuk berpikir jernih?",
        "Apakah Anda merasa tidak bahagia?",
        "Apakah Anda lebih sering menangis daripada biasanya?",
        "Apakah Anda merasa sulit menikmati kegiatan sehari-hari Anda?",
        "Apakah Anda mengalami kesulitan dalam mengambil keputusan?",
        "Apakah pekerjaan sehari-hari Anda sering terbengkalai?",
        "Apakah Anda merasa tidak mampu memainkan peran yang berguna dalam hidup Anda?",
        "Apakah Anda kehilangan minat terhadap berbagai hal?",
        "Apakah Anda merasa tidak berharga?",
        "Apakah Anda pernah berpikir untuk mengakhiri hidup Anda?",
        "Apakah Anda merasa lelah sepanjang waktu?",
        "Apakah Anda merasa tidak nyaman pada perut Anda?",
        "Apakah Anda mudah lelah?"
    ];

    // Hitung skor dan interpretasi
    $score = $data['total_score'] ?? 0;
    $interpretasi = $score >= 6 ? 'Risiko Tinggi' : ($score >= 3 ? 'Risiko Sedang' : 'Risiko Rendah');
    $badge_class = $score >= 6 ? 'danger' : ($score >= 3 ? 'warning' : 'success');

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
                                    <strong>Tanggal Screening:</strong><br>
                                    <?= date('d-m-Y', strtotime($data['tanggal_screening'])) ?>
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

    <!-- Hasil Screening -->
    <div class="row mb-4">
        <div class="col-md-6">
            <div class="card border-left-success shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-success text-uppercase mb-1">
                                Total Skor SRQ-20
                            </div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800 mt-2">
                                <?= $score ?> / 20
                            </div>
                            <div class="mt-2">
                                <span class="badge badge-<?= $badge_class ?>">
                                    <?= $interpretasi ?>
                                </span>
                            </div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-chart-bar fa-2x text-gray-300"></i>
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
                                Interpretasi Skor
                            </div>
                            <div class="mt-2">
                                <small class="text-muted">
                                    <strong>Risiko Rendah:</strong> 0-2 poin<br>
                                    <strong>Risiko Sedang:</strong> 3-5 poin<br>
                                    <strong>Risiko Tinggi:</strong> ≥6 poin
                                </small>
                            </div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-info-circle fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Detail Jawaban Pertanyaan -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">
                        <i class="fas fa-list mr-1"></i> Detail Jawaban SRQ-20
                    </h6>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered">
                            <thead>
                                <tr>
                                    <th width="5%">No</th>
                                    <th width="65%">Pertanyaan</th>
                                    <th width="15%">Jawaban</th>
                                    <th width="15%">Skor</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php for ($i = 1; $i <= 20; $i++): 
                                    $answer = $data["q$i"] ?? 'T';
                                    $answer_text = $answer === 'Y' ? 'Ya' : 'Tidak';
                                    $answer_class = $answer === 'Y' ? 'text-success font-weight-bold' : 'text-muted';
                                    $score_value = $answer === 'Y' ? 1 : 0;
                                    $score_class = $score_value === 1 ? 'table-success' : '';
                                ?>
                                <tr class="<?= $score_class ?>">
                                    <td class="text-center"><?= $i ?></td>
                                    <td><?= htmlspecialchars($questions[$i-1]) ?></td>
                                    <td class="text-center <?= $answer_class ?>"><?= $answer_text ?></td>
                                    <td class="text-center"><?= $score_value ?></td>
                                </tr>
                                <?php endfor; ?>
                                <tr class="table-primary font-weight-bold">
                                    <td colspan="3" class="text-right">TOTAL SKOR</td>
                                    <td class="text-center"><?= $score ?></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Pertanyaan yang Dijawab "Ya" -->
    <?php 
    $yes_questions = [];
    for ($i = 1; $i <= 20; $i++) {
        if ($data["q$i"] === 'Y') {
            $yes_questions[] = $i;
        }
    }
    
    if (!empty($yes_questions)): ?>
    <div class="row mb-4">
        <div class="col-12">
            <div class="card border-left-warning shadow">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-warning">
                        <i class="fas fa-exclamation-triangle mr-1"></i> Pertanyaan dengan Jawaban "Ya"
                    </h6>
                </div>
                <div class="card-body">
                    <div class="row">
                        <?php foreach ($yes_questions as $q_num): ?>
                        <div class="col-md-6 mb-2">
                            <span class="badge badge-danger mr-2">SRQ<?= $q_num ?></span>
                            <?= htmlspecialchars($questions[$q_num-1]) ?>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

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
