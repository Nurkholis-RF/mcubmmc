<?php
// api/panggil_antrian.php
session_start();
require_once('../conf/conf.php');

date_default_timezone_set("Asia/Jakarta");
$tanggal = date("Y-m-d");
$jamNow = date("H:i:s");

header('Content-Type: application/json');

// Cek session admin jika diperlukan
// if(!isset($_SESSION['admin_id'])) {
//     echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
//     exit;
// }

$type = $_POST['type'] ?? '';
$nomor_antrian = $_POST['nomor_antrian'] ?? '';
$keterangan = $_POST['keterangan'] ?? '';

if(empty($type) || empty($nomor_antrian)) {
    echo json_encode(['status' => 'error', 'message' => 'Data tidak lengkap']);
    exit;
}

try {
    // Update status antrian menjadi 'Dipanggil'
    $query = "UPDATE antrian_loket 
              SET status='Dipanggil', end_time='$jamNow' 
              WHERE type='$type' 
              AND noantrian='$nomor_antrian' 
              AND postdate='$tanggal'";
    
    $result = bukaquery($query);
    
    // Catat log panggilan (jika ada tabel log)
    // $logQuery = "INSERT INTO log_panggilan (type, nomor_antrian, waktu) 
    //              VALUES ('$type', '$nomor_antrian', NOW())";
    // bukaquery($logQuery);
    
    // Data untuk TTS
    $prefixMap = [
        'Loket' => 'A',
        'CS' => 'B',
        'Kasir' => 'C'
    ];
    
    $speechMap = [
        'A' => 'Loket Pendaftaran',
        'B' => 'Customer Service',
        'C' => 'Kasir'
    ];
    
    $prefix = $prefixMap[$type];
    $nomorDisplay = $prefix . str_pad($nomor_antrian, 3, '0', STR_PAD_LEFT);
    
    $panggilanData = [
        'status' => 'success',
        'message' => 'Antrian berhasil dipanggil',
        'data' => [
            'type' => $type,
            'display_name' => $speechMap[$prefix],
            'nomor' => $nomor_antrian,
            'nomor_display' => $nomorDisplay,
            'waktu' => $jamNow
        ]
    ];
    
    echo json_encode($panggilanData);
    
} catch(Exception $e) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Terjadi kesalahan: ' . $e->getMessage()
    ]);
}
