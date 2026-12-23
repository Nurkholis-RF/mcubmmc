<?php
// 1. INITIALIZATION AND SECURITY
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();

// Validate session
if (!isset($_SESSION['user'])) {
    header("Location: ../login.php");
    exit;
}

// Validate role
if ($_SESSION['role'] !== 'perusahaan') {
    header("Location: /unauthorized.php");
    exit;
}

// 2. DATABASE CONNECTION
require_once '../conf/koneksi.php';

// 3. HELPER FUNCTIONS
function formatRupiah($angka) {
    return 'Rp ' . number_format($angka, 0, ',', '.');
}

function getStatusBadge($status) {
    switch ($status) {
        case 'Lunas':
            return '<span class="badge badge-success">Lunas</span>';
        case 'Belum Dibayar':
            return '<span class="badge badge-warning">Belum Dibayar</span>';
        default:
            return '<span class="badge badge-secondary">' . ucfirst($status) . '</span>';
    }
}

// 4. GET COMPANY DATA
 $company_id = $_SESSION['company_id'] ?? 'P001';
 $company_name = $_SESSION['company_name'] ?? 'Perusahaan';

// 5. PROCESS FILTERS - INISIALISASI VARIABEL SEBELUM DIGUNAKAN
 $filter_periode = $_GET['periode'] ?? '';
 $filter_status = $_GET['status'] ?? 'semua';
 $query_conditions = "WHERE perusahaan = ?";
 $query_params = [$company_id]; // KEMBALI KE ASLI: Menggunakan $company_id

// Tambahkan filter periode jika ada
if (!empty($filter_periode)) {
    $query_conditions .= " AND periode_bulan = ?";
    $query_params[] = $filter_periode;
}

// Tambahkan filter status jika dipilih
if ($filter_status !== 'semua') {
    $query_conditions .= " AND status = ?";
    $query_params[] = $filter_status;
}

// 6. GET BILLING DATA
 $bills = [];
 $query = "SELECT 
            id,
            perusahaan,
            periode_bulan,
            total,
            status,
            created_at
          FROM tagihan_perusahaan
          $query_conditions
          ORDER BY periode_bulan DESC, created_at DESC";

 $stmt = $koneksi->prepare($query);
if ($stmt) {
    // Bind parameter dinamis berdasarkan jumlah parameter
    $types = str_repeat('s', count($query_params));
    $stmt->bind_param($types, ...$query_params);
    
    if ($stmt->execute()) {
        $result = $stmt->get_result();
        $bills = $result->fetch_all(MYSQLI_ASSOC);
    } else {
        error_log("Error executing billing query: " . $stmt->error);
    }
    $stmt->close();
} else {
    error_log("Error preparing billing query: " . $koneksi->error);
}

// 7. GET SUMMARY DATA
 $summary = [
    'total_tagihan' => 0,
    'total_lunas' => 0,
    'total_belum_dibayar' => 0
];

 $query_summary = "SELECT 
                    SUM(total) as total_tagihan,
                    SUM(CASE WHEN status = 'Lunas' THEN total ELSE 0 END) as total_lunas,
                    SUM(CASE WHEN status = 'Belum Dibayar' THEN total ELSE 0 END) as total_belum_dibayar
                  FROM tagihan_perusahaan
                  WHERE perusahaan = ?";

 $stmt_summary = $koneksi->prepare($query_summary);
if ($stmt_summary) {
    $stmt_summary->bind_param("s", $company_id); // KEMBALI KE ASLI: Menggunakan $company_id
    if ($stmt_summary->execute()) {
        $result_summary = $stmt_summary->get_result();
        $summary = $result_summary->fetch_assoc();
    }
    $stmt_summary->close();
}

// 8. HTML TEMPLATE INCLUDES - URUTAN YANG BENAR
require_once 'header_perusahaan.php';
require_once 'sidebar_perusahaan.php';
require_once 'navbar_perusahaan.php';
?>

<!-- Begin Page Content -->
<div class="container-fluid">

    <!-- Page Heading -->
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">Manajemen Tagihan Perusahaan</h1>
        <div>
            <span class="mr-3 text-gray-800 font-weight-bold">
                Perusahaan: <?= htmlspecialchars($company_name) ?>
            </span>
        </div>
    </div>

    <!-- Summary Cards -->
    <div class="row mb-4">
        <!-- Total Tagihan Card -->
        <div class="col-xl-4 col-md-6 mb-4">
            <div class="card border-left-primary shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                                Total Tagihan</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?= formatRupiah($summary['total_tagihan'] ?? 0) ?>
                            </div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-file-invoice-dollar fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Lunas Card -->
        <div class="col-xl-4 col-md-6 mb-4">
            <div class="card border-left-success shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-success text-uppercase mb-1">
                                Lunas</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?= formatRupiah($summary['total_lunas'] ?? 0) ?>
                            </div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-check-circle fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Belum Dibayar Card -->
        <div class="col-xl-4 col-md-6 mb-4">
            <div class="card border-left-warning shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">
                                Belum Dibayar</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?= formatRupiah($summary['total_belum_dibayar'] ?? 0) ?>
                            </div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-exclamation-circle fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Filter Section -->
    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">Filter Tagihan</h6>
        </div>
        <div class="card-body">
            <form method="get" action="" class="form-inline">
                <div class="form-group mr-3 mb-2">
                    <label for="periode" class="mr-2">Periode:</label>
                    <input type="month" class="form-control" id="periode" name="periode" 
                           value="<?= htmlspecialchars($filter_periode) ?>">
                </div>
                <div class="form-group mr-3 mb-2">
                    <label for="status" class="mr-2">Status:</label>
                    <select class="form-control" id="status" name="status">
                        <option value="semua" <?= $filter_status == 'semua' ? 'selected' : '' ?>>Semua Status</option>
                        <option value="Lunas" <?= $filter_status == 'Lunas' ? 'selected' : '' ?>>Lunas</option>
                        <option value="Belum Dibayar" <?= $filter_status == 'Belum Dibayar' ? 'selected' : '' ?>>Belum Dibayar</option>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary mb-2">
                    <i class="fas fa-filter"></i> Filter
                </button>
                <a href="tagihan.php" class="btn btn-secondary mb-2 ml-2">
                    <i class="fas fa-sync-alt"></i> Reset
                </a>
            </form>
        </div>
    </div>

    <!-- Billing Table -->
    <div class="card shadow mb-4">
        <div class="card-header py-3 d-flex justify-content-between align-items-center">
            <h6 class="m-0 font-weight-bold text-primary">Daftar Tagihan</h6>
            <div>
                <a href="cetak_tagihan.php?periode=<?= $filter_periode ?>&status=<?= $filter_status ?>" 
                   class="btn btn-success btn-sm" target="_blank">
                    <i class="fas fa-file-pdf"></i> Cetak Laporan
                </a>
            </div>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered" id="dataTable" width="100%" cellspacing="0">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Periode</th>
                            <th>Total Tagihan</th>
                            <th>Status</th>
                            <th>Tanggal Dibuat</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($bills)): ?>
                            <tr>
                                <td colspan="6" class="text-center py-4 text-muted">
                                    <i class="fas fa-clipboard-list fa-2x mb-2"></i>
                                    <p>Tidak ada data tagihan</p>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($bills as $index => $bill): ?>
                            <tr>
                                <td><?= $index + 1 ?></td>
                                <td><?= date('F Y', strtotime($bill['periode_bulan'] . '-01')) ?></td>
                                <td class="text-right"><?= formatRupiah($bill['total']) ?></td>
                                <td><?= getStatusBadge($bill['status']) ?></td>
                                <td><?= date('d/m/Y H:i', strtotime($bill['created_at'])) ?></td>
                                <td>
                                    <div class="btn-group" role="group">
                                        <button type="button" class="btn btn-info btn-sm" data-toggle="modal" data-target="#detailModal<?= $index ?>">
                                            <i class="fas fa-eye"></i> Detail
                                        </button>
                                        
                                        <?php if ($bill['status'] === 'Belum Dibayar'): ?>
                                            <button type="button" class="btn btn-primary btn-sm" data-toggle="modal" data-target="#pembayaranModal<?= $index ?>">
                                                <i class="fas fa-money-bill-wave"></i> Bayar
                                            </button>
                                        <?php endif; ?>
                                        
                                        <a href="cetak_invoice.php?id=<?= $bill['id'] ?>" 
                                           class="btn btn-success btn-sm" 
                                           target="_blank">
                                            <i class="fas fa-print"></i> Invoice
                                        </a>
                                    </div>
                                </td>
                            </tr>
                            
                            <!-- Detail Modal -->
                            <div class="modal fade" id="detailModal<?= $index ?>" tabindex="-1" role="dialog" aria-labelledby="detailModalLabel<?= $index ?>" aria-hidden="true">
                                <div class="modal-dialog modal-lg" role="document">
                                    <div class="modal-content">
                                        <div class="modal-header">
                                            <h5 class="modal-title" id="detailModalLabel<?= $index ?>">Detail Tagihan Periode <?= date('F Y', strtotime($bill['periode_bulan'] . '-01')) ?></h5>
                                            <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                                <span aria-hidden="true">&times;</span>
                                            </button>
                                        </div>
                                        <div class="modal-body">
                                            <div class="row">
                                                <div class="col-md-6">
                                                    <h6>Informasi Tagihan</h6>
                                                    <table class="table table-sm table-borderless">
                                                        <tr>
                                                            <th>Perusahaan</th>
                                                            <td><?= htmlspecialchars($bill['perusahaan']) ?></td>
                                                        </tr>
                                                        <tr>
                                                            <th>Periode</th>
                                                            <td><?= date('F Y', strtotime($bill['periode_bulan'] . '-01')) ?></td>
                                                        </tr>
                                                        <tr>
                                                            <th>Status</th>
                                                            <td><?= getStatusBadge($bill['status']) ?></td>
                                                        </tr>
                                                    </table>
                                                </div>
                                                <div class="col-md-6">
                                                    <h6>Informasi Pembayaran</h6>
                                                    <table class="table table-sm table-borderless">
                                                        <tr>
                                                            <th>Total Tagihan</th>
                                                            <td><?= formatRupiah($bill['total']) ?></td>
                                                        </tr>
                                                        <tr>
                                                            <th>Tanggal Dibuat</th>
                                                            <td><?= date('d F Y H:i', strtotime($bill['created_at'])) ?></td>
                                                        </tr>
                                                    </table>
                                                </div>
                                            </div>
                                            
                                            <h6 class="mt-4">Daftar Pemeriksaan</h6>
                                            <div class="table-responsive">
                                                <table class="table table-sm table-bordered">
                                                    <thead>
                                                        <tr>
                                                            <th>No</th>
                                                            <th>Tanggal</th>
                                                            <th>No. RM</th>
                                                            <th>Nama Pasien</th>
                                                            <th>Biaya</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <?php 
                                                        // --- PERBAIKAN MODAL DETAIL ---
                                                        // Gunakan $company_id dari session untuk memastikan keamanan dan akurasi
                                                        $query_exams = "SELECT 
                                                                            r.tanggal,
                                                                            r.no_rkm_medis,
                                                                            p.nm_pasien,
                                                                            r.total_harga
                                                                          FROM registrasi_mcu r
                                                                          LEFT JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
                                                                          WHERE r.kode_perusahaan = ?
                                                                          AND DATE_FORMAT(r.tanggal, '%Y-%m') = ?
                                                                          ORDER BY r.tanggal";
                                                        
                                                        $stmt_exams = $koneksi->prepare($query_exams);
                                                        if ($stmt_exams) {
                                                            // Gunakan $company_id (session) dan $bill['periode_bulan'] (dari tagihan)
                                                            $stmt_exams->bind_param("ss", $company_id, $bill['periode_bulan']);
                                                            $stmt_exams->execute();
                                                            $exams = $stmt_exams->get_result()->fetch_all(MYSQLI_ASSOC);
                                                            $stmt_exams->close();
                                                            
                                                            if (empty($exams)) {
                                                                echo '<tr><td colspan="5" class="text-center">Tidak ada data pemeriksaan untuk periode ini.</td></tr>';
                                                            } else {
                                                                foreach ($exams as $i => $exam) {
                                                                    echo '<tr>';
                                                                    echo '<td>' . ($i + 1) . '</td>';
                                                                    echo '<td>' . date('d/m/Y', strtotime($exam['tanggal'])) . '</td>';
                                                                    echo '<td>' . htmlspecialchars($exam['no_rkm_medis']) . '</td>';
                                                                    // Gunakan null coalescing operator untuk mencegah error jika nama pasien kosong
                                                                    echo '<td>' . htmlspecialchars($exam['nm_pasien'] ?? 'Tidak diketahui') . '</td>';
                                                                    echo '<td class="text-right">' . formatRupiah($exam['total_harga']) . '</td>';
                                                                    echo '</tr>';
                                                                }
                                                            }
                                                        } else {
                                                            echo '<tr><td colspan="5" class="text-center text-danger">Error: Gagal mengambil data pemeriksaan.</td></tr>';
                                                        }
                                                        ?>
                                                    </tbody>
                                                    <tfoot>
                                                        <tr>
                                                            <th colspan="4" class="text-right">Total</th>
                                                            <th class="text-right"><?= formatRupiah($bill['total']) ?></th>
                                                        </tr>
                                                    </tfoot>
                                                </table>
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-secondary" data-dismiss="modal">Tutup</button>
                                            <a href="cetak_invoice.php?id=<?= $bill['id'] ?>" 
                                               class="btn btn-primary" 
                                               target="_blank">
                                                <i class="fas fa-print"></i> Cetak Invoice
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Pembayaran Modal -->
                            <div class="modal fade" id="pembayaranModal<?= $index ?>" tabindex="-1" role="dialog" aria-labelledby="pembayaranModalLabel<?= $index ?>" aria-hidden="true">
                                <div class="modal-dialog" role="document">
                                    <div class="modal-content">
                                        <form action="proses_pembayaran.php" method="post" enctype="multipart/form-data">
                                            <div class="modal-header">
                                                <h5 class="modal-title" id="pembayaranModalLabel<?= $index ?>">Konfirmasi Pembayaran</h5>
                                                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                                    <span aria-hidden="true">&times;</span>
                                                </button>
                                            </div>
                                            <div class="modal-body">
                                                <input type="hidden" name="tagihan_id" value="<?= $bill['id'] ?>">
                                                <input type="hidden" name="periode_bulan" value="<?= $bill['periode_bulan'] ?>">
                                                <input type="hidden" name="total" value="<?= $bill['total'] ?>">
                                                
                                                <div class="form-group">
                                                    <label for="tanggal_pembayaran">Tanggal Pembayaran</label>
                                                    <input type="date" class="form-control" id="tanggal_pembayaran" 
                                                           name="tanggal_pembayaran" 
                                                           value="<?= date('Y-m-d') ?>" 
                                                           max="<?= date('Y-m-d') ?>" 
                                                           required>
                                                </div>
                                                
                                                <div class="form-group">
                                                    <label for="bukti_pembayaran">Bukti Pembayaran</label>
                                                    <div class="custom-file">
                                                        <input type="file" class="custom-file-input" id="bukti_pembayaran" name="bukti_pembayaran" accept="image/*,.pdf" required>
                                                        <label class="custom-file-label" for="bukti_pembayaran">Pilih file (JPG/PNG/PDF)</label>
                                                    </div>
                                                    <small class="form-text text-muted">
                                                        Unggah bukti transfer atau struk pembayaran
                                                    </small>
                                                </div>
                                                
                                                <div class="alert alert-info mt-3">
                                                    <strong>Total yang harus dibayar:</strong> 
                                                    <?= formatRupiah($bill['total']) ?>
                                                </div>
                                            </div>
                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button>
                                                <button type="submit" class="btn btn-primary">
                                                    <i class="fas fa-check-circle"></i> Konfirmasi Pembayaran
                                                </button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div>
<!-- /.container-fluid -->

<?php require_once 'footer_perusahaan.php'; ?>

<!-- Additional JS -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
// Definisikan bahasa Indonesia secara langsung
var indonesianLanguage = {
    "processing": "Sedang memproses...",
    "lengthMenu": "Tampilkan _MENU_ entri",
    "zeroRecords": "Tidak ditemukan data yang sesuai",
    "info": "Menampilkan _START_ sampai _END_ dari _TOTAL_ entri",
    "infoEmpty": "Menampilkan 0 sampai 0 dari 0 entri",
    "infoFiltered": "(disaring dari _MAX_ entri keseluruhan)",
    "search": "Cari:",
    "paginate": {
        "first": "Pertama",
        "previous": "Sebelumnya",
        "next": "Selanjutnya",
        "last": "Terakhir"
    },
    "aria": {
        "sortAscending": ": aktifkan untuk mengurutkan kolom secara naik",
        "sortDescending": ": aktifkan untuk mengurutkan kolom secara turun"
    }
};

document.addEventListener('DOMContentLoaded', function() {
    // Initialize DataTable
    $('#dataTable').DataTable({
        language: indonesianLanguage,
        dom: '<"top"f>rt<"bottom"lip><"clear">',
        pageLength: 10,
        responsive: true,
        columnDefs: [
            { responsivePriority: 1, targets: 0 }, // No
            { responsivePriority: 2, targets: 1 }, // Periode
            { responsivePriority: 3, targets: 2 }, // Total
            { responsivePriority: 4, targets: 3 }, // Status
            { responsivePriority: 5, targets: -1 } // Aksi
        ]
    });

    // Initialize custom file input
    bsCustomFileInput.init();

    // Custom file input label update
    $('.custom-file-input').on('change', function() {
        var fileName = $(this).val().split('\\').pop();
        $(this).next('.custom-file-label').html(fileName);
    });
});
</script>
