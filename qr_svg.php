<?php
require_once __DIR__ . '/app/includes/auth.php';
auth_require_login();
require_once __DIR__ . '/vendor/autoload.php';

use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use chillerlan\QRCode\Output\QRMarkupSVG;

$data = $_GET['data'] ?? '';
if ($data === '') { http_response_code(400); exit('geen data'); }

header('Content-Type: image/svg+xml');
$options = new QROptions;
$options->outputInterface = QRMarkupSVG::class;
$options->eccLevel = 'L';
$options->outputBase64 = false;
echo (new QRCode($options))->render($data);