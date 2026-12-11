<?php
$currentRole = strtolower((string) ($_SESSION['role'] ?? ''));
$isLoggedInUser = isset($_SESSION['userId']);
$headerUserName = trim((string) ($_SESSION['userName'] ?? ''));
$headerAvatarUrl = null;

if ($isLoggedInUser && isset($pdo) && $pdo instanceof PDO) {
    try {
        $uid = (int) $_SESSION['userId'];
        $stmtHeaderUser = $pdo->prepare("SELECT * FROM users WHERE userId = ? LIMIT 1");
        $stmtHeaderUser->execute([$uid]);
        $uRow = $stmtHeaderUser->fetch();

        if ($uRow) {
            if (!empty($uRow['userName'])) {
                $headerUserName = trim((string) $uRow['userName']);
            }

            $photoCandidate = '';
            foreach (['profilePhoto', 'userPhoto', 'avatar', 'photo'] as $colKey) {
                if (!empty($uRow[$colKey]) && $uRow[$colKey] !== 'default_avatar.jpg' && $uRow[$colKey] !== 'default.jpg') {
                    $photoCandidate = trim((string) $uRow[$colKey]);
                    break;
                }
            }

            if ($photoCandidate !== '') {
                $possiblePaths = [
                    '/Main/uploads/' . $photoCandidate,
                    '/uploads/' . $photoCandidate,
                    '/Vendor/uploads/' . $photoCandidate,
                ];
                foreach ($possiblePaths as $relPath) {
                    $diskPath = dirname(__DIR__) . str_replace('/', DIRECTORY_SEPARATOR, $relPath);
                    if (is_file($diskPath)) {
                        $headerAvatarUrl = '/LastCallNearBite' . dirname($relPath) . '/' . rawurlencode($photoCandidate);
                        break;
                    }
                }
            }
        }
    } catch (Throwable $e) {
        // Fallback cleanly to session name and initials badge
    }
}

if ($headerUserName === '') {
    $headerUserName = 'Account';
}
$headerInitial = strtoupper(substr($headerUserName, 0, 1));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo isset($_title) ? htmlspecialchars((string) $_title) : 'LastCall NearBite'; ?></title>
    
    <link rel="stylesheet" href="/LastCallNearBite/Header/header.css">
    <link rel="stylesheet" href="/LastCallNearBite/Footer/footer.css">
    
    <?php 
    // Dynamically output any page-specific CSS files passed via $_css array
    if (isset($_css) && is_array($_css)) {
        foreach ($_css as $css_file) {
            echo '<link rel="stylesheet" href="' . htmlspecialchars((string) $css_file) . '">';
        }
    }
    ?>
</head>
<body>
    <header class="site-header">
        <div class="header-container">
            <div class="logo">
                <a href="/LastCallNearBite/Main/home.php">LastCall NearBite</a>
            </div>
            <nav class="nav-links">
                <?php if (!$isLoggedInUser || $currentRole === 'consumer'): ?>
                    <a href="/LastCallNearBite/Main/home.php" class="nav-item-link">Active Listings</a>
                    <a
                        href="/LastCallNearBite/Main/reservations.php"
                        class="nav-item-link"
                        <?= !$isLoggedInUser ? 'id="nav-reservations-guest"' : '' ?>
                    >My Reservations</a>
                <?php endif; ?>

                <?php if ($isLoggedInUser): ?>
                    <div class="profile-dropdown">
                        <button type="button" class="profile-trigger" aria-haspopup="true">
                            <?php if ($headerAvatarUrl): ?>
                                <img src="<?= htmlspecialchars($headerAvatarUrl) ?>" alt="<?= htmlspecialchars($headerUserName) ?>" class="profile-avatar-img">
                            <?php else: ?>
                                <span class="profile-avatar-fallback" aria-hidden="true"><?= htmlspecialchars($headerInitial) ?></span>
                            <?php endif; ?>
                            <span class="profile-trigger-name"><?= htmlspecialchars($headerUserName) ?></span>
                            <span class="profile-caret" aria-hidden="true">&#9662;</span>
                        </button>

                        <div class="profile-dropdown-menu" role="menu">
                            <a href="/LastCallNearBite/Main/profile.php" class="dropdown-item" role="menuitem">Profile</a>
                            <a href="/LastCallNearBite/Main/logout.php" class="dropdown-item dropdown-item-logout" role="menuitem">Logout</a>
                        </div>
                    </div>
                <?php else: ?>
                    <a href="/LastCallNearBite/Main/login.php" class="nav-item-link">Login / Register</a>
                <?php endif; ?>
            </nav>
        </div>
    </header>

    <?php if (!$isLoggedInUser): ?>
        <div id="guest-auth-toast" class="guest-auth-toast" role="alert" aria-live="polite" hidden>
            <div class="guest-auth-toast-inner">
                <span class="guest-auth-toast-msg">Please log in with a Consumer account first to view <strong>My Reservations</strong>.</span>
                <div class="guest-auth-toast-actions">
                    <a href="/LastCallNearBite/Main/login.php" class="guest-toast-login-btn">Log In Now</a>
                    <button type="button" id="guest-toast-close" class="guest-toast-close-btn" aria-label="Dismiss">&times;</button>
                </div>
            </div>
        </div>

        <script>
            (function () {
                const resLink = document.getElementById('nav-reservations-guest');
                const toastEl = document.getElementById('guest-auth-toast');
                const closeBtn = document.getElementById('guest-toast-close');

                if (resLink && toastEl) {
                    resLink.addEventListener('click', function (e) {
                        e.preventDefault();
                        toastEl.hidden = false;
                        toastEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                    });
                }

                if (closeBtn && toastEl) {
                    closeBtn.addEventListener('click', function () {
                        toastEl.hidden = true;
                    });
                }
            })();
        </script>
    <?php endif; ?>