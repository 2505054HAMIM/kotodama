<?php
require 'session_config.php';

try {
  $pdo = new PDO(
    'mysql:host=localhost;dbname=kotodama;charset=utf8',
    'kotodama_user',
    'kotodama_pass',
    [
      PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
      PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]
  );
} catch (PDOException $e) {
  die('データベース接続エラー: ' . $e->getMessage());
}

$user_id = $_SESSION['user']['id'] ?? null;
$user = null;
$saved_address = null;

if ($user_id) {
  $stmt = $pdo->prepare('SELECT * FROM users WHERE user_id = ?');
  $stmt->execute([$user_id]);
  $user = $stmt->fetch();

  $stmt = $pdo->prepare('SELECT * FROM user_addresses WHERE user_id = ? ORDER BY address_id DESC LIMIT 1');
  $stmt->execute([$user_id]);
  $saved_address = $stmt->fetch();
}

$my_coupons = [];
if ($user_id) {
  $stmt = $pdo->prepare('SELECT * FROM user_coupons WHERE user_id = ? AND status = "unused" AND expiry_date >= CURDATE()');
  $stmt->execute([$user_id]);
  $my_coupons = $stmt->fetchAll();
}

$cart = $_SESSION['product'] ?? [];
if (!is_array($cart)) {
  $cart = [];
}

if (empty($cart) && $user_id) {
  try {
    $stmt = $pdo->prepare('
      SELECT c.book_id, c.quantity, b.title, b.price, b.cover_image_url
      FROM cart c
      JOIN books b ON c.book_id = b.book_id
      WHERE c.user_id = ?
      ORDER BY c.created_at DESC
    ');
    $stmt->execute([$user_id]);
    $cartItems = $stmt->fetchAll();
    
    foreach ($cartItems as $item) {
      $bookId = (int)$item['book_id'];
      $cart[$bookId] = [
        'name' => $item['title'],
        'price' => (int)$item['price'],
        'image' => $item['cover_image_url'],
        'count' => (int)$item['quantity'],
      ];
    }
  } catch (Exception $e) {
    error_log('Checkout cart query error: ' . $e->getMessage());
    $cart = [];
  }
}

$subtotal = 0;
$total_items = 0;
foreach ($cart as $item) {
  $count = (int) ($item['count'] ?? 0);
  $price = (int) ($item['price'] ?? 0);
  $subtotal += $count * $price;
  $total_items += $count;
}
$shipping = 0;
$grandTotal = $subtotal + $shipping;

$order_success = false;
$order_error = '';
$new_order_id = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['place_order'])) {
  if (!$user_id) {
    $order_error = 'ご注文にはログインが必要です。';
  } else if (empty($cart)) {
    $order_error = 'カートが空です。';
  } else {
    try {
      $pdo->beginTransaction();

      $full_name = trim($_POST['full_name'] ?? '');
      $email = trim($_POST['email'] ?? '');
      $phone = trim($_POST['phone'] ?? '');
      $postal = trim($_POST['postal'] ?? '');
      $pref = trim($_POST['pref'] ?? '');
      $city = trim($_POST['city'] ?? '');
      $address = trim($_POST['address'] ?? '');
      $building = trim($_POST['building'] ?? '');
      $shipping_option = $_POST['shipping'] ?? 'standard';
      $payment_method = $_POST['payment'] ?? 'card';

      $delivery_date = trim($_POST['delivery_date'] ?? '');
      $delivery_time = trim($_POST['delivery_time'] ?? '');

      $FREE_SHIPPING_THRESHOLD = 2000;

      $isExpress = false;
      if (!empty($delivery_date)) {
        $selected_date = new DateTime($delivery_date);
        $today_dt = new DateTime('today');
        $diff = $today_dt->diff($selected_date)->days;
        $isExpress = ($diff <= 3);
        $shipping_option = $isExpress ? 'express' : 'standard';
      } else {
        $shipping_option = $_POST['shipping'] ?? 'standard';
        $isExpress = ($shipping_option === 'express');
      }

      if ($isExpress) {
        $shipping_fee = 550;
      } else {
        $shipping_fee = ($subtotal >= $FREE_SHIPPING_THRESHOLD) ? 0 : 550;
      }

      $discount_amount = 0;
      $user_coupon_id = !empty($_POST['user_coupon_id']) ? (int) $_POST['user_coupon_id'] : null;
      $has_free_shipping_coupon = false;

      if ($user_coupon_id) {
        $cStmt = $pdo->prepare('SELECT * FROM user_coupons WHERE user_coupon_id = ? AND user_id = ? AND status = "unused"');
        $cStmt->execute([$user_coupon_id, $user_id]);
        $coupon_data = $cStmt->fetch();

        if ($coupon_data && $subtotal >= $coupon_data['min_spend']) {
          // Lottery coupon (campaign_id = 7) can only be used for 1 item
          if ($coupon_data['campaign_id'] == 7 && $total_items > 1) {
            throw new Exception('無料本クーポンはカートに1商品のみの場合に利用できます。');
          }
          
          $discount_amount = floor($subtotal * ($coupon_data['discount_value'] / 100));
          if ($coupon_data['max_discount'] > 0 && $discount_amount > $coupon_data['max_discount']) {
            $discount_amount = $coupon_data['max_discount'];
          }
          
          // Lottery coupon (campaign_id = 7) includes free shipping
          if ($coupon_data['campaign_id'] == 7) {
            $has_free_shipping_coupon = true;
            $shipping_fee = 0;
          }
        }
      }

      $total_amount = ($subtotal + $shipping_fee) - $discount_amount;

      if (
        empty($full_name) || empty($email) || empty($phone) ||
        empty($postal) || empty($pref) || empty($city) || empty($address)
      ) {
        throw new Exception('すべての必須項目を入力してください。');
      }

      if ($payment_method === 'card') {
        $card_name = trim($_POST['card_name'] ?? '');
        $card_number = trim($_POST['card_number'] ?? '');
        $card_exp = trim($_POST['card_exp'] ?? '');
        $card_cvc = trim($_POST['card_cvc'] ?? '');

        if (empty($card_name) || empty($card_number) || empty($card_exp) || empty($card_cvc)) {
          throw new Exception('カード情報を正しく入力してください。');
        }
      }

      $phone_clean = preg_replace('/[^0-9]/', '', $phone);

      if ($saved_address) {
        $stmt = $pdo->prepare('
          UPDATE user_addresses 
          SET postal_code = ?, prefecture = ?, city = ?, street_address = ?, building_name = ?, phone_number = ?
          WHERE address_id = ?
        ');
        $stmt->execute([$postal, $pref, $city, $address, $building, $phone_clean, $saved_address['address_id']]);
        $address_id = $saved_address['address_id'];
      } else {
        $stmt = $pdo->prepare('
          INSERT INTO user_addresses (user_id, postal_code, prefecture, city, street_address, building_name, phone_number)
          VALUES (?, ?, ?, ?, ?, ?, ?)
        ');
        $stmt->execute([$user_id, $postal, $pref, $city, $address, $building, $phone_clean]);
        $address_id = $pdo->lastInsertId();
      }

      $stmt = $pdo->query('SELECT COALESCE(MAX(order_id), 0) + 1 AS next_id FROM orders');
      $next_order_id = $stmt->fetch()['next_id'];

      if (!empty($delivery_date)) {
        $expected_delivery = $delivery_date;
        $shipping_method = $shipping_option;
      } else {
        if ($shipping_option === 'express') {
          $delivery_days = 1;
          $shipping_method = 'express';
        } else {
          $delivery_days = 4;
          $shipping_method = 'standard';
        }
        $expected_delivery = date('Y-m-d', strtotime("+{$delivery_days} days"));
      }

      $stmt = $pdo->prepare('
        INSERT INTO orders (order_id, buyer_id, order_date, total_amount, shipping_fee, shipping_method, expected_delivery_date, shipping_address_id, user_coupon_id, discount_amount, status)
        VALUES (?, ?, NOW(), ?, ?, ?, ?, ?, ?, ?, ?)
      ');

      if ($payment_method === 'cod') {
        $initial_status = 'Pending Payment';
      } else {
        $initial_status = 'Preparing Shipment';
      }
      $stmt->execute([$next_order_id, $user_id, $total_amount, $shipping_fee, $shipping_method, $expected_delivery, $address_id, $user_coupon_id, $discount_amount, $initial_status]);
      $new_order_id = $next_order_id;

      $stmt = $pdo->query('SELECT COALESCE(MAX(order_item_id), 0) AS max_id FROM order_items');
      $next_item_id = $stmt->fetch()['max_id'] + 1;

      $stmt = $pdo->prepare('
        INSERT INTO order_items (order_item_id, order_id, book_id, price_at_purchase, quantity)
        VALUES (?, ?, ?, ?, ?)
      ');

      $insertLogStmt = $pdo->prepare('
        INSERT INTO reading_logs (user_id, order_item_id, book_id, status)
        VALUES (?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE status = status
      ');

      foreach ($cart as $book_id => $item) {
        $stmt->execute([
          $next_item_id,
          $new_order_id,
          (int) $book_id,
          (int) $item['price'],
          (int) $item['count']
        ]);

        $insertLogStmt->execute([
          $user_id,
          $next_item_id,
          (int) $book_id,
          'Want to Read'
        ]);

        $next_item_id++;
      }

      if ($user_coupon_id && $discount_amount > 0) {
        $updCoupon = $pdo->prepare('UPDATE user_coupons SET status = "used", used_at = NOW(), order_id = ? WHERE user_coupon_id = ?');
        $updCoupon->execute([$new_order_id, $user_coupon_id]);
      }

      $purchase_points = (int) floor($total_amount * 0.01);
      if ($purchase_points > 0) {
        $ptStmt = $pdo->query('SELECT COALESCE(MAX(point_history_id), 0) + 1 AS next_id FROM point_history');
        $next_point_id = (int) $ptStmt->fetch()['next_id'];

        $updatePointStmt = $pdo->prepare('UPDATE users SET point_balance = point_balance + ? WHERE user_id = ?');
        $updatePointStmt->execute([$purchase_points, $user_id]);

        $insertPointStmt = $pdo->prepare('
          INSERT INTO point_history (point_history_id, user_id, point_change, reason, related_order_id, created_at)
          VALUES (?, ?, ?, ?, ?, NOW())
        ');
        $insertPointStmt->execute([$next_point_id, $user_id, $purchase_points, '書籍購入', $new_order_id]);
      }

      $clearCartStmt = $pdo->prepare('DELETE FROM cart WHERE user_id = ?');
      $clearCartStmt->execute([$user_id]);

      $pdo->commit();
      $_SESSION['product'] = [];
      $order_success = true;

    } catch (Exception $e) {
      $pdo->rollBack();
      $order_error = $e->getMessage();
    }
  }
}
?>
<!doctype html>
<html lang="ja">

<head>
  <meta charset="utf-8">
  <title>注文画面</title>
  <link rel="stylesheet" href="css/style.css">
  <link rel="stylesheet" href="css/checkout.css">
  <link rel="stylesheet" href="css/checkout-confirm.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>

<body>
  <?php require '_header.php'; ?>
  <div class="checkout-container">
    <main class="checkout-page">

      <?php if ($order_success): ?>
        <div class="order-success">
          <div class="success-icon">
            <i class="fas fa-check-circle"></i>
          </div>
          <h1>ご注文ありがとうございます！</h1>
          <p class="order-number">注文番号: <strong>#<?= str_pad($new_order_id, 8, '0', STR_PAD_LEFT) ?></strong></p>
          <div class="success-actions">
            <a href="purchase_history.php" class="btn primary-btn">注文履歴を見る</a>
            <a href="_index.php" class="btn ghost-btn">買い物を続ける</a>
          </div>
        </div>

      <?php else: ?>

        <?php
        if (!$user_id):
          header('Location: login-input.php');
          exit;
        endif;
        ?>

        <div class="checkout-hero">
          <p class="checkout-eyebrow">Checkout</p>
          <h1>お支払い画面</h1>
          <p>お届け先・お支払い情報を入力してご注文を完了してください。</p>
        </div>

        <?php if ($order_error): ?>
          <div class="order-error">
            <i class="fas fa-exclamation-circle"></i>
            <?= htmlspecialchars($order_error) ?>
          </div>
        <?php endif; ?>

        <div class="checkout-grid">
          <form id="checkout-form" class="checkout-card checkout-form" method="POST" action="checkout.php">
            <input type="hidden" name="place_order" value="1">

            <section>
              <h2>お客様情報</h2>
              <div class="form-group">
                <label for="full-name">お名前 <span class="required">*</span></label>
                <input id="full-name" name="full_name" type="text" placeholder="山田 太郎"
                  value="<?= htmlspecialchars($user['user_name'] ?? '') ?>" required>
              </div>
              <div class="form-row">
                <div class="form-group">
                  <label for="email">メールアドレス <span class="required">*</span></label>
                  <input id="email" name="email" type="email" placeholder="example@kotodama.jp"
                    value="<?= htmlspecialchars($user['email'] ?? '') ?>" required>
                </div>
                <div class="form-group">
                  <label for="phone">電話番号 <span class="required">*</span></label>
                  <input id="phone" name="phone" type="tel" placeholder="090-0000-0000"
                    value="<?= htmlspecialchars($saved_address['phone_number'] ?? '') ?>" required>
                </div>
              </div>
            </section>

            <section class="h-adr">
              <span class="p-country-name" style="display:none;">Japan</span>
              <h2>配送先</h2>
              <div class="form-group">
                <label for="postal">郵便番号 <span class="required">*</span></label>
                <input id="postal" name="postal" type="text" class="p-postal-code" placeholder="123-4567"
                  value="<?= htmlspecialchars($saved_address['postal_code'] ?? '') ?>" required>
              </div>
              <div class="form-row">
                <div class="form-group">
                  <label for="pref">都道府県 <span class="required">*</span></label>
                  <input id="pref" name="pref" type="text" class="p-region" placeholder="東京都"
                    value="<?= htmlspecialchars($saved_address['prefecture'] ?? '') ?>" required>
                </div>
                <div class="form-group">
                  <label for="city">市区町村 <span class="required">*</span></label>
                  <input id="city" name="city" type="text" class="p-locality" placeholder="千代田区"
                    value="<?= htmlspecialchars($saved_address['city'] ?? '') ?>" required>
                </div>
              </div>
              <div class="form-group">
                <label for="address">住所 <span class="required">*</span></label>
                <input id="address" name="address" type="text" class="p-street-address" placeholder="東京都千代田区1-1-1"
                  value="<?= htmlspecialchars($saved_address['street_address'] ?? '') ?>" required>
              </div>
              <div class="form-group">
                <label for="building">建物名・部屋番号 <span class="required">*</span></label>
                <input id="building" name="building" type="text" placeholder="○○マンション 101号室"
                  value="<?= htmlspecialchars($saved_address['building_name'] ?? '') ?>" required>
              </div>
            </section>

            <section>
              <h2>お支払い方法</h2>
              <div class="payment-options">
                <label class="option-card">
                  <input type="radio" name="payment" value="cod" data-target="cod-panel" checked>
                  <span>
                    <strong>代金引換 (現金)</strong>
                    <small>商品到着時に配送員へお支払い</small>
                  </span>
                </label>
                <label class="option-card">
                  <input type="radio" name="payment" value="card" data-target="card-panel">
                  <span>
                    <strong>クレジット / デビットカード</strong>
                    <small>Visa / MasterCard / JCB など</small>
                  </span>
                </label>
                <label class="option-card">
                  <input type="radio" name="payment" value="digital" data-target="digital-panel">
                  <span>
                    <strong>デジタル決済</strong>
                    <small>PayPay / メルペイ / 楽天ペイ / PayPal / Alipay / WeChat</small>
                  </span>
                </label>
              </div>

              <div class="payment-panels">
                <div id="card-panel" class="payment-panel">
                  <div class="form-group">
                    <label for="card-name">カード名義</label>
                    <input id="card-name" name="card_name" type="text" placeholder="TARO YAMADA">
                  </div>
                  <div class="form-group">
                    <label for="card-number">カード番号</label>
                    <input id="card-number" name="card_number" type="text" placeholder="1234 5678 9012 3456">
                  </div>
                  <div class="form-row">
                    <div class="form-group">
                      <label for="card-exp">有効期限</label>
                      <input id="card-exp" name="card_exp" type="text" placeholder="MM/YY">
                    </div>
                    <div class="form-group">
                      <label for="card-cvc">セキュリティコード</label>
                      <input id="card-cvc" name="card_cvc" type="text" placeholder="123">
                    </div>
                  </div>
                </div>

                <div id="cod-panel" class="payment-panel" style="display:none;">
                  <p>商品配達時に、現金で配送ドライバーへお支払いください。手数料は現在無料です。</p>
                </div>

                <div id="digital-panel" class="payment-panel" style="display:none;">
                  <p class="digital-lead">ご希望のデジタル決済サービスを選ぶと、専用の安全な画面で案内が表示されます。Amazonや楽天のような2ステップ確認フローを再現しています。</p>
                  <div class="digital-accordion">
                    <p class="digital-accordion-title">その他のお支払い方法</p>
                    <ul class="digital-list" role="list">
                      <li>
                        <button type="button" class="digital-row" data-service="PayPay" data-initial="PP"
                          data-brand-class="brand-paypay" data-modal-label="PayPay を追加"
                          data-modal-title="PayPay 残高・あと払いで支払う"
                          data-modal-description="Kotodama では本人確認済みの PayPay アカウントをご利用いただけます。PayPay アプリに登録済みの残高やあと払い枠が使えます。"
                          data-modal-link="https://paypay.ne.jp/app/cashless/" data-modal-link-label="PayPay の詳しい使い方"
                          data-qr-title="PayPay アプリでお支払い"
                          data-qr-description="PayPay アプリ下部の『スキャン』アイコンから、表示された QR コードを読み取ってください。" data-qr-expiry="600">
                          <span class="digital-plus" aria-hidden="true">+</span>
                          <span class="digital-brand-chip brand-paypay" aria-hidden="true">PayPay</span>
                          <span class="digital-row-text">
                            <strong>PayPay</strong>
                            <small>QR コード・アプリ決済</small>
                          </span>
                          <i class="fas fa-chevron-right" aria-hidden="true"></i>
                        </button>
                      </li>
                      <li>
                        <button type="button" class="digital-row" data-service="メルペイ" data-initial="m"
                          data-brand-class="brand-merpay" data-modal-label="メルペイを追加"
                          data-modal-title="メルペイの本人確認済みアカウントで利用"
                          data-modal-description="メルカリアプリにログイン済みであれば、そのままメルペイ残高またはメルペイスマート払いでご購入いただけます。"
                          data-modal-link="https://jp.mercari.com/merpay" data-modal-link-label="メルペイについて"
                          data-qr-title="メルペイでお支払い"
                          data-qr-description="メルペイアプリ『支払い>スマホ決済』から QR 読み取りアイコンを選び、コードを読み取ってください。" data-qr-expiry="570">
                          <span class="digital-plus" aria-hidden="true">+</span>
                          <span class="digital-brand-chip brand-merpay" aria-hidden="true">メルペイ</span>
                          <span class="digital-row-text">
                            <strong>メルペイ</strong>
                            <small>メルカリアプリ連携</small>
                          </span>
                          <i class="fas fa-chevron-right" aria-hidden="true"></i>
                        </button>
                      </li>
                      <li>
                        <button type="button" class="digital-row" data-service="楽天ペイ" data-initial="R"
                          data-brand-class="brand-rpay" data-modal-label="楽天ペイで支払う" data-modal-title="楽天 ID と連携して決済"
                          data-modal-description="楽天 ID を利用してポイントと残高をまとめて使えます。ログイン後に表示される案内に従ってください。"
                          data-modal-link="https://pay.rakuten.co.jp/" data-modal-link-label="楽天ペイの詳細"
                          data-qr-title="楽天ペイに接続中" data-qr-description="楽天ペイアプリのコード読み取りボタンで QR を読み取ってください。"
                          data-qr-expiry="540">
                          <span class="digital-plus" aria-hidden="true">+</span>
                          <span class="digital-brand-chip brand-rpay" aria-hidden="true">楽天ペイ</span>
                          <span class="digital-row-text">
                            <strong>楽天ペイ</strong>
                            <small>楽天ポイント連携</small>
                          </span>
                          <i class="fas fa-chevron-right" aria-hidden="true"></i>
                        </button>
                      </li>
                      <li>
                        <button type="button" class="digital-row" data-service="PayPal" data-initial="P"
                          data-brand-class="brand-paypal" data-modal-label="PayPal に接続"
                          data-modal-title="PayPal アカウントで支払う"
                          data-modal-description="PayPal に保存済みのカード・口座を利用できます。サインイン後にお支払い方法を選択してください。"
                          data-modal-link="https://www.paypal.com/jp/home" data-modal-link-label="PayPal を開く"
                          data-qr-title="PayPal で確認" data-qr-description="別ウィンドウで開いた PayPal の決済画面で、お支払いを完了させてください。"
                          data-qr-expiry="480">
                          <span class="digital-plus" aria-hidden="true">+</span>
                          <span class="digital-brand-chip brand-paypal" aria-hidden="true">PayPal</span>
                          <span class="digital-row-text">
                            <strong>PayPal</strong>
                            <small>メール・電話番号決済</small>
                          </span>
                          <i class="fas fa-chevron-right" aria-hidden="true"></i>
                        </button>
                      </li>
                      <li>
                        <button type="button" class="digital-row" data-service="Alipay" data-initial="A"
                          data-brand-class="brand-alipay" data-modal-label="Alipay に接続" data-modal-title="Alipay で支払う"
                          data-modal-description="中国本土の Alipay 口座にリダイレクトされます。アプリ上で Kotodama の支払いを承認してください。"
                          data-modal-link="https://www.alipay.com/" data-modal-link-label="Alipay を開く"
                          data-qr-title="Alipay でお支払い" data-qr-description="Alipay アプリで QR をスキャンするか、表示された承認ボタンを押してください。"
                          data-qr-expiry="600">
                          <span class="digital-plus" aria-hidden="true">+</span>
                          <span class="digital-brand-chip brand-alipay" aria-hidden="true">Alipay</span>
                          <span class="digital-row-text">
                            <strong>Alipay</strong>
                            <small>中国本土のお客様向け</small>
                          </span>
                          <i class="fas fa-chevron-right" aria-hidden="true"></i>
                        </button>
                      </li>
                      <li>
                        <button type="button" class="digital-row" data-service="WeChat Pay" data-initial="W"
                          data-brand-class="brand-wechat" data-modal-label="WeChat Pay に接続"
                          data-modal-title="WeChat アプリ経由で支払う"
                          data-modal-description="中国版 WeChat アプリで Kotodama 公式マーチャントに接続します。ウォレット残高でお支払いできます。"
                          data-modal-link="https://pay.weixin.qq.com/" data-modal-link-label="WeChat Pay 詳細"
                          data-qr-title="WeChat Pay でお支払い"
                          data-qr-description="WeChat アプリの『+ > マネー』からスキャン機能を開き、QR コードを読み取ってください。" data-qr-expiry="600">
                          <span class="digital-plus" aria-hidden="true">+</span>
                          <span class="digital-brand-chip brand-wechat" aria-hidden="true">WeChat</span>
                          <span class="digital-row-text">
                            <strong>WeChat Pay</strong>
                            <small>WeChat アプリ経由</small>
                          </span>
                          <i class="fas fa-chevron-right" aria-hidden="true"></i>
                        </button>
                      </li>
                    </ul>
                  </div>
                  <div class="digital-note">
                    <p>表示されたガイダンスに従って決済を完了してください。ポップアップがブロックされている場合は許可をお願いします。</p>
                    <p id="digital-status" class="digital-status" aria-live="polite"></p>
                  </div>
                </div>

              </div>
            </section>
          </form>

          <aside class="checkout-card checkout-summary">
            <h2>注文内容</h2>

            <div class="summary-coupon-section">
              <label for="coupon-select"><i class="fas fa-ticket-alt"></i> クーポン利用</label>
              <?php if (!empty($my_coupons)): ?>
                <select name="user_coupon_id" id="coupon-select" form="checkout-form">
                  <option value="" data-discount="0" data-min="0" data-max="0">クーポンを選択</option>
                  <?php foreach ($my_coupons as $c): ?>
                    <option value="<?= $c['user_coupon_id'] ?>"
                      data-discount="<?= $c['discount_value'] ?>"
                      data-min="<?= $c['min_spend'] ?>"
                      data-max="<?= $c['max_discount'] ?>"
                      data-campaign="<?= $c['campaign_id'] ?>">
                      <?= htmlspecialchars($c['coupon_name']) ?> (<?= $c['discount_value'] ?>% OFF)
                    </option>
                  <?php endforeach; ?>
                </select>
              <?php else: ?>
                <div class="no-coupon-message">
                  <small>利用可能なクーポンはありません</small>
                  <br>
                  <a href="campaigns.php" style="font-size: 0.75rem; color: var(--brand-color); text-decoration: underline;">
                    キャンペーンで獲得する
                  </a>
                </div>
              <?php endif; ?>
            </div>
            <hr>
            <ul class="summary-items">
              <?php
              if (!empty($cart)):
                foreach ($cart as $book_id => $item):
                  $name = htmlspecialchars($item['name'] ?? '商品名');
                  $count = (int) ($item['count'] ?? 0);
                  $price = (int) ($item['price'] ?? 0);
                  $rowTotal = $count * $price;
                  $formattedPrice = number_format($rowTotal);
                  echo <<<HTML
                    <li>
                      <div>
                        <p class="item-name">{$name}</p>
                        <small>数量 {$count}</small>
                      </div>
                      <p class="item-price">￥{$formattedPrice}</p>
                    </li>
                    HTML;
                endforeach;
              else:
                echo <<<HTML
                        <li class="empty-summary">
                          <p>カートに商品がありません。</p>
                          <a href="_index.php">商品一覧へ戻る</a>
                        </li>
                      HTML;
              endif;
              ?>
            </ul>
            <div class="summary-row">
              <span>商品合計</span>
              <strong>￥<?php echo number_format($subtotal); ?></strong>
            </div>
            <div class="summary-row">
              <span>送料</span>
              <strong id="shipping-amount">￥<?php echo number_format($shipping); ?></strong>
            </div>
            <div class="summary-row total">
              <span>ご請求額</span>
              <strong id="grand-total">￥<?php echo number_format($grandTotal); ?></strong>
            </div>

            <div class="sidebar-delivery-section">
              <h3 class="sidebar-section-title">配送日時を選択</h3>

              <div class="delivery-fee-explanation">
                <div class="fee-rule-grid">
                  <div class="fee-rule-item">
                    <div class="fee-rule-header">
                      <i class="fas fa-shipping-fast" style="color: #f59e0b;"></i>
                      <span class="fee-rule-title">お急ぎ便</span>
                    </div>
                    <div class="fee-rule-details">
                      <span class="fee-amount express">+¥550</span>
                      <span class="fee-condition">本日〜3日以内のお届け</span>
                    </div>
                  </div>

                  <div class="fee-rule-item">
                    <div class="fee-rule-header">
                      <i class="fas fa-box" style="color: #10b981;"></i>
                      <span class="fee-rule-title">通常配送</span>
                    </div>
                    <div class="fee-rule-details">
                      <span class="fee-amount standard">¥0</span>
                      <span class="fee-condition">4日以降のお届け</span>
                    </div>
                  </div>
                </div>

                <div class="fee-threshold-notice">
                  <?php if ($subtotal >= 2000): ?>
                    <div class="threshold-success">
                      <i class="fas fa-check-circle"></i>
                      <strong>¥2,000以上のご購入で通常配送が無料になりました！</strong>
                    </div>
                  <?php else: ?>
                    <div class="threshold-info">
                      <i class="fas fa-info-circle"></i>
                      <span>あと<strong>¥<?= number_format(2000 - $subtotal) ?></strong>のご購入で通常配送が無料になります</span>
                    </div>
                  <?php endif; ?>
                </div>
              </div>

              <div class="delivery-selection-wrapper">
                <div id="scheduled-calendar-container" class="calendar-container compact-popover" style="display:block;">
                  <div class="calendar-header">
                    <button type="button" id="prev-month" class="cal-nav"><i class="fas fa-chevron-left"></i></button>
                    <span id="calendar-title">2024年12月</span>
                    <button type="button" id="next-month" class="cal-nav"><i class="fas fa-chevron-right"></i></button>
                  </div>
                  <div class="calendar-weekdays">
                    <span>日</span><span>月</span><span>火</span><span>水</span><span>木</span><span>金</span><span>土</span>
                  </div>
                  <div id="calendar-grid" class="calendar-grid"></div>
                </div>
              </div>

              <div id="time-slots-box" class="time-slots-box" style="display:none;">
                <h3 id="selected-date-text">日付を選択してください</h3>
                <div id="time-slots" class="time-slots"></div>
              </div>

              <input type="hidden" name="delivery_date" id="delivery_date" form="checkout-form">
              <input type="hidden" name="delivery_time" id="delivery_time" form="checkout-form">
              <input type="hidden" name="shipping" id="shipping_type" value="standard" form="checkout-form">

              <div id="selection-confirm" class="selection-confirm" style="display:none;">
                <strong>✓ 選択済み:</strong>
                <span id="confirm-date"></span> <span id="confirm-time"></span>
                <span id="confirm-fee"></span>
              </div>
            </div>

            <button type="button" id="open-confirm-modal" class="btn primary-btn submit-order-btn" <?php echo empty($cart) ? 'disabled' : ''; ?>>
              注文を確定する
            </button>
            <a href="_index.php" class="btn ghost-btn">買い物を続ける</a>
          </aside>
        </div>

      <?php endif; ?>

    </main>
  </div>

  <!-- Order Confirmation Modal - Amazon/Rakuten Style -->
  <div id="order-confirm-modal" class="order-confirm-overlay" style="display:none;">
    <div class="order-confirm-dialog enhanced">
      <button type="button" class="order-confirm-close" id="close-confirm-modal">
        <i class="fas fa-times"></i>
      </button>
      
      <!-- Header -->
      <div class="confirm-header">
        <div class="confirm-header-icon">
          <i class="fas fa-clipboard-check"></i>
        </div>
        <h2 class="order-confirm-title">ご注文内容の確認</h2>
        <p class="order-confirm-message">以下の内容をご確認の上、注文を確定してください</p>
      </div>

      <div class="confirm-body">
        <!-- Section 1: Products -->
        <div class="confirm-section">
          <div class="confirm-section-header">
            <i class="fas fa-box"></i>
            <h3>ご注文商品</h3>
            <span class="item-count" id="modal-item-count"><?php echo count($cart); ?>点</span>
          </div>
          <div class="confirm-products" id="modal-products">
            <?php if (!empty($cart)): ?>
              <?php foreach ($cart as $book_id => $item): ?>
                <div class="confirm-product-item">
                  <div class="product-image">
                    <img src="<?php echo htmlspecialchars($item['image'] ?? 'images/default-book.png'); ?>" 
                         alt="<?php echo htmlspecialchars($item['name'] ?? '商品'); ?>">
                  </div>
                  <div class="product-details">
                    <p class="product-name"><?php echo htmlspecialchars($item['name'] ?? '商品名'); ?></p>
                    <p class="product-qty">数量: <?php echo (int)($item['count'] ?? 1); ?></p>
                  </div>
                  <div class="product-price">
                    ￥<?php echo number_format((int)($item['price'] ?? 0) * (int)($item['count'] ?? 1)); ?>
                  </div>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </div>

        <!-- Section 2: Shipping Address -->
        <div class="confirm-section">
          <div class="confirm-section-header">
            <i class="fas fa-map-marker-alt"></i>
            <h3>お届け先</h3>
          </div>
          <div class="confirm-address" id="modal-address">
            <p class="address-name" id="modal-name">-</p>
            <p class="address-detail" id="modal-postal">-</p>
            <p class="address-detail" id="modal-full-address">-</p>
            <p class="address-phone" id="modal-phone"><i class="fas fa-phone"></i> -</p>
          </div>
        </div>

        <!-- Section 3: Delivery Schedule -->
        <div class="confirm-section">
          <div class="confirm-section-header">
            <i class="fas fa-truck"></i>
            <h3>配送予定</h3>
          </div>
          <div class="confirm-delivery" id="modal-delivery">
            <div class="delivery-schedule">
              <span class="delivery-icon"><i class="fas fa-calendar-alt"></i></span>
              <span class="delivery-date" id="modal-delivery-date">日時指定なし</span>
            </div>
            <div class="delivery-type" id="modal-delivery-type">
              <span class="badge standard">通常配送</span>
            </div>
          </div>
        </div>

        <!-- Section 4: Payment Method -->
        <div class="confirm-section">
          <div class="confirm-section-header">
            <i class="fas fa-credit-card"></i>
            <h3>お支払い方法</h3>
          </div>
          <div class="confirm-payment" id="modal-payment">
            <div class="payment-method-display">
              <span class="payment-icon"><i class="fas fa-credit-card"></i></span>
              <span class="payment-name">クレジットカード</span>
            </div>
            <p class="payment-detail" id="modal-card-info">**** **** **** ****</p>
          </div>
        </div>

        <!-- Section 5: Price Summary -->
        <div class="confirm-section pricing">
          <div class="confirm-section-header">
            <i class="fas fa-receipt"></i>
            <h3>お支払い金額</h3>
          </div>
          <div class="confirm-pricing">
            <div class="price-row">
              <span>商品合計 (<span id="modal-total-qty"><?php echo array_sum(array_column($cart, 'count')); ?></span>点)</span>
              <span id="modal-subtotal">￥<?php echo number_format($subtotal); ?></span>
            </div>
            <div class="price-row">
              <span>配送料</span>
              <span id="modal-shipping">￥<?php echo number_format($shipping); ?></span>
            </div>
            <div class="price-row discount" id="modal-discount-row" style="display: none;">
              <span><i class="fas fa-tag"></i> クーポン割引</span>
              <span class="discount-amount" id="modal-discount">-￥0</span>
            </div>
            <div class="price-row total">
              <span>ご請求額（税込）</span>
              <strong id="modal-total">￥<?php echo number_format($grandTotal); ?></strong>
            </div>
          </div>
        </div>
      </div>

      <!-- Notice -->
      <div class="order-confirm-notice">
        <i class="fas fa-info-circle"></i>
        <span>注文確定後のキャンセルはマイページからお手続きください</span>
      </div>
      
      <!-- Buttons -->
      <div class="order-confirm-buttons">
        <button type="button" id="cancel-order-btn" class="order-confirm-btn cancel">
          <i class="fas fa-arrow-left"></i> 戻る
        </button>
        <button type="submit" form="checkout-form" id="confirm-order-btn" class="order-confirm-btn confirm">
          <i class="fas fa-check"></i> 注文を確定
        </button>
      </div>
    </div>
  </div>

  <div id="digital-modal" class="digital-modal" aria-hidden="true">
    <div class="digital-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="digital-modal-title">
      <button type="button" class="digital-modal-close" data-modal-close aria-label="閉じる">
        <span aria-hidden="true">&times;</span>
      </button>
      <div class="digital-modal-step" data-step="info">
        <div class="digital-modal-icon" id="digital-modal-icon">PP</div>
        <p class="digital-modal-label" id="digital-modal-label">デジタル決済</p>
        <h3 id="digital-modal-title">サービスに接続します</h3>
        <p id="digital-modal-description">選択したサービスの本人確認済みアカウントで決済できます。</p>
        <a id="digital-modal-link" class="digital-modal-link" href="#" target="_blank" rel="noopener">詳しくはこちら</a>
        <button type="button" class="modal-primary-btn" id="digital-modal-next">次へ進む</button>
      </div>
      <div class="digital-modal-step" data-step="qr" hidden>
        <div class="digital-modal-icon" id="digital-qr-icon">QR</div>
        <h3 id="digital-qr-title">QRコードで支払い</h3>
        <p id="digital-qr-description">アプリで QR コードを読み取ってお支払いください。</p>
        <div class="digital-qr-mock" role="img" aria-label="QRコード">
          <div class="qr-cells"></div>
        </div>
        <p class="qr-expiry">有効期限: <span id="qr-timer">10:00</span></p>
        <button type="button" class="modal-secondary-btn" id="digital-modal-finish">支払いを完了した</button>
      </div>
    </div>
  </div>

  <div id="coupon-modal" class="coupon-modal-overlay" aria-hidden="true">
    <div class="coupon-modal-card" role="dialog" aria-modal="true">
      <div class="coupon-modal-icon">
        <i class="fas fa-info-circle"></i>
      </div>
      <h3 id="coupon-modal-title">ご利用条件</h3>
      <p id="coupon-modal-message"></p>
      <div class="coupon-modal-actions">
        <button type="button" class="coupon-modal-btn" id="coupon-modal-close">OK</button>
      </div>
    </div>
  </div>

  <style>
    .coupon-modal-overlay {
      position: fixed; inset: 0;
      background: rgba(0,0,0,0.6);
      backdrop-filter: blur(4px);
      display: none; align-items: center; justify-content: center;
      z-index: 1300;
      animation: couponFadeIn 0.3s ease;
    }
    .coupon-modal-overlay.open { display: flex; }
    @keyframes couponFadeIn { from { opacity: 0; } to { opacity: 1; } }
    @keyframes couponSlideUp { from { opacity: 0; transform: translateY(30px) scale(0.95); } to { opacity: 1; transform: translateY(0) scale(1); } }
    .coupon-modal-card {
      background: linear-gradient(145deg, #ffffff 0%, #f8f9fa 100%);
      width: 400px; max-width: calc(100% - 32px);
      border-radius: 16px;
      padding: 32px;
      box-shadow: 0 25px 60px rgba(0,0,0,0.3);
      animation: couponSlideUp 0.4s ease;
      text-align: center;
    }
    .coupon-modal-icon {
      width: 70px; height: 70px;
      background: linear-gradient(135deg, #ff9800 0%, #f57c00 100%);
      border-radius: 50%;
      display: flex; align-items: center; justify-content: center;
      margin: 0 auto 20px;
      box-shadow: 0 8px 20px rgba(255,152,0,0.3);
    }
    .coupon-modal-icon i { color: #fff; font-size: 32px; }
    .coupon-modal-card h3 {
      margin: 0 0 12px;
      font-size: 1.4rem;
      color: #f57c00;
      font-weight: 600;
    }
    .coupon-modal-card p {
      color: #555;
      line-height: 1.7;
      margin: 0 0 24px;
      font-size: 1rem;
    }
    .coupon-modal-actions { display: flex; justify-content: center; }
    .coupon-modal-btn {
      background: linear-gradient(135deg, #ff9800 0%, #f57c00 100%);
      color: #fff; border: none;
      padding: 12px 40px; border-radius: 8px;
      cursor: pointer;
      font-weight: 600; font-size: 1rem;
      transition: all 0.3s ease;
      box-shadow: 0 4px 15px rgba(255,152,0,0.3);
    }
    .coupon-modal-btn:hover {
      transform: translateY(-2px);
      box-shadow: 0 6px 20px rgba(255,152,0,0.4);
    }
  </style>

  <script src="https://yubinbango.github.io/yubinbango/yubinbango.js" charset="UTF-8"></script>
  <script>
    document.addEventListener('DOMContentLoaded', function () {

      var subtotal = <?php echo (int) $subtotal; ?>;
      var totalItems = <?php echo (int) $total_items; ?>;
      var shippingAmount = document.getElementById('shipping-amount');
      var grandTotal = document.getElementById('grand-total');

      var today = new Date();
      today.setHours(0, 0, 0, 0);
      var currentYear = today.getFullYear();
      var currentMonth = today.getMonth();
      var selectedDate = null;
      var selectedTime = null;
      var currentFee = 0;

      // Clear building name when postal code changes
      var postalInput = document.getElementById('postal');
      var buildingInput = document.getElementById('building');
      if (postalInput && buildingInput) {
        // Listen to both change and input events to catch all modifications
        function clearBuilding() {
          buildingInput.value = '';
        }
        postalInput.addEventListener('change', clearBuilding);
        postalInput.addEventListener('input', clearBuilding);
        
        // Also listen to yubinbango completion event
        postalInput.addEventListener('yubinbango.complete', clearBuilding);
      }

      var calendarGrid = document.getElementById('calendar-grid');
      var calendarTitle = document.getElementById('calendar-title');
      var prevBtn = document.getElementById('prev-month');
      var nextBtn = document.getElementById('next-month');
      var timeSlotsBox = document.getElementById('time-slots-box');
      var timeSlotsDiv = document.getElementById('time-slots');
      var selectedDateText = document.getElementById('selected-date-text');
      var selectionConfirm = document.getElementById('selection-confirm');
      var confirmDate = document.getElementById('confirm-date');
      var confirmTime = document.getElementById('confirm-time');
      var confirmFee = document.getElementById('confirm-fee');
      var deliveryDateInput = document.getElementById('delivery_date');
      var deliveryTimeInput = document.getElementById('delivery_time');
      var shippingTypeInput = document.getElementById('shipping_type');

      var timeSlots = [
        { id: 'morning', name: '午前', time: '9:00 - 12:00' },
        { id: 'afternoon', name: '午後', time: '12:00 - 15:00' },
        { id: 'evening', name: '夕方', time: '15:00 - 18:00' },
        { id: 'night', name: '夜間', time: '18:00 - 21:00' }
      ];

      function formatYen(value) {
        return '￥' + value.toLocaleString('ja-JP');
      }

      var FREE_SHIPPING_THRESHOLD = 2000;

      var couponModal = document.getElementById('coupon-modal');
      var couponModalMessage = document.getElementById('coupon-modal-message');
      var couponModalClose = document.getElementById('coupon-modal-close');

      function showCouponModal(message) {
        if (couponModalMessage) couponModalMessage.textContent = message;
        if (couponModal) {
          couponModal.classList.add('open');
          couponModal.setAttribute('aria-hidden', 'false');
        }
      }

      function closeCouponModal() {
        if (couponModal) {
          couponModal.classList.remove('open');
          couponModal.setAttribute('aria-hidden', 'true');
        }
      }

      if (couponModalClose) {
        couponModalClose.addEventListener('click', closeCouponModal);
      }
      if (couponModal) {
        couponModal.addEventListener('click', function(e) {
          if (e.target === couponModal) closeCouponModal();
        });
      }

      function updateTotals(fee, isExpress) {
        if (typeof fee !== 'undefined' && typeof isExpress !== 'undefined') {
          if (isExpress) {
            fee = 550;
          } else {
            fee = (subtotal >= FREE_SHIPPING_THRESHOLD) ? 0 : 550;
          }
          currentFee = fee;
        }

        var discountAmount = 0;
        var couponSelect = document.getElementById('coupon-select');
        if (couponSelect) {
          var selectedCoupon = couponSelect.options[couponSelect.selectedIndex];
          var discountPercent = parseInt(selectedCoupon.dataset.discount) || 0;
          var minSpend = parseInt(selectedCoupon.dataset.min) || 0;
          var maxDiscountLimit = parseInt(selectedCoupon.dataset.max) || 0;
          var campaignId = parseInt(selectedCoupon.dataset.campaign) || 0;

          if (discountPercent > 0) {
            // Lottery coupon (campaign_id = 7) can only be used for 1 item
            if (campaignId == 7 && totalItems > 1) {
              showCouponModal("無料本クーポンはカートに1商品のみの場合に利用できます。");
              couponSelect.value = "";
              discountAmount = 0;
              currentFee = (subtotal >= FREE_SHIPPING_THRESHOLD) ? 0 : 550;
            } else if (subtotal < minSpend) {
              showCouponModal("このクーポンは" + minSpend.toLocaleString('ja-JP') + "円以上のお買い物で利用できます。");
              couponSelect.value = "";
              discountAmount = 0;
              currentFee = (subtotal >= FREE_SHIPPING_THRESHOLD) ? 0 : 550;
            } else {
              discountAmount = Math.floor(subtotal * (discountPercent / 100));
              if (maxDiscountLimit > 0 && discountAmount > maxDiscountLimit) {
                discountAmount = maxDiscountLimit;
              }
              
              // Lottery coupon (campaign_id = 7) includes free shipping
              if (campaignId == 7) {
                currentFee = 0;
              }
            }
          } else {
            currentFee = (subtotal >= FREE_SHIPPING_THRESHOLD) ? 0 : 550;
          }
        }

        if (shippingAmount) shippingAmount.textContent = formatYen(currentFee);

        var discountDisplay = document.getElementById('summary-discount-row');
        if (discountAmount > 0) {
          if (!discountDisplay) {
            var totalRow = document.querySelector('.summary-row.total');
            var div = document.createElement('div');
            div.className = 'summary-row discount-row';
            div.id = 'summary-discount-row';
            div.style.color = '#d32f2f';
            div.innerHTML = '<span>クーポン割引</span><strong id="discount-amount"></strong>';
            totalRow.parentNode.insertBefore(div, totalRow);
            discountDisplay = div;
          }
          document.getElementById('discount-amount').textContent = '-' + formatYen(discountAmount);
        } else if (discountDisplay) {
          discountDisplay.remove();
        }

        if (grandTotal) grandTotal.textContent = formatYen(subtotal + currentFee - discountAmount);
      }

      var couponSelect = document.getElementById('coupon-select');
      if (couponSelect) {
        couponSelect.addEventListener('change', function () {
          updateTotals(); 
        });
      }

      function formatDate(year, month, day) {
        return year + '-' + String(month + 1).padStart(2, '0') + '-' + String(day).padStart(2, '0');
      }

      function formatJapaneseDate(dateStr) {
        var d = new Date(dateStr);
        var weekdays = ['日', '月', '火', '水', '木', '金', '土'];
        return (d.getMonth() + 1) + '月' + d.getDate() + '日（' + weekdays[d.getDay()] + '）';
      }

      function getDaysFromToday(dateStr) {
        var target = new Date(dateStr);
        target.setHours(0, 0, 0, 0);
        var diff = Math.floor((target - today) / (1000 * 60 * 60 * 24));
        return diff;
      }

      function renderCalendar() {
        if (!calendarGrid) return;

        calendarTitle.textContent = currentYear + '年' + (currentMonth + 1) + '月';

        var todayYM = today.getFullYear() * 12 + today.getMonth();
        var currentYM = currentYear * 12 + currentMonth;
        prevBtn.disabled = (currentYM <= todayYM);

        calendarGrid.innerHTML = '';

        var firstDay = new Date(currentYear, currentMonth, 1);
        var lastDay = new Date(currentYear, currentMonth + 1, 0);
        var startWeekday = firstDay.getDay();
        var totalDays = lastDay.getDate();

        for (var i = 0; i < startWeekday; i++) {
          var empty = document.createElement('div');
          empty.className = 'cal-day empty';
          calendarGrid.appendChild(empty);
        }

        for (var day = 1; day <= totalDays; day++) {
          var dateStr = formatDate(currentYear, currentMonth, day);
          var dateObj = new Date(currentYear, currentMonth, day);
          var dayOfWeek = dateObj.getDay();
          var daysFromToday = getDaysFromToday(dateStr);

          var cell = document.createElement('div');
          cell.className = 'cal-day';
          cell.textContent = day;
          cell.setAttribute('data-date', dateStr);

          if (dayOfWeek === 0) cell.classList.add('sunday');
          if (dayOfWeek === 6) cell.classList.add('saturday');

          if (daysFromToday <= 0) {
            cell.classList.add('past');
            if (daysFromToday === 0) {
              cell.classList.add('today');
            }
          }
          else if (daysFromToday <= 3) {
            cell.classList.add('express-day');
            cell.addEventListener('click', handleDateClick);
          }
          else {
            cell.classList.add('standard-day');
            cell.addEventListener('click', handleDateClick);
          }

          if (selectedDate === dateStr) {
            cell.classList.add('selected');
          }

          calendarGrid.appendChild(cell);
        }
      }

      function handleDateClick(e) {
        var cell = e.target;
        if (cell.classList.contains('past') || cell.classList.contains('empty')) return;

        var prev = calendarGrid.querySelector('.cal-day.selected');
        if (prev) prev.classList.remove('selected');

        cell.classList.add('selected');
        selectedDate = cell.getAttribute('data-date');
        selectedTime = null;

        if (deliveryDateInput) deliveryDateInput.value = selectedDate;
        if (deliveryTimeInput) deliveryTimeInput.value = '';

        var days = getDaysFromToday(selectedDate);
        var isExpress = (days <= 3);
        var shippingType = isExpress ? 'express' : 'standard';
        if (shippingTypeInput) shippingTypeInput.value = shippingType;
        updateTotals(0, isExpress);

        showTimeSlots(selectedDate);

        if (selectionConfirm) selectionConfirm.style.display = 'none';
      }

      function showTimeSlots(dateStr) {
        if (!timeSlotsBox || !timeSlotsDiv) return;

        timeSlotsBox.style.display = 'block';
        selectedDateText.textContent = formatJapaneseDate(dateStr) + 'の時間帯';

        timeSlotsDiv.innerHTML = '';

        timeSlots.forEach(function (slot) {
          var div = document.createElement('div');
          div.className = 'time-slot';
          div.setAttribute('data-slot', slot.id);
          div.innerHTML = '<div class="slot-name">' + slot.name + '</div>' +
            '<div class="slot-time">' + slot.time + '</div>';
          div.addEventListener('click', handleTimeClick);
          timeSlotsDiv.appendChild(div);
        });
      }

      function handleTimeClick(e) {
        var slot = e.currentTarget;

        var prev = timeSlotsDiv.querySelector('.time-slot.selected');
        if (prev) prev.classList.remove('selected');

        slot.classList.add('selected');
        selectedTime = slot.getAttribute('data-slot');

        if (deliveryTimeInput) deliveryTimeInput.value = selectedTime;

        showConfirmation();
      }

      function showConfirmation() {
        if (!selectionConfirm) return;

        var slotData = timeSlots.find(function (s) { return s.id === selectedTime; });
        var feeText = (currentFee > 0) ? 'お急ぎ便 ¥550' : '通常配送 ¥0';

        confirmDate.textContent = formatJapaneseDate(selectedDate);
        confirmTime.textContent = slotData ? slotData.name + ' ' + slotData.time : '';
        confirmFee.textContent = feeText;

        selectionConfirm.style.display = 'block';
      }

      if (prevBtn) {
        prevBtn.addEventListener('click', function () {
          currentMonth--;
          if (currentMonth < 0) {
            currentMonth = 11;
            currentYear--;
          }
          renderCalendar();
        });
      }

      if (nextBtn) {
        nextBtn.addEventListener('click', function () {
          currentMonth++;
          if (currentMonth > 11) {
            currentMonth = 0;
            currentYear++;
          }
          renderCalendar();
        });
      }

      renderCalendar();
      updateTotals(0, false);

      var paymentRadios = document.querySelectorAll('input[name="payment"]');
      var paymentPanels = document.querySelectorAll('.payment-panel');

      function showPaymentPanel(targetId) {
        paymentPanels.forEach(function (panel) {
          panel.style.display = panel.id === targetId ? 'block' : 'none';
        });
      }

      paymentRadios.forEach(function (radio) {
        radio.addEventListener('change', function () {
          showPaymentPanel(this.dataset.target);
        });
      });

      var initialPayment = document.querySelector('input[name="payment"]:checked');
      if (initialPayment) {
        showPaymentPanel(initialPayment.dataset.target);
      }

      var digitalOptions = document.querySelectorAll('.digital-row');
      var digitalRadio = document.querySelector('input[name="payment"][value="digital"]');
      var digitalStatus = document.getElementById('digital-status');
      var digitalModal = document.getElementById('digital-modal');
      var modalInfoStep = digitalModal ? digitalModal.querySelector('[data-step="info"]') : null;
      var modalQrStep = digitalModal ? digitalModal.querySelector('[data-step="qr"]') : null;
      var modalIcon = document.getElementById('digital-modal-icon');
      var modalLabel = document.getElementById('digital-modal-label');
      var modalTitle = document.getElementById('digital-modal-title');
      var modalDescription = document.getElementById('digital-modal-description');
      var modalLink = document.getElementById('digital-modal-link');
      var modalNextButton = document.getElementById('digital-modal-next');
      var qrIcon = document.getElementById('digital-qr-icon');
      var qrTitle = document.getElementById('digital-qr-title');
      var qrDescription = document.getElementById('digital-qr-description');
      var qrTimer = document.getElementById('qr-timer');
      var finishButton = document.getElementById('digital-modal-finish');
      var modalCloseButtons = document.querySelectorAll('[data-modal-close]');
      var activeServiceButton = null;
      var qrIntervalId = null;

      function ensureDigitalPanelVisible() {
        if (digitalRadio && !digitalRadio.checked) {
          digitalRadio.checked = true;
          showPaymentPanel('digital-panel');
        }
      }

      function toggleModalStep(step) {
        if (!modalInfoStep || !modalQrStep) return;
        if (step === 'qr') {
          modalInfoStep.hidden = true;
          modalQrStep.hidden = false;
        } else {
          modalInfoStep.hidden = false;
          modalQrStep.hidden = true;
        }
      }

      function setIconAppearance(element, dataset) {
        if (!element || !dataset) return;
        var baseClass = 'digital-modal-icon';
        var brandClass = dataset.brandClass ? ' ' + dataset.brandClass : '';
        element.className = baseClass + brandClass;
        element.textContent = dataset.initial || dataset.service || '';
      }

      function openDigitalModal(button) {
        if (!digitalModal || !button) return;
        activeServiceButton = button;
        setIconAppearance(modalIcon, button.dataset);
        if (modalLabel) {
          modalLabel.textContent = button.dataset.modalLabel || button.dataset.service || 'デジタル決済';
        }
        if (modalTitle) {
          modalTitle.textContent = button.dataset.modalTitle || 'サービスに接続します';
        }
        if (modalDescription) {
          modalDescription.textContent = button.dataset.modalDescription || '';
        }
        if (modalLink) {
          if (button.dataset.modalLink) {
            modalLink.href = button.dataset.modalLink;
            modalLink.textContent = button.dataset.modalLinkLabel || '詳しくはこちら';
            modalLink.style.display = 'inline-flex';
          } else {
            modalLink.style.display = 'none';
          }
        }
        toggleModalStep('info');
        digitalModal.classList.add('is-open');
        digitalModal.setAttribute('aria-hidden', 'false');
      }

      function formatCountdown(seconds) {
        var mins = Math.floor(seconds / 60).toString().padStart(2, '0');
        var secs = (seconds % 60).toString().padStart(2, '0');
        return mins + ':' + secs;
      }

      function stopQrCountdown() {
        if (qrIntervalId) {
          clearInterval(qrIntervalId);
          qrIntervalId = null;
        }
      }

      function startQrCountdown(seconds) {
        if (!qrTimer) return;
        stopQrCountdown();
        var remaining = Math.max(0, parseInt(seconds, 10) || 600);
        qrTimer.textContent = formatCountdown(remaining);
        qrIntervalId = setInterval(function () {
          remaining -= 1;
          if (remaining <= 0) {
            qrTimer.textContent = '00:00';
            stopQrCountdown();
          } else {
            qrTimer.textContent = formatCountdown(remaining);
          }
        }, 1000);
      }

      function showQrStep() {
        if (!activeServiceButton) return;
        setIconAppearance(qrIcon, activeServiceButton.dataset);
        if (qrTitle) {
          qrTitle.textContent = activeServiceButton.dataset.qrTitle || 'QRコードで支払い';
        }
        if (qrDescription) {
          qrDescription.textContent = activeServiceButton.dataset.qrDescription || '';
        }
        startQrCountdown(activeServiceButton.dataset.qrExpiry);
        toggleModalStep('qr');
      }

      function closeDigitalModal(message) {
        if (!digitalModal) return;
        digitalModal.classList.remove('is-open');
        digitalModal.setAttribute('aria-hidden', 'true');
        stopQrCountdown();
        if (message && digitalStatus) {
          digitalStatus.textContent = message;
        }
        activeServiceButton = null;
      }

      digitalOptions.forEach(function (button) {
        button.addEventListener('click', function () {
          ensureDigitalPanelVisible();
          if (digitalStatus) {
            digitalStatus.textContent = this.dataset.service + ' の接続準備中です。';
          }
          openDigitalModal(this);
        });
      });

      if (modalNextButton) {
        modalNextButton.addEventListener('click', showQrStep);
      }

      if (finishButton) {
        finishButton.addEventListener('click', function () {
          var serviceName = activeServiceButton ? activeServiceButton.dataset.service : 'デジタル決済';
          closeDigitalModal(serviceName + ' の QR コードを表示しました。画面の案内に従ってお支払いください。');
        });
      }

      modalCloseButtons.forEach(function (closeButton) {
        closeButton.addEventListener('click', function () {
          closeDigitalModal();
        });
      });

      if (digitalModal) {
        digitalModal.addEventListener('click', function (event) {
          if (event.target === digitalModal) {
            closeDigitalModal();
          }
        });
      }

      document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
          closeDigitalModal();
          var orderModal = document.getElementById('order-confirm-modal');
          if (orderModal && orderModal.style.display === 'flex') {
            orderModal.style.display = 'none';
            document.body.style.overflow = ''; 
          }
        }
      });

      var openConfirmBtn = document.getElementById('open-confirm-modal');
      var orderConfirmModal = document.getElementById('order-confirm-modal');
      var closeConfirmBtn = document.getElementById('close-confirm-modal');
      var cancelOrderBtn = document.getElementById('cancel-order-btn');
      var confirmOrderBtn = document.getElementById('confirm-order-btn');
      var modalShipping = document.getElementById('modal-shipping');
      var modalTotal = document.getElementById('modal-total');

      // Form validation function
      function validateCheckoutForm() {
        var errors = [];
        
        // Check required customer info fields
        var fullName = document.getElementById('full-name');
        var email = document.getElementById('email');
        var phone = document.getElementById('phone');
        var postal = document.getElementById('postal');
        var pref = document.getElementById('pref');
        var city = document.getElementById('city');
        var addressField = document.getElementById('address');
        
        if (!fullName || !fullName.value.trim()) errors.push('お名前');
        if (!email || !email.value.trim()) errors.push('メールアドレス');
        if (!phone || !phone.value.trim()) errors.push('電話番号');
        if (!postal || !postal.value.trim()) errors.push('郵便番号');
        if (!pref || !pref.value.trim()) errors.push('都道府県');
        if (!city || !city.value.trim()) errors.push('市区町村');
        if (!addressField || !addressField.value.trim()) errors.push('住所');
        
        // Check delivery date
        var deliveryDate = document.getElementById('delivery_date');
        if (!deliveryDate || !deliveryDate.value.trim()) {
          errors.push('配送日（カレンダーから日付を選択してください）');
        }
        
        // Check payment method
        var selectedPayment = document.querySelector('input[name="payment"]:checked');
        if (selectedPayment && selectedPayment.value === 'card') {
          var cardName = document.getElementById('card-name');
          var cardNumber = document.getElementById('card-number');
          var cardExp = document.getElementById('card-exp');
          var cardCvc = document.getElementById('card-cvc');
          
          if (!cardName || !cardName.value.trim()) errors.push('カード名義');
          if (!cardNumber || !cardNumber.value.trim()) errors.push('カード番号');
          if (!cardExp || !cardExp.value.trim()) errors.push('有効期限');
          if (!cardCvc || !cardCvc.value.trim()) errors.push('セキュリティコード');
        } else if (selectedPayment && selectedPayment.value === 'digital') {
          // Check if digital payment service was selected and completed
          var digitalStatusEl = document.getElementById('digital-status');
          if (!digitalStatusEl || !digitalStatusEl.textContent.trim()) {
            errors.push('デジタル決済（PayPay、メルペイなどから選択してください）');
          }
        }
        
        return errors;
      }
      
      // Show validation error
      function showValidationError(errors) {
        // Remove existing error message if any
        var existingError = document.querySelector('.order-error');
        if (existingError) {
          existingError.remove();
        }
        
        // Create error message
        var errorDiv = document.createElement('div');
        errorDiv.className = 'order-error';
        errorDiv.innerHTML = '<i class="fas fa-exclamation-circle"></i> 以下の項目を入力してください: ' + errors.join('、');
        
        // Insert error at top of checkout grid
        var checkoutGrid = document.querySelector('.checkout-grid');
        if (checkoutGrid) {
          checkoutGrid.parentNode.insertBefore(errorDiv, checkoutGrid);
        }
        
        // Scroll to error
        errorDiv.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }

      // Open modal (with validation)
      if (openConfirmBtn && orderConfirmModal) {
        openConfirmBtn.addEventListener('click', function() {
          // Validate form first
          var errors = validateCheckoutForm();
          
          if (errors.length > 0) {
            showValidationError(errors);
            return; // Don't open modal
          }
          
          // Remove any existing error message
          var existingError = document.querySelector('.order-error');
          if (existingError) {
            existingError.remove();
          }
          
          // Update modal with current shipping and total values
          if (modalShipping && shippingAmount) {
            modalShipping.textContent = shippingAmount.textContent;
          }
          if (modalTotal && grandTotal) {
            modalTotal.textContent = grandTotal.textContent;
          }

          // ========================================
          // Populate Enhanced Modal Data
          // ========================================
          
          // 1. Address Information
          var modalName = document.getElementById('modal-name');
          var modalPostal = document.getElementById('modal-postal');
          var modalFullAddress = document.getElementById('modal-full-address');
          var modalPhone = document.getElementById('modal-phone');
          
          var fullNameVal = document.getElementById('full-name').value;
          var postalVal = document.getElementById('postal').value;
          var prefVal = document.getElementById('pref').value;
          var cityVal = document.getElementById('city').value;
          var addressVal = document.getElementById('address').value;
          var phoneVal = document.getElementById('phone').value;
          
          if (modalName) modalName.textContent = fullNameVal;
          if (modalPostal) modalPostal.textContent = '〒' + postalVal;
          if (modalFullAddress) modalFullAddress.textContent = prefVal + ' ' + cityVal + ' ' + addressVal;
          if (modalPhone) modalPhone.innerHTML = '<i class="fas fa-phone"></i> ' + phoneVal;

          // 2. Delivery Information
          var modalDeliveryDate = document.getElementById('modal-delivery-date');
          var modalDeliveryType = document.getElementById('modal-delivery-type');
          var deliveryDateVal = document.getElementById('delivery_date').value;
          var deliveryTimeVal = document.getElementById('delivery_time').value;
          var shippingTypeVal = document.getElementById('shipping_type').value;
          
          if (modalDeliveryDate) {
            if (deliveryDateVal) {
              var dateObj = new Date(deliveryDateVal);
              var weekdays = ['日', '月', '火', '水', '木', '金', '土'];
              var formattedDate = dateObj.getFullYear() + '年' + 
                                  (dateObj.getMonth() + 1) + '月' + 
                                  dateObj.getDate() + '日（' + 
                                  weekdays[dateObj.getDay()] + '）';
              if (deliveryTimeVal) {
                var timeSlot = timeSlots.find(function(slot) { return slot.id === deliveryTimeVal; });
                if (timeSlot) {
                  formattedDate += ' ' + timeSlot.name + '　' + timeSlot.time;
                } else {
                  formattedDate += ' ' + deliveryTimeVal;
                }
              }
              modalDeliveryDate.textContent = formattedDate;
            } else {
              modalDeliveryDate.textContent = '日時指定なし';
            }
          }
          
          if (modalDeliveryType) {
            if (shippingTypeVal === 'express') {
              modalDeliveryType.innerHTML = '<span class="badge express">お急ぎ便</span>';
            } else {
              modalDeliveryType.innerHTML = '<span class="badge standard">通常配送</span>';
            }
          }

          // 3. Payment Method
          var modalPayment = document.getElementById('modal-payment');
          var selectedPayment = document.querySelector('input[name="payment"]:checked');
          
          if (modalPayment && selectedPayment) {
            var paymentIcon = modalPayment.querySelector('.payment-icon');
            var paymentName = modalPayment.querySelector('.payment-name');
            var paymentDetail = document.getElementById('modal-card-info');
            
            if (selectedPayment.value === 'card') {
              if (paymentIcon) {
                paymentIcon.className = 'payment-icon';
                paymentIcon.innerHTML = '<i class="fas fa-credit-card"></i>';
              }
              if (paymentName) paymentName.textContent = 'クレジット / デビットカード';
              if (paymentDetail) {
                var cardNum = document.getElementById('card-number').value;
                var last4 = cardNum.replace(/\s/g, '').slice(-4);
                paymentDetail.textContent = '**** **** **** ' + (last4 || '****');
              }
            } else if (selectedPayment.value === 'cod') {
              if (paymentIcon) {
                paymentIcon.className = 'payment-icon cod';
                paymentIcon.innerHTML = '<i class="fas fa-money-bill-wave"></i>';
              }
              if (paymentName) paymentName.textContent = '代金引換（現金払い）';
              if (paymentDetail) paymentDetail.textContent = '商品お届け時にお支払い';
            } else if (selectedPayment.value === 'digital') {
              if (paymentIcon) {
                paymentIcon.className = 'payment-icon digital';
                paymentIcon.innerHTML = '<i class="fas fa-qrcode"></i>';
              }
              if (paymentName) paymentName.textContent = 'デジタル決済';
              var digitalStatus = document.getElementById('digital-status');
              if (paymentDetail) {
                paymentDetail.textContent = digitalStatus ? digitalStatus.textContent : 'QRコード / アプリ決済';
              }
            }
          }

          // 4. Subtotal (with quantity)
          var modalSubtotal = document.getElementById('modal-subtotal');
          if (modalSubtotal) {
            modalSubtotal.textContent = '￥' + subtotal.toLocaleString('ja-JP');
          }

          // 5. Discount (if coupon selected)
          var modalDiscountRow = document.getElementById('modal-discount-row');
          var modalDiscount = document.getElementById('modal-discount');
          var couponSelect = document.getElementById('coupon-select');
          
          if (modalDiscountRow && couponSelect) {
            var selectedCoupon = couponSelect.options[couponSelect.selectedIndex];
            if (selectedCoupon && selectedCoupon.value) {
              var discountPct = parseInt(selectedCoupon.dataset.discount || 0, 10);
              var minSpend = parseInt(selectedCoupon.dataset.min || 0, 10);
              var maxDisc = parseInt(selectedCoupon.dataset.max || 0, 10);
              
              if (subtotal >= minSpend && discountPct > 0) {
                var discountAmt = Math.floor(subtotal * (discountPct / 100));
                if (maxDisc > 0 && discountAmt > maxDisc) {
                  discountAmt = maxDisc;
                }
                modalDiscountRow.style.display = 'flex';
                if (modalDiscount) modalDiscount.textContent = '-￥' + discountAmt.toLocaleString('ja-JP');
              } else {
                modalDiscountRow.style.display = 'none';
              }
            } else {
              modalDiscountRow.style.display = 'none';
            }
          }

          // Lock body scroll
          document.body.style.overflow = 'hidden';
          orderConfirmModal.style.display = 'flex';
        });
      }

      // Function to close modal and unlock scroll
      function closeOrderConfirmModal() {
        if (orderConfirmModal) {
          orderConfirmModal.style.display = 'none';
          document.body.style.overflow = ''; // Unlock body scroll
        }
      }

      // Close modal - X button
      if (closeConfirmBtn && orderConfirmModal) {
        closeConfirmBtn.addEventListener('click', closeOrderConfirmModal);
      }

      // Close modal - Cancel button
      if (cancelOrderBtn && orderConfirmModal) {
        cancelOrderBtn.addEventListener('click', closeOrderConfirmModal);
      }

      // Close modal when clicking overlay
      if (orderConfirmModal) {
        orderConfirmModal.addEventListener('click', function(event) {
          if (event.target === orderConfirmModal) {
            closeOrderConfirmModal();
          }
        });
      }

      // Confirm button submits the form directly
      if (confirmOrderBtn) {
        confirmOrderBtn.addEventListener('click', function() {
          // Submit immediately without delay
          document.getElementById('checkout-form').submit();
        });
      }

    });
  </script>
</body>
<?php require 'footer.php'; ?>
</html>