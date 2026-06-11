<?php
require 'session_config.php'; 
$pdo = new PDO('mysql:host=localhost;dbname=kotodama;charset=utf8', 'kotodama_user', 'kotodama_pass'); 

if (isset($_SESSION['user'])) {
    
    $user_id = $_SESSION['user']['id']; 

    $points_sql = "SELECT SUM(point_change) AS total_points FROM point_history WHERE user_id = ?";
    $stmt = $pdo->prepare($points_sql);
    $stmt->execute([$user_id]);
    $points_data = $stmt->fetch(PDO::FETCH_ASSOC);
    

    $user_total_points = $points_data['total_points'] ?? 0; 
    // Show campaigns that are active or ended within 7 days (for winner showcase)
    // Campaigns older than 7 days are automatically hidden
    // Ended campaigns (showcase window) appear first, then active campaigns
    $camp_sql = "SELECT * FROM campaigns 
                 WHERE (
                     end_date > NOW() 
                     OR (end_date <= NOW() AND end_date > DATE_SUB(NOW(), INTERVAL 7 DAY))
                 )
                 ORDER BY CASE WHEN end_date > NOW() THEN 1 ELSE 0 END, end_date DESC";   
    $campaigns = $pdo->query($camp_sql);

} else {
    header('Location: login-input.php');
    exit;
}
?>

<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>キャンペーン</title>
    <link rel="icon" href="images/logo.png" type="image/png">
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/campaigns.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
    <?php require '_header.php'; ?>
    
    <div class="main-content">
        <main class="containers">
            <?php require 'nav.php'; ?>
            
            <div class="page-header">
                <div class="header-content">
                    <p class="eyebrow">CAMPAIGNS</p>
                    <h1>キャンペーン</h1>
                    <p class="lede">
                        貯まった読書ポイントを使って、豪華賞品が当たる抽選や<br>
                        お得なクーポンへの交換に参加しましょう。
                    </p>
                    <div class="header-stats">
                        <i class="fas fa-info-circle"></i> ポイントは本の購入やレビューで貯まります
                    </div>
                </div>
                
                <div class="header-card">
                    <div class="points-label">現在の保有ポイント</div>
                    <div class="points-value">
                        <?php echo number_format($user_total_points); ?> <span class="unit">ポイント</span>
                    </div>
                    <a href="point_history.php" class="history-link">ポイント履歴を見る &rarr;</a>
                </div>
            </div>

            <div class="campaign-grid">
                <?php if ($campaigns->rowCount() > 0): ?>
                    <?php 
                    $campaigns_array = $campaigns->fetchAll(PDO::FETCH_ASSOC);
                    $ended_campaigns = [];
                    $active_campaigns = [];
                    
                    foreach ($campaigns_array as $campaign) {
                        if (strtotime($campaign['end_date']) < time()) {
                            $ended_campaigns[] = $campaign;
                        } else {
                            $active_campaigns[] = $campaign;
                        }
                    }
                    ?>
                    
                    <?php if (!empty($ended_campaigns)): ?>
                        <!-- Showcase Window Section Header -->
                        <div class="showcase-section-header">
                            <i class="fas fa-hourglass-end"></i>
                            <div class="showcase-section-header-text">
                                <h3>当選者発表中</h3>
                                <p>終了したキャンペーンの当選者を発表しています（7日間）</p>
                            </div>
                        </div>
                        
                        <?php foreach ($ended_campaigns as $row): ?>
                            <?php 
                                $campaign_ended = strtotime($row['end_date']) < time();
                                $status_label = $campaign_ended ? '終了' : '開催中';
                                $status_class = $campaign_ended ? 'ended' : 'active';
                            ?>
                            <div class="campaign-card <?php echo $status_class; ?>">
                                <?php if ($campaign_ended): ?>
                                    <div class="status-badge ended-badge">終了</div>
                                <?php else: ?>
                                    <div class="status-badge active-badge">開催中</div>
                                <?php endif; ?>
                                <img src="<?php echo htmlspecialchars($row['image_url']); ?>" alt="<?php echo htmlspecialchars($row['campaign_name']); ?>">
                                <div class="card-content">
                                    <h3><?php echo htmlspecialchars($row['campaign_name']); ?></h3>
                                    <p><?php // echo $row['description']; // Optional: Show description ?></p>
                                    <div class="points">
                                        ポイントコスト: <?php echo number_format($row['points_required']); ?> ポイント
                                    </div>
                                    <a href="campaign_detail.php?id=<?php echo $row['campaign_id']; ?>" class="btn <?php echo $campaign_ended ? 'btn-view-winners' : 'btn-participate'; ?>">
                                        <?php echo $campaign_ended ? '当選者を見る' : '詳しく見る'; ?>
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    
                    <?php if (!empty($active_campaigns)): ?>
                        <!-- Active Campaigns Section Header -->
                        <div class="active-section-header">
                            <i class="fas fa-calendar-check"></i>
                            <div class="active-section-header-text">
                                <h3>開催中のキャンペーン</h3>
                                <p>今すぐ参加できるキャンペーン一覧</p>
                            </div>
                        </div>
                        
                        <?php foreach ($active_campaigns as $row): ?>
                            <?php 
                                $campaign_ended = strtotime($row['end_date']) < time();
                                $status_label = $campaign_ended ? '終了' : '開催中';
                                $status_class = $campaign_ended ? 'ended' : 'active';
                                $is_lottery = ($row['campaign_id'] === 7);
                                $card_class = $is_lottery ? 'campaign-card lottery-special' : 'campaign-card ' . $status_class;
                            ?>
                            <div class="<?php echo $card_class; ?>">
                                <?php if (!$is_lottery): ?>
                                    <?php if ($campaign_ended): ?>
                                        <div class="status-badge ended-badge">終了</div>
                                    <?php else: ?>
                                        <div class="status-badge active-badge">開催中</div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <div class="special-badge">🎴 常時開催</div>
                                <?php endif; ?>
                                <img src="<?php echo htmlspecialchars($row['image_url']); ?>" alt="<?php echo htmlspecialchars($row['campaign_name']); ?>" <?php echo $is_lottery ? 'onerror="this.style.display=\'none\'"' : ''; ?>>
                                <div class="card-content">
                                    <h3><?php echo htmlspecialchars($row['campaign_name']); ?></h3>
                                    <?php if ($is_lottery): ?>
                                        <p class="campaign-desc">9枚のカードから当たりを引こう！</p>
                                    <?php endif; ?>
                                    <div class="points">
                                        <?php if ($is_lottery): ?>
                                            ポイントコスト: <?php echo number_format($row['points_required']); ?> ポイント / 1回
                                        <?php else: ?>
                                            ポイントコスト: <?php echo number_format($row['points_required']); ?> ポイント
                                        <?php endif; ?>
                                    </div>
                                    <a href="campaign_detail.php?id=<?php echo $row['campaign_id']; ?>" class="btn <?php echo $is_lottery ? 'btn-lottery' : ($campaign_ended ? 'btn-view-winners' : 'btn-participate'); ?>">
                                        <?php if ($is_lottery): ?>
                                            <i class="fas fa-play"></i> 挑戦する
                                        <?php else: ?>
                                            <?php echo $campaign_ended ? '当選者を見る' : '詳しく見る'; ?>
                                        <?php endif; ?>
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                <?php else: ?>
                    <p>現在開催中のキャンペーンはありません。</p>
                <?php endif; ?>
            </div>
        </main>
    </div>
    <?php require 'footer.php'; ?>
</body>
</html>
<?php
$pdo = null;
?>