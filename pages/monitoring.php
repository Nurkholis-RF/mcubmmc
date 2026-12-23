<?php
// =============================================================================
// MONITORING PEMERIKSAAN MCU - ROLE ADMIN (ALL COMPANIES & ALL 14 EXAM CATEGORIES)
// =============================================================================

// 1. INISIALISASI & KEAMANAN
// =============================================================================
session_start();

// Cek login dan role admin
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

$username = $_SESSION['user'] ?? 'Administrator';
$title = "Monitoring Pemeriksaan MCU (Admin)";

// =============================================================================
// 2. KONEKSI DATABASE
// =============================================================================
include '../conf/koneksi.php';

// =============================================================================
// 3. HANDLE FORM PENCARIAN DAN FILTER
// =============================================================================
$search = isset($_GET['search']) ? $koneksi->real_escape_string(trim($_GET['search'])) : '';
$filter_company = isset($_GET['filter_company']) ? $_GET['filter_company'] : '';
$filter_tanggal = isset($_GET['filter_tanggal']) ? $_GET['filter_tanggal'] : '';
$filter_bulan = isset($_GET['filter_bulan']) ? (int)$_GET['filter_bulan'] : 0;
$filter_tahun = isset($_GET['filter_tahun']) ? (int)$_GET['filter_tahun'] : 0;
$filter_resume = isset($_GET['filter_resume']) ? $_GET['filter_resume'] : ''; // Filter baru untuk status resume

// Check for export requests
$export_type = isset($_GET['export']) ? $_GET['export'] : '';

// Pagination settings
$per_page = 15;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($page < 1) $page = 1;
$offset = ($page - 1) * $per_page;

// =============================================================================
// 4. GET LIST PERUSAHAAN UNTUK FILTER
// =============================================================================
$companies = [];
$company_query = "SELECT kode_perusahaan, nama_perusahaan FROM perusahaan ORDER BY nama_perusahaan";
$company_result = $koneksi->query($company_query);
if ($company_result) {
    while ($company = $company_result->fetch_assoc()) {
        $companies[] = $company;
    }
}

// =============================================================================
// 5. BUILD WHERE CLAUSE (Digunakan untuk query data dan export)
// =============================================================================
$where_clauses = ["1=1"];
$params = [];
$types = "";

if (!empty($search)) {
    $where_clauses[] = "(r.no_rkm_medis LIKE ? OR p.nm_pasien LIKE ? OR p.no_ktp LIKE ? OR pr.nama_perusahaan LIKE ?)";
    $searchParam = "%" . $search . "%";
    $params[] = $searchParam;
    $params[] = $searchParam;
    $params[] = $searchParam;
    $params[] = $searchParam;
    $types .= "ssss";
}

if (!empty($filter_company)) {
    $where_clauses[] = "r.kode_perusahaan = ?";
    $params[] = $filter_company;
    $types .= "s";
}

if (!empty($filter_tanggal)) {
    $where_clauses[] = "DATE(r.tanggal) = ?";
    $params[] = $filter_tanggal;
    $types .= "s";
}
if ($filter_bulan > 0 && $filter_bulan <= 12) {
    $where_clauses[] = "MONTH(r.tanggal) = ?";
    $params[] = $filter_bulan;
    $types .= "i";
}
if ($filter_tahun > 0) {
    $where_clauses[] = "YEAR(r.tanggal) = ?";
    $params[] = $filter_tahun;
    $types .= "i";
}

$where_sql = implode(" AND ", $where_clauses);

// =============================================================================
// 6. FUNGSI UNTUK GET DATA EXPORT (SEMUA DATA TANPA PAGINATION)
// =============================================================================

/**
 * Fungsi untuk mendapatkan semua data pasien berdasarkan filter (untuk export)
 */
function getAllEmployeesForExport($koneksi, $where_sql, $params, $types) {
    $employees = [];
    
    $query = "SELECT 
                r.id as registrasi_id,
                r.no_rkm_medis,
                r.tanggal,
                r.paket_id,
                r.tindakan_ids,
                r.kode_perusahaan,
                p.nm_pasien,
                p.no_ktp AS nik,
                p.jk,
                p.tgl_lahir,
                p.tmp_lahir,
                p.alamat,
                p.stts_nikah,
                p.pekerjaan,
                p.no_tlp,
                pr.nama_perusahaan
              FROM registrasi_mcu r
              JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
              LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
              WHERE {$where_sql}
              GROUP BY r.no_rkm_medis, r.id
              ORDER BY r.tanggal DESC, p.nm_pasien ASC";
    
    $stmt = $koneksi->prepare($query);
    if ($stmt) {
        if (!empty($params)) {
            $stmt->bind_param($types, ...$params);
        }
        if ($stmt->execute()) {
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $row['tindakan_diikuti'] = getPatientProcedures($koneksi, $row['registrasi_id'], $row['paket_id'], $row['tindakan_ids']);
                $employees[] = $row;
            }
        }
        $stmt->close();
    }
    
    return $employees;
}

// =============================================================================
// 7. GET EMPLOYEE DATA (UNTUK PAGINATION)
// =============================================================================
$employees = [];

// --- Get total count ---
$count_query = "SELECT COUNT(DISTINCT r.no_rkm_medis) as total_rows
                FROM registrasi_mcu r
                JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
                LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
                WHERE {$where_sql}";

$stmt_count = $koneksi->prepare($count_query);
if ($stmt_count) {
    if (!empty($params)) {
        $stmt_count->bind_param($types, ...$params);
    }
    $stmt_count->execute();
    $result_count = $stmt_count->get_result();
    $total_rows = 0;
    if ($result_count && $row_count = $result_count->fetch_assoc()) {
        $total_rows = $row_count['total_rows'];
    }
    $stmt_count->close();
} else {
    error_log("Error preparing total count query: " . $koneksi->error);
    $total_rows = 0;
}

$total_pages = ceil($total_rows / $per_page);

// --- Main data query dengan pagination ---
$query = "SELECT 
            r.id as registrasi_id,
            r.no_rkm_medis,
            r.tanggal,
            r.paket_id,
            r.tindakan_ids,
            r.kode_perusahaan,
            p.nm_pasien,
            p.no_ktp AS nik,
            p.jk,
            p.tgl_lahir,
            p.tmp_lahir,
            p.alamat,
            p.stts_nikah,
            p.pekerjaan,
            p.no_tlp,
            pr.nama_perusahaan
          FROM registrasi_mcu r
          JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
          LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
          WHERE {$where_sql}
          GROUP BY r.no_rkm_medis, r.id
          ORDER BY r.tanggal DESC, p.nm_pasien ASC
          LIMIT ? OFFSET ?";

$main_params = array_merge($params, [$per_page, $offset]);
$main_types = $types . "ii";

$stmt = $koneksi->prepare($query);
if ($stmt) {
    if (!empty($main_params)) {
        $stmt->bind_param($main_types, ...$main_params);
    }
    if ($stmt->execute()) {
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $row['tindakan_diikuti'] = getPatientProcedures($koneksi, $row['registrasi_id'], $row['paket_id'], $row['tindakan_ids']);
            $employees[] = $row;
        }
    } else {
        error_log("Error executing employee query: " . $stmt->error);
    }
    $stmt->close();
} else {
    error_log("Error preparing employee query: " . $koneksi->error);
}

// =============================================================================
// 8. HELPER FUNCTIONS
// =============================================================================

/**
 * Fungsi untuk mendapatkan daftar tindakan spesifik yang diikuti pasien
 */
function getPatientProcedures($koneksi, $registrasiId, $paketId, $tindakanIds) {
    $procedures = [];
    
    if (!empty($paketId)) {
        $query = "SELECT t.id, t.nama_tindakan, t.kategori
                  FROM paket_detail pd
                  JOIN tindakan t ON pd.tindakan_id = t.id
                  WHERE pd.paket_id = ? AND t.status = 'Aktif'
                  ORDER BY t.kategori, t.nama_tindakan";
        
        $stmt = $koneksi->prepare($query);
        if ($stmt) {
            $stmt->bind_param("i", $paketId);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $procedures[] = $row;
            }
            $stmt->close();
        }
    }
    
    if (!empty($tindakanIds)) {
        $idsArray = explode(',', $tindakanIds);
        $valid_ids = array_filter($idsArray, 'is_numeric');
        
        if (!empty($valid_ids)) {
            $placeholders = implode(',', array_fill(0, count($valid_ids), '?'));
            $query = "SELECT id, nama_tindakan, kategori
                      FROM tindakan 
                      WHERE id IN ($placeholders) AND status = 'Aktif'
                      ORDER BY kategori, nama_tindakan";
            
            $stmt = $koneksi->prepare($query);
            if ($stmt) {
                $types = str_repeat('i', count($valid_ids));
                $stmt->bind_param($types, ...$valid_ids);
                $stmt->execute();
                $result = $stmt->get_result();
                while ($row = $result->fetch_assoc()) {
                    $exists = false;
                    foreach ($procedures as $proc) {
                        if ($proc['id'] == $row['id']) {
                            $exists = true;
                            break;
                        }
                    }
                    if (!$exists) {
                        $procedures[] = $row;
                    }
                }
                $stmt->close();
            }
        }
    }
    
    return $procedures;
}

/**
 * Fungsi untuk memeriksa apakah hasil pemeriksaan radiologi sudah ada
 */
function checkRadiologyResults($koneksi, $registrasiId, $tindakanList) {
    $registrasiId_int = intval($registrasiId);
    $radiology_procedures = [];
    foreach ($tindakanList as $tindakan) {
        $kategori_lower = strtolower(trim($tindakan['kategori']));
        if (strpos($kategori_lower, 'radiologi') !== false || 
            strpos($kategori_lower, 'rontgen') !== false ||
            strpos($kategori_lower, 'usg') !== false ||
            strpos($kategori_lower, 'x-ray') !== false) {
            $radiology_procedures[] = $tindakan;
        }
    }
    
    if (empty($radiology_procedures)) {
        return ['all_completed' => false, 'completed_count' => 0, 'total_count' => 0, 'details' => []];
    }
    
    $completed_count = 0;
    $details = [];
    
    foreach ($radiology_procedures as $procedure) {
        $tindakan_id_int = intval($procedure['id']);
        $query = "SELECT COUNT(*) as count, jenis_pemeriksaan 
                  FROM radiologi 
                  WHERE registrasi_mcu_id = {$registrasiId_int} AND tindakan_id = {$tindakan_id_int}";
        $result = $koneksi->query($query);
        if ($result) {
            $row = $result->fetch_assoc();
            $has_result = $row['count'] > 0;
            $details[] = [
                'nama_tindakan' => $procedure['nama_tindakan'],
                'jenis_pemeriksaan' => $row['jenis_pemeriksaan'] ?? '',
                'has_result' => $has_result
            ];
            if ($has_result) {
                $completed_count++;
            }
        }
    }
    
    $total_count = count($radiology_procedures);
    return [
        'all_completed' => ($completed_count == $total_count && $total_count > 0),
        'completed_count' => $completed_count,
        'total_count' => $total_count,
        'details' => $details
    ];
}

/**
 * Fungsi untuk memeriksa apakah hasil pemeriksaan spesifik sudah ada
 */
function checkSpecificExamResult($koneksi, $registrasiId, $no_rkm_medis, $tindakan_id, $kategori) {
    $kategori_lower = strtolower(trim($kategori));
    $no_rkm_medis_esc = $koneksi->real_escape_string($no_rkm_medis);
    $registrasiId_int = intval($registrasiId);
    $tindakan_id_int = intval($tindakan_id);
    
    $category_mapping = [
        'pemeriksaan fisik' => 'soap',
        'laboratorium' => 'hasil_laboratorium',
        'radiologi' => 'radiologi',
        'ekg' => 'ekg',
        'spirometri' => 'spirometri',
        'audiometri' => 'audiometri',
        'treadmill' => 'treadmill',
        'treadmil' => 'treadmill',
        'napfa test' => 'napfa_results',
        'napfa' => 'napfa_results',
        'harvard test' => 'harvard_step_test',
        'harvard' => 'harvard_step_test',
        'srq 20' => 'srq20',
        'srq20' => 'srq20',
        'srq 29' => 'srq29',
        'srq29' => 'srq29',
        'jakarta cardiovascular score' => 'cardiovascular_scores',
        'jcs' => 'cardiovascular_scores',
        'cardiovascular' => 'cardiovascular_scores',
        'sdsk' => 'sdsk',
        'stress kerja' => 'sdsk',
        'resume medis' => 'resume_medis',
        'resume' => 'resume_medis'
    ];
    
    $table_name = null;
    foreach ($category_mapping as $key => $table) {
        if (strpos($kategori_lower, $key) !== false || $kategori_lower == $key) {
            $table_name = $table;
            break;
        }
    }
    
    if (!$table_name) return false;
    
    $query = "";
    switch ($table_name) {
        case 'soap':
        case 'ekg':
        case 'spirometri':
        case 'audiometri':
        case 'treadmill':
        case 'napfa_results':
        case 'harvard_step_test':
        case 'srq20':
        case 'srq29':
        case 'cardiovascular_scores':
        case 'sdsk':
            $query = "SELECT COUNT(*) as count FROM {$table_name} WHERE registrasi_mcu_id = {$registrasiId_int}";
            break;
        case 'hasil_laboratorium':
            $query = "SELECT COUNT(*) as count FROM {$table_name} WHERE no_rekam_medis = '{$no_rkm_medis_esc}' AND registrasi_mcu_id = {$registrasiId_int}";
            break;
        case 'radiologi':
            $query = "SELECT COUNT(*) as count FROM {$table_name} WHERE registrasi_mcu_id = {$registrasiId_int} AND tindakan_id = {$tindakan_id_int}";
            break;
        case 'resume_medis':
            $query = "SELECT COUNT(*) as count FROM resume_medis WHERE registrasi_mcu_id = {$registrasiId_int}";
            break;
        default:
            return false;
    }
    
    $result = $koneksi->query($query);
    if ($result) {
        $row = $result->fetch_assoc();
        return $row['count'] > 0;
    }
    return false;
}

/**
 * Fungsi untuk cek Resume Medis dengan 3 kondisi
 */
function checkResumeStatus($koneksi, $registrasiId) {
    $registrasiId_int = intval($registrasiId);
    $query = "SELECT anjuran FROM resume_medis WHERE registrasi_mcu_id = {$registrasiId_int}";
    $result = $koneksi->query($query);
    
    if ($result && $result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $anjuran = $row['anjuran'];
        if (is_null($anjuran) || trim($anjuran) === '') {
            return 'verifikasi';
        } else {
            return 'sudah';
        }
    } else {
        return 'belum';
    }
}

/**
 * Helper function untuk mendapatkan badge status
 */
function getStatusBadge($koneksi, $registrasiId, $noRkmMedis, $tindakanList, $targetKategori) {
    $targetKategori_lower = strtolower(trim($targetKategori));
    
    if ($targetKategori_lower == 'resume medis' || $targetKategori_lower == 'resume') {
        $resume_status = checkResumeStatus($koneksi, $registrasiId);
        if ($resume_status === 'belum') {
            return '<span class="badge badge-danger font-weight-bold"><i class="fas fa-times mr-1"></i> Belum</span>';
        } elseif ($resume_status === 'verifikasi') {
            return '<span class="badge badge-warning font-weight-bold"><i class="fas fa-clock mr-1"></i> Menunggu verifikasi</span>';
        } elseif ($resume_status === 'sudah') {
            return '<span class="badge badge-success font-weight-bold"><i class="fas fa-check mr-1"></i> Sudah</span>';
        }
    }
    
    if ($targetKategori_lower == 'radiologi' || $targetKategori_lower == 'rad') {
        $radiology_status = checkRadiologyResults($koneksi, $registrasiId, $tindakanList);
        if ($radiology_status['total_count'] == 0) {
            return '<span class="badge badge-secondary font-weight-bold"><i class="fas fa-minus mr-1"></i> -</span>';
        }
        if ($radiology_status['all_completed']) {
            return '<span class="badge badge-success font-weight-bold"><i class="fas fa-check mr-1"></i> Sudah <span class="badge badge-light ml-1">'.$radiology_status['completed_count'].'/'.$radiology_status['total_count'].'</span></span>';
        } else {
            return '<span class="badge badge-danger font-weight-bold"><i class="fas fa-clock mr-1"></i> Belum <span class="badge badge-light ml-1">'.$radiology_status['completed_count'].'/'.$radiology_status['total_count'].'</span></span>';
        }
    }
    
    $found = false;
    foreach ($tindakanList as $tindakan) {
        $kategori_lower = strtolower(trim($tindakan['kategori']));
        if (strpos($kategori_lower, $targetKategori_lower) !== false || strpos($targetKategori_lower, $kategori_lower) !== false) {
            $found = true;
            if (strpos($kategori_lower, 'radiologi') !== false) {
                continue;
            }
            if (checkSpecificExamResult($koneksi, $registrasiId, $noRkmMedis, $tindakan['id'], $tindakan['kategori'])) {
                return '<span class="badge badge-success font-weight-bold"><i class="fas fa-check mr-1"></i> Sudah</span>';
            } else {
                return '<span class="badge badge-danger font-weight-bold"><i class="fas fa-clock mr-1"></i> Belum</span>';
            }
        }
    }
    
    if ($found) {
        return '<span class="badge badge-danger font-weight-bold"><i class="fas fa-clock mr-1"></i> Belum</span>';
    }
    return '<span class="badge badge-secondary font-weight-bold"><i class="fas fa-minus mr-1"></i> -</span>';
}

/**
 * Helper function untuk mendapatkan teks status export (tanpa HTML)
 */
function getStatusText($koneksi, $registrasiId, $noRkmMedis, $tindakanList, $kategori) {
    $targetKategori_lower = strtolower(trim($kategori));
    
    if ($targetKategori_lower == 'resume medis' || $targetKategori_lower == 'resume') {
        $resume_status = checkResumeStatus($koneksi, $registrasiId);
        if ($resume_status === 'belum') return 'Belum';
        elseif ($resume_status === 'verifikasi') return 'Menunggu verifikasi';
        elseif ($resume_status === 'sudah') return 'Sudah';
    }
    
    if ($targetKategori_lower == 'radiologi' || $targetKategori_lower == 'rad') {
        $radiology_status = checkRadiologyResults($koneksi, $registrasiId, $tindakanList);
        if ($radiology_status['total_count'] == 0) return '-';
        if ($radiology_status['all_completed']) {
            return 'Sudah ('.$radiology_status['completed_count'].'/'.$radiology_status['total_count'].')';
        } else {
            return 'Belum ('.$radiology_status['completed_count'].'/'.$radiology_status['total_count'].')';
        }
    }
    
    $found = false;
    foreach ($tindakanList as $tindakan) {
        $kategori_lower = strtolower(trim($tindakan['kategori']));
        if (strpos($kategori_lower, $targetKategori_lower) !== false || strpos($targetKategori_lower, $kategori_lower) !== false) {
            $found = true;
            if (strpos($kategori_lower, 'radiologi') !== false) continue;
            if (checkSpecificExamResult($koneksi, $registrasiId, $noRkmMedis, $tindakan['id'], $tindakan['kategori'])) {
                return 'Sudah';
            } else {
                return 'Belum';
            }
        }
    }
    return $found ? 'Belum' : '-';
}

/**
 * Fungsi untuk memfilter data berdasarkan status resume
 */
function filterByResumeStatus($koneksi, $employees, $filter_resume) {
    if (empty($filter_resume) || empty($employees)) return $employees;
    $filtered = [];
    foreach ($employees as $employee) {
        $resume_status = checkResumeStatus($koneksi, $employee['registrasi_id']);
        if ($filter_resume === 'belum' && $resume_status === 'belum') {
            $filtered[] = $employee;
        } elseif ($filter_resume === 'verifikasi' && $resume_status === 'verifikasi') {
            $filtered[] = $employee;
        } elseif ($filter_resume === 'sudah' && $resume_status === 'sudah') {
            $filtered[] = $employee;
        } elseif ($filter_resume === 'all') {
            $filtered[] = $employee;
        }
    }
    return $filtered;
}

// =============================================================================
// 9. FILTER DATA BERDASARKAN STATUS RESUME
// =============================================================================
$filtered_employees = filterByResumeStatus($koneksi, $employees, $filter_resume);
$filtered_count = count($filtered_employees);

// =============================================================================
// 10. FUNGSI UNTUK GET DATA LABORATORIUM (UNTUK EXPORT)
// =============================================================================

/**
 * Fungsi untuk mendapatkan data laboratorium detail
 */
function getLaboratoriumDetail($koneksi, $registrasi_id) {
    $query = "
        SELECT 
            hj.jenis_pemeriksaan,
            hd.parameter,
            hd.nilai
        FROM hasil_laboratorium h
        JOIN hasil_laboratorium_jenis hj ON h.id = hj.hasil_id
        JOIN hasil_laboratorium_detail hd ON hj.id = hd.hasil_jenis_id
        WHERE h.registrasi_mcu_id = ?
    ";
    
    $stmt = $koneksi->prepare($query);
    if (!$stmt) return [];
    $stmt->bind_param("i", $registrasi_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = [];
    while ($row = $result->fetch_assoc()) {
        $data[] = $row;
    }
    $stmt->close();
    return $data;
}

/**
 * Fungsi untuk mapping data laboratorium
 */
function mapLaboratoriumValues($lab_details) {
    $values = [];
    foreach ($lab_details as $detail) {
        $key = strtolower(trim($detail['jenis_pemeriksaan'] . '_' . $detail['parameter']));
        $values[$key] = $detail['nilai'];
        $param_key = strtolower(trim($detail['parameter']));
        if (!isset($values[$param_key])) {
            $values[$param_key] = $detail['nilai'];
        }
    }
    return $values;
}

// =============================================================================
// 11. EXPORT HANDLERS - EXPORT SEMUA DATA SESUAI FILTER
// =============================================================================

if ($export_type === 'excel') {
    require_once '../vendor/autoload.php';
    
    // Ambil SEMUA data berdasarkan filter (tanpa pagination)
    $all_employees = getAllEmployeesForExport($koneksi, $where_sql, $params, $types);
    
    // Filter berdasarkan status resume jika ada
    if (!empty($filter_resume) && $filter_resume !== 'all') {
        $all_employees = filterByResumeStatus($koneksi, $all_employees, $filter_resume);
    }
    
    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->getPageSetup()->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE);
    $sheet->getPageSetup()->setPaperSize(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A4);
    $sheet->getPageSetup()->setFitToWidth(1);
    $sheet->getPageSetup()->setFitToHeight(0);
    
    $spreadsheet->getProperties()->setCreator("MCU System")->setTitle("Data Monitoring Pemeriksaan (Admin)");
    
    // Style header
    $header_style = [
        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 8],
        'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'color' => ['rgb' => '4e73df']],
        'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER, 'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER, 'wrapText' => true],
        'borders' => [
            'allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN]
        ]
    ];
    
    // Style data
    $data_style = [
        'alignment' => ['vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER, 'wrapText' => true],
        'borders' => [
            'allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN]
        ]
    ];
    
    // ==================== HEADER 187 KOLOM ====================
    $headers = [
        'A' => 'Employee Name',
        'B' => 'Employee ID',
        'C' => 'No RM',
        'D' => 'Tempat Lahir',
        'E' => 'Date Of Birth',
        'F' => 'MCU Location Hospital Code',
        'G' => 'Tahun MCU',
        'H' => 'MCU Date',
        'I' => 'Gender',
        'J' => 'Marital Status',
        'K' => 'Alamat',
        'L' => 'Aktivitas Fisik',
        'M' => 'Hazard/RisikoLingkunganKerja',
        'N' => 'Keluhan Umum',
        'O' => 'Kesadaran',
        'P' => 'Status Mentalis',
        'Q' => 'Status Psikologis(SRQ29)',
        'R' => 'Keluhan berhubungan dengan Pekerjaan',
        'S' => 'Riwayat Penyakit Dahulu',
        'T' => 'Riwayat Penyakit Keluarga',
        'U' => 'Riwayat Kecelakaan',
        'V' => 'Alergi Lain',
        'W' => 'Riwayat Vaksinasi',
        'X' => 'Kesimpulan Obsgin',
        'Y' => 'Riwayat Operasi',
        'Z' => 'Diet',
        'AA' => 'Konsumsi Buah dan Sayur',
        'AB' => 'Olahraga',
        'AC' => 'Merokok',
        'AD' => 'Kopi',
        'AE' => 'Alkohol',
        'AF' => 'Obat rutin',
        'AG' => 'Tekanan Darah Sistolik',
        'AH' => 'Tekanan Darah Diastolik',
        'AI' => 'Nadi',
        'AJ' => 'Irama Nadi',
        'AK' => 'Napas',
        'AL' => 'Suhu',
        'AM' => 'Tinggi Badan',
        'AN' => 'Berat Badan',
        'AO' => 'Lingkar Pinggang',
        'AP' => 'Body Mass Index',
        'AQ' => 'Status Gizi',
        'AR' => 'AVOD',
        'AS' => 'AVOS',
        'AT' => 'ADD',
        'AU' => 'Tekanan Bola Mata',
        'AV' => 'Funduscopy',
        'AW' => 'TES ISHIHARA',
        'AX' => 'Kepala',
        'AY' => 'Leher',
        'AZ' => 'Mulut',
        'BA' => 'Tonsil',
        'BB' => 'Pharynx',
        'BC' => 'Jantung',
        'BD' => 'Paru Paru',
        'BE' => 'Abdomen',
        'BF' => 'Hepar',
        'BG' => 'Limpa',
        'BH' => 'Ginjal',
        'BI' => 'Extremitas',
        'BJ' => 'Reflek Fisiologis',
        'BK' => 'Reflek Patologis',
        'BL' => 'Kulit',
        'BM' => 'Haemariod',
        'BN' => 'Tulang Belakang',
        'BO' => 'Lain-Lain',
        'BP' => 'Kesimpulan',
        'BQ' => 'EKG',
        'BR' => 'PapSmear',
        'BS' => 'Treadmil Test',
        'BT' => 'Status Kebugaran',
        'BU' => 'Target Nadi Olahraga',
        'BV' => 'Rockport',
        'BW' => 'Napfa',
        'BX' => 'Spirometri',
        'BY' => 'Audiometri',
        'BZ' => 'Mammografi',
        'CA' => 'USG Abdomen',
        'CB' => 'Biological Monitoring',
        'CC' => 'Toraks Foto',
        'CD' => 'Mata',
        'CE' => 'THT',
        'CF' => 'D',
        'CG' => 'M',
        'CH' => 'F',
        'CI' => 'Advice Gimul',
        'CJ' => 'Hemaglobin',
        'CK' => 'Leukosit',
        'CL' => 'Eritrosit',
        'CM' => 'Hematokrit',
        'CN' => 'Trombosit',
        'CO' => 'LED',
        'CP' => 'Basofil',
        'CQ' => 'Eosinofil',
        'CR' => 'Batang',
        'CS' => 'Segmen',
        'CT' => 'Limfosit',
        'CU' => 'Monosit',
        'CV' => 'Hapusan Darah',
        'CW' => 'Ku Warna Urin',
        'CX' => 'Berat Jenis Urin',
        'CY' => 'pH Urin',
        'CZ' => 'Protein',
        'DA' => 'Nitrit Urin',
        'DB' => 'Reduksi N',
        'DC' => 'Reduksi PP',
        'DD' => 'Aseton Urin',
        'DE' => 'Bilirubin Urin',
        'DF' => 'Urobilinogen Urin',
        'DG' => 'Leukosit Esterase',
        'DH' => 'Sel Epithel',
        'DI' => 'Leukosit Urin',
        'DJ' => 'Eritrosit Urin',
        'DK' => 'Silinder',
        'DL' => 'Bakteri',
        'DM' => 'Jamur',
        'DN' => 'Kristal',
        'DO' => 'KONSISTENSI',
        'DP' => 'WARNA TINJA',
        'DQ' => 'LENDIR TINJA',
        'DR' => 'Darah Nanah',
        'DS' => 'Eritrosit Faeces',
        'DT' => 'Leukosit Faeces',
        'DU' => 'Amuba Protozoa',
        'DV' => 'Kista',
        'DW' => 'Sisa Pencernaan',
        'DX' => 'Telor Cacing',
        'DY' => 'Kultur Faeces',
        'DZ' => 'Gula Darah Puasa',
        'EA' => 'Gula Darah 2 Jam PP',
        'EB' => 'HBA1C',
        'EC' => 'Kolesterol Total',
        'ED' => 'Trigliserida',
        'EE' => 'HDL',
        'EF' => 'LDL',
        'EG' => 'Rasio TC/HDL',
        'EH' => 'Ureum',
        'EI' => 'Kreatinin',
        'EJ' => 'Asam Urat',
        'EK' => 'SGOT',
        'EL' => 'SGPT',
        'EM' => 'Bilirubin Total',
        'EN' => 'BIL. DIREK',
        'EO' => 'BIL. INDIREK',
        'EP' => 'Alkali Fosfatase',
        'EQ' => 'Kolinesterase',
        'ER' => 'Hbsag',
        'ES' => 'ANTI HBS',
        'ET' => 'HBeAg',
        'EU' => 'ANTI HCV',
        'EV' => 'TPHA',
        'EW' => 'VDRL',
        'EX' => 'BTA Sputum',
        'EY' => 'Drug Test',
        'EZ' => 'Alcohol Test',
        'FA' => 'Derajat Kesehatan',
        'FB' => 'Kesimpulan Kelaikan Kerja',
        'FC' => 'Risiko Cardiovascular(SKJ)',
        'FD' => 'Risiko Cardiovascular(SF)',
        'FE' => 'Saran Dokter',
        'FF' => 'Rekomendasi',
        'FG' => 'Dokter',
        'FH' => 'Anamnesa Mata',
        'FI' => 'Penglihatan',
        'FJ' => 'Test Ishihara',
        'FK' => 'Kesimpulan Mata',
        'FL' => 'Saran Mata',
        'FM' => 'Anamnesa THT',
        'FN' => 'Telinga',
        'FO' => 'Hidung',
        'FP' => 'Tenggorokan',
        'FQ' => 'KesimpulanTHT',
        'FR' => 'SaranTHT',
        'FS' => 'MCU Finish Date',
        'FT' => 'Kesimpulan 1',
        'FU' => 'Kesimpulan 2',
        'FV' => 'Kesimpulan 3',
        'FW' => 'Nasehat 1',
        'FX' => 'Nasehat 2',
        'FY' => 'Diet 1',
        'FZ' => 'Diet 2',
        'GA' => 'Diet 3',
        'GB' => 'Nasehat Lain',
        'GC' => 'Saran 1',
        'GD' => 'Saran 2',
        'GE' => 'Saran 3'
    ];
    
    // Tulis header
    $row = 1;
    foreach ($headers as $col => $header) {
        $sheet->setCellValue($col . $row, $header);
    }
    $sheet->getStyle('A1:' . $sheet->getHighestColumn() . '1')->applyFromArray($header_style);
    
    // Data rows
    $dataRow = 2;
    $no = 1;
    
    foreach ($all_employees as $reg) {
        // Ambil data laboratorium untuk pasien ini
        $lab_details = getLaboratoriumDetail($koneksi, $reg['registrasi_id']);
        $lab = mapLaboratoriumValues($lab_details);
        
        // Ambil data resume dan soap untuk pasien ini
        $resume = getResumeMedis($koneksi, $reg['registrasi_id']);
        $soap = getSoapData($koneksi, $reg['registrasi_id']);
        $ekg = getEKGData($koneksi, $reg['registrasi_id']);
        $treadmill = getTreadmillData($koneksi, $reg['registrasi_id']);
        $napfa = getNapfaData($koneksi, $reg['registrasi_id']);
        $spirometri = getSpirometriData($koneksi, $reg['registrasi_id']);
        $audiometri = getAudiometriData($koneksi, $reg['registrasi_id']);
        $mata = getMataData($koneksi, $reg['registrasi_id']);
        $cardiovascular = getCardiovascularData($koneksi, $reg['registrasi_id']);
        $srq29 = getSRQ29Data($koneksi, $reg['registrasi_id']);
        
        // Split tekanan darah
        $td = $soap['tekanan_darah'] ?? '';
        $td_sistolik = '';
        $td_diastolik = '';
        if (!empty($td)) {
            $parts = explode('/', $td);
            $td_sistolik = trim($parts[0] ?? '');
            $td_diastolik = trim($parts[1] ?? '');
        }
        
        // Cari radiologi tertentu
        $radiologi = getRadiologiData($koneksi, $reg['registrasi_id']);
        $mammografi = '';
        $usg_abdomen = '';
        $toraks_foto = '';
        foreach ($radiologi as $rad) {
            $jenis = strtolower($rad['jenis_pemeriksaan'] ?? '');
            if (strpos($jenis, 'mammografi') !== false) $mammografi = $rad['hasil_diagnosa'] ?? '';
            elseif (strpos($jenis, 'usg') !== false) $usg_abdomen = $rad['hasil_diagnosa'] ?? '';
            elseif (strpos($jenis, 'toraks') !== false || strpos($jenis, 'foto') !== false) $toraks_foto = $rad['hasil_diagnosa'] ?? '';
        }
        
        // Status untuk 14 kategori
        $status_fisik = getStatusText($koneksi, $reg['registrasi_id'], $reg['no_rkm_medis'], $reg['tindakan_diikuti'], 'pemeriksaan fisik');
        $status_lab = getStatusText($koneksi, $reg['registrasi_id'], $reg['no_rkm_medis'], $reg['tindakan_diikuti'], 'laboratorium');
        $status_rad = getStatusText($koneksi, $reg['registrasi_id'], $reg['no_rkm_medis'], $reg['tindakan_diikuti'], 'radiologi');
        $status_ekg = getStatusText($koneksi, $reg['registrasi_id'], $reg['no_rkm_medis'], $reg['tindakan_diikuti'], 'ekg');
        $status_spiro = getStatusText($koneksi, $reg['registrasi_id'], $reg['no_rkm_medis'], $reg['tindakan_diikuti'], 'spirometri');
        $status_audi = getStatusText($koneksi, $reg['registrasi_id'], $reg['no_rkm_medis'], $reg['tindakan_diikuti'], 'audiometri');
        $status_treadmill = getStatusText($koneksi, $reg['registrasi_id'], $reg['no_rkm_medis'], $reg['tindakan_diikuti'], 'treadmill');
        $status_napfa = getStatusText($koneksi, $reg['registrasi_id'], $reg['no_rkm_medis'], $reg['tindakan_diikuti'], 'napfa test');
        $status_harvard = getStatusText($koneksi, $reg['registrasi_id'], $reg['no_rkm_medis'], $reg['tindakan_diikuti'], 'harvard test');
        $status_srq20 = getStatusText($koneksi, $reg['registrasi_id'], $reg['no_rkm_medis'], $reg['tindakan_diikuti'], 'srq 20');
        $status_srq29 = getStatusText($koneksi, $reg['registrasi_id'], $reg['no_rkm_medis'], $reg['tindakan_diikuti'], 'srq 29');
        $status_jcs = getStatusText($koneksi, $reg['registrasi_id'], $reg['no_rkm_medis'], $reg['tindakan_diikuti'], 'jakarta cardiovascular score');
        $status_sdsk = getStatusText($koneksi, $reg['registrasi_id'], $reg['no_rkm_medis'], $reg['tindakan_diikuti'], 'sdsk');
        $status_resume = getStatusText($koneksi, $reg['registrasi_id'], $reg['no_rkm_medis'], $reg['tindakan_diikuti'], 'resume medis');
        
        // Build data array
        $data = [
            $reg['nm_pasien'] ?? '',                                    // A: Employee Name
            $reg['nik'] ?? '',                                          // B: Employee ID
            $reg['no_rkm_medis'] ?? '',                                 // C: No RM
            $reg['tmp_lahir'] ?? '',                                    // D: Tempat Lahir
            isset($reg['tgl_lahir']) ? date('Y-m-d', strtotime($reg['tgl_lahir'])) : '', // E: Date Of Birth
            $reg['kode_perusahaan'] ?? '',                              // F: MCU Location Hospital Code
            isset($reg['tanggal']) ? date('Y', strtotime($reg['tanggal'])) : '', // G: Tahun MCU
            isset($reg['tanggal']) ? date('Y-m-d', strtotime($reg['tanggal'])) : '', // H: MCU Date
            $reg['jk'] == 'L' ? 'Male' : ($reg['jk'] == 'P' ? 'Female' : ''), // I: Gender
            $reg['stts_nikah'] ?? '',                                   // J: Marital Status
            $reg['alamat'] ?? '',                                       // K: Alamat
            $resume['aktivitas_fisik'] ?? '',                           // L: Aktivitas Fisik
            $resume['hazard_risiko_lingkungan'] ?? '',                  // M: Hazard/RisikoLingkunganKerja
            $resume['keluhan_umum'] ?? '',                              // N: Keluhan Umum
            $soap['kesadaran'] ?? '',                                   // O: Kesadaran
            $soap['status_mentalis'] ?? '',                             // P: Status Mentalis
            isset($srq29['total_score']) ? $srq29['total_score'] . ' - ' . ($srq29['interpretasi'] ?? '') : '', // Q: Status Psikologis(SRQ29)
            $resume['keluhan_pekerjaan'] ?? '',                         // R: Keluhan berhubungan dengan Pekerjaan
            $soap['riwayat_penyakit_terdahulu'] ?? '',                  // S: Riwayat Penyakit Dahulu
            $soap['riwayat_keluarga'] ?? '',                            // T: Riwayat Penyakit Keluarga
            $resume['riwayat_kecelakaan'] ?? '',                        // U: Riwayat Kecelakaan
            $resume['alergi'] ?? '',                                    // V: Alergi Lain
            $resume['riwayat_vaksinasi'] ?? '',                         // W: Riwayat Vaksinasi
            $resume['kesimpulan_obsgin'] ?? '',                         // X: Kesimpulan Obsgin
            $resume['riwayat_operasi'] ?? '',                           // Y: Riwayat Operasi
            $resume['diet'] ?? '',                                      // Z: Diet
            $resume['konsumsi_buah_sayur'] ?? '',                       // AA: Konsumsi Buah dan Sayur
            $resume['olahraga'] ?? '',                                  // AB: Olahraga
            $resume['merokok'] ?? '',                                   // AC: Merokok
            $resume['kopi'] ?? '',                                      // AD: Kopi
            $resume['alkohol'] ?? '',                                   // AE: Alkohol
            $resume['obat_rutin'] ?? '',                                // AF: Obat rutin
            $td_sistolik,                                               // AG: Tekanan Darah Sistolik
            $td_diastolik,                                              // AH: Tekanan Darah Diastolik
            $soap['nadi'] ?? '',                                        // AI: Nadi
            '',                                                         // AJ: Irama Nadi
            $soap['respirasi'] ?? '',                                   // AK: Napas
            $soap['suhu'] ?? '',                                        // AL: Suhu
            $soap['tinggi_badan'] ?? '',                                // AM: Tinggi Badan
            $soap['berat_badan'] ?? '',                                 // AN: Berat Badan
            $soap['lingkar_perut'] ?? '',                               // AO: Lingkar Pinggang
            $soap['imt_nilai'] ?? '',                                   // AP: Body Mass Index
            $soap['imt_kategori'] ?? '',                                // AQ: Status Gizi
            $soap['avod'] ?? '',                                        // AR: AVOD
            $soap['avos'] ?? '',                                        // AS: AVOS
            $soap['add'] ?? '',                                         // AT: ADD
            $soap['tekanan_bola_mata'] ?? '',                           // AU: Tekanan Bola Mata
            $soap['funduscopy'] ?? '',                                  // AV: Funduscopy
            $soap['tes_ishihara'] ?? '',                                // AW: TES ISHIHARA
            $soap['bentuk_kepala'] ?? '',                               // AX: Kepala
            $soap['nyeri_tekan_leher'] ?? '',                           // AY: Leher
            trim(($soap['bibir'] ?? '') . ' ' . ($soap['gigi'] ?? '') . ' ' . ($soap['gusi'] ?? '')), // AZ: Mulut
            $soap['peradangan_tonsil'] ?? '',                           // BA: Tonsil
            '',                                                         // BB: Pharynx
            $soap['jantung'] ?? '',                                     // BC: Jantung
            $soap['pulmo'] ?? '',                                       // BD: Paru Paru
            $soap['bentuk_abdomen'] ?? '',                              // BE: Abdomen
            $soap['pembesaran_hepar'] ?? '',                            // BF: Hepar
            $soap['pembesaran_lien'] ?? '',                             // BG: Limpa
            '',                                                         // BH: Ginjal
            $soap['keterbatasan_gerak'] ?? '',                          // BI: Extremitas
            $soap['refleks_fisiologis'] ?? '',                          // BJ: Reflek Fisiologis
            $soap['refleks_patologis'] ?? '',                           // BK: Reflek Patologis
            trim(($soap['warna_kulit'] ?? '') . ' ' . ($soap['lesi_kulit'] ?? '')), // BL: Kulit
            $soap['haemariod'] ?? '',                                   // BM: Haemariod
            '',                                                         // BN: Tulang Belakang
            $soap['lain_lain'] ?? '',                                   // BO: Lain-Lain
            $soap['kesimpulan'] ?? '',                                  // BP: Kesimpulan
            $ekg['conclusion'] ?? '',                                   // BQ: EKG
            $resume['pap_smear'] ?? '',                                 // BR: PapSmear
            $treadmill['impression'] ?? '',                             // BS: Treadmil Test
            $treadmill['fitness_classification'] ?? '',                 // BT: Status Kebugaran
            $treadmill['hr_peak'] ?? '',                                // BU: Target Nadi Olahraga
            '',                                                         // BV: Rockport
            $napfa['total_score'] ?? '',                                // BW: Napfa
            $spirometri['hasil_diagnosa'] ?? '',                        // BX: Spirometri
            $audiometri['hasil_diagnosa'] ?? '',                        // BY: Audiometri
            $mammografi,                                                // BZ: Mammografi
            $usg_abdomen,                                               // CA: USG Abdomen
            $resume['biological_monitoring'] ?? '',                     // CB: Biological Monitoring
            $toraks_foto,                                               // CC: Toraks Foto
            $mata['kesimpulan'] ?? '',                                  // CD: Mata
            '',                                                         // CE: THT
            '',                                                         // CF: D
            '',                                                         // CG: M
            '',                                                         // CH: F
            $resume['advice_gimul'] ?? '',                              // CI: Advice Gimul
            $lab['hemoglobin'] ?? '',                                   // CJ: Hemaglobin
            $lab['lekosit'] ?? '',                                      // CK: Leukosit
            $lab['eritrosit'] ?? '',                                    // CL: Eritrosit
            $lab['hematokrit'] ?? '',                                   // CM: Hematokrit
            $lab['trombosit'] ?? '',                                    // CN: Trombosit
            '',                                                         // CO: LED
            $lab['basofil'] ?? '',                                      // CP: Basofil
            $lab['eosinofil'] ?? '',                                    // CQ: Eosinofil
            '',                                                         // CR: Batang
            $lab['netrofil'] ?? '',                                     // CS: Segmen
            $lab['limfosit'] ?? '',                                     // CT: Limfosit
            $lab['monosit'] ?? '',                                      // CU: Monosit
            '',                                                         // CV: Hapusan Darah
            $lab['makroskopis_warna'] ?? '',                            // CW: Ku Warna Urin
            $lab['makroskopis_berat jenis'] ?? '',                      // CX: Berat Jenis Urin
            $lab['makroskopis_ph'] ?? '',                               // CY: pH Urin
            $lab['makroskopis_protein'] ?? '',                          // CZ: Protein
            $lab['makroskopis_nitrit'] ?? '',                           // DA: Nitrit Urin
            $lab['makroskopis_glukosa'] ?? '',                          // DB: Reduksi N
            '',                                                         // DC: Reduksi PP
            $lab['makroskopis_keton'] ?? '',                            // DD: Aseton Urin
            $lab['makroskopis_bilirubin'] ?? '',                        // DE: Bilirubin Urin
            $lab['makroskopis_urobilinogen'] ?? '',                     // DF: Urobilinogen Urin
            $lab['makroskopis_lekosit'] ?? '',                          // DG: Leukosit Esterase
            $lab['mikroskopis_epitel'] ?? '',                           // DH: Sel Epithel
            $lab['mikroskopis_leukosit'] ?? '',                         // DI: Leukosit Urin
            $lab['mikroskopis_eritrosit'] ?? '',                        // DJ: Eritrosit Urin
            $lab['mikroskopis_silinder'] ?? '',                         // DK: Silinder
            $lab['mikroskopis_bakteri'] ?? '',                          // DL: Bakteri
            $lab['mikroskopis_jamur'] ?? '',                            // DM: Jamur
            $lab['mikroskopis_kristal'] ?? '',                          // DN: Kristal
            '',                                                         // DO: KONSISTENSI
            '',                                                         // DP: WARNA TINJA
            '',                                                         // DQ: LENDIR TINJA
            '',                                                         // DR: Darah Nanah
            '',                                                         // DS: Eritrosit Faeces
            '',                                                         // DT: Leukosit Faeces
            '',                                                         // DU: Amuba Protozoa
            '',                                                         // DV: Kista
            '',                                                         // DW: Sisa Pencernaan
            '',                                                         // DX: Telor Cacing
            '',                                                         // DY: Kultur Faeces
            $lab['glukosa darah puasa'] ?? '',                          // DZ: Gula Darah Puasa
            $lab['glukosa 2 jam pp'] ?? '',                             // EA: Gula Darah 2 Jam PP
            $lab['hba1c'] ?? '',                                        // EB: HBA1C
            $lab['kolesterol total'] ?? '',                             // EC: Kolesterol Total
            $lab['trigliserida'] ?? '',                                 // ED: Trigliserida
            $lab['hdl'] ?? '',                                          // EE: HDL
            $lab['ldl'] ?? '',                                          // EF: LDL
            '',                                                         // EG: Rasio TC/HDL
            $lab['bun'] ?? '',                                          // EH: Ureum
            $lab['kreatinin'] ?? '',                                    // EI: Kreatinin
            $lab['asam urat'] ?? '',                                    // EJ: Asam Urat
            $lab['ast (sgot)'] ?? '',                                   // EK: SGOT
            $lab['alt (sgpt)'] ?? '',                                   // EL: SGPT
            $lab['bilirubin total'] ?? '',                              // EM: Bilirubin Total
            '',                                                         // EN: BIL. DIREK
            '',                                                         // EO: BIL. INDIREK
            $lab['alkali fosfatase (alp)'] ?? '',                       // EP: Alkali Fosfatase
            $lab['cholinesterase (che)'] ?? '',                         // EQ: Kolinesterase
            $lab['hbsag'] ?? '',                                        // ER: Hbsag
            $lab['anti-hbs'] ?? '',                                     // ES: ANTI HBS
            '',                                                         // ET: HBeAg
            $lab['anti-hcv'] ?? '',                                     // EU: ANTI HCV
            '',                                                         // EV: TPHA
            '',                                                         // EW: VDRL
            '',                                                         // EX: BTA Sputum
            $lab['amphetamine'] ?? $lab['marijuana'] ?? $lab['cocaine'] ?? '', // EY: Drug Test
            '',                                                         // EZ: Alcohol Test
            $resume['derajad_kesehatan'] ?? '',                         // FA: Derajat Kesehatan
            $resume['kesimpulan_kelaikan_kerja'] ?? '',                 // FB: Kesimpulan Kelaikan Kerja
            isset($cardiovascular['total_jcs']) ? $cardiovascular['total_jcs'] . ' - ' . ($cardiovascular['kategori_jcs'] ?? '') : '', // FC: Risiko Cardiovascular(SKJ)
            isset($cardiovascular['total_frs']) ? $cardiovascular['total_frs'] . ' - ' . ($cardiovascular['kategori_frs'] ?? '') : '', // FD: Risiko Cardiovascular(SF)
            $resume['saran_dokter'] ?? '',                              // FE: Saran Dokter
            $resume['rekomendasi'] ?? '',                               // FF: Rekomendasi
            $resume['dokter_nik'] ?? '',                                // FG: Dokter
            $mata['anamnesa'] ?? '',                                    // FH: Anamnesa Mata
            trim(($mata['tajam_penglihatan_kanan'] ?? '') . ' / ' . ($mata['tajam_penglihatan_kiri'] ?? '')), // FI: Penglihatan
            $mata['persepsi_warna'] ?? '',                              // FJ: Test Ishihara
            $mata['kesimpulan'] ?? '',                                  // FK: Kesimpulan Mata
            $mata['keperluan'] ?? '',                                   // FL: Saran Mata
            '',                                                         // FM: Anamnesa THT
            '',                                                         // FN: Telinga
            '',                                                         // FO: Hidung
            '',                                                         // FP: Tenggorokan
            '',                                                         // FQ: KesimpulanTHT
            '',                                                         // FR: SaranTHT
            '',                                                         // FS: MCU Finish Date
            $resume['kesimpulan_1'] ?? '',                              // FT: Kesimpulan 1
            $resume['kesimpulan_2'] ?? '',                              // FU: Kesimpulan 2
            $resume['kesimpulan_3'] ?? '',                              // FV: Kesimpulan 3
            $resume['nasehat_1'] ?? '',                                 // FW: Nasehat 1
            $resume['nasehat_2'] ?? '',                                 // FX: Nasehat 2
            $resume['diet_1'] ?? '',                                    // FY: Diet 1
            $resume['diet_2'] ?? '',                                    // FZ: Diet 2
            $resume['diet_3'] ?? '',                                    // GA: Diet 3
            $resume['nasehat_lain'] ?? '',                              // GB: Nasehat Lain
            $resume['saran_1'] ?? '',                                   // GC: Saran 1
            $resume['saran_2'] ?? '',                                   // GD: Saran 2
            $resume['saran_3'] ?? ''                                    // GE: Saran 3
        ];
        
        // Tulis data ke Excel
        $col = 'A';
        foreach ($data as $value) {
            $sheet->setCellValue($col . $dataRow, $value);
            $col++;
        }
        
        // Apply style data
        $sheet->getStyle('A' . $dataRow . ':' . $col . $dataRow)->applyFromArray($data_style);
        
        $dataRow++;
        $no++;
    }
    
    // Auto size columns
    foreach (range('A', $sheet->getHighestColumn()) as $col) {
        $sheet->getColumnDimension($col)->setAutoSize(true);
        if ($sheet->getColumnDimension($col)->getWidth() < 8) {
            $sheet->getColumnDimension($col)->setWidth(8);
        }
        if ($sheet->getColumnDimension($col)->getWidth() > 30) {
            $sheet->getColumnDimension($col)->setWidth(30);
        }
    }
    
    // Freeze panes
    $sheet->freezePane('A2');
    
    // Set zoom
    $sheet->getSheetView()->setZoomScale(85);
    
    // Download
    $filename = 'Data_Monitoring_Pemeriksaan_Admin_' . date('d-m-Y') . '.xlsx';
    
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment;filename="' . $filename . '"');
    header('Cache-Control: max-age=0');
    
    $writer = \PhpOffice\PhpSpreadsheet\IOFactory::createWriter($spreadsheet, 'Xlsx');
    $writer->save('php://output');
    exit;
}

// =============================================================================
// 12. TAMPILAN HTML - ADMIN LAYOUT DENGAN 14 KATEGORI
// =============================================================================
include 'header.php';
include 'sidebar.php';
?>

<!-- Content Wrapper -->
<div id="content-wrapper" class="d-flex flex-column">
    <!-- Main Content -->
    <div id="content">
        <?php include 'navbar.php'; ?>
        
        <!-- Begin Page Content -->
        <div class="container-fluid">
            <!-- Page Heading -->
            <div class="d-sm-flex align-items-center justify-content-between mb-4">
                <h1 class="h3 mb-0 text-gray-800">
                    <i class="fas fa-clipboard-list mr-2"></i>Monitoring Pemeriksaan MCU (Admin)
                </h1>
                <div class="text-muted small"><?php echo date('l, d F Y'); ?></div>
            </div>

            <!-- Filter Section -->
            <div class="card shadow mb-4">
                <div class="card-header py-3 bg-primary text-white">
                    <h6 class="m-0 font-weight-bold">
                        <i class="fas fa-filter mr-2"></i>Filter Data
                    </h6>
                </div>
                <div class="card-body">
                    <form method="get" action="">
                        <div class="row">
                            <div class="col-md-2">
                                <div class="form-group">
                                    <label class="font-weight-bold">Cari Pasien/Perusahaan</label>
                                    <input type="text" name="search" class="form-control" 
                                           placeholder="Nama, NIK, No. RM, Perusahaan..." 
                                           value="<?= htmlspecialchars($search) ?>">
                                </div>
                            </div>
                            <div class="col-md-2">
                                <div class="form-group">
                                    <label class="font-weight-bold">Perusahaan</label>
                                    <select name="filter_company" class="form-control">
                                        <option value="">Semua Perusahaan</option>
                                        <?php foreach ($companies as $company): ?>
                                            <option value="<?= $company['kode_perusahaan'] ?>" 
                                                <?= ($filter_company == $company['kode_perusahaan']) ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($company['nama_perusahaan']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-2">
                                <div class="form-group">
                                    <label class="font-weight-bold">Status Resume Medis</label>
                                    <select name="filter_resume" class="form-control">
                                        <option value="all" <?= ($filter_resume == 'all' || empty($filter_resume)) ? 'selected' : '' ?>>Semua Status</option>
                                        <option value="belum" <?= ($filter_resume == 'belum') ? 'selected' : '' ?>>Belum</option>
                                        <option value="verifikasi" <?= ($filter_resume == 'verifikasi') ? 'selected' : '' ?>>Menunggu Verifikasi</option>
                                        <option value="sudah" <?= ($filter_resume == 'sudah') ? 'selected' : '' ?>>Sudah</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-2">
                                <div class="form-group">
                                    <label class="font-weight-bold">Tanggal</label>
                                    <input type="date" name="filter_tanggal" class="form-control" 
                                           value="<?= htmlspecialchars($filter_tanggal) ?>">
                                </div>
                            </div>
                            <div class="col-md-2">
                                <div class="form-group">
                                    <label class="font-weight-bold">Bulan</label>
                                    <select name="filter_bulan" class="form-control">
                                        <option value="">Semua Bulan</option>
                                        <?php for ($i = 1; $i <= 12; $i++): ?>
                                            <option value="<?= $i ?>" <?= ($filter_bulan == $i) ? 'selected' : '' ?>>
                                                <?= date('F', mktime(0, 0, 0, $i, 1)) ?>
                                            </option>
                                        <?php endfor; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-2">
                                <div class="form-group">
                                    <label class="font-weight-bold">Tahun</label>
                                    <select name="filter_tahun" class="form-control">
                                        <option value="">Semua Tahun</option>
                                        <?php for ($i = date('Y'); $i >= date('Y') - 5; $i--): ?>
                                            <option value="<?= $i ?>" <?= ($filter_tahun == $i) ? 'selected' : '' ?>>
                                                <?= $i ?>
                                            </option>
                                        <?php endfor; ?>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-12">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-search mr-1"></i> Cari
                                </button>
                                <a href="?" class="btn btn-secondary ml-2">
                                    <i class="fas fa-redo mr-1"></i> Reset
                                </a>
                                <div class="dropdown d-inline-block ml-2">
                                    <button class="btn btn-success dropdown-toggle" type="button" 
                                            id="exportDropdown" data-toggle="dropdown" 
                                            aria-haspopup="true" aria-expanded="false">
                                        <i class="fas fa-download mr-1"></i> Export Data
                                    </button>
                                    <div class="dropdown-menu" aria-labelledby="exportDropdown">
                                        <a class="dropdown-item" href="export_monitoring_all.php?<?= http_build_query($_GET) ?>">
    <i class="fas fa-file-excel text-success mr-2"></i> Export ke Excel (Semua Data)
</a>
                                    </div>
                                </div>
                                <span class="ml-3 text-muted">
                                    <i class="fas fa-database mr-1"></i> Total: 
                                    <?= !empty($filter_resume) && $filter_resume !== 'all' ? number_format($filtered_count) : number_format($total_rows) ?> 
                                    pasien
                                    <?php if (!empty($filter_resume) && $filter_resume !== 'all'): ?>
                                        <span class="badge badge-info ml-1">Filter Aktif</span>
                                    <?php endif; ?>
                                </span>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Data Table -->
            <div class="card shadow mb-4">
                <div class="card-header py-3 bg-primary text-white d-flex justify-content-between align-items-center">
                    <h6 class="m-0 font-weight-bold">Status Pemeriksaan Pasien (14 Kategori)</h6>
                    <div>
                        <button type="button" class="btn btn-light btn-sm mr-2" onclick="window.location.reload()">
                            <i class="fas fa-sync-alt mr-2"></i>Refresh
                        </button>
                        <span class="text-white small">
                            Halaman <?= $page ?> dari <?= $total_pages ?>
                        </span>
                    </div>
                </div>
                <div class="card-body">
                    <?php 
                    $active_filters = [];
                    if (!empty($search)) $active_filters[] = "Pencarian: <strong>" . htmlspecialchars($search) . "</strong>";
                    if (!empty($filter_company)) {
                        $selected_company_name = '';
                        foreach ($companies as $company) {
                            if ($company['kode_perusahaan'] == $filter_company) {
                                $selected_company_name = $company['nama_perusahaan'];
                                break;
                            }
                        }
                        $active_filters[] = "Perusahaan: <strong>" . htmlspecialchars($selected_company_name) . "</strong>";
                    }
                    if (!empty($filter_resume) && $filter_resume !== 'all') {
                        $resume_status_text = '';
                        switch ($filter_resume) {
                            case 'belum': $resume_status_text = 'Belum'; break;
                            case 'verifikasi': $resume_status_text = 'Menunggu Verifikasi'; break;
                            case 'sudah': $resume_status_text = 'Sudah'; break;
                        }
                        $active_filters[] = "Status Resume: <strong>" . $resume_status_text . "</strong>";
                    }
                    if (!empty($filter_tanggal)) $active_filters[] = "Tanggal: <strong>" . date('d-m-Y', strtotime($filter_tanggal)) . "</strong>";
                    if (!empty($filter_bulan)) $active_filters[] = "Bulan: <strong>" . date('F', mktime(0, 0, 0, $filter_bulan, 1)) . "</strong>";
                    if (!empty($filter_tahun)) $active_filters[] = "Tahun: <strong>" . $filter_tahun . "</strong>";
                    
                    if (!empty($active_filters)): 
                    ?>
                    <div class="alert alert-info mb-3">
                        <i class="fas fa-filter mr-1"></i> Filter Aktif: 
                        <?php echo implode(' | ', $active_filters); ?>
                    </div>
                    <?php endif; ?>
                    
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover" width="100%" cellspacing="0" style="font-size: 0.85rem;">
                            <thead class="bg-primary text-white">
                                <tr>
                                    <th width="3%">No</th>
                                    <th width="10%">Nama Pasien</th>
                                    <th width="7%">NIK</th>
                                    <th width="10%">Perusahaan</th>
                                    <th width="5%" title="Pemeriksaan Fisik">Fisik</th>
                                    <th width="5%" title="Laboratorium">Lab</th>
                                    <th width="5%" title="Radiologi">Rad</th>
                                    <th width="4%" title="EKG">EKG</th>
                                    <th width="5%" title="Spirometri">Spiro</th>
                                    <th width="5%" title="Audiometri">Audio</th>
                                    <th width="5%" title="Treadmill">TM</th>
                                    <th width="5%" title="Napfa Test">Napfa</th>
                                    <th width="5%" title="Harvard Test">Harvard</th>
                                    <th width="4%" title="SRQ 20">SRQ20</th>
                                    <th width="4%" title="SRQ 29">SRQ29</th>
                                    <th width="5%" title="Jakarta Cardiovascular Score">JCS</th>
                                    <th width="4%" title="SDSK">SDSK</th>
                                    <th width="5%" title="Resume Medis">Resume</th>
                                    <th width="5%">Kirim ke WA</th>
                                    <th width="5%">Rekap Data</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                $display_employees = !empty($filter_resume) ? $filtered_employees : $employees;
                                ?>
                                
                                <?php if (empty($display_employees)): ?>
                                    <tr>
                                        <td colspan="20" class="text-center text-muted py-4">
                                            <i class="fas fa-inbox fa-2x mb-3"></i><br>
                                            Tidak ada data pasien yang ditemukan.
                                            <?php if (!empty($filter_resume) && $filter_resume !== 'all'): ?>
                                                <br><small>Coba ubah atau hapus filter untuk melihat lebih banyak data.</small>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php 
                                    $start_number = ($page - 1) * $per_page + 1;
                                    $no = $start_number; 
                                    ?>
                                    <?php foreach ($display_employees as $employee): 
                                        $age = '';
                                        if (!empty($employee['tgl_lahir'])) {
                                            $birthDate = new DateTime($employee['tgl_lahir']);
                                            $today = new DateTime();
                                            $age = $today->diff($birthDate)->y;
                                        }
                                    ?>
                                        <tr>
                                            <td class="text-center"><?= $no++ ?></td>
                                            <td>
                                                <div class="font-weight-bold"><?= htmlspecialchars($employee['nm_pasien']) ?></div>
                                                <small class="text-muted">
                                                    <?= htmlspecialchars($employee['no_rkm_medis']) ?> 
                                                    | <?= $employee['jk'] == 'L' ? 'L' : 'P' ?>
                                                    <?= $age ? "| {$age} th" : '' ?>
                                                </small>
                                            </td>
                                            <td><?= htmlspecialchars($employee['nik']) ?></td>
                                            <td><?= htmlspecialchars($employee['nama_perusahaan'] ?? '-') ?></td>
                                            
                                            <td class="text-center"><?= getStatusBadge($koneksi, $employee['registrasi_id'], $employee['no_rkm_medis'], $employee['tindakan_diikuti'], 'pemeriksaan fisik') ?></td>
                                            <td class="text-center"><?= getStatusBadge($koneksi, $employee['registrasi_id'], $employee['no_rkm_medis'], $employee['tindakan_diikuti'], 'laboratorium') ?></td>
                                            <td class="text-center"><?= getStatusBadge($koneksi, $employee['registrasi_id'], $employee['no_rkm_medis'], $employee['tindakan_diikuti'], 'radiologi') ?></td>
                                            <td class="text-center"><?= getStatusBadge($koneksi, $employee['registrasi_id'], $employee['no_rkm_medis'], $employee['tindakan_diikuti'], 'ekg') ?></td>
                                            <td class="text-center"><?= getStatusBadge($koneksi, $employee['registrasi_id'], $employee['no_rkm_medis'], $employee['tindakan_diikuti'], 'spirometri') ?></td>
                                            <td class="text-center"><?= getStatusBadge($koneksi, $employee['registrasi_id'], $employee['no_rkm_medis'], $employee['tindakan_diikuti'], 'audiometri') ?></td>
                                            <td class="text-center"><?= getStatusBadge($koneksi, $employee['registrasi_id'], $employee['no_rkm_medis'], $employee['tindakan_diikuti'], 'treadmill') ?></td>
                                            <td class="text-center"><?= getStatusBadge($koneksi, $employee['registrasi_id'], $employee['no_rkm_medis'], $employee['tindakan_diikuti'], 'napfa test') ?></td>
                                            <td class="text-center"><?= getStatusBadge($koneksi, $employee['registrasi_id'], $employee['no_rkm_medis'], $employee['tindakan_diikuti'], 'harvard test') ?></td>
                                            <td class="text-center"><?= getStatusBadge($koneksi, $employee['registrasi_id'], $employee['no_rkm_medis'], $employee['tindakan_diikuti'], 'srq 20') ?></td>
                                            <td class="text-center"><?= getStatusBadge($koneksi, $employee['registrasi_id'], $employee['no_rkm_medis'], $employee['tindakan_diikuti'], 'srq 29') ?></td>
                                            <td class="text-center"><?= getStatusBadge($koneksi, $employee['registrasi_id'], $employee['no_rkm_medis'], $employee['tindakan_diikuti'], 'jakarta cardiovascular score') ?></td>
                                            <td class="text-center"><?= getStatusBadge($koneksi, $employee['registrasi_id'], $employee['no_rkm_medis'], $employee['tindakan_diikuti'], 'sdsk') ?></td>
                                            <td class="text-center"><?= getStatusBadge($koneksi, $employee['registrasi_id'], $employee['no_rkm_medis'], $employee['tindakan_diikuti'], 'resume medis') ?></td>
                                            
                                            <td class="text-center">
                                                <a href="kirim_wa.php?no_rkm_medis=<?= urlencode($employee['no_rkm_medis']) ?>&nama=<?= urlencode($employee['nm_pasien']) ?>" 
                                                   class="btn btn-success btn-sm" 
                                                   title="Kirim hasil MCU ke WhatsApp">
                                                    <i class="fab fa-whatsapp"></i> Kirim
                                                </a>
                                            </td>
                                            
                                            <td class="text-center">
                                                <a href="rekap_data_pasien.php?no_rkm_medis=<?= urlencode($employee['no_rkm_medis']) ?>&nama=<?= urlencode($employee['nm_pasien']) ?>" 
                                                   class="btn btn-info btn-sm" 
                                                   title="Lihat rekap data pasien">
                                                    <i class="fas fa-file-alt"></i> Rekap
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <!-- Pagination -->
                    <?php 
                    $display_total = !empty($filter_resume) && $filter_resume !== 'all' ? $filtered_count : $total_rows;
                    $display_total_pages = ceil($display_total / $per_page);
                    ?>
                    
                    <?php if ($display_total_pages > 1): ?>
                    <div class="d-flex justify-content-center mt-4">
                        <nav>
                            <ul class="pagination">
                                <?php if ($page > 1): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?<?php 
                                            $params = $_GET;
                                            $params['page'] = $page - 1;
                                            echo http_build_query($params);
                                        ?>">
                                            <i class="fas fa-chevron-left"></i>
                                        </a>
                                    </li>
                                <?php endif; ?>
                                
                                <?php for ($i = 1; $i <= $display_total_pages; $i++): ?>
                                    <li class="page-item <?= ($i == $page) ? 'active' : '' ?>">
                                        <a class="page-link" href="?<?php 
                                            $params = $_GET;
                                            $params['page'] = $i;
                                            echo http_build_query($params);
                                        ?>"><?= $i ?></a>
                                    </li>
                                <?php endfor; ?>
                                
                                <?php if ($page < $display_total_pages): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?<?php 
                                            $params = $_GET;
                                            $params['page'] = $page + 1;
                                            echo http_build_query($params);
                                        ?>">
                                            <i class="fas fa-chevron-right"></i>
                                        </a>
                                    </li>
                                <?php endif; ?>
                            </ul>
                        </nav>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Legend / Keterangan -->
            <div class="card shadow mb-4">
                <div class="card-header py-3 bg-light">
                    <h6 class="m-0 font-weight-bold text-primary">
                        <i class="fas fa-info-circle mr-2"></i>Keterangan Status (14 Kategori)
                    </h6>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-4">
                            <div class="d-flex align-items-center mb-2">
                                <span class="badge badge-success font-weight-bold mr-2">Sudah</span>
                                <span class="small">Hasil pemeriksaan sudah tersedia</span>
                            </div>
                            <div class="d-flex align-items-center mb-2">
                                <span class="badge badge-danger font-weight-bold mr-2">Belum</span>
                                <span class="small">Menunggu hasil pemeriksaan</span>
                            </div>
                            <div class="d-flex align-items-center mb-2">
                                <span class="badge badge-warning font-weight-bold mr-2">Menunggu verifikasi</span>
                                <span class="small">Resume medis menunggu verifikasi dokter</span>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="d-flex align-items-center mb-2">
                                <span class="badge badge-secondary font-weight-bold mr-2">-</span>
                                <span class="small">Tidak termasuk dalam paket pemeriksaan</span>
                            </div>
                            <div class="d-flex align-items-center mb-2">
                                <span class="badge badge-danger font-weight-bold mr-2">Belum</span>
                                <span class="small">Belum ada data resume medis</span>
                            </div>
                            <div class="d-flex align-items-center mb-2">
                                <span class="badge badge-success font-weight-bold mr-2">Sudah <span class="badge badge-light ml-1">2/2</span></span>
                                <span class="small">Semua pemeriksaan radiologi selesai (2 dari 2)</span>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="small text-muted">
                                <i class="fas fa-running text-info mr-1"></i>
                                <strong>TM</strong> = Treadmill Test
                            </div>
                            <div class="small text-muted mt-1">
                                <i class="fas fa-dumbbell text-warning mr-1"></i>
                                <strong>Napfa</strong> = Napfa Test
                            </div>
                            <div class="small text-muted mt-1">
                                <i class="fas fa-heartbeat text-danger mr-1"></i>
                                <strong>JCS</strong> = Jakarta Cardiovascular Score
                            </div>
                            <div class="small text-muted mt-1">
                                <i class="fas fa-x-ray text-warning mr-1"></i>
                                <strong>Rad</strong> = Radiologi (Thorax, USG, dll)
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <!-- /.container-fluid -->

        <?php include 'footer.php'; ?>
    </div>
</div>

<style>
.card {
    border-left: 4px solid #007bff !important;
}
.card:hover {
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
}
.table th {
    border-top: none;
    font-size: 0.8rem;
    padding: 8px 4px;
    cursor: help;
}
.table td {
    padding: 8px 4px;
    vertical-align: middle;
}
.badge-success {
    background-color: #1cc88a !important;
    color: white !important;
}
.badge-danger {
    background-color: #e74a3b !important;
    color: white !important;
}
.badge-warning {
    background-color: #f6c23e !important;
    color: #212529 !important;
}
.badge-secondary {
    background-color: #858796 !important;
    color: white !important;
}
.badge-primary {
    background-color: #4e73df !important;
    color: white !important;
}
.pagination .page-item.active .page-link {
    background-color: #007bff;
    border-color: #007bff;
}
.pagination .page-link {
    color: #007bff;
    font-size: 0.9rem;
    padding: 0.3rem 0.6rem;
}
.pagination .page-link:hover {
    background-color: #e9ecef;
    border-color: #dee2e6;
}
.table-hover tbody tr:hover {
    background-color: #f8f9fc;
}
[title] {
    cursor: help;
}
@media (max-width: 1400px) {
    .table {
        font-size: 0.8rem;
    }
    .badge {
        font-size: 0.75rem;
        padding: 0.25em 0.4em;
    }
    th, td {
        padding: 6px 3px !important;
    }
}
.table-responsive {
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
}
.btn-success.btn-sm {
    transition: all 0.3s ease;
}
.btn-success.btn-sm:hover {
    background-color: #25D366 !important;
    border-color: #25D366 !important;
    transform: scale(1.05);
}
.btn-info.btn-sm {
    transition: all 0.3s ease;
}
.btn-info.btn-sm:hover {
    background-color: #138496 !important;
    border-color: #138496 !important;
    transform: scale(1.05);
}
</style>

<script>
$(document).ready(function() {
    setTimeout(function() {
        $(".alert").alert('close');
    }, 5000);
    
    $('.badge, th').tooltip({
        trigger: 'hover',
        placement: 'top'
    });
    
    $('.refresh-btn').click(function() {
        location.reload();
    });
    
    $('tbody tr').click(function() {
        $(this).toggleClass('table-active');
    });
    
    $('.quick-filter').click(function(e) {
        e.preventDefault();
        var status = $(this).data('status');
        var currentUrl = new URL(window.location.href);
        currentUrl.searchParams.set('filter_resume', status);
        currentUrl.searchParams.set('page', '1');
        window.location.href = currentUrl.toString();
    });
});
</script>
</body>
</html>
<?php
$koneksi->close();
?>
