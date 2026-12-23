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

// Function untuk mendapatkan path gambar - MENGIKUTI POLA YANG BERHASIL
function getImagePath($filename, $jenis_pemeriksaan) {
    if (empty($filename)) {
        return null;
    }
    
    // MENGIKUTI LOGIKA DARI detail_radiologi.php YANG BERHASIL
    $folder = 'radiologi'; // DEFAULT folder
    
    // Cek berdasarkan nama file
    if (strpos($filename, 'usg_') === 0) {
        $folder = 'usg';
    } elseif (strpos($filename, 'rad_') === 0) {
        $folder = 'radiologi'; // File rad_* tetap di folder radiologi
    }
    
    // Atau cek berdasarkan jenis pemeriksaan
    $jenis = strtolower($jenis_pemeriksaan);
    if (strpos($jenis, 'usg') !== false) {
        $folder = 'usg';
    } elseif (strpos($jenis, 'thorax') !== false || strpos($jenis, 'thoraks') !== false) {
        $folder = 'radiologi'; // Thorax tetap di folder radiologi
    }
    
    // GUNAKAN PATH RELATIF SEPERTI DI detail_radiologi.php
    $image_path = "../uploads/$folder/" . $filename;
    
    // Cek apakah file exists
    if (file_exists($image_path)) {
        return $image_path; // Kembalikan path relatif
    }
    
    // Jika tidak ditemukan, coba folder lainnya SEPERTI DI detail_radiologi.php
    $folders_to_try = ['radiologi', 'usg', 'thorax'];
    foreach ($folders_to_try as $try_folder) {
        if ($try_folder === $folder) continue;
        
        $try_path = "../uploads/$try_folder/" . $filename;
        if (file_exists($try_path)) {
            return $try_path;
        }
    }
    
    return null;
}

try {
    // Get all radiologi data based on registration ID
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
        FROM radiologi r 
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        JOIN registrasi_mcu rm ON r.registrasi_mcu_id = rm.id
        LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
        WHERE r.registrasi_mcu_id = ?
        ORDER BY r.tanggal_periksa, r.jenis_pemeriksaan");
    
    $query->bind_param("i", $registrasi_mcu_id);
    $query->execute();
    $result = $query->get_result();
    $all_data = [];
    
    while ($data = $result->fetch_assoc()) {
        $all_data[] = $data;
    }

    if (empty($all_data)) {
        throw new Exception("Data radiologi tidak ditemukan");
    }

    // Doctor information
    $nama_dokter = "dr. Rufik Tejo Pramono, Sp.RAD";
    $sip_dokter = "3316.58312/DS/02/449.1/034/VI/2024";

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
    <title>Cetak Hasil Radiologi</title>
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
        .page-break {
            page-break-after: always;
            height: 0;
            visibility: hidden;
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
        table.patient-info td {
            font-size: 11pt !important;
        }
        table thead th {
            font-size: 11pt !important;
        }
        table tbody td {
            font-size: 11pt !important;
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
        .radiologi-image-container {
            width: 100%;
            height: 21cm;
            display: flex;
            justify-content: center;
            align-items: center;
            margin: 10px auto;
            border: 1px solid #ddd;
            overflow: hidden;
            background-color: #f8f8f8;
        }
        .radiologi-image {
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
        .image-info {
            text-align: center;
            font-size: 10pt;
            color: #666;
            margin-top: 5px;
        }
        @media print {
            .no-print {
                display: none;
            }
            .footer {
                position: fixed;
                bottom: 0;
            }
            .page-break {
                display: block;
            }
        }
    </style>
</head>
<body>
    <?php foreach ($all_data as $index => $data): ?>
        <?php
        // Tentukan judul pemeriksaan secara dinamis
        $exam_type_title = "RADIOLOGI";
        if (stripos($data['jenis_pemeriksaan'], 'usg') !== false) {
            $exam_type_title = "USG";
        }

        $jenis_kelamin = ($data['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
        $umur = $data['umur'] . ' tahun';
        $perusahaan = !empty($data['perusahaan']) ? $data['perusahaan'] : '-';
        $nip_departemen = !empty($data['nip']) ? $data['nip'] : '-';
        $jenis_pekerjaan = !empty($data['pekerjaan']) ? $data['pekerjaan'] : '-';
        
        $qrData = "RADIOLOGI|ID:".$data['id']."|RM:" . $data['no_rkm_medis'] . "|TGL:" . date('Ymd', strtotime($data['tanggal_periksa']));
        $qrCodeUrl = generateQRCode($qrData);
        
        // Tentukan gambar yang akan ditampilkan - MENGIKUTI POLA YANG BERHASIL
        $is_usg = stripos($data['jenis_pemeriksaan'], 'usg') !== false;
        $images_to_display = [];
        
        if ($is_usg) {
            // Untuk USG: ambil hanya gambar pertama
            if (!empty($data['foto_hasil'])) {
                $images_to_display[] = $data['foto_hasil'];
            }
        } else {
            // Untuk non-USG: ambil semua gambar yang ada
            $all_images = array_filter([
                $data['foto_hasil'],
                $data['foto_hasil_2'] ?? null,
                $data['foto_hasil_3'] ?? null
            ]);
            $images_to_display = $all_images;
        }
        
        // Ambil gambar pertama untuk ditampilkan
        $display_image = !empty($images_to_display) ? $images_to_display[0] : null;
        $image_path = $display_image ? getImagePath($display_image, $data['jenis_pemeriksaan']) : null;
        ?>
        
        <!-- HALAMAN 1 - GAMBAR PEMERIKSAAN -->
        <div class="page">
            <div class="container">
                <div class="header">
                    <?php include __DIR__ . '/../includes/header_cetak.php'; ?>
                </div>
                
                <div class="header-title">
                    <!-- GUNAKAN JUDUL YANG DINAMIS -->
                    <h3>HASIL PEMERIKSAAN <?= htmlspecialchars($exam_type_title) ?></h3>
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
                        <td><?= htmlspecialchars($data['jenis_pemeriksaan']) ?></td>
                    </tr>
                </table>
                
                <?php if ($image_path): ?>
                <!-- GUNAKAN JUDUL YANG DINAMIS -->
                <div class="section-title">HASIL <?= htmlspecialchars($exam_type_title) ?></div>
                <div class="radiologi-image-container">
                    <!-- GUNAKAN PATH RELATIF LANGSUNG SEPERTI DI detail_radiologi.php -->
                    <img src="<?= $image_path ?>" class="radiologi-image" alt="Hasil Pemeriksaan">
                </div>
                <div class="image-info">
                    <?php if ($is_usg && count($images_to_display) > 1): ?>
                        * Untuk USG, ditampilkan 1 gambar representatif dari <?= count($images_to_display) ?> gambar yang tersedia
                    <?php elseif (count($images_to_display) > 1): ?>
                        * Ditampilkan gambar 1 dari <?= count($images_to_display) ?> gambar
                    <?php endif; ?>
                </div>
                <?php else: ?>
                <!-- GUNAKAN JUDUL YANG DINAMIS -->
                <div class="section-title">HASIL <?= htmlspecialchars($exam_type_title) ?></div>
                <div class="radiologi-image-container">
                    <div style="text-align: center; color: #666;">
                        <p>Tidak ada gambar hasil pemeriksaan</p>
                        <?php if ($display_image): ?>
                            <p><small>File: <?= htmlspecialchars($display_image) ?></small></p>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
            
            <div class="footer">
                <img src="../images/footer.png" alt="Footer">
            </div>
        </div>

        <!-- PAGE BREAK ANTAR HALAMAN -->
        <div class="page-break"></div>

        <!-- HALAMAN 2 - HASIL DAN INTERPRETASI -->
        <div class="page">
            <div class="container">
                <div class="header">
                    <?php include __DIR__ . '/../includes/header_cetak.php'; ?>
                </div>
                
                <div class="header-title">
                    <!-- GUNAKAN JUDUL YANG DINAMIS -->
                    <h3>HASIL PEMERIKSAAN <?= htmlspecialchars($exam_type_title) ?> (LANJUTAN)</h3>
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
                
                <!-- Tambahkan bagian JENIS PEMERIKSAAN yang jelas di halaman kedua -->
                <div class="section-title">JENIS PEMERIKSAAN</div>
                <table>
                    <tr>
                        <td width="20%"><strong>Jenis Pemeriksaan</strong></td>
                        <td><?= htmlspecialchars($data['jenis_pemeriksaan']) ?></td>
                    </tr>
                </table>
                
                <div class="section-title">HASIL PEMERIKSAAN</div>
                <table class="result-table">
                    <tr>
                        <td width="20%"><strong>Hasil Diagnosa</strong></td>
                        <td><?= nl2br(htmlspecialchars($data['hasil_diagnosa'])) ?></td>
                    </tr>
                    <tr>
                        <td><strong>Keterangan</strong></td>
                        <td><?= nl2br(htmlspecialchars($data['keterangan'])) ?></td>
                    </tr>
                </table>

                <div class="ttd-section">
                    <div class="ttd-container">
                        <p style="text-align: center;">Mengetahui</p>
                        <?php if (isset($qrCodeUrl)): ?>
                            <div class="qr-code-container">
                                <img src="<?= $qrCodeUrl ?>" alt="QR Code">
                            </div>
                        <?php else: ?>
                            <div style="width:100px;height:100px;background-color:#f8d7da;color:#721c24;margin:0 auto 10px;">
                                QR Code tidak tersedia
                            </div>
                        <?php endif; ?>
                        <div class="ttd-name"><?= $nama_dokter ?></div>
                        <div class="ttd-line"></div>
                        <div class="ttd-sip">SIP: <?= $sip_dokter ?></div>
                    </div>
                </div>
            </div>
            
            <div class="footer">
                <img src="../images/footer.png" alt="Footer">
            </div>
        </div>

        <!-- PAGE BREAK ANTAR PEMERIKSAAN (kecuali untuk pemeriksaan terakhir) -->
        <?php if ($index < count($all_data) - 1): ?>
        <div class="page-break"></div>
        <?php endif; ?>
        
    <?php endforeach; ?>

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
