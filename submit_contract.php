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
$conn->query("ALTER TABLE bookings ADD COLUMN IF NOT EXISTS tenant_signature VARCHAR(500) DEFAULT NULL");
$conn->query("ALTER TABLE bookings ADD COLUMN IF NOT EXISTS contract_status VARCHAR(20) DEFAULT 'none'");
$conn->query("ALTER TABLE bookings ADD COLUMN IF NOT EXISTS contract_face_photo VARCHAR(500) DEFAULT ''");
$conn->query("ALTER TABLE bookings ADD COLUMN IF NOT EXISTS contract_id_photo VARCHAR(500) DEFAULT ''");

$booking_id     = isset($_POST['booking_id']) ? intval($_POST['booking_id']) : 0;
$tenant_id      = isset($_POST['tenant_id'])  ? intval($_POST['tenant_id'])  : 0;
$signature_data = isset($_POST['signature_data']) ? trim($_POST['signature_data']) : '';

if (!$booking_id) {
    echo json_encode(["status" => "error", "message" => "booking_id required"]);
    exit();
}

// Verify booking exists (and belongs to tenant if tenant_id provided)
if ($tenant_id) {
    $check = $conn->prepare("SELECT id FROM bookings WHERE id = ? AND tenant_id = ?");
    $check->bind_param("ii", $booking_id, $tenant_id);
} else {
    $check = $conn->prepare("SELECT id FROM bookings WHERE id = ?");
    $check->bind_param("i", $booking_id);
}
$check->execute();
$checkResult = $check->get_result();
if ($checkResult->num_rows === 0) {
    echo json_encode(["status" => "error", "message" => "Booking not found or unauthorized"]);
    $check->close();
    $conn->close();
    exit();
}
$check->close();

// Option A: Signature data (SVG)
if (!empty($signature_data)) {
    if (strpos($signature_data, '<svg') === false) {
        echo json_encode(["status" => "error", "message" => "Invalid signature data"]);
        $conn->close();
        exit();
    }

    $uploadDir = __DIR__ . "/uploads/signatures/";
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0775, true);
    }

    $filename  = "sig_{$booking_id}_" . time() . ".svg";
    $destPath  = $uploadDir . $filename;
    $savedPath = "uploads/signatures/{$filename}";

    if (file_put_contents($destPath, $signature_data) === false) {
        echo json_encode(["status" => "error", "message" => "Failed to save signature"]);
        $conn->close();
        exit();
    }

    $stmt = $conn->prepare("UPDATE bookings SET tenant_signature = ?, contract_status = 'submitted' WHERE id = ?");
    $stmt->bind_param("si", $savedPath, $booking_id);
    $stmt->execute();

    if ($stmt->affected_rows > 0) {
        echo json_encode([
            "status"  => "success",
            "message" => "Signature submitted successfully",
            "path"    => $savedPath,
        ]);
    } else {
        echo json_encode(["status" => "error", "message" => "Failed to update booking"]);
    }

    $stmt->close();
    $conn->close();
    exit();
}

// Option B: Face + ID photos
if (!isset($_FILES['face_photo']) || $_FILES['face_photo']['error'] !== UPLOAD_ERR_OK ||
    !isset($_FILES['id_photo'])   || $_FILES['id_photo']['error']   !== UPLOAD_ERR_OK) {
    echo json_encode(["status" => "error", "message" => "face_photo and id_photo are required"]);
    $conn->close();
    exit();
}

$allowedExt = ['jpg', 'jpeg', 'png'];
$maxSize = 10 * 1024 * 1024; // 10MB

function save_contract_photo($file, $prefix, $allowedExt, $maxSize) {
    $originalName = $file['name'];
    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExt)) {
        return [false, "Only JPG and PNG files are allowed"];
    }
    if ($file['size'] > $maxSize) {
        return [false, "File too large (max 10MB)"];
    }
    $uploadDir = __DIR__ . "/uploads/contracts/";
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0775, true);
    }
    $filename  = "{$prefix}_" . time() . "_" . rand(1000,9999) . ".{$ext}";
    $destPath  = $uploadDir . $filename;
    $savedPath = "uploads/contracts/{$filename}";
    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        return [false, "Failed to save file"];
    }
    return [true, $savedPath];
}

[$okFace, $facePathOrErr] = save_contract_photo($_FILES['face_photo'], "face_{$booking_id}", $allowedExt, $maxSize);
if (!$okFace) {
    echo json_encode(["status" => "error", "message" => $facePathOrErr]);
    $conn->close();
    exit();
}

[$okId, $idPathOrErr] = save_contract_photo($_FILES['id_photo'], "id_{$booking_id}", $allowedExt, $maxSize);
if (!$okId) {
    echo json_encode(["status" => "error", "message" => $idPathOrErr]);
    $conn->close();
    exit();
}

$stmt = $conn->prepare("UPDATE bookings SET contract_face_photo = ?, contract_id_photo = ?, contract_status = 'submitted' WHERE id = ?");
$stmt->bind_param("ssi", $facePathOrErr, $idPathOrErr, $booking_id);
$stmt->execute();

if ($stmt->affected_rows > 0) {
    echo json_encode([
        "status"  => "success",
        "message" => "Contract photos submitted successfully",
        "face_photo" => $facePathOrErr,
        "id_photo"   => $idPathOrErr,
    ]);
} else {
    echo json_encode(["status" => "error", "message" => "Failed to update booking"]);
}

$stmt->close();
$conn->close();
?>
