<?php
require 'session_config.php';
require 'functions.php';
if (isset($_SESSION['user']['id'])) {
    header('Location: myaccount.php');
    exit;
}

// Handle error messages
$error = $_GET['error'] ?? '';
$error_message = '';
switch ($error) {
    case 'rate_limit':
        $retry = (int)($_GET['retry'] ?? 900);
        $minutes = ceil($retry / 60);
        $error_message = "ログイン試行回数が上限に達しました。{$minutes}分後にお試しください。";
        break;
    case 'invalid':
        $error_message = 'メールアドレスまたはパスワードが正しくありません。';
        break;
    case 'csrf':
        $error_message = 'セッションが無効です。もう一度お試しください。';
        break;
    case 'email':
        $error_message = '有効なメールアドレスを入力してください。';
        break;
    case 'password':
        $error_message = 'パスワードを入力してください。';
        break;
}
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/login.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <title>ログイン</title>
</head>
<body>
    <?php require '_header.php'; ?>
    <div class="containers">
        <form action="login-output.php" method="post">
            <?php echo csrf_field(); ?>
            <h1>ログイン</h1>
            <?php if ($error_message): ?>
            <div class="error-message" style="background: #fee; color: #c00; padding: 10px; border-radius: 5px; margin-bottom: 15px; text-align: center;">
                <?php echo h($error_message); ?>
            </div>
            <?php endif; ?>
            <br>
            <p><input type="text" name="email" placeholder="メールアドレス" required></td></p>
            <p>
                <div class="input-containers password-wrapper">
                    <input type="password" id="password-field" name="password" placeholder="パスワード" required>
                    <i class="fas fa-eye" id="toggle-password"></i>
                </div>
            </td>
            </p>

            <button class="button-primary" type="submit">ログイン</button>
        </form>
        <p style="text-align:center; margin-top:1.5rem; padding:4px;">
            アカウントをお持ちじゃないですか？ <a href="signup-input.php">会員登録</a>
        </p>  
        
    </div>

    <script src="javascript/login.js"></script>
</body>
</html>