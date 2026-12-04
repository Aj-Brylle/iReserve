<?php
require_once '../includes/auth_admin.php';
require_permission('can_manage_requests');
require_once '../config/database.php';
require_once __DIR__ . '/../includes/sms_helper.php';
require_once __DIR__ . '/../includes/audit.php';
require_once __DIR__ . '/../includes/csrf.php';
csrf_verify();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['report_specific_damage']) && is_array($_POST['damaged_qty'] ?? null)) {
        $damaged_map = $_POST['damaged_qty'];
        $total_requested_damage = 0;
        foreach ($damaged_map as $qty_val) {
            $total_requested_damage += max(0, (int)$qty_val);
        }

        if ($total_requested_damage <= 0) {
            $_SESSION['error'] = "Please enter at least 1 damaged unit.";
            header("Location: equipment_requests.php");
            exit;
        }

        try {
            $pdo->beginTransaction();
            $total_damaged_units = 0;
            $total_returned_units = 0;
            $damaged_summary = [];
            $contact_number = null;
            $first_req_id = null;

            foreach ($damaged_map as $req_id_raw => $raw_dmg_qty) {
                $req_id = (int)$req_id_raw;
                if ($req_id <= 0) continue;

                $stmt = $pdo->prepare("
                    SELECT r.*, e.name as equipment_name, res.contact_number
                    FROM equipment_reservations r
                    JOIN equipment e ON r.equipment_id = e.id
                    JOIN residents res ON r.resident_id = res.id
                    WHERE r.id = ? AND r.status = 'Borrowed'
                    FOR UPDATE
                ");
                $stmt->execute([$req_id]);
                $row = $stmt->fetch();
                if (!$row) continue;

                if ($first_req_id === null) {
                    $first_req_id = $req_id;
                }
                if (empty($contact_number) && !empty($row['contact_number'])) {
                    $contact_number = $row['contact_number'];
                }

                $borrowed_qty = (int)$row['quantity'];
                $dmg_qty = max(0, min($borrowed_qty, (int)$raw_dmg_qty));
                $good_qty = $borrowed_qty - $dmg_qty;

                if ($dmg_qty === 0) {
                    $pdo->prepare("UPDATE equipment_reservations SET status = 'Returned', process_date = CURRENT_TIMESTAMP WHERE id = ?")
                        ->execute([$req_id]);
                    $pdo->prepare("UPDATE equipment SET available_stock = available_stock + ? WHERE id = ?")
                        ->execute([$borrowed_qty, $row['equipment_id']]);
                    $total_returned_units += $borrowed_qty;
                    audit_log('reservation_status_change', "id=$req_id status=Returned (no damage)", null, 'Admin');
                } elseif ($dmg_qty === $borrowed_qty) {
                    $pdo->prepare("UPDATE equipment_reservations SET status = 'Damaged', damage_resolution = 'Active', damaged_at = CURRENT_TIMESTAMP, process_date = CURRENT_TIMESTAMP WHERE id = ?")
                        ->execute([$req_id]);
                    $pdo->prepare("UPDATE equipment SET total_stock = total_stock - ? WHERE id = ?")
                        ->execute([$dmg_qty, $row['equipment_id']]);
                    $total_damaged_units += $dmg_qty;
                    $damaged_summary[] = $row['equipment_name'] . " (x$dmg_qty)";
                    audit_log('reservation_status_change', "id=$req_id status=Damaged qty=$dmg_qty", null, 'Admin');
                } else {
                    $pdo->prepare("UPDATE equipment_reservations SET quantity = ?, status = 'Returned', process_date = CURRENT_TIMESTAMP WHERE id = ?")
                        ->execute([$good_qty, $req_id]);

                    $insStmt = $pdo->prepare("
                        INSERT INTO equipment_reservations
                            (resident_id, equipment_id, quantity, claimant_name, claimant_valid_id_path, status, damage_resolution, damaged_at, request_date, borrow_date, return_date, process_date)
                        VALUES (?, ?, ?, ?, ?, 'Damaged', 'Active', CURRENT_TIMESTAMP, ?, ?, ?, CURRENT_TIMESTAMP)
                    ");
                    $insStmt->execute([
                        $row['resident_id'],
                        $row['equipment_id'],
                        $dmg_qty,
                        $row['claimant_name'],
                        $row['claimant_valid_id_path'] ?? null,
                        $row['request_date'],
                        $row['borrow_date'],
                        $row['return_date']
                    ]);

                    $pdo->prepare("UPDATE equipment SET available_stock = available_stock + ?, total_stock = total_stock - ? WHERE id = ?")
                        ->execute([$good_qty, $dmg_qty, $row['equipment_id']]);

                    $total_returned_units += $good_qty;
                    $total_damaged_units += $dmg_qty;
                    $damaged_summary[] = $row['equipment_name'] . " (x$dmg_qty)";
                    audit_log('reservation_partial_damage', "id=$req_id returned=$good_qty damaged=$dmg_qty", null, 'Admin');
                }
            }

            if ($total_damaged_units === 0) {
                $pdo->rollBack();
                $_SESSION['error'] = "No damaged units were specified.";
            } else {
                $pdo->commit();
                if (!empty($contact_number) && $first_req_id !== null) {
                    $items_text = implode(', ', $damaged_summary);
                    $msg = "iReserve URGENT [#$first_req_id]: Damaged items reported ($items_text). Please visit the office to discuss repair/replacement fees.";
                    send_sms($contact_number, $msg);
                }
                $_SESSION['success'] = "Damage reported: $total_damaged_units unit(s) marked Damaged, $total_returned_units unit(s) returned to available stock.";
            }
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $_SESSION['error'] = "Failed to record damage report: " . $e->getMessage();
        }
        header("Location: equipment_requests.php");
        exit;
    }

    $req_ids_raw = $_POST['reservation_id'];
    $req_ids = explode(',', $req_ids_raw);
    $new_status = $_POST['status'];

    $sms_sent = false;
    foreach ($req_ids as $req_id) {
        $req_id = trim($req_id);
        if (empty($req_id)) continue;

        // Fetch current info to check rules
        $stmt = $pdo->prepare("
            SELECT r.status, r.equipment_id, r.quantity, res.contact_number, r.borrow_date, r.return_date 
            FROM equipment_reservations r 
            JOIN residents res ON r.resident_id = res.id 
            WHERE r.id = ?
        ");
        $stmt->execute([$req_id]);
        $res = $stmt->fetch();

        if ($res) {
            $allowed = ['Pending', 'Approved', 'Borrowed', 'Returned', 'Rejected', 'Damaged'];
            if (in_array($new_status, $allowed) && $new_status !== $res['status']) {

                if ($res['status'] === 'Returned' || $res['status'] === 'Rejected') {
                    // Skip
                } else {
                    // Update Status
                    if ($new_status === 'Damaged') {
                        $pdo->prepare("UPDATE equipment_reservations SET status = ?, damage_resolution = 'Active', damaged_at = CURRENT_TIMESTAMP, process_date = CURRENT_TIMESTAMP WHERE id = ?")->execute([$new_status, $req_id]);
                    } else {
                        $pdo->prepare("UPDATE equipment_reservations SET status = ?, process_date = CURRENT_TIMESTAMP WHERE id = ?")->execute([$new_status, $req_id]);
                    }
                    audit_log('reservation_status_change', "id=$req_id status=$new_status", null, 'Admin');

                    // Logic for stock:
                    // If moving TO Rejected or Returned, add back stock
                    if ($new_status === 'Rejected' || $new_status === 'Returned') {
                        $pdo->prepare("UPDATE equipment SET available_stock = available_stock + ? WHERE id = ?")->execute([$res['quantity'], $res['equipment_id']]);
                    } elseif ($new_status === 'Damaged') {
                        // Total stock is Reduced because the item is no longer in service
                        $pdo->prepare("UPDATE equipment SET total_stock = total_stock - ? WHERE id = ?")->execute([$res['quantity'], $res['equipment_id']]);
                    }

                    // Send SMS notification if reservation approved (ONLY ONCE per batch)
                    if (!$sms_sent && !empty($res['contact_number'])) {
                        if ($new_status === 'Approved') {
                            $approver_name = 'Administrator';
                            if (is_staff() && !empty($_SESSION['staff_name'])) {
                                $approver_name = trim((string)$_SESSION['staff_name']);
                            } elseif (!empty($_SESSION['admin_id'])) {
                                $aStmt = $pdo->prepare('SELECT name FROM admins WHERE id = ? LIMIT 1');
                                $aStmt->execute([(int)$_SESSION['admin_id']]);
                                $aName = $aStmt->fetchColumn();
                                if ($aName) {
                                    $approver_name = trim((string)$aName);
                                }
                            }
                            $b_date = $res['borrow_date'] ? date('M d h:i A', strtotime($res['borrow_date'])) : 'n/a';
                            $r_date = $res['return_date'] ? date('M d h:i A', strtotime($res['return_date'])) : 'n/a';
                            $msg = "iReserve [#$req_id]: Your request is APPROVED by $approver_name. Pick-up: $b_date. Return: $r_date. Please visit the office to claim.";
                            $sms_sent = send_sms($res['contact_number'], $msg);
                        } elseif ($new_status === 'Borrowed') {
                            $r_date = $res['return_date'] ? date('M d, h:i A', strtotime($res['return_date'])) : 'n/a';
                            $msg = "iReserve [#$req_id]: Equipment RELEASED. Expected return: $r_date. Please keep items secure.";
                            $sms_sent = send_sms($res['contact_number'], $msg);
                        } elseif ($new_status === 'Returned') {
                            $msg = "iReserve [#$req_id]: Equipment RETURNED successfully. Thank you for your cooperation.";
                            $sms_sent = send_sms($res['contact_number'], $msg);
                        } elseif ($new_status === 'Rejected') {
                            $msg = "iReserve [#$req_id]: Your reservation request was DISAPPROVED. Please check the portal or contact the barangay office.";
                            $sms_sent = send_sms($res['contact_number'], $msg);
                        } elseif ($new_status === 'Damaged') {
                            $msg = "iReserve URGENT [#$req_id]: Equipment returned with DAMAGE. Please visit the office to discuss repair/replacement fees.";
                            $sms_sent = send_sms($res['contact_number'], $msg);
                        }
                    }
                }
            }
        }
    }
    $_SESSION['success'] = "Reservation(s) updated to " . $new_status;
    header("Location: equipment_requests.php");
    exit;
}

$status_filter = $_GET['status'] ?? 'All';
$where = "WHERE r.status IN ('Pending', 'Approved', 'Borrowed')";
$params = [];

if ($status_filter !== 'All' && in_array($status_filter, ['Pending', 'Approved', 'Borrowed'])) {
    $where = "WHERE r.status = ?";
    $params[] = $status_filter;
}

$stmt = $pdo->prepare("
    SELECT 
        GROUP_CONCAT(r.id) as reservation_ids,
        GROUP_CONCAT(CONCAT(e.name, ' (x', r.quantity, ')')) as equipment_items,
        GROUP_CONCAT(CONCAT(r.id, '::', r.quantity, '::', e.name) SEPARATOR '||') as item_rows,
        res.first_name, res.last_name, r.request_date, r.borrow_date, r.return_date, r.status, r.claimant_name,
        MAX(r.claimant_valid_id_path) as claimant_valid_id_path
    FROM equipment_reservations r 
    JOIN equipment e ON r.equipment_id = e.id 
    JOIN residents res ON r.resident_id = res.id
    $where 
    GROUP BY r.resident_id, r.request_date, r.status, r.claimant_name
    ORDER BY r.request_date DESC
");
$stmt->execute($params);
$reservations = $stmt->fetchAll();

function admin_req_chip($status) {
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

require_once '../includes/admin_header.php';
?>

<div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
    <div class="tab-row" role="tablist" aria-label="Filter active requests">
        <a href="equipment_requests.php?status=All" class="tab-btn <?php echo $status_filter === 'All' ? 'is-active' : ''; ?>">All active</a>
        <a href="equipment_requests.php?status=Pending" class="tab-btn <?php echo $status_filter === 'Pending' ? 'is-active' : ''; ?>">Pending</a>
        <a href="equipment_requests.php?status=Approved" class="tab-btn <?php echo $status_filter === 'Approved' ? 'is-active' : ''; ?>">Approved</a>
        <a href="equipment_requests.php?status=Borrowed" class="tab-btn <?php echo $status_filter === 'Borrowed' ? 'is-active' : ''; ?>">Borrowed</a>
    </div>

    <div>
        <label for="requestsSearch" class="sr-only">Search active requests</label>
        <div class="search-field" style="max-width:320px;">
            <i data-lucide="search" class="search-icon"></i>
            <input type="text" id="requestsSearch" class="search-input" placeholder="Search resident, claimant, or item..." value="<?php echo htmlspecialchars($_GET['search'] ?? ''); ?>">
        </div>
    </div>
</div>

<?php if (empty($reservations)): ?>
    <div class="empty-state">
        <div class="empty-state-icon"><i data-lucide="clipboard-list"></i></div>
        <h2 class="empty-state-title">No active equipment requests</h2>
        <p class="empty-state-copy">New resident reservation requests for this filter will appear here for approval.</p>
        <?php if ($status_filter !== 'All'): ?>
            <a href="equipment_requests.php?status=All" class="btn btn-secondary">Show all active</a>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="table-card">
        <table class="admin-table stack-mobile">
            <thead>
                <tr>
                    <th>Resident</th>
                    <th>Items</th>
                    <th>Requested</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($reservations as $req): ?>
                    <?php
                    [$chipClass, $chipLabel] = admin_req_chip($req['status']);
                    $claimantIdPath = $req['claimant_valid_id_path'] ?? '';
                    $claimantIdUrl = '';
                    if (!empty($claimantIdPath)) {
                        $claimantIdUrl = (substr($claimantIdPath, -4) === '.enc')
                            ? '../view_id.php?path=' . urlencode($claimantIdPath)
                            : '../' . $claimantIdPath;
                    }
                    $structured_items = [];
                    if (!empty($req['item_rows'])) {
                        foreach (explode('||', $req['item_rows']) as $raw_part) {
                            $parts = explode('::', $raw_part, 3);
                            if (count($parts) === 3) {
                                $structured_items[] = [
                                    'id' => (int)$parts[0],
                                    'qty' => (int)$parts[1],
                                    'name' => $parts[2]
                                ];
                            }
                        }
                    }
                    $damagePayload = [
                        'resident' => $req['last_name'] . ', ' . $req['first_name'],
                        'items' => $structured_items
                    ];
                    $payload = [
                        'id' => $req['reservation_ids'],
                        'resident' => $req['last_name'] . ', ' . $req['first_name'],
                        'claimant' => $req['claimant_name'] ?: 'Self',
                        'claimant_id_url' => $claimantIdUrl,
                        'date' => date('M d, Y h:i A', strtotime($req['request_date'])),
                        'borrow' => $req['borrow_date'] ? date('M d, Y h:i A', strtotime($req['borrow_date'])) : 'Not set',
                        'return' => $req['return_date'] ? date('M d, Y h:i A', strtotime($req['return_date'])) : 'Not set',
                        'items' => explode(',', $req['equipment_items']),
                        'status' => $req['status']
                    ];
                    $searchIndex = strtolower(trim(
                        $req['first_name'] . ' ' . $req['last_name'] . ' ' .
                        $req['last_name'] . ', ' . $req['first_name'] . ' ' .
                        ($req['claimant_name'] ?: 'Self') . ' ' .
                        $req['equipment_items'] . ' ' .
                        $req['status']
                    ));
                    ?>
                    <tr class="is-clickable" data-search="<?php echo htmlspecialchars($searchIndex); ?>" data-receipt="<?php echo htmlspecialchars(json_encode($payload)); ?>">
                        <td data-label="Resident">
                            <div class="item-info">
                                <span class="item-name"><?php echo htmlspecialchars($req['last_name'] . ', ' . $req['first_name']); ?></span>
                                <span class="item-subtext">
                                    Claimant: <?php echo htmlspecialchars($req['claimant_name'] ?: 'Self'); ?>
                                    <?php if ($claimantIdUrl !== ''): ?>
                                        · <strong style="color:var(--green);">Representative ID attached</strong>
                                    <?php endif; ?>
                                </span>
                            </div>
                        </td>
                        <td data-label="Items">
                            <span><?php echo htmlspecialchars(str_replace(',', ', ', $req['equipment_items'])); ?></span>
                        </td>
                        <td data-label="Requested">
                            <div class="item-info">
                                <span class="item-name"><?php echo date('M d, Y', strtotime($req['request_date'])); ?></span>
                                <span class="item-subtext"><?php echo date('h:i A', strtotime($req['request_date'])); ?></span>
                            </div>
                        </td>
                        <td data-label="Status">
                            <span class="status-chip <?php echo $chipClass; ?>"><?php echo htmlspecialchars($chipLabel); ?></span>
                        </td>
                        <td data-label="Actions" onclick="event.stopPropagation();">
                            <form method="POST" action="equipment_requests.php" class="action-btns" style="margin:0;">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="reservation_id" value="<?php echo htmlspecialchars($req['reservation_ids']); ?>">

                                <?php if ($req['status'] === 'Pending'): ?>
                                    <button type="submit" name="status" value="Approved" class="btn btn-primary">Approve</button>
                                    <button type="submit" name="status" value="Rejected" class="btn btn-destructive"
                                        data-confirm="Reject this reservation request and restore the held stock?"
                                        data-confirm-title="Reject reservation"
                                        data-confirm-label="Reject">Reject</button>
                                <?php elseif ($req['status'] === 'Approved'): ?>
                                    <button type="submit" name="status" value="Borrowed" class="btn btn-primary">Release</button>
                                    <button type="submit" name="status" value="Rejected" class="btn btn-destructive"
                                        data-confirm="Cancel this approved reservation and return items to available stock?"
                                        data-confirm-title="Cancel reservation"
                                        data-confirm-label="Cancel reservation">Cancel</button>
                                <?php elseif ($req['status'] === 'Borrowed'): ?>
                                    <button type="submit" name="status" value="Returned" class="btn btn-primary">Mark returned</button>
                                    <button type="button" class="btn btn-destructive"
                                        data-open-damage-modal
                                        data-damage-payload="<?php echo htmlspecialchars(json_encode($damagePayload)); ?>">Report damaged</button>
                                <?php endif; ?>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <tr id="requestsSearchEmpty" style="display:none;">
                    <td colspan="5" style="text-align:center;padding:32px 16px;color:var(--muted);">No matching requests found.</td>
                </tr>
            </tbody>
        </table>
    </div>
    <p class="table-footnote">Returning an item adds it back to available stock.</p>
<?php endif; ?>

<!-- Accessible Specific Damage Modal -->
<div id="reportDamageModal" class="modal-backdrop" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="reportDamageTitle">
    <div class="modal-dialog">
        <div class="modal-header">
            <div>
                <h2 class="modal-title" id="reportDamageTitle">Report specific damaged items</h2>
                <div id="reportDamageResident" style="font-size:13px;color:var(--muted);margin-top:2px;">-</div>
            </div>
            <button type="button" class="btn-icon-only" data-modal-close aria-label="Close report damage dialog">
                <i data-lucide="x"></i>
            </button>
        </div>

        <form method="POST" action="equipment_requests.php" id="reportDamageForm">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="report_specific_damage" value="1">

            <div class="modal-body">
                <p style="font-size:13px;color:var(--muted);margin:0 0 14px 0;line-height:1.5;">
                    Enter how many units of each item were damaged. All remaining units will be marked <strong>Returned</strong> and added back to available stock.
                </p>

                <div id="damageModalError" class="danger-banner" style="display:none;margin-bottom:12px;" role="alert">
                    <i data-lucide="alert-circle"></i>
                    <span>Please enter at least 1 damaged unit.</span>
                </div>

                <div id="damageItemsContainer" style="display:flex;flex-direction:column;gap:12px;"></div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close>Cancel</button>
                <button type="submit" class="btn btn-destructive">Confirm damage report</button>
            </div>
        </form>
    </div>
</div>

<!-- Accessible Receipt Modal -->
<div id="receiptModal" class="modal-backdrop" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="receiptTitle">
    <div class="modal-dialog">
        <div class="modal-header">
            <div>
                <h2 class="modal-title" id="receiptTitle">Reservation receipt</h2>
                <div id="receiptId" style="font-size:12px;color:var(--muted);margin-top:2px;">ID: #0000</div>
            </div>
            <button type="button" class="btn-icon-only" data-modal-close aria-label="Close receipt dialog">
                <i data-lucide="x"></i>
            </button>
        </div>

        <div class="modal-body">
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:16px;padding:12px;background:var(--bg);border:1px solid var(--border);border-radius:10px;">
                <div>
                    <div style="font-size:11px;font-weight:700;text-transform:uppercase;color:var(--muted);">Resident</div>
                    <div id="receiptResident" style="font-size:14px;font-weight:600;color:var(--ink);">-</div>
                </div>
                <div>
                    <div style="font-size:11px;font-weight:700;text-transform:uppercase;color:var(--muted);">Claimant</div>
                    <div id="receiptClaimant" style="font-size:14px;font-weight:600;color:var(--ink);">-</div>
                </div>
                <div>
                    <div style="font-size:11px;font-weight:700;text-transform:uppercase;color:var(--muted);">Pick-up date</div>
                    <div id="receiptBorrow" style="font-size:13px;font-weight:600;color:var(--ink);">-</div>
                </div>
                <div>
                    <div style="font-size:11px;font-weight:700;text-transform:uppercase;color:var(--muted);">Return date</div>
                    <div id="receiptReturn" style="font-size:13px;font-weight:600;color:var(--ink);">-</div>
                </div>
                <div style="grid-column:1/-1;">
                    <div style="font-size:11px;font-weight:700;text-transform:uppercase;color:var(--muted);">Requested on</div>
                    <div id="receiptDate" style="font-size:13px;color:var(--ink);">-</div>
                </div>
            </div>

            <div id="receiptClaimantIdSection" style="display:none;margin-bottom:16px;padding:12px;background:var(--bg);border:1px solid var(--border);border-radius:10px;">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:8px;">
                    <span style="font-size:11px;font-weight:700;text-transform:uppercase;color:var(--muted);">Claimant valid ID</span>
                    <a id="receiptClaimantIdLink" href="#" target="_blank" rel="noopener" style="font-size:12px;font-weight:600;">Open full ID</a>
                </div>
                <img id="receiptClaimantIdImg" src="" alt="Representative claimant valid ID" style="width:100%;max-height:180px;object-fit:contain;border-radius:8px;border:1px solid var(--border);background:var(--surface);">
            </div>

            <div style="border-top:1px solid var(--border);border-bottom:1px solid var(--border);padding:12px 0;margin-bottom:12px;">
                <div id="receiptItemsList" style="display:flex;flex-direction:column;gap:8px;"></div>
            </div>

            <div style="display:flex;justify-content:space-between;align-items:center;">
                <span id="receiptStatus" class="status-chip">-</span>
                <span style="font-size:13px;color:var(--muted);">Items: <strong id="receiptCount">0</strong></span>
            </div>
        </div>

        <div class="modal-footer">
            <button type="button" class="btn btn-secondary btn-full" data-modal-close>Close</button>
        </div>
    </div>
</div>

<script>
    (function () {
        const chipMap = {
            Pending: ['status-pending', 'Pending'],
            Approved: ['status-approved', 'Approved'],
            Borrowed: ['status-borrowed', 'Borrowed'],
            Returned: ['status-returned', 'Returned'],
            Rejected: ['status-rejected', 'Rejected'],
            Cancelled: ['status-cancelled', 'Cancelled'],
            Damaged: ['status-damaged', 'Damaged']
        };

        document.querySelectorAll('tr[data-receipt]').forEach(function (row) {
            row.addEventListener('click', function (e) {
                if (e.target.closest('button, form, a, input, select')) return;
                const data = JSON.parse(row.getAttribute('data-receipt'));

                document.getElementById('receiptId').textContent = 'ID: #' + data.id.split(',')[0];
                document.getElementById('receiptResident').textContent = data.resident;
                document.getElementById('receiptClaimant').textContent = data.claimant;
                document.getElementById('receiptDate').textContent = data.date;
                document.getElementById('receiptBorrow').textContent = data.borrow;
                document.getElementById('receiptReturn').textContent = data.return;

                const idSection = document.getElementById('receiptClaimantIdSection');
                const idImg = document.getElementById('receiptClaimantIdImg');
                const idLink = document.getElementById('receiptClaimantIdLink');
                if (data.claimant_id_url) {
                    idImg.src = data.claimant_id_url;
                    idLink.href = data.claimant_id_url;
                    idSection.style.display = 'block';
                } else {
                    idImg.removeAttribute('src');
                    idSection.style.display = 'none';
                }

                const list = document.getElementById('receiptItemsList');
                list.innerHTML = '';
                data.items.forEach(function (item) {
                    const div = document.createElement('div');
                    div.style.display = 'flex';
                    div.style.justifyContent = 'space-between';
                    div.style.fontSize = '14px';

                    const match = item.trim().match(/(.*)\s\(x(\d+)\)/);
                    const left = document.createElement('span');
                    left.textContent = match ? match[1] : item.trim();
                    const right = document.createElement('strong');
                    right.textContent = match ? 'x' + match[2] : '';

                    div.appendChild(left);
                    div.appendChild(right);
                    list.appendChild(div);
                });

                document.getElementById('receiptCount').textContent = data.items.length;

                const meta = chipMap[data.status] || ['status-pending', data.status];
                const statusEl = document.getElementById('receiptStatus');
                statusEl.className = 'status-chip ' + meta[0];
                statusEl.textContent = meta[1];

                if (window.iReserveModal) {
                    window.iReserveModal.open('receiptModal', row);
                }
            });
        });

        const dmgContainer = document.getElementById('damageItemsContainer');
        const dmgResidentEl = document.getElementById('reportDamageResident');
        const dmgForm = document.getElementById('reportDamageForm');
        const dmgError = document.getElementById('damageModalError');

        document.querySelectorAll('[data-open-damage-modal]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const payload = JSON.parse(btn.getAttribute('data-damage-payload'));
                dmgResidentEl.textContent = payload.resident || 'Resident';
                dmgContainer.innerHTML = '';
                if (dmgError) dmgError.style.display = 'none';

                (payload.items || []).forEach(function (item) {
                    const rowCard = document.createElement('div');
                    rowCard.style.padding = '12px';
                    rowCard.style.background = 'var(--bg)';
                    rowCard.style.border = '1px solid var(--border)';
                    rowCard.style.borderRadius = '10px';
                    rowCard.style.display = 'flex';
                    rowCard.style.justifyContent = 'space-between';
                    rowCard.style.alignItems = 'center';
                    rowCard.style.gap = '12px';

                    const info = document.createElement('div');
                    const title = document.createElement('div');
                    title.style.fontWeight = '600';
                    title.style.fontSize = '14px';
                    title.style.color = 'var(--ink)';
                    title.textContent = item.name;

                    const sub = document.createElement('div');
                    sub.style.fontSize = '12px';
                    sub.style.color = 'var(--muted)';
                    sub.style.marginTop = '2px';
                    sub.textContent = 'Borrowed: ' + item.qty + ' · Returning good: ' + item.qty;

                    info.appendChild(title);
                    info.appendChild(sub);

                    const ctrl = document.createElement('div');
                    ctrl.style.width = '110px';
                    ctrl.style.flexShrink = '0';

                    const label = document.createElement('label');
                    label.className = 'form-label';
                    label.style.fontSize = '11px';
                    label.setAttribute('for', 'dmg-qty-' + item.id);
                    label.textContent = 'Damaged qty';

                    const input = document.createElement('input');
                    input.type = 'number';
                    input.id = 'dmg-qty-' + item.id;
                    input.name = 'damaged_qty[' + item.id + ']';
                    input.className = 'form-control';
                    input.min = '0';
                    input.max = String(item.qty);
                    input.value = '0';
                    input.required = true;

                    input.addEventListener('input', function () {
                        let val = parseInt(input.value || '0', 10);
                        if (isNaN(val) || val < 0) val = 0;
                        if (val > item.qty) val = item.qty;
                        const returning = item.qty - val;
                        sub.textContent = 'Borrowed: ' + item.qty + ' · Returning good: ' + returning;
                        if (dmgError) dmgError.style.display = 'none';
                    });

                    ctrl.appendChild(label);
                    ctrl.appendChild(input);

                    rowCard.appendChild(info);
                    rowCard.appendChild(ctrl);
                    dmgContainer.appendChild(rowCard);
                });

                if (window.iReserveModal) {
                    window.iReserveModal.open('reportDamageModal', btn);
                }
            });
        });

        if (dmgForm) {
            dmgForm.addEventListener('submit', function (e) {
                let totalDmg = 0;
                dmgForm.querySelectorAll('input[type="number"]').forEach(function (inp) {
                    totalDmg += Math.max(0, parseInt(inp.value || '0', 10) || 0);
                });
                if (totalDmg <= 0) {
                    e.preventDefault();
                    if (dmgError) {
                        dmgError.style.display = 'flex';
                        if (typeof lucide !== 'undefined') lucide.createIcons();
                    }
                }
            });
        }

        const reqSearchInput = document.getElementById('requestsSearch');
        const reqEmptyRow = document.getElementById('requestsSearchEmpty');
        const reqRows = document.querySelectorAll('tbody tr[data-receipt]');
        function filterRequests() {
            if (!reqSearchInput || reqRows.length === 0) return;
            const term = reqSearchInput.value.trim().toLowerCase();
            let visible = 0;
            reqRows.forEach(function (r) {
                const hay = r.getAttribute('data-search') || '';
                const match = term === '' || hay.indexOf(term) !== -1;
                r.style.display = match ? '' : 'none';
                if (match) visible++;
            });
            if (reqEmptyRow) {
                reqEmptyRow.style.display = visible === 0 ? '' : 'none';
            }
        }
        if (reqSearchInput) {
            reqSearchInput.addEventListener('input', filterRequests);
            if (reqSearchInput.value.trim() !== '') {
                filterRequests();
            }
        }
    })();
</script>

<?php require_once '../includes/admin_footer.php'; ?>
