<?php
require_once '../includes/auth_resident.php';
require_once '../config/database.php';

if (!isset($_SESSION['resident_id'])) {
    $_SESSION['error'] = "You must complete your profile setup before viewing reservations.";
    header("Location: dashboard.php");
    exit;
}

$resident_id = $_SESSION['resident_id'];

// Grouped reservations like admin view
$stmt = $pdo->prepare("
    SELECT 
        GROUP_CONCAT(r.id) as reservation_ids,
        GROUP_CONCAT(CONCAT(e.name, ' (x', r.quantity, ')')) as equipment_items,
        res.first_name, res.last_name, r.request_date, r.borrow_date, r.return_date, r.status, r.claimant_name,
        MAX(r.claimant_valid_id_path) as claimant_valid_id_path
    FROM equipment_reservations r 
    JOIN equipment e ON r.equipment_id = e.id 
    JOIN residents res ON r.resident_id = res.id
    WHERE r.resident_id = ?
    GROUP BY r.request_date, r.status, r.claimant_name
    ORDER BY r.request_date DESC
");
$stmt->execute([$resident_id]);
$my_reservations = $stmt->fetchAll();

function resident_status_meta($status) {
    switch ($status) {
        case 'Approved':
            return ['status-approved', 'Approved'];
        case 'Borrowed':
            return ['status-borrowed', 'Borrowed'];
        case 'Returned':
            return ['status-returned', 'Returned'];
        case 'Rejected':
            return ['status-rejected', 'Rejected'];
        case 'Cancelled':
            return ['status-cancelled', 'Cancelled'];
        case 'Damaged':
            return ['status-damaged', 'Damaged'];
        default:
            return ['status-pending', 'Pending'];
    }
}

require_once '../includes/resident_header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">My reservations</h1>
        <p class="page-subtitle">Click any reservation batch to inspect its receipt and progress timeline.</p>
    </div>
    <a href="equipment.php" class="btn btn-primary">
        <i data-lucide="plus"></i>
        <span>New request</span>
    </a>
</div>

<?php if (empty($my_reservations)): ?>
    <div class="empty-state">
        <div class="empty-state-icon"><i data-lucide="scroll-text"></i></div>
        <h2 class="empty-state-title">No reservations yet</h2>
        <p class="empty-state-copy">Browse the equipment catalog and submit a request when you need barangay items for an event.</p>
        <a href="equipment.php" class="btn btn-primary">Browse equipment</a>
    </div>
<?php else: ?>
    <div class="table-card">
        <div class="table-header">
            <h2 style="font-size:16px;font-weight:700;margin:0;">Reservation history</h2>
            <span style="font-size:13px;color:var(--muted);"><?php echo count($my_reservations); ?> batch<?php echo count($my_reservations) === 1 ? '' : 'es'; ?></span>
        </div>

        <table class="admin-table stack-mobile">
            <thead>
                <tr>
                    <th>Claimant</th>
                    <th>Items</th>
                    <th>Requested</th>
                    <th>Status</th>
                    <th>Receipt</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($my_reservations as $req): ?>
                    <?php
                    [$chipClass, $chipLabel] = resident_status_meta($req['status']);
                    $payload = [
                        'id' => $req['reservation_ids'],
                        'resident' => $req['last_name'] . ', ' . $req['first_name'],
                        'claimant' => $req['claimant_name'] ?: 'Self',
                        'has_claimant_id' => !empty($req['claimant_valid_id_path']),
                        'date' => date('M d, Y h:i A', strtotime($req['request_date'])),
                        'borrow' => $req['borrow_date'] ? date('M d, Y h:i A', strtotime($req['borrow_date'])) : 'Not set',
                        'return' => $req['return_date'] ? date('M d, Y h:i A', strtotime($req['return_date'])) : 'Not set',
                        'items' => explode(',', $req['equipment_items']),
                        'status' => $req['status']
                    ];
                    ?>
                    <tr class="is-clickable" data-receipt="<?php echo htmlspecialchars(json_encode($payload)); ?>">
                        <td data-label="Claimant">
                            <div class="item-info">
                                <span class="item-name"><?php echo htmlspecialchars($req['claimant_name'] ?: 'Self'); ?></span>
                                <span class="item-subtext">
                                    <?php echo htmlspecialchars($req['last_name'] . ', ' . $req['first_name']); ?>
                                    <?php if (!empty($req['claimant_valid_id_path'])): ?>
                                        · Representative ID attached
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
                        <td data-label="Receipt">
                            <button type="button" class="btn btn-secondary" data-open-receipt>
                                <i data-lucide="eye"></i>
                                <span>View</span>
                            </button>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<!-- Accessible Receipt Modal with Timeline -->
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
            <!-- Status Timeline -->
            <div class="status-timeline" id="receiptTimeline" aria-label="Reservation progress">
                <div class="timeline-step" data-step="Pending">
                    <span class="timeline-dot">1</span>
                    <span>Pending</span>
                </div>
                <div class="timeline-step" data-step="Approved">
                    <span class="timeline-dot">2</span>
                    <span>Approved</span>
                </div>
                <div class="timeline-step" data-step="Borrowed">
                    <span class="timeline-dot">3</span>
                    <span>Borrowed</span>
                </div>
                <div class="timeline-step" data-step="Returned">
                    <span class="timeline-dot">4</span>
                    <span>Returned</span>
                </div>
            </div>

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin:16px 0;padding:12px;background:var(--bg);border:1px solid var(--border);border-radius:10px;">
                <div>
                    <div style="font-size:11px;font-weight:700;text-transform:uppercase;color:var(--muted);">Reservist</div>
                    <div id="receiptResident" style="font-size:14px;font-weight:600;color:var(--ink);">-</div>
                </div>
                <div>
                    <div style="font-size:11px;font-weight:700;text-transform:uppercase;color:var(--muted);">Claimant</div>
                    <div id="receiptClaimant" style="font-size:14px;font-weight:600;color:var(--ink);">-</div>
                    <div id="receiptClaimantIdNote" style="display:none;font-size:11px;font-weight:600;color:var(--green);margin-top:2px;">Representative ID attached</div>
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

        const stageOrder = ['Pending', 'Approved', 'Borrowed', 'Returned'];

        function updateTimeline(status) {
            const steps = document.querySelectorAll('#receiptTimeline .timeline-step');
            const isTerminalError = (status === 'Rejected' || status === 'Cancelled' || status === 'Damaged');
            const currentIndex = stageOrder.indexOf(status);

            steps.forEach(function (step, idx) {
                step.classList.remove('is-done', 'is-current', 'is-rejected');
                if (isTerminalError) {
                    if (idx === 0) step.classList.add('is-done');
                    if (idx === 3) step.classList.add('is-rejected');
                } else if (currentIndex !== -1) {
                    if (idx < currentIndex || status === 'Returned') {
                        step.classList.add('is-done');
                    } else if (idx === currentIndex) {
                        step.classList.add('is-current');
                    }
                }
            });
        }

        function openReceipt(data, trigger) {
            document.getElementById('receiptId').textContent = 'ID: #' + data.id.split(',')[0];
            document.getElementById('receiptResident').textContent = data.resident;
            document.getElementById('receiptClaimant').textContent = data.claimant;
            document.getElementById('receiptClaimantIdNote').style.display = data.has_claimant_id ? 'block' : 'none';
            document.getElementById('receiptDate').textContent = data.date;
            document.getElementById('receiptBorrow').textContent = data.borrow;
            document.getElementById('receiptReturn').textContent = data.return;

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

            updateTimeline(data.status);

            if (window.iReserveModal) {
                window.iReserveModal.open('receiptModal', trigger);
            }
        }

        document.querySelectorAll('tr[data-receipt]').forEach(function (row) {
            row.addEventListener('click', function (e) {
                const payload = JSON.parse(row.getAttribute('data-receipt'));
                const btn = e.target.closest('[data-open-receipt]') || row;
                openReceipt(payload, btn);
            });
        });
    })();
</script>

<?php require_once '../includes/resident_footer.php'; ?>
