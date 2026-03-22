<?php
/**
 * SECURE FILE UPLOAD HANDLER
 * Features:
 * - File type validation (MIME type, not just extension)
 * - File size limits
 * - Secure file naming
 * - Proper directory permissions
 * - Prevents executable uploads
 */

function secureFileUpload($fileInput, $allowedTypes, $maxSize, $uploadSubDir = '') {
    // Check if file was uploaded
    if (!isset($_FILES[$fileInput]) || $_FILES[$fileInput]['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'error' => 'No file uploaded or upload error'];
    }

    $file = $_FILES[$fileInput];

    // Check file size
    if ($file['size'] > $maxSize) {
        $maxMB = round($maxSize / 1024 / 1024, 2);
        return ['success' => false, 'error' => "File too large. Maximum size: {$maxMB}MB"];
    }

    // Validate MIME type
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mimeType = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!in_array($mimeType, $allowedTypes)) {
        return ['success' => false, 'error' => 'Invalid file type'];
    }

    // Get safe extension based on MIME type
    $extensionMap = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/jpg' => 'jpg',
        'application/pdf' => 'pdf'
    ];

    $extension = $extensionMap[$mimeType] ?? 'bin';

    // Create upload directory if it doesn't exist
    $uploadDir = UPLOAD_DIR . $uploadSubDir;
    if (!file_exists($uploadDir)) {
        // Use 0755 permissions (NOT 0777) - secure permissions
        mkdir($uploadDir, 0755, true);
    }

    // Generate secure random filename
    $filename = bin2hex(random_bytes(16)) . '_' . time() . '.' . $extension;
    $uploadPath = $uploadDir . $filename;

    // Move uploaded file
    if (move_uploaded_file($file['tmp_name'], $uploadPath)) {
        // Set file permissions (read-only for others)
        chmod($uploadPath, 0644);

        // Return relative path for database
        $relativePath = $uploadSubDir . $filename;
        return [
            'success' => true,
            'path' => $relativePath,
            'fullPath' => $uploadPath,
            'filename' => $filename
        ];
    }

    return ['success' => false, 'error' => 'Failed to move uploaded file'];
}

/**
 * Delete uploaded file securely
 */
function secureFileDelete($relativePath) {
    $fullPath = UPLOAD_DIR . $relativePath;

    // Validate path is within upload directory
    $realPath = realpath($fullPath);
    $uploadDirReal = realpath(UPLOAD_DIR);

    if ($realPath && strpos($realPath, $uploadDirReal) === 0) {
        return unlink($realPath);
    }

    return false;
}

/**
 * Validate image dimensions (optional)
 */
function validateImageDimensions($tmpPath, $minWidth = 0, $minHeight = 0, $maxWidth = 5000, $maxHeight = 5000) {
    $imageInfo = getimagesize($tmpPath);

    if ($imageInfo === false) {
        return ['valid' => false, 'error' => 'Not a valid image'];
    }

    list($width, $height) = $imageInfo;

    if ($width < $minWidth || $height < $minHeight) {
        return ['valid' => false, 'error' => "Image too small. Minimum: {$minWidth}x{$minHeight}"];
    }

    if ($width > $maxWidth || $height > $maxHeight) {
        return ['valid' => false, 'error' => "Image too large. Maximum: {$maxWidth}x{$maxHeight}"];
    }

    return ['valid' => true, 'width' => $width, 'height' => $height];
}

