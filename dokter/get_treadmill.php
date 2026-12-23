<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include '../conf/koneksi.php';

// --- LOGIKA UNTUK MENANGANI UPDATE RECOMMENDATION (DIJALANKAN JIKA ADA POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $response = ['status' => 'error', 'message' => 'Permintaan tidak valid.'];

    $treadmill_id = $_POST['treadmill_id'] ?? null;
    $recommendation = $_POST['recommendation'] ?? null;

    if (empty($treadmill_id)) {
        $response['message'] = 'ID treadmill tidak ditemukan.';
    } elseif (empty($recommendation)) {
        $response['message'] = 'Recommendation tidak boleh kosong.';
    } else {
        try {
            // Hanya update kolom recommendation
            $sql = "UPDATE treadmill SET recommendation = ? WHERE id = ?";
            $stmt = $koneksi->prepare($sql);
            $stmt->bind_param("si", $recommendation, $treadmill_id);
            
            if ($stmt->execute()) {
                $response['status'] = 'success';
                $response['message'] = 'Recommendation berhasil diperbarui.';
            } else {
                throw new Exception("Gagal memperbarui recommendation: " . $stmt->error);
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
    die('<div class="error-container"><div class="error-icon"><i class="fas fa-exclamation-triangle"></i></div><div class="error-title">Parameter Tidak Valid</div><div class="error-message">ID registrasi atau nomor rekam medis tidak valid.</div></div>');
}

// Cek apakah data treadmill sudah ada. Jika belum, tampilkan error.
 $sql_cek = "SELECT * FROM treadmill WHERE registrasi_mcu_id = ?";
 $stmt_cek = $koneksi->prepare($sql_cek);
 $stmt_cek->bind_param("i", $registrasi_mcu_id);
 $stmt_cek->execute();
 $result_cek = $stmt_cek->get_result();
 $data_treadmill = $result_cek->fetch_assoc();

if (!$data_treadmill) {
    die('<div class="error-container"><div class="error-icon"><i class="fas fa-running"></i></div><div class="error-title">Data Tidak Ditemukan</div><div class="error-message">Data treadmill untuk pasien ini belum tersedia. Silakan input data pemeriksaan terlebih dahulu.</div></div>');
}

// Query untuk data pasien
 $query_pasien = $koneksi->prepare("SELECT p.nm_pasien, p.jk, p.umur, IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan, r.tanggal FROM registrasi_mcu r JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan WHERE r.id = ?");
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
    <title>Hasil Treadmill - <?= htmlspecialchars($pasien['nm_pasien']) ?></title>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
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
            max-width: 1200px;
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
            margin-bottom: 30px;
        }
        
        .section-title {
            font-size: 1.4rem;
            margin-bottom: 20px;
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
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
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
        
        .risk-indicator {
            display: inline-block;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.9rem;
            font-weight: 600;
            margin-left: 10px;
        }
        
        .risk-low {
            background-color: #d4edda;
            color: #155724;
        }
        
        .risk-moderate {
            background-color: #fff3cd;
            color: #856404;
        }
        
        .risk-high {
            background-color: #f8d7da;
            color: #721c24;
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
            padding: 0.75rem 1rem;
            font-size: 1.1rem;
            font-weight: 400;
            line-height: 1.5;
            color: #495057;
            background-color: #fff;
            background-clip: padding-box;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            transition: border-color 0.15s ease-in-out, box-shadow 0.15s ease-in-out;
        }
        
        .form-control:focus {
            color: #495057;
            background-color: #fff;
            border-color: var(--primary-color);
            outline: 0;
            box-shadow: 0 0 0 0.2rem rgba(30, 87, 153, 0.25);
        }
        
        textarea.form-control {
            min-height: 150px;
            resize: vertical;
        }
        
        .action-buttons-bottom {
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
            padding: 0.75rem 1.5rem;
            font-size: 1rem;
            line-height: 1.5;
            border-radius: 8px;
            transition: var(--transition);
        }
        
        .btn-primary {
            color: #fff;
            background-color: var(--primary-color);
            border-color: var(--primary-color);
        }
        
        .btn-primary:hover {
            color: #fff;
            background-color: #003366;
            border-color: #003366;
        }
        
        .btn-secondary {
            color: #fff;
            background-color: var(--secondary-color);
            border-color: var(--secondary-color);
        }
        
        .btn-secondary:hover {
            color: #fff;
            background-color: #5a6268;
            border-color: #545b62;
        }
        
        /* Responsive adjustments */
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
            
            .data-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="main-container">
        <div class="action-buttons">
            <a href="cetak_treadmill.php?registrasi_mcu_id=<?= $registrasi_mcu_id ?>" target="_blank" class="action-btn print-btn" title="Cetak Hasil">
                <i class="fas fa-print"></i>
            </a>
            <button class="action-btn close-btn" onclick="window.close()" title="Tutup Jendela">
                <i class="fas fa-times"></i>
            </button>
        </div>
        
        <header class="header">
            <div class="header-content">
                <div>
                    <h1><i class="fas fa-running me-3"></i>Hasil Treadmill Stress Test</h1>
                    <div class="subtitle">Pemeriksaan Fungsi Jantung</div>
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
                        <label><i class="fas fa-calendar-day me-2"></i>Tanggal Pemeriksaan</label>
                        <div class="value"><?= date('d F Y', strtotime($data_treadmill['tanggal_periksa'])) ?></div>
                    </div>
                    <div class="data-item">
                        <label><i class="fas fa-clock me-2"></i>Durasi Total</label>
                        <div class="value"><?= htmlspecialchars($data_treadmill['total_duration']) ?> menit</div>
                    </div>
                </div>
            </div>

            <div class="data-section">
                <h3 class="section-title"><i class="fas fa-heartbeat"></i>Parameter Kardiovaskular</h3>
                <div class="data-grid">
                    <div class="data-item">
                        <label><i class="fas fa-heart me-2"></i>HR Peak</label>
                        <div class="value"><?= htmlspecialchars($data_treadmill['hr_peak']) ?> bpm</div>
                    </div>
                    <div class="data-item">
                        <label><i class="fas fa-fire me-2"></i>METS</label>
                        <div class="value"><?= htmlspecialchars($data_treadmill['mets']) ?></div>
                    </div>
                    <div class="data-item">
                        <label><i class="fas fa-heart-rate me-2"></i>HR Response</label>
                        <div class="value"><?= htmlspecialchars($data_treadmill['hr_response']) ?></div>
                    </div>
                    <div class="data-item">
                        <label><i class="fas fa-tachometer-alt me-2"></i>BP Response</label>
                        <div class="value"><?= htmlspecialchars($data_treadmill['bp_response']) ?></div>
                    </div>
                    <div class="data-item">
                        <label><i class="fas fa-heart-broken me-2"></i>HR Recovery</label>
                        <div class="value"><?= htmlspecialchars($data_treadmill['hr_recovery']) ?></div>
                    </div>
                </div>
            </div>

            <div class="data-section">
                <h3 class="section-title"><i class="fas fa-wave-square"></i>Analisis ECG</h3>
                <div class="data-grid">
                    <div class="data-item">
                        <label><i class="fas fa-chart-line me-2"></i>Reference ECG</label>
                        <div class="value"><?= htmlspecialchars($data_treadmill['reference_ecg']) ?></div>
                    </div>
                    <div class="data-item">
                        <label><i class="fas fa-running me-2"></i>Fitness Classification</label>
                        <div class="value"><?= htmlspecialchars($data_treadmill['fitness_classification']) ?></div>
                    </div>
                    <div class="data-item">
                        <label><i class="fas fa-battery-full me-2"></i>Functional Capacity</label>
                        <div class="value"><?= htmlspecialchars($data_treadmill['functional_capacity']) ?></div>
                    </div>
                    <div class="data-item">
                        <label><i class="fas fa-lungs me-2"></i>Chest Pain</label>
                        <div class="value"><?= htmlspecialchars($data_treadmill['chest_pain']) ?></div>
                    </div>
                    <div class="data-item">
                        <label><i class="fas fa-heartbeat me-2"></i>Arrhythmia</label>
                        <div class="value"><?= htmlspecialchars($data_treadmill['arrhythmia']) ?></div>
                    </div>
                    <div class="data-item">
                        <label><i class="fas fa-wave-square me-2"></i>ST Changes</label>
                        <div class="value">
                            <?= htmlspecialchars($data_treadmill['st_changes']) ?>
                            <?php if (!empty($data_treadmill['st_changes_description'])): ?>
                                <div style="margin-top: 5px; font-size: 0.9rem; color: var(--secondary-color);">
                                    <?= htmlspecialchars($data_treadmill['st_changes_description']) ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="data-section">
                <h3 class="section-title"><i class="fas fa-chart-bar"></i>Skor Risiko</h3>
                <div class="data-grid">
                    <div class="data-item">
                        <label><i class="fas fa-trophy me-2"></i>Duke Treadmill Score</label>
                        <div class="value">
                            <?= htmlspecialchars($data_treadmill['duke_score']) ?>
                            <?php 
                            $dukeScore = floatval($data_treadmill['duke_score']);
                            if ($dukeScore >= 5) {
                                echo '<span class="risk-indicator risk-low">Low Risk</span>';
                            } elseif ($dukeScore >= -10) {
                                echo '<span class="risk-indicator risk-moderate">Moderate Risk</span>';
                            } else {
                                echo '<span class="risk-indicator risk-high">High Risk</span>';
                            }
                            ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="data-section">
                <h3 class="section-title"><i class="fas fa-stethoscope"></i>Overall Impression</h3>
                <div class="data-grid-full">
                    <div class="data-item">
                        <div class="value">
                            <?= nl2br(htmlspecialchars($data_treadmill['impression'])) ?>
                        </div>
                    </div>
                </div>
            </div>

            <form id="formTreadmill" action="" method="POST">
                <input type="hidden" name="treadmill_id" value="<?= htmlspecialchars($data_treadmill['id']) ?>">
                
                <div class="data-section">
                    <h3 class="section-title"><i class="fas fa-edit"></i>Recommendation</h3>
                    <div class="data-grid-full">
                        <div class="data-item">
                            <div class="form-group">
                                <textarea name="recommendation" class="form-control" rows="8" required placeholder="Masukkan rekomendasi untuk pasien..."><?= htmlspecialchars($data_treadmill['recommendation']) ?></textarea>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="action-buttons-bottom">
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save mr-2"></i> Simpan Recommendation</button>
                    <button type="button" class="btn btn-secondary" onclick="window.close()"><i class="fas fa-times mr-2"></i> Tutup</button>
                </div>
            </form>
        </div>
    </div>

    <script>
    $(document).ready(function() {
        $('#formTreadmill').on('submit', function(e) {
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
                    submitBtn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-2"></i> Menyimpan...');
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
                    submitBtn.prop('disabled', false).html('<i class="fas fa-save mr-2"></i> Simpan Recommendation');
                }
            });
        });
    });
    </script>
</body>
</html>
