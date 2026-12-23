<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include '../conf/koneksi.php';

// --- LOGIKA UNTUK MENANGANI UPDATE HASIL DIAGNOSA (DIJALANKAN JIKA ADA POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $response = ['status' => 'error', 'message' => 'Permintaan tidak valid.'];

    $spirometri_id = $_POST['spirometri_id'] ?? null;
    $hasil_diagnosa = $_POST['hasil_diagnosa'] ?? null;

    if (empty($spirometri_id)) {
        $response['message'] = 'ID spirometri tidak ditemukan.';
    } elseif (empty($hasil_diagnosa)) {
        $response['message'] = 'Hasil diagnosa tidak boleh kosong.';
    } else {
        try {
            // Hanya update kolom hasil_diagnosa
            $sql = "UPDATE spirometri SET hasil_diagnosa = ? WHERE id = ?";
            $stmt = $koneksi->prepare($sql);
            $stmt->bind_param("si", $hasil_diagnosa, $spirometri_id);
            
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
    die('<div class="error-container"><div class="error-icon"><i class="fas fa-exclamation-triangle"></i></div><div class="error-title">Parameter Tidak Valid</div><div class="error-message">ID registrasi atau nomor rekam medis tidak valid.</div></div>');
}

// Cek apakah data spirometri sudah ada. Jika belum, tampilkan error.
 $sql_cek = "SELECT * FROM spirometri WHERE registrasi_mcu_id = ?";
 $stmt_cek = $koneksi->prepare($sql_cek);
 $stmt_cek->bind_param("i", $registrasi_mcu_id);
 $stmt_cek->execute();
 $result_cek = $stmt_cek->get_result();
 $data_spirometri = $result_cek->fetch_assoc();

if (!$data_spirometri) {
    die('<div class="error-container"><div class="error-icon"><i class="fas fa-lungs"></i></div><div class="error-title">Data Tidak Ditemukan</div><div class="error-message">Data spirometri untuk pasien ini belum tersedia. Silakan input data pemeriksaan terlebih dahulu.</div></div>');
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
    <title>Hasil Spirometri - <?= htmlspecialchars($pasien['nm_pasien']) ?></title>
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
        
        .file-preview {
            margin-top: 20px;
            text-align: center;
            padding: 20px;
            background-color: #f8f9fa;
            border-radius: var(--border-radius);
            border: 1px solid #e9ecef;
            position: relative;
        }
        
        .image-viewport {
            display: inline-block;
            position: relative;
            overflow: hidden;
            border-radius: var(--border-radius);
            border: 2px solid #ced4da;
            box-shadow: var(--box-shadow);
            background-color: #fff;
            max-width: 100%;
            cursor: grab;
        }
        
        .image-viewport:active {
            cursor: grabbing;
        }
        
        .image-wrapper {
            position: relative;
            display: inline-block;
            transition: var(--transition);
            transform-origin: center center;
        }
        
        .image-wrapper img {
            display: block;
            max-width: 100%;
            height: auto;
            user-select: none;
            -webkit-user-drag: none;
            -khtml-user-drag: none;
            -moz-user-drag: none;
            -o-user-drag: none;
            user-drag: none;
        }
        
        .controls-container {
            position: absolute;
            top: 10px;
            right: 10px;
            display: flex;
            flex-direction: column;
            gap: 5px;
            z-index: 10;
        }
        
        .rotate-controls {
            display: flex;
            gap: 5px;
            background-color: rgba(0, 0, 0, 0.7);
            padding: 5px;
            border-radius: 8px;
            opacity: 0;
            transition: var(--transition);
        }
        
        .zoom-controls {
            display: flex;
            gap: 5px;
            background-color: rgba(0, 0, 0, 0.7);
            padding: 5px;
            border-radius: 8px;
            opacity: 0;
            transition: var(--transition);
            margin-top: 5px;
        }
        
        .file-preview:hover .rotate-controls,
        .file-preview:hover .zoom-controls {
            opacity: 1;
        }
        
        .control-btn {
            width: 35px;
            height: 35px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            font-size: 1rem;
            transition: var(--transition);
            border: none;
            background-color: rgba(255, 255, 255, 0.2);
            color: white;
        }
        
        .control-btn:hover {
            background-color: rgba(255, 255, 255, 0.4);
            transform: scale(1.1);
        }
        
        .file-preview .action-link {
            display: inline-block;
            margin-top: 20px;
            padding: 12px 25px;
            background-color: var(--primary-color);
            color: white;
            text-decoration: none;
            font-size: 1.1rem;
            font-weight: 500;
            border-radius: 6px;
            transition: var(--transition);
        }
        
        .file-preview .action-link:hover {
            background-color: #003366;
            text-decoration: none;
            color: white;
        }
        
        .file-preview .action-link i {
            margin-right: 8px;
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
            <button class="action-btn close-btn" onclick="window.close()" title="Tutup Jendela">
                <i class="fas fa-times"></i>
            </button>
        </div>
        
        <header class="header">
            <div class="header-content">
                <div>
                    <h1><i class="fas fa-lungs me-3"></i>Hasil Spirometri</h1>
                    <div class="subtitle">Pemeriksaan Fungsi Paru-Paru</div>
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
                        <label><i class="fas fa-calendar-day me-2"></i>Tanggal & Waktu Pemeriksaan</label>
                        <div class="value"><?= date('d F Y', strtotime($data_spirometri['tanggal_periksa'])) ?></div>
                    </div>
                </div>
            </div>

            <div class="data-section">
                <h3 class="section-title"><i class="fas fa-chart-line"></i>Hasil Pemeriksaan Spirometri</h3>
                <div class="data-grid">
                    <div class="data-item">
                        <label><i class="fas fa-percentage me-2"></i>FVC (%)</label>
                        <div class="value"><?= htmlspecialchars($data_spirometri['fvc']) ?>%</div>
                    </div>
                    <div class="data-item">
                        <label><i class="fas fa-percentage me-2"></i>FEV1 (%)</label>
                        <div class="value"><?= htmlspecialchars($data_spirometri['fev1']) ?>%</div>
                    </div>
                    <div class="data-item">
                        <label><i class="fas fa-percentage me-2"></i>Ratio FEV1/FVC (%)</label>
                        <div class="value"><?= htmlspecialchars($data_spirometri['ratio_fev1_fvc']) ?>%</div>
                    </div>
                </div>
            </div>

            <div class="data-section">
                <h3 class="section-title"><i class="fas fa-image"></i>Bukti Pemeriksaan</h3>
                <div class="file-preview">
                    <?php 
                    if (!empty($data_spirometri['foto_alat']) && file_exists('../uploads/spirometri/' . $data_spirometri['foto_alat'])): 
                    ?>
                        <div class="image-viewport" id="imageViewport">
                            <div class="image-wrapper" id="imageWrapper">
                                <img id="spirometryImage" src="../uploads/spirometri/<?= htmlspecialchars($data_spirometri['foto_alat']) ?>" alt="Hasil Spirometri">
                            </div>
                            <div class="controls-container">
                                <div class="rotate-controls">
                                    <button class="control-btn" onclick="rotateImage(-90)" title="Putar Kiri">
                                        <i class="fas fa-undo"></i>
                                    </button>
                                    <button class="control-btn" onclick="rotateImage(90)" title="Putar Kanan">
                                        <i class="fas fa-redo"></i>
                                    </button>
                                    <button class="control-btn" onclick="resetRotation()" title="Reset">
                                        <i class="fas fa-sync"></i>
                                    </button>
                                </div>
                                <div class="zoom-controls">
                                    <button class="control-btn" onclick="zoomIn()" title="Perbesar">
                                        <i class="fas fa-search-plus"></i>
                                    </button>
                                    <button class="control-btn" onclick="zoomOut()" title="Perkecil">
                                        <i class="fas fa-search-minus"></i>
                                    </button>
                                    <button class="control-btn" onclick="resetZoom()" title="Reset Zoom">
                                        <i class="fas fa-compress"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                        <a href="../uploads/spirometri/<?= htmlspecialchars($data_spirometri['foto_alat']) ?>" target="_blank" class="action-link">
                            <i class="fas fa-external-link-alt"></i> Buka Gambar di Tab Baru
                        </a>
                    <?php else: ?>
                        <div class="data-item">
                            <label><i class="fas fa-exclamation-triangle me-2"></i>Status</label>
                            <div class="value">Tidak ada foto hasil yang diunggah.</div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <form id="formSpirometri" action="" method="POST">
                <input type="hidden" name="spirometri_id" value="<?= htmlspecialchars($data_spirometri['id']) ?>">
                
                <div class="data-section">
                    <h3 class="section-title"><i class="fas fa-edit"></i>Hasil Diagnosa</h3>
                    <div class="data-grid-full">
                        <div class="data-item">
                            <div class="form-group">
                                <textarea name="hasil_diagnosa" class="form-control" rows="8" required placeholder="Masukkan hasil diagnosa pemeriksaan spirometri..."><?= htmlspecialchars($data_spirometri['hasil_diagnosa']) ?></textarea>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="action-buttons-bottom">
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save mr-2"></i> Simpan Diagnosa</button>
                    <button type="button" class="btn btn-secondary" onclick="window.close()"><i class="fas fa-times mr-2"></i> Tutup</button>
                </div>
            </form>
        </div>
    </div>

    <script>
    let currentRotation = 0;
    let currentScale = 1;
    let isDragging = false;
    let startX, startY, scrollLeft, scrollTop;
    
    // Fungsi untuk memuat gambar dan mendapatkan dimensi asli
    function getImageDimensions(callback) {
        const img = new Image();
        img.onload = function() {
            callback({
                width: this.width,
                height: this.height
            });
        };
        img.src = document.getElementById('spirometryImage').src;
    }
    
    function rotateImage(degrees) {
        currentRotation += degrees;
        updateTransform();
    }
    
    function resetRotation() {
        currentRotation = 0;
        updateTransform();
    }
    
    function zoomIn() {
        currentScale = Math.min(currentScale + 0.2, 3);
        updateTransform();
    }
    
    function zoomOut() {
        currentScale = Math.max(currentScale - 0.2, 0.5);
        updateTransform();
    }
    
    function resetZoom() {
        currentScale = 1;
        updateTransform();
    }
    
    function updateTransform() {
        const wrapper = document.getElementById('imageWrapper');
        wrapper.style.transform = `rotate(${currentRotation}deg) scale(${currentScale})`;
    }
    
    // Fungsi untuk drag gambar
    function initDragAndZoom() {
        const viewport = document.getElementById('imageViewport');
        
        viewport.addEventListener('mousedown', (e) => {
            isDragging = true;
            viewport.style.cursor = 'grabbing';
            startX = e.pageX - viewport.offsetLeft;
            startY = e.pageY - viewport.offsetTop;
            scrollLeft = viewport.scrollLeft;
            scrollTop = viewport.scrollTop;
        });
        
        viewport.addEventListener('mouseleave', () => {
            isDragging = false;
            viewport.style.cursor = 'grab';
        });
        
        viewport.addEventListener('mouseup', () => {
            isDragging = false;
            viewport.style.cursor = 'grab';
        });
        
        viewport.addEventListener('mousemove', (e) => {
            if (!isDragging) return;
            e.preventDefault();
            const x = e.pageX - viewport.offsetLeft;
            const y = e.pageY - viewport.offsetTop;
            const walkX = (x - startX) * 2;
            const walkY = (y - startY) * 2;
            viewport.scrollLeft = scrollLeft - walkX;
            viewport.scrollTop = scrollTop - walkY;
        });
        
        // Zoom dengan mouse wheel
        viewport.addEventListener('wheel', (e) => {
            e.preventDefault();
            const delta = e.deltaY > 0 ? -0.1 : 0.1;
            currentScale = Math.min(Math.max(0.5, currentScale + delta), 3);
            updateTransform();
        });
    }
    
    // Keyboard shortcuts
    document.addEventListener('keydown', (e) => {
        const viewport = document.getElementById('imageViewport');
        if (!viewport) return;
        
        switch(e.key) {
            case '+':
            case '=':
                e.preventDefault();
                zoomIn();
                break;
            case '-':
            case '_':
                e.preventDefault();
                zoomOut();
                break;
            case '0':
                e.preventDefault();
                resetZoom();
                break;
            case 'ArrowLeft':
                e.preventDefault();
                rotateImage(-90);
                break;
            case 'ArrowRight':
                e.preventDefault();
                rotateImage(90);
                break;
            case 'r':
            case 'R':
                e.preventDefault();
                resetRotation();
                break;
        }
    });
    
    // Inisialisasi saat halaman dimuat
    $(document).ready(function() {
        // Inisialisasi drag dan zoom
        initDragAndZoom();
        
        // Dapatkan dimensi asli gambar
        getImageDimensions(function(dimensions) {
            const wrapper = document.getElementById('imageWrapper');
            const viewport = document.getElementById('imageViewport');
            
            // Set ukuran awal viewport
            const maxWidth = Math.min(dimensions.width, 800);
            viewport.style.width = maxWidth + 'px';
            viewport.style.height = 'auto';
        });
        
        $('#formSpirometri').on('submit', function(e) {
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
                    submitBtn.prop('disabled', false).html('<i class="fas fa-save mr-2"></i> Simpan Diagnosa');
                }
            });
        });
    });
    </script>
</body>
</html>
