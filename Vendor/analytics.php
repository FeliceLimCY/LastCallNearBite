<?php
require_once __DIR__ . '/../base.php';
requireRole('Vendor');

$vendorId = (int) $_SESSION['userId'];
$period = strtolower(trim((string) req('period', '30d')));
if (!in_array($period, ['7d', '30d', 'all'], true)) {
    $period = '30d';
}

$selectedCategory = trim((string) req('category', 'all'));
$selectedStatus   = trim((string) req('status', 'all'));
$sortBy           = strtolower(trim((string) req('sort', 'performance')));
$sortDir          = strtolower(trim((string) req('dir', 'asc')));

if (!in_array($sortBy, ['performance', 'name'], true)) {
    $sortBy = 'performance';
}
if (!in_array($sortDir, ['asc', 'desc'], true)) {
    $sortDir = 'asc';
}

// Fetch store header context
$stmtStore = $pdo->prepare("SELECT storeName, storeAdd, halalStatus FROM vendors WHERE vendorId = ?");
$stmtStore->execute([$vendorId]);
$store = $stmtStore->fetch() ?: ['storeName' => 'Vendor Store', 'storeAdd' => '', 'halalStatus' => ''];

// Build optional date filter on reservationDatetime
$dateCondition = '';
$dateParams = [];
if ($period === '7d') {
    $dateCondition = ' AND r.reservationDatetime >= DATE_SUB(NOW(), INTERVAL 7 DAY)';
} elseif ($period === '30d') {
    $dateCondition = ' AND r.reservationDatetime >= DATE_SUB(NOW(), INTERVAL 30 DAY)';
}

// 1. Reservation outcomes for this vendor within selected period
$stmtStats = $pdo->prepare("
    SELECT
        COUNT(DISTINCT CASE WHEN r.reservationStatus = 'Collected' THEN r.reservationId END) AS collectedOrders,
        COALESCE(SUM(CASE WHEN r.reservationStatus = 'Collected' THEN ri.qty ELSE 0 END), 0) AS rescuedPortions,
        COALESCE(SUM(CASE WHEN r.reservationStatus = 'Collected' THEN ri.qty * ri.unitPrice ELSE 0 END), 0) AS reclaimedRevenue,
        COALESCE(SUM(CASE WHEN r.reservationStatus = 'Expired' THEN ri.qty ELSE 0 END), 0) AS expiredPortions,
        COUNT(DISTINCT CASE WHEN r.reservationStatus IN ('Collected', 'Expired', 'Cancelled') THEN r.reservationId END) AS settledOrders
    FROM reservations r
    LEFT JOIN reservation_items ri ON r.reservationId = ri.reservationId
    WHERE r.vendorId = ? {$dateCondition}
");
$stmtStats->execute(array_merge([$vendorId], $dateParams));
$stats = $stmtStats->fetch() ?: [
    'collectedOrders'  => 0,
    'rescuedPortions'  => 0,
    'reclaimedRevenue' => 0.0,
    'expiredPortions'  => 0,
    'settledOrders'    => 0,
];

$rescuedPortions  = (int) $stats['rescuedPortions'];
$expiredPortions  = (int) $stats['expiredPortions'];
$reclaimedRevenue = (float) $stats['reclaimedRevenue'];
$collectedOrders  = (int) $stats['collectedOrders'];
$settledOrders    = (int) $stats['settledOrders'];

$pickupRate = ($settledOrders > 0)
    ? round(($collectedOrders / $settledOrders) * 100, 1)
    : 0.0;

$totalOutcomePortions = $rescuedPortions + $expiredPortions;
$wasteDiversionRate = ($totalOutcomePortions > 0)
    ? round(($rescuedPortions / $totalOutcomePortions) * 100, 1)
    : 0.0;

// 2. Portions by Food Category (using derived per-item reservation totals to avoid join multiplication)
$stmtCat = $pdo->prepare("
    SELECT c.categoryName,
           COALESCE(SUM(i.availableQty), 0) AS activeQty,
           COALESCE(SUM(item_res.collectedQty), 0) AS collectedQty
    FROM categories c
    LEFT JOIN items i ON i.categoryId = c.categoryId AND i.vendorId = ?
    LEFT JOIN (
        SELECT ri.itemId,
               COALESCE(SUM(CASE WHEN r.reservationStatus = 'Collected' THEN ri.qty ELSE 0 END), 0) AS collectedQty
        FROM reservation_items ri
        JOIN reservations r ON r.reservationId = ri.reservationId
        WHERE r.vendorId = ? {$dateCondition}
        GROUP BY ri.itemId
    ) item_res ON item_res.itemId = i.itemId
    GROUP BY c.categoryId, c.categoryName
    HAVING COALESCE(SUM(i.availableQty), 0) > 0 OR COALESCE(SUM(item_res.collectedQty), 0) > 0
    ORDER BY (COALESCE(SUM(i.availableQty), 0) + COALESCE(SUM(item_res.collectedQty), 0)) DESC, c.categoryName ASC
");
$stmtCat->execute([$vendorId, $vendorId]);
$categoryRows = $stmtCat->fetchAll();

$totalCategoryUnits = 0;
foreach ($categoryRows as $cRow) {
    $totalCategoryUnits += ((int) $cRow['activeQty'] + (int) $cRow['collectedQty']);
}

// 3. Today's Timeline (reservations placed or collected today for this vendor)
$stmtToday = $pdo->prepare("
    SELECT r.reservationId,
           r.reservationCode,
           r.reservationStatus,
           r.reservationDatetime,
           r.pickupCutoff,
           r.completedDatetime,
           u.userName AS consumerName,
           COALESCE(SUM(ri.qty), 0) AS totalQty
    FROM reservations r
    JOIN users u ON r.consumerId = u.userId
    LEFT JOIN reservation_items ri ON r.reservationId = ri.reservationId
    WHERE r.vendorId = ?
      AND (DATE(r.reservationDatetime) = CURDATE() OR DATE(r.completedDatetime) = CURDATE())
    GROUP BY r.reservationId, r.reservationCode, r.reservationStatus, r.reservationDatetime, r.pickupCutoff, r.completedDatetime, u.userName
    ORDER BY COALESCE(r.completedDatetime, r.reservationDatetime) DESC, r.reservationId DESC
");
$stmtToday->execute([$vendorId]);
$todayTimelineRows = $stmtToday->fetchAll();

// 4. Per-Item Surplus Performance (fetch all vendor items first so filter dropdowns have all options)
$stmtItems = $pdo->prepare("
    SELECT i.itemId, i.itemName, i.availableQty, i.discPrice, i.itemStatus, c.categoryName,
           COALESCE(SUM(CASE WHEN r.reservationStatus = 'Collected' THEN ri.qty ELSE 0 END), 0) AS collectedQty,
           COALESCE(SUM(CASE WHEN r.reservationStatus = 'Reserved' THEN ri.qty ELSE 0 END), 0) AS reservedQty,
           COALESCE(SUM(CASE WHEN r.reservationStatus = 'Collected' THEN ri.qty * ri.unitPrice ELSE 0 END), 0) AS itemRevenue
    FROM items i
    JOIN categories c ON i.categoryId = c.categoryId
    LEFT JOIN reservation_items ri ON ri.itemId = i.itemId
    LEFT JOIN reservations r ON r.reservationId = ri.reservationId AND r.vendorId = ? {$dateCondition}
    WHERE i.vendorId = ?
    GROUP BY i.itemId, i.itemName, i.availableQty, i.discPrice, i.itemStatus, c.categoryName
    ORDER BY collectedQty DESC, i.itemId DESC
");
$stmtItems->execute([$vendorId, $vendorId]);
$allItemRows = $stmtItems->fetchAll();

$availableCategories = [];
$availableStatuses = [];
foreach ($allItemRows as $itemEntry) {
    $catName = (string) $itemEntry['categoryName'];
    if ($catName !== '' && !in_array($catName, $availableCategories, true)) {
        $availableCategories[] = $catName;
    }

    $stName = (string) $itemEntry['itemStatus'];
    if ($stName !== '' && !in_array($stName, $availableStatuses, true)) {
        $availableStatuses[] = $stName;
    }
}
sort($availableCategories);
sort($availableStatuses);

if ($selectedCategory === '' || strtolower($selectedCategory) === 'all' || !in_array($selectedCategory, $availableCategories, true)) {
    $selectedCategory = 'all';
}
if ($selectedStatus === '' || strtolower($selectedStatus) === 'all' || !in_array($selectedStatus, $availableStatuses, true)) {
    $selectedStatus = 'all';
}

$itemRows = array_values(array_filter($allItemRows, function ($row) use ($selectedCategory, $selectedStatus) {
    if ($selectedCategory !== 'all' && (string) $row['categoryName'] !== $selectedCategory) {
        return false;
    }
    if ($selectedStatus !== 'all' && (string) $row['itemStatus'] !== $selectedStatus) {
        return false;
    }
    return true;
}));

if ($sortBy === 'name') {
    usort($itemRows, function ($a, $b) use ($sortDir) {
        $cmp = strcasecmp((string) $a['itemName'], (string) $b['itemName']);
        if ($cmp === 0) {
            $cmp = ((int) $b['itemId']) <=> ((int) $a['itemId']);
        }
        return ($sortDir === 'desc') ? -$cmp : $cmp;
    });
}

// Helper to build URLs preserving active filters and optional sort overrides
$buildAnalyticsUrl = function (array $overrides = []) use ($period, $selectedCategory, $selectedStatus, $sortBy, $sortDir): string {
    $params = [
        'period' => $overrides['period'] ?? $period,
    ];

    $catVal = $overrides['category'] ?? $selectedCategory;
    if ($catVal !== '' && strtolower($catVal) !== 'all') {
        $params['category'] = $catVal;
    }

    $stVal = $overrides['status'] ?? $selectedStatus;
    if ($stVal !== '' && strtolower($stVal) !== 'all') {
        $params['status'] = $stVal;
    }

    $sBy = $overrides['sort'] ?? $sortBy;
    $sDir = $overrides['dir'] ?? $sortDir;
    if ($sBy !== 'performance') {
        $params['sort'] = $sBy;
        $params['dir']  = $sDir;
    }

    return 'analytics.php?' . http_build_query($params);
};

$nameSortNextDir = ($sortBy === 'name' && $sortDir === 'asc') ? 'desc' : 'asc';
$nameSortUrl = $buildAnalyticsUrl(['sort' => 'name', 'dir' => $nameSortNextDir]);
$nameUpActive = ($sortBy === 'name' && $sortDir === 'asc') ? ' active' : '';
$nameDownActive = ($sortBy === 'name' && $sortDir === 'desc') ? ' active' : '';

$_title = 'Waste Analytics - LastCall NearBite';
$_css[] = '/LastCallNearBite/Vendor/css/analytics.css';

include __DIR__ . '/Header/header.php';
?>

<div class="analytics-wrapper">
    <div class="analytics-top-bar">
        <div>
            <h2>Waste &amp; Clearance Analytics</h2>
            <p class="analytics-subtitle"><?= htmlspecialchars($store['storeName']) ?> &bull; Food diversion, pickup completion, and item performance</p>
        </div>
        <div class="period-filter-group no-print">
            <a href="<?= htmlspecialchars($buildAnalyticsUrl(['period' => '7d'])) ?>" class="period-btn <?= $period === '7d' ? 'active' : '' ?>">Last 7 Days</a>
            <a href="<?= htmlspecialchars($buildAnalyticsUrl(['period' => '30d'])) ?>" class="period-btn <?= $period === '30d' ? 'active' : '' ?>">Last 30 Days</a>
            <a href="<?= htmlspecialchars($buildAnalyticsUrl(['period' => 'all'])) ?>" class="period-btn <?= $period === 'all' ? 'active' : '' ?>">All Time</a>
            <button type="button" id="btn-print-report" class="btn-print-report">
                <svg class="print-icon" viewBox="0 0 16 16" aria-hidden="true">
                <path d="M4 2h8v3H4V2zm9 4H3a2 2 0 0 0-2 2v3h3v3h8v-3h3V8a2 2 0 0 0-2-2zm-3 7H6v-3h4v3zm3-3h-1V9H4v1H3V8a1 1 0 0 1 1-1h9a1 1 0 0 1 1 1v2z"/>
                </svg>
                <span>Print Report</span>
            </button>
        </div>
    </div>

    <!-- Top KPI Grid -->
    <div class="analytics-kpi-grid">
        <div class="analytics-kpi-card">
            <span class="kpi-label">Rescued Portions</span>
            <strong class="kpi-value"><?= $rescuedPortions ?></strong>
            <span class="kpi-sub text-success"><?= $collectedOrders ?> collected reservation(s)</span>
        </div>

        <div class="analytics-kpi-card">
            <span class="kpi-label">Reclaimed Revenue</span>
            <strong class="kpi-value"><?= htmlspecialchars(formatRM($reclaimedRevenue)) ?></strong>
            <span class="kpi-sub">From verified counter pickups</span>
        </div>

        <div class="analytics-kpi-card">
            <span class="kpi-label">Pickup Completion Rate</span>
            <strong class="kpi-value"><?= number_format($pickupRate, 1) ?>%</strong>
            <span class="kpi-sub"><?= $collectedOrders ?> of <?= $settledOrders ?> settled orders</span>
        </div>

        <div class="analytics-kpi-card">
            <span class="kpi-label">Diversion vs. Expired</span>
            <strong class="kpi-value"><?= number_format($wasteDiversionRate, 1) ?>%</strong>
            <span class="kpi-sub text-danger"><?= $expiredPortions ?> expired portion(s)</span>
        </div>
    </div>

    <!-- Breakdown Row: Portions by Category + Today's Timeline -->
    <div class="analytics-split-grid">
        <div class="analytics-card">
            <div class="card-head">
                <h3>Portions by Category</h3>
                <span class="card-meta">Active + Collected</span>
            </div>

            <?php if (empty($categoryRows) || $totalCategoryUnits === 0): ?>
                <p class="empty-note">No category portion activity recorded yet.</p>
            <?php else: ?>
                <div class="category-list">
                    <?php foreach ($categoryRows as $cRow): ?>
                        <?php
                            $catUnits = (int) $cRow['activeQty'] + (int) $cRow['collectedQty'];
                            $pct = $totalCategoryUnits > 0 ? round(($catUnits / $totalCategoryUnits) * 100) : 0;
                        ?>
                        <div class="category-row">
                            <div class="category-labels">
                                <span class="category-name"><?= htmlspecialchars($cRow['categoryName']) ?></span>
                                <span class="category-stat"><?= $catUnits ?> portions (<?= $pct ?>%)</span>
                            </div>
                            <div class="progress-track">
                                <div class="progress-fill" style="width: <?= $pct ?>%;"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="analytics-card">
            <div class="card-head">
                <h3>Today's Timeline</h3>
                <span class="card-meta"><?= htmlspecialchars(date('d M Y')) ?></span>
            </div>

            <?php if (empty($todayTimelineRows)): ?>
                <p class="empty-note">No reservation or pickup events recorded today.</p>
            <?php else: ?>
                <ul class="timeline-list">
                    <?php foreach ($todayTimelineRows as $ev): ?>
                        <?php
                            $evStatus = (string) ($ev['reservationStatus'] ?? 'Reserved');
                            $evTimeSource = ($evStatus === 'Collected' && !empty($ev['completedDatetime']))
                                ? $ev['completedDatetime']
                                : $ev['reservationDatetime'];
                            $evTimeLabel = !empty($evTimeSource)
                                ? date('h:i A', strtotime((string) $evTimeSource))
                                : '--:--';

                            $evBadgeClass = 'tl-reserved';
                            $evActionText = 'Reserved';
                            if ($evStatus === 'Collected') {
                                $evBadgeClass = 'tl-collected';
                                $evActionText = 'Collected';
                            } elseif ($evStatus === 'Expired') {
                                $evBadgeClass = 'tl-expired';
                                $evActionText = 'Expired';
                            } elseif ($evStatus === 'Cancelled') {
                                $evBadgeClass = 'tl-cancelled';
                                $evActionText = 'Cancelled';
                            }
                        ?>
                        <li class="timeline-item">
                            <span class="timeline-time"><?= htmlspecialchars($evTimeLabel) ?></span>
                            <div class="timeline-body">
                                <span class="timeline-title">
                                    <strong><?= htmlspecialchars($ev['reservationCode']) ?></strong> &bull; <?= htmlspecialchars($ev['consumerName']) ?> (<?= (int) $ev['totalQty'] ?> portion<?= (int) $ev['totalQty'] === 1 ? '' : 's' ?>)
                                </span>
                                <span class="timeline-status <?= $evBadgeClass ?>"><?= htmlspecialchars($evActionText) ?></span>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>

    <!-- Item Breakdown Table -->
    <div class="analytics-card">
        <div class="card-head item-performance-head">
            <h3>Surplus Item Performance</h3>
            <div class="item-filter-controls">
                <form method="get" action="analytics.php" id="item-table-filter-form" class="category-filter-form">
                    <input type="hidden" name="period" value="<?= htmlspecialchars($period) ?>">
                    <?php if ($sortBy !== 'performance'): ?>
                        <input type="hidden" name="sort" value="<?= htmlspecialchars($sortBy) ?>">
                        <input type="hidden" name="dir" value="<?= htmlspecialchars($sortDir) ?>">
                    <?php endif; ?>

                    <label for="categoryFilter" class="category-filter-label">Category:</label>
                    <select name="category" id="categoryFilter" class="category-filter-select">
                        <option value="all" <?= $selectedCategory === 'all' ? 'selected' : '' ?>>All</option>
                        <?php foreach ($availableCategories as $catOption): ?>
                            <option value="<?= htmlspecialchars($catOption) ?>" <?= $selectedCategory === $catOption ? 'selected' : '' ?>>
                                <?= htmlspecialchars($catOption) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <label for="statusFilter" class="category-filter-label">Status:</label>
                    <select name="status" id="statusFilter" class="category-filter-select">
                        <option value="all" <?= $selectedStatus === 'all' ? 'selected' : '' ?>>All</option>
                        <?php foreach ($availableStatuses as $stOption): ?>
                            <option value="<?= htmlspecialchars($stOption) ?>" <?= $selectedStatus === $stOption ? 'selected' : '' ?>>
                                <?= htmlspecialchars($stOption) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <?php if ($selectedCategory !== 'all' || $selectedStatus !== 'all' || $sortBy !== 'performance'): ?>
                        <a href="<?= htmlspecialchars($buildAnalyticsUrl(['category' => 'all', 'status' => 'all', 'sort' => 'performance'])) ?>" class="btn-reset-item-filter">Reset</a>
                    <?php endif; ?>
                </form>
                <span class="card-meta"><?= count($itemRows) ?> item(s)</span>
            </div>
        </div>

        <?php if (empty($itemRows)): ?>
            <p class="empty-note">No surplus items match the selected category or status filter.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="analytics-table">
                    <thead>
                        <tr>
                            <th>
                                <a href="<?= htmlspecialchars($nameSortUrl) ?>" class="sort-header <?= $sortBy === 'name' ? 'is-sorted' : '' ?>">
                                    <span>Item Name</span>
                                    <span class="sort-arrows" aria-hidden="true">
                                        <span class="arrow-up<?= $nameUpActive ?>">&#9650;</span>
                                        <span class="arrow-down<?= $nameDownActive ?>">&#9660;</span>
                                    </span>
                                </a>
                            </th>
                            <th>Category</th>
                            <th>Remaining Stock</th>
                            <th>Pending Reserved</th>
                            <th>Collected</th>
                            <th>Revenue</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($itemRows as $row): ?>
                            <?php
                                $st = (string) $row['itemStatus'];
                                $stClass = 'status-inactive';
                                if ($st === 'Active') {
                                    $stClass = 'status-active';
                                } elseif ($st === 'Sold Out') {
                                    $stClass = 'status-soldout';
                                }
                            ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($row['itemName']) ?></strong></td>
                                <td><?= htmlspecialchars($row['categoryName']) ?></td>
                                <td><?= (int) $row['availableQty'] ?></td>
                                <td><?= (int) $row['reservedQty'] ?></td>
                                <td><?= (int) $row['collectedQty'] ?></td>
                                <td><?= htmlspecialchars(formatRM((float) $row['itemRevenue'])) ?></td>
                                <td><span class="status-badge <?= $stClass ?>"><?= htmlspecialchars($st) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
    (function () {
        const printBtn = document.getElementById('btn-print-report');
        if (printBtn) {
            printBtn.addEventListener('click', function () {
                window.print();
            });
        }

        const filterForm = document.getElementById('item-table-filter-form');
        const catSelect = document.getElementById('categoryFilter');
        const statusSelect = document.getElementById('statusFilter');

        if (filterForm) {
            if (catSelect) {
                catSelect.addEventListener('change', function () {
                    filterForm.submit();
                });
            }
            if (statusSelect) {
                statusSelect.addEventListener('change', function () {
                    filterForm.submit();
                });
            }
        }
    })();
</script>

<?php include __DIR__ . '/Footer/footer.php'; ?>