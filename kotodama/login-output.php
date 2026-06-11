<?php
require 'session_config.php';
require 'functions.php';

// Rate Limiting - 5 attempts per 5 minutes, block for 15 minutes after exceeded
$rate_check = rate_limit_check('login', 5, 300);
if (!$rate_check['allowed']) {
    header('Location: login-input.php?error=rate_limit&retry=' . $rate_check['retry_after']);
    exit;
}

// CSRF Protection
if (!csrf_validate()) {
    header('Location: login-input.php?error=csrf');
    exit;
}

$pdo=new PDO('mysql:host=localhost;dbname=kotodama;charset=utf8', 'kotodama_user', 'kotodama_pass'); 

// Input validation
$email = validate_email($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';

if (!$email) {
    header('Location: login-input.php?error=email');
    exit;
}

if (empty($password)) {
    header('Location: login-input.php?error=password');
    exit;
}

unset($_SESSION['user']);

$sql = $pdo->prepare("SELECT * FROM users WHERE email = ?");
$sql->execute([$email]);
$user_row = $sql->fetch(PDO::FETCH_ASSOC);

// Check password - support both hashed and legacy plain text passwords
$password_valid = false;
if ($user_row) {
    $stored_password = $user_row['password'];
    
    // Check if password is hashed (bcrypt hashes start with $2y$)
    if (strpos($stored_password, '$2y$') === 0) {
        // Password is hashed - use password_verify
        $password_valid = password_verify($password, $stored_password);
    } else {
        // Legacy plain text password - compare directly
        $password_valid = ($stored_password === $password);
        
        // If valid, upgrade to hashed password automatically
        if ($password_valid) {
            $hashed = password_hash($password, PASSWORD_DEFAULT);
            $upgrade_stmt = $pdo->prepare("UPDATE users SET password = ? WHERE user_id = ?");
            $upgrade_stmt->execute([$hashed, $user_row['user_id']]);
        }
    }
}

if ($user_row && $password_valid) {
    // Clear rate limit on successful login
    rate_limit_clear('login');
    
    // Regenerate session ID to prevent session fixation attacks
    session_regenerate_id(true);
    
    // Allow login even if account is frozen; store is_active in session so actions can be blocked
    $user_id = $user_row['user_id'];
    $sql_address = $pdo->prepare("SELECT * FROM user_addresses WHERE user_id = ?");
    $sql_address->execute([$user_id]);
    $addr_row = $sql_address->fetch(PDO::FETCH_ASSOC);
    $_SESSION['user'] = [
        'id' => $user_row['user_id'],
        'name' => $user_row['user_name'],
        'email' => $user_row['email'],
        // Password removed from session for security
        'role' => $user_row['role'],
        'point_balance' => $user_row['point_balance'],
        'postal_code' => $addr_row['postal_code'] ?? '',
        'prefecture' => $addr_row['prefecture'] ?? '',
        'city' => $addr_row['city'] ?? '',
        'street_address' => $addr_row['street_address'] ?? '',
        'building_name' => $addr_row['building_name'] ?? '',
        'phone_number' => $addr_row['phone_number'] ?? '',
        'is_active' => isset($user_row['is_active']) ? (int)$user_row['is_active'] : 1
    ];

    // If the account is frozen, add a short flash message to inform the user
    if (isset($_SESSION) && isset($_SESSION['user']) && $_SESSION['user']['is_active'] === 0) {
        $_SESSION['flash'] = ['type' => 'warning', 'message' => 'アカウントは利用停止状態です。閲覧は可能ですが、操作は制限されています。'];
    }

    header('Location: myaccount.php'); 
    exit;
    
} else {
    // Record failed attempt for rate limiting
    rate_limit_hit('login');
    
    // Check if we should block after this failure
    $rate_check = rate_limit_check('login', 5, 300);
    if (!$rate_check['allowed']) {
        rate_limit_block('login', 900); // Block for 15 minutes
    }
    
    header('Location: login-input.php?error=invalid&email=' . urlencode($email));
    exit;
}
?>