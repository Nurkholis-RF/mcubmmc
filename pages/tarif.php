<?php
// =============================================================================
// TARIF MCU - ADMIN
// =============================================================================
// Set judul halaman untuk header.php
$page_title = "Tarif Pemeriksaan MCU";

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

// 3. VARIABEL & KONFIGURASI
// =============================================================================

// Daftar kategori yang tersedia (digunakan untuk saran/autocomplete)
$kategori_list = [
    'Laboratorium',
    'Radiologi',
    'Treadmil',
    'EKG',
    'Audiometri',
    'Spirometri',
    'Pemeriksaan Fisik',
    'Napfa',
    'Screening srq 20',
    'Screening srq 29',
    'Screening Stress Kerja',
    'Kardiovaskular',
    'Pemeriksaan Gigi',
    'Registrasi'
];

// 4. LOGIKA FORM (TAMBAH/EDIT/HAPUS)
// =============================================================================

// Proses hapus tindakan
if (isset($_GET['hapus_tindakan'])) {
    $id = (int)$_GET['hapus_tindakan'];
    $del = $koneksi->prepare("DELETE FROM tindakan WHERE id = ?");
    $del->bind_param("i", $id);
    if ($del->execute()) { 
        $_SESSION['notif'] = "✅ Tindakan berhasil dihapus."; 
    } else {
        $_SESSION['notif'] = "❌ Gagal menghapus tindakan.";
    }
    header("Location: tarif.php"); 
    exit;
}

// Proses hapus paket
if (isset($_GET['hapus_paket'])) {
    $id = (int)$_GET['hapus_paket'];
    $koneksi->query("DELETE FROM paket_detail WHERE paket_id = $id");
    $del = $koneksi->prepare("DELETE FROM paket WHERE id = ?");
    $del->bind_param("i", $id);
    if ($del->execute()) { 
        $_SESSION['notif'] = "✅ Paket berhasil dihapus."; 
    } else {
        $_SESSION['notif'] = "❌ Gagal menghapus paket.";
    }
    header("Location: tarif.php"); 
    exit;
}

// Ambil data tindakan untuk edit
$edit_tindakan = null; 
if (isset($_GET['edit_tindakan'])) { 
    $id = (int)$_GET['edit_tindakan']; 
    $res = $koneksi->query("SELECT * FROM tindakan WHERE id = $id LIMIT 1"); 
    if ($res && $res->num_rows > 0) { 
        $edit_tindakan = $res->fetch_assoc(); 
    } 
}

// Ambil data paket untuk edit
$edit_paket = null; 
if (isset($_GET['edit_paket'])) { 
    $id = (int)$_GET['edit_paket']; 
    $res = $koneksi->query("SELECT * FROM paket WHERE id = $id LIMIT 1"); 
    if ($res && $res->num_rows > 0) { 
        $edit_paket = $res->fetch_assoc(); 
        $edit_paket['tindakan'] = []; 
        $q = $koneksi->query("SELECT tindakan_id FROM paket_detail WHERE paket_id = $id"); 
        while ($row = $q->fetch_assoc()) { 
            $edit_paket['tindakan'][] = $row['tindakan_id']; 
        } 
    } 
}

// Proses update tindakan
if (isset($_POST['update_tindakan'])) { 
    $id = (int)$_POST['id']; 
    $nama = trim($_POST['nama_tindakan']); 
    $kategori = trim($_POST['kategori']); 
    $harga = (int)$_POST['harga']; 
    $up = $koneksi->prepare("UPDATE tindakan SET nama_tindakan = ?, kategori = ?, harga = ? WHERE id = ?"); 
    $up->bind_param("ssii", $nama, $kategori, $harga, $id); 
    if ($up->execute()) { 
        $_SESSION['notif'] = "✅ Tindakan berhasil diperbarui."; 
    } else {
        $_SESSION['notif'] = "❌ Gagal memperbarui tindakan.";
    }
    header("Location: tarif.php"); 
    exit; 
}

// Proses update paket
if (isset($_POST['update_paket'])) { 
    $id = (int)$_POST['id']; 
    $nama_paket = trim($_POST['nama_paket']); 
    $diskon = (int)$_POST['diskon']; 
    $tindakan_terpilih = $_POST['tindakan'] ?? []; 
    $harga_asli = 0; 
    if (!empty($tindakan_terpilih)) { 
        $ids = implode(",", array_map('intval', $tindakan_terpilih)); 
        $result = $koneksi->query("SELECT SUM(harga) as total FROM tindakan WHERE id IN ($ids)"); 
        if ($result && $result->num_rows > 0) { 
            $row = $result->fetch_assoc(); 
            $harga_asli = $row['total']; 
        } 
    } 
    $harga_final = $harga_asli - ($harga_asli * $diskon / 100); 
    $up = $koneksi->prepare("UPDATE paket SET nama_paket = ?, harga = ? WHERE id = ?"); 
    $up->bind_param("sii", $nama_paket, $harga_final, $id); 
    if ($up->execute()) { 
        $koneksi->query("DELETE FROM paket_detail WHERE paket_id = $id"); 
        foreach ($tindakan_terpilih as $tid) { 
            $ins = $koneksi->prepare("INSERT INTO paket_detail (paket_id, tindakan_id) VALUES (?, ?)"); 
            $ins->bind_param("ii", $id, $tid); 
            $ins->execute(); 
        } 
        $_SESSION['notif'] = "✅ Paket berhasil diperbarui."; 
    } else { 
        $_SESSION['notif'] = "❌ Gagal memperbarui paket."; 
    } 
    header("Location: tarif.php"); 
    exit; 
}

// Proses simpan tindakan
if (isset($_POST['simpan_tindakan'])) { 
    $nama = trim($_POST['nama_tindakan']); 
    $kategori = trim($_POST['kategori']); 
    $harga = (int) $_POST['harga']; 
    $cek = $koneksi->prepare("SELECT COUNT(*) FROM tindakan WHERE nama_tindakan = ?"); 
    $cek->bind_param("s", $nama); 
    $cek->execute(); 
    $cek->bind_result($jumlah); 
    $cek->fetch(); 
    $cek->close(); 
    if ($jumlah > 0) { 
        $_SESSION['notif'] = "⚠️ Tindakan '$nama' sudah ada."; 
    } else { 
        $stmt = $koneksi->prepare("INSERT INTO tindakan (nama_tindakan, kategori, harga) VALUES (?, ?, ?)"); 
        $stmt->bind_param("ssi", $nama, $kategori, $harga); 
        if ($stmt->execute()) { 
            $_SESSION['notif'] = "✅ Tindakan berhasil ditambahkan."; 
        } else { 
            $_SESSION['notif'] = "❌ Gagal menyimpan tindakan."; 
        } 
    } 
    header("Location: tarif.php"); 
    exit; 
}

// Proses simpan paket
if (isset($_POST['simpan_paket'])) { 
    $nama_paket = trim($_POST['nama_paket']); 
    $diskon = (int) $_POST['diskon']; 
    $tindakan_terpilih = $_POST['tindakan'] ?? []; 
    $harga_asli = 0; 
    if (!empty($tindakan_terpilih)) { 
        $ids = implode(",", array_map('intval', $tindakan_terpilih)); 
        $result = $koneksi->query("SELECT SUM(harga) as total FROM tindakan WHERE id IN ($ids)"); 
        if ($result && $result->num_rows > 0) { 
            $row = $result->fetch_assoc(); 
            $harga_asli = $row['total']; 
        } 
    } 
    $harga_final = $harga_asli - ($harga_asli * $diskon / 100); 
    $cek = $koneksi->prepare("SELECT COUNT(*) FROM paket WHERE nama_paket = ?"); 
    $cek->bind_param("s", $nama_paket); 
    $cek->execute(); 
    $cek->bind_result($jumlah); 
    $cek->fetch(); 
    $cek->close(); 
    if ($jumlah > 0) { 
        $_SESSION['notif'] = "⚠️ Paket '$nama_paket' sudah ada."; 
    } else { 
        $stmt = $koneksi->prepare("INSERT INTO paket (nama_paket, harga) VALUES (?, ?)"); 
        $stmt->bind_param("si", $nama_paket, $harga_final); 
        if ($stmt->execute()) { 
            $paket_id = $stmt->insert_id; 
            foreach ($tindakan_terpilih as $tid) { 
                $ins = $koneksi->prepare("INSERT INTO paket_detail (paket_id, tindakan_id) VALUES (?, ?)"); 
                $ins->bind_param("ii", $paket_id, $tid); 
                $ins->execute(); 
            } 
            $_SESSION['notif'] = "✅ Paket berhasil disimpan."; 
        } else { 
            $_SESSION['notif'] = "❌ Gagal menyimpan paket."; 
        } 
    } 
    header("Location: tarif.php"); 
    exit; 
}

// 5. MENGAMBIL DATA DARI DATABASE
// =============================================================================

// Ambil daftar tindakan
$tindakan_list = []; 
$q = $koneksi->query("SELECT * FROM tindakan ORDER BY kategori, nama_tindakan ASC"); 
while ($t = $q->fetch_assoc()) {
    $tindakan_list[] = $t;
}

// Ambil daftar paket dengan detailnya
$paket = []; 
$q = $koneksi->query("SELECT * FROM paket"); 
while ($row = $q->fetch_assoc()) { 
    $paket_id = $row['id']; 
    $detail = []; 
    $qd = $koneksi->query("SELECT t.id, t.nama_tindakan, t.kategori, t.harga FROM paket_detail pd JOIN tindakan t ON pd.tindakan_id = t.id WHERE pd.paket_id = $paket_id"); 
    while ($d = $qd->fetch_assoc()) {
        $detail[] = $d; 
    } 
    $harga_asli = array_sum(array_column($detail, 'harga')); 
    $diskon = 0; 
    if ($harga_asli > 0) { 
        $diskon = round(($harga_asli - $row['harga']) / $harga_asli * 100); 
    } 
    $paket[] = [
        'id' => $row['id'], 
        'nama' => $row['nama_paket'], 
        'harga_asli' => $harga_asli, 
        'harga_final' => $row['harga'], 
        'diskon' => $diskon, 
        'isi' => $detail
    ]; 
}

// 6. INCLUDE KOMPONEN LAYOUT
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
                <h1 class="h3 mb-0 text-gray-800">Tarif Pemeriksaan MCU</h1>
                <div class="text-muted small"><?php echo date('l, d F Y'); ?></div>
            </div>

            <!-- Notifikasi -->
            <?php if (isset($_SESSION['notif'])): ?>
                <div class="row">
                    <div class="col-12">
                        <div class="alert alert-info alert-dismissible fade show">
                            <?= $_SESSION['notif']; unset($_SESSION['notif']); ?>
                            <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Form Edit Tindakan -->
            <?php if ($edit_tindakan): ?>
            <div class="row">
                <div class="col-12">
                    <div class="card shadow mb-4 border-left-warning">
                        <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
                            <h6 class="m-0 font-weight-bold text-warning">
                                <i class="fas fa-edit mr-2"></i>Edit Tindakan
                            </h6>
                        </div>
                        <div class="card-body">
                            <form method="post">
                                <input type="hidden" name="id" value="<?= $edit_tindakan['id'] ?>">
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label for="nama_tindakan_edit">Nama Tindakan</label>
                                            <input type="text" name="nama_tindakan" id="nama_tindakan_edit" class="form-control" value="<?= htmlspecialchars($edit_tindakan['nama_tindakan']) ?>" required>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label for="kategori_edit">Kategori</label>
                                            <input type="text" name="kategori" id="kategori_edit" class="form-control" value="<?= htmlspecialchars($edit_tindakan['kategori']) ?>" list="kategoriListEdit" required>
                                            <datalist id="kategoriListEdit">
                                                <?php foreach ($kategori_list as $kategori): ?>
                                                    <option value="<?= $kategori ?>">
                                                <?php endforeach; ?>
                                            </datalist>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label for="harga_edit">Harga</label>
                                            <div class="input-group">
                                                <div class="input-group-prepend">
                                                    <span class="input-group-text">Rp</span>
                                                </div>
                                                <input type="number" name="harga" id="harga_edit" class="form-control" value="<?= $edit_tindakan['harga'] ?>" required>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="d-flex justify-content-between">
                                    <button type="submit" name="update_tindakan" class="btn btn-warning">
                                        <i class="fas fa-save mr-2"></i>Simpan Perubahan
                                    </button>
                                    <a href="tarif.php" class="btn btn-secondary">
                                        <i class="fas fa-times mr-2"></i>Batal
                                    </a>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- Form Edit Paket -->
            <?php if ($edit_paket): ?>
            <div class="row">
                <div class="col-12">
                    <div class="card shadow mb-4 border-left-info">
                        <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
                            <h6 class="m-0 font-weight-bold text-info">
                                <i class="fas fa-edit mr-2"></i>Edit Paket MCU
                            </h6>
                        </div>
                        <div class="card-body">
                            <form method="post" id="formEditPaket">
                                <input type="hidden" name="id" value="<?= $edit_paket['id'] ?>">
                                <div class="row">
                                    <div class="col-md-12">
                                        <div class="form-group">
                                            <label for="nama_paket_edit">Nama Paket</label>
                                            <input type="text" name="nama_paket" id="nama_paket_edit" class="form-control" value="<?= htmlspecialchars($edit_paket['nama_paket']) ?>" required>
                                        </div>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label for="hargaAsliEdit">Harga Asli</label>
                                            <div class="input-group">
                                                <div class="input-group-prepend">
                                                    <span class="input-group-text">Rp</span>
                                                </div>
                                                <input type="text" id="hargaAsliEdit" class="form-control" readonly>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label for="diskonEdit">Diskon (%)</label>
                                            <input type="number" name="diskon" id="diskonEdit" class="form-control" placeholder="0-100" min="0" max="100" value="<?= $edit_paket['diskon'] ?>">
                                        </div>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-12">
                                        <div class="form-group">
                                            <label for="hargaFinalEdit">Harga Final</label>
                                            <div class="input-group">
                                                <div class="input-group-prepend">
                                                    <span class="input-group-text">Rp</span>
                                                </div>
                                                <input type="number" id="hargaFinalEdit" class="form-control" readonly>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-12">
                                        <div class="form-group">
                                            <label class="font-weight-bold">Pilih Tindakan:</label>
                                            <div class="tindakan-container" style="max-height: 300px; overflow-y: auto; border: 1px solid #ddd; padding: 10px;">
                                                <?php $current_kategori = ''; foreach ($tindakan_list as $t): 
                                                    if ($t['kategori'] != $current_kategori) { 
                                                        echo '<div class="kategori-title" style="color: #4e73df; font-weight: bold; margin-top: 10px;">'.$t['kategori'].'</div>'; 
                                                        $current_kategori = $t['kategori']; 
                                                    } 
                                                    $checked = in_array($t['id'], $edit_paket['tindakan']) ? 'checked' : ''; 
                                                ?>
                                                    <div class="form-check">
                                                        <input class="form-check-input tindakan-checkbox-edit" type="checkbox" name="tindakan[]" value="<?= $t['id'] ?>" id="t<?= $t['id'] ?>edit" data-harga="<?= $t['harga'] ?>" <?= $checked ?>>
                                                        <label class="form-check-label" for="t<?= $t['id'] ?>edit"><?= htmlspecialchars($t['nama_tindakan']) ?> (Rp <?= number_format($t['harga'], 0, ',', '.') ?>)</label>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="d-flex justify-content-between">
                                    <button type="submit" name="update_paket" class="btn btn-info">
                                        <i class="fas fa-save mr-2"></i>Simpan Perubahan
                                    </button>
                                    <a href="tarif.php" class="btn btn-secondary">
                                        <i class="fas fa-times mr-2"></i>Batal
                                    </a>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- Tab Navigation -->
            <div class="row">
                <div class="col-12">
                    <ul class="nav nav-tabs" id="tarifTabs" role="tablist">
                        <li class="nav-item">
                            <a class="nav-link active" id="tindakan-tab" data-toggle="tab" href="#tindakan" role="tab" aria-controls="tindakan" aria-selected="true">
                                <i class="fas fa-list-alt mr-2"></i>Kelola Tindakan
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" id="paket-tab" data-toggle="tab" href="#paket" role="tab" aria-controls="paket" aria-selected="false">
                                <i class="fas fa-boxes mr-2"></i>Kelola Paket MCU
                            </a>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Tab Content -->
            <div class="tab-content" id="tarifTabContent">
                <!-- Tab Tindakan -->
                <div class="tab-pane fade show active" id="tindakan" role="tabpanel" aria-labelledby="tindakan-tab">
                    <div class="row mt-3">
                        <div class="col-12">
                            <div class="card shadow mb-4">
                                <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
                                    <h6 class="m-0 font-weight-bold text-success">
                                        <i class="fas fa-plus-circle mr-2"></i>Tambah Tindakan Baru
                                    </h6>
                                </div>
                                <div class="card-body">
                                    <form method="post">
                                        <div class="row">
                                            <div class="col-md-12">
                                                <div class="form-group">
                                                    <label for="nama_tindakan">Nama Tindakan</label>
                                                    <input type="text" name="nama_tindakan" id="nama_tindakan" class="form-control" placeholder="Contoh: Darah Lengkap" required>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label for="kategori">Kategori</label>
                                                    <input type="text" name="kategori" id="kategori" class="form-control" placeholder="Contoh: Laboratorium" list="kategoriListTambah" required>
                                                    <datalist id="kategoriListTambah">
                                                        <?php foreach ($kategori_list as $kategori): ?>
                                                            <option value="<?= $kategori ?>">
                                                        <?php endforeach; ?>
                                                    </datalist>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label for="harga">Harga</label>
                                                    <div class="input-group">
                                                        <div class="input-group-prepend">
                                                            <span class="input-group-text">Rp</span>
                                                        </div>
                                                        <input type="number" name="harga" id="harga" class="form-control" placeholder="Contoh: 50000" required>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <button type="submit" name="simpan_tindakan" class="btn btn-success">
                                            <i class="fas fa-save mr-2"></i>Simpan Tindakan
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-12">
                            <div class="card shadow mb-4">
                                <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
                                    <h6 class="m-0 font-weight-bold text-warning">
                                        <i class="fas fa-list mr-2"></i>Daftar Tindakan
                                    </h6>
                                </div>
                                <div class="card-body">
                                    <div class="table-responsive">
                                        <table class="table table-bordered table-hover" id="dataTableTindakan" width="100%" cellspacing="0">
                                            <thead class="thead-light">
                                                <tr>
                                                    <th width="5%">No</th>
                                                    <th>Kategori</th>
                                                    <th>Nama Tindakan</th>
                                                    <th width="15%">Harga</th>
                                                    <th width="15%">Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php 
                                                $no = 1; 
                                                foreach ($tindakan_list as $t): 
                                                ?>
                                                    <tr>
                                                        <td class="text-center"><?= $no++ ?></td>
                                                        <td><?= htmlspecialchars($t['kategori']) ?></td>
                                                        <td><?= htmlspecialchars($t['nama_tindakan']) ?></td>
                                                        <td class="text-right">Rp <?= number_format($t['harga'], 0, ',', '.') ?></td>
                                                        <td class="text-center">
                                                            <a href="?edit_tindakan=<?= $t['id'] ?>" class="btn btn-sm btn-warning" title="Edit">
                                                                <i class="fas fa-edit"></i>
                                                            </a>
                                                            <a href="?hapus_tindakan=<?= $t['id'] ?>" class="btn btn-sm btn-danger" title="Hapus" onclick="return confirm('Yakin ingin menghapus tindakan ini?');">
                                                                <i class="fas fa-trash-alt"></i>
                                                            </a>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Tab Paket -->
                <div class="tab-pane fade" id="paket" role="tabpanel" aria-labelledby="paket-tab">
                    <div class="row mt-3">
                        <div class="col-12">
                            <div class="card shadow mb-4">
                                <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
                                    <h6 class="m-0 font-weight-bold text-info">
                                        <i class="fas fa-plus-circle mr-2"></i>Tambah Paket MCU Baru
                                    </h6>
                                </div>
                                <div class="card-body">
                                    <form method="post" id="formPaket">
                                        <div class="row">
                                            <div class="col-md-12">
                                                <div class="form-group">
                                                    <label for="nama_paket">Nama Paket</label>
                                                    <input type="text" name="nama_paket" id="nama_paket" class="form-control" placeholder="Contoh: Paket MCU Executive" required>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label for="hargaAsli">Harga Asli</label>
                                                    <div class="input-group">
                                                        <div class="input-group-prepend">
                                                            <span class="input-group-text">Rp</span>
                                                        </div>
                                                        <input type="text" id="hargaAsli" class="form-control" readonly>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label for="diskon">Diskon (%)</label>
                                                    <input type="number" name="diskon" id="diskon" class="form-control" placeholder="0-100" min="0" max="100" value="0">
                                                </div>
                                            </div>
                                        </div>
                                        <div class="row">
                                            <div class="col-md-12">
                                                <div class="form-group">
                                                    <label for="hargaFinal">Harga Final</label>
                                                    <div class="input-group">
                                                        <div class="input-group-prepend">
                                                            <span class="input-group-text">Rp</span>
                                                        </div>
                                                        <input type="number" id="hargaFinal" class="form-control" readonly>
                                                        <input type="hidden" name="harga_final" id="hargaFinalHidden">
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="row">
                                            <div class="col-md-12">
                                                <div class="form-group">
                                                    <label class="font-weight-bold">Pilih Tindakan:</label>
                                                    <div class="tindakan-container" style="max-height: 300px; overflow-y: auto; border: 1px solid #ddd; padding: 10px;">
                                                        <?php $current_kategori = ''; foreach ($tindakan_list as $t): 
                                                            if ($t['kategori'] != $current_kategori) { 
                                                                echo '<div class="kategori-title" style="color: #4e73df; font-weight: bold; margin-top: 10px;">'.$t['kategori'].'</div>'; 
                                                                $current_kategori = $t['kategori']; 
                                                            } 
                                                        ?>
                                                            <div class="form-check">
                                                                <input class="form-check-input tindakan-checkbox" type="checkbox" name="tindakan[]" value="<?= $t['id'] ?>" id="t<?= $t['id'] ?>" data-harga="<?= $t['harga'] ?>">
                                                                <label class="form-check-label" for="t<?= $t['id'] ?>"><?= htmlspecialchars($t['nama_tindakan']) ?> (Rp <?= number_format($t['harga'], 0, ',', '.') ?>)</label>
                                                            </div>
                                                        <?php endforeach; ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <button type="submit" name="simpan_paket" class="btn btn-info">
                                            <i class="fas fa-box mr-2"></i>Simpan Paket
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-12">
                            <div class="card shadow mb-4">
                                <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
                                    <h6 class="m-0 font-weight-bold text-primary">
                                        <i class="fas fa-box-open mr-2"></i>Daftar Paket MCU
                                    </h6>
                                </div>
                                <div class="card-body">
                                    <div class="table-responsive">
                                        <table class="table table-bordered" id="dataTablePaket" width="100%" cellspacing="0">
                                            <thead class="thead-light">
                                                <tr>
                                                    <th>Nama Paket</th>
                                                    <th width="15%">Harga Asli</th>
                                                    <th width="10%">Diskon</th>
                                                    <th width="15%">Harga Final</th>
                                                    <th width="25%">Tindakan</th>
                                                    <th width="10%">Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($paket as $p): ?>
                                                    <tr>
                                                        <td><?= htmlspecialchars($p['nama']) ?></td>
                                                        <td class="text-right">Rp <?= number_format($p['harga_asli'], 0, ',', '.') ?></td>
                                                        <td class="text-center"><?= $p['diskon'] ?>%</td>
                                                        <td class="text-right">Rp <?= number_format($p['harga_final'], 0, ',', '.') ?></td>
                                                        <td>
                                                            <?php 
                                                            $grouped = []; 
                                                            foreach ($p['isi'] as $item) { 
                                                                $grouped[$item['kategori']][] = $item['nama_tindakan']; 
                                                            } 
                                                            foreach ($grouped as $kategori => $items): 
                                                            ?>
                                                                <strong class="text-info"><?= $kategori ?>:</strong> <?= implode(', ', $items) ?><br>
                                                            <?php endforeach; ?>
                                                        </td>
                                                        <td class="text-center">
                                                            <a href="?edit_paket=<?= $p['id'] ?>" class="btn btn-sm btn-warning" title="Edit">
                                                                <i class="fas fa-edit"></i>
                                                            </a>
                                                            <a href="?hapus_paket=<?= $p['id'] ?>" class="btn btn-sm btn-danger" title="Hapus" onclick="return confirm('Yakin ingin menghapus paket ini?');">
                                                                <i class="fas fa-trash-alt"></i>
                                                            </a>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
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

<!-- Custom CSS untuk halaman tarif -->
<style>
.tindakan-container {
    max-height: 300px;
    overflow-y: auto;
    border: 1px solid #ddd;
    padding: 10px;
}

.kategori-title {
    color: #4e73df;
    font-weight: bold;
    margin-top: 10px;
}

.card {
    transition: transform 0.3s;
}

.card:hover {
    transform: translateY(-5px);
}

.nav-tabs .nav-link {
    border: 1px solid transparent;
    border-top-left-radius: .35rem;
    border-top-right-radius: .35rem;
    color: #858796;
    font-weight: 600;
}

.nav-tabs .nav-link.active {
    color: #4e73df;
    background-color: #fff;
    border-color: #ddd #ddd #fff;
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
    .tindakan-container {
        max-height: 200px;
    }
}
</style>

<!-- Page level custom scripts -->
<script>
$(document).ready(function() {
    // Inisialisasi DataTable
    $('#dataTableTindakan').DataTable({ 
        "ordering": true, 
        "info": false, 
        "lengthChange": false, 
        "language": { 
            "search": "Cari:", 
            "paginate": { 
                "previous": "&laquo;", 
                "next": "&raquo;" 
            } 
        } 
    });
    
    $('#dataTablePaket').DataTable({ 
        "ordering": true, 
        "info": false, 
        "lengthChange": false 
    });

    // Fungsi untuk menghitung total harga paket baru
    function hitungTotalTambah() {
        var total = 0;
        $('#formPaket .tindakan-checkbox:checked').each(function() {
            total += parseInt($(this).data('harga')) || 0;
        });
        var diskon = parseInt($('#diskon').val()) || 0;
        var hargaFinal = total - (total * diskon / 100);
        $('#hargaAsli').val(total.toLocaleString('id-ID'));
        $('#hargaFinal').val(hargaFinal.toLocaleString('id-ID'));
        $('#hargaFinalHidden').val(Math.round(hargaFinal));
    }

    // Fungsi untuk menghitung total harga paket edit
    function hitungTotalEdit() {
        var total = 0;
        $('#formEditPaket .tindakan-checkbox-edit:checked').each(function() {
            total += parseInt($(this).data('harga')) || 0;
        });
        var diskon = parseInt($('#diskonEdit').val()) || 0;
        var hargaFinal = total - (total * diskon / 100);
        $('#hargaAsliEdit').val(total.toLocaleString('id-ID'));
        $('#hargaFinalEdit').val(hargaFinal.toLocaleString('id-ID'));
    }

    // Event listener untuk checkbox dan input diskon
    $('#formPaket').on('change', '.tindakan-checkbox', function() { 
        hitungTotalTambah(); 
    });
    
    $('#diskon').on('input', function() { 
        hitungTotalTambah(); 
    });
    
    $('#formEditPaket').on('change', '.tindakan-checkbox-edit', function() { 
        hitungTotalEdit(); 
    });
    
    $('#diskonEdit').on('input', function() { 
        hitungTotalEdit(); 
    });

    // Inisialisasi total harga untuk edit paket
    <?php if ($edit_paket): ?> 
        hitungTotalEdit(); 
    <?php endif; ?>

    // Menyesuaikan DataTable saat tab berubah
    $('a[data-toggle="tab"]').on('shown.bs.tab', function (e) {
        var target = $(e.target).attr("href");
        if (target === '#tindakan') { 
            $('#dataTableTindakan').columns.adjust().responsive.recalc(); 
        } 
        else if (target === '#paket') { 
            $('#dataTablePaket').columns.adjust().responsive.recalc(); 
        }
    });
});
</script>
