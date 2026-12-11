<?php
$vendorUserName = trim((string) ($_SESSION['userName'] ?? ''));
$vendorAvatarUrl = null;

if (isset($_SESSION['userId']) && isset($pdo) && $pdo instanceof PDO) {
    try {
        $vid = (int) $_SESSION['userId'];

        $stmtU = $pdo->prepare("SELECT * FROM users WHERE userId = ? LIMIT 1");
        $stmtU->execute([$vid]);
        $uRow = $stmtU->fetch();

        $stmtV = $pdo->prepare("SELECT * FROM vendors WHERE vendorId = ? LIMIT 1");
        $stmtV->execute([$vid]);
        $vRow = $stmtV->fetch();

        if ($uRow && !empty($uRow['userName'])) {
            $vendorUserName = trim((string) $uRow['userName']);
        } elseif ($vRow && !empty($vRow['storeName'])) {
            $vendorUserName = trim((string) $vRow['storeName']);
        }

        // Pull profile picture from Store Settings (vendors/users table)
        $photoCandidate = '';
        foreach ([$vRow ?? [], $uRow ?? []] as $srcRow) {
            foreach (['storePhoto', 'profilePhoto', 'userPhoto', 'avatar', 'photo'] as $colKey) {
                if (!empty($srcRow[$colKey]) && $srcRow[$colKey] !== 'default_avatar.jpg' && $srcRow[$colKey] !== 'default.jpg' && $srcRow[$colKey] !== 'default_food.jpg') {
                    $photoCandidate = trim((string) $srcRow[$colKey]);
                    break 2;
                }
            }
        }

        if ($photoCandidate !== '') {
            $possiblePaths = [
                '/Main/uploads/' . $photoCandidate,
                '/Vendor/uploads/' . $photoCandidate,
                '/uploads/' . $photoCandidate,
            ];
            foreach ($possiblePaths as $relPath) {
                $diskPath = dirname(__DIR__, 2) . str_replace('/', DIRECTORY_SEPARATOR, $relPath);
                if (is_file($diskPath)) {
                    $vendorAvatarUrl = '/LastCallNearBite' . dirname($relPath) . '/' . rawurlencode($photoCandidate);
                    break;
                }
            }
        }
    } catch (Throwable $e) {
        // Fallback cleanly to session username and initials badge
    }
}

if ($vendorUserName === '') {
    $vendorUserName = 'Vendor';
}
$vendorInitial = strtoupper(substr($vendorUserName, 0, 1));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars((string) ($_title ?? 'Vendor Portal - LastCall NearBite')) ?></title>
    <link rel="stylesheet" href="/LastCallNearBite/Vendor/Header/header.css">
    <link rel="stylesheet" href="/LastCallNearBite/Vendor/Footer/footer.css">
    <?php if (!empty($_css)): ?>
        <?php foreach ($_css as $css_file): ?>
            <link rel="stylesheet" href="<?= htmlspecialchars((string) $css_file) ?>">
        <?php endforeach; ?>
    <?php endif; ?>
</head>
<body>
    <header class="main-header">
        <div class="header-container">
            <div class="header-brand">
                <a href="/LastCallNearBite/Vendor/manageListings.php" class="header-brand-link">
                    LastCall NearBite <span class="vendor-badge">Vendor Portal</span>
                </a>
            </div>
            <nav class="header-nav">
                <a href="/LastCallNearBite/Vendor/dashboard.php" class="nav-link">Dashboard</a>
                <a href="/LastCallNearBite/Vendor/manageListings.php" class="nav-link">Surplus Listings</a>
                <a href="/LastCallNearBite/Vendor/verifyPickup.php" class="nav-link">Counter Verification</a>
                <a href="/LastCallNearBite/Vendor/analytics.php" class="nav-link">Waste Analytics</a>

                <div class="profile-dropdown">
                    <button type="button" class="profile-trigger" aria-haspopup="true">
                        <?php if ($vendorAvatarUrl): ?>
                            <img src="<?= htmlspecialchars($vendorAvatarUrl) ?>" alt="<?= htmlspecialchars($vendorUserName) ?>" class="profile-avatar-img">
                        <?php else: ?>
                            <span class="profile-avatar-fallback" aria-hidden="true"><?= htmlspecialchars($vendorInitial) ?></span>
                        <?php endif; ?>
                        <span class="profile-trigger-name"><?= htmlspecialchars($vendorUserName) ?></span>
                        <span class="profile-caret" aria-hidden="true">&#9662;</span>
                    </button>

                    <div class="profile-dropdown-menu" role="menu">
                        <a href="/LastCallNearBite/Main/profile.php" class="dropdown-item" role="menuitem">Profile</a>
                        <a href="/LastCallNearBite/Main/logout.php" class="dropdown-item dropdown-item-logout" role="menuitem">Logout</a>
                    </div>
                </div>
            </nav>
        </div>
    </header>
    <main class="main-content">