<?php
// conf/conf_antrian.php
// Koneksi ke database antrian (terpisah dari database admin)

// Ganti dengan konfigurasi database antrian Anda
$host_antrian = "localhost";
$user_antrian = "resepsionis";
$pass_antrian = "adminbmmc";
$db_antrian = "sik_migas"; // Nama database antrian Anda

// Koneksi ke database antrian
$koneksi_antrian = mysqli_connect($host_antrian, $user_antrian, $pass_antrian, $db_antrian);

// Cek koneksi
if (!$koneksi_antrian) {
    die("Koneksi database antrian gagal: " . mysqli_connect_error());
}

// Fungsi query untuk database antrian
function bukaquery_antrian($sql) {
    global $koneksi_antrian;
    return mysqli_query($koneksi_antrian, $sql);
}

// Fungsi escape string untuk database antrian
function antisql_antrian($data) {
    global $koneksi_antrian;
    return mysqli_real_escape_string($koneksi_antrian, $data);
}

// Fungsi getOne untuk database antrian
function getOne_antrian($sql) {
    global $koneksi_antrian;
    $hasil = mysqli_query($koneksi_antrian, $sql);
    if ($hasil) {
        $row = mysqli_fetch_array($hasil);
        return $row[0];
    }
    return null;
}

// ============= KONFIGURASI PANGGILAN MANUAL =============
// SELALU GUNAKAN PREFIX 'A' UNTUK SEMUA PANGGILAN MANUAL
$prefix_panggilan_manual = 'A';

// Konfigurasi WebSocket
$websocket_host = '192.168.15.115';
$websocket_port = 3000;

// Mapping loket untuk display di halaman
$loket_config = [
    'Loket' => [
        'prefix' => 'A',
        'display_name' => 'Pendaftaran',
        'speech_name' => 'Loket Pendaftaran',
        'icon' => 'fas fa-window-maximize'
    ],
    'CS' => [
        'prefix' => 'B', 
        'display_name' => 'Customer Service',
        'speech_name' => 'Customer Service',
        'icon' => 'fas fa-headset'
    ],
    'Kasir' => [
        'prefix' => 'C',
        'display_name' => 'Kasir',
        'speech_name' => 'Kasir',
        'icon' => 'fas fa-cash-register'
    ]
];

// Fungsi untuk format nomor panggilan manual
function formatNomorPanggilanManual($nomor) {
    global $prefix_panggilan_manual;
    return $prefix_panggilan_manual . str_pad($nomor, 3, '0', STR_PAD_LEFT);
}

// Fungsi untuk mendapatkan ucapan panggilan manual
function getUcapanPanggilanManual($type, $nomor) {
    global $loket_config;
    
    // Konversi angka ke kata (sederhana)
    $angka_kata = [
        0 => 'nol', 1 => 'satu', 2 => 'dua', 3 => 'tiga', 4 => 'empat',
        5 => 'lima', 6 => 'enam', 7 => 'tujuh', 8 => 'delapan', 9 => 'sembilan',
        10 => 'sepuluh', 11 => 'sebelas', 12 => 'dua belas', 13 => 'tiga belas',
        14 => 'empat belas', 15 => 'lima belas', 16 => 'enam belas',
        17 => 'tujuh belas', 18 => 'delapan belas', 19 => 'sembilan belas',
        20 => 'dua puluh'
    ];
    
    // Tambahkan lebih banyak angka jika perlu
    for ($i = 21; $i <= 99; $i++) {
        if (!isset($angka_kata[$i])) {
            $puluhan = floor($i / 10);
            $satuan = $i % 10;
            $angka_kata[$i] = $angka_kata[$puluhan * 10] . ($satuan > 0 ? ' ' . $angka_kata[$satuan] : '');
        }
    }
    
    $nomor_kata = isset($angka_kata[$nomor]) ? $angka_kata[$nomor] : (string)$nomor;
    $loket_name = isset($loket_config[$type]['speech_name']) ? $loket_config[$type]['speech_name'] : $type;
    
    return "Antrian $loket_name, nomor urut, $nomor_kata, silakan menuju $loket_name";
}
?>
