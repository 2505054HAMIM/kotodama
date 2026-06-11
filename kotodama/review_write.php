<?php
require 'session_config.php';
require 'functions.php';

$user_id = validate_int($_SESSION['user']['id'] ?? $_SESSION['user_id'] ?? 0);
if (!$user_id) {
    header('Location: login-input.php');
    exit;
}

$order_item_id = validate_int($_GET['order_item_id'] ?? 0);
$book_id = validate_int($_GET['book_id'] ?? 0);
$auto_public = isset($_GET['make_public']) && $_GET['make_public'] == '1';

if (!$order_item_id || !$book_id) {
    header('Location: reading_log.php');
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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rating = (int)($_POST['rating'] ?? 0);
    $review_title = trim($_POST['review_title'] ?? '');
    $review_content = trim($_POST['review_content'] ?? '');
    $is_public = isset($_POST['is_public']) ? 1 : 0;
    
    $stmt = $pdo->prepare('SELECT review_id, is_public, comment FROM reviews WHERE order_item_id = ? AND user_id = ?');
    $stmt->execute([$order_item_id, $user_id]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($existing) {
        $old_is_public = (int)$existing['is_public'];
        
        // Control is_public changes: private->public is allowed, public->private is NOT allowed
        if ($old_is_public == 1 && $is_public == 0) {
            // Prevent changing from public to private
            $is_public = 1;
        }
        
        $errors = [];
            
            if ($rating < 1 || $rating > 5) {
                $errors[] = '評価を選択してください。';
            }
            
            // If making public (and was private), require 200 characters
            if ($is_public && !$old_is_public && mb_strlen($review_content) < 200) {
                $errors[] = '公開するには200文字以上のレビューが必要です。（現在: ' . mb_strlen($review_content) . '文字）';
            }
            
            if (empty($errors)) {
                try {
                    $pdo->beginTransaction();
                    
                    $stmt = $pdo->prepare('UPDATE reviews SET rating = ?, comment = ? WHERE review_id = ?');
                    $stmt->execute([$rating, $review_content, $existing['review_id']]);
                    
                    // If transitioning from private to public, add bonus points
                    if (!$old_is_public && $is_public) {
                        $stmt = $pdo->prepare('SELECT IFNULL(MAX(point_history_id), 0) + 1 AS next_id FROM point_history');
                        $stmt->execute();
                        $next_ph_id = (int)$stmt->fetchColumn();
                        
                        $stmt = $pdo->prepare('UPDATE users SET point_balance = point_balance + 4 WHERE user_id = ?');
                        $stmt->execute([$user_id]);
                        
                        $stmt = $pdo->prepare('INSERT INTO point_history (point_history_id, user_id, point_change, reason, related_review_id, created_at) VALUES (?, ?, 4, ?, ?, NOW())');
                        $stmt->execute([$next_ph_id, $user_id, '公開変更ボーナス', $existing['review_id']]);
                        
                        // Also update is_public to 1
                        $stmt = $pdo->prepare('UPDATE reviews SET is_public = 1 WHERE review_id = ?');
                        $stmt->execute([$existing['review_id']]);
                        
                        $pdo->commit();
                        $_SESSION['review_message'] = 'レビューを更新し、公開しました！ +4pt 獲得！';
                        $_SESSION['review_message_type'] = 'success';
                        header('Location: review.php?show=my');
                        exit;
                    } else {
                        $pdo->commit();
                        $_SESSION['review_message'] = 'レビューを更新しました！';
                        $_SESSION['review_message_type'] = 'success';
                        header('Location: review.php?show=my');
                        exit;
                    }
                    
                } catch (Exception $e) {
                    $pdo->rollBack();
                    $message = 'エラーが発生しました: ' . $e->getMessage();
                    $messageType = 'error';
                }
            } else {
                $message = implode('<br>', $errors);
                $messageType = 'error';
            }
    } else {
        $errors = [];
        
        if ($rating < 1 || $rating > 5) {
            $errors[] = '評価を選択してください。';
        }
        
        if ($is_public && mb_strlen($review_content) < 200) {
            $errors[] = 'レビューは200文字以上で入力してください。（現在: ' . mb_strlen($review_content) . '文字）';
        }
        
        if (empty($errors)) {
            try {
                $pdo->beginTransaction();
                
                $stmt = $pdo->prepare('SELECT IFNULL(MAX(review_id), 0) + 1 AS next_id FROM reviews');
                $stmt->execute();
                $review_id = (int)$stmt->fetchColumn();
                
                $stmt = $pdo->prepare('INSERT INTO reviews (review_id, user_id, book_id, order_item_id, rating, comment, is_public, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())');
                $stmt->execute([$review_id, $user_id, $book_id, $order_item_id, $rating, $review_content, $is_public]);
                
                $points = $is_public ? 5 : 1;
                $reason = $is_public ? '公開レビュー' : '非公開レビュー';
                
                $stmt = $pdo->prepare('SELECT IFNULL(MAX(point_history_id), 0) + 1 AS next_id FROM point_history');
                $stmt->execute();
                $next_ph_id = (int)$stmt->fetchColumn();
                
                $stmt = $pdo->prepare('UPDATE users SET point_balance = point_balance + ? WHERE user_id = ?');
                $stmt->execute([$points, $user_id]);
                
                $stmt = $pdo->prepare('INSERT INTO point_history (point_history_id, user_id, point_change, reason, related_review_id, created_at) VALUES (?, ?, ?, ?, ?, NOW())');
                $stmt->execute([$next_ph_id, $user_id, $points, $reason, $review_id]);
                
                $pdo->commit();
                $_SESSION['review_message'] = 'レビューを投稿しました！ +' . $points . 'pt 獲得！';
                $_SESSION['review_message_type'] = 'success';
                header('Location: review.php?show=my');
                exit;
            } catch (Exception $e) {
                $pdo->rollBack();
                $message = 'エラーが発生しました: ' . $e->getMessage();
                $messageType = 'error';
            }
        } else {
            $message = implode('<br>', $errors);
            $messageType = 'error';
        }
    }
}

$stmt = $pdo->prepare('
    SELECT b.*, be.publisher, be.publication_year
    FROM books b
    LEFT JOIN book_editions be ON b.book_id = be.book_id
    WHERE b.book_id = ?
');
$stmt->execute([$book_id]);
$book = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$book) {
    header('Location: reading_log.php');
    exit;
}

$stmt = $pdo->prepare('SELECT * FROM reviews WHERE order_item_id = ? AND user_id = ?');
$stmt->execute([$order_item_id, $user_id]);
$existingReview = $stmt->fetch(PDO::FETCH_ASSOC);

$stmt = $pdo->prepare('SELECT point_balance FROM users WHERE user_id = ?');
$stmt->execute([$user_id]);
$userPoints = $stmt->fetchColumn();

$stmt = $pdo->prepare('SELECT COUNT(*) as count, AVG(rating) as avg_rating FROM reviews WHERE book_id = ? AND is_public = 1');
$stmt->execute([$book_id]);
$bookStats = $stmt->fetch(PDO::FETCH_ASSOC);

$stmt_balance = $pdo->prepare("SELECT SUM(point_change) as total FROM point_history WHERE user_id = :id");
$stmt_balance->execute([':id' => $user_id]);
$balance_result = $stmt_balance->fetch(PDO::FETCH_ASSOC);
$current_points = $balance_result['total'] ?? 0;

function h($str) {
    return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
}

function imagePath($path) {
    $path = (string)$path;
    $cleanPath = str_replace('http://localhost/php/kotodama/', '', $path);
    $cleanPath = ltrim($cleanPath, '/');
    if ($cleanPath === '' || !file_exists(__DIR__ . '/' . $cleanPath)) {
        $cleanPath = 'images/placeholder.png';
    }
    return h($cleanPath);
}

$categoryLabels = ['comic' => '漫画', 'novel' => '小説', 'study' => '学習'];
$categoryLabel = $categoryLabels[$book['category']] ?? $book['category'];
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>レビューを書く - <?= h($book['title']) ?> - コトダマ書店</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="css/review_write.css">
</head>
<body>

<?php require '_header.php'; ?>

<div class="review-write-container">
    
    <a href="reading_log.php" class="back-link">
        <i class="fas fa-arrow-left"></i> 読書メーターに戻る
    </a>
    
    <div class="review-hero">
        <p class="hero-eyebrow">WRITE YOUR REVIEW</p>
        <h1>レビューを書く</h1>
        <p>読了した本の感想を共有して、ポイントをゲットしましょう！</p>
    </div>
    
    <div class="points-banner">
        <i class="fas fa-lightbulb"></i>
        <div class="points-info">
            <h3>レビューを書いてポイントをゲット！</h3>
            <p>公開レビュー: <strong>+5pt</strong>（200文字以上必須） ／ 非公開レビュー: <strong>+1pt</strong>（文字数制限なし）</p>
        </div>
        <div class="current-points">
            <span>現在のポイント</span>
            <strong><?= number_format($current_points ?? 0) ?> ポイント</strong>
        </div>
    </div>
    
    <?php if ($message): ?>
        <div class="message message-<?= $messageType ?>">
            <i class="fas <?= $messageType === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle' ?>"></i>
            <div><?= $message ?></div>
        </div>
    <?php endif; ?>
    
    <div class="review-layout">
        <div class="book-card">
            <img src="<?= ($book['cover_image_url']) ?>" alt="<?= h($book['title']) ?>" class="cover">
            <span class="category-badge"><?= h($categoryLabel) ?></span>
            <h2><?= h($book['title']) ?></h2>
            <p class="author">著者: <?= h($book['author']) ?></p>
            
            <div class="book-stats">
                <div class="stat-row">
                    <span class="label">レビュー数</span>
                    <span class="value"><?= number_format($bookStats['count'] ?? 0) ?> 件</span>
                </div>
                <div class="stat-row">
                    <span class="label">平均評価</span>
                    <span class="value stars">
                        <?php
                        $reviewCount = (int)($bookStats['count'] ?? 0);
                        $avg = $reviewCount > 0 ? round($bookStats['avg_rating'] ?? 0, 1) : 0;
                        for ($i = 1; $i <= 5; $i++) {
                            if ($reviewCount === 0) {
                                echo '<i class="fas fa-star muted"></i>';
                            } else {
                                echo '<i class="fas fa-star' . ($i <= $avg ? '' : ' muted') . '"></i>';
                            }
                        }
                        echo ' ' . ($reviewCount > 0 ? number_format($avg, 1) : '0');
                        ?>
                    </span>
                </div>
                <div class="stat-row">
                    <span class="label">価格</span>
                    <span class="value">¥<?= number_format($book['price'] ?? 0) ?></span>
                </div>
            </div>
        </div>
        
        <form method="POST" class="form-card" id="reviewForm">
            <div class="form-section">
                <h2 class="form-section-title">
                    <i class="fas fa-star"></i> 評価<span class="required">*</span>
                </h2>
                
                <div class="star-rating">
                    <?php for ($i = 5; $i >= 1; $i--): ?>
                        <input type="radio" name="rating" id="star<?= $i ?>" value="<?= $i ?>" 
                               <?= ($existingReview['rating'] ?? 0) == $i ? 'checked' : '' ?>>
                        <label for="star<?= $i ?>"><i class="fas fa-star"></i></label>
                    <?php endfor; ?>
                </div>
            </div>
            
            <div class="form-section">
                <h2 class="form-section-title">
                    <i class="fas fa-pen"></i> レビュー内容<span class="required">*</span>
                </h2>
                
                <div class="form-group">
                    <textarea name="review_content" class="form-textarea" id="reviewContent"
                              placeholder="この本を読んだ感想を書いてください。ストーリーの展開、キャラクターの魅力、おすすめポイントなど、自由にお書きください。（公開する場合は200文字以上）"
                              required><?= h($existingReview['comment'] ?? '') ?></textarea>
                    <div class="char-counter" id="charCounter">0文字</div>
                </div>
            </div>
            
            <div class="form-section">
                <h2 class="form-section-title">
                    <i class="fas fa-globe"></i> 公開設定
                </h2>
                
                <div class="public-toggle">
                    <label class="toggle-switch">
                        <input type="checkbox" name="is_public" id="isPublic" 
                               <?= ($existingReview['is_public'] ?? 0) ? 'checked disabled' : ($auto_public ? 'checked' : '') ?>>
                        <span class="toggle-slider"></span>
                    </label>
                    <div class="toggle-info">
                        <?php if ($existingReview && $existingReview['is_public']): ?>
                            <h4>
                                公開中（変更不可）
                                <span class="points-badge">+5pt 獲得済み</span>
                            </h4>
                            <p>一度公開したレビューは非公開に戻すことができません。</p>
                        <?php else: ?>
                            <h4>
                                レビューを公開する
                                <span class="points-badge"><?= $existingReview ? '+4pt 追加' : '+5pt' ?></span>
                            </h4>
                            <p><?= $existingReview ? '公開に変更すると追加で +4pt 獲得できます。公開には200文字以上必要です。' : '公開すると +5pt（200文字以上必須）、非公開なら +1pt（文字数制限なし）。一度公開すると非公開に戻せません。' ?></p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <div class="submit-section">
                <p class="submit-info">
                    <?php if ($existingReview && $existingReview['is_public']): ?>
                        <i class="fas fa-lock"></i> 公開済みのレビューは編集できません
                    <?php elseif ($existingReview): ?>
                        <i class="fas fa-info-circle"></i> 非公開レビューは編集可能です。公開に変更する場合は200文字以上必要です。
                    <?php else: ?>
                        <i class="fas fa-info-circle"></i> 非公開なら文字数自由。後から公開に変更する際は200文字以上必要です。
                    <?php endif; ?>
                </p>
                <button type="submit" class="btn-submit" id="submitBtn">
                    <i class="fas fa-paper-plane"></i>
                    <?= $existingReview ? 'レビューを更新' : 'レビューを投稿' ?>
                </button>
            </div>
        </form>
    </div>
</div>

<script src="javascript/review_write.js"></script>
<?php require 'footer.php'; ?>
</body>
</html>