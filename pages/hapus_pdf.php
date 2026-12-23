<?php
session_start();
include '../conf/koneksi.php';

if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if (!isset($_POST['no_rkm_medis']) || !isset($_POST['pdf_file'])) {
    echo json_encode(['success' => false, 'message' => 'Data tidak lengkap']);
    exit;
}

$no_rkm_medis = $_POST['no_rkm_medis'];
$pdf_file = $_POST['pdf_file'];
$registrasi_id = $_POST['registrasi_id'] ?? null;

$file_path = "../uploads/pdf/" . $pdf_file;

if (file_exists($file_path)) {
    if (unlink($file_path)) {
        // Log aktivitas
        $log_query = "INSERT INTO activity_log (user_id, activity, created_at) 
                      VALUES (?, 'Menghapus file PDF untuk pasien: $no_rkm_medis', NOW())";
        $stmt = $koneksi->prepare($log_query);
        $stmt->bind_param("s", $_SESSION['user_id']);
        $stmt->execute();
        
        echo json_encode(['success' => true, 'message' => 'File berhasil dihapus']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Gagal menghapus file']);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'File tidak ditemukan']);
}
?>
