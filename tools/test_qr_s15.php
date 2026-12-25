<?php
require __DIR__ . '/../vendor/autoload.php';

use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use chillerlan\QRCode\Output\QRMarkupSVG;

$options = new QROptions;
$options->outputInterface = QRMarkupSVG::class;
$options->eccLevel = 'L';
$options->outputBase64 = false;

$svg = (new QRCode($options))->render('TEST-QR-SESSIE15');
echo (str_contains($svg, '<svg')) ? "QR-SVG OK\n" : "QR-SVG MISLUKT\n";
