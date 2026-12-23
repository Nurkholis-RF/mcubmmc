<?php
// =============================================================================
// 1. INISIALISASI & KEAMANAN
// =============================================================================

// Konfigurasi keamanan session
ini_set('session.use_only_cookies', 1);
ini_set('session.cookie_httponly', 1);
if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
    ini_set('session.cookie_secure', 1);
}

session_start();

// Cek session timeout (1 jam)
 $inactive = 3600; 
if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > $inactive)) {
    session_unset();
    session_destroy();
    header("Location: ../login.php?timeout=1");
    exit();
}
 $_SESSION['last_activity'] = time();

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

 $username = $_SESSION['user'] ?? 'Administrator';
 $title = "Edit User";

// =============================================================================
// 2. KONEKSI DATABASE
// =============================================================================

require_once '../conf/koneksi.php';

// =============================================================================
// 3. AMBIL DATA USER YANG AKAN DIEDIT
// =============================================================================

 $user_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
 $user_data = null;

if ($user_id > 0) {
    $stmt = $koneksi->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $user_data = $result->fetch_assoc();
    $stmt->close();
    
    if (!$user_data) {
        $_SESSION['error'] = "User tidak ditemukan";
        header("Location: management_user.php");
        exit;
    }
} else {
    $_SESSION['error'] = "ID User tidak valid";
    header("Location: management_user.php");
    exit;
}

// =============================================================================
// 4. AMBIL DATA PERUSAHAAN UNTUK DROPDOWN
// =============================================================================

 $perusahaan_query = $koneksi->query("SELECT kode_perusahaan, nama_perusahaan FROM perusahaan ORDER BY nama_perusahaan");
 $perusahaan_options = '';
while ($perusahaan = $perusahaan_query->fetch_assoc()) {
    $selected = ($user_data['kode_perusahaan'] === $perusahaan['kode_perusahaan']) ? 'selected' : '';
    $perusahaan_options .= '<option value="'.htmlspecialchars($perusahaan['kode_perusahaan']).'" '.$selected.'>'.htmlspecialchars($perusahaan['nama_perusahaan']).'</option>';
}

// =============================================================================
// 5. LOGIKA FORM (UPDATE)
// =============================================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_user'])) {
    $username = trim($koneksi->real_escape_string($_POST['username']));
    $role = $koneksi->real_escape_string($_POST['role']);
    $kode_perusahaan = ($_POST['role'] === 'perusahaan' && !empty($_POST['kode_perusahaan'])) 
        ? $koneksi->real_escape_string($_POST['kode_perusahaan']) 
        : null;
    $nik = !empty($_POST['nik']) ? $koneksi->real_escape_string($_POST['nik']) : null;
    $password = !empty($_POST['password']) ? password_hash($_POST['password'], PASSWORD_DEFAULT) : null;

    // Validasi input
    $errors = [];
    
    if (strlen($username) < 3) {
        $errors[] = "Username minimal 3 karakter";
    }
    
    if (!empty($_POST['password']) && strlen($_POST['password']) < 6) {
        $errors[] = "Password minimal 6 karakter";
    }
    
    if ($role === 'perusahaan' && empty($_POST['kode_perusahaan'])) {
        $errors[] = "Perusahaan wajib dipilih untuk role Perusahaan";
    }

    if (empty($errors)) {
        if ($password) {
            $stmt = $koneksi->prepare("UPDATE users SET username = ?, nik = ?, role = ?, kode_perusahaan = ?, password = ?, password_visible = ? WHERE id = ?");
            $stmt->bind_param("ssssssi", $username, $nik, $role, $kode_perusahaan, $password, $_POST['password'], $user_id);
        } else {
            $stmt = $koneksi->prepare("UPDATE users SET username = ?, nik = ?, role = ?, kode_perusahaan = ? WHERE id = ?");
            $stmt->bind_param("ssssi", $username, $nik, $role, $kode_perusahaan, $user_id);
        }
        
        if ($stmt->execute()) {
            $_SESSION['success'] = "User berhasil diperbarui";
            header("Location: management_user.php");
            exit;
        } else {
            $notif = "Gagal memperbarui user: " . $stmt->error;
        }
        $stmt->close();
    } else {
        $notif = implode("<br>", $errors);
    }
}

// =============================================================================
// 6. INCLUDE KOMPONEN LAYOUT
// =============================================================================

include 'header.php';
include 'sidebar.php';
include 'navbar.php';
?>

<!-- Begin Page Content -->
<div class="container-fluid">

    <!-- Page Heading -->
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">Edit User</h1>
        <a href="management_user.php" class="btn btn-secondary">
            <i class="fas fa-arrow-left mr-2"></i>Kembali
        </a>
    </div>

    <!-- Notifikasi -->
    <?php 
    if (isset($_SESSION['error'])) {
        echo '<div class="row"><div class="col-12"><div class="alert alert-danger alert-dismissible fade show">';
        echo '<strong>❌ Gagal!</strong> ' . htmlspecialchars($_SESSION['error']);
        echo '<button type="button" class="close" data-dismiss="alert" aria-label="Close">';
        echo '<span aria-hidden="true">&times;</span>';
        echo '</button></div></div></div>';
        unset($_SESSION['error']);
    }
    
    if (!empty($notif)) {
        echo '<div class="row"><div class="col-12"><div class="alert alert-danger alert-dismissible fade show">';
        echo '<strong>❌ Gagal!</strong> ' . $notif;
        echo '<button type="button" class="close" data-dismiss="alert" aria-label="Close">';
        echo '<span aria-hidden="true">&times;</span>';
        echo '</button></div></div></div>';
    }
    ?>

    <!-- Form Edit User -->
    <div class="row">
        <div class="col-12">
            <div class="card shadow mb-4">
                <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
                    <h6 class="m-0 font-weight-bold text-primary">
                        <i class="fas fa-user-edit mr-2"></i>Edit Data User
                    </h6>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="update_user" value="1">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="username">Username *</label>
                                    <input type="text" name="username" id="username" class="form-control" 
                                           value="<?= htmlspecialchars($user_data['username']) ?>" required minlength="3">
                                </div>
                                <div class="form-group">
                                    <label for="nik">NIK (opsional)</label>
                                    <input type="text" name="nik" id="nik" class="form-control" 
                                           value="<?= htmlspecialchars($user_data['nik'] ?? '') ?>" maxlength="20">
                                </div>
                                <div class="form-group">
                                    <label for="password">Password (biarkan kosong jika tidak ingin mengubah)</label>
                                    <input type="password" name="password" id="password" class="form-control" minlength="6">
                                    <small class="text-muted">Password minimal 6 karakter</small>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="roleSelect">Role *</label>
                                    <select name="role" id="roleSelect" class="form-control" required>
                                        <option value="admin" <?= $user_data['role'] === 'admin' ? 'selected' : '' ?>>Admin</option>
                                        <option value="user" <?= $user_data['role'] === 'user' ? 'selected' : '' ?>>User (Pasien)</option>
                                        <option value="dokter" <?= $user_data['role'] === 'dokter' ? 'selected' : '' ?>>Dokter</option>
                                        <option value="laborat" <?= $user_data['role'] === 'laborat' ? 'selected' : '' ?>>Laborat</option>
                                        <option value="radiologi" <?= $user_data['role'] === 'radiologi' ? 'selected' : '' ?>>Radiologi</option>
                                        <option value="perusahaan" <?= $user_data['role'] === 'perusahaan' ? 'selected' : '' ?>>Perusahaan</option>
                                    </select>
                                </div>
                                <div class="form-group" id="perusahaanGroup" style="<?= $user_data['role'] === 'perusahaan' ? '' : 'display: none;' ?>">
                                    <label for="kode_perusahaan">Perusahaan *</label>
                                    <select name="kode_perusahaan" id="kode_perusahaan" class="form-control">
                                        <option value="">Pilih Perusahaan</option>
                                        <?= $perusahaan_options ?>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="d-flex justify-content-between">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save mr-2"></i>Simpan Perubahan
                            </button>
                            <a href="management_user.php" class="btn btn-secondary">
                                <i class="fas fa-times mr-2"></i>Batal
                            </a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

</div>
<!-- /.container-fluid -->

<?php
// =============================================================================
// 7. INCLUDE FOOTER
// =============================================================================

include 'footer.php';
?>

<!-- Custom CSS untuk halaman edit user -->
<style>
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

/* Responsif untuk layar kecil */
@media (max-width: 768px) {
    .d-flex.justify-content-between {
        flex-direction: column;
    }
    
    .d-flex.justify-content-between .btn {
        margin-bottom: 10px;
    }
}
</style>

<!-- Page level custom scripts -->
<script>
 $(document).ready(function() {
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
});
</script>
