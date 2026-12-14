<?php
$rii = new RecursiveIteratorIterator(new RecursiveDirectoryIterator('.', FilesystemIterator::SKIP_DOTS));
foreach ($rii as $file) {
    if ($file->getExtension() !== 'php') continue;
    $bytes = file_get_contents($file->getPathname());
    // dubbele UTF8 van emoji begint vaak met C3 B0 C5 B8 (ðŸ) of C3 A2 C2 (â‚...)
    if (strpos($bytes, "\xC3\xB0\xC5\xB8") !== false || strpos($bytes, "\xC3\xA2\xE2\x82\xAC") !== false) {
        echo "MOJIBAKE: " . $file->getPathname() . "\n";
    }
    // waar staat de sidebar-menu-definitie?
    if (strpos($bytes, 'Productie') !== false && strpos($bytes, 'Teelt') !== false) {
        echo "MENU-BRON: " . $file->getPathname() . "\n";
    }
}