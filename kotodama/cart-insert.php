<?php

require 'session_config.php';
require 'functions.php';

if (!isset($_SESSION['user'])) {
    header('Location: login-input.php'); 
    exit;
}

// CSRF Protection for POST requests
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !csrf_validate()) {
    header('Location: _index.php?error=csrf');
    exit;
}

$book_id = isset($_POST['book_id']) ? (int)$_POST['book_id'] : (isset($_GET['book_id']) ? (int)$_GET['book_id'] : 0);
$quantity = isset($_POST['quantity']) ? (int)$_POST['quantity'] : 1;

if ($book_id <= 0) {
    header('Location: _index.php');
    exit;
}

try {
    $pdo = new PDO('mysql:host=localhost;dbname=kotodama;charset=utf8', 'kotodama_user', 'kotodama_pass', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $sql = $pdo->prepare('SELECT book_id, title, price, cover_image_url FROM books WHERE book_id = :id');
    $sql->execute([':id' => $book_id]);
    $book = $sql->fetch();
} catch (Exception $e) {
    $book = false;
}

if (!$book) {
    header('Location: _index.php');
    exit;
}

$userId = (int)($_SESSION['user']['id'] ?? 0);

error_log('cart-insert.php: userId=' . $userId . ', book_id=' . $book_id . ', quantity=' . $quantity);

if (!$userId) {
    error_log('cart-insert.php: ERROR - userId is 0 or not set');
    header('Location: _index.php');
    exit;
}

try {
    $stmt = $pdo->prepare('SELECT quantity FROM cart WHERE user_id = ? AND book_id = ?');
    $stmt->execute([$userId, $book_id]);
    $existing = $stmt->fetch();
    
    if ($existing) {
        $newQty = $existing['quantity'] + max(1, $quantity);
        $stmt = $pdo->prepare('UPDATE cart SET quantity = ?, updated_at = CURRENT_TIMESTAMP WHERE user_id = ? AND book_id = ?');
        $stmt->execute([$newQty, $userId, $book_id]);
        error_log('cart-insert.php: Updated quantity to ' . $newQty);
    } else {
        $stmt = $pdo->prepare('INSERT INTO cart (user_id, book_id, quantity, created_at, updated_at) VALUES (?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)');
        $stmt->execute([$userId, $book_id, max(1, $quantity)]);
        error_log('cart-insert.php: Inserted new item');
    }
} catch (Exception $e) {
    error_log('cart-insert.php: ERROR: ' . $e->getMessage());
}

header('Location: cart.php');
exit;
?>