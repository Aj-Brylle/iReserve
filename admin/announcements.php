<?php
require_once '../includes/auth_admin.php';
require_permission('can_manage_inventory_announcements');
require_once '../config/database.php';
require_once '../includes/csrf.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action']) && $_POST['action'] === 'create') {
        $title = trim($_POST['title']);
        $content = trim($_POST['content']);
        if (!empty($title) && !empty($content)) {
            $colCheck = $pdo->query("SHOW COLUMNS FROM announcements LIKE 'author_admin_id'")->fetch();
            $hasAdminCol = (bool)$colCheck;

            if (isset($_SESSION['admin_id']) && $hasAdminCol) {
                $stmt = $pdo->prepare("INSERT INTO announcements (title, content, author_admin_id) VALUES (?, ?, ?)");
                $stmt->execute([$title, $content, $_SESSION['admin_id']]);
            } elseif (isset($_SESSION['user_id'])) {
                $stmt = $pdo->prepare("INSERT INTO announcements (title, content, author_id) VALUES (?, ?, ?)");
                $stmt->execute([$title, $content, $_SESSION['user_id']]);
            } else {
                $stmt = $pdo->prepare("INSERT INTO announcements (title, content) VALUES (?, ?)");
                $stmt->execute([$title, $content]);
            }
            $_SESSION['success'] = "Announcement posted successfully.";
        } else {
            $_SESSION['error'] = "Title and Content cannot be empty.";
        }
        header("Location: announcements.php");
        exit;
    } elseif (isset($_POST['action']) && $_POST['action'] === 'delete') {
        $id = $_POST['id'];
        $stmt = $pdo->prepare("DELETE FROM announcements WHERE id = ?");
        $stmt->execute([$id]);
        $_SESSION['success'] = "Announcement deleted.";
        header("Location: announcements.php");
        exit;
    }
}

$hasAdminCol = (bool)$pdo->query("SHOW COLUMNS FROM announcements LIKE 'author_admin_id'")->fetch();

if ($hasAdminCol) {
    $announcements = $pdo->query(
        "SELECT a.*, u.username, r.email as author_email, ad.email as admin_email FROM announcements a
        LEFT JOIN users u ON a.author_id = u.id
        LEFT JOIN residents r ON r.user_id = u.id
        LEFT JOIN admins ad ON a.author_admin_id = ad.id
        ORDER BY a.created_at DESC"
    )->fetchAll();
} else {
    $announcements = $pdo->query(
        "SELECT a.*, u.username, r.email as author_email FROM announcements a
        LEFT JOIN users u ON a.author_id = u.id
        LEFT JOIN residents r ON r.user_id = u.id
        ORDER BY a.created_at DESC"
    )->fetchAll();
}

require_once '../includes/admin_header.php';
?>

<div class="split-panel-grid">
    <!-- Create Announcement -->
    <div class="admin-card">
        <h2 style="font-size:18px;font-weight:700;margin:0 0 16px 0;">Broadcast message</h2>
        <form method="POST" action="announcements.php">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="create">

            <div class="form-group">
                <label class="form-label" for="annTitle">Title</label>
                <input type="text" id="annTitle" name="title" class="form-control" required placeholder="Announcement headline...">
            </div>

            <div class="form-group">
                <label class="form-label" for="annContent">Message content</label>
                <textarea id="annContent" name="content" class="form-control" rows="7" required placeholder="Type the announcement details..."></textarea>
            </div>

            <button type="submit" class="btn btn-primary btn-full">
                <i data-lucide="send"></i>
                <span>Post announcement</span>
            </button>
        </form>
    </div>

    <!-- Announcements Feed -->
    <div style="display:flex;flex-direction:column;gap:16px;">
        <div class="admin-card" style="padding:16px 20px;display:flex;justify-content:space-between;align-items:center;">
            <h2 style="font-size:16px;font-weight:700;margin:0;">Announcement feed</h2>
            <span style="font-size:13px;color:var(--muted);"><?php echo count($announcements); ?> published</span>
        </div>

        <?php if (empty($announcements)): ?>
            <div class="empty-state">
                <div class="empty-state-icon"><i data-lucide="megaphone"></i></div>
                <h3 class="empty-state-title">No announcements posted</h3>
                <p class="empty-state-copy">Use the form on the left to post notices or publish policies for residents.</p>
            </div>
        <?php else: ?>
            <?php foreach ($announcements as $ann): ?>
                <?php $isPolicy = (stripos($ann['title'], 'Policy') !== false || stripos($ann['title'], 'Rule') !== false); ?>
                <article class="admin-card" style="<?php echo $isPolicy ? 'border-left:4px solid var(--accent);' : 'border-left:4px solid var(--green);'; ?>">
                    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;margin-bottom:10px;">
                        <div>
                            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:4px;">
                                <?php if ($isPolicy): ?>
                                    <span class="status-chip status-policy">Policy</span>
                                <?php endif; ?>
                                <h3 style="font-size:16px;font-weight:700;margin:0;"><?php echo htmlspecialchars($ann['title']); ?></h3>
                            </div>
                            <div style="font-size:12px;color:var(--muted);display:flex;gap:12px;flex-wrap:wrap;">
                                <span><?php echo htmlspecialchars($ann['admin_email'] ?? $ann['author_email'] ?? $ann['username'] ?? 'System Admin'); ?></span>
                                <span><?php echo date('M d, Y · h:i A', strtotime($ann['created_at'])); ?></span>
                            </div>
                        </div>

                        <form method="POST" action="announcements.php" style="margin:0;">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?php echo (int)$ann['id']; ?>">
                            <button type="submit" class="btn-icon-only btn-destructive"
                                aria-label="Delete announcement <?php echo htmlspecialchars($ann['title']); ?>"
                                title="Delete announcement"
                                data-confirm="Delete this announcement permanently?"
                                data-confirm-title="Delete announcement"
                                data-confirm-label="Delete">
                                <i data-lucide="trash-2"></i>
                            </button>
                        </form>
                    </div>
                    <div style="white-space:pre-wrap;font-size:14px;color:var(--ink);line-height:1.6;"><?php echo htmlspecialchars($ann['content']); ?></div>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<?php require_once '../includes/admin_footer.php'; ?>
