<?php
// =============================================================================
// REGISTRASI MCU - SISTEM MCU
// =============================================================================
// Set judul halaman untuk header.php
$page_title = "Registrasi MCU";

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
// 2. KONEKSI DATABASE
// =============================================================================

include '../conf/koneksi.php';

// Verify database connection
if ($koneksi->connect_error) {
    die("Database Error: " . $koneksi->connect_error);
}

// =============================================================================
// 3. INISIALISASI VARIABEL DAN FUNGSI
// =============================================================================

$notif = '';
$pasien_nama_success = '';
$pasien_no_rm_success = '';
$registration_id_success = '';
$show_success_modal = false;

// Query untuk dokter, tindakan, dan paket
$dokter = $koneksi->query("SELECT nik, nama FROM dokter ORDER BY nama ASC");
$tindakan = $koneksi->query("SELECT * FROM tindakan WHERE status = 'Aktif' ORDER BY kategori, nama_tindakan ASC");
$paket = $koneksi->query("SELECT * FROM paket ORDER BY nama_paket ASC");

// Ambil semua kategori tindakan yang unik
$kategori_tindakan = [];
if ($tindakan) {
    $tindakan->data_seek(0);
    while($row = $tindakan->fetch_assoc()) {
        $kategori = $row['kategori'] ?? 'Lainnya';
        if (!in_array($kategori, $kategori_tindakan)) {
            $kategori_tindakan[] = $kategori;
        }
    }
    $tindakan->data_seek(0);
}

// Pencarian pasien
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$perPage = 10;
$start = ($page > 1) ? ($page * $perPage) - $perPage : 0;

// Query untuk total data
$whereClause = '';
if (!empty($search)) {
    $whereClause = " WHERE (p.nm_pasien LIKE '%$search%' OR p.no_rkm_medis LIKE '%$search%' OR p.no_ktp LIKE '%$search%') ";
}

// Get total patients
$countSql = "SELECT COUNT(*) as total FROM pasien p LEFT JOIN perusahaan pr ON p.perusahaan_pasien = pr.kode_perusahaan $whereClause";
$countResult = $koneksi->query($countSql);
$total = $countResult->fetch_assoc()['total'];
$totalPages = ceil($total / $perPage);

// Validasi halaman
if ($page < 1) $page = 1;
if ($page > $totalPages && $totalPages > 0) $page = $totalPages;

// Get patients with pagination
$sql = "SELECT p.*, 
        COALESCE(pr.nama_perusahaan, '-') as nama_perusahaan,
        COALESCE(pr.kode_perusahaan, '-') as kode_perusahaan_join,
        COALESCE(p.perusahaan_pasien, '-') as perusahaan_pasien
    FROM pasien p 
    LEFT JOIN perusahaan pr ON p.perusahaan_pasien = pr.kode_perusahaan 
    $whereClause
    ORDER BY p.nm_pasien ASC 
    LIMIT $start, $perPage";

$all_patients = $koneksi->query($sql);

// =============================================================================
// 4. PROSES REGISTRASI MCU
// =============================================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['no_rkm_medis'])) {
    $no_rkm_medis = $_POST['no_rkm_medis'] ?? '';
    $dokter_nik = $_POST['dokter_nik'] ?? '';
    $jenis_pembiayaan = $_POST['jenis_pembiayaan'] ?? 'Mandiri';
    $paket_id = $_POST['paket_id'] !== '' ? (int)$_POST['paket_id'] : null;
    $tindakan_ids = $_POST['tindakan'] ?? [];

    // Dapatkan data pasien untuk notifikasi sukses
    $stmt_pasien_info = $koneksi->prepare("SELECT nm_pasien FROM pasien WHERE no_rkm_medis = ?");
    $stmt_pasien_info->bind_param("s", $no_rkm_medis);
    $stmt_pasien_info->execute();
    $stmt_pasien_info->bind_result($pasien_nama_success);
    $stmt_pasien_info->fetch();
    $stmt_pasien_info->close();
    
    $pasien_no_rm_success = $no_rkm_medis;

    // Dapatkan kode perusahaan pasien yang dipilih
    $kode_perusahaan = null;
    if ($jenis_pembiayaan === 'Perusahaan') {
        $stmt_pasien = $koneksi->prepare("SELECT perusahaan_pasien FROM pasien WHERE no_rkm_medis = ?");
        $stmt_pasien->bind_param("s", $no_rkm_medis);
        $stmt_pasien->execute();
        $stmt_pasien->bind_result($kode_perusahaan);
        $stmt_pasien->fetch();
        $stmt_pasien->close();
        
        // Validasi: jika perusahaan adalah P000 atau -, tampilkan notifikasi dan hentikan proses
        if ($kode_perusahaan === 'P000' || $kode_perusahaan === '-') {
            $notif = "<div class='alert alert-danger alert-dismissible fade show' role='alert'>
                        <i class='fas fa-exclamation-circle mr-2'></i> Registrasi tidak dapat dilanjutkan. Perusahaan pasien tidak valid untuk pembiayaan perusahaan. Silakan tentukan perusahaan melalui menu Data Pasien terlebih dahulu.
                        <button type='button' class='close' data-dismiss='alert' aria-label='Close'>
                            <span aria-hidden='true'>&times;</span>
                        </button>
                      </div>";
        }
    }

    // Hanya lanjutkan jika tidak ada error validasi perusahaan
    if (empty($notif)) {
        $total_harga = 0;
        if ($paket_id) {
            $stmt = $koneksi->prepare("SELECT harga FROM paket WHERE id = ?");
            $stmt->bind_param("i", $paket_id);
            $stmt->execute();
            $stmt->bind_result($harga_paket);
            $stmt->fetch();
            $stmt->close();
            $total_harga = $harga_paket;
        } else if (!empty($tindakan_ids)) {
            $ids_string = implode(',', array_map('intval', $tindakan_ids));
            $sql = "SELECT SUM(harga) FROM tindakan WHERE id IN ($ids_string)";
            $res = $koneksi->query($sql);
            $total_harga = $res ? $res->fetch_row()[0] ?? 0 : 0;
        }

        $tindakan_ids_str = !empty($tindakan_ids) ? implode(',', $tindakan_ids) : null;

        // Insert registrasi
        $stmt = $koneksi->prepare("INSERT INTO registrasi_mcu 
            (no_rkm_medis, dokter_nik, paket_id, tindakan_ids, total_harga, jenis_pembiayaan, kode_perusahaan, tanggal)
            VALUES (?, ?, ?, ?, ?, ?, ?, CURDATE())");
        
        if ($stmt) {
            $stmt->bind_param("ssissss",
                $no_rkm_medis,
                $dokter_nik,
                $paket_id,
                $tindakan_ids_str,
                $total_harga,
                $jenis_pembiayaan,
                $kode_perusahaan
            );

            if ($stmt->execute()) {
                $registration_id_success = $stmt->insert_id;
                
                $notif = "<div class='alert alert-success alert-dismissible fade show' role='alert'>
                            <i class='fas fa-check-circle mr-2'></i> Registrasi berhasil disimpan.
                            <button type='button' class='close' data-dismiss='alert' aria-label='Close'>
                                <span aria-hidden='true'>&times;</span>
                            </button>
                          </div>";
                
                // Set flag untuk menampilkan modal sukses
                $show_success_modal = true;
                
            } else {
                $notif = "<div class='alert alert-danger alert-dismissible fade show' role='alert'>
                            <i class='fas fa-exclamation-circle mr-2'></i> Gagal menyimpan: " . $stmt->error . "
                            <button type='button' class='close' data-dismiss='alert' aria-label='Close'>
                                <span aria-hidden='true'>&times;</span>
                            </button>
                          </div>";
            }

            $stmt->close();
        }
    }
}

// =============================================================================
// 5. INCLUDE KOMPONEN LAYOUT
// =============================================================================

// Include header dulu
include 'header.php';
?>

<?php
// Include sidebar
include 'sidebar.php';
?>

<!-- Content Wrapper -->
<div id="content-wrapper" class="d-flex flex-column">
    <!-- Main Content -->
    <div id="content">
        <?php
        // Include navbar
        include 'navbar.php';
        ?>
        
        <!-- Begin Page Content -->
        <div class="container-fluid">

            <!-- Page Heading -->
            <div class="d-sm-flex align-items-center justify-content-between mb-4">
                <h1 class="h3 mb-0 text-gray-800"><i class="fas fa-user-plus mr-2"></i>Registrasi MCU</h1>
                <div>
                    <div class="text-muted small"><?php echo date('l, d F Y'); ?></div>
                    <a href="pasien_mcu_terdaftar.php" class="btn btn-info mt-1">
                        <i class="fas fa-list mr-2"></i>Lihat Pasien Terdaftar
                    </a>
                </div>
            </div>

            <!-- Notifications -->
            <?php if ($notif): ?>
                <div class="notification-container">
                    <?= $notif ?>
                </div>
            <?php endif; ?>

            <!-- Main Content -->
            <div class="row">
                <div class="col-lg-12">
                    <div class="card shadow mb-4">
                        <div class="card-header py-3 bg-primary text-white">
                            <h6 class="m-0 font-weight-bold"><i class="fas fa-user-plus mr-2"></i>Form Registrasi Pasien MCU</h6>
                        </div>
                        <div class="card-body">
                            <!-- Form Pencarian Terpisah -->
                            <div class="form-section search-form-container">
                                <h5 class="section-title"><i class="fas fa-user-circle"></i> Pencarian Pasien</h5>
                                
                                <form method="get" action="" id="searchForm" class="mb-4">
                                    <div class="row">
                                        <div class="col-md-12">
                                            <div class="form-group" id="search_container">
                                                <label for="search_pasien"><i class="fas fa-search info-icon"></i>Cari Pasien</label>
                                                <div class="input-group">
                                                    <input type="text" 
                                                           class="form-control" 
                                                           id="search_pasien" 
                                                           name="search"
                                                           placeholder="Cari berdasarkan nama, No. RM, atau NIK..." 
                                                           value="<?= htmlspecialchars($search) ?>"
                                                           autocomplete="off"
                                                           autofocus>
                                                    <div class="input-group-append">
                                                        <button class="btn btn-primary" type="submit" id="btn_search">
                                                            <i class="fas fa-search"></i> Cari
                                                        </button>
                                                        <?php if (!empty($search)): ?>
                                                        <button class="btn btn-secondary" type="button" id="btn_clear">
                                                            <i class="fas fa-times"></i> Clear
                                                        </button>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                                <div id="search_results_info">
                                                    <?php if (!empty($search)): ?>
                                                        Menampilkan hasil pencarian untuk "<strong><?= htmlspecialchars($search) ?></strong>"
                                                        <?php if ($all_patients && $all_patients->num_rows > 0): ?>
                                                            - Ditemukan <?= $all_patients->num_rows ?> pasien
                                                        <?php endif; ?>
                                                    <?php else: ?>
                                                        Ketik nama, No. RM, atau NIK pasien untuk mencari
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <input type="hidden" name="page" value="1">
                                </form>

                                <!-- Pasien Table -->
                                <div class="table-responsive mb-3">
                                    <table class="table table-bordered table-hover">
                                        <thead class="bg-light">
                                            <tr>
                                                <th width="50px">Pilih</th>
                                                <th>No. RM</th>
                                                <th>Nama Pasien</th>
                                                <th>NIK</th>
                                                <th>Perusahaan</th>
                                            </tr>
                                        </thead>
                                        <tbody id="pasien_table_body">
                                            <?php if ($all_patients && $all_patients->num_rows > 0): ?>
                                                <?php while($p = $all_patients->fetch_assoc()): ?>
                                                    <tr class="pasien-row" 
                                                        onclick="selectPasien(this, '<?= $p['no_rkm_medis'] ?>', '<?= htmlspecialchars($p['nm_pasien']) ?>', '<?= htmlspecialchars($p['nama_perusahaan'] ?? '-') ?>', '<?= htmlspecialchars($p['perusahaan_pasien'] ?? '-') ?>')"
                                                        style="cursor: pointer;">
                                                        <td class="text-center">
                                                            <div class="custom-control custom-radio">
                                                                <input type="radio" name="selected_pasien" class="custom-control-input" 
                                                                       id="pasien_<?= $p['no_rkm_medis'] ?>" 
                                                                       value="<?= $p['no_rkm_medis'] ?>"
                                                                       data-perusahaan="<?= htmlspecialchars($p['nama_perusahaan']) ?>"
                                                                       data-kode-perusahaan="<?= htmlspecialchars($p['perusahaan_pasien']) ?>">
                                                                <label class="custom-control-label" for="pasien_<?= $p['no_rkm_medis'] ?>"></label>
                                                            </div>
                                                        </td>
                                                        <td>
                                                            <span class="badge badge-primary">
                                                                <?= htmlspecialchars($p['no_rkm_medis']) ?>
                                                            </span>
                                                        </td>
                                                        <td>
                                                            <strong><?= htmlspecialchars($p['nm_pasien']) ?></strong>
                                                        </td>
                                                        <td><?= $p['no_ktp'] ? htmlspecialchars($p['no_ktp']) : '-' ?></td>
                                                        <td><?= $p['nama_perusahaan'] && $p['nama_perusahaan'] !== '-' ? htmlspecialchars($p['nama_perusahaan']) : '-' ?></td>
                                                    </tr>
                                                <?php endwhile; ?>
                                            <?php elseif($all_patients): ?>
                                                <tr>
                                                    <td colspan="5" class="text-center">
                                                        <i class="fas fa-user-slash fa-2x mb-2 text-muted"></i><br>
                                                        Tidak ada data pasien ditemukan<?= !empty($search) ? ' untuk "' . htmlspecialchars($search) . '"' : '' ?>
                                                    </td>
                                                </tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>

                                <!-- Pagination yang Dirapi -->
                                <?php if ($totalPages > 1): ?>
                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="dataTables_info" id="dataTable_info" role="status" aria-live="polite">
                                                Menampilkan <?= ($start + 1) ?> hingga <?= min($start + $perPage, $total) ?> dari <?= $total ?> data
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <nav aria-label="Page navigation" class="float-right">
                                                <ul class="pagination pagination-sm mb-0">
                                                    <!-- Previous Button -->
                                                    <?php if ($page > 1): ?>
                                                        <li class="page-item">
                                                            <a class="page-link" href="?page=<?= $page - 1 ?><?= !empty($search) ? '&search=' . urlencode($search) : '' ?>" aria-label="Previous">
                                                                <i class="fas fa-chevron-left"></i>
                                                            </a>
                                                        </li>
                                                    <?php else: ?>
                                                        <li class="page-item disabled">
                                                            <a class="page-link" href="#" aria-label="Previous">
                                                                <i class="fas fa-chevron-left"></i>
                                                            </a>
                                                        </li>
                                                    <?php endif; ?>

                                                    <!-- Page Numbers (Maksimal 5) -->
                                                    <?php
                                                    $max_pages = 5; // Maksimal tampil 5 nomor halaman
                                                    $start_page = max(1, $page - floor($max_pages / 2));
                                                    $end_page = min($totalPages, $start_page + $max_pages - 1);
                                                    
                                                    // Adjust jika tidak cukup halaman
                                                    if ($end_page - $start_page < $max_pages - 1) {
                                                        $start_page = max(1, $end_page - $max_pages + 1);
                                                    }
                                                    
                                                    // Tampilkan halaman pertama jika tidak ditampilkan
                                                    if ($start_page > 1): ?>
                                                        <li class="page-item">
                                                            <a class="page-link" href="?page=1<?= !empty($search) ? '&search=' . urlencode($search) : '' ?>">1</a>
                                                        </li>
                                                        <?php if ($start_page > 2): ?>
                                                            <li class="page-item disabled">
                                                                <a class="page-link" href="#">...</a>
                                                            </li>
                                                        <?php endif; ?>
                                                    <?php endif; ?>
                                                    
                                                    <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
                                                        <li class="page-item <?= $i == $page ? 'active' : '' ?>">
                                                            <a class="page-link" href="?page=<?= $i ?><?= !empty($search) ? '&search=' . urlencode($search) : '' ?>"><?= $i ?></a>
                                                        </li>
                                                    <?php endfor; ?>
                                                    
                                                    <!-- Tampilkan halaman terakhir jika tidak ditampilkan -->
                                                    <?php if ($end_page < $totalPages): ?>
                                                        <?php if ($end_page < $totalPages - 1): ?>
                                                            <li class="page-item disabled">
                                                                <a class="page-link" href="#">...</a>
                                                            </li>
                                                        <?php endif; ?>
                                                        <li class="page-item">
                                                            <a class="page-link" href="?page=<?= $totalPages ?><?= !empty($search) ? '&search=' . urlencode($search) : '' ?>"><?= $totalPages ?></a>
                                                        </li>
                                                    <?php endif; ?>

                                                    <!-- Next Button -->
                                                    <?php if ($page < $totalPages): ?>
                                                        <li class="page-item">
                                                            <a class="page-link" href="?page=<?= $page + 1 ?><?= !empty($search) ? '&search=' . urlencode($search) : '' ?>" aria-label="Next">
                                                                <i class="fas fa-chevron-right"></i>
                                                            </a>
                                                        </li>
                                                    <?php else: ?>
                                                        <li class="page-item disabled">
                                                            <a class="page-link" href="#" aria-label="Next">
                                                                <i class="fas fa-chevron-right"></i>
                                                            </a>
                                                        </li>
                                                    <?php endif; ?>
                                                </ul>
                                            </nav>
                                        </div>
                                    </div>
                                <?php endif; ?>

                                <!-- Notifikasi pasien yang dipilih -->
                                <div id="selected_pasien_notification" class="alert alert-info" style="display: none;">
                                    <i class="fas fa-info-circle mr-2"></i>
                                    <span id="notification_text"></span>
                                    <button type="button" class="close" onclick="deselectPasien()">
                                        <span aria-hidden="true">&times;</span>
                                    </button>
                                </div>
                            </div>

                            <!-- Form Registrasi -->
                            <form method="post" id="formRegistrasi">
                                <!-- Hidden field untuk menyimpan no_rkm_medis -->
                                <input type="hidden" name="no_rkm_medis" id="selected_no_rkm_medis" required>
                                
                                <div class="form-section">
                                    <h5 class="section-title"><i class="fas fa-user-md"></i> Data Pendaftaran</h5>
                                    
                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="form-group">
                                                <label for="dokter_select"><i class="fas fa-user-md info-icon"></i>Dokter Pemeriksa</label>
                                                <select name="dokter_nik" class="form-control" id="dokter_select" required>
                                                    <option value="">-- Pilih Dokter --</option>
                                                    <?php 
                                                    if ($dokter) {
                                                        $dokter->data_seek(0);
                                                        while($d = $dokter->fetch_assoc()): ?>
                                                            <option value="<?= $d['nik'] ?>"><?= htmlspecialchars($d['nama']) ?></option>
                                                        <?php endwhile; 
                                                    }
                                                    ?>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="form-group">
                                                <label for="jenis_pembiayaan"><i class="fas fa-money-bill-wave info-icon"></i>Jenis Pembiayaan</label>
                                                <select name="jenis_pembiayaan" class="form-control" id="jenis_pembiayaan" required>
                                                    <option value="Mandiri">Mandiri</option>
                                                    <option value="Perusahaan">Perusahaan</option>
                                                </select>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="form-group" id="perusahaan_wrap" style="display:none;">
                                                <label for="perusahaan_pasien"><i class="fas fa-building info-icon"></i>Perusahaan Pasien</label>
                                                <input type="text" id="perusahaan_pasien" class="form-control" readonly>
                                                <input type="hidden" name="perusahaan" id="perusahaan_hidden">
                                                <div id="perusahaan_invalid" class="perusahaan-invalid mt-2">
                                                    <i class="fas fa-exclamation-triangle"></i> 
                                                    Perusahaan ini tidak valid untuk pembiayaan perusahaan. 
                                                    Silakan <a href="data_pasien.php">tentukan perusahaan melalui menu Data Pasien</a> terlebih dahulu.
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="form-section">
                                    <h5 class="section-title"><i class="fas fa-medkit"></i> Pilihan Layanan MCU</h5>
                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="form-group">
                                                <label for="paket_select"><i class="fas fa-box info-icon"></i>Pilih Paket MCU </label>
                                                <select name="paket_id" class="form-control" id="paket_select">
                                                    <option value="">-- Tidak memilih paket --</option>
                                                    <?php 
                                                    if ($paket) {
                                                        $paket->data_seek(0);
                                                        while($pk = $paket->fetch_assoc()): ?>
                                                            <option value="<?= $pk['id'] ?>" data-harga="<?= $pk['harga'] ?>">
                                                                <?= htmlspecialchars($pk['nama_paket']) ?> - Rp <?= number_format($pk['harga'], 0, ',', '.') ?>
                                                            </option>
                                                        <?php endwhile; 
                                                    }
                                                    ?>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="form-group">
                                                <label for="total_biaya"><i class="fas fa-money-bill-alt info-icon"></i>Total Biaya</label>
                                                <div class="input-group">
                                                    <div class="input-group-prepend">
                                                        <span class="input-group-text">Rp</span>
                                                    </div>
                                                    <input type="text" class="form-control total-price" id="total_biaya" readonly value="0">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="form-group" id="tindakan_wrap">
                                        <label><i class="fas fa-procedures info-icon"></i>Non Paket (Centang Tindakan Jika Non paket)</label>
                                        <div class="checkbox-tindakan">
                                            <?php 
                                            if (!empty($kategori_tindakan)):
                                                foreach ($kategori_tindakan as $kategori):
                                                    // Query ulang untuk mendapatkan tindakan per kategori
                                                    $tindakan_kategori = $koneksi->query("SELECT * FROM tindakan WHERE kategori = '$kategori' AND status = 'Aktif' ORDER BY nama_tindakan ASC");
                                                    
                                                    if ($tindakan_kategori->num_rows > 0):
                                            ?>
                                            <div class="kategori-simple">
                                                <div class="kategori-title">
                                                    <i class="fas fa-folder mr-2"></i><?= htmlspecialchars($kategori) ?>
                                                    <span class="badge badge-secondary ml-2"><?= $tindakan_kategori->num_rows ?></span>
                                                </div>
                                                <div class="kategori-items">
                                                    <div class="select-all-simple">
                                                        <div class="custom-control custom-checkbox">
                                                            <input type="checkbox" class="custom-control-input select-all-checkbox" 
                                                                   id="select_all_<?= strtolower(preg_replace('/[^a-zA-Z0-9]/', '_', $kategori)) ?>">
                                                            <label class="custom-control-label" for="select_all_<?= strtolower(preg_replace('/[^a-zA-Z0-9]/', '_', $kategori)) ?>">
                                                                Pilih Semua
                                                            </label>
                                                        </div>
                                                    </div>
                                                    <?php while($t = $tindakan_kategori->fetch_assoc()): ?>
                                                        <div class="kategori-item-simple">
                                                            <div class="custom-control custom-checkbox">
                                                                <input type="checkbox" name="tindakan[]" value="<?= $t['id'] ?>" 
                                                                       id="tindakan_<?= $t['id'] ?>" class="custom-control-input tindakan-checkbox"
                                                                       data-harga="<?= $t['harga'] ?>" data-kategori="<?= htmlspecialchars($kategori) ?>">
                                                                <label class="custom-control-label" for="tindakan_<?= $t['id'] ?>">
                                                                    <?= htmlspecialchars($t['nama_tindakan']) ?>
                                                                    <span class="text-muted ml-2">- Rp <?= number_format($t['harga'], 0, ',', '.') ?></span>
                                                                </label>
                                                            </div>
                                                        </div>
                                                    <?php endwhile; ?>
                                                </div>
                                            </div>
                                            <?php 
                                                    endif;
                                                endforeach;
                                            else:
                                            ?>
                                            <div class="alert alert-warning">
                                                <i class="fas fa-exclamation-triangle mr-2"></i>
                                                Tidak ada tindakan yang tersedia.
                                            </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>

                                <div class="form-group mt-4 text-right">
                                    <button type="button" class="btn btn-secondary btn-action" onclick="resetForm()">
                                        <i class="fas fa-undo mr-2"></i>Reset Form
                                    </button>
                                    <button type="submit" class="btn btn-primary ml-2 btn-action" id="submitBtn">
                                        <i class="fas fa-save mr-2"></i>Simpan Registrasi
                                    </button>
                                </div>
                            </form>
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

<!-- Modal Sukses Registrasi -->
<div class="modal fade" id="successRegistrationModal" tabindex="-1" role="dialog" aria-labelledby="successRegistrationModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title" id="successRegistrationModalLabel">
                    <i class="fas fa-check-circle mr-2"></i>Registrasi Berhasil
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body text-center">
                <div class="success-icon">
                    <i class="fas fa-check-circle text-success fa-4x"></i>
                </div>
                
                <h4 class="mb-4 text-success">Registrasi MCU Berhasil Disimpan!</h4>
                
                <div class="patient-info text-left mb-4">
                    <div class="row mb-3">
                        <div class="col-12">
                            <div class="info-label">Nama Pasien</div>
                            <div class="info-value"><?= htmlspecialchars($pasien_nama_success ?? '') ?></div>
                        </div>
                    </div>
                    <div class="row mb-3">
                        <div class="col-12">
                            <div class="info-label">Nomor Rekam Medis</div>
                            <div class="info-value"><?= htmlspecialchars($pasien_no_rm_success ?? '') ?></div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-12">
                            <div class="info-label">Nomor Registrasi</div>
                            <div class="info-value"><?= htmlspecialchars($registration_id_success ?? '') ?></div>
                        </div>
                    </div>
                </div>
                
                <div class="d-flex justify-content-center mt-4">
                    <button type="button" class="btn btn-success mr-2" data-dismiss="modal" onclick="resetFormAfterSuccess()">
                        <i class="fas fa-check mr-2"></i>OK
                    </button>
                    <a href="pasien_mcu_terdaftar.php" class="btn btn-outline-success">
                        <i class="fas fa-list mr-2"></i>Lihat Pasien Terdaftar
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Alert untuk Perusahaan Tidak Valid -->
<div class="modal fade" id="perusahaanInvalidModal" tabindex="-1" role="dialog" aria-labelledby="perusahaanInvalidModalLabel" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title" id="perusahaanInvalidModalLabel">
                    <i class="fas fa-exclamation-triangle mr-2"></i>Perusahaan Tidak Valid
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <p>Perusahaan pasien tidak valid untuk pembiayaan perusahaan. Silakan tentukan perusahaan melalui menu Data Pasien terlebih dahulu.</p>
                <p class="mb-0">Perusahaan yang valid harus berbeda dari <strong>"-"</strong> atau <strong>"Tidak Diketahui"</strong>.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Tutup</button>
                <a href="data_pasien.php" class="btn btn-primary">
                    <i class="fas fa-user-edit mr-2"></i>Ke Menu Data Pasien
                </a>
            </div>
        </div>
    </div>
</div>

<style>
.card-header {
    font-weight: 600;
}
.total-price {
    font-weight: 600;
    color: #2e59d9;
    font-size: 1.1rem;
}
.checkbox-tindakan {
    max-height: 400px;
    overflow-y: auto;
    border: 1px solid #d1d3e2;
    border-radius: 0.35rem;
    padding: 15px;
    background-color: #f8f9fc;
}
.form-section {
    margin-bottom: 20px;
    padding: 20px;
    background-color: #fff;
    border-radius: 0.35rem;
    border: 1px solid #e3e6f0;
}
.section-title {
    color: #4e73df;
    border-bottom: 2px solid #4e73df;
    padding-bottom: 10px;
    margin-bottom: 20px;
    font-weight: 600;
}
.info-icon {
    color: #4e73df;
    margin-right: 8px;
}
.btn-action {
    min-width: 120px;
}
.perusahaan-invalid {
    color: #e74a3b;
    font-weight: 600;
    display: none;
    background-color: #f8d7da;
    padding: 10px;
    border-radius: 5px;
    margin-top: 10px;
    border: 1px solid #f5c6cb;
}
.pasien-row.selected {
    background-color: #e3f2fd;
    border-left: 4px solid #4e73df;
}
.kategori-simple {
    margin-bottom: 15px;
}
.kategori-title {
    background-color: #f8f9fa;
    padding: 8px 12px;
    border-radius: 5px;
    margin-bottom: 10px;
    font-weight: 600;
    color: #495057;
    border-left: 3px solid #4e73df;
}
.kategori-items {
    padding-left: 15px;
}
.kategori-item-simple {
    margin-bottom: 8px;
}
.select-all-simple {
    margin-bottom: 10px;
    padding-bottom: 8px;
    border-bottom: 1px dashed #dee2e6;
}
.success-icon {
    margin-bottom: 20px;
}
.info-label {
    font-weight: 600;
    color: #495057;
    margin-bottom: 5px;
}
.info-value {
    font-size: 1.1rem;
    color: #212529;
    font-weight: 500;
}
/* Pagination styling */
.pagination {
    margin-bottom: 0;
}
.page-link {
    color: #4e73df;
    border: 1px solid #ddd;
    padding: 0.375rem 0.75rem;
}
.page-item.active .page-link {
    background-color: #4e73df;
    border-color: #4e73df;
}
.page-item.disabled .page-link {
    color: #6c757d;
}
.dataTables_info {
    padding-top: 0.5rem;
    color: #6c757d;
}
</style>

<script>
// Fungsi untuk memilih pasien
function selectPasien(rowElement, noRm, nama, perusahaan, kodePerusahaan) {
    // Update radio button
    const radioBtn = rowElement.querySelector('input[type="radio"]');
    if (radioBtn) {
        radioBtn.checked = true;
    }
    
    updateSelectedPasien(noRm, nama, perusahaan, kodePerusahaan);
    document.getElementById('dokter_select').focus();
}

// Fungsi untuk update tampilan pasien yang dipilih
function updateSelectedPasien(noRm, nama, perusahaan, kodePerusahaan) {
    // Update semua baris
    document.querySelectorAll('.pasien-row').forEach(row => {
        row.classList.remove('selected');
    });
    
    // Tandai baris yang dipilih
    const selectedRadio = document.querySelector(`input[value="${noRm}"]`);
    if (selectedRadio) {
        const selectedRow = selectedRadio.closest('tr');
        if (selectedRow) {
            selectedRow.classList.add('selected');
        }
    }
    
    // Set nilai ke hidden field
    document.getElementById('selected_no_rkm_medis').value = noRm;
    document.getElementById('perusahaan_pasien').value = perusahaan;
    document.getElementById('perusahaan_hidden').value = kodePerusahaan;
    
    // Tampilkan notifikasi
    document.getElementById('notification_text').textContent = 
        `Anda akan mendaftarkan ${nama} (No. RM: ${noRm}) untuk MCU`;
    document.getElementById('selected_pasien_notification').style.display = 'block';
    
    // Validasi perusahaan jika jenis pembiayaan adalah Perusahaan
    if (document.getElementById('jenis_pembiayaan').value === 'Perusahaan') {
        validatePerusahaan();
    }
}

// Fungsi untuk membatalkan pilihan pasien
function deselectPasien() {
    document.querySelectorAll('.pasien-row').forEach(row => {
        row.classList.remove('selected');
    });
    
    document.querySelectorAll('input[name="selected_pasien"]').forEach(radio => {
        radio.checked = false;
    });
    
    document.getElementById('selected_pasien_notification').style.display = 'none';
    document.getElementById('selected_no_rkm_medis').value = '';
    document.getElementById('perusahaan_pasien').value = '';
    document.getElementById('perusahaan_hidden').value = '';
    document.getElementById('perusahaan_invalid').style.display = 'none';
    document.getElementById('submitBtn').disabled = false;
    
    if (document.getElementById('jenis_pembiayaan').value !== 'Perusahaan') {
        document.getElementById('perusahaan_wrap').style.display = 'none';
    }
    
    document.getElementById('search_pasien').focus();
}

// Fungsi untuk reset form
function resetForm() {
    document.getElementById('formRegistrasi').reset();
    deselectPasien();
    document.getElementById('total_biaya').value = '0';
    document.getElementById('perusahaan_wrap').style.display = 'none';
    
    document.querySelectorAll('.tindakan-checkbox').forEach(checkbox => {
        checkbox.checked = false;
    });
    
    document.querySelectorAll('.select-all-checkbox').forEach(checkbox => {
        checkbox.checked = false;
    });
    
    document.getElementById('search_pasien').focus();
}

// Fungsi untuk reset form setelah sukses
function resetFormAfterSuccess() {
    resetForm();
    $('#successRegistrationModal').modal('hide');
}

// Fungsi validasi perusahaan
function validatePerusahaan() {
    var kodePerusahaan = document.getElementById('perusahaan_hidden').value;
    var perusahaanInvalid = document.getElementById('perusahaan_invalid');
    var submitBtn = document.getElementById('submitBtn');
    var perusahaanWrap = document.getElementById('perusahaan_wrap');
    
    if (document.getElementById('jenis_pembiayaan').value === 'Perusahaan') {
        perusahaanWrap.style.display = 'block';
    }
    
    if (kodePerusahaan === 'P000' || kodePerusahaan === '-' || !kodePerusahaan) {
        perusahaanInvalid.style.display = 'block';
        submitBtn.disabled = true;
        $('#perusahaanInvalidModal').modal('show');
    } else {
        perusahaanInvalid.style.display = 'none';
        submitBtn.disabled = false;
    }
}

// Fungsi hitung total biaya
function calculateTotal() {
    var total = 0;
    
    // Hitung dari paket
    var paketSelect = document.getElementById('paket_select');
    if (paketSelect.value !== '') {
        var selectedOption = paketSelect.options[paketSelect.selectedIndex];
        total = parseInt(selectedOption.getAttribute('data-harga')) || 0;
    } 
    // Hitung dari tindakan
    else {
        document.querySelectorAll('.tindakan-checkbox:checked').forEach(checkbox => {
            total += parseInt(checkbox.getAttribute('data-harga')) || 0;
        });
    }
    
    document.getElementById('total_biaya').value = total.toLocaleString('id-ID');
}

// Setup checkbox "Pilih Semua"
function setupSelectAllCheckboxes() {
    document.querySelectorAll('.select-all-checkbox').forEach(selectAllCheckbox => {
        selectAllCheckbox.addEventListener('change', function() {
            const kategoriContainer = this.closest('.kategori-simple');
            
            if (kategoriContainer) {
                const checkboxes = kategoriContainer.querySelectorAll('.tindakan-checkbox');
                
                checkboxes.forEach(checkbox => {
                    checkbox.checked = this.checked;
                });
                
                // Hitung ulang total
                calculateTotal();
            }
        });
    });
    
    document.querySelectorAll('.tindakan-checkbox').forEach(checkbox => {
        checkbox.addEventListener('change', function() {
            // Unselect paket jika memilih tindakan
            if (this.checked) {
                document.getElementById('paket_select').value = '';
            }
            
            // Update status checkbox "Pilih Semua"
            const kategoriContainer = this.closest('.kategori-simple');
            if (kategoriContainer) {
                const selectAllCheckbox = kategoriContainer.querySelector('.select-all-checkbox');
                
                if (selectAllCheckbox) {
                    const allCheckboxes = kategoriContainer.querySelectorAll('.tindakan-checkbox');
                    const checkedCheckboxes = Array.from(allCheckboxes).filter(cb => cb.checked);
                    
                    selectAllCheckbox.checked = checkedCheckboxes.length === allCheckboxes.length;
                }
            }
            
            // Hitung ulang total
            calculateTotal();
        });
    });
}

$(document).ready(function() {
    // Setup checkbox
    setupSelectAllCheckboxes();
    
    // Tampilkan modal sukses jika registrasi berhasil
    <?php if ($show_success_modal): ?>
    $('#successRegistrationModal').modal('show');
    <?php endif; ?>
    
    // Auto-focus ke search input
    document.getElementById('search_pasien').focus();
    
    // Event listener untuk radio button pasien
    document.querySelectorAll('input[name="selected_pasien"]').forEach(radio => {
        radio.addEventListener('change', function() {
            if (this.checked) {
                const row = this.closest('tr');
                const noRm = this.value;
                const nama = row.querySelector('td:nth-child(3)').textContent;
                const perusahaan = this.getAttribute('data-perusahaan');
                const kodePerusahaan = this.getAttribute('data-kode-perusahaan');
                updateSelectedPasien(noRm, nama, perusahaan, kodePerusahaan);
            }
        });
    });
    
    // Jenis pembiayaan change
    document.getElementById('jenis_pembiayaan').addEventListener('change', function() {
        const perusahaanWrap = document.getElementById('perusahaan_wrap');
        if (this.value === 'Perusahaan') {
            perusahaanWrap.style.display = 'block';
            validatePerusahaan();
        } else {
            perusahaanWrap.style.display = 'none';
            document.getElementById('perusahaan_invalid').style.display = 'none';
            document.getElementById('submitBtn').disabled = false;
        }
    });
    
    // Paket select change
    document.getElementById('paket_select').addEventListener('change', function() {
        if (this.value !== '') {
            // Uncheck semua checkbox tindakan
            document.querySelectorAll('.tindakan-checkbox').forEach(checkbox => {
                checkbox.checked = false;
            });
            
            // Uncheck semua select all checkbox
            document.querySelectorAll('.select-all-checkbox').forEach(checkbox => {
                checkbox.checked = false;
            });
        }
        calculateTotal();
    });
    
    // Clear search
    document.getElementById('btn_clear')?.addEventListener('click', function() {
        window.location.href = '?';
    });
    
    // Form registrasi submit
    document.getElementById('formRegistrasi').addEventListener('submit', function(e) {
        const selectedNoRm = document.getElementById('selected_no_rkm_medis').value;
        
        if (!selectedNoRm || selectedNoRm.trim() === '') {
            alert('Silakan pilih pasien terlebih dahulu');
            e.preventDefault();
            return false;
        }
        
        if (document.getElementById('paket_select').value === '' && 
            document.querySelectorAll('.tindakan-checkbox:checked').length === 0) {
            alert('Silakan pilih paket atau minimal satu tindakan');
            e.preventDefault();
            return false;
        }
        
        // Tampilkan loading saat submit
        const submitBtn = document.getElementById('submitBtn');
        submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Menyimpan...';
        submitBtn.disabled = true;
        
        return true;
    });
    
    // Initial calculate total
    calculateTotal();
});
</script>
