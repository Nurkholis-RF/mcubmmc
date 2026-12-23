<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include '../conf/koneksi.php';

// Ambil parameter yang dibutuhkan - dukung kedua nama parameter
$registrasi_mcu_id = $_GET['registrasi_mcu_id'] ?? null;
$no_rkm_medis = $_GET['no_rkm_medis'] ?? $_GET['no_rekam_medis'] ?? null;

// Validasi parameter
if (empty($no_rkm_medis)) {
    die('<div class="alert alert-danger">No. Rekam Medis tidak valid</div>');
}

// Jika registrasi_mcu_id tidak ada, cari dari database berdasarkan no_rkm_medis
if (empty($registrasi_mcu_id)) {
    $query = $koneksi->query("
        SELECT id FROM registrasi_mcu 
        WHERE no_rkm_medis = '" . $koneksi->real_escape_string($no_rkm_medis) . "'
        ORDER BY tanggal DESC 
        LIMIT 1
    ");
    
    if ($query && $query->num_rows > 0) {
        $row = $query->fetch_assoc();
        $registrasi_mcu_id = $row['id'];
    } else {
        die('<div class="alert alert-danger">Tidak ditemukan registrasi MCU untuk pasien dengan No. RM: ' . htmlspecialchars($no_rkm_medis) . '</div>');
    }
}

// Function to determine color based on result and reference value
function warnaHasil($hasil, $nilai_rujukan, $no_rkm_medis, $conn) {
    // Default color is black
    $warna = 'black';
    
    // If result or reference is empty, return default color
    if (empty($hasil) || empty($nilai_rujukan) || trim($hasil) === '') {
        return $warna;
    }
    
    // Clean and normalize values
    $hasil = trim($hasil);
    $nilai_rujukan = trim($nilai_rujukan);
    
    // Handle gender-specific reference values (e.g., "P: 0-31 / L: 0-35")
    if (preg_match('/^\s*P\s*:\s*(.+?)\s*\/\s*L\s*:\s*(.+?)\s*$/i', $nilai_rujukan, $matches)) {
        // Get patient's gender from database
        $query = $conn->query("SELECT jk FROM pasien WHERE no_rkm_medis = '$no_rkm_medis' LIMIT 1");
        if ($query && $query->num_rows > 0) {
            $pasien = $query->fetch_assoc();
            $jenis_kelamin = strtoupper($pasien['jk']);
            
            // Use appropriate reference based on gender
            if ($jenis_kelamin == 'P' || $jenis_kelamin == 'W') {
                $nilai_rujukan = trim($matches[1]); // Female reference
            } else {
                $nilai_rujukan = trim($matches[2]); // Male reference
            }
        }
    }
    
    // Normalize special characters in reference value
    $nilai_rujukan = str_replace(['–', '—', '−', '~'], '-', $nilai_rujukan);
    
    // Handle numeric ranges (e.g., "12-17.5", "12 - 17.5")
    if (preg_match('/^([\d.,]+)\s*-\s*([\d.,]+)$/', $nilai_rujukan, $matches)) {
        $min = (float) str_replace(',', '.', $matches[1]);
        $max = (float) str_replace(',', '.', $matches[2]);
        $nilai_hasil = (float) str_replace(',', '.', $hasil);
        
        if ($nilai_hasil < $min) {
            $warna = 'blue'; // Below normal
        } elseif ($nilai_hasil > $max) {
            $warna = 'red'; // Above normal
        }
        // Else remains black (normal)
    }
    // Handle less than or equal (≤ or <=)
    elseif (preg_match('/^(≤|<=)\s*([\d.,]+)$/i', $nilai_rujukan, $matches)) {
        $max = (float) str_replace(',', '.', $matches[2]);
        $nilai_hasil = (float) str_replace(',', '.', $hasil);
        
        if ($nilai_hasil > $max) {
            $warna = 'red'; // Above normal
        }
    }
    // Handle less than (<)
    elseif (preg_match('/^<\s*([\d.,]+)$/i', $nilai_rujukan, $matches)) {
        $max = (float) str_replace(',', '.', $matches[1]);
        $nilai_hasil = (float) str_replace(',', '.', $hasil);
        
        if ($nilai_hasil >= $max) {
            $warna = 'red'; // Above normal
        }
    }
    // Handle greater than or equal (≥ or >=)
    elseif (preg_match('/^(≥|>=)\s*([\d.,]+)$/i', $nilai_rujukan, $matches)) {
        $min = (float) str_replace(',', '.', $matches[2]);
        $nilai_hasil = (float) str_replace(',', '.', $hasil);
        
        if ($nilai_hasil < $min) {
            $warna = 'blue'; // Below normal
        }
    }
    // Handle greater than (>)
    elseif (preg_match('/^>\s*([\d.,]+)$/i', $nilai_rujukan, $matches)) {
        $min = (float) str_replace(',', '.', $matches[1]);
        $nilai_hasil = (float) str_replace(',', '.', $hasil);
        
        if ($nilai_hasil <= $min) {
            $warna = 'blue'; // Below normal
        }
    }
    // Handle text values (NEGATIF, NORMAL, JERNIH, NON REAKTIF, etc.)
    else {
        $hasil_upper = strtoupper($hasil);
        $rujukan_upper = strtoupper($nilai_rujukan);
        
        // Common normal text values
        $normal_values = ['NEGATIF', 'NORMAL', 'JERNIH', 'NON REAKTIF', 'POSITIF', 'REAKTIF', 'KUNING JERNIH'];
        
        // If result doesn't match reference, mark as abnormal (red)
        if ($hasil_upper !== $rujukan_upper) {
            $warna = 'red';
        }
        // Special case: if both are in normal values list, consider as normal (black)
        elseif (in_array($hasil_upper, $normal_values) && in_array($rujukan_upper, $normal_values)) {
            $warna = 'black';
        }
    }
    
    return $warna;
}

// Function to extract sub-jenis from parameter name
function extractSubJenis($parameter) {
    $sub_jenis = '';
    
    // Check if parameter starts with known sub-jenis
    if (preg_match('/^(Makroskopis|Mikroskopis)_(.+)$/', $parameter, $matches)) {
        $sub_jenis = $matches[1];
    }
    
    return $sub_jenis;
}

// Function to clean parameter name
function cleanParameterName($parameter) {
    // Remove sub-jenis prefix from parameter
    return preg_replace('/^(Makroskopis|Mikroskopis)_/', '', $parameter);
}

try {
    // Get registration and patient data
    $query_registrasi = $koneksi->query("
        SELECT r.*, p.*, 
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE r.id = '$registrasi_mcu_id'
        LIMIT 1
    ");
    
    if (!$query_registrasi) {
        throw new Exception("Error query registrasi");
    }
    
    if ($query_registrasi->num_rows === 0) {
        throw new Exception("Data registrasi tidak ditemukan");
    }
    
    $registrasi = $query_registrasi->fetch_assoc();
    $pasien = $registrasi;
    $no_rekam_medis = $registrasi['no_rkm_medis'] ?? 'N/A';
    $nama_pasien = $registrasi['nm_pasien'] ?? 'N/A';
    $jenis_kelamin = ($registrasi['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
    $umur = ($registrasi['umur'] ?? '0') . ' tahun';
    $perusahaan = !empty($registrasi['perusahaan']) ? $registrasi['perusahaan'] : '-';
    $nip_departemen = !empty($registrasi['nip']) ? $registrasi['nip'] : '-';
    $jenis_pekerjaan = !empty($registrasi['pekerjaan']) ? $registrasi['pekerjaan'] : '-';

    // Get lab results for this registration
    $query_hasil = $koneksi->query("
        SELECT h.*, p.nama as nama_petugas, p.jabatan as jabatan_petugas,
        GROUP_CONCAT(DISTINCT hj.jenis_pemeriksaan ORDER BY hj.jenis_pemeriksaan SEPARATOR ', ') as semua_jenis,
        MAX(h.tanggal_periksa) as tanggal_terakhir,
        h.catatan
        FROM hasil_laboratorium h
        LEFT JOIN petugas p ON h.petugas_input = p.nik
        LEFT JOIN hasil_laboratorium_jenis hj ON h.id = hj.hasil_id
        WHERE h.registrasi_mcu_id = '$registrasi_mcu_id'
        GROUP BY h.registrasi_mcu_id
    ");

    if (!$query_hasil) {
        throw new Exception("Error query hasil lab");
    }

    if ($query_hasil->num_rows === 0) {
        // Jika tidak ada hasil lab, tetap tampilkan data pasien dengan pesan
        $hasil_lab = [
            'tanggal_terakhir' => date('Y-m-d'),
            'catatan' => '',
            'nama_petugas' => 'Petugas Laboratorium',
            'jabatan_petugas' => 'Analis Kesehatan'
        ];
    } else {
        $hasil_lab = $query_hasil->fetch_assoc();
    }

    // Format catatan into lines
    $catatan_lines = [];
    if (!empty($hasil_lab['catatan'])) {
        if (strpos($hasil_lab['catatan'], "\n") !== false) {
            $catatan_lines = explode("\n", $hasil_lab['catatan']);
        } elseif (strpos($hasil_lab['catatan'], "|") !== false) {
            $catatan_lines = explode("|", $hasil_lab['catatan']);
        } else {
            $catatan_lines = [$hasil_lab['catatan']];
        }
        $catatan_lines = array_map('trim', $catatan_lines);
    }

    // Get all examination details
    $query_details = $koneksi->query("
        SELECT 
            hj.jenis_pemeriksaan, 
            hd.*
        FROM hasil_laboratorium_jenis hj
        JOIN hasil_laboratorium_detail hd ON hj.id = hd.hasil_jenis_id
        WHERE hj.hasil_id IN (
            SELECT id FROM hasil_laboratorium 
            WHERE registrasi_mcu_id = '$registrasi_mcu_id'
        )
        ORDER BY hj.jenis_pemeriksaan, hd.id ASC
    ");
    
    if (!$query_details) {
        throw new Exception("Error query details");
    }
    
    $details = [];
    if ($query_details->num_rows > 0) {
        $details = $query_details->fetch_all(MYSQLI_ASSOC);
    }

    // Get petugas data
    $nama_petugas = $hasil_lab['nama_petugas'] ?? 'Petugas Laboratorium';
    $jabatan_petugas = $hasil_lab['jabatan_petugas'] ?? 'Analis Kesehatan';

} catch (Exception $e) {
    exit('<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hasil Lab - <?= htmlspecialchars($nama_pasien) ?> (<?= htmlspecialchars($no_rekam_medis) ?>)</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* RESET STYLE */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', 'Helvetica Neue', Arial, sans-serif;
            font-size: 14px;
            line-height: 1.6;
            color: #333;
            background-color: #f8f9fc;
        }
        
        /* KONTAINER UTAMA */
        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
        }
        
        /* HEADER */
        .header {
            background: linear-gradient(135deg, #1e5799 0%,#2989d8 100%);
            color: white;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
        
        .header-title {
            text-align: center;
        }
        
        .header-title h1 {
            font-size: 24px;
            font-weight: 600;
            margin-bottom: 5px;
        }
        
        .header-title h2 {
            font-size: 18px;
            font-weight: 400;
            opacity: 0.9;
        }
        
        /* INFORMASI PASIEN */
        .patient-info {
            background-color: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
        }
        
        .patient-info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 15px;
        }
        
        .patient-info-item {
            display: flex;
            margin-bottom: 10px;
        }
        
        .info-label {
            font-weight: 600;
            width: 40%;
            color: #555;
        }
        
        .info-value {
            width: 60%;
            font-weight: 500;
        }
        
        /* CONTENT */
        .content {
            background-color: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
        }
        
        /* JENIS PEMERIKSAAN */
        .jenis-pemeriksaan {
            margin-top: 20px;
            margin-bottom: 10px;
            font-size: 18px;
            font-weight: 600;
            color: #1e5799;
            border-bottom: 2px solid #1e5799;
            padding-bottom: 5px;
        }
        
        .sub-jenis-pemeriksaan {
            margin-top: 15px;
            margin-bottom: 10px;
            font-size: 16px;
            font-weight: 500;
            color: #555;
            border-left: 4px solid #1e5799;
            padding-left: 10px;
            background-color: #f8f9fc;
            padding: 8px 10px;
            border-radius: 0 5px 5px 0;
        }
        
        /* TABEL */
        .result-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
        }
        
        .result-table th {
            background-color: #1e5799;
            color: white;
            font-weight: 500;
            text-align: left;
            padding: 12px 10px;
            font-size: 14px;
        }
        
        .result-table td {
            padding: 10px;
            border-bottom: 1px solid #e1e8ed;
            font-size: 14px;
        }
        
        .result-table tr:nth-child(even) {
            background-color: #f8f9fa;
        }
        
        .result-table tr:hover {
            background-color: #f0f5fa;
        }
        
        .parameter {
            font-weight: 600;
            width: 40%;
        }
        
        .hasil {
            width: 20%;
            text-align: center;
            font-weight: 700;
        }
        
        .nilai-rujukan {
            width: 25%;
        }
        
        .satuan {
            width: 15%;
            text-align: center;
        }
        
        /* STYLE WARNA TEKS */
        .text-red {
            color: #e74c3c !important;
        }
        
        .text-blue {
            color: #3498db !important;
        }
        
        .text-black {
            color: #333 !important;
        }
        
        /* KETERANGAN */
        .keterangan-box {
            background-color: #f8f9fa;
            border: 1px solid #e1e8ed;
            border-left: 4px solid #1e5799;
            border-radius: 5px;
            padding: 15px;
            margin: 20px 0;
        }
        
        .keterangan-box strong {
            color: #1e5799;
            display: block;
            margin-bottom: 10px;
            font-size: 16px;
        }
        
        /* FOOTER */
        .footer {
            background-color: white;
            border-radius: 10px;
            padding: 15px 20px;
            margin-bottom: 20px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .footer-info {
            font-size: 12px;
            color: #666;
        }
        
        /* TOMBOL */
        .button-container {
            text-align: center;
            margin-top: 20px;
        }
        
        .btn {
            padding: 10px 20px;
            font-size: 14px;
            margin: 0 5px;
        }
        
        /* EMPTY MESSAGE */
        .empty-message {
            text-align: center;
            padding: 30px;
            color: #666;
            background-color: white;
            border-radius: 10px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
        }
        
        .empty-message h3 {
            margin-bottom: 10px;
            color: #1e5799;
        }
        
        /* RESPONSIVE */
        @media (max-width: 768px) {
            .patient-info-grid {
                grid-template-columns: 1fr;
            }
            
            .result-table {
                font-size: 12px;
            }
            
            .result-table th, .result-table td {
                padding: 8px 5px;
            }
            
            .footer {
                flex-direction: column;
                text-align: center;
            }
            
            .footer-info {
                margin-bottom: 10px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <div class="header-title">
                <h1>HASIL PEMERIKSAAN LABORATORIUM</h1>
                <h2>Medical Check Up</h2>
            </div>
        </div>
        
        <div class="patient-info">
            <div class="patient-info-grid">
                <div class="patient-info-item">
                    <div class="info-label">Nama</div>
                    <div class="info-value"><?= ($registrasi['jk'] == 'L' ? 'Tn. ' : 'Ny. ') . htmlspecialchars($nama_pasien) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">No. RM</div>
                    <div class="info-value"><?= htmlspecialchars($no_rekam_medis) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Umur/Jenis Kelamin</div>
                    <div class="info-value"><?= htmlspecialchars($umur) ?> / <?= htmlspecialchars($jenis_kelamin) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal MCU</div>
                    <div class="info-value"><?= date('d-m-Y', strtotime($registrasi['tanggal'])) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Instansi/Perusahaan</div>
                    <div class="info-value"><?= htmlspecialchars($perusahaan) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">NIP/Departemen</div>
                    <div class="info-value"><?= htmlspecialchars($nip_departemen) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Jenis Pekerjaan</div>
                    <div class="info-value"><?= htmlspecialchars($jenis_pekerjaan) ?></div>
                </div>
                <div class="patient-info-item">
                    <div class="info-label">Tanggal Pemeriksaan</div>
                    <div class="info-value"><?= !empty($hasil_lab['tanggal_terakhir']) ? date('d-m-Y', strtotime($hasil_lab['tanggal_terakhir'])) : date('d-m-Y') ?></div>
                </div>
            </div>
        </div>
        
        <div class="content">
            <?php if (empty($details)): ?>
                <div class="empty-message">
                    <h3>Belum Ada Data Hasil Pemeriksaan</h3>
                    <p>Data hasil laboratorium untuk pasien ini belum tersedia.</p>
                </div>
            <?php else: ?>
                <?php
                // Kelompokkan berdasarkan jenis pemeriksaan
                $grouped_details = [];
                foreach ($details as $detail) {
                    $jenis_pemeriksaan = $detail['jenis_pemeriksaan'];
                    
                    if (!isset($grouped_details[$jenis_pemeriksaan])) {
                        $grouped_details[$jenis_pemeriksaan] = [];
                    }
                    
                    // Extract sub-jenis dari parameter
                    $sub_jenis = extractSubJenis($detail['parameter']);
                    
                    // Bersihkan parameter name
                    $detail['parameter_clean'] = cleanParameterName($detail['parameter']);
                    $detail['sub_jenis'] = $sub_jenis;
                    
                    $grouped_details[$jenis_pemeriksaan][] = $detail;
                }
                
                // Tampilkan data
                foreach ($grouped_details as $jenis_pemeriksaan => $details_group): 
                ?>
                    <div class="jenis-pemeriksaan">
                        <i class="fas fa-flask me-2"></i><?= htmlspecialchars($jenis_pemeriksaan) ?>
                    </div>
                    
                    <?php
                    // Kelompokkan berdasarkan sub-jenis dalam jenis pemeriksaan ini
                    $sub_jenis_groups = [];
                    foreach ($details_group as $detail) {
                        $sub_jenis = $detail['sub_jenis'];
                        if (!isset($sub_jenis_groups[$sub_jenis])) {
                            $sub_jenis_groups[$sub_jenis] = [];
                        }
                        $sub_jenis_groups[$sub_jenis][] = $detail;
                    }
                    
                    // Tampilkan setiap sub-jenis
                    foreach ($sub_jenis_groups as $sub_jenis => $sub_details):
                        // Tampilkan judul sub-jenis hanya jika ada
                        if (!empty($sub_jenis)): 
                    ?>
                        <div class="sub-jenis-pemeriksaan">
                            <?= htmlspecialchars($sub_jenis) ?>
                        </div>
                    <?php endif; ?>
                    
                    <div class="table-responsive">
                        <table class="result-table">
                            <thead>
                                <tr>
                                    <th class="parameter">PARAMETER</th>
                                    <th class="hasil">HASIL</th>
                                    <th class="nilai-rujukan">NILAI RUJUKAN</th>
                                    <th class="satuan">SATUAN</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                foreach ($sub_details as $detail):
                                    // Gunakan fungsi warnaHasil untuk menentukan warna teks
                                    $warna = warnaHasil($detail['nilai'], $detail['nilai_rujukan'], $no_rkm_medis, $koneksi);
                                    $warna_class = 'text-' . $warna;
                                ?>
                                <tr>
                                    <td class="parameter">
                                        <?= htmlspecialchars($detail['parameter_clean']) ?>
                                    </td>
                                    <td class="hasil <?= $warna_class ?>">
                                        <?= htmlspecialchars($detail['nilai']) ?>
                                    </td>
                                    <td class="nilai-rujukan">
                                        <?= htmlspecialchars($detail['nilai_rujukan']) ?>
                                    </td>
                                    <td class="satuan">
                                        <?= htmlspecialchars($detail['satuan']) ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php endforeach; ?>
                <?php endforeach; 
                ?>
                
                <?php if (!empty($catatan_lines)): ?>
                <div class="keterangan-box">
                    <strong><i class="fas fa-sticky-note me-2"></i>CATATAN:</strong>
                    <?php foreach ($catatan_lines as $line): ?>
                        <div style="margin-bottom: 5px;">
                            <?php 
                            // Split line into label and value if it contains a colon
                            $parts = explode(':', $line, 2);
                            $label = trim($parts[0]);
                            $value = isset($parts[1]) ? trim($parts[1]) : '';
                            ?>
                            <?php if (!empty($label)): ?>
                                <strong><?= htmlspecialchars($label) ?>:</strong>
                            <?php endif; ?>
                            <?= htmlspecialchars($value) ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        
        <div class="footer">
            <div class="footer-info">
                <i class="fas fa-user-md me-2"></i>Petugas: <?= htmlspecialchars($nama_petugas) ?> (<?= htmlspecialchars($jabatan_petugas) ?>)
            </div>
            <div class="footer-info">
                <i class="fas fa-calendar-alt me-2"></i>Diperbarui pada: <?= date('d/m/Y H:i') ?>
            </div>
        </div>
        
        <div class="button-container">
            <button onclick="window.close()" class="btn btn-secondary">
                <i class="fas fa-times me-2"></i>Tutup
            </button>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
