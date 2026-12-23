<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Cek Sesi dan Redirect jika Belum Login
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Cek role dan redirect
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// Fungsi untuk menghitung Harvard Index dengan dua metode
function hitungHarvardIndexDuaMetode($metode, $waktu_tempuh_detik, $d1, $d2 = 0, $d3 = 0) {
    if ($metode == 'lambat') {
        // Rumus Cara Lambat (Harvard Step Test Klasik)
        if (($d1 + $d2 + $d3) == 0) return 0;
        $harvard_index = ($waktu_tempuh_detik * 100) / (2 * ($d1 + $d2 + $d3));
    } else {
        // Rumus Cara Cepat (Rumus Modifikasi)
        if ($d1 == 0) return 0;
        $harvard_index = ($waktu_tempuh_detik * 100) / (5.5 * $d1);
    }
    return round($harvard_index, 2);
}

// Fungsi untuk menentukan kategori berdasarkan metode
function tentukanKategoriDuaMetode($harvard_index, $metode) {
    if ($metode == 'lambat') {
        // Kategori Rumus Cara Lambat - DISESUAIKAN agar konsisten
        if ($harvard_index < 55) return 'Kurang';
        elseif ($harvard_index <= 64) return 'Cukup';
        elseif ($harvard_index <= 79) return 'Baik';
        elseif ($harvard_index >= 80) return 'Sangat Baik';
        else return 'Tidak Terdefinisi';
    } else {
        // Kategori Rumus Cara Cepat (Modifikasi)
        if ($harvard_index > 96) return 'Sangat Baik';
        elseif ($harvard_index >= 83) return 'Baik';
        elseif ($harvard_index >= 68) return 'Cukup';
        elseif ($harvard_index >= 54) return 'Kurang';
        else return 'Kurang';
    }
}

include '../conf/koneksi.php';

// Inisialisasi variabel
 $notif = '';
 $edit_id = isset($_GET['edit_id']) ? (int)$_GET['edit_id'] : 0;
 $delete_id = isset($_GET['delete_id']) ? (int)$_GET['delete_id'] : 0;

// Proses Hapus Data
if ($delete_id > 0) {
    try {
        // Cek apakah data ada
        $check_data = $koneksi->prepare("SELECT id FROM harvard_step_test WHERE id = ?");
        $check_data->bind_param("i", $delete_id);
        $check_data->execute();
        $result = $check_data->get_result();
        
        if ($result->num_rows === 0) {
            throw new Exception("Data tidak ditemukan");
        }
        
        // Hapus data
        $delete_query = $koneksi->prepare("DELETE FROM harvard_step_test WHERE id = ?");
        $delete_query->bind_param("i", $delete_id);
        
        if (!$delete_query->execute()) {
            throw new Exception("Gagal menghapus data: " . $delete_query->error);
        }
        
        $_SESSION['success_message'] = 'Data Harvard Step Test berhasil dihapus';
        header("Location: input_harvard.php?tab=hasil");
        exit;
        
    } catch (Exception $e) {
        $_SESSION['error_message'] = $e->getMessage();
        header("Location: input_harvard.php?tab=hasil");
        exit;
    }
}

// Jika ID tidak valid, redirect ke halaman utama
if ($edit_id <= 0) {
    $_SESSION['error_message'] = 'ID tidak valid';
    header("Location: input_harvard.php?tab=hasil");
    exit;
}

// Proses Form Submission (POST) untuk Edit
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit'])) {
    try {
        // Process all fields from form
        $id = $_POST['id'] ?? 0;
        $no_rkm_medis = $_POST['no_rkm_medis'] ?? '';
        $tanggal_periksa = $_POST['tanggal_periksa'] ?? date('Y-m-d');
        
        // New fields
        $ukuran_bangku = $_POST['ukuran_bangku'] ?? 0;
        
        // Pemeriksaan Denyut & Tekanan Darah
        $td_sebelum = $_POST['td_sebelum'] ?? '0/0';
        $nadi_awal = $_POST['nadi_awal'] ?? 0;
        $td_sesudah = $_POST['td_sesudah'] ?? '0/0';
        $nadi_sesudah = $_POST['nadi_sesudah'] ?? 0;
        
        // Data untuk Harvard Step Test
        $d1 = $_POST['d1'] ?? 0; // denyut 1-1.5 menit
        $d2 = $_POST['d2'] ?? 0; // denyut 2-2.5 menit
        $d3 = $_POST['d3'] ?? 0; // denyut 3-3.5 menit
        
        // Waktu Tempuh
        $waktu_tempuh_menit = $_POST['waktu_tempuh_menit'] ?? 0;
        $waktu_tempuh_detik = $_POST['waktu_tempuh_detik'] ?? 0;
        
        // Hitung durasi di sisi server
        $durasi_detik = ($waktu_tempuh_menit * 60) + $waktu_tempuh_detik;
        
        // Metode perhitungan
        $metode = $_POST['metode'] ?? 'lambat';
        
        // Hitung Harvard Index sesuai metode
        $harvard_index = hitungHarvardIndexDuaMetode($metode, $durasi_detik, $d1, $d2, $d3);
        
        // Tentukan kategori kebugaran sesuai metode
        $kategori_kebugaran = tentukanKategoriDuaMetode($harvard_index, $metode);
        
        // Get patient data for additional fields
        $patient_data = $koneksi->prepare("SELECT p.nm_pasien, p.no_ktp, p.jk, p.tmp_lahir, p.tgl_lahir 
                                          FROM pasien p WHERE p.no_rkm_medis = ?");
        $patient_data->bind_param('s', $no_rkm_medis);
        $patient_data->execute();
        $patient_result = $patient_data->get_result();
        $patient = $patient_result->fetch_assoc();
        
        // Get doctor's full name
        $dokter_nik = $_SESSION['nik'] ?? '';
        $petugas = $_SESSION['user'] ?? ''; // Default ke username
        
        if (!empty($dokter_nik)) {
            $query_dokter = $koneksi->prepare("SELECT nama FROM dokter WHERE nik = ?");
            $query_dokter->bind_param('s', $dokter_nik);
            $query_dokter->execute();
            $result_dokter = $query_dokter->get_result();
            if ($result_dokter->num_rows > 0) {
                $data_dokter = $result_dokter->fetch_assoc();
                $petugas = $data_dokter['nama'];
            }
        }
        
        // Update data in harvard_step_test table
        $sql = "UPDATE harvard_step_test SET 
            no_rkm_medis = ?, nama = ?, nik = ?, umur = ?, jenis_kelamin = ?, 
            ukuran_bangku = ?, 
            td_sebelum = ?, nadi_sebelum = ?, td_sesudah = ?, nadi_sesudah = ?,
            d1 = ?, d2 = ?, d3 = ?, waktu_tempuh_detik = ?, harvard_index = ?, kategori_hasil = ?, 
            tanggal_pemeriksaan = ?, petugas = ?
            WHERE id = ?";

        $stmt = $koneksi->prepare($sql);
        if (!$stmt) {
            throw new Exception("Error preparing update: " . $koneksi->error);
        }

        // Format data for database
        $nama_pasien = $patient['nm_pasien'] ?? '';
        $nik = $patient['no_ktp'] ?? '';
        $jenis_kelamin = ($patient['jk'] == 'L' ? 'Laki-laki' : 'Perempuan');
        $usia = date('Y') - date('Y', strtotime($patient['tgl_lahir']));

        // PERBAIKAN: Mengubah tipe parameter bind_param untuk menyesuaikan dengan struktur tabel
        $stmt->bind_param(
            'sssisisissiiiidsssi',
            $no_rkm_medis, $nama_pasien, $nik, $usia, $jenis_kelamin, $ukuran_bangku,
            $td_sebelum, $nadi_awal, $td_sesudah, $nadi_sesudah,
            $d1, $d2, $d3, $durasi_detik, $harvard_index, $kategori_kebugaran, $tanggal_periksa, $petugas, $id
        );

        if (!$stmt->execute()) {
            throw new Exception("Error executing update: " . $stmt->error);
        }

        $_SESSION['success_message'] = 'Data Harvard Step Test berhasil diperbarui';
        header("Location: input_harvard.php?tab=hasil");
        exit; // Hentikan eksekusi setelah redirect

    } catch (Exception $e) {
        $_SESSION['error_message'] = $e->getMessage();
        error_log("Harvard Test Update Error: " . $e->getMessage());
        // Tidak redirect, biarkan form ditampilkan lagi dengan pesan error
    }
}

// Ambil data Harvard Step Test berdasarkan ID
 $query = "SELECT h.*, p.nm_pasien, p.no_ktp, p.jk, p.tgl_lahir,
                 TIMESTAMPDIFF(YEAR, p.tgl_lahir, CURDATE()) AS usia_hitung
          FROM harvard_step_test h 
          JOIN pasien p ON h.no_rkm_medis = p.no_rkm_medis
          WHERE h.id = ?";

 $stmt = $koneksi->prepare($query);
 $stmt->bind_param("i", $edit_id);
 $stmt->execute();
 $result = $stmt->get_result();

if ($result->num_rows === 0) {
    $_SESSION['error_message'] = 'Data tidak ditemukan';
    header("Location: input_harvard.php?tab=hasil");
    exit;
}

 $data = $result->fetch_assoc();

// PERBAIKAN: Tentukan metode dari kategori yang ada
 $metode = 'lambat'; // Default
if (in_array($data['kategori_hasil'], ['Sangat Baik', 'Baik', 'Cukup', 'Kurang'])) {
    $metode = 'cepat';
}

// PERBAIKAN: Cek apakah td_sebelum dan td_sesudah memiliki format yang benar sebelum di-explode
 $td_sistolik_sebelum = $td_diastolik_sebelum = 0;
 $td_sistolik_sesudah = $td_diastolik_sesudah = 0;

if (!empty($data['td_sebelum']) && strpos($data['td_sebelum'], '/') !== false) {
    list($td_sistolik_sebelum, $td_diastolik_sebelum) = explode('/', $data['td_sebelum']);
} else {
    // Jika format tidak sesuai, gunakan nilai default atau tampilkan pesan error
    $td_sistolik_sebelum = $data['td_sebelum'] ?? 0;
    $td_diastolik_sebelum = 0;
}

if (!empty($data['td_sesudah']) && strpos($data['td_sesudah'], '/') !== false) {
    list($td_sistolik_sesudah, $td_diastolik_sesudah) = explode('/', $data['td_sesudah']);
} else {
    // Jika format tidak sesuai, gunakan nilai default atau tampilkan pesan error
    $td_sistolik_sesudah = $data['td_sesudah'] ?? 0;
    $td_diastolik_sesudah = 0;
}

// Format waktu tempuh
 $waktu_menit = floor($data['waktu_tempuh_detik'] / 60);
 $waktu_detik = $data['waktu_tempuh_detik'] % 60;

// PERBAIKAN: Berikan nilai default untuk usia_hitung jika tidak ada
 $usia_hitung = isset($data['usia_hitung']) ? $data['usia_hitung'] : $data['umur'];

// Tampilkan notifikasi dari session jika ada
if (isset($_SESSION['success_message'])) {
    $notif = '<div class="alert alert-success">' . $_SESSION['success_message'] . '</div>';
    unset($_SESSION['success_message']);
}
if (isset($_SESSION['error_message'])) {
    $notif = '<div class="alert alert-danger">' . $_SESSION['error_message'] . '</div>';
    unset($_SESSION['error_message']);
}

include 'header_dokter.php';
include 'sidebar_dokter.php';
include 'navbar_dokter.php';
?>

<!-- Begin Page Content -->
<div class="container-fluid">
    <!-- Page Heading -->
    <h1 class="h3 mb-4 text-gray-800"><i class="fas fa-edit mr-2"></i>Edit Data Harvard Step Test</h1>
    
    <?= $notif ?>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">
                <i class="fas fa-running mr-1"></i> Form Edit Harvard Step Test
            </h6>
        </div>
        <div class="card-body">
            <form method="post" id="harvardForm">
                <input type="hidden" name="id" value="<?= $edit_id ?>">
                <input type="hidden" name="no_rkm_medis" value="<?= htmlspecialchars($data['no_rkm_medis']) ?>">
                <input type="hidden" name="jenis_kelamin" value="<?= htmlspecialchars($data['jenis_kelamin'] == 'Laki-laki' ? 'L' : 'P') ?>">
                <input type="hidden" name="usia" value="<?= htmlspecialchars($usia_hitung) ?>">
                
                <div class="form-row">
                    <div class="col-md-3 mb-3">
                        <label>No. Rekam Medis</label>
                        <input type="text" class="form-control" value="<?= htmlspecialchars($data['no_rkm_medis']) ?>" readonly>
                    </div>
                    <div class="col-md-3 mb-3">
                        <label>Nama Pasien</label>
                        <input type="text" class="form-control" value="<?= htmlspecialchars($data['nm_pasien']) ?>" readonly>
                    </div>
                    <div class="col-md-2 mb-3">
                        <label>No. KTP</label>
                        <input type="text" class="form-control" value="<?= htmlspecialchars($data['no_ktp']) ?>" readonly>
                    </div>
                    <div class="col-md-2 mb-3">
                        <label>Jenis Kelamin</label>
                        <input type="text" class="form-control" value="<?= htmlspecialchars($data['jenis_kelamin']) ?>" readonly>
                    </div>
                    <div class="col-md-2 mb-3">
                        <label>Usia</label>
                        <input type="text" class="form-control" value="<?= htmlspecialchars($usia_hitung) ?> tahun" readonly>
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Tanggal Pemeriksaan</label>
                    <input type="date" name="tanggal_periksa" class="form-control" value="<?= htmlspecialchars($data['tanggal_pemeriksaan']) ?>" required>
                </div>

                <div class="form-section">
                    <h5>DATA PENGUKURAN AWAL</h5>
                    <div class="row">
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>Ukuran Bangku (cm)</label>
                                <input type="number" name="ukuran_bangku" id="ukuran_bangku" class="form-control" value="<?= htmlspecialchars($data['ukuran_bangku']) ?>" min="30" max="70" required>
                                <small class="form-text text-muted">Tinggi bangku untuk step test</small>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="form-section">
                    <h5>PEMERIKSAAN DENYUT & TEKANAN DARAH</h5>
                    <div class="row">
                        <div class="col-md-12">
                            <h6 class="text-primary">Sebelum Beraktifitas</h6>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>TD (mmHg)</label>
                                <input type="text" name="td_sebelum" id="td_sebelum" class="form-control" value="<?= htmlspecialchars($data['td_sebelum']) ?>" placeholder="Contoh: 120/80" pattern="\d+\/\d+" required>
                                <small class="form-text text-muted">Format: Sistolik/Diastolik (contoh: 120/80)</small>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>Nadi (/menit)</label>
                                <input type="number" name="nadi_awal" id="nadi_awal" class="form-control" value="<?= htmlspecialchars($data['nadi_sebelum']) ?>" min="40" max="200" required>
                                <small class="form-text text-muted">Rentang normal: 60-100 x/menit</small>
                            </div>
                        </div>
                    </div>

                    <div class="row mt-4">
                        <div class="col-md-12">
                            <h6 class="text-primary">Sesudah Beraktifitas</h6>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>TD (mmHg)</label>
                                <input type="text" name="td_sesudah" id="td_sesudah" class="form-control" value="<?= htmlspecialchars($data['td_sesudah']) ?>" placeholder="Contoh: 130/85" pattern="\d+\/\d+" required>
                                <small class="form-text text-muted">Format: Sistolik/Diastolik (contoh: 130/85)</small>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>Nadi (/menit)</label>
                                <input type="number" name="nadi_sesudah" id="nadi_sesudah" class="form-control" value="<?= htmlspecialchars($data['nadi_sesudah']) ?>" min="40" max="200" required>
                                <small class="form-text text-muted">Denyut nadi setelah aktifitas</small>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="form-section">
                    <h5>WAKTU TEMPUH</h5>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Waktu Tempuh Peserta</label>
                                <div class="row">
                                    <div class="col">
                                        <input type="number" name="waktu_tempuh_menit" id="waktu_tempuh_menit" class="form-control" value="<?= htmlspecialchars($waktu_menit) ?>" min="0" max="10" required>
                                    </div>
                                    <div class="col">
                                        <input type="number" name="waktu_tempuh_detik" id="waktu_tempuh_detik" class="form-control" value="<?= htmlspecialchars($waktu_detik) ?>" min="0" max="59" required>
                                    </div>
                                </div>
                                <small class="form-text text-muted">Format menit:detik, misal 03:00</small>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Durasi Total (detik)</label>
                                <input type="text" id="durasi_detik_display" class="form-control" value="<?= htmlspecialchars($data['waktu_tempuh_detik']) ?> detik" readonly>
                                <small class="form-text text-muted">Otomatis dihitung dari waktu tempuh</small>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="form-section">
                    <h5>PEMERIKSAAN DENYUT NADI SAAT PEMULIHAN</h5>
                    <div class="row">
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>Denyut pada 1.0–1.5 menit (jumlah denyut selama 30 detik)</label>
                                <input type="number" name="d1" id="d1" class="form-control" value="<?= htmlspecialchars($data['d1']) ?>" min="0" required>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>Denyut pada 2.0–2.5 menit (jumlah denyut selama 30 detik)</label>
                                <input type="number" name="d2" id="d2" class="form-control" value="<?= htmlspecialchars($data['d2']) ?>" min="0" required>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>Denyut pada 3.0–3.5 menit (jumlah denyut selama 30 detik)</label>
                                <input type="number" name="d3" id="d3" class="form-control" value="<?= htmlspecialchars($data['d3']) ?>" min="0" required>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="form-section">
                    <h5>PILIH METODE PERHITUNGAN</h5>
                    <div class="row">
                        <div class="col-md-12 text-center">
                            <button type="button" class="btn btn-primary btn-lg m-2" data-toggle="modal" data-target="#kalkulatorModal">
                                <i class="fas fa-calculator mr-2"></i> Buka Kalkulator
                            </button>
                        </div>
                    </div>
                    <div class="row mt-3">
                        <div class="col-md-12 text-center">
                            <small class="text-muted">
                                Klik tombol di atas untuk membuka kalkulator Harvard Step Test
                            </small>
                        </div>
                    </div>
                </div>

                <div class="form-section">
                    <h5>HASIL PERHITUNGAN</h5>
                    <div class="row">
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>Metode</label>
                                <input type="text" id="metode_display" class="form-control" value="<?= $metode == 'lambat' ? 'Cara Lambat' : 'Cara Cepat' ?>" readonly>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>Harvard Index</label>
                                <input type="text" id="harvard_index_display" class="form-control" value="<?= htmlspecialchars($data['harvard_index']) ?>" readonly>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>Kategori Kebugaran</label>
                                <input type="text" id="kategori_kebugaran_display" class="form-control" value="<?= htmlspecialchars($data['kategori_hasil']) ?>" readonly>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="d-flex justify-content-between">
                    <button type="submit" name="submit" class="btn btn-primary" id="submitButton">
                        <i class="fas fa-save mr-1"></i> Update
                    </button>
                    <a href="input_harvard.php?tab=hasil" class="btn btn-outline-secondary">
                        <i class="fas fa-arrow-left mr-1"></i> Kembali
                    </a>
                </div>
            </form>
        </div>
    </div>
</div>
<!-- /.container-fluid -->

<!-- Modal Kalkulator -->
<div class="modal fade" id="kalkulatorModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Kalkulator Harvard Step Test</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form id="kalkulatorForm">
                    <div class="form-section">
                        <h5>INPUT DATA</h5>
                        <div class="row">
                            <div class="col-md-12">
                                <div class="form-group">
                                    <label for="kalkulator_waktu_tempuh_detik" class="form-label">Durasi Tes (detik)</label>
                                    <input type="number" class="form-control" id="kalkulator_waktu_tempuh_detik" 
                                           name="kalkulator_waktu_tempuh_detik" required min="1" max="600"
                                           placeholder="Masukkan durasi dalam detik">
                                    <div class="form-text">Durasi tes Harvard Step Test dalam detik (1-600 detik)</div>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-12">
                                <div class="form-group">
                                    <label for="kalkulator_d1" class="form-label">Denyut Nadi 1–1.5 menit</label>
                                    <input type="number" class="form-control" id="kalkulator_d1" 
                                           name="kalkulator_d1" required min="20" max="200"
                                           placeholder="Contoh: 90">
                                </div>
                            </div>
                            <div class="col-md-12">
                                <div class="form-group">
                                    <label for="kalkulator_d2" class="form-label">Denyut Nadi 2–2.5 menit</label>
                                    <input type="number" class="form-control" id="kalkulator_d2" 
                                           name="kalkulator_d2" min="20" max="200"
                                           placeholder="Contoh: 80">
                                </div>
                            </div>
                            <div class="col-md-12">
                                <div class="form-group">
                                    <label for="kalkulator_d3" class="form-label">Denyut Nadi 3–3.5 menit</label>
                                    <input type="number" class="form-control" id="kalkulator_d3" 
                                           name="kalkulator_d3" min="20" max="200"
                                           placeholder="Contoh: 70">
                                </div>
                            </div>
                        </div>
                        <div class="form-text text-center">
                            * Catat denyut nadi selama 30 detik pada menit-menit pemulihan
                        </div>
                    </div>

                    <div class="form-section">
                        <h5>PILIH METODE PERHITUNGAN</h5>
                        <div class="text-center">
                            <div class="d-flex justify-content-center flex-wrap">
                                <button type="button" id="hitungLambat" 
                                        class="btn btn-warning btn-lg btn-method m-2">
                                    <i class="fas fa-clock mr-2"></i> Hitung Cara Lambat
                                </button>
                                <button type="button" id="hitungCepat" 
                                        class="btn btn-success btn-lg btn-method m-2">
                                    <i class="fas fa-bolt mr-2"></i> Hitung Cara Cepat
                                </button>
                            </div>
                            <div class="mt-3">
                                <small class="text-muted">
                                    <strong>Cara Lambat:</strong> Menggunakan semua data denyut nadi (D1, D2, D3)<br>
                                    <strong>Cara Cepat:</strong> Hanya menggunakan denyut nadi 1-1.5 menit (D1)
                                </small>
                            </div>
                        </div>
                    </div>

                    <div class="form-section" id="hasilKalkulator" style="display: none;">
                        <h5>HASIL PERHITUNGAN</h5>
                        <div class="row">
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label>Metode</label>
                                    <input type="text" id="kalkulator_metode_display" class="form-control" readonly>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label>Harvard Index</label>
                                    <input type="text" id="kalkulator_harvard_index_display" class="form-control" readonly>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label>Kategori Kebugaran</label>
                                    <input type="text" id="kalkulator_kategori_display" class="form-control" readonly>
                                </div>
                            </div>
                        </div>
                        <div class="text-center mt-3">
                            <button type="button" id="gunakanHasil" class="btn btn-primary">
                                <i class="fas fa-check mr-1"></i> Gunakan Hasil
                            </button>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<?php require_once 'footer_dokter.php'; ?>

<style>
    .form-section { margin-bottom: 30px; border-bottom: 1px solid #eee; padding-bottom: 20px; }
    .form-section h5 { color: #4e73df; margin-bottom: 20px; }
    .form-group label { font-weight: 600; }
    .form-text {
        font-size: 0.875rem;
        color: #6c757d;
    }
    .is-invalid {
        border-color: #dc3545 !important;
    }
    .is-valid {
        border-color: #28a745 !important;
    }
    .btn-method {
        width: 220px;
        margin: 5px;
    }
</style>

<script>
 $(document).ready(function() {
    // Calculate duration in seconds
    function hitungDurasiDetik() {
        var menit = parseInt($('#waktu_tempuh_menit').val()) || 0;
        var detik = parseInt($('#waktu_tempuh_detik').val()) || 0;
        var totalDetik = (menit * 60) + detik;
        
        $('#durasi_detik_display').val(totalDetik + ' detik');
        
        return totalDetik;
    }

    // Auto-calculate duration when time inputs change
    $('#waktu_tempuh_menit, #waktu_tempuh_detik').on('input', function() {
        hitungDurasiDetik();
    });

    // Real-time validation
    function validateRange(value, min, max) {
        const num = parseFloat(value);
        return !isNaN(num) && num >= min && num <= max;
    }
    
    // Real-time validation on input change
    $('#ukuran_bangku').on('input', function() {
        const value = $(this).val();
        if (value && !validateRange(value, 30, 70)) {
            $(this).addClass('is-invalid');
        } else {
            $(this).removeClass('is-invalid');
        }
    });
    
    $('#nadi_awal, #nadi_sesudah').on('input', function() {
        const value = $(this).val();
        if (value && !validateRange(value, 40, 200)) {
            $(this).addClass('is-invalid');
        } else {
            $(this).removeClass('is-invalid');
        }
    });
    
    $('#waktu_tempuh_menit').on('input', function() {
        const value = $(this).val();
        if (value && !validateRange(value, 0, 10)) {
            $(this).addClass('is-invalid');
        } else {
            $(this).removeClass('is-invalid');
        }
    });
    
    $('#waktu_tempuh_detik').on('input', function() {
        const value = $(this).val();
        if (value && !validateRange(value, 0, 59)) {
            $(this).addClass('is-invalid');
        } else {
            $(this).removeClass('is-invalid');
        }
    });
    
    $('#d1, #d2, #d3').on('input', function() {
        const value = $(this).val();
        if (value && !validateRange(value, 0, 200)) {
            $(this).addClass('is-invalid');
        } else {
            $(this).removeClass('is-invalid');
        }
    });
    
    // Tangani perubahan pada input tekanan darah
    $('#td_sebelum, #td_sesudah').on('input', function() {
        // Validasi format
        if ($(this).val() && !/^\d+\/\d+$/.test($(this).val())) {
            $(this).addClass('is-invalid');
            if ($(this).next('.text-danger').length === 0) {
                $(this).after('<div class="text-danger">Format tekanan darah harus sistolik/diastolik (contoh: 120/80)</div>');
            }
        } else {
            $(this).removeClass('is-invalid');
            $(this).next('.text-danger').remove();
        }
    });
    
    // Kalkulator Modal
    // Salin data dari form utama ke kalkulator saat modal dibuka
    $('#kalkulatorModal').on('show.bs.modal', function() {
        // Ambil data dari form utama
        const waktuMenit = parseInt($('#waktu_tempuh_menit').val()) || 0;
        const waktuDetik = parseInt($('#waktu_tempuh_detik').val()) || 0;
        const totalDetik = (waktuMenit * 60) + waktuDetik;
        
        const d1 = parseInt($('#d1').val()) || 0;
        const d2 = parseInt($('#d2').val()) || 0;
        const d3 = parseInt($('#d3').val()) || 0;
        
        // Isi data ke kalkulator
        $('#kalkulator_waktu_tempuh_detik').val(totalDetik);
        $('#kalkulator_d1').val(d1);
        $('#kalkulator_d2').val(d2);
        $('#kalkulator_d3').val(d3);
        
        // Reset hasil
        $('#hasilKalkulator').hide();
    });
    
    $('#hitungLambat').click(function() {
        const waktu_tempuh_detik = parseInt($('#kalkulator_waktu_tempuh_detik').val()) || 0;
        const d1 = parseInt($('#kalkulator_d1').val()) || 0;
        const d2 = parseInt($('#kalkulator_d2').val()) || 0;
        const d3 = parseInt($('#kalkulator_d3').val()) || 0;
        
        // Validasi input
        if (waktu_tempuh_detik <= 0) {
            alert('Durasi tes harus lebih dari 0 detik');
            return;
        }
        if (d1 <= 0 || d2 <= 0 || d3 <= 0) {
            alert('Untuk metode lambat, semua denyut nadi harus diisi');
            return;
        }
        
        // Hitung Harvard Index (metode lambat)
        const harvard_index = (waktu_tempuh_detik * 100) / (2 * (d1 + d2 + d3));
        
        // Tentukan kategori - DIUBAH KE BAHASA INDONESIA
        let kategori;
        if (harvard_index < 55) kategori = 'Kurang';
        else if (harvard_index <= 64) kategori = 'Cukup';
        else if (harvard_index <= 79) kategori = 'Baik';
        else if (harvard_index >= 80) kategori = 'Sangat Baik';
        else kategori = 'Tidak Terdefinisi';
        
        // Tampilkan hasil
        $('#kalkulator_metode_display').val('Cara Lambat');
        $('#kalkulator_harvard_index_display').val(harvard_index.toFixed(2));
        $('#kalkulator_kategori_display').val(kategori);
        $('#hasilKalkulator').show();
        
        // Simpan hasil untuk digunakan
        $('#kalkulator_metode_display').data('metode', 'lambat');
        $('#kalkulator_harvard_index_display').data('harvard_index', harvard_index.toFixed(2));
        $('#kalkulator_kategori_display').data('kategori', kategori);
    });
    
    $('#hitungCepat').click(function() {
        const waktu_tempuh_detik = parseInt($('#kalkulator_waktu_tempuh_detik').val()) || 0;
        const d1 = parseInt($('#kalkulator_d1').val()) || 0;
        
        // Validasi input
        if (waktu_tempuh_detik <= 0) {
            alert('Durasi tes harus lebih dari 0 detik');
            return;
        }
        if (d1 <= 0) {
            alert('Denyut nadi 1-1.5 menit harus diisi');
            return;
        }
        
        // Hitung Harvard Index (metode cepat)
        const harvard_index = (waktu_tempuh_detik * 100) / (5.5 * d1);
        
        // Tentukan kategori - SUDAH BAHASA INDONESIA
        let kategori;
        if (harvard_index > 96) kategori = 'Sangat Baik';
        else if (harvard_index >= 83) kategori = 'Baik';
        else if (harvard_index >= 68) kategori = 'Cukup';
        else if (harvard_index >= 54) kategori = 'Kurang';
        else kategori = 'Kurang';
        
        // Tampilkan hasil
        $('#kalkulator_metode_display').val('Cara Cepat');
        $('#kalkulator_harvard_index_display').val(harvard_index.toFixed(2));
        $('#kalkulator_kategori_display').val(kategori);
        $('#hasilKalkulator').show();
        
        // Simpan hasil untuk digunakan
        $('#kalkulator_metode_display').data('metode', 'cepat');
        $('#kalkulator_harvard_index_display').data('harvard_index', harvard_index.toFixed(2));
        $('#kalkulator_kategori_display').data('kategori', kategori);
    });
    
    // Gunakan hasil kalkulator
    $('#gunakanHasil').click(function() {
        const metode = $('#kalkulator_metode_display').data('metode');
        const harvard_index = $('#kalkulator_harvard_index_display').data('harvard_index');
        const kategori = $('#kalkulator_kategori_display').data('kategori');
        
        // Transfer hasil ke form utama
        $('#metode_display').val(metode === 'lambat' ? 'Cara Lambat' : 'Cara Cepat');
        $('#harvard_index_display').val(harvard_index);
        $('#kategori_kebugaran_display').val(kategori);
        
        // Set hidden field untuk metode
        $('input[name="metode"]').remove();
        $('#harvardForm').append('<input type="hidden" name="metode" value="' + metode + '">');
        
        // Enable submit button
        $('#submitButton').prop('disabled', false);
        
        // Tutup modal
        $('#kalkulatorModal').modal('hide');
    });
    
    // Reset modal saat ditutup
    $('#kalkulatorModal').on('hidden.bs.modal', function() {
        $('#kalkulatorForm')[0].reset();
        $('#hasilKalkulator').hide();
    });
});
</script>
