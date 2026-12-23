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

include 'header_dokter.php';
include 'sidebar_dokter.php';
include 'navbar_dokter.php';
include '../conf/koneksi.php';

// Handle delete action
if (isset($_GET['delete_id'])) {
    $delete_id = $_GET['delete_id'];
    
    try {
        // Get the image filename first
        $stmt = $koneksi->prepare("SELECT foto_alat FROM spirometri WHERE id = ?");
        $stmt->bind_param('i', $delete_id);
        $stmt->execute();
        $stmt->bind_result($foto_alat);
        $stmt->fetch();
        $stmt->close();
        
        // Delete the record
        $stmt = $koneksi->prepare("DELETE FROM spirometri WHERE id = ?");
        $stmt->bind_param('i', $delete_id);
        
        if ($stmt->execute()) {
            // Delete the associated image file if exists
            if (!empty($foto_alat)) {
                $file_path = '../uploads/spirometri/' . $foto_alat;
                if (file_exists($file_path)) {
                    unlink($file_path);
                }
            }
            
            $_SESSION['success_message'] = 'Data hasil spirometri berhasil dihapus';
            header("Location: ".$_SERVER['PHP_SELF']);
            exit;
        } else {
            throw new Exception("Error deleting record: " . $stmt->error);
        }
    } catch (Exception $e) {
        $_SESSION['error_message'] = $e->getMessage();
    }
}

// Handle form submission for editing spirometri result
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_edit'])) {
    $edit_id = $_POST['edit_id'];
    $no_rkm_medis = $_POST['no_rkm_medis'] ?? '';
    $tanggal_periksa = $_POST['tanggal_periksa'] ?? '';
    $hasil_diagnosa = $_POST['hasil_diagnosa'] ?? '';
    $fvc = $_POST['fvc'] ?? 0;
    $fev1 = $_POST['fev1'] ?? 0;
    $ratio_fev1_fvc = $_POST['ratio_fev1_fvc'] ?? 0;
    
    // Get the existing photo name from hidden input
    $foto_alat = $_POST['existing_foto'] ?? '';

    // Handle file upload ONLY if a new file is provided
    if (isset($_FILES['foto_alat']) && $_FILES['foto_alat']['error'] == UPLOAD_ERR_OK) {
        $uploadDir = '../uploads/spirometri/';
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        
        // Delete old file if it exists
        if (!empty($foto_alat)) {
            $old_file_path = $uploadDir . $foto_alat;
            if (file_exists($old_file_path)) {
                unlink($old_file_path);
            }
        }
        
        $fileExt = pathinfo($_FILES['foto_alat']['name'], PATHINFO_EXTENSION);
        $fileName = 'spiro_' . $no_rkm_medis . '_' . time() . '.' . strtolower($fileExt);
        $targetPath = $uploadDir . $fileName;
        
        if (move_uploaded_file($_FILES['foto_alat']['tmp_name'], $targetPath)) {
            $foto_alat = $fileName; // Update the photo name only if upload is successful
        }
        // If upload fails, $foto_alat will retain its old value (or remain empty if it was empty)
    }
    
    try {
        // Update spirometri record
        $stmt = $koneksi->prepare("UPDATE spirometri 
            SET no_rkm_medis = ?, 
                tanggal_periksa = ?, 
                hasil_diagnosa = ?, 
                fvc = ?, 
                fev1 = ?, 
                ratio_fev1_fvc = ?, 
                foto_alat = ? 
            WHERE id = ?");
        
        // PERBAIKAN: Sesuaikan tipe dan jumlah variabel
        // s = string, d = double, i = integer
        $stmt->bind_param('sssdddsi', 
            $no_rkm_medis,      // s
            $tanggal_periksa,   // s
            $hasil_diagnosa,    // s
            $fvc,               // d
            $fev1,              // d
            $ratio_fev1_fvc,    // d
            $foto_alat,         // s
            $edit_id            // i
        );
        
        if ($stmt->execute()) {
            $_SESSION['success_message'] = 'Hasil spirometri berhasil diperbarui';
            $_SESSION['show_results_tab'] = true;
            header("Location: ".$_SERVER['PHP_SELF']);
            exit;
        } else {
            throw new Exception("Error updating result: " . $stmt->error);
        }
    } catch (Exception $e) {
        $_SESSION['error_message'] = $e->getMessage();
    }
}

// Handle form submission for spirometri results
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_hasil'])) {
    $no_rkm_medis = $_POST['no_rkm_medis'] ?? '';
    $nama_pasien = $_POST['nama_pasien'] ?? '';
    $tanggal_periksa = $_POST['tanggal_periksa'] ?? date('Y-m-d');
    $hasil_diagnosa = $_POST['hasil_diagnosa'] ?? '';
    $fvc = $_POST['fvc'] ?? 0;
    $fev1 = $_POST['fev1'] ?? 0;
    $ratio_fev1_fvc = $_POST['ratio_fev1_fvc'] ?? 0;
    
    // Initialize $foto_alat as empty string
    $foto_alat = '';

    // Handle file upload ONLY if a file is provided
    if (isset($_FILES['foto_alat']) && $_FILES['foto_alat']['error'] == UPLOAD_ERR_OK) {
        $uploadDir = '../uploads/spirometri/';
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        
        $fileExt = pathinfo($_FILES['foto_alat']['name'], PATHINFO_EXTENSION);
        $fileName = 'spiro_' . $no_rkm_medis . '_' . time() . '.' . strtolower($fileExt);
        $targetPath = $uploadDir . $fileName;
        
        if (move_uploaded_file($_FILES['foto_alat']['tmp_name'], $targetPath)) {
            $foto_alat = $fileName; // Set $foto_alat only if upload is successful
        }
        // If upload fails, $foto_alat remains empty string
    }
    
    try {
        // Insert into spirometri table
        $stmt = $koneksi->prepare("INSERT INTO spirometri 
            (no_rkm_medis, registrasi_mcu_id, tanggal_periksa, 
             hasil_diagnosa, fvc, fev1, ratio_fev1_fvc, foto_alat) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        
        // Get registrasi_mcu_id
        $registrasi_mcu_id = 0;
        // Menggunakan prepared statement untuk keamanan
        $res_stmt = $koneksi->prepare("SELECT id FROM registrasi_mcu WHERE no_rkm_medis = ? ORDER BY tanggal DESC LIMIT 1");
        $res_stmt->bind_param('s', $no_rkm_medis);
        $res_stmt->execute();
        $res_stmt->bind_result($reg_id);
        $res_stmt->fetch();
        $res_stmt->close();
        if($reg_id) {
            $registrasi_mcu_id = $reg_id;
        }

        // PERBAIKAN: Sesuaikan tipe dan jumlah variabel
        // s = string, i = integer, d = double
        $stmt->bind_param('sisdddss', 
            $no_rkm_medis,      // s
            $registrasi_mcu_id,  // i
            $tanggal_periksa,   // s
            $hasil_diagnosa,    // s
            $fvc,               // d
            $fev1,              // d
            $ratio_fev1_fvc,    // d
            $foto_alat          // s
        );
        
        if ($stmt->execute()) {
            $_SESSION['success_message'] = 'Hasil spirometri berhasil disimpan';
            $_SESSION['show_results_tab'] = true;
            header("Location: ".$_SERVER['PHP_SELF']);
            exit;
        } else {
            throw new Exception("Error saving result: " . $stmt->error);
        }
    } catch (Exception $e) {
        $_SESSION['error_message'] = $e->getMessage();
    }
}

// Display success message if exists
if (isset($_SESSION['success_message'])) {
    $notif = '<div class="alert alert-success alert-dismissible fade show" role="alert">'.$_SESSION['success_message'].'<button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button></div>';
    unset($_SESSION['success_message']);
}

// Display error message if exists
if (isset($_SESSION['error_message'])) {
    $notif .= '<div class="alert alert-danger alert-dismissible fade show" role="alert">'.$_SESSION['error_message'].'<button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button></div>';
    unset($_SESSION['error_message']);
}

// Get all spirometri results for display
 $hasil_spirometri = [];
try {
    $result = $koneksi->query("SELECT s.*, p.nm_pasien, p.no_ktp,
                              IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
                              FROM spirometri s
                              JOIN pasien p ON s.no_rkm_medis = p.no_rkm_medis
                              JOIN registrasi_mcu rm ON s.registrasi_mcu_id = rm.id
                              LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
                              ORDER BY s.tanggal_periksa DESC");
    if ($result) {
        $hasil_spirometri = $result->fetch_all(MYSQLI_ASSOC);
    }
} catch (Exception $e) {
    $notif .= '<div class="alert alert-danger">Error fetching results: ' . $e->getMessage() . '</div>';
}

// Get patients who need spirometri examination
 $pasien_list = [];
try {
    $result = $koneksi->query("
        SELECT DISTINCT r.id as registrasi_id, r.no_rkm_medis, p.nm_pasien, p.no_ktp,
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan,
        r.paket_id, r.tindakan_ids, r.tanggal
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE (
            r.paket_id IN (
                SELECT DISTINCT pd.paket_id 
                FROM paket_detail pd
                JOIN tindakan t ON pd.tindakan_id = t.id
                WHERE t.nama_tindakan LIKE '%Spirometri%' OR t.nama_tindakan LIKE '%Lung Function%'
            )
            OR
            EXISTS (
                SELECT 1 FROM tindakan t
                WHERE FIND_IN_SET(t.id, r.tindakan_ids)
                AND (t.nama_tindakan LIKE '%Spirometri%' OR t.nama_tindakan LIKE '%Lung Function%')
            )
        )
        AND NOT EXISTS (
            SELECT 1 FROM spirometri s
            WHERE s.no_rkm_medis = r.no_rkm_medis
            AND s.tanggal_periksa >= r.tanggal
        )
        ORDER BY r.tanggal DESC
    ");
    
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $pasien_list[] = $row;
        }
    }
} catch (Exception $e) {
    $notif .= '<div class="alert alert-danger">Error fetching patient data: ' . $e->getMessage() . '</div>';
}

// Parameter filter
 $tanggal_mulai = $_GET['tanggal_mulai'] ?? date('Y-m-d', strtotime('-1 week'));
 $tanggal_selesai = $_GET['tanggal_selesai'] ?? date('Y-m-d');
 $perusahaan_filter = $_GET['perusahaan'] ?? '';
 $nama_filter = $_GET['nama'] ?? '';

// Tutup koneksi
 $koneksi->close();
?>

<!-- Begin Page Content -->
<div class="container-fluid">
    <!-- Page Heading -->
    <h1 class="h3 mb-4 text-gray-800"><i class="fas fa-lungs mr-2"></i>Input Hasil Spirometri</h1>
    
    <?= $notif ?>

    <div class="card shadow mb-4 main-filter-card">
        <div class="card-body">
            <form id="mainFilterForm" method="GET" class="form-inline">
                <div class="form-group mr-3">
                    <label for="tanggal_mulai" class="mr-2 font-weight-bold">Dari:</label>
                    <input type="date" name="tanggal_mulai" class="form-control" value="<?= htmlspecialchars($tanggal_mulai) ?>">
                </div>
                <div class="form-group mr-3">
                    <label for="tanggal_selesai" class="mr-2 font-weight-bold">Sampai:</label>
                    <input type="date" name="tanggal_selesai" class="form-control" value="<?= htmlspecialchars($tanggal_selesai) ?>">
                </div>
                <div class="form-group mr-3">
                    <label for="perusahaan" class="mr-2 font-weight-bold">Perusahaan:</label>
                    <input type="text" name="perusahaan" class="form-control" value="<?= htmlspecialchars($perusahaan_filter) ?>">
                </div>
                <div class="form-group mr-3">
                    <label for="nama" class="mr-2 font-weight-bold">Nama:</label>
                    <input type="text" name="nama" class="form-control" value="<?= htmlspecialchars($nama_filter) ?>">
                </div>
                <button type="submit" class="btn btn-primary"><i class="fas fa-filter mr-1"></i> Tampilkan Data</button>
                <a href="input_spirometri.php" class="btn btn-secondary ml-2"><i class="fas fa-times mr-1"></i> Reset</a>
            </form>
        </div>
    </div>

    <ul class="nav nav-tabs mb-4" id="myTab" role="tablist">
        <li class="nav-item">
            <a class="nav-link <?= !isset($_SESSION['show_results_tab']) ? 'active' : '' ?>" id="input-tab" data-toggle="tab" href="#input" role="tab">
                <i class="fas fa-edit mr-1"></i> Form Input
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= isset($_SESSION['show_results_tab']) ? 'active' : '' ?>" id="hasil-tab" data-toggle="tab" href="#hasil" role="tab">
                <i class="fas fa-list mr-1"></i> Hasil
            </a>
        </li>
    </ul>

    <div class="tab-content" id="myTabContent">
        <div class="tab-pane fade <?= !isset($_SESSION['show_results_tab']) ? 'show active' : '' ?>" id="input" role="tabpanel">
            <form method="post" enctype="multipart/form-data">
                <div class="card shadow mb-4">
                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold text-primary">
                            <i class="fas fa-user mr-1"></i> Pilih Pasien
                        </h6>
                    </div>
                    <div class="card-body">
                        <?php if (empty($pasien_list)): ?>
                            <div class="alert alert-success">Tidak ada pasien yang membutuhkan input hasil spirometri</div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-bordered">
                                    <thead>
                                        <tr>
                                            <th>Pilih</th>
                                            <th>No. RM</th>
                                            <th>Nama Pasien</th>
                                            <th>No. KTP</th>
                                            <th>Perusahaan</th>
                                            <th>Tanggal Daftar</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($pasien_list as $p): ?>
                                        <tr>
                                            <td class="text-center">
                                                <input type="radio" name="no_rkm_medis" value="<?= $p['no_rkm_medis'] ?>" required
                                                    data-nama="<?= htmlspecialchars($p['nm_pasien']) ?>"
                                                    data-perusahaan="<?= htmlspecialchars($p['perusahaan']) ?>">
                                            </td>
                                            <td><?= htmlspecialchars($p['no_rkm_medis']) ?></td>
                                            <td><?= htmlspecialchars($p['nm_pasien']) ?></td>
                                            <td><?= htmlspecialchars($p['no_ktp']) ?></td>
                                            <td class="company-column"><?= htmlspecialchars($p['perusahaan'] ?? '-') ?></td>
                                            <td><?= !empty($p['tanggal']) ? date('d-m-Y', strtotime($p['tanggal'])) : 'N/A' ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if (!empty($pasien_list)): ?>
                <div class="card shadow mb-4">
                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold text-primary">
                            <i class="fas fa-lungs mr-1"></i> Form Spirometri
                        </h6>
                    </div>
                    <div class="card-body">
                        <div class="form-row">
                            <div class="col-md-4 mb-3">
                                <label>No. Rekam Medis</label>
                                <input type="text" class="form-control" id="selected_no_rkm_medis" readonly>
                                <input type="hidden" name="no_rkm_medis" id="no_rkm_medis">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label>Nama Pasien</label>
                                <input type="text" class="form-control" id="nama_pasien" name="nama_pasien" readonly>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label>Perusahaan</label>
                                <input type="text" class="form-control" id="perusahaan" readonly>
                            </div>
                        </div>

                        <div class="form-group">
                            <label>Tanggal Pemeriksaan</label>
                            <input type="date" name="tanggal_periksa" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>

                        <div class="row">
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label>FVC (Forced Vital Capacity)</label>
                                    <div class="input-group">
                                        <input type="number" step="0.01" name="fvc" class="form-control" required>
                                        <div class="input-group-append">
                                            <span class="input-group-text">%</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label>FEV1 (Forced Expiratory Volume in 1 second)</label>
                                    <div class="input-group">
                                        <input type="number" step="0.01" name="fev1" class="form-control" required>
                                        <div class="input-group-append">
                                            <span class="input-group-text">%</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label>Ratio FEV1/FVC</label>
                                    <div class="input-group">
                                        <input type="number" step="0.01" name="ratio_fev1_fvc" class="form-control" required>
                                        <div class="input-group-append">
                                            <span class="input-group-text">%</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="form-group">
                            <label>Foto Hasil Spirometri <small class="text-muted">(Opsional)</small></label>
                            <div class="custom-file">
                                <input type="file" class="custom-file-input" id="foto_alat" name="foto_alat" accept="image/*">
                                <label class="custom-file-label" for="foto_alat">Pilih file...</label>
                            </div>
                            <img id="preview" class="preview-image" src="#" alt="Preview Gambar">
                            <small class="form-text text-muted">Format: JPG/PNG, maksimal 2MB. Kosongkan jika tidak ada foto.</small>
                        </div>

                        <div class="form-group">
                            <label>Kesan</label>
                            <textarea name="hasil_diagnosa" class="form-control" rows="3"></textarea>
                        </div>

                        <div class="d-flex justify-content-between">
                            <button type="submit" name="submit_hasil" class="btn btn-primary">
                                <i class="fas fa-save mr-1"></i> Simpan
                            </button>
                            <button type="reset" class="btn btn-outline-secondary">
                                <i class="fas fa-undo mr-1"></i> Reset
                            </button>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </form>
        </div>

        <div class="tab-pane fade <?= isset($_SESSION['show_results_tab']) ? 'show active' : '' ?>" id="hasil" role="tabpanel">
            <div class="card shadow mb-4">
                <div class="card-header py-3 d-flex justify-content-between align-items-center">
                    <h6 class="m-0 font-weight-bold text-primary">Data Hasil Spirometri</h6>
                    <div>
                        <a href="input_spirometri.php" class="btn btn-sm btn-primary">
                            <i class="fas fa-plus mr-1"></i> Baru
                        </a>
                        <button id="refreshBtn" class="btn btn-sm btn-success">
                            <i class="fas fa-sync-alt mr-1"></i> Refresh
                        </button>
                    </div>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered" id="dataTable">
                            <thead>
                                <tr>
                                    <th>No</th>
                                    <th>Tgl. Periksa</th>
                                    <th>No. RM</th>
                                    <th>Nama Pasien</th>
                                    <th>Perusahaan</th>
                                    <th>FVC (%)</th>
                                    <th>FEV1 (%)</th>
                                    <th>Foto</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($hasil_spirometri as $i => $row): ?>
                                <tr>
                                    <td><?= $i+1 ?></td>
                                    <td><?= date('d-m-Y', strtotime($row['tanggal_periksa'])) ?></td>
                                    <td><?= htmlspecialchars($row['no_rkm_medis']) ?></td>
                                    <td><?= htmlspecialchars($row['nm_pasien']) ?></td>
                                    <td class="company-column"><?= htmlspecialchars($row['perusahaan'] ?? '-') ?></td>
                                    <td><?= number_format($row['fvc'], 2) ?></td>
                                    <td><?= number_format($row['fev1'], 2) ?></td>
                                    <td class="text-center">
                                        <?php if (!empty($row['foto_alat'])): ?>
                                            <button class="btn btn-sm btn-info btn-view-image" data-image="<?= htmlspecialchars($row['foto_alat']) ?>">
                                                <i class="fas fa-image"></i> Lihat
                                            </button>
                                        <?php else: ?>
                                            <span class="text-muted">Tidak ada</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center action-buttons">
                                        <button class="btn btn-sm btn-info btn-detail" data-id="<?= $row['id'] ?>">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                        <button class="btn btn-sm btn-warning btn-edit" data-id="<?= $row['id'] ?>">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <button class="btn btn-sm btn-danger btn-delete" data-id="<?= $row['id'] ?>" data-nama="<?= htmlspecialchars($row['nm_pasien']) ?>">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                        <a href="cetak_spirometri.php?registrasi_mcu_id=<?= $row['registrasi_mcu_id'] ?>" target="_blank" class="btn btn-sm btn-success">
                                            <i class="fas fa-print"></i>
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
<!-- /.container-fluid -->

<?php require_once 'footer_dokter.php'; ?>

<!-- Detail Modal -->
<div class="modal fade" id="detailModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Detail Spirometri</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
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

<!-- Edit Modal -->
<div class="modal fade" id="editModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Edit Hasil Spirometri</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form method="post" enctype="multipart/form-data" id="editForm">
                <div class="modal-body" id="editModalContent">
                    <div class="text-center py-4">
                        <i class="fas fa-spinner fa-spin fa-2x"></i>
                        <p>Memuat data...</p>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button>
                    <button type="submit" name="submit_edit" class="btn btn-primary">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Delete Confirmation Modal -->
<div class="modal fade" id="deleteModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Konfirmasi Hapus</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <p>Apakah Anda yakin ingin menghapus hasil spirometri untuk pasien <span id="deletePatientName" class="font-weight-bold"></span>?</p>
                <p class="text-danger">Tindakan ini tidak dapat dibatalkan!</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button>
                <a id="deleteConfirmBtn" href="#" class="btn btn-danger">Hapus</a>
            </div>
        </div>
    </div>
</div>

<!-- Modal Image -->
<div class="modal fade" id="imageModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Foto Hasil Spirometri</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body text-center">
                <img id="modalImage" src="" class="img-fluid" alt="Foto Spirometri">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<style>
    .table-responsive { overflow-x: auto; }
    .company-column { max-width: 150px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .preview-image {
        max-width: 200px;
        max-height: 200px;
        margin-top: 10px;
        display: none;
    }
    .action-buttons .btn {
        margin-right: 5px;
    }
    .action-buttons .btn:last-child {
        margin-right: 0;
    }
    .main-filter-card {
        background-color: #f8f9fa;
        border-left: 4px solid #4e73df;
        margin-bottom: 25px;
    }
    .main-filter-card .card-body {
        padding: 1.25rem;
    }
</style>

<script src="../assets/sb-admin-2/vendor/datatables/jquery.dataTables.min.js"></script>
<script src="../assets/sb-admin-2/vendor/datatables/dataTables.bootstrap4.min.js"></script>
<script>
 $(document).ready(function() {
    // Initialize DataTable
    $('#dataTable').DataTable({
        "language": {
            "url": "//cdn.datatables.net/plug-ins/1.10.20/i18n/Indonesian.json"
        },
        "pageLength": 25,
        "order": [[ 1, "desc" ]]
    });

    // Refresh button
    $('#refreshBtn').click(function() {
        location.reload();
    });

    // Auto-fill patient data when selected
    $('input[name="no_rkm_medis"]').change(function() {
        var selectedRadio = $('input[name="no_rkm_medis"]:checked');
        if (selectedRadio.length > 0) {
            var noRkmMedis = selectedRadio.val();
            var namaPasien = selectedRadio.data('nama');
            var perusahaan = selectedRadio.data('perusahaan');
            
            $('#selected_no_rkm_medis').val(noRkmMedis);
            $('#no_rkm_medis').val(noRkmMedis);
            $('#nama_pasien').val(namaPasien);
            $('#perusahaan').val(perusahaan);
        }
    });

    // Detail button handler
    $(document).on('click', '.btn-detail', function() {
        var id = $(this).data('id');
        $('#detailModal').modal('show');
        
        $.ajax({
            url: 'detail_spirometri.php',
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

    // Edit button handler
    $(document).on('click', '.btn-edit', function() {
        var id = $(this).data('id');
        $('#editModal').modal('show');
        
        $.ajax({
            url: 'edit_spirometri.php',
            type: 'GET',
            data: {id: id},
            success: function(response) {
                $('#editModalContent').html(response);
                
                // Initialize file input preview for edit form
                $('#edit_foto_alat').change(function() {
                    if (this.files && this.files[0]) {
                        var reader = new FileReader();
                        
                        reader.onload = function(e) {
                            $('#edit_preview').attr('src', e.target.result).show();
                            $('.custom-file-label', '#editForm').text($('#edit_foto_alat')[0].files[0].name);
                        }
                        
                        reader.readAsDataURL(this.files[0]);
                    }
                });
            },
            error: function() {
                $('#editModalContent').html('<div class="alert alert-danger">Gagal memuat data untuk diedit</div>');
            }
        });
    });

    // Delete button handler
    $(document).on('click', '.btn-delete', function() {
        var id = $(this).data('id');
        var nama = $(this).data('nama');
        
        $('#deletePatientName').text(nama);
        $('#deleteConfirmBtn').attr('href', '?delete_id=' + id);
        $('#deleteModal').modal('show');
    });

    // Image preview handler
    $(document).on('change', '#foto_alat', function() {
        if (this.files && this.files[0]) {
            var reader = new FileReader();
            
            reader.onload = function(e) {
                $('#preview').attr('src', e.target.result).show();
                $('.custom-file-label').text($('#foto_alat')[0].files[0].name);
            }
            
            reader.readAsDataURL(this.files[0]);
        }
    });

    // View image handler
    $(document).on('click', '.btn-view-image', function() {
        var imageName = $(this).data('image');
        $('#modalImage').attr('src', '../uploads/spirometri/' + imageName);
        $('#imageModal').modal('show');
    });

    // Custom file input label
    $('.custom-file-input').on('change', function() {
        let fileName = $(this).val().split('\\').pop();
        $(this).next('.custom-file-label').addClass("selected").html(fileName);
    });

    // Check if we should show results tab after redirect
    <?php if (isset($_SESSION['show_results_tab'])): ?>
        // Remove the flag
        <?php unset($_SESSION['show_results_tab']); ?>
    <?php endif; ?>
});
</script>
