<?php
// =============================================================================
// DASHBOARD ADMIN - SISTEM MCU
// =============================================================================
// Set judul halaman untuk header.php
$page_title = "Dashboard Admin";

// 1. INISIALISASI & KEAMANAN
// =============================================================================

// Setting keamanan dasar session
ini_set('session.cookie_httponly', 1); // Mencegah XSS
ini_set('session.use_only_cookies', 1); // Hanya gunakan cookies

// Start session
session_start();

// Cek login dan role
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// Ambil data admin
$admin_data = $_SESSION['user'];
$admin_nama = $admin_data['nama'] ?? 'Administrator';

// 2. KONEKSI DATABASE
// =============================================================================

include '../conf/koneksi.php';

// 3. FUNGSI PEMBANTU
// =============================================================================

// Fungsi untuk menjalankan query dengan aman
function executeSafeQuery($koneksi, $query, $params = [], $default = 0)
{
    $stmt = $koneksi->prepare($query);
    if (!$stmt) {
        error_log("Prepare failed: " . $koneksi->error);
        return $default;
    }
    
    // Bind parameters jika ada
    if (!empty($params)) {
        $types = str_repeat('s', count($params));
        $stmt->bind_param($types, ...$params);
    }
    
    if (!$stmt->execute()) {
        error_log("Execute failed: " . $stmt->error);
        $stmt->close();
        return $default;
    }
    
    $result = $stmt->get_result();
    $value = $result->fetch_row()[0] ?? $default;
    $stmt->close();
    return $value;
}

// Fungsi helper untuk mendapatkan icon berdasarkan kategori
function getExamIcon($kategori) {
    $kategori_lower = strtolower($kategori);
    if ($kategori_lower == 'pemeriksaan fisik') return 'fas fa-stethoscope';
    if ($kategori_lower == 'laboratorium') return 'fas fa-flask';
    if ($kategori_lower == 'radiologi') return 'fas fa-x-ray';
    if ($kategori_lower == 'ekg') return 'fas fa-heartbeat';
    if ($kategori_lower == 'spirometri') return 'fas fa-lungs';
    if ($kategori_lower == 'audiometri') return 'fas fa-assistive-listening-systems';
    if ($kategori_lower == 'treadmil') return 'fas fa-running';
    if ($kategori_lower == 'napfa') return 'fas fa-dumbbell';
    if ($kategori_lower == 'screening srq 20' || $kategori_lower == 'screening srq 29') return 'fas fa-clipboard-check';
    if ($kategori_lower == 'kardiovaskular') return 'fas fa-heart';
    if ($kategori_lower == 'screening stress kerja') return 'fas fa-brain';
    if ($kategori_lower == 'pemeriksaan gigi') return 'fas fa-tooth';
    return 'fas fa-file-medical';
}

// 4. MENGAMBIL DATA DARI DATABASE
// =============================================================================

// --- Statistik untuk Info Box ---
$stats = [
    'total_pasien'          => executeSafeQuery($koneksi, "SELECT COUNT(DISTINCT no_rkm_medis) FROM registrasi_mcu"),
    'registrasi_hari_ini'   => executeSafeQuery($koneksi, "SELECT COUNT(*) FROM registrasi_mcu WHERE DATE(tanggal) = CURDATE()"),
    'registrasi_bulan_ini'  => executeSafeQuery($koneksi, "SELECT COUNT(*) FROM registrasi_mcu WHERE MONTH(tanggal) = MONTH(CURDATE()) AND YEAR(tanggal) = YEAR(CURDATE())"),
    'registrasi_tahun_ini'  => executeSafeQuery($koneksi, "SELECT COUNT(*) FROM registrasi_mcu WHERE YEAR(tanggal) = YEAR(CURDATE())"),
];

// --- Data untuk Grafik Batang (Pemeriksaan 7 Hari Terakhir) ---
$weekly_data = [
    'labels' => [],
    'data' => []
];

for ($i = 6; $i >= 0; $i--) {
    $day = date('Y-m-d', strtotime("-$i days"));
    $day_label = date('D', strtotime($day));
    
    $count = executeSafeQuery($koneksi, "SELECT COUNT(*) FROM registrasi_mcu WHERE DATE(tanggal) = ?", [$day]);
    
    $weekly_data['labels'][] = $day_label;
    $weekly_data['data'][] = $count;
}

// --- Data untuk Grafik Pie (Jenis Pemeriksaan) ---
$jenis_pemeriksaan = [
    'labels' => [],
    'data' => [],
    'colors' => []
];

// Query untuk mendapatkan semua pasien yang registrasi
$query = "SELECT r.id, r.no_rkm_medis, r.paket_id, r.tindakan_ids FROM registrasi_mcu r";
$stmt = $koneksi->prepare($query);
if ($stmt) {
    $stmt->execute();
    $result = $stmt->get_result();
    
    // Array untuk menyimpan kategori pemeriksaan
    $kategori_count = [];
    
    // Proses setiap registrasi
    while ($row = $result->fetch_assoc()) {
        // Jika pasien mengambil paket
        if (!empty($row['paket_id'])) {
            $query = "SELECT DISTINCT t.kategori
                      FROM paket_detail pd
                      JOIN tindakan t ON pd.tindakan_id = t.id
                      WHERE pd.paket_id = ? AND t.status = 'Aktif' AND t.kategori != 'Registrasi'";
            
            $stmt_kategori = $koneksi->prepare($query);
            $stmt_kategori->bind_param("i", $row['paket_id']);
            $stmt_kategori->execute();
            $result_kategori = $stmt_kategori->get_result();
            
            while ($kategori_row = $result_kategori->fetch_assoc()) {
                $kategori = $kategori_row['kategori'];
                if (!isset($kategori_count[$kategori])) {
                    $kategori_count[$kategori] = 0;
                }
                $kategori_count[$kategori]++;
            }
            $stmt_kategori->close();
        } 
        // Jika pasien mengambil tindakan individual
        else if (!empty($row['tindakan_ids'])) {
            $idsArray = explode(',', $row['tindakan_ids']);
            $placeholders = implode(',', array_fill(0, count($idsArray), '?'));
            
            $query = "SELECT DISTINCT kategori
                      FROM tindakan 
                      WHERE id IN ($placeholders) AND status = 'Aktif' AND kategori != 'Registrasi'";
            
            $stmt_kategori = $koneksi->prepare($query);
            $types = str_repeat('i', count($idsArray));
            $stmt_kategori->bind_param($types, ...$idsArray);
            
            $stmt_kategori->execute();
            $result_kategori = $stmt_kategori->get_result();
            
            while ($kategori_row = $result_kategori->fetch_assoc()) {
                $kategori = $kategori_row['kategori'];
                if (!isset($kategori_count[$kategori])) {
                    $kategori_count[$kategori] = 0;
                }
                $kategori_count[$kategori]++;
            }
            $stmt_kategori->close();
        }
    }
    
    $stmt->close();
}

// Urutkan kategori berdasarkan jumlah (descending)
arsort($kategori_count);

// Ambil 3 besar pemeriksaan paling diminati
$top_three = [];
$rank = 1;
foreach ($kategori_count as $kategori => $count) {
    if ($rank <= 3) {
        $top_three[] = [
            'rank' => $rank,
            'kategori' => $kategori,
            'count' => $count,
            'icon' => getExamIcon($kategori),
            'medal_color' => $rank == 1 ? 'warning' : ($rank == 2 ? 'secondary' : 'danger')
        ];
        $rank++;
    } else {
        break;
    }
}

// Ambil data paling kurang diminati
$least_popular = null;
if (!empty($kategori_count)) {
    $least_popular_kategori = key(array_reverse($kategori_count, true));
    $least_popular_count = end($kategori_count);
    
    $least_popular = [
        'kategori' => $least_popular_kategori,
        'count' => $least_popular_count,
        'icon' => getExamIcon($least_popular_kategori)
    ];
}

// Warna untuk setiap kategori
$colors = [
    '#4e73df', // Biru
    '#1cc88a', // Hijau
    '#36b9cc', // Cyan
    '#f6c23e', // Kuning
    '#e74a3b', // Merah
    '#858796', // Abu-abu
    '#5a5c69', // Abu-abu gelap
    '#6f42c1', // Ungu
    '#20c997', // Hijau teal
    '#fd7e14', // Oranye
];

// Mengisi data untuk grafik
$color_index = 0;
foreach ($kategori_count as $kategori => $count) {
    $jenis_pemeriksaan['labels'][] = $kategori;
    $jenis_pemeriksaan['data'][] = $count;
    $jenis_pemeriksaan['colors'][] = $colors[$color_index % count($colors)];
    $color_index++;
}

// Jika tidak ada data, berikan data dummy agar grafik tetap tampil
if (empty($jenis_pemeriksaan['labels'])) {
    $jenis_pemeriksaan['labels'] = ['Tidak Ada Data'];
    $jenis_pemeriksaan['data'] = [1];
    $jenis_pemeriksaan['colors'] = ['#e3e6f0']; // Abu-abu
}

// Tutup koneksi database
$koneksi->close();

// 5. INCLUDE KOMPONEN LAYOUT
// =============================================================================

// Include header dulu
include 'header.php';
?>

<?php
// Include sidebar
include 'sidebar.php';
?>

<!-- Content Wrapper -->
<div id="content-wrapper" class="d-flex flex-column">
    <!-- Main Content -->
    <div id="content">
        <?php
        // Include navbar
        include 'navbar.php';
        ?>
        
        <!-- Begin Page Content -->
        <div class="container-fluid">

            <!-- Page Heading -->
            <div class="d-sm-flex align-items-center justify-content-between mb-4">
                <h1 class="h3 mb-0 text-gray-800">Dashboard Admin</h1>
                <div class="text-muted small"><?php echo date('l, d F Y'); ?></div>
            </div>

            <!-- Content Row -->
            <div class="row">
                <!-- Total Pasien -->
                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card border-left-primary shadow h-100 py-2 card-stat">
                        <div class="card-body">
                            <div class="row no-gutters align-items-center">
                                <div class="col mr-2">
                                    <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Total Pasien</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800"><?= htmlspecialchars($stats['total_pasien']); ?></div>
                                    <div class="text-xs text-muted mt-1">Seluruh waktu</div>
                                </div>
                                <div class="col-auto">
                                    <i class="fas fa-users fa-2x text-gray-300 stat-icon"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- Registrasi Hari Ini -->
                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card border-left-success shadow h-100 py-2 card-stat">
                        <div class="card-body">
                            <div class="row no-gutters align-items-center">
                                <div class="col mr-2">
                                    <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Registrasi Hari Ini</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800"><?= htmlspecialchars($stats['registrasi_hari_ini']); ?></div>
                                    <div class="text-xs text-muted mt-1"><?php echo date('d M Y'); ?></div>
                                </div>
                                <div class="col-auto">
                                    <i class="fas fa-calendar-day fa-2x text-gray-300 stat-icon"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- Registrasi Bulan Ini -->
                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card border-left-warning shadow h-100 py-2 card-stat">
                        <div class="card-body">
                            <div class="row no-gutters align-items-center">
                                <div class="col mr-2">
                                    <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Registrasi Bulan Ini</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800"><?= htmlspecialchars($stats['registrasi_bulan_ini']); ?></div>
                                    <div class="text-xs text-muted mt-1"><?php echo date('F Y'); ?></div>
                                </div>
                                <div class="col-auto">
                                    <i class="fas fa-calendar-alt fa-2x text-gray-300 stat-icon"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- Registrasi Tahun Ini -->
                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card border-left-info shadow h-100 py-2 card-stat">
                        <div class="card-body">
                            <div class="row no-gutters align-items-center">
                                <div class="col mr-2">
                                    <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Registrasi Tahun Ini</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800"><?= htmlspecialchars($stats['registrasi_tahun_ini']); ?></div>
                                    <div class="text-xs text-muted mt-1"><?php echo date('Y'); ?></div>
                                </div>
                                <div class="col-auto">
                                    <i class="fas fa-calendar fa-2x text-gray-300 stat-icon"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Content Row - INFografis -->
            <div class="row">
                <!-- Area Chart -->
                <div class="col-xl-8 col-lg-7">
                    <div class="card shadow mb-4">
                        <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
                            <h6 class="m-0 font-weight-bold text-primary">Grafik Pemeriksaan 7 Hari Terakhir</h6>
                            <div class="dropdown no-arrow">
                                <a class="dropdown-toggle" href="#" role="button" id="dropdownMenuLink" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                    <i class="fas fa-ellipsis-v fa-sm fa-fw text-gray-400"></i>
                                </a>
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="chart-container" style="position: relative; height: 300px;">
                                <canvas id="weeklyChart"></canvas>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- Pie Chart -->
                <div class="col-xl-4 col-lg-5">
                    <div class="card shadow mb-4">
                        <div class="card-header py-3">
                            <h6 class="m-0 font-weight-bold text-primary">Distribusi Jenis Pemeriksaan</h6>
                        </div>
                        <div class="card-body">
                            <div class="chart-container" style="position: relative; height: 300px;">
                                <canvas id="jenisPemeriksaanChart"></canvas>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Content Row - Pemeriksaan Trend -->
            <div class="row">
                <!-- 3 Besar Pemeriksaan Paling Diminati -->
                <div class="col-xl-8 col-lg-8 mb-4">
                    <div class="card shadow trend-card border-left-success">
                        <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
                            <h6 class="m-0 font-weight-bold text-success">
                                <i class="fas fa-trophy mr-2"></i>3 Besar Pemeriksaan Paling Diminati
                            </h6>
                            <div class="dropdown no-arrow">
                                <a class="dropdown-toggle" href="#" role="button" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                    <i class="fas fa-ellipsis-v fa-sm fa-fw text-gray-400"></i>
                                </a>
                            </div>
                        </div>
                        <div class="card-body">
                            <?php if (!empty($top_three)): ?>
                                <?php foreach ($top_three as $item): ?>
                                    <div class="top-item mb-3">
                                        <div class="row align-items-center">
                                            <div class="col-auto">
                                                <div class="rank-number rank-<?= $item['rank'] == 1 ? 'gold' : ($item['rank'] == 2 ? 'silver' : 'bronze') ?>" style="width: 40px; height: 40px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: bold; color: white; background-color: <?= $item['rank'] == 1 ? '#f6c23e' : ($item['rank'] == 2 ? '#858796' : '#e74a3b') ?>;">
                                                    <?= htmlspecialchars($item['rank']) ?>
                                                </div>
                                            </div>
                                            <div class="col-auto">
                                                <i class="<?= htmlspecialchars($item['icon']) ?> fa-2x text-<?= htmlspecialchars($item['medal_color']) ?>"></i>
                                            </div>
                                            <div class="col">
                                                <div class="h5 mb-0 font-weight-bold text-gray-800"><?= htmlspecialchars($item['kategori']) ?></div>
                                                <div class="text-xs text-muted"><?= htmlspecialchars($item['count']) ?> pasien</div>
                                            </div>
                                            <div class="col-auto">
                                                <div class="progress" style="width: 100px; height: 8px;">
                                                    <div class="progress-bar bg-<?= htmlspecialchars($item['medal_color']) ?>" 
                                                         role="progressbar" 
                                                         style="width: <?= round(($item['count'] / $top_three[0]['count']) * 100) ?>%;" 
                                                         aria-valuenow="<?= round(($item['count'] / $top_three[0]['count']) * 100) ?>" 
                                                         aria-valuemin="0" 
                                                         aria-valuemax="100"></div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="text-center py-4">
                                    <i class="fas fa-chart-line fa-3x text-gray-300 mb-3"></i>
                                    <p class="text-gray-500">Tidak ada data pemeriksaan</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <!-- Pemeriksaan Paling Kurang Diminati -->
                <div class="col-xl-4 col-lg-4 mb-4">
                    <div class="card shadow trend-card border-left-warning">
                        <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
                            <h6 class="m-0 font-weight-bold text-warning">
                                <i class="fas fa-arrow-down mr-2"></i>Paling Kurang Diminati
                            </h6>
                            <div class="dropdown no-arrow">
                                <a class="dropdown-toggle" href="#" role="button" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                    <i class="fas fa-ellipsis-v fa-sm fa-fw text-gray-400"></i>
                                </a>
                            </div>
                        </div>
                        <div class="card-body position-relative">
                            <?php if ($least_popular): ?>
                                <div class="row no-gutters align-items-center">
                                    <div class="col mr-2">
                                        <div class="h4 mb-0 font-weight-bold text-gray-800">
                                            <?= htmlspecialchars($least_popular['kategori']) ?>
                                        </div>
                                        <div class="text-xs text-muted mt-1">
                                            <?= htmlspecialchars($least_popular['count']) ?> pasien
                                        </div>
                                    </div>
                                    <div class="col-auto">
                                        <i class="<?= htmlspecialchars($least_popular['icon']) ?> fa-3x text-warning"></i>
                                    </div>
                                </div>
                                <div class="trend-badge bg-warning text-dark mt-3" style="display: inline-block; padding: 5px 10px; border-radius: 15px; font-size: 12px;">
                                    <i class="fas fa-arrow-down mr-1"></i>Kurang Populer
                                </div>
                            <?php else: ?>
                                <div class="text-center py-4">
                                    <i class="fas fa-chart-line fa-3x text-gray-300 mb-3"></i>
                                    <p class="text-gray-500">Tidak ada data pemeriksaan</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

        </div>
        <!-- /.container-fluid -->

        <?php
        // Include footer
        include 'footer.php';
        ?>
    </div>
    <!-- End of Main Content -->
</div>
<!-- End of Content Wrapper -->

<!-- Custom CSS untuk dashboard -->
<style>
/* Perbaikan tampilan dashboard tanpa mengubah sidebar */
.card-stat {
    transition: transform 0.3s;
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

.rank-number {
    box-shadow: 0 4px 8px rgba(0,0,0,0.1);
    transition: transform 0.3s;
}

.top-item:hover .rank-number {
    transform: scale(1.1);
}

.chart-container {
    width: 100%;
}

.trend-card {
    transition: transform 0.3s;
}

.trend-card:hover {
    transform: translateY(-5px);
}

/* Perbaikan tampilan notifikasi SweetAlert */
.laravel-style {
    border-radius: 10px;
}

.welcome-avatar {
    width: 80px;
    height: 80px;
    border-radius: 50%;
    background-color: #4e73df;
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 15px;
    font-size: 40px;
}

.user-name {
    color: #4e73df;
    margin-bottom: 10px;
}

.welcome-stats {
    display: flex;
    justify-content: space-around;
    margin: 20px 0;
}

.stat-badge {
    background-color: #f8f9fc;
    border-radius: 20px;
    padding: 5px 10px;
    font-size: 12px;
    display: inline-block;
}

.welcome-time {
    margin-top: 15px;
    font-size: 12px;
    color: #858796;
}

/* Animasi pulse */
.pulse-animation {
    animation: pulse 2s infinite;
}

@keyframes pulse {
    0% {
        box-shadow: 0 0 0 0 rgba(78, 115, 223, 0.7);
    }
    70% {
        box-shadow: 0 0 0 10px rgba(78, 115, 223, 0);
    }
    100% {
        box-shadow: 0 0 0 0 rgba(78, 115, 223, 0);
    }
}

/* Responsif untuk layar kecil */
@media (max-width: 768px) {
    .chart-container {
        height: 250px !important;
    }
    
    .welcome-stats {
        flex-direction: column;
        align-items: center;
    }
    
    .stat-badge {
        margin: 5px 0;
    }
}
</style>

<!-- SweetAlert2 -->
<link href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.all.min.js"></script>

<!-- Animate.css -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css">

<!-- Canvas Confetti -->
<script src="https://cdn.jsdelivr.net/npm/canvas-confetti@1.5.1/dist/confetti.browser.min.js"></script>

<!-- Page level custom scripts -->
<script>
// Pastikan Chart.js sudah dimuat
document.addEventListener('DOMContentLoaded', function() {
    console.log('DOM loaded, initializing charts...');
    
    // Debug: Tampilkan data di console
    console.log('Weekly Data:', <?= json_encode($weekly_data); ?>);
    console.log('Jenis Pemeriksaan:', <?= json_encode($jenis_pemeriksaan); ?>);

    // --- Grafik Batang (Area Chart) ---
    const weeklyCtx = document.getElementById('weeklyChart');
    if (weeklyCtx) {
        console.log('Creating weekly chart...');
        new Chart(weeklyCtx, {
            type: 'line',
            data: {
                labels: <?= json_encode($weekly_data['labels']); ?>,
                datasets: [{
                    label: 'Jumlah Pemeriksaan',
                    data: <?= json_encode($weekly_data['data']); ?>,
                    backgroundColor: 'rgba(78, 115, 223, 0.1)',
                    borderColor: 'rgba(78, 115, 223, 1)',
                    borderWidth: 2,
                    pointBackgroundColor: 'rgba(78, 115, 223, 1)',
                    pointBorderColor: '#fff',
                    pointBorderWidth: 2,
                    pointRadius: 4,
                    pointHoverRadius: 6,
                    fill: true,
                    tension: 0.3
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: true,
                        position: 'top'
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return 'Jumlah: ' + context.parsed.y;
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            stepSize: 1,
                            precision: 0
                        },
                        grid: {
                            drawBorder: false
                        }
                    },
                    x: {
                        grid: {
                            display: false
                        }
                    }
                }
            }
        });
    } else {
        console.error('Weekly chart canvas not found!');
    }

    // --- Grafik Pie ---
    const jenisCtx = document.getElementById('jenisPemeriksaanChart');
    if (jenisCtx) {
        console.log('Creating jenis pemeriksaan chart...');
        new Chart(jenisCtx, {
            type: 'doughnut',
            data: {
                labels: <?= json_encode($jenis_pemeriksaan['labels']); ?>,
                datasets: [{
                    data: <?= json_encode($jenis_pemeriksaan['data']); ?>,
                    backgroundColor: <?= json_encode($jenis_pemeriksaan['colors']); ?>,
                    hoverBackgroundColor: <?= json_encode($jenis_pemeriksaan['colors']); ?>,
                    hoverBorderColor: "rgba(234, 236, 244, 1)",
                    borderWidth: 2,
                    hoverOffset: 10
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '65%',
                plugins: {
                    legend: {
                        display: true,
                        position: 'bottom',
                        labels: {
                            boxWidth: 12,
                            padding: 15,
                            font: {
                                size: 11
                            }
                        }
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                const label = context.label || '';
                                const value = context.parsed || 0;
                                const total = context.dataset.data.reduce((a, b) => a + b, 0);
                                const percentage = Math.round((value / total) * 100);
                                return label + ': ' + value + ' (' + percentage + '%)';
                            }
                        }
                    }
                }
            },
        });
    } else {
        console.error('Jenis pemeriksaan chart canvas not found!');
    }

    // --- Notifikasi Selamat Datang dengan Gaya Laravel ---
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
                            <i class="fas fa-user-shield"></i>
                        </div>
                        <h3 class="user-name"><?php echo htmlspecialchars($_SESSION['user']); ?></h3>
                        <p>
                            Anda berhasil login sebagai Administrator<br>
                            Sistem Medical Check Up
                        </p>
                        <div class="welcome-stats">
                            <span class="stat-badge">
                                <i class="fas fa-users mr-1"></i><?= htmlspecialchars($stats['total_pasien']) ?> Total Pasien
                            </span>
                            <span class="stat-badge">
                                <i class="fas fa-calendar-day mr-1"></i><?= htmlspecialchars($stats['registrasi_hari_ini']) ?> Hari Ini
                            </span>
                            <span class="stat-badge">
                                <i class="fas fa-calendar-alt mr-1"></i><?= htmlspecialchars($stats['registrasi_bulan_ini']) ?> Bulan Ini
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
