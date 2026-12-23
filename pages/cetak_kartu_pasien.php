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

$query = "SELECT r.*, p.*, pr.nama_perusahaan 
          FROM registrasi_mcu r
          JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
          LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
          WHERE r.id = '$registrasi_mcu_id'";

$result = $koneksi->query($query);

if (!$result) {
    die("Query gagal: " . $koneksi->error);
}

if ($result->num_rows === 0) {
    die("Data registrasi tidak ditemukan");
}

$data = $result->fetch_assoc();
$tanggal_mcu = date('d/m/Y', strtotime($data['tanggal']));

// Handle patient photo
$foto_pasien = '../images/no-photo.jpg'; // Default photo

if (!empty($data['foto_pasien'])) {
    // Format 1: Jika berupa nama file (contoh: pasien_004034_1754018210.jpg)
    if (preg_match('/^pasien_.*\.(jpg|jpeg|png)$/i', $data['foto_pasien'])) {
        $possible_paths = [
            '../uploads/pasien/' . $data['foto_pasien'],
            'uploads/pasien/' . $data['foto_pasien'],
            $data['foto_pasien']
        ];
        
        foreach ($possible_paths as $path) {
            if (file_exists($path)) {
                $foto_pasien = $path;
                break;
            }
        }
    } 
    // Format 2: Jika berupa data BLOB (binary)
    else if (is_string($data['foto_pasien']) && !empty($data['foto_pasien'])) {
        $foto_pasien = 'data:image/jpeg;base64,' . base64_encode($data['foto_pasien']);
    }
}

// Jika foto default tidak ada, buat placeholder SVG
if ($foto_pasien === '../images/no-photo.jpg' && !file_exists('../images/no-photo.jpg')) {
    $foto_pasien = 'data:image/svg+xml;base64,' . base64_encode(
        '<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100" viewBox="0 0 100 100">
         <rect width="100" height="100" fill="#ddd"/>
         <text x="50" y="50" font-family="Arial" font-size="12" fill="#666" text-anchor="middle">No Photo</text>
        </svg>'
    );
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Kartu Pasien MCU</title>
    <style>
        @page {
            size: A4;
            margin: 0;
        }
        body {
            font-family: 'Arial', sans-serif;
            margin: 0;
            padding: 0;
            width: 21cm;
            height: 29.7cm;
        }
        .half-page {
            width: 21cm;
            height: 14.85cm;
            padding: 1cm;
            box-sizing: border-box;
            position: relative;
            page-break-after: always;
            border-bottom: 1px dashed #ccc;
        }
        .letterhead {
            display: flex;
            align-items: center;
            margin-bottom: 15px;
            border-bottom: 2px solid #4b2e83;
            padding-bottom: 10px;
        }
        .logo {
            height: 60px;
            margin-right: 15px;
        }
        .header-text {
            text-align: center;
            flex-grow: 1;
        }
        .title {
            font-size: 18px;
            font-weight: bold;
            margin-bottom: 5px;
            color: #4b2e83;
        }
        .subtitle {
            font-size: 14px;
            margin-bottom: 0;
        }
        .patient-info {
            margin-bottom: 15px;
            line-height: 1.5;
            display: flex;
        }
        .patient-info-left {
            flex: 1;
        }
        .patient-info-right {
            width: 100px;
            text-align: center;
        }
        .patient-photo {
            width: 80px;
            height: 100px;
            object-fit: cover;
            border: 1px solid #ddd;
            display: block;
            margin: 0 auto;
        }
        .patient-info div {
            margin-bottom: 5px;
        }
        .info-label {
            font-weight: bold;
            display: inline-block;
            width: 120px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 15px;
            table-layout: fixed;
        }
        table, th, td {
            border: 1px solid #000;
        }
        th, td {
            padding: 5px;
            font-size: 12px;
            height: 19mm;
        }
        th {
            background-color: #f2f2f2;
            text-align: center;
        }
        .col-no {
            width: 15mm;
            text-align: center;
        }
        .col-exam {
            width: 30mm;
        }
        .col-time {
            width: 20mm;
            text-align: center;
        }
        .col-label {
            width: 40mm;
        }
        .col-staff {
            width: 25mm;
            text-align: center;
        }
        .signature-box {
            width: 33mm;
            text-align: center;
            margin-top: 20px;
            float: right;
        }
        .signature-line {
            border-top: 1px solid #000;
            margin-top: 30px;
            padding-top: 5px;
        }
        .instructions {
            font-size: 12px;
            margin-top: 10px;
            line-height: 1.5;
            border-top: 1px solid #000;
            padding-top: 10px;
        }
        @media print {
            .half-page {
                border-bottom: none;
            }
            .no-print {
                display: none;
            }
        }
    </style>
</head>
<body onload="window.print();">
    <div class="half-page">
        <div class="letterhead">
            <img src="../images/bmmc.png" alt="Logo" class="logo">
            <div class="header-text">
                <div class="title">KARTU PASIEN MEDICAL CHECKUP</div>
                <div class="subtitle">BHINA MIGAS MEDICAL CENTER</div>
            </div>
        </div>
        
        <div class="patient-info">
            <div class="patient-info-left">
                <div><span class="info-label">Nama Pasien:</span> <?= htmlspecialchars($data['nm_pasien']) ?></div>
                <div><span class="info-label">No. KTP:</span> <?= htmlspecialchars($data['no_ktp'] ?? '-') ?></div>
                <div><span class="info-label">Perusahaan:</span> <?= htmlspecialchars($data['nama_perusahaan'] ?? '-') ?></div>
                <div><span class="info-label">Alamat:</span> <?= htmlspecialchars($data['alamat'] ?? '-') ?></div>
                <div><span class="info-label">Tanggal MCU:</span> <?= $tanggal_mcu ?></div>
            </div>
            <div class="patient-info-right">
                <img src="<?= $foto_pasien ?>" alt="Foto Pasien" class="patient-photo">
            </div>
        </div>
        
        <table>
            <thead>
                <tr>
                    <th class="col-no">No</th>
                    <th class="col-exam">Pemeriksaan</th>
                    <th class="col-time">Jam Mulai</th>
                    <th class="col-time">Jam Selesai</th>
                    <th class="col-label">Keterangan</th>
                    <th class="col-staff">Petugas</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="col-no">1</td>
                    <td class="col-exam">Pemeriksaan Fisik</td>
                    <td class="col-time"></td>
                    <td class="col-time"></td>
                    <td class="col-label">(kolom ini akan ditempel sticker label oleh petugas)</td>
                    <td class="col-staff"></td>
                </tr>
                <tr>
                    <td class="col-no">2</td>
                    <td class="col-exam">Radiologi</td>
                    <td class="col-time"></td>
                    <td class="col-time"></td>
                    <td class="col-label">(kolom ini akan ditempel sticker label oleh petugas)</td>
                    <td class="col-staff"></td>
                </tr>
                <tr>
                    <td class="col-no">3</td>
                    <td class="col-exam">Laboratorium</td>
                    <td class="col-time"></td>
                    <td class="col-time"></td>
                    <td class="col-label">(kolom ini akan ditempel sticker label oleh petugas)</td>
                    <td class="col-staff"></td>
                </tr>
                <tr>
                    <td class="col-no">4</td>
                    <td class="col-exam">EKG</td>
                    <td class="col-time"></td>
                    <td class="col-time"></td>
                    <td class="col-label">(kolom ini akan ditempel sticker label oleh petugas)</td>
                    <td class="col-staff"></td>
                </tr>
                <tr>
                    <td class="col-no">5</td>
                    <td class="col-exam">Spiro</td>
                    <td class="col-time"></td>
                    <td class="col-time"></td>
                    <td class="col-label">(kolom ini akan ditempel sticker label oleh petugas)</td>
                    <td class="col-staff"></td>
                </tr>
                <tr>
                    <td class="col-no">6</td>
                    <td class="col-exam">Treadmill</td>
                    <td class="col-time"></td>
                    <td class="col-time"></td>
                    <td class="col-label">(kolom ini akan ditempel sticker label oleh petugas)</td>
                    <td class="col-staff"></td>
                </tr>
                <tr>
                    <td class="col-no">7</td>
                    <td class="col-exam">Audiometri</td>
                    <td class="col-time"></td>
                    <td class="col-time"></td>
                    <td class="col-label">(kolom ini akan ditempel sticker label oleh petugas)</td>
                    <td class="col-staff"></td>
                </tr>
            </tbody>
        </table>
        
        <div class="instructions">
            <strong>Kartu Pemeriksaan MCU</strong><br>
            Kartu ini wajib dibawa dan ditunjukkan kepada petugas pada setiap tahap pemeriksaan.<br>
            Setelah pemeriksaan selesai, petugas akan menempelkan stiker barcode dan membubuhkan tanda tangan pada kolom yang tersedia.<br>
            Mohon simpan dan gunakan kartu ini hingga seluruh rangkaian pemeriksaan MCU selesai dilaksanakan.
        </div>
    </div>

    <!-- Debug Info (hidden) -->
    <div style="display:none;">
        <h3>Debug Information</h3>
        <p>Foto Path from DB: <?= htmlspecialchars($data['foto_pasien'] ?? 'NULL') ?></p>
        <p>Final Photo Path: <?= htmlspecialchars($foto_pasien) ?></p>
        <p>File Exists: <?= file_exists($foto_pasien) ? 'YES' : 'NO' ?></p>
        <p>Is Blob Data: <?= strpos($foto_pasien, 'data:image') === 0 ? 'YES' : 'NO' ?></p>
    </div>

    <div class="no-print" style="position: fixed; bottom: 20px; right: 20px;">
        <button onclick="window.print()" style="padding: 10px 20px; background: #4b2e83; color: white; border: none; cursor: pointer;">
            Cetak Kartu
        </button>
    </div>

    <script>
        window.onafterprint = function() {
            setTimeout(function() {
                window.close();
            }, 500);
        };
    </script>
</body>
</html>
