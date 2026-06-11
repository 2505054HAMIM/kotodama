<?php
require 'session_config.php';

// Check if user is admin/teacher
if (!isset($_SESSION['user']['id'])) {
    header('Location: login-input.php');
    exit;
}

try {
    $pdo = new PDO('mysql:host=localhost;dbname=kotodama;charset=utf8', 'kotodama_user', 'kotodama_pass');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die('データベース接続エラー');
}

$message = '';
$messageType = '';

// Campaign rules configuration
$campaign_rules = [
    1 => [
        'name' => 'キャンペーン1',
        'type' => 'weighted_random',
        'num_winners' => 1,
        'description' => '応募口数に基づいた加重ランダム抽選',
        'reward_type' => 'coupon',
        'reward_value' => '3000'
    ],
    2 => [
        'name' => 'キャンペーン2',
        'type' => 'review_goal',
        'goal' => 100,
        'description' => 'レビュー100件達成で全員に20%クーポン配布',
        'reward_type' => 'coupon',
        'reward_value' => '20%'
    ],
    4 => [
        'name' => 'キャンペーン4',
        'type' => 'weighted_random',
        'num_winners' => 3,
        'description' => '応募口数に基づいた加重ランダム抽選',
        'reward_type' => 'signed_book',
        'reward_value' => 'サイン本'
    ],
    5 => [
        'name' => 'キャンペーン5',
        'type' => 'random',
        'num_winners' => 5,
        'description' => 'ランダム抽選（ミステリー本郵送）',
        'reward_type' => 'mystery_book',
        'reward_value' => 'ミステリー本'
    ]
];

// Handle winner selection
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'select_winners') {
    $campaign_id = (int)$_POST['campaign_id'];
    
    if (isset($campaign_rules[$campaign_id])) {
        $rule = $campaign_rules[$campaign_id];
        
        try {
            // Check if winners already selected - prevent duplicate selection based on campaign type
            $stmt_check_winners = $pdo->prepare("SELECT COUNT(*) FROM campaign_entries WHERE campaign_id = ? AND is_winner = 1");
            $stmt_check_winners->execute([$campaign_id]);
            $existing_winners = $stmt_check_winners->fetchColumn();
            
            // Define max winners for each campaign
            $max_winners_config = [
                1 => 1,
                2 => 999, // All reviewers (no limit needed)
                4 => 3,
                5 => 5
            ];
            
            $max_allowed = $max_winners_config[$campaign_id] ?? 1;
            
            if ($existing_winners >= $max_allowed) {
                throw new Exception('このキャンペーンの当選者は既に' . $max_allowed . '名選定されています。');
            }
            
            // Check if campaign has ended
            $stmt_check = $pdo->prepare("SELECT end_date FROM campaigns WHERE campaign_id = ?");
            $stmt_check->execute([$campaign_id]);
            $campaign_check = $stmt_check->fetch(PDO::FETCH_ASSOC);
            
            $now = new DateTime();
            $end_date = new DateTime($campaign_check['end_date']);
            
            if ($now <= $end_date) {
                throw new Exception('このキャンペーンはまだ終了していません。終了後に当選者を選定できます。');
            }
            
            $pdo->beginTransaction();
            
            if ($campaign_id === 1) {
                // Campaign 1: Weighted random by entry count
                $winners = selectWinnersBYEntryCount($pdo, $campaign_id, 1);
                $reward_points = 3000;
                applyWinners($pdo, $campaign_id, $winners, $reward_points, 'キャンペーン1の当選報酬（3000円クーポン）');
                
            } elseif ($campaign_id === 2) {
                // Campaign 2: Goal-based - all reviewers get coupon if goal reached
                $review_count = getReviewCount($pdo);
                if ($review_count >= 100) {
                    $winners = getAllReviewers($pdo);
                    $reward_points = 20; // 20% coupon (special marker)
                    applyWinners($pdo, $campaign_id, $winners, $reward_points, 'キャンペーン2達成報酬（20%クーポン）');
                    $message = $review_count . '件のレビューが投稿されたため、' . count($winners) . '名全員に20%クーポンを配布しました。';
                } else {
                    throw new Exception('レビュー数が目標（100件）に達していません。現在: ' . $review_count . '件');
                }
                $messageType = $message ? 'success' : 'error';
                
            } elseif ($campaign_id === 4) {
                // Campaign 4: Weighted random by entry count (max 3 entries)
                $winners = selectWinnersBYEntryCount($pdo, $campaign_id, 3);
                $reward_points = 5000; // Signed book value
                applyWinners($pdo, $campaign_id, $winners, $reward_points, 'キャンペーン4の当選報酬（サイン本）');
                
            } elseif ($campaign_id === 5) {
                // Campaign 5: Random from participants (5 winners)
                $winners = selectRandomWinners($pdo, $campaign_id, 5);
                $reward_points = 5000; // Mystery book value
                applyWinners($pdo, $campaign_id, $winners, $reward_points, 'キャンペーン5の当選報酬（ミステリー本）');
            }
            
            $pdo->commit();
            
            if (!$message) {
                $message = $rule['num_winners'] . '名の当選者を選定しました。';
                $messageType = 'success';
            }
            
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $message = 'エラー: ' . $e->getMessage();
            $messageType = 'error';
        }
    }
}

// Helper functions
function selectWinnersBYEntryCount($pdo, $campaign_id, $max_entries) {
    // Get all entries with user_id and count (exclude already winners)
    $stmt = $pdo->prepare("
        SELECT user_id, COUNT(*) as entry_count
        FROM campaign_entries
        WHERE campaign_id = ? AND is_winner = 0
        GROUP BY user_id
        ORDER BY user_id
    ");
    $stmt->execute([$campaign_id]);
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Create weighted list (each entry = 1 chance)
    $weighted_list = [];
    foreach ($users as $user) {
        for ($i = 0; $i < $user['entry_count']; $i++) {
            $weighted_list[] = $user['user_id'];
        }
    }
    
    // Shuffle and pick winners according to $max_entries
    shuffle($weighted_list);
    $winners = [];
    for ($i = 0; $i < min($max_entries, count(array_unique($weighted_list))); $i++) {
        $winners[] = $weighted_list[$i];
    }
    
    return array_unique($winners);
}

function selectRandomWinners($pdo, $campaign_id, $num_winners) {
    $stmt = $pdo->prepare("
        SELECT DISTINCT user_id
        FROM campaign_entries
        WHERE campaign_id = ? AND is_winner = 0
        ORDER BY RAND()
        LIMIT ?
    ");
    $stmt->execute([$campaign_id, $num_winners]);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    return array_map(function($row) { return $row['user_id']; }, $results);
}

function getAllReviewers($pdo) {
    $stmt = $pdo->prepare("
        SELECT DISTINCT user_id
        FROM reviews
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 1 MONTH)
    ");
    $stmt->execute();
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    return array_map(function($row) { return $row['user_id']; }, $results);
}

function getReviewCount($pdo) {
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as total
        FROM reviews
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 1 MONTH)
    ");
    $stmt->execute();
    return $stmt->fetch(PDO::FETCH_ASSOC)['total'];
}

function applyWinners($pdo, $campaign_id, $winners, $reward_points, $reason) {
    foreach ($winners as $user_id) {
        $stmt = $pdo->prepare("
            UPDATE campaign_entries
            SET is_winner = 1
            WHERE campaign_id = ? AND user_id = ?
            LIMIT 1
        ");
        $stmt->execute([$campaign_id, $user_id]);
        
        $stmt_points = $pdo->prepare("
            INSERT INTO point_history (user_id, point_change, reason, created_at)
            VALUES (?, ?, ?, NOW())
        ");
        $stmt_points->execute([$user_id, $reward_points, $reason]);
    }
}

// Get campaign data
$campaign_ids = array_keys($campaign_rules);
$stmt = $pdo->prepare("
    SELECT 
        c.campaign_id, 
        c.campaign_name, 
        c.end_date,
        c.points_required,
        COUNT(ce.campaign_entry_id) as total_participants,
        SUM(CASE WHEN ce.is_winner = 1 THEN 1 ELSE 0 END) as total_winners
    FROM campaigns c 
    LEFT JOIN campaign_entries ce ON c.campaign_id = ce.campaign_id 
    WHERE c.campaign_id IN (" . implode(',', $campaign_ids) . ")
    GROUP BY c.campaign_id, c.campaign_name, c.end_date, c.points_required
    ORDER BY c.campaign_id
");
$stmt->execute();
$campaigns = $stmt->fetchAll(PDO::FETCH_ASSOC);

function h($str) {
    return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>キャンペーン当選者管理</title>
    <link rel="icon" href="images/logo.png" type="image/png">
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        :root {
            --accent-color: #5B3256;
            --accent-light: #8B5A8B;
            --bg-gradient: linear-gradient(135deg, #faf8fb 0%, #f5f0f8 100%);
        }

        body {
            background-color: #f8f7fb;
        }

        .winner-management-container {
            max-width: 1000px;
            margin: 0 auto;
            padding: 30px 20px;
        }

        .page-header {
            text-align: center;
            margin-bottom: 40px;
        }

        .page-header h1 {
            font-size: 2.5rem;
            color: var(--accent-color);
            margin-bottom: 10px;
        }

        .page-header p {
            color: #666;
            font-size: 1.1rem;
        }

        .message {
            padding: 15px 20px;
            border-radius: 10px;
            margin-bottom: 25px;
            display: flex;
            align-items: center;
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

        .campaigns-grid {
            display: grid;
            gap: 25px;
        }

        .campaign-card {
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 2px 16px rgba(91, 50, 86, 0.08);
            overflow: hidden;
            padding: 40px;
            border-left: 5px solid var(--accent-color);
        }

        .campaign-card.ended {
            border-left-color: #ff6b6b;
        }

        .campaign-card.active {
            border-left-color: #51cf66;
        }

        .campaign-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 20px;
        }

        .campaign-title {
            font-size: 1.5rem;
            font-weight: 600;
            color: #333;
            margin: 0;
        }

        .campaign-status {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 600;
        }

        .campaign-status.ended {
            background: #ffe0e0;
            color: #d32f2f;
        }

        .campaign-status.active {
            background: #e8f5e9;
            color: #2e7d32;
        }

        .campaign-info {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 25px;
            padding-bottom: 25px;
            border-bottom: 1px solid #f0f0f0;
        }

        .info-item {
            display: flex;
            flex-direction: column;
        }

        .info-label {
            font-size: 0.9rem;
            color: #888;
            margin-bottom: 5px;
            font-weight: 500;
        }

        .info-value {
            font-size: 1.3rem;
            font-weight: 700;
            color: var(--accent-color);
        }

        .winner-form {
            background: var(--bg-gradient);
            padding: 20px;
            border-radius: 10px;
            display: grid;
            grid-template-columns: 1fr 1fr auto;
            gap: 15px;
            align-items: flex-end;
        }

        .form-group {
            display: flex;
            flex-direction: column;
        }

        .form-label {
            font-size: 0.95rem;
            font-weight: 500;
            color: #444;
            margin-bottom: 8px;
        }

        .form-input {
            padding: 10px 14px;
            border: 1px solid #e0d8e5;
            border-radius: 8px;
            font-size: 0.95rem;
            transition: all 0.2s;
        }

        .form-input:focus {
            outline: none;
            border-color: var(--accent-color);
            box-shadow: 0 0 0 3px rgba(91, 50, 86, 0.1);
        }

        .btn-select-winners {
            background: linear-gradient(135deg, var(--accent-color), var(--accent-light));
            color: #fff;
            border: none;
            padding: 12px 25px;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .btn-select-winners:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(91, 50, 86, 0.3);
        }

        .btn-select-winners:disabled {
            background: #ccc;
            cursor: not-allowed;
            transform: none;
        }

        .winner-list {
            margin-top: 20px;
            padding-top: 20px;
            border-top: 1px solid #f0f0f0;
        }

        .winner-list-title {
            font-weight: 600;
            color: #333;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .winners-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.95rem;
        }

        .winners-table thead {
            background: #f8f7fb;
            border-bottom: 2px solid #e0d8e5;
        }

        .winners-table th {
            padding: 12px;
            text-align: left;
            font-weight: 600;
            color: var(--accent-color);
        }

        .winners-table td {
            padding: 12px;
            border-bottom: 1px solid #f0f0f0;
        }

        .winner-badge {
            background: #ffd700;
            color: #8b6914;
            padding: 4px 8px;
            border-radius: 4px;
            font-weight: 600;
            font-size: 0.85rem;
        }

        .no-winners {
            text-align: center;
            color: #888;
            padding: 20px;
            background: #f8f7fb;
            border-radius: 8px;
            font-style: italic;
        }

        @media (max-width: 768px) {
            .winner-form {
                grid-template-columns: 1fr;
            }

            .campaign-header {
                flex-direction: column;
                gap: 10px;
            }

            .campaign-info {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <?php require '_header.php'; ?>

    <div class="winner-management-container">
        <div class="page-header">
            <h1><i class="fas fa-trophy"></i> キャンペーン当選者管理</h1>
            <p>キャンペーン終了後、ここから当選者を無作為抽選で選定します</p>
        </div>

        <?php if ($message): ?>
            <div class="message message-<?= $messageType ?>">
                <i class="fas <?= $messageType === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle' ?>"></i>
                <div><?= h($message) ?></div>
            </div>
        <?php endif; ?>

        <div class="campaigns-grid">
            <?php foreach ($campaigns as $campaign): 
                $campaign_id = $campaign['campaign_id'];
                $rule = $campaign_rules[$campaign_id] ?? null;
                $now = new DateTime();
                $end_date = new DateTime($campaign['end_date']);
                $is_ended = $now > $end_date;
                $status = $is_ended ? 'ended' : 'active';
                $status_text = $is_ended ? '終了' : '開催中';
            ?>
                <div class="campaign-card <?= $status ?>">
                    <div class="campaign-header">
                        <div>
                            <h2 class="campaign-title"><?= h($campaign['campaign_name']) ?></h2>
                            <p style="color: #888; font-size: 0.9rem; margin: 8px 0 0 0;">
                                <i class="fas fa-info-circle"></i> <?= h($rule['description'] ?? '抽選式') ?>
                            </p>
                        </div>
                        <span class="campaign-status <?= $status ?>"><?= $status_text ?></span>
                    </div>

                    <div class="campaign-info">
                        <div class="info-item">
                            <span class="info-label"><i class="fas fa-calendar"></i> 終了日</span>
                            <span class="info-value"><?= date('Y/m/d', strtotime($campaign['end_date'])) ?></span>
                        </div>
                        <div class="info-item">
                            <span class="info-label"><i class="fas fa-users"></i> 参加者数</span>
                            <span class="info-value"><?= $campaign['total_participants'] ?> 人</span>
                        </div>
                        <div class="info-item">
                            <span class="info-label"><i class="fas fa-trophy"></i> 当選者数</span>
                            <span class="info-value"><?= $campaign['total_winners'] ?? 0 ?> 人</span>
                        </div>
                        <div class="info-item">
                            <span class="info-label"><i class="fas fa-gift"></i> 報酬</span>
                            <span class="info-value"><?= h($rule['reward_value'] ?? 'なし') ?></span>
                        </div>
                    </div>

                    <?php if ($campaign_id === 2): ?>
                        <!-- Campaign 2: Review Goal -->
                        <div class="review-goal-section" style="background: var(--bg-gradient); padding: 20px; border-radius: 10px; margin-bottom: 20px;">
                            <?php 
                            $review_count = getReviewCount($pdo);
                            $goal = $rule['goal'];
                            $percent = min(100, floor(($review_count / $goal) * 100));
                            ?>
                            <div style="margin-bottom: 15px;">
                                <div style="display: flex; justify-content: space-between; margin-bottom: 8px;">
                                    <span style="font-weight: 600;">レビュー投稿数</span>
                                    <span style="font-weight: 700; color: var(--accent-color); font-size: 1.2rem;"><?= $review_count ?> / <?= $goal ?></span>
                                </div>
                                <div class="progress-bar-bg">
                                    <div class="progress-bar-fill" style="width: <?= $percent ?>%;"></div>
                                </div>
                                <p class="goal-subtext" style="margin: 10px 0 0 0; text-align: center;">進捗率: <?= $percent ?>%</p>
                            </div>
                            
                            <?php if ($campaign['total_winners'] == 0): ?>
                                <form method="POST" style="display: flex; gap: 10px;">
                                    <input type="hidden" name="action" value="select_winners">
                                    <input type="hidden" name="campaign_id" value="<?= $campaign_id ?>">
                                    <button type="submit" class="btn-select-winners" <?= !$is_ended || $review_count < $goal ? 'disabled title="キャンペーン終了かつ100件以上のレビューが必要です"' : '' ?> style="flex: 1;">
                                        <i class="fas fa-check"></i> 全員に20%クーポン配布
                                    </button>
                                </form>
                            <?php else: ?>
                                <div style="background: #e8f5e9; padding: 15px; border-radius: 8px; text-align: center;">
                                    <p style="margin: 0; color: #2e7d32; font-weight: 600;">✓ 全員にクーポンを配布済み</p>
                                </div>
                            <?php endif; ?>
                        </div>

                    <?php elseif ($campaign['total_winners'] == 0 && $campaign['total_participants'] > 0): ?>
                        <!-- Regular campaigns: Random or Weighted -->
                        <form method="POST" class="winner-form" onsubmit="this.querySelector('.btn-select-winners').disabled = true;">
                            <input type="hidden" name="action" value="select_winners">
                            <input type="hidden" name="campaign_id" value="<?= $campaign_id ?>">
                            
                            <button type="submit" class="btn-select-winners" <?= !$is_ended ? 'disabled title="キャンペーン終了後に当選者を選定できます"' : '' ?>>
                                <i class="fas fa-random"></i> 
                                <?php 
                                if ($campaign_id === 1) echo '当選者を選定（1名）';
                                elseif ($campaign_id === 4) echo '当選者を選定（3名）';
                                elseif ($campaign_id === 5) echo '当選者を選定（5名）';
                                else echo '当選者を選定';
                                ?>
                            </button>
                        </form>

                    <?php elseif ($campaign['total_winners'] > 0): ?>
                        <!-- Winner List -->
                        <div class="winner-list">
                            <div class="winner-list-title">
                                <i class="fas fa-check-circle" style="color: #ffd700;"></i>
                                当選者一覧 (<?= $campaign['total_winners'] ?> 名)
                            </div>
                            
                            <?php
                            $stmt_winners = $pdo->prepare("
                                SELECT u.user_id, u.user_name, ce.created_at
                                FROM campaign_entries ce
                                JOIN users u ON ce.user_id = u.user_id
                                WHERE ce.campaign_id = ? AND ce.is_winner = 1
                                ORDER BY ce.created_at DESC
                            ");
                            $stmt_winners->execute([$campaign['campaign_id']]);
                            $winners = $stmt_winners->fetchAll(PDO::FETCH_ASSOC);
                            ?>

                            <table class="winners-table">
                                <thead>
                                    <tr>
                                        <th>当選者名</th>
                                        <th>参加日</th>
                                        <th>ステータス</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($winners as $winner): ?>
                                        <tr>
                                            <td><?= h($winner['user_name']) ?></td>
                                            <td><?= date('Y/m/d H:i', strtotime($winner['created_at'])) ?></td>
                                            <td><span class="winner-badge">当選</span></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                    <?php else: ?>
                        <div class="no-winners">
                            このキャンペーンはまだ参加者がいません
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <?php require 'footer.php'; ?>
</body>
</html>
