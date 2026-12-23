<?php
session_start();
include '../conf/koneksi.php';

if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

$title = "Edit Perusahaan";
include 'header.php';

$id = (int) $_GET['id'];
$notif = '';

// Ambil data perusahaan
$result = $koneksi->query("SELECT * FROM perusahaan WHERE id = $id LIMIT 1");
$perusahaan = $result->fetch_assoc();

if (!$perusahaan) {
    echo "<div class='alert alert-danger'>Data tidak ditemukan.</div>";
    include 'footer.php';
    exit;
}

// Update data
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama_perusahaan = $_POST['nama_perusahaan'];
    $alamat = $_POST['alamat'];
    $no_tlp = $_POST['no_tlp'];
    $email = $_POST['email'];

    $stmt = $koneksi->prepare("UPDATE perusahaan SET nama_perusahaan = ?, alamat = ?, no_tlp = ?, email = ? WHERE id = ?");
    $stmt->bind_param("ssssi", $nama_perusahaan, $alamat, $no_tlp, $email, $id);

    if ($stmt->execute()) {
        $notif = "<div class='alert alert-success'>✅ Data berhasil diperbarui.</div>";
    } else {
        $notif = "<div class='alert alert-danger'>❌ Gagal memperbarui data.</div>";
    }

    // Update data object lama
    $perusahaan = [
        'nama_perusahaan' => $nama_perusahaan,
        'alamat' => $alamat,
        'no_tlp' => $no_tlp,
        'email' => $email
    ];
}
?>

<div id="wrapper">
<?php include 'sidebar.php'; ?>
<div id="content-wrapper" class="d-flex flex-column">
<div id="content">
<?php include 'navbar.php'; ?>

<div class="container-fluid">
    <h1 class="h3 mb-4 text-gray-800">Edit Data Perusahaan</h1>

    <?= $notif ?>

    <form method="POST">
        <div class="row">
            <div class="col-md-6">
                <label>Nama Perusahaan</label>
                <input type="text" name="nama_perusahaan" class="form-control" value="<?= htmlspecialchars($perusahaan['nama_perusahaan']) ?>" required>

                <label>Alamat</label>
                <textarea name="alamat" class="form-control" required><?= htmlspecialchars($perusahaan['alamat']) ?></textarea>

                <label>No Telepon</label>
                <input type="text" name="no_tlp" class="form-control" value="<?= htmlspecialchars($perusahaan['no_tlp']) ?>">

                <label>Email</label>
                <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($perusahaan['email']) ?>">

                <button type="submit" class="btn btn-primary mt-4">Simpan Perubahan</button>
                <a href="perusahaan.php" class="btn btn-secondary mt-4">Kembali</a>
            </div>
        </div>
    </form>
</div>
</div>
<?php include 'footer.php'; ?>
</div>
</div>

