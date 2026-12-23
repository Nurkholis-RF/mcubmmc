<?php
// =============================================================================
// DATA PERUSAHAAN - SISTEM MCU
// =============================================================================
// Set judul halaman untuk header.php
$page_title = "Manajemen Perusahaan";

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

// =============================================================================
// 3. VARIABEL & NOTIFIKASI
// =============================================================================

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
// 4. LOGIKA FORM (TAMBAH/EDIT/HAPUS)
// =============================================================================

$is_edit = isset($_GET['edit']);
$edit_data = null;
$kode_perusahaan = '';

if ($is_edit) {
    $edit_id = $_GET['edit'];
    $stmt = $koneksi->prepare("SELECT * FROM perusahaan WHERE kode_perusahaan = ?");
    $stmt->bind_param("s", $edit_id);
    $stmt->execute();
    $edit_data = $stmt->get_result()->fetch_assoc();
    $kode_perusahaan = $edit_data['kode_perusahaan'] ?? '';
} else {
    // Generate kode otomatis
    $result_kode = $koneksi->query("SELECT MAX(kode_perusahaan) AS max_kode FROM perusahaan");
    $row_kode = $result_kode->fetch_assoc();
    $last_kode = $row_kode['max_kode'] ?? 'P000';

    $num = (int)substr($last_kode, 1);
    $new_num = $num + 1;
    $kode_perusahaan = 'P' . str_pad($new_num, 3, '0', STR_PAD_LEFT);
}

// Proses hapus
if (isset($_GET['hapus'])) {
    $hapus_id = $_GET['hapus'];
    $stmt = $koneksi->prepare("DELETE FROM perusahaan WHERE kode_perusahaan = ?");
    $stmt->bind_param("s", $hapus_id);
    if ($stmt->execute()) {
        $_SESSION['sukses'] = true;
    } else {
        $_SESSION['error'] = $stmt->error;
    }
    header("Location: data_perusahaan.php");
    exit;
}

// Proses simpan/update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $kode_perusahaan = $_POST['kode_perusahaan'];
    $nama_perusahaan = $_POST['nama_perusahaan'];
    $alamat = $_POST['alamat'];
    $no_tlp = $_POST['no_tlp'];
    $email = $_POST['email'];

    if ($is_edit) {
        $stmt = $koneksi->prepare("UPDATE perusahaan SET nama_perusahaan = ?, alamat = ?, no_tlp = ?, email = ? WHERE kode_perusahaan = ?");
        $stmt->bind_param("sssss", $nama_perusahaan, $alamat, $no_tlp, $email, $kode_perusahaan);
    } else {
        $stmt = $koneksi->prepare("INSERT INTO perusahaan (kode_perusahaan, nama_perusahaan, alamat, no_tlp, email) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("sssss", $kode_perusahaan, $nama_perusahaan, $alamat, $no_tlp, $email);
    }

    if ($stmt->execute()) {
        $_SESSION['sukses'] = true;
    } else {
        $_SESSION['error'] = $stmt->error;
    }

    header("Location: data_perusahaan.php");
    exit;
}

// =============================================================================
// 5. MENAMPILKAN DATA
// =============================================================================

// Proses pencarian
$search = $koneksi->real_escape_string($_GET['search'] ?? '');
$query = "SELECT * FROM perusahaan";
if ($search) {
    $query .= " WHERE kode_perusahaan LIKE '%$search%' OR nama_perusahaan LIKE '%$search%'";
}
$query .= " ORDER BY nama_perusahaan ASC";
$result = $koneksi->query($query);

// =============================================================================
// 6. INCLUDE KOMPONEN LAYOUT - SAMA SEPERTI DASHBOARD
// =============================================================================

// Include header dulu
include 'header.php';
?>

<?php
// Include sidebar secara manual - SAMA SEPERTI DASHBOARD
include 'sidebar.php';
?>

<!-- Content Wrapper -->
<div id="content-wrapper" class="d-flex flex-column">
    <!-- Main Content -->
    <div id="content">
        <?php
        // Include navbar secara manual - SAMA SEPERTI DASHBOARD
        include 'navbar.php';
        ?>
        
        <!-- Begin Page Content -->
        <div class="container-fluid">

            <!-- Page Heading -->
            <div class="d-sm-flex align-items-center justify-content-between mb-4">
                <h1 class="h3 mb-0 text-gray-800">Manajemen Data Perusahaan</h1>
                <div class="text-muted small"><?php echo date('l, d F Y'); ?></div>
            </div>

            <!-- Notifikasi -->
            <?php if ($error_msg): ?>
                <div class="row">
                    <div class="col-12">
                        <div class="alert alert-danger alert-dismissible fade show animate__animated animate__fadeInDown">
                            <strong><i class="fas fa-exclamation-triangle mr-2"></i>Gagal!</strong> <?= htmlspecialchars($error_msg) ?>
                            <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>
                    </div>
                </div>
            <?php elseif ($sukses_simpan): ?>
                <div class="row">
                    <div class="col-12">
                        <div class="alert alert-success alert-dismissible fade show animate__animated animate__fadeInDown">
                            <strong><i class="fas fa-check-circle mr-2"></i>Berhasil!</strong> Data perusahaan berhasil disimpan.
                            <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Tab Navigation -->
            <div class="row">
                <div class="col-12">
                    <ul class="nav nav-tabs mb-4" id="perusahaanTabs" role="tablist">
                        <li class="nav-item">
                            <a class="nav-link <?= !$is_edit ? 'active' : '' ?>" id="input-tab" data-toggle="tab" href="#input" role="tab" aria-controls="input" aria-selected="<?= !$is_edit ? 'true' : 'false' ?>">
                                <i class="fas fa-plus-circle mr-2"></i>Input Perusahaan
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= $is_edit ? 'active' : '' ?>" id="list-tab" data-toggle="tab" href="#list" role="tab" aria-controls="list" aria-selected="<?= $is_edit ? 'true' : 'false' ?>">
                                <i class="fas fa-list mr-2"></i>Perusahaan Terdaftar
                            </a>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Tab Content -->
            <div class="tab-content" id="perusahaanTabContent">
                <!-- Input Tab -->
                <div class="tab-pane fade <?= !$is_edit ? 'show active' : '' ?>" id="input" role="tabpanel" aria-labelledby="input-tab">
                    <div class="row mt-3">
                        <div class="col-12">
                            <div class="card shadow mb-4">
                                <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
                                    <h6 class="m-0 font-weight-bold text-primary">
                                        <i class="fas fa-building mr-2"></i><?= $is_edit ? 'Edit' : 'Tambah' ?> Data Perusahaan
                                    </h6>
                                </div>
                                <div class="card-body">
                                    <form method="post" id="perusahaanForm">
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label for="kode_perusahaan" class="font-weight-bold">Kode Perusahaan</label>
                                                    <input type="text" name="kode_perusahaan" id="kode_perusahaan" class="form-control" value="<?= htmlspecialchars($kode_perusahaan) ?>" readonly>
                                                    <small class="form-text text-muted">Kode otomatis di-generate oleh sistem</small>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label for="nama_perusahaan" class="font-weight-bold">Nama Perusahaan <span class="text-danger">*</span></label>
                                                    <input type="text" name="nama_perusahaan" id="nama_perusahaan" class="form-control" value="<?= htmlspecialchars($edit_data['nama_perusahaan'] ?? '') ?>" required>
                                                    <small class="form-text text-muted">Masukkan nama perusahaan lengkap</small>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="row">
                                            <div class="col-md-12">
                                                <div class="form-group">
                                                    <label for="alamat" class="font-weight-bold">Alamat Perusahaan</label>
                                                    <textarea name="alamat" id="alamat" class="form-control" rows="3" placeholder="Alamat lengkap perusahaan"><?= htmlspecialchars($edit_data['alamat'] ?? '') ?></textarea>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label for="no_tlp" class="font-weight-bold">Nomor Telepon</label>
                                                    <input type="text" name="no_tlp" id="no_tlp" class="form-control" value="<?= htmlspecialchars($edit_data['no_tlp'] ?? '') ?>" placeholder="0812-3456-7890">
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label for="email" class="font-weight-bold">Email Perusahaan</label>
                                                    <input type="email" name="email" id="email" class="form-control" value="<?= htmlspecialchars($edit_data['email'] ?? '') ?>" placeholder="perusahaan@example.com">
                                                </div>
                                            </div>
                                        </div>
                                        <div class="row">
                                            <div class="col-12 text-right">
                                                <button type="submit" class="btn btn-success">
                                                    <i class="fas fa-save mr-2"></i><?= $is_edit ? 'Update Data' : 'Simpan Data' ?>
                                                </button>
                                                <?php if ($is_edit): ?>
                                                    <a href="data_perusahaan.php" class="btn btn-secondary">
                                                        <i class="fas fa-times mr-2"></i>Batal
                                                    </a>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- List Tab -->
                <div class="tab-pane fade <?= $is_edit ? 'show active' : '' ?>" id="list" role="tabpanel" aria-labelledby="list-tab">
                    <div class="row mt-3">
                        <div class="col-12">
                            <div class="card shadow mb-4">
                                <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
                                    <h6 class="m-0 font-weight-bold text-primary">
                                        <i class="fas fa-list mr-2"></i>Daftar Perusahaan
                                    </h6>
                                    <div class="dropdown no-arrow">
                                        <form method="get" class="form-inline">
                                            <div class="input-group">
                                                <input type="text" name="search" class="form-control form-control-sm" placeholder="Cari Kode/Nama Perusahaan..." value="<?= htmlspecialchars($search) ?>">
                                                <div class="input-group-append">
                                                    <button class="btn btn-sm btn-primary" type="submit"><i class="fas fa-search"></i></button>
                                                    <?php if ($search): ?>
                                                        <a href="data_perusahaan.php" class="btn btn-sm btn-secondary">
                                                            <i class="fas fa-times"></i>
                                                        </a>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                                <div class="card-body">
                                    <div class="table-responsive">
                                        <table class="table table-bordered table-hover">
                                            <thead class="thead-light">
                                                <tr>
                                                    <th width="10%">Kode</th>
                                                    <th width="25%">Nama Perusahaan</th>
                                                    <th width="30%">Alamat</th>
                                                    <th width="15%">Telepon</th>
                                                    <th width="15%">Email</th>
                                                    <th width="5%">Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php if ($result->num_rows > 0): ?>
                                                    <?php while ($row = $result->fetch_assoc()): ?>
                                                        <tr>
                                                            <td>
                                                                <span class="badge badge-primary"><?= htmlspecialchars($row['kode_perusahaan']) ?></span>
                                                            </td>
                                                            <td><strong><?= htmlspecialchars($row['nama_perusahaan']) ?></strong></td>
                                                            <td><?= htmlspecialchars($row['alamat']) ?></td>
                                                            <td><?= htmlspecialchars($row['no_tlp']) ?></td>
                                                            <td><?= htmlspecialchars($row['email']) ?></td>
                                                            <td class="text-center">
                                                                <div class="btn-group btn-group-sm" role="group">
                                                                    <a href="data_perusahaan.php?edit=<?= $row['kode_perusahaan'] ?>" class="btn btn-primary" title="Edit">
                                                                        <i class="fas fa-edit"></i>
                                                                    </a>
                                                                    <a href="data_perusahaan.php?hapus=<?= $row['kode_perusahaan'] ?>" 
                                                                       onclick="return confirm('Apakah Anda yakin ingin menghapus perusahaan <?= htmlspecialchars($row['nama_perusahaan']) ?>?')" 
                                                                       class="btn btn-danger" title="Hapus">
                                                                        <i class="fas fa-trash"></i>
                                                                    </a>
                                                                </div>
                                                            </td>
                                                        </tr>
                                                    <?php endwhile; ?>
                                                <?php else: ?>
                                                    <tr>
                                                        <td colspan="6" class="text-center py-4">
                                                            <i class="fas fa-building fa-3x text-muted mb-3"></i>
                                                            <p class="text-muted"><?= $search ? 'Tidak ditemukan hasil pencarian' : 'Belum ada data perusahaan' ?></p>
                                                            <?php if ($search): ?>
                                                                <a href="data_perusahaan.php" class="btn btn-sm btn-primary">
                                                                    <i class="fas fa-redo mr-2"></i>Tampilkan Semua
                                                                </a>
                                                            <?php endif; ?>
                                                        </td>
                                                    </tr>
                                                <?php endif; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                    
                                    <!-- Jumlah Data -->
                                    <div class="mt-3 text-muted">
                                        <i class="fas fa-info-circle mr-1"></i>
                                        Total: <?= $result->num_rows ?> perusahaan terdaftar
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

        </div>
        <!-- /.container-fluid -->

        <?php
        // Include footer - SAMA SEPERTI DASHBOARD
        include 'footer.php';
        ?>
    </div>
    <!-- End of Main Content -->
</div>
<!-- End of Content Wrapper -->

<!-- Custom CSS untuk halaman perusahaan -->
<style>
/* Perbaikan tampilan tanpa mengubah sidebar */
.card-stat {
    transition: transform 0.3s;
}

.card-stat:hover {
    transform: translateY(-5px);
}

.stat-icon {
    transition: all 0.3s;
}

.card-stat:hover .stat-icon {
    color: #5a5c69 !important;
}

/* Styling untuk table yang lebih baik */
.table-hover tbody tr:hover {
    background-color: rgba(78, 115, 223, 0.05);
}

/* Styling untuk tab navigation */
.nav-tabs .nav-link {
    border: 1px solid transparent;
    border-top-left-radius: 0.35rem;
    border-top-right-radius: 0.35rem;
    transition: all 0.3s;
}

.nav-tabs .nav-link:hover {
    border-color: #e3e6f0 #e3e6f0 #dee2e6;
}

.nav-tabs .nav-link.active {
    color: #4e73df;
    background-color: #fff;
    border-color: #dee2e6 #dee2e6 #fff;
}

/* Responsif untuk table */
@media (max-width: 768px) {
    .table-responsive {
        font-size: 0.875rem;
    }
    
    .btn-group-sm .btn {
        padding: 0.25rem 0.5rem;
        font-size: 0.75rem;
    }
}
</style>

<!-- Page level custom scripts -->
<script>
$(document).ready(function() {
    // Auto close alerts after 5 seconds
    setTimeout(function() {
        $(".alert:not(.alert-permanent)").fadeTo(500, 0).slideUp(500, function() {
            $(this).remove();
        });
    }, 5000);
    
    // Form validation
    $('#perusahaanForm').submit(function(e) {
        // Reset error states
        $('.is-invalid').removeClass('is-invalid');
        $('.invalid-feedback').remove();
        
        let isValid = true;
        
        // Validate company name
        const namaPerusahaan = $('#nama_perusahaan').val().trim();
        if (namaPerusahaan.length < 3) {
            $('#nama_perusahaan').addClass('is-invalid').after(
                '<div class="invalid-feedback">Nama perusahaan minimal 3 karakter</div>'
            );
            isValid = false;
        }
        
        // Validate email if filled
        const email = $('#email').val().trim();
        if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
            $('#email').addClass('is-invalid').after(
                '<div class="invalid-feedback">Format email tidak valid</div>'
            );
            isValid = false;
        }
        
        // Validate phone number if filled
        const noTlp = $('#no_tlp').val().trim();
        if (noTlp && !/^[0-9\-\+\(\)\s]{10,15}$/.test(noTlp)) {
            $('#no_tlp').addClass('is-invalid').after(
                '<div class="invalid-feedback">Format nomor telepon tidak valid</div>'
            );
            isValid = false;
        }
        
        if (!isValid) {
            e.preventDefault();
            return false;
        }
        
        return true;
    });
    
    // Real-time validation for company name
    $('#nama_perusahaan').on('blur', function() {
        const value = $(this).val().trim();
        if (value.length < 3) {
            $(this).addClass('is-invalid');
            if (!$(this).next('.invalid-feedback').length) {
                $(this).after('<div class="invalid-feedback">Nama perusahaan minimal 3 karakter</div>');
            }
        } else {
            $(this).removeClass('is-invalid');
            $(this).next('.invalid-feedback').remove();
        }
    });
    
    // Real-time validation for email
    $('#email').on('blur', function() {
        const value = $(this).val().trim();
        if (value && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) {
            $(this).addClass('is-invalid');
            if (!$(this).next('.invalid-feedback').length) {
                $(this).after('<div class="invalid-feedback">Format email tidak valid</div>');
            }
        } else {
            $(this).removeClass('is-invalid');
            $(this).next('.invalid-feedback').remove();
        }
    });
    
    // Clear validation on input
    $('input, textarea').on('input', function() {
        if ($(this).hasClass('is-invalid')) {
            $(this).removeClass('is-invalid');
            $(this).next('.invalid-feedback').remove();
        }
    });
    
    // Auto switch to list tab after successful save (if not editing)
    <?php if ($sukses_simpan && !$is_edit): ?>
    $('#list-tab').tab('show');
    <?php endif; ?>
    
    // Focus on search input when list tab is active
    $('a[data-toggle="tab"]').on('shown.bs.tab', function(e) {
        if (e.target.id === 'list-tab') {
            $('input[name="search"]').focus();
        }
    });
    
    // Confirm before deleting
    $(document).on('click', 'a[href*="hapus="]', function(e) {
        const href = $(this).attr('href');
        const companyName = $(this).closest('tr').find('td:nth-child(2)').text().trim();
        
        e.preventDefault();
        
        Swal.fire({
            title: 'Konfirmasi Hapus',
            html: `Apakah Anda yakin ingin menghapus perusahaan <strong>${companyName}</strong>?<br><br>
                  <small class="text-danger">Perhatian: Data yang dihapus tidak dapat dikembalikan</small>`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#3085d6',
            confirmButtonText: 'Ya, Hapus!',
            cancelButtonText: 'Batal',
            reverseButtons: true,
            focusCancel: true
        }).then((result) => {
            if (result.isConfirmed) {
                window.location.href = href;
            }
        });
    });
    
    // Highlight active tab based on URL parameter
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.has('edit')) {
        $('#input-tab').tab('show');
        $('#nama_perusahaan').focus();
    }
});
</script>
