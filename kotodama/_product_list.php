<?php
if (empty($books)) {
    echo '<p>該当する商品が見つかりませんでした。</p>';
} else {
    foreach ($books as $row) {
    $book_id = htmlspecialchars($row['book_id'], ENT_QUOTES, 'UTF-8');
    $image_url = htmlspecialchars($row['cover_image_url'], ENT_QUOTES, 'UTF-8');
    $title = htmlspecialchars($row['title'], ENT_QUOTES, 'UTF-8');
    $author = htmlspecialchars($row['author'], ENT_QUOTES, 'UTF-8');
    $price = number_format($row['price']);
    
    $detail_link = "detail.php?id={$book_id}";
    $csrf_token_url = urlencode($_SESSION['csrf_token'] ?? '');
    $fav_link = "favorite-insert.php?id={$book_id}&token={$csrf_token_url}";

    echo '<div class="book-card">';
    
    echo '<div class="book-image-container">';
        echo '<a href="' . $detail_link . '">';
        echo '<img src="' . $image_url . '" alt="' . $title . '" class="book-cover">';
        echo '</a>';
        echo '<button class="favorite-btn" data-favorite-url="' . $fav_link . '" aria-label="お気に入りに追加" type="button">';
            echo '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path>
                  </svg>';
        echo '</button>';

    echo '</div>'; 

    echo '<p class="book-title">';
    echo '<a href="' . $detail_link . '">' . $title . '</a>';
    echo '</p>';

    echo '<p class="book-author">' . $author . '</p>';
    echo '<p class="book-price">￥' . $price . '</p>';

    $csrf_token = htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8');
    echo <<<HTML
        <form action="cart-insert.php?action=add" method="post" class="add-to-cart-form">
            <input type="hidden" name="csrf_token" value="{$csrf_token}">
            <input type="hidden" name="book_id" value="{$book_id}">
            <input type="hidden" name="quantity" value="1">
            <button type="submit" class="add-to-cart-btn">カートに追加</button>
        </form>
    </div>
HTML;
}
}
?>