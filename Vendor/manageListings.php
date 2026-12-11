<?php
require_once __DIR__ . '/../base.php';
requireRole('Vendor');

$vendorId = (int) $_SESSION['userId'];

if (isset($_GET['delete_id'])) {
    $deleteId = (int) $_GET['delete_id'];
    try {
        $stmt_check = $pdo->prepare("SELECT * FROM items WHERE itemId = ? AND vendorId = ?");
        $stmt_check->execute([$deleteId, $vendorId]);
        $item = $stmt_check->fetch();

        if ($item) {
            $pdo->prepare("DELETE FROM ingredient_lists WHERE itemId = ?")->execute([$deleteId]);
            $pdo->prepare("DELETE FROM items WHERE itemId = ?")->execute([$deleteId]);

            if (!empty($item['itemPhoto']) && $item['itemPhoto'] !== 'default_food.jpg' && file_exists(__DIR__ . '/uploads/' . $item['itemPhoto'])) {
                unlink(__DIR__ . '/uploads/' . $item['itemPhoto']);
            }

            temp('info', 'Surplus item deleted successfully.');
        }
    } catch (PDOException $e) {
        temp('info', 'Error deleting item: ' . $e->getMessage());
    }
    redirect('manageListings.php');
}

// Read & validate category filter and column sort parameters
$selectedCategory = trim((string) req('category', 'all'));
$sortBy = strtolower(trim((string) req('sort', 'newest')));
$sortDir = strtolower(trim((string) req('dir', 'desc')));

$allowedSorts = ['newest', 'name', 'stock', 'price'];
if (!in_array($sortBy, $allowedSorts, true)) {
    $sortBy = 'newest';
}
if (!in_array($sortDir, ['asc', 'desc'], true)) {
    $sortDir = 'asc';
}

try {
    $stmt_vendor = $pdo->prepare("SELECT * FROM vendors WHERE vendorId = ?");
    $stmt_vendor->execute([$vendorId]);
    $vendor = $stmt_vendor->fetch();

    // Fetch categories available for this vendor's listings
    $stmt_cats = $pdo->prepare("
        SELECT DISTINCT c.categoryId, c.categoryName
        FROM categories c
        JOIN items i ON i.categoryId = c.categoryId
        WHERE i.vendorId = ?
        ORDER BY c.categoryName ASC
    ");
    $stmt_cats->execute([$vendorId]);
    $vendorCategories = $stmt_cats->fetchAll();

    // Build filtered + sorted listings query
    $sql = "
        SELECT i.*, c.categoryName
        FROM items i
        JOIN categories c ON i.categoryId = c.categoryId
        WHERE i.vendorId = ?
    ";
    $params = [$vendorId];

    if ($selectedCategory !== '' && strtolower($selectedCategory) !== 'all' && ctype_digit($selectedCategory)) {
        $sql .= " AND i.categoryId = ?";
        $params[] = (int) $selectedCategory;
    } else {
        $selectedCategory = 'all';
    }

    $dirSql = ($sortDir === 'desc') ? 'DESC' : 'ASC';
    if ($sortBy === 'name') {
        $sql .= " ORDER BY i.itemName {$dirSql}, i.itemId DESC";
    } elseif ($sortBy === 'stock') {
        $sql .= " ORDER BY i.availableQty {$dirSql}, i.itemId DESC";
    } elseif ($sortBy === 'price') {
        $sql .= " ORDER BY i.discPrice {$dirSql}, i.itemId DESC";
    } else {
        $sql .= " ORDER BY i.itemId DESC";
    }

    $stmt_items = $pdo->prepare($sql);
    $stmt_items->execute($params);
    $myListings = $stmt_items->fetchAll();

} catch (PDOException $e) {
    die("Database Error: " . $e->getMessage());
}

// Helper to build sort toggle URLs preserving current category filter
$buildSortUrl = function (string $col) use ($selectedCategory, $sortBy, $sortDir): string {
    $nextDir = ($sortBy === $col && $sortDir === 'asc') ? 'desc' : 'asc';
    $query = [
        'sort' => $col,
        'dir'  => $nextDir,
    ];
    if ($selectedCategory !== 'all') {
        $query['category'] = $selectedCategory;
    }
    return 'manageListings.php?' . http_build_query($query);
};

// Helper to render up/down arrow indicator beside sortable headers
$renderSortArrows = function (string $col) use ($sortBy, $sortDir): string {
    $upActive   = ($sortBy === $col && $sortDir === 'asc') ? ' active' : '';
    $downActive = ($sortBy === $col && $sortDir === 'desc') ? ' active' : '';
    return '<span class="sort-arrows" aria-hidden="true">'
         . '<span class="arrow-up' . $upActive . '">&#9650;</span>'
         . '<span class="arrow-down' . $downActive . '">&#9660;</span>'
         . '</span>';
};

$_title = 'Manage Surplus Listings - LastCall NearBite';
$_css[] = '/LastCallNearBite/Vendor/css/manageListings.css';
include 'Header/header.php';
?>

<div class="vendor-wrapper">
    <div class="vendor-card">
        
        <div class="vendor-header-top">
            <div class="vendor-title-section">
                <a href="dashboard.php" class="back-link">&larr; Dashboard</a>
                <div class="vendor-title-area">
                    <h2><?= htmlspecialchars($vendor['storeName'] ?? 'Vendor Portal') ?></h2>
                    <p><?= htmlspecialchars($vendor['storeAdd'] ?? '') ?></p>
                </div>
            </div>
            <div>
                <a href="addListing.php" class="btn-add-listing">+ Publish New Listing</a>
            </div>
        </div>

        <?php if ($info = temp('info')): ?>
            <div class="vendor-alert"><?= htmlspecialchars($info) ?></div>
        <?php endif; ?>

        <div class="listings-toolbar">
            <h3 class="section-heading">Your Active Surplus Batches (<?= count($myListings) ?>)</h3>

            <form method="get" action="manageListings.php" id="listings-filter-form" class="listings-filter-form">
                <?php if ($sortBy !== 'newest'): ?>
                    <input type="hidden" name="sort" value="<?= htmlspecialchars($sortBy) ?>">
                    <input type="hidden" name="dir" value="<?= htmlspecialchars($sortDir) ?>">
                <?php endif; ?>

                <label for="categoryFilter" class="filter-label">Category:</label>
                <select name="category" id="categoryFilter" class="filter-select">
                    <option value="all" <?= $selectedCategory === 'all' ? 'selected' : '' ?>>All Categories</option>
                    <?php foreach ($vendorCategories as $cat): ?>
                        <option value="<?= (int) $cat['categoryId'] ?>" <?= ((string) $cat['categoryId'] === $selectedCategory) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($cat['categoryName']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <?php if ($selectedCategory !== 'all' || $sortBy !== 'newest'): ?>
                    <a href="manageListings.php" class="btn-reset-filters">Reset</a>
                <?php endif; ?>
            </form>
        </div>

        <?php if (empty($myListings)): ?>
            <p class="empty-notice">No surplus listings match the selected filter. Click "+ Publish New Listing" above to add one!</p>
        <?php else: ?>
            <div class="listings-table-wrapper">
                <table class="listings-table">
                    <thead>
                        <tr>
                            <th>Photo</th>
                            <th>
                                <a href="<?= htmlspecialchars($buildSortUrl('name')) ?>" class="sort-header <?= $sortBy === 'name' ? 'is-sorted' : '' ?>">
                                    <span>Item Name</span>
                                    <?= $renderSortArrows('name') ?>
                                </a>
                            </th>
                            <th>Category</th>
                            <th>
                                <a href="<?= htmlspecialchars($buildSortUrl('stock')) ?>" class="sort-header <?= $sortBy === 'stock' ? 'is-sorted' : '' ?>">
                                    <span>Stock Left</span>
                                    <?= $renderSortArrows('stock') ?>
                                </a>
                            </th>
                            <th>
                                <a href="<?= htmlspecialchars($buildSortUrl('price')) ?>" class="sort-header <?= $sortBy === 'price' ? 'is-sorted' : '' ?>">
                                    <span>Price (RM)</span>
                                    <?= $renderSortArrows('price') ?>
                                </a>
                            </th>
                            <th>Pickup Window</th>
                            <th class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($myListings as $item): ?>
                            <?php $photoUrl = vendorPhotoUrl($item['itemPhoto'] ?? ''); ?>
                            <tr>
                                <td class="photo-cell">
                                    <?php if ($photoUrl): ?>
                                        <img src="<?= htmlspecialchars($photoUrl) ?>" alt="<?= htmlspecialchars($item['itemName']) ?>" class="listing-thumb">
                                    <?php else: ?>
                                        <span class="listing-thumb-placeholder">No Photo</span>
                                    <?php endif; ?>
                                </td>
                                <td class="item-name"><?= htmlspecialchars($item['itemName']) ?></td>
                                <td class="item-cat"><?= htmlspecialchars($item['categoryName']) ?></td>
                                <td><?= (int) $item['availableQty'] ?> units</td>
                                <td>
                                    <span class="price-original"><?= htmlspecialchars(formatRM($item['oriPrice'])) ?></span><br>
                                    <span class="price-discount"><?= htmlspecialchars(formatRM($item['discPrice'])) ?></span>
                                </td>
                                <td><?= htmlspecialchars(formatShortTime($item['pickupStartTime'])) ?> - <?= htmlspecialchars(formatShortTime($item['pickupEndTime'])) ?></td>
                                <td class="text-center">
                                    <a href="editListings.php?id=<?= (int) $item['itemId'] ?>" class="btn-edit">Edit</a>
                                    <span class="action-divider">|</span>
                                    <a href="manageListings.php?delete_id=<?= (int) $item['itemId'] ?>" onclick="return confirm('Are you sure you want to delete this listing?');" class="btn-delete">Delete</a>
                                </td>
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
        const catSelect = document.getElementById('categoryFilter');
        const filterForm = document.getElementById('listings-filter-form');
        if (catSelect && filterForm) {
            catSelect.addEventListener('change', function () {
                filterForm.submit();
            });
        }
    })();
</script>

<?php include 'Footer/footer.php'; ?>