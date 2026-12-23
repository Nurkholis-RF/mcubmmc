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
 $tagihan_id = isset($_GET['tagihan_perusahaan_id']) ? trim($_GET['tagihan_perusahaan_id']) : null;

if (empty($tagihan_id)) {
    header('HTTP/1.1 400 Bad Request');
    exit('<div class="alert alert-danger">Parameter tagihan_perusahaan_id diperlukan. Silakan pilih tagihan yang valid.</div>');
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

// Get invoice items
 $query_items = "SELECT rm.id, rm.tanggal, ps.nm_pasien, ps.no_ktp,
                       GROUP_CONCAT(DISTINCT t.nama_tindakan SEPARATOR ', ') as tindakan,
                       rm.total_harga
                FROM registrasi_mcu rm
                JOIN pasien ps ON rm.no_rkm_medis = ps.no_rkm_medis
                LEFT JOIN tindakan t ON FIND_IN_SET(t.id, rm.tindakan_ids)
                WHERE rm.tagihan_perusahaan_id = ?
                GROUP BY rm.id";

 $stmt_items = $koneksi->prepare($query_items);
if (!$stmt_items) {
    header('HTTP/1.1 500 Internal Server Error');
    exit('<div class="alert alert-danger">Gagal mempersiapkan query: ' . htmlspecialchars($koneksi->error) . '</div>');
}

 $stmt_items->bind_param("i", $tagihan_id);
 $stmt_items->execute();
 $items = $stmt_items->get_result()->fetch_all(MYSQLI_ASSOC);

// Calculate total
 $total_harga = array_sum(array_column($items, 'total_harga'));

// Update total if different
if ($tagihan['total'] != $total_harga) {
    $update_stmt = $koneksi->prepare("UPDATE tagihan_perusahaan SET total = ? WHERE id = ?");
    $update_stmt->bind_param("ii", $total_harga, $tagihan_id);
    $update_stmt->execute();
}

// Mark as paid if not already
if ($tagihan['status'] != 'Lunas') {
    $koneksi->query("UPDATE tagihan_perusahaan SET status='Lunas' WHERE id = $tagihan_id");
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

 $petugas = "Sabina Audia Putri P.";
 $qrData = "KWITANSI|NO:KW/".date('m/Y')."/".str_pad($tagihan_id, 4, '0', STR_PAD_LEFT)."|PERUSAHAAN:".$tagihan['nama_perusahaan']."|TOTAL:".$total_harga."|PETUGAS:".$petugas;
 $qrCodeUrl = generateQRCode($qrData);

// Format tanggal
 $tanggal_kwitansi = date('d F Y');
 $periode_bulan = date('F Y', strtotime($tagihan['periode_bulan'] . '-01'));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>KWITANSI - <?= htmlspecialchars($tagihan['nama_perusahaan']) ?></title>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600;700&family=Open+Sans:wght@300;400;500;600;700&display=swap');
        
        @page {
            size: A4 portrait;
            margin: 15mm;
        }
        
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }
        
        body { 
            font-family: 'Open Sans', sans-serif;
            color: #333;
            font-size: 11pt;
            line-height: 1.5;
            background: #f5f5f5;
            margin: 0;
            padding: 0;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        
        .container { 
            width: 210mm;
            min-height: 297mm;
            margin: 0 auto;
            padding: 0;
            box-shadow: 0 0 10px rgba(0,0,0,0.1);
            background: white;
            position: relative;
            display: flex;
            flex-direction: column;
        }
        
        .header { 
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 20px 30px;
            border-bottom: 2px solid #28a745;
            background: linear-gradient(to right, #f8f9fa, #e9ecef);
        }
        
        .logo-container {
            display: flex;
            align-items: center;
        }
        
        .logo { 
            height: 60px;
            margin-right: 15px;
        }
        
        .company-info h1 {
            font-family: 'Montserrat', sans-serif;
            font-size: 20pt;
            font-weight: 700;
            color: #0a4d8c;
            margin-bottom: 5px;
            letter-spacing: -0.5px;
        }
        
        .company-info p {
            font-size: 9pt;
            margin: 2px 0;
            color: #555;
        }
        
        .receipt-badge {
            background: #28a745;
            color: white;
            padding: 12px 20px;
            border-radius: 5px;
            text-align: center;
            transform: rotate(5deg);
            box-shadow: 2px 2px 5px rgba(0,0,0,0.2);
        }
        
        .receipt-badge h2 {
            font-family: 'Montserrat', sans-serif;
            font-size: 22pt;
            font-weight: 700;
            margin: 0;
            letter-spacing: 1px;
        }
        
        .receipt-number {
            font-size: 10pt;
            margin-top: 5px;
            font-weight: 500;
        }
        
        .content {
            padding: 25px 30px;
            flex: 1;
            display: flex;
            flex-direction: column;
        }
        
        .receipt-details {
            display: flex;
            justify-content: space-between;
            margin-bottom: 25px;
        }
        
        .detail-box {
            width: 48%;
            padding: 15px;
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            background-color: #f8f9fa;
        }
        
        .detail-box h3 {
            font-family: 'Montserrat', sans-serif;
            font-size: 12pt;
            margin: 0 0 12px 0;
            padding-bottom: 8px;
            border-bottom: 2px solid #28a745;
            color: #28a745;
        }
        
        .detail-box p {
            margin: 6px 0;
            font-size: 9pt;
        }
        
        .detail-box strong {
            font-weight: 600;
            color: #333;
        }
        
        .amount-box {
            border: 2px solid #28a745;
            padding: 15px;
            margin: 15px 0;
            text-align: center;
            border-radius: 8px;
            background-color: #f8f9fa;
        }
        
        .amount-number {
            font-family: 'Montserrat', sans-serif;
            font-size: 18pt;
            font-weight: 700;
            color: #28a745;
        }
        
        .amount-words {
            font-style: italic;
            margin-top: 8px;
            padding: 8px;
            background-color: #f0f0f0;
            border-radius: 5px;
            font-size: 10pt;
        }
        
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin: 15px 0;
            font-size: 9pt;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
        }
        
        .items-table thead {
            background: #28a745;
            color: white;
        }
        
        .items-table th {
            font-family: 'Montserrat', sans-serif;
            font-weight: 600;
            padding: 10px 6px;
            text-align: left;
            font-size: 9pt;
        }
        
        .items-table td {
            padding: 8px 6px;
            border-bottom: 1px solid #e0e0e0;
        }
        
        .items-table tbody tr:nth-child(even) {
            background-color: #f8f9fa;
        }
        
        .text-right { 
            text-align: right;
        }
        
        .text-center {
            text-align: center;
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
            margin-bottom: 40px;
            font-size: 9pt;
        }
        
        .signature-line {
            border-top: 1px solid #333;
            margin: 5px auto;
            width: 80%;
        }
        
        .signature-name {
            font-family: 'Montserrat', sans-serif;
            font-weight: 600;
            margin-top: 5px;
            font-size: 10pt;
        }
        
        .signature-title {
            font-size: 8pt;
            color: #666;
            margin-top: 2px;
        }
        
        .footer {
            margin-top: auto;
            padding: 12px 30px;
            background: #f8f9fa;
            border-top: 1px solid #e0e0e0;
            text-align: center;
            font-size: 8pt;
            color: #666;
        }
        
        .paid-stamp {
            position: absolute;
            right: 50px;
            top: 100px;
            color: #28a745;
            font-family: 'Montserrat', sans-serif;
            font-size: 32pt;
            font-weight: 700;
            opacity: 0.8;
            transform: rotate(15deg);
            border: 3px solid #28a745;
            padding: 10px 20px;
            border-radius: 5px;
            text-transform: uppercase;
            letter-spacing: 2px;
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
            padding: 10px 20px;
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
        
        .watermark {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%) rotate(-45deg);
            font-size: 80pt;
            color: rgba(40, 167, 69, 0.05);
            font-weight: 700;
            z-index: 0;
            pointer-events: none;
            user-select: none;
        }
        
        .qr-section {
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 12px 0;
        }
        
        .qr-container {
            text-align: center;
            padding: 10px;
            background: white;
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
        }
        
        .qr-container img {
            width: 70px;
            height: 70px;
        }
        
        .qr-container p {
            margin-top: 6px;
            font-size: 8pt;
            color: #666;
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
                box-shadow: none;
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
            
            .amount-box {
                page-break-inside: avoid;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="watermark">LUNAS</div>
        <div class="paid-stamp">LUNAS</div>
        
        <div class="header">
            <div class="logo-container">
                <img src="../images/bmmc.png" alt="Logo" class="logo">
                <div class="company-info">
                    <h1>BHINA MIGAS MEDICAL CENTER</h1>
                    <p>Jl. Diponegoro No.9 Cepu, Blora, Jawa Tengah</p>
                    <p>Tel: 082322701286 | Email: bhinamigasmedicalcenter@gmail.com</p>
                </div>
            </div>
            <div class="receipt-badge">
                <h2>KWITANSI</h2>
                <div class="receipt-number">No. KW/<?= date('m/Y') ?>/<?= str_pad($tagihan_id, 4, '0', STR_PAD_LEFT) ?></div>
            </div>
        </div>

        <div class="content">
            <div class="receipt-details">
                <div class="detail-box">
                    <h3>PEMBAYARAN DARI:</h3>
                    <p><strong><?= htmlspecialchars($tagihan['nama_perusahaan']) ?></strong></p>
                    <p><?= htmlspecialchars($tagihan['alamat_perusahaan']) ?></p>
                    <p>Tel: <?= htmlspecialchars($tagihan['telp_perusahaan']) ?></p>
                    <p>Email: <?= htmlspecialchars($tagihan['email_perusahaan']) ?></p>
                </div>
                <div class="detail-box">
                    <h3>DETAIL KWITANSI:</h3>
                    <p><strong>Tanggal:</strong> <?= $tanggal_kwitansi ?></p>
                    <p><strong>Periode:</strong> <?= $periode_bulan ?></p>
                    <p><strong>No. Invoice:</strong> INV/<?= date('m/Y') ?>/<?= str_pad($tagihan_id, 4, '0', STR_PAD_LEFT) ?></p>
                    <p><strong>Status:</strong> 
                        <span style="color: #28a745; font-weight: 600;">LUNAS</span>
                    </p>
                </div>
            </div>

            <div class="amount-box">
                <div class="amount-number">Rp <?= number_format($total_harga, 0, ',', '.') ?></div>
                <div class="amount-words"><?= ucfirst(terbilangRupiah($total_harga)) ?></div>
            </div>

            <table class="items-table">
                <thead>
                    <tr>
                        <th width="5%">No</th>
                        <th width="12%">Tanggal</th>
                        <th width="28%">Nama Pasien</th>
                        <th width="15%">No. KTP</th>
                        <th width="25%">Layanan</th>
                        <th width="15%" class="text-right">Jumlah</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($items) > 0): ?>
                        <?php foreach ($items as $i => $item): ?>
                        <tr>
                            <td class="text-center"><?= $i+1 ?></td>
                            <td><?= date('d/m/Y', strtotime($item['tanggal'])) ?></td>
                            <td><?= htmlspecialchars($item['nm_pasien']) ?></td>
                            <td><?= htmlspecialchars($item['no_ktp']) ?></td>
                            <td><?= htmlspecialchars($item['tindakan']) ?></td>
                            <td class="text-right">Rp <?= number_format($item['total_harga'], 0, ',', '.') ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="text-center">Tidak ada data pendaftaran</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>

            <div class="qr-section">
                <div class="qr-container">
                    <img src="<?= $qrCodeUrl ?>" alt="QR Code">
                    <p>Scan untuk verifikasi</p>
                </div>
            </div>

            <div class="signature-section">
                <div class="signature-box">
                    <p>Cepu, <?= $tanggal_kwitansi ?></p>
                    <div class="signature-line"></div>
                    <div class="signature-name"><?= htmlspecialchars($petugas) ?></div>
                    <div class="signature-title">Petugas Kasir</div>
                    <div class="signature-title">BHINA MIGAS MEDICAL CENTER</div>
                </div>
                <div class="signature-box">
                    <p>Diterima oleh:</p>
                    <div class="signature-line"></div>
                    <div class="signature-name">_________________</div>
                    <div class="signature-title">Tanda Tangan Sah</div>
                </div>
            </div>
        </div>

        <div class="footer">
            <p>Kwitansi ini sah dan dapat digunakan sebagai bukti pembayaran yang valid</p>
            <p>Terima kasih atas kepercayaan Anda. Untuk pertanyaan, silakan hubungi departemen keuangan kami.</p>
        </div>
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
