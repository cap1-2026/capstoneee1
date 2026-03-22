<?php
/**
 * AUTHENTICATION & SESSION MANAGEMENT SYSTEM
 * Features:
 * - JWT token generation and validation
 * - Session management
 * - User authentication
 * - Role-based access control
 */

require_once 'config.php';

/**
 * Generate JWT token
 */
function generateToken($userId, $email, $role) {
    $header = json_encode(['typ' => 'JWT', 'alg' => 'HS256']);
    $payload = json_encode([
        'user_id' => $userId,
        'email' => $email,
        'role' => $role,
        'iat' => time(),
        'exp' => time() + SESSION_TIMEOUT
    ]);

    $base64UrlHeader = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($header));
    $base64UrlPayload = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($payload));

    $signature = hash_hmac('sha256', $base64UrlHeader . "." . $base64UrlPayload, JWT_SECRET, true);
    $base64UrlSignature = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($signature));

    return $base64UrlHeader . "." . $base64UrlPayload . "." . $base64UrlSignature;
}

/**
 * Verify JWT token
 */
function verifyToken($token) {
    if (empty($token)) {
        return ['valid' => false, 'error' => 'No token provided'];
    }

    $parts = explode('.', $token);
    if (count($parts) !== 3) {
        return ['valid' => false, 'error' => 'Invalid token format'];
    }

    list($base64UrlHeader, $base64UrlPayload, $base64UrlSignature) = $parts;

    // Verify signature
    $signature = hash_hmac('sha256', $base64UrlHeader . "." . $base64UrlPayload, JWT_SECRET, true);
    $expectedSignature = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($signature));

    if ($base64UrlSignature !== $expectedSignature) {
        return ['valid' => false, 'error' => 'Invalid signature'];
    }

    // Decode payload
    $payload = json_decode(base64_decode(str_replace(['-', '_'], ['+', '/'], $base64UrlPayload)), true);

    // Check expiration
    if ($payload['exp'] < time()) {
        return ['valid' => false, 'error' => 'Token expired'];
    }

    return ['valid' => true, 'data' => $payload];
}

/**
 * Get token from request headers
 */
function getTokenFromRequest() {
    $headers = getallheaders();

    if (isset($headers['Authorization'])) {
        $auth = $headers['Authorization'];
        if (preg_match('/Bearer\s+(.+)/', $auth, $matches)) {
            return $matches[1];
        }
    }

    return null;
}

/**
 * Require authentication for endpoint
 */
function requireAuth() {
    $token = getTokenFromRequest();
    $result = verifyToken($token);

    if (!$result['valid']) {
        header('HTTP/1.1 401 Unauthorized');
        echo json_encode([
            'status' => 'error',
            'message' => 'Authentication required',
            'error' => $result['error'] ?? 'Invalid token'
        ]);
        exit();
    }

    return $result['data'];
}

/**
 * Require specific role
 */
function requireRole($requiredRole) {
    $user = requireAuth();

    if ($user['role'] !== $requiredRole && $user['role'] !== 'admin') {
        header('HTTP/1.1 403 Forbidden');
        echo json_encode([
            'status' => 'error',
            'message' => 'Access denied. Insufficient permissions.'
        ]);
        exit();
    }

    return $user;
}

/**
 * Check if user owns resource
 */
function requireOwnership($conn, $userId, $resourceType, $resourceId) {
    switch ($resourceType) {
        case 'property':
            $stmt = $conn->prepare("SELECT owner_id FROM properties WHERE id = ?");
            $stmt->bind_param("i", $resourceId);
            $stmt->execute();
            $result = $stmt->get_result();
            $row = $result->fetch_assoc();
            return $row && $row['owner_id'] == $userId;

        case 'booking':
            $stmt = $conn->prepare("SELECT tenant_id FROM bookings WHERE id = ?");
            $stmt->bind_param("i", $resourceId);
            $stmt->execute();
            $result = $stmt->get_result();
            $row = $result->fetch_assoc();
            return $row && $row['tenant_id'] == $userId;

        default:
            return false;
    }
}

/**
 * Login attempt tracking (prevent brute force)
 */
function trackLoginAttempt($identifier, $success = false) {
    $attemptsFile = __DIR__ . '/login_attempts.json';
    $attempts = file_exists($attemptsFile) ? json_decode(file_get_contents($attemptsFile), true) : [];

    $now = time();
    $key = $identifier;

    // Clean old attempts (older than timeout period)
    if (isset($attempts[$key])) {
        $attempts[$key] = array_filter($attempts[$key], function($time) use ($now) {
            return ($now - $time) < LOGIN_TIMEOUT;
        });
    }

    if ($success) {
        // Clear attempts on successful login
        unset($attempts[$key]);
    } else {
        // Add failed attempt
        if (!isset($attempts[$key])) {
            $attempts[$key] = [];
        }
        $attempts[$key][] = $now;

        // Check if max attempts exceeded
        if (count($attempts[$key]) >= MAX_LOGIN_ATTEMPTS) {
            header('HTTP/1.1 429 Too Many Requests');
            echo json_encode([
                'status' => 'error',
                'message' => 'Too many login attempts. Please try again in 15 minutes.'
            ]);
            exit();
        }
    }

    file_put_contents($attemptsFile, json_encode($attempts));
}

