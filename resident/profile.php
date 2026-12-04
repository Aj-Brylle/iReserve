<?php
require_once '../includes/auth_resident.php';
require_once '../config/database.php';

if (!isset($_SESSION['resident_id'])) {
    $_SESSION['error'] = "No associated resident profile found.";
    header("Location: dashboard.php");
    exit;
}

$resident_id = $_SESSION['resident_id'];

// Fetch current data WITH user info (for username)
$stmt = $pdo->prepare("SELECT r.*, u.username, u.status as user_status FROM residents r JOIN users u ON r.user_id = u.id WHERE r.id = ?");
$stmt->execute([$resident_id]);
$res = $stmt->fetch();

// Fetch stats: total reservations
$statStmt = $pdo->prepare("SELECT COUNT(*) FROM equipment_reservations WHERE resident_id = ?");
$statStmt->execute([$resident_id]);
$total_reservations = (int)$statStmt->fetchColumn();

// Fetch full damaged equipment history (active + repaired + settled)
$dmgHistStmt = $pdo->prepare("
    SELECT r.id, r.quantity, r.status, r.damage_resolution, r.damaged_at, r.process_date, r.request_date,
           e.name AS equipment_name, e.image_path
    FROM equipment_reservations r
    JOIN equipment e ON r.equipment_id = e.id
    WHERE r.resident_id = ?
      AND (r.status = 'Damaged' OR r.damage_resolution IS NOT NULL)
    ORDER BY COALESCE(r.damaged_at, r.process_date, r.request_date) DESC
");
$dmgHistStmt->execute([$resident_id]);
$damage_history = $dmgHistStmt->fetchAll();

$active_damage_count = 0;
foreach ($damage_history as $dh) {
    if ($dh['status'] === 'Damaged' || $dh['damage_resolution'] === 'Active') {
        $active_damage_count++;
    }
}

require_once '../includes/resident_header.php';
$warnings = (int)($res['damage_warnings'] ?? 0);
$is_blocked = (($res['user_status'] ?? '') === 'Blocked' || $warnings >= 2);
?>

<div class="page-header">
    <div>
        <h1 class="page-title">My profile</h1>
        <p class="page-subtitle">Your registered resident information, account standing, and damaged equipment history.</p>
    </div>
    <a href="profile_edit.php" class="btn btn-primary">
        <i data-lucide="edit-3"></i>
        <span>Edit profile</span>
    </a>
</div>

<div class="catalog-layout">
    <div style="display:flex;flex-direction:column;gap:20px;min-width:0;">
        <div class="surface-card">
            <h2 style="font-size:18px;font-weight:700;margin:0 0 16px 0;padding-bottom:12px;border-bottom:1px solid var(--border);">Personal & contact details</h2>

            <div class="grid grid-2">
                <div>
                    <div style="margin-bottom:16px;">
                        <div style="font-size:12px;font-weight:700;text-transform:uppercase;color:var(--muted);margin-bottom:4px;">Full name</div>
                        <div style="font-weight:600;"><?php echo htmlspecialchars(trim($res['first_name'] . ' ' . $res['middle_name'] . ' ' . $res['last_name'])); ?></div>
                    </div>
                    <div style="margin-bottom:16px;">
                        <div style="font-size:12px;font-weight:700;text-transform:uppercase;color:var(--muted);margin-bottom:4px;">Contact number</div>
                        <div style="font-weight:500;"><?php echo htmlspecialchars($res['contact_number'] ?: 'Not provided'); ?></div>
                    </div>
                    <div>
                        <div style="font-size:12px;font-weight:700;text-transform:uppercase;color:var(--muted);margin-bottom:4px;">Gender</div>
                        <div style="font-weight:500;"><?php echo htmlspecialchars($res['gender']); ?></div>
                    </div>
                </div>

                <div>
                    <div style="margin-bottom:16px;">
                        <div style="font-size:12px;font-weight:700;text-transform:uppercase;color:var(--muted);margin-bottom:4px;">Address</div>
                        <div style="font-weight:500;line-height:1.5;"><?php echo htmlspecialchars($res['address']); ?></div>
                    </div>
                    <div style="margin-bottom:16px;">
                        <div style="font-size:12px;font-weight:700;text-transform:uppercase;color:var(--muted);margin-bottom:4px;">Household info</div>
                        <div style="font-weight:500;"><?php echo htmlspecialchars($res['household_info'] ?: 'None'); ?></div>
                    </div>
                    <div>
                        <div style="font-size:12px;font-weight:700;text-transform:uppercase;color:var(--muted);margin-bottom:4px;">Date of birth</div>
                        <div style="font-weight:500;"><?php echo date('F d, Y', strtotime($res['date_of_birth'])); ?></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Damaged Equipment History -->
        <section class="table-card" aria-labelledby="damageHistoryHeading">
            <div class="table-header">
                <div>
                    <h2 id="damageHistoryHeading" style="font-size:16px;font-weight:700;margin:0;">Damaged equipment history</h2>
                    <p style="font-size:13px;color:var(--muted);margin:2px 0 0 0;">
                        <?php echo count($damage_history); ?> recorded case(s) · <?php echo $active_damage_count; ?> active
                    </p>
                </div>
                <?php if ($active_damage_count > 0): ?>
                    <a href="my_damaged.php" class="btn btn-secondary">View active cases</a>
                <?php endif; ?>
            </div>

            <?php if (empty($damage_history)): ?>
                <div style="padding:32px 20px;text-align:center;">
                    <p style="font-size:15px;font-weight:700;color:var(--ink);margin:0 0 4px 0;">No damaged equipment history</p>
                    <p style="font-size:14px;color:var(--muted);margin:0;">You have no past or active damaged equipment records.</p>
                </div>
            <?php else: ?>
                <table class="admin-table stack-mobile">
                    <thead>
                        <tr>
                            <th>Equipment</th>
                            <th>Qty</th>
                            <th>Reported</th>
                            <th>Status</th>
                            <th>Resolved</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($damage_history as $dh): ?>
                            <?php
                            $resState = $dh['damage_resolution'] ?? ($dh['status'] === 'Damaged' ? 'Active' : 'Settled');
                            if ($dh['status'] === 'Damaged' || $resState === 'Active') {
                                $chipCls = 'status-damaged';
                                $chipLbl = 'Damaged';
                                $resolvedText = 'Pending settlement';
                            } elseif ($resState === 'Repaired') {
                                $chipCls = 'status-approved';
                                $chipLbl = 'Repaired';
                                $resolvedText = !empty($dh['process_date']) ? date('M d, Y', strtotime($dh['process_date'])) : 'Resolved';
                            } else {
                                $chipCls = 'status-returned';
                                $chipLbl = 'Settled';
                                $resolvedText = !empty($dh['process_date']) ? date('M d, Y', strtotime($dh['process_date'])) : 'Resolved';
                            }
                            $reportedDate = $dh['damaged_at'] ?: ($dh['process_date'] ?: $dh['request_date']);
                            ?>
                            <tr>
                                <td data-label="Equipment">
                                    <div class="item-with-img">
                                        <?php if (!empty($dh['image_path'])): ?>
                                            <img src="<?php echo htmlspecialchars($base_url . '/' . $dh['image_path']); ?>" class="item-img" alt="<?php echo htmlspecialchars($dh['equipment_name']); ?>">
                                        <?php else: ?>
                                            <div class="item-img" style="display:flex;align-items:center;justify-content:center;color:var(--green);">
                                                <i data-lucide="package" style="width:16px;height:16px;"></i>
                                            </div>
                                        <?php endif; ?>
                                        <span class="item-name"><?php echo htmlspecialchars($dh['equipment_name']); ?></span>
                                    </div>
                                </td>
                                <td data-label="Qty">
                                    <strong><?php echo (int)$dh['quantity']; ?></strong>
                                </td>
                                <td data-label="Reported">
                                    <span><?php echo date('M d, Y', strtotime($reportedDate)); ?></span>
                                </td>
                                <td data-label="Status">
                                    <span class="status-chip <?php echo $chipCls; ?>"><?php echo htmlspecialchars($chipLbl); ?></span>
                                </td>
                                <td data-label="Resolved">
                                    <span style="color:var(--muted);font-size:13px;"><?php echo htmlspecialchars($resolvedText); ?></span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>
    </div>

    <aside style="display:flex;flex-direction:column;gap:16px;">
        <div class="surface-card" style="text-align:center;">
            <div style="width:72px;height:72px;border-radius:9999px;background:var(--green);color:#FFFFFF;display:flex;align-items:center;justify-content:center;font-size:24px;font-weight:800;margin:0 auto 12px auto;">
                <?php echo strtoupper(substr($res['first_name'], 0, 1) . substr($res['last_name'], 0, 1)); ?>
            </div>
            <h2 style="font-size:18px;font-weight:700;margin:0 0 4px 0;"><?php echo htmlspecialchars($res['first_name'] . ' ' . $res['last_name']); ?></h2>
            <p style="font-size:13px;color:var(--muted);margin:0 0 16px 0;"><?php echo htmlspecialchars($res['email'] ?? $res['username']); ?></p>

            <div style="display:flex;justify-content:space-around;border-top:1px solid var(--border);padding-top:14px;">
                <div>
                    <div style="font-size:20px;font-weight:800;color:var(--ink);"><?php echo $total_reservations; ?></div>
                    <div style="font-size:11px;font-weight:700;text-transform:uppercase;color:var(--muted);">Requests</div>
                </div>
                <div>
                    <div style="font-size:20px;font-weight:800;color:var(--ink);"><?php echo count($damage_history); ?></div>
                    <div style="font-size:11px;font-weight:700;text-transform:uppercase;color:var(--muted);">Damaged</div>
                </div>
                <div>
                    <div style="font-size:20px;font-weight:800;color:var(--ink);">
                        <?php
                        $dob = new DateTime($res['date_of_birth']);
                        $today = new DateTime();
                        echo $dob->diff($today)->y;
                        ?>
                    </div>
                    <div style="font-size:11px;font-weight:700;text-transform:uppercase;color:var(--muted);">Age</div>
                </div>
            </div>
        </div>

        <div class="surface-card">
            <h2 style="font-size:16px;font-weight:700;margin:0 0 10px 0;">Account standing</h2>
            <?php if ($is_blocked): ?>
                <span class="status-chip status-blocked">Blocked</span>
                <p style="font-size:13px;color:var(--muted);margin:10px 0 0 0;line-height:1.5;">
                    Your account is blocked due to multiple damage warnings. Visit the Barangay Hall to resolve.
                </p>
            <?php elseif ($warnings > 0): ?>
                <span class="status-chip status-pending"><?php echo $warnings; ?> of 2 warnings</span>
                <p style="font-size:13px;color:var(--muted);margin:10px 0 0 0;line-height:1.5;">
                    You have an active damage warning. Resolve it at the Barangay Hall to keep your account in good standing.
                </p>
            <?php else: ?>
                <span class="status-chip status-approved">Good standing</span>
                <p style="font-size:13px;color:var(--muted);margin:10px 0 0 0;line-height:1.5;">
                    Your account is verified by the Barangay Office and cleared for equipment reservations.
                </p>
            <?php endif; ?>
        </div>
    </aside>
</div>

<?php require_once '../includes/resident_footer.php'; ?>
