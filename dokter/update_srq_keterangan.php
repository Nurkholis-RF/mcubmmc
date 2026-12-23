<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include '../conf/koneksi.php';

// Set header untuk response JSON
header('Content-Type: application/json');

// Ambil data dari POST
$srq_id = $_POST['srq_id'] ?? null;
$keterangan = $_POST['keterangan'] ?? '';

// Validasi
if (empty($srq_id) || $srq_id == 0) {
    echo json_encode([
        'status' => 'error',
        'message' => 'ID SRQ-29 tidak valid'
    ]);
    exit;
}

try {
    // Sanitasi input
    $srq_id = $koneksi->real_escape_string($srq_id);
    $keterangan = $koneksi->real_escape_string($keterangan);
    
    // Update keterangan
    $query = "UPDATE srq29 SET keterangan = '$keterangan', updated_at = NOW() WHERE id = '$srq_id'";
    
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
