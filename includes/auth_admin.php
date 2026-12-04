<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/permissions.php';

if (!(is_super_admin() || is_staff())) {
    header("Location: ../login.php");
    exit;
}

if (is_staff()) {
    sync_staff_session($pdo);
}
