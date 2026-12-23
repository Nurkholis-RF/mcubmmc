<?php
// 1. INITIALIZATION AND SECURITY
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Validate session
if (!isset($_SESSION['user'])) {
    header("Location: ../login.php");
    exit;
}

// Validate role
if ($_SESSION['role'] !== 'perusahaan') {
    header("Location: /unauthorized.php");
    exit;
}

// 2. DATABASE CONNECTION
require_once '../conf/koneksi.php';

// 3. GET COMPANY DATA
$company_id = $_SESSION['company_id'] ?? 'P001';
$company_name = $_SESSION['company_name'] ?? 'Perusahaan';
?>

<!-- Sidebar -->
<ul class="navbar-nav bg-gradient-primary sidebar sidebar-dark accordion" id="accordionSidebar">

    <!-- Sidebar - Brand -->
    <a class="sidebar-brand d-flex align-items-center justify-content-center" href="dashboard_perusahaan.php">
        <div class="sidebar-brand-icon rotate-n-15">
            <i class="fas fa-building"></i>
        </div>
        <div class="sidebar-brand-text mx-3"><?= htmlspecialchars($company_name) ?></div>
    </a>

    <!-- Divider -->
    <hr class="sidebar-divider my-0">

    <!-- Nav Item - Dashboard -->
    <li class="nav-item <?= basename($_SERVER['PHP_SELF']) == 'dashboard_perusahaan.php' ? 'active' : '' ?>">
        <a class="nav-link" href="dashboard_perusahaan.php">
            <i class="fas fa-fw fa-tachometer-alt"></i>
            <span>Dashboard</span>
        </a>
    </li>

    <!-- Divider -->
    <hr class="sidebar-divider">

    <!-- Heading -->
    <div class="sidebar-heading">
        Manajemen Karyawan
    </div>

    <!-- Nav Item - Karyawan -->
    <li class="nav-item <?= basename($_SERVER['PHP_SELF']) == 'karyawan.php' ? 'active' : '' ?>">
        <a class="nav-link" href="karyawan.php">
            <i class="fas fa-fw fa-users"></i>
            <span>Data Karyawan</span>
        </a>
    </li>

    <!-- Nav Item - Hasil MCU-->
    <li class="nav-item <?= basename($_SERVER['PHP_SELF']) == 'hasil_mcu_perusahaan.php' ? 'active' : '' ?>">
        <a class="nav-link" href="karyawan_terdaftar.php">
            <i class="fas fa-fw fa-stethoscope"></i>
            <span>Registrasi MCU</span>
        </a>
    </li>

    <!-- Nav Item - Cek Screening (MENU BARU) -->
    <li class="nav-item <?= basename($_SERVER['PHP_SELF']) == 'cek_screening.php' ? 'active' : '' ?>">
        <a class="nav-link" href="cek_screening.php">
            <i class="fas fa-fw fa-clipboard-list"></i>
            <span>Cek Screening</span>
        </a>
    </li>

    <!-- Nav Item - Monitoring Pemeriksaan (MENU BARU) -->
    <li class="nav-item <?= basename($_SERVER['PHP_SELF']) == 'monitoring_pemeriksaan.php' ? 'active' : '' ?>">
        <a class="nav-link" href="monitoring_pemeriksaan.php">
            <i class="fas fa-fw fa-search-minus"></i>
            <span>Monitoring Pemeriksaan</span>
        </a>
    </li>

    <!-- Nav Item - Download Hasil MCU -->
    <li class="nav-item <?= basename($_SERVER['PHP_SELF']) == 'download_hasil_mcu.php' ? 'active' : '' ?>">
        <a class="nav-link" href="download_hasil_mcu.php">
            <i class="fas fa-fw fa-download"></i>
            <span>Download Hasil MCU</span>
        </a>
    </li>

    <!-- Divider -->
    <hr class="sidebar-divider">

    <!-- Heading -->
    <div class="sidebar-heading">
        Administrasi
    </div>

    <!-- Nav Item - Tagihan -->
    <li class="nav-item <?= basename($_SERVER['PHP_SELF']) == 'tagihan.php' ? 'active' : '' ?>">
        <a class="nav-link" href="tagihan.php">
            <i class="fas fa-fw fa-file-invoice-dollar"></i>
            <span>Tagihan</span>
        </a>
    </li>

    <!-- Divider -->
    <hr class="sidebar-divider d-none d-md-block">

    <!-- Sidebar Toggler -->
    <div class="text-center d-none d-md-inline">
        <button class="rounded-circle border-0" id="sidebarToggle"></button>
    </div>

</ul>
<!-- End of Sidebar -->

