<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/login.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <title>よくある質問 (FAQ)</title>
</head>
<body>
<?php
require_once 'session_config.php';
require_once 'functions.php'; 

try {
    $sql = "SELECT * FROM faqs ORDER BY faq_id ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute();
    $faq_list = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    echo "Database Error: " . $e->getMessage();
    exit;
}

require_once '_header.php';
?>
<link rel="stylesheet" href="css/style.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

<style>
    .faq-container {
        max-width: 800px;
        margin: 50px auto;
        padding: 0 20px;
        font-family: "Helvetica Neue", Arial, sans-serif;
    }

    .page-title {
        text-align: center;
        margin-bottom: 40px;
        font-size: 2rem;
        color: #333;
        position: relative;
        display: inline-block;
        left: 50%;
        transform: translateX(-50%);
    }
    
    .page-title::after {
        content: '';
        display: block;
        width: 60px;
        height: 3px;
        background-color: #2e7d32;
        margin: 10px auto 0;
    }

    .faq-item {
        background: #fff;
        border: 1px solid #e0e0e0;
        border-radius: 8px;
        margin-bottom: 15px;
        overflow: hidden; 
        transition: all 0.3s ease;
        box-shadow: 0 2px 5px rgba(0,0,0,0.05);
    }

    .faq-item:hover {
        box-shadow: 0 5px 15px rgba(46, 125, 50, 0.15); 
        border-color: #2e7d32;
    }

    .faq-summary {
        padding: 20px;
        cursor: pointer;
        font-weight: bold;
        font-size: 1.1rem;
        list-style: none; 
        display: flex;
        align-items: center;
        justify-content: space-between;
        background-color: #fff;
    }

    .faq-summary::-webkit-details-marker {
        display: none;
    }

    .q-icon {
        color: #2e7d32; 
        font-weight: 800;
        margin-right: 15px;
        font-size: 1.3rem;
    }

    .arrow-icon {
        color: #aaa;
        transition: transform 0.3s ease;
    }

    .faq-item[open] .arrow-icon {
        transform: rotate(180deg);
        color: #2e7d32;
    }

    .faq-answer {
        padding: 20px 20px 30px 20px;
        border-top: 1px dashed #eee;
        line-height: 1.8;
        color: #555;
        background-color: #f9fdf9; 
        display: flex;
        align-items: flex-start;
    }

    .a-icon {
        color: #d9534f;
        font-weight: 800;
        margin-right: 15px;
        font-size: 1.3rem;
        margin-top: -3px; 
    }

    .answer-text {
        flex: 1;
    }
</style>

<div class="faq-container">
    
    <h2 class="page-title">よくある質問 (FAQ)</h2>

    <?php if (!empty($faq_list)): ?>
        
        <?php foreach ($faq_list as $row): ?>
            
            <details class="faq-item">
                <summary class="faq-summary">
                    <div style="display: flex; align-items: center;">
                        <span class="q-icon">Q.</span>
                        <?php echo htmlspecialchars($row['question'], ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                    <i class="fa-solid fa-chevron-down arrow-icon"></i>
                </summary>
                
                <div class="faq-answer">
                    <span class="a-icon">A.</span>
                    <div class="answer-text">
                        <?php echo nl2br(htmlspecialchars($row['answer'], ENT_QUOTES, 'UTF-8')); ?>
                    </div>
                </div>
            </details>

        <?php endforeach; ?>

    <?php else: ?>
        <div style="text-align: center; padding: 50px; color: #777;">
            <i class="fa-regular fa-circle-question" style="font-size: 3rem; margin-bottom: 20px;"></i>
            <p>現在、よくある質問はありません。</p>
        </div>
    <?php endif; ?>

</div>

<?php
require_once 'footer.php'; 
?></body>
</html>