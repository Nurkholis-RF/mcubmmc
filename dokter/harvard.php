<?php
// =============================================================================
// BAGIAN 1: LOGIKA PHP (PROSESING DATA)
// =============================================================================
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

// Validasi session
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'dokter') {
    header("Location: ../login.php");
    exit;
}

// Include koneksi
include '../conf/koneksi.php';

// --- Inisialisasi Variabel ---
$notif = '';
$username = $_SESSION['user'];
$dokter_nik = $_SESSION['nik'] ?? '';

// Verifikasi NIK dokter dari session
$valid_dokter_nik = null;
if (!empty($dokter_nik)) {
    try {
        $stmt = $koneksi->prepare("SELECT nik FROM dokter WHERE nik = ?");
        $stmt->bind_param("s", $dokter_nik);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result && $result->num_rows > 0) {
            $valid_dokter_nik = $dokter_nik;
        }
        $stmt->close();
    } catch (Exception $e) {
        error_log("Error mengambil data dokter: " . $e->getMessage());
    }
}

// Jika NIK tidak valid, gunakan username untuk mencari data dokter
if (empty($valid_dokter_nik)) {
    try {
        $stmt = $koneksi->prepare("SELECT d.nik FROM dokter d JOIN users u ON d.nik = u.nik WHERE u.username = ?");
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result && $result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $valid_dokter_nik = $row['nik'];
            $_SESSION['nik'] = $valid_dokter_nik;
        }
        $stmt->close();
    } catch (Exception $e) {
        error_log("Error mencari dokter berdasarkan username: " . $e->getMessage());
    }
}

// Jika masih tidak valid, redirect ke halaman login dengan pesan error
if (empty($valid_dokter_nik)) {
    $_SESSION['error_message'] = 'Data dokter tidak ditemukan. Silakan login kembali.';
    header("Location: ../login.php");
    exit;
}

// Ambil data dokter lengkap untuk ditampilkan
$dokter_data = null;
try {
    $stmt = $koneksi->prepare("SELECT * FROM dokter WHERE nik = ?");
    $stmt->bind_param("s", $valid_dokter_nik);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result && $result->num_rows > 0) {
        $dokter_data = $result->fetch_assoc();
    }
    $stmt->close();
} catch (Exception $e) {
    error_log("Error mengambil data dokter lengkap: " . $e->getMessage());
}

// Fungsi untuk normalisasi format tekanan darah
function normalizeTD($td_value) {
    if (empty($td_value)) {
        return '0/0';
    }
    
    // Hapus spasi ekstra
    $td_value = trim($td_value);
    
    // Debug: Log nilai asli
    error_log("TD Raw Value: " . $td_value);
    
    // Jika hanya angka, tambahkan "/0" sebagai diastolik default
    if (is_numeric($td_value)) {
        $result = $td_value . "/0";
        error_log("TD Numeric Result: " . $result);
        return $result;
    }
    
    // Jika sudah format lengkap (misal: 120/80), biarkan
    if (preg_match('/^(\d+)\/(\d+)$/', $td_value)) {
        error_log("TD Already Valid Format: " . $td_value);
        return $td_value;
    }
    
    // Coba ekstrak angka dari string yang mungkin mengandung format lain
    if (preg_match('/(\d+)\s*\/\s*(\d+)/', $td_value, $matches)) {
        $result = $matches[1] . '/' . $matches[2];
        error_log("TD Extracted Result: " . $result);
        return $result;
    }
    
    // Jika ada karakter selain angka dan /, coba bersihkan
    $cleaned = preg_replace('/[^\d\/]/', '', $td_value);
    if (preg_match('/^(\d+)\/(\d+)$/', $cleaned)) {
        error_log("TD Cleaned Result: " . $cleaned);
        return $cleaned;
    }
    
    // Format tidak valid
    error_log("TD Invalid Format: " . $td_value);
    return false;
}

// --- FUNGSI UNTUK PERHITUNGAN DUA METODE HARVARD STEP TEST ---

// Fungsi untuk menghitung Harvard Index dengan dua metode
function hitungHarvardIndexDuaMetode($metode, $waktu_tempuh_detik, $d1, $d2 = 0, $d3 = 0) {
    if ($metode == 'lambat') {
        // Rumus Cara Lambat (Harvard Step Test Klasik)
        if (($d1 + $d2 + $d3) == 0) return 0;
        $harvard_index = ($waktu_tempuh_detik * 100) / (2 * ($d1 + $d2 + $d3));
    } else {
        // Rumus Cara Cepat (Rumus Modifikasi)
        if ($d1 == 0) return 0;
        $harvard_index = ($waktu_tempuh_detik * 100) / (5.5 * $d1);
    }
    return round($harvard_index, 2);
}

// Fungsi untuk menentukan kategori berdasarkan metode
function tentukanKategoriDuaMetode($harvard_index, $metode) {
    if ($metode == 'lambat') {
        // Kategori Rumus Cara Lambat - DISESUAIKAN agar konsisten
        if ($harvard_index < 55) return 'Kurang';
        elseif ($harvard_index <= 64) return 'Cukup';
        elseif ($harvard_index <= 79) return 'Baik';
        elseif ($harvard_index >= 80) return 'Sangat Baik';
        else return 'Tidak Terdefinisi';
    } else {
        // Kategori Rumus Cara Cepat (Modifikasi)
        if ($harvard_index > 96) return 'Sangat Baik';
        elseif ($harvard_index >= 83) return 'Baik';
        elseif ($harvard_index >= 68) return 'Cukup';
        elseif ($harvard_index >= 54) return 'Kurang';
        else return 'Kurang';
    }
}

// --- PROSES PERHITUNGAN DUA METODE HARVARD STEP TEST ---
 $hasil_perhitungan = null;
 $error_message = '';

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['kalkulator_metode'])) {
    $metode = $_POST['kalkulator_metode'];
    $waktu_tempuh_detik = $_POST['kalkulator_waktu_tempuh_detik'] ?? 0;
    $d1 = $_POST['kalkulator_d1'] ?? 0;
    $d2 = $_POST['kalkulator_d2'] ?? 0;
    $d3 = $_POST['kalkulator_d3'] ?? 0;
    
    // Validasi input
    $errors = [];
    if ($waktu_tempuh_detik <= 0) {
        $errors[] = "Durasi tes harus lebih dari 0 detik";
    }
    if ($d1 <= 0) {
        $errors[] = "Denyut nadi 1-1.5 menit harus diisi";
    }
    if ($metode == 'lambat' && ($d2 <= 0 || $d3 <= 0)) {
        $errors[] = "Untuk metode lambat, semua denyut nadi harus diisi";
    }
    
    // Jika tidak ada error, lakukan perhitungan
    if (empty($errors)) {
        $harvard_index = hitungHarvardIndexDuaMetode($metode, $waktu_tempuh_detik, $d1, $d2, $d3);
        $kategori = tentukanKategoriDuaMetode($harvard_index, $metode);
        
        $hasil_perhitungan = [
            'metode' => $metode,
            'harvard_index' => $harvard_index,
            'kategori' => $kategori,
            'waktu_tempuh_detik' => $waktu_tempuh_detik,
            'd1' => $d1,
            'd2' => $d2,
            'd3' => $d3
        ];
    } else {
        $error_message = implode("<br>", $errors);
    }
}

// 2. Proses Form Submission (POST) SEBELUM ada output apapun
 $notif = ''; // Inisialisasi notifikasi
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit'])) {
    include '../conf/koneksi.php'; // Include koneksi hanya saat dibutuhkan

    try {
        // Debug: Log semua data POST
        error_log("=== POST DATA ===");
        error_log("td_sebelum: " . ($_POST['td_sebelum'] ?? 'NULL'));
        error_log("td_sesudah: " . ($_POST['td_sesudah'] ?? 'NULL'));
        error_log("metode: " . ($_POST['metode'] ?? 'NULL'));
        error_log("===============");

        // Process all fields from form
        $registrasi_mcu_id = $_POST['registrasi_mcu_id'] ?? '';
        $no_rkm_medis = $_POST['no_rkm_medis'] ?? '';
        $tanggal_periksa = $_POST['tanggal_periksa'] ?? date('Y-m-d');
        
        // New fields
        $ukuran_bangku = $_POST['ukuran_bangku'] ?? 0;
        
        // Pemeriksaan Denyut & Tekanan Darah dengan normalisasi
        $td_sebelum = $_POST['td_sebelum'] ?? '0/0';
        $nadi_awal = $_POST['nadi_awal'] ?? 0;
        
        $td_sesudah = $_POST['td_sesudah'] ?? '0/0';
        $nadi_sesudah = $_POST['nadi_sesudah'] ?? 0;
        
        // Debug: Log hasil normalisasi
        error_log("=== NORMALIZED DATA ===");
        error_log("td_sebelum: " . $td_sebelum);
        error_log("td_sesudah: " . $td_sesudah);
        error_log("=====================");
        
        // Validasi format TD
        if (!preg_match('/^\d+\/\d+$/', $td_sebelum) || !preg_match('/^\d+\/\d+$/', $td_sesudah)) {
            throw new Exception("Format tekanan darah tidak valid. Gunakan format: sistolik/diastolik (contoh: 120/80)");
        }
        
        // Waktu Tempuh
        $waktu_tempuh_menit = $_POST['waktu_tempuh_menit'] ?? 0;
        $waktu_tempuh_detik = $_POST['waktu_tempuh_detik'] ?? 0;
        
        // Hitung durasi di sisi server
        $durasi_detik = ($waktu_tempuh_menit * 60) + $waktu_tempuh_detik;
        
        // Data untuk Harvard Step Test
        $d1 = $_POST['d1'] ?? 0; // denyut 1-1.5 menit
        $d2 = $_POST['d2'] ?? 0; // denyut 2-2.5 menit
        $d3 = $_POST['d3'] ?? 0; // denyut 3-3.5 menit
        $jenis_kelamin = $_POST['jenis_kelamin'] ?? '';
        $usia = $_POST['usia'] ?? 0;
        
        // Metode perhitungan
        $metode = $_POST['metode'] ?? 'lambat';
        
        // Hitung Harvard Index sesuai metode
        $harvard_index = hitungHarvardIndexDuaMetode($metode, $durasi_detik, $d1, $d2, $d3);
        
        // Tentukan kategori kebugaran sesuai metode
        $kategori_kebugaran = tentukanKategoriDuaMetode($harvard_index, $metode);
        
        // Validate registration
        $check_reg = $koneksi->prepare("SELECT id FROM registrasi_mcu WHERE id = ?");
        if (!$check_reg) throw new Exception("Error preparing registration check");
        $check_reg->bind_param('i', $registrasi_mcu_id);
        if (!$check_reg->execute()) throw new Exception("Error executing registration check");
        if ($check_reg->get_result()->num_rows == 0) throw new Exception("Registrasi MCU tidak valid");
        
        // Check for duplicate
        $check_dup = $koneksi->prepare("SELECT id FROM harvard_step_test WHERE no_rkm_medis = ? AND tanggal_pemeriksaan = ?");
        if (!$check_dup) throw new Exception("Error preparing duplicate check");
        $check_dup->bind_param('ss', $no_rkm_medis, $tanggal_periksa);
        if (!$check_dup->execute()) throw new Exception("Error executing duplicate check");
        if ($check_dup->get_result()->num_rows > 0) {
            throw new Exception("Data Harvard test untuk pasien ini pada tanggal pemeriksaan yang sama sudah ada");
        }
        
        // Get patient data for additional fields
        $patient_data = $koneksi->prepare("SELECT p.nm_pasien, p.no_ktp, p.jk, p.tmp_lahir, p.tgl_lahir 
                                          FROM pasien p WHERE p.no_rkm_medis = ?");
        $patient_data->bind_param('s', $no_rkm_medis);
        $patient_data->execute();
        $patient_result = $patient_data->get_result();
        $patient = $patient_result->fetch_assoc();
        
        // Get doctor's full name - PERBAIKAN DI SINI
        $dokter_nik = $_SESSION['nik'] ?? '';
        $petugas = $_SESSION['user'] ?? ''; // Default ke username
        
        if (!empty($dokter_nik)) {
            $query_dokter = $koneksi->prepare("SELECT nama FROM dokter WHERE nik = ?");
            $query_dokter->bind_param('s', $dokter_nik);
            $query_dokter->execute();
            $result_dokter = $query_dokter->get_result();
            if ($result_dokter->num_rows > 0) {
                $data_dokter = $result_dokter->fetch_assoc();
                $petugas = $data_dokter['nama'];
            }
        }
        
        // Insert data into harvard_step_test table
        $sql = "INSERT INTO harvard_step_test (
            no_rkm_medis, nama, nik, umur, jenis_kelamin, ukuran_bangku,
            td_sebelum, nadi_sebelum, td_sesudah, nadi_sesudah,
            d1, d2, d3, waktu_tempuh_detik, harvard_index, kategori_hasil, tanggal_pemeriksaan, petugas
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

        $stmt = $koneksi->prepare($sql);
        if (!$stmt) {
            throw new Exception("Error preparing insert: " . $koneksi->error);
        }

        // Format data for database
        $nama_pasien = $patient['nm_pasien'] ?? '';
        $nik = $patient['no_ktp'] ?? '';
        $jk = ($patient['jk'] == 'L' ? 'Laki-laki' : 'Perempuan');

        // Debug: Log parameter yang akan di-bind
        error_log("=== BIND PARAMETERS ===");
        error_log("td_sebelum: " . $td_sebelum);
        error_log("td_sesudah: " . $td_sesudah);
        error_log("petugas: " . $petugas); // Debug untuk nama petugas
        error_log("metode: " . $metode); // Debug untuk metode
        error_log("harvard_index: " . $harvard_index); // Debug untuk hasil
        error_log("kategori_kebugaran: " . $kategori_kebugaran); // Debug untuk kategori
        error_log("======================");

        // PERBAIKAN: Mengubah tipe parameter td_sesudah dari 'i' menjadi 's'
        $stmt->bind_param(
            'sssisisissiiiidsss',
            $no_rkm_medis, $nama_pasien, $nik, $usia, $jk, $ukuran_bangku,
            $td_sebelum, $nadi_awal,
            $td_sesudah, $nadi_sesudah,
            $d1, $d2, $d3, $durasi_detik, $harvard_index, $kategori_kebugaran, $tanggal_periksa, $petugas
        );

        if (!$stmt->execute()) {
            throw new Exception("Error executing insert: " . $stmt->error);
        }

        $_SESSION['success_message'] = 'Data Harvard Step Test berhasil disimpan';
        header("Location: harvard.php?tab=hasil");
        exit; // Hentikan eksekusi setelah redirect

    } catch (Exception $e) {
        $_SESSION['error_message'] = $e->getMessage();
        error_log("Harvard Test Error: " . $e->getMessage());
        // Tidak redirect, biarkan form ditampilkan lagi dengan pesan error
    }
}

// --- INISIALISASI VARIABEL DAN PEMANGGILAN FILE VIEW ---

 $username = $_SESSION['user'];
 $dokter_nik = $_SESSION['nik'] ?? '';
 $pasienList = [];
 $hasilHarvard = [];

// Tampilkan notifikasi dari session jika ada
if (isset($_SESSION['success_message'])) {
    $notif = '<div class="alert alert-success">' . $_SESSION['success_message'] . '</div>';
    unset($_SESSION['success_message']);
}
if (isset($_SESSION['error_message'])) {
    $notif = '<div class="alert alert-danger">' . $_SESSION['error_message'] . '</div>';
    unset($_SESSION['error_message']);
}

include 'header_dokter.php';
include 'sidebar_dokter.php';
include 'navbar_dokter.php';
include '../conf/koneksi.php';

// Filter parameters
 $tanggal_mulai = $_GET['tanggal_mulai'] ?? date('Y-m-d', strtotime('-1 week'));
 $tanggal_selesai = $_GET['tanggal_selesai'] ?? date('Y-m-d');
 $perusahaan_filter = $_GET['perusahaan'] ?? '';
 $nama_filter = $_GET['nama'] ?? '';

// Query patients with filter
 $query_pasien = "SELECT 
    r.id as registrasi_id, 
    r.no_rkm_medis, 
    p.nm_pasien, 
    p.jk, 
    p.tgl_lahir,
    p.no_ktp,
    TIMESTAMPDIFF(YEAR, p.tgl_lahir, CURDATE()) AS usia,
    IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan, 
    r.tanggal,
    CASE 
        WHEN h.id IS NOT NULL THEN 'Sudah' 
        ELSE 'Belum' 
    END as status_harvard
FROM registrasi_mcu r 
JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis 
LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
LEFT JOIN paket_detail pd ON r.paket_id = pd.paket_id AND pd.tindakan_id = 52
LEFT JOIN harvard_step_test h ON r.no_rkm_medis = h.no_rkm_medis AND h.tanggal_pemeriksaan = CURDATE()
WHERE (
    -- Kondisi 1: Pasien memilih paket MCU yang mengandung Harvard Step Test
    (r.paket_id IS NOT NULL AND pd.paket_id IS NOT NULL)
    OR 
    -- Kondisi 2: Pasien memilih Harvard Step Test secara individual
    (r.paket_id IS NULL AND FIND_IN_SET('52', r.tindakan_ids) > 0)
)
AND h.id IS NULL";

 $params = [];
 $types = '';

if (!empty($tanggal_mulai) && !empty($tanggal_selesai)) {
    $query_pasien .= " AND r.tanggal BETWEEN ? AND ?";
    $params[] = $tanggal_mulai;
    $params[] = $tanggal_selesai;
    $types .= 'ss';
}

if (!empty($perusahaan_filter)) {
    $query_pasien .= " AND (pr.nama_perusahaan LIKE ? OR r.perusahaan LIKE ?)";
    $params[] = '%' . $perusahaan_filter . '%';
    $params[] = '%' . $perusahaan_filter . '%';
    $types .= 'ss';
}

if (!empty($nama_filter)) {
    $query_pasien .= " AND p.nm_pasien LIKE ?";
    $params[] = '%' . $nama_filter . '%';
    $types .= 's';
}

 $query_pasien .= " ORDER BY r.tanggal DESC, p.nm_pasien ASC";

try {
    $stmt = $koneksi->prepare($query_pasien);
    if (!$stmt) throw new Exception("Error preparing query: " . $koneksi->error);
    
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    
    if (!$stmt->execute()) throw new Exception("Error executing query: " . $stmt->error);
    
    $result = $stmt->get_result();
    if (!$result) throw new Exception("Error getting result: " . $stmt->error);
    
    while ($p = $result->fetch_assoc()) {
        $pasienList[] = $p;
    }
} catch (Exception $e) {
    $notif .= '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
}

// Get existing Harvard test results
try {
    $qHasil = $koneksi->query("SELECT h.*, p.nm_pasien, p.jk, p.tgl_lahir, r.tanggal as tanggal_registrasi, 
                              r.id as registrasi_mcu_id,
                              IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
                              FROM harvard_step_test h 
                              JOIN pasien p ON h.no_rkm_medis = p.no_rkm_medis
                              JOIN registrasi_mcu r ON h.no_rkm_medis = r.no_rkm_medis
                              LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
                              ORDER BY h.tanggal_pemeriksaan DESC");
                              
    if ($qHasil) {
        while ($h = $qHasil->fetch_assoc()) {
            $hasilHarvard[] = $h;
        }
    } else {
        throw new Exception("Error querying hasil Harvard: " . $koneksi->error);
    }
} catch (Exception $e) {
    $notif .= '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
}

// Tutup koneksi
 $koneksi->close();
?>

<!-- Begin Page Content -->
<div class="container-fluid">
    <!-- Page Heading -->
    <h1 class="h3 mb-4 text-gray-800"><i class="fas fa-running mr-2"></i>Harvard Step Test - Pemeriksaan Kebugaran</h1>
    
    <?= $notif ?>

    <!-- TAMPILAN HASIL PERHITUNGAN DUA METODE -->
    <?php if ($hasil_perhitungan): ?>
    <div class="card shadow mb-4 result-card">
        <div class="card-header bg-success text-white">
            <h5 class="mb-0"><i class="fas fa-chart-line mr-2"></i>Hasil Perhitungan Harvard Step Test</h5>
        </div>
        <div class="card-body">
            <div class="alert alert-info">
                <strong>Metode:</strong> <?= $hasil_perhitungan['metode'] == 'lambat' ? 'Cara Lambat' : 'Cara Cepat' ?><br>
                <strong>Harvard Index:</strong> <?= $hasil_perhitungan['harvard_index'] ?><br>
                <strong>Kategori:</strong> <?= $hasil_perhitungan['kategori'] ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($error_message): ?>
    <div class="alert alert-danger">
        <i class="fas fa-exclamation-triangle mr-2"></i><?= $error_message ?>
    </div>
    <?php endif; ?>

    <div class="card shadow mb-4 main-filter-card">
        <div class="card-body">
            <form id="mainFilterForm" method="GET" class="form-inline">
                <div class="form-group mr-3">
                    <label for="tanggal_mulai" class="mr-2 font-weight-bold">Dari:</label>
                    <input type="date" name="tanggal_mulai" class="form-control" value="<?= htmlspecialchars($tanggal_mulai) ?>">
                </div>
                <div class="form-group mr-3">
                    <label for="tanggal_selesai" class="mr-2 font-weight-bold">Sampai:</label>
                    <input type="date" name="tanggal_selesai" class="form-control" value="<?= htmlspecialchars($tanggal_selesai) ?>">
                </div>
                <div class="form-group mr-3">
                    <label for="perusahaan" class="mr-2 font-weight-bold">Perusahaan:</label>
                    <input type="text" name="perusahaan" class="form-control" value="<?= htmlspecialchars($perusahaan_filter) ?>">
                </div>
                <div class="form-group mr-3">
                    <label for="nama" class="mr-2 font-weight-bold">Nama:</label>
                    <input type="text" name="nama" class="form-control" value="<?= htmlspecialchars($nama_filter) ?>">
                </div>
                <button type="submit" class="btn btn-primary"><i class="fas fa-filter mr-1"></i> Tampilkan Data</button>
                <a href="harvard.php" class="btn btn-secondary ml-2"><i class="fas fa-times mr-1"></i> Reset</a>
            </form>
        </div>
    </div>

    <ul class="nav nav-tabs mb-4" id="myTab" role="tablist">
        <li class="nav-item">
            <a class="nav-link <?php echo (isset($_GET['tab']) && $_GET['tab'] == 'hasil') ? '' : 'active'; ?>" id="input-tab" data-toggle="tab" href="#input" role="tab">
                <i class="fas fa-edit mr-1"></i> Form Input
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?php echo (isset($_GET['tab']) && $_GET['tab'] == 'hasil') ? 'active' : ''; ?>" id="hasil-tab" data-toggle="tab" href="#hasil" role="tab">
                <i class="fas fa-list mr-1"></i> Hasil
            </a>
        </li>
    </ul>

    <div class="tab-content" id="myTabContent">
        <div class="tab-pane fade <?php echo (isset($_GET['tab']) && $_GET['tab'] == 'hasil') ? '' : 'show active'; ?>" id="input" role="tabpanel">
            <form method="post" id="harvardForm">
                <input type="hidden" name="no_rkm_medis" id="no_rkm_medis">
                <input type="hidden" name="jenis_kelamin" id="jenis_kelamin">
                <input type="hidden" name="usia" id="usia">
                
                <div class="card shadow mb-4">
                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold text-primary">
                            <i class="fas fa-user mr-1"></i> Pilih Pasien (Yang Memiliki Permintaan Harvard Step Test)
                        </h6>
                    </div>
                    <div class="card-body">
                        <?php if (empty($pasienList)): ?>
                            <div class="alert alert-warning">
                                <i class="fas fa-info-circle mr-2"></i>
                                Tidak ada pasien yang memiliki permintaan Harvard Step Test atau semua pasien sudah diperiksa.
                            </div>
                        <?php else: ?>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle mr-2"></i>
                                Hanya menampilkan pasien yang memiliki Harvard Step Test dalam paket MCU mereka.
                            </div>
                            <div class="table-responsive">
                                <table class="table table-bordered">
                                    <thead>
                                        <tr>
                                            <th>Pilih</th>
                                            <th>No. RM</th>
                                            <th>Nama Pasien</th>
                                            <th>No. KTP</th>
                                            <th>Jenis Kelamin</th>
                                            <th>Usia</th>
                                            <th>Perusahaan</th>
                                            <th>Tanggal Daftar</th>
                                            <th>Status Harvard Test</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($pasienList as $p): ?>
                                        <tr class="patient-row" 
                                            data-registrasi-id="<?= $p['registrasi_id'] ?>"
                                            data-no-rkm-medis="<?= $p['no_rkm_medis'] ?>"
                                            data-nama-pasien="<?= htmlspecialchars($p['nm_pasien']) ?>"
                                            data-no-ktp="<?= htmlspecialchars($p['no_ktp']) ?>"
                                            data-jenis-kelamin="<?= $p['jk'] ?>"
                                            data-usia="<?= $p['usia'] ?>">
                                            <td class="text-center">
                                                <input type="radio" name="registrasi_mcu_id" value="<?= $p['registrasi_id'] ?>" class="patient-radio" required>
                                            </td>
                                            <td><?= htmlspecialchars($p['no_rkm_medis']) ?></td>
                                            <td><?= htmlspecialchars($p['nm_pasien']) ?></td>
                                            <td><?= htmlspecialchars($p['no_ktp']) ?></td>
                                            <td><?= htmlspecialchars($p['jk'] == 'L' ? 'Laki-laki' : 'Perempuan') ?></td>
                                            <td><?= htmlspecialchars($p['usia']) ?> tahun</td>
                                            <td class="company-column"><?= htmlspecialchars($p['perusahaan'] ?? '-') ?></td>
                                            <td><?= date('d-m-Y', strtotime($p['tanggal'])) ?></td>
                                            <td class="text-center">
                                                <span class="badge badge-warning">Belum</span>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if (!empty($pasienList)): ?>
                <div class="card shadow mb-4">
                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold text-primary">
                            <i class="fas fa-running mr-1"></i> Form Harvard Step Test
                        </h6>
                    </div>
                    <div class="card-body">
                        <div class="form-row">
                            <div class="col-md-3 mb-3">
                                <label>No. Rekam Medis</label>
                                <input type="text" class="form-control" id="display_no_rkm_medis" readonly>
                            </div>
                            <div class="col-md-3 mb-3">
                                <label>Nama Pasien</label>
                                <input type="text" class="form-control" id="display_nama_pasien" readonly>
                            </div>
                            <div class="col-md-2 mb-3">
                                <label>No. KTP</label>
                                <input type="text" class="form-control" id="display_no_ktp" readonly>
                            </div>
                            <div class="col-md-2 mb-3">
                                <label>Jenis Kelamin</label>
                                <input type="text" class="form-control" id="display_jenis_kelamin" readonly>
                            </div>
                            <div class="col-md-2 mb-3">
                                <label>Usia</label>
                                <input type="text" class="form-control" id="display_usia" readonly>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label>Tanggal Pemeriksaan</label>
                            <input type="date" name="tanggal_periksa" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>

                        <div class="form-section">
                            <h5>DATA PENGUKURAN AWAL</h5>
                            <div class="row">
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Ukuran Bangku (cm)</label>
                                        <input type="number" name="ukuran_bangku" id="ukuran_bangku" class="form-control" placeholder="Contoh: 50" min="30" max="70" required>
                                        <small class="form-text text-muted">Tinggi bangku untuk step test</small>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="form-section">
                            <h5>PEMERIKSAAN DENYUT & TEKANAN DARAH</h5>
                            <div class="row">
                                <div class="col-md-12">
                                    <h6 class="text-primary">Sebelum Beraktifitas</h6>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>TD (mmHg)</label>
                                        <input type="text" name="td_sebelum_display" id="td_sebelum_display" class="form-control" placeholder="Contoh: 120/80" pattern="\d+\/\d+" required>
                                        <input type="hidden" name="td_sebelum" id="td_sebelum">
                                        <small class="form-text text-muted">Format: Sistolik/Diastolik (contoh: 120/80)</small>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Nadi (/menit)</label>
                                        <input type="number" name="nadi_awal" id="nadi_awal" class="form-control" placeholder="Contoh: 72" min="40" max="200" required>
                                        <small class="form-text text-muted">Rentang normal: 60-100 x/menit</small>
                                    </div>
                                </div>
                            </div>

                            <div class="row mt-4">
                                <div class="col-md-12">
                                    <h6 class="text-primary">Sesudah Beraktifitas</h6>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>TD (mmHg)</label>
                                        <input type="text" name="td_sesudah_display" id="td_sesudah_display" class="form-control" placeholder="Contoh: 130/85" pattern="\d+\/\d+" required>
                                        <input type="hidden" name="td_sesudah" id="td_sesudah">
                                        <small class="form-text text-muted">Format: Sistolik/Diastolik (contoh: 130/85)</small>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Nadi (/menit)</label>
                                        <input type="number" name="nadi_sesudah" id="nadi_sesudah" class="form-control" placeholder="Contoh: 95" min="40" max="200" required>
                                        <small class="form-text text-muted">Denyut nadi setelah aktifitas</small>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="form-section">
                            <h5>WAKTU TEMPUH</h5>
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Waktu Tempuh Peserta</label>
                                        <div class="row">
                                            <div class="col">
                                                <input type="number" name="waktu_tempuh_menit" id="waktu_tempuh_menit" class="form-control" placeholder="Menit" min="0" max="10" required>
                                            </div>
                                            <div class="col">
                                                <input type="number" name="waktu_tempuh_detik" id="waktu_tempuh_detik" class="form-control" placeholder="Detik" min="0" max="59" required>
                                            </div>
                                        </div>
                                        <small class="form-text text-muted">Format menit:detik, misal 03:00</small>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Durasi Total (detik)</label>
                                        <input type="text" id="durasi_detik_display" class="form-control" readonly>
                                        <small class="form-text text-muted">Otomatis dihitung dari waktu tempuh</small>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="form-section">
                            <h5>PEMERIKSAAN DENYUT NADI SAAT PEMULIHAN</h5>
                            <div class="row">
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Denyut pada 1.0–1.5 menit (jumlah denyut selama 30 detik)</label>
                                        <input type="number" name="d1" id="d1" class="form-control" placeholder="Contoh: 90" min="0" required>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Denyut pada 2.0–2.5 menit (jumlah denyut selama 30 detik)</label>
                                        <input type="number" name="d2" id="d2" class="form-control" placeholder="Contoh: 80" min="0" required>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Denyut pada 3.0–3.5 menit (jumlah denyut selama 30 detik)</label>
                                        <input type="number" name="d3" id="d3" class="form-control" placeholder="Contoh: 70" min="0" required>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="form-section">
                            <h5>PILIH METODE PERHITUNGAN</h5>
                            <div class="row">
                                <div class="col-md-12 text-center">
                                    <button type="button" class="btn btn-primary btn-lg m-2" data-toggle="modal" data-target="#kalkulatorModal">
                                        <i class="fas fa-calculator mr-2"></i> Buka Kalkulator
                                    </button>
                                </div>
                            </div>
                            <div class="row mt-3">
                                <div class="col-md-12 text-center">
                                    <small class="text-muted">
                                        Klik tombol di atas untuk membuka kalkulator Harvard Step Test
                                    </small>
                                </div>
                            </div>
                        </div>

                        <div class="form-section">
                            <h5>HASIL PERHITUNGAN</h5>
                            <div class="row">
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Metode</label>
                                        <input type="text" id="metode_display" class="form-control" readonly>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Harvard Index</label>
                                        <input type="text" id="harvard_index_display" class="form-control" readonly>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Kategori Kebugaran</label>
                                        <input type="text" id="kategori_kebugaran_display" class="form-control" readonly>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex justify-content-between">
                            <button type="submit" name="submit" class="btn btn-primary" id="submitButton" disabled>
                                <i class="fas fa-save mr-1"></i> Simpan
                            </button>
                            <button type="reset" class="btn btn-outline-secondary">
                                <i class="fas fa-undo mr-1"></i> Reset
                            </button>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </form>
        </div>

        <div class="tab-pane fade <?php echo (isset($_GET['tab']) && $_GET['tab'] == 'hasil') ? 'show active' : ''; ?>" id="hasil" role="tabpanel">
            <div class="card shadow mb-4">
                <div class="card-header py-3 d-flex justify-content-between align-items-center">
                    <h6 class="m-0 font-weight-bold text-primary">Data Hasil Harvard Step Test</h6>
                    <div>
                        <a href="harvard.php" class="btn btn-sm btn-primary">
                            <i class="fas fa-plus mr-1"></i> Baru
                        </a>
                        <button id="refreshBtn" class="btn btn-sm btn-success">
                            <i class="fas fa-sync-alt mr-1"></i> Refresh
                        </button>
                    </div>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered" id="dataTable">
                            <thead>
                                <tr>
                                    <th>No</th>
                                    <th>Tgl. Periksa</th>
                                    <th>No. RM</th>
                                    <th>Nama Pasien</th>
                                    <th>Jenis Kelamin</th>
                                    <th>Usia</th>
                                    <th>Ukuran Bangku</th>
                                    <th>Harvard Index</th>
                                    <th>Kategori</th>
                                    <th>Petugas</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($hasilHarvard as $i => $row): ?>
                                <tr>
                                    <td><?= $i+1 ?></td>
                                    <td><?= date('d-m-Y', strtotime($row['tanggal_pemeriksaan'])) ?></td>
                                    <td><?= htmlspecialchars($row['no_rkm_medis']) ?></td>
                                    <td><?= htmlspecialchars($row['nama']) ?></td>
                                    <td><?= htmlspecialchars($row['jenis_kelamin']) ?></td>
                                    <td><?= htmlspecialchars($row['umur']) ?> tahun</td>
                                    <td><?= htmlspecialchars($row['ukuran_bangku']) ?> cm</td>
                                    <td class="text-center">
                                        <span class="badge badge-info"><?= number_format($row['harvard_index'], 2) ?></span>
                                    </td>
                                    <td class="text-center">
                                        <?php 
                                        $kategori = $row['kategori_hasil'];
                                        $badge_class = 'badge-secondary';
                                        if ($kategori == 'Sangat Baik') $badge_class = 'badge-success';
                                        elseif ($kategori == 'Baik') $badge_class = 'badge-primary';
                                        elseif ($kategori == 'Cukup') $badge_class = 'badge-warning';
                                        elseif ($kategori == 'Kurang') $badge_class = 'badge-danger';
                                        ?>
                                        <span class="badge <?= $badge_class ?>"><?= $kategori ?></span>
                                    </td>
                                    <td><?= htmlspecialchars($row['petugas']) ?></td>
                                    <td class="text-center">
                                        <button class="btn btn-sm btn-info btn-detail" data-id="<?= $row['id'] ?>">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                        <a href="edit_hapus_harvard.php?edit_id=<?= $row['id'] ?>" class="btn btn-sm btn-warning">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <a href="edit_hapus_harvard.php?delete_id=<?= $row['id'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('Yakin ingin menghapus data ini?')">
                                            <i class="fas fa-trash"></i>
                                        </a>
                                        <a href="cetak_harvard.php?registrasi_mcu_id=<?= $row['registrasi_mcu_id'] ?>" target="_blank" class="btn btn-sm btn-success">
                                            <i class="fas fa-print"></i>
                                        </a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<!-- /.container-fluid -->

<!-- Modal Kalkulator -->
<div class="modal fade" id="kalkulatorModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Kalkulator Harvard Step Test</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form id="kalkulatorForm">
                    <div class="form-section">
                        <h5>INPUT DATA</h5>
                        <div class="row">
                            <div class="col-md-12">
                                <div class="form-group">
                                    <label for="kalkulator_waktu_tempuh_detik" class="form-label">Durasi Tes (detik)</label>
                                    <input type="number" class="form-control" id="kalkulator_waktu_tempuh_detik" 
                                           name="kalkulator_waktu_tempuh_detik" required min="1" max="600"
                                           placeholder="Masukkan durasi dalam detik">
                                    <div class="form-text">Durasi tes Harvard Step Test dalam detik (1-600 detik)</div>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-12">
                                <div class="form-group">
                                    <label for="kalkulator_d1" class="form-label">Denyut Nadi 1–1.5 menit</label>
                                    <input type="number" class="form-control" id="kalkulator_d1" 
                                           name="kalkulator_d1" required min="20" max="200"
                                           placeholder="Contoh: 90">
                                </div>
                            </div>
                            <div class="col-md-12">
                                <div class="form-group">
                                    <label for="kalkulator_d2" class="form-label">Denyut Nadi 2–2.5 menit</label>
                                    <input type="number" class="form-control" id="kalkulator_d2" 
                                           name="kalkulator_d2" min="20" max="200"
                                           placeholder="Contoh: 80">
                                </div>
                            </div>
                            <div class="col-md-12">
                                <div class="form-group">
                                    <label for="kalkulator_d3" class="form-label">Denyut Nadi 3–3.5 menit</label>
                                    <input type="number" class="form-control" id="kalkulator_d3" 
                                           name="kalkulator_d3" min="20" max="200"
                                           placeholder="Contoh: 70">
                                </div>
                            </div>
                        </div>
                        <div class="form-text text-center">
                            * Catat denyut nadi selama 30 detik pada menit-menit pemulihan
                        </div>
                    </div>

                    <div class="form-section">
                        <h5>PILIH METODE PERHITUNGAN</h5>
                        <div class="text-center">
                            <div class="d-flex justify-content-center flex-wrap">
                                <button type="button" id="hitungLambat" 
                                        class="btn btn-warning btn-lg btn-method m-2">
                                    <i class="fas fa-clock mr-2"></i> Hitung Cara Lambat
                                </button>
                                <button type="button" id="hitungCepat" 
                                        class="btn btn-success btn-lg btn-method m-2">
                                    <i class="fas fa-bolt mr-2"></i> Hitung Cara Cepat
                                </button>
                            </div>
                            <div class="mt-3">
                                <small class="text-muted">
                                    <strong>Cara Lambat:</strong> Menggunakan semua data denyut nadi (D1, D2, D3)<br>
                                    <strong>Cara Cepat:</strong> Hanya menggunakan denyut nadi 1-1.5 menit (D1)
                                </small>
                            </div>
                        </div>
                    </div>

                    <div class="form-section" id="hasilKalkulator" style="display: none;">
                        <h5>HASIL PERHITUNGAN</h5>
                        <div class="row">
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label>Metode</label>
                                    <input type="text" id="kalkulator_metode_display" class="form-control" readonly>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label>Harvard Index</label>
                                    <input type="text" id="kalkulator_harvard_index_display" class="form-control" readonly>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label>Kategori Kebugaran</label>
                                    <input type="text" id="kalkulator_kategori_display" class="form-control" readonly>
                                </div>
                            </div>
                        </div>
                        <div class="text-center mt-3">
                            <button type="button" id="gunakanHasil" class="btn btn-primary">
                                <i class="fas fa-check mr-1"></i> Gunakan Hasil
                            </button>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Detail -->
<div class="modal fade" id="detailModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Detail Harvard Step Test</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body" id="modalContent">
                <div class="text-center py-4">
                    <i class="fas fa-spinner fa-spin fa-2x"></i>
                    <p>Memuat data...</p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<?php require_once 'footer_dokter.php'; ?>

<style>
    .table-responsive { overflow-x: auto; }
    .company-column { max-width: 150px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .btn-action { margin-right: 5px; }
    .form-section { margin-bottom: 30px; border-bottom: 1px solid #eee; padding-bottom: 20px; }
    .form-section h5 { color: #4e73df; margin-bottom: 20px; }
    .form-group label { font-weight: 600; }
    .main-filter-card {
        background-color: #f8f9fa;
        border-left: 4px solid #4e73df;
        margin-bottom: 25px;
    }
    .main-filter-card .card-body {
        padding: 1.25rem;
    }
    .is-invalid {
        border-color: #dc3545 !important;
    }
    .is-valid {
        border-color: #28a745 !important;
    }
    .form-text {
        font-size: 0.875rem;
        color: #6c757d;
    }
    .text-danger {
        color: #dc3545;
        font-size: 0.875rem;
        margin-top: 0.25rem;
    }
    .patient-row:hover {
        background-color: #f8f9fc;
    }
    .auto-filled {
        background-color: #f8f9fa;
    }
    .result-card {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
        border: none;
    }
    .btn-method {
        width: 220px;
        margin: 5px;
    }
</style>

<script src="../assets/sb-admin-2/vendor/datatables/jquery.dataTables.min.js"></script>
<script src="../assets/sb-admin-2/vendor/datatables/dataTables.bootstrap4.min.js"></script>
<script>
 $(document).ready(function() {
    // Initialize DataTable
    if (!$.fn.DataTable.isDataTable('#dataTable')) {
        $('#dataTable').DataTable({
            "language": {
                "sEmptyTable": "Tidak ada data yang tersedia pada tabel ini",
                "sProcessing": "Sedang memproses...",
                "sLengthMenu": "Tampilkan _MENU_ entri",
                "sZeroRecords": "Tidak ditemukan data yang sesuai",
                "sInfo": "Menampilkan _START_ sampai _END_ dari _TOTAL_ entri",
                "sInfoEmpty": "Menampilkan 0 sampai 0 dari 0 entri",
                "sInfoFiltered": "(disaring dari _MAX_ entri keseluruhan)",
                "sInfoPostFix": "",
                "sSearch": "Cari:",
                "sUrl": "",
                "oPaginate": {
                    "sFirst": "Pertama",
                    "sPrevious": "Sebelumnya",
                    "sNext": "Selanjutnya",
                    "sLast": "Terakhir"
                }
            },
            "pageLength": 25,
            "order": [[ 1, "desc" ]],
            "columnDefs": [
                { "orderable": false, "targets": -1 }
            ]
        });
    }

    // Refresh button
    $('#refreshBtn').click(function() {
        location.reload();
    });

    // Detail button handler
    $(document).on('click', '.btn-detail', function() {
        var id = $(this).data('id');
        $('#detailModal').modal('show');
        
        $.ajax({
            url: 'detail_harvard.php',
            type: 'GET',
            data: {id: id},
            success: function(response) {
                $('#modalContent').html(response);
            },
            error: function() {
                $('#modalContent').html('<div class="alert alert-danger">Gagal memuat data</div>');
            }
        });
    });

    // Handle radio button change
    $('.patient-radio').change(function() {
        var row = $(this).closest('.patient-row');
        
        // Get data attributes from row
        var registrasiId = row.data('registrasi-id');
        var noRkmMedis = row.data('no-rkm-medis');
        var namaPasien = row.data('nama-pasien');
        var noKtp = row.data('no-ktp');
        var jenisKelamin = row.data('jenis-kelamin');
        var usia = row.data('usia');
        
        // Fill the display fields
        $('#display_no_rkm_medis').val(noRkmMedis);
        $('#display_nama_pasien').val(namaPasien);
        $('#display_no_ktp').val(noKtp);
        $('#display_jenis_kelamin').val(jenisKelamin === 'L' ? 'Laki-laki' : 'Perempuan');
        $('#display_usia').val(usia + ' tahun');
        
        // Set the hidden fields
        $('#no_rkm_medis').val(noRkmMedis);
        $('#jenis_kelamin').val(jenisKelamin);
        $('#usia').val(usia);
        
        // Scroll to form
        $('html, body').animate({
            scrollTop: $("#harvardForm").offset().top - 100
        }, 500);
    });

    // Fungsi untuk normalisasi tekanan darah di sisi klien
    function normalizeTDClient(tdValue) {
        if (!tdValue) return '0/0';
        
        // Hapus spasi ekstra
        tdValue = tdValue.trim();
        
        // Jika hanya angka, tambahkan "/0" sebagai diastolik default
        if (/^\d+$/.test(tdValue)) {
            return tdValue + "/0";
        }
        
        // Jika sudah format lengkap (misal: 120/80), biarkan
        if (/^\d+\/\d+$/.test(tdValue)) {
            return tdValue;
        }
        
        // Coba ekstrak angka dari string yang mungkin mengandung format lain
        const match = tdValue.match(/(\d+)\s*\/\s*(\d+)/);
        if (match) {
            return match[1] + '/' + match[2];
        }
        
        // Jika ada karakter selain angka dan /, coba bersihkan
        const cleaned = tdValue.replace(/[^\d\/]/g, '');
        if (/^\d+\/\d+$/.test(cleaned)) {
            return cleaned;
        }
        
        // Format tidak valid, kembalikan nilai default
        return '0/0';
    }

    // Tangani perubahan pada input tekanan darah
    $('#td_sebelum_display, #td_sesudah_display').on('input', function() {
        const displayId = $(this).attr('id');
        const hiddenId = displayId.replace('_display', '');
        
        const normalizedValue = normalizeTDClient($(this).val());
        $('#' + hiddenId).val(normalizedValue);
        
        // Validasi format
        if ($(this).val() && !/^\d+\/\d+$/.test($(this).val())) {
            $(this).addClass('is-invalid');
            if ($(this).next('.text-danger').length === 0) {
                $(this).after('<div class="text-danger">Format tekanan darah harus sistolik/diastolik (contoh: 120/80)</div>');
            }
        } else {
            $(this).removeClass('is-invalid');
            $(this).next('.text-danger').remove();
        }
    });

    // Tangani submit form
    $('#harvardForm').submit(function(e) {
        // Normalisasi semua input tekanan darah sebelum submit
        $('#td_sebelum_display').each(function() {
            const normalizedValue = normalizeTDClient($(this).val());
            $('#td_sebelum').val(normalizedValue);
        });
        
        $('#td_sesudah_display').each(function() {
            const normalizedValue = normalizeTDClient($(this).val());
            $('#td_sesudah').val(normalizedValue);
        });
        
        // Debug: Tampilkan nilai yang akan dikirim
        console.log('td_sebelum:', $('#td_sebelum').val());
        console.log('td_sesudah:', $('#td_sesudah').val());
    });

    // Calculate duration in seconds
    function hitungDurasiDetik() {
        var menit = parseInt($('#waktu_tempuh_menit').val()) || 0;
        var detik = parseInt($('#waktu_tempuh_detik').val()) || 0;
        var totalDetik = (menit * 60) + detik;
        
        $('#durasi_detik_display').val(totalDetik + ' detik');
        
        return totalDetik;
    }

    // Auto-calculate duration when time inputs change
    $('#waktu_tempuh_menit, #waktu_tempuh_detik').on('input', function() {
        hitungDurasiDetik();
    });

    // Check URL parameter for tab selection
    var urlParams = new URLSearchParams(window.location.search);
    var tab = urlParams.get('tab');
    if (tab === 'hasil') {
        $('#hasil-tab').tab('show');
    }
    
    // Real-time validation
    function validateRange(value, min, max) {
        const num = parseFloat(value);
        return !isNaN(num) && num >= min && num <= max;
    }
    
    // Real-time validation on input change
    $('#ukuran_bangku').on('input', function() {
        const value = $(this).val();
        if (value && !validateRange(value, 30, 70)) {
            $(this).addClass('is-invalid');
        } else {
            $(this).removeClass('is-invalid');
        }
    });
    
    $('#nadi_awal, #nadi_sesudah').on('input', function() {
        const value = $(this).val();
        if (value && !validateRange(value, 40, 200)) {
            $(this).addClass('is-invalid');
        } else {
            $(this).removeClass('is-invalid');
        }
    });
    
    $('#waktu_tempuh_menit').on('input', function() {
        const value = $(this).val();
        if (value && !validateRange(value, 0, 10)) {
            $(this).addClass('is-invalid');
        } else {
            $(this).removeClass('is-invalid');
        }
    });
    
    $('#waktu_tempuh_detik').on('input', function() {
        const value = $(this).val();
        if (value && !validateRange(value, 0, 59)) {
            $(this).addClass('is-invalid');
        } else {
            $(this).removeClass('is-invalid');
        }
    });
    
    $('#d1, #d2, #d3').on('input', function() {
        const value = $(this).val();
        if (value && !validateRange(value, 0, 200)) {
            $(this).addClass('is-invalid');
        } else {
            $(this).removeClass('is-invalid');
        }
    });
    
    // Kalkulator Modal
    // Salin data dari form utama ke kalkulator saat modal dibuka
    $('#kalkulatorModal').on('show.bs.modal', function() {
        // Ambil data dari form utama
        const waktuMenit = parseInt($('#waktu_tempuh_menit').val()) || 0;
        const waktuDetik = parseInt($('#waktu_tempuh_detik').val()) || 0;
        const totalDetik = (waktuMenit * 60) + waktuDetik;
        
        const d1 = parseInt($('#d1').val()) || 0;
        const d2 = parseInt($('#d2').val()) || 0;
        const d3 = parseInt($('#d3').val()) || 0;
        
        // Isi data ke kalkulator
        $('#kalkulator_waktu_tempuh_detik').val(totalDetik);
        $('#kalkulator_d1').val(d1);
        $('#kalkulator_d2').val(d2);
        $('#kalkulator_d3').val(d3);
        
        // Reset hasil
        $('#hasilKalkulator').hide();
    });
    
    $('#hitungLambat').click(function() {
        const waktu_tempuh_detik = parseInt($('#kalkulator_waktu_tempuh_detik').val()) || 0;
        const d1 = parseInt($('#kalkulator_d1').val()) || 0;
        const d2 = parseInt($('#kalkulator_d2').val()) || 0;
        const d3 = parseInt($('#kalkulator_d3').val()) || 0;
        
        // Validasi input
        if (waktu_tempuh_detik <= 0) {
            alert('Durasi tes harus lebih dari 0 detik');
            return;
        }
        if (d1 <= 0 || d2 <= 0 || d3 <= 0) {
            alert('Untuk metode lambat, semua denyut nadi harus diisi');
            return;
        }
        
        // Hitung Harvard Index (metode lambat)
        const harvard_index = (waktu_tempuh_detik * 100) / (2 * (d1 + d2 + d3));
        
        // Tentukan kategori - DIUBAH KE BAHASA INDONESIA
        let kategori;
        if (harvard_index < 55) kategori = 'Kurang';
        else if (harvard_index <= 64) kategori = 'Cukup';
        else if (harvard_index <= 79) kategori = 'Baik';
        else if (harvard_index >= 80) kategori = 'Sangat Baik';
        else kategori = 'Tidak Terdefinisi';
        
        // Tampilkan hasil
        $('#kalkulator_metode_display').val('Cara Lambat');
        $('#kalkulator_harvard_index_display').val(harvard_index.toFixed(2));
        $('#kalkulator_kategori_display').val(kategori);
        $('#hasilKalkulator').show();
        
        // Simpan hasil untuk digunakan
        $('#kalkulator_metode_display').data('metode', 'lambat');
        $('#kalkulator_harvard_index_display').data('harvard_index', harvard_index.toFixed(2));
        $('#kalkulator_kategori_display').data('kategori', kategori);
    });
    
    $('#hitungCepat').click(function() {
        const waktu_tempuh_detik = parseInt($('#kalkulator_waktu_tempuh_detik').val()) || 0;
        const d1 = parseInt($('#kalkulator_d1').val()) || 0;
        
        // Validasi input
        if (waktu_tempuh_detik <= 0) {
            alert('Durasi tes harus lebih dari 0 detik');
            return;
        }
        if (d1 <= 0) {
            alert('Denyut nadi 1-1.5 menit harus diisi');
            return;
        }
        
        // Hitung Harvard Index (metode cepat)
        const harvard_index = (waktu_tempuh_detik * 100) / (5.5 * d1);
        
        // Tentukan kategori - SUDAH BAHASA INDONESIA
        let kategori;
        if (harvard_index > 96) kategori = 'Sangat Baik';
        else if (harvard_index >= 83) kategori = 'Baik';
        else if (harvard_index >= 68) kategori = 'Cukup';
        else if (harvard_index >= 54) kategori = 'Kurang';
        else kategori = 'Kurang';
        
        // Tampilkan hasil
        $('#kalkulator_metode_display').val('Cara Cepat');
        $('#kalkulator_harvard_index_display').val(harvard_index.toFixed(2));
        $('#kalkulator_kategori_display').val(kategori);
        $('#hasilKalkulator').show();
        
        // Simpan hasil untuk digunakan
        $('#kalkulator_metode_display').data('metode', 'cepat');
        $('#kalkulator_harvard_index_display').data('harvard_index', harvard_index.toFixed(2));
        $('#kalkulator_kategori_display').data('kategori', kategori);
    });
    
    // Gunakan hasil kalkulator
    $('#gunakanHasil').click(function() {
        const metode = $('#kalkulator_metode_display').data('metode');
        const harvard_index = $('#kalkulator_harvard_index_display').data('harvard_index');
        const kategori = $('#kalkulator_kategori_display').data('kategori');
        
        // Transfer hasil ke form utama
        $('#metode_display').val(metode === 'lambat' ? 'Cara Lambat' : 'Cara Cepat');
        $('#harvard_index_display').val(harvard_index);
        $('#kategori_kebugaran_display').val(kategori);
        
        // Set hidden field untuk metode
        $('input[name="metode"]').remove();
        $('#harvardForm').append('<input type="hidden" name="metode" value="' + metode + '">');
        
        // Enable submit button
        $('#submitButton').prop('disabled', false);
        
        // Tutup modal
        $('#kalkulatorModal').modal('hide');
    });
    
    // Reset modal saat ditutup
    $('#kalkulatorModal').on('hidden.bs.modal', function() {
        $('#kalkulatorForm')[0].reset();
        $('#hasilKalkulator').hide();
    });
});
</script>
