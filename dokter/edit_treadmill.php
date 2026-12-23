<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'dokter') {
    header("Location: ../login.php");
    exit;
}

include '../conf/koneksi.php';

if (isset($_GET['id'])) {
    $id = $_GET['id'];
    
    // Get treadmill record
    $query = "SELECT t.*, p.nm_pasien 
              FROM treadmill t 
              JOIN pasien p ON t.no_rkm_medis = p.no_rkm_medis 
              WHERE t.id = ?";
    $stmt = $koneksi->prepare($query);
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    
    if ($row) {
        // Check if ST Changes requires description
        $showStChangesDesc = ($row['st_changes'] === 'depression' || $row['st_changes'] === 'elevation');
        
        echo '
        <input type="hidden" name="edit_id" value="' . $row['id'] . '">
        
        <div class="form-row">
            <div class="col-md-6 mb-3">
                <label class="required-field">No. Rekam Medis</label>
                <input type="text" class="form-control" name="no_rkm_medis" value="' . htmlspecialchars($row['no_rkm_medis']) . '" readonly>
            </div>
            <div class="col-md-6 mb-3">
                <label class="required-field">Nama Pasien</label>
                <input type="text" class="form-control" value="' . htmlspecialchars($row['nm_pasien']) . '" readonly>
            </div>
        </div>

        <div class="form-group">
            <label class="required-field">Tanggal Pemeriksaan</label>
            <input type="date" name="tanggal_periksa" class="form-control" value="' . htmlspecialchars($row['tanggal_periksa']) . '" required>
        </div>

        <div class="row">
            <div class="col-md-4">
                <div class="form-group">
                    <label class="required-field">Total Duration (MM:SS)</label>
                    <input type="text" name="total_duration" class="form-control" placeholder="e.g. 6:38" value="' . htmlspecialchars($row['total_duration']) . '" required>
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-group">
                    <label class="required-field">METS</label>
                    <input type="number" step="0.01" name="mets" class="form-control" min="0" value="' . htmlspecialchars($row['mets']) . '" required>
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-group">
                    <label class="required-field">HR Peak (bpm)</label>
                    <input type="number" name="hr_peak" class="form-control" min="0" max="300" value="' . htmlspecialchars($row['hr_peak']) . '" required>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-md-6">
                <div class="form-group">
                    <label class="required-field">Reference ECG</label>
                    <input type="text" name="reference_ecg" class="form-control" value="' . htmlspecialchars($row['reference_ecg']) . '" required>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-group">
                    <label class="required-field">Fitness Classification</label>
                    <input type="text" name="fitness_classification" class="form-control" value="' . htmlspecialchars($row['fitness_classification']) . '" required>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-md-6">
                <div class="form-group">
                    <label class="required-field">Functional Capacity</label>
                    <input type="text" name="functional_capacity" class="form-control" value="' . htmlspecialchars($row['functional_capacity']) . '" required>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-group">
                    <label class="required-field">HR Response to Exercise</label>
                    <input type="text" name="hr_response" class="form-control" value="' . htmlspecialchars($row['hr_response']) . '" required>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-md-6">
                <div class="form-group">
                    <label class="required-field">BP Response to Exercise</label>
                    <input type="text" name="bp_response" class="form-control" value="' . htmlspecialchars($row['bp_response']) . '" required>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-group">
                    <label class="required-field">HR Recovery Response</label>
                    <input type="text" name="hr_recovery" class="form-control" value="' . htmlspecialchars($row['hr_recovery']) . '" required>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-md-4">
                <div class="form-group">
                    <label class="required-field">Chest Pain</label>
                    <select name="chest_pain" class="form-control" required>';
        
        $chest_pain_options = [
            'none' => 'None',
            'non-anginal' => 'Non-anginal',
            'typical angina' => 'Typical angina',
            'atypical angina' => 'Atypical angina'
        ];
        
        foreach ($chest_pain_options as $value => $label) {
            $selected = ($row['chest_pain'] == $value) ? 'selected' : '';
            echo '<option value="' . $value . '" ' . $selected . '>' . $label . '</option>';
        }
        
        echo '</select>
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-group">
                    <label class="required-field">Arrhythmia</label>
                    <select name="arrhythmia" class="form-control" required>';
        
        $arrhythmia_options = [
            'none' => 'None',
            'PVC' => 'PVC',
            'PAC' => 'PAC',
            'AF' => 'Atrial Fibrillation',
            'other' => 'Other'
        ];
        
        foreach ($arrhythmia_options as $value => $label) {
            $selected = ($row['arrhythmia'] == $value) ? 'selected' : '';
            echo '<option value="' . $value . '" ' . $selected . '>' . $label . '</option>';
        }
        
        echo '</select>
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-group">
                    <label class="required-field">ST Changes</label>
                    <select name="st_changes" class="form-control st-changes-select" required>';
        
        $st_changes_options = [
            'none' => 'None',
            'depression' => 'ST Depression',
            'elevation' => 'ST Elevation'
        ];
        
        foreach ($st_changes_options as $value => $label) {
            $selected = ($row['st_changes'] == $value) ? 'selected' : '';
            echo '<option value="' . $value . '" ' . $selected . '>' . $label . '</option>';
        }
        
        echo '</select>
                </div>
            </div>
        </div>

        <div class="form-group st-changes-desc" ' . ($showStChangesDesc ? '' : 'style="display:none;"') . '>
            <label class="required-field">Keterangan ST Changes</label>
            <textarea name="st_changes_description" class="form-control" rows="2" ' . ($showStChangesDesc ? 'required' : '') . '>' . htmlspecialchars($row['st_changes_description'] ?? '') . '</textarea>
        </div>

        <div class="form-group">
            <label class="required-field">Overall Impression</label>
            <textarea name="impression" class="form-control" rows="3" required>' . htmlspecialchars($row['impression']) . '</textarea>
        </div>

        <div class="form-group">
            <label class="required-field">Duke Treadmill Score</label>
            <input type="text" name="duke_score" class="form-control" value="' . htmlspecialchars($row['duke_score']) . '" required>
        </div>

        <div class="form-group">
            <label class="required-field">Recommendation</label>
            <textarea name="recommendation" class="form-control" rows="3" required>' . htmlspecialchars($row['recommendation'] ?? '') . '</textarea>
        </div>';
    } else {
        echo '<div class="alert alert-danger">Data tidak ditemukan</div>';
    }
} else {
    echo '<div class="alert alert-danger">ID tidak valid</div>';
}
?>

<script>
 $(document).ready(function() {
    // ST Changes dropdown handler
    $('.st-changes-select').change(function() {
        var stChangesValue = $(this).val();
        if (stChangesValue === 'depression' || stChangesValue === 'elevation') {
            $('.st-changes-desc').show();
            $('textarea[name=st_changes_description]').prop('required', true);
        } else {
            $('.st-changes-desc').hide();
            $('textarea[name=st_changes_description]').prop('required', false);
            $('textarea[name=st_changes_description]').val('');
        }
    });
});
</script>
