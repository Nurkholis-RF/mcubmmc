<?php
// =============================================================================
// BAGIAN 1: LOGIKA PHP (PROSESING DATA)
// =============================================================================
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

// Validasi session
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'dokter') {
    header("Location: ../login.php");
    exit;
}

// Include koneksi
include '../conf/koneksi.php';

// --- Inisialisasi Variabel ---
$notif = '';
$username = $_SESSION['user'];
$dokter_nik = $_SESSION['nik'] ?? '';

// Verifikasi NIK dokter dari session
$valid_dokter_nik = null;
if (!empty($dokter_nik)) {
    try {
        $stmt = $koneksi->prepare("SELECT nik FROM dokter WHERE nik = ?");
        $stmt->bind_param("s", $dokter_nik);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result && $result->num_rows > 0) {
            $valid_dokter_nik = $dokter_nik;
        }
        $stmt->close();
    } catch (Exception $e) {
        error_log("Error mengambil data dokter: " . $e->getMessage());
    }
}

// Jika NIK tidak valid, gunakan username untuk mencari data dokter
if (empty($valid_dokter_nik)) {
    try {
        $stmt = $koneksi->prepare("SELECT d.nik FROM dokter d JOIN users u ON d.nik = u.nik WHERE u.username = ?");
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result && $result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $valid_dokter_nik = $row['nik'];
            $_SESSION['nik'] = $valid_dokter_nik;
        }
        $stmt->close();
    } catch (Exception $e) {
        error_log("Error mencari dokter berdasarkan username: " . $e->getMessage());
    }
}

// Jika masih tidak valid, redirect ke halaman login dengan pesan error
if (empty($valid_dokter_nik)) {
    $_SESSION['error_message'] = 'Data dokter tidak ditemukan. Silakan login kembali.';
    header("Location: ../login.php");
    exit;
}

// Ambil data dokter lengkap untuk ditampilkan
$dokter_data = null;
try {
    $stmt = $koneksi->prepare("SELECT * FROM dokter WHERE nik = ?");
    $stmt->bind_param("s", $valid_dokter_nik);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result && $result->num_rows > 0) {
        $dokter_data = $result->fetch_assoc();
    }
    $stmt->close();
} catch (Exception $e) {
    error_log("Error mengambil data dokter lengkap: " . $e->getMessage());
}

 $title = "Pasien MCU Terdaftar";
 $username = $_SESSION['user'];


// Validate database connection
if ($koneksi->connect_error) {
    die("Database connection failed: " . $koneksi->connect_error);
}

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

// Process search with proper sanitization
 $search = isset($_GET['search']) ? $koneksi->real_escape_string(trim($_GET['search'])) : '';

// Process date filters
 $filter_tanggal = isset($_GET['filter_tanggal']) ? $_GET['filter_tanggal'] : '';
 $filter_bulan = isset($_GET['filter_bulan']) ? $_GET['filter_bulan'] : '';
 $filter_tahun = isset($_GET['filter_tahun']) ? $_GET['filter_tahun'] : '';

// Pagination settings
 $per_page = 20;
 $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($page < 1) $page = 1;
 $offset = ($page - 1) * $per_page;

// MODIFIKASI: Tambahkan kolom p.alamat ke query
// Base query for MCU registration data
 $query = "SELECT SQL_CALC_FOUND_ROWS r.*, p.nm_pasien, p.no_ktp, p.no_tlp, p.jk, p.perusahaan_pasien, p.foto_pasien, p.alamat,
             pr.nama_perusahaan, d.nama AS nm_dokter, pk.nama_paket, pk.harga AS harga_paket
      FROM registrasi_mcu r
      LEFT JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
      LEFT JOIN perusahaan pr ON p.perusahaan_pasien = pr.kode_perusahaan
      LEFT JOIN dokter d ON r.dokter_nik = d.nik
      LEFT JOIN paket pk ON r.paket_id = pk.id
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

// Add date filter conditions
if (!empty($filter_tanggal)) {
    $query .= " AND DATE(r.tanggal) = '$filter_tanggal'";
}
if (!empty($filter_bulan)) {
    $query .= " AND MONTH(r.tanggal) = '$filter_bulan'";
}
if (!empty($filter_tahun)) {
    $query .= " AND YEAR(r.tanggal) = '$filter_tahun'";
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
// BAGIAN 2: TAMPILAN HTML (MENGGUNAKAN TEMPLATE)
// =============================================================================
require_once 'header_dokter.php';
require_once 'sidebar_dokter.php';
require_once 'navbar_dokter.php';
?>

<!-- Begin Page Content -->
<div class="container-fluid">
    <!-- Page Heading -->
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800"><i class="fas fa-users mr-2"></i><?= htmlspecialchars($title) ?></h1>
    </div>

    <!-- Notifikasi -->
    <?php if ($error_msg): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <strong>❌ Gagal!</strong> <?= htmlspecialchars($error_msg) ?>
            <button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
        </div>
    <?php elseif ($sukses_simpan): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <strong>✅ Berhasil!</strong> Operasi berhasil dilakukan.
            <button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
        </div>
    <?php endif; ?>

    <!-- Card untuk Tabel -->
    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">Daftar Data Pasien MCU</h6>
        </div>
        <div class="card-body">
            <!-- Filter Section -->
            <div class="filter-section mb-4">
                <form method="get" action="" id="filterForm">
                    <div class="row">
                        <!-- Search Column -->
                        <div class="col-md-5">
                            <div class="form-group">
                                <label for="search" class="form-label">
                                    <i class="fas fa-search mr-1"></i>Cari Pasien
                                </label>
                                <div class="input-group">
                                    <input type="text" name="search" class="form-control form-control-sm" placeholder="No RM, Nama, KTP, Perusahaan..." value="<?= htmlspecialchars($search) ?>">
                                    <div class="input-group-append">
                                        <button class="btn btn-sm btn-primary" type="submit">
                                            <i class="fas fa-search"></i>
                                        </button>
                                        <a href="pasien_mcu_terdaftar.php" class="btn btn-sm btn-secondary">
                                            <i class="fas fa-sync-alt"></i>
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Date Filter Column -->
                        <div class="col-md-7">
                            <div class="form-group">
                                <label class="form-label">
                                    <i class="fas fa-calendar-alt mr-1"></i>Filter Tanggal
                                </label>
                                <div class="row">
                                    <!-- Filter Tanggal -->
                                    <div class="col-md-4">
                                        <div class="input-group input-group-sm">
                                            <div class="input-group-prepend">
                                                <span class="input-group-text">
                                                    <i class="fas fa-calendar-day"></i>
                                                </span>
                                            </div>
                                            <input type="date" name="filter_tanggal" class="form-control" value="<?= htmlspecialchars($filter_tanggal) ?>" id="filterTanggal">
                                        </div>
                                    </div>

                                    <!-- Filter Bulan -->
                                    <div class="col-md-4">
                                        <div class="input-group input-group-sm">
                                            <div class="input-group-prepend">
                                                <span class="input-group-text">
                                                    <i class="fas fa-calendar-week"></i>
                                                </span>
                                            </div>
                                            <select name="filter_bulan" class="form-control" id="filterBulan">
                                                <option value="">Semua Bulan</option>
                                                <?php
                                                $bulan_nama = [
                                                    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
                                                    5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
                                                    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
                                                ];
                                                for ($i = 1; $i <= 12; $i++) {
                                                    $selected = ($filter_bulan == $i) ? 'selected' : '';
                                                    echo "<option value='$i' $selected>" . $bulan_nama[$i] . "</option>";
                                                }
                                                ?>
                                            </select>
                                        </div>
                                    </div>

                                    <!-- Filter Tahun -->
                                    <div class="col-md-4">
                                        <div class="input-group input-group-sm">
                                            <div class="input-group-prepend">
                                                <span class="input-group-text">
                                                    <i class="fas fa-calendar"></i>
                                                </span>
                                            </div>
                                            <select name="filter_tahun" class="form-control" id="filterTahun">
                                                <option value="">Semua Tahun</option>
                                                <?php
                                                $tahun_sekarang = date('Y');
                                                for ($i = $tahun_sekarang; $i >= $tahun_sekarang - 5; $i--) {
                                                    $selected = ($filter_tahun == $i) ? 'selected' : '';
                                                    echo "<option value='$i' $selected>$i</option>";
                                                }
                                                ?>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Filter Buttons -->
                    <div class="row">
                        <div class="col-12 text-right">
                            <button type="submit" class="btn btn-success btn-sm">
                                <i class="fas fa-filter mr-1"></i>Terapkan Filter
                            </button>
                            <a href="pasien_mcu_terdaftar.php" class="btn btn-warning btn-sm ml-2">
                                <i class="fas fa-times mr-1"></i>Reset Filter
                            </a>
                        </div>
                    </div>

                    <!-- Active Filters Display -->
                    <?php if (!empty($filter_tanggal) || !empty($filter_bulan) || !empty($filter_tahun) || !empty($search)): ?>
                    <div class="row mt-3">
                        <div class="col-12">
                            <div class="alert alert-info py-2 px-3 mb-0">
                                <small class="mb-0">
                                    <i class="fas fa-filter mr-1"></i>Filter Aktif:
                                    <?php if (!empty($filter_tanggal)): ?>
                                        <span class="badge badge-primary ml-1">Tanggal: <?= date('d/m/Y', strtotime($filter_tanggal)) ?></span>
                                    <?php endif; ?>
                                    <?php if (!empty($filter_bulan)): ?>
                                        <span class="badge badge-info ml-1">Bulan: <?= $bulan_nama[$filter_bulan] ?></span>
                                    <?php endif; ?>
                                    <?php if (!empty($filter_tahun)): ?>
                                        <span class="badge badge-success ml-1">Tahun: <?= $filter_tahun ?></span>
                                    <?php endif; ?>
                                    <?php if (!empty($search)): ?>
                                        <span class="badge badge-warning ml-1">Pencarian: <?= htmlspecialchars($search) ?></span>
                                    <?php endif; ?>
                                    <a href="pasien_mcu_terdaftar.php" class="ml-2 text-danger">
                                        <i class="fas fa-times-circle"></i> Hapus Filter
                                    </a>
                                </small>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                </form>
            </div>

            <!-- Tabel Data -->
            <div class="table-responsive">
                <table class="table table-bordered table-hover" width="100%" cellspacing="0">
                    <thead class="thead-light">
                        <tr>
                            <th width="5%">No</th>
                            <!-- MODIFIKASI: Tambahkan header kolom Foto -->
                            <th width="10%">Foto</th>
                            <th width="10%">Tanggal</th>
                            <th width="10%">No RM</th>
                            <th width="20%">Nama Pasien</th>
                            <th width="15%">No. KTP</th>
                            <th width="20%">Perusahaan</th>
                            <!-- MODIFIKASI: Ganti header kolom Progress menjadi Alamat -->
                            <th width="15%">Alamat</th>
                            <!-- MODIFIKASI: Ganti header kolom Detail menjadi Aksi -->
                            <th width="5%">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($result->num_rows > 0): ?>
                            <?php $no = $offset + 1; ?>
                            <?php while ($row = $result->fetch_assoc()): ?>
                                <tr>
                                    <td><?= $no++ ?></td>
                                    <!-- MODIFIKASI: Tambahkan kolom Foto -->
                                    <td class="text-center">
                                        <?php
                                        $fotoPath = '../uploads/pasien/' . $row['foto_pasien'];
                                        if (!empty($row['foto_pasien']) && file_exists($fotoPath)): ?>
                                            <a href="<?= $fotoPath ?>" data-lightbox="patient-gallery" data-title="<?= htmlspecialchars($row['nm_pasien']) ?>">
                                                <img src="<?= $fotoPath ?>" alt="Foto <?= htmlspecialchars($row['nm_pasien']) ?>" class="patient-photo-table">
                                            </a>
                                        <?php else: ?>
                                            <div class="patient-initials <?= $row['jk'] == 'L' ? 'bg-male' : 'bg-female' ?>">
                                                <?= strtoupper(substr($row['nm_pasien'], 0, 2)) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= date('d/m/Y', strtotime($row['tanggal'])) ?></td>
                                    <td><?= htmlspecialchars($row['no_rkm_medis']) ?></td>
                                    <td><?= htmlspecialchars($row['nm_pasien']) ?></td>
                                    <td><?= !empty($row['no_ktp']) ? htmlspecialchars($row['no_ktp']) : '-' ?></td>
                                    <td>
                                        <?= !empty($row['nama_perusahaan']) ? htmlspecialchars($row['nama_perusahaan']) :
                                           (!empty($row['perusahaan_pasien']) ? htmlspecialchars($row['perusahaan_pasien']) : '-') ?>
                                    </td>
                                    <!-- MODIFIKASI: Ganti kolom Progress dengan Alamat -->
                                    <td>
                                        <?php 
                                        $alamat = !empty($row['alamat']) ? htmlspecialchars($row['alamat']) : '-';
                                        // Batasi panjang alamat yang ditampilkan
                                        if (strlen($alamat) > 30) {
                                            $alamat = substr($alamat, 0, 30) . '...';
                                        }
                                        echo $alamat;
                                        ?>
                                    </td>
                                    <!-- MODIFIKASI: Ganti kolom Detail dengan Aksi -->
                                    <td class="text-center">
                                        <button type="button" class="btn btn-sm btn-primary rounded-circle" data-toggle="modal" data-target="#detailModal" data-id="<?= $row['id'] ?>" data-norm="<?= $row['no_rkm_medis'] ?>">
                                            <i class="fas fa-user"></i>
                                        </button>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <!-- MODIFIKASI: Sesuaikan colspan dengan jumlah kolom baru -->
                            <tr>
                                <td colspan="9" class="text-center">Tidak ada data registrasi MCU ditemukan</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
            <nav aria-label="Page navigation">
                <ul class="pagination justify-content-center">
                    <?php if ($page > 1): ?>
                        <li class="page-item">
                            <a class="page-link" href="?page=<?= $page-1 ?>&search=<?= htmlspecialchars($search) ?>&filter_tanggal=<?= htmlspecialchars($filter_tanggal) ?>&filter_bulan=<?= htmlspecialchars($filter_bulan) ?>&filter_tahun=<?= htmlspecialchars($filter_tahun) ?>" aria-label="Previous">
                                <span aria-hidden="true">&laquo;</span>
                            </a>
                        </li>
                    <?php endif; ?>

                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                        <li class="page-item <?= $i == $page ? 'active' : '' ?>">
                            <a class="page-link" href="?page=<?= $i ?>&search=<?= htmlspecialchars($search) ?>&filter_tanggal=<?= htmlspecialchars($filter_tanggal) ?>&filter_bulan=<?= htmlspecialchars($filter_bulan) ?>&filter_tahun=<?= htmlspecialchars($filter_tahun) ?>"><?= $i ?></a>
                        </li>
                    <?php endfor; ?>

                    <?php if ($page < $total_pages): ?>
                        <li class="page-item">
                            <a class="page-link" href="?page=<?= $page+1 ?>&search=<?= htmlspecialchars($search) ?>&filter_tanggal=<?= htmlspecialchars($filter_tanggal) ?>&filter_bulan=<?= htmlspecialchars($filter_bulan) ?>&filter_tahun=<?= htmlspecialchars($filter_tahun) ?>" aria-label="Next">
                                <span aria-hidden="true">&raquo;</span>
                            </a>
                        </li>
                    <?php endif; ?>
                </ul>
            </nav>
            <?php endif; ?>
        </div>
    </div>
</div>
<!-- /.container-fluid -->

<!-- Modal untuk Detail Pasien -->
<div class="modal fade" id="detailModal" tabindex="-1" role="dialog" aria-labelledby="detailModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header border-0">
                <h5 class="modal-title" id="detailModalLabel">Detail Data Pasien</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body p-0">
                <div class="card border-0">
                    <div class="card-body">
                        <div class="row">
                            <!-- Kolom Kiri - Foto dan Info Dasar -->
                            <div class="col-md-4 text-center border-right">
                                <div class="mb-4">
                                    <div class="profile-pic-container mx-auto mb-3">
                                        <img id="modal-foto" src="https://via.placeholder.com/150" alt="Foto Pasien" class="profile-pic">
                                    </div>
                                    <h4 id="modal-nama" class="font-weight-bold">Memuat...</h4>
                                    <p id="modal-norm" class="text-muted mb-0">-</p>
                                    <div class="mt-3">
                                        <span id="modal-jk-badge" class="badge badge-info px-3 py-1">-</span>
                                    </div>
                                </div>
                                
                                <div class="info-box">
                                    <div class="info-item">
                                        <i class="fas fa-birthday-cake text-primary"></i>
                                        <div>
                                            <small class="text-muted d-block">Tanggal Lahir</small>
                                            <span id="modal-ttl">-</span>
                                        </div>
                                    </div>
                                    <div class="info-item">
                                        <i class="fas fa-hourglass-half text-success"></i>
                                        <div>
                                            <small class="text-muted d-block">Umur</small>
                                            <span id="modal-umur">-</span>
                                        </div>
                                    </div>
                                    <div class="info-item">
                                        <i class="fas fa-tint text-danger"></i>
                                        <div>
                                            <small class="text-muted d-block">Gol. Darah</small>
                                            <span id="modal-goldar">-</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Kolom Kanan - Data Lengkap -->
                            <div class="col-md-8">
                                <ul class="nav nav-tabs nav-justified mb-3" id="patientTabs" role="tablist">
                                    <li class="nav-item">
                                        <a class="nav-link active" id="personal-tab" data-toggle="tab" href="#personal" role="tab" aria-controls="personal" aria-selected="true">
                                            <i class="fas fa-user mr-1"></i> Data Pribadi
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link" id="contact-tab" data-toggle="tab" href="#contact" role="tab" aria-controls="contact" aria-selected="false">
                                            <i class="fas fa-address-card mr-1"></i> Kontak & Alamat
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link" id="work-tab" data-toggle="tab" href="#work" role="tab" aria-controls="work" aria-selected="false">
                                            <i class="fas fa-briefcase mr-1"></i> Pekerjaan
                                        </a>
                                    </li>
                                </ul>
                                
                                <div class="tab-content" id="patientTabsContent">
                                    <!-- Tab Data Pribadi -->
                                    <div class="tab-pane fade show active" id="personal" role="tabpanel" aria-labelledby="personal-tab">
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="form-group mb-2">
                                                    <label class="small text-muted">No. KTP</label>
                                                    <p id="modal-ktp" class="font-weight-bold">Memuat...</p>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-group mb-2">
                                                    <label class="small text-muted">Status Nikah</label>
                                                    <p id="modal-nikah" class="font-weight-bold">Memuat...</p>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-group mb-2">
                                                    <label class="small text-muted">Agama</label>
                                                    <p id="modal-agama" class="font-weight-bold">Memuat...</p>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-group mb-2">
                                                    <label class="small text-muted">Pendidikan</label>
                                                    <p id="modal-pendidikan" class="font-weight-bold">Memuat...</p>
                                                </div>
                                            </div>
                                            <div class="col-md-12">
                                                <div class="form-group mb-2">
                                                    <label class="small text-muted">Nama Ibu</label>
                                                    <p id="modal-ibu" class="font-weight-bold">Memuat...</p>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <!-- Tab Kontak & Alamat -->
                                    <div class="tab-pane fade" id="contact" role="tabpanel" aria-labelledby="contact-tab">
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="form-group mb-2">
                                                    <label class="small text-muted">No. Telepon</label>
                                                    <p id="modal-telp" class="font-weight-bold">Memuat...</p>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-group mb-2">
                                                    <label class="small text-muted">Email</label>
                                                    <p id="modal-email" class="font-weight-bold">Memuat...</p>
                                                </div>
                                            </div>
                                            <div class="col-md-12">
                                                <div class="form-group mb-2">
                                                    <label class="small text-muted">Alamat</label>
                                                    <p id="modal-alamat" class="font-weight-bold">Memuat...</p>
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="form-group mb-2">
                                                    <label class="small text-muted">Kelurahan</label>
                                                    <p id="modal-kelurahan" class="font-weight-bold">Memuat...</p>
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="form-group mb-2">
                                                    <label class="small text-muted">Kecamatan</label>
                                                    <p id="modal-kecamatan" class="font-weight-bold">Memuat...</p>
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="form-group mb-2">
                                                    <label class="small text-muted">Kabupaten</label>
                                                    <p id="modal-kabupaten" class="font-weight-bold">Memuat...</p>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <!-- Tab Pekerjaan -->
                                    <div class="tab-pane fade" id="work" role="tabpanel" aria-labelledby="work-tab">
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="form-group mb-2">
                                                    <label class="small text-muted">Pekerjaan</label>
                                                    <p id="modal-pekerjaan" class="font-weight-bold">Memuat...</p>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-group mb-2">
                                                    <label class="small text-muted">Perusahaan</label>
                                                    <p id="modal-perusahaan" class="font-weight-bold">Memuat...</p>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-group mb-2">
                                                    <label class="small text-muted">Hubungan Keluarga</label>
                                                    <p id="modal-hubkel" class="font-weight-bold">Memuat...</p>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-group mb-2">
                                                    <label class="small text-muted">Nama Keluarga</label>
                                                    <p id="modal-namakel" class="font-weight-bold">Memuat...</p>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-secondary rounded-pill px-4" data-dismiss="modal">
                    <i class="fas fa-times mr-1"></i> Tutup
                </button>
            </div>
        </div>
    </div>
</div>

<?php require_once 'footer_dokter.php'; ?>

<!-- MODIFIKASI: Tambahkan library Lightbox2 -->
<link href="https://cdnjs.cloudflare.com/ajax/libs/lightbox2/2.11.3/css/lightbox.min.css" rel="stylesheet">
<script src="https://cdnjs.cloudflare.com/ajax/libs/lightbox2/2.11.3/js/lightbox-plus-jquery.min.js"></script>

<!-- Page level plugins -->
<script src="../assets/sb-admin-2/vendor/jquery/jquery.min.js"></script>
<script src="../assets/sb-admin-2/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>

<!-- Page level custom scripts -->
<script>
 $(document).ready(function() {
    // Handle modal show event
    $('#detailModal').on('show.bs.modal', function (event) {
        var button = $(event.relatedTarget);
        var id = button.data('id');
        var norm = button.data('norm');
        
        // Reset modal content
        $('#modal-norm').text(norm);
        $('#modal-nama').text('Memuat...');
        $('#modal-jk-badge').text('Memuat...');
        $('#modal-ttl').text('Memuat...');
        $('#modal-umur').text('Memuat...');
        $('#modal-ktp').text('Memuat...');
        $('#modal-goldar').text('Memuat...');
        $('#modal-nikah').text('Memuat...');
        $('#modal-agama').text('Memuat...');
        $('#modal-pendidikan').text('Memuat...');
        $('#modal-telp').text('Memuat...');
        $('#modal-email').text('Memuat...');
        $('#modal-alamat').text('Memuat...');
        $('#modal-kelurahan').text('Memuat...');
        $('#modal-kecamatan').text('Memuat...');
        $('#modal-kabupaten').text('Memuat...');
        $('#modal-pekerjaan').text('Memuat...');
        $('#modal-perusahaan').text('Memuat...');
        $('#modal-ibu').text('Memuat...');
        $('#modal-hubkel').text('Memuat...');
        $('#modal-namakel').text('Memuat...');
        $('#modal-foto').attr('src', 'https://via.placeholder.com/150');
        
        // Load patient data via AJAX
        $.ajax({
            url: 'get_pasien_detail.php',
            type: 'POST',
            data: {id: id, norm: norm},
            dataType: 'json',
            success: function(response) {
                if(response.status === 'success') {
                    // Fill personal data
                    $('#modal-nama').text(response.data.nm_pasien || '-');
                    
                    // Set gender badge
                    var jk = response.data.jk;
                    if (jk === 'L') {
                        $('#modal-jk-badge').removeClass('badge-info badge-danger').addClass('badge-primary').html('<i class="fas fa-mars mr-1"></i> Laki-laki');
                    } else if (jk === 'P') {
                        $('#modal-jk-badge').removeClass('badge-info badge-primary').addClass('badge-danger').html('<i class="fas fa-venus mr-1"></i> Perempuan');
                    } else {
                        $('#modal-jk-badge').removeClass('badge-primary badge-danger').addClass('badge-info').text('-');
                    }
                    
                    $('#modal-ttl').text((response.data.tmp_lahir || '-') + ', ' + (response.data.tgl_lahir ? formatDate(response.data.tgl_lahir) : '-'));
                    $('#modal-umur').text(response.data.umur || '-');
                    $('#modal-ktp').text(response.data.no_ktp || '-');
                    $('#modal-goldar').text(response.data.gol_darah || '-');
                    $('#modal-nikah').text(response.data.stts_nikah || '-');
                    $('#modal-agama').text(response.data.agama || '-');
                    $('#modal-pendidikan').text(response.data.pnd || '-');
                    
                    // Fill contact and address data
                    $('#modal-telp').text(response.data.no_tlp || '-');
                    $('#modal-email').text(response.data.email || '-');
                    $('#modal-alamat').text(response.data.alamat || '-');
                    $('#modal-kelurahan').text(response.data.kelurahanpj || '-');
                    $('#modal-kecamatan').text(response.data.kecamatanpj || '-');
                    $('#modal-kabupaten').text(response.data.kabupatenpj || '-');
                    
                    // Fill work and family data
                    $('#modal-pekerjaan').text(response.data.pekerjaan || '-');
                    $('#modal-perusahaan').text(response.data.nama_perusahaan || response.data.perusahaan_pasien || '-');
                    $('#modal-ibu').text(response.data.nm_ibu || '-');
                    $('#modal-hubkel').text(response.data.keluarga || '-');
                    $('#modal-namakel').text(response.data.namakeluarga || '-');
                    
                    // Set patient photo
                    if (response.data.foto_pasien) {
                        $('#modal-foto').attr('src', '../uploads/pasien/' + response.data.foto_pasien);
                    } else {
                        // Set default avatar based on gender
                        if (jk === 'L') {
                            $('#modal-foto').attr('src', 'https://ui-avatars.com/api/?name=' + encodeURIComponent(response.data.nm_pasien) + '&background=4e73df&color=fff&size=150');
                        } else if (jk === 'P') {
                            $('#modal-foto').attr('src', 'https://ui-avatars.com/api/?name=' + encodeURIComponent(response.data.nm_pasien) + '&background=e83e8c&color=fff&size=150');
                        } else {
                            $('#modal-foto').attr('src', 'https://ui-avatars.com/api/?name=' + encodeURIComponent(response.data.nm_pasien) + '&background=6c757d&color=fff&size=150');
                        }
                    }
                } else {
                    alert('Gagal memuat data pasien: ' + response.message);
                }
            },
            error: function(xhr, status, error) {
                console.error(xhr.responseText);
                alert('Terjadi kesalahan saat memuat data pasien');
            }
        });
    });
    
    // Auto-submit form when date filters change
    $('#filterTanggal, #filterBulan, #filterTahun').on('change', function() {
        // Add small delay to prevent multiple submissions
        clearTimeout(window.filterTimeout);
        window.filterTimeout = setTimeout(function() {
            $('#filterForm').submit();
        }, 500);
    });

    // Clear other date filters when specific date is selected
    $('#filterTanggal').on('change', function() {
        if ($(this).val() !== '') {
            $('#filterBulan').val('');
            $('#filterTahun').val('');
        }
    });

    // Clear specific date when month or year is selected
    $('#filterBulan, #filterTahun').on('change', function() {
        if ($(this).val() !== '') {
            $('#filterTanggal').val('');
        }
    });
    
    // Helper functions
    function formatDate(dateString) {
        var date = new Date(dateString);
        return date.getDate() + '/' + (date.getMonth() + 1) + '/' + date.getFullYear();
    }
    
    function formatCurrency(amount) {
        if (!amount) return 'Rp 0';
        return 'Rp ' + parseInt(amount).toLocaleString('id-ID');
    }
});
</script>

<style>
/* MODIFIKASI: Tambahkan style untuk foto dan inisial pasien */
.patient-photo-table {
    width: 50px;
    height: 50px;
    object-fit: cover;
    border-radius: 50%;
    border: 2px solid #e3e6f0;
    cursor: pointer;
    transition: transform 0.2s, box-shadow 0.2s;
}

.patient-photo-table:hover {
    transform: scale(1.1);
    box-shadow: 0 4px 8px rgba(0,0,0,0.15);
}

.patient-initials {
    width: 50px;
    height: 50px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-weight: bold;
    font-size: 18px;
    margin: 0 auto; /* Untuk menengahkan secara horizontal */
}

.bg-male {
    background-color: #4e73df; /* Warna biru untuk laki-laki */
}

.bg-female {
    background-color: #e83e8c; /* Warna pink untuk perempuan */
}

/* Filter Section Styles */
.filter-section {
    background: linear-gradient(135deg, #f8f9fc 0%, #e9ecef 100%);
    border-radius: 10px;
    padding: 20px;
    border: 1px solid #e3e6f0;
    box-shadow: 0 0.15rem 1.75rem 0 rgba(58, 59, 69, 0.1);
}

.filter-section .form-label {
    font-weight: 600;
    color: #5a5c69;
    margin-bottom: 0.5rem;
    font-size: 0.875rem;
}

.filter-section .input-group-text {
    background-color: #4e73df;
    color: white;
    border: 1px solid #4e73df;
}

.filter-section .form-control {
    border: 1px solid #d1d3e2;
    transition: all 0.3s ease;
}

.filter-section .form-control:focus {
    border-color: #4e73df;
    box-shadow: 0 0 0 0.2rem rgba(78, 115, 223, 0.25);
}

.filter-section .btn-primary {
    background-color: #4e73df;
    border-color: #4e73df;
    transition: all 0.3s ease;
}

.filter-section .btn-primary:hover {
    background-color: #2e59d9;
    border-color: #2653d4;
    transform: translateY(-1px);
    box-shadow: 0 4px 8px rgba(0,0,0,0.1);
}

.filter-section .btn-secondary {
    background-color: #858796;
    border-color: #858796;
    transition: all 0.3s ease;
}

.filter-section .btn-secondary:hover {
    background-color: #717384;
    border-color: #6b6d7d;
    transform: translateY(-1px);
    box-shadow: 0 4px 8px rgba(0,0,0,0.1);
}

.filter-section .btn-success {
    background-color: #1cc88a;
    border-color: #1cc88a;
    transition: all 0.3s ease;
}

.filter-section .btn-success:hover {
    background-color: #17a673;
    border-color: #169b6b';
    transform: translateY(-1px);
    box-shadow: 0 4px 8px rgba(0,0,0,0.1);
}

.filter-section .btn-warning {
    background-color: #f6c23e;
    border-color: #f6c23e;
    color: white;
    transition: all 0.3s ease;
}

.filter-section .btn-warning:hover {
    background-color: #f4b619';
    border-color: #f4b316';
    transform: translateY(-1px);
    box-shadow: 0 4px 8px rgba(0,0,0,0.1);
}

/* Active Filters Badge Styles */
.alert-info {
    background: linear-gradient(135deg, #36b9cc 0%, #258391 100%);
    border: none;
    border-radius: 8px;
}

.alert-info .badge {
    font-size: 0.75rem;
    padding: 0.375rem 0.75rem;
    border-radius: 20px;
    font-weight: 500;
}

/* Modal Styles */
.modal-lg {
    max-width: 900px;
}

.modal-content {
    border-radius: 15px;
    overflow: hidden;
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
}

.modal-header {
    background: linear-gradient(135deg, #4e73df 0%, #224abe 100%);
    color: white;
    border-radius: 15px 15px 0 0;
}

.modal-header .close {
    color: white;
    opacity: 0.8;
}

.modal-header .close:hover {
    opacity: 1;
}

/* Profile Picture Styles */
.profile-pic-container {
    position: relative;
    width: 150px;
    height: 150px;
    margin: 0 auto;
}

.profile-pic {
    width: 150px;
    height: 150px;
    border-radius: 50%;
    object-fit: cover;
    border: 5px solid #fff;
    box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
}

/* Info Box Styles */
.info-box {
    background: #f8f9fc;
    border-radius: 10px;
    padding: 15px;
    margin-top: 20px;
}

.info-item {
    display: flex;
    align-items: center;
    margin-bottom: 15px;
}

.info-item:last-child {
    margin-bottom: 0;
}

.info-item i {
    font-size: 1.5rem;
    margin-right: 15px;
    width: 30px;
    text-align: center;
}

.info-item div {
    flex: 1;
}

.info-item small {
    font-size: 0.75rem;
    font-weight: 600;
    color: #6c757d;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.info-item span {
    font-weight: 600;
    color: #333;
}

/* Tab Styles */
.nav-tabs {
    border-bottom: 2px solid #e9ecef;
}

.nav-tabs .nav-link {
    color: #6c757d;
    font-weight: 500;
    border: none;
    border-bottom: 2px solid transparent;
    border-radius: 0;
    padding: 0.75rem 1rem;
    transition: all 0.3s ease;
}

.nav-tabs .nav-link:hover {
    color: #4e73df;
    border-bottom: 2px solid #4e73df;
}

.nav-tabs .nav-link.active {
    color: #4e73df;
    background-color: transparent;
    border-bottom: 2px solid #4e73df;
    font-weight: 600;
}

.tab-content {
    padding: 1.5rem 0;
}

.form-group {
    margin-bottom: 1rem;
}

.form-group label {
    font-weight: 600;
    color: #6c757d;
    margin-bottom: 0.25rem;
    text-transform: uppercase;
    font-size: 0.75rem;
    letter-spacing: 0.5px;
}

.form-group p {
    margin-bottom: 0;
    color: #333;
    font-size: 0.95rem;
}

/* Button Styles */
.btn-primary.rounded-circle {
    width: 36px;
    height: 36px;
    padding: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 50%;
    box-shadow: 0 4px 8px rgba(78, 115, 223, 0.3);
    transition: all 0.3s ease;
}

.btn-primary.rounded-circle:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 12px rgba(78, 115, 223, 0.4);
}

.btn-secondary.rounded-pill {
    border-radius: 50px;
    font-weight: 500;
    transition: all 0.3s ease;
}

.btn-secondary.rounded-pill:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
}

/* Responsive adjustments */
@media (max-width: 768px) {
    .modal-lg {
        max-width: 95%;
        margin: 10px auto;
    }
    
    .profile-pic-container {
        width: 120px;
        height: 120px;
    }
    
    .profile-pic {
        width: 120px;
        height: 120px;
    }
    
    .info-box {
        padding: 10px;
    }
    
    .info-item i {
        font-size: 1.2rem;
        margin-right: 10px;
    }
}
</style>
