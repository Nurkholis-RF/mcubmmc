<?php
// 1. INITIALIZATION AND SECURITY
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();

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

// Cek apakah ini pertama kali login untuk notifikasi
if (!isset($_SESSION['first_login_shown_perusahaan'])) {
    $show_welcome = true;
    $_SESSION['first_login_shown_perusahaan'] = true;
} else {
    $show_welcome = false;
}

// 2. DATABASE CONNECTION
require_once '../conf/koneksi.php';

// 3. HELPER FUNCTION FOR SAFE QUERIES
function executeSafeQuery($koneksi, $query, $params = [], $default = 0) {
    $stmt = $koneksi->prepare($query);
    if (!$stmt) {
        error_log("Prepare failed: (" . $koneksi->errno . ") " . $koneksi->error);
        return $default;
    }
    
    if (!empty($params)) {
        $types = str_repeat('s', count($params)); // All params treated as strings
        $stmt->bind_param($types, ...$params);
    }
    
    if (!$stmt->execute()) {
        error_log("Execute failed: (" . $stmt->errno . ") " . $stmt->error);
        return $default;
    }
    
    $result = $stmt->get_result();
    $value = $result->fetch_row()[0] ?? $default;
    $stmt->close();
    
    return $value;
}

// 4. GET COMPANY DATA SAFELY
 $company_id = $_SESSION['company_id'] ?? 'P001'; // Fallback to default if not set
 $company_name = $_SESSION['company_name'] ?? 'Perusahaan';

// 5. GET STATISTICS WITH ERROR HANDLING
 $stats = [
    'total_karyawan' => executeSafeQuery(
        $koneksi,
        "SELECT COUNT(*) FROM pasien WHERE perusahaan_pasien = ?",
        [$company_id]
    ),
    'pemeriksaan_bulan_ini' => executeSafeQuery(
        $koneksi,
        "SELECT COUNT(*) FROM registrasi_mcu WHERE kode_perusahaan = ? AND MONTH(tanggal) = MONTH(CURRENT_DATE()) AND YEAR(tanggal) = YEAR(CURRENT_DATE())",
        [$company_id]
    ),
    'pemeriksaan_selesai' => executeSafeQuery(
        $koneksi,
        "SELECT COUNT(*) FROM registrasi_mcu rm 
         JOIN resume_medis res ON rm.id = res.registrasi_mcu_id 
         WHERE rm.kode_perusahaan = ? AND MONTH(rm.tanggal) = MONTH(CURRENT_DATE()) AND YEAR(rm.tanggal) = YEAR(CURRENT_DATE())",
        [$company_id]
    ),
    'total_tagihan' => executeSafeQuery(
        $koneksi,
        "SELECT COALESCE(SUM(total), 0) FROM tagihan_perusahaan WHERE perusahaan = ?",
        [$company_id]
    )
];

// 6. GET RECENT ACTIVITIES - QUERY SUDAH DIPERBAIKI UNTUK MENGAMBIL ID
 $recent_activities = [];
 $activity_query = "SELECT rm.id, p.nm_pasien, rm.tanggal, pk.nama_paket as nama_paket_mcu, 
                   CASE WHEN res.id IS NOT NULL THEN 'selesai' ELSE 'proses' END as status
                  FROM registrasi_mcu rm
                  JOIN pasien p ON rm.no_rkm_medis = p.no_rkm_medis
                  LEFT JOIN paket pk ON rm.paket_id = pk.id
                  LEFT JOIN resume_medis res ON rm.id = res.registrasi_mcu_id
                  WHERE rm.kode_perusahaan = ?
                  ORDER BY rm.tanggal DESC LIMIT 5";

 $stmt = $koneksi->prepare($activity_query);
if ($stmt) {
    $stmt->bind_param("s", $company_id);
    if ($stmt->execute()) {
        $recent_activities = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    } else {
        error_log("Error executing activity query: " . $stmt->error);
        // Fallback to sample data
        $recent_activities = [
            [
                'id' => 0, // ID dummy
                'nm_pasien' => 'Contoh Data 1',
                'tanggal' => date('Y-m-d'),
                'nama_paket_mcu' => 'MCU Tahunan',
                'status' => 'selesai'
            ],
            [
                'id' => 0, // ID dummy
                'nm_pasien' => 'Contoh Data 2',
                'tanggal' => date('Y-m-d', strtotime('-1 day')),
                'nama_paket_mcu' => 'MCU Awal',
                'status' => 'proses'
            ]
        ];
    }
    $stmt->close();
} else {
    error_log("Error preparing activity query: " . $koneksi->error);
}

// 6.5 GET DATA FOR CHARTS
function getMonthlyStats($koneksi, $company_id) {
    $query = "SELECT MONTH(tanggal) as month, COUNT(*) as count 
              FROM registrasi_mcu 
              WHERE kode_perusahaan = ? AND YEAR(tanggal) = YEAR(CURRENT_DATE())
              GROUP BY MONTH(tanggal)
              ORDER BY MONTH(tanggal)";
    
    $stmt = $koneksi->prepare($query);
    $stmt->bind_param("s", $company_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $monthly_data = array_fill(0, 12, 0); // Initialize all months with 0
    while ($row = $result->fetch_assoc()) {
        $monthly_data[$row['month'] - 1] = (int)$row['count'];
    }
    
    $stmt->close();
    return $monthly_data;
}

function getStatusDistribution($koneksi, $company_id) {
    $query = "SELECT 
                SUM(CASE WHEN res.id IS NOT NULL THEN 1 ELSE 0 END) as selesai,
                SUM(CASE WHEN res.id IS NULL THEN 1 ELSE 0 END) as proses
              FROM registrasi_mcu rm
              LEFT JOIN resume_medis res ON rm.id = res.registrasi_mcu_id
              WHERE rm.kode_perusahaan = ? AND YEAR(rm.tanggal) = YEAR(CURRENT_DATE())";
    
    $stmt = $koneksi->prepare($query);
    $stmt->bind_param("s", $company_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    
    $status_data = [
        'selesai' => (int)$row['selesai'], 
        'proses' => (int)$row['proses'], 
        'pending' => 0
    ];
    
    $stmt->close();
    return $status_data;
}

 $monthly_stats = getMonthlyStats($koneksi, $company_id);
 $status_distribution = getStatusDistribution($koneksi, $company_id);

// 7. HTML TEMPLATE INCLUDES
require_once 'header_perusahaan.php';
require_once 'sidebar_perusahaan.php';
require_once 'navbar_perusahaan.php';
?>

<!-- SweetAlert2 -->
<link href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css" rel="stylesheet">
<!-- Animate.css -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css">
<!-- Canvas Confetti -->
<script src="https://cdn.jsdelivr.net/npm/canvas-confetti@1.5.1/dist/confetti.browser.min.js"></script>

<style>
    .swal2-popup.laravel-style {
        background: linear-gradient(135deg, #ffffff 0%, #f8f9fa 100%);
        border-radius: 1rem;
        border: none;
        box-shadow: 0 1rem 3rem rgba(0, 0, 0, 0.175);
        color: #212529;
        padding: 2rem;
        max-width: 500px;
        overflow: hidden;
        position: relative;
    }
    
    .swal2-popup.laravel-style::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        height: 5px;
        background: linear-gradient(90deg, #ff6b6b, #feca57, #48dbfb, #ff9ff3);
        background-size: 300% 100%;
        animation: gradient-shift 5s ease infinite;
    }
    
    @keyframes gradient-shift {
        0% { background-position: 0% 50%; }
        50% { background-position: 100% 50%; }
        100% { background-position: 0% 50%; }
    }
    
    .swal2-popup.laravel-style .swal2-title {
        color: #3490dc;
        font-size: 1.75rem;
        font-weight: 700;
        margin-bottom: 1rem;
        font-family: 'Nunito', sans-serif;
    }
    
    .swal2-popup.laravel-style .swal2-html-container {
        color: #6c757d;
        font-size: 1rem;
        margin: 1rem 0;
        line-height: 1.6;
    }
    
    .swal2-popup.laravel-style .swal2-confirm {
        background: linear-gradient(135deg, #3490dc, #2779bd);
        border: none;
        border-radius: 0.5rem;
        padding: 0.75rem 1.5rem;
        font-weight: 600;
        font-size: 1rem;
        transition: all 0.3s;
        box-shadow: 0 4px 6px rgba(50, 50, 93, 0.11), 0 1px 3px rgba(0, 0, 0, 0.08);
    }
    
    .swal2-popup.laravel-style .swal2-confirm:hover {
        background: linear-gradient(135deg, #2779bd, #1e5a8e);
        transform: translateY(-2px);
        box-shadow: 0 7px 14px rgba(50, 50, 93, 0.1), 0 3px 6px rgba(0, 0, 0, 0.08);
    }
    
    .welcome-avatar {
        width: 80px;
        height: 80px;
        background: linear-gradient(135deg, #3490dc 0%, #1e5a8e 100%);
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        margin: 0 auto 1.5rem;
        border: 4px solid #ffffff;
        box-shadow: 0 4px 15px rgba(52, 144, 220, 0.4);
        position: relative;
        overflow: hidden;
    }
    
    .welcome-avatar::after {
        content: '';
        position: absolute;
        top: -50%;
        left: -50%;
        width: 200%;
        height: 200%;
        background: linear-gradient(
            45deg,
            transparent 30%,
            rgba(255, 255, 255, 0.1) 50%,
            transparent 70%
        );
        transform: rotate(45deg);
        animation: shine 3s infinite;
    }
    
    @keyframes shine {
        0% { transform: translateX(-100%) translateY(-100%) rotate(45deg); }
        100% { transform: translateX(100%) translateY(100%) rotate(45deg); }
    }
    
    .welcome-avatar i {
        font-size: 2.5rem;
        color: white;
        position: relative;
        z-index: 1;
    }
    
    .company-name {
        color: #3490dc;
        font-weight: 700;
        font-size: 1.5rem;
        margin-bottom: 0.5rem;
    }
    
    .welcome-stats {
        background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
        border-radius: 0.75rem;
        padding: 1rem;
        margin: 1.5rem 0;
        border: 1px solid #dee2e6;
        box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
    }
    
    .stat-badge {
        background: white;
        border-radius: 0.5rem;
        padding: 0.5rem 0.75rem;
        font-size: 0.875rem;
        margin: 0.25rem;
        display: inline-block;
        border: 1px solid #dee2e6;
        color: #495057;
        box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
        transition: all 0.3s;
    }
    
    .stat-badge:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
    }
    
    .stat-badge i {
        color: #3490dc;
        margin-right: 0.25rem;
    }
    
    .welcome-time {
        font-size: 0.875rem;
        color: #6c757d;
        margin-top: 1rem;
        font-style: italic;
    }
    
    .pulse-animation {
        animation: pulse 2s infinite;
    }
    
    @keyframes pulse {
        0% { transform: scale(1); }
        50% { transform: scale(1.05); }
        100% { transform: scale(1); }
    }
</style>

<!-- Begin Page Content -->
<div class="container-fluid">

    <!-- Page Heading -->
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">Dashboard <?= htmlspecialchars($company_name) ?></h1>
    </div>

    <!-- Notification Alert -->
    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="fas fa-check-circle"></i> <?= $_SESSION['success'] ?>
            <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                <span aria-hidden="true">&times;</span>
            </button>
        </div>
        <?php unset($_SESSION['success']); ?>
    <?php endif; ?>

    <?php if (isset($_SESSION['error'])): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="fas fa-exclamation-triangle"></i> <?= $_SESSION['error'] ?>
            <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                <span aria-hidden="true">&times;</span>
            </button>
        </div>
        <?php unset($_SESSION['error']); ?>
    <?php endif; ?>

    <!-- Stats Cards -->
    <div class="row">
        <!-- Total Employees -->
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-primary shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Total Karyawan</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?= number_format($stats['total_karyawan']) ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-users fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Monthly Checkups -->
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-success shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Pemeriksaan Bulan Ini</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?= number_format($stats['pemeriksaan_bulan_ini']) ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-stethoscope fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Completed Checkups -->
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-info shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Pemeriksaan Selesai</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?= number_format($stats['pemeriksaan_selesai']) ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-check-circle fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Total Bills -->
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-warning shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Total Tagihan</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">Rp <?= number_format($stats['total_tagihan'], 0, ',', '.') ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-file-invoice-dollar fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Charts Row -->
    <div class="row">
        <!-- Area Chart -->
        <div class="col-xl-8 col-lg-7">
            <div class="card shadow mb-4">
                <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
                    <h6 class="m-0 font-weight-bold text-primary">Statistik MCU Tahun Ini</h6>
                </div>
                <div class="card-body">
                    <div class="chart-area">
                        <canvas id="myAreaChart"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <!-- Pie Chart -->
        <div class="col-xl-4 col-lg-5">
            <div class="card shadow mb-4">
                <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
                    <h6 class="m-0 font-weight-bold text-primary">Distribusi Status MCU</h6>
                </div>
                <div class="card-body">
                    <div class="chart-pie pt-4 pb-2">
                        <canvas id="myPieChart"></canvas>
                    </div>
                    <div class="mt-4 text-center small">
                        <span class="mr-2"><i class="fas fa-circle text-primary"></i> Selesai</span>
                        <span class="mr-2"><i class="fas fa-circle text-success"></i> Proses</span>
                        <span class="mr-2"><i class="fas fa-circle text-info"></i> Pending</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Recent Activities -->
    <div class="row">
        <div class="col-lg-12 mb-4">
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Aktivitas Terakhir</h6>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered" width="100%" cellspacing="0">
                            <thead>
                                <tr>
                                    <th>No</th>
                                    <th>Nama Karyawan</th>
                                    <th>Tanggal MCU</th>
                                    <th>Nama Paket MCU</th>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($recent_activities)): ?>
                                    <tr>
                                        <td colspan="6" class="text-center py-4 text-muted">Tidak ada aktivitas terakhir</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($recent_activities as $index => $activity): ?>
                                    <tr>
                                        <td><?= $index + 1 ?></td>
                                        <td><?= htmlspecialchars($activity['nm_pasien']) ?></td>
                                        <td><?= date('d/m/Y', strtotime($activity['tanggal'])) ?></td>
                                        <td><?= htmlspecialchars($activity['nama_paket_mcu'] ?: 'Pemeriksaan MCU') ?></td>
                                        <td>
                                            <?php
                                            $badge_class = [
                                                'selesai' => 'badge-success',
                                                'proses' => 'badge-warning',
                                                'pending' => 'badge-info'
                                            ][strtolower($activity['status'])] ?? 'badge-secondary';
                                            ?>
                                            <span class="badge <?= $badge_class ?>"><?= ucfirst($activity['status']) ?></span>
                                        </td>
                                        <td>
                                            <!-- PERBAIKAN: Link tombol Detail sekarang menuju ke halaman detail_mcu.php -->
                                            <a href="detail_mcu.php?id=<?= htmlspecialchars($activity['id']) ?>" class="btn btn-sm btn-primary">
                                                <i class="fas fa-eye"></i> Detail
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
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

<?php require_once 'footer_perusahaan.php'; ?>

<!-- JavaScript for Charts -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<!-- SweetAlert2 -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.all.min.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Area Chart
    var ctx = document.getElementById("myAreaChart");
    if (ctx) {
        new Chart(ctx, {
            type: 'line',
            data: {
                labels: ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"],
                datasets: [{
                    label: "Pemeriksaan",
                    lineTension: 0.3,
                    backgroundColor: "rgba(78, 115, 223, 0.05)",
                    borderColor: "rgba(78, 115, 223, 1)",
                    pointRadius: 3,
                    pointBackgroundColor: "rgba(78, 115, 223, 1)",
                    pointBorderColor: "rgba(78, 115, 223, 1)",
                    pointHoverRadius: 3,
                    pointHoverBackgroundColor: "rgba(78, 115, 223, 1)",
                    pointHoverBorderColor: "rgba(78, 115, 223, 1)",
                    pointHitRadius: 10,
                    pointBorderWidth: 2,
                    data: <?= json_encode($monthly_stats) ?>,
                }],
            },
            options: {
                maintainAspectRatio: false,
                scales: {
                    y: {
                        beginAtZero: true
                    }
                }
            }
        });
    }

    // Pie Chart
    var pieCtx = document.getElementById("myPieChart");
    if (pieCtx) {
        new Chart(pieCtx, {
            type: 'doughnut',
            data: {
                labels: ["Selesai", "Proses", "Pending"],
                datasets: [{
                    data: [
                        <?= $status_distribution['selesai'] ?>, 
                        <?= $status_distribution['proses'] ?>, 
                        <?= $status_distribution['pending'] ?>
                    ],
                    backgroundColor: ['#4e73df', '#1cc88a', '#36b9cc'],
                    hoverBackgroundColor: ['#2e59d9', '#17a673', '#2c9faf'],
                    hoverBorderColor: "rgba(234, 236, 244, 1)",
                }],
            },
            options: {
                maintainAspectRatio: false,
                cutout: '70%',
                plugins: {
                    legend: {
                        display: false
                    }
                }
            },
        });
    }

    // --- Notifikasi Selamat Datang untuk Perusahaan ---
    <?php if ($show_welcome): ?>
        // Fungsi untuk membuat efek konfeti
        function launchConfetti() {
            const duration = 3 * 1000;
            const animationEnd = Date.now() + duration;
            const defaults = { startVelocity: 30, spread: 360, ticks: 60, zIndex: 0 };

            function randomInRange(min, max) {
                return Math.random() * (max - min) + min;
            }

            const interval = setInterval(function() {
                const timeLeft = animationEnd - Date.now();

                if (timeLeft <= 0) {
                    return clearInterval(interval);
                }

                const particleCount = 50 * (timeLeft / duration);

                // Konfeti dari kiri
                confetti(Object.assign({}, defaults, {
                    particleCount,
                    origin: { x: randomInRange(0.1, 0.3), y: Math.random() - 0.2 }
                }));
                // Konfeti dari kanan
                confetti(Object.assign({}, defaults, {
                    particleCount,
                    origin: { x: randomInRange(0.7, 0.9), y: Math.random() - 0.2 }
                }));
            }, 250);
        }

        // Tampilkan notifikasi setelah halaman dimuat
        setTimeout(function() {
            // Aktifkan konfeti
            launchConfetti();
            
            // Tampilkan notifikasi
            Swal.fire({
                title: 'Selamat Datang Kembali!',
                html: `
                    <div style="text-align: center;">
                        <div class="welcome-avatar pulse-animation">
                            <i class="fas fa-building"></i>
                        </div>
                        <h3 class="company-name"><?= htmlspecialchars($company_name) ?></h3>
                        <p>
                            Anda berhasil login sebagai Perusahaan<br>
                            Sistem Medical Check Up
                        </p>
                        <div class="welcome-stats">
                            <span class="stat-badge">
                                <i class="fas fa-users mr-1"></i><?= number_format($stats['total_karyawan']) ?> Total Karyawan
                            </span>
                            <span class="stat-badge">
                                <i class="fas fa-stethoscope mr-1"></i><?= number_format($stats['pemeriksaan_bulan_ini']) ?> Pemeriksaan Bulan Ini
                            </span>
                            <span class="stat-badge">
                                <i class="fas fa-check-circle mr-1"></i><?= number_format($stats['pemeriksaan_selesai']) ?> Pemeriksaan Selesai
                            </span>
                        </div>
                        <div class="welcome-time">
                            <i class="fas fa-clock mr-1"></i>Login pada <?php echo date('H:i:s'); ?>
                        </div>
                    </div>
                `,
                icon: false,
                showConfirmButton: true,
                confirmButtonText: 'Lanjut ke Dashboard',
                confirmButtonColor: '#3490dc',
                customClass: {
                    popup: 'laravel-style animate__animated animate__fadeInDown'
                },
                showClass: {
                    popup: 'animate__animated animate__fadeInDown'
                },
                hideClass: {
                    popup: 'animate__animated animate__fadeOutUp'
                },
                timer: 8000,
                timerProgressBar: true,
                didOpen: () => {
                    // Tambahkan animasi tambahan saat notifikasi dibuka
                    const avatar = document.querySelector('.welcome-avatar');
                    if (avatar) {
                        avatar.classList.add('animate__animated', 'animate__bounceIn');
                    }
                }
            }).then((result) => {
                if (result.isConfirmed || result.isDismissed) {
                    // Tambahkan konfeti lagi saat tombol ditekan
                    launchConfetti();
                }
            });
        }, 1000);
    <?php endif; ?>
});
</script>
