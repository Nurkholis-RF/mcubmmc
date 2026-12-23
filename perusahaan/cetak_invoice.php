<?php
// cetak_invoice.php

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

// PERBAIKAN 1: Sesuaikan nama parameter dengan yang dikirim dari tagihan.php
 $tagihan_id = isset($_GET['id']) ? trim($_GET['id']) : null;

if (empty($tagihan_id)) {
    header('HTTP/1.1 400 Bad Request');
    exit('<div class="alert alert-danger">Parameter ID diperlukan. Silakan pilih tagihan yang valid.</div>');
}

if (!is_numeric($tagihan_id)) {
    header('HTTP/1.1 400 Bad Request');
    exit('<div class="alert alert-danger">ID tagihan harus berupa angka.</div>');
}

 $tagihan_id = (int)$tagihan_id;

// Verify invoice exists
 $check_query = "SELECT COUNT(*) as count FROM tagihan_perusahaan WHERE id = ?";
 $check_stmt = $koneksi->prepare($check_query);

if (!$check_stmt) {
    header('HTTP/1.1 500 Internal Server Error');
    exit('<div class="alert alert-danger">Gagal mempersiapkan query: ' . htmlspecialchars($koneksi->error) . '</div>');
}

 $check_stmt->bind_param("i", $tagihan_id);
 $check_stmt->execute();
 $check_result = $check_stmt->get_result()->fetch_assoc();

if ($check_result['count'] == 0) {
    header('HTTP/1.1 404 Not Found');
    exit('<div class="alert alert-danger">Tagihan dengan ID ' . htmlspecialchars($tagihan_id) . ' tidak ditemukan.</div>');
}

// Get invoice data
// PERBAIKAN 2: Sesuaikan JOIN jika perlu. Kode asli menggunakan p.kode_perusahaan, pastikan ini benar.
 $query = "SELECT tp.*, p.nama_perusahaan, p.alamat as alamat_perusahaan, 
                 p.no_tlp as telp_perusahaan, p.email as email_perusahaan
          FROM tagihan_perusahaan tp
          JOIN perusahaan p ON tp.perusahaan = p.kode_perusahaan
          WHERE tp.id = ?";

 $stmt = $koneksi->prepare($query);
if (!$stmt) {
    header('HTTP/1.1 500 Internal Server Error');
    exit('<div class="alert alert-danger">Gagal mempersiapkan query: ' . htmlspecialchars($koneksi->error) . '</div>');
}

 $stmt->bind_param("i", $tagihan_id);
 $stmt->execute();
 $result = $stmt->get_result();

if ($result->num_rows === 0) {
    header('HTTP/1.1 404 Not Found');
    exit('<div class="alert alert-danger">Data tagihan tidak ditemukan.</div>');
}

 $tagihan = $result->fetch_assoc();

// Get patient data for the invoice
// Query ini sudah benar dan efisien
 $query_patients = "SELECT rm.id, rm.tanggal, ps.nm_pasien, ps.no_ktp, rm.total_harga
                   FROM registrasi_mcu rm
                   JOIN pasien ps ON rm.no_rkm_medis = ps.no_rkm_medis
                   WHERE rm.tagihan_perusahaan_id = ?
                   ORDER BY rm.tanggal, ps.nm_pasien";

 $stmt_patients = $koneksi->prepare($query_patients);
if (!$stmt_patients) {
    header('HTTP/1.1 500 Internal Server Error');
    exit('<div class="alert alert-danger">Gagal mempersiapkan query: ' . htmlspecialchars($koneksi->error) . '</div>');
}

 $stmt_patients->bind_param("i", $tagihan_id);
 $stmt_patients->execute();
 $patients = $stmt_patients->get_result()->fetch_all(MYSQLI_ASSOC);

// Get company summary - total patients and total amount
 $query_summary = "SELECT COUNT(DISTINCT rm.id) as total_pasien, SUM(rm.total_harga) as total_tagihan
                  FROM registrasi_mcu rm
                  WHERE rm.tagihan_perusahaan_id = ?";
 $stmt_summary = $koneksi->prepare($query_summary);
if (!$stmt_summary) {
    header('HTTP/1.1 500 Internal Server Error');
    exit('<div class="alert alert-danger">Gagal mempersiapkan query: ' . htmlspecialchars($koneksi->error) . '</div>');
}

 $stmt_summary->bind_param("i", $tagihan_id);
 $stmt_summary->execute();
 $summary_result = $stmt_summary->get_result()->fetch_assoc();

 $total_pasien = $summary_result['total_pasien'];
 $total_harga = $summary_result['total_tagihan'];

// Update total if different
if ($tagihan['total'] != $total_harga) {
    $update_stmt = $koneksi->prepare("UPDATE tagihan_perusahaan SET total = ? WHERE id = ?");
    $update_stmt->bind_param("ii", $total_harga, $tagihan_id);
    $update_stmt->execute();
}

// --- FUNGSI BANTUAN (TIDAK DIUBAH) ---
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

// --- VARIABEL UNTUK HTML (TIDAK DIUBAH) ---
 $petugas = "Sabina Audia Putri P.";
 $qrData = "INVOICE|NO:INV/".date('m/Y')."/".str_pad($tagihan_id, 4, '0', STR_PAD_LEFT)."|PERUSAHAAN:".$tagihan['nama_perusahaan']."|TOTAL:".$total_harga."|PETUGAS:".$petugas;
 $qrCodeUrl = generateQRCode($qrData);

// Format tanggal
 $tanggal_invoice = date('d F Y', strtotime($tagihan['created_at']));
 $periode_bulan = date('F Y', strtotime($tagihan['periode_bulan'] . '-01'));
 $due_date = date('d F Y', strtotime($tagihan['created_at'] . ' +14 days'));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>INVOICE - <?= htmlspecialchars($tagihan['nama_perusahaan']) ?></title>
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
        
        .summary-box {
            background-color: #f8f9fa;
            border: 1px solid #ddd;
            border-radius: 4px;
            padding: 12px;
            margin: 15px 0;
            text-align: center;
        }
        
        .summary-box h3 {
            font-family: 'Montserrat', sans-serif;
            font-size: 11pt;
            color: #1a5276;
            margin-bottom: 10px;
            font-weight: 600;
        }
        
        .summary-content {
            display: flex;
            justify-content: space-around;
        }
        
        .summary-item {
            text-align: center;
        }
        
        .summary-value {
            font-family: 'Montserrat', sans-serif;
            font-size: 16pt;
            font-weight: 600;
            color: #1a5276;
        }
        
        .summary-label {
            font-size: 8pt;
            color: #666;
            margin-top: 3px;
            text-transform: uppercase;
        }
        
        .patients-table {
            width: 100%;
            border-collapse: collapse;
            margin: 15px 0;
            font-size: 9pt;
        }
        
        .patients-table thead {
            background: #f5f5f5;
        }
        
        .patients-table th {
            font-family: 'Montserrat', sans-serif;
            font-weight: 600;
            padding: 8px 6px;
            text-align: left;
            font-size: 8.5pt;
            color: #333;
            border-bottom: 1px solid #ddd;
            text-transform: uppercase;
        }
        
        .patients-table td {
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
            
            .patients-table {
                page-break-inside: auto;
            }
            
            .patients-table tr {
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
                <div class="invoice-number">No. INV/<?= date('m/Y') ?>/<?= str_pad($tagihan_id, 4, '0', STR_PAD_LEFT) ?></div>
            </div>
        </div>

        <div class="content">
            <div class="invoice-details">
                <div class="detail-box">
                    <h3>Bill To:</h3>
                    <p><strong><?= htmlspecialchars($tagihan['nama_perusahaan']) ?></strong></p>
                    <p><?= htmlspecialchars($tagihan['alamat_perusahaan']) ?></p>
                    <p>Tel: <?= htmlspecialchars($tagihan['telp_perusahaan']) ?></p>
                    <p>Email: <?= htmlspecialchars($tagihan['email_perusahaan']) ?></p>
                </div>
                <div class="detail-box">
                    <h3>Invoice Details</h3>
                    <p><strong>Invoice Date:</strong> <?= $tanggal_invoice ?></p>
                    <p><strong>Period:</strong> <?= $periode_bulan ?></p>
                    <p><strong>Payment Due:</strong> <?= $due_date ?></p>
                    <p><strong>Status:</strong> 
                        <span class="status-badge <?= $tagihan['status'] == 'Lunas' ? 'status-paid' : 'status-unpaid' ?>">
                            <?= htmlspecialchars($tagihan['status']) ?>
                        </span>
                    </p>
                </div>
            </div>

            <div class="summary-box">
                <h3>Invoice Summary</h3>
                <div class="summary-content">
                    <div class="summary-item">
                        <div class="summary-value"><?= $total_pasien ?></div>
                        <div class="summary-label">Total Patients</div>
                    </div>
                    <div class="summary-item">
                        <div class="summary-value">Rp <?= number_format($total_harga, 0, ',', '.') ?></div>
                        <div class="summary-label">Total Amount</div>
                    </div>
                </div>
            </div>

            <table class="patients-table">
                <thead>
                    <tr>
                        <th width="5%">No</th>
                        <th width="15%">Date</th>
                        <th width="40%">Patient Name</th>
                        <th width="20%">ID Number</th>
                        <th width="20%" class="text-right">Amount (IDR)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($patients) > 0): ?>
                        <?php foreach ($patients as $i => $patient): ?>
                        <tr>
                            <td class="text-center"><?= $i+1 ?></td>
                            <td><?= date('d/m/Y', strtotime($patient['tanggal'])) ?></td>
                            <td><?= htmlspecialchars($patient['nm_pasien']) ?></td>
                            <td><?= htmlspecialchars($patient['no_ktp']) ?></td>
                            <td class="text-right"><?= number_format($patient['total_harga'], 0, ',', '.') ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" class="text-center">No patient data found</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>

            <div class="total-section">
                <div class="total-box">
                    <div class="total-row">
                        <span>Subtotal:</span>
                        <span>Rp <?= number_format($total_harga, 0, ',', '.') ?></span>
                    </div>
                    <div class="total-row">
                        <span>Tax (0%):</span>
                        <span>Rp 0</span>
                    </div>
                    <div class="total-row grand-total">
                        <span>TOTAL:</span>
                        <span>Rp <?= number_format($total_harga, 0, ',', '.') ?></span>
                    </div>
                </div>
            </div>

            <div class="amount-in-words">
                <strong>Amount in words:</strong> <?= terbilangRupiah($total_harga) ?>
            </div>

            <div class="payment-info">
                <h3>Payment Information</h3>
                <p><strong>Bank Name:</strong> Bank Rakyat Indonesia (BRI)</p>
                <p><strong>Account Number:</strong> 0215-01-001649-30-7</p>
                <p><strong>Account Holder:</strong> RPL 163 BLU PPSDM MIGAS UNTUK OPS P6</p>
                <p><strong>SWIFT/BIC:</strong> BRINIDJA</p>
                <p><strong>Amount Due:</strong> Rp <?= number_format($total_harga, 0, ',', '.') ?></p>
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
