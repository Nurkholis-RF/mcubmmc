<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include '../conf/koneksi.php';

// Ambil parameter yang dibutuhkan
$registrasi_mcu_id = $_GET['registrasi_mcu_id'] ?? null;
$no_rkm_medis = $_GET['no_rkm_medis'] ?? null;

// Validasi parameter
if (empty($registrasi_mcu_id) || empty($no_rkm_medis)) {
    die('<div class="alert alert-danger">ID Registrasi MCU tidak valid</div>');
}

try {
    // Get registration and patient data
    $query_registrasi = $koneksi->query("
        SELECT r.*, p.*, 
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE r.id = '$registrasi_mcu_id'
        LIMIT 1
    ");
    
    if (!$query_registrasi) {
        throw new Exception("Error query registrasi");
    }
    
    if ($query_registrasi->num_rows === 0) {
        throw new Exception("Data registrasi tidak ditemukan");
    }
    
    $registrasi = $query_registrasi->fetch_assoc();
    $pasien = $registrasi;
    $no_rekam_medis = $registrasi['no_rkm_medis'] ?? 'N/A';
    $nama_pasien = $registrasi['nm_pasien'] ?? 'N/A';
    $jenis_kelamin = ($registrasi['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
    $umur = ($registrasi['umur'] ?? '0') . ' tahun';
    $perusahaan = !empty($registrasi['perusahaan']) ? $registrasi['perusahaan'] : '-';

    // Get SRQ-29 results for this registration
    $query_srq = $koneksi->query("
        SELECT s.*, d.nama as nama_dokter
        FROM srq29 s
        LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
        WHERE s.registrasi_mcu_id = '$registrasi_mcu_id'
        LIMIT 1
    ");

    if (!$query_srq) {
        throw new Exception("Error query SRQ-29");
    }

    if ($query_srq->num_rows === 0) {
        // Jika tidak ada hasil SRQ-29, tetap tampilkan data pasien dengan pesan
        $data_srq = [
            'id' => 0,
            'tanggal_screening' => date('Y-m-d'),
            'total_score' => 0,
            'interpretasi' => '',
            'keterangan' => '',
            'nama_dokter' => 'Dokter Pemeriksa'
        ];
        $has_srq_data = false;
        
        // Inisialisasi array jawaban kosong
        for ($i = 1; $i <= 29; $i++) {
            $data_srq["q{$i}"] = 'T';
        }
    } else {
        $data_srq = $query_srq->fetch_assoc();
        $has_srq_data = true;
    }

} catch (Exception $e) {
    exit('<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>');
}

// Daftar pertanyaan SRQ-29
$questions = [
    1 => "Apakah Anda sering merasa sakit kepala?",
    2 => "Apakah nafsu makan Anda buruk?",
    3 => "Apakah tidur Anda tidak nyenyak?",
    4 => "Apakah Anda mudah ketakutan?",
    5 => "Apakah tangan Anda gemetar?",
    6 => "Apakah Anda merasa gugup, tegang, atau cemas?",
    7 => "Apakah pencernaan Anda terganggu?",
    8 => "Apakah Anda sulit berpikir jernih?",
    9 => "Apakah Anda merasa tidak bahagia?",
    10 => "Apakah Anda lebih banyak menangis daripada biasanya?",
    11 => "Apakah Anda sulit menikmati kegiatan sehari-hari?",
    12 => "Apakah Anda sulit mengambil keputusan?",
    13 => "Apakah pekerjaan sehari-hari Anda terbengkalai?",
    14 => "Apakah Anda tidak mampu berperan dalam kehidupan?",
    15 => "Apakah Anda kehilangan minat terhadap berbagai hal?",
    16 => "Apakah Anda merasa tidak berharga?",
    17 => "Apakah Anda pernah berpikir untuk mengakhiri hidup?",
    18 => "Apakah Anda merasa lelah sepanjang waktu?",
    19 => "Apakah Anda merasa tidak nyaman pada perut?",
    20 => "Apakah Anda mudah lelah?",
    21 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain untuk meringankan perasaan tersebut?",
    22 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain lebih banyak dari biasanya?",
    23 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang penggunaan obat penenang, obat tidur, analgesik, atau obat lain tersebut?",
    24 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    25 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol (bir, anggur, minuman keras)?",
    26 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol lebih banyak dari biasanya?",
    27 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?",
    28 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    29 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?"
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hasil Screening SRQ-29 - <?= htmlspecialchars($nama_pasien) ?> (<?= htmlspecialchars($no_rekam_medis) ?>)</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* RESET STYLE */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', 'Helvetica Neue', Arial, sans-serif;
            font-size: 12pt;
            width: 100%;
            margin: 0;
            padding: 20px;
            line-height: 1.5;
            color: #333;
            background: #f5f5f5;
        }
        
        /* KONTAINER UTAMA */
        .container {
            width: 100%;
            max-width: 1000px;
            margin: 0 auto;
            padding: 0;
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        /* HEADER */
        .header {
            width: 100%;
            padding: 20px;
            background-color: #1e5799;
            color: white;
            text-align: center;
        }
        
        .header h1 {
            font-size: 20pt;
            margin-bottom: 5px;
            font-weight: 600;
        }
        
        .header h2 {
            font-size: 14pt;
            font-weight: 400;
            opacity: 0.9;
        }
        
        /* INFORMASI PASIEN */
        .patient-info {
            padding: 20px;
            background-color: #f8f9fa;
            border-bottom: 1px solid #e1e8ed;
        }
        
        .patient-info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }
        
        .patient-info-item {
            display: flex;
            margin-bottom: 5px;
        }
        
        .info-label {
            font-weight: 600;
            width: 40%;
            color: #555;
        }
        
        .info-value {
            width: 60%;
            font-weight: 500;
        }
        
        /* CONTENT */
        .content {
            padding: 20px;
        }
        
        /* SECTION TITLE */
        .section-title {
            margin-top: 20px;
            margin-bottom: 15px;
            font-size: 16pt;
            font-weight: 600;
            color: #1e5799;
            border-bottom: 2px solid #1e5799;
            padding-bottom: 5px;
        }
        
        /* SCORE SUMMARY */
        .score-summary {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .score-item {
            background-color: #f8f9fa;
            border-radius: 5px;
            padding: 15px;
            border-left: 3px solid #1e5799;
        }
        
        .score-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 5px;
            font-size: 12pt;
        }
        
        .score-value {
            font-size: 14pt;
            font-weight: 500;
        }
        
        .score-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-weight: bold;
            color: white;
            margin-left: 10px;
        }
        
        .score-low {
            background-color: #28a745;
        }
        
        .score-medium {
            background-color: #ffc107;
            color: #212529;
        }
        
        .score-high {
            background-color: #dc3545;
        }
        
        /* QUESTIONS GRID */
        .questions-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .question-row {
            display: flex;
            align-items: center;
            padding: 10px 15px;
            background-color: #f8f9fa;
            border-radius: 5px;
            border-left: 3px solid #1e5799;
        }
        
        .question-number {
            width: 30px;
            height: 30px;
            background-color: #1e5799;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 15px;
            flex-shrink: 0;
        }
        
        .question-text {
            flex: 1;
            font-weight: 500;
            color: #333;
        }
        
        .answer-indicator {
            margin-left: 15px;
            flex-shrink: 0;
        }
        
        .answer-yes {
            color: #dc3545;
            font-weight: bold;
        }
        
        .answer-no {
            color: #28a745;
            font-weight: bold;
        }
        
        /* KETERANGAN BOX */
        .keterangan-box {
            background-color: #f8f9fa;
            border: 1px solid #e1e8ed;
            border-left: 3px solid #1e5799;
            border-radius: 5px;
            padding: 15px;
            margin: 20px 0;
        }
        
        .keterangan-box .keterangan-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 10px;
            font-size: 14pt;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .keterangan-box .keterangan-text {
            font-size: 12pt;
            line-height: 1.6;
            white-space: pre-wrap;
        }
        
        .keterangan-textarea {
            width: 100%;
            min-height: 100px;
            padding: 10px;
            border: 1px solid #ced4da;
            border-radius: 4px;
            font-family: inherit;
            font-size: 12pt;
            line-height: 1.6;
            resize: vertical;
        }
        
        .edit-btn, .save-btn, .cancel-btn {
            padding: 5px 10px;
            font-size: 10pt;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            margin-left: 5px;
        }
        
        .edit-btn {
            background-color: #17a2b8;
            color: white;
        }
        
        .edit-btn:hover {
            background-color: #138496;
        }
        
        .save-btn {
            background-color: #28a745;
            color: white;
        }
        
        .save-btn:hover {
            background-color: #218838;
        }
        
        .cancel-btn {
            background-color: #6c757d;
            color: white;
        }
        
        .cancel-btn:hover {
            background-color: #5a6268;
        }
        
        .edit-mode {
            display: none;
        }
        
        .view-mode {
            display: block;
        }
        
        /* EMPTY MESSAGE */
        .empty-message {
            text-align: center;
            padding: 30px;
            color: #666;
        }
        
        .empty-message h3 {
            margin-bottom: 10px;
            color: #1e5799;
        }
        
        /* FOOTER */
        .footer {
            padding: 15px 20px;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .footer-info {
            font-size: 10pt;
            color: #666;
        }
        
        /* TOMBOL TUTUP KHUSUS UNTUK POPUP */
        .popup-close-container {
            padding: 15px 20px;
            text-align: center;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
        }
        
        .popup-close-btn {
            padding: 8px 16px;
            background-color: #6c757d;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12pt;
        }
        
        .popup-close-btn:hover {
            background-color: #5a6268;
        }
        
        /* NOTIFICATION */
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 15px 20px;
            border-radius: 5px;
            color: white;
            font-weight: 500;
            z-index: 1000;
            display: none;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .notification.success {
            background-color: #28a745;
        }
        
        .notification.error {
            background-color: #dc3545;
        }
        
        /* STYLE KHUSUS UNTUK TAMPILAN DI POPUP */
        body.popup-mode {
            padding: 10px;
            background: white;
        }
        
        .popup-mode .container {
            box-shadow: none;
            border-radius: 0;
        }
    </style>
</head>
<body class="popup-mode">
    <div class="container">
        <div class="header">
            <h1>HASIL SCREENING SRQ-29</h1>
            <h2>Self Reporting Questionnaire 29</h2>
        </div>
        
        <div class="patient-info">
            <div class="patient-info-grid">
                <div class="patient-info-item">
                    <div class="info-label">Nama</div>
                    <div class="info-value"><?= htmlspecialchars($nama_pasien) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">No. RM</div>
                    <div class="info-value"><?= htmlspecialchars($no_rekam_medis) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Umur/Jenis Kelamin</div>
                    <div class="info-value"><?= htmlspecialchars($umur) ?> / <?= htmlspecialchars($jenis_kelamin) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal MCU</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($registrasi['tanggal'])) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Instansi/Perusahaan</div>
                    <div class="info-value"><?= htmlspecialchars($perusahaan) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal Screening</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($data_srq['tanggal_screening'])) ?></div>
                </div>
            </div>
        </div>
        
        <div class="content">
            <?php if (!$has_srq_data): ?>
                <div class="empty-message">
                    <h3>Belum Ada Data Hasil Screening SRQ-29</h3>
                    <p>Data hasil screening SRQ-29 untuk pasien ini belum tersedia.</p>
                </div>
            <?php else: ?>
                <div class="section-title">RINGKASAN HASIL SCREENING</div>
                
                <div class="score-summary">
                    <div class="score-item">
                        <div class="score-label">Total Skor</div>
                        <div class="score-value">
                            <?= htmlspecialchars($data_srq['total_score']) ?>
                            <?php
                            $score = $data_srq['total_score'] ?? 0;
                            $interpretasi = $data_srq['interpretasi'] ?? '';
                            if (empty($interpretasi)) {
                                if ($score >= 6) {
                                    $interpretasi = 'Risiko Tinggi';
                                    $score_class = 'score-high';
                                } elseif ($score >= 3) {
                                    $interpretasi = 'Risiko Sedang';
                                    $score_class = 'score-medium';
                                } else {
                                    $interpretasi = 'Risiko Rendah';
                                    $score_class = 'score-low';
                                }
                            } else {
                                $score_class = ($interpretasi == 'Risiko Tinggi') ? 'score-high' : 
                                              (($interpretasi == 'Risiko Sedang') ? 'score-medium' : 'score-low');
                            }
                            ?>
                            <span class="score-badge <?= $score_class ?>"><?= htmlspecialchars($interpretasi) ?></span>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Jawaban "Ya"</div>
                        <div class="score-value">
                            <?php
                            $yes_count = 0;
                            for ($i = 1; $i <= 29; $i++) {
                                if (($data_srq["q{$i}"] ?? 'T') == 'Y') {
                                    $yes_count++;
                                }
                            }
                            echo $yes_count . ' dari 29 pertanyaan';
                            ?>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Dokter Pemeriksa</div>
                        <div class="score-value"><?= htmlspecialchars($data_srq['nama_dokter']) ?></div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Interpretasi Skor</div>
                        <div class="score-value">
                            <small>
                                0-2: Risiko Rendah<br>
                                3-5: Risiko Sedang<br>
                                6+: Risiko Tinggi
                            </small>
                        </div>
                    </div>
                </div>
                
                <div class="section-title">DAFTAR PERTANYAAN DAN JAWABAN</div>
                
                <div class="questions-grid">
                    <?php for ($i = 1; $i <= 29; $i++): 
                        $answer = $data_srq["q{$i}"] ?? 'T';
                        $is_yes = $answer === 'Y';
                        $question_text = $questions[$i] ?? "Pertanyaan $i";
                    ?>
                    <div class="question-row">
                        <div class="question-number"><?= $i ?></div>
                        <div class="question-text"><?= htmlspecialchars($question_text) ?></div>
                        <div class="answer-indicator">
                            <?php if ($is_yes): ?>
                                <span class="answer-yes"><i class="fas fa-check-circle"></i> Ya</span>
                            <?php else: ?>
                                <span class="answer-no"><i class="fas fa-times-circle"></i> Tidak</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endfor; ?>
                </div>
                
                <div class="keterangan-box">
                    <div class="keterangan-label">
                        KETERANGAN / KESIMPULAN
                        <div class="view-mode">
                            <button class="edit-btn" onclick="editKeterangan()">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                        </div>
                        <div class="edit-mode">
                            <button class="save-btn" onclick="saveKeterangan()">
                                <i class="fas fa-save"></i> Simpan
                            </button>
                            <button class="cancel-btn" onclick="cancelEdit()">
                                <i class="fas fa-times"></i> Batal
                            </button>
                        </div>
                    </div>
                    <div class="keterangan-text view-mode" id="keteranganText"><?= htmlspecialchars($data_srq['keterangan']) ?></div>
                    <textarea class="keterangan-textarea edit-mode" id="keteranganTextarea"><?= htmlspecialchars($data_srq['keterangan']) ?></textarea>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="footer">
            <div class="footer-info">
                Dokter Pemeriksa: <?= htmlspecialchars($data_srq['nama_dokter']) ?>
            </div>
        </div>
        
        <!-- TOMBOL TUTUP KHUSUS UNTUK POPUP -->
        <div class="popup-close-container">
            <button onclick="closePopup()" class="popup-close-btn">
                <i class="fas fa-times mr-1"></i> Tutup Pemeriksaan
            </button>
        </div>
    </div>
    
    <div class="notification" id="notification"></div>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        let originalKeterangan = '';
        
        function editKeterangan() {
            originalKeterangan = $('#keteranganText').text();
            $('#keteranganText').hide();
            $('.view-mode').hide();
            $('#keteranganTextarea').show();
            $('.edit-mode').show();
            $('#keteranganTextarea').focus();
        }
        
        function cancelEdit() {
            $('#keteranganTextarea').val(originalKeterangan);
            $('#keteranganTextarea').hide();
            $('.edit-mode').hide();
            $('#keteranganText').show();
            $('.view-mode').show();
        }
        
        function saveKeterangan() {
            const keterangan = $('#keteranganTextarea').val();
            const srqId = <?= $data_srq['id'] ?>;
            
            $.ajax({
                url: 'update_srq_keterangan.php',
                type: 'POST',
                data: {
                    srq_id: srqId,
                    keterangan: keterangan
                },
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        $('#keteranganText').text(keterangan);
                        $('#keteranganTextarea').hide();
                        $('.edit-mode').hide();
                        $('#keteranganText').show();
                        $('.view-mode').show();
                        showNotification('Keterangan berhasil diperbarui', 'success');
                    } else {
                        showNotification('Gagal memperbarui keterangan: ' + response.message, 'error');
                    }
                },
                error: function() {
                    showNotification('Terjadi kesalahan saat memperbarui keterangan', 'error');
                }
            });
        }
        
        function showNotification(message, type) {
            const notification = $('#notification');
            notification.text(message);
            notification.removeClass('success error').addClass(type);
            notification.fadeIn();
            
            setTimeout(function() {
                notification.fadeOut();
            }, 3000);
        }
        
        // Handle Enter key in textarea
        $('#keteranganTextarea').on('keydown', function(e) {
            if (e.ctrlKey && e.keyCode === 13) {
                e.preventDefault();
                saveKeterangan();
            }
        });
        
        // Fungsi untuk menutup popup (komunikasi dengan parent window)
        function closePopup() {
            if (window.parent && window.parent.closePopup) {
                window.parent.closePopup();
            } else {
                // Fallback jika diakses langsung
                window.close();
            }
        }
        
        // Deteksi jika diakses dalam iframe
        if (window !== window.top) {
            // Diakses dalam iframe, sembunyikan tombol close default
            $('.popup-close-container').show();
        } else {
            // Diakses langsung, sembunyikan tombol close popup
            $('.popup-close-container').hide();
        }
    </script>
</body>
</html><?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include '../conf/koneksi.php';

// Ambil parameter yang dibutuhkan
$registrasi_mcu_id = $_GET['registrasi_mcu_id'] ?? null;
$no_rkm_medis = $_GET['no_rkm_medis'] ?? null;

// Validasi parameter
if (empty($registrasi_mcu_id) || empty($no_rkm_medis)) {
    die('<div class="alert alert-danger">ID Registrasi MCU tidak valid</div>');
}

try {
    // Get registration and patient data
    $query_registrasi = $koneksi->query("
        SELECT r.*, p.*, 
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE r.id = '$registrasi_mcu_id'
        LIMIT 1
    ");
    
    if (!$query_registrasi) {
        throw new Exception("Error query registrasi");
    }
    
    if ($query_registrasi->num_rows === 0) {
        throw new Exception("Data registrasi tidak ditemukan");
    }
    
    $registrasi = $query_registrasi->fetch_assoc();
    $pasien = $registrasi;
    $no_rekam_medis = $registrasi['no_rkm_medis'] ?? 'N/A';
    $nama_pasien = $registrasi['nm_pasien'] ?? 'N/A';
    $jenis_kelamin = ($registrasi['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
    $umur = ($registrasi['umur'] ?? '0') . ' tahun';
    $perusahaan = !empty($registrasi['perusahaan']) ? $registrasi['perusahaan'] : '-';

    // Get SRQ-29 results for this registration
    $query_srq = $koneksi->query("
        SELECT s.*, d.nama as nama_dokter
        FROM srq29 s
        LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
        WHERE s.registrasi_mcu_id = '$registrasi_mcu_id'
        LIMIT 1
    ");

    if (!$query_srq) {
        throw new Exception("Error query SRQ-29");
    }

    if ($query_srq->num_rows === 0) {
        // Jika tidak ada hasil SRQ-29, tetap tampilkan data pasien dengan pesan
        $data_srq = [
            'id' => 0,
            'tanggal_screening' => date('Y-m-d'),
            'total_score' => 0,
            'interpretasi' => '',
            'keterangan' => '',
            'nama_dokter' => 'Dokter Pemeriksa'
        ];
        $has_srq_data = false;
        
        // Inisialisasi array jawaban kosong
        for ($i = 1; $i <= 29; $i++) {
            $data_srq["q{$i}"] = 'T';
        }
    } else {
        $data_srq = $query_srq->fetch_assoc();
        $has_srq_data = true;
    }

} catch (Exception $e) {
    exit('<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>');
}

// Daftar pertanyaan SRQ-29
$questions = [
    1 => "Apakah Anda sering merasa sakit kepala?",
    2 => "Apakah nafsu makan Anda buruk?",
    3 => "Apakah tidur Anda tidak nyenyak?",
    4 => "Apakah Anda mudah ketakutan?",
    5 => "Apakah tangan Anda gemetar?",
    6 => "Apakah Anda merasa gugup, tegang, atau cemas?",
    7 => "Apakah pencernaan Anda terganggu?",
    8 => "Apakah Anda sulit berpikir jernih?",
    9 => "Apakah Anda merasa tidak bahagia?",
    10 => "Apakah Anda lebih banyak menangis daripada biasanya?",
    11 => "Apakah Anda sulit menikmati kegiatan sehari-hari?",
    12 => "Apakah Anda sulit mengambil keputusan?",
    13 => "Apakah pekerjaan sehari-hari Anda terbengkalai?",
    14 => "Apakah Anda tidak mampu berperan dalam kehidupan?",
    15 => "Apakah Anda kehilangan minat terhadap berbagai hal?",
    16 => "Apakah Anda merasa tidak berharga?",
    17 => "Apakah Anda pernah berpikir untuk mengakhiri hidup?",
    18 => "Apakah Anda merasa lelah sepanjang waktu?",
    19 => "Apakah Anda merasa tidak nyaman pada perut?",
    20 => "Apakah Anda mudah lelah?",
    21 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain untuk meringankan perasaan tersebut?",
    22 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain lebih banyak dari biasanya?",
    23 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang penggunaan obat penenang, obat tidur, analgesik, atau obat lain tersebut?",
    24 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    25 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol (bir, anggur, minuman keras)?",
    26 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol lebih banyak dari biasanya?",
    27 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?",
    28 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    29 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?"
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hasil Screening SRQ-29 - <?= htmlspecialchars($nama_pasien) ?> (<?= htmlspecialchars($no_rekam_medis) ?>)</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* RESET STYLE */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', 'Helvetica Neue', Arial, sans-serif;
            font-size: 12pt;
            width: 100%;
            margin: 0;
            padding: 20px;
            line-height: 1.5;
            color: #333;
            background: #f5f5f5;
        }
        
        /* KONTAINER UTAMA */
        .container {
            width: 100%;
            max-width: 1000px;
            margin: 0 auto;
            padding: 0;
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        /* HEADER */
        .header {
            width: 100%;
            padding: 20px;
            background-color: #1e5799;
            color: white;
            text-align: center;
        }
        
        .header h1 {
            font-size: 20pt;
            margin-bottom: 5px;
            font-weight: 600;
        }
        
        .header h2 {
            font-size: 14pt;
            font-weight: 400;
            opacity: 0.9;
        }
        
        /* INFORMASI PASIEN */
        .patient-info {
            padding: 20px;
            background-color: #f8f9fa;
            border-bottom: 1px solid #e1e8ed;
        }
        
        .patient-info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }
        
        .patient-info-item {
            display: flex;
            margin-bottom: 5px;
        }
        
        .info-label {
            font-weight: 600;
            width: 40%;
            color: #555;
        }
        
        .info-value {
            width: 60%;
            font-weight: 500;
        }
        
        /* CONTENT */
        .content {
            padding: 20px;
        }
        
        /* SECTION TITLE */
        .section-title {
            margin-top: 20px;
            margin-bottom: 15px;
            font-size: 16pt;
            font-weight: 600;
            color: #1e5799;
            border-bottom: 2px solid #1e5799;
            padding-bottom: 5px;
        }
        
        /* SCORE SUMMARY */
        .score-summary {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .score-item {
            background-color: #f8f9fa;
            border-radius: 5px;
            padding: 15px;
            border-left: 3px solid #1e5799;
        }
        
        .score-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 5px;
            font-size: 12pt;
        }
        
        .score-value {
            font-size: 14pt;
            font-weight: 500;
        }
        
        .score-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-weight: bold;
            color: white;
            margin-left: 10px;
        }
        
        .score-low {
            background-color: #28a745;
        }
        
        .score-medium {
            background-color: #ffc107;
            color: #212529;
        }
        
        .score-high {
            background-color: #dc3545;
        }
        
        /* QUESTIONS GRID */
        .questions-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .question-row {
            display: flex;
            align-items: center;
            padding: 10px 15px;
            background-color: #f8f9fa;
            border-radius: 5px;
            border-left: 3px solid #1e5799;
        }
        
        .question-number {
            width: 30px;
            height: 30px;
            background-color: #1e5799;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 15px;
            flex-shrink: 0;
        }
        
        .question-text {
            flex: 1;
            font-weight: 500;
            color: #333;
        }
        
        .answer-indicator {
            margin-left: 15px;
            flex-shrink: 0;
        }
        
        .answer-yes {
            color: #dc3545;
            font-weight: bold;
        }
        
        .answer-no {
            color: #28a745;
            font-weight: bold;
        }
        
        /* KETERANGAN BOX */
        .keterangan-box {
            background-color: #f8f9fa;
            border: 1px solid #e1e8ed;
            border-left: 3px solid #1e5799;
            border-radius: 5px;
            padding: 15px;
            margin: 20px 0;
        }
        
        .keterangan-box .keterangan-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 10px;
            font-size: 14pt;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .keterangan-box .keterangan-text {
            font-size: 12pt;
            line-height: 1.6;
            white-space: pre-wrap;
        }
        
        .keterangan-textarea {
            width: 100%;
            min-height: 100px;
            padding: 10px;
            border: 1px solid #ced4da;
            border-radius: 4px;
            font-family: inherit;
            font-size: 12pt;
            line-height: 1.6;
            resize: vertical;
        }
        
        .edit-btn, .save-btn, .cancel-btn {
            padding: 5px 10px;
            font-size: 10pt;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            margin-left: 5px;
        }
        
        .edit-btn {
            background-color: #17a2b8;
            color: white;
        }
        
        .edit-btn:hover {
            background-color: #138496;
        }
        
        .save-btn {
            background-color: #28a745;
            color: white;
        }
        
        .save-btn:hover {
            background-color: #218838;
        }
        
        .cancel-btn {
            background-color: #6c757d;
            color: white;
        }
        
        .cancel-btn:hover {
            background-color: #5a6268;
        }
        
        .edit-mode {
            display: none;
        }
        
        .view-mode {
            display: block;
        }
        
        /* EMPTY MESSAGE */
        .empty-message {
            text-align: center;
            padding: 30px;
            color: #666;
        }
        
        .empty-message h3 {
            margin-bottom: 10px;
            color: #1e5799;
        }
        
        /* FOOTER */
        .footer {
            padding: 15px 20px;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .footer-info {
            font-size: 10pt;
            color: #666;
        }
        
        /* TOMBOL TUTUP KHUSUS UNTUK POPUP */
        .popup-close-container {
            padding: 15px 20px;
            text-align: center;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
        }
        
        .popup-close-btn {
            padding: 8px 16px;
            background-color: #6c757d;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12pt;
        }
        
        .popup-close-btn:hover {
            background-color: #5a6268;
        }
        
        /* NOTIFICATION */
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 15px 20px;
            border-radius: 5px;
            color: white;
            font-weight: 500;
            z-index: 1000;
            display: none;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .notification.success {
            background-color: #28a745;
        }
        
        .notification.error {
            background-color: #dc3545;
        }
        
        /* STYLE KHUSUS UNTUK TAMPILAN DI POPUP */
        body.popup-mode {
            padding: 10px;
            background: white;
        }
        
        .popup-mode .container {
            box-shadow: none;
            border-radius: 0;
        }
    </style>
</head>
<body class="popup-mode">
    <div class="container">
        <div class="header">
            <h1>HASIL SCREENING SRQ-29</h1>
            <h2>Self Reporting Questionnaire 29</h2>
        </div>
        
        <div class="patient-info">
            <div class="patient-info-grid">
                <div class="patient-info-item">
                    <div class="info-label">Nama</div>
                    <div class="info-value"><?= htmlspecialchars($nama_pasien) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">No. RM</div>
                    <div class="info-value"><?= htmlspecialchars($no_rekam_medis) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Umur/Jenis Kelamin</div>
                    <div class="info-value"><?= htmlspecialchars($umur) ?> / <?= htmlspecialchars($jenis_kelamin) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal MCU</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($registrasi['tanggal'])) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Instansi/Perusahaan</div>
                    <div class="info-value"><?= htmlspecialchars($perusahaan) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal Screening</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($data_srq['tanggal_screening'])) ?></div>
                </div>
            </div>
        </div>
        
        <div class="content">
            <?php if (!$has_srq_data): ?>
                <div class="empty-message">
                    <h3>Belum Ada Data Hasil Screening SRQ-29</h3>
                    <p>Data hasil screening SRQ-29 untuk pasien ini belum tersedia.</p>
                </div>
            <?php else: ?>
                <div class="section-title">RINGKASAN HASIL SCREENING</div>
                
                <div class="score-summary">
                    <div class="score-item">
                        <div class="score-label">Total Skor</div>
                        <div class="score-value">
                            <?= htmlspecialchars($data_srq['total_score']) ?>
                            <?php
                            $score = $data_srq['total_score'] ?? 0;
                            $interpretasi = $data_srq['interpretasi'] ?? '';
                            if (empty($interpretasi)) {
                                if ($score >= 6) {
                                    $interpretasi = 'Risiko Tinggi';
                                    $score_class = 'score-high';
                                } elseif ($score >= 3) {
                                    $interpretasi = 'Risiko Sedang';
                                    $score_class = 'score-medium';
                                } else {
                                    $interpretasi = 'Risiko Rendah';
                                    $score_class = 'score-low';
                                }
                            } else {
                                $score_class = ($interpretasi == 'Risiko Tinggi') ? 'score-high' : 
                                              (($interpretasi == 'Risiko Sedang') ? 'score-medium' : 'score-low');
                            }
                            ?>
                            <span class="score-badge <?= $score_class ?>"><?= htmlspecialchars($interpretasi) ?></span>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Jawaban "Ya"</div>
                        <div class="score-value">
                            <?php
                            $yes_count = 0;
                            for ($i = 1; $i <= 29; $i++) {
                                if (($data_srq["q{$i}"] ?? 'T') == 'Y') {
                                    $yes_count++;
                                }
                            }
                            echo $yes_count . ' dari 29 pertanyaan';
                            ?>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Dokter Pemeriksa</div>
                        <div class="score-value"><?= htmlspecialchars($data_srq['nama_dokter']) ?></div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Interpretasi Skor</div>
                        <div class="score-value">
                            <small>
                                0-2: Risiko Rendah<br>
                                3-5: Risiko Sedang<br>
                                6+: Risiko Tinggi
                            </small>
                        </div>
                    </div>
                </div>
                
                <div class="section-title">DAFTAR PERTANYAAN DAN JAWABAN</div>
                
                <div class="questions-grid">
                    <?php for ($i = 1; $i <= 29; $i++): 
                        $answer = $data_srq["q{$i}"] ?? 'T';
                        $is_yes = $answer === 'Y';
                        $question_text = $questions[$i] ?? "Pertanyaan $i";
                    ?>
                    <div class="question-row">
                        <div class="question-number"><?= $i ?></div>
                        <div class="question-text"><?= htmlspecialchars($question_text) ?></div>
                        <div class="answer-indicator">
                            <?php if ($is_yes): ?>
                                <span class="answer-yes"><i class="fas fa-check-circle"></i> Ya</span>
                            <?php else: ?>
                                <span class="answer-no"><i class="fas fa-times-circle"></i> Tidak</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endfor; ?>
                </div>
                
                <div class="keterangan-box">
                    <div class="keterangan-label">
                        KETERANGAN / KESIMPULAN
                        <div class="view-mode">
                            <button class="edit-btn" onclick="editKeterangan()">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                        </div>
                        <div class="edit-mode">
                            <button class="save-btn" onclick="saveKeterangan()">
                                <i class="fas fa-save"></i> Simpan
                            </button>
                            <button class="cancel-btn" onclick="cancelEdit()">
                                <i class="fas fa-times"></i> Batal
                            </button>
                        </div>
                    </div>
                    <div class="keterangan-text view-mode" id="keteranganText"><?= htmlspecialchars($data_srq['keterangan']) ?></div>
                    <textarea class="keterangan-textarea edit-mode" id="keteranganTextarea"><?= htmlspecialchars($data_srq['keterangan']) ?></textarea>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="footer">
            <div class="footer-info">
                Dokter Pemeriksa: <?= htmlspecialchars($data_srq['nama_dokter']) ?>
            </div>
        </div>
        
        <!-- TOMBOL TUTUP KHUSUS UNTUK POPUP -->
        <div class="popup-close-container">
            <button onclick="closePopup()" class="popup-close-btn">
                <i class="fas fa-times mr-1"></i> Tutup Pemeriksaan
            </button>
        </div>
    </div>
    
    <div class="notification" id="notification"></div>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        let originalKeterangan = '';
        
        function editKeterangan() {
            originalKeterangan = $('#keteranganText').text();
            $('#keteranganText').hide();
            $('.view-mode').hide();
            $('#keteranganTextarea').show();
            $('.edit-mode').show();
            $('#keteranganTextarea').focus();
        }
        
        function cancelEdit() {
            $('#keteranganTextarea').val(originalKeterangan);
            $('#keteranganTextarea').hide();
            $('.edit-mode').hide();
            $('#keteranganText').show();
            $('.view-mode').show();
        }
        
        function saveKeterangan() {
            const keterangan = $('#keteranganTextarea').val();
            const srqId = <?= $data_srq['id'] ?>;
            
            $.ajax({
                url: 'update_srq_keterangan.php',
                type: 'POST',
                data: {
                    srq_id: srqId,
                    keterangan: keterangan
                },
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        $('#keteranganText').text(keterangan);
                        $('#keteranganTextarea').hide();
                        $('.edit-mode').hide();
                        $('#keteranganText').show();
                        $('.view-mode').show();
                        showNotification('Keterangan berhasil diperbarui', 'success');
                    } else {
                        showNotification('Gagal memperbarui keterangan: ' + response.message, 'error');
                    }
                },
                error: function() {
                    showNotification('Terjadi kesalahan saat memperbarui keterangan', 'error');
                }
            });
        }
        
        function showNotification(message, type) {
            const notification = $('#notification');
            notification.text(message);
            notification.removeClass('success error').addClass(type);
            notification.fadeIn();
            
            setTimeout(function() {
                notification.fadeOut();
            }, 3000);
        }
        
        // Handle Enter key in textarea
        $('#keteranganTextarea').on('keydown', function(e) {
            if (e.ctrlKey && e.keyCode === 13) {
                e.preventDefault();
                saveKeterangan();
            }
        });
        
        // Fungsi untuk menutup popup (komunikasi dengan parent window)
        function closePopup() {
            if (window.parent && window.parent.closePopup) {
                window.parent.closePopup();
            } else {
                // Fallback jika diakses langsung
                window.close();
            }
        }
        
        // Deteksi jika diakses dalam iframe
        if (window !== window.top) {
            // Diakses dalam iframe, sembunyikan tombol close default
            $('.popup-close-container').show();
        } else {
            // Diakses langsung, sembunyikan tombol close popup
            $('.popup-close-container').hide();
        }
    </script>
</body>
</html><?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include '../conf/koneksi.php';

// Ambil parameter yang dibutuhkan
$registrasi_mcu_id = $_GET['registrasi_mcu_id'] ?? null;
$no_rkm_medis = $_GET['no_rkm_medis'] ?? null;

// Validasi parameter
if (empty($registrasi_mcu_id) || empty($no_rkm_medis)) {
    die('<div class="alert alert-danger">ID Registrasi MCU tidak valid</div>');
}

try {
    // Get registration and patient data
    $query_registrasi = $koneksi->query("
        SELECT r.*, p.*, 
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE r.id = '$registrasi_mcu_id'
        LIMIT 1
    ");
    
    if (!$query_registrasi) {
        throw new Exception("Error query registrasi");
    }
    
    if ($query_registrasi->num_rows === 0) {
        throw new Exception("Data registrasi tidak ditemukan");
    }
    
    $registrasi = $query_registrasi->fetch_assoc();
    $pasien = $registrasi;
    $no_rekam_medis = $registrasi['no_rkm_medis'] ?? 'N/A';
    $nama_pasien = $registrasi['nm_pasien'] ?? 'N/A';
    $jenis_kelamin = ($registrasi['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
    $umur = ($registrasi['umur'] ?? '0') . ' tahun';
    $perusahaan = !empty($registrasi['perusahaan']) ? $registrasi['perusahaan'] : '-';

    // Get SRQ-29 results for this registration
    $query_srq = $koneksi->query("
        SELECT s.*, d.nama as nama_dokter
        FROM srq29 s
        LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
        WHERE s.registrasi_mcu_id = '$registrasi_mcu_id'
        LIMIT 1
    ");

    if (!$query_srq) {
        throw new Exception("Error query SRQ-29");
    }

    if ($query_srq->num_rows === 0) {
        // Jika tidak ada hasil SRQ-29, tetap tampilkan data pasien dengan pesan
        $data_srq = [
            'id' => 0,
            'tanggal_screening' => date('Y-m-d'),
            'total_score' => 0,
            'interpretasi' => '',
            'keterangan' => '',
            'nama_dokter' => 'Dokter Pemeriksa'
        ];
        $has_srq_data = false;
        
        // Inisialisasi array jawaban kosong
        for ($i = 1; $i <= 29; $i++) {
            $data_srq["q{$i}"] = 'T';
        }
    } else {
        $data_srq = $query_srq->fetch_assoc();
        $has_srq_data = true;
    }

} catch (Exception $e) {
    exit('<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>');
}

// Daftar pertanyaan SRQ-29
$questions = [
    1 => "Apakah Anda sering merasa sakit kepala?",
    2 => "Apakah nafsu makan Anda buruk?",
    3 => "Apakah tidur Anda tidak nyenyak?",
    4 => "Apakah Anda mudah ketakutan?",
    5 => "Apakah tangan Anda gemetar?",
    6 => "Apakah Anda merasa gugup, tegang, atau cemas?",
    7 => "Apakah pencernaan Anda terganggu?",
    8 => "Apakah Anda sulit berpikir jernih?",
    9 => "Apakah Anda merasa tidak bahagia?",
    10 => "Apakah Anda lebih banyak menangis daripada biasanya?",
    11 => "Apakah Anda sulit menikmati kegiatan sehari-hari?",
    12 => "Apakah Anda sulit mengambil keputusan?",
    13 => "Apakah pekerjaan sehari-hari Anda terbengkalai?",
    14 => "Apakah Anda tidak mampu berperan dalam kehidupan?",
    15 => "Apakah Anda kehilangan minat terhadap berbagai hal?",
    16 => "Apakah Anda merasa tidak berharga?",
    17 => "Apakah Anda pernah berpikir untuk mengakhiri hidup?",
    18 => "Apakah Anda merasa lelah sepanjang waktu?",
    19 => "Apakah Anda merasa tidak nyaman pada perut?",
    20 => "Apakah Anda mudah lelah?",
    21 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain untuk meringankan perasaan tersebut?",
    22 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain lebih banyak dari biasanya?",
    23 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang penggunaan obat penenang, obat tidur, analgesik, atau obat lain tersebut?",
    24 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    25 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol (bir, anggur, minuman keras)?",
    26 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol lebih banyak dari biasanya?",
    27 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?",
    28 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    29 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?"
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hasil Screening SRQ-29 - <?= htmlspecialchars($nama_pasien) ?> (<?= htmlspecialchars($no_rekam_medis) ?>)</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* RESET STYLE */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', 'Helvetica Neue', Arial, sans-serif;
            font-size: 12pt;
            width: 100%;
            margin: 0;
            padding: 20px;
            line-height: 1.5;
            color: #333;
            background: #f5f5f5;
        }
        
        /* KONTAINER UTAMA */
        .container {
            width: 100%;
            max-width: 1000px;
            margin: 0 auto;
            padding: 0;
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        /* HEADER */
        .header {
            width: 100%;
            padding: 20px;
            background-color: #1e5799;
            color: white;
            text-align: center;
        }
        
        .header h1 {
            font-size: 20pt;
            margin-bottom: 5px;
            font-weight: 600;
        }
        
        .header h2 {
            font-size: 14pt;
            font-weight: 400;
            opacity: 0.9;
        }
        
        /* INFORMASI PASIEN */
        .patient-info {
            padding: 20px;
            background-color: #f8f9fa;
            border-bottom: 1px solid #e1e8ed;
        }
        
        .patient-info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }
        
        .patient-info-item {
            display: flex;
            margin-bottom: 5px;
        }
        
        .info-label {
            font-weight: 600;
            width: 40%;
            color: #555;
        }
        
        .info-value {
            width: 60%;
            font-weight: 500;
        }
        
        /* CONTENT */
        .content {
            padding: 20px;
        }
        
        /* SECTION TITLE */
        .section-title {
            margin-top: 20px;
            margin-bottom: 15px;
            font-size: 16pt;
            font-weight: 600;
            color: #1e5799;
            border-bottom: 2px solid #1e5799;
            padding-bottom: 5px;
        }
        
        /* SCORE SUMMARY */
        .score-summary {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .score-item {
            background-color: #f8f9fa;
            border-radius: 5px;
            padding: 15px;
            border-left: 3px solid #1e5799;
        }
        
        .score-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 5px;
            font-size: 12pt;
        }
        
        .score-value {
            font-size: 14pt;
            font-weight: 500;
        }
        
        .score-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-weight: bold;
            color: white;
            margin-left: 10px;
        }
        
        .score-low {
            background-color: #28a745;
        }
        
        .score-medium {
            background-color: #ffc107;
            color: #212529;
        }
        
        .score-high {
            background-color: #dc3545;
        }
        
        /* QUESTIONS GRID */
        .questions-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .question-row {
            display: flex;
            align-items: center;
            padding: 10px 15px;
            background-color: #f8f9fa;
            border-radius: 5px;
            border-left: 3px solid #1e5799;
        }
        
        .question-number {
            width: 30px;
            height: 30px;
            background-color: #1e5799;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 15px;
            flex-shrink: 0;
        }
        
        .question-text {
            flex: 1;
            font-weight: 500;
            color: #333;
        }
        
        .answer-indicator {
            margin-left: 15px;
            flex-shrink: 0;
        }
        
        .answer-yes {
            color: #dc3545;
            font-weight: bold;
        }
        
        .answer-no {
            color: #28a745;
            font-weight: bold;
        }
        
        /* KETERANGAN BOX */
        .keterangan-box {
            background-color: #f8f9fa;
            border: 1px solid #e1e8ed;
            border-left: 3px solid #1e5799;
            border-radius: 5px;
            padding: 15px;
            margin: 20px 0;
        }
        
        .keterangan-box .keterangan-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 10px;
            font-size: 14pt;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .keterangan-box .keterangan-text {
            font-size: 12pt;
            line-height: 1.6;
            white-space: pre-wrap;
        }
        
        .keterangan-textarea {
            width: 100%;
            min-height: 100px;
            padding: 10px;
            border: 1px solid #ced4da;
            border-radius: 4px;
            font-family: inherit;
            font-size: 12pt;
            line-height: 1.6;
            resize: vertical;
        }
        
        .edit-btn, .save-btn, .cancel-btn {
            padding: 5px 10px;
            font-size: 10pt;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            margin-left: 5px;
        }
        
        .edit-btn {
            background-color: #17a2b8;
            color: white;
        }
        
        .edit-btn:hover {
            background-color: #138496;
        }
        
        .save-btn {
            background-color: #28a745;
            color: white;
        }
        
        .save-btn:hover {
            background-color: #218838;
        }
        
        .cancel-btn {
            background-color: #6c757d;
            color: white;
        }
        
        .cancel-btn:hover {
            background-color: #5a6268;
        }
        
        .edit-mode {
            display: none;
        }
        
        .view-mode {
            display: block;
        }
        
        /* EMPTY MESSAGE */
        .empty-message {
            text-align: center;
            padding: 30px;
            color: #666;
        }
        
        .empty-message h3 {
            margin-bottom: 10px;
            color: #1e5799;
        }
        
        /* FOOTER */
        .footer {
            padding: 15px 20px;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .footer-info {
            font-size: 10pt;
            color: #666;
        }
        
        /* TOMBOL TUTUP KHUSUS UNTUK POPUP */
        .popup-close-container {
            padding: 15px 20px;
            text-align: center;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
        }
        
        .popup-close-btn {
            padding: 8px 16px;
            background-color: #6c757d;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12pt;
        }
        
        .popup-close-btn:hover {
            background-color: #5a6268;
        }
        
        /* NOTIFICATION */
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 15px 20px;
            border-radius: 5px;
            color: white;
            font-weight: 500;
            z-index: 1000;
            display: none;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .notification.success {
            background-color: #28a745;
        }
        
        .notification.error {
            background-color: #dc3545;
        }
        
        /* STYLE KHUSUS UNTUK TAMPILAN DI POPUP */
        body.popup-mode {
            padding: 10px;
            background: white;
        }
        
        .popup-mode .container {
            box-shadow: none;
            border-radius: 0;
        }
    </style>
</head>
<body class="popup-mode">
    <div class="container">
        <div class="header">
            <h1>HASIL SCREENING SRQ-29</h1>
            <h2>Self Reporting Questionnaire 29</h2>
        </div>
        
        <div class="patient-info">
            <div class="patient-info-grid">
                <div class="patient-info-item">
                    <div class="info-label">Nama</div>
                    <div class="info-value"><?= htmlspecialchars($nama_pasien) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">No. RM</div>
                    <div class="info-value"><?= htmlspecialchars($no_rekam_medis) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Umur/Jenis Kelamin</div>
                    <div class="info-value"><?= htmlspecialchars($umur) ?> / <?= htmlspecialchars($jenis_kelamin) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal MCU</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($registrasi['tanggal'])) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Instansi/Perusahaan</div>
                    <div class="info-value"><?= htmlspecialchars($perusahaan) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal Screening</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($data_srq['tanggal_screening'])) ?></div>
                </div>
            </div>
        </div>
        
        <div class="content">
            <?php if (!$has_srq_data): ?>
                <div class="empty-message">
                    <h3>Belum Ada Data Hasil Screening SRQ-29</h3>
                    <p>Data hasil screening SRQ-29 untuk pasien ini belum tersedia.</p>
                </div>
            <?php else: ?>
                <div class="section-title">RINGKASAN HASIL SCREENING</div>
                
                <div class="score-summary">
                    <div class="score-item">
                        <div class="score-label">Total Skor</div>
                        <div class="score-value">
                            <?= htmlspecialchars($data_srq['total_score']) ?>
                            <?php
                            $score = $data_srq['total_score'] ?? 0;
                            $interpretasi = $data_srq['interpretasi'] ?? '';
                            if (empty($interpretasi)) {
                                if ($score >= 6) {
                                    $interpretasi = 'Risiko Tinggi';
                                    $score_class = 'score-high';
                                } elseif ($score >= 3) {
                                    $interpretasi = 'Risiko Sedang';
                                    $score_class = 'score-medium';
                                } else {
                                    $interpretasi = 'Risiko Rendah';
                                    $score_class = 'score-low';
                                }
                            } else {
                                $score_class = ($interpretasi == 'Risiko Tinggi') ? 'score-high' : 
                                              (($interpretasi == 'Risiko Sedang') ? 'score-medium' : 'score-low');
                            }
                            ?>
                            <span class="score-badge <?= $score_class ?>"><?= htmlspecialchars($interpretasi) ?></span>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Jawaban "Ya"</div>
                        <div class="score-value">
                            <?php
                            $yes_count = 0;
                            for ($i = 1; $i <= 29; $i++) {
                                if (($data_srq["q{$i}"] ?? 'T') == 'Y') {
                                    $yes_count++;
                                }
                            }
                            echo $yes_count . ' dari 29 pertanyaan';
                            ?>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Dokter Pemeriksa</div>
                        <div class="score-value"><?= htmlspecialchars($data_srq['nama_dokter']) ?></div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Interpretasi Skor</div>
                        <div class="score-value">
                            <small>
                                0-2: Risiko Rendah<br>
                                3-5: Risiko Sedang<br>
                                6+: Risiko Tinggi
                            </small>
                        </div>
                    </div>
                </div>
                
                <div class="section-title">DAFTAR PERTANYAAN DAN JAWABAN</div>
                
                <div class="questions-grid">
                    <?php for ($i = 1; $i <= 29; $i++): 
                        $answer = $data_srq["q{$i}"] ?? 'T';
                        $is_yes = $answer === 'Y';
                        $question_text = $questions[$i] ?? "Pertanyaan $i";
                    ?>
                    <div class="question-row">
                        <div class="question-number"><?= $i ?></div>
                        <div class="question-text"><?= htmlspecialchars($question_text) ?></div>
                        <div class="answer-indicator">
                            <?php if ($is_yes): ?>
                                <span class="answer-yes"><i class="fas fa-check-circle"></i> Ya</span>
                            <?php else: ?>
                                <span class="answer-no"><i class="fas fa-times-circle"></i> Tidak</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endfor; ?>
                </div>
                
                <div class="keterangan-box">
                    <div class="keterangan-label">
                        KETERANGAN / KESIMPULAN
                        <div class="view-mode">
                            <button class="edit-btn" onclick="editKeterangan()">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                        </div>
                        <div class="edit-mode">
                            <button class="save-btn" onclick="saveKeterangan()">
                                <i class="fas fa-save"></i> Simpan
                            </button>
                            <button class="cancel-btn" onclick="cancelEdit()">
                                <i class="fas fa-times"></i> Batal
                            </button>
                        </div>
                    </div>
                    <div class="keterangan-text view-mode" id="keteranganText"><?= htmlspecialchars($data_srq['keterangan']) ?></div>
                    <textarea class="keterangan-textarea edit-mode" id="keteranganTextarea"><?= htmlspecialchars($data_srq['keterangan']) ?></textarea>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="footer">
            <div class="footer-info">
                Dokter Pemeriksa: <?= htmlspecialchars($data_srq['nama_dokter']) ?>
            </div>
        </div>
        
        <!-- TOMBOL TUTUP KHUSUS UNTUK POPUP -->
        <div class="popup-close-container">
            <button onclick="closePopup()" class="popup-close-btn">
                <i class="fas fa-times mr-1"></i> Tutup Pemeriksaan
            </button>
        </div>
    </div>
    
    <div class="notification" id="notification"></div>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        let originalKeterangan = '';
        
        function editKeterangan() {
            originalKeterangan = $('#keteranganText').text();
            $('#keteranganText').hide();
            $('.view-mode').hide();
            $('#keteranganTextarea').show();
            $('.edit-mode').show();
            $('#keteranganTextarea').focus();
        }
        
        function cancelEdit() {
            $('#keteranganTextarea').val(originalKeterangan);
            $('#keteranganTextarea').hide();
            $('.edit-mode').hide();
            $('#keteranganText').show();
            $('.view-mode').show();
        }
        
        function saveKeterangan() {
            const keterangan = $('#keteranganTextarea').val();
            const srqId = <?= $data_srq['id'] ?>;
            
            $.ajax({
                url: 'update_srq_keterangan.php',
                type: 'POST',
                data: {
                    srq_id: srqId,
                    keterangan: keterangan
                },
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        $('#keteranganText').text(keterangan);
                        $('#keteranganTextarea').hide();
                        $('.edit-mode').hide();
                        $('#keteranganText').show();
                        $('.view-mode').show();
                        showNotification('Keterangan berhasil diperbarui', 'success');
                    } else {
                        showNotification('Gagal memperbarui keterangan: ' + response.message, 'error');
                    }
                },
                error: function() {
                    showNotification('Terjadi kesalahan saat memperbarui keterangan', 'error');
                }
            });
        }
        
        function showNotification(message, type) {
            const notification = $('#notification');
            notification.text(message);
            notification.removeClass('success error').addClass(type);
            notification.fadeIn();
            
            setTimeout(function() {
                notification.fadeOut();
            }, 3000);
        }
        
        // Handle Enter key in textarea
        $('#keteranganTextarea').on('keydown', function(e) {
            if (e.ctrlKey && e.keyCode === 13) {
                e.preventDefault();
                saveKeterangan();
            }
        });
        
        // Fungsi untuk menutup popup (komunikasi dengan parent window)
        function closePopup() {
            if (window.parent && window.parent.closePopup) {
                window.parent.closePopup();
            } else {
                // Fallback jika diakses langsung
                window.close();
            }
        }
        
        // Deteksi jika diakses dalam iframe
        if (window !== window.top) {
            // Diakses dalam iframe, sembunyikan tombol close default
            $('.popup-close-container').show();
        } else {
            // Diakses langsung, sembunyikan tombol close popup
            $('.popup-close-container').hide();
        }
    </script>
</body>
</html><?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include '../conf/koneksi.php';

// Ambil parameter yang dibutuhkan
$registrasi_mcu_id = $_GET['registrasi_mcu_id'] ?? null;
$no_rkm_medis = $_GET['no_rkm_medis'] ?? null;

// Validasi parameter
if (empty($registrasi_mcu_id) || empty($no_rkm_medis)) {
    die('<div class="alert alert-danger">ID Registrasi MCU tidak valid</div>');
}

try {
    // Get registration and patient data
    $query_registrasi = $koneksi->query("
        SELECT r.*, p.*, 
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE r.id = '$registrasi_mcu_id'
        LIMIT 1
    ");
    
    if (!$query_registrasi) {
        throw new Exception("Error query registrasi");
    }
    
    if ($query_registrasi->num_rows === 0) {
        throw new Exception("Data registrasi tidak ditemukan");
    }
    
    $registrasi = $query_registrasi->fetch_assoc();
    $pasien = $registrasi;
    $no_rekam_medis = $registrasi['no_rkm_medis'] ?? 'N/A';
    $nama_pasien = $registrasi['nm_pasien'] ?? 'N/A';
    $jenis_kelamin = ($registrasi['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
    $umur = ($registrasi['umur'] ?? '0') . ' tahun';
    $perusahaan = !empty($registrasi['perusahaan']) ? $registrasi['perusahaan'] : '-';

    // Get SRQ-29 results for this registration
    $query_srq = $koneksi->query("
        SELECT s.*, d.nama as nama_dokter
        FROM srq29 s
        LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
        WHERE s.registrasi_mcu_id = '$registrasi_mcu_id'
        LIMIT 1
    ");

    if (!$query_srq) {
        throw new Exception("Error query SRQ-29");
    }

    if ($query_srq->num_rows === 0) {
        // Jika tidak ada hasil SRQ-29, tetap tampilkan data pasien dengan pesan
        $data_srq = [
            'id' => 0,
            'tanggal_screening' => date('Y-m-d'),
            'total_score' => 0,
            'interpretasi' => '',
            'keterangan' => '',
            'nama_dokter' => 'Dokter Pemeriksa'
        ];
        $has_srq_data = false;
        
        // Inisialisasi array jawaban kosong
        for ($i = 1; $i <= 29; $i++) {
            $data_srq["q{$i}"] = 'T';
        }
    } else {
        $data_srq = $query_srq->fetch_assoc();
        $has_srq_data = true;
    }

} catch (Exception $e) {
    exit('<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>');
}

// Daftar pertanyaan SRQ-29
$questions = [
    1 => "Apakah Anda sering merasa sakit kepala?",
    2 => "Apakah nafsu makan Anda buruk?",
    3 => "Apakah tidur Anda tidak nyenyak?",
    4 => "Apakah Anda mudah ketakutan?",
    5 => "Apakah tangan Anda gemetar?",
    6 => "Apakah Anda merasa gugup, tegang, atau cemas?",
    7 => "Apakah pencernaan Anda terganggu?",
    8 => "Apakah Anda sulit berpikir jernih?",
    9 => "Apakah Anda merasa tidak bahagia?",
    10 => "Apakah Anda lebih banyak menangis daripada biasanya?",
    11 => "Apakah Anda sulit menikmati kegiatan sehari-hari?",
    12 => "Apakah Anda sulit mengambil keputusan?",
    13 => "Apakah pekerjaan sehari-hari Anda terbengkalai?",
    14 => "Apakah Anda tidak mampu berperan dalam kehidupan?",
    15 => "Apakah Anda kehilangan minat terhadap berbagai hal?",
    16 => "Apakah Anda merasa tidak berharga?",
    17 => "Apakah Anda pernah berpikir untuk mengakhiri hidup?",
    18 => "Apakah Anda merasa lelah sepanjang waktu?",
    19 => "Apakah Anda merasa tidak nyaman pada perut?",
    20 => "Apakah Anda mudah lelah?",
    21 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain untuk meringankan perasaan tersebut?",
    22 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain lebih banyak dari biasanya?",
    23 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang penggunaan obat penenang, obat tidur, analgesik, atau obat lain tersebut?",
    24 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    25 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol (bir, anggur, minuman keras)?",
    26 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol lebih banyak dari biasanya?",
    27 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?",
    28 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    29 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?"
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hasil Screening SRQ-29 - <?= htmlspecialchars($nama_pasien) ?> (<?= htmlspecialchars($no_rekam_medis) ?>)</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* RESET STYLE */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', 'Helvetica Neue', Arial, sans-serif;
            font-size: 12pt;
            width: 100%;
            margin: 0;
            padding: 20px;
            line-height: 1.5;
            color: #333;
            background: #f5f5f5;
        }
        
        /* KONTAINER UTAMA */
        .container {
            width: 100%;
            max-width: 1000px;
            margin: 0 auto;
            padding: 0;
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        /* HEADER */
        .header {
            width: 100%;
            padding: 20px;
            background-color: #1e5799;
            color: white;
            text-align: center;
        }
        
        .header h1 {
            font-size: 20pt;
            margin-bottom: 5px;
            font-weight: 600;
        }
        
        .header h2 {
            font-size: 14pt;
            font-weight: 400;
            opacity: 0.9;
        }
        
        /* INFORMASI PASIEN */
        .patient-info {
            padding: 20px;
            background-color: #f8f9fa;
            border-bottom: 1px solid #e1e8ed;
        }
        
        .patient-info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }
        
        .patient-info-item {
            display: flex;
            margin-bottom: 5px;
        }
        
        .info-label {
            font-weight: 600;
            width: 40%;
            color: #555;
        }
        
        .info-value {
            width: 60%;
            font-weight: 500;
        }
        
        /* CONTENT */
        .content {
            padding: 20px;
        }
        
        /* SECTION TITLE */
        .section-title {
            margin-top: 20px;
            margin-bottom: 15px;
            font-size: 16pt;
            font-weight: 600;
            color: #1e5799;
            border-bottom: 2px solid #1e5799;
            padding-bottom: 5px;
        }
        
        /* SCORE SUMMARY */
        .score-summary {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .score-item {
            background-color: #f8f9fa;
            border-radius: 5px;
            padding: 15px;
            border-left: 3px solid #1e5799;
        }
        
        .score-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 5px;
            font-size: 12pt;
        }
        
        .score-value {
            font-size: 14pt;
            font-weight: 500;
        }
        
        .score-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-weight: bold;
            color: white;
            margin-left: 10px;
        }
        
        .score-low {
            background-color: #28a745;
        }
        
        .score-medium {
            background-color: #ffc107;
            color: #212529;
        }
        
        .score-high {
            background-color: #dc3545;
        }
        
        /* QUESTIONS GRID */
        .questions-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .question-row {
            display: flex;
            align-items: center;
            padding: 10px 15px;
            background-color: #f8f9fa;
            border-radius: 5px;
            border-left: 3px solid #1e5799;
        }
        
        .question-number {
            width: 30px;
            height: 30px;
            background-color: #1e5799;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 15px;
            flex-shrink: 0;
        }
        
        .question-text {
            flex: 1;
            font-weight: 500;
            color: #333;
        }
        
        .answer-indicator {
            margin-left: 15px;
            flex-shrink: 0;
        }
        
        .answer-yes {
            color: #dc3545;
            font-weight: bold;
        }
        
        .answer-no {
            color: #28a745;
            font-weight: bold;
        }
        
        /* KETERANGAN BOX */
        .keterangan-box {
            background-color: #f8f9fa;
            border: 1px solid #e1e8ed;
            border-left: 3px solid #1e5799;
            border-radius: 5px;
            padding: 15px;
            margin: 20px 0;
        }
        
        .keterangan-box .keterangan-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 10px;
            font-size: 14pt;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .keterangan-box .keterangan-text {
            font-size: 12pt;
            line-height: 1.6;
            white-space: pre-wrap;
        }
        
        .keterangan-textarea {
            width: 100%;
            min-height: 100px;
            padding: 10px;
            border: 1px solid #ced4da;
            border-radius: 4px;
            font-family: inherit;
            font-size: 12pt;
            line-height: 1.6;
            resize: vertical;
        }
        
        .edit-btn, .save-btn, .cancel-btn {
            padding: 5px 10px;
            font-size: 10pt;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            margin-left: 5px;
        }
        
        .edit-btn {
            background-color: #17a2b8;
            color: white;
        }
        
        .edit-btn:hover {
            background-color: #138496;
        }
        
        .save-btn {
            background-color: #28a745;
            color: white;
        }
        
        .save-btn:hover {
            background-color: #218838;
        }
        
        .cancel-btn {
            background-color: #6c757d;
            color: white;
        }
        
        .cancel-btn:hover {
            background-color: #5a6268;
        }
        
        .edit-mode {
            display: none;
        }
        
        .view-mode {
            display: block;
        }
        
        /* EMPTY MESSAGE */
        .empty-message {
            text-align: center;
            padding: 30px;
            color: #666;
        }
        
        .empty-message h3 {
            margin-bottom: 10px;
            color: #1e5799;
        }
        
        /* FOOTER */
        .footer {
            padding: 15px 20px;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .footer-info {
            font-size: 10pt;
            color: #666;
        }
        
        /* TOMBOL TUTUP KHUSUS UNTUK POPUP */
        .popup-close-container {
            padding: 15px 20px;
            text-align: center;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
        }
        
        .popup-close-btn {
            padding: 8px 16px;
            background-color: #6c757d;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12pt;
        }
        
        .popup-close-btn:hover {
            background-color: #5a6268;
        }
        
        /* NOTIFICATION */
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 15px 20px;
            border-radius: 5px;
            color: white;
            font-weight: 500;
            z-index: 1000;
            display: none;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .notification.success {
            background-color: #28a745;
        }
        
        .notification.error {
            background-color: #dc3545;
        }
        
        /* STYLE KHUSUS UNTUK TAMPILAN DI POPUP */
        body.popup-mode {
            padding: 10px;
            background: white;
        }
        
        .popup-mode .container {
            box-shadow: none;
            border-radius: 0;
        }
    </style>
</head>
<body class="popup-mode">
    <div class="container">
        <div class="header">
            <h1>HASIL SCREENING SRQ-29</h1>
            <h2>Self Reporting Questionnaire 29</h2>
        </div>
        
        <div class="patient-info">
            <div class="patient-info-grid">
                <div class="patient-info-item">
                    <div class="info-label">Nama</div>
                    <div class="info-value"><?= htmlspecialchars($nama_pasien) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">No. RM</div>
                    <div class="info-value"><?= htmlspecialchars($no_rekam_medis) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Umur/Jenis Kelamin</div>
                    <div class="info-value"><?= htmlspecialchars($umur) ?> / <?= htmlspecialchars($jenis_kelamin) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal MCU</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($registrasi['tanggal'])) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Instansi/Perusahaan</div>
                    <div class="info-value"><?= htmlspecialchars($perusahaan) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal Screening</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($data_srq['tanggal_screening'])) ?></div>
                </div>
            </div>
        </div>
        
        <div class="content">
            <?php if (!$has_srq_data): ?>
                <div class="empty-message">
                    <h3>Belum Ada Data Hasil Screening SRQ-29</h3>
                    <p>Data hasil screening SRQ-29 untuk pasien ini belum tersedia.</p>
                </div>
            <?php else: ?>
                <div class="section-title">RINGKASAN HASIL SCREENING</div>
                
                <div class="score-summary">
                    <div class="score-item">
                        <div class="score-label">Total Skor</div>
                        <div class="score-value">
                            <?= htmlspecialchars($data_srq['total_score']) ?>
                            <?php
                            $score = $data_srq['total_score'] ?? 0;
                            $interpretasi = $data_srq['interpretasi'] ?? '';
                            if (empty($interpretasi)) {
                                if ($score >= 6) {
                                    $interpretasi = 'Risiko Tinggi';
                                    $score_class = 'score-high';
                                } elseif ($score >= 3) {
                                    $interpretasi = 'Risiko Sedang';
                                    $score_class = 'score-medium';
                                } else {
                                    $interpretasi = 'Risiko Rendah';
                                    $score_class = 'score-low';
                                }
                            } else {
                                $score_class = ($interpretasi == 'Risiko Tinggi') ? 'score-high' : 
                                              (($interpretasi == 'Risiko Sedang') ? 'score-medium' : 'score-low');
                            }
                            ?>
                            <span class="score-badge <?= $score_class ?>"><?= htmlspecialchars($interpretasi) ?></span>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Jawaban "Ya"</div>
                        <div class="score-value">
                            <?php
                            $yes_count = 0;
                            for ($i = 1; $i <= 29; $i++) {
                                if (($data_srq["q{$i}"] ?? 'T') == 'Y') {
                                    $yes_count++;
                                }
                            }
                            echo $yes_count . ' dari 29 pertanyaan';
                            ?>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Dokter Pemeriksa</div>
                        <div class="score-value"><?= htmlspecialchars($data_srq['nama_dokter']) ?></div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Interpretasi Skor</div>
                        <div class="score-value">
                            <small>
                                0-2: Risiko Rendah<br>
                                3-5: Risiko Sedang<br>
                                6+: Risiko Tinggi
                            </small>
                        </div>
                    </div>
                </div>
                
                <div class="section-title">DAFTAR PERTANYAAN DAN JAWABAN</div>
                
                <div class="questions-grid">
                    <?php for ($i = 1; $i <= 29; $i++): 
                        $answer = $data_srq["q{$i}"] ?? 'T';
                        $is_yes = $answer === 'Y';
                        $question_text = $questions[$i] ?? "Pertanyaan $i";
                    ?>
                    <div class="question-row">
                        <div class="question-number"><?= $i ?></div>
                        <div class="question-text"><?= htmlspecialchars($question_text) ?></div>
                        <div class="answer-indicator">
                            <?php if ($is_yes): ?>
                                <span class="answer-yes"><i class="fas fa-check-circle"></i> Ya</span>
                            <?php else: ?>
                                <span class="answer-no"><i class="fas fa-times-circle"></i> Tidak</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endfor; ?>
                </div>
                
                <div class="keterangan-box">
                    <div class="keterangan-label">
                        KETERANGAN / KESIMPULAN
                        <div class="view-mode">
                            <button class="edit-btn" onclick="editKeterangan()">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                        </div>
                        <div class="edit-mode">
                            <button class="save-btn" onclick="saveKeterangan()">
                                <i class="fas fa-save"></i> Simpan
                            </button>
                            <button class="cancel-btn" onclick="cancelEdit()">
                                <i class="fas fa-times"></i> Batal
                            </button>
                        </div>
                    </div>
                    <div class="keterangan-text view-mode" id="keteranganText"><?= htmlspecialchars($data_srq['keterangan']) ?></div>
                    <textarea class="keterangan-textarea edit-mode" id="keteranganTextarea"><?= htmlspecialchars($data_srq['keterangan']) ?></textarea>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="footer">
            <div class="footer-info">
                Dokter Pemeriksa: <?= htmlspecialchars($data_srq['nama_dokter']) ?>
            </div>
        </div>
        
        <!-- TOMBOL TUTUP KHUSUS UNTUK POPUP -->
        <div class="popup-close-container">
            <button onclick="closePopup()" class="popup-close-btn">
                <i class="fas fa-times mr-1"></i> Tutup Pemeriksaan
            </button>
        </div>
    </div>
    
    <div class="notification" id="notification"></div>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        let originalKeterangan = '';
        
        function editKeterangan() {
            originalKeterangan = $('#keteranganText').text();
            $('#keteranganText').hide();
            $('.view-mode').hide();
            $('#keteranganTextarea').show();
            $('.edit-mode').show();
            $('#keteranganTextarea').focus();
        }
        
        function cancelEdit() {
            $('#keteranganTextarea').val(originalKeterangan);
            $('#keteranganTextarea').hide();
            $('.edit-mode').hide();
            $('#keteranganText').show();
            $('.view-mode').show();
        }
        
        function saveKeterangan() {
            const keterangan = $('#keteranganTextarea').val();
            const srqId = <?= $data_srq['id'] ?>;
            
            $.ajax({
                url: 'update_srq_keterangan.php',
                type: 'POST',
                data: {
                    srq_id: srqId,
                    keterangan: keterangan
                },
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        $('#keteranganText').text(keterangan);
                        $('#keteranganTextarea').hide();
                        $('.edit-mode').hide();
                        $('#keteranganText').show();
                        $('.view-mode').show();
                        showNotification('Keterangan berhasil diperbarui', 'success');
                    } else {
                        showNotification('Gagal memperbarui keterangan: ' + response.message, 'error');
                    }
                },
                error: function() {
                    showNotification('Terjadi kesalahan saat memperbarui keterangan', 'error');
                }
            });
        }
        
        function showNotification(message, type) {
            const notification = $('#notification');
            notification.text(message);
            notification.removeClass('success error').addClass(type);
            notification.fadeIn();
            
            setTimeout(function() {
                notification.fadeOut();
            }, 3000);
        }
        
        // Handle Enter key in textarea
        $('#keteranganTextarea').on('keydown', function(e) {
            if (e.ctrlKey && e.keyCode === 13) {
                e.preventDefault();
                saveKeterangan();
            }
        });
        
        // Fungsi untuk menutup popup (komunikasi dengan parent window)
        function closePopup() {
            if (window.parent && window.parent.closePopup) {
                window.parent.closePopup();
            } else {
                // Fallback jika diakses langsung
                window.close();
            }
        }
        
        // Deteksi jika diakses dalam iframe
        if (window !== window.top) {
            // Diakses dalam iframe, sembunyikan tombol close default
            $('.popup-close-container').show();
        } else {
            // Diakses langsung, sembunyikan tombol close popup
            $('.popup-close-container').hide();
        }
    </script>
</body>
</html><?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include '../conf/koneksi.php';

// Ambil parameter yang dibutuhkan
$registrasi_mcu_id = $_GET['registrasi_mcu_id'] ?? null;
$no_rkm_medis = $_GET['no_rkm_medis'] ?? null;

// Validasi parameter
if (empty($registrasi_mcu_id) || empty($no_rkm_medis)) {
    die('<div class="alert alert-danger">ID Registrasi MCU tidak valid</div>');
}

try {
    // Get registration and patient data
    $query_registrasi = $koneksi->query("
        SELECT r.*, p.*, 
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE r.id = '$registrasi_mcu_id'
        LIMIT 1
    ");
    
    if (!$query_registrasi) {
        throw new Exception("Error query registrasi");
    }
    
    if ($query_registrasi->num_rows === 0) {
        throw new Exception("Data registrasi tidak ditemukan");
    }
    
    $registrasi = $query_registrasi->fetch_assoc();
    $pasien = $registrasi;
    $no_rekam_medis = $registrasi['no_rkm_medis'] ?? 'N/A';
    $nama_pasien = $registrasi['nm_pasien'] ?? 'N/A';
    $jenis_kelamin = ($registrasi['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
    $umur = ($registrasi['umur'] ?? '0') . ' tahun';
    $perusahaan = !empty($registrasi['perusahaan']) ? $registrasi['perusahaan'] : '-';

    // Get SRQ-29 results for this registration
    $query_srq = $koneksi->query("
        SELECT s.*, d.nama as nama_dokter
        FROM srq29 s
        LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
        WHERE s.registrasi_mcu_id = '$registrasi_mcu_id'
        LIMIT 1
    ");

    if (!$query_srq) {
        throw new Exception("Error query SRQ-29");
    }

    if ($query_srq->num_rows === 0) {
        // Jika tidak ada hasil SRQ-29, tetap tampilkan data pasien dengan pesan
        $data_srq = [
            'id' => 0,
            'tanggal_screening' => date('Y-m-d'),
            'total_score' => 0,
            'interpretasi' => '',
            'keterangan' => '',
            'nama_dokter' => 'Dokter Pemeriksa'
        ];
        $has_srq_data = false;
        
        // Inisialisasi array jawaban kosong
        for ($i = 1; $i <= 29; $i++) {
            $data_srq["q{$i}"] = 'T';
        }
    } else {
        $data_srq = $query_srq->fetch_assoc();
        $has_srq_data = true;
    }

} catch (Exception $e) {
    exit('<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>');
}

// Daftar pertanyaan SRQ-29
$questions = [
    1 => "Apakah Anda sering merasa sakit kepala?",
    2 => "Apakah nafsu makan Anda buruk?",
    3 => "Apakah tidur Anda tidak nyenyak?",
    4 => "Apakah Anda mudah ketakutan?",
    5 => "Apakah tangan Anda gemetar?",
    6 => "Apakah Anda merasa gugup, tegang, atau cemas?",
    7 => "Apakah pencernaan Anda terganggu?",
    8 => "Apakah Anda sulit berpikir jernih?",
    9 => "Apakah Anda merasa tidak bahagia?",
    10 => "Apakah Anda lebih banyak menangis daripada biasanya?",
    11 => "Apakah Anda sulit menikmati kegiatan sehari-hari?",
    12 => "Apakah Anda sulit mengambil keputusan?",
    13 => "Apakah pekerjaan sehari-hari Anda terbengkalai?",
    14 => "Apakah Anda tidak mampu berperan dalam kehidupan?",
    15 => "Apakah Anda kehilangan minat terhadap berbagai hal?",
    16 => "Apakah Anda merasa tidak berharga?",
    17 => "Apakah Anda pernah berpikir untuk mengakhiri hidup?",
    18 => "Apakah Anda merasa lelah sepanjang waktu?",
    19 => "Apakah Anda merasa tidak nyaman pada perut?",
    20 => "Apakah Anda mudah lelah?",
    21 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain untuk meringankan perasaan tersebut?",
    22 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain lebih banyak dari biasanya?",
    23 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang penggunaan obat penenang, obat tidur, analgesik, atau obat lain tersebut?",
    24 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    25 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol (bir, anggur, minuman keras)?",
    26 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol lebih banyak dari biasanya?",
    27 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?",
    28 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    29 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?"
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hasil Screening SRQ-29 - <?= htmlspecialchars($nama_pasien) ?> (<?= htmlspecialchars($no_rekam_medis) ?>)</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* RESET STYLE */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', 'Helvetica Neue', Arial, sans-serif;
            font-size: 12pt;
            width: 100%;
            margin: 0;
            padding: 20px;
            line-height: 1.5;
            color: #333;
            background: #f5f5f5;
        }
        
        /* KONTAINER UTAMA */
        .container {
            width: 100%;
            max-width: 1000px;
            margin: 0 auto;
            padding: 0;
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        /* HEADER */
        .header {
            width: 100%;
            padding: 20px;
            background-color: #1e5799;
            color: white;
            text-align: center;
        }
        
        .header h1 {
            font-size: 20pt;
            margin-bottom: 5px;
            font-weight: 600;
        }
        
        .header h2 {
            font-size: 14pt;
            font-weight: 400;
            opacity: 0.9;
        }
        
        /* INFORMASI PASIEN */
        .patient-info {
            padding: 20px;
            background-color: #f8f9fa;
            border-bottom: 1px solid #e1e8ed;
        }
        
        .patient-info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }
        
        .patient-info-item {
            display: flex;
            margin-bottom: 5px;
        }
        
        .info-label {
            font-weight: 600;
            width: 40%;
            color: #555;
        }
        
        .info-value {
            width: 60%;
            font-weight: 500;
        }
        
        /* CONTENT */
        .content {
            padding: 20px;
        }
        
        /* SECTION TITLE */
        .section-title {
            margin-top: 20px;
            margin-bottom: 15px;
            font-size: 16pt;
            font-weight: 600;
            color: #1e5799;
            border-bottom: 2px solid #1e5799;
            padding-bottom: 5px;
        }
        
        /* SCORE SUMMARY */
        .score-summary {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .score-item {
            background-color: #f8f9fa;
            border-radius: 5px;
            padding: 15px;
            border-left: 3px solid #1e5799;
        }
        
        .score-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 5px;
            font-size: 12pt;
        }
        
        .score-value {
            font-size: 14pt;
            font-weight: 500;
        }
        
        .score-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-weight: bold;
            color: white;
            margin-left: 10px;
        }
        
        .score-low {
            background-color: #28a745;
        }
        
        .score-medium {
            background-color: #ffc107;
            color: #212529;
        }
        
        .score-high {
            background-color: #dc3545;
        }
        
        /* QUESTIONS GRID */
        .questions-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .question-row {
            display: flex;
            align-items: center;
            padding: 10px 15px;
            background-color: #f8f9fa;
            border-radius: 5px;
            border-left: 3px solid #1e5799;
        }
        
        .question-number {
            width: 30px;
            height: 30px;
            background-color: #1e5799;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 15px;
            flex-shrink: 0;
        }
        
        .question-text {
            flex: 1;
            font-weight: 500;
            color: #333;
        }
        
        .answer-indicator {
            margin-left: 15px;
            flex-shrink: 0;
        }
        
        .answer-yes {
            color: #dc3545;
            font-weight: bold;
        }
        
        .answer-no {
            color: #28a745;
            font-weight: bold;
        }
        
        /* KETERANGAN BOX */
        .keterangan-box {
            background-color: #f8f9fa;
            border: 1px solid #e1e8ed;
            border-left: 3px solid #1e5799;
            border-radius: 5px;
            padding: 15px;
            margin: 20px 0;
        }
        
        .keterangan-box .keterangan-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 10px;
            font-size: 14pt;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .keterangan-box .keterangan-text {
            font-size: 12pt;
            line-height: 1.6;
            white-space: pre-wrap;
        }
        
        .keterangan-textarea {
            width: 100%;
            min-height: 100px;
            padding: 10px;
            border: 1px solid #ced4da;
            border-radius: 4px;
            font-family: inherit;
            font-size: 12pt;
            line-height: 1.6;
            resize: vertical;
        }
        
        .edit-btn, .save-btn, .cancel-btn {
            padding: 5px 10px;
            font-size: 10pt;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            margin-left: 5px;
        }
        
        .edit-btn {
            background-color: #17a2b8;
            color: white;
        }
        
        .edit-btn:hover {
            background-color: #138496;
        }
        
        .save-btn {
            background-color: #28a745;
            color: white;
        }
        
        .save-btn:hover {
            background-color: #218838;
        }
        
        .cancel-btn {
            background-color: #6c757d;
            color: white;
        }
        
        .cancel-btn:hover {
            background-color: #5a6268;
        }
        
        .edit-mode {
            display: none;
        }
        
        .view-mode {
            display: block;
        }
        
        /* EMPTY MESSAGE */
        .empty-message {
            text-align: center;
            padding: 30px;
            color: #666;
        }
        
        .empty-message h3 {
            margin-bottom: 10px;
            color: #1e5799;
        }
        
        /* FOOTER */
        .footer {
            padding: 15px 20px;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .footer-info {
            font-size: 10pt;
            color: #666;
        }
        
        /* TOMBOL TUTUP KHUSUS UNTUK POPUP */
        .popup-close-container {
            padding: 15px 20px;
            text-align: center;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
        }
        
        .popup-close-btn {
            padding: 8px 16px;
            background-color: #6c757d;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12pt;
        }
        
        .popup-close-btn:hover {
            background-color: #5a6268;
        }
        
        /* NOTIFICATION */
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 15px 20px;
            border-radius: 5px;
            color: white;
            font-weight: 500;
            z-index: 1000;
            display: none;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .notification.success {
            background-color: #28a745;
        }
        
        .notification.error {
            background-color: #dc3545;
        }
        
        /* STYLE KHUSUS UNTUK TAMPILAN DI POPUP */
        body.popup-mode {
            padding: 10px;
            background: white;
        }
        
        .popup-mode .container {
            box-shadow: none;
            border-radius: 0;
        }
    </style>
</head>
<body class="popup-mode">
    <div class="container">
        <div class="header">
            <h1>HASIL SCREENING SRQ-29</h1>
            <h2>Self Reporting Questionnaire 29</h2>
        </div>
        
        <div class="patient-info">
            <div class="patient-info-grid">
                <div class="patient-info-item">
                    <div class="info-label">Nama</div>
                    <div class="info-value"><?= htmlspecialchars($nama_pasien) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">No. RM</div>
                    <div class="info-value"><?= htmlspecialchars($no_rekam_medis) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Umur/Jenis Kelamin</div>
                    <div class="info-value"><?= htmlspecialchars($umur) ?> / <?= htmlspecialchars($jenis_kelamin) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal MCU</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($registrasi['tanggal'])) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Instansi/Perusahaan</div>
                    <div class="info-value"><?= htmlspecialchars($perusahaan) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal Screening</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($data_srq['tanggal_screening'])) ?></div>
                </div>
            </div>
        </div>
        
        <div class="content">
            <?php if (!$has_srq_data): ?>
                <div class="empty-message">
                    <h3>Belum Ada Data Hasil Screening SRQ-29</h3>
                    <p>Data hasil screening SRQ-29 untuk pasien ini belum tersedia.</p>
                </div>
            <?php else: ?>
                <div class="section-title">RINGKASAN HASIL SCREENING</div>
                
                <div class="score-summary">
                    <div class="score-item">
                        <div class="score-label">Total Skor</div>
                        <div class="score-value">
                            <?= htmlspecialchars($data_srq['total_score']) ?>
                            <?php
                            $score = $data_srq['total_score'] ?? 0;
                            $interpretasi = $data_srq['interpretasi'] ?? '';
                            if (empty($interpretasi)) {
                                if ($score >= 6) {
                                    $interpretasi = 'Risiko Tinggi';
                                    $score_class = 'score-high';
                                } elseif ($score >= 3) {
                                    $interpretasi = 'Risiko Sedang';
                                    $score_class = 'score-medium';
                                } else {
                                    $interpretasi = 'Risiko Rendah';
                                    $score_class = 'score-low';
                                }
                            } else {
                                $score_class = ($interpretasi == 'Risiko Tinggi') ? 'score-high' : 
                                              (($interpretasi == 'Risiko Sedang') ? 'score-medium' : 'score-low');
                            }
                            ?>
                            <span class="score-badge <?= $score_class ?>"><?= htmlspecialchars($interpretasi) ?></span>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Jawaban "Ya"</div>
                        <div class="score-value">
                            <?php
                            $yes_count = 0;
                            for ($i = 1; $i <= 29; $i++) {
                                if (($data_srq["q{$i}"] ?? 'T') == 'Y') {
                                    $yes_count++;
                                }
                            }
                            echo $yes_count . ' dari 29 pertanyaan';
                            ?>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Dokter Pemeriksa</div>
                        <div class="score-value"><?= htmlspecialchars($data_srq['nama_dokter']) ?></div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Interpretasi Skor</div>
                        <div class="score-value">
                            <small>
                                0-2: Risiko Rendah<br>
                                3-5: Risiko Sedang<br>
                                6+: Risiko Tinggi
                            </small>
                        </div>
                    </div>
                </div>
                
                <div class="section-title">DAFTAR PERTANYAAN DAN JAWABAN</div>
                
                <div class="questions-grid">
                    <?php for ($i = 1; $i <= 29; $i++): 
                        $answer = $data_srq["q{$i}"] ?? 'T';
                        $is_yes = $answer === 'Y';
                        $question_text = $questions[$i] ?? "Pertanyaan $i";
                    ?>
                    <div class="question-row">
                        <div class="question-number"><?= $i ?></div>
                        <div class="question-text"><?= htmlspecialchars($question_text) ?></div>
                        <div class="answer-indicator">
                            <?php if ($is_yes): ?>
                                <span class="answer-yes"><i class="fas fa-check-circle"></i> Ya</span>
                            <?php else: ?>
                                <span class="answer-no"><i class="fas fa-times-circle"></i> Tidak</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endfor; ?>
                </div>
                
                <div class="keterangan-box">
                    <div class="keterangan-label">
                        KETERANGAN / KESIMPULAN
                        <div class="view-mode">
                            <button class="edit-btn" onclick="editKeterangan()">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                        </div>
                        <div class="edit-mode">
                            <button class="save-btn" onclick="saveKeterangan()">
                                <i class="fas fa-save"></i> Simpan
                            </button>
                            <button class="cancel-btn" onclick="cancelEdit()">
                                <i class="fas fa-times"></i> Batal
                            </button>
                        </div>
                    </div>
                    <div class="keterangan-text view-mode" id="keteranganText"><?= htmlspecialchars($data_srq['keterangan']) ?></div>
                    <textarea class="keterangan-textarea edit-mode" id="keteranganTextarea"><?= htmlspecialchars($data_srq['keterangan']) ?></textarea>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="footer">
            <div class="footer-info">
                Dokter Pemeriksa: <?= htmlspecialchars($data_srq['nama_dokter']) ?>
            </div>
        </div>
        
        <!-- TOMBOL TUTUP KHUSUS UNTUK POPUP -->
        <div class="popup-close-container">
            <button onclick="closePopup()" class="popup-close-btn">
                <i class="fas fa-times mr-1"></i> Tutup Pemeriksaan
            </button>
        </div>
    </div>
    
    <div class="notification" id="notification"></div>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        let originalKeterangan = '';
        
        function editKeterangan() {
            originalKeterangan = $('#keteranganText').text();
            $('#keteranganText').hide();
            $('.view-mode').hide();
            $('#keteranganTextarea').show();
            $('.edit-mode').show();
            $('#keteranganTextarea').focus();
        }
        
        function cancelEdit() {
            $('#keteranganTextarea').val(originalKeterangan);
            $('#keteranganTextarea').hide();
            $('.edit-mode').hide();
            $('#keteranganText').show();
            $('.view-mode').show();
        }
        
        function saveKeterangan() {
            const keterangan = $('#keteranganTextarea').val();
            const srqId = <?= $data_srq['id'] ?>;
            
            $.ajax({
                url: 'update_srq_keterangan.php',
                type: 'POST',
                data: {
                    srq_id: srqId,
                    keterangan: keterangan
                },
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        $('#keteranganText').text(keterangan);
                        $('#keteranganTextarea').hide();
                        $('.edit-mode').hide();
                        $('#keteranganText').show();
                        $('.view-mode').show();
                        showNotification('Keterangan berhasil diperbarui', 'success');
                    } else {
                        showNotification('Gagal memperbarui keterangan: ' + response.message, 'error');
                    }
                },
                error: function() {
                    showNotification('Terjadi kesalahan saat memperbarui keterangan', 'error');
                }
            });
        }
        
        function showNotification(message, type) {
            const notification = $('#notification');
            notification.text(message);
            notification.removeClass('success error').addClass(type);
            notification.fadeIn();
            
            setTimeout(function() {
                notification.fadeOut();
            }, 3000);
        }
        
        // Handle Enter key in textarea
        $('#keteranganTextarea').on('keydown', function(e) {
            if (e.ctrlKey && e.keyCode === 13) {
                e.preventDefault();
                saveKeterangan();
            }
        });
        
        // Fungsi untuk menutup popup (komunikasi dengan parent window)
        function closePopup() {
            if (window.parent && window.parent.closePopup) {
                window.parent.closePopup();
            } else {
                // Fallback jika diakses langsung
                window.close();
            }
        }
        
        // Deteksi jika diakses dalam iframe
        if (window !== window.top) {
            // Diakses dalam iframe, sembunyikan tombol close default
            $('.popup-close-container').show();
        } else {
            // Diakses langsung, sembunyikan tombol close popup
            $('.popup-close-container').hide();
        }
    </script>
</body>
</html><?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include '../conf/koneksi.php';

// Ambil parameter yang dibutuhkan
$registrasi_mcu_id = $_GET['registrasi_mcu_id'] ?? null;
$no_rkm_medis = $_GET['no_rkm_medis'] ?? null;

// Validasi parameter
if (empty($registrasi_mcu_id) || empty($no_rkm_medis)) {
    die('<div class="alert alert-danger">ID Registrasi MCU tidak valid</div>');
}

try {
    // Get registration and patient data
    $query_registrasi = $koneksi->query("
        SELECT r.*, p.*, 
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE r.id = '$registrasi_mcu_id'
        LIMIT 1
    ");
    
    if (!$query_registrasi) {
        throw new Exception("Error query registrasi");
    }
    
    if ($query_registrasi->num_rows === 0) {
        throw new Exception("Data registrasi tidak ditemukan");
    }
    
    $registrasi = $query_registrasi->fetch_assoc();
    $pasien = $registrasi;
    $no_rekam_medis = $registrasi['no_rkm_medis'] ?? 'N/A';
    $nama_pasien = $registrasi['nm_pasien'] ?? 'N/A';
    $jenis_kelamin = ($registrasi['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
    $umur = ($registrasi['umur'] ?? '0') . ' tahun';
    $perusahaan = !empty($registrasi['perusahaan']) ? $registrasi['perusahaan'] : '-';

    // Get SRQ-29 results for this registration
    $query_srq = $koneksi->query("
        SELECT s.*, d.nama as nama_dokter
        FROM srq29 s
        LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
        WHERE s.registrasi_mcu_id = '$registrasi_mcu_id'
        LIMIT 1
    ");

    if (!$query_srq) {
        throw new Exception("Error query SRQ-29");
    }

    if ($query_srq->num_rows === 0) {
        // Jika tidak ada hasil SRQ-29, tetap tampilkan data pasien dengan pesan
        $data_srq = [
            'id' => 0,
            'tanggal_screening' => date('Y-m-d'),
            'total_score' => 0,
            'interpretasi' => '',
            'keterangan' => '',
            'nama_dokter' => 'Dokter Pemeriksa'
        ];
        $has_srq_data = false;
        
        // Inisialisasi array jawaban kosong
        for ($i = 1; $i <= 29; $i++) {
            $data_srq["q{$i}"] = 'T';
        }
    } else {
        $data_srq = $query_srq->fetch_assoc();
        $has_srq_data = true;
    }

} catch (Exception $e) {
    exit('<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>');
}

// Daftar pertanyaan SRQ-29
$questions = [
    1 => "Apakah Anda sering merasa sakit kepala?",
    2 => "Apakah nafsu makan Anda buruk?",
    3 => "Apakah tidur Anda tidak nyenyak?",
    4 => "Apakah Anda mudah ketakutan?",
    5 => "Apakah tangan Anda gemetar?",
    6 => "Apakah Anda merasa gugup, tegang, atau cemas?",
    7 => "Apakah pencernaan Anda terganggu?",
    8 => "Apakah Anda sulit berpikir jernih?",
    9 => "Apakah Anda merasa tidak bahagia?",
    10 => "Apakah Anda lebih banyak menangis daripada biasanya?",
    11 => "Apakah Anda sulit menikmati kegiatan sehari-hari?",
    12 => "Apakah Anda sulit mengambil keputusan?",
    13 => "Apakah pekerjaan sehari-hari Anda terbengkalai?",
    14 => "Apakah Anda tidak mampu berperan dalam kehidupan?",
    15 => "Apakah Anda kehilangan minat terhadap berbagai hal?",
    16 => "Apakah Anda merasa tidak berharga?",
    17 => "Apakah Anda pernah berpikir untuk mengakhiri hidup?",
    18 => "Apakah Anda merasa lelah sepanjang waktu?",
    19 => "Apakah Anda merasa tidak nyaman pada perut?",
    20 => "Apakah Anda mudah lelah?",
    21 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain untuk meringankan perasaan tersebut?",
    22 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain lebih banyak dari biasanya?",
    23 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang penggunaan obat penenang, obat tidur, analgesik, atau obat lain tersebut?",
    24 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    25 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol (bir, anggur, minuman keras)?",
    26 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol lebih banyak dari biasanya?",
    27 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?",
    28 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    29 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?"
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hasil Screening SRQ-29 - <?= htmlspecialchars($nama_pasien) ?> (<?= htmlspecialchars($no_rekam_medis) ?>)</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* RESET STYLE */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', 'Helvetica Neue', Arial, sans-serif;
            font-size: 12pt;
            width: 100%;
            margin: 0;
            padding: 20px;
            line-height: 1.5;
            color: #333;
            background: #f5f5f5;
        }
        
        /* KONTAINER UTAMA */
        .container {
            width: 100%;
            max-width: 1000px;
            margin: 0 auto;
            padding: 0;
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        /* HEADER */
        .header {
            width: 100%;
            padding: 20px;
            background-color: #1e5799;
            color: white;
            text-align: center;
        }
        
        .header h1 {
            font-size: 20pt;
            margin-bottom: 5px;
            font-weight: 600;
        }
        
        .header h2 {
            font-size: 14pt;
            font-weight: 400;
            opacity: 0.9;
        }
        
        /* INFORMASI PASIEN */
        .patient-info {
            padding: 20px;
            background-color: #f8f9fa;
            border-bottom: 1px solid #e1e8ed;
        }
        
        .patient-info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }
        
        .patient-info-item {
            display: flex;
            margin-bottom: 5px;
        }
        
        .info-label {
            font-weight: 600;
            width: 40%;
            color: #555;
        }
        
        .info-value {
            width: 60%;
            font-weight: 500;
        }
        
        /* CONTENT */
        .content {
            padding: 20px;
        }
        
        /* SECTION TITLE */
        .section-title {
            margin-top: 20px;
            margin-bottom: 15px;
            font-size: 16pt;
            font-weight: 600;
            color: #1e5799;
            border-bottom: 2px solid #1e5799;
            padding-bottom: 5px;
        }
        
        /* SCORE SUMMARY */
        .score-summary {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .score-item {
            background-color: #f8f9fa;
            border-radius: 5px;
            padding: 15px;
            border-left: 3px solid #1e5799;
        }
        
        .score-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 5px;
            font-size: 12pt;
        }
        
        .score-value {
            font-size: 14pt;
            font-weight: 500;
        }
        
        .score-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-weight: bold;
            color: white;
            margin-left: 10px;
        }
        
        .score-low {
            background-color: #28a745;
        }
        
        .score-medium {
            background-color: #ffc107;
            color: #212529;
        }
        
        .score-high {
            background-color: #dc3545;
        }
        
        /* QUESTIONS GRID */
        .questions-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .question-row {
            display: flex;
            align-items: center;
            padding: 10px 15px;
            background-color: #f8f9fa;
            border-radius: 5px;
            border-left: 3px solid #1e5799;
        }
        
        .question-number {
            width: 30px;
            height: 30px;
            background-color: #1e5799;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 15px;
            flex-shrink: 0;
        }
        
        .question-text {
            flex: 1;
            font-weight: 500;
            color: #333;
        }
        
        .answer-indicator {
            margin-left: 15px;
            flex-shrink: 0;
        }
        
        .answer-yes {
            color: #dc3545;
            font-weight: bold;
        }
        
        .answer-no {
            color: #28a745;
            font-weight: bold;
        }
        
        /* KETERANGAN BOX */
        .keterangan-box {
            background-color: #f8f9fa;
            border: 1px solid #e1e8ed;
            border-left: 3px solid #1e5799;
            border-radius: 5px;
            padding: 15px;
            margin: 20px 0;
        }
        
        .keterangan-box .keterangan-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 10px;
            font-size: 14pt;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .keterangan-box .keterangan-text {
            font-size: 12pt;
            line-height: 1.6;
            white-space: pre-wrap;
        }
        
        .keterangan-textarea {
            width: 100%;
            min-height: 100px;
            padding: 10px;
            border: 1px solid #ced4da;
            border-radius: 4px;
            font-family: inherit;
            font-size: 12pt;
            line-height: 1.6;
            resize: vertical;
        }
        
        .edit-btn, .save-btn, .cancel-btn {
            padding: 5px 10px;
            font-size: 10pt;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            margin-left: 5px;
        }
        
        .edit-btn {
            background-color: #17a2b8;
            color: white;
        }
        
        .edit-btn:hover {
            background-color: #138496;
        }
        
        .save-btn {
            background-color: #28a745;
            color: white;
        }
        
        .save-btn:hover {
            background-color: #218838;
        }
        
        .cancel-btn {
            background-color: #6c757d;
            color: white;
        }
        
        .cancel-btn:hover {
            background-color: #5a6268;
        }
        
        .edit-mode {
            display: none;
        }
        
        .view-mode {
            display: block;
        }
        
        /* EMPTY MESSAGE */
        .empty-message {
            text-align: center;
            padding: 30px;
            color: #666;
        }
        
        .empty-message h3 {
            margin-bottom: 10px;
            color: #1e5799;
        }
        
        /* FOOTER */
        .footer {
            padding: 15px 20px;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .footer-info {
            font-size: 10pt;
            color: #666;
        }
        
        /* TOMBOL TUTUP KHUSUS UNTUK POPUP */
        .popup-close-container {
            padding: 15px 20px;
            text-align: center;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
        }
        
        .popup-close-btn {
            padding: 8px 16px;
            background-color: #6c757d;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12pt;
        }
        
        .popup-close-btn:hover {
            background-color: #5a6268;
        }
        
        /* NOTIFICATION */
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 15px 20px;
            border-radius: 5px;
            color: white;
            font-weight: 500;
            z-index: 1000;
            display: none;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .notification.success {
            background-color: #28a745;
        }
        
        .notification.error {
            background-color: #dc3545;
        }
        
        /* STYLE KHUSUS UNTUK TAMPILAN DI POPUP */
        body.popup-mode {
            padding: 10px;
            background: white;
        }
        
        .popup-mode .container {
            box-shadow: none;
            border-radius: 0;
        }
    </style>
</head>
<body class="popup-mode">
    <div class="container">
        <div class="header">
            <h1>HASIL SCREENING SRQ-29</h1>
            <h2>Self Reporting Questionnaire 29</h2>
        </div>
        
        <div class="patient-info">
            <div class="patient-info-grid">
                <div class="patient-info-item">
                    <div class="info-label">Nama</div>
                    <div class="info-value"><?= htmlspecialchars($nama_pasien) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">No. RM</div>
                    <div class="info-value"><?= htmlspecialchars($no_rekam_medis) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Umur/Jenis Kelamin</div>
                    <div class="info-value"><?= htmlspecialchars($umur) ?> / <?= htmlspecialchars($jenis_kelamin) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal MCU</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($registrasi['tanggal'])) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Instansi/Perusahaan</div>
                    <div class="info-value"><?= htmlspecialchars($perusahaan) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal Screening</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($data_srq['tanggal_screening'])) ?></div>
                </div>
            </div>
        </div>
        
        <div class="content">
            <?php if (!$has_srq_data): ?>
                <div class="empty-message">
                    <h3>Belum Ada Data Hasil Screening SRQ-29</h3>
                    <p>Data hasil screening SRQ-29 untuk pasien ini belum tersedia.</p>
                </div>
            <?php else: ?>
                <div class="section-title">RINGKASAN HASIL SCREENING</div>
                
                <div class="score-summary">
                    <div class="score-item">
                        <div class="score-label">Total Skor</div>
                        <div class="score-value">
                            <?= htmlspecialchars($data_srq['total_score']) ?>
                            <?php
                            $score = $data_srq['total_score'] ?? 0;
                            $interpretasi = $data_srq['interpretasi'] ?? '';
                            if (empty($interpretasi)) {
                                if ($score >= 6) {
                                    $interpretasi = 'Risiko Tinggi';
                                    $score_class = 'score-high';
                                } elseif ($score >= 3) {
                                    $interpretasi = 'Risiko Sedang';
                                    $score_class = 'score-medium';
                                } else {
                                    $interpretasi = 'Risiko Rendah';
                                    $score_class = 'score-low';
                                }
                            } else {
                                $score_class = ($interpretasi == 'Risiko Tinggi') ? 'score-high' : 
                                              (($interpretasi == 'Risiko Sedang') ? 'score-medium' : 'score-low');
                            }
                            ?>
                            <span class="score-badge <?= $score_class ?>"><?= htmlspecialchars($interpretasi) ?></span>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Jawaban "Ya"</div>
                        <div class="score-value">
                            <?php
                            $yes_count = 0;
                            for ($i = 1; $i <= 29; $i++) {
                                if (($data_srq["q{$i}"] ?? 'T') == 'Y') {
                                    $yes_count++;
                                }
                            }
                            echo $yes_count . ' dari 29 pertanyaan';
                            ?>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Dokter Pemeriksa</div>
                        <div class="score-value"><?= htmlspecialchars($data_srq['nama_dokter']) ?></div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Interpretasi Skor</div>
                        <div class="score-value">
                            <small>
                                0-2: Risiko Rendah<br>
                                3-5: Risiko Sedang<br>
                                6+: Risiko Tinggi
                            </small>
                        </div>
                    </div>
                </div>
                
                <div class="section-title">DAFTAR PERTANYAAN DAN JAWABAN</div>
                
                <div class="questions-grid">
                    <?php for ($i = 1; $i <= 29; $i++): 
                        $answer = $data_srq["q{$i}"] ?? 'T';
                        $is_yes = $answer === 'Y';
                        $question_text = $questions[$i] ?? "Pertanyaan $i";
                    ?>
                    <div class="question-row">
                        <div class="question-number"><?= $i ?></div>
                        <div class="question-text"><?= htmlspecialchars($question_text) ?></div>
                        <div class="answer-indicator">
                            <?php if ($is_yes): ?>
                                <span class="answer-yes"><i class="fas fa-check-circle"></i> Ya</span>
                            <?php else: ?>
                                <span class="answer-no"><i class="fas fa-times-circle"></i> Tidak</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endfor; ?>
                </div>
                
                <div class="keterangan-box">
                    <div class="keterangan-label">
                        KETERANGAN / KESIMPULAN
                        <div class="view-mode">
                            <button class="edit-btn" onclick="editKeterangan()">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                        </div>
                        <div class="edit-mode">
                            <button class="save-btn" onclick="saveKeterangan()">
                                <i class="fas fa-save"></i> Simpan
                            </button>
                            <button class="cancel-btn" onclick="cancelEdit()">
                                <i class="fas fa-times"></i> Batal
                            </button>
                        </div>
                    </div>
                    <div class="keterangan-text view-mode" id="keteranganText"><?= htmlspecialchars($data_srq['keterangan']) ?></div>
                    <textarea class="keterangan-textarea edit-mode" id="keteranganTextarea"><?= htmlspecialchars($data_srq['keterangan']) ?></textarea>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="footer">
            <div class="footer-info">
                Dokter Pemeriksa: <?= htmlspecialchars($data_srq['nama_dokter']) ?>
            </div>
        </div>
        
        <!-- TOMBOL TUTUP KHUSUS UNTUK POPUP -->
        <div class="popup-close-container">
            <button onclick="closePopup()" class="popup-close-btn">
                <i class="fas fa-times mr-1"></i> Tutup Pemeriksaan
            </button>
        </div>
    </div>
    
    <div class="notification" id="notification"></div>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        let originalKeterangan = '';
        
        function editKeterangan() {
            originalKeterangan = $('#keteranganText').text();
            $('#keteranganText').hide();
            $('.view-mode').hide();
            $('#keteranganTextarea').show();
            $('.edit-mode').show();
            $('#keteranganTextarea').focus();
        }
        
        function cancelEdit() {
            $('#keteranganTextarea').val(originalKeterangan);
            $('#keteranganTextarea').hide();
            $('.edit-mode').hide();
            $('#keteranganText').show();
            $('.view-mode').show();
        }
        
        function saveKeterangan() {
            const keterangan = $('#keteranganTextarea').val();
            const srqId = <?= $data_srq['id'] ?>;
            
            $.ajax({
                url: 'update_srq_keterangan.php',
                type: 'POST',
                data: {
                    srq_id: srqId,
                    keterangan: keterangan
                },
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        $('#keteranganText').text(keterangan);
                        $('#keteranganTextarea').hide();
                        $('.edit-mode').hide();
                        $('#keteranganText').show();
                        $('.view-mode').show();
                        showNotification('Keterangan berhasil diperbarui', 'success');
                    } else {
                        showNotification('Gagal memperbarui keterangan: ' + response.message, 'error');
                    }
                },
                error: function() {
                    showNotification('Terjadi kesalahan saat memperbarui keterangan', 'error');
                }
            });
        }
        
        function showNotification(message, type) {
            const notification = $('#notification');
            notification.text(message);
            notification.removeClass('success error').addClass(type);
            notification.fadeIn();
            
            setTimeout(function() {
                notification.fadeOut();
            }, 3000);
        }
        
        // Handle Enter key in textarea
        $('#keteranganTextarea').on('keydown', function(e) {
            if (e.ctrlKey && e.keyCode === 13) {
                e.preventDefault();
                saveKeterangan();
            }
        });
        
        // Fungsi untuk menutup popup (komunikasi dengan parent window)
        function closePopup() {
            if (window.parent && window.parent.closePopup) {
                window.parent.closePopup();
            } else {
                // Fallback jika diakses langsung
                window.close();
            }
        }
        
        // Deteksi jika diakses dalam iframe
        if (window !== window.top) {
            // Diakses dalam iframe, sembunyikan tombol close default
            $('.popup-close-container').show();
        } else {
            // Diakses langsung, sembunyikan tombol close popup
            $('.popup-close-container').hide();
        }
    </script>
</body>
</html><?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include '../conf/koneksi.php';

// Ambil parameter yang dibutuhkan
$registrasi_mcu_id = $_GET['registrasi_mcu_id'] ?? null;
$no_rkm_medis = $_GET['no_rkm_medis'] ?? null;

// Validasi parameter
if (empty($registrasi_mcu_id) || empty($no_rkm_medis)) {
    die('<div class="alert alert-danger">ID Registrasi MCU tidak valid</div>');
}

try {
    // Get registration and patient data
    $query_registrasi = $koneksi->query("
        SELECT r.*, p.*, 
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE r.id = '$registrasi_mcu_id'
        LIMIT 1
    ");
    
    if (!$query_registrasi) {
        throw new Exception("Error query registrasi");
    }
    
    if ($query_registrasi->num_rows === 0) {
        throw new Exception("Data registrasi tidak ditemukan");
    }
    
    $registrasi = $query_registrasi->fetch_assoc();
    $pasien = $registrasi;
    $no_rekam_medis = $registrasi['no_rkm_medis'] ?? 'N/A';
    $nama_pasien = $registrasi['nm_pasien'] ?? 'N/A';
    $jenis_kelamin = ($registrasi['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
    $umur = ($registrasi['umur'] ?? '0') . ' tahun';
    $perusahaan = !empty($registrasi['perusahaan']) ? $registrasi['perusahaan'] : '-';

    // Get SRQ-29 results for this registration
    $query_srq = $koneksi->query("
        SELECT s.*, d.nama as nama_dokter
        FROM srq29 s
        LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
        WHERE s.registrasi_mcu_id = '$registrasi_mcu_id'
        LIMIT 1
    ");

    if (!$query_srq) {
        throw new Exception("Error query SRQ-29");
    }

    if ($query_srq->num_rows === 0) {
        // Jika tidak ada hasil SRQ-29, tetap tampilkan data pasien dengan pesan
        $data_srq = [
            'id' => 0,
            'tanggal_screening' => date('Y-m-d'),
            'total_score' => 0,
            'interpretasi' => '',
            'keterangan' => '',
            'nama_dokter' => 'Dokter Pemeriksa'
        ];
        $has_srq_data = false;
        
        // Inisialisasi array jawaban kosong
        for ($i = 1; $i <= 29; $i++) {
            $data_srq["q{$i}"] = 'T';
        }
    } else {
        $data_srq = $query_srq->fetch_assoc();
        $has_srq_data = true;
    }

} catch (Exception $e) {
    exit('<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>');
}

// Daftar pertanyaan SRQ-29
$questions = [
    1 => "Apakah Anda sering merasa sakit kepala?",
    2 => "Apakah nafsu makan Anda buruk?",
    3 => "Apakah tidur Anda tidak nyenyak?",
    4 => "Apakah Anda mudah ketakutan?",
    5 => "Apakah tangan Anda gemetar?",
    6 => "Apakah Anda merasa gugup, tegang, atau cemas?",
    7 => "Apakah pencernaan Anda terganggu?",
    8 => "Apakah Anda sulit berpikir jernih?",
    9 => "Apakah Anda merasa tidak bahagia?",
    10 => "Apakah Anda lebih banyak menangis daripada biasanya?",
    11 => "Apakah Anda sulit menikmati kegiatan sehari-hari?",
    12 => "Apakah Anda sulit mengambil keputusan?",
    13 => "Apakah pekerjaan sehari-hari Anda terbengkalai?",
    14 => "Apakah Anda tidak mampu berperan dalam kehidupan?",
    15 => "Apakah Anda kehilangan minat terhadap berbagai hal?",
    16 => "Apakah Anda merasa tidak berharga?",
    17 => "Apakah Anda pernah berpikir untuk mengakhiri hidup?",
    18 => "Apakah Anda merasa lelah sepanjang waktu?",
    19 => "Apakah Anda merasa tidak nyaman pada perut?",
    20 => "Apakah Anda mudah lelah?",
    21 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain untuk meringankan perasaan tersebut?",
    22 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain lebih banyak dari biasanya?",
    23 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang penggunaan obat penenang, obat tidur, analgesik, atau obat lain tersebut?",
    24 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    25 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol (bir, anggur, minuman keras)?",
    26 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol lebih banyak dari biasanya?",
    27 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?",
    28 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    29 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?"
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hasil Screening SRQ-29 - <?= htmlspecialchars($nama_pasien) ?> (<?= htmlspecialchars($no_rekam_medis) ?>)</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* RESET STYLE */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', 'Helvetica Neue', Arial, sans-serif;
            font-size: 12pt;
            width: 100%;
            margin: 0;
            padding: 20px;
            line-height: 1.5;
            color: #333;
            background: #f5f5f5;
        }
        
        /* KONTAINER UTAMA */
        .container {
            width: 100%;
            max-width: 1000px;
            margin: 0 auto;
            padding: 0;
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        /* HEADER */
        .header {
            width: 100%;
            padding: 20px;
            background-color: #1e5799;
            color: white;
            text-align: center;
        }
        
        .header h1 {
            font-size: 20pt;
            margin-bottom: 5px;
            font-weight: 600;
        }
        
        .header h2 {
            font-size: 14pt;
            font-weight: 400;
            opacity: 0.9;
        }
        
        /* INFORMASI PASIEN */
        .patient-info {
            padding: 20px;
            background-color: #f8f9fa;
            border-bottom: 1px solid #e1e8ed;
        }
        
        .patient-info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }
        
        .patient-info-item {
            display: flex;
            margin-bottom: 5px;
        }
        
        .info-label {
            font-weight: 600;
            width: 40%;
            color: #555;
        }
        
        .info-value {
            width: 60%;
            font-weight: 500;
        }
        
        /* CONTENT */
        .content {
            padding: 20px;
        }
        
        /* SECTION TITLE */
        .section-title {
            margin-top: 20px;
            margin-bottom: 15px;
            font-size: 16pt;
            font-weight: 600;
            color: #1e5799;
            border-bottom: 2px solid #1e5799;
            padding-bottom: 5px;
        }
        
        /* SCORE SUMMARY */
        .score-summary {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .score-item {
            background-color: #f8f9fa;
            border-radius: 5px;
            padding: 15px;
            border-left: 3px solid #1e5799;
        }
        
        .score-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 5px;
            font-size: 12pt;
        }
        
        .score-value {
            font-size: 14pt;
            font-weight: 500;
        }
        
        .score-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-weight: bold;
            color: white;
            margin-left: 10px;
        }
        
        .score-low {
            background-color: #28a745;
        }
        
        .score-medium {
            background-color: #ffc107;
            color: #212529;
        }
        
        .score-high {
            background-color: #dc3545;
        }
        
        /* QUESTIONS GRID */
        .questions-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .question-row {
            display: flex;
            align-items: center;
            padding: 10px 15px;
            background-color: #f8f9fa;
            border-radius: 5px;
            border-left: 3px solid #1e5799;
        }
        
        .question-number {
            width: 30px;
            height: 30px;
            background-color: #1e5799;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 15px;
            flex-shrink: 0;
        }
        
        .question-text {
            flex: 1;
            font-weight: 500;
            color: #333;
        }
        
        .answer-indicator {
            margin-left: 15px;
            flex-shrink: 0;
        }
        
        .answer-yes {
            color: #dc3545;
            font-weight: bold;
        }
        
        .answer-no {
            color: #28a745;
            font-weight: bold;
        }
        
        /* KETERANGAN BOX */
        .keterangan-box {
            background-color: #f8f9fa;
            border: 1px solid #e1e8ed;
            border-left: 3px solid #1e5799;
            border-radius: 5px;
            padding: 15px;
            margin: 20px 0;
        }
        
        .keterangan-box .keterangan-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 10px;
            font-size: 14pt;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .keterangan-box .keterangan-text {
            font-size: 12pt;
            line-height: 1.6;
            white-space: pre-wrap;
        }
        
        .keterangan-textarea {
            width: 100%;
            min-height: 100px;
            padding: 10px;
            border: 1px solid #ced4da;
            border-radius: 4px;
            font-family: inherit;
            font-size: 12pt;
            line-height: 1.6;
            resize: vertical;
        }
        
        .edit-btn, .save-btn, .cancel-btn {
            padding: 5px 10px;
            font-size: 10pt;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            margin-left: 5px;
        }
        
        .edit-btn {
            background-color: #17a2b8;
            color: white;
        }
        
        .edit-btn:hover {
            background-color: #138496;
        }
        
        .save-btn {
            background-color: #28a745;
            color: white;
        }
        
        .save-btn:hover {
            background-color: #218838;
        }
        
        .cancel-btn {
            background-color: #6c757d;
            color: white;
        }
        
        .cancel-btn:hover {
            background-color: #5a6268;
        }
        
        .edit-mode {
            display: none;
        }
        
        .view-mode {
            display: block;
        }
        
        /* EMPTY MESSAGE */
        .empty-message {
            text-align: center;
            padding: 30px;
            color: #666;
        }
        
        .empty-message h3 {
            margin-bottom: 10px;
            color: #1e5799;
        }
        
        /* FOOTER */
        .footer {
            padding: 15px 20px;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .footer-info {
            font-size: 10pt;
            color: #666;
        }
        
        /* TOMBOL TUTUP KHUSUS UNTUK POPUP */
        .popup-close-container {
            padding: 15px 20px;
            text-align: center;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
        }
        
        .popup-close-btn {
            padding: 8px 16px;
            background-color: #6c757d;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12pt;
        }
        
        .popup-close-btn:hover {
            background-color: #5a6268;
        }
        
        /* NOTIFICATION */
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 15px 20px;
            border-radius: 5px;
            color: white;
            font-weight: 500;
            z-index: 1000;
            display: none;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .notification.success {
            background-color: #28a745;
        }
        
        .notification.error {
            background-color: #dc3545;
        }
        
        /* STYLE KHUSUS UNTUK TAMPILAN DI POPUP */
        body.popup-mode {
            padding: 10px;
            background: white;
        }
        
        .popup-mode .container {
            box-shadow: none;
            border-radius: 0;
        }
    </style>
</head>
<body class="popup-mode">
    <div class="container">
        <div class="header">
            <h1>HASIL SCREENING SRQ-29</h1>
            <h2>Self Reporting Questionnaire 29</h2>
        </div>
        
        <div class="patient-info">
            <div class="patient-info-grid">
                <div class="patient-info-item">
                    <div class="info-label">Nama</div>
                    <div class="info-value"><?= htmlspecialchars($nama_pasien) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">No. RM</div>
                    <div class="info-value"><?= htmlspecialchars($no_rekam_medis) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Umur/Jenis Kelamin</div>
                    <div class="info-value"><?= htmlspecialchars($umur) ?> / <?= htmlspecialchars($jenis_kelamin) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal MCU</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($registrasi['tanggal'])) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Instansi/Perusahaan</div>
                    <div class="info-value"><?= htmlspecialchars($perusahaan) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal Screening</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($data_srq['tanggal_screening'])) ?></div>
                </div>
            </div>
        </div>
        
        <div class="content">
            <?php if (!$has_srq_data): ?>
                <div class="empty-message">
                    <h3>Belum Ada Data Hasil Screening SRQ-29</h3>
                    <p>Data hasil screening SRQ-29 untuk pasien ini belum tersedia.</p>
                </div>
            <?php else: ?>
                <div class="section-title">RINGKASAN HASIL SCREENING</div>
                
                <div class="score-summary">
                    <div class="score-item">
                        <div class="score-label">Total Skor</div>
                        <div class="score-value">
                            <?= htmlspecialchars($data_srq['total_score']) ?>
                            <?php
                            $score = $data_srq['total_score'] ?? 0;
                            $interpretasi = $data_srq['interpretasi'] ?? '';
                            if (empty($interpretasi)) {
                                if ($score >= 6) {
                                    $interpretasi = 'Risiko Tinggi';
                                    $score_class = 'score-high';
                                } elseif ($score >= 3) {
                                    $interpretasi = 'Risiko Sedang';
                                    $score_class = 'score-medium';
                                } else {
                                    $interpretasi = 'Risiko Rendah';
                                    $score_class = 'score-low';
                                }
                            } else {
                                $score_class = ($interpretasi == 'Risiko Tinggi') ? 'score-high' : 
                                              (($interpretasi == 'Risiko Sedang') ? 'score-medium' : 'score-low');
                            }
                            ?>
                            <span class="score-badge <?= $score_class ?>"><?= htmlspecialchars($interpretasi) ?></span>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Jawaban "Ya"</div>
                        <div class="score-value">
                            <?php
                            $yes_count = 0;
                            for ($i = 1; $i <= 29; $i++) {
                                if (($data_srq["q{$i}"] ?? 'T') == 'Y') {
                                    $yes_count++;
                                }
                            }
                            echo $yes_count . ' dari 29 pertanyaan';
                            ?>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Dokter Pemeriksa</div>
                        <div class="score-value"><?= htmlspecialchars($data_srq['nama_dokter']) ?></div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Interpretasi Skor</div>
                        <div class="score-value">
                            <small>
                                0-2: Risiko Rendah<br>
                                3-5: Risiko Sedang<br>
                                6+: Risiko Tinggi
                            </small>
                        </div>
                    </div>
                </div>
                
                <div class="section-title">DAFTAR PERTANYAAN DAN JAWABAN</div>
                
                <div class="questions-grid">
                    <?php for ($i = 1; $i <= 29; $i++): 
                        $answer = $data_srq["q{$i}"] ?? 'T';
                        $is_yes = $answer === 'Y';
                        $question_text = $questions[$i] ?? "Pertanyaan $i";
                    ?>
                    <div class="question-row">
                        <div class="question-number"><?= $i ?></div>
                        <div class="question-text"><?= htmlspecialchars($question_text) ?></div>
                        <div class="answer-indicator">
                            <?php if ($is_yes): ?>
                                <span class="answer-yes"><i class="fas fa-check-circle"></i> Ya</span>
                            <?php else: ?>
                                <span class="answer-no"><i class="fas fa-times-circle"></i> Tidak</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endfor; ?>
                </div>
                
                <div class="keterangan-box">
                    <div class="keterangan-label">
                        KETERANGAN / KESIMPULAN
                        <div class="view-mode">
                            <button class="edit-btn" onclick="editKeterangan()">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                        </div>
                        <div class="edit-mode">
                            <button class="save-btn" onclick="saveKeterangan()">
                                <i class="fas fa-save"></i> Simpan
                            </button>
                            <button class="cancel-btn" onclick="cancelEdit()">
                                <i class="fas fa-times"></i> Batal
                            </button>
                        </div>
                    </div>
                    <div class="keterangan-text view-mode" id="keteranganText"><?= htmlspecialchars($data_srq['keterangan']) ?></div>
                    <textarea class="keterangan-textarea edit-mode" id="keteranganTextarea"><?= htmlspecialchars($data_srq['keterangan']) ?></textarea>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="footer">
            <div class="footer-info">
                Dokter Pemeriksa: <?= htmlspecialchars($data_srq['nama_dokter']) ?>
            </div>
        </div>
        
        <!-- TOMBOL TUTUP KHUSUS UNTUK POPUP -->
        <div class="popup-close-container">
            <button onclick="closePopup()" class="popup-close-btn">
                <i class="fas fa-times mr-1"></i> Tutup Pemeriksaan
            </button>
        </div>
    </div>
    
    <div class="notification" id="notification"></div>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        let originalKeterangan = '';
        
        function editKeterangan() {
            originalKeterangan = $('#keteranganText').text();
            $('#keteranganText').hide();
            $('.view-mode').hide();
            $('#keteranganTextarea').show();
            $('.edit-mode').show();
            $('#keteranganTextarea').focus();
        }
        
        function cancelEdit() {
            $('#keteranganTextarea').val(originalKeterangan);
            $('#keteranganTextarea').hide();
            $('.edit-mode').hide();
            $('#keteranganText').show();
            $('.view-mode').show();
        }
        
        function saveKeterangan() {
            const keterangan = $('#keteranganTextarea').val();
            const srqId = <?= $data_srq['id'] ?>;
            
            $.ajax({
                url: 'update_srq_keterangan.php',
                type: 'POST',
                data: {
                    srq_id: srqId,
                    keterangan: keterangan
                },
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        $('#keteranganText').text(keterangan);
                        $('#keteranganTextarea').hide();
                        $('.edit-mode').hide();
                        $('#keteranganText').show();
                        $('.view-mode').show();
                        showNotification('Keterangan berhasil diperbarui', 'success');
                    } else {
                        showNotification('Gagal memperbarui keterangan: ' + response.message, 'error');
                    }
                },
                error: function() {
                    showNotification('Terjadi kesalahan saat memperbarui keterangan', 'error');
                }
            });
        }
        
        function showNotification(message, type) {
            const notification = $('#notification');
            notification.text(message);
            notification.removeClass('success error').addClass(type);
            notification.fadeIn();
            
            setTimeout(function() {
                notification.fadeOut();
            }, 3000);
        }
        
        // Handle Enter key in textarea
        $('#keteranganTextarea').on('keydown', function(e) {
            if (e.ctrlKey && e.keyCode === 13) {
                e.preventDefault();
                saveKeterangan();
            }
        });
        
        // Fungsi untuk menutup popup (komunikasi dengan parent window)
        function closePopup() {
            if (window.parent && window.parent.closePopup) {
                window.parent.closePopup();
            } else {
                // Fallback jika diakses langsung
                window.close();
            }
        }
        
        // Deteksi jika diakses dalam iframe
        if (window !== window.top) {
            // Diakses dalam iframe, sembunyikan tombol close default
            $('.popup-close-container').show();
        } else {
            // Diakses langsung, sembunyikan tombol close popup
            $('.popup-close-container').hide();
        }
    </script>
</body>
</html><?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include '../conf/koneksi.php';

// Ambil parameter yang dibutuhkan
$registrasi_mcu_id = $_GET['registrasi_mcu_id'] ?? null;
$no_rkm_medis = $_GET['no_rkm_medis'] ?? null;

// Validasi parameter
if (empty($registrasi_mcu_id) || empty($no_rkm_medis)) {
    die('<div class="alert alert-danger">ID Registrasi MCU tidak valid</div>');
}

try {
    // Get registration and patient data
    $query_registrasi = $koneksi->query("
        SELECT r.*, p.*, 
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE r.id = '$registrasi_mcu_id'
        LIMIT 1
    ");
    
    if (!$query_registrasi) {
        throw new Exception("Error query registrasi");
    }
    
    if ($query_registrasi->num_rows === 0) {
        throw new Exception("Data registrasi tidak ditemukan");
    }
    
    $registrasi = $query_registrasi->fetch_assoc();
    $pasien = $registrasi;
    $no_rekam_medis = $registrasi['no_rkm_medis'] ?? 'N/A';
    $nama_pasien = $registrasi['nm_pasien'] ?? 'N/A';
    $jenis_kelamin = ($registrasi['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
    $umur = ($registrasi['umur'] ?? '0') . ' tahun';
    $perusahaan = !empty($registrasi['perusahaan']) ? $registrasi['perusahaan'] : '-';

    // Get SRQ-29 results for this registration
    $query_srq = $koneksi->query("
        SELECT s.*, d.nama as nama_dokter
        FROM srq29 s
        LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
        WHERE s.registrasi_mcu_id = '$registrasi_mcu_id'
        LIMIT 1
    ");

    if (!$query_srq) {
        throw new Exception("Error query SRQ-29");
    }

    if ($query_srq->num_rows === 0) {
        // Jika tidak ada hasil SRQ-29, tetap tampilkan data pasien dengan pesan
        $data_srq = [
            'id' => 0,
            'tanggal_screening' => date('Y-m-d'),
            'total_score' => 0,
            'interpretasi' => '',
            'keterangan' => '',
            'nama_dokter' => 'Dokter Pemeriksa'
        ];
        $has_srq_data = false;
        
        // Inisialisasi array jawaban kosong
        for ($i = 1; $i <= 29; $i++) {
            $data_srq["q{$i}"] = 'T';
        }
    } else {
        $data_srq = $query_srq->fetch_assoc();
        $has_srq_data = true;
    }

} catch (Exception $e) {
    exit('<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>');
}

// Daftar pertanyaan SRQ-29
$questions = [
    1 => "Apakah Anda sering merasa sakit kepala?",
    2 => "Apakah nafsu makan Anda buruk?",
    3 => "Apakah tidur Anda tidak nyenyak?",
    4 => "Apakah Anda mudah ketakutan?",
    5 => "Apakah tangan Anda gemetar?",
    6 => "Apakah Anda merasa gugup, tegang, atau cemas?",
    7 => "Apakah pencernaan Anda terganggu?",
    8 => "Apakah Anda sulit berpikir jernih?",
    9 => "Apakah Anda merasa tidak bahagia?",
    10 => "Apakah Anda lebih banyak menangis daripada biasanya?",
    11 => "Apakah Anda sulit menikmati kegiatan sehari-hari?",
    12 => "Apakah Anda sulit mengambil keputusan?",
    13 => "Apakah pekerjaan sehari-hari Anda terbengkalai?",
    14 => "Apakah Anda tidak mampu berperan dalam kehidupan?",
    15 => "Apakah Anda kehilangan minat terhadap berbagai hal?",
    16 => "Apakah Anda merasa tidak berharga?",
    17 => "Apakah Anda pernah berpikir untuk mengakhiri hidup?",
    18 => "Apakah Anda merasa lelah sepanjang waktu?",
    19 => "Apakah Anda merasa tidak nyaman pada perut?",
    20 => "Apakah Anda mudah lelah?",
    21 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain untuk meringankan perasaan tersebut?",
    22 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain lebih banyak dari biasanya?",
    23 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang penggunaan obat penenang, obat tidur, analgesik, atau obat lain tersebut?",
    24 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    25 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol (bir, anggur, minuman keras)?",
    26 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol lebih banyak dari biasanya?",
    27 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?",
    28 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    29 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?"
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hasil Screening SRQ-29 - <?= htmlspecialchars($nama_pasien) ?> (<?= htmlspecialchars($no_rekam_medis) ?>)</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* RESET STYLE */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', 'Helvetica Neue', Arial, sans-serif;
            font-size: 12pt;
            width: 100%;
            margin: 0;
            padding: 20px;
            line-height: 1.5;
            color: #333;
            background: #f5f5f5;
        }
        
        /* KONTAINER UTAMA */
        .container {
            width: 100%;
            max-width: 1000px;
            margin: 0 auto;
            padding: 0;
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        /* HEADER */
        .header {
            width: 100%;
            padding: 20px;
            background-color: #1e5799;
            color: white;
            text-align: center;
        }
        
        .header h1 {
            font-size: 20pt;
            margin-bottom: 5px;
            font-weight: 600;
        }
        
        .header h2 {
            font-size: 14pt;
            font-weight: 400;
            opacity: 0.9;
        }
        
        /* INFORMASI PASIEN */
        .patient-info {
            padding: 20px;
            background-color: #f8f9fa;
            border-bottom: 1px solid #e1e8ed;
        }
        
        .patient-info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }
        
        .patient-info-item {
            display: flex;
            margin-bottom: 5px;
        }
        
        .info-label {
            font-weight: 600;
            width: 40%;
            color: #555;
        }
        
        .info-value {
            width: 60%;
            font-weight: 500;
        }
        
        /* CONTENT */
        .content {
            padding: 20px;
        }
        
        /* SECTION TITLE */
        .section-title {
            margin-top: 20px;
            margin-bottom: 15px;
            font-size: 16pt;
            font-weight: 600;
            color: #1e5799;
            border-bottom: 2px solid #1e5799;
            padding-bottom: 5px;
        }
        
        /* SCORE SUMMARY */
        .score-summary {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .score-item {
            background-color: #f8f9fa;
            border-radius: 5px;
            padding: 15px;
            border-left: 3px solid #1e5799;
        }
        
        .score-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 5px;
            font-size: 12pt;
        }
        
        .score-value {
            font-size: 14pt;
            font-weight: 500;
        }
        
        .score-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-weight: bold;
            color: white;
            margin-left: 10px;
        }
        
        .score-low {
            background-color: #28a745;
        }
        
        .score-medium {
            background-color: #ffc107;
            color: #212529;
        }
        
        .score-high {
            background-color: #dc3545;
        }
        
        /* QUESTIONS GRID */
        .questions-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .question-row {
            display: flex;
            align-items: center;
            padding: 10px 15px;
            background-color: #f8f9fa;
            border-radius: 5px;
            border-left: 3px solid #1e5799;
        }
        
        .question-number {
            width: 30px;
            height: 30px;
            background-color: #1e5799;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 15px;
            flex-shrink: 0;
        }
        
        .question-text {
            flex: 1;
            font-weight: 500;
            color: #333;
        }
        
        .answer-indicator {
            margin-left: 15px;
            flex-shrink: 0;
        }
        
        .answer-yes {
            color: #dc3545;
            font-weight: bold;
        }
        
        .answer-no {
            color: #28a745;
            font-weight: bold;
        }
        
        /* KETERANGAN BOX */
        .keterangan-box {
            background-color: #f8f9fa;
            border: 1px solid #e1e8ed;
            border-left: 3px solid #1e5799;
            border-radius: 5px;
            padding: 15px;
            margin: 20px 0;
        }
        
        .keterangan-box .keterangan-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 10px;
            font-size: 14pt;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .keterangan-box .keterangan-text {
            font-size: 12pt;
            line-height: 1.6;
            white-space: pre-wrap;
        }
        
        .keterangan-textarea {
            width: 100%;
            min-height: 100px;
            padding: 10px;
            border: 1px solid #ced4da;
            border-radius: 4px;
            font-family: inherit;
            font-size: 12pt;
            line-height: 1.6;
            resize: vertical;
        }
        
        .edit-btn, .save-btn, .cancel-btn {
            padding: 5px 10px;
            font-size: 10pt;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            margin-left: 5px;
        }
        
        .edit-btn {
            background-color: #17a2b8;
            color: white;
        }
        
        .edit-btn:hover {
            background-color: #138496;
        }
        
        .save-btn {
            background-color: #28a745;
            color: white;
        }
        
        .save-btn:hover {
            background-color: #218838;
        }
        
        .cancel-btn {
            background-color: #6c757d;
            color: white;
        }
        
        .cancel-btn:hover {
            background-color: #5a6268;
        }
        
        .edit-mode {
            display: none;
        }
        
        .view-mode {
            display: block;
        }
        
        /* EMPTY MESSAGE */
        .empty-message {
            text-align: center;
            padding: 30px;
            color: #666;
        }
        
        .empty-message h3 {
            margin-bottom: 10px;
            color: #1e5799;
        }
        
        /* FOOTER */
        .footer {
            padding: 15px 20px;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .footer-info {
            font-size: 10pt;
            color: #666;
        }
        
        /* TOMBOL TUTUP KHUSUS UNTUK POPUP */
        .popup-close-container {
            padding: 15px 20px;
            text-align: center;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
        }
        
        .popup-close-btn {
            padding: 8px 16px;
            background-color: #6c757d;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12pt;
        }
        
        .popup-close-btn:hover {
            background-color: #5a6268;
        }
        
        /* NOTIFICATION */
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 15px 20px;
            border-radius: 5px;
            color: white;
            font-weight: 500;
            z-index: 1000;
            display: none;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .notification.success {
            background-color: #28a745;
        }
        
        .notification.error {
            background-color: #dc3545;
        }
        
        /* STYLE KHUSUS UNTUK TAMPILAN DI POPUP */
        body.popup-mode {
            padding: 10px;
            background: white;
        }
        
        .popup-mode .container {
            box-shadow: none;
            border-radius: 0;
        }
    </style>
</head>
<body class="popup-mode">
    <div class="container">
        <div class="header">
            <h1>HASIL SCREENING SRQ-29</h1>
            <h2>Self Reporting Questionnaire 29</h2>
        </div>
        
        <div class="patient-info">
            <div class="patient-info-grid">
                <div class="patient-info-item">
                    <div class="info-label">Nama</div>
                    <div class="info-value"><?= htmlspecialchars($nama_pasien) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">No. RM</div>
                    <div class="info-value"><?= htmlspecialchars($no_rekam_medis) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Umur/Jenis Kelamin</div>
                    <div class="info-value"><?= htmlspecialchars($umur) ?> / <?= htmlspecialchars($jenis_kelamin) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal MCU</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($registrasi['tanggal'])) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Instansi/Perusahaan</div>
                    <div class="info-value"><?= htmlspecialchars($perusahaan) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal Screening</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($data_srq['tanggal_screening'])) ?></div>
                </div>
            </div>
        </div>
        
        <div class="content">
            <?php if (!$has_srq_data): ?>
                <div class="empty-message">
                    <h3>Belum Ada Data Hasil Screening SRQ-29</h3>
                    <p>Data hasil screening SRQ-29 untuk pasien ini belum tersedia.</p>
                </div>
            <?php else: ?>
                <div class="section-title">RINGKASAN HASIL SCREENING</div>
                
                <div class="score-summary">
                    <div class="score-item">
                        <div class="score-label">Total Skor</div>
                        <div class="score-value">
                            <?= htmlspecialchars($data_srq['total_score']) ?>
                            <?php
                            $score = $data_srq['total_score'] ?? 0;
                            $interpretasi = $data_srq['interpretasi'] ?? '';
                            if (empty($interpretasi)) {
                                if ($score >= 6) {
                                    $interpretasi = 'Risiko Tinggi';
                                    $score_class = 'score-high';
                                } elseif ($score >= 3) {
                                    $interpretasi = 'Risiko Sedang';
                                    $score_class = 'score-medium';
                                } else {
                                    $interpretasi = 'Risiko Rendah';
                                    $score_class = 'score-low';
                                }
                            } else {
                                $score_class = ($interpretasi == 'Risiko Tinggi') ? 'score-high' : 
                                              (($interpretasi == 'Risiko Sedang') ? 'score-medium' : 'score-low');
                            }
                            ?>
                            <span class="score-badge <?= $score_class ?>"><?= htmlspecialchars($interpretasi) ?></span>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Jawaban "Ya"</div>
                        <div class="score-value">
                            <?php
                            $yes_count = 0;
                            for ($i = 1; $i <= 29; $i++) {
                                if (($data_srq["q{$i}"] ?? 'T') == 'Y') {
                                    $yes_count++;
                                }
                            }
                            echo $yes_count . ' dari 29 pertanyaan';
                            ?>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Dokter Pemeriksa</div>
                        <div class="score-value"><?= htmlspecialchars($data_srq['nama_dokter']) ?></div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Interpretasi Skor</div>
                        <div class="score-value">
                            <small>
                                0-2: Risiko Rendah<br>
                                3-5: Risiko Sedang<br>
                                6+: Risiko Tinggi
                            </small>
                        </div>
                    </div>
                </div>
                
                <div class="section-title">DAFTAR PERTANYAAN DAN JAWABAN</div>
                
                <div class="questions-grid">
                    <?php for ($i = 1; $i <= 29; $i++): 
                        $answer = $data_srq["q{$i}"] ?? 'T';
                        $is_yes = $answer === 'Y';
                        $question_text = $questions[$i] ?? "Pertanyaan $i";
                    ?>
                    <div class="question-row">
                        <div class="question-number"><?= $i ?></div>
                        <div class="question-text"><?= htmlspecialchars($question_text) ?></div>
                        <div class="answer-indicator">
                            <?php if ($is_yes): ?>
                                <span class="answer-yes"><i class="fas fa-check-circle"></i> Ya</span>
                            <?php else: ?>
                                <span class="answer-no"><i class="fas fa-times-circle"></i> Tidak</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endfor; ?>
                </div>
                
                <div class="keterangan-box">
                    <div class="keterangan-label">
                        KETERANGAN / KESIMPULAN
                        <div class="view-mode">
                            <button class="edit-btn" onclick="editKeterangan()">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                        </div>
                        <div class="edit-mode">
                            <button class="save-btn" onclick="saveKeterangan()">
                                <i class="fas fa-save"></i> Simpan
                            </button>
                            <button class="cancel-btn" onclick="cancelEdit()">
                                <i class="fas fa-times"></i> Batal
                            </button>
                        </div>
                    </div>
                    <div class="keterangan-text view-mode" id="keteranganText"><?= htmlspecialchars($data_srq['keterangan']) ?></div>
                    <textarea class="keterangan-textarea edit-mode" id="keteranganTextarea"><?= htmlspecialchars($data_srq['keterangan']) ?></textarea>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="footer">
            <div class="footer-info">
                Dokter Pemeriksa: <?= htmlspecialchars($data_srq['nama_dokter']) ?>
            </div>
        </div>
        
        <!-- TOMBOL TUTUP KHUSUS UNTUK POPUP -->
        <div class="popup-close-container">
            <button onclick="closePopup()" class="popup-close-btn">
                <i class="fas fa-times mr-1"></i> Tutup Pemeriksaan
            </button>
        </div>
    </div>
    
    <div class="notification" id="notification"></div>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        let originalKeterangan = '';
        
        function editKeterangan() {
            originalKeterangan = $('#keteranganText').text();
            $('#keteranganText').hide();
            $('.view-mode').hide();
            $('#keteranganTextarea').show();
            $('.edit-mode').show();
            $('#keteranganTextarea').focus();
        }
        
        function cancelEdit() {
            $('#keteranganTextarea').val(originalKeterangan);
            $('#keteranganTextarea').hide();
            $('.edit-mode').hide();
            $('#keteranganText').show();
            $('.view-mode').show();
        }
        
        function saveKeterangan() {
            const keterangan = $('#keteranganTextarea').val();
            const srqId = <?= $data_srq['id'] ?>;
            
            $.ajax({
                url: 'update_srq_keterangan.php',
                type: 'POST',
                data: {
                    srq_id: srqId,
                    keterangan: keterangan
                },
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        $('#keteranganText').text(keterangan);
                        $('#keteranganTextarea').hide();
                        $('.edit-mode').hide();
                        $('#keteranganText').show();
                        $('.view-mode').show();
                        showNotification('Keterangan berhasil diperbarui', 'success');
                    } else {
                        showNotification('Gagal memperbarui keterangan: ' + response.message, 'error');
                    }
                },
                error: function() {
                    showNotification('Terjadi kesalahan saat memperbarui keterangan', 'error');
                }
            });
        }
        
        function showNotification(message, type) {
            const notification = $('#notification');
            notification.text(message);
            notification.removeClass('success error').addClass(type);
            notification.fadeIn();
            
            setTimeout(function() {
                notification.fadeOut();
            }, 3000);
        }
        
        // Handle Enter key in textarea
        $('#keteranganTextarea').on('keydown', function(e) {
            if (e.ctrlKey && e.keyCode === 13) {
                e.preventDefault();
                saveKeterangan();
            }
        });
        
        // Fungsi untuk menutup popup (komunikasi dengan parent window)
        function closePopup() {
            if (window.parent && window.parent.closePopup) {
                window.parent.closePopup();
            } else {
                // Fallback jika diakses langsung
                window.close();
            }
        }
        
        // Deteksi jika diakses dalam iframe
        if (window !== window.top) {
            // Diakses dalam iframe, sembunyikan tombol close default
            $('.popup-close-container').show();
        } else {
            // Diakses langsung, sembunyikan tombol close popup
            $('.popup-close-container').hide();
        }
    </script>
</body>
</html><?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include '../conf/koneksi.php';

// Ambil parameter yang dibutuhkan
$registrasi_mcu_id = $_GET['registrasi_mcu_id'] ?? null;
$no_rkm_medis = $_GET['no_rkm_medis'] ?? null;

// Validasi parameter
if (empty($registrasi_mcu_id) || empty($no_rkm_medis)) {
    die('<div class="alert alert-danger">ID Registrasi MCU tidak valid</div>');
}

try {
    // Get registration and patient data
    $query_registrasi = $koneksi->query("
        SELECT r.*, p.*, 
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE r.id = '$registrasi_mcu_id'
        LIMIT 1
    ");
    
    if (!$query_registrasi) {
        throw new Exception("Error query registrasi");
    }
    
    if ($query_registrasi->num_rows === 0) {
        throw new Exception("Data registrasi tidak ditemukan");
    }
    
    $registrasi = $query_registrasi->fetch_assoc();
    $pasien = $registrasi;
    $no_rekam_medis = $registrasi['no_rkm_medis'] ?? 'N/A';
    $nama_pasien = $registrasi['nm_pasien'] ?? 'N/A';
    $jenis_kelamin = ($registrasi['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
    $umur = ($registrasi['umur'] ?? '0') . ' tahun';
    $perusahaan = !empty($registrasi['perusahaan']) ? $registrasi['perusahaan'] : '-';

    // Get SRQ-29 results for this registration
    $query_srq = $koneksi->query("
        SELECT s.*, d.nama as nama_dokter
        FROM srq29 s
        LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
        WHERE s.registrasi_mcu_id = '$registrasi_mcu_id'
        LIMIT 1
    ");

    if (!$query_srq) {
        throw new Exception("Error query SRQ-29");
    }

    if ($query_srq->num_rows === 0) {
        // Jika tidak ada hasil SRQ-29, tetap tampilkan data pasien dengan pesan
        $data_srq = [
            'id' => 0,
            'tanggal_screening' => date('Y-m-d'),
            'total_score' => 0,
            'interpretasi' => '',
            'keterangan' => '',
            'nama_dokter' => 'Dokter Pemeriksa'
        ];
        $has_srq_data = false;
        
        // Inisialisasi array jawaban kosong
        for ($i = 1; $i <= 29; $i++) {
            $data_srq["q{$i}"] = 'T';
        }
    } else {
        $data_srq = $query_srq->fetch_assoc();
        $has_srq_data = true;
    }

} catch (Exception $e) {
    exit('<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>');
}

// Daftar pertanyaan SRQ-29
$questions = [
    1 => "Apakah Anda sering merasa sakit kepala?",
    2 => "Apakah nafsu makan Anda buruk?",
    3 => "Apakah tidur Anda tidak nyenyak?",
    4 => "Apakah Anda mudah ketakutan?",
    5 => "Apakah tangan Anda gemetar?",
    6 => "Apakah Anda merasa gugup, tegang, atau cemas?",
    7 => "Apakah pencernaan Anda terganggu?",
    8 => "Apakah Anda sulit berpikir jernih?",
    9 => "Apakah Anda merasa tidak bahagia?",
    10 => "Apakah Anda lebih banyak menangis daripada biasanya?",
    11 => "Apakah Anda sulit menikmati kegiatan sehari-hari?",
    12 => "Apakah Anda sulit mengambil keputusan?",
    13 => "Apakah pekerjaan sehari-hari Anda terbengkalai?",
    14 => "Apakah Anda tidak mampu berperan dalam kehidupan?",
    15 => "Apakah Anda kehilangan minat terhadap berbagai hal?",
    16 => "Apakah Anda merasa tidak berharga?",
    17 => "Apakah Anda pernah berpikir untuk mengakhiri hidup?",
    18 => "Apakah Anda merasa lelah sepanjang waktu?",
    19 => "Apakah Anda merasa tidak nyaman pada perut?",
    20 => "Apakah Anda mudah lelah?",
    21 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain untuk meringankan perasaan tersebut?",
    22 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain lebih banyak dari biasanya?",
    23 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang penggunaan obat penenang, obat tidur, analgesik, atau obat lain tersebut?",
    24 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    25 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol (bir, anggur, minuman keras)?",
    26 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol lebih banyak dari biasanya?",
    27 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?",
    28 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    29 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?"
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hasil Screening SRQ-29 - <?= htmlspecialchars($nama_pasien) ?> (<?= htmlspecialchars($no_rekam_medis) ?>)</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* RESET STYLE */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', 'Helvetica Neue', Arial, sans-serif;
            font-size: 12pt;
            width: 100%;
            margin: 0;
            padding: 20px;
            line-height: 1.5;
            color: #333;
            background: #f5f5f5;
        }
        
        /* KONTAINER UTAMA */
        .container {
            width: 100%;
            max-width: 1000px;
            margin: 0 auto;
            padding: 0;
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        /* HEADER */
        .header {
            width: 100%;
            padding: 20px;
            background-color: #1e5799;
            color: white;
            text-align: center;
        }
        
        .header h1 {
            font-size: 20pt;
            margin-bottom: 5px;
            font-weight: 600;
        }
        
        .header h2 {
            font-size: 14pt;
            font-weight: 400;
            opacity: 0.9;
        }
        
        /* INFORMASI PASIEN */
        .patient-info {
            padding: 20px;
            background-color: #f8f9fa;
            border-bottom: 1px solid #e1e8ed;
        }
        
        .patient-info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }
        
        .patient-info-item {
            display: flex;
            margin-bottom: 5px;
        }
        
        .info-label {
            font-weight: 600;
            width: 40%;
            color: #555;
        }
        
        .info-value {
            width: 60%;
            font-weight: 500;
        }
        
        /* CONTENT */
        .content {
            padding: 20px;
        }
        
        /* SECTION TITLE */
        .section-title {
            margin-top: 20px;
            margin-bottom: 15px;
            font-size: 16pt;
            font-weight: 600;
            color: #1e5799;
            border-bottom: 2px solid #1e5799;
            padding-bottom: 5px;
        }
        
        /* SCORE SUMMARY */
        .score-summary {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .score-item {
            background-color: #f8f9fa;
            border-radius: 5px;
            padding: 15px;
            border-left: 3px solid #1e5799;
        }
        
        .score-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 5px;
            font-size: 12pt;
        }
        
        .score-value {
            font-size: 14pt;
            font-weight: 500;
        }
        
        .score-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-weight: bold;
            color: white;
            margin-left: 10px;
        }
        
        .score-low {
            background-color: #28a745;
        }
        
        .score-medium {
            background-color: #ffc107;
            color: #212529;
        }
        
        .score-high {
            background-color: #dc3545;
        }
        
        /* QUESTIONS GRID */
        .questions-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .question-row {
            display: flex;
            align-items: center;
            padding: 10px 15px;
            background-color: #f8f9fa;
            border-radius: 5px;
            border-left: 3px solid #1e5799;
        }
        
        .question-number {
            width: 30px;
            height: 30px;
            background-color: #1e5799;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 15px;
            flex-shrink: 0;
        }
        
        .question-text {
            flex: 1;
            font-weight: 500;
            color: #333;
        }
        
        .answer-indicator {
            margin-left: 15px;
            flex-shrink: 0;
        }
        
        .answer-yes {
            color: #dc3545;
            font-weight: bold;
        }
        
        .answer-no {
            color: #28a745;
            font-weight: bold;
        }
        
        /* KETERANGAN BOX */
        .keterangan-box {
            background-color: #f8f9fa;
            border: 1px solid #e1e8ed;
            border-left: 3px solid #1e5799;
            border-radius: 5px;
            padding: 15px;
            margin: 20px 0;
        }
        
        .keterangan-box .keterangan-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 10px;
            font-size: 14pt;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .keterangan-box .keterangan-text {
            font-size: 12pt;
            line-height: 1.6;
            white-space: pre-wrap;
        }
        
        .keterangan-textarea {
            width: 100%;
            min-height: 100px;
            padding: 10px;
            border: 1px solid #ced4da;
            border-radius: 4px;
            font-family: inherit;
            font-size: 12pt;
            line-height: 1.6;
            resize: vertical;
        }
        
        .edit-btn, .save-btn, .cancel-btn {
            padding: 5px 10px;
            font-size: 10pt;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            margin-left: 5px;
        }
        
        .edit-btn {
            background-color: #17a2b8;
            color: white;
        }
        
        .edit-btn:hover {
            background-color: #138496;
        }
        
        .save-btn {
            background-color: #28a745;
            color: white;
        }
        
        .save-btn:hover {
            background-color: #218838;
        }
        
        .cancel-btn {
            background-color: #6c757d;
            color: white;
        }
        
        .cancel-btn:hover {
            background-color: #5a6268;
        }
        
        .edit-mode {
            display: none;
        }
        
        .view-mode {
            display: block;
        }
        
        /* EMPTY MESSAGE */
        .empty-message {
            text-align: center;
            padding: 30px;
            color: #666;
        }
        
        .empty-message h3 {
            margin-bottom: 10px;
            color: #1e5799;
        }
        
        /* FOOTER */
        .footer {
            padding: 15px 20px;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .footer-info {
            font-size: 10pt;
            color: #666;
        }
        
        /* TOMBOL TUTUP KHUSUS UNTUK POPUP */
        .popup-close-container {
            padding: 15px 20px;
            text-align: center;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
        }
        
        .popup-close-btn {
            padding: 8px 16px;
            background-color: #6c757d;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12pt;
        }
        
        .popup-close-btn:hover {
            background-color: #5a6268;
        }
        
        /* NOTIFICATION */
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 15px 20px;
            border-radius: 5px;
            color: white;
            font-weight: 500;
            z-index: 1000;
            display: none;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .notification.success {
            background-color: #28a745;
        }
        
        .notification.error {
            background-color: #dc3545;
        }
        
        /* STYLE KHUSUS UNTUK TAMPILAN DI POPUP */
        body.popup-mode {
            padding: 10px;
            background: white;
        }
        
        .popup-mode .container {
            box-shadow: none;
            border-radius: 0;
        }
    </style>
</head>
<body class="popup-mode">
    <div class="container">
        <div class="header">
            <h1>HASIL SCREENING SRQ-29</h1>
            <h2>Self Reporting Questionnaire 29</h2>
        </div>
        
        <div class="patient-info">
            <div class="patient-info-grid">
                <div class="patient-info-item">
                    <div class="info-label">Nama</div>
                    <div class="info-value"><?= htmlspecialchars($nama_pasien) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">No. RM</div>
                    <div class="info-value"><?= htmlspecialchars($no_rekam_medis) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Umur/Jenis Kelamin</div>
                    <div class="info-value"><?= htmlspecialchars($umur) ?> / <?= htmlspecialchars($jenis_kelamin) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal MCU</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($registrasi['tanggal'])) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Instansi/Perusahaan</div>
                    <div class="info-value"><?= htmlspecialchars($perusahaan) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal Screening</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($data_srq['tanggal_screening'])) ?></div>
                </div>
            </div>
        </div>
        
        <div class="content">
            <?php if (!$has_srq_data): ?>
                <div class="empty-message">
                    <h3>Belum Ada Data Hasil Screening SRQ-29</h3>
                    <p>Data hasil screening SRQ-29 untuk pasien ini belum tersedia.</p>
                </div>
            <?php else: ?>
                <div class="section-title">RINGKASAN HASIL SCREENING</div>
                
                <div class="score-summary">
                    <div class="score-item">
                        <div class="score-label">Total Skor</div>
                        <div class="score-value">
                            <?= htmlspecialchars($data_srq['total_score']) ?>
                            <?php
                            $score = $data_srq['total_score'] ?? 0;
                            $interpretasi = $data_srq['interpretasi'] ?? '';
                            if (empty($interpretasi)) {
                                if ($score >= 6) {
                                    $interpretasi = 'Risiko Tinggi';
                                    $score_class = 'score-high';
                                } elseif ($score >= 3) {
                                    $interpretasi = 'Risiko Sedang';
                                    $score_class = 'score-medium';
                                } else {
                                    $interpretasi = 'Risiko Rendah';
                                    $score_class = 'score-low';
                                }
                            } else {
                                $score_class = ($interpretasi == 'Risiko Tinggi') ? 'score-high' : 
                                              (($interpretasi == 'Risiko Sedang') ? 'score-medium' : 'score-low');
                            }
                            ?>
                            <span class="score-badge <?= $score_class ?>"><?= htmlspecialchars($interpretasi) ?></span>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Jawaban "Ya"</div>
                        <div class="score-value">
                            <?php
                            $yes_count = 0;
                            for ($i = 1; $i <= 29; $i++) {
                                if (($data_srq["q{$i}"] ?? 'T') == 'Y') {
                                    $yes_count++;
                                }
                            }
                            echo $yes_count . ' dari 29 pertanyaan';
                            ?>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Dokter Pemeriksa</div>
                        <div class="score-value"><?= htmlspecialchars($data_srq['nama_dokter']) ?></div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Interpretasi Skor</div>
                        <div class="score-value">
                            <small>
                                0-2: Risiko Rendah<br>
                                3-5: Risiko Sedang<br>
                                6+: Risiko Tinggi
                            </small>
                        </div>
                    </div>
                </div>
                
                <div class="section-title">DAFTAR PERTANYAAN DAN JAWABAN</div>
                
                <div class="questions-grid">
                    <?php for ($i = 1; $i <= 29; $i++): 
                        $answer = $data_srq["q{$i}"] ?? 'T';
                        $is_yes = $answer === 'Y';
                        $question_text = $questions[$i] ?? "Pertanyaan $i";
                    ?>
                    <div class="question-row">
                        <div class="question-number"><?= $i ?></div>
                        <div class="question-text"><?= htmlspecialchars($question_text) ?></div>
                        <div class="answer-indicator">
                            <?php if ($is_yes): ?>
                                <span class="answer-yes"><i class="fas fa-check-circle"></i> Ya</span>
                            <?php else: ?>
                                <span class="answer-no"><i class="fas fa-times-circle"></i> Tidak</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endfor; ?>
                </div>
                
                <div class="keterangan-box">
                    <div class="keterangan-label">
                        KETERANGAN / KESIMPULAN
                        <div class="view-mode">
                            <button class="edit-btn" onclick="editKeterangan()">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                        </div>
                        <div class="edit-mode">
                            <button class="save-btn" onclick="saveKeterangan()">
                                <i class="fas fa-save"></i> Simpan
                            </button>
                            <button class="cancel-btn" onclick="cancelEdit()">
                                <i class="fas fa-times"></i> Batal
                            </button>
                        </div>
                    </div>
                    <div class="keterangan-text view-mode" id="keteranganText"><?= htmlspecialchars($data_srq['keterangan']) ?></div>
                    <textarea class="keterangan-textarea edit-mode" id="keteranganTextarea"><?= htmlspecialchars($data_srq['keterangan']) ?></textarea>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="footer">
            <div class="footer-info">
                Dokter Pemeriksa: <?= htmlspecialchars($data_srq['nama_dokter']) ?>
            </div>
        </div>
        
        <!-- TOMBOL TUTUP KHUSUS UNTUK POPUP -->
        <div class="popup-close-container">
            <button onclick="closePopup()" class="popup-close-btn">
                <i class="fas fa-times mr-1"></i> Tutup Pemeriksaan
            </button>
        </div>
    </div>
    
    <div class="notification" id="notification"></div>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        let originalKeterangan = '';
        
        function editKeterangan() {
            originalKeterangan = $('#keteranganText').text();
            $('#keteranganText').hide();
            $('.view-mode').hide();
            $('#keteranganTextarea').show();
            $('.edit-mode').show();
            $('#keteranganTextarea').focus();
        }
        
        function cancelEdit() {
            $('#keteranganTextarea').val(originalKeterangan);
            $('#keteranganTextarea').hide();
            $('.edit-mode').hide();
            $('#keteranganText').show();
            $('.view-mode').show();
        }
        
        function saveKeterangan() {
            const keterangan = $('#keteranganTextarea').val();
            const srqId = <?= $data_srq['id'] ?>;
            
            $.ajax({
                url: 'update_srq_keterangan.php',
                type: 'POST',
                data: {
                    srq_id: srqId,
                    keterangan: keterangan
                },
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        $('#keteranganText').text(keterangan);
                        $('#keteranganTextarea').hide();
                        $('.edit-mode').hide();
                        $('#keteranganText').show();
                        $('.view-mode').show();
                        showNotification('Keterangan berhasil diperbarui', 'success');
                    } else {
                        showNotification('Gagal memperbarui keterangan: ' + response.message, 'error');
                    }
                },
                error: function() {
                    showNotification('Terjadi kesalahan saat memperbarui keterangan', 'error');
                }
            });
        }
        
        function showNotification(message, type) {
            const notification = $('#notification');
            notification.text(message);
            notification.removeClass('success error').addClass(type);
            notification.fadeIn();
            
            setTimeout(function() {
                notification.fadeOut();
            }, 3000);
        }
        
        // Handle Enter key in textarea
        $('#keteranganTextarea').on('keydown', function(e) {
            if (e.ctrlKey && e.keyCode === 13) {
                e.preventDefault();
                saveKeterangan();
            }
        });
        
        // Fungsi untuk menutup popup (komunikasi dengan parent window)
        function closePopup() {
            if (window.parent && window.parent.closePopup) {
                window.parent.closePopup();
            } else {
                // Fallback jika diakses langsung
                window.close();
            }
        }
        
        // Deteksi jika diakses dalam iframe
        if (window !== window.top) {
            // Diakses dalam iframe, sembunyikan tombol close default
            $('.popup-close-container').show();
        } else {
            // Diakses langsung, sembunyikan tombol close popup
            $('.popup-close-container').hide();
        }
    </script>
</body>
</html><?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include '../conf/koneksi.php';

// Ambil parameter yang dibutuhkan
$registrasi_mcu_id = $_GET['registrasi_mcu_id'] ?? null;
$no_rkm_medis = $_GET['no_rkm_medis'] ?? null;

// Validasi parameter
if (empty($registrasi_mcu_id) || empty($no_rkm_medis)) {
    die('<div class="alert alert-danger">ID Registrasi MCU tidak valid</div>');
}

try {
    // Get registration and patient data
    $query_registrasi = $koneksi->query("
        SELECT r.*, p.*, 
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE r.id = '$registrasi_mcu_id'
        LIMIT 1
    ");
    
    if (!$query_registrasi) {
        throw new Exception("Error query registrasi");
    }
    
    if ($query_registrasi->num_rows === 0) {
        throw new Exception("Data registrasi tidak ditemukan");
    }
    
    $registrasi = $query_registrasi->fetch_assoc();
    $pasien = $registrasi;
    $no_rekam_medis = $registrasi['no_rkm_medis'] ?? 'N/A';
    $nama_pasien = $registrasi['nm_pasien'] ?? 'N/A';
    $jenis_kelamin = ($registrasi['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
    $umur = ($registrasi['umur'] ?? '0') . ' tahun';
    $perusahaan = !empty($registrasi['perusahaan']) ? $registrasi['perusahaan'] : '-';

    // Get SRQ-29 results for this registration
    $query_srq = $koneksi->query("
        SELECT s.*, d.nama as nama_dokter
        FROM srq29 s
        LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
        WHERE s.registrasi_mcu_id = '$registrasi_mcu_id'
        LIMIT 1
    ");

    if (!$query_srq) {
        throw new Exception("Error query SRQ-29");
    }

    if ($query_srq->num_rows === 0) {
        // Jika tidak ada hasil SRQ-29, tetap tampilkan data pasien dengan pesan
        $data_srq = [
            'id' => 0,
            'tanggal_screening' => date('Y-m-d'),
            'total_score' => 0,
            'interpretasi' => '',
            'keterangan' => '',
            'nama_dokter' => 'Dokter Pemeriksa'
        ];
        $has_srq_data = false;
        
        // Inisialisasi array jawaban kosong
        for ($i = 1; $i <= 29; $i++) {
            $data_srq["q{$i}"] = 'T';
        }
    } else {
        $data_srq = $query_srq->fetch_assoc();
        $has_srq_data = true;
    }

} catch (Exception $e) {
    exit('<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>');
}

// Daftar pertanyaan SRQ-29
$questions = [
    1 => "Apakah Anda sering merasa sakit kepala?",
    2 => "Apakah nafsu makan Anda buruk?",
    3 => "Apakah tidur Anda tidak nyenyak?",
    4 => "Apakah Anda mudah ketakutan?",
    5 => "Apakah tangan Anda gemetar?",
    6 => "Apakah Anda merasa gugup, tegang, atau cemas?",
    7 => "Apakah pencernaan Anda terganggu?",
    8 => "Apakah Anda sulit berpikir jernih?",
    9 => "Apakah Anda merasa tidak bahagia?",
    10 => "Apakah Anda lebih banyak menangis daripada biasanya?",
    11 => "Apakah Anda sulit menikmati kegiatan sehari-hari?",
    12 => "Apakah Anda sulit mengambil keputusan?",
    13 => "Apakah pekerjaan sehari-hari Anda terbengkalai?",
    14 => "Apakah Anda tidak mampu berperan dalam kehidupan?",
    15 => "Apakah Anda kehilangan minat terhadap berbagai hal?",
    16 => "Apakah Anda merasa tidak berharga?",
    17 => "Apakah Anda pernah berpikir untuk mengakhiri hidup?",
    18 => "Apakah Anda merasa lelah sepanjang waktu?",
    19 => "Apakah Anda merasa tidak nyaman pada perut?",
    20 => "Apakah Anda mudah lelah?",
    21 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain untuk meringankan perasaan tersebut?",
    22 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain lebih banyak dari biasanya?",
    23 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang penggunaan obat penenang, obat tidur, analgesik, atau obat lain tersebut?",
    24 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    25 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol (bir, anggur, minuman keras)?",
    26 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol lebih banyak dari biasanya?",
    27 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?",
    28 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    29 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?"
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hasil Screening SRQ-29 - <?= htmlspecialchars($nama_pasien) ?> (<?= htmlspecialchars($no_rekam_medis) ?>)</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* RESET STYLE */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', 'Helvetica Neue', Arial, sans-serif;
            font-size: 12pt;
            width: 100%;
            margin: 0;
            padding: 20px;
            line-height: 1.5;
            color: #333;
            background: #f5f5f5;
        }
        
        /* KONTAINER UTAMA */
        .container {
            width: 100%;
            max-width: 1000px;
            margin: 0 auto;
            padding: 0;
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        /* HEADER */
        .header {
            width: 100%;
            padding: 20px;
            background-color: #1e5799;
            color: white;
            text-align: center;
        }
        
        .header h1 {
            font-size: 20pt;
            margin-bottom: 5px;
            font-weight: 600;
        }
        
        .header h2 {
            font-size: 14pt;
            font-weight: 400;
            opacity: 0.9;
        }
        
        /* INFORMASI PASIEN */
        .patient-info {
            padding: 20px;
            background-color: #f8f9fa;
            border-bottom: 1px solid #e1e8ed;
        }
        
        .patient-info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }
        
        .patient-info-item {
            display: flex;
            margin-bottom: 5px;
        }
        
        .info-label {
            font-weight: 600;
            width: 40%;
            color: #555;
        }
        
        .info-value {
            width: 60%;
            font-weight: 500;
        }
        
        /* CONTENT */
        .content {
            padding: 20px;
        }
        
        /* SECTION TITLE */
        .section-title {
            margin-top: 20px;
            margin-bottom: 15px;
            font-size: 16pt;
            font-weight: 600;
            color: #1e5799;
            border-bottom: 2px solid #1e5799;
            padding-bottom: 5px;
        }
        
        /* SCORE SUMMARY */
        .score-summary {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .score-item {
            background-color: #f8f9fa;
            border-radius: 5px;
            padding: 15px;
            border-left: 3px solid #1e5799;
        }
        
        .score-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 5px;
            font-size: 12pt;
        }
        
        .score-value {
            font-size: 14pt;
            font-weight: 500;
        }
        
        .score-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-weight: bold;
            color: white;
            margin-left: 10px;
        }
        
        .score-low {
            background-color: #28a745;
        }
        
        .score-medium {
            background-color: #ffc107;
            color: #212529;
        }
        
        .score-high {
            background-color: #dc3545;
        }
        
        /* QUESTIONS GRID */
        .questions-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .question-row {
            display: flex;
            align-items: center;
            padding: 10px 15px;
            background-color: #f8f9fa;
            border-radius: 5px;
            border-left: 3px solid #1e5799;
        }
        
        .question-number {
            width: 30px;
            height: 30px;
            background-color: #1e5799;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 15px;
            flex-shrink: 0;
        }
        
        .question-text {
            flex: 1;
            font-weight: 500;
            color: #333;
        }
        
        .answer-indicator {
            margin-left: 15px;
            flex-shrink: 0;
        }
        
        .answer-yes {
            color: #dc3545;
            font-weight: bold;
        }
        
        .answer-no {
            color: #28a745;
            font-weight: bold;
        }
        
        /* KETERANGAN BOX */
        .keterangan-box {
            background-color: #f8f9fa;
            border: 1px solid #e1e8ed;
            border-left: 3px solid #1e5799;
            border-radius: 5px;
            padding: 15px;
            margin: 20px 0;
        }
        
        .keterangan-box .keterangan-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 10px;
            font-size: 14pt;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .keterangan-box .keterangan-text {
            font-size: 12pt;
            line-height: 1.6;
            white-space: pre-wrap;
        }
        
        .keterangan-textarea {
            width: 100%;
            min-height: 100px;
            padding: 10px;
            border: 1px solid #ced4da;
            border-radius: 4px;
            font-family: inherit;
            font-size: 12pt;
            line-height: 1.6;
            resize: vertical;
        }
        
        .edit-btn, .save-btn, .cancel-btn {
            padding: 5px 10px;
            font-size: 10pt;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            margin-left: 5px;
        }
        
        .edit-btn {
            background-color: #17a2b8;
            color: white;
        }
        
        .edit-btn:hover {
            background-color: #138496;
        }
        
        .save-btn {
            background-color: #28a745;
            color: white;
        }
        
        .save-btn:hover {
            background-color: #218838;
        }
        
        .cancel-btn {
            background-color: #6c757d;
            color: white;
        }
        
        .cancel-btn:hover {
            background-color: #5a6268;
        }
        
        .edit-mode {
            display: none;
        }
        
        .view-mode {
            display: block;
        }
        
        /* EMPTY MESSAGE */
        .empty-message {
            text-align: center;
            padding: 30px;
            color: #666;
        }
        
        .empty-message h3 {
            margin-bottom: 10px;
            color: #1e5799;
        }
        
        /* FOOTER */
        .footer {
            padding: 15px 20px;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .footer-info {
            font-size: 10pt;
            color: #666;
        }
        
        /* TOMBOL TUTUP KHUSUS UNTUK POPUP */
        .popup-close-container {
            padding: 15px 20px;
            text-align: center;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
        }
        
        .popup-close-btn {
            padding: 8px 16px;
            background-color: #6c757d;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12pt;
        }
        
        .popup-close-btn:hover {
            background-color: #5a6268;
        }
        
        /* NOTIFICATION */
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 15px 20px;
            border-radius: 5px;
            color: white;
            font-weight: 500;
            z-index: 1000;
            display: none;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .notification.success {
            background-color: #28a745;
        }
        
        .notification.error {
            background-color: #dc3545;
        }
        
        /* STYLE KHUSUS UNTUK TAMPILAN DI POPUP */
        body.popup-mode {
            padding: 10px;
            background: white;
        }
        
        .popup-mode .container {
            box-shadow: none;
            border-radius: 0;
        }
    </style>
</head>
<body class="popup-mode">
    <div class="container">
        <div class="header">
            <h1>HASIL SCREENING SRQ-29</h1>
            <h2>Self Reporting Questionnaire 29</h2>
        </div>
        
        <div class="patient-info">
            <div class="patient-info-grid">
                <div class="patient-info-item">
                    <div class="info-label">Nama</div>
                    <div class="info-value"><?= htmlspecialchars($nama_pasien) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">No. RM</div>
                    <div class="info-value"><?= htmlspecialchars($no_rekam_medis) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Umur/Jenis Kelamin</div>
                    <div class="info-value"><?= htmlspecialchars($umur) ?> / <?= htmlspecialchars($jenis_kelamin) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal MCU</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($registrasi['tanggal'])) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Instansi/Perusahaan</div>
                    <div class="info-value"><?= htmlspecialchars($perusahaan) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal Screening</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($data_srq['tanggal_screening'])) ?></div>
                </div>
            </div>
        </div>
        
        <div class="content">
            <?php if (!$has_srq_data): ?>
                <div class="empty-message">
                    <h3>Belum Ada Data Hasil Screening SRQ-29</h3>
                    <p>Data hasil screening SRQ-29 untuk pasien ini belum tersedia.</p>
                </div>
            <?php else: ?>
                <div class="section-title">RINGKASAN HASIL SCREENING</div>
                
                <div class="score-summary">
                    <div class="score-item">
                        <div class="score-label">Total Skor</div>
                        <div class="score-value">
                            <?= htmlspecialchars($data_srq['total_score']) ?>
                            <?php
                            $score = $data_srq['total_score'] ?? 0;
                            $interpretasi = $data_srq['interpretasi'] ?? '';
                            if (empty($interpretasi)) {
                                if ($score >= 6) {
                                    $interpretasi = 'Risiko Tinggi';
                                    $score_class = 'score-high';
                                } elseif ($score >= 3) {
                                    $interpretasi = 'Risiko Sedang';
                                    $score_class = 'score-medium';
                                } else {
                                    $interpretasi = 'Risiko Rendah';
                                    $score_class = 'score-low';
                                }
                            } else {
                                $score_class = ($interpretasi == 'Risiko Tinggi') ? 'score-high' : 
                                              (($interpretasi == 'Risiko Sedang') ? 'score-medium' : 'score-low');
                            }
                            ?>
                            <span class="score-badge <?= $score_class ?>"><?= htmlspecialchars($interpretasi) ?></span>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Jawaban "Ya"</div>
                        <div class="score-value">
                            <?php
                            $yes_count = 0;
                            for ($i = 1; $i <= 29; $i++) {
                                if (($data_srq["q{$i}"] ?? 'T') == 'Y') {
                                    $yes_count++;
                                }
                            }
                            echo $yes_count . ' dari 29 pertanyaan';
                            ?>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Dokter Pemeriksa</div>
                        <div class="score-value"><?= htmlspecialchars($data_srq['nama_dokter']) ?></div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Interpretasi Skor</div>
                        <div class="score-value">
                            <small>
                                0-2: Risiko Rendah<br>
                                3-5: Risiko Sedang<br>
                                6+: Risiko Tinggi
                            </small>
                        </div>
                    </div>
                </div>
                
                <div class="section-title">DAFTAR PERTANYAAN DAN JAWABAN</div>
                
                <div class="questions-grid">
                    <?php for ($i = 1; $i <= 29; $i++): 
                        $answer = $data_srq["q{$i}"] ?? 'T';
                        $is_yes = $answer === 'Y';
                        $question_text = $questions[$i] ?? "Pertanyaan $i";
                    ?>
                    <div class="question-row">
                        <div class="question-number"><?= $i ?></div>
                        <div class="question-text"><?= htmlspecialchars($question_text) ?></div>
                        <div class="answer-indicator">
                            <?php if ($is_yes): ?>
                                <span class="answer-yes"><i class="fas fa-check-circle"></i> Ya</span>
                            <?php else: ?>
                                <span class="answer-no"><i class="fas fa-times-circle"></i> Tidak</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endfor; ?>
                </div>
                
                <div class="keterangan-box">
                    <div class="keterangan-label">
                        KETERANGAN / KESIMPULAN
                        <div class="view-mode">
                            <button class="edit-btn" onclick="editKeterangan()">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                        </div>
                        <div class="edit-mode">
                            <button class="save-btn" onclick="saveKeterangan()">
                                <i class="fas fa-save"></i> Simpan
                            </button>
                            <button class="cancel-btn" onclick="cancelEdit()">
                                <i class="fas fa-times"></i> Batal
                            </button>
                        </div>
                    </div>
                    <div class="keterangan-text view-mode" id="keteranganText"><?= htmlspecialchars($data_srq['keterangan']) ?></div>
                    <textarea class="keterangan-textarea edit-mode" id="keteranganTextarea"><?= htmlspecialchars($data_srq['keterangan']) ?></textarea>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="footer">
            <div class="footer-info">
                Dokter Pemeriksa: <?= htmlspecialchars($data_srq['nama_dokter']) ?>
            </div>
        </div>
        
        <!-- TOMBOL TUTUP KHUSUS UNTUK POPUP -->
        <div class="popup-close-container">
            <button onclick="closePopup()" class="popup-close-btn">
                <i class="fas fa-times mr-1"></i> Tutup Pemeriksaan
            </button>
        </div>
    </div>
    
    <div class="notification" id="notification"></div>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        let originalKeterangan = '';
        
        function editKeterangan() {
            originalKeterangan = $('#keteranganText').text();
            $('#keteranganText').hide();
            $('.view-mode').hide();
            $('#keteranganTextarea').show();
            $('.edit-mode').show();
            $('#keteranganTextarea').focus();
        }
        
        function cancelEdit() {
            $('#keteranganTextarea').val(originalKeterangan);
            $('#keteranganTextarea').hide();
            $('.edit-mode').hide();
            $('#keteranganText').show();
            $('.view-mode').show();
        }
        
        function saveKeterangan() {
            const keterangan = $('#keteranganTextarea').val();
            const srqId = <?= $data_srq['id'] ?>;
            
            $.ajax({
                url: 'update_srq_keterangan.php',
                type: 'POST',
                data: {
                    srq_id: srqId,
                    keterangan: keterangan
                },
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        $('#keteranganText').text(keterangan);
                        $('#keteranganTextarea').hide();
                        $('.edit-mode').hide();
                        $('#keteranganText').show();
                        $('.view-mode').show();
                        showNotification('Keterangan berhasil diperbarui', 'success');
                    } else {
                        showNotification('Gagal memperbarui keterangan: ' + response.message, 'error');
                    }
                },
                error: function() {
                    showNotification('Terjadi kesalahan saat memperbarui keterangan', 'error');
                }
            });
        }
        
        function showNotification(message, type) {
            const notification = $('#notification');
            notification.text(message);
            notification.removeClass('success error').addClass(type);
            notification.fadeIn();
            
            setTimeout(function() {
                notification.fadeOut();
            }, 3000);
        }
        
        // Handle Enter key in textarea
        $('#keteranganTextarea').on('keydown', function(e) {
            if (e.ctrlKey && e.keyCode === 13) {
                e.preventDefault();
                saveKeterangan();
            }
        });
        
        // Fungsi untuk menutup popup (komunikasi dengan parent window)
        function closePopup() {
            if (window.parent && window.parent.closePopup) {
                window.parent.closePopup();
            } else {
                // Fallback jika diakses langsung
                window.close();
            }
        }
        
        // Deteksi jika diakses dalam iframe
        if (window !== window.top) {
            // Diakses dalam iframe, sembunyikan tombol close default
            $('.popup-close-container').show();
        } else {
            // Diakses langsung, sembunyikan tombol close popup
            $('.popup-close-container').hide();
        }
    </script>
</body>
</html><?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include '../conf/koneksi.php';

// Ambil parameter yang dibutuhkan
$registrasi_mcu_id = $_GET['registrasi_mcu_id'] ?? null;
$no_rkm_medis = $_GET['no_rkm_medis'] ?? null;

// Validasi parameter
if (empty($registrasi_mcu_id) || empty($no_rkm_medis)) {
    die('<div class="alert alert-danger">ID Registrasi MCU tidak valid</div>');
}

try {
    // Get registration and patient data
    $query_registrasi = $koneksi->query("
        SELECT r.*, p.*, 
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE r.id = '$registrasi_mcu_id'
        LIMIT 1
    ");
    
    if (!$query_registrasi) {
        throw new Exception("Error query registrasi");
    }
    
    if ($query_registrasi->num_rows === 0) {
        throw new Exception("Data registrasi tidak ditemukan");
    }
    
    $registrasi = $query_registrasi->fetch_assoc();
    $pasien = $registrasi;
    $no_rekam_medis = $registrasi['no_rkm_medis'] ?? 'N/A';
    $nama_pasien = $registrasi['nm_pasien'] ?? 'N/A';
    $jenis_kelamin = ($registrasi['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
    $umur = ($registrasi['umur'] ?? '0') . ' tahun';
    $perusahaan = !empty($registrasi['perusahaan']) ? $registrasi['perusahaan'] : '-';

    // Get SRQ-29 results for this registration
    $query_srq = $koneksi->query("
        SELECT s.*, d.nama as nama_dokter
        FROM srq29 s
        LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
        WHERE s.registrasi_mcu_id = '$registrasi_mcu_id'
        LIMIT 1
    ");

    if (!$query_srq) {
        throw new Exception("Error query SRQ-29");
    }

    if ($query_srq->num_rows === 0) {
        // Jika tidak ada hasil SRQ-29, tetap tampilkan data pasien dengan pesan
        $data_srq = [
            'id' => 0,
            'tanggal_screening' => date('Y-m-d'),
            'total_score' => 0,
            'interpretasi' => '',
            'keterangan' => '',
            'nama_dokter' => 'Dokter Pemeriksa'
        ];
        $has_srq_data = false;
        
        // Inisialisasi array jawaban kosong
        for ($i = 1; $i <= 29; $i++) {
            $data_srq["q{$i}"] = 'T';
        }
    } else {
        $data_srq = $query_srq->fetch_assoc();
        $has_srq_data = true;
    }

} catch (Exception $e) {
    exit('<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>');
}

// Daftar pertanyaan SRQ-29
$questions = [
    1 => "Apakah Anda sering merasa sakit kepala?",
    2 => "Apakah nafsu makan Anda buruk?",
    3 => "Apakah tidur Anda tidak nyenyak?",
    4 => "Apakah Anda mudah ketakutan?",
    5 => "Apakah tangan Anda gemetar?",
    6 => "Apakah Anda merasa gugup, tegang, atau cemas?",
    7 => "Apakah pencernaan Anda terganggu?",
    8 => "Apakah Anda sulit berpikir jernih?",
    9 => "Apakah Anda merasa tidak bahagia?",
    10 => "Apakah Anda lebih banyak menangis daripada biasanya?",
    11 => "Apakah Anda sulit menikmati kegiatan sehari-hari?",
    12 => "Apakah Anda sulit mengambil keputusan?",
    13 => "Apakah pekerjaan sehari-hari Anda terbengkalai?",
    14 => "Apakah Anda tidak mampu berperan dalam kehidupan?",
    15 => "Apakah Anda kehilangan minat terhadap berbagai hal?",
    16 => "Apakah Anda merasa tidak berharga?",
    17 => "Apakah Anda pernah berpikir untuk mengakhiri hidup?",
    18 => "Apakah Anda merasa lelah sepanjang waktu?",
    19 => "Apakah Anda merasa tidak nyaman pada perut?",
    20 => "Apakah Anda mudah lelah?",
    21 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain untuk meringankan perasaan tersebut?",
    22 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain lebih banyak dari biasanya?",
    23 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang penggunaan obat penenang, obat tidur, analgesik, atau obat lain tersebut?",
    24 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    25 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol (bir, anggur, minuman keras)?",
    26 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol lebih banyak dari biasanya?",
    27 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?",
    28 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    29 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?"
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hasil Screening SRQ-29 - <?= htmlspecialchars($nama_pasien) ?> (<?= htmlspecialchars($no_rekam_medis) ?>)</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* RESET STYLE */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', 'Helvetica Neue', Arial, sans-serif;
            font-size: 12pt;
            width: 100%;
            margin: 0;
            padding: 20px;
            line-height: 1.5;
            color: #333;
            background: #f5f5f5;
        }
        
        /* KONTAINER UTAMA */
        .container {
            width: 100%;
            max-width: 1000px;
            margin: 0 auto;
            padding: 0;
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        /* HEADER */
        .header {
            width: 100%;
            padding: 20px;
            background-color: #1e5799;
            color: white;
            text-align: center;
        }
        
        .header h1 {
            font-size: 20pt;
            margin-bottom: 5px;
            font-weight: 600;
        }
        
        .header h2 {
            font-size: 14pt;
            font-weight: 400;
            opacity: 0.9;
        }
        
        /* INFORMASI PASIEN */
        .patient-info {
            padding: 20px;
            background-color: #f8f9fa;
            border-bottom: 1px solid #e1e8ed;
        }
        
        .patient-info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }
        
        .patient-info-item {
            display: flex;
            margin-bottom: 5px;
        }
        
        .info-label {
            font-weight: 600;
            width: 40%;
            color: #555;
        }
        
        .info-value {
            width: 60%;
            font-weight: 500;
        }
        
        /* CONTENT */
        .content {
            padding: 20px;
        }
        
        /* SECTION TITLE */
        .section-title {
            margin-top: 20px;
            margin-bottom: 15px;
            font-size: 16pt;
            font-weight: 600;
            color: #1e5799;
            border-bottom: 2px solid #1e5799;
            padding-bottom: 5px;
        }
        
        /* SCORE SUMMARY */
        .score-summary {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .score-item {
            background-color: #f8f9fa;
            border-radius: 5px;
            padding: 15px;
            border-left: 3px solid #1e5799;
        }
        
        .score-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 5px;
            font-size: 12pt;
        }
        
        .score-value {
            font-size: 14pt;
            font-weight: 500;
        }
        
        .score-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-weight: bold;
            color: white;
            margin-left: 10px;
        }
        
        .score-low {
            background-color: #28a745;
        }
        
        .score-medium {
            background-color: #ffc107;
            color: #212529;
        }
        
        .score-high {
            background-color: #dc3545;
        }
        
        /* QUESTIONS GRID */
        .questions-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .question-row {
            display: flex;
            align-items: center;
            padding: 10px 15px;
            background-color: #f8f9fa;
            border-radius: 5px;
            border-left: 3px solid #1e5799;
        }
        
        .question-number {
            width: 30px;
            height: 30px;
            background-color: #1e5799;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 15px;
            flex-shrink: 0;
        }
        
        .question-text {
            flex: 1;
            font-weight: 500;
            color: #333;
        }
        
        .answer-indicator {
            margin-left: 15px;
            flex-shrink: 0;
        }
        
        .answer-yes {
            color: #dc3545;
            font-weight: bold;
        }
        
        .answer-no {
            color: #28a745;
            font-weight: bold;
        }
        
        /* KETERANGAN BOX */
        .keterangan-box {
            background-color: #f8f9fa;
            border: 1px solid #e1e8ed;
            border-left: 3px solid #1e5799;
            border-radius: 5px;
            padding: 15px;
            margin: 20px 0;
        }
        
        .keterangan-box .keterangan-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 10px;
            font-size: 14pt;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .keterangan-box .keterangan-text {
            font-size: 12pt;
            line-height: 1.6;
            white-space: pre-wrap;
        }
        
        .keterangan-textarea {
            width: 100%;
            min-height: 100px;
            padding: 10px;
            border: 1px solid #ced4da;
            border-radius: 4px;
            font-family: inherit;
            font-size: 12pt;
            line-height: 1.6;
            resize: vertical;
        }
        
        .edit-btn, .save-btn, .cancel-btn {
            padding: 5px 10px;
            font-size: 10pt;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            margin-left: 5px;
        }
        
        .edit-btn {
            background-color: #17a2b8;
            color: white;
        }
        
        .edit-btn:hover {
            background-color: #138496;
        }
        
        .save-btn {
            background-color: #28a745;
            color: white;
        }
        
        .save-btn:hover {
            background-color: #218838;
        }
        
        .cancel-btn {
            background-color: #6c757d;
            color: white;
        }
        
        .cancel-btn:hover {
            background-color: #5a6268;
        }
        
        .edit-mode {
            display: none;
        }
        
        .view-mode {
            display: block;
        }
        
        /* EMPTY MESSAGE */
        .empty-message {
            text-align: center;
            padding: 30px;
            color: #666;
        }
        
        .empty-message h3 {
            margin-bottom: 10px;
            color: #1e5799;
        }
        
        /* FOOTER */
        .footer {
            padding: 15px 20px;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .footer-info {
            font-size: 10pt;
            color: #666;
        }
        
        /* TOMBOL TUTUP KHUSUS UNTUK POPUP */
        .popup-close-container {
            padding: 15px 20px;
            text-align: center;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
        }
        
        .popup-close-btn {
            padding: 8px 16px;
            background-color: #6c757d;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12pt;
        }
        
        .popup-close-btn:hover {
            background-color: #5a6268;
        }
        
        /* NOTIFICATION */
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 15px 20px;
            border-radius: 5px;
            color: white;
            font-weight: 500;
            z-index: 1000;
            display: none;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .notification.success {
            background-color: #28a745;
        }
        
        .notification.error {
            background-color: #dc3545;
        }
        
        /* STYLE KHUSUS UNTUK TAMPILAN DI POPUP */
        body.popup-mode {
            padding: 10px;
            background: white;
        }
        
        .popup-mode .container {
            box-shadow: none;
            border-radius: 0;
        }
    </style>
</head>
<body class="popup-mode">
    <div class="container">
        <div class="header">
            <h1>HASIL SCREENING SRQ-29</h1>
            <h2>Self Reporting Questionnaire 29</h2>
        </div>
        
        <div class="patient-info">
            <div class="patient-info-grid">
                <div class="patient-info-item">
                    <div class="info-label">Nama</div>
                    <div class="info-value"><?= htmlspecialchars($nama_pasien) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">No. RM</div>
                    <div class="info-value"><?= htmlspecialchars($no_rekam_medis) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Umur/Jenis Kelamin</div>
                    <div class="info-value"><?= htmlspecialchars($umur) ?> / <?= htmlspecialchars($jenis_kelamin) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal MCU</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($registrasi['tanggal'])) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Instansi/Perusahaan</div>
                    <div class="info-value"><?= htmlspecialchars($perusahaan) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal Screening</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($data_srq['tanggal_screening'])) ?></div>
                </div>
            </div>
        </div>
        
        <div class="content">
            <?php if (!$has_srq_data): ?>
                <div class="empty-message">
                    <h3>Belum Ada Data Hasil Screening SRQ-29</h3>
                    <p>Data hasil screening SRQ-29 untuk pasien ini belum tersedia.</p>
                </div>
            <?php else: ?>
                <div class="section-title">RINGKASAN HASIL SCREENING</div>
                
                <div class="score-summary">
                    <div class="score-item">
                        <div class="score-label">Total Skor</div>
                        <div class="score-value">
                            <?= htmlspecialchars($data_srq['total_score']) ?>
                            <?php
                            $score = $data_srq['total_score'] ?? 0;
                            $interpretasi = $data_srq['interpretasi'] ?? '';
                            if (empty($interpretasi)) {
                                if ($score >= 6) {
                                    $interpretasi = 'Risiko Tinggi';
                                    $score_class = 'score-high';
                                } elseif ($score >= 3) {
                                    $interpretasi = 'Risiko Sedang';
                                    $score_class = 'score-medium';
                                } else {
                                    $interpretasi = 'Risiko Rendah';
                                    $score_class = 'score-low';
                                }
                            } else {
                                $score_class = ($interpretasi == 'Risiko Tinggi') ? 'score-high' : 
                                              (($interpretasi == 'Risiko Sedang') ? 'score-medium' : 'score-low');
                            }
                            ?>
                            <span class="score-badge <?= $score_class ?>"><?= htmlspecialchars($interpretasi) ?></span>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Jawaban "Ya"</div>
                        <div class="score-value">
                            <?php
                            $yes_count = 0;
                            for ($i = 1; $i <= 29; $i++) {
                                if (($data_srq["q{$i}"] ?? 'T') == 'Y') {
                                    $yes_count++;
                                }
                            }
                            echo $yes_count . ' dari 29 pertanyaan';
                            ?>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Dokter Pemeriksa</div>
                        <div class="score-value"><?= htmlspecialchars($data_srq['nama_dokter']) ?></div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Interpretasi Skor</div>
                        <div class="score-value">
                            <small>
                                0-2: Risiko Rendah<br>
                                3-5: Risiko Sedang<br>
                                6+: Risiko Tinggi
                            </small>
                        </div>
                    </div>
                </div>
                
                <div class="section-title">DAFTAR PERTANYAAN DAN JAWABAN</div>
                
                <div class="questions-grid">
                    <?php for ($i = 1; $i <= 29; $i++): 
                        $answer = $data_srq["q{$i}"] ?? 'T';
                        $is_yes = $answer === 'Y';
                        $question_text = $questions[$i] ?? "Pertanyaan $i";
                    ?>
                    <div class="question-row">
                        <div class="question-number"><?= $i ?></div>
                        <div class="question-text"><?= htmlspecialchars($question_text) ?></div>
                        <div class="answer-indicator">
                            <?php if ($is_yes): ?>
                                <span class="answer-yes"><i class="fas fa-check-circle"></i> Ya</span>
                            <?php else: ?>
                                <span class="answer-no"><i class="fas fa-times-circle"></i> Tidak</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endfor; ?>
                </div>
                
                <div class="keterangan-box">
                    <div class="keterangan-label">
                        KETERANGAN / KESIMPULAN
                        <div class="view-mode">
                            <button class="edit-btn" onclick="editKeterangan()">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                        </div>
                        <div class="edit-mode">
                            <button class="save-btn" onclick="saveKeterangan()">
                                <i class="fas fa-save"></i> Simpan
                            </button>
                            <button class="cancel-btn" onclick="cancelEdit()">
                                <i class="fas fa-times"></i> Batal
                            </button>
                        </div>
                    </div>
                    <div class="keterangan-text view-mode" id="keteranganText"><?= htmlspecialchars($data_srq['keterangan']) ?></div>
                    <textarea class="keterangan-textarea edit-mode" id="keteranganTextarea"><?= htmlspecialchars($data_srq['keterangan']) ?></textarea>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="footer">
            <div class="footer-info">
                Dokter Pemeriksa: <?= htmlspecialchars($data_srq['nama_dokter']) ?>
            </div>
        </div>
        
        <!-- TOMBOL TUTUP KHUSUS UNTUK POPUP -->
        <div class="popup-close-container">
            <button onclick="closePopup()" class="popup-close-btn">
                <i class="fas fa-times mr-1"></i> Tutup Pemeriksaan
            </button>
        </div>
    </div>
    
    <div class="notification" id="notification"></div>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        let originalKeterangan = '';
        
        function editKeterangan() {
            originalKeterangan = $('#keteranganText').text();
            $('#keteranganText').hide();
            $('.view-mode').hide();
            $('#keteranganTextarea').show();
            $('.edit-mode').show();
            $('#keteranganTextarea').focus();
        }
        
        function cancelEdit() {
            $('#keteranganTextarea').val(originalKeterangan);
            $('#keteranganTextarea').hide();
            $('.edit-mode').hide();
            $('#keteranganText').show();
            $('.view-mode').show();
        }
        
        function saveKeterangan() {
            const keterangan = $('#keteranganTextarea').val();
            const srqId = <?= $data_srq['id'] ?>;
            
            $.ajax({
                url: 'update_srq_keterangan.php',
                type: 'POST',
                data: {
                    srq_id: srqId,
                    keterangan: keterangan
                },
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        $('#keteranganText').text(keterangan);
                        $('#keteranganTextarea').hide();
                        $('.edit-mode').hide();
                        $('#keteranganText').show();
                        $('.view-mode').show();
                        showNotification('Keterangan berhasil diperbarui', 'success');
                    } else {
                        showNotification('Gagal memperbarui keterangan: ' + response.message, 'error');
                    }
                },
                error: function() {
                    showNotification('Terjadi kesalahan saat memperbarui keterangan', 'error');
                }
            });
        }
        
        function showNotification(message, type) {
            const notification = $('#notification');
            notification.text(message);
            notification.removeClass('success error').addClass(type);
            notification.fadeIn();
            
            setTimeout(function() {
                notification.fadeOut();
            }, 3000);
        }
        
        // Handle Enter key in textarea
        $('#keteranganTextarea').on('keydown', function(e) {
            if (e.ctrlKey && e.keyCode === 13) {
                e.preventDefault();
                saveKeterangan();
            }
        });
        
        // Fungsi untuk menutup popup (komunikasi dengan parent window)
        function closePopup() {
            if (window.parent && window.parent.closePopup) {
                window.parent.closePopup();
            } else {
                // Fallback jika diakses langsung
                window.close();
            }
        }
        
        // Deteksi jika diakses dalam iframe
        if (window !== window.top) {
            // Diakses dalam iframe, sembunyikan tombol close default
            $('.popup-close-container').show();
        } else {
            // Diakses langsung, sembunyikan tombol close popup
            $('.popup-close-container').hide();
        }
    </script>
</body>
</html><?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include '../conf/koneksi.php';

// Ambil parameter yang dibutuhkan
$registrasi_mcu_id = $_GET['registrasi_mcu_id'] ?? null;
$no_rkm_medis = $_GET['no_rkm_medis'] ?? null;

// Validasi parameter
if (empty($registrasi_mcu_id) || empty($no_rkm_medis)) {
    die('<div class="alert alert-danger">ID Registrasi MCU tidak valid</div>');
}

try {
    // Get registration and patient data
    $query_registrasi = $koneksi->query("
        SELECT r.*, p.*, 
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE r.id = '$registrasi_mcu_id'
        LIMIT 1
    ");
    
    if (!$query_registrasi) {
        throw new Exception("Error query registrasi");
    }
    
    if ($query_registrasi->num_rows === 0) {
        throw new Exception("Data registrasi tidak ditemukan");
    }
    
    $registrasi = $query_registrasi->fetch_assoc();
    $pasien = $registrasi;
    $no_rekam_medis = $registrasi['no_rkm_medis'] ?? 'N/A';
    $nama_pasien = $registrasi['nm_pasien'] ?? 'N/A';
    $jenis_kelamin = ($registrasi['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
    $umur = ($registrasi['umur'] ?? '0') . ' tahun';
    $perusahaan = !empty($registrasi['perusahaan']) ? $registrasi['perusahaan'] : '-';

    // Get SRQ-29 results for this registration
    $query_srq = $koneksi->query("
        SELECT s.*, d.nama as nama_dokter
        FROM srq29 s
        LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
        WHERE s.registrasi_mcu_id = '$registrasi_mcu_id'
        LIMIT 1
    ");

    if (!$query_srq) {
        throw new Exception("Error query SRQ-29");
    }

    if ($query_srq->num_rows === 0) {
        // Jika tidak ada hasil SRQ-29, tetap tampilkan data pasien dengan pesan
        $data_srq = [
            'id' => 0,
            'tanggal_screening' => date('Y-m-d'),
            'total_score' => 0,
            'interpretasi' => '',
            'keterangan' => '',
            'nama_dokter' => 'Dokter Pemeriksa'
        ];
        $has_srq_data = false;
        
        // Inisialisasi array jawaban kosong
        for ($i = 1; $i <= 29; $i++) {
            $data_srq["q{$i}"] = 'T';
        }
    } else {
        $data_srq = $query_srq->fetch_assoc();
        $has_srq_data = true;
    }

} catch (Exception $e) {
    exit('<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>');
}

// Daftar pertanyaan SRQ-29
$questions = [
    1 => "Apakah Anda sering merasa sakit kepala?",
    2 => "Apakah nafsu makan Anda buruk?",
    3 => "Apakah tidur Anda tidak nyenyak?",
    4 => "Apakah Anda mudah ketakutan?",
    5 => "Apakah tangan Anda gemetar?",
    6 => "Apakah Anda merasa gugup, tegang, atau cemas?",
    7 => "Apakah pencernaan Anda terganggu?",
    8 => "Apakah Anda sulit berpikir jernih?",
    9 => "Apakah Anda merasa tidak bahagia?",
    10 => "Apakah Anda lebih banyak menangis daripada biasanya?",
    11 => "Apakah Anda sulit menikmati kegiatan sehari-hari?",
    12 => "Apakah Anda sulit mengambil keputusan?",
    13 => "Apakah pekerjaan sehari-hari Anda terbengkalai?",
    14 => "Apakah Anda tidak mampu berperan dalam kehidupan?",
    15 => "Apakah Anda kehilangan minat terhadap berbagai hal?",
    16 => "Apakah Anda merasa tidak berharga?",
    17 => "Apakah Anda pernah berpikir untuk mengakhiri hidup?",
    18 => "Apakah Anda merasa lelah sepanjang waktu?",
    19 => "Apakah Anda merasa tidak nyaman pada perut?",
    20 => "Apakah Anda mudah lelah?",
    21 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain untuk meringankan perasaan tersebut?",
    22 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain lebih banyak dari biasanya?",
    23 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang penggunaan obat penenang, obat tidur, analgesik, atau obat lain tersebut?",
    24 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    25 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol (bir, anggur, minuman keras)?",
    26 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol lebih banyak dari biasanya?",
    27 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?",
    28 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    29 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?"
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hasil Screening SRQ-29 - <?= htmlspecialchars($nama_pasien) ?> (<?= htmlspecialchars($no_rekam_medis) ?>)</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* RESET STYLE */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', 'Helvetica Neue', Arial, sans-serif;
            font-size: 12pt;
            width: 100%;
            margin: 0;
            padding: 20px;
            line-height: 1.5;
            color: #333;
            background: #f5f5f5;
        }
        
        /* KONTAINER UTAMA */
        .container {
            width: 100%;
            max-width: 1000px;
            margin: 0 auto;
            padding: 0;
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        /* HEADER */
        .header {
            width: 100%;
            padding: 20px;
            background-color: #1e5799;
            color: white;
            text-align: center;
        }
        
        .header h1 {
            font-size: 20pt;
            margin-bottom: 5px;
            font-weight: 600;
        }
        
        .header h2 {
            font-size: 14pt;
            font-weight: 400;
            opacity: 0.9;
        }
        
        /* INFORMASI PASIEN */
        .patient-info {
            padding: 20px;
            background-color: #f8f9fa;
            border-bottom: 1px solid #e1e8ed;
        }
        
        .patient-info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }
        
        .patient-info-item {
            display: flex;
            margin-bottom: 5px;
        }
        
        .info-label {
            font-weight: 600;
            width: 40%;
            color: #555;
        }
        
        .info-value {
            width: 60%;
            font-weight: 500;
        }
        
        /* CONTENT */
        .content {
            padding: 20px;
        }
        
        /* SECTION TITLE */
        .section-title {
            margin-top: 20px;
            margin-bottom: 15px;
            font-size: 16pt;
            font-weight: 600;
            color: #1e5799;
            border-bottom: 2px solid #1e5799;
            padding-bottom: 5px;
        }
        
        /* SCORE SUMMARY */
        .score-summary {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .score-item {
            background-color: #f8f9fa;
            border-radius: 5px;
            padding: 15px;
            border-left: 3px solid #1e5799;
        }
        
        .score-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 5px;
            font-size: 12pt;
        }
        
        .score-value {
            font-size: 14pt;
            font-weight: 500;
        }
        
        .score-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-weight: bold;
            color: white;
            margin-left: 10px;
        }
        
        .score-low {
            background-color: #28a745;
        }
        
        .score-medium {
            background-color: #ffc107;
            color: #212529;
        }
        
        .score-high {
            background-color: #dc3545;
        }
        
        /* QUESTIONS GRID */
        .questions-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .question-row {
            display: flex;
            align-items: center;
            padding: 10px 15px;
            background-color: #f8f9fa;
            border-radius: 5px;
            border-left: 3px solid #1e5799;
        }
        
        .question-number {
            width: 30px;
            height: 30px;
            background-color: #1e5799;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 15px;
            flex-shrink: 0;
        }
        
        .question-text {
            flex: 1;
            font-weight: 500;
            color: #333;
        }
        
        .answer-indicator {
            margin-left: 15px;
            flex-shrink: 0;
        }
        
        .answer-yes {
            color: #dc3545;
            font-weight: bold;
        }
        
        .answer-no {
            color: #28a745;
            font-weight: bold;
        }
        
        /* KETERANGAN BOX */
        .keterangan-box {
            background-color: #f8f9fa;
            border: 1px solid #e1e8ed;
            border-left: 3px solid #1e5799;
            border-radius: 5px;
            padding: 15px;
            margin: 20px 0;
        }
        
        .keterangan-box .keterangan-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 10px;
            font-size: 14pt;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .keterangan-box .keterangan-text {
            font-size: 12pt;
            line-height: 1.6;
            white-space: pre-wrap;
        }
        
        .keterangan-textarea {
            width: 100%;
            min-height: 100px;
            padding: 10px;
            border: 1px solid #ced4da;
            border-radius: 4px;
            font-family: inherit;
            font-size: 12pt;
            line-height: 1.6;
            resize: vertical;
        }
        
        .edit-btn, .save-btn, .cancel-btn {
            padding: 5px 10px;
            font-size: 10pt;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            margin-left: 5px;
        }
        
        .edit-btn {
            background-color: #17a2b8;
            color: white;
        }
        
        .edit-btn:hover {
            background-color: #138496;
        }
        
        .save-btn {
            background-color: #28a745;
            color: white;
        }
        
        .save-btn:hover {
            background-color: #218838;
        }
        
        .cancel-btn {
            background-color: #6c757d;
            color: white;
        }
        
        .cancel-btn:hover {
            background-color: #5a6268;
        }
        
        .edit-mode {
            display: none;
        }
        
        .view-mode {
            display: block;
        }
        
        /* EMPTY MESSAGE */
        .empty-message {
            text-align: center;
            padding: 30px;
            color: #666;
        }
        
        .empty-message h3 {
            margin-bottom: 10px;
            color: #1e5799;
        }
        
        /* FOOTER */
        .footer {
            padding: 15px 20px;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .footer-info {
            font-size: 10pt;
            color: #666;
        }
        
        /* TOMBOL TUTUP KHUSUS UNTUK POPUP */
        .popup-close-container {
            padding: 15px 20px;
            text-align: center;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
        }
        
        .popup-close-btn {
            padding: 8px 16px;
            background-color: #6c757d;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12pt;
        }
        
        .popup-close-btn:hover {
            background-color: #5a6268;
        }
        
        /* NOTIFICATION */
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 15px 20px;
            border-radius: 5px;
            color: white;
            font-weight: 500;
            z-index: 1000;
            display: none;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .notification.success {
            background-color: #28a745;
        }
        
        .notification.error {
            background-color: #dc3545;
        }
        
        /* STYLE KHUSUS UNTUK TAMPILAN DI POPUP */
        body.popup-mode {
            padding: 10px;
            background: white;
        }
        
        .popup-mode .container {
            box-shadow: none;
            border-radius: 0;
        }
    </style>
</head>
<body class="popup-mode">
    <div class="container">
        <div class="header">
            <h1>HASIL SCREENING SRQ-29</h1>
            <h2>Self Reporting Questionnaire 29</h2>
        </div>
        
        <div class="patient-info">
            <div class="patient-info-grid">
                <div class="patient-info-item">
                    <div class="info-label">Nama</div>
                    <div class="info-value"><?= htmlspecialchars($nama_pasien) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">No. RM</div>
                    <div class="info-value"><?= htmlspecialchars($no_rekam_medis) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Umur/Jenis Kelamin</div>
                    <div class="info-value"><?= htmlspecialchars($umur) ?> / <?= htmlspecialchars($jenis_kelamin) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal MCU</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($registrasi['tanggal'])) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Instansi/Perusahaan</div>
                    <div class="info-value"><?= htmlspecialchars($perusahaan) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal Screening</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($data_srq['tanggal_screening'])) ?></div>
                </div>
            </div>
        </div>
        
        <div class="content">
            <?php if (!$has_srq_data): ?>
                <div class="empty-message">
                    <h3>Belum Ada Data Hasil Screening SRQ-29</h3>
                    <p>Data hasil screening SRQ-29 untuk pasien ini belum tersedia.</p>
                </div>
            <?php else: ?>
                <div class="section-title">RINGKASAN HASIL SCREENING</div>
                
                <div class="score-summary">
                    <div class="score-item">
                        <div class="score-label">Total Skor</div>
                        <div class="score-value">
                            <?= htmlspecialchars($data_srq['total_score']) ?>
                            <?php
                            $score = $data_srq['total_score'] ?? 0;
                            $interpretasi = $data_srq['interpretasi'] ?? '';
                            if (empty($interpretasi)) {
                                if ($score >= 6) {
                                    $interpretasi = 'Risiko Tinggi';
                                    $score_class = 'score-high';
                                } elseif ($score >= 3) {
                                    $interpretasi = 'Risiko Sedang';
                                    $score_class = 'score-medium';
                                } else {
                                    $interpretasi = 'Risiko Rendah';
                                    $score_class = 'score-low';
                                }
                            } else {
                                $score_class = ($interpretasi == 'Risiko Tinggi') ? 'score-high' : 
                                              (($interpretasi == 'Risiko Sedang') ? 'score-medium' : 'score-low');
                            }
                            ?>
                            <span class="score-badge <?= $score_class ?>"><?= htmlspecialchars($interpretasi) ?></span>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Jawaban "Ya"</div>
                        <div class="score-value">
                            <?php
                            $yes_count = 0;
                            for ($i = 1; $i <= 29; $i++) {
                                if (($data_srq["q{$i}"] ?? 'T') == 'Y') {
                                    $yes_count++;
                                }
                            }
                            echo $yes_count . ' dari 29 pertanyaan';
                            ?>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Dokter Pemeriksa</div>
                        <div class="score-value"><?= htmlspecialchars($data_srq['nama_dokter']) ?></div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Interpretasi Skor</div>
                        <div class="score-value">
                            <small>
                                0-2: Risiko Rendah<br>
                                3-5: Risiko Sedang<br>
                                6+: Risiko Tinggi
                            </small>
                        </div>
                    </div>
                </div>
                
                <div class="section-title">DAFTAR PERTANYAAN DAN JAWABAN</div>
                
                <div class="questions-grid">
                    <?php for ($i = 1; $i <= 29; $i++): 
                        $answer = $data_srq["q{$i}"] ?? 'T';
                        $is_yes = $answer === 'Y';
                        $question_text = $questions[$i] ?? "Pertanyaan $i";
                    ?>
                    <div class="question-row">
                        <div class="question-number"><?= $i ?></div>
                        <div class="question-text"><?= htmlspecialchars($question_text) ?></div>
                        <div class="answer-indicator">
                            <?php if ($is_yes): ?>
                                <span class="answer-yes"><i class="fas fa-check-circle"></i> Ya</span>
                            <?php else: ?>
                                <span class="answer-no"><i class="fas fa-times-circle"></i> Tidak</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endfor; ?>
                </div>
                
                <div class="keterangan-box">
                    <div class="keterangan-label">
                        KETERANGAN / KESIMPULAN
                        <div class="view-mode">
                            <button class="edit-btn" onclick="editKeterangan()">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                        </div>
                        <div class="edit-mode">
                            <button class="save-btn" onclick="saveKeterangan()">
                                <i class="fas fa-save"></i> Simpan
                            </button>
                            <button class="cancel-btn" onclick="cancelEdit()">
                                <i class="fas fa-times"></i> Batal
                            </button>
                        </div>
                    </div>
                    <div class="keterangan-text view-mode" id="keteranganText"><?= htmlspecialchars($data_srq['keterangan']) ?></div>
                    <textarea class="keterangan-textarea edit-mode" id="keteranganTextarea"><?= htmlspecialchars($data_srq['keterangan']) ?></textarea>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="footer">
            <div class="footer-info">
                Dokter Pemeriksa: <?= htmlspecialchars($data_srq['nama_dokter']) ?>
            </div>
        </div>
        
        <!-- TOMBOL TUTUP KHUSUS UNTUK POPUP -->
        <div class="popup-close-container">
            <button onclick="closePopup()" class="popup-close-btn">
                <i class="fas fa-times mr-1"></i> Tutup Pemeriksaan
            </button>
        </div>
    </div>
    
    <div class="notification" id="notification"></div>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        let originalKeterangan = '';
        
        function editKeterangan() {
            originalKeterangan = $('#keteranganText').text();
            $('#keteranganText').hide();
            $('.view-mode').hide();
            $('#keteranganTextarea').show();
            $('.edit-mode').show();
            $('#keteranganTextarea').focus();
        }
        
        function cancelEdit() {
            $('#keteranganTextarea').val(originalKeterangan);
            $('#keteranganTextarea').hide();
            $('.edit-mode').hide();
            $('#keteranganText').show();
            $('.view-mode').show();
        }
        
        function saveKeterangan() {
            const keterangan = $('#keteranganTextarea').val();
            const srqId = <?= $data_srq['id'] ?>;
            
            $.ajax({
                url: 'update_srq_keterangan.php',
                type: 'POST',
                data: {
                    srq_id: srqId,
                    keterangan: keterangan
                },
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        $('#keteranganText').text(keterangan);
                        $('#keteranganTextarea').hide();
                        $('.edit-mode').hide();
                        $('#keteranganText').show();
                        $('.view-mode').show();
                        showNotification('Keterangan berhasil diperbarui', 'success');
                    } else {
                        showNotification('Gagal memperbarui keterangan: ' + response.message, 'error');
                    }
                },
                error: function() {
                    showNotification('Terjadi kesalahan saat memperbarui keterangan', 'error');
                }
            });
        }
        
        function showNotification(message, type) {
            const notification = $('#notification');
            notification.text(message);
            notification.removeClass('success error').addClass(type);
            notification.fadeIn();
            
            setTimeout(function() {
                notification.fadeOut();
            }, 3000);
        }
        
        // Handle Enter key in textarea
        $('#keteranganTextarea').on('keydown', function(e) {
            if (e.ctrlKey && e.keyCode === 13) {
                e.preventDefault();
                saveKeterangan();
            }
        });
        
        // Fungsi untuk menutup popup (komunikasi dengan parent window)
        function closePopup() {
            if (window.parent && window.parent.closePopup) {
                window.parent.closePopup();
            } else {
                // Fallback jika diakses langsung
                window.close();
            }
        }
        
        // Deteksi jika diakses dalam iframe
        if (window !== window.top) {
            // Diakses dalam iframe, sembunyikan tombol close default
            $('.popup-close-container').show();
        } else {
            // Diakses langsung, sembunyikan tombol close popup
            $('.popup-close-container').hide();
        }
    </script>
</body>
</html><?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include '../conf/koneksi.php';

// Ambil parameter yang dibutuhkan
$registrasi_mcu_id = $_GET['registrasi_mcu_id'] ?? null;
$no_rkm_medis = $_GET['no_rkm_medis'] ?? null;

// Validasi parameter
if (empty($registrasi_mcu_id) || empty($no_rkm_medis)) {
    die('<div class="alert alert-danger">ID Registrasi MCU tidak valid</div>');
}

try {
    // Get registration and patient data
    $query_registrasi = $koneksi->query("
        SELECT r.*, p.*, 
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE r.id = '$registrasi_mcu_id'
        LIMIT 1
    ");
    
    if (!$query_registrasi) {
        throw new Exception("Error query registrasi");
    }
    
    if ($query_registrasi->num_rows === 0) {
        throw new Exception("Data registrasi tidak ditemukan");
    }
    
    $registrasi = $query_registrasi->fetch_assoc();
    $pasien = $registrasi;
    $no_rekam_medis = $registrasi['no_rkm_medis'] ?? 'N/A';
    $nama_pasien = $registrasi['nm_pasien'] ?? 'N/A';
    $jenis_kelamin = ($registrasi['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
    $umur = ($registrasi['umur'] ?? '0') . ' tahun';
    $perusahaan = !empty($registrasi['perusahaan']) ? $registrasi['perusahaan'] : '-';

    // Get SRQ-29 results for this registration
    $query_srq = $koneksi->query("
        SELECT s.*, d.nama as nama_dokter
        FROM srq29 s
        LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
        WHERE s.registrasi_mcu_id = '$registrasi_mcu_id'
        LIMIT 1
    ");

    if (!$query_srq) {
        throw new Exception("Error query SRQ-29");
    }

    if ($query_srq->num_rows === 0) {
        // Jika tidak ada hasil SRQ-29, tetap tampilkan data pasien dengan pesan
        $data_srq = [
            'id' => 0,
            'tanggal_screening' => date('Y-m-d'),
            'total_score' => 0,
            'interpretasi' => '',
            'keterangan' => '',
            'nama_dokter' => 'Dokter Pemeriksa'
        ];
        $has_srq_data = false;
        
        // Inisialisasi array jawaban kosong
        for ($i = 1; $i <= 29; $i++) {
            $data_srq["q{$i}"] = 'T';
        }
    } else {
        $data_srq = $query_srq->fetch_assoc();
        $has_srq_data = true;
    }

} catch (Exception $e) {
    exit('<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>');
}

// Daftar pertanyaan SRQ-29
$questions = [
    1 => "Apakah Anda sering merasa sakit kepala?",
    2 => "Apakah nafsu makan Anda buruk?",
    3 => "Apakah tidur Anda tidak nyenyak?",
    4 => "Apakah Anda mudah ketakutan?",
    5 => "Apakah tangan Anda gemetar?",
    6 => "Apakah Anda merasa gugup, tegang, atau cemas?",
    7 => "Apakah pencernaan Anda terganggu?",
    8 => "Apakah Anda sulit berpikir jernih?",
    9 => "Apakah Anda merasa tidak bahagia?",
    10 => "Apakah Anda lebih banyak menangis daripada biasanya?",
    11 => "Apakah Anda sulit menikmati kegiatan sehari-hari?",
    12 => "Apakah Anda sulit mengambil keputusan?",
    13 => "Apakah pekerjaan sehari-hari Anda terbengkalai?",
    14 => "Apakah Anda tidak mampu berperan dalam kehidupan?",
    15 => "Apakah Anda kehilangan minat terhadap berbagai hal?",
    16 => "Apakah Anda merasa tidak berharga?",
    17 => "Apakah Anda pernah berpikir untuk mengakhiri hidup?",
    18 => "Apakah Anda merasa lelah sepanjang waktu?",
    19 => "Apakah Anda merasa tidak nyaman pada perut?",
    20 => "Apakah Anda mudah lelah?",
    21 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain untuk meringankan perasaan tersebut?",
    22 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain lebih banyak dari biasanya?",
    23 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang penggunaan obat penenang, obat tidur, analgesik, atau obat lain tersebut?",
    24 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    25 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol (bir, anggur, minuman keras)?",
    26 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol lebih banyak dari biasanya?",
    27 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?",
    28 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    29 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?"
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hasil Screening SRQ-29 - <?= htmlspecialchars($nama_pasien) ?> (<?= htmlspecialchars($no_rekam_medis) ?>)</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* RESET STYLE */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', 'Helvetica Neue', Arial, sans-serif;
            font-size: 12pt;
            width: 100%;
            margin: 0;
            padding: 20px;
            line-height: 1.5;
            color: #333;
            background: #f5f5f5;
        }
        
        /* KONTAINER UTAMA */
        .container {
            width: 100%;
            max-width: 1000px;
            margin: 0 auto;
            padding: 0;
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        /* HEADER */
        .header {
            width: 100%;
            padding: 20px;
            background-color: #1e5799;
            color: white;
            text-align: center;
        }
        
        .header h1 {
            font-size: 20pt;
            margin-bottom: 5px;
            font-weight: 600;
        }
        
        .header h2 {
            font-size: 14pt;
            font-weight: 400;
            opacity: 0.9;
        }
        
        /* INFORMASI PASIEN */
        .patient-info {
            padding: 20px;
            background-color: #f8f9fa;
            border-bottom: 1px solid #e1e8ed;
        }
        
        .patient-info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }
        
        .patient-info-item {
            display: flex;
            margin-bottom: 5px;
        }
        
        .info-label {
            font-weight: 600;
            width: 40%;
            color: #555;
        }
        
        .info-value {
            width: 60%;
            font-weight: 500;
        }
        
        /* CONTENT */
        .content {
            padding: 20px;
        }
        
        /* SECTION TITLE */
        .section-title {
            margin-top: 20px;
            margin-bottom: 15px;
            font-size: 16pt;
            font-weight: 600;
            color: #1e5799;
            border-bottom: 2px solid #1e5799;
            padding-bottom: 5px;
        }
        
        /* SCORE SUMMARY */
        .score-summary {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .score-item {
            background-color: #f8f9fa;
            border-radius: 5px;
            padding: 15px;
            border-left: 3px solid #1e5799;
        }
        
        .score-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 5px;
            font-size: 12pt;
        }
        
        .score-value {
            font-size: 14pt;
            font-weight: 500;
        }
        
        .score-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-weight: bold;
            color: white;
            margin-left: 10px;
        }
        
        .score-low {
            background-color: #28a745;
        }
        
        .score-medium {
            background-color: #ffc107;
            color: #212529;
        }
        
        .score-high {
            background-color: #dc3545;
        }
        
        /* QUESTIONS GRID */
        .questions-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .question-row {
            display: flex;
            align-items: center;
            padding: 10px 15px;
            background-color: #f8f9fa;
            border-radius: 5px;
            border-left: 3px solid #1e5799;
        }
        
        .question-number {
            width: 30px;
            height: 30px;
            background-color: #1e5799;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 15px;
            flex-shrink: 0;
        }
        
        .question-text {
            flex: 1;
            font-weight: 500;
            color: #333;
        }
        
        .answer-indicator {
            margin-left: 15px;
            flex-shrink: 0;
        }
        
        .answer-yes {
            color: #dc3545;
            font-weight: bold;
        }
        
        .answer-no {
            color: #28a745;
            font-weight: bold;
        }
        
        /* KETERANGAN BOX */
        .keterangan-box {
            background-color: #f8f9fa;
            border: 1px solid #e1e8ed;
            border-left: 3px solid #1e5799;
            border-radius: 5px;
            padding: 15px;
            margin: 20px 0;
        }
        
        .keterangan-box .keterangan-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 10px;
            font-size: 14pt;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .keterangan-box .keterangan-text {
            font-size: 12pt;
            line-height: 1.6;
            white-space: pre-wrap;
        }
        
        .keterangan-textarea {
            width: 100%;
            min-height: 100px;
            padding: 10px;
            border: 1px solid #ced4da;
            border-radius: 4px;
            font-family: inherit;
            font-size: 12pt;
            line-height: 1.6;
            resize: vertical;
        }
        
        .edit-btn, .save-btn, .cancel-btn {
            padding: 5px 10px;
            font-size: 10pt;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            margin-left: 5px;
        }
        
        .edit-btn {
            background-color: #17a2b8;
            color: white;
        }
        
        .edit-btn:hover {
            background-color: #138496;
        }
        
        .save-btn {
            background-color: #28a745;
            color: white;
        }
        
        .save-btn:hover {
            background-color: #218838;
        }
        
        .cancel-btn {
            background-color: #6c757d;
            color: white;
        }
        
        .cancel-btn:hover {
            background-color: #5a6268;
        }
        
        .edit-mode {
            display: none;
        }
        
        .view-mode {
            display: block;
        }
        
        /* EMPTY MESSAGE */
        .empty-message {
            text-align: center;
            padding: 30px;
            color: #666;
        }
        
        .empty-message h3 {
            margin-bottom: 10px;
            color: #1e5799;
        }
        
        /* FOOTER */
        .footer {
            padding: 15px 20px;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .footer-info {
            font-size: 10pt;
            color: #666;
        }
        
        /* TOMBOL TUTUP KHUSUS UNTUK POPUP */
        .popup-close-container {
            padding: 15px 20px;
            text-align: center;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
        }
        
        .popup-close-btn {
            padding: 8px 16px;
            background-color: #6c757d;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12pt;
        }
        
        .popup-close-btn:hover {
            background-color: #5a6268;
        }
        
        /* NOTIFICATION */
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 15px 20px;
            border-radius: 5px;
            color: white;
            font-weight: 500;
            z-index: 1000;
            display: none;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .notification.success {
            background-color: #28a745;
        }
        
        .notification.error {
            background-color: #dc3545;
        }
        
        /* STYLE KHUSUS UNTUK TAMPILAN DI POPUP */
        body.popup-mode {
            padding: 10px;
            background: white;
        }
        
        .popup-mode .container {
            box-shadow: none;
            border-radius: 0;
        }
    </style>
</head>
<body class="popup-mode">
    <div class="container">
        <div class="header">
            <h1>HASIL SCREENING SRQ-29</h1>
            <h2>Self Reporting Questionnaire 29</h2>
        </div>
        
        <div class="patient-info">
            <div class="patient-info-grid">
                <div class="patient-info-item">
                    <div class="info-label">Nama</div>
                    <div class="info-value"><?= htmlspecialchars($nama_pasien) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">No. RM</div>
                    <div class="info-value"><?= htmlspecialchars($no_rekam_medis) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Umur/Jenis Kelamin</div>
                    <div class="info-value"><?= htmlspecialchars($umur) ?> / <?= htmlspecialchars($jenis_kelamin) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal MCU</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($registrasi['tanggal'])) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Instansi/Perusahaan</div>
                    <div class="info-value"><?= htmlspecialchars($perusahaan) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal Screening</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($data_srq['tanggal_screening'])) ?></div>
                </div>
            </div>
        </div>
        
        <div class="content">
            <?php if (!$has_srq_data): ?>
                <div class="empty-message">
                    <h3>Belum Ada Data Hasil Screening SRQ-29</h3>
                    <p>Data hasil screening SRQ-29 untuk pasien ini belum tersedia.</p>
                </div>
            <?php else: ?>
                <div class="section-title">RINGKASAN HASIL SCREENING</div>
                
                <div class="score-summary">
                    <div class="score-item">
                        <div class="score-label">Total Skor</div>
                        <div class="score-value">
                            <?= htmlspecialchars($data_srq['total_score']) ?>
                            <?php
                            $score = $data_srq['total_score'] ?? 0;
                            $interpretasi = $data_srq['interpretasi'] ?? '';
                            if (empty($interpretasi)) {
                                if ($score >= 6) {
                                    $interpretasi = 'Risiko Tinggi';
                                    $score_class = 'score-high';
                                } elseif ($score >= 3) {
                                    $interpretasi = 'Risiko Sedang';
                                    $score_class = 'score-medium';
                                } else {
                                    $interpretasi = 'Risiko Rendah';
                                    $score_class = 'score-low';
                                }
                            } else {
                                $score_class = ($interpretasi == 'Risiko Tinggi') ? 'score-high' : 
                                              (($interpretasi == 'Risiko Sedang') ? 'score-medium' : 'score-low');
                            }
                            ?>
                            <span class="score-badge <?= $score_class ?>"><?= htmlspecialchars($interpretasi) ?></span>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Jawaban "Ya"</div>
                        <div class="score-value">
                            <?php
                            $yes_count = 0;
                            for ($i = 1; $i <= 29; $i++) {
                                if (($data_srq["q{$i}"] ?? 'T') == 'Y') {
                                    $yes_count++;
                                }
                            }
                            echo $yes_count . ' dari 29 pertanyaan';
                            ?>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Dokter Pemeriksa</div>
                        <div class="score-value"><?= htmlspecialchars($data_srq['nama_dokter']) ?></div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Interpretasi Skor</div>
                        <div class="score-value">
                            <small>
                                0-2: Risiko Rendah<br>
                                3-5: Risiko Sedang<br>
                                6+: Risiko Tinggi
                            </small>
                        </div>
                    </div>
                </div>
                
                <div class="section-title">DAFTAR PERTANYAAN DAN JAWABAN</div>
                
                <div class="questions-grid">
                    <?php for ($i = 1; $i <= 29; $i++): 
                        $answer = $data_srq["q{$i}"] ?? 'T';
                        $is_yes = $answer === 'Y';
                        $question_text = $questions[$i] ?? "Pertanyaan $i";
                    ?>
                    <div class="question-row">
                        <div class="question-number"><?= $i ?></div>
                        <div class="question-text"><?= htmlspecialchars($question_text) ?></div>
                        <div class="answer-indicator">
                            <?php if ($is_yes): ?>
                                <span class="answer-yes"><i class="fas fa-check-circle"></i> Ya</span>
                            <?php else: ?>
                                <span class="answer-no"><i class="fas fa-times-circle"></i> Tidak</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endfor; ?>
                </div>
                
                <div class="keterangan-box">
                    <div class="keterangan-label">
                        KETERANGAN / KESIMPULAN
                        <div class="view-mode">
                            <button class="edit-btn" onclick="editKeterangan()">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                        </div>
                        <div class="edit-mode">
                            <button class="save-btn" onclick="saveKeterangan()">
                                <i class="fas fa-save"></i> Simpan
                            </button>
                            <button class="cancel-btn" onclick="cancelEdit()">
                                <i class="fas fa-times"></i> Batal
                            </button>
                        </div>
                    </div>
                    <div class="keterangan-text view-mode" id="keteranganText"><?= htmlspecialchars($data_srq['keterangan']) ?></div>
                    <textarea class="keterangan-textarea edit-mode" id="keteranganTextarea"><?= htmlspecialchars($data_srq['keterangan']) ?></textarea>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="footer">
            <div class="footer-info">
                Dokter Pemeriksa: <?= htmlspecialchars($data_srq['nama_dokter']) ?>
            </div>
        </div>
        
        <!-- TOMBOL TUTUP KHUSUS UNTUK POPUP -->
        <div class="popup-close-container">
            <button onclick="closePopup()" class="popup-close-btn">
                <i class="fas fa-times mr-1"></i> Tutup Pemeriksaan
            </button>
        </div>
    </div>
    
    <div class="notification" id="notification"></div>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        let originalKeterangan = '';
        
        function editKeterangan() {
            originalKeterangan = $('#keteranganText').text();
            $('#keteranganText').hide();
            $('.view-mode').hide();
            $('#keteranganTextarea').show();
            $('.edit-mode').show();
            $('#keteranganTextarea').focus();
        }
        
        function cancelEdit() {
            $('#keteranganTextarea').val(originalKeterangan);
            $('#keteranganTextarea').hide();
            $('.edit-mode').hide();
            $('#keteranganText').show();
            $('.view-mode').show();
        }
        
        function saveKeterangan() {
            const keterangan = $('#keteranganTextarea').val();
            const srqId = <?= $data_srq['id'] ?>;
            
            $.ajax({
                url: 'update_srq_keterangan.php',
                type: 'POST',
                data: {
                    srq_id: srqId,
                    keterangan: keterangan
                },
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        $('#keteranganText').text(keterangan);
                        $('#keteranganTextarea').hide();
                        $('.edit-mode').hide();
                        $('#keteranganText').show();
                        $('.view-mode').show();
                        showNotification('Keterangan berhasil diperbarui', 'success');
                    } else {
                        showNotification('Gagal memperbarui keterangan: ' + response.message, 'error');
                    }
                },
                error: function() {
                    showNotification('Terjadi kesalahan saat memperbarui keterangan', 'error');
                }
            });
        }
        
        function showNotification(message, type) {
            const notification = $('#notification');
            notification.text(message);
            notification.removeClass('success error').addClass(type);
            notification.fadeIn();
            
            setTimeout(function() {
                notification.fadeOut();
            }, 3000);
        }
        
        // Handle Enter key in textarea
        $('#keteranganTextarea').on('keydown', function(e) {
            if (e.ctrlKey && e.keyCode === 13) {
                e.preventDefault();
                saveKeterangan();
            }
        });
        
        // Fungsi untuk menutup popup (komunikasi dengan parent window)
        function closePopup() {
            if (window.parent && window.parent.closePopup) {
                window.parent.closePopup();
            } else {
                // Fallback jika diakses langsung
                window.close();
            }
        }
        
        // Deteksi jika diakses dalam iframe
        if (window !== window.top) {
            // Diakses dalam iframe, sembunyikan tombol close default
            $('.popup-close-container').show();
        } else {
            // Diakses langsung, sembunyikan tombol close popup
            $('.popup-close-container').hide();
        }
    </script>
</body>
</html><?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include '../conf/koneksi.php';

// Ambil parameter yang dibutuhkan
$registrasi_mcu_id = $_GET['registrasi_mcu_id'] ?? null;
$no_rkm_medis = $_GET['no_rkm_medis'] ?? null;

// Validasi parameter
if (empty($registrasi_mcu_id) || empty($no_rkm_medis)) {
    die('<div class="alert alert-danger">ID Registrasi MCU tidak valid</div>');
}

try {
    // Get registration and patient data
    $query_registrasi = $koneksi->query("
        SELECT r.*, p.*, 
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE r.id = '$registrasi_mcu_id'
        LIMIT 1
    ");
    
    if (!$query_registrasi) {
        throw new Exception("Error query registrasi");
    }
    
    if ($query_registrasi->num_rows === 0) {
        throw new Exception("Data registrasi tidak ditemukan");
    }
    
    $registrasi = $query_registrasi->fetch_assoc();
    $pasien = $registrasi;
    $no_rekam_medis = $registrasi['no_rkm_medis'] ?? 'N/A';
    $nama_pasien = $registrasi['nm_pasien'] ?? 'N/A';
    $jenis_kelamin = ($registrasi['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
    $umur = ($registrasi['umur'] ?? '0') . ' tahun';
    $perusahaan = !empty($registrasi['perusahaan']) ? $registrasi['perusahaan'] : '-';

    // Get SRQ-29 results for this registration
    $query_srq = $koneksi->query("
        SELECT s.*, d.nama as nama_dokter
        FROM srq29 s
        LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
        WHERE s.registrasi_mcu_id = '$registrasi_mcu_id'
        LIMIT 1
    ");

    if (!$query_srq) {
        throw new Exception("Error query SRQ-29");
    }

    if ($query_srq->num_rows === 0) {
        // Jika tidak ada hasil SRQ-29, tetap tampilkan data pasien dengan pesan
        $data_srq = [
            'id' => 0,
            'tanggal_screening' => date('Y-m-d'),
            'total_score' => 0,
            'interpretasi' => '',
            'keterangan' => '',
            'nama_dokter' => 'Dokter Pemeriksa'
        ];
        $has_srq_data = false;
        
        // Inisialisasi array jawaban kosong
        for ($i = 1; $i <= 29; $i++) {
            $data_srq["q{$i}"] = 'T';
        }
    } else {
        $data_srq = $query_srq->fetch_assoc();
        $has_srq_data = true;
    }

} catch (Exception $e) {
    exit('<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>');
}

// Daftar pertanyaan SRQ-29
$questions = [
    1 => "Apakah Anda sering merasa sakit kepala?",
    2 => "Apakah nafsu makan Anda buruk?",
    3 => "Apakah tidur Anda tidak nyenyak?",
    4 => "Apakah Anda mudah ketakutan?",
    5 => "Apakah tangan Anda gemetar?",
    6 => "Apakah Anda merasa gugup, tegang, atau cemas?",
    7 => "Apakah pencernaan Anda terganggu?",
    8 => "Apakah Anda sulit berpikir jernih?",
    9 => "Apakah Anda merasa tidak bahagia?",
    10 => "Apakah Anda lebih banyak menangis daripada biasanya?",
    11 => "Apakah Anda sulit menikmati kegiatan sehari-hari?",
    12 => "Apakah Anda sulit mengambil keputusan?",
    13 => "Apakah pekerjaan sehari-hari Anda terbengkalai?",
    14 => "Apakah Anda tidak mampu berperan dalam kehidupan?",
    15 => "Apakah Anda kehilangan minat terhadap berbagai hal?",
    16 => "Apakah Anda merasa tidak berharga?",
    17 => "Apakah Anda pernah berpikir untuk mengakhiri hidup?",
    18 => "Apakah Anda merasa lelah sepanjang waktu?",
    19 => "Apakah Anda merasa tidak nyaman pada perut?",
    20 => "Apakah Anda mudah lelah?",
    21 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain untuk meringankan perasaan tersebut?",
    22 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain lebih banyak dari biasanya?",
    23 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang penggunaan obat penenang, obat tidur, analgesik, atau obat lain tersebut?",
    24 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    25 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol (bir, anggur, minuman keras)?",
    26 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol lebih banyak dari biasanya?",
    27 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?",
    28 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    29 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?"
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hasil Screening SRQ-29 - <?= htmlspecialchars($nama_pasien) ?> (<?= htmlspecialchars($no_rekam_medis) ?>)</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* RESET STYLE */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', 'Helvetica Neue', Arial, sans-serif;
            font-size: 12pt;
            width: 100%;
            margin: 0;
            padding: 20px;
            line-height: 1.5;
            color: #333;
            background: #f5f5f5;
        }
        
        /* KONTAINER UTAMA */
        .container {
            width: 100%;
            max-width: 1000px;
            margin: 0 auto;
            padding: 0;
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        /* HEADER */
        .header {
            width: 100%;
            padding: 20px;
            background-color: #1e5799;
            color: white;
            text-align: center;
        }
        
        .header h1 {
            font-size: 20pt;
            margin-bottom: 5px;
            font-weight: 600;
        }
        
        .header h2 {
            font-size: 14pt;
            font-weight: 400;
            opacity: 0.9;
        }
        
        /* INFORMASI PASIEN */
        .patient-info {
            padding: 20px;
            background-color: #f8f9fa;
            border-bottom: 1px solid #e1e8ed;
        }
        
        .patient-info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }
        
        .patient-info-item {
            display: flex;
            margin-bottom: 5px;
        }
        
        .info-label {
            font-weight: 600;
            width: 40%;
            color: #555;
        }
        
        .info-value {
            width: 60%;
            font-weight: 500;
        }
        
        /* CONTENT */
        .content {
            padding: 20px;
        }
        
        /* SECTION TITLE */
        .section-title {
            margin-top: 20px;
            margin-bottom: 15px;
            font-size: 16pt;
            font-weight: 600;
            color: #1e5799;
            border-bottom: 2px solid #1e5799;
            padding-bottom: 5px;
        }
        
        /* SCORE SUMMARY */
        .score-summary {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .score-item {
            background-color: #f8f9fa;
            border-radius: 5px;
            padding: 15px;
            border-left: 3px solid #1e5799;
        }
        
        .score-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 5px;
            font-size: 12pt;
        }
        
        .score-value {
            font-size: 14pt;
            font-weight: 500;
        }
        
        .score-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-weight: bold;
            color: white;
            margin-left: 10px;
        }
        
        .score-low {
            background-color: #28a745;
        }
        
        .score-medium {
            background-color: #ffc107;
            color: #212529;
        }
        
        .score-high {
            background-color: #dc3545;
        }
        
        /* QUESTIONS GRID */
        .questions-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .question-row {
            display: flex;
            align-items: center;
            padding: 10px 15px;
            background-color: #f8f9fa;
            border-radius: 5px;
            border-left: 3px solid #1e5799;
        }
        
        .question-number {
            width: 30px;
            height: 30px;
            background-color: #1e5799;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 15px;
            flex-shrink: 0;
        }
        
        .question-text {
            flex: 1;
            font-weight: 500;
            color: #333;
        }
        
        .answer-indicator {
            margin-left: 15px;
            flex-shrink: 0;
        }
        
        .answer-yes {
            color: #dc3545;
            font-weight: bold;
        }
        
        .answer-no {
            color: #28a745;
            font-weight: bold;
        }
        
        /* KETERANGAN BOX */
        .keterangan-box {
            background-color: #f8f9fa;
            border: 1px solid #e1e8ed;
            border-left: 3px solid #1e5799;
            border-radius: 5px;
            padding: 15px;
            margin: 20px 0;
        }
        
        .keterangan-box .keterangan-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 10px;
            font-size: 14pt;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .keterangan-box .keterangan-text {
            font-size: 12pt;
            line-height: 1.6;
            white-space: pre-wrap;
        }
        
        .keterangan-textarea {
            width: 100%;
            min-height: 100px;
            padding: 10px;
            border: 1px solid #ced4da;
            border-radius: 4px;
            font-family: inherit;
            font-size: 12pt;
            line-height: 1.6;
            resize: vertical;
        }
        
        .edit-btn, .save-btn, .cancel-btn {
            padding: 5px 10px;
            font-size: 10pt;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            margin-left: 5px;
        }
        
        .edit-btn {
            background-color: #17a2b8;
            color: white;
        }
        
        .edit-btn:hover {
            background-color: #138496;
        }
        
        .save-btn {
            background-color: #28a745;
            color: white;
        }
        
        .save-btn:hover {
            background-color: #218838;
        }
        
        .cancel-btn {
            background-color: #6c757d;
            color: white;
        }
        
        .cancel-btn:hover {
            background-color: #5a6268;
        }
        
        .edit-mode {
            display: none;
        }
        
        .view-mode {
            display: block;
        }
        
        /* EMPTY MESSAGE */
        .empty-message {
            text-align: center;
            padding: 30px;
            color: #666;
        }
        
        .empty-message h3 {
            margin-bottom: 10px;
            color: #1e5799;
        }
        
        /* FOOTER */
        .footer {
            padding: 15px 20px;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .footer-info {
            font-size: 10pt;
            color: #666;
        }
        
        /* TOMBOL TUTUP KHUSUS UNTUK POPUP */
        .popup-close-container {
            padding: 15px 20px;
            text-align: center;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
        }
        
        .popup-close-btn {
            padding: 8px 16px;
            background-color: #6c757d;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12pt;
        }
        
        .popup-close-btn:hover {
            background-color: #5a6268;
        }
        
        /* NOTIFICATION */
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 15px 20px;
            border-radius: 5px;
            color: white;
            font-weight: 500;
            z-index: 1000;
            display: none;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .notification.success {
            background-color: #28a745;
        }
        
        .notification.error {
            background-color: #dc3545;
        }
        
        /* STYLE KHUSUS UNTUK TAMPILAN DI POPUP */
        body.popup-mode {
            padding: 10px;
            background: white;
        }
        
        .popup-mode .container {
            box-shadow: none;
            border-radius: 0;
        }
    </style>
</head>
<body class="popup-mode">
    <div class="container">
        <div class="header">
            <h1>HASIL SCREENING SRQ-29</h1>
            <h2>Self Reporting Questionnaire 29</h2>
        </div>
        
        <div class="patient-info">
            <div class="patient-info-grid">
                <div class="patient-info-item">
                    <div class="info-label">Nama</div>
                    <div class="info-value"><?= htmlspecialchars($nama_pasien) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">No. RM</div>
                    <div class="info-value"><?= htmlspecialchars($no_rekam_medis) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Umur/Jenis Kelamin</div>
                    <div class="info-value"><?= htmlspecialchars($umur) ?> / <?= htmlspecialchars($jenis_kelamin) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal MCU</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($registrasi['tanggal'])) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Instansi/Perusahaan</div>
                    <div class="info-value"><?= htmlspecialchars($perusahaan) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal Screening</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($data_srq['tanggal_screening'])) ?></div>
                </div>
            </div>
        </div>
        
        <div class="content">
            <?php if (!$has_srq_data): ?>
                <div class="empty-message">
                    <h3>Belum Ada Data Hasil Screening SRQ-29</h3>
                    <p>Data hasil screening SRQ-29 untuk pasien ini belum tersedia.</p>
                </div>
            <?php else: ?>
                <div class="section-title">RINGKASAN HASIL SCREENING</div>
                
                <div class="score-summary">
                    <div class="score-item">
                        <div class="score-label">Total Skor</div>
                        <div class="score-value">
                            <?= htmlspecialchars($data_srq['total_score']) ?>
                            <?php
                            $score = $data_srq['total_score'] ?? 0;
                            $interpretasi = $data_srq['interpretasi'] ?? '';
                            if (empty($interpretasi)) {
                                if ($score >= 6) {
                                    $interpretasi = 'Risiko Tinggi';
                                    $score_class = 'score-high';
                                } elseif ($score >= 3) {
                                    $interpretasi = 'Risiko Sedang';
                                    $score_class = 'score-medium';
                                } else {
                                    $interpretasi = 'Risiko Rendah';
                                    $score_class = 'score-low';
                                }
                            } else {
                                $score_class = ($interpretasi == 'Risiko Tinggi') ? 'score-high' : 
                                              (($interpretasi == 'Risiko Sedang') ? 'score-medium' : 'score-low');
                            }
                            ?>
                            <span class="score-badge <?= $score_class ?>"><?= htmlspecialchars($interpretasi) ?></span>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Jawaban "Ya"</div>
                        <div class="score-value">
                            <?php
                            $yes_count = 0;
                            for ($i = 1; $i <= 29; $i++) {
                                if (($data_srq["q{$i}"] ?? 'T') == 'Y') {
                                    $yes_count++;
                                }
                            }
                            echo $yes_count . ' dari 29 pertanyaan';
                            ?>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Dokter Pemeriksa</div>
                        <div class="score-value"><?= htmlspecialchars($data_srq['nama_dokter']) ?></div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Interpretasi Skor</div>
                        <div class="score-value">
                            <small>
                                0-2: Risiko Rendah<br>
                                3-5: Risiko Sedang<br>
                                6+: Risiko Tinggi
                            </small>
                        </div>
                    </div>
                </div>
                
                <div class="section-title">DAFTAR PERTANYAAN DAN JAWABAN</div>
                
                <div class="questions-grid">
                    <?php for ($i = 1; $i <= 29; $i++): 
                        $answer = $data_srq["q{$i}"] ?? 'T';
                        $is_yes = $answer === 'Y';
                        $question_text = $questions[$i] ?? "Pertanyaan $i";
                    ?>
                    <div class="question-row">
                        <div class="question-number"><?= $i ?></div>
                        <div class="question-text"><?= htmlspecialchars($question_text) ?></div>
                        <div class="answer-indicator">
                            <?php if ($is_yes): ?>
                                <span class="answer-yes"><i class="fas fa-check-circle"></i> Ya</span>
                            <?php else: ?>
                                <span class="answer-no"><i class="fas fa-times-circle"></i> Tidak</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endfor; ?>
                </div>
                
                <div class="keterangan-box">
                    <div class="keterangan-label">
                        KETERANGAN / KESIMPULAN
                        <div class="view-mode">
                            <button class="edit-btn" onclick="editKeterangan()">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                        </div>
                        <div class="edit-mode">
                            <button class="save-btn" onclick="saveKeterangan()">
                                <i class="fas fa-save"></i> Simpan
                            </button>
                            <button class="cancel-btn" onclick="cancelEdit()">
                                <i class="fas fa-times"></i> Batal
                            </button>
                        </div>
                    </div>
                    <div class="keterangan-text view-mode" id="keteranganText"><?= htmlspecialchars($data_srq['keterangan']) ?></div>
                    <textarea class="keterangan-textarea edit-mode" id="keteranganTextarea"><?= htmlspecialchars($data_srq['keterangan']) ?></textarea>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="footer">
            <div class="footer-info">
                Dokter Pemeriksa: <?= htmlspecialchars($data_srq['nama_dokter']) ?>
            </div>
        </div>
        
        <!-- TOMBOL TUTUP KHUSUS UNTUK POPUP -->
        <div class="popup-close-container">
            <button onclick="closePopup()" class="popup-close-btn">
                <i class="fas fa-times mr-1"></i> Tutup Pemeriksaan
            </button>
        </div>
    </div>
    
    <div class="notification" id="notification"></div>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        let originalKeterangan = '';
        
        function editKeterangan() {
            originalKeterangan = $('#keteranganText').text();
            $('#keteranganText').hide();
            $('.view-mode').hide();
            $('#keteranganTextarea').show();
            $('.edit-mode').show();
            $('#keteranganTextarea').focus();
        }
        
        function cancelEdit() {
            $('#keteranganTextarea').val(originalKeterangan);
            $('#keteranganTextarea').hide();
            $('.edit-mode').hide();
            $('#keteranganText').show();
            $('.view-mode').show();
        }
        
        function saveKeterangan() {
            const keterangan = $('#keteranganTextarea').val();
            const srqId = <?= $data_srq['id'] ?>;
            
            $.ajax({
                url: 'update_srq_keterangan.php',
                type: 'POST',
                data: {
                    srq_id: srqId,
                    keterangan: keterangan
                },
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        $('#keteranganText').text(keterangan);
                        $('#keteranganTextarea').hide();
                        $('.edit-mode').hide();
                        $('#keteranganText').show();
                        $('.view-mode').show();
                        showNotification('Keterangan berhasil diperbarui', 'success');
                    } else {
                        showNotification('Gagal memperbarui keterangan: ' + response.message, 'error');
                    }
                },
                error: function() {
                    showNotification('Terjadi kesalahan saat memperbarui keterangan', 'error');
                }
            });
        }
        
        function showNotification(message, type) {
            const notification = $('#notification');
            notification.text(message);
            notification.removeClass('success error').addClass(type);
            notification.fadeIn();
            
            setTimeout(function() {
                notification.fadeOut();
            }, 3000);
        }
        
        // Handle Enter key in textarea
        $('#keteranganTextarea').on('keydown', function(e) {
            if (e.ctrlKey && e.keyCode === 13) {
                e.preventDefault();
                saveKeterangan();
            }
        });
        
        // Fungsi untuk menutup popup (komunikasi dengan parent window)
        function closePopup() {
            if (window.parent && window.parent.closePopup) {
                window.parent.closePopup();
            } else {
                // Fallback jika diakses langsung
                window.close();
            }
        }
        
        // Deteksi jika diakses dalam iframe
        if (window !== window.top) {
            // Diakses dalam iframe, sembunyikan tombol close default
            $('.popup-close-container').show();
        } else {
            // Diakses langsung, sembunyikan tombol close popup
            $('.popup-close-container').hide();
        }
    </script>
</body>
</html><?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include '../conf/koneksi.php';

// Ambil parameter yang dibutuhkan
$registrasi_mcu_id = $_GET['registrasi_mcu_id'] ?? null;
$no_rkm_medis = $_GET['no_rkm_medis'] ?? null;

// Validasi parameter
if (empty($registrasi_mcu_id) || empty($no_rkm_medis)) {
    die('<div class="alert alert-danger">ID Registrasi MCU tidak valid</div>');
}

try {
    // Get registration and patient data
    $query_registrasi = $koneksi->query("
        SELECT r.*, p.*, 
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE r.id = '$registrasi_mcu_id'
        LIMIT 1
    ");
    
    if (!$query_registrasi) {
        throw new Exception("Error query registrasi");
    }
    
    if ($query_registrasi->num_rows === 0) {
        throw new Exception("Data registrasi tidak ditemukan");
    }
    
    $registrasi = $query_registrasi->fetch_assoc();
    $pasien = $registrasi;
    $no_rekam_medis = $registrasi['no_rkm_medis'] ?? 'N/A';
    $nama_pasien = $registrasi['nm_pasien'] ?? 'N/A';
    $jenis_kelamin = ($registrasi['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
    $umur = ($registrasi['umur'] ?? '0') . ' tahun';
    $perusahaan = !empty($registrasi['perusahaan']) ? $registrasi['perusahaan'] : '-';

    // Get SRQ-29 results for this registration
    $query_srq = $koneksi->query("
        SELECT s.*, d.nama as nama_dokter
        FROM srq29 s
        LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
        WHERE s.registrasi_mcu_id = '$registrasi_mcu_id'
        LIMIT 1
    ");

    if (!$query_srq) {
        throw new Exception("Error query SRQ-29");
    }

    if ($query_srq->num_rows === 0) {
        // Jika tidak ada hasil SRQ-29, tetap tampilkan data pasien dengan pesan
        $data_srq = [
            'id' => 0,
            'tanggal_screening' => date('Y-m-d'),
            'total_score' => 0,
            'interpretasi' => '',
            'keterangan' => '',
            'nama_dokter' => 'Dokter Pemeriksa'
        ];
        $has_srq_data = false;
        
        // Inisialisasi array jawaban kosong
        for ($i = 1; $i <= 29; $i++) {
            $data_srq["q{$i}"] = 'T';
        }
    } else {
        $data_srq = $query_srq->fetch_assoc();
        $has_srq_data = true;
    }

} catch (Exception $e) {
    exit('<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>');
}

// Daftar pertanyaan SRQ-29
$questions = [
    1 => "Apakah Anda sering merasa sakit kepala?",
    2 => "Apakah nafsu makan Anda buruk?",
    3 => "Apakah tidur Anda tidak nyenyak?",
    4 => "Apakah Anda mudah ketakutan?",
    5 => "Apakah tangan Anda gemetar?",
    6 => "Apakah Anda merasa gugup, tegang, atau cemas?",
    7 => "Apakah pencernaan Anda terganggu?",
    8 => "Apakah Anda sulit berpikir jernih?",
    9 => "Apakah Anda merasa tidak bahagia?",
    10 => "Apakah Anda lebih banyak menangis daripada biasanya?",
    11 => "Apakah Anda sulit menikmati kegiatan sehari-hari?",
    12 => "Apakah Anda sulit mengambil keputusan?",
    13 => "Apakah pekerjaan sehari-hari Anda terbengkalai?",
    14 => "Apakah Anda tidak mampu berperan dalam kehidupan?",
    15 => "Apakah Anda kehilangan minat terhadap berbagai hal?",
    16 => "Apakah Anda merasa tidak berharga?",
    17 => "Apakah Anda pernah berpikir untuk mengakhiri hidup?",
    18 => "Apakah Anda merasa lelah sepanjang waktu?",
    19 => "Apakah Anda merasa tidak nyaman pada perut?",
    20 => "Apakah Anda mudah lelah?",
    21 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain untuk meringankan perasaan tersebut?",
    22 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain lebih banyak dari biasanya?",
    23 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang penggunaan obat penenang, obat tidur, analgesik, atau obat lain tersebut?",
    24 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    25 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol (bir, anggur, minuman keras)?",
    26 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol lebih banyak dari biasanya?",
    27 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?",
    28 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    29 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?"
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hasil Screening SRQ-29 - <?= htmlspecialchars($nama_pasien) ?> (<?= htmlspecialchars($no_rekam_medis) ?>)</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* RESET STYLE */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', 'Helvetica Neue', Arial, sans-serif;
            font-size: 12pt;
            width: 100%;
            margin: 0;
            padding: 20px;
            line-height: 1.5;
            color: #333;
            background: #f5f5f5;
        }
        
        /* KONTAINER UTAMA */
        .container {
            width: 100%;
            max-width: 1000px;
            margin: 0 auto;
            padding: 0;
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        /* HEADER */
        .header {
            width: 100%;
            padding: 20px;
            background-color: #1e5799;
            color: white;
            text-align: center;
        }
        
        .header h1 {
            font-size: 20pt;
            margin-bottom: 5px;
            font-weight: 600;
        }
        
        .header h2 {
            font-size: 14pt;
            font-weight: 400;
            opacity: 0.9;
        }
        
        /* INFORMASI PASIEN */
        .patient-info {
            padding: 20px;
            background-color: #f8f9fa;
            border-bottom: 1px solid #e1e8ed;
        }
        
        .patient-info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }
        
        .patient-info-item {
            display: flex;
            margin-bottom: 5px;
        }
        
        .info-label {
            font-weight: 600;
            width: 40%;
            color: #555;
        }
        
        .info-value {
            width: 60%;
            font-weight: 500;
        }
        
        /* CONTENT */
        .content {
            padding: 20px;
        }
        
        /* SECTION TITLE */
        .section-title {
            margin-top: 20px;
            margin-bottom: 15px;
            font-size: 16pt;
            font-weight: 600;
            color: #1e5799;
            border-bottom: 2px solid #1e5799;
            padding-bottom: 5px;
        }
        
        /* SCORE SUMMARY */
        .score-summary {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .score-item {
            background-color: #f8f9fa;
            border-radius: 5px;
            padding: 15px;
            border-left: 3px solid #1e5799;
        }
        
        .score-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 5px;
            font-size: 12pt;
        }
        
        .score-value {
            font-size: 14pt;
            font-weight: 500;
        }
        
        .score-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-weight: bold;
            color: white;
            margin-left: 10px;
        }
        
        .score-low {
            background-color: #28a745;
        }
        
        .score-medium {
            background-color: #ffc107;
            color: #212529;
        }
        
        .score-high {
            background-color: #dc3545;
        }
        
        /* QUESTIONS GRID */
        .questions-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .question-row {
            display: flex;
            align-items: center;
            padding: 10px 15px;
            background-color: #f8f9fa;
            border-radius: 5px;
            border-left: 3px solid #1e5799;
        }
        
        .question-number {
            width: 30px;
            height: 30px;
            background-color: #1e5799;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 15px;
            flex-shrink: 0;
        }
        
        .question-text {
            flex: 1;
            font-weight: 500;
            color: #333;
        }
        
        .answer-indicator {
            margin-left: 15px;
            flex-shrink: 0;
        }
        
        .answer-yes {
            color: #dc3545;
            font-weight: bold;
        }
        
        .answer-no {
            color: #28a745;
            font-weight: bold;
        }
        
        /* KETERANGAN BOX */
        .keterangan-box {
            background-color: #f8f9fa;
            border: 1px solid #e1e8ed;
            border-left: 3px solid #1e5799;
            border-radius: 5px;
            padding: 15px;
            margin: 20px 0;
        }
        
        .keterangan-box .keterangan-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 10px;
            font-size: 14pt;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .keterangan-box .keterangan-text {
            font-size: 12pt;
            line-height: 1.6;
            white-space: pre-wrap;
        }
        
        .keterangan-textarea {
            width: 100%;
            min-height: 100px;
            padding: 10px;
            border: 1px solid #ced4da;
            border-radius: 4px;
            font-family: inherit;
            font-size: 12pt;
            line-height: 1.6;
            resize: vertical;
        }
        
        .edit-btn, .save-btn, .cancel-btn {
            padding: 5px 10px;
            font-size: 10pt;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            margin-left: 5px;
        }
        
        .edit-btn {
            background-color: #17a2b8;
            color: white;
        }
        
        .edit-btn:hover {
            background-color: #138496;
        }
        
        .save-btn {
            background-color: #28a745;
            color: white;
        }
        
        .save-btn:hover {
            background-color: #218838;
        }
        
        .cancel-btn {
            background-color: #6c757d;
            color: white;
        }
        
        .cancel-btn:hover {
            background-color: #5a6268;
        }
        
        .edit-mode {
            display: none;
        }
        
        .view-mode {
            display: block;
        }
        
        /* EMPTY MESSAGE */
        .empty-message {
            text-align: center;
            padding: 30px;
            color: #666;
        }
        
        .empty-message h3 {
            margin-bottom: 10px;
            color: #1e5799;
        }
        
        /* FOOTER */
        .footer {
            padding: 15px 20px;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .footer-info {
            font-size: 10pt;
            color: #666;
        }
        
        /* TOMBOL TUTUP KHUSUS UNTUK POPUP */
        .popup-close-container {
            padding: 15px 20px;
            text-align: center;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
        }
        
        .popup-close-btn {
            padding: 8px 16px;
            background-color: #6c757d;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12pt;
        }
        
        .popup-close-btn:hover {
            background-color: #5a6268;
        }
        
        /* NOTIFICATION */
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 15px 20px;
            border-radius: 5px;
            color: white;
            font-weight: 500;
            z-index: 1000;
            display: none;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .notification.success {
            background-color: #28a745;
        }
        
        .notification.error {
            background-color: #dc3545;
        }
        
        /* STYLE KHUSUS UNTUK TAMPILAN DI POPUP */
        body.popup-mode {
            padding: 10px;
            background: white;
        }
        
        .popup-mode .container {
            box-shadow: none;
            border-radius: 0;
        }
    </style>
</head>
<body class="popup-mode">
    <div class="container">
        <div class="header">
            <h1>HASIL SCREENING SRQ-29</h1>
            <h2>Self Reporting Questionnaire 29</h2>
        </div>
        
        <div class="patient-info">
            <div class="patient-info-grid">
                <div class="patient-info-item">
                    <div class="info-label">Nama</div>
                    <div class="info-value"><?= htmlspecialchars($nama_pasien) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">No. RM</div>
                    <div class="info-value"><?= htmlspecialchars($no_rekam_medis) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Umur/Jenis Kelamin</div>
                    <div class="info-value"><?= htmlspecialchars($umur) ?> / <?= htmlspecialchars($jenis_kelamin) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal MCU</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($registrasi['tanggal'])) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Instansi/Perusahaan</div>
                    <div class="info-value"><?= htmlspecialchars($perusahaan) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal Screening</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($data_srq['tanggal_screening'])) ?></div>
                </div>
            </div>
        </div>
        
        <div class="content">
            <?php if (!$has_srq_data): ?>
                <div class="empty-message">
                    <h3>Belum Ada Data Hasil Screening SRQ-29</h3>
                    <p>Data hasil screening SRQ-29 untuk pasien ini belum tersedia.</p>
                </div>
            <?php else: ?>
                <div class="section-title">RINGKASAN HASIL SCREENING</div>
                
                <div class="score-summary">
                    <div class="score-item">
                        <div class="score-label">Total Skor</div>
                        <div class="score-value">
                            <?= htmlspecialchars($data_srq['total_score']) ?>
                            <?php
                            $score = $data_srq['total_score'] ?? 0;
                            $interpretasi = $data_srq['interpretasi'] ?? '';
                            if (empty($interpretasi)) {
                                if ($score >= 6) {
                                    $interpretasi = 'Risiko Tinggi';
                                    $score_class = 'score-high';
                                } elseif ($score >= 3) {
                                    $interpretasi = 'Risiko Sedang';
                                    $score_class = 'score-medium';
                                } else {
                                    $interpretasi = 'Risiko Rendah';
                                    $score_class = 'score-low';
                                }
                            } else {
                                $score_class = ($interpretasi == 'Risiko Tinggi') ? 'score-high' : 
                                              (($interpretasi == 'Risiko Sedang') ? 'score-medium' : 'score-low');
                            }
                            ?>
                            <span class="score-badge <?= $score_class ?>"><?= htmlspecialchars($interpretasi) ?></span>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Jawaban "Ya"</div>
                        <div class="score-value">
                            <?php
                            $yes_count = 0;
                            for ($i = 1; $i <= 29; $i++) {
                                if (($data_srq["q{$i}"] ?? 'T') == 'Y') {
                                    $yes_count++;
                                }
                            }
                            echo $yes_count . ' dari 29 pertanyaan';
                            ?>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Dokter Pemeriksa</div>
                        <div class="score-value"><?= htmlspecialchars($data_srq['nama_dokter']) ?></div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Interpretasi Skor</div>
                        <div class="score-value">
                            <small>
                                0-2: Risiko Rendah<br>
                                3-5: Risiko Sedang<br>
                                6+: Risiko Tinggi
                            </small>
                        </div>
                    </div>
                </div>
                
                <div class="section-title">DAFTAR PERTANYAAN DAN JAWABAN</div>
                
                <div class="questions-grid">
                    <?php for ($i = 1; $i <= 29; $i++): 
                        $answer = $data_srq["q{$i}"] ?? 'T';
                        $is_yes = $answer === 'Y';
                        $question_text = $questions[$i] ?? "Pertanyaan $i";
                    ?>
                    <div class="question-row">
                        <div class="question-number"><?= $i ?></div>
                        <div class="question-text"><?= htmlspecialchars($question_text) ?></div>
                        <div class="answer-indicator">
                            <?php if ($is_yes): ?>
                                <span class="answer-yes"><i class="fas fa-check-circle"></i> Ya</span>
                            <?php else: ?>
                                <span class="answer-no"><i class="fas fa-times-circle"></i> Tidak</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endfor; ?>
                </div>
                
                <div class="keterangan-box">
                    <div class="keterangan-label">
                        KETERANGAN / KESIMPULAN
                        <div class="view-mode">
                            <button class="edit-btn" onclick="editKeterangan()">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                        </div>
                        <div class="edit-mode">
                            <button class="save-btn" onclick="saveKeterangan()">
                                <i class="fas fa-save"></i> Simpan
                            </button>
                            <button class="cancel-btn" onclick="cancelEdit()">
                                <i class="fas fa-times"></i> Batal
                            </button>
                        </div>
                    </div>
                    <div class="keterangan-text view-mode" id="keteranganText"><?= htmlspecialchars($data_srq['keterangan']) ?></div>
                    <textarea class="keterangan-textarea edit-mode" id="keteranganTextarea"><?= htmlspecialchars($data_srq['keterangan']) ?></textarea>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="footer">
            <div class="footer-info">
                Dokter Pemeriksa: <?= htmlspecialchars($data_srq['nama_dokter']) ?>
            </div>
        </div>
        
        <!-- TOMBOL TUTUP KHUSUS UNTUK POPUP -->
        <div class="popup-close-container">
            <button onclick="closePopup()" class="popup-close-btn">
                <i class="fas fa-times mr-1"></i> Tutup Pemeriksaan
            </button>
        </div>
    </div>
    
    <div class="notification" id="notification"></div>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        let originalKeterangan = '';
        
        function editKeterangan() {
            originalKeterangan = $('#keteranganText').text();
            $('#keteranganText').hide();
            $('.view-mode').hide();
            $('#keteranganTextarea').show();
            $('.edit-mode').show();
            $('#keteranganTextarea').focus();
        }
        
        function cancelEdit() {
            $('#keteranganTextarea').val(originalKeterangan);
            $('#keteranganTextarea').hide();
            $('.edit-mode').hide();
            $('#keteranganText').show();
            $('.view-mode').show();
        }
        
        function saveKeterangan() {
            const keterangan = $('#keteranganTextarea').val();
            const srqId = <?= $data_srq['id'] ?>;
            
            $.ajax({
                url: 'update_srq_keterangan.php',
                type: 'POST',
                data: {
                    srq_id: srqId,
                    keterangan: keterangan
                },
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        $('#keteranganText').text(keterangan);
                        $('#keteranganTextarea').hide();
                        $('.edit-mode').hide();
                        $('#keteranganText').show();
                        $('.view-mode').show();
                        showNotification('Keterangan berhasil diperbarui', 'success');
                    } else {
                        showNotification('Gagal memperbarui keterangan: ' + response.message, 'error');
                    }
                },
                error: function() {
                    showNotification('Terjadi kesalahan saat memperbarui keterangan', 'error');
                }
            });
        }
        
        function showNotification(message, type) {
            const notification = $('#notification');
            notification.text(message);
            notification.removeClass('success error').addClass(type);
            notification.fadeIn();
            
            setTimeout(function() {
                notification.fadeOut();
            }, 3000);
        }
        
        // Handle Enter key in textarea
        $('#keteranganTextarea').on('keydown', function(e) {
            if (e.ctrlKey && e.keyCode === 13) {
                e.preventDefault();
                saveKeterangan();
            }
        });
        
        // Fungsi untuk menutup popup (komunikasi dengan parent window)
        function closePopup() {
            if (window.parent && window.parent.closePopup) {
                window.parent.closePopup();
            } else {
                // Fallback jika diakses langsung
                window.close();
            }
        }
        
        // Deteksi jika diakses dalam iframe
        if (window !== window.top) {
            // Diakses dalam iframe, sembunyikan tombol close default
            $('.popup-close-container').show();
        } else {
            // Diakses langsung, sembunyikan tombol close popup
            $('.popup-close-container').hide();
        }
    </script>
</body>
</html><?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include '../conf/koneksi.php';

// Ambil parameter yang dibutuhkan
$registrasi_mcu_id = $_GET['registrasi_mcu_id'] ?? null;
$no_rkm_medis = $_GET['no_rkm_medis'] ?? null;

// Validasi parameter
if (empty($registrasi_mcu_id) || empty($no_rkm_medis)) {
    die('<div class="alert alert-danger">ID Registrasi MCU tidak valid</div>');
}

try {
    // Get registration and patient data
    $query_registrasi = $koneksi->query("
        SELECT r.*, p.*, 
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE r.id = '$registrasi_mcu_id'
        LIMIT 1
    ");
    
    if (!$query_registrasi) {
        throw new Exception("Error query registrasi");
    }
    
    if ($query_registrasi->num_rows === 0) {
        throw new Exception("Data registrasi tidak ditemukan");
    }
    
    $registrasi = $query_registrasi->fetch_assoc();
    $pasien = $registrasi;
    $no_rekam_medis = $registrasi['no_rkm_medis'] ?? 'N/A';
    $nama_pasien = $registrasi['nm_pasien'] ?? 'N/A';
    $jenis_kelamin = ($registrasi['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
    $umur = ($registrasi['umur'] ?? '0') . ' tahun';
    $perusahaan = !empty($registrasi['perusahaan']) ? $registrasi['perusahaan'] : '-';

    // Get SRQ-29 results for this registration
    $query_srq = $koneksi->query("
        SELECT s.*, d.nama as nama_dokter
        FROM srq29 s
        LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
        WHERE s.registrasi_mcu_id = '$registrasi_mcu_id'
        LIMIT 1
    ");

    if (!$query_srq) {
        throw new Exception("Error query SRQ-29");
    }

    if ($query_srq->num_rows === 0) {
        // Jika tidak ada hasil SRQ-29, tetap tampilkan data pasien dengan pesan
        $data_srq = [
            'id' => 0,
            'tanggal_screening' => date('Y-m-d'),
            'total_score' => 0,
            'interpretasi' => '',
            'keterangan' => '',
            'nama_dokter' => 'Dokter Pemeriksa'
        ];
        $has_srq_data = false;
        
        // Inisialisasi array jawaban kosong
        for ($i = 1; $i <= 29; $i++) {
            $data_srq["q{$i}"] = 'T';
        }
    } else {
        $data_srq = $query_srq->fetch_assoc();
        $has_srq_data = true;
    }

} catch (Exception $e) {
    exit('<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>');
}

// Daftar pertanyaan SRQ-29
$questions = [
    1 => "Apakah Anda sering merasa sakit kepala?",
    2 => "Apakah nafsu makan Anda buruk?",
    3 => "Apakah tidur Anda tidak nyenyak?",
    4 => "Apakah Anda mudah ketakutan?",
    5 => "Apakah tangan Anda gemetar?",
    6 => "Apakah Anda merasa gugup, tegang, atau cemas?",
    7 => "Apakah pencernaan Anda terganggu?",
    8 => "Apakah Anda sulit berpikir jernih?",
    9 => "Apakah Anda merasa tidak bahagia?",
    10 => "Apakah Anda lebih banyak menangis daripada biasanya?",
    11 => "Apakah Anda sulit menikmati kegiatan sehari-hari?",
    12 => "Apakah Anda sulit mengambil keputusan?",
    13 => "Apakah pekerjaan sehari-hari Anda terbengkalai?",
    14 => "Apakah Anda tidak mampu berperan dalam kehidupan?",
    15 => "Apakah Anda kehilangan minat terhadap berbagai hal?",
    16 => "Apakah Anda merasa tidak berharga?",
    17 => "Apakah Anda pernah berpikir untuk mengakhiri hidup?",
    18 => "Apakah Anda merasa lelah sepanjang waktu?",
    19 => "Apakah Anda merasa tidak nyaman pada perut?",
    20 => "Apakah Anda mudah lelah?",
    21 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain untuk meringankan perasaan tersebut?",
    22 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain lebih banyak dari biasanya?",
    23 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang penggunaan obat penenang, obat tidur, analgesik, atau obat lain tersebut?",
    24 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    25 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol (bir, anggur, minuman keras)?",
    26 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol lebih banyak dari biasanya?",
    27 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?",
    28 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    29 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?"
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hasil Screening SRQ-29 - <?= htmlspecialchars($nama_pasien) ?> (<?= htmlspecialchars($no_rekam_medis) ?>)</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* RESET STYLE */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', 'Helvetica Neue', Arial, sans-serif;
            font-size: 12pt;
            width: 100%;
            margin: 0;
            padding: 20px;
            line-height: 1.5;
            color: #333;
            background: #f5f5f5;
        }
        
        /* KONTAINER UTAMA */
        .container {
            width: 100%;
            max-width: 1000px;
            margin: 0 auto;
            padding: 0;
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        /* HEADER */
        .header {
            width: 100%;
            padding: 20px;
            background-color: #1e5799;
            color: white;
            text-align: center;
        }
        
        .header h1 {
            font-size: 20pt;
            margin-bottom: 5px;
            font-weight: 600;
        }
        
        .header h2 {
            font-size: 14pt;
            font-weight: 400;
            opacity: 0.9;
        }
        
        /* INFORMASI PASIEN */
        .patient-info {
            padding: 20px;
            background-color: #f8f9fa;
            border-bottom: 1px solid #e1e8ed;
        }
        
        .patient-info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }
        
        .patient-info-item {
            display: flex;
            margin-bottom: 5px;
        }
        
        .info-label {
            font-weight: 600;
            width: 40%;
            color: #555;
        }
        
        .info-value {
            width: 60%;
            font-weight: 500;
        }
        
        /* CONTENT */
        .content {
            padding: 20px;
        }
        
        /* SECTION TITLE */
        .section-title {
            margin-top: 20px;
            margin-bottom: 15px;
            font-size: 16pt;
            font-weight: 600;
            color: #1e5799;
            border-bottom: 2px solid #1e5799;
            padding-bottom: 5px;
        }
        
        /* SCORE SUMMARY */
        .score-summary {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .score-item {
            background-color: #f8f9fa;
            border-radius: 5px;
            padding: 15px;
            border-left: 3px solid #1e5799;
        }
        
        .score-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 5px;
            font-size: 12pt;
        }
        
        .score-value {
            font-size: 14pt;
            font-weight: 500;
        }
        
        .score-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-weight: bold;
            color: white;
            margin-left: 10px;
        }
        
        .score-low {
            background-color: #28a745;
        }
        
        .score-medium {
            background-color: #ffc107;
            color: #212529;
        }
        
        .score-high {
            background-color: #dc3545;
        }
        
        /* QUESTIONS GRID */
        .questions-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .question-row {
            display: flex;
            align-items: center;
            padding: 10px 15px;
            background-color: #f8f9fa;
            border-radius: 5px;
            border-left: 3px solid #1e5799;
        }
        
        .question-number {
            width: 30px;
            height: 30px;
            background-color: #1e5799;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 15px;
            flex-shrink: 0;
        }
        
        .question-text {
            flex: 1;
            font-weight: 500;
            color: #333;
        }
        
        .answer-indicator {
            margin-left: 15px;
            flex-shrink: 0;
        }
        
        .answer-yes {
            color: #dc3545;
            font-weight: bold;
        }
        
        .answer-no {
            color: #28a745;
            font-weight: bold;
        }
        
        /* KETERANGAN BOX */
        .keterangan-box {
            background-color: #f8f9fa;
            border: 1px solid #e1e8ed;
            border-left: 3px solid #1e5799;
            border-radius: 5px;
            padding: 15px;
            margin: 20px 0;
        }
        
        .keterangan-box .keterangan-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 10px;
            font-size: 14pt;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .keterangan-box .keterangan-text {
            font-size: 12pt;
            line-height: 1.6;
            white-space: pre-wrap;
        }
        
        .keterangan-textarea {
            width: 100%;
            min-height: 100px;
            padding: 10px;
            border: 1px solid #ced4da;
            border-radius: 4px;
            font-family: inherit;
            font-size: 12pt;
            line-height: 1.6;
            resize: vertical;
        }
        
        .edit-btn, .save-btn, .cancel-btn {
            padding: 5px 10px;
            font-size: 10pt;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            margin-left: 5px;
        }
        
        .edit-btn {
            background-color: #17a2b8;
            color: white;
        }
        
        .edit-btn:hover {
            background-color: #138496;
        }
        
        .save-btn {
            background-color: #28a745;
            color: white;
        }
        
        .save-btn:hover {
            background-color: #218838;
        }
        
        .cancel-btn {
            background-color: #6c757d;
            color: white;
        }
        
        .cancel-btn:hover {
            background-color: #5a6268;
        }
        
        .edit-mode {
            display: none;
        }
        
        .view-mode {
            display: block;
        }
        
        /* EMPTY MESSAGE */
        .empty-message {
            text-align: center;
            padding: 30px;
            color: #666;
        }
        
        .empty-message h3 {
            margin-bottom: 10px;
            color: #1e5799;
        }
        
        /* FOOTER */
        .footer {
            padding: 15px 20px;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .footer-info {
            font-size: 10pt;
            color: #666;
        }
        
        /* TOMBOL TUTUP KHUSUS UNTUK POPUP */
        .popup-close-container {
            padding: 15px 20px;
            text-align: center;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
        }
        
        .popup-close-btn {
            padding: 8px 16px;
            background-color: #6c757d;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12pt;
        }
        
        .popup-close-btn:hover {
            background-color: #5a6268;
        }
        
        /* NOTIFICATION */
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 15px 20px;
            border-radius: 5px;
            color: white;
            font-weight: 500;
            z-index: 1000;
            display: none;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .notification.success {
            background-color: #28a745;
        }
        
        .notification.error {
            background-color: #dc3545;
        }
        
        /* STYLE KHUSUS UNTUK TAMPILAN DI POPUP */
        body.popup-mode {
            padding: 10px;
            background: white;
        }
        
        .popup-mode .container {
            box-shadow: none;
            border-radius: 0;
        }
    </style>
</head>
<body class="popup-mode">
    <div class="container">
        <div class="header">
            <h1>HASIL SCREENING SRQ-29</h1>
            <h2>Self Reporting Questionnaire 29</h2>
        </div>
        
        <div class="patient-info">
            <div class="patient-info-grid">
                <div class="patient-info-item">
                    <div class="info-label">Nama</div>
                    <div class="info-value"><?= htmlspecialchars($nama_pasien) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">No. RM</div>
                    <div class="info-value"><?= htmlspecialchars($no_rekam_medis) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Umur/Jenis Kelamin</div>
                    <div class="info-value"><?= htmlspecialchars($umur) ?> / <?= htmlspecialchars($jenis_kelamin) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal MCU</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($registrasi['tanggal'])) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Instansi/Perusahaan</div>
                    <div class="info-value"><?= htmlspecialchars($perusahaan) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal Screening</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($data_srq['tanggal_screening'])) ?></div>
                </div>
            </div>
        </div>
        
        <div class="content">
            <?php if (!$has_srq_data): ?>
                <div class="empty-message">
                    <h3>Belum Ada Data Hasil Screening SRQ-29</h3>
                    <p>Data hasil screening SRQ-29 untuk pasien ini belum tersedia.</p>
                </div>
            <?php else: ?>
                <div class="section-title">RINGKASAN HASIL SCREENING</div>
                
                <div class="score-summary">
                    <div class="score-item">
                        <div class="score-label">Total Skor</div>
                        <div class="score-value">
                            <?= htmlspecialchars($data_srq['total_score']) ?>
                            <?php
                            $score = $data_srq['total_score'] ?? 0;
                            $interpretasi = $data_srq['interpretasi'] ?? '';
                            if (empty($interpretasi)) {
                                if ($score >= 6) {
                                    $interpretasi = 'Risiko Tinggi';
                                    $score_class = 'score-high';
                                } elseif ($score >= 3) {
                                    $interpretasi = 'Risiko Sedang';
                                    $score_class = 'score-medium';
                                } else {
                                    $interpretasi = 'Risiko Rendah';
                                    $score_class = 'score-low';
                                }
                            } else {
                                $score_class = ($interpretasi == 'Risiko Tinggi') ? 'score-high' : 
                                              (($interpretasi == 'Risiko Sedang') ? 'score-medium' : 'score-low');
                            }
                            ?>
                            <span class="score-badge <?= $score_class ?>"><?= htmlspecialchars($interpretasi) ?></span>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Jawaban "Ya"</div>
                        <div class="score-value">
                            <?php
                            $yes_count = 0;
                            for ($i = 1; $i <= 29; $i++) {
                                if (($data_srq["q{$i}"] ?? 'T') == 'Y') {
                                    $yes_count++;
                                }
                            }
                            echo $yes_count . ' dari 29 pertanyaan';
                            ?>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Dokter Pemeriksa</div>
                        <div class="score-value"><?= htmlspecialchars($data_srq['nama_dokter']) ?></div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Interpretasi Skor</div>
                        <div class="score-value">
                            <small>
                                0-2: Risiko Rendah<br>
                                3-5: Risiko Sedang<br>
                                6+: Risiko Tinggi
                            </small>
                        </div>
                    </div>
                </div>
                
                <div class="section-title">DAFTAR PERTANYAAN DAN JAWABAN</div>
                
                <div class="questions-grid">
                    <?php for ($i = 1; $i <= 29; $i++): 
                        $answer = $data_srq["q{$i}"] ?? 'T';
                        $is_yes = $answer === 'Y';
                        $question_text = $questions[$i] ?? "Pertanyaan $i";
                    ?>
                    <div class="question-row">
                        <div class="question-number"><?= $i ?></div>
                        <div class="question-text"><?= htmlspecialchars($question_text) ?></div>
                        <div class="answer-indicator">
                            <?php if ($is_yes): ?>
                                <span class="answer-yes"><i class="fas fa-check-circle"></i> Ya</span>
                            <?php else: ?>
                                <span class="answer-no"><i class="fas fa-times-circle"></i> Tidak</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endfor; ?>
                </div>
                
                <div class="keterangan-box">
                    <div class="keterangan-label">
                        KETERANGAN / KESIMPULAN
                        <div class="view-mode">
                            <button class="edit-btn" onclick="editKeterangan()">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                        </div>
                        <div class="edit-mode">
                            <button class="save-btn" onclick="saveKeterangan()">
                                <i class="fas fa-save"></i> Simpan
                            </button>
                            <button class="cancel-btn" onclick="cancelEdit()">
                                <i class="fas fa-times"></i> Batal
                            </button>
                        </div>
                    </div>
                    <div class="keterangan-text view-mode" id="keteranganText"><?= htmlspecialchars($data_srq['keterangan']) ?></div>
                    <textarea class="keterangan-textarea edit-mode" id="keteranganTextarea"><?= htmlspecialchars($data_srq['keterangan']) ?></textarea>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="footer">
            <div class="footer-info">
                Dokter Pemeriksa: <?= htmlspecialchars($data_srq['nama_dokter']) ?>
            </div>
        </div>
        
        <!-- TOMBOL TUTUP KHUSUS UNTUK POPUP -->
        <div class="popup-close-container">
            <button onclick="closePopup()" class="popup-close-btn">
                <i class="fas fa-times mr-1"></i> Tutup Pemeriksaan
            </button>
        </div>
    </div>
    
    <div class="notification" id="notification"></div>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        let originalKeterangan = '';
        
        function editKeterangan() {
            originalKeterangan = $('#keteranganText').text();
            $('#keteranganText').hide();
            $('.view-mode').hide();
            $('#keteranganTextarea').show();
            $('.edit-mode').show();
            $('#keteranganTextarea').focus();
        }
        
        function cancelEdit() {
            $('#keteranganTextarea').val(originalKeterangan);
            $('#keteranganTextarea').hide();
            $('.edit-mode').hide();
            $('#keteranganText').show();
            $('.view-mode').show();
        }
        
        function saveKeterangan() {
            const keterangan = $('#keteranganTextarea').val();
            const srqId = <?= $data_srq['id'] ?>;
            
            $.ajax({
                url: 'update_srq_keterangan.php',
                type: 'POST',
                data: {
                    srq_id: srqId,
                    keterangan: keterangan
                },
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        $('#keteranganText').text(keterangan);
                        $('#keteranganTextarea').hide();
                        $('.edit-mode').hide();
                        $('#keteranganText').show();
                        $('.view-mode').show();
                        showNotification('Keterangan berhasil diperbarui', 'success');
                    } else {
                        showNotification('Gagal memperbarui keterangan: ' + response.message, 'error');
                    }
                },
                error: function() {
                    showNotification('Terjadi kesalahan saat memperbarui keterangan', 'error');
                }
            });
        }
        
        function showNotification(message, type) {
            const notification = $('#notification');
            notification.text(message);
            notification.removeClass('success error').addClass(type);
            notification.fadeIn();
            
            setTimeout(function() {
                notification.fadeOut();
            }, 3000);
        }
        
        // Handle Enter key in textarea
        $('#keteranganTextarea').on('keydown', function(e) {
            if (e.ctrlKey && e.keyCode === 13) {
                e.preventDefault();
                saveKeterangan();
            }
        });
        
        // Fungsi untuk menutup popup (komunikasi dengan parent window)
        function closePopup() {
            if (window.parent && window.parent.closePopup) {
                window.parent.closePopup();
            } else {
                // Fallback jika diakses langsung
                window.close();
            }
        }
        
        // Deteksi jika diakses dalam iframe
        if (window !== window.top) {
            // Diakses dalam iframe, sembunyikan tombol close default
            $('.popup-close-container').show();
        } else {
            // Diakses langsung, sembunyikan tombol close popup
            $('.popup-close-container').hide();
        }
    </script>
</body>
</html><?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include '../conf/koneksi.php';

// Ambil parameter yang dibutuhkan
$registrasi_mcu_id = $_GET['registrasi_mcu_id'] ?? null;
$no_rkm_medis = $_GET['no_rkm_medis'] ?? null;

// Validasi parameter
if (empty($registrasi_mcu_id) || empty($no_rkm_medis)) {
    die('<div class="alert alert-danger">ID Registrasi MCU tidak valid</div>');
}

try {
    // Get registration and patient data
    $query_registrasi = $koneksi->query("
        SELECT r.*, p.*, 
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE r.id = '$registrasi_mcu_id'
        LIMIT 1
    ");
    
    if (!$query_registrasi) {
        throw new Exception("Error query registrasi");
    }
    
    if ($query_registrasi->num_rows === 0) {
        throw new Exception("Data registrasi tidak ditemukan");
    }
    
    $registrasi = $query_registrasi->fetch_assoc();
    $pasien = $registrasi;
    $no_rekam_medis = $registrasi['no_rkm_medis'] ?? 'N/A';
    $nama_pasien = $registrasi['nm_pasien'] ?? 'N/A';
    $jenis_kelamin = ($registrasi['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
    $umur = ($registrasi['umur'] ?? '0') . ' tahun';
    $perusahaan = !empty($registrasi['perusahaan']) ? $registrasi['perusahaan'] : '-';

    // Get SRQ-29 results for this registration
    $query_srq = $koneksi->query("
        SELECT s.*, d.nama as nama_dokter
        FROM srq29 s
        LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
        WHERE s.registrasi_mcu_id = '$registrasi_mcu_id'
        LIMIT 1
    ");

    if (!$query_srq) {
        throw new Exception("Error query SRQ-29");
    }

    if ($query_srq->num_rows === 0) {
        // Jika tidak ada hasil SRQ-29, tetap tampilkan data pasien dengan pesan
        $data_srq = [
            'id' => 0,
            'tanggal_screening' => date('Y-m-d'),
            'total_score' => 0,
            'interpretasi' => '',
            'keterangan' => '',
            'nama_dokter' => 'Dokter Pemeriksa'
        ];
        $has_srq_data = false;
        
        // Inisialisasi array jawaban kosong
        for ($i = 1; $i <= 29; $i++) {
            $data_srq["q{$i}"] = 'T';
        }
    } else {
        $data_srq = $query_srq->fetch_assoc();
        $has_srq_data = true;
    }

} catch (Exception $e) {
    exit('<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>');
}

// Daftar pertanyaan SRQ-29
$questions = [
    1 => "Apakah Anda sering merasa sakit kepala?",
    2 => "Apakah nafsu makan Anda buruk?",
    3 => "Apakah tidur Anda tidak nyenyak?",
    4 => "Apakah Anda mudah ketakutan?",
    5 => "Apakah tangan Anda gemetar?",
    6 => "Apakah Anda merasa gugup, tegang, atau cemas?",
    7 => "Apakah pencernaan Anda terganggu?",
    8 => "Apakah Anda sulit berpikir jernih?",
    9 => "Apakah Anda merasa tidak bahagia?",
    10 => "Apakah Anda lebih banyak menangis daripada biasanya?",
    11 => "Apakah Anda sulit menikmati kegiatan sehari-hari?",
    12 => "Apakah Anda sulit mengambil keputusan?",
    13 => "Apakah pekerjaan sehari-hari Anda terbengkalai?",
    14 => "Apakah Anda tidak mampu berperan dalam kehidupan?",
    15 => "Apakah Anda kehilangan minat terhadap berbagai hal?",
    16 => "Apakah Anda merasa tidak berharga?",
    17 => "Apakah Anda pernah berpikir untuk mengakhiri hidup?",
    18 => "Apakah Anda merasa lelah sepanjang waktu?",
    19 => "Apakah Anda merasa tidak nyaman pada perut?",
    20 => "Apakah Anda mudah lelah?",
    21 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain untuk meringankan perasaan tersebut?",
    22 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain lebih banyak dari biasanya?",
    23 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang penggunaan obat penenang, obat tidur, analgesik, atau obat lain tersebut?",
    24 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    25 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol (bir, anggur, minuman keras)?",
    26 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol lebih banyak dari biasanya?",
    27 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?",
    28 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    29 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?"
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hasil Screening SRQ-29 - <?= htmlspecialchars($nama_pasien) ?> (<?= htmlspecialchars($no_rekam_medis) ?>)</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* RESET STYLE */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', 'Helvetica Neue', Arial, sans-serif;
            font-size: 12pt;
            width: 100%;
            margin: 0;
            padding: 20px;
            line-height: 1.5;
            color: #333;
            background: #f5f5f5;
        }
        
        /* KONTAINER UTAMA */
        .container {
            width: 100%;
            max-width: 1000px;
            margin: 0 auto;
            padding: 0;
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        /* HEADER */
        .header {
            width: 100%;
            padding: 20px;
            background-color: #1e5799;
            color: white;
            text-align: center;
        }
        
        .header h1 {
            font-size: 20pt;
            margin-bottom: 5px;
            font-weight: 600;
        }
        
        .header h2 {
            font-size: 14pt;
            font-weight: 400;
            opacity: 0.9;
        }
        
        /* INFORMASI PASIEN */
        .patient-info {
            padding: 20px;
            background-color: #f8f9fa;
            border-bottom: 1px solid #e1e8ed;
        }
        
        .patient-info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }
        
        .patient-info-item {
            display: flex;
            margin-bottom: 5px;
        }
        
        .info-label {
            font-weight: 600;
            width: 40%;
            color: #555;
        }
        
        .info-value {
            width: 60%;
            font-weight: 500;
        }
        
        /* CONTENT */
        .content {
            padding: 20px;
        }
        
        /* SECTION TITLE */
        .section-title {
            margin-top: 20px;
            margin-bottom: 15px;
            font-size: 16pt;
            font-weight: 600;
            color: #1e5799;
            border-bottom: 2px solid #1e5799;
            padding-bottom: 5px;
        }
        
        /* SCORE SUMMARY */
        .score-summary {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .score-item {
            background-color: #f8f9fa;
            border-radius: 5px;
            padding: 15px;
            border-left: 3px solid #1e5799;
        }
        
        .score-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 5px;
            font-size: 12pt;
        }
        
        .score-value {
            font-size: 14pt;
            font-weight: 500;
        }
        
        .score-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-weight: bold;
            color: white;
            margin-left: 10px;
        }
        
        .score-low {
            background-color: #28a745;
        }
        
        .score-medium {
            background-color: #ffc107;
            color: #212529;
        }
        
        .score-high {
            background-color: #dc3545;
        }
        
        /* QUESTIONS GRID */
        .questions-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .question-row {
            display: flex;
            align-items: center;
            padding: 10px 15px;
            background-color: #f8f9fa;
            border-radius: 5px;
            border-left: 3px solid #1e5799;
        }
        
        .question-number {
            width: 30px;
            height: 30px;
            background-color: #1e5799;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 15px;
            flex-shrink: 0;
        }
        
        .question-text {
            flex: 1;
            font-weight: 500;
            color: #333;
        }
        
        .answer-indicator {
            margin-left: 15px;
            flex-shrink: 0;
        }
        
        .answer-yes {
            color: #dc3545;
            font-weight: bold;
        }
        
        .answer-no {
            color: #28a745;
            font-weight: bold;
        }
        
        /* KETERANGAN BOX */
        .keterangan-box {
            background-color: #f8f9fa;
            border: 1px solid #e1e8ed;
            border-left: 3px solid #1e5799;
            border-radius: 5px;
            padding: 15px;
            margin: 20px 0;
        }
        
        .keterangan-box .keterangan-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 10px;
            font-size: 14pt;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .keterangan-box .keterangan-text {
            font-size: 12pt;
            line-height: 1.6;
            white-space: pre-wrap;
        }
        
        .keterangan-textarea {
            width: 100%;
            min-height: 100px;
            padding: 10px;
            border: 1px solid #ced4da;
            border-radius: 4px;
            font-family: inherit;
            font-size: 12pt;
            line-height: 1.6;
            resize: vertical;
        }
        
        .edit-btn, .save-btn, .cancel-btn {
            padding: 5px 10px;
            font-size: 10pt;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            margin-left: 5px;
        }
        
        .edit-btn {
            background-color: #17a2b8;
            color: white;
        }
        
        .edit-btn:hover {
            background-color: #138496;
        }
        
        .save-btn {
            background-color: #28a745;
            color: white;
        }
        
        .save-btn:hover {
            background-color: #218838;
        }
        
        .cancel-btn {
            background-color: #6c757d;
            color: white;
        }
        
        .cancel-btn:hover {
            background-color: #5a6268;
        }
        
        .edit-mode {
            display: none;
        }
        
        .view-mode {
            display: block;
        }
        
        /* EMPTY MESSAGE */
        .empty-message {
            text-align: center;
            padding: 30px;
            color: #666;
        }
        
        .empty-message h3 {
            margin-bottom: 10px;
            color: #1e5799;
        }
        
        /* FOOTER */
        .footer {
            padding: 15px 20px;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .footer-info {
            font-size: 10pt;
            color: #666;
        }
        
        /* TOMBOL TUTUP KHUSUS UNTUK POPUP */
        .popup-close-container {
            padding: 15px 20px;
            text-align: center;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
        }
        
        .popup-close-btn {
            padding: 8px 16px;
            background-color: #6c757d;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12pt;
        }
        
        .popup-close-btn:hover {
            background-color: #5a6268;
        }
        
        /* NOTIFICATION */
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 15px 20px;
            border-radius: 5px;
            color: white;
            font-weight: 500;
            z-index: 1000;
            display: none;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .notification.success {
            background-color: #28a745;
        }
        
        .notification.error {
            background-color: #dc3545;
        }
        
        /* STYLE KHUSUS UNTUK TAMPILAN DI POPUP */
        body.popup-mode {
            padding: 10px;
            background: white;
        }
        
        .popup-mode .container {
            box-shadow: none;
            border-radius: 0;
        }
    </style>
</head>
<body class="popup-mode">
    <div class="container">
        <div class="header">
            <h1>HASIL SCREENING SRQ-29</h1>
            <h2>Self Reporting Questionnaire 29</h2>
        </div>
        
        <div class="patient-info">
            <div class="patient-info-grid">
                <div class="patient-info-item">
                    <div class="info-label">Nama</div>
                    <div class="info-value"><?= htmlspecialchars($nama_pasien) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">No. RM</div>
                    <div class="info-value"><?= htmlspecialchars($no_rekam_medis) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Umur/Jenis Kelamin</div>
                    <div class="info-value"><?= htmlspecialchars($umur) ?> / <?= htmlspecialchars($jenis_kelamin) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal MCU</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($registrasi['tanggal'])) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Instansi/Perusahaan</div>
                    <div class="info-value"><?= htmlspecialchars($perusahaan) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal Screening</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($data_srq['tanggal_screening'])) ?></div>
                </div>
            </div>
        </div>
        
        <div class="content">
            <?php if (!$has_srq_data): ?>
                <div class="empty-message">
                    <h3>Belum Ada Data Hasil Screening SRQ-29</h3>
                    <p>Data hasil screening SRQ-29 untuk pasien ini belum tersedia.</p>
                </div>
            <?php else: ?>
                <div class="section-title">RINGKASAN HASIL SCREENING</div>
                
                <div class="score-summary">
                    <div class="score-item">
                        <div class="score-label">Total Skor</div>
                        <div class="score-value">
                            <?= htmlspecialchars($data_srq['total_score']) ?>
                            <?php
                            $score = $data_srq['total_score'] ?? 0;
                            $interpretasi = $data_srq['interpretasi'] ?? '';
                            if (empty($interpretasi)) {
                                if ($score >= 6) {
                                    $interpretasi = 'Risiko Tinggi';
                                    $score_class = 'score-high';
                                } elseif ($score >= 3) {
                                    $interpretasi = 'Risiko Sedang';
                                    $score_class = 'score-medium';
                                } else {
                                    $interpretasi = 'Risiko Rendah';
                                    $score_class = 'score-low';
                                }
                            } else {
                                $score_class = ($interpretasi == 'Risiko Tinggi') ? 'score-high' : 
                                              (($interpretasi == 'Risiko Sedang') ? 'score-medium' : 'score-low');
                            }
                            ?>
                            <span class="score-badge <?= $score_class ?>"><?= htmlspecialchars($interpretasi) ?></span>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Jawaban "Ya"</div>
                        <div class="score-value">
                            <?php
                            $yes_count = 0;
                            for ($i = 1; $i <= 29; $i++) {
                                if (($data_srq["q{$i}"] ?? 'T') == 'Y') {
                                    $yes_count++;
                                }
                            }
                            echo $yes_count . ' dari 29 pertanyaan';
                            ?>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Dokter Pemeriksa</div>
                        <div class="score-value"><?= htmlspecialchars($data_srq['nama_dokter']) ?></div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Interpretasi Skor</div>
                        <div class="score-value">
                            <small>
                                0-2: Risiko Rendah<br>
                                3-5: Risiko Sedang<br>
                                6+: Risiko Tinggi
                            </small>
                        </div>
                    </div>
                </div>
                
                <div class="section-title">DAFTAR PERTANYAAN DAN JAWABAN</div>
                
                <div class="questions-grid">
                    <?php for ($i = 1; $i <= 29; $i++): 
                        $answer = $data_srq["q{$i}"] ?? 'T';
                        $is_yes = $answer === 'Y';
                        $question_text = $questions[$i] ?? "Pertanyaan $i";
                    ?>
                    <div class="question-row">
                        <div class="question-number"><?= $i ?></div>
                        <div class="question-text"><?= htmlspecialchars($question_text) ?></div>
                        <div class="answer-indicator">
                            <?php if ($is_yes): ?>
                                <span class="answer-yes"><i class="fas fa-check-circle"></i> Ya</span>
                            <?php else: ?>
                                <span class="answer-no"><i class="fas fa-times-circle"></i> Tidak</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endfor; ?>
                </div>
                
                <div class="keterangan-box">
                    <div class="keterangan-label">
                        KETERANGAN / KESIMPULAN
                        <div class="view-mode">
                            <button class="edit-btn" onclick="editKeterangan()">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                        </div>
                        <div class="edit-mode">
                            <button class="save-btn" onclick="saveKeterangan()">
                                <i class="fas fa-save"></i> Simpan
                            </button>
                            <button class="cancel-btn" onclick="cancelEdit()">
                                <i class="fas fa-times"></i> Batal
                            </button>
                        </div>
                    </div>
                    <div class="keterangan-text view-mode" id="keteranganText"><?= htmlspecialchars($data_srq['keterangan']) ?></div>
                    <textarea class="keterangan-textarea edit-mode" id="keteranganTextarea"><?= htmlspecialchars($data_srq['keterangan']) ?></textarea>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="footer">
            <div class="footer-info">
                Dokter Pemeriksa: <?= htmlspecialchars($data_srq['nama_dokter']) ?>
            </div>
        </div>
        
        <!-- TOMBOL TUTUP KHUSUS UNTUK POPUP -->
        <div class="popup-close-container">
            <button onclick="closePopup()" class="popup-close-btn">
                <i class="fas fa-times mr-1"></i> Tutup Pemeriksaan
            </button>
        </div>
    </div>
    
    <div class="notification" id="notification"></div>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        let originalKeterangan = '';
        
        function editKeterangan() {
            originalKeterangan = $('#keteranganText').text();
            $('#keteranganText').hide();
            $('.view-mode').hide();
            $('#keteranganTextarea').show();
            $('.edit-mode').show();
            $('#keteranganTextarea').focus();
        }
        
        function cancelEdit() {
            $('#keteranganTextarea').val(originalKeterangan);
            $('#keteranganTextarea').hide();
            $('.edit-mode').hide();
            $('#keteranganText').show();
            $('.view-mode').show();
        }
        
        function saveKeterangan() {
            const keterangan = $('#keteranganTextarea').val();
            const srqId = <?= $data_srq['id'] ?>;
            
            $.ajax({
                url: 'update_srq_keterangan.php',
                type: 'POST',
                data: {
                    srq_id: srqId,
                    keterangan: keterangan
                },
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        $('#keteranganText').text(keterangan);
                        $('#keteranganTextarea').hide();
                        $('.edit-mode').hide();
                        $('#keteranganText').show();
                        $('.view-mode').show();
                        showNotification('Keterangan berhasil diperbarui', 'success');
                    } else {
                        showNotification('Gagal memperbarui keterangan: ' + response.message, 'error');
                    }
                },
                error: function() {
                    showNotification('Terjadi kesalahan saat memperbarui keterangan', 'error');
                }
            });
        }
        
        function showNotification(message, type) {
            const notification = $('#notification');
            notification.text(message);
            notification.removeClass('success error').addClass(type);
            notification.fadeIn();
            
            setTimeout(function() {
                notification.fadeOut();
            }, 3000);
        }
        
        // Handle Enter key in textarea
        $('#keteranganTextarea').on('keydown', function(e) {
            if (e.ctrlKey && e.keyCode === 13) {
                e.preventDefault();
                saveKeterangan();
            }
        });
        
        // Fungsi untuk menutup popup (komunikasi dengan parent window)
        function closePopup() {
            if (window.parent && window.parent.closePopup) {
                window.parent.closePopup();
            } else {
                // Fallback jika diakses langsung
                window.close();
            }
        }
        
        // Deteksi jika diakses dalam iframe
        if (window !== window.top) {
            // Diakses dalam iframe, sembunyikan tombol close default
            $('.popup-close-container').show();
        } else {
            // Diakses langsung, sembunyikan tombol close popup
            $('.popup-close-container').hide();
        }
    </script>
</body>
</html><?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include '../conf/koneksi.php';

// Ambil parameter yang dibutuhkan
$registrasi_mcu_id = $_GET['registrasi_mcu_id'] ?? null;
$no_rkm_medis = $_GET['no_rkm_medis'] ?? null;

// Validasi parameter
if (empty($registrasi_mcu_id) || empty($no_rkm_medis)) {
    die('<div class="alert alert-danger">ID Registrasi MCU tidak valid</div>');
}

try {
    // Get registration and patient data
    $query_registrasi = $koneksi->query("
        SELECT r.*, p.*, 
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE r.id = '$registrasi_mcu_id'
        LIMIT 1
    ");
    
    if (!$query_registrasi) {
        throw new Exception("Error query registrasi");
    }
    
    if ($query_registrasi->num_rows === 0) {
        throw new Exception("Data registrasi tidak ditemukan");
    }
    
    $registrasi = $query_registrasi->fetch_assoc();
    $pasien = $registrasi;
    $no_rekam_medis = $registrasi['no_rkm_medis'] ?? 'N/A';
    $nama_pasien = $registrasi['nm_pasien'] ?? 'N/A';
    $jenis_kelamin = ($registrasi['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
    $umur = ($registrasi['umur'] ?? '0') . ' tahun';
    $perusahaan = !empty($registrasi['perusahaan']) ? $registrasi['perusahaan'] : '-';

    // Get SRQ-29 results for this registration
    $query_srq = $koneksi->query("
        SELECT s.*, d.nama as nama_dokter
        FROM srq29 s
        LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
        WHERE s.registrasi_mcu_id = '$registrasi_mcu_id'
        LIMIT 1
    ");

    if (!$query_srq) {
        throw new Exception("Error query SRQ-29");
    }

    if ($query_srq->num_rows === 0) {
        // Jika tidak ada hasil SRQ-29, tetap tampilkan data pasien dengan pesan
        $data_srq = [
            'id' => 0,
            'tanggal_screening' => date('Y-m-d'),
            'total_score' => 0,
            'interpretasi' => '',
            'keterangan' => '',
            'nama_dokter' => 'Dokter Pemeriksa'
        ];
        $has_srq_data = false;
        
        // Inisialisasi array jawaban kosong
        for ($i = 1; $i <= 29; $i++) {
            $data_srq["q{$i}"] = 'T';
        }
    } else {
        $data_srq = $query_srq->fetch_assoc();
        $has_srq_data = true;
    }

} catch (Exception $e) {
    exit('<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>');
}

// Daftar pertanyaan SRQ-29
$questions = [
    1 => "Apakah Anda sering merasa sakit kepala?",
    2 => "Apakah nafsu makan Anda buruk?",
    3 => "Apakah tidur Anda tidak nyenyak?",
    4 => "Apakah Anda mudah ketakutan?",
    5 => "Apakah tangan Anda gemetar?",
    6 => "Apakah Anda merasa gugup, tegang, atau cemas?",
    7 => "Apakah pencernaan Anda terganggu?",
    8 => "Apakah Anda sulit berpikir jernih?",
    9 => "Apakah Anda merasa tidak bahagia?",
    10 => "Apakah Anda lebih banyak menangis daripada biasanya?",
    11 => "Apakah Anda sulit menikmati kegiatan sehari-hari?",
    12 => "Apakah Anda sulit mengambil keputusan?",
    13 => "Apakah pekerjaan sehari-hari Anda terbengkalai?",
    14 => "Apakah Anda tidak mampu berperan dalam kehidupan?",
    15 => "Apakah Anda kehilangan minat terhadap berbagai hal?",
    16 => "Apakah Anda merasa tidak berharga?",
    17 => "Apakah Anda pernah berpikir untuk mengakhiri hidup?",
    18 => "Apakah Anda merasa lelah sepanjang waktu?",
    19 => "Apakah Anda merasa tidak nyaman pada perut?",
    20 => "Apakah Anda mudah lelah?",
    21 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain untuk meringankan perasaan tersebut?",
    22 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain lebih banyak dari biasanya?",
    23 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang penggunaan obat penenang, obat tidur, analgesik, atau obat lain tersebut?",
    24 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    25 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol (bir, anggur, minuman keras)?",
    26 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol lebih banyak dari biasanya?",
    27 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?",
    28 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    29 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?"
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hasil Screening SRQ-29 - <?= htmlspecialchars($nama_pasien) ?> (<?= htmlspecialchars($no_rekam_medis) ?>)</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* RESET STYLE */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', 'Helvetica Neue', Arial, sans-serif;
            font-size: 12pt;
            width: 100%;
            margin: 0;
            padding: 20px;
            line-height: 1.5;
            color: #333;
            background: #f5f5f5;
        }
        
        /* KONTAINER UTAMA */
        .container {
            width: 100%;
            max-width: 1000px;
            margin: 0 auto;
            padding: 0;
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        /* HEADER */
        .header {
            width: 100%;
            padding: 20px;
            background-color: #1e5799;
            color: white;
            text-align: center;
        }
        
        .header h1 {
            font-size: 20pt;
            margin-bottom: 5px;
            font-weight: 600;
        }
        
        .header h2 {
            font-size: 14pt;
            font-weight: 400;
            opacity: 0.9;
        }
        
        /* INFORMASI PASIEN */
        .patient-info {
            padding: 20px;
            background-color: #f8f9fa;
            border-bottom: 1px solid #e1e8ed;
        }
        
        .patient-info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }
        
        .patient-info-item {
            display: flex;
            margin-bottom: 5px;
        }
        
        .info-label {
            font-weight: 600;
            width: 40%;
            color: #555;
        }
        
        .info-value {
            width: 60%;
            font-weight: 500;
        }
        
        /* CONTENT */
        .content {
            padding: 20px;
        }
        
        /* SECTION TITLE */
        .section-title {
            margin-top: 20px;
            margin-bottom: 15px;
            font-size: 16pt;
            font-weight: 600;
            color: #1e5799;
            border-bottom: 2px solid #1e5799;
            padding-bottom: 5px;
        }
        
        /* SCORE SUMMARY */
        .score-summary {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .score-item {
            background-color: #f8f9fa;
            border-radius: 5px;
            padding: 15px;
            border-left: 3px solid #1e5799;
        }
        
        .score-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 5px;
            font-size: 12pt;
        }
        
        .score-value {
            font-size: 14pt;
            font-weight: 500;
        }
        
        .score-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-weight: bold;
            color: white;
            margin-left: 10px;
        }
        
        .score-low {
            background-color: #28a745;
        }
        
        .score-medium {
            background-color: #ffc107;
            color: #212529;
        }
        
        .score-high {
            background-color: #dc3545;
        }
        
        /* QUESTIONS GRID */
        .questions-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .question-row {
            display: flex;
            align-items: center;
            padding: 10px 15px;
            background-color: #f8f9fa;
            border-radius: 5px;
            border-left: 3px solid #1e5799;
        }
        
        .question-number {
            width: 30px;
            height: 30px;
            background-color: #1e5799;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 15px;
            flex-shrink: 0;
        }
        
        .question-text {
            flex: 1;
            font-weight: 500;
            color: #333;
        }
        
        .answer-indicator {
            margin-left: 15px;
            flex-shrink: 0;
        }
        
        .answer-yes {
            color: #dc3545;
            font-weight: bold;
        }
        
        .answer-no {
            color: #28a745;
            font-weight: bold;
        }
        
        /* KETERANGAN BOX */
        .keterangan-box {
            background-color: #f8f9fa;
            border: 1px solid #e1e8ed;
            border-left: 3px solid #1e5799;
            border-radius: 5px;
            padding: 15px;
            margin: 20px 0;
        }
        
        .keterangan-box .keterangan-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 10px;
            font-size: 14pt;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .keterangan-box .keterangan-text {
            font-size: 12pt;
            line-height: 1.6;
            white-space: pre-wrap;
        }
        
        .keterangan-textarea {
            width: 100%;
            min-height: 100px;
            padding: 10px;
            border: 1px solid #ced4da;
            border-radius: 4px;
            font-family: inherit;
            font-size: 12pt;
            line-height: 1.6;
            resize: vertical;
        }
        
        .edit-btn, .save-btn, .cancel-btn {
            padding: 5px 10px;
            font-size: 10pt;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            margin-left: 5px;
        }
        
        .edit-btn {
            background-color: #17a2b8;
            color: white;
        }
        
        .edit-btn:hover {
            background-color: #138496;
        }
        
        .save-btn {
            background-color: #28a745;
            color: white;
        }
        
        .save-btn:hover {
            background-color: #218838;
        }
        
        .cancel-btn {
            background-color: #6c757d;
            color: white;
        }
        
        .cancel-btn:hover {
            background-color: #5a6268;
        }
        
        .edit-mode {
            display: none;
        }
        
        .view-mode {
            display: block;
        }
        
        /* EMPTY MESSAGE */
        .empty-message {
            text-align: center;
            padding: 30px;
            color: #666;
        }
        
        .empty-message h3 {
            margin-bottom: 10px;
            color: #1e5799;
        }
        
        /* FOOTER */
        .footer {
            padding: 15px 20px;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .footer-info {
            font-size: 10pt;
            color: #666;
        }
        
        /* TOMBOL TUTUP KHUSUS UNTUK POPUP */
        .popup-close-container {
            padding: 15px 20px;
            text-align: center;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
        }
        
        .popup-close-btn {
            padding: 8px 16px;
            background-color: #6c757d;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12pt;
        }
        
        .popup-close-btn:hover {
            background-color: #5a6268;
        }
        
        /* NOTIFICATION */
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 15px 20px;
            border-radius: 5px;
            color: white;
            font-weight: 500;
            z-index: 1000;
            display: none;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .notification.success {
            background-color: #28a745;
        }
        
        .notification.error {
            background-color: #dc3545;
        }
        
        /* STYLE KHUSUS UNTUK TAMPILAN DI POPUP */
        body.popup-mode {
            padding: 10px;
            background: white;
        }
        
        .popup-mode .container {
            box-shadow: none;
            border-radius: 0;
        }
    </style>
</head>
<body class="popup-mode">
    <div class="container">
        <div class="header">
            <h1>HASIL SCREENING SRQ-29</h1>
            <h2>Self Reporting Questionnaire 29</h2>
        </div>
        
        <div class="patient-info">
            <div class="patient-info-grid">
                <div class="patient-info-item">
                    <div class="info-label">Nama</div>
                    <div class="info-value"><?= htmlspecialchars($nama_pasien) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">No. RM</div>
                    <div class="info-value"><?= htmlspecialchars($no_rekam_medis) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Umur/Jenis Kelamin</div>
                    <div class="info-value"><?= htmlspecialchars($umur) ?> / <?= htmlspecialchars($jenis_kelamin) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal MCU</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($registrasi['tanggal'])) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Instansi/Perusahaan</div>
                    <div class="info-value"><?= htmlspecialchars($perusahaan) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal Screening</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($data_srq['tanggal_screening'])) ?></div>
                </div>
            </div>
        </div>
        
        <div class="content">
            <?php if (!$has_srq_data): ?>
                <div class="empty-message">
                    <h3>Belum Ada Data Hasil Screening SRQ-29</h3>
                    <p>Data hasil screening SRQ-29 untuk pasien ini belum tersedia.</p>
                </div>
            <?php else: ?>
                <div class="section-title">RINGKASAN HASIL SCREENING</div>
                
                <div class="score-summary">
                    <div class="score-item">
                        <div class="score-label">Total Skor</div>
                        <div class="score-value">
                            <?= htmlspecialchars($data_srq['total_score']) ?>
                            <?php
                            $score = $data_srq['total_score'] ?? 0;
                            $interpretasi = $data_srq['interpretasi'] ?? '';
                            if (empty($interpretasi)) {
                                if ($score >= 6) {
                                    $interpretasi = 'Risiko Tinggi';
                                    $score_class = 'score-high';
                                } elseif ($score >= 3) {
                                    $interpretasi = 'Risiko Sedang';
                                    $score_class = 'score-medium';
                                } else {
                                    $interpretasi = 'Risiko Rendah';
                                    $score_class = 'score-low';
                                }
                            } else {
                                $score_class = ($interpretasi == 'Risiko Tinggi') ? 'score-high' : 
                                              (($interpretasi == 'Risiko Sedang') ? 'score-medium' : 'score-low');
                            }
                            ?>
                            <span class="score-badge <?= $score_class ?>"><?= htmlspecialchars($interpretasi) ?></span>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Jawaban "Ya"</div>
                        <div class="score-value">
                            <?php
                            $yes_count = 0;
                            for ($i = 1; $i <= 29; $i++) {
                                if (($data_srq["q{$i}"] ?? 'T') == 'Y') {
                                    $yes_count++;
                                }
                            }
                            echo $yes_count . ' dari 29 pertanyaan';
                            ?>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Dokter Pemeriksa</div>
                        <div class="score-value"><?= htmlspecialchars($data_srq['nama_dokter']) ?></div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Interpretasi Skor</div>
                        <div class="score-value">
                            <small>
                                0-2: Risiko Rendah<br>
                                3-5: Risiko Sedang<br>
                                6+: Risiko Tinggi
                            </small>
                        </div>
                    </div>
                </div>
                
                <div class="section-title">DAFTAR PERTANYAAN DAN JAWABAN</div>
                
                <div class="questions-grid">
                    <?php for ($i = 1; $i <= 29; $i++): 
                        $answer = $data_srq["q{$i}"] ?? 'T';
                        $is_yes = $answer === 'Y';
                        $question_text = $questions[$i] ?? "Pertanyaan $i";
                    ?>
                    <div class="question-row">
                        <div class="question-number"><?= $i ?></div>
                        <div class="question-text"><?= htmlspecialchars($question_text) ?></div>
                        <div class="answer-indicator">
                            <?php if ($is_yes): ?>
                                <span class="answer-yes"><i class="fas fa-check-circle"></i> Ya</span>
                            <?php else: ?>
                                <span class="answer-no"><i class="fas fa-times-circle"></i> Tidak</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endfor; ?>
                </div>
                
                <div class="keterangan-box">
                    <div class="keterangan-label">
                        KETERANGAN / KESIMPULAN
                        <div class="view-mode">
                            <button class="edit-btn" onclick="editKeterangan()">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                        </div>
                        <div class="edit-mode">
                            <button class="save-btn" onclick="saveKeterangan()">
                                <i class="fas fa-save"></i> Simpan
                            </button>
                            <button class="cancel-btn" onclick="cancelEdit()">
                                <i class="fas fa-times"></i> Batal
                            </button>
                        </div>
                    </div>
                    <div class="keterangan-text view-mode" id="keteranganText"><?= htmlspecialchars($data_srq['keterangan']) ?></div>
                    <textarea class="keterangan-textarea edit-mode" id="keteranganTextarea"><?= htmlspecialchars($data_srq['keterangan']) ?></textarea>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="footer">
            <div class="footer-info">
                Dokter Pemeriksa: <?= htmlspecialchars($data_srq['nama_dokter']) ?>
            </div>
        </div>
        
        <!-- TOMBOL TUTUP KHUSUS UNTUK POPUP -->
        <div class="popup-close-container">
            <button onclick="closePopup()" class="popup-close-btn">
                <i class="fas fa-times mr-1"></i> Tutup Pemeriksaan
            </button>
        </div>
    </div>
    
    <div class="notification" id="notification"></div>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        let originalKeterangan = '';
        
        function editKeterangan() {
            originalKeterangan = $('#keteranganText').text();
            $('#keteranganText').hide();
            $('.view-mode').hide();
            $('#keteranganTextarea').show();
            $('.edit-mode').show();
            $('#keteranganTextarea').focus();
        }
        
        function cancelEdit() {
            $('#keteranganTextarea').val(originalKeterangan);
            $('#keteranganTextarea').hide();
            $('.edit-mode').hide();
            $('#keteranganText').show();
            $('.view-mode').show();
        }
        
        function saveKeterangan() {
            const keterangan = $('#keteranganTextarea').val();
            const srqId = <?= $data_srq['id'] ?>;
            
            $.ajax({
                url: 'update_srq_keterangan.php',
                type: 'POST',
                data: {
                    srq_id: srqId,
                    keterangan: keterangan
                },
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        $('#keteranganText').text(keterangan);
                        $('#keteranganTextarea').hide();
                        $('.edit-mode').hide();
                        $('#keteranganText').show();
                        $('.view-mode').show();
                        showNotification('Keterangan berhasil diperbarui', 'success');
                    } else {
                        showNotification('Gagal memperbarui keterangan: ' + response.message, 'error');
                    }
                },
                error: function() {
                    showNotification('Terjadi kesalahan saat memperbarui keterangan', 'error');
                }
            });
        }
        
        function showNotification(message, type) {
            const notification = $('#notification');
            notification.text(message);
            notification.removeClass('success error').addClass(type);
            notification.fadeIn();
            
            setTimeout(function() {
                notification.fadeOut();
            }, 3000);
        }
        
        // Handle Enter key in textarea
        $('#keteranganTextarea').on('keydown', function(e) {
            if (e.ctrlKey && e.keyCode === 13) {
                e.preventDefault();
                saveKeterangan();
            }
        });
        
        // Fungsi untuk menutup popup (komunikasi dengan parent window)
        function closePopup() {
            if (window.parent && window.parent.closePopup) {
                window.parent.closePopup();
            } else {
                // Fallback jika diakses langsung
                window.close();
            }
        }
        
        // Deteksi jika diakses dalam iframe
        if (window !== window.top) {
            // Diakses dalam iframe, sembunyikan tombol close default
            $('.popup-close-container').show();
        } else {
            // Diakses langsung, sembunyikan tombol close popup
            $('.popup-close-container').hide();
        }
    </script>
</body>
</html><?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include '../conf/koneksi.php';

// Ambil parameter yang dibutuhkan
$registrasi_mcu_id = $_GET['registrasi_mcu_id'] ?? null;
$no_rkm_medis = $_GET['no_rkm_medis'] ?? null;

// Validasi parameter
if (empty($registrasi_mcu_id) || empty($no_rkm_medis)) {
    die('<div class="alert alert-danger">ID Registrasi MCU tidak valid</div>');
}

try {
    // Get registration and patient data
    $query_registrasi = $koneksi->query("
        SELECT r.*, p.*, 
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE r.id = '$registrasi_mcu_id'
        LIMIT 1
    ");
    
    if (!$query_registrasi) {
        throw new Exception("Error query registrasi");
    }
    
    if ($query_registrasi->num_rows === 0) {
        throw new Exception("Data registrasi tidak ditemukan");
    }
    
    $registrasi = $query_registrasi->fetch_assoc();
    $pasien = $registrasi;
    $no_rekam_medis = $registrasi['no_rkm_medis'] ?? 'N/A';
    $nama_pasien = $registrasi['nm_pasien'] ?? 'N/A';
    $jenis_kelamin = ($registrasi['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
    $umur = ($registrasi['umur'] ?? '0') . ' tahun';
    $perusahaan = !empty($registrasi['perusahaan']) ? $registrasi['perusahaan'] : '-';

    // Get SRQ-29 results for this registration
    $query_srq = $koneksi->query("
        SELECT s.*, d.nama as nama_dokter
        FROM srq29 s
        LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
        WHERE s.registrasi_mcu_id = '$registrasi_mcu_id'
        LIMIT 1
    ");

    if (!$query_srq) {
        throw new Exception("Error query SRQ-29");
    }

    if ($query_srq->num_rows === 0) {
        // Jika tidak ada hasil SRQ-29, tetap tampilkan data pasien dengan pesan
        $data_srq = [
            'id' => 0,
            'tanggal_screening' => date('Y-m-d'),
            'total_score' => 0,
            'interpretasi' => '',
            'keterangan' => '',
            'nama_dokter' => 'Dokter Pemeriksa'
        ];
        $has_srq_data = false;
        
        // Inisialisasi array jawaban kosong
        for ($i = 1; $i <= 29; $i++) {
            $data_srq["q{$i}"] = 'T';
        }
    } else {
        $data_srq = $query_srq->fetch_assoc();
        $has_srq_data = true;
    }

} catch (Exception $e) {
    exit('<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>');
}

// Daftar pertanyaan SRQ-29
$questions = [
    1 => "Apakah Anda sering merasa sakit kepala?",
    2 => "Apakah nafsu makan Anda buruk?",
    3 => "Apakah tidur Anda tidak nyenyak?",
    4 => "Apakah Anda mudah ketakutan?",
    5 => "Apakah tangan Anda gemetar?",
    6 => "Apakah Anda merasa gugup, tegang, atau cemas?",
    7 => "Apakah pencernaan Anda terganggu?",
    8 => "Apakah Anda sulit berpikir jernih?",
    9 => "Apakah Anda merasa tidak bahagia?",
    10 => "Apakah Anda lebih banyak menangis daripada biasanya?",
    11 => "Apakah Anda sulit menikmati kegiatan sehari-hari?",
    12 => "Apakah Anda sulit mengambil keputusan?",
    13 => "Apakah pekerjaan sehari-hari Anda terbengkalai?",
    14 => "Apakah Anda tidak mampu berperan dalam kehidupan?",
    15 => "Apakah Anda kehilangan minat terhadap berbagai hal?",
    16 => "Apakah Anda merasa tidak berharga?",
    17 => "Apakah Anda pernah berpikir untuk mengakhiri hidup?",
    18 => "Apakah Anda merasa lelah sepanjang waktu?",
    19 => "Apakah Anda merasa tidak nyaman pada perut?",
    20 => "Apakah Anda mudah lelah?",
    21 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain untuk meringankan perasaan tersebut?",
    22 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain lebih banyak dari biasanya?",
    23 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang penggunaan obat penenang, obat tidur, analgesik, atau obat lain tersebut?",
    24 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    25 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol (bir, anggur, minuman keras)?",
    26 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol lebih banyak dari biasanya?",
    27 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?",
    28 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    29 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?"
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hasil Screening SRQ-29 - <?= htmlspecialchars($nama_pasien) ?> (<?= htmlspecialchars($no_rekam_medis) ?>)</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* RESET STYLE */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', 'Helvetica Neue', Arial, sans-serif;
            font-size: 12pt;
            width: 100%;
            margin: 0;
            padding: 20px;
            line-height: 1.5;
            color: #333;
            background: #f5f5f5;
        }
        
        /* KONTAINER UTAMA */
        .container {
            width: 100%;
            max-width: 1000px;
            margin: 0 auto;
            padding: 0;
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        /* HEADER */
        .header {
            width: 100%;
            padding: 20px;
            background-color: #1e5799;
            color: white;
            text-align: center;
        }
        
        .header h1 {
            font-size: 20pt;
            margin-bottom: 5px;
            font-weight: 600;
        }
        
        .header h2 {
            font-size: 14pt;
            font-weight: 400;
            opacity: 0.9;
        }
        
        /* INFORMASI PASIEN */
        .patient-info {
            padding: 20px;
            background-color: #f8f9fa;
            border-bottom: 1px solid #e1e8ed;
        }
        
        .patient-info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }
        
        .patient-info-item {
            display: flex;
            margin-bottom: 5px;
        }
        
        .info-label {
            font-weight: 600;
            width: 40%;
            color: #555;
        }
        
        .info-value {
            width: 60%;
            font-weight: 500;
        }
        
        /* CONTENT */
        .content {
            padding: 20px;
        }
        
        /* SECTION TITLE */
        .section-title {
            margin-top: 20px;
            margin-bottom: 15px;
            font-size: 16pt;
            font-weight: 600;
            color: #1e5799;
            border-bottom: 2px solid #1e5799;
            padding-bottom: 5px;
        }
        
        /* SCORE SUMMARY */
        .score-summary {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .score-item {
            background-color: #f8f9fa;
            border-radius: 5px;
            padding: 15px;
            border-left: 3px solid #1e5799;
        }
        
        .score-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 5px;
            font-size: 12pt;
        }
        
        .score-value {
            font-size: 14pt;
            font-weight: 500;
        }
        
        .score-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-weight: bold;
            color: white;
            margin-left: 10px;
        }
        
        .score-low {
            background-color: #28a745;
        }
        
        .score-medium {
            background-color: #ffc107;
            color: #212529;
        }
        
        .score-high {
            background-color: #dc3545;
        }
        
        /* QUESTIONS GRID */
        .questions-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .question-row {
            display: flex;
            align-items: center;
            padding: 10px 15px;
            background-color: #f8f9fa;
            border-radius: 5px;
            border-left: 3px solid #1e5799;
        }
        
        .question-number {
            width: 30px;
            height: 30px;
            background-color: #1e5799;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 15px;
            flex-shrink: 0;
        }
        
        .question-text {
            flex: 1;
            font-weight: 500;
            color: #333;
        }
        
        .answer-indicator {
            margin-left: 15px;
            flex-shrink: 0;
        }
        
        .answer-yes {
            color: #dc3545;
            font-weight: bold;
        }
        
        .answer-no {
            color: #28a745;
            font-weight: bold;
        }
        
        /* KETERANGAN BOX */
        .keterangan-box {
            background-color: #f8f9fa;
            border: 1px solid #e1e8ed;
            border-left: 3px solid #1e5799;
            border-radius: 5px;
            padding: 15px;
            margin: 20px 0;
        }
        
        .keterangan-box .keterangan-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 10px;
            font-size: 14pt;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .keterangan-box .keterangan-text {
            font-size: 12pt;
            line-height: 1.6;
            white-space: pre-wrap;
        }
        
        .keterangan-textarea {
            width: 100%;
            min-height: 100px;
            padding: 10px;
            border: 1px solid #ced4da;
            border-radius: 4px;
            font-family: inherit;
            font-size: 12pt;
            line-height: 1.6;
            resize: vertical;
        }
        
        .edit-btn, .save-btn, .cancel-btn {
            padding: 5px 10px;
            font-size: 10pt;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            margin-left: 5px;
        }
        
        .edit-btn {
            background-color: #17a2b8;
            color: white;
        }
        
        .edit-btn:hover {
            background-color: #138496;
        }
        
        .save-btn {
            background-color: #28a745;
            color: white;
        }
        
        .save-btn:hover {
            background-color: #218838;
        }
        
        .cancel-btn {
            background-color: #6c757d;
            color: white;
        }
        
        .cancel-btn:hover {
            background-color: #5a6268;
        }
        
        .edit-mode {
            display: none;
        }
        
        .view-mode {
            display: block;
        }
        
        /* EMPTY MESSAGE */
        .empty-message {
            text-align: center;
            padding: 30px;
            color: #666;
        }
        
        .empty-message h3 {
            margin-bottom: 10px;
            color: #1e5799;
        }
        
        /* FOOTER */
        .footer {
            padding: 15px 20px;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .footer-info {
            font-size: 10pt;
            color: #666;
        }
        
        /* TOMBOL TUTUP KHUSUS UNTUK POPUP */
        .popup-close-container {
            padding: 15px 20px;
            text-align: center;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
        }
        
        .popup-close-btn {
            padding: 8px 16px;
            background-color: #6c757d;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12pt;
        }
        
        .popup-close-btn:hover {
            background-color: #5a6268;
        }
        
        /* NOTIFICATION */
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 15px 20px;
            border-radius: 5px;
            color: white;
            font-weight: 500;
            z-index: 1000;
            display: none;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .notification.success {
            background-color: #28a745;
        }
        
        .notification.error {
            background-color: #dc3545;
        }
        
        /* STYLE KHUSUS UNTUK TAMPILAN DI POPUP */
        body.popup-mode {
            padding: 10px;
            background: white;
        }
        
        .popup-mode .container {
            box-shadow: none;
            border-radius: 0;
        }
    </style>
</head>
<body class="popup-mode">
    <div class="container">
        <div class="header">
            <h1>HASIL SCREENING SRQ-29</h1>
            <h2>Self Reporting Questionnaire 29</h2>
        </div>
        
        <div class="patient-info">
            <div class="patient-info-grid">
                <div class="patient-info-item">
                    <div class="info-label">Nama</div>
                    <div class="info-value"><?= htmlspecialchars($nama_pasien) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">No. RM</div>
                    <div class="info-value"><?= htmlspecialchars($no_rekam_medis) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Umur/Jenis Kelamin</div>
                    <div class="info-value"><?= htmlspecialchars($umur) ?> / <?= htmlspecialchars($jenis_kelamin) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal MCU</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($registrasi['tanggal'])) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Instansi/Perusahaan</div>
                    <div class="info-value"><?= htmlspecialchars($perusahaan) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal Screening</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($data_srq['tanggal_screening'])) ?></div>
                </div>
            </div>
        </div>
        
        <div class="content">
            <?php if (!$has_srq_data): ?>
                <div class="empty-message">
                    <h3>Belum Ada Data Hasil Screening SRQ-29</h3>
                    <p>Data hasil screening SRQ-29 untuk pasien ini belum tersedia.</p>
                </div>
            <?php else: ?>
                <div class="section-title">RINGKASAN HASIL SCREENING</div>
                
                <div class="score-summary">
                    <div class="score-item">
                        <div class="score-label">Total Skor</div>
                        <div class="score-value">
                            <?= htmlspecialchars($data_srq['total_score']) ?>
                            <?php
                            $score = $data_srq['total_score'] ?? 0;
                            $interpretasi = $data_srq['interpretasi'] ?? '';
                            if (empty($interpretasi)) {
                                if ($score >= 6) {
                                    $interpretasi = 'Risiko Tinggi';
                                    $score_class = 'score-high';
                                } elseif ($score >= 3) {
                                    $interpretasi = 'Risiko Sedang';
                                    $score_class = 'score-medium';
                                } else {
                                    $interpretasi = 'Risiko Rendah';
                                    $score_class = 'score-low';
                                }
                            } else {
                                $score_class = ($interpretasi == 'Risiko Tinggi') ? 'score-high' : 
                                              (($interpretasi == 'Risiko Sedang') ? 'score-medium' : 'score-low');
                            }
                            ?>
                            <span class="score-badge <?= $score_class ?>"><?= htmlspecialchars($interpretasi) ?></span>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Jawaban "Ya"</div>
                        <div class="score-value">
                            <?php
                            $yes_count = 0;
                            for ($i = 1; $i <= 29; $i++) {
                                if (($data_srq["q{$i}"] ?? 'T') == 'Y') {
                                    $yes_count++;
                                }
                            }
                            echo $yes_count . ' dari 29 pertanyaan';
                            ?>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Dokter Pemeriksa</div>
                        <div class="score-value"><?= htmlspecialchars($data_srq['nama_dokter']) ?></div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Interpretasi Skor</div>
                        <div class="score-value">
                            <small>
                                0-2: Risiko Rendah<br>
                                3-5: Risiko Sedang<br>
                                6+: Risiko Tinggi
                            </small>
                        </div>
                    </div>
                </div>
                
                <div class="section-title">DAFTAR PERTANYAAN DAN JAWABAN</div>
                
                <div class="questions-grid">
                    <?php for ($i = 1; $i <= 29; $i++): 
                        $answer = $data_srq["q{$i}"] ?? 'T';
                        $is_yes = $answer === 'Y';
                        $question_text = $questions[$i] ?? "Pertanyaan $i";
                    ?>
                    <div class="question-row">
                        <div class="question-number"><?= $i ?></div>
                        <div class="question-text"><?= htmlspecialchars($question_text) ?></div>
                        <div class="answer-indicator">
                            <?php if ($is_yes): ?>
                                <span class="answer-yes"><i class="fas fa-check-circle"></i> Ya</span>
                            <?php else: ?>
                                <span class="answer-no"><i class="fas fa-times-circle"></i> Tidak</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endfor; ?>
                </div>
                
                <div class="keterangan-box">
                    <div class="keterangan-label">
                        KETERANGAN / KESIMPULAN
                        <div class="view-mode">
                            <button class="edit-btn" onclick="editKeterangan()">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                        </div>
                        <div class="edit-mode">
                            <button class="save-btn" onclick="saveKeterangan()">
                                <i class="fas fa-save"></i> Simpan
                            </button>
                            <button class="cancel-btn" onclick="cancelEdit()">
                                <i class="fas fa-times"></i> Batal
                            </button>
                        </div>
                    </div>
                    <div class="keterangan-text view-mode" id="keteranganText"><?= htmlspecialchars($data_srq['keterangan']) ?></div>
                    <textarea class="keterangan-textarea edit-mode" id="keteranganTextarea"><?= htmlspecialchars($data_srq['keterangan']) ?></textarea>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="footer">
            <div class="footer-info">
                Dokter Pemeriksa: <?= htmlspecialchars($data_srq['nama_dokter']) ?>
            </div>
        </div>
        
        <!-- TOMBOL TUTUP KHUSUS UNTUK POPUP -->
        <div class="popup-close-container">
            <button onclick="closePopup()" class="popup-close-btn">
                <i class="fas fa-times mr-1"></i> Tutup Pemeriksaan
            </button>
        </div>
    </div>
    
    <div class="notification" id="notification"></div>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        let originalKeterangan = '';
        
        function editKeterangan() {
            originalKeterangan = $('#keteranganText').text();
            $('#keteranganText').hide();
            $('.view-mode').hide();
            $('#keteranganTextarea').show();
            $('.edit-mode').show();
            $('#keteranganTextarea').focus();
        }
        
        function cancelEdit() {
            $('#keteranganTextarea').val(originalKeterangan);
            $('#keteranganTextarea').hide();
            $('.edit-mode').hide();
            $('#keteranganText').show();
            $('.view-mode').show();
        }
        
        function saveKeterangan() {
            const keterangan = $('#keteranganTextarea').val();
            const srqId = <?= $data_srq['id'] ?>;
            
            $.ajax({
                url: 'update_srq_keterangan.php',
                type: 'POST',
                data: {
                    srq_id: srqId,
                    keterangan: keterangan
                },
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        $('#keteranganText').text(keterangan);
                        $('#keteranganTextarea').hide();
                        $('.edit-mode').hide();
                        $('#keteranganText').show();
                        $('.view-mode').show();
                        showNotification('Keterangan berhasil diperbarui', 'success');
                    } else {
                        showNotification('Gagal memperbarui keterangan: ' + response.message, 'error');
                    }
                },
                error: function() {
                    showNotification('Terjadi kesalahan saat memperbarui keterangan', 'error');
                }
            });
        }
        
        function showNotification(message, type) {
            const notification = $('#notification');
            notification.text(message);
            notification.removeClass('success error').addClass(type);
            notification.fadeIn();
            
            setTimeout(function() {
                notification.fadeOut();
            }, 3000);
        }
        
        // Handle Enter key in textarea
        $('#keteranganTextarea').on('keydown', function(e) {
            if (e.ctrlKey && e.keyCode === 13) {
                e.preventDefault();
                saveKeterangan();
            }
        });
        
        // Fungsi untuk menutup popup (komunikasi dengan parent window)
        function closePopup() {
            if (window.parent && window.parent.closePopup) {
                window.parent.closePopup();
            } else {
                // Fallback jika diakses langsung
                window.close();
            }
        }
        
        // Deteksi jika diakses dalam iframe
        if (window !== window.top) {
            // Diakses dalam iframe, sembunyikan tombol close default
            $('.popup-close-container').show();
        } else {
            // Diakses langsung, sembunyikan tombol close popup
            $('.popup-close-container').hide();
        }
    </script>
</body>
</html><?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include '../conf/koneksi.php';

// Ambil parameter yang dibutuhkan
$registrasi_mcu_id = $_GET['registrasi_mcu_id'] ?? null;
$no_rkm_medis = $_GET['no_rkm_medis'] ?? null;

// Validasi parameter
if (empty($registrasi_mcu_id) || empty($no_rkm_medis)) {
    die('<div class="alert alert-danger">ID Registrasi MCU tidak valid</div>');
}

try {
    // Get registration and patient data
    $query_registrasi = $koneksi->query("
        SELECT r.*, p.*, 
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE r.id = '$registrasi_mcu_id'
        LIMIT 1
    ");
    
    if (!$query_registrasi) {
        throw new Exception("Error query registrasi");
    }
    
    if ($query_registrasi->num_rows === 0) {
        throw new Exception("Data registrasi tidak ditemukan");
    }
    
    $registrasi = $query_registrasi->fetch_assoc();
    $pasien = $registrasi;
    $no_rekam_medis = $registrasi['no_rkm_medis'] ?? 'N/A';
    $nama_pasien = $registrasi['nm_pasien'] ?? 'N/A';
    $jenis_kelamin = ($registrasi['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
    $umur = ($registrasi['umur'] ?? '0') . ' tahun';
    $perusahaan = !empty($registrasi['perusahaan']) ? $registrasi['perusahaan'] : '-';

    // Get SRQ-29 results for this registration
    $query_srq = $koneksi->query("
        SELECT s.*, d.nama as nama_dokter
        FROM srq29 s
        LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
        WHERE s.registrasi_mcu_id = '$registrasi_mcu_id'
        LIMIT 1
    ");

    if (!$query_srq) {
        throw new Exception("Error query SRQ-29");
    }

    if ($query_srq->num_rows === 0) {
        // Jika tidak ada hasil SRQ-29, tetap tampilkan data pasien dengan pesan
        $data_srq = [
            'id' => 0,
            'tanggal_screening' => date('Y-m-d'),
            'total_score' => 0,
            'interpretasi' => '',
            'keterangan' => '',
            'nama_dokter' => 'Dokter Pemeriksa'
        ];
        $has_srq_data = false;
        
        // Inisialisasi array jawaban kosong
        for ($i = 1; $i <= 29; $i++) {
            $data_srq["q{$i}"] = 'T';
        }
    } else {
        $data_srq = $query_srq->fetch_assoc();
        $has_srq_data = true;
    }

} catch (Exception $e) {
    exit('<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>');
}

// Daftar pertanyaan SRQ-29
$questions = [
    1 => "Apakah Anda sering merasa sakit kepala?",
    2 => "Apakah nafsu makan Anda buruk?",
    3 => "Apakah tidur Anda tidak nyenyak?",
    4 => "Apakah Anda mudah ketakutan?",
    5 => "Apakah tangan Anda gemetar?",
    6 => "Apakah Anda merasa gugup, tegang, atau cemas?",
    7 => "Apakah pencernaan Anda terganggu?",
    8 => "Apakah Anda sulit berpikir jernih?",
    9 => "Apakah Anda merasa tidak bahagia?",
    10 => "Apakah Anda lebih banyak menangis daripada biasanya?",
    11 => "Apakah Anda sulit menikmati kegiatan sehari-hari?",
    12 => "Apakah Anda sulit mengambil keputusan?",
    13 => "Apakah pekerjaan sehari-hari Anda terbengkalai?",
    14 => "Apakah Anda tidak mampu berperan dalam kehidupan?",
    15 => "Apakah Anda kehilangan minat terhadap berbagai hal?",
    16 => "Apakah Anda merasa tidak berharga?",
    17 => "Apakah Anda pernah berpikir untuk mengakhiri hidup?",
    18 => "Apakah Anda merasa lelah sepanjang waktu?",
    19 => "Apakah Anda merasa tidak nyaman pada perut?",
    20 => "Apakah Anda mudah lelah?",
    21 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain untuk meringankan perasaan tersebut?",
    22 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain lebih banyak dari biasanya?",
    23 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang penggunaan obat penenang, obat tidur, analgesik, atau obat lain tersebut?",
    24 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    25 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol (bir, anggur, minuman keras)?",
    26 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol lebih banyak dari biasanya?",
    27 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?",
    28 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    29 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?"
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hasil Screening SRQ-29 - <?= htmlspecialchars($nama_pasien) ?> (<?= htmlspecialchars($no_rekam_medis) ?>)</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* RESET STYLE */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', 'Helvetica Neue', Arial, sans-serif;
            font-size: 12pt;
            width: 100%;
            margin: 0;
            padding: 20px;
            line-height: 1.5;
            color: #333;
            background: #f5f5f5;
        }
        
        /* KONTAINER UTAMA */
        .container {
            width: 100%;
            max-width: 1000px;
            margin: 0 auto;
            padding: 0;
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        /* HEADER */
        .header {
            width: 100%;
            padding: 20px;
            background-color: #1e5799;
            color: white;
            text-align: center;
        }
        
        .header h1 {
            font-size: 20pt;
            margin-bottom: 5px;
            font-weight: 600;
        }
        
        .header h2 {
            font-size: 14pt;
            font-weight: 400;
            opacity: 0.9;
        }
        
        /* INFORMASI PASIEN */
        .patient-info {
            padding: 20px;
            background-color: #f8f9fa;
            border-bottom: 1px solid #e1e8ed;
        }
        
        .patient-info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }
        
        .patient-info-item {
            display: flex;
            margin-bottom: 5px;
        }
        
        .info-label {
            font-weight: 600;
            width: 40%;
            color: #555;
        }
        
        .info-value {
            width: 60%;
            font-weight: 500;
        }
        
        /* CONTENT */
        .content {
            padding: 20px;
        }
        
        /* SECTION TITLE */
        .section-title {
            margin-top: 20px;
            margin-bottom: 15px;
            font-size: 16pt;
            font-weight: 600;
            color: #1e5799;
            border-bottom: 2px solid #1e5799;
            padding-bottom: 5px;
        }
        
        /* SCORE SUMMARY */
        .score-summary {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .score-item {
            background-color: #f8f9fa;
            border-radius: 5px;
            padding: 15px;
            border-left: 3px solid #1e5799;
        }
        
        .score-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 5px;
            font-size: 12pt;
        }
        
        .score-value {
            font-size: 14pt;
            font-weight: 500;
        }
        
        .score-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-weight: bold;
            color: white;
            margin-left: 10px;
        }
        
        .score-low {
            background-color: #28a745;
        }
        
        .score-medium {
            background-color: #ffc107;
            color: #212529;
        }
        
        .score-high {
            background-color: #dc3545;
        }
        
        /* QUESTIONS GRID */
        .questions-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .question-row {
            display: flex;
            align-items: center;
            padding: 10px 15px;
            background-color: #f8f9fa;
            border-radius: 5px;
            border-left: 3px solid #1e5799;
        }
        
        .question-number {
            width: 30px;
            height: 30px;
            background-color: #1e5799;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 15px;
            flex-shrink: 0;
        }
        
        .question-text {
            flex: 1;
            font-weight: 500;
            color: #333;
        }
        
        .answer-indicator {
            margin-left: 15px;
            flex-shrink: 0;
        }
        
        .answer-yes {
            color: #dc3545;
            font-weight: bold;
        }
        
        .answer-no {
            color: #28a745;
            font-weight: bold;
        }
        
        /* KETERANGAN BOX */
        .keterangan-box {
            background-color: #f8f9fa;
            border: 1px solid #e1e8ed;
            border-left: 3px solid #1e5799;
            border-radius: 5px;
            padding: 15px;
            margin: 20px 0;
        }
        
        .keterangan-box .keterangan-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 10px;
            font-size: 14pt;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .keterangan-box .keterangan-text {
            font-size: 12pt;
            line-height: 1.6;
            white-space: pre-wrap;
        }
        
        .keterangan-textarea {
            width: 100%;
            min-height: 100px;
            padding: 10px;
            border: 1px solid #ced4da;
            border-radius: 4px;
            font-family: inherit;
            font-size: 12pt;
            line-height: 1.6;
            resize: vertical;
        }
        
        .edit-btn, .save-btn, .cancel-btn {
            padding: 5px 10px;
            font-size: 10pt;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            margin-left: 5px;
        }
        
        .edit-btn {
            background-color: #17a2b8;
            color: white;
        }
        
        .edit-btn:hover {
            background-color: #138496;
        }
        
        .save-btn {
            background-color: #28a745;
            color: white;
        }
        
        .save-btn:hover {
            background-color: #218838;
        }
        
        .cancel-btn {
            background-color: #6c757d;
            color: white;
        }
        
        .cancel-btn:hover {
            background-color: #5a6268;
        }
        
        .edit-mode {
            display: none;
        }
        
        .view-mode {
            display: block;
        }
        
        /* EMPTY MESSAGE */
        .empty-message {
            text-align: center;
            padding: 30px;
            color: #666;
        }
        
        .empty-message h3 {
            margin-bottom: 10px;
            color: #1e5799;
        }
        
        /* FOOTER */
        .footer {
            padding: 15px 20px;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .footer-info {
            font-size: 10pt;
            color: #666;
        }
        
        /* TOMBOL TUTUP KHUSUS UNTUK POPUP */
        .popup-close-container {
            padding: 15px 20px;
            text-align: center;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
        }
        
        .popup-close-btn {
            padding: 8px 16px;
            background-color: #6c757d;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12pt;
        }
        
        .popup-close-btn:hover {
            background-color: #5a6268;
        }
        
        /* NOTIFICATION */
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 15px 20px;
            border-radius: 5px;
            color: white;
            font-weight: 500;
            z-index: 1000;
            display: none;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .notification.success {
            background-color: #28a745;
        }
        
        .notification.error {
            background-color: #dc3545;
        }
        
        /* STYLE KHUSUS UNTUK TAMPILAN DI POPUP */
        body.popup-mode {
            padding: 10px;
            background: white;
        }
        
        .popup-mode .container {
            box-shadow: none;
            border-radius: 0;
        }
    </style>
</head>
<body class="popup-mode">
    <div class="container">
        <div class="header">
            <h1>HASIL SCREENING SRQ-29</h1>
            <h2>Self Reporting Questionnaire 29</h2>
        </div>
        
        <div class="patient-info">
            <div class="patient-info-grid">
                <div class="patient-info-item">
                    <div class="info-label">Nama</div>
                    <div class="info-value"><?= htmlspecialchars($nama_pasien) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">No. RM</div>
                    <div class="info-value"><?= htmlspecialchars($no_rekam_medis) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Umur/Jenis Kelamin</div>
                    <div class="info-value"><?= htmlspecialchars($umur) ?> / <?= htmlspecialchars($jenis_kelamin) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal MCU</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($registrasi['tanggal'])) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Instansi/Perusahaan</div>
                    <div class="info-value"><?= htmlspecialchars($perusahaan) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal Screening</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($data_srq['tanggal_screening'])) ?></div>
                </div>
            </div>
        </div>
        
        <div class="content">
            <?php if (!$has_srq_data): ?>
                <div class="empty-message">
                    <h3>Belum Ada Data Hasil Screening SRQ-29</h3>
                    <p>Data hasil screening SRQ-29 untuk pasien ini belum tersedia.</p>
                </div>
            <?php else: ?>
                <div class="section-title">RINGKASAN HASIL SCREENING</div>
                
                <div class="score-summary">
                    <div class="score-item">
                        <div class="score-label">Total Skor</div>
                        <div class="score-value">
                            <?= htmlspecialchars($data_srq['total_score']) ?>
                            <?php
                            $score = $data_srq['total_score'] ?? 0;
                            $interpretasi = $data_srq['interpretasi'] ?? '';
                            if (empty($interpretasi)) {
                                if ($score >= 6) {
                                    $interpretasi = 'Risiko Tinggi';
                                    $score_class = 'score-high';
                                } elseif ($score >= 3) {
                                    $interpretasi = 'Risiko Sedang';
                                    $score_class = 'score-medium';
                                } else {
                                    $interpretasi = 'Risiko Rendah';
                                    $score_class = 'score-low';
                                }
                            } else {
                                $score_class = ($interpretasi == 'Risiko Tinggi') ? 'score-high' : 
                                              (($interpretasi == 'Risiko Sedang') ? 'score-medium' : 'score-low');
                            }
                            ?>
                            <span class="score-badge <?= $score_class ?>"><?= htmlspecialchars($interpretasi) ?></span>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Jawaban "Ya"</div>
                        <div class="score-value">
                            <?php
                            $yes_count = 0;
                            for ($i = 1; $i <= 29; $i++) {
                                if (($data_srq["q{$i}"] ?? 'T') == 'Y') {
                                    $yes_count++;
                                }
                            }
                            echo $yes_count . ' dari 29 pertanyaan';
                            ?>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Dokter Pemeriksa</div>
                        <div class="score-value"><?= htmlspecialchars($data_srq['nama_dokter']) ?></div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Interpretasi Skor</div>
                        <div class="score-value">
                            <small>
                                0-2: Risiko Rendah<br>
                                3-5: Risiko Sedang<br>
                                6+: Risiko Tinggi
                            </small>
                        </div>
                    </div>
                </div>
                
                <div class="section-title">DAFTAR PERTANYAAN DAN JAWABAN</div>
                
                <div class="questions-grid">
                    <?php for ($i = 1; $i <= 29; $i++): 
                        $answer = $data_srq["q{$i}"] ?? 'T';
                        $is_yes = $answer === 'Y';
                        $question_text = $questions[$i] ?? "Pertanyaan $i";
                    ?>
                    <div class="question-row">
                        <div class="question-number"><?= $i ?></div>
                        <div class="question-text"><?= htmlspecialchars($question_text) ?></div>
                        <div class="answer-indicator">
                            <?php if ($is_yes): ?>
                                <span class="answer-yes"><i class="fas fa-check-circle"></i> Ya</span>
                            <?php else: ?>
                                <span class="answer-no"><i class="fas fa-times-circle"></i> Tidak</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endfor; ?>
                </div>
                
                <div class="keterangan-box">
                    <div class="keterangan-label">
                        KETERANGAN / KESIMPULAN
                        <div class="view-mode">
                            <button class="edit-btn" onclick="editKeterangan()">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                        </div>
                        <div class="edit-mode">
                            <button class="save-btn" onclick="saveKeterangan()">
                                <i class="fas fa-save"></i> Simpan
                            </button>
                            <button class="cancel-btn" onclick="cancelEdit()">
                                <i class="fas fa-times"></i> Batal
                            </button>
                        </div>
                    </div>
                    <div class="keterangan-text view-mode" id="keteranganText"><?= htmlspecialchars($data_srq['keterangan']) ?></div>
                    <textarea class="keterangan-textarea edit-mode" id="keteranganTextarea"><?= htmlspecialchars($data_srq['keterangan']) ?></textarea>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="footer">
            <div class="footer-info">
                Dokter Pemeriksa: <?= htmlspecialchars($data_srq['nama_dokter']) ?>
            </div>
        </div>
        
        <!-- TOMBOL TUTUP KHUSUS UNTUK POPUP -->
        <div class="popup-close-container">
            <button onclick="closePopup()" class="popup-close-btn">
                <i class="fas fa-times mr-1"></i> Tutup Pemeriksaan
            </button>
        </div>
    </div>
    
    <div class="notification" id="notification"></div>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        let originalKeterangan = '';
        
        function editKeterangan() {
            originalKeterangan = $('#keteranganText').text();
            $('#keteranganText').hide();
            $('.view-mode').hide();
            $('#keteranganTextarea').show();
            $('.edit-mode').show();
            $('#keteranganTextarea').focus();
        }
        
        function cancelEdit() {
            $('#keteranganTextarea').val(originalKeterangan);
            $('#keteranganTextarea').hide();
            $('.edit-mode').hide();
            $('#keteranganText').show();
            $('.view-mode').show();
        }
        
        function saveKeterangan() {
            const keterangan = $('#keteranganTextarea').val();
            const srqId = <?= $data_srq['id'] ?>;
            
            $.ajax({
                url: 'update_srq_keterangan.php',
                type: 'POST',
                data: {
                    srq_id: srqId,
                    keterangan: keterangan
                },
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        $('#keteranganText').text(keterangan);
                        $('#keteranganTextarea').hide();
                        $('.edit-mode').hide();
                        $('#keteranganText').show();
                        $('.view-mode').show();
                        showNotification('Keterangan berhasil diperbarui', 'success');
                    } else {
                        showNotification('Gagal memperbarui keterangan: ' + response.message, 'error');
                    }
                },
                error: function() {
                    showNotification('Terjadi kesalahan saat memperbarui keterangan', 'error');
                }
            });
        }
        
        function showNotification(message, type) {
            const notification = $('#notification');
            notification.text(message);
            notification.removeClass('success error').addClass(type);
            notification.fadeIn();
            
            setTimeout(function() {
                notification.fadeOut();
            }, 3000);
        }
        
        // Handle Enter key in textarea
        $('#keteranganTextarea').on('keydown', function(e) {
            if (e.ctrlKey && e.keyCode === 13) {
                e.preventDefault();
                saveKeterangan();
            }
        });
        
        // Fungsi untuk menutup popup (komunikasi dengan parent window)
        function closePopup() {
            if (window.parent && window.parent.closePopup) {
                window.parent.closePopup();
            } else {
                // Fallback jika diakses langsung
                window.close();
            }
        }
        
        // Deteksi jika diakses dalam iframe
        if (window !== window.top) {
            // Diakses dalam iframe, sembunyikan tombol close default
            $('.popup-close-container').show();
        } else {
            // Diakses langsung, sembunyikan tombol close popup
            $('.popup-close-container').hide();
        }
    </script>
</body>
</html><?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include '../conf/koneksi.php';

// Ambil parameter yang dibutuhkan
$registrasi_mcu_id = $_GET['registrasi_mcu_id'] ?? null;
$no_rkm_medis = $_GET['no_rkm_medis'] ?? null;

// Validasi parameter
if (empty($registrasi_mcu_id) || empty($no_rkm_medis)) {
    die('<div class="alert alert-danger">ID Registrasi MCU tidak valid</div>');
}

try {
    // Get registration and patient data
    $query_registrasi = $koneksi->query("
        SELECT r.*, p.*, 
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE r.id = '$registrasi_mcu_id'
        LIMIT 1
    ");
    
    if (!$query_registrasi) {
        throw new Exception("Error query registrasi");
    }
    
    if ($query_registrasi->num_rows === 0) {
        throw new Exception("Data registrasi tidak ditemukan");
    }
    
    $registrasi = $query_registrasi->fetch_assoc();
    $pasien = $registrasi;
    $no_rekam_medis = $registrasi['no_rkm_medis'] ?? 'N/A';
    $nama_pasien = $registrasi['nm_pasien'] ?? 'N/A';
    $jenis_kelamin = ($registrasi['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
    $umur = ($registrasi['umur'] ?? '0') . ' tahun';
    $perusahaan = !empty($registrasi['perusahaan']) ? $registrasi['perusahaan'] : '-';

    // Get SRQ-29 results for this registration
    $query_srq = $koneksi->query("
        SELECT s.*, d.nama as nama_dokter
        FROM srq29 s
        LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
        WHERE s.registrasi_mcu_id = '$registrasi_mcu_id'
        LIMIT 1
    ");

    if (!$query_srq) {
        throw new Exception("Error query SRQ-29");
    }

    if ($query_srq->num_rows === 0) {
        // Jika tidak ada hasil SRQ-29, tetap tampilkan data pasien dengan pesan
        $data_srq = [
            'id' => 0,
            'tanggal_screening' => date('Y-m-d'),
            'total_score' => 0,
            'interpretasi' => '',
            'keterangan' => '',
            'nama_dokter' => 'Dokter Pemeriksa'
        ];
        $has_srq_data = false;
        
        // Inisialisasi array jawaban kosong
        for ($i = 1; $i <= 29; $i++) {
            $data_srq["q{$i}"] = 'T';
        }
    } else {
        $data_srq = $query_srq->fetch_assoc();
        $has_srq_data = true;
    }

} catch (Exception $e) {
    exit('<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>');
}

// Daftar pertanyaan SRQ-29
$questions = [
    1 => "Apakah Anda sering merasa sakit kepala?",
    2 => "Apakah nafsu makan Anda buruk?",
    3 => "Apakah tidur Anda tidak nyenyak?",
    4 => "Apakah Anda mudah ketakutan?",
    5 => "Apakah tangan Anda gemetar?",
    6 => "Apakah Anda merasa gugup, tegang, atau cemas?",
    7 => "Apakah pencernaan Anda terganggu?",
    8 => "Apakah Anda sulit berpikir jernih?",
    9 => "Apakah Anda merasa tidak bahagia?",
    10 => "Apakah Anda lebih banyak menangis daripada biasanya?",
    11 => "Apakah Anda sulit menikmati kegiatan sehari-hari?",
    12 => "Apakah Anda sulit mengambil keputusan?",
    13 => "Apakah pekerjaan sehari-hari Anda terbengkalai?",
    14 => "Apakah Anda tidak mampu berperan dalam kehidupan?",
    15 => "Apakah Anda kehilangan minat terhadap berbagai hal?",
    16 => "Apakah Anda merasa tidak berharga?",
    17 => "Apakah Anda pernah berpikir untuk mengakhiri hidup?",
    18 => "Apakah Anda merasa lelah sepanjang waktu?",
    19 => "Apakah Anda merasa tidak nyaman pada perut?",
    20 => "Apakah Anda mudah lelah?",
    21 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain untuk meringankan perasaan tersebut?",
    22 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain lebih banyak dari biasanya?",
    23 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang penggunaan obat penenang, obat tidur, analgesik, atau obat lain tersebut?",
    24 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    25 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol (bir, anggur, minuman keras)?",
    26 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol lebih banyak dari biasanya?",
    27 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?",
    28 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    29 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?"
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hasil Screening SRQ-29 - <?= htmlspecialchars($nama_pasien) ?> (<?= htmlspecialchars($no_rekam_medis) ?>)</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* RESET STYLE */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', 'Helvetica Neue', Arial, sans-serif;
            font-size: 12pt;
            width: 100%;
            margin: 0;
            padding: 20px;
            line-height: 1.5;
            color: #333;
            background: #f5f5f5;
        }
        
        /* KONTAINER UTAMA */
        .container {
            width: 100%;
            max-width: 1000px;
            margin: 0 auto;
            padding: 0;
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        /* HEADER */
        .header {
            width: 100%;
            padding: 20px;
            background-color: #1e5799;
            color: white;
            text-align: center;
        }
        
        .header h1 {
            font-size: 20pt;
            margin-bottom: 5px;
            font-weight: 600;
        }
        
        .header h2 {
            font-size: 14pt;
            font-weight: 400;
            opacity: 0.9;
        }
        
        /* INFORMASI PASIEN */
        .patient-info {
            padding: 20px;
            background-color: #f8f9fa;
            border-bottom: 1px solid #e1e8ed;
        }
        
        .patient-info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }
        
        .patient-info-item {
            display: flex;
            margin-bottom: 5px;
        }
        
        .info-label {
            font-weight: 600;
            width: 40%;
            color: #555;
        }
        
        .info-value {
            width: 60%;
            font-weight: 500;
        }
        
        /* CONTENT */
        .content {
            padding: 20px;
        }
        
        /* SECTION TITLE */
        .section-title {
            margin-top: 20px;
            margin-bottom: 15px;
            font-size: 16pt;
            font-weight: 600;
            color: #1e5799;
            border-bottom: 2px solid #1e5799;
            padding-bottom: 5px;
        }
        
        /* SCORE SUMMARY */
        .score-summary {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .score-item {
            background-color: #f8f9fa;
            border-radius: 5px;
            padding: 15px;
            border-left: 3px solid #1e5799;
        }
        
        .score-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 5px;
            font-size: 12pt;
        }
        
        .score-value {
            font-size: 14pt;
            font-weight: 500;
        }
        
        .score-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-weight: bold;
            color: white;
            margin-left: 10px;
        }
        
        .score-low {
            background-color: #28a745;
        }
        
        .score-medium {
            background-color: #ffc107;
            color: #212529;
        }
        
        .score-high {
            background-color: #dc3545;
        }
        
        /* QUESTIONS GRID */
        .questions-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .question-row {
            display: flex;
            align-items: center;
            padding: 10px 15px;
            background-color: #f8f9fa;
            border-radius: 5px;
            border-left: 3px solid #1e5799;
        }
        
        .question-number {
            width: 30px;
            height: 30px;
            background-color: #1e5799;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 15px;
            flex-shrink: 0;
        }
        
        .question-text {
            flex: 1;
            font-weight: 500;
            color: #333;
        }
        
        .answer-indicator {
            margin-left: 15px;
            flex-shrink: 0;
        }
        
        .answer-yes {
            color: #dc3545;
            font-weight: bold;
        }
        
        .answer-no {
            color: #28a745;
            font-weight: bold;
        }
        
        /* KETERANGAN BOX */
        .keterangan-box {
            background-color: #f8f9fa;
            border: 1px solid #e1e8ed;
            border-left: 3px solid #1e5799;
            border-radius: 5px;
            padding: 15px;
            margin: 20px 0;
        }
        
        .keterangan-box .keterangan-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 10px;
            font-size: 14pt;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .keterangan-box .keterangan-text {
            font-size: 12pt;
            line-height: 1.6;
            white-space: pre-wrap;
        }
        
        .keterangan-textarea {
            width: 100%;
            min-height: 100px;
            padding: 10px;
            border: 1px solid #ced4da;
            border-radius: 4px;
            font-family: inherit;
            font-size: 12pt;
            line-height: 1.6;
            resize: vertical;
        }
        
        .edit-btn, .save-btn, .cancel-btn {
            padding: 5px 10px;
            font-size: 10pt;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            margin-left: 5px;
        }
        
        .edit-btn {
            background-color: #17a2b8;
            color: white;
        }
        
        .edit-btn:hover {
            background-color: #138496;
        }
        
        .save-btn {
            background-color: #28a745;
            color: white;
        }
        
        .save-btn:hover {
            background-color: #218838;
        }
        
        .cancel-btn {
            background-color: #6c757d;
            color: white;
        }
        
        .cancel-btn:hover {
            background-color: #5a6268;
        }
        
        .edit-mode {
            display: none;
        }
        
        .view-mode {
            display: block;
        }
        
        /* EMPTY MESSAGE */
        .empty-message {
            text-align: center;
            padding: 30px;
            color: #666;
        }
        
        .empty-message h3 {
            margin-bottom: 10px;
            color: #1e5799;
        }
        
        /* FOOTER */
        .footer {
            padding: 15px 20px;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .footer-info {
            font-size: 10pt;
            color: #666;
        }
        
        /* TOMBOL TUTUP KHUSUS UNTUK POPUP */
        .popup-close-container {
            padding: 15px 20px;
            text-align: center;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
        }
        
        .popup-close-btn {
            padding: 8px 16px;
            background-color: #6c757d;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12pt;
        }
        
        .popup-close-btn:hover {
            background-color: #5a6268;
        }
        
        /* NOTIFICATION */
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 15px 20px;
            border-radius: 5px;
            color: white;
            font-weight: 500;
            z-index: 1000;
            display: none;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .notification.success {
            background-color: #28a745;
        }
        
        .notification.error {
            background-color: #dc3545;
        }
        
        /* STYLE KHUSUS UNTUK TAMPILAN DI POPUP */
        body.popup-mode {
            padding: 10px;
            background: white;
        }
        
        .popup-mode .container {
            box-shadow: none;
            border-radius: 0;
        }
    </style>
</head>
<body class="popup-mode">
    <div class="container">
        <div class="header">
            <h1>HASIL SCREENING SRQ-29</h1>
            <h2>Self Reporting Questionnaire 29</h2>
        </div>
        
        <div class="patient-info">
            <div class="patient-info-grid">
                <div class="patient-info-item">
                    <div class="info-label">Nama</div>
                    <div class="info-value"><?= htmlspecialchars($nama_pasien) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">No. RM</div>
                    <div class="info-value"><?= htmlspecialchars($no_rekam_medis) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Umur/Jenis Kelamin</div>
                    <div class="info-value"><?= htmlspecialchars($umur) ?> / <?= htmlspecialchars($jenis_kelamin) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal MCU</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($registrasi['tanggal'])) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Instansi/Perusahaan</div>
                    <div class="info-value"><?= htmlspecialchars($perusahaan) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal Screening</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($data_srq['tanggal_screening'])) ?></div>
                </div>
            </div>
        </div>
        
        <div class="content">
            <?php if (!$has_srq_data): ?>
                <div class="empty-message">
                    <h3>Belum Ada Data Hasil Screening SRQ-29</h3>
                    <p>Data hasil screening SRQ-29 untuk pasien ini belum tersedia.</p>
                </div>
            <?php else: ?>
                <div class="section-title">RINGKASAN HASIL SCREENING</div>
                
                <div class="score-summary">
                    <div class="score-item">
                        <div class="score-label">Total Skor</div>
                        <div class="score-value">
                            <?= htmlspecialchars($data_srq['total_score']) ?>
                            <?php
                            $score = $data_srq['total_score'] ?? 0;
                            $interpretasi = $data_srq['interpretasi'] ?? '';
                            if (empty($interpretasi)) {
                                if ($score >= 6) {
                                    $interpretasi = 'Risiko Tinggi';
                                    $score_class = 'score-high';
                                } elseif ($score >= 3) {
                                    $interpretasi = 'Risiko Sedang';
                                    $score_class = 'score-medium';
                                } else {
                                    $interpretasi = 'Risiko Rendah';
                                    $score_class = 'score-low';
                                }
                            } else {
                                $score_class = ($interpretasi == 'Risiko Tinggi') ? 'score-high' : 
                                              (($interpretasi == 'Risiko Sedang') ? 'score-medium' : 'score-low');
                            }
                            ?>
                            <span class="score-badge <?= $score_class ?>"><?= htmlspecialchars($interpretasi) ?></span>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Jawaban "Ya"</div>
                        <div class="score-value">
                            <?php
                            $yes_count = 0;
                            for ($i = 1; $i <= 29; $i++) {
                                if (($data_srq["q{$i}"] ?? 'T') == 'Y') {
                                    $yes_count++;
                                }
                            }
                            echo $yes_count . ' dari 29 pertanyaan';
                            ?>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Dokter Pemeriksa</div>
                        <div class="score-value"><?= htmlspecialchars($data_srq['nama_dokter']) ?></div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Interpretasi Skor</div>
                        <div class="score-value">
                            <small>
                                0-2: Risiko Rendah<br>
                                3-5: Risiko Sedang<br>
                                6+: Risiko Tinggi
                            </small>
                        </div>
                    </div>
                </div>
                
                <div class="section-title">DAFTAR PERTANYAAN DAN JAWABAN</div>
                
                <div class="questions-grid">
                    <?php for ($i = 1; $i <= 29; $i++): 
                        $answer = $data_srq["q{$i}"] ?? 'T';
                        $is_yes = $answer === 'Y';
                        $question_text = $questions[$i] ?? "Pertanyaan $i";
                    ?>
                    <div class="question-row">
                        <div class="question-number"><?= $i ?></div>
                        <div class="question-text"><?= htmlspecialchars($question_text) ?></div>
                        <div class="answer-indicator">
                            <?php if ($is_yes): ?>
                                <span class="answer-yes"><i class="fas fa-check-circle"></i> Ya</span>
                            <?php else: ?>
                                <span class="answer-no"><i class="fas fa-times-circle"></i> Tidak</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endfor; ?>
                </div>
                
                <div class="keterangan-box">
                    <div class="keterangan-label">
                        KETERANGAN / KESIMPULAN
                        <div class="view-mode">
                            <button class="edit-btn" onclick="editKeterangan()">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                        </div>
                        <div class="edit-mode">
                            <button class="save-btn" onclick="saveKeterangan()">
                                <i class="fas fa-save"></i> Simpan
                            </button>
                            <button class="cancel-btn" onclick="cancelEdit()">
                                <i class="fas fa-times"></i> Batal
                            </button>
                        </div>
                    </div>
                    <div class="keterangan-text view-mode" id="keteranganText"><?= htmlspecialchars($data_srq['keterangan']) ?></div>
                    <textarea class="keterangan-textarea edit-mode" id="keteranganTextarea"><?= htmlspecialchars($data_srq['keterangan']) ?></textarea>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="footer">
            <div class="footer-info">
                Dokter Pemeriksa: <?= htmlspecialchars($data_srq['nama_dokter']) ?>
            </div>
        </div>
        
        <!-- TOMBOL TUTUP KHUSUS UNTUK POPUP -->
        <div class="popup-close-container">
            <button onclick="closePopup()" class="popup-close-btn">
                <i class="fas fa-times mr-1"></i> Tutup Pemeriksaan
            </button>
        </div>
    </div>
    
    <div class="notification" id="notification"></div>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        let originalKeterangan = '';
        
        function editKeterangan() {
            originalKeterangan = $('#keteranganText').text();
            $('#keteranganText').hide();
            $('.view-mode').hide();
            $('#keteranganTextarea').show();
            $('.edit-mode').show();
            $('#keteranganTextarea').focus();
        }
        
        function cancelEdit() {
            $('#keteranganTextarea').val(originalKeterangan);
            $('#keteranganTextarea').hide();
            $('.edit-mode').hide();
            $('#keteranganText').show();
            $('.view-mode').show();
        }
        
        function saveKeterangan() {
            const keterangan = $('#keteranganTextarea').val();
            const srqId = <?= $data_srq['id'] ?>;
            
            $.ajax({
                url: 'update_srq_keterangan.php',
                type: 'POST',
                data: {
                    srq_id: srqId,
                    keterangan: keterangan
                },
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        $('#keteranganText').text(keterangan);
                        $('#keteranganTextarea').hide();
                        $('.edit-mode').hide();
                        $('#keteranganText').show();
                        $('.view-mode').show();
                        showNotification('Keterangan berhasil diperbarui', 'success');
                    } else {
                        showNotification('Gagal memperbarui keterangan: ' + response.message, 'error');
                    }
                },
                error: function() {
                    showNotification('Terjadi kesalahan saat memperbarui keterangan', 'error');
                }
            });
        }
        
        function showNotification(message, type) {
            const notification = $('#notification');
            notification.text(message);
            notification.removeClass('success error').addClass(type);
            notification.fadeIn();
            
            setTimeout(function() {
                notification.fadeOut();
            }, 3000);
        }
        
        // Handle Enter key in textarea
        $('#keteranganTextarea').on('keydown', function(e) {
            if (e.ctrlKey && e.keyCode === 13) {
                e.preventDefault();
                saveKeterangan();
            }
        });
        
        // Fungsi untuk menutup popup (komunikasi dengan parent window)
        function closePopup() {
            if (window.parent && window.parent.closePopup) {
                window.parent.closePopup();
            } else {
                // Fallback jika diakses langsung
                window.close();
            }
        }
        
        // Deteksi jika diakses dalam iframe
        if (window !== window.top) {
            // Diakses dalam iframe, sembunyikan tombol close default
            $('.popup-close-container').show();
        } else {
            // Diakses langsung, sembunyikan tombol close popup
            $('.popup-close-container').hide();
        }
    </script>
</body>
</html><?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include '../conf/koneksi.php';

// Ambil parameter yang dibutuhkan
$registrasi_mcu_id = $_GET['registrasi_mcu_id'] ?? null;
$no_rkm_medis = $_GET['no_rkm_medis'] ?? null;

// Validasi parameter
if (empty($registrasi_mcu_id) || empty($no_rkm_medis)) {
    die('<div class="alert alert-danger">ID Registrasi MCU tidak valid</div>');
}

try {
    // Get registration and patient data
    $query_registrasi = $koneksi->query("
        SELECT r.*, p.*, 
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE r.id = '$registrasi_mcu_id'
        LIMIT 1
    ");
    
    if (!$query_registrasi) {
        throw new Exception("Error query registrasi");
    }
    
    if ($query_registrasi->num_rows === 0) {
        throw new Exception("Data registrasi tidak ditemukan");
    }
    
    $registrasi = $query_registrasi->fetch_assoc();
    $pasien = $registrasi;
    $no_rekam_medis = $registrasi['no_rkm_medis'] ?? 'N/A';
    $nama_pasien = $registrasi['nm_pasien'] ?? 'N/A';
    $jenis_kelamin = ($registrasi['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
    $umur = ($registrasi['umur'] ?? '0') . ' tahun';
    $perusahaan = !empty($registrasi['perusahaan']) ? $registrasi['perusahaan'] : '-';

    // Get SRQ-29 results for this registration
    $query_srq = $koneksi->query("
        SELECT s.*, d.nama as nama_dokter
        FROM srq29 s
        LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
        WHERE s.registrasi_mcu_id = '$registrasi_mcu_id'
        LIMIT 1
    ");

    if (!$query_srq) {
        throw new Exception("Error query SRQ-29");
    }

    if ($query_srq->num_rows === 0) {
        // Jika tidak ada hasil SRQ-29, tetap tampilkan data pasien dengan pesan
        $data_srq = [
            'id' => 0,
            'tanggal_screening' => date('Y-m-d'),
            'total_score' => 0,
            'interpretasi' => '',
            'keterangan' => '',
            'nama_dokter' => 'Dokter Pemeriksa'
        ];
        $has_srq_data = false;
        
        // Inisialisasi array jawaban kosong
        for ($i = 1; $i <= 29; $i++) {
            $data_srq["q{$i}"] = 'T';
        }
    } else {
        $data_srq = $query_srq->fetch_assoc();
        $has_srq_data = true;
    }

} catch (Exception $e) {
    exit('<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>');
}

// Daftar pertanyaan SRQ-29
$questions = [
    1 => "Apakah Anda sering merasa sakit kepala?",
    2 => "Apakah nafsu makan Anda buruk?",
    3 => "Apakah tidur Anda tidak nyenyak?",
    4 => "Apakah Anda mudah ketakutan?",
    5 => "Apakah tangan Anda gemetar?",
    6 => "Apakah Anda merasa gugup, tegang, atau cemas?",
    7 => "Apakah pencernaan Anda terganggu?",
    8 => "Apakah Anda sulit berpikir jernih?",
    9 => "Apakah Anda merasa tidak bahagia?",
    10 => "Apakah Anda lebih banyak menangis daripada biasanya?",
    11 => "Apakah Anda sulit menikmati kegiatan sehari-hari?",
    12 => "Apakah Anda sulit mengambil keputusan?",
    13 => "Apakah pekerjaan sehari-hari Anda terbengkalai?",
    14 => "Apakah Anda tidak mampu berperan dalam kehidupan?",
    15 => "Apakah Anda kehilangan minat terhadap berbagai hal?",
    16 => "Apakah Anda merasa tidak berharga?",
    17 => "Apakah Anda pernah berpikir untuk mengakhiri hidup?",
    18 => "Apakah Anda merasa lelah sepanjang waktu?",
    19 => "Apakah Anda merasa tidak nyaman pada perut?",
    20 => "Apakah Anda mudah lelah?",
    21 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain untuk meringankan perasaan tersebut?",
    22 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain lebih banyak dari biasanya?",
    23 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang penggunaan obat penenang, obat tidur, analgesik, atau obat lain tersebut?",
    24 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    25 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol (bir, anggur, minuman keras)?",
    26 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol lebih banyak dari biasanya?",
    27 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?",
    28 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    29 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?"
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hasil Screening SRQ-29 - <?= htmlspecialchars($nama_pasien) ?> (<?= htmlspecialchars($no_rekam_medis) ?>)</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* RESET STYLE */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', 'Helvetica Neue', Arial, sans-serif;
            font-size: 12pt;
            width: 100%;
            margin: 0;
            padding: 20px;
            line-height: 1.5;
            color: #333;
            background: #f5f5f5;
        }
        
        /* KONTAINER UTAMA */
        .container {
            width: 100%;
            max-width: 1000px;
            margin: 0 auto;
            padding: 0;
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        /* HEADER */
        .header {
            width: 100%;
            padding: 20px;
            background-color: #1e5799;
            color: white;
            text-align: center;
        }
        
        .header h1 {
            font-size: 20pt;
            margin-bottom: 5px;
            font-weight: 600;
        }
        
        .header h2 {
            font-size: 14pt;
            font-weight: 400;
            opacity: 0.9;
        }
        
        /* INFORMASI PASIEN */
        .patient-info {
            padding: 20px;
            background-color: #f8f9fa;
            border-bottom: 1px solid #e1e8ed;
        }
        
        .patient-info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }
        
        .patient-info-item {
            display: flex;
            margin-bottom: 5px;
        }
        
        .info-label {
            font-weight: 600;
            width: 40%;
            color: #555;
        }
        
        .info-value {
            width: 60%;
            font-weight: 500;
        }
        
        /* CONTENT */
        .content {
            padding: 20px;
        }
        
        /* SECTION TITLE */
        .section-title {
            margin-top: 20px;
            margin-bottom: 15px;
            font-size: 16pt;
            font-weight: 600;
            color: #1e5799;
            border-bottom: 2px solid #1e5799;
            padding-bottom: 5px;
        }
        
        /* SCORE SUMMARY */
        .score-summary {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .score-item {
            background-color: #f8f9fa;
            border-radius: 5px;
            padding: 15px;
            border-left: 3px solid #1e5799;
        }
        
        .score-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 5px;
            font-size: 12pt;
        }
        
        .score-value {
            font-size: 14pt;
            font-weight: 500;
        }
        
        .score-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-weight: bold;
            color: white;
            margin-left: 10px;
        }
        
        .score-low {
            background-color: #28a745;
        }
        
        .score-medium {
            background-color: #ffc107;
            color: #212529;
        }
        
        .score-high {
            background-color: #dc3545;
        }
        
        /* QUESTIONS GRID */
        .questions-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .question-row {
            display: flex;
            align-items: center;
            padding: 10px 15px;
            background-color: #f8f9fa;
            border-radius: 5px;
            border-left: 3px solid #1e5799;
        }
        
        .question-number {
            width: 30px;
            height: 30px;
            background-color: #1e5799;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 15px;
            flex-shrink: 0;
        }
        
        .question-text {
            flex: 1;
            font-weight: 500;
            color: #333;
        }
        
        .answer-indicator {
            margin-left: 15px;
            flex-shrink: 0;
        }
        
        .answer-yes {
            color: #dc3545;
            font-weight: bold;
        }
        
        .answer-no {
            color: #28a745;
            font-weight: bold;
        }
        
        /* KETERANGAN BOX */
        .keterangan-box {
            background-color: #f8f9fa;
            border: 1px solid #e1e8ed;
            border-left: 3px solid #1e5799;
            border-radius: 5px;
            padding: 15px;
            margin: 20px 0;
        }
        
        .keterangan-box .keterangan-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 10px;
            font-size: 14pt;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .keterangan-box .keterangan-text {
            font-size: 12pt;
            line-height: 1.6;
            white-space: pre-wrap;
        }
        
        .keterangan-textarea {
            width: 100%;
            min-height: 100px;
            padding: 10px;
            border: 1px solid #ced4da;
            border-radius: 4px;
            font-family: inherit;
            font-size: 12pt;
            line-height: 1.6;
            resize: vertical;
        }
        
        .edit-btn, .save-btn, .cancel-btn {
            padding: 5px 10px;
            font-size: 10pt;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            margin-left: 5px;
        }
        
        .edit-btn {
            background-color: #17a2b8;
            color: white;
        }
        
        .edit-btn:hover {
            background-color: #138496;
        }
        
        .save-btn {
            background-color: #28a745;
            color: white;
        }
        
        .save-btn:hover {
            background-color: #218838;
        }
        
        .cancel-btn {
            background-color: #6c757d;
            color: white;
        }
        
        .cancel-btn:hover {
            background-color: #5a6268;
        }
        
        .edit-mode {
            display: none;
        }
        
        .view-mode {
            display: block;
        }
        
        /* EMPTY MESSAGE */
        .empty-message {
            text-align: center;
            padding: 30px;
            color: #666;
        }
        
        .empty-message h3 {
            margin-bottom: 10px;
            color: #1e5799;
        }
        
        /* FOOTER */
        .footer {
            padding: 15px 20px;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .footer-info {
            font-size: 10pt;
            color: #666;
        }
        
        /* TOMBOL TUTUP KHUSUS UNTUK POPUP */
        .popup-close-container {
            padding: 15px 20px;
            text-align: center;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
        }
        
        .popup-close-btn {
            padding: 8px 16px;
            background-color: #6c757d;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12pt;
        }
        
        .popup-close-btn:hover {
            background-color: #5a6268;
        }
        
        /* NOTIFICATION */
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 15px 20px;
            border-radius: 5px;
            color: white;
            font-weight: 500;
            z-index: 1000;
            display: none;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .notification.success {
            background-color: #28a745;
        }
        
        .notification.error {
            background-color: #dc3545;
        }
        
        /* STYLE KHUSUS UNTUK TAMPILAN DI POPUP */
        body.popup-mode {
            padding: 10px;
            background: white;
        }
        
        .popup-mode .container {
            box-shadow: none;
            border-radius: 0;
        }
    </style>
</head>
<body class="popup-mode">
    <div class="container">
        <div class="header">
            <h1>HASIL SCREENING SRQ-29</h1>
            <h2>Self Reporting Questionnaire 29</h2>
        </div>
        
        <div class="patient-info">
            <div class="patient-info-grid">
                <div class="patient-info-item">
                    <div class="info-label">Nama</div>
                    <div class="info-value"><?= htmlspecialchars($nama_pasien) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">No. RM</div>
                    <div class="info-value"><?= htmlspecialchars($no_rekam_medis) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Umur/Jenis Kelamin</div>
                    <div class="info-value"><?= htmlspecialchars($umur) ?> / <?= htmlspecialchars($jenis_kelamin) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal MCU</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($registrasi['tanggal'])) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Instansi/Perusahaan</div>
                    <div class="info-value"><?= htmlspecialchars($perusahaan) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal Screening</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($data_srq['tanggal_screening'])) ?></div>
                </div>
            </div>
        </div>
        
        <div class="content">
            <?php if (!$has_srq_data): ?>
                <div class="empty-message">
                    <h3>Belum Ada Data Hasil Screening SRQ-29</h3>
                    <p>Data hasil screening SRQ-29 untuk pasien ini belum tersedia.</p>
                </div>
            <?php else: ?>
                <div class="section-title">RINGKASAN HASIL SCREENING</div>
                
                <div class="score-summary">
                    <div class="score-item">
                        <div class="score-label">Total Skor</div>
                        <div class="score-value">
                            <?= htmlspecialchars($data_srq['total_score']) ?>
                            <?php
                            $score = $data_srq['total_score'] ?? 0;
                            $interpretasi = $data_srq['interpretasi'] ?? '';
                            if (empty($interpretasi)) {
                                if ($score >= 6) {
                                    $interpretasi = 'Risiko Tinggi';
                                    $score_class = 'score-high';
                                } elseif ($score >= 3) {
                                    $interpretasi = 'Risiko Sedang';
                                    $score_class = 'score-medium';
                                } else {
                                    $interpretasi = 'Risiko Rendah';
                                    $score_class = 'score-low';
                                }
                            } else {
                                $score_class = ($interpretasi == 'Risiko Tinggi') ? 'score-high' : 
                                              (($interpretasi == 'Risiko Sedang') ? 'score-medium' : 'score-low');
                            }
                            ?>
                            <span class="score-badge <?= $score_class ?>"><?= htmlspecialchars($interpretasi) ?></span>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Jawaban "Ya"</div>
                        <div class="score-value">
                            <?php
                            $yes_count = 0;
                            for ($i = 1; $i <= 29; $i++) {
                                if (($data_srq["q{$i}"] ?? 'T') == 'Y') {
                                    $yes_count++;
                                }
                            }
                            echo $yes_count . ' dari 29 pertanyaan';
                            ?>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Dokter Pemeriksa</div>
                        <div class="score-value"><?= htmlspecialchars($data_srq['nama_dokter']) ?></div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Interpretasi Skor</div>
                        <div class="score-value">
                            <small>
                                0-2: Risiko Rendah<br>
                                3-5: Risiko Sedang<br>
                                6+: Risiko Tinggi
                            </small>
                        </div>
                    </div>
                </div>
                
                <div class="section-title">DAFTAR PERTANYAAN DAN JAWABAN</div>
                
                <div class="questions-grid">
                    <?php for ($i = 1; $i <= 29; $i++): 
                        $answer = $data_srq["q{$i}"] ?? 'T';
                        $is_yes = $answer === 'Y';
                        $question_text = $questions[$i] ?? "Pertanyaan $i";
                    ?>
                    <div class="question-row">
                        <div class="question-number"><?= $i ?></div>
                        <div class="question-text"><?= htmlspecialchars($question_text) ?></div>
                        <div class="answer-indicator">
                            <?php if ($is_yes): ?>
                                <span class="answer-yes"><i class="fas fa-check-circle"></i> Ya</span>
                            <?php else: ?>
                                <span class="answer-no"><i class="fas fa-times-circle"></i> Tidak</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endfor; ?>
                </div>
                
                <div class="keterangan-box">
                    <div class="keterangan-label">
                        KETERANGAN / KESIMPULAN
                        <div class="view-mode">
                            <button class="edit-btn" onclick="editKeterangan()">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                        </div>
                        <div class="edit-mode">
                            <button class="save-btn" onclick="saveKeterangan()">
                                <i class="fas fa-save"></i> Simpan
                            </button>
                            <button class="cancel-btn" onclick="cancelEdit()">
                                <i class="fas fa-times"></i> Batal
                            </button>
                        </div>
                    </div>
                    <div class="keterangan-text view-mode" id="keteranganText"><?= htmlspecialchars($data_srq['keterangan']) ?></div>
                    <textarea class="keterangan-textarea edit-mode" id="keteranganTextarea"><?= htmlspecialchars($data_srq['keterangan']) ?></textarea>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="footer">
            <div class="footer-info">
                Dokter Pemeriksa: <?= htmlspecialchars($data_srq['nama_dokter']) ?>
            </div>
        </div>
        
        <!-- TOMBOL TUTUP KHUSUS UNTUK POPUP -->
        <div class="popup-close-container">
            <button onclick="closePopup()" class="popup-close-btn">
                <i class="fas fa-times mr-1"></i> Tutup Pemeriksaan
            </button>
        </div>
    </div>
    
    <div class="notification" id="notification"></div>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        let originalKeterangan = '';
        
        function editKeterangan() {
            originalKeterangan = $('#keteranganText').text();
            $('#keteranganText').hide();
            $('.view-mode').hide();
            $('#keteranganTextarea').show();
            $('.edit-mode').show();
            $('#keteranganTextarea').focus();
        }
        
        function cancelEdit() {
            $('#keteranganTextarea').val(originalKeterangan);
            $('#keteranganTextarea').hide();
            $('.edit-mode').hide();
            $('#keteranganText').show();
            $('.view-mode').show();
        }
        
        function saveKeterangan() {
            const keterangan = $('#keteranganTextarea').val();
            const srqId = <?= $data_srq['id'] ?>;
            
            $.ajax({
                url: 'update_srq_keterangan.php',
                type: 'POST',
                data: {
                    srq_id: srqId,
                    keterangan: keterangan
                },
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        $('#keteranganText').text(keterangan);
                        $('#keteranganTextarea').hide();
                        $('.edit-mode').hide();
                        $('#keteranganText').show();
                        $('.view-mode').show();
                        showNotification('Keterangan berhasil diperbarui', 'success');
                    } else {
                        showNotification('Gagal memperbarui keterangan: ' + response.message, 'error');
                    }
                },
                error: function() {
                    showNotification('Terjadi kesalahan saat memperbarui keterangan', 'error');
                }
            });
        }
        
        function showNotification(message, type) {
            const notification = $('#notification');
            notification.text(message);
            notification.removeClass('success error').addClass(type);
            notification.fadeIn();
            
            setTimeout(function() {
                notification.fadeOut();
            }, 3000);
        }
        
        // Handle Enter key in textarea
        $('#keteranganTextarea').on('keydown', function(e) {
            if (e.ctrlKey && e.keyCode === 13) {
                e.preventDefault();
                saveKeterangan();
            }
        });
        
        // Fungsi untuk menutup popup (komunikasi dengan parent window)
        function closePopup() {
            if (window.parent && window.parent.closePopup) {
                window.parent.closePopup();
            } else {
                // Fallback jika diakses langsung
                window.close();
            }
        }
        
        // Deteksi jika diakses dalam iframe
        if (window !== window.top) {
            // Diakses dalam iframe, sembunyikan tombol close default
            $('.popup-close-container').show();
        } else {
            // Diakses langsung, sembunyikan tombol close popup
            $('.popup-close-container').hide();
        }
    </script>
</body>
</html><?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include '../conf/koneksi.php';

// Ambil parameter yang dibutuhkan
$registrasi_mcu_id = $_GET['registrasi_mcu_id'] ?? null;
$no_rkm_medis = $_GET['no_rkm_medis'] ?? null;

// Validasi parameter
if (empty($registrasi_mcu_id) || empty($no_rkm_medis)) {
    die('<div class="alert alert-danger">ID Registrasi MCU tidak valid</div>');
}

try {
    // Get registration and patient data
    $query_registrasi = $koneksi->query("
        SELECT r.*, p.*, 
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE r.id = '$registrasi_mcu_id'
        LIMIT 1
    ");
    
    if (!$query_registrasi) {
        throw new Exception("Error query registrasi");
    }
    
    if ($query_registrasi->num_rows === 0) {
        throw new Exception("Data registrasi tidak ditemukan");
    }
    
    $registrasi = $query_registrasi->fetch_assoc();
    $pasien = $registrasi;
    $no_rekam_medis = $registrasi['no_rkm_medis'] ?? 'N/A';
    $nama_pasien = $registrasi['nm_pasien'] ?? 'N/A';
    $jenis_kelamin = ($registrasi['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
    $umur = ($registrasi['umur'] ?? '0') . ' tahun';
    $perusahaan = !empty($registrasi['perusahaan']) ? $registrasi['perusahaan'] : '-';

    // Get SRQ-29 results for this registration
    $query_srq = $koneksi->query("
        SELECT s.*, d.nama as nama_dokter
        FROM srq29 s
        LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
        WHERE s.registrasi_mcu_id = '$registrasi_mcu_id'
        LIMIT 1
    ");

    if (!$query_srq) {
        throw new Exception("Error query SRQ-29");
    }

    if ($query_srq->num_rows === 0) {
        // Jika tidak ada hasil SRQ-29, tetap tampilkan data pasien dengan pesan
        $data_srq = [
            'id' => 0,
            'tanggal_screening' => date('Y-m-d'),
            'total_score' => 0,
            'interpretasi' => '',
            'keterangan' => '',
            'nama_dokter' => 'Dokter Pemeriksa'
        ];
        $has_srq_data = false;
        
        // Inisialisasi array jawaban kosong
        for ($i = 1; $i <= 29; $i++) {
            $data_srq["q{$i}"] = 'T';
        }
    } else {
        $data_srq = $query_srq->fetch_assoc();
        $has_srq_data = true;
    }

} catch (Exception $e) {
    exit('<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>');
}

// Daftar pertanyaan SRQ-29
$questions = [
    1 => "Apakah Anda sering merasa sakit kepala?",
    2 => "Apakah nafsu makan Anda buruk?",
    3 => "Apakah tidur Anda tidak nyenyak?",
    4 => "Apakah Anda mudah ketakutan?",
    5 => "Apakah tangan Anda gemetar?",
    6 => "Apakah Anda merasa gugup, tegang, atau cemas?",
    7 => "Apakah pencernaan Anda terganggu?",
    8 => "Apakah Anda sulit berpikir jernih?",
    9 => "Apakah Anda merasa tidak bahagia?",
    10 => "Apakah Anda lebih banyak menangis daripada biasanya?",
    11 => "Apakah Anda sulit menikmati kegiatan sehari-hari?",
    12 => "Apakah Anda sulit mengambil keputusan?",
    13 => "Apakah pekerjaan sehari-hari Anda terbengkalai?",
    14 => "Apakah Anda tidak mampu berperan dalam kehidupan?",
    15 => "Apakah Anda kehilangan minat terhadap berbagai hal?",
    16 => "Apakah Anda merasa tidak berharga?",
    17 => "Apakah Anda pernah berpikir untuk mengakhiri hidup?",
    18 => "Apakah Anda merasa lelah sepanjang waktu?",
    19 => "Apakah Anda merasa tidak nyaman pada perut?",
    20 => "Apakah Anda mudah lelah?",
    21 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain untuk meringankan perasaan tersebut?",
    22 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain lebih banyak dari biasanya?",
    23 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang penggunaan obat penenang, obat tidur, analgesik, atau obat lain tersebut?",
    24 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    25 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol (bir, anggur, minuman keras)?",
    26 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol lebih banyak dari biasanya?",
    27 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?",
    28 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    29 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?"
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hasil Screening SRQ-29 - <?= htmlspecialchars($nama_pasien) ?> (<?= htmlspecialchars($no_rekam_medis) ?>)</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* RESET STYLE */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', 'Helvetica Neue', Arial, sans-serif;
            font-size: 12pt;
            width: 100%;
            margin: 0;
            padding: 20px;
            line-height: 1.5;
            color: #333;
            background: #f5f5f5;
        }
        
        /* KONTAINER UTAMA */
        .container {
            width: 100%;
            max-width: 1000px;
            margin: 0 auto;
            padding: 0;
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        /* HEADER */
        .header {
            width: 100%;
            padding: 20px;
            background-color: #1e5799;
            color: white;
            text-align: center;
        }
        
        .header h1 {
            font-size: 20pt;
            margin-bottom: 5px;
            font-weight: 600;
        }
        
        .header h2 {
            font-size: 14pt;
            font-weight: 400;
            opacity: 0.9;
        }
        
        /* INFORMASI PASIEN */
        .patient-info {
            padding: 20px;
            background-color: #f8f9fa;
            border-bottom: 1px solid #e1e8ed;
        }
        
        .patient-info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }
        
        .patient-info-item {
            display: flex;
            margin-bottom: 5px;
        }
        
        .info-label {
            font-weight: 600;
            width: 40%;
            color: #555;
        }
        
        .info-value {
            width: 60%;
            font-weight: 500;
        }
        
        /* CONTENT */
        .content {
            padding: 20px;
        }
        
        /* SECTION TITLE */
        .section-title {
            margin-top: 20px;
            margin-bottom: 15px;
            font-size: 16pt;
            font-weight: 600;
            color: #1e5799;
            border-bottom: 2px solid #1e5799;
            padding-bottom: 5px;
        }
        
        /* SCORE SUMMARY */
        .score-summary {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .score-item {
            background-color: #f8f9fa;
            border-radius: 5px;
            padding: 15px;
            border-left: 3px solid #1e5799;
        }
        
        .score-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 5px;
            font-size: 12pt;
        }
        
        .score-value {
            font-size: 14pt;
            font-weight: 500;
        }
        
        .score-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-weight: bold;
            color: white;
            margin-left: 10px;
        }
        
        .score-low {
            background-color: #28a745;
        }
        
        .score-medium {
            background-color: #ffc107;
            color: #212529;
        }
        
        .score-high {
            background-color: #dc3545;
        }
        
        /* QUESTIONS GRID */
        .questions-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .question-row {
            display: flex;
            align-items: center;
            padding: 10px 15px;
            background-color: #f8f9fa;
            border-radius: 5px;
            border-left: 3px solid #1e5799;
        }
        
        .question-number {
            width: 30px;
            height: 30px;
            background-color: #1e5799;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 15px;
            flex-shrink: 0;
        }
        
        .question-text {
            flex: 1;
            font-weight: 500;
            color: #333;
        }
        
        .answer-indicator {
            margin-left: 15px;
            flex-shrink: 0;
        }
        
        .answer-yes {
            color: #dc3545;
            font-weight: bold;
        }
        
        .answer-no {
            color: #28a745;
            font-weight: bold;
        }
        
        /* KETERANGAN BOX */
        .keterangan-box {
            background-color: #f8f9fa;
            border: 1px solid #e1e8ed;
            border-left: 3px solid #1e5799;
            border-radius: 5px;
            padding: 15px;
            margin: 20px 0;
        }
        
        .keterangan-box .keterangan-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 10px;
            font-size: 14pt;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .keterangan-box .keterangan-text {
            font-size: 12pt;
            line-height: 1.6;
            white-space: pre-wrap;
        }
        
        .keterangan-textarea {
            width: 100%;
            min-height: 100px;
            padding: 10px;
            border: 1px solid #ced4da;
            border-radius: 4px;
            font-family: inherit;
            font-size: 12pt;
            line-height: 1.6;
            resize: vertical;
        }
        
        .edit-btn, .save-btn, .cancel-btn {
            padding: 5px 10px;
            font-size: 10pt;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            margin-left: 5px;
        }
        
        .edit-btn {
            background-color: #17a2b8;
            color: white;
        }
        
        .edit-btn:hover {
            background-color: #138496;
        }
        
        .save-btn {
            background-color: #28a745;
            color: white;
        }
        
        .save-btn:hover {
            background-color: #218838;
        }
        
        .cancel-btn {
            background-color: #6c757d;
            color: white;
        }
        
        .cancel-btn:hover {
            background-color: #5a6268;
        }
        
        .edit-mode {
            display: none;
        }
        
        .view-mode {
            display: block;
        }
        
        /* EMPTY MESSAGE */
        .empty-message {
            text-align: center;
            padding: 30px;
            color: #666;
        }
        
        .empty-message h3 {
            margin-bottom: 10px;
            color: #1e5799;
        }
        
        /* FOOTER */
        .footer {
            padding: 15px 20px;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .footer-info {
            font-size: 10pt;
            color: #666;
        }
        
        /* TOMBOL TUTUP KHUSUS UNTUK POPUP */
        .popup-close-container {
            padding: 15px 20px;
            text-align: center;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
        }
        
        .popup-close-btn {
            padding: 8px 16px;
            background-color: #6c757d;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12pt;
        }
        
        .popup-close-btn:hover {
            background-color: #5a6268;
        }
        
        /* NOTIFICATION */
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 15px 20px;
            border-radius: 5px;
            color: white;
            font-weight: 500;
            z-index: 1000;
            display: none;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .notification.success {
            background-color: #28a745;
        }
        
        .notification.error {
            background-color: #dc3545;
        }
        
        /* STYLE KHUSUS UNTUK TAMPILAN DI POPUP */
        body.popup-mode {
            padding: 10px;
            background: white;
        }
        
        .popup-mode .container {
            box-shadow: none;
            border-radius: 0;
        }
    </style>
</head>
<body class="popup-mode">
    <div class="container">
        <div class="header">
            <h1>HASIL SCREENING SRQ-29</h1>
            <h2>Self Reporting Questionnaire 29</h2>
        </div>
        
        <div class="patient-info">
            <div class="patient-info-grid">
                <div class="patient-info-item">
                    <div class="info-label">Nama</div>
                    <div class="info-value"><?= htmlspecialchars($nama_pasien) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">No. RM</div>
                    <div class="info-value"><?= htmlspecialchars($no_rekam_medis) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Umur/Jenis Kelamin</div>
                    <div class="info-value"><?= htmlspecialchars($umur) ?> / <?= htmlspecialchars($jenis_kelamin) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal MCU</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($registrasi['tanggal'])) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Instansi/Perusahaan</div>
                    <div class="info-value"><?= htmlspecialchars($perusahaan) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal Screening</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($data_srq['tanggal_screening'])) ?></div>
                </div>
            </div>
        </div>
        
        <div class="content">
            <?php if (!$has_srq_data): ?>
                <div class="empty-message">
                    <h3>Belum Ada Data Hasil Screening SRQ-29</h3>
                    <p>Data hasil screening SRQ-29 untuk pasien ini belum tersedia.</p>
                </div>
            <?php else: ?>
                <div class="section-title">RINGKASAN HASIL SCREENING</div>
                
                <div class="score-summary">
                    <div class="score-item">
                        <div class="score-label">Total Skor</div>
                        <div class="score-value">
                            <?= htmlspecialchars($data_srq['total_score']) ?>
                            <?php
                            $score = $data_srq['total_score'] ?? 0;
                            $interpretasi = $data_srq['interpretasi'] ?? '';
                            if (empty($interpretasi)) {
                                if ($score >= 6) {
                                    $interpretasi = 'Risiko Tinggi';
                                    $score_class = 'score-high';
                                } elseif ($score >= 3) {
                                    $interpretasi = 'Risiko Sedang';
                                    $score_class = 'score-medium';
                                } else {
                                    $interpretasi = 'Risiko Rendah';
                                    $score_class = 'score-low';
                                }
                            } else {
                                $score_class = ($interpretasi == 'Risiko Tinggi') ? 'score-high' : 
                                              (($interpretasi == 'Risiko Sedang') ? 'score-medium' : 'score-low');
                            }
                            ?>
                            <span class="score-badge <?= $score_class ?>"><?= htmlspecialchars($interpretasi) ?></span>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Jawaban "Ya"</div>
                        <div class="score-value">
                            <?php
                            $yes_count = 0;
                            for ($i = 1; $i <= 29; $i++) {
                                if (($data_srq["q{$i}"] ?? 'T') == 'Y') {
                                    $yes_count++;
                                }
                            }
                            echo $yes_count . ' dari 29 pertanyaan';
                            ?>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Dokter Pemeriksa</div>
                        <div class="score-value"><?= htmlspecialchars($data_srq['nama_dokter']) ?></div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Interpretasi Skor</div>
                        <div class="score-value">
                            <small>
                                0-2: Risiko Rendah<br>
                                3-5: Risiko Sedang<br>
                                6+: Risiko Tinggi
                            </small>
                        </div>
                    </div>
                </div>
                
                <div class="section-title">DAFTAR PERTANYAAN DAN JAWABAN</div>
                
                <div class="questions-grid">
                    <?php for ($i = 1; $i <= 29; $i++): 
                        $answer = $data_srq["q{$i}"] ?? 'T';
                        $is_yes = $answer === 'Y';
                        $question_text = $questions[$i] ?? "Pertanyaan $i";
                    ?>
                    <div class="question-row">
                        <div class="question-number"><?= $i ?></div>
                        <div class="question-text"><?= htmlspecialchars($question_text) ?></div>
                        <div class="answer-indicator">
                            <?php if ($is_yes): ?>
                                <span class="answer-yes"><i class="fas fa-check-circle"></i> Ya</span>
                            <?php else: ?>
                                <span class="answer-no"><i class="fas fa-times-circle"></i> Tidak</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endfor; ?>
                </div>
                
                <div class="keterangan-box">
                    <div class="keterangan-label">
                        KETERANGAN / KESIMPULAN
                        <div class="view-mode">
                            <button class="edit-btn" onclick="editKeterangan()">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                        </div>
                        <div class="edit-mode">
                            <button class="save-btn" onclick="saveKeterangan()">
                                <i class="fas fa-save"></i> Simpan
                            </button>
                            <button class="cancel-btn" onclick="cancelEdit()">
                                <i class="fas fa-times"></i> Batal
                            </button>
                        </div>
                    </div>
                    <div class="keterangan-text view-mode" id="keteranganText"><?= htmlspecialchars($data_srq['keterangan']) ?></div>
                    <textarea class="keterangan-textarea edit-mode" id="keteranganTextarea"><?= htmlspecialchars($data_srq['keterangan']) ?></textarea>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="footer">
            <div class="footer-info">
                Dokter Pemeriksa: <?= htmlspecialchars($data_srq['nama_dokter']) ?>
            </div>
        </div>
        
        <!-- TOMBOL TUTUP KHUSUS UNTUK POPUP -->
        <div class="popup-close-container">
            <button onclick="closePopup()" class="popup-close-btn">
                <i class="fas fa-times mr-1"></i> Tutup Pemeriksaan
            </button>
        </div>
    </div>
    
    <div class="notification" id="notification"></div>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        let originalKeterangan = '';
        
        function editKeterangan() {
            originalKeterangan = $('#keteranganText').text();
            $('#keteranganText').hide();
            $('.view-mode').hide();
            $('#keteranganTextarea').show();
            $('.edit-mode').show();
            $('#keteranganTextarea').focus();
        }
        
        function cancelEdit() {
            $('#keteranganTextarea').val(originalKeterangan);
            $('#keteranganTextarea').hide();
            $('.edit-mode').hide();
            $('#keteranganText').show();
            $('.view-mode').show();
        }
        
        function saveKeterangan() {
            const keterangan = $('#keteranganTextarea').val();
            const srqId = <?= $data_srq['id'] ?>;
            
            $.ajax({
                url: 'update_srq_keterangan.php',
                type: 'POST',
                data: {
                    srq_id: srqId,
                    keterangan: keterangan
                },
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        $('#keteranganText').text(keterangan);
                        $('#keteranganTextarea').hide();
                        $('.edit-mode').hide();
                        $('#keteranganText').show();
                        $('.view-mode').show();
                        showNotification('Keterangan berhasil diperbarui', 'success');
                    } else {
                        showNotification('Gagal memperbarui keterangan: ' + response.message, 'error');
                    }
                },
                error: function() {
                    showNotification('Terjadi kesalahan saat memperbarui keterangan', 'error');
                }
            });
        }
        
        function showNotification(message, type) {
            const notification = $('#notification');
            notification.text(message);
            notification.removeClass('success error').addClass(type);
            notification.fadeIn();
            
            setTimeout(function() {
                notification.fadeOut();
            }, 3000);
        }
        
        // Handle Enter key in textarea
        $('#keteranganTextarea').on('keydown', function(e) {
            if (e.ctrlKey && e.keyCode === 13) {
                e.preventDefault();
                saveKeterangan();
            }
        });
        
        // Fungsi untuk menutup popup (komunikasi dengan parent window)
        function closePopup() {
            if (window.parent && window.parent.closePopup) {
                window.parent.closePopup();
            } else {
                // Fallback jika diakses langsung
                window.close();
            }
        }
        
        // Deteksi jika diakses dalam iframe
        if (window !== window.top) {
            // Diakses dalam iframe, sembunyikan tombol close default
            $('.popup-close-container').show();
        } else {
            // Diakses langsung, sembunyikan tombol close popup
            $('.popup-close-container').hide();
        }
    </script>
</body>
</html><?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include '../conf/koneksi.php';

// Ambil parameter yang dibutuhkan
$registrasi_mcu_id = $_GET['registrasi_mcu_id'] ?? null;
$no_rkm_medis = $_GET['no_rkm_medis'] ?? null;

// Validasi parameter
if (empty($registrasi_mcu_id) || empty($no_rkm_medis)) {
    die('<div class="alert alert-danger">ID Registrasi MCU tidak valid</div>');
}

try {
    // Get registration and patient data
    $query_registrasi = $koneksi->query("
        SELECT r.*, p.*, 
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE r.id = '$registrasi_mcu_id'
        LIMIT 1
    ");
    
    if (!$query_registrasi) {
        throw new Exception("Error query registrasi");
    }
    
    if ($query_registrasi->num_rows === 0) {
        throw new Exception("Data registrasi tidak ditemukan");
    }
    
    $registrasi = $query_registrasi->fetch_assoc();
    $pasien = $registrasi;
    $no_rekam_medis = $registrasi['no_rkm_medis'] ?? 'N/A';
    $nama_pasien = $registrasi['nm_pasien'] ?? 'N/A';
    $jenis_kelamin = ($registrasi['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
    $umur = ($registrasi['umur'] ?? '0') . ' tahun';
    $perusahaan = !empty($registrasi['perusahaan']) ? $registrasi['perusahaan'] : '-';

    // Get SRQ-29 results for this registration
    $query_srq = $koneksi->query("
        SELECT s.*, d.nama as nama_dokter
        FROM srq29 s
        LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
        WHERE s.registrasi_mcu_id = '$registrasi_mcu_id'
        LIMIT 1
    ");

    if (!$query_srq) {
        throw new Exception("Error query SRQ-29");
    }

    if ($query_srq->num_rows === 0) {
        // Jika tidak ada hasil SRQ-29, tetap tampilkan data pasien dengan pesan
        $data_srq = [
            'id' => 0,
            'tanggal_screening' => date('Y-m-d'),
            'total_score' => 0,
            'interpretasi' => '',
            'keterangan' => '',
            'nama_dokter' => 'Dokter Pemeriksa'
        ];
        $has_srq_data = false;
        
        // Inisialisasi array jawaban kosong
        for ($i = 1; $i <= 29; $i++) {
            $data_srq["q{$i}"] = 'T';
        }
    } else {
        $data_srq = $query_srq->fetch_assoc();
        $has_srq_data = true;
    }

} catch (Exception $e) {
    exit('<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>');
}

// Daftar pertanyaan SRQ-29
$questions = [
    1 => "Apakah Anda sering merasa sakit kepala?",
    2 => "Apakah nafsu makan Anda buruk?",
    3 => "Apakah tidur Anda tidak nyenyak?",
    4 => "Apakah Anda mudah ketakutan?",
    5 => "Apakah tangan Anda gemetar?",
    6 => "Apakah Anda merasa gugup, tegang, atau cemas?",
    7 => "Apakah pencernaan Anda terganggu?",
    8 => "Apakah Anda sulit berpikir jernih?",
    9 => "Apakah Anda merasa tidak bahagia?",
    10 => "Apakah Anda lebih banyak menangis daripada biasanya?",
    11 => "Apakah Anda sulit menikmati kegiatan sehari-hari?",
    12 => "Apakah Anda sulit mengambil keputusan?",
    13 => "Apakah pekerjaan sehari-hari Anda terbengkalai?",
    14 => "Apakah Anda tidak mampu berperan dalam kehidupan?",
    15 => "Apakah Anda kehilangan minat terhadap berbagai hal?",
    16 => "Apakah Anda merasa tidak berharga?",
    17 => "Apakah Anda pernah berpikir untuk mengakhiri hidup?",
    18 => "Apakah Anda merasa lelah sepanjang waktu?",
    19 => "Apakah Anda merasa tidak nyaman pada perut?",
    20 => "Apakah Anda mudah lelah?",
    21 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain untuk meringankan perasaan tersebut?",
    22 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain lebih banyak dari biasanya?",
    23 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang penggunaan obat penenang, obat tidur, analgesik, atau obat lain tersebut?",
    24 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    25 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol (bir, anggur, minuman keras)?",
    26 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol lebih banyak dari biasanya?",
    27 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?",
    28 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    29 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?"
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hasil Screening SRQ-29 - <?= htmlspecialchars($nama_pasien) ?> (<?= htmlspecialchars($no_rekam_medis) ?>)</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* RESET STYLE */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', 'Helvetica Neue', Arial, sans-serif;
            font-size: 12pt;
            width: 100%;
            margin: 0;
            padding: 20px;
            line-height: 1.5;
            color: #333;
            background: #f5f5f5;
        }
        
        /* KONTAINER UTAMA */
        .container {
            width: 100%;
            max-width: 1000px;
            margin: 0 auto;
            padding: 0;
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        /* HEADER */
        .header {
            width: 100%;
            padding: 20px;
            background-color: #1e5799;
            color: white;
            text-align: center;
        }
        
        .header h1 {
            font-size: 20pt;
            margin-bottom: 5px;
            font-weight: 600;
        }
        
        .header h2 {
            font-size: 14pt;
            font-weight: 400;
            opacity: 0.9;
        }
        
        /* INFORMASI PASIEN */
        .patient-info {
            padding: 20px;
            background-color: #f8f9fa;
            border-bottom: 1px solid #e1e8ed;
        }
        
        .patient-info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }
        
        .patient-info-item {
            display: flex;
            margin-bottom: 5px;
        }
        
        .info-label {
            font-weight: 600;
            width: 40%;
            color: #555;
        }
        
        .info-value {
            width: 60%;
            font-weight: 500;
        }
        
        /* CONTENT */
        .content {
            padding: 20px;
        }
        
        /* SECTION TITLE */
        .section-title {
            margin-top: 20px;
            margin-bottom: 15px;
            font-size: 16pt;
            font-weight: 600;
            color: #1e5799;
            border-bottom: 2px solid #1e5799;
            padding-bottom: 5px;
        }
        
        /* SCORE SUMMARY */
        .score-summary {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .score-item {
            background-color: #f8f9fa;
            border-radius: 5px;
            padding: 15px;
            border-left: 3px solid #1e5799;
        }
        
        .score-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 5px;
            font-size: 12pt;
        }
        
        .score-value {
            font-size: 14pt;
            font-weight: 500;
        }
        
        .score-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-weight: bold;
            color: white;
            margin-left: 10px;
        }
        
        .score-low {
            background-color: #28a745;
        }
        
        .score-medium {
            background-color: #ffc107;
            color: #212529;
        }
        
        .score-high {
            background-color: #dc3545;
        }
        
        /* QUESTIONS GRID */
        .questions-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .question-row {
            display: flex;
            align-items: center;
            padding: 10px 15px;
            background-color: #f8f9fa;
            border-radius: 5px;
            border-left: 3px solid #1e5799;
        }
        
        .question-number {
            width: 30px;
            height: 30px;
            background-color: #1e5799;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 15px;
            flex-shrink: 0;
        }
        
        .question-text {
            flex: 1;
            font-weight: 500;
            color: #333;
        }
        
        .answer-indicator {
            margin-left: 15px;
            flex-shrink: 0;
        }
        
        .answer-yes {
            color: #dc3545;
            font-weight: bold;
        }
        
        .answer-no {
            color: #28a745;
            font-weight: bold;
        }
        
        /* KETERANGAN BOX */
        .keterangan-box {
            background-color: #f8f9fa;
            border: 1px solid #e1e8ed;
            border-left: 3px solid #1e5799;
            border-radius: 5px;
            padding: 15px;
            margin: 20px 0;
        }
        
        .keterangan-box .keterangan-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 10px;
            font-size: 14pt;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .keterangan-box .keterangan-text {
            font-size: 12pt;
            line-height: 1.6;
            white-space: pre-wrap;
        }
        
        .keterangan-textarea {
            width: 100%;
            min-height: 100px;
            padding: 10px;
            border: 1px solid #ced4da;
            border-radius: 4px;
            font-family: inherit;
            font-size: 12pt;
            line-height: 1.6;
            resize: vertical;
        }
        
        .edit-btn, .save-btn, .cancel-btn {
            padding: 5px 10px;
            font-size: 10pt;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            margin-left: 5px;
        }
        
        .edit-btn {
            background-color: #17a2b8;
            color: white;
        }
        
        .edit-btn:hover {
            background-color: #138496;
        }
        
        .save-btn {
            background-color: #28a745;
            color: white;
        }
        
        .save-btn:hover {
            background-color: #218838;
        }
        
        .cancel-btn {
            background-color: #6c757d;
            color: white;
        }
        
        .cancel-btn:hover {
            background-color: #5a6268;
        }
        
        .edit-mode {
            display: none;
        }
        
        .view-mode {
            display: block;
        }
        
        /* EMPTY MESSAGE */
        .empty-message {
            text-align: center;
            padding: 30px;
            color: #666;
        }
        
        .empty-message h3 {
            margin-bottom: 10px;
            color: #1e5799;
        }
        
        /* FOOTER */
        .footer {
            padding: 15px 20px;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .footer-info {
            font-size: 10pt;
            color: #666;
        }
        
        /* TOMBOL TUTUP KHUSUS UNTUK POPUP */
        .popup-close-container {
            padding: 15px 20px;
            text-align: center;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
        }
        
        .popup-close-btn {
            padding: 8px 16px;
            background-color: #6c757d;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12pt;
        }
        
        .popup-close-btn:hover {
            background-color: #5a6268;
        }
        
        /* NOTIFICATION */
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 15px 20px;
            border-radius: 5px;
            color: white;
            font-weight: 500;
            z-index: 1000;
            display: none;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .notification.success {
            background-color: #28a745;
        }
        
        .notification.error {
            background-color: #dc3545;
        }
        
        /* STYLE KHUSUS UNTUK TAMPILAN DI POPUP */
        body.popup-mode {
            padding: 10px;
            background: white;
        }
        
        .popup-mode .container {
            box-shadow: none;
            border-radius: 0;
        }
    </style>
</head>
<body class="popup-mode">
    <div class="container">
        <div class="header">
            <h1>HASIL SCREENING SRQ-29</h1>
            <h2>Self Reporting Questionnaire 29</h2>
        </div>
        
        <div class="patient-info">
            <div class="patient-info-grid">
                <div class="patient-info-item">
                    <div class="info-label">Nama</div>
                    <div class="info-value"><?= htmlspecialchars($nama_pasien) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">No. RM</div>
                    <div class="info-value"><?= htmlspecialchars($no_rekam_medis) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Umur/Jenis Kelamin</div>
                    <div class="info-value"><?= htmlspecialchars($umur) ?> / <?= htmlspecialchars($jenis_kelamin) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal MCU</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($registrasi['tanggal'])) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Instansi/Perusahaan</div>
                    <div class="info-value"><?= htmlspecialchars($perusahaan) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal Screening</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($data_srq['tanggal_screening'])) ?></div>
                </div>
            </div>
        </div>
        
        <div class="content">
            <?php if (!$has_srq_data): ?>
                <div class="empty-message">
                    <h3>Belum Ada Data Hasil Screening SRQ-29</h3>
                    <p>Data hasil screening SRQ-29 untuk pasien ini belum tersedia.</p>
                </div>
            <?php else: ?>
                <div class="section-title">RINGKASAN HASIL SCREENING</div>
                
                <div class="score-summary">
                    <div class="score-item">
                        <div class="score-label">Total Skor</div>
                        <div class="score-value">
                            <?= htmlspecialchars($data_srq['total_score']) ?>
                            <?php
                            $score = $data_srq['total_score'] ?? 0;
                            $interpretasi = $data_srq['interpretasi'] ?? '';
                            if (empty($interpretasi)) {
                                if ($score >= 6) {
                                    $interpretasi = 'Risiko Tinggi';
                                    $score_class = 'score-high';
                                } elseif ($score >= 3) {
                                    $interpretasi = 'Risiko Sedang';
                                    $score_class = 'score-medium';
                                } else {
                                    $interpretasi = 'Risiko Rendah';
                                    $score_class = 'score-low';
                                }
                            } else {
                                $score_class = ($interpretasi == 'Risiko Tinggi') ? 'score-high' : 
                                              (($interpretasi == 'Risiko Sedang') ? 'score-medium' : 'score-low');
                            }
                            ?>
                            <span class="score-badge <?= $score_class ?>"><?= htmlspecialchars($interpretasi) ?></span>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Jawaban "Ya"</div>
                        <div class="score-value">
                            <?php
                            $yes_count = 0;
                            for ($i = 1; $i <= 29; $i++) {
                                if (($data_srq["q{$i}"] ?? 'T') == 'Y') {
                                    $yes_count++;
                                }
                            }
                            echo $yes_count . ' dari 29 pertanyaan';
                            ?>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Dokter Pemeriksa</div>
                        <div class="score-value"><?= htmlspecialchars($data_srq['nama_dokter']) ?></div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Interpretasi Skor</div>
                        <div class="score-value">
                            <small>
                                0-2: Risiko Rendah<br>
                                3-5: Risiko Sedang<br>
                                6+: Risiko Tinggi
                            </small>
                        </div>
                    </div>
                </div>
                
                <div class="section-title">DAFTAR PERTANYAAN DAN JAWABAN</div>
                
                <div class="questions-grid">
                    <?php for ($i = 1; $i <= 29; $i++): 
                        $answer = $data_srq["q{$i}"] ?? 'T';
                        $is_yes = $answer === 'Y';
                        $question_text = $questions[$i] ?? "Pertanyaan $i";
                    ?>
                    <div class="question-row">
                        <div class="question-number"><?= $i ?></div>
                        <div class="question-text"><?= htmlspecialchars($question_text) ?></div>
                        <div class="answer-indicator">
                            <?php if ($is_yes): ?>
                                <span class="answer-yes"><i class="fas fa-check-circle"></i> Ya</span>
                            <?php else: ?>
                                <span class="answer-no"><i class="fas fa-times-circle"></i> Tidak</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endfor; ?>
                </div>
                
                <div class="keterangan-box">
                    <div class="keterangan-label">
                        KETERANGAN / KESIMPULAN
                        <div class="view-mode">
                            <button class="edit-btn" onclick="editKeterangan()">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                        </div>
                        <div class="edit-mode">
                            <button class="save-btn" onclick="saveKeterangan()">
                                <i class="fas fa-save"></i> Simpan
                            </button>
                            <button class="cancel-btn" onclick="cancelEdit()">
                                <i class="fas fa-times"></i> Batal
                            </button>
                        </div>
                    </div>
                    <div class="keterangan-text view-mode" id="keteranganText"><?= htmlspecialchars($data_srq['keterangan']) ?></div>
                    <textarea class="keterangan-textarea edit-mode" id="keteranganTextarea"><?= htmlspecialchars($data_srq['keterangan']) ?></textarea>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="footer">
            <div class="footer-info">
                Dokter Pemeriksa: <?= htmlspecialchars($data_srq['nama_dokter']) ?>
            </div>
        </div>
        
        <!-- TOMBOL TUTUP KHUSUS UNTUK POPUP -->
        <div class="popup-close-container">
            <button onclick="closePopup()" class="popup-close-btn">
                <i class="fas fa-times mr-1"></i> Tutup Pemeriksaan
            </button>
        </div>
    </div>
    
    <div class="notification" id="notification"></div>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        let originalKeterangan = '';
        
        function editKeterangan() {
            originalKeterangan = $('#keteranganText').text();
            $('#keteranganText').hide();
            $('.view-mode').hide();
            $('#keteranganTextarea').show();
            $('.edit-mode').show();
            $('#keteranganTextarea').focus();
        }
        
        function cancelEdit() {
            $('#keteranganTextarea').val(originalKeterangan);
            $('#keteranganTextarea').hide();
            $('.edit-mode').hide();
            $('#keteranganText').show();
            $('.view-mode').show();
        }
        
        function saveKeterangan() {
            const keterangan = $('#keteranganTextarea').val();
            const srqId = <?= $data_srq['id'] ?>;
            
            $.ajax({
                url: 'update_srq_keterangan.php',
                type: 'POST',
                data: {
                    srq_id: srqId,
                    keterangan: keterangan
                },
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        $('#keteranganText').text(keterangan);
                        $('#keteranganTextarea').hide();
                        $('.edit-mode').hide();
                        $('#keteranganText').show();
                        $('.view-mode').show();
                        showNotification('Keterangan berhasil diperbarui', 'success');
                    } else {
                        showNotification('Gagal memperbarui keterangan: ' + response.message, 'error');
                    }
                },
                error: function() {
                    showNotification('Terjadi kesalahan saat memperbarui keterangan', 'error');
                }
            });
        }
        
        function showNotification(message, type) {
            const notification = $('#notification');
            notification.text(message);
            notification.removeClass('success error').addClass(type);
            notification.fadeIn();
            
            setTimeout(function() {
                notification.fadeOut();
            }, 3000);
        }
        
        // Handle Enter key in textarea
        $('#keteranganTextarea').on('keydown', function(e) {
            if (e.ctrlKey && e.keyCode === 13) {
                e.preventDefault();
                saveKeterangan();
            }
        });
        
        // Fungsi untuk menutup popup (komunikasi dengan parent window)
        function closePopup() {
            if (window.parent && window.parent.closePopup) {
                window.parent.closePopup();
            } else {
                // Fallback jika diakses langsung
                window.close();
            }
        }
        
        // Deteksi jika diakses dalam iframe
        if (window !== window.top) {
            // Diakses dalam iframe, sembunyikan tombol close default
            $('.popup-close-container').show();
        } else {
            // Diakses langsung, sembunyikan tombol close popup
            $('.popup-close-container').hide();
        }
    </script>
</body>
</html><?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include '../conf/koneksi.php';

// Ambil parameter yang dibutuhkan
$registrasi_mcu_id = $_GET['registrasi_mcu_id'] ?? null;
$no_rkm_medis = $_GET['no_rkm_medis'] ?? null;

// Validasi parameter
if (empty($registrasi_mcu_id) || empty($no_rkm_medis)) {
    die('<div class="alert alert-danger">ID Registrasi MCU tidak valid</div>');
}

try {
    // Get registration and patient data
    $query_registrasi = $koneksi->query("
        SELECT r.*, p.*, 
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE r.id = '$registrasi_mcu_id'
        LIMIT 1
    ");
    
    if (!$query_registrasi) {
        throw new Exception("Error query registrasi");
    }
    
    if ($query_registrasi->num_rows === 0) {
        throw new Exception("Data registrasi tidak ditemukan");
    }
    
    $registrasi = $query_registrasi->fetch_assoc();
    $pasien = $registrasi;
    $no_rekam_medis = $registrasi['no_rkm_medis'] ?? 'N/A';
    $nama_pasien = $registrasi['nm_pasien'] ?? 'N/A';
    $jenis_kelamin = ($registrasi['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
    $umur = ($registrasi['umur'] ?? '0') . ' tahun';
    $perusahaan = !empty($registrasi['perusahaan']) ? $registrasi['perusahaan'] : '-';

    // Get SRQ-29 results for this registration
    $query_srq = $koneksi->query("
        SELECT s.*, d.nama as nama_dokter
        FROM srq29 s
        LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
        WHERE s.registrasi_mcu_id = '$registrasi_mcu_id'
        LIMIT 1
    ");

    if (!$query_srq) {
        throw new Exception("Error query SRQ-29");
    }

    if ($query_srq->num_rows === 0) {
        // Jika tidak ada hasil SRQ-29, tetap tampilkan data pasien dengan pesan
        $data_srq = [
            'id' => 0,
            'tanggal_screening' => date('Y-m-d'),
            'total_score' => 0,
            'interpretasi' => '',
            'keterangan' => '',
            'nama_dokter' => 'Dokter Pemeriksa'
        ];
        $has_srq_data = false;
        
        // Inisialisasi array jawaban kosong
        for ($i = 1; $i <= 29; $i++) {
            $data_srq["q{$i}"] = 'T';
        }
    } else {
        $data_srq = $query_srq->fetch_assoc();
        $has_srq_data = true;
    }

} catch (Exception $e) {
    exit('<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>');
}

// Daftar pertanyaan SRQ-29
$questions = [
    1 => "Apakah Anda sering merasa sakit kepala?",
    2 => "Apakah nafsu makan Anda buruk?",
    3 => "Apakah tidur Anda tidak nyenyak?",
    4 => "Apakah Anda mudah ketakutan?",
    5 => "Apakah tangan Anda gemetar?",
    6 => "Apakah Anda merasa gugup, tegang, atau cemas?",
    7 => "Apakah pencernaan Anda terganggu?",
    8 => "Apakah Anda sulit berpikir jernih?",
    9 => "Apakah Anda merasa tidak bahagia?",
    10 => "Apakah Anda lebih banyak menangis daripada biasanya?",
    11 => "Apakah Anda sulit menikmati kegiatan sehari-hari?",
    12 => "Apakah Anda sulit mengambil keputusan?",
    13 => "Apakah pekerjaan sehari-hari Anda terbengkalai?",
    14 => "Apakah Anda tidak mampu berperan dalam kehidupan?",
    15 => "Apakah Anda kehilangan minat terhadap berbagai hal?",
    16 => "Apakah Anda merasa tidak berharga?",
    17 => "Apakah Anda pernah berpikir untuk mengakhiri hidup?",
    18 => "Apakah Anda merasa lelah sepanjang waktu?",
    19 => "Apakah Anda merasa tidak nyaman pada perut?",
    20 => "Apakah Anda mudah lelah?",
    21 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain untuk meringankan perasaan tersebut?",
    22 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain lebih banyak dari biasanya?",
    23 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang penggunaan obat penenang, obat tidur, analgesik, atau obat lain tersebut?",
    24 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    25 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol (bir, anggur, minuman keras)?",
    26 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol lebih banyak dari biasanya?",
    27 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?",
    28 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    29 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?"
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hasil Screening SRQ-29 - <?= htmlspecialchars($nama_pasien) ?> (<?= htmlspecialchars($no_rekam_medis) ?>)</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* RESET STYLE */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', 'Helvetica Neue', Arial, sans-serif;
            font-size: 12pt;
            width: 100%;
            margin: 0;
            padding: 20px;
            line-height: 1.5;
            color: #333;
            background: #f5f5f5;
        }
        
        /* KONTAINER UTAMA */
        .container {
            width: 100%;
            max-width: 1000px;
            margin: 0 auto;
            padding: 0;
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        /* HEADER */
        .header {
            width: 100%;
            padding: 20px;
            background-color: #1e5799;
            color: white;
            text-align: center;
        }
        
        .header h1 {
            font-size: 20pt;
            margin-bottom: 5px;
            font-weight: 600;
        }
        
        .header h2 {
            font-size: 14pt;
            font-weight: 400;
            opacity: 0.9;
        }
        
        /* INFORMASI PASIEN */
        .patient-info {
            padding: 20px;
            background-color: #f8f9fa;
            border-bottom: 1px solid #e1e8ed;
        }
        
        .patient-info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }
        
        .patient-info-item {
            display: flex;
            margin-bottom: 5px;
        }
        
        .info-label {
            font-weight: 600;
            width: 40%;
            color: #555;
        }
        
        .info-value {
            width: 60%;
            font-weight: 500;
        }
        
        /* CONTENT */
        .content {
            padding: 20px;
        }
        
        /* SECTION TITLE */
        .section-title {
            margin-top: 20px;
            margin-bottom: 15px;
            font-size: 16pt;
            font-weight: 600;
            color: #1e5799;
            border-bottom: 2px solid #1e5799;
            padding-bottom: 5px;
        }
        
        /* SCORE SUMMARY */
        .score-summary {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .score-item {
            background-color: #f8f9fa;
            border-radius: 5px;
            padding: 15px;
            border-left: 3px solid #1e5799;
        }
        
        .score-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 5px;
            font-size: 12pt;
        }
        
        .score-value {
            font-size: 14pt;
            font-weight: 500;
        }
        
        .score-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-weight: bold;
            color: white;
            margin-left: 10px;
        }
        
        .score-low {
            background-color: #28a745;
        }
        
        .score-medium {
            background-color: #ffc107;
            color: #212529;
        }
        
        .score-high {
            background-color: #dc3545;
        }
        
        /* QUESTIONS GRID */
        .questions-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .question-row {
            display: flex;
            align-items: center;
            padding: 10px 15px;
            background-color: #f8f9fa;
            border-radius: 5px;
            border-left: 3px solid #1e5799;
        }
        
        .question-number {
            width: 30px;
            height: 30px;
            background-color: #1e5799;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 15px;
            flex-shrink: 0;
        }
        
        .question-text {
            flex: 1;
            font-weight: 500;
            color: #333;
        }
        
        .answer-indicator {
            margin-left: 15px;
            flex-shrink: 0;
        }
        
        .answer-yes {
            color: #dc3545;
            font-weight: bold;
        }
        
        .answer-no {
            color: #28a745;
            font-weight: bold;
        }
        
        /* KETERANGAN BOX */
        .keterangan-box {
            background-color: #f8f9fa;
            border: 1px solid #e1e8ed;
            border-left: 3px solid #1e5799;
            border-radius: 5px;
            padding: 15px;
            margin: 20px 0;
        }
        
        .keterangan-box .keterangan-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 10px;
            font-size: 14pt;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .keterangan-box .keterangan-text {
            font-size: 12pt;
            line-height: 1.6;
            white-space: pre-wrap;
        }
        
        .keterangan-textarea {
            width: 100%;
            min-height: 100px;
            padding: 10px;
            border: 1px solid #ced4da;
            border-radius: 4px;
            font-family: inherit;
            font-size: 12pt;
            line-height: 1.6;
            resize: vertical;
        }
        
        .edit-btn, .save-btn, .cancel-btn {
            padding: 5px 10px;
            font-size: 10pt;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            margin-left: 5px;
        }
        
        .edit-btn {
            background-color: #17a2b8;
            color: white;
        }
        
        .edit-btn:hover {
            background-color: #138496;
        }
        
        .save-btn {
            background-color: #28a745;
            color: white;
        }
        
        .save-btn:hover {
            background-color: #218838;
        }
        
        .cancel-btn {
            background-color: #6c757d;
            color: white;
        }
        
        .cancel-btn:hover {
            background-color: #5a6268;
        }
        
        .edit-mode {
            display: none;
        }
        
        .view-mode {
            display: block;
        }
        
        /* EMPTY MESSAGE */
        .empty-message {
            text-align: center;
            padding: 30px;
            color: #666;
        }
        
        .empty-message h3 {
            margin-bottom: 10px;
            color: #1e5799;
        }
        
        /* FOOTER */
        .footer {
            padding: 15px 20px;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .footer-info {
            font-size: 10pt;
            color: #666;
        }
        
        /* TOMBOL TUTUP KHUSUS UNTUK POPUP */
        .popup-close-container {
            padding: 15px 20px;
            text-align: center;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
        }
        
        .popup-close-btn {
            padding: 8px 16px;
            background-color: #6c757d;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12pt;
        }
        
        .popup-close-btn:hover {
            background-color: #5a6268;
        }
        
        /* NOTIFICATION */
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 15px 20px;
            border-radius: 5px;
            color: white;
            font-weight: 500;
            z-index: 1000;
            display: none;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .notification.success {
            background-color: #28a745;
        }
        
        .notification.error {
            background-color: #dc3545;
        }
        
        /* STYLE KHUSUS UNTUK TAMPILAN DI POPUP */
        body.popup-mode {
            padding: 10px;
            background: white;
        }
        
        .popup-mode .container {
            box-shadow: none;
            border-radius: 0;
        }
    </style>
</head>
<body class="popup-mode">
    <div class="container">
        <div class="header">
            <h1>HASIL SCREENING SRQ-29</h1>
            <h2>Self Reporting Questionnaire 29</h2>
        </div>
        
        <div class="patient-info">
            <div class="patient-info-grid">
                <div class="patient-info-item">
                    <div class="info-label">Nama</div>
                    <div class="info-value"><?= htmlspecialchars($nama_pasien) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">No. RM</div>
                    <div class="info-value"><?= htmlspecialchars($no_rekam_medis) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Umur/Jenis Kelamin</div>
                    <div class="info-value"><?= htmlspecialchars($umur) ?> / <?= htmlspecialchars($jenis_kelamin) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal MCU</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($registrasi['tanggal'])) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Instansi/Perusahaan</div>
                    <div class="info-value"><?= htmlspecialchars($perusahaan) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal Screening</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($data_srq['tanggal_screening'])) ?></div>
                </div>
            </div>
        </div>
        
        <div class="content">
            <?php if (!$has_srq_data): ?>
                <div class="empty-message">
                    <h3>Belum Ada Data Hasil Screening SRQ-29</h3>
                    <p>Data hasil screening SRQ-29 untuk pasien ini belum tersedia.</p>
                </div>
            <?php else: ?>
                <div class="section-title">RINGKASAN HASIL SCREENING</div>
                
                <div class="score-summary">
                    <div class="score-item">
                        <div class="score-label">Total Skor</div>
                        <div class="score-value">
                            <?= htmlspecialchars($data_srq['total_score']) ?>
                            <?php
                            $score = $data_srq['total_score'] ?? 0;
                            $interpretasi = $data_srq['interpretasi'] ?? '';
                            if (empty($interpretasi)) {
                                if ($score >= 6) {
                                    $interpretasi = 'Risiko Tinggi';
                                    $score_class = 'score-high';
                                } elseif ($score >= 3) {
                                    $interpretasi = 'Risiko Sedang';
                                    $score_class = 'score-medium';
                                } else {
                                    $interpretasi = 'Risiko Rendah';
                                    $score_class = 'score-low';
                                }
                            } else {
                                $score_class = ($interpretasi == 'Risiko Tinggi') ? 'score-high' : 
                                              (($interpretasi == 'Risiko Sedang') ? 'score-medium' : 'score-low');
                            }
                            ?>
                            <span class="score-badge <?= $score_class ?>"><?= htmlspecialchars($interpretasi) ?></span>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Jawaban "Ya"</div>
                        <div class="score-value">
                            <?php
                            $yes_count = 0;
                            for ($i = 1; $i <= 29; $i++) {
                                if (($data_srq["q{$i}"] ?? 'T') == 'Y') {
                                    $yes_count++;
                                }
                            }
                            echo $yes_count . ' dari 29 pertanyaan';
                            ?>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Dokter Pemeriksa</div>
                        <div class="score-value"><?= htmlspecialchars($data_srq['nama_dokter']) ?></div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Interpretasi Skor</div>
                        <div class="score-value">
                            <small>
                                0-2: Risiko Rendah<br>
                                3-5: Risiko Sedang<br>
                                6+: Risiko Tinggi
                            </small>
                        </div>
                    </div>
                </div>
                
                <div class="section-title">DAFTAR PERTANYAAN DAN JAWABAN</div>
                
                <div class="questions-grid">
                    <?php for ($i = 1; $i <= 29; $i++): 
                        $answer = $data_srq["q{$i}"] ?? 'T';
                        $is_yes = $answer === 'Y';
                        $question_text = $questions[$i] ?? "Pertanyaan $i";
                    ?>
                    <div class="question-row">
                        <div class="question-number"><?= $i ?></div>
                        <div class="question-text"><?= htmlspecialchars($question_text) ?></div>
                        <div class="answer-indicator">
                            <?php if ($is_yes): ?>
                                <span class="answer-yes"><i class="fas fa-check-circle"></i> Ya</span>
                            <?php else: ?>
                                <span class="answer-no"><i class="fas fa-times-circle"></i> Tidak</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endfor; ?>
                </div>
                
                <div class="keterangan-box">
                    <div class="keterangan-label">
                        KETERANGAN / KESIMPULAN
                        <div class="view-mode">
                            <button class="edit-btn" onclick="editKeterangan()">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                        </div>
                        <div class="edit-mode">
                            <button class="save-btn" onclick="saveKeterangan()">
                                <i class="fas fa-save"></i> Simpan
                            </button>
                            <button class="cancel-btn" onclick="cancelEdit()">
                                <i class="fas fa-times"></i> Batal
                            </button>
                        </div>
                    </div>
                    <div class="keterangan-text view-mode" id="keteranganText"><?= htmlspecialchars($data_srq['keterangan']) ?></div>
                    <textarea class="keterangan-textarea edit-mode" id="keteranganTextarea"><?= htmlspecialchars($data_srq['keterangan']) ?></textarea>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="footer">
            <div class="footer-info">
                Dokter Pemeriksa: <?= htmlspecialchars($data_srq['nama_dokter']) ?>
            </div>
        </div>
        
        <!-- TOMBOL TUTUP KHUSUS UNTUK POPUP -->
        <div class="popup-close-container">
            <button onclick="closePopup()" class="popup-close-btn">
                <i class="fas fa-times mr-1"></i> Tutup Pemeriksaan
            </button>
        </div>
    </div>
    
    <div class="notification" id="notification"></div>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        let originalKeterangan = '';
        
        function editKeterangan() {
            originalKeterangan = $('#keteranganText').text();
            $('#keteranganText').hide();
            $('.view-mode').hide();
            $('#keteranganTextarea').show();
            $('.edit-mode').show();
            $('#keteranganTextarea').focus();
        }
        
        function cancelEdit() {
            $('#keteranganTextarea').val(originalKeterangan);
            $('#keteranganTextarea').hide();
            $('.edit-mode').hide();
            $('#keteranganText').show();
            $('.view-mode').show();
        }
        
        function saveKeterangan() {
            const keterangan = $('#keteranganTextarea').val();
            const srqId = <?= $data_srq['id'] ?>;
            
            $.ajax({
                url: 'update_srq_keterangan.php',
                type: 'POST',
                data: {
                    srq_id: srqId,
                    keterangan: keterangan
                },
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        $('#keteranganText').text(keterangan);
                        $('#keteranganTextarea').hide();
                        $('.edit-mode').hide();
                        $('#keteranganText').show();
                        $('.view-mode').show();
                        showNotification('Keterangan berhasil diperbarui', 'success');
                    } else {
                        showNotification('Gagal memperbarui keterangan: ' + response.message, 'error');
                    }
                },
                error: function() {
                    showNotification('Terjadi kesalahan saat memperbarui keterangan', 'error');
                }
            });
        }
        
        function showNotification(message, type) {
            const notification = $('#notification');
            notification.text(message);
            notification.removeClass('success error').addClass(type);
            notification.fadeIn();
            
            setTimeout(function() {
                notification.fadeOut();
            }, 3000);
        }
        
        // Handle Enter key in textarea
        $('#keteranganTextarea').on('keydown', function(e) {
            if (e.ctrlKey && e.keyCode === 13) {
                e.preventDefault();
                saveKeterangan();
            }
        });
        
        // Fungsi untuk menutup popup (komunikasi dengan parent window)
        function closePopup() {
            if (window.parent && window.parent.closePopup) {
                window.parent.closePopup();
            } else {
                // Fallback jika diakses langsung
                window.close();
            }
        }
        
        // Deteksi jika diakses dalam iframe
        if (window !== window.top) {
            // Diakses dalam iframe, sembunyikan tombol close default
            $('.popup-close-container').show();
        } else {
            // Diakses langsung, sembunyikan tombol close popup
            $('.popup-close-container').hide();
        }
    </script>
</body>
</html><?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include '../conf/koneksi.php';

// Ambil parameter yang dibutuhkan
$registrasi_mcu_id = $_GET['registrasi_mcu_id'] ?? null;
$no_rkm_medis = $_GET['no_rkm_medis'] ?? null;

// Validasi parameter
if (empty($registrasi_mcu_id) || empty($no_rkm_medis)) {
    die('<div class="alert alert-danger">ID Registrasi MCU tidak valid</div>');
}

try {
    // Get registration and patient data
    $query_registrasi = $koneksi->query("
        SELECT r.*, p.*, 
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE r.id = '$registrasi_mcu_id'
        LIMIT 1
    ");
    
    if (!$query_registrasi) {
        throw new Exception("Error query registrasi");
    }
    
    if ($query_registrasi->num_rows === 0) {
        throw new Exception("Data registrasi tidak ditemukan");
    }
    
    $registrasi = $query_registrasi->fetch_assoc();
    $pasien = $registrasi;
    $no_rekam_medis = $registrasi['no_rkm_medis'] ?? 'N/A';
    $nama_pasien = $registrasi['nm_pasien'] ?? 'N/A';
    $jenis_kelamin = ($registrasi['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
    $umur = ($registrasi['umur'] ?? '0') . ' tahun';
    $perusahaan = !empty($registrasi['perusahaan']) ? $registrasi['perusahaan'] : '-';

    // Get SRQ-29 results for this registration
    $query_srq = $koneksi->query("
        SELECT s.*, d.nama as nama_dokter
        FROM srq29 s
        LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
        WHERE s.registrasi_mcu_id = '$registrasi_mcu_id'
        LIMIT 1
    ");

    if (!$query_srq) {
        throw new Exception("Error query SRQ-29");
    }

    if ($query_srq->num_rows === 0) {
        // Jika tidak ada hasil SRQ-29, tetap tampilkan data pasien dengan pesan
        $data_srq = [
            'id' => 0,
            'tanggal_screening' => date('Y-m-d'),
            'total_score' => 0,
            'interpretasi' => '',
            'keterangan' => '',
            'nama_dokter' => 'Dokter Pemeriksa'
        ];
        $has_srq_data = false;
        
        // Inisialisasi array jawaban kosong
        for ($i = 1; $i <= 29; $i++) {
            $data_srq["q{$i}"] = 'T';
        }
    } else {
        $data_srq = $query_srq->fetch_assoc();
        $has_srq_data = true;
    }

} catch (Exception $e) {
    exit('<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>');
}

// Daftar pertanyaan SRQ-29
$questions = [
    1 => "Apakah Anda sering merasa sakit kepala?",
    2 => "Apakah nafsu makan Anda buruk?",
    3 => "Apakah tidur Anda tidak nyenyak?",
    4 => "Apakah Anda mudah ketakutan?",
    5 => "Apakah tangan Anda gemetar?",
    6 => "Apakah Anda merasa gugup, tegang, atau cemas?",
    7 => "Apakah pencernaan Anda terganggu?",
    8 => "Apakah Anda sulit berpikir jernih?",
    9 => "Apakah Anda merasa tidak bahagia?",
    10 => "Apakah Anda lebih banyak menangis daripada biasanya?",
    11 => "Apakah Anda sulit menikmati kegiatan sehari-hari?",
    12 => "Apakah Anda sulit mengambil keputusan?",
    13 => "Apakah pekerjaan sehari-hari Anda terbengkalai?",
    14 => "Apakah Anda tidak mampu berperan dalam kehidupan?",
    15 => "Apakah Anda kehilangan minat terhadap berbagai hal?",
    16 => "Apakah Anda merasa tidak berharga?",
    17 => "Apakah Anda pernah berpikir untuk mengakhiri hidup?",
    18 => "Apakah Anda merasa lelah sepanjang waktu?",
    19 => "Apakah Anda merasa tidak nyaman pada perut?",
    20 => "Apakah Anda mudah lelah?",
    21 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain untuk meringankan perasaan tersebut?",
    22 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain lebih banyak dari biasanya?",
    23 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang penggunaan obat penenang, obat tidur, analgesik, atau obat lain tersebut?",
    24 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    25 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol (bir, anggur, minuman keras)?",
    26 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol lebih banyak dari biasanya?",
    27 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?",
    28 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    29 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?"
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hasil Screening SRQ-29 - <?= htmlspecialchars($nama_pasien) ?> (<?= htmlspecialchars($no_rekam_medis) ?>)</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* RESET STYLE */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', 'Helvetica Neue', Arial, sans-serif;
            font-size: 12pt;
            width: 100%;
            margin: 0;
            padding: 20px;
            line-height: 1.5;
            color: #333;
            background: #f5f5f5;
        }
        
        /* KONTAINER UTAMA */
        .container {
            width: 100%;
            max-width: 1000px;
            margin: 0 auto;
            padding: 0;
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        /* HEADER */
        .header {
            width: 100%;
            padding: 20px;
            background-color: #1e5799;
            color: white;
            text-align: center;
        }
        
        .header h1 {
            font-size: 20pt;
            margin-bottom: 5px;
            font-weight: 600;
        }
        
        .header h2 {
            font-size: 14pt;
            font-weight: 400;
            opacity: 0.9;
        }
        
        /* INFORMASI PASIEN */
        .patient-info {
            padding: 20px;
            background-color: #f8f9fa;
            border-bottom: 1px solid #e1e8ed;
        }
        
        .patient-info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }
        
        .patient-info-item {
            display: flex;
            margin-bottom: 5px;
        }
        
        .info-label {
            font-weight: 600;
            width: 40%;
            color: #555;
        }
        
        .info-value {
            width: 60%;
            font-weight: 500;
        }
        
        /* CONTENT */
        .content {
            padding: 20px;
        }
        
        /* SECTION TITLE */
        .section-title {
            margin-top: 20px;
            margin-bottom: 15px;
            font-size: 16pt;
            font-weight: 600;
            color: #1e5799;
            border-bottom: 2px solid #1e5799;
            padding-bottom: 5px;
        }
        
        /* SCORE SUMMARY */
        .score-summary {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .score-item {
            background-color: #f8f9fa;
            border-radius: 5px;
            padding: 15px;
            border-left: 3px solid #1e5799;
        }
        
        .score-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 5px;
            font-size: 12pt;
        }
        
        .score-value {
            font-size: 14pt;
            font-weight: 500;
        }
        
        .score-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-weight: bold;
            color: white;
            margin-left: 10px;
        }
        
        .score-low {
            background-color: #28a745;
        }
        
        .score-medium {
            background-color: #ffc107;
            color: #212529;
        }
        
        .score-high {
            background-color: #dc3545;
        }
        
        /* QUESTIONS GRID */
        .questions-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .question-row {
            display: flex;
            align-items: center;
            padding: 10px 15px;
            background-color: #f8f9fa;
            border-radius: 5px;
            border-left: 3px solid #1e5799;
        }
        
        .question-number {
            width: 30px;
            height: 30px;
            background-color: #1e5799;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 15px;
            flex-shrink: 0;
        }
        
        .question-text {
            flex: 1;
            font-weight: 500;
            color: #333;
        }
        
        .answer-indicator {
            margin-left: 15px;
            flex-shrink: 0;
        }
        
        .answer-yes {
            color: #dc3545;
            font-weight: bold;
        }
        
        .answer-no {
            color: #28a745;
            font-weight: bold;
        }
        
        /* KETERANGAN BOX */
        .keterangan-box {
            background-color: #f8f9fa;
            border: 1px solid #e1e8ed;
            border-left: 3px solid #1e5799;
            border-radius: 5px;
            padding: 15px;
            margin: 20px 0;
        }
        
        .keterangan-box .keterangan-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 10px;
            font-size: 14pt;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .keterangan-box .keterangan-text {
            font-size: 12pt;
            line-height: 1.6;
            white-space: pre-wrap;
        }
        
        .keterangan-textarea {
            width: 100%;
            min-height: 100px;
            padding: 10px;
            border: 1px solid #ced4da;
            border-radius: 4px;
            font-family: inherit;
            font-size: 12pt;
            line-height: 1.6;
            resize: vertical;
        }
        
        .edit-btn, .save-btn, .cancel-btn {
            padding: 5px 10px;
            font-size: 10pt;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            margin-left: 5px;
        }
        
        .edit-btn {
            background-color: #17a2b8;
            color: white;
        }
        
        .edit-btn:hover {
            background-color: #138496;
        }
        
        .save-btn {
            background-color: #28a745;
            color: white;
        }
        
        .save-btn:hover {
            background-color: #218838;
        }
        
        .cancel-btn {
            background-color: #6c757d;
            color: white;
        }
        
        .cancel-btn:hover {
            background-color: #5a6268;
        }
        
        .edit-mode {
            display: none;
        }
        
        .view-mode {
            display: block;
        }
        
        /* EMPTY MESSAGE */
        .empty-message {
            text-align: center;
            padding: 30px;
            color: #666;
        }
        
        .empty-message h3 {
            margin-bottom: 10px;
            color: #1e5799;
        }
        
        /* FOOTER */
        .footer {
            padding: 15px 20px;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .footer-info {
            font-size: 10pt;
            color: #666;
        }
        
        /* TOMBOL TUTUP KHUSUS UNTUK POPUP */
        .popup-close-container {
            padding: 15px 20px;
            text-align: center;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
        }
        
        .popup-close-btn {
            padding: 8px 16px;
            background-color: #6c757d;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12pt;
        }
        
        .popup-close-btn:hover {
            background-color: #5a6268;
        }
        
        /* NOTIFICATION */
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 15px 20px;
            border-radius: 5px;
            color: white;
            font-weight: 500;
            z-index: 1000;
            display: none;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .notification.success {
            background-color: #28a745;
        }
        
        .notification.error {
            background-color: #dc3545;
        }
        
        /* STYLE KHUSUS UNTUK TAMPILAN DI POPUP */
        body.popup-mode {
            padding: 10px;
            background: white;
        }
        
        .popup-mode .container {
            box-shadow: none;
            border-radius: 0;
        }
    </style>
</head>
<body class="popup-mode">
    <div class="container">
        <div class="header">
            <h1>HASIL SCREENING SRQ-29</h1>
            <h2>Self Reporting Questionnaire 29</h2>
        </div>
        
        <div class="patient-info">
            <div class="patient-info-grid">
                <div class="patient-info-item">
                    <div class="info-label">Nama</div>
                    <div class="info-value"><?= htmlspecialchars($nama_pasien) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">No. RM</div>
                    <div class="info-value"><?= htmlspecialchars($no_rekam_medis) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Umur/Jenis Kelamin</div>
                    <div class="info-value"><?= htmlspecialchars($umur) ?> / <?= htmlspecialchars($jenis_kelamin) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal MCU</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($registrasi['tanggal'])) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Instansi/Perusahaan</div>
                    <div class="info-value"><?= htmlspecialchars($perusahaan) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal Screening</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($data_srq['tanggal_screening'])) ?></div>
                </div>
            </div>
        </div>
        
        <div class="content">
            <?php if (!$has_srq_data): ?>
                <div class="empty-message">
                    <h3>Belum Ada Data Hasil Screening SRQ-29</h3>
                    <p>Data hasil screening SRQ-29 untuk pasien ini belum tersedia.</p>
                </div>
            <?php else: ?>
                <div class="section-title">RINGKASAN HASIL SCREENING</div>
                
                <div class="score-summary">
                    <div class="score-item">
                        <div class="score-label">Total Skor</div>
                        <div class="score-value">
                            <?= htmlspecialchars($data_srq['total_score']) ?>
                            <?php
                            $score = $data_srq['total_score'] ?? 0;
                            $interpretasi = $data_srq['interpretasi'] ?? '';
                            if (empty($interpretasi)) {
                                if ($score >= 6) {
                                    $interpretasi = 'Risiko Tinggi';
                                    $score_class = 'score-high';
                                } elseif ($score >= 3) {
                                    $interpretasi = 'Risiko Sedang';
                                    $score_class = 'score-medium';
                                } else {
                                    $interpretasi = 'Risiko Rendah';
                                    $score_class = 'score-low';
                                }
                            } else {
                                $score_class = ($interpretasi == 'Risiko Tinggi') ? 'score-high' : 
                                              (($interpretasi == 'Risiko Sedang') ? 'score-medium' : 'score-low');
                            }
                            ?>
                            <span class="score-badge <?= $score_class ?>"><?= htmlspecialchars($interpretasi) ?></span>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Jawaban "Ya"</div>
                        <div class="score-value">
                            <?php
                            $yes_count = 0;
                            for ($i = 1; $i <= 29; $i++) {
                                if (($data_srq["q{$i}"] ?? 'T') == 'Y') {
                                    $yes_count++;
                                }
                            }
                            echo $yes_count . ' dari 29 pertanyaan';
                            ?>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Dokter Pemeriksa</div>
                        <div class="score-value"><?= htmlspecialchars($data_srq['nama_dokter']) ?></div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Interpretasi Skor</div>
                        <div class="score-value">
                            <small>
                                0-2: Risiko Rendah<br>
                                3-5: Risiko Sedang<br>
                                6+: Risiko Tinggi
                            </small>
                        </div>
                    </div>
                </div>
                
                <div class="section-title">DAFTAR PERTANYAAN DAN JAWABAN</div>
                
                <div class="questions-grid">
                    <?php for ($i = 1; $i <= 29; $i++): 
                        $answer = $data_srq["q{$i}"] ?? 'T';
                        $is_yes = $answer === 'Y';
                        $question_text = $questions[$i] ?? "Pertanyaan $i";
                    ?>
                    <div class="question-row">
                        <div class="question-number"><?= $i ?></div>
                        <div class="question-text"><?= htmlspecialchars($question_text) ?></div>
                        <div class="answer-indicator">
                            <?php if ($is_yes): ?>
                                <span class="answer-yes"><i class="fas fa-check-circle"></i> Ya</span>
                            <?php else: ?>
                                <span class="answer-no"><i class="fas fa-times-circle"></i> Tidak</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endfor; ?>
                </div>
                
                <div class="keterangan-box">
                    <div class="keterangan-label">
                        KETERANGAN / KESIMPULAN
                        <div class="view-mode">
                            <button class="edit-btn" onclick="editKeterangan()">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                        </div>
                        <div class="edit-mode">
                            <button class="save-btn" onclick="saveKeterangan()">
                                <i class="fas fa-save"></i> Simpan
                            </button>
                            <button class="cancel-btn" onclick="cancelEdit()">
                                <i class="fas fa-times"></i> Batal
                            </button>
                        </div>
                    </div>
                    <div class="keterangan-text view-mode" id="keteranganText"><?= htmlspecialchars($data_srq['keterangan']) ?></div>
                    <textarea class="keterangan-textarea edit-mode" id="keteranganTextarea"><?= htmlspecialchars($data_srq['keterangan']) ?></textarea>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="footer">
            <div class="footer-info">
                Dokter Pemeriksa: <?= htmlspecialchars($data_srq['nama_dokter']) ?>
            </div>
        </div>
        
        <!-- TOMBOL TUTUP KHUSUS UNTUK POPUP -->
        <div class="popup-close-container">
            <button onclick="closePopup()" class="popup-close-btn">
                <i class="fas fa-times mr-1"></i> Tutup Pemeriksaan
            </button>
        </div>
    </div>
    
    <div class="notification" id="notification"></div>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        let originalKeterangan = '';
        
        function editKeterangan() {
            originalKeterangan = $('#keteranganText').text();
            $('#keteranganText').hide();
            $('.view-mode').hide();
            $('#keteranganTextarea').show();
            $('.edit-mode').show();
            $('#keteranganTextarea').focus();
        }
        
        function cancelEdit() {
            $('#keteranganTextarea').val(originalKeterangan);
            $('#keteranganTextarea').hide();
            $('.edit-mode').hide();
            $('#keteranganText').show();
            $('.view-mode').show();
        }
        
        function saveKeterangan() {
            const keterangan = $('#keteranganTextarea').val();
            const srqId = <?= $data_srq['id'] ?>;
            
            $.ajax({
                url: 'update_srq_keterangan.php',
                type: 'POST',
                data: {
                    srq_id: srqId,
                    keterangan: keterangan
                },
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        $('#keteranganText').text(keterangan);
                        $('#keteranganTextarea').hide();
                        $('.edit-mode').hide();
                        $('#keteranganText').show();
                        $('.view-mode').show();
                        showNotification('Keterangan berhasil diperbarui', 'success');
                    } else {
                        showNotification('Gagal memperbarui keterangan: ' + response.message, 'error');
                    }
                },
                error: function() {
                    showNotification('Terjadi kesalahan saat memperbarui keterangan', 'error');
                }
            });
        }
        
        function showNotification(message, type) {
            const notification = $('#notification');
            notification.text(message);
            notification.removeClass('success error').addClass(type);
            notification.fadeIn();
            
            setTimeout(function() {
                notification.fadeOut();
            }, 3000);
        }
        
        // Handle Enter key in textarea
        $('#keteranganTextarea').on('keydown', function(e) {
            if (e.ctrlKey && e.keyCode === 13) {
                e.preventDefault();
                saveKeterangan();
            }
        });
        
        // Fungsi untuk menutup popup (komunikasi dengan parent window)
        function closePopup() {
            if (window.parent && window.parent.closePopup) {
                window.parent.closePopup();
            } else {
                // Fallback jika diakses langsung
                window.close();
            }
        }
        
        // Deteksi jika diakses dalam iframe
        if (window !== window.top) {
            // Diakses dalam iframe, sembunyikan tombol close default
            $('.popup-close-container').show();
        } else {
            // Diakses langsung, sembunyikan tombol close popup
            $('.popup-close-container').hide();
        }
    </script>
</body>
</html><?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include '../conf/koneksi.php';

// Ambil parameter yang dibutuhkan
$registrasi_mcu_id = $_GET['registrasi_mcu_id'] ?? null;
$no_rkm_medis = $_GET['no_rkm_medis'] ?? null;

// Validasi parameter
if (empty($registrasi_mcu_id) || empty($no_rkm_medis)) {
    die('<div class="alert alert-danger">ID Registrasi MCU tidak valid</div>');
}

try {
    // Get registration and patient data
    $query_registrasi = $koneksi->query("
        SELECT r.*, p.*, 
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE r.id = '$registrasi_mcu_id'
        LIMIT 1
    ");
    
    if (!$query_registrasi) {
        throw new Exception("Error query registrasi");
    }
    
    if ($query_registrasi->num_rows === 0) {
        throw new Exception("Data registrasi tidak ditemukan");
    }
    
    $registrasi = $query_registrasi->fetch_assoc();
    $pasien = $registrasi;
    $no_rekam_medis = $registrasi['no_rkm_medis'] ?? 'N/A';
    $nama_pasien = $registrasi['nm_pasien'] ?? 'N/A';
    $jenis_kelamin = ($registrasi['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
    $umur = ($registrasi['umur'] ?? '0') . ' tahun';
    $perusahaan = !empty($registrasi['perusahaan']) ? $registrasi['perusahaan'] : '-';

    // Get SRQ-29 results for this registration
    $query_srq = $koneksi->query("
        SELECT s.*, d.nama as nama_dokter
        FROM srq29 s
        LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
        WHERE s.registrasi_mcu_id = '$registrasi_mcu_id'
        LIMIT 1
    ");

    if (!$query_srq) {
        throw new Exception("Error query SRQ-29");
    }

    if ($query_srq->num_rows === 0) {
        // Jika tidak ada hasil SRQ-29, tetap tampilkan data pasien dengan pesan
        $data_srq = [
            'id' => 0,
            'tanggal_screening' => date('Y-m-d'),
            'total_score' => 0,
            'interpretasi' => '',
            'keterangan' => '',
            'nama_dokter' => 'Dokter Pemeriksa'
        ];
        $has_srq_data = false;
        
        // Inisialisasi array jawaban kosong
        for ($i = 1; $i <= 29; $i++) {
            $data_srq["q{$i}"] = 'T';
        }
    } else {
        $data_srq = $query_srq->fetch_assoc();
        $has_srq_data = true;
    }

} catch (Exception $e) {
    exit('<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>');
}

// Daftar pertanyaan SRQ-29
$questions = [
    1 => "Apakah Anda sering merasa sakit kepala?",
    2 => "Apakah nafsu makan Anda buruk?",
    3 => "Apakah tidur Anda tidak nyenyak?",
    4 => "Apakah Anda mudah ketakutan?",
    5 => "Apakah tangan Anda gemetar?",
    6 => "Apakah Anda merasa gugup, tegang, atau cemas?",
    7 => "Apakah pencernaan Anda terganggu?",
    8 => "Apakah Anda sulit berpikir jernih?",
    9 => "Apakah Anda merasa tidak bahagia?",
    10 => "Apakah Anda lebih banyak menangis daripada biasanya?",
    11 => "Apakah Anda sulit menikmati kegiatan sehari-hari?",
    12 => "Apakah Anda sulit mengambil keputusan?",
    13 => "Apakah pekerjaan sehari-hari Anda terbengkalai?",
    14 => "Apakah Anda tidak mampu berperan dalam kehidupan?",
    15 => "Apakah Anda kehilangan minat terhadap berbagai hal?",
    16 => "Apakah Anda merasa tidak berharga?",
    17 => "Apakah Anda pernah berpikir untuk mengakhiri hidup?",
    18 => "Apakah Anda merasa lelah sepanjang waktu?",
    19 => "Apakah Anda merasa tidak nyaman pada perut?",
    20 => "Apakah Anda mudah lelah?",
    21 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain untuk meringankan perasaan tersebut?",
    22 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain lebih banyak dari biasanya?",
    23 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang penggunaan obat penenang, obat tidur, analgesik, atau obat lain tersebut?",
    24 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    25 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol (bir, anggur, minuman keras)?",
    26 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol lebih banyak dari biasanya?",
    27 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?",
    28 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    29 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?"
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hasil Screening SRQ-29 - <?= htmlspecialchars($nama_pasien) ?> (<?= htmlspecialchars($no_rekam_medis) ?>)</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* RESET STYLE */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', 'Helvetica Neue', Arial, sans-serif;
            font-size: 12pt;
            width: 100%;
            margin: 0;
            padding: 20px;
            line-height: 1.5;
            color: #333;
            background: #f5f5f5;
        }
        
        /* KONTAINER UTAMA */
        .container {
            width: 100%;
            max-width: 1000px;
            margin: 0 auto;
            padding: 0;
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        /* HEADER */
        .header {
            width: 100%;
            padding: 20px;
            background-color: #1e5799;
            color: white;
            text-align: center;
        }
        
        .header h1 {
            font-size: 20pt;
            margin-bottom: 5px;
            font-weight: 600;
        }
        
        .header h2 {
            font-size: 14pt;
            font-weight: 400;
            opacity: 0.9;
        }
        
        /* INFORMASI PASIEN */
        .patient-info {
            padding: 20px;
            background-color: #f8f9fa;
            border-bottom: 1px solid #e1e8ed;
        }
        
        .patient-info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }
        
        .patient-info-item {
            display: flex;
            margin-bottom: 5px;
        }
        
        .info-label {
            font-weight: 600;
            width: 40%;
            color: #555;
        }
        
        .info-value {
            width: 60%;
            font-weight: 500;
        }
        
        /* CONTENT */
        .content {
            padding: 20px;
        }
        
        /* SECTION TITLE */
        .section-title {
            margin-top: 20px;
            margin-bottom: 15px;
            font-size: 16pt;
            font-weight: 600;
            color: #1e5799;
            border-bottom: 2px solid #1e5799;
            padding-bottom: 5px;
        }
        
        /* SCORE SUMMARY */
        .score-summary {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .score-item {
            background-color: #f8f9fa;
            border-radius: 5px;
            padding: 15px;
            border-left: 3px solid #1e5799;
        }
        
        .score-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 5px;
            font-size: 12pt;
        }
        
        .score-value {
            font-size: 14pt;
            font-weight: 500;
        }
        
        .score-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-weight: bold;
            color: white;
            margin-left: 10px;
        }
        
        .score-low {
            background-color: #28a745;
        }
        
        .score-medium {
            background-color: #ffc107;
            color: #212529;
        }
        
        .score-high {
            background-color: #dc3545;
        }
        
        /* QUESTIONS GRID */
        .questions-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .question-row {
            display: flex;
            align-items: center;
            padding: 10px 15px;
            background-color: #f8f9fa;
            border-radius: 5px;
            border-left: 3px solid #1e5799;
        }
        
        .question-number {
            width: 30px;
            height: 30px;
            background-color: #1e5799;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 15px;
            flex-shrink: 0;
        }
        
        .question-text {
            flex: 1;
            font-weight: 500;
            color: #333;
        }
        
        .answer-indicator {
            margin-left: 15px;
            flex-shrink: 0;
        }
        
        .answer-yes {
            color: #dc3545;
            font-weight: bold;
        }
        
        .answer-no {
            color: #28a745;
            font-weight: bold;
        }
        
        /* KETERANGAN BOX */
        .keterangan-box {
            background-color: #f8f9fa;
            border: 1px solid #e1e8ed;
            border-left: 3px solid #1e5799;
            border-radius: 5px;
            padding: 15px;
            margin: 20px 0;
        }
        
        .keterangan-box .keterangan-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 10px;
            font-size: 14pt;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .keterangan-box .keterangan-text {
            font-size: 12pt;
            line-height: 1.6;
            white-space: pre-wrap;
        }
        
        .keterangan-textarea {
            width: 100%;
            min-height: 100px;
            padding: 10px;
            border: 1px solid #ced4da;
            border-radius: 4px;
            font-family: inherit;
            font-size: 12pt;
            line-height: 1.6;
            resize: vertical;
        }
        
        .edit-btn, .save-btn, .cancel-btn {
            padding: 5px 10px;
            font-size: 10pt;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            margin-left: 5px;
        }
        
        .edit-btn {
            background-color: #17a2b8;
            color: white;
        }
        
        .edit-btn:hover {
            background-color: #138496;
        }
        
        .save-btn {
            background-color: #28a745;
            color: white;
        }
        
        .save-btn:hover {
            background-color: #218838;
        }
        
        .cancel-btn {
            background-color: #6c757d;
            color: white;
        }
        
        .cancel-btn:hover {
            background-color: #5a6268;
        }
        
        .edit-mode {
            display: none;
        }
        
        .view-mode {
            display: block;
        }
        
        /* EMPTY MESSAGE */
        .empty-message {
            text-align: center;
            padding: 30px;
            color: #666;
        }
        
        .empty-message h3 {
            margin-bottom: 10px;
            color: #1e5799;
        }
        
        /* FOOTER */
        .footer {
            padding: 15px 20px;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .footer-info {
            font-size: 10pt;
            color: #666;
        }
        
        /* TOMBOL TUTUP KHUSUS UNTUK POPUP */
        .popup-close-container {
            padding: 15px 20px;
            text-align: center;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
        }
        
        .popup-close-btn {
            padding: 8px 16px;
            background-color: #6c757d;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12pt;
        }
        
        .popup-close-btn:hover {
            background-color: #5a6268;
        }
        
        /* NOTIFICATION */
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 15px 20px;
            border-radius: 5px;
            color: white;
            font-weight: 500;
            z-index: 1000;
            display: none;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .notification.success {
            background-color: #28a745;
        }
        
        .notification.error {
            background-color: #dc3545;
        }
        
        /* STYLE KHUSUS UNTUK TAMPILAN DI POPUP */
        body.popup-mode {
            padding: 10px;
            background: white;
        }
        
        .popup-mode .container {
            box-shadow: none;
            border-radius: 0;
        }
    </style>
</head>
<body class="popup-mode">
    <div class="container">
        <div class="header">
            <h1>HASIL SCREENING SRQ-29</h1>
            <h2>Self Reporting Questionnaire 29</h2>
        </div>
        
        <div class="patient-info">
            <div class="patient-info-grid">
                <div class="patient-info-item">
                    <div class="info-label">Nama</div>
                    <div class="info-value"><?= htmlspecialchars($nama_pasien) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">No. RM</div>
                    <div class="info-value"><?= htmlspecialchars($no_rekam_medis) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Umur/Jenis Kelamin</div>
                    <div class="info-value"><?= htmlspecialchars($umur) ?> / <?= htmlspecialchars($jenis_kelamin) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal MCU</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($registrasi['tanggal'])) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Instansi/Perusahaan</div>
                    <div class="info-value"><?= htmlspecialchars($perusahaan) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal Screening</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($data_srq['tanggal_screening'])) ?></div>
                </div>
            </div>
        </div>
        
        <div class="content">
            <?php if (!$has_srq_data): ?>
                <div class="empty-message">
                    <h3>Belum Ada Data Hasil Screening SRQ-29</h3>
                    <p>Data hasil screening SRQ-29 untuk pasien ini belum tersedia.</p>
                </div>
            <?php else: ?>
                <div class="section-title">RINGKASAN HASIL SCREENING</div>
                
                <div class="score-summary">
                    <div class="score-item">
                        <div class="score-label">Total Skor</div>
                        <div class="score-value">
                            <?= htmlspecialchars($data_srq['total_score']) ?>
                            <?php
                            $score = $data_srq['total_score'] ?? 0;
                            $interpretasi = $data_srq['interpretasi'] ?? '';
                            if (empty($interpretasi)) {
                                if ($score >= 6) {
                                    $interpretasi = 'Risiko Tinggi';
                                    $score_class = 'score-high';
                                } elseif ($score >= 3) {
                                    $interpretasi = 'Risiko Sedang';
                                    $score_class = 'score-medium';
                                } else {
                                    $interpretasi = 'Risiko Rendah';
                                    $score_class = 'score-low';
                                }
                            } else {
                                $score_class = ($interpretasi == 'Risiko Tinggi') ? 'score-high' : 
                                              (($interpretasi == 'Risiko Sedang') ? 'score-medium' : 'score-low');
                            }
                            ?>
                            <span class="score-badge <?= $score_class ?>"><?= htmlspecialchars($interpretasi) ?></span>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Jawaban "Ya"</div>
                        <div class="score-value">
                            <?php
                            $yes_count = 0;
                            for ($i = 1; $i <= 29; $i++) {
                                if (($data_srq["q{$i}"] ?? 'T') == 'Y') {
                                    $yes_count++;
                                }
                            }
                            echo $yes_count . ' dari 29 pertanyaan';
                            ?>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Dokter Pemeriksa</div>
                        <div class="score-value"><?= htmlspecialchars($data_srq['nama_dokter']) ?></div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Interpretasi Skor</div>
                        <div class="score-value">
                            <small>
                                0-2: Risiko Rendah<br>
                                3-5: Risiko Sedang<br>
                                6+: Risiko Tinggi
                            </small>
                        </div>
                    </div>
                </div>
                
                <div class="section-title">DAFTAR PERTANYAAN DAN JAWABAN</div>
                
                <div class="questions-grid">
                    <?php for ($i = 1; $i <= 29; $i++): 
                        $answer = $data_srq["q{$i}"] ?? 'T';
                        $is_yes = $answer === 'Y';
                        $question_text = $questions[$i] ?? "Pertanyaan $i";
                    ?>
                    <div class="question-row">
                        <div class="question-number"><?= $i ?></div>
                        <div class="question-text"><?= htmlspecialchars($question_text) ?></div>
                        <div class="answer-indicator">
                            <?php if ($is_yes): ?>
                                <span class="answer-yes"><i class="fas fa-check-circle"></i> Ya</span>
                            <?php else: ?>
                                <span class="answer-no"><i class="fas fa-times-circle"></i> Tidak</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endfor; ?>
                </div>
                
                <div class="keterangan-box">
                    <div class="keterangan-label">
                        KETERANGAN / KESIMPULAN
                        <div class="view-mode">
                            <button class="edit-btn" onclick="editKeterangan()">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                        </div>
                        <div class="edit-mode">
                            <button class="save-btn" onclick="saveKeterangan()">
                                <i class="fas fa-save"></i> Simpan
                            </button>
                            <button class="cancel-btn" onclick="cancelEdit()">
                                <i class="fas fa-times"></i> Batal
                            </button>
                        </div>
                    </div>
                    <div class="keterangan-text view-mode" id="keteranganText"><?= htmlspecialchars($data_srq['keterangan']) ?></div>
                    <textarea class="keterangan-textarea edit-mode" id="keteranganTextarea"><?= htmlspecialchars($data_srq['keterangan']) ?></textarea>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="footer">
            <div class="footer-info">
                Dokter Pemeriksa: <?= htmlspecialchars($data_srq['nama_dokter']) ?>
            </div>
        </div>
        
        <!-- TOMBOL TUTUP KHUSUS UNTUK POPUP -->
        <div class="popup-close-container">
            <button onclick="closePopup()" class="popup-close-btn">
                <i class="fas fa-times mr-1"></i> Tutup Pemeriksaan
            </button>
        </div>
    </div>
    
    <div class="notification" id="notification"></div>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        let originalKeterangan = '';
        
        function editKeterangan() {
            originalKeterangan = $('#keteranganText').text();
            $('#keteranganText').hide();
            $('.view-mode').hide();
            $('#keteranganTextarea').show();
            $('.edit-mode').show();
            $('#keteranganTextarea').focus();
        }
        
        function cancelEdit() {
            $('#keteranganTextarea').val(originalKeterangan);
            $('#keteranganTextarea').hide();
            $('.edit-mode').hide();
            $('#keteranganText').show();
            $('.view-mode').show();
        }
        
        function saveKeterangan() {
            const keterangan = $('#keteranganTextarea').val();
            const srqId = <?= $data_srq['id'] ?>;
            
            $.ajax({
                url: 'update_srq_keterangan.php',
                type: 'POST',
                data: {
                    srq_id: srqId,
                    keterangan: keterangan
                },
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        $('#keteranganText').text(keterangan);
                        $('#keteranganTextarea').hide();
                        $('.edit-mode').hide();
                        $('#keteranganText').show();
                        $('.view-mode').show();
                        showNotification('Keterangan berhasil diperbarui', 'success');
                    } else {
                        showNotification('Gagal memperbarui keterangan: ' + response.message, 'error');
                    }
                },
                error: function() {
                    showNotification('Terjadi kesalahan saat memperbarui keterangan', 'error');
                }
            });
        }
        
        function showNotification(message, type) {
            const notification = $('#notification');
            notification.text(message);
            notification.removeClass('success error').addClass(type);
            notification.fadeIn();
            
            setTimeout(function() {
                notification.fadeOut();
            }, 3000);
        }
        
        // Handle Enter key in textarea
        $('#keteranganTextarea').on('keydown', function(e) {
            if (e.ctrlKey && e.keyCode === 13) {
                e.preventDefault();
                saveKeterangan();
            }
        });
        
        // Fungsi untuk menutup popup (komunikasi dengan parent window)
        function closePopup() {
            if (window.parent && window.parent.closePopup) {
                window.parent.closePopup();
            } else {
                // Fallback jika diakses langsung
                window.close();
            }
        }
        
        // Deteksi jika diakses dalam iframe
        if (window !== window.top) {
            // Diakses dalam iframe, sembunyikan tombol close default
            $('.popup-close-container').show();
        } else {
            // Diakses langsung, sembunyikan tombol close popup
            $('.popup-close-container').hide();
        }
    </script>
</body>
</html><?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include '../conf/koneksi.php';

// Ambil parameter yang dibutuhkan
$registrasi_mcu_id = $_GET['registrasi_mcu_id'] ?? null;
$no_rkm_medis = $_GET['no_rkm_medis'] ?? null;

// Validasi parameter
if (empty($registrasi_mcu_id) || empty($no_rkm_medis)) {
    die('<div class="alert alert-danger">ID Registrasi MCU tidak valid</div>');
}

try {
    // Get registration and patient data
    $query_registrasi = $koneksi->query("
        SELECT r.*, p.*, 
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE r.id = '$registrasi_mcu_id'
        LIMIT 1
    ");
    
    if (!$query_registrasi) {
        throw new Exception("Error query registrasi");
    }
    
    if ($query_registrasi->num_rows === 0) {
        throw new Exception("Data registrasi tidak ditemukan");
    }
    
    $registrasi = $query_registrasi->fetch_assoc();
    $pasien = $registrasi;
    $no_rekam_medis = $registrasi['no_rkm_medis'] ?? 'N/A';
    $nama_pasien = $registrasi['nm_pasien'] ?? 'N/A';
    $jenis_kelamin = ($registrasi['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
    $umur = ($registrasi['umur'] ?? '0') . ' tahun';
    $perusahaan = !empty($registrasi['perusahaan']) ? $registrasi['perusahaan'] : '-';

    // Get SRQ-29 results for this registration
    $query_srq = $koneksi->query("
        SELECT s.*, d.nama as nama_dokter
        FROM srq29 s
        LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
        WHERE s.registrasi_mcu_id = '$registrasi_mcu_id'
        LIMIT 1
    ");

    if (!$query_srq) {
        throw new Exception("Error query SRQ-29");
    }

    if ($query_srq->num_rows === 0) {
        // Jika tidak ada hasil SRQ-29, tetap tampilkan data pasien dengan pesan
        $data_srq = [
            'id' => 0,
            'tanggal_screening' => date('Y-m-d'),
            'total_score' => 0,
            'interpretasi' => '',
            'keterangan' => '',
            'nama_dokter' => 'Dokter Pemeriksa'
        ];
        $has_srq_data = false;
        
        // Inisialisasi array jawaban kosong
        for ($i = 1; $i <= 29; $i++) {
            $data_srq["q{$i}"] = 'T';
        }
    } else {
        $data_srq = $query_srq->fetch_assoc();
        $has_srq_data = true;
    }

} catch (Exception $e) {
    exit('<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>');
}

// Daftar pertanyaan SRQ-29
$questions = [
    1 => "Apakah Anda sering merasa sakit kepala?",
    2 => "Apakah nafsu makan Anda buruk?",
    3 => "Apakah tidur Anda tidak nyenyak?",
    4 => "Apakah Anda mudah ketakutan?",
    5 => "Apakah tangan Anda gemetar?",
    6 => "Apakah Anda merasa gugup, tegang, atau cemas?",
    7 => "Apakah pencernaan Anda terganggu?",
    8 => "Apakah Anda sulit berpikir jernih?",
    9 => "Apakah Anda merasa tidak bahagia?",
    10 => "Apakah Anda lebih banyak menangis daripada biasanya?",
    11 => "Apakah Anda sulit menikmati kegiatan sehari-hari?",
    12 => "Apakah Anda sulit mengambil keputusan?",
    13 => "Apakah pekerjaan sehari-hari Anda terbengkalai?",
    14 => "Apakah Anda tidak mampu berperan dalam kehidupan?",
    15 => "Apakah Anda kehilangan minat terhadap berbagai hal?",
    16 => "Apakah Anda merasa tidak berharga?",
    17 => "Apakah Anda pernah berpikir untuk mengakhiri hidup?",
    18 => "Apakah Anda merasa lelah sepanjang waktu?",
    19 => "Apakah Anda merasa tidak nyaman pada perut?",
    20 => "Apakah Anda mudah lelah?",
    21 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain untuk meringankan perasaan tersebut?",
    22 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain lebih banyak dari biasanya?",
    23 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang penggunaan obat penenang, obat tidur, analgesik, atau obat lain tersebut?",
    24 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    25 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol (bir, anggur, minuman keras)?",
    26 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol lebih banyak dari biasanya?",
    27 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?",
    28 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    29 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?"
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hasil Screening SRQ-29 - <?= htmlspecialchars($nama_pasien) ?> (<?= htmlspecialchars($no_rekam_medis) ?>)</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* RESET STYLE */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', 'Helvetica Neue', Arial, sans-serif;
            font-size: 12pt;
            width: 100%;
            margin: 0;
            padding: 20px;
            line-height: 1.5;
            color: #333;
            background: #f5f5f5;
        }
        
        /* KONTAINER UTAMA */
        .container {
            width: 100%;
            max-width: 1000px;
            margin: 0 auto;
            padding: 0;
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        /* HEADER */
        .header {
            width: 100%;
            padding: 20px;
            background-color: #1e5799;
            color: white;
            text-align: center;
        }
        
        .header h1 {
            font-size: 20pt;
            margin-bottom: 5px;
            font-weight: 600;
        }
        
        .header h2 {
            font-size: 14pt;
            font-weight: 400;
            opacity: 0.9;
        }
        
        /* INFORMASI PASIEN */
        .patient-info {
            padding: 20px;
            background-color: #f8f9fa;
            border-bottom: 1px solid #e1e8ed;
        }
        
        .patient-info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }
        
        .patient-info-item {
            display: flex;
            margin-bottom: 5px;
        }
        
        .info-label {
            font-weight: 600;
            width: 40%;
            color: #555;
        }
        
        .info-value {
            width: 60%;
            font-weight: 500;
        }
        
        /* CONTENT */
        .content {
            padding: 20px;
        }
        
        /* SECTION TITLE */
        .section-title {
            margin-top: 20px;
            margin-bottom: 15px;
            font-size: 16pt;
            font-weight: 600;
            color: #1e5799;
            border-bottom: 2px solid #1e5799;
            padding-bottom: 5px;
        }
        
        /* SCORE SUMMARY */
        .score-summary {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .score-item {
            background-color: #f8f9fa;
            border-radius: 5px;
            padding: 15px;
            border-left: 3px solid #1e5799;
        }
        
        .score-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 5px;
            font-size: 12pt;
        }
        
        .score-value {
            font-size: 14pt;
            font-weight: 500;
        }
        
        .score-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-weight: bold;
            color: white;
            margin-left: 10px;
        }
        
        .score-low {
            background-color: #28a745;
        }
        
        .score-medium {
            background-color: #ffc107;
            color: #212529;
        }
        
        .score-high {
            background-color: #dc3545;
        }
        
        /* QUESTIONS GRID */
        .questions-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .question-row {
            display: flex;
            align-items: center;
            padding: 10px 15px;
            background-color: #f8f9fa;
            border-radius: 5px;
            border-left: 3px solid #1e5799;
        }
        
        .question-number {
            width: 30px;
            height: 30px;
            background-color: #1e5799;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 15px;
            flex-shrink: 0;
        }
        
        .question-text {
            flex: 1;
            font-weight: 500;
            color: #333;
        }
        
        .answer-indicator {
            margin-left: 15px;
            flex-shrink: 0;
        }
        
        .answer-yes {
            color: #dc3545;
            font-weight: bold;
        }
        
        .answer-no {
            color: #28a745;
            font-weight: bold;
        }
        
        /* KETERANGAN BOX */
        .keterangan-box {
            background-color: #f8f9fa;
            border: 1px solid #e1e8ed;
            border-left: 3px solid #1e5799;
            border-radius: 5px;
            padding: 15px;
            margin: 20px 0;
        }
        
        .keterangan-box .keterangan-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 10px;
            font-size: 14pt;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .keterangan-box .keterangan-text {
            font-size: 12pt;
            line-height: 1.6;
            white-space: pre-wrap;
        }
        
        .keterangan-textarea {
            width: 100%;
            min-height: 100px;
            padding: 10px;
            border: 1px solid #ced4da;
            border-radius: 4px;
            font-family: inherit;
            font-size: 12pt;
            line-height: 1.6;
            resize: vertical;
        }
        
        .edit-btn, .save-btn, .cancel-btn {
            padding: 5px 10px;
            font-size: 10pt;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            margin-left: 5px;
        }
        
        .edit-btn {
            background-color: #17a2b8;
            color: white;
        }
        
        .edit-btn:hover {
            background-color: #138496;
        }
        
        .save-btn {
            background-color: #28a745;
            color: white;
        }
        
        .save-btn:hover {
            background-color: #218838;
        }
        
        .cancel-btn {
            background-color: #6c757d;
            color: white;
        }
        
        .cancel-btn:hover {
            background-color: #5a6268;
        }
        
        .edit-mode {
            display: none;
        }
        
        .view-mode {
            display: block;
        }
        
        /* EMPTY MESSAGE */
        .empty-message {
            text-align: center;
            padding: 30px;
            color: #666;
        }
        
        .empty-message h3 {
            margin-bottom: 10px;
            color: #1e5799;
        }
        
        /* FOOTER */
        .footer {
            padding: 15px 20px;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .footer-info {
            font-size: 10pt;
            color: #666;
        }
        
        /* TOMBOL TUTUP KHUSUS UNTUK POPUP */
        .popup-close-container {
            padding: 15px 20px;
            text-align: center;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
        }
        
        .popup-close-btn {
            padding: 8px 16px;
            background-color: #6c757d;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12pt;
        }
        
        .popup-close-btn:hover {
            background-color: #5a6268;
        }
        
        /* NOTIFICATION */
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 15px 20px;
            border-radius: 5px;
            color: white;
            font-weight: 500;
            z-index: 1000;
            display: none;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .notification.success {
            background-color: #28a745;
        }
        
        .notification.error {
            background-color: #dc3545;
        }
        
        /* STYLE KHUSUS UNTUK TAMPILAN DI POPUP */
        body.popup-mode {
            padding: 10px;
            background: white;
        }
        
        .popup-mode .container {
            box-shadow: none;
            border-radius: 0;
        }
    </style>
</head>
<body class="popup-mode">
    <div class="container">
        <div class="header">
            <h1>HASIL SCREENING SRQ-29</h1>
            <h2>Self Reporting Questionnaire 29</h2>
        </div>
        
        <div class="patient-info">
            <div class="patient-info-grid">
                <div class="patient-info-item">
                    <div class="info-label">Nama</div>
                    <div class="info-value"><?= htmlspecialchars($nama_pasien) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">No. RM</div>
                    <div class="info-value"><?= htmlspecialchars($no_rekam_medis) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Umur/Jenis Kelamin</div>
                    <div class="info-value"><?= htmlspecialchars($umur) ?> / <?= htmlspecialchars($jenis_kelamin) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal MCU</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($registrasi['tanggal'])) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Instansi/Perusahaan</div>
                    <div class="info-value"><?= htmlspecialchars($perusahaan) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal Screening</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($data_srq['tanggal_screening'])) ?></div>
                </div>
            </div>
        </div>
        
        <div class="content">
            <?php if (!$has_srq_data): ?>
                <div class="empty-message">
                    <h3>Belum Ada Data Hasil Screening SRQ-29</h3>
                    <p>Data hasil screening SRQ-29 untuk pasien ini belum tersedia.</p>
                </div>
            <?php else: ?>
                <div class="section-title">RINGKASAN HASIL SCREENING</div>
                
                <div class="score-summary">
                    <div class="score-item">
                        <div class="score-label">Total Skor</div>
                        <div class="score-value">
                            <?= htmlspecialchars($data_srq['total_score']) ?>
                            <?php
                            $score = $data_srq['total_score'] ?? 0;
                            $interpretasi = $data_srq['interpretasi'] ?? '';
                            if (empty($interpretasi)) {
                                if ($score >= 6) {
                                    $interpretasi = 'Risiko Tinggi';
                                    $score_class = 'score-high';
                                } elseif ($score >= 3) {
                                    $interpretasi = 'Risiko Sedang';
                                    $score_class = 'score-medium';
                                } else {
                                    $interpretasi = 'Risiko Rendah';
                                    $score_class = 'score-low';
                                }
                            } else {
                                $score_class = ($interpretasi == 'Risiko Tinggi') ? 'score-high' : 
                                              (($interpretasi == 'Risiko Sedang') ? 'score-medium' : 'score-low');
                            }
                            ?>
                            <span class="score-badge <?= $score_class ?>"><?= htmlspecialchars($interpretasi) ?></span>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Jawaban "Ya"</div>
                        <div class="score-value">
                            <?php
                            $yes_count = 0;
                            for ($i = 1; $i <= 29; $i++) {
                                if (($data_srq["q{$i}"] ?? 'T') == 'Y') {
                                    $yes_count++;
                                }
                            }
                            echo $yes_count . ' dari 29 pertanyaan';
                            ?>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Dokter Pemeriksa</div>
                        <div class="score-value"><?= htmlspecialchars($data_srq['nama_dokter']) ?></div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Interpretasi Skor</div>
                        <div class="score-value">
                            <small>
                                0-2: Risiko Rendah<br>
                                3-5: Risiko Sedang<br>
                                6+: Risiko Tinggi
                            </small>
                        </div>
                    </div>
                </div>
                
                <div class="section-title">DAFTAR PERTANYAAN DAN JAWABAN</div>
                
                <div class="questions-grid">
                    <?php for ($i = 1; $i <= 29; $i++): 
                        $answer = $data_srq["q{$i}"] ?? 'T';
                        $is_yes = $answer === 'Y';
                        $question_text = $questions[$i] ?? "Pertanyaan $i";
                    ?>
                    <div class="question-row">
                        <div class="question-number"><?= $i ?></div>
                        <div class="question-text"><?= htmlspecialchars($question_text) ?></div>
                        <div class="answer-indicator">
                            <?php if ($is_yes): ?>
                                <span class="answer-yes"><i class="fas fa-check-circle"></i> Ya</span>
                            <?php else: ?>
                                <span class="answer-no"><i class="fas fa-times-circle"></i> Tidak</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endfor; ?>
                </div>
                
                <div class="keterangan-box">
                    <div class="keterangan-label">
                        KETERANGAN / KESIMPULAN
                        <div class="view-mode">
                            <button class="edit-btn" onclick="editKeterangan()">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                        </div>
                        <div class="edit-mode">
                            <button class="save-btn" onclick="saveKeterangan()">
                                <i class="fas fa-save"></i> Simpan
                            </button>
                            <button class="cancel-btn" onclick="cancelEdit()">
                                <i class="fas fa-times"></i> Batal
                            </button>
                        </div>
                    </div>
                    <div class="keterangan-text view-mode" id="keteranganText"><?= htmlspecialchars($data_srq['keterangan']) ?></div>
                    <textarea class="keterangan-textarea edit-mode" id="keteranganTextarea"><?= htmlspecialchars($data_srq['keterangan']) ?></textarea>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="footer">
            <div class="footer-info">
                Dokter Pemeriksa: <?= htmlspecialchars($data_srq['nama_dokter']) ?>
            </div>
        </div>
        
        <!-- TOMBOL TUTUP KHUSUS UNTUK POPUP -->
        <div class="popup-close-container">
            <button onclick="closePopup()" class="popup-close-btn">
                <i class="fas fa-times mr-1"></i> Tutup Pemeriksaan
            </button>
        </div>
    </div>
    
    <div class="notification" id="notification"></div>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        let originalKeterangan = '';
        
        function editKeterangan() {
            originalKeterangan = $('#keteranganText').text();
            $('#keteranganText').hide();
            $('.view-mode').hide();
            $('#keteranganTextarea').show();
            $('.edit-mode').show();
            $('#keteranganTextarea').focus();
        }
        
        function cancelEdit() {
            $('#keteranganTextarea').val(originalKeterangan);
            $('#keteranganTextarea').hide();
            $('.edit-mode').hide();
            $('#keteranganText').show();
            $('.view-mode').show();
        }
        
        function saveKeterangan() {
            const keterangan = $('#keteranganTextarea').val();
            const srqId = <?= $data_srq['id'] ?>;
            
            $.ajax({
                url: 'update_srq_keterangan.php',
                type: 'POST',
                data: {
                    srq_id: srqId,
                    keterangan: keterangan
                },
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        $('#keteranganText').text(keterangan);
                        $('#keteranganTextarea').hide();
                        $('.edit-mode').hide();
                        $('#keteranganText').show();
                        $('.view-mode').show();
                        showNotification('Keterangan berhasil diperbarui', 'success');
                    } else {
                        showNotification('Gagal memperbarui keterangan: ' + response.message, 'error');
                    }
                },
                error: function() {
                    showNotification('Terjadi kesalahan saat memperbarui keterangan', 'error');
                }
            });
        }
        
        function showNotification(message, type) {
            const notification = $('#notification');
            notification.text(message);
            notification.removeClass('success error').addClass(type);
            notification.fadeIn();
            
            setTimeout(function() {
                notification.fadeOut();
            }, 3000);
        }
        
        // Handle Enter key in textarea
        $('#keteranganTextarea').on('keydown', function(e) {
            if (e.ctrlKey && e.keyCode === 13) {
                e.preventDefault();
                saveKeterangan();
            }
        });
        
        // Fungsi untuk menutup popup (komunikasi dengan parent window)
        function closePopup() {
            if (window.parent && window.parent.closePopup) {
                window.parent.closePopup();
            } else {
                // Fallback jika diakses langsung
                window.close();
            }
        }
        
        // Deteksi jika diakses dalam iframe
        if (window !== window.top) {
            // Diakses dalam iframe, sembunyikan tombol close default
            $('.popup-close-container').show();
        } else {
            // Diakses langsung, sembunyikan tombol close popup
            $('.popup-close-container').hide();
        }
    </script>
</body>
</html><?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include '../conf/koneksi.php';

// Ambil parameter yang dibutuhkan
$registrasi_mcu_id = $_GET['registrasi_mcu_id'] ?? null;
$no_rkm_medis = $_GET['no_rkm_medis'] ?? null;

// Validasi parameter
if (empty($registrasi_mcu_id) || empty($no_rkm_medis)) {
    die('<div class="alert alert-danger">ID Registrasi MCU tidak valid</div>');
}

try {
    // Get registration and patient data
    $query_registrasi = $koneksi->query("
        SELECT r.*, p.*, 
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE r.id = '$registrasi_mcu_id'
        LIMIT 1
    ");
    
    if (!$query_registrasi) {
        throw new Exception("Error query registrasi");
    }
    
    if ($query_registrasi->num_rows === 0) {
        throw new Exception("Data registrasi tidak ditemukan");
    }
    
    $registrasi = $query_registrasi->fetch_assoc();
    $pasien = $registrasi;
    $no_rekam_medis = $registrasi['no_rkm_medis'] ?? 'N/A';
    $nama_pasien = $registrasi['nm_pasien'] ?? 'N/A';
    $jenis_kelamin = ($registrasi['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
    $umur = ($registrasi['umur'] ?? '0') . ' tahun';
    $perusahaan = !empty($registrasi['perusahaan']) ? $registrasi['perusahaan'] : '-';

    // Get SRQ-29 results for this registration
    $query_srq = $koneksi->query("
        SELECT s.*, d.nama as nama_dokter
        FROM srq29 s
        LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
        WHERE s.registrasi_mcu_id = '$registrasi_mcu_id'
        LIMIT 1
    ");

    if (!$query_srq) {
        throw new Exception("Error query SRQ-29");
    }

    if ($query_srq->num_rows === 0) {
        // Jika tidak ada hasil SRQ-29, tetap tampilkan data pasien dengan pesan
        $data_srq = [
            'id' => 0,
            'tanggal_screening' => date('Y-m-d'),
            'total_score' => 0,
            'interpretasi' => '',
            'keterangan' => '',
            'nama_dokter' => 'Dokter Pemeriksa'
        ];
        $has_srq_data = false;
        
        // Inisialisasi array jawaban kosong
        for ($i = 1; $i <= 29; $i++) {
            $data_srq["q{$i}"] = 'T';
        }
    } else {
        $data_srq = $query_srq->fetch_assoc();
        $has_srq_data = true;
    }

} catch (Exception $e) {
    exit('<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>');
}

// Daftar pertanyaan SRQ-29
$questions = [
    1 => "Apakah Anda sering merasa sakit kepala?",
    2 => "Apakah nafsu makan Anda buruk?",
    3 => "Apakah tidur Anda tidak nyenyak?",
    4 => "Apakah Anda mudah ketakutan?",
    5 => "Apakah tangan Anda gemetar?",
    6 => "Apakah Anda merasa gugup, tegang, atau cemas?",
    7 => "Apakah pencernaan Anda terganggu?",
    8 => "Apakah Anda sulit berpikir jernih?",
    9 => "Apakah Anda merasa tidak bahagia?",
    10 => "Apakah Anda lebih banyak menangis daripada biasanya?",
    11 => "Apakah Anda sulit menikmati kegiatan sehari-hari?",
    12 => "Apakah Anda sulit mengambil keputusan?",
    13 => "Apakah pekerjaan sehari-hari Anda terbengkalai?",
    14 => "Apakah Anda tidak mampu berperan dalam kehidupan?",
    15 => "Apakah Anda kehilangan minat terhadap berbagai hal?",
    16 => "Apakah Anda merasa tidak berharga?",
    17 => "Apakah Anda pernah berpikir untuk mengakhiri hidup?",
    18 => "Apakah Anda merasa lelah sepanjang waktu?",
    19 => "Apakah Anda merasa tidak nyaman pada perut?",
    20 => "Apakah Anda mudah lelah?",
    21 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain untuk meringankan perasaan tersebut?",
    22 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain lebih banyak dari biasanya?",
    23 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang penggunaan obat penenang, obat tidur, analgesik, atau obat lain tersebut?",
    24 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    25 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol (bir, anggur, minuman keras)?",
    26 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol lebih banyak dari biasanya?",
    27 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?",
    28 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    29 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?"
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hasil Screening SRQ-29 - <?= htmlspecialchars($nama_pasien) ?> (<?= htmlspecialchars($no_rekam_medis) ?>)</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* RESET STYLE */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', 'Helvetica Neue', Arial, sans-serif;
            font-size: 12pt;
            width: 100%;
            margin: 0;
            padding: 20px;
            line-height: 1.5;
            color: #333;
            background: #f5f5f5;
        }
        
        /* KONTAINER UTAMA */
        .container {
            width: 100%;
            max-width: 1000px;
            margin: 0 auto;
            padding: 0;
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        /* HEADER */
        .header {
            width: 100%;
            padding: 20px;
            background-color: #1e5799;
            color: white;
            text-align: center;
        }
        
        .header h1 {
            font-size: 20pt;
            margin-bottom: 5px;
            font-weight: 600;
        }
        
        .header h2 {
            font-size: 14pt;
            font-weight: 400;
            opacity: 0.9;
        }
        
        /* INFORMASI PASIEN */
        .patient-info {
            padding: 20px;
            background-color: #f8f9fa;
            border-bottom: 1px solid #e1e8ed;
        }
        
        .patient-info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }
        
        .patient-info-item {
            display: flex;
            margin-bottom: 5px;
        }
        
        .info-label {
            font-weight: 600;
            width: 40%;
            color: #555;
        }
        
        .info-value {
            width: 60%;
            font-weight: 500;
        }
        
        /* CONTENT */
        .content {
            padding: 20px;
        }
        
        /* SECTION TITLE */
        .section-title {
            margin-top: 20px;
            margin-bottom: 15px;
            font-size: 16pt;
            font-weight: 600;
            color: #1e5799;
            border-bottom: 2px solid #1e5799;
            padding-bottom: 5px;
        }
        
        /* SCORE SUMMARY */
        .score-summary {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .score-item {
            background-color: #f8f9fa;
            border-radius: 5px;
            padding: 15px;
            border-left: 3px solid #1e5799;
        }
        
        .score-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 5px;
            font-size: 12pt;
        }
        
        .score-value {
            font-size: 14pt;
            font-weight: 500;
        }
        
        .score-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-weight: bold;
            color: white;
            margin-left: 10px;
        }
        
        .score-low {
            background-color: #28a745;
        }
        
        .score-medium {
            background-color: #ffc107;
            color: #212529;
        }
        
        .score-high {
            background-color: #dc3545;
        }
        
        /* QUESTIONS GRID */
        .questions-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .question-row {
            display: flex;
            align-items: center;
            padding: 10px 15px;
            background-color: #f8f9fa;
            border-radius: 5px;
            border-left: 3px solid #1e5799;
        }
        
        .question-number {
            width: 30px;
            height: 30px;
            background-color: #1e5799;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 15px;
            flex-shrink: 0;
        }
        
        .question-text {
            flex: 1;
            font-weight: 500;
            color: #333;
        }
        
        .answer-indicator {
            margin-left: 15px;
            flex-shrink: 0;
        }
        
        .answer-yes {
            color: #dc3545;
            font-weight: bold;
        }
        
        .answer-no {
            color: #28a745;
            font-weight: bold;
        }
        
        /* KETERANGAN BOX */
        .keterangan-box {
            background-color: #f8f9fa;
            border: 1px solid #e1e8ed;
            border-left: 3px solid #1e5799;
            border-radius: 5px;
            padding: 15px;
            margin: 20px 0;
        }
        
        .keterangan-box .keterangan-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 10px;
            font-size: 14pt;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .keterangan-box .keterangan-text {
            font-size: 12pt;
            line-height: 1.6;
            white-space: pre-wrap;
        }
        
        .keterangan-textarea {
            width: 100%;
            min-height: 100px;
            padding: 10px;
            border: 1px solid #ced4da;
            border-radius: 4px;
            font-family: inherit;
            font-size: 12pt;
            line-height: 1.6;
            resize: vertical;
        }
        
        .edit-btn, .save-btn, .cancel-btn {
            padding: 5px 10px;
            font-size: 10pt;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            margin-left: 5px;
        }
        
        .edit-btn {
            background-color: #17a2b8;
            color: white;
        }
        
        .edit-btn:hover {
            background-color: #138496;
        }
        
        .save-btn {
            background-color: #28a745;
            color: white;
        }
        
        .save-btn:hover {
            background-color: #218838;
        }
        
        .cancel-btn {
            background-color: #6c757d;
            color: white;
        }
        
        .cancel-btn:hover {
            background-color: #5a6268;
        }
        
        .edit-mode {
            display: none;
        }
        
        .view-mode {
            display: block;
        }
        
        /* EMPTY MESSAGE */
        .empty-message {
            text-align: center;
            padding: 30px;
            color: #666;
        }
        
        .empty-message h3 {
            margin-bottom: 10px;
            color: #1e5799;
        }
        
        /* FOOTER */
        .footer {
            padding: 15px 20px;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .footer-info {
            font-size: 10pt;
            color: #666;
        }
        
        /* TOMBOL TUTUP KHUSUS UNTUK POPUP */
        .popup-close-container {
            padding: 15px 20px;
            text-align: center;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
        }
        
        .popup-close-btn {
            padding: 8px 16px;
            background-color: #6c757d;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12pt;
        }
        
        .popup-close-btn:hover {
            background-color: #5a6268;
        }
        
        /* NOTIFICATION */
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 15px 20px;
            border-radius: 5px;
            color: white;
            font-weight: 500;
            z-index: 1000;
            display: none;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .notification.success {
            background-color: #28a745;
        }
        
        .notification.error {
            background-color: #dc3545;
        }
        
        /* STYLE KHUSUS UNTUK TAMPILAN DI POPUP */
        body.popup-mode {
            padding: 10px;
            background: white;
        }
        
        .popup-mode .container {
            box-shadow: none;
            border-radius: 0;
        }
    </style>
</head>
<body class="popup-mode">
    <div class="container">
        <div class="header">
            <h1>HASIL SCREENING SRQ-29</h1>
            <h2>Self Reporting Questionnaire 29</h2>
        </div>
        
        <div class="patient-info">
            <div class="patient-info-grid">
                <div class="patient-info-item">
                    <div class="info-label">Nama</div>
                    <div class="info-value"><?= htmlspecialchars($nama_pasien) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">No. RM</div>
                    <div class="info-value"><?= htmlspecialchars($no_rekam_medis) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Umur/Jenis Kelamin</div>
                    <div class="info-value"><?= htmlspecialchars($umur) ?> / <?= htmlspecialchars($jenis_kelamin) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal MCU</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($registrasi['tanggal'])) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Instansi/Perusahaan</div>
                    <div class="info-value"><?= htmlspecialchars($perusahaan) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal Screening</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($data_srq['tanggal_screening'])) ?></div>
                </div>
            </div>
        </div>
        
        <div class="content">
            <?php if (!$has_srq_data): ?>
                <div class="empty-message">
                    <h3>Belum Ada Data Hasil Screening SRQ-29</h3>
                    <p>Data hasil screening SRQ-29 untuk pasien ini belum tersedia.</p>
                </div>
            <?php else: ?>
                <div class="section-title">RINGKASAN HASIL SCREENING</div>
                
                <div class="score-summary">
                    <div class="score-item">
                        <div class="score-label">Total Skor</div>
                        <div class="score-value">
                            <?= htmlspecialchars($data_srq['total_score']) ?>
                            <?php
                            $score = $data_srq['total_score'] ?? 0;
                            $interpretasi = $data_srq['interpretasi'] ?? '';
                            if (empty($interpretasi)) {
                                if ($score >= 6) {
                                    $interpretasi = 'Risiko Tinggi';
                                    $score_class = 'score-high';
                                } elseif ($score >= 3) {
                                    $interpretasi = 'Risiko Sedang';
                                    $score_class = 'score-medium';
                                } else {
                                    $interpretasi = 'Risiko Rendah';
                                    $score_class = 'score-low';
                                }
                            } else {
                                $score_class = ($interpretasi == 'Risiko Tinggi') ? 'score-high' : 
                                              (($interpretasi == 'Risiko Sedang') ? 'score-medium' : 'score-low');
                            }
                            ?>
                            <span class="score-badge <?= $score_class ?>"><?= htmlspecialchars($interpretasi) ?></span>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Jawaban "Ya"</div>
                        <div class="score-value">
                            <?php
                            $yes_count = 0;
                            for ($i = 1; $i <= 29; $i++) {
                                if (($data_srq["q{$i}"] ?? 'T') == 'Y') {
                                    $yes_count++;
                                }
                            }
                            echo $yes_count . ' dari 29 pertanyaan';
                            ?>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Dokter Pemeriksa</div>
                        <div class="score-value"><?= htmlspecialchars($data_srq['nama_dokter']) ?></div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Interpretasi Skor</div>
                        <div class="score-value">
                            <small>
                                0-2: Risiko Rendah<br>
                                3-5: Risiko Sedang<br>
                                6+: Risiko Tinggi
                            </small>
                        </div>
                    </div>
                </div>
                
                <div class="section-title">DAFTAR PERTANYAAN DAN JAWABAN</div>
                
                <div class="questions-grid">
                    <?php for ($i = 1; $i <= 29; $i++): 
                        $answer = $data_srq["q{$i}"] ?? 'T';
                        $is_yes = $answer === 'Y';
                        $question_text = $questions[$i] ?? "Pertanyaan $i";
                    ?>
                    <div class="question-row">
                        <div class="question-number"><?= $i ?></div>
                        <div class="question-text"><?= htmlspecialchars($question_text) ?></div>
                        <div class="answer-indicator">
                            <?php if ($is_yes): ?>
                                <span class="answer-yes"><i class="fas fa-check-circle"></i> Ya</span>
                            <?php else: ?>
                                <span class="answer-no"><i class="fas fa-times-circle"></i> Tidak</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endfor; ?>
                </div>
                
                <div class="keterangan-box">
                    <div class="keterangan-label">
                        KETERANGAN / KESIMPULAN
                        <div class="view-mode">
                            <button class="edit-btn" onclick="editKeterangan()">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                        </div>
                        <div class="edit-mode">
                            <button class="save-btn" onclick="saveKeterangan()">
                                <i class="fas fa-save"></i> Simpan
                            </button>
                            <button class="cancel-btn" onclick="cancelEdit()">
                                <i class="fas fa-times"></i> Batal
                            </button>
                        </div>
                    </div>
                    <div class="keterangan-text view-mode" id="keteranganText"><?= htmlspecialchars($data_srq['keterangan']) ?></div>
                    <textarea class="keterangan-textarea edit-mode" id="keteranganTextarea"><?= htmlspecialchars($data_srq['keterangan']) ?></textarea>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="footer">
            <div class="footer-info">
                Dokter Pemeriksa: <?= htmlspecialchars($data_srq['nama_dokter']) ?>
            </div>
        </div>
        
        <!-- TOMBOL TUTUP KHUSUS UNTUK POPUP -->
        <div class="popup-close-container">
            <button onclick="closePopup()" class="popup-close-btn">
                <i class="fas fa-times mr-1"></i> Tutup Pemeriksaan
            </button>
        </div>
    </div>
    
    <div class="notification" id="notification"></div>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        let originalKeterangan = '';
        
        function editKeterangan() {
            originalKeterangan = $('#keteranganText').text();
            $('#keteranganText').hide();
            $('.view-mode').hide();
            $('#keteranganTextarea').show();
            $('.edit-mode').show();
            $('#keteranganTextarea').focus();
        }
        
        function cancelEdit() {
            $('#keteranganTextarea').val(originalKeterangan);
            $('#keteranganTextarea').hide();
            $('.edit-mode').hide();
            $('#keteranganText').show();
            $('.view-mode').show();
        }
        
        function saveKeterangan() {
            const keterangan = $('#keteranganTextarea').val();
            const srqId = <?= $data_srq['id'] ?>;
            
            $.ajax({
                url: 'update_srq_keterangan.php',
                type: 'POST',
                data: {
                    srq_id: srqId,
                    keterangan: keterangan
                },
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        $('#keteranganText').text(keterangan);
                        $('#keteranganTextarea').hide();
                        $('.edit-mode').hide();
                        $('#keteranganText').show();
                        $('.view-mode').show();
                        showNotification('Keterangan berhasil diperbarui', 'success');
                    } else {
                        showNotification('Gagal memperbarui keterangan: ' + response.message, 'error');
                    }
                },
                error: function() {
                    showNotification('Terjadi kesalahan saat memperbarui keterangan', 'error');
                }
            });
        }
        
        function showNotification(message, type) {
            const notification = $('#notification');
            notification.text(message);
            notification.removeClass('success error').addClass(type);
            notification.fadeIn();
            
            setTimeout(function() {
                notification.fadeOut();
            }, 3000);
        }
        
        // Handle Enter key in textarea
        $('#keteranganTextarea').on('keydown', function(e) {
            if (e.ctrlKey && e.keyCode === 13) {
                e.preventDefault();
                saveKeterangan();
            }
        });
        
        // Fungsi untuk menutup popup (komunikasi dengan parent window)
        function closePopup() {
            if (window.parent && window.parent.closePopup) {
                window.parent.closePopup();
            } else {
                // Fallback jika diakses langsung
                window.close();
            }
        }
        
        // Deteksi jika diakses dalam iframe
        if (window !== window.top) {
            // Diakses dalam iframe, sembunyikan tombol close default
            $('.popup-close-container').show();
        } else {
            // Diakses langsung, sembunyikan tombol close popup
            $('.popup-close-container').hide();
        }
    </script>
</body>
</html><?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include '../conf/koneksi.php';

// Ambil parameter yang dibutuhkan
$registrasi_mcu_id = $_GET['registrasi_mcu_id'] ?? null;
$no_rkm_medis = $_GET['no_rkm_medis'] ?? null;

// Validasi parameter
if (empty($registrasi_mcu_id) || empty($no_rkm_medis)) {
    die('<div class="alert alert-danger">ID Registrasi MCU tidak valid</div>');
}

try {
    // Get registration and patient data
    $query_registrasi = $koneksi->query("
        SELECT r.*, p.*, 
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE r.id = '$registrasi_mcu_id'
        LIMIT 1
    ");
    
    if (!$query_registrasi) {
        throw new Exception("Error query registrasi");
    }
    
    if ($query_registrasi->num_rows === 0) {
        throw new Exception("Data registrasi tidak ditemukan");
    }
    
    $registrasi = $query_registrasi->fetch_assoc();
    $pasien = $registrasi;
    $no_rekam_medis = $registrasi['no_rkm_medis'] ?? 'N/A';
    $nama_pasien = $registrasi['nm_pasien'] ?? 'N/A';
    $jenis_kelamin = ($registrasi['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
    $umur = ($registrasi['umur'] ?? '0') . ' tahun';
    $perusahaan = !empty($registrasi['perusahaan']) ? $registrasi['perusahaan'] : '-';

    // Get SRQ-29 results for this registration
    $query_srq = $koneksi->query("
        SELECT s.*, d.nama as nama_dokter
        FROM srq29 s
        LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
        WHERE s.registrasi_mcu_id = '$registrasi_mcu_id'
        LIMIT 1
    ");

    if (!$query_srq) {
        throw new Exception("Error query SRQ-29");
    }

    if ($query_srq->num_rows === 0) {
        // Jika tidak ada hasil SRQ-29, tetap tampilkan data pasien dengan pesan
        $data_srq = [
            'id' => 0,
            'tanggal_screening' => date('Y-m-d'),
            'total_score' => 0,
            'interpretasi' => '',
            'keterangan' => '',
            'nama_dokter' => 'Dokter Pemeriksa'
        ];
        $has_srq_data = false;
        
        // Inisialisasi array jawaban kosong
        for ($i = 1; $i <= 29; $i++) {
            $data_srq["q{$i}"] = 'T';
        }
    } else {
        $data_srq = $query_srq->fetch_assoc();
        $has_srq_data = true;
    }

} catch (Exception $e) {
    exit('<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>');
}

// Daftar pertanyaan SRQ-29
$questions = [
    1 => "Apakah Anda sering merasa sakit kepala?",
    2 => "Apakah nafsu makan Anda buruk?",
    3 => "Apakah tidur Anda tidak nyenyak?",
    4 => "Apakah Anda mudah ketakutan?",
    5 => "Apakah tangan Anda gemetar?",
    6 => "Apakah Anda merasa gugup, tegang, atau cemas?",
    7 => "Apakah pencernaan Anda terganggu?",
    8 => "Apakah Anda sulit berpikir jernih?",
    9 => "Apakah Anda merasa tidak bahagia?",
    10 => "Apakah Anda lebih banyak menangis daripada biasanya?",
    11 => "Apakah Anda sulit menikmati kegiatan sehari-hari?",
    12 => "Apakah Anda sulit mengambil keputusan?",
    13 => "Apakah pekerjaan sehari-hari Anda terbengkalai?",
    14 => "Apakah Anda tidak mampu berperan dalam kehidupan?",
    15 => "Apakah Anda kehilangan minat terhadap berbagai hal?",
    16 => "Apakah Anda merasa tidak berharga?",
    17 => "Apakah Anda pernah berpikir untuk mengakhiri hidup?",
    18 => "Apakah Anda merasa lelah sepanjang waktu?",
    19 => "Apakah Anda merasa tidak nyaman pada perut?",
    20 => "Apakah Anda mudah lelah?",
    21 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain untuk meringankan perasaan tersebut?",
    22 => "Apakah selama sebulan terakhir Anda pernah menggunakan obat penenang, obat tidur, analgesik, atau obat lain lebih banyak dari biasanya?",
    23 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang penggunaan obat penenang, obat tidur, analgesik, atau obat lain tersebut?",
    24 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    25 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol (bir, anggur, minuman keras)?",
    26 => "Apakah selama sebulan terakhir Anda pernah minum minuman beralkohol lebih banyak dari biasanya?",
    27 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?",
    28 => "Apakah Anda ingin berhenti tetapi tidak bisa?",
    29 => "Apakah selama sebulan terakhir Anda merasa khawatir atau cemas tentang kebiasaan minum Anda?"
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hasil Screening SRQ-29 - <?= htmlspecialchars($nama_pasien) ?> (<?= htmlspecialchars($no_rekam_medis) ?>)</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* RESET STYLE */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', 'Helvetica Neue', Arial, sans-serif;
            font-size: 12pt;
            width: 100%;
            margin: 0;
            padding: 20px;
            line-height: 1.5;
            color: #333;
            background: #f5f5f5;
        }
        
        /* KONTAINER UTAMA */
        .container {
            width: 100%;
            max-width: 1000px;
            margin: 0 auto;
            padding: 0;
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        /* HEADER */
        .header {
            width: 100%;
            padding: 20px;
            background-color: #1e5799;
            color: white;
            text-align: center;
        }
        
        .header h1 {
            font-size: 20pt;
            margin-bottom: 5px;
            font-weight: 600;
        }
        
        .header h2 {
            font-size: 14pt;
            font-weight: 400;
            opacity: 0.9;
        }
        
        /* INFORMASI PASIEN */
        .patient-info {
            padding: 20px;
            background-color: #f8f9fa;
            border-bottom: 1px solid #e1e8ed;
        }
        
        .patient-info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }
        
        .patient-info-item {
            display: flex;
            margin-bottom: 5px;
        }
        
        .info-label {
            font-weight: 600;
            width: 40%;
            color: #555;
        }
        
        .info-value {
            width: 60%;
            font-weight: 500;
        }
        
        /* CONTENT */
        .content {
            padding: 20px;
        }
        
        /* SECTION TITLE */
        .section-title {
            margin-top: 20px;
            margin-bottom: 15px;
            font-size: 16pt;
            font-weight: 600;
            color: #1e5799;
            border-bottom: 2px solid #1e5799;
            padding-bottom: 5px;
        }
        
        /* SCORE SUMMARY */
        .score-summary {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .score-item {
            background-color: #f8f9fa;
            border-radius: 5px;
            padding: 15px;
            border-left: 3px solid #1e5799;
        }
        
        .score-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 5px;
            font-size: 12pt;
        }
        
        .score-value {
            font-size: 14pt;
            font-weight: 500;
        }
        
        .score-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-weight: bold;
            color: white;
            margin-left: 10px;
        }
        
        .score-low {
            background-color: #28a745;
        }
        
        .score-medium {
            background-color: #ffc107;
            color: #212529;
        }
        
        .score-high {
            background-color: #dc3545;
        }
        
        /* QUESTIONS GRID */
        .questions-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .question-row {
            display: flex;
            align-items: center;
            padding: 10px 15px;
            background-color: #f8f9fa;
            border-radius: 5px;
            border-left: 3px solid #1e5799;
        }
        
        .question-number {
            width: 30px;
            height: 30px;
            background-color: #1e5799;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 15px;
            flex-shrink: 0;
        }
        
        .question-text {
            flex: 1;
            font-weight: 500;
            color: #333;
        }
        
        .answer-indicator {
            margin-left: 15px;
            flex-shrink: 0;
        }
        
        .answer-yes {
            color: #dc3545;
            font-weight: bold;
        }
        
        .answer-no {
            color: #28a745;
            font-weight: bold;
        }
        
        /* KETERANGAN BOX */
        .keterangan-box {
            background-color: #f8f9fa;
            border: 1px solid #e1e8ed;
            border-left: 3px solid #1e5799;
            border-radius: 5px;
            padding: 15px;
            margin: 20px 0;
        }
        
        .keterangan-box .keterangan-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 10px;
            font-size: 14pt;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .keterangan-box .keterangan-text {
            font-size: 12pt;
            line-height: 1.6;
            white-space: pre-wrap;
        }
        
        .keterangan-textarea {
            width: 100%;
            min-height: 100px;
            padding: 10px;
            border: 1px solid #ced4da;
            border-radius: 4px;
            font-family: inherit;
            font-size: 12pt;
            line-height: 1.6;
            resize: vertical;
        }
        
        .edit-btn, .save-btn, .cancel-btn {
            padding: 5px 10px;
            font-size: 10pt;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            margin-left: 5px;
        }
        
        .edit-btn {
            background-color: #17a2b8;
            color: white;
        }
        
        .edit-btn:hover {
            background-color: #138496;
        }
        
        .save-btn {
            background-color: #28a745;
            color: white;
        }
        
        .save-btn:hover {
            background-color: #218838;
        }
        
        .cancel-btn {
            background-color: #6c757d;
            color: white;
        }
        
        .cancel-btn:hover {
            background-color: #5a6268;
        }
        
        .edit-mode {
            display: none;
        }
        
        .view-mode {
            display: block;
        }
        
        /* EMPTY MESSAGE */
        .empty-message {
            text-align: center;
            padding: 30px;
            color: #666;
        }
        
        .empty-message h3 {
            margin-bottom: 10px;
            color: #1e5799;
        }
        
        /* FOOTER */
        .footer {
            padding: 15px 20px;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .footer-info {
            font-size: 10pt;
            color: #666;
        }
        
        /* TOMBOL TUTUP KHUSUS UNTUK POPUP */
        .popup-close-container {
            padding: 15px 20px;
            text-align: center;
            background-color: #f8f9fa;
            border-top: 1px solid #e1e8ed;
        }
        
        .popup-close-btn {
            padding: 8px 16px;
            background-color: #6c757d;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12pt;
        }
        
        .popup-close-btn:hover {
            background-color: #5a6268;
        }
        
        /* NOTIFICATION */
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 15px 20px;
            border-radius: 5px;
            color: white;
            font-weight: 500;
            z-index: 1000;
            display: none;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .notification.success {
            background-color: #28a745;
        }
        
        .notification.error {
            background-color: #dc3545;
        }
        
        /* STYLE KHUSUS UNTUK TAMPILAN DI POPUP */
        body.popup-mode {
            padding: 10px;
            background: white;
        }
        
        .popup-mode .container {
            box-shadow: none;
            border-radius: 0;
        }
    </style>
</head>
<body class="popup-mode">
    <div class="container">
        <div class="header">
            <h1>HASIL SCREENING SRQ-29</h1>
            <h2>Self Reporting Questionnaire 29</h2>
        </div>
        
        <div class="patient-info">
            <div class="patient-info-grid">
                <div class="patient-info-item">
                    <div class="info-label">Nama</div>
                    <div class="info-value"><?= htmlspecialchars($nama_pasien) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">No. RM</div>
                    <div class="info-value"><?= htmlspecialchars($no_rekam_medis) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Umur/Jenis Kelamin</div>
                    <div class="info-value"><?= htmlspecialchars($umur) ?> / <?= htmlspecialchars($jenis_kelamin) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal MCU</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($registrasi['tanggal'])) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Instansi/Perusahaan</div>
                    <div class="info-value"><?= htmlspecialchars($perusahaan) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal Screening</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($data_srq['tanggal_screening'])) ?></div>
                </div>
            </div>
        </div>
        
        <div class="content">
            <?php if (!$has_srq_data): ?>
                <div class="empty-message">
                    <h3>Belum Ada Data Hasil Screening SRQ-29</h3>
                    <p>Data hasil screening SRQ-29 untuk pasien ini belum tersedia.</p>
                </div>
            <?php else: ?>
                <div class="section-title">RINGKASAN HASIL SCREENING</div>
                
                <div class="score-summary">
                    <div class="score-item">
                        <div class="score-label">Total Skor</div>
                        <div class="score-value">
                            <?= htmlspecialchars($data_srq['total_score']) ?>
                            <?php
                            $score = $data_srq['total_score'] ?? 0;
                            $interpretasi = $data_srq['interpretasi'] ?? '';
                            if (empty($interpretasi)) {
                                if ($score >= 6) {
                                    $interpretasi = 'Risiko Tinggi';
                                    $score_class = 'score-high';
                                } elseif ($score >= 3) {
                                    $interpretasi = 'Risiko Sedang';
                                    $score_class = 'score-medium';
                                } else {
                                    $interpretasi = 'Risiko Rendah';
                                    $score_class = 'score-low';
                                }
                            } else {
                                $score_class = ($interpretasi == 'Risiko Tinggi') ? 'score-high' : 
                                              (($interpretasi == 'Risiko Sedang') ? 'score-medium' : 'score-low');
                            }
                            ?>
                            <span class="score-badge <?= $score_class ?>"><?= htmlspecialchars($interpretasi) ?></span>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Jawaban "Ya"</div>
                        <div class="score-value">
                            <?php
                            $yes_count = 0;
                            for ($i = 1; $i <= 29; $i++) {
                                if (($data_srq["q{$i}"] ?? 'T') == 'Y') {
                                    $yes_count++;
                                }
                            }
                            echo $yes_count . ' dari 29 pertanyaan';
                            ?>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Dokter Pemeriksa</div>
                        <div class="score-value"><?= htmlspecialchars($data_srq['nama_dokter']) ?></div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Interpretasi Skor</div>
                        <div class="score-value">
                            <small>
                                0-2: Risiko Rendah<br>
                                3-5: Risiko Sedang<br>
                                6+: Risiko Tinggi
                            </small>
                        </div>
                    </div>
                </div>
                
                <div class="section-title">DAFTAR PERTANYAAN DAN JAWABAN</div>
                
                <div class="questions-grid">
                    <?php for ($i = 1; $i <= 29; $i++): 
                        $answer = $data_srq["q{$i}"] ?? 'T';
                        $is_yes = $answer === 'Y';
                        $question_text = $questions[$i] ?? "Pertanyaan $i";
                    ?>
                    <div class="question-row">
                        <div class="question-number"><?= $i ?></div>
                        <div class="question-text"><?= htmlspecialchars($question_text) ?></div>
                        <div class="answer-indicator">
                            <?php if ($is_yes): ?>
                                <span class="answer-yes"><i class="fas fa-check-circle"></i> Ya</span>
                            <?php else: ?>
                                <span class="answer-no"><i class="fas fa-times-circle"></i> Tidak</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endfor; ?>
                </div>
                
                <div class="keterangan-box">
                    <div class="keterangan-label">
                        KETERANGAN / KESIMPULAN
                        <div class="view-mode">
                            <button class="edit-btn" onclick="editKeterangan()">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                        </div>
                        <div class="edit-mode">
                            <button class="save-btn" onclick="saveKeterangan()">
                                <i class="fas fa-save"></i> Simpan
                            </button>
                            <button class="cancel-btn" onclick="cancelEdit()">
                                <i class="fas fa-times"></i> Batal
                            </button>
                        </div>
                    </div>
                    <div class="keterangan-text view-mode" id="keteranganText"><?= htmlspecialchars($data_srq['keterangan']) ?></div>
                    <textarea class="keterangan-textarea edit-mode" id="keteranganTextarea"><?= htmlspecialchars($data_srq['keterangan']) ?></textarea>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="footer">
            <div class="footer-info">
                Dokter Pemeriksa: <?= htmlspecialchars($data_srq['nama_dokter']) ?>
            </div>
        </div>
        
        <!-- TOMBOL TUTUP KHUSUS UNTUK POPUP -->
        <div class="popup-close-container">
            <button onclick="closePopup()" class="popup-close-btn">
                <i class="fas fa-times mr-1"></i> Tutup Pemeriksaan
            </button>
        </div>
    </div>
    
    <div class="notification" id="notification"></div>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        let originalKeterangan = '';
        
        function editKeterangan() {
            originalKeterangan = $('#keteranganText').text();
            $('#keteranganText').hide();
            $('.view-mode').hide();
            $('#keteranganTextarea').show();
            $('.edit-mode').show();
            $('#keteranganTextarea').focus();
        }
        
        function cancelEdit() {
            $('#keteranganTextarea').val(originalKeterangan);
            $('#keteranganTextarea').hide();
            $('.edit-mode').hide();
            $('#keteranganText').show();
            $('.view-mode').show();
        }
        
        function saveKeterangan() {
            const keterangan = $('#keteranganTextarea').val();
            const srqId = <?= $data_srq['id'] ?>;
            
            $.ajax({
                url: 'update_srq_keterangan.php',
                type: 'POST',
                data: {
                    srq_id: srqId,
                    keterangan: keterangan
                },
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        $('#keteranganText').text(keterangan);
                        $('#keteranganTextarea').hide();
                        $('.edit-mode').hide();
                        $('#keteranganText').show();
                        $('.view-mode').show();
                        showNotification('Keterangan berhasil diperbarui', 'success');
                    } else {
                        showNotification('Gagal memperbarui keterangan: ' + response.message, 'error');
                    }
                },
                error: function() {
                    showNotification('Terjadi kesalahan saat memperbarui keterangan', 'error');
                }
            });
        }
        
        function showNotification(message, type) {
            const notification = $('#notification');
            notification.text(message);
            notification.removeClass('success error').addClass(type);
            notification.fadeIn();
            
            setTimeout(function() {
                notification.fadeOut();
            }, 3000);
        }
        
        // Handle Enter key in textarea
        $('#keteranganTextarea').on('keydown', function(e) {
            if (e.ctrlKey && e.keyCode === 13) {
                e.preventDefault();
                saveKeterangan();
            }
        });
        
        // Fungsi untuk menutup popup (komunikasi dengan parent window)
        function closePopup() {
            if (window.parent && window.parent.closePopup) {
                window.parent.closePopup();
            } else {
                // Fallback jika diakses langsung
                window.close();
            }
        }
        
        // Deteksi jika diakses dalam iframe
        if (window !== window.top) {
            // Diakses dalam iframe, sembunyikan tombol close default
            $('.popup-close-container').show();
        } else {
            // Diakses langsung, sembunyikan tombol close popup
            $('.popup-close-container').hide();
        }
    </script>
</body>
</html>
