<?php
// fix_enum_and_test.php
// Place in: C:\xampp1\htdocs\Caps\fix_enum_and_test.php
// Open in browser: http://localhost/Caps/fix_enum_and_test.php

header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json");

include "db.php";

$results = [];

// ── Step 1: Fix the ENUM ──────────────────────────────────────────────────────
$fix = $conn->query("
    ALTER TABLE properties
    MODIFY COLUMN status
    ENUM('pending','approved','rejected','available','occupied','maintenance')
    DEFAULT 'pending'
");

$results['step1_fix_enum'] = [
    "status"  => $fix ? "success" : "error",
    "message" => $fix ? "ENUM updated — pending/approved/rejected now allowed" : $conn->error,
];

// ── Step 2: Show current ENUM definition ─────────────────────────────────────
$enumRes = $conn->query("SHOW COLUMNS FROM properties LIKE 'status'");
$results['step2_enum_now'] = $enumRes->fetch_assoc();

// ── Step 3: Show all properties and their current status ─────────────────────
$propRes = $conn->query("SELECT id, name, status FROM properties ORDER BY id DESC LIMIT 10");
$props = [];
while ($row = $propRes->fetch_assoc()) $props[] = $row;
$results['step3_properties'] = $props;

// ── Step 4: Test approve on the first pending property found ─────────────────
$pending = array_values(array_filter($props, fn($p) => $p['status'] === 'pending'));
if (!empty($pending)) {
    $testId = $pending[0]['id'];
    $stmt = $conn->prepare("UPDATE properties SET status = 'approved' WHERE id = ?");
    $stmt->bind_param("i", $testId);
    $stmt->execute();
    $results['step4_test_approve'] = [
        "property_id"   => $testId,
        "affected_rows" => $stmt->affected_rows,
        "error"         => $stmt->error ?: null,
        "message"       => $stmt->affected_rows > 0
            ? "✅ SUCCESS — approve is now working!"
            : "⚠️ No rows affected (check property exists)",
    ];
    $stmt->close();

    // Revert it back to pending so you can test from the app
    $conn->query("UPDATE properties SET status = 'pending' WHERE id = $testId");
    $results['step4_reverted'] = "Property $testId reverted back to 'pending' so you can test from the app.";
} else {
    $results['step4_test_approve'] = "No pending properties found to test with.";
}

echo json_encode($results, JSON_PRETTY_PRINT);
$conn->close();
