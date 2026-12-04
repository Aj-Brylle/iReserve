<?php
require_once '../includes/auth_resident.php';
require_once '../config/database.php';

$resident_id = $_SESSION['resident_id'];

// Fetch Damaged reservations for this resident
$stmt = $pdo->prepare("
    SELECT r.*, e.name as equipment_name, e.image_path
    FROM equipment_reservations r
    JOIN equipment e ON r.equipment_id = e.id
    WHERE r.resident_id = ? AND r.status = 'Damaged'
    ORDER BY r.process_date DESC
");
$stmt->execute([$resident_id]);
$damaged = $stmt->fetchAll();

require_once '../includes/resident_header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">My damaged equipment</h1>
        <p class="page-subtitle">Active damage records assigned to your account and steps to resolve them.</p>
    </div>
</div>

<div class="danger-banner" role="status">
    <i data-lucide="alert-octagon"></i>
    <div>
        <strong>Important:</strong> Items below are marked as damaged. Visit the Barangay Hall to settle repair or replacement obligations. Two warnings automatically block new reservations.
    </div>
</div>

<?php if (empty($damaged)): ?>
    <div class="empty-state">
        <div class="empty-state-icon"><i data-lucide="check-circle-2"></i></div>
        <h2 class="empty-state-title">No damage reports</h2>
        <p class="empty-state-copy">You have no active damaged equipment records. Thank you for taking care of barangay property.</p>
        <a href="equipment.php" class="btn btn-secondary">Browse equipment</a>
    </div>
<?php else: ?>
    <div style="display:flex;flex-direction:column;gap:12px;">
        <?php foreach ($damaged as $dmg): ?>
            <article class="surface-card" style="display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;">
                <div style="display:flex;align-items:center;gap:16px;min-width:0;">
                    <div class="equipment-card-media" style="width:72px;height:72px;border-radius:10px;border:1px solid var(--border);flex-shrink:0;">
                        <?php if (!empty($dmg['image_path'])): ?>
                            <img src="<?php echo htmlspecialchars($base_url . '/' . $dmg['image_path']); ?>" alt="<?php echo htmlspecialchars($dmg['equipment_name']); ?>">
                        <?php else: ?>
                            <i data-lucide="package" style="width:24px;height:24px;"></i>
                        <?php endif; ?>
                    </div>
                    <div>
                        <h2 style="font-size:16px;font-weight:700;margin:0 0 6px 0;"><?php echo htmlspecialchars($dmg['equipment_name']); ?></h2>
                        <div style="display:flex;flex-wrap:wrap;gap:16px;font-size:13px;color:var(--muted);">
                            <span><strong>Quantity:</strong> <?php echo (int)$dmg['quantity']; ?> unit(s)</span>
                            <span><strong>Reported:</strong> <?php echo date('M d, Y', strtotime($dmg['process_date'])); ?></span>
                        </div>
                    </div>
                </div>

                <div style="display:flex;align-items:center;gap:12px;">
                    <span class="status-chip status-damaged">Damaged</span>
                    <a href="dashboard.php" class="btn btn-secondary">Office hours</a>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<section class="surface-card" aria-labelledby="resolveGuideHeading">
    <h2 id="resolveGuideHeading" style="font-size:16px;font-weight:700;margin:0 0 6px 0;">How to resolve a damage report</h2>
    <p style="font-size:14px;color:var(--muted);margin:0 0 16px 0;">Follow these steps to settle your record and clear account warnings:</p>
    <div class="grid grid-3">
        <div class="step-card">
            <span class="step-num">1</span>
            <h3>Visit the Barangay Hall</h3>
            <p>Drop by the Barangay Hall during office hours (Monday - Friday, 8:00 AM - 5:00 PM).</p>
        </div>
        <div class="step-card">
            <span class="step-num">2</span>
            <h3>Present your details</h3>
            <p>Provide a valid ID and reference the damaged equipment item shown above.</p>
        </div>
        <div class="step-card">
            <span class="step-num">3</span>
            <h3>Settle or repair</h3>
            <p>Complete the agreed repair or replacement so the admin can close the record and reset warnings.</p>
        </div>
    </div>
</section>

<?php require_once '../includes/resident_footer.php'; ?>
