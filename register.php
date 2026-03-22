<?php
/**
 * SECURE REGISTRATION ENDPOINT
 */

// Load dependencies
require_once 'db.php';

// CORS Handling
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowedOrigins = [
    'http://localhost:8081',
    'http://192.168.0.131:8081',
    'http://localhost:19006',
];

if (in_array($origin, $allowedOrigins) ||
    strpos($origin, 'localhost') !== false ||
    strpos($origin, '192.168.') !== false) {
    header("Access-Control-Allow-Origin: $origin");
}

header("Access-Control-Allow-Methods: POST, GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Content-Type: application/json; charset=UTF-8");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

// Password validation function
function validatePassword($password) {
    $errors = [];
    if (strlen($password) < 8) {
        $errors[] = "Password must be at least 8 characters";
    }
    if (!preg_match('/[A-Z]/', $password)) {
        $errors[] = "Password must contain at least one uppercase letter";
    }
    if (!preg_match('/[a-z]/', $password)) {
        $errors[] = "Password must contain at least one lowercase letter";
    }
    if (!preg_match('/[0-9]/', $password)) {
        $errors[] = "Password must contain at least one number";
    }
    return $errors;
}

try {
    $rawInput = file_get_contents("php://input");
    $data = json_decode($rawInput);

    if (json_last_error() !== JSON_ERROR_NONE) {
        throw new Exception("Invalid JSON data");
    }

    // Validate required fields
    $requiredFields = ['fullname', 'address', 'contact', 'email', 'password', 'role'];
    $missingFields = validate_required($data, $requiredFields);

    if (!empty($missingFields)) {
        echo json_encode([
            "status" => "error",
            "message" => "Missing required fields: " . implode(', ', $missingFields)
        ]);
        exit();
    }

    $fullname = trim($data->fullname);
    $address = trim($data->address);
    $contact = trim($data->contact);
    $email = trim(strtolower($data->email));
    $password = $data->password;
    $role = $data->role;

    // Validate email
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(["status" => "error", "message" => "Invalid email address"]);
        exit();
    }

    // Validate password strength
    $passwordErrors = validatePassword($password);
    if (!empty($passwordErrors)) {
        echo json_encode([
            "status" => "error",
            "message" => implode(". ", $passwordErrors)
        ]);
        exit();
    }

    // Validate role
    if (!in_array($role, ['tenant', 'owner', 'admin'])) {
        echo json_encode(["status" => "error", "message" => "Invalid role"]);
        exit();
    }

    // Check if email exists
    $checkStmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
    if (!$checkStmt) {
        throw new Exception("Database error");
    }

    $checkStmt->bind_param("s", $email);
    $checkStmt->execute();
    $result = $checkStmt->get_result();

    if ($result->num_rows > 0) {
        echo json_encode(["status" => "error", "message" => "Email already registered"]);
        $checkStmt->close();
        exit();
    }
    $checkStmt->close();

    // Hash password
    $hashedPassword = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

    // Insert new user
    $stmt = $conn->prepare("INSERT INTO users (fullname, address, contact, email, password, role, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())");

    if (!$stmt) {
        throw new Exception("Database error");
    }

    $stmt->bind_param("ssssss", $fullname, $address, $contact, $email, $hashedPassword, $role);

    if ($stmt->execute()) {
        $userId = $stmt->insert_id;

        echo json_encode([
            "status" => "success",
            "message" => "Registration successful",
            "user_id" => $userId
        ]);
    } else {
        throw new Exception("Registration failed");
    }

    $stmt->close();
    $conn->close();

} catch (Exception $e) {
    logError("Registration error: " . $e->getMessage());

    echo json_encode([
        "status" => "error",
        "message" => "Registration failed. Please try again."
    ]);
}

