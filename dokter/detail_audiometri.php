<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'dokter') {
    exit('<div class="alert alert-danger">Unauthorized access</div>');
}

include '../conf/koneksi.php';

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    exit('<div class="alert alert-danger">ID tidak valid</div>');
}

$id = (int)$_GET['id'];

try {
    $query = $koneksi->prepare("SELECT 
        a.*, 
        p.nm_pasien, 
        r.tanggal as tanggal_registrasi,
        r.jenis_pembiayaan,
        CASE 
            WHEN r.jenis_pembiayaan = 'Perusahaan' AND pr.nama_perusahaan IS NOT NULL 
            THEN pr.nama_perusahaan
            WHEN r.jenis_pembiayaan = 'Perusahaan' AND pr.nama_perusahaan IS NULL
            THEN 'Perusahaan (belum terdaftar)'
            ELSE 'Mandiri'
        END as perusahaan,
        r.kode_perusahaan
        FROM audiometri a 
        JOIN pasien p ON a.no_rkm_medis = p.no_rkm_medis
        JOIN registrasi_mcu r ON a.registrasi_mcu_id = r.id
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE a.id = ?");
    
    $query->bind_param("i", $id);
    $query->execute();
    $result = $query->get_result();
    $data = $result->fetch_assoc();

    if (!$data) {
        throw new Exception("Data audiometri tidak ditemukan");
    }

    // FREKUENSI STANDAR AUDIOMETRI
    $frekuensi = [250, 500, 1000, 2000, 4000, 6000, 8000];
    $frekuensi_bc = [250, 500, 1000, 2000, 4000];

    $kanan = array_map('intval', [
        $data['kanan_250'], $data['kanan_500'], $data['kanan_1000'],
        $data['kanan_2000'], $data['kanan_4000'], $data['kanan_6000'], $data['kanan_8000']
    ]);
    
    $kiri = array_map('intval', [
        $data['kiri_250'], $data['kiri_500'], $data['kiri_1000'],
        $data['kiri_2000'], $data['kiri_4000'], $data['kiri_6000'], $data['kiri_8000']
    ]);
    
    $bc_kanan = array_map('intval', [
        $data['bc_kanan_250'], $data['bc_kanan_500'], $data['bc_kanan_1000'], 
        $data['bc_kanan_2000'], $data['bc_kanan_4000']
    ]);
    
    $bc_kiri = array_map('intval', [
        $data['bc_kiri_250'], $data['bc_kiri_500'], $data['bc_kiri_1000'],
        $data['bc_kiri_2000'], $data['bc_kiri_4000']
    ]);

} catch (Exception $e) {
    exit('<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>');
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Detail Audiometri</title>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        body {
            font-family: Arial, sans-serif;
            padding: 20px;
            background: #f5f5f5;
        }
        .container {
            max-width: 1200px;
            margin: 0 auto;
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .header {
            text-align: center;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 2px solid #eee;
        }
        .charts-row {
            display: flex;
            gap: 20px;
            margin-bottom: 30px;
        }
        .chart-box {
            flex: 1;
            background: white;
            padding: 15px;
            border-radius: 8px;
            border: 1px solid #ddd;
        }
        .chart-title {
            text-align: center;
            font-weight: bold;
            margin-bottom: 15px;
            color: #333;
        }
        .chart-container {
            height: 300px;
            position: relative;
        }
        .data-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
        }
        .data-table th, .data-table td {
            border: 1px solid #ddd;
            padding: 8px;
            text-align: center;
        }
        .data-table th {
            background: #f8f9fa;
        }
        .patient-info {
            background: #e9ecef;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Detail Pemeriksaan Audiometri</h1>
        </div>

        <div class="patient-info">
            <p><strong>Nama:</strong> <?= htmlspecialchars($data['nm_pasien']) ?></p>
            <p><strong>No RM:</strong> <?= htmlspecialchars($data['no_rkm_medis']) ?></p>
            <p><strong>Tanggal:</strong> <?= date('d-m-Y', strtotime($data['tanggal_periksa'])) ?></p>
        </div>

        <div class="charts-row">
            <!-- Telinga Kanan -->
            <div class="chart-box">
                <div class="chart-title">Telinga Kanan (O)</div>
                <div class="chart-container">
                    <canvas id="chartKanan"></canvas>
                </div>
                <table class="data-table">
                    <tr>
                        <th>Hz</th><th>250</th><th>500</th><th>1000</th><th>2000</th><th>4000</th><th>6000</th><th>8000</th>
                    </tr>
                    <tr>
                        <td><strong>Air</strong></td>
                        <?php foreach($kanan as $val): ?>
                        <td><?= $val ?></td>
                        <?php endforeach; ?>
                    </tr>
                    <tr>
                        <td><strong>Bone</strong></td>
                        <td><?= $bc_kanan[0] ?></td>
                        <td><?= $bc_kanan[1] ?></td>
                        <td><?= $bc_kanan[2] ?></td>
                        <td><?= $bc_kanan[3] ?></td>
                        <td><?= $bc_kanan[4] ?></td>
                        <td>-</td>
                        <td>-</td>
                    </tr>
                </table>
            </div>

            <!-- Telinga Kiri -->
            <div class="chart-box">
                <div class="chart-title">Telinga Kiri (X)</div>
                <div class="chart-container">
                    <canvas id="chartKiri"></canvas>
                </div>
                <table class="data-table">
                    <tr>
                        <th>Hz</th><th>250</th><th>500</th><th>1000</th><th>2000</th><th>4000</th><th>6000</th><th>8000</th>
                    </tr>
                    <tr>
                        <td><strong>Air</strong></td>
                        <?php foreach($kiri as $val): ?>
                        <td><?= $val ?></td>
                        <?php endforeach; ?>
                    </tr>
                    <tr>
                        <td><strong>Bone</strong></td>
                        <td><?= $bc_kiri[0] ?></td>
                        <td><?= $bc_kiri[1] ?></td>
                        <td><?= $bc_kiri[2] ?></td>
                        <td><?= $bc_kiri[3] ?></td>
                        <td><?= $bc_kiri[4] ?></td>
                        <td>-</td>
                        <td>-</td>
                    </tr>
                </table>
            </div>
        </div>

        <div style="background: #f8f9fa; padding: 15px; border-radius: 5px;">
            <h3>Diagnosa</h3>
            <p><?= !empty($data['hasil_diagnosa']) ? nl2br(htmlspecialchars($data['hasil_diagnosa'])) : 'Tidak ada diagnosa' ?></p>
        </div>
    </div>

    <script>
    // Data dari PHP
    const frekuensi = <?= json_encode($frekuensi) ?>;
    const kananData = <?= json_encode($kanan) ?>;
    const kiriData = <?= json_encode($kiri) ?>;
    const bcKananData = <?= json_encode($bc_kanan) ?>;
    const bcKiriData = <?= json_encode($bc_kiri) ?>;

    console.log('Data loaded:', {
        frekuensi: frekuensi,
        kanan: kananData,
        kiri: kiriData,
        bcKanan: bcKananData,
        bcKiri: bcKiriData
    });

    // Fungsi sederhana untuk membuat chart
    function createChart(canvasId, airData, bcData, title, color) {
        const ctx = document.getElementById(canvasId);
        
        if (!ctx) {
            console.error('Canvas not found:', canvasId);
            return;
        }

        // Data bone conduction dengan null untuk frekuensi yang tidak ada
        const bcDataWithNulls = frekuensi.map(freq => {
            const bcFreqs = [250, 500, 1000, 2000, 4000];
            return bcFreqs.includes(freq) ? bcData[bcFreqs.indexOf(freq)] : null;
        });

        try {
            new Chart(ctx, {
                type: 'line',
                data: {
                    labels: frekuensi,
                    datasets: [
                        {
                            label: 'Air Conduction',
                            data: airData,
                            borderColor: color,
                            backgroundColor: 'transparent',
                            pointBackgroundColor: color,
                            pointBorderColor: color,
                            pointStyle: canvasId === 'chartKanan' ? 'circle' : 'cross',
                            pointRadius: 6,
                            borderWidth: 2,
                            tension: 0
                        },
                        {
                            label: 'Bone Conduction',
                            data: bcDataWithNulls,
                            borderColor: color,
                            backgroundColor: 'transparent',
                            pointBackgroundColor: color,
                            pointBorderColor: color,
                            pointStyle: 'rect',
                            pointRadius: 6,
                            borderWidth: 2,
                            borderDash: [5, 5],
                            tension: 0
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: {
                            min: -10,
                            max: 120,
                            reverse: true,
                            ticks: {
                                stepSize: 10
                            },
                            grid: {
                                color: 'rgba(0,0,0,0.1)'
                            },
                            title: {
                                display: true,
                                text: 'dB HL'
                            }
                        },
                        x: {
                            grid: {
                                color: 'rgba(0,0,0,0.1)'
                            },
                            title: {
                                display: true,
                                text: 'Frekuensi (Hz)'
                            }
                        }
                    },
                    plugins: {
                        legend: {
                            display: true,
                            position: 'top'
                        }
                    }
                }
            });
            console.log('Chart created successfully:', canvasId);
        } catch (error) {
            console.error('Error creating chart:', canvasId, error);
        }
    }

    // Tunggu sampai halaman selesai load
    window.addEventListener('load', function() {
        console.log('Window loaded, creating charts...');
        
        // Buat chart untuk telinga kanan
        createChart('chartKanan', kananData, bcKananData, 'Telinga Kanan', '#e74c3c');
        
        // Buat chart untuk telinga kiri
        createChart('chartKiri', kiriData, bcKiriData, 'Telinga Kiri', '#3498db');
        
        console.log('All charts should be created');
    });

    // Fallback: coba buat chart setelah 1 detik
    setTimeout(function() {
        if (!document.querySelector('canvas')._chart) {
            console.log('Fallback: recreating charts...');
            createChart('chartKanan', kananData, bcKananData, 'Telinga Kanan', '#e74c3c');
            createChart('chartKiri', kiriData, bcKiriData, 'Telinga Kiri', '#3498db');
        }
    }, 1000);
    </script>
</body>
</html>
