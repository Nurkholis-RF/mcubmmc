<?php
// ===================================================================
// 1. INITIALIZATION, SECURITY, & CONFIGURATION
// ===================================================================
error_reporting(E_ALL);
ini_set('display_errors', 0); // Set to 0 in production

session_start();

// Validate session
if (!isset($_SESSION['user'])) {
    header("Location: ../login.php");
    exit;
}

// Validate role
if ($_SESSION['role'] !== 'perusahaan') {
    header("Location: /unauthorized.php");
    exit;
}

// ===================================================================
// 2. DATABASE CONNECTION
// ===================================================================
require_once '../conf/koneksi.php';

// ===================================================================
// 3. GET COMPANY DATA & PARAMETERS
// ===================================================================
 $company_id = $_SESSION['company_id'] ?? 'P001';
 $company_name = $_SESSION['company_name'] ?? 'Perusahaan';

// Process filters
 $search = isset($_GET['search']) ? $koneksi->real_escape_string(trim($_GET['search'])) : '';
 $filter_tanggal = isset($_GET['filter_tanggal']) ? $_GET['filter_tanggal'] : '';
 $filter_bulan = isset($_GET['filter_bulan']) ? (int)$_GET['filter_bulan'] : 0;
 $filter_tahun = isset($_GET['filter_tahun']) ? (int)$_GET['filter_tahun'] : 0;

// Check for export requests
 $export_type = isset($_GET['export']) ? $_GET['export'] : '';

// Pagination settings
 $per_page = 20;
 $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($page < 1) $page = 1;
 $offset = ($page - 1) * $per_page;

// ===================================================================
// 4. GET EMPLOYEE DATA & THEIR EXAMINATIONS (FIXED PAGINATION)
// ===================================================================
 $employees = [];

// --- Build WHERE clause dynamically ---
 $where_clauses = ["r.kode_perusahaan = ?"]; // Mulai dengan kondisi dasar
 $params = [];
 $types = "s"; // Tipe parameter untuk company_id

if (!empty($search)) {
    $where_clauses[] = "(r.no_rkm_medis LIKE ? OR p.nm_pasien LIKE ? OR p.no_ktp LIKE ?)";
    $searchParam = "%" . $search . "%";
    $params[] = $searchParam;
    $params[] = $searchParam;
    $params[] = $searchParam;
    $types .= "sss";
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

// --- Get total count with a separate, more reliable COUNT query ---
 $count_query = "SELECT COUNT(DISTINCT r.no_rkm_medis) as total_rows
                FROM registrasi_mcu r
                JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
                WHERE {$where_sql}";

 $stmt_count = $koneksi->prepare($count_query);
if ($stmt_count) {
    // Gabungkan parameter untuk query count
    $count_params = array_merge([$company_id], $params);
    $count_types = $types;
    
    $stmt_count->bind_param($count_types, ...$count_params);
    $stmt_count->execute();
    $result_count = $stmt_count->get_result();
    $total_rows = 0; // Inisialisasi default
    if ($result_count && $row_count = $result_count->fetch_assoc()) {
        $total_rows = $row_count['total_rows'];
    }
    $stmt_count->close();
} else {
    error_log("Error preparing total count query: " . $koneksi->error);
    $total_rows = 0;
}

 $total_pages = ceil($total_rows / $per_page);


// --- Main data query ---
 $query = "SELECT 
            r.id as registrasi_id,
            r.no_rkm_medis,
            r.tanggal,
            r.paket_id,
            r.tindakan_ids,
            p.nm_pasien,
            p.no_ktp AS nik
          FROM registrasi_mcu r
          JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
          WHERE {$where_sql}
          GROUP BY r.no_rkm_medis, r.id
          ORDER BY p.nm_pasien ASC
          LIMIT ? OFFSET ?";

// Gabungkan parameter untuk query utama
 $main_params = array_merge([$company_id], $params, [$per_page, $offset]);
 $main_types = $types . "ii";

 $stmt = $koneksi->prepare($query);
if ($stmt) {
    if (!empty($main_params)) {
        $stmt->bind_param($main_types, ...$main_params);
    }
    if ($stmt->execute()) {
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            // Untuk setiap registrasi, dapatkan daftar SEMUA tindakan yang diikuti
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


// ===================================================================
// 5. HELPER FUNCTIONS
// ===================================================================

/**
 * Fungsi untuk mendapatkan daftar tindakan spesifik yang diikuti pasien
 * berdasarkan paket atau daftar tindakan_id.
 */
function getPatientProcedures($koneksi, $registrasiId, $paketId, $tindakanIds) {
    $procedures = [];
    
    // Jika menggunakan paket
    if (!empty($paketId)) {
        $query = "SELECT t.id, t.nama_tindakan, t.kategori
                  FROM paket_detail pd
                  JOIN tindakan t ON pd.tindakan_id = t.id
                  WHERE pd.paket_id = ? AND t.status = 'Aktif' AND t.kategori != 'Registrasi'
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
    // Jika memilih tindakan satu per satu (non-paket)
    else if (!empty($tindakanIds)) {
        $idsArray = explode(',', $tindakanIds);
        $placeholders = implode(',', array_fill(0, count($idsArray), '?'));
        
        $query = "SELECT id, nama_tindakan, kategori
                  FROM tindakan 
                  WHERE id IN ($placeholders) AND status = 'Aktif' AND kategori != 'Registrasi'
                  ORDER BY kategori, nama_tindakan";
        
        $stmt = $koneksi->prepare($query);
        if ($stmt) {
            // Bind parameters dynamically
            $types = str_repeat('i', count($idsArray));
            $stmt->bind_param($types, ...$idsArray);
            
            $stmt->execute();
            $result = $stmt->get_result();
            
            while ($row = $result->fetch_assoc()) {
                $procedures[] = $row;
            }
            $stmt->close();
        }
    }
    
    return $procedures;
}

/**
 * Fungsi untuk memeriksa apakah hasil pemeriksaan untuk tindakan spesifik sudah ada.
 */
function checkSpecificPemeriksaanResult($koneksi, $registrasiId, $no_rkm_medis, $tindakan_id, $kategori) {
    $kategori_lower = strtolower($kategori);
    
    // Pengecekan ke tabel yang berbeda berdasarkan kategori
    if ($kategori_lower == 'pemeriksaan fisik') {
        $query = "SELECT COUNT(*) as count FROM soap WHERE registrasi_mcu_id = ?";
    } elseif ($kategori_lower == 'laboratorium') {
        $query = "SELECT COUNT(*) as count FROM hasil_laboratorium WHERE no_rekam_medis = ?";
    } elseif ($kategori_lower == 'radiologi') {
        // Pengecekan spesifik untuk radiologi berdasarkan tindakan_id
        $query = "SELECT COUNT(*) as count FROM radiologi WHERE registrasi_mcu_id = ? AND tindakan_id = ?";
    } elseif ($kategori_lower == 'ekg') {
        $query = "SELECT COUNT(*) as count FROM ekg WHERE registrasi_mcu_id = ?";
    } elseif ($kategori_lower == 'spirometri') {
        $query = "SELECT COUNT(*) as count FROM spirometri WHERE registrasi_mcu_id = ?";
    } elseif ($kategori_lower == 'audiometri') {
        $query = "SELECT COUNT(*) as count FROM audiometri WHERE registrasi_mcu_id = ?";
    } elseif ($kategori_lower == 'treadmil') {
        $query = "SELECT COUNT(*) as count FROM treadmill WHERE registrasi_mcu_id = ?";
    } else {
        // Kembalikan false jika kategori tidak dikenali
        return false;
    }
    
    $stmt = $koneksi->prepare($query);
    if ($stmt) {
        // Radiologi dan Laboratorium memerlukan parameter tambahan
        if ($kategori_lower == 'radiologi') {
            $stmt->bind_param("ii", $registrasiId, $tindakan_id);
        } elseif ($kategori_lower == 'laboratorium') {
            $stmt->bind_param("s", $no_rkm_medis);
        } else {
            $stmt->bind_param("i", $registrasiId);
        }
        
        $stmt->execute();
        $result = $stmt->get_result();
        $count = 0;
        if($row = $result->fetch_assoc()){
            $count = $row['count'];
        }
        $stmt->close();
        
        return $count > 0;
    }
    return false;
}

/**
 * Helper function untuk mendapatkan badge status
 */
function getStatusBadge($koneksi, $registrasiId, $noRkmMedis, $tindakanList, $kategori, $namaSpesifik = null) {
    $found = false;
    foreach ($tindakanList as $tindakan) {
        if (strtolower($tindakan['kategori']) == strtolower($kategori)) {
            // Jika ada nama spesifik (untuk radiologi), cocokkan
            if ($namaSpesifik && stripos($tindakan['nama_tindakan'], $namaSpesifik) === false) {
                continue;
            }
            $found = true;
            if (checkSpecificPemeriksaanResult($koneksi, $registrasiId, $noRkmMedis, $tindakan['id'], $tindakan['kategori'])) {
                return '<span class="badge badge-success font-weight-bold">Sudah</span>';
            } else {
                return '<span class="badge badge-danger font-weight-bold">Belum</span>';
            }
            break;
        }
    }
    return $found ? '<span class="badge badge-danger font-weight-bold">Belum</span>' : '<span class="text-muted">-</span>';
}


// ===================================================================
// 6. EXPORT HANDLERS
// ===================================================================

// --- Export to Excel (FIXED: NIK as Text) ---
if ($export_type === 'excel') {
    require_once '../vendor/autoload.php';

    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->getPageSetup()->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE);
    
    $spreadsheet->getProperties()->setCreator("MCU System")->setTitle("Data Monitoring Pemeriksaan " . $company_name);
    
    // Judul Tabel
    $header_style = [
        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
        'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'color' => ['rgb' => '4e73df']],
        'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER]
    ];

    $row = 5;
    $sheet->setCellValue('A' . $row, 'No')->setCellValue('B' . $row, 'Nama Karyawan')->setCellValue('C' . $row, 'NIK');
    $sheet->setCellValue('D' . $row, 'Pemeriksaan Fisik')->setCellValue('E' . $row, 'Laboratorium')->setCellValue('F' . $row, 'Radiologi Thorax');
    $sheet->setCellValue('G' . $row, 'Radiologi USG')->setCellValue('H' . $row, 'Audiometri')->setCellValue('I' . $row, 'Spirometri');
    $sheet->setCellValue('J' . $row, 'EKG')->setCellValue('K' . $row, 'Treadmill');

    $sheet->getStyle('A' . $row . ':K' . $row)->applyFromArray($header_style);
    
    $dataRow = $row + 1; $no = 1;
    foreach ($employees as $reg) {
        $status_fisik = getStatusText($koneksi, $reg['registrasi_id'], $reg['no_rkm_medis'], $reg['tindakan_diikuti'], 'pemeriksaan fisik');
        $status_lab = getStatusText($koneksi, $reg['registrasi_id'], $reg['no_rkm_medis'], $reg['tindakan_diikuti'], 'laboratorium');
        $status_thorax = getStatusText($koneksi, $reg['registrasi_id'], $reg['no_rkm_medis'], $reg['tindakan_diikuti'], 'radiologi', 'THORAX');
        $status_usg = getStatusText($koneksi, $reg['registrasi_id'], $reg['no_rkm_medis'], $reg['tindakan_diikuti'], 'radiologi', 'USG');
        $status_audi = getStatusText($koneksi, $reg['registrasi_id'], $reg['no_rkm_medis'], $reg['tindakan_diikuti'], 'audiometri');
        $status_spiro = getStatusText($koneksi, $reg['registrasi_id'], $reg['no_rkm_medis'], $reg['tindakan_diikuti'], 'spirometri');
        $status_ekg = getStatusText($koneksi, $reg['registrasi_id'], $reg['no_rkm_medis'], $reg['tindakan_diikuti'], 'ekg');
        $status_treadmill = getStatusText($koneksi, $reg['registrasi_id'], $reg['no_rkm_medis'], $reg['tindakan_diikuti'], 'treadmil');

        $sheet->setCellValue('A' . $dataRow, $no)
              ->setCellValue('B' . $dataRow, $reg['nm_pasien'])
              ->setCellValueExplicit('C' . $dataRow, $reg['nik'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING); // PERBAIKAN: Set NIK sebagai string
        $sheet->setCellValue('D' . $dataRow, $status_fisik)->setCellValue('E' . $dataRow, $status_lab);
        $sheet->setCellValue('F' . $dataRow, $status_thorax)->setCellValue('G' . $dataRow, $status_usg);
        $sheet->setCellValue('H' . $dataRow, $status_audi)->setCellValue('I' . $dataRow, $status_spiro);
        $sheet->setCellValue('J' . $dataRow, $status_ekg)->setCellValue('K' . $dataRow, $status_treadmill);
        $dataRow++; $no++;
    }
    
    foreach (range('A', 'K') as $columnID) $sheet->getColumnDimension($columnID)->setAutoSize(true);

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment;filename="Data_Monitoring_Pemeriksaan_' . $company_name . '_' . date('d-m-Y') . '.xlsx"');
    header('Cache-Control: max-age=0');
    
    $writer = \PhpOffice\PhpSpreadsheet\IOFactory::createWriter($spreadsheet, 'Xlsx');
    $writer->save('php://output');
    exit;
}

// --- Export to PDF (FIXED: Landscape) ---
if ($export_type === 'pdf') {
    require_once '../vendor/autoload.php';
    
    try {
        // PERBAIKAN: Set orientasi ke Landscape di constructor
        $pdf = new TCPDF('L', PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);

        $pdf->SetHeaderData('', 0, 'Data Monitoring Pemeriksaan ' . $company_name, 'Kode Perusahaan: ' . $company_id . "\nTanggal Export: " . date('d/m/Y H:i:s'));

        $pdf->setHeaderFont(Array(PDF_FONT_NAME_MAIN, '', PDF_FONT_SIZE_MAIN)); 
        $pdf->setFooterFont(Array(PDF_FONT_NAME_DATA, '', PDF_FONT_SIZE_DATA));
        $pdf->SetDefaultMonospacedFont(PDF_FONT_MONOSPACED); 
        $pdf->SetMargins(PDF_MARGIN_LEFT, PDF_MARGIN_TOP, PDF_MARGIN_RIGHT);
        $pdf->SetHeaderMargin(PDF_MARGIN_HEADER); 
        $pdf->SetFooterMargin(PDF_MARGIN_FOOTER);
        $pdf->SetAutoPageBreak(TRUE, PDF_MARGIN_BOTTOM); 
        $pdf->setImageScale(PDF_IMAGE_SCALE_RATIO);
        $pdf->AddPage(); 
        $pdf->SetFont('helvetica', '', 9);
        
        // Header Tabel
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(10, 7, 'No', 1, 0, 'C'); $pdf->Cell(35, 7, 'Nama Karyawan', 1, 0, 'C'); $pdf->Cell(25, 7, 'NIK', 1, 0, 'C');
        $pdf->Cell(25, 7, 'Pem. Fisik', 1, 0, 'C'); $pdf->Cell(25, 7, 'Laboratorium', 1, 0, 'C');
        $pdf->Cell(25, 7, 'Rad. Thorax', 1, 0, 'C'); $pdf->Cell(25, 7, 'Rad. USG', 1, 0, 'C');
        $pdf->Cell(25, 7, 'Audiometri', 1, 0, 'C'); $pdf->Cell(25, 7, 'Spirometri', 1, 0, 'C');
        $pdf->Cell(20, 7, 'EKG', 1, 0, 'C'); $pdf->Cell(25, 7, 'Treadmill', 1, 1, 'C');
        $pdf->Ln(2);

        // Data Tabel
        $pdf->SetFont('helvetica', '', 9); $no = 1;
        foreach ($employees as $reg) {
            $status_fisik = getStatusText($koneksi, $reg['registrasi_id'], $reg['no_rkm_medis'], $reg['tindakan_diikuti'], 'pemeriksaan fisik');
            $status_lab = getStatusText($koneksi, $reg['registrasi_id'], $reg['no_rkm_medis'], $reg['tindakan_diikuti'], 'laboratorium');
            $status_thorax = getStatusText($koneksi, $reg['registrasi_id'], $reg['no_rkm_medis'], $reg['tindakan_diikuti'], 'radiologi', 'THORAX');
            $status_usg = getStatusText($koneksi, $reg['registrasi_id'], $reg['no_rkm_medis'], $reg['tindakan_diikuti'], 'radiologi', 'USG');
            $status_audi = getStatusText($koneksi, $reg['registrasi_id'], $reg['no_rkm_medis'], $reg['tindakan_diikuti'], 'audiometri');
            $status_spiro = getStatusText($koneksi, $reg['registrasi_id'], $reg['no_rkm_medis'], $reg['tindakan_diikuti'], 'spirometri');
            $status_ekg = getStatusText($koneksi, $reg['registrasi_id'], $reg['no_rkm_medis'], $reg['tindakan_diikuti'], 'ekg');
            $status_treadmill = getStatusText($koneksi, $reg['registrasi_id'], $reg['no_rkm_medis'], $reg['tindakan_diikuti'], 'treadmil');
            
            $pdf->Cell(10, 7, $no, 1, 0, 'C'); $pdf->Cell(35, 7, $reg['nm_pasien'], 1, 0, 'L'); $pdf->Cell(25, 7, $reg['nik'], 1, 0, 'C');
            $pdf->Cell(25, 7, $status_fisik, 1, 0, 'C'); $pdf->Cell(25, 7, $status_lab, 1, 0, 'C');
            $pdf->Cell(25, 7, $status_thorax, 1, 0, 'C'); $pdf->Cell(25, 7, $status_usg, 1, 0, 'C');
            $pdf->Cell(25, 7, $status_audi, 1, 0, 'C'); $pdf->Cell(25, 7, $status_spiro, 1, 0, 'C');
            $pdf->Cell(20, 7, $status_ekg, 1, 0, 'C'); $pdf->Cell(25, 7, $status_treadmill, 1, 1, 'C');
            $no++;
        }
        $pdf->Output('Data_Monitoring_Pemeriksaan_' . $company_name . '_' . date('d-m-Y') . '.pdf', 'D');
        exit;
    } catch (Exception $e) {
        echo "Terjadi kesalahan saat membuat PDF: " . $e->getMessage();
        exit;
    }
}

/**
 * Helper function untuk mendapatkan teks status (Sudah/Belum/-)
 */
function getStatusText($koneksi, $registrasiId, $noRkmMedis, $tindakanList, $kategori, $namaSpesifik = null) {
    $found = false;
    foreach ($tindakanList as $tindakan) {
        if (strtolower($tindakan['kategori']) == strtolower($kategori)) {
            // Jika ada nama spesifik (untuk radiologi), cocokkan
            if ($namaSpesifik && stripos($tindakan['nama_tindakan'], $namaSpesifik) === false) {
                continue;
            }
            if (checkSpecificPemeriksaanResult($koneksi, $registrasiId, $noRkmMedis, $tindakan['id'], $tindakan['kategori'])) {
                return 'Sudah';
            } else {
                return 'Belum';
            }
            $found = true;
            break;
        }
    }
    return $found ? 'Belum' : '-';
}

// ===================================================================
// 7. HTML TEMPLATE INCLUDES
// ===================================================================
require_once 'header_perusahaan.php';
require_once 'sidebar_perusahaan.php';
require_once 'navbar_perusahaan.php';
?>

<!-- Main Content -->
<div id="content" class="container-fluid">

    <!-- Page Heading -->
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">
            <i class="fas fa-clipboard-list mr-2"></i>Monitoring Pemeriksaan MCU
        </h1>
        <div class="text-right">
            <span class="text-gray-600 font-weight-bold">
                <?= htmlspecialchars($company_name) ?> (<?= htmlspecialchars($company_id) ?>)
            </span>
        </div>
    </div>

    <!-- Filter Section -->
    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">
                <i class="fas fa-filter mr-2"></i>Filter Data
            </h6>
        </div>
        <div class="card-body">
            <form method="get" action="">
                <div class="row align-items-end">
                    <div class="col-md-4 mb-3">
                        <label for="search" class="form-label font-weight-bold">Cari Karyawan</label>
                        <div class="input-group">
                            <input type="text" name="search" class="form-control" placeholder="Nama, NIK, No. RM..." value="<?= htmlspecialchars($search) ?>">
                            <div class="input-group-append"><button class="btn btn-primary" type="submit"><i class="fas fa-search"></i></button></div>
                        </div>
                    </div>
                    <div class="col-md-2 mb-3">
                        <label for="filter_tanggal" class="form-label font-weight-bold">Tanggal</label>
                        <input type="date" name="filter_tanggal" class="form-control" value="<?= htmlspecialchars($filter_tanggal) ?>">
                    </div>
                    <div class="col-md-2 mb-3">
                        <label for="filter_bulan" class="form-label font-weight-bold">Bulan</label>
                        <select name="filter_bulan" class="form-control">
                            <option value="">Semua</option>
                            <?php for ($i = 1; $i <= 12; $i++) : ?>
                                <option value="<?= $i ?>" <?= ($filter_bulan == $i) ? 'selected' : '' ?>><?= date('F', mktime(0, 0, 0, $i, 1)) ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="col-md-2 mb-3">
                        <label for="filter_tahun" class="form-label font-weight-bold">Tahun</label>
                        <select name="filter_tahun" class="form-control">
                            <option value="">Semua</option>
                            <?php for ($i = date('Y'); $i >= date('Y') - 5; $i--) : ?>
                                <option value="<?= $i ?>" <?= ($filter_tahun == $i) ? 'selected' : '' ?>><?= $i ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="col-md-2 mb-3">
                        <a href="monitoring_pemeriksaan.php" class="btn btn-secondary btn-block"><i class="fas fa-redo mr-1"></i>Reset</a>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Data Table -->
    <div class="card shadow mb-4">
        <div class="card-header py-3 d-flex justify-content-between align-items-center">
            <h6 class="m-0 font-weight-bold text-primary">Status Pemeriksaan Karyawan</h6>
            <div class="dropdown">
                <button class="btn btn-sm btn-primary dropdown-toggle" type="button" id="exportDropdown" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                    <i class="fas fa-download mr-1"></i> Export Data
                </button>
                <div class="dropdown-menu dropdown-menu-right" aria-labelledby="exportDropdown">
                    <a class="dropdown-item" href="?export=excel&<?= http_build_query($_GET) ?>"><i class="fas fa-file-excel text-success mr-2"></i> Export ke Excel</a>
                    <a class="dropdown-item" href="?export=pdf&<?= http_build_query($_GET) ?>"><i class="fas fa-file-pdf text-danger mr-2"></i> Export ke PDF</a>
                </div>
            </div>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered table-hover" width="100%" cellspacing="0">
                    <thead class="bg-primary text-white">
                        <tr>
                            <th width="5%">No</th>
                            <th width="20%">Nama Karyawan</th>
                            <th width="15%">NIK</th>
                            <th width="8%">Pemeriksaan Fisik</th>
                            <th width="8%">Laboratorium</th>
                            <th width="8%">Radiologi Thorax</th>
                            <th width="8%">USG</th>
                            <th width="8%">Audiometri</th>
                            <th width="8%">Spirometri</th>
                            <th width="7%">EKG</th>
                            <th width="8%">Treadmill</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($employees)): ?>
                            <tr>
                                <td colspan="11" class="text-center text-muted py-4">Tidak ada data karyawan yang ditemukan.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($employees as $index => $employee): ?>
                                <tr>
                                    <td><?= $index + 1 ?></td>
                                    <td><?= htmlspecialchars($employee['nm_pasien']) ?></td>
                                    <td><?= htmlspecialchars($employee['nik']) ?></td>
                                    
                                    <!-- Kolom Pemeriksaan Fisik -->
                                    <td class="text-center"><?= getStatusBadge($koneksi, $employee['registrasi_id'], $employee['no_rkm_medis'], $employee['tindakan_diikuti'], 'pemeriksaan fisik') ?></td>
                                    
                                    <!-- Kolom Laboratorium -->
                                    <td class="text-center"><?= getStatusBadge($koneksi, $employee['registrasi_id'], $employee['no_rkm_medis'], $employee['tindakan_diikuti'], 'laboratorium') ?></td>
                                    
                                    <!-- Kolom Radiologi Thorax -->
                                    <td class="text-center"><?= getStatusBadge($koneksi, $employee['registrasi_id'], $employee['no_rkm_medis'], $employee['tindakan_diikuti'], 'radiologi', 'THORAX') ?></td>

                                    <!-- Kolom Radiologi USG -->
                                    <td class="text-center"><?= getStatusBadge($koneksi, $employee['registrasi_id'], $employee['no_rkm_medis'], $employee['tindakan_diikuti'], 'radiologi', 'USG') ?></td>
                                    
                                    <!-- Kolom Audiometri -->
                                    <td class="text-center"><?= getStatusBadge($koneksi, $employee['registrasi_id'], $employee['no_rkm_medis'], $employee['tindakan_diikuti'], 'audiometri') ?></td>
                                    
                                    <!-- Kolom Spirometri -->
                                    <td class="text-center"><?= getStatusBadge($koneksi, $employee['registrasi_id'], $employee['no_rkm_medis'], $employee['tindakan_diikuti'], 'spirometri') ?></td>
                                    
                                    <!-- Kolom EKG -->
                                    <td class="text-center"><?= getStatusBadge($koneksi, $employee['registrasi_id'], $employee['no_rkm_medis'], $employee['tindakan_diikuti'], 'ekg') ?></td>
                                    
                                    <!-- Kolom Treadmill -->
                                    <td class="text-center"><?= getStatusBadge($koneksi, $employee['registrasi_id'], $employee['no_rkm_medis'], $employee['tindakan_diikuti'], 'treadmil') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Pagination -->
    <?php if ($total_pages > 1): ?>
    <div class="row">
        <div class="col-12">
            <nav aria-label="Page navigation" class="pagination-container">
                <ul class="pagination justify-content-center">
                    <?php 
                    $current_url = $_SERVER['REQUEST_URI'];
                    $url_parts = parse_url($current_url);
                    
                    $query_params = [];
                    if (isset($url_parts['query'])) {
                        parse_str($url_parts['query'], $query_params);
                    }
                    
                    unset($query_params['page']);
                    $query_string = http_build_query($query_params);
                    $separator = !empty($query_string) ? '&' : '?';
                    $base_url = $url_parts['path'] . (!empty($query_string) ? '?' . $query_string : '');
                    ?>
                    
                    <li class="page-item <?= ($page == 1) ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= $base_url ?><?= $separator ?>page=1" tabindex="-1">Awal</a>
                    </li>
                    <li class="page-item <?= ($page == 1) ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= $base_url ?><?= $separator ?>page=<?= ($page - 1) ?>">&laquo;</a>
                    </li>

                    <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                        <li class="page-item <?= ($i == $page) ? 'active' : '' ?>">
                            <a class="page-link" href="<?= $base_url ?><?= $separator ?>page=<?= $i ?>"><?= $i ?></a>
                        </li>
                    <?php endfor; ?>

                    <li class="page-item <?= ($page == $total_pages) ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= $base_url ?><?= $separator ?>page=<?= ($page + 1) ?>">&raquo;</a>
                    </li>
                    <li class="page-item <?= ($page == $total_pages) ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= $base_url ?><?= $separator ?>page=<?= $total_pages ?>">Akhir</a>
                    </li>
                </ul>
            </nav>
        </div>
    </div>
    <?php endif; ?>

</div>

<?php require_once 'footer_perusahaan.php'; $koneksi->close(); ?>
