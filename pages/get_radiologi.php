<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include '../conf/koneksi.php';

 $registrasi_mcu_id = $_GET['registrasi_mcu_id'] ?? null;
 $no_rkm_medis = $_GET['no_rkm_medis'] ?? null;

if (empty($registrasi_mcu_id) || empty($no_rkm_medis)) {
    die('<div class="error-page"><div class="error-code">404</div><div class="error-message">Parameter tidak valid.</div></div>');
}

// Query untuk mendapatkan semua data radiologi yang sudah ada untuk registrasi ini
 $sql_cek = "SELECT r.id, r.tanggal_periksa, t.nama_tindakan, r.hasil_diagnosa, r.keterangan, r.foto_hasil, r.foto_hasil_2, r.foto_hasil_3 
            FROM radiologi r
            JOIN tindakan t ON r.tindakan_id = t.id
            WHERE r.registrasi_mcu_id = ?
            ORDER BY r.tanggal_periksa ASC";
 $stmt_cek = $koneksi->prepare($sql_cek);
 $stmt_cek->bind_param("i", $registrasi_mcu_id);
 $stmt_cek->execute();
 $result_cek = $stmt_cek->get_result();

// Kumpulkan semua data radiologi
 $all_radiologi_data = [];
while ($row = $result_cek->fetch_assoc()) {
    $all_radiologi_data[] = $row;
}

// Jika data tidak ditemukan, tampilkan pesan error
if (empty($all_radiologi_data)) {
    die('<div class="error-page"><div class="error-code">404</div><div class="error-message">Hasil radiologi untuk pemeriksaan ini belum tersedia.</div></div>');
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
    die('<div class="error-page"><div class="error-code">404</div><div class="error-message">Data registrasi pasien tidak ditemukan.</div></div>');
}

 $jenis_kelamin = ($pasien['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hasil Radiologi - <?= htmlspecialchars($pasien['nm_pasien']) ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-color: #004085; /* Biru tua yang lebih formal */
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
            max-width: 1500px;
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
            font-size: 2rem;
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
            font-size: 1.4rem;
            color: var(--dark-color);
        }
        .patient-info p {
            margin: 10px 0;
            font-size: 1.1rem;
            color: var(--secondary-color);
        }
        .patient-info strong {
            color: var(--dark-color);
        }
        .data-section {
            margin-bottom: 30px;
        }
        .section-title {
            font-size: 1.4rem;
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
        /* Grid untuk item data biasa (2 kolom) */
        .data-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
        }
        /* Grid khusus untuk kolom penuh pada bagian Hasil & Keterangan */
        .data-grid-full {
            display: grid;
            grid-template-columns: 1fr; /* Hanya SATU kolom yang mengambil lebar penuh */
            gap: 25px; /* Jarak antar kolom diperbesar */
        }
        .data-item {
            background-color: #f8f9fa;
            padding: 20px; /* Padding diperbesar untuk ruang lebih */
            border-radius: 6px;
            border: 1px solid #dee2e6;
        }
        .data-item label {
            display: block;
            font-weight: 600;
            margin-bottom: 12px; /* Jarak label ke textarea diperbesar */
            color: var(--dark-color);
            font-size: 1.15rem; /* Font label sedikit lebih besar */
        }
        .data-item .value {
            font-size: 1.1rem;
            color: #495057;
            min-height: 40px;
            padding: 8px 0;
        }
        /* Style untuk textarea yang readonly, dioptimalkan untuk keterbacaan */
        .data-item textarea.value {
            width: 100%;
            border: 1px solid #ced4da; /* Border tetap ada untuk membatasi area */
            background-color: #ffffff; /* Background putih untuk kontras maksimal */
            resize: none; /* Nonaktifkan resize agar tampilan konsisten */
            font-family: 'Inter', sans-serif;
            font-size: 1.15rem; /* Font lebih besar untuk kemudahan membaca */
            line-height: 1.6; /* Jarak antar baris yang nyaman */
            padding: 15px; /* Padding dalam textarea */
            border-radius: 4px;
            min-height: 180px; /* TINGGI MINIMUM DIPERBESAR SIGNIFIKAN */
        }
        .file-preview {
            margin-top: 20px;
            text-align: center;
        }
        .file-preview img {
            max-width: 100%;
            height: auto;
            max-height: 700px;
            border-radius: var(--border-radius);
            border: 2px solid #ced4da;
            cursor: pointer;
            box-shadow: var(--box-shadow);
            transition: transform 0.2s ease-in-out;
            margin-bottom: 15px;
        }
        .file-preview img:hover {
            transform: scale(1.02);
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
            transition: background-color 0.2s;
        }
        .file-preview .action-link:hover {
            background-color: #003366;
            text-decoration: none;
            color: white;
        }
        .file-preview .action-link i {
            margin-right: 8px;
        }
        .info-text {
            font-size: 1.1rem;
            margin: 15px 0;
            padding: 15px;
            background-color: #d1ecf1;
            border-left: 5px solid #0c5460;
            border-radius: 4px;
            color: #0c5460;
        }
        .close-btn {
            position: absolute;
            top: 20px;
            right: 20px;
            background: rgba(255,255,255,0.2);
            border: none;
            color: white;
            width: 45px;
            height: 45px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            font-size: 1.3rem;
            transition: background-color 0.2s;
        }
        .close-btn:hover {
            background: rgba(255,255,255,0.4);
        }
        /* Modal untuk gambar besar */
        .image-modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.9);
            cursor: pointer;
        }
        .modal-content {
            margin: auto;
            display: block;
            width: 90%;
            max-width: 1400px;
            max-height: 90%;
            margin-top: 5%;
        }
        .close-modal {
            position: absolute;
            top: 20px;
            right: 45px;
            color: #f1f1f1;
            font-size: 50px;
            font-weight: bold;
            transition: 0.3s;
        }
        .close-modal:hover,
        .close-modal:focus {
            color: #bbb;
            text-decoration: none;
            cursor: pointer;
        }
        .zoom-controls {
            position: absolute;
            bottom: 30px;
            left: 50%;
            transform: translateX(-50%);
            display: flex;
            gap: 15px;
        }
        .zoom-btn {
            background-color: rgba(255,255,255,0.2);
            border: none;
            color: white;
            width: 60px;
            height: 60px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            font-size: 1.8rem;
            transition: background-color 0.2s;
        }
        .zoom-btn:hover {
            background-color: rgba(255,255,255,0.4);
        }
        /* Style untuk multiple images */
        .image-gallery {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            justify-content: center;
            margin-top: 20px;
        }
        .image-gallery img {
            max-width: 300px;
            max-height: 300px;
            object-fit: contain;
            border-radius: var(--border-radius);
            border: 2px solid #ced4da;
            cursor: pointer;
            box-shadow: var(--box-shadow);
            transition: transform 0.2s ease-in-out;
        }
        .image-gallery img:hover {
            transform: scale(1.05);
        }
        .image-container {
            position: relative;
            display: inline-block;
        }
        .image-label {
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            background: rgba(0, 0, 0, 0.7);
            color: white;
            padding: 5px;
            text-align: center;
            border-bottom-left-radius: var(--border-radius);
            border-bottom-right-radius: var(--border-radius);
            font-size: 0.9rem;
        }
        /* Navigation untuk multiple images */
        .image-navigation {
            display: flex;
            justify-content: center;
            margin-top: 15px;
            gap: 10px;
        }
        .nav-btn {
            background-color: var(--primary-color);
            color: white;
            border: none;
            padding: 8px 15px;
            border-radius: 5px;
            cursor: pointer;
            transition: background-color 0.2s;
        }
        .nav-btn:hover {
            background-color: #003366;
        }
        .nav-btn:disabled {
            background-color: #cccccc;
            cursor: not-allowed;
        }
        .image-counter {
            display: flex;
            align-items: center;
            padding: 0 15px;
            font-weight: 600;
        }
        /* Tab styling untuk multiple examination types */
        .exam-tabs {
            display: flex;
            border-bottom: 2px solid #e9ecef;
            margin-bottom: 20px;
        }
        .exam-tab {
            padding: 12px 20px;
            cursor: pointer;
            border-bottom: 3px solid transparent;
            transition: all 0.2s;
            font-weight: 500;
        }
        .exam-tab:hover {
            background-color: #f8f9fa;
        }
        .exam-tab.active {
            border-bottom: 3px solid var(--primary-color);
            color: var(--primary-color);
            font-weight: 600;
        }
        .exam-content {
            display: none;
        }
        .exam-content.active {
            display: block;
        }
        .exam-type-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 4px;
            font-size: 0.8rem;
            font-weight: 600;
            margin-right: 10px;
        }
        .exam-type-thorax {
            background-color: #e3f2fd;
            color: #0d47a1;
        }
        .exam-type-usg {
            background-color: #e8f5e9;
            color: #1b5e20;
        }
        .exam-type-other {
            background-color: #fff3e0;
            color: #e65100;
        }
    </style>
</head>
<body>
    <div class="main-container">
        <button class="close-btn" onclick="window.close()" title="Tutup Jendela">
            <i class="fas fa-times"></i>
        </button>
        <header class="header">
            <h1><i class="fas fa-x-ray me-3"></i>Hasil Radiologi</h1>
            <span class="status-badge">
                <i class="fas fa-check-circle"></i>
                Dokumen Final
            </span>
        </header>
        <div class="content">
            <div class="patient-info">
                <h2><i class="fas fa-user-injured me-2"></i>Informasi Pasien</h2>
                <p><strong>Nama Lengkap:</strong> <?= htmlspecialchars($pasien['nm_pasien']) ?></p>
                <p><strong>No. Rekam Medis:</strong> <?= htmlspecialchars($no_rkm_medis) ?></p>
                <p><strong>Jenis Kelamin & Umur:</strong> <?= $jenis_kelamin ?>, <?= htmlspecialchars($pasien['umur']) ?> Tahun</p>
                <p><strong>Asal Perusahaan:</strong> <?= htmlspecialchars($pasien['perusahaan']) ?></p>
            </div>

            <?php if (count($all_radiologi_data) > 1): ?>
            <!-- Multiple examination types - use tabs -->
            <div class="exam-tabs">
                <?php foreach ($all_radiologi_data as $index => $radiologi): ?>
                    <?php
                    $examType = 'other';
                    $examClass = 'exam-type-other';
                    if (stripos($radiologi['nama_tindakan'], 'thorax') !== false || stripos($radiologi['nama_tindakan'], 'thoraks') !== false) {
                        $examType = 'thorax';
                        $examClass = 'exam-type-thorax';
                    } elseif (stripos($radiologi['nama_tindakan'], 'usg') !== false) {
                        $examType = 'usg';
                        $examClass = 'exam-type-usg';
                    }
                    ?>
                    <div class="exam-tab <?= $index === 0 ? 'active' : '' ?>" data-tab="<?= $index ?>">
                        <span class="exam-type-badge <?= $examClass ?>">
                            <?= htmlspecialchars($radiologi['nama_tindakan']) ?>
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <?php foreach ($all_radiologi_data as $index => $radiologi): ?>
                <?php
                $examType = 'other';
                $examClass = 'exam-type-other';
                if (stripos($radiologi['nama_tindakan'], 'thorax') !== false || stripos($radiologi['nama_tindakan'], 'thoraks') !== false) {
                    $examType = 'thorax';
                    $examClass = 'exam-type-thorax';
                } elseif (stripos($radiologi['nama_tindakan'], 'usg') !== false) {
                    $examType = 'usg';
                    $examClass = 'exam-type-usg';
                }
                ?>
                
                <div class="exam-content <?= $index === 0 ? 'active' : '' ?>" data-content="<?= $index ?>">
                    <div class="data-section">
                        <h3 class="section-title"><i class="fas fa-clipboard-list"></i>Detail Pemeriksaan</h3>
                        <div class="data-grid">
                            <div class="data-item">
                                <label>Jenis Pemeriksaan</label>
                                <div class="value">
                                    <span class="exam-type-badge <?= $examClass ?>">
                                        <?= htmlspecialchars($radiologi['nama_tindakan']) ?>
                                    </span>
                                </div>
                            </div>
                            <div class="data-item">
                                <label>Tanggal & Waktu Pemeriksaan</label>
                                <div class="value"><?= date('d F Y H:i', strtotime($radiologi['tanggal_periksa'])) ?></div>
                            </div>
                        </div>
                    </div>

                    <div class="data-section">
                        <h3 class="section-title"><i class="fas fa-notes-medical"></i>Hasil & Keterangan</h3>
                        <div class="data-grid-full">
                            <div class="data-item">
                                <label>Hasil Diagnosa</label>
                                <textarea class="value" readonly rows="10"><?= htmlspecialchars($radiologi['hasil_diagnosa']) ?></textarea>
                            </div>
                            <div class="data-item">
                                <label>Keterangan Tambahan</label>
                                <textarea class="value" readonly rows="5"><?= htmlspecialchars($radiologi['keterangan']) ?></textarea>
                            </div>
                        </div>
                    </div>

                    <div class="data-section">
                        <h3 class="section-title"><i class="fas fa-image"></i>Bukti Pemeriksaan</h3>
                        <div class="file-preview">
                            <?php
                            // Kumpulkan semua foto yang ada
                            $all_photos = [];
                            if (!empty($radiologi['foto_hasil'])) {
                                $all_photos[] = [
                                    'file' => $radiologi['foto_hasil'],
                                    'label' => 'Gambar 1'
                                ];
                            }
                            if (!empty($radiologi['foto_hasil_2'])) {
                                $all_photos[] = [
                                    'file' => $radiologi['foto_hasil_2'],
                                    'label' => 'Gambar 2'
                                ];
                            }
                            if (!empty($radiologi['foto_hasil_3'])) {
                                $all_photos[] = [
                                    'file' => $radiologi['foto_hasil_3'],
                                    'label' => 'Gambar 3'
                                ];
                            }
                            
                            if (!empty($all_photos)):
                            ?>
                                <?php if (count($all_photos) > 1): ?>
                                    <!-- Multiple images gallery -->
                                    <div class="image-gallery">
                                        <?php foreach ($all_photos as $photoIndex => $photo): ?>
                                            <?php
                                            // Cari file di semua folder yang mungkin
                                            $folders = ['thorax', 'usg', 'radiologi'];
                                            $image_found = false;
                                            $image_path = '';
                                            
                                            foreach ($folders as $folder) {
                                                $temp_path = "../uploads/$folder/" . $photo['file'];
                                                if (file_exists($temp_path)) {
                                                    $image_path = $temp_path;
                                                    $image_found = true;
                                                    break;
                                                }
                                            }
                                            
                                            if ($image_found):
                                            ?>
                                                <div class="image-container">
                                                    <img src="<?= htmlspecialchars($image_path) ?>" 
                                                         alt="<?= htmlspecialchars($photo['label']) ?>" 
                                                         onclick="openModal('<?= htmlspecialchars($image_path) ?>', <?= $photoIndex ?>, <?= $index ?>)">
                                                    <div class="image-label"><?= htmlspecialchars($photo['label']) ?></div>
                                                </div>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </div>
                                    
                                    <div class="image-navigation">
                                        <button class="nav-btn" id="prevBtn_<?= $index ?>" onclick="navigateImage(-1, <?= $index ?>)" disabled>
                                            <i class="fas fa-chevron-left"></i> Sebelumnya
                                        </button>
                                        <div class="image-counter">
                                            <span id="currentImage_<?= $index ?>">1</span> / <span id="totalImages_<?= $index ?>"><?= count($all_photos) ?></span>
                                        </div>
                                        <button class="nav-btn" id="nextBtn_<?= $index ?>" onclick="navigateImage(1, <?= $index ?>)">
                                            Berikutnya <i class="fas fa-chevron-right"></i>
                                        </button>
                                    </div>
                                <?php else: ?>
                                    <!-- Single image -->
                                    <?php
                                    // Cari file di semua folder yang mungkin
                                    $folders = ['thorax', 'usg', 'radiologi'];
                                    $image_found = false;
                                    $image_path = '';
                                    
                                    foreach ($folders as $folder) {
                                        $temp_path = "../uploads/$folder/" . $all_photos[0]['file'];
                                        if (file_exists($temp_path)) {
                                            $image_path = $temp_path;
                                            $image_found = true;
                                            break;
                                        }
                                    }
                                    
                                    if ($image_found):
                                    ?>
                                        <img id="radiologyImage_<?= $index ?>" src="<?= htmlspecialchars($image_path) ?>" 
                                             alt="Hasil Radiologi" 
                                             onclick="openModal('<?= htmlspecialchars($image_path) ?>', 0, <?= $index ?>)">
                                    <?php else: ?>
                                        <p class="text-muted">File gambar tidak ditemukan di server.</p>
                                    <?php endif; ?>
                                <?php endif; ?>
                                
                                <div class="info-text">
                                    <i class="fas fa-info-circle"></i> <strong>Klik gambar di atas untuk melihat dalam ukuran penuh dan menggunakan kontrol zoom.</strong>
                                </div>
                                
                                <?php if ($image_found): ?>
                                    <a href="<?= htmlspecialchars($image_path) ?>" target="_blank" class="action-link">
                                        <i class="fas fa-external-link-alt"></i> Buka Gambar di Tab Baru
                                    </a>
                                <?php endif; ?>
                            <?php else: ?>
                                <p class="text-muted">Tidak ada foto hasil yang diunggah.</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Modal untuk gambar besar -->
    <div id="imageModal" class="image-modal">
        <span class="close-modal" onclick="closeModal()">&times;</span>
        <img class="modal-content" id="modalImage">
        <div class="zoom-controls">
            <button class="zoom-btn" onclick="zoomIn()" title="Perbesar (+)"><i class="fas fa-search-plus"></i></button>
            <button class="zoom-btn" onclick="zoomOut()" title="Perkecil (-)"><i class="fas fa-search-minus"></i></button>
            <button class="zoom-btn" onclick="resetZoom()" title="Reset (0)"><i class="fas fa-compress"></i></button>
        </div>
    </div>

    <script>
    // Fungsi untuk modal gambar
    let zoomLevel = 1;
    let currentImageIndex = 0;
    let currentExamIndex = 0;
    let totalImages = 0;
    let allImagePaths = {};
    
    // Initialize all image paths for each examination
    <?php foreach ($all_radiologi_data as $examIndex => $radiologi): ?>
        <?php
        $all_photos = [];
        if (!empty($radiologi['foto_hasil'])) {
            $all_photos[] = $radiologi['foto_hasil'];
        }
        if (!empty($radiologi['foto_hasil_2'])) {
            $all_photos[] = $radiologi['foto_hasil_2'];
        }
        if (!empty($radiologi['foto_hasil_3'])) {
            $all_photos[] = $radiologi['foto_hasil_3'];
        }
        
        $image_paths = [];
        foreach ($all_photos as $photo) {
            $image_found = false;
            $image_path = '';
            
            foreach (['thorax', 'usg', 'radiologi'] as $folder) {
                $temp_path = "../uploads/$folder/" . $photo;
                if (file_exists($temp_path)) {
                    $image_path = $temp_path;
                    $image_found = true;
                    break;
                }
            }
            
            if ($image_found) {
                $image_paths[] = "'$image_path'";
            }
        }
        ?>
        allImagePaths[<?= $examIndex ?>] = [<?= implode(',', $image_paths) ?>];
    <?php endforeach; ?>
    
    // Tab functionality
    document.querySelectorAll('.exam-tab').forEach(tab => {
        tab.addEventListener('click', function() {
            const tabId = this.getAttribute('data-tab');
            
            // Remove active class from all tabs and contents
            document.querySelectorAll('.exam-tab').forEach(t => t.classList.remove('active'));
            document.querySelectorAll('.exam-content').forEach(c => c.classList.remove('active'));
            
            // Add active class to clicked tab and corresponding content
            this.classList.add('active');
            document.querySelector(`.exam-content[data-content="${tabId}"]`).classList.add('active');
            
            // Update current exam index
            currentExamIndex = parseInt(tabId);
            currentImageIndex = 0;
            totalImages = allImagePaths[currentExamIndex] ? allImagePaths[currentExamIndex].length : 0;
        });
    });
    
    function openModal(src, imageIndex, examIndex) {
        document.getElementById('imageModal').style.display = 'block';
        document.getElementById('modalImage').src = src;
        currentImageIndex = imageIndex;
        currentExamIndex = examIndex;
        zoomLevel = 1;
        document.getElementById('modalImage').style.transform = 'scale(1)';
        updateNavigationButtons();
    }
    
    function closeModal() {
        document.getElementById('imageModal').style.display = 'none';
    }
    
    function zoomIn() {
        zoomLevel += 0.3;
        if (zoomLevel > 3) zoomLevel = 3;
        document.getElementById('modalImage').style.transform = `scale(${zoomLevel})`;
    }
    
    function zoomOut() {
        zoomLevel -= 0.3;
        if (zoomLevel < 0.5) zoomLevel = 0.5;
        document.getElementById('modalImage').style.transform = `scale(${zoomLevel})`;
    }
    
    function resetZoom() {
        zoomLevel = 1;
        document.getElementById('modalImage').style.transform = 'scale(1)';
    }
    
    function navigateImage(direction, examIndex) {
        currentImageIndex += direction;
        totalImages = allImagePaths[examIndex] ? allImagePaths[examIndex].length : 0;
        
        if (currentImageIndex < 0) currentImageIndex = 0;
        if (currentImageIndex >= totalImages) currentImageIndex = totalImages - 1;
        
        document.getElementById('modalImage').src = allImagePaths[examIndex][currentImageIndex];
        document.getElementById(`currentImage_${examIndex}`).textContent = currentImageIndex + 1;
        updateNavigationButtons();
        resetZoom();
    }
    
    function updateNavigationButtons() {
        const prevBtn = document.getElementById(`prevBtn_${currentExamIndex}`);
        const nextBtn = document.getElementById(`nextBtn_${currentExamIndex}`);
        
        if (prevBtn) {
            prevBtn.disabled = currentImageIndex <= 0;
        }
        
        if (nextBtn) {
            nextBtn.disabled = currentImageIndex >= totalImages - 1;
        }
        
        const currentImageElement = document.getElementById(`currentImage_${currentExamIndex}`);
        if (currentImageElement) {
            currentImageElement.textContent = currentImageIndex + 1;
        }
    }
    
    // Tutup modal saat klik di luar gambar
    window.onclick = function(event) {
        const modal = document.getElementById('imageModal');
        if (event.target == modal) {
            closeModal();
        }
    }
    
    // Tombol keyboard untuk zoom dan navigasi
    document.addEventListener('keydown', function(event) {
        if (document.getElementById('imageModal').style.display === 'block') {
            if (event.key === '+' || event.key === '=') {
                event.preventDefault();
                zoomIn();
            } else if (event.key === '-' || event.key === '_') {
                event.preventDefault();
                zoomOut();
            } else if (event.key === '0') {
                event.preventDefault();
                resetZoom();
            } else if (event.key === 'Escape') {
                closeModal();
            } else if (event.key === 'ArrowLeft') {
                event.preventDefault();
                navigateImage(-1, currentExamIndex);
            } else if (event.key === 'ArrowRight') {
                event.preventDefault();
                navigateImage(1, currentExamIndex);
            }
        }
    });
    </script>
</body>
</html>
