<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
if (!isset($_SESSION['user'])) {
    header("Location: ../login.php");
    exit;
}

if (isset($_GET['print_all']) && $_GET['print_all'] == 'true') {
    // Jangan tampilkan tombol Print, Back, dll
    $is_print_all = true;
} else {
    $is_print_all = false;
}

include __DIR__ . '/../conf/koneksi.php';

if (!isset($_GET['registrasi_mcu_id']) || !is_numeric($_GET['registrasi_mcu_id'])) {
    exit('<div class="alert alert-danger">ID registrasi tidak valid</div>');
}

$registrasi_mcu_id = (int)$_GET['registrasi_mcu_id'];

// QR Code Generator Function
function generateQRCode($data) {
    $baseUrl = 'https://api.qrserver.com/v1/create-qr-code/';
    $params = [
        'size' => '100x100',
        'data' => urlencode($data),
        'margin' => 1,
        'format' => 'png',
        'color' => '000000',
        'bgcolor' => 'FFFFFF',
        'ecc' => 'L'
    ];
    return $baseUrl . '?' . http_build_query($params);
}

try {
    $query = $koneksi->prepare("SELECT 
        a.*,
        p.nm_pasien,
        p.no_ktp,
        p.jk,
        p.tmp_lahir,
        p.tgl_lahir,
        p.umur,
        p.pekerjaan,
        p.nip,
        p.perusahaan_pasien,
        rm.tanggal as tanggal_registrasi,
        rm.jenis_pembiayaan,
        pr.nama_perusahaan as perusahaan,
        rm.kode_perusahaan
        FROM audiometri a 
        JOIN pasien p ON a.no_rkm_medis = p.no_rkm_medis
        JOIN registrasi_mcu rm ON a.registrasi_mcu_id = rm.id
        LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
        WHERE a.registrasi_mcu_id = ?");
    
    $query->bind_param("i", $registrasi_mcu_id);
    $query->execute();
    $result = $query->get_result();
    $data = $result->fetch_assoc();

    if (!$data) {
        throw new Exception("Data audiometri tidak ditemukan");
    }

    $jenis_kelamin = ($data['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
    $umur = $data['umur'] . ' tahun';
    $perusahaan = !empty($data['perusahaan']) ? $data['perusahaan'] : '-';
    $nip_departemen = !empty($data['nip']) ? $data['nip'] : '-';
    $jenis_pekerjaan = !empty($data['pekerjaan']) ? $data['pekerjaan'] : '-';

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

    // DOKTER YANG BERTANDA TANGAN - TELAH DIGANTI
    $nama_dokter = "dr. Hendra Teguh Pribadi, Sp. OK";
    
    // QR CODE - Data disesuaikan dengan dokter baru
    $qrData = "AUDIOMETRI|DOKTER:dr.Hendra Teguh Pribadi,Sp.OK|ID:".$data['id']."|RM:" . $data['no_rkm_medis'] . "|TGL:" . date('Ymd', strtotime($data['tanggal_periksa']));
    $qrCodeUrl = generateQRCode($qrData);

} catch (Exception $e) {
    exit('<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>');
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak Hasil Audiometri</title>
    <style>
        @page {
            size: A4;
            margin: 0.5cm;
        }
        body {
            font-family: Arial, sans-serif;
            font-size: 11pt !important;
            margin: 0;
            padding: 0;
            line-height: 1.4;
        }
        .container {
            margin: 0 0.5cm;
            padding-bottom: 0.5cm;
            width: auto !important;
        }
        @media print {
            body {
                margin: 0;
                padding: 0;
            }
            .no-print {
                display: none;
            }
            .page-break {
                page-break-after: always;
                margin-top: 0;
            }
            .footer-img-container {
                position: fixed;
                bottom: 0;
                left: 0;
                right: 0;
                text-align: center;
                margin: 0 0.5cm;
                height: 60px;
            }
            .audiogram-container {
                height: 250px;
                width: 100%;
                margin: 0 auto 15px;
            }
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 5px;
            font-size: 11pt !important;
        }
        table, th, td {
            border: 1px solid #ddd;
        }
        th, td {
            padding: 4px;
            text-align: left;
            font-size: 11pt !important;
        }
        .patient-info td {
            text-align: left !important;
            padding: 3px;
        }
        .header-title {
            text-align: center;
            margin-bottom: 10px;
        }
        .header-title h3 {
            font-size: 11pt !important;
            margin: 5px 0;
        }
        .header-title h4 {
            font-size: 10pt !important;
            margin: 5px 0;
        }
        .section-title {
            background-color: #f2f2f2;
            font-weight: bold;
            padding: 5px;
            margin-top: 10px;
            font-size: 11pt !important;
        }
        .audiogram-container {
            position: relative;
            height: 250px;
            width: 100%;
            overflow: hidden;
        }
        .footer-img-container {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            text-align: center;
            margin: 0 0.5cm;
            height: 60px;
        }
        .footer-img-container img {
            width: 100%;
            height: auto;
            max-height: 60px;
        }
        .no-print {
            margin-top: 20px;
            text-align: center;
        }
        .print-button {
            padding: 8px 15px;
            background-color: #4CAF50;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
        }
        .signature-section {
            margin-top: 30px;
        }
        .signature-container {
            float: right;
            text-align: center;
            width: 200px;
        }
        .qr-code {
            width: 80px;
            height: 80px;
            margin: 0 auto;
        }
        .signature-table {
            width: 100%;
            border: none;
        }
        .signature-table td {
            border: none;
            padding: 0;
        }
        .doctor-name {
            margin-top: 10px;
            font-weight: bold;
            font-size: 11pt !important;
        }
        .kesimpulan {
            padding: 8px;
            border: 1px solid #ddd;
            min-height: 80px;
            font-size: 11pt !important;
        }
        /* New styles for side-by-side tables and charts */
        .tables-container {
            display: flex;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 15px;
        }
        .ear-table {
            flex: 1;
            min-width: 0;
        }
        .ear-title {
            background-color: #e9ecef;
            font-weight: bold;
            text-align: center;
            padding: 8px;
            border: 1px solid #ddd;
            border-bottom: none;
        }
        .charts-container {
            display: flex;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 15px;
        }
        .ear-chart {
            flex: 1;
            min-width: 0;
        }
        .chart-title {
            background-color: #e9ecef;
            font-weight: bold;
            text-align: center;
            padding: 8px;
            margin-bottom: 5px;
            border: 1px solid #ddd;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <?php include '../includes/header_cetak.php'; ?>
        </div>

        <div class="header-title">
            <h3>HASIL PEMERIKSAAN AUDIOMETRI</h3>
            <h4>Medical Check Up</h4>
        </div>

        <table class="patient-info">
            <tr>
                <td width="20%"><strong>Nama</strong></td>
                <td width="30%"><?= htmlspecialchars($data['nm_pasien']) ?></td>
                <td width="20%"><strong>Instansi/Perusahaan</strong></td>
                <td width="30%"><?= htmlspecialchars($perusahaan) ?></td>
            </tr>
            <tr>
                <td><strong>No. RM</strong></td>
                <td><?= htmlspecialchars($data['no_rkm_medis']) ?></td>
                <td><strong>NIP/Departemen</strong></td>
                <td><?= htmlspecialchars($nip_departemen) ?></td>
            </tr>
            <tr>
                <td><strong>Umur/Jenis Kelamin</strong></td>
                <td><?= htmlspecialchars($umur) ?>/<?= htmlspecialchars($jenis_kelamin) ?></td>
                <td><strong>Jenis Pekerjaan</strong></td>
                <td><?= htmlspecialchars($jenis_pekerjaan) ?></td>
            </tr>
            <tr>
                <td><strong>Tanggal MCU</strong></td>
                <td><?= date('d-m-Y', strtotime($data['tanggal_registrasi'])) ?></td>
                <td><strong>Tanggal Pemeriksaan</strong></td>
                <td><?= date('d-m-Y', strtotime($data['tanggal_periksa'])) ?></td>
            </tr>
         </table>

        <div class="section-title">AIR CONDUCTION (dB HL)</div>
        
        <!-- Side by side charts for Air Conduction - KIRI di KIRI, KANAN di KANAN -->
        <div class="charts-container">
            <!-- Telinga KIRI Chart - DI KIRI -->
            <div class="ear-chart">
                <div class="chart-title">TELINGA KIRI (X)</div>
                <div class="audiogram-container">
                    <canvas id="airChartKiri"></canvas>
                </div>
            </div>
            
            <!-- Telinga KANAN Chart - DI KANAN -->
            <div class="ear-chart">
                <div class="chart-title">TELINGA KANAN (O)</div>
                <div class="audiogram-container">
                    <canvas id="airChartKanan"></canvas>
                </div>
            </div>
        </div>
        
        <!-- Side by side tables for Air Conduction - KIRI di KIRI, KANAN di KANAN -->
        <div class="tables-container">
            <!-- Telinga KIRI Table - DI KIRI -->
            <div class="ear-table">
                <div class="ear-title">TELINGA KIRI (X)</div>
                <table>
                    <thead>
                        <tr>
                            <?php foreach ($frekuensi as $f): ?>
                            <th width="14%"><?= $f ?> Hz</th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <?php foreach ($kiri as $v): ?>
                            <td><?= $v ?></td>
                            <?php endforeach; ?>
                        </tr>
                    </tbody>
                </table>
            </div>
            
            <!-- Telinga KANAN Table - DI KANAN -->
            <div class="ear-table">
                <div class="ear-title">TELINGA KANAN (O)</div>
                <table>
                    <thead>
                        <tr>
                            <?php foreach ($frekuensi as $f): ?>
                            <th width="14%"><?= $f ?> Hz</th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <?php foreach ($kanan as $v): ?>
                            <td><?= $v ?></td>
                            <?php endforeach; ?>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <?php if ($has_bc_data): ?>
        <div class="page-break"></div>
        <div class="container">
            <div class="header">
                <?php include '../includes/header_cetak.php'; ?>
            </div>

            <div class="header-title">
                <h3>HASIL PEMERIKSAAN AUDIOMETRI - Page 2</h3>
                <h4>Medical Check Up</h4>
            </div>

            <table class="patient-info">
                <tr>
                    <td width="20%"><strong>Nama</strong></td>
                    <td width="30%"><?= htmlspecialchars($data['nm_pasien']) ?></td>
                    <td width="20%"><strong>Instansi/Perusahaan</strong></td>
                    <td width="30%"><?= htmlspecialchars($perusahaan) ?></td>
                </tr>
                <tr>
                    <td><strong>No. RM</strong></td>
                    <td><?= htmlspecialchars($data['no_rkm_medis']) ?></td>
                    <td><strong>NIP/Departemen</strong></td>
                    <td><?= htmlspecialchars($nip_departemen) ?></td>
                </tr>
                <tr>
                    <td><strong>Umur/Jenis Kelamin</strong></td>
                    <td><?= htmlspecialchars($umur) ?>/<?= htmlspecialchars($jenis_kelamin) ?></td>
                    <td><strong>Jenis Pekerjaan</strong></td>
                    <td><?= htmlspecialchars($jenis_pekerjaan) ?></td>
                </tr>
                <tr>
                    <td><strong>Tanggal MCU</strong></td>
                    <td><?= date('d-m-Y', strtotime($data['tanggal_registrasi'])) ?></td>
                    <td><strong>Tanggal Pemeriksaan</strong></td>
                    <td><?= date('d-m-Y', strtotime($data['tanggal_periksa'])) ?></td>
                </tr>
             </table>

            <div class="section-title">BONE CONDUCTION (dB HL)</div>
            
            <!-- Side by side charts for Bone Conduction - KIRI di KIRI, KANAN di KANAN -->
            <div class="charts-container">
                <!-- Telinga KIRI Chart - DI KIRI -->
                <div class="ear-chart">
                    <div class="chart-title">TELINGA KIRI (>)</div>
                    <div class="audiogram-container">
                        <canvas id="boneChartKiri"></canvas>
                    </div>
                </div>
                
                <!-- Telinga KANAN Chart - DI KANAN -->
                <div class="ear-chart">
                    <div class="chart-title">TELINGA KANAN (<)</div>
                    <div class="audiogram-container">
                        <canvas id="boneChartKanan"></canvas>
                    </div>
                </div>
            </div>
            
            <!-- Side by side tables for Bone Conduction - KIRI di KIRI, KANAN di KANAN -->
            <div class="tables-container">
                <!-- Telinga KIRI Table - DI KIRI -->
                <div class="ear-table">
                    <div class="ear-title">TELINGA KIRI (>)</div>
                    <table>
                        <thead>
                            <tr>
                                <?php foreach ($frekuensi_bc as $f): ?>
                                <th width="20%"><?= $f ?> Hz</th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <?php foreach ($bc_kiri as $v): ?>
                                <td><?= $v ?></td>
                                <?php endforeach; ?>
                            </tr>
                        </tbody>
                    </table>
                </div>
                
                <!-- Telinga KANAN Table - DI KANAN -->
                <div class="ear-table">
                    <div class="ear-title">TELINGA KANAN (<)</div>
                    <table>
                        <thead>
                            <tr>
                                <?php foreach ($frekuensi_bc as $f): ?>
                                <th width="20%"><?= $f ?> Hz</th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <?php foreach ($bc_kanan as $v): ?>
                                <td><?= $v ?></td>
                                <?php endforeach; ?>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

        <div class="section-title">KESIMPULAN</div>
        <div class="kesimpulan">
            <?= !empty($data['hasil_diagnosa']) ? nl2br(htmlspecialchars($data['hasil_diagnosa'])) : '<em>-</em>' ?>
        </div>

        <div class="signature-section">
            <table class="signature-table">
                <tr>
                    <td></td>
                    <td style="width: 200px; text-align: center;">
                        <p>Mengetahui,</p>
                        <div class="qr-code">
                            <img src="<?= $qrCodeUrl ?>" alt="QR Code" style="width: 100%; height: auto;">
                        </div>
                        <p class="doctor-name"><?= $nama_dokter ?></p>
                    </td>
                </tr>
            </table>
        </div>
    </div>

    <div class="footer-img-container">
        <img src="../images/footer.png" alt="Footer">
    </div>

    <div class="no-print">
        <button onclick="window.print()" class="print-button">Cetak Laporan</button>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
    const fixedYValues = [-5,0,5,10,15,20,25,30,35,40,45,50,55,60,65,70,75,80,85,90,95,100,105,110,115,120];

    function createTextMarker(symbol, color) {
        const canvas = document.createElement('canvas');
        canvas.width = 20;
        canvas.height = 20;
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = color;
        ctx.font = 'bold 16px Arial';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText(symbol, 10, 10);
        return canvas;
    }

    function renderSingleEarAudiogram(chartId, labels, earData, earLabel, pointStyle, pointColor, isBone = false) {
        const ctx = document.getElementById(chartId).getContext('2d');
        
        new Chart(ctx, {
            type: 'line',
            data: {
                labels: labels,
                datasets: [
                    {
                        label: earLabel,
                        data: earData,
                        borderColor: pointColor,
                        backgroundColor: 'transparent',
                        pointBackgroundColor: pointColor,
                        pointStyle: pointStyle,
                        pointRadius: 6,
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
                        min: -10,
                        max: 120,
                        reverse: true,
                        title: { 
                            display: true, 
                            text: 'dB HL',
                            font: { weight: 'bold', size: 10 }
                        },
                        ticks: {
                            stepSize: 5,
                            callback: function(value) {
                                return value;
                            },
                            font: { size: 8 }
                        },
                        grid: {
                            color: function(context) {
                                return fixedYValues.includes(context.tick.value) ? 'rgba(0,0,0,0.3)' : 'rgba(0,0,0,0.1)';
                            }
                        }
                    },
                    x: {
                        title: { 
                            display: true, 
                            text: 'Frekuensi (Hz)',
                            font: { weight: 'bold', size: 10 }
                        },
                        ticks: { font: { size: 8 } }
                    }
                },
                plugins: {
                    legend: {
                        position: 'top',
                        labels: {
                            usePointStyle: true,
                            padding: 15,
                            font: {
                                size: 9,
                                weight: 'bold'
                            }
                        }
                    }
                }
            }
        });
    }

    // Render air conduction graphs - KIRI di KIRI, KANAN di KANAN
    renderSingleEarAudiogram(
        'airChartKiri', 
        <?= json_encode($frekuensi) ?>, 
        <?= json_encode($kiri) ?>, 
        'Kiri (X)', 
        'crossRot',
        '#3366FF'
    );

    renderSingleEarAudiogram(
        'airChartKanan', 
        <?= json_encode($frekuensi) ?>, 
        <?= json_encode($kanan) ?>, 
        'Kanan (O)', 
        'circle',
        '#FF3333'
    );

    <?php if ($has_bc_data): ?>
    // Render bone conduction graphs - KIRI di KIRI, KANAN di KANAN
    renderSingleEarAudiogram(
        'boneChartKiri', 
        <?= json_encode($frekuensi_bc) ?>, 
        <?= json_encode($bc_kiri) ?>, 
        'Kiri (>)', 
        createTextMarker('>', '#3366FF'),
        '#3366FF',
        true
    );

    renderSingleEarAudiogram(
        'boneChartKanan', 
        <?= json_encode($frekuensi_bc) ?>, 
        <?= json_encode($bc_kanan) ?>, 
        'Kanan (<)', 
        createTextMarker('<', '#FF3333'),
        '#FF3333',
        true
    );
    <?php endif; ?>

    window.onload = function() {
        setTimeout(function() {
            window.print();
        }, 500);
    };
    
    window.onafterprint = function() {
        setTimeout(function() {
            window.close();
        }, 1000);
    };
    </script>
</body>
</html>
