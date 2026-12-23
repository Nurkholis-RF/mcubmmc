<?php
session_start();
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    exit('<div class="alert alert-danger">Unauthorized access</div>');
}

include '../conf/koneksi.php';

if (!isset($_GET['registrasi_mcu_id']) || !is_numeric($_GET['registrasi_mcu_id'])) {
    exit('<div class="alert alert-danger">Invalid Registration ID</div>');
}

$registrasi_mcu_id = (int)$_GET['registrasi_mcu_id'];

// Query utama untuk mendapatkan data registrasi dan pasien
$query = "SELECT r.*, p.* 
          FROM registrasi_mcu r
          JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
          WHERE r.id = '$registrasi_mcu_id'";
$result = $koneksi->query($query);

if (!$result || $result->num_rows === 0) {
    die("Data registrasi tidak ditemukan");
}

$data = $result->fetch_assoc();
$no_rm = $data['no_rkm_medis'];
$nama = strtoupper($data['nm_pasien']);
$tgl_lahir = date('d/m/Y', strtotime($data['tgl_lahir']));

// Daftar semua pemeriksaan yang mungkin ada
$all_examinations = [
    'Pemeriksaan Fisik' => ['PEMERIKSAAN FISIK', 'FISIK'],
    'Treadmill' => ['TREADMILL', 'TREAD MILL', 'STRESS TEST'],
    'EKG' => ['EKG', 'ELEKTROKARDIOGRAFI'],
    'Radiologi' => ['RADIOLOGI', 'X-RAY', 'RONTGEN', 'USG'],
    'Laboratorium' => ['LABORATORIUM', 'LAB', 'DARAH', 'URINE', 'HEMATOLOGI'],
    'Spirometri' => ['SPIROMETRI', 'SPIROMETER', 'FUNGSI PARU']
];

// Array untuk menyimpan pemeriksaan yang akan dicetak
$examinations_to_print = [];
$has_laboratorium = false;

// Fungsi untuk mencocokkan pemeriksaan
function matchExamination($tindakan, $kategori, $keywords) {
    $string_to_check = strtoupper($tindakan . ' ' . $kategori);
    foreach ($keywords as $keyword) {
        if (strpos($string_to_check, $keyword) !== false) {
            return true;
        }
    }
    return false;
}

// Cek apakah menggunakan paket atau tindakan custom
if ($data['paket_id']) {
    $paket_id = $data['paket_id'];
    $query_paket = "SELECT pd.tindakan_id, t.nama_tindakan, t.kategori 
                    FROM paket_detail pd
                    JOIN tindakan t ON pd.tindakan_id = t.id
                    WHERE pd.paket_id = '$paket_id'";
    $result_paket = $koneksi->query($query_paket);
    
    while ($row = $result_paket->fetch_assoc()) {
        foreach ($all_examinations as $exam_key => $keywords) {
            if (matchExamination($row['nama_tindakan'], $row['kategori'], $keywords)) {
                if ($exam_key === 'Laboratorium') {
                    $has_laboratorium = true;
                } else {
                    $examinations_to_print[] = $exam_key;
                }
            }
        }
    }
} elseif ($data['tindakan_ids']) {
    $tindakan_ids = explode(',', $data['tindakan_ids']);
    $tindakan_ids = array_map('intval', $tindakan_ids);
    $tindakan_ids = implode(',', $tindakan_ids);
    
    $query_tindakan = "SELECT id, nama_tindakan, kategori 
                       FROM tindakan 
                       WHERE id IN ($tindakan_ids)";
    $result_tindakan = $koneksi->query($query_tindakan);
    
    while ($row = $result_tindakan->fetch_assoc()) {
        foreach ($all_examinations as $exam_key => $keywords) {
            if (matchExamination($row['nama_tindakan'], $row['kategori'], $keywords)) {
                if ($exam_key === 'Laboratorium') {
                    $has_laboratorium = true;
                } else {
                    $examinations_to_print[] = $exam_key;
                }
            }
        }
    }
}

// Tambahkan laboratorium 7x jika ditemukan
if ($has_laboratorium) {
    for ($i = 0; $i < 7; $i++) {
        array_unshift($examinations_to_print, 'Laboratorium');
    }
}

if (empty($examinations_to_print)) {
    die("Tidak ada pemeriksaan yang ditemukan untuk pasien ini");
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Label Barcode MCU</title>
    <style>
        @page {
            size: 56mm 20mm;
            margin: 0;
        }
        body {
            margin: 0;
            padding: 0;
            width: 56mm;
            height: 20mm;
            font-family: Arial, sans-serif;
            font-size: 6pt;
        }
        .label {
            width: 100%;
            height: 100%;
            box-sizing: border-box;
            padding: 0.5mm 1.5mm;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            position: relative;
            page-break-after: always;
        }
        .header {
            display: flex;
            justify-content: space-between;
            margin-bottom: 0.5mm;
        }
        .name {
            font-weight: bold;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            margin-bottom: 0.5mm;
        }
        .barcode-block {
            text-align: center;
            margin: 0;
        }
        .barcode {
            font-family: 'Libre Barcode 128', cursive;
            font-size: 30pt;
            transform: scaleY(1.6);
            line-height: 0.7;
            margin: 0;
            padding: 0;
            letter-spacing: 0.5px;
        }
        .exam-label {
            font-size: 6pt;
            margin-top: -2mm;
            font-weight: bold;
            text-align: center;
        }
    </style>
    <link href="https://fonts.googleapis.com/css2?family=Libre+Barcode+128&display=swap" rel="stylesheet">
</head>
<body>
<?php foreach ($examinations_to_print as $exam): ?>
<div class="label">
    <div>
        <div class="header">
            <div>No.RM : <?= $no_rm ?></div>
            <div>Tgl.lahir : <?= $tgl_lahir ?></div>
        </div>
        <div class="name">Nama : <?= $nama ?></div>
    </div>
    <div class="barcode-block">
        <div class="barcode">*<?= $no_rm ?>*</div>
        <div class="exam-label"><?= $exam ?></div>
    </div>
</div>
<?php endforeach; ?>

<script>
window.onload = function() {
    setTimeout(function() {
        window.print();
        setTimeout(function() {
            window.close();
        }, 100);
    }, 200);
};
</script>
</body>
</html>
