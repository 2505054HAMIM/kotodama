<?php
require 'session_config.php';
require 'functions.php';

if (!isset($_SESSION['user'])) {
    header('Location: login-input.php'); 
    exit;
}

// CSRF Protection - validate token from GET parameter
$token = $_GET['token'] ?? '';
if (!hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
    header('Location: _index.php?error=csrf');
    exit;
}

try {
	$pdo = new PDO('mysql:host=localhost;dbname=kotodama;charset=utf8', 'kotodama_user', 'kotodama_pass');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
	die('データベース接続エラー: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
}

$bookId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$userId = (int)($_SESSION['user']['id'] ?? 0);

error_log('favorite-insert.php: userId=' . $userId . ', bookId=' . $bookId);

if (!$bookId) {
	error_log('favorite-insert.php: ERROR - bookId is missing or invalid');
	header('Location: _index.php');
	exit;
}

if (!$userId) {
	error_log('favorite-insert.php: ERROR - userId is missing or 0');
	header('Location: login-input.php');
	exit;
}

if ($bookId && $userId) {
	try {
		$checkStmt = $pdo->prepare('SELECT favorite_id FROM favorites WHERE user_id = ? AND book_id = ?');
		$checkStmt->execute([$userId, $bookId]);
		$exists = $checkStmt->fetch();
		
		if ($exists) {
			error_log('favorite-insert.php: Already favorited - book_id=' . $bookId . ', user_id=' . $userId);
		} else {
			$stmt = $pdo->prepare('INSERT INTO favorites (user_id, book_id, added_at) VALUES (?, ?, NOW())');
			$stmt->execute([$userId, $bookId]);
			error_log('favorite-insert.php: Successfully inserted favorite - book_id=' . $bookId . ', user_id=' . $userId);
		}
	} catch (PDOException $e) {
		error_log('favorite-insert.php: ERROR: ' . $e->getMessage());
		error_log('favorite-insert.php: SQL State: ' . $e->getCode());
	}
}

$redirectUrl = 'favorite.php' . ($bookId ? '?highlight=' . $bookId : '');
?>
<!DOCTYPE html>
<html lang="ja">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>お気に入りに追加 - コトダマ書店</title>
	<meta http-equiv="refresh" content="1.5;url=<?php echo $redirectUrl; ?>">
	<link rel="stylesheet" href="css/style.css">
	<link rel="stylesheet" href="css/favorite.css">
	<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body class="favorite-insert-body">
<?php require '_header.php'; ?>
<div class="favorite-insert-wrapper">
	<div class="favorite-insert-card">
		<div class="favorite-insert-icon">
			<i class="fas fa-heart"></i>
		</div>
		<h1>お気に入りに追加しました</h1>
		<?php if ($bookId): ?>
			<p>選択したアイテム (ID: <?php echo (int)$bookId; ?>) をお気に入りリストに送信しました。</p>
		<?php else: ?>
			<p>お気に入りリストへ移動しています。しばらくお待ちください。</p>
		<?php endif; ?>
		<a href="<?php echo $redirectUrl; ?>" class="cta-btn">お気に入り一覧を見る</a>
		<p class="favorite-insert-note">自動でお気に入りページへ移動します。</p>
	</div>
</div>
</body>
</html>