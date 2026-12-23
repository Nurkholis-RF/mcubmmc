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
                              d.nik as dokter_nik, d.nama as nama_dokter, d.sip as sip_dokter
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

// Get list of doctors for dropdown - PERBAIKAN: Pastikan ada data dokter
 $dokter_list = [];
try {
    $result = $koneksi->query("SELECT nik, nama, sip FROM dokter WHERE nik IS NOT NULL AND nik != '' ORDER BY nama");
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $dokter_list[] = $row;
        }
    } else {
        // Jika tidak ada dokter, tambahkan dokter default atau tampilkan error
        die('<div class="alert alert-danger">Tidak ada data dokter yang tersedia. Silahkan tambahkan dokter terlebih dahulu.</div>');
    }
} catch (Exception $e) {
    die('<div class="alert alert-danger">Error fetching doctor data: ' . $e->getMessage() . '</div>');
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
.radio-options {
    display: flex;
    gap: 15px;
    align-items: center;
    margin-right: 15px;
}
.radio-option {
    display: flex;
    flex-direction: column;
    align-items: center;
}
.radio-option input[type="radio"] {
    margin: 0;
}
.radio-option label {
    margin: 0;
    font-size: 0.85rem;
    color: #6c757d;
    cursor: pointer;
}
.question-score {
    background-color: #4e73df;
    color: white;
    border-radius: 50%;
    width: 30px;
    height: 30px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: bold;
}
.question-score.active {
    background-color: #28a745;
}
.score-display {
    font-size: 1.2rem;
    font-weight: bold;
    color: #4e73df;
    padding: 15px;
    background: rgba(78, 115, 223, 0.1);
    border-radius: 8px;
    text-align: center;
}
</style>

<div class="container-fluid">
    <div class="card shadow mb-4">
        <div class="card-header patient-header py-3">
            <h4 class="m-0 font-weight-bold">
                <i class="fas fa-edit mr-2"></i>Edit Screening SRQ-29
            </h4>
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
                            <div class="info-item mb-3">
                                <div class="info-label font-weight-bold text-gray-800">
                                    <i class="fas fa-id-card mr-2"></i>No. RM
                                </div>
                                <div class="info-value text-dark"><?= htmlspecialchars($srq['no_rkm_medis']) ?></div>
                            </div>
                            <div class="info-item mb-3">
                                <div class="info-label font-weight-bold text-gray-800">
                                    <i class="fas fa-user mr-2"></i>Nama Pasien
                                </div>
                                <div class="info-value text-dark"><?= htmlspecialchars($srq['nm_pasien']) ?></div>
                            </div>
                            <div class="info-item mb-3">
                                <div class="info-label font-weight-bold text-gray-800">
                                    <i class="fas fa-venus-mars mr-2"></i>Jenis Kelamin
                                </div>
                                <div class="info-value text-dark"><?= htmlspecialchars($srq['jk_pasien']) ?></div>
                            </div>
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
                            <!-- PERBAIKAN: Input tanggal_screening harus berada di dalam form utama -->
                            <div class="form-group mb-3">
                                <label>Tanggal Screening <span class="text-danger">*</span></label>
                                <input type="date" name="tanggal_screening" id="tanggal_screening" 
                                       class="form-control" 
                                       value="<?= htmlspecialchars(date('Y-m-d', strtotime($srq['tanggal_screening']))) ?>" 
                                       required>
                            </div>
                            <div class="form-group mb-3">
                                <label>Dokter Pemeriksa <span class="text-danger">*</span></label>
                                <select name="dokter_pemeriksa" id="dokter_pemeriksa" class="form-control" required>
                                    <option value="">-- Pilih Dokter --</option>
                                    <?php foreach ($dokter_list as $dokter): ?>
                                        <?php 
                                        // PERBAIKAN: Pastikan kita bandingkan dengan nilai yang benar
                                        $selected = '';
                                        // Cek apakah dokter_nik ada, jika tidak gunakan dokter_pemeriksa langsung
                                        $current_dokter = !empty($srq['dokter_nik']) ? $srq['dokter_nik'] : $srq['dokter_pemeriksa'];
                                        if ($dokter['nik'] == $current_dokter) {
                                            $selected = 'selected';
                                        }
                                        ?>
                                        <option value="<?= htmlspecialchars($dokter['nik']) ?>" <?= $selected ?>>
                                            <?= htmlspecialchars($dokter['nama']) ?> (<?= htmlspecialchars($dokter['sip']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <small class="form-text text-muted">Pastikan dokter yang dipilih ada dalam sistem</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Form Pertanyaan -->
            <form method="post" id="editSrqForm" action="../dokter/srq_29.php">
                <!-- PERBAIKAN: Tambah action untuk submit ke file utama -->
                <input type="hidden" name="edit_id" value="<?= $id ?>">
                <input type="hidden" name="no_rkm_medis" value="<?= htmlspecialchars($srq['no_rkm_medis']) ?>">
                
                <!-- PERBAIKAN: Simpan juga umur dan jenis kelamin -->
                <input type="hidden" name="umur" value="<?= htmlspecialchars($srq['umur']) ?>">
                <input type="hidden" name="jenis_kelamin" value="<?= htmlspecialchars($srq['jenis_kelamin']) ?>">
                
                <!-- PERBAIKAN: Field tanggal_screening harus berada di sini, bukan di div terpisah -->
                <input type="hidden" name="tanggal_screening" id="hidden_tanggal_screening" 
                       value="<?= htmlspecialchars(date('Y-m-d', strtotime($srq['tanggal_screening']))) ?>">
                
                <!-- PERBAIKAN: Field dokter_pemeriksa hidden untuk dipastikan ada -->
                <input type="hidden" name="dokter_pemeriksa" id="hidden_dokter_pemeriksa" 
                       value="<?= htmlspecialchars($srq['dokter_pemeriksa']) ?>">
                
                <div class="info-card card mb-4">
                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold section-title">
                            <i class="fas fa-question-circle mr-2"></i>Pertanyaan Screening SRQ-29
                        </h6>
                    </div>
                    <div class="card-body p-0">
                        <?php foreach ($questions as $i => $question): ?>
                            <div class="question-row">
                                <span class="question-number"><?= $i+1 ?></span>
                                <div class="question-text"><?= htmlspecialchars($question) ?></div>
                                <div class="radio-options">
                                    <div class="radio-option">
                                        <input type="radio" name="q<?= $i+1 ?>" value="Y" required 
                                               id="q<?= $i+1 ?>_Y" onchange="updateQuestionScore(<?= $i+1 ?>, this.value)"
                                               <?= ($srq['q' . ($i+1)] === 'Y') ? 'checked' : '' ?>>
                                        <label for="q<?= $i+1 ?>_Y">Ya</label>
                                    </div>
                                    <div class="radio-option">
                                        <input type="radio" name="q<?= $i+1 ?>" value="T" required 
                                               id="q<?= $i+1 ?>_T" onchange="updateQuestionScore(<?= $i+1 ?>, this.value)"
                                               <?= ($srq['q' . ($i+1)] === 'T') ? 'checked' : '' ?>>
                                        <label for="q<?= $i+1 ?>_T">Tidak</label>
                                    </div>
                                </div>
                                <div class="question-score" id="score-<?= $i+1 ?>"><?= ($srq['q' . ($i+1)] === 'Y') ? '1' : '0' ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Preview Section -->
                <div class="info-card card mb-4">
                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold section-title">
                            <i class="fas fa-chart-bar mr-2"></i>Preview Nilai
                        </h6>
                    </div>
                    <div class="card-body">
                        <div class="score-display">
                            <h5 class="text-center mb-4">Hasil Screening</h5>
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <div class="alert alert-light border">
                                        <h6 class="font-weight-bold">Total Skor</h6>
                                        <h2 id="totalScore" class="text-center text-primary"><?= $srq['total_score'] ?></h2>
                                        <div class="text-center">dari 29 poin</div>
                                    </div>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <div class="alert alert-light border">
                                        <h6 class="font-weight-bold">Interpretasi</h6>
                                        <div id="interpretasi" class="text-center mt-2">
                                            <?php 
                                            $score = $srq['total_score'];
                                            // Gunakan interpretasi dari database jika ada, jika tidak hitung ulang
                                            $interpretasi = $srq['interpretasi'] ?? '';
                                            if (empty($interpretasi)) {
                                                $interpretasi = $score >= 6 ? 'Risiko Tinggi' : ($score >= 3 ? 'Risiko Sedang' : 'Risiko Rendah');
                                            }
                                            
                                            // Tentukan warna badge
                                            $badgeClass = 'badge-success';
                                            if ($interpretasi === 'Risiko Tinggi') {
                                                $badgeClass = 'badge-danger';
                                            } elseif ($interpretasi === 'Risiko Sedang') {
                                                $badgeClass = 'badge-warning';
                                            }
                                            ?>
                                            <span class="badge <?= $badgeClass ?> p-2" style="font-size: 1.1rem;">
                                                <?= htmlspecialchars($interpretasi) ?>
                                            </span>
                                            <?php if (!empty($srq['yes_list'])): ?>
                                                <div class="mt-3">
                                                    <small class="text-muted d-block">Jawaban "Ya":</small>
                                                    <span class="badge badge-info"><?= str_replace(',', ', ', $srq['yes_list']) ?></span>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Keterangan -->
                <div class="info-card card mb-4">
                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold section-title">
                            <i class="fas fa-sticky-note mr-2"></i>Keterangan
                        </h6>
                    </div>
                    <div class="card-body">
                        <div class="form-group">
                            <textarea name="keterangan" class="form-control" rows="4" placeholder="Masukkan keterangan atau kesimpulan dari hasil screening SRQ-29..."><?= htmlspecialchars($srq['keterangan']) ?></textarea>
                        </div>
                    </div>
                </div>

                <div class="text-right">
                    <button type="button" class="btn btn-secondary mr-2" data-dismiss="modal">
                        <i class="fas fa-times mr-1"></i> Batal
                    </button>
                    <button type="submit" name="submit_edit" class="btn btn-primary">
                        <i class="fas fa-save mr-1"></i> Simpan Perubahan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Fungsi untuk memperbarui skor per pertanyaan
window.updateQuestionScore = function(questionNumber, value) {
    const scoreElement = document.getElementById(`score-${questionNumber}`);
    if (value === 'Y') {
        scoreElement.textContent = '1';
        scoreElement.classList.add('active');
    } else {
        scoreElement.textContent = '0';
        scoreElement.classList.remove('active');
    }
    calculateScore();
}

// Fungsi untuk menghitung skor otomatis
function calculateScore() {
    let totalScore = 0;
    
    // Hitung semua jawaban "Ya"
    for (let i = 1; i <= 29; i++) {
        const selectedValue = document.querySelector(`input[name="q${i}"]:checked`);
        if (selectedValue && selectedValue.value === 'Y') {
            totalScore++;
        }
    }
    
    // Update tampilan skor
    document.getElementById('totalScore').textContent = totalScore;
    
    // Update interpretasi
    const interpretasiElement = document.getElementById('interpretasi');
    let interpretasi = '';
    let badgeClass = '';
    
    if (totalScore >= 6) {
        interpretasi = 'Risiko Tinggi';
        badgeClass = 'badge-danger';
    } else if (totalScore >= 3) {
        interpretasi = 'Risiko Sedang';
        badgeClass = 'badge-warning';
    } else {
        interpretasi = 'Risiko Rendah';
        badgeClass = 'badge-success';
    }
    
    // Tampilkan jawaban "Ya" jika ada
    let yesAnswers = [];
    for (let i = 1; i <= 29; i++) {
        const selectedValue = document.querySelector(`input[name="q${i}"]:checked`);
        if (selectedValue && selectedValue.value === 'Y') {
            yesAnswers.push(i);
        }
    }
    
    let yesListHtml = '';
    if (yesAnswers.length > 0) {
        yesListHtml = `<div class="mt-3">
            <small class="text-muted d-block">Jawaban "Ya":</small>
            <span class="badge badge-info">${yesAnswers.join(', ')}</span>
        </div>`;
    }
    
    interpretasiElement.innerHTML = `
        <span class="badge ${badgeClass} p-2" style="font-size: 1.1rem;">
            ${interpretasi}
        </span>
        ${yesListHtml}
    `;
}

// PERBAIKAN: Fungsi untuk update tanggal dan dokter saat user mengubah
function updateTanggalScreening() {
    const tanggalInput = document.getElementById('tanggal_screening');
    const hiddenTanggal = document.getElementById('hidden_tanggal_screening');
    if (tanggalInput && tanggalInput.value) {
        hiddenTanggal.value = tanggalInput.value;
    }
}

function updateDokterPemeriksa() {
    const dokterInput = document.getElementById('dokter_pemeriksa');
    const hiddenDokter = document.getElementById('hidden_dokter_pemeriksa');
    if (dokterInput && dokterInput.value) {
        hiddenDokter.value = dokterInput.value;
    }
}

// Event listener untuk input tanggal dan dokter
document.getElementById('tanggal_screening')?.addEventListener('change', updateTanggalScreening);
document.getElementById('dokter_pemeriksa')?.addEventListener('change', updateDokterPemeriksa);

// PERBAIKAN: Event listener untuk form submit (validasi)
document.getElementById('editSrqForm')?.addEventListener('submit', function(e) {
    // Validasi tanggal
    const tanggalInput = document.getElementById('tanggal_screening');
    if (!tanggalInput || !tanggalInput.value) {
        alert('Tanggal screening harus diisi!');
        e.preventDefault();
        tanggalInput?.focus();
        return false;
    }
    
    // Validasi dokter
    const dokterInput = document.getElementById('dokter_pemeriksa');
    if (!dokterInput || !dokterInput.value) {
        alert('Dokter pemeriksa harus dipilih!');
        e.preventDefault();
        dokterInput?.focus();
        return false;
    }
    
    // Update hidden field sebelum submit
    updateTanggalScreening();
    updateDokterPemeriksa();
    
    // Validasi semua pertanyaan telah dijawab
    let semuaTerjawab = true;
    for (let i = 1; i <= 29; i++) {
        const questionName = `q${i}`;
        const radioButtons = document.querySelectorAll(`input[name="${questionName}"]`);
        let terjawab = false;
        radioButtons.forEach(radio => {
            if (radio.checked) terjawab = true;
        });
        if (!terjawab) {
            semuaTerjawab = false;
            break;
        }
    }
    
    if (!semuaTerjawab) {
        alert('Semua pertanyaan harus dijawab!');
        e.preventDefault();
        return false;
    }
    
    // Konfirmasi sebelum submit
    if (!confirm('Apakah Anda yakin ingin menyimpan perubahan?')) {
        e.preventDefault();
        return false;
    }
    
    return true;
});

// Initialize score calculation when page loads
document.addEventListener('DOMContentLoaded', function() {
    calculateScore();
    // Pastikan hidden field terupdate saat load
    updateTanggalScreening();
    updateDokterPemeriksa();
});
</script>
