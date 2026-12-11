<?php
// Start session globally for all pages
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Include db connection safely using absolute root path relative to this file
require_once __DIR__ . '/Database/database.php';

// Global error array for form validation
$_err = [];

// Set timezone
date_default_timezone_set('Asia/Kuala_Lumpur');
try {
    $pdo->exec("SET time_zone = '+08:00'");
} catch (Throwable $e) {
}

// ==========================================
// CENTRALIZED GLOBAL FUNCTIONS & HELPERS
// ==========================================

function sanitize($data) {
    return htmlspecialchars(trim((string) $data), ENT_QUOTES, 'UTF-8');
}

function redirect($url) {
    header("Location: " . $url);
    exit();
}

function isLoggedIn() {
    return isset($_SESSION['userId']);
}

function currentUserRole() {
    return $_SESSION['role'] ?? '';
}

function requireRole($role) {
    if (!isLoggedIn() || strtolower(currentUserRole()) !== strtolower((string) $role)) {
        redirect('/LastCallNearBite/Main/login.php');
    }
}

function redirectVendorToDashboard($dashboardUrl = '/LastCallNearBite/Vendor/dashboard.php') {
    if (isLoggedIn() && strtolower(currentUserRole()) === 'vendor') {
        redirect($dashboardUrl);
    }
}

function is_post() {
    return $_SERVER['REQUEST_METHOD'] === 'POST';
}

function req($field, $default = '') {
    return $_POST[$field] ?? $_GET[$field] ?? $default;
}

function is_email($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function err($field) {
    global $_err;
    return $_err[$field] ?? '';
}

function temp($key, $value = null) {
    if ($value !== null) {
        $_SESSION['temp'][$key] = $value;
    } else {
        $val = $_SESSION['temp'][$key] ?? null;
        unset($_SESSION['temp'][$key]);
        return $val;
    }
}

function vendorPhotoUrl($filename) {
    $cleanName = trim((string) $filename);
    if ($cleanName === '' || $cleanName === 'default_food.jpg') {
        return null;
    }
    $serverPath = __DIR__ . '/Vendor/uploads/' . $cleanName;
    if (!is_file($serverPath)) {
        return null;
    }
    return '/LastCallNearBite/Vendor/uploads/' . rawurlencode($cleanName);
}

function formatRM($amount) {
    return 'RM ' . number_format((float) $amount, 2);
}

function formatShortTime($timeStr) {
    if (empty($timeStr)) {
        return '';
    }
    return substr((string) $timeStr, 0, 5);
}


use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;

function sendResetEmail(string $toEmail, string $toName, string $resetUrl): bool
{
    $srcDir = __DIR__ . '/PHPMailer/src';
    if (!is_file($srcDir . '/PHPMailer.php')) {
        return false;
    }

    require_once $srcDir . '/Exception.php';
    require_once $srcDir . '/PHPMailer.php';
    require_once $srcDir . '/SMTP.php';

    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'felicelcy-wm23@student.tarc.edu.my';
        $mail->Password   = 'prwjruyohubghoch';
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;

        $mail->setFrom('felicelcy-wm23@student.tarc.edu.my', 'LastCall NearBite');
        $mail->addAddress($toEmail, $toName);

        $mail->isHTML(true);
        $mail->Subject = 'Reset Your LastCall NearBite Password';
        $safeName = htmlspecialchars($toName, ENT_QUOTES, 'UTF-8');
        $safeUrl  = htmlspecialchars($resetUrl, ENT_QUOTES, 'UTF-8');

        $mail->Body = "<p>Hi {$safeName},</p><p>Click <a href='{$safeUrl}'>here</a> to reset your LastCall NearBite password. This link expires in 30 minutes.</p>";
        $mail->AltBody = "Hi {$toName},\n\nReset your LastCall NearBite password (expires in 30 minutes):\n{$resetUrl}";

        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log('PHPMailer Error: ' . $mail->ErrorInfo);
        return false;
    }
}