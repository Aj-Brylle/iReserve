<?php
require_once '../includes/auth_admin.php';
require_admin_only();
require_once '../config/database.php';
require_once '../includes/csrf.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action']) && $_POST['action'] === 'delete') {
        $id = $_POST['id'];

        // Get user_id before deletion
        $stmtUser = $pdo->prepare("SELECT user_id FROM residents WHERE id = ?");
        $stmtUser->execute([$id]);
        $resident = $stmtUser->fetch();
        $user_id = $resident ? $resident['user_id'] : null;

        $pdo->beginTransaction();
        try {
            // Remove uploaded ID if exists
            $stmtImg = $pdo->prepare("SELECT valid_id_path FROM residents WHERE id = ?");
            $stmtImg->execute([$id]);
            $row = $stmtImg->fetch();
            if ($row && !empty($row['valid_id_path'])) {
                $filePath = '../' . $row['valid_id_path'];
                if (file_exists($filePath)) {
                    unlink($filePath);
                }
            }

            // Delete resident
            $stmt = $pdo->prepare("DELETE FROM residents WHERE id = ?");
            $stmt->execute([$id]);

            // Delete user if exists
            if ($user_id) {
                $stmtDelUser = $pdo->prepare("DELETE FROM users WHERE id = ?");
                $stmtDelUser->execute([$user_id]);
            }

            $pdo->commit();
            $_SESSION['success'] = "Resident and linked user account deleted.";
        } catch (Exception $e) {
            $pdo->rollBack();
            $_SESSION['error'] = "Error deleting account: " . $e->getMessage();
        }
        header("Location: residents.php");
        exit;
    } elseif (isset($_POST['action']) && $_POST['action'] === 'approve_account') {
        $user_id = $_POST['user_id'];

        // Fetch contact number and name for SMS
        $stmtUser = $pdo->prepare("SELECT r.contact_number, r.first_name FROM residents r WHERE r.user_id = ?");
        $stmtUser->execute([$user_id]);
        $resident = $stmtUser->fetch();

        $pdo->prepare("UPDATE users SET status = 'Approved' WHERE id = ?")->execute([$user_id]);

        // Send SMS if contact number exists
        if ($resident && !empty($resident['contact_number'])) {
            require_once '../includes/sms_helper.php';
            $msgId = substr(md5(time()), 0, 4);
            $message = "Greetings! Your registration with iReserve is successful Approved. You can Login now. Ref: " . $msgId;
            send_sms($resident['contact_number'], $message);
        }

        $_SESSION['success'] = "Account approved and SMS notification sent.";
        header("Location: residents.php");
        exit;
    } elseif (isset($_POST['action']) && $_POST['action'] === 'reject_account') {
        $user_id = $_POST['user_id'];

        // Fetch contact number for SMS
        $stmtUser = $pdo->prepare("SELECT r.contact_number FROM residents r WHERE r.user_id = ?");
        $stmtUser->execute([$user_id]);
        $resident = $stmtUser->fetch();

        $pdo->prepare("UPDATE users SET status = 'Rejected' WHERE id = ?")->execute([$user_id]);

        // Send SMS if contact number exists
        if ($resident && !empty($resident['contact_number'])) {
            require_once '../includes/sms_helper.php';
            $msgId = substr(md5(time()), 0, 4);
            $message = "Registration Update: Your application has been Disapproved. Please coordinate with the Barangay office. ID: " . $msgId;
            send_sms($resident['contact_number'], $message);
        }

        $_SESSION['success'] = "Account disapproved and notification sent.";
        header("Location: residents.php");
        exit;
    }
}

$search = $_GET['search'] ?? '';
$whereClause = "";
$params = [];

if (!empty($search)) {
    $whereClause = "WHERE r.first_name LIKE ? OR r.last_name LIKE ? OR r.contact_number LIKE ?";
    $searchTerm = "%{$search}%";
    $params = [$searchTerm, $searchTerm, $searchTerm];
}

$stmt = $pdo->prepare("
    SELECT r.*, u.username, u.status as account_status, u.id as user_account_id  
    FROM residents r 
    LEFT JOIN users u ON r.user_id = u.id 
    $whereClause 
    ORDER BY r.last_name ASC, r.first_name ASC
");
$stmt->execute($params);
$residents = $stmt->fetchAll();

$header_action_html = '<a href="resident_add.php" class="btn btn-primary"><i data-lucide="user-plus"></i><span>Add resident</span></a>';
require_once '../includes/admin_header.php';
?>

<div class="table-card has-dropdown">
    <div class="table-header">
        <div>
            <h2 style="font-size:16px;font-weight:700;margin:0;">Residents directory</h2>
            <p style="font-size:13px;color:var(--muted);margin:2px 0 0 0;"><?php echo count($residents); ?> resident record(s)</p>
        </div>

        <form method="GET" action="residents.php" style="display:flex;gap:8px;align-items:center;flex-wrap:nowrap;max-width:100%;" data-no-spinner>
            <label for="residentSearch" class="sr-only">Search residents</label>
            <div class="search-field" style="width:260px;max-width:100%;flex:1 1 auto;min-width:0;">
                <i data-lucide="search" class="search-icon"></i>
                <input type="text" id="residentSearch" name="search" class="search-input" placeholder="Search name or phone..." value="<?php echo htmlspecialchars($search); ?>">
            </div>
            <button type="submit" class="btn btn-secondary" style="flex-shrink:0;">Search</button>
            <?php if (!empty($search)): ?>
                <a href="residents.php" class="btn btn-secondary" style="flex-shrink:0;">Clear</a>
            <?php endif; ?>
        </form>
    </div>

    <?php if (empty($residents)): ?>
        <div style="padding:40px 24px;text-align:center;">
            <p style="font-size:15px;font-weight:700;color:var(--ink);margin:0 0 4px 0;">No residents found</p>
            <p style="font-size:14px;color:var(--muted);margin:0;">Try a different search or add a walk-in resident record.</p>
        </div>
    <?php else: ?>
        <table class="admin-table stack-mobile">
            <thead>
                <tr>
                    <th>Resident</th>
                    <th>Status & Email</th>
                    <th>Contact & Address</th>
                    <th>Valid ID</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($residents as $res): ?>
                    <?php
                    $dob = new DateTime($res['date_of_birth']);
                    $today = new DateTime();
                    $age = $dob->diff($today)->y;
                    $fullName = $res['last_name'] . ', ' . $res['first_name'] . (!empty($res['middle_name']) ? ' ' . $res['middle_name'] : '');
                    ?>
                    <tr>
                        <td data-label="Resident">
                            <div class="item-info">
                                <span class="item-name"><?php echo htmlspecialchars($fullName); ?></span>
                                <span class="item-subtext"><?php echo htmlspecialchars($res['gender']); ?> · <?php echo $age; ?> yrs old</span>
                            </div>
                        </td>
                        <td data-label="Status">
                            <?php if (!empty($res['username']) || !empty($res['email'])): ?>
                                <?php
                                $st = $res['account_status'] ?? 'Pending';
                                $chipCls = 'status-pending';
                                $stLabel = $st;
                                if ($st === 'Approved') $chipCls = 'status-approved';
                                elseif ($st === 'Rejected') { $chipCls = 'status-rejected'; $stLabel = 'Disapproved'; }
                                elseif ($st === 'Blocked') $chipCls = 'status-blocked';
                                ?>
                                <div class="item-info">
                                    <span><span class="status-chip <?php echo $chipCls; ?>"><?php echo htmlspecialchars($stLabel); ?></span></span>
                                    <span class="item-subtext"><?php echo htmlspecialchars($res['email'] ?? $res['username']); ?></span>
                                </div>
                            <?php else: ?>
                                <span class="status-chip status-returned">Walk-in record</span>
                            <?php endif; ?>
                        </td>
                        <td data-label="Contact">
                            <div class="item-info">
                                <span class="item-name"><?php echo htmlspecialchars($res['contact_number'] ?: 'No phone'); ?></span>
                                <span class="item-subtext" title="<?php echo htmlspecialchars($res['address']); ?>">
                                    <?php echo htmlspecialchars($res['address']); ?>
                                </span>
                            </div>
                        </td>
                        <td data-label="Valid ID">
                            <?php if (!empty($res['valid_id_path'])): ?>
                                <?php
                                $idUrl = (substr($res['valid_id_path'], -4) === '.enc')
                                    ? '../view_id.php?path=' . urlencode($res['valid_id_path'])
                                    : '../' . $res['valid_id_path'];
                                ?>
                                <button type="button" class="btn btn-secondary"
                                    data-view-id="<?php echo htmlspecialchars($idUrl); ?>"
                                    data-resident-name="<?php echo htmlspecialchars($fullName); ?>">
                                    <i data-lucide="file-text"></i>
                                    <span>View ID</span>
                                </button>
                            <?php else: ?>
                                <span style="font-size:13px;color:var(--muted);">No ID uploaded</span>
                            <?php endif; ?>
                        </td>
                        <td data-label="Actions">
                            <div class="kebab-wrapper">
                                <button type="button" class="btn-icon-only dropdown-trigger" aria-label="Actions for <?php echo htmlspecialchars($fullName); ?>" aria-haspopup="menu">
                                    <i data-lucide="more-vertical"></i>
                                </button>
                                <div class="dropdown-menu" role="menu">
                                    <?php if ((!empty($res['username']) || !empty($res['email'])) && ($res['account_status'] ?? '') === 'Pending'): ?>
                                        <form method="POST" action="residents.php" style="margin:0;">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="user_id" value="<?php echo (int)$res['user_account_id']; ?>">
                                            <input type="hidden" name="action" value="approve_account">
                                            <button type="submit" class="dropdown-item is-approve" role="menuitem"
                                                data-confirm="Approve this resident account and send an SMS confirmation?"
                                                data-confirm-title="Approve resident account"
                                                data-confirm-label="Approve"
                                                data-confirm-variant="primary">
                                                <i data-lucide="check-circle"></i>
                                                <span>Approve</span>
                                            </button>
                                        </form>
                                        <form method="POST" action="residents.php" style="margin:0;">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="user_id" value="<?php echo (int)$res['user_account_id']; ?>">
                                            <input type="hidden" name="action" value="reject_account">
                                            <button type="submit" class="dropdown-item is-danger" role="menuitem"
                                                data-confirm="Disapprove this resident registration and send an SMS notification?"
                                                data-confirm-title="Disapprove registration"
                                                data-confirm-label="Disapprove">
                                                <i data-lucide="x-circle"></i>
                                                <span>Disapprove</span>
                                            </button>
                                        </form>
                                        <div class="dropdown-divider"></div>
                                    <?php endif; ?>

                                    <form method="POST" action="residents.php" style="margin:0;">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="id" value="<?php echo (int)$res['id']; ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <button type="submit" class="dropdown-item is-danger" role="menuitem"
                                            data-confirm="Permanently delete this resident record, linked user account, and uploaded ID image?"
                                            data-confirm-title="Delete resident"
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
            </tbody>
        </table>
    <?php endif; ?>
</div>

<!-- Accessible ID Proof Viewer Modal -->
<div id="idProofModal" class="modal-backdrop" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="idProofTitle">
    <div class="modal-dialog modal-lg">
        <div class="modal-header">
            <div>
                <h2 class="modal-title" id="idProofTitle">Resident valid ID</h2>
                <div id="idProofResident" style="font-size:13px;color:var(--muted);margin-top:2px;">-</div>
            </div>
            <button type="button" class="btn-icon-only" data-modal-close aria-label="Close ID viewer">
                <i data-lucide="x"></i>
            </button>
        </div>
        <div class="modal-body" style="text-align:center;">
            <img id="idProofImg" src="" alt="Resident uploaded valid ID" style="max-width:100%;max-height:65vh;border-radius:10px;border:1px solid var(--border);object-fit:contain;">
        </div>
    </div>
</div>

<script>
    (function () {
        document.querySelectorAll('[data-view-id]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const src = btn.getAttribute('data-view-id');
                const name = btn.getAttribute('data-resident-name') || 'Resident';
                document.getElementById('idProofResident').textContent = name;
                document.getElementById('idProofImg').src = src;
                if (window.iReserveModal) {
                    window.iReserveModal.open('idProofModal', btn);
                }
            });
        });
    })();
</script>

<?php require_once '../includes/admin_footer.php'; ?>
