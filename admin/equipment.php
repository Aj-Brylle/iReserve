<?php
require_once '../includes/auth_admin.php';
require_any_permission(['can_view_equipment_rules', 'can_manage_inventory_announcements']);
require_once '../config/database.php';
require_once '../includes/csrf.php';
csrf_verify();

$canManageInventory = has_permission('can_manage_inventory_announcements');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$canManageInventory) {
        $_SESSION['error'] = 'View-only access. You do not have permission to modify equipment inventory.';
        header("Location: equipment.php");
        exit;
    }
    if (isset($_POST['action'])) {
        if ($_POST['action'] === 'add') {
            $name = trim($_POST['name']);
            $desc = trim($_POST['description']);
            $stock = (int)$_POST['total_stock'];

            $image_path = null;
            if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
                $upload_dir = '../uploads/equipment/';
                if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
                $file = $_FILES['image'];
                if ($file['size'] > 5 * 1024 * 1024) { $_SESSION['error'] = 'Image too large (max 5MB).'; header("Location: equipment.php"); exit; }
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mime = finfo_file($finfo, $file['tmp_name']);
                finfo_close($finfo);
                $allowed = ['image/jpeg','image/png','image/webp'];
                if (!in_array($mime, $allowed)) { $_SESSION['error'] = 'Invalid image type.'; header("Location: equipment.php"); exit; }
                $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                $new_filename = uniqid('eq_') . '.' . $ext;
                if (move_uploaded_file($file['tmp_name'], $upload_dir . $new_filename)) {
                    $image_path = 'uploads/equipment/' . $new_filename;
                }
            }

            if (!empty($name) && $stock >= 0) {
                $stmt = $pdo->prepare("INSERT INTO equipment (name, description, total_stock, available_stock, image_path) VALUES (?, ?, ?, ?, ?)");
                $stmt->execute([$name, $desc, $stock, $stock, $image_path]);
                $_SESSION['success'] = "Equipment added successfully.";
            } else {
                $_SESSION['error'] = "Valid name and stock are required.";
            }
        } elseif ($_POST['action'] === 'delete') {
            $id = $_POST['id'];
            $stmt = $pdo->prepare("DELETE FROM equipment WHERE id = ?");
            $stmt->execute([$id]);
            $_SESSION['success'] = "Equipment deleted.";
        } elseif ($_POST['action'] === 'restock') {
            $id = $_POST['id'];
            $added = (int)$_POST['quantity'];
            if ($added > 0) {
                $stmt = $pdo->prepare("UPDATE equipment SET total_stock = total_stock + ?, available_stock = available_stock + ? WHERE id = ?");
                $stmt->execute([$added, $added, $id]);
                $_SESSION['success'] = "Stock increased successfully.";
            }
        }
        header("Location: equipment.php");
        exit;
    }
}

$equipment = $pdo->query("SELECT * FROM equipment ORDER BY name ASC")->fetchAll();

require_once '../includes/admin_header.php';
?>

<?php if ($canManageInventory): ?>
<div class="split-panel-grid">
    <!-- Add New Asset Form -->
    <div class="admin-card">
        <h2 style="font-size:18px;font-weight:700;margin:0 0 16px 0;">Add new equipment</h2>
        <form method="POST" action="equipment.php" enctype="multipart/form-data">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="add">

            <div class="form-group">
                <label class="form-label" for="eqName">Asset name</label>
                <input type="text" id="eqName" name="name" class="form-control" required placeholder="e.g. Folding Chair">
            </div>

            <div class="form-group">
                <label class="form-label" for="eqImage">Product image</label>
                <input type="file" id="eqImage" name="image" class="form-control" accept="image/jpeg,image/png,image/webp">
                <p class="form-hint">JPG, PNG, or WEBP, max 5MB.</p>
            </div>

            <div class="form-group">
                <label class="form-label" for="eqStock">Total stock</label>
                <input type="number" id="eqStock" name="total_stock" class="form-control" min="0" required value="1">
            </div>

            <div class="form-group">
                <label class="form-label" for="eqDesc">Description</label>
                <textarea id="eqDesc" name="description" class="form-control" rows="3" placeholder="Additional details..."></textarea>
            </div>

            <button type="submit" class="btn btn-primary btn-full">
                <i data-lucide="plus"></i>
                <span>Save to inventory</span>
            </button>
        </form>
    </div>
<?php else: ?>
<div>
<?php endif; ?>

    <!-- Inventory Table -->
    <div class="table-card">
        <div class="table-header">
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                <div>
                    <h2 style="font-size:16px;font-weight:700;margin:0;">Inventory list</h2>
                    <p style="font-size:13px;color:var(--muted);margin:2px 0 0 0;"><?php echo count($equipment); ?> item(s) registered</p>
                </div>
                <?php if (!$canManageInventory): ?>
                    <span class="status-chip status-returned">View-only access</span>
                <?php endif; ?>
            </div>
            <div>
                <label for="inventorySearch" class="sr-only">Search equipment</label>
                <div class="search-field" style="max-width:280px;">
                    <i data-lucide="search" class="search-icon"></i>
                    <input type="text" id="inventorySearch" class="search-input" placeholder="Search equipment...">
                </div>
            </div>
        </div>

        <?php if (empty($equipment)): ?>
            <div style="padding:40px 24px;text-align:center;">
                <p style="font-size:15px;font-weight:700;color:var(--ink);margin:0 0 4px 0;">No equipment in inventory</p>
                <p style="font-size:14px;color:var(--muted);margin:0;">Use the form on the left to add your first barangay equipment item.</p>
            </div>
        <?php else: ?>
            <table class="admin-table stack-mobile">
                <thead>
                    <tr>
                        <th>Product</th>
                        <th>Total stock</th>
                        <th>Availability</th>
                        <?php if ($canManageInventory): ?>
                            <th>Actions</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($equipment as $item): ?>
                        <?php
                        $availLabel = ((int)$item['available_stock'] <= 0) ? 'out of stock' : 'available';
                        $searchIndex = strtolower(trim($item['name'] . ' ' . ($item['description'] ?? '') . ' ' . $availLabel));
                        ?>
                        <tr data-equipment-row data-search="<?php echo htmlspecialchars($searchIndex); ?>">
                            <td data-label="Product">
                                <div class="item-with-img">
                                    <?php if (!empty($item['image_path'])): ?>
                                        <img src="../<?php echo htmlspecialchars($item['image_path']); ?>" class="item-img" alt="<?php echo htmlspecialchars($item['name']); ?>">
                                    <?php else: ?>
                                        <div class="item-img" style="display:flex;align-items:center;justify-content:center;color:var(--green);">
                                            <i data-lucide="package" style="width:18px;height:18px;"></i>
                                        </div>
                                    <?php endif; ?>
                                    <div class="item-info">
                                        <span class="item-name"><?php echo htmlspecialchars($item['name']); ?></span>
                                        <span class="item-subtext" title="<?php echo htmlspecialchars($item['description']); ?>">
                                            <?php echo htmlspecialchars($item['description'] ?: 'No description'); ?>
                                        </span>
                                    </div>
                                </div>
                            </td>
                            <td data-label="Total stock">
                                <strong><?php echo (int)$item['total_stock']; ?></strong> units
                            </td>
                            <td data-label="Availability">
                                <?php if ((int)$item['available_stock'] <= 0): ?>
                                    <span class="status-chip status-rejected">Out of stock</span>
                                <?php else: ?>
                                    <span class="status-chip status-approved"><?php echo (int)$item['available_stock']; ?> available</span>
                                <?php endif; ?>
                            </td>
                            <?php if ($canManageInventory): ?>
                            <td data-label="Actions">
                                <div class="action-btns">
                                    <form method="POST" action="equipment.php" style="margin:0;display:flex;gap:6px;align-items:center;">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="action" value="restock">
                                        <input type="hidden" name="id" value="<?php echo (int)$item['id']; ?>">
                                        <label for="restock-<?php echo (int)$item['id']; ?>" class="sr-only">Add stock quantity</label>
                                        <input type="number" id="restock-<?php echo (int)$item['id']; ?>" name="quantity" class="form-control" style="width:72px;" min="1" value="1">
                                        <button type="submit" class="btn btn-secondary" aria-label="Restock <?php echo htmlspecialchars($item['name']); ?>" title="Add to stock">
                                            <i data-lucide="plus"></i>
                                            <span>Restock</span>
                                        </button>
                                    </form>

                                    <form method="POST" action="equipment.php" style="margin:0;">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?php echo (int)$item['id']; ?>">
                                        <button type="submit" class="btn-icon-only btn-destructive"
                                            aria-label="Delete <?php echo htmlspecialchars($item['name']); ?>"
                                            title="Delete equipment"
                                            data-confirm="Delete <?php echo htmlspecialchars($item['name']); ?> from inventory? Existing reservation history referencing it will also be removed."
                                            data-confirm-title="Delete equipment"
                                            data-confirm-label="Delete">
                                            <i data-lucide="trash-2"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    <tr id="inventorySearchEmpty" style="display:none;">
                        <td colspan="<?php echo $canManageInventory ? '4' : '3'; ?>" style="text-align:center;padding:32px 16px;color:var(--muted);">No matching equipment found.</td>
                    </tr>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<script>
    (function () {
        const searchInput = document.getElementById('inventorySearch');
        const emptyRow = document.getElementById('inventorySearchEmpty');
        const rows = document.querySelectorAll('tbody tr[data-equipment-row]');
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
