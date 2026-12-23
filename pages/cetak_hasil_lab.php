<?php
error_reporting(0); // Nonaktifkan error reporting
ini_set('display_errors', 0);
session_start();

// Authentication check
if (!isset($_SESSION['user'])) {
    exit('<div class="alert alert-danger">Unauthorized access</div>');
}

include '../conf/koneksi.php';

if (!isset($_GET['registrasi_mcu_id']) || empty($_GET['registrasi_mcu_id'])) {
    exit('<div class="alert alert-danger">ID Registrasi MCU tidak valid</div>');
}

$registrasi_mcu_id = $koneksi->real_escape_string($_GET['registrasi_mcu_id']);

// ====== FUNGSI UNTUK MENGATUR URUTAN BERDASARKAN SESSION ======
function urutkanBerdasarkanSession($data, $urutan_session) {
    // Kelompokkan berdasarkan jenis
    $grouped = [];
    foreach ($data as $row) {
        $jenis = $row['jenis_pemeriksaan'];
        if (!isset($grouped[$jenis])) {
            $grouped[$jenis] = [];
        }
        $grouped[$jenis][] = $row;
    }
    
    // Buat array urutan dari session
    $order = [];
    foreach ($grouped as $jenis => $items) {
        // Cari urutan di session
        $found = false;
        $jenis_clean = trim($jenis);
        $jenis_upper = strtoupper($jenis_clean);
        
        foreach ($urutan_session as $key => $value) {
            $key_clean = trim($key);
            $key_upper = strtoupper($key_clean);
            // Coba exact match atau partial match
            if ($jenis_upper === $key_upper || strpos($jenis_upper, $key_upper) !== false || strpos($key_upper, $jenis_upper) !== false) {
                $order[$jenis] = (int)$value;
                $found = true;
                break;
            }
        }
        if (!$found) {
            $order[$jenis] = 999; // default paling bawah
        }
    }
    
    // Urutkan berdasarkan order
    uksort($grouped, function($a, $b) use ($order) {
        if ($order[$a] == $order[$b]) {
            return strcasecmp($a, $b);
        }
        return $order[$a] - $order[$b];
    });
    
    return $grouped;
}

// ====== SET DEFAULT URUTAN DI SESSION (JIKA BELUM ADA) ======
if (!isset($_SESSION['urutan_lab']) || empty($_SESSION['urutan_lab'])) {
    $_SESSION['urutan_lab'] = [
        'HEMATOLOGI' => 1,
        'KIMIA KLINIK' => 2,
        'URINALISA' => 3,
        'SEROLOGI' => 4,
        'Narkoba' => 5,
    ];
}

// Function to generate QR code
function generateQRCode($data) {
    $baseUrl = 'https://api.qrserver.com/v1/create-qr-code/';
    $params = [
        'size' => '80x80',
        'data' => urlencode($data),
        'margin' => 0,
        'format' => 'png',
        'color' => '000000',
        'bgcolor' => 'FFFFFF',
        'ecc' => 'L'
    ];
    return $baseUrl . '?' . http_build_query($params);
}

// Improved function to determine color based on result and reference value
function warnaHasil($hasil, $nilai_rujukan, $no_rkm_medis, $conn) {
    // Default color is black (normal)
    $warna = 'black';
    
    // If result or reference is empty, return default color
    if (empty($hasil) || empty($nilai_rujukan) || trim($hasil) === '') {
        return $warna;
    }
    
    // Clean and normalize values
    $hasil = trim($hasil);
    $nilai_rujukan_original = trim($nilai_rujukan);
    $nilai_rujukan = $nilai_rujukan_original;
    
    // Normalize to uppercase for comparison
    $hasil_upper = strtoupper($hasil);
    $rujukan_upper = strtoupper($nilai_rujukan);
    
    // ========== 1. PENANGANAN HASIL TEKS (KATA) DENGAN DETEKSI MAKNA ==========
    // Deteksi apakah hasil mengandung makna "POSITIF" (termasuk typo: positif1, positip, positive, dll)
    $is_positive = preg_match('/positif|positip|positive/i', $hasil_upper);
    // Deteksi apakah hasil mengandung makna "NEGATIF"
    $is_negative = preg_match('/negatif|negative/i', $hasil_upper);
    // Deteksi apakah hasil mengandung makna "NORMAL"
    $is_normal = preg_match('/normal/i', $hasil_upper);
    // Deteksi apakah hasil mengandung makna "ABNORMAL" atau "TIDAK NORMAL"
    $is_abnormal = preg_match('/abnormal|tidak normal/i', $hasil_upper);
    // Deteksi hasil untuk urinalisis (warna, kejernihan)
    $is_merah_keruh = preg_match('/merah|keruh|kecoklatan/i', $hasil_upper);
    // Deteksi hasil "REAKTIF" / "NON REAKTIF"
    $is_reaktif = preg_match('/reaktif/i', $hasil_upper);
    $is_non_reaktif = preg_match('/non reaktif|nonreaktif/i', $hasil_upper);
    
    // Deteksi makna pada rujukan
    $rujukan_is_negative = preg_match('/negatif|negative/i', $rujukan_upper);
    $rujukan_is_positive = preg_match('/positif|positip|positive/i', $rujukan_upper);
    $rujukan_is_normal = preg_match('/normal/i', $rujukan_upper);
    $rujukan_is_non_reaktif = preg_match('/non reaktif|nonreaktif/i', $rujukan_upper);
    $rujukan_is_reaktif = preg_match('/reaktif/i', $rujukan_upper);
    $rujukan_is_jernih = preg_match('/jernih/i', $rujukan_upper);
    $rujukan_is_keruh = preg_match('/keruh/i', $rujukan_upper);
    
    // ========== KASUS 1: RUJUKAN NEGATIF ==========
    if ($rujukan_is_negative) {
        // Jika hasil mengandung makna POSITIF (positif1, positip, positive, dll) → MERAH
        if ($is_positive) {
            $warna = 'red';
        }
        // Jika hasil mengandung makna NEGATIF → HITAM (normal)
        elseif ($is_negative) {
            $warna = 'black';
        }
        // Selain itu (typo lain yang tidak jelas) → MERAH (anggap tidak sesuai)
        elseif (!empty($hasil)) {
            $warna = 'red';
        }
        return $warna;
    }
    
    // ========== KASUS 2: RUJUKAN POSITIF ==========
    if ($rujukan_is_positive) {
        // Jika hasil mengandung makna NEGATIF → MERAH
        if ($is_negative) {
            $warna = 'red';
        }
        // Jika hasil mengandung makna POSITIF → HITAM
        elseif ($is_positive) {
            $warna = 'black';
        }
        // Selain itu → MERAH
        elseif (!empty($hasil)) {
            $warna = 'red';
        }
        return $warna;
    }
    
    // ========== KASUS 3: RUJUKAN NORMAL ==========
    if ($rujukan_is_normal) {
        // Jika hasil mengandung makna ABNORMAL atau MERAH/KERUH → MERAH
        if ($is_abnormal || $is_merah_keruh) {
            $warna = 'red';
        } 
        // Jika hasil NORMAL → HITAM
        elseif ($is_normal) {
            $warna = 'black';
        }
        // Selain itu → MERAH
        else {
            $warna = 'red';
        }
        return $warna;
    }
    
    // ========== KASUS 4: RUJUKAN NON REAKTIF ==========
    if ($rujukan_is_non_reaktif) {
        // Jika hasil REAKTIF → MERAH
        if ($is_reaktif) {
            $warna = 'red';
        }
        // Jika hasil NON REAKTIF → HITAM
        elseif ($is_non_reaktif) {
            $warna = 'black';
        }
        // Selain itu → MERAH
        else {
            $warna = 'red';
        }
        return $warna;
    }
    
    // ========== KASUS 5: RUJUKAN REAKTIF ==========
    if ($rujukan_is_reaktif) {
        // Jika hasil NON REAKTIF → MERAH
        if ($is_non_reaktif) {
            $warna = 'red';
        }
        // Jika hasil REAKTIF → HITAM
        elseif ($is_reaktif) {
            $warna = 'black';
        }
        // Selain itu → MERAH
        else {
            $warna = 'red';
        }
        return $warna;
    }
    
    // ========== KASUS 6: RUJUKAN JERNIH (Urinalisis) ==========
    if ($rujukan_is_jernih) {
        // Jika hasil KERUH atau MERAH atau KECOKLATAN → MERAH
        if ($is_merah_keruh) {
            $warna = 'red';
        } else {
            $warna = 'black';
        }
        return $warna;
    }
    
    // ========== KASUS 7: RUJUKAN KERUH (Urinalisis) ==========
    if ($rujukan_is_keruh) {
        // Jika hasil JERNIH → MERAH (tidak sesuai)
        if (preg_match('/jernih/i', $hasil_upper)) {
            $warna = 'red';
        } else {
            $warna = 'black';
        }
        return $warna;
    }
    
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
    $nilai_rujukan = str_replace(['–', '—', '−', '~', ' '], ['-', '-', '-', '-', ''], $nilai_rujukan);
    
    // Try to extract numeric value from result (for text results like "Negatif", "Normal")
    $nilai_hasil_float = null;
    $is_numeric_result = false;
    
    // Check if result is numeric (including decimal with comma or dot)
    if (preg_match('/^[\d.,]+$/', $hasil)) {
        $nilai_hasil_float = (float) str_replace(',', '.', $hasil);
        $is_numeric_result = true;
    }
    
    // If not numeric but has numeric pattern (e.g., "12.5", "0,8")
    if (!$is_numeric_result && preg_match('/(\d+[.,]?\d*)/', $hasil, $num_match)) {
        $nilai_hasil_float = (float) str_replace(',', '.', $num_match[1]);
        $is_numeric_result = true;
    }
    
    // If result is not numeric at all, just compare as strings
    if (!$is_numeric_result) {
        if ($hasil_upper !== $rujukan_upper) {
            $warna = 'red';
        }
        return $warna;
    }
    
    // Process numeric reference ranges
    // Pattern 1: Range min-max (e.g., "12-17.5", "12-17,5", "12 - 17.5")
    if (preg_match('/^([\d.,]+)-([\d.,]+)$/', $nilai_rujukan, $matches)) {
        $min = (float) str_replace(',', '.', $matches[1]);
        $max = (float) str_replace(',', '.', $matches[2]);
        
        if ($nilai_hasil_float < $min) {
            $warna = 'blue'; // Below normal - TETAP BIRU
        } elseif ($nilai_hasil_float > $max) {
            $warna = 'red'; // Above normal
        }
        // Else remains black (normal)
    }
    // Pattern 2: Less than or equal (≤ or <=) - BATAS MAKSIMUM
    elseif (preg_match('/^(≤|<=)\s*([\d.,]+)$/i', $nilai_rujukan, $matches)) {
        $max = (float) str_replace(',', '.', $matches[2]);
        
        if ($nilai_hasil_float > $max) {
            $warna = 'red'; // Above maximum limit
        }
        // Values <= max are normal (black)
    }
    // Pattern 3: Less than (<) - BATAS MAKSIMUM (nilai harus KURANG DARI batas)
    elseif (preg_match('/^<\s*([\d.,]+)$/i', $nilai_rujukan, $matches)) {
        $max = (float) str_replace(',', '.', $matches[1]);
        
        // NORMAL jika hasil < batas
        // ABNORMAL (MERAH) jika hasil >= batas
        if ($nilai_hasil_float >= $max) {
            $warna = 'red'; // Equal or above - abnormal
        }
        // else remains black (normal - because value < max)
    }
    // Pattern 4: Greater than or equal (≥ or >=) - BATAS MINIMUM
    elseif (preg_match('/^(≥|>=)\s*([\d.,]+)$/i', $nilai_rujukan, $matches)) {
        $min = (float) str_replace(',', '.', $matches[2]);
        
        if ($nilai_hasil_float < $min) {
            $warna = 'blue'; // Below minimum limit - TETAP BIRU
        }
        // Values >= min are normal (black)
    }
    // Pattern 5: Greater than (>) - BATAS MINIMUM (nilai harus LEBIH DARI batas)
    elseif (preg_match('/^>\s*([\d.,]+)$/i', $nilai_rujukan, $matches)) {
        $min = (float) str_replace(',', '.', $matches[1]);
        
        // NORMAL jika hasil > batas
        // ABNORMAL (BIRU) jika hasil <= batas (terlalu rendah) - TETAP BIRU
        if ($nilai_hasil_float <= $min) {
            $warna = 'blue'; // Equal or below - too low
        }
        // else remains black (normal - because value > min)
    }
    // Pattern 6: Single value without operator (exact value expected)
    elseif (preg_match('/^([\d.,]+)$/', $nilai_rujukan, $matches)) {
        $expected = (float) str_replace(',', '.', $matches[1]);
        
        if ($nilai_hasil_float != $expected) {
            // Different from expected - check if tolerance is needed
            $diff = abs($nilai_hasil_float - $expected);
            $tolerance = $expected * 0.05; // 5% tolerance
            
            if ($diff > $tolerance) {
                if ($nilai_hasil_float > $expected) {
                    $warna = 'red'; // Too high
                } else {
                    $warna = 'blue'; // Too low - TETAP BIRU
                }
            }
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

// Function to print header and patient info
function printHeaderAndPatientInfo($registrasi, $perusahaan, $nip_departemen, $jenis_pekerjaan, $umur, $jenis_kelamin, $hasil_lab) {
    ?>
    <div class="header">
        <?php 
        // Include header file dengan error handling
        $header_file = __DIR__ . '/../includes/header_cetak.php';
        if (file_exists($header_file)) {
            include $header_file;
        } else {
            echo '<div style="text-align: center; padding: 10px; border-bottom: 1px solid #e1e8ed;">';
            echo '<h2>BHINA MIGAS MEDICAL CENTER</h2>';
            echo '<p>Laboratorium Klinik</p>';
            echo '</div>';
        }
        ?>
    </div>

    <div class="header-title">
        <h1>HASIL PEMERIKSAAN LABORATORIUM</h1>
        <h2>Medical Check Up</h2>
    </div>

    <div class="patient-info-grid">
        <div class="patient-info-item">
            <div class="info-label">Nama</div>
            <div class="info-value"><?= htmlspecialchars($registrasi['nm_pasien'] ?? 'N/A') ?></div>
        </div>
        <div class="patient-info-item">
            <div class="info-label">No. RM</div>
            <div class="info-value"><?= htmlspecialchars($registrasi['no_rkm_medis'] ?? 'N/A') ?></div>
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
    <?php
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
        ORDER BY hj.id, hd.id ASC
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

    // Generate QR codes
    $qrDataPetugas = "LABORATORIUM|PETUGAS:$nama_petugas|TGL:" . date('Ymd');
    $qrDataDokter = "LABORATORIUM|DOKTER:dr. Delta Yuliandra|TGL:" . date('Ymd');
    $qrCodePetugas = generateQRCode($qrDataPetugas);
    $qrCodeDokter = generateQRCode($qrDataDokter);

} catch (Exception $e) {
    exit('<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hasil Lab - <?= htmlspecialchars($nama_pasien) ?> (<?= htmlspecialchars($no_rekam_medis) ?>) - Bhina Migas Medical Center</title>
    <style>
        /* RESET STYLE UNTUK CETAK */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', 'Helvetica Neue', Arial, sans-serif;
            font-size: 11pt;
            width: 100%;
            margin: 0;
            padding: 0;
            line-height: 1.5;
            color: #333;
            background: #fff;
        }
        
        /* SETTING HALAMAN CETAK */
        @page {
            size: A4;
            margin: 1cm;
        }
        
        @media print {
            body {
                width: 100%;
                margin: 0;
                padding: 0;
                font-size: 11pt;
            }
            
            .container {
                width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
            }
            
            .no-print {
                display: none;
            }
            
            .page-break {
                page-break-after: always;
                break-after: page;
            }
            
            .avoid-break {
                page-break-inside: avoid;
            }
            
            table {
                page-break-inside: auto;
            }
            
            tr {
                page-break-inside: avoid;
                page-break-after: auto;
            }
            
            thead {
                display: table-header-group;
            }
        }
        
        /* KONTAINER UTAMA */
        .container {
            width: 100%;
            max-width: 800px;
            margin: 0 auto;
            padding: 0;
            background-color: #fff;
        }
        
        /* HEADER */
        .header {
            width: 100%;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 1px solid #e1e8ed;
        }
        
        .header-title {
            text-align: center;
            margin-bottom: 15px;
            padding: 12px 0;
            border-bottom: 1px solid #e1e8ed;
        }
        
        .header-title h1 {
            font-size: 16pt;
            margin-bottom: 4px;
            font-weight: 600;
            color: #2c3e50;
            letter-spacing: 0.5px;
        }
        
        .header-title h2 {
            font-size: 12pt;
            font-weight: 400;
            color: #7f8c8d;
            letter-spacing: 0.3px;
        }
        
        /* GRID INFORMASI PASIEN */
        .patient-info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 6px;
            margin-bottom: 15px;
            font-size: 11pt;
        }
        
        .patient-info-item {
            display: flex;
            border-bottom: 1px solid #f0f0f0;
            padding-bottom: 4px;
        }
        
        .info-label {
            font-weight: 600;
            width: 40%;
            color: #708090;
            font-size: 9pt;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .info-value {
            width: 60%;
            font-weight: 500;
        }
        
        /* BAGIAN JUDUL */
        .section-title {
            background-color: #708090;
            color: white;
            font-weight: 500;
            padding: 8px 12px;
            margin: 15px 0 8px 0;
            border: none;
            font-size: 12pt;
            text-align: left;
            border-radius: 4px;
            letter-spacing: 0.3px;
        }
        
        .sub-type-title {
            background-color: #f5f7fa;
            font-weight: 500;
            padding: 6px 10px;
            margin: 10px 0 5px 0;
            border: none;
            font-size: 11pt;
            text-align: left;
            color: #708090;
            border-radius: 3px;
            border-left: 3px solid #708090;
        }
        
        /* TABEL UTAMA */
        .content-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
            font-size: 11pt;
            table-layout: fixed;
        }
        
        .content-table th, .content-table td {
            border: 1px solid #e1e8ed;
            padding: 8px 6px;
            vertical-align: middle;
            text-align: left;
            word-wrap: break-word;
        }
        
        .content-table th {
            background-color: #708090;
            color: white;
            font-weight: 500;
            text-align: center;
            padding: 8px 6px;
            font-size: 10pt;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .content-table tr:nth-child(even) {
            background-color: #f8f9fa;
        }
        
        /* KOLOM TABEL */
        .col-parameter {
            width: 40%;
            padding: 8px 10px !important;
            font-weight: 600;
            color: #2c3e50;
        }
        
        .col-hasil {
            width: 20%;
            text-align: center;
            font-weight: 700 !important;
        }
        
        .col-rujukan {
            width: 25%;
            text-align: left;
            font-weight: 500;
        }
        
        .col-satuan {
            width: 15%;
            text-align: center;
            font-weight: 500;
        }
        
        /* STYLE WARNA TEKS */
        .text-red {
            color: #e74c3c !important;
            font-weight: 700 !important;
        }
        
        .text-blue {
            color: #3498db !important;
            font-weight: 700 !important;
        }
        
        .text-black {
            color: #2c3e50 !important;
            font-weight: 700 !important;
        }
        
        /* KETERANGAN BOX */
        .keterangan-box {
            background-color: #f8f9fa;
            border: 1px solid #e1e8ed;
            border-left: 3px solid #708090;
            border-radius: 3px;
            padding: 10px 12px;
            margin: 12px 0;
            font-size: 11pt;
            line-height: 1.4;
        }
        
        .keterangan-box strong {
            color: #2c3e50;
            display: block;
            margin-bottom: 6px;
            font-size: 11pt;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        /* TANDA TANGAN DAN QR CODE */
        .ttd-section {
            margin-top: 20px;
            padding-top: 15px;
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            width: 100%;
            border-top: 1px solid #e1e8ed;
        }
        
        .ttd-container {
            text-align: center;
            padding: 10px;
            flex: 1;
            max-width: 45%;
        }
        
        .ttd-name {
            font-weight: 600;
            margin-top: 8px;
            font-size: 11pt;
            color: #2c3e50;
        }
        
        .ttd-line {
            width: 120px;
            border-top: 1px solid #708090;
            margin: 6px auto;
        }
        
        .ttd-sip {
            font-size: 9pt;
            color: #7f8c8d;
            margin-top: 3px;
            font-weight: 500;
        }
        
        .qr-code-container {
            width: 70px;
            height: 70px;
            margin: 0 auto 8px auto;
            border: 1px solid #e1e8ed;
            border-radius: 3px;
            padding: 3px;
            background: white;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .qr-code-container img {
            width: 100%;
            height: auto;
            display: block;
        }
        
        .ttd-label {
            font-size: 10pt;
            color: #708090;
            margin-bottom: 8px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        /* PESAN KOSONG */
        .empty-message {
            text-align: center;
            padding: 20px;
            background: #f8f9fa;
            border: 1px solid #e1e8ed;
            border-radius: 3px;
            margin: 15px 0;
            color: #7f8c8d;
            font-size: 11pt;
        }
        
        .empty-message h3 {
            margin-bottom: 6px;
            color: #708090;
            font-weight: 500;
        }
        
        /* TOMBOL CETAK */
        .no-print {
            text-align: center;
            margin: 15px 0;
            padding: 12px;
            background-color: #f8f9fa;
            border-radius: 3px;
        }
        
        .print-button {
            padding: 8px 16px;
            background-color: #708090;
            color: white;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            font-size: 11pt;
            font-weight: 500;
            margin: 0 6px;
        }
        
        .print-button:hover {
            background-color: #607080;
        }
        
        .print-button.close {
            background-color: #a0b0c0;
        }
        
        .print-button.close:hover {
            background-color: #90a0b0;
        }
        
        /* PERBAIKAN KHUSUS UNTUK CETAK */
        @media print {
            body, table, td, th {
                font-size: 11pt !important;
            }
            
            .container {
                width: 100% !important;
                max-width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
            }
            
            .content-table {
                width: 100% !important;
                max-width: 100% !important;
            }
            
            .patient-info-grid {
                width: 100% !important;
                max-width: 100% !important;
            }
            
            /* Pastikan garis tabel lengkap */
            .content-table, .content-table th, .content-table td {
                border: 1px solid #e1e8ed !important;
            }
            
            .ttd-section {
                display: flex !important;
                justify-content: space-between !important;
            }
            
            /* Pastikan warna background tercetak */
            .section-title, .sub-type-title, .header-title {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            
            /* Pastikan warna teks tercetak */
            .text-red, .text-blue, .text-black {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <?php
        // Print header untuk halaman pertama
        printHeaderAndPatientInfo($registrasi, $perusahaan, $nip_departemen, $jenis_pekerjaan, $umur, $jenis_kelamin, $hasil_lab);
        
        if (empty($details)) {
            echo '<div class="empty-message">';
            echo '<h3>Belum Ada Data Hasil Pemeriksaan</h3>';
            echo '<p>Data hasil laboratorium untuk pasien ini belum tersedia.</p>';
            echo '</div>';
        } else {
            // ====== URUTKAN BERDASARKAN SESSION ======
            $grouped_details = urutkanBerdasarkanSession($details, $_SESSION['urutan_lab']);
            
            // Tampilkan data
            foreach ($grouped_details as $jenis_pemeriksaan => $details_group): 
            ?>
                <div class="section-title">
                    <?= htmlspecialchars($jenis_pemeriksaan) ?>
                </div>
                
                <?php
                // Kelompokkan berdasarkan sub-jenis dalam jenis pemeriksaan ini
                $sub_jenis_groups = [];
                foreach ($details_group as $detail) {
                    $sub_jenis = $detail['sub_jenis'] ?? '';
                    // Extract sub-jenis dari parameter jika belum ada
                    if (empty($sub_jenis)) {
                        $sub_jenis = extractSubJenis($detail['parameter']);
                    }
                    // Bersihkan parameter name
                    $detail['parameter_clean'] = cleanParameterName($detail['parameter']);
                    $detail['sub_jenis'] = $sub_jenis;
                    
                    if (!isset($sub_jenis_groups[$sub_jenis])) {
                        $sub_jenis_groups[$sub_jenis] = [];
                    }
                    $sub_jenis_groups[$sub_jenis][] = $detail;
                }
                
                $first_sub_jenis = true;
                // Tampilkan setiap sub-jenis
                foreach ($sub_jenis_groups as $sub_jenis => $sub_details):
                    // Tampilkan judul sub-jenis hanya jika ada
                    if (!empty($sub_jenis)): 
                ?>
                    <div class="sub-type-title">
                        <?= htmlspecialchars($sub_jenis) ?>
                    </div>
                <?php endif; ?>
                
                <table class="content-table">
                    <?php if ($first_sub_jenis): ?>
                    <thead>
                        <tr>
                            <th class="col-parameter">PARAMETER</th>
                            <th class="col-hasil">HASIL</th>
                            <th class="col-rujukan">NILAI RUJUKAN</th>
                            <th class="col-satuan">SATUAN</th>
                        </tr>
                    </thead>
                    <?php 
                    $first_sub_jenis = false;
                    endif; 
                    ?>
                    <tbody>
                        <?php 
                        foreach ($sub_details as $detail):
                            // Gunakan fungsi warnaHasil yang sudah diperbaiki
                            $warna = warnaHasil($detail['nilai'], $detail['nilai_rujukan'], $no_rekam_medis, $koneksi);
                            $warna_class = 'text-' . $warna;
                        ?>
                        <tr>
                            <td class="col-parameter">
                                <?= htmlspecialchars($detail['parameter_clean'] ?? $detail['parameter']) ?>
                            </td>
                            <td class="col-hasil <?= $warna_class ?>">
                                <?= htmlspecialchars($detail['nilai']) ?>
                            </td>
                            <td class="col-rujukan">
                                <?= htmlspecialchars($detail['nilai_rujukan']) ?>
                            </td>
                            <td class="col-satuan">
                                <?= htmlspecialchars($detail['satuan']) ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endforeach; ?>
            <?php endforeach; 
            } ?>

        <?php if (!empty($catatan_lines)): ?>
        <div class="keterangan-box">
            <strong>CATATAN:</strong>
            <?php foreach ($catatan_lines as $line): ?>
                <?php 
                // Split line into label and value if it contains a colon
                $parts = explode(':', $line, 2);
                $label = trim($parts[0]);
                $value = isset($parts[1]) ? trim($parts[1]) : '';
                ?>
                <div style="margin-bottom: 3px;">
                    <?php if (!empty($label)): ?>
                        <strong><?= htmlspecialchars($label) ?>:</strong>
                    <?php endif; ?>
                    <?= htmlspecialchars($value) ?>
                </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <!-- Tanda Tangan Petugas dan Dokter -->
        <div class="ttd-section">
            <!-- Petugas Laboratorium - Sisi Kiri -->
            <div class="ttd-container">
                <div class="ttd-label">Petugas Laboratorium</div>
                <div class="qr-code-container">
                    <img src="<?= $qrCodePetugas ?>" alt="QR Code Petugas">
                </div>
                <div class="ttd-name"><?= htmlspecialchars($nama_petugas) ?></div>
                <div class="ttd-line"></div>
                <div class="ttd-sip"><?= htmlspecialchars($jabatan_petugas) ?></div>
            </div>

            <!-- Dokter Penanggung Jawab - Sisi Kanan -->
            <div class="ttd-container">
                <div class="ttd-label">Dokter Penanggung Jawab</div>
                <div class="qr-code-container">
                    <img src="<?= $qrCodeDokter ?>" alt="QR Code Dokter">
                </div>
                <div class="ttd-name">dr. Delta Yuliandra, Sp.PK</div>
                <div class="ttd-line"></div>
                <div class="ttd-sip">SIP: 3316.58312/DS/02/449.1/035/VI/2024</div>
            </div>
        </div>
    </div>

    <div class="no-print">
        <button onclick="window.print()" class="print-button">
            Cetak Laporan
        </button>
        <button onclick="window.close()" class="print-button close">
            Tutup
        </button>
    </div>

    <script>
    window.onload = function() {
        // Auto print setelah halaman loaded
        setTimeout(function() {
            window.print();
        }, 1000);
    };
    
    window.onafterprint = function() {
        // Auto close setelah print (opsional)
        setTimeout(function() {
            window.close();
        }, 1000);
    };
    </script>
</body>
</html>
