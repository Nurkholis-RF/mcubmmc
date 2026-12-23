<?php
// =============================================================================
// BILLING MANAGEMENT - SISTEM MCU
// =============================================================================

// Start session
ob_start();
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Cek login dan role
if (!isset($_SESSION['user']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// Set judul halaman
$page_title = "Manajemen Tagihan MCU";

// Set variables untuk header.php
$admin_nama = $_SESSION['user']['nama'] ?? 'Administrator';
$user_role = $_SESSION['role'] ?? 'admin';
$role_display = ucfirst($user_role);

// Avatar berdasarkan role
$avatar_img = '../assets/sb-admin-2/img/undraw_profile.svg';
switch ($user_role) {
    case 'dokter':
        $avatar_img = '../assets/sb-admin-2/img/doctor.svg';
        break;
    case 'laborat':
    case 'radiologi':
        $avatar_img = '../assets/sb-admin-2/img/technician.svg';
        break;
    case 'perusahaan':
        $avatar_img = '../assets/sb-admin-2/img/business.svg';
        break;
    default:
        $avatar_img = '../assets/sb-admin-2/img/undraw_profile.svg';
}

// Tentukan halaman aktif untuk sidebar
$current_page = basename($_SERVER['PHP_SELF']);

// Koneksi database
include __DIR__ . '/../conf/koneksi.php';

if ($koneksi->connect_error) {
    die("Koneksi database gagal: " . $koneksi->connect_error);
}

// CSRF Protection
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Redirect Helper with Flash Messages
function redirect($url, $type = null, $message = null) {
    if ($type && $message) {
        $_SESSION['flash'] = ['type' => $type, 'message' => $message];
    }
    header("Location: $url");
    exit;
}

// Process Actions
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    // Mark individual bill as paid
    if (isset($_GET['lunas'])) {
        if (!is_numeric($_GET['lunas'])) {
            redirect('billing.php', 'danger', 'ID registrasi tidak valid');
        }
        
        $registrasi_mcu_id = (int)$_GET['lunas'];
        
        // Debug: Log ID yang akan diproses
        error_log("Processing lunas for ID: " . $registrasi_mcu_id);
        
        // Dapatkan data registrasi untuk mencari tagihan_mandiri
        $stmt_check = $koneksi->prepare("SELECT r.*, p.nm_pasien FROM registrasi_mcu r JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis WHERE r.id=? AND r.jenis_pembiayaan='Mandiri'");
        if ($stmt_check === false) {
            error_log("Prepare statement failed: " . $koneksi->error);
            redirect('billing.php', 'danger', 'Kesalahan query: ' . $koneksi->error);
        }
        $stmt_check->bind_param("i", $registrasi_mcu_id);
        $stmt_check->execute();
        $result = $stmt_check->get_result();
        $row = $result->fetch_assoc();
        
        if ($row) {
            // Periksa apakah sudah ada tagihan_mandiri untuk periode ini
            $periode = date('Y-m', strtotime($row['tanggal']));
            $stmt_existing = $koneksi->prepare("SELECT id FROM tagihan_mandiri WHERE no_rm=? AND periode_bulan=?");
            if ($stmt_existing === false) {
                error_log("Prepare statement failed: " . $koneksi->error);
                redirect('billing.php', 'danger', 'Kesalahan query: ' . $koneksi->error);
            }
            $stmt_existing->bind_param("ss", $row['no_rkm_medis'], $periode);
            $stmt_existing->execute();
            $existing_result = $stmt_existing->get_result();
            
            if ($existing_result->num_rows > 0) {
                // Update tagihan yang sudah ada
                $existing_row = $existing_result->fetch_assoc();
                $stmt_tagihan = $koneksi->prepare("UPDATE tagihan_mandiri SET status='Lunas' WHERE id=?");
                if ($stmt_tagihan === false) {
                    error_log("Prepare statement failed: " . $koneksi->error);
                    redirect('billing.php', 'danger', 'Kesalahan query: ' . $koneksi->error);
                }
                $stmt_tagihan->bind_param("i", $existing_row['id']);
                if ($stmt_tagihan->execute()) {
                    error_log("Successfully updated tagihan_mandiri for ID: " . $existing_row['id']);
                    redirect('billing.php', 'success', 'Tagihan mandiri berhasil ditandai lunas');
                } else {
                    error_log("Failed to update tagihan_mandiri: " . $stmt_tagihan->error);
                    redirect('billing.php', 'danger', 'Gagal menandai tagihan mandiri: ' . $stmt_tagihan->error);
                }
            } else {
                // Buat tagihan baru dengan status Lunas
                $stmt_tagihan = $koneksi->prepare("INSERT INTO tagihan_mandiri (nama_pasien, no_rm, periode_bulan, total, status) VALUES (?, ?, ?, ?, 'Lunas')");
                if ($stmt_tagihan === false) {
                    error_log("Prepare statement failed: " . $koneksi->error);
                    redirect('billing.php', 'danger', 'Kesalahan query: ' . $koneksi->error);
                }
                $stmt_tagihan->bind_param("sssi", $row['nm_pasien'], $row['no_rkm_medis'], $periode, $row['total_harga']);
                if ($stmt_tagihan->execute()) {
                    error_log("Successfully created new tagihan_mandiri");
                    redirect('billing.php', 'success', 'Tagihan mandiri berhasil ditandai lunas');
                } else {
                    error_log("Failed to create tagihan_mandiri: " . $stmt_tagihan->error);
                    redirect('billing.php', 'danger', 'Gagal menandai tagihan mandiri: ' . $stmt_tagihan->error);
                }
            }
        } else {
            error_log("No data found for ID: " . $registrasi_mcu_id);
            redirect('billing.php', 'danger', 'Data registrasi tidak ditemukan');
        }
    }

    // Mark company invoice as paid
    if (isset($_GET['lunas_perusahaan'])) {
        if (!is_numeric($_GET['lunas_perusahaan'])) {
            redirect('billing.php', 'danger', 'ID tagihan perusahaan tidak valid');
        }
        
        $tagihan_perusahaan_id = (int)$_GET['lunas_perusahaan'];
        
        // Update status di tagihan_perusahaan
        $stmt = $koneksi->prepare("UPDATE tagihan_perusahaan SET status='Lunas' WHERE id=?");
        if ($stmt === false) {
            error_log("Prepare statement failed: " . $koneksi->error);
            redirect('billing.php', 'danger', 'Kesalahan query: ' . $koneksi->error);
        }
        $stmt->bind_param("i", $tagihan_perusahaan_id);
        
        if ($stmt->execute()) {
            // Update status di registrasi_mcu yang terkait dengan tagihan ini
            $stmt_registrasi = $koneksi->prepare("UPDATE registrasi_mcu SET status='Lunas' WHERE tagihan_perusahaan_id=?");
            if ($stmt_registrasi === false) {
                error_log("Prepare statement failed: " . $koneksi->error);
            } else {
                $stmt_registrasi->bind_param("i", $tagihan_perusahaan_id);
                $stmt_registrasi->execute();
            }
            
            redirect('billing.php', 'success', 'Tagihan perusahaan berhasil ditandai lunas');
        } else {
            error_log("Failed to update company invoice: " . $stmt->error);
            redirect('billing.php', 'danger', 'Gagal menandai tagihan perusahaan: ' . $stmt->error);
        }
    }
}

// Create Company Invoice
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['buat_tagihan'])) {
    // CSRF Validation
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        redirect('billing.php', 'danger', 'Token keamanan tidak valid');
    }

    $perusahaan = $koneksi->real_escape_string(trim($_POST['perusahaan']));
    $periode = $koneksi->real_escape_string($_POST['periode']);

    if (empty($perusahaan) || empty($periode)) {
        redirect('billing.php', 'danger', 'Perusahaan dan periode wajib diisi');
    }

    $koneksi->begin_transaction();
    try {
        // Check if invoice already exists for this company and period
        $check_stmt = $koneksi->prepare("SELECT id FROM tagihan_perusahaan WHERE perusahaan=? AND periode_bulan=?");
        if ($check_stmt === false) {
            throw new Exception("Kesalahan query: " . $koneksi->error);
        }
        $check_stmt->bind_param("ss", $perusahaan, $periode);
        $check_stmt->execute();
        if ($check_stmt->get_result()->num_rows > 0) {
            throw new Exception("Tagihan untuk perusahaan dan periode ini sudah ada");
        }

        // Calculate total from registrasi_mcu
        $stmt = $koneksi->prepare("SELECT SUM(total_harga) AS total FROM registrasi_mcu 
                                  WHERE jenis_pembiayaan='Perusahaan' AND kode_perusahaan=? 
                                  AND status='Belum Lunas' AND tagihan_perusahaan_id IS NULL 
                                  AND DATE_FORMAT(tanggal,'%Y-%m') = ?");
        if ($stmt === false) {
            throw new Exception("Kesalahan query: " . $koneksi->error);
        }
        $stmt->bind_param("ss", $perusahaan, $periode);
        $stmt->execute();
        $result = $stmt->get_result();
        $total_data = $result->fetch_assoc();
        $total = $total_data['total'] ?? 0;

        if ($total <= 0) {
            throw new Exception("Tidak ada tagihan untuk perusahaan dan periode ini");
        }

        // Create invoice
        $stmt = $koneksi->prepare("INSERT INTO tagihan_perusahaan 
                                  (perusahaan, periode_bulan, total, status) 
                                  VALUES (?, ?, ?, 'Belum Dibayar')");
        if ($stmt === false) {
            throw new Exception("Kesalahan query: " . $koneksi->error);
        }
        $stmt->bind_param("ssd", $perusahaan, $periode, $total);
        $stmt->execute();
        $tagihan_id = $koneksi->insert_id;

        // Link registrations to the invoice
        $stmt = $koneksi->prepare("UPDATE registrasi_mcu SET tagihan_perusahaan_id=? 
                                  WHERE jenis_pembiayaan='Perusahaan' AND kode_perusahaan=? 
                                  AND status='Belum Lunas' AND tagihan_perusahaan_id IS NULL 
                                  AND DATE_FORMAT(tanggal,'%Y-%m') = ?");
        if ($stmt === false) {
            throw new Exception("Kesalahan query: " . $koneksi->error);
        }
        $stmt->bind_param("iss", $tagihan_id, $perusahaan, $periode);
        $stmt->execute();

        $koneksi->commit();
        redirect('billing.php', 'success', 'Tagihan perusahaan berhasil dibuat');
    } catch (Exception $e) {
        $koneksi->rollback();
        error_log("Error creating company invoice: " . $e->getMessage());
        redirect('billing.php', 'danger', $e->getMessage());
    }
}

// Get Data for Display with Pagination and Filtering
$current_page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$per_page = 15;
$offset = ($current_page - 1) * $per_page;

// Build filter conditions for individual bills
$filter_conditions = "WHERE r.jenis_pembiayaan='Mandiri'";
$filter_params = [];
$filter_types = "";

if (isset($_GET['status']) && in_array($_GET['status'], ['Lunas', 'Belum Lunas'])) {
    // Konversi status untuk filter
    $status_filter = ($_GET['status'] === 'Lunas') ? 'Lunas' : 'Belum Dibayar';
    $filter_conditions .= " AND COALESCE(tm.status, 'Belum Dibayar') = ?";
    $filter_params[] = $status_filter;
    $filter_types .= "s";
}

if (isset($_GET['tgl_awal']) && !empty($_GET['tgl_awal'])) {
    $filter_conditions .= " AND r.tanggal >= ?";
    $filter_params[] = $_GET['tgl_awal'];
    $filter_types .= "s";
}

if (isset($_GET['tgl_akhir']) && !empty($_GET['tgl_akhir'])) {
    $filter_conditions .= " AND r.tanggal <= ?";
    $filter_params[] = $_GET['tgl_akhir'];
    $filter_types .= "s";
}

// Query untuk mengambil data tagihan mandiri berdasarkan registrasi_mcu
$mandiri_query = "SELECT SQL_CALC_FOUND_ROWS r.*, p.nm_pasien, 
                         COALESCE(tm.status, 'Belum Dibayar') as status_tagihan_mandiri
                 FROM registrasi_mcu r 
                 JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
                 LEFT JOIN tagihan_mandiri tm ON r.no_rkm_medis = tm.no_rm AND DATE_FORMAT(r.tanggal,'%Y-%m') = tm.periode_bulan
                 $filter_conditions
                 ORDER BY r.tanggal DESC 
                 LIMIT $per_page OFFSET $offset";

$mandiri_stmt = $koneksi->prepare($mandiri_query);
if ($mandiri_stmt === false) {
    die("Error preparing query: " . $koneksi->error);
}
if (!empty($filter_params)) {
    $mandiri_stmt->bind_param($filter_types, ...$filter_params);
}
$mandiri_stmt->execute();
$mandiri = $mandiri_stmt->get_result();

// Check for query errors
if (!$mandiri) {
    die("Error mendapatkan data mandiri: " . $koneksi->error);
}

$total_rows = $koneksi->query("SELECT FOUND_ROWS()")->fetch_row()[0];
$total_pages = ceil($total_rows / $per_page);

// Get company invoices
$perusahaan_tagihan = $koneksi->query("SELECT t.*, pr.nama_perusahaan 
                                      FROM tagihan_perusahaan t
                                      LEFT JOIN perusahaan pr ON t.perusahaan = pr.kode_perusahaan
                                      ORDER BY t.periode_bulan DESC");

// Check for query errors
if (!$perusahaan_tagihan) {
    die("Error mendapatkan data perusahaan: " . $koneksi->error);
}

// Get company options with pending bills
$perusahaan_options = $koneksi->query("SELECT DISTINCT p.kode_perusahaan, p.nama_perusahaan
                                      FROM perusahaan p
                                      JOIN registrasi_mcu r ON p.kode_perusahaan = r.kode_perusahaan
                                      LEFT JOIN tagihan_perusahaan tp ON r.tagihan_perusahaan_id = tp.id
                                      WHERE r.jenis_pembiayaan='Perusahaan' 
                                      AND (tp.status IS NULL OR tp.status = 'Belum Dibayar')
                                      AND r.tagihan_perusahaan_id IS NULL
                                      ORDER BY p.nama_perusahaan ASC");

// Check for query errors
if (!$perusahaan_options) {
    die("Error mendapatkan opsi perusahaan: " . $koneksi->error);
}

// Flash Message
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <meta name="description" content="Dashboard Admin - Sistem MCU">
    <meta name="author" content="Tim IT MCU">

    <title><?php echo htmlspecialchars($page_title); ?> - Sistem MCU</title>

    <!-- Custom fonts -->
    <link href="../assets/sb-admin-2/vendor/fontawesome-free/css/all.min.css" rel="stylesheet" type="text/css">
    
    <!-- Custom styles -->
    <link href="../assets/sb-admin-2/css/sb-admin-2.min.css" rel="stylesheet">
    
    <!-- Bootstrap core CSS -->
    <link href="../assets/sb-admin-2/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- DataTables CSS -->
    <link href="../assets/sb-admin-2/vendor/datatables/dataTables.bootstrap4.min.css" rel="stylesheet">
    
    <!-- Select2 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    
    <!-- Custom CSS -->
    <style>
        .card-stat {
            transition: transform 0.3s;
            border-left: 4px solid #4e73df;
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
        
        /* Perbaikan untuk sidebar dan konten */
        #wrapper {
            display: flex;
        }
        
        #content-wrapper {
            min-height: 100vh;
            width: 100%;
        }
        
        #content {
            flex: 1;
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
        
        /* Styling untuk table */
        .table-hover tbody tr:hover {
            background-color: rgba(78, 115, 223, 0.05);
        }
        
        .badge-rm {
            background-color: #4e73df;
            color: white;
            padding: 4px 8px;
            border-radius: 4px;
            font-weight: 600;
        }
        
        /* Responsif */
        @media (max-width: 768px) {
            .navbar-nav {
                flex-direction: row !important;
            }
            
            .nav-tabs .nav-link {
                font-size: 14px;
                padding: 8px 12px;
            }
            
            .table-responsive {
                font-size: 14px;
            }
        }
        
        /* Select2 customization */
        .select2-container .select2-selection--single {
            height: calc(1.5em + .75rem + 2px) !important;
            border: 1px solid #d1d3e2 !important;
        }
        
        .select2-container--default .select2-selection--single .select2-selection__rendered {
            line-height: calc(1.5em + .75rem) !important;
        }
        
        .select2-container--default .select2-selection--single .select2-selection__arrow {
            height: calc(1.5em + .75rem + 2px) !important;
        }
    </style>
</head>
<body id="page-top">
    <!-- Page Wrapper -->
    <div id="wrapper">

        <!-- Sidebar -->
        <ul class="navbar-nav bg-gradient-primary sidebar sidebar-dark accordion" id="accordionSidebar">

            <!-- Sidebar - Brand -->
            <a class="sidebar-brand d-flex align-items-center justify-content-center" href="dashboard_admin.php">
                <div class="sidebar-brand-icon rotate-n-15">
                    <i class="fas fa-clinic-medical"></i>
                </div>
                <div class="sidebar-brand-text mx-3">EMCU BMMC</div>
            </a>

            <!-- Divider -->
            <hr class="sidebar-divider my-0">

            <!-- Nav Item - Dashboard -->
            <li class="nav-item <?php echo $current_page == 'dashboard_admin.php' ? 'active' : ''; ?>">
                <a class="nav-link" href="dashboard_admin.php">
                    <i class="fas fa-fw fa-tachometer-alt"></i>
                    <span>Dashboard</span>
                </a>
            </li>

            <!-- Divider -->
            <hr class="sidebar-divider">

            <!-- Heading -->
            <div class="sidebar-heading">
                <i class="fas fa-fw fa-database mr-2"></i>
                Manajemen Data
            </div>

            <!-- Nav Item - Data Pasien -->
            <li class="nav-item <?php echo $current_page == 'data_pasien.php' ? 'active' : ''; ?>">
                <a class="nav-link" href="data_pasien.php">
                    <i class="fas fa-fw fa-users"></i>
                    <span>Data Pasien</span>
                </a>
            </li>

            <!-- Nav Item - Registrasi -->
            <li class="nav-item <?php echo $current_page == 'registrasi.php' ? 'active' : ''; ?>">
                <a class="nav-link" href="registrasi.php">
                    <i class="fas fa-fw fa-user-plus"></i>
                    <span>Registrasi</span>
                </a>
            </li>

            <!-- Nav Item - Pasien MCU Terdaftar -->
            <li class="nav-item <?php echo $current_page == 'pasien_mcu_terdaftar.php' ? 'active' : ''; ?>">
                <a class="nav-link" href="pasien_mcu_terdaftar.php">
                    <i class="fas fa-fw fa-procedures"></i>
                    <span>Pasien MCU Terdaftar</span>
                </a>
            </li>

            <!-- Nav Item - Data Perusahaan -->
            <li class="nav-item <?php echo $current_page == 'data_perusahaan.php' ? 'active' : ''; ?>">
                <a class="nav-link" href="data_perusahaan.php">
                    <i class="fas fa-fw fa-building"></i>
                    <span>Data Perusahaan</span>
                </a>
            </li>

            <!-- Divider -->
            <hr class="sidebar-divider">

            <!-- Heading -->
            <div class="sidebar-heading">
                <i class="fas fa-fw fa-clipboard-check mr-2"></i>
                Screening
            </div>

            <!-- Nav Item - Screening Collapse Menu -->
            <li class="nav-item">
                <a class="nav-link collapsed" href="#" data-toggle="collapse" data-target="#collapseScreening" 
                   aria-expanded="true" aria-controls="collapseScreening"
                   <?php echo in_array($current_page, ['srq_20.php', 'srq_29.php', 'cardiovascular.php', 'sdsk.php']) ? 'aria-expanded="true"' : ''; ?>>
                    <i class="fas fa-fw fa-clipboard-check"></i>
                    <span>Screening</span>
                    <i class="fas fa-fw fa-caret-down float-right mt-1"></i>
                </a>
                <div id="collapseScreening" class="collapse <?php echo in_array($current_page, ['srq_20.php', 'srq_29.php', 'cardiovascular.php', 'sdsk.php']) ? 'show' : ''; ?>" 
                     aria-labelledby="headingScreening" data-parent="#accordionSidebar">
                    <div class="bg-white py-2 collapse-inner rounded">
                        <h6 class="collapse-header text-primary">
                            <i class="fas fa-fw fa-filter mr-1"></i>
                            Jenis Screening:
                        </h6>
                        <a class="collapse-item <?php echo $current_page == 'srq_20.php' ? 'active' : ''; ?>" href="srq_20.php">
                            <i class="fas fa-fw fa-brain text-primary mr-2"></i>
                            SRQ-20
                        </a>
                        <a class="collapse-item <?php echo $current_page == 'srq_29.php' ? 'active' : ''; ?>" href="srq_29.php">
                            <i class="fas fa-fw fa-head-side-virus text-info mr-2"></i>
                            SRQ-29
                        </a>
                        <a class="collapse-item <?php echo $current_page == 'cardiovascular.php' ? 'active' : ''; ?>" href="cardiovascular.php"
                           data-toggle="tooltip"
                           data-placement="right"
                           title="Jakarta Cardiovascular Score">
                            <i class="fas fa-fw fa-heart text-danger mr-2"></i>
                            <span>JCS</span>
                        </a>
                        <a class="collapse-item <?php echo $current_page == 'sdsk.php' ? 'active' : ''; ?>" href="sdsk.php"
                           data-toggle="tooltip"
                           data-placement="right"
                           title="Survei Diagnosis Stres Kerja">
                            <i class="fas fa-fw fa-brain text-purple mr-2"></i>
                            <span>SDSK</span>
                        </a>
                    </div>
                </div>
            </li>

            <!-- Divider -->
            <hr class="sidebar-divider">

            <!-- Heading -->
            <div class="sidebar-heading">
                <i class="fas fa-fw fa-notes-medical mr-2"></i>
                Input Tindakan
            </div>

            <!-- Nav Item - Input Tindakan Collapse Menu -->
            <li class="nav-item">
                <a class="nav-link collapsed" href="#" data-toggle="collapse" data-target="#collapseInput" 
                   aria-expanded="true" aria-controls="collapseInput"
                   <?php echo in_array($current_page, ['pemeriksaan_fisik.php', 'input_laboratorium.php', 'input_spirometri.php', 
                        'input_audiometri.php', 'input_ekg.php', 'input_treadmil.php', 'input_radiologi.php', 
                        'input_napfa.php', 'input_harvard.php']) ? 'aria-expanded="true"' : ''; ?>>
                    <i class="fas fa-fw fa-notes-medical"></i>
                    <span>Input Tindakan</span>
                    <i class="fas fa-fw fa-caret-down float-right mt-1"></i>
                </a>
                <div id="collapseInput" class="collapse <?php echo in_array($current_page, ['pemeriksaan_fisik.php', 'input_laboratorium.php', 'input_spirometri.php', 
                        'input_audiometri.php', 'input_ekg.php', 'input_treadmil.php', 'input_radiologi.php', 
                        'input_napfa.php', 'input_harvard.php']) ? 'show' : ''; ?>" 
                     aria-labelledby="headingInput" data-parent="#accordionSidebar">
                    <div class="bg-white py-2 collapse-inner rounded">
                        <h6 class="collapse-header text-primary">
                            <i class="fas fa-fw fa-list mr-1"></i>
                            Jenis Tindakan:
                        </h6>
                        <a class="collapse-item <?php echo $current_page == 'pemeriksaan_fisik.php' ? 'active' : ''; ?>" href="pemeriksaan_fisik.php">
                            <i class="fas fa-fw fa-user-check text-primary mr-2"></i>
                            Pemeriksaan Fisik
                        </a>
                        <a class="collapse-item <?php echo $current_page == 'input_laboratorium.php' ? 'active' : ''; ?>" href="input_laboratorium.php">
                            <i class="fas fa-fw fa-flask text-success mr-2"></i>
                            Laboratorium
                        </a>
                        <a class="collapse-item <?php echo $current_page == 'input_spirometri.php' ? 'active' : ''; ?>" href="input_spirometri.php">
                            <i class="fas fa-fw fa-lungs text-info mr-2"></i>
                            Spirometri
                        </a>
                        <a class="collapse-item <?php echo $current_page == 'input_audiometri.php' ? 'active' : ''; ?>" href="input_audiometri.php">
                            <i class="fas fa-fw fa-assistive-listening-systems text-warning mr-2"></i>
                            Audiometri
                        </a>
                        <a class="collapse-item <?php echo $current_page == 'input_ekg.php' ? 'active' : ''; ?>" href="input_ekg.php">
                            <i class="fas fa-fw fa-heartbeat text-danger mr-2"></i>
                            EKG
                        </a>
                        <a class="collapse-item <?php echo $current_page == 'input_treadmil.php' ? 'active' : ''; ?>" href="input_treadmil.php">
                            <i class="fas fa-fw fa-running text-secondary mr-2"></i>
                            Treadmill
                        </a>
                        <a class="collapse-item <?php echo $current_page == 'input_radiologi.php' ? 'active' : ''; ?>" href="input_radiologi.php">
                            <i class="fas fa-fw fa-x-ray text-dark mr-2"></i>
                            Radiologi
                        </a>
                        <a class="collapse-item <?php echo $current_page == 'input_napfa.php' ? 'active' : ''; ?>" href="input_napfa.php">
                            <i class="fas fa-fw fa-dumbbell text-info mr-2"></i>
                            NAPFA
                        </a>
                        <a class="collapse-item <?php echo $current_page == 'input_harvard.php' ? 'active' : ''; ?>" href="input_harvard.php">
                            <i class="fas fa-fw fa-chart-line text-success mr-2"></i>
                            Harvard
                        </a>
                    </div>
                </div>
            </li>

            <!-- Divider -->
            <hr class="sidebar-divider">

            <!-- Heading -->
            <div class="sidebar-heading">
                <i class="fas fa-fw fa-user-cog mr-2"></i>
                Administrasi
            </div>

            <!-- Nav Item - Manajemen User -->
            <li class="nav-item <?php echo $current_page == 'management_user.php' ? 'active' : ''; ?>">
                <a class="nav-link" href="management_user.php">
                    <i class="fas fa-fw fa-user-cog"></i>
                    <span>Manajemen User</span>
                </a>
            </li>

            <!-- Nav Item - Tarif -->
            <li class="nav-item <?php echo $current_page == 'tarif.php' ? 'active' : ''; ?>">
                <a class="nav-link" href="tarif.php">
                    <i class="fas fa-fw fa-money-bill-wave"></i>
                    <span>Tarif</span>
                </a>
            </li>

            <!-- Divider -->
            <hr class="sidebar-divider">

            <!-- Heading -->
            <div class="sidebar-heading">
                <i class="fas fa-fw fa-chart-bar mr-2"></i>
                Laporan
            </div>

            <!-- Nav Item - Cetak Hasil MCU -->
            <li class="nav-item <?php echo $current_page == 'cetak_mcu.php' ? 'active' : ''; ?>">
                <a class="nav-link" href="cetak_mcu.php">
                    <i class="fas fa-fw fa-print"></i>
                    <span>Cetak Hasil MCU</span>
                </a>
            </li>

            <!-- Nav Item - Daftar Hadir -->
            <li class="nav-item <?php echo $current_page == 'daftar_hadir.php' ? 'active' : ''; ?>">
                <a class="nav-link" href="daftar_hadir.php">
                    <i class="fas fa-fw fa-clipboard-check"></i>
                    <span>Daftar Hadir</span>
                </a>
            </li>

            <!-- Nav Item - Billing -->
            <li class="nav-item <?php echo $current_page == 'billing.php' ? 'active' : ''; ?>">
                <a class="nav-link" href="billing.php">
                    <i class="fas fa-fw fa-file-invoice-dollar"></i>
                    <span>Billing</span>
                </a>
            </li>

            <!-- Divider -->
            <hr class="sidebar-divider d-none d-md-block">

            <!-- Sidebar Toggler (Sidebar) -->
            <div class="text-center d-none d-md-inline">
                <button class="rounded-circle border-0" id="sidebarToggle">
                    <i class="fas fa-angle-double-left"></i>
                </button>
            </div>

            <!-- Divider untuk Logout -->
            <hr class="sidebar-divider mt-3 mb-0">

            <!-- Nav Item - Logout -->
            <li class="nav-item logout-item">
                <a class="nav-link logout-link" href="#" data-toggle="modal" data-target="#logoutModal">
                    <div class="d-flex align-items-center">
                        <div class="logout-icon-container">
                            <i class="fas fa-fw fa-sign-out-alt"></i>
                        </div>
                        <div class="logout-text ml-2">
                            <span class="font-weight-bold">Logout</span>
                            <small class="d-block text-light opacity-75">Keluar dari sistem</small>
                        </div>
                        <i class="fas fa-fw fa-chevron-right ml-auto"></i>
                    </div>
                </a>
            </li>

        </ul>
        <!-- End of Sidebar -->

        <!-- Content Wrapper -->
        <div id="content-wrapper" class="d-flex flex-column">

            <!-- Main Content -->
            <div id="content">

                <!-- Topbar -->
                <nav class="navbar navbar-expand navbar-light bg-white topbar mb-4 static-top shadow">

                    <!-- Sidebar Toggle (Topbar) -->
                    <button id="sidebarToggleTop" class="btn btn-link d-md-none rounded-circle mr-3">
                        <i class="fa fa-bars"></i>
                    </button>

                    <!-- Topbar Search -->
                    <form class="d-none d-sm-inline-block form-inline mr-auto ml-md-3 my-2 my-md-0 mw-100 navbar-search">
                        <div class="input-group">
                            <input type="text" class="form-control bg-light border-0 small" placeholder="Cari..." 
                                   aria-label="Search" aria-describedby="basic-addon2">
                            <div class="input-group-append">
                                <button class="btn btn-primary" type="button">
                                    <i class="fas fa-search fa-sm"></i>
                                </button>
                            </div>
                        </div>
                    </form>

                    <!-- Topbar Navbar -->
                    <ul class="navbar-nav ml-auto">

                        <!-- Nav Item - Pencarian Dropdown (Hanya Tampil di XS) -->
                        <li class="nav-item dropdown no-arrow d-sm-none">
                            <a class="nav-link dropdown-toggle" href="#" id="searchDropdown" role="button" 
                               data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                <i class="fas fa-search fa-fw"></i>
                            </a>
                            <!-- Dropdown - Pencarian -->
                            <div class="dropdown-menu dropdown-menu-right p-3 shadow animated--grow-in" 
                                 aria-labelledby="searchDropdown">
                                <form class="form-inline mr-auto w-100 navbar-search">
                                    <div class="input-group">
                                        <input type="text" class="form-control bg-light border-0 small" 
                                               placeholder="Cari..." aria-label="Search" 
                                               aria-describedby="basic-addon2">
                                        <div class="input-group-append">
                                            <button class="btn btn-primary" type="button">
                                                <i class="fas fa-search fa-sm"></i>
                                            </button>
                                        </div>
                                    </div>
                                </form>
                            </div>
                        </li>

                        <!-- Nav Item - Notifikasi -->
                        <li class="nav-item dropdown no-arrow mx-1">
                            <a class="nav-link dropdown-toggle" href="#" id="alertsDropdown" role="button" 
                               data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                <i class="fas fa-bell fa-fw"></i>
                                <!-- Counter - Notifikasi -->
                                <span class="badge badge-danger badge-counter">3+</span>
                            </a>
                            <!-- Dropdown - Notifikasi -->
                            <div class="dropdown-list dropdown-menu dropdown-menu-right shadow animated--grow-in" 
                                 aria-labelledby="alertsDropdown">
                                <h6 class="dropdown-header">
                                    Pusat Notifikasi
                                </h6>
                                <a class="dropdown-item d-flex align-items-center" href="#">
                                    <div class="mr-3">
                                        <div class="icon-circle bg-primary">
                                            <i class="fas fa-file-alt text-white"></i>
                                        </div>
                                    </div>
                                    <div>
                                        <div class="small text-gray-500">12 Desember 2023</div>
                                        <span class="font-weight-bold">Laporan bulanan baru siap diunduh!</span>
                                    </div>
                                </a>
                                <a class="dropdown-item d-flex align-items-center" href="#">
                                    <div class="mr-3">
                                        <div class="icon-circle bg-success">
                                            <i class="fas fa-calendar-check text-white"></i>
                                        </div>
                                    </div>
                                    <div>
                                        <div class="small text-gray-500">7 Desember 2023</div>
                                        Jadwal MCU baru telah ditambahkan untuk minggu depan.
                                    </div>
                                </a>
                                <a class="dropdown-item d-flex align-items-center" href="#">
                                    <div class="mr-3">
                                        <div class="icon-circle bg-warning">
                                            <i class="fas fa-exclamation-triangle text-white"></i>
                                        </div>
                                    </div>
                                    <div>
                                        <div class="small text-gray-500">2 Desember 2023</div>
                                        Peringatan: Ada data pasien yang belum lengkap.
                                    </div>
                                </a>
                                <a class="dropdown-item text-center small text-gray-500" href="#">Lihat Semua Notifikasi</a>
                            </div>
                        </li>

                        <!-- Nav Item - Pesan -->
                        <li class="nav-item dropdown no-arrow mx-1">
                            <a class="nav-link dropdown-toggle" href="#" id="messagesDropdown" role="button" 
                               data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                <i class="fas fa-envelope fa-fw"></i>
                                <!-- Counter - Pesan -->
                                <span class="badge badge-danger badge-counter">7</span>
                            </a>
                            <!-- Dropdown - Pesan -->
                            <div class="dropdown-list dropdown-menu dropdown-menu-right shadow animated--grow-in" 
                                 aria-labelledby="messagesDropdown">
                                <h6 class="dropdown-header">
                                    Pusat Pesan
                                </h6>
                                <a class="dropdown-item d-flex align-items-center" href="#">
                                    <div class="dropdown-list-image mr-3">
                                        <img class="rounded-circle" src="<?php echo $avatar_img; ?>" alt="...">
                                        <div class="status-indicator bg-success"></div>
                                    </div>
                                    <div class="font-weight-bold">
                                        <div class="text-truncate">Halo! Ada pertanyaan mengenai hasil MCU pasien...</div>
                                        <div class="small text-gray-500">Dokter Andi · 58m</div>
                                    </div>
                                </a>
                                <a class="dropdown-item text-center small text-gray-500" href="#">Baca Pesan Lainnya</a>
                            </div>
                        </li>

                        <!-- Pembatas -->
                        <div class="topbar-divider d-none d-sm-block"></div>

                        <!-- Nav Item - Informasi Pengguna -->
                        <li class="nav-item dropdown no-arrow">
                            <a class="nav-link dropdown-toggle" href="#" id="userDropdown" role="button" 
                               data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                <span class="mr-2 d-none d-lg-inline text-gray-600 small">
                                    <?php echo htmlspecialchars($admin_nama); ?>
                                    <small class="text-muted">(<?php echo htmlspecialchars($role_display); ?>)</small>
                                </span>
                                <img class="img-profile rounded-circle" src="<?php echo $avatar_img; ?>" 
                                     alt="Foto Profil <?php echo htmlspecialchars($admin_nama); ?>">
                            </a>
                            <!-- Dropdown - Informasi Pengguna -->
                            <div class="dropdown-menu dropdown-menu-right shadow animated--grow-in" 
                                 aria-labelledby="userDropdown">
                                <a class="dropdown-item" href="profile.php">
                                    <i class="fas fa-user fa-sm fa-fw mr-2 text-gray-400"></i>
                                    Profil
                                </a>
                                <a class="dropdown-item" href="settings.php">
                                    <i class="fas fa-cogs fa-sm fa-fw mr-2 text-gray-400"></i>
                                    Pengaturan
                                </a>
                                <a class="dropdown-item" href="activity_log.php">
                                    <i class="fas fa-list fa-sm fa-fw mr-2 text-gray-400"></i>
                                    Log Aktivitas
                                </a>
                                <div class="dropdown-divider"></div>
                                <a class="dropdown-item" href="#" data-toggle="modal" data-target="#logoutModal">
                                    <i class="fas fa-sign-out-alt fa-sm fa-fw mr-2 text-gray-400"></i>
                                    Keluar
                                </a>
                            </div>
                        </li>

                    </ul>

                </nav>
                <!-- End of Topbar -->

                <!-- Begin Page Content -->
                <div class="container-fluid">

                    <!-- Page Heading -->
                    <div class="d-sm-flex align-items-center justify-content-between mb-4">
                        <h1 class="h3 mb-0 text-gray-800">Manajemen Tagihan MCU</h1>
                        <div class="text-muted small"><?php echo date('l, d F Y'); ?></div>
                    </div>

                    <!-- Flash Message -->
                    <?php if ($flash): ?>
                    <div class="alert alert-<?= $flash['type'] ?> alert-dismissible fade show">
                        <strong><i class="fas fa-<?= $flash['type'] == 'success' ? 'check-circle' : 'exclamation-triangle' ?> mr-2"></i></strong>
                        <?= $flash['message'] ?>
                        <button type="button" class="close" data-dismiss="alert">
                            <span>&times;</span>
                        </button>
                    </div>
                    <?php endif; ?>

                    <!-- Statistics Cards -->
                    <div class="row mb-4">
                        <div class="col-xl-3 col-md-6 mb-4">
                            <div class="card border-left-primary shadow h-100 py-2 card-stat">
                                <div class="card-body">
                                    <div class="row no-gutters align-items-center">
                                        <div class="col mr-2">
                                            <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Tagihan Mandiri</div>
                                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                                <?php 
                                                $total_mandiri = $koneksi->query("SELECT COUNT(*) as count FROM registrasi_mcu WHERE jenis_pembiayaan='Mandiri'")->fetch_assoc()['count'];
                                                echo $total_mandiri;
                                                ?>
                                            </div>
                                        </div>
                                        <div class="col-auto">
                                            <i class="fas fa-user fa-2x text-gray-300 stat-icon"></i>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-xl-3 col-md-6 mb-4">
                            <div class="card border-left-success shadow h-100 py-2 card-stat">
                                <div class="card-body">
                                    <div class="row no-gutters align-items-center">
                                        <div class="col mr-2">
                                            <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Total Perusahaan</div>
                                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                                <?php 
                                                $total_perusahaan = $koneksi->query("SELECT COUNT(*) as count FROM perusahaan")->fetch_assoc()['count'];
                                                echo $total_perusahaan;
                                                ?>
                                            </div>
                                        </div>
                                        <div class="col-auto">
                                            <i class="fas fa-building fa-2x text-gray-300 stat-icon"></i>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-xl-3 col-md-6 mb-4">
                            <div class="card border-left-info shadow h-100 py-2 card-stat">
                                <div class="card-body">
                                    <div class="row no-gutters align-items-center">
                                        <div class="col mr-2">
                                            <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Tagihan Lunas</div>
                                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                                <?php 
                                                $lunas_mandiri = $koneksi->query("SELECT COUNT(*) as count FROM tagihan_mandiri WHERE status='Lunas'")->fetch_assoc()['count'];
                                                $lunas_perusahaan = $koneksi->query("SELECT COUNT(*) as count FROM tagihan_perusahaan WHERE status='Lunas'")->fetch_assoc()['count'];
                                                echo $lunas_mandiri + $lunas_perusahaan;
                                                ?>
                                            </div>
                                        </div>
                                        <div class="col-auto">
                                            <i class="fas fa-check-circle fa-2x text-gray-300 stat-icon"></i>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-xl-3 col-md-6 mb-4">
                            <div class="card border-left-warning shadow h-100 py-2 card-stat">
                                <div class="card-body">
                                    <div class="row no-gutters align-items-center">
                                        <div class="col mr-2">
                                            <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Belum Lunas</div>
                                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                                <?php 
                                                $belum_mandiri = $koneksi->query("SELECT COUNT(*) as count FROM registrasi_mcu WHERE jenis_pembiayaan='Mandiri'")->fetch_assoc()['count'] - $lunas_mandiri;
                                                $belum_perusahaan = $koneksi->query("SELECT COUNT(*) as count FROM tagihan_perusahaan WHERE status='Belum Dibayar'")->fetch_assoc()['count'];
                                                echo $belum_mandiri + $belum_perusahaan;
                                                ?>
                                            </div>
                                        </div>
                                        <div class="col-auto">
                                            <i class="fas fa-clock fa-2x text-gray-300 stat-icon"></i>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Navigation Tabs -->
                    <ul class="nav nav-tabs mb-4" id="tagihanTabs" role="tablist">
                        <li class="nav-item">
                            <a class="nav-link active" id="mandiri-tab" data-toggle="tab" href="#mandiri" role="tab" aria-controls="mandiri" aria-selected="true">
                                <i class="fas fa-user mr-2"></i>Tagihan Mandiri
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" id="perusahaan-tab" data-toggle="tab" href="#perusahaan" role="tab" aria-controls="perusahaan" aria-selected="false">
                                <i class="fas fa-building mr-2"></i>Tagihan Perusahaan
                            </a>
                        </li>
                    </ul>

                    <!-- Tab Content -->
                    <div class="tab-content" id="tagihanTabsContent">
                        <!-- Individual Bills -->
                        <div class="tab-pane fade show active" id="mandiri" role="tabpanel" aria-labelledby="mandiri-tab">
                            <!-- Konten tab mandiri -->
                            <div class="card shadow-sm mb-4">
                                <div class="card-header bg-light">
                                    <h5 class="m-0 font-weight-bold"><i class="fas fa-filter mr-2"></i>Filter Tagihan Mandiri</h5>
                                </div>
                                <div class="card-body">
                                    <form method="get" class="form-inline">
                                        <input type="hidden" name="tab" value="mandiri">
                                        <div class="form-group mr-2">
                                            <label for="status" class="mr-2">Status:</label>
                                            <select name="status" id="status" class="form-control">
                                                <option value="">Semua</option>
                                                <option value="Lunas" <?= isset($_GET['status']) && $_GET['status'] === 'Lunas' ? 'selected' : '' ?>>Lunas</option>
                                                <option value="Belum Lunas" <?= isset($_GET['status']) && $_GET['status'] === 'Belum Lunas' ? 'selected' : '' ?>>Belum Lunas</option>
                                            </select>
                                        </div>
                                        <div class="form-group mr-2">
                                            <label for="tgl_awal" class="mr-2">Dari:</label>
                                            <input type="date" name="tgl_awal" id="tgl_awal" class="form-control" 
                                                   value="<?= isset($_GET['tgl_awal']) ? htmlspecialchars($_GET['tgl_awal']) : '' ?>">
                                        </div>
                                        <div class="form-group mr-2">
                                            <label for="tgl_akhir" class="mr-2">Sampai:</label>
                                            <input type="date" name="tgl_akhir" id="tgl_akhir" class="form-control"
                                                   value="<?= isset($_GET['tgl_akhir']) ? htmlspecialchars($_GET['tgl_akhir']) : '' ?>">
                                        </div>
                                        <button type="submit" class="btn btn-primary">
                                            <i class="fas fa-filter"></i> Filter
                                        </button>
                                        <a href="billing.php" class="btn btn-secondary ml-2">
                                            <i class="fas fa-sync-alt"></i> Reset
                                        </a>
                                    </form>
                                </div>
                            </div>

                            <div class="card shadow-sm">
                                <div class="card-body">
                                    <div class="table-responsive">
                                        <table class="table table-bordered table-hover">
                                            <thead class="thead-light">
                                                <tr>
                                                    <th>No. Registrasi</th>
                                                    <th>No. RM</th>
                                                    <th>Nama Pasien</th>
                                                    <th>Tanggal</th>
                                                    <th>Total</th>
                                                    <th>Status</th>
                                                    <th>Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php if ($mandiri->num_rows > 0): ?>
                                                    <?php while ($row = $mandiri->fetch_assoc()): ?>
                                                    <tr>
                                                        <td><?= htmlspecialchars($row['id']) ?></td>
                                                        <td><?= htmlspecialchars($row['no_rkm_medis']) ?></td>
                                                        <td><?= htmlspecialchars($row['nm_pasien']) ?></td>
                                                        <td><?= date('d/m/Y', strtotime($row['tanggal'])) ?></td>
                                                        <td>Rp <?= number_format($row['total_harga'], 0, ',', '.') ?></td>
                                                        <td>
                                                            <span class="badge badge-<?= $row['status_tagihan_mandiri'] === 'Lunas' ? 'success' : 'warning' ?>">
                                                                <?= htmlspecialchars($row['status_tagihan_mandiri']) ?>
                                                            </span>
                                                        </td>
                                                        <td>
                                                            <div class="btn-group" role="group">
                                                                <?php 
                                                                // Tentukan file cetak berdasarkan status
                                                                $cetak_file = ($row['status_tagihan_mandiri'] === 'Lunas') ? 'cetak_kwitansi_mandiri.php' : 'cetak_invoice_mandiri.php';
                                                                $cetak_title = ($row['status_tagihan_mandiri'] === 'Lunas') ? 'Cetak Kwitansi' : 'Cetak Invoice';
                                                                $cetak_icon = ($row['status_tagihan_mandiri'] === 'Lunas') ? 'fa-receipt' : 'fa-file-invoice';
                                                                ?>
                                                                <a href="<?= $cetak_file ?>?registrasi_mcu_id=<?= $row['id'] ?>" class="btn btn-sm btn-primary" title="<?= $cetak_title ?>" target="_blank">
                                                                    <i class="fas <?= $cetak_icon ?>"></i>
                                                                </a>
                                                                <?php if ($row['status_tagihan_mandiri'] !== 'Lunas'): ?>
                                                                <a href="?lunas=<?= $row['id'] ?>" class="btn btn-sm btn-success" 
                                                                   onclick="return confirm('Tandai tagihan ini sebagai lunas?')" title="Tandai Lunas">
                                                                    <i class="fas fa-check"></i>
                                                                </a>
                                                                <?php endif; ?>
                                                                <a href="detail_tagihan.php?registrasi_mcu_id=<?= $row['id'] ?>" class="btn btn-sm btn-info" title="Detail">
                                                                    <i class="fas fa-eye"></i>
                                                                </a>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <?php endwhile; ?>
                                                <?php else: ?>
                                                    <tr>
                                                        <td colspan="7" class="text-center">Tidak ada data tagihan mandiri</td>
                                                    </tr>
                                                <?php endif; ?>
                                            </tbody>
                                        </table>
                                    </div>

                                    <?php if ($total_pages > 1): ?>
                                    <nav aria-label="Page navigation">
                                        <ul class="pagination justify-content-center">
                                            <?php if ($current_page > 1): ?>
                                                <li class="page-item">
                                                    <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $current_page - 1])) ?>" aria-label="Previous">
                                                        <span aria-hidden="true">&laquo;</span>
                                                    </a>
                                                </li>
                                            <?php endif; ?>
                                            
                                            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                                <li class="page-item <?= $i == $current_page ? 'active' : '' ?>">
                                                    <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>"><?= $i ?></a>
                                                </li>
                                            <?php endfor; ?>
                                            
                                            <?php if ($current_page < $total_pages): ?>
                                                <li class="page-item">
                                                    <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $current_page + 1])) ?>" aria-label="Next">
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

                        <!-- Company Invoices -->
                        <div class="tab-pane fade" id="perusahaan" role="tabpanel" aria-labelledby="perusahaan-tab">
                            <!-- Konten tab perusahaan -->
                            <div class="card shadow-sm mb-4">
                                <div class="card-header bg-light">
                                    <h5 class="m-0 font-weight-bold"><i class="fas fa-plus-circle mr-2"></i>Buat Tagihan Perusahaan</h5>
                                </div>
                                <div class="card-body">
                                    <form method="post" id="formTagihanPerusahaan">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                        <input type="hidden" name="buat_tagihan" value="1">
                                        
                                        <div class="form-row">
                                            <div class="form-group col-md-6">
                                                <label>Perusahaan</label>
                                                <select name="perusahaan" class="form-control select2" required>
                                                    <option value="">Pilih Perusahaan</option>
                                                    <?php 
                                                    // Reset pointer result
                                                    $perusahaan_options->data_seek(0);
                                                    while ($company = $perusahaan_options->fetch_assoc()): ?>
                                                    <option value="<?= htmlspecialchars($company['kode_perusahaan']) ?>">
                                                        <?= htmlspecialchars($company['nama_perusahaan']) ?>
                                                    </option>
                                                    <?php endwhile; ?>
                                                </select>
                                            </div>
                                            <div class="form-group col-md-4">
                                                <label>Periode</label>
                                                <input type="month" name="periode" class="form-control" required 
                                                       value="<?= date('Y-m') ?>">
                                            </div>
                                            <div class="form-group col-md-2 d-flex align-items-end">
                                                <button type="submit" class="btn btn-success btn-block">
                                                    <i class="fas fa-plus"></i> Buat
                                                </button>
                                            </div>
                                        </div>
                                    </form>
                                </div>
                            </div>

                            <div class="card shadow-sm">
                                <div class="card-body">
                                    <div class="table-responsive">
                                        <table class="table table-bordered table-hover">
                                            <thead class="thead-light">
                                                <tr>
                                                    <th>No.</th>
                                                    <th>Perusahaan</th>
                                                    <th>Periode</th>
                                                    <th>Total</th>
                                                    <th>Status</th>
                                                    <th>Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php if ($perusahaan_tagihan->num_rows > 0): ?>
                                                    <?php $no = 1; ?>
                                                    <?php while ($row = $perusahaan_tagihan->fetch_assoc()): ?>
                                                    <tr>
                                                        <td><?= $no++ ?></td>
                                                        <td><?= htmlspecialchars($row['nama_perusahaan'] ?? $row['perusahaan']) ?></td>
                                                        <td><?= date('F Y', strtotime($row['periode_bulan'] . '-01')) ?></td>
                                                        <td>Rp <?= number_format($row['total'], 0, ',', '.') ?></td>
                                                        <td>
                                                            <span class="badge badge-<?= $row['status'] === 'Lunas' ? 'success' : 'warning' ?>">
                                                                <?= htmlspecialchars($row['status']) ?>
                                                            </span>
                                                        </td>
                                                        <td>
                                                            <div class="btn-group" role="group">
                                                                <a href="<?= $row['status'] === 'Lunas' ? 'cetak_kwitansi_perusahaan.php' : 'cetak_invoice_perusahaan.php' ?>?tagihan_perusahaan_id=<?= $row['id'] ?>" class="btn btn-sm btn-primary" title="Cetak" target="_blank">
                                                                    <i class="fas fa-print"></i>
                                                                </a>
                                                                <?php if ($row['status'] !== 'Lunas'): ?>
                                                                <a href="?lunas_perusahaan=<?= $row['id'] ?>" class="btn btn-sm btn-success"
                                                                   onclick="return confirm('Tandai tagihan ini sebagai lunas?')" title="Tandai Lunas">
                                                                    <i class="fas fa-check"></i>
                                                                </a>
                                                                <?php endif; ?>
                                                                <a href="detail_invoice.php?tagihan_perusahaan_id=<?= $row['id'] ?>" class="btn btn-sm btn-info" title="Detail">
                                                                    <i class="fas fa-eye"></i>
                                                                </a>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <?php endwhile; ?>
                                                <?php else: ?>
                                                    <tr>
                                                        <td colspan="6" class="text-center">Tidak ada data tagihan perusahaan</td>
                                                    </tr>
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

            </div>
            <!-- End of Main Content -->

            <!-- Footer -->
            <footer class="sticky-footer bg-white">
                <div class="container my-auto">
                    <div class="copyright text-center my-auto">
                        <span>Copyright &copy; Tim IT Bhina Migas <?= date('Y') ?></span>
                    </div>
                </div>
            </footer>
            <!-- End of Footer -->

        </div>
        <!-- End of Content Wrapper -->

    </div>
    <!-- End of Page Wrapper -->

    <!-- Scroll to Top Button-->
    <a class="scroll-to-top rounded" href="#page-top">
        <i class="fas fa-angle-up"></i>
    </a>

    <!-- Logout Modal-->
    <div class="modal fade" id="logoutModal" tabindex="-1" role="dialog" aria-labelledby="logoutModalLabel" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="logoutModalLabel">Yakin untuk keluar?</h5>
                    <button class="close" type="button" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">×</span>
                    </button>
                </div>
                <div class="modal-body">Pilih "Logout" di bawah jika Anda siap untuk mengakhiri sesi Anda.</div>
                <div class="modal-footer">
                    <button class="btn btn-secondary" type="button" data-dismiss="modal">Batal</button>
                    <a class="btn btn-primary" href="../logout.php">Logout</a>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap core JavaScript-->
    <script src="../assets/sb-admin-2/vendor/jquery/jquery.min.js"></script>
    <script src="../assets/sb-admin-2/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>

    <!-- Core plugin JavaScript-->
    <script src="../assets/sb-admin-2/vendor/jquery-easing/jquery.easing.min.js"></script>

    <!-- Custom scripts for all pages-->
    <script src="../assets/sb-admin-2/js/sb-admin-2.min.js"></script>

    <!-- Select2 JS -->
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <!-- Custom JavaScript -->
    <script>
    $(document).ready(function() {
        // Inisialisasi Select2
        $('.select2').select2({
            placeholder: "Pilih Perusahaan",
            allowClear: true,
            width: '100%'
        });

        // Fungsi untuk tab
        $('#tagihanTabs a').on('click', function(e) {
            e.preventDefault();
            $(this).tab('show');
        });

        // Simpan tab aktif
        $('a[data-toggle="tab"]').on('shown.bs.tab', function(e) {
            localStorage.setItem('activeTab', $(e.target).attr('href'));
        });
        
        var activeTab = localStorage.getItem('activeTab');
        if (activeTab) {
            $('#tagihanTabs a[href="' + activeTab + '"]').tab('show');
        }

        // Validasi form
        $('#formTagihanPerusahaan').on('submit', function(e) {
            var perusahaan = $('[name="perusahaan"]').val();
            var periode = $('[name="periode"]').val();
            
            if (!perusahaan || !periode) {
                e.preventDefault();
                Swal.fire({
                    icon: 'warning',
                    title: 'Perhatian',
                    text: 'Perusahaan dan periode wajib diisi',
                    confirmButtonColor: '#3085d6',
                });
            }
        });

        // Validasi tanggal
        $('#tgl_awal, #tgl_akhir').change(function() {
            var tglAwal = $('#tgl_awal').val();
            var tglAkhir = $('#tgl_akhir').val();
            
            if (tglAwal && tglAkhir && tglAwal > tglAkhir) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Perhatian',
                    text: 'Tanggal akhir tidak boleh sebelum tanggal awal',
                    confirmButtonColor: '#3085d6',
                });
                $(this).val('');
            }
        });

        // Auto close alert setelah 5 detik
        setTimeout(function() {
            $(".alert").alert('close');
        }, 5000);

        // Confirm untuk aksi hapus/lunas
        $(document).on('click', 'a[onclick*="confirm"]', function(e) {
            var href = $(this).attr('href');
            var message = $(this).attr('onclick').match(/confirm\('(.*?)'\)/)[1];
            
            e.preventDefault();
            
            Swal.fire({
                title: 'Konfirmasi',
                text: message,
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#3085d6',
                cancelButtonColor: '#d33',
                confirmButtonText: 'Ya',
                cancelButtonText: 'Batal'
            }).then((result) => {
                if (result.isConfirmed) {
                    window.location.href = href;
                }
            });
        });
    });
    </script>
</body>
</html>
