CREATE TABLE IF NOT EXISTS voice_messages (
    message_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    supervisor_id INT UNSIGNED NULL,
    helmet_id INT UNSIGNED NOT NULL,
    message_text VARCHAR(160) NOT NULL,
    status ENUM('queued','received','spoken','failed','expired') NOT NULL DEFAULT 'queued',
    created_at DATETIME(3) NOT NULL,
    expires_at DATETIME(3) NOT NULL,
    received_at DATETIME(3) NULL,
    spoken_at DATETIME(3) NULL,
    KEY ix_voice_helmet_queue (helmet_id, status, expires_at),
    KEY ix_voice_supervisor_history (supervisor_id, created_at),
    CONSTRAINT fk_voice_supervisor FOREIGN KEY (supervisor_id) REFERENCES users (user_id) ON DELETE SET NULL,
    CONSTRAINT fk_voice_helmet FOREIGN KEY (helmet_id) REFERENCES helmets (helmet_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
