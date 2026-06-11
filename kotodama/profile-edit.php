<?php
require 'session_config.php';

if (!isset($_SESSION['user']['id']) && !isset($_SESSION['user_id'])) {
    header('Location: login-input.php');
    exit;
}

$user_id = $_SESSION['user']['id'] ?? $_SESSION['user_id'];

try {
    $pdo = new PDO('mysql:host=localhost;dbname=kotodama;charset=utf8', 'kotodama_user', 'kotodama_pass');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die('データベース接続エラー');
}

$message = '';
$messageType = '';

if (isset($_SESSION['success_message'])) {
    $message = $_SESSION['success_message'];
    $messageType = 'success';
    unset($_SESSION['success_message']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $message = '不正なリクエストです。もう一度お試しください。';
        $messageType = 'error';
    } else {
        $user_name = trim(htmlspecialchars($_POST['user_name'] ?? '', ENT_QUOTES, 'UTF-8'));
        $email = trim(filter_var($_POST['email'] ?? '', FILTER_SANITIZE_EMAIL));
        $phone = preg_replace('/[^0-9]/', '', $_POST['phone'] ?? '');
        $new_password = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';

        $postal_code = trim($_POST['postal_code'] ?? '');
        $prefecture = trim(htmlspecialchars($_POST['prefecture'] ?? '', ENT_QUOTES, 'UTF-8'));
        $city = trim(htmlspecialchars($_POST['city'] ?? '', ENT_QUOTES, 'UTF-8'));
        $street_address = trim(htmlspecialchars($_POST['street_address'] ?? '', ENT_QUOTES, 'UTF-8'));
        $building_name = trim(htmlspecialchars($_POST['building_name'] ?? '', ENT_QUOTES, 'UTF-8'));

        $errors = [];
        
        if (empty($user_name)) {
            $errors[] = 'お名前を入力してください。';
        }
        
        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = '有効なメールアドレスを入力してください。';
        }

        $stmt = $pdo->prepare('SELECT user_id FROM users WHERE email = ? AND user_id != ?');
        $stmt->execute([$email, $user_id]);
        if ($stmt->fetch()) {
            $errors[] = 'このメールアドレスは既に使用されています。';
        }

        if (!empty($new_password)) {
            if (strlen($new_password) < 8) {
                $errors[] = 'パスワードは8文字以上で入力してください。';
            }
            if ($new_password !== $confirm_password) {
                $errors[] = 'パスワードが一致しません。';
            }
        }
        
        if (empty($errors)) {
            try {
                $pdo->beginTransaction();
                
                if (!empty($new_password)) {
                    $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare('UPDATE users SET user_name = ?, email = ?, password = ? WHERE user_id = ?');
                    $stmt->execute([$user_name, $email, $hashed_password, $user_id]);
                } else {
                    $stmt = $pdo->prepare('UPDATE users SET user_name = ?, email = ? WHERE user_id = ?');
                    $stmt->execute([$user_name, $email, $user_id]);
                }

                $stmt = $pdo->prepare('SELECT address_id FROM user_addresses WHERE user_id = ?');
                $stmt->execute([$user_id]);
                $existing_address = $stmt->fetch();
                
                if ($existing_address) {
                    $stmt = $pdo->prepare('UPDATE user_addresses SET postal_code = ?, prefecture = ?, city = ?, street_address = ?, building_name = ?, phone_number = ? WHERE user_id = ?');
                    $stmt->execute([$postal_code, $prefecture, $city, $street_address, $building_name, $phone, $user_id]);
                } else {
                    $stmt = $pdo->prepare('INSERT INTO user_addresses (user_id, postal_code, prefecture, city, street_address, building_name, phone_number) VALUES (?, ?, ?, ?, ?, ?, ?)');
                    $stmt->execute([$user_id, $postal_code, $prefecture, $city, $street_address, $building_name, $phone]);
                }
                
                $pdo->commit();

                $_SESSION['user']['user_name'] = $user_name;
                $_SESSION['user']['email'] = $email;
                
                $_SESSION['success_message'] = 'プロフィールを更新しました。';
                header('Location: profile-edit.php');
                exit;
                
            } catch (Exception $e) {
                $pdo->rollBack();
                $message = '更新に失敗しました。もう一度お試しください。';
                $messageType = 'error';
            }
        } else {
            $message = implode('<br>', $errors);
            $messageType = 'error';
        }
    }
}

$stmt = $pdo->prepare('SELECT * FROM users WHERE user_id = ?');
$stmt->execute([$user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

$stmt_balance = $pdo->prepare("SELECT SUM(point_change) as total FROM point_history WHERE user_id = :id");
$stmt_balance->execute([':id' => $user_id]);
$balance_result = $stmt_balance->fetch(PDO::FETCH_ASSOC);
$current_points = $balance_result['total'] ?? 0;

if (!$user) {
    header('Location: logout.php');
    exit;
}

$stmt = $pdo->prepare('SELECT * FROM user_addresses WHERE user_id = ? ORDER BY address_id DESC LIMIT 1');
$stmt->execute([$user_id]);
$address = $stmt->fetch(PDO::FETCH_ASSOC);

// Generate CSRF token only if it doesn't exist (don't overwrite)
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function h($str) {
    return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>会員情報変更 - コトダマ書店</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        :root {
            --accent-color: #5B3256;
            --accent-light: #8B5A8B;
            --bg-gradient: linear-gradient(135deg, #faf8fb 0%, #f5f0f8 100%);
        }
        
        .profile-container {
            max-width: 700px;
            margin: 0 auto;
            padding: 30px 20px;
        }
        
        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: var(--accent-color);
            text-decoration: none;
            font-size: 0.95rem;
            margin-bottom: 20px;
            transition: opacity 0.2s;
        }
        
        .back-link:hover {
            opacity: 0.7;
        }
        
        .profile-hero {
            background: var(--bg-gradient);
            border-radius: 16px;
            padding: 40px;
            margin-bottom: 30px;
            text-align: center;
            border: 1px solid #e8e0ed;
        }
        
        .profile-hero .hero-eyebrow {
            font-size: 0.85rem;
            letter-spacing: 2px;
            color: var(--accent-color);
            margin-bottom: 10px;
            text-transform: uppercase;
        }
        
        .profile-hero h1 {
            font-size: 1.8rem;
            color: #333;
            margin: 0 0 10px 0;
        }
        
        .profile-hero p {
            color: #666;
            margin: 0;
        }
        
        .message {
            padding: 15px 20px;
            border-radius: 10px;
            margin-bottom: 25px;
            display: flex;
            align-items: flex-start;
            gap: 12px;
        }
        
        .message-success {
            background: #f0fdf4;
            color: #16a34a;
            border: 1px solid #bbf7d0;
        }
        
        .message-error {
            background: #fef2f2;
            color: #dc3545;
            border: 1px solid #fecaca;
        }
        
        .message i {
            margin-top: 2px;
        }
        
        .form-card {
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 2px 16px rgba(91, 50, 86, 0.08);
            overflow: hidden;
            margin-bottom: 25px;
        }
        
        .form-section {
            padding: 25px 30px;
            border-bottom: 1px solid #f0ebf3;
        }
        
        .form-section:last-child {
            border-bottom: none;
        }
        
        .form-section-title {
            font-size: 1.1rem;
            font-weight: 600;
            color: #333;
            margin: 0 0 20px 0;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .form-section-title i {
            color: var(--accent-color);
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group:last-child {
            margin-bottom: 0;
        }
        
        .form-label {
            display: block;
            font-weight: 500;
            color: #444;
            margin-bottom: 8px;
            font-size: 0.95rem;
        }
        
        .form-label .required {
            color: #dc3545;
            margin-left: 4px;
        }
        
        .form-input {
            width: 100%;
            padding: 12px 16px;
            border: 1px solid #e0d8e5;
            border-radius: 10px;
            font-size: 1rem;
            transition: all 0.2s;
            box-sizing: border-box;
        }
        
        .form-input:focus {
            outline: none;
            border-color: var(--accent-color);
            box-shadow: 0 0 0 3px rgba(91, 50, 86, 0.1);
        }
        
        .form-input::placeholder {
            color: #aaa;
        }
        
        .form-hint {
            font-size: 0.85rem;
            color: #888;
            margin-top: 6px;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }
        
        .form-row-3 {
            display: grid;
            grid-template-columns: 1fr;
            gap: 15px;
        }
        
        .form-row-2 {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
        }
        
        .point-display {
            background: linear-gradient(135deg, #faf8fb, #f5f0f8);
            border-radius: 10px;
            padding: 15px 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        
        .point-display .label {
            color: #666;
            font-size: 0.95rem;
        }
        
        .point-display .value {
            font-size: 1.3rem;
            font-weight: 700;
            color: var(--accent-color);
        }
        
        .point-display .value i {
            margin-right: 8px;
        }
        
        .password-note {
            background: #fffbeb;
            border: 1px solid #fde68a;
            border-radius: 8px;
            padding: 12px 16px;
            font-size: 0.9rem;
            color: #92400e;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .submit-section {
            padding: 25px 30px;
            background: linear-gradient(135deg, #faf8fb, #f5f0f8);
            display: flex;
            justify-content: center;
            gap: 15px;
        }
        
        .btn-submit {
            background: linear-gradient(135deg, var(--accent-color), var(--accent-light));
            color: #fff;
            border: none;
            padding: 14px 40px;
            border-radius: 10px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            transition: all 0.3s;
        }
        
        .btn-submit:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(91, 50, 86, 0.3);
        }
        
        .btn-cancel {
            background: #fff;
            color: #666;
            border: 1px solid #ddd;
            padding: 14px 30px;
            border-radius: 10px;
            font-size: 1rem;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.2s;
        }
        
        .btn-cancel:hover {
            background: #f5f5f5;
            border-color: #ccc;
        }
        
        @media (max-width: 600px) {
            .profile-hero {
                padding: 30px 20px;
            }
            
            .form-section {
                padding: 20px;
            }
            
            .form-row,
            .form-row-2,
            .form-row-3 {
                grid-template-columns: 1fr;
            }
            
            .submit-section {
                flex-direction: column;
            }
            
            .btn-submit,
            .btn-cancel {
                width: 100%;
                justify-content: center;
            }
        }
    </style>
</head>
<body>

<?php require '_header.php'; ?>

<div class="profile-container">
    
    <a href="myaccount.php" class="back-link">
        <i class="fas fa-arrow-left"></i> マイページに戻る
    </a>
    
    <div class="profile-hero">
        <p class="hero-eyebrow">PROFILE SETTINGS</p>
        <h1>会員情報変更</h1>
        <p>お名前、メールアドレス、パスワードの変更ができます。</p>
    </div>
    
    <?php if ($message): ?>
        <div class="message message-<?= $messageType ?>">
            <i class="fas <?= $messageType === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle' ?>"></i>
            <div><?= $message ?></div>
        </div>
    <?php endif; ?>
    
    <form method="POST" action="profile-edit.php" id="profileForm">
        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
        
        <div class="form-card">
            <div class="form-section">
                <h2 class="form-section-title">
                    <i class="fas fa-user"></i> 基本情報
                </h2>
                
                <div class="form-group">
                    <label class="form-label">
                        お名前<span class="required">*</span>
                    </label>
                    <input type="text" name="user_name" class="form-input" 
                           value="<?= h($user['user_name']) ?>" required>
                </div>
                
                <div class="form-group">
                    <label class="form-label">
                        メールアドレス<span class="required">*</span>
                    </label>
                    <input type="email" name="email" class="form-input" 
                           value="<?= h($user['email']) ?>" required>
                </div>
                
                <div class="form-group">
                    <label class="form-label">保有ポイント</label>
                    <div class="point-display">
                        <span class="label">現在のポイント残高</span>
                        <span class="value">
                            <i class="fas fa-coins"></i><?= number_format($current_points ?? 0) ?> ポイント
                        </span>
                    </div>
                </div>
            </div>
            
            <div class="form-section">
                <h2 class="form-section-title">
                    <i class="fas fa-map-marker-alt"></i> お届け先住所
                </h2>
                
                <div class="form-group">
                    <label class="form-label">電話番号 <span class="required">*</span></label>
                    <input type="tel" name="phone" class="form-input" 
                           value="<?= h($address['phone_number'] ?? '') ?>" 
                           placeholder="09012345678">
                    <p class="form-hint">ハイフンなしで入力してください</p>
                </div>
                
                <div class="form-group">
                    <label class="form-label">郵便番号<span class="required">*</span></label>
                    <input type="text" id="postal_code" name="postal_code" class="form-input h-adr" 
                           value="<?= h($address['postal_code'] ?? '') ?>" 
                           placeholder="160-0023">
                </div>
                
                <div class="form-row-2">
                    <div class="form-group">
                        <label class="form-label">都道府県<span class="required">*</span></label>
                        <input type="text" id="prefecture" name="prefecture" class="form-input p-region" 
                               value="<?= h($address['prefecture'] ?? '') ?>" 
                               placeholder="東京都">
                    </div>
                    <div class="form-group">
                        <label class="form-label">市区町村<span class="required">*</span></label>
                        <input type="text" id="city" name="city" class="form-input p-locality" 
                               value="<?= h($address['city'] ?? '') ?>" 
                               placeholder="新宿区">
                    </div>
                </div>
                
                <div class="form-group">
                    <label class="form-label">住所<span class="required">*</span></label>
                    <input type="text" id="street_address" name="street_address" class="form-input p-street-address" 
                           value="<?= h($address['street_address'] ?? '') ?>" 
                           placeholder="西新宿1-1-1">
                </div>
                
                <div class="form-group">
                    <label class="form-label">建物名・部屋番号<span class="required">*</span></label>
                    <input type="text" name="building_name" class="form-input" 
                           value="<?= h($address['building_name'] ?? '') ?>" 
                           placeholder="新宿ビル 10F">
                </div>
            </div>
            
            <div class="form-section">
                <h2 class="form-section-title">
                    <i class="fas fa-lock"></i> パスワード変更
                </h2>
                
                <div class="password-note">
                    <i class="fas fa-info-circle"></i>
                    パスワードを変更する場合のみ入力してください。空欄の場合は変更されません。
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">新しいパスワード<span class="required">*</span></label>
                        <input type="password" name="new_password" class="form-input" 
                               placeholder="8文字以上">
                    </div>
                    <div class="form-group">
                        <label class="form-label">パスワード確認<span class="required">*</span></label>
                        <input type="password" name="confirm_password" class="form-input" 
                               placeholder="もう一度入力">
                    </div>
                </div>
            </div>
            
            <div class="submit-section">
                <a href="myaccount.php" class="btn-cancel">
                    <i class="fas fa-times"></i> キャンセル
                </a>
                <button type="submit" class="btn-submit">
                    <i class="fas fa-save"></i> 変更を保存
                </button>
            </div>
        </div>
    </form>
</div>

<script>
window.addEventListener('load', function() {
    const postalCodeInput = document.getElementById('postal_code');
    
    if (postalCodeInput) {
        // Both input and change events to trigger auto-fill
        postalCodeInput.addEventListener('input', debounce(function() {
            fetchAndFillAddress(this.value);
        }, 500));
        
        postalCodeInput.addEventListener('change', function() {
            fetchAndFillAddress(this.value);
        });
    }
});

function debounce(func, wait) {
    let timeout;
    return function executedFunction(...args) {
        const later = () => {
            clearTimeout(timeout);
            func.apply(this, args);
        };
        clearTimeout(timeout);
        timeout = setTimeout(later, wait);
    };
}

function fetchAndFillAddress(postalCodeValue) {
    const postalCode = postalCodeValue.trim().replace('-', '').replace(/\s/g, '');
    
    // 郵便番号が7文字になるまで待つ
    if (postalCode.length !== 7) {
        return;
    }
    
    console.log('郵便番号:', postalCode);
    
    // PHPエンドポイント経由でAPIを呼び出し
    const url = `api-postal-code.php?zipcode=${postalCode}`;
    console.log('リクエスト:', url);
    
    fetch(url)
        .then(response => {
            console.log('ステータス:', response.status);
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }
            return response.json();
        })
        .then(data => {
            console.log('レスポンス:', data);
            
            if (data.error) {
                console.error('APIエラー:', data.error);
                return;
            }
            
            if (data.results && data.results.length > 0) {
                const result = data.results[0];
                
                const prefecture = result.address1 || '';
                const city = result.address2 || '';
                const street = result.address3 || '';
                
                console.log('都道府県:', prefecture, '市区町村:', city, '住所:', street);
                
                // フォームに入力
                document.getElementById('prefecture').value = prefecture;
                document.getElementById('city').value = city;
                document.getElementById('street_address').value = street;
                // 建物名・部屋番号をクリア
                document.querySelector('input[name="building_name"]').value = '';
                
                console.log('✓ 住所情報を自動入力しました');
            } else {
                console.log('該当する郵便番号が見つかりません:', postalCode);
            }
        })
        .catch(error => {
            console.error('エラーが発生しました:', error.message);
        });
}
</script>

</body>
<?php require 'footer.php'; ?>
</html>