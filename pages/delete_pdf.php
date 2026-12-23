<?php
// delete_pdf.php
session_start();
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

include '../conf/koneksi.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['id'])) {
    $id = intval($_POST['id']);
    
    // Ambil informasi file
    $query = "SELECT file_path FROM exam_pdfs WHERE id = $id";
    $result = $koneksi->query($query);
    
    if ($result && $result->num_rows > 0) {
        $file = $result->fetch_assoc();
        $file_path = "../" . $file['file_path'];
        
        // Hapus dari database
        $delete_query = "DELETE FROM exam_pdfs WHERE id = $id";
        if ($koneksi->query($delete_query)) {
            // Hapus file fisik
            if (file_exists($file_path) && is_file($file_path)) {
                unlink($file_path);
            }
            echo json_encode(['success' => true, 'message' => 'PDF berhasil dihapus']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Gagal menghapus dari database']);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'File tidak ditemukan']);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
}

$koneksi->close();
?>
