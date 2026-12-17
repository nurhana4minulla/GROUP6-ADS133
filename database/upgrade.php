<?php
declare(strict_types=1);
// Called under the setup lock. Each step can resume after an interrupted upgrade.
$missing = static fn(string $table,string $column): bool => !one(
    'SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?',
    [$table,$column]);
if ($missing('setup_state','updated_at')) db()->exec('ALTER TABLE setup_state ADD updated_at DATETIME NULL');
if ($missing('admins','enabled')) db()->exec('ALTER TABLE admins ADD enabled BOOLEAN NOT NULL DEFAULT 1');
if ($missing('requests','cancellation_reason')) {
    db()->exec("ALTER TABLE requests ADD cancellation_reason VARCHAR(255)");
}
if ($missing('requests','rebook_token')) {
    db()->exec("ALTER TABLE requests ADD rebook_token VARCHAR(64) NULL UNIQUE");
}
if ($missing('requests','rebook_token_used_at')) {
    db()->exec("ALTER TABLE requests ADD rebook_token_used_at DATETIME NULL");
}
if ($missing('requests','rescheduled_from_id')) {
    db()->exec("ALTER TABLE requests ADD rescheduled_from_id INT UNSIGNED NULL UNIQUE,
        ADD CONSTRAINT fk_requests_rescheduled_from FOREIGN KEY (rescheduled_from_id) REFERENCES requests(id) ON DELETE SET NULL");
}
$statusColumn = one("SELECT COLUMN_TYPE FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='requests' AND COLUMN_NAME='status'")['COLUMN_TYPE'] ?? '';
if ($statusColumn !== "enum('booked','cancelled')") {
    db()->exec("ALTER TABLE requests MODIFY status ENUM('pending','approved','declined','cancelled','expired','booked') NOT NULL DEFAULT 'booked'");
    db()->exec("UPDATE requests r JOIN slots s ON s.id=r.slot_id
        SET r.status='cancelled', r.cancellation_reason=COALESCE(r.cancellation_reason, 'Legacy unapproved request closed during upgrade.')
        WHERE r.status IN ('declined','expired') OR (r.status='pending' AND s.starts_at<=NOW())");
    db()->exec("UPDATE requests SET status='booked' WHERE status IN ('approved','pending')");
    db()->exec("ALTER TABLE requests
        MODIFY status ENUM('booked','cancelled') NOT NULL DEFAULT 'booked',
        MODIFY active_slot INT UNSIGNED GENERATED ALWAYS AS (CASE WHEN status = 'booked' THEN slot_id END) STORED");
}
$msgLen = (int)(one("SELECT CHARACTER_MAXIMUM_LENGTH AS n FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='messages' AND COLUMN_NAME='body'")['n'] ?? 0);
if ($msgLen < 1000) {
    db()->exec('ALTER TABLE message_templates MODIFY body VARCHAR(1000) NOT NULL');
    db()->exec('ALTER TABLE messages MODIFY body VARCHAR(1000) NOT NULL');
}
if ($missing('content','external_url')) {
    db()->exec("ALTER TABLE content
        MODIFY kind ENUM('company','service','portfolio','team') NOT NULL,
        ADD external_url VARCHAR(2048) NULL");
}
$contactMethodLength=(int)(one("SELECT CHARACTER_MAXIMUM_LENGTH AS n FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='requests' AND COLUMN_NAME='contact_method'")['n'] ?? 0);
$contactOtherLength=(int)(one("SELECT CHARACTER_MAXIMUM_LENGTH AS n FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='requests' AND COLUMN_NAME='contact_other'")['n'] ?? 0);
if ($contactMethodLength<100) db()->exec('ALTER TABLE requests MODIFY contact_method VARCHAR(100) NOT NULL');
if ($contactOtherLength<360) db()->exec('ALTER TABLE requests MODIFY contact_other VARCHAR(360) NULL');
// Seed the supplied portfolio once so setup never restores an entry staff removed.
tx(function () {
    if (run("INSERT IGNORE INTO setup_state(name) VALUES ('team-portfolios-initial')")->rowCount()) {
        run("INSERT IGNORE INTO content(kind,slug,title,description,external_url,published,sort_order)
            VALUES ('team',?,?,?,?,1,0)",['luis-miguel-alfaro','Luis Miguel Alfaro','','https://ads-portfolio-zocw.netlify.app/']);
    }
    if (run("INSERT IGNORE INTO setup_state(name) VALUES ('team-portfolios-group6-members')")->rowCount()) {
        $members = [
            ['khem-m-paliqueron','Khem M. Paliqueron','https://paliqueronportfolio.vercel.app/',1],
            ['nurhana-aminulla','Nurhana Aminulla','https://portfolio-ads-gamma.vercel.app/',2],
            ['ali-hassan-sali','Ali Hassan Sali','https://ila-portfolio-nine.vercel.app/',3],
        ];
        foreach ($members as [$slug,$title,$url,$order]) {
            run("INSERT IGNORE INTO content(kind,slug,title,description,external_url,published,sort_order)
                VALUES ('team',?,?,'',?,1,?)",[$slug,$title,$url,$order]);
        }
    }
    if (run("INSERT IGNORE INTO setup_state(name) VALUES ('team-portfolios-jovel-jandugan')")->rowCount()) {
        run("INSERT IGNORE INTO content(kind,slug,title,description,external_url,published,sort_order)
            VALUES ('team',?,?,'',?,1,?)",['jovel-joy-jandugan','Jovel Joy Jandugan','https://portfolio-one-omega-t8qya186t7.vercel.app/',4]);
    }
    if (run("INSERT IGNORE INTO setup_state(name) VALUES ('team-portfolios-thiesha-bagnaan')")->rowCount()) {
        run("INSERT IGNORE INTO content(kind,slug,title,description,external_url,published,sort_order)
            VALUES ('team',?,?,'',?,1,?)",['thiesha-gwyneth-bagnaan','Thiesha Gwyneth Bagnaan','https://onlineportfolio-ivory.vercel.app/',5]);
    }
});
run("INSERT IGNORE INTO message_templates(event,body) VALUES
    ('cancelled','Prime Pool Peninsula has cancelled {form} for {appointment}. Reason: {reason}. Rebook here: {rebook_link}')");
run("UPDATE message_templates
    SET body='Prime Pool Peninsula has cancelled {form} for {appointment}. Reason: {reason}. Rebook here: {rebook_link}'
    WHERE event='cancelled' AND body='Prime Pool Peninsula has cancelled {form} for {appointment}. Please contact us to book again.'");
// Rewrite stored legacy PSA-/CRF- codes in messages and activity logs to PMO-CRF-YYYY-MM-DD-NNNN.
tx(function () {
    $allRequests = rows('SELECT id, received_at FROM requests');
    foreach ($allRequests as $req) {
        $newCode = form_no($req);
        $oldPsa = sprintf('PSA-%s-%04d', substr($req['received_at'], 0, 4), $req['id']);
        $oldCrf = sprintf('CRF-%s-%04d', substr($req['received_at'], 0, 4), $req['id']);
        run("UPDATE messages SET body=REPLACE(body,?,?) WHERE request_id=? AND body LIKE ?",
            [$oldPsa, $newCode, $req['id'], '%'.$oldPsa.'%']);
        run("UPDATE messages SET body=REPLACE(body,?,?) WHERE request_id=? AND body LIKE ? AND body NOT LIKE ?",
            [$oldCrf, $newCode, $req['id'], '%'.$oldCrf.'%', '%PMO-CRF-%']);
        run("UPDATE activity SET target=REPLACE(target,?,?) WHERE target LIKE ?",
            [$oldPsa, $newCode, $oldPsa.'%']);
        run("UPDATE activity SET target=REPLACE(target,?,?) WHERE target LIKE ? AND target NOT LIKE 'PMO-CRF-%'",
            [$oldCrf, $newCode, $oldCrf.'%']);
    }
});
