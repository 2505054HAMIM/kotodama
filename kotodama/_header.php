<?php
$cart_count = 0;
$favorite_count = 0;

if (isset($_SESSION['user']['id'])) {
    try {
        $pdo = new PDO('mysql:host=localhost;dbname=kotodama;charset=utf8', 'kotodama_user', 'kotodama_pass', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        
        $stmt = $pdo->prepare('SELECT COUNT(*) as count FROM cart WHERE user_id = ?');
        $stmt->execute([$_SESSION['user']['id']]);
        $result = $stmt->fetch();
        $cart_count = $result['count'] ?? 0;
        
        $stmt = $pdo->prepare('SELECT COUNT(*) as count FROM favorites WHERE user_id = ?');
        $stmt->execute([$_SESSION['user']['id']]);
        $result = $stmt->fetch();
        $favorite_count = $result['count'] ?? 0;
    } catch (Exception $e) {
        error_log('Header count query error: ' . $e->getMessage());
    }
}
?>

<script>
if (!document.querySelector('link[rel="icon"]')) {
    const favicon = document.createElement('link');
    favicon.rel = 'icon';
    favicon.href = 'images/logo.png';
    favicon.type = 'image/png';
    document.head.appendChild(favicon);
}
</script>
<header class="header">
    <div class="logo">
        <a href="_index.php"><img src="../kotodama/images/logo.png" alt="logo" class="logo-image">コトダマ書店</a>
    </div>
    
    <?php if (basename($_SERVER['PHP_SELF']) === '_index.php'): ?>
    <form id="search-form" class="search-bar">
        <select id="search-target">
            <option value="all">すべて</option>
            <option value="title">タイトル</option>
            <option value="author">著者</option>
            <option value="genre">ジャンル</option>
            <option value="publisher">出版社</option>
        </select>

        <div class="search-group">
            <input 
                id="search-input" 
                type="search" 
                placeholder="キーワードを入力..."
            >
            <button type="submit">
                <i class="fas fa-search"></i>
            </button>
        </div>
    </form>
    <?php endif; ?>

    <nav class="main-nav">
        <a href="_index.php" class="nav-icon-link" title="ホーム">
            <i class="fas fa-home"></i>
        </a>

        <a href="favorite.php" title="お気に入り" class="nav-icon-wrapper">
        <i class="fas fa-heart"></i>
        <?php if ($favorite_count > 0): ?>
            <span class="badge-count"><?php echo $favorite_count; ?></span>
        <?php endif; ?>
        </a>
        
        <div class="user-menu-container">
            <?php $user_id = $_SESSION['user']['id'] ?? NULL; ?>
            <div class="user-icon-trigger">
                <a href="#" class="nav-icon-link" style="margin-left:0;"> 
                    <?php if (isset($_SESSION['user']['id'])): ?>
                        <i class="fas fa-user"></i> 
                    <?php else: ?>
                        <i class="fas fa-user-circle"></i>
                    <?php endif; ?>
                </a>
            </div>

            <div class="user-dropdown">
            
            <?php if (isset($_SESSION['user'])): ?>
                
                <div class="dropdown-header">
                    ようこそ, <strong><?php echo htmlspecialchars($_SESSION['user']['name']); ?></strong> さん
                </div>

                <?php if (isset($_SESSION['user']['role']) && $_SESSION['user']['role'] == 1): ?>
                    <a href="administrator.php" class="admin-link">
                        <i class="fas fa-database"></i> 管理画面 
                    </a>
                <?php endif; ?>

                <a href="myaccount.php">
                    <i class="fas fa-id-card"></i> マイページ
                </a>
                
                <a href="logout.php" class="logout-link">
                    <i class="fas fa-sign-out-alt"></i> ログアウト
                </a>

            <?php else: ?>

                <a href="login-input.php">
                    <i class="fas fa-sign-in-alt"></i> ログイン
                </a>
                <a href="signup-input.php">
                    <i class="fas fa-user-plus"></i> 新規登録
                </a>

            <?php endif; ?>
        </div>
    </div>

        <a href="cart.php" title="カート" class="nav-icon-wrapper">
        <i class="fas fa-shopping-cart"></i>
        <?php if ($cart_count > 0): ?>
            <span class="badge-count"><?php echo $cart_count; ?></span>
        <?php endif; ?>
        </a>
    </nav>
</header>