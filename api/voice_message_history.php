<?php
declare(strict_types=1);

require_once __DIR__.'/../common/auth.php';

// ========== AUTHENTICATE SUPERVISOR ==========

$user = require_user('supervisor', true);

$supervisorId = (int)$user['user_id'];

// ========== VALIDATE REQUEST METHOD ==========

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');

    json_reply(405, [
        'error' => 'GET required.'
    ]);
}

// ========== EXPIRE OLD QUEUED MESSAGES ==========

query(
    "UPDATE voice_messages
     SET status = 'expired'
     WHERE supervisor_id = ?
     AND status = 'queued'
     AND expires_at <= UTC_TIMESTAMP(3)",
    [$supervisorId]
);

// ========== RETRIEVE MESSAGE HISTORY ==========

$result = query(
    "SELECT
        vm.message_id,
        vm.message_text,
        vm.status,
        vm.created_at,
        vm.received_at,
        vm.spoken_at,
        vm.expires_at,
        vm.error_message,
        h.serial_number,
        w.worker_id,
        w.name AS worker_name
     FROM voice_messages vm
     JOIN helmets h
        ON h.helmet_id = vm.helmet_id
     JOIN workers w
        ON w.worker_id = h.worker_id
     WHERE vm.supervisor_id = ?
     AND w.supervisor_id = ?
     ORDER BY vm.created_at DESC,
              vm.message_id DESC
     LIMIT 50",
    [$supervisorId, $supervisorId]
);

// ========== PREPARE RESPONSE ==========

$messages = [];

while ($row = $result->fetch_assoc()) {

    $messages[] = [
        'message_id' => (string)$row['message_id'],
        'worker_id' => (int)$row['worker_id'],
        'worker_name' => $row['worker_name'],
        'serial_number' => $row['serial_number'],
        'message_text' => $row['message_text'],
        'status' => $row['status'],
        'created_at' => $row['created_at'],
        'received_at' => $row['received_at'],
        'spoken_at' => $row['spoken_at'],
        'expires_at' => $row['expires_at'],
        'error_message' => $row['error_message']
    ];
}

// ========== RETURN JSON RESPONSE ==========

json_reply(200, [
    'success' => true,
    'count' => count($messages),
    'messages' => $messages
]);