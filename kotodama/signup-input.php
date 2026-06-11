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
        $retry = (int)($_GET['retry'] ?? 600);
        $minutes = ceil($retry / 60);
        $error_message = "登録試行回数が上限に達しました。{$minutes}分後にお試しください。";
        break;
    case 'duplicate':
        $error_message = 'このメールアドレスは既に登録されています。';
        break;
    case 'match':
        $error_message = 'パスワードが一致しません。';
        break;
    case 'length':
        $error_message = 'パスワードは8文字以上で入力してください。';
        break;
    case 'space':
        $error_message = 'パスワードにスペースを含めることはできません。';
        break;
    case 'terms':
        $error_message = '利用規約に同意してください。';
        break;
    case 'name':
        $error_message = 'お名前を入力してください。';
        break;
    case 'email':
        $error_message = '有効なメールアドレスを入力してください。';
        break;
    case 'csrf':
        $error_message = 'セッションが無効です。もう一度お試しください。';
        break;
}
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/signup.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <title>新規会員登録</title>
    <style>
        .button-primary:disabled {
            background-color: #cccccc;
            cursor: not-allowed;     
            opacity: 0.7;
            transform: none;          
            box-shadow: none;          
        }
    </style>
</head>
<body>
    <?php require '_header.php'; ?>
    <div class="container">
        <form action="signup-output.php" method="post">
            <?php echo csrf_field(); ?>
            <h1>新規会員登録</h1>
            <?php if ($error_message): ?>
            <div class="error-message" style="background: #fee; color: #c00; padding: 10px; border-radius: 5px; margin-bottom: 15px; text-align: center;">
                <?php echo h($error_message); ?>
            </div>
            <?php endif; ?>
            <br>
            <div class="form-group">
                <input type="text" name="name" placeholder="お名前" required
                       value="<?php echo isset($_GET['name']) ? htmlspecialchars($_GET['name']) : ''; ?>">
            </div>

            <div class="form-group">
                <input type="email" name="email" placeholder="メールアドレス" required
                       value="<?php echo isset($_GET['email']) ? htmlspecialchars($_GET['email']) : ''; ?>">
            </div>

            <div class="input-container password-wrapper form-group">
                <input type="password" name="password" placeholder="パスワード（8文字以上・空白なし）" required minlength="8" pattern="^\S+$" 
                       title="8文字以上で、スペースを含めないでください">
                <i class="fas fa-eye toggle-password"></i>
            </div>

            <div class="input-container password-wrapper form-group">
                <input type="password" name="confirm_password" placeholder="パスワード（確認）" required required minlength="8" pattern="^\S+$" >
                <i class="fas fa-eye toggle-password"></i>
            </div>
            
            <div class="terms-wrapper">
                <label class="terms-label">
                    <input type="checkbox" name="agree_terms" id="agree_terms_check" class="terms-checkbox" required>
                    <div style="color: black">利用規約とプライバシーポリシーに同意します。</div>
                </label>
            </div>

        <?php if (isset($_GET['error'])): ?>
                <div style="color: #721c24; background-color: #f8d7da; border: 1px solid #f5c6cb; padding: 10px; border-radius: 5px; margin-bottom: 15px; width: 100%; box-sizing: border-box;">
                    <?php
                    if ($_GET['error'] === 'match') {
                        echo "⚠ パスワードが一致しません。";
                    } elseif ($_GET['error'] === 'length') {
                        echo "⚠ パスワードは8文字以上で設定してください。";
                    } elseif ($_GET['error'] === 'space') {
                        echo "⚠ パスワードにスペースは使えません。";
                    } elseif ($_GET['error'] === 'duplicate') {
                        echo "⚠ そのメールアドレスは既に登録されています。";
                    } elseif ($_GET['error'] === 'terms') {
                        echo "⚠ 利用規約への同意が必要です。";
                    }
                    ?>
                </div>
        <?php endif; ?>
            
            <button class="button-primary" type="submit" id="submit_btn" disabled>登録する</button>
        </form>
        
        <div class="bottom-links">
            すでにアカウントをお持ちですか？ <a href="login-input.php"><strong>ログイン</strong></a>
        </div>  
    </div>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const icons = document.querySelectorAll('.toggle-password');
        icons.forEach(icon => {
            icon.addEventListener('click', function() {
                const wrapper = this.closest('.password-wrapper');
                const input = wrapper.querySelector('input');
                if (input) {
                    const type = input.getAttribute('type') === 'password' ? 'text' : 'password';
                    input.setAttribute('type', type);
                    this.classList.toggle('fa-eye');
                    this.classList.toggle('fa-eye-slash');
                }
            });
        });

        const checkbox = document.getElementById('agree_terms_check');
        const submitBtn = document.getElementById('submit_btn');

        checkbox.addEventListener('change', function() {
            if (this.checked) {
                submitBtn.disabled = false; 
            } else {
                submitBtn.disabled = true;  
            }
        });
    });
    </script>
</body>
</html>