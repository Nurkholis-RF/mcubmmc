<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

// Check if user is logged in
if (!isset($_SESSION['user'])) {
    header('HTTP/1.1 403 Forbidden');
    exit('<div class="alert alert-danger">Anda harus login terlebih dahulu.</div>');
}

include '../conf/koneksi.php';

// Verify database connection
if ($koneksi->connect_error) {
    die("Connection failed: " . $koneksi->connect_error);
}

// Validate and sanitize input
$registrasi_id = isset($_GET['registrasi_mcu_id']) ? trim($_GET['registrasi_mcu_id']) : null;

if (empty($registrasi_id)) {
    header('HTTP/1.1 400 Bad Request');
    exit('<div class="alert alert-danger">Parameter registrasi_mcu_id diperlukan. Silakan pilih registrasi yang valid.</div>');
}

if (!is_numeric($registrasi_id)) {
    header('HTTP/1.1 400 Bad Request');
    exit('<div class="alert alert-danger">ID registrasi harus berupa angka.</div>');
}

$registrasi_id = (int)$registrasi_id;

// Verify registration exists
$check_query = "SELECT COUNT(*) as count FROM registrasi_mcu WHERE id = ? AND jenis_pembiayaan = 'Mandiri'";
$check_stmt = $koneksi->prepare($check_query);

if (!$check_stmt) {
    header('HTTP/1.1 500 Internal Server Error');
    exit('<div class="alert alert-danger">Gagal mempersiapkan query: ' . htmlspecialchars($koneksi->error) . '</div>');
}

$check_stmt->bind_param("i", $registrasi_id);
$check_stmt->execute();
$check_result = $check_stmt->get_result()->fetch_assoc();

if ($check_result['count'] == 0) {
    header('HTTP/1.1 404 Not Found');
    exit('<div class="alert alert-danger">Registrasi dengan ID ' . htmlspecialchars($registrasi_id) . ' tidak ditemukan atau bukan tagihan mandiri.</div>');
}

// Get registration data with more detailed information
$query = "SELECT rm.*, ps.nm_pasien, ps.no_ktp, ps.alamat, ps.no_tlp, ps.jk, ps.tmp_lahir, ps.tgl_lahir,
                 tm.id as tagihan_id, tm.status as tagihan_status
          FROM registrasi_mcu rm
          JOIN pasien ps ON rm.no_rkm_medis = ps.no_rkm_medis
          LEFT JOIN tagihan_mandiri tm ON rm.no_rkm_medis = tm.no_rm AND DATE_FORMAT(rm.tanggal,'%Y-%m') = tm.periode_bulan
          WHERE rm.id = ? AND rm.jenis_pembiayaan = 'Mandiri'";

$stmt = $koneksi->prepare($query);
if (!$stmt) {
    header('HTTP/1.1 500 Internal Server Error');
    exit('<div class="alert alert-danger">Gagal mempersiapkan query: ' . htmlspecialchars($koneksi->error) . '</div>');
}

$stmt->bind_param("i", $registrasi_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    header('HTTP/1.1 404 Not Found');
    exit('<div class="alert alert-danger">Data registrasi tidak ditemukan.</div>');
}

$registrasi = $result->fetch_assoc();

// Calculate total
$total_harga = $registrasi['total_harga'];

// Create or update tagihan_mandiri if needed
$periode = date('Y-m', strtotime($registrasi['tanggal']));
if (empty($registrasi['tagihan_id'])) {
    // Create new tagihan_mandiri record
    $insert_stmt = $koneksi->prepare("INSERT INTO tagihan_mandiri (nama_pasien, no_rm, periode_bulan, total, status) VALUES (?, ?, ?, ?, 'Lunas')");
    if ($insert_stmt) {
        $insert_stmt->bind_param("sssi", $registrasi['nm_pasien'], $registrasi['no_rkm_medis'], $periode, $total_harga);
        $insert_stmt->execute();
        $tagihan_id = $koneksi->insert_id;
    } else {
        $tagihan_id = $registrasi_id; // Fallback to use registration ID
    }
} else {
    $tagihan_id = $registrasi['tagihan_id'];
    // Update status to Lunas if not already
    if ($registrasi['tagihan_status'] !== 'Lunas') {
        $update_stmt = $koneksi->prepare("UPDATE tagihan_mandiri SET status='Lunas' WHERE id = ?");
        if ($update_stmt) {
            $update_stmt->bind_param("i", $tagihan_id);
            $update_stmt->execute();
        }
    }
}

// Update registrasi status to Lunas
$update_reg_stmt = $koneksi->prepare("UPDATE registrasi_mcu SET status='Lunas' WHERE id = ?");
if ($update_reg_stmt) {
    $update_reg_stmt->bind_param("i", $registrasi_id);
    $update_reg_stmt->execute();
}

function terbilang($angka) {
    $angka = abs($angka);
    $baca = array("", "satu", "dua", "tiga", "empat", "lima", "enam", "tujuh", "delapan", "sembilan", "sepuluh", "sebelas");
    
    if ($angka < 12) {
        return $baca[$angka];
    } elseif ($angka < 20) {
        return $baca[$angka-10] . " belas";
    } elseif ($angka < 100) {
        $hasil = $baca[floor($angka/10)] . " puluh";
        if ($angka%10 != 0) {
            $hasil .= " " . $baca[$angka%10];
        }
        return $hasil;
    } elseif ($angka < 200) {
        return "seratus " . terbilang($angka-100);
    } elseif ($angka < 1000) {
        $hasil = $baca[floor($angka/100)] . " ratus";
        if ($angka%100 != 0) {
            $hasil .= " " . terbilang($angka%100);
        }
        return $hasil;
    } elseif ($angka < 2000) {
        return "seribu " . terbilang($angka-1000);
    } elseif ($angka < 1000000) {
        $hasil = terbilang(floor($angka/1000)) . " ribu";
        if ($angka%1000 != 0) {
            $hasil .= " " . terbilang($angka%1000);
        }
        return $hasil;
    } elseif ($angka < 1000000000) {
        $hasil = terbilang(floor($angka/1000000)) . " juta";
        if ($angka%1000000 != 0) {
            $hasil .= " " . terbilang($angka%1000000);
        }
        return $hasil;
    } elseif ($angka < 1000000000000) {
        $hasil = terbilang(floor($angka/1000000000)) . " milyar";
        if ($angka%1000000000 != 0) {
            $hasil .= " " . terbilang($angka%1000000000);
        }
        return $hasil;
    }

    return "Angka terlalu besar";
}

function terbilangRupiah($angka) {
    if ($angka == 0) return "nol rupiah";
    return trim(terbilang($angka)) . " rupiah";
}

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

// Format tanggal
$tanggal_kwitansi = date('d F Y');
$tanggal_pemeriksaan = date('d F Y', strtotime($registrasi['tanggal']));
$nomor_kwitansi = "KW/".date('m/Y')."/".str_pad($tagihan_id, 4, '0', STR_PAD_LEFT);

// Generate QR Code with payment information
$petugas = "Sabina Audia Putri P.";
$qrData = "KWITANSI|NO:".$nomor_kwitansi."|PASIEN:".$registrasi['nm_pasien']."|PETUGAS:".$petugas."|TANGGAL:".$tanggal_kwitansi."|TOTAL:".$total_harga;
$qrCodeUrl = generateQRCode($qrData);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>KWITANSI - <?= htmlspecialchars($registrasi['nm_pasien']) ?></title>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600;700&family=Open+Sans:wght@300;400;500;600;700&display=swap');
        
        @page {
            size: A4 landscape;
            margin: 5mm;
        }
        
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }
        
        body { 
            font-family: 'Open Sans', sans-serif;
            color: #333;
            font-size: 10pt;
            line-height: 1.3;
            background: #f5f5f5;
            margin: 0;
            padding: 0;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        
        .container { 
            width: 148mm;
            height: 210mm;
            margin: 0 auto;
            padding: 0;
            background: white;
            position: relative;
            display: flex;
            flex-direction: column;
            box-shadow: 0 0 10px rgba(0,0,0,0.1);
        }
        
        .receipt-header {
            text-align: center;
            margin-bottom: 3mm;
            padding-bottom: 2mm;
            border-bottom: 2px solid #0a4d8c;
        }
        
        .company-info {
            margin-bottom: 1mm;
        }
        
        .company-name {
            font-family: 'Montserrat', sans-serif;
            font-weight: 700;
            font-size: 11pt;
            color: #0a4d8c;
            margin-bottom: 1mm;
        }
        
        .company-address {
            font-size: 7pt;
            color: #555;
        }
        
        .receipt-title {
            font-family: 'Montserrat', sans-serif;
            font-size: 16pt;
            font-weight: 700;
            color: #0a4d8c;
            margin: 1mm 0;
            text-transform: uppercase;
        }
        
        .receipt-number {
            font-family: 'Montserrat', sans-serif;
            font-size: 8pt;
            font-weight: 600;
            color: #555;
        }
        
        .receipt-content {
            flex: 1;
            padding: 0 3mm;
            display: flex;
            flex-direction: column;
        }
        
        .receipt-section {
            margin-bottom: 3mm;
        }
        
        .section-title {
            font-family: 'Montserrat', sans-serif;
            font-size: 10pt;
            font-weight: 600;
            margin-bottom: 1mm;
            color: #0a4d8c;
        }
        
        .receipt-info {
            display: flex;
            margin-bottom: 1mm;
        }
        
        .info-label {
            width: 35%;
            font-weight: 600;
        }
        
        .info-value {
            width: 65%;
        }
        
        .amount-section {
            text-align: center;
            margin: 3mm 0;
            padding: 2mm;
            border: 2px solid #0a4d8c;
            border-radius: 2mm;
        }
        
        .amount-label {
            font-family: 'Montserrat', sans-serif;
            font-size: 10pt;
            font-weight: 600;
            margin-bottom: 1mm;
        }
        
        .amount-number {
            font-family: 'Montserrat', sans-serif;
            font-size: 14pt;
            font-weight: 700;
            color: #0a4d8c;
        }
        
        .amount-words {
            font-style: italic;
            margin-top: 1mm;
            font-size: 8pt;
        }
        
        .receipt-footer {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            padding: 5mm 3mm;
            margin-top: auto;
        }
        
        .signature-box {
            text-align: center;
            flex: 1;
        }
        
        .signature-title {
            font-size: 9pt;
            margin-bottom: 5mm;
        }
        
        .signature-line {
            border-top: 1px solid #333;
            margin: 0 auto;
            width: 80%;
        }
        
        .signature-name {
            font-family: 'Montserrat', sans-serif;
            font-weight: 600;
            margin-top: 1mm;
            font-size: 9pt;
        }
        
        .qr-container {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 2mm;
            background: white;
            border: 1px solid #ddd;
            border-radius: 2mm;
            margin-bottom: 2mm;
        }
        
        .qr-image {
            width: 60px;
            height: 60px;
        }
        
        .qr-label {
            font-size: 7pt;
            color: #666;
            margin-top: 1mm;
        }
        
        .date-info {
            font-size: 8pt;
            margin-bottom: 2mm;
            text-align: center;
        }
        
        .paid-stamp {
            position: absolute;
            right: 15mm;
            top: 20mm;
            color: #28a745;
            font-family: 'Montserrat', sans-serif;
            font-size: 18pt;
            font-weight: 700;
            opacity: 0.8;
            transform: rotate(15deg);
            border: 2px solid #28a745;
            padding: 2mm 5mm;
            border-radius: 2mm;
            text-transform: uppercase;
            letter-spacing: 1mm;
            z-index: 10;
        }
        
        .no-print { 
            position: fixed;
            bottom: 20px;
            right: 20px;
            z-index: 1000;
        }
        
        .print-button {
            background: #0a4d8c;
            color: white;
            border: none;
            padding: 8px 16px;
            border-radius: 5px;
            cursor: pointer;
            font-weight: 500;
            font-size: 10pt;
            transition: all 0.3s ease;
            box-shadow: 0 2px 5px rgba(0,0,0,0.2);
        }
        
        .print-button:hover {
            background: #094078;
        }
        
        @media print {
            body {
                background: white;
                margin: 0;
                padding: 0;
            }
            
            .no-print {
                display: none !important;
            }
            
            .container {
                box-shadow: none;
                margin: 0;
                width: 100%;
                height: 100%;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="receipt-header">
            <div class="company-info">
                <div class="company-name">BHINA MIGAS MEDICAL CENTER</div>
                <div class="company-address">Jl. Diponegoro No.9 Cepu, Blora, Jawa Tengah</div>
            </div>
            <div class="receipt-title">Kwitansi</div>
            <div class="receipt-number">No. <?= $nomor_kwitansi ?></div>
        </div>
        
        <div class="receipt-content">
            <div class="receipt-section">
                <div class="section-title">Telah Terima Dari:</div>
                <div class="receipt-info">
                    <div class="info-label">Nama</div>
                    <div class="info-value"><?= htmlspecialchars($registrasi['nm_pasien']) ?></div>
                </div>
                <div class="receipt-info">
                    <div class="info-label">Alamat</div>
                    <div class="info-value"><?= htmlspecialchars($registrasi['alamat']) ?></div>
                </div>
                <div class="receipt-info">
                    <div class="info-label">No. RM</div>
                    <div class="info-value"><?= htmlspecialchars($registrasi['no_rkm_medis']) ?></div>
                </div>
            </div>
            
            <div class="receipt-section">
                <div class="section-title">Untuk Pembayaran Medical Checkup:</div>
                <div class="receipt-info">
                    <div class="info-label">No. Rekam Medik</div>
                    <div class="info-value"><?= htmlspecialchars($registrasi['no_rkm_medis']) ?></div>
                </div>
                <div class="receipt-info">
                    <div class="info-label">Nama Pasien</div>
                    <div class="info-value"><?= htmlspecialchars($registrasi['nm_pasien']) ?></div>
                </div>
                <div class="receipt-info">
                    <div class="info-label">Tanggal Pemeriksaan</div>
                    <div class="info-value"><?= $tanggal_pemeriksaan ?></div>
                </div>
                <div class="receipt-info">
                    <div class="info-label">No. Registrasi</div>
                    <div class="info-value"><?= htmlspecialchars($registrasi['id']) ?></div>
                </div>
            </div>
            
            <div class="amount-section">
                <div class="amount-label">Uang Sejumlah</div>
                <div class="amount-number">Rp <?= number_format($total_harga, 0, ',', '.') ?></div>
                <div class="amount-words"><?= ucfirst(terbilangRupiah($total_harga)) ?></div>
            </div>
        </div>
        
        <div class="receipt-footer">
            <div class="signature-box">
                <div class="signature-title">Kasir</div>
                <div class="signature-line"></div>
                <div class="signature-name"><?= htmlspecialchars($petugas) ?></div>
            </div>
            <div class="signature-box">
                <div class="date-info">
                    Cepu, <?= $tanggal_kwitansi ?>
                </div>
                <div class="qr-container">
                    <img src="<?= $qrCodeUrl ?>" alt="QR Code" class="qr-image">
                    <div class="qr-label">Tanda Tangan Digital</div>
                </div>
                <div class="signature-name"><?= htmlspecialchars($petugas) ?></div>
            </div>
        </div>
        
        <div class="paid-stamp">LUNAS</div>
    </div>

    <div class="no-print">
        <button onclick="window.print()" class="print-button">Cetak Kwitansi</button>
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
