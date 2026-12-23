<?php
include '../conf/koneksi.php';

header('Content-Type: application/json');

 $response = ['status' => 'error', 'message' => ''];

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Metode request tidak valid');
    }
    
    $ekg_id = $_POST['ekg_id'] ?? 0;
    $conclusion = $_POST['conclusion'] ?? '';
    
    if (empty($ekg_id)) {
        throw new Exception('ID EKG tidak valid');
    }
    
    $stmt = $koneksi->prepare("UPDATE ekg SET conclusion = ? WHERE id = ?");
    $stmt->bind_param("si", $conclusion, $ekg_id);
    
    if ($stmt->execute()) {
        $response['status'] = 'success';
        $response['message'] = 'Kesimpulan berhasil diperbarui';
    } else {
        throw new Exception('Gagal memperbarui kesimpulan di database');
    }
    
} catch (Exception $e) {
    $response['message'] = $e->getMessage();
}

echo json_encode($response);
?>
