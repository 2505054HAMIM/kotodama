<!-- <aside class="sidebar">
            <div class="sidebar-section">
                <h3>カテゴリー</h3>
                <ul>
                    <li><a href="a href=_index.php?category=comic">漫画</a></li>
                    <li><a href="a href=_index.php?category=novel">小説</a></li>
                    <li><a href="a href=_index.php?category=study">学習</a></li>
                </ul>
            </div>

            <hr>

            <div class="sidebar-section">
                <h3>フィルター (ジャンル)</h3>
                <div class="popular-tags">
                    <a href="#">#アクション</a>
                    <a href="#">#ファンタジー</a>
                    <a href="#">#日常・癒し系</a>
                    <a href="#">#コメディ</a>
                </div>

                <h4>ジャンル:</h4>
                <form class="genre-filters">
                    <?php
                    // $pdo = getPDO();
                    // $sql = $pdo -> prepare ('SELECT * FROM genre_category WHERE category_id=?');
                    // $sql -> execute([$_REQUEST['id']]);  
                    // foreach ($sql as $item) {
                    //     echo '<label>';
                    //     echo '<input type="checkbox" name="genre[]" value="', $item, '>'; 
                    //     echo $item;
                    //     echo '</label>';
                    // }
                    ?>
                </form>
            </div>
</aside> -->

<div class="sidebar" style="width: auto;">
    <h3>カテゴリー</h3>
    <ul>
        <li><a href="_index.php?category=comic">漫画</a></li>
        <li><a href="_index.php?category=novel">小説</a></li>
        <li><a href="_index.php?category=study">学習</a></li>
    </ul>

    <?php if (!empty($sidebar_filters)): ?>
        <hr>
        <h3>フィルター (ジャンル)</h3>
        <form action="index.php" method="GET">
            <input type="hidden" name="category" value="<?php echo htmlspecialchars($current_category); ?>">

            <?php foreach ($sidebar_filters as $filter): ?>
                <div>
                    <input 
                        type="checkbox" 
                        name="filter[]" 
                        value="<?php echo $filter['category_id']; ?>"
                        <?php if (in_array($filter['category_id'], $current_filters)) echo 'checked'; ?>
                    >
                    <?php echo htmlspecialchars($filter['category_name']); ?>
                </div>
            <?php endforeach; ?>
            
            <button type="submit">Filter</button>
        </form>
    <?php endif; ?>
</div>