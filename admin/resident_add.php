<?php
require_once '../includes/auth_admin.php';
require_admin_only();
require_once '../config/database.php';
require_once '../includes/csrf.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $first_name = trim($_POST['first_name']);
    $last_name  = trim($_POST['last_name']);
    $middle     = trim($_POST['middle_name']);
    $dob        = $_POST['dob'];
    $gender     = $_POST['gender'];
    $contact    = trim($_POST['contact']);
    $address    = trim($_POST['address']);
    $household  = trim($_POST['household_info']);

    if (empty($first_name) || empty($last_name) || empty($dob) || empty($gender) || empty($address)) {
        $error = 'Please fill out all required fields marked with *';
    } else {
        try {
            $stmt = $pdo->prepare("INSERT INTO residents (first_name, last_name, middle_name, date_of_birth, gender, contact_number, address, household_info) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$first_name, $last_name, $middle, $dob, $gender, $contact, $address, $household]);
            $_SESSION['success'] = "Resident manually added to records.";
            header("Location: residents.php");
            exit;
        } catch (Exception $e) {
            $error = 'Database Error: ' . $e->getMessage();
        }
    }
}

$header_action_html = '<a href="residents.php" class="btn btn-secondary"><i data-lucide="arrow-left"></i><span>Back to residents</span></a>';
require_once '../includes/admin_header.php';
?>

<div class="admin-card" style="max-width:860px;width:100%;">
    <?php if ($error): ?>
        <div class="danger-banner" style="margin-bottom:16px;" role="alert">
            <i data-lucide="alert-circle"></i>
            <span><?php echo htmlspecialchars($error); ?></span>
        </div>
    <?php endif; ?>

    <form method="POST" action="resident_add.php">
        <?php echo csrf_field(); ?>

        <h2 class="auth-section-title" style="margin-top:0;">1. Personal information</h2>
        <div class="grid grid-3">
            <div class="form-group">
                <label class="form-label" for="addFirst">First name *</label>
                <input type="text" id="addFirst" name="first_name" class="form-control" required placeholder="Juan">
            </div>
            <div class="form-group">
                <label class="form-label" for="addMiddle">Middle name</label>
                <input type="text" id="addMiddle" name="middle_name" class="form-control" placeholder="Santos">
            </div>
            <div class="form-group">
                <label class="form-label" for="addLast">Last name *</label>
                <input type="text" id="addLast" name="last_name" class="form-control" required placeholder="Dela Cruz">
            </div>
        </div>

        <div class="grid grid-3">
            <div class="form-group">
                <label class="form-label" for="addDob">Date of birth *</label>
                <input type="date" id="addDob" name="dob" class="form-control" required>
            </div>
            <div class="form-group">
                <label class="form-label" for="addGender">Gender *</label>
                <select id="addGender" name="gender" class="form-control" required>
                    <option value="">Select...</option>
                    <option value="Male">Male</option>
                    <option value="Female">Female</option>
                    <option value="Other">Other</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="addContact">Contact number</label>
                <input type="text" id="addContact" name="contact" class="form-control" placeholder="09xxxxxxxxx">
            </div>
        </div>

        <h2 class="auth-section-title">2. Barangay details</h2>
        <div class="form-group">
            <label class="form-label" for="addAddress">Full address *</label>
            <textarea id="addAddress" name="address" class="form-control" rows="3" required placeholder="House No., Street, Purok..."></textarea>
        </div>

        <div class="form-group">
            <label class="form-label" for="addHousehold">Household tracking info (optional)</label>
            <input type="text" id="addHousehold" name="household_info" class="form-control" placeholder="e.g. Purok 4, Block 2, Household #12">
        </div>

        <div style="display:flex;justify-content:flex-end;gap:10px;padding-top:14px;border-top:1px solid var(--border);flex-wrap:wrap;">
            <button type="reset" class="btn btn-secondary">Reset form</button>
            <button type="submit" class="btn btn-primary">
                <i data-lucide="user-plus"></i>
                <span>Register resident</span>
            </button>
        </div>
    </form>
</div>

<?php require_once '../includes/admin_footer.php'; ?>
