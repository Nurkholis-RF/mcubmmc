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

    // Get EKG results for this registration
    $query_ekg = $koneksi->query("
        SELECT e.*, d.nama as nama_dokter
        FROM ekg e
        LEFT JOIN dokter d ON e.dokter_pemeriksa = d.nik
        WHERE e.registrasi_mcu_id = '$registrasi_mcu_id'
        LIMIT 1
    ");

    if (!$query_ekg) {
        throw new Exception("Error query EKG");
    }

    if ($query_ekg->num_rows === 0) {
        // Jika tidak ada hasil EKG, tetap tampilkan data pasien dengan pesan
        $data_ekg = [
            'id' => 0,
            'tanggal_periksa' => date('Y-m-d'),
            'heart_rhythm' => '',
            'hr' => '',
            'p_wave' => '',
            'pr_interval' => '',
            'qrs_wave' => '',
            'conclusion' => '',
            'foto_ekg' => '',
            'nama_dokter' => 'Dokter Pemeriksa'
        ];
        $has_ekg_data = false;
    } else {
        $data_ekg = $query_ekg->fetch_assoc();
        $has_ekg_data = true;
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
    <title>Hasil EKG - <?= htmlspecialchars($nama_pasien) ?> (<?= htmlspecialchars($no_rekam_medis) ?>)</title>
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
            max-width: 900px;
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
        
        /* EKG DATA GRID */
        .ekg-data-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .ekg-data-item {
            background-color: #f8f9fa;
            border-radius: 5px;
            padding: 15px;
            border-left: 3px solid #1e5799;
        }
        
        .ekg-data-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 5px;
            font-size: 12pt;
        }
        
        .ekg-data-value {
            font-size: 14pt;
            font-weight: 500;
        }
        
        /* EKG IMAGE */
        .ekg-image-container {
            margin: 20px 0;
            text-align: center;
        }
        
        .ekg-image {
            max-width: 100%;
            border: 1px solid #e1e8ed;
            border-radius: 5px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        }
        
        /* CONCLUSION BOX */
        .conclusion-box {
            background-color: #f8f9fa;
            border: 1px solid #e1e8ed;
            border-left: 3px solid #1e5799;
            border-radius: 5px;
            padding: 15px;
            margin: 20px 0;
        }
        
        .conclusion-box .conclusion-label {
            font-weight: 600;
            color: #1e5799;
            margin-bottom: 10px;
            font-size: 14pt;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .conclusion-box .conclusion-text {
            font-size: 12pt;
            line-height: 1.6;
            white-space: pre-wrap;
        }
        
        .conclusion-textarea {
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
            <h1>HASIL PEMERIKSAAN EKG</h1>
            <h2>Elektrokardiogram</h2>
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
                    <div class="info-value"><?= date('d-m-Y', strtotime($data_ekg['tanggal_periksa'])) ?></div>
                </div>
            </div>
        </div>
        
        <div class="content">
            <?php if (!$has_ekg_data): ?>
                <div class="empty-message">
                    <h3>Belum Ada Data Hasil Pemeriksaan EKG</h3>
                    <p>Data hasil pemeriksaan EKG untuk pasien ini belum tersedia.</p>
                </div>
            <?php else: ?>
                <div class="section-title">HASIL PEMERIKSAAN EKG</div>
                
                <div class="ekg-data-grid">
                    <div class="ekg-data-item">
                        <div class="ekg-data-label">Irama Jantung</div>
                        <div class="ekg-data-value"><?= htmlspecialchars($data_ekg['heart_rhythm']) ?></div>
                    </div>
                    <div class="ekg-data-item">
                        <div class="ekg-data-label">Heart Rate (HR)</div>
                        <div class="ekg-data-value"><?= htmlspecialchars($data_ekg['hr']) ?> bpm</div>
                    </div>
                    <div class="ekg-data-item">
                        <div class="ekg-data-label">Gelombang P</div>
                        <div class="ekg-data-value"><?= htmlspecialchars($data_ekg['p_wave']) ?></div>
                    </div>
                    <div class="ekg-data-item">
                        <div class="ekg-data-label">Interval PR</div>
                        <div class="ekg-data-value"><?= htmlspecialchars($data_ekg['pr_interval']) ?></div>
                    </div>
                    <div class="ekg-data-item">
                        <div class="ekg-data-label">Gelombang QRS</div>
                        <div class="ekg-data-value"><?= htmlspecialchars($data_ekg['qrs_wave']) ?></div>
                    </div>
                    <div class="ekg-data-item">
                        <div class="ekg-data-label">Dokter Pemeriksa</div>
                        <div class="ekg-data-value"><?= htmlspecialchars($data_ekg['nama_dokter']) ?></div>
                    </div>
                </div>
                
                <?php if (!empty($data_ekg['foto_ekg'])): ?>
                <div class="ekg-image-container">
                    <img src="../uploads/ekg/<?= htmlspecialchars($data_ekg['foto_ekg']) ?>" alt="Hasil EKG" class="ekg-image">
                </div>
                <?php endif; ?>
                
                <div class="conclusion-box">
                    <div class="conclusion-label">
                        KESIMPULAN
                        <div class="view-mode">
                            <button class="edit-btn" onclick="editConclusion()">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                        </div>
                        <div class="edit-mode">
                            <button class="save-btn" onclick="saveConclusion()">
                                <i class="fas fa-save"></i> Simpan
                            </button>
                            <button class="cancel-btn" onclick="cancelEdit()">
                                <i class="fas fa-times"></i> Batal
                            </button>
                        </div>
                    </div>
                    <div class="conclusion-text view-mode" id="conclusionText"><?= htmlspecialchars($data_ekg['conclusion']) ?></div>
                    <textarea class="conclusion-textarea edit-mode" id="conclusionTextarea"><?= htmlspecialchars($data_ekg['conclusion']) ?></textarea>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="footer">
            <div class="footer-info">
                Dokter Pemeriksa: <?= htmlspecialchars($data_ekg['nama_dokter']) ?>
            </div>
            <div class="footer-info">
                Dicetak pada: <?= date('d/m/Y H:i') ?>
            </div>
        </div>
        
        <div class="button-container">
            <button onclick="window.print()" class="btn">Cetak</button>
            <button onclick="window.close()" class="btn btn-secondary">Tutup</button>
        </div>
    </div>
    
    <div class="notification" id="notification"></div>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        let originalConclusion = '';
        
        function editConclusion() {
            originalConclusion = $('#conclusionText').text();
            $('#conclusionText').hide();
            $('.view-mode').hide();
            $('#conclusionTextarea').show();
            $('.edit-mode').show();
            $('#conclusionTextarea').focus();
        }
        
        function cancelEdit() {
            $('#conclusionTextarea').val(originalConclusion);
            $('#conclusionTextarea').hide();
            $('.edit-mode').hide();
            $('#conclusionText').show();
            $('.view-mode').show();
        }
        
        function saveConclusion() {
            const conclusion = $('#conclusionTextarea').val();
            const ekgId = <?= $data_ekg['id'] ?>;
            
            $.ajax({
                url: 'update_ekg_conclusion.php',
                type: 'POST',
                data: {
                    ekg_id: ekgId,
                    conclusion: conclusion
                },
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        $('#conclusionText').text(conclusion);
                        $('#conclusionTextarea').hide();
                        $('.edit-mode').hide();
                        $('#conclusionText').show();
                        $('.view-mode').show();
                        showNotification('Kesimpulan berhasil diperbarui', 'success');
                    } else {
                        showNotification('Gagal memperbarui kesimpulan: ' + response.message, 'error');
                    }
                },
                error: function() {
                    showNotification('Terjadi kesalahan saat memperbarui kesimpulan', 'error');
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
        $('#conclusionTextarea').on('keydown', function(e) {
            if (e.ctrlKey && e.keyCode === 13) {
                e.preventDefault();
                saveConclusion();
            }
        });
    </script>
</body>
</html>
