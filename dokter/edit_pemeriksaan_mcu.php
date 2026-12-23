<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'dokter') {
    header("Location: ../login.php");
    exit;
}

 $title = "Edit Pemeriksaan MCU";
 $username = $_SESSION['user'];

include '../conf/koneksi.php';

// Validate database connection
if ($koneksi->connect_error) {
    die("Database connection failed: " . $koneksi->connect_error);
}

// Get registration ID
if (!isset($_GET['id']) || empty($_GET['id'])) {
    $_SESSION['error'] = "ID registrasi tidak valid";
    header("Location: pasien_mcu_terdaftar.php");
    exit;
}

 $registrasi_id = (int)$_GET['id'];

// Get registration data
 $query_registrasi = "SELECT r.*, p.nm_pasien, p.no_rkm_medis, p.perusahaan_pasien, 
                            pr.nama_perusahaan, d.nama AS nm_dokter, 
                            pk.nama_paket, pk.harga AS harga_paket,
                            tm.status AS status_mandiri, tp.status AS status_perusahaan
                     FROM registrasi_mcu r
                     LEFT JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
                     LEFT JOIN perusahaan pr ON p.perusahaan_pasien = pr.kode_perusahaan
                     LEFT JOIN dokter d ON r.dokter_nik = d.nik
                     LEFT JOIN paket pk ON r.paket_id = pk.id
                     LEFT JOIN tagihan_mandiri tm ON r.tagihan_mandiri_id = tm.id
                     LEFT JOIN tagihan_perusahaan tp ON r.tagihan_perusahaan_id = tp.id
                     WHERE r.id = ?";
                     
 $stmt_registrasi = $koneksi->prepare($query_registrasi);
if (!$stmt_registrasi) {
    die("Error preparing statement: " . $koneksi->error);
}

 $stmt_registrasi->bind_param("i", $registrasi_id);
 $stmt_registrasi->execute();
 $result_registrasi = $stmt_registrasi->get_result();

if ($result_registrasi->num_rows === 0) {
    $_SESSION['error'] = "Data registrasi tidak ditemukan";
    header("Location: pasien_mcu_terdaftar.php");
    exit;
}

 $registrasi = $result_registrasi->fetch_assoc();

// Check if payment is already paid
 $status_pembayaran = ($registrasi['jenis_pembiayaan'] === 'Perusahaan' && isset($registrasi['status_perusahaan'])) ? 
                    $registrasi['status_perusahaan'] : 
                    (($registrasi['jenis_pembiayaan'] === 'Mandiri' && isset($registrasi['status_mandiri'])) ? 
                    $registrasi['status_mandiri'] : 'Belum Dibayar');

if ($status_pembayaran === 'Lunas') {
    $_SESSION['error'] = "Tidak dapat mengedit pemeriksaan karena pembayaran sudah lunas";
    header("Location: pasien_mcu_terdaftar.php");
    exit;
}

// Get all available procedures
 $query_tindakan = "SELECT * FROM tindakan WHERE status = 'Aktif' OR status IS NULL ORDER BY nama_tindakan";
 $result_tindakan = $koneksi->query($query_tindakan);
 $tindakan_list = [];
while ($row = $result_tindakan->fetch_assoc()) {
    $tindakan_list[$row['id']] = $row;
}

// Get current procedures for this registration
 $current_procedures = [];
 $total_harga_sekarang = 0;
 $registration_type = ''; // Determine if it's package or non-package

if (!empty($registrasi['paket_id'])) {
    // Package-based registration
    $registration_type = 'Paket';
    $query_paket_detail = "SELECT t.id, t.nama_tindakan, t.harga 
                          FROM paket_detail pd 
                          JOIN tindakan t ON pd.tindakan_id = t.id 
                          WHERE pd.paket_id = ?";
    $stmt_paket = $koneksi->prepare($query_paket_detail);
    if ($stmt_paket) {
        $stmt_paket->bind_param("i", $registrasi['paket_id']);
        $stmt_paket->execute();
        $result_paket = $stmt_paket->get_result();
        
        while ($row = $result_paket->fetch_assoc()) {
            $current_procedures[] = $row;
            $total_harga_sekarang += $row['harga'];
        }
    }
} else if (!empty($registrasi['tindakan_ids'])) {
    // Non-package procedures registration
    $registration_type = 'Non Paket';
    $ids_array = explode(',', $registrasi['tindakan_ids']);
    $placeholders = implode(',', array_fill(0, count($ids_array), '?'));
    
    $query_tindakan_current = "SELECT id, nama_tindakan, harga 
                              FROM tindakan 
                              WHERE id IN ($placeholders)";
    $stmt_tindakan = $koneksi->prepare($query_tindakan_current);
    
    if ($stmt_tindakan) {
        $types = str_repeat('i', count($ids_array));
        $stmt_tindakan->bind_param($types, ...$ids_array);
        $stmt_tindakan->execute();
        $result_tindakan_current = $stmt_tindakan->get_result();
        
        while ($row = $result_tindakan_current->fetch_assoc()) {
            $current_procedures[] = $row;
            $total_harga_sekarang += $row['harga'];
        }
    }
}

// Function to update detail registration
function updateDetailRegistrasi($koneksi, $registrasi_id, $paket_id, $selected_procedures) {
    // First, check if table exists
    $check_table = $koneksi->query("SHOW TABLES LIKE 'detail_registrasi_mcu'");
    if ($check_table->num_rows == 0) {
        // Table doesn't exist, create it
        $create_table = "CREATE TABLE detail_registrasi_mcu (
            id INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
            registrasi_mcu_id INT(11) NOT NULL,
            pemeriksaan_id INT(11) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )";
        
        if (!$koneksi->query($create_table)) {
            error_log("Gagal membuat tabel detail_registrasi_mcu: " . $koneksi->error);
            return false;
        }
    }
    
    // Delete existing detail records
    $query_delete = "DELETE FROM detail_registrasi_mcu WHERE registrasi_mcu_id = ?";
    $stmt_delete = $koneksi->prepare($query_delete);
    if (!$stmt_delete) {
        error_log("Error preparing delete statement: " . $koneksi->error);
        return false;
    }
    
    $stmt_delete->bind_param("i", $registrasi_id);
    if (!$stmt_delete->execute()) {
        error_log("Error executing delete: " . $stmt_delete->error);
        return false;
    }
    
    // Insert new detail records
    if ($paket_id) {
        // Package procedures
        $query_paket_procedures = "SELECT tindakan_id FROM paket_detail WHERE paket_id = ?";
        $stmt_paket_proc = $koneksi->prepare($query_paket_procedures);
        if (!$stmt_paket_proc) {
            error_log("Error preparing package procedures statement: " . $koneksi->error);
            return false;
        }
        
        $stmt_paket_proc->bind_param("i", $paket_id);
        $stmt_paket_proc->execute();
        $result_paket_proc = $stmt_paket_proc->get_result();
        
        while ($row = $result_paket_proc->fetch_assoc()) {
            $query_insert = "INSERT INTO detail_registrasi_mcu (registrasi_mcu_id, pemeriksaan_id, created_at) 
                            VALUES (?, ?, NOW())";
            $stmt_insert = $koneksi->prepare($query_insert);
            if (!$stmt_insert) {
                error_log("Error preparing insert statement: " . $koneksi->error);
                continue;
            }
            
            $stmt_insert->bind_param("ii", $registrasi_id, $row['tindakan_id']);
            $stmt_insert->execute();
        }
    } else {
        // Non-package procedures
        foreach ($selected_procedures as $tindakan_id) {
            $query_insert = "INSERT INTO detail_registrasi_mcu (registrasi_mcu_id, pemeriksaan_id, created_at) 
                            VALUES (?, ?, NOW())";
            $stmt_insert = $koneksi->prepare($query_insert);
            if (!$stmt_insert) {
                error_log("Error preparing insert statement for procedure $tindakan_id: " . $koneksi->error);
                continue;
            }
            
            $stmt_insert->bind_param("ii", $registrasi_id, $tindakan_id);
            if (!$stmt_insert->execute()) {
                error_log("Error executing insert for procedure $tindakan_id: " . $stmt_insert->error);
            }
        }
    }
    
    return true;
}

// Function to update billing records
function updateBillingRecords($koneksi, $registrasi_id, $registrasi, $paket_id, $selected_procedures, $new_total_harga, $jenis_pembiayaan) {
    // Update financing type if changed
    if ($registrasi['jenis_pembiayaan'] !== $jenis_pembiayaan) {
        $query_update_financing = "UPDATE registrasi_mcu SET jenis_pembiayaan = ? WHERE id = ?";
        $stmt_update_financing = $koneksi->prepare($query_update_financing);
        if ($stmt_update_financing) {
            $stmt_update_financing->bind_param("si", $jenis_pembiayaan, $registrasi_id);
            $stmt_update_financing->execute();
        }
    }
    
    if ($jenis_pembiayaan === 'Mandiri') {
        // Handle individual billing
        if ($registrasi['tagihan_mandiri_id']) {
            // Update existing individual billing
            $query_update_mandiri = "UPDATE tagihan_mandiri SET total = ? WHERE id = ?";
            $stmt_mandiri = $koneksi->prepare($query_update_mandiri);
            if ($stmt_mandiri) {
                $stmt_mandiri->bind_param("ii", $new_total_harga, $registrasi['tagihan_mandiri_id']);
                $stmt_mandiri->execute();
            }
        } else {
            // Create new individual billing record
            $query_insert_mandiri = "INSERT INTO tagihan_mandiri (nama_pasien, no_rm, total, status, created_at) 
                                     VALUES (?, ?, ?, 'Belum Dibayar', NOW())";
            $stmt_insert_mandiri = $koneksi->prepare($query_insert_mandiri);
            if ($stmt_insert_mandiri) {
                $stmt_insert_mandiri->bind_param("ssi", $registrasi['nm_pasien'], $registrasi['no_rkm_medis'], $new_total_harga);
                $stmt_insert_mandiri->execute();
                
                // Get the new ID and update the registration
                $new_tagihan_id = $koneksi->insert_id;
                $query_update_reg = "UPDATE registrasi_mcu SET tagihan_mandiri_id = ?, tagihan_perusahaan_id = NULL WHERE id = ?";
                $stmt_update_reg = $koneksi->prepare($query_update_reg);
                if ($stmt_update_reg) {
                    $stmt_update_reg->bind_param("ii", $new_tagihan_id, $registrasi_id);
                    $stmt_update_reg->execute();
                }
            }
        }
    } else if ($jenis_pembiayaan === 'Perusahaan') {
        // Handle company billing
        if ($registrasi['tagihan_perusahaan_id']) {
            // Update existing company billing
            $query_update_perusahaan = "UPDATE tagihan_perusahaan SET total = ? WHERE id = ?";
            $stmt_perusahaan = $koneksi->prepare($query_update_perusahaan);
            if ($stmt_perusahaan) {
                $stmt_perusahaan->bind_param("ii", $new_total_harga, $registrasi['tagihan_perusahaan_id']);
                $stmt_perusahaan->execute();
            }
        } else {
            // Create new company billing record
            $query_insert_perusahaan = "INSERT INTO tagihan_perusahaan (perusahaan, total, status, created_at) 
                                        VALUES (?, ?, 'Belum Dibayar', NOW())";
            $stmt_insert_perusahaan = $koneksi->prepare($query_insert_perusahaan);
            if ($stmt_insert_perusahaan) {
                $perusahaan_nama = !empty($registrasi['nama_perusahaan']) ? $registrasi['nama_perusahaan'] : $registrasi['perusahaan_pasien'];
                $stmt_insert_perusahaan->bind_param("si", $perusahaan_nama, $new_total_harga);
                $stmt_insert_perusahaan->execute();
                
                // Get the new ID and update the registration
                $new_tagihan_id = $koneksi->insert_id;
                $query_update_reg = "UPDATE registrasi_mcu SET tagihan_perusahaan_id = ?, tagihan_mandiri_id = NULL WHERE id = ?";
                $stmt_update_reg = $koneksi->prepare($query_update_reg);
                if ($stmt_update_reg) {
                    $stmt_update_reg->bind_param("ii", $new_tagihan_id, $registrasi_id);
                    $stmt_update_reg->execute();
                }
            }
        }
    }
    
    // Update detail_registrasi_mcu table
    updateDetailRegistrasi($koneksi, $registrasi_id, $paket_id, $selected_procedures);
}

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $selected_procedures = isset($_POST['tindakan_ids']) ? $_POST['tindakan_ids'] : [];
    $paket_id = isset($_POST['paket_id']) ? (int)$_POST['paket_id'] : null;
    
    // Get financing type from form or use current value
    $jenis_pembiayaan = isset($_POST['jenis_pembiayaan']) ? $_POST['jenis_pembiayaan'] : $registrasi['jenis_pembiayaan'];
    
    // Validate financing type to ensure it matches the ENUM values in database
    if ($jenis_pembiayaan !== 'Mandiri' && $jenis_pembiayaan !== 'Perusahaan') {
        $_SESSION['error'] = "Jenis pembiayaan tidak valid. Harus 'Mandiri' atau 'Perusahaan'";
        header("Location: edit_pemeriksaan_mcu.php?id=" . $registrasi_id);
        exit;
    }
    
    // Calculate new total price
    $new_total_harga = 0;
    
    if ($paket_id) {
        // Package selected
        $query_paket_harga = "SELECT harga FROM paket WHERE id = ?";
        $stmt_paket_harga = $koneksi->prepare($query_paket_harga);
        if ($stmt_paket_harga) {
            $stmt_paket_harga->bind_param("i", $paket_id);
            $stmt_paket_harga->execute();
            $result_paket_harga = $stmt_paket_harga->get_result();
            
            if ($result_paket_harga->num_rows > 0) {
                $paket_data = $result_paket_harga->fetch_assoc();
                $new_total_harga = $paket_data['harga'];
            }
        }
    } else {
        // Non-package procedures
        if (!empty($selected_procedures)) {
            $placeholders = implode(',', array_fill(0, count($selected_procedures), '?'));
            $query_harga = "SELECT SUM(harga) as total FROM tindakan WHERE id IN ($placeholders)";
            $stmt_harga = $koneksi->prepare($query_harga);
            
            if ($stmt_harga) {
                $types = str_repeat('i', count($selected_procedures));
                $stmt_harga->bind_param($types, ...$selected_procedures);
                $stmt_harga->execute();
                $result_harga = $stmt_harga->get_result();
                
                if ($result_harga->num_rows > 0) {
                    $harga_data = $result_harga->fetch_assoc();
                    $new_total_harga = $harga_data['total'] ?? 0;
                }
            }
        }
    }
    
    // Update registration
    $tindakan_ids_str = $paket_id ? null : implode(',', $selected_procedures);
    
    $query_update = "UPDATE registrasi_mcu 
                    SET paket_id = ?, tindakan_ids = ?, total_harga = ?, jenis_pembiayaan = ? 
                    WHERE id = ?";
    
    $stmt_update = $koneksi->prepare($query_update);
    if ($stmt_update) {
        $stmt_update->bind_param("isisi", $paket_id, $tindakan_ids_str, $new_total_harga, $jenis_pembiayaan, $registrasi_id);
        
        if ($stmt_update->execute()) {
            // Update billing records
            updateBillingRecords($koneksi, $registrasi_id, $registrasi, $paket_id, $selected_procedures, $new_total_harga, $jenis_pembiayaan);
            
            $_SESSION['sukses'] = "Pemeriksaan berhasil diperbarui. Total harga: Rp " . number_format($new_total_harga, 0, ',', '.');
            header("Location: pasien_mcu_terdaftar.php");
            exit;
        } else {
            $_SESSION['error'] = "Gagal memperbarui pemeriksaan: " . $stmt_update->error;
        }
    } else {
        $_SESSION['error'] = "Error preparing update statement: " . $koneksi->error;
    }
}

// Get available packages
 $query_paket = "SELECT * FROM paket WHERE status = 'Aktif' OR status IS NULL ORDER BY nama_paket";
 $result_paket = $koneksi->query($query_paket);
 $paket_list = [];
while ($row = $result_paket->fetch_assoc()) {
    $paket_list[$row['id']] = $row;
}

include 'header.php';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($title) ?> | EMCU BMMC</title>
    <link href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@5.15.4/css/all.min.css" rel="stylesheet" type="text/css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@4.6.0/dist/css/bootstrap.min.css" rel="stylesheet" type="text/css">
    <link href="../assets/sb-admin-2/css/sb-admin-2.min.css" rel="stylesheet" type="text/css">
    <style>
        .procedure-item {
            border: 1px solid #e3e6f0;
            border-radius: 5px;
            margin-bottom: 10px;
            padding: 15px;
            background-color: #f8f9fc;
        }
        .procedure-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 10px;
        }
        .procedure-price {
            font-weight: bold;
            color: #2e59d9;
        }
        .total-section {
            background-color: #eaecf4;
            padding: 15px;
            border-radius: 5px;
            margin-top: 20px;
        }
        .package-option {
            border: 2px solid #e3e6f0;
            border-radius: 5px;
            padding: 15px;
            margin-bottom: 10px;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .package-option:hover {
            border-color: #4e73df;
            background-color: #f8f9fc;
        }
        .package-option.selected {
            border-color: #4e73df;
            background-color: #e3f2fd;
        }
        .procedure-checkbox {
            margin-right: 10px;
        }
        .nav-tabs .nav-link.active {
            background-color: #4e73df;
            color: white;
            border-color: #4e73df;
        }
        .current-procedure {
            background-color: #d4edda;
            border-color: #c3e6cb;
        }
        .comparison-arrow {
            font-size: 24px;
            color: #ffc107;
            margin: 0 20px;
        }
        .procedure-list {
            max-height: 300px;
            overflow-y: auto;
            border: 1px solid #e3e6f0;
            border-radius: 5px;
            padding: 10px;
        }
        .procedure-comparison-item {
            display: flex;
            justify-content: space-between;
            padding: 8px 0;
            border-bottom: 1px solid #f8f9fc;
        }
        .procedure-comparison-item:last-child {
            border-bottom: none;
        }
        .comparison-section {
            background-color: #f8f9fc;
            border-radius: 8px;
            padding: 20px;
            margin-bottom: 20px;
        }
        .registration-type-badge {
            font-size: 0.9rem;
            padding: 0.25rem 0.5rem;
            margin-left: 10px;
        }
        .financing-option {
            border: 1px solid #e3e6f0;
            border-radius: 5px;
            padding: 15px;
            margin-bottom: 10px;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .financing-option:hover {
            border-color: #4e73df;
            background-color: #f8f9fc;
        }
        .financing-option.selected {
            border-color: #4e73df;
            background-color: #e3f2fd;
        }
        .badge-mandiri {
            background-color: #36b9cc;
        }
        .badge-perusahaan {
            background-color: #1cc88a;
        }
    </style>
</head>
<body id="page-top">

<div id="wrapper">
    <?php include 'sidebar.php'; ?>
    
    <div id="content-wrapper" class="d-flex flex-column">
        <div id="content">
            <?php include 'navbar.php'; ?>
            
            <div class="container-fluid">
                <div class="d-sm-flex align-items-center justify-content-between mb-4">
                    <h1 class="h3 mb-0 text-gray-800">Edit Pemeriksaan MCU</h1>
                    <a href="pasien_mcu_terdaftar.php" class="btn btn-secondary btn-sm">
                        <i class="fas fa-arrow-left"></i> Kembali ke Daftar
                    </a>
                </div>

                <?php if (isset($_SESSION['error'])): ?>
                    <div class="alert alert-danger alert-dismissible fade show">
                        <strong>❌ Gagal!</strong> <?= htmlspecialchars($_SESSION['error']) ?>
                        <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <?php unset($_SESSION['error']); ?>
                <?php endif; ?>

                <div class="card shadow mb-4">
                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold text-primary">Data Pasien</h6>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label class="font-weight-bold">No. RM</label>
                                    <p><?= htmlspecialchars($registrasi['no_rkm_medis']) ?></p>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label class="font-weight-bold">Nama Pasien</label>
                                    <p><?= htmlspecialchars($registrasi['nm_pasien']) ?></p>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label class="font-weight-bold">Perusahaan</label>
                                    <p><?= !empty($registrasi['nama_perusahaan']) ? htmlspecialchars($registrasi['nama_perusahaan']) : 
                                       (!empty($registrasi['perusahaan_pasien']) ? htmlspecialchars($registrasi['perusahaan_pasien']) : '-') ?></p>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label class="font-weight-bold">Total Harga Saat Ini</label>
                                    <p class="h5 text-primary">Rp <?= number_format($registrasi['total_harga'], 0, ',', '.') ?></p>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="font-weight-bold">Status Pembayaran</label>
                                    <p>
                                        <span class="badge badge-<?= $status_pembayaran === 'Lunas' ? 'success' : 'warning' ?>">
                                            <?= htmlspecialchars($status_pembayaran) ?>
                                        </span>
                                    </p>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="font-weight-bold">Jenis Pemeriksaan</label>
                                    <p>
                                        <?php if (!empty($registration_type)): ?>
                                            <span class="badge badge-info registration-type-badge">
                                                <?= htmlspecialchars($registration_type) ?>
                                            </span>
                                        <?php endif; ?>
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card shadow mb-4">
                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold text-primary">Edit Jenis Pembiayaan</h6>
                    </div>
                    <div class="card-body">
                        <form method="post" action="" id="formPembiayaan">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="financing-option <?= ($registrasi['jenis_pembiayaan'] == 'Mandiri') ? 'selected' : '' ?>" 
                                         data-financing="Mandiri">
                                        <div class="form-check">
                                            <input class="form-check-input financing-radio" 
                                                   type="radio" name="jenis_pembiayaan" 
                                                   value="Mandiri" 
                                                   id="financing_mandiri"
                                                   <?= ($registrasi['jenis_pembiayaan'] == 'Mandiri') ? 'checked' : '' ?>>
                                            <label class="form-check-label font-weight-bold" for="financing_mandiri">
                                                Mandiri
                                                <span class="badge badge-mandiri ml-2">Pembayaran Pribadi</span>
                                            </label>
                                        </div>
                                        <div class="mt-2">
                                            <small class="text-muted">Pasien membayar sendiri untuk pemeriksaan MCU</small>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="financing-option <?= ($registrasi['jenis_pembiayaan'] == 'Perusahaan') ? 'selected' : '' ?>" 
                                         data-financing="Perusahaan">
                                        <div class="form-check">
                                            <input class="form-check-input financing-radio" 
                                                   type="radio" name="jenis_pembiayaan" 
                                                   value="Perusahaan" 
                                                   id="financing_perusahaan"
                                                   <?= ($registrasi['jenis_pembiayaan'] == 'Perusahaan') ? 'checked' : '' ?>>
                                            <label class="form-check-label font-weight-bold" for="financing_perusahaan">
                                                Perusahaan
                                                <span class="badge badge-perusahaan ml-2">Ditanggung Perusahaan</span>
                                            </label>
                                        </div>
                                        <div class="mt-2">
                                            <small class="text-muted">Perusahaan menanggung biaya pemeriksaan MCU</small>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="alert alert-info mt-3">
                                <i class="fas fa-info-circle mr-2"></i>
                                <strong>Informasi:</strong> Perubahan jenis pembiayaan akan mempengaruhi sistem penagihan dan faktur yang akan dibuat.
                            </div>
                        </form>
                    </div>
                </div>

                <div class="card shadow mb-4">
                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold text-primary">Pilih Pemeriksaan</h6>
                    </div>
                    <div class="card-body">
                        <form method="post" action="" id="formPemeriksaan">
                            <input type="hidden" name="current_total" id="currentTotal" value="<?= $registrasi['total_harga'] ?>">
                            <input type="hidden" name="current_procedures" id="currentProcedures" value='<?= json_encode($current_procedures) ?>'>
                            
                            <ul class="nav nav-tabs mb-4" id="myTab" role="tablist">
                                <li class="nav-item">
                                    <a class="nav-link active" id="paket-tab" data-toggle="tab" href="#paket" role="tab">
                                        <i class="fas fa-box"></i> Paket MCU
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link" id="nonpaket-tab" data-toggle="tab" href="#nonpaket" role="tab">
                                        <i class="fas fa-list"></i> Pemeriksaan Non Paket
                                    </a>
                                </li>
                            </ul>
                            
                            <div class="tab-content" id="myTabContent">
                                <!-- Paket Tab -->
                                <div class="tab-pane fade show active" id="paket" role="tabpanel">
                                    <div class="row">
                                        <?php foreach ($paket_list as $paket): ?>
                                            <div class="col-md-6">
                                                <div class="package-option <?= ($registrasi['paket_id'] == $paket['id']) ? 'selected current-procedure' : '' ?>" 
                                                     data-package-id="<?= $paket['id'] ?>"
                                                     data-package-price="<?= $paket['harga'] ?>">
                                                    <div class="form-check">
                                                        <input class="form-check-input package-radio" 
                                                               type="radio" name="paket_id" 
                                                               value="<?= $paket['id'] ?>" 
                                                               id="paket_<?= $paket['id'] ?>"
                                                               <?= ($registrasi['paket_id'] == $paket['id']) ? 'checked' : '' ?>>
                                                        <label class="form-check-label font-weight-bold" for="paket_<?= $paket['id'] ?>">
                                                            <?= htmlspecialchars($paket['nama_paket']) ?>
                                                            <?php if ($registrasi['paket_id'] == $paket['id']): ?>
                                                                <span class="badge badge-success ml-2">Saat Ini</span>
                                                            <?php endif; ?>
                                                        </label>
                                                    </div>
                                                    <div class="mt-2">
                                                        <span class="procedure-price">Rp <?= number_format($paket['harga'], 0, ',', '.') ?></span>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                
                                <!-- Non Paket Tab -->
                                <div class="tab-pane fade" id="nonpaket" role="tabpanel">
                                    <div class="row">
                                        <div class="col-md-12">
                                            <div class="form-group">
                                                <input type="text" class="form-control" id="searchProcedure" 
                                                       placeholder="Cari pemeriksaan...">
                                            </div>
                                        </div>
                                    </div>
                                    <div class="row" id="procedureList">
                                        <?php 
                                        $current_procedure_ids = array_column($current_procedures, 'id');
                                        foreach ($tindakan_list as $tindakan): 
                                            $is_current = in_array($tindakan['id'], $current_procedure_ids) && empty($registrasi['paket_id']);
                                        ?>
                                            <div class="col-md-6 mb-3 procedure-item <?= $is_current ? 'current-procedure' : '' ?>" 
                                                 data-name="<?= strtolower(htmlspecialchars($tindakan['nama_tindakan'])) ?>"
                                                 data-price="<?= $tindakan['harga'] ?>">
                                                <div class="form-check">
                                                    <input class="form-check-input procedure-checkbox" 
                                                           type="checkbox" 
                                                           name="tindakan_ids[]" 
                                                           value="<?= $tindakan['id'] ?>" 
                                                           id="tindakan_<?= $tindakan['id'] ?>"
                                                           <?= $is_current ? 'checked' : '' ?>>
                                                    <label class="form-check-label" for="tindakan_<?= $tindakan['id'] ?>">
                                                        <?= htmlspecialchars($tindakan['nama_tindakan']) ?>
                                                        <?php if ($is_current): ?>
                                                            <span class="badge badge-success ml-2">Saat Ini</span>
                                                        <?php endif; ?>
                                                    </label>
                                                </div>
                                                <div class="text-right">
                                                    <span class="procedure-price">Rp <?= number_format($tindakan['harga'], 0, ',', '.') ?></span>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Total Section -->
                            <div class="total-section">
                                <div class="row">
                                    <div class="col-md-6">
                                        <h5 class="font-weight-bold">Total Harga Baru:</h5>
                                        <h3 class="text-primary" id="totalHarga">Rp 0</h3>
                                        <small class="text-muted">
                                            Total saat ini: Rp <?= number_format($registrasi['total_harga'], 0, ',', '.') ?>
                                        </small>
                                    </div>
                                    <div class="col-md-6 text-right">
                                        <button type="button" class="btn btn-primary btn-lg" id="saveButton">
                                            <i class="fas fa-save"></i> Simpan Perubahan
                                        </button>
                                        <a href="pasien_mcu_terdaftar.php" class="btn btn-secondary btn-lg">
                                            <i class="fas fa-times"></i> Batal
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
        <?php include 'footer.php'; ?>
    </div>
</div>

<!-- Modal Konfirmasi Perubahan -->
<div class="modal fade" id="confirmModal" tabindex="-1" role="dialog" aria-labelledby="confirmModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="confirmModalLabel">
                    <i class="fas fa-exchange-alt text-warning mr-2"></i>
                    Konfirmasi Perubahan Pemeriksaan
                </h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div class="alert alert-warning">
                    <i class="fas fa-exclamation-triangle mr-2"></i>
                    <strong>Perhatian!</strong> Anda akan mengubah item pemeriksaan. Perubahan ini akan mempengaruhi total biaya.
                </div>

                <div class="comparison-section">
                    <h6 class="font-weight-bold mb-3">Perbandingan Pemeriksaan:</h6>
                    <div class="row align-items-center">
                        <div class="col-md-5">
                            <h6 class="text-center font-weight-bold text-danger">Pemeriksaan Sebelumnya</h6>
                            <div class="procedure-list" id="oldProceduresList">
                                <!-- Old procedures will be populated here -->
                            </div>
                            <div class="text-center mt-2">
                                <strong>Total: <span id="oldTotalPrice">Rp 0</span></strong>
                            </div>
                        </div>
                        <div class="col-md-2 text-center">
                            <i class="fas fa-arrow-right comparison-arrow"></i>
                        </div>
                        <div class="col-md-5">
                            <h6 class="text-center font-weight-bold text-success">Pemeriksaan Baru</h6>
                            <div class="procedure-list" id="newProceduresList">
                                <!-- New procedures will be populated here -->
                            </div>
                            <div class="text-center mt-2">
                                <strong>Total: <span id="newTotalPrice">Rp 0</span></strong>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row mt-4">
                        <div class="col-md-12 text-center">
                            <div class="alert alert-info">
                                <strong>Selisih Harga: <span id="priceDiffAmount">Rp 0</span></strong>
                                <span id="priceDiffBadge" class="badge ml-2"></span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="alert alert-danger mt-3">
                    <i class="fas fa-question-circle mr-2"></i>
                    <strong>Apakah Anda yakin ingin melanjutkan perubahan ini?</strong><br>
                    <small>Perubahan akan memperbarui total tagihan secara otomatis.</small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">
                    <i class="fas fa-times mr-2"></i>Batal
                </button>
                <button type="button" class="btn btn-primary" id="confirmSave">
                    <i class="fas fa-check mr-2"></i>Ya, Simpan Perubahan
                </button>
            </div>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/sb-admin-2/js/sb-admin-2.min.js"></script>
<script>
// Initialize total
 $(document).ready(function() {
    calculateTotal();
    
    // Financing option selection
    $('.financing-option').on('click', function(e) {
        // Don't trigger if clicking on radio button directly
        if (!$(e.target).hasClass('financing-radio')) {
            const financingType = $(this).data('financing');
            selectFinancing(financingType);
        }
    });
    
    // Financing radio change event
    $('.financing-radio').on('change', function() {
        if ($(this).is(':checked')) {
            const financingType = $(this).val();
            selectFinancing(financingType);
        }
    });
    
    // Package selection event
    $('.package-option').on('click', function(e) {
        // Don't trigger if clicking on radio button directly
        if (!$(e.target).hasClass('package-radio')) {
            const packageId = $(this).data('package-id');
            selectPackage(packageId);
        }
    });
    
    // Package radio change event
    $('.package-radio').on('change', function() {
        if ($(this).is(':checked')) {
            const packageId = $(this).val();
            selectPackage(packageId);
        }
    });
    
    // Procedure checkbox change event
    $('.procedure-checkbox').on('change', function() {
        calculateTotal();
    });
    
    // Save button click event
    $('#saveButton').on('click', function() {
        showConfirmation();
    });
    
    // Confirm save button
    $('#confirmSave').on('click', function() {
        // Update hidden financing type field
        const selectedFinancing = $('.financing-radio:checked').val();
        
        // Add financing type to the form
        const hiddenField = $('<input>').attr({
            type: 'hidden',
            name: 'jenis_pembiayaan',
            value: selectedFinancing
        });
        
        $('#formPemeriksaan').append(hiddenField);
        $('#formPemeriksaan').submit();
    });
    
    // Tab switching behavior
    $('#myTab a').on('click', function(e) {
        e.preventDefault();
        $(this).tab('show');
        
        // When switching to package tab, uncheck all individual procedures
        if ($(this).attr('href') === '#paket') {
            $('.procedure-checkbox').prop('checked', false);
        }
        // When switching to non-paket tab, uncheck all packages
        else if ($(this).attr('href') === '#nonpaket') {
            $('.package-radio').prop('checked', false);
            $('.package-option').removeClass('selected');
        }
        
        calculateTotal();
    });
    
    // Search functionality
    $('#searchProcedure').on('input', function() {
        const searchTerm = $(this).val().toLowerCase();
        
        $('.procedure-item').each(function() {
            const procedureName = $(this).data('name');
            if (procedureName.includes(searchTerm)) {
                $(this).show();
            } else {
                $(this).hide();
            }
        });
    });
    
    // Form submission validation
    $('#formPemeriksaan').on('submit', function(e) {
        const selectedPackage = $('.package-radio:checked').length > 0;
        const selectedProcedures = $('.procedure-checkbox:checked').length > 0;
        
        if (!selectedPackage && !selectedProcedures) {
            e.preventDefault();
            alert('Pilih minimal satu paket atau pemeriksaan non paket!');
            return false;
        }
        
        return true;
    });
    
    // Initialize package selection UI
    $('.package-radio:checked').each(function() {
        $(this).closest('.package-option').addClass('selected');
    });
    
    // Initialize financing selection UI
    $('.financing-radio:checked').each(function() {
        $(this).closest('.financing-option').addClass('selected');
    });
});

// Store current procedures data
const currentProcedures = <?= json_encode($current_procedures) ?>;
const currentTotal = <?= $registrasi['total_harga'] ?>;
const allProcedures = <?= json_encode($tindakan_list) ?>;
const allPackages = <?= json_encode($paket_list) ?>;

function selectFinancing(financingType) {
    // Uncheck all financing radios
    $('.financing-radio').prop('checked', false);
    // Check selected financing
    $('#financing_' + financingType).prop('checked', true);
    
    // Update UI
    $('.financing-option').removeClass('selected');
    $('#financing_' + financingType).closest('.financing-option').addClass('selected');
}

function selectPackage(packageId) {
    // Uncheck all package radios
    $('.package-radio').prop('checked', false);
    // Check selected package
    $('#paket_' + packageId).prop('checked', true);
    
    // Uncheck all individual procedures
    $('.procedure-checkbox').prop('checked', false);
    
    // Update UI
    $('.package-option').removeClass('selected');
    $('#paket_' + packageId).closest('.package-option').addClass('selected');
    
    // Calculate total
    calculateTotal();
}

function calculateTotal() {
    let total = 0;
    let selectedProcedures = [];
    
    // Check if package is selected
    const selectedPackage = $('.package-radio:checked');
    if (selectedPackage.length > 0) {
        // Get package price from data attribute
        const packageOption = selectedPackage.closest('.package-option');
        const packagePrice = parseInt(packageOption.data('package-price')) || 0;
        total = packagePrice;
        
        // Get package procedures
        const packageId = selectedPackage.val();
        if (allPackages[packageId]) {
            // In a real implementation, you would fetch package details via AJAX
            // For now, we'll use package name
            selectedProcedures = [{
                nama_tindakan: allPackages[packageId].nama_paket,
                harga: allPackages[packageId].harga
            }];
        }
    } else {
        // Calculate from individual procedures
        $('.procedure-checkbox:checked').each(function() {
            const procedureId = $(this).val();
            const procedureItem = $(this).closest('.procedure-item');
            const price = parseInt(procedureItem.data('price')) || 0;
            total += price;
            
            if (allProcedures[procedureId]) {
                selectedProcedures.push({
                    nama_tindakan: allProcedures[procedureId].nama_tindakan,
                    harga: allProcedures[procedureId].harga
                });
            }
        });
    }
    
    $('#totalHarga').text('Rp ' + formatNumber(total));
    
    return { total, selectedProcedures };
}

function formatNumber(num) {
    return num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ".");
}

function showConfirmation() {
    const { total: newTotal, selectedProcedures: newProcedures } = calculateTotal();
    
    // Get selected financing type
    const selectedFinancing = $('.financing-radio:checked').val();
    const financingText = selectedFinancing === 'Mandiri' ? 'Mandiri (Pembayaran Pribadi)' : 'Perusahaan (Ditanggung Perusahaan)';
    
    // Populate old procedures
    const oldProceduresList = $('#oldProceduresList');
    oldProceduresList.empty();
    
    if (currentProcedures.length > 0) {
        currentProcedures.forEach(proc => {
            oldProceduresList.append(`
                <div class="procedure-comparison-item">
                    <span>${proc.nama_tindakan}</span>
                    <span class="text-danger">Rp ${formatNumber(proc.harga)}</span>
                </div>
            `);
        });
    } else {
        oldProceduresList.append('<div class="text-center text-muted">Tidak ada pemeriksaan</div>');
    }
    
    // Populate new procedures
    const newProceduresList = $('#newProceduresList');
    newProceduresList.empty();
    
    if (newProcedures.length > 0) {
        newProcedures.forEach(proc => {
            newProceduresList.append(`
                <div class="procedure-comparison-item">
                    <span>${proc.nama_tindakan}</span>
                    <span class="text-success">Rp ${formatNumber(proc.harga)}</span>
                </div>
            `);
        });
    } else {
        newProceduresList.append('<div class="text-center text-muted">Tidak ada pemeriksaan</div>');
    }
    
    // Update totals
    $('#oldTotalPrice').text('Rp ' + formatNumber(currentTotal));
    $('#newTotalPrice').text('Rp ' + formatNumber(newTotal));
    
    // Calculate and display price difference
    const difference = newTotal - currentTotal;
    const priceDiffElement = $('#priceDiffAmount');
    const priceDiffBadge = $('#priceDiffBadge');
    
    priceDiffElement.text('Rp ' + formatNumber(Math.abs(difference)));
    
    if (difference > 0) {
        priceDiffElement.addClass('text-danger');
        priceDiffBadge.html('<i class="fas fa-arrow-up mr-1"></i>Naik').removeClass().addClass('badge badge-danger');
    } else if (difference < 0) {
        priceDiffElement.addClass('text-success');
        priceDiffBadge.html('<i class="fas fa-arrow-down mr-1"></i>Turun').removeClass().addClass('badge badge-success');
    } else {
        priceDiffElement.addClass('text-muted');
        priceDiffBadge.html('<i class="fas fa-equals mr-1"></i>Sama').removeClass().addClass('badge badge-secondary');
    }
    
    // Add financing type information to modal
    const modalBody = $('.modal-body');
    if (!$('#financingInfo').length) {
        modalBody.append(`
            <div class="alert alert-info" id="financingInfo">
                <i class="fas fa-info-circle mr-2"></i>
                <strong>Jenis Pembiayaan:</strong> <span id="selectedFinancingType">${financingText}</span>
            </div>
        `);
    } else {
        $('#selectedFinancingType').text(financingText);
    }
    
    // Show modal
    $('#confirmModal').modal('show');
}
</script>
</body>
</html>
