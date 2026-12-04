<?php
require_once '../includes/auth_admin.php';
require_once '../config/database.php';

// 1. Equipment inventory totals
$eqStats = $pdo->query("
    SELECT 
        COALESCE(SUM(total_stock), 0) AS total_units,
        COALESCE(SUM(available_stock), 0) AS available_units,
        COUNT(*) AS equipment_types
    FROM equipment
")->fetch();
$totalUnits = (int)$eqStats['total_units'];
$availableUnits = (int)$eqStats['available_units'];
$equipmentTypes = (int)$eqStats['equipment_types'];
$heldUnits = max(0, $totalUnits - $availableUnits);
$utilizationPct = $totalUnits > 0 ? round(($heldUnits / $totalUnits) * 100, 1) : 0.0;

// 2. Resident totals
$totalResidents = (int)$pdo->query("SELECT COUNT(*) FROM residents")->fetchColumn();
$residentsThisMonth = (int)$pdo->query("SELECT COUNT(*) FROM residents WHERE YEAR(created_at) = YEAR(CURDATE()) AND MONTH(created_at) = MONTH(CURDATE())")->fetchColumn();
$pendingUsers = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'Resident' AND status = 'Pending'")->fetchColumn();
$blockedUsers = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'Resident' AND status = 'Blocked'")->fetchColumn();

// 3. Reservation & damage totals
$pendingEq = (int)$pdo->query("SELECT COUNT(*) FROM equipment_reservations WHERE status = 'Pending'")->fetchColumn();
$borrowedUnits = (int)$pdo->query("SELECT COALESCE(SUM(quantity), 0) FROM equipment_reservations WHERE status = 'Borrowed'")->fetchColumn();
$activeDamaged = (int)$pdo->query("SELECT COUNT(*) FROM equipment_reservations WHERE status = 'Damaged'")->fetchColumn();

// 4. 30-day daily activity breakdown for stacked bar chart
$dailyStmt = $pdo->query("
    SELECT 
        DATE(request_date) AS req_day,
        SUM(CASE WHEN status = 'Borrowed' THEN quantity ELSE 0 END) AS borrowed_qty,
        SUM(CASE WHEN status = 'Returned' THEN quantity ELSE 0 END) AS returned_qty,
        SUM(CASE WHEN status IN ('Pending', 'Approved') THEN quantity ELSE 0 END) AS reserved_qty,
        SUM(CASE WHEN status IN ('Damaged', 'Rejected', 'Cancelled') THEN quantity ELSE 0 END) AS issue_qty
    FROM equipment_reservations
    WHERE request_date >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)
    GROUP BY DATE(request_date)
    ORDER BY req_day ASC
");
$dailyMap = [];
foreach ($dailyStmt->fetchAll() as $row) {
    $dailyMap[$row['req_day']] = [
        'borrowed' => (int)$row['borrowed_qty'],
        'returned' => (int)$row['returned_qty'],
        'reserved' => (int)$row['reserved_qty'],
        'issues'   => (int)$row['issue_qty']
    ];
}

$chartSeries = [];
for ($i = 29; $i >= 0; $i--) {
    $ts = strtotime("-{$i} days");
    $key = date('Y-m-d', $ts);
    $vals = $dailyMap[$key] ?? ['borrowed' => 0, 'returned' => 0, 'reserved' => 0, 'issues' => 0];
    $chartSeries[] = [
        'key'      => $key,
        'label'    => date('M d', $ts),
        'fullDate' => date('D, M j', $ts),
        'borrowed' => $vals['borrowed'],
        'returned' => $vals['returned'],
        'reserved' => $vals['reserved'],
        'issues'   => $vals['issues']
    ];
}

// 5. Latest 8 grouped reservations across all statuses
$latestRequests = $pdo->query("
    SELECT 
        MIN(r.id) AS id,
        req.first_name,
        req.last_name,
        r.claimant_name,
        GROUP_CONCAT(CONCAT(e.name, ' (x', r.quantity, ')')) AS equipment_items,
        r.request_date,
        MIN(r.borrow_date) AS borrow_date,
        MAX(r.return_date) AS return_date,
        r.status
    FROM equipment_reservations r
    JOIN residents req ON r.resident_id = req.id
    JOIN equipment e ON r.equipment_id = e.id
    GROUP BY r.resident_id, r.request_date, r.status, r.claimant_name
    ORDER BY r.request_date DESC
    LIMIT 8
")->fetchAll();

function dash_admin_chip($status) {
    switch ($status) {
        case 'Approved':  return ['status-approved', 'Approved'];
        case 'Borrowed':  return ['status-borrowed', 'Borrowed'];
        case 'Returned':  return ['status-returned', 'Returned'];
        case 'Rejected':  return ['status-rejected', 'Disapproved'];
        case 'Cancelled': return ['status-cancelled', 'Cancelled'];
        case 'Damaged':   return ['status-damaged', 'Damaged'];
        default:          return ['status-pending', 'Pending'];
    }
}

require_once '../includes/admin_header.php';
?>

<!-- Band 1: 4 Top KPI Cards -->
<section class="dash-kpi-grid" aria-label="Key metrics">
    <article class="dash-kpi-card">
        <div class="dash-kpi-head">
            <span class="dash-kpi-title">Utilization Rate</span>
            <?php if (has_permission('can_manage_requests')): ?>
                <a href="equipment_requests.php" class="dash-kpi-link" aria-label="Open equipment requests">
                    <i data-lucide="arrow-up-right" style="width:16px;height:16px;"></i>
                </a>
            <?php endif; ?>
        </div>
        <div class="dash-kpi-metric">
            <span class="dash-kpi-val"><?php echo number_format($utilizationPct, 1); ?>%</span>
            <span class="dash-kpi-delta"><?php echo $heldUnits; ?> held</span>
        </div>
        <span class="dash-kpi-foot"><?php echo $borrowedUnits; ?> borrowed · <?php echo $pendingEq; ?> pending requests</span>
    </article>

    <article class="dash-kpi-card">
        <div class="dash-kpi-head">
            <span class="dash-kpi-title">Available Equipment</span>
            <?php if (has_permission('can_view_equipment_rules') || has_permission('can_manage_inventory_announcements')): ?>
                <a href="equipment.php" class="dash-kpi-link" aria-label="Open equipment inventory">
                    <i data-lucide="arrow-up-right" style="width:16px;height:16px;"></i>
                </a>
            <?php endif; ?>
        </div>
        <div class="dash-kpi-metric">
            <span class="dash-kpi-val"><?php echo number_format($availableUnits); ?></span>
            <span class="dash-kpi-delta">of <?php echo number_format($totalUnits); ?> total</span>
        </div>
        <span class="dash-kpi-foot"><?php echo $equipmentTypes; ?> equipment item(s) registered</span>
    </article>

    <article class="dash-kpi-card">
        <div class="dash-kpi-head">
            <span class="dash-kpi-title">Total Residents</span>
            <?php if (is_super_admin()): ?>
                <a href="residents.php" class="dash-kpi-link" aria-label="Open residents directory">
                    <i data-lucide="arrow-up-right" style="width:16px;height:16px;"></i>
                </a>
            <?php endif; ?>
        </div>
        <div class="dash-kpi-metric">
            <span class="dash-kpi-val"><?php echo number_format($totalResidents); ?></span>
            <span class="dash-kpi-delta">+<?php echo $residentsThisMonth; ?> this month</span>
        </div>
        <span class="dash-kpi-foot"><?php echo $pendingUsers; ?> pending verification</span>
    </article>

    <article class="dash-kpi-card">
        <div class="dash-kpi-head">
            <span class="dash-kpi-title">Damage Reports</span>
            <?php if (has_permission('can_manage_requests')): ?>
                <a href="equipment_damaged.php" class="dash-kpi-link" aria-label="Open damaged equipment">
                    <i data-lucide="arrow-up-right" style="width:16px;height:16px;"></i>
                </a>
            <?php endif; ?>
        </div>
        <div class="dash-kpi-metric">
            <span class="dash-kpi-val"><?php echo number_format($activeDamaged); ?></span>
            <span class="dash-kpi-delta <?php echo $blockedUsers > 0 ? 'is-danger' : ''; ?>">
                <?php echo $blockedUsers > 0 ? ($blockedUsers . ' blocked') : 'All clear'; ?>
            </span>
        </div>
        <span class="dash-kpi-foot">Active cases needing resolution</span>
    </article>
</section>

<!-- Band 2: Reservation Overview Stacked Bar Chart -->
<section class="dash-overview-card" aria-labelledby="overviewHeading">
    <div class="dash-overview-head">
        <div>
            <h2 class="dash-overview-title" id="overviewHeading">Reservation Overview</h2>
            <p class="dash-overview-sub">Track equipment borrowing, returns, and pending requests across the barangay.</p>
        </div>
        <div>
            <label for="overviewRange" class="sr-only">Select chart timeframe</label>
            <select id="overviewRange" class="form-control" style="width:auto;min-width:140px;">
                <option value="7">Last 7 days</option>
                <option value="14" selected>Last 14 days</option>
                <option value="30">Last 30 days</option>
            </select>
        </div>
    </div>

    <div class="dash-legend-row" aria-label="Period totals">
        <div class="dash-legend-stat">
            <span class="dash-legend-num" id="sumBorrowed">0</span>
            <span class="dash-legend-label"><span class="dash-legend-pill" style="background:#14231F;"></span>Borrowed</span>
        </div>
        <div class="dash-legend-stat">
            <span class="dash-legend-num" id="sumReturned">0</span>
            <span class="dash-legend-label"><span class="dash-legend-pill" style="background:#0B5D4B;"></span>Returned</span>
        </div>
        <div class="dash-legend-stat">
            <span class="dash-legend-num" id="sumReserved">0</span>
            <span class="dash-legend-label"><span class="dash-legend-pill" style="background:#3B8F7A;"></span>Pending / Approved</span>
        </div>
        <div class="dash-legend-stat">
            <span class="dash-legend-num" id="sumIssues">0</span>
            <span class="dash-legend-label"><span class="dash-legend-pill" style="background:#F2B01E;"></span>Damaged / Rejected</span>
        </div>
    </div>

    <div class="dash-chart-wrap">
        <div class="dash-chart-scroll">
            <div class="dash-chart-inner">
                <div class="dash-yaxis" id="dashYAxis" aria-hidden="true"></div>
                <div class="dash-plot-area">
                    <div class="dash-gridlines" aria-hidden="true">
                        <div class="dash-gridline"></div>
                        <div class="dash-gridline"></div>
                        <div class="dash-gridline"></div>
                        <div class="dash-gridline"></div>
                    </div>
                    <div class="dash-bars-row" id="dashBarsRow"></div>
                </div>
                <div class="dash-xlabels" id="dashXLabels"></div>
            </div>
        </div>

        <div class="dash-tooltip" id="dashTooltip" role="status" aria-live="polite">
            <div class="dash-tooltip-date" id="ttDate">-</div>
            <div class="dash-tooltip-row">
                <span class="dash-tooltip-key"><span class="dash-legend-pill" style="background:#14231F;"></span>Borrowed</span>
                <span class="dash-tooltip-val" id="ttBorrowed">0</span>
            </div>
            <div class="dash-tooltip-row">
                <span class="dash-tooltip-key"><span class="dash-legend-pill" style="background:#0B5D4B;"></span>Returned</span>
                <span class="dash-tooltip-val" id="ttReturned">0</span>
            </div>
            <div class="dash-tooltip-row">
                <span class="dash-tooltip-key"><span class="dash-legend-pill" style="background:#3B8F7A;"></span>Pending / Approved</span>
                <span class="dash-tooltip-val" id="ttReserved">0</span>
            </div>
            <div class="dash-tooltip-row">
                <span class="dash-tooltip-key"><span class="dash-legend-pill" style="background:#F2B01E;"></span>Damaged / Rejected</span>
                <span class="dash-tooltip-val" id="ttIssues">0</span>
            </div>
        </div>
    </div>
</section>

<!-- Band 3: Recent Reservations Table -->
<section class="table-card" aria-labelledby="recentResHeading">
    <div class="table-header">
        <div>
            <h2 style="font-size:16px;font-weight:700;margin:0;" id="recentResHeading">Recent Reservations</h2>
            <p style="font-size:13px;color:var(--muted);margin:2px 0 0 0;">Latest resident requests, releases, and scheduled returns.</p>
        </div>
        <?php if (has_permission('can_manage_requests')): ?>
            <a href="equipment_requests.php" class="btn btn-secondary">
                <span>View All</span>
                <i data-lucide="arrow-right"></i>
            </a>
        <?php endif; ?>
    </div>

    <?php if (empty($latestRequests)): ?>
        <div style="padding:40px 24px;text-align:center;">
            <p style="font-size:15px;font-weight:700;color:var(--ink);margin:0 0 4px 0;">No reservations yet</p>
            <p style="font-size:14px;color:var(--muted);margin:0;">Requests submitted by residents will appear here.</p>
        </div>
    <?php else: ?>
        <table class="admin-table stack-mobile">
            <thead>
                <tr>
                    <th>Request ID</th>
                    <th>Resident</th>
                    <th>Status</th>
                    <th>Equipment</th>
                    <th>Schedule</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($latestRequests as $req): ?>
                    <?php
                    [$chipClass, $chipLabel] = dash_admin_chip($req['status']);
                    $fullName = $req['first_name'] . ' ' . $req['last_name'];
                    $initial = strtoupper(substr($req['first_name'], 0, 1));
                    $isActiveStatus = in_array($req['status'], ['Pending', 'Approved', 'Borrowed'], true);
                    $canOpenTarget = $isActiveStatus
                        ? has_permission('can_manage_requests')
                        : (has_permission('can_manage_requests') || has_permission('can_view_reports_audit'));
                    $targetHref = $isActiveStatus
                        ? ('equipment_requests.php?search=' . urlencode($req['last_name']))
                        : 'equipment_returned.php';
                    $scheduleText = (!empty($req['borrow_date']) && !empty($req['return_date']))
                        ? (date('M j', strtotime($req['borrow_date'])) . ' - ' . date('M j', strtotime($req['return_date'])))
                        : date('M j, Y', strtotime($req['request_date']));
                    ?>
                    <tr <?php if ($canOpenTarget): ?>class="is-clickable" onclick="window.location.href=<?php echo htmlspecialchars(json_encode($targetHref)); ?>;"<?php endif; ?>>
                        <td data-label="Request ID">
                            <span style="font-weight:600;color:var(--ink);">REQ-<?php echo str_pad((string)$req['id'], 4, '0', STR_PAD_LEFT); ?></span>
                        </td>
                        <td data-label="Resident">
                            <div style="display:flex;align-items:center;gap:10px;">
                                <span class="dash-avatar-badge" aria-hidden="true"><?php echo htmlspecialchars($initial); ?></span>
                                <span class="item-name"><?php echo htmlspecialchars($fullName); ?></span>
                            </div>
                        </td>
                        <td data-label="Status">
                            <span class="status-chip <?php echo $chipClass; ?>"><?php echo htmlspecialchars($chipLabel); ?></span>
                        </td>
                        <td data-label="Equipment">
                            <div style="display:flex;align-items:center;gap:8px;color:var(--ink);">
                                <i data-lucide="package" style="width:15px;height:15px;color:var(--muted);flex-shrink:0;"></i>
                                <span><?php echo htmlspecialchars(str_replace(',', ', ', $req['equipment_items'])); ?></span>
                            </div>
                        </td>
                        <td data-label="Schedule">
                            <span style="color:var(--muted);font-weight:500;"><?php echo htmlspecialchars($scheduleText); ?></span>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>

<script>
    (function () {
        const seriesAll = <?php echo json_encode($chartSeries); ?>;
        const rangeSelect = document.getElementById('overviewRange');
        const yAxisEl = document.getElementById('dashYAxis');
        const barsRowEl = document.getElementById('dashBarsRow');
        const xLabelsEl = document.getElementById('dashXLabels');
        const tooltipEl = document.getElementById('dashTooltip');

        const sumBorrowedEl = document.getElementById('sumBorrowed');
        const sumReturnedEl = document.getElementById('sumReturned');
        const sumReservedEl = document.getElementById('sumReserved');
        const sumIssuesEl = document.getElementById('sumIssues');

        const ttDate = document.getElementById('ttDate');
        const ttBorrowed = document.getElementById('ttBorrowed');
        const ttReturned = document.getElementById('ttReturned');
        const ttReserved = document.getElementById('ttReserved');
        const ttIssues = document.getElementById('ttIssues');

        function renderChart(days) {
            const slice = seriesAll.slice(-days);

            let totB = 0, totR = 0, totRes = 0, totIss = 0;
            let maxTotal = 0;

            slice.forEach(function (d) {
                totB += d.borrowed;
                totR += d.returned;
                totRes += d.reserved;
                totIss += d.issues;
                const dayTotal = d.borrowed + d.returned + d.reserved + d.issues;
                if (dayTotal > maxTotal) maxTotal = dayTotal;
            });

            sumBorrowedEl.textContent = totB.toLocaleString();
            sumReturnedEl.textContent = totR.toLocaleString();
            sumReservedEl.textContent = totRes.toLocaleString();
            sumIssuesEl.textContent = totIss.toLocaleString();

            // Nice rounded Y-axis ceiling (minimum 12 so small counts look balanced)
            const rawMax = Math.max(maxTotal, 12);
            const step = Math.ceil(rawMax / 3 / 4) * 4;
            const yMax = step * 3;

            yAxisEl.innerHTML = '';
            [yMax, step * 2, step, 0].forEach(function (tick) {
                const span = document.createElement('span');
                span.textContent = String(tick);
                yAxisEl.appendChild(span);
            });

            barsRowEl.innerHTML = '';
            xLabelsEl.innerHTML = '';
            barsRowEl.classList.remove('has-hover');
            tooltipEl.classList.remove('is-visible');

            const plotHeight = 186;
            const labelStep = days > 18 ? 3 : (days > 10 ? 2 : 1);

            slice.forEach(function (d, idx) {
                const col = document.createElement('div');
                col.className = 'dash-bar-col';
                col.setAttribute('tabindex', '0');
                col.setAttribute('aria-label', d.fullDate + ': ' + d.borrowed + ' borrowed, ' + d.returned + ' returned, ' + d.reserved + ' pending or approved, ' + d.issues + ' damaged or rejected');

                const dayTotal = d.borrowed + d.returned + d.reserved + d.issues;

                if (dayTotal === 0) {
                    const tick = document.createElement('div');
                    tick.className = 'dash-empty-tick';
                    col.appendChild(tick);
                } else {
                    const stack = document.createElement('div');
                    stack.className = 'dash-bar-stack';

                    const segs = [
                        { cls: 'dash-seg-borrowed', val: d.borrowed },
                        { cls: 'dash-seg-returned', val: d.returned },
                        { cls: 'dash-seg-reserved', val: d.reserved },
                        { cls: 'dash-seg-issues',   val: d.issues }
                    ];

                    segs.forEach(function (s) {
                        if (s.val <= 0) return;
                        const segEl = document.createElement('div');
                        segEl.className = 'dash-seg ' + s.cls;
                        const px = Math.max(4, Math.round((s.val / yMax) * plotHeight));
                        segEl.style.height = px + 'px';
                        stack.appendChild(segEl);
                    });

                    col.appendChild(stack);
                }

                function showTip() {
                    barsRowEl.classList.add('has-hover');
                    barsRowEl.querySelectorAll('.dash-bar-col').forEach(function (c) {
                        c.classList.remove('is-active');
                    });
                    col.classList.add('is-active');

                    ttDate.textContent = d.fullDate;
                    ttBorrowed.textContent = d.borrowed;
                    ttReturned.textContent = d.returned;
                    ttReserved.textContent = d.reserved;
                    ttIssues.textContent = d.issues;
                    tooltipEl.classList.add('is-visible');
                }

                function hideTip() {
                    barsRowEl.classList.remove('has-hover');
                    col.classList.remove('is-active');
                    tooltipEl.classList.remove('is-visible');
                }

                col.addEventListener('mouseenter', showTip);
                col.addEventListener('focus', showTip);
                col.addEventListener('mouseleave', hideTip);
                col.addEventListener('blur', hideTip);

                barsRowEl.appendChild(col);

                const xLbl = document.createElement('span');
                xLbl.className = 'dash-xlabel';
                xLbl.textContent = (idx % labelStep === 0 || idx === slice.length - 1) ? d.label : '';
                xLabelsEl.appendChild(xLbl);
            });
        }

        if (rangeSelect) {
            rangeSelect.addEventListener('change', function () {
                renderChart(parseInt(rangeSelect.value, 10) || 14);
            });
            renderChart(parseInt(rangeSelect.value, 10) || 14);
        }
    })();
</script>

<?php require_once '../includes/admin_footer.php'; ?>
