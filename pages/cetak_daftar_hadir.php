<?php
// =============================================================================
// CETAK DAFTAR HADIR - SISTEM MCU
// =============================================================================
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
if (!isset($_SESSION['user'])) {
    header("Location: ../login.php");
    exit;
}

include __DIR__ . '/../conf/koneksi.php';

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    exit('<div class="alert alert-danger">ID daftar hadir tidak valid</div>');
}

$id = (int)$_GET['id'];

try {
    // Query untuk mendapatkan data daftar hadir
    $query = $koneksi->prepare("SELECT 
        dh.*
        FROM daftar_hadir dh
        WHERE dh.id = ?");
    
    $query->bind_param("i", $id);
    $query->execute();
    $result = $query->get_result();
    $data = $result->fetch_assoc();

    if (!$data) {
        throw new Exception("Data daftar hadir tidak ditemukan");
    }

    // Format data
    $tanggal_formatted = date('d-m-Y', strtotime($data['tanggal']));

} catch (Exception $e) {
    error_log("Error: " . $e->getMessage());
    exit('<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak Daftar Hadir - <?= htmlspecialchars($data['judul']) ?></title>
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
            padding-bottom: 10px;
            border-bottom: 3px double #000;
        }
        
        .header-title h3 {
            margin: 5px 0;
            font-size: 14pt;
            font-weight: bold;
            text-transform: uppercase;
        }
        
        .header-title h4 {
            margin: 5px 0;
            font-size: 12pt;
            font-weight: normal;
            color: #333;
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
            margin-bottom: 5px;
            text-align: left;
        }
        
        .acara-info {
            margin: 15px 0;
            padding: 10px;
            border: 1px solid #dee2e6;
            background-color: #f8f9fa;
            width: 100%;
        }
        
        .info-item {
            margin-bottom: 8px;
            display: block;
        }
        
        .info-label {
            font-weight: bold;
            display: inline-block;
            width: 180px;
            color: #2c3e50;
        }
        
        .info-value {
            display: inline-block;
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
        
        .peserta-table {
            margin-top: 10px;
            margin-bottom: 20px;
        }

        .peserta-table th {
            background-color: #f8f9fa;
            font-weight: bold;
            text-align: center;
            vertical-align: middle;
        }

        .peserta-table td {
            text-align: left;
            vertical-align: middle;
            height: 45px; /* Ditingkatkan dari 35px menjadi 50px */
            padding: 8px 4px; /* Menambahkan padding vertikal */
        }
        
        .col-no {
            width: 6%;
            text-align: center;
        }
        
        .col-nama {
            width: 34%;
        }
        
        .col-instansi {
            width: 25%;
        }
        
        .col-nomorhp {
            width: 20%;
        }
        
        .col-ttd {
            width: 15%;
            text-align: center;
        }
        
        /* HAPUS CLASS page-info karena sudah tidak digunakan */
        /*
        .page-info {
            position: absolute;
            bottom: 0.5cm;
            left: 1.5cm;
            right: 1.5cm;
            font-size: 8pt;
            color: #666;
            text-align: center;
            font-style: italic;
        }
        */
        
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
        
        @media print {
            .no-print {
                display: none;
            }
            .footer {
                position: fixed;
                bottom: 0;
            }
            /* HAPUS page-info dari media print */
            /*
            .page-info {
                position: fixed;
                bottom: 0.5cm;
                left: 1.5cm;
                right: 1.5cm;
            }
            */
        }
    </style>
</head>
<body>
    <!-- HALAMAN 1 - DAFTAR HADIR -->
    <div class="page">
        <div class="container">
            <div class="header">
                <?php include __DIR__ . '/../includes/header_cetak.php'; ?>
            </div>
            
            <div class="header-title">
                <h3>DAFTAR HADIR</h3>
                <h4><?= htmlspecialchars($data['judul']) ?></h4>
            </div>
            
            <!-- Informasi Acara - Diatur Vertikal di Kiri -->
            <div class="acara-info">
                <div class="info-item">
                    <span class="info-label">Tanggal:</span>
                    <span class="info-value"><?= $tanggal_formatted ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label">Instansi/Perusahaan:</span>
                    <span class="info-value"><?= htmlspecialchars($data['instansi']) ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label">Lokasi:</span>
                    <span class="info-value"><?= htmlspecialchars($data['lokasi']) ?></span>
                </div>
            </div>
            
            <!-- Daftar Peserta -->
            <div class="section-title">DAFTAR PESERTA</div>
            <table class="peserta-table">
                <thead>
                    <tr>
                        <th class="col-no">NO</th>
                        <th class="col-nama">NAMA</th>
                        <th class="col-instansi">INSTANSI</th>
                        <th class="col-nomorhp">NOMOR HP</th>
                        <th class="col-ttd">TANDA TANGAN</th>
                    </tr>
                </thead>
                <tbody>
                    <?php for ($i = 1; $i <= $data['jumlah_peserta']; $i++): ?>
                    <tr>
                        <td class="col-no"><?= $i ?></td>
                        <td class="col-nama"></td>
                        <td class="col-instansi"><?= htmlspecialchars($data['instansi']) ?></td>
                        <td class="col-nomorhp"></td>
                        <td class="col-ttd"></td>
                    </tr>
                    <?php endfor; ?>
                </tbody>
            </table>
            
            <!-- INFO HALAMAN DIHAPUS -->
            <!-- <div class="page-info">Halaman 1 dari 1</div> -->
        </div>

    <!-- Tombol Cetak (Hanya untuk Preview) -->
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
