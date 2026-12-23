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
    exit('<div class="alert alert-danger">Invalid Registration ID</div>');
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
    // Get resume data
    $query = $koneksi->prepare("SELECT 
        r.*,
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
        rm.kode_perusahaan
        FROM resume_medis r 
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        JOIN registrasi_mcu rm ON r.registrasi_mcu_id = rm.id
        LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
        WHERE r.registrasi_mcu_id = ?");
    $query->bind_param("i", $registrasi_mcu_id);
    $query->execute();
    $result = $query->get_result();
    $data = $result->fetch_assoc();

    if (!$data) {
        throw new Exception("Data resume tidak ditemukan");
    }

    // Get doctor data if dokter_nik exists
    $nama_dokter = "N/A";
    $jabatan_dokter = "N/A";
    
    if (!empty($data['dokter_nik'])) {
        $query_dokter = $koneksi->prepare("SELECT nama, jabatan FROM dokter WHERE nik = ?");
        $query_dokter->bind_param("s", $data['dokter_nik']);
        $query_dokter->execute();
        $result_dokter = $query_dokter->get_result();
        
        if ($dokter_data = $result_dokter->fetch_assoc()) {
            $nama_dokter = $dokter_data['nama'];
            $jabatan_dokter = $dokter_data['jabatan'];
        }
    }

    $jenis_kelamin = ($data['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
    $umur = $data['umur'] . ' tahun';
    $perusahaan = !empty($data['perusahaan']) ? $data['perusahaan'] : '-';
    $nip_departemen = !empty($data['nip']) ? $data['nip'] : '-';
    $jenis_pekerjaan = !empty($data['pekerjaan']) ? $data['pekerjaan'] : '-';
    
    // Map derajad kesehatan ke deskripsi
    $derajad_deskripsi = [
        'P1' => 'P1: Sehat, tidak ada keluhan',
        'P2' => 'P2: Sehat dengan keluhan ringan',
        'P3' => 'P3: Penyakit ringan terkontrol',
        'P4' => 'P4: Penyakit sedang terkontrol',
        'P5' => 'P5: Penyakit berat terkontrol',
        'P6' => 'P6: Penyakit berat tidak terkontrol',
        'P7' => 'P7: Kondisi kritis'
    ];
    
    $derajad_text = isset($data['derajad_kesehatan']) && isset($derajad_deskripsi[$data['derajad_kesehatan']]) 
        ? $derajad_deskripsi[$data['derajad_kesehatan']] 
        : '-';
    
    // Updated QR code data with doctor identity, patient name, and MCU at Bhina Migas Medical Center
    $qrData = "BHINA MIGAS MEDICAL CENTER|DOKTER:".urlencode($nama_dokter)."|PASIEN:".urlencode($data['nm_pasien'])."|MCU|TANGGAL:".date('d-m-Y', strtotime($data['tanggal_registrasi']))."|KATEGORI:".urlencode($data['kategori'])."|DERAJAD:".urlencode($data['derajad_kesehatan'] ?? '-');
    $qrCodeUrl = generateQRCode($qrData);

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
    <title>Cetak Resume Medis</title>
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
        .ttd-jabatan {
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
        .resume-item {
            margin-bottom: 15px;
            page-break-inside: avoid;
        }
        .resume-title {
            font-weight: bold;
            background-color: #f2f2f2;
            padding: 5px;
            border: 1px solid #ddd;
            border-bottom: none;
        }
        .resume-content {
            padding: 8px;
            border: 1px solid #ddd;
            min-height: 80px;
        }
        .derajad-badge {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 4px;
            font-weight: bold;
            margin-right: 10px;
        }
        .derajad-p1 { background-color: #d4edda; color: #155724; }
        .derajad-p2 { background-color: #d1ecf1; color: #0c5460; }
        .derajad-p3 { background-color: #fff3cd; color: #856404; }
        .derajad-p4 { background-color: #f8d7da; color: #721c24; }
        .derajad-p5 { background-color: #f8d7da; color: #721c24; }
        .derajad-p6 { background-color: #dc3545; color: white; }
        .derajad-p7 { background-color: #721c24; color: white; }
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
    <div class="page">
        <div class="container">
            <div class="header">
                <?php include __DIR__ . '/../includes/header_cetak.php'; ?>
            </div>
            
            <div class="header-title">
                <h3>RESUME MEDIS</h3>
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
                    <td><strong>Tanggal Resume</strong></td>
                    <td><?= date('d-m-Y', strtotime($data['created_at'])) ?></td>
                </tr>
            </table>
            
            <div class="section-title">RESUME</div>
            
            <div class="resume-item">
                <div class="resume-title">KESIMPULAN</div>
                <div class="resume-content"><?= nl2br(htmlspecialchars($data['kesimpulan'])) ?></div>
            </div>
            
            <div class="resume-item">
                <div class="resume-title">ANJURAN</div>
                <div class="resume-content"><?= nl2br(htmlspecialchars($data['anjuran'])) ?></div>
            </div>
            
            <div class="resume-item">
                <div class="resume-title">KATEGORI</div>
                <div class="resume-content">
                    <strong><?= htmlspecialchars($data['kategori']) ?></strong>
                </div>
            </div>

            <div class="resume-item">
                <div class="resume-title">DERAJAD KESEHATAN</div>
                <div class="resume-content">
                    <?php if (!empty($data['derajad_kesehatan'])): ?>
                        <?php 
                        $derajad_class = 'derajad-' . strtolower($data['derajad_kesehatan']);
                        ?>
                        <span class="derajad-badge <?= $derajad_class ?>">
                            <?= htmlspecialchars($data['derajad_kesehatan']) ?>
                        </span>
                        <span><?= htmlspecialchars($derajad_text) ?></span>
                    <?php else: ?>
                        <span style="color: #6c757d; font-style: italic;">-</span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="ttd-section">
                <div class="ttd-container">
                    <p style="text-align: center;">Mengetahui</p>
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
                    <div class="ttd-jabatan"><?= htmlspecialchars($jabatan_dokter) ?></div>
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
