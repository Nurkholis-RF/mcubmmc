<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include '../conf/koneksi.php';

 $registrasi_mcu_id = $_GET['registrasi_mcu_id'] ?? null;
 $no_rkm_medis = $_GET['no_rkm_medis'] ?? null;

if (empty($registrasi_mcu_id) || empty($no_rkm_medis)) {
    die('<div class="error-container"><div class="error-icon"><i class="fas fa-exclamation-triangle"></i></div><div class="error-title">Parameter Tidak Valid</div><div class="error-message">ID registrasi atau nomor rekam medis tidak valid.</div></div>');
}

// Query untuk mendapatkan data SOAP yang sudah ada
 $sql_cek = "SELECT * FROM soap WHERE registrasi_mcu_id = ?";
 $stmt_cek = $koneksi->prepare($sql_cek);
 $stmt_cek->bind_param("i", $registrasi_mcu_id);
 $stmt_cek->execute();
 $result_cek = $stmt_cek->get_result();
 $data_soap = $result_cek->fetch_assoc();

// Jika data tidak ditemukan, tampilkan pesan error
if (!$data_soap) {
    die('<div class="error-container"><div class="error-icon"><i class="fas fa-file-medical"></i></div><div class="error-title">Data Tidak Ditemukan</div><div class="error-message">Hasil pemeriksaan fisik untuk pemeriksaan ini belum tersedia.</div></div>');
}

// Query untuk data pasien
 $query_pasien = $koneksi->prepare("
    SELECT p.nm_pasien, p.jk, p.umur, IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan, r.tanggal 
    FROM registrasi_mcu r
    JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
    LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
    WHERE r.id = ?
");
 $query_pasien->bind_param("i", $registrasi_mcu_id);
 $query_pasien->execute();
 $pasien = $query_pasien->get_result()->fetch_assoc();

if (!$pasien) {
    die('<div class="error-container"><div class="error-icon"><i class="fas fa-user-times"></i></div><div class="error-title">Data Pasien Tidak Ditemukan</div><div class="error-message">Data registrasi pasien tidak ditemukan.</div></div>');
}

 $jenis_kelamin = ($pasien['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hasil Pemeriksaan Fisik - <?= htmlspecialchars($pasien['nm_pasien']) ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-color: #1e5799;
            --secondary-color: #6c757d;
            --light-color: #f8f9fa;
            --dark-color: #212529;
            --success-color: #28a745;
            --info-color: #17a2b8;
            --warning-color: #ffc107;
            --danger-color: #dc3545;
            --border-radius: 10px;
            --box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            --transition: all 0.3s ease;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #f5f7fa 0%, #e4e8f0 100%);
            color: var(--dark-color);
            line-height: 1.6;
            min-height: 100vh;
            padding: 20px;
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
            background: linear-gradient(135deg, var(--primary-color) 0%, #2989d8 100%);
            color: white;
            padding: 30px;
            position: relative;
            overflow: hidden;
        }
        
        .header::before {
            content: "";
            position: absolute;
            top: 0;
            right: 0;
            width: 300px;
            height: 100%;
            background: rgba(255,255,255,0.1);
            transform: skewX(-15deg);
            border-left: 2px solid rgba(255,255,255,0.2);
        }
        
        .header-content {
            position: relative;
            z-index: 2;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .header h1 {
            font-size: 2.2rem;
            font-weight: 700;
            margin-bottom: 5px;
            letter-spacing: -0.5px;
        }
        
        .header .subtitle {
            font-size: 1.1rem;
            opacity: 0.9;
            font-weight: 400;
        }
        
        .header .status-badge {
            background-color: rgba(255,255,255,0.2);
            color: white;
            padding: 10px 20px;
            border-radius: 30px;
            font-size: 0.9rem;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 8px;
            backdrop-filter: blur(5px);
        }
        
        .content {
            padding: 40px;
        }
        
        .patient-info {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            border-radius: var(--border-radius);
            padding: 30px;
            margin-bottom: 30px;
            border-left: 5px solid var(--primary-color);
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        
        .patient-info h2 {
            margin-top: 0;
            margin-bottom: 20px;
            font-size: 1.5rem;
            color: var(--primary-color);
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .patient-info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
        }
        
        .patient-info-item {
            display: flex;
            flex-direction: column;
        }
        
        .info-label {
            font-weight: 600;
            color: var(--secondary-color);
            font-size: 0.9rem;
            margin-bottom: 5px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .info-value {
            font-size: 1.1rem;
            color: var(--dark-color);
            font-weight: 500;
        }
        
        .data-section {
            margin-bottom: 40px;
        }
        
        .section-title {
            font-size: 1.5rem;
            margin-bottom: 25px;
            color: var(--primary-color);
            padding-bottom: 15px;
            border-bottom: 2px solid #e9ecef;
            display: flex;
            align-items: center;
            gap: 12px;
            font-weight: 600;
        }
        
        .section-title i {
            font-size: 1.3rem;
        }
        
        .data-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 25px;
        }
        
        .data-grid-full {
            display: grid;
            grid-template-columns: 1fr;
            gap: 25px;
        }
        
        .data-item {
            background-color: #fff;
            padding: 25px;
            border-radius: var(--border-radius);
            border: 1px solid #e9ecef;
            box-shadow: 0 2px 10px rgba(0,0,0,0.03);
            transition: var(--transition);
        }
        
        .data-item:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
        }
        
        .data-item label {
            display: block;
            font-weight: 600;
            margin-bottom: 12px;
            color: var(--primary-color);
            font-size: 1.1rem;
        }
        
        .data-item .value {
            font-size: 1.1rem;
            color: var(--dark-color);
            line-height: 1.6;
        }
        
        .data-item textarea.value {
            width: 100%;
            border: 1px solid #e9ecef;
            background-color: #f8f9fa;
            resize: none;
            font-family: 'Inter', sans-serif;
            font-size: 1.1rem;
            line-height: 1.6;
            padding: 15px;
            border-radius: 8px;
            min-height: 120px;
        }
        
        .subsection {
            margin-bottom: 30px;
            padding: 25px;
            background-color: #f8f9fa;
            border-radius: var(--border-radius);
            border-left: 4px solid var(--primary-color);
            box-shadow: 0 2px 10px rgba(0,0,0,0.03);
        }
        
        .subsection-title {
            font-size: 1.3rem;
            font-weight: 600;
            margin-bottom: 20px;
            color: var(--primary-color);
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .subsection-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
        }
        
        .subsection-item {
            background-color: #fff;
            padding: 20px;
            border-radius: 8px;
            border: 1px solid #e9ecef;
            box-shadow: 0 2px 8px rgba(0,0,0,0.02);
            transition: var(--transition);
        }
        
        .subsection-item:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.06);
        }
        
        .subsection-item label {
            display: block;
            font-weight: 600;
            margin-bottom: 10px;
            color: var(--primary-color);
            font-size: 1rem;
        }
        
        .subsection-item .value {
            font-size: 1rem;
            color: var(--dark-color);
        }
        
        .action-buttons {
            position: absolute;
            top: 20px;
            right: 20px;
            display: flex;
            gap: 10px;
        }
        
        .action-btn {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            font-size: 1.2rem;
            transition: var(--transition);
            border: none;
            color: white;
        }
        
        .close-btn {
            background-color: rgba(220, 53, 69, 0.8);
        }
        
        .close-btn:hover {
            background-color: rgba(220, 53, 69, 1);
            transform: scale(1.1);
        }
        
        .print-btn {
            background-color: rgba(40, 167, 69, 0.8);
        }
        
        .print-btn:hover {
            background-color: rgba(40, 167, 69, 1);
            transform: scale(1.1);
        }
        
        .error-container {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            padding: 60px 20px;
            background-color: #fff;
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
            max-width: 500px;
            margin: 100px auto;
        }
        
        .error-icon {
            font-size: 4rem;
            color: var(--danger-color);
            margin-bottom: 20px;
        }
        
        .error-title {
            font-size: 1.8rem;
            font-weight: 600;
            color: var(--dark-color);
            margin-bottom: 10px;
        }
        
        .error-message {
            font-size: 1.1rem;
            color: var(--secondary-color);
        }
        
        /* Responsive adjustments */
        @media (max-width: 1200px) {
            .content {
                padding: 30px;
            }
            
            .header h1 {
                font-size: 1.8rem;
            }
            
            .data-grid, .subsection-grid {
                grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            }
        }
        
        @media (max-width: 768px) {
            body {
                padding: 10px;
            }
            
            .header-content {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }
            
            .header h1 {
                font-size: 1.5rem;
            }
            
            .content {
                padding: 20px;
            }
            
            .patient-info-grid {
                grid-template-columns: 1fr;
            }
            
            .data-grid, .subsection-grid {
                grid-template-columns: 1fr;
            }
        }
        
        @media print {
            .action-buttons {
                display: none;
            }
            
            .header {
                background-color: var(--primary-color) !important;
                -webkit-print-color-adjust: exact;
                color-adjust: exact;
            }
            
            .main-container {
                box-shadow: none;
            }
            
            .data-item, .subsection-item {
                box-shadow: none;
                border: 1px solid #ddd;
            }
        }
    </style>
</head>
<body>
    <div class="main-container">
        <div class="action-buttons">
            <button class="action-btn print-btn" onclick="window.print()" title="Cetak Hasil">
                <i class="fas fa-print"></i>
            </button>
            <button class="action-btn close-btn" onclick="window.close()" title="Tutup Jendela">
                <i class="fas fa-times"></i>
            </button>
        </div>
        
        <header class="header">
            <div class="header-content">
                <div>
                    <h1><i class="fas fa-user-check me-3"></i>Hasil Pemeriksaan Fisik</h1>
                    <div class="subtitle">Medical Check Up - SOAP (Subjective, Objective, Assessment, Plan)</div>
                </div>
                <div class="status-badge">
                    <i class="fas fa-check-circle"></i>
                    Dokumen Final
                </div>
            </div>
        </header>
        
        <div class="content">
            <div class="patient-info">
                <h2><i class="fas fa-user-injured"></i>Informasi Pasien</h2>
                <div class="patient-info-grid">
                    <div class="patient-info-item">
                        <div class="info-label">Nama Lengkap</div>
                        <div class="info-value"><?= htmlspecialchars($pasien['nm_pasien']) ?></div>
                    </div>
                    <div class="patient-info-item">
                        <div class="info-label">No. Rekam Medis</div>
                        <div class="info-value"><?= htmlspecialchars($no_rkm_medis) ?></div>
                    </div>
                    <div class="patient-info-item">
                        <div class="info-label">Jenis Kelamin & Umur</div>
                        <div class="info-value"><?= $jenis_kelamin ?>, <?= htmlspecialchars($pasien['umur']) ?> Tahun</div>
                    </div>
                    <div class="patient-info-item">
                        <div class="info-label">Asal Perusahaan</div>
                        <div class="info-value"><?= htmlspecialchars($pasien['perusahaan']) ?></div>
                    </div>
                </div>
            </div>

            <div class="data-section">
                <h3 class="section-title"><i class="fas fa-calendar-check"></i>Detail Pemeriksaan</h3>
                <div class="data-grid">
                    <div class="data-item">
                        <label>Tanggal Pemeriksaan</label>
                        <div class="value"><?= date('d F Y', strtotime($data_soap['tanggal_periksa'])) ?></div>
                    </div>
                </div>
            </div>

            <div class="data-section">
                <h3 class="section-title"><i class="fas fa-notes-medical"></i>Anamnesis (Subjective)</h3>
                <div class="data-grid-full">
                    <div class="data-item">
                        <label><i class="fas fa-exclamation-circle me-2"></i>Keluhan Utama</label>
                        <textarea class="value" readonly rows="3"><?= htmlspecialchars($data_soap['keluhan_utama']) ?></textarea>
                    </div>
                    <div class="data-item">
                        <label><i class="fas fa-history me-2"></i>Riwayat Penyakit Sekarang</label>
                        <textarea class="value" readonly rows="3"><?= htmlspecialchars($data_soap['riwayat_penyakit_sekarang']) ?></textarea>
                    </div>
                    <div class="data-item">
                        <label><i class="fas fa-clock-rotate-left me-2"></i>Riwayat Penyakit Terdahulu</label>
                        <textarea class="value" readonly rows="3"><?= htmlspecialchars($data_soap['riwayat_penyakit_terdahulu']) ?></textarea>
                    </div>
                    <div class="data-item">
                        <label><i class="fas fa-people me-2"></i>Riwayat Keluarga</label>
                        <textarea class="value" readonly rows="3"><?= htmlspecialchars($data_soap['riwayat_keluarga']) ?></textarea>
                    </div>
                    <div class="data-item">
                        <label><i class="fas fa-pills me-2"></i>Riwayat Pengobatan</label>
                        <textarea class="value" readonly rows="3"><?= htmlspecialchars($data_soap['riwayat_pengobatan']) ?></textarea>
                    </div>
                    <div class="data-item">
                        <label><i class="fas fa-person-walking me-2"></i>Riwayat Kebiasaan</label>
                        <textarea class="value" readonly rows="3"><?= htmlspecialchars($data_soap['riwayat_kebiasaan']) ?></textarea>
                    </div>
                </div>
            </div>

            <div class="data-section">
                <h3 class="section-title"><i class="fas fa-heartbeat"></i>Pemeriksaan Fisik Umum (Objective)</h3>
                <div class="data-grid">
                    <div class="data-item">
                        <label><i class="fas fa-brain me-2"></i>GCS</label>
                        <div class="value"><?= htmlspecialchars($data_soap['gcs']) ?></div>
                    </div>
                    <div class="data-item">
                        <label><i class="fas fa-tachometer-alt me-2"></i>Tekanan Darah</label>
                        <div class="value"><?= htmlspecialchars($data_soap['tekanan_darah']) ?> mmHg</div>
                    </div>
                    <div class="data-item">
                        <label><i class="fas fa-heart-pulse me-2"></i>Nadi</label>
                        <div class="value"><?= htmlspecialchars($data_soap['nadi']) ?> x/menit</div>
                    </div>
                    <div class="data-item">
                        <label><i class="fas fa-lungs me-2"></i>Respirasi</label>
                        <div class="value"><?= htmlspecialchars($data_soap['respirasi']) ?> x/menit</div>
                    </div>
                    <div class="data-item">
                        <label><i class="fas fa-temperature-high me-2"></i>Suhu</label>
                        <div class="value"><?= htmlspecialchars($data_soap['suhu']) ?> °C</div>
                    </div>
                    <div class="data-item">
                        <label><i class="fas fa-oxygen me-2"></i>SpO2</label>
                        <div class="value"><?= htmlspecialchars($data_soap['spo2']) ?> %</div>
                    </div>
                    <div class="data-item">
                        <label><i class="fas fa-ruler-vertical me-2"></i>Tinggi Badan</label>
                        <div class="value"><?= htmlspecialchars($data_soap['tinggi_badan']) ?> cm</div>
                    </div>
                    <div class="data-item">
                        <label><i class="fas fa-weight me-2"></i>Berat Badan</label>
                        <div class="value"><?= htmlspecialchars($data_soap['berat_badan']) ?> kg</div>
                    </div>
                    <div class="data-item">
                        <label><i class="fas fa-chart-line me-2"></i>IMT Nilai</label>
                        <div class="value"><?= htmlspecialchars($data_soap['imt_nilai']) ?></div>
                    </div>
                    <div class="data-item">
                        <label><i class="fas fa-tag me-2"></i>IMT Kategori</label>
                        <div class="value"><?= htmlspecialchars($data_soap['imt_kategori']) ?></div>
                    </div>
                </div>
            </div>

            <div class="data-section">
                <h3 class="section-title"><i class="fas fa-brain"></i>Pemeriksaan Kepala & Neurologi</h3>
                <div class="subsection">
                    <div class="subsection-title"><i class="fas fa-head-side-virus me-2"></i>Kepala</div>
                    <div class="subsection-grid">
                        <div class="subsection-item">
                            <label>Bentuk Kepala</label>
                            <div class="value"><?= htmlspecialchars($data_soap['bentuk_kepala']) ?></div>
                        </div>
                        <div class="subsection-item">
                            <label>Nyeri Tekan Kepala</label>
                            <div class="value"><?= htmlspecialchars($data_soap['nyeri_tekan_kepala']) ?></div>
                        </div>
                        <?php if (!empty($data_soap['nyeri_tekan_kepala_keterangan'])): ?>
                        <div class="subsection-item" style="grid-column: span 2;">
                            <label>Keterangan Nyeri Tekan Kepala</label>
                            <div class="value"><?= htmlspecialchars($data_soap['nyeri_tekan_kepala_keterangan']) ?></div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="subsection">
                    <div class="subsection-title"><i class="fas fa-network-wired me-2"></i>Neurologi</div>
                    <div class="subsection-grid">
                        <div class="subsection-item">
                            <label>Romberg Test</label>
                            <div class="value"><?= htmlspecialchars($data_soap['romberg_test']) ?></div>
                        </div>
                        <div class="subsection-item">
                            <label>Sistem Sensorik</label>
                            <div class="value"><?= htmlspecialchars($data_soap['sistem_sensorik']) ?></div>
                        </div>
                        <div class="subsection-item">
                            <label>Sistem Motorik</label>
                            <div class="value"><?= htmlspecialchars($data_soap['sistem_motorik']) ?></div>
                        </div>
                        <div class="subsection-item">
                            <label>Refleks Fisiologis</label>
                            <div class="value"><?= htmlspecialchars($data_soap['refleks_fisiologis']) ?></div>
                        </div>
                        <div class="subsection-item">
                            <label>Refleks Patologis</label>
                            <div class="value"><?= htmlspecialchars($data_soap['refleks_patologis']) ?></div>
                        </div>
                        <div class="subsection-item">
                            <label>Refleks Pupil</label>
                            <div class="value"><?= htmlspecialchars($data_soap['refleks_pupil']) ?></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="data-section">
                <h3 class="section-title"><i class="fas fa-eye"></i>Pemeriksaan Mata</h3>
                <div class="subsection-grid">
                    <div class="subsection-item">
                        <label><i class="fas fa-eye me-2"></i>Kornea</label>
                        <div class="value"><?= htmlspecialchars($data_soap['kornea']) ?></div>
                    </div>
                    <div class="subsection-item">
                        <label><i class="fas fa-eye me-2"></i>Konjungtiva</label>
                        <div class="value"><?= htmlspecialchars($data_soap['konjungtiva']) ?></div>
                    </div>
                    <?php if (!empty($data_soap['konjungtiva_keterangan'])): ?>
                    <div class="subsection-item" style="grid-column: span 2;">
                        <label>Keterangan Konjungtiva</label>
                        <div class="value"><?= htmlspecialchars($data_soap['konjungtiva_keterangan']) ?></div>
                    </div>
                    <?php endif; ?>
                    <div class="subsection-item">
                        <label><i class="fas fa-eye me-2"></i>Visus</label>
                        <div class="value"><?= htmlspecialchars($data_soap['visus']) ?></div>
                    </div>
                    <?php if (!empty($data_soap['visus_keterangan'])): ?>
                    <div class="subsection-item" style="grid-column: span 2;">
                        <label>Keterangan Visus</label>
                        <div class="value"><?= htmlspecialchars($data_soap['visus_keterangan']) ?></div>
                    </div>
                    <?php endif; ?>
                    <div class="subsection-item">
                        <label><i class="fas fa-expand me-2"></i>Luas Lapang Pandang</label>
                        <div class="value"><?= htmlspecialchars($data_soap['luas_lapang_pandang']) ?></div>
                    </div>
                    <div class="subsection-item">
                        <label><i class="fas fa-palette me-2"></i>Buta Warna</label>
                        <div class="value"><?= htmlspecialchars($data_soap['buta_warna']) ?></div>
                    </div>
                </div>
            </div>

            <div class="data-section">
                <h3 class="section-title"><i class="fas fa-head-side-mask"></i>Pemeriksaan Telinga, Hidung, dan Tenggorokan (THT)</h3>
                <div class="subsection">
                    <div class="subsection-title"><i class="fas fa-nose me-2"></i>Hidung</div>
                    <div class="subsection-grid">
                        <div class="subsection-item">
                            <label>Bentuk Hidung</label>
                            <div class="value"><?= htmlspecialchars($data_soap['bentuk_hidung']) ?></div>
                        </div>
                        <div class="subsection-item">
                            <label>Fungsi Penciuman</label>
                            <div class="value"><?= htmlspecialchars($data_soap['fungsi_penciuman']) ?></div>
                        </div>
                        <div class="subsection-item">
                            <label>Polip</label>
                            <div class="value"><?= htmlspecialchars($data_soap['polip']) ?></div>
                        </div>
                    </div>
                </div>
                <div class="subsection">
                    <div class="subsection-title"><i class="fas fa-ear-listen me-2"></i>Telinga</div>
                    <div class="subsection-grid">
                        <div class="subsection-item">
                            <label>Bentuk Daun Telinga</label>
                            <div class="value"><?= htmlspecialchars($data_soap['bentuk_daun_telinga']) ?></div>
                        </div>
                        <div class="subsection-item">
                            <label>Peradangan Telinga</label>
                            <div class="value"><?= htmlspecialchars($data_soap['peradangan_telinga']) ?></div>
                        </div>
                        <div class="subsection-item">
                            <label>Serumen</label>
                            <div class="value"><?= htmlspecialchars($data_soap['serumen']) ?></div>
                        </div>
                        <div class="subsection-item">
                            <label>Cairan Telinga</label>
                            <div class="value"><?= htmlspecialchars($data_soap['cairan_telinga']) ?></div>
                        </div>
                        <?php if (!empty($data_soap['cairan_telinga_keterangan'])): ?>
                        <div class="subsection-item" style="grid-column: span 2;">
                            <label>Keterangan Cairan Telinga</label>
                            <div class="value"><?= htmlspecialchars($data_soap['cairan_telinga_keterangan']) ?></div>
                        </div>
                        <?php endif; ?>
                        <div class="subsection-item">
                            <label>Membran Tympani</label>
                            <div class="value"><?= htmlspecialchars($data_soap['membran_tympani']) ?></div>
                        </div>
                    </div>
                </div>
                <div class="subsection">
                    <div class="subsection-title"><i class="fas fa-lungs me-2"></i>Tenggorokan</div>
                    <div class="subsection-grid">
                        <div class="subsection-item">
                            <label>Bibir</label>
                            <div class="value"><?= htmlspecialchars($data_soap['bibir']) ?></div>
                        </div>
                        <div class="subsection-item">
                            <label>Gigi</label>
                            <div class="value"><?= htmlspecialchars($data_soap['gigi']) ?></div>
                        </div>
                        <?php if (!empty($data_soap['gigi_keterangan'])): ?>
                        <div class="subsection-item" style="grid-column: span 2;">
                            <label>Keterangan Gigi</label>
                            <div class="value"><?= htmlspecialchars($data_soap['gigi_keterangan']) ?></div>
                        </div>
                        <?php endif; ?>
                        <div class="subsection-item">
                            <label>Gusi</label>
                            <div class="value"><?= htmlspecialchars($data_soap['gusi']) ?></div>
                        </div>
                        <div class="subsection-item">
                            <label>Peradangan Tonsil</label>
                            <div class="value"><?= htmlspecialchars($data_soap['peradangan_tonsil']) ?></div>
                        </div>
                        <div class="subsection-item">
                            <label>Benjolan Leher</label>
                            <div class="value"><?= htmlspecialchars($data_soap['benjolan_leher']) ?></div>
                        </div>
                        <div class="subsection-item">
                            <label>Nyeri Tekan Leher</label>
                            <div class="value"><?= htmlspecialchars($data_soap['nyeri_tekan_leher']) ?></div>
                        </div>
                        <div class="subsection-item">
                            <label>Kedudukan Trakea</label>
                            <div class="value"><?= htmlspecialchars($data_soap['kedudukan_trakea']) ?></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="data-section">
                <h3 class="section-title"><i class="fas fa-heart"></i>Pemeriksaan Thoraks & Kardiovaskular</h3>
                <div class="subsection-grid">
                    <div class="subsection-item">
                        <label><i class="fas fa-chest me-2"></i>Bentuk Dada</label>
                        <div class="value"><?= htmlspecialchars($data_soap['bentuk_dada']) ?></div>
                    </div>
                    <div class="subsection-item">
                        <label><i class="fas fa-heartbeat me-2"></i>Jantung</label>
                        <div class="value"><?= htmlspecialchars($data_soap['jantung']) ?></div>
                    </div>
                    <div class="subsection-item">
                        <label><i class="fas fa-lungs me-2"></i>Pulmo</label>
                        <div class="value"><?= htmlspecialchars($data_soap['pulmo']) ?></div>
                    </div>
                    <div class="subsection-item">
                        <label><i class="fas fa-hand-pointer me-2"></i>Nyeri Tekan Dada</label>
                        <div class="value"><?= htmlspecialchars($data_soap['nyeri_tekan_dada']) ?></div>
                    </div>
                </div>
            </div>

            <div class="data-section">
                <h3 class="section-title"><i class="fas fa-stomach"></i>Pemeriksaan Abdomen</h3>
                <div class="subsection-grid">
                    <div class="subsection-item">
                        <label><i class="fas fa-belly me-2"></i>Bentuk Abdomen</label>
                        <div class="value"><?= htmlspecialchars($data_soap['bentuk_abdomen']) ?></div>
                    </div>
                    <div class="subsection-item">
                        <label><i class="fas fa-hand-pointer me-2"></i>Nyeri Tekan Abdomen</label>
                        <div class="value"><?= htmlspecialchars($data_soap['nyeri_tekan_abdomen']) ?></div>
                    </div>
                    <div class="subsection-item">
                        <label><i class="fas fa-wave-square me-2"></i>Peristaltik</label>
                        <div class="value"><?= htmlspecialchars($data_soap['peristaltik']) ?></div>
                    </div>
                    <div class="subsection-item">
                        <label><i class="fas fa-liver me-2"></i>Pembesaran Hepar</label>
                        <div class="value"><?= htmlspecialchars($data_soap['pembesaran_hepar']) ?></div>
                    </div>
                    <div class="subsection-item">
                        <label><i class="fas fa-venus me-2"></i>Pembesaran Lien</label>
                        <div class="value"><?= htmlspecialchars($data_soap['pembesaran_lien']) ?></div>
                    </div>
                </div>
            </div>

            <div class="data-section">
                <h3 class="section-title"><i class="fas fa-running"></i>Pemeriksaan Muskuloskeletal</h3>
                <div class="subsection-grid">
                    <div class="subsection-item">
                        <label><i class="fas fa-person-walking me-2"></i>Keterbatasan Gerak</label>
                        <div class="value"><?= htmlspecialchars($data_soap['keterbatasan_gerak']) ?></div>
                    </div>
                    <div class="subsection-item">
                        <label><i class="fas fa-dumbbell me-2"></i>Kekuatan Motorik</label>
                        <div class="value"><?= htmlspecialchars($data_soap['kekuatan_motorik']) ?></div>
                    </div>
                </div>
            </div>

            <div class="data-section">
                <h3 class="section-title"><i class="fas fa-venus-mars"></i>Pemeriksaan Genital & Anus</h3>
                <div class="subsection-grid">
                    <div class="subsection-item">
                        <label><i class="fas fa-venus-mars me-2"></i>Benjolan Alat Kelamin</label>
                        <div class="value"><?= htmlspecialchars($data_soap['benjolan_alat_kelamin']) ?></div>
                    </div>
                    <?php if (!empty($data_soap['benjolan_alat_kelamin_keterangan'])): ?>
                    <div class="subsection-item" style="grid-column: span 2;">
                        <label>Keterangan Benjolan Alat Kelamin</label>
                        <div class="value"><?= htmlspecialchars($data_soap['benjolan_alat_kelamin_keterangan']) ?></div>
                    </div>
                    <?php endif; ?>
                    <div class="subsection-item">
                        <label><i class="fas fa-toilet me-2"></i>Anus Hemoroid</label>
                        <div class="value"><?= htmlspecialchars($data_soap['anus_hemoroid']) ?></div>
                    </div>
                    <?php if (!empty($data_soap['anus_hemoroid_keterangan'])): ?>
                    <div class="subsection-item" style="grid-column: span 2;">
                        <label>Keterangan Anus Hemoroid</label>
                        <div class="value"><?= htmlspecialchars($data_soap['anus_hemoroid_keterangan']) ?></div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
