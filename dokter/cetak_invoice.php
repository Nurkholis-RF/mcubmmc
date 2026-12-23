<?php
include '../conf/koneksi.php';

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    die("ID tagihan tidak valid.");
}
$id = intval($_GET['id']);

// Ambil data tagihan
$tagihan = $koneksi->query("SELECT * FROM tagihan_perusahaan WHERE id = $id")->fetch_assoc();
if (!$tagihan) die("Tagihan tidak ditemukan.");

// Ambil data pasien registrasi yang termasuk tagihan ini
$pasien = $koneksi->query("SELECT r.*, p.nm_pasien FROM registrasi_mcu r JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis WHERE r.tagihan_perusahaan_id = $id ORDER BY r.tanggal ASC");

// Tandai sebagai lunas jika belum
if ($tagihan['status'] != 'Lunas') {
    $koneksi->query("UPDATE tagihan_perusahaan SET status='Lunas' WHERE id = $id");
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Invoice Tagihan Perusahaan</title>
    <style>
        body { font-family: Arial, sans-serif; padding: 40px; }
        table { border-collapse: collapse; width: 100%; margin-top: 20px; }
        th, td { border: 1px solid #333; padding: 8px; text-align: left; }
        th { background-color: #eee; }
        h2, h4 { margin: 0; padding: 0; }
        .header { margin-bottom: 20px; }
    </style>
</head>
<body onload="window.print()">
<div class="header">
    <h2>INVOICE TAGIHAN PERUSAHAAN</h2>
    <h4>Perusahaan: <?= htmlspecialchars($tagihan['perusahaan']) ?></h4>
    <h4>Periode: <?= $tagihan['periode_bulan'] ?></h4>
    <h4>Status: <?= $tagihan['status'] ?></h4>
</div>

<table>
    <thead>
        <tr>
            <th>No</th>
            <th>No RM</th>
            <th>Nama Pasien</th>
            <th>Tanggal MCU</th>
            <th>Total</th>
        </tr>
    </thead>
    <tbody>
        <?php
        $no = 1; $grand = 0;
        while ($row = $pasien->fetch_assoc()):
            $grand += $row['total_harga'];
        ?>
        <tr>
            <td><?= $no++ ?></td>
            <td><?= $row['no_rkm_medis'] ?></td>
            <td><?= $row['nm_pasien'] ?></td>
            <td><?= $row['tanggal'] ?></td>
            <td>Rp <?= number_format($row['total_harga']) ?></td>
        </tr>
        <?php endwhile; ?>
        <tr>
            <th colspan="4">Total</th>
            <th>Rp <?= number_format($grand) ?></th>
        </tr>
    </tbody>
</table>

<p style="margin-top: 50px;">Tanggal Cetak: <?= date('Y-m-d') ?></p>
</body>
</html>

