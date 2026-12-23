<?php
session_start();
require_once '../conf/koneksi.php';

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: tagihan.php");
    exit();
}

$id = (int)$_GET['id'];

// Get invoice data
$query = "SELECT t.*, p.nama_perusahaan 
          FROM tagihan_perusahaan t
          LEFT JOIN perusahaan p ON t.perusahaan = p.kode_perusahaan
          WHERE t.id = ?";
$stmt = $koneksi->prepare($query);
$stmt->bind_param("i", $id);
$stmt->execute();
$invoice = $stmt->get_result()->fetch_assoc();

if (!$invoice) {
    header("Location: tagihan.php");
    exit();
}

// Get invoice items
$query = "SELECT r.id, r.tanggal, pas.nm_pasien, r.total_harga
          FROM registrasi_mcu r
          JOIN pasien pas ON r.no_rkm_medis = pas.no_rkm_medis
          WHERE r.tagihan_perusahaan_id = ?
          ORDER BY r.tanggal";
$stmt = $koneksi->prepare($query);
$stmt->bind_param("i", $id);
$stmt->execute();
$items = $stmt->get_result();

include 'header.php';
?>

<div id="wrapper">
    <?php include 'sidebar.php'; ?>
    
    <div id="content-wrapper" class="d-flex flex-column">
        <div id="content">
            <?php include 'navbar.php'; ?>
            
            <div class="container-fluid">
                <div class="d-sm-flex align-items-center justify-content-between mb-4">
                    <h1 class="h3 mb-0 text-gray-800">Detail Tagihan Perusahaan</h1>
                    <a href="cetak_invoice_perusahaan.php?id=<?= $id ?>" class="d-none d-sm-inline-block btn btn-sm btn-primary shadow-sm" target="_blank">
                        <i class="fas fa-print fa-sm text-white-50"></i> Cetak Invoice
                    </a>
                </div>

                <div class="card shadow mb-4">
                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold text-primary">Informasi Tagihan</h6>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <h5>Bhina Migas Medical Center</h5>
                                    <p>Jln. Diponegoro No.9 Cepu, Blora Jawa Tengah<br>
                                    Email: bhinamigasmedicalcenter@gmail.com</p>
                                </div>
                            </div>
                            <div class="col-md-6 text-right">
                                <div class="mb-3">
                                    <h5>Tagihan #<?= $invoice['id'] ?></h5>
                                    <p>Status: 
                                        <span class="badge badge-<?= $invoice['status'] === 'Lunas' ? 'success' : 'warning' ?>">
                                            <?= $invoice['status'] ?>
                                        </span>
                                    </p>
                                    <p>Tanggal: <?= date('d/m/Y', strtotime($invoice['created_at'])) ?></p>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <h6>Tagihan Kepada:</h6>
                                    <p><strong><?= htmlspecialchars($invoice['nama_perusahaan']) ?></strong></p>
                                </div>
                            </div>
                            <div class="col-md-6 text-right">
                                <div class="mb-3">
                                    <h6>Periode:</h6>
                                    <p><?= date('F Y', strtotime($invoice['periode_bulan'] . '-01')) ?></p>
                                </div>
                            </div>
                        </div>

                        <div class="table-responsive mt-4">
                            <table class="table table-bordered">
                                <thead class="thead-light">
                                    <tr>
                                        <th>No.</th>
                                        <th>Tanggal</th>
                                        <th>Nama Pasien</th>
                                        <th>Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if ($items->num_rows > 0): ?>
                                        <?php $no = 1; $total = 0; ?>
                                        <?php while ($item = $items->fetch_assoc()): ?>
                                            <tr>
                                                <td><?= $no++ ?></td>
                                                <td><?= date('d/m/Y', strtotime($item['tanggal'])) ?></td>
                                                <td><?= htmlspecialchars($item['nm_pasien']) ?></td>
                                                <td>Rp <?= number_format($item['total_harga'], 0, ',', '.') ?></td>
                                            </tr>
                                            <?php $total += $item['total_harga']; ?>
                                        <?php endwhile; ?>
                                        <tr class="table-active">
                                            <td colspan="3" class="text-right"><strong>Total Tagihan</strong></td>
                                            <td><strong>Rp <?= number_format($total, 0, ',', '.') ?></strong></td>
                                        </tr>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="4" class="text-center">Tidak ada data</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="mt-4">
                            <div class="alert alert-info">
                                <h6>Catatan:</h6>
                                <p>Harap melakukan pembayaran sebelum tanggal 10 bulan berikutnya. Pembayaran dapat dilakukan melalui transfer bank atau langsung ke kasir Bhina Migas Medical Center.</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <?php include 'footer.php'; ?>
    </div>
</div>

<?php include 'footer-scripts.php'; ?>
</body>
</html>
