<?php
require_once __DIR__ . '/../base.php';

// Ensure user is logged in
if (!isLoggedIn()) {
    redirect('login.php');
}

$userId = $_SESSION['userId'];
$success = '';

// Create uploads directory if it doesn't exist
$uploadDir = __DIR__ . '/uploads/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

// Fetch user and role-specific details
try {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE userId = ?");
    $stmt->execute([$userId]);
    $user = $stmt->fetch();

    if (!$user) {
        session_destroy();
        redirect('login.php');
    }

    $role = $user['role'];
    $roleData = [];

    if ($role === 'Consumer') {
        $stmt_c = $pdo->prepare("SELECT * FROM consumers WHERE consumerId = ?");
        $stmt_c->execute([$userId]);
        $roleData = $stmt_c->fetch();
    } elseif ($role === 'Vendor') {
        $stmt_v = $pdo->prepare("SELECT * FROM vendors WHERE vendorId = ?");
        $stmt_v->execute([$userId]);
        $roleData = $stmt_v->fetch();
    }

} catch (PDOException $e) {
    die("Database Error: " . $e->getMessage());
}

// Handle Profile Update Submission
if (is_post()) {
    $userName = req('userName');
    $phoneNo  = req('phoneNo');
    $current_pwd = req('current_pwd');
    $new_pwd     = req('new_pwd');

    // Basic Validation
    if ($userName == '') $_err['userName'] = 'Required';
    if ($phoneNo == '')  $_err['phoneNo']  = 'Required';

    if ($role === 'Vendor') {
        $storeName   = req('storeName');
        $storeAdd    = req('storeAdd');
        if ($storeName == '') $_err['storeName'] = 'Store name is required';
        if ($storeAdd == '')  $_err['storeAdd']  = 'Store address is required';
    }

    // Handle Profile Picture Upload
    $avatarFilename = $user['avatar'];
    if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
        $fileTmpPath = $_FILES['avatar']['tmp_name'];
        $fileName = $_FILES['avatar']['name'];
        $fileExtension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

        $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp'];
        if (in_array($fileExtension, $allowedExtensions)) {
            $newFileName = 'avatar_' . $userId . '_' . time() . '.' . $fileExtension;
            $destPath = $uploadDir . $newFileName;

            if (move_uploaded_file($fileTmpPath, $destPath)) {
                // Delete old avatar if exists
                if (!empty($user['avatar']) && file_exists($uploadDir . $user['avatar'])) {
                    unlink($uploadDir . $user['avatar']);
                }
                $avatarFilename = $newFileName;
            } else {
                $_err['avatar'] = 'Error moving uploaded file.';
            }
        } else {
            $_err['avatar'] = 'Invalid file type. Allowed: JPG, PNG, WEBP.';
        }
    }

    // Password change validation
    $update_password = false;
    $hashed_new_pwd = '';
    if (!empty($current_pwd) || !empty($new_pwd)) {
        if (empty($current_pwd)) {
            $_err['current_pwd'] = 'Enter current password to make changes.';
        } elseif (!password_verify($current_pwd, $user['pwd'])) {
            $_err['current_pwd'] = 'Incorrect current password.';
        }

        if (empty($new_pwd)) {
            $_err['new_pwd'] = 'Enter new password.';
        } elseif (strlen($new_pwd) < 8) {
            $_err['new_pwd'] = 'New password must be at least 8 characters.';
        }

        if (empty($_err)) {
            $update_password = true;
            $hashed_new_pwd = password_hash($new_pwd, PASSWORD_BCRYPT, ['cost' => 12]);
        }
    }

    if (empty($_err)) {
        try {
            $pdo->beginTransaction();

            // Update users table including avatar
            if ($update_password) {
                $stmt_upd = $pdo->prepare("UPDATE users SET userName = ?, phoneNo = ?, avatar = ?, pwd = ? WHERE userId = ?");
                $stmt_upd->execute([$userName, $phoneNo, $avatarFilename, $hashed_new_pwd, $userId]);
            } else {
                $stmt_upd = $pdo->prepare("UPDATE users SET userName = ?, phoneNo = ?, avatar = ? WHERE userId = ?");
                $stmt_upd->execute([$userName, $phoneNo, $avatarFilename, $userId]);
            }

            // Update vendor table if applicable
            if ($role === 'Vendor') {
                $storeName   = req('storeName');
                $storeAdd    = req('storeAdd');
                $halalStatus = req('halalStatus');
                $openingTime = req('openingTime');
                $closingTime = req('closingTime');

                $latitude  = null;
                $longitude = null;

                // Only call Geocoding API if the store address changed or has no valid coordinates yet
                $oldAddress = $roleData['storeAdd'] ?? '';
                if ($storeAdd !== $oldAddress || empty($roleData['latitude']) || empty($roleData['longitude'])) {
                    $demoKey = 'AIzaSyBTUUP7qnfV-oEWLXNRQU4I0xrDrN9sB2k';
                    $encodedAddress = rawurlencode($storeAdd);
                    $geocodeUrl = "https://geocode.googleapis.com/v4/geocode/address/{$encodedAddress}?regionCode=MY&key={$demoKey}";

                    $response = @file_get_contents($geocodeUrl);
                    if ($response !== false) {
                        $data = json_decode($response, true);
                        if (!empty($data['results'][0]['location'])) {
                            $latitude  = $data['results'][0]['location']['latitude'];
                            $longitude = $data['results'][0]['location']['longitude'];
                        }
                    }
                }

                if ($latitude !== null && $longitude !== null) {
                    $stmt_v_upd = $pdo->prepare("UPDATE vendors SET storeName = ?, storeAdd = ?, latitude = ?, longitude = ?, halalStatus = ?, openingTime = ?, closingTime = ? WHERE vendorId = ?");
                    $stmt_v_upd->execute([$storeName, $storeAdd, $latitude, $longitude, $halalStatus, $openingTime, $closingTime, $userId]);
                } else {
                    $stmt_v_upd = $pdo->prepare("UPDATE vendors SET storeName = ?, storeAdd = ?, halalStatus = ?, openingTime = ?, closingTime = ? WHERE vendorId = ?");
                    $stmt_v_upd->execute([$storeName, $storeAdd, $halalStatus, $openingTime, $closingTime, $userId]);
                }
            }

            $pdo->commit();

            $_SESSION['userName'] = $userName;
            temp('info', 'Profile updated successfully!');
            redirect('profile.php');

        } catch (PDOException $e) {
            $pdo->rollBack();
            $_err['userName'] = 'Database error: ' . $e->getMessage();
        }
    }
}

$isVendorProfile = ($role === 'Vendor');

$_title = $isVendorProfile ? 'Store Settings - LastCall NearBite' : 'User Profile - LastCall NearBite';
$_css[] = '/LastCallNearBite/Main/css/profile.css';

if ($isVendorProfile) {
    include __DIR__ . '/../Vendor/Header/header.php';
} else {
    include __DIR__ . '/../Header/header.php';
}
?>

<div class="profile-wrapper">
    <div class="profile-card">
        <div class="profile-header-row">
            <h2><?= $isVendorProfile ? 'Store Settings & Profile' : 'Account Profile Management' ?></h2>
            <?php if ($isVendorProfile): ?>
                <a href="../Vendor/dashboard.php" class="back-home-link">&larr; Back to Dashboard</a>
            <?php else: ?>
                <a href="home.php" class="back-home-link">&larr; Back to Home</a>
            <?php endif; ?>
        </div>

        <?php if ($info = temp('info')): ?>
            <div class="profile-alert"><?= htmlspecialchars($info) ?></div>
        <?php endif; ?>

        <form method="post" enctype="multipart/form-data">
            
            <!-- Profile Picture Upload Section -->
            <div class="profile-pic-container">
                <?php 
                    $avatarPath = (!empty($user['avatar']) && file_exists(__DIR__ . '/uploads/' . $user['avatar'])) 
                        ? 'uploads/' . $user['avatar'] 
                        : 'https://via.placeholder.com/80?text=No+Image'; 
                ?>
                <img src="<?= htmlspecialchars($avatarPath) ?>" alt="Profile Avatar" class="profile-avatar-preview">
                <div class="profile-avatar-upload">
                    <label>Profile Picture</label>
                    <input type="file" name="avatar" class="form-input" accept="image/png, image/jpeg, image/webp">
                    <span class="err-msg"><?= err('avatar') ?></span>
                </div>
            </div>

            <div class="form-group">
                <label>Account Role</label>
                <input type="text" class="form-input" value="<?= htmlspecialchars($user['role']) ?>" disabled style="background-color: #e9ecef;">
            </div>

            <div class="form-group">
                <label>Email Address (Login ID)</label>
                <input type="email" class="form-input" value="<?= htmlspecialchars($user['email']) ?>" disabled style="background-color: #e9ecef;">
            </div>

            <div class="form-group">
                <label>Full Name / Contact Person *</label>
                <input type="text" name="userName" class="form-input" value="<?= htmlspecialchars($_POST['userName'] ?? $user['userName']) ?>">
                <span class="err-msg"><?= err('userName') ?></span>
            </div>

            <div class="form-group">
                <label>Contact Phone Number *</label>
                <input type="text" name="phoneNo" class="form-input" value="<?= htmlspecialchars($_POST['phoneNo'] ?? $user['phoneNo']) ?>">
                <span class="err-msg"><?= err('phoneNo') ?></span>
            </div>

            <!-- Conditional Vendor Store Fields -->
            <?php if ($role === 'Vendor'): ?>
                <h3 class="section-title">Store Profile Details</h3>
                
                <div class="form-group">
                    <label>Store Name *</label>
                    <input type="text" name="storeName" class="form-input" value="<?= htmlspecialchars($_POST['storeName'] ?? ($roleData['storeName'] ?? '')) ?>">
                    <span class="err-msg"><?= err('storeName') ?></span>
                </div>

                <div class="form-group">
                    <label>Physical Store Street Address *</label>
                    <input type="text" name="storeAdd" class="form-input" value="<?= htmlspecialchars($_POST['storeAdd'] ?? ($roleData['storeAdd'] ?? '')) ?>">
                    <span class="err-msg"><?= err('storeAdd') ?></span>
                </div>

                <div class="form-group">
                    <label>Store Halal Classification *</label>
                    <select name="halalStatus" class="form-select">
                        <?php $currentHalal = $_POST['halalStatus'] ?? ($roleData['halalStatus'] ?? ''); ?>
                        <option value="Halal Certified" <?= $currentHalal === 'Halal Certified' ? 'selected' : '' ?>>Halal Certified</option>
                        <option value="Muslim-Friendly / Pork-Free" <?= $currentHalal === 'Muslim-Friendly / Pork-Free' ? 'selected' : '' ?>>Muslim-Friendly / Pork-Free</option>
                        <option value="Non-Halal" <?= $currentHalal === 'Non-Halal' ? 'selected' : '' ?>>Non-Halal</option>
                    </select>
                </div>

                <div class="time-row">
                    <div class="form-group time-group">
                        <label>Opening Time *</label>
                        <input type="time" name="openingTime" class="form-input" value="<?= htmlspecialchars($_POST['openingTime'] ?? ($roleData['openingTime'] ?? '08:00')) ?>">
                    </div>
                    <div class="form-group time-group">
                        <label>Closing Time *</label>
                        <input type="time" name="closingTime" class="form-input" value="<?= htmlspecialchars($_POST['closingTime'] ?? ($roleData['closingTime'] ?? '21:00')) ?>">
                    </div>
                </div>
            <?php endif; ?>

            <!-- Password Change Section -->
            <h3 class="section-title">Change Password (Optional)</h3>
            
            <div class="form-group">
                <label>Current Password</label>
                <input type="password" name="current_pwd" class="form-input" placeholder="Required only if changing password">
                <span class="err-msg"><?= err('current_pwd') ?></span>
            </div>

            <div class="form-group">
                <label>New Password</label>
                <input type="password" name="new_pwd" class="form-input" placeholder="At least 8 characters">
                <span class="err-msg"><?= err('new_pwd') ?></span>
            </div>

            <button type="submit" class="btn-submit">Save Changes</button>
        </form>
    </div>
</div>

<?php
if ($isVendorProfile) {
    include __DIR__ . '/../Vendor/Footer/footer.php';
} else {
    include __DIR__ . '/../Footer/footer.php';
}
?>