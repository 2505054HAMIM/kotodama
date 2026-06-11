<?php
require 'session_config.php';
require 'functions.php';

// Ensure CSRF token exists for forms
csrf_generate();

try {
    $pdo = new PDO('mysql:host=localhost;dbname=kotodama;charset=utf8', 'kotodama_user', 'kotodama_pass');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Database connection failed: ' . $e->getMessage()]);
    exit;
}

// Input validation with whitelisting
$valid_categories = ['', 'novel', 'comic', 'study'];
$valid_sorts = ['default', 'price_asc', 'price_desc', 'newest', 'popular'];
$valid_targets = ['', 'title', 'author', 'genre', 'publisher'];

$category = validate_whitelist($_GET['category'] ?? '', $valid_categories, '');
$genres = $_GET['genre'] ?? [];
if (!is_array($genres)) {
    $genres = [$genres];
}
$genres = validate_int_array($genres);
$page = validate_int($_GET['page'] ?? 1, 1, 1000) ?: 1;
$search = sanitize_string($_GET['search'] ?? '');
$target = validate_whitelist($_GET['target'] ?? '', $valid_targets, '');
$sort = validate_whitelist($_GET['sort'] ?? 'default', $valid_sorts, 'default');

$limit = 20; 
$offset = ($page - 1) * $limit; 


$sql_base = " FROM books b
    LEFT JOIN book_genres bg ON b.book_id = bg.book_id
    LEFT JOIN genres g ON bg.genre_id = g.genre_id
    LEFT JOIN genre_category_links gcl ON g.genre_id = gcl.genre_id
    LEFT JOIN book_editions be ON b.book_id = be.book_id
    WHERE 1=1";
    
$params = [];
$params_count = []; 

if (!empty($category)) {
    $sql_base .= " AND b.category = ?";
    $params[] = $category;
    $params_count[] = $category;
}
if (!empty($genres)) {
    $placeholders = implode(',', array_fill(0, count($genres), '?'));
    $sql_base .= " AND gcl.genre_id IN ($placeholders)";
    $params = array_merge($params, $genres);
    $params_count = array_merge($params_count, $genres);
}

if (!empty($search)) {
    $raw_term = $search;
    $kana_term = mb_convert_kana($search, 'c', 'UTF-8');
    if (preg_match('/^[a-zA-Z0-9\s]+$/', $search)) {
        $kana_term = romaji_to_hiragana($search); 
    }
    
    $search_pattern_raw = "%{$raw_term}%";
    $search_pattern_kana = "%{$kana_term}%";


    if ($target === 'title') {
        $sql_base .= " AND (b.title LIKE ? OR b.title_kana LIKE ?)";
        $params[] = $search_pattern_raw; $params[] = $search_pattern_kana;
        $params_count[] = $search_pattern_raw; $params_count[] = $search_pattern_kana;
        
    } elseif ($target === 'author') {
        $sql_base .= " AND (b.author LIKE ? OR b.author_kana LIKE ?)";
        $params[] = $search_pattern_raw; $params[] = $search_pattern_kana;
        $params_count[] = $search_pattern_raw; $params_count[] = $search_pattern_kana;

    } elseif ($target === 'genre') {
        $sql_base .= " AND (g.genre_name LIKE ?)";
        $params[] = $search_pattern_raw; 
        $params_count[] = $search_pattern_raw; 

    } elseif ($target === 'publisher') {
        $sql_base .= " AND (be.publisher LIKE ? OR be.publisher_kana LIKE ?)";
        $params[] = $search_pattern_raw; $params[] = $search_pattern_kana;
        $params_count[] = $search_pattern_raw; $params_count[] = $search_pattern_kana;

    } else {
        
        $sql_base .= " AND (
            (b.title LIKE ? OR b.title_kana LIKE ?) 
            OR (b.author LIKE ? OR b.author_kana LIKE ?) 
            OR (g.genre_name LIKE ? OR g.genre_name LIKE ?) 
            OR (be.publisher LIKE ? OR be.publisher_kana LIKE ?) 
            OR (b.synopsis LIKE ? OR b.synopsis LIKE ?)
        )";
        
        for ($k = 0; $k < 5; $k++) {
            $params[] = $search_pattern_raw;
            $params[] = $search_pattern_kana;
            $params_count[] = $search_pattern_raw;
            $params_count[] = $search_pattern_kana;
        }
    }
}

try {
    $sql_count = "SELECT COUNT(DISTINCT b.book_id)" . $sql_base;
    $stmt_count = $pdo->prepare($sql_count);
    $stmt_count->execute($params_count); 
    $total_books = $stmt_count->fetchColumn();
    $total_pages = ceil($total_books / $limit);
} catch (PDOException $e) {
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Error on COUNT query: ' . $e->getMessage(), 'sql' => $sql_count, 'params' => $params_count]);
    exit;
}

$order_by_sql = '';
switch ($sort) {
    case 'price_asc':
        $order_by_sql = " ORDER BY b.price ASC";
        break;
    case 'price_desc':
        $order_by_sql = " ORDER BY b.price DESC";
        break;
    case 'title_asc':
        $order_by_sql = " ORDER BY b.title ASC";
        break;
    case 'title_desc':
        $order_by_sql = " ORDER BY b.title DESC";
        break;
    default:
        $order_by_sql = "";
        break;
}

try {
    $sql_books = "SELECT DISTINCT b.*" . $sql_base . $order_by_sql . " LIMIT ? OFFSET ?";
    

    $stmt_books = $pdo->prepare($sql_books);
    
    $param_index = 1;
    foreach ($params as $value) {
        $stmt_books->bindValue($param_index, $value);
        $param_index++;
    }
    
    
    $stmt_books->bindValue($param_index, (int)$limit, PDO::PARAM_INT);
    $param_index++; 
    $stmt_books->bindValue($param_index, (int)$offset, PDO::PARAM_INT);
    
    $stmt_books->execute(); 
    $books = $stmt_books->fetchAll();
    
} catch (PDOException $e) {
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Error on SELECT books query: ' . $e->getMessage(), 'sql' => $sql_books, 'params' => $params]);
    exit;
}

$sidebar_data = []; 
if (!empty($category)) {
    try {
        $sql_sidebar = "
            SELECT gc.category_id, gc.category_name, g.genre_id, g.genre_name
            FROM genre_categories gc
            JOIN genre_category_links gcl ON gc.category_id = gcl.category_id
            JOIN genres g ON gcl.genre_id = g.genre_id
            WHERE gc.main_category = ?
            ORDER BY gc.category_id ASC, g.genre_id ASC
        ";
        $stmt_sidebar = $pdo->prepare($sql_sidebar);
        $stmt_sidebar->execute([$category]);
        $raw_data = $stmt_sidebar->fetchAll();

        foreach ($raw_data as $row) {
            $cat_id = $row['category_id'];
            
            if (!isset($sidebar_data[$cat_id])) {
                $sidebar_data[$cat_id] = [
                    'name' => $row['category_name'],
                    'genres' => []
                ];
            }
            
            $sidebar_data[$cat_id]['genres'][] = [
                'id' => $row['genre_id'],
                'name' => $row['genre_name']
            ];
        }

    } catch (PDOException $e) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Error on Sidebar query: ' . $e->getMessage()]);
        exit;
    }
}

ob_start();
require '_sidebar_genres.php';
$sidebar_html = ob_get_clean();

ob_start();
require '_product_list.php'; 
$products_html = ob_get_clean();

ob_start();
require '_pagination_links.php'; 
$pagination_html = ob_get_clean();

header('Content-Type: application/json');
echo json_encode([
    'sidebar_html' => $sidebar_html,
    'products_html' => $products_html,
    'pagination_html' => $pagination_html,
    'total_books' => $total_books,
    'limit' => $limit
]);

function romaji_to_hiragana($string) {
    $map = [
        'a'=>'あ','i'=>'い','u'=>'う','e'=>'え','o'=>'お',
        'ka'=>'か','ki'=>'き','ku'=>'く','ke'=>'け','ko'=>'こ',
        'sa'=>'さ','si'=>'し','shi'=>'し','su'=>'す','se'=>'せ','so'=>'そ',
        'ta'=>'た','ti'=>'ち','chi'=>'ち','tu'=>'つ','tsu'=>'つ','te'=>'て','to'=>'と',
        'na'=>'な','ni'=>'に','nu'=>'ぬ','ne'=>'ね','no'=>'の',
        'ha'=>'は','hi'=>'ひ','hu'=>'ふ','fu'=>'ふ','he'=>'へ','ho'=>'ほ',
        'ma'=>'ま','mi'=>'み','mu'=>'む','me'=>'め','mo'=>'も',
        'ya'=>'や','yu'=>'ゆ','yo'=>'よ',
        'ra'=>'ら','ri'=>'り','ru'=>'る','re'=>'れ','ro'=>'ろ',
        'wa'=>'わ','wo'=>'を','nn'=>'ん',
        'ga'=>'が','gi'=>'ぎ','gu'=>'ぐ','ge'=>'げ','go'=>'ご',
        'za'=>'ざ','ji'=>'じ','zi'=>'じ','zu'=>'ず','ze'=>'ぜ','zo'=>'ぞ',
        'da'=>'だ','di'=>'ぢ','du'=>'づ','de'=>'で','do'=>'ど',
        'ba'=>'ば','bi'=>'び','bu'=>'ぶ','be'=>'べ','bo'=>'ぼ',
        'pa'=>'ぱ','pi'=>'ぴ','pu'=>'ぷ','pe'=>'ぺ','po'=>'ぽ',
        'kya'=>'きゃ','kyu'=>'きゅ','kyo'=>'きょ',
        'sha'=>'しゃ','shu'=>'しゅ','sho'=>'しょ',
        'cha'=>'ちゃ','chu'=>'ちゅ','cho'=>'ちょ',
        'nya'=>'にゃ','nyu'=>'にゅ','nyo'=>'にょ',
        'hya'=>'ひゃ','hyu'=>'ひゅ','hyo'=>'ひょ',
        'mya'=>'みゃ','myu'=>'みゅ','myo'=>'みょ',
        'rya'=>'りゃ','ryu'=>'りゅ','ryo'=>'りょ',
        'gya'=>'ぎゃ','gyu'=>'ぎゅ','gyo'=>'ぎょ',
        'ja'=>'じゃ','ju'=>'じゅ','jo'=>'じょ',
        'bya'=>'びゃ','byu'=>'びゅ','byo'=>'びょ',
        'pya'=>'ぴゃ','pyu'=>'ぴゅ','pyo'=>'ぴょ',
        '-'=>'ー',
    ];
    
    uksort($map, function($a, $b) { return strlen($b) - strlen($a); });
    
    return str_ireplace(array_keys($map), array_values($map), $string);
}
?>
