<?php
// get_tindakan.php
header('Content-Type: application/json');

$paket_id = isset($_GET['paket_id']) ? intval($_GET['paket_id']) : 0;

if ($paket_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid paket ID']);
    exit;
}

// Koneksi database - sesuaikan dengan koneksi Anda
$servername = "localhost";
$username = "username";
$password = "password";
$dbname = "database";

$conn = new mysqli($servername, $username, $password, $dbname);

if ($conn->connect_error) {
    echo json_encode(['success' => false, 'message' => 'Database connection failed']);
    exit;
}

$query = "SELECT t.nama_tindakan, t.kategori 
          FROM tindakan t
          INNER JOIN paket_detail pd ON t.id = pd.tindakan_id
          WHERE pd.paket_id = $paket_id
          ORDER BY t.kategori, t.nama_tindakan";

$result = $conn->query($query);

if ($result) {
    $tindakan = [];
    while($row = $result->fetch_assoc()) {
        $tindakan[] = $row;
    }
    
    echo json_encode([
        'success' => true,
        'tindakan' => $tindakan,
        'total' => count($tindakan)
    ]);
} else {
    echo json_encode([
        'success' => false,
        'message' => 'Query error'
    ]);
}

$conn->close();
?>
