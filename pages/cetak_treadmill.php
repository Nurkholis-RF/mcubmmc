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
    // Mengubah query untuk menggunakan registrasi_mcu_id
    $query = $koneksi->prepare("SELECT 
        t.*,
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
        FROM treadmill t 
        JOIN pasien p ON t.no_rkm_medis = p.no_rkm_medis
        JOIN registrasi_mcu rm ON t.registrasi_mcu_id = rm.id
        LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
        WHERE t.registrasi_mcu_id = ?");
    
    $query->bind_param("i", $registrasi_mcu_id);
    $query->execute();
    $result = $query->get_result();
    $data = $result->fetch_assoc();

    if (!$data) {
        throw new Exception("Data treadmill tidak ditemukan");
    }

    // Variabel-variabel berikut TIDAK DIUBAH
    $jenis_kelamin = ($data['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
    $umur = $data['umur'] . ' tahun';
    $umur_pasien = (int)$data['umur'];
    $perusahaan = !empty($data['perusahaan']) ? $data['perusahaan'] : '-';
    $nip_departemen = !empty($data['nip']) ? $data['nip'] : '-';
    $jenis_pekerjaan = !empty($data['pekerjaan']) ? $data['pekerjaan'] : '-';
    
    // Calculate HR Peak percentage
    $hr_peak = (int)$data['hr_peak'];
    $max_predicted_hr = 220 - $umur_pasien;
    if ($max_predicted_hr > 0) {
        $hr_peak_percent = round(($hr_peak / $max_predicted_hr) * 100);
    } else {
        $hr_peak_percent = 'N/A';
    }
    
    // Calculate Duke Treadmill Score
    $exercise_duration = (float)$data['total_duration']; // in minutes
    $angina_index = 0; // default to no angina
    $st_depression = isset($data['st_depression_mm']) ? (float)$data['st_depression_mm'] : 0; // in mm

    // Determine angina index based on chest pain data
    if (stripos($data['chest_pain'], 'exercise') !== false) {
        $angina_index = 1; // chest pain during test but didn't stop
    }
    if (stripos($data['chest_pain'], 'stopped') !== false) {
        $angina_index = 2; // chest pain caused test to stop
    }

    $duke_score = $exercise_duration - (5 * $angina_index) - (4 * $st_depression);

    // Format Duke Score display
    if ($duke_score >= 5) {
        $duke_display = number_format($duke_score, 1) . " (low risk, >99% 4-year survival)";
    } elseif ($duke_score >= -10) {
        $duke_display = number_format($duke_score, 1) . " (moderate risk)";
    } else {
        $duke_display = number_format($duke_score, 1) . " (high risk)";
    }

    // Doctor information
    $nama_dokter = "dr. Alamanco Kardinov, Sp.JP";
    $sip_dokter = "Dokter Spesialis Jantung dan Pembuluh Darah";

    $qrData = "TREADMILL|ID:".$data['id']."|RM:" . $data['no_rkm_medis'] . "|TGL:" . date('Ymd', strtotime($data['tanggal_periksa']));
    $qrCodeUrl = generateQRCode($qrData);

} catch (Exception $e) {
    error_log("Error: " . $e->getMessage());
    $qrError = "Gagal membuat QR Code: " . $e->getMessage();
}
?>

<!-- HTML dan CSS TIDAK DIUBAH sama sekali -->
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak Hasil Treadmill Stress Test</title>
    <style>
        @page {
            size: A4;
            margin: 1cm 1.5cm 2cm;
        }
        body {
            font-family: Arial, sans-serif;
            font-size: 11pt;
            margin: 0;
            padding: 0;
        }
        .page {
            width: 100%;
            min-height: 27.7cm;
            position: relative;
        }
        .container {
            margin: 0 1.5cm;
            padding-bottom: 2cm;
        }
        .header {
            margin-bottom: 10px;
        }
        .header-title {
            text-align: center;
            margin-bottom: 10px;
        }
        .header-title h3 {
            margin: 5px 0;
            font-size: 12pt;
        }
        .header-title h4 {
            margin: 5px 0;
            font-size: 11pt;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }
        table, th, td {
            border: 1px solid #ddd;
        }
        th, td {
            padding: 4px;
            text-align: left;
            vertical-align: top;
        }
        .section-title {
            background-color: #f2f2f2;
            font-weight: bold;
            padding: 5px;
            margin-top: 10px;
            text-align: left;
        }
        .patient-info td {
            padding: 3px;
            text-align: left;
        }
        .footer {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            text-align: center;
            height: 1.5cm;
            margin: 0 1.5cm;
        }
        .footer img {
            width: 100%;
            height: auto;
            max-height: 1.5cm;
        }
        .interpretation {
            margin-top: 10px;
            padding: 8px;
            background-color: #f8f9fa;
            border-left: 3px solid #007bff;
            text-align: left;
        }
        .ttd-section {
            margin-top: 20px;
            text-align: right;
        }
        .ttd-container {
            display: inline-block;
            text-align: center;
            margin-left: 50px;
        }
        .ttd-name {
            font-weight: bold;
            margin-bottom: 5px;
            text-align: center;
        }
        .ttd-line {
            width: 200px;
            height: 1px;
            border-bottom: 1px solid #000;
            margin: 0 auto 5px;
        }
        .ttd-sip {
            font-size: 8pt;
            text-align: center;
        }
        .qr-code-container {
            width: 100px;
            height: 100px;
            margin: 0 auto 10px;
            border: 1px solid #ddd;
        }
        .qr-code-container img {
            width: 100%;
            height: auto;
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
        .result-table td {
            text-align: left;
        }
        @media print {
            .no-print {
                display: none;
            }
            .footer {
                position: fixed;
                bottom: 0;
            }
        }
    </style>
</head>
<body>
    <div class="page">
        <div class="container">
            <div class="header">
                <?php include __DIR__ . '/../includes/header_cetak.php'; ?>
            </div>
            
            <div class="header-title">
                <h3>HASIL PEMERIKSAAN TREADMILL STRESS TEST</h3>
                <h4>Medical Check Up</h4>
            </div>
            
            <table class="patient-info">
                <tr>
                    <td width="18%"><strong>Nama</strong></td>
                    <td width="27%"><?= htmlspecialchars($data['nm_pasien']) ?></td>
                    <td width="18%"><strong>Instansi/Perusahaan</strong></td>
                    <td width="27%"><?= htmlspecialchars($perusahaan) ?></td>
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
            
            <div class="section-title">HASIL TREADMILL STRESS TEST</div>
            <table class="result-table">
                <tr>
                    <td width="30%"><strong>Total Duration</strong></td>
                    <td width="70%"><?= htmlspecialchars($data['total_duration']) ?> menit</td>
                </tr>
                <tr>
                    <td width="30%"><strong>METS</strong></td>
                    <td width="70%"><?= htmlspecialchars($data['mets']) ?></td>
                </tr>
                <tr>
                    <td width="30%"><strong>HR Peak</strong></td>
                    <td width="70%"><?= htmlspecialchars($data['hr_peak']) ?> bpm (<?= $hr_peak_percent ?>% of max age-predicted HR)</td>
                </tr>
                <tr>
                    <td width="30%"><strong>Reference ECG</strong></td>
                    <td width="70%"><?= htmlspecialchars($data['reference_ecg']) ?></td>
                </tr>
                <tr>
                    <td width="30%"><strong>Fitness Classification</strong></td>
                    <td width="70%"><?= htmlspecialchars($data['fitness_classification']) ?></td>
                </tr>
                <tr>
                    <td width="30%"><strong>Functional Capacity</strong></td>
                    <td width="70%"><?= htmlspecialchars($data['functional_capacity']) ?></td>
                </tr>
                <tr>
                    <td width="30%"><strong>HR Response to Exercise</strong></td>
                    <td width="70%"><?= htmlspecialchars($data['hr_response']) ?></td>
                </tr>
                <tr>
                    <td width="30%"><strong>BP Response to Exercise</strong></td>
                    <td width="70%"><?= htmlspecialchars($data['bp_response']) ?></td>
                </tr>
                <tr>
                    <td width="30%"><strong>HR Recovery Response</strong></td>
                    <td width="70%"><?= htmlspecialchars($data['hr_recovery']) ?></td>
                </tr>
                <tr>
                    <td width="30%"><strong>Chest Pain</strong></td>
                    <td width="70%"><?= htmlspecialchars($data['chest_pain']) ?></td>
                </tr>
                <tr>
                    <td width="30%"><strong>Arrhythmia</strong></td>
                    <td width="70%"><?= htmlspecialchars($data['arrhythmia']) ?></td>
                </tr>
                <tr>
                    <td width="30%"><strong>ST Changes</strong></td>
                    <td width="70%"><?= htmlspecialchars($data['st_changes']) ?></td>
                </tr>
                <?php if (!empty($data['st_changes_description'])): ?>
                <tr>
                    <td width="30%"><strong>Keterangan ST Changes</strong></td>
                    <td width="70%"><?= nl2br(htmlspecialchars($data['st_changes_description'])) ?></td>
                </tr>
                <?php endif; ?>
                <tr>
                    <td width="30%"><strong>Duke Treadmill Score</strong></td>
                    <td width="70%"><?= $duke_display ?></td>
                </tr>
            </table>

            <div class="section-title">Overall impression </div>
            <div class="interpretation">
                <?= nl2br(htmlspecialchars($data['impression'])) ?>
            </div>

            <div class="section-title">Recommendation</div>
            <div class="interpretation">
                <?= nl2br(htmlspecialchars($data['recommendation'] ?? '')) ?>
            </div>

            <div class="ttd-section">
                <div class="ttd-container">
                    <p style="text-align: center;">Mengetahui</p>
                    <?php if (isset($qrCodeUrl)): ?>
                        <div class="qr-code-container">
                            <img src="<?= $qrCodeUrl ?>" alt="QR Code">
                        </div>
                    <?php else: ?>
                        <div style="width:100px;height:100px;background-color:#f8d7da;color:#721c24;margin:0 auto 10px;">
                            <?= isset($qrError) ? htmlspecialchars($qrError) : 'QR Code tidak tersedia' ?>
                        </div>
                    <?php endif; ?>
                    <div class="ttd-name"><?= $nama_dokter ?></div>
                    <div class="ttd-line"></div>
                    <div class="ttd-sip"><?= $sip_dokter ?></div>
                </div>
            </div>
        </div>
        
        <div class="footer">
            <img src="/emcu/images/footer.png" alt="Footer">
        </div>
    </div>

    <?php if (!$is_print_all): ?>
    <div class="no-print">
        <button onclick="window.print()" class="print-button">Cetak Laporan</button>
        <button onclick="window.close()" style="padding: 8px 15px; background-color: #6c757d; color: white; border: none; border-radius: 4px; cursor: pointer; margin-left: 10px;">Tutup</button>
    </div>
    <?php endif; ?>

    <script>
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
