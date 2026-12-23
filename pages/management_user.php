<?php
// =============================================================================
// MANAJEMEN USER - SISTEM MCU
// =============================================================================
// WAJIB: Set judul halaman SEBELUM include header
$page_title = "Manajemen User";

// 1. INISIALISASI & KEAMANAN
// =============================================================================

// Konfigurasi keamanan session
ini_set('session.use_only_cookies', 1);
ini_set('session.cookie_httponly', 1);
if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
    ini_set('session.cookie_secure', 1);
}

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Cek login dan role
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// Regenerasi ID session untuk mencegah session fixation
if (!isset($_SESSION['id_regenerated'])) {
    session_regenerate_id(true);
    $_SESSION['id_regenerated'] = true;
}

// Cek verifikasi password untuk halaman ini
$access_password = 'bmmc2026';
$show_password_form = false;

// Reset verifikasi jika berasal dari halaman lain
$current_page = basename($_SERVER['PHP_SELF']);
$last_page = $_SESSION['last_page'] ?? '';

// Jika berasal dari halaman berbeda, reset verifikasi
if ($last_page !== $current_page) {
    unset($_SESSION['management_user_verified']);
}

// Simpan halaman saat ini sebagai last_page
$_SESSION['last_page'] = $current_page;

if (!isset($_SESSION['management_user_verified'])) {
    $show_password_form = true;
    if (isset($_POST['verify_password'])) {
        if ($_POST['access_password'] === $access_password) {
            $_SESSION['management_user_verified'] = true;
            $show_password_form = false;
            // Redirect untuk menghilangkan POST
            header("Location: " . $_SERVER['PHP_SELF']);
            exit;
        } else {
            $password_error = "Password salah!";
        }
    }
}

$username = $_SESSION['user'] ?? 'Administrator';

// =============================================================================
// 2. KONEKSI DATABASE
// =============================================================================

require_once '../conf/koneksi.php';

// =============================================================================
// 3. VARIABEL & KONFIGURASI
// =============================================================================

$notif = '';

// =============================================================================
// 4. AMBIL DATA PERUSAHAAN UNTUK DROPDOWN
// =============================================================================

$perusahaan_query = $koneksi->query("SELECT kode_perusahaan, nama_perusahaan FROM perusahaan ORDER BY nama_perusahaan");
$perusahaan_options = '';
while ($perusahaan = $perusahaan_query->fetch_assoc()) {
    $perusahaan_options .= '<option value="'.htmlspecialchars($perusahaan['kode_perusahaan']).'">'.htmlspecialchars($perusahaan['nama_perusahaan']).'</option>';
}

// =============================================================================
// 5. LOGIKA FORM (TAMBAH/EDIT/HAPUS)
// =============================================================================

// Hanya proses form jika sudah terverifikasi
if (!$show_password_form) {
    // Tambah user baru
    if (isset($_POST['tambah_user'])) {
        $username = trim($koneksi->real_escape_string($_POST['username']));
        $password_plain = $_POST['password']; // Simpan password plain text
        $password_hash = password_hash($password_plain, PASSWORD_DEFAULT);
        $role = $koneksi->real_escape_string($_POST['role']);
        $kode_perusahaan = ($_POST['role'] === 'perusahaan' && !empty($_POST['kode_perusahaan'])) 
            ? $koneksi->real_escape_string($_POST['kode_perusahaan']) 
            : null;
        $nik = !empty($_POST['nik']) ? $koneksi->real_escape_string($_POST['nik']) : null;

        // Validasi input
        $errors = [];
        
        if (strlen($username) < 3) {
            $errors[] = "Username minimal 3 karakter";
        }
        
        if (strlen($password_plain) < 6) {
            $errors[] = "Password minimal 6 karakter";
        }
        
        if ($role === 'perusahaan' && empty($_POST['kode_perusahaan'])) {
            $errors[] = "Perusahaan wajib dipilih untuk role Perusahaan";
        }

        // Cek username sudah ada
        $check_stmt = $koneksi->prepare("SELECT id FROM users WHERE username = ?");
        $check_stmt->bind_param("s", $username);
        $check_stmt->execute();
        $check_stmt->store_result();
        
        if ($check_stmt->num_rows > 0) {
            $errors[] = "Username sudah digunakan";
        }
        $check_stmt->close();

        if (empty($errors)) {
            // SIMPAN PASSWORD PLAIN TEXT di password_visible
            $stmt = $koneksi->prepare("INSERT INTO users (username, nik, password, password_visible, role, kode_perusahaan) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("ssssss", $username, $nik, $password_hash, $password_plain, $role, $kode_perusahaan);
            
            if ($stmt->execute()) {
                $_SESSION['success'] = "User berhasil ditambahkan";
                header("Location: management_user.php");
                exit;
            } else {
                $notif = "Gagal menambahkan user: " . $stmt->error;
            }
            $stmt->close();
        } else {
            $notif = implode("<br>", $errors);
        }
    }

    // Update password user
    if (isset($_POST['update_password'])) {
        $user_id = (int) $_POST['user_id'];
        $new_password_plain = $_POST['new_password']; // Simpan password plain text baru
        
        if (strlen($new_password_plain) < 6) {
            $notif = "Password minimal 6 karakter";
        } else {
            $password_hash = password_hash($new_password_plain, PASSWORD_DEFAULT);
            
            // UPDATE kedua kolom password
            $stmt = $koneksi->prepare("UPDATE users SET password = ?, password_visible = ? WHERE id = ?");
            $stmt->bind_param("ssi", $password_hash, $new_password_plain, $user_id);
            
            if ($stmt->execute()) {
                $_SESSION['success'] = "Password berhasil diupdate";
                header("Location: management_user.php");
                exit;
            } else {
                $notif = "Gagal mengupdate password: " . $stmt->error;
            }
            $stmt->close();
        }
    }

    // Hapus user
    if (isset($_GET['hapus'])) {
        $id = (int) $_GET['hapus'];
        
        if ($id == $_SESSION['user_id']) {
            $notif = "Tidak dapat menghapus akun yang sedang login";
        } else {
            $stmt = $koneksi->prepare("DELETE FROM users WHERE id = ?");
            $stmt->bind_param("i", $id);
            
            if ($stmt->execute()) {
                $_SESSION['success'] = "User berhasil dihapus";
                header("Location: management_user.php");
                exit;
            } else {
                $notif = "Gagal menghapus user: " . $stmt->error;
            }
            $stmt->close();
        }
    }
}

// =============================================================================
// 6. MENGAMBIL DATA DARI DATABASE
// =============================================================================

// Ambil data user
$query = "SELECT u.*, p.nama_perusahaan 
          FROM users u 
          LEFT JOIN perusahaan p ON u.kode_perusahaan = p.kode_perusahaan 
          ORDER BY u.id DESC";
$users = $koneksi->query($query);

// =============================================================================
// 7. INCLUDE KOMPONEN LAYOUT DENGAN STRUKTUR YANG BENAR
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
                <div class="d-flex align-items-center">
                    <div class="text-muted small mr-3"><?php echo date('l, d F Y'); ?></div>
                    <?php if (!$show_password_form): ?>
                    <a href="?logout=1" class="btn btn-outline-danger btn-sm">
                        <i class="fas fa-sign-out-alt mr-2"></i>Keluar
                    </a>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Notifikasi -->
            <?php 
            if (isset($_SESSION['success'])) {
                echo '<div class="row"><div class="col-12"><div class="alert alert-success alert-dismissible fade show">';
                echo '<strong>✅ Berhasil!</strong> ' . htmlspecialchars($_SESSION['success']);
                echo '<button type="button" class="close" data-dismiss="alert" aria-label="Close">';
                echo '<span aria-hidden="true">&times;</span>';
                echo '</button></div></div></div>';
                unset($_SESSION['success']);
            }
            
            if (!empty($notif)) {
                echo '<div class="row"><div class="col-12"><div class="alert alert-danger alert-dismissible fade show">';
                echo '<strong>❌ Gagal!</strong> ' . $notif;
                echo '<button type="button" class="close" data-dismiss="alert" aria-label="Close">';
                echo '<span aria-hidden="true">&times;</span>';
                echo '</button></div></div></div>';
            }
            ?>

            <!-- Form Tambah User -->
            <div class="row">
                <div class="col-12">
                    <div class="card shadow mb-4">
                        <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
                            <h6 class="m-0 font-weight-bold text-primary">
                                <i class="fas fa-user-plus mr-2"></i>Tambah User Baru
                            </h6>
                        </div>
                        <div class="card-body">
                            <form method="POST">
                                <input type="hidden" name="tambah_user" value="1">
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label for="username">Username *</label>
                                            <input type="text" name="username" id="username" class="form-control" required minlength="3" placeholder="Minimal 3 karakter">
                                        </div>
                                        <div class="form-group">
                                            <label for="nik">NIK (opsional)</label>
                                            <input type="text" name="nik" id="nik" class="form-control" maxlength="20" placeholder="Nomor Induk Kependudukan">
                                        </div>
                                        <div class="form-group">
                                            <label for="password">Password *</label>
                                            <input type="password" name="password" id="password" class="form-control" required minlength="6" placeholder="Minimal 6 karakter">
                                            <small class="text-muted">Password akan ditampilkan dalam bentuk teks biasa untuk admin</small>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label for="roleSelect">Role *</label>
                                            <select name="role" id="roleSelect" class="form-control" required>
                                                <option value="">Pilih Role</option>
                                                <option value="admin">Admin</option>
                                                <option value="user">User (Pasien)</option>
                                                <option value="dokter">Dokter</option>
                                                <option value="laborat">Laborat</option>
                                                <option value="radiologi">Radiologi</option>
                                                <option value="perusahaan">Perusahaan</option>
                                            </select>
                                        </div>
                                        <div class="form-group" id="perusahaanGroup" style="display: none;">
                                            <label for="kode_perusahaan">Perusahaan *</label>
                                            <select name="kode_perusahaan" id="kode_perusahaan" class="form-control">
                                                <option value="">Pilih Perusahaan</option>
                                                <?= $perusahaan_options ?>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-save mr-2"></i>Simpan User
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Tabel User -->
            <div class="row">
                <div class="col-12">
                    <div class="card shadow mb-4">
                        <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
                            <h6 class="m-0 font-weight-bold text-primary">
                                <i class="fas fa-users mr-2"></i>Daftar User
                            </h6>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-bordered" id="dataTable" width="100%" cellspacing="0">
                                    <thead class="thead-light">
                                        <tr>
                                            <th width="5%">No</th>
                                            <th width="15%">Username</th>
                                            <th width="10%">NIK</th>
                                            <th width="10%">Role</th>
                                            <th width="20%">Password</th>
                                            <th width="15%">Perusahaan</th>
                                            <th width="15%">Created</th>
                                            <th width="10%">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if ($users->num_rows === 0): ?>
                                            <tr>
                                                <td colspan="8" class="text-center py-4 text-muted">
                                                    <i class="fas fa-users-slash fa-2x mb-2"></i>
                                                    <p>Belum ada data user</p>
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php $no = 1; while ($user = $users->fetch_assoc()): ?>
                                            <tr>
                                                <td><?= $no++ ?></td>
                                                <td>
                                                    <strong><?= htmlspecialchars($user['username']) ?></strong>
                                                    <?php if($user['id'] == $_SESSION['user_id']): ?>
                                                        <span class="badge badge-primary">Anda</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?= htmlspecialchars($user['nik'] ?? '-') ?></td>
                                                <td>
                                                    <span class="badge badge-<?= 
                                                        $user['role'] == 'admin' ? 'danger' : 
                                                        ($user['role'] == 'dokter' ? 'info' : 
                                                        ($user['role'] == 'perusahaan' ? 'warning' : 'secondary'))
                                                    ?>">
                                                        <?= htmlspecialchars($user['role']) ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <?php if(!empty($user['password_visible'])): ?>
                                                        <div class="input-group input-group-sm">
                                                            <input type="password" 
                                                                   class="form-control form-control-sm password-field" 
                                                                   value="<?= htmlspecialchars($user['password_visible']) ?>" 
                                                                   id="password_<?= $user['id'] ?>" 
                                                                   readonly
                                                                   style="background: #f8f9fc; font-family: monospace;">
                                                            <div class="input-group-append">
                                                                <button class="btn btn-outline-secondary btn-sm toggle-password" 
                                                                        type="button" 
                                                                        data-target="password_<?= $user['id'] ?>">
                                                                    <i class="fas fa-eye"></i>
                                                                </button>
                                                            </div>
                                                        </div>
                                                    <?php else: ?>
                                                        <span class="text-danger">
                                                            <i class="fas fa-exclamation-triangle"></i> Password belum diset
                                                        </span>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?= htmlspecialchars($user['nama_perusahaan'] ?? '-') ?></td>
                                                <td><?= date('d/m/Y H:i', strtotime($user['created_at'])) ?></td>
                                                <td>
                                                    <div class="btn-group-vertical btn-group-sm">
                                                        <button type="button" 
                                                                class="btn btn-info btn-sm mb-1" 
                                                                data-toggle="modal" 
                                                                data-target="#ubahPasswordModal" 
                                                                data-userid="<?= $user['id'] ?>" 
                                                                data-username="<?= htmlspecialchars($user['username']) ?>">
                                                            <i class="fas fa-key"></i> Password
                                                        </button>
                                                        <a href="user_edit.php?id=<?= $user['id'] ?>" class="btn btn-warning btn-sm mb-1">
                                                            <i class="fas fa-edit"></i> Edit
                                                        </a>
                                                        <?php if($user['id'] != $_SESSION['user_id']): ?>
                                                            <a href="?hapus=<?= $user['id'] ?>" 
                                                               class="btn btn-danger btn-sm" 
                                                               onclick="return confirm('Yakin ingin menghapus user <?= htmlspecialchars($user['username']) ?>?')">
                                                                <i class="fas fa-trash"></i> Hapus
                                                            </a>
                                                        <?php else: ?>
                                                            <button class="btn btn-secondary btn-sm" disabled>
                                                                <i class="fas fa-trash"></i> Hapus
                                                            </button>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                            </tr>
                                            <?php endwhile; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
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

<!-- Modal Verifikasi Password -->
<div class="modal fade <?= $show_password_form ? 'show' : '' ?>" id="passwordModal" tabindex="-1" role="dialog" aria-labelledby="passwordModalLabel" aria-hidden="true" style="<?= $show_password_form ? 'display: block; background-color: rgba(0, 0, 0, 0.5);' : '' ?>">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="passwordModalLabel">
                    <i class="fas fa-lock mr-2"></i>Verifikasi Akses
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <p class="text-center mb-4">Masukkan password untuk mengakses halaman Manajemen User</p>
                    <div class="form-group">
                        <label for="access_password">Password</label>
                        <input type="password" class="form-control" id="access_password" name="access_password" required autofocus>
                        <?php if (isset($password_error)): ?>
                            <div class="text-danger mt-2"><?= $password_error ?></div>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="window.location.href='dashboard_admin.php'">
                        <i class="fas fa-times mr-2"></i>Batal
                    </button>
                    <button type="submit" name="verify_password" class="btn btn-primary">
                        <i class="fas fa-sign-in-alt mr-2"></i>Verifikasi
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Ubah Password -->
<div class="modal fade" id="ubahPasswordModal" tabindex="-1" role="dialog" aria-labelledby="ubahPasswordModalLabel" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="ubahPasswordModalLabel">Ubah Password User</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="update_password" value="1">
                    <input type="hidden" name="user_id" id="modal_user_id">
                    <div class="form-group">
                        <label for="modal_username">Username</label>
                        <input type="text" class="form-control" id="modal_username" readonly style="background: #f8f9fc; font-weight: bold;">
                    </div>
                    <div class="form-group">
                        <label for="new_password">Password Baru *</label>
                        <input type="password" name="new_password" class="form-control" id="new_password" required minlength="6" placeholder="Masukkan password baru">
                        <small class="text-muted">Password minimal 6 karakter. Password baru akan ditampilkan dalam teks biasa.</small>
                    </div>
                    <div class="form-group">
                        <label for="confirm_password">Konfirmasi Password *</label>
                        <input type="password" class="form-control" id="confirm_password" placeholder="Ketik ulang password baru">
                        <small id="passwordMatch" class="form-text"></small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">
                        <i class="fas fa-times mr-2"></i>Batal
                    </button>
                    <button type="submit" class="btn btn-primary" id="submitPassword">
                        <i class="fas fa-save mr-2"></i>Simpan Password
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Custom CSS untuk halaman manajemen user -->
<style>
.btn-group-vertical .btn {
    margin-bottom: 5px;
}

.password-field {
    font-size: 12px;
}

.badge {
    font-size: 0.75rem;
}

.card {
    transition: transform 0.3s;
}

.card:hover {
    transform: translateY(-5px);
}

.btn {
    font-weight: 500;
}

.alert {
    border: none;
    border-radius: 0.35rem;
    box-shadow: 0 0.15rem 1.75rem 0 rgba(58, 59, 69, 0.15);
}

.form-control:focus {
    border-color: #bac8f3;
    box-shadow: 0 0 0 0.2rem rgba(78, 115, 223, 0.25);
}

/* Efek blur untuk konten utama */
.container-fluid {
    transition: filter 0.3s ease;
}

/* Modal verifikasi password */
#passwordModal {
    z-index: 9999;
}

/* Responsif untuk layar kecil */
@media (max-width: 768px) {
    .btn-group-vertical .btn {
        font-size: 0.75rem;
        padding: 0.25rem 0.5rem;
    }
    
    .table {
        font-size: 0.8rem;
    }
}
</style>

<!-- JavaScript Libraries -->
<script src="../assets/sb-admin-2/vendor/jquery/jquery.min.js"></script>
<script src="../assets/sb-admin-2/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="../assets/sb-admin-2/vendor/datatables/jquery.dataTables.min.js"></script>
<script src="../assets/sb-admin-2/vendor/datatables/dataTables.bootstrap4.min.js"></script>
<script src="../assets/sb-admin-2/js/sb-admin-2.min.js"></script>

<!-- Page level custom scripts -->
<script>
$(document).ready(function() {
    // Fokus otomatis pada input password saat modal muncul
    <?php if ($show_password_form): ?>
    $('#access_password').focus();
    
    // Mencegah modal ditutup dengan klik di luar
    $('#passwordModal').modal({
        backdrop: 'static',
        keyboard: false
    });
    <?php endif; ?>

    // Inisialisasi DataTable hanya jika tidak menampilkan form password
    <?php if (!$show_password_form): ?>
    $('#dataTable').DataTable({
        language: {
            url: "../assets/sb-admin-2/vendor/datatables/Indonesian.json"
        },
        columnDefs: [
            { orderable: false, targets: [7] } // Non-aktifkan sorting untuk kolom aksi
        ],
        order: [[0, 'asc']]
    });
    <?php endif; ?>

    // Tampilkan dropdown perusahaan ketika role perusahaan dipilih
    $('#roleSelect').change(function() {
        if ($(this).val() === 'perusahaan') {
            $('#perusahaanGroup').show();
            $('#kode_perusahaan').prop('required', true);
        } else {
            $('#perusahaanGroup').hide();
            $('#kode_perusahaan').prop('required', false);
        }
    });

    // Toggle show/hide password
    $(document).on('click', '.toggle-password', function() {
        var target = $(this).data('target');
        var input = $('#' + target);
        var icon = $(this).find('i');
        
        if (input.attr('type') === 'password') {
            input.attr('type', 'text');
            icon.removeClass('fa-eye').addClass('fa-eye-slash');
        } else {
            input.attr('type', 'password');
            icon.removeClass('fa-eye-slash').addClass('fa-eye');
        }
    });

    // Modal ubah password
    $('#ubahPasswordModal').on('show.bs.modal', function (event) {
        var button = $(event.relatedTarget);
        var userId = button.data('userid');
        var username = button.data('username');
        
        var modal = $(this);
        modal.find('#modal_user_id').val(userId);
        modal.find('#modal_username').val(username);
        
        // Reset form
        $('#new_password').val('');
        $('#confirm_password').val('');
        $('#passwordMatch').text('').removeClass('text-danger text-success');
        $('#submitPassword').prop('disabled', true);
    });

    // Validasi konfirmasi password
    $('#confirm_password').on('keyup', function() {
        var password = $('#new_password').val();
        var confirmPassword = $(this).val();
        var matchText = $('#passwordMatch');
        
        if (confirmPassword === '') {
            matchText.text('').removeClass('text-danger text-success');
            $('#submitPassword').prop('disabled', true);
        } else if (password === confirmPassword) {
            matchText.text('✓ Password cocok').removeClass('text-danger').addClass('text-success');
            $('#submitPassword').prop('disabled', false);
        } else {
            matchText.text('✗ Password tidak cocok').removeClass('text-success').addClass('text-danger');
            $('#submitPassword').prop('disabled', true);
        }
    });

    // Validasi form tambah user
    $('form').on('submit', function() {
        var role = $('#roleSelect').val();
        var perusahaan = $('#kode_perusahaan').val();
        
        if (role === 'perusahaan' && !perusahaan) {
            alert('Pilih perusahaan untuk role Perusahaan');
            return false;
        }
        return true;
    });
});
</script>
</body>
</html>
