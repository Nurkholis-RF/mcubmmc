<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include '../conf/koneksi.php';

 $registrasi_mcu_id = $_GET['registrasi_mcu_id'] ?? null;
 $no_rkm_medis = $_GET['no_rkm_medis'] ?? null;

if (empty($registrasi_mcu_id) || empty($no_rkm_medis)) {
    die('<div class="alert alert-danger">Parameter tidak valid.</div>');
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
    die('<div class="alert alert-warning">Hasil radiologi untuk pemeriksaan ini belum tersedia.</div>');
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
    die('<div class="alert alert-danger">Data registrasi pasien tidak ditemukan.</div>');
}

 $jenis_kelamin = ($pasien['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
?>

<!-- KONTEN MODAL UTAMA (tanpa modal gambar di dalamnya) -->
<div class="modal-detail-radiologi">
    <style>
        /* CSS untuk konten modal */
        .detail-container {
            max-width: 100%;
            background: #ffffff;
            border-radius: 8px;
            overflow: hidden;
        }
        .detail-header {
            background: linear-gradient(135deg, #004085, #002752);
            color: white;
            padding: 20px;
            position: relative;
        }
        .detail-header h4 {
            margin: 0;
            font-size: 1.5rem;
            font-weight: 600;
        }
        .detail-status {
            background: rgba(255,255,255,0.2);
            color: white;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 500;
        }
        .detail-content {
            padding: 25px;
        }
        .patient-info {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 20px;
            margin-bottom: 25px;
            border-left: 4px solid #004085;
        }
        .patient-info h5 {
            color: #004085;
            margin-bottom: 15px;
            font-size: 1.2rem;
        }
        .patient-info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 15px;
        }
        .info-item {
            display: flex;
            flex-direction: column;
        }
        .info-label {
            font-weight: 600;
            color: #495057;
            font-size: 0.9rem;
            margin-bottom: 5px;
        }
        .info-value {
            color: #212529;
            font-size: 1rem;
        }
        .exam-tabs {
            display: flex;
            border-bottom: 2px solid #e9ecef;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }
        .exam-tab {
            padding: 12px 20px;
            cursor: pointer;
            border-bottom: 3px solid transparent;
            transition: all 0.3s ease;
            font-weight: 500;
            white-space: nowrap;
        }
        .exam-tab:hover {
            background-color: #f8f9fa;
            color: #004085;
        }
        .exam-tab.active {
            border-bottom: 3px solid #004085;
            color: #004085;
            font-weight: 600;
        }
        .exam-content {
            display: none;
        }
        .exam-content.active {
            display: block;
            animation: fadeIn 0.3s ease;
        }
        .exam-section {
            margin-bottom: 25px;
        }
        .exam-section h6 {
            color: #004085;
            margin-bottom: 15px;
            font-size: 1.1rem;
            border-bottom: 1px solid #e9ecef;
            padding-bottom: 8px;
        }
        .exam-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 15px;
        }
        .exam-item {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 6px;
            border: 1px solid #dee2e6;
        }
        .exam-item label {
            display: block;
            font-weight: 600;
            margin-bottom: 8px;
            color: #495057;
            font-size: 0.95rem;
        }
        .exam-item .value {
            color: #212529;
            font-size: 0.95rem;
            line-height: 1.5;
        }
        .exam-textarea {
            background: white;
            border: 1px solid #ced4da;
            border-radius: 4px;
            padding: 12px;
            min-height: 120px;
            font-size: 0.95rem;
            line-height: 1.5;
        }
        .image-gallery {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            justify-content: center;
            margin: 20px 0;
        }
        .image-container {
            position: relative;
            display: inline-block;
            transition: transform 0.2s ease;
        }
        .image-container:hover {
            transform: translateY(-2px);
        }
        .gallery-image {
            width: 200px;
            height: 200px;
            object-fit: cover;
            border-radius: 8px;
            border: 2px solid #dee2e6;
            cursor: pointer;
            transition: all 0.3s ease;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .gallery-image:hover {
            border-color: #004085;
            box-shadow: 0 4px 15px rgba(0,64,133,0.2);
        }
        .image-label {
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            background: rgba(0,0,0,0.7);
            color: white;
            padding: 5px;
            text-align: center;
            font-size: 0.8rem;
            border-bottom-left-radius: 6px;
            border-bottom-right-radius: 6px;
        }
        .no-images {
            text-align: center;
            color: #6c757d;
            padding: 40px 20px;
            font-style: italic;
        }
        .exam-type-badge {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 0.8rem;
            font-weight: 600;
            margin-right: 8px;
        }
        .exam-type-thorax {
            background: #e3f2fd;
            color: #0d47a1;
        }
        .exam-type-usg {
            background: #e8f5e9;
            color: #1b5e20;
        }
        .exam-type-other {
            background: #fff3e0;
            color: #e65100;
        }
        /* CSS untuk tombol buka di tab baru */
        .open-new-tab-link {
            position: absolute;
            top: 8px;
            right: 8px;
            background: rgba(0, 0, 0, 0.6);
            color: white;
            padding: 6px 8px;
            border-radius: 4px;
            font-size: 0.9rem;
            opacity: 0; /* Sembunyikan secara default */
            transition: opacity 0.3s ease, transform 0.2s ease;
            z-index: 10; /* Pastikan di atas gambar */
            text-decoration: none;
        }
        .image-container:hover .open-new-tab-link {
            opacity: 1;
        }
        .open-new-tab-link:hover {
            transform: scale(1.1);
            color: #007bff; /* Ubah warna saat di-hover */
            text-decoration: none;
        }
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        @media (max-width: 768px) {
            .detail-content {
                padding: 15px;
            }
            .patient-info-grid {
                grid-template-columns: 1fr;
            }
            .exam-grid {
                grid-template-columns: 1fr;
            }
            .gallery-image {
                width: 150px;
                height: 150px;
            }
            .exam-tabs {
                overflow-x: auto;
                flex-wrap: nowrap;
            }
        }
    </style>

    <div class="detail-container">
        <div class="detail-header">
            <h4><i class="fas fa-x-ray mr-2"></i>Detail Hasil Radiologi</h4>
            <div class="detail-status">
                <i class="fas fa-check-circle mr-1"></i>Laporan Final
            </div>
        </div>

        <div class="detail-content">
            <!-- Informasi Pasien -->
            <div class="patient-info">
                <h5><i class="fas fa-user-injured mr-2"></i>Informasi Pasien</h5>
                <div class="patient-info-grid">
                    <div class="info-item">
                        <span class="info-label">Nama Lengkap</span>
                        <span class="info-value"><?= htmlspecialchars($pasien['nm_pasien']) ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">No. Rekam Medis</span>
                        <span class="info-value"><?= htmlspecialchars($no_rkm_medis) ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Jenis Kelamin & Umur</span>
                        <span class="info-value"><?= $jenis_kelamin ?>, <?= htmlspecialchars($pasien['umur']) ?> Tahun</span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Asal Perusahaan</span>
                        <span class="info-value"><?= htmlspecialchars($pasien['perusahaan']) ?></span>
                    </div>
                </div>
            </div>

            <?php if (count($all_radiologi_data) > 1): ?>
            <!-- Tabs untuk multiple examination types -->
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
                    <!-- Detail Pemeriksaan -->
                    <div class="exam-section">
                        <h6><i class="fas fa-clipboard-list mr-2"></i>Detail Pemeriksaan</h6>
                        <div class="exam-grid">
                            <div class="exam-item">
                                <label>Jenis Pemeriksaan</label>
                                <div class="value">
                                    <span class="exam-type-badge <?= $examClass ?>">
                                        <?= htmlspecialchars($radiologi['nama_tindakan']) ?>
                                    </span>
                                </div>
                            </div>
                            <div class="exam-item">
                                <label>Tanggal & Waktu Pemeriksaan</label>
                                <div class="value"><?= date('d F Y H:i', strtotime($radiologi['tanggal_periksa'])) ?></div>
                            </div>
                        </div>
                    </div>

                    <!-- Hasil & Keterangan -->
                    <div class="exam-section">
                        <h6><i class="fas fa-notes-medical mr-2"></i>Hasil & Keterangan</h6>
                        <div class="exam-grid">
                            <div class="exam-item" style="grid-column: 1 / -1;">
                                <label>Hasil Diagnosa</label>
                                <div class="exam-textarea"><?= nl2br(htmlspecialchars($radiologi['hasil_diagnosa'])) ?></div>
                            </div>
                            <div class="exam-item" style="grid-column: 1 / -1;">
                                <label>Keterangan Tambahan</label>
                                <div class="exam-textarea"><?= nl2br(htmlspecialchars($radiologi['keterangan'])) ?></div>
                            </div>
                        </div>
                    </div>

                    <!-- Bukti Pemeriksaan -->
                    <div class="exam-section">
                        <h6><i class="fas fa-image mr-2"></i>Bukti Pemeriksaan</h6>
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
                                                 class="gallery-image"
                                                 data-src="<?= htmlspecialchars($image_path) ?>"
                                                 data-title="<?= htmlspecialchars($photo['label']) . ' - ' . htmlspecialchars($radiologi['nama_tindakan']) ?>"
                                                 onclick="openImageModal(this)">
                                            
                                            <!-- Opsi buka di tab baru -->
                                            <a href="<?= htmlspecialchars($image_path) ?>" 
                                               target="_blank" 
                                               rel="noopener noreferrer" 
                                               class="open-new-tab-link"
                                               title="Buka gambar di tab baru">
                                                <i class="fas fa-external-link-alt"></i>
                                            </a>

                                            <div class="image-label"><?= htmlspecialchars($photo['label']) ?></div>
                                        </div>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="no-images">
                                <i class="fas fa-image fa-3x mb-3" style="color: #dee2e6;"></i>
                                <p>Tidak ada foto hasil yang diunggah</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<!-- MODAL GAMBAR BESAR (akan dipindahkan ke body oleh JS) -->
<div id="imageModal" class="image-modal" style="display: none;">
    <style>
        /* CSS untuk modal gambar, dipisahkan agar tidak bentrok */
        .image-modal {
            position: fixed;
            z-index: 10560; /* Pastikan di atas modal Bootstrap (10550) */
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.95);
            display: flex;
            align-items: center;
            justify-content: center;
            animation: fadeIn 0.3s ease;
        }
        .modal-image-content {
            position: relative;
            width: 95%;
            max-width: 1200px;
            max-height: 95vh;
            background: transparent;
        }
        .modal-image-header {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            background: rgba(0,0,0,0.8);
            color: white;
            padding: 15px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            z-index: 1001;
            border-top-left-radius: 8px;
            border-top-right-radius: 8px;
        }
        .modal-image-title {
            margin: 0;
            font-size: 1.1rem;
        }
        .close-image-modal {
            color: white;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
            background: none;
            border: none;
            width: 40px;
            height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            transition: background 0.3s ease;
        }
        .close-image-modal:hover {
            background: rgba(255,255,255,0.1);
        }
        .modal-image-body {
            padding: 70px 20px 20px;
            text-align: center;
            height: calc(100vh - 90px);
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .modal-image {
            max-width: 100%;
            max-height: 100%;
            object-fit: contain;
            border-radius: 8px;
            box-shadow: 0 5px 25px rgba(0,0,0,0.3);
            transition: transform 0.3s ease;
        }
        .zoom-controls {
            position: absolute;
            bottom: 20px;
            left: 50%;
            transform: translateX(-50%);
            display: flex;
            gap: 10px;
            z-index: 1001;
        }
        .zoom-btn {
            background: rgba(255,255,255,0.2);
            border: none;
            color: white;
            width: 50px;
            height: 50px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            font-size: 1.5rem;
            transition: all 0.3s ease;
            backdrop-filter: blur(10px);
        }
        .zoom-btn:hover {
            background: rgba(255,255,255,0.3);
            transform: scale(1.1);
        }
    </style>
    <div class="modal-image-content">
        <div class="modal-image-header">
            <h5 class="modal-image-title" id="modalImageTitle">Detail Gambar</h5>
            <button class="close-image-modal" onclick="closeImageModal()">&times;</button>
        </div>
        <div class="modal-image-body">
            <img id="modalImage" class="modal-image" alt="Gambar Radiologi">
        </div>
        <div class="zoom-controls">
            <button class="zoom-btn" onclick="zoomIn()" title="Perbesar">
                <i class="fas fa-search-plus"></i>
            </button>
            <button class="zoom-btn" onclick="zoomOut()" title="Perkecil">
                <i class="fas fa-search-minus"></i>
            </button>
            <button class="zoom-btn" onclick="resetZoom()" title="Reset Zoom">
                <i class="fas fa-compress"></i>
            </button>
        </div>
    </div>
</div>

<script>
// Variabel dan fungsi untuk modal gambar
let currentZoom = 1;
const ZOOM_STEP = 0.3;
const MAX_ZOOM = 3;
const MIN_ZOOM = 0.5;

// Fungsi untuk membuka modal gambar
function openImageModal(element) {
    const modal = document.getElementById('imageModal');
    const modalImage = document.getElementById('modalImage');
    const modalTitle = document.getElementById('modalImageTitle');
    
    modalImage.src = element.dataset.src;
    modalTitle.textContent = element.dataset.title;
    modal.style.display = 'flex'; // Gunakan flex untuk centering
    
    // Cegah scroll pada body dan modal induk
    document.body.style.overflow = 'hidden';
    const parentModal = document.querySelector('#detailModal .modal-dialog');
    if (parentModal) {
        parentModal.style.overflowY = 'hidden';
    }
    
    currentZoom = 1;
    updateImageZoom();
}

// Fungsi untuk menutup modal gambar
function closeImageModal() {
    const modal = document.getElementById('imageModal');
    modal.style.display = 'none';
    currentZoom = 1;
    
    // Kembalikan scroll
    document.body.style.overflow = 'auto';
    const parentModal = document.querySelector('#detailModal .modal-dialog');
    if (parentModal) {
        parentModal.style.overflowY = 'auto';
    }
}

// Fungsi zoom in
function zoomIn() {
    if (currentZoom < MAX_ZOOM) {
        currentZoom += ZOOM_STEP;
        updateImageZoom();
    }
}

// Fungsi zoom out
function zoomOut() {
    if (currentZoom > MIN_ZOOM) {
        currentZoom -= ZOOM_STEP;
        updateImageZoom();
    }
}

// Fungsi reset zoom
function resetZoom() {
    currentZoom = 1;
    updateImageZoom();
}

// Update zoom pada gambar
function updateImageZoom() {
    const modalImage = document.getElementById('modalImage');
    modalImage.style.transform = `scale(${currentZoom})`;
}

// Event listener untuk modal gambar
document.addEventListener('DOMContentLoaded', function() {
    // Pindahkan modal gambar ke body untuk menghindari masalah z-index
    const imageModal = document.getElementById('imageModal');
    if (imageModal && !document.body.contains(imageModal)) {
        document.body.appendChild(imageModal);
    }
    
    // Tutup modal saat klik di luar area gambar
    imageModal.addEventListener('click', function(e) {
        if (e.target === this) {
            closeImageModal();
        }
    });

    // Keyboard controls
    document.addEventListener('keydown', function(e) {
        if (imageModal.style.display === 'flex') {
            switch(e.key) {
                case 'Escape':
                    closeImageModal();
                    break;
                case '+':
                case '=':
                    e.preventDefault();
                    zoomIn();
                    break;
                case '-':
                    e.preventDefault();
                    zoomOut();
                    break;
                case '0':
                    e.preventDefault();
                    resetZoom();
                    break;
            }
        }
    });
});
</script>
