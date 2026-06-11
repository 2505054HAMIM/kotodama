<?php
require_once 'session_config.php';

try {
    $pdo = new PDO('mysql:host=localhost;dbname=kotodama;charset=utf8', 'kotodama_user', 'kotodama_pass');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    if (!isset($_SESSION['user'])) {
        header('Location: login-input.php');
        exit;
    }

    $user_id = $_SESSION['user']['id'];

    $stmt = $pdo->prepare("SELECT * FROM users WHERE user_id = :id");
    $stmt->execute([':id' => $user_id]);
    $user_data = $stmt->fetch(PDO::FETCH_ASSOC);

    $stmt_balance = $pdo->prepare("SELECT SUM(point_change) as total FROM point_history WHERE user_id = :id");
    $stmt_balance->execute([':id' => $user_id]);
    $balance_result = $stmt_balance->fetch(PDO::FETCH_ASSOC);
    $current_points = $balance_result['total'] ?? 0;

    $stmt_history = $pdo->prepare("SELECT * FROM point_history WHERE user_id = :id ORDER BY created_at DESC LIMIT 5");
    $stmt_history->execute([':id' => $user_id]);
    $history_list = $stmt_history->fetchAll(PDO::FETCH_ASSOC);

    $stmt_unused = $pdo->prepare("
        SELECT uc.*, o.order_id as used_order_id
        FROM user_coupons uc
        LEFT JOIN orders o ON uc.order_id = o.order_id
        WHERE uc.user_id = :uid AND uc.status = 'unused' AND uc.expiry_date >= CURDATE()
        ORDER BY uc.expiry_date ASC
    ");
    $stmt_unused->execute([':uid' => $user_id]);
    $unused_coupons = $stmt_unused->fetchAll(PDO::FETCH_ASSOC);

    $stmt_used = $pdo->prepare("
        SELECT uc.*, o.order_id as used_order_id, o.order_date
        FROM user_coupons uc
        LEFT JOIN orders o ON uc.order_id = o.order_id
        WHERE uc.user_id = :uid AND uc.status = 'used'
        ORDER BY uc.used_at DESC
        LIMIT 5
    ");
    $stmt_used->execute([':uid' => $user_id]);
    $used_coupons = $stmt_used->fetchAll(PDO::FETCH_ASSOC);

    $stmt_expired = $pdo->prepare("
        SELECT uc.*
        FROM user_coupons uc
        WHERE uc.user_id = :uid AND uc.status = 'unused' AND uc.expiry_date < CURDATE()
        ORDER BY uc.expiry_date DESC
        LIMIT 5
    ");
    $stmt_expired->execute([':uid' => $user_id]);
    $expired_coupons = $stmt_expired->fetchAll(PDO::FETCH_ASSOC);

    // Get recent campaign wins for notification
    $stmt_wins = $pdo->prepare("
        SELECT c.campaign_id, c.campaign_name, ce.created_at
        FROM campaign_entries ce
        JOIN campaigns c ON ce.campaign_id = c.campaign_id
        WHERE ce.user_id = :uid AND ce.is_winner = 1 AND ce.campaign_id != 7
        ORDER BY ce.created_at DESC
        LIMIT 3
    ");
    $stmt_wins->execute([':uid' => $user_id]);
    $recent_wins = $stmt_wins->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    die("Database Error: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>マイページ</title>
    <link rel="stylesheet" href="css/style.css"> 
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        body { background-color: #f4f6f8; }
        
        .dashboard-container {
            width: 100%;
            max-width: 1280px;
            margin: 40px auto;
            padding: 0 20px;
        }

        .welcome-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            flex-wrap: wrap; 
            gap: 15px;
        }

        .user-info h1 { font-size: 1.8rem; color: #333; margin: 0; }
        .user-info p { color: #666; margin: 5px 0 0 0; }

        .points-badge {
            background: linear-gradient(to right, #006400, #4CAF50);
            color: #fff;
            padding: 10px 25px;
            border-radius: 50px;
            font-weight: bold;
            font-size: 1.1rem;
            box-shadow: 0 4px 10px rgba(0, 100, 0, 0.3);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .dashboard-section {
            background: #fff;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 30px;
            border: 1px solid #e0e0e0;
            box-shadow: 0 4px 6px rgba(0,0,0,0.02);
        }
   
        .section-header {
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
            border-bottom: 2px solid #eee; 
            margin-bottom: 20px; 
            padding-bottom: 10px;
        }

        .section-header h2 {
            font-size: 1.3rem;
            color: #333;
            margin: 0;
        }

        .view-all-link {
            color: #006400; 
            text-decoration: none; 
            font-weight: bold; 
            font-size: 0.9rem;
        }

        .history-list { list-style: none; padding: 0; margin: 0; }
        .history-item { display: flex; justify-content: space-between; align-items: center; padding: 12px 0; border-bottom: 1px solid #f0f0f0; }
        .history-item:last-child { border-bottom: none; }
        .history-date { font-size: 0.9rem; color: #888; width: 150px; }
        .history-reason { flex-grow: 1; font-weight: 500; color: #444; }
        .history-change { font-weight: bold; font-size: 1.1rem; font-family: 'Courier New', Courier, monospace; }
        .pt-plus { color: #006400; }
        .pt-minus { color: #d32f2f; }

        .coupon-list { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 20px; }
        .coupon-ticket { background: linear-gradient(135deg, #fff3e0 0%, #ffe0b2 100%); border: 2px dashed #ff9800; border-radius: 10px; padding: 15px; padding-top: 35px; position: relative; display: flex; align-items: center; gap: 15px; min-height: 80px; }
        .coupon-ticket.used { background: linear-gradient(135deg, #f5f5f5 0%, #e0e0e0 100%); border-color: #bdbdbd; opacity: 0.8; }
        .coupon-ticket.used .coupon-icon { color: #9e9e9e; }
        .coupon-ticket.used .coupon-info strong { color: #757575; }
        .coupon-ticket.expired { background: linear-gradient(135deg, #ffebee 0%, #ffcdd2 100%); border-color: #e57373; opacity: 0.7; }
        .coupon-ticket.expired .coupon-icon { color: #e57373; }
        .coupon-ticket.expired .coupon-info strong { color: #c62828; text-decoration: line-through; }
        .coupon-icon { font-size: 2rem; color: #e65100; background: #fff; width: 50px; height: 50px; border-radius: 50%; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
        .coupon-info strong { display: block; color: #d84315; font-size: 1.1rem; margin-bottom: 4px; }
        .coupon-info { flex: 1; min-width: 0; }
        .coupon-code { background: #fff; padding: 2px 8px; border-radius: 4px; font-family: monospace; font-weight: bold; letter-spacing: 1px; color: #333; border: 1px solid #ffcc80; display: inline-block; }
        .coupon-date { font-size: 0.8rem; color: #777; margin-top: 5px; }
        .coupon-expiry { font-size: 0.75rem; color: #e65100; margin-top: 3px; }
        .coupon-status { position: absolute; top: 8px; left: 10px; padding: 3px 10px; border-radius: 12px; font-size: 0.7rem; font-weight: bold; z-index: 1; }
        .coupon-status.available { background: #c8e6c9; color: #2e7d32; }
        .coupon-status.used-badge { background: #e0e0e0; color: #616161; }
        .coupon-status.expired-badge { background: #ffcdd2; color: #c62828; }
        .coupon-used-info { font-size: 0.75rem; color: #757575; margin-top: 5px; }
        .coupon-used-info a { color: #006400; text-decoration: underline; }
        .no-coupons { text-align: center; color: #999; padding: 20px; background: #f9f9f9; border-radius: 8px; }
        .coupon-section-subtitle { font-size: 0.95rem; color: #666; margin: 20px 0 15px 0; padding-top: 15px; border-top: 1px dashed #ddd; }
        .coupon-section-subtitle i { margin-right: 8px; color: #9e9e9e; }

        .menu-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 20px; }
        .menu-card { background: white; padding: 25px; border-radius: 12px; text-decoration: none; color: #444; transition: transform 0.3s ease, box-shadow 0.3s ease; display: flex; flex-direction: column; align-items: center; text-align: center; border: 1px solid #eee; }
        .menu-card:hover { transform: translateY(-5px); box-shadow: 0 10px 20px rgba(0,0,0,0.08); border-color: #006400; }
        .menu-card i { font-size: 2rem; margin-bottom: 15px; color: #006400; background: #e8f5e9; width: 60px; height: 60px; line-height: 60px; border-radius: 50%; }
        .menu-card h3 { margin: 0 0 8px 0; font-size: 1.1rem; font-weight: bold; }
        .menu-card p { font-size: 0.85rem; color: #888; line-height: 1.4; margin: 0; }

        .logout-container { margin-top: 40px; text-align: center; padding-top: 20px; border-top: 1px solid #eee; }
        .btn-logout { color: #cc0000; font-weight: bold; text-decoration: none; border: 2px solid #cc0000; padding: 10px 30px; border-radius: 50px; transition: all 0.2s; display: inline-block; }
        .btn-logout:hover { background-color: #cc0000; color: white; }

        .winner-notification { background: linear-gradient(135deg, #ffd700 0%, #ffed4e 100%); border: 2px solid #ff9800; border-radius: 12px; padding: 20px; margin-bottom: 25px; box-shadow: 0 4px 12px rgba(255, 152, 0, 0.3); }
        .winner-notification-header { display: flex; align-items: center; gap: 15px; }
        .winner-notification-icon { font-size: 2.5rem; }
        .winner-notification-content h3 { margin: 0 0 8px 0; color: #f57f17; font-size: 1.3rem; }
        .winner-notification-content p { margin: 0; color: #8b6914; font-size: 0.95rem; }
        .winner-list-small { margin-top: 12px; padding: 12px; background: rgba(255,255,255,0.7); border-radius: 8px; }
        .winner-list-small ul { margin: 0; padding: 0 0 0 20px; }
        .winner-list-small li { color: #8b6914; font-size: 0.9rem; margin: 4px 0; }

    </style>
</head>
<body>

    <?php require '_header.php'; ?>

    <div class="dashboard-container">
        
        <div class="welcome-header">
            <div class="user-info">
                <h1>こんにちは, <?= htmlspecialchars($user_data['user_name']) ?>様</h1>
                <p>マイページへようこそ</p>
            </div>
            <div class="points-badge">
                <i class="fas fa-coins"></i> 
                <?= number_format($current_points) ?> ポイント
            </div>
        </div>



        <div class="dashboard-section" id="coupons">
            <div class="section-header">
                <h2><i class="fas fa-ticket-alt" style="color:#e65100; margin-right:10px;"></i>マイクーポン</h2>
            </div>
            
            <?php if (count($unused_coupons) > 0): ?>
                <div class="coupon-list">
                    <?php foreach ($unused_coupons as $coupon): ?>
                        <div class="coupon-ticket">
                            <span class="coupon-status available">利用可能</span>
                            <div class="coupon-icon"><i class="fas fa-percent"></i></div>
                            <div class="coupon-info">
                                <strong><?= htmlspecialchars($coupon['coupon_name']) ?></strong>
                                <span class="coupon-code"><?= $coupon['discount_value'] ?>% OFF</span>
                                <div class="coupon-date">発行日: <?= date('Y/m/d', strtotime($coupon['created_at'])) ?></div>
                                <div class="coupon-expiry">有効期限: <?= date('Y/m/d', strtotime($coupon['expiry_date'])) ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="no-coupons">
                    <p>現在利用可能なクーポンはありません。</p>
                    <a href="campaigns.php" style="color:#006400; text-decoration:underline;">キャンペーンでクーポンを獲得する</a>
                </div>
            <?php endif; ?>

            <?php if (count($used_coupons) > 0): ?>
                <p class="coupon-section-subtitle"><i class="fas fa-check-circle"></i>使用済みクーポン (最新5件)</p>
                <div class="coupon-list">
                    <?php foreach ($used_coupons as $coupon): ?>
                        <div class="coupon-ticket used">
                            <span class="coupon-status used-badge">使用済み</span>
                            <div class="coupon-icon"><i class="fas fa-check"></i></div>
                            <div class="coupon-info">
                                <strong><?= htmlspecialchars($coupon['coupon_name']) ?></strong>
                                <span class="coupon-code"><?= $coupon['discount_value'] ?>% OFF</span>
                                <div class="coupon-used-info">
                                    <?= date('Y/m/d', strtotime($coupon['used_at'])) ?> に使用
                                    <?php if ($coupon['used_order_id']): ?>
                                        - <a href="purchase_history.php?order_id=<?= $coupon['used_order_id'] ?>">注文 #<?= str_pad($coupon['used_order_id'], 8, '0', STR_PAD_LEFT) ?></a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if (count($expired_coupons) > 0): ?>
                <p class="coupon-section-subtitle"><i class="fas fa-clock"></i>期限切れクーポン (最新5件)</p>
                <div class="coupon-list">
                    <?php foreach ($expired_coupons as $coupon): ?>
                        <div class="coupon-ticket expired">
                            <span class="coupon-status expired-badge">期限切れ</span>
                            <div class="coupon-icon"><i class="fas fa-times"></i></div>
                            <div class="coupon-info">
                                <strong><?= htmlspecialchars($coupon['coupon_name']) ?></strong>
                                <span class="coupon-code"><?= $coupon['discount_value'] ?>% OFF</span>
                                <div class="coupon-used-info">
                                    <?= date('Y/m/d', strtotime($coupon['expiry_date'])) ?> に期限切れ
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="dashboard-section">
            <div class="section-header">
                <h2><i class="fas fa-history" style="color:#006400; margin-right:10px;"></i>ポイント履歴 (最新5件)</h2>
                <a href="point_history.php" class="view-all-link">すべて見る &rarr;</a>
            </div>

            <?php if (count($history_list) > 0): ?>
                <ul class="history-list">
                    <?php foreach ($history_list as $history): ?>
                        <li class="history-item">
                            <span class="history-date"><?= date('Y/m/d H:i', strtotime($history['created_at'])) ?></span>
                            <span class="history-reason"><?= htmlspecialchars($history['reason']) ?></span>
                            <?php 
                                $amount = $history['point_change'];
                                $class = ($amount >= 0) ? 'pt-plus' : 'pt-minus';
                                $sign = ($amount >= 0) ? '+' : '';
                            ?>
                            <span class="history-change <?= $class ?>">
                                <?= $sign . number_format($amount) ?> 
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p style="color:#999; text-align:center; padding:20px;">履歴はありません。</p>
            <?php endif; ?>
        </div>

        <div class="menu-grid">
            <a href="purchase_history.php" class="menu-card">
                <i class="fas fa-box-open"></i>
                <h3>購入履歴</h3>
                <p>過去の注文履歴や配送状況を確認します。</p>
            </a>

            <a href="profile-edit.php" class="menu-card">
                <i class="fas fa-user-cog"></i>
                <h3>会員情報変更</h3>
                <p>お名前、メールアドレス、パスワード、住所の変更。</p>
            </a>

            <a href="favorite.php" class="menu-card">
                <i class="fas fa-heart"></i>
                <h3>お気に入り</h3>
                <p>気になった商品をリストアップしています。</p>
            </a>

            <a href="campaigns.php" class="menu-card">
                <i class="fas fa-gift"></i>
                <h3>キャンペーン</h3>
                <p>ポイントを使って特典と交換します。</p>
            </a>

            <a href="my_messages.php" class="menu-card">
                <i class="fas fa-message"></i>
                <h3>お問い合わせ履歴</h3>
                <p>過去の質問に回答します。</p>
            </a>
        </div>

        <div class="logout-container">
            <a href="logout.php" class="btn-logout">
                <i class="fas fa-sign-out-alt"></i> ログアウト
            </a>
        </div>

    </div>
    <?php require_once 'footer.php'; ?>
</body>
</html>