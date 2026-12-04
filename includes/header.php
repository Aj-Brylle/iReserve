<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$base_url = '/IReserve';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>iReserve - Barangay Equipment Reservations</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo $base_url; ?>/assets/css/style.css?v=<?php echo @filemtime(__DIR__ . '/../assets/css/style.css') ?: time(); ?>">
    <script src="https://unpkg.com/lucide@latest"></script>
</head>
<body>
    <nav class="navbar">
        <div class="container">
            <a href="<?php echo $base_url; ?>/index.php" class="navbar-brand">
                <img src="<?php echo $base_url; ?>/assets/img/MargosLogo.jpg" alt="Barangay Logo">
                <span>iReserve</span>
            </a>

            <div class="nav-links" id="navLinks">
                <?php if (isset($_SESSION['admin_id']) || isset($_SESSION['user_id'])): ?>
                    <?php if (isset($_SESSION['admin_id']) || ($_SESSION['role'] ?? '') === 'Admin'): ?>
                        <a href="<?php echo $base_url; ?>/admin/dashboard.php">Dashboard</a>
                        <a href="<?php echo $base_url; ?>/admin/residents.php">Residents</a>
                        <a href="<?php echo $base_url; ?>/admin/equipment.php">Equipment</a>
                        <a href="<?php echo $base_url; ?>/admin/equipment_requests.php">Requests</a>
                        <a href="<?php echo $base_url; ?>/admin/equipment_returned.php">Returned</a>
                        <a href="<?php echo $base_url; ?>/admin/announcements.php">Announcements</a>
                    <?php else: ?>
                        <a href="<?php echo $base_url; ?>/resident/dashboard.php">Dashboard</a>
                        <a href="<?php echo $base_url; ?>/resident/equipment.php">Equipment</a>
                        <a href="<?php echo $base_url; ?>/resident/profile.php">Profile</a>
                    <?php endif; ?>
                    <a href="<?php echo $base_url; ?>/logout.php" class="btn btn-secondary">Log out</a>
                <?php else: ?>
                    <a href="<?php echo $base_url; ?>/login.php" class="btn btn-primary">Sign in</a>
                <?php endif; ?>
            </div>

            <button type="button" id="menuToggle" class="btn-icon-only resident-mobile-toggle" aria-label="Toggle navigation menu" aria-expanded="false" aria-controls="navLinks">
                <i data-lucide="menu"></i>
            </button>
        </div>
    </nav>

    <main class="container">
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
