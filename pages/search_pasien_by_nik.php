<?php
session_start();
require_once '../conf/koneksi.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['nik'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
    exit;
}

$nik = trim($_POST['nik']);

if (empty($nik) || strlen($nik) !== 16) {
    echo json_encode(['success' => false, 'message' => 'NIK harus 16 digit']);
    exit;
}

try {
    // Cari di database mcubmmc terlebih dahulu
    $query = "SELECT p.*, pr.nama_perusahaan 
              FROM pasien p
              LEFT JOIN perusahaan pr ON p.perusahaan_pasien = pr.kode_perusahaan
              WHERE p.no_ktp = ?";
    
    $stmt = $koneksi->prepare($query);
    $stmt->bind_param("s", $nik);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $data = $result->fetch_assoc();
        echo json_encode(['success' => true, 'data' => $data, 'source' => 'mcubmmc']);
        exit;
    }
    
    
    echo json_encode(['success' => false, 'message' => 'Data tidak ditemukan']);
    
} catch (Exception $e) {
    error_log("Error searching patient by NIK: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Terjadi kesalahan sistem']);
}
