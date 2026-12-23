<?php
// =============================================================================
// SIDEBAR COMPONENT - ADMIN DASHBOARD
// =============================================================================
// File ini HANYA untuk sidebar, tidak perlu session_start() lagi
// Variabel $user_role dan lainnya sudah didefiniskan di header.php

// Tentukan halaman aktif untuk highlight menu
$current_page = basename($_SERVER['PHP_SELF']);
?>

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

    <!-- Nav Item - Cover -->
    <li class="nav-item <?php echo $current_page == 'cover.php' ? 'active' : ''; ?>">
        <a class="nav-link" href="cover.php">
            <i class="fas fa-fw fa-file-pdf"></i>
            <span>Cetak Cover</span>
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
        <i class="fas fa-fw fa-clipboard-list mr-2"></i>
        Resume Medis
    </div>

    <!-- Nav Item - Resume Medis -->
    <li class="nav-item <?php echo $current_page == 'resume_medis.php' ? 'active' : ''; ?>">
        <a class="nav-link" href="resume_medis.php">
            <i class="fas fa-fw fa-file-alt"></i>
            <span>Resume Medis</span>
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
           <?php echo in_array($current_page, ['pemeriksaan_fisik.php', 'pemeriksaan_mata.php', 'input_laboratorium.php', 
                'input_spirometri.php', 'input_audiometri.php', 'input_ekg.php', 'input_treadmil.php', 
                'input_radiologi.php', 'input_napfa.php', 'input_harvard.php']) ? 'aria-expanded="true"' : ''; ?>>
            <i class="fas fa-fw fa-notes-medical"></i>
            <span>Input Tindakan</span>
            <i class="fas fa-fw fa-caret-down float-right mt-1"></i>
        </a>
        <div id="collapseInput" class="collapse <?php echo in_array($current_page, ['pemeriksaan_fisik.php', 'pemeriksaan_mata.php', 
                'input_laboratorium.php', 'input_spirometri.php', 'input_audiometri.php', 'input_ekg.php', 
                'input_treadmil.php', 'input_radiologi.php', 'input_napfa.php', 'input_harvard.php']) ? 'show' : ''; ?>" 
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
                <a class="collapse-item <?php echo $current_page == 'pemeriksaan_mata.php' ? 'active' : ''; ?>" href="pemeriksaan_mata.php">
                    <i class="fas fa-fw fa-eye text-success mr-2"></i>
                    Pemeriksaan Mata
                </a>
                <a class="collapse-item <?php echo $current_page == 'input_laboratorium.php' ? 'active' : ''; ?>" href="input_laboratorium.php">
                    <i class="fas fa-fw fa-flask text-info mr-2"></i>
                    Laboratorium
                </a>
                <a class="collapse-item <?php echo $current_page == 'input_spirometri.php' ? 'active' : ''; ?>" href="input_spirometri.php">
                    <i class="fas fa-fw fa-lungs text-warning mr-2"></i>
                    Spirometri
                </a>
                <a class="collapse-item <?php echo $current_page == 'input_audiometri.php' ? 'active' : ''; ?>" href="input_audiometri.php">
                    <i class="fas fa-fw fa-assistive-listening-systems text-danger mr-2"></i>
                    Audiometri
                </a>
                <a class="collapse-item <?php echo $current_page == 'input_ekg.php' ? 'active' : ''; ?>" href="input_ekg.php">
                    <i class="fas fa-fw fa-heartbeat text-secondary mr-2"></i>
                    EKG
                </a>
                <a class="collapse-item <?php echo $current_page == 'input_treadmil.php' ? 'active' : ''; ?>" href="input_treadmil.php">
                    <i class="fas fa-fw fa-running text-dark mr-2"></i>
                    Treadmill
                </a>
                <a class="collapse-item <?php echo $current_page == 'input_radiologi.php' ? 'active' : ''; ?>" href="input_radiologi.php">
                    <i class="fas fa-fw fa-x-ray text-primary mr-2"></i>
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
        <i class="fas fa-fw fa-chart-line mr-2"></i>
        Monitoring
    </div>

    <!-- Nav Item - Monitoring -->
    <li class="nav-item <?php echo $current_page == 'monitoring.php' ? 'active' : ''; ?>">
        <a class="nav-link" href="monitoring.php">
            <i class="fas fa-fw fa-chart-line"></i>
            <span>Monitoring</span>
        </a>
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
            <span>Download Hasil MCU</span>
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

<!-- JavaScript untuk highlight menu aktif -->
<script>
// Highlight menu aktif berdasarkan URL
document.addEventListener('DOMContentLoaded', function() {
    // Ambil halaman saat ini
    const currentPage = '<?php echo $current_page; ?>';
    
    // Highlight menu utama
    const navItems = document.querySelectorAll('.nav-item');
    navItems.forEach(item => {
        const link = item.querySelector('.nav-link');
        if (link) {
            const href = link.getAttribute('href');
            if (href === currentPage) {
                item.classList.add('active');
            }
        }
    });
    
    // Untuk collapse items
    const collapseItems = document.querySelectorAll('.collapse-item');
    collapseItems.forEach(item => {
        const href = item.getAttribute('href');
        if (href === currentPage) {
            item.classList.add('active');
            // Buka parent collapse jika item aktif
            const collapse = item.closest('.collapse');
            if (collapse) {
                collapse.classList.add('show');
                // Set aria-expanded untuk parent link
                const parentLink = collapse.previousElementSibling;
                if (parentLink && parentLink.classList.contains('nav-link')) {
                    parentLink.classList.remove('collapsed');
                    parentLink.setAttribute('aria-expanded', 'true');
                }
            }
        }
    });
});
</script>
