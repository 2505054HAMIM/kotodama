<?php
require 'session_config.php';
require 'functions.php';

try {
    $pdo = new PDO('mysql:host=localhost;dbname=kotodama;charset=utf8', 'kotodama_user', 'kotodama_pass');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die('データベース接続エラー: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
}

if (!isset($_SESSION['user']['id'])) {
    header('Location: login-input.php');
    exit;
}
$user_id = (int)$_SESSION['user']['id'];

// Valid whitelist values
$valid_statuses = ['all', 'unset', 'Want to Read', 'Reading', 'Finished'];
$valid_categories = ['all', 'novel', 'comic', 'study'];
$valid_actions = ['update_status', 'update_memo'];


$stmt = $pdo->prepare('SELECT * FROM users WHERE user_id = ?');
$stmt->execute([$user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=UTF-8');
    
    $action = sanitize_string($_POST['action'] ?? '');
    
    // Validate action against whitelist
    if (!in_array($action, $valid_actions)) {
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
        exit;
    }
    
    if ($action === 'update_status') {
        $order_item_id = validate_int($_POST['order_item_id'] ?? 0, 1);
        $new_status = sanitize_string($_POST['status'] ?? '');
        
        $update_statuses = ['Want to Read', 'Reading', 'Finished'];
        if (!in_array($new_status, $update_statuses) || !$order_item_id) {
            echo json_encode(['success' => false, 'message' => '無効なステータスです']);
            exit;
        }
        
        try {
            $finished_date = ($new_status === 'Finished') ? date('Y-m-d H:i:s') : null;
            
            $stmt = $pdo->prepare('SELECT reading_log_id FROM reading_logs WHERE order_item_id = ? AND user_id = ?');
            $stmt->execute([$order_item_id, $user_id]);
            $existing = $stmt->fetch();
            
            if ($existing) {
                $stmt = $pdo->prepare('UPDATE reading_logs SET status = ?, finished_date = ? WHERE reading_log_id = ?');
                $stmt->execute([$new_status, $finished_date, $existing['reading_log_id']]);
            } else {
                $stmt = $pdo->prepare('SELECT book_id FROM order_items WHERE order_item_id = ?');
                $stmt->execute([$order_item_id]);
                $item = $stmt->fetch();
                
                if ($item) {
                    $stmt = $pdo->prepare('SELECT COALESCE(MAX(reading_log_id), 0) + 1 AS next_id FROM reading_logs');
                    $stmt->execute();
                    $next_id = $stmt->fetch()['next_id'];
                    
                    $stmt = $pdo->prepare('INSERT INTO reading_logs (reading_log_id, user_id, order_item_id, book_id, status, finished_date) VALUES (?, ?, ?, ?, ?, ?)');
                    $stmt->execute([$next_id, $user_id, $order_item_id, $item['book_id'], $new_status, $finished_date]);
                } else {
                    echo json_encode(['success' => false, 'message' => 'order_item not found']);
                    exit;
                }
            }
            
            echo json_encode(['success' => true, 'new_status' => $new_status]);
            exit;
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'message' => 'DB Error: ' . $e->getMessage()]);
            exit;
        }
    }
    
    if ($action === 'update_memo') {
        $order_item_id = validate_int($_POST['order_item_id'] ?? 0, 1);
        $memo = sanitize_text($_POST['memo'] ?? '');
        
        if (!$order_item_id) {
            echo json_encode(['status' => 'error', 'message' => 'Invalid order item']);
            exit;
        }
        
        $stmt = $pdo->prepare('UPDATE reading_logs SET private_memo = ? WHERE order_item_id = ? AND user_id = ?');
        $stmt->execute([$memo, $order_item_id, $user_id]);
        
        echo json_encode(['status' => 'ok']);
        exit;
    }
    
    exit;
}

$statusFilter = validate_whitelist($_GET['status'] ?? 'all', $valid_statuses, 'all');
$categoryFilter = validate_whitelist($_GET['category'] ?? 'all', $valid_categories, 'all');

$sql = "
    SELECT 
        oi.order_item_id,
        oi.book_id,
        o.order_id,
        o.order_date,
        o.status as order_status,
        b.title,
        b.author,
        b.category,
        b.cover_image_url,
        b.synopsis,
        rl.reading_log_id,
        rl.status as reading_status,
        rl.private_memo,
        rl.finished_date,
        r.review_id,
        r.rating,
        r.comment,
        r.is_public
    FROM order_items oi
    JOIN orders o ON oi.order_id = o.order_id
    JOIN books b ON oi.book_id = b.book_id
    LEFT JOIN reading_logs rl ON oi.order_item_id = rl.order_item_id AND rl.user_id = ?
    LEFT JOIN reviews r ON oi.order_item_id = r.order_item_id AND r.user_id = ?
    WHERE o.buyer_id = ? AND o.status IN ('Completed', 'Shipped', 'Preparing Shipment', 'Pending Payment')
";

$params = [$user_id, $user_id, $user_id];

if ($statusFilter !== 'all') {
    if ($statusFilter === 'unset') {
        $sql .= " AND rl.status IS NULL";
    } else {
        $sql .= " AND rl.status = ?";
        $params[] = $statusFilter;
    }
}

if ($categoryFilter !== 'all') {
    $sql .= " AND b.category = ?";
    $params[] = $categoryFilter;
}

$sql .= " ORDER BY o.order_date DESC, oi.order_item_id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$books = $stmt->fetchAll(PDO::FETCH_ASSOC);

$statsStmt = $pdo->prepare("
    SELECT 
        COUNT(DISTINCT oi.order_item_id) as total_books,
        SUM(CASE WHEN rl.status = 'Finished' THEN 1 ELSE 0 END) as finished_count,
        SUM(CASE WHEN rl.status = 'Reading' THEN 1 ELSE 0 END) as reading_count,
        SUM(CASE WHEN rl.status = 'Want to Read' THEN 1 ELSE 0 END) as want_to_read_count,
        SUM(CASE WHEN rl.status IS NULL THEN 1 ELSE 0 END) as unset_count
    FROM order_items oi
    JOIN orders o ON oi.order_id = o.order_id
    LEFT JOIN reading_logs rl ON oi.order_item_id = rl.order_item_id AND rl.user_id = ?
    WHERE o.buyer_id = ? AND o.status IN ('Completed', 'Shipped', 'Preparing Shipment', 'Pending Payment')
");
$statsStmt->execute([$user_id, $user_id]);
$stats = $statsStmt->fetch(PDO::FETCH_ASSOC);

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function imagePath($path) {
    $path = (string)$path;
    $cleanPath = str_replace('http://localhost/php/kotodama/', '', $path);
    if ($cleanPath === '' || !file_exists(__DIR__ . '/' . $cleanPath)) {
        $cleanPath = 'images/placeholder.png';
    }
    return h($cleanPath);
}

function translateCategory($slug) {
    $map = [
        'comic' => '漫画',
        'novel' => '小説',
        'study' => '学習'
    ];
    return $map[$slug] ?? $slug;
}

function getStatusClass($status) {
    switch ($status) {
        case 'Finished': return 'status-finished';
        case 'Reading': return 'status-reading';
        case 'Want to Read': return 'status-want';
        default: return 'status-unset';
    }
}

function getStatusLabel($status) {
    switch ($status) {
        case 'Finished': return '読了';
        case 'Reading': return '読書中';
        case 'Want to Read': return '読みたい';
        default: return '未設定';
    }
}

function getStatusIcon($status) {
    switch ($status) {
        case 'Finished': return 'fa-check-circle';
        case 'Reading': return 'fa-book-open';
        case 'Want to Read': return 'fa-bookmark';
        default: return 'fa-minus-circle';
    }
}

$totalBooks = (int)$stats['total_books'];
$finishedBooks = (int)$stats['finished_count'];
$progressPercent = $totalBooks > 0 ? round(($finishedBooks / $totalBooks) * 100) : 0;
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>読書記録</title>    <link rel="icon" href="images/logo.png" type="image/png">    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/reading_log.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
<?php require '_header.php'; ?>
<div class="container reading-wrapper">
    <main class="main-content reading-content">
        <?php require 'nav.php'; ?>

        <section class="reading-hero">
            <div class="hero-main">
                <p class="hero-eyebrow">READING LOG</p>
                <h1>あなたの読書記録</h1>
                <p class="hero-lede">購入した本の読書進捗を管理しましょう。読了したらステータスを更新して、プライベートなメモを残すこともできます。</p>
                <div class="hero-stats">
                    <span><strong><?= $totalBooks ?></strong> 冊購入</span>
                    <span><strong><?= $finishedBooks ?></strong> 冊読了</span>
                    <span><strong><?= (int)$stats['reading_count'] ?></strong> 冊読書中</span>
                    <span>最終更新：<?= date('Y年n月j日') ?></span>
                </div>
            </div>
            <div class="hero-card">
                <div class="progress-ring-container">
                    <svg class="progress-ring" width="120" height="120">
                        <circle class="progress-ring-bg" cx="60" cy="60" r="52"></circle>
                        <circle class="progress-ring-fill" cx="60" cy="60" r="52" 
                                style="stroke-dasharray: <?= 327 * $progressPercent / 100 ?> 327;"></circle>
                    </svg>
                    <div class="progress-text">
                        <span class="progress-percent"><?= $progressPercent ?>%</span>
                        <span class="progress-label">読了率</span>
                    </div>
                </div>
                <div class="quick-stats">
                    <div class="quick-stat">
                        <i class="fas fa-check-circle" style="color: #4CAF50;"></i>
                        <span>読了: <?= $finishedBooks ?></span>
                    </div>
                    <div class="quick-stat">
                        <i class="fas fa-book-open" style="color: #2196F3;"></i>
                        <span>読書中: <?= (int)$stats['reading_count'] ?></span>
                    </div>
                    <div class="quick-stat">
                        <i class="fas fa-bookmark" style="color: #FF9800;"></i>
                        <span>読みたい: <?= (int)$stats['want_to_read_count'] ?></span>
                    </div>
                    <div class="quick-stat">
                        <i class="fas fa-minus-circle" style="color: #999;"></i>
                        <span>未設定: <?= (int)$stats['unset_count'] ?></span>
                    </div>
                </div>
            </div>
        </section>

        <section class="reading-toolbar">
            <div class="filter-group">
                <label>ステータス:</label>
                <div class="chips">
                    <a href="?status=all&category=<?= h($categoryFilter) ?>" class="chip <?= $statusFilter === 'all' ? 'active' : '' ?>">すべて</a>
                    <a href="?status=Finished&category=<?= h($categoryFilter) ?>" class="chip <?= $statusFilter === 'Finished' ? 'active' : '' ?>"><i class="fas fa-check-circle"></i> 読了</a>
                    <a href="?status=Reading&category=<?= h($categoryFilter) ?>" class="chip <?= $statusFilter === 'Reading' ? 'active' : '' ?>"><i class="fas fa-book-open"></i> 読書中</a>
                    <a href="?status=Want to Read&category=<?= h($categoryFilter) ?>" class="chip <?= $statusFilter === 'Want to Read' ? 'active' : '' ?>"><i class="fas fa-bookmark"></i> 読みたい</a>
                    <a href="?status=unset&category=<?= h($categoryFilter) ?>" class="chip <?= $statusFilter === 'unset' ? 'active' : '' ?>"><i class="fas fa-minus-circle"></i> 未設定</a>
                </div>
            </div>
            <div class="filter-group">
                <label>カテゴリー:</label>
                <div class="chips">
                    <a href="?status=<?= h($statusFilter) ?>&category=all" class="chip <?= $categoryFilter === 'all' ? 'active' : '' ?>">すべて</a>
                    <a href="?status=<?= h($statusFilter) ?>&category=comic" class="chip <?= $categoryFilter === 'comic' ? 'active' : '' ?>">漫画</a>
                    <a href="?status=<?= h($statusFilter) ?>&category=novel" class="chip <?= $categoryFilter === 'novel' ? 'active' : '' ?>">小説</a>
                    <a href="?status=<?= h($statusFilter) ?>&category=study" class="chip <?= $categoryFilter === 'study' ? 'active' : '' ?>">学習</a>
                </div>
            </div>
            <div class="result-count">
                <span><?= count($books) ?> 冊表示中</span>
            </div>
        </section>

        <div class="point-info">
            <i class="fas fa-lightbulb"></i>
            <div class="point-info-text">
                <strong>レビューを書いてポイントをゲット！</strong>
                <small>読了した本にレビューを書くとポイントがもらえます。公開レビュー: +5pt ／ 非公開レビュー: +1pt（200文字以上必須）</small>
            </div>
        </div>

        <section class="reading-list">
            <?php if (empty($books)): ?>
                <div class="empty-state">
                    <i class="fas fa-book"></i>
                    <h2>購入した本がありません</h2>
                    <p>本を購入すると、ここで読書記録を管理できます。</p>
                    <a href="_index.php" class="cta-btn">本を探す</a>
                </div>
            <?php else: ?>
                <?php foreach ($books as $book): ?>
                    <?php 
                    $isDelivered = in_array($book['order_status'], ['Completed', 'Shipped', 'Preparing Shipment', 'Pending Payment']);
                    $displayStatus = $book['reading_status'];
                    $displayStatusClass = getStatusClass($book['reading_status']);
                    $displayStatusIcon = getStatusIcon($book['reading_status']);
                    $displayStatusLabel = getStatusLabel($book['reading_status']);
                    ?>
                    <article class="reading-card" 
                             data-order-item-id="<?= $book['order_item_id'] ?>"
                             data-book-master-id="<?= $book['book_id'] ?>"
                             data-reading-log-id="<?= $book['reading_log_id'] ?? '' ?>"
                             data-status="<?= htmlspecialchars($book['reading_status'] ?? '') ?>">
                        <div class="book-cover">
                            <img src="<?= ($book['cover_image_url']) ?>" alt="<?= h($book['title']) ?>">
                            <span class="category-badge"><?= h(translateCategory($book['category'])) ?></span>
                        </div>
                        <div class="book-info">
                            <div class="book-header">
                                <h3><a href="detail.php?id=<?= $book['book_id'] ?>"><?= h($book['title']) ?></a></h3>
                                <span class="status-badge <?= $displayStatusClass ?>">
                                    <i class="fas <?= $displayStatusIcon ?>"></i>
                                    <?= $displayStatusLabel ?>
                                </span>
                            </div>
                            <div class="book-metadata">
                                <span class="metadata-item">
                                    <i class="fas fa-calendar-alt"></i>
                                    購入日: <strong><?= date('Y年m月d日', strtotime($book['order_date'])) ?></strong>
                                </span>
                                <span class="metadata-item">
                                    <i class="fas fa-user-pen"></i>
                                    著者: <?= h($book['author']) ?>
                                </span>
                            </div>
                            <p class="book-synopsis"><?= h(mb_substr($book['synopsis'] ?? '', 0, 100)) ?>...</p>
                            
                            <div class="reading-controls">
                                <?php if ($isDelivered): ?>
                                    <?php 
                                    $currentStatus = $book['reading_status'];
                                    $canClickWant = ($currentStatus === null || $currentStatus === '');
                                    $canClickReading = ($currentStatus === null || $currentStatus === '' || $currentStatus === 'Want to Read');
                                    $canClickFinished = ($currentStatus === 'Reading');
                                    $isFinished = ($currentStatus === 'Finished');
                                    ?>
                                    <div class="status-buttons">
                                        <button type="button" class="status-btn <?= $currentStatus === 'Want to Read' ? 'active' : '' ?> <?= (!$canClickWant || $isFinished || $currentStatus === 'Reading') ? 'disabled' : '' ?>" 
                                                data-status="Want to Read" title="読みたい"
                                                <?= (!$canClickWant || $isFinished || $currentStatus === 'Reading') ? 'disabled' : '' ?>>
                                            <i class="fas fa-bookmark"></i>
                                        </button>
                                        <button type="button" class="status-btn <?= $currentStatus === 'Reading' ? 'active' : '' ?> <?= (!$canClickReading || $isFinished) ? 'disabled' : '' ?>" 
                                                data-status="Reading" title="読書中"
                                                <?= (!$canClickReading || $isFinished) ? 'disabled' : '' ?>>
                                            <i class="fas fa-book-open"></i>
                                        </button>
                                        <button type="button" class="status-btn <?= $isFinished ? 'active' : '' ?> <?= (!$canClickFinished && !$isFinished) ? 'disabled' : '' ?>" 
                                                data-status="Finished" title="読了"
                                                <?= (!$canClickFinished && !$isFinished) ? 'disabled' : '' ?>>
                                            <i class="fas fa-check-circle"></i>
                                        </button>
                                    </div>
                                <?php else: ?>
                                    <div class="delivery-pending">
                                        <i class="fas fa-truck"></i>
                                        <span>配送待ち - お届け後に読書ステータスを更新できます</span>
                                    </div>
                                <?php endif; ?>
                                
                                <?php if ($book['reading_status'] === 'Finished'): ?>
                                    <span class="finished-date">
                                        <i class="fas fa-calendar-check"></i>
                                        <?= $book['finished_date'] ? date('Y/m/d', strtotime($book['finished_date'])) : '' ?> 読了
                                    </span>
                                <?php endif; ?>
                            </div>
                            
                            <div class="review-section">
                                <?php if ($book['review_id']): ?>
                                    <div class="existing-review">
                                        <div class="review-header">
                                            <div class="stars">
                                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                                    <i class="fas fa-star<?= $i <= $book['rating'] ? '' : '-o' ?>"></i>
                                                <?php endfor; ?>
                                            </div>
                                            <span class="review-visibility <?= $book['is_public'] ? 'public' : 'private' ?>">
                                                <i class="fas <?= $book['is_public'] ? 'fa-globe' : 'fa-lock' ?>"></i>
                                                <?= $book['is_public'] ? '公開' : '非公開' ?>
                                            </span>
                                        </div>
                                        <p class="review-excerpt"><?= h(mb_substr($book['comment'], 0, 150)) ?>...</p>
                                        <?php if (!$book['is_public']): ?>
                                            <a href="review_write.php?order_item_id=<?= $book['order_item_id'] ?>&book_id=<?= $book['book_id'] ?>" class="edit-review-btn">
                                                <i class="fas fa-edit"></i> レビューを編集
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                <?php elseif ($book['reading_status'] === 'Finished'): ?>
                                    <a href="review_write.php?order_item_id=<?= $book['order_item_id'] ?>&book_id=<?= $book['book_id'] ?>" class="write-review-btn">
                                        <i class="fas fa-pen"></i> レビューを書く
                                    </a>
                                <?php else: ?>
                                    <div class="review-locked">
                                        <i class="fas fa-lock"></i>
                                        <span>読了後にレビューを書けます</span>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="memo-section">
                                <?php if (!empty($book['private_memo'])): ?>
                                    <div class="memo-display">
                                        <div class="memo-label-header">
                                            <i class="fas fa-sticky-note"></i> メモ
                                        </div>
                                        <p class="memo-text"><?= h($book['private_memo']) ?></p>
                                        <button type="button" class="edit-memo-link" onclick="openMemoEdit(this)">
                                            <i class="fas fa-edit"></i> 編集
                                        </button>
                                    </div>
                                    <div class="memo-edit-area" style="display:none;">
                                        <textarea data-order-item-id="<?= $book['order_item_id'] ?>" placeholder="この本についてのメモ..."><?= h($book['private_memo'] ?? '') ?></textarea>
                                        <div class="memo-edit-buttons">
                                            <button type="button" class="memo-cancel" onclick="closeMemoEdit(this)">キャンセル</button>
                                            <button type="button" class="memo-save" onclick="saveMemo(this)">保存</button>
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <button type="button" class="add-memo-link" onclick="openMemoEdit(this)">
                                        <i class="fas fa-plus"></i> メモを追加
                                    </button>
                                    <div class="memo-edit-area" style="display:none;">
                                        <textarea data-order-item-id="<?= $book['order_item_id'] ?>" placeholder="この本についてのメモ..."></textarea>
                                        <div class="memo-edit-buttons">
                                            <button type="button" class="memo-cancel" onclick="closeMemoEdit(this)">キャンセル</button>
                                            <button type="button" class="memo-save" onclick="saveMemo(this)">保存</button>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>
    </main>
</div>

<!-- Status Confirmation Modal -->
<div id="statusConfirmModal" class="status-confirm-modal">
    <div class="status-confirm-overlay"></div>
    <div class="status-confirm-dialog">
        <div class="confirm-icon" id="confirmIcon">📚</div>
        <h3 id="confirmTitle">ステータスを変更</h3>
        <p id="confirmMessage">このステータスに変更しますか？</p>
        <div class="confirm-warning">
            <i class="fas fa-exclamation-triangle"></i>
            <span id="confirmWarningText">変更後は前のステータスに戻せません</span>
        </div>
        <div class="confirm-buttons">
            <button type="button" id="confirmCancel" class="confirm-btn cancel">キャンセル</button>
            <button type="button" id="confirmSubmit" class="confirm-btn submit">変更する</button>
        </div>
    </div>
</div>

<script src="javascript/reading_log.js"></script>
<?php require 'footer.php'; ?>
</body>
</html>