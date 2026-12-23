<?php
include '../conf/koneksi.php';

 $no_rkm_medis = $_GET['no_rkm_medis'] ?? '';

 $count = 0;
if (!empty($no_rkm_medis)) {
    $result = $koneksi->query("SELECT COUNT(*) as count FROM radiologi WHERE no_rkm_medis = '$no_rkm_medis' AND jenis_pemeriksaan LIKE '%usg%'");
    if ($result && $row = $result->fetch_assoc()) {
        $count = $row['count'];
    }
}

header('Content-Type: application/json');
echo json_encode(['count' => $count]);
?>
