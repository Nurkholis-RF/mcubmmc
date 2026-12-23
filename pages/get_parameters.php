<?php
include '../conf/koneksi.php';

$jenis_pemeriksaan = $_GET['jenis_pemeriksaan'] ?? '';
$examination_index = $_GET['examination_index'] ?? 0;

if ($jenis_pemeriksaan) {
    // UPDATE QUERY: ORDER BY display_order untuk mengikuti urutan drag & drop
    $stmt = $koneksi->prepare("SELECT * FROM template_laboratorium WHERE jenis_pemeriksaan = ? ORDER BY display_order, sub_jenis, parameter");
    $stmt->bind_param('s', $jenis_pemeriksaan);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        echo '<div class="card border-0 shadow-sm mb-4">';
        echo '<div class="card-header bg-light py-2">';
        echo '<h6 class="m-0 font-weight-bold text-primary">';
        echo '<i class="fas fa-flask mr-2"></i>Parameter Pemeriksaan: ' . htmlspecialchars($jenis_pemeriksaan);
        echo '</h6>';
        echo '</div>';
        echo '<div class="card-body p-0">';
        
        echo '<div class="select-all-container p-3 border-bottom">';
        echo '<div class="custom-control custom-checkbox">';
        echo '<input type="checkbox" class="custom-control-input select-all-params" id="select-all-'.$examination_index.'">';
        echo '<label class="custom-control-label font-weight-bold" for="select-all-'.$examination_index.'">Pilih Semua Parameter</label>';
        echo '</div>';
        echo '</div>';
        
        // Kelompokkan parameter berdasarkan sub_jenis
        $parameters_by_subjenis = [];
        while ($row = $result->fetch_assoc()) {
            $sub_jenis = $row['sub_jenis'] ?: 'Umum';
            if (!isset($parameters_by_subjenis[$sub_jenis])) {
                $parameters_by_subjenis[$sub_jenis] = [];
            }
            $parameters_by_subjenis[$sub_jenis][] = $row;
        }
        
        echo '<div class="table-responsive">';
        echo '<table class="table table-bordered table-hover mb-0">';
        echo '<thead class="thead-dark">';
        echo '<tr>';
        echo '<th width="5%" class="text-center">Pilih</th>';
        echo '<th width="30%">Pemeriksaan</th>';
        echo '<th width="25%">Hasil</th>';
        echo '<th width="25%">Nilai Rujukan</th>';
        echo '<th width="15%">Satuan</th>';
        echo '</tr>';
        echo '</thead>';
        echo '<tbody>';
        
        $counter = 1; // Untuk nomor urut
        
        foreach ($parameters_by_subjenis as $sub_jenis => $parameters) {
            // Tambahkan baris header untuk sub_jenis jika ada
            if ($sub_jenis !== 'Umum') {
                echo '<tr class="table-info">';
                echo '<td colspan="5" class="font-weight-bold text-center">';
                echo '<i class="fas fa-microscope mr-2"></i>' . htmlspecialchars($sub_jenis);
                echo '</td>';
                echo '</tr>';
            }
            
            // Tampilkan parameter untuk sub_jenis ini
            foreach ($parameters as $row) {
                // Buat ID unik dengan menggabungkan sub_jenis dan parameter
                $unique_key = ($row['sub_jenis'] ? $row['sub_jenis'] . '_' : '') . $row['parameter'];
                $param_id = 'param_' . $examination_index . '_' . md5($unique_key);
                
                echo '<tr class="parameter-row">';
                
                // Checkbox column
                echo '<td class="text-center align-middle">';
                echo '<div class="custom-control custom-checkbox">';
                echo '<input type="checkbox" class="custom-control-input param-checkbox" id="'.$param_id.'" name="hasil['.$examination_index.'][selected_params][]" value="' . htmlspecialchars($unique_key) . '">';
                echo '<label class="custom-control-label" for="'.$param_id.'"></label>';
                echo '</div>';
                echo '</td>';
                
                // Parameter name dengan nomor urut
                echo '<td class="align-middle">';
                echo '<label for="'.$param_id.'" class="mb-0">';
                // Tampilkan nomor urut jika display_order ada
                if (isset($row['display_order']) && $row['display_order'] > 0) {
                    echo '<span class="badge badge-primary mr-2">' . $counter . '</span>';
                }
                echo htmlspecialchars($row['parameter']);
                // Tampilkan sub_jenis dalam kurung jika ada
                if ($row['sub_jenis']) {
                    echo ' <small class="text-muted">(' . htmlspecialchars($row['sub_jenis']) . ')</small>';
                }
                echo '</label>';
                echo '<input type="hidden" name="hasil['.$examination_index.'][' . htmlspecialchars($unique_key) . '][parameter]" value="' . htmlspecialchars($row['parameter']) . '">';
                echo '<input type="hidden" name="hasil['.$examination_index.'][' . htmlspecialchars($unique_key) . '][sub_jenis]" value="' . htmlspecialchars($row['sub_jenis']) . '">';
                // Simpan display_order untuk referensi jika diperlukan
                if (isset($row['display_order'])) {
                    echo '<input type="hidden" name="hasil['.$examination_index.'][' . htmlspecialchars($unique_key) . '][display_order]" value="' . $row['display_order'] . '">';
                }
                echo '</td>';
                
                // Input value
                echo '<td class="align-middle">';
                echo '<input type="text" class="form-control form-control-sm param-value" name="hasil['.$examination_index.'][' . htmlspecialchars($unique_key) . '][nilai]" disabled>';
                echo '</td>';
                
                // Reference value
                echo '<td class="align-middle">';
                echo '<span class="text-muted">' . htmlspecialchars($row['nilai_rujukan']) . '</span>';
                echo '<input type="hidden" name="hasil['.$examination_index.'][' . htmlspecialchars($unique_key) . '][nilai_rujukan]" value="' . htmlspecialchars($row['nilai_rujukan']) . '">';
                echo '</td>';
                
                // Unit
                echo '<td class="align-middle">';
                echo '<span class="text-muted">' . htmlspecialchars($row['satuan']) . '</span>';
                echo '<input type="hidden" name="hasil['.$examination_index.'][' . htmlspecialchars($unique_key) . '][satuan]" value="' . htmlspecialchars($row['satuan']) . '">';
                echo '</td>';
                
                echo '</tr>';
                
                $counter++;
            }
        }
        
        echo '</tbody>';
        echo '</table>';
        echo '</div>';
        echo '</div>';
        echo '</div>';
    } else {
        echo '<div class="alert alert-warning">Tidak ada parameter ditemukan untuk jenis pemeriksaan ini</div>';
    }
} else {
    echo '<div class="alert alert-danger">Jenis pemeriksaan tidak valid</div>';
}
?>
