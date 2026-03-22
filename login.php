<?php
// login.php — fixed version
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Content-Type: application/json; charset=UTF-8");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { exit(0); }

include "db.php";

$rawInput = file_get_contents("php://input");
$data     = json_decode($rawInput);

if (!$data || json_last_error() !== JSON_ERROR_NONE) {
    echo json_encode(["status" => "error", "message" => "Invalid request data"]);
    exit();
}

if (!isset($data->email) || !isset($data->password)) {
    echo json_encode(["status" => "error", "message" => "Email and password are required"]);
    exit();
}

$email    = trim(strtolower($data->email));
$password = $data->password;

// Basic email format check
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(["status" => "error", "message" => "Invalid email format"]);
    exit();
}

// ── Brute-force check (read-only — do NOT record a failure yet) ──────────────
$attemptsFile = __DIR__ . '/login_attempts.json';
$now          = time();
$lockoutTime  = 900;   // 15 minutes
$maxAttempts  = 5;

$attempts = [];
if (file_exists($attemptsFile)) {
    $attempts = json_decode(file_get_contents($attemptsFile), true) ?: [];
}

// Clean up expired entries for this email
if (isset($attempts[$email])) {
    $attempts[$email] = array_values(array_filter(
        $attempts[$email],
        fn($t) => $now - $t < $lockoutTime
    ));
}

if (isset($attempts[$email]) && count($attempts[$email]) >= $maxAttempts) {
    echo json_encode([
        "status"  => "error",
        "message" => "Too many failed login attempts. Please try again in 15 minutes."
    ]);
    exit();
}

// ── Look up user ──────────────────────────────────────────────────────────────
$stmt = $conn->prepare(
    "SELECT id, fullname, email, password, role, contact, address FROM users WHERE email = ?"
);
if (!$stmt) {
    echo json_encode(["status" => "error", "message" => "Database error. Please try again."]);
    exit();
}

$stmt->bind_param("s", $email);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    // Record failed attempt (email not found)
    $attempts[$email][] = $now;
    file_put_contents($attemptsFile, json_encode($attempts));

    echo json_encode(["status" => "error", "message" => "Invalid email or password"]);
    $stmt->close();
    $conn->close();
    exit();
}

$user = $result->fetch_assoc();
$stmt->close();

// ── Verify password ───────────────────────────────────────────────────────────
if (!password_verify($password, $user['password'])) {
    // Record failed attempt (wrong password)
    $attempts[$email][] = $now;
    file_put_contents($attemptsFile, json_encode($attempts));

    echo json_encode(["status" => "error", "message" => "Invalid email or password"]);
    $conn->close();
    exit();
}

// ── Success — clear failed attempts ──────────────────────────────────────────
unset($attempts[$email]);
file_put_contents($attemptsFile, json_encode($attempts));

echo json_encode([
    "status"   => "success",
    "user_id"  => $user['id'],
    "fullname" => htmlspecialchars($user['fullname'], ENT_QUOTES, 'UTF-8'),
    "email"    => $user['email'],
    "role"     => $user['role'],
    "contact"  => $user['contact'] ?? '',
    "address"  => $user['address'] ?? '',
]);

$conn->close();