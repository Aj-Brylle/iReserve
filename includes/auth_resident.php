<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Resident') {
    $_SESSION['error'] = 'Unauthorized access. Resident only.';
    header("Location: ../login.php");
    exit;
}
?>
