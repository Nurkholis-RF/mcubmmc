<?php

require __DIR__ . '/vendor/autoload.php';

use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

$options = new QROptions([
    'outputType' => QRCode::OUTPUT_IMAGE_PNG,
    'eccLevel'   => QRCode::ECC_L,
    'scale'      => 5,
]);

$data = 'https://example.com'; // Data yang ingin diencode

// Simpan sebagai file PNG
$qr = new QRCode($options);
$qr->render($data, 'qrcode.png');

echo "✅ QR code berhasil dibuat: qrcode.png\n";

