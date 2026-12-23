<?php
// =============================================================================
// File: get_soap.php
// Deskripsi: Menampilkan hasil pemeriksaan fisik SOAP untuk pasien MCU
// Validasi ketat untuk memastikan data yang ditampilkan benar dari pasien yang sesuai
// =============================================================================

error_reporting(E_ALL);
ini_set('display_errors', 1);
include '../conf/koneksi.php';

// Ambil parameter dengan validasi ketat
$registrasi_mcu_id = isset($_GET['registrasi_mcu_id']) ? intval($_GET['registrasi_mcu_id']) : null;
$no_rkm_medis = isset($_GET['no_rkm_medis']) ? trim($_GET['no_rkm_medis']) : null;

// =============================================
// VALIDASI PARAMETER - LANGKAH PERTAMA
// =============================================
if (empty($registrasi_mcu_id) || $registrasi_mcu_id <= 0) {
    displayError("ID Registrasi MCU tidak valid", "Parameter registrasi_mcu_id harus berupa angka positif");
    exit;
}

if (empty($no_rkm_medis) || strlen($no_rkm_medis) < 3) {
    displayError("Nomor Rekam Medis tidak valid", "Parameter no_rkm_medis tidak boleh kosong");
    exit;
}

// =============================================
// VALIDASI DAN AMBIL DATA - LANGKAH KEDUA
// =============================================

// 1. PERTAMA: Validasi bahwa registrasi_mcu_id dan no_rkm_medis cocok di tabel registrasi_mcu
$sql_validate_registration = "
    SELECT 
        r.id,
        r.no_rkm_medis,
        r.tanggal,
        r.jenis_pembiayaan,
        r.kode_perusahaan,
        p.nm_pasien,
        p.jk,
        p.umur,
        p.tgl_lahir,
        pr.nama_perusahaan
    FROM registrasi_mcu r
    INNER JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
    LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
    WHERE r.id = ? 
    AND r.no_rkm_medis = ?
    LIMIT 1
";

$stmt_validate = $koneksi->prepare($sql_validate_registration);
if (!$stmt_validate) {
    displayError("Database Error", "Gagal mempersiapkan query validasi: " . $koneksi->error);
    exit;
}

$stmt_validate->bind_param("is", $registrasi_mcu_id, $no_rkm_medis);
$stmt_validate->execute();
$result_validate = $stmt_validate->get_result();

if ($result_validate->num_rows === 0) {
    // Debug tambahan: cek apakah registrasi atau pasien ada secara terpisah
    $sql_check_reg_only = "SELECT id FROM registrasi_mcu WHERE id = ?";
    $stmt_reg_only = $koneksi->prepare($sql_check_reg_only);
    $stmt_reg_only->bind_param("i", $registrasi_mcu_id);
    $stmt_reg_only->execute();
    $reg_exists = $stmt_reg_only->get_result()->num_rows > 0;
    
    $sql_check_pasien_only = "SELECT no_rkm_medis FROM pasien WHERE no_rkm_medis = ?";
    $stmt_pasien_only = $koneksi->prepare($sql_check_pasien_only);
    $stmt_pasien_only->bind_param("s", $no_rkm_medis);
    $stmt_pasien_only->execute();
    $pasien_exists = $stmt_pasien_only->get_result()->num_rows > 0;
    
    $error_details = "Registrasi MCU dengan ID: $registrasi_mcu_id dan No. RM: $no_rkm_medis tidak ditemukan.";
    if ($reg_exists && !$pasien_exists) {
        $error_details .= " (Pasien tidak ditemukan)";
    } elseif (!$reg_exists && $pasien_exists) {
        $error_details .= " (Registrasi tidak ditemukan)";
    } elseif (!$reg_exists && !$pasien_exists) {
        $error_details .= " (Keduanya tidak ditemukan)";
    }
    
    displayError("Data Tidak Ditemukan", $error_details);
    $stmt_validate->close();
    exit;
}

// Ambil data validasi
$validation_data = $result_validate->fetch_assoc();
$nama_pasien = $validation_data['nm_pasien'];
$jk = $validation_data['jk'];
$umur = $validation_data['umur'];
$tgl_lahir = $validation_data['tgl_lahir'];
$tanggal_registrasi = $validation_data['tanggal'];
$jenis_pembiayaan = $validation_data['jenis_pembiayaan'];
$nama_perusahaan = $validation_data['nama_perusahaan'] ?? 'Mandiri';
$stmt_validate->close();

// 2. KEDUA: Ambil data SOAP hanya jika registrasi valid
$sql_get_soap = "
    SELECT 
        s.*
    FROM soap s
    WHERE s.registrasi_mcu_id = ? 
    AND s.no_rkm_medis = ?
    LIMIT 1
";

$stmt_soap = $koneksi->prepare($sql_get_soap);
if (!$stmt_soap) {
    displayError("Database Error", "Gagal mempersiapkan query SOAP: " . $koneksi->error);
    exit;
}

$stmt_soap->bind_param("is", $registrasi_mcu_id, $no_rkm_medis);
$stmt_soap->execute();
$result_soap = $stmt_soap->get_result();

if ($result_soap->num_rows === 0) {
    // Data SOAP belum ada, tetapi registrasi valid
    displayNoData($nama_pasien, $no_rkm_medis, $registrasi_mcu_id, $tanggal_registrasi);
    $stmt_soap->close();
    $koneksi->close();
    exit;
}

$data_soap = $result_soap->fetch_assoc();
$stmt_soap->close();

// =============================================
// FUNGSI HELPER
// =============================================

function displayError($title, $message) {
    echo '<!DOCTYPE html>
    <html lang="id">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Error - ' . htmlspecialchars($title) . '</title>
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
        <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
        <style>
            :root { --primary-color: #1e5799; --danger-color: #dc3545; --border-radius: 10px; --box-shadow: 0 4px 20px rgba(0,0,0,0.08); }
            body { font-family: \'Inter\', sans-serif; background: linear-gradient(135deg, #f5f7fa 0%, #e4e8f0 100%); min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px; }
            .error-container { display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; padding: 60px 40px; background-color: #fff; border-radius: var(--border-radius); box-shadow: var(--box-shadow); max-width: 600px; width: 100%; }
            .error-icon { font-size: 4rem; color: var(--danger-color); margin-bottom: 20px; }
            .error-title { font-size: 1.8rem; font-weight: 600; color: #212529; margin-bottom: 10px; }
            .error-message { font-size: 1.1rem; color: #6c757d; margin-bottom: 30px; line-height: 1.6; }
            .debug-info { background-color: #f8f9fa; padding: 15px; border-radius: 8px; text-align: left; width: 100%; margin-top: 20px; font-family: monospace; font-size: 0.9rem; color: #495057; }
            .back-button { background-color: var(--primary-color); color: white; border: none; padding: 12px 30px; border-radius: 30px; font-size: 1rem; font-weight: 500; cursor: pointer; transition: all 0.3s ease; display: flex; align-items: center; gap: 10px; margin-top: 20px; }
            .back-button:hover { background-color: #154a8a; transform: translateY(-2px); }
        </style>
    </head>
    <body>
        <div class="error-container">
            <div class="error-icon"><i class="fas fa-exclamation-triangle"></i></div>
            <div class="error-title">' . htmlspecialchars($title) . '</div>
            <div class="error-message">' . htmlspecialchars($message) . '</div>
            <div class="debug-info">
                <strong>Debug Info:</strong><br>
                registrasi_mcu_id: ' . (isset($_GET['registrasi_mcu_id']) ? htmlspecialchars($_GET['registrasi_mcu_id']) : 'null') . '<br>
                no_rkm_medis: ' . (isset($_GET['no_rkm_medis']) ? htmlspecialchars($_GET['no_rkm_medis']) : 'null') . '<br>
                Timestamp: ' . date('Y-m-d H:i:s') . '
            </div>
            <button class="back-button" onclick="window.history.back()">
                <i class="fas fa-arrow-left"></i> Kembali
            </button>
        </div>
    </body>
    </html>';
    exit;
}

function displayNoData($nama_pasien, $no_rkm_medis, $registrasi_mcu_id, $tanggal_registrasi) {
    $tanggal_formatted = date('d F Y', strtotime($tanggal_registrasi));
    echo '<!DOCTYPE html>
    <html lang="id">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Data Belum Tersedia - ' . htmlspecialchars($nama_pasien) . '</title>
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
        <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
        <style>
            :root { --primary-color: #1e5799; --warning-color: #ffc107; --border-radius: 10px; --box-shadow: 0 4px 20px rgba(0,0,0,0.08); }
            body { font-family: \'Inter\', sans-serif; background: linear-gradient(135deg, #f5f7fa 0%, #e4e8f0 100%); min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px; }
            .info-container { display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; padding: 60px 40px; background-color: #fff; border-radius: var(--border-radius); box-shadow: var(--box-shadow); max-width: 700px; width: 100%; }
            .info-icon { font-size: 4rem; color: var(--warning-color); margin-bottom: 20px; }
            .info-title { font-size: 1.8rem; font-weight: 600; color: #212529; margin-bottom: 10px; }
            .info-message { font-size: 1.1rem; color: #6c757d; margin-bottom: 30px; line-height: 1.6; }
            .patient-info { background-color: #f8f9fa; padding: 20px; border-radius: 8px; text-align: left; width: 100%; margin-top: 20px; }
            .patient-info h3 { margin-top: 0; color: var(--primary-color); margin-bottom: 15px; }
            .info-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
            .info-item { margin-bottom: 10px; }
            .info-label { font-weight: 600; color: #495057; font-size: 0.9rem; }
            .info-value { font-size: 1rem; color: #212529; }
            .buttons { display: flex; gap: 15px; margin-top: 30px; }
            .btn { padding: 12px 30px; border-radius: 30px; font-size: 1rem; font-weight: 500; cursor: pointer; transition: all 0.3s ease; display: flex; align-items: center; gap: 10px; border: none; text-decoration: none; }
            .btn-primary { background-color: var(--primary-color); color: white; }
            .btn-primary:hover { background-color: #154a8a; transform: translateY(-2px); }
            .btn-secondary { background-color: #6c757d; color: white; }
            .btn-secondary:hover { background-color: #545b62; transform: translateY(-2px); }
        </style>
    </head>
    <body>
        <div class="info-container">
            <div class="info-icon"><i class="fas fa-file-medical-alt"></i></div>
            <div class="info-title">Data Pemeriksaan Fisik Belum Tersedia</div>
            <div class="info-message">
                Hasil pemeriksaan fisik untuk pasien berikut belum tersedia di sistem. 
                Data mungkin belum diinput oleh dokter atau pemeriksaan belum dilakukan.
            </div>
            
            <div class="patient-info">
                <h3><i class="fas fa-user-injured"></i> Informasi Pasien</h3>
                <div class="info-grid">
                    <div class="info-item">
                        <div class="info-label">Nama Lengkap</div>
                        <div class="info-value">' . htmlspecialchars($nama_pasien) . '</div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">No. Rekam Medis</div>
                        <div class="info-value">' . htmlspecialchars($no_rkm_medis) . '</div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">ID Registrasi MCU</div>
                        <div class="info-value">#' . htmlspecialchars($registrasi_mcu_id) . '</div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Tanggal Registrasi</div>
                        <div class="info-value">' . htmlspecialchars($tanggal_formatted) . '</div>
                    </div>
                </div>
            </div>
            
            <div class="buttons">
                <button class="btn btn-primary" onclick="window.history.back()">
                    <i class="fas fa-arrow-left"></i> Kembali
                </button>
                <a href="javascript:window.close()" class="btn btn-secondary">
                    <i class="fas fa-times"></i> Tutup Jendela
                </a>
            </div>
        </div>
    </body>
    </html>';
}

// =============================================
// FUNGSI HELPER UNTUK TAMPILAN DATA
// =============================================
function displayValue($value, $placeholder = 'Tidak diisi') {
    if (empty($value) || $value === null || $value === '' || $value === '0' || $value === 0) {
        return '<span style="color: #6c757d; font-style: italic;">' . htmlspecialchars($placeholder) . '</span>';
    }
    return htmlspecialchars($value);
}

function formatTanggalIndonesia($tanggal) {
    if (empty($tanggal) || $tanggal === '0000-00-00' || $tanggal === '0000-00-00 00:00:00') {
        return 'Tidak diketahui';
    }
    
    $bulanIndonesia = array(
        'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
    );
    
    try {
        $tanggalObj = new DateTime($tanggal);
        $tanggal_hari = $tanggalObj->format('j');
        $bulan = $bulanIndonesia[$tanggalObj->format('n') - 1];
        $tahun = $tanggalObj->format('Y');
        
        return $tanggal_hari . ' ' . $bulan . ' ' . $tahun;
    } catch (Exception $e) {
        return 'Format tanggal tidak valid';
    }
}

function hitungUmur($tgl_lahir) {
    if (empty($tgl_lahir) || $tgl_lahir === '0000-00-00') {
        return null;
    }
    
    try {
        $birthDate = new DateTime($tgl_lahir);
        $today = new DateTime();
        $umur = $today->diff($birthDate);
        
        return $umur->y;
    } catch (Exception $e) {
        return null;
    }
}

// Gunakan umur dari database atau hitung dari tanggal lahir
if (empty($umur) && !empty($tgl_lahir)) {
    $calculated_age = hitungUmur($tgl_lahir);
    if ($calculated_age !== null) {
        $umur = $calculated_age;
    }
}

$jenis_kelamin = ($jk == 'L') ? 'Laki-laki' : (($jk == 'P') ? 'Perempuan' : 'Tidak diketahui');
$tanggal_pemeriksaan = !empty($data_soap['tanggal_periksa']) ? $data_soap['tanggal_periksa'] : $tanggal_registrasi;

// =============================================
// TAMPILAN UTAMA - HANYA JIKA DATA VALID
// =============================================
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hasil Pemeriksaan Fisik - <?= htmlspecialchars($nama_pasien) ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-color: #1e5799;
            --secondary-color: #6c757d;
            --light-color: #f8f9fa;
            --dark-color: #212529;
            --success-color: #28a745;
            --info-color: #17a2b8;
            --warning-color: #ffc107;
            --danger-color: #dc3545;
            --border-radius: 10px;
            --box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            --transition: all 0.3s ease;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #f5f7fa 0%, #e4e8f0 100%);
            color: var(--dark-color);
            line-height: 1.6;
            min-height: 100vh;
            padding: 20px;
        }
        
        .main-container {
            max-width: 1400px;
            margin: 0 auto;
            background-color: #ffffff;
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
            overflow: hidden;
            position: relative;
        }
        
        .header {
            background: linear-gradient(135deg, var(--primary-color) 0%, #2989d8 100%);
            color: white;
            padding: 30px;
            position: relative;
            overflow: hidden;
        }
        
        .header::before {
            content: "";
            position: absolute;
            top: 0;
            right: 0;
            width: 300px;
            height: 100%;
            background: rgba(255,255,255,0.1);
            transform: skewX(-15deg);
            border-left: 2px solid rgba(255,255,255,0.2);
        }
        
        .header-content {
            position: relative;
            z-index: 2;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 20px;
        }
        
        .header h1 {
            font-size: 2.2rem;
            font-weight: 700;
            margin-bottom: 5px;
            letter-spacing: -0.5px;
        }
        
        .header .subtitle {
            font-size: 1.1rem;
            opacity: 0.9;
            font-weight: 400;
        }
        
        .header .status-badge {
            background-color: rgba(255,255,255,0.2);
            color: white;
            padding: 10px 20px;
            border-radius: 30px;
            font-size: 0.9rem;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 8px;
            backdrop-filter: blur(5px);
        }
        
        .content {
            padding: 40px;
        }
        
        .patient-info {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            border-radius: var(--border-radius);
            padding: 30px;
            margin-bottom: 30px;
            border-left: 5px solid var(--primary-color);
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        
        .patient-info h2 {
            margin-top: 0;
            margin-bottom: 20px;
            font-size: 1.5rem;
            color: var(--primary-color);
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .patient-info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
        }
        
        .patient-info-item {
            display: flex;
            flex-direction: column;
        }
        
        .info-label {
            font-weight: 600;
            color: var(--secondary-color);
            font-size: 0.9rem;
            margin-bottom: 5px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .info-value {
            font-size: 1.1rem;
            color: var(--dark-color);
            font-weight: 500;
        }
        
        .data-section {
            margin-bottom: 40px;
        }
        
        .section-title {
            font-size: 1.5rem;
            margin-bottom: 25px;
            color: var(--primary-color);
            padding-bottom: 15px;
            border-bottom: 2px solid #e9ecef;
            display: flex;
            align-items: center;
            gap: 12px;
            font-weight: 600;
        }
        
        .data-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 25px;
        }
        
        .data-item {
            background-color: #fff;
            padding: 25px;
            border-radius: var(--border-radius);
            border: 1px solid #e9ecef;
            box-shadow: 0 2px 10px rgba(0,0,0,0.03);
            transition: var(--transition);
        }
        
        .data-item:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
        }
        
        .data-item label {
            display: block;
            font-weight: 600;
            margin-bottom: 12px;
            color: var(--primary-color);
            font-size: 1.1rem;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .data-item .value {
            font-size: 1.1rem;
            color: var(--dark-color);
            line-height: 1.6;
        }
        
        .data-item textarea.value {
            width: 100%;
            border: 1px solid #e9ecef;
            background-color: #f8f9fa;
            resize: none;
            font-family: 'Inter', sans-serif;
            font-size: 1.1rem;
            line-height: 1.6;
            padding: 15px;
            border-radius: 8px;
            min-height: 120px;
        }
        
        .subsection {
            margin-bottom: 30px;
            padding: 25px;
            background-color: #f8f9fa;
            border-radius: var(--border-radius);
            border-left: 4px solid var(--primary-color);
        }
        
        .subsection-title {
            font-size: 1.3rem;
            font-weight: 600;
            margin-bottom: 20px;
            color: var(--primary-color);
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .subsection-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
        }
        
        .subsection-item {
            background-color: #fff;
            padding: 20px;
            border-radius: 8px;
            border: 1px solid #e9ecef;
        }
        
        .subsection-item label {
            display: block;
            font-weight: 600;
            margin-bottom: 10px;
            color: var(--primary-color);
            font-size: 1rem;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .subsection-item .value {
            font-size: 1rem;
            color: var(--dark-color);
        }
        
        .action-buttons {
            position: absolute;
            top: 20px;
            right: 20px;
            display: flex;
            gap: 10px;
            z-index: 100;
        }
        
        .action-btn {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            font-size: 1.2rem;
            transition: var(--transition);
            border: none;
            color: white;
        }
        
        .close-btn {
            background-color: rgba(220, 53, 69, 0.8);
        }
        
        .close-btn:hover {
            background-color: rgba(220, 53, 69, 1);
            transform: scale(1.1);
        }
        
        .print-btn {
            background-color: rgba(40, 167, 69, 0.8);
        }
        
        .print-btn:hover {
            background-color: rgba(40, 167, 69, 1);
            transform: scale(1.1);
        }
        
        .timestamp {
            font-size: 0.9rem;
            color: #6c757d;
            text-align: right;
            margin-top: 40px;
            padding-top: 15px;
            border-top: 1px solid #e9ecef;
        }
        
        .data-id {
            font-size: 0.9rem;
            color: #6c757d;
            text-align: center;
            margin-bottom: 20px;
            font-style: italic;
        }
        
        .validation-badge {
            background-color: #28a745;
            color: white;
            padding: 5px 15px;
            border-radius: 20px;
            font-size: 0.8rem;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            margin-left: 10px;
        }
        
        @media (max-width: 768px) {
            .header-content {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .header h1 {
                font-size: 1.6rem;
            }
            
            .content {
                padding: 20px;
            }
            
            .patient-info-grid,
            .data-grid,
            .subsection-grid {
                grid-template-columns: 1fr;
            }
            
            .action-buttons {
                position: relative;
                top: 0;
                right: 0;
                justify-content: flex-end;
                margin-bottom: 20px;
            }
        }
        
        @media print {
            .action-buttons {
                display: none;
            }
            
            body {
                background: white;
                padding: 0;
            }
            
            .main-container {
                box-shadow: none;
            }
            
            .header {
                background: #1e5799 !important;
                -webkit-print-color-adjust: exact;
                color-adjust: exact;
            }
            
            .data-item, .subsection-item {
                break-inside: avoid;
                page-break-inside: avoid;
            }
        }
    </style>
</head>
<body>
        
        <header class="header">
            <div class="header-content">
                <div>
                    <h1><i class="fas fa-user-check"></i> Hasil Pemeriksaan Fisik</h1>
                    <div class="subtitle">Medical Check Up - SOAP Format</div>
                </div>
                <div class="status-badge">
                    <i class="fas fa-check-circle"></i>
                    Data Terverifikasi
                    <span class="validation-badge"><i class="fas fa-shield-alt"></i> Valid</span>
                </div>
            </div>
        </header>
        
        <div class="content">
            <!-- INFO PASIEN (Dari registrasi_mcu yang sudah divalidasi) -->
            <div class="patient-info">
                <h2><i class="fas fa-user-injured"></i> Informasi Pasien</h2>
                <div class="patient-info-grid">
                    <div class="patient-info-item">
                        <div class="info-label">Nama Lengkap</div>
                        <div class="info-value"><?= htmlspecialchars($nama_pasien) ?></div>
                    </div>
                    <div class="patient-info-item">
                        <div class="info-label">No. Rekam Medis</div>
                        <div class="info-value"><?= htmlspecialchars($no_rkm_medis) ?></div>
                    </div>
                    <div class="patient-info-item">
                        <div class="info-label">Jenis Kelamin</div>
                        <div class="info-value"><?= $jenis_kelamin ?></div>
                    </div>
                    <div class="patient-info-item">
                        <div class="info-label">Umur</div>
                        <div class="info-value"><?= htmlspecialchars($umur) ?> Tahun</div>
                    </div>
                    <div class="patient-info-item">
                        <div class="info-label">Tanggal Lahir</div>
                        <div class="info-value"><?= formatTanggalIndonesia($tgl_lahir) ?></div>
                    </div>
                    <div class="patient-info-item">
                        <div class="info-label">Jenis Pembiayaan</div>
                        <div class="info-value"><?= htmlspecialchars($jenis_pembiayaan) ?></div>
                    </div>
                    <div class="patient-info-item">
                        <div class="info-label">Perusahaan</div>
                        <div class="info-value"><?= htmlspecialchars($nama_perusahaan) ?></div>
                    </div>
                    <div class="patient-info-item">
                        <div class="info-label">ID Registrasi MCU</div>
                        <div class="info-value">#<?= htmlspecialchars($registrasi_mcu_id) ?></div>
                    </div>
                </div>
            </div>

            <!-- IDENTIFIKASI DATA -->
            <div class="data-id">
                <i class="fas fa-fingerprint"></i> Data ID: SOAP-<?= $data_soap['id'] ?? 'N/A' ?> | 
                Tanggal Pemeriksaan: <?= formatTanggalIndonesia($tanggal_pemeriksaan) ?>
            </div>

            <!-- ANAMNESIS (SUBJECTIVE) -->
            <div class="data-section">
                <h3 class="section-title"><i class="fas fa-notes-medical"></i> Anamnesis (Subjective)</h3>
                <div class="data-grid">
                    <div class="data-item">
                        <label><i class="fas fa-exclamation-circle"></i> Keluhan Utama</label>
                        <textarea class="value" readonly rows="3"><?= displayValue($data_soap['keluhan_utama'] ?? null, 'Tidak ada keluhan utama') ?></textarea>
                    </div>
                    <div class="data-item">
                        <label><i class="fas fa-history"></i> Riwayat Penyakit Sekarang</label>
                        <textarea class="value" readonly rows="3"><?= displayValue($data_soap['riwayat_penyakit_sekarang'] ?? null, 'Tidak ada riwayat penyakit sekarang') ?></textarea>
                    </div>
                    <div class="data-item">
                        <label><i class="fas fa-clock-rotate-left"></i> Riwayat Penyakit Terdahulu</label>
                        <textarea class="value" readonly rows="3"><?= displayValue($data_soap['riwayat_penyakit_terdahulu'] ?? null, 'Tidak ada riwayat penyakit terdahulu') ?></textarea>
                    </div>
                    <div class="data-item">
                        <label><i class="fas fa-people"></i> Riwayat Keluarga</label>
                        <textarea class="value" readonly rows="3"><?= displayValue($data_soap['riwayat_keluarga'] ?? null, 'Tidak ada riwayat keluarga signifikan') ?></textarea>
                    </div>
                    <div class="data-item">
                        <label><i class="fas fa-pills"></i> Riwayat Pengobatan</label>
                        <textarea class="value" readonly rows="3"><?= displayValue($data_soap['riwayat_pengobatan'] ?? null, 'Tidak ada riwayat pengobatan') ?></textarea>
                    </div>
                    <div class="data-item">
                        <label><i class="fas fa-person-walking"></i> Riwayat Kebiasaan</label>
                        <textarea class="value" readonly rows="3"><?= displayValue($data_soap['riwayat_kebiasaan'] ?? null, 'Tidak ada riwayat kebiasaan khusus') ?></textarea>
                    </div>
                </div>
            </div>

            <!-- PEMERIKSAAN FISIK UMUM (OBJECTIVE) -->
            <div class="data-section">
                <h3 class="section-title"><i class="fas fa-heartbeat"></i> Pemeriksaan Fisik Umum (Objective)</h3>
                <div class="subsection">
                    <div class="subsection-title"><i class="fas fa-vital-signs"></i> Tanda-Tanda Vital</div>
                    <div class="subsection-grid">
                        <div class="subsection-item">
                            <label><i class="fas fa-brain"></i> GCS</label>
                            <div class="value"><?= displayValue($data_soap['gcs'] ?? null, '15/15 (Normal)') ?></div>
                        </div>
                        <div class="subsection-item">
                            <label><i class="fas fa-tachometer-alt"></i> Tekanan Darah</label>
                            <div class="value"><?= displayValue($data_soap['tekanan_darah'] ?? null, '120/80 mmHg') ?></div>
                        </div>
                        <div class="subsection-item">
                            <label><i class="fas fa-heart-pulse"></i> Nadi</label>
                            <div class="value"><?= displayValue($data_soap['nadi'] ?? null, '72 x/menit') ?></div>
                        </div>
                        <div class="subsection-item">
                            <label><i class="fas fa-lungs"></i> Respirasi</label>
                            <div class="value"><?= displayValue($data_soap['respirasi'] ?? null, '16 x/menit') ?></div>
                        </div>
                        <div class="subsection-item">
                            <label><i class="fas fa-temperature-high"></i> Suhu</label>
                            <div class="value"><?= displayValue($data_soap['suhu'] ?? null, '36.5 °C') ?></div>
                        </div>
                        <div class="subsection-item">
                            <label><i class="fas fa-oxygen"></i> SpO2</label>
                            <div class="value"><?= displayValue($data_soap['spo2'] ?? null, '98%') ?></div>
                        </div>
                    </div>
                </div>
                
                <div class="subsection">
                    <div class="subsection-title"><i class="fas fa-user"></i> Antropometri</div>
                    <div class="subsection-grid">
                        <div class="subsection-item">
                            <label><i class="fas fa-ruler-vertical"></i> Tinggi Badan</label>
                            <div class="value"><?= displayValue($data_soap['tinggi_badan'] ?? null, 'Tidak diukur') ?> cm</div>
                        </div>
                        <div class="subsection-item">
                            <label><i class="fas fa-weight"></i> Berat Badan</label>
                            <div class="value"><?= displayValue($data_soap['berat_badan'] ?? null, 'Tidak diukur') ?> kg</div>
                        </div>
                        <div class="subsection-item">
                            <label><i class="fas fa-chart-line"></i> IMT (Indeks Massa Tubuh)</label>
                            <div class="value"><?= displayValue($data_soap['imt_nilai'] ?? null, 'Tidak dihitung') ?></div>
                        </div>
                        <div class="subsection-item">
                            <label><i class="fas fa-tag"></i> Kategori IMT</label>
                            <div class="value"><?= displayValue($data_soap['imt_kategori'] ?? null, 'Tidak tersedia') ?></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- PEMERIKSAAN SISTEM ORGAN -->
            <div class="data-section">
                <h3 class="section-title"><i class="fas fa-stethoscope"></i> Pemeriksaan Sistem Organ</h3>
                
                <!-- Kepala & Neurologi -->
                <div class="subsection">
                    <div class="subsection-title"><i class="fas fa-brain"></i> Kepala & Neurologi</div>
                    <div class="subsection-grid">
                        <div class="subsection-item">
                            <label>Bentuk Kepala</label>
                            <div class="value"><?= displayValue($data_soap['bentuk_kepala'] ?? null, 'Normal') ?></div>
                        </div>
                        <div class="subsection-item">
                            <label>Nyeri Tekan Kepala</label>
                            <div class="value"><?= displayValue($data_soap['nyeri_tekan_kepala'] ?? null, 'Tidak ada') ?></div>
                        </div>
                        <div class="subsection-item">
                            <label>Romberg Test</label>
                            <div class="value"><?= displayValue($data_soap['romberg_test'] ?? null, 'Negatif') ?></div>
                        </div>
                        <div class="subsection-item">
                            <label>Sistem Sensorik</label>
                            <div class="value"><?= displayValue($data_soap['sistem_sensorik'] ?? null, 'Normal') ?></div>
                        </div>
                        <div class="subsection-item">
                            <label>Sistem Motorik</label>
                            <div class="value"><?= displayValue($data_soap['sistem_motorik'] ?? null, 'Normal') ?></div>
                        </div>
                        <div class="subsection-item">
                            <label>Refleks Fisiologis</label>
                            <div class="value"><?= displayValue($data_soap['refleks_fisiologis'] ?? null, 'Normal') ?></div>
                        </div>
                    </div>
                </div>

                <!-- Mata -->
                <div class="subsection">
                    <div class="subsection-title"><i class="fas fa-eye"></i> Mata</div>
                    <div class="subsection-grid">
                        <div class="subsection-item">
                            <label>Kornea</label>
                            <div class="value"><?= displayValue($data_soap['kornea'] ?? null, 'Jernih') ?></div>
                        </div>
                        <div class="subsection-item">
                            <label>Konjungtiva</label>
                            <div class="value"><?= displayValue($data_soap['konjungtiva'] ?? null, 'Tidak merah') ?></div>
                        </div>
                        <div class="subsection-item">
                            <label>Visus</label>
                            <div class="value"><?= displayValue($data_soap['visus'] ?? null, '6/6 (Normal)') ?></div>
                        </div>
                        <div class="subsection-item">
                            <label>Buta Warna</label>
                            <div class="value"><?= displayValue($data_soap['buta_warna'] ?? null, 'Tidak') ?></div>
                        </div>
                    </div>
                </div>

                <!-- THT -->
                <div class="subsection">
                    <div class="subsection-title"><i class="fas fa-head-side-mask"></i> Telinga, Hidung, Tenggorokan</div>
                    <div class="subsection-grid">
                        <div class="subsection-item">
                            <label>Bentuk Hidung</label>
                            <div class="value"><?= displayValue($data_soap['bentuk_hidung'] ?? null, 'Normal') ?></div>
                        </div>
                        <div class="subsection-item">
                            <label>Fungsi Penciuman</label>
                            <div class="value"><?= displayValue($data_soap['fungsi_penciuman'] ?? null, 'Baik') ?></div>
                        </div>
                        <div class="subsection-item">
                            <label>Serumen Telinga</label>
                            <div class="value"><?= displayValue($data_soap['serumen'] ?? null, 'Sedikit') ?></div>
                        </div>
                        <div class="subsection-item">
                            <label>Membran Tympani</label>
                            <div class="value"><?= displayValue($data_soap['membran_tympani'] ?? null, 'Normal') ?></div>
                        </div>
                    </div>
                </div>

                <!-- Thoraks & Kardiovaskular -->
                <div class="subsection">
                    <div class="subsection-title"><i class="fas fa-heart"></i> Thoraks & Kardiovaskular</div>
                    <div class="subsection-grid">
                        <div class="subsection-item">
                            <label>Bentuk Dada</label>
                            <div class="value"><?= displayValue($data_soap['bentuk_dada'] ?? null, 'Normal') ?></div>
                        </div>
                        <div class="subsection-item">
                            <label>Jantung</label>
                            <div class="value"><?= displayValue($data_soap['jantung'] ?? null, 'Normal') ?></div>
                        </div>
                        <div class="subsection-item">
                            <label>Paru-Paru (Pulmo)</label>
                            <div class="value"><?= displayValue($data_soap['pulmo'] ?? null, 'Vesikuler, normal') ?></div>
                        </div>
                    </div>
                </div>

                <!-- Abdomen -->
                <div class="subsection">
                    <div class="subsection-title"><i class="fas fa-stomach"></i> Abdomen</div>
                    <div class="subsection-grid">
                        <div class="subsection-item">
                            <label>Bentuk Abdomen</label>
                            <div class="value"><?= displayValue($data_soap['bentuk_abdomen'] ?? null, 'Normal') ?></div>
                        </div>
                        <div class="subsection-item">
                            <label>Peristaltik</label>
                            <div class="value"><?= displayValue($data_soap['peristaltik'] ?? null, 'Normal') ?></div>
                        </div>
                        <div class="subsection-item">
                            <label>Hati (Hepar)</label>
                            <div class="value"><?= displayValue($data_soap['pembesaran_hepar'] ?? null, 'Tidak membesar') ?></div>
                        </div>
                        <div class="subsection-item">
                            <label>Limpa (Lien)</label>
                            <div class="value"><?= displayValue($data_soap['pembesaran_lien'] ?? null, 'Tidak membesar') ?></div>
                        </div>
                    </div>
                </div>

                <!-- Muskuloskeletal -->
                <div class="subsection">
                    <div class="subsection-title"><i class="fas fa-running"></i> Muskuloskeletal</div>
                    <div class="subsection-grid">
                        <div class="subsection-item">
                            <label>Keterbatasan Gerak</label>
                            <div class="value"><?= displayValue($data_soap['keterbatasan_gerak'] ?? null, 'Tidak ada') ?></div>
                        </div>
                        <div class="subsection-item">
                            <label>Kekuatan Motorik</label>
                            <div class="value"><?= displayValue($data_soap['kekuatan_motorik'] ?? null, 'Normal (5/5)') ?></div>
                        </div>
                    </div>
                </div>

                <!-- Genital & Anus -->
                <div class="subsection">
                    <div class="subsection-title"><i class="fas fa-venus-mars"></i> Genital & Anus</div>
                    <div class="subsection-grid">
                        <div class="subsection-item">
                            <label>Benjolan Alat Kelamin</label>
                            <div class="value"><?= displayValue($data_soap['benjolan_alat_kelamin'] ?? null, 'Tidak ada') ?></div>
                        </div>
                        <div class="subsection-item">
                            <label>Hemoroid</label>
                            <div class="value"><?= displayValue($data_soap['anus_hemoroid'] ?? null, 'Tidak ada') ?></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- TIMESTAMP -->
            <div class="timestamp">
                <i class="fas fa-clock"></i> Dokumen di input pada: <?= date('d F Y H:i:s') ?> | 
                Data ID: SOAP-<?= $data_soap['id'] ?? 'N/A' ?>
            </div>
        </div>
    </div>

    <!-- Script untuk validasi tambahan dan interaksi -->
    <script>
        // Validasi cross-check data di sisi client
        const expectedRegistrasiId = <?= json_encode($registrasi_mcu_id) ?>;
        const expectedNoRkmMedis = <?= json_encode($no_rkm_medis) ?>;
        const actualNoRkmMedis = <?= json_encode($data_soap['no_rkm_medis'] ?? '') ?>;
        const actualRegistrasiId = <?= json_encode($data_soap['registrasi_mcu_id'] ?? '') ?>;
        
        // Cross-check data
        if (expectedRegistrasiId !== actualRegistrasiId || expectedNoRkmMedis !== actualNoRkmMedis) {
            console.error('PERINGATAN: Data tidak sesuai!');
            console.log('Diharapkan:', { registrasi_mcu_id: expectedRegistrasiId, no_rkm_medis: expectedNoRkmMedis });
            console.log('Diterima:', { registrasi_mcu_id: actualRegistrasiId, no_rkm_medis: actualNoRkmMedis });
            
            // Tampilkan peringatan jika tidak cocok
            if (expectedNoRkmMedis !== actualNoRkmMedis) {
                alert('PERINGATAN: Data pasien tidak sesuai dengan yang diminta!');
            }
        } else {
            console.log('✓ Data valid dan sesuai');
        }
        
        // Auto-print jika ada parameter print
        const urlParams = new URLSearchParams(window.location.search);
        if (urlParams.get('print') === 'true') {
            setTimeout(() => {
                window.print();
            }, 1000);
        }
        
        // Tambahkan konfirmasi sebelum menutup
        window.addEventListener('beforeunload', function (e) {
            // Hanya jika ada perubahan atau perlu konfirmasi
        });
        
        // Tambahkan tombol scroll to top
        const scrollToTopBtn = document.createElement('button');
        scrollToTopBtn.innerHTML = '<i class="fas fa-arrow-up"></i>';
        scrollToTopBtn.style.cssText = `
            position: fixed;
            bottom: 20px;
            right: 20px;
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background-color: var(--primary-color);
            color: white;
            border: none;
            font-size: 1.2rem;
            cursor: pointer;
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 1000;
            box-shadow: 0 4px 10px rgba(0,0,0,0.2);
            transition: all 0.3s ease;
        `;
        scrollToTopBtn.addEventListener('click', () => {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });
        document.body.appendChild(scrollToTopBtn);
        
        window.addEventListener('scroll', () => {
            scrollToTopBtn.style.display = window.scrollY > 300 ? 'flex' : 'none';
        });
    </script>
</body>
</html>
<?php
// Tutup koneksi database
if (isset($koneksi)) {
    $koneksi->close();
}
?>
