<?php
// =============================================================================
// WAJIB: SET JUDUL HALAMAN SEBELUM INCLUDE HEADER
// =============================================================================
$page_title = "Edit Hasil Laboratorium";

error_reporting(E_ALL);
ini_set('display_errors', 1);

// =============================================================================
// 1. INISIALISASI & KEAMANAN
// =============================================================================

// Konfigurasi keamanan session
ini_set('session.use_only_cookies', 1);
ini_set('session.cookie_httponly', 1);
if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
    ini_set('session.cookie_secure', 1);
}

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Cek login dan role
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// Regenerasi ID session untuk mencegah session fixation
if (!isset($_SESSION['id_regenerated'])) {
    session_regenerate_id(true);
    $_SESSION['id_regenerated'] = true;
}

$admin_data = $_SESSION['user'];
$admin_nama = $admin_data['nama'] ?? 'Administrator';

// Pastikan user_id ada di session
if (!isset($_SESSION['user_id'])) {
    include '../conf/koneksi.php';
    if (!$koneksi) {
        die("Koneksi database gagal: " . mysqli_connect_error());
    }
    
    $stmt = $koneksi->prepare("SELECT id FROM users WHERE username = ?");
    if (!$stmt) {
        die("Error prepare statement: " . $koneksi->error);
    }
    $stmt->bind_param('s', $admin_nama);
    if (!$stmt->execute()) {
        die("Error execute: " . $stmt->error);
    }
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $_SESSION['user_id'] = $row['id'];
        $user_id = $row['id'];
    } else {
        $user_id = 0;
    }
    $stmt->close();
} else {
    $user_id = $_SESSION['user_id'];
}

// =============================================================================
// 2. KONEKSI DATABASE
// =============================================================================

include '../conf/koneksi.php';

if (!$koneksi) {
    die("Koneksi database gagal: " . mysqli_connect_error());
}

// =============================================================================
// 3. INISIALISASI VARIABEL
// =============================================================================

// Initialize notification variables
$sukses_simpan = false;
$error_msg = '';

if (isset($_SESSION['sukses'])) {
    $sukses_simpan = true;
    unset($_SESSION['sukses']);
}

if (isset($_SESSION['error'])) {
    $error_msg = $_SESSION['error'];
    unset($_SESSION['error']);
}

// Get registrasi_mcu_id from URL
$registrasi_mcu_id = isset($_GET['registrasi_mcu_id']) ? intval($_GET['registrasi_mcu_id']) : 0;

if (!$registrasi_mcu_id) {
    $_SESSION['error'] = 'ID registrasi tidak valid';
    header("Location: input_laboratorium.php");
    exit;
}

// =============================================================================
// 4. DATA FETCHING
// =============================================================================

// Get existing lab result data
$existing_data = null;
$existing_details = [];
$existing_examinations = [];

try {
    // Get main result data
    $stmt = $koneksi->prepare("
        SELECT h.*, p.nama as nama_petugas, p.jabatan as jabatan_petugas 
        FROM hasil_laboratorium h
        LEFT JOIN petugas p ON h.petugas_input = p.nik
        WHERE h.registrasi_mcu_id = ?
    ");
    
    if (!$stmt) {
        throw new Exception("Error preparing query: " . $koneksi->error);
    }
    
    $stmt->bind_param('i', $registrasi_mcu_id);
    if (!$stmt->execute()) {
        throw new Exception("Error executing query: " . $stmt->error);
    }
    $result = $stmt->get_result();
    $existing_data = $result->fetch_assoc();
    $stmt->close();

    if (!$existing_data) {
        $_SESSION['error'] = 'Data hasil laboratorium tidak ditemukan';
        header("Location: input_laboratorium.php");
        exit;
    }

    // Get examination types and details
    $stmt = $koneksi->prepare("
        SELECT hj.*, 
               GROUP_CONCAT(DISTINCT hd.parameter) as parameters,
               GROUP_CONCAT(DISTINCT hd.nilai) as nilai_values,
               GROUP_CONCAT(DISTINCT hd.nilai_rujukan) as nilai_rujukan_values,
               GROUP_CONCAT(DISTINCT hd.satuan) as satuan_values
        FROM hasil_laboratorium_jenis hj
        LEFT JOIN hasil_laboratorium_detail hd ON hj.id = hd.hasil_jenis_id
        WHERE hj.hasil_id = ?
        GROUP BY hj.id
    ");
    
    if (!$stmt) {
        throw new Exception("Error preparing examination query: " . $koneksi->error);
    }
    
    $stmt->bind_param('i', $existing_data['id']);
    if (!$stmt->execute()) {
        throw new Exception("Error executing examination query: " . $stmt->error);
    }
    $result = $stmt->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $existing_examinations[] = $row;
        
        // Get detailed parameters for each examination
        $stmt_detail = $koneksi->prepare("
            SELECT * FROM hasil_laboratorium_detail 
            WHERE hasil_jenis_id = ?
        ");
        
        if (!$stmt_detail) {
            throw new Exception("Error preparing detail query: " . $koneksi->error);
        }
        
        $stmt_detail->bind_param('i', $row['id']);
        if (!$stmt_detail->execute()) {
            throw new Exception("Error executing detail query: " . $stmt_detail->error);
        }
        $detail_result = $stmt_detail->get_result();
        
        while ($detail = $detail_result->fetch_assoc()) {
            $existing_details[$row['jenis_pemeriksaan']][] = $detail;
        }
        $stmt_detail->close();
    }
    $stmt->close();

} catch (Exception $e) {
    $error_msg = 'Error loading data: ' . $e->getMessage();
    error_log("Error in edit_hasil_lab.php: " . $e->getMessage());
}

// =============================================================================
// 5. PROSES FORM SUBMISSION
// =============================================================================

// Handle form submission for update
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_hasil'])) {
    $registrasi_mcu_id = $_POST['registrasi_mcu_id'] ?? null;
    $no_rekam_medis = $_POST['no_rekam_medis'] ?? '';
    $nama_pasien = $_POST['nama_pasien'] ?? '';
    $tanggal_periksa = $_POST['tanggal_periksa'] ?? date('Y-m-d');
    $catatan = $_POST['catatan'] ?? '';
    $petugas_input = $_POST['petugas_input'] ?? '';
    $jenis_pemeriksaan_list = $_POST['jenis_pemeriksaan'] ?? [];
    $hasil = $_POST['hasil'] ?? [];
    
    try {
        // Begin transaction
        $koneksi->begin_transaction();
        
        $stmt_update = $koneksi->prepare("UPDATE hasil_laboratorium 
                                        SET nama_pasien = ?, tanggal_periksa = ?, catatan = ?, petugas_input = ?
                                        WHERE registrasi_mcu_id = ?");
        
        if (!$stmt_update) {
            throw new Exception("Error preparing update query: " . $koneksi->error);
        }
        
        $stmt_update->bind_param('ssssi', $nama_pasien, $tanggal_periksa, $catatan, $petugas_input, $registrasi_mcu_id);
        
        if (!$stmt_update->execute()) {
            throw new Exception("Error updating record: " . $stmt_update->error);
        }
        $stmt_update->close();
        
        // Get the hasil_id
        $hasil_id = $existing_data['id'];
        
        // Delete existing examination types and details
        $stmt_delete_jenis = $koneksi->prepare("DELETE FROM hasil_laboratorium_jenis WHERE hasil_id = ?");
        if ($stmt_delete_jenis) {
            $stmt_delete_jenis->bind_param('i', $hasil_id);
            $stmt_delete_jenis->execute();
            $stmt_delete_jenis->close();
        }
        
        // Insert new examination types and their parameters
        foreach ($jenis_pemeriksaan_list as $index => $jenis_pemeriksaan) {
            $selected_params = $_POST['hasil'][$index]['selected_params'] ?? [];
            
            if (!empty($selected_params)) {
                // Insert examination type
                $stmt_jenis = $koneksi->prepare("INSERT INTO hasil_laboratorium_jenis 
                    (hasil_id, jenis_pemeriksaan) 
                    VALUES (?, ?)");
                
                if (!$stmt_jenis) {
                    throw new Exception("Error preparing jenis query: " . $koneksi->error);
                }
                
                $stmt_jenis->bind_param('is', $hasil_id, $jenis_pemeriksaan);
                
                if (!$stmt_jenis->execute()) {
                    throw new Exception("Error inserting examination type: " . $stmt_jenis->error);
                }
                
                $jenis_id = $koneksi->insert_id;
                
                // Insert parameters for this examination type
                foreach ($selected_params as $parameter) {
                    $data = $hasil[$index][$parameter] ?? [];
                    $nilai = $data['nilai'] ?? '';
                    $nilai_rujukan = $data['nilai_rujukan'] ?? '';
                    $satuan = $data['satuan'] ?? '';
                    
                    $stmt_detail = $koneksi->prepare("INSERT INTO hasil_laboratorium_detail 
                        (hasil_jenis_id, parameter, nilai, nilai_rujukan, satuan) 
                        VALUES (?, ?, ?, ?, ?)");
                    
                    if (!$stmt_detail) {
                        throw new Exception("Error preparing detail insert query: " . $koneksi->error);
                    }
                    
                    $stmt_detail->bind_param('issss', $jenis_id, $parameter, $nilai, $nilai_rujukan, $satuan);
                    
                    if (!$stmt_detail->execute()) {
                        throw new Exception("Error saving detail: " . $stmt_detail->error);
                    }
                    $stmt_detail->close();
                }
                $stmt_jenis->close();
            }
        }
        
        $koneksi->commit();
        $_SESSION['sukses'] = 'Hasil laboratorium berhasil diperbarui';
        header("Location: input_laboratorium.php");
        exit;
    } catch (Exception $e) {
        $koneksi->rollback();
        $_SESSION['error'] = 'Error: ' . $e->getMessage();
        error_log("Error updating lab results: " . $e->getMessage());
        header("Location: edit_hasil_lab.php?registrasi_mcu_id=" . $registrasi_mcu_id);
        exit;
    }
}

// =============================================================================
// 6. AMBIL DATA LAINNYA
// =============================================================================

// Get all examination types
$jenis_pemeriksaan_list = [];
try {
    $result = $koneksi->query("SELECT DISTINCT jenis_pemeriksaan FROM template_laboratorium ORDER BY jenis_pemeriksaan");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $jenis_pemeriksaan_list[] = $row['jenis_pemeriksaan'];
        }
    }
} catch (Exception $e) {
    $error_msg .= ' Error fetching examination types: ' . $e->getMessage();
}

// Get petugas list
$petugas_list = [];
try {
    $result = $koneksi->query("SELECT nik, nama, jabatan FROM petugas WHERE nik IN ('240251', '240253') ORDER BY nama");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $petugas_list[] = $row;
        }
    }
} catch (Exception $e) {
    $error_msg .= ' Error fetching petugas: ' . $e->getMessage();
}

// Get patient data
$pasien_data = [];
try {
    $stmt = $koneksi->prepare("
        SELECT r.id as registrasi_mcu_id, r.no_rkm_medis, p.nm_pasien, 
        IFNULL(pr.nama_perusahaan, 'Mandiri') as perusahaan
        FROM registrasi_mcu r
        JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
        LEFT JOIN perusahaan pr ON r.kode_perusahaan = pr.kode_perusahaan
        WHERE r.id = ?
    ");
    
    if (!$stmt) {
        throw new Exception("Error preparing patient query: " . $koneksi->error);
    }
    
    $stmt->bind_param('i', $registrasi_mcu_id);
    if (!$stmt->execute()) {
        throw new Exception("Error executing patient query: " . $stmt->error);
    }
    $result = $stmt->get_result();
    $pasien_data = $result->fetch_assoc();
    $stmt->close();
} catch (Exception $e) {
    $error_msg .= ' Error fetching patient data: ' . $e->getMessage();
}

// =============================================================================
// 7. INCLUDE KOMPONEN LAYOUT DENGAN STRUKTUR YANG BENAR
// =============================================================================

// WAJIB: Include header SETELAH $page_title
include 'header.php';
?>

<?php
// WAJIB: Sidebar langsung setelah header
include 'sidebar.php';
?>

<!-- Content Wrapper -->
<div id="content-wrapper" class="d-flex flex-column">
    <!-- Main Content -->
    <div id="content">
        <?php
        // WAJIB: Navbar dalam <div id="content">
        include 'navbar.php';
        ?>
        
        <!-- Begin Page Content -->
        <div class="container-fluid">

            <!-- Page Heading -->
            <div class="d-sm-flex align-items-center justify-content-between mb-4">
                <h1 class="h3 mb-0 text-gray-800"><?php echo $page_title; ?></h1>
                <div class="text-muted small"><?php echo date('l, d F Y'); ?></div>
            </div>

            <!-- Notification Container -->
            <div class="notification-container">
                <?php if ($error_msg): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <i class="fas fa-exclamation-circle mr-2"></i> <?= htmlspecialchars($error_msg) ?>
                        <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                <?php elseif ($sukses_simpan): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <i class="fas fa-check-circle mr-2"></i> <?= htmlspecialchars($_SESSION['sukses'] ?? 'Operasi berhasil dilakukan') ?>
                        <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Main Content -->
            <div class="row">
                <div class="col-lg-12">
                    <div class="card shadow mb-4">
                        <div class="card-header py-3 bg-primary text-white">
                            <h6 class="m-0 font-weight-bold">
                                <i class="fas fa-edit mr-2"></i>Edit Hasil Laboratorium
                            </h6>
                        </div>
                        <div class="card-body">
                            <div class="input-form">
                                <form method="post" class="needs-validation" novalidate id="editLabForm">
                                    <input type="hidden" name="registrasi_mcu_id" value="<?= htmlspecialchars($registrasi_mcu_id) ?>">
                                    <div class="form-row">
                                        <div class="col-md-3 mb-3">
                                            <label for="no_rekam_medis">No. Rekam Medis</label>
                                            <input type="text" class="form-control" id="no_rekam_medis" 
                                                name="no_rekam_medis" value="<?= htmlspecialchars($pasien_data['no_rkm_medis'] ?? '') ?>" readonly>
                                        </div>
                                        <div class="col-md-3 mb-3">
                                            <label for="nama_pasien">Nama Pasien</label>
                                            <input type="text" class="form-control" id="nama_pasien" 
                                                name="nama_pasien" value="<?= htmlspecialchars($existing_data['nama_pasien'] ?? $pasien_data['nm_pasien'] ?? '') ?>" required>
                                            <div class="invalid-feedback">
                                                Harap isi nama pasien
                                            </div>
                                        </div>
                                        <div class="col-md-3 mb-3">
                                            <label for="perusahaan">Perusahaan</label>
                                            <input type="text" class="form-control" id="perusahaan" 
                                                value="<?= htmlspecialchars($pasien_data['perusahaan'] ?? '') ?>" readonly>
                                        </div>
                                        <div class="col-md-3 mb-3">
                                            <label for="tanggal_periksa">Tanggal Periksa</label>
                                            <input type="date" class="form-control" id="tanggal_periksa" 
                                                name="tanggal_periksa" value="<?= htmlspecialchars($existing_data['tanggal_periksa'] ?? date('Y-m-d')) ?>" required>
                                            <div class="invalid-feedback">
                                                Harap isi tanggal periksa
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="form-row">
                                        <div class="col-md-6 mb-3">
                                            <label for="petugas_input">Petugas Penginput</label>
                                            <select class="form-control" id="petugas_input" name="petugas_input" required>
                                                <option value="">-- Pilih Petugas --</option>
                                                <?php foreach ($petugas_list as $petugas): ?>
                                                    <option value="<?= htmlspecialchars($petugas['nik']) ?>" 
                                                        <?= ($existing_data['petugas_input'] ?? '') == $petugas['nik'] ? 'selected' : '' ?>>
                                                        <?= htmlspecialchars($petugas['nama']) ?> - <?= htmlspecialchars($petugas['jabatan']) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <div class="invalid-feedback">
                                                Harap pilih petugas penginput
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div id="examinations-container">
                                        <!-- Examination sections will be added here -->
                                    </div>
                                    
                                    <div class="form-group">
                                        <button type="button" id="add-examination" class="btn btn-secondary">
                                            <i class="fas fa-plus mr-1"></i> Tambah Jenis Pemeriksaan
                                        </button>
                                    </div>
                                    
                                    <div class="saran-container">
                                        <h5 class="font-weight-bold">Catatan</h5>
                                        <textarea class="saran-textarea" id="catatan" name="catatan" 
                                            placeholder="Masukkan Catatan atau rekomendasi berdasarkan hasil pemeriksaan"><?= htmlspecialchars($existing_data['catatan'] ?? '') ?></textarea>
                                    </div>
                                    
                                    <div class="d-flex justify-content-between mt-4">
                                        <a href="input_laboratorium.php" class="btn btn-secondary">
                                            <i class="fas fa-arrow-left mr-1"></i> Kembali
                                        </a>
                                        <button type="submit" name="update_hasil" class="btn btn-primary">
                                            <i class="fas fa-save mr-1"></i> Update Hasil
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

        </div>
        <!-- /.container-fluid -->

        <?php
        // WAJIB: Footer dalam <div id="content">
        include 'footer.php';
        ?>
    </div>
    <!-- End of Main Content -->
</div>
<!-- End of Content Wrapper -->

<?php
// Tutup koneksi database
$koneksi->close();
?>

<!-- Custom CSS -->
<style>
.input-form { 
    background-color: #f8f9fa; 
    padding: 20px; 
    border-radius: 5px; 
    margin-bottom: 20px; 
}
.examination-container {
    border: 1px solid #ddd;
    border-radius: 5px;
    padding: 15px;
    margin-bottom: 20px;
    background-color: #f9f9f9;
}
.examination-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 15px;
}
.remove-examination {
    color: #fff !important;
    background-color: #dc3545;
    border-color: #dc3545;
    padding: 0.25rem 0.5rem;
    font-size: 0.875rem;
    line-height: 1.5;
    border-radius: 0.2rem;
}
.remove-examination:hover {
    background-color: #c82333;
    border-color: #bd2130;
}
.saran-container {
    margin-top: 30px;
    padding: 20px;
    background-color: #f8f9fa;
    border-radius: 5px;
    border: 1px solid #ddd;
}
.saran-textarea {
    min-height: 150px;
    width: 100%;
    padding: 10px;
    border: 1px solid #ced4da;
    border-radius: 4px;
}
.select-all-container {
    padding: 10px;
    background-color: #e9ecef;
    border-radius: 4px;
    margin-bottom: 10px;
}
.parameter-row {
    transition: background-color 0.2s;
    margin-bottom: 15px;
    padding-bottom: 15px;
    border-bottom: 1px solid #eee;
}
.parameter-row:hover {
    background-color: #f8f9fa;
}
.custom-control-input:checked ~ .custom-control-label::before {
    background-color: #4e73df;
    border-color: #4e73df;
}
.table-responsive { 
    overflow-x: auto; 
}
</style>

<!-- JavaScript Libraries -->
<script src="../assets/sb-admin-2/vendor/jquery/jquery.min.js"></script>
<script src="../assets/sb-admin-2/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="../assets/sb-admin-2/js/sb-admin-2.min.js"></script>

<!-- Custom JavaScript -->
<script>
$(document).ready(function() {
    // Examination counter
    var examinationCounter = 0;
    
    // Function to add examination section
    function addExaminationSection(jenis_pemeriksaan = '', selected_params = []) {
        var examinationId = examinationCounter++;
        var examinationHtml = `
            <div class="examination-container" id="examination-${examinationId}">
                <div class="examination-header">
                    <h5>Jenis Pemeriksaan #${examinationId + 1}</h5>
                    <button type="button" class="btn btn-sm remove-examination" data-id="${examinationId}">
                        <i class="fas fa-times"></i> Hapus
                    </button>
                </div>
                <div class="form-group">
                    <label>Jenis Pemeriksaan</label>
                    <select class="form-control examination-type" name="jenis_pemeriksaan[${examinationId}]" required>
                        <option value="">-- Pilih Jenis Pemeriksaan --</option>
                        <?php foreach ($jenis_pemeriksaan_list as $jenis): ?>
                            <option value="<?= htmlspecialchars($jenis) ?>" ${jenis_pemeriksaan === '<?= htmlspecialchars($jenis) ?>' ? 'selected' : ''}>
                                <?= htmlspecialchars($jenis) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="invalid-feedback">
                        Harap pilih jenis pemeriksaan
                    </div>
                </div>
                <div id="parameter-container-${examinationId}">
                    <div class="text-center py-4">
                        <p class="text-muted">Pilih jenis pemeriksaan terlebih dahulu untuk menampilkan parameter</p>
                    </div>
                </div>
            </div>
        `;
        
        $('#examinations-container').append(examinationHtml);
        
        // Jika jenis pemeriksaan sudah dipilih, load parameters
        if (jenis_pemeriksaan) {
            loadParameters(examinationId, jenis_pemeriksaan, selected_params);
        }
        
        // Initialize select change event
        $(`#examination-${examinationId} .examination-type`).change(function() {
            var jenis = $(this).val();
            if (jenis) {
                loadParameters(examinationId, jenis);
            } else {
                $(`#parameter-container-${examinationId}`).html('<div class="text-center py-4"><p class="text-muted">Pilih jenis pemeriksaan terlebih dahulu untuk menampilkan parameter</p></div>');
            }
        });
    }
    
    // Function to load parameters with existing values
    function loadParameters(examinationId, jenis_pemeriksaan, selected_params = []) {
        $.ajax({
            url: 'get_parameters.php',
            type: 'GET',
            data: { 
                jenis_pemeriksaan: jenis_pemeriksaan,
                examination_index: examinationId 
            },
            success: function(response) {
                $(`#parameter-container-${examinationId}`).html(response);
                
                // Set existing values if available
                if (selected_params.length > 0) {
                    setTimeout(function() {
                        selected_params.forEach(function(param) {
                            // Set checkbox checked
                            var unique_key = (param.sub_jenis ? param.sub_jenis + '_' : '') + param.parameter;
                            var param_id = 'param_' + examinationId + '_' + md5(unique_key);
                            
                            $(`#${param_id}`).prop('checked', true).trigger('change');
                            
                            // Set nilai value
                            $(`input[name="hasil[${examinationId}][${unique_key}][nilai]"]`).val(param.nilai || '');
                            
                            // Set nilai_rujukan value
                            $(`input[name="hasil[${examinationId}][${unique_key}][nilai_rujukan]"]`).val(param.nilai_rujukan || '');
                            
                            // Set satuan value
                            $(`input[name="hasil[${examinationId}][${unique_key}][satuan]"]`).val(param.satuan || '');
                        });
                    }, 500);
                }
            },
            error: function() {
                $(`#parameter-container-${examinationId}`).html('<div class="alert alert-danger">Gagal memuat parameter</div>');
            }
        });
    }
    
    // MD5 function for generating unique IDs
    function md5(inputString) {
        var hc="0123456789abcdef";
        function rh(n) {var j,s="";for(j=0;j<=3;j++) s+=hc.charAt((n>>(j*8+4))&0x0F)+hc.charAt((n>>(j*8))&0x0F);return s;}
        function ad(x,y) {var l=(x&0xFFFF)+(y&0xFFFF);var m=(x>>16)+(y>>16)+(l>>16);return (m<<16)|(l&0xFFFF);}
        function rl(n,c) {return (n<<c)|(n>>>(32-c));}
        function cm(q,a,b,x,s,t) {return ad(rl(ad(ad(a,q),ad(x,t)),s),b);}
        function ff(a,b,c,d,x,s,t) {return cm((b&c)|((~b)&d),a,b,x,s,t);}
        function gg(a,b,c,d,x,s,t) {return cm((b&d)|(c&(~d)),a,b,x,s,t);}
        function hh(a,b,c,d,x,s,t) {return cm(b^c^d,a,b,x,s,t);}
        function ii(a,b,c,d,x,s,t) {return cm(c^(b|(~d)),a,b,x,s,t);}
        function sb(x) {
            var i;var nblk=((x.length+8)>>6)+1;var blks=new Array(nblk*16);for(i=0;i<nblk*16;i++) blks[i]=0;
            for(i=0;i<x.length;i++) blks[i>>2]|=x.charCodeAt(i)<<((i%4)*8);
            blks[i>>2]|=0x80<<((i%4)*8);blks[nblk*16-2]=x.length*8;return blks;
        }
        var i,x=sb(inputString),a=1732584193,b=-271733879,c=-1732584194,d=271733878,olda,oldb,oldc,oldd;
        for(i=0;i<x.length;i+=16) {olda=a;oldb=b;oldc=c;oldd=d;
            a=ff(a,b,c,d,x[i+0],7,-680876936);d=ff(d,a,b,c,x[i+1],12,-389564586);c=ff(c,d,a,b,x[i+2],17,606105819);
            b=ff(b,c,d,a,x[i+3],22,-1044525330);a=ff(a,b,c,d,x[i+4],7,-176418897);d=ff(d,a,b,c,x[i+5],12,1200080426);
            c=ff(c,d,a,b,x[i+6],17,-1473231341);b=ff(b,c,d,a,x[i+7],22,-45705983);a=ff(a,b,c,d,x[i+8],7,1770035416);
            d=ff(d,a,b,c,x[i+9],12,-1958414417);c=ff(c,d,a,b,x[i+10],17,-42063);b=ff(b,c,d,a,x[i+11],22,-1990404162);
            a=ff(a,b,c,d,x[i+12],7,1804603682);d=ff(d,a,b,c,x[i+13],12,-40341101);c=ff(c,d,a,b,x[i+14],17,-1502002290);
            b=ff(b,c,d,a,x[i+15],22,1236535329);a=gg(a,b,c,d,x[i+1],5,-165796510);d=gg(d,a,b,c,x[i+6],9,-1069501632);
            c=gg(c,d,a,b,x[i+11],14,643717713);b=gg(b,c,d,a,x[i+0],20,-373897302);a=gg(a,b,c,d,x[i+5],5,-701558691);
            d=gg(d,a,b,c,x[i+10],9,38016083);c=gg(c,d,a,b,x[i+15],14,-660478335);b=gg(b,c,d,a,x[i+4],20,-405537848);
            a=gg(a,b,c,d,x[i+9],5,568446438);d=gg(d,a,b,c,x[i+14],9,-1019803690);c=gg(c,d,a,b,x[i+3],14,-187363961);
            b=gg(b,c,d,a,x[i+8],20,1163531501);a=gg(a,b,c,d,x[i+13],5,-1444681467);d=gg(d,a,b,c,x[i+2],9,-51403784);
            c=gg(c,d,a,b,x[i+7],14,1735328473);b=gg(b,c,d,a,x[i+12],20,-1926607734);a=hh(a,b,c,d,x[i+5],4,-378558);
            d=hh(d,a,b,c,x[i+8],11,-2022574463);c=hh(c,d,a,b,x[i+11],16,1839030562);b=hh(b,c,d,a,x[i+14],23,-35309556);
            a=hh(a,b,c,d,x[i+1],4,-1530992060);d=hh(d,a,b,c,x[i+4],11,1272893353);c=hh(c,d,a,b,x[i+7],16,-155497632);
            b=hh(b,c,d,a,x[i+10],23,-1094730640);a=hh(a,b,c,d,x[i+13],4,681279174);d=hh(d,a,b,c,x[i+0],11,-358537222);
            c=hh(c,d,a,b,x[i+3],16,-722521979);b=hh(b,c,d,a,x[i+6],23,76029189);a=hh(a,b,c,d,x[i+9],4,-640364487);
            d=hh(d,a,b,c,x[i+12],11,-421815835);c=hh(c,d,a,b,x[i+15],16,530742520);b=hh(b,c,d,a,x[i+2],23,-995338651);
            a=ii(a,b,c,d,x[i+0],6,-198630844);d=ii(d,a,b,c,x[i+7],10,1126891415);c=ii(c,d,a,b,x[i+14],15,-1416354905);
            b=ii(b,c,d,a,x[i+5],21,-57434055);a=ii(a,b,c,d,x[i+12],6,1700485571);d=ii(d,a,b,c,x[i+3],10,-1894986606);
            c=ii(c,d,a,b,x[i+10],15,-1051523);b=ii(b,c,d,a,x[i+1],21,-2054922799);a=ii(a,b,c,d,x[i+8],6,1873313359);
            d=ii(d,a,b,c,x[i+15],10,-30611744);c=ii(c,d,a,b,x[i+6],15,-1560198380);b=ii(b,c,d,a,x[i+13],21,1309151649);
            a=ii(a,b,c,d,x[i+4],6,-145523070);d=ii(d,a,b,c,x[i+11],10,-1120210379);c=ii(c,d,a,b,x[i+2],15,718787259);
            b=ii(b,c,d,a,x[i+9],21,-343485551);
            a=ad(a,olda);b=ad(b,oldb);c=ad(c,oldc);d=ad(d,oldd);
        }
        return rh(a)+rh(b)+rh(c)+rh(d);
    }
    
    // Remove examination section
    $(document).on('click', '.remove-examination', function() {
        var examinationId = $(this).data('id');
        $(`#examination-${examinationId}`).remove();
        
        // Renumber remaining examinations
        $('.examination-container').each(function(index) {
            $(this).find('h5').text('Jenis Pemeriksaan #' + (index + 1));
        });
    });
    
    // Enable/disable input based on checkbox
    $(document).on('change', '.param-checkbox', function() {
        var isChecked = $(this).is(':checked');
        var container = $(this).closest('.parameter-row');
        container.find('.param-value').prop('disabled', !isChecked);
        
        if (isChecked) {
            container.find('.param-value').prop('required', true);
        } else {
            container.find('.param-value').prop('required', false);
        }
    });

    // Select all parameters in a section
    $(document).on('change', '.select-all-params', function() {
        var isChecked = $(this).is(':checked');
        var container = $(this).closest('.examination-container');
        
        container.find('.param-checkbox').prop('checked', isChecked).trigger('change');
    });
    
    // Add new examination section
    $('#add-examination').click(function() {
        addExaminationSection();
    });
    
    // Form validation
    $('#editLabForm').submit(function(e) {
        if (this.checkValidity() === false) {
            e.preventDefault();
            e.stopPropagation();
            $(this).addClass('was-validated');
            return false;
        }
        
        var isValid = true;
        $('.examination-container').each(function() {
            var hasSelectedParam = $(this).find('.param-checkbox:checked').length > 0;
            var jenisPemeriksaan = $(this).find('.examination-type').val();
            
            if (jenisPemeriksaan && !hasSelectedParam) {
                isValid = false;
                $(this).find('.select-all-container').after('<div class="alert alert-warning mt-2">Pilih setidaknya satu parameter</div>');
            }
        });
        
        if (!isValid) {
            e.preventDefault();
            alert('Setiap jenis pemeriksaan harus memiliki setidaknya satu parameter yang dipilih');
            return false;
        }
        
        return true;
    });
    
    // Load existing examinations
    <?php foreach ($existing_examinations as $index => $examination): ?>
        addExaminationSection(
            '<?= htmlspecialchars($examination['jenis_pemeriksaan']) ?>',
            <?= json_encode($existing_details[$examination['jenis_pemeriksaan']] ?? []) ?>
        );
    <?php endforeach; ?>
    
    // If no existing examinations, add one empty section
    <?php if (empty($existing_examinations)): ?>
        addExaminationSection();
    <?php endif; ?>
});
</script>
</body>
</html>
