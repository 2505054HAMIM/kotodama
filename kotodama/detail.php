<?php
require 'session_config.php';
require 'functions.php';

$pdo = new PDO('mysql:host=localhost;dbname=kotodama;charset=utf8', 'kotodama_user', 'kotodama_pass');

$book = null;
$editions = [];
$bookId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if ($bookId) {
    $sql = $pdo->prepare('SELECT * FROM books WHERE book_id = ?');
    $sql->execute([$bookId]);
    $book = $sql->fetch(PDO::FETCH_ASSOC);
}

if ($book) {
    $editionStmt = $pdo->prepare('SELECT publisher, publication_year, publication_month, edition_name FROM book_editions WHERE book_id = ? ORDER BY publication_year DESC, publication_month DESC, book_edition_id DESC');
    $editionStmt->execute([$bookId]);
    $editions = $editionStmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Extract the core series name from a book title
 * This function identifies the main series identifier while removing volume numbers,
 * edition info, and other suffixes
 */
function extractSeriesName($title) {
    $original = $title;
    
    // Normalize full-width characters to half-width for consistent matching
    $title = mb_convert_kana($title, 'as', 'UTF-8');
    
    // Known series patterns - these are specific series identifiers that should match exactly
    $knownSeries = [
        'ITパスポート' => 'ITパスポート',
        'IT パスポート' => 'ITパスポート',
        '基本情報技術者' => '基本情報技術者',
        '応用情報技術者' => '応用情報技術者',
        '情報セキュリティマネジメント' => '情報セキュリティマネジメント',
        'TOEIC' => 'TOEIC',
        'TOEFL' => 'TOEFL',
        '英検' => '英検',
        '漢検' => '漢検',
        '簿記' => '簿記',
        'FP' => 'FP',
        '宅建' => '宅建',
        '行政書士' => '行政書士',
        '社労士' => '社労士',
        '公務員' => '公務員',
    ];
    
    // Check if title contains a known series identifier
    foreach ($knownSeries as $pattern => $seriesName) {
        if (mb_strpos($title, $pattern) !== false || mb_strpos($original, $pattern) !== false) {
            return $seriesName;
        }
    }
    
    // For manga/novels: Remove volume indicators and extract base title
    // Pattern: Remove Vol.X, 第X巻, X巻, (上)(下), 前編/後編, etc.
    $patterns = [
        '/\s*[\(（].*?[\)）]\s*$/u',           // Remove parenthetical suffixes
        '/\s*Vol\.?\s*\d+.*$/ui',               // Vol.1, Vol 2, etc.
        '/\s*第?\d+巻.*$/u',                    // 第1巻, 1巻, etc.
        '/\s*第\d+話.*$/u',                     // 第1話, etc.
        '/\s*[上下]巻?$/u',                     // 上, 下, 上巻, 下巻
        '/\s*[前後]編$/u',                      // 前編, 後編
        '/\s*完結編$/u',                        // 完結編
        '/\s*新装版$/u',                        // 新装版
        '/\s*文庫版$/u',                        // 文庫版
        '/\s*完全版$/u',                        // 完全版
        '/\s*特装版$/u',                        // 特装版
        '/\s*限定版$/u',                        // 限定版
        '/\s*\d+$/u',                           // Trailing numbers
        '/\s*令和\d+.*年.*$/u',                 // 令和X年版
        '/\s*\d{4}年.*$/u',                     // 2024年版
        '/\s*[\-ー]\s*.*$/u',                   // Everything after dash (often subtitles)
    ];
    
    $seriesName = $original;
    foreach ($patterns as $pattern) {
        $seriesName = preg_replace($pattern, '', $seriesName);
    }
    
    // Trim and return
    $seriesName = trim($seriesName);
    
    // If we stripped too much, return original without just volume numbers
    if (mb_strlen($seriesName) < 2) {
        $seriesName = preg_replace('/\s*Vol\.?\s*\d+.*$/ui', '', $original);
        $seriesName = preg_replace('/\s*第?\d+巻.*$/u', '', $seriesName);
        $seriesName = trim($seriesName);
    }
    
    return $seriesName;
}

/**
 * Check if two books belong to the same series
 */
function isSameSeries($title1, $title2) {
    $series1 = extractSeriesName($title1);
    $series2 = extractSeriesName($title2);
    
    // Exact match after extraction
    if ($series1 === $series2) {
        return true;
    }
    
    // Normalize and compare
    $norm1 = mb_convert_kana($series1, 'as', 'UTF-8');
    $norm2 = mb_convert_kana($series2, 'as', 'UTF-8');
    
    if ($norm1 === $norm2) {
        return true;
    }
    
    // One contains the other completely (for cases like "鬼滅の刃" and "鬼滅の刃 外伝")
    if (mb_strlen($series1) > 3 && mb_strlen($series2) > 3) {
        if (mb_strpos($series1, $series2) === 0 || mb_strpos($series2, $series1) === 0) {
            return true;
        }
    }
    
    return false;
}

$otherVersions = [];
if ($book) {
    // Get the series name for the current book
    $currentSeriesName = extractSeriesName($book['title']);
    
    // First, try to find books with similar titles in the same category
    $versionSql = $pdo->prepare('
        SELECT b.book_id, b.title, b.author, b.price, b.cover_image_url, b.category,
               be.publication_year, be.publication_month, be.edition_name, be.publisher
        FROM books b
        LEFT JOIN book_editions be ON b.book_id = be.book_id
        WHERE b.book_id != ?
        AND b.category = ?
        AND (be.book_edition_id IS NULL OR be.book_edition_id = (
            SELECT MIN(book_edition_id) 
            FROM book_editions 
            WHERE book_id = b.book_id
        ))
        ORDER BY COALESCE(be.publication_year, 9999) ASC, COALESCE(be.publication_month, 99) ASC, b.title ASC
    ');
    $versionSql->execute([$bookId, $book['category']]);
    $candidateBooks = $versionSql->fetchAll(PDO::FETCH_ASSOC);
    
    // Filter candidates to only include books from the same series
    $matchedVersions = [];
    foreach ($candidateBooks as $candidate) {
        if (isSameSeries($book['title'], $candidate['title'])) {
            // Also verify it's by the same author (for manga/novels) or same subject (for study books)
            if ($book['category'] === 'study') {
                // For study books, series name match is sufficient
                $matchedVersions[] = $candidate;
            } else {
                // For manga/novels, also check author
                if ($candidate['author'] === $book['author']) {
                    $matchedVersions[] = $candidate;
                }
            }
        }
    }
    
    // Sort the matched versions appropriately
    if ($book['category'] === 'study') {
        // Sort by publication date (oldest first)
        usort($matchedVersions, function($a, $b) {
            $yearA = (int)($a['publication_year'] ?? 0);
            $yearB = (int)($b['publication_year'] ?? 0);
            if ($yearA !== $yearB) {
                return $yearA - $yearB;
            }
            $monthA = (int)($a['publication_month'] ?? 0);
            $monthB = (int)($b['publication_month'] ?? 0);
            return $monthA - $monthB;
        });
    } else {
        // Sort by volume number for manga/novels
        usort($matchedVersions, function($a, $b) {
            preg_match('/Vol\.?\s*(\d+)|(\d+)\s*巻|第(\d+)巻|第(\d+)話/u', $a['title'], $matchesA);
            preg_match('/Vol\.?\s*(\d+)|(\d+)\s*巻|第(\d+)巻|第(\d+)話/u', $b['title'], $matchesB);
            
            $volA = 0;
            $volB = 0;
            
            for ($i = 1; $i < count($matchesA); $i++) {
                if (!empty($matchesA[$i])) {
                    $volA = (int)$matchesA[$i];
                    break;
                }
            }
            for ($i = 1; $i < count($matchesB); $i++) {
                if (!empty($matchesB[$i])) {
                    $volB = (int)$matchesB[$i];
                    break;
                }
            }
            
            if ($volA > 0 && $volB > 0) {
                return $volA - $volB;
            }
            if ($volA > 0) return -1;
            if ($volB > 0) return 1;
            
            return strcmp($a['title'], $b['title']);
        });
    }
    
    // Remove duplicates (same book_id might appear multiple times due to editions)
    $seen = [];
    $uniqueVersions = [];
    foreach ($matchedVersions as $ver) {
        if (!isset($seen[$ver['book_id']])) {
            $seen[$ver['book_id']] = true;
            $uniqueVersions[] = $ver;
        }
    }
    
    $otherVersions = array_slice($uniqueVersions, 0, 8);
}

// ...existing code for recommendations...
$recommendations = [];
if ($book) {
    $recSql = $pdo->prepare('
        SELECT DISTINCT b.book_id, b.title, b.author, b.price, b.cover_image_url
        FROM books b
        INNER JOIN book_genres bg ON b.book_id = bg.book_id
        WHERE bg.genre_id IN (
            SELECT genre_id FROM book_genres WHERE book_id = ?
        )
        AND b.book_id != ?
        ORDER BY RAND()
        LIMIT 8
    ');
    $recSql->execute([$bookId, $bookId]);
    $recommendations = $recSql->fetchAll(PDO::FETCH_ASSOC);
}

$exploreMore = [];
if ($book) {
    $exploreSql = $pdo->prepare('
        SELECT DISTINCT b.book_id, b.title, b.author, b.price, b.cover_image_url
        FROM books b
        INNER JOIN book_genres bg ON b.book_id = bg.book_id
        WHERE bg.genre_id NOT IN (
            SELECT genre_id FROM book_genres WHERE book_id = ?
        )
        AND b.book_id != ?
        ORDER BY RAND()
        LIMIT 8
    ');
    $exploreSql->execute([$bookId, $bookId]);
    $exploreMore = $exploreSql->fetchAll(PDO::FETCH_ASSOC);
}

$reviews = [];
$avgRating = 0;
$totalReviews = 0;
$ratingDistribution = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
$canWriteReview = false;
$reviewButtonMessage = '';

if ($book) {
    $reviewSql = $pdo->prepare('
        SELECT r.*, u.user_name, u.user_id
        FROM reviews r
        INNER JOIN users u ON r.user_id = u.user_id
        WHERE r.book_id = ? AND r.is_public = 1
        ORDER BY r.created_at DESC
    ');
    $reviewSql->execute([$bookId]);
    $reviews = $reviewSql->fetchAll(PDO::FETCH_ASSOC);
    
    $totalReviews = count($reviews);
    if ($totalReviews > 0) {
        $sumRating = 0;
        foreach ($reviews as $review) {
            $rating = (int)$review['rating'];
            $sumRating += $rating;
            if ($rating >= 1 && $rating <= 5) {
                $ratingDistribution[$rating]++;
            }
        }
        $avgRating = round($sumRating / $totalReviews, 1);
    }
    
    if (isset($_SESSION['user_id'])) {
        $checkEligibility = $pdo->prepare('
            SELECT rl.status, rl.finished_date
            FROM reading_logs rl
            INNER JOIN order_items oi ON rl.order_item_id = oi.order_item_id
            WHERE rl.user_id = ? AND rl.book_id = ? AND rl.status = "Finished"
            LIMIT 1
        ');
        $checkEligibility->execute([$_SESSION['user_id'], $bookId]);
        $eligibility = $checkEligibility->fetch(PDO::FETCH_ASSOC);
        
        if ($eligibility) {
            $checkExistingReview = $pdo->prepare('
                SELECT review_id FROM reviews WHERE user_id = ? AND book_id = ?
            ');
            $checkExistingReview->execute([$_SESSION['user_id'], $bookId]);
            $existingReview = $checkExistingReview->fetch(PDO::FETCH_ASSOC);
            
            if ($existingReview) {
                $reviewButtonMessage = 'レビュー済み';
            } else {
                $canWriteReview = true;
                $reviewButtonMessage = 'レビューを書く';
            }
        } else {
            $reviewButtonMessage = 'レビューを書くには、この本を購入して読了する必要があります';
        }
    } else {
        $reviewButtonMessage = 'レビューを書く（ログインが必要です）';
    }
}

function formatImagePath($path)
{
    $path = (string)$path;
    $path = str_replace('http://localhost/php/kotodama/', '', $path);
    if ($path === '' || !file_exists(__DIR__ . '/' . $path)) {
        $path = 'images/placeholder.png';
    }
    return htmlspecialchars($path, ENT_QUOTES, 'UTF-8');
}

function h($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function formatEditionPeriod($year, $month)
{
    $year = (int)$year;
    $month = (int)$month;
    if (!$year && !$month) {
        return '発売年情報なし';
    }
    $label = $year ? $year . '年' : '';
    if ($month) {
        $label .= $month . '月';
    }
    return $label !== '' ? $label : '発売年情報なし';
}
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>詳細</title>
    <link rel="icon" href="images/logo.png" type="image/png">
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/detail.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
<?php require '_header.php'; ?>
<div class="container">
    <main class="main-content">
        <?php if ($book): ?>
            <div class="detail-card">
                <div class="detail-media">
                    <img src="<?php echo ($book['cover_image_url']); ?>" alt="<?php echo h($book['title']); ?>" class="book-cover large">
                </div>
                <div class="detail-info">
                    <h1><?php echo h($book['title']); ?></h1>
                    <?php if (!empty($editions)): ?>
                        <section class="edition-section">
                            <div class="edition-header">
                                <p class="detail-label">発売年次：</p>
                                <p>最新リリースから順番に表示しています。</p>
                            </div>
                            <ul class="edition-list">
                                <?php foreach ($editions as $edition): ?>
                                    <li>
                                        <span class="edition-period"><?php echo h(formatEditionPeriod($edition['publication_year'] ?? null, $edition['publication_month'] ?? null)); ?></span>
                                        <span class="edition-name"><?php echo h($edition['edition_name'] ?? ''); ?></span>
                                        <span class="edition-publisher"><?php echo h($edition['publisher'] ?? ''); ?></span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </section>
                    <?php endif; ?>
                    <p class="author">著者：<?php echo h($book['author']); ?></p>
                    <p class="synopsis">あらすじ：<?php echo nl2br(h($book['synopsis'])); ?></p>
                    <p class="price">価格：￥<?php echo number_format((int)$book['price']); ?></p>
                    <form action="cart-insert.php?action=add" method="post" class="add-to-cart-form detail">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="book_id" value="<?php echo (int)$book['book_id']; ?>">
                        <label for="qty-select" class="qty-label">数量</label>
                        <select id="qty-select" name="quantity" class="qty-select">
                            <?php for ($i = 1; $i <= 10; $i++): ?>
                                <option value="<?php echo $i; ?>"><?php echo $i; ?></option>
                            <?php endfor; ?>
                        </select>
                        <button type="submit" class="add-to-cart-btn">カートに追加</button>
                    </form>
                    <div class="detail-links">
                        <a href="favorite-insert.php?id=<?php echo (int)$book['book_id']; ?>&token=<?php echo urlencode(csrf_token()); ?>">お気に入りに追加</a>
                        <a href="_index.php">一覧へ戻る</a>
                    </div>
                </div>
            </div>

            <?php if (!empty($otherVersions)): ?>
            <section class="recommendations">
                <div class="rec-header">
                    <h2>この本の別シリーズ</h2>
                    <p class="rec-subtitle"><?php echo h(extractSeriesName($book['title'])); ?>の他のエディション</p>
                </div>
                <div class="rec-wrapper">
                    <button class="rec-arrow rec-prev" data-target="rec-track-versions" aria-label="前へ"><i class="fas fa-chevron-left"></i></button>
                    <div class="rec-carousel">
                        <div class="rec-track" id="rec-track-versions">
                            <?php foreach ($otherVersions as $ver): ?>
                                <div class="rec-card">
                                    <a href="detail.php?id=<?php echo (int)$ver['book_id']; ?>">
                                        <img src="<?php echo ($ver['cover_image_url']); ?>" alt="<?php echo h($ver['title']); ?>">
                                    </a>
                                    <div class="rec-info">
                                        <p class="rec-title"><?php echo h($ver['title']); ?></p>
                                        <?php if (!empty($ver['edition_name'])): ?>
                                            <p class="rec-edition"><?php echo h($ver['edition_name']); ?></p>
                                        <?php endif; ?>
                                        <?php if (!empty($ver['publication_year'])): ?>
                                            <p class="rec-year"><?php echo h($ver['publication_year']); ?>年発売</p>
                                        <?php endif; ?>
                                        <p class="rec-price">￥<?php echo number_format((int)$ver['price']); ?></p>
                                        <form action="cart-insert.php?action=add" method="post" class="rec-cart-form">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="book_id" value="<?php echo (int)$ver['book_id']; ?>">
                                            <input type="hidden" name="quantity" value="1">
                                            <button type="submit" class="add-to-cart-btn rec-cart-btn">カートに追加</button>
                                        </form>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <button class="rec-arrow rec-next" data-target="rec-track-versions" aria-label="次へ"><i class="fas fa-chevron-right"></i></button>
                </div>
            </section>
            <?php endif; ?>

            <?php if (!empty($recommendations)): ?>
            <section class="recommendations">
                <div class="rec-header">
                    <h2>同じジャンルの本</h2>
                    <p class="rec-subtitle">同じジャンルの本をピックアップしました</p>
                </div>
                <div class="rec-wrapper">
                    <button class="rec-arrow rec-prev" data-target="rec-track-1" aria-label="前へ"><i class="fas fa-chevron-left"></i></button>
                    <div class="rec-carousel">
                        <div class="rec-track" id="rec-track-1">
                            <?php foreach ($recommendations as $rec): ?>
                                <div class="rec-card">
                                    <a href="detail.php?id=<?php echo (int)$rec['book_id']; ?>">
                                        <img src="<?php echo ($rec['cover_image_url']); ?>" alt="<?php echo h($rec['title']); ?>">
                                    </a>
                                    <div class="rec-info">
                                        <p class="rec-title"><?php echo h($rec['title']); ?></p>
                                        <p class="rec-author"><?php echo h($rec['author']); ?></p>
                                        <p class="rec-price">￥<?php echo number_format((int)$rec['price']); ?></p>
                                        <form action="cart-insert.php?action=add" method="post" class="rec-cart-form">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="book_id" value="<?php echo (int)$rec['book_id']; ?>">
                                            <input type="hidden" name="quantity" value="1">
                                            <button type="submit" class="add-to-cart-btn rec-cart-btn">カートに追加</button>
                                        </form>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <button class="rec-arrow rec-next" data-target="rec-track-1" aria-label="次へ"><i class="fas fa-chevron-right"></i></button>
                </div>
            </section>
            <?php endif; ?>

            <?php if (!empty($exploreMore)): ?>
            <section class="recommendations explore-section">
                <div class="rec-header">
                    <h2>他のジャンルも見てみる</h2>
                    <p class="rec-subtitle">新しい発見があるかもしれません</p>
                </div>
                <div class="rec-wrapper">
                    <button class="rec-arrow rec-prev" data-target="rec-track-2" aria-label="前へ"><i class="fas fa-chevron-left"></i></button>
                    <div class="rec-carousel">
                        <div class="rec-track" id="rec-track-2">
                            <?php foreach ($exploreMore as $exp): ?>
                                <div class="rec-card">
                                    <a href="detail.php?id=<?php echo (int)$exp['book_id']; ?>">
                                        <img src="<?php echo ($exp['cover_image_url']); ?>" alt="<?php echo h($exp['title']); ?>">
                                    </a>
                                    <div class="rec-info">
                                        <p class="rec-title"><?php echo h($exp['title']); ?></p>
                                        <p class="rec-author"><?php echo h($exp['author']); ?></p>
                                        <p class="rec-price">￥<?php echo number_format((int)$exp['price']); ?></p>
                                        <form action="cart-insert.php?action=add" method="post" class="rec-cart-form">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="book_id" value="<?php echo (int)$exp['book_id']; ?>">
                                            <input type="hidden" name="quantity" value="1">
                                            <button type="submit" class="add-to-cart-btn rec-cart-btn">カートに追加</button>
                                        </form>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <button class="rec-arrow rec-next" data-target="rec-track-2" aria-label="次へ"><i class="fas fa-chevron-right"></i></button>
                </div>
            </section>
            <?php endif; ?>

            <section class="customer-reviews">
                <div class="reviews-header">
                    <h2>カスタマーレビュー</h2>
                </div>
                
                <?php if ($totalReviews > 0): ?>
                <div class="rating-summary">
                    <div class="rating-overview">
                        <div class="avg-rating">
                            <span class="rating-number"><?php echo number_format($avgRating, 1); ?></span>
                            <div class="stars">
                                <?php
                                $fullStars = floor($avgRating);
                                $hasHalfStar = ($avgRating - $fullStars) >= 0.5;
                                for ($i = 1; $i <= 5; $i++) {
                                    if ($i <= $fullStars) {
                                        echo '<i class="fas fa-star"></i>';
                                    } elseif ($i == $fullStars + 1 && $hasHalfStar) {
                                        echo '<i class="fas fa-star-half-alt"></i>';
                                    } else {
                                        echo '<i class="far fa-star"></i>';
                                    }
                                }
                                ?>
                            </div>
                            <div class="total-reviews"><?php echo $totalReviews; ?>件のレビュー</div>
                        </div>
                    </div>
                    
                    <div class="rating-breakdown">
                        <?php for ($star = 5; $star >= 1; $star--): ?>
                        <?php
                        $count = $ratingDistribution[$star];
                        $percentage = $totalReviews > 0 ? ($count / $totalReviews) * 100 : 0;
                        ?>
                        <div class="rating-row">
                            <span class="star-label"><?php echo $star; ?>星</span>
                            <div class="bar-container">
                                <div class="bar-fill" style="width: <?php echo $percentage; ?>%"></div>
                            </div>
                            <span class="percentage"><?php echo round($percentage); ?>%</span>
                        </div>
                        <?php endfor; ?>
                    </div>
                    
                </div>
                
                <div class="reviews-list">
                    <h3 class="reviews-list-title">トップレビュー</h3>
                    <?php foreach ($reviews as $review): ?>
                    <div class="review-card">
                        <div class="review-header">
                            <div class="reviewer-info">
                                <div class="reviewer-avatar" style="background: #e1bee7; color: #6a1b9a; font-weight: bold; font-size: 1.2rem; display: flex; align-items: center; justify-content: center; width: 40px; height: 40px; border-radius: 50%;">
                                    <?php echo mb_substr(htmlspecialchars($review['user_name']), 0, 1, 'UTF-8'); ?>
                                </div>
                                <div class="reviewer-details">
                                    <span class="reviewer-name"><?php echo htmlspecialchars($review['user_name']); ?></span>
                                </div>
                            </div>
                        </div>
                        <div class="review-rating">
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                <i class="<?php echo $i <= $review['rating'] ? 'fas' : 'far'; ?> fa-star"></i>
                            <?php endfor; ?>
                            <span class="review-date"><?php echo date('Y年n月j日', strtotime($review['created_at'])); ?></span>
                        </div>
                        <div class="review-content">
                            <p><?php echo nl2br(htmlspecialchars($review['comment'])); ?></p>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                
                <?php else: ?>
                <div class="no-reviews">
                    <p>この本のレビューはまだありません。</p>
                </div>
                <?php endif; ?>
            </section>

        <?php else: ?>
            <div class="detail-empty">
                <p>該当する商品が見つかりませんでした。</p>
                <a href="_index.php" class="btn btn-primary">商品一覧に戻る</a>
            </div>
        <?php endif; ?>
    </main>
</div>

<script src="javascript/detail.js"></script>
<?php require 'footer.php'; ?>
</body>
</html>