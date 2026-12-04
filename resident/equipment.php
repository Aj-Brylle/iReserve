<?php
require_once '../includes/auth_resident.php';
require_once '../config/database.php';
require_once '../includes/csrf.php';

if (!isset($_SESSION['resident_id'])) {
    $_SESSION['error'] = "You must complete your profile setup before reserving equipment.";
    header("Location: dashboard.php");
    exit;
}

$resident_id = $_SESSION['resident_id'];

// Fetch resident full name for "Myself" claimant option & verification
$resNameStmt = $pdo->prepare("SELECT first_name, middle_name, last_name FROM residents WHERE id = ?");
$resNameStmt->execute([$resident_id]);
$resInfo = $resNameStmt->fetch() ?: ['first_name' => 'Resident', 'middle_name' => '', 'last_name' => ''];
$resident_full_name = trim($resInfo['first_name'] . ' ' . $resInfo['last_name']);

$normalize_name = static function ($name) {
    return strtolower(preg_replace('/\s+/', ' ', trim((string)$name)));
};
$resident_name_variants = array_filter([
    $normalize_name($resInfo['first_name'] . ' ' . $resInfo['last_name']),
    $normalize_name($resInfo['first_name'] . ' ' . ($resInfo['middle_name'] ?? '') . ' ' . $resInfo['last_name']),
    $normalize_name($resInfo['last_name'] . ', ' . $resInfo['first_name'])
]);

// Initialize cart if not exists
if (!isset($_SESSION['reservation_cart'])) {
    $_SESSION['reservation_cart'] = [];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        $action = $_POST['action'];

        if ($action === 'add') {
            $equipment_id = $_POST['equipment_id'];
            $qty = (int)$_POST['quantity'];

            $stmt = $pdo->prepare("SELECT available_stock FROM equipment WHERE id = ?");
            $stmt->execute([$equipment_id]);
            $eq = $stmt->fetch();

            if ($eq && $qty > 0) {
                $current_qty = $_SESSION['reservation_cart'][$equipment_id] ?? 0;
                $new_qty = $current_qty + $qty;
                if ($new_qty <= $eq['available_stock']) {
                    $_SESSION['reservation_cart'][$equipment_id] = $new_qty;
                    $_SESSION['success'] = "Added to request list.";
                } else {
                    $_SESSION['error'] = "Total requested quantity exceeds available stock.";
                }
            } else {
                $_SESSION['error'] = "Invalid equipment or quantity.";
            }
            header("Location: equipment.php");
            exit;

        } elseif ($action === 'remove') {
            $equipment_id = $_POST['equipment_id'];
            if (isset($_SESSION['reservation_cart'][$equipment_id])) {
                unset($_SESSION['reservation_cart'][$equipment_id]);
                $_SESSION['success'] = "Removed from request list.";
            }
            header("Location: equipment.php");
            exit;

        } elseif ($action === 'checkout') {
            // Check if user is blocked
            $uStmt = $pdo->prepare("SELECT status FROM users WHERE id = ?");
            $uStmt->execute([$_SESSION['user_id']]);
            if ($uStmt->fetchColumn() === 'Blocked') {
                $_SESSION['error'] = "Your account is BLOCKED due to unresolved damage. Please visit the office.";
                header("Location: equipment.php");
                exit;
            }

            $claimant_type = ($_POST['claimant_type'] ?? 'self') === 'other' ? 'other' : 'self';
            $claimant = $claimant_type === 'self'
                ? $resident_full_name
                : trim($_POST['claimant_name'] ?? '');
            $borrow_date = $_POST['borrow_date'] ?? '';
            $return_date = $_POST['return_date'] ?? '';

            $claimant_valid_id_path = null;
            $created_enc_abs = null;

            if (empty($_SESSION['reservation_cart'])) {
                $_SESSION['error'] = "Your request list is empty.";
            } elseif (empty($claimant) || empty($borrow_date) || empty($return_date)) {
                $_SESSION['error'] = "All fields (Claimant, Borrow Date, Return Date) are required.";
            } else {
                $is_same_as_user = ($claimant_type === 'self') || in_array($normalize_name($claimant), $resident_name_variants, true);

                try {
                    if (!$is_same_as_user) {
                        if (!isset($_FILES['claimant_valid_id']) || $_FILES['claimant_valid_id']['error'] !== UPLOAD_ERR_OK) {
                            throw new Exception("A valid ID image is required when the claimant is not you.");
                        }

                        $file = $_FILES['claimant_valid_id'];
                        if ($file['size'] > 5 * 1024 * 1024) {
                            throw new Exception("Claimant valid ID image is too large. Maximum 5MB allowed.");
                        }

                        $finfo = new finfo(FILEINFO_MIME_TYPE);
                        $mime = $finfo->file($file['tmp_name']);
                        $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
                        if (!in_array($mime, $allowedMimes, true)) {
                            throw new Exception("Invalid valid ID file type. Only JPG, PNG, and WEBP images are allowed.");
                        }

                        $uploadDir = '../uploads/valid_ids/';
                        if (!is_dir($uploadDir)) {
                            mkdir($uploadDir, 0777, true);
                        }

                        $extMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
                        $ext = $extMap[$mime] ?? strtolower(pathinfo($file['name'], PATHINFO_EXTENSION) ?: 'jpg');
                        $uniqueName = uniqid('claimant_') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                        $absTmp = $uploadDir . $uniqueName;
                        $absEnc = $absTmp . '.enc';

                        if (!move_uploaded_file($file['tmp_name'], $absTmp)) {
                            throw new Exception("Failed to save the claimant valid ID image.");
                        }

                        require_once '../includes/encryption.php';
                        encrypt_file($absTmp, $absEnc);
                        @unlink($absTmp);

                        $created_enc_abs = $absEnc;
                        $claimant_valid_id_path = 'uploads/valid_ids/' . $uniqueName . '.enc';
                    }

                    $pdo->beginTransaction();
                    $success_count = 0;
                    foreach ($_SESSION['reservation_cart'] as $equipment_id => $qty) {
                        $stmt = $pdo->prepare("SELECT available_stock FROM equipment WHERE id = ? FOR UPDATE");
                        $stmt->execute([$equipment_id]);
                        $eq = $stmt->fetch();

                        if ($eq && $eq['available_stock'] >= $qty) {
                            $pdo->prepare("UPDATE equipment SET available_stock = available_stock - ? WHERE id = ?")->execute([$qty, $equipment_id]);

                            $stmt = $pdo->prepare("INSERT INTO equipment_reservations (resident_id, equipment_id, quantity, claimant_name, claimant_valid_id_path, borrow_date, return_date) VALUES (?, ?, ?, ?, ?, ?, ?)");
                            $stmt->execute([$resident_id, $equipment_id, $qty, $claimant, $claimant_valid_id_path, $borrow_date, $return_date]);
                            $success_count++;
                        }
                    }
                    if ($success_count > 0) {
                        $pdo->commit();
                        $_SESSION['reservation_cart'] = [];
                        $_SESSION['success'] = "Reservation submitted successfully ($success_count items).";
                    } else {
                        $pdo->rollBack();
                        if ($created_enc_abs && file_exists($created_enc_abs)) {
                            @unlink($created_enc_abs);
                        }
                        $_SESSION['error'] = "Failed to reserve any items. Stock may have changed.";
                    }
                } catch (Exception $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    if ($created_enc_abs && file_exists($created_enc_abs)) {
                        @unlink($created_enc_abs);
                    }
                    $_SESSION['error'] = $e->getMessage() ?: "Error during checkout.";
                }
            }
            header("Location: equipment.php");
            exit;
        }
    }
}

// Fetch all equipment
$equipment = $pdo->query("SELECT * FROM equipment ORDER BY name ASC")->fetchAll();

$equipment_map = [];
foreach ($equipment as $item) {
    $equipment_map[$item['id']] = $item;
}

$cart_total_units = 0;
foreach ($_SESSION['reservation_cart'] as $c_qty) {
    $cart_total_units += (int)$c_qty;
}

require_once '../includes/resident_header.php';
$is_blocked = ($resident_account_status === 'Blocked' || $resident_warnings >= 2);
?>

<div class="catalog-layout">
    <!-- Left: Equipment Catalog -->
    <section class="catalog-main" aria-labelledby="catalogTitle">
        <div class="page-header">
            <div>
                <h1 class="page-title" id="catalogTitle">Equipment</h1>
                <p class="page-subtitle">Browse available barangay items and add them to your request basket.</p>
            </div>
        </div>

        <?php if ($is_blocked): ?>
            <div class="danger-banner" role="alert">
                <i data-lucide="shield-off"></i>
                <div>
                    <strong>Account blocked:</strong> You have <?php echo (int)$resident_warnings; ?> of 2 damage warnings and cannot submit new reservations until unresolved damage records are settled at the Barangay Hall.
                </div>
            </div>
        <?php elseif ($resident_warnings > 0): ?>
            <div class="warning-banner" role="status">
                <i data-lucide="alert-triangle"></i>
                <div>
                    <strong>Damage warning (<?php echo (int)$resident_warnings; ?> of 2):</strong> Please settle your active <a href="my_damaged.php" style="color:inherit;text-decoration:underline;font-weight:700;">damage record</a> at the Barangay Hall. A second warning will automatically block reservations.
                </div>
            </div>
        <?php endif; ?>

        <div>
            <label for="equipmentSearch" class="sr-only">Search equipment</label>
            <div class="search-field">
                <i data-lucide="search" class="search-icon"></i>
                <input type="text" id="equipmentSearch" class="search-input" placeholder="Search equipment by name...">
            </div>
        </div>

        <?php if (empty($equipment)): ?>
            <div class="empty-state">
                <div class="empty-state-icon"><i data-lucide="package"></i></div>
                <h2 class="empty-state-title">No equipment in inventory</h2>
                <p class="empty-state-copy">There are currently no items available for reservation. Please check back later.</p>
            </div>
        <?php else: ?>
            <div class="equipment-grid" id="equipmentGrid">
                <?php foreach ($equipment as $item): ?>
                    <?php
                    $available = (int)$item['available_stock'];
                    $total = (int)$item['total_stock'];
                    $in_cart = (int)($_SESSION['reservation_cart'][$item['id']] ?? 0);
                    $can_add_more = ($available > $in_cart);
                    ?>
                    <article class="equipment-card" data-name="<?php echo htmlspecialchars(strtolower($item['name'])); ?>">
                        <div class="equipment-card-media">
                            <?php if (!empty($item['image_path'])): ?>
                                <img src="<?php echo htmlspecialchars($base_url . '/' . $item['image_path']); ?>" alt="<?php echo htmlspecialchars($item['name']); ?>">
                            <?php else: ?>
                                <i data-lucide="package" style="width:28px;height:28px;"></i>
                            <?php endif; ?>
                        </div>
                        <div class="equipment-card-body">
                            <div>
                                <h2 class="equipment-card-title"><?php echo htmlspecialchars($item['name']); ?></h2>
                                <p class="equipment-card-stock"><?php echo $available; ?> of <?php echo $total; ?> available</p>
                            </div>

                            <div class="equipment-card-actions">
                                <?php if ($available > 0): ?>
                                    <form method="POST" action="equipment.php" style="margin:0;">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="action" value="add">
                                        <input type="hidden" name="equipment_id" value="<?php echo (int)$item['id']; ?>">
                                        <input type="hidden" name="quantity" value="1">
                                        <button type="submit" class="btn btn-secondary btn-full" <?php echo !$can_add_more ? 'disabled' : ''; ?>>
                                            <i data-lucide="plus"></i>
                                            <span><?php echo $in_cart > 0 ? 'Add another (' . $in_cart . ' in basket)' : 'Add to basket'; ?></span>
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <button type="button" class="btn btn-secondary btn-full" disabled>Out of stock</button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>

            <div id="searchEmptyState" class="empty-state" style="display:none;">
                <div class="empty-state-icon"><i data-lucide="search"></i></div>
                <h2 class="empty-state-title">No matching equipment</h2>
                <p class="empty-state-copy">Try clearing your search term to see all available barangay equipment.</p>
            </div>
        <?php endif; ?>
    </section>

    <!-- Right: Sticky Request Basket (Bottom Sheet under 900px) -->
    <aside class="basket-card basket-sheet" id="requestBasket" aria-label="Request basket">
        <div class="basket-header">
            <h2 class="basket-title">
                <i data-lucide="shopping-basket" style="width:18px;height:18px;color:var(--green);"></i>
                <span>Request basket</span>
                <span class="status-chip status-approved" style="margin-left:4px;"><?php echo $cart_total_units; ?></span>
            </h2>
            <button type="button" class="btn btn-secondary basket-sheet-toggle" id="basketSheetToggle" aria-expanded="false" aria-controls="basketSheetBody">
                <span>Details</span>
                <i data-lucide="chevron-up"></i>
            </button>
        </div>

        <div class="basket-sheet-body" id="basketSheetBody">
            <?php if (empty($_SESSION['reservation_cart'])): ?>
                <div style="text-align:center;padding:20px 8px;">
                    <p style="font-size:14px;color:var(--muted);margin:0;">Your basket is empty. Add items from the catalog to start a request.</p>
                </div>
            <?php else: ?>
                <div class="basket-items" style="margin-bottom:16px;">
                    <?php foreach ($_SESSION['reservation_cart'] as $id => $qty):
                        $eq_item = $equipment_map[$id] ?? ['name' => 'Unknown item', 'available_stock' => 0];
                        $max_stock = (int)($eq_item['available_stock'] ?? 0);
                    ?>
                        <div class="basket-item">
                            <div style="min-width:0;">
                                <div class="basket-item-name"><?php echo htmlspecialchars($eq_item['name']); ?></div>
                                <div class="basket-item-sub"><?php echo $max_stock; ?> available</div>
                            </div>

                            <div class="stepper">
                                <form method="POST" action="equipment.php" style="margin:0;">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="action" value="remove">
                                    <input type="hidden" name="equipment_id" value="<?php echo (int)$id; ?>">
                                    <button type="submit" class="stepper-btn" aria-label="Remove <?php echo htmlspecialchars($eq_item['name']); ?> from basket" title="Remove item from basket">
                                        <i data-lucide="minus" style="width:16px;height:16px;"></i>
                                    </button>
                                </form>

                                <span class="stepper-count" aria-label="Quantity"><?php echo (int)$qty; ?></span>

                                <form method="POST" action="equipment.php" style="margin:0;">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="action" value="add">
                                    <input type="hidden" name="equipment_id" value="<?php echo (int)$id; ?>">
                                    <input type="hidden" name="quantity" value="1">
                                    <button type="submit" class="stepper-btn" aria-label="Add one more <?php echo htmlspecialchars($eq_item['name']); ?>" <?php echo ((int)$qty >= $max_stock) ? 'disabled' : ''; ?>>
                                        <i data-lucide="plus" style="width:16px;height:16px;"></i>
                                    </button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <form method="POST" action="equipment.php" enctype="multipart/form-data" style="border-top:1px solid var(--border);padding-top:16px;">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="checkout">

                    <div class="form-group">
                        <span class="form-label">Who will pick this up?</span>
                        <div class="claimant-mode-grid" role="radiogroup" aria-label="Claimant selection">
                            <label class="claimant-option">
                                <input type="radio" name="claimant_type" value="self" checked <?php echo $is_blocked ? 'disabled' : ''; ?>>
                                <span>Myself</span>
                            </label>
                            <label class="claimant-option">
                                <input type="radio" name="claimant_type" value="other" <?php echo $is_blocked ? 'disabled' : ''; ?>>
                                <span>Someone else</span>
                            </label>
                        </div>
                    </div>

                    <div id="selfClaimantNote" class="claimant-self-note">
                        Picking up as <strong><?php echo htmlspecialchars($resident_full_name); ?></strong> — just bring your ID.
                    </div>

                    <div id="otherClaimantFields" style="display:none;">
                        <div class="form-group">
                            <label class="form-label" for="claimantName">Claimant name</label>
                            <input type="text" id="claimantName" name="claimant_name" class="form-control" placeholder="Full name of person picking up" <?php echo $is_blocked ? 'disabled' : ''; ?>>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="claimantValidId">Claimant valid ID</label>
                            <input type="file" id="claimantValidId" name="claimant_valid_id" class="form-control" accept="image/jpeg,image/png,image/webp" <?php echo $is_blocked ? 'disabled' : ''; ?>>
                            <p class="form-hint">Required when someone else picks up — they must also bring their valid ID upon pick-up. JPG, PNG, or WEBP, max 5MB.</p>
                            <div class="id-preview-box" id="claimantIdPreviewBox" style="min-height:92px;">
                                <span class="id-preview-placeholder">
                                    <i data-lucide="image" style="width:16px;height:16px;"></i>
                                    <span>Claimant ID preview</span>
                                </span>
                                <img id="claimantIdPreviewImg" alt="Claimant valid ID preview">
                            </div>
                        </div>
                    </div>

                    <div class="date-pair" style="margin-bottom:16px;">
                        <div class="form-group" style="margin-bottom:0;">
                            <label class="form-label" for="borrowDate">Pick-up date</label>
                            <input type="datetime-local" id="borrowDate" name="borrow_date" class="form-control" required <?php echo $is_blocked ? 'disabled' : ''; ?>>
                        </div>
                        <div class="form-group" style="margin-bottom:0;">
                            <label class="form-label" for="returnDate">Return date</label>
                            <input type="datetime-local" id="returnDate" name="return_date" class="form-control" required <?php echo $is_blocked ? 'disabled' : ''; ?>>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary btn-lg btn-full" <?php echo $is_blocked ? 'disabled' : ''; ?>>
                        Submit request
                    </button>

                    <p class="basket-note" style="margin-top:10px;">
                        Stock is held once you submit. You will get an SMS when the admin approves.
                    </p>
                </form>
            <?php endif; ?>
        </div>
    </aside>
</div>

<script>
    (function () {
        const searchInput = document.getElementById('equipmentSearch');
        const grid = document.getElementById('equipmentGrid');
        const emptyNotice = document.getElementById('searchEmptyState');

        if (searchInput && grid) {
            searchInput.addEventListener('input', function (e) {
                const term = e.target.value.trim().toLowerCase();
                let visibleCount = 0;
                grid.querySelectorAll('.equipment-card').forEach(function (card) {
                    const name = card.getAttribute('data-name') || '';
                    const match = name.indexOf(term) !== -1;
                    card.style.display = match ? 'flex' : 'none';
                    if (match) visibleCount++;
                });
                if (emptyNotice) {
                    emptyNotice.style.display = visibleCount === 0 ? 'flex' : 'none';
                }
            });
        }

        const basket = document.getElementById('requestBasket');
        const sheetToggle = document.getElementById('basketSheetToggle');
        if (basket && sheetToggle) {
            sheetToggle.addEventListener('click', function () {
                const expanded = basket.classList.toggle('is-expanded');
                sheetToggle.setAttribute('aria-expanded', expanded ? 'true' : 'false');
                const icon = sheetToggle.querySelector('svg, i');
                if (icon) {
                    icon.setAttribute('data-lucide', expanded ? 'chevron-down' : 'chevron-up');
                    if (typeof lucide !== 'undefined') lucide.createIcons();
                }
            });
        }

        const claimantRadios = document.querySelectorAll('input[name="claimant_type"]');
        const selfNote = document.getElementById('selfClaimantNote');
        const otherFields = document.getElementById('otherClaimantFields');
        const claimantNameInput = document.getElementById('claimantName');
        const claimantIdInput = document.getElementById('claimantValidId');
        const isBlocked = <?php echo $is_blocked ? 'true' : 'false'; ?>;

        function syncClaimantMode() {
            const selected = document.querySelector('input[name="claimant_type"]:checked');
            const isOther = selected && selected.value === 'other';
            if (selfNote) selfNote.style.display = isOther ? 'none' : 'block';
            if (otherFields) otherFields.style.display = isOther ? 'block' : 'none';
            if (claimantNameInput) claimantNameInput.required = !isBlocked && isOther;
            if (claimantIdInput) claimantIdInput.required = !isBlocked && isOther;
        }

        if (claimantRadios.length > 0) {
            claimantRadios.forEach(function (radio) {
                radio.addEventListener('change', syncClaimantMode);
            });
            syncClaimantMode();
        }

        const previewBox = document.getElementById('claimantIdPreviewBox');
        const previewImg = document.getElementById('claimantIdPreviewImg');
        if (claimantIdInput && previewBox && previewImg) {
            claimantIdInput.addEventListener('change', function () {
                const file = claimantIdInput.files && claimantIdInput.files[0];
                if (!file) {
                    previewBox.classList.remove('has-image');
                    previewImg.removeAttribute('src');
                    return;
                }
                const reader = new FileReader();
                reader.onload = function (ev) {
                    previewImg.src = ev.target.result;
                    previewBox.classList.add('has-image');
                };
                reader.readAsDataURL(file);
            });
        }
    })();
</script>

<?php require_once '../includes/resident_footer.php'; ?>
