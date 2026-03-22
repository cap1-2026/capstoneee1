<?php
// get_properties.php — fixed version
// Supports:  ?owner_id=N  |  ?property_id=N  |  ?admin=1  |  ?status=approved
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Cache-Control, Pragma, Authorization");
header("Content-Type: application/json");
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit(0); }

include "db.php";

// Ensure property_type column exists
$conn->query("ALTER TABLE properties ADD COLUMN IF NOT EXISTS property_type VARCHAR(100) DEFAULT NULL");
// Ensure status column exists with the right values
$conn->query("ALTER TABLE properties MODIFY COLUMN status ENUM('pending','approved','rejected','available','occupied','maintenance') DEFAULT 'pending'");

$owner_id    = isset($_GET['owner_id'])    ? intval($_GET['owner_id'])    : null;
$property_id = isset($_GET['property_id']) ? intval($_GET['property_id']) : null;
$admin       = isset($_GET['admin'])       ? (bool)$_GET['admin']        : false;
$status      = $_GET['status'] ?? null;
// owner dashboard stats shortcut
$owner_stats = isset($_GET['owner_stats']) ? (bool)$_GET['owner_stats']  : false;

$image_sub   = "(SELECT image_path FROM property_images WHERE property_id = p.id ORDER BY id ASC LIMIT 1) AS first_image";
$owner_fields= "u.fullname AS owner_name, u.email AS owner_email, p.deposit AS security_deposit";

try {
    if ($property_id) {
        // Single property — no status filter (owners & admins need to see any status)
        $stmt = $conn->prepare(
            "SELECT p.*, $owner_fields, $image_sub
             FROM properties p
             INNER JOIN users u ON p.owner_id = u.id
             WHERE p.id = ?"
        );
        $stmt->bind_param("i", $property_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result && $result->num_rows > 0) {
            echo json_encode(["status" => "success", "data" => $result->fetch_assoc()]);
        } else {
            echo json_encode(["status" => "error", "message" => "Property not found"]);
        }
        $stmt->close();

    } elseif ($owner_id && $owner_stats) {
        // Owner dashboard stats — count by status for this owner
        $stmt = $conn->prepare(
            "SELECT
                COUNT(*) AS total_properties,
                SUM(CASE WHEN p.status='approved' THEN 1 ELSE 0 END) AS approved_properties,
                SUM(CASE WHEN p.status='pending'  THEN 1 ELSE 0 END) AS pending_properties,
                (SELECT COUNT(DISTINCT b.tenant_id) FROM bookings b
                    INNER JOIN properties p2 ON b.property_id=p2.id
                    WHERE p2.owner_id=? AND b.status='approved') AS total_tenants,
                (SELECT COUNT(*) FROM bookings b
                    INNER JOIN properties p2 ON b.property_id=p2.id
                    WHERE p2.owner_id=?) AS total_bookings,
                (SELECT COUNT(*) FROM bookings b
                    INNER JOIN properties p2 ON b.property_id=p2.id
                    WHERE p2.owner_id=? AND b.status='pending') AS pending_bookings,
                (SELECT COALESCE(SUM(pay.amount),0) FROM payments pay
                    INNER JOIN bookings b ON pay.booking_id=b.id
                    INNER JOIN properties p2 ON b.property_id=p2.id
                    WHERE p2.owner_id=? AND pay.status IN ('paid','completed')) AS total_revenue
             FROM properties p WHERE p.owner_id=?"
        );
        $stmt->bind_param("iiiii", $owner_id, $owner_id, $owner_id, $owner_id, $owner_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $row    = $result->fetch_assoc();
        echo json_encode(["status" => "success", "data" => $row]);
        $stmt->close();

    } elseif ($owner_id) {
        // Owner's own listings — show all statuses (they manage them)
        $stmt = $conn->prepare(
            "SELECT p.*, $owner_fields, $image_sub
             FROM properties p
             INNER JOIN users u ON p.owner_id = u.id
             WHERE p.owner_id = ?
             ORDER BY p.id DESC"
        );
        $stmt->bind_param("i", $owner_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $rows   = [];
        while ($row = $result->fetch_assoc()) $rows[] = $row;
        echo json_encode(["status" => "success", "data" => $rows]);
        $stmt->close();

    } elseif ($admin) {
        // Admin — see everything, optionally filtered by status
        if ($status && in_array($status, ['pending','approved','rejected','available','occupied','maintenance'])) {
            $stmt = $conn->prepare(
                "SELECT p.*, $owner_fields, $image_sub
                 FROM properties p INNER JOIN users u ON p.owner_id = u.id
                 WHERE p.status = ? ORDER BY p.id DESC"
            );
            $stmt->bind_param("s", $status);
        } else {
            $stmt = $conn->prepare(
                "SELECT p.*, $owner_fields, $image_sub
                 FROM properties p INNER JOIN users u ON p.owner_id = u.id
                 ORDER BY p.id DESC"
            );
        }
        $stmt->execute();
        $result = $stmt->get_result();
        $rows   = [];
        while ($row = $result->fetch_assoc()) $rows[] = $row;
        echo json_encode(["status" => "success", "data" => $rows]);
        $stmt->close();

    } else {
        // Public/tenant browsing — only approved properties
        // Accept ?status=approved explicitly OR default to approved for public
        $filterStatus = ($status && in_array($status, ['pending','approved','rejected'])) ? $status : 'approved';
        $stmt = $conn->prepare(
            "SELECT p.*, $owner_fields, $image_sub
             FROM properties p INNER JOIN users u ON p.owner_id = u.id
             WHERE p.status = ?
             ORDER BY p.id DESC"
        );
        $stmt->bind_param("s", $filterStatus);
        $stmt->execute();
        $result = $stmt->get_result();
        $rows   = [];
        while ($row = $result->fetch_assoc()) $rows[] = $row;
        echo json_encode(["status" => "success", "data" => $rows]);
        $stmt->close();
    }
} catch (Exception $e) {
    echo json_encode(["status" => "error", "message" => "Database error: " . $e->getMessage()]);
}

$conn->close();