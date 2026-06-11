<?php
require 'session_config.php';
require 'functions.php';

// Whitelist of valid categories for filtering
$valid_rank_categories = ['comic', 'novel', 'study'];

function category_label($value)
{
	$map = [
		'comic' => '漫画',
		'novel' => '小説',
		'study' => '学習',
		'default' => '書籍'
	];
	return $map[$value] ?? $value ?? '';
}

function cover_image_src($url)
{
	if (!$url) {
		return 'images/no-image.png';
	}
	if (filter_var($url, FILTER_VALIDATE_URL)) {
		$parsedPath = parse_url($url, PHP_URL_PATH) ?: '';
		if ($parsedPath) {
			$parsedPath = ltrim($parsedPath, '/');
			$marker = 'kotodama/';
			$pos = strpos($parsedPath, $marker);
			if ($pos !== false) {
				$parsedPath = substr($parsedPath, $pos + strlen($marker));
			}
			return $parsedPath ?: 'images/no-image.png';
		}
	}
	return ltrim($url, '/') ?: 'images/no-image.png';
}

try {
	$pdo = new PDO('mysql:host=localhost;dbname=kotodama;charset=utf8', 'kotodama_user', 'kotodama_pass', [
		PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
	]);
} catch (PDOException $e) {
	die('データベースに接続できませんでした。');
}

$decadeRanges = [
	'1990年～1999年' => ['start' => 1990, 'end' => 1999],
	'2000年～2009年' => ['start' => 2000, 'end' => 2009],
	'2010年～2019年' => ['start' => 2010, 'end' => 2019],
	'2020年～2025年' => ['start' => 2020, 'end' => 2025],
];

$selectedCategories = isset($_GET['category']) ? (array)$_GET['category'] : [];
$selectedYears = isset($_GET['years']) ? (array)$_GET['years'] : [];

// Validate categories against whitelist
$selectedCategories = array_filter($selectedCategories, function($cat) use ($valid_rank_categories) {
	return in_array($cat, $valid_rank_categories, true);
});

// Validate years against valid decade range keys
$validYearKeys = array_keys($decadeRanges);
$selectedYears = array_filter($selectedYears, function($year) use ($validYearKeys) {
	return in_array($year, $validYearKeys, true);
});

$filteredDecadeRanges = $decadeRanges;
if (!empty($selectedYears)) {
	$filteredDecadeRanges = array_intersect_key($decadeRanges, array_flip($selectedYears));
}

$decadeRankings = [];

$categoryFilter = '';
$params = [];
if (!empty($selectedCategories)) {
	$placeholders = [];
	foreach ($selectedCategories as $i => $cat) {
		$key = ':cat' . $i;
		$placeholders[] = $key;
		$params[$key] = $cat;
	}
	$categoryFilter = ' AND b.category IN (' . implode(',', $placeholders) . ')';
}

$sql = 'SELECT b.book_id, b.title, b.author, b.category, b.synopsis, b.cover_image_url,
		be.publication_year, be.sales_count, be.publisher, be.edition_name
	FROM books b
	LEFT JOIN book_editions be ON b.book_id = be.book_id
	WHERE (be.publication_year BETWEEN :start_year AND :end_year OR be.publication_year IS NULL)' . $categoryFilter . '
	ORDER BY be.sales_count DESC, b.title ASC';
$stmt = $pdo->prepare($sql);

foreach ($filteredDecadeRanges as $label => $years) {
	$execParams = array_merge([
		':start_year' => $years['start'],
		':end_year' => $years['end'],
	], $params);
	$stmt->execute($execParams);
	$decadeRankings[$label] = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$totalRankedBooks = array_sum(array_map('count', $decadeRankings));
?>
<!DOCTYPE html>
<html lang="ja">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>年代別ランキング</title>
	<link rel="icon" href="images/logo.png" type="image/png">
	<link rel="stylesheet" href="css/style.css">
	<link rel="stylesheet" href="css/rank.css">
	<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
	<script src="javascript/rank.js" defer></script>
</head>
<body>
<?php require '_header.php'; ?>
<div class="container rank-wrapper">
	<main class="main-content rank-content">
		<?php require 'nav.php'; ?>

		<section class="rank-hero">
			<div>
				<p class="rank-eyebrow">BESTSELLERS OF EACH DECADE</p>
				<h1>年代別のベストセラーを一気にチェック</h1>
				<p class="rank-lede">時代ごとに読者から支持された名作をピックアップしました。黄金期の名作も、最新トレンドも、ここでつながります。</p>
				<ul class="rank-metrics">
					<li><strong><?php echo count($decadeRankings); ?></strong> つの年代</li>
					<li><strong><?php echo $totalRankedBooks; ?></strong> 冊の名作</li>
					<li>データ更新日：<?php echo date('Y年n月j日'); ?></li>
					<?php if (!empty($selectedCategories) || !empty($selectedYears)): ?>
					<li class="filter-active"><i class="fas fa-filter"></i> フィルター適用中</li>
					<?php endif; ?>
				</ul>
			</div>
			<div class="rank-hero-card">
				<form id="rank-filter-form" method="GET" action="rank.php">
					<div class="multi-select-group">
						<p>カテゴリー</p>
						<div class="multi-select-options">
							<?php
							$categoryOptions = [
								'comic' => '漫画',
								'novel' => '小説',
								'study' => '学習'
							];
							foreach ($categoryOptions as $key => $label): 
								$isActive = in_array($key, $selectedCategories) ? 'active' : '';
							?>
								<label class="multi-select-chip <?php echo $isActive; ?>">
									<input type="checkbox" name="category[]" value="<?php echo h($key); ?>" <?php echo $isActive ? 'checked' : ''; ?>>
									<span><?php echo h($label); ?></span>
								</label>
							<?php endforeach; ?>
						</div>
					</div>
					
					<div class="multi-select-group">
						<p>気になる年次</p>
						<div class="multi-select-options">
							<?php 
							foreach (array_keys($decadeRanges) as $range): 
								$isActive = in_array($range, $selectedYears) ? 'active' : '';
							?>
								<label class="multi-select-chip <?php echo $isActive; ?>">
									<input type="checkbox" name="years[]" value="<?php echo h($range); ?>" <?php echo $isActive ? 'checked' : ''; ?>>
									<span><?php echo h($range); ?></span>
								</label>
							<?php endforeach; ?>
						</div>
					</div>
					
					<button type="submit" class="cta-btn search-btn"><i class="fas fa-search"></i> 検索</button>
				</form>
			</div>
		</section>

		<nav class="rank-timeline">
			<?php foreach (array_keys($decadeRankings) as $range): ?>
				<a href="#range-<?php echo h($range); ?>"><?php echo h($range); ?></a>
			<?php endforeach; ?>
		</nav>

		<?php foreach ($decadeRankings as $range => $books): ?>
			<section id="range-<?php echo h($range); ?>" class="rank-section">
				<header class="rank-section-header">
					<div>
						<p class="rank-section-eyebrow">ランキング</p>
						<h2><?php echo h($range); ?></h2>
					</div>
				</header>
				<div class="rank-grid">
					<?php if (empty($books)): ?>
						<p class="rank-empty">この年代の販売データはまだありません。</p>
					<?php else: ?>
						<?php foreach ($books as $index => $book): ?>
							<?php $isHidden = $index >= 3 ? 'is-hidden' : ''; ?>
							<article class="rank-card rank-card--<?php echo $index + 1; ?> <?php echo $isHidden; ?>">
								<div class="rank-cover">
									<span class="rank-medal"><?php echo $index + 1; ?>位</span>
									<img src="<?php echo $book['cover_image_url'] ?? ''; ?>" alt="<?php echo h($book['title']); ?>">
								</div>
								<div class="rank-info">
									<div class="rank-chip-group">
										<span class="rank-chip rank-chip--score">売上 <?php echo number_format((int)($book['sales_count'] ?? 0)); ?>部</span>
										<span class="rank-chip rank-chip--genre"><?php echo h(category_label($book['category'] ?? '')); ?></span>
										<span class="rank-chip rank-chip--year"><?php echo h($book['publication_year'] ?? ''); ?>年刊</span>
									</div>
									<h3><?php echo h($book['title']); ?></h3>
									<p class="rank-meta">
										著者：<?php echo h($book['author'] ?? ''); ?> ／ 出版社：<?php echo h($book['publisher'] ?? '不明'); ?> ／ 版：<?php echo h($book['edition_name'] ?? '通常版'); ?>
									</p>
									<p class="rank-summary"><?php echo h($book['synopsis'] ?? ''); ?></p>
									<div class="rank-actions">
										<a href="detail.php?id=<?php echo (int)($book['book_id'] ?? 0); ?>" class="rank-link">詳細を見る</a>
										<form action="cart-insert.php?action=add" method="post" class="rank-cart-form">
											<input type="hidden" name="book_id" value="<?php echo (int)($book['book_id'] ?? 0); ?>">
											<input type="hidden" name="quantity" value="1">
											<button class="add-to-cart-btn" type="submit">カートに追加</button>
										</form>
									</div>
								</div>
							</article>
						<?php endforeach; ?>
					<?php endif; ?>
				</div>
				<?php if (count($books) > 3): ?>
					<div class="rank-load-more-wrapper">
						<button class="rank-load-more" type="button" data-target="range-<?php echo h($range); ?>" data-step="5">もっと見る</button>
					</div>
				<?php endif; ?>
			</section>
		<?php endforeach; ?>
	</main>
</div>
<?php require 'footer.php'; ?>
</body>
</html>