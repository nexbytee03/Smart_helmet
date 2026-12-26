<?php
declare(strict_types=1);

require_once __DIR__.'/../common/auth.php';

// Only logged-in supervisors can send messages.
$user = require_user('supervisor', true);

// Validate request method and CSRF token.
require_post();

$supervisorId = (int)$user['user_id'];

// ========== VALIDATE MESSAGE ==========

$message = $_POST['message_text'] ?? '';

if (!is_string($message)) {
    json_reply(400, [
        'error' => 'Invalid message.'
    ]);
}

$message = trim($message);

if (
    strlen($message) < 1 ||
    strlen($message) > 160
) {
    json_reply(400, [
        'error' => 'Message must contain 1 to 160 characters.'
    ]);
}

// Restrict messages to printable ASCII for SAM TTS.
if (!preg_match('/^[\x20-\x7E]+$/D', $message)) {
    json_reply(400, [
        'error' => 'Please use plain English text.'
    ]);
}

// ========== VALIDATE SELECTED WORKERS ==========

$workerIds = $_POST['worker_ids'] ?? [];

if (!is_array($workerIds) || count($workerIds) === 0) {
    json_reply(400, [
        'error' => 'Select at least one worker.'
    ]);
}

$validatedIds = [];

foreach ($workerIds as $value) {
    try {
        $workerId = positive_id($value);
    } catch (InvalidArgumentException $error) {
        json_reply(400, [
            'error' => 'Invalid worker ID.'
        ]);
    }

    if ($workerId === null) {
        json_reply(400, [
            'error' => 'Invalid worker ID.'
        ]);
    }

    $validatedIds[] = $workerId;
}

$validatedIds = array_unique($validatedIds);

// ========== CHECK WORKER PERMISSIONS ==========

$helmetIds = [];

foreach ($validatedIds as $workerId) {

    $worker = query(
        'SELECT worker_id
         FROM workers
         WHERE worker_id = ?
         AND supervisor_id = ?',
        [$workerId, $supervisorId]
    )->fetch_assoc();

    if (!$worker) {
        json_reply(403, [
            'error' => 'You can only message your assigned workers.'
        ]);
    }

    $helmets = query(
        "SELECT helmet_id
         FROM helmets
         WHERE worker_id = ?
         AND status = 'active'",
        [$workerId]
    );

    $foundHelmet = false;

    while ($helmet = $helmets->fetch_assoc()) {
        $helmetIds[] = (int)$helmet['helmet_id'];
        $foundHelmet = true;
    }

    if (!$foundHelmet) {
        json_reply(400, [
            'error' => 'A selected worker has no active helmet.'
        ]);
    }
}

$helmetIds = array_unique($helmetIds);

// ========== SAVE VOICE MESSAGES ==========

$conn = db();
$conn->begin_transaction();

$queuedCount = 0;

try {

    $statement = $conn->prepare(

            "INSERT INTO voice_messages (
                supervisor_id,
                helmet_id,
                message_text,
                status,
                created_at,
                expires_at
            )
            SELECT ?, h.helmet_id, ?, 'queued',
                   UTC_TIMESTAMP(3),
                   DATE_ADD(
                       UTC_TIMESTAMP(3),
                       INTERVAL 5 MINUTE
                   )
            FROM helmets h
            JOIN workers w
                ON w.worker_id = h.worker_id
            WHERE h.helmet_id = ?
            AND h.status = 'active'
            AND w.supervisor_id = ?"
    );
    $helmetId = 0;
    $statement->bind_param('isii', $supervisorId, $message, $helmetId, $supervisorId);

    foreach ($helmetIds as $helmetId) {
        $statement->execute();

        if ($statement->affected_rows !== 1) {

            $conn->rollback();

            json_reply(409, [
                'error' => 'A recipient became unavailable.',
                'messages_queued' => 0
            ]);
        }

        $queuedCount++;
    }

    $conn->commit();

} catch (Throwable $error) {

    $conn->rollback();

    error_log(
        'Voice message error: ' .
        $error->getMessage()
    );

    json_reply(503, [
        'error' => 'Unable to queue voice messages.'
    ]);
}

// ========== RETURN RESPONSE ==========

json_reply(201, [
    'success' => true,
    'message' => 'Voice messages queued successfully.',
    'messages_queued' => $queuedCount
]);