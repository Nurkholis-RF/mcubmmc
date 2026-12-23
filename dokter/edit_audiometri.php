<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'dokter') {
    header("Location: ../login.php");
    exit;
}

include '../conf/koneksi.php';

$frekuensi = [250, 500, 1000, 2000, 4000, 6000, 8000];
$frekuensi_bc = [250, 500, 1000, 2000, 4000];

$id = $_GET['id'] ?? 0;
$data = [];

if ($id) {
    try {
        $stmt = $koneksi->prepare("SELECT * FROM audiometri WHERE id = ?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $data = $result->fetch_assoc();
        } else {
            echo '<div class="alert alert-danger">Data tidak ditemukan</div>';
            exit;
        }
    } catch (Exception $e) {
        echo '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
        exit;
    }
} else {
    echo '<div class="alert alert-danger">ID tidak valid</div>';
    exit;
}

// Function to generate audiometry input fields
function generateAudiometryInput($name, $currentValue = '') {
    return '<input type="number" name="'.$name.'" class="form-control audiometry-input" value="'.$currentValue.'" min="-5" max="120" step="5">';
}
?>

<input type="hidden" name="edit_id" value="<?= $id ?>">
<input type="hidden" name="no_rkm_medis" value="<?= htmlspecialchars($data['no_rkm_medis'] ?? '') ?>">

<div class="form-row">
    <div class="col-md-6 mb-3">
        <label>No. Rekam Medis</label>
        <input type="text" class="form-control" value="<?= htmlspecialchars($data['no_rkm_medis'] ?? '') ?>" readonly>
    </div>
    <div class="col-md-6 mb-3">
        <label>Tanggal Pemeriksaan</label>
        <input type="date" name="tanggal_periksa" class="form-control" value="<?= htmlspecialchars($data['tanggal_periksa'] ?? date('Y-m-d')) ?>" required>
    </div>
</div>

<div class="table-responsive mb-4">
    <table class="table table-bordered text-center">
        <thead class="thead-dark">
            <tr>
                <th colspan="<?= count($frekuensi)+1 ?>" class="bg-primary text-white">AIR CONDUCTION (dB HL)</th>
            </tr>
            <tr>
                <th>Frekuensi (Hz)</th>
                <?php foreach ($frekuensi as $hz): ?>
                <th><?= $hz ?></th>
                <?php endforeach; ?>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>Telinga Kanan (O)</td>
                <?php foreach ($frekuensi as $hz): ?>
                <td><?= generateAudiometryInput("kanan_$hz", $data["kanan_$hz"] ?? '') ?></td>
                <?php endforeach; ?>
            </tr>
            <tr>
                <td>Telinga Kiri (X)</td>
                <?php foreach ($frekuensi as $hz): ?>
                <td><?= generateAudiometryInput("kiri_$hz", $data["kiri_$hz"] ?? '') ?></td>
                <?php endforeach; ?>
            </tr>
        </tbody>
    </table>
</div>

<div class="table-responsive mb-4">
    <table class="table table-bordered text-center">
        <thead class="thead-dark">
            <tr>
                <th colspan="<?= count($frekuensi_bc)+1 ?>" class="bg-info text-white">BONE CONDUCTION (dB HL)</th>
            </tr>
            <tr>
                <th>Frekuensi (Hz)</th>
                <?php foreach ($frekuensi_bc as $hz): ?>
                <th><?= $hz ?></th>
                <?php endforeach; ?>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>Telinga Kanan (<)</td>
                <?php foreach ($frekuensi_bc as $hz): ?>
                <td><?= generateAudiometryInput("bc_kanan_$hz", $data["bc_kanan_$hz"] ?? '') ?></td>
                <?php endforeach; ?>
            </tr>
            <tr>
                <td>Telinga Kiri (>)</td>
                <?php foreach ($frekuensi_bc as $hz): ?>
                <td><?= generateAudiometryInput("bc_kiri_$hz", $data["bc_kiri_$hz"] ?? '') ?></td>
                <?php endforeach; ?>
            </tr>
        </tbody>
    </table>
</div>

<div class="form-group">
    <label>Hasil Diagnosa</label>
    <textarea name="hasil_diagnosa" class="form-control" rows="3"><?= htmlspecialchars($data['hasil_diagnosa'] ?? '') ?></textarea>
</div>

<script>
$(document).ready(function() {
    // Validate audiometry inputs
    $('input[type="number"][name^="kanan_"], input[type="number"][name^="kiri_"], input[type="number"][name^="bc_"]').on('change', function() {
        var value = parseInt($(this).val());
        if (isNaN(value)) {
            $(this).val('');
            return;
        }
        
        // Ensure value is between -5 and 120
        if (value < -5) $(this).val(-5);
        if (value > 120) $(this).val(120);
        
        // Round to nearest multiple of 5
        var rounded = Math.round(value / 5) * 5;
        $(this).val(rounded);
    });
});
</script>
