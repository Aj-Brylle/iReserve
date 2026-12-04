<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function is_super_admin(): bool
{
    return isset($_SESSION['admin_id']) || (isset($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'Admin');
}

function is_staff(): bool
{
    return isset($_SESSION['staff_id']) && ($_SESSION['role'] ?? '') === 'Staff';
}

function sync_staff_session(PDO $pdo): void
{
    static $synced = false;
    if ($synced || !is_staff()) {
        return;
    }
    $synced = true;

    try {
        $stmt = $pdo->prepare("
            SELECT id, name, email, status,
                   can_view_equipment_rules,
                   can_manage_requests,
                   can_manage_inventory_announcements,
                   can_view_reports_audit
            FROM barangay_staff
            WHERE id = ?
        ");
        $stmt->execute([$_SESSION['staff_id']]);
        $staff = $stmt->fetch();

        if (!$staff || $staff['status'] !== 'Active') {
            session_unset();
            session_destroy();
            session_start();
            $_SESSION['error'] = 'Your staff account is inactive or no longer exists.';
            header('Location: ../login.php');
            exit;
        }

        $_SESSION['staff_name'] = $staff['name'];
        $_SESSION['email'] = $staff['email'];
        $_SESSION['permissions'] = [
            'can_view_equipment_rules' => (bool)$staff['can_view_equipment_rules'],
            'can_manage_requests' => (bool)$staff['can_manage_requests'],
            'can_manage_inventory_announcements' => (bool)$staff['can_manage_inventory_announcements'],
            'can_view_reports_audit' => (bool)$staff['can_view_reports_audit'],
        ];
    } catch (Exception $e) {
        // Keep existing session permissions if DB sync fails transiently
    }
}

function has_permission(string $perm): bool
{
    if (is_super_admin()) {
        return true;
    }
    if (is_staff()) {
        return (bool)($_SESSION['permissions'][$perm] ?? false);
    }
    return false;
}

function require_admin_only(): void
{
    if (!is_super_admin()) {
        $_SESSION['error'] = 'Access denied. Administrator only.';
        header('Location: dashboard.php');
        exit;
    }
}

function require_permission(string $perm): void
{
    if (!has_permission($perm)) {
        $_SESSION['error'] = 'Access denied. You do not have permission for that section.';
        header('Location: dashboard.php');
        exit;
    }
}

function require_any_permission(array $perms): void
{
    foreach ($perms as $perm) {
        if (has_permission($perm)) {
            return;
        }
    }
    $_SESSION['error'] = 'Access denied. You do not have permission for that section.';
    header('Location: dashboard.php');
    exit;
}
