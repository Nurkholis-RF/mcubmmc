<?php
// FILE: modal_cari.php
// Modal pencarian universal untuk semua tabel referensi

$db_host = 'localhost';
$db_user = 'resepsionis';
$db_pass = 'adminbmmc';
$db_name = 'sik_migas';

$conn = mysqli_connect($db_host, $db_user, $db_pass, $db_name);
if (!$conn) {
    die('<div class="alert alert-danger">Koneksi database gagal</div>');
}
mysqli_set_charset($conn, "utf8");

$type = $_GET['type'] ?? 'propinsi';
$target = $_GET['target'] ?? '';
$kd_induk = isset($_GET['kd_induk']) ? (int)$_GET['kd_induk'] : 0;

// Konfigurasi untuk setiap jenis pencarian
$config = [
    'propinsi' => [
        'title' => 'Cari Propinsi',
        'table' => 'propinsi',
        'field_id' => 'kd_prop',
        'field_name' => 'nm_prop',
        'order' => 'nm_prop',
        'has_parent' => false
    ],
    'kabupaten' => [
        'title' => 'Cari Kabupaten / Kota',
        'table' => 'kabupaten',
        'field_id' => 'kd_kab',
        'field_name' => 'nm_kab',
        'order' => 'nm_kab',
        'has_parent' => true,
        'parent_field' => 'kd_prop'
    ],
    'kecamatan' => [
        'title' => 'Cari Kecamatan',
        'table' => 'kecamatan',
        'field_id' => 'kd_kec',
        'field_name' => 'nm_kec',
        'order' => 'nm_kec',
        'has_parent' => true,
        'parent_field' => 'kd_kab'
    ],
    'kelurahan' => [
        'title' => 'Cari Kelurahan',
        'table' => 'kelurahan',
        'field_id' => 'kd_kel',
        'field_name' => 'nm_kel',
        'order' => 'nm_kel',
        'has_parent' => true,
        'parent_field' => 'kd_kec'
    ],
    'penjab' => [
        'title' => 'Cari Asuransi',
        'table' => 'penjab',
        'field_id' => 'kd_pj',
        'field_name' => 'png_jawab',
        'order' => 'png_jawab',
        'has_parent' => false
    ]
];

$cfg = $config[$type] ?? $config['propinsi'];

// Proses Tambah Data Baru via AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] == 'tambah') {
    $nama_baru = trim(mysqli_real_escape_string($conn, $_POST['nama_baru']));
    
    if (empty($nama_baru)) {
        echo json_encode(['success' => false, 'error' => 'Nama tidak boleh kosong']);
        exit;
    }
    
    // Cek apakah sudah ada
    $cek = mysqli_query($conn, "SELECT {$cfg['field_id']} as id, {$cfg['field_name']} as nama FROM {$cfg['table']} WHERE {$cfg['field_name']} = '$nama_baru'");
    if (mysqli_num_rows($cek) > 0) {
        $row = mysqli_fetch_assoc($cek);
        echo json_encode(['success' => true, 'id' => $row['id'], 'nama' => $nama_baru, 'exists' => true]);
        exit;
    }
    
    // Insert data baru
    $new_id_value = null;
    
    // Untuk kelurahan, gunakan kd_induk yang sudah ada (dari parameter URL)
    if ($type == 'kelurahan') {
        $kd_kec = $kd_induk; // Gunakan kd_induk dari parameter URL
        if ($kd_kec == 0) {
            echo json_encode(['success' => false, 'error' => 'Kecamatan tidak valid']);
            exit;
        }
        $kd_kec_padded = str_pad($kd_kec, 5, '0', STR_PAD_LEFT);
        $max = mysqli_query($conn, "SELECT MAX({$cfg['field_id']}) as max_id FROM {$cfg['table']} WHERE kd_kec = $kd_kec");
        $row = mysqli_fetch_assoc($max);
        if ($row['max_id']) {
            $lastKode = (int)substr($row['max_id'], -4);
            $new_id = $kd_kec_padded . str_pad($lastKode + 1, 4, '0', STR_PAD_LEFT);
        } else {
            $new_id = $kd_kec_padded . '0001';
        }
        $insert = mysqli_query($conn, "INSERT INTO {$cfg['table']} ({$cfg['field_id']}, {$cfg['field_name']}, kd_kec) VALUES ('$new_id', '$nama_baru', $kd_kec)");
        $new_id_value = $new_id;
    }
    elseif ($type == 'kabupaten') {
        $kd_prop = $kd_induk;
        if ($kd_prop == 0) {
            echo json_encode(['success' => false, 'error' => 'Propinsi tidak valid']);
            exit;
        }
        $max = mysqli_query($conn, "SELECT MAX({$cfg['field_id']}) as max_id FROM {$cfg['table']} WHERE kd_prop = $kd_prop");
        $row = mysqli_fetch_assoc($max);
        $new_id = ($row['max_id'] ?? ($kd_prop * 100)) + 1;
        $insert = mysqli_query($conn, "INSERT INTO {$cfg['table']} ({$cfg['field_id']}, {$cfg['field_name']}, kd_prop) VALUES ($new_id, '$nama_baru', $kd_prop)");
        $new_id_value = $new_id;
    }
    elseif ($type == 'kecamatan') {
        $kd_kab = $kd_induk;
        if ($kd_kab == 0) {
            echo json_encode(['success' => false, 'error' => 'Kabupaten tidak valid']);
            exit;
        }
        $max = mysqli_query($conn, "SELECT MAX({$cfg['field_id']}) as max_id FROM {$cfg['table']} WHERE kd_kab = $kd_kab");
        $row = mysqli_fetch_assoc($max);
        $new_id = ($row['max_id'] ?? ($kd_kab * 100)) + 1;
        $insert = mysqli_query($conn, "INSERT INTO {$cfg['table']} ({$cfg['field_id']}, {$cfg['field_name']}, kd_kab) VALUES ($new_id, '$nama_baru', $kd_kab)");
        $new_id_value = $new_id;
    }
    elseif ($type == 'propinsi') {
        $max = mysqli_query($conn, "SELECT MAX({$cfg['field_id']}) as max_id FROM {$cfg['table']}");
        $row = mysqli_fetch_assoc($max);
        $new_id = ($row['max_id'] ?? 0) + 1;
        $insert = mysqli_query($conn, "INSERT INTO {$cfg['table']} ({$cfg['field_id']}, {$cfg['field_name']}) VALUES ($new_id, '$nama_baru')");
        $new_id_value = $new_id;
    }
    else {
        $insert = mysqli_query($conn, "INSERT INTO {$cfg['table']} ({$cfg['field_name']}) VALUES ('$nama_baru')");
        $new_id_value = mysqli_insert_id($conn);
    }
    
    if ($insert) {
        echo json_encode(['success' => true, 'id' => $new_id_value, 'nama' => $nama_baru, 'exists' => false]);
    } else {
        echo json_encode(['success' => false, 'error' => mysqli_error($conn)]);
    }
    exit;
}

// Ambil data untuk ditampilkan
$search = isset($_GET['search']) ? mysqli_real_escape_string($conn, $_GET['search']) : '';

$query = "SELECT {$cfg['field_id']} as id, {$cfg['field_name']} as nama FROM {$cfg['table']}";

if ($cfg['has_parent'] && $kd_induk > 0) {
    $query .= " WHERE {$cfg['parent_field']} = $kd_induk";
} elseif ($search) {
    $query .= " WHERE {$cfg['field_name']} LIKE '%$search%'";
}

$query .= " ORDER BY {$cfg['order']} LIMIT 200";
$result = mysqli_query($conn, $query);

$data = [];
while ($row = mysqli_fetch_assoc($result)) {
    $data[] = $row;
}
?>

<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title><?= htmlspecialchars($cfg['title']) ?></title>
    <link rel="stylesheet" href="https://stackpath.bootstrapcdn.com/bootstrap/4.5.2/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <script src="https://code.jquery.com/jquery-3.5.1.min.js"></script>
    <script src="https://stackpath.bootstrapcdn.com/bootstrap/4.5.2/js/bootstrap.min.js"></script>
    <style>
        .table-hover tbody tr:hover {
            background-color: #e8f4f8;
            cursor: pointer;
        }
        .loading {
            display: none;
            position: fixed;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            z-index: 9999;
        }
    </style>
</head>
<body class="p-3">
    <div class="container-fluid">
        <div class="row mb-3">
            <div class="col-md-7">
                <div class="input-group">
                    <input type="text" id="searchInput" class="form-control" placeholder="Cari <?= htmlspecialchars($cfg['title']) ?>..." autofocus value="<?= htmlspecialchars($search) ?>">
                    <div class="input-group-append">
                        <button class="btn btn-primary" type="button" id="btnCari">
                            <i class="fas fa-search"></i> Cari
                        </button>
                    </div>
                </div>
            </div>
            <div class="col-md-5 text-right">
                <button type="button" class="btn btn-success" id="btnTambah" data-toggle="modal" data-target="#modalTambah">
                    <i class="fas fa-plus"></i> Tambah Baru
                </button>
                <button type="button" class="btn btn-secondary" id="btnTutup">
                    <i class="fas fa-times"></i> Tutup
                </button>
            </div>
        </div>
        
        <div id="dataContainer">
            <table class="table table-bordered table-sm table-hover">
                <thead class="thead-light">
                    <tr>
                        <th width="20%">Kode</th>
                        <th>Nama</th>
                    </tr>
                </thead>
                <tbody id="dataTable">
                    <?php if (empty($data)): ?>
                    <tr>
                        <td colspan="2" class="text-center">
                            Data tidak ditemukan. Klik "Tambah Baru" untuk menambahkan.
                        </td>
                    </tr>
                    <?php else: ?>
                        <?php foreach ($data as $row): ?>
                        <tr onclick="pilih('<?= addslashes($row['id']) ?>', '<?= addslashes($row['nama']) ?>')">
                            <td><?= htmlspecialchars($row['id']) ?></td>
                            <td><?= htmlspecialchars($row['nama']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modal Tambah Data Baru - HANYA input nama, tidak perlu pilih parent -->
    <div class="modal fade" id="modalTambah" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Tambah <?= htmlspecialchars($cfg['title']) ?> Baru</h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div class="modal-body">
                    <div class="form-group">
                        <label class="required">Nama <?= htmlspecialchars($cfg['title']) ?></label>
                        <input type="text" id="nama_baru" class="form-control" placeholder="Masukkan nama..." autocomplete="off">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-primary" id="btnSimpanBaru">
                        <i class="fas fa-save"></i> Simpan
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <div class="loading">
        <div class="spinner-border text-primary" role="status">
            <span class="sr-only">Loading...</span>
        </div>
    </div>

    <script>
        var target = '<?= $target ?>';
        var type = '<?= $type ?>';
        var kd_induk = <?= $kd_induk ?>;
        
        function pilih(id, nama) {
            if (window.parent && window.parent.pilihDataCallback) {
                window.parent.pilihDataCallback(type, id, nama);
            }
        }
        
        function tutupModal() {
            if (window.parent && window.parent.closeModalDialog) {
                window.parent.closeModalDialog();
            }
        }
        
        $('#btnTutup').on('click', function() {
            tutupModal();
        });
        
        $('#btnCari').click(function() {
            var search = $('#searchInput').val();
            var url = window.location.href.split('?')[0];
            var params = '?type=' + type + '&target=' + target;
            if (kd_induk > 0) {
                params += '&kd_induk=' + kd_induk;
            }
            if (search) {
                params += '&search=' + encodeURIComponent(search);
            }
            window.location.href = url + params;
        });
        
        $('#searchInput').keypress(function(e) {
            if (e.which == 13) $('#btnCari').click();
        });
        
        $('#btnSimpanBaru').click(function() {
            var nama_baru = $('#nama_baru').val().trim();
            if (!nama_baru) {
                alert('Nama tidak boleh kosong!');
                $('#nama_baru').focus();
                return;
            }
            
            var data = {
                action: 'tambah',
                nama_baru: nama_baru
            };
            
            $.ajax({
                url: window.location.href.split('?')[0],
                method: 'POST',
                data: data,
                dataType: 'json',
                success: function(res) {
                    if (res.success) {
                        if (res.exists) {
                            alert('Data sudah ada, menggunakan data yang sudah tersedia.');
                        } else {
                            alert('Data berhasil ditambahkan!');
                        }
                        pilih(res.id, res.nama);
                        $('#modalTambah').modal('hide');
                        $('#nama_baru').val('');
                        location.reload();
                    } else {
                        alert('Gagal: ' + res.error);
                    }
                },
                error: function() {
                    alert('Terjadi kesalahan!');
                }
            });
        });
    </script>
</body>
</html>
