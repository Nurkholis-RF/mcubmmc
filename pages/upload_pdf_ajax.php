<?php
session_start();
include '../conf/koneksi.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if (!isset($_FILES['reupload_pdf']) || !isset($_POST['no_rkm_medis'])) {
    echo json_encode(['success' => false, 'message' => 'Data tidak lengkap']);
    exit;
}

$no_rkm_medis = $_POST['no_rkm_medis'];
$registrasi_id = $_POST['registrasi_id'] ?? null;
$uploaded_file = $_FILES['reupload_pdf'];
$upload_dir = "../uploads/pdf/";

// Buat folder jika belum ada
if (!file_exists($upload_dir)) {
    mkdir($upload_dir, 0777, true);
}

// Generate nama file
if ($registrasi_id) {
    $new_filename = $no_rkm_medis . "_" . $registrasi_id . ".pdf";
} else {
    $new_filename = $no_rkm_medis . ".pdf";
}

$target_file = $upload_dir . $new_filename;

// Validasi file
$allowed_types = ['application/pdf'];
$max_size = 10 * 1024 * 1024; // 10MB

$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mime_type = finfo_file($finfo, $uploaded_file['tmp_name']);
finfo_close($finfo);

if (!in_array($mime_type, $allowed_types)) {
    echo json_encode(['success' => false, 'message' => 'File harus berformat PDF']);
    exit;
}

if ($uploaded_file['size'] > $max_size) {
    echo json_encode(['success' => false, 'message' => 'Ukuran file maksimal 10MB']);
    exit;
}

// Hapus file lama jika ada
if (file_exists($target_file)) {
    unlink($target_file);
}

// Upload file
if (move_uploaded_file($uploaded_file['tmp_name'], $target_file)) {
    echo json_encode([
        'success' => true, 
        'message' => 'File PDF berhasil diupload: ' . $new_filename,
        'filename' => $new_filename
    ]);
} else {
    echo json_encode(['success' => false, 'message' => 'Gagal mengupload file']);
}
?>
