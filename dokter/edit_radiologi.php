<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'dokter') {
    header("Location: ../login.php");
    exit;
}

include '../conf/koneksi.php';

// Ubah parameter dari 'id' menjadi 'registrasi_mcu_id'
if (isset($_GET['registrasi_mcu_id'])) {
    $registrasi_mcu_id = $_GET['registrasi_mcu_id'];
    
    // Get all radiologi records for this registration
    $query = "SELECT r.*, p.nm_pasien 
              FROM radiologi r 
              JOIN pasien p ON r.no_rkm_medis = p.no_rkm_medis 
              WHERE r.registrasi_mcu_id = ? 
              ORDER BY r.jenis_pemeriksaan";
    $stmt = $koneksi->prepare($query);
    $stmt->bind_param('i', $registrasi_mcu_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $radiologi_data = [];
    while ($row = $result->fetch_assoc()) {
        $radiologi_data[] = $row;
    }
    
    if (!empty($radiologi_data)) {
        // Get all radiologi examination types
        $jenis_pemeriksaan_list = [];
        $res = $koneksi->query("SELECT id, nama_tindakan FROM tindakan WHERE kategori = 'Radiologi' ORDER BY nama_tindakan");
        if ($res) {
            while ($type = $res->fetch_assoc()) {
                $jenis_pemeriksaan_list[$type['id']] = $type['nama_tindakan'];
            }
        }
        
        echo '<form method="post" action="input_radiologi.php" enctype="multipart/form-data" id="editRadiologiForm">';
        
        foreach ($radiologi_data as $index => $row) {
            $is_usg = stripos($row['jenis_pemeriksaan'], 'usg') !== false;
            $max_files = $is_usg ? 3 : 1;
            
            // Get existing images
            $existing_images = [
                'foto_hasil' => $row['foto_hasil'],
                'foto_hasil_2' => $row['foto_hasil_2'] ?? null,
                'foto_hasil_3' => $row['foto_hasil_3'] ?? null
            ];
            
            echo '
            <div class="form-section mb-4 border rounded p-3">
                <h6 class="text-primary mb-3">
                    <i class="fas fa-x-ray mr-1"></i> 
                    ' . htmlspecialchars($row['jenis_pemeriksaan']) . '
                    <span class="badge badge-info ml-2">' . ($is_usg ? 'Maksimal 3 gambar' : 'Maksimal 1 gambar') . '</span>
                </h6>
                
                <input type="hidden" name="edit_id[]" value="' . $row['id'] . '">
                <input type="hidden" name="no_rkm_medis[]" value="' . htmlspecialchars($row['no_rkm_medis']) . '">
                
                <div class="form-row">
                    <div class="col-md-6 mb-3">
                        <label>Jenis Pemeriksaan</label>
                        <select class="form-control jenis-pemeriksaan-select" name="jenis_pemeriksaan[]" required 
                                data-index="' . $index . '" onchange="updateUploadFields(' . $index . ')">
                            <option value="">-- Pilih Jenis Pemeriksaan --</option>';
                            
                            foreach ($jenis_pemeriksaan_list as $type_id => $type_name) {
                                $selected = ($row['jenis_pemeriksaan'] == $type_name) ? 'selected' : '';
                                echo '<option value="' . htmlspecialchars($type_name) . '" ' . $selected . '>' . htmlspecialchars($type_name) . '</option>';
                            }
                            
            echo '</select>
                    </div>
                    
                    <div class="col-md-6 mb-3">
                        <label>Tanggal Pemeriksaan</label>
                        <input type="date" name="tanggal_periksa[]" class="form-control" 
                               value="' . date('Y-m-d', strtotime($row['tanggal_periksa'])) . '" required>
                    </div>
                </div>

                <!-- Tampilkan gambar yang sudah ada -->
                <div class="form-group">
                    <label>Foto Hasil Radiologi Saat Ini</label>
                    <div class="row" id="current-images-' . $index . '">';
                    
                    $image_count = 0;
                    foreach ($existing_images as $field => $filename) {
                        if (!empty($filename)) {
                            $image_count++;
                            
                            // LOGICA DETEKSI FOLDER YANG DIPERBAIKI
                            $folder = 'radiologi'; // DEFAULT folder
                            
                            // Cek berdasarkan nama file
                            if (strpos($filename, 'usg_') === 0) {
                                $folder = 'usg';
                            } elseif (strpos($filename, 'rad_') === 0) {
                                $folder = 'radiologi'; // File rad_* tetap di folder radiologi
                            }
                            
                            // Atau cek berdasarkan jenis pemeriksaan sebagai fallback
                            $jenis = strtolower($row['jenis_pemeriksaan']);
                            if (strpos($jenis, 'usg') !== false) {
                                $folder = 'usg';
                            }
                            
                            $image_path = "../uploads/$folder/" . $filename;
                            $image_exists = file_exists($image_path);
                            
                            // Jika tidak ditemukan, coba folder lainnya
                            if (!$image_exists) {
                                $folders_to_try = ['radiologi', 'usg', 'thorax'];
                                foreach ($folders_to_try as $try_folder) {
                                    $try_path = "../uploads/$try_folder/" . $filename;
                                    if (file_exists($try_path)) {
                                        $folder = $try_folder;
                                        $image_path = $try_path;
                                        $image_exists = true;
                                        break;
                                    }
                                }
                            }
                            
                            echo '<div class="col-md-4 mb-3">
                                <div class="current-image-container text-center">
                                    <input type="hidden" name="existing_' . $field . '[' . $index . ']" 
                                           value="' . htmlspecialchars($filename) . '" 
                                           id="existing_' . $field . '_' . $index . '">';
                                    
                                    if ($image_exists) {
                                        echo '<img src="' . $image_path . '" 
                                             class="img-thumbnail current-image" 
                                             style="max-width: 100%; max-height: 150px;"
                                             alt="Current Image ' . $image_count . '"
                                             onclick="viewImage(\'' . $image_path . '\')">
                                            <div class="mt-1">
                                                <small class="text-muted d-block">Gambar ' . $image_count . '</small>
                                                <small class="text-success">
                                                    <i class="fas fa-check-circle"></i> Tersedia
                                                </small>
                                                <br>
                                                <small class="text-info">
                                                    <i class="fas fa-folder"></i> ' . $folder . '
                                                </small>
                                                <br>
                                                <button type="button" class="btn btn-sm btn-outline-danger mt-1 btn-remove-existing" 
                                                        data-field="' . $field . '" data-index="' . $index . '">
                                                    <i class="fas fa-trash"></i> Hapus
                                                </button>
                                            </div>';
                                    } else {
                                        echo '<div class="alert alert-warning p-2">
                                            <small>
                                                <i class="fas fa-exclamation-triangle"></i>
                                                File tidak ditemukan di folder: ' . $folder . '
                                            </small>
                                            <br>
                                            <small class="text-muted">File: ' . htmlspecialchars($filename) . '</small>
                                            <br>
                                            <button type="button" class="btn btn-sm btn-outline-danger mt-1 btn-remove-existing" 
                                                    data-field="' . $field . '" data-index="' . $index . '">
                                                <i class="fas fa-trash"></i> Hapus
                                            </button>
                                        </div>';
                                    }
                                    
                            echo '</div>
                            </div>';
                        }
                    }
                    
                    if ($image_count === 0) {
                        echo '<div class="col-12">
                            <div class="alert alert-info p-2">
                                <small><i class="fas fa-info-circle"></i> Tidak ada foto hasil</small>
                            </div>
                        </div>';
                    }
                    
                    echo '</div>
                </div>

                <!-- Form upload gambar baru -->
                <div class="form-group">
                    <label>Ubah/Tambah Foto Hasil Radiologi</label>
                    <div id="upload-fields-' . $index . '">';
                    
                    // Generate upload fields berdasarkan jenis pemeriksaan
                    for ($i = 1; $i <= $max_files; $i++) {
                        $upload_class = $is_usg ? 'usg-upload-area' : '';
                        echo '<div class="file-upload-group ' . $upload_class . ' mb-2">
                            <div class="custom-file">
                                <input type="file" class="custom-file-input foto-upload-edit" 
                                       id="foto_hasil_' . $index . '_' . $i . '" 
                                       name="foto_hasil_' . $i . '[' . $index . ']" 
                                       accept="image/*"
                                       data-preview="preview_' . $index . '_' . $i . '"
                                       data-index="' . $index . '"
                                       data-file-index="' . $i . '"
                                       data-no-rkm-medis="' . htmlspecialchars($row['no_rkm_medis']) . '">
                                <label class="custom-file-label" for="foto_hasil_' . $index . '_' . $i . '">
                                    Pilih gambar ' . $i . '...
                                </label>
                            </div>
                            <img id="preview_' . $index . '_' . $i . '" class="preview-image mt-2" 
                                 src="#" alt="Preview Gambar ' . $i . '" 
                                 style="display: none; max-width: 150px;">
                        </div>';
                    }
                    
                    echo '</div>
                    <small class="form-text text-muted">Format: JPG/PNG, maksimal 2MB per gambar.</small>
                    <div class="file-naming-info mt-1">
                        <small class="text-info">
                            <i class="fas fa-info-circle"></i>
                            <span id="file_naming_info_' . $index . '">';
                            
                            $noRkmMedisPadded = str_pad($row['no_rkm_medis'], 6, '0', STR_PAD_LEFT);
                            if ($is_usg) {
                                echo 'File akan disimpan di: <strong>uploads/usg/</strong><br>Format: <code>usg_' . $noRkmMedisPadded . '_timestamp_X.jpg</code> (X=1,2,3)';
                            } else {
                                echo 'File akan disimpan di: <strong>uploads/radiologi/</strong><br>Format: <code>rad_' . $noRkmMedisPadded . '_timestamp.jpg</code>';
                            }
                            
                    echo '</span>
                        </small>
                    </div>
                </div>

                <div class="form-group">
                    <label>Hasil Pemeriksaan</label>
                    <textarea name="hasil_diagnosa[]" class="form-control" rows="3" required>' . htmlspecialchars($row['hasil_diagnosa']) . '</textarea>
                </div>

                <div class="form-group">
                    <label>Kesan Dokter</label>
                    <textarea name="keterangan[]" class="form-control" rows="3" required>' . htmlspecialchars($row['keterangan']) . '</textarea>
                </div>';
                
                if ($index > 0) {
                    echo '<hr class="my-4">';
                }
                
            echo '</div>';
        }
        
        echo '
            <div class="d-flex justify-content-between mt-4">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">
                    <i class="fas fa-times mr-1"></i> Batal
                </button>
                <button type="submit" name="submit_edit_batch" class="btn btn-primary">
                    <i class="fas fa-save mr-1"></i> Simpan Semua Perubahan
                </button>
            </div>
        </form>';
        
        // Tambahkan JavaScript untuk viewImage function
        echo '
        <script>
        function viewImage(imagePath) {
            $("#modalImageView").attr("src", imagePath);
            $("#imageViewModal").modal("show");
        }
        
        // Image View Modal HTML (jika belum ada)
        if (!$("#imageViewModal").length) {
            $("body").append(`<div class="modal fade" id="imageViewModal" tabindex="-1" role="dialog" aria-hidden="true">
                <div class="modal-dialog modal-lg" role="document">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title">Preview Gambar</h5>
                            <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>
                        <div class="modal-body text-center">
                            <img id="modalImageView" src="" class="img-fluid" alt="Preview Gambar">
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-dismiss="modal">Tutup</button>
                        </div>
                    </div>
                </div>
            </div>`);
        }
        </script>
        ';
        
    } else {
        echo '<div class="alert alert-warning">Tidak ada data radiologi ditemukan untuk registrasi ini</div>';
    }
} else {
    echo '<div class="alert alert-danger">ID registrasi tidak valid</div>';
}
?>
