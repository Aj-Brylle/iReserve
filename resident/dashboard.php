<?php
require_once '../includes/auth_resident.php';
require_once '../config/database.php';

// Fetch their resident ID if missing from session
if (!isset($_SESSION['resident_id'])) {
    $rStmt = $pdo->prepare('SELECT id FROM residents WHERE user_id = ?');
    $rStmt->execute([$_SESSION['user_id']]);
    $res = $rStmt->fetch();
    if ($res) {
        $_SESSION['resident_id'] = $res['id'];
    }
}

// Fetch Announcements
$announcements = $pdo->query("SELECT * FROM announcements ORDER BY created_at DESC LIMIT 5")->fetchAll();

// Fetch Latest Requests for this resident
$requests = [];
$damageWarnings = 0;
$damagedCount = 0;
if (isset($_SESSION['resident_id'])) {
    $reqStmt = $pdo->prepare("SELECT r.*, e.name as document_type FROM equipment_reservations r JOIN equipment e ON r.equipment_id = e.id WHERE r.resident_id = ? ORDER BY request_date DESC LIMIT 5");
    $reqStmt->execute([$_SESSION['resident_id']]);
    $requests = $reqStmt->fetchAll();

    // Fetch statistics
    $statStmt = $pdo->prepare("SELECT damage_warnings FROM residents WHERE id = ?");
    $statStmt->execute([$_SESSION['resident_id']]);
    $damageWarnings = (int)$statStmt->fetchColumn();

    // Fetch damaged count
    $dmgStmt = $pdo->prepare("SELECT COUNT(*) FROM equipment_reservations WHERE resident_id = ? AND status = 'Damaged'");
    $dmgStmt->execute([$_SESSION['resident_id']]);
    $damagedCount = (int)$dmgStmt->fetchColumn();
}

function dash_status_chip($status) {
    switch ($status) {
        case 'Approved': return ['status-approved', 'Approved'];
        case 'Borrowed': return ['status-borrowed', 'Borrowed'];
        case 'Returned': return ['status-returned', 'Returned'];
        case 'Rejected': return ['status-rejected', 'Rejected'];
        case 'Cancelled': return ['status-cancelled', 'Cancelled'];
        case 'Damaged': return ['status-damaged', 'Damaged'];
        default: return ['status-pending', 'Pending'];
    }
}

require_once '../includes/resident_header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Dashboard</h1>
        <p class="page-subtitle">Latest barangay announcements, recent requests, and account alerts.</p>
    </div>
</div>

<?php if ($damagedCount > 0 || $damageWarnings > 0): ?>
    <?php if ($damageWarnings >= 2 || $resident_account_status === 'Blocked'): ?>
        <div class="danger-banner" role="alert">
            <i data-lucide="shield-off"></i>
            <div>
                <strong>Account blocked (<?php echo $damageWarnings; ?> of 2 warnings):</strong>
                Your account cannot submit new reservations due to unresolved equipment damage. Please visit the Barangay Hall immediately or view your <a href="my_damaged.php" style="color:inherit;text-decoration:underline;font-weight:700;">damage records</a>.
            </div>
        </div>
    <?php else: ?>
        <div class="warning-banner" role="status">
            <i data-lucide="alert-triangle"></i>
            <div>
                <strong>Equipment damage alert (<?php echo $damageWarnings; ?> of 2 warnings):</strong>
                You currently have <?php echo $damagedCount; ?> item(s) marked as damaged. Please settle obligations at the Barangay Hall to avoid account suspension.
            </div>
        </div>
    <?php endif; ?>
<?php endif; ?>

<div class="catalog-layout">
    <!-- Announcements Feed -->
    <section style="display:flex;flex-direction:column;gap:16px;" aria-labelledby="announcementsHeading">
        <h2 id="announcementsHeading" style="font-size:18px;font-weight:700;margin:0;">Barangay announcements</h2>

        <?php if (empty($announcements)): ?>
            <div class="empty-state">
                <div class="empty-state-icon"><i data-lucide="megaphone"></i></div>
                <h3 class="empty-state-title">No announcements yet</h3>
                <p class="empty-state-copy">Barangay notices and borrowing policies will appear here once published.</p>
            </div>
        <?php else: ?>
            <?php foreach ($announcements as $ann): ?>
                <?php $isPolicy = (stripos($ann['title'], 'Policy') !== false || stripos($ann['title'], 'Rule') !== false); ?>
                <article class="surface-card" style="<?php echo $isPolicy ? 'border-left:4px solid var(--accent);' : 'border-left:4px solid var(--green);'; ?>">
                    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;margin-bottom:8px;">
                        <h3 style="font-size:16px;font-weight:700;margin:0;"><?php echo htmlspecialchars($ann['title']); ?></h3>
                        <?php if ($isPolicy): ?>
                            <span class="status-chip status-policy">Policy</span>
                        <?php endif; ?>
                    </div>
                    <div style="font-size:12px;color:var(--muted);margin-bottom:10px;display:flex;align-items:center;gap:6px;">
                        <i data-lucide="calendar" style="width:14px;height:14px;"></i>
                        <span><?php echo date('M d, Y · h:i A', strtotime($ann['created_at'])); ?></span>
                    </div>
                    <div style="white-space:pre-wrap;font-size:14px;color:var(--ink);line-height:1.6;"><?php echo htmlspecialchars($ann['content']); ?></div>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>

    <!-- Sidebar: Recent Requests & Office Hours -->
    <aside style="display:flex;flex-direction:column;gap:16px;" aria-label="Recent activity">
        <div class="surface-card">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;">
                <h2 style="font-size:16px;font-weight:700;margin:0;">Recent requests</h2>
                <a href="my_reservations.php" style="font-size:13px;font-weight:600;">View all</a>
            </div>

            <?php if (empty($requests)): ?>
                <p style="font-size:14px;color:var(--muted);margin:0;">No recent reservation activity yet.</p>
            <?php else: ?>
                <div style="display:flex;flex-direction:column;gap:10px;">
                    <?php foreach ($requests as $req): ?>
                        <?php [$chipClass, $chipLabel] = dash_status_chip($req['status']); ?>
                        <div style="padding:12px;background:var(--bg);border:1px solid var(--border);border-radius:10px;display:flex;justify-content:space-between;align-items:center;gap:8px;">
                            <div style="min-width:0;">
                                <div style="font-weight:600;font-size:14px;color:var(--ink);overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">
                                    <?php echo htmlspecialchars($req['document_type']); ?>
                                </div>
                                <div style="font-size:12px;color:var(--muted);margin-top:2px;">
                                    <?php echo date('M d, Y', strtotime($req['request_date'])); ?>
                                </div>
                            </div>
                            <span class="status-chip <?php echo $chipClass; ?>"><?php echo htmlspecialchars($chipLabel); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="surface-card">
            <h2 style="font-size:16px;font-weight:700;margin:0 0 6px 0;">Barangay Hall hours</h2>
            <p style="font-size:13px;color:var(--muted);line-height:1.5;margin:0 0 12px 0;">
                Need help with a reservation or returning equipment? Visit our office during service hours.
            </p>
            <div style="display:flex;align-items:center;gap:8px;font-size:13px;font-weight:600;color:var(--green);">
                <i data-lucide="clock" style="width:16px;height:16px;"></i>
                <span>Monday - Friday, 8:00 AM - 5:00 PM</span>
            </div>
        </div>
    </aside>
</div>

<?php require_once '../includes/resident_footer.php'; ?>
