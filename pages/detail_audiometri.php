<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

// Cek autentikasi admin
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    exit('<div class="alert alert-danger">Unauthorized access</div>');
}

include '../conf/koneksi.php';

// Validasi parameter ID
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    exit('<div class="alert alert-danger">ID tidak valid</div>');
}

$id = (int)$_GET['id'];

try {
    // Query utama dengan penanganan perusahaan yang lebih baik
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

    // Persiapan data audiometri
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

    $has_bc_data = (array_sum($bc_kanan) + array_sum($bc_kiri)) > 0;

} catch (Exception $e) {
    exit('<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>');
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Audiometri</title>
    <link href="../assets/sb-admin-2/vendor/fontawesome-free/css/all.min.css" rel="stylesheet">
    <link href="../assets/sb-admin-2/css/sb-admin-2.min.css" rel="stylesheet">
    <style>
        .audiogram-container {
            height: 350px;
            margin-bottom: 30px;
        }
        table {
            font-size: 14px;
        }
    </style>
</head>
<body>
    <div class="container-fluid py-4">
        <div class="card mb-4">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0">Detail Pemeriksaan Audiometri</h5>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-6">
                        <p><strong>Nama Pasien:</strong> <?= htmlspecialchars($data['nm_pasien']) ?></p>
                        <p><strong>No. RM:</strong> <?= htmlspecialchars($data['no_rkm_medis']) ?></p>
                    </div>
                    <div class="col-md-6">
                        <p><strong>Tanggal Periksa:</strong> <?= date('d-m-Y', strtotime($data['tanggal_periksa'])) ?></p>
                        <p><strong>Jenis Pembiayaan:</strong> 
                            <?= htmlspecialchars($data['jenis_pembiayaan']) ?>
                            <?php if ($data['jenis_pembiayaan'] == 'Perusahaan'): ?>
                                <br><strong>Perusahaan:</strong> <?= htmlspecialchars($data['perusahaan']) ?>
                                <?php if (!empty($data['kode_perusahaan'])): ?>
                                    <br><small>(Kode: <?= htmlspecialchars($data['kode_perusahaan']) ?>)</small>
                                <?php endif; ?>
                            <?php endif; ?>
                        </p>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header bg-primary text-white">
                <h6 class="mb-0">Air Conduction (dB HL)</h6>
            </div>
            <div class="card-body">
                <div class="audiogram-container">
                    <canvas id="airChart"></canvas>
                </div>
                <table class="table table-bordered mt-4 text-center">
                    <thead class="table-primary">
                        <tr>
                            <th>Telinga</th>
                            <?php foreach ($frekuensi as $f): ?>
                            <th><?= $f ?> Hz</th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>Kanan (O)</td>
                            <?php foreach ($kanan as $v): ?>
                            <td><?= $v ?></td>
                            <?php endforeach; ?>
                        </tr>
                        <tr>
                            <td>Kiri (X)</td>
                            <?php foreach ($kiri as $v): ?>
                            <td><?= $v ?></td>
                            <?php endforeach; ?>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <?php if ($has_bc_data): ?>
        <div class="card mb-4">
            <div class="card-header bg-info text-white">
                <h6 class="mb-0">Bone Conduction (dB HL)</h6>
            </div>
            <div class="card-body">
                <div class="audiogram-container">
                    <canvas id="boneChart"></canvas>
                </div>
                <table class="table table-bordered mt-4 text-center">
                    <thead class="table-info">
                        <tr>
                            <th>Telinga</th>
                            <?php foreach ($frekuensi_bc as $f): ?>
                            <th><?= $f ?> Hz</th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>Kanan (<)</td>
                            <?php foreach ($bc_kanan as $v): ?>
                            <td><?= $v ?></td>
                            <?php endforeach; ?>
                        </tr>
                        <tr>
                            <td>Kiri (>)</td>
                            <?php foreach ($bc_kiri as $v): ?>
                            <td><?= $v ?></td>
                            <?php endforeach; ?>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header bg-light">
                <h6 class="mb-0">Hasil Diagnosa</h6>
            </div>
            <div class="card-body">
                <?= !empty($data['hasil_diagnosa']) ? nl2br(htmlspecialchars($data['hasil_diagnosa'])) : '<em>Tidak ada diagnosa</em>' ?>
            </div>
        </div>
    </div>

    <script src="../assets/sb-admin-2/vendor/jquery/jquery.min.js"></script>
    <script src="../assets/sb-admin-2/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/sb-admin-2/vendor/chart.js/Chart.min.js"></script>
    <script>
    function renderAudiogram(chartId, labels, rightEar, leftEar, rightLabel, leftLabel, rightStyle, leftStyle) {
        const ctx = document.getElementById(chartId).getContext('2d');
        new Chart(ctx, {
            type: 'line',
            data: {
                labels: labels,
                datasets: [
                    {
                        label: rightLabel,
                        data: rightEar,
                        borderColor: 'red',
                        backgroundColor: 'transparent',
                        pointBackgroundColor: 'red',
                        pointStyle: rightStyle,
                        borderWidth: 2,
                        fill: false,
                        tension: 0
                    },
                    {
                        label: leftLabel,
                        data: leftEar,
                        borderColor: 'blue',
                        backgroundColor: 'transparent',
                        pointBackgroundColor: 'blue',
                        pointStyle: leftStyle,
                        borderWidth: 2,
                        fill: false,
                        tension: 0
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: {
                        min: -5,
                        max: 120,
                        reverse: true,
                        title: { display: true, text: 'dB HL' },
                        ticks: { stepSize: 10 }
                    },
                    x: {
                        title: { display: true, text: 'Frekuensi (Hz)' }
                    }
                },
                plugins: {
                    legend: {
                        position: 'top',
                        labels: {
                            usePointStyle: true,
                            padding: 20
                        }
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return `${context.dataset.label}: ${context.raw} dB HL at ${context.label} Hz`;
                            }
                        }
                    }
                }
            }
        });
    }

    // Render grafik
    renderAudiogram(
        'airChart', 
        <?= json_encode($frekuensi) ?>, 
        <?= json_encode($kanan) ?>, 
        <?= json_encode($kiri) ?>, 
        'Kanan (O)', 
        'Kiri (X)', 
        'circle', 
        'cross'
    );

    <?php if ($has_bc_data): ?>
    renderAudiogram(
        'boneChart', 
        <?= json_encode($frekuensi_bc) ?>, 
        <?= json_encode($bc_kanan) ?>, 
        <?= json_encode($bc_kiri) ?>, 
        'Kanan (<)', 
        'Kiri (>)', 
        'rectRot', 
        'triangle'
    );
    <?php endif; ?>
    </script>
</body>
</html>
