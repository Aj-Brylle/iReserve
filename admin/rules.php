<?php
require_once '../includes/auth_admin.php';
require_any_permission(['can_view_equipment_rules', 'can_manage_inventory_announcements']);
require_once '../config/database.php';
require_once '../includes/csrf.php';

$canManageRules = has_permission('can_manage_inventory_announcements');

$rules = [
    [
        "title" => "Equipment Damage Policy",
        "content" => "Any equipment that is returned in a damaged or non-functional state due to negligence will result in a damage report. The borrower will be responsible for the cost of repair or replacement of the affected items."
    ],
    [
        "title" => "Return Deadline",
        "content" => "All borrowed equipment must be returned on or before the specified return date. Late returns may result in temporary suspension of borrowing privileges."
    ],
    [
        "title" => "Cleanliness Standards",
        "content" => "Items must be returned clean and in the same condition as when they were borrowed."
    ]
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['post_rule'])) {
    if (!$canManageRules) {
        $_SESSION['error'] = 'View-only access. You do not have permission to publish rules.';
        header("Location: rules.php");
        exit;
    }
    $rule_index = $_POST['rule_index'];
    if (isset($rules[$rule_index])) {
        $title = $rules[$rule_index]['title'];
        $content = $rules[$rule_index]['content'];

        $colCheck = $pdo->query("SHOW COLUMNS FROM announcements LIKE 'author_admin_id'")->fetch();
        if ($colCheck && isset($_SESSION['admin_id'])) {
            $stmt = $pdo->prepare("INSERT INTO announcements (title, content, author_admin_id) VALUES (?, ?, ?)");
            $stmt->execute([$title, $content, $_SESSION['admin_id']]);
        } else {
            $stmt = $pdo->prepare("INSERT INTO announcements (title, content) VALUES (?, ?)");
            $stmt->execute([$title, $content]);
        }
        $_SESSION['success'] = "Policy published to Announcements.";
        header("Location: announcements.php");
        exit;
    }
}

require_once '../includes/admin_header.php';
?>

<div class="grid grid-3">
    <?php foreach ($rules as $index => $rule): ?>
        <article class="admin-card" style="display:flex;flex-direction:column;justify-content:space-between;gap:16px;border-top:4px solid var(--green);">
            <div>
                <h2 style="font-size:16px;font-weight:700;margin:0 0 8px 0;"><?php echo htmlspecialchars($rule['title']); ?></h2>
                <p style="font-size:14px;color:var(--muted);line-height:1.55;margin:0;">
                    <?php echo htmlspecialchars($rule['content']); ?>
                </p>
            </div>
            <?php if ($canManageRules): ?>
                <form method="POST" style="margin:0;">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="rule_index" value="<?php echo (int)$index; ?>">
                    <button type="submit" name="post_rule" class="btn btn-primary btn-full">
                        <i data-lucide="megaphone"></i>
                        <span>Post to announcements</span>
                    </button>
                </form>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
</div>

<?php if ($canManageRules): ?>
<div class="admin-card" style="display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;">
    <div>
        <h2 style="font-size:16px;font-weight:700;margin:0 0 4px 0;">Custom regulation</h2>
        <p style="font-size:14px;color:var(--muted);margin:0;">Need to publish a custom rule or ordinance? Include "Policy" or "Rule" in the title on Announcements.</p>
    </div>
    <a href="announcements.php" class="btn btn-secondary">Create custom post</a>
</div>
<?php endif; ?>

<div class="warning-banner" role="note">
    <i data-lucide="shield-alert"></i>
    <div>
        <strong>Active enforcement:</strong> Rules published here appear on the resident dashboard feed and are highlighted as active policies.
    </div>
</div>

<?php require_once '../includes/admin_footer.php'; ?>
