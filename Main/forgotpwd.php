<?php
require_once __DIR__ . '/../base.php';

$statusMessage = '';
$statusType = 'info';

if (is_post()) {
    $email = trim((string) req('email'));

    if ($email === '') {
        $_err['email'] = 'Email address is required.';
    } elseif (!is_email($email)) {
        $_err['email'] = 'Please enter a valid email address.';
    }

    if (empty($_err)) {
        try {
            $stmt = $pdo->prepare("SELECT userId, userName, email FROM users WHERE email = ? LIMIT 1");
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if ($user) {
                $rawToken = bin2hex(random_bytes(32));
                $hashedToken = hash('sha256', $rawToken);

                $stmtUpdate = $pdo->prepare("
                    UPDATE users
                    SET reset_token = ?,
                        reset_expires = DATE_ADD(NOW(), INTERVAL 30 MINUTE)
                    WHERE userId = ?
                ");
                $stmtUpdate->execute([$hashedToken, (int) $user['userId']]);

                $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
                $resetUrl = "{$scheme}://{$host}/LastCallNearBite/Main/resetpwd.php?token=" . urlencode($rawToken);

                if (!sendResetEmail($user['email'], $user['userName'], $resetUrl)) {
                    $statusMessage = 'Unable to send the reset email right now. Check your SMTP credentials and try again.';
                    $statusType = 'error';
                }
            }

            if ($statusType !== 'error') {
                $statusMessage = 'If an account matches that email address, a password reset link has been sent. Please check your inbox.';
                $statusType = 'success';
            }
        } catch (PDOException $e) {
            $_err['email'] = 'Database error: ' . $e->getMessage();
        }
    }
}

$_title = 'Forgot Password - LastCall NearBite';
$_css[] = '/LastCallNearBite/Main/css/login.css';
include __DIR__ . '/../Header/header.php';
?>

<div class="auth-wrapper">
    <main class="auth-card">
        <h2>Forgot Password</h2>
        <p class="auth-subtitle">Enter your registered email address and we will send a password reset link.</p>

        <?php if ($statusMessage !== ''): ?>
            <div class="<?= $statusType === 'error' ? 'err-alert' : 'profile-alert' ?>">
                <?= htmlspecialchars($statusMessage) ?>
            </div>
        <?php endif; ?>

        <form method="post" class="auth-form">
            <div class="form-group">
                <label for="email">Email Address *</label>
                <input
                    type="email"
                    name="email"
                    id="email"
                    class="form-input"
                    value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                    placeholder="user@example.com"
                >
                <span class="err-msg"><?= err('email') ?></span>
            </div>

            <div class="login-actions">
                <button type="submit" class="btn-primary">Send Reset Link</button>
            </div>

            <div class="auth-footer-link">
                <a href="login.php">Back to Login</a>
            </div>
        </form>
    </main>
</div>

<?php include __DIR__ . '/../Footer/footer.php'; ?>