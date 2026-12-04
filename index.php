<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'config/database.php';
$base_url = '/IReserve';

// Fetch landing equipment dynamically
$landing_equipment = $pdo->query("SELECT * FROM equipment ORDER BY name ASC LIMIT 6")->fetchAll();

$is_logged_in = isset($_SESSION['user_id']) || isset($_SESSION['admin_id']) || isset($_SESSION['staff_id']);
$is_admin = isset($_SESSION['admin_id']) || isset($_SESSION['staff_id']) || (($_SESSION['role'] ?? '') === 'Admin');
$dash_url = $is_admin ? 'admin/dashboard.php' : 'resident/dashboard.php';
$reserve_url = $is_logged_in ? ($is_admin ? 'admin/equipment.php' : 'resident/equipment.php') : 'login.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>iReserve - Barangay Equipment Reservations</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo $base_url; ?>/assets/css/style.css">
    <script src="https://unpkg.com/lucide@latest"></script>
</head>
<body>

<header class="landing-topbar">
    <div class="landing-topbar-inner">
        <a href="index.php" class="navbar-brand">
            <img src="<?php echo $base_url; ?>/assets/img/MargosLogo.jpg" alt="Barangay Logo">
            <span>iReserve</span>
        </a>

        <nav class="nav-links" id="navLinks" aria-label="Primary navigation">
            <a href="#featured-equipment">Equipment</a>
            <button type="button" class="nav-link-btn" data-modal-open="howItWorksModal">How it works</button>
            <button type="button" class="nav-link-btn" data-modal-open="contactModal">Contact</button>
            <?php if ($is_logged_in): ?>
                <a href="<?php echo $dash_url; ?>" class="btn btn-primary">Access dashboard</a>
            <?php endif; ?>
        </nav>

        <button type="button" id="menuToggle" class="btn-icon-only resident-mobile-toggle" aria-label="Toggle navigation menu" aria-expanded="false" aria-controls="navLinks">
            <i data-lucide="menu"></i>
        </button>
    </div>
</header>

<main class="landing-main">
    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success" role="status">
            <i data-lucide="check-circle"></i>
            <span><?php echo htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?></span>
        </div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error'])): ?>
        <div class="alert alert-error" role="alert">
            <i data-lucide="alert-circle"></i>
            <span><?php echo htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?></span>
        </div>
    <?php endif; ?>

    <!-- Hero + Check Availability -->
    <section class="landing-hero" aria-labelledby="heroHeading">
        <div class="landing-hero-copy">
            <span class="landing-eyebrow">
                <i data-lucide="shield-check" style="width:14px;height:14px;"></i>
                Barangay Equipment Portal
            </span>
            <h1 id="heroHeading" class="hero-display">Borrow barangay equipment, no paperwork.</h1>
            <p class="landing-hero-lead">
                Browse tables, chairs, tents, and community gear online. Reserve your items in minutes and receive SMS updates when they are ready for pick-up at the Barangay Hall.
            </p>
            <div class="landing-hero-cta">
                <?php if (!$is_logged_in): ?>
                    <a href="login.php" class="btn btn-lg btn-hero-accent">Log in</a>
                    <a href="register.php" class="btn btn-lg btn-hero-ghost">Create account</a>
                <?php else: ?>
                    <a href="<?php echo $reserve_url; ?>" class="btn btn-lg btn-hero-accent">Browse inventory</a>
                    <a href="<?php echo $dash_url; ?>" class="btn btn-lg btn-hero-ghost">Open dashboard</a>
                <?php endif; ?>
            </div>
        </div>

        <div class="availability-card">
            <h2>Check availability</h2>
            <form id="availabilityForm" data-no-spinner novalidate>
                <div class="form-group">
                    <label class="form-label" for="availEquipment">Equipment item</label>
                    <select id="availEquipment" class="form-control">
                        <option value="">Select equipment...</option>
                        <?php foreach ($landing_equipment as $eq): ?>
                            <option
                                value="<?php echo (int)$eq['id']; ?>"
                                data-name="<?php echo htmlspecialchars($eq['name']); ?>"
                                data-available="<?php echo (int)$eq['available_stock']; ?>"
                                data-total="<?php echo (int)$eq['total_stock']; ?>"
                            >
                                <?php echo htmlspecialchars($eq['name']); ?> (<?php echo (int)$eq['available_stock']; ?> available)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="date-pair" style="margin-bottom:16px;">
                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label" for="availPickup">Pick-up date</label>
                        <input type="date" id="availPickup" class="form-control">
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label" for="availReturn">Return date</label>
                        <input type="date" id="availReturn" class="form-control">
                    </div>
                </div>

                <button type="submit" class="btn btn-primary btn-lg btn-full">Check availability</button>
            </form>

            <div id="availabilityResult" class="availability-result" role="status" aria-live="polite"></div>
        </div>
    </section>

    <!-- Featured Equipment -->
    <section id="featured-equipment" class="landing-section" aria-labelledby="featuredHeading">
        <div class="landing-section-head">
            <div>
                <h2 id="featuredHeading">Featured equipment</h2>
                <p>Current barangay resources ready for community events and gatherings.</p>
            </div>
            <a href="<?php echo $reserve_url; ?>" class="btn btn-secondary">View all equipment</a>
        </div>

        <?php if (empty($landing_equipment)): ?>
            <div class="empty-state">
                <div class="empty-state-icon"><i data-lucide="package"></i></div>
                <h3 class="empty-state-title">No equipment listed yet</h3>
                <p class="empty-state-copy">Check back soon or contact the Barangay Hall for current inventory availability.</p>
            </div>
        <?php else: ?>
            <div class="equipment-grid">
                <?php foreach ($landing_equipment as $item): ?>
                    <?php
                    $available = (int)$item['available_stock'];
                    $total = (int)$item['total_stock'];
                    ?>
                    <article class="equipment-card">
                        <div class="equipment-card-media">
                            <?php if (!empty($item['image_path'])): ?>
                                <img src="<?php echo htmlspecialchars($base_url . '/' . $item['image_path']); ?>" alt="<?php echo htmlspecialchars($item['name']); ?>">
                            <?php else: ?>
                                <i data-lucide="package" style="width:32px;height:32px;"></i>
                            <?php endif; ?>
                        </div>
                        <div class="equipment-card-body">
                            <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:8px;">
                                <h3 class="equipment-card-title"><?php echo htmlspecialchars($item['name']); ?></h3>
                                <?php if ($available > 0): ?>
                                    <span class="status-chip status-approved">Available</span>
                                <?php else: ?>
                                    <span class="status-chip status-rejected">Out of stock</span>
                                <?php endif; ?>
                            </div>

                            <p class="equipment-card-stock"><?php echo $available; ?> of <?php echo $total; ?> available</p>

                            <p style="font-size:13px;color:var(--muted);margin:0;line-height:1.45;">
                                <?php echo htmlspecialchars($item['description'] ?: 'Available for pickup at the Barangay Hall.'); ?>
                            </p>

                            <div class="equipment-card-actions">
                                <?php if ($available > 0): ?>
                                    <a href="<?php echo $reserve_url; ?>" class="btn btn-secondary btn-full">Reserve now</a>
                                <?php else: ?>
                                    <button type="button" class="btn btn-secondary btn-full" disabled>Out of stock</button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</main>

<!-- Floating How It Works Modal -->
<div id="howItWorksModal" class="modal-backdrop" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="howModalTitle">
    <div class="modal-dialog modal-lg">
        <div class="modal-header">
            <h2 class="modal-title" id="howModalTitle">How it works</h2>
            <button type="button" class="btn-icon-only" data-modal-close aria-label="Close how it works dialog">
                <i data-lucide="x"></i>
            </button>
        </div>
        <div class="modal-body">
            <p style="font-size:14px;color:var(--muted);margin:0 0 16px 0;">Three simple steps from request to return.</p>
            <div class="grid grid-3">
                <div class="step-card">
                    <span class="step-num">1</span>
                    <h3>Pick item and date</h3>
                    <p>Sign in with your approved resident account, add equipment to your request basket, and choose your pick-up and return schedule.</p>
                </div>
                <div class="step-card">
                    <span class="step-num">2</span>
                    <h3>Wait for approval by SMS</h3>
                    <p>Your stock is held while the barangay office reviews your request. You will receive an SMS confirmation once approved.</p>
                </div>
                <div class="step-card">
                    <span class="step-num">3</span>
                    <h3>Pick up and return at the Barangay Hall</h3>
                    <p>Bring your claimant details during office hours (8:00 AM - 5:00 PM) and return all items clean and on time.</p>
                </div>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-modal-close>Close</button>
            <a href="<?php echo $is_logged_in ? $reserve_url : 'register.php'; ?>" class="btn btn-primary">
                <?php echo $is_logged_in ? 'Browse inventory' : 'Create account'; ?>
            </a>
        </div>
    </div>
</div>

<!-- Floating Contact Modal -->
<div id="contactModal" class="modal-backdrop" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="contactModalTitle">
    <div class="modal-dialog modal-lg">
        <div class="modal-header">
            <h2 class="modal-title" id="contactModalTitle">Contact the Barangay Hall</h2>
            <button type="button" class="btn-icon-only" data-modal-close aria-label="Close contact dialog">
                <i data-lucide="x"></i>
            </button>
        </div>
        <div class="modal-body">
            <div class="contact-modal-grid">
                <div class="contact-info-card">
                    <div>
                        <h3 style="color:#FFFFFF;font-size:18px;font-weight:700;margin:0;">Get in touch</h3>
                        <p style="margin-top:8px;">Have questions about equipment reservations, account verification, or community events? Reach our office directly.</p>
                    </div>

                    <div class="contact-detail-list">
                        <div class="contact-detail-item">
                            <i data-lucide="map-pin"></i>
                            <span>Barangay Poblacion, Margosatubig, Zamboanga Del Sur</span>
                        </div>
                        <div class="contact-detail-item">
                            <i data-lucide="phone"></i>
                            <span>+63 945 123 4567</span>
                        </div>
                        <div class="contact-detail-item">
                            <i data-lucide="mail"></i>
                            <span>support@ireserve-barangay.gov.ph</span>
                        </div>
                        <div class="contact-detail-item">
                            <i data-lucide="clock"></i>
                            <span>Monday - Friday, 8:00 AM - 5:00 PM</span>
                        </div>
                    </div>
                </div>

                <div>
                    <h3 style="font-size:18px;font-weight:700;margin:0 0 6px 0;">Send us a message</h3>
                    <p style="font-size:13px;color:var(--muted);margin:0 0 16px 0;">Leave your inquiry below or visit the Barangay Hall for immediate assistance.</p>

                    <div id="contactNotice" class="warning-banner" style="display:none;margin-bottom:16px;" role="status" aria-live="polite">
                        <i data-lucide="info"></i>
                        <span id="contactNoticeText"></span>
                    </div>

                    <form id="contactForm" action="contact.php" method="POST" data-no-spinner>
                        <div class="form-group">
                            <label class="form-label" for="contactName">Your name</label>
                            <input type="text" id="contactName" name="name" class="form-control" placeholder="Juan Dela Cruz" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="contactEmail">Email address</label>
                            <input type="email" id="contactEmail" name="email" class="form-control" placeholder="juan@gmail.com" required>
                        </div>
                        <div class="form-group" style="margin-bottom:16px;">
                            <label class="form-label" for="contactMessage">Message</label>
                            <textarea id="contactMessage" name="message" class="form-control" rows="3" placeholder="How can we help you?" required></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary btn-full">Submit inquiry</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<footer class="landing-footer">
    <div class="landing-footer-inner">
        <strong style="color:#FFFFFF;font-size:15px;">iReserve Barangay System</strong>
        <span>&copy; <?php echo date('Y'); ?> iReserve. All rights reserved.</span>
    </div>
</footer>

<script src="<?php echo $base_url; ?>/assets/js/script.js"></script>
<script>
    (function () {
        const availForm = document.getElementById('availabilityForm');
        const availSelect = document.getElementById('availEquipment');
        const availPickup = document.getElementById('availPickup');
        const availReturn = document.getElementById('availReturn');
        const availResult = document.getElementById('availabilityResult');
        const reserveHref = <?php echo json_encode($reserve_url); ?>;

        if (availForm) {
            availForm.addEventListener('submit', function (e) {
                e.preventDefault();
                const opt = availSelect.options[availSelect.selectedIndex];
                if (!opt || !opt.value) {
                    availResult.className = 'availability-result is-visible is-empty';
                    availResult.innerHTML = '<span>Please select an equipment item first.</span>';
                    return;
                }

                if (availPickup.value && availReturn.value && availReturn.value < availPickup.value) {
                    availResult.className = 'availability-result is-visible is-empty';
                    availResult.innerHTML = '<span>Return date must be on or after the pick-up date.</span>';
                    return;
                }

                const name = opt.getAttribute('data-name') || 'Equipment';
                const available = parseInt(opt.getAttribute('data-available') || '0', 10);
                const total = parseInt(opt.getAttribute('data-total') || '0', 10);

                const esc = function (s) {
                    const d = document.createElement('div');
                    d.textContent = s;
                    return d.innerHTML;
                };

                if (available > 0) {
                    availResult.className = 'availability-result is-visible is-ok';
                    availResult.innerHTML =
                        '<strong>' + available + ' of ' + total + ' units available</strong>' +
                        '<span>' + esc(name) + ' is currently available for reservation.</span>' +
                        '<a href="' + reserveHref + '" class="btn btn-primary" style="margin-top:4px;">Continue to reserve</a>';
                } else {
                    availResult.className = 'availability-result is-visible is-empty';
                    availResult.innerHTML =
                        '<strong>Currently out of stock</strong>' +
                        '<span>All ' + total + ' units of ' + esc(name) + ' are currently reserved or borrowed.</span>';
                }
            });
        }

        const navLinksEl = document.getElementById('navLinks');
        const menuToggleEl = document.getElementById('menuToggle');
        if (navLinksEl) {
            navLinksEl.querySelectorAll('[data-modal-open]').forEach(function (trigger) {
                trigger.addEventListener('click', function () {
                    if (navLinksEl.classList.contains('active')) {
                        navLinksEl.classList.remove('active');
                        if (menuToggleEl) menuToggleEl.setAttribute('aria-expanded', 'false');
                    }
                });
            });
        }

        const contactForm = document.getElementById('contactForm');
        const contactNotice = document.getElementById('contactNotice');
        const contactNoticeText = document.getElementById('contactNoticeText');

        if (contactForm && contactNotice && contactNoticeText) {
            contactForm.addEventListener('submit', function (e) {
                e.preventDefault();
                const name = document.getElementById('contactName').value.trim();
                contactNoticeText.textContent =
                    'Online inquiry delivery is currently unavailable' +
                    (name ? ', ' + name : '') +
                    '. Please reach the Barangay Hall at +63 945 123 4567 or support@ireserve-barangay.gov.ph.';
                contactNotice.style.display = 'flex';
                if (typeof lucide !== 'undefined') lucide.createIcons();
            });
        }
    })();
</script>
</body>
</html>
