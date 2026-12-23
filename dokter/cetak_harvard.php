<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
if (!isset($_SESSION['user'])) {
    header("Location: ../login.php");
    exit;
}

include __DIR__ . '/../conf/koneksi.php';

// Menggunakan registrasi_mcu_id bukan id
if (!isset($_GET['registrasi_mcu_id']) || !is_numeric($_GET['registrasi_mcu_id'])) {
    exit('<div class="alert alert-danger">ID registrasi tidak valid</div>');
}

 $registrasi_mcu_id = (int)$_GET['registrasi_mcu_id'];

// Fungsi untuk generate QR Code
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
    // Debug: Tampilkan ID registrasi yang digunakan
    error_log("Debug: Mencari data dengan registrasi_mcu_id = " . $registrasi_mcu_id);
    
    // Pertama, cek apakah registrasi ada
    $check_query = $koneksi->prepare("SELECT id, no_rkm_medis FROM registrasi_mcu WHERE id = ?");
    $check_query->bind_param("i", $registrasi_mcu_id);
    $check_query->execute();
    $check_result = $check_query->get_result();
    
    if ($check_result->num_rows === 0) {
        throw new Exception("Data registrasi dengan ID $registrasi_mcu_id tidak ditemukan");
    }
    
    $reg_data = $check_result->fetch_assoc();
    $no_rkm_medis = $reg_data['no_rkm_medis'];
    
    // Debug: Tampilkan no_rkm_medis yang ditemukan
    error_log("Debug: Ditemukan no_rkm_medis = " . $no_rkm_medis);
    
    // Kedua, ambil data lengkap
    $query = $koneksi->prepare("SELECT 
        h.*,
        p.nm_pasien,
        p.no_ktp,
        p.jk,
        p.tmp_lahir,
        p.tgl_lahir,
        TIMESTAMPDIFF(YEAR, p.tgl_lahir, CURDATE()) AS umur_hitung,
        p.pekerjaan,
        p.nip,
        p.perusahaan_pasien,
        r.tanggal as tanggal_registrasi,
        r.jenis_pembiayaan,
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan,
        r.kode_perusahaan
        FROM registrasi_mcu r 
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN harvard_step_test h ON r.no_rkm_medis = h.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE r.id = ?");
    
    $query->bind_param("i", $registrasi_mcu_id);
    $query->execute();
    $result = $query->get_result();
    $data = $result->fetch_assoc();

    if (!$data) {
        throw new Exception("Data lengkap tidak ditemukan untuk registrasi ID $registrasi_mcu_id");
    }
    
    // Debug: Tampilkan data yang ditemukan
    error_log("Debug: Data ditemukan: " . print_r($data, true));
    
    // Jika data Harvard Step Test tidak ada, gunakan nilai default
    if (empty($data['id'])) {
        throw new Exception("Data Harvard Step Test tidak ditemukan untuk registrasi ini");
    }

    // Variabel-variabel untuk ditampilkan dengan nilai default jika null
    $jenis_kelamin = ($data['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
    $umur = !empty($data['umur_hitung']) ? $data['umur_hitung'] : 0;
    $perusahaan = !empty($data['perusahaan']) ? $data['perusahaan'] : '-';
    $nip_departemen = !empty($data['nip']) ? $data['nip'] : '-';
    $jenis_pekerjaan = !empty($data['pekerjaan']) ? $data['pekerjaan'] : '-';
    $nadi_sesudah = !empty($data['nadi_sesudah']) ? $data['nadi_sesudah'] : 0;
    
    // --- PERBAIKAN UTAMA: Ambil data petugas/dokter dari tabel dokter berdasarkan nama ---
    $nama_petugas = 'Tidak Diketahui';
    $jabatan_petugas = 'Petugas';

    if (!empty($data['petugas'])) {
        // Cari di tabel dokter berdasarkan nama yang ada di kolom petugas
        $dokter_query = $koneksi->prepare("SELECT nik, nama, jabatan, sip FROM dokter WHERE nama = ?");
        $dokter_query->bind_param("s", $data['petugas']);
        $dokter_query->execute();
        $dokter_result = $dokter_query->get_result();
        
        if ($dokter_result->num_rows > 0) {
            $dokter_data = $dokter_result->fetch_assoc();
            $nama_petugas = $dokter_data['nama'];
            $jabatan_petugas = $dokter_data['jabatan'];
        } else {
            // Jika tidak ditemukan di tabel dokter, gunakan data dari kolom petugas
            $nama_petugas = $data['petugas'];
            // Coba tentukan jabatan berdasarkan nama
            if (strpos($nama_petugas, 'Dr.') !== false || strpos($nama_petugas, 'dr.') !== false) {
                if (strpos($nama_petugas, 'Sp.') !== false) {
                    $jabatan_petugas = 'Dokter Spesialis';
                } else {
                    $jabatan_petugas = 'Dokter Umum';
                }
            } else {
                $jabatan_petugas = 'Petugas MCU';
            }
        }
    }

    // Perbaikan: Cek apakah td_sebelum dan td_sesudah ada sebelum di-explode
    $td_sistolik_sebelum = $td_diastolik_sebelum = '0';
    $td_sistolik_sesudah = $td_diastolik_sesudah = '0';
    
    if (!empty($data['td_sebelum']) && strpos($data['td_sebelum'], '/') !== false) {
        list($td_sistolik_sebelum, $td_diastolik_sebelum) = explode('/', $data['td_sebelum']);
    }
    
    if (!empty($data['td_sesudah']) && strpos($data['td_sesudah'], '/') !== false) {
        list($td_sistolik_sesudah, $td_diastolik_sesudah) = explode('/', $data['td_sesudah']);
    }

    // Format waktu tempuh dengan nilai default
    $waktu_menit = 0;
    $waktu_detik = 0;
    
    if (!empty($data['waktu_tempuh_detik'])) {
        $waktu_menit = floor($data['waktu_tempuh_detik'] / 60);
        $waktu_detik = $data['waktu_tempuh_detik'] % 60;
    }

    // Format tanggal dengan nilai default
    $tanggal_registrasi = !empty($data['tanggal_registrasi']) ? date('d-m-Y', strtotime($data['tanggal_registrasi'])) : '-';
    $tanggal_periksa = !empty($data['tanggal_pemeriksaan']) ? date('d-m-Y', strtotime($data['tanggal_pemeriksaan'])) : '-';

    // --- LOGIKA UNTUK MELINGKARI NILAI BERDASARKAN NADI SESUDAH ---
    
    // Tentukan kelompok usia
    $kelompok_usia = '18-25';
    if ($umur >= 26 && $umur <= 35) $kelompok_usia = '26-35';
    else if ($umur >= 36 && $umur <= 45) $kelompok_usia = '36-45';
    else if ($umur >= 46 && $umur <= 55) $kelompok_usia = '46-55';
    else if ($umur >= 56 && $umur <= 65) $kelompok_usia = '56-65';
    else if ($umur > 65) $kelompok_usia = '>65';

    // Ambil kategori hasil dari database
    $kategori_hasil = $data['kategori_hasil'];

    // PERBAIKAN: QR Code untuk petugas dengan data yang benar dari database
    $qrData = "HARVARD_STEP_TEST|PETUGAS:" . $nama_petugas . "|JABATAN:" . $jabatan_petugas . "|TANGGAL:" . date('d-m-Y') . "|PASIEN:" . $data['nm_pasien'];
    $qrCodeUrl = generateQRCode($qrData);

} catch (Exception $e) {
    error_log("Error: " . $e->getMessage());
    $errorMessage = $e->getMessage();
    $qrError = "Gagal membuat QR Code: " . $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak Hasil Harvard Step Test</title>
    <style>
        /* RESET STYLE UNTUK CETAK - Mirip dengan SRQ-20 */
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
            -webkit-print-color-adjust: exact !important;
            color-adjust: exact !important;
            print-color-adjust: exact !important;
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
            
            /* Memastikan warna tetap tercetak */
            * {
                -webkit-print-color-adjust: exact !important;
                color-adjust: exact !important;
                print-color-adjust: exact !important;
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
        
        /* TABEL INFORMASI PASIEN DENGAN GARIS LENGKAP - Mirip dengan SRQ-20 */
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
        
        /* BAGIAN JUDUL - Mirip dengan SRQ-20 */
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
            -webkit-print-color-adjust: exact !important;
            color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        
        /* TABEL UTAMA DENGAN GARIS LENGKAP - Mirip dengan SRQ-20 */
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
            text-align: left;
        }
        
        /* HIGHLIGHT RESULT - Mirip dengan SRQ-20 */
        .highlight-result {
            background-color: #e8f4fd !important;
            border: 2px solid #007bff;
            border-radius: 6px;
            padding: 8px 12px;
            margin: 12px 0;
            font-size: 11pt;
            text-align: center;
            font-weight: bold;
            color: #0056b3;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            -webkit-print-color-adjust: exact !important;
            color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        
        /* TABEL KRITERIA - Mirip dengan SRQ-20 */
        .kriteria-table {
            font-size: 9pt;
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 8px;
            table-layout: fixed;
            border: 1px solid #dee2e6;
        }
        
        .kriteria-table th, .kriteria-table td {
            border: 1px solid #dee2e6;
            padding: 2px 4px;
            vertical-align: top;
            text-align: left;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        
        .kriteria-table th {
            background-color: #f8f9fa;
            font-weight: bold;
            color: #2c3e50;
            text-align: left;
        }
        
        /* Warna tabel kriteria sesuai contoh */
        .tabel-kriteria thead th {
            background: #e74c3c !important;
            color: #fff !important;
            text-align: left !important;
            -webkit-print-color-adjust: exact !important;
            color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        
        .tabel-kriteria thead tr:first-child th:first-child {
            vertical-align: middle !important;
            text-align: center !important;
        }
        
        .tabel-kriteria th[colspan] {
            background: #c0392b !important;
            color: #fff !important;
            text-align: left !important;
            -webkit-print-color-adjust: exact !important;
            color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        
        .tabel-kriteria .header-usia th {
            background: #c0392b !important;
            color: #fff !important;
            text-align: left !important;
            -webkit-print-color-adjust: exact !important;
            color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        
        .tabel-kriteria thead tr:first-child th[colspan],
        .tabel-kriteria .header-usia th {
            text-align: center !important;
        }
        
        .tabel-kriteria tr:nth-child(odd) td {
            background: #f9f9f9 !important;
            -webkit-print-color-adjust: exact !important;
            color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        
        .tabel-kriteria tr:nth-child(even) td {
            background: #ffffff !important;
            -webkit-print-color-adjust: exact !important;
            color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        
        .group-title {
            background: #f2f2f2 !important;
            font-weight: bold !important;
            text-align: left !important;
            -webkit-print-color-adjust: exact !important;
            color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        
        /* PERBAIKAN: Style untuk tanda khusus berdasarkan nadi sesudah - LINGKARAN MERAH OVAL */
        .tabel-kriteria td.circle-highlight {
            position: relative;
            font-weight: bold;
            -webkit-print-color-adjust: exact !important;
            color-adjust: exact !important;
            print-color-adjust: exact !important;
        }

        /* Style untuk tanda lingkaran merah yang memanjang */
        .tabel-kriteria td.circle-highlight::after {
            content: "";
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            width: 55px; /* Diperlebar */
            height: 35px; /* Tetap */
            border: 2px solid #dc3545;
            border-radius: 50% / 40%; /* Dibuat oval (memanjang) */
            background-color: transparent;
            z-index: 1;
        }
        
        /* PERBAIKAN: Aturan baru untuk membuat kolom nilai rata tengah */
        .tabel-kriteria td.nilai {
            text-align: center !important;
        }
        
        /* INFORMASI JENIS PEMERIKSAAN - TANPA BACKGROUND */
        .exam-info-simple {
            padding: 8px 10px;
            margin: 10px 0;
            font-size: 9.5pt;
            line-height: 1.3;
            text-align: left;
            font-weight: 500;
            color: #333;
            border-left: 3px solid #007bff;
        }
        
        /* TANDA TANGAN DAN QR CODE - PERBAIKAN UTAMA DISINI */
        .signature-section {
            margin-top: 20px;
            text-align: right; /* Rata kanan untuk seluruh section */
            page-break-inside: avoid;
            break-inside: avoid;
        }

        .signature-block {
            display: inline-block; /* Membuat blok hanya selebar isinya */
            text-align: center; /* Konten di dalamnya rata tengah */
            width: 30%; /* Lebar untuk menempatkan di kanan */
            page-break-inside: avoid !important; /* Mencegah pemisah halaman di dalam blok ini */
            break-inside: avoid !important;
            vertical-align: top;
        }
        
        .qr-code {
            width: 100px;
            height: 100px;
            margin: 10px auto; /* Jarak atas bawah */
            border: 1px solid #ddd;
            padding: 5px;
            background: white;
        }
        
        .mengetahui-text {
            margin-bottom: 5px; /* Kurangi jarak bawah */
            font-weight: 500;
            font-size: 10pt !important;
        }
        
        .doctor-name {
            margin-top: 10px; /* Jarak atas */
            font-weight: bold;
            font-size: 11pt !important;
            text-decoration: underline;
        }
        
        .doctor-jabatan {
            margin-top: 2px;
            font-size: 10pt !important;
            font-weight: normal;
        }
        
        /* KETERANGAN TANDA LINGKARAN */
        .keterangan-lingkaran {
            font-size: 9pt;
            color: #666;
            font-style: italic;
            margin: 5px 0 10px 0;
            text-align: left; /* Diubah dari center menjadi left */
            padding: 5px;
            background-color: #f8f9fa;
            border-radius: 4px;
        }
        
        /* FOOTER - Mirip dengan SRQ-20 */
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
        
        /* TOMBOL CETAK - Mirip dengan SRQ-20 */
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
            .content-table, .content-table th, .content-table td,
            .kriteria-table, .kriteria-table th, .kriteria-table td {
                border: 1px solid #dee2e6 !important;
            }
            
            /* PERBAIKAN: Pastikan circle highlight tercetak dengan baik */
            .tabel-kriteria td.circle-highlight {
                position: relative !important;
                font-weight: bold !important;
                -webkit-print-color-adjust: exact !important;
                color-adjust: exact !important;
                print-color-adjust: exact !important;
            }

            /* PERBAIKAN: Pastikan lingkaran oval tercetak dengan baik */
            .tabel-kriteria td.circle-highlight::after {
                content: "" !important;
                position: absolute !important;
                top: 50% !important;
                left: 50% !important;
                transform: translate(-50%, -50%) !important;
                width: 55px !important; /* Diperlebar */
                height: 35px !important; /* Tetap */
                border: 2px solid #dc3545 !important;
                border-radius: 50% / 40% !important; /* Dibuat oval */
                background-color: transparent !important;
                z-index: 1 !important;
            }

            /* PERBAIKAN: Pastikan signature section dan block tetap di halaman yang sama */
            .signature-section {
                page-break-inside: avoid !important;
                break-inside: avoid !important;
            }

            .signature-block {
                page-break-inside: avoid !important;
                break-inside: avoid !important;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <?php include __DIR__ . '/../includes/header_cetak.php'; ?>
        </div>

        <div class="header-title">
            <h3>HASIL PEMERIKSAAN HARVARD STEP TEST</h3>
            <h4>Medical Check Up</h4>
        </div>
        
        <?php if (isset($errorMessage)): ?>
        <div class="error-message">
            <?php echo htmlspecialchars($errorMessage); ?>
        </div>
        <?php else: ?>
        
        <!-- Data Pasien - Disesuaikan dengan SRQ-20 -->
        <table class="patient-info">
            <tr>
                <td>Nama</td>
                <td class="text-left"><?= ($data['jk'] == 'L' ? 'Tn. ' : 'Ny. ') . htmlspecialchars($data['nm_pasien']) ?></td>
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
                <td class="text-left"><?= htmlspecialchars($umur) . ' tahun' ?>/<?= htmlspecialchars($jenis_kelamin) ?></td>
                <td>Jenis Pekerjaan</td>
                <td class="text-left"><?= htmlspecialchars($jenis_pekerjaan) ?></td>
            </tr>
            <tr>
                <td>Tanggal MCU</td>
                <td class="text-left"><?= $tanggal_registrasi ?></td>
                <td>Tanggal Pemeriksaan</td>
                <td class="text-left"><?= $tanggal_periksa ?></td>
            </tr>
        </table>
        
        <!-- INFORMASI JENIS PEMERIKSAAN YANG SEDANG DICETAK -->
        <div class="exam-info-simple">
            Pemeriksaan: Harvard Step Test
        </div>
        
        <!-- Data Pengukuran -->
        <div class="section-title">DATA PENGUKURAN AWAL</div>
        <table class="content-table">
            <tr>
                <td width="30%"><strong>Ukuran Bangku</strong></td>
                <td width="20%"><?= htmlspecialchars($data['ukuran_bangku']) ?> cm</td>
                <td width="30%"><strong>Heart Rate Awal</strong></td>
                <td width="20%"><?= htmlspecialchars($data['nadi_sebelum']) ?> /menit</td>
            </tr>
        </table>
        
        <!-- Data Tekanan Darah -->
        <div class="section-title">PEMERIKSAAN DENYUT & TEKANAN DARAH</div>
        <table class="content-table">
            <tr>
                <td width="50%"><strong>Sebelum Beraktifitas</strong></td>
                <td width="50%">TD = <?= htmlspecialchars($td_sistolik_sebelum) ?> / <?= htmlspecialchars($td_diastolik_sebelum) ?> mmHg , Nadi = <?= htmlspecialchars($data['nadi_sebelum']) ?> x/menit</td>
            </tr>
            <tr>
                <td width="50%"><strong>Sesudah Beraktifitas</strong></td>
                <td width="50%">TD = <?= htmlspecialchars($td_sistolik_sesudah) ?> / <?= htmlspecialchars($td_diastolik_sesudah) ?> mmHg , Nadi = <?= htmlspecialchars($data['nadi_sesudah']) ?> x/menit</td>
            </tr>
        </table>
        
        <!-- Waktu Tempuh -->
        <div class="section-title">WAKTU TEMPUH</div>
        <table class="content-table">
            <tr>
                <td width="30%"><strong>Waktu Tempuh</strong></td>
                <td><?= htmlspecialchars($waktu_menit) ?> menit <?= htmlspecialchars($waktu_detik) ?> detik</td>
            </tr>
        </table>
        
        <!-- Kriteria Denyut Nadi Sesudah dengan logika melingkari -->
        <div class="section-title">KRITERIA DENYUT NADI SESUDAH TES (x/menit)</div>
        <table class="tabel-kriteria kriteria-table">
            <thead>
                <tr>
                    <th rowspan="2" width="15%">KRITERIA</th>
                    <th colspan="6" width="60%">USIA (Tahun)</th>
                </tr>
                <tr class="header-usia">
                    <th width="10%">18-25</th>
                    <th width="10%">26-35</th>
                    <th width="10%">36-45</th>
                    <th width="10%">46-55</th>
                    <th width="10%">56-65</th>
                    <th width="10%">&gt; 65</th>
                </tr>
            </thead>

            <tbody>
                <!-- LAKI-LAKI -->
                <tr><td colspan="7" class="group-title">LAKI-LAKI</td></tr>
                <?php
                // Daftar kategori untuk laki-laki dengan range nadi sesudah
                $kategori_laki = ['Sangat Baik', 'Baik', 'Cukup', 'Kurang', 'Sangat Kurang'];
                
                // Data kriteria nadi sesudah untuk laki-laki berdasarkan usia
                $usia_laki = [
                    '18-25' => ['≤ 78', '79-88', '89-114', '115-126', '≥ 127'],
                    '26-35' => ['≤ 79', '80-88', '89-116', '117-126', '≥ 127'],
                    '36-45' => ['≤ 81', '82-94', '95-118', '119-126', '≥ 127'],
                    '46-55' => ['≤ 84', '85-96', '97-121', '122-130', '≥ 131'],
                    '56-65' => ['≤ 86', '87-96', '97-121', '122-128', '≥ 129'],
                    '>65'   => ['≤ 89', '90-96', '97-126', '127-128', '≥ 129']
                ];
                
                // LOGIKA UTAMA: Tentukan sel mana yang harus di-highlight berdasarkan nadi sesudah
                foreach ($kategori_laki as $index => $kategori) {
                    echo '<tr>';
                    echo '<td>' . $kategori . '</td>';
                    
                    foreach (['18-25', '26-35', '36-45', '46-55', '56-65', '>65'] as $usia_key) {
                        $is_highlight = false;
                        
                        // Jika jenis kelamin laki-laki dan kelompok usia sesuai
                        if ($jenis_kelamin == 'Laki-laki' && $kelompok_usia == $usia_key) {
                            // Ambil range nilai dari string (contoh: "79-88")
                            $range_nilai = $usia_laki[$usia_key][$index];
                            
                            // Parse range nilai
                            if (strpos($range_nilai, '≤') !== false) {
                                // Format: ≤ 78
                                $max_val = intval(trim(str_replace('≤', '', $range_nilai)));
                                $is_highlight = ($nadi_sesudah <= $max_val);
                            } else if (strpos($range_nilai, '≥') !== false) {
                                // Format: ≥ 127
                                $min_val = intval(trim(str_replace('≥', '', $range_nilai)));
                                $is_highlight = ($nadi_sesudah >= $min_val);
                            } else if (strpos($range_nilai, '-') !== false) {
                                // Format: 79-88
                                list($min_val, $max_val) = explode('-', $range_nilai);
                                $is_highlight = ($nadi_sesudah >= intval($min_val) && $nadi_sesudah <= intval($max_val));
                            }
                        }
                        
                        // PERBAIKAN: Gunakan circle-highlight bukan highlight-cell
                        $highlight_class = $is_highlight ? 'circle-highlight' : '';
                        echo '<td class="nilai ' . $highlight_class . '">' . $usia_laki[$usia_key][$index] . '</td>';
                    }
                    
                    echo '</tr>';
                }
                ?>

                <!-- PEREMPUAN -->
                <tr><td colspan="7" class="group-title">PEREMPUAN</td></tr>
                <?php
                // Daftar kategori untuk perempuan dengan range nadi sesudah
                $kategori_perempuan = ['Sangat Baik', 'Baik', 'Cukup', 'Kurang', 'Sangat Kurang'];
                
                // Data kriteria nadi sesudah untuk perempuan berdasarkan usia
                $usia_perempuan = [
                    '18-25' => ['≤ 83', '84-97', '98-124', '125-137', '≥ 138'],
                    '26-35' => ['≤ 86', '87-101', '102-127', '128-135', '≥ 136'],
                    '36-45' => ['≤ 87', '88-104', '105-127', '128-135', '≥ 136'],
                    '46-55' => ['≤ 93', '94-106', '107-126', '127-138', '≥ 139'],
                    '56-65' => ['≤ 96', '97-103', '104-127', '128-138', '≥ 139'],
                    '>65'   => ['≤ 99', '100-103', '104-132', '133-138', '≥ 139']
                ];
                
                // LOGIKA UTAMA: Tentukan sel mana yang harus di-highlight berdasarkan nadi sesudah
                foreach ($kategori_perempuan as $index => $kategori) {
                    echo '<tr>';
                    echo '<td>' . $kategori . '</td>';
                    
                    foreach (['18-25', '26-35', '36-45', '46-55', '56-65', '>65'] as $usia_key) {
                        $is_highlight = false;
                        
                        // Jika jenis kelamin perempuan dan kelompok usia sesuai
                        if ($jenis_kelamin == 'Perempuan' && $kelompok_usia == $usia_key) {
                            // Ambil range nilai dari string (contoh: "84-97")
                            $range_nilai = $usia_perempuan[$usia_key][$index];
                            
                            // Parse range nilai
                            if (strpos($range_nilai, '≤') !== false) {
                                // Format: ≤ 83
                                $max_val = intval(trim(str_replace('≤', '', $range_nilai)));
                                $is_highlight = ($nadi_sesudah <= $max_val);
                            } else if (strpos($range_nilai, '≥') !== false) {
                                // Format: ≥ 138
                                $min_val = intval(trim(str_replace('≥', '', $range_nilai)));
                                $is_highlight = ($nadi_sesudah >= $min_val);
                            } else if (strpos($range_nilai, '-') !== false) {
                                // Format: 84-97
                                list($min_val, $max_val) = explode('-', $range_nilai);
                                $is_highlight = ($nadi_sesudah >= intval($min_val) && $nadi_sesudah <= intval($max_val));
                            }
                        }
                        
                        // PERBAIKAN: Gunakan circle-highlight bukan highlight-cell
                        $highlight_class = $is_highlight ? 'circle-highlight' : '';
                        echo '<td class="nilai ' . $highlight_class . '">' . $usia_perempuan[$usia_key][$index] . '</td>';
                    }
                    
                    echo '</tr>';
                }
                ?>
            </tbody>
        </table>

        <!-- KETERANGAN TANDA LINGKARAN -->
        <div class="keterangan-lingkaran">
            <span style="color: red;">*</span> Nilai yang dilingkari merah menunjukkan kategori kebugaran sesuai dengan denyut nadi pasien setelah aktivitas.
        </div>

        <!-- Pindahkan bagian Hasil Test ke sini (setelah keterangan tanda lingkaran) -->
        <div class="section-title">HASIL TEST</div>
        <div class="highlight-result">
            <strong>Harvard Index: <?= number_format($data['harvard_index'], 2) ?> | Kategori Kebugaran: <?= htmlspecialchars($kategori_hasil) ?></strong>
        </div>

        <!-- Tanda Tangan Petugas dengan QR Code - PERBAIKAN STRUKTUR -->
        <div class="signature-section">
            <div class="signature-block">
                <p class="mengetahui-text">Mengetahui,</p>
                <div class="qr-code">
                    <?php if (isset($qrCodeUrl)): ?>
                        <img src="<?= $qrCodeUrl ?>" alt="QR Code Tanda Tangan" style="width: 100%; height: auto;">
                    <?php else: ?>
                        <div style="width: 100px; height: 100px; background: #f0f0f0; display: flex; align-items: center; justify-content: center; font-size: 8pt; text-align: center;">
                            QR Code<br>Tidak Tersedia
                        </div>
                    <?php endif; ?>
                </div>
                <p class="doctor-name"><?= htmlspecialchars($nama_petugas) ?></p>
                <p class="doctor-jabatan"><?= htmlspecialchars($jabatan_petugas) ?></p>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Footer untuk semua halaman - Mirip dengan SRQ-20 -->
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
