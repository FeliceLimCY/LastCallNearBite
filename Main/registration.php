<?php
include '../base.php';

if (is_post()) {
    $role     = req('role');     // 'Consumer' or 'Vendor'
    $userName = req('userName');
    $email    = req('email');
    $phoneNo  = req('phoneNo');
    $password = req('password');

    // Base Validation
    if ($userName == '') $_err['userName'] = 'Required';
    if ($email == '') {
        $_err['email'] = 'Required';
    } else if (!is_email($email)) {
        $_err['email'] = 'Invalid email format';
    }
    if ($phoneNo == '') $_err['phoneNo'] = 'Required';
    if ($password == '') {
        $_err['password'] = 'Required';
    } elseif (strlen($password) < 8) {
        $_err['password'] = 'Password must be at least 8 characters';
    }

    if ($role === 'Vendor') {
        $storeName = req('storeName');
        $storeAdd  = req('storeAdd');
        if ($storeName == '') $_err['storeName'] = 'Store name is required';
        if ($storeAdd == '')  $_err['storeAdd']  = 'Store address is required';
    }

    if (!isset($_err) || empty($_err)) {
        try {
            $check = $pdo->prepare("SELECT userId FROM users WHERE email = ?");
            $check->execute([$email]);
            if ($check->fetch()) {
                $_err['email'] = 'Email is already registered.';
            } else {
                $hashed_pwd = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

                $pdo->beginTransaction();

                // Insert into base users table (is_verified = 1 by default)
                $stmt_user = $pdo->prepare("INSERT INTO users (userName, email, pwd, phoneNo, role, is_verified, createdDatetime) VALUES (?, ?, ?, ?, ?, 1, NOW())");
                $stmt_user->execute([$userName, $email, $hashed_pwd, $phoneNo, $role]);
                $userId = $pdo->lastInsertId();

                // Insert into child table (Class Table Inheritance)
                if ($role === 'Consumer') {
                    $stmt_consumer = $pdo->prepare("INSERT INTO consumers (consumerId, latitude, longitude) VALUES (?, 3.2131, 101.7226)");
                    $stmt_consumer->execute([$userId]);
                } elseif ($role === 'Vendor') {
                    $storeName   = req('storeName');
                    $storeAdd    = req('storeAdd');
                    $halalStatus = req('halalStatus');
                    $openingTime = req('openingTime');
                    $closingTime = req('closingTime');
                    
                    // Default fallback coordinates
                    $latitude  = 3.2131;
                    $longitude = 101.7226;

                    // Call Geocoding API v4 with your Maps Demo Key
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
                    $stmt_vendor = $pdo->prepare("INSERT INTO vendors (vendorId, storeName, storeAdd, latitude, longitude, halalStatus, openingTime, closingTime) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt_vendor->execute([$userId, $storeName, $storeAdd, $latitude, $longitude, $halalStatus, $openingTime, $closingTime]);
                }

                $pdo->commit();

                temp('info', 'Registration successful! You can now log in.');
                redirect('login.php');
            }
        } catch (PDOException $e) {
            $pdo->rollBack();
            $_err['email'] = 'Database error: ' . $e->getMessage();
        }
    }
}

$_title = 'Register - LastCall NearBite';
$_css[] = '/LastCallNearBite/Main/css/registration.css'; 
include '../Header/header.php';
?>

<div class="auth-wrapper">
    <div class="auth-card">
        <h2>Create Account</h2>

        <form method="post" class="auth-form">
            
            <div class="form-group">
                <label>Select Account Role *</label>
                <div class="role-selector-row">
                    <label><input type="radio" name="role" value="Consumer" checked onclick="toggleVendorFields(false)"> Consumer</label>
                    <label><input type="radio" name="role" value="Vendor" onclick="toggleVendorFields(true)"> Merchant / Vendor</label>
                </div>
            </div>

            <div class="form-group">
                <label>Full Name / Contact Person *</label>
                <input type="text" name="userName" class="form-input" value="<?= htmlspecialchars($_POST['userName'] ?? '') ?>">
                <span class="err-msg"><?= err('userName') ?></span>
            </div>

            <div class="form-group">
                <label>Email Address (Login ID) *</label>
                <input type="email" name="email" class="form-input" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
                <span class="err-msg"><?= err('email') ?></span>
            </div>

            <div class="form-group">
                <label>Contact Phone Number *</label>
                <input type="text" name="phoneNo" class="form-input" value="<?= htmlspecialchars($_POST['phoneNo'] ?? '') ?>">
                <span class="err-msg"><?= err('phoneNo') ?></span>
            </div>

            <div class="form-group">
                <label>Account Password *</label>
                <input type="password" name="password" class="form-input">
                <span class="err-msg"><?= err('password') ?></span>
            </div>

            <!-- Conditional Vendor Details Panel -->
            <div id="vendor-fields" class="vendor-panel">
                <h3>Store Profile Details</h3>
                
                <div class="form-group">
                    <label>Store Name *</label>
                    <input type="text" name="storeName" class="form-input">
                    <span class="err-msg"><?= err('storeName') ?></span>
                </div>

                <div class="form-group">
                    <label>Physical Store Street Address *</label>
                    <input type="text" name="storeAdd" class="form-input">
                    <span class="err-msg"><?= err('storeAdd') ?></span>
                </div>

                <div class="form-group">
                    <label>Store Halal Classification *</label>
                    <select name="halalStatus" class="form-select">
                        <option value="Halal Certified">Halal Certified</option>
                        <option value="Muslim-Friendly / Pork-Free">Muslim-Friendly / Pork-Free</option>
                        <option value="Non-Halal">Non-Halal</option>
                    </select>
                </div>

                <div class="time-row">
                    <div class="form-group time-group">
                        <label>Opening Time *</label>
                        <input type="time" name="openingTime" value="08:00" class="form-input">
                    </div>
                    <div class="form-group time-group">
                        <label>Closing Time *</label>
                        <input type="time" name="closingTime" value="21:00" class="form-input">
                    </div>
                </div>
            </div>

            <button type="submit" class="btn-submit">Register Account</button>
            <p class="terms-notice">By registering, you agree to direct physical counter pickups and settlement terms.</p>
        </form>

        <div class="auth-footer-link">
            <a href="login.php">Already have an account? Sign in here</a>
        </div>
    </div>
</div>

<script>
    function toggleVendorFields(isVendor) {
        document.getElementById('vendor-fields').style.display = isVendor ? 'block' : 'none';
    }
</script>

<?php include '../Footer/footer.php'; ?>