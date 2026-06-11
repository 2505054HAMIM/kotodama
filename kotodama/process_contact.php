<?php
require_once 'session_config.php';
require_once 'functions.php'; 

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // Rate Limiting - 5 contact submissions per 30 minutes
    $rate_check = rate_limit_check('contact', 5, 1800);
    if (!$rate_check['allowed']) {
        echo "<script>alert('送信回数が上限に達しました。" . ceil($rate_check['retry_after'] / 60) . "分後にお試しください。'); history.back();</script>";
        exit;
    }
    
    // CSRF Protection
    if (!csrf_validate()) {
        echo "<script>alert('不正なリクエストです。'); history.back();</script>";
        exit;
    }
    
    // Input validation
    $name = validate_name($_POST['name'] ?? '', 100);
    $email = validate_email($_POST['email'] ?? '');
    $message = sanitize_text($_POST['message'] ?? '');

    if (!$name || !$email || empty($message)) {
        echo "<script>alert('入力内容を確認してください。'); history.back();</script>";
        exit;
    }

    // Record contact attempt for rate limiting
    rate_limit_hit('contact');

    try {
        $sql = "INSERT INTO contacts (name, email, message) VALUES (:name, :email, :message)";
        $stmt = $pdo->prepare($sql);
        $stmt->bindValue(':name', $name, PDO::PARAM_STR);
        $stmt->bindValue(':email', $email, PDO::PARAM_STR);
        $stmt->bindValue(':message', $message, PDO::PARAM_STR);
        $stmt->execute();

        if (!isset($_SESSION)) session_start();
        if (isset($_SESSION['user']['id'])) {
            $_SESSION['flash_contact'] = [
                'status' => 'success',
                'message' => 'お問い合わせいただきありがとうございます！担当者より順次ご回答いたしますので、少々お待ちください。マイページで回答状況を確認できます。',
                'action' => 'myaccount'
            ];
        } else {
            $_SESSION['flash_contact'] = [
                'status' => 'success',
                'message' => 'お問い合わせいただきありがとうございます！担当者より順次ご回答いたしますので、少々お待ちください。回答を確認するには、会員登録またはログインが必要です。',
                'action' => 'choose_auth',
                'email' => $email,
                'name' => $name
            ];
        }

        header('Location: contact.php');
        exit;

    } catch (PDOException $e) {
        echo "Error: " . $e->getMessage();
    }

} else {
    header("Location: contact.php");
    exit;
}
?>