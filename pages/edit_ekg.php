<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

include '../conf/koneksi.php';

// Initialize variables
$row = [];
$dokter_list = [];

// Get list of doctors
try {
    $result = $koneksi->query("SELECT nik, nama FROM dokter ORDER BY nama");
    if ($result) {
        while ($dokter = $result->fetch_assoc()) {
            $dokter_list[] = $dokter;
        }
    }
} catch (Exception $e) {
    echo '<div class="alert alert-danger alert-sm py-2">Error fetching doctor data: ' . $e->getMessage() . '</div>';
}

if (isset($_GET['id'])) {
    $id = intval($_GET['id']);
    
    // Get the EKG record with doctor information
    $query = "SELECT e.*, p.nm_pasien, d.nik as dokter_nik, d.nama as dokter_nama
              FROM ekg e 
              JOIN pasien p ON e.no_rkm_medis = p.no_rkm_medis 
              LEFT JOIN dokter d ON e.dokter_pemeriksa = d.nik
              WHERE e.id = ?";
    $stmt = $koneksi->prepare($query);
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    
    if ($row) {
        echo '
        <input type="hidden" name="edit_id" value="' . $row['id'] . '">
        <input type="hidden" name="existing_foto" value="' . htmlspecialchars($row['foto_ekg']) . '">
        
        <div class="form-row">
            <div class="col-md-6 mb-2">
                <label class="small font-weight-bold">No. Rekam Medis</label>
                <input type="text" class="form-control form-control-sm" name="no_rkm_medis" value="' . htmlspecialchars($row['no_rkm_medis']) . '" readonly>
            </div>
            <div class="col-md-6 mb-2">
                <label class="small font-weight-bold">Nama Pasien</label>
                <input type="text" class="form-control form-control-sm" value="' . htmlspecialchars($row['nm_pasien']) . '" readonly>
            </div>
        </div>

        <div class="form-row">
            <div class="col-md-6 mb-2">
                <label class="small font-weight-bold">Tanggal Pemeriksaan</label>
                <input type="date" name="tanggal_periksa" class="form-control form-control-sm" value="' . htmlspecialchars($row['tanggal_periksa']) . '" required>
            </div>
            <div class="col-md-6 mb-2">
                <label class="small font-weight-bold">Dokter Pemeriksa</label>
                <select name="dokter_pemeriksa" class="form-control form-control-sm" required>
                    <option value="">-- Pilih Dokter --</option>';
                    
                    foreach ($dokter_list as $dokter) {
                        $selected = ($row['dokter_nik'] == $dokter['nik']) ? 'selected' : '';
                        echo '<option value="' . htmlspecialchars($dokter['nik']) . '" ' . $selected . '>' 
                             . htmlspecialchars($dokter['nama']) . '</option>';
                    }
                    
        echo '    </select>
            </div>
        </div>

        <div class="row mb-2">
            <div class="col-md-6">
                <div class="form-group">
                    <label class="small font-weight-bold">Heart Rhythm</label>
                    <input type="text" name="heart_rhythm" class="form-control form-control-sm" 
                        value="' . htmlspecialchars($row['heart_rhythm']) . '" 
                        placeholder="Masukkan heart rhythm" required>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-group">
                    <label class="small font-weight-bold">Heart Rate (HR)</label>
                    <div class="input-group input-group-sm">
                        <input type="number" name="hr" class="form-control" 
                            value="' . htmlspecialchars($row['hr']) . '" 
                            placeholder="Masukkan heart rate" required min="0" max="300">
                        <div class="input-group-append">
                            <span class="input-group-text">bpm</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row mb-2">
            <div class="col-md-6">
                <div class="form-group">
                    <label class="small font-weight-bold">P Wave</label>
                    <input type="text" name="p_wave" class="form-control form-control-sm" 
                        value="' . htmlspecialchars($row['p_wave']) . '" 
                        placeholder="Masukkan P wave" required>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-group">
                    <label class="small font-weight-bold">PR Interval</label>
                    <input type="text" name="pr_interval" class="form-control form-control-sm" 
                        value="' . htmlspecialchars($row['pr_interval']) . '" 
                        placeholder="Masukkan PR interval (ms)" required>
                </div>
            </div>
        </div>

        <div class="row mb-2">
            <div class="col-md-6">
                <div class="form-group">
                    <label class="small font-weight-bold">QRS Wave</label>
                    <input type="text" name="qrs_wave" class="form-control form-control-sm" 
                        value="' . htmlspecialchars($row['qrs_wave']) . '" 
                        placeholder="Masukkan QRS wave" required>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-group">
                    <label class="small font-weight-bold">Conclusion</label>
                    <textarea name="conclusion" class="form-control form-control-sm" 
                        placeholder="Masukkan conclusion" rows="2" required>' 
                        . htmlspecialchars($row['conclusion']) . '</textarea>
                </div>
            </div>
        </div>

        <div class="form-group mb-2">
            <label class="small font-weight-bold">Foto Hasil EKG</label>';
            
            if (!empty($row['foto_ekg'])) {
                echo '<div class="mb-2 p-2 border rounded bg-light">
                    <div class="d-flex align-items-center">
                        <img src="../uploads/ekg/' . htmlspecialchars($row['foto_ekg']) . '" height="60" class="mr-2 rounded">
                        <div>
                            <small class="text-muted d-block">' . htmlspecialchars($row['foto_ekg']) . '</small>
                            <div class="mt-1">
                                <button type="button" class="btn btn-sm btn-outline-info btn-view-current" data-image="' . htmlspecialchars($row['foto_ekg']) . '">
                                    <i class="fas fa-expand"></i> Lihat
                                </button>
                                <div class="form-check form-check-inline ml-2">
                                    <input class="form-check-input" type="checkbox" name="hapus_foto" id="hapus_foto" value="1">
                                    <label class="form-check-label text-danger small" for="hapus_foto">
                                        Hapus
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>';
            }
            
            echo '<div class="custom-file custom-file-sm">
                <input type="file" class="custom-file-input" id="edit_foto_ekg" name="foto_ekg" accept="image/*">
                <label class="custom-file-label" for="edit_foto_ekg">Pilih file baru...</label>
            </div>
            <small class="form-text text-muted">Biarkan kosong jika tidak ingin mengubah foto</small>
            
            <!-- Preview Area -->
            <div id="editPreviewArea" class="mt-2 text-center" style="display:none;">
                <img id="edit_preview" class="img-thumbnail" style="max-height: 120px;" src="#" alt="Preview Gambar">
                <div class="mt-1">
                    <button type="button" class="btn btn-sm btn-outline-primary" id="editOpenEditor">
                        <i class="fas fa-edit"></i> Edit Gambar
                    </button>
                </div>
            </div>
            
            <!-- Image Editor Modal -->
            <div class="modal fade" id="editImageEditorModal" tabindex="-1" role="dialog" aria-hidden="true">
                <div class="modal-dialog modal-lg" role="document">
                    <div class="modal-content">
                        <div class="modal-header py-2">
                            <h6 class="modal-title">Edit Gambar EKG</h6>
                            <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>
                        <div class="modal-body">
                            <div class="editor-toolbar text-center mb-2">
                                <button type="button" class="btn btn-sm btn-outline-primary" id="editRotateLeft">
                                    <i class="fas fa-undo"></i> Kiri
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-primary" id="editRotateRight">
                                    <i class="fas fa-redo"></i> Kanan
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-success" id="editCropBtn">
                                    <i class="fas fa-crop"></i> Crop
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-warning" id="editResetBtn">
                                    <i class="fas fa-sync"></i> Reset
                                </button>
                            </div>
                            <div class="canvas-container text-center">
                                <img id="editEditImage" style="max-width: 100%; max-height: 400px;">
                            </div>
                        </div>
                        <div class="modal-footer py-2">
                            <button type="button" class="btn btn-sm btn-secondary" data-dismiss="modal">Batal</button>
                            <button type="button" class="btn btn-sm btn-primary" id="editSaveEdit">
                                <i class="fas fa-check"></i> Simpan
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <input type="hidden" name="processed_image" id="edit_processed_image">

        <style>
        .preview-image {
            max-width: 200px;
            max-height: 200px;
        }
        .image-editor-container {
            border: 1px solid #ddd;
            border-radius: 5px;
            padding: 10px;
            background: #f8f9fa;
        }
        .editor-toolbar .btn {
            margin: 0 2px;
            font-size: 0.8rem;
        }
        .canvas-container {
            max-width: 100%;
            text-align: center;
        }
        .cropper-view-box,
        .cropper-face {
            border-radius: 0;
        }
        .custom-file-sm .custom-file-label::after {
            height: calc(1.8125rem + 2px);
            line-height: 1.5;
        }
        .custom-file-sm .custom-file-label {
            height: calc(1.8125rem + 2px);
            line-height: 1.5;
            font-size: 0.875rem;
        }
        </style>

        <script>
        $(document).ready(function() {
            // Image editor variables for edit form
            let editCropper = null;
            let currentImageSrc = "";

            // Image preview handler for edit form
            $(document).on("change", "#edit_foto_ekg", function() {
                if (this.files && this.files[0]) {
                    var reader = new FileReader();
                    
                    reader.onload = function(e) {
                        currentImageSrc = e.target.result;
                        $("#edit_preview").attr("src", currentImageSrc);
                        $("#editPreviewArea").show();
                        $(".custom-file-label", "#editForm").text($("#edit_foto_ekg")[0].files[0].name);
                    }
                    
                    reader.readAsDataURL(this.files[0]);
                }
            });

            // Open editor modal
            $(document).on("click", "#editOpenEditor", function() {
                if (!currentImageSrc) {
                    alert("Silakan pilih gambar terlebih dahulu");
                    return;
                }
                
                $("#editImageEditorModal").modal("show");
                setTimeout(function() {
                    initEditCropper();
                }, 500);
            });

            // Initialize cropper
            function initEditCropper() {
                // Destroy existing cropper
                if (editCropper) {
                    editCropper.destroy();
                }
                
                // Set image source
                $("#editEditImage").attr("src", currentImageSrc);
                
                // Initialize cropper
                editCropper = new Cropper(document.getElementById("editEditImage"), {
                    aspectRatio: NaN,
                    viewMode: 1,
                    guides: true,
                    background: true,
                    autoCropArea: 0.8,
                    responsive: true,
                    checkCrossOrigin: false,
                    rotatable: true
                });
            }

            // Rotate left for edit form
            $("#editRotateLeft").click(function() {
                if (editCropper) {
                    editCropper.rotate(-90);
                }
            });

            // Rotate right for edit form
            $("#editRotateRight").click(function() {
                if (editCropper) {
                    editCropper.rotate(90);
                }
            });

            // Crop functionality for edit form
            $("#editCropBtn").click(function() {
                if (editCropper) {
                    const croppedCanvas = editCropper.getCroppedCanvas();
                    editCropper.replace(croppedCanvas.toDataURL());
                }
            });

            // Reset image for edit form
            $("#editResetBtn").click(function() {
                if (editCropper) {
                    editCropper.reset();
                }
            });

            // Save edited image for edit form
            $("#editSaveEdit").click(function() {
                if (editCropper) {
                    const croppedCanvas = editCropper.getCroppedCanvas();
                    
                    if (croppedCanvas.width === 0 || croppedCanvas.height === 0) {
                        alert("Gambar tidak valid");
                        return;
                    }
                    
                    const imageData = croppedCanvas.toDataURL("image/png");
                    
                    // Update preview and current image
                    $("#edit_preview").attr("src", imageData);
                    currentImageSrc = imageData;
                    
                    // Set processed image data
                    $("#edit_processed_image").val(imageData);
                    
                    // Close modal
                    $("#editImageEditorModal").modal("hide");
                    
                    // Show success message
                    alert("Gambar berhasil diproses!");
                }
            });

            // View current image
            $(document).on("click", ".btn-view-current", function() {
                var imageName = $(this).data("image");
                $("#modalImage").attr("src", "../uploads/ekg/" + imageName);
                $("#imageModal").modal("show");
            });

            // Custom file input label
            $("#edit_foto_ekg").on("change", function() {
                let fileName = $(this).val().split("\\\\").pop();
                $(this).next(".custom-file-label").addClass("selected").html(fileName);
            });

            // Cleanup when modal closes
            $("#editImageEditorModal").on("hidden.bs.modal", function() {
                if (editCropper) {
                    editCropper.destroy();
                    editCropper = null;
                }
            });

            // Handle hapus foto checkbox
            $("#hapus_foto").on("change", function() {
                if ($(this).is(":checked")) {
                    if (!confirm("Apakah Anda yakin ingin menghapus foto saat ini?")) {
                        $(this).prop("checked", false);
                    }
                }
            });

            // Form validation
            $("input[name=\'hr\']").on("input", function() {
                const value = parseInt($(this).val());
                if (value < 0) {
                    $(this).val(0);
                } else if (value > 300) {
                    $(this).val(300);
                }
            });
        });
        </script>';
    } else {
        echo '<div class="alert alert-danger alert-sm py-2">Data tidak ditemukan</div>';
    }
} else {
    echo '<div class="alert alert-danger alert-sm py-2">ID tidak valid</div>';
}
?>
