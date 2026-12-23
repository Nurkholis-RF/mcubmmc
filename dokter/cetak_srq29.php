<?php
error_reporting(E_ALL);
<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'dokter') {
    header("Location: ../login.php");
    exit;
}

$username = $_SESSION['user'];
$dokter_nik = $_SESSION['nik'] ?? '';
$notif = '';

// ========== TAMBAHKAN DI SINI ==========
// AMBIL DATA DOKTER UNTUK NAVBAR - SEBELUM INCLUDE
$dokter_nama = '';
include '../conf/koneksi.php'; // Pastikan koneksi dulu

if (!empty($dokter_nik)) {
    $stmt = $koneksi->prepare("SELECT nama FROM dokter WHERE nik = ?");
    if ($stmt) {
        $stmt->bind_param('s', $dokter_nik);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            $dokter_nama = $row['nama'];
        }
        $stmt->close();
    }
}

// Default jika tidak ada
if (empty($dokter_nama)) {
    $dokter_nama = $username; // atau 'Dokter'
}
// ========================================


// PERUBAHAN: Ganti parameter dari id ke registrasi_mcu_id
if (!isset($_GET['registrasi_mcu_id']) || !is_numeric($_GET['registrasi_mcu_id'])) {
    exit('<div class="alert alert-danger">ID registrasi MCU tidak valid</div>');
}

$registrasi_mcu_id = (int)$_GET['registrasi_mcu_id'];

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
    // PERUBAHAN: Query disesuaikan untuk mencari berdasarkan registrasi_mcu_id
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
        FROM srq29 s 
        JOIN pasien p ON s.no_rkm_medis = p.no_rkm_medis
        JOIN registrasi_mcu rm ON s.registrasi_mcu_id = rm.id
        LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
        LEFT JOIN dokter d ON s.dokter_pemeriksa = d.nik
        WHERE s.registrasi_mcu_id = ?
        ORDER BY s.tanggal_screening DESC
        LIMIT 1
    ");
    
    $query->bind_param("i", $registrasi_mcu_id);
    $query->execute();
    $result = $query->get_result();
    $data = $result->fetch_assoc();

    if (!$data) {
        throw new Exception("Data hasil screening SRQ-29 tidak ditemukan untuk registrasi ini");
    }

    $jenis_kelamin = $data['jenis_kelamin'];
    $umur = !empty($data['umur']) ? $data['umur'] . ' tahun' : $data['umur_pasien'] . ' tahun';
    $perusahaan = !empty($data['perusahaan']) ? $data['perusahaan'] : '-';
    $nip_departemen = !empty($data['nip']) ? $data['nip'] : '-';
    $jenis_pekerjaan = !empty($data['pekerjaan']) ? $data['pekerjaan'] : '-';
    
    // Doctor information
    $nama_dokter = !empty($data['nama_dokter']) ? $data['nama_dokter'] : "N/A";
    $sip_dokter = !empty($data['sip_dokter']) ? $data['sip_dokter'] : "N/A";

    // Calculate total score
    $total_score = 0;
    for ($i = 1; $i <= 29; $i++) {
        if ($data["q$i"] === 'Y') {
            $total_score++;
        }
    }

    // PERUBAHAN: QR data disesuaikan dengan registrasi_mcu_id
    $qrData = "SRQ29|REG_ID:" . $data['registrasi_mcu_id'] . "|RM:" . $data['no_rkm_medis'] . "|TGL:" . date('Ymd', strtotime($data['tanggal_screening']));
    $qrCodeUrl = generateQRCode($qrData);

    // Questions list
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
    <title>Cetak Hasil Screening SRQ-29</title>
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
            line-height: 1.2;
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
                font-size: 9.5pt;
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
            font-size: 11pt;
            margin-bottom: 3px;
            font-weight: bold;
            color: #2c3e50;
        }
        
        .header-title h4 {
            font-size: 10pt;
            font-weight: normal;
            color: #7f8c8d;
        }
        
        /* TABEL INFORMASI PASIEN DENGAN GARIS LENGKAP */
        .patient-info {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
            font-size: 9.5pt;
            border: 1px solid #dee2e6;
        }
        
        .patient-info th, .patient-info td {
            border: 1px solid #dee2e6;
            padding: 4px 3px;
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
        
        /* TOTAL SCORE - DIUBAH MENJADI LEBIH MENARIK */
        .total-score {
            background-color: #e8f4fd;
            border: 2px solid #007bff;
            border-radius: 6px;
            padding: 8px 12px;
            margin: 12px 0;
            font-size: 11pt;
            text-align: center;
            font-weight: bold;
            color: #0056b3;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        /* INTERPRETASI SCORE */
        .interpretasi-box {
            background-color: #fff3cd;
            border: 1px solid #ffeaa7;
            border-radius: 4px;
            padding: 8px 10px;
            margin: 10px 0;
            font-size: 9.5pt;
            line-height: 1.3;
        }
        
        .interpretasi-box strong {
            color: #856404;
            display: block;
            margin-bottom: 4px;
        }
        
        /* BAGIAN JUDUL */
        .section-title {
            background-color: #f8f9fa;
            font-weight: bold;
            padding: 5px 6px;
            margin: 10px 0 5px 0;
            border: 1px solid #e9ecef;
            font-size: 10pt;
            text-align: left;
            color: #2c3e50;
            border-radius: 4px;
        }
        
        /* TABEL UTAMA DENGAN GARIS LENGKAP */
        .content-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 8px;
            font-size: 9pt;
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
            width: 5%;
            text-align: center;
        }
        
        .col-pertanyaan {
            width: 65%;
            padding: 4px 5px !important;
        }
        
        .col-jawaban {
            width: 15%;
            text-align: center;
        }
        
        .col-nilai {
            width: 15%;
            text-align: center;
            font-weight: bold;
        }
        
        /* STYLE JAWABAN YANG RAPI */
        .answer-yes {
            color: #dc3545;
            font-weight: 600;
        }
        
        .answer-no {
            color: #28a745;
            font-weight: 500;
        }
        
        .nilai-1 {
            color: #dc3545;
            font-weight: bold;
        }
        
        .nilai-0 {
            color: #28a745;
            font-weight: bold;
        }
        
        /* KETERANGAN BOX YANG LEBIH BAGUS */
        .keterangan-box {
            background-color: #f8f9fa;
            border: 1px solid #dee2e6;
            border-left: 4px solid #007bff;
            border-radius: 4px;
            padding: 8px 10px;
            margin-top: 10px;
            font-size: 9.5pt;
            line-height: 1.3;
        }
        
        .keterangan-box strong {
            color: #2c3e50;
            display: block;
            margin-bottom: 4px;
        }
        
        /* TANDA TANGAN DAN QR CODE */
        .ttd-section {
            margin-top: 15px;
            text-align: right;
            padding-top: 12px;
        }
        
        .ttd-container {
            display: inline-block;
            text-align: center;
            padding: 8px 12px;
        }
        
        .ttd-name {
            font-weight: 600;
            margin-top: 6px;
            font-size: 10pt;
            color: #2c3e50;
        }
        
        .ttd-line {
            width: 160px;
            border-top: 1px solid #333;
            margin: 4px auto;
        }
        
        .ttd-sip {
            font-size: 8.5pt;
            color: #7f8c8d;
        }
        
        .qr-code-container {
            width: 80px;
            height: 80px;
            margin: 0 auto 6px auto;
            border: 1px solid #dee2e6;
            border-radius: 4px;
            padding: 2px;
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
            height: 45px;
            z-index: -1;
        }
        
        .footer-img-container img {
            width: 100%;
            height: auto;
            max-height: 45px;
        }
        
        /* TOMBOL CETAK */
        .no-print {
            text-align: center;
            margin: 15px 0;
            padding: 12px;
        }
        
        .print-button {
            padding: 6px 12px;
            background-color: #4CAF50;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 9.5pt;
            font-weight: 500;
            margin: 0 4px;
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
                font-size: 9pt !important;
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
            
            /* Pastikan garis tabel lengkap */
            .patient-info, .patient-info th, .patient-info td,
            .content-table, .content-table th, .content-table td {
                border: 1px solid #dee2e6 !important;
            }
            
            /* Perbaikan lebar kolom untuk cetak */
            .col-no {
                width: 5% !important;
            }
            
            .col-pertanyaan {
                width: 65% !important;
            }
            
            .col-jawaban {
                width: 15% !important;
            }
            
            .col-nilai {
                width: 15% !important;
            }
        }
    </style>
</head>
<body>
    <!-- Page 1 - Pertanyaan 1-15 -->
    <div class="container">
        <div class="header">
            <?php include __DIR__ . '/../includes/header_cetak.php'; ?>
        </div>

        <div class="header-title">
            <h3>HASIL SCREENING KESEHATAN MENTAL</h3>
            <h4>SRQ-29 (Self Reporting Questionnaire) - HALAMAN 1</h4>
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
                <td>Tanggal Screening</td>
                <td class="text-left"><?= date('d-m-Y', strtotime($data['tanggal_screening'])) ?></td>
            </tr>
        </table>

        <div class="section-title">HASIL SCREENING SRQ-29 (Pertanyaan 1-15)</div>
        <table class="content-table">
            <thead>
                <tr>
                    <th class="col-no">No</th>
                    <th class="col-pertanyaan">Pertanyaan</th>
                    <th class="col-jawaban">Jawaban</th>
                    <th class="col-nilai">Nilai</th>
                </tr>
            </thead>
            <tbody>
                <?php for ($i = 1; $i <= 15; $i++): ?>
                    <?php 
                    $answer = $data["q$i"] ?? 'T';
                    $answer_text = $answer === 'Y' ? 'Ya' : 'Tidak';
                    $answer_class = $answer === 'Y' ? 'answer-yes' : 'answer-no';
                    $nilai = $answer === 'Y' ? 1 : 0;
                    $nilai_class = $nilai === 1 ? 'nilai-1' : 'nilai-0';
                    ?>
                    <tr>
                        <td class="col-no"><?= $i ?></td>
                        <td class="col-pertanyaan"><?= htmlspecialchars($questions[$i-1]) ?></td>
                        <td class="col-jawaban <?= $answer_class ?>"><?= $answer_text ?></td>
                        <td class="col-nilai <?= $nilai_class ?>"><?= $nilai ?></td>
                    </tr>
                <?php endfor; ?>
            </tbody>
        </table>
    </div>

    <!-- Page 2 - Pertanyaan 16-29 -->
    <div class="page-break"></div>
    
    <div class="container">
        <div class="header">
            <?php include __DIR__ . '/../includes/header_cetak.php'; ?>
        </div>

        <div class="header-title">
            <h3>HASIL SCREENING KESEHATAN MENTAL</h3>
            <h4>SRQ-29 (Self Reporting Questionnaire) - HALAMAN 2</h4>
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
                <td>Tanggal Screening</td>
                <td class="text-left"><?= date('d-m-Y', strtotime($data['tanggal_screening'])) ?></td>
            </tr>
        </table>

        <div class="section-title">HASIL SCREENING SRQ-29 (Pertanyaan 16-29)</div>
        <table class="content-table">
            <thead>
                <tr>
                    <th class="col-no">No</th>
                    <th class="col-pertanyaan">Pertanyaan</th>
                    <th class="col-jawaban">Jawaban</th>
                    <th class="col-nilai">Nilai</th>
                </tr>
            </thead>
            <tbody>
                <?php for ($i = 16; $i <= 29; $i++): ?>
                    <?php 
                    $answer = $data["q$i"] ?? 'T';
                    $answer_text = $answer === 'Y' ? 'Ya' : 'Tidak';
                    $answer_class = $answer === 'Y' ? 'answer-yes' : 'answer-no';
                    $nilai = $answer === 'Y' ? 1 : 0;
                    $nilai_class = $nilai === 1 ? 'nilai-1' : 'nilai-0';
                    ?>
                    <tr>
                        <td class="col-no"><?= $i ?></td>
                        <td class="col-pertanyaan"><?= htmlspecialchars($questions[$i-1]) ?></td>
                        <td class="col-jawaban <?= $answer_class ?>"><?= $answer_text ?></td>
                        <td class="col-nilai <?= $nilai_class ?>"><?= $nilai ?></td>
                    </tr>
                <?php endfor; ?>
            </tbody>
        </table>

        <!-- Total Score -->
        <div class="total-score">
            <strong>TOTAL SKOR: <?= $total_score ?> / 29</strong>
        </div>

        <!-- Interpretasi Score -->
        <div class="interpretasi-box">
            <strong>Interpretasi:</strong>
            <?php
            // AMBIL INTERPRETASI DARI KOLOM DATABASE
            $interpretasi_db = $data['interpretasi'] ?? '';
            
            if (!empty($interpretasi_db)) {
                // Gunakan interpretasi dari database
                if ($interpretasi_db === 'Risiko Tinggi') {
                    echo "Risiko Tinggi - Pasien menunjukkan gejala gangguan mental yang signifikan dan memerlukan evaluasi lebih lanjut oleh psikiater/psikolog klinis.";
                } elseif ($interpretasi_db === 'Risiko Sedang') {
                    echo "Risiko Sedang - Pasien menunjukkan beberapa gejala gangguan mental yang perlu diperhatikan dan mungkin memerlukan konseling.";
                } elseif ($interpretasi_db === 'Risiko Rendah') {
                    echo "Risiko Rendah - Pasien menunjukkan sedikit atau tidak ada gejala gangguan mental yang signifikan.";
                } else {
                    // Jika ada nilai lain di database
                    echo htmlspecialchars($interpretasi_db);
                }
            } else {
                // Fallback jika interpretasi kosong (untuk data lama)
                if ($total_score >= 6) {
                    echo "Risiko Tinggi - Pasien menunjukkan gejala gangguan mental yang signifikan dan memerlukan evaluasi lebih lanjut oleh psikiater/psikolog klinis.";
                } elseif ($total_score >= 3) {
                    echo "Risiko Sedang - Pasien menunjukkan beberapa gejala gangguan mental yang perlu diperhatikan dan mungkin memerlukan konseling.";
                } else {
                    echo "Risiko Rendah - Pasien menunjukkan sedikit atau tidak ada gejala gangguan mental yang signifikan.";
                }
            }
            ?>
        </div>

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
                <p style="margin-bottom: 5px; font-size: 9.5pt; color: #333;">Mengetahui</p>
                <?php if (isset($qrCodeUrl)): ?>
                    <div class="qr-code-container">
                        <img src="<?= $qrCodeUrl ?>" alt="QR Code">
                    </div>
                <?php else: ?>
                    <div style="width:80px;height:80px;background-color:#f8f9fa;color:#666;margin:0 auto 6px auto;display:flex;align-items:center;justify-content:center;font-size:7.5pt;border:1px solid #dee2e6;border-radius:4px;">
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
