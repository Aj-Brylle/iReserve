<?php
require_once '../includes/auth_resident.php';
require_once '../config/database.php';
require_once '../includes/csrf.php';

if (!isset($_SESSION['resident_id'])) {
    $_SESSION['error'] = "No associated resident profile found.";
    header("Location: dashboard.php");
    exit;
}

$resident_id = $_SESSION['resident_id'];

// Process updates
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $first = trim($_POST['first_name']);
    $last = trim($_POST['last_name']);
    $mid = trim($_POST['middle_name']);
    $contact = trim($_POST['contact']);
    $address = trim($_POST['address']);
    $house = trim($_POST['household_info']);

    if (empty($first) || empty($last) || empty($address)) {
        $_SESSION['error'] = "First name, last name, and address are required.";
    } else {
        $stmt = $pdo->prepare("UPDATE residents SET first_name=?, last_name=?, middle_name=?, contact_number=?, address=?, household_info=? WHERE id=?");
        $stmt->execute([$first, $last, $mid, $contact, $address, $house, $resident_id]);
        $_SESSION['success'] = "Profile updated successfully.";
        header("Location: profile.php");
        exit;
    }
}

// Fetch current data
$stmt = $pdo->prepare("SELECT r.* FROM residents r WHERE r.id = ?");
$stmt->execute([$resident_id]);
$res = $stmt->fetch();

require_once '../includes/resident_header.php';
?>

<div class="page-header" style="max-width:760px;width:100%;margin:0 auto;">
    <div>
        <h1 class="page-title">Edit profile</h1>
        <p class="page-subtitle">Keep your contact details and residential address up to date.</p>
    </div>
    <a href="profile.php" class="btn btn-secondary">
        <i data-lucide="arrow-left"></i>
        <span>Back to profile</span>
    </a>
</div>

<div class="surface-card" style="max-width:760px;width:100%;margin:0 auto;">
    <form method="POST">
        <?php echo csrf_field(); ?>
        <div class="grid grid-2">
            <div class="form-group">
                <label class="form-label" for="firstName">First name</label>
                <input type="text" id="firstName" name="first_name" class="form-control" required value="<?php echo htmlspecialchars($res['first_name']); ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="lastName">Last name</label>
                <input type="text" id="lastName" name="last_name" class="form-control" required value="<?php echo htmlspecialchars($res['last_name']); ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="middleName">Middle name</label>
                <input type="text" id="middleName" name="middle_name" class="form-control" value="<?php echo htmlspecialchars($res['middle_name']); ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="contactNumber">Contact number</label>
                <input type="text" id="contactNumber" name="contact" class="form-control" maxlength="11" value="<?php echo htmlspecialchars($res['contact_number']); ?>">
            </div>
        </div>

        <div class="form-group">
            <label class="form-label" for="addressField">Residential address</label>
            <textarea id="addressField" name="address" class="form-control" rows="3" required><?php echo htmlspecialchars($res['address']); ?></textarea>
        </div>

        <div class="form-group">
            <label class="form-label" for="householdInfo">Household info (e.g. Zone 1, Block 5)</label>
            <input type="text" id="householdInfo" name="household_info" class="form-control" value="<?php echo htmlspecialchars($res['household_info']); ?>">
        </div>

        <div style="display:flex;justify-content:flex-end;gap:10px;padding-top:12px;border-top:1px solid var(--border);flex-wrap:wrap;">
            <a href="profile.php" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary">
                <i data-lucide="save"></i>
                <span>Save changes</span>
            </button>
        </div>
    </form>
</div>

<?php require_once '../includes/resident_footer.php'; ?>
