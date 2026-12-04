<?php
require_once '../includes/auth_admin.php';
require_permission('can_manage_requests');
require_once '../config/database.php';
require_once '../includes/csrf.php';

// Handle Repaired / Settle Action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $res_id = $_POST['reservation_id'];
    $action = $_POST['action'];

    // Fetch info first
    $stmt = $pdo->prepare("SELECT r.* FROM equipment_reservations r WHERE r.id = ?");
    $stmt->execute([$res_id]);
    $res = $stmt->fetch();

    if ($res) {
        if ($action === 'repaired' || $action === 'settled') {
            if ($action === 'repaired') {
                // Add back to total and available stock
                $pdo->prepare("UPDATE equipment SET total_stock = total_stock + ?, available_stock = available_stock + ? WHERE id = ?")
                    ->execute([$res['quantity'], $res['quantity'], $res['equipment_id']]);
                $_SESSION['success'] = "Equipment marked as repaired and returned to inventory.";
            } else {
                $_SESSION['success'] = "Damage record settled. Items removed from active damaged list.";
            }

            // Move to Returned status (archived) while keeping damage resolution history
            $resolutionLabel = ($action === 'repaired') ? 'Repaired' : 'Settled';
            $pdo->prepare("UPDATE equipment_reservations SET status = 'Returned', damage_resolution = ?, damaged_at = COALESCE(damaged_at, request_date), process_date = CURRENT_TIMESTAMP WHERE id = ?")
                ->execute([$resolutionLabel, $res_id]);

            // Reset warnings and Unblock account since they settled/repaired
            $pdo->prepare("UPDATE residents SET damage_warnings = 0 WHERE id = ?")->execute([$res['resident_id']]);
            $stmt = $pdo->prepare("SELECT user_id FROM residents WHERE id = ?");
            $stmt->execute([$res['resident_id']]);
            $uid = $stmt->fetchColumn();
            if ($uid) {
                $pdo->prepare("UPDATE users SET status = 'Approved' WHERE id = ? AND status = 'Blocked'")->execute([$uid]);
            }
        }
    }
    header("Location: equipment_damaged.php");
    exit;
}

// Handle Warning Action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['issue_warning'])) {
    $resident_id = $_POST['resident_id'];

    $stmt = $pdo->prepare("SELECT r.damage_warnings, r.contact_number, r.user_id FROM residents r WHERE r.id = ?");
    $stmt->execute([$resident_id]);
    $resident = $stmt->fetch();

    if ($resident) {
        $new_warnings = $resident['damage_warnings'] + 1;
        $pdo->prepare("UPDATE residents SET damage_warnings = ? WHERE id = ?")->execute([$new_warnings, $resident_id]);

        if ($new_warnings >= 2) {
            $pdo->prepare("UPDATE users SET status = 'Blocked' WHERE id = ?")->execute([$resident['user_id']]);
            $msg = "iReserve URGENT: Your account has been BLOCKED due to multiple unresolved damage reports. Please visit the office.";
        } else {
            $msg = "iReserve WARNING: You have received a formal warning regarding damaged equipment. Please fix or replace the items to avoid account suspension.";
        }

        if (!empty($resident['contact_number'])) {
            require_once '../includes/sms_helper.php';
            send_sms($resident['contact_number'], $msg);
        }
        $_SESSION['success'] = "Warning issued to resident. " . ($new_warnings >= 2 ? "Account blocked." : "");
    }
    header("Location: equipment_damaged.php");
    exit;
}

// Handle Manual Damage Logging
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['log_damage'])) {
    $resident_id = $_POST['resident_id'];
    $equipment_id = $_POST['equipment_id'];
    $quantity = $_POST['quantity'];

    $eqStmt = $pdo->prepare("SELECT available_stock, total_stock FROM equipment WHERE id = ?");
    $eqStmt->execute([$equipment_id]);
    $eq = $eqStmt->fetch();

    if ($eq && $eq['available_stock'] >= $quantity) {
        $pdo->beginTransaction();
        try {
            $pdo->prepare("UPDATE equipment SET available_stock = available_stock - ?, total_stock = total_stock - ? WHERE id = ?")
                ->execute([$quantity, $quantity, $equipment_id]);

            $ins = $pdo->prepare("INSERT INTO equipment_reservations (resident_id, equipment_id, quantity, status, damage_resolution, damaged_at, process_date, request_date) VALUES (?, ?, ?, 'Damaged', 'Active', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)");
            $ins->execute([$resident_id, $equipment_id, $quantity]);

            $pdo->commit();
            $_SESSION['success'] = "Manual damage record created and stock updated.";
        } catch (Exception $e) {
            $pdo->rollBack();
            $_SESSION['error'] = "Error logging damage.";
        }
    } else {
        $_SESSION['error'] = "Insufficient available stock.";
    }
    header("Location: equipment_damaged.php");
    exit;
}

// Fetch Damaged items
$stmt = $pdo->prepare("
    SELECT r.*, e.name as equipment_name, res.first_name, res.last_name, res.contact_number, res.damage_warnings
    FROM equipment_reservations r
    JOIN equipment e ON r.equipment_id = e.id
    JOIN residents res ON r.resident_id = res.id
    WHERE r.status = 'Damaged'
    ORDER BY r.process_date DESC
");
$stmt->execute();
$damaged = $stmt->fetchAll();

// Fetch Residents and Equipment for Manual Logging
$allResidents = $pdo->query("SELECT id, first_name, last_name FROM residents ORDER BY last_name, first_name")->fetchAll();
$allEquipment = $pdo->query("SELECT id, name, available_stock FROM equipment WHERE available_stock > 0 ORDER BY name")->fetchAll();

$header_action_html = '<button type="button" class="btn btn-primary" data-modal-open="damageModal"><i data-lucide="plus"></i><span>Log new damage</span></button>';
require_once '../includes/admin_header.php';
?>

<div class="warning-banner" role="note">
    <i data-lucide="alert-triangle"></i>
    <span>Two warnings automatically block a resident from making requests and send an SMS.</span>
</div>

<?php if (empty($damaged)): ?>
    <div class="empty-state">
        <div class="empty-state-icon"><i data-lucide="shield-check"></i></div>
        <h2 class="empty-state-title">No active damage reports</h2>
        <p class="empty-state-copy">All returned equipment is in good condition. Use "Log new damage" if an item needs repair or replacement.</p>
    </div>
<?php else: ?>
    <div class="table-card">
        <div class="table-header">
            <span style="font-size:13px;color:var(--muted);font-weight:600;"><?php echo count($damaged); ?> active damage case<?php echo count($damaged) === 1 ? '' : 's'; ?></span>
            <div>
                <label for="damagedSearch" class="sr-only">Search damaged equipment</label>
                <div class="search-field" style="max-width:320px;">
                    <i data-lucide="search" class="search-icon"></i>
                    <input type="text" id="damagedSearch" class="search-input" placeholder="Search resident, phone, or item...">
                </div>
            </div>
        </div>

        <table class="admin-table stack-mobile">
            <thead>
                <tr>
                    <th>Item</th>
                    <th>Resident</th>
                    <th>Qty</th>
                    <th>Warnings</th>
                    <th>Resolve</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($damaged as $dmg): ?>
                    <?php
                    $warnings = (int)$dmg['damage_warnings'];
                    $warnText = $warnings >= 2 ? 'blocked' : ($warnings === 1 ? 'warning' : '');
                    $searchIndex = strtolower(trim(
                        $dmg['first_name'] . ' ' . $dmg['last_name'] . ' ' .
                        $dmg['last_name'] . ', ' . $dmg['first_name'] . ' ' .
                        ($dmg['contact_number'] ?: '') . ' ' .
                        $dmg['equipment_name'] . ' ' .
                        $warnText
                    ));
                    ?>
                    <tr data-damage-row data-search="<?php echo htmlspecialchars($searchIndex); ?>">
                        <td data-label="Item">
                            <div class="item-info">
                                <span class="item-name"><?php echo htmlspecialchars($dmg['equipment_name']); ?></span>
                                <span class="item-subtext"><?php echo date('M d, Y · h:i A', strtotime($dmg['process_date'])); ?></span>
                            </div>
                        </td>
                        <td data-label="Resident">
                            <div class="item-info">
                                <span class="item-name"><?php echo htmlspecialchars($dmg['first_name'] . ' ' . $dmg['last_name']); ?></span>
                                <span class="item-subtext"><?php echo htmlspecialchars($dmg['contact_number'] ?: 'No phone'); ?></span>
                            </div>
                        </td>
                        <td data-label="Qty">
                            <strong><?php echo (int)$dmg['quantity']; ?></strong>
                        </td>
                        <td data-label="Warnings">
                            <?php if ($warnings >= 2): ?>
                                <span class="status-chip status-blocked">2 of 2, BLOCKED</span>
                            <?php elseif ($warnings === 1): ?>
                                <span class="status-chip status-pending">1 of 2 warnings</span>
                            <?php else: ?>
                                <span class="status-chip status-returned">0 of 2 warnings</span>
                            <?php endif; ?>
                        </td>
                        <td data-label="Resolve">
                            <div class="action-btns">
                                <form method="POST" style="margin:0;">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="reservation_id" value="<?php echo (int)$dmg['id']; ?>">
                                    <input type="hidden" name="action" value="repaired">
                                    <button type="submit" class="btn btn-secondary"
                                        data-confirm="Mark this item as repaired, restore stock, and clear warnings for this resident?"
                                        data-confirm-title="Mark as repaired"
                                        data-confirm-label="Mark repaired"
                                        data-confirm-variant="primary">Repaired</button>
                                </form>

                                <form method="POST" style="margin:0;">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="reservation_id" value="<?php echo (int)$dmg['id']; ?>">
                                    <input type="hidden" name="action" value="settled">
                                    <button type="submit" class="btn btn-secondary"
                                        data-confirm="Archive this damage record as settled without restoring stock, and clear warnings?"
                                        data-confirm-title="Settle damage record"
                                        data-confirm-label="Settle record"
                                        data-confirm-variant="primary">Settled</button>
                                </form>

                                <?php if ($warnings >= 2): ?>
                                    <button type="button" class="btn btn-secondary" disabled title="Resolve via Repaired or Settled to reset warnings and unblock this resident.">Unblock</button>
                                <?php else: ?>
                                    <form method="POST" style="margin:0;">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="resident_id" value="<?php echo (int)$dmg['resident_id']; ?>">
                                        <button type="submit" name="issue_warning" class="btn btn-destructive"
                                            data-confirm="Issue a formal damage warning to this resident? Reaching 2 warnings will block their account and send an SMS."
                                            data-confirm-title="Issue warning"
                                            data-confirm-label="Issue warning">Issue warning</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <tr id="damagedSearchEmpty" style="display:none;">
                    <td colspan="5" style="text-align:center;padding:32px 16px;color:var(--muted);">No matching damage records found.</td>
                </tr>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<p class="table-footnote">Repaired restores stock. Settled archives the case without restoring stock.</p>

<!-- Accessible Modal for Manual Damage Logging -->
<div id="damageModal" class="modal-backdrop" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="damageModalTitle">
    <div class="modal-dialog">
        <div class="modal-header">
            <h2 class="modal-title" id="damageModalTitle">Log new damage</h2>
            <button type="button" class="btn-icon-only" data-modal-close aria-label="Close damage log dialog">
                <i data-lucide="x"></i>
            </button>
        </div>

        <form method="POST">
            <?php echo csrf_field(); ?>
            <div class="modal-body">
                <div class="form-group">
                    <label class="form-label" for="dmgResident">Responsible resident</label>
                    <select id="dmgResident" name="resident_id" class="form-control" required>
                        <option value="">Select resident...</option>
                        <?php foreach ($allResidents as $r): ?>
                            <option value="<?php echo (int)$r['id']; ?>"><?php echo htmlspecialchars($r['last_name'] . ', ' . $r['first_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label" for="dmgEquipment">Damaged item</label>
                    <select id="dmgEquipment" name="equipment_id" class="form-control" required>
                        <option value="">Select equipment...</option>
                        <?php foreach ($allEquipment as $e): ?>
                            <option value="<?php echo (int)$e['id']; ?>"><?php echo htmlspecialchars($e['name']); ?> (Available: <?php echo (int)$e['available_stock']; ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label" for="dmgQuantity">Quantity</label>
                    <input type="number" id="dmgQuantity" name="quantity" class="form-control" value="1" min="1" required>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close>Cancel</button>
                <button type="submit" name="log_damage" class="btn btn-primary">Log damage & update stock</button>
            </div>
        </form>
    </div>
</div>

<script>
    (function () {
        const searchInput = document.getElementById('damagedSearch');
        const emptyRow = document.getElementById('damagedSearchEmpty');
        const rows = document.querySelectorAll('tbody tr[data-damage-row]');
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
