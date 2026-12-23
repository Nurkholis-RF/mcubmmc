<?php
// =============================================================================
// BAGIAN 1: LOGIKA PHP (PROSESING DATA)
// =============================================================================
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

// Validasi session
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'dokter') {
    header("Location: ../login.php");
    exit;
}

// Include koneksi
include '../conf/koneksi.php';

// --- Inisialisasi Variabel ---
$notif = '';
$username = $_SESSION['user'];
$dokter_nik = $_SESSION['nik'] ?? '';

// Verifikasi NIK dokter dari session
$valid_dokter_nik = null;
if (!empty($dokter_nik)) {
    try {
        $stmt = $koneksi->prepare("SELECT nik FROM dokter WHERE nik = ?");
        $stmt->bind_param("s", $dokter_nik);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result && $result->num_rows > 0) {
            $valid_dokter_nik = $dokter_nik;
        }
        $stmt->close();
    } catch (Exception $e) {
        error_log("Error mengambil data dokter: " . $e->getMessage());
    }
}

// Jika NIK tidak valid, gunakan username untuk mencari data dokter
if (empty($valid_dokter_nik)) {
    try {
        $stmt = $koneksi->prepare("SELECT d.nik FROM dokter d JOIN users u ON d.nik = u.nik WHERE u.username = ?");
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result && $result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $valid_dokter_nik = $row['nik'];
            $_SESSION['nik'] = $valid_dokter_nik;
        }
        $stmt->close();
    } catch (Exception $e) {
        error_log("Error mencari dokter berdasarkan username: " . $e->getMessage());
    }
}

// Jika masih tidak valid, redirect ke halaman login dengan pesan error
if (empty($valid_dokter_nik)) {
    $_SESSION['error_message'] = 'Data dokter tidak ditemukan. Silakan login kembali.';
    header("Location: ../login.php");
    exit;
}

// Ambil data dokter lengkap untuk ditampilkan
$dokter_data = null;
try {
    $stmt = $koneksi->prepare("SELECT * FROM dokter WHERE nik = ?");
    $stmt->bind_param("s", $valid_dokter_nik);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result && $result->num_rows > 0) {
        $dokter_data = $result->fetch_assoc();
    }
    $stmt->close();
} catch (Exception $e) {
    error_log("Error mengambil data dokter lengkap: " . $e->getMessage());
}

// --- Handle AJAX Request ---
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action']) && $_POST['action'] === 'set_active_tab') {
    $tab = $_POST['tab'] ?? 'input';
    $_SESSION['active_resume_tab'] = $tab;
    echo json_encode(['status' => 'success', 'tab' => $tab]);
    exit;
}

// --- Handle Form Submissions ---
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (isset($_POST['submit_resume'])) {
        $no_rkm_medis = $_POST['no_rkm_medis'] ?? '';
        $nama_pasien = $_POST['nama_pasien'] ?? '';
        $kesimpulan = $_POST['kesimpulan'] ?? '';
        $anjuran = $_POST['anjuran'] ?? '';
        $kategori = $_POST['kategori'] ?? '';
        $derajad_kesehatan = $_POST['derajad_kesehatan'] ?? '';
        
        // Derajad kesehatan boleh kosong, jadi tidak dimasukkan dalam pengecekan kelengkapan
        $is_complete = (!empty(trim($kesimpulan)) && !empty(trim($anjuran)) && !empty(trim($kategori))) ? 1 : 0;
        
        if ($kategori === 'OTHER' && isset($_POST['kategori_other'])) {
            $kategori = trim($_POST['kategori_other']);
        }
        
        try {
            $stmt_reg = $koneksi->prepare("SELECT id FROM registrasi_mcu WHERE no_rkm_medis = ? ORDER BY tanggal DESC LIMIT 1");
            $stmt_reg->bind_param("s", $no_rkm_medis);
            $stmt_reg->execute();
            $res_reg = $stmt_reg->get_result();
            $registrasi_mcu_id = 0;
            if ($res_reg && $res_reg->num_rows > 0) {
                $row_reg = $res_reg->fetch_assoc();
                $registrasi_mcu_id = $row_reg['id'];
            }
            $stmt_reg->close();
            
            $stmt_check = $koneksi->prepare("SELECT id FROM resume_medis WHERE no_rkm_medis = ? AND registrasi_mcu_id = ?");
            $stmt_check->bind_param("si", $no_rkm_medis, $registrasi_mcu_id);
            $stmt_check->execute();
            $res_check = $stmt_check->get_result();
            $existing_resume_id = 0;
            if ($res_check && $res_check->num_rows > 0) {
                $row_check = $res_check->fetch_assoc();
                $existing_resume_id = $row_check['id'];
            }
            $stmt_check->close();
            
            if ($existing_resume_id > 0) {
                $sql = "UPDATE resume_medis SET kesimpulan = ?, anjuran = ?, kategori = ?, derajad_kesehatan = ?, dokter_nik = ?, is_complete = ? WHERE id = ?";
                $stmt = $koneksi->prepare($sql);
                if ($stmt === false) throw new Exception("Prepare failed: " . $koneksi->error);
                $stmt->bind_param('sssssii', $kesimpulan, $anjuran, $kategori, $derajad_kesehatan, $valid_dokter_nik, $is_complete, $existing_resume_id);
                if ($stmt->execute()) {
                    if ($is_complete) {
                        $_SESSION['success_message'] = 'Resume medis lengkap berhasil diperbarui';
                    } else {
                        $_SESSION['warning_message'] = 'Resume medis berhasil diperbarui sebagai draf. Silakan lengkapi data kesimpulan, anjuran, dan kategori.';
                    }
                    $_SESSION['active_resume_tab'] = 'input';
                    if (isset($_SESSION['edit_resume_id'])) unset($_SESSION['edit_resume_id']);
                } else {
                    throw new Exception("Error updating resume: " . $stmt->error);
                }
            } else {
                $sql = "INSERT INTO resume_medis (no_rkm_medis, registrasi_mcu_id, kesimpulan, anjuran, kategori, derajad_kesehatan, dokter_nik, is_complete, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())";
                $stmt = $koneksi->prepare($sql);
                if ($stmt === false) throw new Exception("Prepare failed: " . $koneksi->error);
                $stmt->bind_param('sisssssi', $no_rkm_medis, $registrasi_mcu_id, $kesimpulan, $anjuran, $kategori, $derajad_kesehatan, $valid_dokter_nik, $is_complete);
                if ($stmt->execute()) {
                    if ($is_complete) {
                        $_SESSION['success_message'] = 'Resume medis lengkap berhasil disimpan';
                    } else {
                        $_SESSION['warning_message'] = 'Resume medis berhasil disimpan';
                    }
                    $_SESSION['active_resume_tab'] = 'input';
                    if (isset($_SESSION['edit_resume_id'])) unset($_SESSION['edit_resume_id']);
                } else {
                    throw new Exception("Error saving resume: " . $stmt->error);
                }
            }
        } catch (Exception $e) {
            $_SESSION['error_message'] = $e->getMessage();
        }
        
        // Simpan filter parameters untuk redirect
        $filter_params = '';
        if(isset($_GET['tanggal_dari']) && isset($_GET['tanggal_sampai'])) {
            $filter_params = '?tanggal_dari=' . urlencode($_GET['tanggal_dari']) . '&tanggal_sampai=' . urlencode($_GET['tanggal_sampai']);
        }
        header("Location: resume_medis.php" . $filter_params); exit;
    } 
    elseif (isset($_POST['update_resume'])) {
        $id = $_POST['id'] ?? ''; 
        $kesimpulan = $_POST['kesimpulan'] ?? ''; 
        $anjuran = $_POST['anjuran'] ?? '';
        $kategori = $_POST['kategori'] ?? ''; 
        $derajad_kesehatan = $_POST['derajad_kesehatan'] ?? '';
        
        // Derajad kesehatan boleh kosong, jadi tidak dimasukkan dalam pengecekan kelengkapan
        $is_complete = (!empty(trim($kesimpulan)) && !empty(trim($anjuran)) && !empty(trim($kategori))) ? 1 : 0;
        
        if ($kategori === 'OTHER' && isset($_POST['kategori_other'])) $kategori = trim($_POST['kategori_other']);
        
        try {
            $sql = "UPDATE resume_medis SET kesimpulan = ?, anjuran = ?, kategori = ?, derajad_kesehatan = ?, dokter_nik = ?, is_complete = ? WHERE id = ?";
            $stmt = $koneksi->prepare($sql);
            if ($stmt === false) throw new Exception("Prepare failed: " . $koneksi->error);
            $stmt->bind_param('sssssii', $kesimpulan, $anjuran, $kategori, $derajad_kesehatan, $valid_dokter_nik, $is_complete, $id);
            if ($stmt->execute()) {
                if ($is_complete) {
                    $_SESSION['success_message'] = 'Resume medis lengkap berhasil diupdate';
                } else {
                    $_SESSION['warning_message'] = 'Resume medis berhasil diupdate.';
                }
                $_SESSION['active_resume_tab'] = 'input';
                if (isset($_SESSION['edit_resume_id'])) unset($_SESSION['edit_resume_id']);
            } else {
                throw new Exception("Error updating resume: " . $stmt->error);
            }
        } catch (Exception $e) {
            $_SESSION['error_message'] = $e->getMessage();
        }
        
        // Simpan filter parameters untuk redirect
        $filter_params = '';
        if(isset($_GET['tanggal_dari']) && isset($_GET['tanggal_sampai'])) {
            $filter_params = '?tanggal_dari=' . urlencode($_GET['tanggal_dari']) . '&tanggal_sampai=' . urlencode($_GET['tanggal_sampai']);
        }
        header("Location: resume_medis.php" . $filter_params); exit;
    }
}

// --- Handle GET Requests ---
if (isset($_GET['delete_id'])) {
    $id = $_GET['delete_id'];
    try {
        $sql = "DELETE FROM resume_medis WHERE id = ?";
        $stmt = $koneksi->prepare($sql);
        if ($stmt === false) throw new Exception("Prepare failed: " . $koneksi->error);
        $stmt->bind_param('i', $id);
        if ($stmt->execute()) {
            $_SESSION['success_message'] = 'Resume medis berhasil dihapus';
        } else {
            throw new Exception("Error deleting resume: " . $stmt->error);
        }
    } catch (Exception $e) {
        $_SESSION['error_message'] = $e->getMessage();
    }
    
    // Simpan filter parameters untuk redirect
    $filter_params = '';
    if(isset($_GET['tanggal_dari']) && isset($_GET['tanggal_sampai'])) {
        $filter_params = '?tanggal_dari=' . urlencode($_GET['tanggal_dari']) . '&tanggal_sampai=' . urlencode($_GET['tanggal_sampai']);
    }
    header("Location: resume_medis.php" . $filter_params); exit;
}

// Tambahkan ini untuk handle delete dari tab verifikasi
if (isset($_GET['delete_verifikasi_id'])) {
    $id = $_GET['delete_verifikasi_id'];
    try {
        $sql = "DELETE FROM resume_medis WHERE id = ?";
        $stmt = $koneksi->prepare($sql);
        if ($stmt === false) throw new Exception("Prepare failed: " . $koneksi->error);
        $stmt->bind_param('i', $id);
        if ($stmt->execute()) {
            $_SESSION['success_message'] = 'Resume medis berhasil dihapus. Pasien telah dikembalikan ke tab pasien baru.';
        } else {
            throw new Exception("Error deleting resume: " . $stmt->error);
        }
    } catch (Exception $e) {
        $_SESSION['error_message'] = $e->getMessage();
    }
    
    // Simpan filter parameters untuk redirect
    $filter_params = '';
    if(isset($_GET['tanggal_dari']) && isset($_GET['tanggal_sampai'])) {
        $filter_params = '?tanggal_dari=' . urlencode($_GET['tanggal_dari']) . '&tanggal_sampai=' . urlencode($_GET['tanggal_sampai']);
    }
    header("Location: resume_medis.php" . $filter_params); exit;
}

if (isset($_GET['edit_id'])) {
    $_SESSION['edit_resume_id'] = $_GET['edit_id'];
    $_SESSION['active_resume_tab'] = 'input';
    
    // Simpan filter parameters untuk redirect
    $filter_params = '';
    if(isset($_GET['tanggal_dari']) && isset($_GET['tanggal_sampai'])) {
        $filter_params = '?tanggal_dari=' . urlencode($_GET['tanggal_dari']) . '&tanggal_sampai=' . urlencode($_GET['tanggal_sampai']);
    }
    header("Location: resume_medis.php" . $filter_params); exit;
}

if (isset($_GET['batal_edit'])) {
    unset($_SESSION['edit_resume_id']);
    $_SESSION['active_resume_tab'] = 'hasil';
    
    // Simpan filter parameters untuk redirect
    $filter_params = '';
    if(isset($_GET['tanggal_dari']) && isset($_GET['tanggal_sampai'])) {
        $filter_params = '?tanggal_dari=' . urlencode($_GET['tanggal_dari']) . '&tanggal_sampai=' . urlencode($_GET['tanggal_sampai']);
    }
    header("Location: resume_medis.php" . $filter_params); exit;
}

// --- Siapkan Notifikasi ---
if (isset($_SESSION['success_message'])) {
    $notif = '<div class="alert alert-success alert-dismissible fade show" role="alert">'.$_SESSION['success_message'].'<button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button></div>';
    unset($_SESSION['success_message']);
}
if (isset($_SESSION['warning_message'])) {
    $notif .= '<div class="alert alert-warning alert-dismissible fade show" role="alert">'.$_SESSION['warning_message'].'<button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button></div>';
    unset($_SESSION['warning_message']);
}
if (isset($_SESSION['error_message'])) {
    $notif .= '<div class="alert alert-danger alert-dismissible fade show" role="alert">'.$_SESSION['error_message'].'<button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button></div>';
    unset($_SESSION['error_message']);
}

// --- LOGIKA FILTER BERDASARKAN TANGGAL KUSTOM ---
$display_date_range = '';

// Tanggal dari GET parameters
$tanggal_dari = isset($_GET['tanggal_dari']) ? $_GET['tanggal_dari'] : '';
$tanggal_sampai = isset($_GET['tanggal_sampai']) ? $_GET['tanggal_sampai'] : '';

// Konversi ke format database jika ada
$tanggal_dari_db = !empty($tanggal_dari) ? date('Y-m-d', strtotime($tanggal_dari)) : '';
$tanggal_sampai_db = !empty($tanggal_sampai) ? date('Y-m-d', strtotime($tanggal_sampai)) : '';

// --- PARAMETER PAGINATION UNTUK SETIAP TAB ---
$limit_per_page = 10;

// Tab Form Input: Parameter Pencarian & Pagination
$search_input = isset($_GET['search_input']) ? $_GET['search_input'] : '';
$page_input = isset($_GET['page_input']) ? max(1, intval($_GET['page_input'])) : 1;
$offset_input = ($page_input - 1) * $limit_per_page;

// Tab Menunggu Verifikasi: Parameter Pencarian & Pagination
$search_verifikasi = isset($_GET['search_verifikasi']) ? $_GET['search_verifikasi'] : '';
$page_verifikasi = isset($_GET['page_verifikasi']) ? max(1, intval($_GET['page_verifikasi'])) : 1;
$offset_verifikasi = ($page_verifikasi - 1) * $limit_per_page;

// Tab Hasil Resume: Parameter Pencarian & Pagination
$search_hasil = isset($_GET['search_hasil']) ? $_GET['search_hasil'] : '';
$page_hasil = isset($_GET['page_hasil']) ? max(1, intval($_GET['page_hasil'])) : 1;
$offset_hasil = ($page_hasil - 1) * $limit_per_page;

// --- Fetch Data untuk Ditampilkan ---
// Data untuk tab Form Input (pasien baru) DENGAN PAGINATION
$pasien_list = [];
$total_pasien = 0;
$total_pages_input = 0;

try {
    // Query untuk menghitung total data
    $sql_count = "SELECT COUNT(DISTINCT r.id) as total
            FROM registrasi_mcu r 
            JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis 
            LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan 
            LEFT JOIN resume_medis res ON r.no_rkm_medis = res.no_rkm_medis AND r.id = res.registrasi_mcu_id
            WHERE res.id IS NULL";
    
    // Tambahkan filter tanggal jika ada
    if (!empty($tanggal_dari_db) && !empty($tanggal_sampai_db)) {
        $sql_count .= " AND DATE(r.tanggal) BETWEEN ? AND ?";
    }
    
    // Tambahkan filter pencarian jika ada
    if (!empty($search_input)) {
        $search_term = "%{$search_input}%";
        $sql_count .= " AND (p.nm_pasien LIKE ? OR r.no_rkm_medis LIKE ? OR pr.nama_perusahaan LIKE ?)";
    }
    
    $stmt_count = $koneksi->prepare($sql_count);
    
    if (!empty($tanggal_dari_db) && !empty($tanggal_sampai_db) && !empty($search_input)) {
        $stmt_count->bind_param("ssss", $tanggal_dari_db, $tanggal_sampai_db, $search_term, $search_term, $search_term);
    } elseif (!empty($tanggal_dari_db) && !empty($tanggal_sampai_db)) {
        $stmt_count->bind_param("ss", $tanggal_dari_db, $tanggal_sampai_db);
    } elseif (!empty($search_input)) {
        $stmt_count->bind_param("sss", $search_term, $search_term, $search_term);
    }
    
    if ($stmt_count) {
        $stmt_count->execute();
        $result_count = $stmt_count->get_result();
        if ($result_count) {
            $row_count = $result_count->fetch_assoc();
            $total_pasien = $row_count['total'];
        }
        $stmt_count->close();
    }
    
    // Hitung total halaman
    $total_pages_input = ceil($total_pasien / $limit_per_page);
    
    // Query untuk mengambil data dengan pagination
    $sql = "SELECT DISTINCT r.id as registrasi_id, r.no_rkm_medis, p.nm_pasien, IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan, r.tanggal
            FROM registrasi_mcu r 
            JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis 
            LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan 
            LEFT JOIN resume_medis res ON r.no_rkm_medis = res.no_rkm_medis AND r.id = res.registrasi_mcu_id
            WHERE res.id IS NULL";
    
    // Tambahkan filter tanggal jika ada
    if (!empty($tanggal_dari_db) && !empty($tanggal_sampai_db)) {
        $sql .= " AND DATE(r.tanggal) BETWEEN ? AND ?";
    }
    
    // Tambahkan filter pencarian jika ada
    if (!empty($search_input)) {
        $search_term = "%{$search_input}%";
        $sql .= " AND (p.nm_pasien LIKE ? OR r.no_rkm_medis LIKE ? OR pr.nama_perusahaan LIKE ?)";
    }
    
    $sql .= " ORDER BY r.tanggal DESC LIMIT ? OFFSET ?";
    
    $stmt = $koneksi->prepare($sql);
    
    if (!empty($tanggal_dari_db) && !empty($tanggal_sampai_db) && !empty($search_input)) {
        $stmt->bind_param("ssssii", $tanggal_dari_db, $tanggal_sampai_db, $search_term, $search_term, $search_term, $limit_per_page, $offset_input);
    } elseif (!empty($tanggal_dari_db) && !empty($tanggal_sampai_db)) {
        $stmt->bind_param("ssii", $tanggal_dari_db, $tanggal_sampai_db, $limit_per_page, $offset_input);
    } elseif (!empty($search_input)) {
        $stmt->bind_param("sssii", $search_term, $search_term, $search_term, $limit_per_page, $offset_input);
    } else {
        $stmt->bind_param("ii", $limit_per_page, $offset_input);
    }
    
    if ($stmt) {
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result) $pasien_list = $result->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }
} catch (Exception $e) { 
    $notif .= '<div class="alert alert-danger">Error fetching patient data: ' . $e->getMessage() . '</div>'; 
}

// Data untuk tab Menunggu Verifikasi DENGAN PAGINATION
$menunggu_verifikasi_list = [];
$total_verifikasi = 0;
$total_pages_verifikasi = 0;

try {
    // Query untuk menghitung total data
    $sql_count = "SELECT COUNT(r.id) as total
            FROM resume_medis r 
            JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis 
            JOIN registrasi_mcu rm ON r.registrasi_mcu_id = rm.id 
            LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan 
            WHERE r.is_complete = 0";
    
    // Tambahkan filter tanggal jika ada
    if (!empty($tanggal_dari_db) && !empty($tanggal_sampai_db)) {
        $sql_count .= " AND DATE(r.created_at) BETWEEN ? AND ?";
    }
    
    // Tambahkan filter pencarian jika ada
    if (!empty($search_verifikasi)) {
        $search_term = "%{$search_verifikasi}%";
        $sql_count .= " AND (p.nm_pasien LIKE ? OR r.no_rkm_medis LIKE ? OR pr.nama_perusahaan LIKE ? OR r.kategori LIKE ? OR r.derajad_kesehatan LIKE ?)";
    }
    
    $stmt_count = $koneksi->prepare($sql_count);
    
    if (!empty($tanggal_dari_db) && !empty($tanggal_sampai_db) && !empty($search_verifikasi)) {
        $stmt_count->bind_param("ssssss", $tanggal_dari_db, $tanggal_sampai_db, $search_term, $search_term, $search_term, $search_term, $search_term);
    } elseif (!empty($tanggal_dari_db) && !empty($tanggal_sampai_db)) {
        $stmt_count->bind_param("ss", $tanggal_dari_db, $tanggal_sampai_db);
    } elseif (!empty($search_verifikasi)) {
        $stmt_count->bind_param("sssss", $search_term, $search_term, $search_term, $search_term, $search_term);
    }
    
    if ($stmt_count) {
        $stmt_count->execute();
        $result_count = $stmt_count->get_result();
        if ($result_count) {
            $row_count = $result_count->fetch_assoc();
            $total_verifikasi = $row_count['total'];
        }
        $stmt_count->close();
    }
    
    // Hitung total halaman
    $total_pages_verifikasi = ceil($total_verifikasi / $limit_per_page);
    
    // Query untuk mengambil data dengan pagination
    $sql = "SELECT r.id as resume_id, r.no_rkm_medis, p.nm_pasien, IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan, rm.tanggal, rm.id as registrasi_mcu_id,
                   r.kesimpulan, r.anjuran, r.kategori, r.derajad_kesehatan
            FROM resume_medis r 
            JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis 
            JOIN registrasi_mcu rm ON r.registrasi_mcu_id = rm.id 
            LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan 
            WHERE r.is_complete = 0";
    
    // Tambahkan filter tanggal jika ada
    if (!empty($tanggal_dari_db) && !empty($tanggal_sampai_db)) {
        $sql .= " AND DATE(r.created_at) BETWEEN ? AND ?";
    }
    
    // Tambahkan filter pencarian jika ada
    if (!empty($search_verifikasi)) {
        $search_term = "%{$search_verifikasi}%";
        $sql .= " AND (p.nm_pasien LIKE ? OR r.no_rkm_medis LIKE ? OR pr.nama_perusahaan LIKE ? OR r.kategori LIKE ? OR r.derajad_kesehatan LIKE ?)";
    }
    
    $sql .= " ORDER BY r.created_at DESC LIMIT ? OFFSET ?";
    
    $stmt = $koneksi->prepare($sql);
    
    if (!empty($tanggal_dari_db) && !empty($tanggal_sampai_db) && !empty($search_verifikasi)) {
        $stmt->bind_param("ssssssii", $tanggal_dari_db, $tanggal_sampai_db, $search_term, $search_term, $search_term, $search_term, $search_term, $limit_per_page, $offset_verifikasi);
    } elseif (!empty($tanggal_dari_db) && !empty($tanggal_sampai_db)) {
        $stmt->bind_param("ssii", $tanggal_dari_db, $tanggal_sampai_db, $limit_per_page, $offset_verifikasi);
    } elseif (!empty($search_verifikasi)) {
        $stmt->bind_param("sssssii", $search_term, $search_term, $search_term, $search_term, $search_term, $limit_per_page, $offset_verifikasi);
    } else {
        $stmt->bind_param("ii", $limit_per_page, $offset_verifikasi);
    }
    
    if ($stmt) {
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result) $menunggu_verifikasi_list = $result->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }
} catch (Exception $e) { 
    $notif .= '<div class="alert alert-danger">Error fetching verification data: ' . $e->getMessage() . '</div>'; 
}

// Data untuk tab Hasil Resume DENGAN PAGINATION
$hasil_resume = [];
$total_hasil = 0;
$total_pages_hasil = 0;

try {
    // Query untuk menghitung total data
    $sql_count = "SELECT COUNT(r.id) as total
            FROM resume_medis r 
            JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis 
            JOIN registrasi_mcu rm ON r.registrasi_mcu_id = rm.id 
            LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan 
            LEFT JOIN dokter d ON r.dokter_nik = d.nik 
            WHERE r.is_complete = 1";
    
    // Filter pencarian jika ada
    if (!empty($search_hasil)) {
        $search_term = "%{$search_hasil}%";
        $sql_count .= " AND (p.nm_pasien LIKE ? OR r.no_rkm_medis LIKE ? OR pr.nama_perusahaan LIKE ? OR r.kategori LIKE ? OR r.derajad_kesehatan LIKE ? OR d.nama LIKE ?)";
    }
    
    $stmt_count = $koneksi->prepare($sql_count);
    
    if (!empty($search_hasil)) {
        $stmt_count->bind_param("ssssss", $search_term, $search_term, $search_term, $search_term, $search_term, $search_term);
    }
    
    if ($stmt_count) {
        $stmt_count->execute();
        $result_count = $stmt_count->get_result();
        if ($result_count) {
            $row_count = $result_count->fetch_assoc();
            $total_hasil = $row_count['total'];
        }
        $stmt_count->close();
    }
    
    // Hitung total halaman
    $total_pages_hasil = ceil($total_hasil / $limit_per_page);
    
    // Query untuk mengambil data dengan pagination
    $sql = "SELECT r.*, p.nm_pasien, IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan, d.nama as nama_dokter, d.sip as sip_dokter 
            FROM resume_medis r 
            JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis 
            JOIN registrasi_mcu rm ON r.registrasi_mcu_id = rm.id 
            LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan 
            LEFT JOIN dokter d ON r.dokter_nik = d.nik 
            WHERE r.is_complete = 1";
    
    // Filter pencarian jika ada
    if (!empty($search_hasil)) {
        $search_term = "%{$search_hasil}%";
        $sql .= " AND (p.nm_pasien LIKE ? OR r.no_rkm_medis LIKE ? OR pr.nama_perusahaan LIKE ? OR r.kategori LIKE ? OR r.derajad_kesehatan LIKE ? OR d.nama LIKE ?)";
    }
    
    $sql .= " ORDER BY r.created_at DESC LIMIT ? OFFSET ?";
    
    $stmt = $koneksi->prepare($sql);
    
    if (!empty($search_hasil)) {
        $stmt->bind_param("ssssssii", $search_term, $search_term, $search_term, $search_term, $search_term, $search_term, $limit_per_page, $offset_hasil);
    } else {
        $stmt->bind_param("ii", $limit_per_page, $offset_hasil);
    }
    
    if ($stmt) {
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result) $hasil_resume = $result->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }
} catch (Exception $e) { 
    $notif .= '<div class="alert alert-danger">Error fetching results: ' . $e->getMessage() . '</div>'; 
}

// Data untuk mode Edit
$edit_resume_data = null;
if (isset($_SESSION['edit_resume_id'])) {
    $edit_id = $_SESSION['edit_resume_id'];
    try {
        $sql = "SELECT r.*, p.nm_pasien, IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan, rm.tanggal, rm.id as registrasi_mcu_id
                FROM resume_medis r 
                JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis 
                JOIN registrasi_mcu rm ON r.registrasi_mcu_id = rm.id 
                LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan 
                WHERE r.id = ?";
        $stmt = $koneksi->prepare($sql);
        $stmt->bind_param("i", $edit_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result && $result->num_rows > 0) $edit_resume_data = $result->fetch_assoc();
        $stmt->close();
    } catch (Exception $e) { 
        $notif .= '<div class="alert alert-danger">Error fetching edit data: ' . $e->getMessage() . '</div>'; 
        unset($_SESSION['edit_resume_id']);
    }
}

// Tutup koneksi
$koneksi->close();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Resume Medis - Sistem MCU</title>
    <!-- Bootstrap CSS -->
    <link href="../assets/sb-admin-2/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="../assets/sb-admin-2/vendor/fontawesome-free/css/all.min.css" rel="stylesheet" type="text/css">
    <!-- Custom styles for this template -->
    <link href="../assets/sb-admin-2/css/sb-admin-2.min.css" rel="stylesheet">
    <!-- DataTables CSS -->
    <link href="../assets/sb-admin-2/vendor/datatables/dataTables.bootstrap4.min.css" rel="stylesheet">
    <!-- Bootstrap Datepicker CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-datepicker@1.9.0/dist/css/bootstrap-datepicker.min.css" rel="stylesheet">
    <!-- Custom styles -->
    <style>
        .table-responsive { overflow-x: auto; }
        .company-column { max-width: 150px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .btn-action { margin-right: 5px; }
        .patient-name-link { color: #4e73df; font-weight: bold; text-decoration: none; transition: color 0.2s; }
        .patient-name-link:hover { color: #2e59d9; text-decoration: underline; }
        
        /* Style untuk filter card */
        .filter-card {
            border: 1px solid #e3e6f0;
            border-radius: 0.35rem;
            box-shadow: 0 0.15rem 1.75rem 0 rgba(58, 59, 69, 0.15);
        }
        
        .filter-card .card-header {
            background-color: #f8f9fc;
            border-bottom: 1px solid #e3e6f0;
            border-top-left-radius: 0.35rem;
            border-top-right-radius: 0.35rem;
        }
        
        /* Style untuk form control filter */
        .filter-form-control {
            border-radius: 0.35rem;
            border: 1px solid #d1d3e2;
            padding: 0.5rem 0.75rem;
            font-size: 0.9rem;
            height: calc(1.5em + 0.75rem + 2px);
        }
        
        .filter-form-control:focus {
            border-color: #bac8f3;
            box-shadow: 0 0 0 0.2rem rgba(78, 115, 223, 0.25);
        }
        
        /* Style untuk datepicker input */
        .datepicker-input {
            border-radius: 0 0.35rem 0.35rem 0;
            border-left: none;
        }
        
        .datepicker-icon {
            border-right: none;
            background-color: #f8f9fc;
        }
        
        /* Style untuk tombol filter */
        .filter-btn {
            background-color: #4e73df;
            border-color: #4e73df;
            border-radius: 0.35rem;
            font-weight: 500;
            padding: 0.5rem 1rem;
            height: calc(1.5em + 0.75rem + 2px);
        }
        
        .filter-btn:hover {
            background-color: #2e59d9;
            border-color: #2e59d9;
        }
        
        /* Style untuk search bar di dalam tab */
        .tab-search-box {
            margin-bottom: 1rem;
        }
        
        .tab-search-box .input-group {
            max-width: 400px;
        }
        
        /* Style untuk tabel hasil */
        .data-table th {
            background-color: #4e73df;
            color: white;
            border-color: #4e73df;
            font-weight: 600;
        }
        
        .data-table td {
            vertical-align: middle;
        }
        
        /* Style untuk badge status */
        .status-badge {
            font-size: 0.75rem;
            font-weight: 500;
            padding: 0.375em 0.75em;
        }
        
        /* Style untuk badge derajad kesehatan */
        .derajad-badge-P1 { background-color: #28a745; color: white; }
        .derajad-badge-P2 { background-color: #20c997; color: white; }
        .derajad-badge-P3 { background-color: #17a2b8; color: white; }
        .derajad-badge-P4 { background-color: #ffc107; color: #212529; }
        .derajad-badge-P5 { background-color: #fd7e14; color: white; }
        .derajad-badge-P6 { background-color: #dc3545; color: white; }
        .derajad-badge-P7 { background-color: #6c757d; color: white; }
        
        /* Style untuk pagination */
        .pagination-container {
            display: flex;
            justify-content: center;
            margin-top: 1rem;
        }
        
        .pagination-info {
            text-align: center;
            margin-top: 0.5rem;
            color: #6c757d;
            font-size: 0.9rem;
        }
        
        /* Responsive adjustments */
        @media (max-width: 768px) {
            .filter-row .col-md-3 {
                margin-bottom: 0.5rem;
            }
            
            .filter-btn {
                width: 100%;
                margin-top: 0.5rem;
            }
            
            .tab-search-box .input-group {
                width: 100%;
            }
        }
        
        /* Style untuk kartu statistik */
        .stat-card {
            border-left: 0.25rem solid #4e73df;
        }
        
        .stat-card.bg-warning {
            border-left-color: #f6c23e;
        }
        
        .stat-card.bg-info {
            border-left-color: #36b9cc;
        }
        
        /* Style untuk tab */
        .nav-tabs .nav-link.active {
            border-color: #dddfeb #dddfeb #fff;
            font-weight: 600;
        }
        
        /* Style untuk tombol aksi */
        .btn-action {
            padding: 0.25rem 0.5rem;
            font-size: 0.75rem;
            line-height: 1.5;
            border-radius: 0.2rem;
            transition: none;
        }
        
        .btn-action:hover {
            transform: none;
            box-shadow: none;
        }
        
        /* Style untuk search box live */
        .search-loading {
            background-image: url('data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><circle cx="50" cy="50" r="40" fill="none" stroke="%234e73df" stroke-width="8" stroke-dasharray="200 100"><animateTransform attributeName="transform" type="rotate" from="0 50 50" to="360 50 50" dur="1s" repeatCount="indefinite"/></circle></svg>');
            background-repeat: no-repeat;
            background-position: right 10px center;
            background-size: 20px 20px;
        }

        /* Animasi untuk placeholder saat fokus */
        .form-control:focus::placeholder {
            color: #6c757d;
            transition: color 0.3s ease;
        }

        /* Style untuk clear button */
        .clear-search {
            position: absolute;
            right: 40px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: #6c757d;
            cursor: pointer;
            display: none;
        }

        .input-group .clear-search {
            right: 80px;
        }
        
        /* Style untuk loading indicator */
        .search-loading-indicator {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            display: none;
        }
        
        /* Style untuk modal agar tidak tertutup */
        .modal-static {
            position: fixed;
            top: 50% !important;
            left: 50% !important;
            transform: translate(-50%, -50%) !important;
            margin: 0 !important;
            z-index: 1055 !important;
        }
        
        .modal-backdrop-static {
            z-index: 1050 !important;
            background-color: rgba(0,0,0,0.5) !important;
        }
    </style>
</head>
<body id="page-top">
    <div id="wrapper">
        <!-- Sidebar -->
        <?php require_once 'sidebar_dokter.php'; ?>
        
        <!-- Content Wrapper -->
        <div id="content-wrapper" class="d-flex flex-column">
            <!-- Main Content -->
            <div id="content">
                <!-- Topbar -->
                <?php require_once 'navbar_dokter.php'; ?>
                
                <!-- Begin Page Content -->
                <div class="container-fluid">
                    <!-- Page Heading -->
                    <div class="d-sm-flex align-items-center justify-content-between mb-4">
                        <h1 class="h3 mb-0 text-gray-800"><i class="fas fa-file-medical-alt mr-2"></i>Resume Medis</h1>
                    </div>
                    
                    <?= $notif ?>

                    <!-- BAGIAN FILTER BARU - SB ADMIN 2 STYLE -->
                    <div class="card shadow mb-4 filter-card">
                        <div class="card-header py-3">
                            <h6 class="m-0 font-weight-bold text-primary"><i class="fas fa-filter mr-2"></i>Filter Data</h6>
                        </div>
                        <div class="card-body">
                            <form method="GET" action="" class="align-items-center">
                                <div class="row align-items-end">
                                    <!-- Datepicker Dari -->
                                    <div class="col-md-3 mb-3">
                                        <label for="tanggal_dari" class="form-label text-gray-600 small font-weight-bold">Tanggal Dari</label>
                                        <div class="input-group">
                                            <div class="input-group-prepend">
                                                <span class="input-group-text datepicker-icon">
                                                    <i class="fas fa-calendar-alt text-gray-500"></i>
                                                </span>
                                            </div>
                                            <input type="text" 
                                                   class="form-control filter-form-control datepicker-input datepicker" 
                                                   id="tanggal_dari" 
                                                   name="tanggal_dari" 
                                                   placeholder="dd-mm-yyyy"
                                                   value="<?= htmlspecialchars($tanggal_dari) ?>"
                                                   autocomplete="off">
                                        </div>
                                    </div>

                                    <!-- Datepicker Sampai -->
                                    <div class="col-md-3 mb-3">
                                        <label for="tanggal_sampai" class="form-label text-gray-600 small font-weight-bold">Tanggal Sampai</label>
                                        <div class="input-group">
                                            <div class="input-group-prepend">
                                                <span class="input-group-text datepicker-icon">
                                                    <i class="fas fa-calendar-alt text-gray-500"></i>
                                                </span>
                                            </div>
                                            <input type="text" 
                                                   class="form-control filter-form-control datepicker-input datepicker" 
                                                   id="tanggal_sampai" 
                                                   name="tanggal_sampai" 
                                                   placeholder="dd-mm-yyyy"
                                                   value="<?= htmlspecialchars($tanggal_sampai) ?>"
                                                   autocomplete="off">
                                        </div>
                                    </div>

                                    <!-- Tombol Filter -->
                                    <div class="col-md-3 mb-3">
                                        <button type="submit" class="btn btn-primary filter-btn w-100">
                                            <i class="fas fa-filter mr-1"></i> Terapkan Filter
                                        </button>
                                    </div>

                                    <div class="col-md-3 mb-3">
                                        <a href="resume_medis.php" class="btn btn-outline-secondary w-100">
                                            <i class="fas fa-times mr-1"></i> Reset Filter
                                        </a>
                                    </div>
                                </div>
                            </form>
                            
                            <!-- Info Filter Aktif -->
                            <div class="mt-3">
                                <div class="alert alert-info py-2 mb-0">
                                    <div class="d-flex align-items-center">
                                        <i class="fas fa-info-circle mr-2"></i>
                                        <div class="flex-grow-1">
                                            <small>
                                                <strong>Filter Aktif:</strong> 
                                                <?= !empty($tanggal_dari) ? 'Dari ' . htmlspecialchars($tanggal_dari) : '' ?>
                                                <?= !empty($tanggal_sampai) ? ' sampai ' . htmlspecialchars($tanggal_sampai) : '' ?>
                                                <?= (empty($tanggal_dari) && empty($tanggal_sampai)) ? 'Tidak ada filter tanggal aktif' : '' ?>
                                            </small>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <!-- END BAGIAN FILTER BARU -->

                  <!-- Statistik Cards -->
<div class="row">

    <!-- Pasien Baru -->
    <div class="col-lg-4 mb-4">
        <div class="card border-left-info shadow h-100 py-2 stat-card bg-info text-white">
            <div class="card-body">
                <div class="row no-gutters align-items-center">
                    <div class="col mr-2">
                        <div class="text-xs font-weight-bold text-white text-uppercase mb-1">
                            Pasien Baru</div>
                        <div class="h5 mb-0 font-weight-bold"><?= $total_pasien ?></div>
                        <small class="text-white-50"><?= $total_pages_input ?> halaman</small>
                    </div>
                    <div class="col-auto">
                        <i class="fas fa-user-plus fa-2x text-white-50"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Menunggu Verifikasi -->
    <div class="col-lg-4 mb-4">
        <div class="card border-left-warning shadow h-100 py-2 stat-card bg-warning text-white">
            <div class="card-body">
                <div class="row no-gutters align-items-center">
                    <div class="col mr-2">
                        <div class="text-xs font-weight-bold text-white text-uppercase mb-1">
                            Menunggu Verifikasi</div>
                        <div class="h5 mb-0 font-weight-bold"><?= $total_verifikasi ?></div>
                        <small class="text-white-50"><?= $total_pages_verifikasi ?> halaman</small>
                    </div>
                    <div class="col-auto">
                        <i class="fas fa-clock fa-2x text-white-50"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Total Resume Lengkap -->
    <div class="col-lg-4 mb-4">
        <div class="card border-left-primary shadow h-100 py-2 stat-card">
            <div class="card-body">
                <div class="row no-gutters align-items-center">
                    <div class="col mr-2">
                        <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                            Total Resume Lengkap</div>
                        <div class="h5 mb-0 font-weight-bold text-gray-800"><?= $total_hasil ?></div>
                        <small class="text-muted"><?= $total_pages_hasil ?> halaman</small>
                    </div>
                    <div class="col-auto">
                        <i class="fas fa-check-circle fa-2x text-gray-300"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

</div>

                    <!-- Tabs Navigation -->
                    <ul class="nav nav-tabs mb-4" id="myTab" role="tablist">
                        <li class="nav-item">
                            <a class="nav-link <?= ($_SESSION['active_resume_tab'] ?? 'input') === 'input' ? 'active' : '' ?>" 
                               id="input-tab" data-toggle="tab" href="#input" role="tab">
                                <i class="fas fa-edit mr-1"></i> Form Input
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= ($_SESSION['active_resume_tab'] ?? 'input') === 'verifikasi' ? 'active' : '' ?>" 
                               id="verifikasi-tab" data-toggle="tab" href="#verifikasi" role="tab">
                                <i class="fas fa-clock mr-1"></i> Menunggu Verifikasi
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= ($_SESSION['active_resume_tab'] ?? 'input') === 'hasil' ? 'active' : '' ?>" 
                               id="hasil-tab" data-toggle="tab" href="#hasil" role="tab">
                                <i class="fas fa-list mr-1"></i> Hasil Resume
                            </a>
                        </li>
                    </ul>

                    <!-- Tab Content -->
                    <div class="tab-content" id="myTabContent">
                        <!-- Tab Input -->
                        <div class="tab-pane fade <?= ($_SESSION['active_resume_tab'] ?? 'input') === 'input' ? 'show active' : '' ?>" id="input" role="tabpanel">
                            <form method="post">
                                <?php if ($edit_resume_data): ?>
                                    <!-- MODE EDIT -->
                                    <input type="hidden" name="id" value="<?= $edit_resume_data['id'] ?>">
                                    <input type="hidden" name="no_rkm_medis" value="<?= htmlspecialchars($edit_resume_data['no_rkm_medis']) ?>">
                                    <input type="hidden" name="registrasi_mcu_id" value="<?= htmlspecialchars($edit_resume_data['registrasi_mcu_id']) ?>">
                                    
                                    <div class="card shadow mb-4">
                                        <div class="card-header py-3 d-flex justify-content-between align-items-center">
                                            <h6 class="m-0 font-weight-bold text-primary">
                                                <i class="fas fa-edit mr-1"></i> Edit Resume Medis
                                            </h6>
                                            <div>
                                                <?php if ($edit_resume_data['is_complete'] == 1): ?>
                                                    <span class="badge badge-success status-badge">
                                                        <i class="fas fa-check-circle mr-1"></i>Lengkap
                                                    </span>
                                                <?php else: ?>
                                                    <span class="badge badge-warning status-badge">
                                                        <i class="fas fa-exclamation-triangle mr-1"></i>Belum Diverifikasi
                                                    </span>
                                                <?php endif; ?>
                                                <a href="?batal_edit=1<?= !empty($tanggal_dari) ? '&tanggal_dari=' . urlencode($tanggal_dari) : '' ?><?= !empty($tanggal_sampai) ? '&tanggal_sampai=' . urlencode($tanggal_sampai) : '' ?>" 
                                                   class="btn btn-sm btn-danger ml-2">
                                                    <i class="fas fa-times mr-1"></i> Batal Edit
                                                </a>
                                            </div>
                                        </div>
                                        <div class="card-body">
                                            <div class="form-row">
                                                <div class="col-md-3 mb-3">
                                                    <label class="font-weight-bold text-gray-600">No. Rekam Medis</label>
                                                    <input type="text" class="form-control" 
                                                           value="<?= htmlspecialchars($edit_resume_data['no_rkm_medis']) ?>" readonly>
                                                </div>
                                                <div class="col-md-3 mb-3">
                                                    <label class="font-weight-bold text-gray-600">Nama Pasien</label>
                                                    <input type="text" class="form-control" 
                                                           value="<?= htmlspecialchars($edit_resume_data['nm_pasien']) ?>" readonly>
                                                </div>
                                                <div class="col-md-3 mb-3">
                                                    <label class="font-weight-bold text-gray-600">Perusahaan</label>
                                                    <input type="text" class="form-control" 
                                                           value="<?= htmlspecialchars($edit_resume_data['perusahaan']) ?>" readonly>
                                                </div>
                                                <div class="col-md-3 mb-3">
                                                    <label class="font-weight-bold text-gray-600">Tanggal Periksa</label>
                                                    <input type="text" class="form-control" 
                                                           value="<?= !empty($edit_resume_data['tanggal']) ? date('d-m-Y', strtotime($edit_resume_data['tanggal'])) : 'N/A' ?>" readonly>
                                                </div>
                                            </div>
                                            
                                            <?php if ($edit_resume_data['is_complete'] == 0): ?>
                                            <div class="alert alert-warning mt-3">
                                                <i class="fas fa-exclamation-triangle mr-2"></i>
                                                <strong>Resume Medis Belum Lengkap!</strong> 
                                                Silakan lengkapi semua field yang diperlukan (Kesimpulan, Anjuran, dan Kategori).
                                            </div>
                                            <?php endif; ?>
                                            
                                            <!-- Menu Pemeriksaan -->
                                            <div class="card shadow mb-4 mt-4" id="patientMenuSection">
                                                <div class="card-header py-3">
                                                    <h6 class="m-0 font-weight-bold text-primary">
                                                        <i class="fas fa-tasks mr-2"></i>Rincian Pemeriksaan Pasien yang Diminta
                                                    </h6>
                                                </div>
                                                <div class="card-body">
                                                    <div id="pemeriksaanMenuContainer">
                                                        <div class="text-center">
                                                            <i class="fas fa-spinner fa-spin fa-2x text-gray-300"></i>
                                                            <p class="mt-2 text-gray-600">Memuat menu pemeriksaan...</p>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>

                                            <!-- Form Resume Medis -->
                                            <div class="card shadow mb-4">
                                                <div class="card-header py-3">
                                                    <h6 class="m-0 font-weight-bold text-primary">
                                                        <i class="fas fa-file-medical mr-1"></i> Form Resume Medis
                                                    </h6>
                                                </div>
                                                <div class="card-body">
                                                    <div class="form-group">
                                                        <label class="font-weight-bold text-gray-600">Kesimpulan <span class="text-danger">*</span></label>
                                                        <textarea name="kesimpulan" class="form-control" rows="10" required><?= htmlspecialchars($edit_resume_data['kesimpulan']) ?></textarea>
                                                        <?php if (empty(trim($edit_resume_data['kesimpulan']))): ?>
                                                        <small class="text-danger">
                                                            <i class="fas fa-info-circle mr-1"></i>Field ini diisi oleh dokter umum
                                                        </small>
                                                        <?php endif; ?>
                                                    </div>
                                                    <div class="form-group">
                                                        <label class="font-weight-bold text-gray-600">Anjuran</label>
                                                        <textarea name="anjuran" class="form-control" rows="8"><?= htmlspecialchars($edit_resume_data['anjuran']) ?></textarea>
                                                        <?php if (empty(trim($edit_resume_data['anjuran']))): ?>
                                                        <small class="text-warning">
                                                            <i class="fas fa-info-circle mr-1"></i>Field ini diisi oleh dokter spesialis okupasi
                                                        </small>
                                                        <?php endif; ?>
                                                    </div>
                                                    <div class="form-group">
                                                        <label class="font-weight-bold text-gray-600">Kategori</label>
                                                        <select name="kategori" class="form-control" onchange="toggleOtherKategori(this, 'edit')">
                                                            <option value="">- Pilih Kategori -</option>
                                                            <option value="FIT TO WORK" <?= $edit_resume_data['kategori'] == 'FIT TO WORK' ? 'selected' : '' ?>>Fit to Work</option>
                                                            <option value="FIT WITH NOTE" <?= $edit_resume_data['kategori'] == 'FIT WITH NOTE' ? 'selected' : '' ?>>Fit with Note</option>
                                                            <option value="FIT WITH RESTRICTION" <?= $edit_resume_data['kategori'] == 'FIT WITH RESTRICTION' ? 'selected' : '' ?>>Fit with Restriction</option>
                                                            <option value="TEMPORARY UNFIT" <?= $edit_resume_data['kategori'] == 'TEMPORARY UNFIT' ? 'selected' : '' ?>>Temporary Unfit</option>
                                                            <option value="UNFIT" <?= $edit_resume_data['kategori'] == 'UNFIT' ? 'selected' : '' ?>>Unfit</option>
                                                            <option value="OTHER" <?= !in_array($edit_resume_data['kategori'], ['FIT TO WORK', 'FIT WITH NOTE', 'FIT WITH RESTRICTION', 'TEMPORARY UNFIT', 'UNFIT']) ? 'selected' : '' ?>>Lainnya (ketik manual)</option>
                                                        </select>
                                                        <div id="otherKategoriEdit" style="display:<?= !in_array($edit_resume_data['kategori'], ['FIT TO WORK', 'FIT WITH NOTE', 'FIT WITH RESTRICTION', 'TEMPORARY UNFIT', 'UNFIT']) ? 'block' : 'none' ?>; margin-top:5px;">
                                                            <input type="text" name="kategori_other" class="form-control" 
                                                                   placeholder="Masukkan kategori lainnya" 
                                                                   value="<?= !in_array($edit_resume_data['kategori'], ['FIT TO WORK', 'FIT WITH NOTE', 'FIT WITH RESTRICTION', 'TEMPORARY UNFIT', 'UNFIT']) ? htmlspecialchars($edit_resume_data['kategori']) : '' ?>">
                                                        </div>
                                                        <?php if (empty(trim($edit_resume_data['kategori']))): ?>
                                                        <small class="text-warning">
                                                            <i class="fas fa-info-circle mr-1"></i>Field ini diisi oleh dokter spesialis okupasi
                                                        </small>
                                                        <?php endif; ?>
                                                    </div>
                                                    <div class="form-group">
                                                        <label class="font-weight-bold text-gray-600">Derajad Kesehatan</label>
                                                        <select name="derajad_kesehatan" class="form-control">
                                                            <option value="">- Pilih Derajad Kesehatan -</option>
                                                            <option value="P1" <?= $edit_resume_data['derajad_kesehatan'] == 'P1' ? 'selected' : '' ?>>P1</option>
                                                            <option value="P2" <?= $edit_resume_data['derajad_kesehatan'] == 'P2' ? 'selected' : '' ?>>P2</option>
                                                            <option value="P3" <?= $edit_resume_data['derajad_kesehatan'] == 'P3' ? 'selected' : '' ?>>P3</option>
                                                            <option value="P4" <?= $edit_resume_data['derajad_kesehatan'] == 'P4' ? 'selected' : '' ?>>P4</option>
                                                            <option value="P5" <?= $edit_resume_data['derajad_kesehatan'] == 'P5' ? 'selected' : '' ?>>P5</option>
                                                            <option value="P6" <?= $edit_resume_data['derajad_kesehatan'] == 'P6' ? 'selected' : '' ?>>P6</option>
                                                            <option value="P7" <?= $edit_resume_data['derajad_kesehatan'] == 'P7' ? 'selected' : '' ?>>P7</option>
                                                        </select>
                                                        <small class="form-text text-muted">Field ini opsional, boleh dikosongkan</small>
                                                    </div>
                                                    <div class="form-group">
                                                        <label class="font-weight-bold text-gray-600">Dokter Pemeriksa</label>
                                                        <input type="text" class="form-control" 
                                                               value="<?= htmlspecialchars($dokter_data['nama']) ?>" readonly>
                                                        <small class="form-text text-muted">Dokter yang sedang login</small>
                                                    </div>
                                                    <div class="d-flex justify-content-between mt-4">
                                                        <button type="submit" name="update_resume" class="btn btn-primary">
                                                            <i class="fas fa-save mr-1"></i> Update
                                                        </button>
                                                        <a href="?batal_edit=1<?= !empty($tanggal_dari) ? '&tanggal_dari=' . urlencode($tanggal_dari) : '' ?><?= !empty($tanggal_sampai) ? '&tanggal_sampai=' . urlencode($tanggal_sampai) : '' ?>" 
                                                           class="btn btn-danger">
                                                            <i class="fas fa-times mr-1"></i> Batal
                                                        </a>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                <?php else: ?>
                                    <!-- MODE INPUT BARU -->
                                    <div class="card shadow mb-4">
                                        <div class="card-header py-3 d-flex justify-content-between align-items-center">
                                            <h6 class="m-0 font-weight-bold text-primary">
                                                <i class="fas fa-user mr-1"></i> Pilih Pasien
                                            </h6>
                                            <div>
                                                <span class="badge badge-info status-badge"><?= count($pasien_list) ?> Pasien</span>
                                            </div>
                                        </div>
                                        <div class="card-body">
                                            <!-- Pencarian di dalam tab -->
                                            <div class="tab-search-box">
                                                <div class="input-group">
                                                    <div class="input-group-prepend">
                                                        <span class="input-group-text">
                                                            <i class="fas fa-search text-gray-500"></i>
                                                        </span>
                                                    </div>
                                                    <input type="text" class="form-control" 
                                                           id="search-input-live" 
                                                           placeholder="Cari nama, no. RM, atau perusahaan..." 
                                                           value="<?= htmlspecialchars($search_input) ?>"
                                                           autocomplete="off">
                                                    <?php if(!empty($search_input)): ?>
                                                    <div class="input-group-append">
                                                        <button class="btn btn-outline-secondary" id="reset-search-input">
                                                            Reset
                                                        </button>
                                                    </div>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                            
                                            <?php if (empty($pasien_list)): ?>
                                                <div class="alert alert-info text-center">
                                                    <i class="fas fa-info-circle fa-2x mb-3 text-gray-300"></i>
                                                    <p class="mb-0">
                                                        <?php if (!empty($search_input) || !empty($tanggal_dari) || !empty($tanggal_sampai)): ?>
                                                            Tidak ditemukan pasien dengan filter yang diterapkan.
                                                        <?php else: ?>
                                                            Tidak ada pasien yang membutuhkan input resume medis. Semua pasien sudah memiliki resume medis lengkap.
                                                        <?php endif; ?>
                                                    </p>
                                                </div>
                                            <?php else: ?>
                                                <div class="table-responsive">
                                                    <table class="table table-bordered table-hover">
                                                        <thead class="thead-light">
                                                            <tr>
                                                                <th width="50">Pilih</th>
                                                                <th>No. RM</th>
                                                                <th>Nama Pasien</th>
                                                                <th>Perusahaan</th>
                                                                <th width="120">Tanggal Daftar</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            <?php foreach ($pasien_list as $p): ?>
                                                            <tr>
                                                                <td class="text-center">
                                                                    <input type="radio" name="no_rkm_medis" value="<?= $p['no_rkm_medis'] ?>" required
                                                                           data-nama="<?= htmlspecialchars($p['nm_pasien']) ?>"
                                                                           data-perusahaan="<?= htmlspecialchars($p['perusahaan']) ?>"
                                                                           data-registrasi-id="<?= $p['registrasi_id'] ?>">
                                                                </td>
                                                                <td><?= htmlspecialchars($p['no_rkm_medis']) ?></td>
                                                                <td><?= htmlspecialchars($p['nm_pasien']) ?></td>
                                                                <td class="company-column"><?= htmlspecialchars($p['perusahaan'] ?? '-') ?></td>
                                                                <td><?= !empty($p['tanggal']) ? date('d-m-Y', strtotime($p['tanggal'])) : 'N/A' ?></td>
                                                            </tr>
                                                            <?php endforeach; ?>
                                                        </tbody>
                                                    </table>
                                                </div>
                                                
                                                <!-- Pagination -->
                                                <?php if ($total_pages_input > 1): ?>
                                                <div class="pagination-container">
                                                    <nav aria-label="Page navigation">
                                                        <ul class="pagination">
                                                            <?php if ($page_input > 1): ?>
                                                            <li class="page-item">
                                                                <a class="page-link" 
                                                                   href="?tanggal_dari=<?= urlencode($tanggal_dari) ?>&tanggal_sampai=<?= urlencode($tanggal_sampai) ?>&search_input=<?= urlencode($search_input) ?>&page_input=<?= $page_input - 1 ?>">
                                                                    <i class="fas fa-chevron-left"></i>
                                                                </a>
                                                            </li>
                                                            <?php endif; ?>
                                                            
                                                            <?php 
                                                            $start_page = max(1, $page_input - 2);
                                                            $end_page = min($total_pages_input, $page_input + 2);
                                                            
                                                            for ($i = $start_page; $i <= $end_page; $i++): 
                                                            ?>
                                                            <li class="page-item <?= $i == $page_input ? 'active' : '' ?>">
                                                                <a class="page-link" 
                                                                   href="?tanggal_dari=<?= urlencode($tanggal_dari) ?>&tanggal_sampai=<?= urlencode($tanggal_sampai) ?>&search_input=<?= urlencode($search_input) ?>&page_input=<?= $i ?>">
                                                                    <?= $i ?>
                                                                </a>
                                                            </li>
                                                            <?php endfor; ?>
                                                            
                                                            <?php if ($page_input < $total_pages_input): ?>
                                                            <li class="page-item">
                                                                <a class="page-link" 
                                                                   href="?tanggal_dari=<?= urlencode($tanggal_dari) ?>&tanggal_sampai=<?= urlencode($tanggal_sampai) ?>&search_input=<?= urlencode($search_input) ?>&page_input=<?= $page_input + 1 ?>">
                                                                    <i class="fas fa-chevron-right"></i>
                                                                </a>
                                                            </li>
                                                            <?php endif; ?>
                                                        </ul>
                                                    </nav>
                                                </div>
                                                <div class="pagination-info">
                                                    Menampilkan <?= min($limit_per_page, count($pasien_list)) ?> dari <?= $total_pasien ?> data
                                                    (Halaman <?= $page_input ?> dari <?= $total_pages_input ?>)
                                                </div>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    
                                    <!-- Menu Pemeriksaan (Hidden by Default) -->
                                    <div class="card shadow mb-4" id="patientMenuSection" style="display: none;">
                                        <div class="card-header py-3">
                                            <h6 class="m-0 font-weight-bold text-primary">
                                                <i class="fas fa-tasks mr-2"></i>Rincian Pemeriksaan Pasien yang Diminta
                                            </h6>
                                        </div>
                                        <div class="card-body">
                                            <div id="pemeriksaanMenuContainer">
                                                <div class="text-center">
                                                    <i class="fas fa-spinner fa-spin fa-2x text-gray-300"></i>
                                                    <p class="mt-2 text-gray-600">Memuat menu pemeriksaan...</p>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <!-- Form Resume (Hidden by Default) -->
                                    <div class="card shadow mb-4" id="resumeFormSection" style="display: none;">
                                        <div class="card-header py-3">
                                            <h6 class="m-0 font-weight-bold text-primary">
                                                <i class="fas fa-file-medical mr-1"></i> Form Resume Medis
                                            </h6>
                                            <div id="statusIndicator" style="display: none;" class="badge badge-warning status-badge">
                                                <i class="fas fa-exclamation-triangle mr-1"></i>Belum Lengkap
                                            </div>
                                        </div>
                                        <div class="card-body">
                                            <div class="form-row">
                                                <div class="col-md-3 mb-3">
                                                    <label class="font-weight-bold text-gray-600">No. Rekam Medis</label>
                                                    <input type="text" class="form-control" id="selected_no_rkm_medis" readonly>
                                                    <input type="hidden" name="no_rkm_medis" id="no_rkm_medis">
                                                    <input type="hidden" name="registrasi_mcu_id" id="registrasi_mcu_id">
                                                </div>
                                                <div class="col-md-3 mb-3">
                                                    <label class="font-weight-bold text-gray-600">Nama Pasien</label>
                                                    <input type="text" class="form-control" id="nama_pasien" name="nama_pasien" readonly>
                                                </div>
                                                <div class="col-md-3 mb-3">
                                                    <label class="font-weight-bold text-gray-600">Perusahaan</label>
                                                    <input type="text" class="form-control" id="perusahaan" readonly>
                                                </div>
                                                <div class="col-md-3 mb-3">
                                                    <label class="font-weight-bold text-gray-600">Tanggal Periksa</label>
                                                    <input type="text" class="form-control" id="tanggal_periksa" readonly>
                                                </div>
                                            </div>
                                            
                                            <div class="alert alert-info">
                                                <i class="fas fa-info-circle mr-2"></i>
                                                <strong>Informasi:</strong> Anda dapat menyimpan resume medis meskipun hanya kolom kesimpulan yang diisi. 
                                                Resume medis akan ditandai sebagai "Belum Lengkap" hingga semua field (Kesimpulan, Anjuran, dan Kategori) terisi.
                                                Derajad Kesehatan adalah field opsional.
                                            </div>
                                            
                                            <div class="form-group">
                                                <label class="font-weight-bold text-gray-600">Kesimpulan <span class="text-danger">*</span></label>
                                                <textarea name="kesimpulan" class="form-control" rows="10" required id="kesimpulanField"></textarea>
                                                <small class="text-danger">
                                                    <i class="fas fa-info-circle mr-1"></i>Field ini diisi oleh dokter umum
                                                </small>
                                            </div>
                                            
                                            <div class="form-group">
                                                <label class="font-weight-bold text-gray-600">Anjuran</label>
                                                <textarea name="anjuran" class="form-control" rows="8" id="anjuranField"></textarea>
                                                <small class="text-warning">
                                                    <i class="fas fa-info-circle mr-1"></i>Field ini diisi oleh dokter spesialis okupasi
                                                </small>
                                            </div>
                                            
                                            <div class="form-group">
                                                <label class="font-weight-bold text-gray-600">Kategori</label>
                                                <select name="kategori" class="form-control" id="kategoriField" onchange="toggleOtherKategori(this)">
                                                    <option value="" selected>- Pilih Kategori -</option>
                                                    <option value="FIT TO WORK">Fit to Work</option>
                                                    <option value="FIT WITH NOTE">Fit with Note</option>
                                                    <option value="FIT WITH RESTRICTION">Fit with Restriction</option>
                                                    <option value="TEMPORARY UNFIT">Temporary Unfit</option>
                                                    <option value="UNFIT">Unfit</option>
                                                    <option value="OTHER">Lainnya (ketik manual)</option>
                                                </select>
                                                <div id="otherKategori" style="display:none; margin-top:5px;">
                                                    <input type="text" name="kategori_other" class="form-control" 
                                                           placeholder="Masukkan kategori lainnya">
                                                </div>
                                                <small class="text-warning">
                                                    <i class="fas fa-info-circle mr-1"></i>Field ini diisi oleh dokter spesialis okupasi
                                                </small>
                                            </div>
                                            
                                            <div class="form-group">
                                                <label class="font-weight-bold text-gray-600">Derajad Kesehatan</label>
                                                <select name="derajad_kesehatan" class="form-control" id="derajadKesehatanField">
                                                    <option value="">- Pilih Derajad Kesehatan -</option>
                                                    <option value="P1">P1</option>
                                                    <option value="P2">P2</option>
                                                    <option value="P3">P3</option>
                                                    <option value="P4">P4</option>
                                                    <option value="P5">P5</option>
                                                    <option value="P6">P6</option>
                                                    <option value="P7">P7</option>
                                                </select>
                                                <small class="form-text text-muted">Field ini opsional, boleh dikosongkan</small>
                                            </div>
                                            
                                            <div class="form-group">
                                                <label class="font-weight-bold text-gray-600">Dokter Pemeriksa</label>
                                                <input type="text" class="form-control" 
                                                       value="<?= htmlspecialchars($dokter_data['nama']) ?>" readonly>
                                                <small class="form-text text-muted">Dokter yang sedang login</small>
                                            </div>
                                            
                                            <div class="d-flex justify-content-between mt-4">
                                                <button type="submit" name="submit_resume" class="btn btn-primary">
                                                    <i class="fas fa-save mr-1"></i> Simpan
                                                </button>
                                                <button type="reset" class="btn btn-outline-secondary">
                                                    <i class="fas fa-undo mr-1"></i> Reset
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </form>
                        </div>
                        
                        <!-- Tab Menunggu Verifikasi -->
                        <div class="tab-pane fade <?= ($_SESSION['active_resume_tab'] ?? 'input') === 'verifikasi' ? 'show active' : '' ?>" id="verifikasi" role="tabpanel">
                            <form method="post">
                                <div class="card shadow mb-4">
                                    <div class="card-header py-3 d-flex justify-content-between align-items-center">
                                        <h6 class="m-0 font-weight-bold text-warning">
                                            <i class="fas fa-clock mr-1"></i> Pilih Pasien Menunggu Verifikasi
                                        </h6>
                                        <div>
                                            <span class="badge badge-warning status-badge"><?= count($menunggu_verifikasi_list) ?> Pasien</span>
                                        </div>
                                    </div>
                                    <div class="card-body">
                                        <!-- Pencarian di dalam tab -->
                                        <div class="tab-search-box">
                                            <div class="input-group">
                                                <div class="input-group-prepend">
                                                    <span class="input-group-text">
                                                        <i class="fas fa-search text-gray-500"></i>
                                                    </span>
                                                </div>
                                                <input type="text" class="form-control" 
                                                       id="search-verifikasi-live" 
                                                       placeholder="Cari nama, no. RM, perusahaan, kategori, atau derajad kesehatan..." 
                                                       value="<?= htmlspecialchars($search_verifikasi) ?>"
                                                       autocomplete="off">
                                                <?php if(!empty($search_verifikasi)): ?>
                                                <div class="input-group-append">
                                                    <button class="btn btn-outline-secondary" id="reset-search-verifikasi">
                                                        Reset
                                                    </button>
                                                </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        
                                        <?php if (empty($menunggu_verifikasi_list)): ?>
                                            <div class="alert alert-info text-center">
                                                <i class="fas fa-check-circle fa-2x mb-3 text-gray-300"></i>
                                                <p class="mb-0">
                                                    <?php if (!empty($search_verifikasi) || !empty($tanggal_dari) || !empty($tanggal_sampai)): ?>
                                                        Tidak ditemukan data dengan filter yang diterapkan.
                                                    <?php else: ?>
                                                        Tidak ada data resume medis yang menunggu verifikasi.
                                                    <?php endif; ?>
                                                </p>
                                            </div>
                                        <?php else: ?>
                                            <div class="table-responsive">
                                                <table class="table table-bordered table-hover">
                                                    <thead class="thead-light">
                                                        <tr>
                                                            <th width="50">Pilih</th>
                                                            <th>No. RM</th>
                                                            <th>Nama Pasien</th>
                                                            <th>Perusahaan</th>
                                                            <th width="120">Tanggal Daftar</th>
                                                            <th width="120">Derajad Kesehatan</th>
                                                            <th width="150">Status</th>
                                                            <th width="100" class="text-center">Aksi</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <?php foreach ($menunggu_verifikasi_list as $p): 
                                                            $derajad_class = '';
                                                            if (!empty($p['derajad_kesehatan'])) {
                                                                $derajad_class = 'derajad-badge-' . $p['derajad_kesehatan'];
                                                            }
                                                        ?>
                                                        <tr>
                                                            <td class="text-center">
                                                                <input type="radio" name="no_rkm_medis" value="<?= $p['no_rkm_medis'] ?>" required
                                                                    data-nama="<?= htmlspecialchars($p['nm_pasien']) ?>"
                                                                    data-perusahaan="<?= htmlspecialchars($p['perusahaan']) ?>"
                                                                    data-registrasi-id="<?= $p['registrasi_mcu_id'] ?>"
                                                                    data-resume-id="<?= $p['resume_id'] ?>"
                                                                    data-is-complete="0"
                                                                    data-kesimpulan="<?= htmlspecialchars($p['kesimpulan'] ?? '') ?>"
                                                                    data-anjuran="<?= htmlspecialchars($p['anjuran'] ?? '') ?>"
                                                                    data-kategori="<?= htmlspecialchars($p['kategori'] ?? '') ?>"
                                                                    data-derajad-kesehatan="<?= htmlspecialchars($p['derajad_kesehatan'] ?? '') ?>">
                                                            </td>
                                                            <td><?= htmlspecialchars($p['no_rkm_medis']) ?></td>
                                                            <td><?= htmlspecialchars($p['nm_pasien']) ?></td>
                                                            <td class="company-column"><?= htmlspecialchars($p['perusahaan'] ?? '-') ?></td>
                                                            <td><?= !empty($p['tanggal']) ? date('d-m-Y', strtotime($p['tanggal'])) : 'N/A' ?></td>
                                                            <td>
                                                                <?php if (!empty($p['derajad_kesehatan'])): ?>
                                                                    <span class="badge status-badge <?= $derajad_class ?>">
                                                                        <?= htmlspecialchars($p['derajad_kesehatan']) ?>
                                                                    </span>
                                                                <?php else: ?>
                                                                    <span class="badge badge-secondary status-badge">-</span>
                                                                <?php endif; ?>
                                                            </td>
                                                            <td>
                                                                <span class="badge badge-warning status-badge">
                                                                    <i class="fas fa-exclamation-triangle mr-1"></i>Belum Diverifikasi
                                                                </span>
                                                            </td>
                                                            <td class="text-center">
                                                                <!-- TOMBOL HAPUS UNTUK TAB VERIFIKASI -->
                                                                <button type="button" class="btn btn-sm btn-danger btn-action btn-delete-verifikasi" 
                                                                        data-id="<?= $p['resume_id'] ?>" 
                                                                        data-nama="<?= htmlspecialchars($p['nm_pasien']) ?>" 
                                                                        title="Hapus">
                                                                    <i class="fas fa-trash"></i>
                                                                </button>
                                                            </td>
                                                        </tr>
                                                        <?php endforeach; ?>
                                                    </tbody>
                                                </table>
                                            </div>
                                            
                                            <!-- Pagination -->
                                            <?php if ($total_pages_verifikasi > 1): ?>
                                            <div class="pagination-container">
                                                <nav aria-label="Page navigation">
                                                    <ul class="pagination">
                                                        <?php if ($page_verifikasi > 1): ?>
                                                        <li class="page-item">
                                                            <a class="page-link" 
                                                               href="?tanggal_dari=<?= urlencode($tanggal_dari) ?>&tanggal_sampai=<?= urlencode($tanggal_sampai) ?>&search_verifikasi=<?= urlencode($search_verifikasi) ?>&page_verifikasi=<?= $page_verifikasi - 1 ?>">
                                                                <i class="fas fa-chevron-left"></i>
                                                            </a>
                                                        </li>
                                                        <?php endif; ?>
                                                        
                                                        <?php 
                                                        $start_page = max(1, $page_verifikasi - 2);
                                                        $end_page = min($total_pages_verifikasi, $page_verifikasi + 2);
                                                        
                                                        for ($i = $start_page; $i <= $end_page; $i++): 
                                                        ?>
                                                        <li class="page-item <?= $i == $page_verifikasi ? 'active' : '' ?>">
                                                            <a class="page-link" 
                                                               href="?tanggal_dari=<?= urlencode($tanggal_dari) ?>&tanggal_sampai=<?= urlencode($tanggal_sampai) ?>&search_verifikasi=<?= urlencode($search_verifikasi) ?>&page_verifikasi=<?= $i ?>">
                                                                <?= $i ?>
                                                            </a>
                                                        </li>
                                                        <?php endfor; ?>
                                                        
                                                        <?php if ($page_verifikasi < $total_pages_verifikasi): ?>
                                                        <li class="page-item">
                                                            <a class="page-link" 
                                                               href="?tanggal_dari=<?= urlencode($tanggal_dari) ?>&tanggal_sampai=<?= urlencode($tanggal_sampai) ?>&search_verifikasi=<?= urlencode($search_verifikasi) ?>&page_verifikasi=<?= $page_verifikasi + 1 ?>">
                                                                <i class="fas fa-chevron-right"></i>
                                                            </a>
                                                        </li>
                                                        <?php endif; ?>
                                                    </ul>
                                                </nav>
                                            </div>
                                            <div class="pagination-info">
                                                Menampilkan <?= min($limit_per_page, count($menunggu_verifikasi_list)) ?> dari <?= $total_verifikasi ?> data
                                                (Halaman <?= $page_verifikasi ?> dari <?= $total_pages_verifikasi ?>)
                                            </div>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                
                                <!-- Menu Pemeriksaan Verifikasi (Hidden by Default) -->
                                <div class="card shadow mb-4" id="patientMenuSectionVerifikasi" style="display: none;">
                                    <div class="card-header py-3">
                                        <h6 class="m-0 font-weight-bold text-primary">
                                            <i class="fas fa-tasks mr-2"></i>Menu Pemeriksaan Pasien
                                        </h6>
                                    </div>
                                    <div class="card-body">
                                        <div id="pemeriksaanMenuContainerVerifikasi">
                                            <div class="text-center">
                                                <i class="fas fa-spinner fa-spin fa-2x text-gray-300"></i>
                                                <p class="mt-2 text-gray-600">Memuat menu pemeriksaan...</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Form Resume Verifikasi (Hidden by Default) -->
                                <div class="card shadow mb-4" id="resumeFormSectionVerifikasi" style="display: none;">
                                    <div class="card-header py-3">
                                        <h6 class="m-0 font-weight-bold text-primary">
                                            <i class="fas fa-file-medical mr-1"></i> Form Resume Medis
                                        </h6>
                                        <div id="statusIndicatorVerifikasi" style="display: none;" class="badge badge-warning status-badge">
                                            <i class="fas fa-exclamation-triangle mr-1"></i>Belum Lengkap
                                        </div>
                                    </div>
                                    <div class="card-body">
                                        <div class="form-row">
                                            <div class="col-md-3 mb-3">
                                                <label class="font-weight-bold text-gray-600">No. Rekam Medis</label>
                                                <input type="text" class="form-control" id="selected_no_rkm_medis_verifikasi" readonly>
                                                <input type="hidden" name="no_rkm_medis" id="no_rkm_medis_verifikasi">
                                                <input type="hidden" name="registrasi_mcu_id" id="registrasi_mcu_id_verifikasi">
                                            </div>
                                            <div class="col-md-3 mb-3">
                                                <label class="font-weight-bold text-gray-600">Nama Pasien</label>
                                                <input type="text" class="form-control" id="nama_pasien_verifikasi" name="nama_pasien" readonly>
                                            </div>
                                            <div class="col-md-3 mb-3">
                                                <label class="font-weight-bold text-gray-600">Perusahaan</label>
                                                <input type="text" class="form-control" id="perusahaan_verifikasi" readonly>
                                            </div>
                                            <div class="col-md-3 mb-3">
                                                <label class="font-weight-bold text-gray-600">Tanggal Periksa</label>
                                                <input type="text" class="form-control" id="tanggal_periksa_verifikasi" readonly>
                                            </div>
                                        </div>
                                        
                                        <div class="alert alert-warning">
                                            <i class="fas fa-exclamation-triangle mr-2"></i>
                                            <strong>Resume Medis Belum Lengkap!</strong> 
                                            Silakan lengkapi semua field yang diperlukan (Kesimpulan, Anjuran, dan Kategori).
                                            Derajad Kesehatan adalah field opsional.
                                        </div>
                                        
                                        <div class="form-group">
                                            <label class="font-weight-bold text-gray-600">Kesimpulan <span class="text-danger">*</span></label>
                                            <textarea name="kesimpulan" class="form-control" rows="10" required id="kesimpulanFieldVerifikasi"></textarea>
                                            <small class="text-danger">
                                                <i class="fas fa-info-circle mr-1"></i>Field ini diisi oleh dokter umum
                                            </small>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label class="font-weight-bold text-gray-600">Anjuran</label>
                                            <textarea name="anjuran" class="form-control" rows="8" id="anjuranFieldVerifikasi"></textarea>
                                            <small class="text-warning">
                                                <i class="fas fa-info-circle mr-1"></i>Field ini diisi oleh dokter spesialis okupasi
                                            </small>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label class="font-weight-bold text-gray-600">Kategori</label>
                                            <select name="kategori" class="form-control" id="kategoriFieldVerifikasi" onchange="toggleOtherKategori(this, 'verifikasi')">
                                                <option value="" selected>- Pilih Kategori -</option>
                                                <option value="FIT TO WORK">Fit to Work</option>
                                                <option value="FIT WITH NOTE">Fit with Note</option>
                                                <option value="FIT WITH RESTRICTION">Fit with Restriction</option>
                                                <option value="TEMPORARY UNFIT">Temporary Unfit</option>
                                                <option value="UNFIT">Unfit</option>
                                                <option value="OTHER">Lainnya (ketik manual)</option>
                                            </select>
                                            <div id="otherKategoriVerifikasi" style="display:none; margin-top:5px;">
                                                <input type="text" name="kategori_other" class="form-control" 
                                                       placeholder="Masukkan kategori lainnya">
                                            </div>
                                            <small class="text-warning">
                                                <i class="fas fa-info-circle mr-1"></i>Field ini diisi oleh dokter spesialis okupasi
                                            </small>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label class="font-weight-bold text-gray-600">Derajad Kesehatan</label>
                                            <select name="derajad_kesehatan" class="form-control" id="derajadKesehatanFieldVerifikasi">
                                                <option value="">- Pilih Derajad Kesehatan -</option>
                                                <option value="P1">P1</option>
                                                <option value="P2">P2</option>
                                                <option value="P3">P3</option>
                                                <option value="P4">P4</option>
                                                <option value="P5">P5</option>
                                                <option value="P6">P6</option>
                                                <option value="P7">P7</option>
                                            </select>
                                            <small class="form-text text-muted">Field ini opsional, boleh dikosongkan</small>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label class="font-weight-bold text-gray-600">Dokter Pemeriksa</label>
                                            <input type="text" class="form-control" 
                                                   value="<?= htmlspecialchars($dokter_data['nama']) ?>" readonly>
                                            <small class="form-text text-muted">Dokter yang sedang login</small>
                                        </div>
                                        
                                        <div class="d-flex justify-content-between mt-4">
                                            <button type="submit" name="submit_resume" class="btn btn-primary">
                                                <i class="fas fa-save mr-1"></i> Simpan
                                            </button>
                                            <button type="reset" class="btn btn-outline-secondary">
                                                <i class="fas fa-undo mr-1"></i> Reset
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </form>
                        </div>
                        
                        <!-- Tab Hasil Resume -->
                        <div class="tab-pane fade <?= ($_SESSION['active_resume_tab'] ?? 'input') === 'hasil' ? 'show active' : '' ?>" id="hasil" role="tabpanel">
                            <div class="card shadow mb-4">
                                <div class="card-header py-3 d-flex justify-content-between align-items-center">
                                    <h6 class="m-0 font-weight-bold text-primary">
                                        Data Resume Medis Lengkap
                                    </h6>
                                    <div>
                                        <span class="badge badge-success status-badge">
                                            <?= count($hasil_resume) ?> Resume Lengkap
                                        </span>
                                    </div>
                                </div>
                                <div class="card-body">
                                    <!-- Pencarian di dalam tab -->
                                    <div class="tab-search-box">
                                        <div class="input-group">
                                            <div class="input-group-prepend">
                                                <span class="input-group-text">
                                                    <i class="fas fa-search text-gray-500"></i>
                                                </span>
                                            </div>
                                            <input type="text" class="form-control" 
                                                   id="search-hasil-live" 
                                                   placeholder="Cari nama, no. RM, perusahaan, kategori, derajad kesehatan, atau dokter..." 
                                                   value="<?= htmlspecialchars($search_hasil) ?>"
                                                   autocomplete="off">
                                            <?php if(!empty($search_hasil)): ?>
                                            <div class="input-group-append">
                                                <button class="btn btn-outline-secondary" id="reset-search-hasil">
                                                    Reset
                                                </button>
                                            </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    
                                    <div class="table-responsive">
                                        <table class="table table-bordered data-table" id="dataTable" width="100%" cellspacing="0">
                                            <thead>
                                                <tr>
                                                    <th width="50">No</th>
                                                    <th width="150">Tgl. Dibuat</th>
                                                    <th width="100">No. RM</th>
                                                    <th>Nama Pasien</th>
                                                    <th>Perusahaan</th>
                                                    <th width="150">Kategori</th>
                                                    <th width="100">Derajad Kesehatan</th>
                                                    <th width="150">Dokter</th>
                                                    <th width="180" class="text-center">Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php 
                                                $nomor_urut = ($page_hasil - 1) * $limit_per_page + 1;
                                                foreach ($hasil_resume as $row): 
                                                    $categoryClass = 'secondary';
                                                    if ($row['kategori'] == 'FIT TO WORK') $categoryClass = 'success';
                                                    elseif ($row['kategori'] == 'UNFIT') $categoryClass = 'danger';
                                                    elseif ($row['kategori'] == 'TEMPORARY UNFIT') $categoryClass = 'warning';
                                                    
                                                    $derajad_class = '';
                                                    if (!empty($row['derajad_kesehatan'])) {
                                                        $derajad_class = 'derajad-badge-' . $row['derajad_kesehatan'];
                                                    }
                                                ?>
                                                <tr>
                                                    <td><?= $nomor_urut++ ?></td>
                                                    <td><?= date('d-m-Y H:i', strtotime($row['created_at'])) ?></td>
                                                    <td><?= htmlspecialchars($row['no_rkm_medis']) ?></td>
                                                    <td>
                                                        <a href="#" class="patient-name-link view-status-btn" 
                                                           data-registrasi-id="<?= $row['registrasi_mcu_id'] ?>" 
                                                           data-nama-pasien="<?= htmlspecialchars($row['nm_pasien']) ?>" 
                                                           title="Klik untuk melihat status pemeriksaan">
                                                            <i class="fas fa-clipboard-list mr-1"></i>
                                                            <?= htmlspecialchars($row['nm_pasien']) ?>
                                                        </a>
                                                    </td>
                                                    <td class="company-column"><?= htmlspecialchars($row['perusahaan'] ?? '-') ?></td>
                                                    <td>
                                                        <span class="badge badge-<?= $categoryClass ?> status-badge">
                                                            <?= htmlspecialchars($row['kategori']) ?>
                                                        </span>
                                                    </td>
                                                    <td>
                                                        <?php if (!empty($row['derajad_kesehatan'])): ?>
                                                            <span class="badge status-badge <?= $derajad_class ?>">
                                                                <?= htmlspecialchars($row['derajad_kesehatan']) ?>
                                                            </span>
                                                        <?php else: ?>
                                                            <span class="badge badge-secondary status-badge">-</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td><?= htmlspecialchars($row['nama_dokter'] ?? $dokter_data['nama']) ?></td>
                                                    <td class="text-center">
                                                        <button class="btn btn-sm btn-info btn-detail btn-action" 
                                                                data-id="<?= $row['id'] ?>" 
                                                                title="Detail">
                                                            <i class="fas fa-eye"></i>
                                                        </button>
                                                        <a href="?edit_id=<?= $row['id'] ?><?= !empty($tanggal_dari) ? '&tanggal_dari=' . urlencode($tanggal_dari) : '' ?><?= !empty($tanggal_sampai) ? '&tanggal_sampai=' . urlencode($tanggal_sampai) : '' ?>" 
                                                           class="btn btn-sm btn-warning btn-action" 
                                                           title="Edit">
                                                            <i class="fas fa-edit"></i>
                                                        </a>
                                                        <a href="cetak_resume.php?registrasi_mcu_id=<?= $row['registrasi_mcu_id'] ?>" 
                                                           target="_blank" 
                                                           class="btn btn-sm btn-success btn-action" 
                                                           title="Cetak">
                                                            <i class="fas fa-print"></i>
                                                        </a>
                                                        <button type="button" class="btn btn-sm btn-danger btn-action btn-delete" 
                                                                data-id="<?= $row['id'] ?>" 
                                                                data-nama="<?= htmlspecialchars($row['nm_pasien']) ?>" 
                                                                title="Hapus">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                    </td>
                                                </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                    
                                    <!-- Pagination -->
                                    <?php if ($total_pages_hasil > 1): ?>
                                    <div class="pagination-container">
                                        <nav aria-label="Page navigation">
                                            <ul class="pagination">
                                                <?php if ($page_hasil > 1): ?>
                                                <li class="page-item">
                                                    <a class="page-link" 
                                                       href="?tanggal_dari=<?= urlencode($tanggal_dari) ?>&tanggal_sampai=<?= urlencode($tanggal_sampai) ?>&search_hasil=<?= urlencode($search_hasil) ?>&page_hasil=<?= $page_hasil - 1 ?>">
                                                        <i class="fas fa-chevron-left"></i>
                                                    </a>
                                                </li>
                                                <?php endif; ?>
                                                
                                                <?php 
                                                $start_page = max(1, $page_hasil - 2);
                                                $end_page = min($total_pages_hasil, $page_hasil + 2);
                                                
                                                for ($i = $start_page; $i <= $end_page; $i++): 
                                                ?>
                                                <li class="page-item <?= $i == $page_hasil ? 'active' : '' ?>">
                                                    <a class="page-link" 
                                                       href="?tanggal_dari=<?= urlencode($tanggal_dari) ?>&tanggal_sampai=<?= urlencode($tanggal_sampai) ?>&search_hasil=<?= urlencode($search_hasil) ?>&page_hasil=<?= $i ?>">
                                                        <?= $i ?>
                                                    </a>
                                                </li>
                                                <?php endfor; ?>
                                                
                                                <?php if ($page_hasil < $total_pages_hasil): ?>
                                                <li class="page-item">
                                                    <a class="page-link" 
                                                       href="?tanggal_dari=<?= urlencode($tanggal_dari) ?>&tanggal_sampai=<?= urlencode($tanggal_sampai) ?>&search_hasil=<?= urlencode($search_hasil) ?>&page_hasil=<?= $page_hasil + 1 ?>">
                                                        <i class="fas fa-chevron-right"></i>
                                                    </a>
                                                </li>
                                                <?php endif; ?>
                                            </ul>
                                        </nav>
                                    </div>
                                    <div class="pagination-info">
                                        Menampilkan <?= min($limit_per_page, count($hasil_resume)) ?> dari <?= $total_hasil ?> data
                                        (Halaman <?= $page_hasil ?> dari <?= $total_pages_hasil ?>)
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- /.container-fluid -->
            </div>
            <!-- End of Main Content -->

            <!-- Footer -->
            <footer class="sticky-footer bg-white">
                <div class="container my-auto">
                    <div class="copyright text-center my-auto">
                        <span>Copyright &copy; Sistem MCU <?= date('Y') ?></span>
                    </div>
                </div>
            </footer>
            <!-- End of Footer -->
        </div>
        <!-- End of Content Wrapper -->
    </div>
    <!-- End of Page Wrapper -->

    <!-- Scroll to Top Button-->
    <a class="scroll-to-top rounded" href="#page-top">
        <i class="fas fa-angle-up"></i>
    </a>

    <!-- Modals -->
    <!-- Delete Confirmation Modal -->
    <div class="modal fade" id="deleteModal" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Konfirmasi Hapus</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <p>Apakah Anda yakin ingin menghapus resume medis untuk pasien <span id="deleteNamaPasien"></span>?</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button>
                    <a href="#" id="confirmDelete" class="btn btn-danger">Hapus</a>
                </div>
            </div>
        </div>
    </div>

    <!-- Delete Verifikasi Confirmation Modal -->
    <div class="modal fade" id="deleteVerifikasiModal" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Konfirmasi Hapus - Menunggu Verifikasi</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <p>Apakah Anda yakin ingin menghapus resume medis untuk pasien <span id="deleteVerifikasiNamaPasien"></span>?</p>
                    <div class="alert alert-warning mt-3">
                        <i class="fas fa-exclamation-triangle mr-2"></i>
                        <strong>Perhatian:</strong> Pasien yang dihapus dari tab "Menunggu Verifikasi" akan dikembalikan ke tab "Pasien Baru".
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button>
                    <a href="#" id="confirmDeleteVerifikasi" class="btn btn-danger">Hapus</a>
                </div>
            </div>
        </div>
    </div>

    <!-- Detail Modal -->
    <div class="modal fade" id="detailModal" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Detail Resume Medis</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body" id="modalContent">
                    <div class="text-center py-4">
                        <i class="fas fa-spinner fa-spin fa-2x text-gray-300"></i>
                        <p class="text-gray-600">Memuat data...</p>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap core JavaScript-->
    <script src="../assets/sb-admin-2/vendor/jquery/jquery.min.js"></script>
    <script src="../assets/sb-admin-2/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>

    <!-- Core plugin JavaScript-->
    <script src="../assets/sb-admin-2/vendor/jquery-easing/jquery.easing.min.js"></script>

    <!-- Custom scripts for all pages-->
    <script src="../assets/sb-admin-2/js/sb-admin-2.min.js"></script>

    <!-- Bootstrap Datepicker JavaScript -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap-datepicker@1.9.0/dist/js/bootstrap-datepicker.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap-datepicker@1.9.0/dist/locales/bootstrap-datepicker.id.min.js"></script>

    <script>
    function toggleOtherKategori(select, type = '') { 
        let otherDiv;
        if (type === 'edit') {
            otherDiv = document.getElementById('otherKategoriEdit');
        } else if (type === 'verifikasi') {
            otherDiv = document.getElementById('otherKategoriVerifikasi');
        } else {
            otherDiv = document.getElementById('otherKategori');
        }
        
        if (select.value === 'OTHER') { 
            otherDiv.style.display = 'block'; 
        } else { 
            otherDiv.style.display = 'none'; 
        } 
    }

    function setDerajadKesehatanValue(fieldId, value) {
        const select = document.getElementById(fieldId);
        if (select) {
            select.value = value;
        }
    }

    function checkFormCompleteness(fieldPrefix) {
        const kesimpulan = $('#' + fieldPrefix + 'Field').val();
        const anjuran = $('#' + fieldPrefix + 'Field').val();
        const kategori = $('#' + fieldPrefix + 'Field').val();
        
        const isComplete = kesimpulan && anjuran && kategori;
        
        if (isComplete) {
            $('#' + fieldPrefix + 'Indicator').removeClass('badge-warning').addClass('badge-success')
                .html('<i class="fas fa-check-circle mr-1"></i>Lengkap');
        } else {
            $('#' + fieldPrefix + 'Indicator').removeClass('badge-success').addClass('badge-warning')
                .html('<i class="fas fa-exclamation-triangle mr-1"></i>Belum Lengkap');
        }
    }

    function setKategoriValue(fieldId, value) {
        const select = document.getElementById(fieldId);
        if (select) {
            select.value = value;
            const event = new Event('change', { bubbles: true });
            select.dispatchEvent(event);
        }
    }

    // Fungsi untuk debounce (mencegah terlalu banyak request)
    function debounce(func, wait) {
        let timeout;
        return function executedFunction(...args) {
            const later = () => {
                clearTimeout(timeout);
                func(...args);
            };
            clearTimeout(timeout);
            timeout = setTimeout(later, wait);
        };
    }

    // Fungsi untuk melakukan pencarian live
    function performLiveSearch(searchType, searchValue) {
        // Ambil parameter filter tanggal
        const tanggalDari = '<?= htmlspecialchars($tanggal_dari) ?>';
        const tanggalSampai = '<?= htmlspecialchars($tanggal_sampai) ?>';
        
        // Build URL dengan parameter
        let url = 'resume_medis.php?';
        
        // Tambahkan parameter tanggal jika ada
        if (tanggalDari) {
            url += 'tanggal_dari=' + encodeURIComponent(tanggalDari) + '&';
        }
        if (tanggalSampai) {
            url += 'tanggal_sampai=' + encodeURIComponent(tanggalSampai) + '&';
        }
        
        // Tambahkan parameter pencarian berdasarkan tab
        switch(searchType) {
            case 'input':
                url += 'search_input=' + encodeURIComponent(searchValue) + '&page_input=1';
                break;
            case 'verifikasi':
                url += 'search_verifikasi=' + encodeURIComponent(searchValue) + '&page_verifikasi=1';
                break;
            case 'hasil':
                url += 'search_hasil=' + encodeURIComponent(searchValue) + '&page_hasil=1';
                break;
        }
        
        // Redirect ke URL dengan parameter pencarian
        window.location.href = url;
    }

    // Fungsi untuk reset pencarian
    function resetSearch(searchType) {
        const tanggalDari = '<?= htmlspecialchars($tanggal_dari) ?>';
        const tanggalSampai = '<?= htmlspecialchars($tanggal_sampai) ?>';
        
        let url = 'resume_medis.php?';
        
        // Tambahkan parameter tanggal jika ada
        if (tanggalDari) {
            url += 'tanggal_dari=' + encodeURIComponent(tanggalDari) + '&';
        }
        if (tanggalSampai) {
            url += 'tanggal_sampai=' + encodeURIComponent(tanggalSampai) + '&';
        }
        
        // Reset parameter pencarian, tetap pertahankan page=1
        switch(searchType) {
            case 'input':
                url += 'page_input=1';
                break;
            case 'verifikasi':
                url += 'page_verifikasi=1';
                break;
            case 'hasil':
                url += 'page_hasil=1';
                break;
        }
        
        window.location.href = url;
    }

    // Fungsi untuk tombol clear
    function addClearButton(searchInput) {
        const clearBtn = $('<button type="button" class="clear-search" title="Hapus pencarian">×</button>');
        
        // Tambahkan tombol clear jika ada teks
        if (searchInput.val()) {
            searchInput.parent().append(clearBtn);
            clearBtn.show();
        }
        
        // Event untuk tombol clear
        clearBtn.on('click', function() {
            searchInput.val('');
            $(this).hide();
            searchInput.focus();
            // Trigger search dengan value kosong
            const searchType = searchInput.attr('id').replace('-live', '').replace('search-', '');
            performLiveSearch(searchType, '');
        });
        
        // Tampilkan/sembunyikan tombol clear berdasarkan input
        searchInput.on('input', function() {
            if ($(this).val()) {
                clearBtn.show();
            } else {
                clearBtn.hide();
            }
        });
    }

    $(document).ready(function() {
        // Initialize Bootstrap Datepicker
        $('.datepicker').datepicker({
            format: 'dd-mm-yyyy',
            language: 'id',
            autoclose: true,
            todayHighlight: true
        });

        // --- FUNGSI GLOBAL UNTUK MEMUAT MENU PEMERIKSAAN ---
        function loadPemeriksaanMenu(registrasiId, noRkmMedis, containerId) {
            const container = $('#' + containerId);
            container.html(`
                <div class="text-center p-4">
                    <div class="spinner-border text-primary" role="status">
                        <span class="sr-only">Loading...</span>
                    </div>
                    <p class="mt-2 mb-0 text-gray-600">Memuat menu pemeriksaan...</p>
                </div>
            `);
            
            $.ajax({
                url: 'api_get_status_pemeriksaan.php', 
                type: 'GET', 
                data: { 
                    registrasi_mcu_id: registrasiId,
                    no_rkm_medis: noRkmMedis
                }, 
                dataType: 'json',
                success: function(data) {
                    if (data.error) { 
                        container.html(`
                            <div class="alert alert-danger text-center">
                                <i class="fas fa-exclamation-triangle mr-2"></i>${data.error}
                            </div>
                        `); 
                        return; 
                    }
                    
                    if (!Array.isArray(data) || data.length === 0) {
                        container.html(`
                            <div class="alert alert-warning text-center">
                                <i class="fas fa-info-circle mr-2"></i>Tidak ada data pemeriksaan tersedia
                            </div>
                        `);
                        return;
                    }
                    
                    const desiredOrder = [
                        'Pemeriksaan fisik',
                        'Laboratorium',
                        'Radiologi',
                        'Spirometri',
                        'EKG',
                        'Audiometri',
                        'Treadmill',
                        'Napfa',
                        'Screening SRQ 20',
                        'Screening SRQ 29',
                        'Kardiovaskular',
                        'Screening Stress Kerja',
                        'Pemeriksaan gigi'
                    ];
                    
                    const sortedData = data.sort((a, b) => {
                        const aIndex = desiredOrder.indexOf(a.nama);
                        const bIndex = desiredOrder.indexOf(b.nama);
                        
                        if (aIndex === -1 && bIndex === -1) return 0;
                        if (aIndex === -1) return 1;
                        if (bIndex === -1) return -1;
                        
                        return aIndex - bIndex;
                    });
                    
                    let menuHtml = '<div class="row">';
                    sortedData.forEach(function(item) {
                        let icon = 'fas fa-file-medical';
                        let link = '#';
                        
                        // Mapping icon berdasarkan kategori
                        if (item.nama === 'Pemeriksaan fisik') {
                            icon = 'fas fa-stethoscope';
                            link = `get_soap.php?registrasi_mcu_id=${registrasiId}&no_rkm_medis=${noRkmMedis}`;
                        } else if (item.nama === 'Laboratorium') {
                            icon = 'fas fa-flask';
                            link = `get_laboratorium.php?no_rekam_medis=${noRkmMedis}`;
                        } else if (item.nama === 'Radiologi') {
                            icon = 'fas fa-x-ray';
                            link = `get_radiologi.php?registrasi_mcu_id=${registrasiId}&no_rkm_medis=${noRkmMedis}`;
                        } else if (item.nama === 'EKG') {
                            icon = 'fas fa-heartbeat';
                            link = `get_ekg.php?registrasi_mcu_id=${registrasiId}&no_rkm_medis=${noRkmMedis}`;
                        } else if (item.nama === 'Spirometri') {
                            icon = 'fas fa-lungs';
                            link = `get_spirometri.php?registrasi_mcu_id=${registrasiId}&no_rkm_medis=${noRkmMedis}`;
                        } else if (item.nama === 'Treadmill') {
                            icon = 'fas fa-running';
                            link = `get_treadmill.php?registrasi_mcu_id=${registrasiId}&no_rkm_medis=${noRkmMedis}`;
                        } else if (item.nama === 'Audiometri') {
                            icon = 'fas fa-assistive-listening-systems';
                            link = `get_audiometri.php?registrasi_mcu_id=${registrasiId}&no_rkm_medis=${noRkmMedis}`;
                        } else if (item.nama === 'Napfa') {
                            icon = 'fas fa-dumbbell';
                            link = `get_napfa.php?registrasi_mcu_id=${registrasiId}&no_rkm_medis=${noRkmMedis}`;
                        } else if (item.nama === 'Screening SRQ 20') {
                            icon = 'fas fa-brain';
                            link = `get_srq20.php?registrasi_mcu_id=${registrasiId}&no_rkm_medis=${noRkmMedis}`;
                        } else if (item.nama === 'Screening SRQ 29') {
                            icon = 'fas fa-brain';
                            link = `get_srq29.php?registrasi_mcu_id=${registrasiId}&no_rkm_medis=${noRkmMedis}`;
                        } else if (item.nama === 'Kardiovaskular') {
                            icon = 'fas fa-heart';
                            link = `get_kardiovaskular.php?registrasi_mcu_id=${registrasiId}&no_rkm_medis=${noRkmMedis}`;
                        } else if (item.nama === 'Screening Stress Kerja') {
                            icon = 'fas fa-tired';
                            link = `get_screening_stress.php?registrasi_mcu_id=${registrasiId}&no_rkm_medis=${noRkmMedis}`;
                        } else if (item.nama === 'Pemeriksaan gigi') {
                            icon = 'fas fa-tooth';
                            link = `get_pemeriksaan_gigi.php?registrasi_mcu_id=${registrasiId}&no_rkm_medis=${noRkmMedis}`;
                        }
                        
                        const cardClass = item.is_done ? 'border-left-success' : 'border-left-warning';
                        const statusBadgeClass = item.is_done ? 'badge-success' : 'badge-warning';
                        const statusIcon = item.is_done ? 'fas fa-check-circle' : 'fas fa-clock';
                        const statusText = item.status || (item.is_done ? 'Tersedia' : 'Belum Tersedia');
                        
                        menuHtml += `
                            <div class="col-xl-3 col-lg-4 col-md-6 mb-4">
                                <div class="card ${cardClass} border-left-0 shadow h-100 py-2 pemeriksaan-card" 
                                     data-href="${link}" 
                                     data-title="${item.nama}" 
                                     data-no-rkm-medis="${noRkmMedis}">
                                    <div class="card-body">
                                        <div class="row no-gutters align-items-center">
                                            <div class="col mr-2">
                                                <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">${item.nama}</div>
                                                <div class="mb-0 font-weight-bold text-gray-800">
                                                    <span class="badge ${statusBadgeClass} status-badge">
                                                        <i class="${statusIcon} mr-1"></i>${statusText}
                                                    </span>
                                                </div>
                                            </div>
                                            <div class="col-auto">
                                                <i class="${icon} fa-2x text-gray-300"></i>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>`;
                    });
                    menuHtml += '</div>'; 
                    container.html(menuHtml);
                },
                error: function(xhr, status, error) { 
                    container.html(`
                        <div class="alert alert-danger text-center">
                            <i class="fas fa-exclamation-triangle mr-2"></i>
                            Gagal memuat data pemeriksaan. Silakan coba lagi.
                        </div>
                    `); 
                }
            });
        }

        // --- EVENT CLICK UNTUK KARTU PEMERIKSAAN ---
        $(document).on('click', '.pemeriksaan-card', function() {
            const href = $(this).data('href');
            const title = $(this).data('title');
            
            if (href === '#') { 
                alert('Link untuk "' + title + '" belum dikonfigurasi.'); 
                return; 
            }
            
            const popup = window.open(href, title, 'width=1000,height=800,scrollbars=yes,resizable=yes');
            if (!popup) { 
                alert('Popup terblokir. Izinkan popup untuk situs ini di browser Anda.'); 
            }
        });

        // --- LOGIKA UNTUK MODE INPUT BARU ---
        <?php if (!$edit_resume_data): ?>
        $('input[name="no_rkm_medis"]').change(function() {
            var selectedRadio = $('input[name="no_rkm_medis"]:checked');
            if (selectedRadio.length > 0) {
                var noRkmMedis = selectedRadio.val(); 
                var namaPasien = selectedRadio.data('nama'); 
                var perusahaan = selectedRadio.data('perusahaan'); 
                var registrasiId = selectedRadio.data('registrasi-id');
                var resumeId = selectedRadio.data('resume-id');
                var isComplete = selectedRadio.data('is-complete');
                
                var kesimpulan = selectedRadio.data('kesimpulan');
                var anjuran = selectedRadio.data('anjuran');
                var kategori = selectedRadio.data('kategori');
                var derajadKesehatan = selectedRadio.data('derajad-kesehatan');
                
                $('#selected_no_rkm_medis').val(noRkmMedis); 
                $('#no_rkm_medis').val(noRkmMedis); 
                $('#nama_pasien').val(namaPasien); 
                $('#perusahaan').val(perusahaan); 
                $('#registrasi_mcu_id').val(registrasiId);
                
                // Set tanggal periksa jika tersedia
                var row = $(this).closest('tr');
                var tanggalPeriksa = row.find('td:eq(4)').text().trim();
                $('#tanggal_periksa').val(tanggalPeriksa);
                
                $('#patientMenuSection').show(); 
                $('#resumeFormSection').show();
                loadPemeriksaanMenu(registrasiId, noRkmMedis, 'pemeriksaanMenuContainer');
                
                $('#statusIndicator').show();
                
                if (resumeId > 0) {
                    $('#kesimpulanField').val(kesimpulan);
                    $('#anjuranField').val(anjuran);
                    setKategoriValue('kategoriField', kategori);
                    setDerajadKesehatanValue('derajadKesehatanField', derajadKesehatan);
                    
                    if (isComplete == 1) {
                        $('#statusIndicator').removeClass('badge-warning').addClass('badge-success')
                            .html('<i class="fas fa-check-circle mr-1"></i>Lengkap');
                    } else {
                        $('#statusIndicator').removeClass('badge-success').addClass('badge-warning')
                            .html('<i class="fas fa-exclamation-triangle mr-1"></i>Belum Lengkap');
                    }
                } else {
                    $('#kesimpulanField').val('');
                    $('#anjuranField').val('');
                    setKategoriValue('kategoriField', '');
                    setDerajadKesehatanValue('derajadKesehatanField', '');
                    checkFormCompleteness('kesimpulan');
                }
            } else { 
                $('#patientMenuSection').hide(); 
                $('#resumeFormSection').hide();
                $('#statusIndicator').hide();
            }
        });
        
        $('#kesimpulanField, #anjuranField, #kategoriField').on('input change', function() {
            checkFormCompleteness('kesimpulan');
        });
        <?php endif; ?>

        // --- LOGIKA UNTUK MODE EDIT ---
        <?php if ($edit_resume_data): ?>
        var registrasiIdEdit = "<?= htmlspecialchars($edit_resume_data['registrasi_mcu_id']) ?>";
        var noRkmMedisEdit = "<?= htmlspecialchars($edit_resume_data['no_rkm_medis']) ?>";
        loadPemeriksaanMenu(registrasiIdEdit, noRkmMedisEdit, 'pemeriksaanMenuContainer');
        <?php endif; ?>

        // --- LOGIKA UNTUK TAB MENUNGGU VERIFIKASI ---
        $('#verifikasi-tab').on('shown.bs.tab', function (e) {
            $('#patientMenuSectionVerifikasi').hide();
            $('#resumeFormSectionVerifikasi').hide();
            $('#statusIndicatorVerifikasi').hide();
        });
        
        // Event listener untuk radio button di tab verifikasi
        $('#verifikasi input[name="no_rkm_medis"]').change(function() {
            var selectedRadio = $('#verifikasi input[name="no_rkm_medis"]:checked');
            if (selectedRadio.length > 0) {
                var noRkmMedis = selectedRadio.val(); 
                var namaPasien = selectedRadio.data('nama'); 
                var perusahaan = selectedRadio.data('perusahaan'); 
                var registrasiId = selectedRadio.data('registrasi-id');
                var resumeId = selectedRadio.data('resume-id');
                var isComplete = selectedRadio.data('is-complete');
                
                var kesimpulan = selectedRadio.data('kesimpulan');
                var anjuran = selectedRadio.data('anjuran');
                var kategori = selectedRadio.data('kategori');
                var derajadKesehatan = selectedRadio.data('derajad-kesehatan');
                
                $('#selected_no_rkm_medis_verifikasi').val(noRkmMedis); 
                $('#no_rkm_medis_verifikasi').val(noRkmMedis); 
                $('#nama_pasien_verifikasi').val(namaPasien); 
                $('#perusahaan_verifikasi').val(perusahaan); 
                $('#registrasi_mcu_id_verifikasi').val(registrasiId);
                
                // Set tanggal periksa jika tersedia
                var row = $(this).closest('tr');
                var tanggalPeriksa = row.find('td:eq(4)').text().trim();
                $('#tanggal_periksa_verifikasi').val(tanggalPeriksa);
                
                $('#patientMenuSectionVerifikasi').show(); 
                $('#resumeFormSectionVerifikasi').show();
                loadPemeriksaanMenu(registrasiId, noRkmMedis, 'pemeriksaanMenuContainerVerifikasi');
                
                $('#statusIndicatorVerifikasi').show();
                
                if (resumeId > 0) {
                    $('#kesimpulanFieldVerifikasi').val(kesimpulan);
                    $('#anjuranFieldVerifikasi').val(anjuran);
                    setKategoriValue('kategoriFieldVerifikasi', kategori);
                    setDerajadKesehatanValue('derajadKesehatanFieldVerifikasi', derajadKesehatan);
                    
                    if (isComplete == 1) {
                        $('#statusIndicatorVerifikasi').removeClass('badge-warning').addClass('badge-success')
                            .html('<i class="fas fa-check-circle mr-1"></i>Lengkap');
                    } else {
                        $('#statusIndicatorVerifikasi').removeClass('badge-success').addClass('badge-warning')
                            .html('<i class="fas fa-exclamation-triangle mr-1"></i>Belum Lengkap');
                    }
                } else {
                    $('#kesimpulanFieldVerifikasi').val('');
                    $('#anjuranFieldVerifikasi').val('');
                    setKategoriValue('kategoriFieldVerifikasi', '');
                    setDerajadKesehatanValue('derajadKesehatanFieldVerifikasi', '');
                    checkFormCompleteness('kesimpulanVerifikasi');
                }
            } else { 
                $('#patientMenuSectionVerifikasi').hide(); 
                $('#resumeFormSectionVerifikasi').hide();
                $('#statusIndicatorVerifikasi').hide();
            }
        });
        
        $('#kesimpulanFieldVerifikasi, #anjuranFieldVerifikasi, #kategoriFieldVerifikasi').on('input change', function() {
            checkFormCompleteness('kesimpulanVerifikasi');
        });
        
        // --- Handler untuk tombol delete di tab hasil ---
        $(document).on('click', '.btn-delete', function(e) {
            e.preventDefault();
            e.stopPropagation();
            
            var id = $(this).data('id'); 
            var nama = $(this).data('nama');
            
            console.log('Delete button clicked:', id, nama);
            
            $('#deleteNamaPasien').text(nama); 
            
            let deleteUrl = '?delete_id=' + id;
            
            // Preserve filter parameters in delete URL
            <?php if(!empty($tanggal_dari)): ?>
            deleteUrl += '&tanggal_dari=' + encodeURIComponent('<?= htmlspecialchars($tanggal_dari) ?>');
            <?php endif; ?>
            <?php if(!empty($tanggal_sampai)): ?>
            deleteUrl += '&tanggal_sampai=' + encodeURIComponent('<?= htmlspecialchars($tanggal_sampai) ?>');
            <?php endif; ?>
            
            $('#confirmDelete').attr('href', deleteUrl); 
            $('#deleteModal').modal('show');
            
            return false;
        });

        // --- Handler untuk tombol delete di tab verifikasi ---
        $(document).on('click', '.btn-delete-verifikasi', function(e) {
            e.preventDefault();
            e.stopPropagation();
            
            var id = $(this).data('id'); 
            var nama = $(this).data('nama');
            
            console.log('Delete verifikasi button clicked:', id, nama);
            
            $('#deleteVerifikasiNamaPasien').text(nama); 
            
            let deleteUrl = '?delete_verifikasi_id=' + id;
            
            // Preserve filter parameters in delete URL
            <?php if(!empty($tanggal_dari)): ?>
            deleteUrl += '&tanggal_dari=' + encodeURIComponent('<?= htmlspecialchars($tanggal_dari) ?>');
            <?php endif; ?>
            <?php if(!empty($tanggal_sampai)): ?>
            deleteUrl += '&tanggal_sampai=' + encodeURIComponent('<?= htmlspecialchars($tanggal_sampai) ?>');
            <?php endif; ?>
            
            $('#confirmDeleteVerifikasi').attr('href', deleteUrl); 
            $('#deleteVerifikasiModal').modal('show');
            
            return false;
        });

        // --- Handler untuk tombol confirm delete verifikasi ---
        $(document).on('click', '#confirmDeleteVerifikasi', function(e) {
            e.preventDefault();
            var href = $(this).attr('href');
            if (href && href !== '#') {
                window.location.href = href;
            }
        });

        // --- Handler untuk tombol confirm delete ---
        $(document).on('click', '#confirmDelete', function(e) {
            e.preventDefault();
            var href = $(this).attr('href');
            if (href && href !== '#') {
                window.location.href = href;
            }
        });

        // --- Handler untuk tombol detail ---
        $(document).on('click', '.btn-detail', function() { 
            var id = $(this).data('id'); 
            $('#detailModal').modal('show'); 
            $.ajax({ 
                url: 'detail_resume.php', 
                type: 'GET', 
                data: {id: id}, 
                success: function(response) { 
                    $('#modalContent').html(response); 
                    $('#printDetailBtn').attr('data-id', id); 
                }, 
                error: function() { 
                    $('#modalContent').html(`
                        <div class="alert alert-danger">
                            <i class="fas fa-exclamation-triangle mr-2"></i>
                            Gagal memuat data detail
                        </div>
                    `); 
                } 
            }); 
        });

        // --- Handler untuk tombol print detail ---
        $(document).on('click', '#printDetailBtn', function() { 
            var id = $(this).data('id'); 
            window.open('cetak_resume.php?id=' + id, '_blank'); 
        });
        
        // --- Handler untuk tab switching ---
        $('a[data-toggle="tab"]').on('shown.bs.tab', function (e) {
            var tabId = $(e.target).attr("href").substring(1);
            
            // Simpan tab aktif ke session via AJAX
            $.ajax({
                url: 'resume_medis.php',
                type: 'POST',
                data: {
                    action: 'set_active_tab',
                    tab: tabId
                }
            });
        });

        // --- LIVE SEARCH IMPLEMENTATION ---
        // Live search untuk tab Form Input
        const searchInput = $('#search-input-live');
        if (searchInput.length) {
            const debouncedSearchInput = debounce(function() {
                const searchValue = searchInput.val();
                performLiveSearch('input', searchValue);
            }, 500); // Delay 500ms
            
            searchInput.on('input', debouncedSearchInput);
            
            // Event untuk tombol reset
            $('#reset-search-input').on('click', function() {
                resetSearch('input');
            });
            
            // Event untuk tekan Enter
            searchInput.on('keypress', function(e) {
                if (e.which === 13) { // Enter key
                    e.preventDefault();
                    const searchValue = searchInput.val();
                    performLiveSearch('input', searchValue);
                }
            });

            // Tambahkan tombol clear
            addClearButton(searchInput);
        }
        
        // Live search untuk tab Menunggu Verifikasi
        const searchVerifikasi = $('#search-verifikasi-live');
        if (searchVerifikasi.length) {
            const debouncedSearchVerifikasi = debounce(function() {
                const searchValue = searchVerifikasi.val();
                performLiveSearch('verifikasi', searchValue);
            }, 500);
            
            searchVerifikasi.on('input', debouncedSearchVerifikasi);
            
            $('#reset-search-verifikasi').on('click', function() {
                resetSearch('verifikasi');
            });
            
            searchVerifikasi.on('keypress', function(e) {
                if (e.which === 13) {
                    e.preventDefault();
                    const searchValue = searchVerifikasi.val();
                    performLiveSearch('verifikasi', searchValue);
                }
            });

            // Tambahkan tombol clear
            addClearButton(searchVerifikasi);
        }
        
        // Live search untuk tab Hasil Resume
        const searchHasil = $('#search-hasil-live');
        if (searchHasil.length) {
            const debouncedSearchHasil = debounce(function() {
                const searchValue = searchHasil.val();
                performLiveSearch('hasil', searchValue);
            }, 500);
            
            searchHasil.on('input', debouncedSearchHasil);
            
            $('#reset-search-hasil').on('click', function() {
                resetSearch('hasil');
            });
            
            searchHasil.on('keypress', function(e) {
                if (e.which === 13) {
                    e.preventDefault();
                    const searchValue = searchHasil.val();
                    performLiveSearch('hasil', searchValue);
                }
            });

            // Tambahkan tombol clear
            addClearButton(searchHasil);
        }
        
        // Set focus ke search box saat tab aktif
        $('a[data-toggle="tab"]').on('shown.bs.tab', function (e) {
            const tabId = $(e.target).attr("href").substring(1);
            
            // Beri fokus pada search box yang sesuai
            setTimeout(function() {
                switch(tabId) {
                    case 'input':
                        $('#search-input-live').focus();
                        break;
                    case 'verifikasi':
                        $('#search-verifikasi-live').focus();
                        break;
                    case 'hasil':
                        $('#search-hasil-live').focus();
                        break;
                }
            }, 100);
        });
        
        // Beri fokus pada search box tab yang aktif saat halaman dimuat
        $(document).ready(function() {
            setTimeout(function() {
                const activeTab = '<?= $_SESSION['active_resume_tab'] ?? 'input' ?>';
                switch(activeTab) {
                    case 'input':
                        $('#search-input-live').focus();
                        break;
                    case 'verifikasi':
                        $('#search-verifikasi-live').focus();
                        break;
                    case 'hasil':
                        $('#search-hasil-live').focus();
                        break;
                }
            }, 300);
        });
    });
    </script>
</body>
</html>
