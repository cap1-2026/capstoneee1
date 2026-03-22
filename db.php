<?php
/**
 * SECURE DATABASE CONNECTION - MAXIMIZED SETTINGS
 */

// Database Configuration - For quick setup, edit these values directly
// For production, move to environment variables
$host = "localhost";
$user = "root";
$password = ""; // ⚠️ CHANGE THIS! Set a strong MySQL password
$database = "apartment_system";
$port = 3307;

// Connection settings
$maxRetries = 3;
$retryDelay = 1;
$connectionTimeout = 10;
$conn = null;

// Error log function
function logError($message) {
    error_log(date('[Y-m-d H:i:s] ') . $message . PHP_EOL, 3, __DIR__ . '/error.log');
}

// Retry connection logic
for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
    try {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $conn = mysqli_init();

        if (!$conn) {
            throw new Exception("mysqli_init failed");
        }

        // Connection options
        $conn->options(MYSQLI_OPT_CONNECT_TIMEOUT, $connectionTimeout);

        if (defined('MYSQLI_OPT_READ_TIMEOUT')) {
            $conn->options(MYSQLI_OPT_READ_TIMEOUT, 30);
        }
        if (defined('MYSQLI_OPT_WRITE_TIMEOUT')) {
            $conn->options(MYSQLI_OPT_WRITE_TIMEOUT, 30);
        }
        if (defined('MYSQLI_OPT_COMPRESS')) {
            $conn->options(MYSQLI_OPT_COMPRESS, 1);
        }

        $conn->options(MYSQLI_INIT_COMMAND, "SET SESSION sql_mode='STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");

        if (!$conn->real_connect($host, $user, $password, $database, $port)) {
            throw new Exception("Connection failed");
        }

        $conn->set_charset('utf8mb4');
        $conn->autocommit(TRUE);
        $conn->query("SET SESSION time_zone='+00:00'");
        $conn->query("SET SESSION interactive_timeout=600");
        $conn->query("SET SESSION wait_timeout=600");

        break;

    } catch (Exception $e) {
        logError("Database connection attempt $attempt failed: " . $e->getMessage());

        if ($attempt < $maxRetries) {
            sleep($retryDelay);
            continue;
        } else {
            header("Content-Type: application/json");
            echo json_encode([
                "status" => "error",
                "message" => "Database connection failed. Please try again later."
            ]);
            exit();
        }
    }
}

if (!$conn || $conn->connect_error) {
    header("Content-Type: application/json");
    echo json_encode(["status" => "error", "message" => "Database connection failed"]);
    exit();
}

// Helper functions
function db_prepare($conn, $query) {
    $stmt = $conn->prepare($query);
    if (!$stmt) {
        logError("Prepare failed: " . $conn->error);
        throw new Exception("Query preparation failed");
    }
    return $stmt;
}

function db_begin_transaction($conn) {
    return $conn->begin_transaction();
}

function db_commit($conn) {
    return $conn->commit();
}

function db_rollback($conn) {
    return $conn->rollback();
}

function sanitize_output($string) {
    return htmlspecialchars($string, ENT_QUOTES, 'UTF-8');
}

function validate_required($data, $fields) {
    $missing = [];
    foreach ($fields as $field) {
        if (!isset($data->$field) || trim($data->$field) === '') {
            $missing[] = $field;
        }
    }
    return $missing;
}
