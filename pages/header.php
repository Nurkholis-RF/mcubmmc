<?php
// =============================================================================
// HEADER TEMPLATE - ADMIN DASHBOARD
// =============================================================================

// Memulai session jika belum dimulai
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Validasi login dan role
if (!isset($_SESSION['user']) || !isset($_SESSION['role'])) {
    header("Location: ../login.php");
    exit;
}

// Hanya admin yang bisa mengakses
if ($_SESSION['role'] !== 'admin') {
    header("Location: ../unauthorized.php");
    exit;
}

// Default values untuk navbar
$admin_nama = $_SESSION['user'] ?? 'Administrator';
$user_role = $_SESSION['role'] ?? 'admin';
$role_display = ucfirst($user_role);

// Set judul halaman dinamis
$page_title = $page_title ?? 'Dashboard Admin';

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

    <!-- Favicon -->
    <link rel="icon" type="image/x-icon" href="../images/favicon.ico">
    <link rel="icon" type="image/png" href="../images/favicon.png">
    <link rel="apple-touch-icon" href="../images/apple-touch-icon.png">
    
    <!-- Custom fonts -->
    <link href="../assets/sb-admin-2/vendor/fontawesome-free/css/all.min.css" rel="stylesheet" type="text/css">
    
    <!-- Bootstrap core CSS -->
    <link href="../assets/sb-admin-2/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Custom styles -->
    <link href="../assets/sb-admin-2/css/sb-admin-2.min.css" rel="stylesheet">
    
    <!-- DataTables CSS -->
    <link href="../assets/sb-admin-2/vendor/datatables/dataTables.bootstrap4.min.css" rel="stylesheet">
    
    <!-- Custom CSS -->
    <style>
        body {
            font-family: 'Segoe UI', Arial, sans-serif;
            background-color: #f8f9fc;
        }
        
        /* Sidebar logout styling */
        .logout-item .nav-link {
            padding: 1rem 1.5rem;
            border-top: 1px solid rgba(255,255,255,.1);
        }

        .logout-item .nav-link:hover {
            background-color: rgba(255,255,255,.1);
        }

        .logout-icon-container {
            width: 24px;
            text-align: center;
        }

        /* Active state untuk sidebar */
        .sidebar .nav-item.active > .nav-link {
            color: #fff;
            background-color: rgba(255,255,255,.1);
        }
        
        .collapse-item.active {
            background-color: #f8f9fc;
            color: #4e73df;
            font-weight: 600;
        }
        
        /* Styling untuk konten utama */
        .content-area {
            min-height: calc(100vh - 140px);
        }
        
        /* Styling untuk card */
        .custom-card {
            border-radius: 10px;
            box-shadow: 0 0 15px rgba(0,0,0,0.05);
            border: none;
        }
        
        /* Styling untuk tabel */
        .custom-table {
            background: white;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 0 10px rgba(0,0,0,0.03);
        }
        
        .custom-table thead th {
            border-bottom: 2px solid #e3e6f0;
            background-color: #f8f9fc;
            font-weight: 600;
            color: #4e73df;
        }
        
        /* Styling untuk tombol */
        .btn-custom {
            border-radius: 6px;
            padding: 8px 20px;
            font-weight: 500;
        }
        
        /* Styling untuk form */
        .form-control-custom {
            border-radius: 6px;
            border: 1px solid #d1d3e2;
            padding: 10px 15px;
        }
        
        .form-control-custom:focus {
            border-color: #4e73df;
            box-shadow: 0 0 0 0.2rem rgba(78, 115, 223, 0.25);
        }
        
        /* Styling untuk modal */
        .modal-custom .modal-content {
            border-radius: 10px;
            border: none;
        }
        
        /* Responsif untuk mobile */
        @media (max-width: 768px) {
            .sidebar {
                position: fixed;
                z-index: 1050;
            }
            
            .mobile-hide {
                display: none;
            }
            
            .mobile-show {
                display: block !important;
            }
        }
        
        /* Animasi sederhana */
        .fade-in {
            animation: fadeIn 0.3s ease-in;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        
        /* Scrollbar custom */
        ::-webkit-scrollbar {
            width: 8px;
            height: 8px;
        }
        
        ::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 4px;
        }
        
        ::-webkit-scrollbar-thumb {
            background: #c1c1c1;
            border-radius: 4px;
        }
        
        ::-webkit-scrollbar-thumb:hover {
            background: #a8a8a8;
        }
        
        /* Favicon fallback untuk browser lama */
        .no-svg .icon-fallback {
            display: block;
            background-image: url('../images/favicon.png');
            background-size: contain;
            background-repeat: no-repeat;
        }
    </style>
    
    <!-- Page-specific CSS -->
    <?php if (isset($page_css)): ?>
    <style><?php echo $page_css; ?></style>
    <?php endif; ?>
    
    <!-- Page-specific JS di head -->
    <?php if (isset($page_js_head)): ?>
    <script><?php echo $page_js_head; ?></script>
    <?php endif; ?>
</head>
<body id="page-top">
    <!-- Page Wrapper -->
    <div id="wrapper">
