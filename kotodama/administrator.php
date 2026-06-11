<?php
// セッションの開始
session_start();
// セッション設定ファイル（session_config.php）を読み込む
require 'session_config.php';

// 管理者権限チェック
// セッションに 'user' が存在しない、または 'user' の 'role' が 1（管理者）ではない場合、アクセスを拒否
if (!isset($_SESSION['user']) || ($_SESSION['user']['role'] ?? 0) != 1) {
    // アクセス拒否のHTMLを出力して処理を終了
    echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>アクセス拒否</title><link rel="stylesheet" href="css/style.css"></head><body>';
    require '_header.php'; // ヘッダー部分を読み込み
    echo '<div style="text-align:center;padding:100px 20px;"><h1>🚫 アクセスが拒否されました</h1><p style="color:#666;">このページは管理者権限を持つユーザーのみアクセスできます。</p><a href="login-input.php" style="color:#5B3256;">ログインページへ</a></div></body></html>';
    exit;
}

// データベース接続設定
// MySQLのホスト、データベース名、ユーザー名、パスワードを指定してPDOオブジェクトを生成
$pdo = new PDO('mysql:host=localhost;dbname=kotodama;charset=utf8', 'kotodama_user', 'kotodama_pass');
// エラーモードを例外処理に設定（SQL実行エラー時にPDOExceptionをスロー）
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// AJAX: レビューの評価を更新（管理者インライン編集）
if (isset($_GET['action']) && $_GET['action'] === 'update_rating') {
    header('Content-Type: application/json');
    try {
        $id = (int)$_POST['review_id'];
        $val = (int)$_POST['rating'];
        
        // UPDATE文を実行（カラム名が reviews / rating / review_id であることを想定）
        $stmt = $pdo->prepare("UPDATE reviews SET rating = ? WHERE review_id = ?");
        $success = $stmt->execute([$val, $id]);
        
        echo json_encode(['success' => $success]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit; // これ以降のHTML出力を遮断し、純粋なJSONのみを返却
}

// ユーザーのuser_uuidが存在し、データが入力されていることを確認（PHPでの一回限りの移行）
try {
    $r = $pdo->query("SELECT COUNT(*) AS cnt FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'user_uuid'")->fetch(PDO::FETCH_ASSOC);
    if (empty($r['cnt'])) {
        // カラムを追加（最初はNULL可能）、既存の行にUUID()でデータを入力し、NOT NULLにしてユニークインデックスを追加
        $pdo->exec("ALTER TABLE users ADD COLUMN user_uuid CHAR(36) NULL");
        $pdo->exec("UPDATE users SET user_uuid = UUID() WHERE user_uuid IS NULL OR TRIM(user_uuid) = ''");
        $pdo->exec("ALTER TABLE users MODIFY COLUMN user_uuid CHAR(36) NOT NULL");
        // ユニークキーが存在しない場合に追加
        try { $pdo->exec("ALTER TABLE users ADD UNIQUE KEY (user_uuid)"); } catch (Exception $e) { /* ignore if already exists */ }
        error_log('administrator.php: users.user_uuid column added and populated');
    } else {
        // カラムが存在する場合：空白の値が残らないようにし、ユニークキーが欠けている場合は追加を試行
        try {
            $updated = $pdo->exec("UPDATE users SET user_uuid = UUID() WHERE user_uuid IS NULL OR TRIM(user_uuid) = ''");
            if ($updated !== false && $updated > 0) {
                error_log("administrator.php: users.user_uuid blank entries populated rows={$updated}");
            }
        } catch (Exception $inner) {
            error_log('administrator.php: failed populating blank user_uuid: ' . $inner->getMessage());
        }
        try { $pdo->exec("ALTER TABLE users ADD UNIQUE KEY (user_uuid)"); } catch (Exception $e) { /* ignore if already exists or duplicate conflict */ }
    }
} catch (Exception $e) {
    // 移行を実行できない場合（権限、テーブル欠如など）、ログを記録し、管理者UIは数値IDで動作し続ける
    error_log('administrator.php: users UUID migration failed: ' . $e->getMessage());
} 

// AJAX: 表紙アップロードエンドポイント（administrator.php?action=ajax_upload_cover）
if (isset($_GET['action']) && $_GET['action'] === 'ajax_upload_cover') {
    header('Content-Type: application/json');
    try {
        // 診断用のログファイルを初期化
        $logDir = __DIR__ . '/logs';
        if (!is_dir($logDir)) @mkdir($logDir, 0755, true);
        $logFile = $logDir . '/upload_debug.log';
        @file_put_contents($logFile, date('Y-m-d H:i:s') . " - AJAX upload start - method={$_SERVER['REQUEST_METHOD']} files=" . print_r(array_keys($_FILES), true) . "\n", FILE_APPEND | LOCK_EX);

        // POSTでファイルが存在する必要がある
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            @file_put_contents($logFile, date('Y-m-d H:i:s') . " - Invalid request method\n", FILE_APPEND | LOCK_EX);
            echo json_encode(['success' => false, 'message' => 'Invalid request method']);
            exit;
        }
        if (empty($_FILES['cover_image_file'])) {
            @file_put_contents($logFile, date('Y-m-d H:i:s') . " - No file sent\n", FILE_APPEND | LOCK_EX);
            echo json_encode(['success' => false, 'message' => 'ファイルが送信されていません']);
            exit;
        }

    $file = $_FILES['cover_image_file'];
    // 診断用のPOSTとファイルメタデータをログ
    @file_put_contents($logFile, date('Y-m-d H:i:s') . " - AJAX: POST=" . print_r($_POST, true) . " FILE_META=" . print_r(['name'=>$file['name'] ?? null,'type'=>$file['type'] ?? null,'size'=>$file['size'] ?? null,'tmp'=>$file['tmp_name'] ?? null], true) . "\n", FILE_APPEND | LOCK_EX);

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $err = (int)$file['error'];
        $errMsg = 'アップロードエラー: ' . $err;
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
            $errMsg = 'ファイルサイズが許容値を超えています (upload_max_filesize=' . ini_get('upload_max_filesize') . ', post_max_size=' . ini_get('post_max_size') . ')';
        } elseif ($err === UPLOAD_ERR_PARTIAL) {
            $errMsg = 'ファイルが一部しかアップロードされていません';
        } elseif ($err === UPLOAD_ERR_NO_FILE) {
            $errMsg = 'ファイルが選択されていません';
        } elseif ($err === UPLOAD_ERR_NO_TMP_DIR) {
            $errMsg = '一時フォルダが見つかりません';
        } elseif ($err === UPLOAD_ERR_CANT_WRITE) {
            $errMsg = 'サーバーにファイルを書き込めませんでした';
        } elseif ($err === UPLOAD_ERR_EXTENSION) {
            $errMsg = '拡張モジュールによってアップロードが中断されました';
        }
        @file_put_contents($logFile, date('Y-m-d H:i:s') . " - AJAX UPLOAD ERROR - code={$err} msg={$errMsg} FILE: " . print_r($file, true) . "\n", FILE_APPEND | LOCK_EX);
        echo json_encode(['success' => false, 'message' => $errMsg, 'code' => $err, 'post' => $_POST, 'file_info' => ['name'=>$file['name'] ?? null,'type'=>$file['type'] ?? null,'size'=>$file['size'] ?? null]]);
        exit;
    }

    $tmp = $file['tmp_name'];
    if (!is_uploaded_file($tmp)) {
        @file_put_contents($logFile, date('Y-m-d H:i:s') . " - AJAX: not an uploaded file tmp={$tmp}\n", FILE_APPEND | LOCK_EX);
        echo json_encode(['success' => false, 'message' => '不正なアップロードファイルです']);
        exit;
    }

    // finfoを使用して画像のMIMEタイプを検出（getimagesizeなし）
    $finfo = @finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? @finfo_file($finfo, $tmp) : null;
    if ($finfo) @finfo_close($finfo);
    $mime_map = [
        'image/jpeg' => IMAGETYPE_JPEG,
        'image/png'  => IMAGETYPE_PNG,
        'image/gif'  => IMAGETYPE_GIF,
        'image/webp' => IMAGETYPE_WEBP,
        'image/avif' => defined('IMAGETYPE_AVIF') ? IMAGETYPE_AVIF : null,
    ];
    if (!$mime || !isset($mime_map[$mime]) || $mime_map[$mime] === null) {
        @file_put_contents($logFile, date('Y-m-d H:i:s') . " - AJAX: finfo failed or unsupported mime - mime=" . ($mime ?? 'null') . " tmp={$tmp}\n", FILE_APPEND | LOCK_EX);
        echo json_encode(['success' => false, 'message' => '有効な画像ファイルではありません', 'details' => '未対応の画像形式または破損ファイルです']);
        exit;
    }
    $detectedType = $mime_map[$mime];

    $allowed = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP];
    if (defined('IMAGETYPE_AVIF')) $allowed[] = IMAGETYPE_AVIF;
    if (!in_array($detectedType, $allowed)) {
        $typeName = image_type_to_extension($detectedType, false) ?: 'unknown';
        @file_put_contents($logFile, date('Y-m-d H:i:s') . " - AJAX: image type not allowed - type={$typeName}\n", FILE_APPEND | LOCK_EX);
        echo json_encode(['success' => false, 'message' => '対応している画像形式は JPG, PNG, GIF, WEBP' . (defined('IMAGETYPE_AVIF') ? ', AVIF' : '') . ' です', 'details' => 'detected=' . $typeName]);
        exit;
    }

    // 検出されたMIMEタイプに一致する場合、元のファイル拡張子を優先（予期せぬ変換を防ぐ）
    $orig_ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
    $ext = image_type_to_extension($detectedType, false);
    $ext_map = [
        IMAGETYPE_JPEG => ['jpg','jpeg'],
        IMAGETYPE_PNG => ['png'],
        IMAGETYPE_GIF => ['gif'],
        IMAGETYPE_WEBP => ['webp'],
    ];
    if (defined('IMAGETYPE_AVIF')) $ext_map[IMAGETYPE_AVIF] = ['avif'];
    if ($orig_ext && isset($ext_map[$detectedType]) && in_array($orig_ext, $ext_map[$detectedType], true)) {
    $ext = $orig_ext;
        $ext = $orig_ext;
    }
    $name = time() . '_' . bin2hex(random_bytes(6)) . '.' . $ext; 
    // 画像用のファイルシステムディレクトリ（URLではない）
    $imagesDir = __DIR__ . '/images';
    if (!is_dir($imagesDir)) {
        if (!@mkdir($imagesDir, 0755, true)) {
            @file_put_contents($logFile, date('Y-m-d H:i:s') . " - AJAX: mkdir failed for {$imagesDir}\n", FILE_APPEND | LOCK_EX);
            echo json_encode(['success' => false, 'message' => 'サーバーのディレクトリ作成に失敗しました']);
            exit;
        }
    }
    if (!is_writable($imagesDir)) {
        @file_put_contents($logFile, date('Y-m-d H:i:s') . " - AJAX: imagesDir not writable: {$imagesDir}\n", FILE_APPEND | LOCK_EX);
        echo json_encode(['success' => false, 'message' => 'サーバーの権限設定によりファイルを保存できませんでした']);
        exit;
    }
    // フロントエンドに返されるURLパス（DBに完全URLとして保存）
    $destRel = 'images/' . $name;
    $dest = $imagesDir . '/' . $name;
    $destFullUrl = rtrim(getBaseUrl(), '/') . '/' . $destRel; 

    // move_uploaded_fileを試行し、次にcopy、最後にfile_get_contents書き込み
    $saved = false;
    if (is_uploaded_file($tmp)) {
        if (move_uploaded_file($tmp, $dest)) $saved = true;
    }
    if (!$saved && @copy($tmp, $dest)) $saved = true;
    if (!$saved) {
        $content = @file_get_contents($tmp);
        if ($content !== false && @file_put_contents($dest, $content) !== false) $saved = true;
    }

    if (!$saved) {
        $details = 'size=' . ((int)$file['size'] ?? 0) . ' type=' . ($file['type'] ?? '') . ' tmp=' . ($tmp ?? '') . ' upload_max_filesize=' . ini_get('upload_max_filesize') . ' post_max_size=' . ini_get('post_max_size');
        $disk_free = @disk_free_space(__DIR__) ?: null;
        $lastErr = error_get_last();
        @file_put_contents($logFile, date('Y-m-d H:i:s') . " - AJAX SAVE FAILED - tmp={$tmp} dest={$dest} DETAILS: {$details} DISK_FREE: " . ($disk_free !== null ? number_format($disk_free) : 'unknown') . " LAST_ERR: " . print_r($lastErr, true) . " FILE: " . print_r($file, true) . "\n", FILE_APPEND | LOCK_EX);
        echo json_encode([
            'success' => false,
            'message' => 'ファイル保存に失敗しました（サーバー）',
            'details' => $details,
            'post' => $_POST,
            'file_info' => ['name'=>$file['name'] ?? null,'type'=>$file['type'] ?? null,'size'=>$file['size'] ?? null],
            'disk_free_space' => $disk_free,
            'images_dir_writable' => is_writable($imagesDir),
            'last_error' => $lastErr
        ]);
        exit;
    }
    @chmod($dest, 0644);
    @file_put_contents($logFile, date('Y-m-d H:i:s') . " - AJAX: file saved ok dest={$dest}\n", FILE_APPEND | LOCK_EX);

    // book_idまたはcampaign_idが提供された場合、対応するテーブルを即座に更新
    $book_id = isset($_POST['book_id']) ? (int)$_POST['book_id'] : 0;
    $campaign_id = isset($_POST['campaign_id']) ? (int)$_POST['campaign_id'] : 0;
    $db_updated = null; $db_rows = 0; $db_message = null; $updated_table = null;
    if ($book_id) {
        try {
            $stmt = $pdo->prepare('UPDATE books SET cover_image_url = ? WHERE book_id = ?');
            $stmt->execute([$destFullUrl, $book_id]);
            $db_rows = $stmt->rowCount();
            $db_updated = $db_rows > 0;
            $updated_table = 'books';
            @file_put_contents($logFile, date('Y-m-d H:i:s') . " - AJAX: DB UPDATE - book_id={$book_id} rows={$db_rows} cover={$destFullUrl}\n", FILE_APPEND | LOCK_EX);
            if (!$db_updated) {
                $db_message = 'DB 更新は行われませんでした（該当レコードが無い可能性）';
                @file_put_contents($logFile, date('Y-m-d H:i:s') . " - AJAX: DB UPDATE WARNING - book_id={$book_id} no rows affected\n", FILE_APPEND | LOCK_EX);
            }
        } catch (Exception $e) {
            $db_message = $e->getMessage();
            @file_put_contents($logFile, date('Y-m-d H:i:s') . " - AJAX: DB UPDATE ERROR - book_id={$book_id} error=" . $e->getMessage() . "\n", FILE_APPEND | LOCK_EX);
            echo json_encode(['success' => false, 'message' => 'DB更新エラー: ' . $e->getMessage(), 'details' => $e->getMessage(), 'db_updated' => false, 'db_rows' => 0]);
            exit;
        }
    } elseif ($campaign_id) {
        try {
            $stmt = $pdo->prepare('UPDATE campaigns SET image_url = ? WHERE campaign_id = ?');
            $stmt->execute([$destFullUrl, $campaign_id]);
            $db_rows = $stmt->rowCount();
            $db_updated = $db_rows > 0;
            $updated_table = 'campaigns';
            @file_put_contents($logFile, date('Y-m-d H:i:s') . " - AJAX: DB UPDATE - campaign_id={$campaign_id} rows={$db_rows} image={$destFullUrl}\n", FILE_APPEND | LOCK_EX);
            if (!$db_updated) {
                $db_message = 'DB 更新は行われませんでした（該当レコードが無い可能性）';
                @file_put_contents($logFile, date('Y-m-d H:i:s') . " - AJAX: DB UPDATE WARNING - campaign_id={$campaign_id} no rows affected\n", FILE_APPEND | LOCK_EX);
            }
        } catch (Exception $e) {
            $db_message = $e->getMessage();
            @file_put_contents($logFile, date('Y-m-d H:i:s') . " - AJAX: DB UPDATE ERROR - campaign_id={$campaign_id} error=" . $e->getMessage() . "\n", FILE_APPEND | LOCK_EX);
            echo json_encode(['success' => false, 'message' => 'DB更新エラー: ' . $e->getMessage(), 'details' => $e->getMessage(), 'db_updated' => false, 'db_rows' => 0]);
            exit;
        }
    } else {
        @file_put_contents($logFile, date('Y-m-d H:i:s') . " - AJAX: no book_id or campaign_id provided, skipping DB update\n", FILE_APPEND | LOCK_EX);
    }

    @file_put_contents($logFile, date('Y-m-d H:i:s') . " - AJAX upload complete - dest={$destFullUrl}\n", FILE_APPEND | LOCK_EX);

    echo json_encode([
        'success' => true,
        'message' => 'アップロード完了',
        'cover_url' => $destFullUrl,
        'db_updated' => $db_updated,
        'db_rows' => $db_rows,
        'db_message' => $db_message,
        'post' => $_POST,
        'file_info' => ['name'=>$file['name'] ?? null,'type'=>$file['type'] ?? null,'size'=>$file['size'] ?? null]
    ]);
    exit;
    } catch (Exception $e) {
        // 予期せぬ例外をキャッチし、JSONを返す（HTML/500レスポンスを避ける）
        @file_put_contents(__DIR__ . '/logs/upload_debug.log', date('Y-m-d H:i:s') . " - AJAX EXCEPTION: " . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n", FILE_APPEND | LOCK_EX);
        $msg = 'サーバー内部エラーが発生しました';
        echo json_encode(['success' => false, 'message' => $msg, 'exception' => $e->getMessage()]);
        exit;
    }
}

// AJAX: 書籍情報の診断を取得
if (isset($_GET['action']) && $_GET['action'] === 'get_book_info') {
    header('Content-Type: application/json');
    $book_id = (int)($_GET['book_id'] ?? 0);
    if (!$book_id) { echo json_encode(['success' => false, 'message' => 'book_id が指定されていません']); exit; }
    try {
        $stmt = $pdo->prepare('SELECT * FROM books WHERE book_id = ?');
        $stmt->execute([$book_id]);
        $book = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$book) { echo json_encode(['success' => false, 'message' => '該当する書籍が見つかりません']); exit; }
        // 付随するジャンルIDを取得（編集モーダルやAPI用）
        $stmtGenres = $pdo->prepare('SELECT genre_id FROM book_genres WHERE book_id = ?');
        $stmtGenres->execute([$book_id]);
        $book['genre_ids'] = $stmtGenres->fetchAll(PDO::FETCH_COLUMN);
        $cover_rel = $book['cover_image_url'] ?? '';
        $cover_path = $cover_rel ? (__DIR__ . '/' . ltrim($cover_rel, '/')) : '';
        $cover_exists = $cover_path ? file_exists($cover_path) : false;
        echo json_encode(['success' => true, 'book' => $book, 'cover_file_exists' => $cover_exists, 'cover_file_path' => $cover_path]);
        exit;
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'DBエラー: ' . $e->getMessage()]); exit;
    }
}

// AJAX: 郵便番号から住所を検索（全国の郵便番号CSVを参照）
if (isset($_GET['action']) && $_GET['action'] === 'lookup_postal') {
    header('Content-Type: application/json; charset=UTF-8');
    try {
        $postal = trim($_POST['postal'] ?? $_GET['postal'] ?? '');
        $digits = preg_replace('/\D/', '', $postal);
        if ($digits === '') { echo json_encode(['success' => false, 'message' => '郵便番号を入力してください']); exit; }

        $csv = __DIR__ . '<csv>全国の郵便番号.csv';
        if (!is_readable($csv)) { echo json_encode(['success' => false, 'message' => '郵便番号データが利用できません']); exit; }

        $found = null;
        $fh = fopen($csv, 'r');
        if ($fh) {
            while (($line = fgets($fh)) !== false) {
                $cols = str_getcsv($line);
                // CSV columns: [0]=pref_code?, [1]=3-digit, [2]=7-digit, [3]=kana prefecture, [4]=kana city, [5]=kana town, [6]=prefecture, [7]=city, [8]=town
                $code7 = isset($cols[2]) ? preg_replace('/\D/', '', trim($cols[2])) : '';
                $code3 = isset($cols[1]) ? preg_replace('/\D/', '', trim($cols[1])) : '';
                if (strlen($digits) === 7 && $code7 === $digits) {
                    $found = [
                        'prefecture' => $cols[6] ?? '',
                        'city' => $cols[7] ?? '',
                        'town' => $cols[8] ?? ''
                    ];
                    break;
                }
                if (strlen($digits) === 3 && $code3 === $digits) {
                    // 3桁検索は最初の一致を返す（必要なら複数候補を返す拡張可）
                    $found = [
                        'prefecture' => $cols[6] ?? '',
                        'city' => $cols[7] ?? '',
                        'town' => $cols[8] ?? ''
                    ];
                    break;
                }
            }
            fclose($fh);
        }

        if ($found) {
            echo json_encode(['success' => true, 'data' => $found]);
        } else {
            echo json_encode(['success' => false, 'message' => '該当する住所が見つかりませんでした']);
        }
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'サーバーエラー: ' . $e->getMessage()]);
    }
    exit;
}

// AJAX: レビューの評価を更新（管理者インライン編集）
if (isset($_GET['action']) && $_GET['action'] === 'update_review_rating') {
    header('Content-Type: application/json');
    $review_id = (int)($_POST['review_id'] ?? 0);
    $rating = (int)($_POST['rating'] ?? 0);
    if (!$review_id || $rating < 1 || $rating > 5) {
        echo json_encode(['success' => false, 'message' => '無効なパラメータ']);
        exit;
    }
    try {
        $stmt = $pdo->prepare('UPDATE reviews SET rating = ? WHERE review_id = ?');
        $stmt->execute([$rating, $review_id]);
        echo json_encode(['success' => true, 'rating' => $rating]);
        exit;
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit;
    }
}


$message = ''; // 処理結果メッセージを格納する変数
$messageType = ''; // メッセージのタイプ（success, error）を格納する変数

// フォーム送信（POSTリクエスト）の処理
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['command'])) {
    try {
        // POSTされた 'command' に応じて処理を分岐
        switch ($_POST['command']) {
            // 書籍の操作
            case 'book_insert':
                // Detailed validation: collect missing/invalid required fields and report explicitly
                $missing = [];
                $title = trim((string)($_POST['title'] ?? ''));
                $author = trim((string)($_POST['author'] ?? ''));
                $price = $_POST['price'] ?? null;
                if ($title === '') $missing[] = 'タイトル';
                if ($author === '') $missing[] = '著者';
                if (!isset($price) || $price === '' || !is_numeric($price)) $missing[] = '価格(数値)';
                if (!empty($missing)) {
                    $message = implode('、', $missing) . ' を入力してください';
                    $messageType = 'error';
                    break;
                }

                // アップロードされた表紙画像の処理（任意）
                $cover_url = trim($_POST['cover_image_url'] ?? ''); // URLフィールドからの値を取得（Ajaxで既にセットされている場合がある）
                $uploadAttempt = false; $uploadFailed = false;
                // If a cover URL was already provided (via Ajax upload), skip saving an uploaded file to avoid duplication
                if (!empty($cover_url) && isset($_FILES['cover_image_file'])) {
                    error_log('cover upload skipped for book_insert because cover_image_url already provided');
                }

                // Optional file upload handling: only run if a file was actually provided
                if (empty($cover_url) && isset($_FILES['cover_image_file'])) {
                    $file = $_FILES['cover_image_file'];
                    if ($file['error'] !== UPLOAD_ERR_OK && $file['error'] !== UPLOAD_ERR_NO_FILE) {
                        // map error codes to friendly messages
                        $uploadAttempt = true; $code = (int)$file['error'];
                        if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE) {
                            $message = 'ファイルサイズがサーバ設定を超えています (upload_max_filesize=' . ini_get('upload_max_filesize') . ', post_max_size=' . ini_get('post_max_size') . ')';
                        } elseif ($code === UPLOAD_ERR_PARTIAL) {
                            $message = 'ファイルが一部しかアップロードされませんでした';
                        } else {
                        }
                        $messageType = 'error';
                        $uploadFailed = true;
                    } else {
                    if ($file['error'] !== UPLOAD_ERR_OK) {
                        // 無選択の場合は無視（UPLOAD_ERR_NO_FILE）し、その他はエラー表示
                        if ($file['error'] !== UPLOAD_ERR_NO_FILE) {
                            error_log("cover upload error code: {$file['error']} - file: " . print_r($file, true));
                            $messageType = 'error';
                        }
                    } else {
                        $tmp = $file['tmp_name'];

                        if (!is_uploaded_file($tmp)) {
                            error_log("cover upload: tmp file is not an uploaded file: {$tmp} - " . print_r($file, true));
                            $message = '不正なアップロードファイルです';
                            $messageType = 'error';
                        } else {
                            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
                            $mime = $finfo ? @finfo_file($finfo, $tmp) : null;
                            if ($finfo) @finfo_close($finfo);
                            $mime_map = [
                                'image/jpeg' => IMAGETYPE_JPEG,
                                'image/png'  => IMAGETYPE_PNG,
                                'image/gif'  => IMAGETYPE_GIF,
                                'image/webp' => IMAGETYPE_WEBP,
                                'image/avif' => defined('IMAGETYPE_AVIF') ? IMAGETYPE_AVIF : null,
                            ];
                            if (!$mime || !isset($mime_map[$mime]) || $mime_map[$mime] === null) {
                                error_log('cover upload: finfo failed or unsupported mime - tmp=' . $tmp . ' file=' . print_r($file, true) . ' mime=' . ($mime ?? 'null'));
                                $message = '有効な画像ファイルを選択してください';
                                $messageType = 'error';
                            } else {
                                $detected = $mime_map[$mime];
                            // 許可する画像タイプと保存処理
                            $allowed = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP];
                            if (defined('IMAGETYPE_AVIF')) $allowed[] = IMAGETYPE_AVIF;
                            if (!in_array($detected, $allowed)) {
                                $message = '対応している画像形式は JPG, PNG, GIF, WEBP' . (defined('IMAGETYPE_AVIF') ? ', AVIF' : '') . ' です';
                                $messageType = 'error';
                            } else {
                                // Prefer original extension when possible
                                $orig_ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
                                $ext = image_type_to_extension($detected, false);
                                $ext_map = [
                                    IMAGETYPE_JPEG => ['jpg','jpeg'],
                                    IMAGETYPE_PNG => ['png'],
                                    IMAGETYPE_GIF => ['gif'],
                                    IMAGETYPE_WEBP => ['webp'],
                                ];
                                if (defined('IMAGETYPE_AVIF')) $ext_map[IMAGETYPE_AVIF] = ['avif'];
                                if ($orig_ext && isset($ext_map[$detected]) && in_array($orig_ext, $ext_map[$detected], true)) {
                                // --- PHP: 返信処理でFAQ登録 ---
                                if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['command'] ?? '') === 'reply_submit') {
                                    $contact_id = (int)($_POST['contact_id'] ?? 0);
                                    $reply_text = trim($_POST['reply_text'] ?? '');
                                    $add_to_faq = isset($_POST['add_to_faq']) && $_POST['add_to_faq'] == '1';
                                    $faq_text = trim($_POST['faq_text'] ?? '');
                                    // ...既存の返信処理...
                                    if ($add_to_faq && $faq_text !== '') {
                                        $stmt = $pdo->prepare('INSERT INTO faq (question, answer, created_at) VALUES (?, ?, NOW())');
                                        // 問い合わせ内容を質問として登録
                                        $contact = $pdo->prepare('SELECT message FROM contacts WHERE contact_id = ?');
                                        $contact->execute([$contact_id]);
                                        $row = $contact->fetch();
                                        $question = $row ? $row['message'] : '';
                                        $stmt->execute([$question, $faq_text]);
                                    }
                                }
                                    $ext = $orig_ext;
                                }
                                $name = time() . '_' . bin2hex(random_bytes(6)) . '.' . $ext;

                                // images ディレクトリを確実に用意する（存在しなければ作成）
                                $imagesDir = __DIR__ . '/images';
                                if (!is_dir($imagesDir)) mkdir($imagesDir, 0755, true);

                                $destRel = 'images/' . $name; // 相対パスを返す
                                $dest = $imagesDir . '/' . $name; // 絶対パス

                                $saved = false;
                                if (is_uploaded_file($tmp)) {
                                    if (move_uploaded_file($tmp, $dest)) $saved = true;
                                }
                                if (!$saved && @copy($tmp, $dest)) $saved = true;
                                if (!$saved) {
                                    $content = @file_get_contents($tmp);
                                    if ($content !== false && @file_put_contents($dest, $content) !== false) $saved = true;
                                }

                                if ($saved) {
                                    @chmod($dest, 0644);
                                    $cover_url = $destRel; // 成功したらこのURLを使用
                                } else {
                                    $details = 'size=' . ((int)$file['size'] ?? 0) . ' type=' . ($file['type'] ?? '') . ' tmp=' . ($tmp ?? '') . ' upload_max_filesize=' . ini_get('upload_max_filesize') . ' post_max_size=' . ini_get('post_max_size');
                                    error_log("cover image save failed: tmp={$tmp} dest={$dest} : " . print_r($file, true) . ' DETAILS: ' . $details);
                                    // append to local debug log for admin diagnostics
                                    try {
                                        $logDir = __DIR__ . '/logs';
                                                if (!is_dir($logDir)) @mkdir($logDir, 0755, true);
                                                @file_put_contents($logDir . '/upload_debug.log', date('Y-m-d H:i:s') . " - MOVE/COPY/PUT FAILED - tmp={$tmp} dest={$dest} DETAILS: {$details} FILE: " . print_r($file, true) . "\n", FILE_APPEND | LOCK_EX);
                                            } catch (Exception $e) { /* ignore */ }
                                            $message = '画像の保存に失敗しました（サーバー詳細: ' . h($details) . '）';
                                            $messageType = 'error';
                                        }
                                    }
                                }
                            }
                        }
                    }
                }

                // If upload was attempted and failed, abort insert to avoid overwriting DB with bad state
                if (!empty($uploadAttempt) && !empty($uploadFailed)) {
                    // $message already set with the error message
                    break; // exit switch case - do not perform insert
                }

                // Capture synopsis (あらすじ) from the form
                $synopsis = trim($_POST['summary'] ?? '');

                // Ensure next book_id starts at least 293
                try {
                    $row = $pdo->query('SELECT IFNULL(MAX(book_id), 0) AS max_id FROM books')->fetch(PDO::FETCH_ASSOC);
                    $next_id = (int)($row['max_id'] ?? 0) + 1;
                    if ($next_id < 293) {
                        // set AUTO_INCREMENT so the next insert will have id >= 293
                        try { $pdo->exec('ALTER TABLE books AUTO_INCREMENT = 293'); } catch (Exception $e) { error_log('Failed to set books AUTO_INCREMENT: ' . $e->getMessage()); }
                    }
                } catch (Exception $e) {
                    error_log('books id check failed: ' . $e->getMessage());
                }

                // Check if books.book_uuid exists; if so, insert it, otherwise do a fallback insert
                $has_book_uuid = false;
                try {
                    $r = $pdo->query("SELECT COUNT(*) AS cnt FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'books' AND COLUMN_NAME = 'book_uuid'")->fetch(PDO::FETCH_ASSOC);
                    $has_book_uuid = !empty($r['cnt']);
                } catch (Exception $e) {
                    $has_book_uuid = false;
                }

                // Perform insert inside try/catch so we can show a useful error message on failure
                try {
                    // Compute explicit book_id to ensure next book_id is at least 293 (works even if rows were deleted)
                    $r2 = $pdo->query('SELECT IFNULL(MAX(book_id), 0) AS max_id FROM books')->fetch(PDO::FETCH_ASSOC);
                    $new_book_id = max(293, (int)($r2['max_id'] ?? 0) + 1);

                    // Attempt insert, if duplicate book_id occurs due to race, recompute once and retry
                    $attempts = 0;
                    $inserted = false;
                    while (!$inserted && $attempts < 2) {
                        try {
                            if ($has_book_uuid) {
                                $book_uuid = generate_uuid_v4();
                                $stmt = $pdo->prepare('INSERT INTO books (book_id, book_uuid, title, author, title_kana, author_kana, price, category, synopsis, stock_quantity, created_at, cover_image_url) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?)');
                                $stmt->execute([
                                    $new_book_id,
                                    $book_uuid,
                                    $title,
                                    $author,
                                    $_POST['title_kana'] ?? '',
                                    $_POST['author_kana'] ?? '',
                                    (int)$price,
                                    $_POST['category'] ?? 'novel',
                                    $synopsis,
                                    (int)($_POST['stock_quantity'] ?? 10),
                                    $cover_url
                                ]);
                            } else {
                                $stmt = $pdo->prepare('INSERT INTO books (book_id, title, author, title_kana, author_kana, price, category, synopsis, stock_quantity, created_at, cover_image_url) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?)');
                                $stmt->execute([
                                    $new_book_id,
                                    $title,
                                    $author,
                                    $_POST['title_kana'] ?? '',
                                    $_POST['author_kana'] ?? '',
                                    (int)$price,
                                    $_POST['category'] ?? 'novel',
                                    $synopsis,
                                    (int)($_POST['stock_quantity'] ?? 10),
                                    $cover_url
                                ]);
                            }
                            $inserted = true;
                        } catch (Exception $e) {
                            $attempts++;
                            // On duplicate key for book_id, recompute and retry once
                            if ($attempts < 2 && (strpos($e->getMessage(), 'Duplicate') !== false || $e->getCode() === '23000')) {
                                $r2 = $pdo->query('SELECT IFNULL(MAX(book_id), 0) AS max_id FROM books')->fetch(PDO::FETCH_ASSOC);
                                $new_book_id = max(293, (int)($r2['max_id'] ?? 0) + 1);
                                continue;
                            }
                            // rethrow to be handled by outer catch
                            throw $e;
                        }
                    }

                    // ジャンル紐付けの保存（選択されたジャンルがあれば）
                    $selected_genres = $_POST['genres'] ?? [];
                    if (!empty($selected_genres) && is_array($selected_genres)) {
                        $stmtInsBg = $pdo->prepare('INSERT INTO book_genres (book_id, genre_id) VALUES (?, ?)');
                        foreach ($selected_genres as $gid) {
                            $gid = (int)$gid;
                            if ($gid > 0) {
                                try { $stmtInsBg->execute([$new_book_id, $gid]); } catch (Exception $e) { /* ignore individual insert errors */ }
                            }
                        }
                    }

                    $message = '書籍を追加しました';
                    $messageType = 'success';
                    // リダイレクトして最新データを表示
                    header('Location: administrator.php?tab=books&message=' . urlencode($message) . '&messageType=' . urlencode($messageType));
                    exit;
                } catch (Exception $e) {
                    // Log and show DB error so admin can see why insert failed
                    error_log('book_insert failed: ' . $e->getMessage() . ' SQLSTATE=' . $e->getCode());
                    $message = 'エラー: 書籍の追加に失敗しました (' . h($e->getMessage()) . ')';
                    $messageType = 'error';
                }
                break;

            case 'book_update':
                // 必須項目のチェック（書籍ID、タイトル、価格）
                if (!empty($_POST['book_id']) && !empty($_POST['title']) && is_numeric($_POST['price'])) {
                    // 画像ファイルがアップロードされた場合、保存してそのパスを使用
                    $cover_url = trim($_POST['cover_image_url'] ?? ''); // 既存のURLを取得（Ajaxでセットされることがある）
                    $uploadAttempt = false; $uploadFailed = false;

                    // 新しい画像ファイルがアップロードされた場合の処理（ただし既に cover_url がある場合はスキップして複製を防止）
                    if (!empty($cover_url) && isset($_FILES['cover_image_file'])) {
                        error_log('cover upload skipped for book_update because cover_image_url already provided');
                    }
                    if (empty($cover_url) && isset($_FILES['cover_image_file'])) {
                        $file = $_FILES['cover_image_file'];
                        if ($file['error'] !== UPLOAD_ERR_OK && $file['error'] !== UPLOAD_ERR_NO_FILE) {
                            $uploadAttempt = true; $code = (int)$file['error'];
                            if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE) {
                                $message = 'ファイルサイズがサーバ設定を超えています (upload_max_filesize=' . ini_get('upload_max_filesize') . ', post_max_size=' . ini_get('post_max_size') . ')';
                            } elseif ($code === UPLOAD_ERR_PARTIAL) {
                                $message = 'ファイルが一部しかアップロードされませんでした';
                            } else {
                                error_log("cover upload error code: {$file['error']} - file: " . print_r($file, true));
                            }
                            $messageType = 'error';
                            $uploadFailed = true;
                        } else {
                            // ensure tmp is set (file upload temp path)
                            $tmp = $file['tmp_name'];

                            if (!is_uploaded_file($tmp)) {
                                error_log("cover upload: tmp file is not an uploaded file: {$tmp} - " . print_r($file, true));
                                $message = '不正なアップロードファイルです';
                                $messageType = 'error';
                            } else {
                                $finfo = @finfo_open(FILEINFO_MIME_TYPE);
                                $mime = $finfo ? @finfo_file($finfo, $tmp) : null;
                                if ($finfo) @finfo_close($finfo);
                                $mime_map = [
                                    'image/jpeg' => IMAGETYPE_JPEG,
                                    'image/png'  => IMAGETYPE_PNG,
                                    'image/gif'  => IMAGETYPE_GIF,
                                    'image/webp' => IMAGETYPE_WEBP,
                                    'image/avif' => defined('IMAGETYPE_AVIF') ? IMAGETYPE_AVIF : null,
                                ];
                                if (!$mime || !isset($mime_map[$mime]) || $mime_map[$mime] === null) {
                                    error_log('cover upload: finfo failed or unsupported mime - tmp=' . $tmp . ' file=' . print_r($file, true) . ' mime=' . ($mime ?? 'null'));
                                    $message = '有効な画像ファイルを選択してください';
                                    $messageType = 'error';
                                } else {
                                    $detected = $mime_map[$mime];
                                    $allowed = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP];
                                    if (defined('IMAGETYPE_AVIF')) $allowed[] = IMAGETYPE_AVIF;
                                    if (!in_array($detected, $allowed)) {
                                        $message = '対応している画像形式は JPG, PNG, GIF, WEBP' . (defined('IMAGETYPE_AVIF') ? ', AVIF' : '') . ' です';
                                        $messageType = 'error';
                                    } else {
                                        $ext = image_type_to_extension($detected, false);
                                        $name = time() . '_' . bin2hex(random_bytes(6)) . '.' . $ext;

                                        // images ディレクトリを確実に用意する（存在しなければ作成）
                                        $imagesDir = __DIR__ . '/images';
                                        if (!is_dir($imagesDir)) mkdir($imagesDir, 0755, true);

                                        $destRel = 'images/' . $name;
                                        $dest = $imagesDir . '/' . $name;

                                        if (move_uploaded_file($tmp, $dest) || @copy($tmp, $dest)) {
                                            @chmod($dest, 0644);
                                            $cover_url = $destRel; // 新しい画像 URL に更新
                                        } else {
                                            $details = 'size=' . ((int)$file['size'] ?? 0) . ' type=' . ($file['type'] ?? '') . ' tmp=' . ($tmp ?? '') . ' upload_max_filesize=' . ini_get('upload_max_filesize') . ' post_max_size=' . ini_get('post_max_size');
                                            error_log("cover image move/copy failed: tmp={$tmp} dest={$dest} : " . print_r($file, true) . ' DETAILS: ' . $details);
                                            // append to local debug log for admin diagnostics
                                            try {
                                                $logDir = __DIR__ . '/logs';
                                                if (!is_dir($logDir)) @mkdir($logDir, 0755, true);
                                                @file_put_contents($logDir . '/upload_debug.log', date('Y-m-d H:i:s') . " - MOVE/COPY FAILED - tmp={$tmp} dest={$dest} DETAILS: {$details} FILE: " . print_r($file, true) . "\n", FILE_APPEND | LOCK_EX);
                                            } catch (Exception $e) { /* ignore */ }
                                            $message = '画像の保存に失敗しました（サーバー詳細: ' . h($details) . '）';
                                            $messageType = 'error';
                                        }
                                    }
                                }
                            }
                        }
                    }

                    // If upload was attempted and failed, abort update to avoid overwriting unintended state
                    if (!empty($uploadAttempt) && !empty($uploadFailed)) {
                        // $message already set; do not perform update
                        break;
                    }

                    // 書籍更新のSQL準備と実行
                    $stmt = $pdo->prepare('UPDATE books SET title = ?, author = ?, synopsis = ?, price = ?, category = ?, stock_quantity = ?, title_kana = ?, author_kana = ?, cover_image_url = ? WHERE book_id = ?');
                    $stmt->execute([
                        $_POST['title'],
                        $_POST['author'],
                        $_POST['synopsis'] ?? '',
                        (int)$_POST['price'],
                        $_POST['category'] ?? 'novel',
                        (int)($_POST['stock_quantity'] ?? 0),
                        $_POST['title_kana'] ?? '',
                        $_POST['author_kana'] ?? '',
                        $cover_url, // 更新された、または既存の画像パス
                        (int)$_POST['book_id']
                    ]);

                    // ジャンル更新: 既存のリンクを削除してから挿入
                    $book_id = (int)$_POST['book_id'];
                    $stmtDel = $pdo->prepare('DELETE FROM book_genres WHERE book_id = ?');
                    $stmtDel->execute([$book_id]);
                    $selected_genres = $_POST['genres'] ?? [];
                    if (!empty($selected_genres) && is_array($selected_genres)) {
                        $stmtIns = $pdo->prepare('INSERT INTO book_genres (book_id, genre_id) VALUES (?, ?)');
                        foreach ($selected_genres as $gid) {
                            $gid = (int)$gid;
                            if ($gid > 0) {
                                try { $stmtIns->execute([$book_id, $gid]); } catch (Exception $e) { /* ignore individual insert errors */ }
                            }
                        }
                    }

                    $message = '書籍を更新しました';
                    $messageType = 'success';
                    // リダイレクトして最新データを表示
                    header('Location: administrator.php?tab=books&message=' . urlencode($message) . '&messageType=' . urlencode($messageType));
                    exit;
                }
                break;

            case 'book_delete':
                if (!empty($_POST['book_id'])) {
                    $stmt = $pdo->prepare('DELETE FROM books WHERE book_id = ?');
                    $stmt->execute([(int)$_POST['book_id']]);
                    $message = '書籍を削除しました';
                    $messageType = 'success';
                    // リダイレクトして最新データを表示
                    header('Location: administrator.php?tab=books&message=' . urlencode($message) . '&messageType=' . urlencode($messageType));
                    exit;
                }
                break;

            // ユーザーの操作
                case 'user_insert':
                // 必須項目のチェック（ユーザー名、メールアドレス、パスワード）
                if (!empty($_POST['user_name']) && !empty($_POST['email']) && !empty($_POST['password'])) {
                    // $hashed = password_hash($_POST['password'], PASSWORD_DEFAULT); // ハッシュ化を削除
                    $point_balance = (int)($_POST['point_balance'] ?? 0);
                    // Allocate explicit user_id so IDs never go below 31 even after deletions
                    try {
                        $r = $pdo->query('SELECT IFNULL(MAX(user_id), 0) AS max_id FROM users')->fetch(PDO::FETCH_ASSOC);
                        $new_user_id = max(31, ((int)($r['max_id'] ?? 0)) + 1);

                        $attempts = 0;
                        $inserted = false;
                        while (!$inserted && $attempts < 3) {
                            try {
                                // Generate UUID for this user (retry-safe)
                                $user_uuid = generate_uuid_v4();
                                $stmt = $pdo->prepare('INSERT INTO users (user_id, user_name, email, password, role, point_balance, user_uuid, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())');
                                $stmt->execute([
                                    $new_user_id,
                                    $_POST['user_name'],
                                    $_POST['email'],
                                    $_POST['password'], // 入力されたパスワードをそのまま保存
                                    (int)($_POST['role'] ?? 0),
                                    $point_balance,
                                    $user_uuid
                                ]);
                                $inserted = true;
                            } catch (Exception $e) {
                                $attempts++;
                                // On duplicate key (race) recompute and retry once for user_id, and regenerate UUID on subsequent attempts
                                if ($attempts < 3 && (strpos($e->getMessage(), 'Duplicate') !== false || $e->getCode() === '23000')) {
                                    // recompute new user_id for possible race condition
                                    try { $r = $pdo->query('SELECT IFNULL(MAX(user_id), 0) AS max_id FROM users')->fetch(PDO::FETCH_ASSOC); $new_user_id = max(31, ((int)($r['max_id'] ?? 0)) + 1); } catch (Exception $re) { /* ignore */ }
                                    continue;
                                }
                                throw $e;
                            }
                        }

                        // 初期ポイントが設定されている場合、ポイント履歴に記録して一貫性を保つ
                        if (!empty($inserted) && $point_balance > 0) {
                            try {
                                $stmt = $pdo->prepare('INSERT INTO point_history (user_id, point_change, reason, created_at) VALUES (?, ?, ?, NOW())');
                                $stmt->execute([$new_user_id, $point_balance, '新規ユーザー付与の初期ポイント']);
                            } catch (Exception $e) {
                                error_log('administrator.php: failed to insert initial point_history for user_id=' . $new_user_id . ' error=' . $e->getMessage());
                            }
                        }

                        // 新規ユーザーの住所が入力されていれば user_addresses に挿入
                        try {
                            $addr_postal = trim($_POST['address_postal_code'] ?? '');
                            $addr_pref = trim($_POST['address_prefecture'] ?? '');
                            $addr_city = trim($_POST['address_city'] ?? '');
                            $addr_street = trim($_POST['address_street_address'] ?? '');
                            $addr_build = trim($_POST['address_building_name'] ?? '');
                            $addr_phone = trim($_POST['address_phone_number'] ?? '');
                            $anyAddr = (strlen($addr_postal . $addr_pref . $addr_city . $addr_street . $addr_build . $addr_phone) > 0);
                            if (!empty($inserted) && $anyAddr) {
                                $stmt = $pdo->prepare('INSERT INTO user_addresses (user_id, postal_code, prefecture, city, street_address, building_name, phone_number) VALUES (?, ?, ?, ?, ?, ?, ?)');
                                $stmt->execute([$new_user_id, $addr_postal, $addr_pref, $addr_city, $addr_street, $addr_build, $addr_phone]);
                            }
                        } catch (Exception $e) {
                            error_log('administrator.php: failed to insert user_address for user_id=' . $new_user_id . ' error=' . $e->getMessage());
                        }

                        $message = 'ユーザーを追加しました';
                        $messageType = 'success';
                    } catch (Exception $e) {
                        $message = 'エラー: ユーザーの追加に失敗しました (' . h($e->getMessage()) . ')';
                        $messageType = 'error';
                    }
                } else {
                    $message = '必須項目を入力してください';
                    $messageType = 'error';
                }
                break;
    case 'user_update':
                // 必須項目のチェック（ユーザーID、ユーザー名、メールアドレス）
                if (!empty($_POST['user_id']) && !empty($_POST['user_name']) && !empty($_POST['email'])) {
                    $user_id = (int)$_POST['user_id'];
                    $point_balance = (int)($_POST['point_balance'] ?? 0);

                    // 変更前のポイント残高を取得して差分を記録できるようにする
                    $stmt = $pdo->prepare('SELECT point_balance FROM users WHERE user_id = ?');
                    $stmt->execute([$user_id]);
                    $old_balance = (int)$stmt->fetchColumn();

                    if (!empty($_POST['password'])) {
                        // パスワードが入力された場合、ハッシュ化せずにそのまま更新
                        $stmt = $pdo->prepare('UPDATE users SET user_name = ?, email = ?, password = ?, role = ?, point_balance = ? WHERE user_id = ?');
                        $stmt->execute([
                            $_POST['user_name'],
                            $_POST['email'],
                            $_POST['password'], // 入力されたパスワードをそのまま保存
                            (int)($_POST['role'] ?? 0),
                            $point_balance,
                            $user_id
                        ]);
                    } else {
                        // パスワードが空の場合、パスワード以外の項目を更新
                        $stmt = $pdo->prepare('UPDATE users SET user_name = ?, email = ?, role = ?, point_balance = ? WHERE user_id = ?');
                        $stmt->execute([
                            $_POST['user_name'],
                            $_POST['email'],
                            (int)($_POST['role'] ?? 0),
                            $point_balance,
                            $user_id
                        ]);
                    }

                    // ポイント差分を point_history に記録（差分がある場合のみ）
                    $delta = $point_balance - $old_balance;
                    if ($delta !== 0) {
                        try {
                            $stmt = $pdo->prepare('INSERT INTO point_history (user_id, point_change, reason, created_at) VALUES (?, ?, ?, NOW())');
                            $reason = '管理者によるポイント調整';
                            $stmt->execute([$user_id, $delta, $reason]);
                        } catch (Exception $e) {
                            // ログのみ出力して処理は継続（UIは成功扱いにして詳細はログで確認可能）
                            error_log('administrator.php: failed to insert point_history for user_id=' . $user_id . ' error=' . $e->getMessage());
                        }
                    }

                    // 住所の更新/挿入/削除処理（address_id があれば INSERT ... ON DUPLICATE KEY UPDATE を使用）
                    try {
                        $addr_postal = trim($_POST['address_postal_code'] ?? '');
                        $addr_pref = trim($_POST['address_prefecture'] ?? '');
                        $addr_city = trim($_POST['address_city'] ?? '');
                        $addr_street = trim($_POST['address_street_address'] ?? ($_POST['address_street'] ?? ''));
                        $addr_build = trim($_POST['address_building_name'] ?? '');
                        $addr_phone = trim($_POST['address_phone_number'] ?? '');
                        $addr_id = !empty($_POST['address_id']) ? (int)$_POST['address_id'] : 0;
                        $anyAddr = (strlen($addr_postal . $addr_pref . $addr_city . $addr_street . $addr_build . $addr_phone) > 0);

                        if (!$anyAddr) {
                            // 何も入力されていなければ既存住所があれば削除
                            if ($addr_id) {
                                $stmt = $pdo->prepare('DELETE FROM user_addresses WHERE address_id = ? AND user_id = ?');
                                $stmt->execute([$addr_id, $user_id]);
                            }
                        } else {
                            if ($addr_id) {
                                // address_id が指定されている場合はそれをキーに UPSERT
                                $stmt = $pdo->prepare('INSERT INTO user_addresses (address_id, user_id, postal_code, prefecture, city, street_address, building_name, phone_number) VALUES (?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE postal_code = VALUES(postal_code), prefecture = VALUES(prefecture), city = VALUES(city), street_address = VALUES(street_address), building_name = VALUES(building_name), phone_number = VALUES(phone_number)');
                                $stmt->execute([$addr_id, $user_id, $addr_postal, $addr_pref, $addr_city, $addr_street, $addr_build, $addr_phone]);
                            } else {
                                // address_id が無ければ既存の user_id の住所を探してあればそれをUPSERT、無ければ INSERT
                                $stmtFind = $pdo->prepare('SELECT address_id FROM user_addresses WHERE user_id = ? LIMIT 1');
                                $stmtFind->execute([$user_id]);
                                $existing = $stmtFind->fetchColumn();
                                if ($existing) {
                                    $stmt = $pdo->prepare('INSERT INTO user_addresses (address_id, user_id, postal_code, prefecture, city, street_address, building_name, phone_number) VALUES (?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE postal_code = VALUES(postal_code), prefecture = VALUES(prefecture), city = VALUES(city), street_address = VALUES(street_address), building_name = VALUES(building_name), phone_number = VALUES(phone_number)');
                                    $stmt->execute([(int)$existing, $user_id, $addr_postal, $addr_pref, $addr_city, $addr_street, $addr_build, $addr_phone]);
                                } else {
                                    $stmt = $pdo->prepare('INSERT INTO user_addresses (user_id, postal_code, prefecture, city, street_address, building_name, phone_number) VALUES (?, ?, ?, ?, ?, ?, ?)');
                                    $stmt->execute([$user_id, $addr_postal, $addr_pref, $addr_city, $addr_street, $addr_build, $addr_phone]);
                                }
                            }
                        }
                    } catch (Exception $e) {
                        error_log('administrator.php: failed to upsert user_address for user_id=' . $user_id . ' error=' . $e->getMessage());
                    }

                    $message = 'ユーザーを更新しました';
                    if ($delta > 0) $message .= ' (ポイント +' . number_format($delta) . ')';
                    elseif ($delta < 0) $message .= ' (ポイント ' . number_format($delta) . ')';
                    $messageType = 'success';
                }
                break;
            case 'user_delete':
                if (!empty($_POST['user_id'])) {
                    $user_id = (int)$_POST['user_id'];
                    try {
                        // 関連レコードを先に削除（順序重要）
                        $pdo->prepare('DELETE FROM campaign_entries WHERE user_id = ?')->execute([$user_id]);
                        $pdo->prepare('DELETE FROM point_history WHERE user_id = ?')->execute([$user_id]);
                        $pdo->prepare('DELETE FROM user_coupons WHERE user_id = ?')->execute([$user_id]);
                        
                        // ordersに関連するものを削除
                        $stmt_order = $pdo->prepare('SELECT order_id FROM orders WHERE buyer_id = ?');
                        $stmt_order->execute([$user_id]);
                        $order_ids = $stmt_order->fetchAll(PDO::FETCH_COLUMN);
                        if (!empty($order_ids)) {
                            $placeholders = str_repeat('?,', count($order_ids) - 1) . '?';
                            $pdo->prepare("DELETE FROM order_items WHERE order_id IN ($placeholders)")->execute($order_ids);
                        }
                        $pdo->prepare('DELETE FROM orders WHERE buyer_id = ?')->execute([$user_id]);
                        
                        // reading_logsとreviewsはorder_item_idを参照するので、order_items削除後に
                        $pdo->prepare('DELETE FROM reading_logs WHERE user_id = ?')->execute([$user_id]);
                        $pdo->prepare('DELETE FROM reviews WHERE user_id = ?')->execute([$user_id]);
                        
                        // carts, favorites, user_addresses はCASCADEで自動削除
                        $stmt = $pdo->prepare('DELETE FROM users WHERE user_id = ?');
                        $stmt->execute([$user_id]);
                        $message = 'ユーザーを削除しました';
                        $messageType = 'success';
                    } catch (Exception $e) {
                        $message = 'ユーザー削除エラー: ' . $e->getMessage();
                        $messageType = 'error';
                    }
                }
                break;

            // お問い合わせ操作
            case 'contact_delete':
                if (!empty($_POST['contact_id'])) {
                    $stmt = $pdo->prepare('DELETE FROM contacts WHERE contact_id = ?');
                    $stmt->execute([(int)$_POST['contact_id']]);
                    $message = 'お問い合わせを削除しました';
                    $messageType = 'success';
                }
                break;

            // 管理者による不適切削除＋資産没収
            case 'delete_and_penalize':
                $target = $_POST['penalize_target'] ?? null;
                $pid = !empty($_POST['penalize_id']) ? (int)$_POST['penalize_id'] : 0;
                if ($target && $pid) {
                    try {
                        $pdo->beginTransaction();
                        $affected_user_id = null;

                        if ($target === 'review') {
                            // find user_id for review
                            $stmt = $pdo->prepare('SELECT user_id FROM reviews WHERE review_id = ? LIMIT 1');
                            $stmt->execute([$pid]);
                            $affected_user_id = (int)$stmt->fetchColumn();

                            // delete review
                            $stmt = $pdo->prepare('DELETE FROM reviews WHERE review_id = ?');
                            $stmt->execute([$pid]);
                        } elseif ($target === 'contact') {
                            // find email for contact and map to user
                            $stmt = $pdo->prepare('SELECT email FROM contacts WHERE contact_id = ? LIMIT 1');
                            $stmt->execute([$pid]);
                            $email = $stmt->fetchColumn();
                            if ($email) {
                                $stmt = $pdo->prepare('SELECT user_id FROM users WHERE email = ? LIMIT 1');
                                $stmt->execute([$email]);
                                $u = $stmt->fetchColumn();
                                if ($u) $affected_user_id = (int)$u;
                            }

                            // delete contact
                            $stmt = $pdo->prepare('DELETE FROM contacts WHERE contact_id = ?');
                            $stmt->execute([$pid]);
                        }

                        if ($affected_user_id) {
                            // lock and read current points (for record only)
                            $stmt = $pdo->prepare('SELECT point_balance FROM users WHERE user_id = ? FOR UPDATE');
                            $stmt->execute([$affected_user_id]);
                            $old = (int)$stmt->fetchColumn();

                            // Set account to inactive (freeze); do NOT change point_balance
                            $stmt = $pdo->prepare('UPDATE users SET is_active = 0 WHERE user_id = ?');
                            $stmt->execute([$affected_user_id]);

                            // Mark user's coupons as frozen (do not delete)
                            $stmt = $pdo->prepare("UPDATE user_coupons SET status = 'frozen' WHERE user_id = ?");
                            $stmt->execute([$affected_user_id]);

                            // Insert a history record noting the freeze (no point change)
                            $stmt = $pdo->prepare('INSERT INTO point_history (user_id, point_change, reason, created_at) VALUES (?, ?, ?, NOW())');
                            $stmt->execute([$affected_user_id, 0, '規約違反投稿による利用停止（資産凍結）']);
                        }

                        if ($pdo->inTransaction()) $pdo->commit();
                        $message = '利用停止になりました。ユーザーの権限（ログイン・ポイント・クーポン）をすべて無効化しました。';
                        $messageType = 'success';
                    } catch (Exception $e) {
                        if ($pdo->inTransaction()) $pdo->rollBack();
                        $message = '処理に失敗しました: ' . h($e->getMessage());
                        $messageType = 'error';
                        error_log('administrator.php delete_and_penalize error: ' . $e->getMessage());
                    }
                } else {
                    $message = '不正なパラメータです';
                    $messageType = 'error';
                }
                break;

            // 'execute_ban_and_delete' は廃止（不適切として凍結の機能は削除されました）
            case 'execute_ban_and_delete':
                $message = 'この機能は廃止されました。';
                $messageType = 'error';
                error_log('administrator.php: deprecated execute_ban_and_delete called by admin user id=' . ($_SESSION['user']['id'] ?? 'unknown'));
                break;

            case 'order_update':
                if (!empty($_POST['order_id']) && isset($_POST['status'])) {
                    $stmt = $pdo->prepare('UPDATE orders SET status = ? WHERE order_id = ?');
                    $stmt->execute([
                        $_POST['status'],
                        (int)$_POST['order_id']
                    ]);
                    $message = '注文ステータスを更新しました';
                    $messageType = 'success';
                }
                break;

            case 'order_delete':
                if (!empty($_POST['order_id'])) {
                    $order_id_del = (int)$_POST['order_id'];
                    try {
                        $pdo->beginTransaction();
                        @file_put_contents($__logDir . '/admin_delete.log', date('Y-m-d H:i:s') . " - POST order_delete START: order_id={$order_id_del}\n", FILE_APPEND | LOCK_EX);

                        // 1) Delete reviews that reference this order's order_items
                        $stmt = $pdo->prepare('DELETE r FROM reviews r INNER JOIN order_items oi ON r.order_item_id = oi.order_item_id WHERE oi.order_id = ?');
                        $stmt->execute([$order_id_del]);
                        @file_put_contents($__logDir . '/admin_delete.log', date('Y-m-d H:i:s') . " - deleted reviews for order id={$order_id_del} rows=" . $stmt->rowCount() . "\n", FILE_APPEND | LOCK_EX);

                        // 2) Delete reading_logs referencing order_items for this order
                        $stmt = $pdo->prepare('DELETE rl FROM reading_logs rl WHERE rl.order_item_id IN (SELECT oi.order_item_id FROM order_items oi WHERE oi.order_id = ?)');
                        $stmt->execute([$order_id_del]);
                        @file_put_contents($__logDir . '/admin_delete.log', date('Y-m-d H:i:s') . " - deleted reading_logs for order id={$order_id_del} rows=" . $stmt->rowCount() . "\n", FILE_APPEND | LOCK_EX);

                        // 3) Delete order_items
                        $stmt = $pdo->prepare('DELETE FROM order_items WHERE order_id = ?');
                        $stmt->execute([$order_id_del]);
                        @file_put_contents($__logDir . '/admin_delete.log', date('Y-m-d H:i:s') . " - deleted order_items for order id={$order_id_del} rows=" . $stmt->rowCount() . "\n", FILE_APPEND | LOCK_EX);

                        // 3.5) Delete point_history rows that reference this order via related_order_id
                        try {
                            $stmt = $pdo->prepare('DELETE FROM point_history WHERE related_order_id = ?');
                            $stmt->execute([$order_id_del]);
                            @file_put_contents($__logDir . '/admin_delete.log', date('Y-m-d H:i:s') . " - deleted point_history for order id={$order_id_del} rows=" . $stmt->rowCount() . "\n", FILE_APPEND | LOCK_EX);
                        } catch (Exception $e) {
                            // Log and rethrow to trigger rollback
                            @file_put_contents($__logDir . '/admin_delete.log', date('Y-m-d H:i:s') . " - failed deleting point_history for order id={$order_id_del} error=" . $e->getMessage() . "\n", FILE_APPEND | LOCK_EX);
                            throw $e;
                        }

                        // 4) Delete the order itself
                        $stmt = $pdo->prepare('DELETE FROM orders WHERE order_id = ?');
                        $stmt->execute([$order_id_del]);
                        @file_put_contents($__logDir . '/admin_delete.log', date('Y-m-d H:i:s') . " - deleted orders for order id={$order_id_del} rows=" . $stmt->rowCount() . "\n", FILE_APPEND | LOCK_EX);

                        if ($pdo->inTransaction()) $pdo->commit();
                        $message = '注文を削除しました';
                        $messageType = 'success';
                    } catch (Exception $e) {
                        if ($pdo->inTransaction()) $pdo->rollBack();
                        @file_put_contents($__logDir . '/admin_delete.log', date('Y-m-d H:i:s') . " - POST order_delete ERROR: order_id={$order_id_del} error=" . $e->getMessage() . "\n", FILE_APPEND | LOCK_EX);
                        $message = 'エラー：削除に失敗しました (' . h($e->getMessage()) . ')';
                        $messageType = 'error';
                    }
                }
                break;

            // レビュー操作
            case 'review_update':
                if (!empty($_POST['review_id'])) {
                    // Update optional relations: user_id and book title (book_id)
                    $reviewId = (int)$_POST['review_id'];
                    $userId = isset($_POST['user_id']) ? (int)$_POST['user_id'] : null;
                    $bookId = isset($_POST['book_id']) ? (int)$_POST['book_id'] : null;
                    $bookTitle = isset($_POST['book_title']) ? trim($_POST['book_title']) : null;

                    // If a book_id was provided and a book_title differs, update the books table title to keep display consistent
                    if ($bookId && $bookTitle !== null) {
                        try {
                            $stmtB = $pdo->prepare('UPDATE books SET title = ? WHERE book_id = ?');
                            $stmtB->execute([$bookTitle, $bookId]);
                        } catch (Exception $e) { /* ignore book title update failures */ }
                    }

                    // Update the review itself
                    $stmt = $pdo->prepare('UPDATE reviews SET user_id = ?, book_id = ?, rating = ?, comment = ?, is_public = ? WHERE review_id = ?');
                    $stmt->execute([
                        $userId,
                        $bookId,
                        (int)($_POST['rating'] ?? 1),
                        $_POST['comment'] ?? '',
                        (int)($_POST['is_public'] ?? 0),
                        $reviewId
                    ]);

                    $message = 'レビューを更新しました';
                    $messageType = 'success';
                }
                break;

            case 'review_delete':
                if (!empty($_POST['review_id'])) {
                    $stmt = $pdo->prepare('DELETE FROM reviews WHERE review_id = ?');
                    $stmt->execute([(int)$_POST['review_id']]);
                    $message = 'レビューを削除しました';
                    $messageType = 'success';
                }
                break;

            // ジャンル操作（親ジャンルは廃止）
            case 'genre_insert':
                if (!empty($_POST['genre_name'])) {
                    $name = trim($_POST['genre_name']);
                    try {
                        // テーブルのカラム名を確認して、'name' か 'genre_name' を選択
                        $cols = $pdo->query("SHOW COLUMNS FROM genres")->fetchAll(PDO::FETCH_COLUMN, 0);
                        $name_col = in_array('name', $cols) ? 'name' : (in_array('genre_name', $cols) ? 'genre_name' : null);
                        if (!$name_col) throw new Exception('genres テーブルに適切な名前カラムが見つかりません');

                        // genre_id が AUTO_INCREMENT かどうかを確認
                        $col = $pdo->query("SHOW COLUMNS FROM genres LIKE 'genre_id'")->fetch(PDO::FETCH_ASSOC);
                        $is_ai = isset($col['Extra']) && stripos($col['Extra'], 'auto_increment') !== false;

                        if ($is_ai) {
                            $sql = "INSERT INTO genres ($name_col) VALUES (?)";
                            $stmt = $pdo->prepare($sql);
                            $stmt->execute([$name]);
                        } else {
                            $row = $pdo->query('SELECT MAX(genre_id) AS max_id FROM genres')->fetch(PDO::FETCH_ASSOC);
                            $next_id = (int)($row['max_id'] ?? 0) + 1;
                            $sql = "INSERT INTO genres (genre_id, $name_col) VALUES (?, ?)";
                            $stmt = $pdo->prepare($sql);
                            $stmt->execute([$next_id, $name]);
                        }

                        $message = 'ジャンルを追加しました';
                        $messageType = 'success';
                    } catch (Exception $e) {
                        $message = 'エラー: ジャンルの追加に失敗しました - ' . $e->getMessage();
                        $messageType = 'error';
                    }
                } else {
                    $message = 'ジャンル名を入力してください';
                    $messageType = 'error';
                }
                break;

            case 'genre_update':
                if (!empty($_POST['genre_id']) && !empty($_POST['genre_name'])) {
                    $name = trim($_POST['genre_name']);
                    try {
                        $cols = $pdo->query("SHOW COLUMNS FROM genres")->fetchAll(PDO::FETCH_COLUMN, 0);
                        $name_col = in_array('name', $cols) ? 'name' : (in_array('genre_name', $cols) ? 'genre_name' : null);
                        if (!$name_col) throw new Exception('genres テーブルに適切な名前カラムが見つかりません');

                        $sql = "UPDATE genres SET $name_col = ? WHERE genre_id = ?";
                        $stmt = $pdo->prepare($sql);
                        $stmt->execute([$name, (int)$_POST['genre_id']]);

                        $message = 'ジャンルを更新しました';
                        $messageType = 'success';
                    } catch (Exception $e) {
                        $message = 'エラー: ジャンルの更新に失敗しました - ' . $e->getMessage();
                        $messageType = 'error';
                    }
                }
                break;
            case 'genre_delete':
                if (!empty($_POST['genre_id'])) {
                    try {
                        $stmt = $pdo->prepare('DELETE FROM genres WHERE genre_id = ?');
                        $stmt->execute([(int)$_POST['genre_id']]);
                        $message = 'ジャンルを削除しました';
                        $messageType = 'success';
                    } catch (Exception $e) {
                        $message = 'エラー: ジャンルの削除に失敗しました。関連データが存在する可能性があります。';
                        $messageType = 'error';
                    }
                }
                break;
            // ⭐ UPDATED: Reply Logic with FAQ Option
            case 'reply_submit':
                if (!empty($_POST['contact_id']) && !empty($_POST['reply_text'])) {
                    
                    // 1. Update the Contact Status (Send Reply)
                    $stmt = $pdo->prepare('UPDATE contacts SET reply_content = ?, reply_date = NOW(), status = "replied" WHERE contact_id = ?');
                    $stmt->execute([
                        $_POST['reply_text'],
                        (int)$_POST['contact_id']
                    ]);

                    // 2. CHECK: Did Admin check the "Add to FAQ" box?
                    if (isset($_POST['add_to_faq']) && !empty($_POST['faq_question']) && !empty($_POST['faq_answer'])) {
                        
                        // Insert into FAQs table
                        $stmt = $pdo->prepare('INSERT INTO faqs (question, answer, created_at) VALUES (?, ?, NOW())');
                        $stmt->execute([
                            $_POST['faq_question'], // The Clean Question
                            $_POST['faq_answer']    // The Clean Answer
                        ]);
                        
                        $message = '返信を送信し、FAQを作成しました';
                    } else {
                        $message = '返信を送信しました';
                    }
                    
                    $messageType = 'success';
                }
                break;
        }
    } catch (Exception $e) {
        $message = 'エラー: ' . $e->getMessage();
        $messageType = 'error';
    }
}

$books = $pdo->query('SELECT * FROM books ORDER BY book_id ASC')->fetchAll(PDO::FETCH_ASSOC); // 全書籍データを取得
// ジャンルID配列を付加（編集時に選択状態をセットするため）
if (!empty($books)) {
    $stmtBg = $pdo->prepare('SELECT genre_id FROM book_genres WHERE book_id = ?');
    foreach ($books as &$__b) {
        $stmtBg->execute([(int)$__b['book_id']]);
        $__b['genre_ids'] = $stmtBg->fetchAll(PDO::FETCH_COLUMN);
    }
    unset($__b);
}
// users と各ユーザーの最新の配送先（存在すれば）を LEFT JOIN で取得しておく
$users = $pdo->query("SELECT u.*, ua.city AS city, ua.street_address AS address, ua.building_name AS building, ua.address_id FROM users u
    LEFT JOIN (
        SELECT ua1.* FROM user_addresses ua1
        JOIN (
            SELECT user_id, MAX(address_id) AS max_id FROM user_addresses GROUP BY user_id
        ) ua2 ON ua1.user_id = ua2.user_id AND ua1.address_id = ua2.max_id
    ) ua ON ua.user_id = u.user_id
    ORDER BY u.user_id ASC")->fetchAll(PDO::FETCH_ASSOC); // 全ユーザーデータを取得 (最新住所を含む)

// 購入履歴（orders）一覧を取得（存在しない場合は空配列にフォールバック）
try {
    // 注文データと注文アイテム、書籍情報、レビュー、読書ログを結合して取得し、注文ごとにグループ化する
    $rows = $pdo->query('
        SELECT o.order_id, o.buyer_id, u.user_name, u.email, o.total_amount, o.order_date, o.status,
               o.shipping_address_id,
               ua.postal_code, ua.prefecture, ua.city, ua.street_address, ua.building_name,
               oi.order_item_id, oi.book_id, oi.price_at_purchase, oi.quantity,
               b.title AS book_title, b.author AS book_author, b.cover_image_url AS book_cover, b.category AS book_category,
               r.review_id, r.rating, r.is_public,
               rl.status AS reading_status
        FROM orders o
        LEFT JOIN users u ON o.buyer_id = u.user_id
        LEFT JOIN user_addresses ua ON o.shipping_address_id = ua.address_id
        LEFT JOIN order_items oi ON oi.order_id = o.order_id
        LEFT JOIN books b ON oi.book_id = b.book_id
        LEFT JOIN reviews r ON oi.order_item_id = r.order_item_id
        LEFT JOIN reading_logs rl ON oi.order_item_id = rl.order_item_id
        ORDER BY o.order_date DESC, o.order_id DESC
    ')->fetchAll(PDO::FETCH_ASSOC);

    $orders = [];
    foreach ($rows as $row) {
        $oid = $row['order_id'];
        if (!isset($orders[$oid])) {
            $orders[$oid] = [
                'order_id' => $row['order_id'],
                'buyer_id' => $row['buyer_id'],
                'user_name' => $row['user_name'],
                'email' => $row['email'],
                'total_amount' => $row['total_amount'],
                'order_date' => $row['order_date'],
                'status' => $row['status'],
                'shipping_address_id' => $row['shipping_address_id'],
                'postal_code' => $row['postal_code'],
                'prefecture' => $row['prefecture'],
                'city' => $row['city'],
                'street_address' => $row['street_address'],
                'building_name' => $row['building_name'],
                'items' => [],
            ];
        }
        if (!empty($row['order_item_id'])) {
            $orders[$oid]['items'][] = [
                'order_item_id' => $row['order_item_id'],
                'book_id' => $row['book_id'],
                'title' => $row['book_title'],
                'author' => $row['book_author'],
                'cover_image_url' => $row['book_cover'],
                'category' => $row['book_category'],
                'price' => $row['price_at_purchase'],
                'quantity' => $row['quantity'],
                'review_id' => $row['review_id'],
                'rating' => $row['rating'],
                'is_public' => $row['is_public'],
                'reading_status' => $row['reading_status'],
            ];
        }
    }
} catch (PDOException $e) {
    // orders テーブルが存在しない等のエラー時のフォールバック処理
    error_log('administrator.php: orders query failed: ' . $e->getMessage());
    // フォールバック: orders のみ取得して最低限の情報を表示できるようにする
    try {
        $simpleRows = $pdo->query('SELECT order_id, buyer_id, total_amount, order_date, status, shipping_address_id FROM orders ORDER BY order_date DESC')->fetchAll(PDO::FETCH_ASSOC);
        $orders = [];
        foreach ($simpleRows as $row) {
            $oid = $row['order_id'];
            $orders[$oid] = [
                'order_id' => $row['order_id'],
                'buyer_id' => $row['buyer_id'],
                'user_name' => null,
                'email' => null,
                'total_amount' => $row['total_amount'],
                'order_date' => $row['order_date'],
                'status' => $row['status'],
                'shipping_address_id' => $row['shipping_address_id'],
                'postal_code' => null,
                'prefecture' => null,
                'city' => null,
                'street_address' => null,
                'building_name' => null,
                'items' => [],
            ];
        }
    } catch (Exception $e2) {
        error_log('administrator.php: fallback orders query failed: ' . $e2->getMessage());
        $orders = [];
        $message = '購入履歴の取得に失敗しました';
        $messageType = 'error';
    }
}

// 不足している購入者表示を補完（users テーブルのデータがあれば埋める）
$users_map = [];
foreach ($users as $u) {
    $users_map[(int)$u['user_id']] = $u;
}
foreach ($orders as &$__o) {
    if (empty($__o['user_name']) && !empty($__o['buyer_id'])) {
        $bid = (int)$__o['buyer_id'];
        if (isset($users_map[$bid])) {
            $__o['user_name'] = $users_map[$bid]['user_name'] ?? 'ユーザー#' . $bid;
            $__o['email'] = $users_map[$bid]['email'] ?? $__o['email'];
        } else {
            $__o['user_name'] = 'ユーザー#' . $bid;
        }
    }
}

// Aggregate item titles for display (fallback to order_items when items are missing)
foreach ($orders as &$__ord) {
    // If items empty, try to fetch order_items for this order as a fallback
    if (empty($__ord['items']) && !empty($__ord['order_id'])) {
        try {
            $stmt = $pdo->prepare('SELECT oi.order_item_id, oi.book_id, oi.price_at_purchase, oi.quantity, b.title FROM order_items oi LEFT JOIN books b ON oi.book_id = b.book_id WHERE oi.order_id = ?');
            $stmt->execute([(int)$__ord['order_id']]);
            $fetched = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if ($fetched) {
                $__ord['items'] = [];
                foreach ($fetched as $fr) {
                    $__ord['items'][] = [
                        'order_item_id' => $fr['order_item_id'],
                        'book_id' => $fr['book_id'],
                        'title' => $fr['title'] ?? '',
                        'price' => $fr['price_at_purchase'] ?? null,
                        'quantity' => $fr['quantity'] ?? 1,
                    ];
                }
            }
        } catch (Exception $e) {
            // ignore errors -- we'll display '(なし)' below
        }
    }

    $t = [];
    foreach (($__ord['items'] ?? []) as $it) {
        $title = $it['title'] ?? '';
        if ($title !== '') {
            $qty = isset($it['quantity']) && (int)$it['quantity'] > 1 ? ' ×' . (int)$it['quantity'] : '';
            $t[] = $title . $qty;
        }
    }
    $__ord['titles'] = count($t) ? implode(', ', $t) : '(なし)';
    $__ord['book_titles'] = $__ord['titles'];
}
unset($__ord);

// Build a quick map of books to fill missing cover_image_url for order items
$books_map = [];
foreach ($books as $b) {
    $books_map[(int)$b['book_id']] = $b;
}
// Ensure each order item has a usable cover_image_url (fallback to books map or placeholder)
foreach ($orders as &$__ord2) {
    if (!empty($__ord2['items'])) {
        foreach ($__ord2['items'] as &$it) {
            $cv = trim((string)($it['cover_image_url'] ?? ''));
            $bid = isset($it['book_id']) ? (int)$it['book_id'] : 0;
            if ($cv === '' && $bid && isset($books_map[$bid])) {
                $cv = trim((string)($books_map[$bid]['cover_image_url'] ?? ''));
            }
            // normalize relative paths to images/ prefix, ensure not empty
            if ($cv === '') {
                $it['cover_image_url'] = 'images/no-image.png';
            } else if (!preg_match('#^https?://#i', $cv)) {
                if (strpos($cv, 'images/') === 0 || strpos($cv, '/') === 0) {
                    $it['cover_image_url'] = $cv;
                } else {
                    $it['cover_image_url'] = 'images/' . ltrim($cv, '/');
                }
            } else {
                $it['cover_image_url'] = $cv;
            }
        }
        unset($it);
    }
}
unset($__ord2);

// レビュー一覧を取得
try {
    $reviews = $pdo->query('SELECT r.review_id, r.user_id, r.book_id, r.rating, r.comment, r.is_public, r.created_at, u.user_name, b.title as book_title FROM reviews r LEFT JOIN users u ON r.user_id = u.user_id LEFT JOIN books b ON r.book_id = b.book_id ORDER BY r.created_at DESC')->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $reviews = [];
}

// 住所一覧を取得
try {
    $addresses = $pdo->query('SELECT address_id, user_id, postal_code, prefecture, city, street_address, building_name, phone_number FROM user_addresses ORDER BY address_id ASC')->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $addresses = [];
}

// ユーザーごとの最新住所を quick map にする (address_id の大きいものを優先)
$addresses_by_user = [];
foreach ($addresses as $addr) {
    $uid = (int)($addr['user_id'] ?? 0);
    if ($uid === 0) continue;
    if (!isset($addresses_by_user[$uid]) || (int)($addr['address_id'] ?? 0) > (int)($addresses_by_user[$uid]['address_id'] ?? 0)) {
        $addresses_by_user[$uid] = $addr;
    }
}
// users 配列があれば、対応する最新住所をマージしておく。表示側で簡単に参照できるようにする。
if (!empty($users) && is_array($users)) {
    foreach ($users as &$__u) {
        $uid = (int)($__u['user_id'] ?? 0);
        if ($uid && isset($addresses_by_user[$uid])) {
            $__u = array_merge($__u, $addresses_by_user[$uid]);
        }
    }
    unset($__u);
}

// ジャンル一覧を取得
try {
    $genres = $pdo->query('SELECT * FROM genres ORDER BY genre_id ASC')->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $genres = [];
}
// 正規化: スキーマによってはカラム名が 'name' の場合があるので 'genre_name' に揃える
foreach ($genres as &$__g) {
    if (isset($__g['name']) && !isset($__g['genre_name'])) $__g['genre_name'] = $__g['name'];
    if (isset($__g['genre_id'])) $__g['genre_id'] = (int)$__g['genre_id'];
}
unset($__g);

try { 
    $contacts = $pdo->query('SELECT * FROM contacts ORDER BY contact_id DESC')->fetchAll(PDO::FETCH_ASSOC); 
} catch(Exception $e){ 
    $contacts=[]; 
}

// キャンペーン一覧を取得
try {
    $campaigns = $pdo->query('SELECT * FROM campaigns ORDER BY campaign_id ASC')->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $campaigns = [];
}

// 当選者一覧を取得
try {
    $winners = $pdo->query('SELECT ce.*, u.user_name, c.campaign_name FROM campaign_entries ce JOIN users u ON ce.user_id = u.user_id JOIN campaigns c ON ce.campaign_id = c.campaign_id WHERE ce.is_winner = 1 ORDER BY ce.created_at DESC')->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $winners = [];
}

// アクティブなタブの取得（GETパラメータから、デフォルトは'books'）
$activeTab = $_GET['tab'] ?? 'books';

// ページネーション設定
$items_per_page = 30; // 1ページあたりの表示件数
$current_page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1; // 現在のページ番号
$offset = ($current_page - 1) * $items_per_page; // データ取得のオフセット

// 各タブのページネーション用データ取得
$books_total = count($books);
$books_total_pages = ceil($books_total / $items_per_page);
$books_paginated = array_slice($books, $offset, $items_per_page);

$users_total = count($users);
$users_total_pages = ceil($users_total / $items_per_page);
$users_paginated = array_slice($users, $offset, $items_per_page);

$orders_total = count($orders);
$orders_total_pages = ceil($orders_total / $items_per_page);
$orders_paginated = array_slice($orders, $offset, $items_per_page);

$campaigns_total = count($campaigns);
// For the admin panel, show ALL campaigns on the campaigns tab (no pagination)
if ($activeTab === 'campaigns') {
    $campaigns_paginated = $campaigns;
    $campaigns_total_pages = 1;
} else {
    $campaigns_total_pages = ceil($campaigns_total / $items_per_page);
    $campaigns_paginated = array_slice($campaigns, $offset, $items_per_page);
}

$reviews_total = count($reviews);
$reviews_total_pages = ceil($reviews_total / $items_per_page);
$reviews_paginated = array_slice($reviews, $offset, $items_per_page);

// 当選者のページネーションデータ
$winners_total = count($winners);
$winners_total_pages = ceil($winners_total / $items_per_page);
$winners_paginated = array_slice($winners, $offset, $items_per_page);

// ジャンルのページネーションデータ
$genres = $genres ?? [];
$genres_total = count($genres);
$genres_total_pages = ceil($genres_total / $items_per_page);
$genres_paginated = array_slice($genres, $offset, $items_per_page);

// ヘルパー関数：XSS対策のためのエスケープ処理
function h($str) {
    return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
}

// UUIDv4 generator for public IDs
function generate_uuid_v4() {
    $data = random_bytes(16);
    $data[6] = chr((ord($data[6]) & 0x0f) | 0x40); // set version to 0100
    $data[8] = chr((ord($data[8]) & 0x3f) | 0x80); // set bits 6-7 to 10
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
}

function getStatusBadgeClass($status) {
    switch ($status) {
        case 'Completed': return 'status-completed';
        case 'Shipped': return 'status-shipped';
        case 'Preparing Shipment': return 'status-pending';
        case 'Pending Payment': return 'status-pending';
        case 'Cancelled': return 'status-cancelled';
        default: return 'status-default';
    }
}

function getStatusLabel($status) {
    switch ($status) {
        case 'Completed': return '配送完了';
        case 'Shipped': return '発送済み';
        case 'Preparing Shipment': return '支払い済み';
        case 'Pending Payment': return '支払い待ち';
        case 'Cancelled': return 'キャンセル';
        default: return $status;
    }
}

function getReadingStatusIcon($status, $orderStatus = 'Completed') {
    if ($orderStatus !== 'Completed') {
        return '<i class="fas fa-truck" style="color: #f57c00;"></i> 配送待ち';
    }
    switch ($status) {
        case 'Finished': return '<i class="fas fa-check-circle" style="color: #4CAF50;"></i> 読了';
        case 'Reading': return '<i class="fas fa-book-open" style="color: #2196F3;"></i> 読書中';
        case 'Want to Read': return '<i class="fas fa-bookmark" style="color: #FF9800;"></i> 読みたい';
        default: return '<i class="fas fa-minus-circle" style="color: #999;"></i> 未設定';
    }
}

function imagePath($path) {
    $path = (string)$path;
    if ($path === '') return 'images/placeholder.png';
    // If a full URL is provided, try to extract the path component so we can check the local filesystem
    if (preg_match('#^https?://#i', $path)) {
        $parsed = parse_url($path);
        $p = isset($parsed['path']) ? ltrim($parsed['path'], '/') : '';
        // If the path contains the project folder, strip everything up to it
        $p = preg_replace('#^.*?/php/kotodama/#', '', $p);
        if ($p && file_exists(__DIR__ . '/' . $p)) {
            return htmlspecialchars($p, ENT_QUOTES, 'UTF-8');
        }
        // As a fallback, return the original URL so browsers can load remote-hosted images
        return htmlspecialchars($path, ENT_QUOTES, 'UTF-8');
    }
    // Not a URL: treat as local relative path
    $clean = ltrim($path, '/');
    if ($clean === '' || !file_exists(__DIR__ . '/' . $clean)) {
        return 'images/placeholder.png';
    }
    return htmlspecialchars($clean, ENT_QUOTES, 'UTF-8');
}

// Returns the base URL for this application (eg. http://localhost/php/kotodama)
function getBaseUrl() {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? 'localhost');
    $script = dirname($_SERVER['SCRIPT_NAME'] ?? '');
    $script = rtrim(str_replace('\\','/',$script), '/');
    return $scheme . '://' . $host . ($script ? $script : '');
}

// Upload helper: validates and saves an uploaded image file into images/<subdir>/ and returns a full URL that can be stored in the DB and used by browsers
function handleUploadedImage($file, $subdir = 'campaign') {
    if (empty($file) || !isset($file['tmp_name'])) throw new Exception('アップロードファイルが存在しません');
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $code = (int)$file['error'];
        throw new Exception('アップロードエラーコード: ' . $code);
    }
    $tmp = $file['tmp_name'];
    if (!is_uploaded_file($tmp)) throw new Exception('不正なアップロードファイルです');

    $finfo = @finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? @finfo_file($finfo, $tmp) : null;
    if ($finfo) @finfo_close($finfo);
    $mime_map = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/gif'  => 'gif',
        'image/webp' => 'webp',
        'image/avif' => 'avif',
    ];
    if (!$mime || !isset($mime_map[$mime])) throw new Exception('未対応の画像形式: ' . ($mime ?? 'unknown'));

    $ext = $mime_map[$mime];
    $destDir = __DIR__ . '/images/' . $subdir;
    if (!is_dir($destDir) && !@mkdir($destDir, 0755, true)) throw new Exception('画像保存ディレクトリを作成できませんでした: ' . $destDir);

    $base = $subdir . '_' . time() . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
    $destPath = $destDir . '/' . $base;
    $destRel = 'images/' . $subdir . '/' . $base;

    $saved = false;
    if (is_uploaded_file($tmp)) {
        if (@move_uploaded_file($tmp, $destPath)) $saved = true;
    }
    if (!$saved && @copy($tmp, $destPath)) $saved = true;
    if (!$saved) {
        $content = @file_get_contents($tmp);
        if ($content !== false && @file_put_contents($destPath, $content) !== false) $saved = true;
    }
    if (!$saved) {
        $err = error_get_last();
        throw new Exception('ファイル保存に失敗しました: ' . ($err['message'] ?? 'unknown'));
    }
    @chmod($destPath, 0644);
    $fullUrl = rtrim(getBaseUrl(), '/') . '/' . $destRel;
    @file_put_contents(__DIR__ . '/logs/upload_debug.log', date('Y-m-d H:i:s') . " - handleUploadedImage saved={$fullUrl}\n", FILE_APPEND | LOCK_EX);
    return $fullUrl;
}

// --- 管理者パネルのアップロード診断（一時的） ---
$__upload_diag = [];
$__upload_diag['upload_max_filesize'] = ini_get('upload_max_filesize');
$__upload_diag['post_max_size'] = ini_get('post_max_size');
$__upload_diag['upload_tmp_dir'] = ini_get('upload_tmp_dir') ?: sys_get_temp_dir();
$__upload_diag['images_path'] = __DIR__ . '/images';
$__upload_diag['images_exists'] = is_dir($__upload_diag['images_path']);
$__upload_diag['images_writable'] = is_writable($__upload_diag['images_path']);
$__upload_diag['disk_free_space'] = @disk_free_space(__DIR__) ?: null;
$__upload_diag['log_file'] = __DIR__ . '/logs/upload_debug.log';
$__upload_diag['log_tail'] = '';
if (is_readable($__upload_diag['log_file'])) {
    $lines = @file($__upload_diag['log_file'], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    $tail = array_slice($lines, -30);
    $__upload_diag['log_tail'] = implode("\n", $tail);
}
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>管理者画面</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/administrator.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>

<?php $hide_search = true; require '_header.php'; // ページ共通のヘッダー部分を読み込み（管理者用に検索を無効化） ?>

<div class="admin-container">
    <?php if ($message): // 処理結果メッセージがあれば表示 ?>
        <div class="message message-<?= $messageType ?>">
            <i class="fas <?= $messageType === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle' ?>"></i>
            <?= h($message) ?>
        </div>
    <?php endif; ?>

    <div class="admin-hero">
        <div class="hero-eyebrow">ADMINISTRATOR</div>
        <h1>管理者画面</h1>
    </div>

    <ul class="admin-tabs">
        <li><button type="button" class="tab-btn <?= $activeTab === 'books' ? 'active' : '' ?>" data-tab="books" onclick="switchTab('books', this)">
            <i class="fas fa-book"></i>
            <span>書籍管理</span>
            <span class="badge"><?= count($books) ?></span>
        </button></li>
        <li><button type="button" class="tab-btn <?= $activeTab === 'users' ? 'active' : '' ?>" data-tab="users" onclick="switchTab('users', this)">
            <i class="fas fa-users"></i>
            <span>ユーザー管理</span>
            <span class="badge"><?= count($users) ?></span>
        </button></li>
        <li><button type="button" class="tab-btn <?= $activeTab === 'orders' ? 'active' : '' ?>" data-tab="orders" onclick="switchTab('orders', this)">
            <i class="fas fa-list-alt"></i>
            <span>購入履歴</span>
            <span class="badge"><?= count($orders ?? []) ?></span>
        </button></li>
        <li><button type="button" class="tab-btn <?= $activeTab === 'reviews' ? 'active' : '' ?>" data-tab="reviews" onclick="switchTab('reviews', this)">
            <i class="fas fa-star"></i>
            <span>レビュー</span>
            <span class="badge"><?= count($reviews ?? []) ?></span>
        </button></li>
        <li><button type="button" class="tab-btn <?= $activeTab === 'genres' ? 'active' : '' ?>" data-tab="genres" onclick="switchTab('genres', this)">
            <i class="fas fa-tags"></i>
            <span>ジャンル</span>
            <span class="badge"><?= count($genres ?? []) ?></span>
        </button></li>
        <li><button type="button" class="tab-btn <?= $activeTab==='inquiries'?'active':'' ?>" data-tab="inquiries" onclick="switchTab('inquiries', this)">
            <i class="fas fa-envelope"></i> 
            <span>お問い合わせ</span>
            <span class="badge"><?= count($contacts ?? []) ?></span>
        </button></li>
        <li><button type="button" class="tab-btn <?= $activeTab==='winners'?'active':'' ?>" data-tab="winners" onclick="switchTab('winners', this)">
            <i class="fas fa-trophy"></i> 
            <span>当選者</span>
            <span class="badge"><?= count($winners ?? []) ?></span>
        </button></li>
        </ul>


<div id="tab-books" class="tab-content <?= $activeTab === 'books' ? 'active' : '' ?>">
        <div class="admin-section">
            <div class="section-header">
                <h2><i class="fas fa-book"></i> 書籍一覧</h2>
                <div style="display:flex; align-items:center; gap:15px;">
                    <span class="count"><?= count($books) ?> 件</span>
                    <button type="button" class="btn btn-add" onclick="document.getElementById('add-book-card').style.display='block'; document.getElementById('add-book-card').scrollIntoView({behavior:'smooth'});"><i class="fas fa-plus"></i> 新規追加</button>
                </div>
            </div>
            
            <!-- 新規追加カード -->
            <div id="add-book-card" class="book-card add-card" style="display:none;">
                <form method="POST" action="administrator.php?tab=books" enctype="multipart/form-data" class="book-form">
                    <input type="hidden" name="command" value="book_insert">
                    
                    <h2 style="margin-top:0; margin-bottom:20px; color:#5B3256;">
                        <i class="fas fa-plus-circle"></i> 新規書籍追加
                    </h2>
                    
                    <div style="display:grid; grid-template-columns: 200px 1fr; gap:30px; margin-bottom:25px;">
                        <div>
                            <label class="field-label">表紙画像</label>
                            <div style="position:relative; cursor:pointer; height:230px;" onclick="this.querySelector('input[type=file]').click()">
                                <img src="images/no-image.png" class="cover-preview" style="width:100%; height:100%; object-fit:cover; aspect-ratio:3/4; border-radius:8px; box-shadow:0 2px 8px rgba(0,0,0,0.1);" alt="表紙プレビュー">
                                <div style="position:absolute; bottom:8px; right:8px; background:rgba(0,0,0,0.7); color:white; padding:6px 10px; border-radius:4px; font-size:12px;">
                                    <i class="fas fa-camera"></i> 変更
                                </div>
                                <input type="file" name="cover_image_file" style="display:none;" onchange="previewCoverImage(this)" accept="image/*">
                            </div>
                            <input type="hidden" name="cover_image_url" value="">
                        </div>
                        
                        <div style="display:flex; flex-direction:column; gap:30px;">
                            <div style="margin-bottom:20px;">
                                <label class="field-label">タイトル <span style="color:#e91e63;">*</span></label>
                                <input type="text" name="title" class="editable-input" placeholder="書籍のタイトルを入力" required>
                            </div>
                            
                            <div style="display:grid; grid-template-columns:1fr 1fr; gap:15px; margin-bottom:20px;">
                                <div>
                                    <label class="field-label">著者 <span style="color:#e91e63;">*</span></label>
                                    <input type="text" name="author" class="editable-input" placeholder="著者名を入力" required>
                                </div>
                                <div>
                                    <label class="field-label">カテゴリ <span style="color:#e91e63;">*</span></label>
                                    <select name="category" class="editable-input">
                                        <option value="comic" selected>漫画</option>
                                        <option value="novel">小説</option>
                                        <option value="study">学習</option>
                                    </select>
                                </div>

                                <div>
                                    <label class="field-label">ジャンル <small style="color:#666;">(複数選択可)</small></label>
                                    <select name="genres[]" id="add_genres" class="editable-input" multiple size="5" style="height:auto;">
                                        <?php foreach ($genres as $g): ?>
                                            <option value="<?= $g['genre_id'] ?>"><?= h($g['genre_name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            
                            <div style="display:grid; grid-template-columns:1fr 1fr; gap:15px; margin-bottom:20px;">
                                <div>
                                    <label class="field-label">価格 <span style="color:#e91e63;">*</span></label>
                                    <input type="number" name="price" class="editable-input price-input" placeholder="620" min="0" required>
                                </div>
                                <div>
                                    <label class="field-label">在庫数</label>
                                    <input type="number" name="stock_quantity" class="editable-input stock-input" value="10" min="0">
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div style="margin-bottom:18px;">
                        <label class="field-label">内容:</label>
                        <textarea name="summary" class="editable-textarea" rows="5" placeholder="書籍の内容を入力してください..."></textarea>
                    </div>
                    
                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:15px; margin-bottom:25px;">
                        <div>
                            <label class="field-label">タイトルふりがな <span style="color:#e91e63;">*</span></label>
                            <input type="text" name="title_kana" class="editable-input" placeholder="きみとのきょり" required>
                        </div>
                        <div>
                            <label class="field-label">著者ふりがな <span style="color:#e91e63;">*</span></label>
                            <input type="text" name="author_kana" class="editable-input" placeholder="つきしま みお" required>
                        </div>
                    </div>
                    
                    <div style="display:flex; justify-content:flex-end; gap:12px; padding-top:20px; border-top:1px solid #eee;">
                        <button type="button" class="btn btn-cancel" onclick="document.getElementById('add-book-card').style.display='none'">キャンセル</button>
                        <button type="submit" class="btn btn-add" style="background:#5B3256; color:white; border:none; border-radius:4px; cursor:pointer; font-size:14px; font-weight:600; padding:10px 24px;"><i class="fas fa-plus"></i> 追加</button>
                    </div>
                </form>
            </div>
            
            <!-- 既存書籍一覧（基本情報は閲覧のみ、あらすじ・価格・在庫は編集可能） -->
            <div class="books-display-list">
                <?php foreach ($books_paginated as $book): 
                    $raw_url = $book['cover_image_url'] ?? '';
                    $image_url = '';
                    if (empty($raw_url)) {
                        $image_url = 'images/no-image.png';
                    } else if (preg_match('/^https?:\/\//', $raw_url)) {
                        $image_url = $raw_url;
                    } else if (strpos($raw_url, 'images/') === 0) {
                        $image_url = $raw_url;
                    } else {
                        $image_url = 'images/covers/' . ltrim($raw_url, '/');
                    }
                    $image_url = htmlspecialchars($image_url);
                    
                    // カテゴリバッジの設定
                    $category_labels = [
                        'comic' => ['text' => '漫画', 'color' => '#e91e63', 'bg' => '#fce4ec'],
                        'novel' => ['text' => '小説', 'color' => '#3f51b5', 'bg' => '#e8eaf6'],
                        'study' => ['text' => '学習', 'color' => '#4caf50', 'bg' => '#e8f5e9']
                    ];
                    $cat = $book['category'] ?? 'novel';
                    $cat_info = $category_labels[$cat] ?? $category_labels['novel'];
                ?>
                
                <div class="book-item-row">
                    <!-- 左側：表紙画像（大きく表示） -->
                    <div class="book-cover-large">
                        <img src="<?= $image_url ?>" 
                             class="cover-image-large" 
                             onerror="this.src='images/no-image.png'" 
                             alt="<?= h($book['title']) ?>の表紙">
                    </div>
                    
                    <!-- 右側：書籍情報（編集フォーム） -->
                    <div class="book-info-content">
                        <form method="POST" action="administrator.php?tab=books" class="book-quick-edit-form">
                            <input type="hidden" name="command" value="book_update">
                            <input type="hidden" name="book_id" value="<?= $book['book_id'] ?>">
                            <input type="hidden" name="title" value="<?= h($book['title']) ?>">
                            <input type="hidden" name="author" value="<?= h($book['author']) ?>">
                            <input type="hidden" name="category" value="<?= h($book['category'] ?? 'novel') ?>">
                            <input type="hidden" name="title_kana" value="<?= h($book['title_kana'] ?? '') ?>">
                            <input type="hidden" name="author_kana" value="<?= h($book['author_kana'] ?? '') ?>">
                            <input type="hidden" name="cover_image_url" value="<?= h($book['cover_image_url'] ?? '') ?>">
                            
                            <!-- ヘッダー行：ID、タイトル（テキスト表示のみ）、操作ボタン -->
                            <div class="book-info-header">
                                <div class="book-id-badge">ID: <?= h($book['book_id']) ?></div>
                                <div class="book-title-main">
                                    <h3><?= h($book['title']) ?></h3>
                                    <div class="book-title-kana"><?= h($book['title_kana'] ?? '') ?></div>
                                </div>
                                <div class="book-action-buttons">
                                    <button type="submit" 
                                            class="btn-icon btn-save" 
                                            title="保存">
                                        <i class="fas fa-save"></i> 保存
                                    </button>
                                    <button type="button" 
                                            class="btn-icon btn-edit" 
                                            onclick="openBookEditModal(<?= htmlspecialchars(json_encode($book, JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES) ?>)"
                                            title="基本情報を編集">
                                        <i class="fas fa-edit"></i> 編集
                                    </button>
                                </div>
                            </div>
                            
                            <!-- メタ情報行（テキスト表示のみ） -->
                            <div class="book-meta-row">
                                <div class="meta-item">
                                    <span class="meta-label">著者</span>
                                    <span class="meta-value"><?= h($book['author']) ?></span>
                                    <span class="meta-kana"><?= h($book['author_kana'] ?? '') ?></span>
                                </div>
                                <div class="meta-item">
                                    <span class="meta-label">カテゴリ</span>
                                    <span class="category-badge-large" 
                                          style="color: <?= $cat_info['color'] ?>; background: <?= $cat_info['bg'] ?>; border: 2px solid <?= $cat_info['color'] ?>;">
                                        <?= h($cat_info['text']) ?>
                                    </span>
                                </div>
                            </div>
                            
                            <!-- 編集可能エリア：価格・在庫・あらすじ -->
                            <div class="book-editable-section">
                                <div class="editable-row">
                                    <div class="editable-field">
                                        <label class="field-label">価格 <i class="fas fa-edit edit-icon"></i></label>
                                        <div class="input-wrapper">
                                            <span class="currency-symbol">¥</span>
                                            <input type="number" 
                                                   name="price" 
                                                   class="editable-input price-input" 
                                                   value="<?= $book['price'] ?>" 
                                                   min="0" 
                                                   required>
                                        </div>
                                    </div>
                                    <div class="editable-field">
                                        <label class="field-label">在庫数 <i class="fas fa-edit edit-icon"></i></label>
                                        <div class="input-wrapper">
                                            <input type="number" 
                                                   name="stock_quantity" 
                                                   class="editable-input stock-input" 
                                                   value="<?= $book['stock_quantity'] ?? 0 ?>" 
                                                   min="0">
                                            <span class="unit-label">冊</span>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="editable-field synopsis-field">
                                    <label class="field-label">内容:<i class="fas fa-edit edit-icon"></i></label>
                                    <textarea name="synopsis" 
                                              class="editable-textarea" 
                                              rows="4" 
                                              placeholder="書籍の内容を入力してください..."><?= h($book['synopsis'] ?? '') ?></textarea>
                                </div>
                            </div>
                        </form>
                        
                        <!-- 削除ボタン（別フォーム） -->
                        <div class="book-delete-section">
                            <form method="POST" action="administrator.php?tab=books" style="display:inline-block;">
                                <input type="hidden" name="command" value="book_delete">
                                <input type="hidden" name="book_id" value="<?= $book['book_id'] ?>">
                                <button type="submit" 
                                        class="btn-icon btn-delete" 
                                        onclick="return confirm('「<?= h($book['title']) ?>」を削除しますか？')"
                                        title="削除">
                                    <i class="fas fa-trash"></i> 削除
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
                
                <?php endforeach; ?>
            </div>
            
            <!-- 書籍一覧のページ送り処理 -->
            <?php if ($books_total_pages > 1): 
                $window = 2;
                $start_page = max(1, $current_page - $window);
                $end_page = min($books_total_pages, $current_page + $window);
            ?>
            <div class="pagination">
                <a href="administrator.php?tab=books&page=<?= max(1, $current_page - 1) ?>" class="prev <?= $current_page <= 1 ? 'disabled' : '' ?>">«</a>
                <?php if ($start_page > 1): ?>
                    <a href="administrator.php?tab=books&page=1">1</a>
                    <?php if ($start_page > 2): ?><span class="dots">...</span><?php endif; ?>
                <?php endif; ?>
                <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
                    <a href="administrator.php?tab=books&page=<?= $i ?>" 
                       class="<?= $i == $current_page ? 'active' : '' ?>">
                        <?= $i ?>
                    </a>
                <?php endfor; ?>
                <?php if ($end_page < $books_total_pages): ?>
                    <?php if ($end_page < $books_total_pages - 1): ?><span class="dots">...</span><?php endif; ?>
                    <a href="administrator.php?tab=books&page=<?= $books_total_pages ?>"><?= $books_total_pages ?></a>
                <?php endif; ?>
                <a href="administrator.php?tab=books&page=<?= min($books_total_pages, $current_page + 1) ?>" class="next <?= $current_page >= $books_total_pages ? 'disabled' : '' ?>">»</a>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <div id="tab-users" class="tab-content <?= $activeTab === 'users' ? 'active' : '' ?>">
        <div class="admin-section">
            <div class="section-header">
                <h2><i class="fas fa-users"></i> ユーザー一覧</h2>
                <div style="display:flex;align-items:center;gap:10px;">
                    <span class="count" style="background:#9575CD;color:white;padding:6px 14px;border-radius:20px;font-size:12px;font-weight:700;"><?= count($users) ?> 件</span>
                </div>
            </div>
            
            <!-- ユーザーカードリスト -->
            <div class="users-card-grid" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(340px,1fr));gap:20px;margin-bottom:30px;">
                <!-- 新規ユーザー追加カード（一番上） -->
                <div class="user-card user-add-card" style="background:linear-gradient(135deg,#f8f9fa 0%,#ffffff 100%);border-radius:12px;padding:20px;box-shadow:0 2px 8px rgba(0,0,0,0.08);border:2px dashed #d0d0d0;">
                    <form method="POST" action="administrator.php?tab=users">
                        <input type="hidden" name="command" value="user_insert">
                        
                        <div class="user-card-header" style="display:flex;align-items:center;gap:15px;margin-bottom:15px;padding-bottom:15px;border-bottom:2px solid #f5f5f5;">
                            <div class="user-avatar" style="width:50px;height:50px;border-radius:50%;background:#e0e0e0;display:flex;align-items:center;justify-content:center;color:#999;font-size:24px;flex-shrink:0;">
                                <i class="fas fa-user-plus"></i>
                            </div>
                            <div style="flex:1;min-width:0;">
                                <input type="text" name="user_name" placeholder="ユーザー名" required style="width:100%;padding:6px 10px;border:2px solid #e0e0e0;border-radius:6px;font-size:15px;font-weight:600;">
                            </div>
                        </div>
                        
                        <div class="user-card-body" style="display:flex;flex-direction:column;gap:12px;">
                            <div>
                                <label style="font-size:11px;color:#666;font-weight:600;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:4px;display:block;"><i class="fas fa-envelope" style="margin-right:4px;"></i>メールアドレス</label>
                                <input type="email" name="email" placeholder="email@example.com" required style="width:100%;padding:8px 12px;border:2px solid #e0e0e0;border-radius:6px;font-size:13px;">
                            </div>
                            
                            <div>
                                <label style="font-size:11px;color:#666;font-weight:600;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:4px;display:block;"><i class="fas fa-lock" style="margin-right:4px;"></i>パスワード</label>
                                <input type="text" name="password" placeholder="パスワード" required style="width:100%;padding:8px 12px;border:2px solid #e0e0e0;border-radius:6px;font-size:13px;">
                            </div>
                            
                            <div style="display:flex;gap:12px;">
                                <div style="flex:1;">
                                    <label style="font-size:11px;color:#666;font-weight:600;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:4px;display:block;"><i class="fas fa-user-shield" style="margin-right:4px;"></i>権限</label>
                                    <select name="role" style="width:100%;padding:8px 12px;border:2px solid #e0e0e0;border-radius:6px;font-size:13px;">
                                        <option value="0" selected>一般</option>
                                        <option value="1">管理者</option>
                                    </select>
                                </div>
                                <div style="flex:1;">
                                    <label style="font-size:11px;color:#666;font-weight:600;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:4px;display:block;"><i class="fas fa-coins" style="margin-right:4px;"></i>ポイント</label>
                                    <input type="number" name="point_balance" value="0" min="0" style="width:100%;padding:8px 12px;border:2px solid #e0e0e0;border-radius:6px;font-size:13px;color:#4caf50;font-weight:600;">
                                </div>
                            </div>

                            <!-- 住所入力（任意） -->
                            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-top:12px;">
                                <div>
                                    <label style="font-size:11px;color:#666;font-weight:600;display:block;margin-bottom:6px;"><i class="fas fa-map-marker-alt" style="margin-right:6px;"></i>郵便番号</label>
                                    <input type="text" name="address_postal_code" placeholder="例: 160-0023" style="width:100%;display:block;margin-bottom:2px;padding:8px 12px;border:2px solid #e0e0e0;border-radius:6px;font-size:13px;">
                                </div>
                                <div>
                                    <label style="font-size:11px;color:#666;font-weight:600;display:block;margin-bottom:6px;">都道府県</label>
                                    <input type="text" name="address_prefecture" placeholder="例: 東京都" style="width:100%;display:block;margin-bottom:2px;padding:8px 12px;border:2px solid #e0e0e0;border-radius:6px;font-size:13px;">
                                </div>
                                <div>
                                    <label style="font-size:11px;color:#666;font-weight:600;display:block;margin-bottom:6px;">市区町村</label>
                                    <input type="text" name="address_city" placeholder="例: 新宿区" style="width:100%;display:block;margin-bottom:2px;padding:8px 12px;border:2px solid #e0e0e0;border-radius:6px;font-size:13px;">
                                    <input type="text" name="address_street_address" placeholder="例: 西新宿1-1-1" style="width:100%;display:block;margin-bottom:2px;padding:8px 12px;border:2px solid #e0e0e0;border-radius:6px;font-size:13px;">
                                </div>
                                <div>
                                    <label style="font-size:11px;color:#666;font-weight:600;display:block;margin-bottom:6px;">建物名</label>
                                    <input type="text" name="address_building_name" placeholder="例: 新宿ビル 10F" style="width:100%;display:block;margin-bottom:2px;padding:8px 12px;border:2px solid #e0e0e0;border-radius:6px;font-size:13px;">
                                </div>
                                <div style="grid-column:1 / -1;">
                                    <label style="font-size:11px;color:#666;font-weight:600;display:block;margin-bottom:6px;">電話番号</label>
                                    <input type="text" name="address_phone_number" placeholder="例: 03-1234-5678" style="width:100%;display:block;margin-bottom:2px;padding:8px 12px;border:2px solid #e0e0e0;border-radius:6px;font-size:13px;">
                                </div>
                            </div>

                        </div>
                        
                        <div class="user-card-actions" style="margin-top:15px;padding-top:15px;border-top:1px solid #f0f0f0;">
                            <button type="submit" class="btn-icon" style="width:100%;background:linear-gradient(135deg,#4caf50 0%,#66bb6a 100%);color:white;box-shadow:0 2px 6px rgba(76,175,80,0.3);"><i class="fas fa-plus" style="margin-right:4px;"></i>新規ユーザー追加</button>
                        </div>
                    </form>
                </div>
                
                <?php foreach ($users_paginated as $user): ?>
                <div class="user-card" style="background:white;border-radius:12px;padding:20px;box-shadow:0 2px 8px rgba(0,0,0,0.08);border:1px solid #f0f0f0;transition:all 0.3s ease;">
                    <form method="POST" action="administrator.php?tab=users">
                        <input type="hidden" name="command" value="user_update">
                        <input type="hidden" name="user_id" value="<?= $user['user_id'] ?>">
                        
                        <div class="user-card-header" style="display:flex;align-items:center;gap:15px;margin-bottom:15px;padding-bottom:15px;border-bottom:2px solid #f5f5f5;">
                            <div class="user-avatar" style="width:50px;height:50px;border-radius:50%;background:#E6E0F8;display:flex;align-items:center;justify-content:center;color:#5B3256;font-size:22px;font-weight:700;flex-shrink:0;font-family:'Arial','Hiragino Kaku Gothic Pro','Meiryo',sans-serif;">
                                <?= mb_substr($user['user_name'], 0, 1, 'UTF-8') ?>
                            </div>
                            <div style="flex:1;min-width:0;">
                                <div style="display:flex;align-items:center;gap:8px;margin-bottom:4px;">
                                    <span class="user-id-badge" style="background:linear-gradient(135deg,#5B3256 0%,#7d5a76 100%);color:white;padding:3px 10px;border-radius:12px;font-size:11px;font-weight:700;">ID: <?= $user['user_id'] ?></span>
                                    <?php if (($user['role'] ?? 0) == 1): ?>
                                    <span style="background:#ff9800;color:white;padding:3px 10px;border-radius:12px;font-size:11px;font-weight:700;">管理者</span>
                                    <?php endif; ?>
                                </div>
                                <input type="text" name="user_name" value="<?= h($user['user_name']) ?>" required style="width:100%;padding:6px 10px;border:2px solid #e0e0e0;border-radius:6px;font-size:15px;font-weight:600;">
                            </div>
                        </div>
                        
                        <div class="user-card-body" style="display:flex;flex-direction:column;gap:12px;">
                            <div>
                                <label style="font-size:11px;color:#666;font-weight:600;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:4px;display:block;"><i class="fas fa-envelope" style="margin-right:4px;"></i>メールアドレス</label>
                                <input type="email" name="email" value="<?= h($user['email']) ?>" required style="width:100%;padding:8px 12px;border:2px solid #e0e0e0;border-radius:6px;font-size:13px;">
                            </div>
                            
                            <div>
                                <label style="font-size:11px;color:#666;font-weight:600;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:4px;display:block;"><i class="fas fa-lock" style="margin-right:4px;"></i>パスワード</label>
                                <input type="text" name="password" value="<?= h($user['password']) ?>" required style="width:100%;padding:8px 12px;border:2px solid #e0e0e0;border-radius:6px;font-size:13px;">
                            </div>

                            <div>
                                <label style="font-size:11px;color:#666;font-weight:600;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:4px;display:block;"><i class="fas fa-map-marker-alt" style="margin-right:4px;"></i>住所</label>
                                <?php
                                    $addr_parts = [];
                                    if (!empty($user['address'])) $addr_parts[] = $user['address'];
                                    if (!empty($user['building'])) $addr_parts[] = $user['building'];
                                    $addr_full = trim(implode(' ', $addr_parts));
                                ?>
                                <input type="hidden" name="address_id" value="<?= h($user['address_id'] ?? '') ?>">
                                <div style="display:grid;grid-template-columns:120px 1fr;gap:8px;align-items:center;">
                                    <input type="text" name="address_postal_code" value="<?= h($user['postal_code'] ?? '') ?>" placeholder="〒郵便番号" style="padding:8px 10px;border:2px solid #e0e0e0;border-radius:6px;font-size:13px;">
                                    <input type="text" name="address_prefecture" value="<?= h($user['prefecture'] ?? '') ?>" placeholder="都道府県" style="padding:8px 10px;border:2px solid #e0e0e0;border-radius:6px;font-size:13px;">
                                </div>
                                <div style="margin-top:8px;">
                                    <input type="text" name="address_city" value="<?= h($user['city'] ?? '') ?>" placeholder="市区町村" style="width:100%;padding:8px 10px;border:2px solid #e0e0e0;border-radius:6px;font-size:13px;margin-bottom:8px;">
                                    <input type="text" name="address_street" value="<?= h($user['street_address'] ?? '') ?>" placeholder="番地" style="width:100%;padding:8px 10px;border:2px solid #e0e0e0;border-radius:6px;font-size:13px;margin-bottom:8px;">
                                    <input type="text" name="address_building_name" value="<?= h($user['building_name'] ?? '') ?>" placeholder="建物名" style="width:100%;padding:8px 10px;border:2px solid #e0e0e0;border-radius:6px;font-size:13px;margin-bottom:8px;">
                                    <input type="text" name="address_phone_number" value="<?= h($user['phone_number'] ?? '') ?>" placeholder="電話番号" style="width:100%;padding:8px 10px;border:2px solid #e0e0e0;border-radius:6px;font-size:13px;">
                                </div>
                            </div>

                            <div style="display:flex;gap:12px;">
                                <div style="flex:1;">
                                    <label style="font-size:11px;color:#666;font-weight:600;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:4px;display:block;"><i class="fas fa-user-shield" style="margin-right:4px;"></i>権限</label>
                                    <select name="role" style="width:100%;padding:8px 12px;border:2px solid #e0e0e0;border-radius:6px;font-size:13px;">
                                        <option value="0" <?= ($user['role'] ?? 0) == 0 ? 'selected' : '' ?>>一般</option>
                                        <option value="1" <?= ($user['role'] ?? 0) == 1 ? 'selected' : '' ?>>管理者</option>
                                    </select>
                                </div>
                                <div style="flex:1;">
                                    <label style="font-size:11px;color:#666;font-weight:600;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:4px;display:block;"><i class="fas fa-coins" style="margin-right:4px;"></i>ポイント</label>
                                    <input type="number" name="point_balance" value="<?= $user['point_balance'] ?? 0 ?>" min="0" style="width:100%;padding:8px 12px;border:2px solid #e0e0e0;border-radius:6px;font-size:13px;color:#4caf50;font-weight:600;">
                                </div>
                            </div>
                        </div>
                        
                        <div class="user-card-actions" style="display:flex;gap:8px;margin-top:15px;padding-top:15px;border-top:1px solid #f0f0f0;">
                            <button type="submit" class="btn-icon btn-save" style="flex:1;"><i class="fas fa-save" style="margin-right:4px;"></i>保存</button>
                            <button type="submit" name="command" value="user_delete" class="btn-icon btn-delete" onclick="return confirm('このユーザーを削除しますか？')" style="padding:9px 16px;"><i class="fas fa-trash"></i></button>
                        </div>
                    </form>
                </div>
                <?php endforeach; ?>
            </div>
            
            <!-- ユーザー一覧のページ送り処理 -->
            <?php if ($users_total_pages > 1): 
                $window = 2;
                $start_page = max(1, $current_page - $window);
                $end_page = min($users_total_pages, $current_page + $window);
            ?>
            <div class="pagination">
                <a href="administrator.php?tab=users&page=<?= max(1, $current_page - 1) ?>" class="prev <?= $current_page <= 1 ? 'disabled' : '' ?>">«</a>
                <?php if ($start_page > 1): ?>
                    <a href="administrator.php?tab=users&page=1">1</a>
                    <?php if ($start_page > 2): ?><span class="dots">...</span><?php endif; ?>
                <?php endif; ?>
                <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
                    <a href="administrator.php?tab=users&page=<?= $i ?>" 
                       class="<?= $i == $current_page ? 'active' : '' ?>">
                        <?= $i ?>
                    </a>
                <?php endfor; ?>
                <?php if ($end_page < $users_total_pages): ?>
                    <?php if ($end_page < $users_total_pages - 1): ?><span class="dots">...</span><?php endif; ?>
                    <a href="administrator.php?tab=users&page=<?= $users_total_pages ?>"><?= $users_total_pages ?></a>
                <?php endif; ?>
                <a href="administrator.php?tab=users&page=<?= min($users_total_pages, $current_page + 1) ?>" class="next <?= $current_page >= $users_total_pages ? 'disabled' : '' ?>">»</a>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <div id="tab-orders" class="tab-content <?= $activeTab === 'orders' ? 'active' : '' ?>">
        <div class="admin-section">
            <div class="section-header">
                <h2><i class="fas fa-shopping-cart"></i> 購入履歴一覧</h2>
                <div style="display:flex;align-items:center;gap:30px;">
                    <span class="count" style="background:#9575CD;color:white;padding:6px 14px;border-radius:20px;font-size:12px;font-weight:700;"><?= count($orders) ?> 件</span>
                </div>
            </div>
            
            <!-- 注文カードリスト -->
            <div class="orders-card-list" style="display:flex;flex-direction:column;gap:20px;margin-bottom:30px;">
                <?php foreach ($orders_paginated as $order): ?>
                <div class="order-card" style="background:white;border-radius:12px;padding:20px;box-shadow:0 2px 8px rgba(0,0,0,0.08);border:1px solid #f0f0f0;">
                    <form method="POST" action="administrator.php?tab=orders">
                        <input type="hidden" name="command" value="order_update">
                        <input type="hidden" name="order_id" value="<?= $order['order_id'] ?>">
                        
                        <div class="order-card-header" style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:15px;padding-bottom:15px;border-bottom:2px solid #f5f5f5;">
                            <div style="flex:1;">
                                <div style="display:flex;align-items:center;gap:10px;margin-bottom:8px;">
                                    <span class="order-id-badge" style="background:linear-gradient(135deg,#5B3256 0%,#7d5a76 100%);color:white;padding:6px 14px;border-radius:20px;font-size:12px;font-weight:700;">注文 #<?= $order['order_id'] ?></span>
                                    <span class="<?= getStatusBadgeClass($order['status']) ?>" style="padding:6px 12px;border-radius:16px;font-size:12px;font-weight:600;"><?= getStatusLabel($order['status']) ?></span>
                                </div>
                                <div style="display:flex;align-items:center;gap:15px;color:#666;font-size:13px;">
                                    <span><i class="fas fa-user" style="margin-right:4px;"></i><?= h($order['user_name']) ?></span>
                                    <span><i class="fas fa-calendar" style="margin-right:4px;"></i><?= date('Y/m/d H:i', strtotime($order['order_date'])) ?></span>
                                </div>
                            </div>
                            <div class="order-total" style="text-align:right;">
                                <div style="font-size:11px;color:#666;font-weight:600;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:4px;">合計金額</div>
                                <div style="font-size:24px;font-weight:700;color:#e91e63;">¥<?= number_format($order['total_amount']) ?></div>
                            </div>
                        </div>
                        
                        <div class="order-card-body" style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-bottom:15px;">
                            <!-- 購入書籍 -->
                            <div>
                                <label style="font-size:11px;color:#666;font-weight:600;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:8px;display:block;"><i class="fas fa-book" style="margin-right:4px;"></i>購入書籍</label>
                                <div class="order-items" style="display:flex;flex-wrap:wrap;gap:8px;">
                                    <?php 
                                    $displayedTitles = [];
                                    foreach (($order['items'] ?? []) as $item): 
                                        if (!in_array($item['title'] ?? '', $displayedTitles)):
                                            $displayedTitles[] = $item['title'] ?? '';
                                    ?>
                                    <div class="order-item-tag" style="display:inline-flex;align-items:center;gap:6px;background:#f5f5f5;padding:6px 12px;border-radius:20px;font-size:12px;">
                                        <?php if (!empty($item['cover_image_url'])): ?>
                                        <img src="<?= imagePath($item['cover_image_url']) ?>" style="width:24px;height:32px;object-fit:cover;border-radius:3px;" onerror="this.style.display='none'">
                                        <?php endif; ?>
                                        <span style="font-weight:600;"><?= h($item['title'] ?? '不明') ?></span>
                                        <span style="color:#999;">×<?= $item['quantity'] ?? 1 ?></span>
                                    </div>
                                    <?php 
                                        endif;
                                    endforeach; 
                                    if (empty($order['items'])): 
                                    ?>
                                    <span style="color:#999;font-size:13px;">(情報なし)</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <!-- 配送先 -->
                            <div>
                                <label style="font-size:11px;color:#666;font-weight:600;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:8px;display:block;"><i class="fas fa-map-marker-alt" style="margin-right:4px;"></i>配送先</label>
                                <div style="font-size:13px;line-height:1.6;color:#333;">
                                    <?php if (!empty($order['shipping_address_id'])): ?>
                                        <?php
                                        $postal = $order['postal_code'] ?? '';
                                        $pref = $order['prefecture'] ?? '';
                                        $city = $order['city'] ?? '';
                                        $street = $order['street_address'] ?? '';
                                        $building = $order['building_name'] ?? '';
                                        
                                        if (trim($postal . $pref . $city . $street . $building) === '') {
                                            try {
                                                $stmtAddr = $pdo->prepare('SELECT postal_code, prefecture, city, street_address, building_name FROM user_addresses WHERE address_id = ? LIMIT 1');
                                                $stmtAddr->execute([(int)$order['shipping_address_id']]);
                                                $addrRow = $stmtAddr->fetch(PDO::FETCH_ASSOC);
                                                if ($addrRow) {
                                                    $postal = $addrRow['postal_code'] ?? $postal;
                                                    $pref = $addrRow['prefecture'] ?? $pref;
                                                    $city = $addrRow['city'] ?? $city;
                                                    $street = $addrRow['street_address'] ?? $street;
                                                    $building = $addrRow['building_name'] ?? $building;
                                                }
                                            } catch (Exception $e) {}
                                        }
                                        
                                        if (trim($postal . $pref . $city . $street . $building) === '') {
                                            echo '<span style="color:#999;">未設定 (配送先ID: ' . h($order['shipping_address_id']) . ')</span>';
                                        } else {
                                            echo '<div>〒' . h($postal) . '</div>';
                                            echo '<div>' . h($pref) . h($city) . h($street) . '</div>';
                                            if ($building) echo '<div>' . h($building) . '</div>';
                                        }
                                        ?>
                                    <?php else: ?>
                                        <span style="color:#999;">未設定</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        
                        <div class="order-card-footer" style="display:flex;align-items:center;gap:12px;padding-top:15px;border-top:1px solid #f0f0f0;">
                            <div style="flex:1;">
                                <label style="font-size:11px;color:#666;font-weight:600;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:4px;display:block;">配送状態</label>
                                <select name="status" style="width:100%;padding:8px 12px;border:2px solid #e0e0e0;border-radius:6px;font-size:13px;font-weight:600;">
                                    <option value="Pending Payment" <?= $order['status'] === 'Pending Payment' ? 'selected' : '' ?>>支払待ち</option>
                                    <option value="Preparing Shipment" <?= $order['status'] === 'Preparing Shipment' ? 'selected' : '' ?>>発送準備中</option>
                                    <option value="Shipped" <?= $order['status'] === 'Shipped' ? 'selected' : '' ?>>発送済み</option>
                                    <option value="Completed" <?= $order['status'] === 'Completed' ? 'selected' : '' ?>>完了</option>
                                    <option value="Cancelled" <?= $order['status'] === 'Cancelled' ? 'selected' : '' ?>>キャンセル</option>
                                </select>
                            </div>
                            <div style="display:flex;gap:8px;align-items:flex-end;">
                                <button type="submit" class="btn-icon btn-save"><i class="fas fa-save" style="margin-right:4px;"></i>保存</button>
                                <button type="submit" name="command" value="order_delete" class="btn-icon btn-delete" onclick="return confirm('この注文を削除しますか？')"><i class="fas fa-trash"></i></button>
                            </div>
                        </div>
                    </form>
                </div>
                <?php endforeach; ?>
            </div>
            
            <div style="overflow-x:auto;display:none;">
            <table class="admin-table orders-table">
                <thead>
                    <tr>
                        <th style="width:60px">注文ID</th>
                        <th style="width:100px">購入者</th>
                        <th style="width:130px">注文日時</th>
                        <th style="width:250px">購入書籍</th>
                        <th style="width:80px">合計金額</th>
                        <th style="width:130px">支払状態</th>
                        <th style="width:200px">配送先</th>
                        <th style="width:100px">操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($orders_paginated as $order): ?>
                    <form method="POST" action="administrator.php?tab=orders">
                        <input type="hidden" name="command" value="order_update">
                        <input type="hidden" name="order_id" value="<?= $order['order_id'] ?>">
                        <tr>
                            <td class="id-cell"><?= $order['order_id'] ?></td>
                            <td class="readonly-cell" title="<?= h($order['email'] ?? '') ?>"><?= h($order['user_name']) ?></td>
                            <td class="readonly-cell" style="font-size:12px;"><?= date('Y/m/d H:i', strtotime($order['order_date'])) ?></td>
                            <td style="font-size:11px;white-space:normal;word-break:break-word;"><?= nl2br(h(str_replace(', ', "\n", $order['book_titles'] ?? $order['titles'] ?? '(なし)'))) ?></td>
                            <td class="readonly-cell" style="text-align:right;font-weight:bold;">¥<?= number_format($order['total_amount']) ?></td>
                            <td>
                                <select name="status" style="width:100%;font-size:12px;">
                                    <option value="Pending Payment" <?= $order['status'] === 'Pending Payment' ? 'selected' : '' ?>>支払待ち</option>
                                    <option value="Preparing Shipment" <?= $order['status'] === 'Preparing Shipment' ? 'selected' : '' ?>>発送準備中</option>
                                    <option value="Shipped" <?= $order['status'] === 'Shipped' ? 'selected' : '' ?>>発送済み</option>
                                    <option value="Completed" <?= $order['status'] === 'Completed' ? 'selected' : '' ?>>完了</option>
                                    <option value="Cancelled" <?= $order['status'] === 'Cancelled' ? 'selected' : '' ?>>キャンセル</option>
                                </select>
                            </td>
                                <td style="font-size:11px;line-height:1.3;">
                                <?php if (!empty($order['shipping_address_id'])): ?>
                                    <?php
                                    // prepare local vars
                                    $postal = $order['postal_code'] ?? '';
                                    $pref = $order['prefecture'] ?? '';
                                    $city = $order['city'] ?? '';
                                    $street = $order['street_address'] ?? '';
                                    $building = $order['building_name'] ?? '';

                                    // if all are empty, try lookup
                                    if (trim($postal . $pref . $city . $street . $building) === '') {
                                        try {
                                            $stmtAddr = $pdo->prepare('SELECT postal_code, prefecture, city, street_address, building_name FROM user_addresses WHERE address_id = ? LIMIT 1');
                                            $stmtAddr->execute([(int)$order['shipping_address_id']]);
                                            $addrRow = $stmtAddr->fetch(PDO::FETCH_ASSOC);
                                            if ($addrRow) {
                                                $postal = $addrRow['postal_code'] ?? $postal;
                                                $pref = $addrRow['prefecture'] ?? $pref;
                                                $city = $addrRow['city'] ?? $city;
                                                $street = $addrRow['street_address'] ?? $street;
                                                $building = $addrRow['building_name'] ?? $building;
                                            }
                                        } catch (Exception $e) {
                                            // ignore
                                        }
                                    }

                                    if (trim($postal . $pref . $city . $street . $building) === '') {
                                        echo '<span style="color:#999;">未設定 (配送先ID: ' . h($order['shipping_address_id']) . ')</span>';
                                    } else {
                                        $addr = '〒' . h($postal) . '<br>' . h($pref) . h($city) . h($street);
                                        if ($building) $addr .= ' ' . h($building);
                                        echo $addr;
                                    }
                                    ?>
                                <?php else: ?>
                                    <span style="color:#999;">未設定</span>
                                <?php endif; ?>
                            </td>


                            <td>
                                <div class="action-buttons">
                                    <button type="button" class="btn btn-info btn-details" title="詳細" data-order="<?= base64_encode(json_encode($order, JSON_HEX_APOS | JSON_HEX_QUOT)) ?>"><i class="fas fa-eye"></i></button>
                                    <button type="submit" class="btn btn-update" title="更新"><i class="fas fa-save"></i></button>
                                    <button type="submit" name="command" value="order_delete" class="btn btn-delete" title="削除" onclick="return confirm('この注文を削除しますか？')"><i class="fas fa-trash"></i></button>
                                </div>
                            </td>
                        </tr>
                    </form>
                                        <?php endforeach; ?>
                </tbody>
            </table>
            
            <!-- 注文一覧のページ送り処理 -->
            <?php if ($orders_total_pages > 1): 
                $window = 2;
                $start_page = max(1, $current_page - $window);
                $end_page = min($orders_total_pages, $current_page + $window);
            ?>
            <div class="pagination">
                <a href="administrator.php?tab=orders&page=<?= max(1, $current_page - 1) ?>" class="prev <?= $current_page <= 1 ? 'disabled' : '' ?>">«</a>
                <?php if ($start_page > 1): ?>
                    <a href="administrator.php?tab=orders&page=1">1</a>
                    <?php if ($start_page > 2): ?><span class="dots">...</span><?php endif; ?>
                <?php endif; ?>
                <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
                    <a href="administrator.php?tab=orders&page=<?= $i ?>" 
                       class="<?= $i == $current_page ? 'active' : '' ?>">
                        <?= $i ?>
                    </a>
                <?php endfor; ?>
                <?php if ($end_page < $orders_total_pages): ?>
                    <?php if ($end_page < $orders_total_pages - 1): ?><span class="dots">...</span><?php endif; ?>
                    <a href="administrator.php?tab=orders&page=<?= $orders_total_pages ?>"><?= $orders_total_pages ?></a>
                <?php endif; ?>
                <a href="administrator.php?tab=orders&page=<?= min($orders_total_pages, $current_page + 1) ?>" class="next <?= $current_page >= $orders_total_pages ? 'disabled' : '' ?>">»</a>
            </div>
            <?php endif; ?>
            </div>        
        </div>
    </div>


  <div id="tab-reviews" class="tab-content <?= $activeTab === 'reviews' ? 'active' : '' ?>">
        <div class="admin-section">
            <div class="section-header">
                <h2><i class="fas fa-star"></i> レビュー一覧</h2>
                <div style="display:flex;align-items:center;gap:10px;">
                    <span class="count" style="background:#9575CD;color:white;padding:6px 14px;border-radius:20px;font-size:12px;font-weight:700;"><?= count($reviews) ?> 件</span>
                </div>
            </div>
            
            <!-- レビュータイムライン -->
            <div class="reviews-timeline" style="display:flex;flex-direction:column;gap:20px;margin-bottom:30px;">
                <?php foreach ($reviews_paginated as $rev): ?>
                <div class="review-card" style="background:white;border-radius:12px;padding:20px;box-shadow:0 2px 8px rgba(0,0,0,0.08);border:1px solid #f0f0f0;">
                    <form method="POST" action="administrator.php?tab=reviews">
                        <input type="hidden" name="command" value="review_update">
                        <input type="hidden" name="review_id" value="<?= $rev['review_id'] ?>">
                        <input type="hidden" name="rating" id="rating_input_<?= $rev['review_id'] ?>" value="<?= $rev['rating'] ?>">
                        <input type="hidden" name="penalize_target" value="review">
                        <input type="hidden" name="penalize_id" value="<?= $rev['review_id'] ?>">
                        
                        <div class="review-header" style="display:flex;gap:15px;margin-bottom:15px;padding-bottom:15px;border-bottom:2px solid #f5f5f5;">
                            <!-- ユーザーアバター -->
                            <div class="user-avatar" style="width:50px;height:50px;border-radius:50%;background:#E6E0F8;display:flex;align-items:center;justify-content:center;color:#5B3256;font-size:22px;font-weight:700;flex-shrink:0;font-family:'Arial','Hiragino Kaku Gothic Pro','Meiryo',sans-serif;">
                                <?= mb_substr($rev['user_name'] ?? 'U', 0, 1, 'UTF-8') ?>
                            </div>
                            
                            <!-- レビュー情報 -->
                            <div style="flex:1;min-width:0;">
                                <div style="display:flex;align-items:center;gap:10px;margin-bottom:6px;">
                                    <span class="review-id-badge" style="background:linear-gradient(135deg,#5B3256 0%,#7d5a76 100%);color:white;padding:4px 10px;border-radius:12px;font-size:11px;font-weight:700;">ID: <?= $rev['review_id'] ?></span>
                                    <select name="user_id" style="padding:4px 8px;border:2px solid #e0e0e0;border-radius:6px;font-size:13px;font-weight:600;">
                                        <?php foreach ($users as $u): ?>
                                            <option value="<?= $u['user_id'] ?>" <?= ($u['user_id'] == ($rev['user_id'] ?? null)) ? 'selected' : '' ?>><?= h($u['user_name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <?php if ($rev['is_public'] == 1): ?>
                                        <label style="display:flex;align-items:center;gap:6px;cursor:pointer;">
                                            <input type="checkbox" class="review-public-checkbox" name="is_public" value="1" data-review-id="<?= $rev['review_id'] ?>" checked style="cursor:pointer;">
                                            <span style="background:#e8f5e9;color:#2e7d32;padding:4px 10px;border-radius:12px;font-size:11px;font-weight:700;">公開中</span>
                                        </label>
                                    <?php else: ?>
                                        <label style="display:flex;align-items:center;gap:6px;cursor:pointer;">
                                            <input type="checkbox" class="review-public-checkbox" name="is_public" value="1" data-review-id="<?= $rev['review_id'] ?>" style="cursor:pointer;">
                                            <span style="background:#ffebee;color:#c62828;padding:4px 10px;border-radius:12px;font-size:11px;font-weight:700;">非公開</span>
                                        </label>
                                    <?php endif; ?>
                                </div>
                                
                                <div style="display:flex;align-items:center;gap:10px;">
                                    <input type="text" name="book_title" value="<?= h($rev['book_title']) ?>" list="books_list" style="flex:1;padding:6px 10px;border:2px solid #e0e0e0;border-radius:6px;font-size:14px;font-weight:600;">
                                    <input type="hidden" name="book_id" value="<?= (int)($rev['book_id'] ?? 0) ?>">
                                    <div class="rating-stars" data-review-id="<?= $rev['review_id'] ?>" data-rating="<?= (int)$rev['rating'] ?>" style="display:flex;gap:4px;">
                                        <?php for ($s = 1; $s <= 5; $s++): ?>
                                            <span class="star" data-value="<?= $s ?>" onclick="submitRating(<?= $rev['review_id'] ?>, <?= $s ?>)" style="cursor:pointer;font-size:20px;">
                                                <?= ($rev['rating'] >= $s) ? '★' : '☆' ?>
                                            </span>
                                        <?php endfor; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="review-body" style="margin-bottom:15px;">
                            <label style="font-size:11px;color:#666;font-weight:600;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:6px;display:block;"><i class="fas fa-comment" style="margin-right:4px;"></i>レビュー本文</label>
                            <textarea name="comment" rows="4" style="width:100%;padding:12px 15px;border:2px solid #e0e0e0;border-radius:8px;font-size:14px;line-height:1.6;resize:vertical;"><?= h($rev['comment']) ?></textarea>
                        </div>
                        
                        <div class="review-footer" style="display:flex;gap:8px;padding-top:12px;border-top:1px solid #f0f0f0;">
                            <button type="submit" class="btn-icon btn-save" style="flex:1;"><i class="fas fa-save" style="margin-right:4px;"></i>保存</button>
                            <button type="submit" name="command" value="review_delete" class="btn-icon btn-delete" onclick="return confirm('このレビューを削除しますか？');"><i class="fas fa-trash"></i></button>
                        </div>
                    </form>
                </div>
                <?php endforeach; ?>
            </div>
            
            <datalist id="books_list">
                <?php foreach ($books as $b): ?>
                    <option value="<?= h($b['title']) ?>"></option>
                <?php endforeach; ?>
            </datalist>
            
            <table class="admin-table reviews-table" style="display:none;">
                <thead>
                    <tr>
                        <th style="width:50px">ID</th>
                        <th style="width:140px">ユーザー名</th>
                        <th style="width:240px">書籍名</th>
                        <th style="width:160px">評価</th>
                        <th style="width:40%">コメント</th>
                        <th style="width:90px">公開</th>
                        <th style="width:100px">操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($reviews_paginated as $rev): ?>
                    <form method="POST" action="administrator.php?tab=reviews">
                        <input type="hidden" name="command" value="review_update">
                        <input type="hidden" name="review_id" value="<?= $rev['review_id'] ?>">
                        <input type="hidden" name="rating" id="rating_input_<?= $rev['review_id'] ?>" value="<?= $rev['rating'] ?>">
                        <input type="hidden" name="penalize_target" value="review">
                        <input type="hidden" name="penalize_id" value="<?= $rev['review_id'] ?>">
                        <tr>
                            <td class="id-cell"><?= $rev['review_id'] ?></td>
                            <td>
                                <select name="user_id" class="review-user-select">
                                    <?php foreach ($users as $u): ?>
                                        <option value="<?= $u['user_id'] ?>" <?= ($u['user_id'] == ($rev['user_id'] ?? null)) ? 'selected' : '' ?>><?= h($u['user_name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td>
                                <input type="text" name="book_title" value="<?= h($rev['book_title']) ?>" list="books_list" class="review-book-input">
                                <input type="hidden" name="book_id" value="<?= (int)($rev['book_id'] ?? 0) ?>">
                            </td>
                            <td class="column-rating">
                                <div class="rating-stars" aria-label="評価" data-review-id="<?= $rev['review_id'] ?>" data-rating="<?= (int)$rev['rating'] ?>">
                                    <?php for ($s = 1; $s <= 5; $s++): ?>
                                        <span class="star" data-value="<?= $s ?>" onclick="submitRating(<?= $rev['review_id'] ?>, <?= $s ?>)">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="<?= ($rev['rating'] >= $s) ? '#FFD700' : '#ccc' ?>" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                <polygon points="12,2 15,9 22,9.5 17,14.5 18.5,22 12,18 5.5,22 7,14.5 2,9.5 9,9" fill="<?= ($rev['rating'] >= $s) ? '#FFD700' : 'none' ?>" />
                                            </svg>
                                        </span>
                                    <?php endfor; ?>
                                </div>
                            </td>
                            <td><textarea name="comment" rows="6" style="width:100%;padding:8px;font-size:13px;line-height:1.5;resize:vertical;min-height:6em;height:100px;border:1px solid #ddd;border-radius:4px;box-sizing:border-box;"><?= h($rev['comment']) ?></textarea></td>
                            <td>
                                <?php if ($rev['is_public'] == 1): ?>
                                    <label style="display:flex;align-items:center;gap:8px;">
                                        <input type="checkbox" class="review-public-checkbox" name="is_public" value="1" data-review-id="<?= $rev['review_id'] ?>" checked>
                                        <span class="badge badge-public" style="margin-left:8px;">公開</span>
                                    </label>
                                <?php else: ?>
                                    <label style="display:flex;align-items:center;gap:8px;">
                                        <input type="checkbox" class="review-public-checkbox" name="is_public" value="1" data-review-id="<?= $rev['review_id'] ?>">
                                        <span class="badge badge-private" style="margin-left:8px;">非公開</span>
                                    </label>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="action-buttons">
                                    <button type="submit" class="btn btn-update" title="更新"><i class="fas fa-save"></i></button>
                                    <button type="submit" name="command" value="review_delete" class="btn btn-delete" title="削除" onclick="return confirm('このレビューを削除しますか？')"><i class="fas fa-trash"></i></button>
                                </div>
                            </td>
                        </tr>
                    </form>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <datalist id="books_list">
                <?php foreach ($books as $b): ?>
                    <option value="<?= h($b['title']) ?>"></option>
                <?php endforeach; ?>
            </datalist>
            
            <!-- レビュー一覧のページ送り処理 -->
            <?php if ($reviews_total_pages > 1): 
                $window = 2;
                $start_page = max(1, $current_page - $window);
                $end_page = min($reviews_total_pages, $current_page + $window);
            ?>
            <div class="pagination">
                <a href="administrator.php?tab=reviews&page=<?= max(1, $current_page - 1) ?>" class="prev <?= $current_page <= 1 ? 'disabled' : '' ?>">«</a>
                <?php if ($start_page > 1): ?>
                    <a href="administrator.php?tab=reviews&page=1">1</a>
                    <?php if ($start_page > 2): ?><span class="dots">...</span><?php endif; ?>
                <?php endif; ?>
                <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
                    <a href="administrator.php?tab=reviews&page=<?= $i ?>" 
                       class="<?= $i == $current_page ? 'active' : '' ?>">
                        <?= $i ?>
                    </a>
                <?php endfor; ?>
                <?php if ($end_page < $reviews_total_pages): ?>
                    <?php if ($end_page < $reviews_total_pages - 1): ?><span class="dots">...</span><?php endif; ?>
                    <a href="administrator.php?tab=reviews&page=<?= $reviews_total_pages ?>"><?= $reviews_total_pages ?></a>
                <?php endif; ?>
                <a href="administrator.php?tab=reviews&page=<?= min($reviews_total_pages, $current_page + 1) ?>" class="next <?= $current_page >= $reviews_total_pages ? 'disabled' : '' ?>">»</a>
            </div>
            <?php endif; ?>        
        </div>
    </div>
    <div id="tab-genres" class="tab-content <?= $activeTab === 'genres' ? 'active' : '' ?>">
        <div class="admin-section">
            <div class="section-header">
                <h2><i class="fas fa-tags"></i> ジャンル一覧</h2>
                <div style="display:flex;align-items:center;gap:10px;">
                    <span class="count" style="background:#9575CD;color:white;padding:6px 14px;border-radius:20px;font-size:12px;font-weight:700;"><?= count($genres) ?> 件</span>
                </div>
            </div>
            
            <!-- ジャンルバッジリスト -->
            <div class="genres-badge-list" style="display:flex;flex-wrap:wrap;gap:15px;margin:0 auto 30px;justify-content:center;max-width:1100px;padding:0 16px;box-sizing:border-box;">
                <!-- 新規ジャンル追加（一番上） -->
                <div class="genre-badge-card genre-add-card" style="background:white;border-radius:12px;padding:15px 20px;box-shadow:0 2px 8px rgba(0,0,0,0.08);border:1px solid #f0f0f0;width:100%;">
                    <form method="POST" action="administrator.php?tab=genres" style="display:flex;align-items:center;gap:12px;margin:0;">
                        <input type="hidden" name="command" value="genre_insert">
                        
                        <i class="fas fa-plus-circle" style="color:#5B3256;font-size:24px;"></i>
                        
                        <input type="text" name="genre_name" placeholder="新しいジャンル名" required style="padding:8px 12px;border:2px solid #e0e0e0;border-radius:6px;font-size:13px;font-weight:600;flex:1;min-width:150px;">
                        
                        <button type="submit" class="btn-icon" style="background:linear-gradient(135deg,#5B3256 0%,#8B5A8B 100%);color:white;box-shadow:0 2px 6px rgba(91,50,86,0.3);padding:6px 12px;"><i class="fas fa-plus" style="margin-right:4px;"></i>追加</button>
                    </form>
                </div>
                
                <?php foreach ($genres_paginated as $genre): ?>
                <div class="genre-badge-card" style="background:white;border-radius:12px;padding:15px 20px;box-shadow:0 2px 8px rgba(0,0,0,0.08);border:1px solid #f0f0f0;display:flex;align-items:center;gap:12px;">
                    <form method="POST" action="administrator.php?tab=genres" style="display:flex;align-items:center;gap:12px;margin:0;">
                        <input type="hidden" name="command" value="genre_update">
                        <input type="hidden" name="genre_id" value="<?= $genre['genre_id'] ?>">
                        
                        <span class="genre-id-badge" style="background:linear-gradient(135deg,#5B3256 0%,#7d5a76 100%);color:white;width:34px;height:34px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;font-size:14px;font-weight:700;flex-shrink:0;"><?= $genre['genre_id'] ?></span>
                        
                        <i class="fas fa-tag" style="color:#e91e63;font-size:18px;"></i>
                        
                        <input type="text" name="genre_name" value="<?= h($genre['genre_name']) ?>" required style="padding:8px 12px;border:2px solid #e0e0e0;border-radius:6px;font-size:13px;font-weight:600;min-width:150px;">
                        
                        <button type="submit" class="btn-icon" style="background:linear-gradient(135deg,#1976d2 0%,#42a5f5 100%);color:white;box-shadow:0 2px 6px rgba(25,118,210,0.18);padding:6px 12px;"><i class="fas fa-save"></i></button>
                    </form>
                    
                    <form method="POST" action="administrator.php?tab=genres" style="margin:0;">
                        <input type="hidden" name="command" value="genre_delete">
                        <input type="hidden" name="genre_id" value="<?= $genre['genre_id'] ?>">
                        <button type="submit" class="btn-icon btn-delete" onclick="return confirm('このジャンルを削除しますか？');" style="padding:6px 12px;background:#fff;color:#ef6c00;border:1px solid rgba(239,108,0,0.18);"><i class="fas fa-trash"></i></button>
                    </form>
                </div>
                <?php endforeach; ?>
            </div>
            
            <table class="admin-table" style="display:none;">
                <thead>
                    <tr>
                        <th style="width:50px">ID</th>
                        <th style="width:400px;">ジャンル名</th>
                        <th style="width:100px">操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($genres_paginated as $genre): // 既存のジャンル一覧をループ表示 ?>
                        <tr class="genre-row" data-genre-id="<?= $genre['genre_id'] ?>" data-genre-name="<?= h($genre['genre_name']) ?>">
                            <td class="id-cell"><?= $genre['genre_id'] ?></td>
                            <td>
                                <form method="POST" action="administrator.php?tab=genres" class="genre-edit-form" style="margin:0; display:flex; align-items:center; justify-content:flex-end; gap:8px;">
                                    <input type="hidden" name="command" value="genre_update">
                                    <input type="hidden" name="genre_id" value="<?= $genre['genre_id'] ?>">
                                    <input type="text" name="genre_name" value="<?= h($genre['genre_name']) ?>" required class="genre-input">
                                    <div class="action-buttons" style="justify-content:flex-end;">
                                        <button type="submit" class="btn btn-update" title="更新"><i class="fas fa-save"></i></button>
                                    </div>
                                </form>
                            </td>
                            <td style="text-align:left;">
                                <form method="POST" action="administrator.php?tab=genres" style="display:inline-flex;margin:0 0 0 6px;align-items:center;">
                                    <input type="hidden" name="command" value="genre_delete">
                                    <input type="hidden" name="genre_id" value="<?= $genre['genre_id'] ?>">
                                    <button type="submit" class="btn btn-delete" title="削除" onclick="return confirm('このジャンルを削除しますか？')"><i class="fas fa-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    
                        <tr class="add-row" id="genres-add-row">
                            <td class="id-cell"><i class="fas fa-plus"></i></td>
                            <td>
                                <form method="POST" action="administrator.php?tab=genres" style="margin:0;display:flex;gap:8px;align-items:center;">
                                    <input type="hidden" name="command" value="genre_insert">
                                    <input type="text" name="genre_name" placeholder="ジャンル名" aria-label="ジャンル名" required class="genre-input" style="flex:1;">
                                    <button type="submit" class="btn btn-add" title="追加"><i class="fas fa-plus"></i></button>
                                </form>
                            </td>
                            <td></td>
                        </tr>
                </tbody>
            </table>
            
            <!-- 登録住所のページ送り処理 -->
            <?php if ($genres_total_pages > 1): 
                $window = 2;
                $start_page = max(1, $current_page - $window);
                $end_page = min($genres_total_pages, $current_page + $window);
            ?>
            <div class="pagination">
                <a href="administrator.php?tab=genres&page=<?= max(1, $current_page - 1) ?>" class="prev <?= $current_page <= 1 ? 'disabled' : '' ?>">«</a>
                <?php if ($start_page > 1): ?>
                    <a href="administrator.php?tab=genres&page=1">1</a>
                    <?php if ($start_page > 2): ?><span class="dots">...</span><?php endif; ?>
                <?php endif; ?>
                <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
                    <a href="administrator.php?tab=genres&page=<?= $i ?>" 
                       class="<?= $i == $current_page ? 'active' : '' ?>">
                        <?= $i ?>
                    </a>
                <?php endfor; ?>
                <?php if ($end_page < $genres_total_pages): ?>
                    <?php if ($end_page < $genres_total_pages - 1): ?><span class="dots">...</span><?php endif; ?>
                    <a href="administrator.php?tab=genres&page=<?= $genres_total_pages ?>"><?= $genres_total_pages ?></a>
                <?php endif; ?>
                <a href="administrator.php?tab=genres&page=<?= min($genres_total_pages, $current_page + 1) ?>" class="next <?= $current_page >= $genres_total_pages ? 'disabled' : '' ?>">»</a>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <div id="tab-winners" class="tab-content <?= $activeTab === 'winners' ? 'active' : '' ?>">
        <div class="admin-section">
            <div class="section-header">
                <h2><i class="fas fa-trophy"></i> 当選者一覧</h2>
                <div style="display:flex; align-items:center; gap:15px;">
                    <span class="count"><?= count($winners) ?> 件</span>
                </div>
            </div>
            
            <!-- 当選者一覧テーブル -->
            <div class="winners-table-container">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>当選者名</th>
                            <th>キャンペーン名</th>
                            <th>当選日時</th>
                            <th>応募口数</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($winners_paginated as $winner): ?>
                            <tr>
                                <td>
                                    <div style="display:flex;align-items:center;gap:10px;">
                                        <?php // 画像があれば表示、なければイニシャルの円を表示 ?>
                                        <?php if (!empty($winner['user_avatar']) && file_exists(__DIR__ . '/' . $winner['user_avatar'])): ?>
                                            <img src="<?= htmlspecialchars($winner['user_avatar']) ?>" alt="avatar" style="width:40px;height:40px;border-radius:50%;object-fit:cover;border:2px solid #e0e0e0;">
                                        <?php else: ?>
                                            <span class="avatar-circle" style="width:40px;height:40px;border-radius:50%;display:flex;align-items:center;justify-content:center;background:#efe5fb;color:#5B3256;font-weight:700;font-size:16px;"><?= htmlspecialchars(mb_substr($winner['user_name'], 0, 1, 'UTF-8')) ?></span>
                                        <?php endif; ?>
                                        <span style="font-weight:600;color:#2c2c2c;"><?= h($winner['user_name']) ?></span>
                                    </div>
                                </td>
                                <td><?= h($winner['campaign_name']) ?></td>
                                <td><?= date('Y/m/d H:i', strtotime($winner['created_at'])) ?></td>
                                <td><?= (int)$winner['is_winner'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($winners_paginated)): ?>
                            <tr>
                                <td colspan="4" style="text-align:center; padding:40px; color:#666;">当選者がいません</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- ページネーション -->
            <?php if ($winners_total_pages > 1): 
                $window = 2;
                $start_page = max(1, $current_page - $window);
                $end_page = min($winners_total_pages, $current_page + $window);
            ?>
            <div class="pagination">
                <a href="administrator.php?tab=winners&page=<?= max(1, $current_page - 1) ?>" class="prev <?= $current_page <= 1 ? 'disabled' : '' ?>">«</a>
                <?php if ($start_page > 1): ?>
                    <a href="administrator.php?tab=winners&page=1">1</a>
                    <?php if ($start_page > 2): ?><span class="dots">...</span><?php endif; ?>
                <?php endif; ?>
                <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
                    <a href="administrator.php?tab=winners&page=<?= $i ?>" 
                       class="<?= $i == $current_page ? 'active' : '' ?>">
                        <?= $i ?>
                    </a>
                <?php endfor; ?>
                <?php if ($end_page < $winners_total_pages): ?>
                    <?php if ($end_page < $winners_total_pages - 1): ?><span class="dots">...</span><?php endif; ?>
                    <a href="administrator.php?tab=winners&page=<?= $winners_total_pages ?>"><?= $winners_total_pages ?></a>
                <?php endif; ?>
                <a href="administrator.php?tab=winners&page=<?= min($winners_total_pages, $current_page + 1) ?>" class="next <?= $current_page >= $winners_total_pages ? 'disabled' : '' ?>">»</a>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <div id="tab-inquiries" class="tab-content <?= $activeTab==='inquiries'?'active':'' ?>">
        <div class="admin-section">
            <div class="section-header">
                <h2><i class="fas fa-envelope"></i> お問い合わせ一覧</h2>
                <div style="display:flex;align-items:center;gap:10px;">
                    <span class="count" style="background:#9575CD;color:white;padding:6px 14px;border-radius:20px;font-size:12px;font-weight:700;"><?= count($contacts) ?> 件</span>
                </div>
            </div>
            
            <!-- お問い合わせメッセージカードリスト -->
            <div class="inquiries-card-list" style="display:flex;flex-direction:column;gap:20px;margin-bottom:30px;">
                <?php foreach (array_slice($contacts, $offset, $items_per_page) as $contact): ?>
                <div class="inquiry-card" style="background:white;border-radius:12px;padding:20px;box-shadow:0 2px 8px rgba(0,0,0,0.08);border:1px solid #f0f0f0;">
                    <div class="inquiry-header" style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:15px;padding-bottom:15px;border-bottom:2px solid #f5f5f5;">
                        <div>
                            <div style="display:flex;align-items:center;gap:10px;margin-bottom:6px;">
                                <span class="inquiry-id-badge" style="background:linear-gradient(135deg,#5B3256 0%,#7d5a76 100%);color:white;padding:6px 14px;border-radius:20px;font-size:12px;font-weight:700;">問 #<?= $contact['contact_id'] ?></span>
                                <?php if ($contact['status'] == 'replied'): ?>
                                    <span style="background:#e8f5e9;color:#2e7d32;padding:6px 12px;border-radius:16px;font-size:12px;font-weight:700;"><i class="fas fa-check" style="margin-right:4px;"></i>返信済み</span>
                                <?php else: ?>
                                    <span style="background:#fff3e0;color:#ef6c00;padding:6px 12px;border-radius:16px;font-size:12px;font-weight:700;"><i class="fas fa-clock" style="margin-right:4px;"></i>未対応</span>
                                <?php endif; ?>
                            </div>
                            <div style="display:flex;align-items:center;gap:15px;color:#666;font-size:13px;">
                                <span><i class="fas fa-user" style="margin-right:4px;"></i><?= h($contact['name']) ?></span>
                                <span><i class="fas fa-envelope" style="margin-right:4px;"></i><?= h($contact['email']) ?></span>
                                <span><i class="fas fa-calendar" style="margin-right:4px;"></i><?= $contact['created_at'] ?></span>
                            </div>
                        </div>
                        <form method="POST" action="administrator.php?tab=inquiries" style="margin-left:10px;">
                            <input type="hidden" name="command" value="contact_delete">
                            <input type="hidden" name="contact_id" value="<?= $contact['contact_id'] ?>">
                            <button type="submit" onclick="return confirm('このお問い合わせを削除しますか？')" style="background:#f44336;color:white;border:none;padding:8px 16px;border-radius:6px;font-size:12px;cursor:pointer;"><i class="fas fa-trash" style="margin-right:4px;"></i>削除</button>
                        </form>

                    </div>
                    
                    <div class="inquiry-body" style="margin-bottom:15px;">
                        <div style="background:#f8f9fa;padding:15px;border-radius:8px;border-left:4px solid #5B3256;margin-bottom:15px;">
                            <div style="font-size:11px;color:#666;font-weight:600;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:6px;"><i class="fas fa-question-circle" style="margin-right:4px;"></i>お問い合わせ内容</div>
                            <div style="font-size:14px;line-height:1.6;color:#333;"><?= nl2br(h($contact['message'])) ?></div>
                        </div>
                        
                        <?php if ($contact['status'] == 'replied'): ?>
                            <div style="background:#e8f5e9;padding:15px;border-radius:8px;border-left:4px solid #2e7d32;">
                                <div style="font-size:11px;color:#2e7d32;font-weight:600;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:6px;"><i class="fas fa-reply" style="margin-right:4px;"></i>返信内容</div>
                                <div style="font-size:14px;line-height:1.6;color:#1b5e20;"><?= nl2br(h($contact['reply_content'])) ?></div>
                            </div>
                        <?php else: ?>
                            <form method="POST" action="administrator.php?tab=inquiries">
                                <input type="hidden" name="command" value="reply_submit">
                                <input type="hidden" name="contact_id" value="<?= $contact['contact_id'] ?>">
                                
                                <div style="margin-bottom:12px;">
                                    <label style="font-size:11px;color:#666;font-weight:600;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:6px;display:block;"><i class="fas fa-list-ul" style="margin-right:4px;"></i>テンプレート選択</label>
                                    <select class="template-select" onchange="applyTemplate(this.value, 'reply_box_<?= $contact['contact_id'] ?>')" style="width:100%;padding:8px 12px;border:2px solid #e0e0e0;border-radius:6px;font-size:13px;">
                                        <option value="">テンプレートを選択...</option>
                                        <option value="standard">基本回答</option>
                                        <option value="shipping">配送について</option>
                                        <option value="stock">在庫について</option>
                                    </select>
                                </div>
                                
                                <div style="margin-bottom:12px;">
                                    <label style="font-size:11px;color:#666;font-weight:600;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:6px;display:block;"><i class="fas fa-reply" style="margin-right:4px;"></i>返信内容</label>
                                    <textarea name="reply_text" id="reply_box_<?= $contact['contact_id'] ?>" rows="4" required placeholder="返信内容を入力..." style="width:100%;padding:12px 15px;border:2px solid #e0e0e0;border-radius:8px;font-size:14px;line-height:1.6;resize:vertical;"></textarea>
                                </div>
                                
                                <div style="background:#f9f9f9;padding:15px;border:2px dashed #d0d0d0;border-radius:8px;margin-bottom:12px;">
                                    <label style="display:flex;align-items:center;gap:8px;cursor:pointer;margin-bottom:10px;">
                                        <input type="checkbox" name="add_to_faq" value="1" onclick="toggleFaqFields(this, 'faq_fields_<?= $contact['contact_id'] ?>')" style="cursor:pointer;">
                                        <span style="font-size:12px;font-weight:600;color:#666;"><i class="fas fa-question-circle" style="margin-right:4px;"></i>FAQにも登録する</span>
                                    </label>
                                    
                                    <div id="faq_fields_<?= $contact['contact_id'] ?>" style="display:none;">
                                        <div style="margin-bottom:8px;">
                                            <input type="text" name="faq_question" placeholder="Q. 質問タイトル" value="Q. <?= h($contact['message']) ?>" style="width:100%;padding:8px 12px;border:2px solid #e0e0e0;border-radius:6px;font-size:13px;">
                                        </div>
                                        <div>
                                            <textarea name="faq_answer" placeholder="A. 回答" rows="2" style="width:100%;padding:8px 12px;border:2px solid #e0e0e0;border-radius:6px;font-size:13px;resize:vertical;"></textarea>
                                        </div>
                                    </div>
                                </div>
                                
                                <button type="submit" class="btn-icon" style="width:100%;background:linear-gradient(135deg,#2196f3 0%,#42a5f5 100%);color:white;box-shadow:0 2px 6px rgba(33,150,243,0.3);"><i class="fas fa-paper-plane" style="margin-right:6px;"></i>返信を送信</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            
            <table class="admin-table" style="display:none;">
                <thead>
                    <tr>
                        <th style="width:200px;">送信者</th>
                        <th>内容</th>
                        <th style="width:300px;">返信アクション</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach (array_slice($contacts, $offset, $items_per_page) as $contact): ?>
                    <tr>
                        <td style="vertical-align:top;">
                            <strong><?= h($contact['name']) ?></strong><br>
                            <span style="font-size:0.8rem; color:#666;"><?= h($contact['email']) ?></span><br>
                            <span style="font-size:0.8rem;"><?= $contact['created_at'] ?></span>
                        </td>
                        <td style="vertical-align:top;">
                            <div style="font-weight:bold; margin-bottom:10px;">Q. <?= nl2br(h($contact['message'])) ?></div>
                            <?php if ($contact['status'] == 'replied'): ?>
                                <div style="background:#e8f5e9; padding:10px; border-left:3px solid #2e7d32; font-size:0.9rem;">
                                    <strong><i class="fas fa-check"></i> 返信済み:</strong><br>
                                    <?= nl2br(h($contact['reply_content'])) ?>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td style="vertical-align:top;">
                            <?php if ($contact['status'] != 'replied'): ?>
                                <form method="POST" action="administrator.php?tab=inquiries">
                                    <input type="hidden" name="command" value="reply_submit">
                                    <input type="hidden" name="contact_id" value="<?= $contact['contact_id'] ?>">
                                    
                                    <select class="template-select" onchange="applyTemplate(this.value, 'reply_box_<?= $contact['contact_id'] ?>')" style="width:100%; padding:6px; margin-bottom:5px;">
                                        <option value="">テンプレート選択</option>
                                        <option value="standard">基本回答</option>
                                        <option value="shipping">配送について</option>
                                        <option value="stock">在庫について</option>
                                    </select>
                                    <textarea name="reply_text" 
                                              id="reply_box_<?= $contact['contact_id'] ?>"
                                              rows="4" 
                                              class="reply-box"
                                              required placeholder="返信内容を入力..."></textarea>
                                    
                                    <div style="margin-top: 10px; padding: 10px; background: #f9f9f9; border: 1px dashed #ccc; border-radius: 4px;">
                                        <label style="font-weight: bold; cursor: pointer; display: block;">
                                            <input type="checkbox" 
                                                   name="add_to_faq" 
                                                   value="1" 
                                                   onclick="toggleFaqFields(this, 'faq_fields_<?= $contact['contact_id'] ?>')">
                                            FAQにも登録する
                                        </label>

                                        <div id="faq_fields_<?= $contact['contact_id'] ?>" style="display: none; margin-top: 10px; padding-top: 10px; border-top: 1px solid #ddd;">
                                            <p style="font-size: 0.8rem; color: #666; margin-bottom: 5px;">
                                                <i class="fas fa-info-circle"></i> FAQ用に内容を編集してください:
                                            </p>
                                            
                                            <input type="text" 
                                                   name="faq_question" 
                                                   style="width: 100%; margin-bottom: 5px; padding: 5px; box-sizing: border-box;" 
                                                   placeholder="Q. 質問タイトル (例: 返品はできますか？)"
                                                   value="Q. <?= h($contact['message']) ?>">

                                            <textarea name="faq_answer" 
                                                      style="width: 100%; height: 60px; padding: 5px; box-sizing: border-box;" 
                                                      placeholder="A. 回答 (例: はい、可能です。)"></textarea>
                                        </div>
                                    </div>

                                    <button type="submit" class="btn btn-add" style="margin-top:5px; width:100%;">
                                        <i class="fas fa-paper-plane"></i> 返信 (& FAQ保存)
                                    </button>
                                </form>
                            <?php else: ?>
                                <button disabled class="btn" style="background:#eee; color:#999; border:1px solid #ccc; width:100%;">完了</button>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            
            <!-- Pagination for inquiries -->
            <?php 
                $contacts_total = count($contacts);
                $contacts_total_pages = ceil($contacts_total / $items_per_page);
            ?>
            <?php if ($contacts_total_pages > 1): 
                $window = 2;
                $start_page = max(1, $current_page - $window);
                $end_page = min($contacts_total_pages, $current_page + $window);
            ?>
            <div class="pagination">
                <a href="administrator.php?tab=inquiries&page=<?= max(1, $current_page - 1) ?>" class="prev <?= $current_page <= 1 ? 'disabled' : '' ?>">«</a>
                <?php if ($start_page > 1): ?>
                    <a href="administrator.php?tab=inquiries&page=1">1</a>
                    <?php if ($start_page > 2): ?><span class="dots">...</span><?php endif; ?>
                <?php endif; ?>
                <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
                    <a href="administrator.php?tab=inquiries&page=<?= $i ?>" 
                       class="<?= $i == $current_page ? 'active' : '' ?>">
                        <?= $i ?>
                    </a>
                <?php endfor; ?>
                <?php if ($end_page < $contacts_total_pages): ?>
                    <?php if ($end_page < $contacts_total_pages - 1): ?><span class="dots">...</span><?php endif; ?>
                    <a href="administrator.php?tab=inquiries&page=<?= $contacts_total_pages ?>"><?= $contacts_total_pages ?></a>
                <?php endif; ?>
                <a href="administrator.php?tab=inquiries&page=<?= min($contacts_total_pages, $current_page + 1) ?>" class="next <?= $current_page >= $contacts_total_pages ? 'disabled' : '' ?>">»</a>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- 注文詳細モーダル -->
<style>
.modal { position:fixed; z-index:9999; left:0; top:0; width:100%; height:100%; display:none; }
.modal-overlay{ position:absolute; left:0; top:0; right:0; bottom:0; background:rgba(0,0,0,0.5); }
.modal-content{ position:relative; background:#fff; max-width:900px; margin:40px auto; padding:20px; border-radius:6px; overflow:auto; max-height:80vh; box-sizing:border-box; }
.book-edit-modal-content{ max-width:1000px; }
.modal-close{ position:absolute; right:10px; top:8px; border:none; background:none; font-size:28px; cursor:pointer; }
.order-item{ display:flex; gap:10px; border-bottom:1px solid #eee; padding:10px 0; align-items:center; }
.order-item img{ width:60px; height:auto; object-fit:cover; border-radius:4px; }
.status-badge { display:inline-block; padding:6px 10px; border-radius:4px; font-size:13px; }
.status-completed{ background:#e8f5e9; color:#2e7d32; }
.status-shipped{ background:#e3f2fd; color:#1565c0; }
.status-pending{ background:#fff3e0; color:#ef6c00; }
.status-cancelled{ background:#ffebee; color:#c62828; }

/* ========================================
   書籍一覧 - 大きな表紙表示スタイル
   ======================================== */

/* リスト全体のコンテナ */
.books-display-list {
    display: flex;
    flex-direction: column;
    gap: 25px;
    margin-bottom: 30px;
}

/* 各書籍アイテムの行 */
.book-item-row {
    display: flex;
    gap: 25px;
    background: white;
    border-radius: 12px;
    padding: 20px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
    transition: all 0.3s ease;
    border: 1px solid #f0f0f0;
}

.book-item-row:hover {
    box-shadow: 0 4px 16px rgba(91, 50, 86, 0.15);
    transform: translateY(-2px);
}

/* 左側：表紙画像（大きく表示） */
.book-cover-large {
    flex-shrink: 0;
    width: 160px;
    display: flex;
    align-items: flex-start;
}

.cover-image-large {
    width: 100%;
    height: auto;
    max-height: 230px;
    object-fit: contain;
    border-radius: 8px;
    box-shadow: 0 4px 12px rgba(0,0,0,0.2);
    transition: transform 0.3s ease;
}

.cover-image-large:hover {
    transform: scale(1.05);
}

/* 右側：書籍情報エリア */
.book-info-content {
    flex: 1;
    display: flex;
    flex-direction: column;
    gap: 15px;
    min-width: 0;
}

/* ヘッダー行（ID + タイトル + ボタン） */
.book-info-header {
    display: flex;
    align-items: flex-start;
    gap: 15px;
    padding-bottom: 12px;
    border-bottom: 2px solid #f5f5f5;
}

.book-id-badge {
    background: linear-gradient(135deg, #5B3256 0%, #7d5a76 100%);
    color: white;
    padding: 6px 14px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 0.5px;
    white-space: nowrap;
    box-shadow: 0 2px 4px rgba(91, 50, 86, 0.3);
}

.book-title-main {
    flex: 1;
    min-width: 0;
}

.book-title-main h3 {
    margin: 0;
    font-size: 20px;
    font-weight: 700;
    color: #2c2c2c;
    line-height: 1.4;
    margin-bottom: 6px;
}

.book-title-kana {
    font-size: 13px;
    color: #888;
    font-weight: 400;
}

.book-action-buttons {
    display: flex;
    gap: 8px;
    flex-shrink: 0;
}

.btn-icon {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 9px 16px;
    border: none;
    border-radius: 6px;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s ease;
    white-space: nowrap;
}

.btn-edit {
    background: linear-gradient(135deg, #4caf50 0%, #66bb6a 100%);
    color: white;
    box-shadow: 0 2px 6px rgba(76, 175, 80, 0.3);
}

.btn-edit:hover {
    background: linear-gradient(135deg, #45a049 0%, #5cb85f 100%);
    transform: translateY(-2px);
    box-shadow: 0 4px 10px rgba(76, 175, 80, 0.4);
}

.btn-delete {
    background: linear-gradient(135deg, #f44336 0%, #e57373 100%);
    color: white;
    box-shadow: 0 2px 6px rgba(244, 67, 54, 0.3);
}

.btn-delete:hover {
    background: linear-gradient(135deg, #da190b 0%, #ef5350 100%);
    transform: translateY(-2px);
    box-shadow: 0 4px 10px rgba(244, 67, 54, 0.4);
}

/* メタ情報行 */
.book-meta-row {
    display: flex;
    flex-wrap: wrap;
    gap: 20px;
    padding: 12px 0;
    background: #fafafa;
    border-radius: 8px;
    padding: 12px 18px;
}

.meta-item {
    display: flex;
    align-items: center;
    gap: 8px;
}

.meta-label {
    font-size: 12px;
    color: #666;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.meta-value {
    font-size: 15px;
    color: #333;
    font-weight: 600;
}

.meta-value.price {
    color: #e91e63;
    font-size: 17px;
}

.meta-value.stock {
    color: #4caf50;
}

.meta-kana {
    font-size: 12px;
    color: #999;
    margin-left: 4px;
}

/* カテゴリバッジ（大きめ） */
.category-badge-large {
    display: inline-block;
    padding: 8px 18px;
    border-radius: 20px;
    font-weight: 700;
    font-size: 13px;
    letter-spacing: 0.5px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

/* ========================================
   編集可能エリアのスタイル
   ======================================== */

.book-editable-section {
    background: linear-gradient(135deg, #f8f9fa 0%, #ffffff 100%);
    border: 2px dashed #d0d0d0;
    border-radius: 10px;
    padding: 20px;
    margin-top: 15px;
}

.editable-row {
    display: flex;
    gap: 20px;
    margin-bottom: 18px;
}

.editable-field {
    flex: 1;
}

.synopsis-field {
    margin-top: 5px;
}

.field-label {
    display: flex;
    align-items: center;
    gap: 6px;
    font-size: 12px;
    font-weight: 700;
    color: #5B3256;
    text-transform: uppercase;
    letter-spacing: 0.8px;
    margin-bottom: 8px;
}

.edit-icon {
    color: #4caf50;
    font-size: 11px;
}

.input-wrapper {
    position: relative;
    display: flex;
    align-items: center;
}

.currency-symbol {
    position: absolute;
    left: 12px;
    font-weight: 700;
    color: #e91e63;
    font-size: 16px;
    pointer-events: none;
}

.unit-label {
    margin-left: 8px;
    font-size: 13px;
    color: #666;
    font-weight: 600;
}

.editable-input {
    width: 100%;
    padding: 12px 15px;
    border: 2px solid #e0e0e0;
    border-radius: 8px;
    font-size: 16px;
    font-weight: 600;
    transition: all 0.2s ease;
    background: white;
}

.price-input {
    padding-left: 35px;
    color: #e91e63;
}

.stock-input {
    color: #4caf50;
}

.editable-input:focus {
    outline: none;
    border-color: #5B3256;
    box-shadow: 0 0 0 3px rgba(91, 50, 86, 0.1);
}

.editable-textarea {
    width: 100%;
    padding: 12px 15px;
    border: 2px solid #e0e0e0;
    border-radius: 8px;
    font-size: 14px;
    line-height: 1.6;
    resize: vertical;
    transition: all 0.2s ease;
    font-family: inherit;
    background: white;
}

.editable-textarea:focus {
    outline: none;
    border-color: #5B3256;
    box-shadow: 0 0 0 3px rgba(91, 50, 86, 0.1);
}

/* 保存ボタン */
.btn-save {
    background: linear-gradient(135deg, #2196f3 0%, #42a5f5 100%);
    color: white;
    box-shadow: 0 2px 6px rgba(33, 150, 243, 0.3);
}

.btn-save:hover {
    background: linear-gradient(135deg, #1976d2 0%, #2196f3 100%);
    transform: translateY(-2px);
    box-shadow: 0 4px 10px rgba(33, 150, 243, 0.4);
}

/* 削除セクション */
.book-delete-section {
    margin-top: 12px;
    padding-top: 12px;
    border-top: 1px solid #f0f0f0;
    text-align: right;
}

/* レスポンシブ対応 */
@media (max-width: 768px) {
    .book-item-row {
        flex-direction: column;
        gap: 15px;
    }
    
    .book-cover-large {
        width: 120px;
        margin: 0 auto;
    }
    
    .book-info-header {
        flex-direction: column;
    }
    
    .book-action-buttons {
        width: 100%;
        justify-content: center;
    }
    
    .book-meta-row {
        flex-direction: column;
        gap: 10px;
    }
}

/* 旧スタイルとの互換性 */
.campaign-cover-large { width:320px; flex-shrink:0; overflow:hidden; border-radius:12px; box-shadow: 0 4px 12px rgba(0,0,0,0.08); }
.campaign-image-large { width:100%; height:320px; object-fit:cover; display:block; border-radius:12px; transition: transform 0.25s ease; }
.campaign-cover-large:hover .campaign-image-large { transform: scale(1.03); }
.campaign-banner-section { border: 1px solid #eee; background: #fafafa; }
.campaign-banner-section .banner-placeholder { display:flex;flex-direction:column;align-items:center;justify-content:center;height:100%;padding:18px;color:#999; transition: opacity 0.18s ease; }
.campaign-banner-section .cover-preview { transition: opacity 0.2s ease; }

/* When a cover is present, hide the placeholder and prevent pointer interaction */
.campaign-cover-large.has-cover > .banner-placeholder { display: none !important; pointer-events: none; }
/* Ensure the cover image fills the container when present */
.campaign-cover-large .campaign-image-large { width:100%; height:320px; object-fit:cover; display:block; }
.campaign-cover-large .campaign-image-large.hidden { display:none; }
.text-center {
    text-align: center;
}

.text-right {
    text-align: right;
    font-weight: 600;
    color: #333;
} 
</style>

<div id="orderModal" class="modal" role="dialog" aria-hidden="true">
  <div class="modal-overlay" onclick="closeOrderModal()"></div>
  <div class="modal-content" role="document">
    <button class="modal-close" onclick="closeOrderModal()" aria-label="閉じる">&times;</button>
    <div id="orderModalInner"></div>
  </div>
</div>

<!-- 書籍編集モーダル -->
<div id="bookEditModal" class="modal" role="dialog" aria-hidden="true">
  <div class="modal-overlay" onclick="closeBookEditModal()"></div>
  <div class="modal-content book-edit-modal-content" role="document">
    <button class="modal-close" onclick="closeBookEditModal()" aria-label="閉じる">&times;</button>
    <div id="bookEditModalInner">
      <form method="POST" action="administrator.php?tab=books" enctype="multipart/form-data" id="bookEditForm">
        <input type="hidden" name="command" value="book_update">
        <input type="hidden" name="book_id" id="edit_book_id">
        
        <h2 style="margin-top:0; margin-bottom:20px; color:#5B3256;">
          <i class="fas fa-edit"></i> 書籍情報の編集
        </h2>
        
        <div style="display:grid; grid-template-columns: 200px 1fr; gap:30px; margin-bottom:25px;">
          <div>
            <label style="display:block; margin-bottom:8px; font-weight:600;">表紙画像</label>
            <div style="position:relative; cursor:pointer;" onclick="document.getElementById('edit_cover_file').click()">
              <img id="edit_cover_preview" src="images/no-image.png" style="width:100%; border-radius:8px; box-shadow:0 2px 8px rgba(0,0,0,0.1);" alt="表紙">
              <div style="position:absolute; bottom:8px; right:8px; background:rgba(0,0,0,0.7); color:white; padding:6px 10px; border-radius:4px; font-size:12px;">
                <i class="fas fa-camera"></i> 変更
              </div>
            </div>
            <input type="file" id="edit_cover_file" name="cover_image_file" style="display:none;" accept="image/*" onchange="previewEditCoverImage(this)">
            <input type="hidden" name="cover_image_url" id="edit_cover_url">
          </div>
          
          <div style="display:flex; flex-direction:column; gap:18px;">
            <div>
              <label style="display:block; margin-bottom:6px; font-weight:600;">タイトル <span style="color:#e91e63;">*</span></label>
              <input type="text" name="title" id="edit_title" required style="width:100%; padding:10px; border:1px solid #ddd; border-radius:4px; font-size:15px;">
            </div>
            
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:15px;">
              <div>
                <label style="display:block; margin-bottom:6px; font-weight:600;">著者 <span style="color:#e91e63;">*</span></label>
                <input type="text" name="author" id="edit_author" required style="width:100%; padding:10px; border:1px solid #ddd; border-radius:4px; font-size:15px;">
              </div>
              <div>
                <label style="display:block; margin-bottom:6px; font-weight:600;">カテゴリ <span style="color:#e91e63;">*</span></label>
                <select name="category" id="edit_category" style="width:100%; padding:10px; border:1px solid #ddd; border-radius:4px; font-size:15px;">
                  <option value="comic">漫画</option>
                  <option value="novel">小説</option>
                  <option value="study">学習</option>
                </select>
              </div>

              <div>
                <label style="display:block; margin-bottom:6px; font-weight:600;">ジャンル <small style="color:#666;">(複数選択可)</small></label>
                <select name="genres[]" id="edit_genres" multiple size="5" style="width:100%; padding:10px; border:1px solid #ddd; border-radius:4px; font-size:14px; height:auto;">
                  <?php foreach ($genres as $g): ?>
                    <option value="<?= $g['genre_id'] ?>"><?= h($g['genre_name']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>
            
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:15px;">
              <div>
                <label style="display:block; margin-bottom:6px; font-weight:600;">価格 <span style="color:#e91e63;">*</span></label>
                <input type="number" name="price" id="edit_price" required min="0" style="width:100%; padding:10px; border:1px solid #ddd; border-radius:4px; font-size:15px;">
              </div>
              <div>
                <label style="display:block; margin-bottom:6px; font-weight:600;">在庫数</label>
                <input type="number" name="stock_quantity" id="edit_stock" min="0" value="0" style="width:100%; padding:10px; border:1px solid #ddd; border-radius:4px; font-size:15px;">
              </div>
            </div>
          </div>
        </div>
        
        <div style="margin-bottom:18px;">
          <label style="display:block; margin-bottom:6px; font-weight:600;">内容</label>
          <textarea name="synopsis" id="edit_synopsis" rows="5" style="width:100%; padding:10px; border:1px solid #ddd; border-radius:4px; font-size:14px; resize:vertical;"></textarea>
        </div>
        
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:15px; margin-bottom:25px;">
          <div>
            <label style="display:block; margin-bottom:6px; font-weight:600;">タイトルふりがな <span style="color:#e91e63;">*</span></label>
            <input type="text" name="title_kana" id="edit_title_kana" required style="width:100%; padding:10px; border:1px solid #ddd; border-radius:4px; font-size:15px;">
          </div>
          <div>
            <label style="display:block; margin-bottom:6px; font-weight:600;">著者ふりがな <span style="color:#e91e63;">*</span></label>
            <input type="text" name="author_kana" id="edit_author_kana" required style="width:100%; padding:10px; border:1px solid #ddd; border-radius:4px; font-size:15px;">
          </div>
        </div>
        
        <div style="display:flex; justify-content:flex-end; gap:12px; padding-top:20px; border-top:1px solid #eee;">
          <button type="button" onclick="closeBookEditModal()" style="padding:10px 24px; background:#fff; border:1px solid #ddd; border-radius:4px; cursor:pointer; font-size:14px;">
            キャンセル
          </button>
          <button type="submit" style="padding:10px 24px; background:#5B3256; color:white; border:none; border-radius:4px; cursor:pointer; font-size:14px; font-weight:600;">
            <i class="fas fa-save"></i> 保存
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>

function switchTab(tabName, el) {
    console.log('switchTab called:', tabName, el);
    // 防御処理: tab名が不正な場合は処理を中止
    if (!tabName || typeof tabName !== 'string') { console.warn('switchTab: missing or invalid tabName'); return; }
    // リロードなしでURLを更新
    history.pushState(null, '', 'administrator.php?tab=' + tabName);
    // すべてのタブコンテンツを非表示
    document.querySelectorAll('.tab-content').forEach(function(tab) {
        tab.classList.remove('active');
    });
    // すべてのタブボタンからactiveクラスを削除
    document.querySelectorAll('.tab-btn').forEach(function(btn) {
        btn.classList.remove('active');
    });
    // 選択されたタブコンテンツを表示（存在チェック）
    var tabEl = document.getElementById('tab-' + tabName);
    if (tabEl) {
        tabEl.classList.add('active');
        // re-align tables after tab becomes active
        setTimeout(alignAdminTables, 60);
    }
    // ボタンをアクティブにする（クリック元が渡されたらそれを使い、なければ data-tab 属性で検索）
    if (el && el.classList) {
        el.classList.add('active');
    } else {
        var btn = document.querySelector('.tab-btn[data-tab="' + tabName + '"]');
        if (btn) btn.classList.add('active');
    }
}

// フォールバック：DOMContentLoaded 時にクリックハンドラを確実に設定
document.addEventListener('DOMContentLoaded', function(){
    document.querySelectorAll('.tab-btn').forEach(function(btn){
        if (btn._tabHandler) btn.removeEventListener('click', btn._tabHandler);
        btn._tabHandler = function(e){
            // アンカー要素で href がある場合はデフォルトの遷移を許可（フルリロード）
            if (btn.tagName && btn.tagName.toLowerCase() === 'a' && btn.getAttribute('href')) {
                try { switchTab(btn.getAttribute('data-tab') || btn.dataset.tab, btn); } catch (err) { console.error('switchTab invocation failed', err); }
                return; // デフォルトアクションをキャンセルしない
            }
            e.preventDefault();
            try { switchTab(btn.getAttribute('data-tab') || btn.dataset.tab, btn); }
            catch (err) { console.error('switchTab invocation failed', err); }
        };
        btn.addEventListener('click', btn._tabHandler);
    });
});

// 画像ファイル選択時のプレビュー表示と即時アップロード（失敗時はプレビューを元に戻す）
function previewCoverImage(input) {
    if (!input.files || !input.files[0]) return;
    var file = input.files[0];
    var container = input.closest('.campaign-cover-large, .campaign-banner-section') || input.parentNode;
    if (!container) return;

    // img 要素の確認と作成
    var img = container.querySelector('.cover-preview');
    if (!img) {
        img = document.createElement('img');
        img.className = 'campaign-image-large cover-preview';
        img.style.display = 'none';
        img.setAttribute('onerror', "this.onerror=null;this.src='images/placeholder.png'");
        var ph = container.querySelector('.banner-placeholder');
        if (ph && ph.parentNode) ph.parentNode.insertBefore(img, ph.nextSibling); else container.appendChild(img);
    }

    // プレースホルダーの完全削除
    var row = container.closest('.campaign-item-row') || container;
    var placeholders = row.querySelectorAll('.banner-placeholder');
    placeholders.forEach(function(ph){ try { ph.remove(); } catch(e) { try { ph.style.display = 'none'; } catch(e2){} } });

    // FileReader による画像データ読み込み
    var reader = new FileReader();
    reader.onload = function(e) {
        img.src = e.target.result;
        img.style.display = 'block';
        img.classList.remove('hidden');
        img.setAttribute('data-current-src', e.target.result);
        container.classList.add('has-cover');
    };
    reader.onerror = function() {
        console.error('FileReader エラー: ファイル読み込み失敗');
    };
    reader.readAsDataURL(file);
}

// 書籍編集モーダルを開く
function openBookEditModal(book) {
    document.getElementById('edit_book_id').value = book.book_id || '';
    document.getElementById('edit_title').value = book.title || '';
    document.getElementById('edit_author').value = book.author || '';
    document.getElementById('edit_category').value = book.category || 'novel';
    document.getElementById('edit_price').value = book.price || '';
    document.getElementById('edit_stock').value = book.stock_quantity || 0;
    document.getElementById('edit_synopsis').value = book.synopsis || '';
    document.getElementById('edit_title_kana').value = book.title_kana || '';
    document.getElementById('edit_author_kana').value = book.author_kana || '';
    document.getElementById('edit_cover_url').value = book.cover_image_url || '';
    
    // 表紙画像のプレビュー設定
    var coverPreview = document.getElementById('edit_cover_preview');
    var coverUrl = book.cover_image_url || '';
    if (coverUrl) {
        if (coverUrl.match(/^https?:\/\//)) {
            coverPreview.src = coverUrl;
        } else if (coverUrl.indexOf('images/') === 0) {
            coverPreview.src = coverUrl;
        } else {
            coverPreview.src = 'images/covers/' + coverUrl.replace(/^\/+/, '');
        }
    } else {
        coverPreview.src = 'images/no-image.png';
    }

    // ジャンル選択を反映
    (function(){
        var editGenres = document.getElementById('edit_genres');
        if (editGenres) {
            var sel = book.genre_ids || [];
            for (var i = 0; i < editGenres.options.length; i++) {
                var val = parseInt(editGenres.options[i].value, 10);
                editGenres.options[i].selected = (sel.indexOf(val) !== -1 || sel.indexOf((''+val)) !== -1);
            }
        }
    })();
    
    // モーダル表示
    var modal = document.getElementById('bookEditModal');
    modal.style.display = 'block';
    modal.setAttribute('aria-hidden', 'false');
}

// 書籍編集モーダルを閉じる
function closeBookEditModal() {
    var modal = document.getElementById('bookEditModal');
    modal.style.display = 'none';
    modal.setAttribute('aria-hidden', 'true');
}

// 編集モーダルの表紙画像プレビュー
function previewEditCoverImage(input) {
    if (input.files && input.files[0]) {
        var reader = new FileReader();
        var img = document.getElementById('edit_cover_preview');
        var previousSrc = img.src;
        
        reader.onload = function(e) {
            img.src = e.target.result;
        };
        reader.readAsDataURL(input.files[0]);
        
        // AJAX自動アップロード
        var bookId = document.getElementById('edit_book_id').value;
        if (bookId && parseInt(bookId, 10) > 0) {
            uploadCoverAjax(input.files[0], parseInt(bookId, 10), input, previousSrc, 0);
        }
    }
}

// AJAX アップロード関数
function uploadCoverAjax(file, bookId, inputEl, previousSrc, campaignId) {
    if (!file) return;
    var fd = new FormData();
    fd.append('cover_image_file', file);
    // 常に book_id / campaign_id を送る（0 でも送信）
    fd.append('book_id', bookId || 0);
    fd.append('campaign_id', campaignId || 0);

    var indicator = document.createElement('div');
    indicator.textContent = 'アップロード中...';
    indicator.style.fontSize = '12px';
    indicator.style.color = '#333';
    indicator.style.marginTop = '6px';
    inputEl.parentNode.appendChild(indicator);

    var img = inputEl.parentNode.querySelector('.cover-preview');

    fetch('administrator.php?action=ajax_upload_cover', {
        method: 'POST',
        body: fd
    })
    .then(function(res){ if (!res.ok) { return res.text().then(function(text){ throw new Error('HTTP ' + res.status + ' - ' + (text || res.statusText)); }); } return res.json().catch(function(){ return null; }); })
    .then(function(data){
        indicator.remove();
        console.log('upload response:', data);
        var container = inputEl.parentNode; // .campaign-cover-large
        var img = inputEl.parentNode.querySelector('.cover-preview');
        var placeholder = container ? container.querySelector('.banner-placeholder') : null;
        if (data && data.success) {
            // サムネイルを新URLに切り替え
            if (img && data.cover_url) {
                img.src = data.cover_url + '?t=' + Date.now();
                img.style.display = 'block';
                img.classList.remove('hidden');
                if (container) container.classList.add('has-cover');
                // Remove any placeholders in this campaign row to ensure they no longer overlap
                if (container) {
                    var row = container.closest('.campaign-item-row') || container;
                    var phs = row.querySelectorAll('.banner-placeholder');
                    phs.forEach(function(p){ try { p.remove(); } catch(e){ try { p.style.display='none'; } catch(e2){} } });
                }
            }
            // hidden input にも書き込む (books: cover_image_url, campaigns: image_url)
            var form = inputEl.closest('form');
            // Fallback: if file input isn't inside a form (banner sits alongside form), find the form within the same campaign item row
            if (!form) {
                var row = inputEl.closest('.campaign-item-row');
                if (row) form = row.querySelector('form');
            }
            var hiddenCover = inputEl.parentNode.querySelector('input[name="cover_image_url"]');
            var hiddenImage = form ? form.querySelector('input[name="image_url"]') : null;
            if (hiddenCover && data.cover_url) hiddenCover.value = data.cover_url;
            if (hiddenImage && data.cover_url) hiddenImage.value = data.cover_url;
            // ファイル入力をクリアして、フォーム送信で再送されないようにする
            try { inputEl.value = ''; } catch (e) { console.warn('Could not clear file input', e); }
            // mark that upload completed (no pending file)
            try { inputEl.removeAttribute('data-pending-upload'); } catch (e) {/* ignore */ }
            // DB 更新結果の警告を出す
            if (data.hasOwnProperty('db_updated') && data.db_updated === false) {
                console.warn('DB update failed or no rows affected', data.db_message || data.db_rows || data.message);
                alert('アップロードは成功しましたが、DB 更新に失敗または反映されませんでした: ' + (data.db_message || data.message || '詳細はログ参照'));
                // Try to persist via the form submission (fallback)
                try {
                    if (form) {
                        var hiddenC = form.querySelector('input[name="cover_image_url"]');
                        var hiddenI = form.querySelector('input[name="image_url"]');
                        if (hiddenC && data.cover_url) hiddenC.value = data.cover_url;
                        if (hiddenI && data.cover_url) hiddenI.value = data.cover_url;
                        var cmd = form.querySelector('input[name="command"]');
                        if (!cmd) { var cmdHidden = document.createElement('input'); cmdHidden.type = 'hidden'; cmdHidden.name = 'command'; cmdHidden.value = (data.updated_table === 'campaigns' ? 'campaign_update' : 'book_update'); form.appendChild(cmdHidden); }
                        else cmd.value = (data.updated_table === 'campaigns' ? 'campaign_update' : 'book_update');
                        console.log('Submitting form to persist cover for ids book=', (form.querySelector('input[name="book_id"]') || {}).value, ' campaign=', (form.querySelector('input[name="campaign_id"]') || {}).value);
                        form.submit();
                    }
                } catch (e) { console.error('Form submit fallback failed', e); }
            } else {
                alert(data.message || 'アップロード成功');
            }
        } else {
            var msg = (data && data.message) ? data.message : 'アップロードに失敗しました';
            if (data && data.details) { msg += '\n詳細: ' + data.details; console.error('upload details:', data.details); }
            // 失敗時は一時プレビューを元に戻す
            if (img) {
                if (typeof previousSrc !== 'undefined' && previousSrc !== null && previousSrc !== '') {
                    img.src = previousSrc;
                    img.style.display = previousSrc ? 'block' : 'none';
                    var container2 = img.closest('.campaign-cover-large');
                    if (container2) {
                        if (!previousSrc) container2.classList.remove('has-cover'); else container2.classList.add('has-cover');
                    }
                } else {
                    // restore placeholder state
                    img.src = '';
                    var container3 = img.closest('.campaign-cover-large'); if (container3) container3.classList.remove('has-cover');
                    if (placeholder) placeholder.style.display = '';
                }
            }
            alert(msg);
        }

    })
    .catch(function(err){
        indicator.remove();
        console.error('Fetch error:', err);
        // 元に戻す
        var container = inputEl.parentNode;
        var img = inputEl.parentNode.querySelector('.cover-preview');
        var placeholder = container ? container.querySelector('.banner-placeholder') : null;
        if (img && typeof previousSrc !== 'undefined' && previousSrc !== null) {
            img.src = previousSrc;
            img.style.display = previousSrc ? 'block' : 'none';
            if (container) {
                if (!previousSrc) container.classList.remove('has-cover'); else container.classList.add('has-cover');
            }
        }
        if (placeholder && !container.classList.contains('has-cover')) placeholder.style.display = '';
        alert('エラー：' + (err && err.message ? err.message : 'ネットワークエラーが発生しました'));
    });
}

// 詳細ボタン押下時にモーダルを表示
document.addEventListener('DOMContentLoaded', function(){
    document.querySelectorAll('.btn-details').forEach(function(btn){
        btn.addEventListener('click', function(){
            var data = this.getAttribute('data-order');
            if (!data) return;
            try {
                var order = JSON.parse(atob(data));
                openOrderModal(order);
            } catch (e) {
                console.error('order parse error', e);
            }
        });
    });

    // 初期化: バナーに既に画像がある場合、プレースホルダー要素をDOMから削除して重なりを防ぐ
    document.querySelectorAll('.campaign-cover-large').forEach(function(c){
        try {
            var img = c.querySelector('.campaign-image-large, img.cover-preview');
            var phs = c.querySelectorAll('.banner-placeholder');
            if (img && img.getAttribute('src')) {
                c.classList.add('has-cover');
                phs.forEach(function(ph){ try { ph.remove(); } catch(e) { try { ph.style.display='none'; } catch(e2){} } });
                if (img) img.style.display = 'block';
            } else {
                phs.forEach(function(ph){ try { ph.style.display=''; } catch(e){} });
                if (img) img.style.display = 'none';
            }
        } catch(e) { /* ignore */ }
    });

    // 星型評価UI：管理画面ではレビュータブのみ編集可能にして、他は読み取り状態にする
    function showInlineNotice(container, msg, isError) {
        var note = document.createElement('span');
        note.className = 'inline-notice' + (isError ? ' error' : '');
        note.textContent = msg;
        note.style.marginLeft = '8px';
        note.style.fontSize = '12px';
        note.style.opacity = '1';
        note.style.transition = 'opacity 0.4s ease';
        container.parentNode && container.parentNode.appendChild(note);
        setTimeout(function(){ note.style.opacity = '0'; setTimeout(function(){ note.remove(); }, 420); }, 1600);
    }

    // Utility: update review rating via fetch and return a Promise with parsed JSON
    function updateRating(reviewId, rating) {
        return fetch('administrator.php?action=update_review_rating', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'review_id=' + encodeURIComponent(reviewId) + '&rating=' + encodeURIComponent(rating)
        }).then(function(res){
            if (!res.ok) throw new Error('Network response was not ok');
            return res.json();
        });
    }

    document.querySelectorAll('.rating-stars').forEach(function(parent){
        var value = parseInt(parent.getAttribute('data-rating')) || 0;
        var stars = Array.from(parent.querySelectorAll('.star'));
        var isReviewsTab = !!parent.closest('#tab-reviews');
        function renderStars(v){
            stars.forEach(function(s,idx){
                if (idx < v) s.classList.add('selected'); else s.classList.remove('selected');

                // Colorize svg and polygon/path inside for consistent visual results
                var svg = s.querySelector('svg');
                var shape = svg ? (svg.querySelector('polygon') || svg.querySelector('path') || svg.querySelector('circle')) : null;
                if (shape) {
                    if (idx < v) { shape.setAttribute('fill', '#FFD700'); shape.setAttribute('stroke', '#FFD700'); }
                    else { shape.setAttribute('fill', 'none'); shape.setAttribute('stroke', '#9E9E9E'); }
                } else if (svg) {
                    // Fallback: set svg attributes
                    if (idx < v) { svg.setAttribute('fill', '#FFD700'); svg.setAttribute('stroke', '#FFD700'); }
                    else { svg.setAttribute('fill', 'none'); svg.setAttribute('stroke', '#9E9E9E'); }
                }
            });
        }
        renderStars(value);

        if (isReviewsTab) {
            // make interactive: hover preview and click to update via fetch
            stars.forEach(function(s){
                var v = parseInt(s.getAttribute('data-value')) || 0;
                s.style.cursor = 'pointer';
                s.style.pointerEvents = 'auto';
                s.addEventListener('mouseover', function(){ renderStars(v); });
                s.addEventListener('mouseout', function(){ renderStars(parseInt(parent.getAttribute('data-rating')) || 0); });
                s.addEventListener('click', function(){
                    var reviewId = parent.getAttribute('data-review-id') || 0;
                    if (!reviewId) { showInlineNotice(parent, 'レビューIDが取得できません', true); return; }
                    // Use centralized update function
                    updateRating(reviewId, v).then(function(data){
                        if (data && data.success) {
                            parent.setAttribute('data-rating', v);
                            renderStars(v);
                            showInlineNotice(parent, '評価を更新しました');
                        } else {
                            showInlineNotice(parent, (data && data.message) ? data.message : '更新に失敗しました', true);
                        }
                    }).catch(function(err){
                        console.error('updateRating error', err);
                        showInlineNotice(parent, '更新に失敗しました', true);
                    });
                });
            });
        } else {
            // read-only: visually set selected state and disable pointer events
            stars.forEach(function(s, i){
                s.style.pointerEvents = 'none';
            });
            parent.setAttribute('aria-disabled', 'true');
        }
    });

    // 公開トグル（チェックボックス）：公開/非公開を AJAX で切り替える
    document.querySelectorAll('.review-public-checkbox').forEach(function(chk){
        chk.addEventListener('change', function(){
            var checked = this.checked;
            var reviewId = this.getAttribute('data-review-id');
            var msg = checked
                ? 'このレビューを公開しますか？公開すると投稿ユーザーに +4ポイントが付与されます。よろしいですか？'
                : 'このレビューを非公開にしますか？既に付与されたポイントは取り消されません。よろしいですか？';
            if (!confirm(msg)) { this.checked = !checked; return; }
            if (!reviewId) { alert('レビューIDが取得できません'); this.checked = !checked; return; }
            setPublic(reviewId, checked ? 1 : 0, this);
        });
    });

    // setPublic: review.php?action=set_public に POST で公開フラグを送る
    function setPublic(reviewId, isPublic, checkboxEl) {
        fetch('review.php?action=set_public&review_id=' + encodeURIComponent(reviewId), {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'is_public=' + encodeURIComponent(isPublic)
        })
        .then(function(res){ return res.json(); })
        .then(function(data){
            if (data && data.success) {
                alert(data.message || '更新しました');
                // update badge text/class
                try {
                    var badge = checkboxEl ? checkboxEl.parentElement.querySelector('.badge') : null;
                    if (badge) {
                        badge.className = 'badge ' + (isPublic ? 'badge-public' : 'badge-private');
                        badge.textContent = isPublic ? '公開' : '非公開';
                    }
                    if (checkboxEl) checkboxEl.checked = !!isPublic;
                } catch (e) { console.error(e); }
            } else {
                alert((data && data.message) ? data.message : 'エラーが発生しました。');
                // revert
                if (checkboxEl) checkboxEl.checked = !checkboxEl.checked;
            }
        })
        .catch(function(err){
            console.error(err);
            alert('エラーが発生しました。');
            if (checkboxEl) checkboxEl.checked = !checkboxEl.checked;
        });
    }

    // --- Genre inline update helpers ---
    // copy visible input value into hidden update form before submit
    document.querySelectorAll('.genre-update-form').forEach(function(form){
        form.addEventListener('submit', function(e){
            var row = form.closest('tr');
            if (!row) return;
            var visible = row.querySelector('input[name="genre_name_visible"]');
            var hidden = form.querySelector('input[name="genre_name"]');
            if (visible && hidden) hidden.value = visible.value;
        });
    });

    // Enter key on visible input triggers update
    document.querySelectorAll('input[name="genre_name_visible"]').forEach(function(inp){
        inp.addEventListener('keydown', function(e){
            if (e.key === 'Enter'){
                e.preventDefault();
                var row = inp.closest('tr');
                if (!row) return;
                var btn = row.querySelector('.genre-update-form button[type="submit"]');
                if (btn) btn.click();
            }
        });
    });

});

function openOrderModal(order){
    var container = document.getElementById('orderModalInner');
    if (!container) return;
    var html = '';
    html += '<div class="order-card">';
    html += '<div class="order-header" style="display:flex;justify-content:space-between;align-items:center;">';
    html += '<div><strong>注文 #' + escapeHtml(order.order_id) + '</strong> <br><small>' + (new Date(order.order_date)).toLocaleString() + '</small></div>';
    html += '<div><span class="status-badge ' + statusLabelClass(order.status) + '">' + escapeHtml(statusLabelText(order.status)) + '</span></div>';
    html += '</div>';
    html += '<div class="order-items">';
    if (order.items && order.items.length) {
        order.items.forEach(function(item){
            var imgSrc = getImagePath(item.cover_image_url || '');
            // Normalize and prefer a usable path for relative values
            if (imgSrc && !/^https?:\/\//i.test(imgSrc) && imgSrc.indexOf('images/') !== 0 && imgSrc.indexOf('/') !== 0) {
                imgSrc = 'images/' + imgSrc;
            }
            console.debug('openOrderModal image src:', imgSrc, 'original:', item.cover_image_url);
            var author = item.author || '';
            var qty = item.quantity || 1;
            var price = item.price ? Number(item.price).toLocaleString() : '0';
            html += '<div class="order-item">';
            html += '<img src="' + escapeHtml(imgSrc) + '" alt="' + escapeHtml(item.title) + '" width="60" height="90" onerror="this.src=\'images/no-image.png\'" class="cover-preview" style="width:60px;height:auto;">';
            html += '<div style="flex:1;">';
            html += '<a href="detail.php?id=' + encodeURIComponent(item.book_id) + '" style="font-weight:bold;">' + escapeHtml(item.title) + '</a>';
            html += '<div style="font-size:13px;color:#666;">' + escapeHtml(author) + '</div>';
            html += '<div style="margin-top:6px;">￥' + price + ' × ' + qty + '</div>';
            if (item.review_id) {
                html += '<div style="margin-top:6px;"><small>レビュー: ' + (item.is_public ? '公開' : '非公開') + ' / 評価: ' + (item.rating || '-') + '</small></div>';
            }
            html += '</div>';
            html += '</div>';
        });
    } else {
        html += '<div style="padding:10px;color:#666;">アイテムがありません</div>';
    }
    html += '</div>';

    // ステータス更新フォーム
    html += '<div style="margin-top:12px;display:flex;gap:10px;align-items:center;">';
    html += '<form method="POST" action="administrator.php">';
    html += '<input type="hidden" name="command" value="order_update">';
    html += '<input type="hidden" name="order_id" value="' + escapeHtml(order.order_id) + '">';
    html += '<select name="status" style="padding:6px;">';
    var statuses = ['支払待ち','発送準備','発送済み','完了','キャンセル'];
    statuses.forEach(function(s){
        html += '<option value="' + s + '"' + (order.status === s ? ' selected' : '') + '>' + s + '</option>';
    });
    html += '</select>';
    html += '<button type="submit" class="btn btn-update" style="margin-left:8px;">更新</button>';
    html += '</form>';
    html += '</div>';

    container.innerHTML = html;
    var modal = document.getElementById('orderModal');
    modal.style.display = 'block';
    modal.setAttribute('aria-hidden','false');
}

function closeOrderModal(){
    var modal = document.getElementById('orderModal');
    if(modal){ modal.style.display = 'none'; modal.setAttribute('aria-hidden','true'); }
}

function escapeHtml(str){
    return String(str).replace(/[&"'<>]/g, function(s){ return {'&':'&amp;','"':'&quot;',"'":'&#39;','<':'&lt;','>':'&gt;'}[s]; });
}

/* Align table columns: generate colgroup from header widths so th and td match exactly */
function alignAdminTables(){
    document.querySelectorAll('.admin-table').forEach(function(table){
        // skip campaigns tab — campaigns uses strict CSS Grid and must not be altered by colgroup/ table-layout
        if (table.closest && table.closest('#tab-campaigns')) return;
        // skip reviews table which uses fixed percentage columns and must not be adjusted by JS
        if (table.classList && table.classList.contains('reviews-table')) return;
        // only for visible tables
        if (table.offsetParent === null) return;
        table.style.tableLayout = 'fixed';
        var thead = table.querySelector('thead');
        if (!thead) return;
        var ths = Array.from(thead.querySelectorAll('th'));
        if (!ths.length) return;

        // Measure header widths
        var widths = ths.map(function(th){ return Math.max(20, th.getBoundingClientRect().width); });
        var sum = widths.reduce(function(a,b){ return a+b; }, 0);
        var tableInner = Math.max(1, table.clientWidth);

        // If sum differs from tableInner, scale to fit exactly
        var scale = tableInner / sum;
        var scaled = widths.map(function(w){ return Math.max(20, Math.floor(w * scale)); });
        // adjust rounding remainder to last column
        var totalScaled = scaled.reduce(function(a,b){ return a+b; }, 0);
        var diff = tableInner - totalScaled;
        if (diff !== 0) scaled[scaled.length - 1] = Math.max(20, scaled[scaled.length - 1] + diff);

        // Build or replace colgroup
        var cg = table.querySelector('colgroup.generated');
        var newCg = document.createElement('colgroup');
        newCg.className = 'generated';
        scaled.forEach(function(w){ var c = document.createElement('col'); c.style.width = w + 'px'; newCg.appendChild(c); });
        if (cg) cg.parentNode.replaceChild(newCg, cg); else table.insertBefore(newCg, table.firstChild);

        // Reserve padding-right equal to last column width + some buffer to avoid sticky overlap
        try {
            var lastW = scaled[scaled.length - 1] || 0;
            table.style.paddingRight = (lastW + 24) + 'px';
        } catch(e) { /* ignore */ }
    });
}

// debounce helper
function debounce(fn, wait){
    var t; return function(){ clearTimeout(t); t = setTimeout(fn, wait); };
}

// Run on load and resize
document.addEventListener('DOMContentLoaded', function(){
    setTimeout(alignAdminTables, 200);
    var debouncedAlign = debounce(alignAdminTables, 150);
    window.addEventListener('resize', debouncedAlign);
    // Observe table mutations (rows added/removed/attribute changes) and re-align
    document.querySelectorAll('.admin-table').forEach(function(table){
        var tbody = table.querySelector('tbody');
        if (!tbody) return;
        try {
            var mo = new MutationObserver(function(m){ debouncedAlign(); });
            mo.observe(tbody, { childList: true, subtree: true, attributes: true });
        } catch(e) { /* MutationObserver unsupported */ }
    });
});

// Delegated click handler specifically for tab buttons — fallback if other handlers are blocked
document.body.addEventListener('click', function(e){
    try {
        var btn = e.target.closest && e.target.closest('.tab-btn');
        if (btn) {
            e.preventDefault();
            var tab = btn.getAttribute('data-tab') || btn.dataset.tab;
            if (tab) switchTab(tab, btn);
        }
    } catch(err){ /* ignore */ }
}, true);

function getImagePath(path){
    if (!path) return 'images/placeholder.png';
    if (/^https?:\/\//.test(path)) return path;
    return path;
}

function statusLabelClass(status){
    if(status === 'Completed') return 'status-completed';
    if(status === 'Shipped') return 'status-shipped';
    if(status === 'Pending Payment' || status === 'Preparing Shipment') return 'status-pending';
    if(status === 'Cancelled') return 'status-cancelled';
    return 'status-default';
}
function statusLabelText(status){
    if(status === 'Completed') return '配送完了';
    if(status === 'Shipped') return '発送済み';
    if(status === 'Preparing Shipment') return '支払い済み';
    if(status === 'Pending Payment') return '支払い待ち';
    if(status === 'Cancelled') return 'キャンセル';
    return status || '';
}

// レビューを公開（互換用）：set_public エンドポイントへ POST で公開指示を送る
function makePublic(reviewId) {
    if (!confirm('このレビューを公開しますか？\n公開すると+4ポイント獲得できます。\n※公開後は非公開に戻せません。')) return;
    fetch('review.php?action=set_public&review_id=' + encodeURIComponent(reviewId), {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'is_public=1'
    })
    .then(response => response.json())
    .then(data => {
        if (data && data.success) {
            alert(data.message || 'レビューを公開しました！+4ポイント獲得！');
            location.reload();
        } else {
            alert((data && data.message) ? data.message : 'エラーが発生しました。');
        }
    })
    .catch(() => { alert('エラーが発生しました。'); });
}

function applyTemplate(type, id) {
    const box = document.getElementById(id);
    let txt = "";
    if(type==='standard') txt = "お問い合わせありがとうございます。\nコトダマ書店の担当者です。\n\n回答：\n\n今後ともよろしくお願いいたします。";
    if(type==='shipping') txt = "お問い合わせありがとうございます。\n配送は通常2-3営業日以内に行われます。\n発送完了メールをお待ちください。";
    if(type==='stock') txt = "誠に申し訳ございませんが、現在在庫切れとなっております。\n再入荷まで今しばらくお待ちください。";
    if(txt) box.value = txt;
}
function toggleFaqFields(checkbox, divId) {
    var div = document.getElementById(divId);
    if (checkbox.checked) {
        div.style.display = "block";
    } else {
        div.style.display = "none";
    }
}

function updateReviewRating(id, val) {
    fetch('administrator.php?action=update_review_rating', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'review_id=' + encodeURIComponent(id) + '&rating=' + encodeURIComponent(val)
    })
    .then(response => response.json())
    .then(data => {
        if (data && data.success) {
            // Update the stars visually
            const stars = document.querySelectorAll('#tab-reviews .rating-stars[data-review-id="' + id + '"] .star');
            stars.forEach((star, index) => {
                if (index < val) {
                    star.classList.add('selected');
                } else {
                    star.classList.remove('selected');
                }
            });
            // Show inline notice
            const notice = document.querySelector('#tab-reviews .inline-notice[data-review-id="' + id + '"]');
            if (notice) {
                notice.textContent = '評価を更新しました';
                notice.style.opacity = '1';
                setTimeout(() => { notice.style.opacity = '0'; }, 2000);
            }
        } else {
            alert((data && data.message) ? data.message : 'エラーが発生しました。');
        }
    })
    .catch(() => { alert('エラーが発生しました。'); });
}

function submitRating(id, val) {
    const fd = new FormData();
    fd.append('review_id', id);
    fd.append('rating', val);
    fetch('administrator.php?action=update_rating', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
        console.log('Response:', d);
        if(d.success) {
            // Update hidden input
            const hiddenInput = document.getElementById('rating_input_' + id);
            if (hiddenInput) hiddenInput.value = val;
            // Update stars visually
            const stars = document.querySelectorAll(`.rating-stars[data-review-id="${id}"] .star`);
            stars.forEach((star, index) => {
                const svg = star.querySelector('svg');
                const shape = svg ? (svg.querySelector('polygon') || svg.querySelector('path')) : null;
                if (index < val) {
                    if (shape) {
                        shape.setAttribute('fill', '#FFD700');
                        shape.setAttribute('stroke', '#FFD700');
                    }
                    star.classList.add('selected');
                } else {
                    if (shape) {
                        shape.setAttribute('fill', 'none');
                        shape.setAttribute('stroke', '#ccc');
                    }
                    star.classList.remove('selected');
                }
            });
            // Update data-rating attribute
            const parent = document.querySelector(`.rating-stars[data-review-id="${id}"]`);
            if (parent) parent.setAttribute('data-rating', val);
            alert('評価を更新しました');
        } else {
            console.error('Update failed:', d.error);
            alert('更新に失敗しました: ' + (d.error || '不明なエラー'));
        }
    })
    .catch(e => {
        console.error('Fetch error:', e);
        alert('エラーが発生しました: ' + e.message);
    });
}


// --- 郵便番号から住所を自動入力（zipcloud API を使用、インライン） ---
(function(){
    const API_BASE = 'https://zipcloud.ibsnet.co.jp/api/search?zipcode=';

    function setAddressFields(inputElem, result){
        if (!result) return;
        const form = (inputElem && inputElem.closest) ? inputElem.closest('form') || document : document;
        // 都道府県
        const pref = form.querySelector('input[name="address_prefecture"], input[name="prefecture"]');
        if (pref) pref.value = result.address1 || '';

        // 市区町村・番地（address2+address3を結合）
        const city = form.querySelector('input[name="address_city"], input[name="city"]');
        if (city) city.value = ((result.address2 || '') + (result.address3 || '')).trim();

        // 番地inputが分かれている場合（address3のみ）
        const street = form.querySelector('input[name="street_address"]');
        if (street) street.value = result.address3 || '';

        // 建物名（APIでは取得不可、空欄にする）
        const building = form.querySelector('input[name="address_building_name"], input[name="building_name"]');
        if (building) building.value = '';

        // 視覚フィードバック
        if (inputElem) {
            inputElem.style.outline = '2px solid rgba(76,175,80,0.6)';
            setTimeout(()=> { inputElem.style.outline = ''; }, 1200);
        }
    }

    function lookupZip(postalDigits, inputElem){
        if (!postalDigits) return;
        const digits = postalDigits.replace(/\D/g,'');
        if (digits.length < 3) return; // 少なくとも3桁は必要
        // クエリはそのまま送る（3桁でも検索可能）。7桁が完全一致を返す。
        const url = API_BASE + encodeURIComponent(digits);
        inputElem && (inputElem.dataset.zipLookup = '1');
        fetch(url, { method: 'GET', cache: 'no-store' })
            .then(resp => resp.json())
            .then(json => {
                if (inputElem) delete inputElem.dataset.zipLookup;
                if (!json) return;
                if (json.status !== 200) {
                    // エラー（status != 200）の場合は何もしない
                    return;
                }
                if (Array.isArray(json.results) && json.results.length > 0) {
                    const r = json.results[0];
                    setAddressFields(inputElem, r);
                }
            })
            .catch(err => {
                if (inputElem) delete inputElem.dataset.zipLookup;
                console.error('zipcloud lookup error', err);
            });
    }

    document.addEventListener('DOMContentLoaded', function(){
        document.querySelectorAll('input[name="address_postal_code"]').forEach(function(input){
            // 入力完了時（7桁）に即時検索
            input.addEventListener('input', function(){
                const digits = (this.value || '').replace(/\D/g,'');
                if (digits.length === 7) {
                    lookupZip(digits, this);
                }
            });
            // フォーカスが外れたタイミング（blur）で検索（3桁以上で検索）
            input.addEventListener('blur', function(){
                const digits = (this.value || '').replace(/\D/g,'');
                if (digits.length >= 3) lookupZip(digits, this);
            });
            // ペースト時にも対応（短い遅延で値を取得）
            input.addEventListener('paste', function(){
                const self = this;
                setTimeout(function(){
                    const digits = (self.value || '').replace(/\D/g,'');
                    if (digits.length === 7) lookupZip(digits, self);
                }, 50);
            });
        });
    });
})();


</script>
</body>
<?php require 'footer.php'; ?>
</html>