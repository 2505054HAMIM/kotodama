<?php
require_once 'session_config.php';
require_once 'functions.php';

if (!isset($_SESSION['user'])) {
	header('Location: login-input.php');
	exit;
}

try {
	$pdo = new PDO('mysql:host=localhost;dbname=kotodama;charset=utf8', 'kotodama_user', 'kotodama_pass');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
	die('データベース接続エラー: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
}

$userId = (int)($_SESSION['user']['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'remove') {
	$removeId = filter_input(INPUT_POST, 'book_id', FILTER_VALIDATE_INT);
	if ($removeId && $userId) {
		try {
			$stmt = $pdo->prepare('DELETE FROM favorites WHERE user_id = ? AND book_id = ?');
			$stmt->execute([$userId, $removeId]);
		} catch (PDOException $e) {
			error_log('Favorite remove error: ' . $e->getMessage());
		}
	}
	if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
		header('Content-Type: application/json; charset=UTF-8');
		echo json_encode(['status' => 'ok']);
		exit;
	}
	header('Location: favorite.php');
	exit;
}

$favoriteItems = [];
$error = '';

try {
	$stmt = $pdo->prepare('
		SELECT b.* FROM books b
		INNER JOIN favorites f ON b.book_id = f.book_id
		WHERE f.user_id = ?
		ORDER BY f.added_at DESC
	');
	$stmt->execute([$userId]);
	$favoriteItems = $stmt->fetchAll(PDO::FETCH_ASSOC);
	error_log('favorite.php: Retrieved ' . count($favoriteItems) . ' favorites for user ' . $userId);
} catch (PDOException $e) {
	error_log('Favorite query error: ' . $e->getMessage());
	$error = 'お気に入り一覧の取得に失敗しました: ' . $e->getMessage();
	$favoriteItems = [];
}

$favoriteCount = count($favoriteItems);
$highlightId = filter_input(INPUT_GET, 'highlight', FILTER_VALIDATE_INT);

function h($value)
{
	return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function favoriteImagePath($path)
{
	$path = (string)$path;
	$cleanPath = str_replace('http://localhost/php/kotodama/', '', $path);
	if ($cleanPath === '' || !file_exists(__DIR__ . '/' . $cleanPath)) {
		$cleanPath = 'images/placeholder.png';
	}
	return h($cleanPath);
}

function translateCategory($slug)
{
	$map = [
		'comic' => '漫画',
		'novel' => '小説',
		'study' => '学習'
	];
	return $map[$slug] ?? $slug;
}
?>
<!DOCTYPE html>
<html lang="ja">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>お気に入り一覧 - コトダマ書店</title>
	<link rel="stylesheet" href="css/style.css">
	<link rel="stylesheet" href="css/favorite.css">
	<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
<?php require '_header.php'; ?>
<div class="container favorites-wrapper">
	<main class="main-content favorites-content">
		<?php require 'nav.php'; ?>

		<section class="favorites-hero">
			<div>
				<p class="hero-eyebrow">My Wish List</p>
				<h1>お気に入りにした本をまとめてチェック</h1>
				<p class="hero-lede">気になる作品を比較したり、ストックしたままあとでゆっくり読むことができます。気が変わったらいつでも削除できます。</p>
				<div class="hero-stats">
					<span><strong><?php echo $favoriteCount; ?></strong> 冊を保存中</span>
					<span>最終更新：<?php echo date('Y年n月j日'); ?></span>
				</div>
			</div>
			<div class="hero-cta">
				<button class="cta-btn" id="favorite-add-all" type="button"<?php echo $favoriteCount === 0 ? ' disabled' : ''; ?>>おすすめをまとめてカートへ</button>
				<a href="_index.php" class="ghost-btn">本一覧に戻る</a>
			</div>
		</section>

		<div class="favorites-toolbar">
			<div class="chips">
				<button class="chip active" data-category="all">すべて</button>
				<button class="chip" data-category="comic">漫画</button>
				<button class="chip" data-category="novel">小説</button>
				<button class="chip" data-category="study">学習</button>
			</div>
			<div class="favorites-sort">
				<label for="favorite-sort">並び替え:</label>
				<select id="favorite-sort">
					<option value="default">追加が新しい順</option>
					<option value="price_asc">価格が安い順</option>
					<option value="price_desc">価格が高い順</option>
				</select>
			</div>
		</div>

		<?php if ($favoriteCount === 0): ?>
			<div class="favorites-empty">
				<i class="fas fa-heart-broken"></i>
				<h2>まだお気に入りがありません</h2>
				<p>気になる本を見つけたら、お気に入りボタンで保管しておきましょう。</p>
				<a class="cta-btn" href="_index.php">本を探す</a>
			</div>
		<?php else: ?>
			<div class="favorite-grid" data-empty-text="まだお気に入りがありません">
				<?php foreach ($favoriteItems as $index => $item): ?>
					<?php
						$bookId = (int)($item['book_id'] ?? 0);
						$isHighlight = $highlightId && $bookId === $highlightId;
						$categoryLabel = translateCategory($item['category'] ?? '');
						$rawCategory = $item['category'] ?? 'default';
						$priceValue = (int)($item['price'] ?? 0);
					?>
					<article class="favorite-card<?php echo $isHighlight ? ' highlight' : ''; ?>" data-book-id="<?php echo $bookId; ?>" data-category="<?php echo h($rawCategory); ?>" data-price="<?php echo $priceValue; ?>" data-index="<?php echo $index; ?>">
						<div class="favorite-cover">
							<img src="<?php echo  ($item['cover_image_url'] ?? ''); ?>" alt="<?php echo h($item['title'] ?? ''); ?>">
							<form method="post" class="favorite-remove-form" data-book-id="<?php echo $bookId; ?>">
								<input type="hidden" name="action" value="remove">
								<input type="hidden" name="book_id" value="<?php echo $bookId; ?>">
								<button class="favorite-remove" title="お気に入りから削除">
									<i class="fas fa-times"></i>
								</button>
							</form>
						</div>
						<div class="favorite-info">
							<div class="favorite-badge">#お気に入り</div>
							<h3><?php echo h($item['title'] ?? ''); ?></h3>
							<p class="favorite-author">著者：<?php echo h($item['author'] ?? ''); ?> ・ カテゴリー：<?php echo h($categoryLabel); ?></p>
							<p class="favorite-synopsis"><?php echo h($item['synopsis'] ?? ''); ?></p>
							<div class="favorite-actions">
								<span class="favorite-price">￥<?php echo number_format((int)($item['price'] ?? 0)); ?></span>
								<a class="favorite-link" href="detail.php?id=<?php echo $bookId; ?>">詳細を見る</a>
								<form action="cart-insert.php?action=add" method="post" class="favorite-cart-form">
									<input type="hidden" name="book_id" value="<?php echo $bookId; ?>">
									<input type="hidden" name="quantity" value="1">
									<button class="add-to-cart-btn" type="submit">カートに追加</button>
								</form>
								<form method="post" class="favorite-remove-form" data-book-id="<?php echo $bookId; ?>">
									<input type="hidden" name="action" value="remove">
									<input type="hidden" name="book_id" value="<?php echo $bookId; ?>">
									<button class="favorite-remove-btn" type="submit">
										<i class="fas fa-heart-broken"></i> お気に入りから削除
									</button>
								</form>
							</div>
						</div>
					</article>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</main>
</div>
<script src="javascript/favorite.js"></script>
</body>
<?php require 'footer.php'; ?>
</html>