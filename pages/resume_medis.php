<?php
// =============================================================================
// RESUME MEDIS UNTUK PETUGAS - SISTEM MCU
// =============================================================================
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

session_start();

// Validasi session untuk petugas (role admin)
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

include '../conf/koneksi.php';

if ($koneksi->connect_error) {
    die("Database Error: " . $koneksi->connect_error);
}

$koneksi->set_charset("utf8mb4");

$notif = '';

// =============================================================================
// PROSES UPLOAD PDF RESUME MEDIS
// =============================================================================
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['upload_pdf'])) {
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/json');
    
    $response = ['success' => false, 'error' => ''];
    
    try {
        $resume_id = isset($_POST['resume_id']) ? intval($_POST['resume_id']) : 0;
        
        if ($resume_id <= 0) {
            throw new Exception('ID Resume tidak valid');
        }
        
        // Ambil data resume dan cek apakah sudah lengkap
        $query_data = $koneksi->prepare("
            SELECT r.id, r.no_rkm_medis, r.registrasi_mcu_id, r.file_pdf, r.is_complete,
                   p.nm_pasien
            FROM resume_medis r
            JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
            WHERE r.id = ?
        ");
        $query_data->bind_param('i', $resume_id);
        $query_data->execute();
        $result_data = $query_data->get_result();
        
        if ($result_data->num_rows == 0) {
            throw new Exception('Data resume medis tidak ditemukan');
        }
        
        $data_resume = $result_data->fetch_assoc();
        
        // Jika belum lengkap, tidak boleh upload PDF
        if ($data_resume['is_complete'] != 1) {
            throw new Exception('Resume medis belum lengkap, tidak dapat upload PDF');
        }
        
        $registrasi_id = $data_resume['registrasi_mcu_id'];
        $no_rkm_medis = $data_resume['no_rkm_medis'];
        
        if (!isset($_FILES['pdf_file']) || $_FILES['pdf_file']['error'] !== UPLOAD_ERR_OK) {
            $error_messages = [
                UPLOAD_ERR_INI_SIZE => 'Ukuran file melebihi batas server',
                UPLOAD_ERR_FORM_SIZE => 'Ukuran file terlalu besar',
                UPLOAD_ERR_PARTIAL => 'File hanya terupload sebagian',
                UPLOAD_ERR_NO_FILE => 'Tidak ada file yang diupload',
                UPLOAD_ERR_NO_TMP_DIR => 'Folder temporary tidak ditemukan',
                UPLOAD_ERR_CANT_WRITE => 'Gagal menulis file',
                UPLOAD_ERR_EXTENSION => 'Upload file ditolak'
            ];
            $error_code = isset($_FILES['pdf_file']['error']) ? $_FILES['pdf_file']['error'] : UPLOAD_ERR_NO_FILE;
            throw new Exception($error_messages[$error_code] ?? 'Upload gagal');
        }
        
        $file_tmp = $_FILES['pdf_file']['tmp_name'];
        $file_name = $_FILES['pdf_file']['name'];
        $file_size = $_FILES['pdf_file']['size'];
        $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
        
        if ($file_ext !== 'pdf') {
            throw new Exception('Hanya file PDF yang diperbolehkan');
        }
        
        $max_size = 5 * 1024 * 1024;
        if ($file_size > $max_size) {
            throw new Exception('Ukuran file maksimal 5MB');
        }
        
        // Tentukan direktori upload
        $upload_dir = dirname(dirname(__FILE__)) . '/uploads/resume_pdf/';
        
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        
        if (!is_writable($upload_dir)) {
            chmod($upload_dir, 0777);
            if (!is_writable($upload_dir)) {
                throw new Exception('Direktori upload tidak dapat ditulis');
            }
        }
        
        // Hapus file lama jika ada
        if (!empty($data_resume['file_pdf'])) {
            $old_file = $upload_dir . $data_resume['file_pdf'];
            if (file_exists($old_file)) {
                unlink($old_file);
            }
        }
        
        // Buat nama file baru
        $new_filename = sprintf(
            'resume_%d_%s_%s.pdf',
            $registrasi_id,
            $no_rkm_medis,
            date('Ymd_His')
        );
        
        $new_filename = preg_replace('/[^a-zA-Z0-9_.-]/', '_', $new_filename);
        $upload_path = $upload_dir . $new_filename;
        
        if (move_uploaded_file($file_tmp, $upload_path)) {
            $update = $koneksi->prepare("UPDATE resume_medis SET file_pdf = ? WHERE id = ?");
            $update->bind_param('si', $new_filename, $resume_id);
            
            if ($update->execute()) {
                $response = [
                    'success' => true,
                    'message' => 'File PDF berhasil diupload',
                    'filename' => $new_filename,
                    'resume_id' => $resume_id
                ];
            } else {
                if (file_exists($upload_path)) {
                    unlink($upload_path);
                }
                throw new Exception('Gagal menyimpan ke database');
            }
        } else {
            throw new Exception('Gagal mengupload file');
        }
        
    } catch (Exception $e) {
        $response = [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
    
    echo json_encode($response);
    exit;
}

// =============================================================================
// PROSES HAPUS PDF RESUME MEDIS
// =============================================================================
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['delete_pdf'])) {
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/json');
    
    $response = ['success' => false, 'error' => ''];
    
    try {
        $resume_id = isset($_POST['resume_id']) ? intval($_POST['resume_id']) : 0;
        
        if ($resume_id <= 0) {
            throw new Exception('ID tidak valid');
        }
        
        $query = $koneksi->prepare("SELECT file_pdf FROM resume_medis WHERE id = ?");
        $query->bind_param('i', $resume_id);
        $query->execute();
        $result = $query->get_result();
        $data = $result->fetch_assoc();
        
        if ($data && !empty($data['file_pdf'])) {
            $upload_dir = dirname(dirname(__FILE__)) . '/uploads/resume_pdf/';
            $file_path = $upload_dir . $data['file_pdf'];
            
            if (file_exists($file_path)) {
                unlink($file_path);
            }
            
            $update = $koneksi->prepare("UPDATE resume_medis SET file_pdf = NULL WHERE id = ?");
            $update->bind_param('i', $resume_id);
            
            if ($update->execute()) {
                $response = [
                    'success' => true, 
                    'message' => 'File PDF berhasil dihapus'
                ];
            } else {
                throw new Exception('Gagal menghapus dari database');
            }
        } else {
            throw new Exception('File tidak ditemukan');
        }
        
    } catch (Exception $e) {
        $response = [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
    
    echo json_encode($response);
    exit;
}

// =============================================================================
// PROSES HAPUS RESUME MEDIS
// =============================================================================
if (isset($_GET['delete_id'])) {
    $id = $_GET['delete_id'];
    try {
        // Cek apakah ada file PDF
        $query = $koneksi->prepare("SELECT file_pdf FROM resume_medis WHERE id = ?");
        $query->bind_param('i', $id);
        $query->execute();
        $result = $query->get_result();
        $data = $result->fetch_assoc();
        
        if ($data && !empty($data['file_pdf'])) {
            $upload_dir = dirname(dirname(__FILE__)) . '/uploads/resume_pdf/';
            $file_path = $upload_dir . $data['file_pdf'];
            if (file_exists($file_path)) {
                unlink($file_path);
            }
        }
        
        $sql = "DELETE FROM resume_medis WHERE id = ?";
        $stmt = $koneksi->prepare($sql);
        $stmt->bind_param('i', $id);
        if ($stmt->execute()) {
            $_SESSION['success_message'] = 'Resume medis berhasil dihapus';
        } else {
            throw new Exception("Error deleting resume");
        }
    } catch (Exception $e) {
        $_SESSION['error_message'] = $e->getMessage();
    }
    
    // Redirect dengan mempertahankan filter
    $redirect_url = "resume_medis.php";
    $params = [];
    if (isset($_GET['search'])) $params['search'] = $_GET['search'];
    if (isset($_GET['status'])) $params['status'] = $_GET['status'];
    if (isset($_GET['limit'])) $params['limit'] = $_GET['limit'];
    if (isset($_GET['page'])) $params['page'] = $_GET['page'];
    
    if (!empty($params)) {
        $redirect_url .= "?" . http_build_query($params);
    }
    
    header("Location: " . $redirect_url);
    exit;
}

// =============================================================================
// NOTIFIKASI
// =============================================================================
if (isset($_SESSION['success_message'])) {
    $notif = '<div class="alert alert-success alert-dismissible fade show">' . $_SESSION['success_message'] . '<button type="button" class="close" data-dismiss="alert">&times;</button></div>';
    unset($_SESSION['success_message']);
}
if (isset($_SESSION['error_message'])) {
    $notif = '<div class="alert alert-danger alert-dismissible fade show">' . $_SESSION['error_message'] . '<button type="button" class="close" data-dismiss="alert">&times;</button></div>';
    unset($_SESSION['error_message']);
}

// =============================================================================
// FILTER DAN PAGINATION
// =============================================================================
$search = isset($_GET['search']) ? $_GET['search'] : '';
$status_filter = isset($_GET['status']) ? $_GET['status'] : 'semua'; // semua, lengkap, belum_lengkap
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = isset($_GET['limit']) && is_numeric($_GET['limit']) ? (int)$_GET['limit'] : 10;
$offset = ($page - 1) * $limit;

// Query untuk mengambil SEMUA data resume medis dari tabel resume_medis
$query_count = "SELECT COUNT(r.id) as total
        FROM resume_medis r 
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis 
        JOIN registrasi_mcu rm ON r.registrasi_mcu_id = rm.id 
        LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan 
        LEFT JOIN dokter d ON r.dokter_nik = d.nik 
        WHERE 1=1";

$query_data = "SELECT r.*, p.nm_pasien, IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan, 
                      rm.tanggal as tanggal_registrasi, d.nama as nama_dokter, d.sip as sip_dokter 
        FROM resume_medis r 
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis 
        JOIN registrasi_mcu rm ON r.registrasi_mcu_id = rm.id 
        LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan 
        LEFT JOIN dokter d ON r.dokter_nik = d.nik 
        WHERE 1=1";

// Filter status
if ($status_filter == 'lengkap') {
    $query_count .= " AND r.is_complete = 1";
    $query_data .= " AND r.is_complete = 1";
} elseif ($status_filter == 'belum_lengkap') {
    $query_count .= " AND r.is_complete = 0";
    $query_data .= " AND r.is_complete = 0";
}

// Filter pencarian
if (!empty($search)) {
    $search_term = "%" . $search . "%";
    $query_count .= " AND (p.nm_pasien LIKE ? OR r.no_rkm_medis LIKE ? OR pr.nama_perusahaan LIKE ? OR d.nama LIKE ?)";
    $query_data .= " AND (p.nm_pasien LIKE ? OR r.no_rkm_medis LIKE ? OR pr.nama_perusahaan LIKE ? OR d.nama LIKE ?)";
}

$query_data .= " ORDER BY r.created_at DESC LIMIT ? OFFSET ?";

$resume_list = [];
$total_rows = 0;
$total_pages = 0;

try {
    // Hitung total
    $count_stmt = $koneksi->prepare($query_count);
    if (!empty($search)) {
        $count_stmt->bind_param('ssss', $search_term, $search_term, $search_term, $search_term);
    }
    $count_stmt->execute();
    $count_result = $count_stmt->get_result();
    if ($count_row = $count_result->fetch_assoc()) {
        $total_rows = $count_row['total'];
        $total_pages = ceil($total_rows / $limit);
    }
    
    // Ambil data
    $stmt = $koneksi->prepare($query_data);
    if (!empty($search)) {
        $stmt->bind_param('ssssii', $search_term, $search_term, $search_term, $search_term, $limit, $offset);
    } else {
        $stmt->bind_param('ii', $limit, $offset);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $resume_list[] = $row;
    }
} catch (Exception $e) {
    $notif .= '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
}

// Hitung statistik dari tabel resume_medis
$count_complete = $koneksi->query("SELECT COUNT(*) as total FROM resume_medis WHERE is_complete = 1")->fetch_assoc()['total'];
$count_incomplete = $koneksi->query("SELECT COUNT(*) as total FROM resume_medis WHERE is_complete = 0")->fetch_assoc()['total'];

include 'header.php';
include 'sidebar.php';
?>

<!-- Content Wrapper -->
<div id="content-wrapper" class="d-flex flex-column">
    <div id="content">
        <?php include 'navbar.php'; ?>
        
        <div class="container-fluid">
            <div class="d-sm-flex align-items-center justify-content-between mb-4">
                <h1 class="h3 mb-0 text-gray-800">
                    <i class="fas fa-file-medical-alt mr-2"></i>Resume Medis
                </h1>
                <div class="text-muted small"><?php echo date('l, d F Y'); ?></div>
            </div>

            <?= $notif ?>

            <!-- Statistik Cards -->
            <div class="row">
                <div class="col-lg-4 mb-4">
                    <div class="card border-left-primary shadow h-100 py-2">
                        <div class="card-body">
                            <div class="row no-gutters align-items-center">
                                <div class="col mr-2">
                                    <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                                        Total Resume</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800"><?= $total_rows ?></div>
                                </div>
                                <div class="col-auto">
                                    <i class="fas fa-file-alt fa-2x text-gray-300"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-4 mb-4">
                    <div class="card border-left-success shadow h-100 py-2">
                        <div class="card-body">
                            <div class="row no-gutters align-items-center">
                                <div class="col mr-2">
                                    <div class="text-xs font-weight-bold text-success text-uppercase mb-1">
                                        Resume Lengkap</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800"><?= $count_complete ?></div>
                                </div>
                                <div class="col-auto">
                                    <i class="fas fa-check-circle fa-2x text-gray-300"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-4 mb-4">
                    <div class="card border-left-warning shadow h-100 py-2">
                        <div class="card-body">
                            <div class="row no-gutters align-items-center">
                                <div class="col mr-2">
                                    <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">
                                        Belum Lengkap</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800"><?= $count_incomplete ?></div>
                                </div>
                                <div class="col-auto">
                                    <i class="fas fa-clock fa-2x text-gray-300"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Filter Card -->
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">
                        <i class="fas fa-filter mr-2"></i>Filter Data
                    </h6>
                </div>
                <div class="card-body">
                    <form method="get" class="row">
                        <div class="col-md-4 mb-3">
                            <label class="font-weight-bold">Pencarian</label>
                            <div class="input-group">
                                <div class="input-group-prepend">
                                    <span class="input-group-text"><i class="fas fa-search"></i></span>
                                </div>
                                <input type="text" name="search" class="form-control" 
                                       placeholder="Nama pasien, No. RM, Perusahaan, Dokter..." 
                                       value="<?= htmlspecialchars($search) ?>">
                            </div>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="font-weight-bold">Status Resume</label>
                            <select name="status" class="form-control">
                                <option value="semua" <?= $status_filter == 'semua' ? 'selected' : '' ?>>Semua</option>
                                <option value="lengkap" <?= $status_filter == 'lengkap' ? 'selected' : '' ?>>Lengkap</option>
                                <option value="belum_lengkap" <?= $status_filter == 'belum_lengkap' ? 'selected' : '' ?>>Belum Lengkap</option>
                            </select>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="font-weight-bold">Jumlah per Halaman</label>
                            <select name="limit" class="form-control" onchange="this.form.submit()">
                                <option value="10" <?= $limit == 10 ? 'selected' : '' ?>>10 data</option>
                                <option value="25" <?= $limit == 25 ? 'selected' : '' ?>>25 data</option>
                                <option value="50" <?= $limit == 50 ? 'selected' : '' ?>>50 data</option>
                                <option value="100" <?= $limit == 100 ? 'selected' : '' ?>>100 data</option>
                            </select>
                        </div>
                        <div class="col-md-2 mb-3">
                            <label class="font-weight-bold">&nbsp;</label>
                            <div>
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="fas fa-search mr-1"></i> Filter
                                </button>
                            </div>
                        </div>
                        <?php if (!empty($search) || $status_filter != 'semua'): ?>
                        <div class="col-md-12">
                            <a href="resume_medis.php" class="btn btn-outline-secondary btn-sm">
                                <i class="fas fa-times mr-1"></i> Reset Filter
                            </a>
                        </div>
                        <?php endif; ?>
                    </form>
                </div>
            </div>

            <!-- Data Table -->
            <div class="card shadow mb-4">
                <div class="card-header py-3 d-flex justify-content-between align-items-center">
                    <h6 class="m-0 font-weight-bold text-primary">
                        <i class="fas fa-list mr-2"></i>Data Resume Medis
                    </h6>
                    <div>
                        <span class="badge badge-info">Total: <?= $total_rows ?> Data</span>
                    </div>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover">
                            <thead class="thead-light">
                                <tr>
                                    <th class="text-center">No</th>
                                    <th>No. RM</th>
                                    <th>Nama Pasien</th>
                                    <th>Perusahaan</th>
                                    <th>Tgl. Registrasi</th>
                                    <th>Kategori</th>
                                    <th>Derajad Kesehatan</th>
                                    <th>Dokter</th>
                                    <th>Status</th>
                                    <th class="text-center">Status PDF</th>
                                    <th class="text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($resume_list)): ?>
                                    <tr>
                                        <td colspan="11" class="text-center py-4">
                                            <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                                            <p class="text-muted">Tidak ada data resume medis</p>
                                            <small class="text-muted">Data akan muncul setelah dokter mengisi resume medis pasien</small>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php 
                                    $start_number = ($page - 1) * $limit + 1;
                                    foreach ($resume_list as $i => $row): 
                                        $categoryClass = 'secondary';
                                        if ($row['kategori'] == 'FIT TO WORK') $categoryClass = 'success';
                                        elseif ($row['kategori'] == 'UNFIT') $categoryClass = 'danger';
                                        elseif ($row['kategori'] == 'TEMPORARY UNFIT') $categoryClass = 'warning';
                                        elseif ($row['kategori'] == 'FIT WITH NOTE') $categoryClass = 'info';
                                        elseif ($row['kategori'] == 'FIT WITH RESTRICTION') $categoryClass = 'primary';
                                        
                                        $derajad_class = '';
                                        if (!empty($row['derajad_kesehatan'])) {
                                            $derajadMap = [
                                                'P1' => 'success', 'P2' => 'success', 'P3' => 'info',
                                                'P4' => 'warning', 'P5' => 'warning', 'P6' => 'danger', 'P7' => 'danger'
                                            ];
                                            $derajad_class = $derajadMap[$row['derajad_kesehatan']] ?? 'secondary';
                                        }
                                    ?>
                                    <tr>
                                        <td class="text-center"><?= $start_number + $i ?></td>
                                        <td class="text-center">
                                            <span class="badge badge-primary"><?= htmlspecialchars($row['no_rkm_medis']) ?></span>
                                        </td>
                                        <td><?= htmlspecialchars($row['nm_pasien']) ?></td>
                                        <td><?= htmlspecialchars($row['perusahaan'] ?? '-') ?></td>
                                        <td><?= date('d-m-Y', strtotime($row['tanggal_registrasi'])) ?></td>
                                        <td>
                                            <?php if (!empty($row['kategori'])): ?>
                                                <span class="badge badge-<?= $categoryClass ?>">
                                                    <?= htmlspecialchars($row['kategori']) ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="badge badge-secondary">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (!empty($row['derajad_kesehatan'])): ?>
                                                <span class="badge badge-<?= $derajad_class ?>">
                                                    <?= htmlspecialchars($row['derajad_kesehatan']) ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="badge badge-secondary">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= htmlspecialchars($row['nama_dokter'] ?? '-') ?></td>
                                        <td class="text-center">
                                            <?php if ($row['is_complete'] == 1): ?>
                                                <span class="badge badge-success">
                                                    <i class="fas fa-check-circle mr-1"></i>Lengkap
                                                </span>
                                            <?php else: ?>
                                                <span class="badge badge-warning">
                                                    <i class="fas fa-exclamation-triangle mr-1"></i>Belum Lengkap
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center" id="pdf-status-<?= $row['id'] ?>">
                                            <?php if (!empty($row['file_pdf'])): ?>
                                                <span class="badge badge-success">
                                                    <i class="fas fa-check-circle mr-1"></i>Sudah Upload
                                                </span>
                                            <?php else: ?>
                                                <span class="badge badge-secondary">
                                                    <i class="fas fa-file-pdf mr-1"></i>Belum Upload
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center">
                                            <!-- Tombol Detail (SEMUA STATUS) -->
                                            <button class="btn btn-sm btn-info btn-detail" 
                                                    data-id="<?= $row['id'] ?>" 
                                                    title="Detail Resume">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            
                                            <!-- Tombol Cetak (HANYA UNTUK RESUME LENGKAP) -->
                                            <?php if ($row['is_complete'] == 1): ?>
                                                <a href="cetak_resume.php?registrasi_mcu_id=<?= $row['registrasi_mcu_id'] ?>" 
                                                   target="_blank" 
                                                   class="btn btn-sm btn-success" 
                                                   title="Cetak Resume">
                                                    <i class="fas fa-print"></i>
                                                </a>
                                                
                                                <!-- Tombol Upload PDF (HANYA UNTUK RESUME LENGKAP) -->
                                                <button class="btn btn-sm <?= !empty($row['file_pdf']) ? 'btn-secondary' : 'btn-primary' ?> btn-upload-pdf" 
                                                        data-id="<?= $row['id'] ?>" 
                                                        data-nama="<?= htmlspecialchars($row['nm_pasien']) ?>"
                                                        data-status="<?= $row['is_complete'] ?>"
                                                        title="<?= !empty($row['file_pdf']) ? 'Upload Ulang PDF' : 'Upload PDF' ?>">
                                                    <i class="fas fa-file-pdf"></i>
                                                    <?= empty($row['file_pdf']) ? 'Upload' : 'Update' ?>
                                                </button>
                                                
                                                <!-- Tombol Lihat PDF (JIKA SUDAH UPLOAD) -->
                                                <?php if (!empty($row['file_pdf'])): ?>
                                                    <a href="../uploads/resume_pdf/<?= urlencode($row['file_pdf']) ?>" 
                                                       target="_blank" 
                                                       class="btn btn-sm btn-info" 
                                                       title="Lihat PDF">
                                                        <i class="fas fa-eye"></i>
                                                    </a>
                                                    
                                                    <!-- Tombol Hapus PDF -->
                                                    <button class="btn btn-sm btn-danger btn-delete-pdf" 
                                                            data-id="<?= $row['id'] ?>" 
                                                            title="Hapus PDF">
                                                        <i class="fas fa-trash-alt"></i>
                                                    </button>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <!-- Tooltip untuk resume belum lengkap -->
                                                <span class="text-muted small ml-1" title="Resume belum lengkap, tidak bisa dicetak atau upload PDF">
                                                    <i class="fas fa-lock"></i>
                                                </span>
                                            <?php endif; ?>
                                            
                                            <!-- Tombol Hapus Resume (SEMUA STATUS) -->
                                            <button type="button" class="btn btn-sm btn-danger btn-delete" 
                                                    data-id="<?= $row['id'] ?>" 
                                                    data-nama="<?= htmlspecialchars($row['nm_pasien']) ?>"
                                                    title="Hapus Resume">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <?php if ($total_pages > 1): ?>
                    <nav aria-label="Page navigation" class="mt-4">
                        <ul class="pagination justify-content-center">
                            <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                                <a class="page-link" href="?page=<?= $page-1 ?>&search=<?= urlencode($search) ?>&status=<?= $status_filter ?>&limit=<?= $limit ?>">
                                    <i class="fas fa-chevron-left"></i>
                                </a>
                            </li>
                            <?php
                            $start_page = max(1, $page - 2);
                            $end_page = min($total_pages, $page + 2);
                            
                            if ($start_page > 1) {
                                echo '<li class="page-item"><a class="page-link" href="?page=1&search=' . urlencode($search) . '&status=' . $status_filter . '&limit=' . $limit . '">1</a></li>';
                                if ($start_page > 2) {
                                    echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                                }
                            }
                            
                            for ($i = $start_page; $i <= $end_page; $i++) {
                                $active = $i == $page ? 'active' : '';
                                echo '<li class="page-item ' . $active . '"><a class="page-link" href="?page=' . $i . '&search=' . urlencode($search) . '&status=' . $status_filter . '&limit=' . $limit . '">' . $i . '</a></li>';
                            }
                            
                            if ($end_page < $total_pages) {
                                if ($end_page < $total_pages - 1) {
                                    echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                                }
                                echo '<li class="page-item"><a class="page-link" href="?page=' . $total_pages . '&search=' . urlencode($search) . '&status=' . $status_filter . '&limit=' . $limit . '">' . $total_pages . '</a></li>';
                            }
                            ?>
                            <li class="page-item <?= $page >= $total_pages ? 'disabled' : '' ?>">
                                <a class="page-link" href="?page=<?= $page+1 ?>&search=<?= urlencode($search) ?>&status=<?= $status_filter ?>&limit=<?= $limit ?>">
                                    <i class="fas fa-chevron-right"></i>
                                </a>
                            </li>
                        </ul>
                        <div class="text-center text-muted mt-2">
                            Menampilkan <?= count($resume_list) ?> dari <?= $total_rows ?> data
                            (Halaman <?= $page ?> dari <?= $total_pages ?>)
                        </div>
                    </nav>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <?php include 'footer.php'; ?>
    </div>
</div>

<!-- Modal Detail Resume -->
<div class="modal fade" id="detailModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title">
                    <i class="fas fa-file-medical-alt mr-2"></i>Detail Resume Medis
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body" id="modalContent">
                <div class="text-center py-4">
                    <i class="fas fa-spinner fa-spin fa-2x"></i>
                    <p>Memuat data...</p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Upload PDF -->
<div class="modal fade" id="uploadPdfModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title">
                    <i class="fas fa-file-pdf mr-2"></i>Upload File PDF Resume Medis
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form id="uploadPdfForm" enctype="multipart/form-data">
                <div class="modal-body">
                    <input type="hidden" name="resume_id" id="upload_resume_id">
                    <input type="hidden" name="upload_pdf" value="1">
                    <div class="form-group">
                        <label class="font-weight-bold">Pasien:</label>
                        <p class="form-control-static" id="upload_pasien_nama">-</p>
                    </div>
                    <div class="form-group">
                        <label class="font-weight-bold">Pilih File PDF <span class="text-danger">*</span></label>
                        <input type="file" name="pdf_file" id="pdf_file" class="form-control-file" accept=".pdf" required>
                        <small class="form-text text-muted">Maksimal ukuran file 5MB, format PDF</small>
                    </div>
                    <div id="uploadProgress" class="progress mt-2" style="display:none;">
                        <div class="progress-bar progress-bar-striped progress-bar-animated" role="progressbar" style="width: 100%">Mengupload...</div>
                    </div>
                    <div id="uploadResult" class="mt-2"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary" id="btnUpload">
                        <i class="fas fa-upload mr-1"></i>Upload
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Delete Confirmation -->
<div class="modal fade" id="deleteModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Konfirmasi Hapus</h5>
                <button type="button" class="close" data-dismiss="modal">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <p>Apakah Anda yakin ingin menghapus resume medis untuk pasien <span id="deleteNamaPasien"></span>?</p>
                <div class="alert alert-warning">
                    <i class="fas fa-exclamation-triangle mr-2"></i>
                    <strong>Perhatian:</strong> File PDF yang terkait juga akan dihapus.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button>
                <a href="#" id="confirmDelete" class="btn btn-danger">Hapus</a>
            </div>
        </div>
    </div>
</div>

<script src="../assets/sb-admin-2/vendor/jquery/jquery.min.js"></script>
<script src="../assets/sb-admin-2/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="../assets/sb-admin-2/js/sb-admin-2.min.js"></script>

<style>
    .badge-pill {
        font-size: 0.8rem;
        padding: 0.3rem 0.6rem;
    }
    .btn-action {
        padding: 0.25rem 0.5rem;
        font-size: 0.75rem;
        line-height: 1.5;
        border-radius: 0.2rem;
        margin: 0 2px;
    }
    .status-badge {
        font-size: 0.75rem;
        font-weight: 500;
        padding: 0.375em 0.75em;
    }
</style>

<script>
$(document).ready(function() {
    // Tombol Detail
    $(document).on('click', '.btn-detail', function() {
        var id = $(this).data('id');
        $('#detailModal').modal('show');
        
        $.ajax({
            url: 'detail_resume.php',
            type: 'GET',
            data: {id: id},
            success: function(response) {
                $('#modalContent').html(response);
            },
            error: function() {
                $('#modalContent').html('<div class="alert alert-danger">Gagal memuat data</div>');
            }
        });
    });
    
    // Tombol Delete Resume
    $(document).on('click', '.btn-delete', function(e) {
        e.preventDefault();
        var id = $(this).data('id');
        var nama = $(this).data('nama');
        
        $('#deleteNamaPasien').text(nama);
        
        // Buat URL delete dengan mempertahankan filter
        var currentUrl = new URL(window.location.href);
        var params = new URLSearchParams(currentUrl.search);
        params.set('delete_id', id);
        
        $('#confirmDelete').attr('href', '?' + params.toString());
        $('#deleteModal').modal('show');
    });
    
    // Upload PDF
    $(document).on('click', '.btn-upload-pdf', function() {
        var resume_id = $(this).data('id');
        var nama_pasien = $(this).data('nama');
        var status = $(this).data('status');
        
        if (status != 1) {
            alert('Resume medis belum lengkap, tidak dapat upload PDF.');
            return;
        }
        
        $('#upload_resume_id').val(resume_id);
        $('#upload_pasien_nama').text(nama_pasien);
        $('#pdf_file').val('');
        $('#uploadResult').html('');
        $('#uploadProgress').hide();
        $('#uploadPdfModal').modal('show');
    });
    
    $('#uploadPdfForm').on('submit', function(e) {
        e.preventDefault();
        
        var formData = new FormData(this);
        var fileInput = $('#pdf_file')[0];
        
        if (!fileInput.files || fileInput.files.length === 0) {
            $('#uploadResult').html('<div class="alert alert-danger">Silakan pilih file PDF terlebih dahulu</div>');
            return;
        }
        
        var file = fileInput.files[0];
        if (file.type !== 'application/pdf') {
            $('#uploadResult').html('<div class="alert alert-danger">Hanya file PDF yang diperbolehkan</div>');
            return;
        }
        
        if (file.size > 5 * 1024 * 1024) {
            $('#uploadResult').html('<div class="alert alert-danger">Ukuran file maksimal 5MB</div>');
            return;
        }
        
        $('#uploadProgress').show();
        $('#btnUpload').prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-1"></i>Uploading...');
        $('#uploadResult').html('');
        
        $.ajax({
            url: 'resume_medis.php',
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    $('#uploadResult').html('<div class="alert alert-success">' + response.message + '</div>');
                    
                    var statusCell = $('#pdf-status-' + response.resume_id);
                    statusCell.html('<span class="badge badge-success"><i class="fas fa-check-circle mr-1"></i>Sudah Upload</span>');
                    
                    var uploadBtn = $('.btn-upload-pdf[data-id="' + response.resume_id + '"]');
                    uploadBtn.removeClass('btn-primary').addClass('btn-secondary');
                    uploadBtn.html('<i class="fas fa-file-pdf"></i> Update');
                    
                    var actionCell = uploadBtn.closest('td');
                    if (actionCell.find('.btn-info[href*="resume_pdf/"]').length === 0) {
                        actionCell.append(`
                            <a href="../uploads/resume_pdf/${response.filename}" target="_blank" class="btn btn-sm btn-info" title="Lihat PDF">
                                <i class="fas fa-eye"></i>
                            </a>
                            <button class="btn btn-sm btn-danger btn-delete-pdf" data-id="${response.resume_id}" title="Hapus PDF">
                                <i class="fas fa-trash-alt"></i>
                            </button>
                        `);
                    } else {
                        actionCell.find('.btn-info[href*="resume_pdf/"]').attr('href', '../uploads/resume_pdf/' + response.filename);
                    }
                    
                    setTimeout(function() {
                        $('#uploadPdfModal').modal('hide');
                        location.reload();
                    }, 1500);
                } else {
                    $('#uploadResult').html('<div class="alert alert-danger">' + (response.error || 'Gagal upload') + '</div>');
                    $('#uploadProgress').hide();
                    $('#btnUpload').prop('disabled', false).html('<i class="fas fa-upload mr-1"></i>Upload');
                }
            },
            error: function(xhr, status, error) {
                console.error('AJAX Error:', xhr.responseText);
                $('#uploadResult').html('<div class="alert alert-danger">Terjadi kesalahan: ' + error + '</div>');
                $('#uploadProgress').hide();
                $('#btnUpload').prop('disabled', false).html('<i class="fas fa-upload mr-1"></i>Upload');
            }
        });
    });
    
    // Delete PDF
    $(document).on('click', '.btn-delete-pdf', function(e) {
        e.preventDefault();
        var resume_id = $(this).data('id');
        
        if (confirm('Yakin ingin menghapus file PDF ini?')) {
            $.ajax({
                url: 'resume_medis.php',
                type: 'POST',
                data: { delete_pdf: 1, resume_id: resume_id },
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        var statusCell = $('#pdf-status-' + resume_id);
                        statusCell.html('<span class="badge badge-secondary"><i class="fas fa-file-pdf mr-1"></i>Belum Upload</span>');
                        
                        var uploadBtn = $('.btn-upload-pdf[data-id="' + resume_id + '"]');
                        uploadBtn.removeClass('btn-secondary').addClass('btn-primary');
                        uploadBtn.html('<i class="fas fa-file-pdf"></i> Upload');
                        
                        var actionCell = uploadBtn.closest('td');
                        actionCell.find('.btn-info[href*="resume_pdf/"], .btn-delete-pdf').remove();
                        
                        alert(response.message);
                    } else {
                        alert('Gagal menghapus: ' + response.error);
                    }
                },
                error: function() {
                    alert('Terjadi kesalahan saat menghapus file');
                }
            });
        }
    });
    
    $('#uploadPdfModal').on('hidden.bs.modal', function() {
        $('#uploadPdfForm')[0].reset();
        $('#uploadResult').html('');
        $('#uploadProgress').hide();
        $('#btnUpload').prop('disabled', false).html('<i class="fas fa-upload mr-1"></i>Upload');
    });
});
</script>
