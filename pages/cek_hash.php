<?php
$input_password = "230131";
$hash = '$2y$10$vwH/EU8aDhLaKhV8vC8NAu38j/CN8MRUzJMYCgWIQ.E...'; // GANTI dengan hash lengkap dari database

if (password_verify($input_password, $hash)) {
    echo "✔ Password valid!";
} else {
    echo "❌ Password TIDAK cocok!";
}
?>

