<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/permissions.php';

$base_url = '/IReserve';
$current_page = basename($_SERVER['PHP_SELF']);

$default_titles = [
    'dashboard.php' => ['Dashboard', 'Overview of barangay residents, active equipment requests, and policies.'],
    'residents.php' => ['Residents', 'Review resident accounts, inspect valid IDs, and manage portal access.'],
    'resident_add.php' => ['Add resident', 'Create a walk-in resident record in the barangay directory.'],
    'equipment.php' => ['Equipment inventory', 'Browse barangay equipment, upload photos, and restock available units.'],
    'equipment_requests.php' => ['Equipment requests', 'Active reservations grouped by batch. Approve holds the pick-up and return dates and sends an SMS.'],
    'equipment_damaged.php' => ['Damaged equipment', 'Track damaged assets, resolve cases, and manage resident warnings.'],
    'equipment_returned.php' => ['Returned & archived logs', 'Historical record of returned, disapproved, cancelled, and damaged reservations.'],
    'announcements.php' => ['Announcements', 'Publish notices and policy updates to the resident dashboard.'],
    'rules.php' => ['Rules & policies', 'View and publish standard barangay borrowing rules.'],
    'reports.php' => ['Reports & exports', 'Download CSV exports of resident records and equipment reservations.'],
    'audit_logs.php' => ['Audit logs', 'Review system activity across admin, staff, and resident accounts.'],
    'staff.php' => ['Barangay staff', 'Create barangay staff accounts and assign role-based permissions.']
];

$resolved_title = $page_title ?? ($default_titles[$current_page][0] ?? 'Admin');
$resolved_subtitle = $page_subtitle ?? ($default_titles[$current_page][1] ?? '');
$is_staff_user = is_staff();
$admin_label = $is_staff_user
    ? ($_SESSION['staff_name'] ?? $_SESSION['email'] ?? 'Barangay Staff')
    : ($_SESSION['email'] ?? ($_SESSION['username'] ?? 'Admin User'));
$role_badge = $is_staff_user ? 'Staff' : 'Admin';
$role_subtitle = $is_staff_user ? 'Barangay Staff' : 'Administrator';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($resolved_title); ?> - iReserve <?php echo htmlspecialchars($role_badge); ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    <link rel="stylesheet" href="<?php echo $base_url; ?>/assets/css/style.css?v=<?php echo @filemtime(__DIR__ . '/../assets/css/style.css') ?: time(); ?>">
    <link rel="stylesheet" href="<?php echo $base_url; ?>/assets/css/admin.css?v=<?php echo @filemtime(__DIR__ . '/../assets/css/admin.css') ?: time(); ?>">
</head>
<body class="admin-layout">

<div class="sidebar-overlay" id="sidebarOverlay"></div>

<aside class="admin-sidebar" id="adminSidebar" aria-label="Admin navigation">
    <div class="sidebar-logo">
        <img src="<?php echo $base_url; ?>/assets/img/MargosLogo.jpg" alt="Barangay Logo">
        <span>iReserve</span>
        <span class="admin-badge"><?php echo htmlspecialchars($role_badge); ?></span>
    </div>

    <nav class="sidebar-nav">
        <a href="dashboard.php" class="nav-item <?php echo $current_page === 'dashboard.php' ? 'active' : ''; ?>" <?php echo $current_page === 'dashboard.php' ? 'aria-current="page"' : ''; ?>>
            <i data-lucide="layout-dashboard"></i>
            <span>Dashboard</span>
        </a>

        <?php if (is_super_admin()): ?>
            <a href="residents.php" class="nav-item <?php echo in_array($current_page, ['residents.php', 'resident_add.php'], true) ? 'active' : ''; ?>" <?php echo in_array($current_page, ['residents.php', 'resident_add.php'], true) ? 'aria-current="page"' : ''; ?>>
                <i data-lucide="users"></i>
                <span>Residents</span>
            </a>
        <?php endif; ?>

        <?php if (has_permission('can_view_equipment_rules') || has_permission('can_manage_inventory_announcements')): ?>
            <a href="equipment.php" class="nav-item <?php echo $current_page === 'equipment.php' ? 'active' : ''; ?>" <?php echo $current_page === 'equipment.php' ? 'aria-current="page"' : ''; ?>>
                <i data-lucide="package"></i>
                <span>Equipment</span>
            </a>
        <?php endif; ?>

        <?php if (has_permission('can_manage_requests')): ?>
            <a href="equipment_requests.php" class="nav-item <?php echo $current_page === 'equipment_requests.php' ? 'active' : ''; ?>" <?php echo $current_page === 'equipment_requests.php' ? 'aria-current="page"' : ''; ?>>
                <i data-lucide="clipboard-list"></i>
                <span>Requests</span>
            </a>
            <a href="equipment_damaged.php" class="nav-item <?php echo $current_page === 'equipment_damaged.php' ? 'active' : ''; ?>" <?php echo $current_page === 'equipment_damaged.php' ? 'aria-current="page"' : ''; ?>>
                <i data-lucide="alert-triangle"></i>
                <span>Damaged</span>
            </a>
        <?php endif; ?>

        <?php if (has_permission('can_manage_requests') || has_permission('can_view_reports_audit')): ?>
            <a href="equipment_returned.php" class="nav-item <?php echo $current_page === 'equipment_returned.php' ? 'active' : ''; ?>" <?php echo $current_page === 'equipment_returned.php' ? 'aria-current="page"' : ''; ?>>
                <i data-lucide="history"></i>
                <span>Returned</span>
            </a>
        <?php endif; ?>

        <?php if (has_permission('can_manage_inventory_announcements')): ?>
            <a href="announcements.php" class="nav-item <?php echo $current_page === 'announcements.php' ? 'active' : ''; ?>" <?php echo $current_page === 'announcements.php' ? 'aria-current="page"' : ''; ?>>
                <i data-lucide="megaphone"></i>
                <span>Announcements</span>
            </a>
        <?php endif; ?>

        <?php if (has_permission('can_view_equipment_rules') || has_permission('can_manage_inventory_announcements')): ?>
            <a href="rules.php" class="nav-item <?php echo $current_page === 'rules.php' ? 'active' : ''; ?>" <?php echo $current_page === 'rules.php' ? 'aria-current="page"' : ''; ?>>
                <i data-lucide="shield-check"></i>
                <span>Rules</span>
            </a>
        <?php endif; ?>

        <?php if (has_permission('can_view_reports_audit')): ?>
            <a href="reports.php" class="nav-item <?php echo $current_page === 'reports.php' ? 'active' : ''; ?>" <?php echo $current_page === 'reports.php' ? 'aria-current="page"' : ''; ?>>
                <i data-lucide="bar-chart-3"></i>
                <span>Reports</span>
            </a>
            <a href="audit_logs.php" class="nav-item <?php echo $current_page === 'audit_logs.php' ? 'active' : ''; ?>" <?php echo $current_page === 'audit_logs.php' ? 'aria-current="page"' : ''; ?>>
                <i data-lucide="file-clock"></i>
                <span>Audit Logs</span>
            </a>
        <?php endif; ?>

        <?php if (is_super_admin()): ?>
            <a href="staff.php" class="nav-item <?php echo $current_page === 'staff.php' ? 'active' : ''; ?>" <?php echo $current_page === 'staff.php' ? 'aria-current="page"' : ''; ?>>
                <i data-lucide="user-cog"></i>
                <span>Barangay Staff</span>
            </a>
        <?php endif; ?>
    </nav>

    <div class="sidebar-footer">
        <div class="user-profile">
            <div class="user-avatar" aria-hidden="true">
                <?php echo strtoupper(substr($admin_label, 0, 1)); ?>
            </div>
            <div class="user-info">
                <span class="user-name"><?php echo htmlspecialchars($admin_label); ?></span>
                <span class="user-role"><?php echo htmlspecialchars($role_subtitle); ?></span>
            </div>
        </div>
        <a href="../logout.php" class="nav-item">
            <i data-lucide="log-out"></i>
            <span>Log out</span>
        </a>
    </div>
</aside>

<main class="admin-viewport">
    <header class="admin-header">
        <div class="admin-header-left">
            <button type="button" id="sidebarToggle" class="btn-icon-only admin-sidebar-toggle" aria-label="Open navigation menu" aria-expanded="false" aria-controls="adminSidebar">
                <i data-lucide="menu"></i>
            </button>
            <div>
                <h1 class="page-title"><?php echo htmlspecialchars($resolved_title); ?></h1>
                <?php if ($resolved_subtitle !== ''): ?>
                    <p class="page-subtitle"><?php echo htmlspecialchars($resolved_subtitle); ?></p>
                <?php endif; ?>
            </div>
        </div>
        <?php if (!empty($header_action_html)): ?>
            <div class="header-actions">
                <?php echo $header_action_html; ?>
            </div>
        <?php endif; ?>
    </header>

    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success" role="status">
            <i data-lucide="check-circle"></i>
            <span><?php echo htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?></span>
        </div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error'])): ?>
        <div class="alert alert-error" role="alert">
            <i data-lucide="alert-circle"></i>
            <span><?php echo htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?></span>
        </div>
    <?php endif; ?>
