<?php
declare(strict_types=1);
error_reporting(E_ALL);
ini_set('display_errors', '1');
session_start();

// ✅ Autentikasi Admin
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    exit('<div class="alert alert-danger">Unauthorized access</div>');
}

require_once '../conf/koneksi.php';

// ✅ Validasi Parameter
if (!isset($_GET['registrasi_mcu_id']) || !ctype_digit($_GET['registrasi_mcu_id'])) {
    exit('<div class="alert alert-danger">Invalid Registration ID</div>');
}

$registrasi_mcu_id = (int)$_GET['registrasi_mcu_id'];

// ✅ Ambil Data Pasien
$stmt = $koneksi->prepare("
    SELECT r.*, p.*, pr.nama_perusahaan 
    FROM registrasi_mcu r
    JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
    LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
    WHERE r.id = ?
");
$stmt->bind_param("i", $registrasi_mcu_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    exit('<div class="alert alert-danger">Data registrasi tidak ditemukan</div>');
}

$data = $result->fetch_assoc();

// ✅ Fungsi Hitung Umur
function calculateAge(string $birthdate): int {
    $birth = new DateTime($birthdate);
    $today = new DateTime();
    return $today->diff($birth)->y;
}

// ✅ Cek dan Siapkan Foto Pasien
$foto_pasien = '';
if (!empty($data['foto_pasien'])) {
    if (strpos($data['foto_pasien'], 'pasien_') === 0) {
        $foto_path = '../uploads/pasien/' . $data['foto_pasien'];
        if (file_exists($foto_path)) {
            $foto_pasien = '<div class="foto-wrapper"><img src="' . $foto_path . '" class="foto-pasien" alt="Foto Pasien"></div>';
        }
    } else {
        $encoded = base64_encode($data['foto_pasien']);
        $foto_pasien = '<div class="foto-wrapper"><img src="data:image/jpeg;base64,' . $encoded . '" class="foto-pasien" alt="Foto Pasien"></div>';
    }
}

// ✅ Format Data
$age = calculateAge($data['tgl_lahir']);
$tgl_lahir_formatted = $data['tmp_lahir'] . ', ' . date('d/m/Y', strtotime($data['tgl_lahir']));
$tanggal_mcu_formatted = date('d/m/Y', strtotime($data['tanggal']));
$tahun_registrasi = date('Y', strtotime($data['tanggal']));
$jk_text = $data['jk'] === 'L' ? 'Laki-laki' : 'Perempuan';
$nomor_mcu = "RM" . htmlspecialchars($data['no_rkm_medis']) . "/MCU" . $tahun_registrasi . "/" . $registrasi_mcu_id;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Cover MCU</title>
    <style>
        @page { size: A4; margin: 0; }
        body {
            font-family: 'Segoe UI', sans-serif;
            margin: 0;
            padding: 0;
            background: linear-gradient(135deg, #f4f7fc, #e8eef7);
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .cover-container {
            width: 21cm;
            height: 29.7cm;
            background: white;
            position: relative;
            overflow: hidden;
        }
        .header {
            background: linear-gradient(90deg, #003c8f, #007bff);
            color: white;
            display: flex;
            align-items: center;
            padding: 20px 40px;
            border-bottom-left-radius: 50px;
            border-bottom: 5px solid #ff9800;
            box-shadow: 0 4px 10px rgba(0,0,0,0.1);
        }
        .logo {
            height: 80px;
            background: white;
            padding: 8px;
            border-radius: 12px;
            box-shadow: 0 2px 6px rgba(0,0,0,0.1);
        }
        .header-text {
            margin-left: 20px;
        }
        .clinic-name {
            font-size: 26px;
            font-weight: bold;
        }
        .clinic-tagline {
            font-size: 14px;
            color: #ffe1c4;
        }
        .title {
            text-align: center;
            margin-top: 70px;
            font-size: 44px;
            font-weight: 700;
            color: #003c8f;
            text-transform: uppercase;
            letter-spacing: 3px;
        }
        .confidential {
            text-align: center;
            font-size: 22px;
            font-weight: bold;
            color: #ff9800;
            margin-top: 10px;
        }
        .foto-wrapper {
            display: flex;
            justify-content: center;
            margin: 30px auto 20px;
            width: 130px;
            height: 160px;
            border: 2px solid #003c8f;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 10px rgba(0,0,0,0.15);
        }
        .foto-pasien {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .watermark {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            opacity: 0.06;
            width: 60%;
            z-index: 0;
        }
        .patient-box {
            position: relative;
            z-index: 1;
            width: 70%;
            margin: 20px auto 0;
            background: #fff;
            border: 1px solid rgba(0, 33, 71, 0.25);
            border-left: 8px solid #ff9800;
            border-radius: 16px;
            padding: 25px 35px;
            font-size: 15px;
            line-height: 1.7;
            box-shadow: 0 6px 20px rgba(0,0,0,0.08);
        }
        .patient-box h3 {
            margin-top: 0;
            text-align: center;
            color: #003c8f;
            margin-bottom: 20px;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        .info-row {
            display: flex;
            margin-bottom: 8px;
        }
        .label {
            width: 180px;
            font-weight: bold;
            color: #003c8f;
        }
        .value {
            flex: 1;
            border-bottom: 1px dotted #aaa;
        }
        .notice {
            text-align: center;
            margin-top: 25px;
            font-size: 14px;
            font-weight: bold;
            color: #ff9800;
            background: rgba(0, 60, 143, 0.05);
            padding: 10px 20px;
            border: 1px dashed #003c8f;
            border-radius: 8px;
        }
        .notice .subtext {
            display: block;
            color: #003c8f;
            font-weight: normal;
            font-size: 13px;
            margin-top: 5px;
        }
        .footer {
            position: absolute;
            bottom: 20px;
            width: 100%;
            text-align: center;
            font-size: 12px;
            color: #666;
        }
        @media print {
            body {
                background: white;
            }
            .cover-container {
                box-shadow: none;
            }
        }
    </style>
</head>
<body onload="window.print();">
    <div class="cover-container">
        <div class="header">
            <img src="../images/logo.png" class="logo" alt="Logo">
            <div class="header-text">
                <div class="clinic-name">KLINIK UTAMA BHINA MIGAS</div>
                <div class="clinic-tagline">Mitra Sehat Pekerja Indonesia</div>
            </div>
        </div>

        <div class="title">Medical Report</div>
        <div class="confidential">★ Rahasia ★</div>

        <?= $foto_pasien ?>

        <img src="../images/logo.png" class="watermark" alt="Watermark Logo">

        <div class="patient-box">
            <h3>Informasi Pemeriksaan</h3>
            <div class="info-row"><div class="label">No. MCU</div><div class="value">: <?= $nomor_mcu ?></div></div>
            <div class="info-row"><div class="label">Tanggal</div><div class="value">: <?= $tanggal_mcu_formatted ?></div></div>
            <div class="info-row"><div class="label">Nama</div><div class="value">: <?= htmlspecialchars($data['nm_pasien']) ?></div></div>
            <div class="info-row"><div class="label">TTL</div><div class="value">: <?= $tgl_lahir_formatted ?></div></div>
            <div class="info-row"><div class="label">Jenis Kelamin / Usia</div><div class="value">: <?= $jk_text ?> / <?= $age ?> Tahun</div></div>
            <div class="info-row"><div class="label">Perusahaan</div><div class="value">: <?= htmlspecialchars($data['nama_perusahaan'] ?? '-') ?></div></div>
            <div class="info-row"><div class="label">NIP</div><div class="value">: <?= htmlspecialchars($data['nip'] ?? '-') ?></div></div>
            <div class="info-row"><div class="label">Departemen</div><div class="value">: -</div></div>
            <div class="notice">
                Dokumen ini berisi informasi medis rahasia
                <span class="subtext">Dilarang memperbanyak tanpa izin tertulis dari perusahaan atau nama diatas.</span>
            </div>
        </div>

        <div class="footer">© 2025 Klinik Utama Bhina Migas</div>
    </div>

    <script>
        window.onafterprint = () => setTimeout(() => window.close(), 600);
    </script>
</body>
</html>

