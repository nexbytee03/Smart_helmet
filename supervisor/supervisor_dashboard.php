<?php

require_once __DIR__.'/../common/queries.php';

$user = require_user('supervisor');
$title = 'Supervisor Dashboard';
$workers = filtered_workers($user);

// Workers with active helmets eligible for voice messaging.
$voiceWorkers = query(
    "SELECT DISTINCT w.worker_id, w.name, w.department
     FROM workers w
     JOIN helmets h ON h.worker_id = w.worker_id
     WHERE w.supervisor_id = ?
     AND h.status = 'active'
     ORDER BY w.name",
    [$user['user_id']]
)->fetch_all(MYSQLI_ASSOC);

include __DIR__.'/../common/navbar.php';

?>

<!-- ========== EXISTING DASHBOARD ========== -->

<h1 class="h2">
    Welcome, <?= e($user['name']) ?>
</h1>

<p class="text-secondary">
    Your assigned workers · select a worker to view details
</p>

<form method="get" class="card card-body mb-3">

    <label for="worksite" class="form-label">
        Registered worksite
    </label>

    <select id="worksite" name="worksite" class="form-select">

        <option value="">All worksites</option>

        <?php foreach(query(
            "SELECT DISTINCT location_name
             FROM workers
             WHERE supervisor_id=?
             AND location_name IS NOT NULL
             AND location_name<>''
             ORDER BY location_name",
            [$user['user_id']]
        )->fetch_all(MYSQLI_ASSOC) as $site): ?>

            <option
                value="<?= e($site['location_name']) ?>"
                <?= ($_GET['worksite']??'')===$site['location_name']
                    ? 'selected' : '' ?>
            >
                <?= e($site['location_name']) ?>
            </option>

        <?php endforeach; ?>

    </select>

    <label class="mt-2">

        <input
            type="checkbox"
            name="unregistered"
            value="1"
            <?= ($_GET['unregistered']??'')==='1'
                ? 'checked' : '' ?>
        >

        Only workers without a registered location

    </label>

    <button class="btn btn-primary mt-2">
        Filter workers
    </button>

</form>

<a class="btn btn-outline-primary mb-3"
   href="/supervisor/alert_history.php">

    Alert history

</a>

<p id="sync-status"
   class="small text-muted"
   role="status">

    Dashboard refresh: waiting for the server ·
    refreshes every 5 seconds

</p>

<!-- ========== EXISTING WORKER CARDS ========== -->

<div class="row g-4" id="worker-grid">

    <?php foreach($workers as $entry):

        $w = worker_details(
            (int)$entry['worker_id'],
            $user
        );

    ?>

        <div class="col-md-6 col-xl-4">

            <a class="card card-body worker-card <?= e($w['safety_status']) ?>"
               data-worker="<?= e($w['worker_id']) ?>"
               href="/supervisor/worker_details.php?worker_id=<?= e($w['worker_id']) ?>">

                <div class="d-flex justify-content-between align-items-start gap-2">

                    <h2 class="h5">
                        <?= e($w['name']) ?>
                    </h2>

                    <span data-status>
                        <?= badge($w['safety_status']) ?>
                    </span>

                </div>

                <p class="text-muted small">

                    Worker #<?= e($w['worker_id']) ?>
                    ·
                    <?= e($w['department']??'No department') ?>

                </p>

                <p class="mb-2">
                    <?= e($w['location_name']??'Location not registered') ?>
                </p>

                <span class="small text-muted"
                      data-last-known>

                    <?= $w['safety_status']==='OFFLINE'
                        ? 'Last known: '.e($w['last_known_status'])
                        : '' ?>

                </span>

                <span class="small text-muted"
                      data-helmets>

                    <?= count($w['helmets']) ?>
                    assigned helmet(s)

                </span>

                <span class="mt-3 text-primary small">
                    View worker details →
                </span>

            </a>

        </div>

    <?php endforeach; ?>

</div>

<?php if(!$workers): ?>

    <div class="card card-body">
        No assigned workers match this filter.
    </div>

<?php endif; ?>


<!-- ========== NEW: TTS VOICE MESSAGING ========== -->

<section class="card mt-4 mb-4">

    <div class="card-header">

        <div>

            <h2 class="card-title mb-1">
                Send Voice Instructions
            </h2>

            <p class="text-secondary mb-0">
                Send spoken safety instructions directly
                to workers' smart helmets.
            </p>

        </div>

    </div>

    <div class="card-body">

        <form id="voice-message-form"
              method="post"
              action="/api/send_voice_message.php">

            <?= csrf_field() ?>

            <!-- WORKER SELECTION -->

            <label class="form-label">
                Select recipients
            </label>

            <p class="small text-muted">
                Select one or multiple assigned workers
                with active helmets.
            </p>

            <?php if($voiceWorkers): ?>

                <div class="border rounded p-3 mb-3"
                     style="max-height:220px; overflow-y:auto;">

                    <label class="form-check mb-3">

                        <input type="checkbox"
                               class="form-check-input"
                               id="select-all-workers">

                        <span class="form-check-label fw-bold">
                            Select all workers
                        </span>

                    </label>

                    <hr>

                    <?php foreach($voiceWorkers as $worker): ?>

                        <label class="form-check mb-2">

                            <input type="checkbox"
                                   class="form-check-input voice-worker"
                                   name="worker_ids[]"
                                   value="<?= e($worker['worker_id']) ?>">

                            <span class="form-check-label">

                                <?= e($worker['name']) ?>

                                <span class="text-muted small">

                                    · Worker #<?= e($worker['worker_id']) ?>

                                    · <?= e($worker['department']??'No department') ?>

                                </span>

                            </span>

                        </label>

                    <?php endforeach; ?>

                </div>

            <?php else: ?>

                <div class="alert alert-warning">
                    No assigned workers with active helmets.
                </div>

            <?php endif; ?>


            <section id="voice-sensor-previews" class="mb-4" aria-labelledby="voice-preview-title" hidden>
                <h3 class="h4" id="voice-preview-title">Selected recipients’ sensor graphs</h3>
                <p class="small text-muted">Latest 60 readings · UTC · Gas is raw ADC</p>
                <div class="row g-3" data-preview-workers></div>
            </section>

            <!-- QUICK SAFETY MESSAGES -->

            <label class="form-label">
                Quick safety messages
            </label>

            <div class="d-flex flex-wrap gap-2 mb-3">

                <button type="button"
                        class="btn btn-outline-danger btn-sm quick-message"
                        data-message="Attention worker. Evacuate the area immediately.">

                    Evacuate immediately

                </button>

                <button type="button"
                        class="btn btn-outline-warning btn-sm quick-message"
                        data-message="Attention worker. Please stop work and contact your supervisor.">

                    Stop work

                </button>

                <button type="button"
                        class="btn btn-outline-primary btn-sm quick-message"
                        data-message="Please contact your supervisor immediately.">

                    Contact supervisor

                </button>

                <button type="button"
                        class="btn btn-outline-primary btn-sm quick-message"
                        data-message="Please proceed to the designated safe zone.">

                    Proceed to safe zone

                </button>

                <button type="button"
                        class="btn btn-outline-secondary btn-sm quick-message"
                        data-message="Please wear your safety helmet correctly.">

                    Wear helmet

                </button>

            </div>


            <!-- CUSTOM MESSAGE -->

            <label for="voice-message-text"
                   class="form-label">

                Custom voice message

            </label>

            <textarea
                id="voice-message-text"
                name="message_text"
                class="form-control"
                rows="4"
                maxlength="160"
                placeholder="Type your English safety instructions here..."
                required
            ></textarea>

            <div class="d-flex justify-content-between mt-2 mb-3">

                <span class="small text-muted">
                    English text only · Offline text-to-speech
                </span>

                <span id="voice-character-count"
                      class="small text-muted">

                    0 / 160 characters

                </span>

            </div>


            <!-- SEND BUTTON -->

            <button type="submit"
                    id="send-voice-button"
                    class="btn btn-primary"
                    <?= !$voiceWorkers ? 'disabled' : '' ?>>

                Send Voice Message

            </button>

            <p class="small text-muted mt-2 mb-0">

                Messages expire after five minutes
                if they have not been delivered.
                Do not rely on this feature as your only
                emergency communication method.

            </p>

            <div id="voice-message-result"
                 class="mt-3"
                 role="status"
                 aria-live="polite">
            </div>

        </form>

    </div>

</section>


<!-- ========== NEW: VOICE MESSAGE HISTORY ========== -->

<section class="card mb-4">

    <div class="card-header">

        <div>

            <h2 class="card-title mb-1">
                Voice Message History
            </h2>

            <p class="text-secondary mb-0">

                Track the delivery and playback status
                of your safety instructions.

            </p>

        </div>

    </div>

    <div class="card-body">

        <div id="voice-history-status"
             class="small text-muted mb-3"
             role="status">

            Loading voice messages...

        </div>

        <div class="table-responsive">

            <table class="table table-vcenter">

                <thead>

                    <tr>
                        <th>Worker</th>
                        <th>Helmet</th>
                        <th>Message</th>
                        <th>Status</th>
                        <th>Sent at (UTC)</th>
                    </tr>

                </thead>

                <tbody id="voice-history-body">

                    <tr>

                        <td colspan="5"
                            class="text-muted text-center">

                            Loading...

                        </td>

                    </tr>

                </tbody>

            </table>

        </div>

        <p class="small text-muted mb-0">

            Queued: waiting for delivery ·
            Received: helmet acknowledged ·
            Spoken: playback reported complete

        </p>

    </div>

</section>


<!-- ========== JAVASCRIPT FILES ========== -->

<script src="<?= e(asset_url('/assets/dashboard.js')) ?>"
        defer>
</script>

<script src="<?= e(asset_url('/assets/vendor/chartjs/chart.umd.min.js')) ?>" defer></script>

<script src="<?= e(asset_url('/assets/voice_messages.js')) ?>"
        defer>
</script>

<?php include __DIR__.'/../common/footer.php'; ?>