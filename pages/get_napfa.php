<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include '../conf/koneksi.php';
require_once __DIR__ . '/../includes/napfa_scoring.php';

 $registrasi_mcu_id = $_GET['registrasi_mcu_id'] ?? null;
 $no_rkm_medis = $_GET['no_rkm_medis'] ?? null;

if (empty($registrasi_mcu_id) || empty($no_rkm_medis)) {
    die('<div class="error-page"><div class="error-code">404</div><div class="error-message">Parameter tidak valid.</div></div>');
}

// --- LOGIKA UNTUK MENANGANI UPDATE DATA ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_napfa') {
    // Ambil data dari form
    $dokter_pemeriksa = $_POST['dokter_pemeriksa'];
    $tanggal_test = $_POST['tanggal_test'];
    $tinggi_badan = $_POST['tinggi_badan'];
    $berat_badan = $_POST['berat_badan'];
    $imt = $_POST['imt'];
    $lingkar_perut = !empty($_POST['lingkar_perut']) ? $_POST['lingkar_perut'] : null;
    
    $sit_up = $_POST['sit_up'];
    $sit_up_score = $_POST['sit_up_score'];
    $sit_up_keterangan = !empty($_POST['sit_up_keterangan']) ? $_POST['sit_up_keterangan'] : null;
    
    $sit_reach = $_POST['sit_reach'];
    $sit_reach_score = $_POST['sit_reach_score'];
    $sit_reach_keterangan = !empty($_POST['sit_reach_keterangan']) ? $_POST['sit_reach_keterangan'] : null;
    
    $push_up = $_POST['push_up'];
    $push_up_score = $_POST['push_up_score'];
    $push_up_keterangan = !empty($_POST['push_up_keterangan']) ? $_POST['push_up_keterangan'] : null;
    
    $broad_jump = $_POST['broad_jump'];
    $broad_jump_score = $_POST['broad_jump_score'];
    $broad_jump_keterangan = !empty($_POST['broad_jump_keterangan']) ? $_POST['broad_jump_keterangan'] : null;
    
    $shuttle_run = $_POST['shuttle_run'];
    $shuttle_run_score = $_POST['shuttle_run_score'];
    $shuttle_run_keterangan = !empty($_POST['shuttle_run_keterangan']) ? $_POST['shuttle_run_keterangan'] : null;
    
    $run_walk_time = $_POST['run_walk_time'];
    $run_walk_score = $_POST['run_walk_score'];
    $run_walk_keterangan = !empty($_POST['run_walk_keterangan']) ? $_POST['run_walk_keterangan'] : null;
    
    $total_score = $_POST['total_score'];
    $kategori = $_POST['kategori'];
    $napfa_id = $_POST['napfa_id'];

    $current_stmt = $koneksi->prepare('SELECT shuttle_run, run_walk_time, rekomendasi FROM napfa_results WHERE id = ?');
    $current_stmt->bind_param('i', $napfa_id);
    $current_stmt->execute();
    $current_result = $current_stmt->get_result();
    $current_result_data = $current_result->fetch_assoc();
    $current_stmt->close();
    if (!$current_result_data) {
        http_response_code(404);
        die('Hasil NAPFA tidak ditemukan.');
    }
    if (trim((string)($current_result_data['rekomendasi'] ?? '')) !== '') {
        http_response_code(403);
        die('Hasil NAPFA tidak dapat diubah karena dokter sudah memberikan rekomendasi.');
    }

    if ((string)$shuttle_run !== (string)$current_result_data['shuttle_run'] &&
        $shuttle_run !== '' && (!is_numeric($shuttle_run) || (float)$shuttle_run <= 0)) {
        http_response_code(422);
        die('Waktu 4x10m Shuttle Run harus berupa detik desimal, contoh 12.2.');
    }

    if ((string)$run_walk_time !== (string)$current_result_data['run_walk_time'] && $run_walk_time !== '') {
        try {
            napfaParseRockportInputTime($run_walk_time);
        } catch (InvalidArgumentException $e) {
            http_response_code(422);
            die(htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
        }
    }

    // Query UPDATE
    $sql_update = "UPDATE napfa_results SET 
        dokter_pemeriksa = ?, 
        tanggal_test = ?, 
        tinggi_badan = ?, 
        berat_badan = ?, 
        imt = ?, 
        lingkar_perut = ?, 
        sit_up = ?, 
        sit_up_score = ?, 
        sit_up_keterangan = ?, 
        sit_reach = ?, 
        sit_reach_score = ?, 
        sit_reach_keterangan = ?, 
        push_up = ?, 
        push_up_score = ?, 
        push_up_keterangan = ?, 
        broad_jump = ?, 
        broad_jump_score = ?, 
        broad_jump_keterangan = ?, 
        shuttle_run = ?, 
        shuttle_run_score = ?, 
        shuttle_run_keterangan = ?, 
        run_walk_time = ?, 
        run_walk_score = ?, 
        run_walk_keterangan = ?, 
        total_score = ?, 
        kategori = ? 
        WHERE id = ?
          AND (rekomendasi IS NULL OR TRIM(rekomendasi) = '')";
    
    $stmt_update = $koneksi->prepare($sql_update);
    // Bind parameter: 'ssdddsiisdisdisdisdisssii'
    $stmt_update->bind_param("ssdddsiisdisdisdisdisssii", 
        $dokter_pemeriksa, $tanggal_test, $tinggi_badan, $berat_badan, $imt, $lingkar_perut, 
        $sit_up, $sit_up_score, $sit_up_keterangan, 
        $sit_reach, $sit_reach_score, $sit_reach_keterangan, 
        $push_up, $push_up_score, $push_up_keterangan, 
        $broad_jump, $broad_jump_score, $broad_jump_keterangan, 
        $shuttle_run, $shuttle_run_score, $shuttle_run_keterangan, 
        $run_walk_time, $run_walk_score, $run_walk_keterangan, 
        $total_score, $kategori, $napfa_id
    );

    if ($stmt_update->execute()) {
        if ($stmt_update->affected_rows === 0) {
            $status_stmt = $koneksi->prepare('SELECT rekomendasi FROM napfa_results WHERE id = ?');
            if (!$status_stmt) {
                die('Status hasil NAPFA tidak dapat diverifikasi. Perubahan tidak disimpan.');
            }
            $status_stmt->bind_param('i', $napfa_id);
            if (!$status_stmt->execute()) {
                $status_stmt->close();
                die('Status hasil NAPFA tidak dapat diverifikasi. Perubahan tidak disimpan.');
            }
            $status = $status_stmt->get_result()->fetch_assoc();
            $status_stmt->close();
            if (!$status) {
                http_response_code(404);
                die('Hasil NAPFA tidak ditemukan.');
            }
            if (trim((string)($status['rekomendasi'] ?? '')) !== '') {
                http_response_code(403);
                die('Hasil NAPFA tidak dapat diubah karena dokter sudah memberikan rekomendasi.');
            }
        }
        // Redirect untuk menghindari resubmission dan memuat ulang data baru
        header("Location: " . $_SERVER['PHP_SELF'] . "?registrasi_mcu_id=" . $registrasi_mcu_id . "&no_rkm_medis=" . $no_rkm_medis . "&success=1");
        exit();
    } else {
        // Tampilkan error jika update gagal
        die("Error updating record: " . $stmt_update->error);
    }
}


// --- LOGIKA UNTUK MENGAMBIL DATA ---
// Query untuk mendapatkan data NAPFA yang sudah ada dengan JOIN ke tabel dokter
 $sql_cek = "SELECT 
                nr.*, 
                d.nama as nama_dokter_pemeriksa 
            FROM napfa_results nr
            LEFT JOIN dokter d ON nr.dokter_pemeriksa = d.nik
            WHERE nr.registrasi_mcu_id = ?";
 $stmt_cek = $koneksi->prepare($sql_cek);
 $stmt_cek->bind_param("i", $registrasi_mcu_id);
 $stmt_cek->execute();
 $result_cek = $stmt_cek->get_result();
 $data_napfa = $result_cek->fetch_assoc();

if (!$data_napfa) {
    die('<div class="error-page"><div class="error-code">404</div><div class="error-message">Hasil tes NAPFA untuk pemeriksaan ini belum tersedia.</div></div>');
}
$is_napfa_locked = trim((string)($data_napfa['rekomendasi'] ?? '')) !== '';

// Query untuk data pasien
 $query_pasien = $koneksi->prepare("
    SELECT p.nm_pasien, p.jk, p.umur, IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan, r.tanggal 
    FROM registrasi_mcu r
    JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
    LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
    WHERE r.id = ?
");
 $query_pasien->bind_param("i", $registrasi_mcu_id);
 $query_pasien->execute();
 $pasien = $query_pasien->get_result()->fetch_assoc();

if (!$pasien) {
    die('<div class="error-page"><div class="error-code">404</div><div class="error-message">Data registrasi pasien tidak ditemukan.</div></div>');
}

// Query untuk mendapatkan daftar semua dokter untuk dropdown
 $sql_dokter = "SELECT nik, nama FROM dokter ORDER BY nama ASC";
 $result_dokter = $koneksi->query($sql_dokter);

 $jenis_kelamin = ($pasien['jk'] == 'L') ? 'Laki-laki' : 'Perempuan';

// Fungsi untuk menentukan kategori warna berdasarkan medali
function getKategoriColor($kategori) {
    switch($kategori) {
        case 'Gold':
            return '#FFD700'; // Emas
        case 'Silver':
            return '#C0C0C0'; // Perak
        case 'Bronze':
            return '#CD7F32'; // Perunggu
        case 'Tidak Masuk Kategori':
            return '#6c757d'; // Abu-abu
        default:
            return '#6c757d'; // Abu-abu
    }
}
 $kategori_color = getKategoriColor($data_napfa['kategori']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hasil NAPFA - <?= htmlspecialchars($pasien['nm_pasien']) ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-color: #004085;
            --secondary-color: #6c757d;
            --success-color: #28a745;
            --light-color: #f8f9fa;
            --dark-color: #212529;
            --border-radius: 8px;
            --box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        body {
            font-family: 'Inter', sans-serif;
            background-color: #e9ecef;
            margin: 0;
            padding: 20px;
            color: #343a40;
        }
        .main-container {
            max-width: 1500px;
            margin: 0 auto;
            background-color: #ffffff;
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
            overflow: hidden;
            position: relative;
        }
        .header {
            background-color: var(--primary-color);
            color: white;
            padding: 25px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .header h1 {
            margin: 0;
            font-size: 2rem;
            font-weight: 600;
        }
        .header .status-badge {
            background-color: rgba(255,255,255,0.2);
            color: white;
            padding: 8px 15px;
            border-radius: 20px;
            font-size: 0.9rem;
            font-weight: 500;
        }
        .content {
            padding: 30px;
        }
        .patient-info {
            background-color: var(--light-color);
            border-radius: var(--border-radius);
            padding: 25px;
            margin-bottom: 30px;
            border-left: 5px solid var(--primary-color);
        }
        .patient-info h2 {
            margin-top: 0;
            margin-bottom: 15px;
            font-size: 1.4rem;
            color: var(--dark-color);
        }
        .patient-info p {
            margin: 10px 0;
            font-size: 1.1rem;
            color: var(--secondary-color);
        }
        .patient-info strong {
            color: var(--dark-color);
        }
        .data-section {
            margin-bottom: 30px;
        }
        .section-title {
            font-size: 1.4rem;
            margin-bottom: 20px;
            color: var(--dark-color);
            border-bottom: 2px solid #e9ecef;
            padding-bottom: 10px;
            display: flex;
            align-items: center;
        }
        .section-title i {
            margin-right: 10px;
            color: var(--primary-color);
        }
        .data-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
        }
        .data-grid-table {
            display: grid;
            grid-template-columns: 1fr;
            gap: 25px;
        }
        .data-item {
            background-color: #f8f9fa;
            padding: 20px;
            border-radius: 6px;
            border: 1px solid #dee2e6;
        }
        .data-item label {
            display: block;
            font-weight: 600;
            margin-bottom: 12px;
            color: var(--dark-color);
            font-size: 1.15rem;
        }
        .data-item .value {
            font-size: 1.1rem;
            color: #495057;
            min-height: 40px;
            padding: 8px 0;
        }
        /* Style untuk input dan select dalam mode edit */
        .data-item input[type="text"],
        .data-item input[type="number"],
        .data-item input[type="date"],
        .data-item select,
        .data-item textarea {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #ced4da;
            border-radius: 4px;
            font-family: 'Inter', sans-serif;
            font-size: 1rem;
            background-color: #ffffff;
            transition: border-color 0.2s;
        }
        .data-item input:focus,
        .data-item select:focus,
        .data-item textarea:focus {
            outline: none;
            border-color: #80bdff;
            box-shadow: 0 0 0 0.2rem rgba(0,123,255,.25);
        }
        .data-item textarea {
            resize: vertical;
            min-height: 80px;
            line-height: 1.5;
        }
        .results-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        .results-table th, .results-table td {
            padding: 15px;
            text-align: left;
            border-bottom: 1px solid #dee2e6;
        }
        .results-table th {
            background-color: var(--primary-color);
            color: white;
            font-weight: 600;
        }
        .results-table tr:nth-child(even) {
            background-color: #f8f9fa;
        }
        .results-table tr:hover {
            background-color: #e9ecef;
        }
        .results-table input, .results-table select, .results-table textarea {
            width: 100%;
            padding: 8px;
            border: 1px solid #ced4da;
            border-radius: 4px;
        }
        .score-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 15px;
            font-weight: 600;
            font-size: 0.9rem;
            text-align: center;
            min-width: 40px;
        }
        .score-high { background-color: #d4edda; color: #155724; }
        .score-medium { background-color: #fff3cd; color: #856404; }
        .score-low { background-color: #f8d7da; color: #721c24; }
        .total-score {
            font-size: 1.3rem;
            font-weight: 700;
            text-align: center;
            padding: 15px;
            background-color: #f8f9fa;
            border-radius: 6px;
            margin-top: 20px;
            border: 2px solid #dee2e6;
        }
        .kategori-badge {
            display: inline-block;
            padding: 8px 20px;
            border-radius: 20px;
            font-weight: 600;
            font-size: 1.1rem;
            text-align: center;
            margin-left: 15px;
            color: white; /* Teks selalu putih untuk kontras dengan warna medali */
        }
        .close-btn {
            position: absolute;
            top: 20px;
            right: 20px;
            background: rgba(255,255,255,0.2);
            border: none;
            color: white;
            width: 45px;
            height: 45px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            font-size: 1.3rem;
            transition: background-color 0.2s;
        }
        .close-btn:hover {
            background: rgba(255,255,255,0.4);
        }
        .info-text {
            font-size: 1.1rem;
            margin: 15px 0;
            padding: 15px;
            background-color: #d1ecf1;
            border-left: 5px solid #0c5460;
            border-radius: 4px;
            color: #0c5460;
        }
        /* Style untuk notifikasi sukses */
        .alert-success {
            padding: 15px;
            margin-bottom: 20px;
            border: 1px solid transparent;
            border-radius: 4px;
            color: #155724;
            background-color: #d4edda;
            border-color: #c3e6cb;
        }
        .alert-success i {
            margin-right: 10px;
        }
        /* Container untuk tombol aksi di bawah */
        .action-buttons-container {
            display: flex;
            justify-content: center;
            gap: 15px;
            padding: 20px 0;
            border-top: 1px solid #e9ecef;
            margin-top: 30px;
        }
        .btn {
            padding: 12px 25px;
            border: none;
            border-radius: 6px;
            font-size: 1.1rem;
            font-weight: 500;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: background-color 0.2s, color 0.2s;
        }
        .btn-edit {
            background-color: var(--success-color);
            color: white;
        }
        .btn-edit:hover {
            background-color: #218838;
        }
        .btn-cancel {
            background-color: #6c757d;
            color: white;
        }
        .btn-cancel:hover {
            background-color: #5a6268;
        }
        .btn-save {
            background-color: #007bff;
            color: white;
        }
        .btn-save:hover {
            background-color: #0069d9;
        }
    </style>
</head>
<body>
    <div class="main-container">
        <button class="close-btn" onclick="window.close()" title="Tutup Jendela">
            <i class="fas fa-times"></i>
        </button>
        <header class="header">
            <h1><i class="fas fa-running me-3"></i>Hasil Tes NAPFA</h1>
            <span class="status-badge">
                <i class="fas fa-check-circle"></i>
                Dokumen Final
            </span>
        </header>
        <div class="content">
            <?php if (isset($_GET['success'])): ?>
                <div class="alert-success">
                    <i class="fas fa-check-circle"></i>Data berhasil diperbarui!
                </div>
            <?php endif; ?>

            <div class="patient-info">
                <h2><i class="fas fa-user-injured me-2"></i>Informasi Pasien</h2>
                <p><strong>Nama Lengkap:</strong> <?= htmlspecialchars($pasien['nm_pasien']) ?></p>
                <p><strong>No. Rekam Medis:</strong> <?= htmlspecialchars($no_rkm_medis) ?></p>
                <p><strong>Jenis Kelamin & Umur:</strong> <?= $jenis_kelamin ?>, <?= htmlspecialchars($pasien['umur']) ?> Tahun</p>
                <p><strong>Asal Perusahaan:</strong> <?= htmlspecialchars($pasien['perusahaan']) ?></p>
            </div>

            <!-- Form untuk mode edit -->
            <form id="napfaForm" method="POST" action="">
                <input type="hidden" name="action" value="update_napfa">
                <input type="hidden" name="napfa_id" value="<?= $data_napfa['id'] ?>">

                <div class="data-section">
                    <h3 class="section-title"><i class="fas fa-clipboard-list"></i>Informasi Tes</h3>
                    <div class="data-grid">
                        <div class="data-item">
                            <label>Tanggal Tes</label>
                            <div class="view-value"><?= date('d F Y', strtotime($data_napfa['tanggal_test'])) ?></div>
                            <input type="date" class="edit-value" name="tanggal_test" value="<?= $data_napfa['tanggal_test'] ?>" style="display:none;">
                        </div>
                        <div class="data-item">
                            <label>Dokter Pemeriksa</label>
                            <div class="view-value"><?= !empty($data_napfa['nama_dokter_pemeriksa']) ? htmlspecialchars($data_napfa['nama_dokter_pemeriksa']) : 'Tidak Diketahui' ?></div>
                            <select class="edit-value" name="dokter_pemeriksa" style="display:none;">
                                <option value="">-- Pilih Dokter --</option>
                                <?php while($dokter = $result_dokter->fetch_assoc()): ?>
                                    <option value="<?= htmlspecialchars($dokter['nik']) ?>" <?= ($data_napfa['dokter_pemeriksa'] == $dokter['nik']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($dokter['nama']) ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="data-section">
                    <h3 class="section-title"><i class="fas fa-weight"></i>Antropometri</h3>
                    <div class="data-grid">
                        <div class="data-item">
                            <label>Tinggi Badan (cm)</label>
                            <div class="view-value"><?= number_format($data_napfa['tinggi_badan'], 2) ?></div>
                            <input type="number" step="0.01" class="edit-value" name="tinggi_badan" value="<?= $data_napfa['tinggi_badan'] ?>" style="display:none;">
                        </div>
                        <div class="data-item">
                            <label>Berat Badan (kg)</label>
                            <div class="view-value"><?= number_format($data_napfa['berat_badan'], 2) ?></div>
                            <input type="number" step="0.01" class="edit-value" name="berat_badan" value="<?= $data_napfa['berat_badan'] ?>" style="display:none;">
                        </div>
                        <div class="data-item">
                            <label>Indeks Massa Tubuh (IMT)</label>
                            <div class="view-value"><?= number_format($data_napfa['imt'], 2) ?></div>
                            <input type="number" step="0.01" class="edit-value" name="imt" value="<?= $data_napfa['imt'] ?>" style="display:none;">
                        </div>
                        <div class="data-item">
                            <label>Lingkar Perut (cm)</label>
                            <div class="view-value"><?= !empty($data_napfa['lingkar_perut']) ? number_format($data_napfa['lingkar_perut'], 2) : '-' ?></div>
                            <input type="number" step="0.01" class="edit-value" name="lingkar_perut" value="<?= $data_napfa['lingkar_perut'] ?>" style="display:none;">
                        </div>
                    </div>
                </div>

                <div class="data-section">
                    <h3 class="section-title"><i class="fas fa-trophy"></i>Hasil Tes NAPFA</h3>
                    <div class="data-grid-table">
                        <div class="data-item">
                            <table class="results-table">
                                <thead>
                                    <tr>
                                        <th>Tes</th>
                                        <th>Hasil</th>
                                        <th>Skor</th>
                                        <th>Keterangan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td><strong>Sit Up</strong></td>
                                        <td>
                                            <span class="view-value"><?= $data_napfa['sit_up'] ?> kali</span>
                                            <input type="number" class="edit-value" name="sit_up" value="<?= $data_napfa['sit_up'] ?>" style="display:none; width: 80px;">
                                        </td>
                                        <td>
                                            <span class="view-value score-badge <?= ($data_napfa['sit_up_score'] >= 3) ? 'score-high' : (($data_napfa['sit_up_score'] >= 2) ? 'score-medium' : 'score-low') ?>"><?= $data_napfa['sit_up_score'] ?></span>
                                            <select class="edit-value" name="sit_up_score" style="display:none; width: 80px;">
                                                <option value="1" <?= ($data_napfa['sit_up_score'] == 1) ? 'selected' : '' ?>>1</option>
                                                <option value="2" <?= ($data_napfa['sit_up_score'] == 2) ? 'selected' : '' ?>>2</option>
                                                <option value="3" <?= ($data_napfa['sit_up_score'] == 3) ? 'selected' : '' ?>>3</option>
                                                <option value="4" <?= ($data_napfa['sit_up_score'] == 4) ? 'selected' : '' ?>>4</option>
                                                <option value="5" <?= ($data_napfa['sit_up_score'] == 5) ? 'selected' : '' ?>>5</option>
                                            </select>
                                        </td>
                                        <td>
                                            <span class="view-value"><?= !empty($data_napfa['sit_up_keterangan']) ? htmlspecialchars($data_napfa['sit_up_keterangan']) : '-' ?></span>
                                            <textarea class="edit-value" name="sit_up_keterangan" style="display:none;"><?= htmlspecialchars($data_napfa['sit_up_keterangan']) ?></textarea>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td><strong>Sit and Reach</strong></td>
                                        <td>
                                            <span class="view-value"><?= number_format($data_napfa['sit_reach'], 2) ?> cm</span>
                                            <input type="number" step="0.01" class="edit-value" name="sit_reach" value="<?= $data_napfa['sit_reach'] ?>" style="display:none; width: 80px;">
                                        </td>
                                        <td>
                                            <span class="view-value score-badge <?= ($data_napfa['sit_reach_score'] >= 3) ? 'score-high' : (($data_napfa['sit_reach_score'] >= 2) ? 'score-medium' : 'score-low') ?>"><?= $data_napfa['sit_reach_score'] ?></span>
                                            <select class="edit-value" name="sit_reach_score" style="display:none; width: 80px;">
                                                <option value="1" <?= ($data_napfa['sit_reach_score'] == 1) ? 'selected' : '' ?>>1</option>
                                                <option value="2" <?= ($data_napfa['sit_reach_score'] == 2) ? 'selected' : '' ?>>2</option>
                                                <option value="3" <?= ($data_napfa['sit_reach_score'] == 3) ? 'selected' : '' ?>>3</option>
                                                <option value="4" <?= ($data_napfa['sit_reach_score'] == 4) ? 'selected' : '' ?>>4</option>
                                                <option value="5" <?= ($data_napfa['sit_reach_score'] == 5) ? 'selected' : '' ?>>5</option>
                                            </select>
                                        </td>
                                        <td>
                                            <span class="view-value"><?= !empty($data_napfa['sit_reach_keterangan']) ? htmlspecialchars($data_napfa['sit_reach_keterangan']) : '-' ?></span>
                                            <textarea class="edit-value" name="sit_reach_keterangan" style="display:none;"><?= htmlspecialchars($data_napfa['sit_reach_keterangan']) ?></textarea>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td><strong>Push Up</strong></td>
                                        <td>
                                            <span class="view-value"><?= $data_napfa['push_up'] ?> kali</span>
                                            <input type="number" class="edit-value" name="push_up" value="<?= $data_napfa['push_up'] ?>" style="display:none; width: 80px;">
                                        </td>
                                        <td>
                                            <span class="view-value score-badge <?= ($data_napfa['push_up_score'] >= 3) ? 'score-high' : (($data_napfa['push_up_score'] >= 2) ? 'score-medium' : 'score-low') ?>"><?= $data_napfa['push_up_score'] ?></span>
                                            <select class="edit-value" name="push_up_score" style="display:none; width: 80px;">
                                                <option value="1" <?= ($data_napfa['push_up_score'] == 1) ? 'selected' : '' ?>>1</option>
                                                <option value="2" <?= ($data_napfa['push_up_score'] == 2) ? 'selected' : '' ?>>2</option>
                                                <option value="3" <?= ($data_napfa['push_up_score'] == 3) ? 'selected' : '' ?>>3</option>
                                                <option value="4" <?= ($data_napfa['push_up_score'] == 4) ? 'selected' : '' ?>>4</option>
                                                <option value="5" <?= ($data_napfa['push_up_score'] == 5) ? 'selected' : '' ?>>5</option>
                                            </select>
                                        </td>
                                        <td>
                                            <span class="view-value"><?= !empty($data_napfa['push_up_keterangan']) ? htmlspecialchars($data_napfa['push_up_keterangan']) : '-' ?></span>
                                            <textarea class="edit-value" name="push_up_keterangan" style="display:none;"><?= htmlspecialchars($data_napfa['push_up_keterangan']) ?></textarea>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td><strong>Broad Jump</strong></td>
                                        <td>
                                            <span class="view-value"><?= number_format($data_napfa['broad_jump'], 2) ?> cm</span>
                                            <input type="number" step="0.01" class="edit-value" name="broad_jump" value="<?= $data_napfa['broad_jump'] ?>" style="display:none; width: 80px;">
                                        </td>
                                        <td>
                                            <span class="view-value score-badge <?= ($data_napfa['broad_jump_score'] >= 3) ? 'score-high' : (($data_napfa['broad_jump_score'] >= 2) ? 'score-medium' : 'score-low') ?>"><?= $data_napfa['broad_jump_score'] ?></span>
                                            <select class="edit-value" name="broad_jump_score" style="display:none; width: 80px;">
                                                <option value="1" <?= ($data_napfa['broad_jump_score'] == 1) ? 'selected' : '' ?>>1</option>
                                                <option value="2" <?= ($data_napfa['broad_jump_score'] == 2) ? 'selected' : '' ?>>2</option>
                                                <option value="3" <?= ($data_napfa['broad_jump_score'] == 3) ? 'selected' : '' ?>>3</option>
                                                <option value="4" <?= ($data_napfa['broad_jump_score'] == 4) ? 'selected' : '' ?>>4</option>
                                                <option value="5" <?= ($data_napfa['broad_jump_score'] == 5) ? 'selected' : '' ?>>5</option>
                                            </select>
                                        </td>
                                        <td>
                                            <span class="view-value"><?= !empty($data_napfa['broad_jump_keterangan']) ? htmlspecialchars($data_napfa['broad_jump_keterangan']) : '-' ?></span>
                                            <textarea class="edit-value" name="broad_jump_keterangan" style="display:none;"><?= htmlspecialchars($data_napfa['broad_jump_keterangan']) ?></textarea>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td><strong>Shuttle Run</strong></td>
                                        <td>
                                            <span class="view-value"><?= number_format($data_napfa['shuttle_run'], 2) ?> detik</span>
                                            <input type="number" step="0.1" min="0" class="edit-value" name="shuttle_run" value="<?= $data_napfa['shuttle_run'] ?>" placeholder="Detik, contoh 12.2" style="display:none; width: 120px;">
                                        </td>
                                        <td>
                                            <span class="view-value score-badge <?= ($data_napfa['shuttle_run_score'] >= 3) ? 'score-high' : (($data_napfa['shuttle_run_score'] >= 2) ? 'score-medium' : 'score-low') ?>"><?= $data_napfa['shuttle_run_score'] ?></span>
                                            <select class="edit-value" name="shuttle_run_score" style="display:none; width: 80px;">
                                                <option value="1" <?= ($data_napfa['shuttle_run_score'] == 1) ? 'selected' : '' ?>>1</option>
                                                <option value="2" <?= ($data_napfa['shuttle_run_score'] == 2) ? 'selected' : '' ?>>2</option>
                                                <option value="3" <?= ($data_napfa['shuttle_run_score'] == 3) ? 'selected' : '' ?>>3</option>
                                                <option value="4" <?= ($data_napfa['shuttle_run_score'] == 4) ? 'selected' : '' ?>>4</option>
                                                <option value="5" <?= ($data_napfa['shuttle_run_score'] == 5) ? 'selected' : '' ?>>5</option>
                                            </select>
                                        </td>
                                        <td>
                                            <span class="view-value"><?= !empty($data_napfa['shuttle_run_keterangan']) ? htmlspecialchars($data_napfa['shuttle_run_keterangan']) : '-' ?></span>
                                            <textarea class="edit-value" name="shuttle_run_keterangan" style="display:none;"><?= htmlspecialchars($data_napfa['shuttle_run_keterangan']) ?></textarea>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td><strong>Rockport 1.609 meter</strong></td>
                                        <td>
                                            <span class="view-value"><?= $data_napfa['run_walk_time'] ?></span>
                                            <input type="text" class="edit-value" name="run_walk_time" value="<?= $data_napfa['run_walk_time'] ?>" placeholder="MM:SS, contoh 10:49" title="Gunakan format MM:SS, contoh 10:49" maxlength="5" style="display:none; width: 140px;">
                                        </td>
                                        <td>
                                            <span class="view-value score-badge <?= ($data_napfa['run_walk_score'] >= 3) ? 'score-high' : (($data_napfa['run_walk_score'] >= 2) ? 'score-medium' : 'score-low') ?>"><?= $data_napfa['run_walk_score'] ?></span>
                                            <select class="edit-value" name="run_walk_score" style="display:none; width: 80px;">
                                                <option value="1" <?= ($data_napfa['run_walk_score'] == 1) ? 'selected' : '' ?>>1</option>
                                                <option value="2" <?= ($data_napfa['run_walk_score'] == 2) ? 'selected' : '' ?>>2</option>
                                                <option value="3" <?= ($data_napfa['run_walk_score'] == 3) ? 'selected' : '' ?>>3</option>
                                                <option value="4" <?= ($data_napfa['run_walk_score'] == 4) ? 'selected' : '' ?>>4</option>
                                                <option value="5" <?= ($data_napfa['run_walk_score'] == 5) ? 'selected' : '' ?>>5</option>
                                            </select>
                                        </td>
                                        <td>
                                            <span class="view-value"><?= !empty($data_napfa['run_walk_keterangan']) ? htmlspecialchars($data_napfa['run_walk_keterangan']) : '-' ?></span>
                                            <textarea class="edit-value" name="run_walk_keterangan" style="display:none;"><?= htmlspecialchars($data_napfa['run_walk_keterangan']) ?></textarea>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                            
                            <div class="total-score">
                                Total Skor: 
                                <span class="view-value"><?= $data_napfa['total_score'] ?></span>
                                <input type="number" class="edit-value" name="total_score" value="<?= $data_napfa['total_score'] ?>" style="display:none; width: 80px; border: none; background: transparent; font-weight: 700; font-size: 1.3rem;">
                                
                                <span class="kategori-badge view-value" style="background-color: <?= $kategori_color ?>;">
                                    <?= htmlspecialchars($data_napfa['kategori']) ?>
                                </span>
                                <!-- PERUBAHAN: Dropdown kategori diubah ke medali -->
                                <select class="edit-value" name="kategori" style="display:none; margin-left: 15px; padding: 8px 20px; border-radius: 20px; font-weight: 600; font-size: 1.1rem;">
                                    <option value="Gold" <?= ($data_napfa['kategori'] == 'Gold') ? 'selected' : '' ?>>Gold</option>
                                    <option value="Silver" <?= ($data_napfa['kategori'] == 'Silver') ? 'selected' : '' ?>>Silver</option>
                                    <option value="Bronze" <?= ($data_napfa['kategori'] == 'Bronze') ? 'selected' : '' ?>>Bronze</option>
                                    <option value="Tidak Masuk Kategori" <?= ($data_napfa['kategori'] == 'Tidak Masuk Kategori') ? 'selected' : '' ?>>Tidak Masuk Kategori</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Container untuk tombol aksi di bawah -->
                <div class="action-buttons-container" id="actionButtonsContainer">
                    <!-- Tombol akan di-generate oleh JavaScript -->
                </div>
            </form>

            <div class="info-text">
                <i class="fas fa-info-circle"></i> <strong>Keterangan:</strong> 
                NAPFA (National Physical Fitness Award) adalah tes kebugaran jasmani yang mengukur berbagai aspek kebugaran termasuk kekuatan otot, fleksibilitas, daya tahan kardiovaskular, dan komposisi tubuh. 
                Skor berkisar dari 1-5 untuk setiap tes, dengan total skor maksimal 30. Kategori ditentukan berdasarkan total skor yang diperoleh.
            </div>
        </div>
    </div>

    <script>
        let isEditMode = false;
        const isNapfaLocked = <?= json_encode($is_napfa_locked) ?>;

        function toggleEditMode() {
            if (isNapfaLocked) {
                return;
            }
            isEditMode = !isEditMode;
            const form = document.getElementById('napfaForm');
            const viewElements = form.querySelectorAll('.view-value');
            const editElements = form.querySelectorAll('.edit-value');
            const actionButtonsContainer = document.getElementById('actionButtonsContainer');

            if (isEditMode) {
                // Masuk mode edit
                viewElements.forEach(el => el.style.display = 'none');
                editElements.forEach(el => el.style.display = 'block');
                
                actionButtonsContainer.innerHTML = `
                    <button type="button" class="btn btn-cancel" onclick="toggleEditMode()">
                        <i class="fas fa-times"></i> Batal
                    </button>
                    <button type="submit" form="napfaForm" class="btn btn-save">
                        <i class="fas fa-save"></i> Simpan Perubahan
                    </button>
                `;
            } else {
                // Keluar mode edit
                viewElements.forEach(el => el.style.display = 'block');
                editElements.forEach(el => el.style.display = 'none');

                actionButtonsContainer.innerHTML = `
                    <button type="button" class="btn btn-edit" onclick="toggleEditMode()">
                        <i class="fas fa-edit"></i> Edit Data
                    </button>
                `;
            }
        }

        // Inisialisasi tampilan awal
        document.addEventListener('DOMContentLoaded', function() {
            // Sembunyikan semua elemen edit saat halaman dimuat
            document.querySelectorAll('.edit-value').forEach(el => el.style.display = 'none');
            
            // Tampilkan tombol Edit di container bawah
            const actionButtonsContainer = document.getElementById('actionButtonsContainer');
            actionButtonsContainer.innerHTML = isNapfaLocked
                ? '<div class="alert alert-info mb-0">Hasil NAPFA sudah direkomendasikan dan tidak dapat diubah.</div>'
                : `
                    <button type="button" class="btn btn-edit" onclick="toggleEditMode()">
                        <i class="fas fa-edit"></i> Edit Data
                    </button>
                `;
        });
    </script>
</body>
</html>
