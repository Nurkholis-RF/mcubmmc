<?php
// =============================================================================
// COVER MCU - SISTEM MCU
// =============================================================================
$page_title = "Cover MCU";

error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

// 1. INISIALISASI & KEAMANAN
ini_set('session.cookie_httponly', 1);
ini_set('session.use_only_cookies', 1);

session_start();

if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

$admin_data = $_SESSION['user'];
$admin_nama = $admin_data['nama'] ?? 'Administrator';

include '../conf/koneksi.php';

if ($koneksi->connect_error) {
    die("Database Error: " . $koneksi->connect_error);
}

$koneksi->set_charset("utf8mb4");

// =============================================================================
// 3. PROSES UPLOAD PDF COVER
// =============================================================================

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['upload_pdf'])) {
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/json');
    
    $response = ['success' => false, 'error' => ''];
    
    try {
        $registrasi_id = isset($_POST['registrasi_id']) ? intval($_POST['registrasi_id']) : 0;
        
        if ($registrasi_id <= 0) {
            throw new Exception('ID Registrasi tidak valid');
        }
        
        $query_data = $koneksi->prepare("
            SELECT r.id, r.no_rkm_medis, p.nm_pasien, r.tanggal
            FROM registrasi_mcu r
            JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
            WHERE r.id = ?
        ");
        $query_data->bind_param('i', $registrasi_id);
        $query_data->execute();
        $result_data = $query_data->get_result();
        
        if ($result_data->num_rows == 0) {
            throw new Exception('Data registrasi tidak ditemukan');
        }
        
        $data_reg = $result_data->fetch_assoc();
        $no_rkm_medis = $data_reg['no_rkm_medis'];
        $nama_pasien = $data_reg['nm_pasien'];
        $tanggal_registrasi = $data_reg['tanggal'];
        
        $query_cek = $koneksi->prepare("SELECT id, file_pdf FROM cover WHERE registrasi_id = ?");
        $query_cek->bind_param('i', $registrasi_id);
        $query_cek->execute();
        $result_cek = $query_cek->get_result();
        $existing_cover = $result_cek->fetch_assoc();
        $cover_id = $existing_cover ? $existing_cover['id'] : null;
        $old_file = $existing_cover ? $existing_cover['file_pdf'] : null;
        
        if (!isset($_FILES['pdf_file']) || $_FILES['pdf_file']['error'] !== UPLOAD_ERR_OK) {
            $error_messages = [
                UPLOAD_ERR_INI_SIZE => 'Ukuran file melebihi batas server',
                UPLOAD_ERR_FORM_SIZE => 'Ukuran file terlalu besar',
                UPLOAD_ERR_PARTIAL => 'File hanya terupload sebagian',
                UPLOAD_ERR_NO_FILE => 'Tidak ada file yang diupload',
                UPLOAD_ERR_NO_TMP_DIR => 'Folder temporary tidak ditemukan',
                UPLOAD_ERR_CANT_WRITE => 'Gagal menulis file',
                UPLOAD_ERR_EXTENSION => 'Upload file ditolak'
            ];
            $error_code = isset($_FILES['pdf_file']['error']) ? $_FILES['pdf_file']['error'] : UPLOAD_ERR_NO_FILE;
            throw new Exception($error_messages[$error_code] ?? 'Upload gagal');
        }
        
        $file_tmp = $_FILES['pdf_file']['tmp_name'];
        $file_name = $_FILES['pdf_file']['name'];
        $file_size = $_FILES['pdf_file']['size'];
        $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
        
        if ($file_ext !== 'pdf') {
            throw new Exception('Hanya file PDF yang diperbolehkan');
        }
        
        $max_size = 10 * 1024 * 1024;
        if ($file_size > $max_size) {
            throw new Exception('Ukuran file maksimal 10MB');
        }
        
        $upload_dir = dirname(dirname(__FILE__)) . '/uploads/cover_pdf/';
        
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        
        if (!is_writable($upload_dir)) {
            chmod($upload_dir, 0777);
            if (!is_writable($upload_dir)) {
                throw new Exception('Direktori upload tidak dapat ditulis');
            }
        }
        
        if (!empty($old_file)) {
            $old_file_path = $upload_dir . $old_file;
            if (file_exists($old_file_path)) {
                unlink($old_file_path);
            }
        }
        
        $new_filename = sprintf(
            'cover_%d_%s.pdf',
            $registrasi_id,
            $no_rkm_medis
        );
        
        $new_filename = preg_replace('/[^a-zA-Z0-9_.-]/', '_', $new_filename);
        $upload_path = $upload_dir . $new_filename;
        
        if (move_uploaded_file($file_tmp, $upload_path)) {
            if ($cover_id) {
                $update = $koneksi->prepare("UPDATE cover SET file_pdf = ?, updated_at = NOW() WHERE id = ?");
                $update->bind_param('si', $new_filename, $cover_id);
                if ($update->execute()) {
                    $response = [
                        'success' => true,
                        'message' => 'File PDF berhasil diupdate',
                        'filename' => $new_filename,
                        'registrasi_id' => $registrasi_id
                    ];
                } else {
                    if (file_exists($upload_path)) {
                        unlink($upload_path);
                    }
                    throw new Exception('Gagal menyimpan ke database: ' . $update->error);
                }
            } else {
                $insert = $koneksi->prepare("INSERT INTO cover (registrasi_id, no_rkm_medis, nama_pasien, tanggal_registrasi, file_pdf) VALUES (?, ?, ?, ?, ?)");
                $insert->bind_param('issss', $registrasi_id, $no_rkm_medis, $nama_pasien, $tanggal_registrasi, $new_filename);
                if ($insert->execute()) {
                    $response = [
                        'success' => true,
                        'message' => 'File PDF berhasil diupload',
                        'filename' => $new_filename,
                        'registrasi_id' => $registrasi_id
                    ];
                } else {
                    if (file_exists($upload_path)) {
                        unlink($upload_path);
                    }
                    throw new Exception('Gagal menyimpan ke database: ' . $insert->error);
                }
            }
        } else {
            throw new Exception('Gagal mengupload file');
        }
        
    } catch (Exception $e) {
        $response = [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
    
    echo json_encode($response);
    exit;
}

// =============================================================================
// 4. PROSES HAPUS PDF COVER
// =============================================================================

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['delete_pdf'])) {
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/json');
    
    $response = ['success' => false, 'error' => ''];
    
    try {
        $cover_id = isset($_POST['cover_id']) ? intval($_POST['cover_id']) : 0;
        
        if ($cover_id <= 0) {
            throw new Exception('ID tidak valid');
        }
        
        $query = $koneksi->prepare("SELECT file_pdf FROM cover WHERE id = ?");
        $query->bind_param('i', $cover_id);
        $query->execute();
        $result = $query->get_result();
        $data = $result->fetch_assoc();
        
        if ($data && !empty($data['file_pdf'])) {
            $upload_dir = dirname(dirname(__FILE__)) . '/uploads/cover_pdf/';
            $file_path = $upload_dir . $data['file_pdf'];
            
            if (file_exists($file_path)) {
                unlink($file_path);
            }
            
            $update = $koneksi->prepare("UPDATE cover SET file_pdf = NULL, updated_at = NOW() WHERE id = ?");
            $update->bind_param('i', $cover_id);
            
            if ($update->execute()) {
                $response = [
                    'success' => true, 
                    'message' => 'File PDF berhasil dihapus'
                ];
            } else {
                throw new Exception('Gagal menghapus dari database: ' . $update->error);
            }
        } else {
            throw new Exception('File tidak ditemukan');
        }
        
    } catch (Exception $e) {
        $response = [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
    
    echo json_encode($response);
    exit;
}

// =============================================================================
// 5. AMBIL SEMUA DATA REGISTRASI MCU DENGAN STATUS COVER
// =============================================================================

$query_registrasi = "SELECT 
                        r.id,
                        r.no_rkm_medis,
                        r.tanggal,
                        r.jenis_pembiayaan,
                        p.nm_pasien,
                        p.tgl_lahir,
                        p.jk,
                        p.perusahaan_pasien,
                        pr.nama_perusahaan,
                        c.id AS cover_id,
                        c.file_pdf,
                        c.created_at AS cover_created_at
                    FROM registrasi_mcu r
                    LEFT JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis
                    LEFT JOIN perusahaan pr ON p.perusahaan_pasien = pr.kode_perusahaan
                    LEFT JOIN cover c ON r.id = c.registrasi_id
                    ORDER BY r.tanggal DESC, r.id DESC";

$result_registrasi = $koneksi->query($query_registrasi);

if ($result_registrasi === false) {
    die("Query error: " . $koneksi->error);
}

function calculateAge($birthdate) {
    if (empty($birthdate)) return '-';
    $birth = new DateTime($birthdate);
    $today = new DateTime();
    return $today->diff($birth)->y;
}

function formatDate($date) {
    if (empty($date)) return '-';
    return date('d/m/Y', strtotime($date));
}

include 'header.php';
include 'sidebar.php';
?>

<div id="content-wrapper" class="d-flex flex-column">
    <div id="content">
        <?php include 'navbar.php'; ?>
        
        <div class="container-fluid">
            <div class="d-sm-flex align-items-center justify-content-between mb-4">
                <h1 class="h3 mb-0 text-gray-800"><i class="fas fa-file-pdf mr-2"></i><?php echo $page_title; ?></h1>
                <div class="text-muted small"><?php echo date('l, d F Y'); ?></div>
            </div>

            <!-- Notifikasi -->
            <?php if (isset($_SESSION['cover_message'])): ?>
            <div class="alert alert-<?= $_SESSION['cover_message_type'] ?> alert-dismissible fade show" role="alert">
                <i class="fas <?= $_SESSION['cover_message_type'] == 'success' ? 'fa-check-circle' : 'fa-exclamation-triangle' ?> mr-2"></i>
                <?= htmlspecialchars($_SESSION['cover_message']) ?>
                <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <?php 
            unset($_SESSION['cover_message']);
            unset($_SESSION['cover_message_type']);
            endif; ?>

            <div class="card shadow mb-4">
                <div class="card-header py-3 bg-primary text-white">
                    <h6 class="m-0 font-weight-bold"><i class="fas fa-users mr-2"></i>Daftar Pasien MCU</h6>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover" id="dataTable" width="100%" cellspacing="0">
                            <thead class="thead-light">
                                <tr>
                                    <th width="5%">No</th>
                                    <th width="10%">Tanggal MCU</th>
                                    <th width="10%">No RM</th>
                                    <th width="15%">Nama Pasien</th>
                                    <th width="8%">Usia</th>
                                    <th width="20%">Perusahaan</th>
                                    <th width="12%">Jenis Pembiayaan</th>
                                    <th width="10%">Status PDF</th>
                                    <th width="10%">Aksi</th>
                                 </tr>
                            </thead>
                            <tbody>
                                <?php if ($result_registrasi->num_rows > 0): ?>
                                    <?php $no = 1; ?>
                                    <?php while ($row = $result_registrasi->fetch_assoc()): ?>
                                        <?php 
                                        $usia = calculateAge($row['tgl_lahir']);
                                        $jk_text = $row['jk'] === 'L' ? 'L' : 'P';
                                        $financing_badge_class = ($row['jenis_pembiayaan'] === 'Mandiri') ? 'badge-mandiri' : 'badge-perusahaan';
                                        $has_pdf = !empty($row['file_pdf']);
                                        ?>
                                        <tr data-id="<?= $row['id'] ?>">
                                            <td class="text-center"><?= $no++ ?></td>
                                            <td class="text-center"><?= formatDate($row['tanggal']) ?></td>
                                            <td class="text-center">
                                                <span class="badge badge-primary">
                                                    <?= htmlspecialchars($row['no_rkm_medis']) ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?= htmlspecialchars($row['nm_pasien']) ?><br>
                                                <small class="text-muted"><?= $jk_text ?></small>
                                            </td>
                                            <td class="text-center"><?= $usia ?> th</td>
                                            <td><?= htmlspecialchars($row['nama_perusahaan'] ?? ($row['perusahaan_pasien'] ?? '-')) ?></td>
                                            <td>
                                                <span class="badge <?= $financing_badge_class ?>">
                                                    <?= htmlspecialchars($row['jenis_pembiayaan']) ?>
                                                </span>
                                            </td>
                                            <td class="text-center" id="pdf-status-<?= $row['id'] ?>">
                                                <?php if ($has_pdf): ?>
                                                    <span class="badge badge-success">
                                                        <i class="fas fa-check-circle mr-1"></i>Sudah Upload
                                                    </span>
                                                <?php else: ?>
                                                    <span class="badge badge-warning">
                                                        <i class="fas fa-clock mr-1"></i>Belum Upload
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-center">
                                                <div class="btn-group" role="group">
                                                    <?php if ($has_pdf): ?>
                                                        <a href="../uploads/cover_pdf/<?= $row['file_pdf'] ?>" 
                                                           class="btn btn-sm btn-success" 
                                                           title="Download PDF"
                                                           download>
                                                            <i class="fas fa-download"></i>
                                                        </a>
                                                        <a href="../uploads/cover_pdf/<?= $row['file_pdf'] ?>" 
                                                           target="_blank" 
                                                           class="btn btn-sm btn-info" 
                                                           title="Lihat PDF">
                                                            <i class="fas fa-eye"></i>
                                                        </a>
                                                        <button class="btn btn-sm btn-danger btn-delete-pdf" 
                                                                data-id="<?= $row['id'] ?>" 
                                                                data-cover-id="<?= $row['cover_id'] ?>"
                                                                title="Hapus PDF">
                                                            <i class="fas fa-trash-alt"></i>
                                                        </button>
                                                    <?php else: ?>
                                                        <a href="cetak_cover.php?registrasi_mcu_id=<?= $row['id'] ?>&auto_save=1" 
                                                           class="btn btn-sm btn-primary" 
                                                           title="Buat Cover PDF">
                                                            <i class="fas fa-file-pdf mr-1"></i> Buat Cover
                                                        </a>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="9" class="text-center py-4">
                                            <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                                            <p class="text-muted">Tidak ada data registrasi MCU ditemukan</p>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <?php include 'footer.php'; ?>
    </div>
</div>

<!-- Modal Upload PDF -->
<div class="modal fade" id="uploadPdfModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title">
                    <i class="fas fa-file-pdf mr-2"></i>Upload File PDF Cover
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form id="uploadPdfForm" enctype="multipart/form-data">
                <div class="modal-body">
                    <input type="hidden" name="registrasi_id" id="upload_registrasi_id">
                    <input type="hidden" name="upload_pdf" value="1">
                    <div class="form-group">
                        <label class="font-weight-bold">Pasien:</label>
                        <p class="form-control-static" id="upload_pasien_info">-</p>
                    </div>
                    <div class="form-group">
                        <label class="font-weight-bold">Pilih File PDF <span class="text-danger">*</span></label>
                        <input type="file" name="pdf_file" id="pdf_file" class="form-control-file" accept=".pdf" required>
                        <small class="form-text text-muted">Maksimal ukuran file 10MB, format PDF.</small>
                    </div>
                    <div id="uploadProgress" class="progress mt-2" style="display:none;">
                        <div class="progress-bar progress-bar-striped progress-bar-animated" role="progressbar" style="width: 100%">Mengupload...</div>
                    </div>
                    <div id="uploadResult" class="mt-2"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary" id="btnUpload">
                        <i class="fas fa-upload mr-1"></i>Upload
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
.badge-mandiri {
    background-color: #f6c23e;
    color: #fff;
}

.badge-perusahaan {
    background-color: #36b9cc;
    color: #fff;
}

.table-hover tbody tr:hover {
    background-color: rgba(78, 115, 223, 0.05);
}

.btn-group .btn {
    margin: 0 2px;
}
</style>

<script>
$(document).ready(function() {
    $('#dataTable').DataTable({
        "pageLength": 20,
        "language": {
            "url": "//cdn.datatables.net/plug-ins/1.10.24/i18n/Indonesian.json"
        },
        "order": [],
        "aaSorting": []
    });
    
    $(document).on('click', '.btn-upload-pdf', function() {
        var registrasi_id = $(this).data('id');
        var nama_pasien = $(this).data('nama');
        var no_rm = $(this).data('no-rm');
        
        $('#upload_registrasi_id').val(registrasi_id);
        $('#upload_pasien_info').html('<strong>' + nama_pasien + '</strong><br><small class="text-muted">No RM: ' + no_rm + '</small>');
        $('#pdf_file').val('');
        $('#uploadResult').html('');
        $('#uploadProgress').hide();
        $('#uploadPdfModal').modal('show');
    });
    
    $('#uploadPdfForm').on('submit', function(e) {
        e.preventDefault();
        
        var formData = new FormData(this);
        
        var fileInput = $('#pdf_file')[0];
        if (!fileInput.files || fileInput.files.length === 0) {
            $('#uploadResult').html('<div class="alert alert-danger">Silakan pilih file PDF terlebih dahulu</div>');
            return;
        }
        
        var file = fileInput.files[0];
        if (file.type !== 'application/pdf') {
            $('#uploadResult').html('<div class="alert alert-danger">Hanya file PDF yang diperbolehkan</div>');
            return;
        }
        
        if (file.size > 10 * 1024 * 1024) {
            $('#uploadResult').html('<div class="alert alert-danger">Ukuran file maksimal 10MB</div>');
            return;
        }
        
        $('#uploadProgress').show();
        $('#btnUpload').prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-1"></i>Uploading...');
        $('#uploadResult').html('');
        
        $.ajax({
            url: 'cover.php',
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    $('#uploadResult').html('<div class="alert alert-success">' + response.message + '</div>');
                    setTimeout(function() {
                        location.reload();
                    }, 1500);
                } else {
                    $('#uploadResult').html('<div class="alert alert-danger">' + (response.error || 'Gagal upload') + '</div>');
                    $('#uploadProgress').hide();
                    $('#btnUpload').prop('disabled', false).html('<i class="fas fa-upload mr-1"></i>Upload');
                }
            },
            error: function(xhr, status, error) {
                console.error('AJAX Error:', xhr.responseText);
                $('#uploadResult').html('<div class="alert alert-danger">Terjadi kesalahan: ' + error + '</div>');
                $('#uploadProgress').hide();
                $('#btnUpload').prop('disabled', false).html('<i class="fas fa-upload mr-1"></i>Upload');
            }
        });
    });
    
    $(document).on('click', '.btn-delete-pdf', function(e) {
        e.preventDefault();
        var registrasi_id = $(this).data('id');
        var cover_id = $(this).data('cover-id');
        
        if (confirm('Yakin ingin menghapus file PDF cover ini?')) {
            $.ajax({
                url: 'cover.php',
                type: 'POST',
                data: { delete_pdf: 1, cover_id: cover_id },
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        location.reload();
                    } else {
                        alert('Gagal menghapus: ' + response.error);
                    }
                },
                error: function(xhr, status, error) {
                    console.error('Delete Error:', xhr.responseText);
                    alert('Terjadi kesalahan saat menghapus file');
                }
            });
        }
    });
    
    $('#uploadPdfModal').on('hidden.bs.modal', function() {
        $('#uploadPdfForm')[0].reset();
        $('#uploadResult').html('');
        $('#uploadProgress').hide();
        $('#btnUpload').prop('disabled', false).html('<i class="fas fa-upload mr-1"></i>Upload');
    });
});
</script>

<?php
$koneksi->close();
?>
