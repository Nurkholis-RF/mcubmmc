<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include '../conf/koneksi.php';

// --- LOGIKA UNTUK MENANGANI UPDATE HASIL DIAGNOSA (DIJALANKAN JIKA ADA POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $response = ['status' => 'error', 'message' => 'Permintaan tidak valid.'];

    $audiometri_id = $_POST['audiometri_id'] ?? null;
    $hasil_diagnosa = $_POST['hasil_diagnosa'] ?? null;

    if (empty($audiometri_id)) {
        $response['message'] = 'ID audiometri tidak ditemukan.';
    } elseif (empty($hasil_diagnosa)) {
        $response['message'] = 'Hasil diagnosa tidak boleh kosong.';
    } else {
        try {
            // Hanya update kolom hasil_diagnosa
            $sql = "UPDATE audiometri SET hasil_diagnosa = ? WHERE id = ?";
            $stmt = $koneksi->prepare($sql);
            $stmt->bind_param("si", $hasil_diagnosa, $audiometri_id);
            
            if ($stmt->execute()) {
                $response['status'] = 'success';
                $response['message'] = 'Hasil diagnosa berhasil diperbarui.';
            } else {
                throw new Exception("Gagal memperbarui hasil diagnosa: " . $stmt->error);
            }
        } catch (Exception $e) {
            $response['message'] = $e->getMessage();
        }
    }
    echo json_encode($response);
    exit;
}

// --- LOGIKA UNTUK MENAMPILKAN FORM (DIJALANKAN JIKA TIDAK ADA POST) ---
 $registrasi_mcu_id = $_GET['registrasi_mcu_id'] ?? null;
 $no_rkm_medis = $_GET['no_rkm_medis'] ?? null;

if (empty($registrasi_mcu_id) || empty($no_rkm_medis)) {
    die('<div class="alert alert-danger">Error: Parameter registrasi_mcu_id atau no_rkm_medis tidak valid.</div>');
}

// Cek apakah data audiometri sudah ada. Jika belum, tampilkan error.
 $sql_cek = "SELECT * FROM audiometri WHERE registrasi_mcu_id = ?";
 $stmt_cek = $koneksi->prepare($sql_cek);
 $stmt_cek->bind_param("i", $registrasi_mcu_id);
 $stmt_cek->execute();
 $result_cek = $stmt_cek->get_result();
 $data_audiometri = $result_cek->fetch_assoc();

if (!$data_audiometri) {
    die('<div class="alert alert-danger text-center"><i class="fas fa-exclamation-triangle fa-3x"></i><br><br>Data audiometri untuk pasien ini belum tersedia. Silakan input data pemeriksaan terlebih dahulu.</div>');
}

// Jika data ada, lanjutkan menampilkan form edit
 $is_edit_mode = true; // Mode ini selalu edit karena data sudah ada

 $query_pasien = $koneksi->prepare("SELECT p.nm_pasien, p.jk, p.umur, IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan, r.tanggal FROM registrasi_mcu r JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan WHERE r.id = ?");
 $query_pasien->bind_param("i", $registrasi_mcu_id);
 $query_pasien->execute();
 $pasien = $query_pasien->get_result()->fetch_assoc();

if (!$pasien) {
    die('<div class="alert alert-danger">Error: Data registrasi pasien tidak ditemukan.</div>');
}

 $jenis_kelamin = ($pasien['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';

// Siapkan data untuk grafik
 $frekuensi = [250, 500, 1000, 2000, 4000, 6000, 8000];
 $frekuensi_bc = [250, 500, 1000, 2000, 4000];

 $kanan = array_map('intval', [
    $data_audiometri['kanan_250'], $data_audiometri['kanan_500'], $data_audiometri['kanan_1000'],
    $data_audiometri['kanan_2000'], $data_audiometri['kanan_4000'], $data_audiometri['kanan_6000'], $data_audiometri['kanan_8000']
]);

 $kiri = array_map('intval', [
    $data_audiometri['kiri_250'], $data_audiometri['kiri_500'], $data_audiometri['kiri_1000'],
    $data_audiometri['kiri_2000'], $data_audiometri['kiri_4000'], $data_audiometri['kiri_6000'], $data_audiometri['kiri_8000']
]);

 $bc_kanan = array_map('intval', [
    $data_audiometri['bc_kanan_250'], $data_audiometri['bc_kanan_500'], $data_audiometri['bc_kanan_1000'], 
    $data_audiometri['bc_kanan_2000'], $data_audiometri['bc_kanan_4000']
]);

 $bc_kiri = array_map('intval', [
    $data_audiometri['bc_kiri_250'], $data_audiometri['bc_kiri_500'], $data_audiometri['bc_kiri_1000'],
    $data_audiometri['bc_kiri_2000'], $data_audiometri['bc_kiri_4000']
]);

 $has_bc_data = (array_sum($bc_kanan) + array_sum($bc_kiri)) > 0;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Hasil Diagnosa Audiometri - <?= htmlspecialchars($pasien['nm_pasien']) ?></title>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        :root { 
            --primary-color: #004085; 
            --secondary-color: #6c757d; 
            --light-color: #f8f9fa; 
            --dark-color: #212529; 
            --border-radius: 8px; 
            --box-shadow: 0 4px 15px rgba(0,0,0,0.1); 
        }
        
        body { 
            font-family: 'Inter', sans-serif; 
            background-color: #e9ecef; 
            margin: 0; 
            padding: 20px; 
            color: #343a40; 
        }
        
        .main-container { 
            max-width: 1400px; 
            margin: 0 auto; 
            background-color: #ffffff; 
            border-radius: var(--border-radius); 
            box-shadow: var(--box-shadow); 
            overflow: hidden; 
            position: relative; 
        }
        
        .header { 
            background-color: var(--primary-color); 
            color: white; 
            padding: 25px 30px; 
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
        }
        
        .header h1 { 
            margin: 0; 
            font-size: 1.8rem; 
            font-weight: 600; 
        }
        
        .header .status-badge { 
            background-color: rgba(255,255,255,0.2); 
            color: white; 
            padding: 8px 15px; 
            border-radius: 20px; 
            font-size: 0.9rem; 
            font-weight: 500; 
        }
        
        .content { 
            padding: 30px; 
        }
        
        .patient-info { 
            background-color: var(--light-color); 
            border-radius: var(--border-radius); 
            padding: 25px; 
            margin-bottom: 30px; 
            border-left: 5px solid var(--primary-color); 
        }
        
        .patient-info h2 { 
            margin-top: 0; 
            margin-bottom: 15px; 
            font-size: 1.3rem; 
            color: var(--dark-color); 
        }
        
        .patient-info p { 
            margin: 8px 0; 
            font-size: 1rem; 
            color: var(--secondary-color); 
        }
        
        .patient-info strong { 
            color: var(--dark-color); 
        }
        
        .data-section { 
            margin-bottom: 30px; 
        }
        
        .section-title { 
            font-size: 1.3rem; 
            margin-bottom: 20px; 
            color: var(--dark-color); 
            border-bottom: 2px solid #e9ecef; 
            padding-bottom: 10px; 
            display: flex; 
            align-items: center; 
        }
        
        .section-title i { 
            margin-right: 10px; 
            color: var(--primary-color); 
        }
        
        .data-grid { 
            display: grid; 
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); 
            gap: 15px; 
        }
        
        .data-item { 
            background-color: #f8f9fa; 
            padding: 15px; 
            border-radius: 6px; 
            border: 1px solid #dee2e6; 
        }
        
        .data-item label { 
            display: block; 
            font-weight: 600; 
            margin-bottom: 8px; 
            color: var(--dark-color); 
            font-size: 0.9rem; 
            text-transform: uppercase; 
            color: #6c757d;
        }
        
        .data-item .value { 
            font-size: 1.1rem; 
            color: #495057; 
            padding: 5px 0;
        }
        
        .form-group { 
            margin-bottom: 1.5rem; 
        }
        
        .form-group label { 
            display: block; 
            font-weight: 600; 
            margin-bottom: 0.5rem; 
            color: var(--dark-color); 
            font-size: 1.1rem;
        }
        
        .form-control { 
            display: block; 
            width: 100%; 
            padding: 0.375rem 0.75rem; 
            font-size: 1rem; 
            font-weight: 400; 
            line-height: 1.5; 
            color: #495057; 
            background-color: #fff; 
            background-clip: padding-box; 
            border: 1px solid #ced4da; 
            border-radius: 0.25rem; 
            transition: border-color 0.15s ease-in-out, box-shadow 0.15s ease-in-out; 
        }
        
        .form-control:focus { 
            color: #495057; 
            background-color: #fff; 
            border-color: #80bdff; 
            outline: 0; 
            box-shadow: 0 0 0 0.2rem rgba(0, 123, 255, 0.25); 
        }
        
        textarea.form-control { 
            min-height: 150px; 
            resize: vertical; 
        }
        
        .close-btn { 
            position: absolute; 
            top: 20px; 
            right: 20px; 
            background: rgba(255,255,255,0.2); 
            border: none; 
            color: white; 
            width: 40px; 
            height: 40px; 
            border-radius: 50%; 
            display: flex; 
            align-items: center; 
            justify-content: center; 
            cursor: pointer; 
            font-size: 1.2rem; 
            transition: background-color 0.2s; 
        }
        
        .close-btn:hover { 
            background: rgba(255,255,255,0.4); 
        }
        
        .action-buttons { 
            text-align: right; 
            margin-top: 2rem; 
        }
        
        .btn { 
            display: inline-block; 
            font-weight: 500; 
            text-align: center; 
            vertical-align: middle; 
            user-select: none; 
            background-color: transparent; 
            border: 1px solid transparent; 
            padding: 0.375rem 0.75rem; 
            font-size: 1rem; 
            line-height: 1.5; 
            border-radius: 0.25rem; 
            transition: color 0.15s ease-in-out, background-color 0.15s ease-in-out, border-color 0.15s ease-in-out, box-shadow 0.15s ease-in-out; 
        }
        
        .btn-primary { 
            color: #fff; 
            background-color: #007bff; 
            border-color: #007bff; 
        }
        
        .btn-primary:hover { 
            color: #fff; 
            background-color: #0069d9; 
            border-color: #0062cc; 
        }
        
        .btn-secondary { 
            color: #fff; 
            background-color: #6c757d; 
            border-color: #6c757d; 
        }
        
        .btn-secondary:hover { 
            color: #fff; 
            background-color: #5a6268; 
            border-color: #545b62; 
        }
        
        /* Styles for audiogram charts */
        .audiogram-section {
            margin-bottom: 30px;
        }
        
        .audiogram-container {
            display: flex;
            justify-content: space-between;
            gap: 20px;
            margin-bottom: 20px;
        }
        
        .ear-chart {
            flex: 1;
            background-color: #fff;
            border: 1px solid #dee2e6;
            border-radius: 8px;
            padding: 15px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
        }
        
        .chart-title {
            text-align: center;
            font-weight: 600;
            margin-bottom: 10px;
            color: var(--primary-color);
        }
        
        .chart-canvas {
            height: 250px;
            width: 100%;
        }
        
        .data-tables {
            display: flex;
            justify-content: space-between;
            gap: 20px;
        }
        
        .ear-table {
            flex: 1;
        }
        
        .table-title {
            background-color: #e9ecef;
            font-weight: 600;
            text-align: center;
            padding: 8px;
            border: 1px solid #dee2e6;
            border-bottom: none;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
        }
        
        table, th, td {
            border: 1px solid #dee2e6;
        }
        
        th, td {
            padding: 8px;
            text-align: center;
        }
        
        th {
            background-color: #f8f9fa;
            font-weight: 600;
        }
        
        /* Responsive adjustments */
        @media (max-width: 1200px) {
            .audiogram-container, .data-tables {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
    <div class="main-container">
        <button class="close-btn" onclick="window.close()" title="Tutup Jendela"><i class="fas fa-times"></i></button>
        <header class="header">
            <h1><i class="fas fa-stethoscope me-3"></i>Edit Hasil Diagnosa Audiometri</h1>
            <span class="status-badge"><i class="fas fa-edit"></i> Mode Edit Diagnosa</span>
        </header>
        <div class="content">
            <div class="patient-info">
                <h2><i class="fas fa-user-injured me-2"></i>Informasi Pasien</h2>
                <p><strong>Nama Lengkap:</strong> <?= htmlspecialchars($pasien['nm_pasien']) ?></p>
                <p><strong>No. Rekam Medis:</strong> <?= htmlspecialchars($no_rkm_medis) ?></p>
                <p><strong>Jenis Kelamin & Umur:</strong> <?= $jenis_kelamin ?>, <?= htmlspecialchars($pasien['umur']) ?> Tahun</p>
                <p><strong>Asal Perusahaan:</strong> <?= htmlspecialchars($pasien['perusahaan']) ?></p>
            </div>

            <div class="audiogram-section">
                <h3 class="section-title"><i class="fas fa-chart-line"></i>Grafik Audiogram</h3>
                
                <!-- Grafik Air Conduction -->
                <div class="audiogram-container">
                    <div class="ear-chart">
                        <div class="chart-title">TELINGA KIRI (X)</div>
                        <div class="chart-canvas">
                            <canvas id="airChartKiri"></canvas>
                        </div>
                    </div>
                    <div class="ear-chart">
                        <div class="chart-title">TELINGA KANAN (O)</div>
                        <div class="chart-canvas">
                            <canvas id="airChartKanan"></canvas>
                        </div>
                    </div>
                </div>
                
                <!-- Tabel Air Conduction -->
                <div class="data-tables">
                    <div class="ear-table">
                        <div class="table-title">TELINGA KIRI (X)</div>
                        <table>
                            <thead>
                                <tr>
                                    <?php foreach ($frekuensi as $f): ?>
                                    <th><?= $f ?> Hz</th>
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
                    <div class="ear-table">
                        <div class="table-title">TELINGA KANAN (O)</div>
                        <table>
                            <thead>
                                <tr>
                                    <?php foreach ($frekuensi as $f): ?>
                                    <th><?= $f ?> Hz</th>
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
                <!-- Grafik Bone Conduction -->
                <div class="audiogram-container" style="margin-top: 20px;">
                    <div class="ear-chart">
                        <div class="chart-title">TELINGA KIRI (>)</div>
                        <div class="chart-canvas">
                            <canvas id="boneChartKiri"></canvas>
                        </div>
                    </div>
                    <div class="ear-chart">
                        <div class="chart-title">TELINGA KANAN (<)</div>
                        <div class="chart-canvas">
                            <canvas id="boneChartKanan"></canvas>
                        </div>
                    </div>
                </div>
                
                <!-- Tabel Bone Conduction -->
                <div class="data-tables">
                    <div class="ear-table">
                        <div class="table-title">TELINGA KIRI (>)</div>
                        <table>
                            <thead>
                                <tr>
                                    <?php foreach ($frekuensi_bc as $f): ?>
                                    <th><?= $f ?> Hz</th>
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
                    <div class="ear-table">
                        <div class="table-title">TELINGA KANAN (<)</div>
                        <table>
                            <thead>
                                <tr>
                                    <?php foreach ($frekuensi_bc as $f): ?>
                                    <th><?= $f ?> Hz</th>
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
            </div>

            <form id="formAudiometri" action="" method="POST">
                <input type="hidden" name="audiometri_id" value="<?= htmlspecialchars($data_audiometri['id']) ?>">

                <div class="data-section">
                    <h3 class="section-title"><i class="fas fa-file-medical-alt"></i>Hasil Diagnosa (Editable)</h3>
                    <div class="form-group">
                        <textarea name="hasil_diagnosa" class="form-control" rows="6" required><?= htmlspecialchars($data_audiometri['hasil_diagnosa']) ?></textarea>
                    </div>
                </div>

                <div class="action-buttons">
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save mr-1"></i> Simpan Diagnosa</button>
                    <button type="button" class="btn btn-secondary" onclick="window.close()"><i class="fas fa-times mr-1"></i> Tutup</button>
                </div>
            </form>
        </div>
    </div>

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

    // Render air conduction graphs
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
    // Render bone conduction graphs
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

    $(document).ready(function() {
        $('#formAudiometri').on('submit', function(e) {
            e.preventDefault();
            
            var form = $(this);
            var submitBtn = form.find('button[type="submit"]');
            var formData = new FormData(form[0]);

            $.ajax({
                url: window.location.href,
                type: 'POST',
                data: formData,
                processData: false,
                contentType: false,
                dataType: 'json',
                beforeSend: function() {
                    submitBtn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-1"></i> Menyimpan...');
                },
                success: function(response) {
                    if (response.status === 'success') {
                        Swal.fire({
                            icon: 'success',
                            title: 'Berhasil!',
                            text: response.message,
                            confirmButtonText: 'OK',
                            confirmButtonColor: '#1e88e5',
                            allowOutsideClick: false,
                            allowEscapeKey: false
                        }).then((result) => {
                            if (result.isConfirmed) {
                                if (window.opener && typeof window.opener.loadPemeriksaanMenu === "function") {
                                    window.opener.loadPemeriksaanMenu('<?= $registrasi_mcu_id ?>');
                                }
                                window.close();
                            }
                        });
                    } else {
                        Swal.fire({
                            icon: 'error',
                            title: 'Gagal!',
                            text: response.message,
                            confirmButtonText: 'OK',
                            confirmButtonColor: '#d33'
                        });
                    }
                },
                error: function(xhr) {
                    let errorMsg = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : 'Terjadi kesalahan tak terduga.';
                    Swal.fire({
                        icon: 'error',
                        title: 'Kesalahan Server!',
                        text: errorMsg,
                        confirmButtonText: 'OK',
                        confirmButtonColor: '#d33'
                    });
                },
                complete: function() {
                    submitBtn.prop('disabled', false).html('<i class="fas fa-save mr-1"></i> Simpan Diagnosa');
                }
            });
        });
    });
    </script>
</body>
</html>
