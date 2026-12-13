<?php
require_once __DIR__ . '/../base.php';
requireRole('Vendor');

$vendorId = $_SESSION['userId'];
$itemId   = req('id');

if (!$itemId || !is_numeric($itemId)) {
    redirect('manageListings.php');
}

$stmt = $pdo->prepare("SELECT * FROM items WHERE itemId = ? AND vendorId = ?");
$stmt->execute([$itemId, $vendorId]);
$item = $stmt->fetch();

if (!$item) {
    temp('info', 'Listing not found or unauthorized access.');
    redirect('manageListings.php');
}

$categories  = $pdo->query("SELECT * FROM categories")->fetchAll();
$ingredients = $pdo->query("SELECT * FROM ingredients")->fetchAll();

$stmt_cur_ing = $pdo->prepare("SELECT ingredientId FROM ingredient_lists WHERE itemId = ?");
$stmt_cur_ing->execute([$itemId]);
$currentIngredients = $stmt_cur_ing->fetchAll(PDO::FETCH_COLUMN);

if (is_post()) {
    $itemName            = req('itemName');
    $categoryId          = req('categoryId');
    $availableQty        = req('availableQty');
    $oriPrice            = req('oriPrice');
    $discPrice           = req('discPrice');
    $pickupStartTime     = req('pickupStartTime');
    $pickupEndTime       = req('pickupEndTime');
    $itemStatus          = req('itemStatus');
    $selectedIngredients = $_POST['ingredients'] ?? [];

    if ($itemName == '') $_err['itemName'] = 'Required';
    if ($availableQty === '' || !is_numeric($availableQty) || $availableQty < 0) $_err['availableQty'] = 'Valid quantity required';
    if ($oriPrice === '' || !is_numeric($oriPrice)) $_err['oriPrice'] = 'Valid original price required';
    if ($discPrice === '' || !is_numeric($discPrice)) $_err['discPrice'] = 'Valid clearance price required';
    if ($pickupStartTime == '') $_err['pickupStartTime'] = 'Required';
    if ($pickupEndTime == '') $_err['pickupEndTime'] = 'Required';

    $itemPhotoFilename = $item['itemPhoto'];
    $uploadDir = __DIR__ . '/uploads/';
    $maxFileSize = 2 * 1024 * 1024; // 2 MB in bytes

    if (isset($_FILES['itemPhoto']) && $_FILES['itemPhoto']['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($_FILES['itemPhoto']['error'] === UPLOAD_ERR_INI_SIZE || $_FILES['itemPhoto']['error'] === UPLOAD_ERR_FORM_SIZE) {
            $_err['itemPhoto'] = 'Image size must not exceed 2MB.';
        } elseif ($_FILES['itemPhoto']['error'] !== UPLOAD_ERR_OK) {
            $_err['itemPhoto'] = 'Error uploading file.';
        } elseif ($_FILES['itemPhoto']['size'] > $maxFileSize) {
            $_err['itemPhoto'] = 'Image size must not exceed 2MB.';
        } else {
            $fileTmpPath   = $_FILES['itemPhoto']['tmp_name'];
            $fileName      = $_FILES['itemPhoto']['name'];
            $fileExtension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

            $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp'];
            if (!in_array($fileExtension, $allowedExtensions)) {
                $_err['itemPhoto'] = 'Invalid file type. Allowed: JPG, PNG, WEBP.';
            } elseif (empty($_err)) {
                $newFileName = 'item_' . $vendorId . '_' . time() . '.' . $fileExtension;
                $destPath    = $uploadDir . $newFileName;

                if (move_uploaded_file($fileTmpPath, $destPath)) {
                    if (!empty($item['itemPhoto']) && $item['itemPhoto'] !== 'default_food.jpg' && file_exists($uploadDir . $item['itemPhoto'])) {
                        unlink($uploadDir . $item['itemPhoto']);
                    }
                    $itemPhotoFilename = $newFileName;
                } else {
                    $_err['itemPhoto'] = 'Failed to upload new image.';
                }
            }
        }
    }

    if (empty($_err)) {
        try {
            $pdo->beginTransaction();

            $stmt_upd = $pdo->prepare("
                UPDATE items 
                SET itemName = ?, categoryId = ?, availableQty = ?, oriPrice = ?, discPrice = ?, 
                    itemPhoto = ?, pickupStartTime = ?, pickupEndTime = ?, itemStatus = ?
                WHERE itemId = ? AND vendorId = ?
            ");
            $stmt_upd->execute([
                $itemName,
                $categoryId,
                $availableQty,
                $oriPrice,
                $discPrice,
                $itemPhotoFilename,
                $pickupStartTime,
                $pickupEndTime,
                $itemStatus,
                $itemId,
                $vendorId
            ]);

            $pdo->prepare("DELETE FROM ingredient_lists WHERE itemId = ?")->execute([$itemId]);
            if (!empty($selectedIngredients)) {
                $stmt_ing = $pdo->prepare("INSERT INTO ingredient_lists (itemId, ingredientId) VALUES (?, ?)");
                foreach ($selectedIngredients as $ingId) {
                    $stmt_ing->execute([$itemId, $ingId]);
                }
            }

            $pdo->commit();

            temp('info', 'Surplus listing updated successfully!');
            redirect('manageListings.php');

        } catch (PDOException $e) {
            $pdo->rollBack();
            $_err['itemName'] = 'Database error: ' . $e->getMessage();
        }
    }
}

$_title = 'Edit Surplus Listing - LastCall NearBite';
$_css[] = '/LastCallNearBite/Vendor/css/addListing.css';
include 'Header/header.php';
?>

<div class="vendor-wrapper">
    <div class="vendor-card">
        
        <div class="vendor-header-top">
            <div class="vendor-title-area">
                <h2>Edit Surplus Food Item</h2>
                <p>Update stock balance, pricing, or pickup window</p>
            </div>
            <div>
                <a href="manageListings.php" class="back-link">&larr; Back to Listings</a>
            </div>
        </div>

        <form method="post" enctype="multipart/form-data">
            <div class="vendor-form-group">
                <label class="vendor-form-label">Food Item Name *</label>
                <input type="text" name="itemName" class="vendor-form-input" value="<?= htmlspecialchars($_POST['itemName'] ?? $item['itemName']) ?>">
                <span class="err-msg"><?= err('itemName') ?></span>
            </div>

            <div class="vendor-form-row">
                <div class="vendor-form-col">
                    <label class="vendor-form-label">Food Category *</label>
                    <select name="categoryId" class="vendor-form-select">
                        <?php $selCat = $_POST['categoryId'] ?? $item['categoryId']; ?>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= $cat['categoryId'] ?>" <?= ($selCat == $cat['categoryId']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($cat['categoryName']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="vendor-form-col">
                    <label class="vendor-form-label">Listing Status *</label>
                    <select name="itemStatus" class="vendor-form-select">
                        <?php $selStatus = $_POST['itemStatus'] ?? $item['itemStatus']; ?>
                        <option value="Active" <?= ($selStatus === 'Active') ? 'selected' : '' ?>>Active (Visible)</option>
                        <option value="Sold Out" <?= ($selStatus === 'Sold Out') ? 'selected' : '' ?>>Sold Out</option>
                        <option value="Inactive" <?= ($selStatus === 'Inactive') ? 'selected' : '' ?>>Inactive (Hidden)</option>
                    </select>
                </div>
            </div>

            <div class="vendor-form-group">
                <label class="vendor-form-label">Available Portion Balance (Units/Sets) *</label>
                <input type="number" name="availableQty" class="vendor-form-input" min="0" value="<?= htmlspecialchars($_POST['availableQty'] ?? $item['availableQty']) ?>">
                <span class="err-msg"><?= err('availableQty') ?></span>
            </div>

            <div class="vendor-form-row">
                <div class="vendor-form-col">
                    <label class="vendor-form-label">Original Retail Price (RM) *</label>
                    <input type="number" step="0.01" name="oriPrice" class="vendor-form-input" value="<?= htmlspecialchars($_POST['oriPrice'] ?? $item['oriPrice']) ?>">
                    <span class="err-msg"><?= err('oriPrice') ?></span>
                </div>
                <div class="vendor-form-col">
                    <label class="vendor-form-label">Discounted Clearance Price (RM) *</label>
                    <input type="number" step="0.01" name="discPrice" class="vendor-form-input" value="<?= htmlspecialchars($_POST['discPrice'] ?? $item['discPrice']) ?>">
                    <span class="err-msg"><?= err('discPrice') ?></span>
                </div>
            </div>

            <div class="vendor-form-group">
                <label class="vendor-form-label">Constituent Ingredients & Allergens</label>
                <div class="allergen-grid">
                    <?php $checkedList = is_post() ? ($_POST['ingredients'] ?? []) : $currentIngredients; ?>
                    <?php foreach ($ingredients as $ing): ?>
                        <label class="allergen-label">
                            <input type="checkbox" name="ingredients[]" value="<?= $ing['ingredientId'] ?>" <?= in_array($ing['ingredientId'], $checkedList) ? 'checked' : '' ?>> 
                            <?= htmlspecialchars($ing['ingredientName']) ?> <span class="allergen-note">(<?= htmlspecialchars($ing['allergenNote']) ?>)</span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="vendor-form-row">
                <div class="vendor-form-col">
                    <label class="vendor-form-label">Pickup Window Start Time *</label>
                    <input type="time" name="pickupStartTime" class="vendor-form-input" value="<?= htmlspecialchars($_POST['pickupStartTime'] ?? formatShortTime($item['pickupStartTime'])) ?>">
                    <span class="err-msg"><?= err('pickupStartTime') ?></span>
                </div>
                <div class="vendor-form-col">
                    <label class="vendor-form-label">Pickup Cutoff Deadline *</label>
                    <input type="time" name="pickupEndTime" class="vendor-form-input" value="<?= htmlspecialchars($_POST['pickupEndTime'] ?? formatShortTime($item['pickupEndTime'])) ?>">
                    <span class="err-msg"><?= err('pickupEndTime') ?></span>
                </div>
            </div>

            <div class="vendor-form-group-last">
                <label class="vendor-form-label">Replace Item Photograph (Optional)</label>
                <?php $currentPhotoUrl = vendorPhotoUrl($item['itemPhoto'] ?? ''); ?>
                <?php if ($currentPhotoUrl): ?>
                    <div class="current-photo-preview">
                        <img src="<?= htmlspecialchars($currentPhotoUrl) ?>" alt="Current Photo" class="current-photo-img">
                        <small class="file-hint">Current photo: <?= htmlspecialchars($item['itemPhoto']) ?></small>
                    </div>
                <?php endif; ?>
                <input type="file" name="itemPhoto" class="vendor-file-input" accept="image/png, image/jpeg, image/webp">
                <span class="err-msg"><?= err('itemPhoto') ?></span>
                <small class="file-hint">Leave blank to keep existing photo. Supported: JPEG, PNG, WEBP.</small>
            </div>

            <button type="submit" class="btn-submit-listing">Save Changes</button>
        </form>
    </div>
</div>

<?php include 'Footer/footer.php'; ?>
