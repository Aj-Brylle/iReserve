<?php
require_once '../includes/auth_admin.php';
require_permission('can_view_reports_audit');
require_once '../includes/audit.php';

$role_filter = $_GET['role'] ?? 'All';
$where = '';
$params = [];
if ($role_filter !== 'All' && in_array($role_filter, ['Admin', 'Staff', 'Resident'], true)) {
    $where = 'WHERE role = ?';
    $params[] = $role_filter;
}

$stmt = $pdo->prepare("SELECT * FROM audit_logs $where ORDER BY created_at DESC LIMIT 200");
$stmt->execute($params);
$logs = $stmt->fetchAll();

function audit_role_chip($role) {
    switch ($role) {
        case 'Admin': return ['status-approved', 'Admin'];
        case 'Staff': return ['status-borrowed', 'Staff'];
        case 'Resident': return ['status-pending', 'Resident'];
        default: return ['status-returned', $role ?: 'System'];
    }
}

require_once '../includes/admin_header.php';
?>

<div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
    <div class="tab-row" role="tablist" aria-label="Filter audit logs by role">
        <a href="audit_logs.php?role=All" class="tab-btn <?php echo $role_filter === 'All' ? 'is-active' : ''; ?>">All roles</a>
        <a href="audit_logs.php?role=Admin" class="tab-btn <?php echo $role_filter === 'Admin' ? 'is-active' : ''; ?>">Admin</a>
        <a href="audit_logs.php?role=Staff" class="tab-btn <?php echo $role_filter === 'Staff' ? 'is-active' : ''; ?>">Staff</a>
        <a href="audit_logs.php?role=Resident" class="tab-btn <?php echo $role_filter === 'Resident' ? 'is-active' : ''; ?>">Resident</a>
    </div>

    <div>
        <label for="auditSearch" class="sr-only">Search audit logs</label>
        <div class="search-field" style="max-width:320px;">
            <i data-lucide="search" class="search-icon"></i>
            <input type="text" id="auditSearch" class="search-input" placeholder="Search action, details, or IP...">
        </div>
    </div>
</div>

<?php if (empty($logs)): ?>
    <div class="empty-state">
        <div class="empty-state-icon"><i data-lucide="file-clock"></i></div>
        <h2 class="empty-state-title">No audit log entries</h2>
        <p class="empty-state-copy">Logins, status changes, and staff management events will appear here.</p>
    </div>
<?php else: ?>
    <div class="table-card">
        <table class="admin-table stack-mobile">
            <thead>
                <tr>
                    <th>Timestamp</th>
                    <th>Role</th>
                    <th>User ID</th>
                    <th>Action</th>
                    <th>Details</th>
                    <th>IP Address</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($logs as $log): ?>
                    <?php
                    [$rCls, $rLbl] = audit_role_chip($log['role'] ?? '');
                    $searchIndex = strtolower(trim(
                        ($log['role'] ?? '') . ' ' .
                        ($log['action'] ?? '') . ' ' .
                        ($log['details'] ?? '') . ' ' .
                        ($log['ip_address'] ?? '')
                    ));
                    ?>
                    <tr data-audit-row data-search="<?php echo htmlspecialchars($searchIndex); ?>">
                        <td data-label="Timestamp">
                            <div class="item-info">
                                <span class="item-name"><?php echo date('M d, Y', strtotime($log['created_at'])); ?></span>
                                <span class="item-subtext"><?php echo date('h:i:s A', strtotime($log['created_at'])); ?></span>
                            </div>
                        </td>
                        <td data-label="Role">
                            <span class="status-chip <?php echo $rCls; ?>"><?php echo htmlspecialchars($rLbl); ?></span>
                        </td>
                        <td data-label="User ID">
                            <span><?php echo $log['user_id'] !== null ? '#' . (int)$log['user_id'] : '-'; ?></span>
                        </td>
                        <td data-label="Action">
                            <span style="font-weight:600;color:var(--ink);"><?php echo htmlspecialchars($log['action']); ?></span>
                        </td>
                        <td data-label="Details">
                            <span style="color:var(--muted);font-size:13px;"><?php echo htmlspecialchars($log['details'] ?: '-'); ?></span>
                        </td>
                        <td data-label="IP Address">
                            <span style="font-size:13px;color:var(--muted);"><?php echo htmlspecialchars($log['ip_address'] ?: '-'); ?></span>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <tr id="auditSearchEmpty" style="display:none;">
                    <td colspan="6" style="text-align:center;padding:32px 16px;color:var(--muted);">No matching audit entries found.</td>
                </tr>
            </tbody>
        </table>
    </div>
    <p class="table-footnote">Showing up to the 200 most recent audit events.</p>
<?php endif; ?>

<script>
    (function () {
        const searchInput = document.getElementById('auditSearch');
        const emptyRow = document.getElementById('auditSearchEmpty');
        const rows = document.querySelectorAll('tbody tr[data-audit-row]');
        if (searchInput && rows.length > 0) {
            searchInput.addEventListener('input', function () {
                const term = searchInput.value.trim().toLowerCase();
                let visible = 0;
                rows.forEach(function (r) {
                    const hay = r.getAttribute('data-search') || '';
                    const match = term === '' || hay.indexOf(term) !== -1;
                    r.style.display = match ? '' : 'none';
                    if (match) visible++;
                });
                if (emptyRow) {
                    emptyRow.style.display = visible === 0 ? '' : 'none';
                }
            });
        }
    })();
</script>

<?php require_once '../includes/admin_footer.php'; ?>
