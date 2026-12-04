<?php
require_once '../includes/auth_admin.php';
require_permission('can_view_reports_audit');
require_once '../config/database.php';

if (isset($_GET['export'])) {
    $type = $_GET['export'];

    if ($type === 'residents') {
        require_admin_only();
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="barangay_residents_'.date('Ymd').'.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['ID', 'First Name', 'Middle Name', 'Last Name', 'Date of Birth', 'Gender', 'Contact Number', 'Address', 'Household Info', 'Created At', 'Linked Email']);

        $stmt = $pdo->query("SELECT r.*, u.username FROM residents r LEFT JOIN users u ON r.user_id = u.id ORDER BY r.last_name, r.first_name");
        while ($row = $stmt->fetch()) {
            fputcsv($out, [
                $row['id'], $row['first_name'], $row['middle_name'], $row['last_name'],
                $row['date_of_birth'], $row['gender'], $row['contact_number'], $row['address'],
                $row['household_info'], $row['created_at'], $row['email'] ?? ($row['username'] ?? 'N/A')
            ]);
        }
        fclose($out);
        exit;

    } elseif ($type === 'requests') {
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="equipment_reservations_'.date('Ymd').'.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Order ID', 'Resident Name', 'Claimant', 'Equipment Items', 'Status', 'Date Requested', 'Pick-up Date', 'Return Date', 'Date Processed']);

        $stmt = $pdo->query("
            SELECT 
                r.id, 
                CONCAT(res.last_name, ', ', res.first_name) as resident_fullname,
                r.claimant_name,
                GROUP_CONCAT(CONCAT(e.name, ' (x', r.quantity, ')')) as equipment_items,
                r.status,
                r.request_date,
                r.borrow_date,
                r.return_date,
                r.process_date
            FROM equipment_reservations r 
            JOIN residents res ON r.resident_id = res.id 
            JOIN equipment e ON r.equipment_id = e.id
            GROUP BY r.resident_id, r.request_date, r.status, r.claimant_name
            ORDER BY r.request_date DESC
        ");
        while ($row = $stmt->fetch()) {
            fputcsv($out, [
                $row['id'],
                $row['resident_fullname'],
                $row['claimant_name'] ?: 'Self',
                $row['equipment_items'],
                $row['status'],
                $row['request_date'],
                $row['borrow_date'] ?: 'N/A',
                $row['return_date'] ?: 'N/A',
                $row['process_date'] ?? 'N/A'
            ]);
        }
        fclose($out);
        exit;
    }
}

require_once '../includes/admin_header.php';
?>

<div class="grid <?php echo is_super_admin() ? 'grid-2' : ''; ?>">
    <?php if (is_super_admin()): ?>
    <div class="admin-card" style="display:flex;flex-direction:column;justify-content:space-between;gap:16px;">
        <div>
            <div style="width:48px;height:48px;border-radius:12px;background:var(--green-soft);color:var(--green);display:flex;align-items:center;justify-content:center;margin-bottom:14px;">
                <i data-lucide="users" style="width:24px;height:24px;"></i>
            </div>
            <h2 style="font-size:18px;font-weight:700;margin:0 0 6px 0;">Residents database</h2>
            <p style="font-size:14px;color:var(--muted);line-height:1.55;margin:0;">
                Download a CSV file containing all registered resident demographic details, addresses, and contact numbers.
            </p>
        </div>
        <a href="reports.php?export=residents" class="btn btn-primary">
            <i data-lucide="download"></i>
            <span>Export residents CSV</span>
        </a>
    </div>
    <?php endif; ?>

    <div class="admin-card" style="display:flex;flex-direction:column;justify-content:space-between;gap:16px;">
        <div>
            <div style="width:48px;height:48px;border-radius:12px;background:var(--warning-bg);color:var(--warning-chip-text);display:flex;align-items:center;justify-content:center;margin-bottom:14px;">
                <i data-lucide="file-spreadsheet" style="width:24px;height:24px;"></i>
            </div>
            <h2 style="font-size:18px;font-weight:700;margin:0 0 6px 0;">Equipment reservations</h2>
            <p style="font-size:14px;color:var(--muted);line-height:1.55;margin:0;">
                Download a grouped log of all equipment reservations, claimants, pick-up/return dates, and fulfillment statuses.
            </p>
        </div>
        <a href="reports.php?export=requests" class="btn btn-secondary">
            <i data-lucide="download"></i>
            <span>Export reservations CSV</span>
        </a>
    </div>
</div>

<div class="warning-banner" role="note">
    <i data-lucide="info"></i>
    <div>
        <strong>Data privacy notice:</strong> Exported CSV files contain personal resident records. Store and handle downloaded files in accordance with local data privacy policies.
    </div>
</div>

<?php require_once '../includes/admin_footer.php'; ?>
