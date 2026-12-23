<?php
session_start();
require_once '../conf/koneksi.php';

if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'perusahaan') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if (empty($_GET['id'])) {
    echo json_encode(['success' => false, 'message' => 'ID required']);
    exit;
}

$id = $koneksi->real_escape_string($_GET['id']);
$company_id = $_SESSION['company_id'];

$query = "SELECT * FROM pasien 
          WHERE no_rkm_medis = ? AND perusahaan_pasien = ?";
$stmt = $koneksi->prepare($query);
$stmt->bind_param("ss", $id, $company_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    echo json_encode(['success' => true, 'data' => $result->fetch_assoc()]);
} else {
    echo json_encode(['success' => false, 'message' => 'Data not found']);
}

$stmt->close();
?>
