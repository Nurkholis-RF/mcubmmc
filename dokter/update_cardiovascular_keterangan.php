<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include '../conf/koneksi.php';

// Set header untuk response JSON
header('Content-Type: application/json');

// Ambil data dari POST
$cv_id = $_POST['cv_id'] ?? null;
$keterangan = $_POST['keterangan'] ?? '';

// Validasi
if (empty($cv_id) || $cv_id == 0) {
    echo json_encode([
        'status' => 'error',
        'message' => 'ID Cardiovascular Scores tidak valid'
    ]);
    exit;
}

try {
    // Sanitasi input
    $cv_id = $koneksi->real_escape_string($cv_id);
    $keterangan = $koneksi->real_escape_string($keterangan);
    
    // Update keterangan
    $query = "UPDATE cardiovascular_scores SET keterangan = '$keterangan', updated_at = NOW() WHERE id = '$cv_id'";
    
    if ($koneksi->query($query)) {
        echo json_encode([
            'status' => 'success',
            'message' => 'Keterangan berhasil diperbarui'
        ]);
    } else {
        throw new Exception("Error updating keterangan: " . $koneksi->error);
    }
    
} catch (Exception $e) {
    echo json_encode([
        'status' => 'error',
        'message' => $e->getMessage()
    ]);
}

$koneksi->close();
?>
