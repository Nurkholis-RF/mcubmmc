<?php
header('Content-Type: application/json');

// Konfigurasi database
$db_config = [
    'DB_HOST' => 'localhost',
    'DB_USER' => 'resepsionis',
    'DB_PASS' => 'adminbmmc',
    'DB_NAME' => 'mcubmmc'
];

$sik_migas_config = [
    'DB_HOST' => 'localhost',
    'DB_USER' => 'resepsionis',
    'DB_PASS' => 'adminbmmc',
    'DB_NAME' => 'sik_migas'
];

// Koneksi ke database utama (mcubmmc)
$koneksi = new mysqli($db_config['DB_HOST'], $db_config['DB_USER'], $db_config['DB_PASS'], $db_config['DB_NAME']);
if ($koneksi->connect_error) {
    die(json_encode(['error' => 'Koneksi database utama gagal']));
}

// Koneksi ke database SIK Migas
$koneksi_sik = new mysqli($sik_migas_config['DB_HOST'], $sik_migas_config['DB_USER'], $sik_migas_config['DB_PASS'], $sik_migas_config['DB_NAME']);
if ($koneksi_sik->connect_error) {
    $koneksi_sik = false;
}

// Ambil nilai RM terakhir dari database utama
$last_rm_mcu = $koneksi->query("SELECT MAX(CAST(no_rkm_medis AS UNSIGNED)) AS last_rm FROM pasien")->fetch_assoc()['last_rm'] ?? 0;

// Ambil nilai RM terakhir dari SIK Migas jika tersedia
if ($koneksi_sik) {
    $last_rm_sik = $koneksi_sik->query("SELECT MAX(CAST(no_rkm_medis AS UNSIGNED)) AS last_rm FROM pasien")->fetch_assoc()['last_rm'] ?? 0;
    $last_rm = max($last_rm_mcu, $last_rm_sik);
} else {
    $last_rm = $last_rm_mcu;
}

$next_rm = str_pad((int)$last_rm + 1, 6, "0", STR_PAD_LEFT);

echo json_encode(['next_rm' => $next_rm]);
