<?php
session_start();
include '../conf/koneksi.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $no_rkm_medis = $_POST['no_rkm_medis'] ?? '';
    $tanggal_registrasi = $_POST['tanggal_registrasi'] ?? '';
    
    if (empty($no_rkm_medis) || empty($tanggal_registrasi)) {
        echo json_encode(['success' => false, 'message' => 'Data tidak lengkap']);
        exit;
    }
    
    try {
        $query = "SELECT r.id as registrasi_id, r.no_rkm_medis, p.nm_pasien, p.no_ktp, p.tmp_lahir, p.tgl_lahir, p.alamat,
                         IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
                  FROM registrasi_mcu r 
                  JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis 
                  LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
                  WHERE r.no_rkm_medis = ? AND r.tanggal = ?";
        
        $stmt = $koneksi->prepare($query);
        $stmt->bind_param('ss', $no_rkm_medis, $tanggal_registrasi);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $pasien = $result->fetch_assoc();
            echo json_encode(['success' => true, 'pasien' => $pasien]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Pasien tidak ditemukan']);
        }
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
}
?>
