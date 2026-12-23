<?php
session_start();
ob_start();

// Nonaktifkan chart.js dan datatables untuk halaman ini
define('DISABLE_CHARTS', true);
define('DISABLE_DATATABLES', true);

// Cek login dan role admin
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// Include koneksi database
include '../conf/koneksi.php';

// ============================================================
// KONFIGURASI
// ============================================================
define('WHATSAPP_GATEWAY_HOST', '192.168.1.141');
define('WHATSAPP_GATEWAY_PORT', '3000');
define('GATEWAY_TIMEOUT', 30);
define('MAX_FILE_SIZE', 10 * 1024 * 1024); // 10MB
define('UPLOAD_DIR', '../uploads/pdf/');

$gateway_url = 'http://' . WHATSAPP_GATEWAY_HOST . ':' . WHATSAPP_GATEWAY_PORT;

// ============================================================
// FUNGSI UTAMA
// ============================================================

/**
 * Cek status gateway server dan koneksi WhatsApp
 */
function checkGatewayStatus($gateway_url) {
    $endpoints = ['/', '/status', '/health'];
    
    foreach ($endpoints as $endpoint) {
        $test_url = $gateway_url . $endpoint;
        $ch = curl_init();
        
        curl_setopt_array($ch, [
            CURLOPT_URL => $test_url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_NOBODY => false
        ]);
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        if ($response !== false && $http_code === 200) {
            $data = json_decode($response, true);
            
            if (is_array($data)) {
                if (isset($data['connected']) && $data['connected'] === true) {
                    return [
                        'success' => true,
                        'gateway_online' => true,
                        'whatsapp_connected' => true,
                        'endpoint' => $endpoint,
                        'data' => $data,
                        'message' => 'WhatsApp terhubung'
                    ];
                } elseif (isset($data['status']) && stripos($data['status'], 'connected') !== false) {
                    return [
                        'success' => true,
                        'gateway_online' => true,
                        'whatsapp_connected' => true,
                        'endpoint' => $endpoint,
                        'data' => $data,
                        'message' => 'WhatsApp terhubung'
                    ];
                } elseif (isset($data['isConnected']) && $data['isConnected'] === true) {
                    return [
                        'success' => true,
                        'gateway_online' => true,
                        'whatsapp_connected' => true,
                        'endpoint' => $endpoint,
                        'data' => $data,
                        'message' => 'WhatsApp terhubung'
                    ];
                } else {
                    return [
                        'success' => true,
                        'gateway_online' => true,
                        'whatsapp_connected' => false,
                        'endpoint' => $endpoint,
                        'data' => $data,
                        'message' => 'Gateway online, WhatsApp belum terhubung'
                    ];
                }
            }
        }
    }
    
    return [
        'success' => false,
        'gateway_online' => false,
        'whatsapp_connected' => false,
        'message' => 'Gateway tidak merespon',
        'error' => $error ?? 'Connection timeout'
    ];
}

/**
 * Kirim PDF ke WhatsApp Gateway dengan caption
 */
function sendWhatsAppPDF($gateway_url, $phone, $pdf_path, $caption = '') {
    if (!file_exists($pdf_path)) {
        error_log("ERROR: File PDF tidak ditemukan: " . $pdf_path);
        return ['success' => false, 'error' => 'File PDF tidak ditemukan'];
    }
    
    // Debug informasi
    error_log("=== WHATSAPP PDF SEND DEBUG ===");
    error_log("Gateway URL: " . $gateway_url . '/send-document');
    error_log("Phone: " . $phone);
    error_log("PDF Path: " . realpath($pdf_path));
    error_log("PDF Name: " . basename($pdf_path));
    error_log("Caption length: " . strlen($caption));
    error_log("Caption preview: " . substr($caption, 0, 300));
    
    // Gunakan CURLFile untuk upload
    $cfile = new CURLFile(
        realpath($pdf_path),
        'application/pdf',
        basename($pdf_path)
    );
    
    // POST data - SESUAI dengan server.js
    $post_data = [
        'phone' => $phone,
        'caption' => $caption,
        'document' => $cfile
    ];
    
    error_log("POST data keys: " . implode(', ', array_keys($post_data)));
    
    $ch = curl_init();
    
    curl_setopt_array($ch, [
        CURLOPT_URL => $gateway_url . '/send-document',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $post_data,
        CURLOPT_HTTPHEADER => [], // JANGAN set Content-Type, biarkan curl handle
        CURLOPT_TIMEOUT => 60,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
        CURLOPT_VERBOSE => true // Aktifkan verbose untuk debug
    ]);
    
    // Capture verbose output
    $verbose = fopen('php://temp', 'w+');
    curl_setopt($ch, CURLOPT_STDERR, $verbose);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    $error_no = curl_errno($ch);
    
    // Get verbose log
    rewind($verbose);
    $verboseLog = stream_get_contents($verbose);
    fclose($verbose);
    
    curl_close($ch);
    
    // Log semua informasi
    error_log("HTTP Status Code: " . $http_code);
    error_log("CURL Error No: " . $error_no);
    error_log("CURL Error: " . $error);
    error_log("Response: " . $response);
    error_log("Verbose Log: " . $verboseLog);
    
    if ($error_no) {
        $error_msg = 'CURL Error #' . $error_no . ': ' . $error;
        error_log("FAILED: " . $error_msg);
        return ['success' => false, 'error' => $error_msg];
    }
    
    // Parse response
    $result = json_decode($response, true);
    error_log("Decoded Result: " . print_r($result, true));
    
    if ($http_code === 200) {
        if (isset($result['success']) && $result['success'] === true) {
            error_log("SUCCESS: PDF dengan caption berhasil dikirim");
            return ['success' => true, 'message' => 'PDF berhasil dikirim dengan caption'];
        }
    }
    
    // Jika sampai sini, berarti gagal
    $error_msg = isset($result['error']) ? $result['error'] : 
                (isset($result['message']) ? $result['message'] : 
                "HTTP Error: $http_code - Response: " . substr($response, 0, 200));
    error_log("FAILED: " . $error_msg);
    return ['success' => false, 'error' => $error_msg];
}

/**
 * Format nomor ke format WhatsApp
 */
function formatWhatsAppNumber($phone) {
    $phone = preg_replace('/[^0-9]/', '', $phone);
    
    if (empty($phone)) {
        return '';
    }
    
    if (substr($phone, 0, 1) === '0') {
        $phone = '62' . substr($phone, 1);
    } elseif (substr($phone, 0, 2) !== '62') {
        $phone = '62' . $phone;
    }
    
    return $phone;
}

/**
 * Log ke tabel whatsapp_logs
 */
function logWhatsAppMessage($koneksi, $data) {
    $query = "INSERT INTO whatsapp_logs (no_rkm_medis, nama_pasien, nomor_wa, pesan, status, tanggal_kirim) 
              VALUES (?, ?, ?, ?, ?, NOW())";
    
    $stmt = $koneksi->prepare($query);
    if (!$stmt) {
        return ['success' => false, 'error' => 'Prepare statement failed: ' . $koneksi->error];
    }
    
    $stmt->bind_param(
        "sssss",
        $data['no_rkm_medis'],
        $data['nama_pasien'],
        $data['nomor_wa'],
        $data['pesan'],
        $data['status']
    );
    
    if ($stmt->execute()) {
        $log_id = $stmt->insert_id;
        $stmt->close();
        return ['success' => true, 'id' => $log_id];
    } else {
        $error = $stmt->error;
        $stmt->close();
        return ['success' => false, 'error' => 'Execute failed: ' . $error];
    }
}

/**
 * Update log status
 */
function updateWhatsAppLog($koneksi, $log_id, $status, $error_message = null) {
    $query = "UPDATE whatsapp_logs SET status = ?, error_message = ? WHERE id = ?";
    
    $stmt = $koneksi->prepare($query);
    if (!$stmt) {
        return false;
    }
    
    if ($error_message === null) {
        $error_message = '';
    }
    
    $stmt->bind_param("ssi", $status, $error_message, $log_id);
    $result = $stmt->execute();
    $stmt->close();
    
    return $result;
}

// ============================================================
// LOGIKA UTAMA
// ============================================================

// Ambil parameter dari URL
$no_rkm_medis = $_GET['no_rkm_medis'] ?? '';
$nama_pasien = $_GET['nama'] ?? '';

// Jika tidak ada parameter, redirect kembali
if (empty($no_rkm_medis)) {
    header("Location: monitoring_pemeriksaan_admin.php");
    exit;
}

// Ambil data pasien lengkap dari database
$query = "SELECT p.*, pr.nama_perusahaan 
          FROM pasien p 
          LEFT JOIN perusahaan pr ON p.perusahaan_pasien = pr.kode_perusahaan 
          WHERE p.no_rkm_medis = ?";
$stmt = $koneksi->prepare($query);
$stmt->bind_param("s", $no_rkm_medis);
$stmt->execute();
$result = $stmt->get_result();
$pasien = $result->fetch_assoc();
$stmt->close();

// Ambil data registrasi MCU terbaru untuk pasien ini
$query_registrasi = "SELECT id, tanggal, paket_id 
                     FROM registrasi_mcu 
                     WHERE no_rkm_medis = ? 
                     ORDER BY tanggal DESC, id DESC 
                     LIMIT 1";
$stmt_reg = $koneksi->prepare($query_registrasi);
$stmt_reg->bind_param("s", $no_rkm_medis);
$stmt_reg->execute();
$result_reg = $stmt_reg->get_result();
$registrasi = $result_reg->fetch_assoc();
$stmt_reg->close();

$registrasi_id = $registrasi['id'] ?? null;
$registrasi_date = $registrasi['tanggal'] ?? date('Y-m-d');

// Generate nama file PDF
if ($registrasi_id) {
    $pdf_filename = $no_rkm_medis . "_" . $registrasi_id . ".pdf";
} else {
    $pdf_filename = $no_rkm_medis . ".pdf";
}

$pdf_file = UPLOAD_DIR . $pdf_filename;
$pdf_exists = file_exists($pdf_file);

// Format nomor WhatsApp
$nomor_wa = '';
if (!empty($pasien['no_hp'])) {
    $nomor_wa = formatWhatsAppNumber($pasien['no_hp']);
} elseif (!empty($pasien['no_tlp'])) {
    $nomor_wa = formatWhatsAppNumber($pasien['no_tlp']);
}

// Cek status gateway
$connection_status = checkGatewayStatus($gateway_url);
$gateway_online = $connection_status['gateway_online'] ?? false;
$whatsapp_connected = $connection_status['whatsapp_connected'] ?? false;

// Variabel untuk pesan status
$message = '';
$message_type = '';

// Handle POST requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // Handle PDF Upload
    if (isset($_FILES['pdf_file']) && $_FILES['pdf_file']['error'] !== UPLOAD_ERR_NO_FILE) {
        // Validasi file upload
        $allowed_types = ['application/pdf'];
        $uploaded_file = $_FILES['pdf_file'];
        
        if ($uploaded_file['error'] === UPLOAD_ERR_OK) {
            // Cek tipe file
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime_type = finfo_file($finfo, $uploaded_file['tmp_name']);
            finfo_close($finfo);
            
            if (!in_array($mime_type, $allowed_types)) {
                $message = 'Error: File harus berformat PDF.';
                $message_type = 'danger';
            } elseif ($uploaded_file['size'] > MAX_FILE_SIZE) {
                $message = 'Error: Ukuran file maksimal 10MB.';
                $message_type = 'danger';
            } else {
                // Buat folder upload jika belum ada
                if (!file_exists(UPLOAD_DIR)) {
                    mkdir(UPLOAD_DIR, 0777, true);
                }
                
                // Hapus file lama jika ada
                if (file_exists($pdf_file)) {
                    unlink($pdf_file);
                }
                
                // Upload file
                if (move_uploaded_file($uploaded_file['tmp_name'], $pdf_file)) {
                    $message = 'File PDF berhasil diupload: ' . $pdf_filename;
                    $message_type = 'success';
                    $pdf_exists = true;
                } else {
                    $message = 'Error: Gagal mengupload file.';
                    $message_type = 'danger';
                }
            }
        } else {
            $message = 'Error: Terjadi kesalahan saat upload file.';
            $message_type = 'danger';
        }
    }
    
    // Handle re-upload PDF
    if (isset($_FILES['reupload_pdf']) && $_FILES['reupload_pdf']['error'] !== UPLOAD_ERR_NO_FILE) {
        $allowed_types = ['application/pdf'];
        $uploaded_file = $_FILES['reupload_pdf'];
        
        if ($uploaded_file['error'] === UPLOAD_ERR_OK) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime_type = finfo_file($finfo, $uploaded_file['tmp_name']);
            finfo_close($finfo);
            
            if (!in_array($mime_type, $allowed_types)) {
                $message = 'Error: File harus berformat PDF.';
                $message_type = 'danger';
            } elseif ($uploaded_file['size'] > MAX_FILE_SIZE) {
                $message = 'Error: Ukuran file maksimal 10MB.';
                $message_type = 'danger';
            } else {
                if (move_uploaded_file($uploaded_file['tmp_name'], $pdf_file)) {
                    $message = 'File PDF berhasil diupdate: ' . $pdf_filename;
                    $message_type = 'success';
                    $pdf_exists = true;
                } else {
                    $message = 'Error: Gagal mengupdate file.';
                    $message_type = 'danger';
                }
            }
        }
    }
    
    // Handle WhatsApp Sending
    if (isset($_POST['send_whatsapp']) && $_POST['send_whatsapp'] === '1') {
        $phone = $_POST['nomor_wa'] ?? $nomor_wa;
        $pesan = $_POST['pesan'] ?? '';
        $caption_input = $_POST['caption'] ?? '';
        
        // Validasi
        if (empty($phone)) {
            $message = 'Error: Nomor WhatsApp tidak tersedia.';
            $message_type = 'danger';
        } elseif (!$gateway_online) {
            $message = 'Error: WhatsApp Gateway offline.';
            $message_type = 'danger';
        } elseif (!$whatsapp_connected) {
            $message = 'Error: WhatsApp belum terhubung. Scan QR code terlebih dahulu.';
            $message_type = 'warning';
        } elseif (!$pdf_exists) {
            $message = 'Error: File PDF belum diupload.';
            $message_type = 'danger';
        } else {
            // Buat caption gabungan: caption + pesan
            $combined_caption = '';
            if (!empty($caption_input)) {
                $combined_caption .= $caption_input . "\n\n";
            }
            $combined_caption .= $pesan;
            
            // Debug: Simpan caption ke file untuk pengecekan
            $debug_dir = '../uploads/debug/';
            if (!file_exists($debug_dir)) {
                mkdir($debug_dir, 0777, true);
            }
            $debug_file = $debug_dir . 'caption_' . $no_rkm_medis . '.txt';
            file_put_contents($debug_file, $combined_caption);
            
            // Log ke error log
            error_log("=== COMBINED CAPTION ===");
            error_log($combined_caption);
            error_log("=== END CAPTION ===");
            
            // Buat log awal di database
            $log_data = [
                'no_rkm_medis' => $no_rkm_medis,
                'nama_pasien' => $nama_pasien,
                'nomor_wa' => $phone,
                'pesan' => $combined_caption,
                'status' => 'pending'
            ];
            
            $log_result = logWhatsAppMessage($koneksi, $log_data);
            
            if (!$log_result['success']) {
                $message = 'Error: Gagal membuat log pengiriman: ' . $log_result['error'];
                $message_type = 'danger';
            } else {
                $log_id = $log_result['id'];
                
                // Kirim PDF dengan caption menggunakan fungsi yang sudah diperbaiki
                error_log("Mengirim PDF ke WhatsApp...");
                $result_pdf = sendWhatsAppPDF($gateway_url, $phone, $pdf_file, $combined_caption);
                
                if ($result_pdf['success']) {
                    // Update log ke success
                    updateWhatsAppLog($koneksi, $log_id, 'success');
                    
                    $message = '✅ Hasil MCU berhasil dikirim ke WhatsApp!';
                    $message_type = 'success';
                    
                    // Simpan notifikasi sukses di session
                    $_SESSION['wa_success_message'] = $message;
                    $_SESSION['wa_message_type'] = 'success';
                    
                    // Redirect ke halaman yang sama untuk menghindari resubmit
                    header("Location: kirim_wa.php?no_rkm_medis=" . urlencode($no_rkm_medis) . "&nama=" . urlencode($nama_pasien) . "&sent=1");
                    exit;
                } else {
                    // Update log ke failed dengan error
                    updateWhatsAppLog($koneksi, $log_id, 'failed', $result_pdf['error']);
                    
                    $message = '❌ Gagal mengirim PDF: ' . $result_pdf['error'];
                    $message_type = 'warning';
                    
                    // Simpan notifikasi warning di session
                    $_SESSION['wa_success_message'] = $message;
                    $_SESSION['wa_message_type'] = 'warning';
                    
                    header("Location: kirim_wa.php?no_rkm_medis=" . urlencode($no_rkm_medis) . "&nama=" . urlencode($nama_pasien) . "&sent=1");
                    exit;
                }
            }
        }
    }
    
    // Handle Refresh Status
    if (isset($_POST['refresh_status'])) {
        $connection_status = checkGatewayStatus($gateway_url);
        $gateway_online = $connection_status['gateway_online'] ?? false;
        $whatsapp_connected = $connection_status['whatsapp_connected'] ?? false;
        
        $message = 'Status diperbarui: ' . ($gateway_online ? 'Gateway Online' : 'Gateway Offline') . 
                   ' | ' . ($whatsapp_connected ? 'WhatsApp Connected' : 'WhatsApp Not Connected');
        $message_type = 'info';
    }
    
    // Handle Delete PDF
    if (isset($_POST['delete_pdf'])) {
        if (file_exists($pdf_file)) {
            if (unlink($pdf_file)) {
                $message = 'File PDF berhasil dihapus.';
                $message_type = 'success';
                $pdf_exists = false;
            } else {
                $message = 'Gagal menghapus file PDF.';
                $message_type = 'danger';
            }
        }
    }
}

// Cek jika ada notifikasi dari session
if (isset($_SESSION['wa_success_message'])) {
    $message = $_SESSION['wa_success_message'];
    $message_type = $_SESSION['wa_message_type'];
    
    // Hapus dari session setelah ditampilkan
    unset($_SESSION['wa_success_message']);
    unset($_SESSION['wa_message_type']);
}

// Set variabel untuk header
$title = "Kirim Hasil MCU ke WhatsApp";
$username = $_SESSION['user'] ?? 'Administrator';
?>

<?php 
// Include header tanpa chart.js
$disable_charts = true;
$disable_datatables = true;
include 'header.php'; 
?>

<?php include 'sidebar.php'; ?>

<!-- Content Wrapper -->
<div id="content-wrapper" class="d-flex flex-column">
    <!-- Main Content -->
    <div id="content">
        <?php include 'navbar.php'; ?>
        
        <!-- Begin Page Content -->
        <div class="container-fluid">
            <!-- Page Heading -->
            <div class="d-sm-flex align-items-center justify-content-between mb-4">
                <h1 class="h3 mb-0 text-gray-800">
                    <i class="fab fa-whatsapp mr-2"></i>Kirim Hasil MCU ke WhatsApp
                </h1>
                <div class="text-muted small"><?php echo date('l, d F Y'); ?></div>
            </div>

            <!-- Status Message -->
            <?php if (!empty($message)): ?>
            <div class="row mb-4">
                <div class="col-12">
                    <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show">
                        <i class="fas fa-<?php echo $message_type === 'success' ? 'check-circle' : ($message_type === 'warning' ? 'exclamation-circle' : 'exclamation-triangle'); ?> mr-2"></i>
                        <?php echo htmlspecialchars($message); ?>
                        <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- Debug Info -->
            <?php if (isset($_GET['debug'])): ?>
            <div class="alert alert-info mb-4">
                <h6><i class="fas fa-bug mr-2"></i>Debug Information</h6>
                <pre style="font-size: 11px;"><?php 
                    echo "Gateway Status:\n";
                    print_r($connection_status);
                    echo "\n\nPDF File Info:\n";
                    echo "Path: " . $pdf_file . "\n";
                    echo "Exists: " . ($pdf_exists ? 'Yes' : 'No') . "\n";
                    if ($pdf_exists) {
                        echo "Size: " . filesize($pdf_file) . " bytes\n";
                        echo "Modified: " . date('Y-m-d H:i:s', filemtime($pdf_file)) . "\n";
                    }
                ?></pre>
                <button class="btn btn-sm btn-secondary" onclick="$(this).parent().hide()">Hide Debug</button>
            </div>
            <?php endif; ?>

            <!-- Status WhatsApp Gateway -->
            <div class="row mb-4">
                <div class="col-md-12">
                    <div class="card shadow border-<?php echo $gateway_online ? 'success' : 'danger'; ?>">
                        <div class="card-header py-3 bg-<?php echo $gateway_online ? 'success' : 'danger'; ?> text-white">
                            <div class="d-flex justify-content-between align-items-center">
                                <h6 class="m-0 font-weight-bold">
                                    <i class="fas fa-network-wired mr-2"></i>Status WhatsApp Gateway
                                </h6>
                                <div>
                                    <a href="?no_rkm_medis=<?php echo urlencode($no_rkm_medis); ?>&nama=<?php echo urlencode($nama_pasien); ?>&debug=1" 
                                       class="btn btn-light btn-sm mr-2">
                                        <i class="fas fa-bug mr-1"></i> Debug
                                    </a>
                                    <form method="post" class="d-inline">
                                        <button type="submit" name="refresh_status" class="btn btn-light btn-sm">
                                            <i class="fas fa-sync-alt mr-1"></i> Refresh Status
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-4">
                                    <div class="d-flex align-items-center mb-3">
                                        <div class="mr-3">
                                            <?php if ($gateway_online): ?>
                                                <i class="fas fa-server text-success fa-2x"></i>
                                            <?php else: ?>
                                                <i class="fas fa-server text-danger fa-2x"></i>
                                            <?php endif; ?>
                                        </div>
                                        <div>
                                            <h5 class="mb-0">Gateway Server</h5>
                                            <p class="mb-0">
                                                <?php if ($gateway_online): ?>
                                                    <span class="badge badge-success">Online</span>
                                                <?php else: ?>
                                                    <span class="badge badge-danger">Offline</span>
                                                <?php endif; ?>
                                            </p>
                                            <small class="text-muted">
                                                <?php echo WHATSAPP_GATEWAY_HOST; ?>:<?php echo WHATSAPP_GATEWAY_PORT; ?>
                                            </small>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="col-md-4">
                                    <div class="d-flex align-items-center mb-3">
                                        <div class="mr-3">
                                            <?php if ($whatsapp_connected): ?>
                                                <i class="fab fa-whatsapp text-success fa-2x"></i>
                                            <?php else: ?>
                                                <i class="fab fa-whatsapp text-warning fa-2x"></i>
                                            <?php endif; ?>
                                        </div>
                                        <div>
                                            <h5 class="mb-0">WhatsApp Connection</h5>
                                            <p class="mb-0">
                                                <?php if ($whatsapp_connected): ?>
                                                    <span class="badge badge-success">Connected</span>
                                                <?php else: ?>
                                                    <span class="badge badge-warning">Not Connected</span>
                                                <?php endif; ?>
                                            </p>
                                            <?php if (!$whatsapp_connected && $gateway_online): ?>
                                                <small class="text-info">
                                                    <i class="fas fa-qrcode mr-1"></i> 
                                                    <a href="<?php echo $gateway_url; ?>/qr" target="_blank">Scan QR Code</a>
                                                </small>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="col-md-4">
                                    <div class="d-flex align-items-center mb-3">
                                        <div class="mr-3">
                                            <i class="fas fa-info-circle text-info fa-2x"></i>
                                        </div>
                                        <div>
                                            <h5 class="mb-0">Connection Info</h5>
                                            <p class="mb-0">
                                                <?php if ($gateway_online && isset($connection_status['endpoint'])): ?>
                                                    <span class="badge badge-info">
                                                        <?php echo $connection_status['endpoint']; ?>
                                                    </span>
                                                <?php endif; ?>
                                            </p>
                                            <small class="text-muted">
                                                <?php echo $connection_status['message'] ?? 'Status tidak diketahui'; ?>
                                            </small>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <?php if (!$gateway_online): ?>
                                <div class="alert alert-danger mt-3">
                                    <div class="d-flex align-items-center">
                                        <i class="fas fa-exclamation-triangle fa-2x mr-3"></i>
                                        <div>
                                            <h5 class="alert-heading mb-1">WhatsApp Gateway Offline!</h5>
                                            <p class="mb-0">
                                                WhatsApp Gateway tidak dapat diakses di 
                                                <strong><?php echo WHATSAPP_GATEWAY_HOST; ?>:<?php echo WHATSAPP_GATEWAY_PORT; ?></strong>. 
                                                Pastikan:
                                            </p>
                                            <ol class="mb-0 pl-3">
                                                <li>Server WhatsApp Gateway berjalan</li>
                                                <li>Port <?php echo WHATSAPP_GATEWAY_PORT; ?> tidak diblokir firewall</li>
                                                <li>Server dapat diakses dari jaringan ini</li>
                                            </ol>
                                        </div>
                                    </div>
                                </div>
                            <?php elseif (!$whatsapp_connected): ?>
                                <div class="alert alert-warning mt-3">
                                    <div class="d-flex align-items-center">
                                        <i class="fas fa-exclamation-circle fa-2x mr-3"></i>
                                        <div>
                                            <h5 class="alert-heading mb-1">WhatsApp Not Connected!</h5>
                                            <p class="mb-0">
                                                Gateway server online tetapi WhatsApp belum terhubung. 
                                                <a href="<?php echo $gateway_url; ?>/qr" target="_blank" class="btn btn-sm btn-info ml-2">
                                                    <i class="fas fa-qrcode mr-1"></i> Scan QR Code
                                                </a>
                                            </p>
                                            <p class="mb-0 small mt-2">
                                                <i class="fas fa-lightbulb mr-1"></i>
                                                Cek WhatsApp Gateway di server untuk melihat QR code atau restart service.
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            <?php else: ?>
                                <div class="alert alert-success mt-3">
                                    <div class="d-flex align-items-center">
                                        <i class="fas fa-check-circle fa-2x mr-3"></i>
                                        <div>
                                            <h5 class="alert-heading mb-1">WhatsApp Gateway Ready!</h5>
                                            <p class="mb-0">
                                                Gateway server dan WhatsApp siap untuk mengirim pesan.
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Info Pasien dan Registrasi -->
            <div class="card shadow mb-4">
                <div class="card-header py-3 bg-primary text-white">
                    <h6 class="m-0 font-weight-bold">
                        <i class="fas fa-user mr-2"></i>Data Pasien & Registrasi
                    </h6>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-4">
                            <div class="table-responsive">
                                <table class="table table-bordered table-sm" width="100%" cellspacing="0">
                                    <tbody>
                                        <tr>
                                            <th width="50%" class="bg-light">No. Rekam Medis</th>
                                            <td><strong><?php echo htmlspecialchars($pasien['no_rkm_medis'] ?? ''); ?></strong></td>
                                        </tr>
                                        <tr>
                                            <th class="bg-light">Nama Pasien</th>
                                            <td><strong><?php echo htmlspecialchars($pasien['nm_pasien'] ?? ''); ?></strong></td>
                                        </tr>
                                        <tr>
                                            <th class="bg-light">NIK</th>
                                            <td><?php echo htmlspecialchars($pasien['no_ktp'] ?? '-'); ?></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="table-responsive">
                                <table class="table table-bordered table-sm" width="100%" cellspacing="0">
                                    <tbody>
                                        <tr>
                                            <th width="50%" class="bg-light">Perusahaan</th>
                                            <td><?php echo htmlspecialchars($pasien['nama_perusahaan'] ?? '-'); ?></td>
                                        </tr>
                                        <tr>
                                            <th class="bglight">Registrasi ID</th>
                                            <td>
                                                <?php if ($registrasi_id): ?>
                                                    <span class="badge badge-info">#<?php echo $registrasi_id; ?></span>
                                                <?php else: ?>
                                                    <span class="badge badge-warning">Belum ada registrasi</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                        <tr>
                                            <th class="bg-light">Tanggal Registrasi</th>
                                            <td>
                                                <?php echo !empty($registrasi_date) ? date('d-m-Y', strtotime($registrasi_date)) : '-'; ?>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="table-responsive">
                                <table class="table table-bordered table-sm" width="100%" cellspacing="0">
                                    <tbody>
                                        <tr>
                                            <th width="50%" class="bg-light">No. Telepon</th>
                                            <td>
                                                <?php if (!empty($pasien['no_tlp'])): ?>
                                                    <i class="fas fa-phone text-success mr-1"></i> 
                                                    <?php echo htmlspecialchars($pasien['no_tlp']); ?>
                                                <?php else: ?>
                                                    <span class="text-muted">-</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                        <tr>
                                            <th class="bg-light">No. HP</th>
                                            <td>
                                                <?php if (!empty($pasien['no_hp'])): ?>
                                                    <i class="fas fa-mobile-alt text-primary mr-1"></i> 
                                                    <?php echo htmlspecialchars($pasien['no_hp']); ?>
                                                <?php else: ?>
                                                    <span class="text-muted">-</span>
                                                <?php endif; ?>
                                            </tr>
                                        <tr>
                                            <th class="bg-light">Nama File PDF</th>
                                            <td>
                                                <code><?php echo htmlspecialchars($pdf_filename); ?></code>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Status WhatsApp -->
                    <div class="row mt-3">
                        <div class="col-md-12">
                            <div class="alert <?php echo !empty($nomor_wa) ? 'alert-success' : 'alert-danger'; ?> mb-0">
                                <div class="d-flex align-items-center">
                                    <i class="fab fa-whatsapp fa-2x mr-3 <?php echo !empty($nomor_wa) ? 'text-success' : 'text-danger'; ?>"></i>
                                    <div>
                                        <h5 class="alert-heading mb-1">
                                            <?php echo !empty($nomor_wa) ? 'Nomor WhatsApp Tersedia' : 'Nomor WhatsApp Tidak Tersedia'; ?>
                                        </h5>
                                        <p class="mb-0">
                                            <?php if (!empty($nomor_wa)): ?>
                                                <strong><?php echo htmlspecialchars($nomor_wa); ?></strong>
                                                <span class="badge badge-success ml-2">Format 62 siap</span>
                                            <?php else: ?>
                                                Pasien tidak memiliki nomor telepon/HP yang valid untuk WhatsApp
                                            <?php endif; ?>
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Upload File PDF Section -->
            <?php if (!$pdf_exists): ?>
            <div class="card shadow mb-4 border-warning">
                <div class="card-header py-3 bg-warning text-dark">
                    <h6 class="m-0 font-weight-bold">
                        <i class="fas fa-upload mr-2"></i>Upload File PDF
                    </h6>
                </div>
                <div class="card-body">
                    <form method="post" enctype="multipart/form-data">
                        <div class="row">
                            <div class="col-md-8">
                                <div class="form-group">
                                    <label class="font-weight-bold text-primary">
                                        <i class="fas fa-file-pdf mr-1"></i>Pilih File PDF Hasil MCU
                                    </label>
                                    <div class="custom-file">
                                        <input type="file" class="custom-file-input" id="pdf_file" name="pdf_file" accept=".pdf" required>
                                        <label class="custom-file-label" for="pdf_file">Pilih file PDF...</label>
                                    </div>
                                    <small class="form-text text-muted">
                                        Format: PDF, Maksimal: 10MB. Nama file akan otomatis: 
                                        <code><?php echo htmlspecialchars($pdf_filename); ?></code>
                                    </small>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label class="font-weight-bold text-primary">
                                        <i class="fas fa-info-circle mr-1"></i>Informasi File
                                    </label>
                                    <div class="border p-3 rounded bg-light">
                                        <p class="mb-2">
                                            <strong>Nama file akan diubah menjadi:</strong><br>
                                            <code><?php echo htmlspecialchars($pdf_filename); ?></code>
                                        </p>
                                        <p class="mb-0 small text-muted">
                                            <i class="fas fa-lightbulb mr-1"></i> File lama akan digantikan jika sudah ada
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-12">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-upload mr-2"></i> Upload File PDF
                                </button>
                                <a href="monitoring_pemeriksaan_admin.php" class="btn btn-secondary ml-2">
                                    <i class="fas fa-times mr-2"></i> Kembali
                                </a>
                            </div>
                        </div>
                    </form>
                    
                    <hr class="my-4">
                    
                    <div class="alert alert-info">
                        <div class="d-flex align-items-center">
                            <i class="fas fa-exclamation-circle fa-2x mr-3"></i>
                            <div>
                                <h5 class="alert-heading">File PDF Belum Tersedia</h5>
                                <p class="mb-1">Untuk mengirim hasil MCU via WhatsApp, Anda perlu mengupload file PDF terlebih dahulu.</p>
                                <p class="mb-0">Setelah file diupload, formulir pengiriman WhatsApp akan muncul di bawah.</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- Form Kirim WhatsApp (Hanya tampil jika PDF ada) -->
            <?php if ($pdf_exists): ?>
            <div class="card shadow mb-4 border-success">
                <div class="card-header py-3 bg-success text-white">
                    <h6 class="m-0 font-weight-bold">
                        <i class="fas fa-paper-plane mr-2"></i>Form Pengiriman WhatsApp
                        <?php if (!$gateway_online): ?>
                            <span class="badge badge-danger ml-2">Gateway Offline</span>
                        <?php elseif (!$whatsapp_connected): ?>
                            <span class="badge badge-warning ml-2">WhatsApp Not Connected</span>
                        <?php else: ?>
                            <span class="badge badge-light ml-2">Ready to Send</span>
                        <?php endif; ?>
                    </h6>
                </div>
                <div class="card-body">
                    <form method="post" enctype="multipart/form-data" id="whatsappForm">
                        <input type="hidden" name="send_whatsapp" value="1">
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="font-weight-bold text-primary">
                                        <i class="fas fa-phone mr-1"></i>Nomor WhatsApp Tujuan
                                    </label>
                                    <div class="input-group">
                                        <div class="input-group-prepend">
                                            <span class="input-group-text bg-success text-white">
                                                <i class="fab fa-whatsapp"></i>
                                            </span>
                                        </div>
                                        <input type="text" class="form-control" id="nomor_wa" name="nomor_wa" 
                                               value="<?php echo htmlspecialchars($nomor_wa); ?>" 
                                               placeholder="62xxxxxxxxxxx" required>
                                    </div>
                                    <small class="form-text text-muted">
                                        Format internasional: 62 diikuti nomor (contoh: 6281234567890)
                                    </small>
                                </div>
                                
                                <div class="form-group">
                                    <label class="font-weight-bold text-primary">
                                        <i class="fas fa-tag mr-1"></i>Judul PDF
                                    </label>
                                    <input type="text" class="form-control" id="caption" name="caption" 
                                           value="Hasil Pemeriksaan MCU - <?php echo htmlspecialchars($nama_pasien); ?>">
                                    <small class="form-text text-muted">
                                        Judul singkat yang muncul di WhatsApp
                                    </small>
                                </div>
                                
                                <!-- Gateway Status -->
                                <div class="border p-3 rounded mt-3" style="background-color: <?php echo $gateway_online ? '#d4edda' : '#f8d7da'; ?>">
                                    <h6 class="font-weight-bold mb-2">
                                        <i class="fas fa-server mr-1"></i> Gateway Status
                                    </h6>
                                    <div class="row">
                                        <div class="col-6">
                                            <small class="text-muted">Server:</small><br>
                                            <?php if ($gateway_online): ?>
                                                <span class="badge badge-success">Online</span>
                                            <?php else: ?>
                                                <span class="badge badge-danger">Offline</span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="col-6">
                                            <small class="text-muted">WhatsApp:</small><br>
                                            <?php if ($whatsapp_connected): ?>
                                                <span class="badge badge-success">Connected</span>
                                            <?php else: ?>
                                                <span class="badge badge-warning">Not Connected</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="mt-2">
                                        <small class="text-muted">
                                            <i class="fas fa-link mr-1"></i>
                                            <?php echo WHATSAPP_GATEWAY_HOST; ?>:<?php echo WHATSAPP_GATEWAY_PORT; ?>
                                        </small>
                                    </div>
                                    <?php if (!$gateway_online): ?>
                                        <div class="mt-2">
                                            <small class="text-danger">
                                                <i class="fas fa-exclamation-triangle mr-1"></i>
                                                Gateway offline - tidak dapat mengirim
                                            </small>
                                        </div>
                                    <?php elseif (!$whatsapp_connected): ?>
                                        <div class="mt-2">
                                            <small class="text-warning">
                                                <i class="fas fa-exclamation-circle mr-1"></i>
                                                WhatsApp belum connect - scan QR code terlebih dahulu
                                            </small>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="font-weight-bold text-primary">
                                        <i class="fas fa-file-pdf mr-1"></i>Status File PDF
                                    </label>
                                    <div class="pdf-status p-3 border rounded bg-light">
                                        <div class="d-flex align-items-center">
                                            <div class="mr-3">
                                                <i class="fas fa-file-pdf fa-3x text-danger"></i>
                                            </div>
                                            <div>
                                                <h5 class="mb-1 text-success">
                                                    File PDF Tersedia
                                                </h5>
                                                <p class="mb-1">
                                                    <span class="badge badge-success">Siap dikirim</span>
                                                    <?php echo htmlspecialchars($pdf_filename); ?>
                                                </p>
                                                <p class="mb-2 small text-muted">
                                                    Ukuran: <?php echo round(filesize($pdf_file) / 1024, 2); ?> KB | 
                                                    Modifikasi: <?php echo date('d-m-Y H:i', filemtime($pdf_file)); ?>
                                                </p>
                                                <div>
                                                    <a href="<?php echo $pdf_file; ?>" target="_blank" 
                                                       class="btn btn-sm btn-outline-primary">
                                                        <i class="fas fa-eye mr-1"></i> Preview
                                                    </a>
                                                    <a href="<?php echo $pdf_file; ?>" download 
                                                       class="btn btn-sm btn-outline-success">
                                                        <i class="fas fa-download mr-1"></i> Download
                                                    </a>
                                                    <form method="post" class="d-inline" onsubmit="return confirm('Hapus file PDF ini?');">
                                                        <input type="hidden" name="delete_pdf" value="1">
                                                        <button type="submit" class="btn btn-sm btn-outline-danger">
                                                            <i class="fas fa-trash mr-1"></i> Hapus
                                                        </button>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Upload Ulang PDF -->
                                <div class="form-group mt-3">
                                    <label class="font-weight-bold text-primary">
                                        <i class="fas fa-redo mr-1"></i>Upload Ulang PDF
                                    </label>
                                    <div class="custom-file">
                                        <input type="file" class="custom-file-input" id="reupload_pdf" name="reupload_pdf" accept=".pdf">
                                        <label class="custom-file-label" for="reupload_pdf">Ganti file PDF...</label>
                                    </div>
                                    <small class="form-text text-muted">
                                        Kosongkan jika tidak ingin mengganti file PDF
                                    </small>
                                </div>
                            </div>
                        </div>
                        
                        <div class="row mt-3">
                            <div class="col-md-12">
                                <div class="form-group">
                                    <label class="font-weight-bold text-primary">
                                        <i class="fas fa-comment mr-1"></i>Pesan WhatsApp (Akan dikirim bersama PDF)
                                    </label>
                                    <textarea class="form-control" id="pesan" name="pesan" rows="8" required>Yth. Bapak/Ibu <?php echo htmlspecialchars($nama_pasien); ?>,

Dengan hormat,
Bersama pesan ini kami sampaikan hasil pemeriksaan Medical Check Up (MCU) Bapak/Ibu.

📋 Detail Pemeriksaan:
• Nama Pasien: <?php echo htmlspecialchars($nama_pasien); ?>
• Nomor Rekam Medis: <?php echo htmlspecialchars($no_rkm_medis); ?>
• Perusahaan: <?php echo htmlspecialchars($pasien['nama_perusahaan'] ?? ''); ?>
• Tanggal Pemeriksaan: <?php echo date('d-m-Y', strtotime($registrasi_date)); ?>

📄 Lampiran Dokumen:
Hasil pemeriksaan MCU dalam format PDF terlampir.

📝 Informasi Tambahan:
Silakan mengunduh dokumen PDF terlampir.
Harap simpan dokumen tersebut untuk keperluan selanjutnya.
Apabila Bapak/Ibu memerlukan informasi lebih lanjut, silakan menghubungi kami.

Atas perhatian dan kepercayaan Bapak/Ibu, kami ucapkan terima kasih.

Hormat kami,
🏥 Bhina Migas Medical Center
📍 Alamat: Jln Diponegoro No 9 Cepu</textarea>
                                    <div class="mt-2">
                                        <small class="text-muted">
                                            <i class="fas fa-lightbulb mr-1"></i> File PDF dan pesan ini akan dikirim dalam SATU kiriman WhatsApp
                                        </small>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="row mt-3">
                            <div class="col-md-12">
                                <div class="form-group">
                                    <div class="custom-control custom-checkbox">
                                        <input type="checkbox" class="custom-control-input" id="konfirmasi" required>
                                        <label class="custom-control-label font-weight-bold text-danger" for="konfirmasi">
                                            <i class="fas fa-check-circle mr-1"></i> Saya telah memverifikasi data dan siap mengirim hasil MCU ke WhatsApp pasien
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="row mt-4">
                            <div class="col-md-12">
                                <hr>
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <a href="monitoring_pemeriksaan_admin.php" class="btn btn-secondary">
                                            <i class="fas fa-arrow-left mr-2"></i> Kembali ke Monitoring
                                        </a>
                                        <a href="?no_rkm_medis=<?php echo urlencode($no_rkm_medis); ?>&nama=<?php echo urlencode($nama_pasien); ?>" 
                                           class="btn btn-info ml-2">
                                            <i class="fas fa-redo mr-2"></i> Muat Ulang
                                        </a>
                                    </div>
                                    
                                    <div>
                                        <?php if ($gateway_online && $whatsapp_connected && !empty($nomor_wa)): ?>
                                        <button type="button" class="btn btn-success" id="submitBtn">
                                            <i class="fab fa-whatsapp mr-2"></i> Kirim PDF dengan Pesan
                                        </button>
                                        <?php else: ?>
                                        <button type="button" class="btn btn-success" disabled>
                                            <i class="fab fa-whatsapp mr-2"></i> 
                                            <?php if (empty($nomor_wa)): ?>
                                                Nomor WhatsApp Tidak Tersedia
                                            <?php elseif (!$gateway_online): ?>
                                                Gateway Offline
                                            <?php elseif (!$whatsapp_connected): ?>
                                                WhatsApp Not Connected
                                            <?php endif; ?>
                                        </button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </form>
                    
                    <?php if (empty($nomor_wa)): ?>
                        <div class="alert alert-warning mt-3">
                            <div class="d-flex align-items-center">
                                <i class="fas fa-exclamation-circle fa-2x mr-3"></i>
                                <div>
                                    <h5 class="alert-heading">Nomor WhatsApp Tidak Tersedia!</h5>
                                    <p class="mb-1">Pasien tidak memiliki nomor telepon/HP yang valid untuk WhatsApp.</p>
                                    <p class="mb-0">
                                        <button type="button" class="btn btn-sm btn-outline-success" id="manualNumberBtn">
                                            <i class="fas fa-keyboard mr-1"></i> Masukkan Nomor Manual
                                        </button>
                                    </p>
                                </div>
                            </div>
                        </div>
                    <?php elseif (!$gateway_online): ?>
                        <div class="alert alert-danger mt-3">
                            <div class="d-flex align-items-center">
                                <i class="fas fa-exclamation-triangle fa-2x mr-3"></i>
                                <div>
                                    <h5 class="alert-heading">WhatsApp Gateway Offline!</h5>
                                    <p class="mb-1">
                                        Gateway server di <?php echo WHATSAPP_GATEWAY_HOST; ?>:<?php echo WHATSAPP_GATEWAY_PORT; ?> tidak dapat diakses.
                                        Pastikan WhatsApp Gateway sedang berjalan.
                                    </p>
                                </div>
                            </div>
                        </div>
                    <?php elseif (!$whatsapp_connected): ?>
                        <div class="alert alert-warning mt-3">
                            <div class="d-flex align-items-center">
                                <i class="fas fa-exclamation-circle fa-2x mr-3"></i>
                                <div>
                                    <h5 class="alert-heading">WhatsApp Not Connected!</h5>
                                    <p class="mb-1">
                                        WhatsApp Gateway tidak terhubung ke WhatsApp Web. 
                                        <a href="http://<?php echo WHATSAPP_GATEWAY_HOST; ?>:<?php echo WHATSAPP_GATEWAY_PORT; ?>/qr" target="_blank" 
                                           class="btn btn-sm btn-info ml-2">
                                            <i class="fas fa-qrcode mr-1"></i> Scan QR Code
                                        </a>
                                    </p>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- Informasi dan Troubleshooting -->
            <div class="row">
                <div class="col-md-6">
                    <div class="card shadow mb-4">
                        <div class="card-header py-3 bg-info text-white">
                            <h6 class="m-0 font-weight-bold">
                                <i class="fas fa-info-circle mr-2"></i>Informasi Gateway
                            </h6>
                        </div>
                        <div class="card-body">
                            <ul class="list-unstyled">
                                <li class="mb-2">
                                    <i class="fas fa-server text-primary mr-2"></i>
                                    <strong>Server:</strong> <?php echo WHATSAPP_GATEWAY_HOST; ?>
                                </li>
                                <li class="mb-2">
                                    <i class="fas fa-plug text-success mr-2"></i>
                                    <strong>Port:</strong> <?php echo WHATSAPP_GATEWAY_PORT; ?>
                                </li>
                                <li class="mb-2">
                                    <i class="fas fa-clock text-warning mr-2"></i>
                                    <strong>Timeout:</strong> <?php echo GATEWAY_TIMEOUT; ?> detik
                                </li>
                                <li class="mb-2">
                                    <i class="fas fa-file-pdf text-danger mr-2"></i>
                                    <strong>Max File Size:</strong> 10MB
                                </li>
                                <li class="mb-2">
                                    <i class="fas fa-mobile-alt text-success mr-2"></i>
                                    <strong>Format Nomor:</strong> 62xxxxxxxxxxx
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-6">
                    <div class="card shadow mb-4">
                        <div class="card-header py-3 bg-warning text-dark">
                            <h6 class="m-0 font-weight-bold">
                                <i class="fas fa-wrench mr-2"></i>Troubleshooting
                            </h6>
                        </div>
                        <div class="card-body">
                            <ul class="list-unstyled">
                                <li class="mb-2">
                                    <i class="fas fa-check-circle text-success mr-2"></i>
                                    <span>Cek: <code>http://<?php echo WHATSAPP_GATEWAY_HOST; ?>:<?php echo WHATSAPP_GATEWAY_PORT; ?>/status</code></span>
                                </li>
                                <li class="mb-2">
                                    <i class="fas fa-check-circle text-success mr-2"></i>
                                    <span>Cek firewall untuk port <?php echo WHATSAPP_GATEWAY_PORT; ?></span>
                                </li>
                                <li class="mb-2">
                                    <i class="fas fa-check-circle text-success mr-2"></i>
                                    <span>Scan QR code di <code>/qr</code> endpoint</span>
                                </li>
                                <li class="mb-2">
                                    <i class="fas fa-check-circle text-success mr-2"></i>
                                    <span>Restart WhatsApp Gateway service</span>
                                </li>
                                <li class="mb-2">
                                    <i class="fas fa-check-circle text-success mr-2"></i>
                                    <span>Gunakan mode debug untuk informasi detail</span>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

        </div>
        <!-- /.container-fluid -->

        <?php include 'footer.php'; ?>
    </div>
</div>

<!-- Bootstrap core JavaScript-->
<script src="../vendor/jquery/jquery.min.js"></script>
<script src="../vendor/bootstrap/js/bootstrap.bundle.min.js"></script>

<!-- Core plugin JavaScript-->
<script src="../vendor/jquery-easing/jquery.easing.min.js"></script>

<!-- Custom scripts for all pages-->
<script src="../js/sb-admin-2.min.js"></script>

<!-- SweetAlert2 -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script>
$(document).ready(function() {
    // Auto close alert
    setTimeout(function() {
        $(".alert").fadeTo(500, 0).slideUp(500, function(){
            $(this).remove(); 
        });
    }, 5000);
    
    // Custom file input label
    $('.custom-file-input').on('change', function() {
        let fileName = $(this).val().split('\\').pop();
        $(this).next('.custom-file-label').addClass("selected").html(fileName);
    });
    
    // Format nomor telepon otomatis
    $('#nomor_wa').on('blur', function() {
        let nomor = $(this).val().replace(/[^0-9]/g, '');
        
        if (nomor.startsWith('0')) {
            nomor = '62' + nomor.substring(1);
        } else if (!nomor.startsWith('62') && nomor.length > 0) {
            nomor = '62' + nomor;
        }
        
        $(this).val(nomor);
    });
    
    // Tombol manual number
    $('#manualNumberBtn').on('click', function() {
        Swal.fire({
            title: 'Masukkan Nomor WhatsApp Manual',
            input: 'text',
            inputLabel: 'Nomor WhatsApp (format 62xxxxxxxxxxx)',
            inputPlaceholder: '6281234567890',
            showCancelButton: true,
            confirmButtonText: 'Gunakan Nomor Ini',
            cancelButtonText: 'Batal',
            inputValidator: (value) => {
                if (!value.match(/^62\d{9,13}$/)) {
                    return 'Format nomor tidak valid! Harus 62xxxxxxxxxxx';
                }
            }
        }).then((result) => {
            if (result.isConfirmed) {
                $('#nomor_wa').val(result.value);
                $('#submitBtn').prop('disabled', false);
                
                Swal.fire({
                    title: 'Berhasil!',
                    text: 'Nomor berhasil diubah. Silakan lanjutkan pengiriman.',
                    icon: 'success',
                    timer: 2000,
                    showConfirmButton: false
                });
            }
        });
    });
    
    // Submit form WhatsApp
    $('#submitBtn').on('click', function() {
        const nomor = $('#nomor_wa').val();
        const konfirmasi = $('#konfirmasi').is(':checked');
        const gatewayOnline = <?php echo $gateway_online ? 'true' : 'false'; ?>;
        const whatsappConnected = <?php echo $whatsapp_connected ? 'true' : 'false'; ?>;
        
        if (!gatewayOnline) {
            Swal.fire({
                title: 'Gateway Offline',
                text: 'Tidak dapat mengirim karena WhatsApp Gateway offline.',
                icon: 'error',
                confirmButtonText: 'OK'
            });
            return false;
        }
        
        if (!whatsappConnected) {
            Swal.fire({
                title: 'WhatsApp Not Connected',
                text: 'WhatsApp belum terhubung. Scan QR code terlebih dahulu.',
                icon: 'warning',
                confirmButtonText: 'OK'
            });
            return false;
        }
        
        if (!konfirmasi) {
            Swal.fire({
                title: 'Konfirmasi Diperlukan',
                text: 'Harap centang kotak konfirmasi sebelum mengirim.',
                icon: 'warning',
                confirmButtonText: 'OK'
            });
            return false;
        }
        
        if (!nomor.match(/^62\d{9,13}$/)) {
            Swal.fire({
                title: 'Format Nomor Salah',
                text: 'Format nomor WhatsApp tidak valid. Harus 62 diikuti 9-13 digit angka.',
                icon: 'error',
                confirmButtonText: 'OK'
            });
            return false;
        }
        
        Swal.fire({
            title: 'Konfirmasi Pengiriman',
            html: `<div class="text-left">
                    <strong>Kirim hasil MCU ke:</strong><br>
                    <code>${nomor}</code><br><br>
                    
                    <strong>Metode Pengiriman:</strong><br>
                    <i class="fas fa-file-pdf text-danger mr-1"></i> File PDF dengan caption<br>
                    <i class="fas fa-comment text-primary mr-1"></i> Pesan sebagai caption PDF<br>
                    <i class="fas fa-check-circle text-success mr-1"></i> SATU kiriman WhatsApp<br><br>
                    
                    <small class="text-muted">Proses ini memerlukan waktu 5-30 detik</small>
                   </div>`,
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Ya, Kirim Sekarang',
            cancelButtonText: 'Periksa Kembali',
            confirmButtonColor: '#25D366',
            cancelButtonColor: '#6c757d',
            width: '500px'
        }).then((result) => {
            if (result.isConfirmed) {
                // Show loading
                const submitBtn = $('#submitBtn');
                const originalHtml = submitBtn.html();
                submitBtn.html('<i class="fas fa-spinner fa-spin mr-2"></i> Mengirim PDF dengan Pesan...').prop('disabled', true);
                
                // Submit form setelah 1 detik (untuk animasi loading)
                setTimeout(() => {
                    $('#whatsappForm').submit();
                }, 1000);
            }
        });
    });
});
</script>

</body>
</html>
<?php
$koneksi->close();
ob_end_flush();
?>
