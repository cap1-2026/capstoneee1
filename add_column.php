<?php
include "db.php";
$conn->query("ALTER TABLE properties ADD COLUMN IF NOT EXISTS property_type VARCHAR(50) DEFAULT 'Apartment'");
echo json_encode(["status" => $conn->error ? "error" : "success", "message" => $conn->error ?: "property_type column added"]);
$conn->close();
