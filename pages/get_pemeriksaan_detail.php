<?php
// =============================================================================
// GET DETAIL PEMERIKSAAN MCU - AJAX ENDPOINT
// =============================================================================

session_start();
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header('HTTP/1.1 403 Forbidden');
    exit('Access Denied');
}

include '../conf/koneksi.php';

if ($koneksi->connect_error) {
    die("Database Error: " . $koneksi->connect_error);
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id <= 0) {
    echo '<div class="alert alert-warning">ID tidak valid</div>';
    exit;
}

// Get registration data
$query = "SELECT r.*, p.nm_pasien, p.no_ktp, p.no_tlp, p.jk, p.tmp_lahir, p.tgl_lahir, p.alamat, 
                 p.perusahaan_pasien, pr.nama_perusahaan, d.nama AS nm_dokter, 
                 pk.nama_paket, pk.harga AS harga_paket,
                 tm.status AS status_mandiri, tp.status AS status_perusahaan,
                 tm.nama_pasien AS nama_pasien_mandiri, tm.periode_bulan AS periode_mandiri,
                 tp.periode_bulan AS periode_perusahaan
          FROM registrasi_mcu r
          LEFT JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
          LEFT JOIN perusahaan pr ON p.perusahaan_pasien = pr.kode_perusahaan
          LEFT JOIN dokter d ON r.dokter_nik = d.nik
          LEFT JOIN paket pk ON r.paket_id = pk.id
          LEFT JOIN tagihan_mandiri tm ON r.tagihan_mandiri_id = tm.id
          LEFT JOIN tagihan_perusahaan tp ON r.tagihan_perusahaan_id = tp.id
          WHERE r.id = ?";

$stmt = $koneksi->prepare($query);
$stmt->bind_param("i", $id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo '<div class="alert alert-warning">Data tidak ditemukan</div>';
    exit;
}

$row = $result->fetch_assoc();

// Get pemeriksaan details
function getPemeriksaanDetails($koneksi, $registrasiId) {
    $checkQuery = "SELECT paket_id, tindakan_ids FROM registrasi_mcu WHERE id = ?";
    $checkStmt = $koneksi->prepare($checkQuery);
    $checkStmt->bind_param("i", $registrasiId);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();
    
    if ($checkResult->num_rows === 0) {
        return [];
    }
    
    $registrationData = $checkResult->fetch_assoc();
    $paketId = $registrationData['paket_id'];
    $tindakanIds = $registrationData['tindakan_ids'];
    
    $pemeriksaan = [];
    
    // If it's a package
    if (!empty($paketId)) {
        $query = "SELECT 
                    t.nama_tindakan AS nama_pemeriksaan,
                    t.harga,
                    t.kategori
                  FROM paket_detail pd
                  JOIN tindakan t ON pd.tindakan_id = t.id
                  WHERE pd.paket_id = ?
                  ORDER BY t.kategori, t.nama_tindakan";
        
        $stmt = $koneksi->prepare($query);
        $stmt->bind_param("i", $paketId);
        $stmt->execute();
        $result = $stmt->get_result();
        
        while ($row = $result->fetch_assoc()) {
            $pemeriksaan[] = $row;
        }
    } 
    // If it's individual procedures (non-package)
    else if (!empty($tindakanIds)) {
        $idsArray = explode(',', $tindakanIds);
        
        if (empty($idsArray)) {
            return [];
        }
        
        $placeholders = implode(',', array_fill(0, count($idsArray), '?'));
        
        $query = "SELECT 
                    nama_tindakan AS nama_pemeriksaan,
                    harga,
                    kategori
                  FROM tindakan 
                  WHERE id IN ($placeholders)
                  ORDER BY kategori, nama_tindakan";
        
        $stmt = $koneksi->prepare($query);
        
        // Bind parameters dynamically
        $types = str_repeat('i', count($idsArray));
        $stmt->bind_param($types, ...$idsArray);
        
        $stmt->execute();
        $result = $stmt->get_result();
        
        while ($row = $result->fetch_assoc()) {
            $pemeriksaan[] = $row;
        }
    }
    
    return $pemeriksaan;
}

$pemeriksaan_details = getPemeriksaanDetails($koneksi, $id);

// Calculate total
$total_pemeriksaan = 0;
foreach ($pemeriksaan_details as $p) {
    $total_pemeriksaan += $p['harga'];
}

// Format tanggal
$tanggal_formatted = date('d F Y', strtotime($row['tanggal']));
$tgl_lahir_formatted = !empty($row['tgl_lahir']) ? date('d F Y', strtotime($row['tgl_lahir'])) : '-';

// Get payment status
function getStatusPembayaran($row) {
    if ($row['jenis_pembiayaan'] === 'Perusahaan' && isset($row['status_perusahaan'])) {
        return $row['status_perusahaan'];
    } elseif ($row['jenis_pembiayaan'] === 'Mandiri' && isset($row['status_mandiri'])) {
        return $row['status_mandiri'];
    }
    return 'Belum Dibayar';
}

$status_pembayaran = getStatusPembayaran($row);
$badge_class = ($status_pembayaran === 'Lunas') ? 'badge-success' : 'badge-warning';
$financing_badge_class = ($row['jenis_pembiayaan'] === 'Mandiri') ? 'badge-mandiri' : 'badge-perusahaan';

// Group pemeriksaan by kategori
$pemeriksaan_by_kategori = [];
foreach ($pemeriksaan_details as $p) {
    $kategori = $p['kategori'] ?? 'Lainnya';
    if (!isset($pemeriksaan_by_kategori[$kategori])) {
        $pemeriksaan_by_kategori[$kategori] = [];
    }
    $pemeriksaan_by_kategori[$kategori][] = $p;
}
?>

<div class="detail-container">
    <!-- Patient Information -->
    <div class="card mb-3">
        <div class="card-header bg-light">
            <h5 class="mb-0"><i class="fas fa-user-circle mr-2"></i>Informasi Pasien</h5>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-6">
                    <div class="info-row">
                        <span class="info-label">Nama Pasien</span>
                        <span class="info-value"><?= htmlspecialchars($row['nm_pasien']) ?></span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">No. Rekam Medis</span>
                        <span class="info-value badge badge-primary"><?= htmlspecialchars($row['no_rkm_medis']) ?></span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">No. KTP</span>
                        <span class="info-value"><?= !empty($row['no_ktp']) ? htmlspecialchars($row['no_ktp']) : '-' ?></span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">Jenis Kelamin</span>
                        <span class="info-value"><?= $row['jk'] === 'L' ? 'Laki-laki' : 'Perempuan' ?></span>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="info-row">
                        <span class="info-label">Tanggal Lahir</span>
                        <span class="info-value"><?= $tgl_lahir_formatted ?></span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">Tempat Lahir</span>
                        <span class="info-value"><?= !empty($row['tmp_lahir']) ? htmlspecialchars($row['tmp_lahir']) : '-' ?></span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">No. Telepon</span>
                        <span class="info-value"><?= !empty($row['no_tlp']) ? htmlspecialchars($row['no_tlp']) : '-' ?></span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">Alamat</span>
                        <span class="info-value"><?= !empty($row['alamat']) ? htmlspecialchars($row['alamat']) : '-' ?></span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Registration Information -->
    <div class="card mb-3">
        <div class="card-header bg-light">
            <h5 class="mb-0"><i class="fas fa-file-medical-alt mr-2"></i>Informasi Registrasi MCU</h5>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-4">
                    <div class="info-row">
                        <span class="info-label">Tanggal Registrasi</span>
                        <span class="info-value"><?= $tanggal_formatted ?></span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">Dokter Pemeriksa</span>
                        <span class="info-value"><?= !empty($row['nm_dokter']) ? htmlspecialchars($row['nm_dokter']) : '-' ?></span>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="info-row">
                        <span class="info-label">Paket MCU</span>
                        <span class="info-value"><?= !empty($row['nama_paket']) ? htmlspecialchars($row['nama_paket']) : 'Tidak memakai paket' ?></span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">Perusahaan</span>
                        <span class="info-value">
                            <?= !empty($row['nama_perusahaan']) ? htmlspecialchars($row['nama_perusahaan']) : 
                               (!empty($row['perusahaan_pasien']) ? htmlspecialchars($row['perusahaan_pasien']) : '-') ?>
                        </span>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="info-row">
                        <span class="info-label">Jenis Pembiayaan</span>
                        <span class="info-value">
                            <span class="badge <?= $financing_badge_class ?>">
                                <?= htmlspecialchars($row['jenis_pembiayaan']) ?>
                            </span>
                        </span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">Status Pembayaran</span>
                        <span class="info-value">
                            <span class="badge <?= $badge_class ?>">
                                <?= htmlspecialchars($status_pembayaran) ?>
                            </span>
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Pemeriksaan Details -->
    <div class="card mb-3">
        <div class="card-header bg-light">
            <h5 class="mb-0"><i class="fas fa-stethoscope mr-2"></i>Detail Pemeriksaan</h5>
        </div>
        <div class="card-body">
            <?php if (!empty($pemeriksaan_details)): ?>
                <?php foreach ($pemeriksaan_by_kategori as $kategori => $items): ?>
                    <div class="kategori-section mb-3">
                        <h6 class="kategori-title">
                            <i class="fas fa-folder mr-2"></i><?= htmlspecialchars($kategori) ?>
                            <span class="badge badge-secondary ml-2"><?= count($items) ?> item</span>
                        </h6>
                        <div class="kategori-items">
                            <?php foreach ($items as $item): ?>
                                <div class="pemeriksaan-item">
                                    <span class="pemeriksaan-nama"><?= htmlspecialchars($item['nama_pemeriksaan']) ?></span>
                                    <span class="pemeriksaan-harga">Rp <?= number_format($item['harga'], 0, ',', '.') ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
                
                <div class="total-section mt-4 pt-3 border-top">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="total-label">Jumlah Pemeriksaan</div>
                            <div class="total-value"><?= count($pemeriksaan_details) ?> item</div>
                        </div>
                        <div class="col-md-6 text-right">
                            <div class="total-label">Total Biaya Pemeriksaan</div>
                            <div class="total-value h4 text-primary">Rp <?= number_format($total_pemeriksaan, 0, ',', '.') ?></div>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <div class="text-center py-4">
                    <i class="fas fa-stethoscope fa-3x text-muted mb-3"></i>
                    <p class="text-muted">Tidak ada data pemeriksaan</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Payment Information -->
    <div class="card">
        <div class="card-header bg-light">
            <h5 class="mb-0"><i class="fas fa-money-bill-wave mr-2"></i>Informasi Pembayaran</h5>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-4">
                    <div class="info-row">
                        <span class="info-label">Total Biaya</span>
                        <span class="info-value h5 text-primary">Rp <?= number_format($row['total_harga'], 0, ',', '.') ?></span>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="info-row">
                        <span class="info-label">Jenis Pembayaran</span>
                        <span class="info-value"><?= htmlspecialchars($row['jenis_pembiayaan']) ?></span>
                    </div>
                    <?php if ($row['jenis_pembiayaan'] === 'Mandiri'): ?>
                        <div class="info-row">
                            <span class="info-label">Nama Pasien (Tagihan)</span>
                            <span class="info-value"><?= !empty($row['nama_pasien_mandiri']) ? htmlspecialchars($row['nama_pasien_mandiri']) : htmlspecialchars($row['nm_pasien']) ?></span>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="col-md-4">
                    <div class="info-row">
                        <span class="info-label">Status</span>
                        <span class="info-value">
                            <span class="badge <?= $badge_class ?>">
                                <?= htmlspecialchars($status_pembayaran) ?>
                            </span>
                        </span>
                    </div>
                    <?php if (!empty($row['periode_mandiri']) || !empty($row['periode_perusahaan'])): ?>
                        <div class="info-row">
                            <span class="info-label">Periode Tagihan</span>
                            <span class="info-value"><?= !empty($row['periode_mandiri']) ? $row['periode_mandiri'] : $row['periode_perusahaan'] ?></span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.info-row {
    display: flex;
    justify-content: space-between;
    padding: 8px 0;
    border-bottom: 1px solid #f0f0f0;
}

.info-row:last-child {
    border-bottom: none;
}

.info-label {
    font-weight: 600;
    color: #495057;
}

.info-value {
    color: #212529;
}

.kategori-section {
    background-color: #f8f9fa;
    border-radius: 5px;
    padding: 15px;
}

.kategori-title {
    color: #495057;
    margin-bottom: 10px;
    padding-bottom: 8px;
    border-bottom: 2px solid #dee2e6;
}

.pemeriksaan-item {
    display: flex;
    justify-content: space-between;
    padding: 8px 10px;
    border-bottom: 1px solid #e9ecef;
}

.pemeriksaan-item:last-child {
    border-bottom: none;
}

.pemeriksaan-nama {
    color: #212529;
}

.pemeriksaan-harga {
    color: #28a745;
    font-weight: 500;
}

.total-section {
    background-color: #f8f9fa;
    border-radius: 5px;
    padding: 15px;
}

.total-label {
    font-size: 0.9rem;
    color: #6c757d;
}

.total-value {
    font-weight: 600;
    color: #212529;
}

.badge-mandiri {
    background-color: #28a745;
    color: white;
}

.badge-perusahaan {
    background-color: #007bff;
    color: white;
}

.badge-success {
    background-color: #28a745;
    color: white;
}

.badge-warning {
    background-color: #ffc107;
    color: #212529;
}
</style>
