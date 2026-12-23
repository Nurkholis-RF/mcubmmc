<?php
session_start();
require_once '../conf/koneksi.php';

header('Content-Type: application/json');

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'perusahaan') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['no_rkm_medis']) || !isset($_POST['company_id'])) {
        echo json_encode(['success' => false, 'message' => 'Data tidak lengkap']);
        exit;
    }

    $no_rkm_medis = trim($_POST['no_rkm_medis']);
    $company_id = trim($_POST['company_id']);
    
    // Validate ownership
    $check_query = "SELECT COUNT(*) as count FROM pasien WHERE no_rkm_medis = ? AND perusahaan_pasien = ?";
    $stmt = $koneksi->prepare($check_query);
    
    if (!$stmt) {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $koneksi->error]);
        exit;
    }
    
    $stmt->bind_param("ss", $no_rkm_medis, $company_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $exists = $row['count'];
    $stmt->close();
    
    if (!$exists) {
        echo json_encode(['success' => false, 'message' => 'Karyawan tidak ditemukan atau tidak memiliki akses']);
        exit;
    }
    
    // Prepare update data
    $update_fields = [];
    $update_values = [];
    $types = '';
    
    $allowed_fields = [
        'nm_pasien' => 's',
        'no_ktp' => 's', 
        'jk' => 's',
        'tgl_lahir' => 's',
        'pekerjaan' => 's',
        'gol_darah' => 's',
        'stts_nikah' => 's',
        'agama' => 's',
        'alamat' => 's',
        'no_tlp' => 's',
        'email' => 's'
    ];
    
    foreach ($allowed_fields as $field => $type) {
        if (isset($_POST[$field])) {
            $update_fields[] = "$field = ?";
            $update_values[] = trim($_POST[$field]);
            $types .= $type;
        }
    }
    
    // Handle file upload
    if (isset($_FILES['foto_pasien']) && $_FILES['foto_pasien']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = '../uploads/pasien/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }
        
        $allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
        $file_type = $_FILES['foto_pasien']['type'];
        
        if (!in_array($file_type, $allowed_types)) {
            echo json_encode(['success' => false, 'message' => 'Format file tidak didukung. Gunakan JPG, PNG, atau GIF.']);
            exit;
        }
        
        if ($_FILES['foto_pasien']['size'] > 2 * 1024 * 1024) {
            echo json_encode(['success' => false, 'message' => 'Ukuran file terlalu besar. Maksimal 2MB.']);
            exit;
        }
        
        $file_ext = pathinfo($_FILES['foto_pasien']['name'], PATHINFO_EXTENSION);
        $new_filename = 'employee_' . $no_rkm_medis . '_' . time() . '.' . strtolower($file_ext);
        $upload_path = $upload_dir . $new_filename;
        
        if (move_uploaded_file($_FILES['foto_pasien']['tmp_name'], $upload_path)) {
            $update_fields[] = "foto_pasien = ?";
            $update_values[] = $new_filename;
            $types .= 's';
        } else {
            echo json_encode(['success' => false, 'message' => 'Gagal mengupload foto']);
            exit;
        }
    }
    
    if (empty($update_fields)) {
        echo json_encode(['success' => false, 'message' => 'Tidak ada data yang diubah']);
        exit;
    }
    
    // Add primary key to values
    $update_values[] = $no_rkm_medis;
    $update_values[] = $company_id;
    $types .= 'ss';
    
    // Build and execute update query
    $update_query = "UPDATE pasien SET " . implode(', ', $update_fields) . " 
                    WHERE no_rkm_medis = ? AND perusahaan_pasien = ?";
    
    $stmt = $koneksi->prepare($update_query);
    if ($stmt) {
        $stmt->bind_param($types, ...$update_values);
        
        if ($stmt->execute()) {
            $affected_rows = $stmt->affected_rows;
            $stmt->close();
            
            if ($affected_rows > 0) {
                echo json_encode(['success' => true, 'message' => 'Data karyawan berhasil diperbarui']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Tidak ada perubahan data']);
            }
        } else {
            $error = $stmt->error;
            $stmt->close();
            echo json_encode(['success' => false, 'message' => 'Gagal memperbarui data: ' . $error]);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Gagal mempersiapkan query: ' . $koneksi->error]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Metode request tidak valid. Harus menggunakan POST.']);
}
?>
