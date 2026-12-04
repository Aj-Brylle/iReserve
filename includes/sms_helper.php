<?php

function get_env($key, $default = null) {
    $env_path = __DIR__ . '/../.env';
    if (!file_exists($env_path)) {
        return $default;
    }
    
    $lines = file($env_path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos(trim($line), '#') === 0) continue;
        
        $parts = explode('=', $line, 2);
        if (count($parts) === 2) {
            $name = trim($parts[0]);
            $value = trim($parts[1]);
            // Remove optional quotes
            $value = trim($value, '"\'');
            if ($name === $key) {
                return $value;
            }
        }
    }
    return $default;
}

function send_sms($phone, $message) {
    if (empty($phone)) return false;

    // Basic cleaning: remove non-digits
    $digits = preg_replace('/\D/', '', (string)$phone);

    // Normalize Philippine mobile numbers to +639XXXXXXXXX
    if (strpos($digits, '0063') === 0) {
        $digits = substr($digits, 2);
    } elseif (strpos($digits, '0') === 0) {
        $digits = '63' . substr($digits, 1);
    } elseif (strlen($digits) === 10 && strpos($digits, '9') === 0) {
        $digits = '63' . $digits;
    }

    if (strlen($digits) < 10) {
        error_log("SMS Error: Invalid phone number format ($phone).");
        return false;
    }

    $phone = '+' . $digits;

    $api_key = trim((string)get_env('SMS_API_KEY', ''));
    $api_url = trim((string)get_env('SMS_API_URL', 'https://unismsapi.com/api/sms'));

    if ($api_key === '' || $api_url === '') {
        error_log("SMS Error: SMS_API_KEY or SMS_API_URL missing.");
        return false;
    }

    $sender_id = trim((string)get_env('SMS_SENDER_ID', 'Unisoft'));
    if ($sender_id === '') {
        $sender_id = 'Unisoft';
    }

    $payload = json_encode([
        'recipient' => $phone,
        'content' => $message,
        'sender_id' => $sender_id
    ]);

    $ch = curl_init($api_url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'Authorization: Basic ' . base64_encode($api_key . ':')
    ]);

    $response = curl_exec($ch);
    $error = curl_error($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    if ($error) {
        error_log("SMS Send Error (cURL): " . $error);
        return false;
    }
    
    if ($http_code >= 400) {
        error_log("SMS Send Error (HTTP " . $http_code . "): " . $response);
        return false;
    }

    return true;
}
