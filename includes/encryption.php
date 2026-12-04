<?php
define('ENC_KEY', getenv('ENC_KEY') ?: 'change-this-32-byte-secret-key!!!!');
function encrypt_file($src, $dest) {
    $data = file_get_contents($src);
    $iv = random_bytes(16);
    $cipher = openssl_encrypt($data, 'AES-256-CBC', ENC_KEY, OPENSSL_RAW_DATA, $iv);
    file_put_contents($dest, $iv . $cipher);
    return true;
}
function decrypt_file($src) {
    $data = file_get_contents($src);
    $iv = substr($data, 0, 16);
    $cipher = substr($data, 16);
    return openssl_decrypt($cipher, 'AES-256-CBC', ENC_KEY, OPENSSL_RAW_DATA, $iv);
}
?>