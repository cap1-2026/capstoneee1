<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Cache-Control, Pragma");
header("Content-Type: application/json");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit(0); }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(["status" => "error", "message" => "POST required"]);
    exit();
}

include "db.php";

// Auto-add columns if missing
$conn->query("ALTER TABLE bookings ADD COLUMN IF NOT EXISTS lease_contract_file VARCHAR(500) DEFAULT NULL");
$conn->query("ALTER TABLE bookings ADD COLUMN IF NOT EXISTS tenant_signature VARCHAR(500) DEFAULT NULL");

$booking_id = isset($_POST['booking_id']) ? intval($_POST['booking_id']) : 0;
$owner_id   = isset($_POST['owner_id'])   ? intval($_POST['owner_id'])   : 0;

if (!$booking_id || !$owner_id) {
    echo json_encode(["status" => "error", "message" => "booking_id and owner_id required"]);
    exit();
}

// Verify booking belongs to this owner
$check = $conn->prepare("SELECT b.id FROM bookings b LEFT JOIN properties p ON b.property_id = p.id WHERE b.id = ? AND p.owner_id = ?");
$check->bind_param("ii", $booking_id, $owner_id);
$check->execute();
$checkResult = $check->get_result();
if ($checkResult->num_rows === 0) {
    echo json_encode(["status" => "error", "message" => "Booking not found or unauthorized"]);
    $check->close();
    $conn->close();
    exit();
}
$check->close();

if (!isset($_FILES['contract_file']) || $_FILES['contract_file']['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(["status" => "error", "message" => "No file uploaded or upload error"]);
    $conn->close();
    exit();
}

$allowedExt = ['jpg', 'jpeg', 'png', 'pdf'];
$originalName = $_FILES['contract_file']['name'];
$ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

if (!in_array($ext, $allowedExt)) {
    echo json_encode(["status" => "error", "message" => "Only JPG, PNG, PDF files are allowed"]);
    $conn->close();
    exit();
}

$maxSize = 10 * 1024 * 1024; // 10MB
if ($_FILES['contract_file']['size'] > $maxSize) {
    echo json_encode(["status" => "error", "message" => "File too large (max 10MB)"]);
    $conn->close();
    exit();
}

$uploadDir = __DIR__ . "/uploads/lease_contracts/";
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0775, true);
}

$filename  = "lease_{$booking_id}_" . time() . ".{$ext}";
$destPath  = $uploadDir . $filename;
$savedPath = "uploads/lease_contracts/{$filename}";

if (!move_uploaded_file($_FILES['contract_file']['tmp_name'], $destPath)) {
    echo json_encode(["status" => "error", "message" => "Failed to save file"]);
    $conn->close();
    exit();
}

// Update booking: store contract file path and set status to approved
$stmt = $conn->prepare("UPDATE bookings SET lease_contract_file = ?, status = 'approved', contract_status = 'none' WHERE id = ?");
$stmt->bind_param("si", $savedPath, $booking_id);
$stmt->execute();

if ($stmt->affected_rows > 0) {
    echo json_encode([
        "status"  => "success",
        "message" => "Contract uploaded and booking approved",
        "file"    => $savedPath,
    ]);
} else {
    echo json_encode(["status" => "error", "message" => "Failed to update booking"]);
}

$stmt->close();
$conn->close();
?>
