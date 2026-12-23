<?php
// api/get_waiting_queue.php
require_once('../conf/conf_antrian.php'); // Gunakan koneksi antrian

date_default_timezone_set("Asia/Jakarta");
$tanggal = date("Y-m-d");

header('Content-Type: application/json');

// Cek parameter type
$type = $_GET['type'] ?? '';

if (empty($type)) {
    echo json_encode([]);
    exit;
}

// Ambil daftar antrian menunggu dari database antrian
$query = "SELECT noantrian, start_time, status 
          FROM antrian_loket 
          WHERE type='$type' 
          AND postdate='$tanggal' 
          AND status='Menunggu' 
          AND end_time='00:00:00'
          ORDER BY start_time ASC 
          LIMIT 20";

$result = bukaquery_antrian($query); // Gunakan fungsi query antrian
$antrianList = [];

if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        // Format waktu
        $waktu = date("H:i", strtotime($row['start_time']));
        
        $antrianList[] = [
            'noantrian' => $row['noantrian'],
            'waktu_daftar' => $waktu,
            'status' => $row['status']
        ];
    }
}

echo json_encode($antrianList);
