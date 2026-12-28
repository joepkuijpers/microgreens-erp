<?php
require __DIR__ . '/../vendor/autoload.php';
$qr_content = "LABEL:DEMO-PKG-1\nPRODUCT:DEMO Radicchio\nWEIGHT:12g\nTHT:-\nORGANIC:CONVENTIONAL";
$qrOptions = new chillerlan\QRCode\QROptions;
$qrOptions->outputInterface = chillerlan\QRCode\Output\QRMarkupSVG::class;
$qrOptions->eccLevel = 'L';
$qrOptions->outputBase64 = false;
$out = (new chillerlan\QRCode\QRCode($qrOptions))->render($qr_content);
echo "lengte: " . strlen($out) . "\n";
echo substr($out, 0, 120) . "\n";