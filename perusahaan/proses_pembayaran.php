<?php
// proses_pembayaran.php

// 1. INISIALISASI DAN KEAMANAN
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();

// Validasi session
if (!isset($_SESSION['user'])) {
    header("Location: ../login.php");
    exit;
}

// Validasi role
if ($_SESSION['role'] !== 'perusahaan') {
    header("Location: /unauthorized.php");
    exit;
}

// 2. KONEKSI DATABASE
require_once '../conf/koneksi.php';

// 3. PROSES FORM
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Ambil data dari form
    $tagihan_id = $_POST['tagihan_id'] ?? null;
    $periode_bulan = $_POST['periode_bulan'] ?? null;
    $total = $_POST['total'] ?? null;
    $tanggal_pembayaran = $_POST['tanggal_pembayaran'] ?? null;

    // Validasi dasar
    if (!$tagihan_id || !$tanggal_pembayaran) {
        $_SESSION['error'] = "Data tagihan atau tanggal pembayaran tidak valid.";
        header("Location: keuangan.php");
        exit;
    }

    // 4. PROSES UPLOAD BUKTI PEMBAYARAN
    $bukti_pembayaran_path = null;
    if (isset($_FILES['bukti_pembayaran']) && $_FILES['bukti_pembayaran']['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES['bukti_pembayaran'];
        $fileName = $file['name'];
        $fileTmpName = $file['tmp_name'];
        $fileSize = $file['size'];
        $fileError = $file['error'];
        $fileType = $file['type'];

        // Validasi tipe file
        $allowedTypes = ['image/jpeg', 'image/png', 'application/pdf'];
        if (!in_array($fileType, $allowedTypes)) {
            $_SESSION['error'] = "Tipe file tidak diizinkan. Hanya JPG, PNG, dan PDF.";
            header("Location: keuangan.php");
            exit;
        }

        // Validasi ukuran file (max 2MB)
        if ($fileSize > 2 * 1024 * 1024) {
            $_SESSION['error'] = "Ukuran file terlalu besar. Maksimal 2MB.";
            header("Location: keuangan.php");
            exit;
        }

        // Buat nama file unik untuk menghindari duplikasi
        $fileExt = pathinfo($fileName, PATHINFO_EXTENSION);
        $newFileName = 'bukti_' . $tagihan_id . '_' . time() . '.' . $fileExt;
        
        // Tentukan folder upload
        $uploadDir = '../uploads/bukti_pembayaran/';
        
        // Buat folder jika belum ada
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        // Pindahkan file ke folder upload
        if (move_uploaded_file($fileTmpName, $uploadDir . $newFileName)) {
            $bukti_pembayaran_path = $uploadDir . $newFileName;
        } else {
            $_SESSION['error'] = "Gagal mengupload bukti pembayaran.";
            header("Location: keuangan.php");
            exit;
        }
    } else {
        $_SESSION['error'] = "Harap unggah bukti pembayaran.";
        header("Location: keuangan.php");
        exit;
    }

    // 5. UPDATE DATABASE
    // Mulai transaksi untuk memastikan semua query berhasil
    $koneksi->begin_transaction();

    try {
        // Update status tagihan menjadi 'Lunas'
        $query_update_tagihan = "UPDATE tagihan_perusahaan SET status = 'Lunas' WHERE id = ?";
        $stmt_update = $koneksi->prepare($query_update_tagihan);
        $stmt_update->bind_param("i", $tagihan_id);
        $stmt_update->execute();
        $stmt_update->close();

        // Simpan detail pembayaran ke tabel pembayaran_perusahaan (asumsikan tabel ini ada)
        // Jika tabel ini tidak ada, Anda bisa menambahkannya atau menyimpan path di tabel tagihan
        // Struktur tabel pembayaran_perusahaan: id, tagihan_id, tanggal_pembayaran, bukti_pembayaran, created_at
        $query_simpan_pembayaran = "INSERT INTO pembayaran_perusahaan (tagihan_id, tanggal_pembayaran, bukti_pembayaran, created_at) VALUES (?, ?, ?, NOW())";
        $stmt_pembayaran = $koneksi->prepare($query_simpan_pembayaran);
        $stmt_pembayaran->bind_param("iss", $tagihan_id, $tanggal_pembayaran, $bukti_pembayaran_path);
        $stmt_pembayaran->execute();
        $stmt_pembayaran->close();

        // Jika semua query berhasil, commit transaksi
        $koneksi->commit();

        $_SESSION['success'] = "Pembayaran berhasil dikonfirmasi. Menunggu verifikasi dari admin.";

    } catch (Exception $e) {
        // Jika ada error, rollback transaksi
        $koneksi->rollback();
        // Hapus file yang sudah diupload jika database gagal
        if ($bukti_pembayaran_path && file_exists($bukti_pembayaran_path)) {
            unlink($bukti_pembayaran_path);
        }
        $_SESSION['error'] = "Terjadi kesalahan saat memproses pembayaran. Silakan coba lagi.";
        error_log("Payment processing error: " . $e->getMessage());
    }

    // 6. REDIRECT KEMBALI
    header("Location: keuangan.php");
    exit;

} else {
    // Jika bukan metode POST, redirect ke halaman keuangan
    header("Location: keuangan.php");
    exit;
}
?>
