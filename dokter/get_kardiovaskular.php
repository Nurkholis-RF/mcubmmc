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

    // Get Cardiovascular Scores results for this registration
    $query_cv = $koneksi->query("
        SELECT c.*, d.nama as nama_dokter
        FROM cardiovascular_scores c
        LEFT JOIN dokter d ON c.dokter_pemeriksa = d.nik
        WHERE c.registrasi_mcu_id = '$registrasi_mcu_id'
        LIMIT 1
    ");

    if (!$query_cv) {
        throw new Exception("Error query Cardiovascular Scores");
    }

    if ($query_cv->num_rows === 0) {
        // Jika tidak ada hasil Cardiovascular Scores
        $data_cv = [
            'id' => 0,
            'tanggal_pemeriksaan' => date('Y-m-d'),
            'total_jcs' => 0,
            'total_frs' => 0,
            'kategori_jcs' => '',
            'kategori_frs' => '',
            'keterangan' => '',
            'nama_dokter' => 'Dokter Pemeriksa'
        ];
        $has_cv_data = false;
    } else {
        $data_cv = $query_cv->fetch_assoc();
        $has_cv_data = true;
        
        // Tentukan warna kategori JCS
        $kategori_jcs = $data_cv['kategori_jcs'] ?? '';
        $jcs_color = 'secondary';
        if ($kategori_jcs === 'Rendah') $jcs_color = 'success';
        elseif ($kategori_jcs === 'Sedang') $jcs_color = 'warning';
        elseif ($kategori_jcs === 'Tinggi') $jcs_color = 'danger';
        $data_cv['jcs_color'] = $jcs_color;
        
        // Tentukan warna kategori FRS
        $kategori_frs = $data_cv['kategori_frs'] ?? '';
        $frs_color = 'secondary';
        if ($kategori_frs === 'Rendah') $frs_color = 'success';
        elseif ($kategori_frs === 'Sedang') $frs_color = 'warning';
        elseif ($kategori_frs === 'Tinggi') $frs_color = 'danger';
        $data_cv['frs_color'] = $frs_color;
    }

} catch (Exception $e) {
    exit('<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hasil Cardiovascular Scores - <?= htmlspecialchars($nama_pasien) ?> (<?= htmlspecialchars($no_rekam_medis) ?>)</title>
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
        
        .badge-success { background-color: #28a745; }
        .badge-warning { background-color: #ffc107; color: #212529; }
        .badge-danger { background-color: #dc3545; }
        .badge-secondary { background-color: #6c757d; }
        
        /* DETAIL SCORES GRID */
        .detail-scores-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .detail-score-box {
            background-color: #f8f9fa;
            border-radius: 5px;
            padding: 15px;
            border: 1px solid #e1e8ed;
        }
        
        .detail-score-header {
            font-weight: 600;
            color: #1e5799;
            font-size: 14pt;
            margin-bottom: 15px;
            padding-bottom: 5px;
            border-bottom: 1px solid #dee2e6;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .detail-score-item {
            display: flex;
            justify-content: space-between;
            padding: 8px 0;
            border-bottom: 1px dashed #dee2e6;
        }
        
        .detail-score-item:last-child {
            border-bottom: none;
        }
        
        .detail-score-label {
            font-weight: 500;
            color: #555;
        }
        
        .detail-score-point {
            font-weight: 600;
            color: #1e5799;
        }
        
        .detail-score-total {
            margin-top: 10px;
            padding-top: 10px;
            border-top: 2px solid #dee2e6;
            font-weight: 600;
            font-size: 13pt;
            display: flex;
            justify-content: space-between;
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
        
        /* TOMBOL */
        .button-container {
            padding: 15px 20px;
            text-align: center;
            background-color: #f8f9fa;
        }
        
        .btn {
            padding: 8px 16px;
            background-color: #1e5799;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12pt;
            margin: 0 5px;
        }
        
        .btn:hover {
            background-color: #16467e;
        }
        
        .btn-secondary {
            background-color: #6c757d;
        }
        
        .btn-secondary:hover {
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
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>HASIL CARDIOVASCULAR RISK SCORES</h1>
            <h2>Penilaian Risiko Kardiovaskular</h2>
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
                    <div class="info-label">Tanggal Pemeriksaan</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($data_cv['tanggal_pemeriksaan'])) ?></div>
                </div>
            </div>
        </div>
        
        <div class="content">
            <?php if (!$has_cv_data): ?>
                <div class="empty-message">
                    <h3>Belum Ada Data Cardiovascular Risk Scores</h3>
                    <p>Data penilaian risiko kardiovaskular untuk pasien ini belum tersedia.</p>
                </div>
            <?php else: ?>
                <div class="section-title">RINGKASAN HASIL PENILAIAN RISIKO</div>
                
                <div class="score-summary">
                    <div class="score-item">
                        <div class="score-label">JCS Score (Jantung)</div>
                        <div class="score-value">
                            <?= htmlspecialchars($data_cv['total_jcs']) ?>
                            <?php if (!empty($data_cv['kategori_jcs'])): ?>
                                <span class="score-badge badge-<?= $data_cv['jcs_color'] ?>">
                                    <?= htmlspecialchars($data_cv['kategori_jcs']) ?>
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Framingham Risk Score</div>
                        <div class="score-value">
                            <?= htmlspecialchars($data_cv['total_frs']) ?>
                            <?php if (!empty($data_cv['kategori_frs'])): ?>
                                <span class="score-badge badge-<?= $data_cv['frs_color'] ?>">
                                    <?= htmlspecialchars($data_cv['kategori_frs']) ?>
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Dokter Pemeriksa</div>
                        <div class="score-value"><?= htmlspecialchars($data_cv['nama_dokter']) ?></div>
                    </div>
                    <div class="score-item">
                        <div class="score-label">Kategori Risiko</div>
                        <div class="score-value">
                            <small>
                                <strong>JCS:</strong> Rendah (0-5), Sedang (6-10), Tinggi (11+)<br>
                                <strong>FRS:</strong> Rendah (0-10), Sedang (11-20), Tinggi (21+)
                            </small>
                        </div>
                    </div>
                </div>
                
                <div class="section-title">DETAIL PERHITUNGAN SCORE</div>
                
                <div class="detail-scores-grid">
                    <!-- JCS SCORE -->
                    <div class="detail-score-box">
                        <div class="detail-score-header">
                            <span>JCS SCORE</span>
                            <span class="badge badge-<?= $data_cv['jcs_color'] ?>">
                                <?= htmlspecialchars($data_cv['kategori_jcs']) ?>
                            </span>
                        </div>
                        
                        <div class="detail-score-item">
                            <span class="detail-score-label">Jenis Kelamin</span>
                            <span class="detail-score-point"><?= htmlspecialchars($data_cv['jcs_gender']) ?></span>
                        </div>
                        <div class="detail-score-item">
                            <span class="detail-score-label">Umur</span>
                            <span class="detail-score-point"><?= htmlspecialchars($data_cv['jcs_umur']) ?></span>
                        </div>
                        <div class="detail-score-item">
                            <span class="detail-score-label">Tekanan Darah</span>
                            <span class="detail-score-point"><?= htmlspecialchars($data_cv['jcs_tekanan_darah']) ?></span>
                        </div>
                        <div class="detail-score-item">
                            <span class="detail-score-label">Indeks Massa Tubuh (IMT)</span>
                            <span class="detail-score-point"><?= htmlspecialchars($data_cv['jcs_imt']) ?></span>
                        </div>
                        <div class="detail-score-item">
                            <span class="detail-score-label">Merokok</span>
                            <span class="detail-score-point"><?= htmlspecialchars($data_cv['jcs_merokok']) ?></span>
                        </div>
                        <div class="detail-score-item">
                            <span class="detail-score-label">Diabetes Mellitus</span>
                            <span class="detail-score-point"><?= htmlspecialchars($data_cv['jcs_dm']) ?></span>
                        </div>
                        <div class="detail-score-item">
                            <span class="detail-score-label">Aktivitas Fisik</span>
                            <span class="detail-score-point"><?= htmlspecialchars($data_cv['jcs_aktivitas']) ?></span>
                        </div>
                        
                        <div class="detail-score-total">
                            <span>Total Score:</span>
                            <span class="detail-score-point"><?= htmlspecialchars($data_cv['total_jcs']) ?></span>
                        </div>
                    </div>
                    
                    <!-- FRAMINGHAM RISK SCORE -->
                    <div class="detail-score-box">
                        <div class="detail-score-header">
                            <span>FRAMINGHAM RISK SCORE</span>
                            <span class="badge badge-<?= $data_cv['frs_color'] ?>">
                                <?= htmlspecialchars($data_cv['kategori_frs']) ?>
                            </span>
                        </div>
                        
                        <div class="detail-score-item">
                            <span class="detail-score-label">Umur</span>
                            <span class="detail-score-point"><?= htmlspecialchars($data_cv['frs_umur']) ?></span>
                        </div>
                        <div class="detail-score-item">
                            <span class="detail-score-label">Kolesterol Total</span>
                            <span class="detail-score-point"><?= htmlspecialchars($data_cv['frs_kolesterol']) ?></span>
                        </div>
                        <div class="detail-score-item">
                            <span class="detail-score-label">Kolesterol HDL</span>
                            <span class="detail-score-point"><?= htmlspecialchars($data_cv['frs_hdl']) ?></span>
                        </div>
                        <div class="detail-score-item">
                            <span class="detail-score-label">Tekanan Darah</span>
                            <span class="detail-score-point"><?= htmlspecialchars($data_cv['frs_td']) ?></span>
                        </div>
                        <div class="detail-score-item">
                            <span class="detail-score-label">Diabetes Mellitus</span>
                            <span class="detail-score-point"><?= htmlspecialchars($data_cv['frs_dm']) ?></span>
                        </div>
                        <div class="detail-score-item">
                            <span class="detail-score-label">Merokok</span>
                            <span class="detail-score-point"><?= htmlspecialchars($data_cv['frs_smoking']) ?></span>
                        </div>
                        
                        <div class="detail-score-total">
                            <span>Total Score:</span>
                            <span class="detail-score-point"><?= htmlspecialchars($data_cv['total_frs']) ?></span>
                        </div>
                    </div>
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
                    <div class="keterangan-text view-mode" id="keteranganText"><?= htmlspecialchars($data_cv['keterangan']) ?></div>
                    <textarea class="keterangan-textarea edit-mode" id="keteranganTextarea"><?= htmlspecialchars($data_cv['keterangan']) ?></textarea>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="footer">
            <div class="footer-info">
                Dokter Pemeriksa: <?= htmlspecialchars($data_cv['nama_dokter']) ?>
            </div>
        </div>
        
        <div class="button-container">
            <button onclick="window.close()" class="btn btn-secondary">
                <i class="fas fa-times mr-1"></i> Tutup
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
            const cvId = <?= $data_cv['id'] ?>;
            
            $.ajax({
                url: 'update_cardiovascular_keterangan.php',
                type: 'POST',
                data: {
                    cv_id: cvId,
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
    </script>
</body>
</html>
