<?php
$pdo=new PDO('mysql:host=localhost;dbname=kotodama;charset=utf8', 'kotodama_user', 'kotodama_pass');

// ============================================
// CSRF Protection Helper Functions
// ============================================

/**
 * Generate a CSRF token and store it in session
 * Auto-generates when this file is included
 * @return string The generated token
 */
function csrf_generate() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

// Auto-generate CSRF token when functions.php is included (only if session is active)
if (session_status() === PHP_SESSION_ACTIVE) {
    csrf_generate();
}

/**
 * Get the hidden input field for CSRF token
 * @return string HTML hidden input element
 */
function csrf_field() {
    $token = csrf_generate();
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '">';
}

/**
 * Validate CSRF token from POST request
 * @return bool True if valid, false otherwise
 */
function csrf_validate() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (!isset($_POST['csrf_token']) || !isset($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']);
}

/**
 * Validate CSRF token from JSON request body
 * @param array $data The decoded JSON data
 * @return bool True if valid, false otherwise
 */
function csrf_validate_json($data) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (!isset($data['csrf_token']) || !isset($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $data['csrf_token']);
}

/**
 * Get current CSRF token (for JavaScript/AJAX use)
 * @return string The current token
 */
function csrf_token() {
    return csrf_generate();
}

// ============================================
// Input Validation Helper Functions
// ============================================

/**
 * Sanitize and validate email
 * @param string $email
 * @return string|false Sanitized email or false if invalid
 */
function validate_email($email) {
    $email = filter_var(trim($email), FILTER_SANITIZE_EMAIL);
    return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : false;
}

/**
 * Sanitize string input (removes tags, trims whitespace)
 * @param string $str
 * @return string Sanitized string
 */
function sanitize_string($str) {
    return htmlspecialchars(trim((string)$str), ENT_QUOTES, 'UTF-8');
}

/**
 * Validate and cast integer
 * @param mixed $value
 * @param int $min Minimum allowed value
 * @param int $max Maximum allowed value
 * @return int|false Integer or false if invalid
 */
function validate_int($value, $min = null, $max = null) {
    $options = [];
    if ($min !== null) $options['min_range'] = $min;
    if ($max !== null) $options['max_range'] = $max;
    $result = filter_var($value, FILTER_VALIDATE_INT, empty($options) ? [] : ['options' => $options]);
    return $result !== false ? $result : false;
}

/**
 * Validate password meets minimum requirements
 * @param string $password
 * @param int $minLength Minimum length (default 8)
 * @return bool True if valid
 */
function validate_password($password, $minLength = 8) {
    return is_string($password) && strlen($password) >= $minLength;
}

/**
 * Validate Japanese phone number
 * @param string $phone
 * @return string|false Digits only or false if invalid
 */
function validate_phone($phone) {
    $digits = preg_replace('/[^0-9]/', '', $phone);
    return (strlen($digits) >= 10 && strlen($digits) <= 11) ? $digits : false;
}

/**
 * Validate Japanese postal code
 * @param string $postal
 * @return string|false Formatted postal code or false if invalid
 */
function validate_postal_code($postal) {
    $digits = preg_replace('/[^0-9]/', '', $postal);
    return strlen($digits) === 7 ? $digits : false;
}

/**
 * Sanitize text for database storage (allows newlines)
 * @param string $text
 * @return string Sanitized text
 */
function sanitize_text($text) {
    return trim((string)$text);
}

/**
 * Validate name (not empty, reasonable length)
 * @param string $name
 * @param int $maxLength Maximum length (default 100)
 * @return string|false Sanitized name or false if invalid
 */
function validate_name($name, $maxLength = 100) {
    $name = trim((string)$name);
    if (empty($name) || mb_strlen($name) > $maxLength) {
        return false;
    }
    return $name;
}

/**
 * HTML escape helper (shorthand)
 * @param mixed $value
 * @return string Escaped string
 */
if (!function_exists('h')) {
    function h($value) {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

/**
 * Validate array of integers
 * @param array $arr
 * @return array Array of valid integers
 */
function validate_int_array($arr) {
    if (!is_array($arr)) return [];
    return array_filter(array_map('intval', $arr), function($v) { return $v > 0; });
}

/**
 * Validate value against whitelist
 * @param mixed $value
 * @param array $whitelist
 * @param mixed $default Default value if not in whitelist
 * @return mixed Valid value or default
 */
function validate_whitelist($value, $whitelist, $default = null) {
    return in_array($value, $whitelist, true) ? $value : $default;
}

// ============================================
// Rate Limiting Helper Functions
// ============================================

/**
 * Get rate limit storage directory
 * @return string Path to rate limit storage
 */
function rate_limit_dir() {
    $dir = __DIR__ . '/storage/rate_limits';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return $dir;
}

/**
 * Get client IP address
 * @return string IP address
 */
function get_client_ip() {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    // Handle proxy headers (be careful in production - can be spoofed)
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $ips = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
        $ip = trim($ips[0]);
    }
    return preg_replace('/[^a-fA-F0-9:.]/', '', $ip); // Sanitize IP
}

/**
 * Check if action is rate limited
 * @param string $action Action identifier (e.g., 'login', 'signup', 'contact')
 * @param int $maxAttempts Maximum attempts allowed
 * @param int $windowSeconds Time window in seconds
 * @param string|null $identifier Optional identifier (default: IP address)
 * @return array ['allowed' => bool, 'remaining' => int, 'retry_after' => int]
 */
function rate_limit_check($action, $maxAttempts = 5, $windowSeconds = 300, $identifier = null) {
    $identifier = $identifier ?? get_client_ip();
    $key = md5($action . ':' . $identifier);
    $file = rate_limit_dir() . '/' . $key . '.json';
    
    $now = time();
    $data = ['attempts' => [], 'blocked_until' => 0];
    
    // Load existing data
    if (file_exists($file)) {
        $content = @file_get_contents($file);
        if ($content) {
            $data = json_decode($content, true) ?: $data;
        }
    }
    
    // Check if currently blocked
    if ($data['blocked_until'] > $now) {
        return [
            'allowed' => false,
            'remaining' => 0,
            'retry_after' => $data['blocked_until'] - $now
        ];
    }
    
    // Filter out old attempts outside the window
    $data['attempts'] = array_filter($data['attempts'], function($timestamp) use ($now, $windowSeconds) {
        return $timestamp > ($now - $windowSeconds);
    });
    
    $attemptCount = count($data['attempts']);
    $remaining = max(0, $maxAttempts - $attemptCount);
    
    return [
        'allowed' => $attemptCount < $maxAttempts,
        'remaining' => $remaining,
        'retry_after' => $remaining > 0 ? 0 : $windowSeconds
    ];
}

/**
 * Record an attempt for rate limiting
 * @param string $action Action identifier
 * @param string|null $identifier Optional identifier (default: IP address)
 * @param int $windowSeconds Time window for cleanup
 */
function rate_limit_hit($action, $identifier = null, $windowSeconds = 300) {
    $identifier = $identifier ?? get_client_ip();
    $key = md5($action . ':' . $identifier);
    $file = rate_limit_dir() . '/' . $key . '.json';
    
    $now = time();
    $data = ['attempts' => [], 'blocked_until' => 0];
    
    if (file_exists($file)) {
        $content = @file_get_contents($file);
        if ($content) {
            $data = json_decode($content, true) ?: $data;
        }
    }
    
    // Filter old attempts and add new one
    $data['attempts'] = array_filter($data['attempts'], function($timestamp) use ($now, $windowSeconds) {
        return $timestamp > ($now - $windowSeconds);
    });
    $data['attempts'][] = $now;
    
    @file_put_contents($file, json_encode($data), LOCK_EX);
}

/**
 * Block an identifier for a specific duration
 * @param string $action Action identifier
 * @param int $blockSeconds Duration to block
 * @param string|null $identifier Optional identifier (default: IP address)
 */
function rate_limit_block($action, $blockSeconds = 900, $identifier = null) {
    $identifier = $identifier ?? get_client_ip();
    $key = md5($action . ':' . $identifier);
    $file = rate_limit_dir() . '/' . $key . '.json';
    
    $data = ['attempts' => [], 'blocked_until' => time() + $blockSeconds];
    @file_put_contents($file, json_encode($data), LOCK_EX);
}

/**
 * Clear rate limit for an identifier (e.g., after successful login)
 * @param string $action Action identifier
 * @param string|null $identifier Optional identifier (default: IP address)
 */
function rate_limit_clear($action, $identifier = null) {
    $identifier = $identifier ?? get_client_ip();
    $key = md5($action . ':' . $identifier);
    $file = rate_limit_dir() . '/' . $key . '.json';
    
    if (file_exists($file)) {
        @unlink($file);
    }
}

/**
 * Clean up old rate limit files (run periodically)
 * @param int $maxAge Maximum age in seconds (default: 1 hour)
 */
function rate_limit_cleanup($maxAge = 3600) {
    $dir = rate_limit_dir();
    if (!is_dir($dir)) return;
    
    $now = time();
    foreach (glob($dir . '/*.json') as $file) {
        if ($now - filemtime($file) > $maxAge) {
            @unlink($file);
        }
    }
}
?>