<?php
require 'session_config.php';
require 'functions.php';

// Rate Limiting - 3 signups per 10 minutes per IP
$rate_check = rate_limit_check('signup', 3, 600);
if (!$rate_check['allowed']) {
    header('Location: signup-input.php?error=rate_limit&retry=' . $rate_check['retry_after']);
    exit;
}

// CSRF Protection
if (!csrf_validate()) {
    header('Location: signup-input.php?error=csrf');
    exit;
}

$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
];

try {
    $pdo = new PDO('mysql:host=localhost;dbname=kotodama;charset=utf8', 'kotodama_user', 'kotodama_pass', $options); 
} catch (PDOException $e) {
    die('Database connection failed: ' . $e->getMessage());
}

// Input validation
$name = validate_name($_POST['name'] ?? '', 100);
$email = validate_email($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';
$confirm_password = $_POST['confirm_password'] ?? ''; 
$agree_terms = isset($_POST['agree_terms']) ? $_POST['agree_terms'] : '';

if (!$name) {
    redirectWithError('name', '', '');
}

if (!$email) {
    redirectWithError('email', $name, '');
}

function redirectWithError($error_code, $name, $email) {
    $params = "?error=$error_code&name=" . urlencode($name) . "&email=" . urlencode($email);
    header("Location: signup-input.php" . $params);
    exit;
}

if (mb_strlen($password) < 8) {
    redirectWithError('length', $name, $email);
}

if (preg_match('/\s/', $password)) {
    redirectWithError('space', $name, $email);
}

if ($password !== $confirm_password) {
    redirectWithError('match', $name, $email);
}

if (empty($agree_terms)) {
    redirectWithError('terms', $name, $email);
}

$check = $pdo->prepare("SELECT COUNT(*) FROM users WHERE email = ?");
$check->execute([$email]);

if ($check->fetchColumn() > 0) {
    redirectWithError('duplicate', $name, $email);
}

// Record signup attempt for rate limiting
rate_limit_hit('signup');

$pdo->beginTransaction();

try {
    // Generate a unique UUID
    $user_uuid = sprintf(
        '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
        mt_rand(0, 0xffff), mt_rand(0, 0xffff),
        mt_rand(0, 0xffff),
        mt_rand(0, 0x0fff) | 0x4000,
        mt_rand(0, 0x3fff) | 0x8000,
        mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
    );
    
    // Hash password securely before storing
    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
    
    $sql = $pdo->prepare("INSERT INTO users (user_uuid, user_name, email, password, role, point_balance) VALUES (?, ?, ?, ?, 'user', 30)");
    $sql->execute([$user_uuid, $name, $email, $hashed_password]);
    
    $new_user_id = $pdo->lastInsertId();

    // Only insert point_history if table exists and has the right structure
    try {
        $ptStmt = $pdo->query('SELECT COALESCE(MAX(point_history_id), 0) + 1 AS next_id FROM point_history');
        if ($ptStmt) {
            $next_point_id = (int) $ptStmt->fetch()['next_id'];
            $history_sql = $pdo->prepare("INSERT INTO point_history (point_history_id, user_id, point_change, reason, created_at) VALUES (?, ?, ?, ?, NOW())");
            $history_sql->execute([$next_point_id, $new_user_id, 30, '新規登録ボーナス']); 
        }
    } catch (Exception $historyError) {
        // If point_history insertion fails, continue without it
        error_log('Point history insertion skipped: ' . $historyError->getMessage());
    }

    $pdo->commit();

    header('Location: login-input.php?registered=1');
    exit;

} catch (Exception $e) {
    $pdo->rollBack();
    error_log($e->getMessage());
    echo "システムエラーが発生しました: " . $e->getMessage() . "<br>";
    echo "もう一度お試しください。";
    exit;
}
?>