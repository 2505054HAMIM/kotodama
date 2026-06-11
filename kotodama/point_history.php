<?php
require_once 'session_config.php';
require_once 'functions.php'; 

try {
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    if (!isset($_SESSION['user'])) {
        header('Location: login-input.php');
        exit;
    }

    $user_id = $_SESSION['user']['id'];
    $filter = $_GET['type'] ?? 'all'; 

    $stmt_balance = $pdo->prepare("SELECT SUM(point_change) as total FROM point_history WHERE user_id = :id");
    $stmt_balance->execute([':id' => $user_id]);
    $current_points = $stmt_balance->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;

    $sql = "SELECT * FROM point_history WHERE user_id = :id";

if ($filter === 'earned') {
    $sql .= " AND point_change > 0";
} elseif ($filter === 'spent') {
    $sql .= " AND point_change < 0";
}

$sql .= " ORDER BY created_at DESC";

$stmt_history = $pdo->prepare($sql);
$stmt_history->execute([':id' => $user_id]);
$all_history = $stmt_history->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    die("Database Error: " . $e->getMessage());
}

require '_header.php'; 
?>
<link rel="stylesheet" href="css/style.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
<style>
    body {
        display: flex;
        flex-direction: column;
        min-height: 100vh;
        background-color: #f8f9fa;
    }

    .main-content {
        flex: 1;
        padding: 40px 20px;
    }

    .history-container {
        max-width: 800px;
        margin: 0 auto;
    }

    .back-link {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        margin-bottom: 25px;
        color: #5B3256;
        text-decoration: none;
        font-weight: 600;
        transition: color 0.2s;
    }
    .back-link:hover { color: #2e7d32; }

    .page-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-end;
        border-bottom: 3px solid #5B3256;
        padding-bottom: 15px;
        margin-bottom: 30px;
    }

    .page-header h1 {
        margin: 0;
        font-size: 1.8rem;
        color: #333;
    }

    .points-summary {
        background: linear-gradient(135deg, #fff, #f8f4fb);
        border: 1px solid #eddff5;
        border-radius: 12px;
        padding: 20px 25px;
        display: flex;
        align-items: center;
        gap: 20px;
        box-shadow: 0 4px 15px rgba(0,0,0,0.05);
        margin-bottom: 30px;
    }

    .points-summary i {
        font-size: 2.5rem;
        color: #d4a800;
    }

    .balance-label {
        font-size: 0.9rem;
        color: #777;
        margin-bottom: 4px;
    }

    .balance-amount {
        font-size: 1.6rem;
        font-weight: bold;
        color: #333;
    }

    .balance-amount span {
        font-size: 1rem;
        color: #5B3256;
        margin-left: 4px;
    }

    .history-card {
        background: #fff;
        border-radius: 12px;
        border: 1px solid #e0e0e0;
        overflow: hidden;
        box-shadow: 0 2px 10px rgba(0,0,0,0.03);
    }

    .history-table {
        width: 100%;
        border-collapse: collapse;
    }

    .history-table th {
        background-color: #fafafa;
        color: #666;
        font-size: 0.9rem;
        text-align: left;
        padding: 15px 20px;
        border-bottom: 1px solid #eee;
    }

    .history-table td {
        padding: 18px 20px;
        border-bottom: 1px solid #f4f4f4;
        vertical-align: middle;
    }

    .history-table tr:last-child td { border-bottom: none; }

    .date-cell {
        color: #888;
        font-size: 0.85rem;
        width: 160px;
    }

    .reason-cell {
        font-weight: 500;
        color: #444;
    }

    .amount-cell {
        text-align: right;
        font-family: 'Courier New', Courier, monospace;
        font-weight: bold;
        font-size: 1.1rem;
        width: 150px;
    }

    .pt-plus { color: #2e7d32; }
    .pt-minus { color: #d32f2f; }

    .empty-state {
        text-align: center;
        padding: 80px 20px;
        background: #fff;
        border-radius: 12px;
        border: 2px dashed #ddd;
        color: #999;
    }

    .empty-state i {
        font-size: 3rem;
        margin-bottom: 15px;
        opacity: 0.5;
    }

    .filter-bar {
        display: flex;
        gap: 10px;
        margin-bottom: 20px;
    }

    .filter-chip {
        text-decoration: none;
        padding: 8px 18px;
        border-radius: 20px;
        background: #eee;
        color: #666;
        font-size: 0.85rem;
        font-weight: 600;
        transition: all 0.2s;
    }

    .filter-chip:hover {
        background: #e0d6e8;
    }

    .filter-chip.active {
        background: #5B3256; 
        color: #fff;
    }

    @media (max-width: 600px) {
        .page-header { flex-direction: column; align-items: flex-start; gap: 10px; }
        .date-cell { width: 100px; }
        .history-table th:nth-child(1), .history-table td:nth-child(1) { display: none; } 
    }
</style>

<div class="main-content">
    <div class="history-container">
        
        <a href="myaccount.php" class="back-link">
            <i class="fas fa-chevron-left"></i> マイページに戻る
        </a>

        <div class="page-header">
            <h1>ポイント履歴一覧</h1>
        </div>

        <div class="points-summary">
            <i class="fas fa-coins"></i>
            <div>
                <div class="balance-label">現在の保有ポイント</div>
                <div class="balance-amount">
                    <?= number_format($current_points) ?><span>ポイント</span>
                </div>
            </div>
        </div>

        <div class="filter-bar">
            <a href="point_history.php?type=all" class="filter-chip <?= $filter === 'all' ? 'active' : ''?>">すべて</a>
            <a href="point_history.php?type=earned" class="filter-chip <?= $filter === 'earned' ? 'active' : ''?>">獲得のみ</a>
            <a href="point_history.php?type=spent" class="filter-chip <?= $filter === 'spent' ? 'active' : ''?>">利用のみ</a>
        </div>

        <?php if (count($all_history) > 0): ?>
            <div class="history-card">
                <table class="history-table">
                    <thead>
                        <tr>
                            <th>日時</th>
                            <th>内容</th>
                            <th style="text-align:right;">変動</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($all_history as $row): ?>
                            <tr>
                                <td class="date-cell">
                                    <?= date('Y/m/d H:i', strtotime($row['created_at'])) ?>
                                </td>
                                <td class="reason-cell">
                                    <?= htmlspecialchars($row['reason']) ?>
                                </td>
                                <td class="amount-cell">
                                    <?php 
                                        $amount = $row['point_change'];
                                        $class = ($amount >= 0) ? 'pt-plus' : 'pt-minus';
                                        $sign = ($amount >= 0) ? '+' : '';
                                    ?>
                                    <span class="<?= $class ?>">
                                        <?= $sign . number_format($amount) ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-history"></i>
                <p>ポイント履歴はまだありません。</p>
            </div>
        <?php endif; ?>

    </div>
</div>

<?php require 'footer.php'; ?>