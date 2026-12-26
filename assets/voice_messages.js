document.addEventListener("DOMContentLoaded", function () {

    const form = document.getElementById("voice-message-form");
    const selectAll = document.getElementById("select-all-workers");
    const workers = document.querySelectorAll(".voice-worker");
    const messageText = document.getElementById("voice-message-text");
    const characterCount = document.getElementById("voice-character-count");
    const sendButton = document.getElementById("send-voice-button");
    const resultBox = document.getElementById("voice-message-result");
    const historyBody = document.getElementById("voice-history-body");
    const historyStatus = document.getElementById("voice-history-status");

    if (!form) return;

    // ========== SELECT ALL WORKERS ==========

    function updateSelection() {

        if (!selectAll) return;

        const selected = Array.from(workers)
            .filter(worker => worker.checked).length;

        selectAll.checked =
            workers.length > 0 &&
            selected === workers.length;

        selectAll.indeterminate =
            selected > 0 &&
            selected < workers.length;
    }

    if (selectAll) {

        selectAll.addEventListener("change", function () {

            workers.forEach(worker => {
                worker.checked = selectAll.checked;
            });

            updateSelection();
        });
    }

    workers.forEach(worker => {

        worker.addEventListener("change", updateSelection);

    });

    // ========== CHARACTER COUNTER ==========

    function updateCharacterCount() {

        characterCount.textContent =
            messageText.value.length + " / 160 characters";

    }

    messageText.addEventListener("input", updateCharacterCount);

    // ========== QUICK SAFETY MESSAGES ==========

    document.querySelectorAll(".quick-message")
        .forEach(button => {

            button.addEventListener("click", function () {

                messageText.value = button.dataset.message;

                updateCharacterCount();

                messageText.focus();

            });

        });

    // ========== DISPLAY RESULT ==========

    function showResult(message, type) {

        resultBox.className = "mt-3 alert alert-" + type;

        resultBox.textContent = message;

    }

    // ========== SEND VOICE MESSAGE ==========

    form.addEventListener("submit", async function (event) {

        event.preventDefault();

        const selectedWorkers = Array.from(workers)
            .filter(worker => worker.checked);

        const message = messageText.value.trim();

        if (selectedWorkers.length === 0) {

            showResult(
                "Please select at least one worker.",
                "warning"
            );

            return;
        }

        if (message.length === 0 || message.length > 160) {

            showResult(
                "Enter a message between 1 and 160 characters.",
                "warning"
            );

            return;
        }

        // SAM supports basic English ASCII text.

        if (!/^[\x20-\x7E]+$/.test(message)) {

            showResult(
                "Please use English text and standard punctuation only.",
                "warning"
            );

            return;
        }

        const formData = new FormData(form);

        formData.set("message_text", message);

        sendButton.disabled = true;
        sendButton.textContent = "Sending...";

        try {

            const response = await fetch(
                "/api/send_voice_message.php",
                {
                    method: "POST",
                    body: formData,
                    credentials: "same-origin",
                    headers: {
                        "Accept": "application/json"
                    }
                }
            );

            const data = await response.json();

            if (!response.ok || !data.success) {

                throw new Error(
                    data.error || "Unable to queue message."
                );
            }

            showResult(
                "Voice message queued successfully. " +
                "Waiting for helmet delivery. " +
                "Messages queued: " + data.messages_queued,
                "success"
            );

            messageText.value = "";

            updateCharacterCount();

            await loadHistory();

        } catch (error) {

            showResult(error.message, "danger");

        } finally {

            sendButton.disabled = workers.length === 0;
            sendButton.textContent = "Send Voice Message";

        }

    });

    // ========== MESSAGE STATUS STYLING ==========

    const statusClasses = {

        queued: "bg-warning text-dark",
        received: "bg-info text-white",
        spoken: "bg-success text-white",
        failed: "bg-danger text-white",
        expired: "bg-secondary text-white"

    };

    // ========== CREATE SAFE TABLE CELL ==========

    function createCell(value) {

        const cell = document.createElement("td");

        cell.textContent = value ?? "-";

        return cell;

    }

    function showEmptyHistory(message) {

        historyBody.replaceChildren();

        const row = document.createElement("tr");
        const cell = document.createElement("td");

        cell.colSpan = 5;
        cell.className = "text-center text-muted";
        cell.textContent = message;

        row.appendChild(cell);
        historyBody.appendChild(row);

    }

    // ========== LOAD MESSAGE HISTORY ==========

    let historyLoading = false;

    async function loadHistory() {

        if (historyLoading) return;

        historyLoading = true;

        try {

            const response = await fetch(
                "/api/voice_message_history.php",
                {
                    method: "GET",
                    credentials: "same-origin",
                    cache: "no-store",
                    headers: {
                        "Accept": "application/json"
                    }
                }
            );

            const data = await response.json();

            if (!response.ok || !data.success) {

                throw new Error(
                    data.error || "Unable to load message history."
                );
            }

            historyBody.replaceChildren();

            if (data.messages.length === 0) {

                showEmptyHistory("No voice messages yet.");

            } else {

                data.messages.forEach(message => {

                    const row = document.createElement("tr");

                    row.appendChild(
                        createCell(message.worker_name)
                    );

                    row.appendChild(
                        createCell(message.serial_number)
                    );

                    row.appendChild(
                        createCell(message.message_text)
                    );

                    const statusCell = document.createElement("td");

                    const badge = document.createElement("span");

                    badge.className =
                        "badge " +
                        (statusClasses[message.status] ||
                            "bg-secondary text-white");

                    badge.textContent =
                        message.status.charAt(0).toUpperCase() +
                        message.status.slice(1);

                    if (message.error_message) {

                        badge.title = message.error_message;

                    }

                    statusCell.appendChild(badge);

                    row.appendChild(statusCell);

                    row.appendChild(
                        createCell(message.created_at)
                    );

                    historyBody.appendChild(row);

                });

            }

            historyStatus.textContent =
                "Showing " + data.count +
                " message(s) · Refreshes every 5 seconds";

        } catch (error) {

            historyStatus.textContent =
                "History refresh failed: " + error.message;

        } finally {

            historyLoading = false;

        }

    }

    // ========== INITIALIZE ==========

    updateSelection();

    updateCharacterCount();

    loadHistory();

    setInterval(loadHistory, 5000);

});

// Graphs follow the existing TTS recipient selection and only read sensor data.
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('voice-message-form');
    const section = document.getElementById('voice-sensor-previews');
    if (!form || !section) return;

    const host = section.querySelector('[data-preview-workers]');
    const entries = new Map();
    const metrics = [
        ['temperature', 'Temperature (°C)', '#e8590c'],
        ['humidity', 'Humidity (%)', '#1971c2'],
        ['gas_level', 'Gas (raw ADC)', '#6741d9']
    ];
    let running = 0;

    function element(tag, className, text) {
        const node = document.createElement(tag);
        node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    }

    function clearCharts(entry) {
        entry.charts.forEach(chart => chart.destroy());
        entry.charts = [];
        entry.body.replaceChildren();
    }

    function render(entry, worker) {
        clearCharts(entry);
        entry.heading.textContent = worker.name + ' · Worker #' + worker.worker_id;
        entry.note.textContent = (worker.location_name || 'Location not registered') + ' · Safety: ' + worker.safety_status;
        const helmets = (worker.helmets || []).filter(helmet => helmet.status === 'active');
        if (!helmets.length) {
            entry.body.append(element('p', 'text-muted mb-0', 'No active helmet assigned.'));
            return;
        }
        if (typeof Chart === 'undefined') throw new Error('Charts could not load. Please reload the page.');

        for (const helmet of helmets) {
            const connection = !helmet.reading ? 'UNKNOWN' : helmet.is_stale ? 'OFFLINE' : 'ONLINE';
            entry.body.append(element('h4', 'h5 mt-3', helmet.serial_number));
            entry.body.append(element('p', 'small text-muted', connection + ' · Last sensor update: ' + (helmet.reading?.recorded_at ? helmet.reading.recorded_at + ' UTC' : 'No reading received')));
            if (helmet.is_stale && helmet.reading) {
                entry.body.append(element('p', 'small text-muted', 'Displayed readings are historical.'));
            }
            const rows = helmet.history || [];
            if (!rows.length) {
                entry.body.append(element('p', 'text-muted', 'No sensor readings yet.'));
                continue;
            }
            for (const [key, label, color] of metrics) {
                const values = rows.map(row => row[key] == null || row[key] === '' || !Number.isFinite(Number(row[key])) ? null : Number(row[key]));
                if (values.every(value => value === null)) {
                    entry.body.append(element('p', 'small text-muted', label + ': No measurements available.'));
                    continue;
                }
                const wrap = element('div', 'mb-3');
                wrap.style.height = '170px';
                wrap.style.position = 'relative';
                const canvas = document.createElement('canvas');
                canvas.setAttribute('role', 'img');
                canvas.setAttribute('aria-label', worker.name + ' · ' + helmet.serial_number + ' · ' + label + ' history');
                wrap.append(canvas);
                entry.body.append(wrap);
                entry.charts.push(new Chart(canvas, {
                    type: 'line',
                    data: {
                        labels: rows.map(row => row.recorded_at + ' UTC'),
                        datasets: [{label, data: values, borderColor: color, borderWidth: 2, pointRadius: 1, spanGaps: false, tension: 0.15}]
                    },
                    options: {
                        responsive: true, maintainAspectRatio: false, animation: false,
                        scales: {x: {ticks: {maxTicksLimit: 3}}, y: {title: {display: true, text: label}}}
                    }
                }));
            }
        }
    }

    async function load(entry) {
        running++;
        entry.loading = true;
        entry.controller = new AbortController();
        const timeout = setTimeout(() => entry.controller.abort(), 15000);
        try {
            const response = await fetch('/api/get_worker_data.php?worker_id=' + encodeURIComponent(entry.id), {
                cache: 'no-store', credentials: 'same-origin', signal: entry.controller.signal,
                headers: {'Accept': 'application/json'}
            });
            if (response.status === 401) throw new Error('Your session has expired. Please sign in again.');
            if (response.status === 404) throw new Error('This worker is no longer available to your account.');
            if (!response.ok) throw new Error('Unable to load sensor readings. Retrying automatically.');
            const data = await response.json();
            if (entries.get(entry.id) !== entry) return;
            if (String(data.worker?.worker_id) !== entry.id) throw new Error('Unable to verify worker readings.');
            render(entry, data.worker);
        } catch (error) {
            if (entries.get(entry.id) !== entry) return;
            clearCharts(entry);
            entry.note.textContent = 'Current sensor status unavailable';
            const message = error.name === 'AbortError' ? 'Reading request timed out. Retrying automatically.' : error.message;
            entry.body.append(element('p', 'text-danger mb-0', message));
        } finally {
            clearTimeout(timeout);
            running--;
            entry.loading = false;
            entry.nextRefresh = Date.now() + 10000;
            pump();
        }
    }

    function pump() {
        if (document.hidden) return;
        for (const entry of entries.values()) {
            if (running >= 3) break;
            if (!entry.loading && entry.nextRefresh <= Date.now()) load(entry);
        }
    }

    function synchronizeSelection() {
        const checked = [...form.querySelectorAll('.voice-worker:checked')];
        const ids = new Set(checked.map(input => input.value));
        for (const [id, entry] of entries) {
            if (ids.has(id)) continue;
            entries.delete(id);
            entry.controller?.abort();
            clearCharts(entry);
            entry.column.remove();
        }
        section.hidden = checked.length === 0;
        for (const input of checked) {
            if (entries.has(input.value)) continue;
            const column = element('div', 'col-12 col-xl-6');
            const card = element('article', 'border rounded p-3 h-100');
            const heading = element('h4', 'h4', 'Worker #' + input.value);
            const note = element('p', 'small text-muted', 'Loading sensor readings…');
            note.setAttribute('role', 'status');
            const body = element('div', '');
            card.append(heading, note, body);
            column.append(card);
            host.append(column);
            entries.set(input.value, {id: input.value, column, heading, note, body, charts: [], loading: false, nextRefresh: 0});
        }
        pump();
    }

    // Existing checkbox handlers run before this delegated form listener.
    form.addEventListener('change', event => {
        if (event.target.matches('.voice-worker, #select-all-workers')) synchronizeSelection();
    });
    form.addEventListener('reset', () => setTimeout(synchronizeSelection, 0));
    document.addEventListener('visibilitychange', pump);
    setInterval(pump, 1000);
    synchronizeSelection();
});
