<?php
require_once 'config/database.php';
require_once 'includes/auth_admin.php';
require_once 'includes/encryption.php';

$path = $_GET['path'] ?? '';
$normalized = str_replace('\\', '/', $path);
if (strpos($normalized, '..') !== false || strpos($normalized, 'uploads/valid_ids/') !== 0) {
    http_response_code(400);
    exit;
}

$full = __DIR__ . '/' . $normalized;
if (!is_file($full)) {
    http_response_code(404);
    exit;
}

$data = decrypt_file($full);
if ($data === false) {
    http_response_code(500);
    exit;
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->buffer($data) ?: 'image/jpeg';
if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
    $mime = 'image/jpeg';
}

header('Content-Type: ' . $mime);
echo $data;
