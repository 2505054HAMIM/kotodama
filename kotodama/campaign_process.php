<?php
require 'session_config.php';
require 'functions.php';
header('Content-Type: application/json'); 

$pdo = new PDO('mysql:host=localhost;dbname=kotodama;charset=utf8', 'kotodama_user', 'kotodama_pass');
// It is good practice to set error mode for the PDO connection
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

if (!isset($_SESSION['user'])) {
    echo json_encode(['status' => 'error', 'message' => 'ログインが必要です。']);
    exit();
}
$current_user_id = $_SESSION['user']['id']; 

$input = json_decode(file_get_contents('php://input'), true);

// CSRF Protection for JSON requests
if (!csrf_validate_json($input)) {
    echo json_encode(['status' => 'error', 'message' => '不正なリクエストです。ページをリロードしてください。']);
    exit();
}

$campaign_id = isset($input['campaign_id']) ? (int)$input['campaign_id'] : 0;
$action = isset($input['action']) ? $input['action'] : '';

if ($campaign_id === 0) {
    echo json_encode(['status' => 'error', 'message' => '無効なキャンペーンIDです。']);
    exit();
}

// ============ LOTTERY CAMPAIGN (ID 7) ============
if ($campaign_id === 7 && $action === 'lottery') {
    $win_probability = 0.10; // 10% chance to win
    
    // Get the card the user actually clicked (default to random if not sent)
    $selected_card = isset($input['selected_card']) ? (int)$input['selected_card'] : mt_rand(1, 9);

    try {
        $stmt_campaign = $pdo->prepare("SELECT points_required, campaign_name FROM campaigns WHERE campaign_id = :campaign_id");
        $stmt_campaign->execute([':campaign_id' => $campaign_id]);
        $campaign = $stmt_campaign->fetch();
        
        if (!$campaign) {
            echo json_encode(['status' => 'error', 'message' => 'キャンペーンが見つかりません。']);
            exit();
        }
        $points_required = $campaign['points_required'];

        // Check user's points
        $stmt_points = $pdo->prepare("SELECT SUM(point_change) AS total_points FROM point_history WHERE user_id = :user_id");
        $stmt_points->execute([':user_id' => $current_user_id]);
        $user_total_points = $stmt_points->fetch()['total_points'] ?? 0;

        if ($user_total_points < $points_required) {
            echo json_encode(['status' => 'error', 'message' => 'ポイントが不足しています。']);
            exit();
        }

        $pdo->beginTransaction();

        // Determine if user wins (random chance)
        $random = mt_rand(1, 100);
        $is_winner = ($random <= ($win_probability * 100));
        
        // --- LOGIC FIX START ---
        // Ensure visual consistency:
        if ($is_winner) {
            // If user won, the winning card MUST be the one they selected
            $winning_card = $selected_card;
        } else {
            // If user lost, the winning card must be ANY card EXCEPT the one they selected
            // This ensures they see "Lose" on their card, and "Win" somewhere else
            do {
                $winning_card = mt_rand(1, 9);
            } while ($winning_card === $selected_card);
        }
        // --- LOGIC FIX END ---

        // Deduct points
        $points_cost = $points_required * -1;
        $reason = 'カードくじ参加： ' . $campaign['campaign_name'];

        $stmt_hist = $pdo->prepare("
            INSERT INTO point_history (user_id, point_change, reason, related_campaign_id, created_at) 
            VALUES (:user_id, :change, :reason, :cid, NOW())
        ");
        $stmt_hist->execute([
            ':user_id' => $current_user_id,
            ':change'  => $points_cost,
            ':reason'  => $reason,
            ':cid'     => $campaign_id
        ]);

        // Record lottery entry in campaign_entries table (with is_winner flag)
        $stmt_entry = $pdo->prepare("
            INSERT INTO campaign_entries (user_id, campaign_id, is_winner, created_at) 
            VALUES (:user_id, :campaign_id, :is_winner, NOW())
        ");
        $stmt_entry->execute([
            ':user_id'     => $current_user_id,
            ':campaign_id' => $campaign_id,
            ':is_winner'   => $is_winner ? 1 : 0
        ]);

        // If winner, create a 100% OFF coupon (free book) in user_coupons
        if ($is_winner) {
            $unique_code = 'FREEBOOK-' . strtoupper(bin2hex(random_bytes(4)));
            
            $stmt_coupon = $pdo->prepare("
                INSERT INTO user_coupons (
                    user_id, campaign_id, coupon_name, coupon_code, 
                    discount_type, discount_value, min_spend, max_discount, 
                    start_date, expiry_date, status
                ) VALUES (
                    :uid, :cid, :cname, :code, 
                    'percentage', 100, 0, NULL, 
                    CURDATE(), DATE_ADD(CURDATE(), INTERVAL 90 DAY), 'unused'
                )
            ");
            $stmt_coupon->execute([
                ':uid'   => $current_user_id,
                ':cid'   => $campaign_id,
                ':cname' => '無料1冊の本クーポン（カードくじ当選）',
                ':code'  => $unique_code
            ]);
        }

        $pdo->commit();

        $new_points = $user_total_points + $points_cost;

        echo json_encode([
            'status'       => 'success',
            'is_winner'    => $is_winner,
            'winning_card' => $winning_card,
            'new_points'   => $new_points,
            'message'      => $is_winner ? 'おめでとうございます！本が当たりました！' : '残念、ハズレでした。'
        ]);
        exit();

    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log("Lottery Error: " . $e->getMessage());
        echo json_encode(['status' => 'error', 'message' => 'エラーが発生しました。']);
        exit();
    }
}

// ============ REGULAR CAMPAIGNS ============
try {
    $stmt_campaign = $pdo->prepare("SELECT points_required, campaign_name FROM campaigns WHERE campaign_id = :campaign_id");
    $stmt_campaign->bindParam(':campaign_id', $campaign_id, PDO::PARAM_INT);
    // --- TYPO FIX: Changed $stmt_campsaign to $stmt_campaign ---
    $stmt_campaign->execute(); 
    $campaign = $stmt_campaign->fetch();

    if (!$campaign) {
        echo json_encode(['status' => 'error', 'message' => 'キャンペーンが見つかりません。']);
        exit();
    }
    $points_required = $campaign['points_required'];

    if ($campaign_id == 2) {
        $check_quest = $pdo->prepare("SELECT COUNT(*) FROM reviews WHERE user_id = :uid");
        $check_quest->execute([':uid' => $current_user_id]);
        
        if ($check_quest->fetchColumn() == 0) {
            echo json_encode(['status' => 'error', 'message' => '先に読書記録でレビューを書いてください！']);
            exit();
        }
    }

    // Campaign 4 and 5 do not require points (physical items to be shipped)
    if ($campaign_id != 4 && $campaign_id != 5) {
        if ($campaign_id == 2 || $campaign_id == 1 || $campaign_id == 3 || $campaign_id == 6) {
            $stmt_points = $pdo->prepare("SELECT SUM(point_change) AS total_points FROM point_history WHERE user_id = :user_id");
            $stmt_points->execute([':user_id' => $current_user_id]);
            $user_total_points = $stmt_points->fetch()['total_points'] ?? 0;

            if ($user_total_points < $points_required) {
                echo json_encode(['status' => 'error', 'message' => 'ポイントが不足しています。']);
                exit();
            }
        }
    }

    $stmt_check = $pdo->prepare("SELECT COUNT(*) FROM campaign_entries WHERE user_id = :user_id AND campaign_id = :campaign_id");
    $stmt_check->execute([':user_id' => $current_user_id, ':campaign_id' => $campaign_id]);

    if ($stmt_check->fetchColumn() > 0) {
        echo json_encode(['status' => 'error', 'message' => 'このキャンペーンには既に参加済みです。']);
        exit();
    }

    $pdo->beginTransaction();

    $stmt_insert_entry = $pdo->prepare("INSERT INTO campaign_entries (user_id, campaign_id, created_at) VALUES (:user_id, :campaign_id, NOW())");
    $stmt_insert_entry->execute([':user_id' => $current_user_id, ':campaign_id' => $campaign_id]);

    $new_user_points = $user_total_points ?? 0;
    
    // Only deduct points for campaigns that require them (not 4 or 5)
    if ($campaign_id != 4 && $campaign_id != 5 && $points_required > 0) {
        $stmt_points = $pdo->prepare("SELECT SUM(point_change) AS total_points FROM point_history WHERE user_id = :user_id");
        $stmt_points->execute([':user_id' => $current_user_id]);
        $user_total_points = $stmt_points->fetch()['total_points'] ?? 0;
        
        $points_cost = $points_required * -1;
        
        $reason = 'キャンペーン参加： ' . $campaign['campaign_name'];

        $stmt_hist = $pdo->prepare("INSERT INTO point_history (user_id, point_change, reason, related_campaign_id) VALUES (:user_id, :change, :reason, :cid)");
        $stmt_hist->execute([
            ':user_id' => $current_user_id,
            ':change'  => $points_cost,
            ':reason'  => $reason,
            ':cid'     => $campaign_id
        ]);
        
        $new_user_points = $user_total_points + $points_cost;
    }

    if ($campaign_id == 1) {
        // Campaign 1: Create 3000 yen coupon with 5000 yen minimum spend
        $unique_code = 'CAMP1-' . strtoupper(bin2hex(random_bytes(4)));

        $sql_coupon = "INSERT INTO user_coupons (
            user_id, campaign_id, coupon_name, coupon_code, 
            discount_type, discount_value, min_spend, max_discount, 
            start_date, expiry_date, status
        ) VALUES (
            :uid, :cid, :cname, :code, 
            'fixed', 3000, 5000, 3000, 
            CURDATE(), DATE_ADD(CURDATE(), INTERVAL 90 DAY), 'unused'
        )";

        $stmt_coupon = $pdo->prepare($sql_coupon);
        $stmt_coupon->execute([
            ':uid'   => $current_user_id,
            ':cid'   => $campaign_id,
            ':cname' => 'キャンペーン1の当選報酬 (3000円クーポン)',
            ':code'  => $unique_code
        ]);
    }

    if ($campaign_id == 3) {
        $unique_code = 'KOTO-' . strtoupper(bin2hex(random_bytes(4)));

        $sql_coupon = "INSERT INTO user_coupons (
            user_id, campaign_id, coupon_name, coupon_code, 
            discount_type, discount_value, min_spend, max_discount, 
            start_date, expiry_date, status
        ) VALUES (
            :uid, :cid, :cname, :code, 
            'percentage', 10, 2000, 1000, 
            CURDATE(), DATE_ADD(CURDATE(), INTERVAL 30 DAY), 'unused'
        )";

        $stmt_coupon = $pdo->prepare($sql_coupon);
        $stmt_coupon->execute([
            ':uid'   => $current_user_id,
            ':cid'   => $campaign_id,
            ':cname' => '10% OFF 特典クーポン',
            ':code'  => $unique_code
        ]);
    }

    if ($campaign_id == 6) {
        // Campaign 6: Exchange bookmark - use user_coupons table
        $unique_code = 'BOOK-' . strtoupper(bin2hex(random_bytes(4)));
        
        $sql_coupon = "
            INSERT INTO user_coupons (user_id, campaign_id, coupon_name, coupon_code)
            VALUES (:uid, :cid, :cname, :code)
        ";
        $stmt_coupon = $pdo->prepare($sql_coupon);
        $stmt_coupon->execute([
            ':uid'   => $current_user_id,
            ':cid'   => $campaign_id,
            ':cname' => 'サイン本交換券',
            ':code'  => $unique_code
        ]);
    }

    $pdo->commit();
    echo json_encode(['status' => 'success', 'message' => '手続きが完了しました！', 'new_points' => $new_user_points]);

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log("Campaign Error: " . $e->getMessage());
    echo json_encode(['status' => 'error', 'message' => 'データベースエラーが発生しました。']);
}
?>