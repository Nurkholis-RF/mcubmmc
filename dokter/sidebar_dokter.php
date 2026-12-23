<!-- Sidebar -->
<ul class="navbar-nav bg-gradient-primary sidebar sidebar-dark accordion" id="accordionSidebar">

    <!-- Sidebar - Brand -->
    <a class="sidebar-brand d-flex align-items-center justify-content-center" href="dashboard_dokter.php">
        <div class="sidebar-brand-icon rotate-n-15">
            <i class="fas fa-user-md"></i>
        </div>
        <div class="sidebar-brand-text mx-3">EMCU BMMC</div>
    </a>

    <!-- Divider -->
    <hr class="sidebar-divider my-0">

    <!-- Nav Item - Dashboard -->
    <li class="nav-item active">
        <a class="nav-link" href="dashboard_dokter.php">
            <i class="fas fa-fw fa-tachometer-alt"></i>
            <span>Dashboard</span></a>
    </li>

    <!-- Divider -->
    <hr class="sidebar-divider">

    <!-- Heading -->
    <div class="sidebar-heading">
        <i class="fas fa-fw fa-database mr-2"></i>
        Manajemen Data
    </div>

    <!-- Nav Item - Daftar Pasien -->
    <li class="nav-item">
        <a class="nav-link" href="daftar_pasien.php">
            <i class="fas fa-fw fa-users"></i>
            <span>Data Pasien</span></a>
    </li>

    <!-- Nav Item - Resume Medis -->
    <li class="nav-item">
        <a class="nav-link" href="resume_medis.php">
            <i class="fas fa-fw fa-file-medical"></i>
            <span>Resume Medis</span></a>
    </li>

    <!-- Nav Item - Cek Hasil MCU -->
    <li class="nav-item">
        <a class="nav-link" href="cek_hasil.php">
            <i class="fas fa-fw fa-clipboard-list"></i>
            <span>Progress MCU</span></a>
    </li>

    <!-- Divider -->
    <hr class="sidebar-divider">

    <!-- Heading -->
    <div class="sidebar-heading">
        <i class="fas fa-fw fa-edit mr-2"></i>
        Form Input
    </div>

    <!-- Nav Item - Pemeriksaan Collapse Menu -->
    <li class="nav-item">
        <a class="nav-link collapsed" href="#" data-toggle="collapse" data-target="#collapsePemeriksaan" 
           aria-expanded="true" aria-controls="collapsePemeriksaan">
            <i class="fas fa-fw fa-stethoscope"></i>
            <span>Pemeriksaan</span>
            <i class="fas fa-fw fa-caret-down float-right mt-1"></i>
        </a>
        <div id="collapsePemeriksaan" class="collapse" aria-labelledby="headingPemeriksaan" data-parent="#accordionSidebar">
            <div class="bg-white py-2 collapse-inner rounded">
                <h6 class="collapse-header text-primary">
                    <i class="fas fa-fw fa-list mr-1"></i>
                    Jenis Pemeriksaan:
                </h6>
                <a class="collapse-item" href="pemfis.php">
                    <i class="fas fa-fw fa-user-check text-primary mr-2"></i>
                    Pemeriksaan Fisik
                </a>
                <a class="collapse-item" href="laboratorium.php">
                    <i class="fas fa-fw fa-flask text-success mr-2"></i>
                    Lab
                </a>
                <a class="collapse-item" href="spirometri.php">
                    <i class="fas fa-fw fa-lungs text-info mr-2"></i>
                    Spirometri
                </a>
                <a class="collapse-item" href="audiometri.php">
                    <i class="fas fa-fw fa-assistive-listening-systems text-warning mr-2"></i>
                    Audiometri
                </a>
                <a class="collapse-item" href="ekg.php">
                    <i class="fas fa-fw fa-heartbeat text-danger mr-2"></i>
                    EKG
                </a>
                <a class="collapse-item" href="treadmil.php">
                    <i class="fas fa-fw fa-running text-secondary mr-2"></i>
                    Treadmill
                </a>
                <a class="collapse-item" href="radiologi.php">
                    <i class="fas fa-fw fa-x-ray text-dark mr-2"></i>
                    Radiologi
                </a>
                <a class="collapse-item" href="napfa.php">
                    <i class="fas fa-fw fa-dumbbell text-info mr-2"></i>
                    NAPFA
                </a>
                <a class="collapse-item" href="harvard.php">
                    <i class="fas fa-fw fa-chart-line text-success mr-2"></i>
                    Harvard
                </a>
            </div>
        </div>
    </li>

    <!-- Nav Item - Screening Collapse Menu -->
    <li class="nav-item">
        <a class="nav-link collapsed" href="#" data-toggle="collapse" data-target="#collapseScreening" 
           aria-expanded="true" aria-controls="collapseScreening">
            <i class="fas fa-fw fa-clipboard-check"></i>
            <span>Screening</span>
            <i class="fas fa-fw fa-caret-down float-right mt-1"></i>
        </a>
        <div id="collapseScreening" class="collapse" aria-labelledby="headingScreening" data-parent="#accordionSidebar">
            <div class="bg-white py-2 collapse-inner rounded">
                <h6 class="collapse-header text-primary">
                    <i class="fas fa-fw fa-filter mr-1"></i>
                    Jenis Screening:
                </h6>
                <a class="collapse-item" href="srq_20.php">
                    <i class="fas fa-fw fa-brain text-primary mr-2"></i>
                    SRQ-20
                </a>
                <a class="collapse-item" href="srq_29.php">
                    <i class="fas fa-fw fa-head-side-virus text-info mr-2"></i>
                    SRQ-29
                </a>
                <a class="collapse-item" href="cardiovaskular.php"
                   data-toggle="tooltip"
                   data-placement="right"
                   title="Jakarta Cardiovascular Scor">
                    <i class="fas fa-fw fa-heart text-danger mr-2"></i>
                    <span>JCS</span>
                </a>
                <a class="collapse-item" href="diagnosis_stress.php"
                   data-toggle="tooltip"
                   data-placement="right"
                   title="Survei Diagnosis Stres Kerja">
                    <!-- Ganti icon dan warna yang lebih jelas -->
                    <i class="fas fa-fw fa-brain text-purple mr-2"></i>
                    <span>SDSK</span>
                </a>
            </div>
        </div>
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
        <a class="nav-link logout-link" href="logout.php" data-toggle="modal" data-target="#logoutModal">
            <div class="d-flex align-items-center">
                <div class="logout-icon-container">
                    <i class="fas fa-fw fa-sign-out-alt"></i>
                </div>
                <div class="logout-text ml-2">
                    <span class="font-weight-bold">Logout</span>
                    <small class="d-block text-light opacity-75">Keluar</small>
                </div>
                <i class="fas fa-fw fa-chevron-right ml-auto"></i>
            </div>
        </a>
    </li>

</ul>
<!-- End of Sidebar -->
