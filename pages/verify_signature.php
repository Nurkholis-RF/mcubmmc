<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

include __DIR__ . '/../conf/koneksi.php';
require_once __DIR__ . '/../phpqrcode/qrlib.php';

if (!isset($_GET['hash'])) {
    die('Hash tanda tangan tidak ditemukan');
}

$hash = $_GET['hash'];

// Query database untuk memverifikasi hash
$query = $koneksi->prepare("SELECT s.*, d.nama as nama_dokter, d.sip, p.nm_pasien, p.no_rkm_medis 
                           FROM spirometri s
                           JOIN dokter d ON s.dokter_id = d.id
                           JOIN pasien p ON s.no_rkm_medis = p.no_rkm_medis
                           WHERE s.signature_hash = ?");
$query->bind_param("s", $hash);
$query->execute();
$result = $query->get_result();
$data = $result->fetch_assoc();

if (!$data) {
    die('Tanda tangan tidak valid atau tidak ditemukan');
}

// Verifikasi hash
$expectedHash = md5($data['nama_dokter'].$data['sip'].$data['no_rkm_medis'].strtotime($data['signature_timestamp']));

if ($hash !== $expectedHash) {
    die('Tanda tangan tidak valid');
}

?>
<!DOCTYPE html>
<html>
<head>
    <title>Verifikasi Tanda Tangan Digital</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; }
        .container { max-width: 800px; margin: 0 auto; }
        .valid { color: green; }
        .invalid { color: red; }
        .signature-info { margin-top: 20px; padding: 15px; border: 1px solid #ddd; }
    </style>
</head>
<body>
    <div class="container">
        <h1>Verifikasi Tanda Tangan Digital</h1>
        
        <div class="signature-info">
            <h2 class="valid">Tanda Tangan Valid</h2>
            <p><strong>Dokter:</strong> <?= htmlspecialchars($data['nama_dokter']) ?></p>
            <p><strong>SIP:</strong> <?= htmlspecialchars($data['sip']) ?></p>
            <p><strong>Pasien:</strong> <?= htmlspecialchars($data['nm_pasien']) ?></p>
            <p><strong>No. RM:</strong> <?= htmlspecialchars($data['no_rkm_medis']) ?></p>
            <p><strong>Tanggal Pemeriksaan:</strong> <?= date('d-m-Y', strtotime($data['tanggal_periksa'])) ?></p>
            <p><strong>Waktu Tanda Tangan:</strong> <?= date('d-m-Y H:i:s', strtotime($data['signature_timestamp'])) ?></p>
        </div>
        
        <p style="margin-top: 20px;">
            <a href="javascript:history.back()">Kembali</a>
        </p>
    </div>
</body>
</html>
