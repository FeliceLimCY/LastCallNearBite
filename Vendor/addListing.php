<?php
require_once __DIR__ . '/../base.php';
requireRole('Vendor');

$vendorId = $_SESSION['userId'];

$categories = $pdo->query("SELECT * FROM categories")->fetchAll();
$ingredients = $pdo->query("SELECT * FROM ingredients")->fetchAll();

if (is_post()) {
    $itemName            = req('itemName');
    $categoryId          = req('categoryId');
    $availableQty        = req('availableQty');
    $oriPrice            = req('oriPrice');
    $discPrice           = req('discPrice');
    $pickupStartTime     = req('pickupStartTime');
    $pickupEndTime       = req('pickupEndTime');
    $selectedIngredients = $_POST['ingredients'] ?? [];

    if ($itemName == '') $_err['itemName'] = 'Required';
    if ($availableQty === '' || !is_numeric($availableQty) || $availableQty <= 0) $_err['availableQty'] = 'Valid quantity required';
    if ($oriPrice === '' || !is_numeric($oriPrice)) $_err['oriPrice'] = 'Valid original price required';
    if ($discPrice === '' || !is_numeric($discPrice)) $_err['discPrice'] = 'Valid clearance price required';
    if ($pickupStartTime == '') $_err['pickupStartTime'] = 'Required';
    if ($pickupEndTime == '') $_err['pickupEndTime'] = 'Required';

    $itemPhotoFilename = 'default_food.jpg';
    $uploadDir = __DIR__ . '/uploads/';
    $maxFileSize = 2 * 1024 * 1024; // 2 MB in bytes

    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    if (isset($_FILES['itemPhoto']) && $_FILES['itemPhoto']['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($_FILES['itemPhoto']['error'] === UPLOAD_ERR_INI_SIZE || $_FILES['itemPhoto']['error'] === UPLOAD_ERR_FORM_SIZE) {
            $_err['itemPhoto'] = 'Image size must not exceed 2MB.';
        } elseif ($_FILES['itemPhoto']['error'] !== UPLOAD_ERR_OK) {
            $_err['itemPhoto'] = 'Error uploading file.';
        } elseif ($_FILES['itemPhoto']['size'] > $maxFileSize) {
            $_err['itemPhoto'] = 'Image size must not exceed 2MB.';
        } else {
            $fileTmpPath = $_FILES['itemPhoto']['tmp_name'];
            $fileName = $_FILES['itemPhoto']['name'];
            $fileExtension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

            $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp'];
            if (!in_array($fileExtension, $allowedExtensions)) {
                $_err['itemPhoto'] = 'Invalid file type. Allowed: JPG, PNG, WEBP.';
            } elseif (empty($_err)) {
                // Only move the uploaded file if all other form fields are valid
                $newFileName = 'item_' . $vendorId . '_' . time() . '.' . $fileExtension;
                $destPath = $uploadDir . $newFileName;

                if (move_uploaded_file($fileTmpPath, $destPath)) {
                    $itemPhotoFilename = $newFileName;
                } else {
                    $_err['itemPhoto'] = 'Failed to move uploaded file.';
                }
            }
        }
    }

    if (empty($_err)) {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                INSERT INTO items (itemName, availableQty, oriPrice, discPrice, itemPhoto, pickupStartTime, pickupEndTime, itemStatus, vendorId, categoryId) 
                VALUES (?, ?, ?, ?, ?, ?, ?, 'Active', ?, ?)
            ");
            $stmt->execute([
                $itemName, 
                $availableQty, 
                $oriPrice, 
                $discPrice, 
                $itemPhotoFilename, 
                $pickupStartTime, 
                $pickupEndTime, 
                $vendorId, 
                $categoryId
            ]);
            
            $itemId = $pdo->lastInsertId();

            if (!empty($selectedIngredients)) {
                $stmt_ing = $pdo->prepare("INSERT INTO ingredient_lists (itemId, ingredientId) VALUES (?, ?)");
                foreach ($selectedIngredients as $ingId) {
                    $stmt_ing->execute([$itemId, $ingId]);
                }
            }

            $pdo->commit();

            temp('info', 'Surplus food listing published successfully!');
            redirect('manageListings.php');

        } catch (PDOException $e) {
            $pdo->rollBack();
            $_err['itemName'] = 'Database error: ' . $e->getMessage();
        }
    }
}

$_title = 'Publish Surplus Listing - LastCall NearBite';
$_css[] = '/LastCallNearBite/Vendor/css/addListing.css';
include 'Header/header.php';
?>

<div class="vendor-wrapper">
    <div class="vendor-card">
        
        <div class="vendor-header-top">
            <div class="vendor-title-area">
                <h2>Publish Surplus Food Item</h2>
                <p>Add leftover batches for quick local clearance</p>
            </div>
        </div>

        <form method="post" enctype="multipart/form-data">
            <div class="vendor-form-group">
                <label class="vendor-form-label">Food Item Name *</label>
                <input type="text" name="itemName" class="vendor-form-input" value="<?= htmlspecialchars($_POST['itemName'] ?? '') ?>" placeholder="e.g. Butter Croissant (Pack of 2)">
                <span class="err-msg"><?= err('itemName') ?></span>
            </div>

            <div class="vendor-form-group">
                <label class="vendor-form-label">Food Category *</label>
                <select name="categoryId" class="vendor-form-select">
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= $cat['categoryId'] ?>"><?= htmlspecialchars($cat['categoryName']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="vendor-form-group">
                <label class="vendor-form-label">Available Portion Balance (Units/Sets) *</label>
                <input type="number" name="availableQty" class="vendor-form-input" min="1" value="<?= htmlspecialchars($_POST['availableQty'] ?? '5') ?>">
                <span class="err-msg"><?= err('availableQty') ?></span>
            </div>

            <div class="vendor-form-row">
                <div class="vendor-form-col">
                    <label class="vendor-form-label">Original Retail Price (RM) *</label>
                    <input type="number" step="0.01" name="oriPrice" class="vendor-form-input" placeholder="9.00" value="<?= htmlspecialchars($_POST['oriPrice'] ?? '') ?>">
                    <span class="err-msg"><?= err('oriPrice') ?></span>
                </div>
                <div class="vendor-form-col">
                    <label class="vendor-form-label">Discounted Clearance Price (RM) *</label>
                    <input type="number" step="0.01" name="discPrice" class="vendor-form-input" placeholder="4.50" value="<?= htmlspecialchars($_POST['discPrice'] ?? '') ?>">
                    <span class="err-msg"><?= err('discPrice') ?></span>
                </div>
            </div>

            <div class="vendor-form-group">
                <label class="vendor-form-label">Constituent Ingredients & Allergens</label>
                <div class="allergen-grid">
                    <?php foreach ($ingredients as $ing): ?>
                        <label class="allergen-label">
                            <input type="checkbox" name="ingredients[]" value="<?= $ing['ingredientId'] ?>"> 
                            <?= htmlspecialchars($ing['ingredientName']) ?> <span class="allergen-note">(<?= htmlspecialchars($ing['allergenNote']) ?>)</span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="vendor-form-row">
                <div class="vendor-form-col">
                    <label class="vendor-form-label">Pickup Window Start Time *</label>
                    <input type="time" name="pickupStartTime" class="vendor-form-input" value="18:00">
                    <span class="err-msg"><?= err('pickupStartTime') ?></span>
                </div>
                <div class="vendor-form-col">
                    <label class="vendor-form-label">Pickup Cutoff Deadline *</label>
                    <input type="time" name="pickupEndTime" class="vendor-form-input" value="20:30">
                    <span class="err-msg"><?= err('pickupEndTime') ?></span>
                </div>
            </div>

            <div class="vendor-form-group-last">
                <label class="vendor-form-label">Item Photograph (Optional)</label>
                <input type="file" name="itemPhoto" class="vendor-file-input" accept="image/png, image/jpeg, image/webp">
                <span class="err-msg"><?= err('itemPhoto') ?></span>
                <small class="file-hint">Supported: JPEG, PNG, WEBP (Max 2MB)</small>
            </div>

            <div class="listing-footer-actions">
                <a href="manageListings.php" class="btn-cancel-discard">Cancel &amp; Discard</a>
                <button type="submit" class="btn-submit-listing">Save &amp; Publish Listing</button>
            </div>
        </form>
    </div>
</div>

<?php include 'Footer/footer.php'; ?>
