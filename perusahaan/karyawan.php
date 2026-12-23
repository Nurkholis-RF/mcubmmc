<?php
// 1. INITIALIZATION AND SECURITY
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();

if (!isset($_SESSION['user']) || !isset($_SESSION['role']) || !isset($_SESSION['company_id'])) {
    header("Location: ../login.php");
    exit;
}

if ($_SESSION['role'] !== 'perusahaan') {
    header("Location: /unauthorized.php");
    exit;
}

if (!preg_match('/^P[A-Z0-9]{3}$/', $_SESSION['company_id'])) {
    error_log("Invalid company_id format: " . $_SESSION['company_id']);
    $_SESSION['error'] = "Data perusahaan tidak valid";
    header("Location: ../login.php");
    exit;
}

// 2. DATABASE CONNECTION
require_once '../conf/koneksi.php';

// 3. VALIDATE COMPANY EXISTS
 $company_id = $_SESSION['company_id'];
 $company_name = $_SESSION['company_name'] ?? 'Perusahaan';

 $company_check_query = "SELECT COUNT(*) FROM perusahaan WHERE kode_perusahaan = ?";
 $stmt = $koneksi->prepare($company_check_query);
if ($stmt) {
    $stmt->bind_param("s", $company_id);
    $stmt->execute();
    $company_exists = $stmt->get_result()->fetch_row()[0];
    $stmt->close();
    
    if (!$company_exists) {
        error_log("Company not found: " . $company_id);
        session_destroy();
        header("Location: ../login.php?error=company_not_found");
        exit;
    }
}

// 4. HELPER FUNCTION FOR SAFE QUERIES
function executeSafeQuery($koneksi, $query, $params = [], $default = 0) {
    $stmt = $koneksi->prepare($query);
    if (!$stmt) {
        error_log("Prepare failed: (" . $koneksi->errno . ") " . $koneksi->error);
        return $default;
    }
    
    if (!empty($params)) {
        $types = str_repeat('s', count($params));
        $stmt->bind_param($types, ...$params);
    }
    
    if (!$stmt->execute()) {
        error_log("Execute failed: (" . $stmt->errno . ") " . $stmt->error);
        return $default;
    }
    
    $result = $stmt->get_result();
    $value = $result->fetch_row()[0] ?? $default;
    $stmt->close();
    
    return $value;
}

// 5. PAGINATION AND SEARCH SETUP
 $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
 $perPage = 25; // 25 data per halaman
 $search = isset($_GET['search']) ? trim($_GET['search']) : '';
 $offset = ($page > 1) ? ($page * $perPage) - $perPage : 0;

// 6. GET EMPLOYEE STATISTICS
 $total_employees = executeSafeQuery($koneksi, 
    "SELECT COUNT(*) FROM pasien WHERE perusahaan_pasien = ?", 
    [$company_id]
);

 $male_employees = executeSafeQuery($koneksi,
    "SELECT COUNT(*) FROM pasien WHERE perusahaan_pasien = ? AND jk = 'L'",
    [$company_id]
);

 $female_employees = executeSafeQuery($koneksi,
    "SELECT COUNT(*) FROM pasien WHERE perusahaan_pasien = ? AND jk = 'P'",
    [$company_id]
);

// 7. GET TOTAL EMPLOYEES FOR PAGINATION (WITH SEARCH FILTER IF APPLIED)
if (!empty($search)) {
    $total_filtered_query = "SELECT COUNT(*) FROM pasien p
                            LEFT JOIN perusahaan pr ON p.perusahaan_pasien = pr.kode_perusahaan
                            WHERE p.perusahaan_pasien = ? AND 
                            (p.nm_pasien LIKE ? OR p.no_ktp LIKE ? OR p.no_rkm_medis LIKE ?)";
    $total_filtered = executeSafeQuery($koneksi, $total_filtered_query, 
        [$company_id, "%$search%", "%$search%", "%$search%"]);
} else {
    $total_filtered = $total_employees;
}

// 8. CALCULATE PAGINATION
 $totalPages = ceil($total_filtered / $perPage);

// 9. GET EMPLOYEE PATIENTS WITH PAGINATION AND SEARCH
 $employees = [];
 $query = "SELECT 
          p.no_rkm_medis, 
          p.nm_pasien, 
          p.no_ktp, 
          p.jk, 
          p.tgl_lahir, 
          p.alamat, 
          p.no_tlp, 
          p.email,
          p.pekerjaan,
          p.tgl_daftar,
          p.gol_darah,
          p.stts_nikah,
          p.agama,
          p.foto_pasien,
          TIMESTAMPDIFF(YEAR, p.tgl_lahir, CURDATE()) as usia,
          pr.nama_perusahaan
        FROM pasien p
        LEFT JOIN perusahaan pr ON p.perusahaan_pasien = pr.kode_perusahaan
        WHERE p.perusahaan_pasien = ?";

 $params = [$company_id];

// Add search condition if search term is provided
if (!empty($search)) {
    $query .= " AND (p.nm_pasien LIKE ? OR p.no_ktp LIKE ? OR p.no_rkm_medis LIKE ?)";
    array_push($params, "%$search%", "%$search%", "%$search%");
}

 $query .= " ORDER BY p.nm_pasien LIMIT ? OFFSET ?";
array_push($params, $perPage, $offset);

 $stmt = $koneksi->prepare($query);
if ($stmt) {
    $types = str_repeat('s', count($params) - 2) . 'ii'; // Last two parameters are integers
    $stmt->bind_param($types, ...$params);
    if ($stmt->execute()) {
        $employees = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    } else {
        error_log("Error executing employee query: " . $stmt->error);
        $_SESSION['error'] = "Gagal memuat data karyawan";
    }
    $stmt->close();
} else {
    error_log("Error preparing employee query: " . $koneksi->error);
    $_SESSION['error'] = "Gagal memuat data karyawan";
}

// 10. HTML TEMPLATE INCLUDES - URUTAN YANG BENAR
require_once 'header_perusahaan.php';
require_once 'sidebar_perusahaan.php';
require_once 'navbar_perusahaan.php';
?>

<!-- Begin Page Content -->
<div class="container-fluid">

    <!-- Page Heading -->
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">Daftar Karyawan <?= htmlspecialchars($company_name) ?></h1>
        <div class="d-flex align-items-center">
            <span class="mr-3 text-gray-800 font-weight-bold">
                Kode Perusahaan: <?= htmlspecialchars($company_id) ?>
            </span>
            <button type="button" class="btn btn-primary btn-sm" data-toggle="modal" data-target="#companyInfoModal">
                <i class="fas fa-info-circle"></i> Info Perusahaan
            </button>
        </div>
    </div>

    <!-- Statistics Cards -->
    <div class="row mb-4">
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-primary shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                                Total Karyawan</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?= $total_employees ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-users fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-success shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-success text-uppercase mb-1">
                                Karyawan Laki-laki</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?= $male_employees ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-male fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-info shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-info text-uppercase mb-1">
                                Karyawan Perempuan</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?= $female_employees ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-female fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-warning shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">
                                Rata-rata Usia</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?php
                                if (!empty($employees)) {
                                    $total_age = 0;
                                    foreach ($employees as $emp) {
                                        $total_age += $emp['usia'];
                                    }
                                    echo round($total_age / count($employees), 1) . ' tahun';
                                } else {
                                    echo '0 tahun';
                                }
                                ?>
                            </div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-calendar-alt fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php if (isset($_SESSION['error'])): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($_SESSION['error']) ?>
            <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                <span aria-hidden="true">&times;</span>
            </button>
        </div>
        <?php unset($_SESSION['error']); ?>
    <?php endif; ?>

    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($_SESSION['success']) ?>
            <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                <span aria-hidden="true">&times;</span>
            </button>
        </div>
        <?php unset($_SESSION['success']); ?>
    <?php endif; ?>

    <!-- Employee Table -->
    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <div class="row align-items-center">
                <div class="col-md-6">
                    <h6 class="m-0 font-weight-bold text-primary">Data Karyawan</h6>
                </div>
                <div class="col-md-6 text-right">
                    <button class="btn btn-success btn-sm" onclick="exportToExcel()">
                        <i class="fas fa-file-excel"></i> Export Excel
                    </button>
                    <button class="btn btn-danger btn-sm ml-2" onclick="exportToPDF()">
                        <i class="fas fa-file-pdf"></i> Export PDF
                    </button>
                </div>
            </div>
        </div>
        <div class="card-body">
            <!-- Search Form -->
            <div class="row mb-3">
                <div class="col-md-6">
                    <form method="GET" action="">
                        <div class="input-group">
                            <input type="text" class="form-control" placeholder="Cari berdasarkan nama, No. KTP, atau No. RM..." 
                                   name="search" value="<?= htmlspecialchars($search) ?>">
                            <div class="input-group-append">
                                <button class="btn btn-primary" type="submit">
                                    <i class="fas fa-search"></i> Cari
                                </button>
                                <?php if (!empty($search)): ?>
                                    <a href="?" class="btn btn-outline-secondary ml-2">
                                        <i class="fas fa-times"></i> Reset
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </form>
                </div>
                <div class="col-md-6 text-right">
                    <small class="text-muted">
                        Menampilkan <?= count($employees) ?> dari <?= $total_filtered ?> data
                        <?php if (!empty($search)): ?>
                            (hasil pencarian untuk "<?= htmlspecialchars($search) ?>")
                        <?php endif; ?>
                    </small>
                </div>
            </div>
            
            <div class="table-responsive">
                <table class="table table-bordered table-hover" width="100%" cellspacing="0">
                    <thead class="thead-light">
                        <tr>
                            <th>No</th>
                            <th>Foto</th>
                            <th>Nama Karyawan</th>
                            <th>No KTP</th>
                            <th>Jenis Kelamin</th>
                            <th>Usia</th>
                            <th>Pekerjaan</th>
                            <th>Gol. Darah</th>
                            <th>Status</th>
                            <th>Agama</th>
                            <th>Telepon</th>
                            <th>Tanggal Daftar</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($employees)): ?>
                            <tr>
                                <td colspan="13" class="text-center py-4 text-muted">
                                    <i class="fas fa-users-slash fa-3x mb-3"></i>
                                    <h5>Belum ada data karyawan</h5>
                                    <p class="mb-0">Karyawan yang terdaftar di perusahaan ini akan muncul di sini</p>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($employees as $index => $emp): ?>
                            <tr>
                                <td class="text-center"><?= $offset + $index + 1 ?></td>
                                <td class="text-center">
                                    <?php if (!empty($emp['foto_pasien']) && file_exists('../uploads/pasien/' . $emp['foto_pasien'])): ?>
                                        <img src="../uploads/pasien/<?= htmlspecialchars($emp['foto_pasien']) ?>" 
                                             alt="Foto <?= htmlspecialchars($emp['nm_pasien']) ?>" 
                                             class="employee-photo" 
                                             data-src="../uploads/pasien/<?= htmlspecialchars($emp['foto_pasien']) ?>"
                                             data-name="<?= htmlspecialchars($emp['nm_pasien']) ?>"
                                             data-job="<?= htmlspecialchars($emp['pekerjaan'] ?? '-') ?>"
                                             data-age="<?= $emp['usia'] ?> tahun"
                                             data-blood="<?= htmlspecialchars($emp['gol_darah'] ?? '-') ?>">
                                    <?php else: ?>
                                        <div class="employee-photo d-flex align-items-center justify-content-center bg-light text-muted rounded-circle" 
                                             style="width: 60px; height: 60px; cursor: pointer;"
                                             data-bs-toggle="tooltip" data-toggle="tooltip"
                                             title="<?= htmlspecialchars($emp['nm_pasien']) ?> - Tidak ada foto">
                                            <i class="fas fa-user fa-lg"></i>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong><?= htmlspecialchars($emp['nm_pasien']) ?></strong>
                                    <br>
                                    <small class="text-muted">RM: <?= htmlspecialchars($emp['no_rkm_medis']) ?></small>
                                </td>
                                <td><?= htmlspecialchars($emp['no_ktp'] ?: '-') ?></td>
                                <td>
                                    <span class="badge badge-<?= $emp['jk'] === 'L' ? 'primary' : 'success' ?>">
                                        <?= $emp['jk'] === 'L' ? 'Laki-laki' : 'Perempuan' ?>
                                    </span>
                                </td>
                                <td class="text-center">
                                    <span class="badge badge-info"><?= $emp['usia'] ?> tahun</span>
                                </td>
                                <td><?= htmlspecialchars($emp['pekerjaan'] ?? '-') ?></td>
                                <td class="text-center">
                                    <?php if ($emp['gol_darah'] && $emp['gol_darah'] !== '-'): ?>
                                        <span class="badge badge-danger"><?= htmlspecialchars($emp['gol_darah']) ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <small><?= htmlspecialchars($emp['stts_nikah'] ?? '-') ?></small>
                                </td>
                                <td><?= htmlspecialchars($emp['agama'] ?? '-') ?></td>
                                <td>
                                    <?php if ($emp['no_tlp']): ?>
                                        <a href="tel:<?= htmlspecialchars($emp['no_tlp']) ?>" class="text-primary">
                                            <i class="fas fa-phone"></i> <?= htmlspecialchars($emp['no_tlp']) ?>
                                        </a>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?= $emp['tgl_daftar'] ? date('d/m/Y', strtotime($emp['tgl_daftar'])) : '-' ?>
                                </td>
                                <td class="text-center">
                                    <div class="btn-group" role="group">
                                        <button type="button" class="btn btn-info btn-sm" 
                                                onclick="showEmployeeDetail('<?= $emp['no_rkm_medis'] ?>')"
                                                title="Detail Karyawan">
                                            <i class="fas fa-eye"></i> Detail
                                        </button>
                                        <button type="button" class="btn btn-warning btn-sm"
                                                onclick="editEmployee('<?= $emp['no_rkm_medis'] ?>')"
                                                title="Edit Data">
                                            <i class="fas fa-edit"></i> Edit
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- Pagination -->
            <?php if ($totalPages > 1): ?>
            <div class="row mt-3">
                <div class="col-md-6">
                    <div class="d-flex align-items-center">
                        <label class="mr-2">Tampilkan:</label>
                        <select class="form-control form-control-sm" style="width: auto;" onchange="changePerPage(this.value)">
                            <option value="10" <?= $perPage == 10 ? 'selected' : '' ?>>10</option>
                            <option value="25" <?= $perPage == 25 ? 'selected' : '' ?>>25</option>
                            <option value="50" <?= $perPage == 50 ? 'selected' : '' ?>>50</option>
                            <option value="100" <?= $perPage == 100 ? 'selected' : '' ?>>100</option>
                        </select>
                        <span class="ml-2">data per halaman</span>
                    </div>
                </div>
                <div class="col-md-6">
                    <nav aria-label="Page navigation">
                        <ul class="pagination justify-content-end mb-0">
                            <!-- First page -->
                            <?php if ($page > 1): ?>
                                <li class="page-item">
                                    <a class="page-link" href="?page=1<?= !empty($search) ? '&search=' . urlencode($search) : '' ?>" aria-label="First">
                                        <span aria-hidden="true">&laquo;&laquo;</span>
                                    </a>
                                </li>
                            <?php endif; ?>
                            
                            <!-- Previous page -->
                            <?php if ($page > 1): ?>
                                <li class="page-item">
                                    <a class="page-link" href="?page=<?= $page - 1 ?><?= !empty($search) ? '&search=' . urlencode($search) : '' ?>" aria-label="Previous">
                                        <span aria-hidden="true">&laquo;</span>
                                    </a>
                                </li>
                            <?php endif; ?>
                            
                            <!-- Page numbers -->
                            <?php
                            $maxVisiblePages = 5;
                            $startPage = max(1, $page - floor($maxVisiblePages / 2));
                            $endPage = min($totalPages, $startPage + $maxVisiblePages - 1);
                            
                            // Adjust start page if we're near the end
                            if ($endPage - $startPage < $maxVisiblePages - 1) {
                                $startPage = max(1, $endPage - $maxVisiblePages + 1);
                            }
                            
                            for ($i = $startPage; $i <= $endPage; $i++):
                            ?>
                                <li class="page-item <?= $i == $page ? 'active' : '' ?>">
                                    <a class="page-link" href="?page=<?= $i ?><?= !empty($search) ? '&search=' . urlencode($search) : '' ?>"><?= $i ?></a>
                                </li>
                            <?php endfor; ?>
                            
                            <!-- Next page -->
                            <?php if ($page < $totalPages): ?>
                                <li class="page-item">
                                    <a class="page-link" href="?page=<?= $page + 1 ?><?= !empty($search) ? '&search=' . urlencode($search) : '' ?>" aria-label="Next">
                                        <span aria-hidden="true">&raquo;</span>
                                    </a>
                                </li>
                            <?php endif; ?>
                            
                            <!-- Last page -->
                            <?php if ($page < $totalPages): ?>
                                <li class="page-item">
                                    <a class="page-link" href="?page=<?= $totalPages ?><?= !empty($search) ? '&search=' . urlencode($search) : '' ?>" aria-label="Last">
                                        <span aria-hidden="true">&raquo;&raquo;</span>
                                    </a>
                                </li>
                            <?php endif; ?>
                        </ul>
                    </nav>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>

</div>
<!-- /.container-fluid -->

<!-- Modal for Employee Detail -->
<div class="modal fade" id="employeeDetailModal" tabindex="-1" aria-labelledby="employeeDetailModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="employeeDetailModalLabel">
                    <i class="fas fa-id-card"></i> Detail Karyawan
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body p-0" id="employeeDetailContent">
                <div class="text-center py-5">
                    <div class="spinner-border text-primary" role="status">
                        <span class="sr-only">Loading...</span>
                    </div>
                    <p class="mt-2 text-muted">Memuat data karyawan...</p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">
                    <i class="fas fa-times"></i> Tutup
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal for Edit Employee -->
<div class="modal fade" id="editEmployeeModal" tabindex="-1" aria-labelledby="editEmployeeModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title" id="editEmployeeModalLabel">
                    <i class="fas fa-edit"></i> Edit Data Karyawan
                </h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body" id="editEmployeeContent">
                <div class="text-center py-4">
                    <div class="spinner-border text-warning" role="status">
                        <span class="sr-only">Loading...</span>
                    </div>
                    <p class="mt-2">Memuat form edit...</p>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Company Info Modal -->
<div class="modal fade" id="companyInfoModal" tabindex="-1" aria-labelledby="companyInfoModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title" id="companyInfoModalLabel">Informasi Perusahaan</h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div class="text-center mb-4">
                    <i class="fas fa-building fa-3x text-info mb-3"></i>
                    <h4><?= htmlspecialchars($company_name) ?></h4>
                    <p class="text-muted">Kode: <?= htmlspecialchars($company_id) ?></p>
                </div>
                
                <div class="row text-center">
                    <div class="col-6">
                        <div class="border rounded p-3">
                            <h3 class="text-primary"><?= $total_employees ?></h3>
                            <small>Total Karyawan</small>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="border rounded p-3">
                            <h3 class="text-success"><?= count($employees) ?></h3>
                            <small>Data Tersedia</small>
                        </div>
                    </div>
                </div>
                
                <div class="mt-4">
                    <h6>Statistik Gender:</h6>
                    <div class="progress mb-2" style="height: 25px;">
                        <div class="progress-bar bg-primary" style="width: <?= $total_employees > 0 ? ($male_employees/$total_employees)*100 : 0 ?>%">
                            Laki-laki: <?= $male_employees ?>
                        </div>
                        <div class="progress-bar bg-success" style="width: <?= $total_employees > 0 ? ($female_employees/$total_employees)*100 : 0 ?>%">
                            Perempuan: <?= $female_employees ?>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<?php require_once 'footer_perusahaan.php'; ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    $('[data-toggle="tooltip"]').tooltip();
});

function showEmployeeDetail(noRkmMedis) {
    $('#employeeDetailContent').html(`
        <div class="text-center py-5">
            <div class="spinner-border text-primary" role="status">
                <span class="sr-only">Loading...</span>
            </div>
            <p class="mt-2 text-muted">Memuat data karyawan...</p>
        </div>
    `);
    
    $('#employeeDetailModal').modal('show');
    
    $.ajax({
        url: 'get_employee_detail.php',
        type: 'POST',
        data: {
            no_rkm_medis: noRkmMedis,
            company_id: '<?= $company_id ?>'
        },
        success: function(response) {
            $('#employeeDetailContent').html(response);
        },
        error: function(xhr, status, error) {
            $('#employeeDetailContent').html(`
                <div class="alert alert-danger m-3">
                    <h5><i class="fas fa-exclamation-triangle"></i> Error</h5>
                    <p>Gagal memuat data karyawan: ${error}</p>
                    <button class="btn btn-primary btn-sm" onclick="showEmployeeDetail('${noRkmMedis}')">
                        <i class="fas fa-redo"></i> Coba Lagi
                    </button>
                </div>
            `);
        }
    });
}

function editEmployee(noRkmMedis) {
    $('#editEmployeeContent').html(`
        <div class="text-center py-4">
            <div class="spinner-border text-warning" role="status">
                <span class="sr-only">Loading...</span>
            </div>
            <p class="mt-2">Memuat form edit...</p>
        </div>
    `);
    
    $('#editEmployeeModal').modal('show');
    
    $.ajax({
        url: 'get_employee_edit_form.php',
        type: 'POST',
        data: {
            no_rkm_medis: noRkmMedis,
            company_id: '<?= $company_id ?>'
        },
        success: function(response) {
            $('#editEmployeeContent').html(response);
        },
        error: function(xhr, status, error) {
            $('#editEmployeeContent').html(`
                <div class="alert alert-danger">
                    <h5><i class="fas fa-exclamation-triangle"></i> Error</h5>
                    <p>Gagal memuat form edit: ${error}</p>
                    <button class="btn btn-warning btn-sm" onclick="editEmployee('${noRkmMedis}')">
                        <i class="fas fa-redo"></i> Coba Lagi
                    </button>
                </div>
            `);
        }
    });
}

function submitEditForm(form) {
    const formData = new FormData(form);
    
    $.ajax({
        url: 'update_employee.php',
        type: 'POST',
        data: formData,
        processData: false,
        contentType: false,
        success: function(response) {
            const result = JSON.parse(response);
            if (result.success) {
                $('#editEmployeeModal').modal('hide');
                showSuccessAlert(result.message);
                setTimeout(() => {
                    location.reload();
                }, 1500);
            } else {
                showErrorAlert(result.message);
            }
        },
        error: function(xhr, status, error) {
            showErrorAlert('Terjadi kesalahan: ' + error);
        }
    });
    
    return false;
}

function showSuccessAlert(message) {
    const alertHtml = `
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="fas fa-check-circle"></i> ${message}
            <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                <span aria-hidden="true">&times;</span>
            </button>
        </div>
    `;
    $('.container-fluid').prepend(alertHtml);
}

function showErrorAlert(message) {
    const alertHtml = `
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="fas fa-exclamation-triangle"></i> ${message}
            <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                <span aria-hidden="true">&times;</span>
            </button>
        </div>
    `;
    $('.container-fluid').prepend(alertHtml);
}

function exportToExcel() {
    alert('Fitur export Excel akan segera tersedia');
}

function exportToPDF() {
    alert('Fitur export PDF akan segera tersedia');
}

function changePerPage(perPage) {
    const url = new URL(window.location);
    url.searchParams.set('perPage', perPage);
    url.searchParams.set('page', 1); // Reset to first page
    window.location.href = url.toString();
}
</script>

<style>
.employee-photo {
    width: 60px;
    height: 60px;
    border-radius: 50%;
    overflow: hidden;
    object-fit: cover;
    cursor: pointer;
    border: 3px solid #f8f9fa;
    transition: all 0.3s ease;
    box-shadow: 0 2px 5px rgba(0,0,0,0.1);
}

.employee-photo:hover {
    transform: scale(1.1);
    border-color: #007bff;
    box-shadow: 0 4px 15px rgba(0,123,255,0.3);
}

.card {
    border: none;
    box-shadow: 0 0.15rem 1.75rem 0 rgba(58, 59, 69, 0.15);
}

.table-hover tbody tr:hover {
    background-color: rgba(0, 123, 255, 0.05);
}

.badge {
    font-size: 0.75em;
    font-weight: 500;
}

.btn-group .btn {
    margin: 0 2px;
}

.pagination .page-link {
    color: #4e73df;
}

.pagination .page-item.active .page-link {
    background-color: #4e73df;
    border-color: #4e73df;
}

@media (max-width: 768px) {
    .card-body {
        padding: 1rem;
    }
    
    .table-responsive {
        font-size: 0.875rem;
    }
    
    .btn-sm {
        padding: 0.25rem 0.5rem;
        font-size: 0.775rem;
    }
}
</style>
