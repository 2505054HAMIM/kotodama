<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once 'session_config.php';
require_once 'functions.php';

$pdo = new PDO('mysql:host=localhost;dbname=kotodama;charset=utf8', 'kotodama_user', 'kotodama_pass');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

if (!isset($_SESSION['user']['id'])) {
    header("Location: login-input.php");
    exit();
}

$current_user_id = $_SESSION['user']['id'];
$campaign_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($campaign_id === 0) {
    header("Location: campaigns.php");
    exit();
}

try {
    $stmt_points = $pdo->prepare("SELECT SUM(point_change) AS total_points FROM point_history WHERE user_id = :user_id");
    $stmt_points->bindParam(':user_id', $current_user_id, PDO::PARAM_INT);
    $stmt_points->execute();
    $user_total_points = $stmt_points->fetch()['total_points'] ?? 0;

    $stmt_campaign = $pdo->prepare("SELECT * FROM campaigns WHERE campaign_id = :campaign_id");
    $stmt_campaign->bindParam(':campaign_id', $campaign_id, PDO::PARAM_INT);
    $stmt_campaign->execute();
    $campaign = $stmt_campaign->fetch();

    if (!$campaign) {
        header("Location: campaigns.php");
        exit();
    }

    $stmt_entry = $pdo->prepare("SELECT COUNT(*) FROM campaign_entries WHERE user_id = :user_id AND campaign_id = :campaign_id");
    $stmt_entry->execute([':user_id' => $current_user_id, ':campaign_id' => $campaign_id]);
    $already_entered = ($stmt_entry->fetchColumn() > 0);

    $stmt_participants = $pdo->prepare("
        SELECT SUBSTRING(u.user_name, 1, 1) as initial 
        FROM campaign_entries ce 
        JOIN users u ON ce.user_id = u.user_id 
        WHERE ce.campaign_id = :campaign_id 
        ORDER BY ce.created_at DESC 
        LIMIT 4
    ");
    $stmt_participants->execute([':campaign_id' => $campaign_id]);
    $participants = $stmt_participants->fetchAll(PDO::FETCH_ASSOC);

    $stmt_count = $pdo->prepare("SELECT COUNT(*) FROM campaign_entries WHERE campaign_id = :campaign_id");
    $stmt_count->execute([':campaign_id' => $campaign_id]);
    $participant_count = (int)$stmt_count->fetchColumn();

    $show_progress = false;
    $target_count = 100; 
    $btn_text = "応募する (Enter)"; 
    $stat_label = "人が応募しました"; 
    $modal_verb = "参加"; 

    $is_review_quest = false;
    $has_completed_quest = false;

    switch ($campaign_id) {
        case 2: 
            $show_progress = true;
            $stat_label = "件のレビュー";
            $modal_verb = "参加";
            $is_review_quest = true;

            $quest_sql = "SELECT COUNT(*) FROM reviews WHERE user_id = :uid AND created_at >= '2025-12-01'";
            $stmt_quest = $pdo->prepare($quest_sql);
            $stmt_quest->execute([':uid' => $current_user_id]);
            $review_count = $stmt_quest->fetchColumn();

            if ($review_count > 0) {
                $has_completed_quest = true;
                $btn_text = "キャンペーンに参加する"; 
            } else {
                $has_completed_quest = false;
                $btn_text = "レビューを書く";
            }
            break;
            
        case 3: 
        case 6: 
            $btn_text = "交換する";
            $stat_label = "人が交換済み";
            $modal_verb = "交換";
            break;

        case 7: // カードくじキャンペーン
            $btn_text = "カードを選ぶ";
            $stat_label = "回プレイ";
            $modal_verb = "挑戦";
            $is_lottery = true;
            
            // Get user's lottery stats from campaign_entries
            $stmt_lottery_stats = $pdo->prepare("
                SELECT 
                    COUNT(*) as total_plays,
                    SUM(CASE WHEN is_winner = 1 THEN 1 ELSE 0 END) as total_wins
                FROM campaign_entries 
                WHERE user_id = :user_id AND campaign_id = 7
            ");
            $stmt_lottery_stats->execute([':user_id' => $current_user_id]);
            $lottery_stats = $stmt_lottery_stats->fetch(PDO::FETCH_ASSOC);
            
            // Lottery allows unlimited entries
            $already_entered = false;
            break;

        default: 
            $btn_text = "応募する";
            $stat_label = "人が応募中";
            $modal_verb = "応募";
            break;
    }
    
    $is_lottery = $is_lottery ?? false;

    $days_remaining = null;
    if (isset($campaign['end_date'])) {
        $end_date = new DateTime($campaign['end_date']);
        $now = new DateTime();
        $interval = $now->diff($end_date);
        if ($interval->invert == 0) {
            $days_remaining = $interval->days;
        }
    }

    // Check if campaign has ended
    $campaign_ended = strtotime($campaign['end_date']) < time();
    
    // If campaign ended, fetch winners
    $winners = [];
    if ($campaign_ended) {
        $stmt_winners = $pdo->prepare("
            SELECT u.user_name, ce.created_at
            FROM campaign_entries ce
            JOIN users u ON ce.user_id = u.user_id
            WHERE ce.campaign_id = :campaign_id AND ce.is_winner = 1
            ORDER BY ce.created_at DESC
        ");
        $stmt_winners->execute([':campaign_id' => $campaign_id]);
        $winners = $stmt_winners->fetchAll(PDO::FETCH_ASSOC);
    }

} catch (\PDOException $e) {
    error_log("PDO Error: " . $e->getMessage());
    die("エラーが発生しました。");
}
?>

<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($campaign['campaign_name']); ?></title>
    <link rel="icon" href="images/logo.png" type="image/png">
    <link rel="stylesheet" href="css/style.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="css/campaign_detail.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        .participant-icon {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            background-color: #f0f0f0;
            color: #888;
            display: flex;
            justify-content: center;
            align-items: center;
            border: 2px solid #fff;
            margin-left: -10px;
            font-size: 14px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .participant-icon:first-child { margin-left: 0; }
        
        .back-link {
            display: flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            text-decoration: none;
            font-weight: 500;
            font-size: 14px;
            margin-top: 20px;
            padding: 12px 16px;
            background-color: var(--accent-color, #5a3d5c);
            border: none;
            border-radius: 8px;
            transition: all 0.2s ease;
            width: 100%;
            box-sizing: border-box;
        }

        .back-link:hover {
            background-color: #4a2847;
            color: #fff;
        }

        .campaign-result-section {
            padding: 20px;
        }

        .winners-section {
            margin-top: 20px;
        }

        .winners-section h4 {
            color: #2c5f2d;
            font-size: 18px;
            margin-bottom: 16px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .winners-list {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .winner-item {
            background: linear-gradient(135deg, #f0f9f0 0%, #e8f5ea 100%);
            border-left: 4px solid #2c5f2d;
            padding: 16px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            gap: 16px;
            box-shadow: 0 2px 8px rgba(44, 95, 45, 0.1);
            transition: all 0.3s ease;
        }

        .winner-item:hover {
            box-shadow: 0 4px 12px rgba(44, 95, 45, 0.2);
            transform: translateX(4px);
        }

        .winner-rank {
            background-color: #2c5f2d;
            color: #fff;
            padding: 8px 12px;
            border-radius: 6px;
            font-weight: bold;
            font-size: 14px;
            min-width: 60px;
            text-align: center;
        }

        .winner-name {
            flex: 1;
            font-size: 16px;
            font-weight: 600;
            color: #1b3c1b;
        }

        .winner-date {
            color: #666;
            font-size: 12px;
            white-space: nowrap;
        }

        .no-winners-section {
            background: linear-gradient(135deg, #f5f5f5 0%, #ebebeb 100%);
            padding: 40px 20px;
            border-radius: 8px;
            text-align: center;
            color: #888;
            font-size: 14px;
        }

        .no-winners-section p {
            margin: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .no-winners-section p::before {
            content: "⏳";
            font-size: 24px;
        }
    </style>
</head>
<body>
    <?php require '_header.php'; ?> 
    
    <div class="main-content">
        <div class="container">
            <?php if ($campaign): ?>
                <div class="campaign-content">
                    
                    <div class="campaign-details">
                        <h1><?php echo htmlspecialchars($campaign['campaign_name']); ?></h1>
                        <div class="campaign-image-wrapper">
                            <img src="<?php echo htmlspecialchars($campaign['image_url']); ?>" alt="Campaign Image">
                        </div>
                        <div class="description-text"><?php echo $campaign['description']; ?></div>
                        
                        <?php if ($is_lottery): ?>
                        <div class="lottery-game-section">
                            <div class="user-lottery-stats">
                                <div class="stat-box">
                                    <span class="stat-label">挑戦回数</span>
                                    <span class="stat-value"><?php echo number_format($lottery_stats['total_plays'] ?? 0); ?>回</span>
                                </div>
                                <div class="stat-box wins">
                                    <span class="stat-label">当選回数</span>
                                    <span class="stat-value"><?php echo number_format($lottery_stats['total_wins'] ?? 0); ?>回</span>
                                </div>
                            </div>
                            
                            <div class="game-area" id="gameArea">
                            <div id="startScreen" class="start-screen">
                                <h2 class="game-title">カードくじに挑戦</h2>
                                <p class="game-instruction">9枚のカードから1枚を選んで、当たりを引こう！</p>
                                <div class="start-info">
                                    <p><strong><?php echo $campaign['points_required']; ?>ポイント</strong>で1回挑戦できます</p>
                                </div>
                                <button id="startGameBtn" class="start-game-btn<?php echo $user_total_points < $campaign['points_required'] ? ' disabled' : ''; ?>"
                                    <?php echo $user_total_points < $campaign['points_required'] ? 'disabled' : ''; ?>>
                                    <?php echo $user_total_points >= $campaign['points_required'] 
                                        ? $campaign['points_required'] . 'ポイントで挑戦する' 
                                        : 'ポイント不足'; ?>
                                </button>
                            </div>

                            <div id="gameModal" class="game-modal" style="display: none;">
                                <div class="game-modal-overlay"></div>
                                <div class="game-modal-content">
                                    <button class="game-modal-close" id="closeGameModal">&times;</button>
                                    <h3 class="game-subtitle">カードを1枚選んでください</h3>
                                    
                                    <div class="cards-container cards-9" id="cardsContainer">
                                        <?php 
                                        $card_numerals = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX'];
                                        for ($i = 0; $i < 9; $i++): ?>
                                        <div class="lottery-card" data-card="<?php echo $i + 1; ?>">
                                            <div class="card-inner">
                                                <div class="card-front">
                                                    <div class="card-design">
                                                        <span class="card-numeral"><?php echo $card_numerals[$i]; ?></span>
                                                    </div>
                                                </div>
                                                <div class="card-back">
                                                    <div class="result-content"></div>
                                                </div>
                                            </div>
                                        </div>
                                        <?php endfor; ?>
                                    </div>

                                    <div id="resultMessage" class="result-message" style="display: none;">
                                        <div class="result-icon-area" style="font-size: 3rem; margin-bottom: 10px;">
                                            <span id="resultIcon"></span>
                                        </div>
                                        <div class="result-text" id="resultText"></div>
                                        <div class="result-buttons">
                                            <button id="playAgainBtn" class="play-again-btn">
                                                もう一度挑戦する
                                            </button>
                                            <button id="backCampaignBtn" class="back-campaign-btn">
                                                キャンペーンに戻る
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="action-box">
                        <?php if ($campaign_ended): ?>
                            <h3>当選者発表</h3>
                            
                            <div class="campaign-result-section">
                                <div class="date-range">
                                    <i class="far fa-calendar-check"></i>
                                    <div>
                                        <strong>キャンペーン終了日:</strong><br>
                                        <?php echo date('Y年n月j日', strtotime($campaign['end_date'])); ?>
                                    </div>
                                </div>
                                
                                <hr class="divider">
                                
                                <?php if (count($winners) > 0): ?>
                                    <div class="winners-section">
                                        <h4>当選者一覧</h4>
                                        <div class="winners-list">
                                            <?php foreach ($winners as $index => $winner): ?>
                                                <div class="winner-item">
                                                    <div class="winner-rank">第<?php echo $index + 1; ?>名</div>
                                                    <div class="winner-name"><?php echo htmlspecialchars($winner['user_name']); ?></div>
                                                    <div class="winner-date"><?php echo date('Y年n月j日', strtotime($winner['created_at'])); ?></div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <div class="no-winners-section">
                                        <p>このキャンペーンの当選者はまだ発表されていません。</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <h3>キャンペーン状況</h3>

                            <?php if ($show_progress): ?>
                                <?php $percent = min(100, floor(($participant_count / $target_count) * 100)); ?>
                                <div class="goal-tracker">
                                    <div class="goal-header">
                                        <span>現在の達成率</span>
                                        <span class="goal-percent"><?php echo $percent; ?>%</span>
                                    </div>
                                    <div class="progress-bar-bg">
                                        <div class="progress-bar-fill" style="width: <?php echo $percent; ?>%;"></div>
                                    </div>
                                    <p class="goal-subtext"><?php echo $participant_count; ?> / <?php echo $target_count; ?> 達成</p>
                                </div>
                            <?php endif; ?>

                            <?php if ($is_lottery): ?>
                                <div class="lottery-info-box">
                                    <div class="info-item">
                                        <i class="fas fa-infinity"></i>
                                        <span>参加回数無制限</span>
                                    </div>
                                    <div class="info-item">
                                        <i class="fas fa-gift"></i>
                                        <span>当選時は好きな本1冊プレゼント</span>
                                    </div>
                                </div>
                            <?php else: ?>
                            <div class="date-range">
                                <i class="far fa-calendar-alt"></i>
                                <div>
                                    <strong>終了日:</strong><br>
                                    <?php echo date('Y年n月j日', strtotime($campaign['end_date'])); ?>
                                </div>
                            </div>
                            
                            <?php if ($days_remaining !== null && $days_remaining <= 5): ?>
                                <div class="countdown-badge"> あと <?php echo $days_remaining; ?> 日で終了！</div>
                            <?php elseif ($days_remaining !== null): ?>
                                <div class="countdown-badge" style="background-color:#f0f7f0; color:#006400; border-color:#cce0cc;">
                                    あと <?php echo $days_remaining; ?> 日
                                </div>
                            <?php endif; ?>
                            <?php endif; ?>

                            <hr class="divider">

                            <div class="stat points-cost">
                                <strong>必要ポイント:</strong> <?php echo number_format($campaign['points_required']); ?> 
                            </div>
                            <div class="stat points-user">
                                <strong>保有ポイント:</strong> <?php echo number_format($user_total_points); ?>
                            </div>
                        <?php endif; ?>

                        <?php if (!$campaign_ended): ?>
                        <form id="campaignEntryForm">
                            <?php if ($is_lottery): ?>
                                <div class="lottery-sidebar-info">
                                    <p class="points-per-play"><i class="fas fa-coins"></i> <?php echo $campaign['points_required']; ?>ポイント / 1回</p>
                                    <p class="instruction-text">左のカードをクリックして挑戦！</p>
                                </div>
                            <?php else: ?>
                            <?php
                                if ($already_entered) {
                                    echo '<button type="button" class="btn btn-entered" disabled>✓ ' . $modal_verb . '済み</button>';
                                } elseif ($user_total_points < $campaign['points_required']) {
                                    echo '<button type="button" class="btn btn-disabled" disabled>ポイント不足</button>';
                                } elseif ($is_review_quest && !$has_completed_quest) {
                                    echo '<div class="review-requirement-notice" style="background: #fff8e6; border: 1px solid #f0d58c; border-radius: 8px; padding: 12px; margin-bottom: 12px; text-align: center;">';
                                    echo '<p style="font-size: 13px; color: #7a6520; margin: 0;"><i class="fas fa-info-circle"></i> キャンペーンに参加するには、まずレビューを1件書く必要があります</p>';
                                    echo '</div>';
                                    echo '<a href="reading_log.php" class="btn btn-submit" style="display:block; text-align:center; text-decoration:none;">キャンペーンに参加する</a>';
                                } else {
                                    echo '<button type="button" id="openModalBtn" class="btn btn-submit" data-verb="'.$modal_verb.'">'.$btn_text.'</button>';
                                }
                            ?>
                            <?php endif; ?>
                        </form>
                        <?php endif; ?>

                        <div class="participant-section">
                        <?php if ($participant_count > 0 && !$is_lottery): ?>
                            <div class="avatars">
                                <?php 
                                $max_avatars = 3;

                                $visible_participants = array_slice($participants, 0, $max_avatars);
                                ?>

                                <?php foreach ($visible_participants as $p): ?>
                                    <div class="participant-initial">
                                        <?php echo htmlspecialchars($p['initial']); ?>
                                    </div>
                                <?php endforeach; ?>
                                
                                <?php if ($participant_count > $max_avatars): ?>
                                    <div class="avatar-more">+<?php echo ($participant_count - $max_avatars); ?></div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                        
                        <?php if (!$is_lottery): ?>
                        <p class="join-text">
                            <strong><?php echo number_format($participant_count); ?></strong> <?php echo $stat_label; ?>
                        </p>
                        <?php endif; ?>
                        </div>

                        <a href="campaigns.php" class="back-link">
                            キャンペーンページに戻る
                        </a>

                    </div>
                    
                    <div class="recommendation-section">
        <div class="rec-header">
            <h3><i class="fas fa-gift"></i> こちらのキャンペーンもおすすめ</h3>
            <a href="campaigns.php" class="view-all-link">すべて見る ></a>
        </div>
        
        <div class="rec-grid">
            <?php 
            $rec_sql = "SELECT * FROM campaigns WHERE campaign_id != ? AND end_date > NOW() ORDER BY RAND() LIMIT 3";
            $stmt_rec = $pdo->prepare($rec_sql);
            $stmt_rec->execute([$campaign_id]); 
            $recommendations = $stmt_rec->fetchAll(PDO::FETCH_ASSOC);

            foreach ($recommendations as $rec): 
            ?>
                <a href="campaign_detail.php?id=<?php echo $rec['campaign_id']; ?>" class="rec-card">
                    <div class="rec-img-wrapper">
                        <img src="<?php echo ($rec['image_url']); ?>" alt="Campaign Image">
                    </div>
                    <div class="rec-info">
                        <h4><?php echo htmlspecialchars($rec['campaign_name']); ?></h4>
                        <div class="rec-meta">
                            <span class="rec-points"><?php echo number_format($rec['points_required']); ?> ポイント</span>
                            <?php if ($rec['campaign_id'] !== 7): ?>
                            <span class="rec-date">あと <?php echo (new DateTime($rec['end_date']))->diff(new DateTime())->days; ?> 日</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
        
        <?php if (count($recommendations) == 0): ?>
            <p style="text-align: center; color: #999; padding: 20px;">現在開催中の他のキャンペーンはありません。</p>
        <?php endif; ?>
                    </div>
                </div>
            <?php else: ?>
                <h1>キャンペーンが見つかりませんでした。</h1>
            <?php endif; ?>
        </div>
    </div>

    <div id="campaignEntryModal" style="display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; overflow: auto; background-color: rgba(0,0,0,0.5); backdrop-filter: blur(2px);">
        <div style="background-color: #fff; margin: 15% auto; padding: 30px; width: 90%; max-width: 400px; border-radius: 12px; text-align: center; box-shadow: 0 10px 25px rgba(0,0,0,0.2);">
            <span class="close-button" style="color: #999; float: right; font-size: 28px; font-weight: bold; cursor: pointer;">&times;</span>
            <h2 id="modalTitle" style="color: #006400; margin-top:0;">確認</h2>
            <p id="modalMessage" style="margin: 20px 0; line-height: 1.6;"></p>
            <div style="display: flex; gap: 10px; justify-content: center;">
                <button id="confirmEntryBtn" class="btn btn-submit" style="flex: 1;">はい</button>
                <button id="cancelEntryBtn" class="btn btn-disabled" style="flex: 1;">キャンセル</button>
            </div>
            <button id="closeModalBtn" class="btn btn-disabled" style="display: none; width: 100%; margin-top: 10px;">閉じる</button>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const modal = document.getElementById('campaignEntryModal');
        const openModalBtn = document.getElementById('openModalBtn');
        const confirmEntryBtn = document.getElementById('confirmEntryBtn');
        const cancelEntryBtn = document.getElementById('cancelEntryBtn');
        const closeModalBtn = document.getElementById('closeModalBtn');
        const closeSpan = document.querySelector('.close-button');
        const modalTitle = document.getElementById('modalTitle');
        const modalMessage = document.getElementById('modalMessage');

        const campaignId = <?php echo $campaign_id; ?>;
        const pointsReq = <?php echo $campaign['points_required']; ?>;
        const actionVerb = openModalBtn ? openModalBtn.getAttribute('data-verb') : '参加';
        const isLottery = <?php echo $is_lottery ? 'true' : 'false'; ?>;

        // ============ LOTTERY GAME LOGIC ============
        let startScreen, gameModal, gameScreen, startGameBtn, cards, resultMessage, resultText, playAgainBtn, closeGameModal;
        let currentPoints, isPlaying, canPlay, gameStarted;
        
        if (isLottery) {
            startScreen = document.getElementById('startScreen');
            gameModal = document.getElementById('gameModal');
            gameScreen = gameModal; // Keep backward compatibility
            startGameBtn = document.getElementById('startGameBtn');
            closeGameModal = document.getElementById('closeGameModal');
            cards = document.querySelectorAll('.lottery-card');
            resultMessage = document.getElementById('resultMessage');
            resultText = document.getElementById('resultText');
            playAgainBtn = document.getElementById('playAgainBtn');
            
            currentPoints = <?php echo $user_total_points; ?>;
            isPlaying = false;
            canPlay = currentPoints >= pointsReq;
            gameStarted = false;

            function updateStartButton() {
                if (!canPlay) {
                    startGameBtn.disabled = true;
                    startGameBtn.textContent = 'ポイント不足';
                    startGameBtn.classList.add('disabled');
                } else {
                    startGameBtn.disabled = false;
                    startGameBtn.textContent = pointsReq + 'ポイントで挑戦する';
                    startGameBtn.classList.remove('disabled');
                }
            }
            updateStartButton();

            startGameBtn.addEventListener('click', function() {
                if (!canPlay) {
                    alert('ポイントが不足しています');
                    return;
                }
                
                modal.style.display = 'block';
                modalTitle.textContent = '確認';
                modalMessage.innerHTML = pointsReq + ' ポイントを消費して<br>カードくじに挑戦しますか？';
                confirmEntryBtn.style.display = 'block';
                cancelEntryBtn.style.display = 'block';
                closeModalBtn.style.display = 'none';
                confirmEntryBtn.disabled = false;
                
                confirmEntryBtn.dataset.lotteryConfirm = 'true';
            });

            cards.forEach(card => {
                card.addEventListener('click', function() {
                    if (!gameStarted) return;
                    if (isPlaying || this.classList.contains('flipped')) return;
                    if (!canPlay) {
                        alert('ポイントが不足しています');
                        return;
                    }
                    
                    playLottery(this);
                });
            });

            function playLottery(selectedCard) {
                isPlaying = true;
                resultMessage.style.display = 'none';
                
                // --- LOGIC FIX START ---
                // Get the ID of the card the user selected
                const selectedId = selectedCard.getAttribute('data-card');
                // --- LOGIC FIX END ---

                // Disable all cards
                cards.forEach(c => c.style.pointerEvents = 'none');
                
                // Add selecting animation
                selectedCard.classList.add('selecting');
                
                // Call backend
                fetch('campaign_process.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ 
                        campaign_id: campaignId, 
                        action: 'lottery',
                        selected_card: selectedId,
                        csrf_token: '<?php echo csrf_token(); ?>'
                    })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.status === 'error') {
                        alert(data.message);
                        resetGame();
                        return;
                    }
                    
                    currentPoints = data.new_points;
                    const pointsDisplay = document.querySelector('.stat.points-user');
                    if (pointsDisplay) {
                        pointsDisplay.innerHTML = '<strong>保有ポイント:</strong> ' + numberFormat(currentPoints);
                    }
                    canPlay = currentPoints >= pointsReq;
                    
                    const winningCardIndex = data.winning_card;
                    const isWinner = data.is_winner;
                    
                    cards.forEach((card, index) => {
                        const cardIndex = index + 1;
                        const resultContent = card.querySelector('.result-content');
                        
                        if (cardIndex === winningCardIndex) {
                            resultContent.innerHTML = '<div class="win-result"><span>当たり</span></div>';
                            resultContent.parentElement.classList.add('winner');
                        } else {
                            resultContent.innerHTML = '<div class="lose-result"><span>ハズレ</span></div>';
                        }
                    });
                    
                    setTimeout(() => {
                        selectedCard.classList.remove('selecting');
                        selectedCard.classList.add('flipped');
                        
                        setTimeout(() => {
                            cards.forEach(card => {
                                if (card !== selectedCard) {
                                    card.classList.add('flipped', 'revealed');
                                }
                            });
                            
                            setTimeout(() => {
                                showResult(isWinner);
                            }, 600);
                        }, 400);
                    }, 400);
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('通信エラーが発生しました');
                    resetGame();
                });
            }

            function showResult(isWinner) {
            const resultIcon = document.getElementById('resultIcon');
            const resultText = document.getElementById('resultText');
            const resultMessage = document.getElementById('resultMessage');
            const playAgainBtn = document.getElementById('playAgainBtn');

            if (isWinner) {
                resultIcon.innerHTML = '<span class="result-badge winner">見事です！</span>';
                resultText.innerHTML = '<span class="result-win">大当たり！</span><p style="font-size:0.9rem; color:#555;">おめでとうございます！<br>本1冊プレゼントクーポンを獲得しました。</p><p style="font-size:0.85rem; color:#888; margin-top: 15px;"><i class="fas fa-info-circle"></i> クーポンは好きな本1冊に使用でき、送料無料です。</p>';
                
                // Add a glow effect to the popup
                resultMessage.style.boxShadow = "0 0 25px rgba(255, 215, 0, 0.6)";
                resultMessage.style.border = "2px solid #ffd700";
            } else {
                resultIcon.innerHTML = '<span class="result-lose">ハズレ...</span>';
                resultText.innerHTML = '<p style="font-size:0.95rem; color:#555; margin: 15px 0;">残念！次は当たるかも？</p><p style="font-size:0.9rem; color:#888;">またのご挑戦をお待ちしています</p>';
                
                // Standard style
                resultMessage.style.boxShadow = "0 10px 40px rgba(0,0,0,0.3)";
                resultMessage.style.border = "2px solid #e0e0e0";
            }

            // Make the popup appear
            resultMessage.style.display = 'block';

            if (!canPlay) {
                playAgainBtn.disabled = true;
                playAgainBtn.textContent = 'ポイント不足';
                playAgainBtn.style.backgroundColor = '#ccc';
            } else {
                playAgainBtn.disabled = false;
                playAgainBtn.textContent = 'もう一度 (' + pointsReq + 'pt)';
                playAgainBtn.style.backgroundColor = '#2a9d8f';
            }
        }

            function resetGame() {
                isPlaying = false;
                gameStarted = false;
                cards.forEach(card => {
                    card.classList.remove('flipped', 'selecting', 'revealed');
                    card.style.pointerEvents = canPlay ? 'auto' : 'none';
                    const backContent = card.querySelector('.card-back');
                    backContent.classList.remove('winner');
                });
                resultMessage.style.display = 'none';
                
                gameModal.classList.remove('show');
                gameModal.style.display = 'none';
                startScreen.style.display = 'block';
                updateStartButton();
            }

            function numberFormat(num) {
                return num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ",");
            }

            if (playAgainBtn) {
                playAgainBtn.addEventListener('click', function() {
                    // Show confirmation modal again
                    gameModal.classList.remove('show');
                    gameModal.style.display = 'none';
                    resultMessage.style.display = 'none';
                    
                    // Reset game state
                    isPlaying = false;
                    gameStarted = false;
                    
                    modal.style.display = 'block';
                    modalTitle.textContent = '確認';
                    modalMessage.innerHTML = pointsReq + ' ポイントを消費して<br>もう一度カードくじに挑戦しますか？';
                    confirmEntryBtn.style.display = 'block';
                    cancelEntryBtn.style.display = 'block';
                    closeModalBtn.style.display = 'none';
                    confirmEntryBtn.disabled = false;
                    
                    // Reset cards for next game
                    cards.forEach(card => {
                        card.classList.remove('flipped', 'selecting', 'revealed');
                        card.style.pointerEvents = 'auto';
                        const backContent = card.querySelector('.card-back');
                        backContent.classList.remove('winner');
                    });
                    
                    confirmEntryBtn.dataset.lotteryConfirm = 'true';
                });
            }

            if (closeGameModal) {
                closeGameModal.addEventListener('click', resetGame);
            }

            const backCampaignBtn = document.getElementById('backCampaignBtn');
            if (backCampaignBtn) {
                backCampaignBtn.addEventListener('click', function() {
                    // Close modal and scroll to top
                    gameModal.classList.remove('show');
                    gameModal.style.display = 'none';
                    startScreen.style.display = 'block';
                    resetGame();
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                });
            }

            if (!canPlay) {
                cards.forEach(card => card.style.pointerEvents = 'none');
            }
        }

        // ============ REGULAR CAMPAIGN LOGIC ============
        if (openModalBtn) {
            openModalBtn.onclick = function() {
                modal.style.display = "block";
                modalTitle.textContent = '確認';

                if (campaignId === 3 || campaignId === 6) {
                    modalMessage.innerHTML = pointsReq + ' ポイントを消費して<br>アイテムと交換しますか？';
                } else {
                    modalMessage.innerHTML = pointsReq + ' ポイントを消費して<br>キャンペーンに応募しますか？';
                }

                confirmEntryBtn.style.display = 'block';
                cancelEntryBtn.style.display = 'block';
                closeModalBtn.style.display = 'none';
                confirmEntryBtn.disabled = false;
            }
        }

        if (closeSpan) {
            closeSpan.onclick = function() { modal.style.display = "none"; }
        }
        if (cancelEntryBtn) {
            cancelEntryBtn.onclick = function() { 
                modal.style.display = "none";
                if (confirmEntryBtn) confirmEntryBtn.dataset.lotteryConfirm = 'false';
            }
        }
        window.onclick = function(event) { 
            if (event.target == modal) { modal.style.display = "none"; }
        }

        if (closeModalBtn) {
            closeModalBtn.onclick = function() { 
                if (campaignId === 3) {
                    window.location.href = "myaccount.php"; 
                } 
                else {
                    window.location.reload(); 
                }
            }
        }

        if (confirmEntryBtn) { 
            confirmEntryBtn.onclick = function() {
                if (confirmEntryBtn.dataset.lotteryConfirm === 'true') {
                    modal.style.display = 'none';
                    confirmEntryBtn.dataset.lotteryConfirm = 'false';
                    
                    startScreen.style.display = 'none';
                    gameModal.style.display = 'flex';
                    gameModal.classList.add('show');
                    gameStarted = true;
                    return;
                }
                
                confirmEntryBtn.disabled = true;
                
                fetch('campaign_process.php?id=' + campaignId, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ campaign_id: campaignId, csrf_token: '<?php echo csrf_token(); ?>' })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.status === 'success') {
                        confirmEntryBtn.style.display = 'none';
                        cancelEntryBtn.style.display = 'none';
                        closeModalBtn.style.display = 'block'; 
                        
                        if (campaignId === 3 || campaignId === 7) {
                            modalTitle.textContent = '交換完了！';
                            modalMessage.innerHTML = 'クーポンが発行されました。<br>マイページで確認してください。';
                            closeModalBtn.textContent = 'マイページへ移動';
                            closeModalBtn.className = 'btn btn-submit';

                        } else if (campaignId === 6) {
                            modalTitle.textContent = '交換完了！';
                            modalMessage.innerHTML = '登録住所へ発送します。<br>到着までしばらくお待ちください。';
                            closeModalBtn.textContent = '閉じる';

                        } else {
                            modalTitle.textContent = '応募完了！';
                            modalMessage.innerHTML = 'キャンペーンへの参加登録が<br>完了しました。';
                            closeModalBtn.textContent = '閉じる';
                        }

                        if (openModalBtn) {
                            openModalBtn.className = 'btn btn-entered';
                            openModalBtn.textContent = '✓ 参加済み';
                            openModalBtn.disabled = true;
                        }

                    } else {
                        modalTitle.textContent = 'エラー';
                        modalMessage.innerHTML = data.message;
                        confirmEntryBtn.style.display = 'none';
                        cancelEntryBtn.style.display = 'none';
                        closeModalBtn.style.display = 'block';
                    }
                })
                .catch(error => {
                    console.error('Fetch Error:', error);
                    modalTitle.textContent = 'エラー';
                    modalMessage.innerHTML = '通信エラーが発生しました';
                });
            };
        }
    });
    </script>
    <?php require_once 'footer.php'; ?>
</body>
</html>