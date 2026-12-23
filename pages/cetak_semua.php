<?php
// =============================================================================
// CETAK SEMUA LAPORAN - VERSI DOMPDF (PASTI BERHASIL)
// =============================================================================

// 1. INISIALISASI & KEAMANAN
// =============================================================================
session_start();

// Cek login dan role
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    die("Akses ditolak. Silakan login sebagai admin.");
}

// 2. LOAD DOMPDF
// =============================================================================
require_once __DIR__ . '/../vendor/autoload.php';
use Dompdf\Dompdf;
use Dompdf\Options;

// 3. KONEKSI DATABASE
// =============================================================================
require_once __DIR__ . '/../conf/koneksi.php';

// 4. AMBIL PARAMETER
// =============================================================================
$registrasi_mcu_id = isset($_GET['registrasi_mcu_id']) ? (int)$_GET['registrasi_mcu_id'] : 0;
if ($registrasi_mcu_id <= 0) {
    die("ID registrasi tidak valid.");
}

// 5. AMBIL DATA PASIEN
// =============================================================================
$query_pasien = "SELECT 
                    r.*,
                    p.nm_pasien,
                    p.no_rkm_medis,
                    p.no_ktp,
                    p.jk,
                    p.tmp_lahir,
                    p.tgl_lahir,
                    p.alamat,
                    p.no_tlp,
                    pr.nama_perusahaan,
                    pr.alamat as alamat_perusahaan
                FROM registrasi_mcu r
                JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
                LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
                WHERE r.id = $registrasi_mcu_id";

$result_pasien = $koneksi->query($query_pasien);
if (!$result_pasien || $result_pasien->num_rows == 0) {
    die("Data pasien tidak ditemukan.");
}

$pasien = $result_pasien->fetch_assoc();

// 6. TENTUKAN LAPORAN YANG TERSEDIA
// =============================================================================
// Mapping file cetak
$exam_files = [
    'Pemeriksaan Fisik' => 'cetak_soap.php',
    'Laboratorium' => 'cetak_hasil_lab.php',
    'Radiologi' => 'cetak_radiologi.php',
    'EKG' => 'cetak_ekg.php',
    'Spirometri' => 'cetak_spirometri.php',
    'Treadmill' => 'cetak_treadmill.php',
    'Audiometri' => 'cetak_audiometri.php',
    'Harvard Step Test' => 'cetak_harvard.php',
    'SRQ-20' => 'cetak_srq20.php',
    'SRQ-29' => 'cetak_srq29.php',
    'Jakarta Cardiovascular Score' => 'cetak_cardiovascular.php',
    'SDSK' => 'cetak_sdsk.php',
    'Resume Medis' => 'cetak_resume.php'
];

// Ambil konten dari masing-masing file (disederhanakan)
$available_exams = [];
foreach ($exam_files as $exam_name => $file_name) {
    $file_path = __DIR__ . '/' . $file_name;
    if (file_exists($file_path)) {
        $available_exams[] = $exam_name;
    }
}

// 7. FUNGSI UNTUK MENGAMBIL HTML DARI FILE
// =============================================================================
function getExamContent($file_name, $registrasi_mcu_id) {
    ob_start();
    
    // Simulasikan parameter
    $_GET['registrasi_mcu_id'] = $registrasi_mcu_id;
    
    // Include file
    include __DIR__ . '/' . $file_name;
    
    $content = ob_get_clean();
    
    // Hapus bagian yang tidak perlu
    $content = preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', $content);
    $content = preg_replace('/<style\b[^>]*>.*?<\/style>/is', '', $content);
    $content = preg_replace('/<button\b[^>]*>.*?<\/button>/is', '', $content);
    $content = preg_replace('/class="no-print"/', '', $content);
    
    return $content;
}

// 8. BUAT HTML UNTUK PDF
// =============================================================================
$html = '<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <style>
        /* STYLE UNTUK PDF */
        body { font-family: "DejaVu Sans", Arial, sans-serif; font-size: 11pt; line-height: 1.4; color: #000; margin: 0; padding: 15px; }
        .page-break { page-break-after: always; }
        .header { text-align: center; margin-bottom: 25px; padding-bottom: 15px; border-bottom: 2px solid #333; }
        .header h1 { font-size: 20pt; color: #2c3e50; margin-bottom: 5px; }
        .patient-info { background: #f8f9fa; border: 1px solid #dee2e6; border-radius: 5px; padding: 15px; margin-bottom: 20px; }
        .info-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 10px; }
        .info-item { margin-bottom: 8px; }
        .info-label { font-weight: bold; color: #2c3e50; min-width: 150px; display: inline-block; }
        .exam-section { margin-bottom: 30px; page-break-inside: avoid; }
        .exam-title { background: #e9ecef; border-left: 4px solid #007bff; padding: 10px 15px; margin-bottom: 15px; font-size: 12pt; font-weight: bold; }
        .footer { margin-top: 20px; padding-top: 10px; border-top: 1px solid #dee2e6; font-size: 9pt; color: #666; text-align: center; }
        
        /* Style untuk tabel dari file asli */
        table { width: 100%; border-collapse: collapse; font-size: 9pt; margin-bottom: 15px; }
        table th { border: 1px solid #dee2e6; padding: 8px 5px; text-align: left; font-weight: bold; background: #f8f9fa; }
        table td { border: 1px solid #dee2e6; padding: 7px 5px; }
        
        /* Pastikan warna cetak */
        * { -webkit-print-color-adjust: exact; color-adjust: exact; }
    </style>
</head>
<body>';

// 9. COVER PAGE
// =============================================================================
$html .= '
<div class="header">
    <h1>LAPORAN MEDICAL CHECK UP LENGKAP</h1>
    <p style="color: #7f8c8d; font-size: 12pt;">Hasil Pemeriksaan Kesehatan</p>
</div>

<div class="patient-info">
    <h3 style="color: #2c3e50; margin-bottom: 15px;">IDENTITAS PASIEN</h3>
    <div class="info-grid">
        <div class="info-item"><span class="info-label">Nama Lengkap:</span> ' . htmlspecialchars($pasien['nm_pasien']) . '</div>
        <div class="info-item"><span class="info-label">No. Rekam Medis:</span> ' . htmlspecialchars($pasien['no_rkm_medis']) . '</div>
        <div class="info-item"><span class="info-label">Perusahaan:</span> ' . htmlspecialchars($pasien['nama_perusahaan'] ?: 'Mandiri') . '</div>
        <div class="info-item"><span class="info-label">Tanggal MCU:</span> ' . date('d F Y', strtotime($pasien['tanggal'])) . '</div>
    </div>
</div>

<div style="text-align: center; margin: 40px 0;">
    <h3 style="color: #2c3e50;">DAFTAR LAPORAN YANG TERSEDIA</h3>
    <div style="display: inline-block; text-align: left; margin-top: 20px;">';

foreach ($available_exams as $exam) {
    $html .= '<div style="margin: 8px 0; padding: 8px 15px; background: #ecf0f1; border-left: 4px solid #3498db;">
                <i class="fas fa-check-circle"></i> ' . htmlspecialchars($exam) . '
              </div>';
}

$html .= '
    </div>
</div>

<div class="footer">
    <p>Dicetak: ' . date('d-m-Y H:i:s') . ' oleh ' . htmlspecialchars($_SESSION['user']) . '</p>
    <p>Halaman 1</p>
</div>

<div class="page-break"></div>';

// 10. AMBIL KONTEN DARI SETIAP LAPORAN
// =============================================================================
$total_pages = 2; // Cover + penutup
foreach ($available_exams as $index => $exam) {
    if (!isset($exam_files[$exam])) continue;
    
    $file_name = $exam_files[$exam];
    
    $html .= '
    <div class="exam-section">
        <div class="exam-title">
            <i class="fas fa-file-medical"></i> ' . htmlspecialchars($exam) . '
        </div>';
    
    try {
        // Ambil konten dari file asli
        $exam_content = getExamContent($file_name, $registrasi_mcu_id);
        
        // Hapus header dan footer dari file asli (karena kita sudah punya sendiri)
        $exam_content = preg_replace('/<div class="header".*?<\/div>/is', '', $exam_content);
        $exam_content = preg_replace('/<div class="footer-img-container".*?<\/div>/is', '', $exam_content);
        
        $html .= $exam_content;
        
    } catch (Exception $e) {
        $html .= '<div style="padding: 20px; background: #ffeaa7; border: 1px solid #fdcb6e;">
                    <p><strong>Error memuat laporan ' . htmlspecialchars($exam) . '</strong></p>
                    <p>File: ' . htmlspecialchars($file_name) . '</p>
                  </div>';
    }
    
    $html .= '
        <div class="footer">
            <p>Halaman ' . ($index + 2) . ' | ' . htmlspecialchars($exam) . '</p>
        </div>
    </div>';
    
    // Tambah page break kecuali untuk laporan terakhir
    if ($index < count($available_exams) - 1) {
        $html .= '<div class="page-break"></div>';
    }
    
    $total_pages++;
}

// 11. HALAMAN PENUTUP
// =============================================================================
$html .= '
<div class="page-break"></div>
<div style="text-align: center; padding: 100px 50px;">
    <h1 style="color: #2c3e50;">PENUTUP</h1>
    <h2 style="color: #7f8c8d;">Laporan Medical Check Up</h2>
    
    <div style="margin: 50px 0; padding: 30px; background: #f8f9fa; border-radius: 10px; max-width: 600px; margin: 40px auto;">
        <h3>RINGKASAN</h3>
        <p><strong>Nama Pasien:</strong> ' . htmlspecialchars($pasien['nm_pasien']) . '</p>
        <p><strong>Total Laporan:</strong> ' . count($available_exams) . ' dokumen</p>
        <p><strong>Tanggal Cetak:</strong> ' . date('d F Y, H:i:s') . '</p>
        <p><strong>Status:</strong> <span style="color: #27ae60; font-weight: bold;">LENGKAP</span></p>
    </div>
    
    <div style="margin-top: 100px;">
        <div style="display: inline-block; margin: 0 50px;">
            <div style="border-bottom: 2px solid #000; width: 250px; margin: 0 auto 10px;"></div>
            <p>Dokter Penanggung Jawab</p>
        </div>
        
        <div style="display: inline-block; margin: 0 50px;">
            <div style="border-bottom: 2px solid #000; width: 250px; margin: 0 auto 10px;"></div>
            <p>Pimpinan Instansi</p>
        </div>
    </div>
    
    <div class="footer" style="margin-top: 50px;">
        <p><strong>Dokumen ini dicetak secara elektronik dan sah</strong></p>
        <p>' . $_SERVER['HTTP_HOST'] . ' | Halaman ' . $total_pages . '</p>
    </div>
</div>
</body>
</html>';

// 12. KONFIGURASI DAN GENERATE PDF
// =============================================================================
$options = new Options();
$options->set('isRemoteEnabled', true); // Izinkan gambar remote
$options->set('isHtml5ParserEnabled', true);
$options->set('defaultFont', 'dejavu sans');

$dompdf = new Dompdf($options);
$dompdf->loadHtml($html);
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

// 13. SIMPAN KE SERVER ATAU OUTPUT KE BROWSER
// =============================================================================
$clean_name = preg_replace('/[^A-Za-z0-9_-]/', '_', $pasien['nm_pasien']);
$filename = 'Laporan_MCU_' . $clean_name . '_' . date('Ymd_His') . '.pdf';

// Pilihan 1: Simpan ke server (uncomment jika ingin simpan)
/*
$pdf_dir = '/var/www/html/emcu/pdf_arsip/' . date('Y/m');
if (!file_exists($pdf_dir)) {
    mkdir($pdf_dir, 0777, true);
}
$filepath = $pdf_dir . '/' . $filename;
file_put_contents($filepath, $dompdf->output());
echo "PDF berhasil disimpan di: " . $filepath;
*/

// Pilihan 2: Langsung download ke browser
$dompdf->stream($filename, array("Attachment" => false));

// Pilihan 3: Simpan ke server DAN tampilkan di browser
/*
$pdf_content = $dompdf->output();
$pdf_dir = '/var/www/html/emcu/pdf_arsip/' . date('Y/m');
if (!file_exists($pdf_dir)) {
    mkdir($pdf_dir, 0777, true);
}
$filepath = $pdf_dir . '/' . $filename;
file_put_contents($filepath, $pdf_content);

// Tampilkan di browser
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . $filename . '"');
echo $pdf_content;
*/

$koneksi->close();
?>
