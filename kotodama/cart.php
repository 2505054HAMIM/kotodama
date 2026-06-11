<?php
require 'session_config.php';
require 'functions.php';

if (!isset($_SESSION['user'])) {
    header('Location: login-input.php'); 
    exit;
}

$userId = (int)($_SESSION['user']['id'] ?? 0);

try {
    $pdo = new PDO('mysql:host=localhost;dbname=kotodama;charset=utf8', 'kotodama_user', 'kotodama_pass', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    die('データベース接続エラー: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
}

$action = $_GET['action'] ?? ($_POST['action'] ?? '');

// Validate action against whitelist
$valid_actions = ['remove', 'clear', 'update', ''];
$action = validate_whitelist($action, $valid_actions, '');

// CSRF validation for state-changing actions
if ($action === 'remove' && isset($_GET['id']) && isset($_GET['token'])) {
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $_GET['token'] ?? '')) {
        header('Location: cart.php?error=csrf');
        exit;
    }
    $bookId = (int)$_GET['id'];
    try {
        $stmt = $pdo->prepare('DELETE FROM cart WHERE user_id = ? AND book_id = ?');
        $stmt->execute([$userId, $bookId]);
    } catch (Exception $e) {
        error_log('Cart remove error: ' . $e->getMessage());
    }
    header('Location: cart.php');
    exit;
}

if ($action === 'clear' && isset($_GET['token'])) {
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $_GET['token'] ?? '')) {
        header('Location: cart.php?error=csrf');
        exit;
    }
    try {
        $stmt = $pdo->prepare('DELETE FROM cart WHERE user_id = ?');
        $stmt->execute([$userId]);
    } catch (Exception $e) {
        error_log('Cart clear error: ' . $e->getMessage());
    }
    header('Location: cart.php');
    exit;
}

if ($action === 'update' && !empty($_POST['qty'])) {
    if (!csrf_validate()) {
        if (isset($_POST['ajax'])) {
            header('Content-Type: application/json');
            echo json_encode(['status' => 'error', 'message' => 'CSRF validation failed']);
            exit;
        }
        header('Location: cart.php?error=csrf');
        exit;
    }
    try {
        foreach ($_POST['qty'] as $id => $qty) {
            $bookId = (int)$id;
            $qty = (int)$qty;
            if ($qty > 0) {
                $stmt = $pdo->prepare('UPDATE cart SET quantity = ?, updated_at = CURRENT_TIMESTAMP WHERE user_id = ? AND book_id = ?');
                $stmt->execute([$qty, $userId, $bookId]);
            } else {
                $stmt = $pdo->prepare('DELETE FROM cart WHERE user_id = ? AND book_id = ?');
                $stmt->execute([$userId, $bookId]);
            }
        }
    } catch (Exception $e) {
        error_log('Cart update error: ' . $e->getMessage());
    }
    if (isset($_POST['ajax'])) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'ok']);
        exit;
    }
    header('Location: cart.php');
    exit;
}

$cart = [];
try {
    $stmt = $pdo->prepare('
        SELECT c.book_id, c.quantity, b.title, b.price, b.cover_image_url
        FROM cart c
        JOIN books b ON c.book_id = b.book_id
        WHERE c.user_id = ?
        ORDER BY c.created_at DESC
    ');
    $stmt->execute([$userId]);
    $cartItems = $stmt->fetchAll();
    
    foreach ($cartItems as $item) {
        $cart[$item['book_id']] = [
            'name' => $item['title'],
            'price' => (int)$item['price'],
            'image' => $item['cover_image_url'],
            'count' => (int)$item['quantity'],
        ];
    }
} catch (Exception $e) {
    error_log('Cart query error: ' . $e->getMessage());
    $cart = [];
}

$total_price = 0;
$total_count = 0;
$cart_book_ids = [];

foreach ($cart as $id => $item) {
    $total_price += ($item['price'] * $item['count']);
    $total_count += $item['count'];
    $cart_book_ids[] = $id;
}

$shipping_cost = ($total_price >= 2000 || $total_price == 0) ? 0 : 500;
$final_total = $total_price + $shipping_cost;

$recommendations = [];
$current_cart_key = md5(json_encode($cart_book_ids));

if (isset($_SESSION['recommendations_cache']) && isset($_SESSION['recommendations_cache_key']) && $_SESSION['recommendations_cache_key'] === $current_cart_key) {
    $recommendations = $_SESSION['recommendations_cache'];
}

if (!empty($cart_book_ids) && empty($recommendations)) {
    try {
        $in_placeholders = implode(',', array_fill(0, count($cart_book_ids), '?'));
        
        $sql_genres = "SELECT DISTINCT genre_id FROM book_genres WHERE book_id IN ($in_placeholders)";
        $stmt = $pdo->prepare($sql_genres);
        $stmt->execute($cart_book_ids);
        $genre_ids = $stmt->fetchAll(PDO::FETCH_COLUMN);

        if (!empty($genre_ids)) {
            $genre_placeholders = implode(',', array_fill(0, count($genre_ids), '?'));
            $exclude_placeholders = implode(',', array_fill(0, count($cart_book_ids), '?'));

            $sql_rec = "SELECT b.* FROM books b
                        JOIN book_genres bg ON b.book_id = bg.book_id
                        WHERE bg.genre_id IN ($genre_placeholders)
                        AND b.book_id NOT IN ($exclude_placeholders)
                        GROUP BY b.book_id
                        ORDER BY RAND() LIMIT 4";

            $params = array_merge($genre_ids, $cart_book_ids);
            
            $stmt_rec = $pdo->prepare($sql_rec);
            $stmt_rec->execute($params);
            $recommendations = $stmt_rec->fetchAll();

            $_SESSION['recommendations_cache'] = $recommendations;
            $_SESSION['recommendations_cache_key'] = $current_cart_key;
        }
    } catch (Exception $e) {
        error_log('Recommendations query error: ' . $e->getMessage());
    }
}

if (empty($recommendations)) {
    $sql_fallback = "SELECT * FROM books ";
    if (!empty($cart_book_ids)) {
        $exclude = implode(',', array_fill(0, count($cart_book_ids), '?'));
        $sql_fallback .= "WHERE book_id NOT IN ($exclude) ";
    }
    $sql_fallback .= "ORDER BY RAND() LIMIT 4";
    
    try {
        $stmt_fallback = $pdo->prepare($sql_fallback);
        $stmt_fallback->execute($cart_book_ids); 
        $recommendations = $stmt_fallback->fetchAll();

        $_SESSION['recommendations_cache'] = $recommendations;
        $_SESSION['recommendations_cache_key'] = $current_cart_key;
    } catch(Exception $e) {
        error_log('Fallback recommendations error: ' . $e->getMessage());
    }
}

require '_header.php';
?>
<!doctype html>
<html lang="ja">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>カート</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/cart.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>

<?php if (empty($cart)): ?>
    <div style="max-width: 600px; margin: 80px auto; text-align: center; padding: 60px; background: #fff; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05);">
        <i class="fas fa-shopping-basket" style="font-size: 4rem; color: #eee; margin-bottom: 25px;"></i>
        <h2 style="color: #444; margin-bottom: 10px;">カートは空です</h2>
        <p style="color: #777; margin-bottom: 30px;">新しい物語を探しに行きましょう</p>
        <a href="_index.php" class="btn-checkout" style="max-width: 240px; margin: 0 auto; background:#555;">トップページへ戻る</a>
    </div>
<?php else: ?>

<div class="cart-hero">
    <p class="cart-eyebrow">CART</p>
    <h1>カート<span style="font-size:1rem; color:#777; font-weight:normal;">(<?php echo $total_count; ?>点)</span></h1>
</div>

<div class="cart-container">
    
    <div class="cart-main">

        <form method="post" action="cart.php?action=update">
            <?php echo csrf_field(); ?>
            <table class="cart-table">
                <thead>
                    <tr>
                        <th width="275px">商品情報</th>
                        <th width="75px" class="center">数量</th>
                        <th width="100px" class="right">単価</th>
                        <th width="100px" class="right">小計</th>
                        <th width="50px"></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($cart as $id => $item):
                    $subtotal = $item['price'] * $item['count'];
                    $img_url = htmlspecialchars($item['image'] ?? '', ENT_QUOTES, 'UTF-8');
                ?>
                    <tr class="cart-item-row" data-price="<?php echo (int)$item['price']; ?>">
                        <td>
                            <div class="product-info">
                                <a href="detail.php?id=<?php echo htmlspecialchars($id); ?>">
                                    <img src="<?php echo $img_url; ?>" 
                                         onerror="this.onerror=null; this.src='images/placeholder.png';" 
                                         class="cart-thumb">
                                </a>
                                <div class="product-details">
                                    <a href="detail.php?id=<?php echo htmlspecialchars($id); ?>">
                                        <h4><?php echo htmlspecialchars($item['name']); ?></h4>
                                    </a>
                                    <span class="stock-badge">在庫あり</span>
                                </div>
                            </div>
                        </td>

                        <td>
                            <div class="qty-wrapper">
                                <div class="qty-control" data-id="<?php echo htmlspecialchars($id); ?>">
                                    <button type="button" class="qty-btn qty-minus <?php echo $item['count'] <= 1 ? 'trash-mode' : ''; ?>" onclick="updateQty(this, -1)">
                                        <?php echo $item['count'] <= 1 ? '<i class="fas fa-trash-alt"></i>' : '<i class="fas fa-minus"></i>'; ?>
                                    </button>
                                    
                                    <input type="number" name="qty[<?php echo htmlspecialchars($id); ?>]" value="<?php echo $item['count']; ?>" class="qty-input" readonly>
                                    
                                    <button type="button" class="qty-btn qty-plus" onclick="updateQty(this, 1)">
                                        <i class="fas fa-plus"></i>
                                    </button>
                                </div>
                            </div>
                        </td>

                        <td class="right price-text">￥<?php echo number_format($item['price']); ?></td>
                        
                        <td class="right subtotal-text">￥<?php echo number_format($subtotal); ?></td>
                        
                        <td class="center">
                            <a href="cart.php?action=remove&id=<?php echo urlencode($id); ?>&token=<?php echo urlencode($_SESSION['csrf_token'] ?? ''); ?>" class="remove-link">
                                <i class="fas fa-times"></i>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </form>
    </div>

    <div class="cart-sidebar">
        <div class="summary-card">
            <h3>注文概要</h3>
            
            <div class="summary-row">
                <span><i class="fas fa-calculator"></i>小計</span>
                <span>￥<?php echo number_format($total_price); ?></span>
            </div>
            
            <div class="summary-row">
                <span><i class="fas fa-cube"></i>配送料</span>
                <span>
                    <?php if($shipping_cost == 0): ?>
                        <span class="free-shipping-badge"><i class="fas fa-check-circle"></i> 無料</span>
                    <?php else: ?>
                        ￥<?php echo number_format($shipping_cost); ?>
                    <?php endif; ?>
                </span>
            </div>

            <?php if($total_price > 0 && $total_price < 2000): ?>
            <div style="background: #fff3cd; border: 1px solid #ffc107; border-radius: 4px; padding: 10px; margin-bottom: 20px; font-size: 0.85rem; color: #856404;">
                <i class="fas fa-info-circle"></i> あと <strong>￥<?php echo number_format(2000 - $total_price); ?></strong> の購入で配送料が無料になります
            </div>
            <?php endif; ?>
            
            <div class="total-row">
                <span><i class="fas fa-money-bill-wave"></i>ご請求額</span>
                <span>￥<?php echo number_format($final_total); ?></span>
            </div>

            <a href="checkout.php" class="btn-checkout">レジに進む</a>
            <a href="_index.php" class="btn-continue-shopping">買い物を続ける</a>
        </div>
    </div>
</div>

<?php if (!empty($recommendations)): ?>
<div class="cross-sell-wrapper">
    <h3 class="cross-sell-title">
        <i class="fas fa-star"></i>
        こちらもおすすめ (関連ジャンル)
    </h3>
    
    <div class="product-grid">
        <?php foreach ($recommendations as $book): 
            $rec_img = htmlspecialchars($book['cover_image_url'] ?? '', ENT_QUOTES, 'UTF-8');
        ?>
            <div class="book-card">
                <a href="detail.php?id=<?php echo $book['book_id']; ?>" style="text-decoration: none;">
                    <img src="<?php echo $rec_img; ?>" 
                         onerror="this.onerror=null; this.src='images/placeholder.png';" 
                         class="book-cover"
                         alt="<?php echo htmlspecialchars($book['title']); ?>">
                </a>
                <div class="book-title">
                    <a href="detail.php?id=<?php echo $book['book_id']; ?>">
                        <?php echo htmlspecialchars($book['title']); ?>
                    </a>
                </div>
                <div class="book-author">
                    <?php echo htmlspecialchars($book['author'] ?? '作者不明'); ?>
                </div>
                <div class="book-price">
                    <?php echo number_format($book['price']); ?>
                </div>
                
                <form action="cart-insert.php" method="post" style="width: 100%;">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="book_id" value="<?php echo $book['book_id']; ?>">
                    <input type="hidden" name="quantity" value="1">
                    <button type="submit" class="add-to-cart-btn">
                        カートに追加
                    </button>
                </form>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>
<?php endif; ?>
<?php require_once 'footer.php'; ?>

<script src="javascript/cart.js?v=<?php echo time(); ?>"></script>
</body>
</html>