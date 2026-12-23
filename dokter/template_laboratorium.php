<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'dokter') {
    header("Location: ../login.php");
    exit;
}

$username = $_SESSION['user'];
$title = "Template Laboratorium";
$notif = '';

include '../conf/koneksi.php';

// Handle form submission
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (isset($_POST['add_template'])) {
        // Add new template
        $jenis_pemeriksaan = $_POST['jenis_pemeriksaan'] ?? '';
        $sub_jenis = $_POST['sub_jenis'] ?? '';
        $parameter = $_POST['parameter'] ?? '';
        $nilai_rujukan = $_POST['nilai_rujukan'] ?? '';
        $satuan = $_POST['satuan'] ?? '';
        
        try {
            $stmt = $koneksi->prepare("INSERT INTO template_laboratorium 
                (jenis_pemeriksaan, sub_jenis, parameter, nilai_rujukan, satuan) 
                VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param('sssss', $jenis_pemeriksaan, $sub_jenis, $parameter, $nilai_rujukan, $satuan);
            
            if ($stmt->execute()) {
                $notif = '<div class="alert alert-success">Template berhasil ditambahkan</div>';
            } else {
                throw new Exception("Error adding template: " . $stmt->error);
            }
        } catch (Exception $e) {
            $notif = '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
        }
    } elseif (isset($_POST['update_template'])) {
        // Update template
        $id = $_POST['id'] ?? 0;
        $jenis_pemeriksaan = $_POST['jenis_pemeriksaan'] ?? '';
        $sub_jenis = $_POST['sub_jenis'] ?? '';
        $parameter = $_POST['parameter'] ?? '';
        $nilai_rujukan = $_POST['nilai_rujukan'] ?? '';
        $satuan = $_POST['satuan'] ?? '';
        
        try {
            $stmt = $koneksi->prepare("UPDATE template_laboratorium SET 
                jenis_pemeriksaan = ?, sub_jenis = ?, parameter = ?, nilai_rujukan = ?, satuan = ?
                WHERE id = ?");
            $stmt->bind_param('sssssi', $jenis_pemeriksaan, $sub_jenis, $parameter, $nilai_rujukan, $satuan, $id);
            
            if ($stmt->execute()) {
                $notif = '<div class="alert alert-success">Template berhasil diperbarui</div>';
            } else {
                throw new Exception("Error updating template: " . $stmt->error);
            }
        } catch (Exception $e) {
            $notif = '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
        }
    } elseif (isset($_POST['delete_template'])) {
        // Delete template
        $id = $_POST['id'] ?? 0;
        
        try {
            $stmt = $koneksi->prepare("DELETE FROM template_laboratorium WHERE id = ?");
            $stmt->bind_param('i', $id);
            
            if ($stmt->execute()) {
                $notif = '<div class="alert alert-success">Template berhasil dihapus</div>';
            } else {
                throw new Exception("Error deleting template: " . $stmt->error);
            }
        } catch (Exception $e) {
            $notif = '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
        }
    }
}

// Get all templates
$templates = [];
try {
    $result = $koneksi->query("SELECT * FROM template_laboratorium ORDER BY jenis_pemeriksaan, sub_jenis, parameter");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $templates[] = $row;
        }
    } else {
        throw new Exception("Error fetching templates: " . $koneksi->error);
    }
} catch (Exception $e) {
    $notif = '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
}

// Get unique examination types for dropdown
$jenis_pemeriksaan_list = [];
try {
    $result = $koneksi->query("SELECT DISTINCT jenis_pemeriksaan FROM template_laboratorium ORDER BY jenis_pemeriksaan");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $jenis_pemeriksaan_list[] = $row['jenis_pemeriksaan'];
        }
    }
} catch (Exception $e) {
    // Ignore error, we'll just have an empty list
}

// Get unique sub types for dropdown based on jenis pemeriksaan
$sub_jenis_list = [];
try {
    $result = $koneksi->query("SELECT DISTINCT sub_jenis FROM template_laboratorium WHERE sub_jenis IS NOT NULL AND sub_jenis != '' ORDER BY sub_jenis");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $sub_jenis_list[] = $row['sub_jenis'];
        }
    }
} catch (Exception $e) {
    // Ignore error, we'll just have an empty list
}

require_once 'header_dokter.php';
require_once 'sidebar_dokter.php';
require_once 'navbar_dokter.php';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($title) ?></title>
    <link href="../assets/sb-admin-2/vendor/fontawesome-free/css/all.min.css" rel="stylesheet">
    <link href="../assets/sb-admin-2/css/sb-admin-2.min.css" rel="stylesheet">
    <style>
        .table-responsive { overflow-x: auto; }
        .table th {
            background-color: #4e73df;
            color: white;
            text-align: center;
            vertical-align: middle;
        }
        .form-container {
            background-color: white;
            border-radius: 8px;
            padding: 20px;
            box-shadow: 0 0 10px rgba(0,0,0,0.1);
            margin-bottom: 20px;
        }
        .form-header {
            color: #4e73df;
            border-bottom: 2px solid #4e73df;
            padding-bottom: 10px;
            margin-bottom: 20px;
        }
        .group-header {
            background-color: #e3f2fd !important;
            font-weight: bold;
        }
        .btn-action {
            margin: 2px;
        }
        /* Perbaikan untuk navigasi tab */
        .nav-tabs {
            border-bottom: 1px solid #dee2e6;
            display: flex;
            flex-wrap: nowrap;
        }
        .nav-tabs .nav-item {
            margin-bottom: -1px;
        }
        .nav-tabs .nav-link {
            border: 1px solid transparent;
            border-top-left-radius: 0.25rem;
            border-top-right-radius: 0.25rem;
            margin-right: 2px;
        }
        .nav-tabs .nav-link.active {
            color: #495057;
            background-color: #fff;
            border-color: #dee2e6 #dee2e6 #fff;
        }
        /* Template tab di sebelah kanan */
        .template-tab {
            margin-left: auto !important;
        }
    </style>
</head>
<body id="page-top">
    <div id="wrapper">
        <div id="content-wrapper" class="d-flex flex-column">
            <div id="content">
                <div class="container-fluid">
                    <h1 class="h3 mb-4 text-gray-800">Template Laboratorium</h1>
                    <?= $notif ?>

                    <ul class="nav nav-tabs mb-4" id="myTab" role="tablist">
                        <li class="nav-item">
                            <a class="nav-link" id="input-tab" href="laboratorium.php" role="tab">
                                <i class="fas fa-edit mr-1"></i> Form Input
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" id="hasil-tab" href="laboratorium.php#hasil" role="tab">
                                <i class="fas fa-list mr-1"></i> Hasil
                            </a>
                        </li>
                        <li class="nav-item template-tab">
                            <a class="nav-link active" id="template-tab" href="template_laboratorium.php" role="tab">
                                <i class="fas fa-file-alt mr-1"></i> Template Laboratorium
                            </a>
                        </li>
                    </ul>

                    <div class="tab-content" id="myTabContent">
                        <div class="tab-pane fade show active" id="template" role="tabpanel">
                            <div class="card shadow mb-4">
                                <div class="card-header py-3 d-flex justify-content-between align-items-center">
                                    <h6 class="m-0 font-weight-bold text-primary">
                                        <i class="fas fa-file-alt mr-1"></i> Manajemen Template Laboratorium
                                    </h6>
                                </div>
                                <div class="card-body">
                                    <div class="form-container">
                                        <h4 class="form-header">
                                            <i class="fas fa-plus-circle mr-2"></i>Tambah Template Baru
                                        </h4>
                                        <form method="post" class="needs-validation" novalidate>
                                            <div class="form-row">
                                                <div class="col-md-3 mb-3">
                                                    <label for="jenis_pemeriksaan">Jenis Pemeriksaan</label>
                                                    <input type="text" class="form-control" id="jenis_pemeriksaan" 
                                                        name="jenis_pemeriksaan" required list="jenisList">
                                                    <datalist id="jenisList">
                                                        <?php foreach ($jenis_pemeriksaan_list as $jenis): ?>
                                                            <option value="<?= htmlspecialchars($jenis) ?>">
                                                        <?php endforeach; ?>
                                                    </datalist>
                                                    <div class="invalid-feedback">
                                                        Harap isi jenis pemeriksaan
                                                    </div>
                                                </div>
                                                <div class="col-md-2 mb-3">
                                                    <label for="sub_jenis">Sub Jenis</label>
                                                    <input type="text" class="form-control" id="sub_jenis" 
                                                        name="sub_jenis" list="subJenisList">
                                                    <datalist id="subJenisList">
                                                        <?php foreach ($sub_jenis_list as $sub_jenis): ?>
                                                            <option value="<?= htmlspecialchars($sub_jenis) ?>">
                                                        <?php endforeach; ?>
                                                    </datalist>
                                                    <small class="form-text text-muted">Opsional</small>
                                                </div>
                                                <div class="col-md-2 mb-3">
                                                    <label for="parameter">Parameter (Pemeriksaan)</label>
                                                    <input type="text" class="form-control" id="parameter" 
                                                        name="parameter" required>
                                                    <div class="invalid-feedback">
                                                        Harap isi parameter
                                                    </div>
                                                </div>
                                                <div class="col-md-2 mb-3">
                                                    <label for="nilai_rujukan">Nilai Rujukan</label>
                                                    <input type="text" class="form-control" id="nilai_rujukan" 
                                                        name="nilai_rujukan" required>
                                                    <div class="invalid-feedback">
                                                        Harap isi nilai rujukan
                                                    </div>
                                                </div>
                                                <div class="col-md-1 mb-3">
                                                    <label for="satuan">Satuan</label>
                                                    <input type="text" class="form-control" id="satuan" 
                                                        name="satuan" required>
                                                    <div class="invalid-feedback">
                                                        Harap isi satuan
                                                    </div>
                                                </div>
                                                <div class="col-md-2 mb-3 d-flex align-items-end">
                                                    <button type="submit" name="add_template" class="btn btn-primary btn-block">
                                                        <i class="fas fa-plus"></i> Tambah
                                                    </button>
                                                </div>
                                            </div>
                                        </form>
                                    </div>

                                    <div class="table-responsive mt-4">
                                        <table class="table table-bordered table-hover" width="100%" cellspacing="0">
                                            <thead>
                                                <tr>
                                                    <th width="5%">No</th>
                                                    <th width="15%">Jenis Pemeriksaan</th>
                                                    <th width="15%">Sub Jenis</th>
                                                    <th width="20%">Pemeriksaan</th>
                                                    <th width="20%">Nilai Rujukan</th>
                                                    <th width="10%">Satuan</th>
                                                    <th width="15%">Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php 
                                                $current_jenis = '';
                                                $current_sub = '';
                                                $row_number = 0;
                                                foreach ($templates as $template): 
                                                    $row_number++;
                                                    // Tampilkan header grup jika jenis pemeriksaan berubah
                                                    if ($current_jenis != $template['jenis_pemeriksaan']) {
                                                        $current_jenis = $template['jenis_pemeriksaan'];
                                                        $current_sub = ''; // Reset sub jenis ketika jenis berubah
                                                ?>
                                                <tr class="group-header">
                                                    <td colspan="7">
                                                        <strong><?= htmlspecialchars($template['jenis_pemeriksaan']) ?></strong>
                                                    </td>
                                                </tr>
                                                <?php 
                                                    }
                                                    
                                                    // Tampilkan header sub grup jika sub jenis berubah dan tidak kosong
                                                    if (!empty($template['sub_jenis']) && $current_sub != $template['sub_jenis']) {
                                                        $current_sub = $template['sub_jenis'];
                                                ?>
                                                <tr class="group-header" style="background-color: #f1f8ff !important;">
                                                    <td colspan="7">
                                                        &nbsp;&nbsp;&nbsp;&nbsp;<i class="fas fa-caret-right"></i> 
                                                        <strong><?= htmlspecialchars($template['sub_jenis']) ?></strong>
                                                    </td>
                                                </tr>
                                                <?php } ?>
                                                <tr>
                                                    <td class="text-center"><?= $row_number ?></td>
                                                    <td><?= htmlspecialchars($template['jenis_pemeriksaan']) ?></td>
                                                    <td><?= !empty($template['sub_jenis']) ? htmlspecialchars($template['sub_jenis']) : '-' ?></td>
                                                    <td><?= htmlspecialchars($template['parameter']) ?></td>
                                                    <td><?= htmlspecialchars($template['nilai_rujukan']) ?></td>
                                                    <td><?= htmlspecialchars($template['satuan']) ?></td>
                                                    <td class="text-center">
                                                        <button type="button" class="btn btn-sm btn-primary btn-action btn-edit" 
                                                            onclick="openEditModal(
                                                                <?= $template['id'] ?>,
                                                                '<?= addslashes($template['jenis_pemeriksaan']) ?>',
                                                                '<?= addslashes($template['sub_jenis']) ?>',
                                                                '<?= addslashes($template['parameter']) ?>',
                                                                '<?= addslashes($template['nilai_rujukan']) ?>',
                                                                '<?= addslashes($template['satuan']) ?>'
                                                            )">
                                                            <i class="fas fa-edit"></i> Edit
                                                        </button>
                                                        <form method="post" style="display: inline;">
                                                            <input type="hidden" name="id" value="<?= $template['id'] ?>">
                                                            <button type="submit" name="delete_template" class="btn btn-sm btn-danger btn-action" 
                                                                onclick="return confirm('Apakah Anda yakin ingin menghapus template ini?')">
                                                                <i class="fas fa-trash"></i> Hapus
                                                            </button>
                                                        </form>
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
            </div>
            <?php include 'footer.php'; ?>
        </div>
    </div>

    <!-- Edit Modal -->
    <div class="modal fade" id="editModal" tabindex="-1" role="dialog" aria-labelledby="editModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="editModalLabel">Edit Template Laboratorium</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <form method="post" id="editForm">
                    <div class="modal-body">
                        <input type="hidden" name="id" id="edit_id">
                        <div class="form-row">
                            <div class="col-md-6 mb-3">
                                <label for="edit_jenis_pemeriksaan">Jenis Pemeriksaan</label>
                                <input type="text" class="form-control" id="edit_jenis_pemeriksaan" 
                                    name="jenis_pemeriksaan" required list="jenisListEdit">
                                <datalist id="jenisListEdit">
                                    <?php foreach ($jenis_pemeriksaan_list as $jenis): ?>
                                        <option value="<?= htmlspecialchars($jenis) ?>">
                                    <?php endforeach; ?>
                                </datalist>
                                <div class="invalid-feedback">
                                    Harap isi jenis pemeriksaan
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="edit_sub_jenis">Sub Jenis</label>
                                <input type="text" class="form-control" id="edit_sub_jenis" 
                                    name="sub_jenis" list="subJenisListEdit">
                                <datalist id="subJenisListEdit">
                                    <?php foreach ($sub_jenis_list as $sub_jenis): ?>
                                        <option value="<?= htmlspecialchars($sub_jenis) ?>">
                                    <?php endforeach; ?>
                                </datalist>
                                <small class="form-text text-muted">Opsional</small>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="col-md-6 mb-3">
                                <label for="edit_parameter">Parameter (Pemeriksaan)</label>
                                <input type="text" class="form-control" id="edit_parameter" 
                                    name="parameter" required>
                                <div class="invalid-feedback">
                                    Harap isi parameter
                                </div>
                            </div>
                            <div class="col-md-3 mb-3">
                                <label for="edit_nilai_rujukan">Nilai Rujukan</label>
                                <input type="text" class="form-control" id="edit_nilai_rujukan" 
                                    name="nilai_rujukan" required>
                                <div class="invalid-feedback">
                                    Harap isi nilai rujukan
                                </div>
                            </div>
                            <div class="col-md-3 mb-3">
                                <label for="edit_satuan">Satuan</label>
                                <input type="text" class="form-control" id="edit_satuan" 
                                    name="satuan" required>
                                <div class="invalid-feedback">
                                    Harap isi satuan
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">
                            <i class="fas fa-times"></i> Batal
                        </button>
                        <button type="submit" name="update_template" class="btn btn-primary">
                            <i class="fas fa-save"></i> Simpan Perubahan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="../assets/sb-admin-2/vendor/jquery/jquery.min.js"></script>
    <script src="../assets/sb-admin-2/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/sb-admin-2/js/sb-admin-2.min.js"></script>
    <script>
    // Function untuk membuka modal edit
    function openEditModal(id, jenis, subjenis, parameter, nilai, satuan) {
        console.log('Opening edit modal for ID:', id);
        
        // Isi form dengan data
        document.getElementById('edit_id').value = id;
        document.getElementById('edit_jenis_pemeriksaan').value = jenis;
        document.getElementById('edit_sub_jenis').value = subjenis;
        document.getElementById('edit_parameter').value = parameter;
        document.getElementById('edit_nilai_rujukan').value = nilai;
        document.getElementById('edit_satuan').value = satuan;
        
        // Tampilkan modal
        $('#editModal').modal('show');
    }

    // Form validation untuk modal
    document.getElementById('editForm').addEventListener('submit', function(event) {
        var form = this;
        if (form.checkValidity() === false) {
            event.preventDefault();
            event.stopPropagation();
        }
        form.classList.add('was-validated');
    });

    // Form validation untuk form utama
    (function() {
        'use strict';
        window.addEventListener('load', function() {
            var forms = document.getElementsByClassName('needs-validation');
            var validation = Array.prototype.filter.call(forms, function(form) {
                form.addEventListener('submit', function(event) {
                    if (form.checkValidity() === false) {
                        event.preventDefault();
                        event.stopPropagation();
                    }
                    form.classList.add('was-validated');
                }, false);
            });
        }, false);
    })();

    // Reset form ketika modal ditutup
    $('#editModal').on('hidden.bs.modal', function () {
        document.getElementById('editForm').reset();
        document.getElementById('editForm').classList.remove('was-validated');
    });
    </script>
</body>
</html>
