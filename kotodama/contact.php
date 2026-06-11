<?php
require_once 'session_config.php';
require_once 'functions.php';
require_once '_header.php'; 

$name_val = "";
$email_val = "";

if (isset($_SESSION['user']['name'])) {
    $name_val = $_SESSION['user']['name'];
}
if (isset($_SESSION['user']['email'])) { 
    $email_val = $_SESSION['user']['email'];
}
?>

<style>
    .contact-container {
        max-width: 600px;
        margin: 50px auto;
        padding: 30px;
        background: #f9f9f9;
        border-radius: 8px;
        box-shadow: 0 4px 15px rgba(0,0,0,0.1);
    }
    .form-group {
        margin-bottom: 20px;
    }
    .form-group label {
        display: block;
        margin-bottom: 8px;
        font-weight: bold;
        color: #333;
    }
    .form-group input, 
    .form-group textarea {
        width: 100%;
        padding: 12px;
        border: 1px solid #ddd;
        border-radius: 5px;
        font-size: 16px;
        box-sizing: border-box;
    }
    .send-btn {
        width: 100%;
        padding: 15px;
        background-color: #2e7d32;
        color: white;
        border: none;
        border-radius: 5px;
        font-size: 18px;
        cursor: pointer;
        transition: background 0.3s;
    }
    .send-btn:hover {
        background-color: #1b5e20;
    }
    /* Modal styles for submission feedback */
    .modal-overlay { 
        position: fixed; inset: 0; 
        background: rgba(0,0,0,0.6); 
        backdrop-filter: blur(4px);
        display: none; align-items: center; justify-content: center; 
        z-index: 1200; 
        animation: fadeIn 0.3s ease;
    }
    .modal-overlay.open { display: flex; }
    @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
    @keyframes slideUp { from { opacity: 0; transform: translateY(30px) scale(0.95); } to { opacity: 1; transform: translateY(0) scale(1); } }
    .modal-card { 
        background: linear-gradient(145deg, #ffffff 0%, #f8f9fa 100%); 
        width: 440px; max-width: calc(100% - 32px); 
        border-radius: 16px; 
        padding: 32px; 
        box-shadow: 0 25px 60px rgba(0,0,0,0.3);
        animation: slideUp 0.4s ease;
        text-align: center;
    }
    .modal-card .modal-icon {
        width: 70px; height: 70px;
        background: linear-gradient(135deg, #4CAF50 0%, #2e7d32 100%);
        border-radius: 50%;
        display: flex; align-items: center; justify-content: center;
        margin: 0 auto 20px;
        box-shadow: 0 8px 20px rgba(46,125,50,0.3);
    }
    .modal-card .modal-icon i { color: #fff; font-size: 32px; }
    .modal-card h3 { 
        margin: 0 0 12px; 
        font-size: 1.5rem; 
        color: #2e7d32;
        font-weight: 600;
    }
    .modal-card p { 
        color: #555; 
        line-height: 1.7; 
        margin: 0 0 24px;
        font-size: 0.95rem;
    }
    .modal-actions { 
        display: flex; gap: 12px; 
        justify-content: center; 
        flex-wrap: wrap;
    }
    .btn-primary { 
        background: linear-gradient(135deg, #4CAF50 0%, #2e7d32 100%); 
        color: #fff; border: none; 
        padding: 12px 24px; border-radius: 8px; 
        cursor: pointer; 
        font-weight: 600; font-size: 0.95rem;
        transition: all 0.3s ease;
        box-shadow: 0 4px 15px rgba(46,125,50,0.3);
    }
    .btn-primary:hover { 
        transform: translateY(-2px); 
        box-shadow: 0 6px 20px rgba(46,125,50,0.4);
    }
    .btn-secondary { 
        background: #fff; color: #555; 
        border: 2px solid #ddd; 
        padding: 12px 24px; border-radius: 8px; 
        cursor: pointer; 
        font-weight: 500; font-size: 0.95rem;
        transition: all 0.3s ease;
    }
    .btn-secondary:hover { 
        border-color: #2e7d32; 
        color: #2e7d32;
        background: #f0fff0;
    }
</style>
<link rel="stylesheet" href="css/style.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
<div class="contact-container">
    <h2 style="text-align: center; margin-bottom: 20px;">お問い合わせ</h2>
    <p style="text-align: center; margin-bottom: 30px; color: #666;">
        ご質問やご要望がございましたら、下記フォームよりお送りください。<br>
    </p>

    <form action="process_contact.php" method="POST">
        <?php echo csrf_field(); ?>
        <div class="form-group">
            <label>お名前</label>
            <input type="text" name="name" value="<?php echo htmlspecialchars($name_val); ?>" required placeholder="山田 太郎">
        </div>

        <div class="form-group">
            <label>メールアドレス</label>
            <input type="email" name="email" value="<?php echo htmlspecialchars($email_val); ?>" required placeholder="example@email.com">
        </div>

        <div class="form-group">
            <label>お問い合わせ内容</label>
            <textarea name="message" rows="6" required placeholder="ここにメッセージを入力してください..."></textarea>
        </div>

        <button type="submit" class="send-btn">送信する</button>

    </form>
</div>

<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (isset($_SESSION['flash_contact'])):
    $flash = $_SESSION['flash_contact'];
    unset($_SESSION['flash_contact']);
    $email_q = isset($flash['email']) ? urlencode($flash['email']) : '';
    $name_q = isset($flash['name']) ? urlencode($flash['name']) : '';
?>
    <div id="contactModal" class="modal-overlay open" role="dialog" aria-modal="true">
        <div class="modal-card">
            <div class="modal-icon">
                <i class="fas <?= $flash['status'] === 'success' ? 'fa-check' : 'fa-exclamation-triangle' ?>"></i>
            </div>
            <h3><?= htmlspecialchars($flash['status'] === 'success' ? '送信完了！' : 'エラー', ENT_QUOTES, 'UTF-8') ?></h3>
            <p><?= htmlspecialchars($flash['message'], ENT_QUOTES, 'UTF-8') ?></p>
            <div class="modal-actions">
                <?php if ($flash['action'] === 'myaccount'): ?>
                    <button class="btn-secondary" id="modalClose">閉じる</button>
                    <button class="btn-primary" id="goAccount"><i class="fas fa-envelope"></i> メッセージを確認</button>
                <?php elseif ($flash['action'] === 'choose_auth'): ?>
                    <button class="btn-secondary" id="modalClose">後で</button>
                    <button class="btn-primary" id="signupBtn"><i class="fas fa-user-plus"></i> 新規登録</button>
                    <button class="btn-secondary" id="loginBtn"><i class="fas fa-sign-in-alt"></i> ログイン</button>
                <?php else: ?>
                    <button class="btn-primary" id="modalClose">OK</button>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <script>
        (function(){
            var modal = document.getElementById('contactModal');
            function close(){ modal.classList.remove('open'); setTimeout(function(){ modal.style.display='none'; },300); }
            document.getElementById('modalClose').addEventListener('click', close);
            var goAccount = document.getElementById('goAccount'); if(goAccount) goAccount.addEventListener('click', function(){ location.href='my_messages.php'; });
            var signupBtn = document.getElementById('signupBtn'); if(signupBtn) signupBtn.addEventListener('click', function(){ location.href='signup.php?email=<?= $email_q ?>&name=<?= $name_q ?>'; });
            var loginBtn = document.getElementById('loginBtn'); if(loginBtn) loginBtn.addEventListener('click', function(){ location.href='login-input.php'; });
        })();
    </script>
<?php endif; ?>

<?php require_once 'footer.php'; ?>