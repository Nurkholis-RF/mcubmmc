<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

$username = $_SESSION['user'];
$title = "Input Audiometri";
$notif = '';

include 'header.php';
include '../conf/koneksi.php';

$frekuensi = [250, 500, 1000, 2000, 4000, 6000, 8000];
$frekuensi_bc = [250, 500, 1000, 2000, 4000];

// Handle delete action
if (isset($_GET['delete_id'])) {
    $delete_id = $_GET['delete_id'];
    
    try {
        $stmt = $koneksi->prepare("DELETE FROM audiometri WHERE id = ?");
        $stmt->bind_param('i', $delete_id);
        
        if ($stmt->execute()) {
            $_SESSION['success_message'] = 'Data hasil audiometri berhasil dihapus';
            header("Location: ".$_SERVER['PHP_SELF']);
            exit;
        } else {
            throw new Exception("Error deleting record: " . $stmt->error);
        }
    } catch (Exception $e) {
        $notif = '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
    }
}

// Handle form submission for editing audiometri result
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_edit'])) {
    $edit_id = $_POST['edit_id'];
    $no_rkm_medis = $_POST['no_rkm_medis'] ?? '';
    $tanggal_periksa = $_POST['tanggal_periksa'] ?? '';
    $hasil_diagnosa = $_POST['hasil_diagnosa'] ?? '';
    
    try {
        // Prepare update statement
        $stmt = $koneksi->prepare("UPDATE audiometri 
            SET no_rkm_medis = ?, 
                tanggal_periksa = ?, 
                hasil_diagnosa = ?,
                kanan_250 = ?, kanan_500 = ?, kanan_1000 = ?, kanan_2000 = ?, kanan_4000 = ?, kanan_6000 = ?, kanan_8000 = ?,
                kiri_250 = ?, kiri_500 = ?, kiri_1000 = ?, kiri_2000 = ?, kiri_4000 = ?, kiri_6000 = ?, kiri_8000 = ?,
                bc_kanan_250 = ?, bc_kanan_500 = ?, bc_kanan_1000 = ?, bc_kanan_2000 = ?, bc_kanan_4000 = ?,
                bc_kiri_250 = ?, bc_kiri_500 = ?, bc_kiri_1000 = ?, bc_kiri_2000 = ?, bc_kiri_4000 = ?
            WHERE id = ?");
        
        // Process AC values
        $kanan = []; $kiri = [];
        foreach ($frekuensi as $hz) {
            $kanan[] = (int)($_POST["kanan_$hz"] ?? 0);
            $kiri[] = (int)($_POST["kiri_$hz"] ?? 0);
        }
        
        // Process BC values
        $bc_kanan = []; $bc_kiri = [];
        foreach ($frekuensi_bc as $hz) {
            $bc_kanan[] = (int)($_POST["bc_kanan_$hz"] ?? 0);
            $bc_kiri[] = (int)($_POST["bc_kiri_$hz"] ?? 0);
        }
        
        $params = [
            $no_rkm_medis, 
            $tanggal_periksa,
            $hasil_diagnosa,
            $kanan[0], $kanan[1], $kanan[2], $kanan[3], $kanan[4], $kanan[5], $kanan[6],
            $kiri[0], $kiri[1], $kiri[2], $kiri[3], $kiri[4], $kiri[5], $kiri[6],
            $bc_kanan[0], $bc_kanan[1], $bc_kanan[2], $bc_kanan[3], $bc_kanan[4],
            $bc_kiri[0], $bc_kiri[1], $bc_kiri[2], $bc_kiri[3], $bc_kiri[4],
            $edit_id
        ];
        
        $types = 'sss' . str_repeat('i', 24) . 'i';
        $stmt->bind_param($types, ...$params);
        
        if ($stmt->execute()) {
            $_SESSION['success_message'] = 'Hasil audiometri berhasil diperbarui';
            $_SESSION['show_results_tab'] = true;
            header("Location: ".$_SERVER['PHP_SELF']);
            exit;
        } else {
            throw new Exception("Error updating result: " . $stmt->error);
        }
    } catch (Exception $e) {
        $notif = '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
    }
}

// Handle form submission for audiometri results
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_hasil'])) {
    $no_rkm_medis = $_POST['no_rkm_medis'] ?? '';
    $tanggal_periksa = $_POST['tanggal_periksa'] ?? date('Y-m-d');
    $hasil_diagnosa = $_POST['hasil_diagnosa'] ?? '';
    
    try {
        // Get registrasi_mcu_id
        $registrasi_mcu_id = 0;
        $res = $koneksi->query("SELECT id FROM registrasi_mcu WHERE no_rkm_medis = '$no_rkm_medis' ORDER BY tanggal DESC LIMIT 1");
        if ($res && $res->num_rows > 0) {
            $row = $res->fetch_assoc();
            $registrasi_mcu_id = $row['id'];
        }
        
        // Insert into audiometri table
        $stmt = $koneksi->prepare("INSERT INTO audiometri (
            no_rkm_medis, registrasi_mcu_id, tanggal_periksa, hasil_diagnosa,
            kanan_250, kanan_500, kanan_1000, kanan_2000, kanan_4000, kanan_6000, kanan_8000,
            kiri_250, kiri_500, kiri_1000, kiri_2000, kiri_4000, kiri_6000, kiri_8000,
            bc_kanan_250, bc_kanan_500, bc_kanan_1000, bc_kanan_2000, bc_kanan_4000,
            bc_kiri_250, bc_kiri_500, bc_kiri_1000, bc_kiri_2000, bc_kiri_4000
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        
        // Process AC values
        $kanan = []; $kiri = [];
        foreach ($frekuensi as $hz) {
            $kanan[] = (int)($_POST["kanan_$hz"] ?? 0);
            $kiri[] = (int)($_POST["kiri_$hz"] ?? 0);
        }
        
        // Process BC values
        $bc_kanan = []; $bc_kiri = [];
        foreach ($frekuensi_bc as $hz) {
            $bc_kanan[] = (int)($_POST["bc_kanan_$hz"] ?? 0);
            $bc_kiri[] = (int)($_POST["bc_kiri_$hz"] ?? 0);
        }
        
        $params = [
            $no_rkm_medis, 
            $registrasi_mcu_id,
            $tanggal_periksa,
            $hasil_diagnosa,
            $kanan[0], $kanan[1], $kanan[2], $kanan[3], $kanan[4], $kanan[5], $kanan[6],
            $kiri[0], $kiri[1], $kiri[2], $kiri[3], $kiri[4], $kiri[5], $kiri[6],
            $bc_kanan[0], $bc_kanan[1], $bc_kanan[2], $bc_kanan[3], $bc_kanan[4],
            $bc_kiri[0], $bc_kiri[1], $bc_kiri[2], $bc_kiri[3], $bc_kiri[4]
        ];
        
        $types = 'siss' . str_repeat('i', 24);
        $stmt->bind_param($types, ...$params);
        
        if ($stmt->execute()) {
            $_SESSION['success_message'] = 'Hasil audiometri berhasil disimpan';
            $_SESSION['show_results_tab'] = true;
            header("Location: ".$_SERVER['PHP_SELF']);
            exit;
        } else {
            throw new Exception("Error saving result: " . $stmt->error);
        }
    } catch (Exception $e) {
        $notif = '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
    }
}

// Display success message if exists
if (isset($_SESSION['success_message'])) {
    $notif = '<div class="alert alert-success">'.$_SESSION['success_message'].'</div>';
    unset($_SESSION['success_message']);
}

// Get all audiometri results for display
$hasil_audiometri = [];
try {
    $result = $koneksi->query("SELECT a.*, p.nm_pasien, p.no_ktp,
                              IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
                              FROM audiometri a
                              JOIN pasien p ON a.no_rkm_medis = p.no_rkm_medis
                              JOIN registrasi_mcu rm ON a.registrasi_mcu_id = rm.id
                              LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
                              ORDER BY a.tanggal_periksa DESC");
    if ($result) {
        $hasil_audiometri = $result->fetch_all(MYSQLI_ASSOC);
    }
} catch (Exception $e) {
    $notif .= '<div class="alert alert-danger">Error fetching results: ' . $e->getMessage() . '</div>';
}

// Get patients who need audiometri examination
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
                WHERE t.nama_tindakan LIKE '%Audiometri%' OR t.nama_tindakan LIKE '%Pendengaran%'
            )
            OR
            EXISTS (
                SELECT 1 FROM tindakan t
                WHERE FIND_IN_SET(t.id, r.tindakan_ids)
                AND (t.nama_tindakan LIKE '%Audiometri%' OR t.nama_tindakan LIKE '%Pendengaran%')
            )
        )
        AND NOT EXISTS (
            SELECT 1 FROM audiometri a
            WHERE a.no_rkm_medis = r.no_rkm_medis
            AND a.registrasi_mcu_id = r.id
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

// Function to generate audiometry input fields
function generateAudiometryInput($name, $currentValue = '') {
    return '<input type="number" name="'.$name.'" class="form-control audiometry-input" value="'.$currentValue.'" min="-5" max="120" step="5">';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($title) ?></title>
    <link href="../assets/sb-admin-2/vendor/fontawesome-free/css/all.min.css" rel="stylesheet">
    <link href="../assets/sb-admin-2/css/sb-admin-2.min.css" rel="stylesheet">
    <link href="../assets/sb-admin-2/vendor/datatables/dataTables.bootstrap4.min.css" rel="stylesheet">
    <style>
        .table-responsive { overflow-x: auto; }
        .company-column { max-width: 150px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .action-buttons .btn {
            margin-right: 5px;
        }
        .action-buttons .btn:last-child {
            margin-right: 0;
        }
        .status-badge {
            font-size: 0.8rem;
            padding: 0.35em 0.65em;
        }
        .audiometry-input { width: 70px; margin: 0 auto; }
        .selected-row { background-color: #e6f7ff !important; }
    </style>
</head>
<body id="page-top">
    <div id="wrapper">
        <?php include 'sidebar.php'; ?>
        <div id="content-wrapper" class="d-flex flex-column">
            <div id="content">
                <?php include 'navbar.php'; ?>
                <div class="container-fluid">
                    <h1 class="h3 mb-4 text-gray-800">Input Hasil Audiometri</h1>
                    <?= $notif ?>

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
                            <div class="card shadow mb-4">
                                <div class="card-header py-3">
                                    <h6 class="m-0 font-weight-bold text-primary">
                                        <i class="fas fa-filter mr-1"></i> Filter Pencarian Pasien
                                    </h6>
                                </div>
                                <div class="card-body">
                                    <form method="get" class="form-inline">
                                        <div class="form-group mr-3 mb-2">
                                            <label for="tanggal_mulai" class="mr-2">Dari:</label>
                                            <input type="date" name="tanggal_mulai" class="form-control" value="<?= htmlspecialchars($tanggal_mulai) ?>">
                                        </div>
                                        <div class="form-group mr-3 mb-2">
                                            <label for="tanggal_selesai" class="mr-2">Sampai:</label>
                                            <input type="date" name="tanggal_selesai" class="form-control" value="<?= htmlspecialchars($tanggal_selesai) ?>">
                                        </div>
                                        <div class="form-group mr-3 mb-2">
                                            <label for="perusahaan" class="mr-2">Perusahaan:</label>
                                            <input type="text" name="perusahaan" class="form-control" value="<?= htmlspecialchars($perusahaan_filter) ?>">
                                        </div>
                                        <div class="form-group mr-3 mb-2">
                                            <label for="nama" class="mr-2">Nama:</label>
                                            <input type="text" name="nama" class="form-control" value="<?= htmlspecialchars($nama_filter) ?>">
                                        </div>
                                        <button type="submit" class="btn btn-primary mb-2">
                                            <i class="fas fa-search mr-1"></i> Cari
                                        </button>
                                    </form>
                                </div>
                            </div>

                            <form method="post" id="audiometriForm">
                                <div class="card shadow mb-4">
                                    <div class="card-header py-3">
                                        <h6 class="m-0 font-weight-bold text-primary">
                                            <i class="fas fa-user mr-1"></i> Pilih Pasien
                                        </h6>
                                    </div>
                                    <div class="card-body">
                                        <?php if (empty($pasien_list)): ?>
                                            <div class="alert alert-success">Tidak ada pasien yang membutuhkan input hasil audiometri</div>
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
                                            <i class="fas fa-hearing mr-1"></i> Form Audiometri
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
                                                <input type="text" class="form-control" id="nama_pasien" readonly>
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

                                        <div class="table-responsive mb-4">
                                            <table class="table table-bordered text-center">
                                                <thead class="thead-dark">
                                                    <tr>
                                                        <th colspan="<?= count($frekuensi)+1 ?>" class="bg-primary text-white">AIR CONDUCTION (dB HL)</th>
                                                    </tr>
                                                    <tr>
                                                        <th>Frekuensi (Hz)</th>
                                                        <?php foreach ($frekuensi as $hz): ?>
                                                        <th><?= $hz ?></th>
                                                        <?php endforeach; ?>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <tr>
                                                        <td>Telinga Kanan (O)</td>
                                                        <?php foreach ($frekuensi as $hz): ?>
                                                        <td><?= generateAudiometryInput("kanan_$hz") ?></td>
                                                        <?php endforeach; ?>
                                                    </tr>
                                                    <tr>
                                                        <td>Telinga Kiri (X)</td>
                                                        <?php foreach ($frekuensi as $hz): ?>
                                                        <td><?= generateAudiometryInput("kiri_$hz") ?></td>
                                                        <?php endforeach; ?>
                                                    </tr>
                                                </tbody>
                                            </table>
                                        </div>

                                        <div class="table-responsive mb-4">
                                            <table class="table table-bordered text-center">
                                                <thead class="thead-dark">
                                                    <tr>
                                                        <th colspan="<?= count($frekuensi_bc)+1 ?>" class="bg-info text-white">BONE CONDUCTION (dB HL)</th>
                                                    </tr>
                                                    <tr>
                                                        <th>Frekuensi (Hz)</th>
                                                        <?php foreach ($frekuensi_bc as $hz): ?>
                                                        <th><?= $hz ?></th>
                                                        <?php endforeach; ?>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <tr>
                                                        <td>Telinga Kanan (<)</td>
                                                        <?php foreach ($frekuensi_bc as $hz): ?>
                                                        <td><?= generateAudiometryInput("bc_kanan_$hz") ?></td>
                                                        <?php endforeach; ?>
                                                    </tr>
                                                    <tr>
                                                        <td>Telinga Kiri (>)</td>
                                                        <?php foreach ($frekuensi_bc as $hz): ?>
                                                        <td><?= generateAudiometryInput("bc_kiri_$hz") ?></td>
                                                        <?php endforeach; ?>
                                                    </tr>
                                                </tbody>
                                            </table>
                                        </div>

                                        <div class="form-group">
                                            <label>Hasil Diagnosa</label>
                                            <textarea name="hasil_diagnosa" class="form-control" rows="3"></textarea>
                                        </div>

                                        <div class="d-flex justify-content-between">
                                            <button type="submit" name="submit_hasil" class="btn btn-primary">
                                                <i class="fas fa-save mr-1"></i> Simpan
                                            </button>
                                            <button type="reset" class="btn btn-outline-secondary" id="resetForm">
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
                                    <h6 class="m-0 font-weight-bold text-primary">Data Hasil Audiometri</h6>
                                    <div>
                                        <a href="input_audiometri.php" class="btn btn-sm btn-primary">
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
                                                    <th>No. KTP</th>
                                                    <th>Perusahaan</th>
                                                    <th>Diagnosa</th>
                                                    <th>Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($hasil_audiometri as $i => $row): ?>
                                                <tr>
                                                    <td><?= $i+1 ?></td>
                                                    <td><?= date('d-m-Y', strtotime($row['tanggal_periksa'])) ?></td>
                                                    <td><?= htmlspecialchars($row['no_rkm_medis']) ?></td>
                                                    <td><?= htmlspecialchars($row['nm_pasien']) ?></td>
                                                    <td><?= htmlspecialchars($row['no_ktp']) ?></td>
                                                    <td class="company-column"><?= htmlspecialchars($row['perusahaan'] ?? '-') ?></td>
                                                    <td><?= !empty($row['hasil_diagnosa']) ? substr($row['hasil_diagnosa'], 0, 50) . (strlen($row['hasil_diagnosa']) > 50 ? '...' : '') : '-' ?></td>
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
                                                        <a href="cetak_audiometri.php?registrasi_mcu_id=<?= $row['registrasi_mcu_id'] ?>" target="_blank" class="btn btn-sm btn-success">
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
            </div>
            <?php include 'footer.php'; ?>
        </div>
    </div>

    <!-- Detail Modal -->
    <div class="modal fade" id="detailModal" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Detail Audiometri</h5>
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
                    <h5 class="modal-title">Edit Hasil Audiometri</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <form method="post" id="editForm">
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
                    <p>Apakah Anda yakin ingin menghapus hasil audiometri untuk pasien <span id="deletePatientName" class="font-weight-bold"></span>?</p>
                    <p class="text-danger">Tindakan ini tidak dapat dibatalkan!</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button>
                    <a id="deleteConfirmBtn" href="#" class="btn btn-danger">Hapus</a>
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
                url: 'detail_audiometri.php',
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
                url: 'edit_audiometri.php',
                type: 'GET',
                data: {id: id},
                success: function(response) {
                    $('#editModalContent').html(response);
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

        // Validate audiometry inputs
        $('input[type="number"][name^="kanan_"], input[type="number"][name^="kiri_"], input[type="number"][name^="bc_"]').on('change', function() {
            var value = parseInt($(this).val());
            if (isNaN(value)) {
                $(this).val('');
                return;
            }
            
            // Ensure value is between -5 and 120
            if (value < -5) $(this).val(-5);
            if (value > 120) $(this).val(120);
            
            // Round to nearest multiple of 5
            var rounded = Math.round(value / 5) * 5;
            $(this).val(rounded);
        });

        // Reset form handler
        $('#resetForm').click(function() {
            $('input[type="number"][name^="kanan_"], input[type="number"][name^="kiri_"], input[type="number"][name^="bc_"]').val('');
            $('textarea[name="hasil_diagnosa"]').val('');
            $('input[name="no_rkm_medis"]').prop('checked', false);
            $('#selected_no_rkm_medis').val('');
            $('#no_rkm_medis').val('');
            $('#nama_pasien').val('');
            $('#perusahaan').val('');
        });

        // Check if we should show results tab after redirect
        <?php if (isset($_SESSION['show_results_tab'])): ?>
            // Remove the flag
            <?php unset($_SESSION['show_results_tab']); ?>
        <?php endif; ?>
    });
    </script>
</body>
</html>
