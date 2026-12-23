<?php
// api/panggil_antrian.php
session_start(); // Masih perlu session untuk admin
require_once('../conf/conf_antrian.php'); // Gunakan koneksi antrian

date_default_timezone_set("Asia/Jakarta");
$tanggal = date("Y-m-d");
$jamNow = date("H:i:s");

header('Content-Type: application/json');

// Cek jika diperlukan session admin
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
    // Update status antrian menjadi 'Dipanggil' di database antrian
    $query = "UPDATE antrian_loket 
              SET status='Dipanggil', end_time='$jamNow' 
              WHERE type='$type' 
              AND noantrian='$nomor_antrian' 
              AND postdate='$tanggal'";
    
    $result = bukaquery_antrian($query); // Gunakan fungsi query antrian
    
    if (!$result) {
        throw new Exception("Gagal update database antrian");
    }
    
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
    
    $prefix = $prefixMap[$type] ?? 'A';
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
