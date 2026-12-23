<?php
session_start();

// Cek login dan role admin
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// Include koneksi database
include '../conf/koneksi.php';

// Ambil data dari form
$no_rkm_medis = $_POST['no_rkm_medis'] ?? '';
$nama_pasien = $_POST['nama_pasien'] ?? '';
$nomor_wa = $_POST['nomor_tujuan'] ?? '';
$pesan = $_POST['pesan'] ?? '';
$pdf_file = $_POST['pdf_file'] ?? '';

// Validasi input
if (empty($no_rkm_medis) || empty($nomor_wa) || empty($pdf_file)) {
    $_SESSION['error'] = "Data tidak lengkap!";
    header("Location: kirim_wa.php?no_rkm_medis=" . urlencode($no_rkm_medis));
    exit;
}

// Cek apakah file PDF ada
if (!file_exists($pdf_file)) {
    $_SESSION['error'] = "File PDF tidak ditemukan: " . basename($pdf_file);
    header("Location: kirim_wa.php?no_rkm_medis=" . urlencode($no_rkm_medis));
    exit;
}

// Simpan log ke database
function simpanLog($koneksi, $data) {
    $query = "INSERT INTO whatsapp_logs 
              (no_rkm_medis, nama_pasien, nomor_wa, pesan, status, tanggal_kirim) 
              VALUES (?, ?, ?, ?, ?, NOW())";
    
    $stmt = $koneksi->prepare($query);
    $stmt->bind_param(
        "sssss",
        $data['no_rkm_medis'],
        $data['nama_pasien'],
        $data['nomor_wa'],
        $data['pesan'],
        $data['status']
    );
    
    $result = $stmt->execute();
    $log_id = $stmt->insert_id;
    $stmt->close();
    
    return $log_id;
}

// Kirim ke WhatsApp Gateway
function kirimWhatsApp($nomor_wa, $pesan, $pdf_file) {
    // URL WhatsApp Gateway
    $gateway_url = "http://localhost:3000/send-document";
    
    // Baca file PDF
    $pdf_content = file_get_contents($pdf_file);
    $pdf_base64 = base64_encode($pdf_content);
    $pdf_filename = basename($pdf_file);
    
    // Data yang akan dikirim
    $data = [
        'phone' => $nomor_wa,
        'message' => $pesan,
        'document' => [
            'base64' => $pdf_base64,
            'filename' => $pdf_filename,
            'mimeType' => 'application/pdf',
            'caption' => 'Hasil Pemeriksaan MCU - ' . $pdf_filename
        ]
    ];
    
    // Konfigurasi cURL
    $ch = curl_init($gateway_url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json'
    ]);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    
    // Eksekusi
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    
    if ($error) {
        return ['success' => false, 'error' => "CURL Error: " . $error];
    }
    
    $result = json_decode($response, true);
    
    if ($http_code === 200 && isset($result['success']) && $result['success']) {
        return ['success' => true, 'response' => $result];
    } else {
        return ['success' => false, 'error' => "Gateway Error: " . ($result['error'] ?? 'Unknown error'), 'http_code' => $http_code];
    }
}

try {
    // Coba kirim ke WhatsApp Gateway
    $result = kirimWhatsApp($nomor_wa, $pesan, $pdf_file);
    
    if ($result['success']) {
        // Simpan log sukses
        $log_data = [
            'no_rkm_medis' => $no_rkm_medis,
            'nama_pasien' => $nama_pasien,
            'nomor_wa' => $nomor_wa,
            'pesan' => $pesan,
            'status' => 'success'
        ];
        
        $log_id = simpanLog($koneksi, $log_data);
        
        $_SESSION['success'] = [
            'message' => 'Hasil MCU berhasil dikirim ke WhatsApp!',
            'nomor_wa' => $nomor_wa,
            'nama_pasien' => $nama_pasien,
            'log_id' => $log_id
        ];
        
    } else {
        // Simpan log gagal
        $log_data = [
            'no_rkm_medis' => $no_rkm_medis,
            'nama_pasien' => $nama_pasien,
            'nomor_wa' => $nomor_wa,
            'pesan' => $pesan,
            'status' => 'failed'
        ];
        
        $log_id = simpanLog($koneksi, $log_data);
        
        $_SESSION['error'] = "Gagal mengirim ke WhatsApp: " . ($result['error'] ?? 'Unknown error');
    }
    
} catch (Exception $e) {
    $_SESSION['error'] = "Terjadi kesalahan: " . $e->getMessage();
}

// Redirect kembali
header("Location: kirim_wa.php?no_rkm_medis=" . urlencode($no_rkm_medis));
exit;
?>
