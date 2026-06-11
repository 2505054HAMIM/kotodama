<?php
require 'session_config.php';

if (!isset($_SESSION['user']['id'])) {
    header('Location: login-input.php');
    exit;
}

$user_id = $_SESSION['user']['id'];
$user = [
    'user_id' => $user_id,
    'name' => $_SESSION['user']['name'] ?? 'ユーザー',
];

try {
    $pdo = new PDO('mysql:host=localhost;dbname=kotodama;charset=utf8', 'kotodama_user', 'kotodama_pass');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die('Database connection error');
}

$stmt_balance = $pdo->prepare("SELECT SUM(point_change) as total FROM point_history WHERE user_id = :id");
$stmt_balance->execute([':id' => $user_id]);
$balance_result = $stmt_balance->fetch(PDO::FETCH_ASSOC);
$current_points = $balance_result['total'] ?? 0;

$updateStmt = $pdo->prepare("
    UPDATE orders 
    SET status = 'Completed' 
    WHERE buyer_id = ? 
    AND status IN ('Preparing Shipment', 'Shipped', 'Pending Payment') 
    AND (
        (expected_delivery_date IS NOT NULL AND expected_delivery_date <= CURDATE())
        OR
        (expected_delivery_date IS NULL AND DATE_ADD(order_date, INTERVAL 4 DAY) <= CURDATE())
    )
");
$updateStmt->execute([$user['user_id']]);

$stmt = $pdo->prepare("
    SELECT 
        o.order_id,
        o.order_date,
        o.total_amount,
        o.shipping_fee,
        o.shipping_method,
        o.expected_delivery_date,
        o.status,
        oi.order_item_id,
        oi.book_id,
        oi.price_at_purchase,
        oi.quantity,
        b.title,
        b.author,
        b.cover_image_url,
        b.category,
        r.review_id,
        r.rating,
        r.is_public,
        rl.status as reading_status
    FROM orders o
    JOIN order_items oi ON o.order_id = oi.order_id
    JOIN books b ON oi.book_id = b.book_id
    LEFT JOIN reviews r ON oi.order_item_id = r.order_item_id AND r.user_id = ?
    LEFT JOIN reading_logs rl ON oi.order_item_id = rl.order_item_id AND rl.user_id = ?
    WHERE o.buyer_id = ?
    ORDER BY o.order_date DESC, o.order_id DESC
");
$stmt->execute([$user['user_id'], $user['user_id'], $user['user_id']]);
$results = $stmt->fetchAll(PDO::FETCH_ASSOC);

$orders = [];
foreach ($results as $row) {
    $orderId = $row['order_id'];
    if (!isset($orders[$orderId])) {
        $orders[$orderId] = [
            'order_id' => $row['order_id'],
            'order_date' => $row['order_date'],
            'total_amount' => $row['total_amount'],
            'shipping_fee' => $row['shipping_fee'] ?? 0,
            'shipping_method' => $row['shipping_method'] ?? 'standard',
            'expected_delivery_date' => $row['expected_delivery_date'],
            'status' => $row['status'],
            'items' => []
        ];
    }
    $orders[$orderId]['items'][] = [
        'order_item_id' => $row['order_item_id'],
        'book_id' => $row['book_id'],
        'title' => $row['title'],
        'author' => $row['author'],
        'cover_image_url' => $row['cover_image_url'],
        'category' => $row['category'],
        'price' => $row['price_at_purchase'],
        'quantity' => $row['quantity'],
        'review_id' => $row['review_id'],
        'rating' => $row['rating'],
        'is_public' => $row['is_public'],
        'reading_status' => $row['reading_status']
    ];
}

function getStatusBadgeClass($status)
{
    switch ($status) {
        case 'Completed':
            return 'status-completed';
        case 'Shipped':
            return 'status-shipped';
        case 'Preparing Shipment':
            return 'status-completed'; 
        case 'Pending Payment':
            return 'status-pending';
        case 'Cancelled':
            return 'status-cancelled';
        default:
            return 'status-default';
    }
}

function getStatusLabel($status)
{
    switch ($status) {
        case 'Completed':
            return '配送完了';
        case 'Shipped':
            return '発送済み';
        case 'Preparing Shipment':
            return '支払い済み';
        case 'Pending Payment':
            return '支払い待ち';
        case 'Cancelled':
            return 'キャンセル';
        default:
            return $status;
    }
}

function getReadingStatusIcon($status, $orderStatus = 'Completed')
{
    if ($orderStatus !== 'Completed') {
        return '<i class="fas fa-truck" style="color: #f57c00;"></i> 配送待ち';
    }

    switch ($status) {
        case 'Finished':
            return '<i class="fas fa-check-circle" style="color: #4CAF50;"></i> 読了';
        case 'Reading':
            return '<i class="fas fa-book-open" style="color: #2196F3;"></i> 読書中';
        case 'Want to Read':
            return '<i class="fas fa-bookmark" style="color: #FF9800;"></i> 読みたい';
        default:
            return '<i class="fas fa-minus-circle" style="color: #999;"></i> 未設定';
    }
}
function imagePath($path)
{
    $path = (string) $path;
    $cleanPath = str_replace('http://localhost/php/kotodama/', '', $path);
    if ($cleanPath === '' || !file_exists(__DIR__ . '/' . $cleanPath)) {
        $cleanPath = 'images/placeholder.png';
    }
    return htmlspecialchars($cleanPath, ENT_QUOTES, 'UTF-8');
}

function h($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="ja">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>購入履歴</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="css/purchase_history.css">
</head>

<body>

    <?php require '_header.php'; ?>

    <div class="history-container">

        <a href="myaccount.php" class="back-link">
            <i class="fas fa-arrow-left"></i> マイページに戻る
        </a>

        <div class="history-hero">
            <p class="hero-eyebrow">PURCHASE HISTORY</p>
            <h1>購入履歴</h1>
            <p class="hero-lede">過去のご注文内容を確認できます。レビューを書いてポイントをゲットしましょう！</p>
            <div class="hero-stats">
                <span><strong><?= count($orders) ?></strong> 件の注文</span>
                <span><strong><?= array_sum(array_map(fn($o) => count($o['items']), $orders)) ?></strong> 冊を購入</span>
                <span><strong><?= number_format($current_points) ?></strong> ポイント保有</span>
            </div>
            <div class="hero-cta">
                <a href="_index.php" class="cta-btn">
                    <i class="fas fa-book"></i> 本を探す
                </a>
                <a href="myaccount.php" class="ghost-btn">マイページへ →</a>
            </div>
        </div>

        <div class="point-info">
            <i class="fas fa-lightbulb"></i>
            <div class="point-info-text">
                <strong>レビューを書いてポイントをゲット！</strong>
                <small>公開レビュー: +5pt ／ 非公開レビュー: +1pt ／ 非公開→公開に変更: +4pt（200文字以上必須）</small>
            </div>
        </div>

        <div class="filter-tabs">
            <button class="filter-tab active" data-filter="all">
                <i class="fas fa-list"></i> すべて
            </button>
            <button class="filter-tab" data-filter="Completed">
                <i class="fas fa-check-circle"></i> 配送完了
            </button>
            <button class="filter-tab" data-filter="Shipped">
                <i class="fas fa-truck"></i> 発送済み
            </button>
            <button class="filter-tab" data-filter="Preparing Shipment">
                <i class="fas fa-credit-card"></i> 支払い済み
            </button>
            <button class="filter-tab" data-filter="Pending Payment">
                <i class="fas fa-clock"></i> 支払い待ち
            </button>
        </div>

        <?php if (empty($orders)): ?>
            <div class="empty-state">
                <i class="fas fa-shopping-cart"></i>
                <h2>まだ注文履歴がありません</h2>
                <p>お気に入りの本を見つけて、最初のお買い物をしましょう！</p>
                <a href="_index.php" class="cta-btn">
                    <i class="fas fa-book"></i> 本を探す
                </a>
            </div>
        <?php else: ?>
            <?php foreach ($orders as $order): ?>
                <div class="order-card" data-status="<?= h($order['status']) ?>">
                    <div class="order-header">
                        <div class="order-info">
                            <span class="order-number">注文 #<?= h($order['order_id']) ?></span>
                            <span class="order-date">
                                <i class="fas fa-calendar-alt"></i>
                                <?= date('Y年n月j日 H:i', strtotime($order['order_date'])) ?>
                            </span>
                        </div>
                        <span class="status-badge <?= getStatusBadgeClass($order['status']) ?>">
                            <?php
                            $statusIcon = match ($order['status']) {
                                'Completed' => 'fa-check-circle',
                                'Shipped' => 'fa-truck',
                                'Preparing Shipment' => 'fa-box',
                                'Pending Payment' => 'fa-clock',
                                'Cancelled' => 'fa-times-circle',
                                default => 'fa-info-circle'
                            };
                            ?>
                            <i class="fas <?= $statusIcon ?>"></i>
                            <?= getStatusLabel($order['status']) ?>
                        </span>
                    </div>

                    <div class="order-items">
                        <?php foreach ($order['items'] as $item): ?>
                            <div class="order-item">
                                <div class="item-image">
                                    <img src="<?= ($item['cover_image_url']) ?>" alt="<?= h($item['title']) ?>">
                                </div>
                                <div class="item-details">
                                    <a href="detail.php?id=<?= $item['book_id'] ?>" class="item-title">
                                        <?= h($item['title']) ?>
                                    </a>
                                    <p class="item-author"><?= h($item['author']) ?></p>
                                    <div class="item-meta">
                                        <span class="item-price">￥<?= number_format($item['price']) ?></span>
                                        <span class="item-quantity">× <?= $item['quantity'] ?></span>
                                        <span class="reading-status">
                                            <?= getReadingStatusIcon($item['reading_status'], $order['status']) ?>
                                        </span>
                                        <?php if ($item['review_id']): ?>
                                            <span class="review-badge <?= $item['is_public'] ? 'public' : 'private' ?>">
                                                <span class="stars">
                                                    <?= str_repeat('★', $item['rating']) . str_repeat('☆', 5 - $item['rating']) ?>
                                                </span>
                                                <?= $item['is_public'] ? '公開' : '非公開' ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="item-actions">
                                    <?php if ($order['status'] === 'Completed' || $order['status'] === 'Preparing Shipment' || $order['status'] === 'Shipped'): ?>
                                        <?php if ($item['review_id']): ?>
                                            <?php if (!$item['is_public']): ?>
                                                <button class="action-btn btn-review" data-review-id="<?= $item['review_id'] ?>"
                                                    onclick="makePublic(<?= $item['review_id'] ?>)">
                                                    <i class="fas fa-globe"></i> 公開する (+4pt)
                                                </button>
                                            <?php endif; ?>
                                        <?php elseif ($order['status'] === 'Completed'): ?>
                                            <a href="review.php?order_item_id=<?= $item['order_item_id'] ?>&book_id=<?= $item['book_id'] ?>"
                                                class="action-btn btn-review">
                                                <i class="fas fa-pen"></i> レビューを書く
                                            </a>
                                        <?php endif; ?>
                                        <a href="reading_log.php" class="action-btn btn-reading-log">
                                            <i class="fas fa-book-reader"></i> 読書メーター
                                        </a>
                                    <?php endif; ?>
                                    <a href="detail.php?id=<?= $item['book_id'] ?>" class="action-btn btn-reorder">
                                        <i class="fas fa-redo"></i> もう一度購入
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="order-footer">
                        <div class="order-summary">
                            <?php
                            $subtotal = $order['total_amount'] - ($order['shipping_fee'] ?? 0);
                            $shippingLabel = ($order['shipping_method'] ?? 'standard') === 'express' ? 'お急ぎ便' : '通常配送';
                            ?>
                            <div class="summary-row">
                                <span>小計:</span>
                                <span>￥<?= number_format($subtotal) ?></span>
                            </div>
                            <div class="summary-row">
                                <span>配送 (<?= $shippingLabel ?>):</span>
                                <span><?= ($order['shipping_fee'] ?? 0) > 0 ? '￥' . number_format($order['shipping_fee']) : '無料' ?></span>
                            </div>
                            <?php if ($order['expected_delivery_date']): ?>
                                <div class="summary-row delivery-date">
                                    <span><i class="fas fa-truck"></i> お届け予定:</span>
                                    <span><?= date('Y年n月j日', strtotime($order['expected_delivery_date'])) ?></span>
                                </div>
                            <?php endif; ?>
                            <div class="summary-row total">
                                <span>合計:</span>
                                <span>￥<?= number_format($order['total_amount']) ?></span>
                            </div>
                        </div>
                        <div class="footer-actions">
                            <?php if ($order['status'] === 'Pending Payment'): ?>
                                <a href="checkout.php?order_id=<?= $order['order_id'] ?>" class="action-btn btn-review">
                                    <i class="fas fa-credit-card"></i> 支払いを完了
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

    </div>

    <script>
        document.querySelectorAll('.filter-tab').forEach(tab => {
            tab.addEventListener('click', function () {
                document.querySelectorAll('.filter-tab').forEach(t => t.classList.remove('active'));
                this.classList.add('active');

                const filter = this.dataset.filter;

                document.querySelectorAll('.order-card').forEach(card => {
                    if (filter === 'all' || card.dataset.status === filter) {
                        card.style.display = 'block';
                    } else {
                        card.style.display = 'none';
                    }
                });
            });
        });

        function makePublic(reviewId) {
            if (confirm('このレビューを公開しますか？\n公開すると+4ポイント獲得できます。\n※公開後は非公開に戻せません。')) {
                fetch('review.php?action=make_public&review_id=' + reviewId, {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            alert(data.message || 'レビューを公開しました！+4ポイント獲得！');
                            location.reload();
                        } else {
                            alert(data.message || 'エラーが発生しました。');
                        }
                    })
                    .catch((err) => {
                        console.error('Error:', err);
                        alert('通信エラーが発生しました。');
                    });
            }
        }
    </script>

</body>
<?php require 'footer.php'; ?>
</html>