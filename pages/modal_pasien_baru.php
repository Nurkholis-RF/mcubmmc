<?php
// FILE: modal_pasien_baru.php - VERSION DENGAN MODAL PENCARIAN DINAMIS (FIXED)

session_start();
$db_host = 'localhost';
$db_user = 'resepsionis';
$db_pass = 'adminbmmc';
$db_name = 'sik_migas';

$conn = mysqli_connect($db_host, $db_user, $db_pass, $db_name);

if (!$conn) {
    die('<div class="alert alert-danger">Koneksi database gagal: ' . mysqli_connect_error() . '</div>');
}

mysqli_set_charset($conn, "utf8");

// Ambil No RM terakhir
$query = "SELECT no_rkm_medis FROM pasien ORDER BY CAST(no_rkm_medis AS UNSIGNED) DESC LIMIT 1";
$result = mysqli_query($conn, $query);
$last_rm = '000001';
if ($result && mysqli_num_rows($result) > 0) {
    $row = mysqli_fetch_assoc($result);
    $last_rm = $row['no_rkm_medis'];
}
$next_rm = str_pad((int)$last_rm + 1, 6, '0', STR_PAD_LEFT);

// Proses Simpan Data
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Ambil data dari form
    $no_rkm_medis = mysqli_real_escape_string($conn, $_POST['no_rkm_medis']);
    $nm_pasien = mysqli_real_escape_string($conn, $_POST['nm_pasien']);
    $no_ktp = !empty($_POST['no_ktp']) ? "'" . mysqli_real_escape_string($conn, $_POST['no_ktp']) . "'" : "NULL";
    $jk = !empty($_POST['jk']) ? "'" . mysqli_real_escape_string($conn, $_POST['jk']) . "'" : "NULL";
    $tmp_lahir = !empty($_POST['tmp_lahir']) ? "'" . mysqli_real_escape_string($conn, $_POST['tmp_lahir']) . "'" : "NULL";
    $tgl_lahir = !empty($_POST['tgl_lahir']) ? "'" . mysqli_real_escape_string($conn, $_POST['tgl_lahir']) . "'" : "NULL";
    $nm_ibu = !empty($_POST['nm_ibu']) ? "'" . mysqli_real_escape_string($conn, $_POST['nm_ibu']) . "'" : "''";
    $alamat = !empty($_POST['alamat']) ? "'" . mysqli_real_escape_string($conn, $_POST['alamat']) . "'" : "NULL";
    $gol_darah = !empty($_POST['gol_darah']) && $_POST['gol_darah'] != '-' ? "'" . mysqli_real_escape_string($conn, $_POST['gol_darah']) . "'" : "NULL";
    $pekerjaan = !empty($_POST['pekerjaan']) ? "'" . mysqli_real_escape_string($conn, $_POST['pekerjaan']) . "'" : "NULL";
    $stts_nikah = !empty($_POST['stts_nikah']) ? "'" . mysqli_real_escape_string($conn, $_POST['stts_nikah']) . "'" : "'BELUM MENIKAH'";
    $agama = !empty($_POST['agama']) ? "'" . mysqli_real_escape_string($conn, $_POST['agama']) . "'" : "NULL";
    $no_tlp = !empty($_POST['no_tlp']) ? "'" . mysqli_real_escape_string($conn, $_POST['no_tlp']) . "'" : "NULL";
    $pnd = !empty($_POST['pnd']) && $_POST['pnd'] != '-' ? "'" . mysqli_real_escape_string($conn, $_POST['pnd']) . "'" : "''";
    $keluarga = !empty($_POST['keluarga']) ? "'" . mysqli_real_escape_string($conn, $_POST['keluarga']) . "'" : "'DIRI SENDIRI'";
    $namakeluarga = !empty($_POST['namakeluarga']) ? "'" . mysqli_real_escape_string($conn, $_POST['namakeluarga']) . "'" : "''";
    $kd_pj = !empty($_POST['kd_pj']) ? "'" . mysqli_real_escape_string($conn, $_POST['kd_pj']) . "'" : "NULL";
    $no_peserta = !empty($_POST['no_peserta']) ? "'" . mysqli_real_escape_string($conn, $_POST['no_peserta']) . "'" : "NULL";
    $pekerjaanpj = !empty($_POST['pekerjaanpj']) ? "'" . mysqli_real_escape_string($conn, $_POST['pekerjaanpj']) . "'" : "''";
    $alamatpj = !empty($_POST['alamatpj']) ? "'" . mysqli_real_escape_string($conn, $_POST['alamatpj']) . "'" : "''";
    $email = !empty($_POST['email']) ? "'" . mysqli_real_escape_string($conn, $_POST['email']) . "'" : "''";
    $nip = !empty($_POST['nip']) ? "'" . mysqli_real_escape_string($conn, $_POST['nip']) . "'" : "''";
    
    // Kode wilayah dari hasil pencarian
    $kd_kel = isset($_POST['kd_kel']) && $_POST['kd_kel'] > 0 ? (int)$_POST['kd_kel'] : 0;
    $kd_kec = isset($_POST['kd_kec']) && $_POST['kd_kec'] > 0 ? (int)$_POST['kd_kec'] : 0;
    $kd_kab = isset($_POST['kd_kab']) && $_POST['kd_kab'] > 0 ? (int)$_POST['kd_kab'] : 0;
    $kd_prop = isset($_POST['kd_prop']) && $_POST['kd_prop'] > 0 ? (int)$_POST['kd_prop'] : 0;
    
    $kelurahanpj = !empty($_POST['kelurahanpj']) ? "'" . mysqli_real_escape_string($conn, $_POST['kelurahanpj']) . "'" : "''";
    $kecamatanpj = !empty($_POST['kecamatanpj']) ? "'" . mysqli_real_escape_string($conn, $_POST['kecamatanpj']) . "'" : "''";
    $kabupatenpj = !empty($_POST['kabupatenpj']) ? "'" . mysqli_real_escape_string($conn, $_POST['kabupatenpj']) . "'" : "''";
    $propinsipj = !empty($_POST['propinsipj']) ? "'" . mysqli_real_escape_string($conn, $_POST['propinsipj']) . "'" : "''";
    
    $perusahaan_pasien = !empty($_POST['perusahaan_pasien']) ? "'" . mysqli_real_escape_string($conn, $_POST['perusahaan_pasien']) . "'" : "''";
    $suku_bangsa = isset($_POST['suku_bangsa']) && $_POST['suku_bangsa'] > 0 ? (int)$_POST['suku_bangsa'] : 1;
    $bahasa_pasien = isset($_POST['bahasa_pasien']) && $_POST['bahasa_pasien'] > 0 ? (int)$_POST['bahasa_pasien'] : 1;
    $cacat_fisik = isset($_POST['cacat_fisik']) && $_POST['cacat_fisik'] > 0 ? (int)$_POST['cacat_fisik'] : 1;
    
    // Hitung umur
    $umur = "0 Th 0 Bl 0 Hr";
    if (!empty($_POST['tgl_lahir'])) {
        $lahir = new DateTime($_POST['tgl_lahir']);
        $now = new DateTime();
        $diff = $lahir->diff($now);
        $umur = $diff->y . " Th " . $diff->m . " Bl " . $diff->d . " Hr";
    }
    $umur = mysqli_real_escape_string($conn, $umur);
    
    // Validasi
    $errors = [];
    if (empty($nm_pasien)) $errors[] = "Nama pasien harus diisi";
    if (empty($kd_pj)) $errors[] = "Asuransi/Penanggung Jawab harus dipilih";
    if (empty($agama)) $errors[] = "Agama harus dipilih";
    
    if (empty($errors)) {
        $sql = "INSERT INTO pasien (
            no_rkm_medis, nm_pasien, no_ktp, jk, tmp_lahir, tgl_lahir, nm_ibu,
            alamat, gol_darah, pekerjaan, stts_nikah, agama, tgl_daftar, no_tlp,
            umur, pnd, keluarga, namakeluarga, kd_pj, no_peserta,
            kd_kel, kd_kec, kd_kab, kd_prop,
            pekerjaanpj, alamatpj, kelurahanpj, kecamatanpj, kabupatenpj, propinsipj,
            perusahaan_pasien, suku_bangsa, bahasa_pasien, cacat_fisik, email, nip
        ) VALUES (
            '$no_rkm_medis', '$nm_pasien', $no_ktp, $jk, $tmp_lahir, $tgl_lahir, $nm_ibu,
            $alamat, $gol_darah, $pekerjaan, $stts_nikah, $agama, CURDATE(), $no_tlp,
            '$umur', $pnd, $keluarga, $namakeluarga, $kd_pj, $no_peserta,
            $kd_kel, $kd_kec, $kd_kab, $kd_prop,
            $pekerjaanpj, $alamatpj, $kelurahanpj, $kecamatanpj, $kabupatenpj, $propinsipj,
            $perusahaan_pasien, $suku_bangsa, $bahasa_pasien, $cacat_fisik, $email, $nip
        )";
        
        if (mysqli_query($conn, $sql)) {
            $message = "Data berhasil disimpan! No RM: $no_rkm_medis";
            $message_type = "success";
            echo "<script>setTimeout(function() { window.location.href = 'modal_pasien_baru.php'; }, 1500);</script>";
        } else {
            $message = "Gagal simpan: " . mysqli_error($conn);
            $message_type = "danger";
        }
    } else {
        $message = implode("<br>", $errors);
        $message_type = "danger";
    }
}

// Ambil data untuk dropdown
$penjab = mysqli_query($conn, "SELECT kd_pj, png_jawab FROM penjab ORDER BY png_jawab");
$suku = mysqli_query($conn, "SELECT id, nama_suku_bangsa FROM suku_bangsa ORDER BY nama_suku_bangsa");
$bahasa = mysqli_query($conn, "SELECT id, nama_bahasa FROM bahasa_pasien ORDER BY nama_bahasa");
$cacat = mysqli_query($conn, "SELECT id, nama_cacat FROM cacat_fisik ORDER BY nama_cacat");
$perusahaan = mysqli_query($conn, "SELECT kode_perusahaan, nama_perusahaan FROM perusahaan_pasien ORDER BY nama_perusahaan");
?>

<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Tambah Pasien Baru</title>
    <link rel="stylesheet" href="https://stackpath.bootstrapcdn.com/bootstrap/4.5.2/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <script src="https://code.jquery.com/jquery-3.5.1.min.js"></script>
    <script src="https://stackpath.bootstrapcdn.com/bootstrap/4.5.2/js/bootstrap.min.js"></script>
    <style>
        .btn-search {
            background: #17a2b8;
            color: white;
            border: none;
            cursor: pointer;
            padding: 0 12px;
            border-radius: 4px;
        }
        .btn-search:hover { background: #138496; }
        .required:after { content: " *"; color: red; }
        .modal-form-section {
            background: #f8f9fc;
            padding: 15px;
            margin: 15px 0;
            border-radius: 8px;
            border-left: 4px solid #28a745;
        }
        .modal-form-section-title {
            font-weight: 600;
            color: #28a745;
            margin-bottom: 15px;
            font-size: 16px;
        }
        .iframe-modal {
            width: 100%;
            height: 500px;
            border: none;
        }
    </style>
</head>
<body>

<div class="container-fluid p-3">
    
    <?php if ($message): ?>
    <div class="alert alert-<?= $message_type ?> alert-dismissible fade show" role="alert">
        <i class="fas fa-<?= $message_type == 'success' ? 'check-circle' : 'exclamation-triangle' ?>"></i>
        <?= $message ?>
        <button type="button" class="close" data-dismiss="alert">&times;</button>
    </div>
    <?php endif; ?>

    <form method="post" id="formPasien">
        <!-- ROW 1 -->
        <div class="row">
            <div class="col-md-4">
                <div class="form-group">
                    <label class="required">No. Rekam Medis</label>
                    <input type="text" name="no_rkm_medis" class="form-control" value="<?= $next_rm ?>" readonly>
                </div>
            </div>
            <div class="col-md-8">
                <div class="form-group">
                    <label class="required">Nama Lengkap Pasien</label>
                    <input type="text" name="nm_pasien" class="form-control" required>
                </div>
            </div>
        </div>
        
        <!-- ROW 2 -->
        <div class="row">
            <div class="col-md-4">
                <div class="form-group">
                    <label>NIK / No. KTP</label>
                    <input type="text" name="no_ktp" class="form-control" maxlength="16">
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-group">
                    <label>Jenis Kelamin</label>
                    <select name="jk" class="form-control">
                        <option value="">- Pilih -</option>
                        <option value="L">LAKI-LAKI</option>
                        <option value="P">PEREMPUAN</option>
                    </select>
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-group">
                    <label>Golongan Darah</label>
                    <select name="gol_darah" class="form-control">
                        <option value="-">-</option>
                        <option value="A">A</option>
                        <option value="B">B</option>
                        <option value="O">O</option>
                        <option value="AB">AB</option>
                    </select>
                </div>
            </div>
        </div>
        
        <!-- ROW 3 -->
        <div class="row">
            <div class="col-md-4">
                <div class="form-group">
                    <label>Tempat Lahir</label>
                    <input type="text" name="tmp_lahir" class="form-control">
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-group">
                    <label>Tanggal Lahir</label>
                    <input type="date" name="tgl_lahir" id="tglLahir" class="form-control">
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-group">
                    <label>Umur</label>
                    <input type="text" id="umurDisplay" class="form-control" readonly>
                </div>
            </div>
        </div>
        
        <!-- ROW 4 -->
        <div class="row">
            <div class="col-md-4">
                <div class="form-group">
                    <label>Nama Ibu Kandung</label>
                    <input type="text" name="nm_ibu" class="form-control" value="-">
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-group">
                    <label>Status Perkawinan</label>
                    <select name="stts_nikah" class="form-control">
                        <option value="BELUM MENIKAH">Belum Menikah</option>
                        <option value="MENIKAH">Menikah</option>
                        <option value="JANDA">Janda</option>
                        <option value="DUDHA">Duda</option>
                    </select>
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-group">
                    <label class="required">Agama</label>
                    <select name="agama" class="form-control" required>
                        <option value="">- Pilih -</option>
                        <option value="ISLAM">ISLAM</option>
                        <option value="KRISTEN">KRISTEN</option>
                        <option value="KATOLIK">KATOLIK</option>
                        <option value="HINDU">HINDU</option>
                        <option value="BUDHA">BUDHA</option>
                    </select>
                </div>
            </div>
        </div>
        
        <!-- SECTION ALAMAT -->
        <div class="modal-form-section">
            <div class="modal-form-section-title">
                <i class="fas fa-home mr-2"></i> ALAMAT PASIEN
            </div>
            
            <div class="row">
                <div class="col-md-12">
                    <div class="form-group">
                        <label>Alamat Jalan</label>
                        <input type="text" name="alamat" id="alamat" class="form-control">
                    </div>
                </div>
            </div>
            
            <div class="row">
                <div class="col-md-2">
                    <div class="form-group">
                        <label>RT</label>
                        <input type="text" name="rt" id="rt" class="form-control">
                    </div>
                </div>
                <div class="col-md-2">
                    <div class="form-group">
                        <label>RW</label>
                        <input type="text" name="rw" id="rw" class="form-control">
                    </div>
                </div>
                <div class="col-md-8">
                    <div class="form-group">
                        <label>Kelurahan</label>
                        <div class="input-group">
                            <input type="text" id="kelurahan_text" class="form-control" readonly placeholder="Klik tombol cari">
                            <input type="hidden" name="kd_kel" id="kd_kel" value="0">
                            <div class="input-group-append">
                                <button type="button" class="btn btn-search" onclick="bukaModal('kelurahan', 'kelurahan')">
                                    <i class="fas fa-thumbtack"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="row">
                <div class="col-md-6">
                    <div class="form-group">
                        <label>Kecamatan</label>
                        <div class="input-group">
                            <input type="text" id="kecamatan_text" class="form-control" readonly placeholder="Klik tombol cari">
                            <input type="hidden" name="kd_kec" id="kd_kec" value="0">
                            <div class="input-group-append">
                                <button type="button" class="btn btn-search" onclick="bukaModal('kecamatan', 'kecamatan')">
                                    <i class="fas fa-thumbtack"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-group">
                        <label>Kabupaten / Kota</label>
                        <div class="input-group">
                            <input type="text" id="kabupaten_text" class="form-control" readonly placeholder="Klik tombol cari">
                            <input type="hidden" name="kd_kab" id="kd_kab" value="0">
                            <div class="input-group-append">
                                <button type="button" class="btn btn-search" onclick="bukaModal('kabupaten', 'kabupaten')">
                                    <i class="fas fa-thumbtack"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="row">
                <div class="col-md-6">
                    <div class="form-group">
                        <label>Propinsi</label>
                        <div class="input-group">
                            <input type="text" id="propinsi_text" class="form-control" readonly placeholder="Klik tombol cari">
                            <input type="hidden" name="kd_prop" id="kd_prop" value="0">
                            <div class="input-group-append">
                                <button type="button" class="btn btn-search" onclick="bukaModal('propinsi', 'propinsi')">
                                    <i class="fas fa-thumbtack"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-group">
                        <label>No. Telepon / HP</label>
                        <input type="text" name="no_tlp" class="form-control">
                    </div>
                </div>
            </div>
        </div>
        
        <!-- SECTION PENANGGUNG JAWAB -->
        <div class="modal-form-section">
            <div class="modal-form-section-title">
                <i class="fas fa-users mr-2"></i> PENANGGUNG JAWAB
            </div>
            
            <div class="row">
                <div class="col-md-3">
                    <div class="form-group">
                        <label>Hubungan Keluarga</label>
                        <select name="keluarga" class="form-control">
                            <option value="DIRI SENDIRI">Diri Sendiri</option>
                            <option value="AYAH">Ayah</option>
                            <option value="IBU">Ibu</option>
                            <option value="ISTRI">Istri</option>
                            <option value="SUAMI">Suami</option>
                            <option value="SAUDARA">Saudara</option>
                            <option value="ANAK">Anak</option>
                            <option value="LAIN-LAIN">Lain-lain</option>
                        </select>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group">
                        <label>Nama Penanggung Jawab</label>
                        <input type="text" name="namakeluarga" class="form-control">
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group">
                        <label>Pekerjaan PJ</label>
                        <input type="text" name="pekerjaanpj" class="form-control">
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group mt-4">
                        <div class="form-check">
                            <input type="checkbox" class="form-check-input" id="copyAlamat">
                            <label class="form-check-label">Alamat sama dengan pasien</label>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="row">
                <div class="col-md-12">
                    <div class="form-group">
                        <label>Alamat Penanggung Jawab</label>
                        <textarea name="alamatpj" id="alamatpj" class="form-control" rows="2"></textarea>
                    </div>
                </div>
            </div>
            
            <input type="hidden" name="kelurahanpj" id="kelurahanpj">
            <input type="hidden" name="kecamatanpj" id="kecamatanpj">
            <input type="hidden" name="kabupatenpj" id="kabupatenpj">
            <input type="hidden" name="propinsipj" id="propinsipj">
        </div>
        
        <!-- SECTION ASURANSI -->
        <div class="modal-form-section">
            <div class="modal-form-section-title">
                <i class="fas fa-shield-alt mr-2"></i> ASURANSI & DATA LAINNYA
            </div>
            
            <div class="row">
                <div class="col-md-3">
                    <div class="form-group">
                        <label class="required">Asuransi / PJ</label>
                        <div class="input-group">
                            <input type="hidden" name="kd_pj" id="kd_pj">
                            <input type="text" id="png_jawab" class="form-control" readonly placeholder="Klik tombol cari">
                            <div class="input-group-append">
                                <button type="button" class="btn btn-search" onclick="bukaModal('penjab', 'penjab')">
                                    <i class="fas fa-thumbtack"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group">
                        <label>No. Peserta</label>
                        <input type="text" name="no_peserta" class="form-control">
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group">
                        <label>Pekerjaan Pasien</label>
                        <input type="text" name="pekerjaan" class="form-control">
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group">
                        <label>Pendidikan</label>
                        <select name="pnd" class="form-control">
                            <option value="-">-</option>
                            <option value="TS">TS</option>
                            <option value="TK">TK</option>
                            <option value="SD">SD</option>
                            <option value="SMP">SMP</option>
                            <option value="SMA">SMA</option>
                            <option value="D1">D1</option>
                            <option value="D2">D2</option>
                            <option value="D3">D3</option>
                            <option value="S1">S1</option>
                            <option value="S2">S2</option>
                            <option value="S3">S3</option>
                        </select>
                    </div>
                </div>
            </div>
            
            <div class="row">
                <div class="col-md-3">
                    <div class="form-group">
                        <label>Suku / Bangsa</label>
                        <select name="suku_bangsa" class="form-control">
                            <option value="1">- Pilih -</option>
                            <?php while($row = mysqli_fetch_assoc($suku)): ?>
                                <option value="<?= $row['id'] ?>"><?= htmlspecialchars($row['nama_suku_bangsa']) ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group">
                        <label>Bahasa</label>
                        <select name="bahasa_pasien" class="form-control">
                            <option value="1">- Pilih -</option>
                            <?php while($row = mysqli_fetch_assoc($bahasa)): ?>
                                <option value="<?= $row['id'] ?>"><?= htmlspecialchars($row['nama_bahasa']) ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group">
                        <label>Cacat Fisik</label>
                        <select name="cacat_fisik" class="form-control">
                            <option value="1">- Tidak Ada -</option>
                            <?php while($row = mysqli_fetch_assoc($cacat)): ?>
                                <option value="<?= $row['id'] ?>"><?= htmlspecialchars($row['nama_cacat']) ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group">
                        <label>Email</label>
                        <input type="email" name="email" class="form-control">
                    </div>
                </div>
            </div>
            
            <div class="row">
                <div class="col-md-4">
                    <div class="form-group">
                        <label>Perusahaan/Instansi</label>
                        <select name="perusahaan_pasien" class="form-control">
                            <option value="">- Pilih -</option>
                            <?php while($row = mysqli_fetch_assoc($perusahaan)): ?>
                                <option value="<?= $row['kode_perusahaan'] ?>"><?= htmlspecialchars($row['nama_perusahaan']) ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-group">
                        <label>NIP / NRP</label>
                        <input type="text" name="nip" class="form-control">
                    </div>
                </div>
            </div>
        </div>
        
        <div class="text-right">
            <button type="submit" class="btn btn-success">
                <i class="fas fa-save"></i> Simpan Pasien
            </button>
        </div>
    </form>
</div>

<!-- Modal Dialog untuk pencarian -->
<div class="modal fade" id="modalCari" tabindex="-1" role="dialog">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalCariTitle">Cari Data</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body p-0">
                <iframe id="iframeCari" class="iframe-modal" src=""></iframe>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function() {
    // Hitung umur
    $('#tglLahir').on('change', function() {
        var tgl = $(this).val();
        if (tgl) {
            var birth = new Date(tgl);
            var today = new Date();
            var years = today.getFullYear() - birth.getFullYear();
            var months = today.getMonth() - birth.getMonth();
            var days = today.getDate() - birth.getDate();
            if (days < 0) { 
                months--; 
                days += new Date(today.getFullYear(), today.getMonth(), 0).getDate(); 
            }
            if (months < 0) { 
                years--; 
                months += 12; 
            }
            $('#umurDisplay').val(years + ' Th ' + months + ' Bl ' + days + ' Hr');
        }
    });

    // Copy alamat
    $('#copyAlamat').change(function() {
        if ($(this).is(':checked')) {
            var alamat = $('#alamat').val();
            var rt = $('#rt').val();
            var rw = $('#rw').val();
            var kel = $('#kelurahan_text').val();
            var kec = $('#kecamatan_text').val();
            var kab = $('#kabupaten_text').val();
            var prop = $('#propinsi_text').val();
            
            var alamatLengkap = alamat || '';
            if (rt) alamatLengkap += ' RT ' + rt;
            if (rw) alamatLengkap += ' RW ' + rw;
            if (kel) alamatLengkap += ', ' + kel;
            if (kec) alamatLengkap += ', ' + kec;
            if (kab) alamatLengkap += ', ' + kab;
            if (prop) alamatLengkap += ', ' + prop;
            
            $('#alamatpj').val(alamatLengkap);
            $('#kelurahanpj').val(kel);
            $('#kecamatanpj').val(kec);
            $('#kabupatenpj').val(kab);
            $('#propinsipj').val(prop);
        } else {
            $('#alamatpj').val('');
            $('#kelurahanpj').val('');
            $('#kecamatanpj').val('');
            $('#kabupatenpj').val('');
            $('#propinsipj').val('');
        }
    });

    // Modal cleanup saat ditutup
    $('#modalCari').on('hidden.bs.modal', function() {
        $('#iframeCari').attr('src', '');
    });
});

// Fungsi buka modal pencarian
function bukaModal(type, target) {
    var title = '';
    var url = '';
    
    switch(type) {
        case 'propinsi':
            title = 'Cari Propinsi';
            url = 'modal_cari.php?type=propinsi&target=' + target;
            break;
        case 'kabupaten':
            title = 'Cari Kabupaten';
            var kd_prop = $('#kd_prop').val();
            url = 'modal_cari.php?type=kabupaten&kd_induk=' + kd_prop + '&target=' + target;
            break;
        case 'kecamatan':
            title = 'Cari Kecamatan';
            var kd_kab = $('#kd_kab').val();
            url = 'modal_cari.php?type=kecamatan&kd_induk=' + kd_kab + '&target=' + target;
            break;
        case 'kelurahan':
            title = 'Cari Kelurahan';
            var kd_kec = $('#kd_kec').val();
            url = 'modal_cari.php?type=kelurahan&kd_induk=' + kd_kec + '&target=' + target;
            break;
        case 'penjab':
            title = 'Cari Asuransi / Penanggung Jawab';
            url = 'modal_cari.php?type=penjab&target=' + target;
            break;
        default:
            return;
    }
    
    $('#modalCariTitle').text(title);
    $('#iframeCari').attr('src', url);
    $('#modalCari').modal({
        backdrop: 'static',
        keyboard: false
    });
}

// Fungsi callback dari iframe (dipanggil oleh modal_cari.php)
function pilihDataCallback(type, id, nama) {
    switch(type) {
        case 'propinsi':
            $('#propinsi_text').val(nama);
            $('#kd_prop').val(id);
            // Reset kabupaten, kecamatan, kelurahan
            $('#kabupaten_text').val('');
            $('#kd_kab').val('0');
            $('#kecamatan_text').val('');
            $('#kd_kec').val('0');
            $('#kelurahan_text').val('');
            $('#kd_kel').val('0');
            break;
        case 'kabupaten':
            $('#kabupaten_text').val(nama);
            $('#kd_kab').val(id);
            // Reset kecamatan, kelurahan
            $('#kecamatan_text').val('');
            $('#kd_kec').val('0');
            $('#kelurahan_text').val('');
            $('#kd_kel').val('0');
            break;
        case 'kecamatan':
            $('#kecamatan_text').val(nama);
            $('#kd_kec').val(id);
            // Reset kelurahan
            $('#kelurahan_text').val('');
            $('#kd_kel').val('0');
            break;
        case 'kelurahan':
            $('#kelurahan_text').val(nama);
            $('#kd_kel').val(id);
            break;
        case 'penjab':
            $('#png_jawab').val(nama);
            $('#kd_pj').val(id);
            break;
    }
    closeModalDialog();
}

// Fungsi close modal dialog
function closeModalDialog() {
    $('#modalCari').modal('hide');
    setTimeout(function() {
        $('#iframeCari').attr('src', '');
    }, 300);
}
</script>

</body>
</html>
