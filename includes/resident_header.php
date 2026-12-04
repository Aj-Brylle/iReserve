<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$base_url = '/IReserve';
$current_page = basename($_SERVER['PHP_SELF']);

// Read-only account standing lookup for top bar badge
$resident_warnings = 0;
$resident_account_status = 'Approved';
if (isset($pdo) && isset($_SESSION['resident_id'])) {
    try {
        $stStmt = $pdo->prepare("SELECT r.damage_warnings, u.status FROM residents r LEFT JOIN users u ON r.user_id = u.id WHERE r.id = ?");
        $stStmt->execute([$_SESSION['resident_id']]);
        $stRow = $stStmt->fetch();
        if ($stRow) {
            $resident_warnings = (int)($stRow['damage_warnings'] ?? 0);
            $resident_account_status = $stRow['status'] ?? 'Approved';
        }
    } catch (Exception $e) {
        // Ignore if schema column missing
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Resident Portal - iReserve</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    <link rel="stylesheet" href="<?php echo $base_url; ?>/assets/css/style.css?v=<?php echo @filemtime(__DIR__ . '/../assets/css/style.css') ?: time(); ?>">
    <link rel="stylesheet" href="<?php echo $base_url; ?>/assets/css/admin.css?v=<?php echo @filemtime(__DIR__ . '/../assets/css/admin.css') ?: time(); ?>">
</head>
<body class="resident-layout">

<header class="resident-topbar">
    <a href="dashboard.php" class="resident-brand">
        <img src="<?php echo $base_url; ?>/assets/img/MargosLogo.jpg" alt="Barangay Logo">
        <span>iReserve</span>
    </a>

    <nav class="resident-nav" id="residentNav" aria-label="Resident navigation">
        <a href="dashboard.php" class="<?php echo $current_page === 'dashboard.php' ? 'active' : ''; ?>" <?php echo $current_page === 'dashboard.php' ? 'aria-current="page"' : ''; ?>>Dashboard</a>
        <a href="equipment.php" class="<?php echo $current_page === 'equipment.php' ? 'active' : ''; ?>" <?php echo $current_page === 'equipment.php' ? 'aria-current="page"' : ''; ?>>Equipment</a>
        <a href="my_reservations.php" class="<?php echo $current_page === 'my_reservations.php' ? 'active' : ''; ?>" <?php echo $current_page === 'my_reservations.php' ? 'aria-current="page"' : ''; ?>>My Reservations</a>
        <a href="profile.php" class="<?php echo in_array($current_page, ['profile.php', 'profile_edit.php'], true) ? 'active' : ''; ?>" <?php echo in_array($current_page, ['profile.php', 'profile_edit.php'], true) ? 'aria-current="page"' : ''; ?>>Profile</a>
    </nav>

    <div class="resident-topbar-right">
        <?php if ($resident_account_status === 'Blocked' || $resident_warnings >= 2): ?>
            <span class="status-chip status-blocked">Blocked</span>
        <?php elseif ($resident_warnings > 0): ?>
            <span class="status-chip status-pending"><?php echo $resident_warnings; ?> of 2 warnings</span>
        <?php endif; ?>

        <a href="../logout.php" class="btn-icon-only" aria-label="Log out" title="Log out">
            <i data-lucide="log-out"></i>
        </a>

        <button type="button" id="residentMenuToggle" class="btn-icon-only resident-mobile-toggle" aria-label="Toggle navigation menu" aria-expanded="false" aria-controls="residentNav">
            <i data-lucide="menu"></i>
        </button>
    </div>
</header>

<main class="resident-main<?php echo $current_page === 'equipment.php' ? ' has-basket-sheet' : ''; ?>">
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
