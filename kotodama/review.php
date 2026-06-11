<?php
require 'session_config.php';

// Database connection
try {
    $pdo = new PDO('mysql:host=localhost;dbname=kotodama;charset=utf8', 'kotodama_user', 'kotodama_pass', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    die('データベース接続エラー');
}

// Handle AJAX action: make PRIVATE REVIEW TO PUBLIC (upgrade private review to public)
if (isset($_GET['action']) && $_GET['action'] === 'make_public' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=UTF-8');
    
    $user_id = $_SESSION['user']['id'] ?? $_SESSION['user_id'] ?? null;
    $review_id = (int)($_GET['review_id'] ?? 0);
    
    if (!$user_id) {
        echo json_encode(['success' => false, 'message' => 'ログインが必要です']);
        exit;
    }
    
    if ($review_id <= 0) {
        echo json_encode(['success' => false, 'message' => '無効なレビューIDです']);
        exit;
    }
    
    try {
        // Check if review exists, belongs to user, and is currently private
        $stmt = $pdo->prepare('SELECT review_id, is_public FROM reviews WHERE review_id = ? AND user_id = ?');
        $stmt->execute([$review_id, $user_id]);
        $review = $stmt->fetch();
        
        if (!$review) {
            echo json_encode(['success' => false, 'message' => 'レビューが見つかりません']);
            exit;
        }
        
        if ($review['is_public'] == 1) {
            echo json_encode(['success' => false, 'message' => 'このレビューは既に公開されています']);
            exit;
        }
        
        // Start transaction
        $pdo->beginTransaction();
        
        // Update review to public
        $stmt = $pdo->prepare('UPDATE reviews SET is_public = 1 WHERE review_id = ?');
        $stmt->execute([$review_id]);
        
        // Add +4 points to user
        $stmt = $pdo->prepare('UPDATE users SET point_balance = point_balance + 4 WHERE user_id = ?');
        $stmt->execute([$user_id]);
        
        // Get next point_history_id
        $stmt = $pdo->query('SELECT COALESCE(MAX(point_history_id), 0) + 1 AS next_id FROM point_history');
        $next_ph_id = (int)$stmt->fetch()['next_id'];
        
        // Record point history (公開変更ボーナス - +4pt extra)
        $stmt = $pdo->prepare('INSERT INTO point_history (point_history_id, user_id, point_change, reason, related_review_id, created_at) VALUES (?, ?, 4, ?, ?, NOW())');
        $stmt->execute([$next_ph_id, $user_id, '公開変更ボーナス', $review_id]);
        
        $pdo->commit();
        
        // Update session point balance
        if (isset($_SESSION['user']['point_balance'])) {
            $_SESSION['user']['point_balance'] += 4;
        }
        
        echo json_encode(['success' => true, 'message' => 'レビューを公開しました！+4ポイント獲得！']);
        exit;
        
    } catch (Exception $e) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'エラー: ' . $e->getMessage()]);
        exit;
    }
}

// Handle AJAX action: delete review
if (isset($_GET['action']) && $_GET['action'] === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=UTF-8');
    
    $user_id = $_SESSION['user']['id'] ?? $_SESSION['user_id'] ?? null;
    $review_id = (int)($_POST['review_id'] ?? 0);
    
    if (!$user_id) {
        echo json_encode(['success' => false, 'message' => 'ログインが必要です']);
        exit;
    }
    
    if ($review_id <= 0) {
        echo json_encode(['success' => false, 'message' => '無効なレビューIDです']);
        exit;
    }
    
    try {
        // Get the review to verify ownership and check reward points
        $stmt = $pdo->prepare('SELECT review_id, is_public, comment FROM reviews WHERE review_id = ? AND user_id = ?');
        $stmt->execute([$review_id, $user_id]);
        $review = $stmt->fetch();
        
        if (!$review) {
            echo json_encode(['success' => false, 'message' => 'レビューが見つかりません']);
            exit;
        }
        
        // Determine points to deduct based on review type
        $points_to_deduct = 0;
        $comment_length = mb_strlen($review['comment']);
        
        // Public review: 5pt if 200+ chars, otherwise 0
        if ($review['is_public']) {
            $points_to_deduct = ($comment_length >= 200) ? 5 : 0;
        } else {
            // Private review: 1pt if 200+ chars, otherwise 0
            $points_to_deduct = ($comment_length >= 200) ? 1 : 0;
        }
        
        // Start transaction
        $pdo->beginTransaction();
        
        // Delete the review
        $stmt = $pdo->prepare('DELETE FROM reviews WHERE review_id = ? AND user_id = ?');
        $stmt->execute([$review_id, $user_id]);
        
        // Deduct points if applicable
        if ($points_to_deduct > 0) {
            // Update user point balance
            $stmt = $pdo->prepare('UPDATE users SET point_balance = point_balance - ? WHERE user_id = ?');
            $stmt->execute([$points_to_deduct, $user_id]);
            
            // Get next point_history_id
            $stmt = $pdo->query('SELECT COALESCE(MAX(point_history_id), 0) + 1 AS next_id FROM point_history');
            $next_ph_id = (int)$stmt->fetch()['next_id'];
            
            // Record point history
            $reason = 'レビュー削除（' . ($review['is_public'] ? '公開' : '非公開') . '）';
            $stmt = $pdo->prepare('INSERT INTO point_history (point_history_id, user_id, point_change, reason, related_review_id, created_at) VALUES (?, ?, ?, ?, ?, NOW())');
            $stmt->execute([$next_ph_id, $user_id, -$points_to_deduct, $reason, $review_id]);
        }
        
        $pdo->commit();
        
        echo json_encode([
            'success' => true, 
            'message' => 'レビューを削除しました。' . ($points_to_deduct > 0 ? $points_to_deduct . 'ポイントが差し引かれました。' : '')
        ]);
        exit;
        
    } catch (Exception $e) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'エラー: ' . $e->getMessage()]);
        exit;
    }
}

// Handle AJAX action: load more reviews
if (isset($_GET['action']) && $_GET['action'] === 'load_more') {
    header('Content-Type: application/json; charset=UTF-8');
    
    $offset = (int)($_GET['offset'] ?? 0);
    $limit = 5; // Load 5 more reviews each time
    $ajax_user_id = $_SESSION['user']['id'] ?? $_SESSION['user_id'] ?? null;
    
    try {
        // Get more public reviews with book info (excluding current user)
        if ($ajax_user_id) {
            $stmt = $pdo->prepare("
                SELECT r.*, b.title as book_title, b.category, b.cover_image_url, u.user_name
                FROM reviews r
                JOIN books b ON r.book_id = b.book_id
                JOIN users u ON r.user_id = u.user_id
                WHERE r.is_public = 1 AND r.user_id != :current_user
                ORDER BY r.created_at DESC
                LIMIT :limit OFFSET :offset
            ");
            $stmt->bindValue(':current_user', $ajax_user_id, PDO::PARAM_INT);
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();
        } else {
            $stmt = $pdo->prepare("
                SELECT r.*, b.title as book_title, b.category, b.cover_image_url, u.user_name
                FROM reviews r
                JOIN books b ON r.book_id = b.book_id
                JOIN users u ON r.user_id = u.user_id
                WHERE r.is_public = 1
                ORDER BY r.created_at DESC
                LIMIT :limit OFFSET :offset
            ");
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();
        }
        
        $reviews = [];
        $categoryLabels = ['comic' => '漫画', 'novel' => '小説', 'study' => '学習'];
        
        while ($row = $stmt->fetch()) {
            $reviews[] = [
                'user_id' => $row['user_id'],
                'book' => $row['book_title'],
                'category' => $categoryLabels[$row['category']] ?? $row['category'],
                'rating' => (int)$row['rating'],
                'title' => mb_substr($row['comment'], 0, 20, 'UTF-8') . '...',
                'content' => mb_substr($row['comment'], 0, 100, 'UTF-8') . '...',
                'full_comment' => $row['comment'],
                'user' => $row['user_name'],
                'helpful' => rand(10, 150),
                'date' => date('Y/m/d', strtotime($row['created_at'])),
                'cover' => $row['cover_image_url'] ?: 'images/placeholder.png',
            ];
        }
        
        // Check if there are more reviews (excluding current user)
        if ($ajax_user_id) {
            $countStmt = $pdo->prepare('SELECT COUNT(*) FROM reviews WHERE is_public = 1 AND user_id != ?');
            $countStmt->execute([$ajax_user_id]);
        } else {
            $countStmt = $pdo->prepare('SELECT COUNT(*) FROM reviews WHERE is_public = 1');
            $countStmt->execute();
        }
        $total = (int)$countStmt->fetchColumn();
        $hasMore = ($offset + $limit) < $total;
        
        echo json_encode([
            'success' => true,
            'reviews' => $reviews,
            'hasMore' => $hasMore,
            'total' => $total
        ]);
        exit;
        
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'エラー: ' . $e->getMessage()]);
        exit;
    }
}

// Get total review count
$stmt = $pdo->query('SELECT COUNT(*) FROM reviews WHERE is_public = 1');
$totalReviews = (int)$stmt->fetchColumn();

// Get average rating
$stmt = $pdo->query('SELECT AVG(rating) FROM reviews WHERE is_public = 1');
$avgRating = round((float)$stmt->fetchColumn(), 1);

// Get this week's reviews count
$stmt = $pdo->query("SELECT COUNT(*) FROM reviews WHERE is_public = 1 AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)");
$weeklyReviews = (int)$stmt->fetchColumn();

$heroStats = [
	['label' => '総レビュー数', 'value' => number_format($totalReviews), 'icon' => 'fa-comments'],
	['label' => '平均スコア', 'value' => $avgRating . ' / 5', 'icon' => 'fa-star'],
	['label' => '今週の投稿', 'value' => number_format($weeklyReviews), 'icon' => 'fa-calendar-week'],
];

$filterChips = ['すべて', '漫画', '小説', '学習', '限定版', '新作'];

// Get 2 random highlighted quotes from public reviews
$stmt = $pdo->query("
    SELECT r.comment, u.user_name, 
           (SELECT COUNT(*) FROM reviews WHERE user_id = r.user_id AND is_public = 1) as review_count
    FROM reviews r
    JOIN users u ON r.user_id = u.user_id
    WHERE r.is_public = 1 AND LENGTH(r.comment) > 100
    ORDER BY RAND()
    LIMIT 2
");
$highlightedQuotes = [];
while ($row = $stmt->fetch()) {
    $shortQuote = mb_substr($row['comment'], 0, 50, 'UTF-8') . '...';
    $highlightedQuotes[] = [
        'quote' => '「' . $shortQuote . '」',
        'user' => $row['user_name'] . ' / ' . $row['review_count'] . 'レビュー',
    ];
}

// Get top reviewers (users with most public reviews)
$stmt = $pdo->query("
    SELECT u.user_id, u.user_name, COUNT(r.review_id) as review_count
    FROM users u
    JOIN reviews r ON u.user_id = r.user_id
    WHERE r.is_public = 1
    GROUP BY u.user_id
    ORDER BY review_count DESC
    LIMIT 3
");
$topReviewers = [];
$badges = ['Master Reviewer', 'Storyteller', 'Educator'];
$i = 0;
while ($row = $stmt->fetch()) {
    $topReviewers[] = [
        'name' => $row['user_name'],
        'badge' => $badges[$i] ?? 'Reviewer',
        'count' => $row['review_count'],
        'avatar' => 'images/reviewers/avatar' . ($i + 1) . '.png',
    ];
    $i++;
}

// Get current user ID
$currentUserId = $_SESSION['user']['id'] ?? $_SESSION['user_id'] ?? null;

// Get recent public reviews from OTHER users (excluding current user)
if ($currentUserId) {
    $stmt = $pdo->prepare("
        SELECT r.*, b.title as book_title, b.category, b.cover_image_url, u.user_name
        FROM reviews r
        JOIN books b ON r.book_id = b.book_id
        JOIN users u ON r.user_id = u.user_id
        WHERE r.is_public = 1 AND r.user_id != ?
        ORDER BY r.created_at DESC
        LIMIT 10
    ");
    $stmt->execute([$currentUserId]);
} else {
    $stmt = $pdo->query("
        SELECT r.*, b.title as book_title, b.category, b.cover_image_url, u.user_name
        FROM reviews r
        JOIN books b ON r.book_id = b.book_id
        JOIN users u ON r.user_id = u.user_id
        WHERE r.is_public = 1
        ORDER BY r.created_at DESC
        LIMIT 10
    ");
}
$othersReviews = [];
$categoryLabels = ['comic' => '漫画', 'novel' => '小説', 'study' => '学習'];
while ($row = $stmt->fetch()) {
    $othersReviews[] = [
        'user_id' => $row['user_id'],
        'book' => $row['book_title'],
        'category' => $categoryLabels[$row['category']] ?? $row['category'],
        'rating' => $row['rating'],
        'title' => mb_substr($row['comment'], 0, 20, 'UTF-8') . '...',
        'content' => mb_substr($row['comment'], 0, 100, 'UTF-8') . '...',
        'full_comment' => $row['comment'],
        'user' => $row['user_name'],
        'helpful' => rand(10, 150),
        'date' => date('Y/m/d', strtotime($row['created_at'])),
        'cover' => $row['cover_image_url'] ?: 'images/placeholder.png',
    ];
}

// Get MY reviews (both public and private)
$myReviews = [];
if ($currentUserId) {
    $stmt = $pdo->prepare("
        SELECT r.*, b.title as book_title, b.category, b.cover_image_url, u.user_name
        FROM reviews r
        JOIN books b ON r.book_id = b.book_id
        JOIN users u ON r.user_id = u.user_id
        WHERE r.user_id = ?
        ORDER BY r.created_at DESC
    ");
    $stmt->execute([$currentUserId]);
    while ($row = $stmt->fetch()) {
        $myReviews[] = [
            'review_id' => $row['review_id'],
            'order_item_id' => $row['order_item_id'],
            'book_id' => $row['book_id'],
            'user_id' => $row['user_id'],
            'book' => $row['book_title'],
            'category' => $categoryLabels[$row['category']] ?? $row['category'],
            'rating' => $row['rating'],
            'title' => mb_substr($row['comment'], 0, 20, 'UTF-8') . '...',
            'content' => mb_substr($row['comment'], 0, 100, 'UTF-8') . '...',
            'full_comment' => $row['comment'],
            'comment_length' => mb_strlen($row['comment'], 'UTF-8'),
            'user' => $row['user_name'],
            'is_public' => $row['is_public'],
            'date' => date('Y/m/d', strtotime($row['created_at'])),
            'cover' => $row['cover_image_url'] ?: 'images/placeholder.png',
        ];
    }
}

function render_stars($rating)
{
	$output = '';
	for ($i = 1; $i <= 5; $i++) {
		$output .= '<i class="fas ' . ($i <= $rating ? 'fa-star' : 'fa-star-half-alt muted') . '"></i>';
	}
	return $output;
}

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
?>
<!DOCTYPE html>
<html lang="ja">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>レビュー</title>
	<link rel="stylesheet" href="css/style.css">
	<link rel="stylesheet" href="css/review.css">
	<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
	<script defer src="javascript/review.js"></script>
</head>
<body>
<?php require '_header.php'; ?>

<?php
$reviewMessage = $_SESSION['review_message'] ?? null;
$reviewMessageType = $_SESSION['review_message_type'] ?? 'success';
unset($_SESSION['review_message'], $_SESSION['review_message_type']);
?>

<div class="container review-wrapper">
	<main class="main-content review-content">
		<?php require 'nav.php'; ?>
		
		<?php if ($reviewMessage): ?>
		<div class="review-success-message <?= $reviewMessageType ?>">
			<i class="fas <?= $reviewMessageType === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle' ?>"></i>
			<span><?= htmlspecialchars($reviewMessage, ENT_QUOTES, 'UTF-8') ?></span>
		</div>
		<?php endif; ?>

		<section class="review-hero">
			<div class="hero-copy">
				<p class="hero-eyebrow">REVIEWER COMMUNITY</p>
				<h1>好きな本で選ぶレビュー広場</h1>
				<p class="hero-lede">人気シリーズから最新刊まで、読者のリアルな声を一目で。評価の波に乗って、次に読む1冊を見つけましょう。あなたの一言が誰かの人生を動かす—ここで見つけた出会いが、次の物語の扉を開きます。</p>
				<p class="hero-lede">レビューを書くには、まず本を読んでください。その後、<strong>読書記録</strong>ページに移動してレビューを書いてください！</p>
				<div class="hero-actions">
					<a href="reading_log.php" class="cta-btn">レビューを書く</a>

				</div>
			</div>
			<div class="hero-stats">
				<?php foreach ($heroStats as $stat): ?>
					<article class="stat-card">
						<i class="fas <?php echo $stat['icon']; ?>"></i>
						<strong><?php echo htmlspecialchars($stat['value'], ENT_QUOTES, 'UTF-8'); ?></strong>
						<span><?php echo htmlspecialchars($stat['label'], ENT_QUOTES, 'UTF-8'); ?></span>
					</article>
				<?php endforeach; ?>
			</div>
		</section>

		<section class="review-filter-panel">
			<div class="filter-group">
				<h2>カテゴリー</h2>
				<div class="chip-row">
					<?php foreach ($filterChips as $index => $chip): ?>
						<button class="chip<?php echo $index === 0 ? ' active' : ''; ?>" data-filter="<?php echo htmlspecialchars($chip, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($chip, ENT_QUOTES, 'UTF-8'); ?></button>
					<?php endforeach; ?>
				</div>
			</div>
			<div class="filter-group">
				<h2>評価</h2>
				<div class="rating-toggle" role="group" aria-label="Rating">
					<?php for ($i = 5; $i >= 3; $i--): ?>
						<button class="rating-pill" data-rating="<?php echo $i; ?>">★<?php echo $i; ?>以上</button>
					<?php endfor; ?>
				</div>
			</div>
		</section>

		<section class="review-highlight">
			<?php foreach ($highlightedQuotes as $quote): ?>
				<blockquote>
					<p><?php echo htmlspecialchars($quote['quote'], ENT_QUOTES, 'UTF-8'); ?></p>
					<cite><?php echo htmlspecialchars($quote['user'], ENT_QUOTES, 'UTF-8'); ?></cite>
				</blockquote>
			<?php endforeach; ?>
		</section>

		<section class="review-layout">
			<div class="review-feed">
				<header class="section-heading">
					<h2>みんなのレビュー</h2>
					<div class="review-filter-tabs">
						<button type="button" class="review-filter-tab active" data-filter="all">すべてのレビュー</button>
						<?php if ($currentUserId): ?>
							<button type="button" class="review-filter-tab" data-filter="my">自分のレビュー</button>
						<?php endif; ?>
					</div>
				</header>

				<div id="others-reviews-container" class="reviews-container">
					<?php if (empty($othersReviews)): ?>
						<div class="empty-reviews-message">
							<i class="fas fa-comments"></i>
							<p>まだレビューがありません。</p>
						</div>
					<?php else: ?>
						<?php foreach ($othersReviews as $review): ?>
						<article class="review-card" 
								data-category="<?php echo h($review['category']); ?>" 
								data-rating="<?php echo (int)$review['rating']; ?>"
								data-user-id="<?php echo (int)$review['user_id']; ?>">
								<div class="review-cover">
									<img src="<?php echo ($review['cover']); ?>" alt="<?php echo h($review['book']); ?>">
									<span class="category-pill"><?php echo h($review['category']); ?></span>
								</div>
								<div class="review-body">
									<div class="review-meta">
										<strong><?php echo h($review['book']); ?></strong>
										<div class="stars" aria-label="<?php echo (int)$review['rating']; ?> out of 5 stars"><?php echo render_stars((int)$review['rating']); ?></div>
									</div>
									<h3><?php echo h($review['title']); ?></h3>
									<p class="review-short"><?php echo h($review['content']); ?></p>
									<p class="review-full" style="display: none;"><?php echo h($review['full_comment']); ?></p>
									<div class="review-footer">
										<div class="reviewer">
											<span class="avatar-circle"><?php echo strtoupper(mb_substr($review['user'], 0, 1, 'UTF-8')); ?></span>
											<div>
												<strong><?php echo h($review['user']); ?></strong>
												<time><?php echo h($review['date']); ?></time>
											</div>
										</div>
										<div class="card-actions">
											<button class="icon-btn review-toggle-btn" type="button">
												<i class="fas fa-book-open"></i> 詳細を見る
											</button>
										</div>
									</div>
								</div>
							</article>
						<?php endforeach; ?>
					<?php endif; ?>
					<button class="rank-load-more" type="button">さらに表示</button>
				</div>

				<?php if ($currentUserId): ?>
				<div id="my-reviews-container" class="reviews-container" style="display: none;">
					<?php if (empty($myReviews)): ?>
						<div class="empty-reviews-message">
							<i class="fas fa-pen-fancy"></i>
							<h3>まだレビューを書いていません</h3>
							<p>本を読んで、あなたの感想を共有しましょう！<br>レビューを書くと<strong>ポイント</strong>がもらえます。</p>
							<a href="reading_log.php" class="cta-btn">読書記録へ</a>
						</div>
					<?php else: ?>
						<?php foreach ($myReviews as $review): ?>
						<article class="review-card my-review-card" 
								data-category="<?php echo h($review['category']); ?>" 
								data-rating="<?php echo (int)$review['rating']; ?>"
								data-review-id="<?php echo (int)$review['review_id']; ?>">
								<div class="review-cover">
									<img src="<?php echo ($review['cover']); ?>" alt="<?php echo h($review['book']); ?>">
									<span class="category-pill"><?php echo h($review['category']); ?></span>
									<?php if ($review['is_public']): ?>
										<span class="visibility-badge public"><i class="fas fa-globe"></i> 公開中</span>
									<?php else: ?>
										<span class="visibility-badge private"><i class="fas fa-lock"></i> 非公開</span>
									<?php endif; ?>
								</div>
								<div class="review-body">
									<div class="review-meta">
										<strong><?php echo h($review['book']); ?></strong>
										<div class="stars" aria-label="<?php echo (int)$review['rating']; ?> out of 5 stars"><?php echo render_stars((int)$review['rating']); ?></div>
									</div>
									<h3><?php echo h($review['title']); ?></h3>
									<p class="review-short"><?php echo h($review['content']); ?></p>
									<p class="review-full" style="display: none;"><?php echo h($review['full_comment']); ?></p>
									<div class="review-footer">
										<div class="reviewer">
											<span class="avatar-circle"><?php echo strtoupper(mb_substr($review['user'], 0, 1, 'UTF-8')); ?></span>
											<div>
												<strong><?php echo h($review['user']); ?></strong>
												<time><?php echo h($review['date']); ?></time>
											</div>
										</div>
										<div class="card-actions">
											<button class="icon-btn review-toggle-btn" type="button">
												<i class="fas fa-book-open"></i> 詳細を見る
											</button>
											<?php if (!$review['is_public']): ?>
												<?php if ($review['comment_length'] < 200): ?>
												<a href="review_write.php?order_item_id=<?php echo (int)$review['order_item_id']; ?>&book_id=<?php echo (int)$review['book_id']; ?>" class="icon-btn make-public-btn">
													<i class="fas fa-pen"></i> 
													レビューを編集 (<?php echo $review['comment_length']; ?>/200文字)
												</a>
												<?php else: ?>
												<a href="review_write.php?order_item_id=<?php echo (int)$review['order_item_id']; ?>&book_id=<?php echo (int)$review['book_id']; ?>&make_public=1" class="icon-btn make-public-btn">
													<i class="fas fa-globe"></i> 
													公開する (+4pt)
												</a>
												<?php endif; ?>
											<?php endif; ?>
											<a href="review_write.php?order_item_id=<?php echo (int)$review['order_item_id']; ?>&book_id=<?php echo (int)$review['book_id']; ?>" class="icon-btn edit-review-btn">
												<i class="fas fa-edit"></i> 
												編集
											</a>
											<button class="icon-btn delete-review-btn" type="button" onclick="deleteReview(<?php echo (int)$review['review_id']; ?>)">
												<i class="fas fa-trash"></i> 
												削除
											</button>
										</div>
									</div>
								</div>
							</article>
						<?php endforeach; ?>
					<?php endif; ?>
				</div>
				<?php endif; ?>
			</div>

			<aside class="review-sidebar">
				<section class="top-reviewers">
					<h2>トップレビュアー</h2>
					<?php foreach ($topReviewers as $reviewer): ?>
						<div class="reviewer-card">
							<span class="avatar-circle"><?php echo strtoupper(mb_substr($reviewer['name'], 0, 1, 'UTF-8')); ?></span>
							<div>
								<strong><?php echo h($reviewer['name']); ?></strong>
								<p><?php echo (int)$reviewer['count']; ?> 件のレビュー</p>
							</div>
						</div>
					<?php endforeach; ?>
				</section>

				<section class="mini-form" id="review-form">
					<h2>レビューを投稿するには</h2>
					<p style="color: #666; font-size: 14px; line-height: 1.6;">
						レビューは購入した本に対してのみ投稿できます。<br><br>
						<strong>読書記録</strong>ページから、読み終わった本の「レビューを書く」ボタンをクリックしてください。
					</p>
					<a href="reading_log.php" class="cta-btn full" style="display: block; text-align: center; margin-top: 16px;">読書記録へ</a>
				</section>
			</aside>
		</section>
	</main>
</div>



<?php require 'footer.php'; ?>
<script>
let pendingDeleteReviewId = null;

function deleteReview(reviewId) {
    console.log('deleteReview called with ID:', reviewId);
    pendingDeleteReviewId = reviewId;
    const modal = document.getElementById('deleteConfirmModal');
    console.log('Modal element:', modal);
    if (modal) {
        modal.style.display = 'flex';
        modal.classList.add('active');
        console.log('Active class added and display set to flex');
    }
}

function closeDeleteModal() {
    const modal = document.getElementById('deleteConfirmModal');
    if (modal) {
        modal.style.display = 'none';
        modal.classList.remove('active');
    }
    pendingDeleteReviewId = null;
}

function handleModalClick(event) {
    // Only close if clicking on the modal background, not the content
    if (event.target.id === 'deleteConfirmModal') {
        closeDeleteModal();
    }
}

function confirmDelete() {
    if (pendingDeleteReviewId === null) return;
    
    const reviewId = pendingDeleteReviewId;
    closeDeleteModal();
    
    const formData = new FormData();
    formData.append('review_id', reviewId);
    
    fetch('review.php?action=delete', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            // Reload the page to refresh the review list
            location.reload();
        } else {
            alert('エラー: ' + (data.message || 'レビューの削除に失敗しました。'));
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('通信エラーが発生しました。');
    });
}
</script>
</body>
</html>