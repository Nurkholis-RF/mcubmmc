<?php
// ===================================================================
// 1. INITIALIZATION, SECURITY, & CONFIGURATION
// ===================================================================
error_reporting(E_ALL);
ini_set('display_errors', 1); // Diubah ke 1 untuk sementara, agar error terlihat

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
 $filter_status = isset($_GET['filter_status']) ? $_GET['filter_status'] : '';

// Check for export requests
 $export_type = isset($_GET['export']) ? $_GET['export'] : '';

// --- PERUBAHAN PAGINATION: LOGIKA PAGINATION DI-AKTIFKAN KEMBALI ---
// Pagination settings
 $per_page = 25; // Ubah menjadi 25 data per halaman
 $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($page < 1) $page = 1;
 $offset = ($page - 1) * $per_page;

// ===================================================================
// 4. GET SUMMARY STATISTICS
// ===================================================================
 $stats = [];
 $total_query = "SELECT COUNT(*) as total FROM registrasi_mcu WHERE kode_perusahaan = ?";
 $stmt = $koneksi->prepare($total_query);
 $stmt->bind_param("s", $company_id);
 $stmt->execute();
 $stats['total'] = $stmt->get_result()->fetch_assoc()['total'];
 $stmt->close();

// Query untuk "Selesai Pemeriksaan" (hanya yang is_complete = 1)
 $completed_query = "SELECT COUNT(*) as total FROM registrasi_mcu rm 
                  JOIN resume_medis res ON rm.id = res.registrasi_mcu_id 
                  WHERE rm.kode_perusahaan = ? AND res.is_complete = 1";
 $stmt = $koneksi->prepare($completed_query);
 $stmt->bind_param("s", $company_id);
 $stmt->execute();
 $stats['completed'] = $stmt->get_result()->fetch_assoc()['total'];
 $stmt->close();

// PERUBAHAN 1: Query baru untuk "Menunggu Resume Akhir" (is_complete = 0)
 $waiting_resume_query = "SELECT COUNT(*) as total FROM registrasi_mcu rm 
                     JOIN resume_medis res ON rm.id = res.registrasi_mcu_id 
                     WHERE rm.kode_perusahaan = ? AND res.is_complete = 0";
 $stmt = $koneksi->prepare($waiting_resume_query);
 $stmt->bind_param("s", $company_id);
 $stmt->execute();
 $stats['waiting_resume'] = $stmt->get_result()->fetch_assoc()['total'];
 $stmt->close();

// "Dalam Proses" adalah total dikurangi yang sudah selesai
 $stats['in_progress'] = $stats['total'] - $stats['completed'];

// ===================================================================
// 5. MAIN DATA QUERY (OPTIMIZED WITH SINGLE JOIN)
// ===================================================================
 $registrations = [];
 $query = "SELECT 
        rm.id,
        rm.no_rkm_medis,
        p.nm_pasien,
        p.no_ktp,
        p.no_tlp,
        rm.tanggal,
        rm.paket_id,
        pk.nama_paket,
        rm.tindakan_ids,
        rm.total_harga,
        rm.created_at,
        -- COUNT all related examination data in one go for performance
        IF(soap.id IS NOT NULL, 1, 0) AS has_pemfisik,
        IF(hl.id IS NOT NULL, 1, 0) AS has_lab,
        IF(rad.id IS NOT NULL, 1, 0) AS has_rad,
        IF(ekg.id IS NOT NULL, 1, 0) AS has_ekg,
        IF(spiro.id IS NOT NULL, 1, 0) AS has_spiro,
        IF(treadmill.id IS NOT NULL, 1, 0) AS has_treadmill,
        IF(audiometri.id IS NOT NULL, 1, 0) AS has_audiometri,
        IF(srq20.id IS NOT NULL, 1, 0) AS has_srq20,
        IF(srq29.id IS NOT NULL, 1, 0) AS has_srq29,
        IF(cardio.id IS NOT NULL, 1, 0) AS has_cardiovascular,
        IF(napfa.id IS NOT NULL, 1, 0) AS has_napfa,
        IF(sdsk.id IS NOT NULL, 1, 0) AS has_sdsk,
        IF(resume.id IS NOT NULL, 1, 0) AS has_resume,
        IF(resume.is_complete = 1, 1, 0) AS has_complete_resume
      FROM registrasi_mcu rm
      JOIN pasien p ON rm.no_rkm_medis = p.no_rkm_medis
      LEFT JOIN paket pk ON rm.paket_id = pk.id
      -- LEFT JOINS to check examination existence
      LEFT JOIN soap ON rm.id = soap.registrasi_mcu_id
      LEFT JOIN hasil_laboratorium hl ON rm.no_rkm_medis = hl.no_rekam_medis
      LEFT JOIN radiologi rad ON rm.id = rad.registrasi_mcu_id
      LEFT JOIN ekg ON rm.id = ekg.registrasi_mcu_id
      LEFT JOIN spirometri spiro ON rm.id = spiro.registrasi_mcu_id
      LEFT JOIN treadmill ON rm.id = treadmill.registrasi_mcu_id
      LEFT JOIN audiometri ON rm.id = audiometri.registrasi_mcu_id
      LEFT JOIN srq20 ON rm.id = srq20.registrasi_mcu_id
      LEFT JOIN srq29 ON rm.id = srq29.registrasi_mcu_id
      LEFT JOIN cardiovascular_scores cardio ON rm.id = cardio.registrasi_mcu_id
      LEFT JOIN napfa_results napfa ON rm.id = napfa.registrasi_mcu_id
      LEFT JOIN sdsk ON rm.id = sdsk.registrasi_mcu_id
      LEFT JOIN resume_medis resume ON rm.id = resume.registrasi_mcu_id
      WHERE rm.kode_perusahaan = ?";

// Add search conditions
if (!empty($search)) {
    $query .= " AND (rm.no_rkm_medis LIKE '%$search%' OR p.nm_pasien LIKE '%$search%' OR p.no_ktp LIKE '%$search%' OR p.no_tlp LIKE '%$search%')";
}

// Add date filter conditions
if (!empty($filter_tanggal)) {
    $query .= " AND DATE(rm.tanggal) = '$filter_tanggal'";
}
if ($filter_bulan > 0 && $filter_bulan <= 12) {
    $query .= " AND MONTH(rm.tanggal) = '$filter_bulan'";
}
if ($filter_tahun > 0) {
    $query .= " AND YEAR(rm.tanggal) = '$filter_tahun'";
}

// Add status filter conditions
if ($filter_status == 'completed') {
    $query .= " AND resume.id IS NOT NULL AND resume.is_complete = 1";
} elseif ($filter_status == 'in_progress') {
    $query .= " AND resume.id IS NULL";
// PERUBAHAN 2: Tambahkan kondisi filter untuk "Menunggu Resume Akhir"
} elseif ($filter_status == 'waiting_resume') {
    $query .= " AND resume.id IS NOT NULL AND resume.is_complete = 0";
}

// --- PERUBAHAN PAGINATION: TAMBAHKAN LIMIT UNTUK TAMPILAN NORMAL ---
// For export, get all data without pagination
if ($export_type) {
    $query .= " GROUP BY rm.id ORDER BY rm.tanggal DESC, rm.created_at DESC";
} else {
    // Tambahkan LIMIT untuk menampilkan data per halaman
    $query .= " GROUP BY rm.id ORDER BY rm.tanggal DESC, rm.created_at DESC LIMIT $offset, $per_page";
}

 $stmt = $koneksi->prepare($query);
if ($stmt) {
    $stmt->bind_param("s", $company_id);
    if ($stmt->execute()) {
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            // Decode procedure IDs and get details
            $procedure_ids = !empty($row['tindakan_ids']) ? explode(',', $row['tindakan_ids']) : [];
            $row['procedures'] = getProcedureDetails($koneksi, $procedure_ids, $row['paket_id']);
            $registrations[] = $row;
        }
    } else {
        error_log("Error executing registration query: " . $stmt->error);
    }
    $stmt->close();
} else {
    error_log("Error preparing registration query: " . $koneksi->error);
}

// --- PERUBAHAN PAGINATION: AKTIFKAN KEMBALI PERHITUNGAN TOTAL PAGES ---
// Get total rows for pagination
// Buat query untuk menghitung total baris berdasarkan filter yang sama
 $count_query = "SELECT COUNT(DISTINCT rm.id) as total FROM registrasi_mcu rm
               JOIN pasien p ON rm.no_rkm_medis = p.no_rkm_medis
               LEFT JOIN resume_medis resume ON rm.id = resume.registrasi_mcu_id
               WHERE rm.kode_perusahaan = ?";

// Tambahkan kondisi filter yang sama ke query hitung
if (!empty($search)) {
    $count_query .= " AND (rm.no_rkm_medis LIKE '%$search%' OR p.nm_pasien LIKE '%$search%' OR p.no_ktp LIKE '%$search%' OR p.no_tlp LIKE '%$search%')";
}
if (!empty($filter_tanggal)) {
    $count_query .= " AND DATE(rm.tanggal) = '$filter_tanggal'";
}
if ($filter_bulan > 0 && $filter_bulan <= 12) {
    $count_query .= " AND MONTH(rm.tanggal) = '$filter_bulan'";
}
if ($filter_tahun > 0) {
    $count_query .= " AND YEAR(rm.tanggal) = '$filter_tahun'";
}
if ($filter_status == 'completed') {
    $count_query .= " AND resume.id IS NOT NULL AND resume.is_complete = 1";
} elseif ($filter_status == 'in_progress') {
    $count_query .= " AND resume.id IS NULL";
} elseif ($filter_status == 'waiting_resume') {
    $count_query .= " AND resume.id IS NOT NULL AND resume.is_complete = 0";
}

 $stmt_count = $koneksi->prepare($count_query);
 $stmt_count->bind_param("s", $company_id);
 $stmt_count->execute();
 $total_rows_result = $stmt_count->get_result();
 $total_rows = $total_rows_result->fetch_assoc()['total'];
 $stmt_count->close();

 $total_pages = ceil($total_rows / $per_page);


// ===================================================================
// 6. HELPER FUNCTIONS
// ===================================================================

function getProcedureDetails($koneksi, $procedure_ids, $package_id) {
    $procedures = [];
    if ($package_id) {
        $pkg_query = "SELECT t.id, t.nama_tindakan, t.kategori FROM paket_detail pd JOIN tindakan t ON pd.tindakan_id = t.id WHERE pd.paket_id = ?";
        $stmt = $koneksi->prepare($pkg_query);
        $stmt->bind_param("i", $package_id);
        $stmt->execute();
        $procedures = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    } elseif (!empty($procedure_ids)) {
        $ids = array_map('intval', $procedure_ids);
        $query = "SELECT id, nama_tindakan, kategori FROM tindakan WHERE id IN (" . implode(',', $ids) . ")";
        $procedures = $koneksi->query($query)->fetch_all(MYSQLI_ASSOC);
    }
    return $procedures;
}

function getRequestedExamTypes($procedures) {
    $category_to_exam = [
        'Pemeriksaan Fisik' => 'has_pemfisik', 'Laboratorium' => 'has_lab', 'Radiologi' => 'has_rad',
        'EKG' => 'has_ekg', 'Spirometri' => 'has_spiro', 'Treadmil' => 'has_treadmill',
        'Audiometri' => 'has_audiometri', 'SRQ20' => 'has_srq20', 'SRQ29' => 'has_srq29',
        'Cardiovascular' => 'has_cardiovascular', 'Napfa' => 'has_napfa', 'SDSK' => 'has_sdsk'
    ];
    $requested_exams = [];
    foreach ($procedures as $procedure) {
        $kategori = $procedure['kategori'];
        if ($kategori && isset($category_to_exam[$kategori])) {
            $requested_exams[] = $category_to_exam[$kategori];
        }
    }
    return array_unique($requested_exams);
}

// ===================================================================
// 7. EXPORT HANDLERS
// ===================================================================

// --- Export to Excel (FIXED: Using PhpSpreadsheet & NIK as Text) ---
if ($export_type === 'excel') {
    require_once '../vendor/autoload.php';

    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    
    $spreadsheet->getProperties()->setCreator("MCU System")->setTitle("Data Registrasi MCU " . $company_name);
    $sheet->setCellValue('A1', 'DATA REGISTRASI MCU ' . strtoupper($company_name))->setCellValue('A2', 'Kode Perusahaan: ' . $company_id)->setCellValue('A3', 'Tanggal Export: ' . date('d/m/Y H:i:s'));

    $row = 5;
    $sheet->setCellValue('A' . $row, 'No')->setCellValue('B' . $row, 'Tanggal')->setCellValue('C' . $row, 'No. RM')->setCellValue('D' . $row, 'Nama Pasien')->setCellValue('E' . $row, 'No. KTP')->setCellValue('F' . $row, 'No. HP')->setCellValue('G' . $row, 'Paket/Tindakan')->setCellValue('H' . $row, 'Total Harga')->setCellValue('I' . $row, 'Progress')->setCellValue('J' . $row, 'Status Resume');

    $sheet->getStyle('A' . $row . ':J' . $row)->applyFromArray(['fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'color' => ['rgb' => '4361ee']], 'font'  => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']]]);
    
    $dataRow = $row + 1; $no = 1;
    foreach ($registrations as $reg) {
        $requested_exam_types = getRequestedExamTypes($reg['procedures']); $total_requested = count($requested_exam_types); $available_exams = 0;
        foreach ($requested_exam_types as $exam_type) if (isset($reg[$exam_type]) && $reg[$exam_type] > 0) $available_exams++;
        $progress_percentage = $total_requested > 0 ? round(($available_exams / $total_requested) * 100) : 0;
        
        $procedures_text = $reg['paket_id'] ? 'Paket: ' . $reg['nama_paket'] . "\n" : '';
        foreach ($reg['procedures'] as $p) $procedures_text .= '- ' . $p['nama_tindakan'] . ($p['kategori'] ? ' (' . $p['kategori'] . ')' : '') . "\n";

        // Tentukan status resume untuk export
        $resume_status_text = 'Belum Tersedia';
        if ($reg['has_resume']) {
            $resume_status_text = $reg['has_complete_resume'] ? 'Selesai' : 'Menunggu Resume Akhir';
        }

        $sheet->setCellValue('A' . $dataRow, $no)->setCellValue('B' . $dataRow, date('d/m/Y', strtotime($reg['tanggal'])))->setCellValue('C' . $dataRow, $reg['no_rkm_medis'])->setCellValue('D' . $dataRow, $reg['nm_pasien']);
        
        // PERBAIKAN 1: Set NIK as explicit string to avoid scientific notation
        $sheet->setCellValueExplicit('E' . $dataRow, $reg['no_ktp'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        
        $sheet->setCellValue('F' . $dataRow, $reg['no_tlp'])->setCellValue('G' . $dataRow, $procedures_text)->setCellValue('H' . $dataRow, $reg['total_harga'])->setCellValue('I' . $dataRow, $progress_percentage . '% (' . $available_exams . '/' . $total_requested . ' selesai)')->setCellValue('J' . $dataRow, $resume_status_text);
        
        $sheet->getRowDimension($dataRow)->setRowHeight(-1); $dataRow++; $no++;
    }
    
    foreach (range('A', 'J') as $columnID) $sheet->getColumnDimension($columnID)->setAutoSize(true);
    $sheet->getStyle('G')->getAlignment()->setWrapText(true);

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment;filename="Data_Registrasi_MCU_' . $company_name . '_' . date('d-m-Y') . '.xlsx"');
    header('Cache-Control: max-age=0');
    
    $writer = \PhpOffice\PhpSpreadsheet\IOFactory::createWriter($spreadsheet, 'Xlsx');
    $writer->save('php://output');
    exit;
}

// --- Export to PDF (FIXED: Landscape, No Logo, Better Layout, & Correct Page Break) ---
if ($export_type === 'pdf') {
    require_once '../vendor/autoload.php';
    
    try {
        $pdf = new TCPDF('L', PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);

        // Hapus logo dengan mengatur parameter pertama menjadi string kosong
        $pdf->SetHeaderData('', 0, 'Data Registrasi MCU ' . $company_name, 'Kode Perusahaan: ' . $company_id . "\nTanggal Export: " . date('d/m/Y H:i:s'));

        $pdf->setHeaderFont(Array(PDF_FONT_NAME_MAIN, '', PDF_FONT_SIZE_MAIN)); 
        $pdf->setFooterFont(Array(PDF_FONT_NAME_DATA, '', PDF_FONT_SIZE_DATA));
        $pdf->SetDefaultMonospacedFont(PDF_FONT_MONOSPACED); 
        $pdf->SetMargins(PDF_MARGIN_LEFT, PDF_MARGIN_TOP, PDF_MARGIN_RIGHT);
        $pdf->SetHeaderMargin(PDF_MARGIN_HEADER); 
        $pdf->SetFooterMargin(PDF_MARGIN_FOOTER);
        $pdf->SetAutoPageBreak(TRUE, PDF_MARGIN_BOTTOM); 
        $pdf->setImageScale(PDF_IMAGE_SCALE_RATIO);
        $pdf->AddPage(); 
        $pdf->SetFont('helvetica', '', 8); // Mengurangi sedikit ukuran font untuk muat lebih banyak
        
        // Header Tabel
        $pdf->SetFont('helvetica', 'B', 9);
        $pdf->Cell(10, 7, 'No', 1, 0, 'C'); $pdf->Cell(25, 7, 'Tanggal', 1, 0, 'C'); $pdf->Cell(25, 7, 'No. RM', 1, 0, 'C');
        $pdf->Cell(40, 7, 'Nama Pasien', 1, 0, 'C'); $pdf->Cell(30, 7, 'No. KTP', 1, 0, 'C'); $pdf->Cell(25, 7, 'No. HP', 1, 0, 'C');
        $pdf->Cell(45, 7, 'Paket/Tindakan', 1, 0, 'C'); $pdf->Cell(25, 7, 'Total Harga', 1, 0, 'C');
        $pdf->Cell(25, 7, 'Progress', 1, 0, 'C'); $pdf->Cell(30, 7, 'Status Resume', 1, 1, 'C');
        $pdf->Ln(2); // Beri jarak sedikit setelah header

        // Data Tabel
        $pdf->SetFont('helvetica', '', 8); $no = 1;
        foreach ($registrations as $reg) {
            $requested_exam_types = getRequestedExamTypes($reg['procedures']); $total_requested = count($requested_exam_types); $available_exams = 0;
            foreach ($requested_exam_types as $exam_type) if (isset($reg[$exam_type]) && $reg[$exam_type] > 0) $available_exams++;
            $progress_percentage = $total_requested > 0 ? round(($available_exams / $total_requested) * 100) : 0;
            
            // Tentukan status resume untuk export
            $resume_status_text = 'Belum Tersedia';
            if ($reg['has_resume']) {
                $resume_status_text = $reg['has_complete_resume'] ? 'Selesai' : 'Menunggu Resume Akhir';
            }
            
            // Siapkan teks untuk setiap kolom
            $text_no = $no;
            $text_tanggal = date('d/m/Y', strtotime($reg['tanggal']));
            $text_rm = $reg['no_rkm_medis'];
            $text_nama = $reg['nm_pasien'];
            $text_ktp = $reg['no_ktp'];
            $text_hp = $reg['no_tlp'];
            $procedures_text = $reg['paket_id'] ? 'Paket: ' . $reg['nama_paket'] . "\n" : '';
            foreach ($reg['procedures'] as $p) $procedures_text .= '- ' . $p['nama_tindakan'] . "\n";
            $text_procedures = rtrim($procedures_text, "\n");
            $text_harga = number_format($reg['total_harga'], 0, ',', '.');
            $text_progress = $progress_percentage . '% (' . $available_exams . '/' . $total_requested . ' Selesai)';
            $text_resume = $resume_status_text;

            // Hitung tinggi baris secara akurat untuk mencegah tumpang tindih
            $lines_nama = $pdf->getNumLines($text_nama, 40);
            $lines_procedures = $pdf->getNumLines($text_procedures, 45);
            $max_lines = max(1, $lines_nama, $lines_procedures);
            $cell_height = $max_lines * 5.5; // 5.5 adalah tinggi per baris yang baik untuk font size 8

            // PERBAIKAN 2: Gunakan metode yang benar untuk memeriksa page break
            if ($pdf->GetY() + $cell_height > ($pdf->getPageHeight() - $pdf->getBreakMargin())) {
                $pdf->AddPage();
                // Tulis ulang header di halaman baru
                $pdf->SetFont('helvetica', 'B', 9);
                $pdf->Cell(10, 7, 'No', 1, 0, 'C'); $pdf->Cell(25, 7, 'Tanggal', 1, 0, 'C'); $pdf->Cell(25, 7, 'No. RM', 1, 0, 'C');
                $pdf->Cell(40, 7, 'Nama Pasien', 1, 0, 'C'); $pdf->Cell(30, 7, 'No. KTP', 1, 0, 'C'); $pdf->Cell(25, 7, 'No. HP', 1, 0, 'C');
                $pdf->Cell(45, 7, 'Paket/Tindakan', 1, 0, 'C'); $pdf->Cell(25, 7, 'Total Harga', 1, 0, 'C');
                $pdf->Cell(25, 7, 'Progress', 1, 0, 'C'); $pdf->Cell(30, 7, 'Status Resume', 1, 1, 'C');
                $pdf->Ln(2);
                $pdf->SetFont('helvetica', '', 8);
            }
            
            // Gunakan MultiCell dengan tinggi yang sudah dihitung
            $pdf->MultiCell(10, $cell_height, $text_no, 1, 'C', 0, 0); $pdf->MultiCell(25, $cell_height, $text_tanggal, 1, 'C', 0, 0);
            $pdf->MultiCell(25, $cell_height, $text_rm, 1, 'C', 0, 0); $pdf->MultiCell(40, $cell_height, $text_nama, 1, 'L', 0, 0);
            $pdf->MultiCell(30, $cell_height, $text_ktp, 1, 'C', 0, 0); $pdf->MultiCell(25, $cell_height, $text_hp, 1, 'C', 0, 0);
            $pdf->MultiCell(45, $cell_height, $text_procedures, 1, 'L', 0, 0); $pdf->MultiCell(25, $cell_height, $text_harga, 1, 'R', 0, 0);
            $pdf->MultiCell(25, $cell_height, $text_progress, 1, 'C', 0, 0); $pdf->MultiCell(30, $cell_height, $text_resume, 1, 'C', 0, 1);
            $no++;
        }
        $pdf->Output('Data_Registrasi_MCU_' . $company_name . '_' . date('d-m-Y') . '.pdf', 'D');
        exit;
    } catch (Exception $e) {
        // Catch any exceptions and display error
        echo "Terjadi kesalahan saat membuat PDF: " . $e->getMessage();
        exit;
    }
}

// ===================================================================
// 8. HTML TEMPLATE INCLUDES
// ===================================================================
require_once 'header_perusahaan.php';
require_once 'sidebar_perusahaan.php';
require_once 'navbar_perusahaan.php';
?>

<style>
    :root {
        --primary-color: #4e73df;
        --success-color: #1cc88a;
        --info-color: #36b9cc;
        --warning-color: #f6c23e;
        --secondary-color: #858796;
        --light-bg: #f8f9fc;
        --white: #ffffff;
    }

    body {
        background-color: var(--light-bg);
    }

    /* --- Card Styling --- */
    .card {
        border: none;
        border-radius: 0.5rem;
        transition: all 0.3s ease-in-out;
    }
    .card-header {
        background-color: var(--white);
        border-bottom: 1px solid #e3e6f0;
        font-weight: 700;
    }
    .card.border-left-primary { border-left: 0.25rem solid var(--primary-color) !important; }
    .card.border-left-success { border-left: 0.25rem solid var(--success-color) !important; }
    .card.border-left-warning { border-left: 0.25rem solid var(--warning-color) !important; }
    .card.border-left-info { border-left: 0.25rem solid var(--info-color) !important; }

    /* --- Table Styling --- */
    .table {
        margin-bottom: 0;
    }
    .thead th {
        border-top: none;
        font-weight: 600;
        text-transform: uppercase;
        font-size: 0.85rem;
        letter-spacing: 0.5px;
        background-color: var(--light-bg);
    }
    .table-hover tbody tr:hover {
        background-color: rgba(0, 0, 0, 0.03);
    }
    .table td, .table th {
        vertical-align: middle;
    }

    /* --- Custom style for Paket/Tindakan column --- */
    .text-truncate-procedures {
        max-width: 300px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        cursor: help;
    }

    /* --- Progress Bar --- */
    .progress {
        height: 8px;
        border-radius: 0.35rem;
        background-color: #e9ecef;
    }
    .progress-bar {
        border-radius: 0.35rem;
    }
    
    /* --- Custom Pagination --- */
    .pagination-container .page-link {
        color: var(--primary-color);
        border-color: #dee2e6;
    }
    .pagination-container .page-item.active .page-link {
        background-color: var(--primary-color);
        border-color: var(--primary-color);
    }
    .pagination-container .page-link:hover {
        color: var(--info-color);
        background-color: #e9ecef;
        border-color: #dee2e6;
    }

</style>

<!-- Main Content -->
<div id="content" class="container-fluid">

    <!-- Page Heading -->
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">
            <i class="fas fa-users-cog mr-2"></i>Data Karyawan Terdaftar
        </h1>
        <div class="text-right">
            <span class="text-gray-600 font-weight-bold">
                <?= htmlspecialchars($company_name) ?> (<?= htmlspecialchars($company_id) ?>)
            </span>
        </div>
    </div>

    <!-- Summary Cards -->
    <div class="row mb-4">
        <!-- Mengubah grid menjadi col-xl-3 agar muat 4 kartu dalam satu baris di layar besar -->
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-primary shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Total Registrasi</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?= number_format($stats['total'], 0, ',', '.') ?></div>
                        </div>
                        <div class="col-auto"><i class="fas fa-clipboard-list fa-2x text-gray-300"></i></div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-success shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Selesai</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?= number_format($stats['completed'], 0, ',', '.') ?></div>
                        </div>
                        <div class="col-auto"><i class="fas fa-check-circle fa-2x text-gray-300"></i></div>
                    </div>
                </div>
            </div>
        </div>
        <!-- PERUBAHAN 3: Kartu baru untuk "Menunggu Resume Akhir" -->
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-info shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Menunggu Resume Akhir</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?= number_format($stats['waiting_resume'], 0, ',', '.') ?></div>
                        </div>
                        <div class="col-auto"><i class="fas fa-clock fa-2x text-gray-300"></i></div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-warning shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Dalam Proses</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?= number_format($stats['in_progress'], 0, ',', '.') ?></div>
                        </div>
                        <div class="col-auto"><i class="fas fa-hourglass-half fa-2x text-gray-300"></i></div>
                    </div>
                </div>
            </div>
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
                        <label for="search" class="form-label font-weight-bold">Cari Pasien</label>
                        <div class="input-group">
                            <input type="text" name="search" class="form-control" placeholder="No RM, Nama, KTP..." value="<?= htmlspecialchars($search) ?>">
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
                        <label for="filter_status" class="form-label font-weight-bold">Status</label>
                        <select name="filter_status" class="form-control">
                            <option value="">Semua</option>
                            <option value="completed" <?= ($filter_status == 'completed') ? 'selected' : '' ?>>Selesai</option>
                            <option value="waiting_resume" <?= ($filter_status == 'waiting_resume') ? 'selected' : '' ?>>Menunggu Resume Akhir</option>
                            <option value="in_progress" <?= ($filter_status == 'in_progress') ? 'selected' : '' ?>>Proses</option>
                        </select>
                    </div>
                </div>
                <div class="row">
                    <div class="col-12 text-right">
                        <button type="submit" class="btn btn-success"><i class="fas fa-filter mr-1"></i>Terapkan</button>
                        <a href="karyawan_terdaftar.php" class="btn btn-secondary ml-2"><i class="fas fa-redo mr-1"></i>Reset</a>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Data Table -->
    <div class="card shadow mb-4">
        <div class="card-header py-3 d-flex justify-content-between align-items-center">
            <h6 class="m-0 font-weight-bold text-primary">Data Registrasi MCU</h6>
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
                    <thead class="thead-light">
                        <tr>
                            <th width="5%">No</th>
                            <th width="10%">Tanggal</th>
                            <th width="10%">No. RM</th>
                            <th width="20%">Nama Pasien</th>
                            <th width="15%">No. KTP</th>
                            <th width="10%">No. HP</th>
                            <th width="10%" class="text-right">Total Harga</th>
                            <th width="10%">Progress</th>
                            <th width="10%">Resume Akhir</th>
                            <th>Paket/Tindakan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($registrations)): ?>
                            <tr><td colspan="10" class="text-center text-muted py-4">Tidak ada data.</td></tr>
                        <?php else: ?>
                            <?php foreach ($registrations as $index => $reg): 
                                $requested_exam_types = getRequestedExamTypes($reg['procedures']);
                                $total_requested = count($requested_exam_types);
                                $available_exams = 0;
                                foreach ($requested_exam_types as $exam_type) if (isset($reg[$exam_type]) && $reg[$exam_type] > 0) $available_exams++;
                                $progress_percentage = $total_requested > 0 ? round(($available_exams / $total_requested) * 100) : 0;
                                
                                $progress_color = ($progress_percentage == 100) ? 'success' : (($progress_percentage >= 50) ? 'info' : 'warning');

                                // Prepare full text for tooltip
                                $procedures_full_text = htmlspecialchars($reg['nama_paket'] ?: 'Custom');
                                foreach ($reg['procedures'] as $p) {
                                    $procedures_full_text .= "\n- " . htmlspecialchars($p['nama_tindakan']);
                                }
                            ?>
                            <tr>
                                <td><?= $index + 1 ?></td>
                                <td><?= date('d/m/Y', strtotime($reg['tanggal'])) ?></td>
                                <td><?= htmlspecialchars($reg['no_rkm_medis']) ?></td>
                                <td><?= htmlspecialchars($reg['nm_pasien']) ?></td>
                                <td><?= htmlspecialchars($reg['no_ktp']) ?></td>
                                <td><?= htmlspecialchars($reg['no_tlp']) ?></td>
                                <td class="text-right"><?= number_format($reg['total_harga'], 0, ',', '.') ?></td>
                                <td>
                                    <div class="progress mb-1" style="height: 15px;">
                                        <div class="progress-bar bg-<?= $progress_color ?>" role="progressbar" style="width: <?= $progress_percentage ?>%;" aria-valuenow="<?= $progress_percentage ?>" aria-valuemin="0" aria-valuemax="100"><?= $progress_percentage ?>%</div>
                                    </div>
                                    <small class="text-muted"><?= $available_exams ?>/<?= $total_requested ?> Selesai</small>
                                </td>
                                <td>
                                    <?php if ($reg['has_resume']): ?>
                                        <?php if ($reg['has_complete_resume']): ?>
                                            <span class="badge badge-success">Selesai</span>
                                        <?php else: ?>
                                            <span class="badge badge-warning">Menunggu Resume Akhir</span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="badge badge-secondary">Belum Tersedia</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-truncate-procedures" title="<?= $procedures_full_text ?>">
                                    <strong><?= htmlspecialchars($reg['nama_paket'] ?: 'Custom') ?></strong>
                                    <br>
                                    <small class="text-muted">
                                        <?php foreach ($reg['procedures'] as $p): ?>
                                            - <?= htmlspecialchars($p['nama_tindakan']) ?>,
                                        <?php endforeach; ?>
                                    </small>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- --- PERUBAHAN PAGINATION: TAMPILKAN NAVIGASI PAGINATION --- -->
    <?php if ($total_pages > 1): ?>
    <div class="row">
        <div class="col-12">
            <nav aria-label="Page navigation" class="pagination-container">
                <ul class="pagination justify-content-center">
                    <?php
                    // Create base URL with all parameters except page
                    $params = $_GET;
                    unset($params['page']);
                    $base_url = 'karyawan_terdaftar.php?' . http_build_query($params);
                    $separator = empty($params) ? '?' : '&';
                    ?>
                    
                    <li class="page-item <?= ($page == 1) ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= $base_url ?><?= $separator ?>page=1" tabindex="-1">Awal</a>
                    </li>
                    <li class="page-item <?= ($page == 1) ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= $base_url ?><?= $separator ?>page=<?= ($page - 1) ?>">&laquo;</a>
                    </li>

                    <?php 
                    // Show page numbers
                    $start_page = max(1, $page - 2);
                    $end_page = min($total_pages, $page + 2);
                    
                    // Always show first page if not in range
                    if ($start_page > 1) {
                        ?>
                        <li class="page-item">
                            <a class="page-link" href="<?= $base_url ?><?= $separator ?>page=1">1</a>
                        </li>
                        <?php
                        if ($start_page > 2) {
                            ?>
                            <li class="page-item disabled"><span class="page-link">...</span></li>
                            <?php
                        }
                    }
                    
                    for ($i = $start_page; $i <= $end_page; $i++): ?>
                        <li class="page-item <?= ($i == $page) ? 'active' : '' ?>">
                            <a class="page-link" href="<?= $base_url ?><?= $separator ?>page=<?= $i ?>"><?= $i ?></a>
                        </li>
                    <?php endfor; ?>
                    
                    <?php
                    // Always show last page if not in range
                    if ($end_page < $total_pages) {
                        if ($end_page < $total_pages - 1) {
                            ?>
                            <li class="page-item disabled"><span class="page-link">...</span></li>
                            <?php
                        }
                        ?>
                        <li class="page-item">
                            <a class="page-link" href="<?= $base_url ?><?= $separator ?>page=<?= $total_pages ?>"><?= $total_pages ?></a>
                        </li>
                        <?php
                    }
                    ?>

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

<?php require_once 'footer_perusahaan.php'; ?>
