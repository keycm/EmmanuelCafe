<?php
// audit.php
// Helper to write to login_system.audit_log

function audit($userId, $action, $entityType = null, $entityId = null, $details = null) {
    // Minimal failure-safe: do not throw if audit fails
    $mysqli = @new mysqli('localhost', 'root', '', 'login_system');
    if ($mysqli->connect_error) return;

    $ip = $_SERVER['REMOTE_ADDR'] ?? null;
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? null;

    // Ensure JSON is a string
    if (is_array($details) || is_object($details)) {
        $details = json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    $stmt = $mysqli->prepare("INSERT INTO audit_log (user_id, action, entity_type, entity_id, details, ip, user_agent) VALUES (?,?,?,?,?,?,?)");
    $stmt->bind_param('ississs', $userId, $action, $entityType, $entityId, $details, $ip, $ua);
    $stmt->execute();
    $stmt->close();
    $mysqli->close();
}
