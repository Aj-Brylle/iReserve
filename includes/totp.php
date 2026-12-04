<?php
// Simple TOTP (RFC 6238) helper
function totp_verify($secret, $code, $window = 1) {
    $secret = base32_decode($secret);
    $time = floor(time() / 30);
    for ($i = -$window; $i <= $window; $i++) {
        $t = pack('N*', 0) . pack('N*', $time + $i);
        $hmac = hash_hmac('sha1', $t, $secret, true);
        $offset = ord(substr($hmac, -1)) & 0x0F;
        $otp = (
            ((ord($hmac[$offset]) & 0x7F) << 24) |
            ((ord($hmac[$offset+1]) & 0xFF) << 16) |
            ((ord($hmac[$offset+2]) & 0xFF) << 8) |
            (ord($hmac[$offset+3]) & 0xFF)
        ) % 1000000;
        if (str_pad($otp, 6, '0', STR_PAD_LEFT) === $code) return true;
    }
    return false;
}
function base32_decode($b32) {
    $b32 = strtoupper($b32);
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    for ($i = 0; $i < strlen($b32); $i++) {
        $val = strpos($alphabet, $b32[$i]);
        if ($val === false) continue;
        $bits .= str_pad(decbin($val), 5, '0', STR_PAD_LEFT);
    }
    $bytes = '';
    for ($i = 0; $i + 8 <= strlen($bits); $i += 8) {
        $bytes .= chr(bindec(substr($bits, $i, 8)));
    }
    return $bytes;
}
?>