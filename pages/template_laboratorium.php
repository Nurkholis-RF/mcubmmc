<?php
// =============================================================================
// TEMPLATE LABORATORIUM - SISTEM MCU
// =============================================================================

// 1. INISIALISASI & KEAMANAN
// =============================================================================

// Setting keamanan dasar session
ini_set('session.cookie_httponly', 1); // Mencegah XSS
ini_set('session.use_only_cookies', 1); // Hanya gunakan cookies

// Start session
session_start();

// Cek login dan role
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// Ambil data admin
$admin_data = $_SESSION['user'];
$admin_nama = $admin_data['nama'] ?? 'Administrator';

// =============================================================================
// 2. KONEKSI DATABASE
// =============================================================================
include '../conf/koneksi.php';

// =============================================================================
// 3. HANDLE FORM SUBMISSIONS
// =============================================================================
$notif = '';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (isset($_POST['add_template'])) {
        $jenis_pemeriksaan = trim($_POST['jenis_pemeriksaan'] ?? '');
        $sub_jenis = trim($_POST['sub_jenis'] ?? '');
        $parameter = trim($_POST['parameter'] ?? '');
        $nilai_rujukan = trim($_POST['nilai_rujukan'] ?? '');
        $satuan = trim($_POST['satuan'] ?? '');
        
        if (!empty($jenis_pemeriksaan) && !empty($parameter)) {
            $stmt = $koneksi->prepare("SELECT COUNT(*) FROM template_laboratorium 
                WHERE jenis_pemeriksaan = ? AND parameter = ?");
            $stmt->bind_param('ss', $jenis_pemeriksaan, $parameter);
            $stmt->execute();
            $stmt->bind_result($count);
            $stmt->fetch();
            $stmt->close();
            
            if ($count == 0) {
                // Ambil display_order terakhir untuk jenis ini
                $stmt = $koneksi->prepare("SELECT COALESCE(MAX(display_order), 0) + 1 
                    FROM template_laboratorium WHERE jenis_pemeriksaan = ?");
                $stmt->bind_param('s', $jenis_pemeriksaan);
                $stmt->execute();
                $stmt->bind_result($display_order);
                $stmt->fetch();
                $stmt->close();
                
                $stmt = $koneksi->prepare("INSERT INTO template_laboratorium 
                    (jenis_pemeriksaan, sub_jenis, parameter, nilai_rujukan, satuan, display_order) 
                    VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->bind_param('sssssi', $jenis_pemeriksaan, $sub_jenis, $parameter, $nilai_rujukan, $satuan, $display_order);
                
                if ($stmt->execute()) {
                    $_SESSION['success_message'] = 'Template berhasil ditambahkan';
                    header("Location: ".$_SERVER['PHP_SELF']);
                    exit;
                }
            } else {
                $_SESSION['error_message'] = 'Parameter sudah ada untuk jenis pemeriksaan ini';
            }
        } else {
            $_SESSION['error_message'] = 'Jenis pemeriksaan dan parameter tidak boleh kosong';
        }
        header("Location: ".$_SERVER['PHP_SELF']);
        exit;
    } 
    elseif (isset($_POST['update_template'])) {
        $id = intval($_POST['id'] ?? 0);
        $jenis_pemeriksaan = trim($_POST['jenis_pemeriksaan'] ?? '');
        $sub_jenis = trim($_POST['sub_jenis'] ?? '');
        $parameter = trim($_POST['parameter'] ?? '');
        $nilai_rujukan = trim($_POST['nilai_rujukan'] ?? '');
        $satuan = trim($_POST['satuan'] ?? '');
        
        if ($id > 0 && !empty($jenis_pemeriksaan) && !empty($parameter)) {
            $stmt = $koneksi->prepare("SELECT COUNT(*) FROM template_laboratorium 
                WHERE jenis_pemeriksaan = ? AND parameter = ? AND id != ?");
            $stmt->bind_param('ssi', $jenis_pemeriksaan, $parameter, $id);
            $stmt->execute();
            $stmt->bind_result($count);
            $stmt->fetch();
            $stmt->close();
            
            if ($count == 0) {
                $stmt = $koneksi->prepare("UPDATE template_laboratorium SET 
                    jenis_pemeriksaan = ?, sub_jenis = ?, parameter = ?, nilai_rujukan = ?, satuan = ?
                    WHERE id = ?");
                $stmt->bind_param('sssssi', $jenis_pemeriksaan, $sub_jenis, $parameter, $nilai_rujukan, $satuan, $id);
                
                if ($stmt->execute()) {
                    $_SESSION['success_message'] = 'Template berhasil diperbarui';
                }
            } else {
                $_SESSION['error_message'] = 'Parameter sudah ada untuk jenis pemeriksaan ini';
            }
        } else {
            $_SESSION['error_message'] = 'Data tidak valid';
        }
        header("Location: ".$_SERVER['PHP_SELF']);
        exit;
    } 
    elseif (isset($_POST['delete_template'])) {
        $id = intval($_POST['id'] ?? 0);
        
        if ($id > 0) {
            $stmt = $koneksi->prepare("DELETE FROM template_laboratorium WHERE id = ?");
            $stmt->bind_param('i', $id);
            
            if ($stmt->execute()) {
                $_SESSION['success_message'] = 'Template berhasil dihapus';
            }
        } else {
            $_SESSION['error_message'] = 'ID template tidak valid';
        }
        header("Location: ".$_SERVER['PHP_SELF']);
        exit;
    }
    elseif (isset($_POST['save_order'])) {
        // Handle save order dari drag & drop
        $order_data = json_decode($_POST['order_data'], true);
        
        if (is_array($order_data)) {
            $success = true;
            foreach ($order_data as $item) {
                $id = intval($item['id']);
                $display_order = intval($item['order']);
                
                $stmt = $koneksi->prepare("UPDATE template_laboratorium 
                    SET display_order = ? WHERE id = ?");
                $stmt->bind_param('ii', $display_order, $id);
                
                if (!$stmt->execute()) {
                    $success = false;
                }
                $stmt->close();
            }
            
            if ($success) {
                $_SESSION['success_message'] = 'Urutan template berhasil disimpan';
            } else {
                $_SESSION['error_message'] = 'Gagal menyimpan urutan template';
            }
        }
        header("Location: ".$_SERVER['PHP_SELF']);
        exit;
    }
}

// Tampilkan notifikasi
if (isset($_SESSION['success_message'])) {
    $notif = '<div class="alert alert-success alert-dismissible fade show" role="alert">
                '.$_SESSION['success_message'].'
                <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>';
    unset($_SESSION['success_message']);
}

if (isset($_SESSION['error_message'])) {
    $notif = '<div class="alert alert-danger alert-dismissible fade show" role="alert">
                '.$_SESSION['error_message'].'
                <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>';
    unset($_SESSION['error_message']);
}

// =============================================================================
// 4. AMBIL DATA DARI DATABASE
// =============================================================================
$templates = [];
$jenis_pemeriksaan_list = [];
$sub_jenis_list = [];

// Query dengan ORDER BY display_order untuk mengurutkan berdasarkan urutan drag & drop
$result = $koneksi->query("SELECT * FROM template_laboratorium 
    ORDER BY 
        CASE 
            WHEN jenis_pemeriksaan = 'HEMATOLOGI' THEN 1
            WHEN jenis_pemeriksaan = 'HEMOSTASIS' THEN 2
            WHEN jenis_pemeriksaan = 'URINALISA' THEN 3
            WHEN jenis_pemeriksaan = 'KIMIA KLINIK' THEN 4
            WHEN jenis_pemeriksaan = 'FESES' THEN 5
            WHEN jenis_pemeriksaan = 'NARKOBA' THEN 6
            WHEN jenis_pemeriksaan = 'SEROLOGI' THEN 7
            WHEN jenis_pemeriksaan = 'PARASITOLOGI' THEN 8
            WHEN jenis_pemeriksaan = 'BAKTERIOLOGI' THEN 9
            WHEN jenis_pemeriksaan = 'IMUNOSEROLOGI' THEN 10
            ELSE 11
        END,
        COALESCE(display_order, 99999),
        sub_jenis, 
        parameter");

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $templates[] = $row;
    }
}

$result = $koneksi->query("SELECT DISTINCT jenis_pemeriksaan FROM template_laboratorium ORDER BY jenis_pemeriksaan");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $jenis_pemeriksaan_list[] = $row['jenis_pemeriksaan'];
    }
}

$result = $koneksi->query("SELECT DISTINCT sub_jenis FROM template_laboratorium 
    WHERE sub_jenis IS NOT NULL AND sub_jenis != '' ORDER BY sub_jenis");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $sub_jenis_list[] = $row['sub_jenis'];
    }
}

// =============================================================================
// 5. TAMPILAN HTML
// =============================================================================
include 'header.php';
include 'sidebar.php';
?>

<!-- Content Wrapper -->
<div id="content-wrapper" class="d-flex flex-column">
    <!-- Main Content -->
    <div id="content">
        <?php include 'navbar.php'; ?>
        
        <!-- Begin Page Content -->
        <div class="container-fluid">
            <!-- Page Heading -->
            <div class="d-sm-flex align-items-center justify-content-between mb-4">
                <h1 class="h3 mb-0 text-gray-800"><i class="fas fa-file-alt mr-2"></i>Template Laboratorium</h1>
                <div class="text-muted small"><?php echo date('l, d F Y'); ?></div>
            </div>

            <!-- Notifications -->
            <?php if ($notif): ?>
                <div class="mb-3"><?= $notif ?></div>
            <?php endif; ?>

            <!-- Tabs Navigation -->
            <ul class="nav nav-tabs mb-4">
                <li class="nav-item">
                    <a class="nav-link" href="input_laboratorium.php">
                        <i class="fas fa-edit mr-2"></i>Form Input
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="input_laboratorium.php?tab=hasil">
                        <i class="fas fa-list mr-2"></i>Hasil
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link active" href="#">
                        <i class="fas fa-file-alt mr-2"></i>Template Laboratorium
                    </a>
                </li>
            </ul>

            <!-- Main Content -->
            <div class="row">
                <div class="col-lg-12">
                    <!-- Form Tambah Template -->
                    <div class="card shadow mb-4">
                        <div class="card-header py-3 bg-primary text-white">
                            <h6 class="m-0 font-weight-bold"><i class="fas fa-plus-circle mr-2"></i>Tambah Template Baru</h6>
                        </div>
                        <div class="card-body">
                            <form method="post" id="addTemplateForm">
                                <div class="row">
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label>Jenis Pemeriksaan</label>
                                            <input type="text" class="form-control" 
                                                   name="jenis_pemeriksaan" 
                                                   required
                                                   list="jenisList"
                                                   placeholder="Masukkan jenis pemeriksaan">
                                            <datalist id="jenisList">
                                                <?php foreach ($jenis_pemeriksaan_list as $jenis): ?>
                                                    <option value="<?= htmlspecialchars($jenis) ?>">
                                                <?php endforeach; ?>
                                            </datalist>
                                        </div>
                                    </div>
                                    <div class="col-md-2">
                                        <div class="form-group">
                                            <label>Sub Jenis</label>
                                            <input type="text" class="form-control" 
                                                   name="sub_jenis"
                                                   list="subJenisList"
                                                   placeholder="Sub jenis (opsional)">
                                            <datalist id="subJenisList">
                                                <?php foreach ($sub_jenis_list as $sub_jenis): ?>
                                                    <option value="<?= htmlspecialchars($sub_jenis) ?>">
                                                <?php endforeach; ?>
                                            </datalist>
                                        </div>
                                    </div>
                                    <div class="col-md-2">
                                        <div class="form-group">
                                            <label>Parameter</label>
                                            <input type="text" class="form-control" 
                                                   name="parameter" 
                                                   required
                                                   placeholder="Nama parameter">
                                        </div>
                                    </div>
                                    <div class="col-md-2">
                                        <div class="form-group">
                                            <label>Nilai Rujukan</label>
                                            <input type="text" class="form-control" 
                                                   name="nilai_rujukan" 
                                                   required
                                                   placeholder="Nilai rujukan">
                                        </div>
                                    </div>
                                    <div class="col-md-2">
                                        <div class="form-group">
                                            <label>Satuan</label>
                                            <input type="text" class="form-control" 
                                                   name="satuan" 
                                                   required
                                                   placeholder="Satuan">
                                        </div>
                                    </div>
                                    <div class="col-md-1">
                                        <div class="form-group">
                                            <label>&nbsp;</label>
                                            <button type="submit" name="add_template" 
                                                    class="btn btn-primary btn-block">
                                                <i class="fas fa-plus"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Daftar Template dengan Drag & Drop -->
                    <div class="card shadow">
                        <div class="card-header py-3 bg-primary text-white d-flex justify-content-between align-items-center">
                            <h6 class="m-0 font-weight-bold"><i class="fas fa-file-alt mr-2"></i>Daftar Template Laboratorium</h6>
                            <div>
                                <button type="button" class="btn btn-light btn-sm mr-2" id="saveOrderBtn" style="display:none;">
                                    <i class="fas fa-save mr-2"></i>Simpan Urutan
                                </button>
                                <button type="button" class="btn btn-light btn-sm" id="refreshTemplateList">
                                    <i class="fas fa-sync-alt mr-2"></i>Refresh
                                </button>
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="alert alert-info d-flex align-items-center mb-3">
                                <i class="fas fa-info-circle mr-2"></i>
                                <div>
                                    <strong>Drag & Drop:</strong> Seret icon <i class="fas fa-grip-vertical"></i> untuk mengubah urutan. 
                                    Klik "Simpan Urutan" untuk menyimpan perubahan ke database.
                                </div>
                            </div>
                            
                            <div class="table-responsive">
                                <table class="table table-bordered table-hover" id="templateTable">
                                    <thead class="bg-light">
                                        <tr>
                                            <th width="3%"><i class="fas fa-grip-vertical"></i></th>
                                            <th width="5%">No</th>
                                            <th width="15%">Jenis Pemeriksaan</th>
                                            <th width="15%">Sub Jenis</th>
                                            <th width="20%">Parameter</th>
                                            <th width="20%">Nilai Rujukan</th>
                                            <th width="10%">Satuan</th>
                                            <th width="15%">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody id="sortableTableBody">
                                        <?php 
                                        $current_jenis = '';
                                        $current_sub = '';
                                        $row_number = 0;
                                        $display_order = 0;
                                        foreach ($templates as $template): 
                                            $row_number++;
                                            $display_order++;
                                            
                                            if ($current_jenis != $template['jenis_pemeriksaan']) {
                                                $current_jenis = $template['jenis_pemeriksaan'];
                                                $current_sub = '';
                                        ?>
                                        <tr class="table-primary text-white jenis-header" data-jenis="<?= htmlspecialchars($template['jenis_pemeriksaan']) ?>">
                                            <td colspan="8" class="font-weight-bold">
                                                <i class="fas fa-folder mr-2"></i><?= htmlspecialchars($template['jenis_pemeriksaan']) ?>
                                            </td>
                                        </tr>
                                        <?php 
                                            }
                                            
                                            if (!empty($template['sub_jenis']) && $current_sub != $template['sub_jenis']) {
                                                $current_sub = $template['sub_jenis'];
                                        ?>
                                        <tr class="table-info text-white subjenis-header" data-subjenis="<?= htmlspecialchars($template['sub_jenis']) ?>">
                                            <td colspan="8" class="font-weight-bold">
                                                &nbsp;&nbsp;&nbsp;<i class="fas fa-folder-open mr-2"></i><?= htmlspecialchars($template['sub_jenis']) ?>
                                            </td>
                                        </tr>
                                        <?php } ?>
                                        <tr class="sortable-row" 
                                            data-id="<?= $template['id'] ?>" 
                                            data-order="<?= $display_order ?>"
                                            data-jenis="<?= htmlspecialchars($template['jenis_pemeriksaan']) ?>"
                                            data-subjenis="<?= htmlspecialchars($template['sub_jenis']) ?>">
                                            <td class="text-center drag-handle" style="cursor: move;">
                                                <i class="fas fa-grip-vertical text-muted"></i>
                                            </td>
                                            <td class="text-center order-number"><?= $row_number ?></td>
                                            <td><?= htmlspecialchars($template['jenis_pemeriksaan']) ?></td>
                                            <td><?= !empty($template['sub_jenis']) ? htmlspecialchars($template['sub_jenis']) : '-' ?></td>
                                            <td><?= htmlspecialchars($template['parameter']) ?></td>
                                            <td><?= htmlspecialchars($template['nilai_rujukan']) ?></td>
                                            <td><?= htmlspecialchars($template['satuan']) ?></td>
                                            <td class="text-center">
                                                <button type="button" class="btn btn-sm btn-primary btn-edit-template" 
                                                    data-id="<?= $template['id'] ?>"
                                                    data-jenis="<?= htmlspecialchars($template['jenis_pemeriksaan']) ?>"
                                                    data-subjenis="<?= htmlspecialchars($template['sub_jenis']) ?>"
                                                    data-parameter="<?= htmlspecialchars($template['parameter']) ?>"
                                                    data-nilai="<?= htmlspecialchars($template['nilai_rujukan']) ?>"
                                                    data-satuan="<?= htmlspecialchars($template['satuan']) ?>">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <button type="button" class="btn btn-sm btn-danger btn-delete-template" 
                                                    data-id="<?= $template['id'] ?>"
                                                    data-parameter="<?= htmlspecialchars($template['parameter']) ?>">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <?php include 'footer.php'; ?>
    </div>
</div>

<!-- Edit Modal - DIPERBESAR -->
<div class="modal fade" id="editModal" tabindex="-1" role="dialog" aria-labelledby="editModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="editModalLabel">
                    <i class="fas fa-edit mr-2"></i>Edit Template Laboratorium
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form method="post" id="editForm">
                <input type="hidden" name="id" id="edit_id">
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Jenis Pemeriksaan</label>
                                <input type="text" class="form-control" 
                                       id="edit_jenis_pemeriksaan" 
                                       name="jenis_pemeriksaan" 
                                       required
                                       list="jenisListEdit">
                                <datalist id="jenisListEdit">
                                    <?php foreach ($jenis_pemeriksaan_list as $jenis): ?>
                                        <option value="<?= htmlspecialchars($jenis) ?>">
                                    <?php endforeach; ?>
                                </datalist>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Sub Jenis</label>
                                <input type="text" class="form-control" 
                                       id="edit_sub_jenis" 
                                       name="sub_jenis"
                                       list="subJenisListEdit">
                                <datalist id="subJenisListEdit">
                                    <?php foreach ($sub_jenis_list as $sub_jenis): ?>
                                        <option value="<?= htmlspecialchars($sub_jenis) ?>">
                                    <?php endforeach; ?>
                                </datalist>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Parameter</label>
                                <input type="text" class="form-control" 
                                       id="edit_parameter" 
                                       name="parameter" 
                                       required>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Nilai Rujukan</label>
                                <input type="text" class="form-control" 
                                       id="edit_nilai_rujukan" 
                                       name="nilai_rujukan" 
                                       required>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Satuan</label>
                                <input type="text" class="form-control" 
                                       id="edit_satuan" 
                                       name="satuan" 
                                       required>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">
                        <i class="fas fa-times mr-2"></i>Batal
                    </button>
                    <button type="submit" name="update_template" class="btn btn-primary">
                        <i class="fas fa-save mr-2"></i>Simpan Perubahan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Delete Modal - DIPERBESAR -->
<div class="modal fade" id="deleteModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-md" role="document">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title">
                    <i class="fas fa-exclamation-triangle mr-2"></i>Konfirmasi Hapus
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div class="text-center mb-3">
                    <i class="fas fa-trash-alt fa-3x text-danger"></i>
                </div>
                <p>Apakah Anda yakin ingin menghapus template:</p>
                <div class="alert alert-warning p-3">
                    <strong id="delete_template_name" class="d-block mb-1"></strong>
                    <small>Tindakan ini tidak dapat dibatalkan.</small>
                </div>
            </div>
            <form method="post" id="deleteForm">
                <input type="hidden" name="id" id="delete_id">
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">
                        <i class="fas fa-times mr-2"></i>Batal
                    </button>
                    <button type="submit" name="delete_template" class="btn btn-danger">
                        <i class="fas fa-trash mr-2"></i>Hapus
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Save Order Form (Hidden) -->
<form method="post" id="saveOrderForm" style="display: none;">
    <input type="hidden" name="save_order" value="1">
    <input type="hidden" name="order_data" id="orderData">
</form>

<!-- Load Sortable.js -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/Sortable/1.14.0/Sortable.min.js"></script>

<script>
$(document).ready(function() {
    // Auto close alert
    setTimeout(function() {
        $(".alert").alert('close');
    }, 5000);
    
    // Refresh button
    $('#refreshTemplateList').click(function() {
        location.reload();
    });

    // Initialize Sortable.js untuk drag & drop
    var sortableTableBody = document.getElementById('sortableTableBody');
    var sortable = Sortable.create(sortableTableBody, {
        animation: 150,
        handle: '.drag-handle',
        filter: '.jenis-header, .subjenis-header', // Skip header rows
        draggable: '.sortable-row',
        onEnd: function(evt) {
            updateRowNumbers();
            $('#saveOrderBtn').show();
        }
    });

    // Update row numbers after drag & drop
    function updateRowNumbers() {
        var order = 1;
        var orderData = [];
        var currentJenis = '';
        
        $('.sortable-row').each(function() {
            var jenis = $(this).data('jenis');
            
            // Reset nomor jika jenis berbeda
            if (jenis !== currentJenis) {
                order = 1;
                currentJenis = jenis;
            }
            
            // Update nomor urut di kolom No
            $(this).find('.order-number').text(order);
            
            // Simpan data untuk database
            orderData.push({
                id: $(this).data('id'),
                order: order
            });
            
            order++;
        });
        
        // Simpan orderData untuk form submit
        $('#saveOrderBtn').data('order', orderData);
    }

    // Save order button
    $('#saveOrderBtn').click(function() {
        var orderData = $(this).data('order');
        
        if (orderData && orderData.length > 0) {
            $('#orderData').val(JSON.stringify(orderData));
            if (confirm('Simpan urutan template ke database?')) {
                $('#saveOrderForm').submit();
            }
        }
    });

    // Handle Edit Button Click
    $(document).on('click', '.btn-edit-template', function() {
        var id = $(this).data('id');
        var jenis = $(this).data('jenis');
        var subjenis = $(this).data('subjenis');
        var parameter = $(this).data('parameter');
        var nilai = $(this).data('nilai');
        var satuan = $(this).data('satuan');
        
        $('#edit_id').val(id);
        $('#edit_jenis_pemeriksaan').val(jenis);
        $('#edit_sub_jenis').val(subjenis || '');
        $('#edit_parameter').val(parameter);
        $('#edit_nilai_rujukan').val(nilai);
        $('#edit_satuan').val(satuan);
        
        $('#editModal').modal('show');
    });

    // Handle Delete Button Click
    $(document).on('click', '.btn-delete-template', function() {
        var id = $(this).data('id');
        var parameter = $(this).data('parameter');
        
        $('#delete_id').val(id);
        $('#delete_template_name').text(parameter);
        $('#deleteModal').modal('show');
    });

    // Reset form ketika modal ditutup
    $('#editModal').on('hidden.bs.modal', function () {
        $('#editForm')[0].reset();
    });
});
</script>

<style>
.modal-lg {
    max-width: 800px;
}

.modal-md {
    max-width: 500px;
}

.table-primary {
    background-color: #4e73df !important;
}

.table-info {
    background-color: #36b9cc !important;
}

.table-primary, .table-info {
    color: white;
}

.drag-handle:hover {
    cursor: move;
}

.sortable-row {
    transition: background-color 0.2s;
}

.sortable-row.sortable-ghost {
    background-color: #f8f9fa;
}

.sortable-row.sortable-chosen {
    background-color: #e3f2fd;
}

#saveOrderBtn {
    animation: pulse 2s infinite;
}

@keyframes pulse {
    0% { transform: scale(1); }
    50% { transform: scale(1.05); }
    100% { transform: scale(1); }
}
</style>
</body>
</html>
<?php
$koneksi->close();
?>
