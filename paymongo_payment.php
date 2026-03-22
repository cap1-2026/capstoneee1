<?php
// Enable CORS
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header("Content-Type: application/json");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

include "db.php";

$data = json_decode(file_get_contents("php://input"));
if (!$data || !isset($data->booking_id) || !isset($data->amount)) {
    echo json_encode(["status" => "error", "message" => "Missing required fields (booking_id, amount)"]);
    exit();
}

$booking_id = intval($data->booking_id);
$amount = floatval($data->amount);
$description = isset($data->description) ? trim($data->description) : "Security Deposit";
$method_types = isset($data->payment_method_types) && is_array($data->payment_method_types)
    ? $data->payment_method_types
    : ["gcash", "card"];

// Ensure PayMongo columns exist
$conn->query("ALTER TABLE payments MODIFY COLUMN method ENUM('cash','gcash','bank_transfer','card','paymongo') DEFAULT 'cash'");
$conn->query("ALTER TABLE payments ADD COLUMN IF NOT EXISTS checkout_url VARCHAR(500) AFTER status");
$conn->query("ALTER TABLE payments ADD COLUMN IF NOT EXISTS session_id VARCHAR(255) AFTER checkout_url");
$conn->query("ALTER TABLE payments ADD COLUMN IF NOT EXISTS updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP AFTER created_at");

$secretKey = getenv("PAYMONGO_SECRET_KEY");
if (!$secretKey) {
    $keyFile = __DIR__ . "/paymongo_secret.key";
    if (is_file($keyFile)) {
        $secretKey = trim(file_get_contents($keyFile));
    }
}
if (!$secretKey) {
    echo json_encode(["status" => "error", "message" => "PAYMONGO_SECRET_KEY is not set on the server."]);
    exit();
}

$success_url = isset($data->success_url) ? $data->success_url : (getenv("PAYMONGO_SUCCESS_URL") ?: "http://localhost/Caps/paymongo_success.php");
$cancel_url  = isset($data->cancel_url)  ? $data->cancel_url  : (getenv("PAYMONGO_CANCEL_URL")  ?: "http://localhost/Caps/paymongo_cancel.php");

$amount_centavos = intval(round($amount * 100));

$payload = [
    "data" => [
        "attributes" => [
            "line_items" => [[
                "amount" => $amount_centavos,
                "currency" => "PHP",
                "name" => "Security Deposit",
                "quantity" => 1,
                "description" => $description,
            ]],
            "payment_method_types" => $method_types,
            "success_url" => $success_url,
            "cancel_url" => $cancel_url,
            "description" => $description,
            "metadata" => [
                "booking_id" => (string)$booking_id,
                "type" => "security_deposit",
            ],
        ],
    ],
];

$encoded = base64_encode($secretKey . ":");
$ch = curl_init("https://api.paymongo.com/v1/checkout_sessions");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    "Content-Type: application/json",
    "Authorization: Basic " . $encoded,
]);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));

$response = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curl_error = curl_error($ch);
curl_close($ch);

if ($response === false) {
    echo json_encode(["status" => "error", "message" => "PayMongo request failed: " . $curl_error]);
    exit();
}

$resp = json_decode($response, true);
if ($http_code < 200 || $http_code >= 300) {
    $detail = "PayMongo error";
    if (isset($resp["errors"]) && is_array($resp["errors"]) && isset($resp["errors"][0]["detail"])) {
        $detail = $resp["errors"][0]["detail"];
    }
    echo json_encode(["status" => "error", "message" => $detail, "code" => $http_code]);
    exit();
}

$session_id = $resp["data"]["id"] ?? null;
$checkout_url = $resp["data"]["attributes"]["checkout_url"] ?? null;

if (!$session_id || !$checkout_url) {
    echo json_encode(["status" => "error", "message" => "Invalid PayMongo response."]);
    exit();
}

try {
    // If there's an existing pending payment for this booking, update it.
    $existing = $conn->prepare("SELECT id FROM payments WHERE booking_id = ? AND status = 'pending' ORDER BY created_at DESC LIMIT 1");
    $existing->bind_param("i", $booking_id);
    $existing->execute();
    $existing->store_result();

    if ($existing->num_rows > 0) {
        $existing->bind_result($pay_id);
        $existing->fetch();
        $update = $conn->prepare("UPDATE payments SET amount = ?, method = 'paymongo', transaction_id = ?, checkout_url = ?, session_id = ?, updated_at = NOW() WHERE id = ?");
        $update->bind_param("dsssi", $amount, $session_id, $checkout_url, $session_id, $pay_id);
        $update->execute();
        $update->close();
    } else {
        $insert = $conn->prepare("INSERT INTO payments (booking_id, amount, method, transaction_id, status, checkout_url, session_id, created_at) VALUES (?, ?, 'paymongo', ?, 'pending', ?, ?, NOW())");
        $insert->bind_param("idsss", $booking_id, $amount, $session_id, $checkout_url, $session_id);
        $insert->execute();
        $insert->close();
    }
    $existing->close();

    echo json_encode([
        "status" => "success",
        "checkout_url" => $checkout_url,
        "session_id" => $session_id,
        "transaction_id" => $session_id,
        "message" => "PayMongo checkout created successfully",
    ]);
} catch (Exception $e) {
    echo json_encode([
        "status" => "error",
        "message" => "Database error: " . $e->getMessage(),
    ]);
}

$conn->close();
?>
