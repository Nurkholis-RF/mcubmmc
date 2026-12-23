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
 $registrasi_mcu_id = isset($_GET['registrasi_mcu_id']) ? trim($_GET['registrasi_mcu_id']) : null;

if (empty($registrasi_mcu_id)) {
    header('HTTP/1.1 400 Bad Request');
    exit('<div class="alert alert-danger">Parameter registrasi_mcu_id diperlukan. Silakan pilih registrasi yang valid.</div>');
}

if (!is_numeric($registrasi_mcu_id)) {
    header('HTTP/1.1 400 Bad Request');
    exit('<div class="alert alert-danger">ID registrasi harus berupa angka.</div>');
}

 $registrasi_mcu_id = (int)$registrasi_mcu_id;

// Verify registration exists
 $check_query = "SELECT COUNT(*) as count FROM registrasi_mcu WHERE id = ?";
 $check_stmt = $koneksi->prepare($check_query);

if (!$check_stmt) {
    header('HTTP/1.1 500 Internal Server Error');
    exit('<div class="alert alert-danger">Gagal mempersiapkan query: ' . htmlspecialchars($koneksi->error) . '</div>');
}

 $check_stmt->bind_param("i", $registrasi_mcu_id);
 $check_stmt->execute();
 $check_result = $check_stmt->get_result()->fetch_assoc();

if ($check_result['count'] == 0) {
    header('HTTP/1.1 404 Not Found');
    exit('<div class="alert alert-danger">Registrasi dengan ID ' . htmlspecialchars($registrasi_mcu_id) . ' tidak ditemukan.</div>');
}

// Get registration data
 $query = "SELECT r.*, p.nm_pasien, p.jk, p.tmp_lahir, p.tgl_lahir, p.alamat, p.no_ktp
          FROM registrasi_mcu r 
          JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
          WHERE r.id = ?";

 $stmt = $koneksi->prepare($query);
if (!$stmt) {
    header('HTTP/1.1 500 Internal Server Error');
    exit('<div class="alert alert-danger">Gagal mempersiapkan query: ' . htmlspecialchars($koneksi->error) . '</div>');
}

 $stmt->bind_param("i", $registrasi_mcu_id);
 $stmt->execute();
 $result = $stmt->get_result();

if ($result->num_rows === 0) {
    header('HTTP/1.1 404 Not Found');
    exit('<div class="alert alert-danger">Data registrasi tidak ditemukan.</div>');
}

 $data = $result->fetch_assoc();

// Get package data if exists
 $paket_nama = "";
 $paket_harga = 0;
if ($data['paket_id']) {
    $query_paket = "SELECT nama_paket, harga FROM paket WHERE id = ? AND status = 'Aktif'";
    $stmt_paket = $koneksi->prepare($query_paket);
    if ($stmt_paket) {
        $stmt_paket->bind_param("i", $data['paket_id']);
        if ($stmt_paket->execute()) {
            $result_paket = $stmt_paket->get_result();
            $paket_data = $result_paket->fetch_assoc();
            
            if ($paket_data) {
                $paket_nama = $paket_data['nama_paket'];
                $paket_harga = $paket_data['harga'];
            }
        }
    }
}

// Get individual treatment data if exists
 $tindakan_list = array();
 $total_tindakan_individu = 0;

if (!empty($data['tindakan_ids'])) {
    // Handle different formats of tindakan_ids
    $tindakan_ids_str = $data['tindakan_ids'];
    
    // Try to handle JSON format first
    $tindakan_ids = json_decode($tindakan_ids_str);
    if (json_last_error() !== JSON_ERROR_NONE) {
        // If not JSON, try comma-separated format
        $tindakan_ids = explode(',', $tindakan_ids_str);
    }
    
    // Filter only numeric values
    $tindakan_ids = array_filter($tindakan_ids, function($id) {
        return is_numeric(trim($id));
    });
    
    if (!empty($tindakan_ids)) {
        $placeholders = str_repeat('?,', count($tindakan_ids) - 1) . '?';
        $query_tindakan = "SELECT nama_tindakan, harga FROM tindakan WHERE id IN ($placeholders) AND status = 'Aktif'";
        $stmt_tindakan = $koneksi->prepare($query_tindakan);
        
        if ($stmt_tindakan) {
            // Bind parameters
            $types = str_repeat('i', count($tindakan_ids));
            $stmt_tindakan->bind_param($types, ...$tindakan_ids);
            
            if ($stmt_tindakan->execute()) {
                $result_tindakan = $stmt_tindakan->get_result();
                
                while ($tindakan = $result_tindakan->fetch_assoc()) {
                    $tindakan_list[] = $tindakan;
                    $total_tindakan_individu += $tindakan['harga'];
                }
            }
        }
    }
}

// Format Rupiah
function formatRupiah($angka) {
    return number_format($angka ?: 0, 0, ',', '.');
}

 $total_rupiah = formatRupiah($data['total_harga']);
 $paket_harga_rupiah = formatRupiah($paket_harga);
 $total_tindakan_individu_rupiah = formatRupiah($total_tindakan_individu);

// Function to convert numbers to words
function terbilang($angka) {
    $angka = abs($angka ?: 0);
    $baca = ["", "satu", "dua", "tiga", "empat", "lima", "enam", "tujuh", "delapan", "sembilan", "sepuluh", "sebelas"];
    $hasil = "";
    
    if ($angka < 12) {
        $hasil = " " . $baca[$angka];
    } elseif ($angka < 20) {
        $hasil = terbilang($angka - 10) . " belas";
    } elseif ($angka < 100) {
        $hasil = terbilang(intval($angka / 10)) . " puluh" . terbilang($angka % 10);
    } elseif ($angka < 200) {
        $hasil = " seratus" . terbilang($angka - 100);
    } elseif ($angka < 1000) {
        $hasil = terbilang(intval($angka / 100)) . " ratus" . terbilang($angka % 100);
    } elseif ($angka < 2000) {
        $hasil = " seribu" . terbilang($angka - 1000);
    } elseif ($angka < 1000000) {
        $hasil = terbilang(intval($angka / 1000)) . " ribu" . terbilang($angka % 1000);
    } elseif ($angka < 1000000000) {
        $hasil = terbilang(intval($angka / 1000000)) . " juta" . terbilang($angka % 1000000);
    }
    
    return trim($hasil);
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

 $petugas = "Sabina Audia Putri P.";
 $qrData = "INVOICE|NO:INV/".date('m/Y')."/".str_pad($registrasi_mcu_id, 4, '0', STR_PAD_LEFT)."|PASIEN:".$data['nm_pasien']."|TOTAL:".$data['total_harga']."|PETUGAS:".$petugas;
 $qrCodeUrl = generateQRCode($qrData);

// Create detail items
 $detail_items = "";

// Add package if exists
if (!empty($paket_nama)) {
    $detail_items .= '
    <tr>
        <td>Paket MCU</td>
        <td>' . htmlspecialchars($paket_nama) . '</td>
        <td class="text-right">Rp ' . $paket_harga_rupiah . '</td>
    </tr>';
}

// Add individual treatments if exists
foreach ($tindakan_list as $tindakan) {
    $detail_items .= '
    <tr>
        <td>Tindakan</td>
        <td>' . htmlspecialchars($tindakan['nama_tindakan']) . '</td>
        <td class="text-right">Rp ' . formatRupiah($tindakan['harga']) . '</td>
    </tr>';
}

// If no detail items, add message
if (empty($detail_items)) {
    $detail_items = '
    <tr>
        <td colspan="3" class="text-center">
            Tidak ada detail item
        </td>
    </tr>';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>INVOICE - <?= htmlspecialchars($data['nm_pasien']) ?></title>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600&family=Open+Sans:wght@300;400;500;600&display=swap');
        
        @page {
            size: A4 portrait;
            margin: 0mm;
        }
        
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }
        
        body { 
            font-family: 'Open Sans', sans-serif;
            color: #333;
            font-size: 9pt;
            line-height: 1.4;
            background: #fff;
            margin: 0;
            padding: 0;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        
        .container { 
            width: 210mm;
            min-height: 297mm;
            margin: 0 auto;
            padding: 12mm;
            background: white;
            position: relative;
            display: flex;
            flex-direction: column;
        }
        
        .header { 
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px 0;
            border-bottom: 1px solid #ddd;
            margin-bottom: 20px;
        }
        
        .logo-container {
            display: flex;
            align-items: center;
        }
        
        .logo { 
            height: 50px;
            margin-right: 15px;
        }
        
        .company-info h1 {
            font-family: 'Montserrat', sans-serif;
            font-size: 16pt;
            font-weight: 600;
            color: #1a5276;
            margin-bottom: 3px;
        }
        
        .company-info p {
            font-size: 8pt;
            margin: 1px 0;
            color: #666;
        }
        
        .invoice-badge {
            text-align: right;
        }
        
        .invoice-badge h2 {
            font-family: 'Montserrat', sans-serif;
            font-size: 18pt;
            font-weight: 600;
            color: #1a5276;
            margin: 0;
        }
        
        .invoice-number {
            font-size: 9pt;
            margin-top: 3px;
            color: #666;
        }
        
        .content {
            flex: 1;
            display: flex;
            flex-direction: column;
        }
        
        .invoice-details {
            display: flex;
            justify-content: space-between;
            margin-bottom: 20px;
        }
        
        .detail-box {
            width: 48%;
        }
        
        .detail-box h3 {
            font-family: 'Montserrat', sans-serif;
            font-size: 10pt;
            font-weight: 600;
            margin: 0 0 8px 0;
            color: #1a5276;
            text-transform: uppercase;
        }
        
        .detail-box p {
            margin: 4px 0;
            font-size: 9pt;
            color: #333;
        }
        
        .detail-box strong {
            font-weight: 600;
        }
        
        .status-badge {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 3px;
            font-size: 8pt;
            font-weight: 500;
            margin-top: 2px;
        }
        
        .status-paid {
            background-color: #e8f5e9;
            color: #2e7d32;
        }
        
        .status-unpaid {
            background-color: #ffebee;
            color: #c62828;
        }
        
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin: 15px 0;
            font-size: 9pt;
        }
        
        .items-table thead {
            background: #f5f5f5;
        }
        
        .items-table th {
            font-family: 'Montserrat', sans-serif;
            font-weight: 600;
            padding: 8px 6px;
            text-align: left;
            font-size: 8.5pt;
            color: #333;
            border-bottom: 1px solid #ddd;
            text-transform: uppercase;
        }
        
        .items-table td {
            padding: 8px 6px;
            border-bottom: 1px solid #eee;
        }
        
        .text-right { 
            text-align: right;
        }
        
        .text-center {
            text-align: center;
        }
        
        .total-section {
            margin: 15px 0;
            display: flex;
            justify-content: flex-end;
        }
        
        .total-box {
            width: 35%;
            border: 1px solid #ddd;
            border-radius: 4px;
            padding: 12px;
        }
        
        .total-row {
            display: flex;
            justify-content: space-between;
            margin: 6px 0;
            font-size: 9pt;
        }
        
        .total-row.grand-total {
            font-family: 'Montserrat', sans-serif;
            font-size: 10pt;
            font-weight: 600;
            color: #1a5276;
            border-top: 1px solid #ddd;
            padding-top: 8px;
            margin-top: 8px;
        }
        
        .amount-in-words {
            font-style: italic;
            margin: 12px 0;
            padding: 8px;
            background-color: #f8f9fa;
            border: 1px dashed #ddd;
            border-radius: 4px;
            font-size: 8.5pt;
            color: #555;
        }
        
        .payment-info {
            margin: 15px 0;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 4px;
            background-color: #f8f9fa;
        }
        
        .payment-info h3 {
            font-family: 'Montserrat', sans-serif;
            margin: 0 0 8px 0;
            color: #1a5276;
            font-size: 10pt;
            font-weight: 600;
            text-transform: uppercase;
        }
        
        .payment-info p {
            margin: 4px 0;
            font-size: 9pt;
            color: #333;
        }
        
        .signature-section {
            margin-top: 20px;
            display: flex;
            justify-content: space-between;
        }
        
        .signature-box {
            width: 45%;
            text-align: center;
        }
        
        .signature-box p {
            margin-bottom: 35px;
            font-size: 9pt;
            color: #333;
        }
        
        .signature-line {
            border-top: 1px solid #333;
            margin: 5px auto;
            width: 80%;
        }
        
        .signature-name {
            font-family: 'Montserrat', sans-serif;
            font-weight: 500;
            margin-top: 5px;
            font-size: 9pt;
        }
        
        .signature-title {
            font-size: 8pt;
            color: #666;
            margin-top: 2px;
        }
        
        .qr-section {
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 12px 0;
        }
        
        .qr-container {
            text-align: center;
            padding: 8px;
            background: white;
            border: 1px solid #ddd;
            border-radius: 4px;
        }
        
        .qr-container img {
            width: 60px;
            height: 60px;
        }
        
        .qr-container p {
            margin-top: 5px;
            font-size: 7pt;
            color: #666;
        }
        
        .footer {
            margin-top: auto;
            padding: 12px 0;
            text-align: center;
            font-size: 8pt;
            color: #666;
            border-top: 1px solid #ddd;
        }
        
        .no-print { 
            position: fixed;
            bottom: 20px;
            right: 20px;
            z-index: 1000;
        }
        
        .print-button {
            background: #1a5276;
            color: white;
            border: none;
            padding: 8px 16px;
            border-radius: 4px;
            cursor: pointer;
            font-weight: 500;
            font-size: 9pt;
        }
        
        .print-button:hover {
            background: #154360;
        }
        
        .hospital-info {
            display: flex;
            justify-content: space-between;
            margin-top: 15px;
            padding-top: 10px;
            border-top: 1px solid #ddd;
            font-size: 8pt;
            color: #666;
        }
        
        .hospital-info div {
            width: 48%;
        }
        
        @media print {
            body {
                background: white;
                margin: 0;
                padding: 0;
                size: A4 portrait;
            }
            
            .no-print {
                display: none !important;
            }
            
            .container {
                margin: 0;
                width: 100%;
                min-height: auto;
                page-break-after: always;
            }
            
            .content {
                flex: 1;
            }
            
            .signature-section {
                page-break-inside: avoid;
            }
            
            .items-table {
                page-break-inside: auto;
            }
            
            .items-table tr {
                page-break-inside: avoid;
                page-break-after: auto;
            }
            
            .payment-info, .qr-section {
                page-break-inside: avoid;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <div class="logo-container">
                <img src="../images/bmmc.png" alt="Logo" class="logo">
                <div class="company-info">
                    <h1>BHINA MIGAS MEDICAL CENTER</h1>
                    <p>Jl. Diponegoro No.9 Cepu, Blora, Jawa Tengah 58315, Indonesia</p>
                    <p>Tel: +62 823-2270-1286 | Email: bhinamigasmedicalcenter@gmail.com</p>
                </div>
            </div>
            <div class="invoice-badge">
                <h2>INVOICE</h2>
                <div class="invoice-number">No. INV/<?= date('m/Y') ?>/<?= str_pad($registrasi_mcu_id, 4, '0', STR_PAD_LEFT) ?></div>
            </div>
        </div>

        <div class="content">
            <div class="invoice-details">
                <div class="detail-box">
                    <h3>Patient Information</h3>
                    <p><strong><?= htmlspecialchars($data['nm_pasien']) ?></strong></p>
                    <p>No. RM: <?= htmlspecialchars($data['no_rkm_medis']) ?></p>
                    <p>No. KTP: <?= htmlspecialchars($data['no_ktp']) ?></p>
                    <p>Gender: <?= $data['jk'] == 'L' ? 'Male' : 'Female' ?></p>
                    <p>Birth Date: <?= date('d/m/Y', strtotime($data['tgl_lahir'])) ?></p>
                    <p>Address: <?= htmlspecialchars($data['alamat']) ?></p>
                </div>
                <div class="detail-box">
                    <h3>Invoice Details</h3>
                    <p><strong>Invoice Date:</strong> <?= date('d/m/Y', strtotime($data['tanggal'])) ?></p>
                    <p><strong>Registration ID:</strong> <?= htmlspecialchars($data['id']) ?></p>
                    <p><strong>Payment Type:</strong> Mandiri</p>
                    <p><strong>Status:</strong> 
                        <span class="status-badge <?= $data['status'] == 'Lunas' ? 'status-paid' : 'status-unpaid' ?>">
                            <?= htmlspecialchars($data['status']) ?>
                        </span>
                    </p>
                </div>
            </div>

            <table class="items-table">
                <thead>
                    <tr>
                        <th width="10%">Type</th>
                        <th width="60%">Service Item</th>
                        <th width="30%" class="text-right">Price (IDR)</th>
                    </tr>
                </thead>
                <tbody>
                    <?= $detail_items ?>
                    <tr>
                        <td colspan="2" class="text-right"><strong>TOTAL</strong></td>
                        <td class="text-right" style="font-family: 'Montserrat', sans-serif; font-weight: 600; color: #1a5276;">Rp <?= $total_rupiah ?></td>
                    </tr>
                </tbody>
            </table>

            <div class="amount-in-words">
                <strong>Amount in words:</strong> <?= terbilangRupiah($data['total_harga']) ?>
            </div>

            <div class="payment-info">
                <h3>Payment Information</h3>
                <p><strong>Bank Name:</strong> Bank Rakyat Indonesia (BRI)</p>
                <p><strong>Account Number:</strong> 0215-01-001649-30-7</p>
                <p><strong>Account Holder:</strong> RPL 163 BLU PPSDM MIGAS UNTUK OPS P6</p>
                <p><strong>SWIFT/BIC:</strong> BRINIDJA</p>
                <p><strong>Amount Due:</strong> Rp <?= $total_rupiah ?></p>
            </div>

            <div class="qr-section">
                <div class="qr-container">
                    <img src="<?= $qrCodeUrl ?>" alt="QR Code">
                    <p>Scan for verification</p>
                </div>
            </div>

            <div class="signature-section">
                <div class="signature-box">
                    <p>Cepu, <?= date('d F Y') ?></p>
                    <div class="signature-line"></div>
                    <div class="signature-name"><?= $petugas ?></div>
                    <div class="signature-title">Finance Department</div>
                    <div class="signature-title">BHINA MIGAS MEDICAL CENTER</div>
                </div>
                <div class="signature-box">
                    <p>Received by:</p>
                    <div class="signature-line"></div>
                    <div class="signature-name">_________________</div>
                    <div class="signature-title">Authorized Signature</div>
                </div>
            </div>

            <div class="hospital-info">
                <div>
                    <p><strong>BHINA MIGAS MEDICAL CENTER</strong></p>
                    <p>Jl. Diponegoro No.9 Cepu, Blora, Jawa Tengah 58315, Indonesia</p>
                </div>
                <div>
                    <p>Phone: +62 823-2270-1286</p>
                    <p>Email: bhinamigasmedicalcenter@gmail.com</p>
                </div>
            </div>
        </div>

        <div class="footer">
            <p>This is a computer generated document. No signature is required.</p>
            <p>Thank you for your business. For questions, please contact our finance department.</p>
        </div>
    </div>

    <div class="no-print">
        <button onclick="window.print()" class="print-button">Cetak Laporan</button>
    </div>

    <script>
    window.onload = function() {
        // Auto print when page loads
        setTimeout(function() {
            window.print();
        }, 500);
    };
    
    window.onafterprint = function() {
        // Close window after printing
        setTimeout(function() {
            window.close();
        }, 1000);
    };
    </script>
</body>
</html>
