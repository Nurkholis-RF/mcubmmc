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

    // Get list of doctors
    $dokter_list = [];
    $result_dokter = $koneksi->query("SELECT nik, nama, sip FROM dokter ORDER BY nama");
    if ($result_dokter) {
        while ($row = $result_dokter->fetch_assoc()) {
            $dokter_list[] = $row;
        }
    }

} catch (Exception $e) {
    echo '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
    exit;
}
?>

<div class="container-fluid">
    <input type="hidden" name="edit_id" value="<?= $data['id'] ?>">
    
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
                                    <div class="form-group">
                                        <label><strong>No. RM:</strong></label>
                                        <input type="text" class="form-control" value="<?= htmlspecialchars($data['no_rkm_medis']) ?>" readonly>
                                        <input type="hidden" name="no_rkm_medis" value="<?= htmlspecialchars($data['no_rkm_medis']) ?>">
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label><strong>Nama Pasien:</strong></label>
                                        <input type="text" class="form-control" name="nama_pasien" value="<?= htmlspecialchars($data['nm_pasien']) ?>" readonly>
                                    </div>
                                </div>
                                <div class="col-md-2">
                                    <div class="form-group">
                                        <label><strong>Umur:</strong></label>
                                        <input type="number" class="form-control" name="umur" value="<?= htmlspecialchars($data['umur'] ?? $data['umur_pasien']) ?>" required>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label><strong>Jenis Kelamin:</strong></label>
                                        <select name="jenis_kelamin" class="form-control" required>
                                            <option value="Laki-laki" <?= ($data['jenis_kelamin'] == 'Laki-laki') ? 'selected' : '' ?>>Laki-laki</option>
                                            <option value="Perempuan" <?= ($data['jenis_kelamin'] == 'Perempuan') ? 'selected' : '' ?>>Perempuan</option>
                                            <option value="Lainnya" <?= ($data['jenis_kelamin'] == 'Lainnya') ? 'selected' : '' ?>>Lainnya</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label><strong>Perusahaan:</strong></label>
                                        <input type="text" class="form-control" value="<?= htmlspecialchars($data['perusahaan']) ?>" readonly>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label><strong>Tanggal Screening:</strong></label>
                                        <input type="date" name="tanggal_screening" class="form-control" value="<?= date('Y-m-d', strtotime($data['tanggal_screening'])) ?>" required>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label><strong>Dokter Pemeriksa:</strong></label>
                                        <select name="dokter_pemeriksa" class="form-control" required>
                                            <option value="">-- Pilih Dokter --</option>
                                            <?php foreach ($dokter_list as $dokter): ?>
                                            <option value="<?= htmlspecialchars($dokter['nik']) ?>" 
                                                <?= ($data['dokter_pemeriksa'] == $dokter['nik']) ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($dokter['nama']) ?> (<?= htmlspecialchars($dokter['sip']) ?>)
                                            </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Form Pertanyaan SRQ-20 -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">
                        <i class="fas fa-clipboard-list mr-1"></i> Form Screening SRQ-20
                    </h6>
                </div>
                <div class="card-body">
                    <div class="alert alert-info">
                        <h6><i class="fas fa-info-circle mr-2"></i>Petunjuk Pengisian</h6>
                        <p class="mb-0">Jawablah setiap pertanyaan dengan memilih <strong>Ya</strong> atau <strong>Tidak</strong> berdasarkan kondisi Pasien dalam 30 hari terakhir.</p>
                    </div>

                    <div class="questions-container">
                        <?php foreach ($questions as $i => $question): 
                            $q_num = $i + 1;
                            $current_answer = $data["q$q_num"] ?? 'T';
                        ?>
                            <div class="question-container">
                                <div class="question-group">
                                    <div class="question-text">
                                        <strong>SRQ<?= $q_num ?></strong> — <?= htmlspecialchars($question) ?>
                                    </div>
                                    <div class="d-flex align-items-center">
                                        <div class="radio-group">
                                            <label>
                                                <input type="radio" name="q<?= $q_num ?>" value="Y" required 
                                                       onchange="updateQuestionScore(<?= $q_num ?>, this.value)"
                                                       <?= $current_answer === 'Y' ? 'checked' : '' ?>> Ya
                                            </label>
                                            <label>
                                                <input type="radio" name="q<?= $q_num ?>" value="T" required 
                                                       onchange="updateQuestionScore(<?= $q_num ?>, this.value)"
                                                       <?= $current_answer === 'T' ? 'checked' : '' ?>> Tidak
                                            </label>
                                        </div>
                                        <div class="question-score <?= $current_answer === 'Y' ? 'active' : '' ?>" id="edit_score-<?= $q_num ?>">
                                            <?= $current_answer === 'Y' ? '1' : '0' ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- Display Total Score -->
                    <div class="score-display">
                        Total Skor: <span id="edit_totalScore"><?= $data['total_score'] ?? 0 ?></span> / 20
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Keterangan -->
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
                        <textarea name="keterangan" class="form-control" rows="4" placeholder="Masukkan keterangan atau kesimpulan dari hasil screening SRQ-20..."><?= htmlspecialchars($data['keterangan']) ?></textarea>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Fungsi untuk memperbarui skor per pertanyaan di modal edit
function updateQuestionScore(questionNumber, value) {
    const scoreElement = document.getElementById(`edit_score-${questionNumber}`);
    if (value === 'Y') {
        scoreElement.textContent = '1';
        scoreElement.classList.add('active');
    } else {
        scoreElement.textContent = '0';
        scoreElement.classList.remove('active');
    }
    calculateEditScore();
}

// Fungsi untuk menghitung skor otomatis di modal edit
function calculateEditScore() {
    let totalScore = 0;
    
    // Hitung semua jawaban "Ya"
    for (let i = 1; i <= 20; i++) {
        const selectedValue = document.querySelector(`input[name="q${i}"]:checked`);
        if (selectedValue && selectedValue.value === 'Y') {
            totalScore++;
        }
    }
    
    // Update tampilan skor
    document.getElementById('edit_totalScore').textContent = totalScore;
}

// Attach event listeners untuk perhitungan otomatis
$(document).ready(function() {
    // Hitung skor awal
    calculateEditScore();
});
</script>

<style>
.question-group {
    background-color: #f8f9fa;
    border-radius: 5px;
    padding: 15px;
    margin-bottom: 15px;
    border-left: 4px solid #007bff;
    display: flex;
    justify-content: space-between;
    align-items: center;
}
.question-text {
    font-weight: 500;
    color: #2c3e50;
    flex: 1;
}
.radio-group {
    display: flex;
    gap: 20px;
    margin-right: 15px;
}
.radio-group label {
    font-weight: normal;
    cursor: pointer;
}
.question-score {
    background-color: #007bff;
    color: white;
    border-radius: 50%;
    width: 30px;
    height: 30px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: bold;
    margin-left: 10px;
}
.question-score.active {
    background-color: #28a745;
}
.question-container {
    margin-bottom: 15px;
}
.score-display {
    font-size: 1.2rem;
    font-weight: bold;
    color: #007bff;
    padding: 10px;
    background-color: #f8f9fa;
    border-radius: 5px;
    text-align: center;
    margin-top: 10px;
}
</style>
