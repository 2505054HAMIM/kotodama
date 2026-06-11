<?php
require 'session_config.php';
require 'functions.php';

// Ensure CSRF token exists for forms
csrf_generate();
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>コトダマ書店</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<?php
$initial_category = $_GET['category'] ?? '';
?>
<body data-initial-category="<?php echo htmlspecialchars($initial_category); ?>">
    <?php require '_header.php'; ?> 
    <div class="container">
    <?php require '_sidebar.php'; ?>

    <main class="main-content">
    <?php require 'nav.php'; ?>
    
    <div class="index-hero">
        <div class="index-hero-main">
            <span class="index-eyebrow">BOOK COLLECTION</span>
            <h1 class="index-title">あなたの次の一冊を見つけよう</h1>
            <p class="index-lede">漫画、小説、学習書など豊富なラインナップから、お気に入りの本を探してください。新着作品から人気作品まで、あなたの読書体験をサポートします。</p>
            <ul class="index-metrics">
                <li><i class="fas fa-book"></i> <span id="results-count-container"></span></li>
            </ul>
        </div>
        <div class="index-hero-card">
            <span class="index-card-label">並び替え</span>
            <div class="sort-by-container">
                <select id="sort-by-select">
                    <option value="default">標準</option>
                    <option value="price_asc">価格: 安い順</option>
                    <option value="price_desc">価格: 高い順</option>
                    <option value="title_asc">タイトル: A-Z</option>
                    <option value="title_desc">タイトル: Z-A</option>
                </select>
            </div>
        </div>
    </div>
      
    <div id="product-list-container" class="product-grid"></div>
            <div id="pagination-container">
            </div>
    </main>
</div>
    <script src="javascript/app.js"></script>
    <?php require 'footer.php'; ?>
</body>
</html>