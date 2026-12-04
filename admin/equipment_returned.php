<?php
require_once '../includes/auth_admin.php';
require_any_permission(['can_manage_requests', 'can_view_reports_audit']);
require_once '../config/database.php';

$status_filter = $_GET['status'] ?? 'All';
$where = "WHERE r.status IN ('Returned', 'Rejected', 'Cancelled', 'Damaged')";
$params = [];

if ($status_filter !== 'All' && in_array($status_filter, ['Returned', 'Rejected', 'Cancelled', 'Damaged'])) {
    $where = "WHERE r.status = ?";
    $params[] = $status_filter;
}

$stmt = $pdo->prepare("
    SELECT 
        GROUP_CONCAT(r.id) as reservation_ids,
        GROUP_CONCAT(CONCAT(e.name, ' (x', r.quantity, ')')) as equipment_items,
        res.first_name, res.last_name, r.request_date, r.borrow_date, r.return_date, r.status, r.claimant_name, r.process_date,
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

function returned_chip($status) {
    switch ($status) {
        case 'Returned': return ['status-returned', 'Returned'];
        case 'Damaged': return ['status-damaged', 'Damaged'];
        case 'Rejected': return ['status-rejected', 'Disapproved'];
        case 'Cancelled': return ['status-cancelled', 'Cancelled'];
        default: return ['status-pending', $status];
    }
}

$header_action_html = has_permission('can_view_reports_audit')
    ? '<a href="reports.php?export=requests" class="btn btn-secondary"><i data-lucide="download"></i><span>Export CSV</span></a>'
    : '';
require_once '../includes/admin_header.php';
?>

<div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
    <div class="tab-row" role="tablist" aria-label="Filter archived logs">
        <a href="equipment_returned.php?status=All" class="tab-btn <?php echo $status_filter === 'All' ? 'is-active' : ''; ?>">All archives</a>
        <a href="equipment_returned.php?status=Returned" class="tab-btn <?php echo $status_filter === 'Returned' ? 'is-active' : ''; ?>">Returned</a>
        <a href="equipment_returned.php?status=Damaged" class="tab-btn <?php echo $status_filter === 'Damaged' ? 'is-active' : ''; ?>">Damaged</a>
        <a href="equipment_returned.php?status=Rejected" class="tab-btn <?php echo $status_filter === 'Rejected' ? 'is-active' : ''; ?>">Disapproved</a>
    </div>

    <div>
        <label for="returnedSearch" class="sr-only">Search archived logs by name</label>
        <div class="search-field" style="max-width:320px;">
            <i data-lucide="search" class="search-icon"></i>
            <input type="text" id="returnedSearch" class="search-input" placeholder="Search resident or claimant...">
        </div>
    </div>
</div>

<?php if (empty($reservations)): ?>
    <div class="empty-state">
        <div class="empty-state-icon"><i data-lucide="history"></i></div>
        <h2 class="empty-state-title">No historical logs found</h2>
        <p class="empty-state-copy">Completed, returned, damaged, or disapproved reservation batches will appear here.</p>
        <?php if ($status_filter !== 'All'): ?>
            <a href="equipment_returned.php?status=All" class="btn btn-secondary">Show all archives</a>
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
                    <th>Outcome</th>
                    <th>Log ID</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($reservations as $req): ?>
                    <?php
                    [$chipClass, $chipLabel] = returned_chip($req['status']);
                    $claimantIdPath = $req['claimant_valid_id_path'] ?? '';
                    $claimantIdUrl = '';
                    if (!empty($claimantIdPath)) {
                        $claimantIdUrl = (substr($claimantIdPath, -4) === '.enc')
                            ? '../view_id.php?path=' . urlencode($claimantIdPath)
                            : '../' . $claimantIdPath;
                    }
                    $payload = [
                        'id' => $req['reservation_ids'],
                        'resident' => $req['last_name'] . ', ' . $req['first_name'],
                        'claimant' => $req['claimant_name'] ?: 'Self',
                        'claimant_id_url' => $claimantIdUrl,
                        'date' => date('M d, Y h:i A', strtotime($req['request_date'])),
                        'processed' => $req['process_date'] ? date('M d, Y h:i A', strtotime($req['process_date'])) : 'N/A',
                        'borrow' => $req['borrow_date'] ? date('M d, Y h:i A', strtotime($req['borrow_date'])) : 'Not set',
                        'return' => $req['return_date'] ? date('M d, Y h:i A', strtotime($req['return_date'])) : 'Not set',
                        'items' => explode(',', $req['equipment_items']),
                        'status' => $req['status']
                    ];
                    $logCode = '#HIS-' . str_pad(explode(',', $req['reservation_ids'])[0], 5, '0', STR_PAD_LEFT);
                    $searchIndex = strtolower(trim(
                        $req['first_name'] . ' ' . $req['last_name'] . ' ' .
                        $req['last_name'] . ', ' . $req['first_name'] . ' ' .
                        ($req['claimant_name'] ?: 'Self') . ' ' .
                        $req['equipment_items'] . ' ' .
                        $logCode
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
                        <td data-label="Outcome">
                            <span class="status-chip <?php echo $chipClass; ?>"><?php echo htmlspecialchars($chipLabel); ?></span>
                        </td>
                        <td data-label="Log ID">
                            <span style="font-size:13px;color:var(--muted);font-weight:600;"><?php echo htmlspecialchars($logCode); ?></span>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <tr id="returnedSearchEmpty" style="display:none;">
                    <td colspan="5" style="text-align:center;padding:32px 16px;color:var(--muted);">No matching logs found.</td>
                </tr>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<!-- Accessible Archived Receipt Modal -->
<div id="receiptModal" class="modal-backdrop" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="receiptTitle">
    <div class="modal-dialog">
        <div class="modal-header">
            <div>
                <h2 class="modal-title" id="receiptTitle">Archived transaction</h2>
                <div id="receiptId" style="font-size:12px;color:var(--muted);margin-top:2px;">LOG ID: #0000</div>
            </div>
            <button type="button" class="btn-icon-only" data-modal-close aria-label="Close archived receipt dialog">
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
                    <div style="font-size:11px;font-weight:700;text-transform:uppercase;color:var(--muted);">Completed on</div>
                    <div id="receiptProcessed" style="font-size:13px;font-weight:600;color:var(--green);">-</div>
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
            Returned: ['status-returned', 'Returned'],
            Damaged: ['status-damaged', 'Damaged'],
            Rejected: ['status-rejected', 'Disapproved'],
            Cancelled: ['status-cancelled', 'Cancelled']
        };

        document.querySelectorAll('tr[data-receipt]').forEach(function (row) {
            row.addEventListener('click', function () {
                const data = JSON.parse(row.getAttribute('data-receipt'));

                document.getElementById('receiptId').textContent = 'LOG ID: #' + data.id.split(',')[0];
                document.getElementById('receiptResident').textContent = data.resident;
                document.getElementById('receiptClaimant').textContent = data.claimant;
                document.getElementById('receiptProcessed').textContent = data.processed;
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

        const searchInput = document.getElementById('returnedSearch');
        const emptyRow = document.getElementById('returnedSearchEmpty');
        const rows = document.querySelectorAll('tbody tr[data-receipt]');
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
