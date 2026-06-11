<div class="sidebar" style="width: auto;">
    <h2>カテゴリー</h2>
    <hr>
    <ul>
    <?php 
    $pdo = new PDO('mysql:host=localhost;dbname=kotodama;charset=utf8', 'kotodama_user', 'kotodama_pass');
    $sql = $pdo->query('SELECT DISTINCT category FROM books');
    
    $category_translations = [
        'comic' => '漫画',
        'novel' => '小説',
        'study' => '学習'
    ];
    
    $current_category = isset($_GET['category']) ? $_GET['category'] : '';

    foreach ($sql as $row) {
        $cat = $row['category'];
        $display = $category_translations[$cat] ?? $cat;

        $active_class = ($current_category === $cat) ? 'active' : '';

        echo '<li>';
        echo '<a href="_index.php?category=' . htmlspecialchars($cat) . '" class="' . $active_class . '">';
        echo htmlspecialchars($display);
        echo '</a>';
        echo '</li>';
    }
    ?>
    </ul>
    <div id="genre-container"></div>
</div>