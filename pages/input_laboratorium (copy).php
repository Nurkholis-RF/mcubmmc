<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

 $username = $_SESSION['user'];
 $title = "Input Hasil Laboratorium";
 $notif = '';

// Pastikan user_id ada di session, jika tidak cari dari database
if (!isset($_SESSION['user_id'])) {
    include '../conf/koneksi.php';
    $stmt = $koneksi->prepare("SELECT id FROM users WHERE username = ?");
    $stmt->bind_param('s', $username);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $_SESSION['user_id'] = $row['id'];
        $user_id = $row['id'];
    } else {
        // Fallback jika tidak ditemukan
        $user_id = 0;
    }
    $stmt->close();
} else {
    $user_id = $_SESSION['user_id'];
}

include 'header.php';
include '../conf/koneksi.php';

// Handle form submission for new examination type
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_new_type'])) {
    $new_type = trim($_POST['new_type_name'] ?? '');
    
    if (!empty($new_type)) {
        try {
            // Check if type already exists
            $stmt = $koneksi->prepare("SELECT COUNT(*) FROM template_laboratorium WHERE jenis_pemeriksaan = ?");
            $stmt->bind_param('s', $new_type);
            $stmt->execute();
            $stmt->bind_result($count);
            $stmt->fetch();
            $stmt->close();
            
            if ($count == 0) {
                // Insert new type with a default parameter
                $default_param = "Parameter " . $new_type;
                $default_nilai_rujukan = "Silakan sesuaikan";
                $default_satuan = "-";
                
                $stmt = $koneksi->prepare("INSERT INTO template_laboratorium 
                    (jenis_pemeriksaan, parameter, nilai_rujukan, satuan) 
                    VALUES (?, ?, ?, ?)");
                $stmt->bind_param('ssss', $new_type, $default_param, $default_nilai_rujukan, $default_satuan);
                
                if ($stmt->execute()) {
                    $_SESSION['success_message'] = 'Jenis pemeriksaan baru berhasil ditambahkan';
                    header("Location: ".$_SERVER['PHP_SELF']);
                    exit;
                } else {
                    throw new Exception("Error adding new type: " . $stmt->error);
                }
                $stmt->close();
            } else {
                $notif = '<div class="alert alert-warning">Jenis pemeriksaan sudah ada</div>';
            }
        } catch (Exception $e) {
            error_log("Error adding new type: " . $e->getMessage());
            $notif = '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
        }
    } else {
        $notif = '<div class="alert alert-warning">Nama jenis pemeriksaan tidak boleh kosong</div>';
    }
}

// Handle form submission for lab results
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_hasil'])) {
    $registrasi_mcu_id = $_POST['registrasi_mcu_id'] ?? null;
    $no_rekam_medis = $_POST['no_rekam_medis'] ?? '';
    $nama_pasien = $_POST['nama_pasien'] ?? '';
    $tanggal_periksa = $_POST['tanggal_periksa'] ?? date('Y-m-d');
    $saran = $_POST['saran'] ?? '';
    $catatan = $_POST['catatan'] ?? '';
    $petugas_input = $_POST['petugas_input'] ?? ''; // Ini akan menyimpan NIK petugas
    $jenis_pemeriksaan_list = $_POST['jenis_pemeriksaan'] ?? [];
    $hasil = $_POST['hasil'] ?? [];
    
    try {
        // Begin transaction
        $koneksi->begin_transaction();
        
        // Check if there's an existing record for this patient
        $stmt_check = $koneksi->prepare("SELECT id FROM hasil_laboratorium WHERE no_rekam_medis = ?");
        $stmt_check->bind_param('s', $no_rekam_medis);
        $stmt_check->execute();
        $result_check = $stmt_check->get_result();
        $existing_record = $result_check->fetch_assoc();
        $stmt_check->close();
        
        if ($existing_record) {
            // Update existing record
            $stmt_update = $koneksi->prepare("UPDATE hasil_laboratorium 
                                            SET registrasi_mcu_id = ?, nama_pasien = ?, tanggal_periksa = ?, saran = ?, catatan = ?, petugas_input = ?
                                            WHERE id = ?");
            $stmt_update->bind_param('isssssi', $registrasi_mcu_id, $nama_pasien, $tanggal_periksa, $saran, $catatan, $petugas_input, $existing_record['id']);
            
            if (!$stmt_update->execute()) {
                throw new Exception("Error updating record: " . $stmt_update->error);
            }
            
            $hasil_id = $existing_record['id'];
            
            // Delete existing examination types to replace with new ones
            $koneksi->query("DELETE FROM hasil_laboratorium_jenis WHERE hasil_id = $hasil_id");
        } else {
            // Create new record - TAMBAHAN: petugas_input disimpan sebagai varchar (NIK)
            $stmt_header = $koneksi->prepare("INSERT INTO hasil_laboratorium 
                (registrasi_mcu_id, no_rekam_medis, nama_pasien, tanggal_periksa, catatan, petugas_input) 
                VALUES (?, ?, ?, ?, ?, ?)");
            $stmt_header->bind_param('isssss', $registrasi_mcu_id, $no_rekam_medis, $nama_pasien, $tanggal_periksa, $catatan, $petugas_input);
            
            if (!$stmt_header->execute()) {
                throw new Exception("Error inserting header: " . $stmt_header->error);
            }
            
            $hasil_id = $koneksi->insert_id;
        }
        
        // Insert examination types and their parameters
        foreach ($jenis_pemeriksaan_list as $index => $jenis_pemeriksaan) {
            // Periksa apakah ada parameter yang dipilih untuk jenis pemeriksaan ini
            $selected_params = $_POST['hasil'][$index]['selected_params'] ?? [];
            
            if (!empty($selected_params)) {
                // Insert examination type
                $stmt_jenis = $koneksi->prepare("INSERT INTO hasil_laboratorium_jenis 
                    (hasil_id, jenis_pemeriksaan) 
                    VALUES (?, ?)");
                $stmt_jenis->bind_param('is', $hasil_id, $jenis_pemeriksaan);
                
                if (!$stmt_jenis->execute()) {
                    throw new Exception("Error inserting examination type: " . $stmt_jenis->error);
                }
                
                $jenis_id = $koneksi->insert_id;
                
                // Insert parameters for this examination type (hanya yang dipilih)
                foreach ($selected_params as $parameter) {
                    $data = $hasil[$index][$parameter] ?? [];
                    $nilai = $data['nilai'] ?? '';
                    $nilai_rujukan = $data['nilai_rujukan'] ?? '';
                    $satuan = $data['satuan'] ?? '';
                    
                    $stmt_detail = $koneksi->prepare("INSERT INTO hasil_laboratorium_detail 
                        (hasil_jenis_id, parameter, nilai, nilai_rujukan, satuan) 
                        VALUES (?, ?, ?, ?, ?)");
                    $stmt_detail->bind_param('issss', $jenis_id, $parameter, $nilai, $nilai_rujukan, $satuan);
                    
                    if (!$stmt_detail->execute()) {
                        throw new Exception("Error saving detail: " . $stmt_detail->error);
                    }
                }
            }
        }
        
        $koneksi->commit();
        $_SESSION['success_message'] = 'Hasil laboratorium berhasil disimpan';
        header("Location: ".$_SERVER['PHP_SELF']);
        exit;
    } catch (Exception $e) {
        $koneksi->rollback();
        $notif = '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
    }
}

// Handle delete request
if (isset($_GET['delete_id'])) {
    $delete_id = intval($_GET['delete_id']);
    
    try {
        $koneksi->begin_transaction();
        
        // Get jenis IDs first
        $stmt_jenis = $koneksi->prepare("SELECT id FROM hasil_laboratorium_jenis WHERE hasil_id = ?");
        $stmt_jenis->bind_param('i', $delete_id);
        $stmt_jenis->execute();
        $result_jenis = $stmt_jenis->get_result();
        $jenis_ids = [];
        while ($row = $result_jenis->fetch_assoc()) {
            $jenis_ids[] = $row['id'];
        }
        $stmt_jenis->close();
        
        // Delete details
        if (!empty($jenis_ids)) {
            $placeholders = implode(',', array_fill(0, count($jenis_ids), '?'));
            $stmt_detail = $koneksi->prepare("DELETE FROM hasil_laboratorium_detail WHERE hasil_jenis_id IN ($placeholders)");
            $types = str_repeat('i', count($jenis_ids));
            $stmt_detail->bind_param($types, ...$jenis_ids);
            $stmt_detail->execute();
            $stmt_detail->close();
        }
        
        // Delete jenis
        $stmt_jenis_delete = $koneksi->prepare("DELETE FROM hasil_laboratorium_jenis WHERE hasil_id = ?");
        $stmt_jenis_delete->bind_param('i', $delete_id);
        $stmt_jenis_delete->execute();
        $stmt_jenis_delete->close();
        
        // Delete main record
        $stmt_main = $koneksi->prepare("DELETE FROM hasil_laboratorium WHERE id = ?");
        $stmt_main->bind_param('i', $delete_id);
        $stmt_main->execute();
        $stmt_main->close();
        
        $koneksi->commit();
        $_SESSION['success_message'] = 'Data hasil laboratorium berhasil dihapus';
        header("Location: ".$_SERVER['PHP_SELF']);
        exit;
    } catch (Exception $e) {
        $koneksi->rollback();
        $notif = '<div class="alert alert-danger">Error menghapus data: ' . $e->getMessage() . '</div>';
    }
}

// Display success message if exists
if (isset($_SESSION['success_message'])) {
    $notif = '<div class="alert alert-success">'.$_SESSION['success_message'].'</div>';
    unset($_SESSION['success_message']);
}

// Get all examination types
 $jenis_pemeriksaan_list = [];
try {
    $result = $koneksi->query("SELECT DISTINCT jenis_pemeriksaan FROM template_laboratorium ORDER BY jenis_pemeriksaan");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $jenis_pemeriksaan_list[] = $row['jenis_pemeriksaan'];
        }
    }
} catch (Exception $e) {
    $notif .= '<div class="alert alert-danger">Error fetching examination types: ' . $e->getMessage() . '</div>';
}

// Get petugas list (hanya 2 petugas yang ditentukan)
 $petugas_list = [];
try {
    $result = $koneksi->query("SELECT nik, nama, jabatan FROM petugas WHERE nik IN ('240251', '240253') ORDER BY nama");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $petugas_list[] = $row;
        }
    }
} catch (Exception $e) {
    $notif .= '<div class="alert alert-danger">Error fetching petugas: ' . $e->getMessage() . '</div>';
}

// Get all results for display - grouped by patient
 $hasil_laboratorium = [];
try {
    $result = $koneksi->query("
        SELECT h.*, p.nama as nama_petugas, p.jabatan as jabatan_petugas,
        GROUP_CONCAT(DISTINCT hj.jenis_pemeriksaan ORDER BY hj.jenis_pemeriksaan SEPARATOR ', ') as semua_jenis,
        MAX(h.tanggal_periksa) as tanggal_terakhir,
        h.registrasi_mcu_id
        FROM hasil_laboratorium h
        LEFT JOIN petugas p ON h.petugas_input = p.nik
        LEFT JOIN hasil_laboratorium_jenis hj ON h.id = hj.hasil_id
        GROUP BY h.no_rekam_medis
        ORDER BY h.tanggal_periksa DESC
    ");
    
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            // Get company name for each patient
            $stmt_company = $koneksi->prepare("
                SELECT IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan 
                FROM registrasi_mcu r
                LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
                WHERE r.no_rkm_medis = ?
                ORDER BY r.tanggal DESC LIMIT 1
            ");
            
            if ($stmt_company) {
                $stmt_company->bind_param('s', $row['no_rekam_medis']);
                $stmt_company->execute();
                $company_result = $stmt_company->get_result();
                $company = $company_result->fetch_assoc();
                $stmt_company->close();
            } else {
                // Fallback ke query lama jika prepare gagal
                $company = $koneksi->query("
                    SELECT IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan 
                    FROM registrasi_mcu r
                    LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
                    WHERE r.no_rkm_medis = '{$row['no_rekam_medis']}'
                    ORDER BY r.tanggal DESC LIMIT 1
                ")->fetch_assoc();
            }
            
            $row['perusahaan'] = $company['perusahaan'];
            
            // Get all examination details for this patient
            $stmt_examinations = $koneksi->prepare("
                SELECT hj.jenis_pemeriksaan, hd.* 
                FROM hasil_laboratorium_jenis hj
                JOIN hasil_laboratorium_detail hd ON hj.id = hd.hasil_jenis_id
                WHERE hj.hasil_id IN (
                    SELECT id FROM hasil_laboratorium 
                    WHERE no_rekam_medis = ?
                )
                ORDER BY hj.jenis_pemeriksaan, hd.parameter
            ");
            
            if ($stmt_examinations) {
                $stmt_examinations->bind_param('s', $row['no_rekam_medis']);
                $stmt_examinations->execute();
                $examinations_result = $stmt_examinations->get_result();
                $examinations = $examinations_result->fetch_all(MYSQLI_ASSOC);
                $stmt_examinations->close();
            } else {
                // Fallback ke query lama jika prepare gagal
                $examinations = $koneksi->query("
                    SELECT hj.jenis_pemeriksaan, hd.* 
                    FROM hasil_laboratorium_jenis hj
                    JOIN hasil_laboratorium_detail hd ON hj.id = hd.hasil_jenis_id
                    WHERE hj.hasil_id IN (
                        SELECT id FROM hasil_laboratorium 
                        WHERE no_rekam_medis = '{$row['no_rekam_medis']}'
                    )
                    ORDER BY hj.jenis_pemeriksaan, hd.parameter
                ")->fetch_all(MYSQLI_ASSOC);
            }
            
            $row['details'] = $examinations;
            $hasil_laboratorium[] = $row;
        }
    }
} catch (Exception $e) {
    $notif .= '<div class="alert alert-danger">Error fetching results: ' . $e->getMessage() . '</div>';
}

// Get patient data from registrasi_mcu with company and lab items
 $pasien_list = [];
try {
    $result = $koneksi->query("
        SELECT r.id as registrasi_mcu_id, r.no_rkm_medis, p.nm_pasien, 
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
                WHERE t.kategori = 'Laboratorium'
            )
            OR
            EXISTS (
                SELECT 1 FROM tindakan t
                WHERE FIND_IN_SET(t.id, r.tindakan_ids)
                AND t.kategori = 'Laboratorium'
            )
        )
        AND NOT EXISTS (
            SELECT 1 FROM hasil_laboratorium hl
            WHERE hl.no_rekam_medis = r.no_rkm_medis
            AND hl.tanggal_periksa >= r.tanggal
        )
        ORDER BY r.tanggal DESC
    ");
    
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            // Get lab items requested (from package or individual)
            $lab_items = [];
            
            // If package, get lab items from package
            if ($row['paket_id']) {
                $stmt_package = $koneksi->prepare("
                    SELECT t.id, t.nama_tindakan 
                    FROM paket_detail pd
                    JOIN tindakan t ON pd.tindakan_id = t.id
                    WHERE pd.paket_id = ?
                    AND t.kategori = 'Laboratorium'
                ");
                
                if ($stmt_package) {
                    $stmt_package->bind_param('i', $row['paket_id']);
                    $stmt_package->execute();
                    $package_result = $stmt_package->get_result();
                    while ($item = $package_result->fetch_assoc()) {
                        $lab_items[] = $item['nama_tindakan'];
                    }
                    $stmt_package->close();
                } else {
                    // Fallback ke query lama jika prepare gagal
                    $package_query = $koneksi->query("
                        SELECT t.id, t.nama_tindakan 
                        FROM paket_detail pd
                        JOIN tindakan t ON pd.tindakan_id = t.id
                        WHERE pd.paket_id = {$row['paket_id']}
                        AND t.kategori = 'Laboratorium'
                    ");
                    while ($item = $package_query->fetch_assoc()) {
                        $lab_items[] = $item['nama_tindakan'];
                    }
                }
            }
            
            // If individual items, get lab items from tindakan_ids
            if ($row['tindakan_ids']) {
                $tindakan_ids = explode(',', $row['tindakan_ids']);
                if (!empty($tindakan_ids)) {
                    // Buat placeholder untuk prepared statement
                    $placeholders = implode(',', array_fill(0, count($tindakan_ids), '?'));
                    $types = str_repeat('i', count($tindakan_ids));
                    
                    $stmt_items = $koneksi->prepare("
                        SELECT id, nama_tindakan 
                        FROM tindakan 
                        WHERE id IN ($placeholders)
                        AND kategori = 'Laboratorium'
                    ");
                    
                    if ($stmt_items) {
                        $stmt_items->bind_param($types, ...$tindakan_ids);
                        $stmt_items->execute();
                        $items_result = $stmt_items->get_result();
                        while ($item = $items_result->fetch_assoc()) {
                            $lab_items[] = $item['nama_tindakan'];
                        }
                        $stmt_items->close();
                    } else {
                        // Fallback ke query lama jika prepare gagal
                        $ids = implode(',', array_map('intval', $tindakan_ids));
                        $items_query = $koneksi->query("
                            SELECT id, nama_tindakan 
                            FROM tindakan 
                            WHERE id IN ($ids)
                            AND kategori = 'Laboratorium'
                        ");
                        while ($item = $items_query->fetch_assoc()) {
                            $lab_items[] = $item['nama_tindakan'];
                        }
                    }
                }
            }
            
            $row['lab_items'] = $lab_items;
            $pasien_list[] = $row;
        }
    }
} catch (Exception $e) {
    $notif .= '<div class="alert alert-danger">Error fetching patient data: ' . $e->getMessage() . '</div>';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
    <meta http-equiv="Pragma" content="no-cache">
    <meta http-equiv="Expires" content="0">
    <title><?= htmlspecialchars($title) ?></title>
    <link href="../assets/sb-admin-2/vendor/fontawesome-free/css/all.min.css" rel="stylesheet">
    <link href="../assets/sb-admin-2/css/sb-admin-2.min.css" rel="stylesheet">
    <link href="../assets/sb-admin-2/vendor/datatables/dataTables.bootstrap4.min.css" rel="stylesheet">
    <style>
        .table-responsive { overflow-x: auto; }
        .input-form { background-color: #f8f9fa; padding: 20px; border-radius: 5px; margin-bottom: 20px; }
        .section-title { border-bottom: 2px solid #4e73df; padding-bottom: 5px; margin-bottom: 15px; }
        .parameter-row { margin-bottom: 15px; padding-bottom: 15px; border-bottom: 1px solid #eee; }
        .nav-tabs .nav-item:last-child { margin-left: auto; }
        .nav-tabs .nav-link {
            color: #6e707e;
            border-bottom: 3px solid transparent;
        }
        .nav-tabs .nav-link.active {
            color: #4e73df !important;
            font-weight: 600;
            border-bottom: 3px solid #4e73df;
            background-color: transparent;
        }
        .nav-tabs .nav-link:hover {
            color: #4e73df;
            border-bottom: 3px solid #4e73df;
        }
        .nav-tabs { border-bottom: 1px solid #dddfeb; }
        .tab-content > .tab-pane { display: none; }
        .tab-content > .active { display: block; }
        .lab-items-container {
            background: #f8f9fa;
            padding: 10px;
            border-radius: 5px;
            margin-bottom: 15px;
        }
        .lab-item {
            display: inline-block;
            background: #e9ecef;
            padding: 3px 8px;
            margin: 3px;
            border-radius: 3px;
            font-size: 0.9em;
        }
        .add-type-btn {
            margin-left: 10px;
        }
        .examination-container {
            border: 1px solid #ddd;
            border-radius: 5px;
            padding: 15px;
            margin-bottom: 20px;
            background-color: #f9f9f9;
        }
        .examination-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }
        .remove-examination {
            color: #fff !important;
            background-color: #dc3545;
            border-color: #dc3545;
            padding: 0.25rem 0.5rem;
            font-size: 0.875rem;
            line-height: 1.5;
            border-radius: 0.2rem;
        }
        .remove-examination:hover {
            background-color: #c82333;
            border-color: #bd2130;
        }
        .alert {
            transition: opacity 0.5s ease-out;
        }
        .print-header {
            text-align: center;
            margin-bottom: 20px;
        }
        .print-header h2 {
            margin-bottom: 5px;
        }
        .print-patient-info {
            margin-bottom: 20px;
        }
        .print-table {
            width: 100%;
            border-collapse: collapse;
        }
        .print-table th, .print-table td {
            border: 1px solid #000;
            padding: 8px;
        }
        .print-table th {
            background-color: #f2f2f2;
        }
        .print-footer {
            margin-top: 30px;
            text-align: right;
        }
        .print-signature {
            display: inline-block;
            width: 300px;
        }
        .saran-container {
            margin-top: 30px;
            padding: 20px;
            background-color: #f8f9fa;
            border-radius: 5px;
            border: 1px solid #ddd;
        }
        .saran-textarea {
            min-height: 150px;
            width: 100%;
            padding: 10px;
            border: 1px solid #ced4da;
            border-radius: 4px;
        }
        .select-all-container {
            padding: 10px;
            background-color: #e9ecef;
            border-radius: 4px;
            margin-bottom: 10px;
        }
        .parameter-row {
            transition: background-color 0.2s;
        }
        .parameter-row:hover {
            background-color: #f8f9fa;
        }
        .custom-control-input:checked ~ .custom-control-label::before {
            background-color: #4e73df;
            border-color: #4e73df;
        }
        .action-buttons {
            display: flex;
            gap: 5px;
        }
        .action-buttons .btn {
            padding: 0.25rem 0.5rem;
            font-size: 0.875rem;
        }
        .delete-confirm {
            color: #dc3545;
        }
        /* Style tambahan untuk modal */
        .modal-xl {
            max-width: 95%;
        }
        
        .modal-body iframe {
            width: 100%;
            height: 70vh;
            border: none;
        }
        @media print {
            .no-print {
                display: none;
            }
            body {
                padding: 20px;
            }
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
                    <h1 class="h3 mb-4 text-gray-800">Input Hasil Laboratorium</h1>
                    <?= $notif ?>

                    <ul class="nav nav-tabs mb-4" id="myTab" role="tablist">
                        <li class="nav-item">
                            <a class="nav-link active" id="input-tab" data-toggle="tab" href="#input" role="tab">
                                <i class="fas fa-edit mr-1"></i> Form Input
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" id="hasil-tab" data-toggle="tab" href="#hasil" role="tab">
                                <i class="fas fa-list mr-1"></i> Hasil
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" id="template-tab" href="template_laboratorium.php" role="tab">
                                <i class="fas fa-file-alt mr-1"></i> Template Laboratorium
                            </a>
                        </li>
                    </ul>

                    <div class="tab-content" id="myTabContent">
                        <div class="tab-pane fade show active" id="input" role="tabpanel">
                            <div class="card shadow mb-4">
                                <div class="card-header py-3 d-flex justify-content-between align-items-center">
                                    <h6 class="m-0 font-weight-bold text-primary">
                                        <i class="fas fa-edit mr-1"></i> Form Input Hasil Laboratorium
                                    </h6>
                                </div>
                                <div class="card-body">
                                    <div class="input-form">
                                        <form method="post" class="needs-validation" novalidate id="labForm">
                                            <input type="hidden" name="registrasi_mcu_id" id="registrasi_mcu_id">
                                            <div class="form-row">
                                                <div class="col-md-3 mb-3">
                                                    <label for="no_rekam_medis">No. Rekam Medis</label>
                                                    <select class="form-control" id="no_rekam_medis" name="no_rekam_medis" required>
                                                        <option value="">-- Pilih Pasien --</option>
                                                        <?php foreach ($pasien_list as $pasien): ?>
                                                            <option value="<?= htmlspecialchars($pasien['no_rkm_medis']) ?>" 
                                                                data-nama="<?= htmlspecialchars($pasien['nm_pasien']) ?>"
                                                                data-perusahaan="<?= htmlspecialchars($pasien['perusahaan']) ?>"
                                                                data-lab-items="<?= htmlspecialchars(implode(', ', $pasien['lab_items'])) ?>"
                                                                data-registrasi-mcu-id="<?= htmlspecialchars($pasien['registrasi_mcu_id']) ?>">
                                                                <?= htmlspecialchars($pasien['no_rkm_medis']) ?> - <?= htmlspecialchars($pasien['nm_pasien']) ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                    <div class="invalid-feedback">
                                                        Harap pilih pasien
                                                    </div>
                                                </div>
                                                <div class="col-md-3 mb-3">
                                                    <label for="nama_pasien">Nama Pasien</label>
                                                    <input type="text" class="form-control" id="nama_pasien" 
                                                        name="nama_pasien" required readonly>
                                                    <div class="invalid-feedback">
                                                        Harap isi nama pasien
                                                    </div>
                                                </div>
                                                <div class="col-md-3 mb-3">
                                                    <label for="perusahaan">Perusahaan</label>
                                                    <input type="text" class="form-control" id="perusahaan" readonly>
                                                </div>
                                                <div class="col-md-3 mb-3">
                                                    <label for="tanggal_periksa">Tanggal Periksa</label>
                                                    <input type="date" class="form-control" id="tanggal_periksa" 
                                                        name="tanggal_periksa" value="<?= date('Y-m-d') ?>" required>
                                                    <div class="invalid-feedback">
                                                        Harap isi tanggal periksa
                                                    </div>
                                                </div>
                                            </div>
                                            
                                            <!-- NEW: Petugas Input Field -->
                                            <div class="form-row">
                                                <div class="col-md-6 mb-3">
                                                    <label for="petugas_input">Petugas Penginput</label>
                                                    <select class="form-control" id="petugas_input" name="petugas_input" required>
                                                        <option value="">-- Pilih Petugas --</option>
                                                        <?php foreach ($petugas_list as $petugas): ?>
                                                            <option value="<?= htmlspecialchars($petugas['nik']) ?>">
                                                                <?= htmlspecialchars($petugas['nama']) ?> - <?= htmlspecialchars($petugas['jabatan']) ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                    <div class="invalid-feedback">
                                                        Harap pilih petugas penginput
                                                    </div>
                                                </div>
                                            </div>
                                            
                                            <div class="lab-items-container mb-3">
                                                <label>Item Laboratorium yang Diminta:</label>
                                                <div id="lab_items_display"></div>
                                            </div>
                                            
                                            <div id="examinations-container">
                                                <!-- Examination sections will be added here -->
                                            </div>
                                            
                                            <div class="form-group">
                                                <button type="button" id="add-examination" class="btn btn-secondary">
                                                    <i class="fas fa-plus mr-1"></i> Tambah Jenis Pemeriksaan
                                                </button>
                                            </div>
                                            
                                            <!-- Saran Section -->
                                            <div class="saran-container">
                                                <h5 class="font-weight-bold">Catatan</h5>
                                                <textarea class="saran-textarea" id="catatan" name="catatan" 
                                                    placeholder="Masukkan Catatan atau rekomendasi berdasarkan hasil pemeriksaan"></textarea>
                                            </div>
                                            
                                            <div class="text-right mt-4">
                                                <button type="submit" name="submit_hasil" class="btn btn-primary">
                                                    <i class="fas fa-save mr-1"></i> Simpan Hasil
                                                </button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="tab-pane fade" id="hasil" role="tabpanel">
                            <div class="card shadow mb-4">
                                <div class="card-header py-3 d-flex justify-content-between align-items-center">
                                    <h6 class="m-0 font-weight-bold text-primary">
                                        <i class="fas fa-list mr-1"></i> Data Hasil Laboratorium
                                    </h6>
                                    <div>
                                        <button id="refreshBtn" class="btn btn-sm btn-success">
                                            <i class="fas fa-sync-alt mr-1"></i> Refresh
                                        </button>
                                    </div>
                                </div>
                                <div class="card-body">
                                    <div class="table-responsive">
                                        <table class="table table-bordered" id="dataTable" width="100%" cellspacing="0">
                                            <thead class="thead-dark">
                                                <tr>
                                                    <th width="5%">No</th>
                                                    <th width="12%">No. RM</th>
                                                    <th width="18%">Nama Pasien</th>
                                                    <th width="15%">Perusahaan</th>
                                                    <th width="20%">Jenis Pemeriksaan</th>
                                                    <th width="10%">Tanggal Periksa</th>
                                                    <th width="15%">Petugas</th>
                                                    <th width="5%">Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($hasil_laboratorium as $index => $hasil): ?>
                                                <tr>
                                                    <td><?= $index + 1 ?></td>
                                                    <td><?= htmlspecialchars($hasil['no_rekam_medis']) ?></td>
                                                    <td><?= htmlspecialchars($hasil['nama_pasien']) ?></td>
                                                    <td><?= htmlspecialchars($hasil['perusahaan']) ?></td>
                                                    <td><?= htmlspecialchars($hasil['semua_jenis']) ?></td>
                                                    <td><?= date('d/m/Y', strtotime($hasil['tanggal_terakhir'])) ?></td>
                                                    <td><?= htmlspecialchars($hasil['nama_petugas'] ?? '-') ?></td>
                                                    <td class="text-center">
                                                        <div class="action-buttons">
                                                            <!-- Tombol Detail yang dimodifikasi -->
                                                            <button class="btn btn-sm btn-info btn-detail" 
                                                                data-toggle="modal" data-target="#detailModal"
                                                                data-registrasi-mcu-id="<?= $hasil['registrasi_mcu_id'] ?>"
                                                                data-no-rkm-medis="<?= htmlspecialchars($hasil['no_rekam_medis']) ?>"
                                                                data-nama="<?= htmlspecialchars($hasil['nama_pasien']) ?>">
                                                                <i class="fas fa-eye"></i>
                                                            </button>
                                                            <a href="cetak_hasil_lab.php?registrasi_mcu_id=<?= $hasil['registrasi_mcu_id'] ?>" class="btn btn-sm btn-success" target="_blank">
                                                                <i class="fas fa-print"></i>
                                                            </a>
                                                            <a href="edit_hasil_lab.php?registrasi_mcu_id=<?= $hasil['registrasi_mcu_id'] ?>" class="btn btn-sm btn-warning">
                                                                <i class="fas fa-edit"></i>
                                                            </a>
                                                            <button class="btn btn-sm btn-danger delete-btn" data-id="<?= $hasil['id'] ?>" data-nama="<?= htmlspecialchars($hasil['nama_pasien']) ?>">
                                                                <i class="fas fa-trash"></i>
                                                            </button>
                                                        </div>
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
            <?php include 'footer.php'; ?>
        </div>
    </div>

    <!-- New Type Modal -->
    <div class="modal fade" id="newTypeModal" tabindex="-1" role="dialog" aria-labelledby="newTypeModalLabel" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="newTypeModalLabel">Tambah Jenis Pemeriksaan Baru</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <form method="post">
                    <div class="modal-body">
                        <div class="form-group">
                            <label for="new_type_name">Nama Jenis Pemeriksaan</label>
                            <input type="text" class="form-control" id="new_type_name" name="new_type_name" required>
                            <div class="invalid-feedback">Harap isi nama jenis pemeriksaan</div>
                            <small class="form-text text-muted">Masukkan nama jenis pemeriksaan baru</small>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button>
                        <button type="submit" name="submit_new_type" class="btn btn-primary">Simpan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Detail Modal yang dimodifikasi -->
    <div class="modal fade" id="detailModal" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-xl" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Detail Hasil Laboratorium</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body p-0" style="height: 80vh; overflow-y: auto;">
                    <!-- Konten akan dimuat melalui AJAX -->
                    <div id="detailContent" class="text-center p-4">
                        <div class="spinner-border text-primary" role="status">
                            <span class="sr-only">Loading...</span>
                        </div>
                        <p class="mt-2">Memuat data...</p>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Tutup</button>
                    <a href="#" class="btn btn-primary" id="printDetailBtn" target="_blank">
                        <i class="fas fa-print"></i> Cetak
                    </a>
                </div>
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
                    <p>Apakah Anda yakin ingin menghapus hasil laboratorium untuk pasien: <span id="delete_patient_name" class="font-weight-bold"></span>?</p>
                    <p class="delete-confirm">Tindakan ini tidak dapat dibatalkan.</p>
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
    <script src="../assets/sb-admin-2/vendor/datatables/jquery.dataTables.min.js"></script>
    <script src="../assets/sb-admin-2/vendor/datatables/dataTables.bootstrap4.min.js"></script>
    <script>
    $(document).ready(function() {
        // Initialize DataTable
        $('#dataTable').DataTable({
            "language": {
                "url": "//cdn.datatables.net/plug-ins/1.10.20/i18n/Indonesian.json"
            }
        });

        // Auto-dismiss alerts after 5 seconds
        setTimeout(function() {
            $('.alert').fadeTo(500, 0).slideUp(500, function() {
                $(this).remove(); 
            });
        }, 5000);

        // Prevent form resubmission
        if (window.history.replaceState) {
            window.history.replaceState(null, null, window.location.href);
        }

        // Prevent form submission on Enter key
        $('#labForm').on('keyup keypress', function(e) {
            var keyCode = e.keyCode || e.which;
            if (keyCode === 13) {
                e.preventDefault();
                return false;
            }
        });

        // Handle form submission only when submit button is clicked
        $('#labForm').submit(function(e) {
            // Validasi form sebelum submit
            if (this.checkValidity() === false) {
                e.preventDefault();
                e.stopPropagation();
                $(this).addClass('was-validated');
                return false;
            }
            
            // Validasi tambahan: pastikan setidaknya satu parameter dipilih per jenis pemeriksaan
            var isValid = true;
            $('.examination-container').each(function() {
                var hasSelectedParam = $(this).find('.param-checkbox:checked').length > 0;
                var jenisPemeriksaan = $(this).find('.examination-type').val();
                
                if (jenisPemeriksaan && !hasSelectedParam) {
                    isValid = false;
                    $(this).find('.select-all-container').after('<div class="alert alert-warning mt-2">Pilih setidaknya satu parameter</div>');
                }
            });
            
            if (!isValid) {
                e.preventDefault();
                alert('Setiap jenis pemeriksaan harus memiliki setidaknya satu parameter yang dipilih');
                return false;
            }
            
            // Jika valid, lanjutkan dengan submit
            return true;
        });

        // Auto-fill patient data when medical record number is selected
        $('#no_rekam_medis').change(function() {
            var selectedOption = $(this).find('option:selected');
            if (selectedOption.val()) {
                var patientName = selectedOption.data('nama');
                var company = selectedOption.data('perusahaan');
                var labItems = selectedOption.data('lab-items');
                var registrasiMcuId = selectedOption.data('registrasi-mcu-id');
                
                $('#nama_pasien').val(patientName);
                $('#perusahaan').val(company);
                $('#registrasi_mcu_id').val(registrasiMcuId);
                
                // Display lab items
                if (labItems) {
                    var itemsArray = labItems.split(', ');
                    var itemsHtml = '';
                    itemsArray.forEach(function(item) {
                        itemsHtml += '<span class="lab-item">' + item + '</span>';
                    });
                    $('#lab_items_display').html(itemsHtml);
                } else {
                    $('#lab_items_display').html('<span class="text-muted">Tidak ada item laboratorium</span>');
                }
            } else {
                $('#nama_pasien').val('');
                $('#perusahaan').val('');
                $('#registrasi_mcu_id').val('');
                $('#lab_items_display').html('');
            }
        });

        // Examination counter
        var examinationCounter = 0;
        
        // Add new examination section
        $('#add-examination').click(function() {
            addExaminationSection();
        });
        
        // Function to add examination section
        function addExaminationSection() {
            var examinationId = examinationCounter++;
            var examinationHtml = `
                <div class="examination-container" id="examination-${examinationId}">
                    <div class="examination-header">
                        <h5>Jenis Pemeriksaan #${examinationId + 1}</h5>
                        <button type="button" class="btn btn-sm remove-examination" data-id="${examinationId}">
                            <i class="fas fa-times"></i> Hapus
                        </button>
                    </div>
                    <div class="form-group">
                        <label>Jenis Pemeriksaan</label>
                        <select class="form-control examination-type" name="jenis_pemeriksaan[${examinationId}]" required>
                            <option value="">-- Pilih Jenis Pemeriksaan --</option>
                            <?php foreach ($jenis_pemeriksaan_list as $jenis): ?>
                                <option value="<?= htmlspecialchars($jenis) ?>"><?= htmlspecialchars($jenis) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback">
                            Harap pilih jenis pemeriksaan
                        </div>
                    </div>
                    <div id="parameter-container-${examinationId}">
                        <div class="text-center py-4">
                            <p class="text-muted">Pilih jenis pemeriksaan terlebih dahulu untuk menampilkan parameter</p>
                        </div>
                    </div>
                </div>
            `;
            
            $('#examinations-container').append(examinationHtml);
            
            // Initialize select change event for new examination
            $(`#examination-${examinationId} .examination-type`).change(function() {
                var jenis = $(this).val();
                var containerId = $(this).closest('.examination-container').attr('id');
                var examinationIndex = containerId.split('-')[1];
                
                if (jenis) {
                    $.ajax({
                        url: 'get_parameters.php',
                        type: 'GET',
                        data: { 
                            jenis_pemeriksaan: jenis,
                            examination_index: examinationIndex 
                        },
                        success: function(response) {
                            $(`#parameter-container-${examinationIndex}`).html(response);
                        },
                        error: function() {
                            $(`#parameter-container-${examinationIndex}`).html('<div class="alert alert-danger">Gagal memuat parameter</div>');
                        }
                    });
                } else {
                    $(`#parameter-container-${examinationIndex}`).html('<div class="text-center py-4"><p class="text-muted">Pilih jenis pemeriksaan terlebih dahulu untuk menampilkan parameter</p></div>');
                }
            });
        }
        
        // Remove examination section
        $(document).on('click', '.remove-examination', function() {
            var examinationId = $(this).data('id');
            $(`#examination-${examinationId}`).remove();
            
            // Renumber remaining examinations
            $('.examination-container').each(function(index) {
                $(this).find('h5').text('Jenis Pemeriksaan #' + (index + 1));
            });
        });
        
        // Enable/disable input based on checkbox
        $(document).on('change', '.param-checkbox', function() {
            var isChecked = $(this).is(':checked');
            var container = $(this).closest('.parameter-row');
            container.find('.param-value').prop('disabled', !isChecked);
            
            if (isChecked) {
                container.find('.param-value').prop('required', true);
            } else {
                container.find('.param-value').prop('required', false);
            }
        });

        // Select all parameters in a section
        $(document).on('change', '.select-all-params', function() {
            var isChecked = $(this).is(':checked');
            var container = $(this).closest('.examination-container');
            
            container.find('.param-checkbox').prop('checked', isChecked).trigger('change');
        });
        
        // Add first examination section by default
        addExaminationSection();

        // Detail button handler yang dimodifikasi
        $(document).on('click', '.btn-detail', function() {
            var registrasiMcuId = $(this).data('registrasi-mcu-id');
            var noRkmMedis = $(this).data('no-rkm-medis');
            var namaPasien = $(this).data('nama');
            
            // Set judul modal
            $('#detailModal .modal-title').text('Detail Hasil Laboratorium - ' + namaPasien);
            
            // Set link cetak
            $('#printDetailBtn').attr('href', 'detail_laboratorium.php?registrasi_mcu_id=' + registrasiMcuId + '&no_rkm_medis=' + noRkmMedis);
            
            // Tampilkan loading
            $('#detailContent').html(`
                <div class="text-center p-4">
                    <div class="spinner-border text-primary" role="status">
                        <span class="sr-only">Loading...</span>
                    </div>
                    <p class="mt-2">Memuat data...</p>
                </div>
            `);
            
            // Muat konten detail melalui AJAX
            $.ajax({
                url: 'detail_laboratorium.php',
                type: 'GET',
                data: { 
                    registrasi_mcu_id: registrasiMcuId,
                    no_rkm_medis: noRkmMedis
                },
                success: function(response) {
                    $('#detailContent').html(response);
                },
                error: function() {
                    $('#detailContent').html(`
                        <div class="alert alert-danger m-4">
                            <i class="fas fa-exclamation-triangle mr-2"></i>
                            Gagal memuat data hasil laboratorium. Silakan coba lagi.
                        </div>
                    `);
                }
            });
        });

        // Delete button handler
        $(document).on('click', '.delete-btn', function() {
            var id = $(this).data('id');
            var nama = $(this).data('nama');
            
            $('#delete_patient_name').text(nama);
            $('#confirmDelete').attr('href', '?delete_id=' + id);
            $('#deleteModal').modal('show');
        });

        // Refresh button handler
        $('#refreshBtn').click(function() {
            location.reload();
        });
    });
    </script>
</body>
</html>
