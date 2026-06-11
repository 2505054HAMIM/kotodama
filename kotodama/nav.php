<?php
require_once 'session_config.php';
$current_page = basename($_SERVER['PHP_SELF']);
?>

<nav class="sub-navigation">
    <ul>
        <li>
            <a href="_index.php" class="<?php echo ($current_page == '_index.php') ? 'active' : ''; ?>">
                本一覧
            </a>
        </li>

        <li>
            <a href="rank.php" class="<?php echo ($current_page == 'rank.php') ? 'active' : ''; ?>">
                年代別ランキング
            </a>
        </li>

        <li>
            <a href="review.php" class="<?php echo ($current_page == 'review.php') ? 'active' : ''; ?>">
                レビュー
            </a>
        </li>

        <li>
            <a href="reading_log.php" class="<?php echo ($current_page == 'reading_log.php') ? 'active' : ''; ?>">
                読書記録
            </a>
        </li>

        <li>
            <a href="campaigns.php" class="<?php echo ($current_page == 'campaigns.php') ? 'active' : ''; ?>">
                キャンペーン
            </a>
        </li>
    </ul>
</nav>