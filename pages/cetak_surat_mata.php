<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
if (!isset($_SESSION['user'])) {
    header("Location: ../login.php");
    exit;
}

include __DIR__ . '/../conf/koneksi.php';

// Validasi ID pemeriksaan
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    exit('<div style="padding: 20px; color: #721c24; background-color: #f8d7da; border: 1px solid #f5c6cb; border-radius: 5px;">ID pemeriksaan tidak valid</div>');
}

$id = (int)$_GET['id'];

/**
 * Generate QR Code using QR Server API
 */
function generateQRCode($data) {
    $baseUrl = 'https://api.qrserver.com/v1/create-qr-code/';
    $params = [
        'size' => '100x100',
        'data' => urlencode($data),
        'margin' => 0,
        'format' => 'png',
        'color' => '000000',
        'bgcolor' => 'FFFFFF',
        'ecc' => 'L'
    ];
    return $baseUrl . '?' . http_build_query($params);
}

try {
    // Query data pemeriksaan dengan relasi tabel
    $query = $koneksi->prepare("
        SELECT 
            pm.*,
            p.nm_pasien,
            p.no_ktp,
            p.jk,
            p.tmp_lahir,
            p.tgl_lahir,
            p.alamat,
            TIMESTAMPDIFF(YEAR, p.tgl_lahir, CURDATE()) AS umur_hitung,
            p.pekerjaan,
            p.nip,
            p.perusahaan_pasien,
            r.tanggal as tanggal_registrasi,
            r.jenis_pembiayaan,
            r.kode_perusahaan,
            IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan,
            d.nama as nama_dokter,
            d.jabatan as jabatan_dokter,
            d.sip as sip_dokter
        FROM pemeriksaan_mata pm
        JOIN pasien p ON pm.no_rkm_medis = p.no_rkm_medis
        JOIN registrasi_mcu r ON pm.registrasi_mcu_id = r.id
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        LEFT JOIN dokter d ON pm.dokter_id = d.nik
        WHERE pm.id = ?
    ");
    
    if (!$query) {
        throw new Exception("Prepare statement failed: " . $koneksi->error);
    }
    
    $query->bind_param("i", $id);
    $query->execute();
    $result = $query->get_result();
    $data = $result->fetch_assoc();

    if (!$data) {
        throw new Exception("Data pemeriksaan mata tidak ditemukan untuk ID $id");
    }

    // Konfigurasi klinik
    $config_klinik = [
        'nama' => 'KLINIK MATA BHINA MIGAS MEDICAL CENTER',
        'alamat' => 'Cepu, Jawa Tengah',
        'kota' => 'Cepu'
    ];
    
    // Data dokter (default jika tidak ditemukan di database)
    $nama_dokter = !empty($data['nama_dokter']) ? $data['nama_dokter'] : 'dr. Eko Widayanto, Sp.M., M.Ked.Klin.';
    $sip_dokter = !empty($data['sip_dokter']) ? $data['sip_dokter'] : 'MR33162503001334';
    $jabatan_dokter = !empty($data['jabatan_dokter']) ? $data['jabatan_dokter'] : 'Dokter Spesialis Mata';
    
    // Format data pasien
    $jk_singkat = ($data['jk'] == 'L') ? 'L' : 'P';
    $jk_penuh = ($data['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
    $umur = !empty($data['umur_hitung']) ? $data['umur_hitung'] : '-';
    
    // Format tanggal lahir
    $tgl_lahir = !empty($data['tgl_lahir']) ? date('d/m/Y', strtotime($data['tgl_lahir'])) : '-';
    
    // Alamat
    $alamat = !empty($data['alamat']) ? $data['alamat'] : '-';
    
    // Format tanggal surat
    if (!empty($data['tanggal_surat'])) {
        $tanggal_surat = date('d/m/Y', strtotime($data['tanggal_surat']));
        $tanggal_surat_format = date('Ymd', strtotime($data['tanggal_surat']));
    } else {
        $tanggal_surat = date('d/m/Y');
        $tanggal_surat_format = date('Ymd');
    }
    
    // Nilai pemeriksaan dengan default value
    $default_value = '-';
    $tajam_kanan = !empty($data['tajam_penglihatan_kanan']) ? $data['tajam_penglihatan_kanan'] : $default_value;
    $tajam_kiri = !empty($data['tajam_penglihatan_kiri']) ? $data['tajam_penglihatan_kiri'] : $default_value;
    $koreksi_kanan = !empty($data['koreksi_kanan']) ? $data['koreksi_kanan'] : $default_value;
    $koreksi_kiri = !empty($data['koreksi_kiri']) ? $data['koreksi_kiri'] : $default_value;
    $lapang_kanan = !empty($data['lapang_pandang_kanan']) ? $data['lapang_pandang_kanan'] : $default_value;
    $lapang_kiri = !empty($data['lapang_pandang_kiri']) ? $data['lapang_pandang_kiri'] : $default_value;
    $stereoskopik = !empty($data['penglihatan_stereoskopik']) ? $data['penglihatan_stereoskopik'] : $default_value;
    $kelainan_kanan = !empty($data['kelainan_mata_kanan']) ? $data['kelainan_mata_kanan'] : $default_value;
    $kelainan_kiri = !empty($data['kelainan_mata_kiri']) ? $data['kelainan_mata_kiri'] : $default_value;
    
    // Persepsi warna
    $persepsi_warna = !empty($data['persepsi_warna']) ? $data['persepsi_warna'] : 'BAIK';
    
    // Kesimpulan
    $kesimpulan = !empty($data['kesimpulan']) ? $data['kesimpulan'] : 'FIT TO WORK';
    
    // Keperluan
    $keperluan = !empty($data['keperluan']) ? $data['keperluan'] : '-';
    
    // Nomor surat
    $nomor_surat = !empty($data['nomor_surat']) ? $data['nomor_surat'] : '599/59.0.1.000.4.7.1.1.2.0.26';
    
    // Generate QR Code untuk dokter
    $qrDataDokter = sprintf(
        "PEMERIKSAAN MATA|DOKTER:%s|KLINIK:%s|TANGGAL:%s|LOKASI:%s",
        $nama_dokter,
        $config_klinik['nama'],
        $tanggal_surat_format,
        $config_klinik['alamat']
    );
    $qrCodeDokter = generateQRCode($qrDataDokter);

} catch (Exception $e) {
    error_log("Error: " . $e->getMessage());
    $errorMessage = $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Surat Keterangan Kesehatan Mata - <?= htmlspecialchars($data['nm_pasien'] ?? '') ?></title>
    <style>
        /* RESET STYLE UNTUK CETAK */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Times New Roman', Times, serif;
            font-size: 12pt;
            width: 100%;
            margin: 0;
            padding: 0;
            line-height: 1.5;
            color: #000;
            background: #fff;
        }
        
        /* SETTING HALAMAN CETAK A4 PORTRAIT */
        @page {
            size: A4;
            margin: 1.5cm 1.5cm 1.5cm 1.5cm;
        }
        
        @media print {
            body {
                width: 100%;
                margin: 0;
                padding: 0;
                font-size: 12pt;
            }
            
            .container {
                width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
            }
            
            .no-print {
                display: none !important;
            }
            
            .page-break {
                page-break-after: always;
            }
            
            /* Pastikan border dotted tercetak */
            .form-value, .exam-value, .keperluan-row .form-value {
                border-bottom: 1px dotted #000 !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            
            /* Pastikan strikethrough tercetak */
            .strikethrough {
                text-decoration: line-through !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }
        
        .container {
            width: 100%;
            max-width: 19cm;
            margin: 0 auto;
            padding: 0;
        }
        
        /* HEADER */
        .header {
            width: 100%;
            margin-bottom: 15px;
        }
        
        /* TITLE SECTION */
        .title-section {
            text-align: center;
            margin: 15px 0 10px 0;
        }
        
        .title-section h1 {
            font-size: 18pt;
            font-weight: bold;
            text-transform: uppercase;
            margin: 0;
            padding: 0;
        }
        
        .title-section .nomor {
            font-size: 12pt;
            font-weight: bold;
            margin-top: 3px;
        }
        
        /* DOCTOR SECTION */
        .doctor-section {
            margin: 5px 0 10px 0;
        }
        
        .doctor-table {
            width: 70%;
            border-collapse: collapse;
        }
        
        .doctor-table td {
            padding: 2px 0;
            vertical-align: top;
        }
        
        .doctor-table .value {
            border-bottom: 1px dotted #000;
            padding-left: 5px;
        }
        
        /* FORM STYLES - Perbaikan untuk garis putus-putus */
        .form-row {
            display: flex;
            align-items: baseline;
            margin: 2px 0;
            width: 100%;
            min-height: 28px;
        }
        
        .form-label {
            width: 100px;
            flex-shrink: 0;
            font-weight: normal;
        }
        
        .form-sep {
            width: 15px;
            text-align: center;
            flex-shrink: 0;
        }
        
        .form-value {
            flex: 1;
            border-bottom: 1px dotted #000 !important;
            min-height: 24px;
            position: relative;
            margin-left: 5px;
        }
        
        .form-text {
            position: relative;
            top: 2px;
            background: #fff;
            display: inline-block;
            padding: 0 5px 0 0;
            max-width: 100%;
            word-break: break-word;
        }
        
        /* Untuk nilai default (-) */
        .form-text.default-value {
            color: #666;
            font-style: italic;
        }
        
        /* PATIENT SECTION */
        .patient-section {
            margin: 5px 0 10px 0;
        }
        
        /* EXAMINATION SECTION */
        .exam-title {
            font-weight: bold;
            margin: 8px 0 2px 0;
        }
        
        .exam-sub {
            margin-left: 25px;
            display: flex;
            align-items: baseline;
            min-height: 28px;
            width: 100%;
        }
        
        .exam-label {
            width: 100px;
            flex-shrink: 0;
        }
        
        .exam-sep {
            width: 10px;
            text-align: center;
            flex-shrink: 0;
        }
        
        .exam-value {
            flex: 1;
            border-bottom: 1px dotted #000 !important;
            min-height: 24px;
            position: relative;
            margin-left: 5px;
        }
        
        .exam-text {
            position: relative;
            top: 2px;
            background: #fff;
            display: inline-block;
            padding: 0 5px 0 0;
        }
        
        /* CHECKBOX STYLES */
        .checkbox-group {
            margin-left: 25px;
        }
        
        .checkbox-item {
            display: flex;
            align-items: center;
            margin: 0;
        }
        
        .checkbox-item .box {
            width: 18px;
            font-size: 14pt;
            margin-right: 5px;
        }
        
        /* STRIKETHROUGH STYLES */
        .strikethrough {
            text-decoration: line-through;
            color: #666;
        }
        
        /* CONCLUSION SECTION */
        .conclusion-title {
            font-weight: bold;
            margin: 10px 0 2px 0;
        }
        
        .keperluan-row {
            display: flex;
            align-items: baseline;
            margin: 10px 0;
            width: 100%;
        }
        
        .keperluan-label {
            font-weight: bold;
            white-space: nowrap;
            margin-right: 5px;
        }
        
        .keperluan-row .form-value {
            flex: 1;
            border-bottom: 1px dotted #000 !important;
            min-height: 24px;
            margin-left: 5px;
        }
        
        /* CLOSING TEXT */
        .closing-text {
            margin: 15px 0 25px 0;
            font-style: italic;
        }
        
        /* SIGNATURE SECTION - DIPERBAIKI: KANAN DENGAN KONTEN RATA TENGAH VERTIKAL */
        .signature-section {
            margin-top: 20px;
            width: 100%;
            display: flex;
            flex-direction: column;
            align-items: flex-end; /* Posisi di kanan */
        }
        
        .signature-wrapper {
            display: flex;
            flex-direction: column;
            align-items: center; /* Konten rata tengah vertikal */
            text-align: center;
            width: auto;
        }
        
        .signature-date {
            margin-bottom: 10px;
            width: 100%;
        }
        
        .qr-wrapper {
            display: flex;
            flex-direction: column;
            align-items: center;
            margin-bottom: 10px;
        }
        
        .qr-container {
            width: 75px;
            height: 75px;
            margin-bottom: 3px;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
            padding: 3px;
            background: #fff;
        }
        
        .qr-container img {
            width: 100%;
            height: auto;
            display: block;
        }
        
        .qr-info {
            font-size: 8pt;
            color: #666;
            margin-top: 2px;
        }
        
        .doctor-name {
            font-weight: bold;
            text-decoration: underline;
            margin-bottom: 2px;
        }
        
        .doctor-sip {
            font-size: 11pt;
        }
        
        /* PRINT BUTTON - HANYA TAMPIL DI LAYAR */
        .print-actions {
            text-align: center;
            margin: 30px 0;
            padding: 20px;
            background-color: #f8f9fa;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        .btn {
            padding: 12px 30px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 12pt;
            font-family: Arial, sans-serif;
            margin: 0 10px;
            transition: all 0.3s ease;
            font-weight: bold;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        .btn-print {
            background: linear-gradient(135deg, #4CAF50, #45a049);
            color: white;
            border: 1px solid #3d8b40;
        }
        
        .btn-print:hover {
            background: linear-gradient(135deg, #45a049, #3d8b40);
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.2);
        }
        
        .btn-close {
            background: linear-gradient(135deg, #dc3545, #c82333);
            color: white;
            border: 1px solid #bd2130;
        }
        
        .btn-close:hover {
            background: linear-gradient(135deg, #c82333, #bd2130);
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.2);
        }
        
        /* ERROR MESSAGE */
        .error-container {
            padding: 20px;
            color: #721c24;
            background-color: #f8d7da;
            border: 1px solid #f5c6cb;
            border-radius: 5px;
            margin: 30px;
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- HEADER -->
        <?php include __DIR__ . '/../includes/header_cetak.php'; ?>
        
        <?php if (isset($errorMessage)): ?>
            <div class="error-container">
                <strong>ERROR:</strong> <?= htmlspecialchars($errorMessage) ?>
            </div>
        <?php else: ?>
        
        <!-- TITLE -->
        <div class="title-section">
            <h1>SURAT KETERANGAN KESEHATAN MATA</h1>
            <div class="nomor">No. <?= htmlspecialchars($nomor_surat) ?></div>
        </div>
        
        <!-- DOCTOR IDENTITY -->
        <div class="doctor-section">
            <p>Yang bertanda tangan di bawah ini:</p>
            <table class="doctor-table">
                <tr>
                    <td style="width: 60px;">Nama</td>
                    <td style="width: 10px;">:</td>
                    <td class="value"><?= htmlspecialchars($nama_dokter) ?></td>
                </tr>
                <tr>
                    <td>Jabatan</td>
                    <td>:</td>
                    <td class="value"><?= htmlspecialchars($jabatan_dokter) ?></td>
                </tr>
            </table>
        </div>
        
        <div class="mt-2"></div>
        
        <!-- PATIENT IDENTITY -->
        <div class="patient-section">
            <p>Menerangkan bahwa hari ini telah memeriksa kesehatan mata :</p>
            
            <div class="form-row">
                <span class="form-label">Nama</span>
                <span class="form-sep">:</span>
                <div class="form-value">
                    <span class="form-text"><?= htmlspecialchars($data['nm_pasien'] ?? '-') ?></span>
                </div>
            </div>
            
            <div class="form-row">
                <span class="form-label">No. RM</span>
                <span class="form-sep">:</span>
                <div class="form-value">
                    <span class="form-text"><?= htmlspecialchars($data['no_rkm_medis'] ?? '-') ?></span>
                </div>
            </div>
            
            <div class="form-row">
                <span class="form-label">Jenis Kelamin</span>
                <span class="form-sep">:</span>
                <div class="form-value">
                    <span class="form-text"><?= $jk_singkat ?> / <?= $jk_penuh ?></span>
                </div>
            </div>
            
            <div class="form-row">
                <span class="form-label">Tanggal Lahir</span>
                <span class="form-sep">:</span>
                <div class="form-value">
                    <span class="form-text"><?= $tgl_lahir ?> (<?= $umur ?> Th)</span>
                </div>
            </div>
            
            <div class="form-row">
                <span class="form-label">Alamat</span>
                <span class="form-sep">:</span>
                <div class="form-value">
                    <span class="form-text"><?= htmlspecialchars($alamat) ?></span>
                </div>
            </div>
        </div>
        
        <!-- EXAMINATION RESULTS -->
        <div class="exam-title">Dengan Hasil Pemeriksaan :</div>
        
        <!-- Visual Acuity -->
        <div class="exam-title" style="font-weight: 500;">Tajam Penglihatan</div>
        <div class="exam-sub">
            <span class="exam-label">Mata Kanan</span>
            <span class="exam-sep">:</span>
            <div class="exam-value">
                <span class="exam-text"><?= htmlspecialchars($tajam_kanan) ?></span>
            </div>
        </div>
        <div class="exam-sub">
            <span class="exam-label">Mata Kiri</span>
            <span class="exam-sep">:</span>
            <div class="exam-value">
                <span class="exam-text"><?= htmlspecialchars($tajam_kiri) ?></span>
            </div>
        </div>
        
        <!-- With Correction -->
        <div class="exam-title" style="font-weight: 500;">Dengan Koreksi</div>
        <div class="exam-sub">
            <span class="exam-label">Mata Kanan</span>
            <span class="exam-sep">:</span>
            <div class="exam-value">
                <span class="exam-text"><?= htmlspecialchars($koreksi_kanan) ?></span>
            </div>
        </div>
        <div class="exam-sub">
            <span class="exam-label">Mata Kiri</span>
            <span class="exam-sep">:</span>
            <div class="exam-value">
                <span class="exam-text"><?= htmlspecialchars($koreksi_kiri) ?></span>
            </div>
        </div>
        
        <!-- Color Perception -->
        <div class="exam-title" style="font-weight: 500;">Persepsi Warna</div>
        <div class="checkbox-group">
            <div class="checkbox-item">
                <span class="box"><?= ($persepsi_warna == 'BAIK') ? '☑' : '☐' ?></span>
                <span class="<?= ($persepsi_warna != 'BAIK') ? 'strikethrough' : '' ?>">Baik</span>
            </div>
            <div class="checkbox-item">
                <span class="box"><?= ($persepsi_warna == 'GANGGUAN PERSEPSI PARSIAL') ? '☑' : '☐' ?></span>
                <span class="<?= ($persepsi_warna != 'GANGGUAN PERSEPSI PARSIAL') ? 'strikethrough' : '' ?>">Gangguan Persepsi Parsial</span>
            </div>
            <div class="checkbox-item">
                <span class="box"><?= ($persepsi_warna == 'GANGGUAN PERSEPSI TOTAL') ? '☑' : '☐' ?></span>
                <span class="<?= ($persepsi_warna != 'GANGGUAN PERSEPSI TOTAL') ? 'strikethrough' : '' ?>">Gangguan Persepsi Total</span>
            </div>
        </div>
        
        <!-- Visual Field -->
        <div class="exam-title" style="font-weight: 500;">Lapang Pandangan</div>
        <div class="exam-sub">
            <span class="exam-label">Mata Kanan</span>
            <span class="exam-sep">:</span>
            <div class="exam-value">
                <span class="exam-text"><?= htmlspecialchars($lapang_kanan) ?></span>
            </div>
        </div>
        <div class="exam-sub">
            <span class="exam-label">Mata Kiri</span>
            <span class="exam-sep">:</span>
            <div class="exam-value">
                <span class="exam-text"><?= htmlspecialchars($lapang_kiri) ?></span>
            </div>
        </div>
        
        <!-- Stereoscopic Vision -->
        <div class="exam-title" style="font-weight: 500;">Penglihatan Stereoskopik</div>
        <div class="exam-sub">
            <span class="exam-label">&nbsp;</span>
            <span class="exam-sep">:</span>
            <div class="exam-value">
                <span class="exam-text"><?= htmlspecialchars($stereoskopik) ?></span>
            </div>
        </div>
        
        <!-- Eye Abnormalities -->
        <div class="exam-title" style="font-weight: 500;">Kelainan Cacat / Penyakit</div>
        <div class="exam-sub">
            <span class="exam-label">Mata Kanan</span>
            <span class="exam-sep">:</span>
            <div class="exam-value">
                <span class="exam-text"><?= htmlspecialchars($kelainan_kanan) ?></span>
            </div>
        </div>
        <div class="exam-sub">
            <span class="exam-label">Mata Kiri</span>
            <span class="exam-sep">:</span>
            <div class="exam-value">
                <span class="exam-text"><?= htmlspecialchars($kelainan_kiri) ?></span>
            </div>
        </div>
        
        <!-- CONCLUSION - DENGAN CENTANG DAN STRIKETHROUGH -->
        <div class="conclusion-title">Kesimpulan :</div>
        
        <div class="checkbox-group">
            <div class="checkbox-item">
                <span class="box"><?= ($kesimpulan == 'FIT TO WORK') ? '☑' : '☐' ?></span>
                <span class="<?= ($kesimpulan != 'FIT TO WORK') ? 'strikethrough' : '' ?>">FIT TO WORK</span>
            </div>
            <div class="checkbox-item">
                <span class="box"><?= ($kesimpulan == 'FIT WITH NOTE') ? '☑' : '☐' ?></span>
                <span class="<?= ($kesimpulan != 'FIT WITH NOTE') ? 'strikethrough' : '' ?>">FIT WITH NOTE</span>
            </div>
            <div class="checkbox-item">
                <span class="box"><?= ($kesimpulan == 'UNFIT') ? '☑' : '☐' ?></span>
                <span class="<?= ($kesimpulan != 'UNFIT') ? 'strikethrough' : '' ?>">UNFIT</span>
            </div>
        </div>
        
        <div class="keperluan-row">
            <span class="keperluan-label">Surat Keterangan ini dipergunakan untuk keperluan</span>
            <div class="form-value">
                <span class="form-text"><?= htmlspecialchars($keperluan) ?></span>
            </div>
        </div>
        
        <!-- CLOSING -->
        <div class="closing-text">
            Demikian surat keterangan ini dibuat dengan sebenar-benarnya dan untuk dipergunakan semestinya.
        </div>
        
        <!-- SIGNATURE WITH QR CODE - KANAN DENGAN KONTEN RATA TENGAH VERTIKAL -->
        <div class="signature-section">
            <div class="signature-wrapper">
                <div class="signature-date">
                    <?= $config_klinik['kota'] ?>, <?= $tanggal_surat ?>
                </div>
                
                <div class="qr-wrapper">
                    <div class="qr-container">
                        <img src="<?= $qrCodeDokter ?>" alt="QR Code Dokter">
                    </div>
                    <div class="qr-info">Digital Signature</div>
                </div>
                
                <div class="doctor-name"><?= htmlspecialchars($nama_dokter) ?></div>
                <div class="doctor-sip">SIP. <?= htmlspecialchars($sip_dokter) ?></div>
            </div>
        </div>
        
        <?php endif; ?>
    </div>
    
    <!-- PRINT BUTTONS - HANYA TAMPIL DI LAYAR -->
    <div class="print-actions no-print">
        <button onclick="window.print()" class="btn btn-print">
            🖨️ Cetak Surat
        </button>
        <button onclick="window.close()" class="btn btn-close">
            ✖️ Tutup
        </button>
    </div>
    
    <script>
    // Fungsi untuk menutup jendela dengan aman
    function closeWindow() {
        // Cek apakah jendela bisa ditutup
        if (window.opener && !window.opener.closed) {
            window.close();
        } else {
            // Jika tidak bisa ditutup (bukan popup), redirect ke halaman sebelumnya
            window.location.href = document.referrer || '../dashboard.php';
        }
    }

    // Event listener untuk tombol Tutup
    document.querySelector('.btn-close')?.addEventListener('click', function(e) {
        e.preventDefault();
        closeWindow();
    });

    // Memastikan semua form-value memiliki border dotted
    document.addEventListener('DOMContentLoaded', function() {
        // Force semua element dengan class form-value dan exam-value
        // untuk memiliki border dotted
        var formValues = document.querySelectorAll('.form-value, .exam-value, .keperluan-row .form-value');
        formValues.forEach(function(el) {
            el.style.borderBottom = '1px dotted #000';
        });
    });

    // AUTO PRINT setelah halaman loaded
    window.onload = function() {
        // Auto print setelah 1000ms (1 detik)
        setTimeout(function() {
            window.print();
        }, 1000);
    };
    
    window.onafterprint = function() {
        // Auto close setelah print selesai
        setTimeout(function() {
            closeWindow();
        }, 1000);
    };
    </script>
</body>
</html>
