<?php
// =============================================================================
// DAFTAR HADIR - SISTEM MCU
// =============================================================================
// Set judul halaman untuk header.php
$page_title = "Daftar Hadir";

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
// 3. FUNGSI PEMBANTU
// =============================================================================

// Fungsi untuk validasi tanggal
function validateDate($date, $format = 'Y-m-d') {
    $d = DateTime::createFromFormat($format, $date);
    return $d && $d->format($format) === $date;
}

// =============================================================================
// 4. PROSES FORM SUBMISSIONS
// =============================================================================

$notif = '';

// Handle form submission untuk tambah data
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_add'])) {
    $judul = trim($_POST['judul'] ?? '');
    $tanggal = $_POST['tanggal'] ?? '';
    $lokasi = trim($_POST['lokasi'] ?? '');
    $instansi = trim($_POST['instansi'] ?? '');
    $jumlah_peserta = intval($_POST['jumlah_peserta'] ?? 20);
    $created_by = $admin_nama;
    
    // Validasi input
    $errors = [];
    
    if (empty($judul)) {
        $errors[] = "Judul tidak boleh kosong";
    }
    
    if (!validateDate($tanggal)) {
        $errors[] = "Format tanggal tidak valid";
    }
    
    if (empty($lokasi)) {
        $errors[] = "Lokasi tidak boleh kosong";
    }
    
    if (empty($instansi)) {
        $errors[] = "Instansi tidak boleh kosong";
    }
    
    if ($jumlah_peserta < 1) {
        $errors[] = "Jumlah peserta minimal 1";
    }
    
    if (empty($errors)) {
        try {
            $stmt = $koneksi->prepare("INSERT INTO daftar_hadir 
                (judul, tanggal, lokasi, instansi, jumlah_peserta, created_by) 
                VALUES (?, ?, ?, ?, ?, ?)");
            
            $stmt->bind_param('ssssis', 
                $judul,
                $tanggal,
                $lokasi,
                $instansi,
                $jumlah_peserta,
                $created_by
            );
            
            if ($stmt->execute()) {
                $_SESSION['sukses'] = 'Daftar hadir berhasil ditambahkan';
                header("Location: ".$_SERVER['PHP_SELF']);
                exit;
            } else {
                throw new Exception("Error adding record: " . $stmt->error);
            }
        } catch (Exception $e) {
            $_SESSION['error'] = 'Error: ' . $e->getMessage();
        }
    } else {
        $_SESSION['error'] = implode('<br>', $errors);
    }
}

// Handle edit form submission
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_edit'])) {
    $id = intval($_POST['edit_id'] ?? 0);
    $judul = trim($_POST['judul'] ?? '');
    $tanggal = $_POST['tanggal'] ?? '';
    $lokasi = trim($_POST['lokasi'] ?? '');
    $instansi = trim($_POST['instansi'] ?? '');
    $jumlah_peserta = intval($_POST['jumlah_peserta'] ?? 20);
    
    // Validasi input
    $errors = [];
    
    if ($id < 1) {
        $errors[] = "ID tidak valid";
    }
    
    if (empty($judul)) {
        $errors[] = "Judul tidak boleh kosong";
    }
    
    if (!validateDate($tanggal)) {
        $errors[] = "Format tanggal tidak valid";
    }
    
    if (empty($lokasi)) {
        $errors[] = "Lokasi tidak boleh kosong";
    }
    
    if (empty($instansi)) {
        $errors[] = "Instansi tidak boleh kosong";
    }
    
    if ($jumlah_peserta < 1) {
        $errors[] = "Jumlah peserta minimal 1";
    }
    
    if (empty($errors)) {
        try {
            $stmt = $koneksi->prepare("UPDATE daftar_hadir 
                SET judul = ?, 
                    tanggal = ?, 
                    lokasi = ?, 
                    instansi = ?, 
                    jumlah_peserta = ? 
                WHERE id = ?");
            
            $stmt->bind_param('ssssii', 
                $judul,
                $tanggal,
                $lokasi,
                $instansi,
                $jumlah_peserta,
                $id
            );
            
            if ($stmt->execute()) {
                $_SESSION['sukses'] = 'Daftar hadir berhasil diperbarui';
                header("Location: ".$_SERVER['PHP_SELF']);
                exit;
            } else {
                throw new Exception("Error updating record: " . $stmt->error);
            }
        } catch (Exception $e) {
            $_SESSION['error'] = 'Error: ' . $e->getMessage();
        }
    } else {
        $_SESSION['error'] = implode('<br>', $errors);
    }
}

// Handle delete action
if (isset($_GET['delete_id'])) {
    $delete_id = intval($_GET['delete_id']);
    
    try {
        $stmt = $koneksi->prepare("DELETE FROM daftar_hadir WHERE id = ?");
        $stmt->bind_param('i', $delete_id);
        
        if ($stmt->execute()) {
            $_SESSION['sukses'] = 'Daftar hadir berhasil dihapus';
            header("Location: ".$_SERVER['PHP_SELF']);
            exit;
        } else {
            throw new Exception("Error deleting record: " . $stmt->error);
        }
    } catch (Exception $e) {
        $_SESSION['error'] = 'Error: ' . $e->getMessage();
    }
}

// =============================================================================
// 5. INISIALISASI VARIABEL
// =============================================================================

// Display success/error messages
if (isset($_SESSION['sukses'])) {
    $notif = '<div class="alert alert-success alert-dismissible fade show animate__animated animate__fadeInDown">
                <strong><i class="fas fa-check-circle mr-2"></i>Berhasil!</strong> ' . htmlspecialchars($_SESSION['sukses']) . '
                <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>';
    unset($_SESSION['sukses']);
}

if (isset($_SESSION['error'])) {
    $notif = '<div class="alert alert-danger alert-dismissible fade show animate__animated animate__fadeInDown">
                <strong><i class="fas fa-exclamation-triangle mr-2"></i>Gagal!</strong> ' . $_SESSION['error'] . '
                <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>';
    unset($_SESSION['error']);
}

// Filter parameters
$search = $_GET['search'] ?? '';
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = isset($_GET['limit']) && is_numeric($_GET['limit']) ? (int)$_GET['limit'] : 10;
$offset = ($page - 1) * $limit;

// =============================================================================
// 6. QUERY DATA DAFTAR HADIR
// =============================================================================

// Query dasar dengan search
$query = "SELECT SQL_CALC_FOUND_ROWS * FROM daftar_hadir WHERE 1=1";
$query_count = "SELECT COUNT(*) as total FROM daftar_hadir WHERE 1=1";

// Tambahkan kondisi search jika ada
if (!empty($search)) {
    $search_term = "%" . $search . "%";
    $query .= " AND (judul LIKE ? OR lokasi LIKE ? OR instansi LIKE ? OR created_by LIKE ?)";
    $query_count .= " AND (judul LIKE ? OR lokasi LIKE ? OR instansi LIKE ? OR created_by LIKE ?)";
}

$query .= " ORDER BY tanggal DESC, created_at DESC LIMIT ? OFFSET ?";

$daftar_hadir = [];
$total_rows = 0;
$total_pages = 0;

try {
    // Hitung total rows untuk pagination
    $count_stmt = $koneksi->prepare($query_count);
    if (!$count_stmt) throw new Exception("Error preparing count query: " . $koneksi->error);
    
    if (!empty($search)) {
        $count_stmt->bind_param('ssss', $search_term, $search_term, $search_term, $search_term);
    }
    
    if (!$count_stmt->execute()) throw new Exception("Error executing count query: " . $count_stmt->error);
    
    $count_result = $count_stmt->get_result();
    if ($count_result && $count_row = $count_result->fetch_assoc()) {
        $total_rows = $count_row['total'];
        $total_pages = ceil($total_rows / $limit);
    }
    
    // Query data dengan pagination
    $stmt = $koneksi->prepare($query);
    if (!$stmt) throw new Exception("Error preparing result query: " . $koneksi->error);
    
    if (!empty($search)) {
        $stmt->bind_param('ssssii', $search_term, $search_term, $search_term, $search_term, $limit, $offset);
    } else {
        $stmt->bind_param('ii', $limit, $offset);
    }
    
    if (!$stmt->execute()) throw new Exception("Error executing result query: " . $stmt->error);
    
    $result = $stmt->get_result();
    if (!$result) throw new Exception("Error getting result: " . $stmt->error);
    
    while ($row = $result->fetch_assoc()) {
        $daftar_hadir[] = $row;
    }
    
} catch (Exception $e) {
    $notif .= '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
}

// =============================================================================
// 7. INCLUDE KOMPONEN LAYOUT
// =============================================================================

// Include header dulu
include 'header.php';
?>

<?php
// Include sidebar secara manual
include 'sidebar.php';
?>

<!-- Content Wrapper -->
<div id="content-wrapper" class="d-flex flex-column">
    <!-- Main Content -->
    <div id="content">
        <?php
        // Include navbar secara manual
        include 'navbar.php';
        ?>
        
        <!-- Begin Page Content -->
        <div class="container-fluid">

            <!-- Page Heading -->
            <div class="d-sm-flex align-items-center justify-content-between mb-4">
                <h1 class="h3 mb-0 text-gray-800">Daftar Hadir</h1>
                <div class="text-muted small"><?php echo date('l, d F Y'); ?></div>
            </div>

            <!-- Notifications -->
            <?= $notif ?>

            <!-- Main Content Area -->
            <div class="row">
                <!-- Form Section -->
                <div class="col-lg-4 mb-4">
                    <div class="card shadow-sm">
                        <div class="card-header bg-primary text-white">
                            <h6 class="m-0 font-weight-bold">
                                <i class="fas fa-plus-circle mr-2"></i>
                                <?= isset($_GET['edit_id']) ? 'Edit' : 'Tambah' ?> Daftar Hadir
                            </h6>
                        </div>
                        <div class="card-body">
                            <?php
                            $edit_mode = false;
                            $edit_data = [];
                            
                            if (isset($_GET['edit_id'])) {
                                $edit_id = intval($_GET['edit_id']);
                                $stmt = $koneksi->prepare("SELECT * FROM daftar_hadir WHERE id = ?");
                                $stmt->bind_param('i', $edit_id);
                                $stmt->execute();
                                $result = $stmt->get_result();
                                
                                if ($result && $result->num_rows > 0) {
                                    $edit_mode = true;
                                    $edit_data = $result->fetch_assoc();
                                }
                            }
                            ?>
                            
                            <form method="post" id="daftarHadirForm">
                                <?php if ($edit_mode): ?>
                                    <input type="hidden" name="edit_id" value="<?= $edit_data['id'] ?>">
                                <?php endif; ?>
                                
                                <div class="form-group">
                                    <label for="judul">Judul Daftar Hadir <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="judul" name="judul" 
                                           value="<?= $edit_mode ? htmlspecialchars($edit_data['judul']) : '' ?>" 
                                           required placeholder="Contoh: Daftar Hadir Pasien MCU, dll">
                                </div>
                                
                                <div class="form-group">
                                    <label for="tanggal">Tanggal Acara <span class="text-danger">*</span></label>
                                    <input type="date" class="form-control" id="tanggal" name="tanggal" 
                                           value="<?= $edit_mode ? htmlspecialchars($edit_data['tanggal']) : date('Y-m-d') ?>" 
                                           required>
                                </div>
                                
                                <div class="form-group">
                                    <label for="lokasi">Lokasi <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="lokasi" name="lokasi" 
                                           value="<?= $edit_mode ? htmlspecialchars($edit_data['lokasi']) : '' ?>" 
                                           required placeholder="Contoh: Bhina Migas, Kantor PPSDM, dll">
                                </div>
                                
                                <div class="form-group">
                                    <label for="instansi">Instansi/Perusahaan <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="instansi" name="instansi" 
                                           value="<?= $edit_mode ? htmlspecialchars($edit_data['instansi']) : '' ?>" 
                                           required placeholder="Nama instansi/perusahaan">
                                </div>
                                
                                <div class="form-group">
                                    <label for="jumlah_peserta">Jumlah Peserta <span class="text-danger">*</span></label>
                                    <input type="number" class="form-control" id="jumlah_peserta" name="jumlah_peserta" 
                                           value="<?= $edit_mode ? $edit_data['jumlah_peserta'] : 20 ?>" 
                                           required min="1" max="500">
                                    <small class="form-text text-muted">Jumlah kursi yang disediakan</small>
                                </div>
                                
                                <div class="d-flex justify-content-between">
                                    <button type="submit" name="<?= $edit_mode ? 'submit_edit' : 'submit_add' ?>" 
                                            class="btn btn-success">
                                        <i class="fas fa-save mr-2"></i> 
                                        <?= $edit_mode ? 'Update' : 'Simpan' ?>
                                    </button>
                                    
                                    <?php if ($edit_mode): ?>
                                        <a href="daftar_hadir.php" class="btn btn-secondary">
                                            <i class="fas fa-times mr-2"></i> Batal
                                        </a>
                                    <?php else: ?>
                                        <button type="reset" class="btn btn-secondary">
                                            <i class="fas fa-undo mr-2"></i> Reset
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                
                <!-- Data Section -->
                <div class="col-lg-8">
                    <!-- SEARCH FORM -->
                    <div class="card shadow-sm mb-4">
                        <div class="card-header bg-light">
                            <h6 class="m-0 font-weight-bold"><i class="fas fa-search mr-2"></i>Cari Daftar Hadir</h6>
                        </div>
                        <div class="card-body">
                            <form method="get" class="row">
                                <div class="col-md-8 mb-3">
                                    <label class="font-weight-bold">Kata Kunci</label>
                                    <div class="input-group">
                                        <div class="input-group-prepend">
                                            <span class="input-group-text"><i class="fas fa-search"></i></span>
                                        </div>
                                        <input type="text" name="search" class="form-control" 
                                               placeholder="Cari judul, lokasi, instansi, atau pembuat..." 
                                               value="<?= htmlspecialchars($search) ?>">
                                        <div class="input-group-append">
                                            <button class="btn btn-primary" type="submit">
                                                <i class="fas fa-search mr-1"></i> Cari
                                            </button>
                                            <?php if (!empty($search)): ?>
                                            <a href="daftar_hadir.php" class="btn btn-outline-secondary">
                                                <i class="fas fa-times mr-1"></i> Reset
                                            </a>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label class="font-weight-bold">Jumlah Data per Halaman</label>
                                    <select class="form-control" onchange="window.location.href='?limit='+this.value+'&search=<?= urlencode($search) ?>'">
                                        <option value="10" <?= $limit == 10 ? 'selected' : '' ?>>10 data</option>
                                        <option value="25" <?= $limit == 25 ? 'selected' : '' ?>>25 data</option>
                                        <option value="50" <?= $limit == 50 ? 'selected' : '' ?>>50 data</option>
                                        <option value="100" <?= $limit == 100 ? 'selected' : '' ?>>100 data</option>
                                    </select>
                                </div>
                            </form>
                        </div>
                    </div>

                    <div class="card shadow-sm">
                        <div class="card-header bg-light d-flex justify-content-between align-items-center">
                            <h6 class="m-0 font-weight-bold">
                                <i class="fas fa-list mr-2"></i>Data Daftar Hadir
                            </h6>
                            <div>
                                <button id="refreshBtn" class="btn btn-sm btn-success">
                                    <i class="fas fa-sync-alt mr-2"></i>Refresh
                                </button>
                            </div>
                        </div>
                        <div class="card-body">
                            <?php if (!empty($search)): ?>
                            <div class="alert alert-info mb-3">
                                <i class="fas fa-info-circle mr-2"></i>
                                Menampilkan hasil pencarian untuk: <strong>"<?= htmlspecialchars($search) ?>"</strong>
                                <span class="badge badge-primary ml-2"><?= $total_rows ?> data ditemukan</span>
                            </div>
                            <?php endif; ?>
                            
                            <?php if (empty($daftar_hadir)): ?>
                                <div class="text-center py-4">
                                    <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                                    <p class="text-muted">
                                        <?= !empty($search) ? 'Tidak ada data yang sesuai dengan pencarian' : 'Belum ada data daftar hadir' ?>
                                    </p>
                                    <?php if (!empty($search)): ?>
                                    <a href="daftar_hadir.php" class="btn btn-sm btn-outline-primary">
                                        <i class="fas fa-times mr-1"></i> Tampilkan Semua Data
                                    </a>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-bordered table-hover">
                                        <thead class="thead-light">
                                            <tr>
                                                <th class="text-center">No</th>
                                                <th>Judul Acara</th>
                                                <th>Tanggal</th>
                                                <th>Lokasi</th>
                                                <th class="text-center">Peserta</th>
                                                <th class="text-center">Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php 
                                            $start_number = ($page - 1) * $limit + 1;
                                            foreach ($daftar_hadir as $i => $row): 
                                            ?>
                                            <tr>
                                                <td class="text-center"><?= $start_number + $i ?></td>
                                                <td>
                                                    <strong><?= htmlspecialchars($row['judul']) ?></strong><br>
                                                    <small class="text-muted">
                                                        <i class="fas fa-building mr-1"></i>
                                                        <?= htmlspecialchars($row['instansi']) ?>
                                                    </small>
                                                </td>
                                                <td>
                                                    <?= date('d-m-Y', strtotime($row['tanggal'])) ?><br>
                                                    <small class="text-muted">
                                                        <i class="fas fa-user mr-1"></i>
                                                        <?= htmlspecialchars($row['created_by']) ?>
                                                    </small>
                                                </td>
                                                <td><?= htmlspecialchars($row['lokasi']) ?></td>
                                                <td class="text-center">
                                                    <span class="badge badge-primary">
                                                        <?= $row['jumlah_peserta'] ?> orang
                                                    </span>
                                                </td>
                                                <td class="text-center">
                                                    <div class="btn-group" role="group">
                                                        <a href="cetak_daftar_hadir.php?id=<?= $row['id'] ?>" 
                                                           target="_blank" 
                                                           class="btn btn-sm btn-success"
                                                           title="Cetak">
                                                            <i class="fas fa-print"></i>
                                                        </a>
                                                        <a href="?edit_id=<?= $row['id'] ?>" 
                                                           class="btn btn-sm btn-warning"
                                                           title="Edit">
                                                            <i class="fas fa-edit"></i>
                                                        </a>
                                                        <button class="btn btn-sm btn-danger btn-delete" 
                                                                data-id="<?= $row['id'] ?>"
                                                                data-judul="<?= htmlspecialchars($row['judul']) ?>"
                                                                title="Hapus">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>

                                <!-- PAGINATION -->
                                <?php if ($total_pages > 1): ?>
                                <nav aria-label="Page navigation" class="mt-4">
                                    <ul class="pagination justify-content-center">
                                        <!-- Previous button -->
                                        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                                            <a class="page-link" 
                                               href="?page=<?= $page-1 ?>&search=<?= urlencode($search) ?>&limit=<?= $limit ?>" 
                                               aria-label="Previous">
                                                <span aria-hidden="true">&laquo;</span>
                                                <span class="sr-only">Previous</span>
                                            </a>
                                        </li>
                                        
                                        <!-- Page numbers -->
                                        <?php
                                        $start_page = max(1, $page - 2);
                                        $end_page = min($total_pages, $page + 2);
                                        
                                        if ($start_page > 1) {
                                            echo '<li class="page-item"><a class="page-link" href="?page=1&search=' . urlencode($search) . '&limit=' . $limit . '">1</a></li>';
                                            if ($start_page > 2) {
                                                echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                                            }
                                        }
                                        
                                        for ($i = $start_page; $i <= $end_page; $i++) {
                                            $active = $i == $page ? 'active' : '';
                                            echo '<li class="page-item ' . $active . '"><a class="page-link" href="?page=' . $i . '&search=' . urlencode($search) . '&limit=' . $limit . '">' . $i . '</a></li>';
                                        }
                                        
                                        if ($end_page < $total_pages) {
                                            if ($end_page < $total_pages - 1) {
                                                echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                                            }
                                            echo '<li class="page-item"><a class="page-link" href="?page=' . $total_pages . '&search=' . urlencode($search) . '&limit=' . $limit . '">' . $total_pages . '</a></li>';
                                        }
                                        ?>
                                        
                                        <!-- Next button -->
                                        <li class="page-item <?= $page >= $total_pages ? 'disabled' : '' ?>">
                                            <a class="page-link" 
                                               href="?page=<?= $page+1 ?>&search=<?= urlencode($search) ?>&limit=<?= $limit ?>" 
                                               aria-label="Next">
                                                <span aria-hidden="true">&raquo;</span>
                                                <span class="sr-only">Next</span>
                                            </a>
                                        </li>
                                    </ul>
                                    <div class="text-center text-muted mt-2">
                                        Menampilkan <?= count($daftar_hadir) ?> dari <?= $total_rows ?> data
                                        (Halaman <?= $page ?> dari <?= $total_pages ?>)
                                    </div>
                                </nav>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <!-- /.container-fluid -->

        <?php
        // Include footer
        include 'footer.php';
        ?>
    </div>
    <!-- End of Main Content -->
</div>
<!-- End of Content Wrapper -->

<!-- Delete Confirmation Modal -->
<div class="modal fade" id="deleteModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title">
                    <i class="fas fa-exclamation-triangle mr-2"></i>Konfirmasi Hapus
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <p>Apakah Anda yakin ingin menghapus daftar hadir untuk:</p>
                <p class="font-weight-bold text-center" id="deleteJudul"></p>
                <p class="text-danger text-center">
                    <i class="fas fa-exclamation-circle mr-1"></i>
                    Tindakan ini tidak dapat dibatalkan!
                </p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button>
                <a id="deleteConfirmBtn" href="#" class="btn btn-danger">
                    <i class="fas fa-trash mr-1"></i> Hapus
                </a>
            </div>
        </div>
    </div>
</div>

<style>
.table-responsive { overflow-x: auto; }
.btn-group .btn { margin-right: 2px; }
.btn-group .btn:last-child { margin-right: 0; }
</style>

<script>
$(document).ready(function() {
    // Refresh button
    $('#refreshBtn').click(function() {
        location.reload();
    });
    
    // Delete button handler
    $(document).on('click', '.btn-delete', function() {
        var id = $(this).data('id');
        var judul = $(this).data('judul');
        
        $('#deleteJudul').text(judul);
        $('#deleteConfirmBtn').attr('href', '?delete_id=' + id);
        $('#deleteModal').modal('show');
    });
    
    // Form validation
    $('#daftarHadirForm').submit(function(e) {
        var isValid = true;
        
        // Clear previous error styles
        $('.form-control').removeClass('is-invalid');
        $('.invalid-feedback').remove();
        
        // Validate required fields
        $('.form-control[required]').each(function() {
            if ($(this).val().trim() === '') {
                isValid = false;
                $(this).addClass('is-invalid');
                $(this).after('<div class="invalid-feedback">Field ini wajib diisi</div>');
            }
        });
        
        // Validate jumlah peserta
        var jumlahPeserta = $('#jumlah_peserta').val();
        if (jumlahPeserta < 1 || jumlahPeserta > 500) {
            isValid = false;
            $('#jumlah_peserta').addClass('is-invalid');
            $('#jumlah_peserta').after('<div class="invalid-feedback">Jumlah peserta harus antara 1-500</div>');
        }
        
        if (!isValid) {
            e.preventDefault();
            // Scroll to first error
            $('.is-invalid').first().focus();
        }
    });
    
    // Auto-focus pada form input ketika edit mode
    <?php if ($edit_mode): ?>
    setTimeout(function() {
        $('#judul').focus();
    }, 100);
    <?php endif; ?>
});
</script>
</body>
</html>
<?php
// Tutup koneksi database
$koneksi->close();
?>
