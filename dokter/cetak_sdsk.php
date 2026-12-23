<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
if (!isset($_SESSION['user'])) {
    header("Location: ../login.php");
    exit;
}

include __DIR__ . '/../conf/koneksi.php';

// PERBAIKAN: Gunakan registrasi_mcu_id seperti di cardiovascular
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
    // PERBAIKAN: Get SDSK result data based on registrasi_mcu_id seperti di cardiovascular
    $query = $koneksi->prepare("
        SELECT 
            s.*,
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
        FROM sdsk s 
        JOIN pasien p ON s.no_rkm_medis = p.no_rkm_medis
        JOIN registrasi_mcu rm ON s.registrasi_mcu_id = rm.id
        LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
        LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
        WHERE s.registrasi_mcu_id = ?
    ");
    
    $query->bind_param("i", $registrasi_mcu_id);
    $query->execute();
    $result = $query->get_result();
    $data = $result->fetch_assoc();

    if (!$data) {
        throw new Exception("Data hasil survei SDSK tidak ditemukan untuk registrasi ini");
    }

    $jenis_kelamin = $data['jenis_kelamin'];
    $umur = !empty($data['umur']) ? $data['umur'] . ' tahun' : $data['umur_pasien'] . ' tahun';
    $perusahaan = !empty($data['perusahaan']) ? $data['perusahaan'] : '-';
    $nip_departemen = !empty($data['nip']) ? $data['nip'] : '-';
    $jenis_pekerjaan = !empty($data['pekerjaan']) ? $data['pekerjaan'] : '-';
    
    // Doctor information
    $nama_dokter = !empty($data['nama_dokter']) ? $data['nama_dokter'] : "N/A";
    $sip_dokter = !empty($data['sip_dokter']) ? $data['sip_dokter'] : "N/A";

    // Calculate scores from database
    $TP = $data['skor_TP'] ?? 0;
    $KP = $data['skor_KP'] ?? 0;
    $BBKuan = $data['skor_BBKuan'] ?? 0;
    $BBKual = $data['skor_BBKual'] ?? 0;
    $PK = $data['skor_PK'] ?? 0;
    $TJO = $data['skor_TJO'] ?? 0;
    $total_score = $data['total_score'] ?? 0;

    // Get categories
    $kategori_TP = $data['kategori_TP'] ?? 'Tidak Tersedia';
    $kategori_KP = $data['kategori_KP'] ?? 'Tidak Tersedia';
    $kategori_BBKuan = $data['kategori_BBKuan'] ?? 'Tidak Tersedia';
    $kategori_BBKual = $data['kategori_BBKual'] ?? 'Tidak Tersedia';
    $kategori_PK = $data['kategori_PK'] ?? 'Tidak Tersedia';
    $kategori_TJO = $data['kategori_TJO'] ?? 'Tidak Tersedia';

    // PERBAIKAN: QR Data konsisten dengan cardiovascular
    $qrData = "SDSK|RM:" . $data['no_rkm_medis'] . "|REG:" . $data['registrasi_mcu_id'] . "|TGL:" . date('Ymd', strtotime($data['tanggal_survei']));
    $qrCodeUrl = generateQRCode($qrData);

    // Questions list for SDSK
    $questions = [
        1 => "Tujuan tugas-tugas dan pekerjaan saya tidak jelas",
        2 => "Saya mengerjakan tugas/proyek yang tidak perlu",
        3 => "Saya harus membawa pulang pekerjaan agar bisa selesai tepat waktu",
        4 => "Tuntutan mengenai mutu pekerjaan terhadap saya keterlaluan",
        5 => "Saya tidak mempunyai kesempatan memadai untuk maju dalam organisasi",
        6 => "Saya bertanggung jawab untuk pengembangan karyawan lain",
        7 => "Saya tidak jelas kepada siapa harus melapor dan/atau siapa yang melapor ke saya",
        8 => "Saya terjepit di tengah-tengah antara atasan dan bawahan saya",
        9 => "Saya menghabiskan waktu terlalu banyak untuk pertemuan tidak penting",
        10 => "Tugas yang diberikan terlalu sulit/kompleks",
        11 => "Kalau saya ingin naik pangkat, saya harus pindah ke satuan kerja lain",
        12 => "Saya bertanggung jawab membimbing/membantu bawahan menyelesaikan masalahnya",
        13 => "Saya tidak mempunyai wewenang untuk melaksanakan tanggung jawab pekerjaan saya",
        14 => "Jalur perintah formal tidak dipatuhi",
        15 => "Saya bertanggung jawab atas banyak proyek bersamaan yang sulit dikendalikan",
        16 => "Tugas-tugas makin hari makin kompleks",
        17 => "Saya merugikan kemajuan karir saya dengan menetap di organisasi ini",
        18 => "Saya membuat keputusan yang mempengaruhi keselamatan orang lain",
        19 => "Saya tidak sepenuhnya mengerti apa yang diharapkan dari saya",
        20 => "Saya melakukan pekerjaan yang diterima oleh satu orang tapi tidak oleh orang lain",
        21 => "Saya mempunyai pekerjaan lebih banyak daripada yang biasanya bisa dikerjakan sehari",
        22 => "Organisasi mengharapkan saya melebihi kemampuan yang saya miliki",
        23 => "Saya hanya punya sedikit kesempatan untuk berkembang dan belajar hal baru",
        24 => "Tanggung jawab saya lebih mengenai orang daripada barang",
        25 => "Saya tidak mengerti peran pekerjaan saya dalam tujuan organisasi keseluruhan",
        26 => "Saya menerima permintaan yang saling bertentangan dari satu orang/lebih",
        27 => "Saya merasa permintaan yang saling bertentangan dari satu orang/lebih",
        28 => "Saya kurang terlatih/berpengalaman untuk melaksanakan tugas dengan baik",
        29 => "Saya merasa karir saya tidak berkembang",
        30 => "Saya bertanggung jawab atas masa depan (karir) orang lain",
    ];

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
    <title>Cetak Hasil Survei Diagnosis Stres Kerja (SDSK)</title>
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
        
        /* KETERANGAN SURVEI */
        .survey-info {
            background-color: #f8f9fa;
            border: 1px solid #dee2e6;
            border-radius: 4px;
            padding: 8px 10px;
            margin: 10px 0;
            font-size: 9.5pt;
            line-height: 1.4;
        }
        
        .survey-info h5 {
            color: #2c3e50;
            font-size: 10pt;
            margin-bottom: 5px;
            font-weight: bold;
        }
        
        .scale-info {
            margin-top: 6px;
            padding-left: 15px;
        }
        
        .scale-info li {
            margin-bottom: 3px;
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
        
        /* TABEL UTAMA DENGAN GARIS LENGKAP */
        .content-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 8px;
            font-size: 9.5pt;
            table-layout: fixed;
            border: 1px solid #dee2e6;
        }
        
        .content-table th, .content-table td {
            border: 1px solid #dee2e6;
            padding: 4px 3px;
            vertical-align: top;
            text-align: left;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        
        .content-table th {
            background-color: #f8f9fa;
            font-weight: bold;
            color: #2c3e50;
            text-align: center;
        }
        
        /* KOLOM TABEL YANG DIPERBAIKI */
        .col-no {
            width: 6%;
            text-align: center;
        }
        
        .col-pertanyaan {
            width: 64%;
            padding: 4px 5px !important;
        }
        
        .col-nilai {
            width: 30%;
            text-align: center;
        }
        
        /* STYLE NILAI - ANGKA DEFAULT HITAM, YANG DIPILAH BACKGROUND MERAH FONT PUTIH */
        .nilai-box {
            display: inline-block;
            width: 20px;
            height: 20px;
            line-height: 20px;
            border-radius: 3px;
            text-align: center;
            font-weight: normal;
            border: 1px solid #dee2e6;
            margin: 0 1px;
            font-size: 9.5pt;
            color: #000000;
            background-color: transparent;
        }
        
        /* Style untuk angka yang dipilih */
        .nilai-terpilih {
            background-color: #dc3545 !important;
            color: #ffffff !important;
            font-weight: bold;
            border-color: #dc3545;
        }
        
        /* TABEL HASIL SKORING - RATA KIRI */
        .scoring-table {
            width: 100%;
            border-collapse: collapse;
            margin: 12px 0;
            font-size: 10pt;
            border: 1px solid #dee2e6;
        }
        
        .scoring-table th, .scoring-table td {
            border: 1px solid #dee2e6;
            padding: 6px 8px;
            text-align: left;
            vertical-align: middle;
        }
        
        .scoring-table th {
            background-color: #f8f9fa;
            font-weight: bold;
            color: #2c3e50;
        }
        
        .scoring-table td {
            font-weight: 500;
        }
        
        .kategori-ringan {
            background-color: #d4edda;
            color: #155724;
            font-weight: bold;
        }
        
        .kategori-sedang {
            background-color: #fff3cd;
            color: #856404;
            font-weight: bold;
        }
        
        .kategori-berat {
            background-color: #f8d7da;
            color: #721c24;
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
            
            .content-table {
                width: 100% !important;
                max-width: 100% !important;
            }
            
            .patient-info {
                width: 100% !important;
                max-width: 100% !important;
            }
            
            .scoring-table {
                width: 100% !important;
                max-width: 100% !important;
            }
            
            /* Pastikan garis tabel lengkap */
            .patient-info, .patient-info th, .patient-info td,
            .content-table, .content-table th, .content-table td,
            .scoring-table, .scoring-table th, .scoring-table td {
                border: 1px solid #dee2e6 !important;
            }
        }
    </style>
</head>
<body>
    <!-- HALAMAN 1 - Pertanyaan 1-20 -->
    <div class="container">
        <div class="header">
            <?php include __DIR__ . '/../includes/header_cetak.php'; ?>
        </div>

        <div class="header-title">
            <h3>HASIL SURVEI DIAGNOSIS STRES KERJA</h3>
            <h4>SDSK (Survei Diagnosis Stres Kerja) - HALAMAN 1</h4>
        </div>

        <table class="patient-info">
            <tr>
                <td>Nama</td>
                <td class="text-left"><?= ($data['jenis_kelamin'] == 'Laki-laki' ? 'Tn. ' : ($data['jenis_kelamin'] == 'Perempuan' ? 'Ny. ' : '')) . htmlspecialchars($data['nm_pasien']) ?></td>
                <td>Instansi/Perusahaan</td>
                <td class="text-left"><?= htmlspecialchars($perusahaan) ?></td>
            </tr>
            <tr>
                <td>No. RM</td>
                <td class="text-left"><?= htmlspecialchars($data['no_rkm_medis']) ?></td>
                <td>NIP/Departemen</td>
                <td class="text-left"><?= htmlspecialchars($nip_departemen) ?></td>
            </tr>
            <tr>
                <td>Umur/Jenis Kelamin</td>
                <td class="text-left"><?= htmlspecialchars($umur) ?>/<?= htmlspecialchars($jenis_kelamin) ?></td>
                <td>Jenis Pekerjaan</td>
                <td class="text-left"><?= htmlspecialchars($jenis_pekerjaan) ?></td>
            </tr>
            <tr>
                <td>Tanggal MCU</td>
                <td class="text-left"><?= date('d-m-Y', strtotime($data['tanggal_registrasi'])) ?></td>
                <td>Tanggal Survei</td>
                <td class="text-left"><?= date('d-m-Y', strtotime($data['tanggal_survei'])) ?></td>
            </tr>
        </table>

        <!-- KETERANGAN SURVEI -->
        <div class="survey-info">
            <h5>SURVEI DIAGNOSIS STRESS KERJA</h5>
            <p>Kuisioner ini dirancang untuk mengetahui sejauh mana berbagai kondisi pekerjaan menjadi sumber stress seseorang.</p>
            <p><strong>Responden diminta memilih seberapa sering kondisi tersebut menimbulkan stress:</strong></p>
            <ul class="scale-info">
                <li><strong>1.</strong> Bila kondisi yang diuraikan <u><strong>tidak pernah</strong></u> menimbulkan stress</li>
                <li><strong>2.</strong> Bila kondisi yang diuraikan <u><strong>jarang sekali</strong></u> menimbulkan stress</li>
                <li><strong>3.</strong> Bila kondisi yang diuraikan <u><strong>jarang</strong></u> menimbulkan stress</li>
                <li><strong>4.</strong> Bila kondisi yang diuraikan <u><strong>kadang-kadang</strong></u> menimbulkan stress</li>
                <li><strong>5.</strong> Bila kondisi yang diuraikan <u><strong>sering</strong></u> menimbulkan stress</li>
                <li><strong>6.</strong> Bila kondisi yang diuraikan <u><strong>sering sekali</strong></u> menimbulkan stress</li>
                <li><strong>7.</strong> Bila kondisi yang diuraikan <u><strong>selalu</strong></u> menimbulkan stress</li>
            </ul>
        </div>

        <div class="section-title">HASIL JAWABAN SURVEI SDSK (Pertanyaan 1-20)</div>
        <table class="content-table">
            <thead>
                <tr>
                    <th class="col-no">No</th>
                    <th class="col-pertanyaan">Pertanyaan</th>
                    <th class="col-nilai">Nilai</th>
                </tr>
            </thead>
            <tbody>
                <?php for ($i = 1; $i <= 20; $i++): ?>
                    <?php 
                    $answer_value = $data["q$i"] ?? 1;
                    ?>
                    <tr>
                        <td class="col-no"><?= $i ?></td>
                        <td class="col-pertanyaan"><?= htmlspecialchars($questions[$i]) ?></td>
                        <td class="col-nilai">
                            <!-- Menampilkan semua angka 1-7, yang dipilih berwarna merah dengan font putih -->
                            <?php for ($j = 1; $j <= 7; $j++): ?>
                                <?php $is_selected = ($j == $answer_value) ? 'nilai-terpilih' : ''; ?>
                                <span class="nilai-box <?= $is_selected ?>">
                                    <?= $j ?>
                                </span>
                            <?php endfor; ?>
                        </td>
                    </tr>
                <?php endfor; ?>
            </tbody>
        </table>
    </div>

    <!-- HALAMAN 2 - Pertanyaan 21-30 dan Hasil Skoring -->
    <div class="page-break"></div>
    
    <div class="container">
        <div class="header">
            <?php include __DIR__ . '/../includes/header_cetak.php'; ?>
        </div>

        <div class="header-title">
            <h3>HASIL SURVEI DIAGNOSIS STRES KERJA</h3>
            <h4>SDSK (Survei Diagnosis Stres Kerja) - HALAMAN 2</h4>
        </div>

        <table class="patient-info">
            <tr>
                <td>Nama</td>
                <td class="text-left"><?= ($data['jenis_kelamin'] == 'Laki-laki' ? 'Tn. ' : ($data['jenis_kelamin'] == 'Perempuan' ? 'Ny. ' : '')) . htmlspecialchars($data['nm_pasien']) ?></td>
                <td>Instansi/Perusahaan</td>
                <td class="text-left"><?= htmlspecialchars($perusahaan) ?></td>
            </tr>
            <tr>
                <td>No. RM</td>
                <td class="text-left"><?= htmlspecialchars($data['no_rkm_medis']) ?></td>
                <td>NIP/Departemen</td>
                <td class="text-left"><?= htmlspecialchars($nip_departemen) ?></td>
            </tr>
            <tr>
                <td>Umur/Jenis Kelamin</td>
                <td class="text-left"><?= htmlspecialchars($umur) ?>/<?= htmlspecialchars($jenis_kelamin) ?></td>
                <td>Jenis Pekerjaan</td>
                <td class="text-left"><?= htmlspecialchars($jenis_pekerjaan) ?></td>
            </tr>
            <tr>
                <td>Tanggal MCU</td>
                <td class="text-left"><?= date('d-m-Y', strtotime($data['tanggal_registrasi'])) ?></td>
                <td>Tanggal Survei</td>
                <td class="text-left"><?= date('d-m-Y', strtotime($data['tanggal_survei'])) ?></td>
            </tr>
        </table>

        <div class="section-title">HASIL JAWABAN SURVEI SDSK (Pertanyaan 21-30)</div>
        <table class="content-table">
            <thead>
                <tr>
                    <th class="col-no">No</th>
                    <th class="col-pertanyaan">Pertanyaan</th>
                    <th class="col-nilai">Nilai</th>
                </tr>
            </thead>
            <tbody>
                <?php for ($i = 21; $i <= 30; $i++): ?>
                    <?php 
                    $answer_value = $data["q$i"] ?? 1;
                    ?>
                    <tr>
                        <td class="col-no"><?= $i ?></td>
                        <td class="col-pertanyaan"><?= htmlspecialchars($questions[$i]) ?></td>
                        <td class="col-nilai">
                            <!-- Menampilkan semua angka 1-7, yang dipilih berwarna merah dengan font putih -->
                            <?php for ($j = 1; $j <= 7; $j++): ?>
                                <?php $is_selected = ($j == $answer_value) ? 'nilai-terpilih' : ''; ?>
                                <span class="nilai-box <?= $is_selected ?>">
                                    <?= $j ?>
                                </span>
                            <?php endfor; ?>
                        </td>
                    </tr>
                <?php endfor; ?>
            </tbody>
        </table>

        <div class="section-title">INTERPRETASI HASIL</div>
        <table class="scoring-table">
            <thead>
                <tr>
                    <th style="text-align: left;">Sumber Stress</th>
                    <th style="text-align: left;">Kategori Stress</th>
                    <th style="text-align: left;">Jumlah</th>
                    <th style="text-align: left;">Kesimpulan</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td style="text-align: left;">Skor TP</td>
                    <td style="text-align: left;">Ketaksaan Peran</td>
                    <td style="text-align: left;"><?= $TP ?></td>
                    <td style="text-align: left;">Derajat stress <?= strtolower($kategori_TP) ?></td>
                </tr>
                <tr>
                    <td style="text-align: left;">Skor KP</td>
                    <td style="text-align: left;">Konflik Peran</td>
                    <td style="text-align: left;"><?= $KP ?></td>
                    <td style="text-align: left;">Derajat stress <?= strtolower($kategori_KP) ?></td>
                </tr>
                <tr>
                    <td style="text-align: left;">Skor BBKuan</td>
                    <td style="text-align: left;">Beban Berlebihan Kuantitatif</td>
                    <td style="text-align: left;"><?= $BBKuan ?></td>
                    <td style="text-align: left;">Derajat stress <?= strtolower($kategori_BBKuan) ?></td>
                </tr>
                <tr>
                    <td style="text-align: left;">Skor BBKual</td>
                    <td style="text-align: left;">Beban Berlebihan Kualitatif</td>
                    <td style="text-align: left;"><?= $BBKual ?></td>
                    <td style="text-align: left;">Derajat stress <?= strtolower($kategori_BBKual) ?></td>
                </tr>
                <tr>
                    <td style="text-align: left;">Skor PK</td>
                    <td style="text-align: left;">Pengembangan Karir</td>
                    <td style="text-align: left;"><?= $PK ?></td>
                    <td style="text-align: left;">Derajat stress <?= strtolower($kategori_PK) ?></td>
                </tr>
                <tr>
                    <td style="text-align: left;">Skor TJO</td>
                    <td style="text-align: left;">Tanggung jawab terhadap orang lain</td>
                    <td style="text-align: left;"><?= $TJO ?></td>
                    <td style="text-align: left;">Derajat stress <?= strtolower($kategori_TJO) ?></td>
                </tr>
            </tbody>
        </table>

        <!-- KETERANGAN INTERPRETASI -->
        <div class="keterangan-box">
            <strong>Interpretasi Skor:</strong>
            <ul style="margin: 5px 0 0 15px;">
                <li><strong>Ringan (0-9):</strong> Tingkat stres rendah, kondisi masih dalam batas normal</li>
                <li><strong>Sedang (10-24):</strong> Tingkat stres sedang, perlu perhatian dan penanganan</li>
                <li><strong>Berat (25-35):</strong> Tingkat stres tinggi, memerlukan intervensi segera</li>
            </ul>
        </div>

        <!-- Hanya menampilkan keterangan/kesimpulan jika ada -->
        <?php if (!empty($data['keterangan'])): ?>
        <div class="keterangan-box">
            <strong>Keterangan Tambahan:</strong>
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
