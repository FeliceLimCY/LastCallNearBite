<?php
require_once __DIR__ . '/../base.php';

$tokenParam = trim((string) req('token', ''));
$tokenHash = ($tokenParam !== '') ? hash('sha256', $tokenParam) : '';
$validTokenUser = null;
$tokenError = '';

if ($tokenHash === '') {
    $tokenError = 'Missing or invalid password reset token.';
} else {
    try {
        $stmt = $pdo->prepare("
            SELECT userId, userName, email
            FROM users
            WHERE reset_token = ? AND reset_expires > NOW()
            LIMIT 1
        ");
        $stmt->execute([$tokenHash]);
        $validTokenUser = $stmt->fetch();

        if (!$validTokenUser) {
            $tokenError = 'This password reset link is invalid or has expired. Please request a new one.';
        }
    } catch (PDOException $e) {
        $tokenError = 'Database error: ' . $e->getMessage();
    }
}

if (is_post() && $validTokenUser) {
    $newPassword     = (string) ($_POST['new_password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    if ($newPassword === '') {
        $_err['new_password'] = 'New password is required.';
    } elseif (strlen($newPassword) < 8) {
        $_err['new_password'] = 'Password must be at least 8 characters.';
    }

    if ($confirmPassword === '') {
        $_err['confirm_password'] = 'Please confirm your new password.';
    } elseif ($newPassword !== $confirmPassword) {
        $_err['confirm_password'] = 'Passwords do not match.';
    }

    if (empty($_err)) {
        try {
            $hashedPwd = password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => 12]);

            $stmtUpd = $pdo->prepare("
                UPDATE users
                SET pwd = ?,
                    reset_token = NULL,
                    reset_expires = NULL
                WHERE userId = ?
            ");
            $stmtUpd->execute([$hashedPwd, (int) $validTokenUser['userId']]);

            temp('info', 'Your password has been reset successfully. You can now sign in.');
            redirect('login.php');
        } catch (PDOException $e) {
            $_err['new_password'] = 'Database error: ' . $e->getMessage();
        }
    }
}

$_title = 'Reset Password - LastCall NearBite';
$_css[] = '/LastCallNearBite/Main/css/login.css';
include __DIR__ . '/../Header/header.php';
?>

<div class="auth-wrapper">
    <main class="auth-card">
        <h2>Reset Password</h2>

        <?php if ($tokenError !== ''): ?>
            <div class="err-alert"><?= htmlspecialchars($tokenError) ?></div>
            <div class="auth-footer-link">
                <a href="forgotpwd.php">Request a New Reset Link</a>
            </div>
        <?php else: ?>
            <p class="auth-subtitle">Setting a new password for <strong><?= htmlspecialchars($validTokenUser['email']) ?></strong></p>

            <form method="post" class="auth-form">
                <input type="hidden" name="token" value="<?= htmlspecialchars($tokenParam) ?>">

                <div class="form-group">
                    <label for="new_password">New Password *</label>
                    <input type="password" name="new_password" id="new_password" class="form-input" placeholder="At least 8 characters">
                    <span class="err-msg"><?= err('new_password') ?></span>
                </div>

                <div class="form-group">
                    <label for="confirm_password">Confirm New Password *</label>
                    <input type="password" name="confirm_password" id="confirm_password" class="form-input" placeholder="Re-enter new password">
                    <span class="err-msg"><?= err('confirm_password') ?></span>
                </div>

                <div class="login-actions">
                    <button type="submit" class="btn-primary">Update Password</button>
                </div>

                <div class="auth-footer-link">
                    <a href="login.php">Back to Login</a>
                </div>
            </form>
        <?php endif; ?>
    </main>
</div>

<?php include __DIR__ . '/../Footer/footer.php'; ?>