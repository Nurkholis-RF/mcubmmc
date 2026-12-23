<?php
// =============================================================================
// 1. INISIALISASI, KEAMANAN, & KONEKSI DATABASE
// =============================================================================

// Aktifkan laporan error untuk development
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

// Validasi session
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'dokter') {
    header("Location: ../login.php");
    exit;
}

// Sertakan file koneksi database
require_once '../conf/koneksi.php';

// --- Inisialisasi Variabel ---
$notif = '';
$username = $_SESSION['user'];
$dokter_nik = $_SESSION['nik'] ?? '';

// Verifikasi NIK dokter dari session
$valid_dokter_nik = null;
if (!empty($dokter_nik)) {
    try {
        $stmt = $koneksi->prepare("SELECT nik FROM dokter WHERE nik = ?");
        $stmt->bind_param("s", $dokter_nik);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result && $result->num_rows > 0) {
            $valid_dokter_nik = $dokter_nik;
        }
        $stmt->close();
    } catch (Exception $e) {
        error_log("Error mengambil data dokter: " . $e->getMessage());
    }
}

// Jika NIK tidak valid, gunakan username untuk mencari data dokter
if (empty($valid_dokter_nik)) {
    try {
        $stmt = $koneksi->prepare("SELECT d.nik FROM dokter d JOIN users u ON d.nik = u.nik WHERE u.username = ?");
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result && $result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $valid_dokter_nik = $row['nik'];
            $_SESSION['nik'] = $valid_dokter_nik;
        }
        $stmt->close();
    } catch (Exception $e) {
        error_log("Error mencari dokter berdasarkan username: " . $e->getMessage());
    }
}

// Jika masih tidak valid, redirect ke halaman login dengan pesan error
if (empty($valid_dokter_nik)) {
    $_SESSION['error_message'] = 'Data dokter tidak ditemukan. Silakan login kembali.';
    header("Location: ../login.php");
    exit;
}

// Ambil data dokter lengkap untuk ditampilkan
$dokter_data = null;
try {
    $stmt = $koneksi->prepare("SELECT * FROM dokter WHERE nik = ?");
    $stmt->bind_param("s", $valid_dokter_nik);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result && $result->num_rows > 0) {
        $dokter_data = $result->fetch_assoc();
    }
    $stmt->close();
} catch (Exception $e) {
    error_log("Error mengambil data dokter lengkap: " . $e->getMessage());
}



// Fungsi pembantu untuk menjalankan query dengan aman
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

// =============================================================================
// 2. MENGAMBIL DATA DARI DATABASE (DATA KESELURUHAN)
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
    
    // Perbaikan: Gunakan parameter dengan benar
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
 $query = "SELECT r.id, r.no_rkm_medis, r.paket_id, r.tindakan_ids 
          FROM registrasi_mcu r";

 $stmt = $koneksi->prepare($query);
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
    // Paling kurang diminati (kategori dengan jumlah terendah)
    $least_popular_kategori = key(array_reverse($kategori_count, true));
    $least_popular_count = end($kategori_count);
    
    $least_popular = [
        'kategori' => $least_popular_kategori,
        'count' => $least_popular_count,
        'icon' => getExamIcon($least_popular_kategori)
    ];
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
?>

<!-- =============================================================================
// 3. MEMANGGIL TEMPLATE (HEADER, SIDEBAR, dll.)
// ============================================================================= -->

<?php require_once 'header_dokter.php'; ?>
<?php require_once 'sidebar_dokter.php'; ?>
<?php require_once 'navbar_dokter.php'; ?>

<style>
    .card-stat {
        transition: transform 0.3s, box-shadow 0.3s;
    }
    .card-stat:hover {
        transform: translateY(-5px);
        box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
    }
    .stat-icon {
        font-size: 2.5rem;
        opacity: 0.8;
    }
    .chart-container {
        position: relative;
        height: 300px;
    }
    .chart-legend {
        display: flex;
        flex-wrap: wrap;
        justify-content: center;
        margin-top: 15px;
    }
    .legend-item {
        display: flex;
        align-items: center;
        margin: 0 10px 5px 0;
    }
    .legend-color {
        width: 12px;
        height: 12px;
        border-radius: 50%;
        margin-right: 5px;
    }
    .trend-card {
        transition: transform 0.3s, box-shadow 0.3s;
        overflow: hidden;
    }
    .trend-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 8px 20px rgba(0, 0, 0, 0.12);
    }
    .trend-icon {
        font-size: 3rem;
        opacity: 0.2;
        position: absolute;
        right: 15px;
        top: 15px;
    }
    .trend-badge {
        position: absolute;
        top: 15px;
        right: 15px;
        padding: 5px 10px;
        border-radius: 20px;
        font-size: 0.75rem;
        font-weight: bold;
    }
    .top-item {
        padding: 0.75rem 0;
        border-bottom: 1px solid #e9ecef;
        transition: background-color 0.3s;
    }
    .top-item:last-child {
        border-bottom: none;
    }
    .top-item:hover {
        background-color: #f8f9fc;
    }
    .rank-number {
        width: 30px;
        height: 30px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: bold;
        font-size: 0.9rem;
        color: white;
    }
    .rank-gold {
        background: linear-gradient(135deg, #FFD700, #FFA500);
    }
    .rank-silver {
        background: linear-gradient(135deg, #C0C0C0, #808080);
    }
    .rank-bronze {
        background: linear-gradient(135deg, #CD7F32, #8B4513);
    }
</style>

<!-- Begin Page Content -->
<div class="container-fluid">
    <!-- Page Heading -->
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">Dashboard</h1>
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
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?= $stats['total_pasien']; ?></div>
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
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?= $stats['registrasi_hari_ini']; ?></div>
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
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?= $stats['registrasi_bulan_ini']; ?></div>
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
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?= $stats['registrasi_tahun_ini']; ?></div>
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
                    <div class="chart-container">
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
                    <div class="chart-container">
                        <canvas id="jenisPemeriksaanChart"></canvas>
                    </div>
                    <div class="chart-legend">
                        <?php foreach($jenis_pemeriksaan['labels'] as $index => $label): ?>
                            <div class="legend-item">
                                <div class="legend-color" style="background-color: <?= $jenis_pemeriksaan['colors'][$index] ?>"></div>
                                <span class="text-xs"><?= $label ?></span>
                            </div>
                        <?php endforeach; ?>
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
                            <div class="top-item">
                                <div class="row align-items-center">
                                    <div class="col-auto">
                                        <div class="rank-number rank-<?= $item['rank'] == 1 ? 'gold' : ($item['rank'] == 2 ? 'silver' : 'bronze') ?>">
                                            <?= $item['rank'] ?>
                                        </div>
                                    </div>
                                    <div class="col-auto">
                                        <i class="<?= $item['icon'] ?> fa-2x text-<?= $item['rank'] == 1 ? 'warning' : ($item['rank'] == 2 ? 'secondary' : 'danger') ?>"></i>
                                    </div>
                                    <div class="col">
                                        <div class="h5 mb-0 font-weight-bold text-gray-800"><?= htmlspecialchars($item['kategori']) ?></div>
                                        <div class="text-xs text-muted"><?= $item['count'] ?> pasien</div>
                                    </div>
                                    <div class="col-auto">
                                        <div class="progress" style="width: 100px; height: 8px;">
                                            <div class="progress-bar bg-<?= $item['rank'] == 1 ? 'warning' : ($item['rank'] == 2 ? 'secondary' : 'danger') ?>" 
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
                                    <?= $least_popular['count'] ?> pasien
                                </div>
                            </div>
                            <div class="col-auto">
                                <i class="<?= $least_popular['icon'] ?> fa-3x text-warning"></i>
                            </div>
                        </div>
                        <div class="trend-badge bg-warning text-dark">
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

<?php require_once 'footer_dokter.php'; ?>

<!-- Script untuk Grafik -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
                            display: false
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
    });
</script>
