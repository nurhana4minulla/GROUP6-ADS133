<?php
declare(strict_types=1);
// Called under the setup lock. Each step can resume after an interrupted upgrade.
$missing = static fn(string $table,string $column): bool => !one(
    'SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?',
    [$table,$column]);
if ($missing('setup_state','updated_at')) db()->exec('ALTER TABLE setup_state ADD updated_at DATETIME NULL');
if ($missing('admins','enabled')) db()->exec('ALTER TABLE admins ADD enabled BOOLEAN NOT NULL DEFAULT 1');
if ($missing('requests','cancellation_reason')) {
    db()->exec("ALTER TABLE requests
        MODIFY status ENUM('pending','approved','declined','cancelled','expired') NOT NULL DEFAULT 'pending',
        ADD cancellation_reason VARCHAR(255),
        MODIFY active_slot INT UNSIGNED GENERATED ALWAYS AS (CASE WHEN status IN ('pending','approved') THEN slot_id END) STORED");
}
run("INSERT IGNORE INTO message_templates(event,body) VALUES
    ('cancelled','Prime Pool Peninsula has cancelled {form} for {appointment}. Please contact us to book again.'),
    ('rescheduled','Prime Pool Peninsula has moved {form} to {appointment}.')");
