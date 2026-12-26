# IoT-Based Multi-Sensor Smart Safety Helmet for Real-Time Worker Safety and Hazard Detection

**NexByte · CSE299 Junior Design Project · North South University**

Salman Kabir, Sumaiya Chowdhury Sumo and Aisha Abedin

[Hosted portal](https://nexbyte.alwaysdata.net/) · [Fresh database schema](config/schema.sql) · [Firmware](firmware/)

A worker's helmet sends sensor readings over LoRa to an ESP32 gateway. The gateway uploads readings over Wi-Fi to the PHP application. Supervisors can review hazards, check the worker’s recent readings and send spoken instructions back to selected helmets.

## How the system works

1. The helmet monitors temperature, humidity, gas, motion, flame, helmet use and the SOS button. It sends readings with its registered serial number.
2. The gateway posts JSON to `/api/readings` with an `X-API-Key` header. The server validates the payload and stores readings and alerts in MariaDB.
3. The admin registers supervisors, workers and helmets. Each supervisor sees assigned workers, filters by worksite, inspects charts and acknowledges alerts. Acknowledged alerts appear in history.
4. Selecting voice message recipients displays their sensor graph previews. The gateway fetches queued messages, forwards them over LoRa and reports delivery events. The helmet converts text into speech.
5. Emergency assistance uses the registered worksite and active hazards to rank nearby services. The optional Gemini integration retrieves relevant directory records. Verify contact details and availability directly.

This is a student prototype. Radio packets can be lost, readings can become stale and speech delivery can be delayed. A queued message does not confirm playback. Use independent emergency procedures.

## Run a local demo

Use PHP 8.4 with MySQLi, sessions and JSON, MariaDB, and Python 3.10 or newer for the simulator and data tools. XAMPP can provide PHP, MariaDB and phpMyAdmin. Run commands from the repository root.

1. Start MariaDB. For phpMyAdmin, also start Apache. Import **config/schema.sql** once on a fresh server using phpMyAdmin’s Import tab. It creates `smart_helmet`. If that database already exists, back it up and review the migrations before changing anything.
2. Copy `config/local.php.example` to `config/local.php`. Set host, user, password, port and socket for your installation. For TCP, use `127.0.0.1` and a null socket. The example includes a Mac-specific XAMPP socket. Environment variables prefixed with `HELMET_DB_` override local values.
3. On a **new local demo database only**, generate a gateway key and create demo accounts. The key command below refuses to replace an existing key.

```sh
php -r 'umask(0077); $f = fopen("api/.api-key", "x") or exit(1); fwrite($f, bin2hex(random_bytes(32))); fclose($f);'
php tools/setup_demo.php
php -S 127.0.0.1:8299 router.php
```

4. Open [the local portal](http://127.0.0.1:8299/). Get the generated sign-ins from `.local-credentials.json`. Use the supervisor account to inspect the demo workers.
5. With the local server running, open a second terminal at the project root. Send a simulated hazard, inspect the alert and then send a normal reading.

```sh
python3 api/simulate_gateway.py --event sos
python3 api/simulate_gateway.py --event normal
```

The simulator targets `DEMO-H01` on localhost. It also accepts `fall`, `flame`, `gas`, `temperature`, `humidity` and `combined`. Acknowledging an alert and receiving a new sensor reading are separate events.

## Database

| Tables | Purpose |
| --- | --- |
| users | Fixed admin and supervisor identities, roles and password hashes |
| workers, helmets | Worksite, supervisor assignment and helmet serial number |
| sensor_data, alerts | Timestamped measurements, hazard flags and acknowledgements |
| voice_messages | Recipients, message text, delivery state, expiry and errors |
| emergency_institutions, emergency_service_categories | Emergency directory entries and their service types |

Use [config/schema.sql](config/schema.sql) for all eight tables. The older files in `database/` document previous versions. Do not import both schemas or replay migrations on a fresh installation. The dashboard also reads local JSON files in `ai_service/`.

## Hardware

Open the sketch matching its folder name in the Arduino IDE with ESP32 board support. Install LoRa and ArduinoJson for the gateway. The helmet uses LoRa, Adafruit MPU6050, Adafruit Unified Sensor, DHT, ESP8266SAM and ESP8266Audio. Check the pin definitions against the physical wiring.

| Sketch in firmware/ | Configuration |
| --- | --- |
| NexByte_Helmet_TTS | Match HELMET_ID to the serial number registered in the portal. Check the radio frequency on both boards. The team sketch uses experimental fall thresholds that need hardware validation. |
| Supervisor_LoRa_WiFi_Hosted | HTTPS gateway. Check all three URLs before flashing. They point to the hosted portal by default. |
| SmartHelmet_Local_Gateway | Local experiment. Replace the example address with a reachable test server and check transport settings. The loopback demo server is only accessible from its own computer. |

For either gateway, copy `secrets.h.example` to `secrets.h` beside the sketch. Enter the Wi-Fi name, Wi-Fi password and the same API key used by the target server. Keep this file private. Test with a dedicated test installation before sending real readings.

## Emergency recommendations

The included Dhaka facility and service files support local lookup. The facility preparation scripts run in order when rebuilding from the OpenStreetMap export.

```sh
python3 ai_service/process_facilities.py
python3 ai_service/clean_facilities.py
python3 ai_service/deduplicate_facilities.py
```

Review the resulting records before use. For semantic retrieval, set `HELMET_GEMINI_API_KEY` privately for both the builder and PHP, then run `python3 ai_service/build_vector_index.py`. It sends directory text to Gemini and may consume paid quota. The generated vector index stays outside Git. Rebuild it when the underlying directory or embedding model changes.

Map data © [OpenStreetMap contributors](https://www.openstreetmap.org/copyright). The prototype directory does not guarantee coverage or current service availability.

## Maintenance and deployment

- `admin/`, `supervisor/`, `actions/` and `common/` contain the role-specific pages, forms, authentication and shared queries.
- `api/` handles readings, worker data, recommendations and voice delivery. `assets/` contains the browser code, styles, Tabler and Chart.js. Third-party licenses remain in `assets/vendor/`.
- `tests/` and `api/test_*.py` contain regression and integration tests. Run `python3 -m unittest discover -s tests -p test_assets.py` without a database. Run tests that write data only against a disposable local database.
- `tools/` contains demo setup, directory import and database synchronization utilities. Review [the sync guide](docs/DATABASE-SYNC.md) before enabling any synchronization.
- For Alwaysdata, adapt [the deployment examples](deployment-examples/alwaysdata/). Keep the application and private environment outside the public web root. Expose only the front controller, rewrite rules and approved static assets. Set separate production credentials and use HTTPS.
- Keep personal Drive copies, session files, database dumps, keys, passwords, generated indexes and compiled binaries out of Git. Check staged files before every push.
