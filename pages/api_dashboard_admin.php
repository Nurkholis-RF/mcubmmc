<?php
session_start();
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}
 $username = $_SESSION['user'];
 $title = "Dashboard Admin";
include '../conf/koneksi.php';
include 'header.php';
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title><?php echo $title; ?></title>
    
    <!-- Custom fonts -->
    <link href="../assets/sb-admin-2/vendor/fontawesome-free/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css?family=Nunito:200,200i,300,300i,400,400i,600,600i,700,700i,800,800i,900,900i" rel="stylesheet">
    
    <!-- Custom styles -->
    <link href="../assets/sb-admin-2/css/sb-admin-2.min.css" rel="stylesheet">
    
    <!-- Chart.js -->
    <link href="../assets/sb-admin-2/vendor/chart.js/Chart.min.css" rel="stylesheet">
    
    <style>
        .card-counter {
            transition: all 0.3s ease;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        .card-counter:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 20px rgba(0,0,0,0.15);
        }
        .welcome-card {
            border-left: 4px solid #4e73df;
            border-radius: 0.35rem;
        }
        .chart-container {
            position: relative;
            height: 300px;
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
    </style>
</head>

<body id="page-top">

    <!-- Page Wrapper -->
    <div id="wrapper">

        <!-- Sidebar -->
        <?php include 'sidebar.php'; ?>
        <!-- End of Sidebar -->

        <!-- Content Wrapper -->
        <div id="content-wrapper" class="d-flex flex-column">

            <!-- Main Content -->
            <div id="content">

                <!-- Topbar -->
                <?php include 'navbar.php'; ?>
                <!-- End of Topbar -->

                <!-- Begin Page Content -->
                <div class="container-fluid">

                    <!-- Page Heading -->
                    <div class="d-sm-flex align-items-center justify-content-between mb-4">
                        <h1 class="h3 mb-0 text-gray-800">Dashboard Admin</h1>
                        <a href="#" class="d-none d-sm-inline-block btn btn-sm btn-primary shadow-sm">
                            <i class="fas fa-download fa-sm text-white-50"></i> Generate Report
                        </a>
                    </div>

                    <!-- Content Row -->
                    <div class="row">

                        <!-- Total Pasien -->
                        <div class="col-xl-3 col-md-6 mb-4">
                            <div class="card border-left-primary shadow h-100 py-2 card-counter">
                                <div class="card-body">
                                    <div class="row no-gutters align-items-center">
                                        <div class="col mr-2">
                                            <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                                                Total Pasien</div>
                                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                                <?php
                                                $query = mysqli_query($koneksi, "SELECT COUNT(*) as total FROM pasien");
                                                $data = mysqli_fetch_assoc($query);
                                                echo $data['total'];
                                                ?>
                                            </div>
                                        </div>
                                        <div class="col-auto">
                                            <i class="fas fa-user-injured fa-2x text-gray-300"></i>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Perusahaan Terdaftar -->
                        <div class="col-xl-3 col-md-6 mb-4">
                            <div class="card border-left-success shadow h-100 py-2 card-counter">
                                <div class="card-body">
                                    <div class="row no-gutters align-items-center">
                                        <div class="col mr-2">
                                            <div class="text-xs font-weight-bold text-success text-uppercase mb-1">
                                                Perusahaan Terdaftar</div>
                                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                                <?php
                                                $query = mysqli_query($koneksi, "SELECT COUNT(*) as total FROM perusahaan");
                                                $data = mysqli_fetch_assoc($query);
                                                echo $data['total'];
                                                ?>
                                            </div>
                                        </div>
                                        <div class="col-auto">
                                            <i class="fas fa-building fa-2x text-gray-300"></i>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Pemeriksaan Hari Ini -->
                        <div class="col-xl-3 col-md-6 mb-4">
                            <div class="card border-left-info shadow h-100 py-2 card-counter">
                                <div class="card-body">
                                    <div class="row no-gutters align-items-center">
                                        <div class="col mr-2">
                                            <div class="text-xs font-weight-bold text-info text-uppercase mb-1">
                                                Pemeriksaan Hari Ini</div>
                                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                                <?php
                                                $today = date('Y-m-d');
                                                $query = mysqli_query($koneksi, "SELECT COUNT(*) as total FROM registrasi_mcu WHERE tanggal = '$today'");
                                                $data = mysqli_fetch_assoc($query);
                                                echo $data['total'];
                                                ?>
                                            </div>
                                        </div>
                                        <div class="col-auto">
                                            <i class="fas fa-stethoscope fa-2x text-gray-300"></i>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Total Pengguna -->
                        <div class="col-xl-3 col-md-6 mb-4">
                            <div class="card border-left-warning shadow h-100 py-2 card-counter">
                                <div class="card-body">
                                    <div class="row no-gutters align-items-center">
                                        <div class="col mr-2">
                                            <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">
                                                Total Pengguna</div>
                                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                                <?php
                                                $query = mysqli_query($koneksi, "SELECT COUNT(*) as total FROM users");
                                                $data = mysqli_fetch_assoc($query);
                                                echo $data['total'];
                                                ?>
                                            </div>
                                        </div>
                                        <div class="col-auto">
                                            <i class="fas fa-users fa-2x text-gray-300"></i>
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
                                    <div class="chart-legend" id="chartLegend">
                                        <!-- Legend akan diisi dengan JavaScript -->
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
                                <div class="card-body" id="topThreeContainer">
                                    <!-- Konten akan diisi dengan JavaScript -->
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
                                <div class="card-body position-relative" id="leastPopularContainer">
                                    <!-- Konten akan diisi dengan JavaScript -->
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Recent Activities -->
                    <div class="row">
                        <div class="col-lg-12 mb-4">
                            <div class="card shadow mb-4">
                                <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
                                    <h6 class="m-0 font-weight-bold text-primary">Aktivitas Terakhir</h6>
                                    <div class="dropdown no-arrow">
                                        <a class="dropdown-toggle" href="#" role="button" id="dropdownMenuLink" 
                                           data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                            <i class="fas fa-ellipsis-v fa-sm fa-fw text-gray-400"></i>
                                        </a>
                                    </div>
                                </div>
                                <div class="card-body">
                                    <div class="table-responsive">
                                        <table class="table table-bordered" id="dataTable" width="100%" cellspacing="0">
                                            <thead>
                                                <tr>
                                                    <th>No</th>
                                                    <th>Nama Pasien</th>
                                                    <th>Perusahaan</th>
                                                    <th>Tanggal</th>
                                                    <th>Status</th>
                                                    <th>Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php
                                                $query = mysqli_query($koneksi, "SELECT r.*, p.nama as nama_pasien, pr.nama as nama_perusahaan 
                                                FROM registrasi_mcu r
                                                JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
                                                LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
                                                ORDER BY r.tanggal DESC LIMIT 5");
                                                $no = 1;
                                                while($data = mysqli_fetch_array($query)) {
                                                ?>
                                                <tr>
                                                    <td><?= $no++; ?></td>
                                                    <td><?= htmlspecialchars($data['nama_pasien']) ?></td>
                                                    <td><?= htmlspecialchars($data['nama_perusahaan'] ?: 'Mandiri') ?></td>
                                                    <td><?= date('d/m/Y', strtotime($data['tanggal'])) ?></td>
                                                    <td>
                                                        <?php if($data['status'] == 'selesai'): ?>
                                                            <span class="badge badge-success">Selesai</span>
                                                        <?php elseif($data['status'] == 'proses'): ?>
                                                            <span class="badge badge-warning">Proses</span>
                                                        <?php else: ?>
                                                            <span class="badge badge-secondary"><?= htmlspecialchars($data['status']) ?></span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <a href="detail_pemeriksaan.php?id=<?= $data['id'] ?>" class="btn btn-sm btn-primary">
                                                            <i class="fas fa-eye"></i> Detail
                                                        </a>
                                                    </td>
                                                </tr>
                                                <?php } ?>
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
            <?php include 'footer.php'; ?>
            <!-- End of Footer -->

        </div>
        <!-- End of Content Wrapper -->

    </div>
    <!-- End of Page Wrapper -->

    <!-- Scroll to Top Button-->
    <a class="scroll-to-top rounded" href="#page-top">
        <i class="fas fa-angle-up"></i>
    </a>

    <!-- Bootstrap core JavaScript-->
    <script src="../assets/sb-admin-2/vendor/jquery/jquery.min.js"></script>
    <script src="../assets/sb-admin-2/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>

    <!-- Core plugin JavaScript-->
    <script src="../assets/sb-admin-2/vendor/jquery-easing/jquery.easing.min.js"></script>

    <!-- Custom scripts for all pages-->
    <script src="../assets/sb-admin-2/js/sb-admin-2.min.js"></script>

    <!-- Page level plugins -->
    <script src="../assets/sb-admin-2/vendor/chart.js/Chart.min.js"></script>
    <script src="../assets/sb-admin-2/vendor/datatables/jquery.dataTables.min.js"></script>
    <script src="../assets/sb-admin-2/vendor/datatables/dataTables.bootstrap4.min.js"></script>

    <!-- Page level custom scripts -->
    <script>
    // Fungsi untuk mendapatkan icon berdasarkan kategori
    function getExamIcon(kategori) {
        const kategori_lower = kategori.toLowerCase();
        if (kategori_lower == 'pemeriksaan fisik') return 'fas fa-stethoscope';
        if (kategori_lower == 'laboratorium') return 'fas fa-flask';
        if (kategori_lower == 'radiologi') return 'fas fa-x-ray';
        if (kategori_lower == 'ekg') return 'fas fa-heartbeat';
        if (kategori_lower == 'spirometri') return 'fas fa-lungs';
        if (kategori_lower == 'audiometri') return 'fas fa-assistive-listening-systems';
        if (kategori_lower == 'treadmil') return 'fas fa-running';
        if (kategori_lower == 'napfa') return 'fas fa-dumbbell';
        if (kategori_lower == 'screening srq 20' || kategori_lower == 'screening srq 29') return 'fas fa-clipboard-check';
        if (kategori_lower == 'kardiovaskular') return 'fas fa-heart';
        if (kategori_lower == 'screening stress kerja') return 'fas fa-brain';
        if (kategori_lower == 'pemeriksaan gigi') return 'fas fa-tooth';
        return 'fas fa-file-medical';
    }

    // Mengambil data dari server
    $(document).ready(function() {
        // Mengambil data untuk grafik
        $.ajax({
            url: 'api_dashboard_admin.php',
            type: 'GET',
            dataType: 'json',
            success: function(response) {
                // Data untuk grafik mingguan
                const weeklyData = response.weekly_data;
                
                // Data untuk grafik jenis pemeriksaan
                const jenisPemeriksaan = response.jenis_pemeriksaan;
                
                // Data untuk 3 besar pemeriksaan
                const topThree = response.top_three;
                
                // Data untuk pemeriksaan paling kurang diminati
                const leastPopular = response.least_popular;
                
                // Membuat grafik mingguan
                const weeklyCtx = document.getElementById('weeklyChart');
                new Chart(weeklyCtx, {
                    type: 'line',
                    data: {
                        labels: weeklyData.labels,
                        datasets: [{
                            label: 'Jumlah Pemeriksaan',
                            data: weeklyData.data,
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
                
                // Membuat grafik jenis pemeriksaan
                const jenisCtx = document.getElementById('jenisPemeriksaanChart');
                new Chart(jenisCtx, {
                    type: 'doughnut',
                    data: {
                        labels: jenisPemeriksaan.labels,
                        datasets: [{
                            data: jenisPemeriksaan.data,
                            backgroundColor: jenisPemeriksaan.colors,
                            hoverBackgroundColor: jenisPemeriksaan.colors,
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
                
                // Membuat legend untuk grafik jenis pemeriksaan
                const legendContainer = document.getElementById('chartLegend');
                legendContainer.innerHTML = '';
                jenisPemeriksaan.labels.forEach((label, index) => {
                    const legendItem = document.createElement('div');
                    legendItem.className = 'legend-item';
                    
                    const legendColor = document.createElement('div');
                    legendColor.className = 'legend-color';
                    legendColor.style.backgroundColor = jenisPemeriksaan.colors[index];
                    
                    const legendText = document.createElement('span');
                    legendText.className = 'text-xs';
                    legendText.textContent = label;
                    
                    legendItem.appendChild(legendColor);
                    legendItem.appendChild(legendText);
                    legendContainer.appendChild(legendItem);
                });
                
                // Menampilkan 3 besar pemeriksaan
                const topThreeContainer = document.getElementById('topThreeContainer');
                topThreeContainer.innerHTML = '';
                
                if (topThree.length > 0) {
                    topThree.forEach(item => {
                        const topItem = document.createElement('div');
                        topItem.className = 'top-item';
                        
                        const rankClass = item.rank === 1 ? 'rank-gold' : (item.rank === 2 ? 'rank-silver' : 'rank-bronze');
                        const medalColor = item.rank === 1 ? 'warning' : (item.rank === 2 ? 'secondary' : 'danger');
                        const progressBarWidth = Math.round((item.count / topThree[0].count) * 100);
                        
                        topItem.innerHTML = `
                            <div class="row align-items-center">
                                <div class="col-auto">
                                    <div class="rank-number ${rankClass}">
                                        ${item.rank}
                                    </div>
                                </div>
                                <div class="col-auto">
                                    <i class="${item.icon} fa-2x text-${medalColor}"></i>
                                </div>
                                <div class="col">
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">${item.kategori}</div>
                                    <div class="text-xs text-muted">${item.count} pasien</div>
                                </div>
                                <div class="col-auto">
                                    <div class="progress" style="width: 100px; height: 8px;">
                                        <div class="progress-bar bg-${medalColor}" 
                                             role="progressbar" 
                                             style="width: ${progressBarWidth}%;" 
                                             aria-valuenow="${progressBarWidth}" 
                                             aria-valuemin="0" 
                                             aria-valuemax="100"></div>
                                    </div>
                                </div>
                            </div>
                        `;
                        
                        topThreeContainer.appendChild(topItem);
                    });
                } else {
                    topThreeContainer.innerHTML = `
                        <div class="text-center py-4">
                            <i class="fas fa-chart-line fa-3x text-gray-300 mb-3"></i>
                            <p class="text-gray-500">Tidak ada data pemeriksaan</p>
                        </div>
                    `;
                }
                
                // Menampilkan pemeriksaan paling kurang diminati
                const leastPopularContainer = document.getElementById('leastPopularContainer');
                leastPopularContainer.innerHTML = '';
                
                if (leastPopular) {
                    leastPopularContainer.innerHTML = `
                        <div class="row no-gutters align-items-center">
                            <div class="col mr-2">
                                <div class="h4 mb-0 font-weight-bold text-gray-800">
                                    ${leastPopular.kategori}
                                </div>
                                <div class="text-xs text-muted mt-1">
                                    ${leastPopular.count} pasien
                                </div>
                            </div>
                            <div class="col-auto">
                                <i class="${leastPopular.icon} fa-3x text-warning"></i>
                            </div>
                        </div>
                        <div class="trend-badge bg-warning text-dark">
                            <i class="fas fa-arrow-down mr-1"></i>Kurang Populer
                        </div>
                    `;
                } else {
                    leastPopularContainer.innerHTML = `
                        <div class="text-center py-4">
                            <i class="fas fa-chart-line fa-3x text-gray-300 mb-3"></i>
                            <p class="text-gray-500">Tidak ada data pemeriksaan</p>
                        </div>
                    `;
                }
            },
            error: function(xhr, status, error) {
                console.error('Error fetching dashboard data:', error);
            }
        });

        // DataTables
        $('#dataTable').DataTable({
            "language": {
                "url": "//cdn.datatables.net/plug-ins/1.10.24/i18n/Indonesian.json"
            }
        });
    });
    </script>

</body>
</html>
