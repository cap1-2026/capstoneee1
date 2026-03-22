<?php
// approve_property.php — handles admin approve/reject
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header("Content-Type: application/json");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { exit(0); }

include "db.php";

$rawInput = file_get_contents("php://input");
$data     = json_decode($rawInput);

if (!$data || !isset($data->property_id) || !isset($data->action)) {
    echo json_encode(["status" => "error", "message" => "Missing property_id or action"]);
    exit();
}

$propertyId = intval($data->property_id);
$action     = $data->action;

if (!in_array($action, ["approved", "rejected"])) {
    echo json_encode(["status" => "error", "message" => "Invalid action. Use 'approved' or 'rejected'."]);
    exit();
}

try {
    $stmt = $conn->prepare("UPDATE properties SET status = ? WHERE id = ?");
    $stmt->bind_param("si", $action, $propertyId);
    $stmt->execute();

    if ($stmt->affected_rows > 0) {
        echo json_encode(["status" => "success", "message" => "Property has been $action"]);
    } else {
        echo json_encode(["status" => "error", "message" => "Property not found or status unchanged"]);
    }
    $stmt->close();
} catch (Exception $e) {
    echo json_encode(["status" => "error", "message" => "Database error: " . $e->getMessage()]);
}

$conn->close();