<?php
// =============================================================================
// PDF MERGER CONFIGURATION - FPDI + FPDF
// =============================================================================

// Pastikan library FPDI sudah diinstall via Composer
// Jalankan: composer require setasign/fpdi

// Jika tidak menggunakan Composer, download manual:
// 1. Download FPDF dari http://www.fpdf.org/
// 2. Download FPDI dari https://www.setasign.com/products/fpdi/downloads/
// 3. Extract ke folder libs/

// Autoload via Composer (jika ada)
if (file_exists(__DIR__ . '/../vendor/autoload.php')) {
    require_once(__DIR__ . '/../vendor/autoload.php');
}

// Fallback: Manual include (jika tidak pakai Composer)
if (!class_exists('setasign\Fpdi\Fpdi')) {
    // Sesuaikan path dengan lokasi library Anda
    $fpdi_path = __DIR__ . '/../libs/fpdi/src/autoload.php';
    $fpdf_path = __DIR__ . '/../libs/fpdf/fpdf.php';
    
    if (file_exists($fpdf_path)) {
        require_once($fpdf_path);
    }
    
    if (file_exists($fpdi_path)) {
        require_once($fpdi_path);
    }
}

// Fungsi alternatif untuk merge PDF tanpa library eksternal
// Menggunakan PDFtk (jika terinstall di server)
function mergePDFsWithPDFtk($files, $output_filename) {
    $input_files = '';
    foreach ($files as $file) {
        $input_files .= escapeshellarg($file['path']) . ' ';
    }
    
    $command = "pdftk " . $input_files . "cat output " . escapeshellarg($output_filename) . " 2>&1";
    exec($command, $output, $return_var);
    
    return ($return_var === 0 && file_exists($output_filename) && filesize($output_filename) > 0);
}

// Fungsi untuk merge PDF menggunakan Ghostscript
function mergePDFsWithGhostscript($files, $output_filename) {
    $input_files = '';
    foreach ($files as $file) {
        $input_files .= escapeshellarg($file['path']) . ' ';
    }
    
    $command = "gs -dBATCH -dNOPAUSE -q -sDEVICE=pdfwrite -sOutputFile=" . escapeshellarg($output_filename) . " " . $input_files . " 2>&1";
    exec($command, $output, $return_var);
    
    return ($return_var === 0 && file_exists($output_filename) && filesize($output_filename) > 0);
}
?>
