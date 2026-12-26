<?php
declare(strict_types=1);

require_once __DIR__.'/../common/auth.php';

// ========== VALIDATE REQUEST METHOD ==========

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');

    json_reply(405, [
        'error' => 'POST required.'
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

// ========== READ JSON DATA ==========

$raw = file_get_contents('php://input', false, null, 0, 4097);

if ($raw === false || strlen($raw) > 4096) {
    json_reply(400, [
        'error' => 'Invalid request size.'
    ]);
}

$data = json_decode($raw, true);

if (!is_array($data)) {
    json_reply(400, [
        'error' => 'Invalid JSON data.'
    ]);
}

$messageId = $data['message_id'] ?? '';
$serial = $data['serial_number'] ?? '';
$status = $data['status'] ?? '';

// ========== VALIDATE INPUT ==========

if (
    (!is_string($messageId) && !is_int($messageId)) ||
    !preg_match('/^[1-9][0-9]{0,19}$/D', (string)$messageId)
) {
    json_reply(400, [
        'error' => 'Invalid message ID.'
    ]);
}

$messageId = (string)$messageId;

if (
    !is_string($serial) ||
    !preg_match('/^[A-Za-z0-9_-]{1,50}$/D', $serial)
) {
    json_reply(400, [
        'error' => 'Invalid helmet serial number.'
    ]);
}

if (!in_array(
    $status,
    ['received', 'spoken', 'failed'],
    true
)) {
    json_reply(400, [
        'error' => 'Invalid message status.'
    ]);
}

// ========== FIND MESSAGE ==========

$conn = db();
$conn->begin_transaction();

try {

    $message = query(
        "SELECT vm.message_id, vm.status,
                vm.expires_at <= UTC_TIMESTAMP(3)
                    AS is_expired
         FROM voice_messages vm
         JOIN helmets h
             ON h.helmet_id = vm.helmet_id
         WHERE vm.message_id = ?
         AND h.serial_number = ?
         FOR UPDATE",
        [$messageId, $serial]
    )->fetch_assoc();

    if (!$message) {
        $conn->rollback();

        json_reply(404, [
            'error' => 'Message not found.'
        ]);
    }

    $currentStatus = $message['status'];

    // Duplicate acknowledgements are harmless.
    if (
        $currentStatus === $status ||
        ($currentStatus === 'spoken' &&
         $status === 'received')
    ) {
        $conn->commit();

        json_reply(200, [
            'success' => true,
            'status' => $currentStatus
        ]);
    }

    // Do not accept expired queued messages.
    if (
        $currentStatus === 'queued' &&
        (int)$message['is_expired'] === 1
    ) {
        query(
            "UPDATE voice_messages
             SET status = 'expired'
             WHERE message_id = ?",
            [$messageId]
        );

        $conn->commit();

        json_reply(409, [
            'error' => 'Message has expired.'
        ]);
    }

    // Prevent invalid status changes.
    if (!in_array(
        $currentStatus,
        ['queued', 'received'],
        true
    )) {
        $conn->rollback();

        json_reply(409, [
            'error' => 'Message is already finalized.'
        ]);
    }

    // ========== UPDATE MESSAGE STATUS ==========

    if ($status === 'received') {

        query(
            "UPDATE voice_messages
             SET status = 'received',
                 received_at = COALESCE(
                     received_at, UTC_TIMESTAMP(3)
                 )
             WHERE message_id = ?",
            [$messageId]
        );

    } elseif ($status === 'spoken') {

        query(
            "UPDATE voice_messages
             SET status = 'spoken',
                 received_at = COALESCE(
                     received_at, UTC_TIMESTAMP(3)
                 ),
                 spoken_at = UTC_TIMESTAMP(3)
             WHERE message_id = ?",
            [$messageId]
        );

    } elseif ($status === 'failed') {

        query(
            "UPDATE voice_messages
             SET status = 'failed',
                 error_message =
                     'Helmet reported delivery or playback failure.'
             WHERE message_id = ?",
            [$messageId]
        );
    }

    $conn->commit();

} catch (Throwable $error) {

    $conn->rollback();

    error_log(
        'Voice acknowledgement error: ' .
        $error->getMessage()
    );

    json_reply(503, [
        'error' => 'Unable to update message status.'
    ]);
}

// ========== RETURN RESPONSE ==========

json_reply(200, [
    'success' => true,
    'message_id' => $messageId,
    'status' => $status
]);