<?php
declare(strict_types=1);

require_once __DIR__.'/../common/auth.php';

// ========== VALIDATE REQUEST METHOD ==========

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');

    json_reply(405, [
        'error' => 'GET required.'
    ]);
}

// ========== VALIDATE API KEY ==========

$key = trim(
    (string) @file_get_contents(__DIR__.'/.api-key')
);

if ($key === '') {
    json_reply(503, [
        'error' => 'API key not configured.'
    ]);
}

if (!hash_equals(
    $key,
    $_SERVER['HTTP_X_API_KEY'] ?? ''
)) {
    json_reply(401, [
        'error' => 'Invalid API key.'
    ]);
}

// ========== VALIDATE HELMET SERIAL ==========

$serial = $_GET['serial_number'] ?? '';

if (
    !is_string($serial) ||
    !preg_match('/^[A-Za-z0-9_-]{1,50}$/D', $serial)
) {
    json_reply(400, [
        'error' => 'Invalid helmet serial number.'
    ]);
}

// ========== FIND ACTIVE HELMET ==========

$helmet = query(
    "SELECT helmet_id
     FROM helmets
     WHERE serial_number = ?
     AND status = 'active'",
    [$serial]
)->fetch_assoc();

if (!$helmet) {
    json_reply(404, [
        'error' => 'Active helmet not found.'
    ]);
}

$helmetId = (int)$helmet['helmet_id'];

// ========== EXPIRE OLD MESSAGES ==========

query(
    "UPDATE voice_messages
     SET status = 'expired'
     WHERE helmet_id = ?
     AND status = 'queued'
     AND expires_at <= UTC_TIMESTAMP(3)",
    [$helmetId]
);

// ========== RETRIEVE PENDING MESSAGE ==========

$result = query(
    "SELECT
        vm.message_id,
        vm.message_text,
        vm.created_at,
        vm.expires_at,
        h.serial_number
     FROM voice_messages vm
     JOIN helmets h
        ON h.helmet_id = vm.helmet_id
     JOIN workers w
        ON w.worker_id = h.worker_id
     JOIN users u
        ON u.user_id = vm.supervisor_id
     WHERE vm.helmet_id = ?
     AND vm.status = 'queued'
     AND vm.expires_at > UTC_TIMESTAMP(3)
     AND h.status = 'active'
     AND w.supervisor_id = vm.supervisor_id
     AND u.role = 'supervisor'
     ORDER BY vm.created_at ASC,
              vm.message_id ASC
     LIMIT 1",
    [$helmetId]
);

$messages = [];

while ($row = $result->fetch_assoc()) {

    $messages[] = [
        'message_id' => (string)$row['message_id'],
        'serial_number' => $row['serial_number'],
        'message_text' => $row['message_text'],
        'created_at' => $row['created_at'],
        'expires_at' => $row['expires_at']
    ];
}

// ========== RETURN JSON RESPONSE ==========

json_reply(200, [
    'success' => true,
    'count' => count($messages),
    'messages' => $messages
]);