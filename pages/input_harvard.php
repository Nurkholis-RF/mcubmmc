<?php
// =============================================================================
// INPUT HASIL HARVARD STEP TEST - SISTEM MCU
// =============================================================================
// WAJIB: Set judul halaman SEBELUM include header
$page_title = "Input Harvard Step Test";

// 1. INISIALISASI & KEAMANAN
// =============================================================================

// Setting keamanan dasar session
ini_set('session.cookie_httponly', 1); // Mencegah XSS
ini_set('session.use_only_cookies', 1); // Hanya gunakan cookies

// Start session
session_start();

// Cek login dan role
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// Ambil data admin
$admin_data = $_SESSION['user'];
$admin_nama = $admin_data['nama'] ?? 'Administrator';

// =============================================================================
// 2. FUNGSI UTILITAS
// =============================================================================

// Fungsi untuk normalisasi format tekanan darah
function normalizeTD($td_value) {
    if (empty($td_value)) {
        return '0/0';
    }
    
    // Hapus spasi ekstra
    $td_value = trim($td_value);
    
    // Jika hanya angka, tambahkan "/0" sebagai diastolik default
    if (is_numeric($td_value)) {
        return $td_value . "/0";
    }
    
    // Jika sudah format lengkap (misal: 120/80), biarkan
    if (preg_match('/^(\d+)\/(\d+)$/', $td_value)) {
        return $td_value;
    }
    
    // Coba ekstrak angka dari string yang mungkin mengandung format lain
    if (preg_match('/(\d+)\s*\/\s*(\d+)/', $td_value, $matches)) {
        return $matches[1] . '/' . $matches[2];
    }
    
    // Jika ada karakter selain angka dan /, coba bersihkan
    $cleaned = preg_replace('/[^\d\/]/', '', $td_value);
    if (preg_match('/^(\d+)\/(\d+)$/', $cleaned)) {
        return $cleaned;
    }
    
    // Format tidak valid
    return false;
}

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
        // Kategori Rumus Cara Lambat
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

// =============================================================================
// 3. INISIALISASI VARIABEL
// =============================================================================

// Initialize notification variables
$sukses_simpan = false;
$error_msg = '';
$hasil_perhitungan = null;

if (isset($_SESSION['sukses'])) {
    $sukses_simpan = true;
    unset($_SESSION['sukses']);
}

if (isset($_SESSION['error'])) {
    $error_msg = $_SESSION['error'];
    unset($_SESSION['error']);
}

// =============================================================================
// 4. PROSES PERHITUNGAN DUA METODE HARVARD STEP TEST
// =============================================================================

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
        $error_msg = implode("<br>", $errors);
    }
}

// =============================================================================
// 5. PROSES FORM SUBMISSION (HASIL HARVARD)
// =============================================================================

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit'])) {
    include '../conf/koneksi.php'; // Include koneksi hanya saat dibutuhkan

    try {
        // Process all fields from form
        $registrasi_mcu_id = $_POST['registrasi_mcu_id'] ?? '';
        $no_rkm_medis = $_POST['no_rkm_medis'] ?? '';
        $tanggal_periksa = $_POST['tanggal_periksa'] ?? date('Y-m-d');
        
        // New fields
        $ukuran_bangku = $_POST['ukuran_bangku'] ?? 0;
        
        // Pemeriksaan Denyut & Tekanan Darah dengan normalisasi
        $td_sebelum = normalizeTD($_POST['td_sebelum'] ?? '0/0');
        $nadi_awal = $_POST['nadi_awal'] ?? 0;
        
        $td_sesudah = normalizeTD($_POST['td_sesudah'] ?? '0/0');
        $nadi_sesudah = $_POST['nadi_sesudah'] ?? 0;
        
        // Validasi format TD
        if (!$td_sebelum || !$td_sesudah) {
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
        
        // Get dokter pemeriksa
        $dokter_nik = $_POST['dokter_nik'] ?? '';
        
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
        
        // Get admin's full name
        $admin_nik = $_SESSION['nik'] ?? '';
        $petugas = $_SESSION['user'] ?? ''; // Default ke username
        
        if (!empty($admin_nik)) {
            $query_admin = $koneksi->prepare("SELECT nama FROM admin WHERE nik = ?");
            $query_admin->bind_param('s', $admin_nik);
            $query_admin->execute();
            $result_admin = $query_admin->get_result();
            if ($result_admin->num_rows > 0) {
                $data_admin = $result_admin->fetch_assoc();
                $petugas = $data_admin['nama'];
            }
        }
        
        // Get dokter's name if selected
        $nama_dokter = '';
        if (!empty($dokter_nik)) {
            $query_dokter = $koneksi->prepare("SELECT nama FROM dokter WHERE nik = ?");
            $query_dokter->bind_param('s', $dokter_nik);
            $query_dokter->execute();
            $result_dokter = $query_dokter->get_result();
            if ($result_dokter->num_rows > 0) {
                $data_dokter = $result_dokter->fetch_assoc();
                $nama_dokter = $data_dokter['nama'];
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

        // If dokter was selected, update the record with dokter information
        if (!empty($dokter_nik)) {
            $update_dokter = $koneksi->prepare("UPDATE harvard_step_test SET petugas = ? WHERE no_rkm_medis = ? AND tanggal_pemeriksaan = ?");
            $update_dokter->bind_param('sss', $nama_dokter, $no_rkm_medis, $tanggal_periksa);
            $update_dokter->execute();
        }

        $_SESSION['sukses'] = 'Data Harvard Step Test berhasil disimpan';
        header("Location: input_harvard.php?tab=hasil");
        exit;

    } catch (Exception $e) {
        $_SESSION['error'] = $e->getMessage();
        error_log("Harvard Test Error: " . $e->getMessage());
    }
}

// =============================================================================
// 6. DATA FETCHING DAN INISIALISASI
// =============================================================================

// Include koneksi untuk data fetching
include '../conf/koneksi.php';

// Get current tab from URL
$current_tab = $_GET['tab'] ?? 'input';

// Get all dokters for dropdown
$dokterList = [];
try {
    $query_dokter = "SELECT nik, nama FROM dokter ORDER BY nama";
    $result_dokter = $koneksi->query($query_dokter);
    if ($result_dokter) {
        while ($row = $result_dokter->fetch_assoc()) {
            $dokterList[] = $row;
        }
    }
} catch (Exception $e) {
    $error_msg .= ' Error fetching dokter data: ' . $e->getMessage();
}

// Parameter filter dengan default 10 data per halaman
$tanggal_mulai = $_GET['tanggal_mulai'] ?? date('Y-m-d', strtotime('-1 month'));
$tanggal_selesai = $_GET['tanggal_selesai'] ?? date('Y-m-d');
$perusahaan_filter = $_GET['perusahaan'] ?? '';
$nama_filter = $_GET['nama'] ?? '';
$no_rkm_filter = $_GET['no_rkm'] ?? '';
$sort_by = $_GET['sort_by'] ?? 'tanggal_pemeriksaan';
$sort_order = $_GET['sort_order'] ?? 'DESC';
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$per_page = isset($_GET['per_page']) ? (int)$_GET['per_page'] : 10; // Default 10 data per halaman
$offset = ($page - 1) * $per_page;

// Validasi sort order
$sort_order = ($sort_order === 'ASC') ? 'ASC' : 'DESC';

// Validasi sort field
$allowed_sort_fields = ['tanggal_pemeriksaan', 'nm_pasien', 'no_rkm_medis', 'perusahaan', 'harvard_index', 'kategori_hasil'];
if (!in_array($sort_by, $allowed_sort_fields)) {
    $sort_by = 'tanggal_pemeriksaan';
}

// Build WHERE conditions for patient list
$where_conditions = [];
$params = [];
$types = '';

if (!empty($tanggal_mulai)) {
    $where_conditions[] = "r.tanggal >= ?";
    $params[] = $tanggal_mulai;
    $types .= 's';
}

if (!empty($tanggal_selesai)) {
    $where_conditions[] = "r.tanggal <= ?";
    $params[] = $tanggal_selesai;
    $types .= 's';
}

if (!empty($perusahaan_filter)) {
    $where_conditions[] = "pr.nama_perusahaan LIKE ?";
    $params[] = "%{$perusahaan_filter}%";
    $types .= 's';
}

if (!empty($nama_filter)) {
    $where_conditions[] = "p.nm_pasien LIKE ?";
    $params[] = "%{$nama_filter}%";
    $types .= 's';
}

if (!empty($no_rkm_filter)) {
    $where_conditions[] = "p.no_rkm_medis LIKE ?";
    $params[] = "%{$no_rkm_filter}%";
    $types .= 's';
}

$where_clause = !empty($where_conditions) ? "WHERE " . implode(" AND ", $where_conditions) : "";

// Get total count for pagination
$count_query = "
    SELECT COUNT(DISTINCT r.id) as total
    FROM registrasi_mcu r
    JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
    LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
    $where_clause
    AND (
        r.paket_id IN (
            SELECT DISTINCT pd.paket_id 
            FROM paket_detail pd
            JOIN tindakan t ON pd.tindakan_id = t.id
            WHERE t.nama_tindakan LIKE '%Harvard%' OR t.nama_tindakan LIKE '%Step Test%'
        )
        OR
        EXISTS (
            SELECT 1 FROM tindakan t
            WHERE FIND_IN_SET(t.id, r.tindakan_ids)
            AND (t.nama_tindakan LIKE '%Harvard%' OR t.nama_tindakan LIKE '%Step Test%')
        )
    )
    AND NOT EXISTS (
        SELECT 1 FROM harvard_step_test h
        WHERE h.no_rkm_medis = r.no_rkm_medis
        AND h.tanggal_pemeriksaan >= r.tanggal
    )
";

$stmt = $koneksi->prepare($count_query);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$total_result = $stmt->get_result();
$total_row = $total_result->fetch_assoc();
$total_records = $total_row['total'];
$total_pages = ceil($total_records / $per_page);

// Get patients who need Harvard examination with filters and pagination
$pasien_list = [];
try {
    $query = "
        SELECT DISTINCT r.id as registrasi_id, r.no_rkm_medis, p.nm_pasien, p.no_ktp,
        p.jk, p.tgl_lahir, TIMESTAMPDIFF(YEAR, p.tgl_lahir, CURDATE()) AS usia,
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan,
        r.paket_id, r.tindakan_ids, r.tanggal
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        $where_clause
        AND (
            r.paket_id IN (
                SELECT DISTINCT pd.paket_id 
                FROM paket_detail pd
                JOIN tindakan t ON pd.tindakan_id = t.id
                WHERE t.nama_tindakan LIKE '%Harvard%' OR t.nama_tindakan LIKE '%Step Test%'
            )
            OR
            EXISTS (
                SELECT 1 FROM tindakan t
                WHERE FIND_IN_SET(t.id, r.tindakan_ids)
                AND (t.nama_tindakan LIKE '%Harvard%' OR t.nama_tindakan LIKE '%Step Test%')
            )
        )
        AND NOT EXISTS (
            SELECT 1 FROM harvard_step_test h
            WHERE h.no_rkm_medis = r.no_rkm_medis
            AND h.tanggal_pemeriksaan >= r.tanggal
        )
        ORDER BY r.tanggal DESC
        LIMIT ? OFFSET ?
    ";
    
    $stmt = $koneksi->prepare($query);
    $param_types = $types . 'ii';
    $param_values = array_merge($params, [$per_page, $offset]);
    $stmt->bind_param($param_types, ...$param_values);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $pasien_list[] = $row;
        }
    }
} catch (Exception $e) {
    $error_msg .= ' Error fetching patient data: ' . $e->getMessage();
}

// Build WHERE conditions for Harvard results
$where_conditions_results = [];
$params_results = [];
$types_results = '';

if (!empty($tanggal_mulai)) {
    $where_conditions_results[] = "h.tanggal_pemeriksaan >= ?";
    $params_results[] = $tanggal_mulai;
    $types_results .= 's';
}

if (!empty($tanggal_selesai)) {
    $where_conditions_results[] = "h.tanggal_pemeriksaan <= ?";
    $params_results[] = $tanggal_selesai;
    $types_results .= 's';
}

if (!empty($perusahaan_filter)) {
    $where_conditions_results[] = "pr.nama_perusahaan LIKE ?";
    $params_results[] = "%{$perusahaan_filter}%";
    $types_results .= 's';
}

if (!empty($nama_filter)) {
    $where_conditions_results[] = "p.nm_pasien LIKE ?";
    $params_results[] = "%{$nama_filter}%";
    $types_results .= 's';
}

if (!empty($no_rkm_filter)) {
    $where_conditions_results[] = "p.no_rkm_medis LIKE ?";
    $params_results[] = "%{$no_rkm_filter}%";
    $types_results .= 's';
}

$where_clause_results = !empty($where_conditions_results) ? "WHERE " . implode(" AND ", $where_conditions_results) : "";

// Get total count for Harvard results pagination
$count_query_results = "
    SELECT COUNT(*) as total
    FROM harvard_step_test h
    JOIN pasien p ON h.no_rkm_medis = p.no_rkm_medis
    JOIN registrasi_mcu rm ON h.no_rkm_medis = rm.no_rkm_medis
    LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
    $where_clause_results
";

$stmt = $koneksi->prepare($count_query_results);
if (!empty($params_results)) {
    $stmt->bind_param($types_results, ...$params_results);
}
$stmt->execute();
$total_result_results = $stmt->get_result();
$total_row_results = $total_result_results->fetch_assoc();
$total_records_results = $total_row_results['total'];
$total_pages_results = ceil($total_records_results / $per_page);

// Get all Harvard results for display with filters and pagination
$hasilHarvard = [];
try {
    $query = "
        SELECT h.*, p.nm_pasien, p.no_ktp, p.jk, p.tgl_lahir, r.tanggal as tanggal_registrasi, 
        r.id as registrasi_mcu_id,
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
        FROM harvard_step_test h 
        JOIN pasien p ON h.no_rkm_medis = p.no_rkm_medis
        JOIN registrasi_mcu r ON h.no_rkm_medis = r.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        $where_clause_results
        ORDER BY h.$sort_by $sort_order
        LIMIT ? OFFSET ?
    ";
    
    $stmt = $koneksi->prepare($query);
    $param_types_results = $types_results . 'ii';
    $param_values_results = array_merge($params_results, [$per_page, $offset]);
    $stmt->bind_param($param_types_results, ...$param_values_results);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result) {
        $hasilHarvard = $result->fetch_all(MYSQLI_ASSOC);
    }
} catch (Exception $e) {
    $error_msg .= ' Error fetching results: ' . $e->getMessage();
}

// Function to build URL with current filter parameters
function build_filter_url($extra_params = []) {
    $current_params = [
        'tanggal_mulai' => $_GET['tanggal_mulai'] ?? date('Y-m-d', strtotime('-1 month')),
        'tanggal_selesai' => $_GET['tanggal_selesai'] ?? date('Y-m-d'),
        'perusahaan' => $_GET['perusahaan'] ?? '',
        'nama' => $_GET['nama'] ?? '',
        'no_rkm' => $_GET['no_rkm'] ?? '',
        'sort_by' => $_GET['sort_by'] ?? 'tanggal_pemeriksaan',
        'sort_order' => $_GET['sort_order'] ?? 'DESC',
        'per_page' => $_GET['per_page'] ?? 10,
        'tab' => $_GET['tab'] ?? 'input' // Include current tab
    ];
    
    $merged_params = array_merge($current_params, $extra_params);
    return '?' . http_build_query($merged_params);
}

// Tutup koneksi
$koneksi->close();

// =============================================================================
// 7. INCLUDE KOMPONEN LAYOUT
// =============================================================================

// WAJIB: Include header SETELAH $page_title
include 'header.php';
?>

<?php
// WAJIB: Sidebar langsung setelah header
include 'sidebar.php';
?>

<!-- Content Wrapper -->
<div id="content-wrapper" class="d-flex flex-column">
    <!-- Main Content -->
    <div id="content">
        <?php
        // WAJIB: Navbar dalam <div id="content">
        include 'navbar.php';
        ?>
        
        <!-- Begin Page Content -->
        <div class="container-fluid">

            <!-- Page Heading -->
            <div class="d-sm-flex align-items-center justify-content-between mb-4">
                <h1 class="h3 mb-0 text-gray-800"><?php echo $page_title; ?></h1>
                <div>
                    <div class="text-muted small"><?php echo date('l, d F Y'); ?></div>
                </div>
            </div>

            <!-- Notification Container -->
            <div class="notification-container">
                <?php if ($error_msg): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <i class="fas fa-exclamation-circle mr-2"></i> <?= htmlspecialchars($error_msg) ?>
                        <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                <?php elseif ($sukses_simpan): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <i class="fas fa-check-circle mr-2"></i> <?= htmlspecialchars($_SESSION['sukses'] ?? 'Operasi berhasil dilakukan') ?>
                        <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                <?php endif; ?>
            </div>

            <!-- TAMPILAN HASIL PERHITUNGAN DUA METODE -->
            <?php if ($hasil_perhitungan): ?>
            <div class="card shadow mb-4">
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

            <!-- Main Filter Card -->
            <div class="card shadow mb-4 main-filter-card">
                <div class="card-body">
                    <form id="mainFilterForm" method="GET" class="form-inline">
                        <input type="hidden" name="tab" value="<?= htmlspecialchars($current_tab) ?>">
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
                        <a href="input_harvard.php" class="btn btn-secondary ml-2"><i class="fas fa-times mr-1"></i> Reset</a>
                    </form>
                </div>
            </div>

            <!-- Main Content -->
            <div class="row">
                <div class="col-lg-12">
                    <div class="card shadow mb-4">
                        <div class="card-header py-3 bg-primary text-white">
                            <h6 class="m-0 font-weight-bold"><i class="fas fa-running mr-2"></i>Harvard Step Test</h6>
                        </div>
                        <div class="card-body">
                            <!-- Tab Navigation -->
                            <ul class="nav nav-tabs mb-4" id="myTab" role="tablist">
                                <li class="nav-item">
                                    <a class="nav-link <?php echo ($current_tab == 'input') ? 'active' : ''; ?>" id="input-tab" data-toggle="tab" href="#input" role="tab">
                                        <i class="fas fa-edit mr-1"></i> Form Input
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link <?php echo ($current_tab == 'hasil') ? 'active' : ''; ?>" id="hasil-tab" data-toggle="tab" href="#hasil" role="tab">
                                        <i class="fas fa-list mr-1"></i> Hasil
                                    </a>
                                </li>
                            </ul>

                            <!-- Tab Content -->
                            <div class="tab-content" id="myTabContent">
                                <!-- Form Input Tab -->
                                <div class="tab-pane fade <?php echo ($current_tab == 'input') ? 'show active' : ''; ?>" id="input" role="tabpanel">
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
                                                <?php if (empty($pasien_list)): ?>
                                                    <div class="alert alert-warning">
                                                        <i class="fas fa-info-circle mr-2"></i>
                                                        Tidak ada pasien yang memiliki permintaan Harvard Step Test atau semua pasien sudah diperiksa.
                                                    </div>
                                                <?php else: ?>
                                                    <div class="alert alert-info">
                                                        <i class="fas fa-info-circle mr-2"></i>
                                                        Silakan pilih pasien yang akan diinput Harvard Step Test dengan mencentang pada nama pasien.
                                                    </div>
                                                    <div class="pasien-table-container">
                                                        <table class="table table-hover table-striped">
                                                            <thead>
                                                                <tr>
                                                                    <th class="text-center">Pilih</th>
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
                                                                <?php foreach ($pasien_list as $p): ?>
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
                                                    
                                                    <!-- Pagination for patient list -->
                                                    <?php if ($total_pages > 1): ?>
                                                    <div class="pagination-container">
                                                        <div class="pagination-info">
                                                            Menampilkan <?= count($pasien_list) ?> dari <?= $total_records ?> data
                                                        </div>
                                                        <nav aria-label="Page navigation">
                                                            <ul class="pagination">
                                                                <?php if ($page > 1): ?>
                                                                <li class="page-item">
                                                                    <a class="page-link" href="<?= build_filter_url(['page' => $page - 1, 'tab' => 'input']) ?>" aria-label="Previous">
                                                                        <span aria-hidden="true">&laquo;</span>
                                                                    </a>
                                                                </li>
                                                                <?php endif; ?>
                                                                
                                                                <?php
                                                                $max_links = 5;
                                                                $start = max(1, $page - floor($max_links / 2));
                                                                $end = min($total_pages, $start + $max_links - 1);
                                                                
                                                                if ($start > 1) {
                                                                    echo '<li class="page-item"><a class="page-link" href="' . build_filter_url(['page' => 1, 'tab' => 'input']) . '">1</a></li>';
                                                                    if ($start > 2) {
                                                                        echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                                                                    }
                                                                }
                                                                
                                                                for ($i = $start; $i <= $end; $i++) {
                                                                    $active_class = $i == $page ? 'active' : '';
                                                                    echo '<li class="page-item ' . $active_class . '"><a class="page-link" href="' . build_filter_url(['page' => $i, 'tab' => 'input']) . '">' . $i . '</a></li>';
                                                                }
                                                                
                                                                if ($end < $total_pages) {
                                                                    if ($end < $total_pages - 1) {
                                                                        echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                                                                    }
                                                                    echo '<li class="page-item"><a class="page-link" href="' . build_filter_url(['page' => $total_pages, 'tab' => 'input']) . '">' . $total_pages . '</a></li>';
                                                                }
                                                                ?>
                                                                
                                                                <?php if ($page < $total_pages): ?>
                                                                <li class="page-item">
                                                                    <a class="page-link" href="<?= build_filter_url(['page' => $page + 1, 'tab' => 'input']) ?>" aria-label="Next">
                                                                        <span aria-hidden="true">&raquo;</span>
                                                                    </a>
                                                                </li>
                                                                <?php endif; ?>
                                                            </ul>
                                                        </nav>
                                                    </div>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                            </div>
                                        </div>

                                        <?php if (!empty($pasien_list)): ?>
                                        <div class="card shadow mb-4">
                                            <div class="card-header py-3">
                                                <h6 class="m-0 font-weight-bold text-primary">
                                                    <i class="fas fa-clipboard-list mr-1"></i> Form Harvard Step Test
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
                                                    <h5>DOKTER PEMERIKSA</h5>
                                                    <div class="row">
                                                        <div class="col-md-6">
                                                            <div class="form-group">
                                                                <label>Dokter Pemeriksa</label>
                                                                <select name="dokter_nik" id="dokter_nik" class="form-control">
                                                                    <option value="">-- Pilih Dokter --</option>
                                                                    <?php foreach ($dokterList as $dokter): ?>
                                                                    <option value="<?= $dokter['nik'] ?>"><?= htmlspecialchars($dokter['nama']) ?></option>
                                                                    <?php endforeach; ?>
                                                                </select>
                                                                <small class="form-text text-muted">Pilih dokter yang melakukan pemeriksaan</small>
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

                                <!-- Hasil Tab -->
                                <div class="tab-pane fade <?php echo ($current_tab == 'hasil') ? 'show active' : ''; ?>" id="hasil" role="tabpanel">
                                    <div class="card shadow mb-4">
                                        <div class="card-header py-3 d-flex justify-content-between align-items-center">
                                            <h6 class="m-0 font-weight-bold text-primary">Data Hasil Harvard Step Test</h6>
                                            <div>
                                                <a href="input_harvard.php" class="btn btn-sm btn-primary">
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
                                                            <td class="text-center action-buttons">
                                                                <button class="btn btn-sm btn-info btn-detail" data-id="<?= $row['id'] ?>">
                                                                    <i class="fas fa-eye"></i>
                                                                </button>
                                                                <a href="edit_hapus_harvard.php?edit_id=<?= $row['id'] ?>" class="btn btn-sm btn-warning">
                                                                    <i class="fas fa-edit"></i>
                                                                </a>
                                                                <a href="#" class="btn btn-sm btn-danger confirm-delete" 
                                                                   data-name="<?= htmlspecialchars($row['nm_pasien']) ?>"
                                                                   data-href="edit_hapus_harvard.php?delete_id=<?= $row['id'] ?>">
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
                                            
                                            <!-- Pagination for results -->
                                            <?php if ($total_pages_results > 1): ?>
                                            <div class="pagination-container">
                                                <div class="pagination-info">
                                                    Menampilkan <?= count($hasilHarvard) ?> dari <?= $total_records_results ?> data
                                                </div>
                                                <nav aria-label="Page navigation">
                                                    <ul class="pagination">
                                                        <?php if ($page > 1): ?>
                                                        <li class="page-item">
                                                            <a class="page-link" href="<?= build_filter_url(['page' => $page - 1, 'tab' => 'hasil']) ?>" aria-label="Previous">
                                                                <span aria-hidden="true">&laquo;</span>
                                                            </a>
                                                        </li>
                                                        <?php endif; ?>
                                                        
                                                        <?php
                                                        $max_links = 5;
                                                        $start = max(1, $page - floor($max_links / 2));
                                                        $end = min($total_pages_results, $start + $max_links - 1);
                                                        
                                                        if ($start > 1) {
                                                            echo '<li class="page-item"><a class="page-link" href="' . build_filter_url(['page' => 1, 'tab' => 'hasil']) . '">1</a></li>';
                                                            if ($start > 2) {
                                                                echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                                                            }
                                                        }
                                                        
                                                        for ($i = $start; $i <= $end; $i++) {
                                                            $active_class = $i == $page ? 'active' : '';
                                                            echo '<li class="page-item ' . $active_class . '"><a class="page-link" href="' . build_filter_url(['page' => $i, 'tab' => 'hasil']) . '">' . $i . '</a></li>';
                                                        }
                                                        
                                                        if ($end < $total_pages_results) {
                                                            if ($end < $total_pages_results - 1) {
                                                                echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                                                            }
                                                            echo '<li class="page-item"><a class="page-link" href="' . build_filter_url(['page' => $total_pages_results, 'tab' => 'hasil']) . '">' . $total_pages_results . '</a></li>';
                                                        }
                                                        ?>
                                                        
                                                        <?php if ($page < $total_pages_results): ?>
                                                        <li class="page-item">
                                                            <a class="page-link" href="<?= build_filter_url(['page' => $page + 1, 'tab' => 'hasil']) ?>" aria-label="Next">
                                                                <span aria-hidden="true">&raquo;</span>
                                                            </a>
                                                        </li>
                                                        <?php endif; ?>
                                                    </ul>
                                                </nav>
                                            </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

        </div>
        <!-- /.container-fluid -->

        <?php
        // WAJIB: Footer dalam <div id="content">
        include 'footer.php';
        ?>
    </div>
    <!-- End of Main Content -->
</div>
<!-- End of Content Wrapper -->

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
                            * Catat denyut nadi selama 30 detik pada menit-menim pemulihan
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

<!-- Custom CSS -->
<style>
.company-column { 
    max-width: 150px; 
    white-space: nowrap; 
    overflow: hidden; 
    text-overflow: ellipsis; 
}
.btn-action { margin-right: 5px; }
.form-section { 
    margin-bottom: 30px; 
    border-bottom: 1px solid #eee; 
    padding-bottom: 20px; 
}
.form-section h5 { 
    color: #4e73df; 
    margin-bottom: 20px; 
}
.form-group label { font-weight: 600; }
.main-filter-card {
    background-color: #f8f9fc;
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
.btn-method {
    width: 220px;
    margin: 5px;
}
.pasien-table-container {
    max-height: 600px;
    overflow-y: auto;
    border: 1px solid #dee2e6;
    border-radius: 0.35rem;
}
.pasien-table-container::-webkit-scrollbar {
    width: 8px;
}
.pasien-table-container::-webkit-scrollbar-track {
    background: #f1f1f1;
    border-radius: 10px;
}
.pasien-table-container::-webkit-scrollbar-thumb {
    background: #888;
    border-radius: 10px;
}
.pasien-table-container::-webkit-scrollbar-thumb:hover {
    background: #555;
}
.pasien-table-container table {
    margin-bottom: 0;
}
.pasien-table-container thead th {
    position: sticky;
    top: 0;
    background-color: #f8f9fa;
    z-index: 10;
}
.filter-section {
    background-color: #f8f9fc;
    border-radius: 0.35rem;
    padding: 1.5rem;
    margin-bottom: 1.5rem;
    box-shadow: 0 0.15rem 1.75rem 0 rgba(58, 59, 69, 0.15);
}
.filter-section .form-group {
    margin-bottom: 1rem;
}
.filter-section .form-group label {
    font-weight: 600;
    color: #5a5c69;
}
.pagination-container {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-top: 1rem;
}
.pagination-info {
    color: #5a5c69;
}
.pagination {
    margin-bottom: 0;
}
.sortable {
    cursor: pointer;
    position: relative;
    padding-right: 20px !important;
}
.sortable:hover {
    background-color: #f1f1f1;
}
.selected-row {
    background-color: #e3f2fd !important;
}
.card {
    border: none;
    box-shadow: 0 0.15rem 1.75rem 0 rgba(58, 59, 69, 0.15);
    transition: all 0.3s;
}
.card:hover {
    box-shadow: 0 0.25rem 2rem 0 rgba(58, 59, 69, 0.2);
}
.nav-tabs {
    border-bottom: 2px solid #e3e6f0;
}
.nav-tabs .nav-link {
    color: #858796;
    font-weight: 600;
    border: none;
    border-bottom: 3px solid transparent;
    transition: all 0.3s;
}
.nav-tabs .nav-link:hover {
    color: #5a5c69;
    border-bottom: 3px solid #dddfeb;
}
.nav-tabs .nav-link.active {
    color: #4e73df;
    background-color: transparent;
    border-bottom: 3px solid #4e73df;
}
.btn {
    transition: all 0.3s;
}
.btn:hover {
    transform: translateY(-2px);
}
.table-hover tbody tr:hover {
    background-color: rgba(78, 115, 223, 0.05);
}
.action-buttons .btn {
    margin-right: 5px;
}
.action-buttons .btn:last-child {
    margin-right: 0;
}
</style>

<!-- Custom JavaScript -->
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
        
        // Enable submit button
        $('#submitButton').prop('disabled', false);
        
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
        
        // Tentukan kategori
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
        
        // Tentukan kategori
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
</body>
</html>
