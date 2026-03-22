<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header("Content-Type: application/json; charset=UTF-8");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { exit(0); }

include "db.php";

$user_id = isset($_GET['user_id']) ? intval($_GET['user_id']) : 0;

if (!$user_id) {
    echo json_encode(["status" => "error", "message" => "user_id is required"]);
    exit();
}

$stmt = $conn->prepare("SELECT id, fullname, email, role, contact, address FROM users WHERE id = ?");
if (!$stmt) {
    echo json_encode(["status" => "error", "message" => "Database error"]);
    exit();
}

$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode(["status" => "error", "message" => "User not found"]);
    $stmt->close();
    $conn->close();
    exit();
}

$user = $result->fetch_assoc();
$stmt->close();
$conn->close();

echo json_encode([
    "status"   => "success",
    "user_id"  => $user['id'],
    "fullname" => $user['fullname'],
    "email"    => $user['email'],
    "role"     => $user['role'],
    "contact"  => $user['contact'] ?? '',
    "address"  => $user['address'] ?? '',
]);
?>
