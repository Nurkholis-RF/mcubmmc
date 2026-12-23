<?php
// =============================================================================
// PASIEN MCU TERDAFTAR - SISTEM MCU
// =============================================================================
// WAJIB: Set judul halaman SEBELUM include header
$page_title = "Pasien MCU Terdaftar";

// 1. INISIALISASI & KEAMANAN
// =============================================================================

// Setting keamanan dasar session
ini_set('session.cookie_httponly', 1); // Mencegah XSS
ini_set('session.use_only_cookies', 1); // Hanya gunakan cookies

// Start session
session_start();

// Cek login dan role
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// Ambil data admin
$admin_data = $_SESSION['user'];
$admin_nama = $admin_data['nama'] ?? 'Administrator';

// =============================================================================
// 2. KONEKSI DATABASE
// =============================================================================

include '../conf/koneksi.php';

// Verify database connection
if ($koneksi->connect_error) {
    die("Database Error: " . $koneksi->connect_error);
}

// Set charset to prevent encoding issues
$koneksi->set_charset("utf8mb4");

// =============================================================================
// 3. INISIALISASI VARIABEL
// =============================================================================

// Initialize notification variables
$sukses_simpan = false;
$error_msg = '';

if (isset($_SESSION['sukses'])) {
    $sukses_simpan = true;
    unset($_SESSION['sukses']);
}

if (isset($_SESSION['error'])) {
    $error_msg = $_SESSION['error'];
    unset($_SESSION['error']);
}

// =============================================================================
// 4. HANDLE EXPORT FUNCTIONS
// =============================================================================

if (isset($_GET['export'])) {
    $export_type = $_GET['export'];
    
    // Gunakan filter yang sama dengan tampilan
    $search = isset($_GET['search']) ? trim($_GET['search']) : '';
    $status_filter = isset($_GET['status_filter']) ? $_GET['status_filter'] : 'all';
    $pembiayaan_filter = isset($_GET['pembiayaan_filter']) ? $_GET['pembiayaan_filter'] : 'all';
    
    // Query untuk mendapatkan data export
    $export_query = "SELECT r.*, p.nm_pasien, p.no_ktp, p.no_tlp, p.jk, p.perusahaan_pasien, 
                     pr.nama_perusahaan, d.nama AS nm_dokter, pk.nama_paket, pk.harga AS harga_paket,
                     tm.status AS status_mandiri, tp.status AS status_perusahaan
              FROM registrasi_mcu r
              LEFT JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
              LEFT JOIN perusahaan pr ON p.perusahaan_pasien = pr.kode_perusahaan
              LEFT JOIN dokter d ON r.dokter_nik = d.nik
              LEFT JOIN paket pk ON r.paket_id = pk.id
              LEFT JOIN tagihan_mandiri tm ON r.tagihan_mandiri_id = tm.id
              LEFT JOIN tagihan_perusahaan tp ON r.tagihan_perusahaan_id = tp.id
              WHERE 1=1";

    // Add search conditions
    if (!empty($search)) {
        $export_query .= " AND (r.no_rkm_medis LIKE '%$search%' 
                    OR p.nm_pasien LIKE '%$search%' 
                    OR p.no_ktp LIKE '%$search%'
                    OR p.no_tlp LIKE '%$search%'
                    OR pr.nama_perusahaan LIKE '%$search%'
                    OR p.perusahaan_pasien LIKE '%$search%')";
    }

    // Payment status filter
    if ($status_filter !== 'all') {
        if ($status_filter === 'Lunas') {
            $export_query .= " AND ((r.jenis_pembiayaan = 'Perusahaan' AND tp.status = 'Lunas') 
                      OR (r.jenis_pembiayaan = 'Mandiri' AND tm.status = 'Lunas'))";
        } else {
            $export_query .= " AND ((r.jenis_pembiayaan = 'Perusahaan' AND (tp.status IS NULL OR tp.status != 'Lunas')) 
                      OR (r.jenis_pembiayaan = 'Mandiri' AND (tm.status IS NULL OR tm.status != 'Lunas')))";
        }
    }

    // Financing type filter
    if ($pembiayaan_filter !== 'all') {
        $export_query .= " AND r.jenis_pembiayaan = '$pembiayaan_filter'";
    }

    $export_query .= " ORDER BY r.tanggal DESC, r.created_at DESC";
    $export_result = $koneksi->query($export_query);
    
    if ($export_type === 'excel') {
        // Export to Excel
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment; filename="pasien_mcu_terdaftar_' . date('Y-m-d') . '.xls"');
        
        echo '<table border="1">';
        echo '<tr>';
        echo '<th colspan="10" style="background-color: #2E86C1; color: white; font-size: 16px; padding: 10px;">DATA PASIEN MCU TERDAFTAR</th>';
        echo '</tr>';
        echo '<tr>';
        echo '<th>No</th>';
        echo '<th>Tanggal</th>';
        echo '<th>No RM</th>';
        echo '<th>Nama Pasien</th>';
        echo '<th>No. KTP</th>';
        echo '<th>Perusahaan</th>';
        echo '<th>Total</th>';
        echo '<th>Jenis Pembiayaan</th>';
        echo '<th>Status</th>';
        echo '<th>Dokter Pemeriksa</th>';
        echo '</tr>';
        
        $no = 1;
        while ($row = $export_result->fetch_assoc()) {
            $status_pembayaran = ($row['jenis_pembiayaan'] === 'Perusahaan' && isset($row['status_perusahaan'])) 
                ? $row['status_perusahaan'] 
                : (($row['jenis_pembiayaan'] === 'Mandiri' && isset($row['status_mandiri'])) 
                    ? $row['status_mandiri'] 
                    : 'Belum Dibayar');
            
            echo '<tr>';
            echo '<td>' . $no++ . '</td>';
            echo '<td>' . date('d/m/Y', strtotime($row['tanggal'])) . '</td>';
            echo '<td>' . $row['no_rkm_medis'] . '</td>';
            echo '<td>' . $row['nm_pasien'] . '</td>';
            echo '<td>' . ($row['no_ktp'] ?: '-') . '</td>';
            echo '<td>' . ($row['nama_perusahaan'] ?: ($row['perusahaan_pasien'] ?: '-')) . '</td>';
            echo '<td>Rp ' . number_format($row['total_harga'], 0, ',', '.') . '</td>';
            echo '<td>' . $row['jenis_pembiayaan'] . '</td>';
            echo '<td>' . $status_pembayaran . '</td>';
            echo '<td>' . ($row['nm_dokter'] ?: '-') . '</td>';
            echo '</tr>';
        }
        
        echo '</table>';
        exit;
        
    } elseif ($export_type === 'pdf') {
        // Export to PDF
        require_once('../lib/tcpdf/tcpdf.php');
        
        // Create new PDF document
        $pdf = new TCPDF('L', 'mm', 'A4', true, 'UTF-8', false);
        
        // Set document information
        $pdf->SetCreator('Sistem MCU');
        $pdf->SetAuthor('Sistem MCU');
        $pdf->SetTitle('Data Pasien MCU Terdaftar');
        $pdf->SetSubject('Data Pasien MCU');
        
        // Remove default header/footer
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        
        // Set margins
        $pdf->SetMargins(10, 10, 10);
        $pdf->SetAutoPageBreak(TRUE, 10);
        
        // Add a page
        $pdf->AddPage();
        
        // Set font
        $pdf->SetFont('helvetica', '', 10);
        
        // Title
        $pdf->SetFont('helvetica', 'B', 14);
        $pdf->Cell(0, 10, 'DATA PASIEN MCU TERDAFTAR', 0, 1, 'C');
        $pdf->SetFont('helvetica', '', 10);
        $pdf->Cell(0, 5, 'Tanggal Export: ' . date('d/m/Y H:i:s'), 0, 1, 'C');
        $pdf->Ln(5);
        
        // Filter info
        $filter_info = 'Filter: ';
        $filters = [];
        if ($search) $filters[] = 'Pencarian: ' . $search;
        if ($status_filter !== 'all') $filters[] = 'Status: ' . $status_filter;
        if ($pembiayaan_filter !== 'all') $filters[] = 'Pembiayaan: ' . $pembiayaan_filter;
        
        if (!empty($filters)) {
            $pdf->Cell(0, 5, $filter_info . implode(', ', $filters), 0, 1);
            $pdf->Ln(3);
        }
        
        // Create table header
        $header = array('No', 'Tanggal', 'No RM', 'Nama Pasien', 'No. KTP', 'Perusahaan', 'Total', 'Jenis Pembiayaan', 'Status', 'Dokter');
        $widths = array(10, 20, 25, 45, 35, 40, 30, 25, 25, 40);
        
        // Set header style
        $pdf->SetFillColor(46, 134, 193);
        $pdf->SetTextColor(255);
        $pdf->SetFont('helvetica', 'B', 9);
        
        // Print header
        for ($i = 0; $i < count($header); $i++) {
            $pdf->Cell($widths[$i], 7, $header[$i], 1, 0, 'C', true);
        }
        $pdf->Ln();
        
        // Reset font and color for data
        $pdf->SetFont('helvetica', '', 8);
        $pdf->SetTextColor(0);
        $pdf->SetFillColor(255);
        
        // Print data
        $no = 1;
        $fill = false;
        while ($row = $export_result->fetch_assoc()) {
            $status_pembayaran = ($row['jenis_pembiayaan'] === 'Perusahaan' && isset($row['status_perusahaan'])) 
                ? $row['status_perusahaan'] 
                : (($row['jenis_pembiayaan'] === 'Mandiri' && isset($row['status_mandiri'])) 
                    ? $row['status_mandiri'] 
                    : 'Belum Dibayar');
            
            $pdf->Cell($widths[0], 6, $no++, 'LR', 0, 'C', $fill);
            $pdf->Cell($widths[1], 6, date('d/m/Y', strtotime($row['tanggal'])), 'LR', 0, 'C', $fill);
            $pdf->Cell($widths[2], 6, $row['no_rkm_medis'], 'LR', 0, 'C', $fill);
            $pdf->Cell($widths[3], 6, substr($row['nm_pasien'], 0, 25), 'LR', 0, 'L', $fill);
            $pdf->Cell($widths[4], 6, $row['no_ktp'] ?: '-', 'LR', 0, 'C', $fill);
            $pdf->Cell($widths[5], 6, substr(($row['nama_perusahaan'] ?: ($row['perusahaan_pasien'] ?: '-')), 0, 25), 'LR', 0, 'L', $fill);
            $pdf->Cell($widths[6], 6, 'Rp ' . number_format($row['total_harga'], 0, ',', '.'), 'LR', 0, 'R', $fill);
            $pdf->Cell($widths[7], 6, $row['jenis_pembiayaan'], 'LR', 0, 'C', $fill);
            $pdf->Cell($widths[8], 6, $status_pembayaran, 'LR', 0, 'C', $fill);
            $pdf->Cell($widths[9], 6, substr($row['nm_dokter'] ?: '-', 0, 25), 'LR', 0, 'L', $fill);
            $pdf->Ln();
            
            $fill = !$fill;
        }
        
        // Closing line
        $pdf->Cell(array_sum($widths), 0, '', 'T');
        
        // Total record
        $pdf->Ln(5);
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(0, 6, 'Total Data: ' . $export_result->num_rows . ' pasien', 0, 1);
        
        // Output PDF
        $pdf->Output('pasien_mcu_terdaftar_' . date('Y-m-d') . '.pdf', 'D');
        exit;
    }
}

// =============================================================================
// 5. PROSES ACTIONS (DELETE & UPDATE)
// =============================================================================

// Process delete action
if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])) {
    $id = (int)$_GET['id'];
    
    // Start transaction
    $koneksi->begin_transaction();
    
    try {
        // Hapus data dari tabel terkait terlebih dahulu
        $tables_to_delete = [
            'audiometri',
            'cardiovascular_scores', 
            'detail_registrasi_mcu',
            'ekg',
            'hasil_laboratorium',
            'napfa_results',
            'radiologi',
            'resume_medis',
            'sdsk',
            'soap',
            'spirometri',
            'srq20',
            'srq29',
            'treadmill'
        ];
        
        foreach ($tables_to_delete as $table) {
            try {
                $delete_query = "DELETE FROM $table WHERE registrasi_mcu_id = ?";
                if ($delete_stmt = $koneksi->prepare($delete_query)) {
                    $delete_stmt->bind_param("i", $id);
                    $delete_stmt->execute();
                    $delete_stmt->close();
                }
            } catch (Exception $e) {
                continue;
            }
        }
        
        // Delete main record
        $delete_query = "DELETE FROM registrasi_mcu WHERE id = ?";
        $delete_stmt = $koneksi->prepare($delete_query);
        $delete_stmt->bind_param("i", $id);
        $delete_stmt->execute();
        
        // Commit transaction
        $koneksi->commit();
        
        $_SESSION['sukses'] = "Data pasien MCU berhasil dihapus";
        header("Location: pasien_mcu_terdaftar.php");
        exit;
        
    } catch (Exception $e) {
        $koneksi->rollback();
        $_SESSION['error'] = "Gagal menghapus data: " . $e->getMessage();
        header("Location: pasien_mcu_terdaftar.php");
        exit;
    }
}

// =============================================================================
// 6. PAGINATION & FILTERING
// =============================================================================

// Process search and filters
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$status_filter = isset($_GET['status_filter']) ? $_GET['status_filter'] : 'all';
$pembiayaan_filter = isset($_GET['pembiayaan_filter']) ? $_GET['pembiayaan_filter'] : 'all';

// Pagination settings
$per_page = 20;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($page < 1) $page = 1;
$offset = ($page - 1) * $per_page;

// Base query for MCU registration data
$query = "SELECT SQL_CALC_FOUND_ROWS r.*, p.nm_pasien, p.no_ktp, p.no_tlp, p.jk, p.perusahaan_pasien, 
                 pr.nama_perusahaan, d.nama AS nm_dokter, pk.nama_paket, pk.harga AS harga_paket,
                 tm.status AS status_mandiri, tp.status AS status_perusahaan
          FROM registrasi_mcu r
          LEFT JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
          LEFT JOIN perusahaan pr ON p.perusahaan_pasien = pr.kode_perusahaan
          LEFT JOIN dokter d ON r.dokter_nik = d.nik
          LEFT JOIN paket pk ON r.paket_id = pk.id
          LEFT JOIN tagihan_mandiri tm ON r.tagihan_mandiri_id = tm.id
          LEFT JOIN tagihan_perusahaan tp ON r.tagihan_perusahaan_id = tp.id
          WHERE 1=1";

// Add search conditions
if (!empty($search)) {
    $query .= " AND (r.no_rkm_medis LIKE '%$search%' 
                OR p.nm_pasien LIKE '%$search%' 
                OR p.no_ktp LIKE '%$search%'
                OR p.no_tlp LIKE '%$search%'
                OR pr.nama_perusahaan LIKE '%$search%'
                OR p.perusahaan_pasien LIKE '%$search%')";
}

// Payment status filter
if ($status_filter !== 'all') {
    if ($status_filter === 'Lunas') {
        $query .= " AND ((r.jenis_pembiayaan = 'Perusahaan' AND tp.status = 'Lunas') 
                  OR (r.jenis_pembiayaan = 'Mandiri' AND tm.status = 'Lunas'))";
    } else {
        $query .= " AND ((r.jenis_pembiayaan = 'Perusahaan' AND (tp.status IS NULL OR tp.status != 'Lunas')) 
                  OR (r.jenis_pembiayaan = 'Mandiri' AND (tm.status IS NULL OR tm.status != 'Lunas')))";
    }
}

// Financing type filter
if ($pembiayaan_filter !== 'all') {
    $query .= " AND r.jenis_pembiayaan = '$pembiayaan_filter'";
}

$query .= " ORDER BY r.tanggal DESC, r.created_at DESC LIMIT $offset, $per_page";
$result = $koneksi->query($query);

if ($result === false) {
    die("Query error: " . $koneksi->error);
}

// Get total rows
$total_rows_result = $koneksi->query("SELECT FOUND_ROWS() AS total");
$total_rows = $total_rows_result->fetch_assoc()['total'];
$total_pages = ceil($total_rows / $per_page);

// =============================================================================
// 7. FUNGSI PEMBANTU
// =============================================================================

// Function to get payment status
function getStatusPembayaran($row) {
    if ($row['jenis_pembiayaan'] === 'Perusahaan' && isset($row['status_perusahaan'])) {
        return $row['status_perusahaan'];
    } elseif ($row['jenis_pembiayaan'] === 'Mandiri' && isset($row['status_mandiri'])) {
        return $row['status_mandiri'];
    }
    return 'Belum Dibayar';
}

// Function to get pemeriksaan details
function getPemeriksaanDetails($koneksi, $registrasiId) {
    $checkQuery = "SELECT paket_id, tindakan_ids FROM registrasi_mcu WHERE id = ?";
    $checkStmt = $koneksi->prepare($checkQuery);
    $checkStmt->bind_param("i", $registrasiId);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();
    
    if ($checkResult->num_rows === 0) {
        return [];
    }
    
    $registrationData = $checkResult->fetch_assoc();
    $paketId = $registrationData['paket_id'];
    $tindakanIds = $registrationData['tindakan_ids'];
    
    $pemeriksaan = [];
    
    if (!empty($paketId)) {
        $query = "SELECT 
                    t.nama_tindakan AS nama_pemeriksaan,
                    t.harga
                  FROM paket_detail pd
                  JOIN tindakan t ON pd.tindakan_id = t.id
                  WHERE pd.paket_id = ?
                  ORDER BY t.nama_tindakan";
        
        $stmt = $koneksi->prepare($query);
        $stmt->bind_param("i", $paketId);
        $stmt->execute();
        $result = $stmt->get_result();
        
        while ($row = $result->fetch_assoc()) {
            $pemeriksaan[] = $row;
        }
    } 
    else if (!empty($tindakanIds)) {
        $idsArray = explode(',', $tindakanIds);
        $placeholders = implode(',', array_fill(0, count($idsArray), '?'));
        
        $query = "SELECT 
                    nama_tindakan AS nama_pemeriksaan,
                    harga
                  FROM tindakan 
                  WHERE id IN ($placeholders)
                  ORDER BY nama_tindakan";
        
        $stmt = $koneksi->prepare($query);
        
        $types = str_repeat('i', count($idsArray));
        $stmt->bind_param($types, ...$idsArray);
        
        $stmt->execute();
        $result = $stmt->get_result();
        
        while ($row = $result->fetch_assoc()) {
            $pemeriksaan[] = $row;
        }
    }
    
    return $pemeriksaan;
}

// =============================================================================
// 8. INCLUDE KOMPONEN LAYOUT
// =============================================================================

// WAJIB: Include header SETELAH $page_title
include 'header.php';
?>

<?php
// WAJIB: Sidebar langsung setelah header
include 'sidebar.php';
?>

<!-- Content Wrapper -->
<div id="content-wrapper" class="d-flex flex-column">
    <!-- Main Content -->
    <div id="content">
        <?php
        // WAJIB: Navbar dalam <div id="content">
        include 'navbar.php';
        ?>
        
        <!-- Begin Page Content -->
        <div class="container-fluid">

            <!-- Page Heading -->
            <div class="d-sm-flex align-items-center justify-content-between mb-4">
                <h1 class="h3 mb-0 text-gray-800"><?php echo $page_title; ?></h1>
                <div>
                    <div class="btn-group export-btn-group">
                        <button type="button" class="btn btn-success btn-sm dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                            <i class="fas fa-file-export"></i> Export
                        </button>
                        <div class="dropdown-menu dropdown-menu-right">
                            <a class="dropdown-item" href="?export=excel&status_filter=<?= htmlspecialchars($status_filter) ?>&pembiayaan_filter=<?= htmlspecialchars($pembiayaan_filter) ?>&search=<?= htmlspecialchars($search) ?>">
                                <i class="fas fa-file-excel text-success"></i> Excel
                            </a>
                            <a class="dropdown-item" href="?export=pdf&status_filter=<?= htmlspecialchars($status_filter) ?>&pembiayaan_filter=<?= htmlspecialchars($pembiayaan_filter) ?>&search=<?= htmlspecialchars($search) ?>">
                                <i class="fas fa-file-pdf text-danger"></i> PDF
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Notification Container -->
            <div class="notification-container">
                <?php if ($error_msg): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <i class="fas fa-exclamation-circle mr-2"></i> <?= htmlspecialchars($error_msg) ?>
                        <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                <?php elseif ($sukses_simpan): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <i class="fas fa-check-circle mr-2"></i> Operasi berhasil dilakukan.
                        <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Main Content -->
            <div class="row">
                <div class="col-lg-12">
                    <div class="card shadow mb-4">
                        <div class="card-header py-3 bg-primary text-white">
                            <h6 class="m-0 font-weight-bold"><i class="fas fa-list mr-2"></i>Daftar Pasien MCU</h6>
                        </div>
                        <div class="card-body">
                            <!-- Filter Section -->
                            <form method="get" action="" id="filterForm" class="mb-4">
                                <div class="form-row">
                                    <div class="form-group col-md-3">
                                        <label for="status_filter">Status Pembayaran</label>
                                        <select name="status_filter" class="form-control form-control-sm">
                                            <option value="all" <?= $status_filter === 'all' ? 'selected' : '' ?>>Semua Status</option>
                                            <option value="Lunas" <?= $status_filter === 'Lunas' ? 'selected' : '' ?>>Lunas</option>
                                            <option value="Belum" <?= $status_filter === 'Belum' ? 'selected' : '' ?>>Belum Lunas</option>
                                        </select>
                                    </div>
                                    <div class="form-group col-md-3">
                                        <label for="pembiayaan_filter">Jenis Pembiayaan</label>
                                        <select name="pembiayaan_filter" class="form-control form-control-sm">
                                            <option value="all" <?= $pembiayaan_filter === 'all' ? 'selected' : '' ?>>Semua Jenis</option>
                                            <option value="Perusahaan" <?= $pembiayaan_filter === 'Perusahaan' ? 'selected' : '' ?>>Perusahaan</option>
                                            <option value="Mandiri" <?= $pembiayaan_filter === 'Mandiri' ? 'selected' : '' ?>>Mandiri</option>
                                        </select>
                                    </div>
                                    <div class="form-group col-md-6">
                                        <label for="search">Cari Pasien</label>
                                        <div class="input-group">
                                            <input type="text" name="search" class="form-control form-control-sm" id="searchInput"
                                                   placeholder="Cari berdasarkan No RM, Nama, KTP, Telpon atau Perusahaan..." 
                                                   value="<?= htmlspecialchars($search) ?>">
                                            <div class="input-group-append">
                                                <button class="btn btn-sm btn-secondary" type="button" id="resetSearch">
                                                    <i class="fas fa-undo"></i> Reset
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </form>
                            
                            <!-- Table Section -->
                            <div class="table-responsive">
                                <table class="table table-bordered table-hover table-pasien" width="100%" cellspacing="0">
                                    <thead class="thead-light">
                                        <tr>
                                            <th width="5%">No</th>
                                            <th width="10%">Tanggal</th>
                                            <th width="10%">No RM</th>
                                            <th width="15%">Nama Pasien</th>
                                            <th width="12%">No. KTP</th>
                                            <th width="15%">Perusahaan</th>
                                            <th width="10%">Total</th>
                                            <th width="10%">Jenis Pembiayaan</th>
                                            <th width="10%">Status</th>
                                            <th width="18%">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if ($result->num_rows > 0): ?>
                                            <?php $no = $offset + 1; ?>
                                            <?php while ($row = $result->fetch_assoc()): ?>
                                                <?php 
                                                $status_pembayaran = getStatusPembayaran($row);
                                                $badge_class = ($status_pembayaran === 'Lunas') ? 'badge-success' : 'badge-warning';
                                                $pemeriksaan_details = getPemeriksaanDetails($koneksi, $row['id']);
                                                $total_pemeriksaan = 0;
                                                foreach ($pemeriksaan_details as $p) {
                                                    $total_pemeriksaan += $p['harga'];
                                                }
                                                
                                                $financing_badge_class = ($row['jenis_pembiayaan'] === 'Mandiri') ? 'badge-mandiri' : 'badge-perusahaan';
                                                ?>
                                                <tr data-id="<?= $row['id'] ?>">
                                                    <td><?= $no++ ?></td>
                                                    <td><?= date('d/m/Y', strtotime($row['tanggal'])) ?></td>
                                                    <td><?= htmlspecialchars($row['no_rkm_medis']) ?></td>
                                                    <td><?= htmlspecialchars($row['nm_pasien']) ?></td>
                                                    <td><?= !empty($row['no_ktp']) ? htmlspecialchars($row['no_ktp']) : '-' ?></td>
                                                    <td>
                                                        <?= !empty($row['nama_perusahaan']) ? htmlspecialchars($row['nama_perusahaan']) : 
                                                           (!empty($row['perusahaan_pasien']) ? htmlspecialchars($row['perusahaan_pasien']) : '-') ?>
                                                    </td>
                                                    <td>Rp <?= number_format($row['total_harga'], 0, ',', '.') ?></td>
                                                    <td>
                                                        <span class="badge <?= $financing_badge_class ?>">
                                                            <?= htmlspecialchars($row['jenis_pembiayaan']) ?>
                                                        </span>
                                                    </td>
                                                    <td>
                                                        <span class="badge <?= $badge_class ?>">
                                                            <?= htmlspecialchars($status_pembayaran) ?>
                                                        </span>
                                                    </td>
                                                    <td>
                                                        <?php if ($status_pembayaran !== 'Lunas'): ?>
                                                            <a href="edit_pemeriksaan_mcu.php?id=<?= $row['id'] ?>" 
                                                               class="btn btn-sm btn-primary" title="Edit Pemeriksaan">
                                                                <i class="fas fa-edit"></i>
                                                            </a>
                                                        <?php endif; ?>
                                                        
                                                        <a href="cetak_kartu_pasien.php?registrasi_mcu_id=<?= $row['id'] ?>" 
                                                           class="btn btn-sm btn-info" title="Cetak Kartu MCU" target="_blank">
                                                            <i class="fas fa-print"></i>
                                                        </a>
                                                        <a href="cetak_barcode_perawatan.php?registrasi_mcu_id=<?= $row['id'] ?>" 
                                                           class="btn btn-sm btn-warning" title="Cetak Barcode" target="_blank">
                                                            <i class="fas fa-barcode"></i>
                                                        </a>
                                                        
                                                        <!-- Tombol Hapus -->
                                                        <a href="#" class="btn btn-sm btn-danger confirm-delete" 
                                                           data-name="<?= htmlspecialchars($row['nm_pasien']) ?>"
                                                           data-href="?action=delete&id=<?= $row['id'] ?>&search=<?= htmlspecialchars($search) ?>&status_filter=<?= htmlspecialchars($status_filter) ?>&pembiayaan_filter=<?= htmlspecialchars($pembiayaan_filter) ?>"
                                                           title="Hapus Data">
                                                            <i class="fas fa-trash"></i>
                                                        </a>
                                                    </td>
                                                </tr>

                                                <!-- Detail Row menggunakan Bootstrap Accordion -->
                                                <tr>
                                                    <td colspan="10" class="p-0">
                                                        <div class="accordion mb-2" id="accordion<?= $row['id'] ?>">
                                                            <div class="card">
                                                                <div class="card-header p-0" id="heading<?= $row['id'] ?>">
                                                                    <button class="btn btn-link btn-block text-left text-dark" type="button" 
                                                                            data-toggle="collapse" data-target="#collapse<?= $row['id'] ?>" 
                                                                            aria-expanded="false" aria-controls="collapse<?= $row['id'] ?>">
                                                                        <i class="fas fa-chevron-down mr-2"></i>
                                                                        <strong>Detail Pemeriksaan</strong>
                                                                        <span class="ml-2 badge badge-light"><?= count($pemeriksaan_details) ?> item</span>
                                                                    </button>
                                                                </div>
                                                                <div id="collapse<?= $row['id'] ?>" class="collapse" 
                                                                     aria-labelledby="heading<?= $row['id'] ?>" data-parent="#accordion<?= $row['id'] ?>">
                                                                    <div class="card-body">
                                                                        <?php if (!empty($pemeriksaan_details)): ?>
                                                                            <?php foreach ($pemeriksaan_details as $p): ?>
                                                                                <div class="d-flex justify-content-between py-2 border-bottom">
                                                                                    <span><?= htmlspecialchars($p['nama_pemeriksaan']) ?></span>
                                                                                    <span>Rp <?= number_format($p['harga'], 0, ',', '.') ?></span>
                                                                                </div>
                                                                            <?php endforeach; ?>
                                                                            <div class="d-flex justify-content-between py-2 mt-2 font-weight-bold">
                                                                                <span>Total Pemeriksaan</span>
                                                                                <span>Rp <?= number_format($total_pemeriksaan, 0, ',', '.') ?></span>
                                                                            </div>
                                                                        <?php else: ?>
                                                                            <p class="text-muted">Tidak ada data pemeriksaan</p>
                                                                        <?php endif; ?>
                                                                        
                                                                        <div class="row mt-3">
                                                                            <div class="col-md-4">
                                                                                <small class="text-muted d-block">Dokter Pemeriksa</small>
                                                                                <span><?= htmlspecialchars($row['nm_dokter'] ?? '-') ?></span>
                                                                            </div>
                                                                            <div class="col-md-4">
                                                                                <small class="text-muted d-block">Paket MCU</small>
                                                                                <span><?= htmlspecialchars($row['nama_paket'] ?? '-') ?></span>
                                                                            </div>
                                                                            <div class="col-md-4">
                                                                                <small class="text-muted d-block">Jenis Pembiayaan</small>
                                                                                <span class="badge <?= $financing_badge_class ?>">
                                                                                    <?= htmlspecialchars($row['jenis_pembiayaan']) ?>
                                                                                </span>
                                                                            </div>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php endwhile; ?>
                                        <?php else: ?>
                                            <tr>
                                                <td colspan="10" class="text-center py-4">
                                                    <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                                                    <p class="text-muted">Tidak ada data registrasi MCU ditemukan</p>
                                                </td>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                                
                                <!-- Pagination -->
                                <?php if ($total_pages > 1): ?>
                                <nav aria-label="Page navigation">
                                    <ul class="pagination justify-content-center">
                                        <?php if ($page > 1): ?>
                                            <li class="page-item">
                                                <a class="page-link" href="?page=<?= $page-1 ?>&search=<?= htmlspecialchars($search) ?>&status_filter=<?= htmlspecialchars($status_filter) ?>&pembiayaan_filter=<?= htmlspecialchars($pembiayaan_filter) ?>" aria-label="Previous">
                                                    <i class="fas fa-chevron-left"></i> Previous
                                                </a>
                                            </li>
                                        <?php endif; ?>
                                        
                                        <?php 
                                        $maxLinks = 5;
                                        $startPage = max(1, $page - floor($maxLinks / 2));
                                        $endPage = min($total_pages, $startPage + $maxLinks - 1);
                                        
                                        if ($endPage - $startPage < $maxLinks - 1) {
                                            $startPage = max(1, $endPage - $maxLinks + 1);
                                        }
                                        
                                        if ($startPage > 1): ?>
                                            <li class="page-item">
                                                <a class="page-link" href="?page=1&search=<?= htmlspecialchars($search) ?>&status_filter=<?= htmlspecialchars($status_filter) ?>&pembiayaan_filter=<?= htmlspecialchars($pembiayaan_filter) ?>">1</a>
                                            </li>
                                            <?php if ($startPage > 2): ?>
                                                <li class="page-item disabled"><span class="page-link">...</span></li>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                        
                                        <?php for ($i = $startPage; $i <= $endPage; $i++): ?>
                                            <li class="page-item <?= $i == $page ? 'active' : '' ?>">
                                                <a class="page-link" href="?page=<?= $i ?>&search=<?= htmlspecialchars($search) ?>&status_filter=<?= htmlspecialchars($status_filter) ?>&pembiayaan_filter=<?= htmlspecialchars($pembiayaan_filter) ?>"><?= $i ?></a>
                                            </li>
                                        <?php endfor; ?>
                                        
                                        <?php if ($endPage < $total_pages): ?>
                                            <?php if ($endPage < $total_pages - 1): ?>
                                                <li class="page-item disabled"><span class="page-link">...</span></li>
                                            <?php endif; ?>
                                            <li class="page-item">
                                                <a class="page-link" href="?page=<?= $total_pages ?>&search=<?= htmlspecialchars($search) ?>&status_filter=<?= htmlspecialchars($status_filter) ?>&pembiayaan_filter=<?= htmlspecialchars($pembiayaan_filter) ?>"><?= $total_pages ?></a>
                                            </li>
                                        <?php endif; ?>
                                        
                                        <?php if ($page < $total_pages): ?>
                                            <li class="page-item">
                                                <a class="page-link" href="?page=<?= $page+1 ?>&search=<?= htmlspecialchars($search) ?>&status_filter=<?= htmlspecialchars($status_filter) ?>&pembiayaan_filter=<?= htmlspecialchars($pembiayaan_filter) ?>" aria-label="Next">
                                                    Next <i class="fas fa-chevron-right"></i>
                                                </a>
                                            </li>
                                        <?php endif; ?>
                                    </ul>
                                </nav>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

        </div>
        <!-- /.container-fluid -->

        <?php
        // WAJIB: Footer dalam <div id="content">
        include 'footer.php';
        ?>
    </div>
    <!-- End of Main Content -->
</div>
<!-- End of Content Wrapper -->

<?php
// Tutup koneksi database
$koneksi->close();
?>

<!-- Custom CSS - DITEMPATKAN DI SINI (di dalam HTML) -->
<style>
.badge-mandiri {
    background-color: #f6c23e;
    color: #fff;
}

.badge-perusahaan {
    background-color: #36b9cc;
    color: #fff;
}

/* Styling untuk table row hover */
.table-hover tbody tr:hover {
    background-color: rgba(78, 115, 223, 0.05);
}

/* Fix untuk action buttons */
.action-buttons .btn {
    margin-right: 5px;
}

.action-buttons .btn:last-child {
    margin-right: 0;
}

/* Styling untuk dropdown export */
.export-btn-group .dropdown-menu {
    min-width: 120px;
}
</style>

<!-- Custom JavaScript - DITEMPATKAN DI SINI (SEBELUM </body>) -->
<script>
// =============================================================================
// CUSTOM JAVASCRIPT UNTUK PASIEN MCU TERDAFTAR SAJA
// =============================================================================

// Hanya tambahkan fungsi-fungsi yang BENAR-BENAR diperlukan untuk halaman ini
$(document).ready(function() {
    // 1. Auto submit filter saat select berubah
    $('select[name="status_filter"], select[name="pembiayaan_filter"]').on('change', function() {
        $('#filterForm').submit();
    });
    
    // 2. Reset search button
    $('#resetSearch').on('click', function() {
        $('#searchInput').val('');
        $('#filterForm').submit();
    });
    
    // 3. Submit form saat tekan Enter di search input
    $('#searchInput').on('keypress', function(e) {
        if (e.which === 13) {
            $('#filterForm').submit();
        }
    });
    
    // 4. Auto close alert (sudah ada di footer.php, tapi tambahkan untuk memastikan)
    setTimeout(function() {
        $('.alert').alert('close');
    }, 5000);
    
    // 5. Inisialisasi DataTables jika diperlukan
    if ($.fn.DataTable) {
        $('.table-pasien').DataTable({
            "paging": false, // Karena kita sudah punya pagination custom
            "searching": false, // Karena kita sudah punya search custom
            "info": false,
            "responsive": true
        });
    }
    
    // 6. Confirm delete dengan SweetAlert2
    $('.confirm-delete').on('click', function(e) {
        e.preventDefault();
        var name = $(this).data('name');
        var href = $(this).data('href');
        
        Swal.fire({
            title: 'Konfirmasi Hapus',
            html: 'Apakah Anda yakin ingin menghapus data pasien:<br><strong>' + name + '</strong>?',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#3085d6',
            confirmButtonText: 'Ya, Hapus!',
            cancelButtonText: 'Batal'
        }).then((result) => {
            if (result.isConfirmed) {
                window.location.href = href;
            }
        });
    });
});
</script>
</body>
</html>
