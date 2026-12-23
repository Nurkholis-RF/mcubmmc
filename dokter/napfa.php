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
require_once __DIR__ . '/../includes/napfa_scoring.php';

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

$jabatan_dokter = strtolower(trim((string)($dokter_data['jabatan'] ?? '')));
$is_occupational_specialist = strpos($jabatan_dokter, 'spesialis') !== false
    && strpos($jabatan_dokter, 'okupasi') !== false;

if (isset($_GET['delete_id'])) {
    http_response_code(403);
    exit('Penghapusan hasil NAPFA hanya dapat dilakukan oleh petugas.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_recommendation'])) {
    if (!$is_occupational_specialist) {
        http_response_code(403);
        exit('Hanya dokter spesialis okupasi yang dapat mengisi rekomendasi NAPFA.');
    }

    $recommendation_id = filter_var($_POST['recommendation_id'] ?? null, FILTER_VALIDATE_INT);
    $recommendation = trim((string)($_POST['rekomendasi'] ?? ''));
    $preview_reviewed = ($_POST['preview_reviewed'] ?? '') === '1';
    if (!$recommendation_id || $recommendation === '') {
        $_SESSION['error_message'] = 'Pilih hasil NAPFA yang valid dan isi rekomendasi.';
    } elseif (!$preview_reviewed) {
        $_SESSION['error_message'] = 'Tinjau seluruh hasil pemeriksaan NAPFA sebelum menyimpan rekomendasi.';
    } else {
        try {
            $record_stmt = $koneksi->prepare("
                SELECT sit_up, sit_reach, push_up, broad_jump, shuttle_run, run_walk_time,
                       sit_up_keterangan, sit_reach_keterangan, push_up_keterangan,
                       broad_jump_keterangan, shuttle_run_keterangan, run_walk_keterangan
                FROM napfa_results
                WHERE id = ?
                LIMIT 1
            ");
            if (!$record_stmt) {
                throw new Exception('Gagal menyiapkan pemeriksaan hasil NAPFA.');
            }
            $record_stmt->bind_param('i', $recommendation_id);
            if (!$record_stmt->execute()) {
                throw new Exception('Gagal memeriksa hasil NAPFA.');
            }
            $record = $record_stmt->get_result()->fetch_assoc();
            $record_stmt->close();

            if (!$record) {
                $_SESSION['error_message'] = 'Hasil NAPFA tidak ditemukan.';
            } elseif (!napfaHasTestEntries($record)) {
                $_SESSION['error_message'] = 'Hasil pemeriksaan NAPFA belum diinput oleh petugas.';
            } else {
                $update_stmt = $koneksi->prepare("UPDATE napfa_results SET rekomendasi = ?, dokter_rekomendasi = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
                if (!$update_stmt) {
                    throw new Exception('Gagal menyiapkan penyimpanan rekomendasi.');
                }
                $update_stmt->bind_param('ssi', $recommendation, $valid_dokter_nik, $recommendation_id);
                if (!$update_stmt->execute()) {
                    throw new Exception('Gagal menyimpan rekomendasi NAPFA.');
                }
                $update_stmt->close();
                $_SESSION['success_message'] = 'Rekomendasi NAPFA berhasil disimpan.';
                $_SESSION['show_results_tab'] = true;
            }
        } catch (Exception $e) {
            error_log('NAPFA recommendation update failed: ' . $e->getMessage());
            $_SESSION['error_message'] = 'Rekomendasi NAPFA gagal disimpan. Silakan coba kembali.';
        }
    }

    header('Location: napfa.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['submit_hasil']) || isset($_POST['submit_edit']))) {
    http_response_code(403);
    exit('Input dan perubahan hasil NAPFA hanya dapat dilakukan oleh petugas.');
}

// Handle delete action
if (isset($_GET['delete_id'])) {
    $delete_id = $_GET['delete_id'];
    
    try {
        $sql = "DELETE FROM napfa_results WHERE id = " . intval($delete_id);
        if ($koneksi->query($sql)) {
            $_SESSION['success_message'] = 'Data hasil NAPFA berhasil dihapus';
            header("Location: ".$_SERVER['PHP_SELF']);
            exit;
        } else {
            throw new Exception("Error deleting record: " . $koneksi->error);
        }
    } catch (Exception $e) {
        $_SESSION['error_message'] = $e->getMessage();
    }
}

// Handle form submission for editing NAPFA result
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_edit'])) {
    $edit_id = intval($_POST['edit_id']);
    $no_rkm_medis = $koneksi->real_escape_string($_POST['no_rkm_medis'] ?? '');
    $tanggal_test = $koneksi->real_escape_string($_POST['tanggal_test'] ?? '');
    $tinggi_badan = floatval($_POST['tinggi_badan'] ?? 0);
    $berat_badan = floatval($_POST['berat_badan'] ?? 0);
    $imt = floatval($_POST['imt'] ?? 0); // Ambil nilai IMT dari form
    $lingkar_perut = floatval($_POST['lingkar_perut'] ?? 0);
    $dokter_pemeriksa = $koneksi->real_escape_string($_POST['dokter_pemeriksa'] ?? '');
    
    // Test results
    $sit_up = intval($_POST['sit_up'] ?? 0);
    $sit_up_score = intval($_POST['sit_up_score'] ?? 0);
    $sit_up_keterangan = $koneksi->real_escape_string($_POST['sit_up_keterangan'] ?? '');
    
    $sit_reach = floatval($_POST['sit_reach'] ?? 0);
    $sit_reach_score = intval($_POST['sit_reach_score'] ?? 0);
    $sit_reach_keterangan = $koneksi->real_escape_string($_POST['sit_reach_keterangan'] ?? '');
    
    $push_up = intval($_POST['push_up'] ?? 0);
    $push_up_score = intval($_POST['push_up_score'] ?? 0);
    $push_up_keterangan = $koneksi->real_escape_string($_POST['push_up_keterangan'] ?? '');
    
    $broad_jump = floatval($_POST['broad_jump'] ?? 0);
    $broad_jump_score = intval($_POST['broad_jump_score'] ?? 0);
    $broad_jump_keterangan = $koneksi->real_escape_string($_POST['broad_jump_keterangan'] ?? '');
    
    $shuttle_run = floatval($_POST['shuttle_run'] ?? 0);
    $shuttle_run_score = intval($_POST['shuttle_run_score'] ?? 0);
    $shuttle_run_keterangan = $koneksi->real_escape_string($_POST['shuttle_run_keterangan'] ?? '');
    
    $run_walk_time = $koneksi->real_escape_string($_POST['run_walk_time'] ?? '');
    $run_walk_score = intval($_POST['run_walk_score'] ?? 0);
    $run_walk_keterangan = $koneksi->real_escape_string($_POST['run_walk_keterangan'] ?? '');
    
    try {
        $submission = napfaBuildSubmission($koneksi, $_POST);
        $recommendation_text = trim((string)$submission['rekomendasi']);
        $recommendation_author = $recommendation_text !== ''
            ? "'" . $koneksi->real_escape_string($valid_dokter_nik) . "'"
            : 'NULL';
        $recommendation_update = $is_occupational_specialist && array_key_exists('rekomendasi', $_POST)
            ? ", rekomendasi = '" . $koneksi->real_escape_string($recommendation_text) . "', dokter_rekomendasi = $recommendation_author"
            : '';
        $sit_up = $submission['sit_up'];
        $sit_up_score = $submission['sit_up_score'];
        $sit_up_keterangan = $submission['sit_up_keterangan'];
        $sit_reach = $submission['sit_reach'];
        $sit_reach_score = $submission['sit_reach_score'];
        $sit_reach_keterangan = $submission['sit_reach_keterangan'];
        $push_up = $submission['push_up'];
        $push_up_score = $submission['push_up_score'];
        $push_up_keterangan = $submission['push_up_keterangan'];
        $broad_jump = $submission['broad_jump'];
        $broad_jump_score = $submission['broad_jump_score'];
        $broad_jump_keterangan = $submission['broad_jump_keterangan'];
        $shuttle_run = $submission['shuttle_run'];
        $shuttle_run_score = $submission['shuttle_run_score'];
        $shuttle_run_keterangan = $submission['shuttle_run_keterangan'];
        $run_walk_time = $submission['run_walk_time'];
        $run_walk_score = $submission['run_walk_score'];
        $run_walk_keterangan = $submission['run_walk_keterangan'];
        $total_score = $submission['total_score'];
        $kategori = $submission['kategori'];

        $sql = "UPDATE napfa_results SET
                no_rkm_medis = '$no_rkm_medis',
                tanggal_test = '$tanggal_test',
                tinggi_badan = $tinggi_badan,
                berat_badan = $berat_badan,
                imt = $imt,
                lingkar_perut = $lingkar_perut,
                dokter_pemeriksa = '$dokter_pemeriksa',
                sit_up = $sit_up,
                sit_up_score = $sit_up_score,
                sit_up_keterangan = '$sit_up_keterangan',
                sit_reach = $sit_reach,
                sit_reach_score = $sit_reach_score,
                sit_reach_keterangan = '$sit_reach_keterangan',
                push_up = $push_up,
                push_up_score = $push_up_score,
                push_up_keterangan = '$push_up_keterangan',
                broad_jump = $broad_jump,
                broad_jump_score = $broad_jump_score,
                broad_jump_keterangan = '$broad_jump_keterangan',
                shuttle_run = $shuttle_run,
                shuttle_run_score = $shuttle_run_score,
                shuttle_run_keterangan = '$shuttle_run_keterangan',
                run_walk_time = '$run_walk_time',
                run_walk_score = $run_walk_score,
                run_walk_keterangan = '$run_walk_keterangan',
                total_score = $total_score,
                kategori = '$kategori'$recommendation_update,
                updated_at = CURRENT_TIMESTAMP
                WHERE id = $edit_id";
        
        if ($koneksi->query($sql)) {
            $_SESSION['success_message'] = 'Hasil NAPFA berhasil diperbarui';
            $_SESSION['show_results_tab'] = true;
            header("Location: ".$_SERVER['PHP_SELF']);
            exit;
        } else {
            throw new Exception("Error updating result: " . $koneksi->error);
        }
    } catch (Exception $e) {
        $_SESSION['error_message'] = $e->getMessage();
    }
}

// Handle form submission for new NAPFA results
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_hasil'])) {
    $no_rkm_medis = $koneksi->real_escape_string($_POST['no_rkm_medis'] ?? '');
    $tanggal_test = $koneksi->real_escape_string($_POST['tanggal_test'] ?? date('Y-m-d'));
    $tinggi_badan = floatval($_POST['tinggi_badan'] ?? 0);
    $berat_badan = floatval($_POST['berat_badan'] ?? 0);
    $imt = floatval($_POST['imt'] ?? 0); // Ambil nilai IMT dari form
    $lingkar_perut = floatval($_POST['lingkar_perut'] ?? 0);
    $dokter_pemeriksa = $koneksi->real_escape_string($_POST['dokter_pemeriksa'] ?? '');
    
    // Test results
    $sit_up = intval($_POST['sit_up'] ?? 0);
    $sit_up_score = intval($_POST['sit_up_score'] ?? 0);
    $sit_up_keterangan = $koneksi->real_escape_string($_POST['sit_up_keterangan'] ?? '');
    
    $sit_reach = floatval($_POST['sit_reach'] ?? 0);
    $sit_reach_score = intval($_POST['sit_reach_score'] ?? 0);
    $sit_reach_keterangan = $koneksi->real_escape_string($_POST['sit_reach_keterangan'] ?? '');
    
    $push_up = intval($_POST['push_up'] ?? 0);
    $push_up_score = intval($_POST['push_up_score'] ?? 0);
    $push_up_keterangan = $koneksi->real_escape_string($_POST['push_up_keterangan'] ?? '');
    
    $broad_jump = floatval($_POST['broad_jump'] ?? 0);
    $broad_jump_score = intval($_POST['broad_jump_score'] ?? 0);
    $broad_jump_keterangan = $koneksi->real_escape_string($_POST['broad_jump_keterangan'] ?? '');
    
    $shuttle_run = floatval($_POST['shuttle_run'] ?? 0);
    $shuttle_run_score = intval($_POST['shuttle_run_score'] ?? 0);
    $shuttle_run_keterangan = $koneksi->real_escape_string($_POST['shuttle_run_keterangan'] ?? '');
    
    $run_walk_time = $koneksi->real_escape_string($_POST['run_walk_time'] ?? '');
    $run_walk_score = intval($_POST['run_walk_score'] ?? 0);
    $run_walk_keterangan = $koneksi->real_escape_string($_POST['run_walk_keterangan'] ?? '');
    
    try {
        $submission = napfaBuildSubmission($koneksi, $_POST);
        $rekomendasi = $is_occupational_specialist
            ? $koneksi->real_escape_string($submission['rekomendasi'])
            : '';
        $recommendation_author = trim((string)$rekomendasi) !== ''
            ? "'" . $koneksi->real_escape_string($valid_dokter_nik) . "'"
            : 'NULL';
        $sit_up = $submission['sit_up'];
        $sit_up_score = $submission['sit_up_score'];
        $sit_up_keterangan = $submission['sit_up_keterangan'];
        $sit_reach = $submission['sit_reach'];
        $sit_reach_score = $submission['sit_reach_score'];
        $sit_reach_keterangan = $submission['sit_reach_keterangan'];
        $push_up = $submission['push_up'];
        $push_up_score = $submission['push_up_score'];
        $push_up_keterangan = $submission['push_up_keterangan'];
        $broad_jump = $submission['broad_jump'];
        $broad_jump_score = $submission['broad_jump_score'];
        $broad_jump_keterangan = $submission['broad_jump_keterangan'];
        $shuttle_run = $submission['shuttle_run'];
        $shuttle_run_score = $submission['shuttle_run_score'];
        $shuttle_run_keterangan = $submission['shuttle_run_keterangan'];
        $run_walk_time = $submission['run_walk_time'];
        $run_walk_score = $submission['run_walk_score'];
        $run_walk_keterangan = $submission['run_walk_keterangan'];
        $total_score = $submission['total_score'];
        $kategori = $submission['kategori'];

        $registrasi_mcu_id = $submission['registrasi_mcu_id'];
        
        $sql = "INSERT INTO napfa_results 
            (no_rkm_medis, registrasi_mcu_id, tanggal_test, tinggi_badan, berat_badan, 
             imt, lingkar_perut, dokter_pemeriksa,
             sit_up, sit_up_score, sit_up_keterangan,
             sit_reach, sit_reach_score, sit_reach_keterangan,
             push_up, push_up_score, push_up_keterangan,
             broad_jump, broad_jump_score, broad_jump_keterangan,
             shuttle_run, shuttle_run_score, shuttle_run_keterangan,
             run_walk_time, run_walk_score, run_walk_keterangan,
             total_score, kategori, rekomendasi, dokter_rekomendasi)
            VALUES (
                '$no_rkm_medis',
                $registrasi_mcu_id,
                '$tanggal_test',
                $tinggi_badan,
                $berat_badan,
                $imt,
                $lingkar_perut,
                '$dokter_pemeriksa',
                $sit_up,
                $sit_up_score,
                '$sit_up_keterangan',
                $sit_reach,
                $sit_reach_score,
                '$sit_reach_keterangan',
                $push_up,
                $push_up_score,
                '$push_up_keterangan',
                $broad_jump,
                $broad_jump_score,
                '$broad_jump_keterangan',
                $shuttle_run,
                $shuttle_run_score,
                '$shuttle_run_keterangan',
                '$run_walk_time',
                $run_walk_score,
                '$run_walk_keterangan',
                $total_score,
                '$kategori',
                '$rekomendasi',
                $recommendation_author
            )";
        
        if ($koneksi->query($sql)) {
            $_SESSION['success_message'] = 'Hasil NAPFA berhasil disimpan';
            $_SESSION['show_results_tab'] = true;
            header("Location: ".$_SERVER['PHP_SELF']);
            exit;
        } else {
            throw new Exception("Error saving result: " . $koneksi->error);
        }
    } catch (Exception $e) {
        $_SESSION['error_message'] = $e->getMessage();
    }
}

// Display success message if exists
if (isset($_SESSION['success_message'])) {
    $notif = '<div class="alert alert-success alert-dismissible fade show" role="alert">'.$_SESSION['success_message'].'<button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button></div>';
    unset($_SESSION['success_message']);
}

// Display error message if exists
if (isset($_SESSION['error_message'])) {
    $notif .= '<div class="alert alert-danger alert-dismissible fade show" role="alert">'.$_SESSION['error_message'].'<button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button></div>';
    unset($_SESSION['error_message']);
}

$raw_filter_start = isset($_GET['tanggal_mulai']) && is_string($_GET['tanggal_mulai'])
    ? trim($_GET['tanggal_mulai'])
    : '';
$raw_filter_end = isset($_GET['tanggal_selesai']) && is_string($_GET['tanggal_selesai'])
    ? trim($_GET['tanggal_selesai'])
    : '';
$filter_start = '';
$filter_end = '';
foreach ([
    'tanggal_mulai' => [$raw_filter_start, 'Tanggal mulai'],
    'tanggal_selesai' => [$raw_filter_end, 'Tanggal selesai']
] as $filter_name => $filter_values) {
    $raw_date = $filter_values[0];
    if ($raw_date === '') {
        continue;
    }
    $parsed_date = DateTime::createFromFormat('!Y-m-d', $raw_date);
    if (!$parsed_date || $parsed_date->format('Y-m-d') !== $raw_date) {
        $notif .= '<div class="alert alert-warning">Format ' . $filter_values[1] . ' tidak valid.</div>';
        continue;
    }
    if ($filter_name === 'tanggal_mulai') {
        $filter_start = $raw_date;
    } else {
        $filter_end = $raw_date;
    }
}
if ($filter_start !== '' && $filter_end !== '' && $filter_start > $filter_end) {
    $notif .= '<div class="alert alert-warning">Rentang tanggal tidak valid: tanggal mulai setelah tanggal selesai.</div>';
    $filter_start = '';
    $filter_end = '';
}

$filter_name = isset($_GET['nama']) && is_string($_GET['nama'])
    ? substr(trim($_GET['nama']), 0, 100)
    : '';
$filter_company = isset($_GET['perusahaan']) && is_string($_GET['perusahaan'])
    ? substr(trim($_GET['perusahaan']), 0, 100)
    : '';
$filter_medical_record = isset($_GET['no_rkm_medis']) && is_string($_GET['no_rkm_medis'])
    ? substr(trim($_GET['no_rkm_medis']), 0, 30)
    : '';

$requested_tab = isset($_GET['tab']) && is_string($_GET['tab']) ? $_GET['tab'] : '';
$active_tab = in_array($requested_tab, ['pemeriksaan', 'menunggu', 'selesai'], true)
    ? $requested_tab
    : (isset($_SESSION['show_results_tab']) ? 'selesai' : 'menunggu');

$hasil_napfa = [];
$hasil_napfa_menunggu = [];
$hasil_napfa_selesai = [];
try {
    $stmt = $koneksi->prepare("
        SELECT n.*, p.nm_pasien, p.umur, p.tgl_lahir, p.jk,
               IFNULL(pr.nama_perusahaan, 'Mandiri') AS perusahaan
        FROM napfa_results n
        JOIN pasien p ON n.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN registrasi_mcu rm ON n.registrasi_mcu_id = rm.id
        LEFT JOIN perusahaan pr ON rm.kode_perusahaan = pr.kode_perusahaan
        WHERE (? = '' OR n.tanggal_test >= ?)
          AND (? = '' OR n.tanggal_test <= ?)
          AND (? = '' OR p.nm_pasien LIKE ?)
          AND (? = '' OR IFNULL(pr.nama_perusahaan, 'Mandiri') LIKE ?)
          AND (? = '' OR n.no_rkm_medis LIKE ?)
        ORDER BY n.tanggal_test DESC
    ");
    if (!$stmt) {
        throw new Exception('Gagal menyiapkan pencarian hasil NAPFA.');
    }
    $name_like = '%' . $filter_name . '%';
    $company_like = '%' . $filter_company . '%';
    $medical_record_like = '%' . $filter_medical_record . '%';
    $stmt->bind_param(
        'ssssssssss',
        $filter_start,
        $filter_start,
        $filter_end,
        $filter_end,
        $filter_name,
        $name_like,
        $filter_company,
        $company_like,
        $filter_medical_record,
        $medical_record_like
    );
    if (!$stmt->execute()) {
        throw new Exception('Gagal mengambil hasil NAPFA.');
    }
    $result = $stmt->get_result();
    if ($result) {
        $hasil_napfa = $result->fetch_all(MYSQLI_ASSOC);
        foreach ($hasil_napfa as &$napfaRow) {
            $napfaSummary = napfaBuildReportResults($napfaRow);
            $napfaRow['display_total_score'] = $napfaSummary['complete'] ? $napfaSummary['total'] : '—';
            $napfaRow['display_category'] = $napfaSummary['category'];
        }
        unset($napfaRow);
        $hasil_napfa_menunggu = array_values(array_filter($hasil_napfa, function ($row) {
            return napfaHasTestEntries($row) && trim((string)($row['rekomendasi'] ?? '')) === '';
        }));
        $hasil_napfa_selesai = array_values(array_filter($hasil_napfa, function ($row) {
            return napfaHasTestEntries($row) && trim((string)($row['rekomendasi'] ?? '')) !== '';
        }));
    }
    $stmt->close();
} catch (Exception $e) {
    $notif .= '<div class="alert alert-danger">Error fetching results: ' . $e->getMessage() . '</div>';
}

// Get NAPFA registrations that have not been tested yet.
$pasien_list = [];
try {
    $pending_exam_stmt = $koneksi->prepare("
        SELECT DISTINCT r.id as registrasi_id, r.no_rkm_medis, p.nm_pasien, p.umur, p.jk, p.tgl_lahir,
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan,
        r.paket_id, r.tindakan_ids, r.tanggal
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE (
            r.paket_id IN (
                SELECT DISTINCT pd.paket_id 
                FROM paket_detail pd
                JOIN tindakan t ON pd.tindakan_id = t.id
                WHERE t.kategori = 'NAPFA'
            )
            OR
            EXISTS (
                SELECT 1 FROM tindakan t
                WHERE FIND_IN_SET(t.id, r.tindakan_ids)
                AND t.kategori = 'NAPFA'
            )
        )
        AND NOT EXISTS (
            SELECT 1 FROM napfa_results nr
            WHERE nr.no_rkm_medis = r.no_rkm_medis
            AND nr.tanggal_test >= r.tanggal
            AND (
                COALESCE(nr.sit_up, 0) > 0
                OR COALESCE(nr.sit_reach, 0) > 0
                OR COALESCE(nr.push_up, 0) > 0
                OR COALESCE(nr.broad_jump, 0) > 0
                OR COALESCE(nr.shuttle_run, 0) > 0
                OR COALESCE(TRIM(nr.run_walk_time), '') <> ''
                OR COALESCE(TRIM(nr.sit_up_keterangan), '') <> ''
                OR COALESCE(TRIM(nr.sit_reach_keterangan), '') <> ''
                OR COALESCE(TRIM(nr.push_up_keterangan), '') <> ''
                OR COALESCE(TRIM(nr.broad_jump_keterangan), '') <> ''
                OR COALESCE(TRIM(nr.shuttle_run_keterangan), '') <> ''
                OR COALESCE(TRIM(nr.run_walk_keterangan), '') <> ''
            )
        )
        AND (? = '' OR r.tanggal >= ?)
        AND (? = '' OR r.tanggal <= ?)
        AND (? = '' OR p.nm_pasien LIKE ?)
        AND (? = '' OR IFNULL(pr.nama_perusahaan, 'Mandiri') LIKE ?)
        AND (? = '' OR r.no_rkm_medis LIKE ?)
        ORDER BY r.tanggal DESC
    ");
    if (!$pending_exam_stmt) {
        throw new Exception('Gagal menyiapkan daftar pasien yang menunggu pemeriksaan.');
    }
    $name_like = '%' . $filter_name . '%';
    $company_like = '%' . $filter_company . '%';
    $medical_record_like = '%' . $filter_medical_record . '%';
    $pending_exam_stmt->bind_param(
        'ssssssssss',
        $filter_start,
        $filter_start,
        $filter_end,
        $filter_end,
        $filter_name,
        $name_like,
        $filter_company,
        $company_like,
        $filter_medical_record,
        $medical_record_like
    );
    if (!$pending_exam_stmt->execute()) {
        throw new Exception('Gagal mengambil daftar pasien yang menunggu pemeriksaan.');
    }
    $pasien_list = $pending_exam_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $pending_exam_stmt->close();
} catch (Exception $e) {
    $notif .= '<div class="alert alert-danger">Gagal memuat pasien yang menunggu pemeriksaan NAPFA: ' . htmlspecialchars($e->getMessage()) . '</div>';
}

// Get doctor list - TAMPILKAN NAMA DOKTER TAPI SIMPAN NIK
 $dokter_list = [];
try {
    $result_dokter = $koneksi->query("SELECT nik, nama, sip FROM dokter ORDER BY nama");
    if ($result_dokter) {
        $dokter_list = $result_dokter->fetch_all(MYSQLI_ASSOC);
    }
} catch (Exception $e) {
    // Handle error silently
}

include 'header_dokter.php';
include 'sidebar_dokter.php';
include 'navbar_dokter.php';
$koneksi->close();
?>

<!-- Begin Page Content -->
<div class="container-fluid">
    <!-- Page Heading -->
    <h1 class="h3 mb-4 text-gray-800"><i class="fas fa-running mr-2"></i>Verifikasi Hasil NAPFA</h1>
    
    <?= $notif ?>

    <div class="alert alert-info" role="note">
        <i class="fas fa-info-circle mr-2"></i>
        Untuk meninjau hasil NAPFA serta mengisi atau memperbarui rekomendasi, klik nama pasien pada tab Menunggu Rekomendasi atau Selesai.
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><i class="fas fa-filter mr-2"></i>Filter Hasil NAPFA</h6>
        </div>
        <div class="card-body">
            <form method="get" id="napfaFilterForm">
                <input type="hidden" name="tab" id="napfaActiveTab" value="<?= htmlspecialchars($active_tab) ?>">
                <div class="form-row align-items-end">
                    <div class="form-group col-md-4 col-lg-2">
                        <label for="tanggal_mulai">Tanggal mulai</label>
                        <input type="date" name="tanggal_mulai" id="tanggal_mulai" class="form-control" value="<?= htmlspecialchars($filter_start) ?>">
                    </div>
                    <div class="form-group col-md-4 col-lg-2">
                        <label for="tanggal_selesai">Tanggal selesai</label>
                        <input type="date" name="tanggal_selesai" id="tanggal_selesai" class="form-control" value="<?= htmlspecialchars($filter_end) ?>">
                    </div>
                    <div class="form-group col-md-4 col-lg-2">
                        <label for="filter_nama">Nama pasien</label>
                        <input type="search" name="nama" id="filter_nama" class="form-control" value="<?= htmlspecialchars($filter_name) ?>" placeholder="Cari nama">
                    </div>
                    <div class="form-group col-md-4 col-lg-2">
                        <label for="filter_perusahaan">Perusahaan</label>
                        <input type="search" name="perusahaan" id="filter_perusahaan" class="form-control" value="<?= htmlspecialchars($filter_company) ?>" placeholder="Cari perusahaan">
                    </div>
                    <div class="form-group col-md-4 col-lg-2">
                        <label for="filter_no_rkm_medis">No. RM</label>
                        <input type="search" name="no_rkm_medis" id="filter_no_rkm_medis" class="form-control" value="<?= htmlspecialchars($filter_medical_record) ?>" placeholder="Cari No. RM">
                    </div>
                    <div class="form-group col-md-4 col-lg-2 d-flex">
                        <button type="submit" class="btn btn-primary mr-2">
                            <i class="fas fa-search mr-1"></i> Cari
                        </button>
                        <a href="napfa.php" class="btn btn-outline-secondary">Reset</a>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <?php if (false): ?>
    <div class="card shadow mb-4 main-filter-card">
        <div class="card-body">
            <form id="mainFilterForm" method="GET" class="form-inline">
                <div class="form-group mr-3">
                    <label for="tanggal_mulai" class="mr-2 font-weight-bold">Dari:</label>
                    <input type="date" name="tanggal_mulai" class="form-control" value="<?= htmlspecialchars($tanggal_mulai) ?>">
                </div>
                <div class="form-group mr-3">
                    <label for="tanggal_selesai" class="mr-2 font-weight-bold">Sampai:</label>
                    <input type="date" name="tanggal_selesai" class="form-control" value="<?= htmlspecialchars($tanggal_selesai) ?>">
                </div>
                <div class="form-group mr-3">
                    <label for="perusahaan" class="mr-2 font-weight-bold">Perusahaan:</label>
                    <input type="text" name="perusahaan" class="form-control" value="<?= htmlspecialchars($perusahaan_filter) ?>">
                </div>
                <div class="form-group mr-3">
                    <label for="nama" class="mr-2 font-weight-bold">Nama:</label>
                    <input type="text" name="nama" class="form-control" value="<?= htmlspecialchars($nama_filter) ?>">
                </div>
                <button type="submit" class="btn btn-primary"><i class="fas fa-filter mr-1"></i> Tampilkan Data</button>
                <a href="napfa.php" class="btn btn-secondary ml-2"><i class="fas fa-times mr-1"></i> Reset</a>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <ul class="nav nav-tabs mb-4" id="myTab" role="tablist">
        <li class="nav-item">
            <a class="nav-link <?= $active_tab === 'pemeriksaan' ? 'active' : '' ?>" id="pemeriksaan-tab" data-toggle="tab" href="#pemeriksaan" role="tab">
                <i class="fas fa-user-clock mr-1"></i> Menunggu Pemeriksaan
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $active_tab === 'menunggu' ? 'active' : '' ?>" id="menunggu-tab" data-toggle="tab" href="#menunggu" role="tab">
                <i class="fas fa-clipboard-check mr-1"></i> Menunggu Rekomendasi
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $active_tab === 'selesai' ? 'active' : '' ?>" id="selesai-tab" data-toggle="tab" href="#selesai" role="tab">
                <i class="fas fa-check-circle mr-1"></i> Selesai
            </a>
        </li>
    </ul>

    <div class="tab-content" id="myTabContent">
        <div class="tab-pane fade <?= $active_tab === 'pemeriksaan' ? 'show active' : '' ?>" id="pemeriksaan" role="tabpanel">
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Pasien Menunggu Pemeriksaan NAPFA</h6>
                </div>
                <div class="card-body">
                    <?php if (empty($pasien_list)): ?>
                        <div class="alert alert-success mb-0">Tidak ada pasien yang menunggu pemeriksaan NAPFA.</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-bordered" id="examPendingTable">
                                <thead>
                                    <tr>
                                        <th>No</th>
                                        <th>Tanggal Daftar</th>
                                        <th>No. RM</th>
                                        <th>Nama Pasien</th>
                                        <th>Perusahaan</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($pasien_list as $i => $patient): ?>
                                        <tr>
                                            <td><?= $i + 1 ?></td>
                                            <td><?= !empty($patient['tanggal']) ? date('d-m-Y', strtotime($patient['tanggal'])) : 'N/A' ?></td>
                                            <td><?= htmlspecialchars($patient['no_rkm_medis']) ?></td>
                                            <td>
                                                <button type="button" class="btn btn-link p-0 text-left patient-napfa-pending-exam"
                                                        data-patient-name="<?= htmlspecialchars($patient['nm_pasien'], ENT_QUOTES, 'UTF-8') ?>"
                                                        data-medical-record="<?= htmlspecialchars($patient['no_rkm_medis'], ENT_QUOTES, 'UTF-8') ?>"
                                                        data-company="<?= htmlspecialchars($patient['perusahaan'] ?? '-', ENT_QUOTES, 'UTF-8') ?>"
                                                        data-registration-date="<?= htmlspecialchars(!empty($patient['tanggal']) ? date('d-m-Y', strtotime($patient['tanggal'])) : 'N/A', ENT_QUOTES, 'UTF-8') ?>">
                                                    <?= htmlspecialchars($patient['nm_pasien']) ?>
                                                </button>
                                            </td>
                                            <td class="company-column"><?= htmlspecialchars($patient['perusahaan'] ?? '-') ?></td>
                                            <td><span class="badge badge-warning">Belum diperiksa</span></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <?php if (false): ?>
        <div class="tab-pane fade <?= !isset($_SESSION['show_results_tab']) ? 'show active' : '' ?>" id="input" role="tabpanel">
            <form method="post" id="napfaForm" class="napfa-form-context">
                <div class="card shadow mb-4">
                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold text-primary">
                            <i class="fas fa-user mr-1"></i> Pilih Pasien
                        </h6>
                    </div>
                    <div class="card-body">
                        <?php if (empty($pasien_list)): ?>
                            <div class="alert alert-success">
                                <i class="fas fa-check-circle mr-2"></i>
                                Tidak ada pasien yang membutuhkan input hasil NAPFA
                            </div>
                        <?php else: ?>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle mr-2"></i>
                                Ditemukan <strong><?= count($pasien_list) ?> pasien</strong> dengan permintaan NAPFA yang belum diproses
                            </div>
                            <div class="table-responsive">
                                <table class="table table-bordered">
                                    <thead>
                                        <tr>
                                            <th>Pilih</th>
                                            <th>No. RM</th>
                                            <th>Nama Pasien</th>
                                            <th>Perusahaan</th>
                                            <th>Tanggal Daftar</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($pasien_list as $p): ?>
                                        <tr class="patient-selection">
                                            <td class="text-center">
                                                <input type="radio" name="no_rkm_medis" value="<?= $p['no_rkm_medis'] ?>" required
                                                    data-registrasi-id="<?= $p['registrasi_id'] ?>"
                                                    data-nama="<?= htmlspecialchars($p['nm_pasien']) ?>"
                                                    data-perusahaan="<?= htmlspecialchars($p['perusahaan']) ?>"
                                                    data-age="<?= (int)$p['umur'] ?>"
                                                    data-birth="<?= htmlspecialchars($p['tgl_lahir']) ?>"
                                                    data-sex="<?= htmlspecialchars($p['jk']) ?>">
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
                        <?php endif; ?>
                    </div>
                </div>

                <?php if (!empty($pasien_list)): ?>
                <div class="card shadow mb-4">
                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold text-primary">
                            <i class="fas fa-running mr-1"></i> Form Tes NAPFA
                        </h6>
                    </div>
                    <div class="card-body">
                        <div class="form-row">
                            <div class="col-md-3 mb-3">
                                <label>No. Rekam Medis</label>
                                <input type="text" class="form-control" id="selected_no_rkm_medis" readonly>
                                <input type="hidden" name="no_rkm_medis" id="no_rkm_medis">
                                <input type="hidden" name="registrasi_mcu_id" id="registrasi_mcu_id">
                                <input type="hidden" name="napfa_age" value="">
                                <input type="hidden" name="napfa_birth" value="">
                                <input type="hidden" name="napfa_sex" value="">
                            </div>
                            <div class="col-md-3 mb-3">
                                <label>Nama Pasien</label>
                                <input type="text" class="form-control" id="nama_pasien" readonly>
                            </div>
                            <div class="col-md-3 mb-3">
                                <label>Perusahaan</label>
                                <input type="text" class="form-control" id="perusahaan" readonly>
                            </div>
                            <div class="col-md-3 mb-3">
                                <label>Tanggal Tes</label>
                                <input type="date" name="tanggal_test" class="form-control" value="<?= date('Y-m-d') ?>" required>
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="col-md-2 mb-3">
                                <label>Tinggi Badan (cm)</label>
                                <input type="number" step="0.1" name="tinggi_badan" id="tinggi_badan" class="form-control" required>
                            </div>
                            <div class="col-md-2 mb-3">
                                <label>Berat Badan (kg)</label>
                                <input type="number" step="0.1" name="berat_badan" id="berat_badan" class="form-control" required>
                            </div>
                            <div class="col-md-2 mb-3">
                                <label>IMT</label>
                                <input type="text" id="imt_display" class="form-control" readonly style="background-color: #e9ecef;">
                                <input type="hidden" name="imt" id="imt_value">
                            </div>
                            <div class="col-md-2 mb-3">
                                <label>Lingkar Perut (cm)</label>
                                <input type="number" step="0.1" name="lingkar_perut" class="form-control">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label>Dokter Pemeriksa</label>
                                <select name="dokter_pemeriksa" class="form-control" required>
                                    <option value="">-- Pilih Dokter --</option>
                                    <?php foreach ($dokter_list as $dokter): ?>
                                    <option value="<?= htmlspecialchars($dokter['nik']) ?>">
                                        <?= htmlspecialchars($dokter['nama']) ?> (<?= htmlspecialchars($dokter['sip']) ?>)
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-bordered">
                                <thead class="thead-light">
                                    <tr>
                                        <th>No</th>
                                        <th>Jenis Test</th>
                                        <th>Hasil Test</th>
                                        <th>Score</th>
                                        <th>Keterangan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <!-- Sit Up -->
                                    <tr>
                                        <td>1</td>
                                        <td>Sit-up</td>
                                        <td>
                                            <input type="number" name="sit_up" class="form-control form-control-sm result-input napfa-test" min="0" required oninput="calculateSitUpScore(this)">
                                            <label class="small"><input type="checkbox" name="not_assessed[sit_up]" class="napfa-not-assessed"> Tidak dinilai</label>
                                            <input type="text" name="not_assessed_reason[sit_up]" class="form-control form-control-sm napfa-not-assessed-reason" placeholder="Alasan" disabled>
                                        </td>
                                        <td>
                                            <input type="number" name="sit_up_score" class="form-control form-control-sm score-input" value="0" min="0" max="5" readonly>
                                        </td>
                                        <td>
                                            <input type="text" name="sit_up_keterangan" class="form-control form-control-sm" placeholder="Keterangan" readonly>
                                        </td>
                                    </tr>
                                    
                                    <!-- Sit & Reach -->
                                    <tr>
                                        <td>2</td>
                                        <td>Sit & Reach</td>
                                        <td>
                                            <input type="number" step="0.1" name="sit_reach" class="form-control form-control-sm result-input napfa-test" min="0" required oninput="calculateSitReachScore(this)">
                                            <label class="small"><input type="checkbox" name="not_assessed[sit_reach]" class="napfa-not-assessed"> Tidak dinilai</label>
                                            <input type="text" name="not_assessed_reason[sit_reach]" class="form-control form-control-sm napfa-not-assessed-reason" placeholder="Alasan" disabled>
                                        </td>
                                        <td>
                                            <input type="number" name="sit_reach_score" class="form-control form-control-sm score-input" value="0" min="0" max="5" readonly>
                                        </td>
                                        <td>
                                            <input type="text" name="sit_reach_keterangan" class="form-control form-control-sm" placeholder="Keterangan" readonly>
                                        </td>
                                    </tr>
                                    
                                    <!-- Push Up -->
                                    <tr>
                                        <td>3</td>
                                        <td>Push Up</td>
                                        <td>
                                            <input type="number" name="push_up" class="form-control form-control-sm result-input napfa-test" min="0" required oninput="calculatePushUpScore(this)">
                                            <label class="small"><input type="checkbox" name="not_assessed[push_up]" class="napfa-not-assessed"> Tidak dinilai</label>
                                            <input type="text" name="not_assessed_reason[push_up]" class="form-control form-control-sm napfa-not-assessed-reason" placeholder="Alasan" disabled>
                                        </td>
                                        <td>
                                            <input type="number" name="push_up_score" class="form-control form-control-sm score-input" value="0" min="0" max="5" readonly>
                                        </td>
                                        <td>
                                            <input type="text" name="push_up_keterangan" class="form-control form-control-sm" placeholder="Keterangan" readonly>
                                        </td>
                                    </tr>
                                    
                                    <!-- Standing Broad Jump -->
                                    <tr>
                                        <td>4</td>
                                        <td>Standing Broad Jump</td>
                                        <td>
                                            <input type="number" step="0.1" name="broad_jump" class="form-control form-control-sm result-input napfa-test" min="0" required oninput="calculateBroadJumpScore(this)">
                                            <label class="small"><input type="checkbox" name="not_assessed[broad_jump]" class="napfa-not-assessed"> Tidak dinilai</label>
                                            <input type="text" name="not_assessed_reason[broad_jump]" class="form-control form-control-sm napfa-not-assessed-reason" placeholder="Alasan" disabled>
                                        </td>
                                        <td>
                                            <input type="number" name="broad_jump_score" class="form-control form-control-sm score-input" value="0" min="0" max="5" readonly>
                                        </td>
                                        <td>
                                            <input type="text" name="broad_jump_keterangan" class="form-control form-control-sm" placeholder="Keterangan" readonly>
                                        </td>
                                    </tr>
                                    
                                    <!-- 4x10m Shuttle Run -->
                                    <tr>
                                        <td>5</td>
                                        <td>4x10m Shuttle Run</td>
                                        <td>
                                            <input type="number" step="0.1" name="shuttle_run" class="form-control form-control-sm result-input napfa-test" min="0" placeholder="Detik, contoh 12.2" required oninput="calculateShuttleRunScore(this)">
                                            <label class="small"><input type="checkbox" name="not_assessed[shuttle_run]" class="napfa-not-assessed"> Tidak dinilai</label>
                                            <input type="text" name="not_assessed_reason[shuttle_run]" class="form-control form-control-sm napfa-not-assessed-reason" placeholder="Alasan" disabled>
                                        </td>
                                        <td>
                                            <input type="number" name="shuttle_run_score" class="form-control form-control-sm score-input" value="0" min="0" max="5" readonly>
                                        </td>
                                        <td>
                                            <input type="text" name="shuttle_run_keterangan" class="form-control form-control-sm" placeholder="Keterangan" readonly>
                                        </td>
                                    </tr>
                                    
                                    <!-- Rockport 1.609 km -->
                                    <tr>
                                        <td>6</td>
                                        <td>Rockport 1.609 km</td>
                                        <td>
                                            <input type="text" name="run_walk_time" class="form-control form-control-sm result-input napfa-test" placeholder="MM:SS, contoh 10:49" pattern="[0-9]{1,2}:[0-5][0-9]" maxlength="5" title="Gunakan format MM:SS, contoh 10:49" required oninput="calculateRunWalkScore(this)">
                                            <label class="small"><input type="checkbox" name="not_assessed[rockport]" class="napfa-not-assessed"> Tidak dinilai (mis. berhenti berjalan)</label>
                                            <input type="text" name="not_assessed_reason[rockport]" class="form-control form-control-sm napfa-not-assessed-reason" placeholder="Alasan" disabled>
                                        </td>
                                        <td>
                                            <input type="number" name="run_walk_score" class="form-control form-control-sm score-input" value="0" min="0" max="5" readonly>
                                        </td>
                                        <td>
                                            <input type="text" name="run_walk_keterangan" class="form-control form-control-sm" placeholder="Keterangan" readonly>
                                        </td>
                                    </tr>
                                    
                                    <!-- Total Score -->
                                    <tr class="table-secondary">
                                        <td colspan="2" class="text-right"><strong>Total Score &amp; Kategori</strong></td>
                                        <td colspan="3">
                                            <div class="row">
                                                <div class="col-md-3">
                                                    <input type="number" id="total_score" class="form-control form-control-sm" readonly>
                                                </div>
                                                <div class="col-md-9">
                                                    <input type="text" id="kategori" class="form-control form-control-sm" readonly placeholder="Kategori">
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <?php if ($is_occupational_specialist): ?>
                            <div class="form-group mt-3">
                                <label for="rekomendasi_baru">Rekomendasi Dokter Spesialis Okupasi</label>
                                <textarea name="rekomendasi" id="rekomendasi_baru" class="form-control" rows="4" placeholder="Tuliskan rekomendasi pemeriksaan atau tindak lanjut"></textarea>
                            </div>
                        <?php endif; ?>

                        <div class="d-flex justify-content-between mt-4">
                            <button type="submit" name="submit_hasil" class="btn btn-primary">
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
        <?php endif; ?>

        <div class="tab-pane fade <?= $active_tab === 'menunggu' ? 'show active' : '' ?>" id="menunggu" role="tabpanel">
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Hasil NAPFA Menunggu Rekomendasi</h6>
                </div>
                <div class="card-body">
                    <?php if (empty($hasil_napfa_menunggu)): ?>
                        <div class="alert alert-success mb-0">Tidak ada hasil NAPFA yang menunggu rekomendasi.</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-bordered" id="pendingTable">
                                <thead>
                                    <tr>
                                        <th>No</th>
                                        <th>Tgl. Tes</th>
                                        <th>No. RM</th>
                                        <th>Nama Pasien</th>
                                        <th>Perusahaan</th>
                                        <th>Total Score</th>
                                        <th>Kategori</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($hasil_napfa_menunggu as $i => $row): ?>
                                        <tr>
                                            <td><?= $i + 1 ?></td>
                                            <td><?= !empty($row['tanggal_test']) ? date('d-m-Y', strtotime($row['tanggal_test'])) : 'N/A' ?></td>
                                            <td><?= htmlspecialchars($row['no_rkm_medis']) ?></td>
                                            <td>
                                                <button type="button" class="btn btn-link p-0 text-left patient-napfa-preview" data-id="<?= (int)$row['id'] ?>" data-can-recommend="<?= $is_occupational_specialist ? '1' : '0' ?>" data-recommendation-mode="create">
                                                    <?= htmlspecialchars($row['nm_pasien']) ?>
                                                </button>
                                            </td>
                                            <td><?= htmlspecialchars($row['perusahaan'] ?? '-') ?></td>
                                            <td><?= htmlspecialchars((string)$row['display_total_score']) ?></td>
                                            <td><?= htmlspecialchars($row['display_category']) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="tab-pane fade <?= $active_tab === 'selesai' ? 'show active' : '' ?>" id="selesai" role="tabpanel">
            <div class="card shadow mb-4">
                <div class="card-header py-3 d-flex justify-content-between align-items-center">
                    <h6 class="m-0 font-weight-bold text-primary">Hasil NAPFA Selesai</h6>
                    <div>
                        <button id="refreshBtn" class="btn btn-sm btn-success">
                            <i class="fas fa-sync-alt mr-1"></i> Refresh
                        </button>
                    </div>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered" id="dataTable">
                            <thead>
                                <tr>
                                    <th>No</th>
                                    <th>Tgl. Tes</th>
                                    <th>No. RM</th>
                                    <th>Nama Pasien</th>
                                    <th>Perusahaan</th>
                                    <th>Total Score</th>
                                    <th>Kategori</th>
                                    <?php if ($is_occupational_specialist): ?>
                                        <th>Status Rekomendasi</th>
                                    <?php endif; ?>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($hasil_napfa_selesai)): ?>
                                    <tr>
                                        <td colspan="<?= $is_occupational_specialist ? 9 : 8 ?>" class="text-center py-4">
                                            <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                                            <p class="text-muted">Belum ada hasil NAPFA yang sudah direkomendasikan.</p>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                <?php foreach ($hasil_napfa_selesai as $i => $row): ?>
                                <tr>
                                    <td><?= $i+1 ?></td>
                                    <td><?= date('d-m-Y', strtotime($row['tanggal_test'])) ?></td>
                                    <td><?= htmlspecialchars($row['no_rkm_medis']) ?></td>
                                    <td>
                                        <button type="button" class="btn btn-link p-0 text-left patient-napfa-preview" data-id="<?= (int)$row['id'] ?>" data-can-recommend="<?= $is_occupational_specialist ? '1' : '0' ?>" data-recommendation-mode="edit">
                                            <?= htmlspecialchars($row['nm_pasien']) ?>
                                        </button>
                                    </td>
                                    <td class="company-column"><?= htmlspecialchars($row['perusahaan'] ?? '-') ?></td>
                                    <td class="text-center"><?= htmlspecialchars((string)$row['display_total_score']) ?></td>
                                    <td>
                                        <span class="badge badge-<?= 
                                            $row['display_category'] == 'Sangat Baik' ? 'success' :
                                            ($row['display_category'] == 'Baik' ? 'primary' :
                                            ($row['display_category'] == 'Rata-rata' ? 'info' :
                                            ($row['display_category'] == 'Kurang' || $row['display_category'] == 'Buruk' ? 'warning' : 'secondary')))
                                        ?>">
                                            <?= htmlspecialchars($row['display_category']) ?>
                                        </span>
                                    </td>
                                    <?php if ($is_occupational_specialist): ?>
                                        <td>
                                            <?php if (trim((string)($row['rekomendasi'] ?? '')) === ''): ?>
                                                <span class="badge badge-warning">Menunggu rekomendasi</span>
                                            <?php else: ?>
                                                <span class="badge badge-success">Sudah direkomendasikan</span>
                                            <?php endif; ?>
                                        </td>
                                    <?php endif; ?>
                                    <td class="text-center action-buttons">
                                        <a href="cetak_napfa.php?registrasi_mcu_id=<?= $row['registrasi_mcu_id'] ?>" 
                                           class="btn btn-sm btn-success" target="_blank">
                                            <i class="fas fa-print"></i>
                                        </a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<!-- /.container-fluid -->

<!-- Detail Modal -->
<div class="modal fade" id="detailModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Detail Hasil NAPFA</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body" id="modalContent">
                <!-- Content will be loaded via AJAX -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<?php if ($is_occupational_specialist): ?>
<div class="modal fade" id="recommendationModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <form method="post" id="recommendationForm">
                <div id="recommendationModalContent">
                    <div class="text-center py-4">
                        <i class="fas fa-spinner fa-spin fa-2x"></i>
                        <p class="mt-2">Memuat data...</p>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Tutup</button>
                    <button type="submit" id="recommendationSaveButton" name="submit_recommendation" class="btn btn-primary">
                        <i class="fas fa-save mr-1"></i>Simpan Rekomendasi
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php require_once 'footer_dokter.php'; ?>

<style>
    .table-responsive { overflow-x: auto; }
    .company-column { max-width: 150px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .total-score { font-weight: bold; background-color: #e9ecef; }
    .action-buttons .btn { margin-right: 5px; }
    .action-buttons .btn:last-child { margin-right: 0; }
    .patient-napfa-preview { white-space: normal; }
    .patient-napfa-pending-exam { white-space: normal; }
    #recommendationModal .modal-body {
        max-height: calc(100vh - 190px);
        overflow-y: auto;
    }
    #recommendationPreview {
        max-height: calc(100vh - 230px);
        overflow-y: auto;
        padding-right: 0.25rem;
    }
    #recommendationModal .recommendation-editor {
        position: sticky;
        top: 0.5rem;
    }
    #napfa_rekomendasi {
        min-height: 240px;
        resize: vertical;
        line-height: 1.5;
    }
    @media (max-width: 991.98px) {
        #recommendationPreview {
            max-height: 45vh;
        }
        #recommendationModal .modal-body {
            max-height: calc(100vh - 190px);
        }
        #recommendationModal .recommendation-editor {
            position: static;
        }
    }
</style>

<script src="../assets/sb-admin-2/vendor/datatables/jquery.dataTables.min.js"></script>
<script src="../assets/sb-admin-2/vendor/datatables/dataTables.bootstrap4.min.js"></script>
<script>
// Fungsi untuk menghitung score dan keterangan otomatis dengan mapping yang baru
function calculateSitUpScore(value) {
    var score = 0;
    var keterangan = '';
    
    if (value >= 45) {
        score = 5;
        keterangan = 'Performance Grade A: Sangat Baik';
    } else if (value >= 35) {
        score = 4;
        keterangan = 'Performance Grade B: Baik';
    } else if (value >= 25) {
        score = 3;
        keterangan = 'Performance Grade C: Cukup';
    } else if (value >= 15) {
        score = 2;
        keterangan = 'Performance Grade D: Kurang';
    } else {
        score = 1;
        keterangan = 'Performance Grade E: Sangat Kurang';
    }
    
    $('input[name="sit_up_score"]').val(score);
    $('input[name="sit_up_keterangan"]').val(keterangan);
    calculateTotalScore();
}

function calculatePushUpScore(value) {
    var score = 0;
    var keterangan = '';
    
    if (value >= 50) {
        score = 5;
        keterangan = 'Performance Grade A: Sangat Baik';
    } else if (value >= 40) {
        score = 4;
        keterangan = 'Performance Grade B: Baik';
    } else if (value >= 30) {
        score = 3;
        keterangan = 'Performance Grade C: Cukup';
    } else if (value >= 20) {
        score = 2;
        keterangan = 'Performance Grade D: Kurang';
    } else {
        score = 1;
        keterangan = 'Performance Grade E: Sangat Kurang';
    }
    
    $('input[name="push_up_score"]').val(score);
    $('input[name="push_up_keterangan"]').val(keterangan);
    calculateTotalScore();
}

function calculateSitReachScore(value) {
    var score = 0;
    var keterangan = '';
    
    if (value >= 45) {
        score = 5;
        keterangan = 'Performance Grade A: Sangat Baik';
    } else if (value >= 35) {
        score = 4;
        keterangan = 'Performance Grade B: Baik';
    } else if (value >= 25) {
        score = 3;
        keterangan = 'Performance Grade C: Cukup';
    } else if (value >= 15) {
        score = 2;
        keterangan = 'Performance Grade D: Kurang';
    } else {
        score = 1;
        keterangan = 'Performance Grade E: Sangat Kurang';
    }
    
    $('input[name="sit_reach_score"]').val(score);
    $('input[name="sit_reach_keterangan"]').val(keterangan);
    calculateTotalScore();
}

function calculateBroadJumpScore(value) {
    var score = 0;
    var keterangan = '';
    
    if (value >= 250) {
        score = 5;
        keterangan = 'Performance Grade A: Sangat Baik';
    } else if (value >= 220) {
        score = 4;
        keterangan = 'Performance Grade B: Baik';
    } else if (value >= 190) {
        score = 3;
        keterangan = 'Performance Grade C: Cukup';
    } else if (value >= 160) {
        score = 2;
        keterangan = 'Performance Grade D: Kurang';
    } else {
        score = 1;
        keterangan = 'Performance Grade E: Sangat Kurang';
    }
    
    $('input[name="broad_jump_score"]').val(score);
    $('input[name="broad_jump_keterangan"]').val(keterangan);
    calculateTotalScore();
}

function calculateShuttleRunScore(value) {
    var score = 0;
    var keterangan = '';
    
    if (value <= 9.5) {
        score = 5;
        keterangan = 'Performance Grade A: Sangat Baik';
    } else if (value <= 10.5) {
        score = 4;
        keterangan = 'Performance Grade B: Baik';
    } else if (value <= 11.5) {
        score = 3;
        keterangan = 'Performance Grade C: Cukup';
    } else if (value <= 12.5) {
        score = 2;
        keterangan = 'Performance Grade D: Kurang';
    } else {
        score = 1;
        keterangan = 'Performance Grade E: Sangat Kurang';
    }
    
    $('input[name="shuttle_run_score"]').val(score);
    $('input[name="shuttle_run_keterangan"]').val(keterangan);
    calculateTotalScore();
}

function calculateRunWalkScore(value) {
    if (!value) return;
    
    var score = 0;
    var keterangan = '';
    
    var match = /^(\d{1,2}):([0-5]\d)$/.exec(String(value).trim());
    if (!match || Number(match[1]) * 60 + Number(match[2]) <= 0) {
        $('input[name="run_walk_score"]').val('');
        $('input[name="run_walk_keterangan"]').val('Waktu tidak valid (MM:SS, contoh 10:49)');
        calculateTotalScore();
        return;
    }

    var totalMinutes = Number(match[1]) + Number(match[2]) / 60;
    
    if (totalMinutes <= 10) {
        score = 5;
        keterangan = 'Performance Grade A: Sangat Baik';
    } else if (totalMinutes <= 12) {
        score = 4;
        keterangan = 'Performance Grade B: Baik';
    } else if (totalMinutes <= 14) {
        score = 3;
        keterangan = 'Performance Grade C: Cukup';
    } else if (totalMinutes <= 16) {
        score = 2;
        keterangan = 'Performance Grade D: Kurang';
    } else {
        score = 1;
        keterangan = 'Performance Grade E: Sangat Kurang';
    }
    
    $('input[name="run_walk_score"]').val(score);
    $('input[name="run_walk_keterangan"]').val(keterangan);
    calculateTotalScore();
}

function calculateTotalScore() {
    var total = 0;
    $('.score-input').each(function() {
        var score = parseInt($(this).val()) || 0;
        total += score;
    });
    
    $('#total_score').val(total);
    
    // Tentukan kategori berdasarkan aturan baru
    var grades = [];
    $('input[name$="_keterangan"]').each(function() {
        var gradeText = $(this).val();
        if (gradeText) {
            // Extract grade letter from "Performance Grade X: ..."
            var gradeMatch = gradeText.match(/Performance Grade ([A-E]):/);
            if (gradeMatch && gradeMatch[1]) {
                grades.push(gradeMatch[1]);
            }
        }
    });
    
    // Hitung kategori berdasarkan aturan
    var minGrade = 'A';
    var totalPoints = 0;
    
    grades.forEach(function(grade) {
        switch(grade) {
            case 'A': totalPoints += 5; break;
            case 'B': totalPoints += 4; break;
            case 'C': totalPoints += 3; break;
            case 'D': totalPoints += 2; break;
            case 'E': totalPoints += 1; break;
        }
        if (grade > minGrade) minGrade = grade;
    });
    
    var kategori = '';
    if (minGrade >= 'C' && totalPoints >= 21) {
        kategori = 'Gold';
    } else if (minGrade >= 'D' && totalPoints >= 15) {
        kategori = 'Silver';
    } else if (minGrade >= 'E' && totalPoints >= 6) {
        kategori = 'Bronze';
    } else {
        kategori = 'Tidak Masuk Kategori';
    }
    
    $('#kategori').val(kategori);
}

// Fungsi untuk menghitung IMT
function calculateIMT() {
    var tinggi_badan = parseFloat($('#tinggi_badan').val()) || 0;
    var berat_badan = parseFloat($('#berat_badan').val()) || 0;
    
    if (tinggi_badan > 0 && berat_badan > 0) {
        var tinggi_meter = tinggi_badan / 100;
        var imt = berat_badan / (tinggi_meter * tinggi_meter);
        
        // Simpan nilai IMT ke input hidden
        $('#imt_value').val(imt.toFixed(2));
        
        // Tampilkan nilai IMT dengan kategori di input display
        var kategori = '';
        if (imt < 18.5) kategori = ' (Kurus)';
        else if (imt >= 18.5 && imt < 25) kategori = ' (Normal)';
        else if (imt >= 25 && imt < 30) kategori = ' (Gemuk)';
        else kategori = ' (Obesitas)';
        
        $('#imt_display').val(imt.toFixed(2) + kategori);
    } else {
        $('#imt_value').val('');
        $('#imt_display').val('');
    }
}

 $(document).ready(function() {
    // DataTables cannot initialize a body row that uses colspan for the empty state.
    var $resultsTable = $('#dataTable');
    if ($resultsTable.find('tbody tr').length && !$resultsTable.find('tbody td[colspan]').length) {
        $resultsTable.DataTable({
            "language": {
                "url": "//cdn.datatables.net/plug-ins/1.10.20/i18n/Indonesian.json"
            }
        });
    }
    if ($('#pendingTable').length) {
        $('#pendingTable').DataTable({
            "language": {
                "url": "//cdn.datatables.net/plug-ins/1.10.20/i18n/Indonesian.json"
            }
        });
    }
    if ($('#examPendingTable').length) {
        $('#examPendingTable').DataTable({
            "language": {
                "url": "//cdn.datatables.net/plug-ins/1.10.20/i18n/Indonesian.json"
            }
        });
    }
    $('#myTab a[data-toggle="tab"]').on('shown.bs.tab', function(event) {
        var target = $(event.target).attr('href');
        $('#napfaActiveTab').val(target === '#selesai' ? 'selesai' : (target === '#pemeriksaan' ? 'pemeriksaan' : 'menunggu'));
    });

    // Refresh button
    $('#refreshBtn').click(function() {
        location.reload();
    });

    // Auto-fill patient data when selected
    $('input[name="no_rkm_medis"]').change(function() {
        var selectedRadio = $('input[name="no_rkm_medis"]:checked');
        if (selectedRadio.length > 0) {
            var noRkmMedis = selectedRadio.val();
            var registrasiId = selectedRadio.data('registrasi-id');
            var namaPasien = selectedRadio.data('nama');
            var perusahaan = selectedRadio.data('perusahaan');
            
            $('#selected_no_rkm_medis').val(noRkmMedis);
            $('#no_rkm_medis').val(noRkmMedis);
            $('#registrasi_mcu_id').val(registrasiId);
            $('#nama_pasien').val(namaPasien);
            $('#perusahaan').val(perusahaan);
            $('input[name="napfa_age"]').val(selectedRadio.data('age'));
            $('input[name="napfa_sex"]').val(selectedRadio.data('sex'));
        }
    });

    // Event listeners untuk IMT calculation
    $('#tinggi_badan, #berat_badan').on('input', function() {
        calculateIMT();
    });
    
    // Initialize IMT calculation on page load
    calculateIMT();

    var napfaPreviewRequestId = 0;
    $('#detailModal, #recommendationModal').on('hidden.bs.modal', function() {
        napfaPreviewRequestId++;
    });

    $(document).on('click', '.patient-napfa-pending-exam', function() {
        napfaPreviewRequestId++;
        var $content = $('#modalContent');
        var $details = $('<dl class="row mb-3">');
        [
            ['Nama pasien', $(this).attr('data-patient-name')],
            ['No. RM', $(this).attr('data-medical-record')],
            ['Perusahaan', $(this).attr('data-company')],
            ['Tanggal daftar', $(this).attr('data-registration-date')]
        ].forEach(function(detail) {
            $details.append($('<dt class="col-sm-4">').text(detail[0]));
            $details.append($('<dd class="col-sm-8">').text(detail[1] || '-'));
        });

        $('#detailModal .modal-title').text('Menunggu Pemeriksaan NAPFA');
        $content.empty()
            .append($details)
            .append($('<div class="alert alert-warning mb-0">')
                .text('Hasil pemeriksaan NAPFA belum diinput oleh petugas. Rekomendasi belum dapat diberikan.'));
        $('#detailModal').modal('show');
    });

    // Opening a patient preview also opens the recommendation editor for specialists.
    $(document).on('click', '.patient-napfa-preview', function() {
        var requestId = ++napfaPreviewRequestId;
        var id = $(this).data('id');
        var canRecommend = Number($(this).data('can-recommend')) === 1;
        var recommendationMode = $(this).attr('data-recommendation-mode') === 'edit' ? 'edit' : 'create';
        var $content;
        var endpoint;
        var $modal;

        if (canRecommend) {
            $modal = $('#recommendationModal');
            $content = $('#recommendationModalContent');
            endpoint = 'get_napfa_edit.php';
            $modal.find('#recommendationSaveButton')
                .prop('disabled', true)
                .html(recommendationMode === 'edit'
                    ? '<i class="fas fa-save mr-1"></i>Simpan Perubahan'
                    : '<i class="fas fa-save mr-1"></i>Simpan Rekomendasi');
            $content.html('<div class="text-center py-4"><i class="fas fa-spinner fa-spin fa-2x"></i><p class="mt-2">Memuat pratinjau hasil...</p></div>');
        } else {
            $modal = $('#detailModal');
            $content = $('#modalContent');
            endpoint = 'get_napfa_detail.php';
            $modal.find('.modal-title').text('Detail Hasil NAPFA');
            $content.html('<div class="text-center"><i class="fas fa-spinner fa-spin fa-2x"></i><p>Memuat data...</p></div>');
        }

        $modal.modal('show');
        $.ajax({
            url: endpoint,
            type: 'GET',
            data: { id: id },
            cache: false
        }).done(function(response) {
            if (requestId !== napfaPreviewRequestId) {
                return;
            }
            $content.html(response);
            if (!canRecommend) {
                return;
            }

            var preview = document.getElementById('recommendationPreview');
            var $textarea = $('#napfa_rekomendasi');
            var $reviewed = $('#napfa_preview_reviewed');
            var $saveButton = $modal.find('button[name="submit_recommendation"]');
            var $hint = $('#recommendationReviewHint');
            if (!preview || !$textarea.length || !$reviewed.length) {
                return;
            }

            function updateReviewState() {
                if (preview.clientHeight === 0) {
                    return;
                }
                var hasReachedEnd = preview.scrollTop + preview.clientHeight >= preview.scrollHeight - 4;
                if (hasReachedEnd) {
                    $reviewed.val('1');
                    $textarea.prop('disabled', false);
                    $saveButton.prop('disabled', false);
                    $hint.text('Seluruh hasil telah ditampilkan. Kolom rekomendasi sudah aktif.');
                    $(preview).off('scroll', updateReviewState);
                }
            }

            $(preview).on('scroll', updateReviewState);
            $modal.one('shown.bs.modal', updateReviewState);
            updateReviewState();
        }).fail(function(xhr, status) {
            if (status === 'abort' || requestId !== napfaPreviewRequestId) {
                return;
            }
            $content.html(xhr.status === 409
                ? '<div class="alert alert-warning mb-0">Hasil pemeriksaan NAPFA belum diinput oleh petugas.</div>'
                : '<div class="alert alert-danger mb-0">Gagal memuat data hasil NAPFA.</div>');
        });
    });

    // Check if we should show results tab after redirect
    <?php if (isset($_SESSION['show_results_tab'])): ?>
        // Remove the flag
        <?php unset($_SESSION['show_results_tab']); ?>
    <?php endif; ?>
});
</script>
<script>
window.NAPFA_SCORE_RULES = <?= json_encode($NAPFA_SCORE_RULES, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
</script>
<script src="../assets/js/napfa-scoring.js"></script>
