<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'dokter') {
    header("Location: ../login.php");
    exit;
}

include '../conf/koneksi.php';

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    die('<div class="alert alert-danger">ID tidak valid</div>');
}

 $id = (int)$_GET['id'];

try {
    // Query utama untuk mendapatkan data SRQ-29
    $stmt = $koneksi->prepare("SELECT s.*, p.nm_pasien, p.no_ktp, p.umur as umur_pasien, p.jk as jk_pasien,
                              r.tanggal as tanggal_registrasi,
                              IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan,
                              d.nama as nama_dokter, d.sip as sip_dokter
                              FROM srq29 s 
                              JOIN pasien p ON s.no_rkm_medis = p.no_rkm_medis
                              JOIN registrasi_mcu r ON s.registrasi_mcu_id = r.id
                              LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
                              LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
                              WHERE s.id = ?");
    
    if (!$stmt) {
        throw new Exception("Error preparing query: " . $koneksi->error);
    }
    
    $stmt->bind_param('i', $id);
    
    if (!$stmt->execute()) {
        throw new Exception("Error executing query: " . $stmt->error);
    }
    
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        die('<div class="alert alert-danger">Data tidak ditemukan</div>');
    }
    
    $srq = $result->fetch_assoc();
    
    $stmt->close();
    
} catch (Exception $e) {
    die('<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>');
}

function displayYesNoField($label, $value, $default = '-', $icon = null) {
    $iconHtml = $icon ? '<i class="fas fa-'.$icon.' mr-2"></i>' : '';
    if ($value === null || $value === '') {
        $displayValue = $default;
    } else {
        $isYes = ($value === 'Y');
        $badgeClass = $isYes ? 'badge-danger' : 'badge-success';
        $displayText = $isYes ? 'Ya' : 'Tidak';
        $displayValue = '<span class="badge '.$badgeClass.'">'.$displayText.'</span>';
    }
    return '
    <div class="info-item mb-3">
        <div class="info-label font-weight-bold text-gray-800">'.$iconHtml.$label.'</div>
        <div class="info-value">'.$displayValue.'</div>
    </div>';
}

function displayScoreBadge($score) {
    $score = intval($score);
    $interpretasi = $score >= 6 ? 'Risiko Tinggi' : ($score >= 3 ? 'Risiko Sedang' : 'Risiko Rendah');
    $badgeClass = $score >= 6 ? 'danger' : ($score >= 3 ? 'warning' : 'success');
    
    return '
    <div class="info-item mb-3">
        <div class="info-label font-weight-bold text-gray-800">
            <i class="fas fa-chart-bar mr-2"></i>Total Skor
        </div>
        <div class="info-value">
            <span class="badge badge-'.$badgeClass.' score-badge">'.$score.' / 29</span>
            <span class="badge badge-'.$badgeClass.' ml-2">'.$interpretasi.'</span>
        </div>
    </div>';
}

// Daftar pertanyaan SRQ-29
 $questions = [
    "Apakah Anda sering merasa sakit kepala?",
    "Apakah Anda kehilangan nafsu makan?",
    "Apakah tidur Anda tidak nyenyak?",
    "Apakah Anda mudah merasa takut?",
    "Apakah Anda merasa cemas, tegang atau khawatir?",
    "Apakah tangan Anda gemetar?",
    "Apakah Anda mengalami gangguan pencernaan?",
    "Apakah Anda merasa kesulitan berpikir jernih?",
    "Apakah Anda merasa tidak bahagia?",
    "Apakah Anda lebih sering menangis?",
    "Apakah Anda merasa sulit untuk menikmati aktivitas sehari-hari?",
    "Apakah Anda mengalami kesulitan untuk mengambil keputusan?",
    "Apakah aktivitas/tugas sehari-hari Anda terbengkalai?",
    "Apakah Anda merasa tidak mampu berperan dalam kehidupan ini?",
    "Apakah Anda kehilangan minat terhadap banyak hal?",
    "Apakah Anda merasa tidak berharga?",
    "Apakah Anda mempunyai pikiran untuk mengakhiri hidup anda?",
    "Apakah Anda merasa lelah sepanjang waktu?",
    "Apakah Anda merasa tidak enak perut?",
    "Apakah Anda mudah lelah?",
    "Apakah Anda minum alkohol lebih banyak dari biasanya atau apakah Anda menggunakan narkoba?",
    "Apakah Anda yakin bahwa seseorang mencoba mencelakai anda dengan cara tertentu?",
    "Apakah ada yang mengganggu atau hal yang tidak biasa dalam pikiran Anda?",
    "Apakah Anda pernah mendengar suara tanpa tahu sumbernya atau yang orang lain tidak dapat mendengar?",
    "Apakah Anda mengalami mimpi yang mengganggu tentang suatu bencana/musibah atau adakah saat-saat Anda seolah mengalami kembali bencana itu?",
    "Apakah Anda menghindari kegiatan, tempat, orang, atau pikiran yang mengingatkan Anda akan bencana tersebut?",
    "Apakah minat Anda terhadap teman dan kegiatan yang biasa Anda lakukan berkurang?",
    "Apakah Anda merasa sangat terganggu jika berada dalam situasi yang mengingatkan Anda akan bencana atau jika Anda berpikir tentang bencana itu?",
    "Apakah Anda kesulitan memahami atau mengekspresikan perasaan Anda?"
];
?>

<style>
.info-card {
    border-left: 4px solid #4e73df;
    border-radius: 0.35rem;
    box-shadow: 0 0.15rem 1.75rem 0 rgba(58, 59, 69, 0.15);
    margin-bottom: 20px;
}
.info-card .card-header {
    background-color: #f8f9fc;
    border-bottom: 1px solid #e3e6f0;
}
.info-item {
    padding: 0.5rem 1rem;
    border-bottom: 1px solid #f0f0f0;
}
.info-item:last-child {
    border-bottom: none;
}
.info-label {
    font-size: 0.85rem;
    color: #5a5c69;
}
.info-value {
    font-size: 1rem;
}
.section-title {
    color: #4e73df;
    font-weight: 600;
    font-size: 1.1rem;
}
.patient-header {
    background: linear-gradient(135deg, #4e73df 0%, #224abe 100%);
    color: white;
    border-radius: 0.35rem 0.35rem 0 0;
}
.badge {
    font-size: 0.85em;
    font-weight: 600;
    padding: 0.35em 0.65em;
}
.score-badge {
    font-size: 1.1rem;
    padding: 0.5em 0.8em;
}
.question-row {
    display: flex;
    align-items: center;
    padding: 8px 12px;
    border-bottom: 1px solid #e3e6f0;
}
.question-row:nth-child(even) {
    background-color: #f8f9fa;
}
.question-number {
    display: inline-block;
    width: 30px;
    height: 30px;
    background: #4e73df;
    color: white;
    border-radius: 50%;
    text-align: center;
    line-height: 30px;
    margin-right: 10px;
    font-size: 0.9rem;
    font-weight: 600;
}
.question-text {
    flex: 1;
    font-weight: 500;
    color: #2c3e50;
}
.question-answer {
    width: 80px;
    text-align: center;
}
.yes-badge {
    background-color: #dc3545;
}
.no-badge {
    background-color: #28a745;
}
</style>

<div class="container-fluid">
    <div class="card shadow mb-4">
        <div class="card-header patient-header py-3 d-flex justify-content-between align-items-center">
            <h4 class="m-0 font-weight-bold">
                <i class="fas fa-clipboard-list mr-2"></i>Detail Screening SRQ-29
            </h4>
            <div>
                <a href="cetak_srq29.php?registrasi_mcu_id=<?= $srq['registrasi_mcu_id'] ?>" target="_blank" class="btn btn-sm btn-light">
                    <i class="fas fa-print mr-1"></i> Cetak
                </a>
            </div>
        </div>
        <div class="card-body">
            <!-- Info Pasien -->
            <div class="row mb-4">
                <div class="col-md-6">
                    <div class="info-card card mb-4">
                        <div class="card-header py-3">
                            <h6 class="m-0 font-weight-bold section-title">
                                <i class="fas fa-user mr-2"></i>Informasi Pasien
                            </h6>
                        </div>
                        <div class="card-body">
                            <?= displayField('No. RM', $srq['no_rkm_medis'], '-', 'id-card') ?>
                            <?= displayField('Nama Pasien', $srq['nm_pasien'], '-', 'user') ?>
                            <?= displayField('No. KTP', $srq['no_ktp'], '-', 'credit-card') ?>
                            <?= displayField('Umur', $srq['umur_pasien'] . ' tahun', '-', 'birthday-cake') ?>
                            <?= displayField('Jenis Kelamin', $srq['jk_pasien'], '-', 'venus-mars') ?>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="info-card card mb-4">
                        <div class="card-header py-3">
                            <h6 class="m-0 font-weight-bold section-title">
                                <i class="fas fa-calendar-alt mr-2"></i>Informasi Screening
                            </h6>
                        </div>
                        <div class="card-body">
                            <?= displayField('Tanggal Registrasi', date('d-m-Y', strtotime($srq['tanggal_registrasi'])), '-', 'calendar-check') ?>
                            <?= displayField('Tanggal Screening', date('d-m-Y', strtotime($srq['tanggal_screening'])), '-', 'calendar-day') ?>
                            <?= displayField('Perusahaan', $srq['perusahaan'], '-', 'building') ?>
                            <?= displayField('Dokter Pemeriksa', $srq['nama_dokter'], '-', 'user-md') ?>
                            <?= displayField('SIP Dokter', $srq['sip_dokter'], '-', 'id-badge') ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Hasil Screening -->
            <div class="info-card card mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold section-title">
                        <i class="fas fa-chart-bar mr-2"></i>Hasil Screening
                    </h6>
                </div>
                <div class="card-body">
                    <?= displayScoreBadge($srq['total_score']) ?>
                    <?php if (!empty($srq['yes_list'])): ?>
                    <div class="info-item mb-3">
                        <div class="info-label font-weight-bold text-gray-800">
                            <i class="fas fa-list-ol mr-2"></i>Pertanyaan dengan Jawaban "Ya"
                        </div>
                        <div class="info-value">
                            <span class="badge badge-warning">No. <?= $srq['yes_list'] ?></span>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Detail Pertanyaan -->
            <div class="info-card card mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold section-title">
                        <i class="fas fa-question-circle mr-2"></i>Detail Jawaban Pertanyaan
                    </h6>
                </div>
                <div class="card-body p-0">
                    <?php foreach ($questions as $i => $question): ?>
                        <div class="question-row">
                            <span class="question-number"><?= $i+1 ?></span>
                            <div class="question-text"><?= htmlspecialchars($question) ?></div>
                            <div class="question-answer">
                                <?php 
                                $answer = $srq['q' . ($i+1)];
                                $badgeClass = ($answer === 'Y') ? 'yes-badge' : 'no-badge';
                                $answerText = ($answer === 'Y') ? 'Ya' : 'Tidak';
                                ?>
                                <span class="badge <?= $badgeClass ?>"><?= $answerText ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Keterangan -->
            <?php if (!empty($srq['keterangan'])): ?>
            <div class="info-card card mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold section-title">
                        <i class="fas fa-sticky-note mr-2"></i>Keterangan
                    </h6>
                </div>
                <div class="card-body">
                    <p><?= nl2br(htmlspecialchars($srq['keterangan'])) ?></p>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php
function displayField($label, $value, $default = '-', $icon = null) {
    $displayValue = (!empty($value) || $value === '0') ? htmlspecialchars($value) : $default;
    $iconHtml = $icon ? '<i class="fas fa-'.$icon.' mr-2"></i>' : '';
    return '
    <div class="info-item mb-3">
        <div class="info-label font-weight-bold text-gray-800">'.$iconHtml.$label.'</div>
        <div class="info-value text-dark">'.$displayValue.'</div>
    </div>';
}
?>
