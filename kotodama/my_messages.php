<?php
require_once 'session_config.php';
require_once 'functions.php'; 

if (!isset($_SESSION['user']['email'])) {
    require_once '_header.php';
    echo "<div class='error-container'>
            <i class='fa-solid fa-lock'></i>
            <h2>Access Denied</h2>
            <p>Please <a href='login.php'>Login</a> to view your message history.</p>
          </div>";
    require_once 'footer.php';
    exit;
}
$my_email = $_SESSION['user']['email']; 
$my_history = [];
$error_msg = "";

try {
    $sql = "SELECT * FROM contacts WHERE email = :email ORDER BY created_at DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':email', $my_email, PDO::PARAM_STR);
    $stmt->execute();
    $my_history = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $error_msg = "Error: " . $e->getMessage();
}

require_once '_header.php'; 
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>お問い合わせ履歴</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
<style>
    body {
        display: flex !important;
        flex-direction: column !important;
        min-height: 100vh !important;
    }

    .history-container {
        width: 100%;
        max-width: 800px;
        margin: 40px auto;
        padding: 0 20px;
        font-family: 'Helvetica Neue', Arial, sans-serif;
        flex: 1 !important;
        box-sizing: border-box;
    }

    .page-title {
        border-bottom: 3px solid #5B3256; 
        padding-bottom: 15px;
        margin-bottom: 30px;
        color: #333;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .inquiry-card {
        background: #fff;
        border: 1px solid #e0e0e0;
        border-radius: 12px;
        box-shadow: 0 4px 12px rgba(0,0,0,0.05);
        margin-bottom: 25px;
        overflow: hidden;
        transition: transform 0.2s ease;
        text-align: left;
    }

    .inquiry-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 6px 15px rgba(0,0,0,0.1);
    }

    .card-header {
        background-color: #f8f9fa;
        padding: 15px 20px;
        border-bottom: 1px solid #eee;
        display: flex;
        justify-content: space-between;
        align-items: center;
    }

    .date-badge {
        background-color: #e9ecef;
        color: #555;
        padding: 5px 12px;
        border-radius: 20px;
        font-size: 0.85rem;
        font-weight: 600;
    }

    .status-badge {
        font-size: 0.8rem;
        padding: 4px 8px;
        border-radius: 4px;
        font-weight: bold;
    }
    .status-pending { background: #fff3cd; color: #856404; }
    .status-replied { background: #d4edda; color: #155724; }

    .card-body {
        padding: 20px;
    }

    .user-message {
        font-size: 1.1rem;
        color: #333;
        line-height: 1.6;
        margin-bottom: 20px;
    }

    .admin-reply {
        background-color: #fcfcfc;
        border-left: 4px solid #5B3256;
        padding: 15px;
        border-radius: 0 8px 8px 0;
    }

    .reply-header {
        color: #5B3256;
        font-weight: bold;
        display: block;
        margin-bottom: 8px;
    }

    .reply-text {
        margin-top: 20px;
        color: #444;
        white-space: normal;
        line-height: 1.5;
        text-align: left;
        
    }

    .reply-date {
        display: block;
        margin-top: 10px;
        font-size: 0.8rem;
        color: #999;
        text-align: right;
    }

    .empty-state {
        text-align: center;
        padding: 60px 20px;
        color: #777;
        background: #f9f9f9;
        border-radius: 12px;
    }
    
    .error-container {
        text-align: center;
        padding: 50px;
        color: #721c24;
    }

    .back-link {
        display: inline-block;
        margin-bottom: 20px;
        color: #5B3256;
        text-decoration: none;
        font-weight: bold;
    }
    
    .back-link:hover { 
        text-decoration: underline; 
    }
</style>
</head>
<body>
<div class="history-container">
    <a href="myaccount.php" class="back-link">&larr; マイページに戻る</a>
    <h2 class="page-title">
        <i class="fa-solid fa-clock-rotate-left"></i> お問い合わせ履歴
    </h2>

    <?php if ($error_msg): ?>
        <p style="color:red;"><?php echo h($error_msg); ?></p>
    <?php endif; ?>

    <?php if (count($my_history) > 0): ?>
        
        <?php foreach ($my_history as $row): ?>
            <?php 
                $is_replied = !empty($row['reply_content']);
            ?>
            
            <article class="inquiry-card">
                <div class="card-header">
                    <span class="date-badge">
                        <i class="fa-regular fa-calendar"></i> 
                        <?php echo date('Y/m/d H:i', strtotime($row['created_at'])); ?>
                    </span>
                    
                    <?php if ($is_replied): ?>
                        <span class="status-badge status-replied">
                            <i class="fa-solid fa-check"></i> 回答済み
                        </span>
                    <?php else: ?>
                        <span class="status-badge status-pending">
                            <i class="fa-regular fa-hourglass"></i> 未回答
                        </span>
                    <?php endif; ?>
                </div>

                <div class="card-body">
                    <div class="user-message">
                        <?php echo nl2br(htmlspecialchars($row['message'])); ?>
                    </div>

                    <?php if ($is_replied): ?>
                        <div class="admin-reply">
                            <span class="reply-header">
                                <i class="fa-solid fa-store"></i> コトダマ書店
                            </span>
                            <div class="reply-text">
                                <?php echo nl2br(htmlspecialchars(trim($row['reply_content']))); ?>
                            </div>
                            <small class="reply-date">
                                回答日 : <?php echo date('Y/m/d', strtotime($row['reply_date'])); ?>
                            </small>
                        </div>
                    <?php else: ?>
                        <div style="color: #999; font-style: italic; font-size: 0.9rem;">
                            <i class="fa-solid fa-spinner"></i> 当店からの返信をお待ちください...
                        </div>
                    <?php endif; ?>
                </div>
            </article>

        <?php endforeach; ?>

    <?php else: ?>
        <div class="empty-state">
            <i class="fa-regular fa-envelope-open" style="font-size: 3rem; margin-bottom: 15px;"></i>
            <p>お問い合わせ履歴はありません。<br>No message history found.</p>
            <a href="contact.php" style="color: #5B3256; text-decoration: underline;">Contact Us</a>
        </div>
    <?php endif; ?>

</div>

<?php require_once 'footer.php'; ?>
</body>
</html>