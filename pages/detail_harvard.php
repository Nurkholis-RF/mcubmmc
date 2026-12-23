<?php
// Include koneksi database
include '../conf/koneksi.php';

// Ambil ID dari parameter URL
 $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id <= 0) {
    echo '<div class="alert alert-danger">ID tidak valid</div>';
    exit;
}

// Query untuk mendapatkan data Harvard Step Test
 $query = "SELECT h.*, p.nm_pasien, p.no_ktp, p.jk, p.tgl_lahir, 
                 TIMESTAMPDIFF(YEAR, p.tgl_lahir, CURDATE()) AS usia_hitung,
                 r.tanggal as tanggal_registrasi, 
                 IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
          FROM harvard_step_test h 
          JOIN pasien p ON h.no_rkm_medis = p.no_rkm_medis
          JOIN registrasi_mcu r ON h.no_rkm_medis = r.no_rkm_medis
          LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
          WHERE h.id = ?";

 $stmt = $koneksi->prepare($query);
if (!$stmt) {
    echo '<div class="alert alert-danger">Error preparing query: ' . $koneksi->error . '</div>';
    exit;
}

 $stmt->bind_param('i', $id);
 $stmt->execute();
 $result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo '<div class="alert alert-danger">Data tidak ditemukan</div>';
    exit;
}

 $data = $result->fetch_assoc();

// PERBAIKAN: Berikan nilai default untuk usia_hitung jika tidak ada
 $usia_hitung = isset($data['umur_hitung']) ? $data['umur_hitung'] : $data['umur'];

// Format data untuk ditampilkan
 $nama = htmlspecialchars($data['nm_pasien']);
 $nik = htmlspecialchars($data['no_ktp']);
 $usia = htmlspecialchars($usia_hitung);
 $jenis_kelamin = ($data['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';
 $ukuran_bangku = htmlspecialchars($data['ukuran_bangku']);
// PERBAIKAN: Menggunakan nadi_sebelum sebagai pengganti heart_rate_awal
 $heart_rate_awal = htmlspecialchars($data['nadi_sebelum']);
 $tanggal_periksa = date('d-m-Y', strtotime($data['tanggal_pemeriksaan']));
 $petugas = htmlspecialchars($data['petugas']);

// Pisahkan TD sebelum dan sesudah dengan pengecekan
 $td_sistolik_sebelum = $td_diastolik_sebelum = '0';
 $td_sistolik_sesudah = $td_diastolik_sesudah = '0';

if (!empty($data['td_sebelum']) && strpos($data['td_sebelum'], '/') !== false) {
    list($td_sistolik_sebelum, $td_diastolik_sebelum) = explode('/', $data['td_sebelum']);
}

if (!empty($data['td_sesudah']) && strpos($data['td_sesudah'], '/') !== false) {
    list($td_sistolik_sesudah, $td_diastolik_sesudah) = explode('/', $data['td_sesudah']);
}

 $nadi_sebelum = htmlspecialchars($data['nadi_sebelum']);
 $nadi_sesudah = !empty($data['nadi_sesudah']) ? (int)$data['nadi_sesudah'] : 0;

// Format waktu tempuh
 $waktu_menit = floor($data['waktu_tempuh_detik'] / 60);
 $waktu_detik = $data['waktu_tempuh_detik'] % 60;

 $harvard_index = number_format($data['harvard_index'], 2);
 $kategori_hasil = htmlspecialchars($data['kategori_hasil']);

// PERBAIKAN: Data kriteria nadi sesudah untuk laki-laki berdasarkan usia (sesuai dengan cetak_harvard)
 $usia_laki = [
    '18-25' => ['≤ 78', '79-88', '89-114', '115-126', '≥ 127'],
    '26-35' => ['≤ 79', '80-88', '89-116', '117-126', '≥ 127'],
    '36-45' => ['≤ 81', '82-94', '95-118', '119-126', '≥ 127'],
    '46-55' => ['≤ 84', '85-96', '97-121', '122-130', '≥ 131'],
    '56-65' => ['≤ 86', '87-96', '97-121', '122-128', '≥ 129'],
    '>65'   => ['≤ 89', '90-96', '97-126', '127-128', '≥ 129']
];

// PERBAIKAN: Data kriteria nadi sesudah untuk perempuan berdasarkan usia (sesuai dengan cetak_harvard)
 $usia_perempuan = [
    '18-25' => ['≤ 83', '84-97', '98-124', '125-137', '≥ 138'],
    '26-35' => ['≤ 86', '87-101', '102-127', '128-135', '≥ 136'],
    '36-45' => ['≤ 87', '88-104', '105-127', '128-135', '≥ 136'],
    '46-55' => ['≤ 93', '94-106', '107-126', '127-138', '≥ 139'],
    '56-65' => ['≤ 96', '97-103', '104-127', '128-138', '≥ 139'],
    '>65'   => ['≤ 99', '100-103', '104-132', '133-138', '≥ 139']
];

// Daftar kategori untuk laki-laki dan perempuan
 $kategori_laki = ['Sangat Baik', 'Baik', 'Cukup', 'Kurang', 'Sangat Kurang'];
 $kategori_perempuan = ['Sangat Baik', 'Baik', 'Cukup', 'Kurang', 'Sangat Kurang'];

// Tentukan kelompok usia
 $kelompok_usia = '18-25';
if ($usia >= 26 && $usia <= 35) $kelompok_usia = '26-35';
else if ($usia >= 36 && $usia <= 45) $kelompok_usia = '36-45';
else if ($usia >= 46 && $usia <= 55) $kelompok_usia = '46-55';
else if ($usia >= 56 && $usia <= 65) $kelompok_usia = '56-65';
else if ($usia > 65) $kelompok_usia = '>65';
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Hasil Pemeriksaan Harvard Step Test</title>
<style>
    /* PERBAIKAN: Reset CSS untuk mencegah pengaruh pada halaman induk */
    html, body {
        margin: 0 !important;
        padding: 0 !important;
        box-sizing: border-box !important;
        width: 100% !important;
        height: auto !important;
        overflow: hidden !important;
        font-family: Arial, sans-serif;
        font-size: 13px;
    }
    
    /* PERBAIKAN: Mengatur container dengan isolasi penuh */
    .container {
        width: 100% !important;
        max-width: 800px !important;
        margin: 0 auto !important;
        padding: 10px !important;
        box-sizing: border-box !important;
        overflow: hidden !important;
        position: relative !important;
    }
    
    /* PERBAIKAN: Mengatur tabel dengan lebar tetap */
    table {
        width: 100% !important;
        border-collapse: collapse !important;
        font-size: 13px !important;
        box-sizing: border-box !important;
        table-layout: fixed !important;
    }
    
    /* PERBAIKAN: Mengatur semua elemen border */
    table, th, td {
        border: 1px solid #000 !important;
        box-sizing: border-box !important;
    }
    
    /* PERBAIKAN: Mengatur padding dan alignment */
    th, td {
        padding: 6px !important;
        text-align: center !important;
        word-wrap: break-word !important;
        overflow-wrap: break-word !important;
    }
    
    /* PERBAIKAN: Mengatur header */
    .header {
        text-align: center !important;
        margin-bottom: 20px !important;
    }
    
    /* PERBAIKAN: Mengatur section */
    .section {
        margin-bottom: 15px !important;
    }
    
    /* PERBAIKAN: Mengatur circle */
    .circle {
        width: 22px !important;
        height: 22px !important;
        border: 2px solid #000 !important;
        border-radius: 50% !important;
        display: inline-block !important;
    }

    /* PERBAIKAN: Warna tabel kriteria */
    .tabel-kriteria thead th {
        background: #e74c3c !important;
        color: #fff !important;
    }
    .tabel-kriteria th[colspan] {
        background: #c0392b !important;
        color: #fff !important;
    }
    .tabel-kriteria tr:nth-child(odd) td {
        background: #f9f9f9 !important;
    }
    .tabel-kriteria tr:nth-child(even) td {
        background: #ffffff !important;
    }
    .group-title {
        background: #f2f2f2 !important;
        font-weight: bold !important;
        text-align: left !important;
    }
    
    /* PERBAIKAN: Mengganti highlight biasa dengan circle-highlight */
    .highlight {
        background-color: #ffffcc !important;
        font-weight: bold !important;
    }
    
    /* PERBAIKAN: Style untuk tanda khusus berdasarkan nadi sesudah - LINGKARAN MERAH OVAL */
    .tabel-kriteria td.circle-highlight {
        position: relative;
        font-weight: bold;
    }

    /* Style untuk tanda lingkaran merah yang memanjang */
    .tabel-kriteria td.circle-highlight::after {
        content: "";
        position: absolute;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%);
        width: 55px; /* Diperlebar */
        height: 35px; /* Tetap */
        border: 2px solid #dc3545;
        border-radius: 50% / 40%; /* Dibuat oval (memanjang) */
        background-color: transparent;
        z-index: 1;
    }
    
    /* PERBAIKAN: Aturan baru untuk membuat kolom nilai rata tengah */
    .tabel-kriteria td.nilai {
        text-align: center !important;
    }
    
    .hasil-test {
        background-color: #e8f4fc !important;
        font-weight: bold !important;
    }
    
    /* PERBAIKAN: Menghilangkan tanda tangan petugas dan tanggal */
    .ttd {
        display: none !important;
    }
    
    /* PERBAIKAN: Mengatur responsivitas */
    @media (max-width: 768px) {
        .container {
            padding: 5px !important;
        }
        
        table {
            font-size: 12px !important;
        }
        
        th, td {
            padding: 4px !important;
        }
    }
</style>
</head>
<body>
<div class="container">

    <div class="header">
        <h3>HASIL PEMERIKSAAN HARVARD STEP TEST</h3>
    </div>

    <div class="section">
        <table>
            <tr><td>Nama / NIK</td><td><?php echo $nama; ?> / <?php echo $nik; ?></td></tr>
            <tr><td>Umur</td><td><?php echo $usia; ?> Tahun</td></tr>
            <tr><td>Jenis Kelamin</td><td><?php echo $jenis_kelamin; ?></td></tr>
            <tr><td>Ukuran Bangku</td><td><?php echo $ukuran_bangku; ?> cm</td></tr>
            <tr><td>Heart Rate Awal</td><td><?php echo $heart_rate_awal; ?> /menit</td></tr>
            <tr><td>Sebelum Beraktifitas</td><td>TD = <?php echo $td_sistolik_sebelum; ?> / <?php echo $td_diastolik_sebelum; ?> mmHg , Nadi = <?php echo $nadi_sebelum; ?> x/menit</td></tr>
            <tr><td>Sesudah Beraktifitas</td><td>TD = <?php echo $td_sistolik_sesudah; ?> / <?php echo $td_diastolik_sesudah; ?> mmHg , Nadi = <?php echo $nadi_sesudah; ?> x/menit</td></tr>
            <tr><td>Waktu Tempuh</td><td><?php echo $waktu_menit; ?> menit <?php echo $waktu_detik; ?> detik</td></tr>
        </table>
    </div>

    <h4>HASIL TEST (Denyut Nadi)</h4>
    
    <div class="hasil-test">
        <table>
            <tr>
                <td width="30%">Harvard Index</td>
                <td width="70%"><?php echo $harvard_index; ?></td>
            </tr>
            <tr>
                <td>Kategori Kebugaran</td>
                <td><?php echo $kategori_hasil; ?></td>
            </tr>
        </table>
    </div>

    <table class="tabel-kriteria">
        <tr>
            <th rowspan="2">KRITERIA</th>
            <th colspan="6">USIA (Tahun)</th>
        </tr>
        <tr>
            <th>18-25</th>
            <th>26-35</th>
            <th>36-45</th>
            <th>46-55</th>
            <th>56-65</th>
            <th>> 65</th>
        </tr>

        <!-- LAKI-LAKI -->
        <tr><td colspan="7" class="group-title">LAKI-LAKI</td></tr>
        <?php 
        // LOGIKA UTAMA: Tentukan sel mana yang harus di-highlight berdasarkan nadi sesudah
        foreach ($kategori_laki as $index => $kategori) {
            echo '<tr>';
            echo '<td>' . $kategori . '</td>';
            
            foreach (['18-25', '26-35', '36-45', '46-55', '56-65', '>65'] as $usia_key) {
                $is_highlight = false;
                
                // Jika jenis kelamin laki-laki dan kelompok usia sesuai
                if ($jenis_kelamin == 'Laki-laki' && $kelompok_usia == $usia_key) {
                    // Ambil range nilai dari string (contoh: "79-88")
                    $range_nilai = $usia_laki[$usia_key][$index];
                    
                    // Parse range nilai
                    if (strpos($range_nilai, '≤') !== false) {
                        // Format: ≤ 78
                        $max_val = intval(trim(str_replace('≤', '', $range_nilai)));
                        $is_highlight = ($nadi_sesudah <= $max_val);
                    } else if (strpos($range_nilai, '≥') !== false) {
                        // Format: ≥ 127
                        $min_val = intval(trim(str_replace('≥', '', $range_nilai)));
                        $is_highlight = ($nadi_sesudah >= $min_val);
                    } else if (strpos($range_nilai, '-') !== false) {
                        // Format: 79-88
                        list($min_val, $max_val) = explode('-', $range_nilai);
                        $is_highlight = ($nadi_sesudah >= intval($min_val) && $nadi_sesudah <= intval($max_val));
                    }
                }
                
                // Gunakan circle-highlight bukan highlight-cell
                $highlight_class = $is_highlight ? 'circle-highlight' : '';
                echo '<td class="nilai ' . $highlight_class . '">' . $usia_laki[$usia_key][$index] . '</td>';
            }
            
            echo '</tr>';
        }
        ?>

        <!-- PEREMPUAN -->
        <tr><td colspan="7" class="group-title">PEREMPUAN</td></tr>
        <?php 
        // LOGIKA UTAMA: Tentukan sel mana yang harus di-highlight berdasarkan nadi sesudah
        foreach ($kategori_perempuan as $index => $kategori) {
            echo '<tr>';
            echo '<td>' . $kategori . '</td>';
            
            foreach (['18-25', '26-35', '36-45', '46-55', '56-65', '>65'] as $usia_key) {
                $is_highlight = false;
                
                // Jika jenis kelamin perempuan dan kelompok usia sesuai
                if ($jenis_kelamin == 'Perempuan' && $kelompok_usia == $usia_key) {
                    // Ambil range nilai dari string (contoh: "84-97")
                    $range_nilai = $usia_perempuan[$usia_key][$index];
                    
                    // Parse range nilai
                    if (strpos($range_nilai, '≤') !== false) {
                        // Format: ≤ 83
                        $max_val = intval(trim(str_replace('≤', '', $range_nilai)));
                        $is_highlight = ($nadi_sesudah <= $max_val);
                    } else if (strpos($range_nilai, '≥') !== false) {
                        // Format: ≥ 138
                        $min_val = intval(trim(str_replace('≥', '', $range_nilai)));
                        $is_highlight = ($nadi_sesudah >= $min_val);
                    } else if (strpos($range_nilai, '-') !== false) {
                        // Format: 84-97
                        list($min_val, $max_val) = explode('-', $range_nilai);
                        $is_highlight = ($nadi_sesudah >= intval($min_val) && $nadi_sesudah <= intval($max_val));
                    }
                }
                
                // Gunakan circle-highlight bukan highlight-cell
                $highlight_class = $is_highlight ? 'circle-highlight' : '';
                echo '<td class="nilai ' . $highlight_class . '">' . $usia_perempuan[$usia_key][$index] . '</td>';
            }
            
            echo '</tr>';
        }
        ?>
    </table>

    <!-- KETERANGAN TANDA LINGKARAN -->
    <div style="font-size: 9pt; color: #666; font-style: italic; margin: 5px 0 10px 0; text-align: center; padding: 5px; background-color: #f8f9fa; border-radius: 4px;">
        * Tanda lingkaran merah diberikan pada nilai yang sesuai dengan denyut nadi setelah aktivitas.
    </div>

</div>
</body>
</html>
