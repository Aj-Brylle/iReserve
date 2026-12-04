<?php
require_once __DIR__ . '/../config/database.php';
function audit_log($action, $details = '', $user_id = null, $role = null) {
    global $pdo;
    if ($user_id === null) $user_id = $_SESSION['user_id'] ?? $_SESSION['admin_id'] ?? $_SESSION['staff_id'] ?? null;
    if ($role === null) $role = $_SESSION['role'] ?? (isset($_SESSION['admin_id']) ? 'Admin' : (isset($_SESSION['staff_id']) ? 'Staff' : null));
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    try {
        $stmt = $pdo->prepare("INSERT INTO audit_logs (user_id, role, action, details, ip_address, user_agent) VALUES (?,?,?,?,?,?)");
        $stmt->execute([$user_id, $role, $action, $details, $ip, $ua]);
    } catch (Exception $e) { error_log('Audit log failed: ' . $e->getMessage()); }
}
// ensure table exists
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS audit_logs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NULL,
        role VARCHAR(50) NULL,
        action VARCHAR(100) NOT NULL,
        details TEXT NULL,
        ip_address VARCHAR(45) NULL,
        user_agent VARCHAR(255) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
} catch (Exception $e) {}
?>