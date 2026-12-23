<?php
require_once '../conf/koneksi.php';

$tagihan_id = (int)$_GET['id'];

// Data tagihan perusahaan
$query_tagihan = "SELECT t.*, p.nama_perusahaan, p.alamat, p.no_telp, p.email, p.npwp
                 FROM tagihan_perusahaan t
                 JOIN perusahaan p ON t.perusahaan = p.kode_perusahaan
                 WHERE t.id = ?";
$stmt_tagihan = $koneksi->prepare($query_tagihan);
$stmt_tagihan->bind_param("i", $tagihan_id);
$stmt_tagihan->execute();
$tagihan = $stmt_tagihan->get_result()->fetch_assoc();

if (!$tagihan) {
    die("Data tagihan tidak ditemukan");
}

// Data karyawan dan pemeriksaannya
$query_karyawan = "SELECT r.id, r.no_rkm_medis, ps.nm_pasien, ps.jk, ps.tmp_lahir, ps.tgl_lahir,
                  r.total_harga, r.tanggal, d.nm_dokter,
                  GROUP_CONCAT(DISTINCT pr.nm_perawatan SEPARATOR ', ') AS tindakan,
                  GROUP_CONCAT(DISTINCT pk.nm_perawatan SEPARATOR ', ') AS paket
                  FROM registrasi_mcu r
                  JOIN pasien ps ON r.no_rkm_medis = ps.no_rkm_medis
                  LEFT JOIN dokter d ON r.dokter_nik = d.kd_dokter
                  LEFT JOIN periksa_mcu pm ON r.id = pm.registrasi_id
                  LEFT JOIN perawatan pr ON FIND_IN_SET(pr.kd_perawatan, r.tindakan_ids)
                  LEFT JOIN paket_mcu pk ON r.paket_id = pk.id
                  WHERE r.tagihan_perusahaan_id = ?
                  GROUP BY r.id
                  ORDER BY ps.nm_pasien";
$stmt_karyawan = $koneksi->prepare($query_karyawan);
$stmt_karyawan->bind_param("i", $tagihan_id);
$stmt_karyawan->execute();
$karyawan = $stmt_karyawan->get_result();

// Hitung total
$total_tagihan = 0;
while ($row = $karyawan->fetch_assoc()) {
    $total_tagihan += $row['total_harga'];
}
$karyawan->data_seek(0); // Reset pointer result

// Header untuk PDF
header("Content-type: application/pdf");
header("Content-Disposition: inline; filename=invoice-perusahaan-{$tagihan_id}.pdf");

// Gunakan library DomPDF
require_once '../lib/dompdf/autoload.inc.php';
use Dompdf\Dompdf;

$html = '
<!DOCTYPE html>
<html>
<head>
    <title>Invoice Perusahaan</title>
    <style>
        body { font-family: Arial, sans-serif; font-size: 12px; }
        .header { text-align: center; margin-bottom: 20px; border-bottom: 2px solid #000; padding-bottom: 10px; }
        .header img { max-height: 80px; }
        .title { font-size: 18px; font-weight: bold; margin-top: 10px; }
        .subtitle { font-size: 14px; color: #555; }
        .info-table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        .info-table td { padding: 5px; vertical-align: top; }
        .bordered { border: 1px solid #ddd; }
        .table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        .table th { background-color: #f5f5f5; text-align: left; padding: 8px; border: 1px solid #ddd; }
        .table td { padding: 8px; border: 1px solid #ddd; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .mt-3 { margin-top: 15px; }
        .mb-3 { margin-bottom: 15px; }
        .footer { margin-top: 30px; border-top: 2px solid #000; padding-top: 10px; }
        .signature { width: 300px; margin-left: auto; margin-top: 50px; }
    </style>
</head>
<body>
    <div class="header">
        <div class="title">Rumah Sakit Contoh</div>
        <div class="subtitle">Jl. Contoh No. 123, Kota Contoh - Telp. (021) 12345678</div>
    </div>

    <table class="info-table">
        <tr>
            <td width="50%">
                <strong>Kepada:</strong><br>
                '.htmlspecialchars($tagihan['nama_perusahaan']).'<br>
                '.htmlspecialchars($tagihan['alamat']).'<br>
                Telp: '.htmlspecialchars($tagihan['no_telp']).'<br>
                Email: '.htmlspecialchars($tagihan['email']).'<br>
                NPWP: '.htmlspecialchars($tagihan['npwp']).'
            </td>
            <td width="50%" class="text-right">
                <strong>INVOICE #:</strong> INV-'.str_pad($tagihan_id, 5, '0', STR_PAD_LEFT).'<br>
                <strong>Tanggal Invoice:</strong> '.date('d/m/Y').'<br>
                <strong>Periode:</strong> '.date('F Y', strtotime($tagihan['periode_bulan'].'-01')).'<br>
                <strong>Status:</strong> '.htmlspecialchars($tagihan['status']).'
            </td>
        </tr>
    </table>

    <table class="table">
        <thead>
            <tr>
                <th width="5%">No</th>
                <th width="15%">No. RM</th>
                <th width="20%">Nama Karyawan</th>
                <th width="15%">Tanggal Periksa</th>
                <th width="25%">Paket/Tindakan</th>
                <th width="20%">Total Biaya</th>
            </tr>
        </thead>
        <tbody>';

$no = 1;
while ($row = $karyawan->fetch_assoc()):
$html .= '
            <tr>
                <td>'.$no++.'</td>
                <td>'.htmlspecialchars($row['no_rkm_medis']).'</td>
                <td>'.htmlspecialchars($row['nm_pasien']).'</td>
                <td>'.date('d/m/Y', strtotime($row['tanggal'])).'</td>
                <td>'.(!empty($row['paket']) ? htmlspecialchars($row['paket']) : htmlspecialchars($row['tindakan'])).'</td>
                <td class="text-right">Rp '.number_format($row['total_harga'], 0, ',', '.').'</td>
            </tr>';
endwhile;

$html .= '
            <tr>
                <td colspan="5" class="text-right"><strong>SUB TOTAL</strong></td>
                <td class="text-right"><strong>Rp '.number_format($total_tagihan, 0, ',', '.').'</strong></td>
            </tr>
            <tr>
                <td colspan="5" class="text-right"><strong>PPN (10%)</strong></td>
                <td class="text-right"><strong>Rp '.number_format($total_tagihan * 0.1, 0, ',', '.').'</strong></td>
            </tr>
            <tr>
                <td colspan="5" class="text-right"><strong>TOTAL TAGIHAN</strong></td>
                <td class="text-right"><strong>Rp '.number_format($total_tagihan * 1.1, 0, ',', '.').'</strong></td>
            </tr>
        </tbody>
    </table>

    <div class="footer">
        <p><strong>Catatan:</strong></p>
        <p>1. Pembayaran dapat dilakukan via transfer ke rekening berikut:</p>
        <p>   Bank Contoh, No. Rek: 1234567890 a.n. Rumah Sakit Contoh</p>
        <p>2. Invoice ini sah tanpa tanda tangan</p>
        <p>3. Harap segera melakukan pembayaran sebelum '.date('d/m/Y', strtotime('+14 days')).'</p>
        
        <div class="signature text-center">
            <p>Hormat kami,</p>
            <br><br><br>
            <p>(__________________________)</p>
            <p>Finance Manager</p>
        </div>
    </div>
</body>
</html>';

$dompdf = new Dompdf();
$dompdf->loadHtml($html);
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();
$dompdf->stream("invoice-perusahaan-{$tagihan_id}.pdf", array("Attachment" => false));
?>
