<?php
session_start();
require_once 'config/database.php';
require_once 'includes/password_policy.php';
require_once 'includes/csrf.php';
csrf_verify();

if (isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    // we'll store the email as the account identifier in users.username
    $username = $email;
    $password = $_POST['password'];
    $confirm  = $_POST['confirm_password'];

    // Additional Resident fields
    $first_name = trim($_POST['first_name']);
    $last_name  = trim($_POST['last_name']);
    $dob        = $_POST['dob'];
    $gender     = $_POST['gender'];
    $contact    = trim($_POST['contact']);
    $address    = trim($_POST['address']);

    if ($password !== $confirm) {
        $error = 'Passwords do not match.';
    } elseif (!password_strong_enough($password)) {
        $error = 'Password must be at least 8 chars with upper, lower, and number.';
    } elseif (strlen($contact) !== 11 || !is_numeric($contact)) {
        $error = 'Contact number must be exactly 11 digits.';
    } elseif (empty($email)) {
        $error = 'Please enter your Gmail address.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strtolower(substr($email, -10)) !== '@gmail.com') {
        $error = 'Please enter a valid Gmail address (example@gmail.com).';
    } else {
        // Check uniqueness: ensure the email isn't already used as an account
        $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ?');
        $stmt->execute([$username]);
        if ($stmt->fetch()) {
            $error = 'This Gmail address is already registered.';
        } else {
            // Check if email already used
            $eStmt = $pdo->prepare('SELECT id FROM residents WHERE email = ?');
            $eStmt->execute([$email]);
            if ($eStmt->fetch()) {
                $error = 'This Gmail address is already registered.';
            } else {
                // Transaction
                try {
                    // Determine file upload validity
                    $uploadDir = 'uploads/valid_ids/';
                    if (!file_exists($uploadDir)) {
                        mkdir($uploadDir, 0777, true);
                    }

                    if (!isset($_FILES['valid_id']) || $_FILES['valid_id']['error'] !== UPLOAD_ERR_OK) {
                        throw new Exception('Please upload a valid ID image.');
                    }

                    $file = $_FILES['valid_id'];

                    // Validate size (5MB max)
                    if ($file['size'] > 5 * 1024 * 1024) {
                        throw new Exception('Image size too large. Maximum 5MB allowed.');
                    }

                    $finfo = finfo_open(FILEINFO_MIME_TYPE);
                    $mime = finfo_file($finfo, $file['tmp_name']);
                    finfo_close($finfo);

                    $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
                    if (!in_array($mime, $allowedMimes)) {
                        throw new Exception('Invalid file type. Only JPG, PNG, and WEBP images are allowed.');
                    }

                    $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
                    $uniqueName = uniqid('id_') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                    $destPath = $uploadDir . $uniqueName;

                    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
                        throw new Exception('Failed to save the uploaded image to the server.');
                }
                require_once 'includes/encryption.php';
                $encPath = $destPath . '.enc';
                encrypt_file($destPath, $encPath);
                unlink($destPath);
                $destPath = $encPath;

                    $pdo->beginTransaction();

                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $stmtUser = $pdo->prepare("INSERT INTO users (username, password_hash, role) VALUES (?, ?, 'Resident')");
                    $stmtUser->execute([$username, $hash]);
                    $user_id = $pdo->lastInsertId();

                    $stmtRes = $pdo->prepare("INSERT INTO residents (user_id, first_name, last_name, date_of_birth, gender, contact_number, email, address, valid_id_path) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmtRes->execute([$user_id, $first_name, $last_name, $dob, $gender, $contact, $email, $address, $destPath]);

                    $pdo->commit();
                    $_SESSION['success'] = 'Registration successful! Please wait for admin approval before logging in.';
                    header("Location: login.php");
                    exit;
                } catch (Exception $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $error = 'Registration failed: ' . $e->getMessage();
                }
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
    <title>Create Account - iReserve</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    <script src="https://unpkg.com/lucide@latest"></script>
</head>
<body>
    <div class="auth-page-wrap">
        <div class="auth-shell auth-shell-wide">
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
                <h1 class="page-title">Create resident account</h1>
                <p class="page-subtitle">Your registration will be reviewed by the Barangay Office before you can sign in.</p>

                <?php if ($error): ?>
                    <div class="danger-banner" style="margin-top:16px;" role="alert">
                        <i data-lucide="alert-circle"></i>
                        <span><?php echo htmlspecialchars($error); ?></span>
                    </div>
                <?php endif; ?>

                <form method="POST" action="register.php" enctype="multipart/form-data">
                    <?php echo csrf_field(); ?>

                    <h2 class="auth-section-title">1. Account</h2>
                    <div class="form-group">
                        <label class="form-label" for="regEmail">Gmail address</label>
                        <input type="email" id="regEmail" name="email" class="form-control" placeholder="juan@gmail.com" required value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
                        <p class="form-hint">Gmail accounts only (@gmail.com).</p>
                    </div>

                    <div class="grid grid-2">
                        <div class="form-group">
                            <label class="form-label" for="password">Password</label>
                            <div class="password-field">
                                <input type="password" name="password" id="password" class="form-control" placeholder="Create password" required>
                                <button type="button" class="password-toggle-btn" data-toggle-password="password" aria-label="Show password">
                                    <i data-lucide="eye"></i>
                                </button>
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="confirm_password">Confirm password</label>
                            <div class="password-field">
                                <input type="password" name="confirm_password" id="confirm_password" class="form-control" placeholder="Confirm password" required>
                                <button type="button" class="password-toggle-btn" data-toggle-password="confirm_password" aria-label="Show confirm password">
                                    <i data-lucide="eye"></i>
                                </button>
                            </div>
                        </div>
                    </div>

                    <ul class="password-rules" id="passwordRules" aria-live="polite">
                        <li data-rule="length"><i data-lucide="circle" style="width:14px;height:14px;"></i> At least 8 characters</li>
                        <li data-rule="upper"><i data-lucide="circle" style="width:14px;height:14px;"></i> One uppercase letter</li>
                        <li data-rule="lower"><i data-lucide="circle" style="width:14px;height:14px;"></i> One lowercase letter</li>
                        <li data-rule="digit"><i data-lucide="circle" style="width:14px;height:14px;"></i> One number</li>
                    </ul>

                    <h2 class="auth-section-title">2. Personal details</h2>
                    <div class="grid grid-2">
                        <div class="form-group">
                            <label class="form-label" for="firstName">First name</label>
                            <input type="text" id="firstName" name="first_name" class="form-control" required value="<?php echo htmlspecialchars($_POST['first_name'] ?? ''); ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="lastName">Last name</label>
                            <input type="text" id="lastName" name="last_name" class="form-control" required value="<?php echo htmlspecialchars($_POST['last_name'] ?? ''); ?>">
                        </div>
                    </div>

                    <div class="grid grid-3">
                        <div class="form-group">
                            <label class="form-label" for="dob_input">Date of birth</label>
                            <input type="date" name="dob" id="dob_input" class="form-control" required value="<?php echo htmlspecialchars($_POST['dob'] ?? ''); ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="age_display">Age</label>
                            <input type="text" id="age_display" class="form-control" readonly placeholder="Auto-calculated" style="background:var(--bg);">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="genderSelect">Gender</label>
                            <select id="genderSelect" name="gender" class="form-control" required>
                                <option value="">Select...</option>
                                <option value="Male" <?php echo (($_POST['gender'] ?? '') === 'Male') ? 'selected' : ''; ?>>Male</option>
                                <option value="Female" <?php echo (($_POST['gender'] ?? '') === 'Female') ? 'selected' : ''; ?>>Female</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="contactInput">Contact number (11 digits)</label>
                        <input type="text" id="contactInput" name="contact" class="form-control" inputmode="numeric" maxlength="11" minlength="11" placeholder="09171234567" required value="<?php echo htmlspecialchars($_POST['contact'] ?? ''); ?>">
                        <p class="form-hint" id="contactCounter">0 / 11 digits (e.g. 09171234567).</p>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="addressInput">Residential address</label>
                        <textarea id="addressInput" name="address" class="form-control" rows="2" required><?php echo htmlspecialchars($_POST['address'] ?? ''); ?></textarea>
                    </div>

                    <h2 class="auth-section-title">3. Valid ID verification</h2>
                    <div class="form-group">
                        <label class="form-label" for="validIdInput">Valid ID image</label>
                        <input type="file" id="validIdInput" name="valid_id" class="form-control" accept="image/png, image/jpeg, image/webp" required>
                        <p class="form-hint">JPG, PNG, or WEBP, max 5MB.</p>
                        <div class="id-preview-box" id="idPreviewBox">
                            <span class="id-preview-placeholder">
                                <i data-lucide="image" style="width:18px;height:18px;"></i>
                                <span>ID preview will appear here</span>
                            </span>
                            <img id="idPreviewImg" alt="Uploaded valid ID preview">
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary btn-lg btn-full" style="margin-top:8px;">Create account</button>
                </form>

                <div style="text-align:center;margin-top:16px;font-size:14px;color:var(--muted);">
                    Already have an account? <a href="login.php" style="font-weight:700;">Log in</a>
                </div>
            </div>
        </div>
    </div>

    <script src="assets/js/script.js"></script>
    <script>
        (function () {
            // Password show/hide toggles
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

            // Live password checklist
            const pwdInput = document.getElementById('password');
            const rulesList = document.getElementById('passwordRules');
            if (pwdInput && rulesList) {
                pwdInput.addEventListener('input', function () {
                    const val = pwdInput.value;
                    const checks = {
                        length: val.length >= 8,
                        upper: /[A-Z]/.test(val),
                        lower: /[a-z]/.test(val),
                        digit: /[0-9]/.test(val)
                    };
                    Object.keys(checks).forEach(function (key) {
                        const li = rulesList.querySelector('[data-rule="' + key + '"]');
                        if (!li) return;
                        li.classList.toggle('is-valid', checks[key]);
                        const icon = li.querySelector('svg, i');
                        if (icon) {
                            icon.setAttribute('data-lucide', checks[key] ? 'check-circle-2' : 'circle');
                        }
                    });
                    if (typeof lucide !== 'undefined') lucide.createIcons();
                });
            }

            // Age calculator
            const dobInput = document.getElementById('dob_input');
            const ageDisplay = document.getElementById('age_display');
            function calculateAge() {
                if (!dobInput || !ageDisplay || !dobInput.value) return;
                const birthDate = new Date(dobInput.value);
                const today = new Date();
                let age = today.getFullYear() - birthDate.getFullYear();
                const m = today.getFullYear ? (today.getMonth() - birthDate.getMonth()) : 0;
                if (m < 0 || (m === 0 && today.getDate() < birthDate.getDate())) {
                    age--;
                }
                ageDisplay.value = age >= 0 ? (age + ' years old') : '';
            }
            if (dobInput) {
                dobInput.addEventListener('change', calculateAge);
                calculateAge();
            }

            // 11-digit numeric mask
            const contactInput = document.getElementById('contactInput');
            const contactCounter = document.getElementById('contactCounter');
            function syncContactMask() {
                if (!contactInput) return;
                contactInput.value = contactInput.value.replace(/\D/g, '').slice(0, 11);
                if (contactCounter) {
                    contactCounter.textContent = contactInput.value.length + ' / 11 digits (e.g. 09171234567).';
                }
            }
            if (contactInput) {
                contactInput.addEventListener('input', syncContactMask);
                syncContactMask();
            }

            // Valid ID preview
            const fileInput = document.getElementById('validIdInput');
            const previewBox = document.getElementById('idPreviewBox');
            const previewImg = document.getElementById('idPreviewImg');
            if (fileInput && previewBox && previewImg) {
                fileInput.addEventListener('change', function () {
                    const file = fileInput.files && fileInput.files[0];
                    if (!file) {
                        previewBox.classList.remove('has-image');
                        previewImg.removeAttribute('src');
                        return;
                    }
                    const reader = new FileReader();
                    reader.onload = function (ev) {
                        previewImg.src = ev.target.result;
                        previewBox.classList.add('has-image');
                    };
                    reader.readAsDataURL(file);
                });
            }
        })();
    </script>
</body>
</html>
