<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
if (!isset($_SESSION['user'])) {
    header("Location: ../login.php");
    exit;
}

include __DIR__ . '/../conf/koneksi.php';

if (!isset($_GET['registrasi_mcu_id']) || !is_numeric($_GET['registrasi_mcu_id'])) {
    exit('<div class="alert alert-danger">ID registrasi tidak valid</div>');
}

$registrasi_mcu_id = (int)$_GET['registrasi_mcu_id'];

function generateQRCode($data) {
    $baseUrl = 'https://api.qrserver.com/v1/create-qr-code/';
    $params = [
        'size' => '100x100',
        'data' => urlencode($data),
        'margin' => 1,
        'format' => 'png',
        'color' => '000000',
        'bgcolor' => 'FFFFFF',
        'ecc' => 'L'
    ];
    return $baseUrl . '?' . http_build_query($params);
}

try {
    // Mengubah query untuk menggunakan registrasi_mcu_id
    $query = $koneksi->prepare("SELECT 
        s.*,
        p.nm_pasien,
        p.no_ktp,
        p.jk,
        p.tmp_lahir,
        p.tgl_lahir,
        p.umur,
        p.pekerjaan,
        p.nip,
        p.perusahaan_pasien,
        r.tanggal as tanggal_registrasi,
        r.jenis_pembiayaan,
        pr.nama_perusahaan as perusahaan,
        r.kode_perusahaan,
        r.dokter_nik,
        d.nama as nama_dokter,
        d.sip
        FROM spirometri s 
        JOIN pasien p ON s.no_rkm_medis = p.no_rkm_medis
        JOIN registrasi_mcu r ON s.registrasi_mcu_id = r.id
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        LEFT JOIN dokter d ON r.dokter_nik = d.nik
        WHERE s.registrasi_mcu_id = ?");
    
    $query->bind_param("i", $registrasi_mcu_id);
    $query->execute();
    $result = $query->get_result();
    $data = $result->fetch_assoc();

    if (!$data) {
        throw new Exception("Data spirometri tidak ditemukan");
    }

    // Variabel-variabel berikut TIDAK DIUBAH
    $jenis_kelamin = ($data['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
    $umur = $data['umur'] . ' tahun';
    $perusahaan = !empty($data['perusahaan']) ? $data['perusahaan'] : '-';
    $nip_departemen = !empty($data['nip']) ? $data['nip'] : '-';
    $jenis_pekerjaan = !empty($data['pekerjaan']) ? $data['pekerjaan'] : '-';
    $nama_dokter = !empty($data['nama_dokter']) ? $data['nama_dokter'] : '-';
    $sip_dokter = !empty($data['sip']) ? $data['sip'] : '-';

    $qrData = "SPIROMETRI|ID:".$data['id']."|RM:" . $data['no_rkm_medis'] . "|TGL:" . date('Ymd', strtotime($data['tanggal_periksa']));
    $qrCodeUrl = generateQRCode($qrData);

} catch (Exception $e) {
    error_log("Error: " . $e->getMessage());
    $qrError = "Gagal membuat QR Code: " . $e->getMessage();
}
?>

<!-- HTML dan CSS TIDAK DIUBAH sama sekali -->
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak Hasil Spirometri</title>
    <style>
        @page {
            size: A4;
            margin: 1cm 1.5cm 2cm;
        }
        body {
            font-family: Arial, sans-serif;
            font-size: 11pt;
            margin: 0;
            padding: 0;
        }
        .page {
            width: 100%;
            min-height: 27.7cm;
            position: relative;
        }
        .container {
            margin: 0 1.5cm;
            padding-bottom: 2cm;
        }
        .header {
            margin-bottom: 10px;
        }
        .header-title {
            text-align: center;
            margin-bottom: 10px;
        }
        .header-title h3 {
            margin: 5px 0;
            font-size: 12pt;
        }
        .header-title h4 {
            margin: 5px 0;
            font-size: 11pt;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
            text-align: left;
        }
        table, th, td {
            border: 1px solid #ddd;
        }
        th, td {
            padding: 4px;
            text-align: left;
            vertical-align: top;
        }
        .section-title {
            background-color: #f2f2f2;
            font-weight: bold;
            padding: 5px;
            margin-top: 10px;
            text-align: left;
        }
        .patient-info td {
            padding: 3px;
            text-align: left;
        }
        .footer {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            text-align: center;
            height: 1.5cm;
            margin: 0 1.5cm;
        }
        .footer img {
            width: 100%;
            height: auto;
            max-height: 1.5cm;
        }
        .spirometri-image-container {
            width: 100%;
            height: 21cm;
            display: flex;
            justify-content: center;
            align-items: center;
            margin: 10px auto;
            border: 1px solid #ddd;
            overflow: hidden;
            background-color: #f8f8f8;
            page-break-after: always;
        }
        .spirometri-image {
            max-width: 100%;
            max-height: 100%;
            object-fit: contain;
        }
        .interpretation {
            margin-top: 10px;
            padding: 8px;
            background-color: #f8f9fa;
            border-left: 3px solid #007bff;
            text-align: left;
        }
        .ttd-section {
            margin-top: 20px;
            text-align: right;
        }
        .ttd-container {
            display: inline-block;
            text-align: center;
            margin-left: 50px;
        }
        .ttd-name {
            font-weight: bold;
            margin-bottom: 5px;
            text-align: center;
        }
        .ttd-line {
            width: 200px;
            height: 1px;
            border-bottom: 1px solid #000;
            margin: 0 auto 5px;
        }
        .ttd-sip {
            font-size: 8pt;
            text-align: center;
        }
        .qr-code-container {
            width: 100px;
            height: 100px;
            margin: 0 auto 10px;
            border: 1px solid #ddd;
        }
        .qr-code-container img {
            width: 100%;
            height: auto;
        }
        .no-print {
            margin-top: 20px;
            text-align: center;
        }
        .print-button {
            padding: 8px 15px;
            background-color: #4CAF50;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
        }
        .result-table td {
            text-align: left !important;
        }
        @media print {
            .no-print {
                display: none;
            }
            .footer {
                position: fixed;
                bottom: 0;
            }
        }
    </style>
</head>
<body>
    <!-- HALAMAN 1 - GAMBAR SPIROMETRI -->
    <div class="page">
        <div class="container">
            <div class="header">
                <?php include __DIR__ . '/../includes/header_cetak.php'; ?>
            </div>
            
            <div class="header-title">
                <h3>HASIL PEMERIKSAAN SPIROMETRI</h3>
                <h4>Medical Check Up</h4>
            </div>
            
            <table class="patient-info">
                <tr>
                    <td width="18%"><strong>Nama</strong></td>
                    <td width="27%"><?= ($data['jk'] == 'L' ? 'Tn. ' : 'Ny. ') . htmlspecialchars($data['nm_pasien']) ?></td>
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
                    <td><?= date('d-m-Y', strtotime($data['tanggal_periksa'])) ?></td>
                </tr>
            </table>
            
            <div class="section-title">JENIS PEMERIKSAAN</div>
            <table>
                <tr>
                    <td width="20%"><strong>Jenis Pemeriksaan</strong></td>
                    <td>Spirometri</td>
                </tr>
            </table>
            
            <?php if (!empty($data['foto_alat'])): ?>
            <div class="section-title">GRAFIK SPIROMETRI</div>
            <div class="spirometri-image-container">
                <img src="/emcu/uploads/spirometri/<?= htmlspecialchars($data['foto_alat']) ?>" class="spirometri-image" alt="Hasil Spirometri">
            </div>
            <?php endif; ?>
        </div>
        
        <div class="footer">
            <img src="/emcu/images/footer.png" alt="Footer">
        </div>
    </div>

    <!-- HALAMAN 2 - HASIL DAN INTERPRETASI -->
    <div class="page">
        <div class="container">
            <div class="header">
                <?php include __DIR__ . '/../includes/header_cetak.php'; ?>
            </div>
            
            <div class="header-title">
                <h3>HASIL PEMERIKSAAN SPIROMETRI (LANJUTAN)</h3>
                <h4>Medical Check Up</h4>
            </div>
            
            <!-- Patient info sama dengan halaman 1 -->
            <table class="patient-info">
                <tr>
                    <td width="18%"><strong>Nama</strong></td>
                    <td width="27%"><?= ($data['jk'] == 'L' ? 'Tn. ' : 'Ny. ') . htmlspecialchars($data['nm_pasien']) ?></td>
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
                    <td><?= date('d-m-Y', strtotime($data['tanggal_periksa'])) ?></td>
                </tr>
            </table>
            
            <div class="section-title">HASIL PEMERIKSAAN</div>
            <table class="result-table">
                <tr>
                    <td width="20%"><strong>Force Vital Capacity (FVC)</strong></td>
                    <td><?= number_format($data['fvc'], 2) ?>%</td>
                </tr>
                <tr>
                    <td><strong>Force Expiration Vol 1 (FEV 1)</strong></td>
                    <td><?= number_format($data['fev1'], 2) ?>%</td>
                </tr>
                <tr>
                    <td><strong>Force Expiration Vol 1 (FEV 1)/Force Vital Capacity (FVC)</strong></td>
                    <td><?= number_format($data['ratio_fev1_fvc'], 2) ?>%</td>
                </tr>
            </table>

            <?php if (!empty($data['hasil_diagnosa'])): ?>
            <div class="section-title">KESAN</div>
            <div class="interpretation">
                <?= nl2br(htmlspecialchars($data['hasil_diagnosa'])) ?>
            </div>
            <?php endif; ?>

            <div class="ttd-section">
                <div class="ttd-container">
                    <p>Mengetahui</p>
                    <?php if (isset($qrCodeUrl)): ?>
                        <div class="qr-code-container">
                            <img src="<?= $qrCodeUrl ?>" alt="QR Code">
                        </div>
                    <?php else: ?>
                        <div style="width:100px;height:100px;background-color:#f8d7da;color:#721c24;margin:0 auto 10px;">
                            <?= isset($qrError) ? htmlspecialchars($qrError) : 'QR Code tidak tersedia' ?>
                        </div>
                    <?php endif; ?>
                    <div class="ttd-name"><?= htmlspecialchars($nama_dokter) ?></div>
                    <div class="ttd-line"></div>
                    <div class="ttd-sip">SIP: <?= htmlspecialchars($sip_dokter) ?></div>
                </div>
            </div>
        </div>
        
        <div class="footer">
            <img src="/emcu/images/footer.png" alt="Footer">
        </div>
    </div>

    <div class="no-print">
        <button onclick="window.print()" class="print-button">Cetak Laporan</button>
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
