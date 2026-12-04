<?php
session_start();
require_once 'config/database.php';
require_once 'includes/csrf.php';
require_once 'includes/audit.php';
csrf_verify();

// If already logged in
if (isset($_SESSION['admin_id']) || isset($_SESSION['staff_id'])) {
    header("Location: admin/dashboard.php");
    exit;
}
if (isset($_SESSION['user_id'])) {
    if ($_SESSION['role'] === 'Admin') {
        header("Location: admin/dashboard.php");
    } else {
        header("Location: resident/dashboard.php");
    }
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    if (empty($identifier) || empty($password)) {
        $error = 'Please enter your Gmail/username and password.';
    } else {
        $authenticated = false;

        // If looks like an email, check admins table first
        if (strpos($identifier, '@') !== false) {
            $email = strtolower($identifier);
            $aStmt = $pdo->prepare('SELECT * FROM admins WHERE LOWER(email) = ?');
            $aStmt->execute([$email]);
            $admin = $aStmt->fetch();
            if ($admin && password_verify($password, $admin['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['admin_id'] = $admin['id'];
                $_SESSION['email'] = $email;
                $_SESSION['role'] = 'Admin';
                audit_log('login_success', 'admin login', $admin['id'], 'Admin');
                header("Location: admin/dashboard.php");
                exit;
            }

            // Check barangay_staff table
            $sStmt = $pdo->prepare('SELECT * FROM barangay_staff WHERE LOWER(email) = ?');
            $sStmt->execute([$email]);
            $staff = $sStmt->fetch();
            if ($staff && password_verify($password, $staff['password_hash'])) {
                if ($staff['status'] !== 'Active') {
                    $error = 'Your staff account is inactive. Please contact the administrator.';
                } else {
                    session_regenerate_id(true);
                    $_SESSION['staff_id'] = $staff['id'];
                    $_SESSION['staff_name'] = $staff['name'];
                    $_SESSION['email'] = $email;
                    $_SESSION['role'] = 'Staff';
                    $_SESSION['permissions'] = [
                        'can_view_equipment_rules' => (bool)$staff['can_view_equipment_rules'],
                        'can_manage_requests' => (bool)$staff['can_manage_requests'],
                        'can_manage_inventory_announcements' => (bool)$staff['can_manage_inventory_announcements'],
                        'can_view_reports_audit' => (bool)$staff['can_view_reports_audit'],
                    ];
                    audit_log('login_success', 'staff login', $staff['id'], 'Staff');
                    header("Location: admin/dashboard.php");
                    exit;
                }
            }
        }

        // Not an admin/staff or auth failed (skip resident fallback if inactive staff error already set)
        if (empty($error)) {
        $user = null;
        // If input looks like an email, try to resolve to a user via residents.email
        if (strpos($identifier, '@') !== false) {
            $email = strtolower($identifier);
            $rStmt = $pdo->prepare('SELECT user_id FROM residents WHERE LOWER(email) = ?');
            $rStmt->execute([$email]);
            $res = $rStmt->fetch();
            if ($res && $res['user_id']) {
                $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
                $stmt->execute([$res['user_id']]);
                $user = $stmt->fetch();
            }
        }

        // Fallback: treat input as username (legacy)
        if (!$user) {
            $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ?');
            $stmt->execute([$identifier]);
            $user = $stmt->fetch();
        }

        if ($user && password_verify($password, $user['password_hash'])) {
            if ($user['status'] === 'Pending') {
                $error = 'Your account is pending admin approval.';
            } elseif ($user['status'] === 'Rejected') {
                $error = 'Your account application was rejected.';
            } else {
                session_regenerate_id(true);
                // Login success for regular user
                $_SESSION['user_id'] = $user['id'];
                // populate email session for app use
                $_SESSION['email'] = $identifier;
                $_SESSION['role'] = $user['role'];

                // if Resident, fetch resident_id and store in session for quick access
                if ($user['role'] === 'Resident') {
                    $rStmt = $pdo->prepare('SELECT id FROM residents WHERE user_id = ?');
                    $rStmt->execute([$user['id']]);
                    $resident = $rStmt->fetch();
                    if ($resident) {
                        $_SESSION['resident_id'] = $resident['id'];
                    }
                    audit_log('login_success', 'resident login', $user['id'], $user['role']);
                    header("Location: resident/dashboard.php");
                } else {
                    header("Location: admin/dashboard.php");
                }
                exit;
            }
        } else {
            $error = 'Invalid credentials. Please try again.';
        }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Log in - iReserve</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    <script src="https://unpkg.com/lucide@latest"></script>
</head>
<body>
    <div class="auth-page-wrap">
        <div class="auth-shell">
            <div class="auth-brand-bar">
                <a href="index.php" class="navbar-brand">
                    <img src="assets/img/MargosLogo.jpg" alt="Barangay Logo">
                    <span>iReserve</span>
                </a>
                <a href="index.php" class="btn btn-secondary">
                    <i data-lucide="arrow-left"></i>
                    <span>Back to home</span>
                </a>
            </div>

            <div class="auth-card">
                <h1 class="page-title">Log in</h1>

                <?php if (isset($_SESSION['success'])): ?>
                    <div class="alert alert-success" style="margin-top:16px;" role="status">
                        <i data-lucide="clock"></i>
                        <div>
                            <strong>Pending verification:</strong>
                            <?php echo htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($error): ?>
                    <?php $isPendingErr = (stripos($error, 'pending') !== false); ?>
                    <div class="<?php echo $isPendingErr ? 'warning-banner' : 'danger-banner'; ?>" style="margin-top:16px;" role="alert">
                        <i data-lucide="<?php echo $isPendingErr ? 'clock' : 'alert-circle'; ?>"></i>
                        <span><?php echo htmlspecialchars($error); ?></span>
                    </div>
                <?php endif; ?>

                <form method="POST" action="login.php" style="margin-top:20px;">
                    <?php echo csrf_field(); ?>

                    <div class="form-group">
                        <label class="form-label" for="loginEmail">Email or username</label>
                        <input type="text" id="loginEmail" name="email" class="form-control" placeholder="juan@gmail.com" required autofocus value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="password">Password</label>
                        <div class="password-field">
                            <input type="password" name="password" id="password" class="form-control" placeholder="Enter your password" required>
                            <button type="button" class="password-toggle-btn" data-toggle-password="password" aria-label="Show password">
                                <i data-lucide="eye"></i>
                            </button>
                        </div>
                        <p class="form-hint">Forgot password? Contact the barangay office for assistance.</p>
                    </div>

                    <button type="submit" class="btn btn-primary btn-lg btn-full">Log in</button>
                </form>

                <div style="border-top:1px solid var(--border);margin-top:20px;padding-top:16px;display:flex;flex-direction:column;gap:10px;text-align:center;">
                    <span style="font-size:13px;color:var(--muted);">New resident?</span>
                    <a href="register.php" class="btn btn-secondary btn-full">Create an account</a>
                </div>
            </div>
        </div>
    </div>

    <script src="assets/js/script.js"></script>
    <script>
        document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const target = document.getElementById(btn.getAttribute('data-toggle-password'));
                if (!target) return;
                const showing = target.type === 'text';
                target.type = showing ? 'password' : 'text';
                btn.setAttribute('aria-label', showing ? 'Show password' : 'Hide password');
                const icon = btn.querySelector('svg, i');
                if (icon) {
                    icon.setAttribute('data-lucide', showing ? 'eye' : 'eye-off');
                    if (typeof lucide !== 'undefined') lucide.createIcons();
                }
            });
        });
    </script>
</body>
</html>
