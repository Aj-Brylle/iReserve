<?php
require_once '../includes/auth_admin.php';
require_admin_only();
require_once '../includes/password_policy.php';
require_once '../includes/audit.php';
require_once '../includes/csrf.php';
csrf_verify();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create_staff') {
        $name = trim($_POST['name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';

        $perm_view = isset($_POST['can_view_equipment_rules']) ? 1 : 0;
        $perm_req = isset($_POST['can_manage_requests']) ? 1 : 0;
        $perm_inv = isset($_POST['can_manage_inventory_announcements']) ? 1 : 0;
        $perm_rep = isset($_POST['can_view_reports_audit']) ? 1 : 0;

        if ($name === '' || $email === '' || $password === '') {
            $_SESSION['error'] = 'Name, email, and password are required.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $_SESSION['error'] = 'Please enter a valid email address.';
        } elseif (!password_strong_enough($password)) {
            $_SESSION['error'] = 'Password must be at least 8 characters with uppercase, lowercase, and a number.';
        } elseif (($perm_view + $perm_req + $perm_inv + $perm_rep) === 0) {
            $_SESSION['error'] = 'Select at least one role permission for this staff account.';
        } else {
            $admCheck = $pdo->prepare('SELECT id FROM admins WHERE LOWER(email) = ?');
            $admCheck->execute([$email]);
            $stfCheck = $pdo->prepare('SELECT id FROM barangay_staff WHERE LOWER(email) = ?');
            $stfCheck->execute([$email]);

            if ($admCheck->fetch() || $stfCheck->fetch()) {
                $_SESSION['error'] = 'This email is already used by an admin or staff account.';
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("
                    INSERT INTO barangay_staff
                        (name, email, password_hash, status, can_view_equipment_rules, can_manage_requests, can_manage_inventory_announcements, can_view_reports_audit)
                    VALUES (?, ?, ?, 'Active', ?, ?, ?, ?)
                ");
                $stmt->execute([$name, $email, $hash, $perm_view, $perm_req, $perm_inv, $perm_rep]);
                $newId = $pdo->lastInsertId();
                audit_log('staff_created', "staff_id=$newId email=$email", null, 'Admin');
                $_SESSION['success'] = "Barangay staff account created for $name.";
            }
        }
        header('Location: staff.php');
        exit;
    } elseif ($action === 'update_permissions') {
        $id = (int)($_POST['id'] ?? 0);
        $perm_view = isset($_POST['can_view_equipment_rules']) ? 1 : 0;
        $perm_req = isset($_POST['can_manage_requests']) ? 1 : 0;
        $perm_inv = isset($_POST['can_manage_inventory_announcements']) ? 1 : 0;
        $perm_rep = isset($_POST['can_view_reports_audit']) ? 1 : 0;

        if ($id <= 0) {
            $_SESSION['error'] = 'Invalid staff account.';
        } elseif (($perm_view + $perm_req + $perm_inv + $perm_rep) === 0) {
            $_SESSION['error'] = 'Staff account must have at least one permission enabled.';
        } else {
            $stmt = $pdo->prepare("
                UPDATE barangay_staff
                SET can_view_equipment_rules = ?,
                    can_manage_requests = ?,
                    can_manage_inventory_announcements = ?,
                    can_view_reports_audit = ?
                WHERE id = ?
            ");
            $stmt->execute([$perm_view, $perm_req, $perm_inv, $perm_rep, $id]);
            audit_log('staff_permissions_updated', "staff_id=$id view=$perm_view req=$perm_req inv=$perm_inv rep=$perm_rep", null, 'Admin');
            $_SESSION['success'] = 'Staff permissions updated.';
        }
        header('Location: staff.php');
        exit;
    } elseif ($action === 'toggle_status') {
        $id = (int)($_POST['id'] ?? 0);
        $next = ($_POST['next_status'] ?? '') === 'Inactive' ? 'Inactive' : 'Active';
        if ($id > 0) {
            $pdo->prepare('UPDATE barangay_staff SET status = ? WHERE id = ?')->execute([$next, $id]);
            audit_log('staff_status_changed', "staff_id=$id status=$next", null, 'Admin');
            $_SESSION['success'] = "Staff account marked $next.";
        }
        header('Location: staff.php');
        exit;
    } elseif ($action === 'delete_staff') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $pdo->prepare('DELETE FROM barangay_staff WHERE id = ?')->execute([$id]);
            audit_log('staff_deleted', "staff_id=$id", null, 'Admin');
            $_SESSION['success'] = 'Staff account deleted.';
        }
        header('Location: staff.php');
        exit;
    }
}

$staffList = $pdo->query('SELECT * FROM barangay_staff ORDER BY created_at DESC')->fetchAll();

require_once '../includes/admin_header.php';
?>

<div class="staff-split-grid">
    <!-- Left: Add Barangay Staff Card -->
    <div class="admin-card staff-card">
        <div class="staff-card-head">
            <div class="staff-card-icon" aria-hidden="true">
                <i data-lucide="user-plus" style="width:20px;height:20px;"></i>
            </div>
            <div>
                <h2 style="font-size:16px;font-weight:700;margin:0;color:var(--ink);">Add barangay staff</h2>
                <p style="font-size:12px;color:var(--muted);margin:2px 0 0 0;">Create a staff login and assign role permissions.</p>
            </div>
        </div>

        <div class="staff-card-body">
            <form method="POST" action="staff.php" id="createStaffForm">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="create_staff">

                <div class="staff-section-bar" style="margin-top:0;">
                    <span class="staff-section-label">Account details</span>
                </div>

                <div class="form-group">
                    <label class="form-label" for="staffName">Full name</label>
                    <input type="text" id="staffName" name="name" class="form-control" required placeholder="e.g. Maria Santos">
                </div>

                <div class="form-group">
                    <label class="form-label" for="staffEmail">Email address</label>
                    <input type="email" id="staffEmail" name="email" class="form-control" required placeholder="staff@gmail.com">
                </div>

                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label" for="staffPassword">Password</label>
                    <div class="password-field">
                        <input type="password" id="staffPassword" name="password" class="form-control" required placeholder="Create password">
                        <button type="button" class="password-toggle-btn" data-toggle-staff-pwd="staffPassword" aria-label="Show password">
                            <i data-lucide="eye"></i>
                        </button>
                    </div>
                    <ul class="password-rules" id="staffPasswordRules" aria-live="polite">
                        <li data-rule="length"><i data-lucide="circle" style="width:13px;height:13px;"></i> 8+ characters</li>
                        <li data-rule="upper"><i data-lucide="circle" style="width:13px;height:13px;"></i> Uppercase</li>
                        <li data-rule="lower"><i data-lucide="circle" style="width:13px;height:13px;"></i> Lowercase</li>
                        <li data-rule="digit"><i data-lucide="circle" style="width:13px;height:13px;"></i> Number</li>
                    </ul>
                </div>

                <div class="staff-section-bar">
                    <span class="staff-section-label">Role permissions</span>
                    <button type="button" class="staff-toggle-all" id="toggleAllStaffPerms">Select all</button>
                </div>

                <div class="perm-list" id="staffCreatePerms" style="margin-bottom:18px;">
                    <label class="perm-option">
                        <span class="perm-option-icon" aria-hidden="true"><i data-lucide="eye" style="width:16px;height:16px;"></i></span>
                        <span>
                            <span class="perm-option-title">Browse equipment &amp; rules</span>
                            <span class="perm-option-desc">View-only access to inventory and rules.</span>
                        </span>
                        <input type="checkbox" name="can_view_equipment_rules" value="1" checked>
                    </label>

                    <label class="perm-option">
                        <span class="perm-option-icon" aria-hidden="true"><i data-lucide="check-square" style="width:16px;height:16px;"></i></span>
                        <span>
                            <span class="perm-option-title">Approve / reject / update status</span>
                            <span class="perm-option-desc">Handle requests, damaged &amp; returned logs.</span>
                        </span>
                        <input type="checkbox" name="can_manage_requests" value="1">
                    </label>

                    <label class="perm-option">
                        <span class="perm-option-icon" aria-hidden="true"><i data-lucide="package" style="width:16px;height:16px;"></i></span>
                        <span>
                            <span class="perm-option-title">Manage inventory &amp; announcements</span>
                            <span class="perm-option-desc">Add/restock items, post notices &amp; rules.</span>
                        </span>
                        <input type="checkbox" name="can_manage_inventory_announcements" value="1">
                    </label>

                    <label class="perm-option">
                        <span class="perm-option-icon" aria-hidden="true"><i data-lucide="bar-chart-3" style="width:16px;height:16px;"></i></span>
                        <span>
                            <span class="perm-option-title">View reports &amp; audit logs</span>
                            <span class="perm-option-desc">Export CSV reports and inspect audit logs.</span>
                        </span>
                        <input type="checkbox" name="can_view_reports_audit" value="1">
                    </label>
                </div>

                <button type="submit" class="btn btn-primary btn-full">
                    <i data-lucide="user-plus"></i>
                    <span>Create staff account</span>
                </button>
            </form>
        </div>
    </div>

    <!-- Right: Staff Accounts Table -->
    <div class="table-card has-dropdown">
        <div class="table-header">
            <div>
                <h2 style="font-size:16px;font-weight:700;margin:0;">Staff accounts</h2>
                <p style="font-size:13px;color:var(--muted);margin:2px 0 0 0;"><?php echo count($staffList); ?> staff account(s)</p>
            </div>
            <div>
                <label for="staffSearch" class="sr-only">Search staff accounts</label>
                <div class="search-field" style="max-width:280px;">
                    <i data-lucide="search" class="search-icon"></i>
                    <input type="text" id="staffSearch" class="search-input" placeholder="Search staff name or email...">
                </div>
            </div>
        </div>

        <?php if (empty($staffList)): ?>
            <div style="padding:40px 24px;text-align:center;">
                <p style="font-size:15px;font-weight:700;color:var(--ink);margin:0 0 4px 0;">No barangay staff accounts yet</p>
                <p style="font-size:14px;color:var(--muted);margin:0;">Create a staff account on the left and assign only the permissions they need.</p>
            </div>
        <?php else: ?>
            <table class="admin-table stack-mobile">
                <thead>
                    <tr>
                        <th>Staff</th>
                        <th>Permissions</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($staffList as $st): ?>
                        <?php
                        $perms = [];
                        if ($st['can_view_equipment_rules']) $perms[] = 'Browse equipment & rules';
                        if ($st['can_manage_requests']) $perms[] = 'Requests & status';
                        if ($st['can_manage_inventory_announcements']) $perms[] = 'Inventory & announcements';
                        if ($st['can_view_reports_audit']) $perms[] = 'Reports & audit logs';

                        $searchIndex = strtolower($st['name'] . ' ' . $st['email'] . ' ' . $st['status']);
                        $editPayload = [
                            'id' => (int)$st['id'],
                            'name' => $st['name'],
                            'email' => $st['email'],
                            'can_view_equipment_rules' => (int)$st['can_view_equipment_rules'],
                            'can_manage_requests' => (int)$st['can_manage_requests'],
                            'can_manage_inventory_announcements' => (int)$st['can_manage_inventory_announcements'],
                            'can_view_reports_audit' => (int)$st['can_view_reports_audit'],
                        ];
                        $isActive = ($st['status'] === 'Active');
                        ?>
                        <tr data-staff-row data-search="<?php echo htmlspecialchars($searchIndex); ?>">
                            <td data-label="Staff">
                                <div class="item-info">
                                    <span class="item-name"><?php echo htmlspecialchars($st['name']); ?></span>
                                    <span class="item-subtext"><?php echo htmlspecialchars($st['email']); ?></span>
                                </div>
                            </td>
                            <td data-label="Permissions">
                                <div class="kebab-wrapper">
                                    <button type="button" class="btn btn-outline dropdown-trigger staff-perm-trigger" aria-haspopup="true" aria-label="View permissions for <?php echo htmlspecialchars($st['name']); ?>">
                                        <i data-lucide="eye"></i>
                                        <span>View (<?php echo count($perms); ?>)</span>
                                        <i data-lucide="chevron-down"></i>
                                    </button>
                                    <div class="dropdown-menu staff-perm-menu" role="menu">
                                        <div class="staff-perm-menu-title">Assigned permissions (<?php echo count($perms); ?>)</div>
                                        <?php if (empty($perms)): ?>
                                            <div class="staff-perm-empty">No permissions assigned</div>
                                        <?php else: ?>
                                            <?php foreach ($perms as $pLbl): ?>
                                                <div class="staff-perm-menu-item">
                                                    <i data-lucide="check"></i>
                                                    <span><?php echo htmlspecialchars($pLbl); ?></span>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>
                            <td data-label="Status">
                                <span class="status-chip <?php echo $isActive ? 'status-approved' : 'status-rejected'; ?>">
                                    <?php echo htmlspecialchars($st['status']); ?>
                                </span>
                            </td>
                            <td data-label="Actions">
                                <div class="kebab-wrapper">
                                    <button type="button" class="btn-icon-only dropdown-trigger" aria-label="Actions for <?php echo htmlspecialchars($st['name']); ?>" aria-haspopup="menu">
                                        <i data-lucide="more-vertical"></i>
                                    </button>
                                    <div class="dropdown-menu" role="menu">
                                        <button type="button" class="dropdown-item" role="menuitem"
                                            data-edit-staff="<?php echo htmlspecialchars(json_encode($editPayload)); ?>">
                                            <i data-lucide="sliders"></i>
                                            <span>Edit permissions</span>
                                        </button>

                                        <form method="POST" action="staff.php" style="margin:0;">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="action" value="toggle_status">
                                            <input type="hidden" name="id" value="<?php echo (int)$st['id']; ?>">
                                            <input type="hidden" name="next_status" value="<?php echo $isActive ? 'Inactive' : 'Active'; ?>">
                                            <button type="submit" class="dropdown-item <?php echo $isActive ? 'is-danger' : 'is-approve'; ?>" role="menuitem"
                                                data-confirm="<?php echo $isActive ? 'Deactivate this staff account? They will be signed out immediately.' : 'Reactivate this staff account?'; ?>"
                                                data-confirm-title="<?php echo $isActive ? 'Deactivate staff' : 'Activate staff'; ?>"
                                                data-confirm-label="<?php echo $isActive ? 'Deactivate' : 'Activate'; ?>"
                                                data-confirm-variant="<?php echo $isActive ? 'destructive' : 'primary'; ?>">
                                                <i data-lucide="<?php echo $isActive ? 'user-x' : 'user-check'; ?>"></i>
                                                <span><?php echo $isActive ? 'Deactivate' : 'Activate'; ?></span>
                                            </button>
                                        </form>

                                        <div class="dropdown-divider"></div>

                                        <form method="POST" action="staff.php" style="margin:0;">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="action" value="delete_staff">
                                            <input type="hidden" name="id" value="<?php echo (int)$st['id']; ?>">
                                            <button type="submit" class="dropdown-item is-danger" role="menuitem"
                                                data-confirm="Permanently delete this barangay staff account?"
                                                data-confirm-title="Delete staff account"
                                                data-confirm-label="Delete">
                                                <i data-lucide="trash-2"></i>
                                                <span>Delete</span>
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <tr id="staffSearchEmpty" style="display:none;">
                        <td colspan="4" style="text-align:center;padding:32px 16px;color:var(--muted);">No matching staff accounts found.</td>
                    </tr>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<!-- Edit Staff Permissions Modal -->
<div id="editStaffModal" class="modal-backdrop" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="editStaffTitle">
    <div class="modal-dialog">
        <div class="modal-header">
            <div>
                <h2 class="modal-title" id="editStaffTitle">Edit staff permissions</h2>
                <div id="editStaffSubtitle" style="font-size:13px;color:var(--muted);margin-top:2px;">-</div>
            </div>
            <button type="button" class="btn-icon-only" data-modal-close aria-label="Close edit permissions dialog">
                <i data-lucide="x"></i>
            </button>
        </div>

        <form method="POST" action="staff.php">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="update_permissions">
            <input type="hidden" name="id" id="editStaffId" value="">

            <div class="modal-body">
                <div style="display:flex;flex-direction:column;gap:8px;">
                    <label style="display:flex;align-items:flex-start;gap:10px;padding:10px 12px;border:1px solid var(--border);border-radius:10px;cursor:pointer;background:var(--bg);">
                        <input type="checkbox" id="editPermView" name="can_view_equipment_rules" value="1" style="margin-top:3px;width:16px;height:16px;accent-color:var(--green);">
                        <span>
                            <strong style="display:block;font-size:13px;color:var(--ink);">Browse equipment &amp; rules</strong>
                            <span style="display:block;font-size:12px;color:var(--muted);">View-only access to equipment inventory and barangay rules.</span>
                        </span>
                    </label>

                    <label style="display:flex;align-items:flex-start;gap:10px;padding:10px 12px;border:1px solid var(--border);border-radius:10px;cursor:pointer;background:var(--bg);">
                        <input type="checkbox" id="editPermReq" name="can_manage_requests" value="1" style="margin-top:3px;width:16px;height:16px;accent-color:var(--green);">
                        <span>
                            <strong style="display:block;font-size:13px;color:var(--ink);">Approve / reject / update status</strong>
                            <span style="display:block;font-size:12px;color:var(--muted);">Manage reservation requests, damaged &amp; returned logs.</span>
                        </span>
                    </label>

                    <label style="display:flex;align-items:flex-start;gap:10px;padding:10px 12px;border:1px solid var(--border);border-radius:10px;cursor:pointer;background:var(--bg);">
                        <input type="checkbox" id="editPermInv" name="can_manage_inventory_announcements" value="1" style="margin-top:3px;width:16px;height:16px;accent-color:var(--green);">
                        <span>
                            <strong style="display:block;font-size:13px;color:var(--ink);">Manage inventory &amp; announcements</strong>
                            <span style="display:block;font-size:12px;color:var(--muted);">Add, restock, or delete equipment, post announcements, and publish rules.</span>
                        </span>
                    </label>

                    <label style="display:flex;align-items:flex-start;gap:10px;padding:10px 12px;border:1px solid var(--border);border-radius:10px;cursor:pointer;background:var(--bg);">
                        <input type="checkbox" id="editPermRep" name="can_view_reports_audit" value="1" style="margin-top:3px;width:16px;height:16px;accent-color:var(--green);">
                        <span>
                            <strong style="display:block;font-size:13px;color:var(--ink);">View reports &amp; audit logs</strong>
                            <span style="display:block;font-size:12px;color:var(--muted);">Export CSV reports, view archived return logs, and inspect audit logs.</span>
                        </span>
                    </label>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close>Cancel</button>
                <button type="submit" class="btn btn-primary">Save permissions</button>
            </div>
        </form>
    </div>
</div>

<script>
    (function () {
        document.querySelectorAll('[data-toggle-staff-pwd]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const target = document.getElementById(btn.getAttribute('data-toggle-staff-pwd'));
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

        const staffPwdInput = document.getElementById('staffPassword');
        const staffRulesList = document.getElementById('staffPasswordRules');
        if (staffPwdInput && staffRulesList) {
            staffPwdInput.addEventListener('input', function () {
                const val = staffPwdInput.value;
                const checks = {
                    length: val.length >= 8,
                    upper: /[A-Z]/.test(val),
                    lower: /[a-z]/.test(val),
                    digit: /[0-9]/.test(val)
                };
                Object.keys(checks).forEach(function (key) {
                    const li = staffRulesList.querySelector('[data-rule="' + key + '"]');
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

        const toggleAllBtn = document.getElementById('toggleAllStaffPerms');
        const permContainer = document.getElementById('staffCreatePerms');
        if (toggleAllBtn && permContainer) {
            function syncToggleLabel() {
                const boxes = Array.from(permContainer.querySelectorAll('input[type="checkbox"]'));
                const allChecked = boxes.length > 0 && boxes.every(function (cb) { return cb.checked; });
                toggleAllBtn.textContent = allChecked ? 'Clear all' : 'Select all';
            }
            toggleAllBtn.addEventListener('click', function () {
                const boxes = Array.from(permContainer.querySelectorAll('input[type="checkbox"]'));
                const allChecked = boxes.every(function (cb) { return cb.checked; });
                boxes.forEach(function (cb) { cb.checked = !allChecked; });
                syncToggleLabel();
            });
            permContainer.addEventListener('change', syncToggleLabel);
            syncToggleLabel();
        }

        document.querySelectorAll('[data-edit-staff]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const data = JSON.parse(btn.getAttribute('data-edit-staff'));
                document.getElementById('editStaffId').value = data.id;
                document.getElementById('editStaffSubtitle').textContent = data.name + ' (' + data.email + ')';
                document.getElementById('editPermView').checked = !!data.can_view_equipment_rules;
                document.getElementById('editPermReq').checked = !!data.can_manage_requests;
                document.getElementById('editPermInv').checked = !!data.can_manage_inventory_announcements;
                document.getElementById('editPermRep').checked = !!data.can_view_reports_audit;

                if (window.iReserveModal) {
                    window.iReserveModal.open('editStaffModal', btn);
                }
            });
        });

        const searchInput = document.getElementById('staffSearch');
        const emptyRow = document.getElementById('staffSearchEmpty');
        const rows = document.querySelectorAll('tbody tr[data-staff-row]');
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
