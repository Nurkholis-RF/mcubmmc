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
    // Get EKG data based on registration ID
    $query = $koneksi->prepare("SELECT 
        e.*,
        p.nm_pasien,
        p.no_ktp,
        p.jk,
        p.tmp_lahir,
        p.tgl_lahir,
        p.umur,
        p.pekerjaan,
        p.nip,
        p.perusahaan_pasien,
        rm.tanggal as tanggal_registrasi,
        rm.jenis_pembiayaan,
        pr.nama_perusahaan as perusahaan,
        rm.kode_perusahaan,
        d_pemeriksa.nik as dokter_pemeriksa_nik,
        d_pemeriksa.nama as dokter_pemeriksa_nama,
        d_pemeriksa.sip as dokter_pemeriksa_sip
        FROM ekg e 
        JOIN pasien p ON e.no_rkm_medis = p.no_rkm_medis
        JOIN registrasi_mcu rm ON e.registrasi_mcu_id = rm.id
        LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
        LEFT JOIN dokter d_pemeriksa ON e.dokter_pemeriksa = d_pemeriksa.nik
        WHERE e.registrasi_mcu_id = ?");
    
    $query->bind_param("i", $registrasi_mcu_id);
    $query->execute();
    $result = $query->get_result();
    $data = $result->fetch_assoc();

    if (!$data) {
        throw new Exception("Data EKG tidak ditemukan");
    }

    $jenis_kelamin = ($data['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
    $umur = $data['umur'] . ' tahun';
    $perusahaan = !empty($data['perusahaan']) ? $data['perusahaan'] : '-';
    $nip_departemen = !empty($data['nip']) ? $data['nip'] : '-';
    $jenis_pekerjaan = !empty($data['pekerjaan']) ? $data['pekerjaan'] : '-';
    
    // Data dokter pemeriksa (diambil dari tabel ekg)
    $nama_dokter_pemeriksa = !empty($data['dokter_pemeriksa_nama']) ? $data['dokter_pemeriksa_nama'] : '-';
    $sip_dokter_pemeriksa = !empty($data['dokter_pemeriksa_sip']) ? $data['dokter_pemeriksa_sip'] : '-';

    $qrData = "EKG|ID:".$data['id']."|RM:" . $data['no_rkm_medis'] . "|TGL:" . date('Ymd', strtotime($data['tanggal_periksa']));
    $qrCodeUrl = generateQRCode($qrData);

} catch (Exception $e) {
    error_log("Error: " . $e->getMessage());
    $error = "Gagal memuat data: " . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak Hasil EKG</title>
    <style>
        @page {
            size: A4;
            margin: 0.5cm 0.5cm 1.5cm;
        }
        body {
            font-family: Arial, sans-serif;
            font-size: 11pt !important;
            margin: 0;
            padding: 0;
            line-height: 1.4;
        }
        .page {
            width: 100%;
            min-height: 27.7cm;
            position: relative;
            margin-bottom: 1.5cm;
        }
        .container {
            margin: 0 0.5cm;
            padding-bottom: 1.5cm;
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
            font-size: 12pt !important;
        }
        .header-title h4 {
            margin: 5px 0;
            font-size: 11pt !important;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
            text-align: left;
            font-size: 11pt !important;
        }
        table, th, td {
            border: 1px solid #ddd;
        }
        th, td {
            padding: 4px;
            text-align: left;
            vertical-align: top;
            font-size: 11pt !important;
        }
        .section-title {
            background-color: #f2f2f2;
            font-weight: bold;
            padding: 5px;
            margin-top: 10px;
            text-align: left;
            font-size: 11pt !important;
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
            height: auto;
            margin: 0;
            padding-top: 5px;
        }
        .footer-img {
            width: 100%;
            max-height: 60px;
            object-fit: contain;
        }
        .ekg-image-container {
            width: 100%;
            height: 14cm; /* Diperkecil untuk memberi ruang QR code */
            display: flex;
            justify-content: center;
            align-items: center;
            margin: 10px auto;
            border: 1px solid #ddd;
            overflow: hidden;
            background-color: #f8f8f8;
        }
        .ekg-image {
            max-width: 100%;
            max-height: 100%;
            object-fit: contain;
        }
        .no-image {
            color: #999;
            font-size: 14pt;
            text-align: center;
            width: 100%;
        }
        .interpretation {
            margin-top: 10px;
            padding: 8px;
            background-color: #f8f9fa;
            border-left: 3px solid #007bff;
            text-align: left;
            font-size: 11pt !important;
        }
        .result-table td {
            text-align: left !important;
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
        
        /* Gaya khusus untuk tampilan hasil EKG yang diinginkan */
        .simple-result {
            font-family: monospace;
            font-size: 12pt;
            line-height: 1.6;
            margin: 15px 0;
            padding: 10px;
            border: 1px solid #ccc;
            background-color: #f9f9f9;
            white-space: pre;
        }
        
        .vertical-table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .vertical-table td {
            padding: 5px;
            border: 1px solid #ddd;
            text-align: left !important;
        }
        
        .vertical-table td:first-child {
            font-weight: bold;
            width: 30%;
            background-color: #f2f2f2;
            text-align: left !important;
        }
        
        /* Gaya untuk teks rata kiri */
        .text-left {
            text-align: left !important;
        }
        
        /* Container untuk interpretasi dan kesimpulan */
        .interpretation-container {
            margin-top: 15px;
            page-break-inside: avoid;
        }
        
        @media print {
            .no-print {
                display: none;
            }
            .footer {
                position: fixed;
                bottom: 0;
                height: auto;
            }
            
            /* Pastikan teks rata kiri saat dicetak */
            .vertical-table td,
            .vertical-table td:first-child {
                text-align: left !important;
            }
        }
    </style>
</head>
<body>
    <!-- HALAMAN 1 - GAMBAR EKG DAN QR CODE -->
    <div class="page">
        <div class="container">
            <div class="header">
                <?php include __DIR__ . '/../includes/header_cetak.php'; ?>
            </div>
            
            <div class="header-title">
                <h3>HASIL PEMERIKSAAN ELEKTROKARDIOGRAFI (EKG)</h3>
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
            
            <div class="section-title">HASIL PEMERIKSAAN EKG</div>
            
            <!-- Tampilan hasil EKG dalam tabel vertikal dengan teks rata kiri -->
            <table class="vertical-table">
                <tr>
                    <td class="text-left">Heart Rhythm</td>
                    <td class="text-left"><?= htmlspecialchars($data['heart_rhythm'] ?? 'Sinusrhytm') ?></td>
                </tr>
                <tr>
                    <td class="text-left">HR</td>
                    <td class="text-left"><?= htmlspecialchars($data['hr'] ?? '90') ?> bpm</td>
                </tr>
                <tr>
                    <td class="text-left">P Wave</td>
                    <td class="text-left"><?= htmlspecialchars($data['p_wave'] ?? 'Normal') ?></td>
                </tr>
                <tr>
                    <td class="text-left">PR Interval</td>
                    <td class="text-left"><?= htmlspecialchars($data['pr_interval'] ?? 'Normal') ?></td>
                </tr>
                <tr>
                    <td class="text-left">QRS Wave</td>
                    <td class="text-left"><?= htmlspecialchars($data['qrs_wave'] ?? 'Normal') ?></td>
                </tr>
                <tr>
                    <td class="text-left">Conclusion</td>
                    <td class="text-left"><?= htmlspecialchars($data['conclusion'] ?? 'Normal') ?></td>
                </tr>
            </table>
            
            <div class="section-title">GRAFIK EKG</div>
            <div class="ekg-image-container">
                <?php if (!empty($data['foto_ekg'])): ?>
                    <img src="/emcu/uploads/ekg/<?= htmlspecialchars($data['foto_ekg']) ?>" class="ekg-image" alt="Hasil EKG">
                <?php else: ?>
                    <div class="no-image">No Image Available</div>
                <?php endif; ?>
            </div>
            
            <!-- Tanda tangan dan QR code ditempatkan di bawah gambar EKG -->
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
                    <div class="ttd-name"><?= htmlspecialchars($nama_dokter_pemeriksa) ?></div>
                    <div class="ttd-line"></div>
                    <div class="ttd-sip">SIP: <?= htmlspecialchars($sip_dokter_pemeriksa) ?></div>
                </div>
            </div>
        </div>
        
        <div class="footer">
            <img src="/emcu/images/footer.png" alt="Footer" class="footer-img">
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
