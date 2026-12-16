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
if ($missing('content','external_url')) {
    db()->exec("ALTER TABLE content
        MODIFY kind ENUM('company','service','portfolio','team') NOT NULL,
        ADD external_url VARCHAR(2048) NULL");
}
// Seed the supplied portfolio once so setup never restores an entry staff removed.
tx(function () {
    if (run("INSERT IGNORE INTO setup_state(name) VALUES ('team-portfolios-initial')")->rowCount()) {
        run("INSERT IGNORE INTO content(kind,slug,title,description,external_url,published)
            VALUES ('team',?,?,?,?,1)",['luis-miguel-alfaro','Luis Miguel Alfaro','','https://ads-portfolio-zocw.netlify.app/']);
    }
});
run("INSERT IGNORE INTO message_templates(event,body) VALUES
    ('cancelled','Prime Pool Peninsula has cancelled {form} for {appointment}. Please contact us to book again.'),
    ('rescheduled','Prime Pool Peninsula has moved {form} to {appointment}.')");
