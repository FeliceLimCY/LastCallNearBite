<?php
include '../base.php';

if (is_post()) {
    $email    = req('email');
    $password = req('password');

    // Basic Form Validation
    if ($email == '') {
        $_err['email'] = 'Email address is required.';
    } else if (!is_email($email)) {
        $_err['email'] = 'Invalid email format.';
    }

    if ($password == '') {
        $_err['password'] = 'Password is required.';
    }

    // Authentication Logic
    if (empty($_err)) {
        try {
            $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            // Verify user existence and bcrypt password hash
            if ($user && password_verify($password, $user['pwd'])) {
                
                // Session Hardening to prevent session fixation exploits
                session_regenerate_id(true);
                
                $_SESSION['userId']   = $user['userId'];
                $_SESSION['userName'] = $user['userName'];
                $_SESSION['role']     = $user['role'];

                // Handle 'Remember Me' Cookie Option (30 days)
                if (isset($_POST['remember'])) {
                    $token = bin2hex(random_bytes(32));
                    setcookie('remember_token', $token, time() + (86400 * 30), "/", "", false, true);
                }

                temp('info', 'Login successful! Welcome back, ' . $user['userName']);

                // Role-Based Redirection
                if ($user['role'] === 'Vendor') {
                    redirect('../Vendor/dashboard.php');
                } else {
                    redirect('home.php');
                }

            } else {
                $_err['email'] = 'Invalid email address or password.';
            }

        } catch (PDOException $e) {
            $_err['email'] = 'Database error: ' . $e->getMessage();
        }
    }
}

$_title = 'Login - LastCall NearBite';
$_css[] = '/LastCallNearBite/Main/css/login.css';
include '../Header/header.php';
?>

<div class="auth-wrapper">
    <main class="auth-card">
        <h2>Account Login</h2>

        <?php if ($info = temp('info')): ?>
            <div class="profile-alert"><?= $info ?></div>
        <?php endif; ?>

        <form method="post" class="auth-form">

            <div class="form-group">
                <label for="email">Email Address *</label>
                <input type="email" name="email" id="email" class="form-input" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" placeholder="user@example.com">
                <span class="err-msg"><?= err('email') ?></span>
            </div>

            <div class="form-group">
                <label for="password">Account Password *</label>
                <input type="password" name="password" id="password" class="form-input" placeholder="********">
                <span class="err-msg"><?= err('password') ?></span>
            </div>

            <!-- Remember session & Forgot password row -->
            <div class="remember-row">
                <div class="remember-group">
                    <input type="checkbox" name="remember" id="remember" value="1">
                    <label for="remember" class="remember-label">Remember session</label>
                </div>
                <div class="forgot-link-wrapper">
                    <a href="forgotpwd.php" class="forgot-link">Forgot password?</a>
                </div>
            </div>

            <!-- Single Sign-In Button matching wireframe -->
            <div class="login-actions">
                <button type="submit" class="btn-primary">Sign In</button>
            </div>

            <div class="auth-footer-link">
                <a href="registration.php">Not a member yet? Create an account here</a>
            </div>

            <div class="login-extra-links">
                <a href="home.php" class="btn-back-home">&larr; Back to Home</a>
            </div>

        </form>
    </main>
</div>

<?php include '../Footer/footer.php'; ?>