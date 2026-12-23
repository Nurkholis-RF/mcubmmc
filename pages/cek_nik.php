<?php
// cek_nik.php
$db_host = 'localhost';
$db_user = 'resepsionis';
$db_pass = 'adminbmmc';
$db_name = 'sik_migas';

$conn = mysqli_connect($db_host, $db_user, $db_pass, $db_name);
mysqli_set_charset($conn, "utf8");

$nik = isset($_GET['nik']) ? mysqli_real_escape_string($conn, $_GET['nik']) : '';

$exists = false;
if ($nik) {
    $query = "SELECT 1 FROM pasien WHERE no_ktp = '$nik' LIMIT 1";
    $result = mysqli_query($conn, $query);
    $exists = mysqli_num_rows($result) > 0;
}

header('Content-Type: application/json');
echo json_encode(['exists' => $exists]);
?>
