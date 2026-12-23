<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
if (!isset($_SESSION['user'])) {
    header("Location: ../login.php");
    exit;
}
if (isset($_GET['print_all']) && $_GET['print_all'] == 'true') {
    // Jangan tampilkan tombol Print, Back, dll
    $is_print_all = true;
} else {
    $is_print_all = false;
}

include __DIR__ . '/../conf/koneksi.php';

// PERBAIKAN: Gunakan registrasi_mcu_id seperti di SRQ 20
if (!isset($_GET['registrasi_mcu_id']) || !is_numeric($_GET['registrasi_mcu_id'])) {
    exit('<div class="alert alert-danger">ID registrasi MCU tidak valid</div>');
}

$registrasi_mcu_id = (int)$_GET['registrasi_mcu_id'];

function generateQRCode($data) {
    $baseUrl = 'https://api.qrserver.com/v1/create-qr-code/';
    $params = [
        'size' => '80x80',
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
    // PERBAIKAN: Get cardiovascular score data based on registrasi_mcu_id seperti di SRQ 20
    $query = $koneksi->prepare("
        SELECT 
            c.*,
            p.nm_pasien,
            p.no_ktp,
            p.jk,
            p.tmp_lahir,
            p.tgl_lahir,
            p.umur as umur_pasien,
            p.pekerjaan,
            p.nip,
            p.perusahaan_pasien,
            rm.tanggal as tanggal_registrasi,
            rm.jenis_pembiayaan,
            pr.nama_perusahaan as perusahaan,
            rm.kode_perusahaan,
            d.nama as nama_dokter, 
            d.sip as sip_dokter
        FROM cardiovascular_scores c 
        JOIN pasien p ON c.no_rkm_medis = p.no_rkm_medis
        JOIN registrasi_mcu rm ON c.registrasi_mcu_id = rm.id
        LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
        LEFT JOIN dokter d ON c.dokter_pemeriksa = d.nik
        WHERE c.registrasi_mcu_id = ?
    ");
    
    $query->bind_param("i", $registrasi_mcu_id);
    $query->execute();
    $result = $query->get_result();
    $data = $result->fetch_assoc();

    if (!$data) {
        throw new Exception("Data hasil skoring kardiovaskular tidak ditemukan untuk registrasi ini");
    }

    $jenis_kelamin = $data['jenis_kelamin'];
    $umur = !empty($data['umur']) ? $data['umur'] . ' tahun' : $data['umur_pasien'] . ' tahun';
    $perusahaan = !empty($data['perusahaan']) ? $data['perusahaan'] : '-';
    $nip_departemen = !empty($data['nip']) ? $data['nip'] : '-';
    $jenis_pekerjaan = !empty($data['pekerjaan']) ? $data['pekerjaan'] : '-';
    
    // Doctor information
    $nama_dokter = !empty($data['nama_dokter']) ? $data['nama_dokter'] : "N/A";
    $sip_dokter = !empty($data['sip_dokter']) ? $data['sip_dokter'] : "N/A";

    // Scores
    $total_jcs = $data['total_jcs'] ?? 0;
    $kategori_jcs = $data['kategori_jcs'] ?? '-';
    $total_frs = $data['total_frs'] ?? 0;
    $kategori_frs = $data['kategori_frs'] ?? '-';
    
    // PERBAIKAN: QR Data konsisten dengan SRQ 20
    $qrData = "CARDIOVASCULAR|RM:" . $data['no_rkm_medis'] . "|REG:" . $data['registrasi_mcu_id'] . "|TGL:" . date('Ymd', strtotime($data['tanggal_pemeriksaan']));
    $qrCodeUrl = generateQRCode($qrData);

    // JCS Parameter Labels tanpa skor dalam kurung
    $jcs_labels = [
        'gender' => [
            0 => 'Perempuan',
            1 => 'Laki-laki'
        ],
        'umur' => [
            -4 => '25-34 tahun',
            -3 => '35-39 tahun', 
            -2 => '40-44 tahun',
            0 => '45-49 tahun',
            1 => '50-54 tahun',
            2 => '55-60 tahun',
            3 => '60-64 tahun'
        ],
        'tekanan_darah' => [
            0 => '<130/84 mmHg',
            1 => '130-139/85-89 mmHg',
            2 => '140-159/90-99 mmHg',
            3 => '170-179/100-109 mmHg',
            4 => '≥180/≥110 mmHg'
        ],
        'imt' => [
            0 => '13.79 - 25.99',
            1 => '26 - 29.99',
            2 => '30 - 35.58'
        ],
        'merokok' => [
            0 => 'Tidak pernah',
            3 => 'Mantan perokok',
            4 => 'Perokok'
        ],
        'dm' => [
            0 => 'Tidak',
            2 => 'Ya'
        ],
        'aktivitas' => [
            2 => 'Tidak ada',
            1 => 'Rendah (1x/minggu)',
            0 => 'Sedang (2x/minggu)',
            -3 => 'Berat (3x/minggu)'
        ]
    ];

    // FRS Parameter Labels tanpa skor dalam kurung
    $frs_labels = [
        'umur' => [
            -1 => 'Laki-laki <35 tahun',
            0 => 'Laki-laki 35-39 tahun',
            1 => 'Laki-laki 40-44 tahun',
            2 => 'Laki-laki 45-49 tahun',
            3 => 'Laki-laki 50-54 tahun',
            4 => 'Laki-laki 55-60 tahun',
            5 => 'Laki-laki 60-64 tahun',
            6 => 'Laki-laki 65-69 tahun',
            7 => 'Laki-laki 70-74 tahun',
            -9 => 'Wanita <35 tahun',
            -4 => 'Wanita 35-39 tahun',
            0 => 'Wanita 40-44 tahun',
            3 => 'Wanita 45-49 tahun',
            6 => 'Wanita 50-54 tahun',
            7 => 'Wanita 55-60 tahun',
            8 => 'Wanita 60-64 tahun'
        ],
        'kolesterol' => [
            -3 => '<160 mg/dl',
            0 => '160-199 mg/dl',
            1 => '200-239 mg/dl',
            2 => '240-279 mg/dl',
            3 => '≥280 mg/dl'
        ],
        'hdl' => [
            -2 => '≥60 mg/dl',
            0 => '50-59 mg/dl',
            1 => '45-49 mg/dl',
            2 => '35-44 mg/dl',
            5 => '<35 mg/dl'
        ],
        'td' => [
            0 => '<120 mmHg',
            1 => '130-139 mmHg',
            2 => '140-159 mmHg',
            3 => '≥160 mmHg'
        ],
        'dm' => [
            0 => 'Tidak',
            2 => 'Ya - Laki-laki',
            4 => 'Ya - Wanita'
        ],
        'smoking' => [
            0 => 'Tidak',
            2 => 'Ya'
        ]
    ];

    // Get actual description for each parameter
    $jcs_gender_desc = $jcs_labels['gender'][$data['jcs_gender']] ?? 'Tidak diketahui';
    $jcs_umur_desc = $jcs_labels['umur'][$data['jcs_umur']] ?? 'Tidak diketahui';
    $jcs_td_desc = $jcs_labels['tekanan_darah'][$data['jcs_tekanan_darah']] ?? 'Tidak diketahui';
    $jcs_imt_desc = $jcs_labels['imt'][$data['jcs_imt']] ?? 'Tidak diketahui';
    $jcs_merokok_desc = $jcs_labels['merokok'][$data['jcs_merokok']] ?? 'Tidak diketahui';
    $jcs_dm_desc = $jcs_labels['dm'][$data['jcs_dm']] ?? 'Tidak diketahui';
    $jcs_aktivitas_desc = $jcs_labels['aktivitas'][$data['jcs_aktivitas']] ?? 'Tidak diketahui';

    $frs_umur_desc = $frs_labels['umur'][$data['frs_umur']] ?? 'Tidak diketahui';
    $frs_kolesterol_desc = $frs_labels['kolesterol'][$data['frs_kolesterol']] ?? 'Tidak diketahui';
    $frs_hdl_desc = $frs_labels['hdl'][$data['frs_hdl']] ?? 'Tidak diketahui';
    $frs_td_desc = $frs_labels['td'][$data['frs_td']] ?? 'Tidak diketahui';
    $frs_dm_desc = $frs_labels['dm'][$data['frs_dm']] ?? 'Tidak diketahui';
    $frs_smoking_desc = $frs_labels['smoking'][$data['frs_smoking']] ?? 'Tidak diketahui';

} catch (Exception $e) {
    error_log("Error: " . $e->getMessage());
    $qrError = "Gagal membuat QR Code: " . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak Hasil Skoring Kardiovaskular</title>
    <style>
        /* RESET STYLE UNTUK CETAK */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Arial', sans-serif;
            font-size: 11pt;
            width: 100%;
            margin: 0;
            padding: 0;
            line-height: 1.3;
            color: #333;
            background: #fff;
        }
        
        /* SETTING HALAMAN CETAK */
        @page {
            size: A4;
            margin: 0.8cm;
        }
        
        @media print {
            body {
                width: 100%;
                margin: 0;
                padding: 0;
                font-size: 10pt;
            }
            
            .container {
                width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
            }
            
            .no-print {
                display: none;
            }
            
            .page-break {
                page-break-after: always;
                break-after: page;
            }
            
            table {
                page-break-inside: avoid;
            }
            
            tr {
                page-break-inside: avoid;
                page-break-after: auto;
            }
        }
        
        /* KONTAINER UTAMA */
        .container {
            width: 100%;
            margin: 0 auto;
            padding: 0;
        }
        
        /* HEADER */
        .header {
            width: 100%;
            margin-bottom: 8px;
        }
        
        .header-title {
            text-align: center;
            margin-bottom: 8px;
            padding: 6px 0;
        }
        
        .header-title h3 {
            font-size: 12pt;
            margin-bottom: 3px;
            font-weight: bold;
            color: #2c3e50;
        }
        
        .header-title h4 {
            font-size: 10.5pt;
            font-weight: normal;
            color: #7f8c8d;
        }
        
        /* TABEL INFORMASI PASIEN DENGAN GARIS LENGKAP */
        .patient-info {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
            font-size: 10pt;
            border: 1px solid #dee2e6;
        }
        
        .patient-info th, .patient-info td {
            border: 1px solid #dee2e6;
            padding: 5px 4px;
            vertical-align: top;
            text-align: left;
        }
        
        .patient-info td:nth-child(odd) {
            font-weight: bold;
            width: 18%;
            color: #2c3e50;
            background-color: #f8f9fa;
        }
        
        .patient-info td:nth-child(even) {
            width: 32%;
        }
        
        /* SCORE SUMMARY */
        .score-summary {
            background-color: #e8f4fd;
            border: 1px solid #b8daff;
            border-radius: 4px;
            padding: 8px 10px;
            margin: 10px 0;
            font-size: 10pt;
        }
        
        .score-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 5px;
        }
        
        .score-label {
            font-weight: bold;
            color: #2c3e50;
        }
        
        .score-value {
            font-weight: bold;
        }
        
        .score-jcs {
            color: #007bff;
        }
        
        .score-frs {
            color: #28a745;
        }
        
        /* BAGIAN JUDUL */
        .section-title {
            background-color: #f8f9fa;
            font-weight: bold;
            padding: 6px 8px;
            margin: 12px 0 6px 0;
            border: 1px solid #e9ecef;
            font-size: 10.5pt;
            text-align: left;
            color: #2c3e50;
            border-radius: 4px;
        }
        
        /* TABEL PARAMETER */
        .parameter-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 8px;
            font-size: 9.5pt;
            border: 1px solid #dee2e6;
        }
        
        .parameter-table th, .parameter-table td {
            border: 1px solid #dee2e6;
            padding: 4px 3px;
            vertical-align: top;
            text-align: left;
        }
        
        .parameter-table th {
            background-color: #f8f9fa;
            font-weight: bold;
            color: #2c3e50;
        }
        
        .parameter-name {
            width: 25%;
            font-weight: 500;
        }
        
        .parameter-value {
            width: 55%;
        }
        
        .parameter-score {
            width: 20%;
            text-align: center;
            font-weight: bold;
        }
        
        /* KETERANGAN BOX */
        .keterangan-box {
            background-color: #f8f9fa;
            border: 1px solid #dee2e6;
            border-left: 4px solid #007bff;
            border-radius: 4px;
            padding: 10px 12px;
            margin-top: 12px;
            font-size: 10pt;
            line-height: 1.4;
        }
        
        .keterangan-box strong {
            color: #2c3e50;
            display: block;
            margin-bottom: 5px;
        }
        
        /* TANDA TANGAN DAN QR CODE */
        .ttd-section {
            margin-top: 20px;
            text-align: right;
            padding-top: 15px;
        }
        
        .ttd-container {
            display: inline-block;
            text-align: center;
            padding: 10px 15px;
        }
        
        .ttd-name {
            font-weight: 600;
            margin-top: 8px;
            font-size: 10.5pt;
            color: #2c3e50;
        }
        
        .ttd-line {
            width: 180px;
            border-top: 1px solid #333;
            margin: 5px auto;
        }
        
        .ttd-sip {
            font-size: 9pt;
            color: #7f8c8d;
        }
        
        .qr-code-container {
            width: 90px;
            height: 90px;
            margin: 0 auto 8px auto;
            border: 1px solid #dee2e6;
            border-radius: 4px;
            padding: 3px;
            background: white;
        }
        
        .qr-code-container img {
            width: 100%;
            height: auto;
            display: block;
        }
        
        /* FOOTER */
        .footer-img-container {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            width: 100%;
            text-align: center;
            height: 50px;
            z-index: -1;
        }
        
        .footer-img-container img {
            width: 100%;
            height: auto;
            max-height: 50px;
        }
        
        /* TOMBOL CETAK */
        .no-print {
            text-align: center;
            margin: 20px 0;
            padding: 15px;
        }
        
        .print-button {
            padding: 8px 16px;
            background-color: #4CAF50;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 10pt;
            font-weight: 500;
            margin: 0 5px;
        }
        
        .print-button:hover {
            background-color: #45a049;
        }
        
        .print-button.close {
            background-color: #6c757d;
        }
        
        .print-button.close:hover {
            background-color: #5a6268;
        }
        
        /* PERBAIKAN KHUSUS UNTUK CETAK */
        @media print {
            body, table, td, th {
                font-size: 10pt !important;
            }
            
            .container {
                width: 100% !important;
                max-width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
            }
            
            .parameter-table {
                width: 100% !important;
                max-width: 100% !important;
            }
            
            .patient-info {
                width: 100% !important;
                max-width: 100% !important;
            }
            
            /* Pastikan garis tabel lengkap */
            .patient-info, .patient-info th, .patient-info td,
            .parameter-table, .parameter-table th, .parameter-table td {
                border: 1px solid #dee2e6 !important;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <?php include __DIR__ . '/../includes/header_cetak.php'; ?>
        </div>

        <div class="header-title">
            <h3>HASIL SKORING KARDIOVASKULAR</h3>
            <h4>JAKARTA CARDIOVASCULAR SCORE (JCS) & FRAMINGHAM RISK SCORE (FRS)</h4>
        </div>

        <table class="patient-info">
            <tr>
                <td width="18%"><strong>Nama</strong></td>
                <td width="27%"><?= htmlspecialchars($data['nm_pasien']) ?></td>
                <td width="18%"><strong>Instansi/Perusahaan</strong></td>
                <td width="27%"><?= htmlspecialchars($perusahaan) ?></td>
            </tr>
            <tr>
                <td><strong>No. RM</strong></td>
                <td><?= htmlspecialchars($data['no_rkm_medis']) ?></td>
                <td><strong>NIP/Departemen</strong></td>
                <td><?= htmlspecialchars($nip_departemen) ?></td>
            </tr>
            <tr>
                <td><strong>Umur/Jenis Kelamin</strong></td>
                <td><?= htmlspecialchars($umur) ?>/<?= htmlspecialchars($jenis_kelamin) ?></td>
                <td><strong>Jenis Pekerjaan</strong></td>
                <td><?= htmlspecialchars($jenis_pekerjaan) ?></td>
            </tr>
            <tr>
                <td><strong>Tanggal MCU</strong></td>
                <td><?= date('d-m-Y', strtotime($data['tanggal_registrasi'])) ?></td>
                <td><strong>Tanggal Pemeriksaan</strong></td>
                <td><?= date('d-m-Y', strtotime($data['tanggal_pemeriksaan'])) ?></td>
            </tr>
        </table>

        <!-- Score Summary -->
        <div class="score-summary">
            <div class="score-item">
                <span class="score-label">JAKARTA CARDIOVASCULAR SCORE (JCS):</span>
                <span class="score-value score-jcs"><?= $total_jcs ?> - <?= htmlspecialchars($kategori_jcs) ?></span>
            </div>
            <div class="score-item">
                <span class="score-label">FRAMINGHAM RISK SCORE (FRS):</span>
                <span class="score-value score-frs"><?= $total_frs ?> - <?= htmlspecialchars($kategori_frs) ?></span>
            </div>
        </div>

        <!-- JAKARTA CARDIOVASCULAR SCORE Section -->
        <div class="section-title">JAKARTA CARDIOVASCULAR SCORE (JCS)</div>
        <table class="parameter-table">
            <thead>
                <tr>
                    <th class="parameter-name">Parameter</th>
                    <th class="parameter-value">Keterangan</th>
                    <th class="parameter-score">Skor</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="parameter-name">Jenis Kelamin</td>
                    <td class="parameter-value"><?= htmlspecialchars($jcs_gender_desc) ?></td>
                    <td class="parameter-score"><?= $data['jcs_gender'] ?></td>
                </tr>
                <tr>
                    <td class="parameter-name">Umur</td>
                    <td class="parameter-value"><?= htmlspecialchars($jcs_umur_desc) ?></td>
                    <td class="parameter-score"><?= $data['jcs_umur'] ?></td>
                </tr>
                <tr>
                    <td class="parameter-name">Tekanan Darah</td>
                    <td class="parameter-value"><?= htmlspecialchars($jcs_td_desc) ?></td>
                    <td class="parameter-score"><?= $data['jcs_tekanan_darah'] ?></td>
                </tr>
                <tr>
                    <td class="parameter-name">Indeks Massa Tubuh</td>
                    <td class="parameter-value"><?= htmlspecialchars($jcs_imt_desc) ?></td>
                    <td class="parameter-score"><?= $data['jcs_imt'] ?></td>
                </tr>
                <tr>
                    <td class="parameter-name">Kebiasaan Merokok</td>
                    <td class="parameter-value"><?= htmlspecialchars($jcs_merokok_desc) ?></td>
                    <td class="parameter-score"><?= $data['jcs_merokok'] ?></td>
                </tr>
                <tr>
                    <td class="parameter-name">Diabetes Mellitus</td>
                    <td class="parameter-value"><?= htmlspecialchars($jcs_dm_desc) ?></td>
                    <td class="parameter-score"><?= $data['jcs_dm'] ?></td>
                </tr>
                <tr>
                    <td class="parameter-name">Aktivitas Fisik</td>
                    <td class="parameter-value"><?= htmlspecialchars($jcs_aktivitas_desc) ?></td>
                    <td class="parameter-score"><?= $data['jcs_aktivitas'] ?></td>
                </tr>
                <tr style="background-color: #e9ecef; font-weight: bold;">
                    <td class="parameter-name">TOTAL SKOR JCS</td>
                    <td class="parameter-value" style="text-align: center;"><?= htmlspecialchars($kategori_jcs) ?></td>
                    <td class="parameter-score"><?= $total_jcs ?></td>
                </tr>
            </tbody>
        </table>

        <!-- FRAMINGHAM RISK SCORE Section -->
        <div class="section-title">FRAMINGHAM RISK SCORE (FRS)</div>
        <table class="parameter-table">
            <thead>
                <tr>
                    <th class="parameter-name">Parameter</th>
                    <th class="parameter-value">Keterangan</th>
                    <th class="parameter-score">Skor</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="parameter-name">Umur</td>
                    <td class="parameter-value"><?= htmlspecialchars($frs_umur_desc) ?></td>
                    <td class="parameter-score"><?= $data['frs_umur'] ?></td>
                </tr>
                <tr>
                    <td class="parameter-name">Kolesterol Total</td>
                    <td class="parameter-value"><?= htmlspecialchars($frs_kolesterol_desc) ?></td>
                    <td class="parameter-score"><?= $data['frs_kolesterol'] ?></td>
                </tr>
                <tr>
                    <td class="parameter-name">HDL-Cholesterol</td>
                    <td class="parameter-value"><?= htmlspecialchars($frs_hdl_desc) ?></td>
                    <td class="parameter-score"><?= $data['frs_hdl'] ?></td>
                </tr>
                <tr>
                    <td class="parameter-name">Tekanan Darah Sistolik</td>
                    <td class="parameter-value"><?= htmlspecialchars($frs_td_desc) ?></td>
                    <td class="parameter-score"><?= $data['frs_td'] ?></td>
                </tr>
                <tr>
                    <td class="parameter-name">Diabetes Mellitus</td>
                    <td class="parameter-value"><?= htmlspecialchars($frs_dm_desc) ?></td>
                    <td class="parameter-score"><?= $data['frs_dm'] ?></td>
                </tr>
                <tr>
                    <td class="parameter-name">Merokok</td>
                    <td class="parameter-value"><?= htmlspecialchars($frs_smoking_desc) ?></td>
                    <td class="parameter-score"><?= $data['frs_smoking'] ?></td>
                </tr>
                <tr style="background-color: #e9ecef; font-weight: bold;">
                    <td class="parameter-name">TOTAL SKOR FRS</td>
                    <td class="parameter-value" style="text-align: center;"><?= htmlspecialchars($kategori_frs) ?></td>
                    <td class="parameter-score"><?= $total_frs ?></td>
                </tr>
            </tbody>
        </table>

        <!-- Hanya menampilkan keterangan/kesimpulan jika ada -->
        <?php if (!empty($data['keterangan'])): ?>
        <div class="keterangan-box">
            <strong>Keterangan:</strong>
            <?= nl2br(htmlspecialchars($data['keterangan'])) ?>
        </div>
        <?php endif; ?>

        <!-- Tanda Tangan Dokter dengan QR Code -->
        <div class="ttd-section">
            <div class="ttd-container">
                <p style="margin-bottom: 6px; font-size: 10pt; color: #333;">Mengetahui</p>
                <?php if (isset($qrCodeUrl)): ?>
                    <div class="qr-code-container">
                        <img src="<?= $qrCodeUrl ?>" alt="QR Code">
                    </div>
                <?php else: ?>
                    <div style="width:90px;height:90px;background-color:#f8f9fa;color:#666;margin:0 auto 8px auto;display:flex;align-items:center;justify-content:center;font-size:8pt;border:1px solid #dee2e6;border-radius:4px;">
                        QR Code<br>tidak tersedia
                    </div>
                <?php endif; ?>
                <div class="ttd-name"><?= htmlspecialchars($nama_dokter) ?></div>
                <div class="ttd-line"></div>
                <div class="ttd-sip">SIP: <?= htmlspecialchars($sip_dokter) ?></div>
            </div>
        </div>
    </div>

    <!-- Footer untuk semua halaman -->
    <div class="footer-img-container">
        <img src="/emcu/images/footer.png" alt="Footer">
    </div>

    <div class="no-print">
        <button onclick="window.print()" class="print-button">
            Cetak Laporan
        </button>
        <button onclick="window.close()" class="print-button close">
            Tutup
        </button>
    </div>

    <script>
    window.onload = function() {
        setTimeout(function() {
            window.print();
        }, 500);
    };
    
    window.onafterprint = function() {
        setTimeout(function() {
            window.close();
        }, 1000);
    };
    </script>
</body>
</html>
