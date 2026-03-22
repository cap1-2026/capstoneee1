<?php
/**
 * SECURE CORS HANDLER & SECURITY FUNCTIONS
 * Restricts API access to allowed origins only
 */

// Load config if not already loaded
if (!defined('ALLOWED_ORIGINS')) {
    // Define constants if config.php is not included
    define('ALLOWED_ORIGINS', [
        'http://localhost:8081',
        'http://192.168.0.131:8081',
        'http://localhost:19006',
    ]);
    define('RATE_LIMIT_REQUESTS', 100);
    define('RATE_LIMIT_PERIOD', 60);
    define('PASSWORD_MIN_LENGTH', 8);
    define('PASSWORD_REQUIRE_UPPERCASE', true);
    define('PASSWORD_REQUIRE_LOWERCASE', true);
    define('PASSWORD_REQUIRE_NUMBER', true);
    define('PASSWORD_REQUIRE_SPECIAL', false);
}

function handleCORS() {
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';

    // Get allowed origins from config
    $allowedOrigins = ALLOWED_ORIGINS;

    // Check if origin is allowed
    if (in_array($origin, $allowedOrigins)) {
        header("Access-Control-Allow-Origin: $origin");
        header("Access-Control-Allow-Credentials: true");
    } else {
        // For development, allow localhost variations
        if (strpos($origin, 'localhost') !== false || strpos($origin, '127.0.0.1') !== false || strpos($origin, '192.168.') !== false) {
            header("Access-Control-Allow-Origin: $origin");
        }
    }

    header("Access-Control-Allow-Methods: POST, GET, OPTIONS");
    header("Access-Control-Allow-Headers: Content-Type, Authorization");
    header("Access-Control-Max-Age: 3600");
    header("Content-Type: application/json; charset=UTF-8");

    // Handle preflight
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        http_response_code(200);
        exit(0);
    }
}

/**
 * Rate limiting check (simple implementation)
 */
function checkRateLimit($identifier) {
    $rateFile = __DIR__ . '/rate_limit.json';
    $now = time();
    $limit = RATE_LIMIT_REQUESTS;
    $period = RATE_LIMIT_PERIOD;

    // Load rate limit data
    $data = file_exists($rateFile) ? json_decode(file_get_contents($rateFile), true) : [];

    // Clean old entries
    $data = array_filter($data, function($entry) use ($now, $period) {
        return ($now - $entry['time']) < $period;
    });

    // Count requests from this identifier
    $requests = array_filter($data, function($entry) use ($identifier) {
        return $entry['id'] === $identifier;
    });

    if (count($requests) >= $limit) {
        header('HTTP/1.1 429 Too Many Requests');
        echo json_encode([
            'status' => 'error',
            'message' => 'Too many requests. Please try again later.'
        ]);
        exit();
    }

    // Add this request
    $data[] = ['id' => $identifier, 'time' => $now];
    file_put_contents($rateFile, json_encode($data));
}

/**
 * Validate password strength
 */
function validatePassword($password) {
    $errors = [];

    if (strlen($password) < PASSWORD_MIN_LENGTH) {
        $errors[] = "Password must be at least " . PASSWORD_MIN_LENGTH . " characters";
    }

    if (PASSWORD_REQUIRE_UPPERCASE && !preg_match('/[A-Z]/', $password)) {
        $errors[] = "Password must contain at least one uppercase letter";
    }

    if (PASSWORD_REQUIRE_LOWERCASE && !preg_match('/[a-z]/', $password)) {
        $errors[] = "Password must contain at least one lowercase letter";
    }

    if (PASSWORD_REQUIRE_NUMBER && !preg_match('/[0-9]/', $password)) {
        $errors[] = "Password must contain at least one number";
    }

    if (PASSWORD_REQUIRE_SPECIAL && !preg_match('/[!@#$%^&*(),.?":{}|<>]/', $password)) {
        $errors[] = "Password must contain at least one special character";
    }

    return $errors;
}

/**
 * Validate email (not restricted to Gmail)
 */
function validateEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

