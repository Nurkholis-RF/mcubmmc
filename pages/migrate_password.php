<?php
session_start();
require_once '../conf/koneksi.php';

// Hanya admin yang bisa jalankan
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    die('Akses ditolak');
}

echo "<h3>Migrasi Password User Existing</h3>";
echo "<p>Memulai migrasi password untuk user yang sudah ada...</p>";
echo "<hr>";

// Ambil semua user yang password_visible-nya masih NULL
$users = $koneksi->query("SELECT id, username FROM users WHERE password_visible IS NULL");

$counter = 0;

while ($user = $users->fetch_assoc()) {
    // Generate password default (6 karakter pertama dari username + 123)
    $default_password = substr($user['username'], 0, 6) . '123';
    
    // Hash password untuk login
    $password_hash = password_hash($default_password, PASSWORD_DEFAULT);
    
    // Update database - set kedua kolom password
    $stmt = $koneksi->prepare("UPDATE users SET password = ?, password_visible = ? WHERE id = ?");
    $stmt->bind_param("ssi", $password_hash, $default_password, $user['id']);
    
    if ($stmt->execute()) {
        echo "<div style='color: green;'>✓ User <strong>{$user['username']}</strong> - Password di-set ke: <strong>{$default_password}</strong></div>";
        $counter++;
    } else {
        echo "<div style='color: red;'>✗ Gagal update user {$user['username']}</div>";
    }
    
    $stmt->close();
}

echo "<hr>";
echo "<h4>Migrasi selesai! Total {$counter} user telah di-update.</h4>";
echo "<p><a href='user_management.php'>Kembali ke Manajemen User</a></p>";
?>
