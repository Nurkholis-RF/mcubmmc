<?php
include '../conf/koneksi.php';

header('Content-Type: application/json');

$registrasi_mcu_id = $_POST['registrasi_mcu_id'] ?? 0;
$tanggal_periksa = $_POST['tanggal_periksa'] ?? '';
$ekg_id = $_POST['ekg_id'] ?? 0;

try {
    $stmt = $koneksi->prepare("SELECT id FROM ekg WHERE registrasi_mcu_id = ? AND tanggal_periksa = ? AND id != ?");
    $stmt->bind_param('isi', $registrasi_mcu_id, $tanggal_periksa, $ekg_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    echo json_encode([
        'exists' => $result->num_rows > 0
    ]);
} catch (Exception $e) {
    echo json_encode([
        'error' => $e->getMessage()
    ]);
}
