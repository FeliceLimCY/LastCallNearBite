<?php
require_once __DIR__ . '/../base.php';

// Block vendors from accessing consumer pages
redirectVendorToDashboard();

// Get and validate vendorId from URL parameter
$vendor_id = isset($_GET['vendorId']) ? intval($_GET['vendorId']) : 0;

if ($vendor_id <= 0) {
    redirect('home.php');
}

// Fetch vendor details + uploaded shop avatar from users
try {
    $stmt_vendor = $pdo->prepare("
        SELECT v.*, u.avatar
        FROM vendors v
        JOIN users u ON v.vendorId = u.userId
        WHERE v.vendorId = ?
    ");
    $stmt_vendor->execute([$vendor_id]);
    $vendor = $stmt_vendor->fetch();

    if (!$vendor) {
        die("<p style='text-align:center; padding:50px;'>Vendor store not found.</p>");
    }

    // Fetch active surplus items for this vendor
    $stmt_items = $pdo->prepare("
        SELECT i.*, c.categoryName 
        FROM items i
        JOIN categories c ON i.categoryId = c.categoryId
        WHERE i.vendorId = ? AND i.itemStatus = 'Active' AND i.availableQty > 0
    ");
    $stmt_items->execute([$vendor_id]);
    $items = $stmt_items->fetchAll();

} catch (PDOException $e) {
    die("Database Error: " . htmlspecialchars($e->getMessage()));
}

// Pre-fill existing quantities if consumer already has pending items for this vendor
$existingCartItems = [];
if (
    isset($_SESSION['pending_reservation']['vendorId'])
    && (int) $_SESSION['pending_reservation']['vendorId'] === $vendor_id
) {
    $existingCartItems = $_SESSION['pending_reservation']['items'] ?? [];
}

// Handle Review Reservation submission
if (is_post()) {
    $rawQtys = $_POST['qtys'] ?? [];
    $selectedItems = [];

    foreach ($items as $item) {
        $id = (int) $item['itemId'];
        $maxQty = (int) $item['availableQty'];
        $reqQty = isset($rawQtys[$id]) ? intval($rawQtys[$id]) : 0;

        if ($reqQty > 0) {
            if ($reqQty > $maxQty) {
                $reqQty = $maxQty;
            }
            $selectedItems[$id] = [
                'itemId'    => $id,
                'itemName'  => $item['itemName'],
                'discPrice' => (float) $item['discPrice'],
                'oriPrice'  => (float) $item['oriPrice'],
                'qty'       => $reqQty,
                'maxQty'    => $maxQty,
                'itemPhoto' => $item['itemPhoto'] ?? '',
            ];
        }
    }

    if (empty($selectedItems)) {
        unset($_SESSION['pending_reservation']);
        $_err['reservation'] = 'Please select at least 1 portion before reviewing your reservation.';
    } else {
        $_SESSION['pending_reservation'] = [
            'vendorId'  => (int) $vendor['vendorId'],
            'storeName' => $vendor['storeName'],
            'storeAdd'  => $vendor['storeAdd'],
            'items'     => $selectedItems,
        ];
        redirect('reviewReservation.php');
    }
}

$_title = htmlspecialchars($vendor['storeName']) . ' - Storefront';
$_css[] = '/LastCallNearBite/Main/css/storefront.css';

include __DIR__ . '/../Header/header.php';
?>

<div class="storefront-container">
    <!-- Navigation back -->
    <div class="nav-back-bar">
        <a href="home.php" class="btn-back">&larr; Back to Home</a>
    </div>

    <!-- Vendor Profile Banner Card -->
    <div class="store-banner-card">
        <?php
            $avatarFile = trim((string) ($vendor['avatar'] ?? ''));
            $serverAvatarPath = __DIR__ . '/uploads/' . $avatarFile;
            $webAvatarUrl = '/LastCallNearBite/Main/uploads/' . rawurlencode($avatarFile);
            $hasShopLogo = ($avatarFile !== '' && is_file($serverAvatarPath));
        ?>
        <?php if ($hasShopLogo): ?>
            <img src="<?= htmlspecialchars($webAvatarUrl) ?>" alt="<?= htmlspecialchars($vendor['storeName']) ?> Logo" class="shop-logo-img">
        <?php else: ?>
            <div class="shop-logo-placeholder">[ Shop Logo ]</div>
        <?php endif; ?>

        <div class="store-info-details">
            <h1><?= htmlspecialchars($vendor['storeName']) ?></h1>
            <p class="store-address"><?= htmlspecialchars($vendor['storeAdd']) ?></p>
            <div class="store-badges">
                <span class="badge-halal"><?= htmlspecialchars($vendor['halalStatus']) ?></span>
                <span class="badge-time">Pickup Window: <?= htmlspecialchars(formatShortTime($vendor['openingTime'])) ?> - <?= htmlspecialchars(formatShortTime($vendor['closingTime'])) ?> Today</span>
            </div>
        </div>
    </div>

    <?php if (err('reservation') !== ''): ?>
        <div class="reservation-error-banner"><?= htmlspecialchars(err('reservation')) ?></div>
    <?php endif; ?>

    <h2 class="section-heading">Available Surplus Batches for Collection Today</h2>

    <form method="post" id="storefront-reservation-form">
        <!-- Surplus Items Grid -->
        <div class="storefront-items-grid">
            <?php if ($items): ?>
                <?php foreach ($items as $item): ?>
                    <?php
                        $itemId = (int) $item['itemId'];
                        $maxQty = (int) $item['availableQty'];
                        $savedQty = isset($existingCartItems[$itemId]['qty']) ? (int) $existingCartItems[$itemId]['qty'] : 0;
                        $initialQty = max(0, min($savedQty, $maxQty));

                        $discount_pct = ($item['oriPrice'] > 0)
                            ? round((($item['oriPrice'] - $item['discPrice']) / $item['oriPrice']) * 100)
                            : 0;
                        $photoUrl = vendorPhotoUrl($item['itemPhoto'] ?? '');

                        $stmt_ing = $pdo->prepare("
                            SELECT ing.ingredientName, ing.allergenNote 
                            FROM ingredient_lists il 
                            JOIN ingredients ing ON il.ingredientId = ing.ingredientId 
                            WHERE il.itemId = ?
                        ");
                        $stmt_ing->execute([$itemId]);
                        $ingredients = $stmt_ing->fetchAll();
                    ?>
                    <div class="store-item-card">
                        <?php if ($photoUrl): ?>
                            <img src="<?= htmlspecialchars($photoUrl) ?>" alt="<?= htmlspecialchars($item['itemName']) ?>" class="item-img">
                        <?php else: ?>
                            <div class="item-img-placeholder">[ Food Photo ]</div>
                        <?php endif; ?>

                        <div class="item-card-body">
                            <span class="item-cat-label"><?= htmlspecialchars($item['categoryName']) ?></span>
                            <h3><?= htmlspecialchars($item['itemName']) ?></h3>
                            
                            <div class="pricing-badge">
                                <span class="current-price"><?= htmlspecialchars(formatRM($item['discPrice'])) ?></span>
                                <span class="original-price"><?= htmlspecialchars(formatRM($item['oriPrice'])) ?></span>
                                <span class="discount-tag"><?= $discount_pct ?>% OFF</span>
                            </div>

                            <!-- Ingredients & Allergens Box -->
                            <div class="ingredients-box">
                                <p class="ingredients-text">
                                    <strong>Ingredients:</strong> 
                                    <?php
                                    if ($ingredients) {
                                        $ing_names = array_column($ingredients, 'ingredientName');
                                        echo htmlspecialchars(implode(', ', $ing_names));
                                    } else {
                                        echo "Standard bakery ingredients.";
                                    }
                                    ?>
                                </p>
                                <?php
                                $allergens = array_filter($ingredients, function($i) { return !empty($i['allergenNote']); });
                                if ($allergens):
                                ?>
                                    <p class="allergen-warning">
                                        ⚠️ <strong>Contains:</strong> <?= htmlspecialchars(implode(', ', array_column($allergens, 'allergenNote'))) ?>
                                    </p>
                                <?php endif; ?>
                            </div>

                            <div class="item-footer-row">
                                <span class="stock-left">Left: <strong><?= $maxQty ?> portions</strong></span>
                                
                                <!-- Quantity Stepper Controls -->
                                <div class="qty-stepper">
                                    <button type="button" onclick="adjustQty(<?= $itemId ?>, -1, 0, <?= $maxQty ?>)">-</button>
                                    <input
                                        type="number"
                                        id="qty-<?= $itemId ?>"
                                        name="qtys[<?= $itemId ?>]"
                                        data-price="<?= htmlspecialchars((string) (float) $item['discPrice']) ?>"
                                        value="<?= $initialQty ?>"
                                        min="0"
                                        max="<?= $maxQty ?>"
                                        readonly
                                    >
                                    <button type="button" onclick="adjustQty(<?= $itemId ?>, 1, 0, <?= $maxQty ?>)">+</button>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <p class="no-store-items">No active surplus items available from this store at the moment.</p>
            <?php endif; ?>
        </div>

        <!-- Sticky Bottom Selection Summary Bar -->
        <div class="sticky-cart-bar">
            <div class="cart-summary-content">
                <span>Selected from <strong><?= htmlspecialchars($vendor['storeName']) ?></strong></span>
                <div class="cart-totals">
                    <span id="summary-count">0 Items</span> • <span id="summary-total">Total: RM 0.00</span>
                </div>
                <button type="submit" id="review-reservation-btn" class="btn-review-cart" disabled>Review Reservation &rarr;</button>
            </div>
        </div>
    </form>
</div>

<script>
    function adjustQty(itemId, change, min, max) {
        const input = document.getElementById('qty-' + itemId);
        const currentVal = parseInt(input.value, 10) || 0;
        const newVal = currentVal + change;

        if (newVal >= min && newVal <= max) {
            input.value = newVal;
            updateSummaryBar();
        }
    }

    function updateSummaryBar() {
        let totalItems = 0;
        let totalPrice = 0;

        document.querySelectorAll('.qty-stepper input').forEach(input => {
            const qty = parseInt(input.value, 10) || 0;
            const unitPrice = parseFloat(input.getAttribute('data-price')) || 0;
            if (qty > 0) {
                totalItems += qty;
                totalPrice += qty * unitPrice;
            }
        });

        document.getElementById('summary-count').innerText = totalItems + (totalItems === 1 ? ' Item' : ' Items');
        document.getElementById('summary-total').innerText = 'Total: RM ' + totalPrice.toFixed(2);

        const btn = document.getElementById('review-reservation-btn');
        if (totalItems > 0) {
            btn.removeAttribute('disabled');
            btn.style.backgroundColor = '#198754';
        } else {
            btn.setAttribute('disabled', 'true');
            btn.style.backgroundColor = '#6c757d';
        }
    }

    document.addEventListener('DOMContentLoaded', function() {
        updateSummaryBar();
    });
</script>

<?php include __DIR__ . '/../Footer/footer.php'; ?>