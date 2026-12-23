<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
if (!isset($_SESSION['user'])) {
    header("Location: ../login.php");
    exit;
}

include __DIR__ . '/../conf/koneksi.php';
require_once __DIR__ . '/../includes/napfa_scoring.php';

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
    // Get napfa test result data based on registration ID
    $query = $koneksi->prepare("
        SELECT 
            n.*,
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
            rm.kode_perusahaan,
            d.nama as nama_dokter,
            d.jabatan as jabatan_dokter,
            d.sip as sip_dokter
        FROM napfa_results n 
        JOIN pasien p ON n.no_rkm_medis = p.no_rkm_medis
        JOIN registrasi_mcu rm ON n.registrasi_mcu_id = rm.id
        LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
        LEFT JOIN dokter d ON n.dokter_pemeriksa = d.nik
        WHERE n.registrasi_mcu_id = ?
    ");
    
    $query->bind_param("i", $registrasi_mcu_id);
    $query->execute();
    $result = $query->get_result();
    $data = $result->fetch_assoc();

    if (!$data) {
        throw new Exception("Data hasil test NAPFA tidak ditemukan");
    }

    $jenis_kelamin = ($data['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
    $umur = napfaAgeAtDate($data['tgl_lahir'], $data['tanggal_test'], $data['umur']) . ' tahun';
    $perusahaan = !empty($data['perusahaan']) ? $data['perusahaan'] : '-';
    $nip_departemen = !empty($data['nip']) ? $data['nip'] : '-';
    $jenis_pekerjaan = !empty($data['pekerjaan']) ? $data['pekerjaan'] : '-';
    
    // Doctor information
    $nama_dokter = !empty($data['nama_dokter']) ? $data['nama_dokter'] : "N/A";
    $jabatan_dokter = !empty($data['jabatan_dokter']) ? $data['jabatan_dokter'] : "N/A";
    $sip_dokter = !empty($data['sip_dokter']) ? $data['sip_dokter'] : "N/A";
    $napfa_report = napfaBuildReportResults($data);
    $napfa_scores = $napfa_report['scores'];
    $napfa_labels = $napfa_report['labels'];
    $napfa_display = [
        'sit_up' => $napfa_scores['sit_up'] > 0 ? $data['sit_up'] . ' kali' : 'Tidak dinilai',
        'sit_reach' => $napfa_scores['sit_reach'] > 0 ? number_format((float)$data['sit_reach'] / 2.54, 1) . ' inchi' : 'Tidak dinilai',
        'push_up' => $napfa_scores['push_up'] > 0 ? $data['push_up'] . ' kali' : 'Tidak dinilai',
        'broad_jump' => $napfa_scores['broad_jump'] > 0 ? $data['broad_jump'] . ' cm' : 'Tidak dinilai',
        'shuttle_run' => $napfa_scores['shuttle_run'] > 0 ? $data['shuttle_run'] . ' detik' : 'Tidak dinilai',
        'rockport' => $napfa_scores['rockport'] > 0 ? napfaFormatTime($data['run_walk_time']) . ' (menit:detik)' : 'Tidak dinilai'
    ];
    $napfa_total = $napfa_report['complete'] ? $napfa_report['total'] : '—';
    $napfa_category = $napfa_report['category'];
    $napfa_explanation = napfaCategoryExplanation($napfa_report);
    $napfa_components = [
        'sit_up' => 'Sit-up (otot perut)',
        'sit_reach' => 'Sit & Reach (fleksibilitas)',
        'push_up' => 'Push-up (kekuatan lengan)',
        'broad_jump' => 'Standing Broad Jump (daya ledak tungkai)',
        'shuttle_run' => 'Shuttle Run (kelincahan)',
        'rockport' => 'Rockport (daya tahan kardiorespirasi)'
    ];
    $napfa_improvements = [];
    foreach ($napfa_scores as $test => $score) {
        if ($score > 0 && $score <= 2) {
            $napfa_improvements[] = $napfa_components[$test] . ', skor ' . $score;
        }
    }
    $imt_value = (float)$data['imt'];
    if ($imt_value < 18.5) {
        $imt_category = 'Berat badan kurang';
    } elseif ($imt_value <= 22.9) {
        $imt_category = 'Normal';
    } elseif ($imt_value <= 24.9) {
        $imt_category = 'Berat badan lebih';
    } elseif ($imt_value <= 29.9) {
        $imt_category = 'Obesitas I';
    } else {
        $imt_category = 'Obesitas II';
    }

    $qrData = "NAPFA|ID:" . $data['id'] . "|RM:" . $data['no_rkm_medis'] . "|TGL:" . date('Ymd', strtotime($data['tanggal_test']));
    $qrCodeUrl = generateQRCode($qrData);

} catch (Exception $e) {
    error_log("Error: " . $e->getMessage());
    $qrError = "Gagal membuat QR Code: " . $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak Hasil Test NAPFA</title>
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
            text-align: left;
        }
        table, th, td {
            border: 1px solid #ddd;
        }
        th, td {
            padding: 4px;
            text-align: left;
            vertical-align: top;
        }
        table.patient-info td {
            font-size: 11pt !important;
        }
        table thead th {
            font-size: 11pt !important;
        }
        table tbody td {
            font-size: 11pt !important;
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
        .recommendation-section {
            display: flex;
            align-items: stretch;
            gap: 16px;
            page-break-inside: avoid;
        }
        .recommendation-column {
            flex: 0 0 55%;
            min-width: 0;
            margin-left: 12px;
        }
        .improvement-section .test-title,
        .improvement-section .test-content {
            width: 55%;
            box-sizing: border-box;
            margin-left: 12px;
        }
        .recommendation-text {
            min-width: 0;
        }
        .ttd-section {
            flex: 1 1 0;
            min-width: 0;
            margin-top: 0;
            text-align: center;
            page-break-inside: avoid;
        }
        .ttd-container {
            display: block;
            text-align: center;
        }
        .ttd-name {
            display: table;
            font-weight: bold;
            margin: 0 auto 4px;
            padding-bottom: 2px;
            border-bottom: 1px solid #000;
            text-align: center;
            white-space: nowrap;
            font-size: 9pt;
        }
        .ttd-jabatan {
            font-size: 8pt;
            text-align: center;
            margin-bottom: 2px;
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
            text-align: left !important;
        }
        .test-section {
            margin-bottom: 15px;
            page-break-inside: avoid;
        }
        .test-title {
            font-weight: bold;
            background-color: #f2f2f2;
            padding: 5px;
            border: 1px solid #ddd;
            border-bottom: none;
        }
        .test-content {
            padding: 8px;
            border: 1px solid #ddd;
        }
        .score-cell {
            font-weight: bold;
            background-color: #f8f9fa;
        }
        .keterangan-cell {
            font-style: italic;
            color: #555;
        }
        .total-row {
            font-weight: bold;
            background-color: #e9ecef;
        }
        @media print {
            .no-print {
                display: none;
            }
            .page {
                min-height: 0;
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
                <h3>HASIL TEST KEBUGARAN JASMANI</h3>
                <h4>NAPFA TEST (National Physical Fitness Award)</h4>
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
                    <td><strong>Tanggal Test</strong></td>
                    <td><?= date('d-m-Y', strtotime($data['tanggal_test'])) ?></td>
                </tr>
            </table>
            
            <!-- Data Antropometri -->
            <div class="test-section">
                <div class="test-title">DATA ANTROPOMETRI</div>
                <div class="test-content">
                    <table>
                        <tr>
                            <td width="25%"><strong>Tinggi Badan</strong></td>
                            <td width="25%"><?= htmlspecialchars($data['tinggi_badan']) ?> cm</td>
                            <td width="25%"><strong>Berat Badan</strong></td>
                            <td width="25%"><?= htmlspecialchars($data['berat_badan']) ?> kg</td>
                        </tr>
                        <tr>
                            <td><strong>IMT (Indeks Massa Tubuh)</strong></td>
                            <td><?= number_format($imt_value, 2) ?> (<?= htmlspecialchars($imt_category) ?>)</td>
                            <td><strong>Lingkar Perut</strong></td>
                            <td><?= htmlspecialchars($data['lingkar_perut']) ?> cm</td>
                        </tr>
                    </table>
                </div>
            </div>
            
            <!-- Hasil NAPFA Test -->
            <div class="test-section">
                <div class="test-title">HASIL NAPFA TEST</div>
                <div class="test-content">
                    <table class="result-table">
                        <thead>
                            <tr>
                                <th width="5%">No</th>
                                <th width="25%">Jenis Test</th>
                                <th width="20%">Hasil Test</th>
                                <th width="15%">Score</th>
                                <th width="35%">Keterangan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>1</td>
                                <td>Sit-up</td>
                                <td><?= htmlspecialchars($napfa_display['sit_up']) ?></td>
                                <td class="score-cell"><?= $napfa_scores['sit_up'] ?: '—' ?></td>
                                <td class="keterangan-cell"><?= htmlspecialchars($napfa_labels['sit_up']) ?></td>
                            </tr>
                            <tr>
                                <td>2</td>
                                <td>Sit & Reach</td>
                                <td><?= htmlspecialchars($napfa_display['sit_reach']) ?></td>
                                <td class="score-cell"><?= $napfa_scores['sit_reach'] ?: '—' ?></td>
                                <td class="keterangan-cell"><?= htmlspecialchars($napfa_labels['sit_reach']) ?></td>
                            </tr>
                            <tr>
                                <td>3</td>
                                <td>Push Up</td>
                                <td><?= htmlspecialchars($napfa_display['push_up']) ?></td>
                                <td class="score-cell"><?= $napfa_scores['push_up'] ?: '—' ?></td>
                                <td class="keterangan-cell"><?= htmlspecialchars($napfa_labels['push_up']) ?></td>
                            </tr>
                            <tr>
                                <td>4</td>
                                <td>Standing Broad Jump</td>
                                <td><?= htmlspecialchars($napfa_display['broad_jump']) ?></td>
                                <td class="score-cell"><?= $napfa_scores['broad_jump'] ?: '—' ?></td>
                                <td class="keterangan-cell"><?= htmlspecialchars($napfa_labels['broad_jump']) ?></td>
                            </tr>
                            <tr>
                                <td>5</td>
                                <td>4x10m Shuttle Run</td>
                                <td><?= htmlspecialchars($napfa_display['shuttle_run']) ?></td>
                                <td class="score-cell"><?= $napfa_scores['shuttle_run'] ?: '—' ?></td>
                                <td class="keterangan-cell"><?= htmlspecialchars($napfa_labels['shuttle_run']) ?></td>
                            </tr>
                            <tr>
                                <td>6</td>
                                <td>Rockport 1.609 km</td>
                                <td><?= htmlspecialchars($napfa_display['rockport']) ?></td>
                                <td class="score-cell"><?= $napfa_scores['rockport'] ?: '—' ?></td>
                                <td class="keterangan-cell"><?= htmlspecialchars($napfa_labels['rockport']) ?></td>
                            </tr>
                            <tr class="total-row">
                                <td colspan="2"><strong>TOTAL SCORE</strong></td>
                                <td colspan="2" class="score-cell"><?= htmlspecialchars((string)$napfa_total) ?></td>
                                <td><strong>Kategori: </strong><?= htmlspecialchars($napfa_category) ?></td>
                            </tr>
                        </tbody>
                    </table>
                    <p class="small"><em><?= htmlspecialchars($napfa_explanation) ?></em></p>
                </div>
            </div>

            <div class="test-section improvement-section">
                <div class="test-title">KOMPONEN YANG PERLU DITINGKATKAN</div>
                <div class="test-content">
                    <?= $napfa_improvements
                        ? htmlspecialchars(implode('; ', $napfa_improvements)) . '.'
                        : ($napfa_report['complete'] ? 'Tidak ada komponen dengan skor kurang atau buruk.' : 'Belum dapat ditentukan sampai enam tes dinilai.') ?>
                </div>
            </div>

            <div class="test-section recommendation-section">
                <div class="recommendation-column">
                    <div class="test-title">REKOMENDASI</div>
                    <div class="test-content">
                        <div class="recommendation-text">
                            <?php if ($napfa_report['complete']): ?>
                                Aktivitas aerobik intensitas sedang 150–300 menit per minggu dan latihan penguatan otot minimal 2 kali per minggu, disesuaikan dengan hasil MCU.
                                <?php if ($napfa_scores['sit_up'] > 0 && $napfa_scores['sit_up'] <= 2): ?>
                                    <br>Sit-up: latihan crunch dan sit-up secara bertahap.
                                <?php endif; ?>
                                <?php if ($napfa_scores['sit_reach'] > 0 && $napfa_scores['sit_reach'] <= 2): ?>
                                    <br>Sit &amp; Reach: latihan peregangan secara bertahap.
                                <?php endif; ?>
                                <?php if ($napfa_scores['push_up'] > 0 && $napfa_scores['push_up'] <= 2): ?>
                                    <br>Push-up: latihan kekuatan lengan secara bertahap.
                                <?php endif; ?>
                                <?php if ($napfa_scores['broad_jump'] > 0 && $napfa_scores['broad_jump'] <= 2): ?>
                                    <br>Standing Broad Jump: latihan daya ledak tungkai secara bertahap.
                                <?php endif; ?>
                                <?php if ($napfa_scores['shuttle_run'] > 0 && $napfa_scores['shuttle_run'] <= 2): ?>
                                    <br>Shuttle Run: latihan kelincahan secara bertahap.
                                <?php endif; ?>
                                <?php if ($napfa_scores['rockport'] > 0 && $napfa_scores['rockport'] <= 2): ?>
                                    <br>Rockport: tingkatkan latihan jalan cepat secara bertahap.
                                <?php endif; ?>
                            <?php else: ?>
                                Lengkapi enam komponen tes terlebih dahulu agar rekomendasi kebugaran dapat dihitung.
                            <?php endif; ?>
                        </div>
                    </div>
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
                        <div class="ttd-name"><?= htmlspecialchars($nama_dokter) ?></div>
                        <div class="ttd-jabatan">Jabatan: <?= htmlspecialchars($jabatan_dokter) ?></div>
                        <div class="ttd-sip">SIP: <?= htmlspecialchars($sip_dokter) ?></div>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="footer">
            <img src="/emcu/images/footer.png" alt="Footer" class="footer-img">
        </div>
    </div>

    <div class="no-print">
        <button onclick="window.print()" class="print-button">Cetak Laporan</button>
        <button onclick="window.close()" class="print-button" style="background-color: #6c757d;">Tutup</button>
    </div>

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
