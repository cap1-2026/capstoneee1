<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Content-Type: application/json");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { exit(0); }

include "db.php";

try {
    $propResult = $conn->query("
        SELECT
            COUNT(*) as total_properties,
            SUM(CASE WHEN status = 'pending'   THEN 1 ELSE 0 END) as pending_properties,
            SUM(CASE WHEN status = 'approved'  THEN 1 ELSE 0 END) as approved_properties
        FROM properties
    ");
    $propStats = $propResult->fetch_assoc();

    $userResult = $conn->query("
        SELECT
            COUNT(*) as total_users,
            SUM(CASE WHEN role = 'owner'  THEN 1 ELSE 0 END) as total_owners,
            SUM(CASE WHEN role = 'tenant' THEN 1 ELSE 0 END) as total_tenants
        FROM users
    ");
    $userStats = $userResult->fetch_assoc();

    $bookResult = $conn->query("
        SELECT
            COUNT(*) as total_bookings,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_bookings
        FROM bookings
    ");
    $bookStats = $bookResult->fetch_assoc();

    $revResult = $conn->query("
        SELECT COALESCE(SUM(amount), 0) as total_revenue
        FROM payments
        WHERE status IN ('paid','completed','released')
    ");
    $revStats = $revResult->fetch_assoc();

    echo json_encode([
        "status" => "success",
        "data"   => [
            "total_properties"    => intval($propStats['total_properties']),
            "pending_properties"  => intval($propStats['pending_properties']),
            "approved_properties" => intval($propStats['approved_properties']),
            "total_users"         => intval($userStats['total_users']),
            "total_owners"        => intval($userStats['total_owners']),
            "total_tenants"       => intval($userStats['total_tenants']),
            "total_bookings"      => intval($bookStats['total_bookings']),
            "pending_bookings"    => intval($bookStats['pending_bookings']),
            "total_revenue"       => floatval($revStats['total_revenue']),
        ]
    ]);
} catch (Exception $e) {
    echo json_encode(["status" => "error", "message" => "Database error: " . $e->getMessage()]);
}

$conn->close();
