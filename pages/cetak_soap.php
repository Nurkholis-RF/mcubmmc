<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

// Authentication check
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    exit('<div class="alert alert-danger">Unauthorized access</div>');
}

include '../conf/koneksi.php';

if (!isset($_GET['registrasi_mcu_id']) || !is_numeric($_GET['registrasi_mcu_id'])) {
    exit('<div class="alert alert-danger">Invalid Registration ID</div>');
}

$registrasi_mcu_id = (int)$_GET['registrasi_mcu_id'];

// Function untuk generate QR code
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
    $sql = "SELECT 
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
            r.id as registrasi_id,
            r.dokter_nik,
            d.nama as nama_dokter,
            d.sip
        FROM soap s 
        JOIN pasien p ON s.no_rkm_medis = p.no_rkm_medis
        JOIN registrasi_mcu r ON s.registrasi_mcu_id = r.id
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        LEFT JOIN dokter d ON r.dokter_nik = d.nik
        WHERE s.registrasi_mcu_id = ?";
    
    $query = $koneksi->prepare($sql);
    
    if (!$query) {
        throw new Exception("Prepare failed: " . $koneksi->error);
    }
    
    $bind_result = $query->bind_param("i", $registrasi_mcu_id);
    if (!$bind_result) {
        throw new Exception("Bind param failed: " . $query->error);
    }
    
    $execute_result = $query->execute();
    if (!$execute_result) {
        throw new Exception("Execute failed: " . $query->error);
    }
    
    $result = $query->get_result();
    $data = $result->fetch_assoc();

    if (!$data) {
        throw new Exception("Data SOAP tidak ditemukan untuk registrasi ini");
    }

    // Format data
    $jenis_kelamin = ($data['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
    
    // LANGSUNG MENGGUNAKAN NAMA TANPA GELAR
    $nama_lengkap = htmlspecialchars($data['nm_pasien']);
    
    $umur = $data['umur'] . ' tahun';
    $perusahaan = !empty($data['perusahaan']) ? $data['perusahaan'] : '-';
    $nip_departemen = !empty($data['nip']) ? $data['nip'] : '-';
    $jenis_pekerjaan = !empty($data['pekerjaan']) ? $data['pekerjaan'] : '-';
    $nama_dokter = !empty($data['nama_dokter']) ? $data['nama_dokter'] : '-';
    $sip_dokter = !empty($data['sip']) ? $data['sip'] : '-';

    $tahun_registrasi = date('Y', strtotime($data['tanggal_registrasi']));
    $nomor_mcu = "RM" . htmlspecialchars($data['no_rkm_medis']) . "/MCU" . $tahun_registrasi . "/" . $data['registrasi_id'];

    // Generate QR code
    $qrData = "PEMERIKSAAN_FISIK|ID:".$registrasi_mcu_id."|RM:" . $data['no_rkm_medis'] . "|TGL:" . date('Ymd', strtotime($data['tanggal_periksa']));
    $qrCodeUrl = generateQRCode($qrData);

} catch (Exception $e) {
    die('<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>');
}

$currentYear = date('Y');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak Hasil Pemeriksaan Fisik</title>
    <style>
        /* RESET STYLE UNTUK CETAK */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: Arial, sans-serif;
            font-size: 11pt;
            width: 100%;
            margin: 0;
            padding: 0;
            line-height: 1.2;
            color: #000;
            background: #fff;
        }
        
        /* SETTING HALAMAN CETAK */
        @page {
            size: A4;
            margin: 1.5cm;
        }
        
        @media print {
            body {
                width: 100%;
                margin: 0;
                padding: 0;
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
            
            /* Pastikan footer tidak bertumpuk dengan konten */
            .main-content {
                padding-bottom: 80px;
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
            margin-bottom: 15px;
        }
        
        .header-title {
            text-align: center;
            margin-bottom: 15px;
        }
        
        .header-title h3 {
            font-size: 14pt;
            margin-bottom: 5px;
        }
        
        .header-title h4 {
            font-size: 12pt;
            font-weight: normal;
        }
        
        /* TABEL INFORMASI PASIEN */
        .patient-info {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 15px;
            font-size: 11pt;
        }
        
        .patient-info td {
            padding: 5px;
            vertical-align: top;
            text-align: left;
        }
        
        .patient-info td:nth-child(odd) {
            font-weight: bold;
            width: 20%;
        }
        
        .patient-info td:nth-child(even) {
            width: 30%;
        }
        
        /* BAGIAN JUDUL */
        .section-title {
            background-color: #f2f2f2;
            font-weight: bold;
            padding: 6px;
            margin: 15px 0 8px 0;
            border: 1px solid #ddd;
            font-size: 11pt;
            text-align: left;
        }
        
        /* TABEL UTAMA */
        .content-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
            font-size: 11pt;
            table-layout: fixed;
        }
        
        .content-table, .content-table th, .content-table td {
            border: 1px solid #ddd;
        }
        
        .content-table th, .content-table td {
            padding: 5px;
            vertical-align: top;
            text-align: left;
        }
        
        .content-table th {
            background-color: #f9f9f9;
            font-weight: bold;
        }
        
        .content-table .sub-section {
            background-color: #f0f0f0;
            font-weight: bold;
        }
        
        /* KOLOM TABEL */
        .col-pemeriksaan {
            width: 25%;
        }
        
        .col-hasil {
            width: 20%;
        }
        
        .col-keterangan {
            width: 55%;
        }
        
        /* TABEL TANPA BORDER */
        .no-border {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
            font-size: 11pt;
        }
        
        .no-border td {
            padding: 4px;
            vertical-align: top;
            text-align: left;
        }
        
        .no-border td:first-child {
            width: 25%;
        }
        
        .no-border td:nth-child(2) {
            width: 2%;
        }
        
        .no-border td:last-child {
            width: 73%;
        }
        
        /* TANDA TANGAN DAN QR CODE */
        .ttd-section {
            margin-top: 30px;
            text-align: right;
        }
        
        .ttd-container {
            display: inline-block;
            text-align: center;
        }
        
        .ttd-name {
            font-weight: bold;
            margin-top: 10px;
        }
        
        .ttd-line {
            width: 200px;
            border-top: 1px solid #000;
            margin: 5px auto;
        }
        
        .ttd-sip {
            font-size: 10pt;
        }
        
        .qr-code-container {
            width: 100px;
            height: 100px;
            margin: 0 auto;
            border: 1px solid #ddd;
        }
        
        .qr-code-container img {
            width: 100%;
            height: auto;
        }
        
        /* FOOTER */
        .footer-img-container {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            width: 100%;
            text-align: center;
            height: 80px;
        }
        
        .footer-img-container img {
            width: 100%;
            height: auto;
            max-height: 80px;
        }
        
        /* TOMBOL CETAK */
        .no-print {
            text-align: center;
            margin: 20px 0;
        }
        
        .print-button {
            padding: 10px 20px;
            background-color: #4CAF50;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 11pt;
        }
        
        .print-button:hover {
            background-color: #45a049;
        }
        
        /* PERBAIKAN KHUSUS UNTUK CETAK */
        @media print {
            body, table, td, th {
                font-size: 11pt !important;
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
            
            /* Pastikan tidak ada elemen yang terpotong */
            .content-table td, .content-table th {
                padding: 4px !important;
                word-wrap: break-word;
            }
            
            /* Perbaikan untuk teks rata kiri */
            .text-left {
                text-align: left !important;
            }
            
            /* Pastikan footer tidak menumpuk dengan konten */
            .main-content {
                margin-bottom: 90px !important;
            }
        }
    </style>
</head>
<body>
    <!-- Page 1 -->
    <div class="container">
        <div class="header">
            <?php include '../includes/header_cetak.php'; ?>
        </div>

        <div class="header-title">
            <h3>HASIL PEMERIKSAAN FISIK</h3>
            <h4>Medical Check Up</h4>
        </div>

        <table class="patient-info">
            <tr>
                <td>Nama</td>
                <td class="text-left"><?= $nama_lengkap ?></td>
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
                <td>Tanggal Pemeriksaan</td>
                <td class="text-left"><?= date('d-m-Y', strtotime($data['tanggal_periksa'])) ?></td>
            </tr>
        </table>

        <div class="section-title">RIWAYAT PENYAKIT</div>
        <table class="no-border">
            <tr>
                <td>Keluhan utama</td>
                <td>:</td>
                <td class="text-left"><?= !empty($data['keluhan_utama']) ? htmlspecialchars($data['keluhan_utama']) : 'Tidak ada' ?></td>
            </tr>
            <tr>
                <td>Riwayat penyakit sekarang</td>
                <td>:</td>
                <td class="text-left"><?= !empty($data['riwayat_penyakit_sekarang']) ? htmlspecialchars($data['riwayat_penyakit_sekarang']) : 'Tidak ada' ?></td>
            </tr>
            <tr>
                <td>Riwayat penyakit terdahulu</td>
                <td>:</td>
                <td class="text-left"><?= !empty($data['riwayat_penyakit_terdahulu']) ? htmlspecialchars($data['riwayat_penyakit_terdahulu']) : 'Tidak ada' ?></td>
            </tr>
            <tr>
                <td>Riwayat keluarga</td>
                <td>:</td>
                <td class="text-left"><?= !empty($data['riwayat_keluarga']) ? htmlspecialchars($data['riwayat_keluarga']) : 'Tidak ada' ?></td>
            </tr>
            <tr>
                <td>Riwayat pengobatan</td>
                <td>:</td>
                <td class="text-left"><?= !empty($data['riwayat_pengobatan']) ? htmlspecialchars($data['riwayat_pengobatan']) : 'Tidak ada' ?></td>
            </tr>
            <tr>
                <td>Riwayat kebiasaan</td>
                <td>:</td>
                <td class="text-left"><?= !empty($data['riwayat_kebiasaan']) ? htmlspecialchars($data['riwayat_kebiasaan']) : 'Merokok (-), Alkohol (-), Olahraga (jarang)' ?></td>
            </tr>
        </table>

        <div class="section-title">PEMERIKSAAN</div>
        <table class="content-table">
            <thead>
                <tr>
                    <th class="col-pemeriksaan text-left">Pemeriksaan</th>
                    <th class="col-hasil text-left">Hasil</th>
                    <th class="col-keterangan text-left">Keterangan</th>
                </tr>
            </thead>
            <tbody>
                <tr class="sub-section">
                    <td colspan="3" class="text-left">Keadaan pasien</td>
                </tr>
                <tr>
                    <td class="text-left">GCS</td>
                    <td class="text-left"><?= !empty($data['gcs']) ? htmlspecialchars($data['gcs']) : '-' ?></td>
                    <td class="text-left"></td>
                </tr>
                <tr>
                    <td class="text-left">Tekanan darah</td>
                    <td class="text-left"><?= !empty($data['tekanan_darah']) ? htmlspecialchars($data['tekanan_darah']) . ' mmHg' : '-' ?></td>
                    <td class="text-left">
                        <?php
                        if (!empty($data['tekanan_darah'])) {
                            $tekanan_darah = explode('/', $data['tekanan_darah']);
                            $tds = (int)$tekanan_darah[0];
                            $tdd = isset($tekanan_darah[1]) ? (int)$tekanan_darah[1] : 0;
                            
                            $normal = ($tds < 120 && $tdd < 80) ? 'font-weight:bold' : 'text-decoration:line-through';
                            $prehipertensi = (($tds >= 120 && $tds <= 139) || ($tdd >= 80 && $tdd <= 89)) ? 'font-weight:bold' : 'text-decoration:line-through';
                            $hipertensi1 = (($tds >= 140 && $tds <= 159) || ($tdd >= 90 && $tdd <= 99)) ? 'font-weight:bold' : 'text-decoration:line-through';
                            $hipertensi2 = ($tds >= 160 || $tdd >= 100) ? 'font-weight:bold' : 'text-decoration:line-through';
                            ?>
                            <span style="<?= $normal ?>">Normal (TDS &lt;120 dan TDD &lt;80)</span><br>
                            <span style="<?= $prehipertensi ?>">Prehipertensi (TDS 120-139 atau TDD 80-89)</span><br>
                            <span style="<?= $hipertensi1 ?>">Hipertensi Grade I (TDS 140-159 atau TDD 90-99)</span><br>
                            <span style="<?= $hipertensi2 ?>">Hipertensi Grade II (TDS &gt;160 atau TDD&gt;100)</span>
                        <?php } else { ?>
                            -
                        <?php } ?>
                    </td>
                </tr>
                <tr>
                    <td class="text-left">Nadi</td>
                    <td class="text-left"><?= !empty($data['nadi']) ? htmlspecialchars($data['nadi']) . ' x/menit' : '-' ?></td>
                    <td class="text-left"></td>
                </tr>
                <tr>
                    <td class="text-left">Respirasi</td>
                    <td class="text-left"><?= !empty($data['respirasi']) ? htmlspecialchars($data['respirasi']) . ' x/menit' : '-' ?></td>
                    <td class="text-left"></td>
                </tr>
                <tr>
                    <td class="text-left">Suhu</td>
                    <td class="text-left"><?= !empty($data['suhu']) ? htmlspecialchars($data['suhu']) . ' °C' : '-' ?></td>
                    <td class="text-left"></td>
                </tr>
                <tr>
                    <td class="text-left">SpO2</td>
                    <td class="text-left"><?= !empty($data['spo2']) ? htmlspecialchars($data['spo2']) . ' %' : '-' ?></td>
                    <td class="text-left"></td>
                </tr>
                <tr>
                    <td class="text-left">Tinggi badan</td>
                    <td class="text-left"><?= !empty($data['tinggi_badan']) ? htmlspecialchars($data['tinggi_badan']) . ' cm' : '-' ?></td>
                    <td class="text-left"></td>
                </tr>
                <tr>
                    <td class="text-left">Berat badan</td>
                    <td class="text-left"><?= !empty($data['berat_badan']) ? htmlspecialchars($data['berat_badan']) . ' kg' : '-' ?></td>
                    <td class="text-left"></td>
                </tr>
                <tr>
                    <td class="text-left">Indeks massa tubuh</td>
                    <td class="text-left"><?= !empty($data['imt_nilai']) ? htmlspecialchars($data['imt_nilai']) : '-' ?></td>
                    <td class="text-left">
                        <?php
                        if (!empty($data['imt_nilai'])) {
                            $imt = (float)$data['imt_nilai'];
                            $underweight = ($imt < 18.5) ? 'font-weight:bold' : 'text-decoration:line-through';
                            $normal = ($imt >= 18.5 && $imt <= 25.0) ? 'font-weight:bold' : 'text-decoration:line-through';
                            $overweight = ($imt >= 25.1 && $imt <= 27.0) ? 'font-weight:bold' : 'text-decoration:line-through';
                            $obesitas = ($imt > 27.0) ? 'font-weight:bold' : 'text-decoration:line-through';
                            ?>
                            <span style="<?= $underweight ?>">Underweight (&lt;18,5)</span><br>
                            <span style="<?= $normal ?>">Normal (18,5–25,0)</span><br>
                            <span style="<?= $overweight ?>">Overweight (25,1–27,0)</span><br>
                            <span style="<?= $obesitas ?>">Obesitas (&gt;27,0)</span>
                        <?php } else { ?>
                            -
                        <?php } ?>
                    </td>
                </tr>      
                <tr class="sub-section">
                    <td colspan="3" class="text-left">Kepala</td>
                </tr>
                <tr>
                    <td class="text-left">Bentuk kepala</td>
                    <td class="text-left"><?= !empty($data['bentuk_kepala']) ? htmlspecialchars($data['bentuk_kepala']) : '-' ?></td>
                    <td class="text-left"></td>
                </tr>
                <tr>
                    <td class="text-left">Nyeri tekan</td>
                    <td class="text-left"><?= !empty($data['nyeri_tekan_kepala']) ? htmlspecialchars($data['nyeri_tekan_kepala']) : '-' ?></td>
                    <td class="text-left">
                        <?= !empty($data['nyeri_tekan_kepala_keterangan']) ? htmlspecialchars($data['nyeri_tekan_kepala_keterangan']) : '-' ?>
                    </td>
                </tr>
                
                <tr class="sub-section">
                    <td colspan="3" class="text-left">Kulit</td>
                </tr>
                <tr>
                    <td class="text-left">Warna kulit</td>
                    <td class="text-left"><?= !empty($data['warna_kulit']) ? htmlspecialchars($data['warna_kulit']) : '-' ?></td>
                    <td class="text-left"></td>
                </tr>
                <tr>
                    <td class="text-left">Lesi</td>
                    <td class="text-left"><?= !empty($data['lesi_kulit']) ? htmlspecialchars($data['lesi_kulit']) : '-' ?></td>
                    <td class="text-left">
                        <?= !empty($data['lesi_kulit_keterangan']) ? htmlspecialchars($data['lesi_kulit_keterangan']) : '-' ?>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    <!-- Page 2 -->
    <div class="page-break"></div>
    
    <div class="container">
        <div class="header">
            <?php include '../includes/header_cetak.php'; ?>
        </div>

        <div class="header-title">
            <h3>HASIL PEMERIKSAAN FISIK - Page 2</h3>
            <h4>Medical Check Up</h4>
        </div>

        <table class="patient-info">
            <tr>
                <td>Nama</td>
                <td class="text-left"><?= $nama_lengkap ?></td>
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
                <td>Tanggal Pemeriksaan</td>
                <td class="text-left"><?= date('d-m-Y', strtotime($data['tanggal_periksa'])) ?></td>
            </tr>
        </table>

        <table class="content-table">
            <tbody>
                <tr class="sub-section">
                    <td colspan="3" class="text-left">Leher</td>
                </tr>
                <tr>
                    <td class="text-left">Benjolan</td>
                    <td class="text-left"><?= !empty($data['benjolan_leher']) ? htmlspecialchars($data['benjolan_leher']) : '-' ?></td>
                    <td class="text-left">
                        <?= !empty($data['benjolan_leher_keterangan']) ? htmlspecialchars($data['benjolan_leher_keterangan']) : '-' ?>
                    </td>
                </tr>
                <tr>
                    <td class="text-left">Nyeri tekan</td>
                    <td class="text-left"><?= !empty($data['nyeri_tekan_leher']) ? htmlspecialchars($data['nyeri_tekan_leher']) : '-' ?></td>
                    <td class="text-left">
                        <?= !empty($data['nyeri_tekan_leher_keterangan']) ? htmlspecialchars($data['nyeri_tekan_leher_keterangan']) : '-' ?>
                    </td>
                </tr>
                <tr>
                    <td class="text-left">Kedudukan trakea</td>
                    <td class="text-left"><?= !empty($data['kedudukan_trakea']) ? htmlspecialchars($data['kedudukan_trakea']) : '-' ?></td>
                    <td class="text-left">
                        <?= !empty($data['kedudukan_trakea_keterangan']) ? htmlspecialchars($data['kedudukan_trakea_keterangan']) : '-' ?>
                    </td>
                </tr>
                <tr>
                    <td class="text-left">KGB</td>
                    <td class="text-left"><?= !empty($data['kgb_leher']) ? htmlspecialchars($data['kgb_leher']) : '-' ?></td>
                    <td class="text-left">
                        <?= !empty($data['kgb_leher_keterangan']) ? htmlspecialchars($data['kgb_leher_keterangan']) : '-' ?>
                    </td>
                </tr>
                <tr>
                    <td class="text-left">Tiroid</td>
                    <td class="text-left"><?= !empty($data['tiroid']) ? htmlspecialchars($data['tiroid']) : '-' ?></td>
                    <td class="text-left"></td>
                </tr>
                <tr>
                    <td class="text-left">Massa</td>
                    <td class="text-left"><?= !empty($data['massa_leher']) ? htmlspecialchars($data['massa_leher']) : '-' ?></td>
                    <td class="text-left">
                        <?= !empty($data['massa_leher_keterangan']) ? htmlspecialchars($data['massa_leher_keterangan']) : '-' ?>
                    </td>
                </tr>
                
                <tr class="sub-section">
                    <td colspan="3" class="text-left">Saraf</td>
                </tr>
                <tr>
                    <td class="text-left">Romberg test</td>
                    <td class="text-left"><?= !empty($data['romberg_test']) ? htmlspecialchars($data['romberg_test']) : '-' ?></td>
                    <td class="text-left"></td>
                </tr>
                <tr>
                    <td class="text-left">Sistem sensorik</td>
                    <td class="text-left"><?= !empty($data['sistem_sensorik']) ? htmlspecialchars($data['sistem_sensorik']) : '-' ?></td>
                    <td class="text-left"></td>
                </tr>
                <tr>
                    <td class="text-left">Sistem motorik</td>
                    <td class="text-left"><?= !empty($data['sistem_motorik']) ? htmlspecialchars($data['sistem_motorik']) : '-' ?></td>
                    <td class="text-left"></td>
                </tr>
                <tr>
                    <td class="text-left">Refleks fisiologis</td>
                    <td class="text-left"><?= !empty($data['refleks_fisiologis']) ? htmlspecialchars($data['refleks_fisiologis']) : '-' ?></td>
                    <td class="text-left"></td>
                </tr>
                <tr>
                    <td class="text-left">Refleks patologis</td>
                    <td class="text-left"><?= !empty($data['refleks_patologis']) ? htmlspecialchars($data['refleks_patologis']) : '-' ?></td>
                    <td class="text-left"></td>
                </tr>
                
                <tr class="sub-section">
                    <td colspan="3" class="text-left">Mata</td>
                </tr>
                <tr>
                    <td class="text-left">Reflek pupil terhadap cahaya</td>
                    <td class="text-left"><?= !empty($data['refleks_pupil']) ? htmlspecialchars($data['refleks_pupil']) : '-' ?></td>
                    <td class="text-left"></td>
                </tr>
                <tr>
                    <td class="text-left">Kornea</td>
                    <td class="text-left"><?= !empty($data['kornea']) ? htmlspecialchars($data['kornea']) : '-' ?></td>
                    <td class="text-left"></td>
                </tr>
                <tr>
                    <td class="text-left">Konjungtiva</td>
                    <td class="text-left"><?= !empty($data['konjungtiva']) ? htmlspecialchars($data['konjungtiva']) : '-' ?></td>
                    <td class="text-left">
                        <?= !empty($data['konjungtiva_keterangan']) ? htmlspecialchars($data['konjungtiva_keterangan']) : '-' ?>
                    </td>
                </tr>
                <tr>
                    <td class="text-left">Visus</td>
                    <td class="text-left"><?= !empty($data['visus']) ? htmlspecialchars($data['visus']) : '-' ?></td>
                    <td class="text-left">
                        <?= !empty($data['visus_keterangan']) ? htmlspecialchars($data['visus_keterangan']) : '-' ?>
                    </td>
                </tr>
                <tr>
                    <td class="text-left">Luas lapang pandang</td>
                    <td class="text-left"><?= !empty($data['luas_lapang_pandang']) ? htmlspecialchars($data['luas_lapang_pandang']) : '-' ?></td>
                    <td class="text-left"></td>
                </tr>
                <tr>
                    <td class="text-left">Buta warna</td>
                    <td class="text-left"><?= !empty($data['buta_warna']) ? htmlspecialchars($data['buta_warna']) : '-' ?></td>
                    <td class="text-left"></td>
                </tr>
                
                <tr class="sub-section">
                    <td colspan="3" class="text-left">Penciuman</td>
                </tr>
                <tr>
                    <td class="text-left">Bentuk</td>
                    <td class="text-left"><?= !empty($data['bentuk_hidung']) ? htmlspecialchars($data['bentuk_hidung']) : '-' ?></td>
                    <td class="text-left"></td>
                </tr>
                <tr>
                    <td class="text-left">Fungsi penciuman</td>
                    <td class="text-left"><?= !empty($data['fungsi_penciuman']) ? htmlspecialchars($data['fungsi_penciuman']) : '-' ?></td>
                    <td class="text-left"></td>
                </tr>
                <tr>
                    <td class="text-left">Polip</td>
                    <td class="text-left"><?= !empty($data['polip']) ? htmlspecialchars($data['polip']) : '-' ?></td>
                    <td class="text-left"></td>
                </tr>
                
                <tr class="sub-section">
                    <td colspan="3" class="text-left">Pendengaran</td>
                </tr>
                <tr>
                    <td class="text-left">Bentuk daun telinga</td>
                    <td class="text-left"><?= !empty($data['bentuk_daun_telinga']) ? htmlspecialchars($data['bentuk_daun_telinga']) : '-' ?></td>
                    <td class="text-left"></td>
                </tr>
                <tr>
                    <td class="text-left">Peradangan</td>
                    <td class="text-left"><?= !empty($data['peradangan_telinga']) ? htmlspecialchars($data['peradangan_telinga']) : '-' ?></td>
                    <td class="text-left"></td>
                </tr>
                <tr>
                    <td class="text-left">Serumen</td>
                    <td class="text-left"><?= !empty($data['serumen']) ? htmlspecialchars($data['serumen']) : '-' ?></td>
                    <td class="text-left"></td>
                </tr>
                <tr>
                    <td class="text-left">Cairan</td>
                    <td class="text-left"><?= !empty($data['cairan_telinga']) ? htmlspecialchars($data['cairan_telinga']) : '-' ?></td>
                    <td class="text-left">
                        <?= !empty($data['cairan_telinga_keterangan']) ? htmlspecialchars($data['cairan_telinga_keterangan']) : '-' ?>
                    </td>
                </tr>
                <tr>
                    <td class="text-left">Membran timpani</td>
                    <td class="text-left"><?= !empty($data['membran_tympani']) ? htmlspecialchars($data['membran_tympani']) : '-' ?></td>
                    <td class="text-left"></td>
                </tr>
            </tbody>
        </table>
    </div>

    <!-- Page 3 -->
    <div class="page-break"></div>
    
    <div class="container">
        <div class="header">
            <?php include '../includes/header_cetak.php'; ?>
        </div>

        <div class="header-title">
            <h3>HASIL PEMERIKSAAN FISIK - Page 3</h3>
            <h4>Medical Check Up</h4>
        </div>

        <table class="patient-info">
            <tr>
                <td>Nama</td>
                <td class="text-left"><?= $nama_lengkap ?></td>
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
                <td>Tanggal Pemeriksaan</td>
                <td class="text-left"><?= date('d-m-Y', strtotime($data['tanggal_periksa'])) ?></td>
            </tr>
        </table>

        <table class="content-table">
            <tbody>
                <tr class="sub-section">
                    <td colspan="3" class="text-left">Mulut</td>
                </tr>
                <tr>
                    <td class="text-left">Bibir</td>
                    <td class="text-left"><?= !empty($data['bibir']) ? htmlspecialchars($data['bibir']) : '-' ?></td>
                    <td class="text-left"></td>
                </tr>
                <tr>
                    <td class="text-left">Gigi</td>
                    <td class="text-left"><?= !empty($data['gigi']) ? htmlspecialchars($data['gigi']) : '-' ?></td>
                    <td class="text-left">
                        <?= !empty($data['gigi_keterangan']) ? htmlspecialchars($data['gigi_keterangan']) : '-' ?>
                    </td>
                </tr>
                <tr>
                    <td class="text-left">Gusi</td>
                    <td class="text-left"><?= !empty($data['gusi']) ? htmlspecialchars($data['gusi']) : '-' ?></td>
                    <td class="text-left"></td>
                </tr>
                <tr>
                    <td class="text-left">Peradangan pada tonsil</td>
                    <td class="text-left"><?= !empty($data['peradangan_tonsil']) ? htmlspecialchars($data['peradangan_tonsil']) : '-' ?></td>
                    <td class="text-left"></td>
                </tr>
                
                <tr class="sub-section">
                    <td colspan="3" class="text-left">Dada/pernafasan</td>
                </tr>
                <tr>
                    <td class="text-left">Bentuk</td>
                    <td class="text-left"><?= !empty($data['bentuk_dada']) ? htmlspecialchars($data['bentuk_dada']) : '-' ?></td>
                    <td class="text-left"></td>
                </tr>
                <tr>
                    <td class="text-left">Jantung</td>
                    <td class="text-left"><?= !empty($data['jantung']) ? htmlspecialchars($data['jantung']) : '-' ?></td>
                    <td class="text-left"></td>
                </tr>
                <tr>
                    <td class="text-left">Pulmo</td>
                    <td class="text-left"><?= !empty($data['pulmo']) ? htmlspecialchars($data['pulmo']) : '-' ?></td>
                    <td class="text-left"></td>
                </tr>
                <tr>
                    <td class="text-left">Nyeri tekan</td>
                    <td class="text-left"><?= !empty($data['nyeri_tekan_dada']) ? htmlspecialchars($data['nyeri_tekan_dada']) : '-' ?></td>
                    <td class="text-left"></td>
                </tr>
                
                <tr class="sub-section">
                    <td colspan="3" class="text-left">Abdomen</td>
                </tr>
                <tr>
                    <td class="text-left">Bentuk</td>
                    <td class="text-left"><?= !empty($data['bentuk_abdomen']) ? htmlspecialchars($data['bentuk_abdomen']) : '-' ?></td>
                    <td class="text-left"></td>
                </tr>
                <tr>
                    <td class="text-left">Nyeri tekan</td>
                    <td class="text-left"><?= !empty($data['nyeri_tekan_abdomen']) ? htmlspecialchars($data['nyeri_tekan_abdomen']) : '-' ?></td>
                    <td class="text-left"></td>
                </tr>
                <tr>
                    <td class="text-left">Peristaltik</td>
                    <td class="text-left"><?= !empty($data['peristaltik']) ? htmlspecialchars($data['peristaltik']) : '-' ?></td>
                    <td class="text-left"></td>
                </tr>
                <tr>
                    <td class="text-left">Pembesaran hepar</td>
                    <td class="text-left"><?= !empty($data['pembesaran_hepar']) ? htmlspecialchars($data['pembesaran_hepar']) : '-' ?></td>
                    <td class="text-left"></td>
                </tr>
                <tr>
                    <td class="text-left">Pembesaran lien</td>
                    <td class="text-left"><?= !empty($data['pembesaran_lien']) ? htmlspecialchars($data['pembesaran_lien']) : '-' ?></td>
                    <td class="text-left"></td>
                </tr>
                
                <tr class="sub-section">
                    <td colspan="3" class="text-left">Ekstremitas</td>
                </tr>
                <tr>
                    <td class="text-left">Keterbatasan gerak</td>
                    <td class="text-left"><?= !empty($data['keterbatasan_gerak']) ? htmlspecialchars($data['keterbatasan_gerak']) : '-' ?></td>
                    <td class="text-left"></td>
                </tr>
                <tr>
                    <td class="text-left">Kekuatan motorik</td>
                    <td class="text-left"><?= !empty($data['kekuatan_motorik']) ? htmlspecialchars($data['kekuatan_motorik']) : '-' ?></td>
                    <td class="text-left"></td>
                </tr>
                
                <?php if (isset($data['benjolan_alat_kelamin']) || isset($data['anus_hemoroid'])): ?>
                <tr class="sub-section">
                    <td colspan="3" class="text-left">Pemeriksaan Tambahan</td>
                </tr>
                <?php if (isset($data['benjolan_alat_kelamin'])): ?>
                <tr>
                    <td class="text-left">Benjolan alat kelamin</td>
                    <td class="text-left"><?= !empty($data['benjolan_alat_kelamin']) ? htmlspecialchars($data['benjolan_alat_kelamin']) : '-' ?></td>
                    <td class="text-left">
                        <?= !empty($data['benjolan_alat_kelamin_keterangan']) ? htmlspecialchars($data['benjolan_alat_kelamin_keterangan']) : '-' ?>
                    </td>
                </tr>
                <?php endif; ?>
                <?php if (isset($data['anus_hemoroid'])): ?>
                <tr>
                    <td class="text-left">Anus/Hemoroid</td>
                    <td class="text-left"><?= !empty($data['anus_hemoroid']) ? htmlspecialchars($data['anus_hemoroid']) : '-' ?></td>
                    <td class="text-left">
                        <?= !empty($data['anus_hemoroid_keterangan']) ? htmlspecialchars($data['anus_hemoroid_keterangan']) : '-' ?>
                    </td>
                </tr>
                <?php endif; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Tanda Tangan Dokter dengan QR Code -->
        <div class="ttd-section">
            <div class="ttd-container">
                <p>Mengetahui</p>
                <?php if (isset($qrCodeUrl)): ?>
                    <div class="qr-code-container">
                        <img src="<?= $qrCodeUrl ?>" alt="QR Code">
                    </div>
                <?php else: ?>
                    <div style="width:100px;height:100px;background-color:#f8d7da;color:#721c24;margin:0 auto;display:flex;align-items:center;justify-content:center;font-size:9pt;">
                        QR Code tidak tersedia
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
        <img src="../images/footer.png" alt="Footer">
    </div>

    <div class="no-print">
        <button onclick="window.print()" class="print-button">
            Cetak Laporan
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
