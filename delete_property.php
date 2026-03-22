<?php
// Enable CORS
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header("Content-Type: application/json");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

include "db.php";

$data = json_decode(file_get_contents("php://input"));

if (!$data || !isset($data->property_id)) {
    echo json_encode(["status" => "error", "message" => "Missing property ID"]);
    exit();
}

$property_id = intval($data->property_id);

if ($property_id <= 0) {
    echo json_encode(["status" => "error", "message" => "Invalid property ID"]);
    exit();
}

// MySQL ON DELETE CASCADE handles property_images, bookings, and payments automatically.
// Just delete the property — everything else cascades.
$stmt = $conn->prepare("DELETE FROM properties WHERE id = ?");
$stmt->bind_param("i", $property_id);
$stmt->execute();
$affected = $stmt->affected_rows;
$stmt->close();
$conn->close();

if ($affected > 0) {
    echo json_encode(["status" => "success", "message" => "Property deleted successfully"]);
} else {
    echo json_encode(["status" => "error", "message" => "Property not found or already deleted"]);
}
?>
