<?php
require_once __DIR__ . '/../base.php';
requireRole('Vendor');

$vendorId = (int) $_SESSION['userId'];

$stmtVendor = $pdo->prepare("SELECT * FROM vendors WHERE vendorId = ?");
$stmtVendor->execute([$vendorId]);
$vendor = $stmtVendor->fetch() ?: [];

// 1. Inventory snapshot from items
$stmtInventory = $pdo->prepare("
    SELECT
        COUNT(*) AS totalListings,
        COALESCE(SUM(availableQty), 0) AS activePortions,
        COALESCE(SUM(CASE WHEN itemStatus = 'Active' THEN 1 ELSE 0 END), 0) AS activeCount
    FROM items
    WHERE vendorId = ?
");
$stmtInventory->execute([$vendorId]);
$inventoryStats = $stmtInventory->fetch() ?: [
    'totalListings' => 0,
    'activePortions' => 0,
    'activeCount' => 0,
];

// 2. Reservation outcomes matching analytics.php (using reservationStatus & reservation_items)
$stmtRes = $pdo->prepare("
    SELECT
        COUNT(DISTINCT CASE WHEN r.reservationStatus = 'Collected' THEN r.reservationId END) AS collectedOrders,
        COALESCE(SUM(CASE WHEN r.reservationStatus = 'Collected' THEN ri.qty ELSE 0 END), 0) AS rescuedQty,
        COALESCE(SUM(CASE WHEN r.reservationStatus = 'Collected' THEN ri.qty * ri.unitPrice ELSE 0 END), 0) AS revenue,
        COALESCE(SUM(CASE WHEN r.reservationStatus = 'Expired' THEN ri.qty ELSE 0 END), 0) AS expiredQty,
        COUNT(DISTINCT CASE WHEN r.reservationStatus IN ('Collected', 'Expired', 'Cancelled') THEN r.reservationId END) AS settledOrders
    FROM reservations r
    LEFT JOIN reservation_items ri ON r.reservationId = ri.reservationId
    WHERE r.vendorId = ?
");
$stmtRes->execute([$vendorId]);
$resRow = $stmtRes->fetch() ?: [
    'collectedOrders' => 0,
    'rescuedQty'      => 0,
    'revenue'         => 0.00,
    'expiredQty'      => 0,
    'settledOrders'   => 0,
];

$rescuedPortions  = (int) $resRow['rescuedQty'];
$reclaimedRevenue = (float) $resRow['revenue'];
$expiredPortions  = (int) $resRow['expiredQty'];
$collectedOrders  = (int) $resRow['collectedOrders'];
$settledOrders    = (int) $resRow['settledOrders'];

// 3. Portions by Food Category (Active stock + Collected portions, matching analytics.php)
$stmtCategories = $pdo->prepare("
    SELECT
        c.categoryName,
        (COALESCE(SUM(i.availableQty), 0) + COALESCE(SUM(item_res.collectedQty), 0)) AS portionCount
    FROM categories c
    LEFT JOIN items i
        ON c.categoryId = i.categoryId
       AND i.vendorId = ?
    LEFT JOIN (
        SELECT
            ri.itemId,
            COALESCE(SUM(CASE WHEN r.reservationStatus = 'Collected' THEN ri.qty ELSE 0 END), 0) AS collectedQty
        FROM reservation_items ri
        JOIN reservations r ON r.reservationId = ri.reservationId
        WHERE r.vendorId = ?
        GROUP BY ri.itemId
    ) item_res ON item_res.itemId = i.itemId
    GROUP BY c.categoryId, c.categoryName
    HAVING portionCount > 0
    ORDER BY portionCount DESC, c.categoryName ASC
");
$stmtCategories->execute([$vendorId, $vendorId]);
$categoryRows = $stmtCategories->fetchAll();

// 4. Recent reservations / clearance batches for this vendor
$stmtRecent = $pdo->prepare("
    SELECT
        r.reservationId,
        r.reservationCode,
        r.reservationStatus,
        COALESCE(SUM(ri.qty), 0) AS qty,
        COALESCE(SUM(ri.qty * ri.unitPrice), 0) AS batchTotal,
        GROUP_CONCAT(i.itemName SEPARATOR ', ') AS itemNames
    FROM reservations r
    LEFT JOIN reservation_items ri ON r.reservationId = ri.reservationId
    LEFT JOIN items i ON ri.itemId = i.itemId
    WHERE r.vendorId = ?
    GROUP BY r.reservationId, r.reservationCode, r.reservationStatus
    ORDER BY r.reservationId DESC
    LIMIT 5
");
$stmtRecent->execute([$vendorId]);
$recentBatches = $stmtRecent->fetchAll();

$totalCategoryPortions = array_sum(array_column($categoryRows, 'portionCount'));
$totalOutcomePortions  = $rescuedPortions + $expiredPortions;

$clearanceRate = $settledOrders > 0
    ? round(($collectedOrders / $settledOrders) * 100, 1)
    : 0.0;

$expiredRate = $totalOutcomePortions > 0
    ? round(($expiredPortions / $totalOutcomePortions) * 100, 1)
    : 0.0;

$_title = 'Vendor Dashboard - LastCall NearBite';
$_css[] = '/LastCallNearBite/Vendor/css/dashboard.css';
include 'Header/header.php';
?>

<div class="dashboard-wrapper">

    <section class="dashboard-top-banner">
        <div class="store-meta">
            <h2><?= htmlspecialchars($vendor['storeName'] ?? 'Vendor Overview') ?></h2>
            <p><?= htmlspecialchars($vendor['storeAdd'] ?? 'Manage surplus stock, counter pickups, and waste metrics') ?></p>
        </div>
        <div class="dashboard-quick-actions">
            <a href="manageListings.php" class="btn-primary-action">Manage Listings</a>
        </div>
    </section>

    <section class="kpi-grid">
        <article class="kpi-card">
            <p class="kpi-label">Rescued Portions Diverted</p>
            <p class="kpi-value"><?= number_format($rescuedPortions) ?></p>
            <p class="kpi-sub"><span class="kpi-positive"><?= (int) $inventoryStats['activePortions'] ?></span> active portions ready today</p>
        </article>

        <article class="kpi-card">
            <p class="kpi-label">Reclaimed Clearance Revenue</p>
            <p class="kpi-value"><?= htmlspecialchars(formatRM($reclaimedRevenue)) ?></p>
            <p class="kpi-sub">Across <?= (int) $inventoryStats['totalListings'] ?> total listed batches</p>
        </article>

        <article class="kpi-card">
            <p class="kpi-label">Inventory Clearance Rate</p>
            <p class="kpi-value"><?= number_format($clearanceRate, 1) ?>%</p>
            <p class="kpi-sub"><?= (int) $inventoryStats['activeCount'] ?> active listings currently live</p>
        </article>

        <article class="kpi-card">
            <p class="kpi-label">Uncollected / Expired Rate</p>
            <p class="kpi-value"><?= number_format($expiredRate, 1) ?>%</p>
            <p class="kpi-sub"><span class="kpi-warning"><?= $expiredPortions ?></span> expired portions recorded</p>
        </article>
    </section>

    <section class="analytics-panels-grid">
        <article class="panel-card">
            <div class="panel-header">
                <h3>Portions by Food Category</h3>
                <span class="panel-subtitle">Active + Collected</span>
            </div>

            <?php if (empty($categoryRows)): ?>
                <p class="empty-state">No category stock recorded yet. Publish a listing to populate this breakdown.</p>
            <?php else: ?>
                <?php foreach ($categoryRows as $cat): ?>
                    <?php
                        $pct = $totalCategoryPortions > 0
                            ? round(((int) $cat['portionCount'] / $totalCategoryPortions) * 100)
                            : 0;
                    ?>
                    <div class="category-row">
                        <div class="category-meta">
                            <span class="category-name"><?= htmlspecialchars($cat['categoryName']) ?></span>
                            <span class="category-stats"><?= (int) $cat['portionCount'] ?> Portions (<?= $pct ?>%)</span>
                        </div>
                        <div class="progress-track">
                            <div class="progress-fill" style="width: <?= $pct ?>%;"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </article>

        <article class="panel-card">
            <div class="panel-header">
                <h3>Recent Reservations</h3>
                <span class="panel-subtitle">Last 5 Records</span>
            </div>

            <?php if (empty($recentBatches)): ?>
                <p class="empty-state">No recent reservations found.</p>
            <?php else: ?>
                <div class="batches-table-wrap">
                    <table class="batches-table">
                        <thead>
                            <tr>
                                <th>Code</th>
                                <th>Items</th>
                                <th>Qty</th>
                                <th>Total</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentBatches as $batch): ?>
                                <?php
                                    $statusText = (string) ($batch['reservationStatus'] ?? 'Reserved');
                                    $statusLower = strtolower($statusText);
                                    $badgeClass = 'status-active';
                                    if (in_array($statusLower, ['completed', 'collected'], true)) {
                                        $badgeClass = 'status-completed';
                                    } elseif (in_array($statusLower, ['expired', 'cancelled', 'inactive'], true)) {
                                        $badgeClass = 'status-expired';
                                    }
                                ?>
                                <tr>
                                    <td class="batch-code"><?= htmlspecialchars($batch['reservationCode'] ?: ('#LC' . (int) $batch['reservationId'])) ?></td>
                                    <td><?= htmlspecialchars($batch['itemNames'] ?: 'Surplus Item') ?></td>
                                    <td><?= (int) $batch['qty'] ?></td>
                                    <td><?= htmlspecialchars(formatRM($batch['batchTotal'])) ?></td>
                                    <td><span class="status-badge <?= $badgeClass ?>"><?= htmlspecialchars($statusText) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </article>
    </section>

</div>

<?php include 'Footer/footer.php'; ?>